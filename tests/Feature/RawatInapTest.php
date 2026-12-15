<?php

namespace Tests\Feature;

use App\Http\Controllers\Erp\SdmController;
use App\Models\Bed;
use App\Models\Dokter;
use App\Models\FeeDokterTindakan;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\RawatInap;
use App\Models\Ruang;
use App\Models\Tindakan;
use App\Models\User;
use App\Services\Erp\LaporanKeuangan;
use App\Services\Erp\Piutang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RawatInapTest extends TestCase
{
    use RefreshDatabase;

    private Dokter $dokter;

    private User $drUser;

    private Penjamin $umum;

    private Pasien $pasien;

    private Ruang $vip;

    private Ruang $k3;

    private Obat $obat;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['rawat_inap' => true, 'kapasitas_tt' => 6]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->drUser = $this->user('dokter');
        $this->dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. DPJP', 'tarif_konsul' => 100000, 'user_id' => $this->drUser->id]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Budi Rawat', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $this->umum->id]);
        $this->vip = Ruang::create(['kode' => 'VIP', 'nama' => 'Anggrek', 'kelas' => 'vip', 'tarif_harian' => 500000]);
        $this->vip->beds()->create(['kode' => 'VIP-1']);
        $this->k3 = Ruang::create(['kode' => 'K3', 'nama' => 'Mawar', 'kelas' => '3', 'tarif_harian' => 200000]);
        $this->k3->beds()->createMany([['kode' => 'K3-1'], ['kode' => 'K3-2']]);
        $this->obat = Obat::create(['kode' => 'OB1', 'nama' => 'Ceftriaxone', 'satuan' => 'Vial', 'harga_beli' => 20000, 'harga_jual' => 50000, 'stok' => 0]);
        $this->obat->mutasi(20, 'masuk', 'Stok awal');
        $this->icd = Icd10::create(['kode' => 'A09', 'nama' => 'Diare']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function admisi(Bed $bed, array $extra = []): RawatInap
    {
        $this->actingAs($this->user('pendaftaran'))->post('/rawat-inap', $extra + [
            'pasien_id' => $this->pasien->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'bed_id' => $bed->id,
            'asal' => 'igd', 'diagnosa_masuk' => 'GEA dehidrasi sedang',
        ])->assertSessionHasNoErrors();

        return RawatInap::latest('id')->firstOrFail();
    }

    private function saldo(string $kode): float
    {
        return (float) (new LaporanKeuangan([Outlet::aktif()->id]))->mutasi(null, null)->firstWhere('kode_sistem', $kode)->saldo;
    }

    public function test_alur_lengkap_admisi_pindah_order_pulang_lunas(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $bed = $this->k3->beds->first();
        $ri = $this->admisi($bed, ['deposit' => 2000000, 'metode_deposit' => 'tunai']);
        $this->assertStringStartsWith('RI-A-', $ri->no_ranap);
        $this->assertSame('terisi', $bed->fresh()->status);
        $this->assertEquals(2000000, $this->saldo('uang_muka'), 'Deposit = kewajiban');
        $this->assertEquals(2000000, $this->saldo('kas'));

        // Bed yang sama tidak bisa dipakai pasien lain; pasien yang sama tidak bisa diadmisi dua kali
        $this->actingAs($this->user('pendaftaran'))->post('/rawat-inap', ['pasien_id' => $this->pasien->id, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'bed_id' => $this->k3->beds[1]->id, 'asal' => 'poli', 'diagnosa_masuk' => 'x'])->assertSessionHasErrors('pasien_id');

        // CPPT perawat + verifikasi DPJP
        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/cppt", ['profesi' => 'perawat', 'waktu' => now()->format('Y-m-d H:i'),
            'tekanan_darah' => '85/60', 'nadi' => 125, 'suhu' => 39.5, 'respirasi' => 26, 'spo2' => 92, 'subjektif' => 'Lemas'])->assertSessionHasNoErrors();
        $cppt = $ri->cppts()->first();
        $this->assertGreaterThanOrEqual(7, $cppt->skorEws(), 'EWS tinggi');
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/cppt/{$cppt->id}/verifikasi")->assertForbidden();
        $this->actingAs($this->user('dokter'))->post("/rawat-inap/{$ri->id}/cppt/{$cppt->id}/verifikasi")->assertForbidden(); // bukan DPJP
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/cppt/{$cppt->id}/verifikasi")->assertSessionHasNoErrors();
        $this->assertNotNull($cppt->fresh()->verifikasi_dpjp_at);

        // Order: obat mengurangi stok, visite, lain
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'obat', 'tanggal' => today()->toDateString(), 'obat_id' => $this->obat->id, 'qty' => 2])->assertSessionHasNoErrors();
        $this->assertSame(18, $this->obat->fresh()->stok);
        $this->assertEquals(40000, $this->saldo('hpp'), 'HPP 2 × 20.000');
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'obat', 'tanggal' => today()->toDateString(), 'obat_id' => $this->obat->id, 'qty' => 100])->assertSessionHasErrors('obat_id');
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'visite', 'tanggal' => today()->toDateString(), 'dokter_id' => $this->dokter->id, 'qty' => 1])->assertSessionHasNoErrors();
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'lain', 'tanggal' => today()->toDateString(), 'uraian' => 'Oksigen', 'harga' => 25000, 'qty' => 2])->assertSessionHasNoErrors();
        // Hapus order obat → stok kembali
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'obat', 'tanggal' => today()->toDateString(), 'obat_id' => $this->obat->id, 'qty' => 1]);
        $salah = $ri->tagihans()->reorder()->latest('id')->first();
        $this->actingAs($perawat)->delete("/rawat-inap/{$ri->id}/order/{$salah->id}")->assertSessionHasNoErrors();
        $this->assertSame(18, $this->obat->fresh()->stok);

        // Hari ke-2: pindah ke VIP
        $this->travel(1)->days();
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/pindah", ['bed_id' => $this->vip->beds->first()->id, 'alasan' => 'Naik kelas'])->assertSessionHasNoErrors();
        $this->assertSame('dibersihkan', $bed->fresh()->status);
        $this->assertSame('terisi', $this->vip->beds->first()->fresh()->status);

        // Hari ke-4: pulang (hanya dokter)
        $this->travel(2)->days();
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/pulang", [])->assertForbidden();
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/pulang", ['cara_pulang' => 'membaik', 'icd10_id' => $this->icd->id,
            'resume' => 'Dirawat 3 hari dengan GEA, rehidrasi, membaik.', 'tanggal_kontrol' => today()->addDays(7)->toDateString()])->assertSessionHasNoErrors();
        $ri->refresh();
        $this->assertSame('pulang', $ri->status);
        $this->assertSame(3, $ri->lamaRawat());
        $this->assertSame('dibersihkan', $this->vip->beds->first()->fresh()->status);

        // Rincian: kamar K3 1 hari (200rb) + VIP 2 hari (1 jt) + obat 100rb + visite 100rb + oksigen 50rb = 1.450.000
        $r = $ri->rincian();
        $this->assertEquals(1200000, $r['per_jenis']['kamar']);
        $this->assertEquals(1450000, $r['total']);
        // Data klinis terkunci
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/cppt", ['profesi' => 'perawat', 'waktu' => now()->format('Y-m-d H:i'), 'subjektif' => 'x'])->assertStatus(422);

        // Pelunasan: deposit 2 jt > tagihan → kelebihan dikembalikan
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->post("/rawat-inap/{$ri->id}/lunasi", ['metode' => 'tunai', 'diskon' => 50000])->assertRedirect("/rawat-inap/{$ri->id}/invoice");
        $ri->refresh();
        $this->assertSame('lunas', $ri->status);
        $this->assertEquals(-600000, (float) $ri->dibayar, '1.400.000 − deposit 2.000.000');
        $this->assertStringStartsWith('INVRI-A-', $ri->no_invoice);
        $this->actingAs($kasir)->get("/rawat-inap/{$ri->id}/invoice")->assertOk()->assertSee('Kelebihan deposit dikembalikan')->assertSee('Rp 600.000');
        $this->actingAs($this->drUser)->get("/rawat-inap/{$ri->id}/resume")->assertOk()->assertSee('RESUME MEDIS PULANG')->assertSee('A09');

        // Akuntansi: uang muka habis, kas = 2 jt − 600 rb, pendapatan per jenis
        $this->assertEquals(0, $this->saldo('uang_muka'));
        $this->assertEquals(1400000, $this->saldo('kas'));
        $this->assertEquals(1200000, $this->saldo('pend_kamar'));
        $this->assertEquals(100000, $this->saldo('pend_visite'));
        $this->assertEquals(100000, $this->saldo('pend_obat'));
        $nr = (new LaporanKeuangan([Outlet::aktif()->id]))->neraca(today()->toDateString());
        $this->assertEqualsWithDelta($nr['total_aset'], $nr['total_pasiva'], 0.01);
    }

    public function test_jasa_medis_visite_dan_tindakan_rawat_inap(): void
    {
        $this->dokter->update(['jasa_konsul_persen' => 40, 'jasa_tindakan_persen' => 10]);
        $drB = Dokter::create(['poli_id' => $this->dokter->poli_id, 'nama' => 'dr. Bedah', 'tarif_konsul' => 150000, 'jasa_konsul_persen' => 50, 'jasa_tindakan_persen' => 10]);
        $jahit = Tindakan::create(['kode' => 'T9', 'nama' => 'Jahit Luka', 'tarif' => 100000]);
        $infus = Tindakan::create(['kode' => 'T8', 'nama' => 'Pasang Infus', 'tarif' => 50000]);
        FeeDokterTindakan::create(['dokter_id' => $drB->id, 'tindakan_id' => $jahit->id, 'jenis' => 'nominal', 'nilai' => 60000]);

        $ri = $this->admisi($this->k3->beds->first());
        $hari = today()->toDateString();
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'visite', 'tanggal' => $hari, 'dokter_id' => $this->dokter->id, 'qty' => 2])->assertSessionHasNoErrors();
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'visite', 'tanggal' => $hari, 'dokter_id' => $drB->id, 'qty' => 1])->assertSessionHasNoErrors();
        // Tindakan tanpa dokter pelaksana → DPJP; jahit oleh dr. Bedah (fee nominal)
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'tindakan', 'tanggal' => $hari, 'tindakan_id' => $infus->id, 'qty' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'tindakan', 'tanggal' => $hari, 'tindakan_id' => $jahit->id, 'dokter_tindakan_id' => $drB->id, 'qty' => 2])->assertSessionHasNoErrors();
        $this->assertSame($this->dokter->id, $ri->tagihans()->where('tindakan_id', $infus->id)->value('dokter_id'));

        // Belum lunas → belum masuk rekap
        $this->assertCount(0, SdmController::jasaMedis(today(), today()));

        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/pulang", ['cara_pulang' => 'sembuh', 'icd10_id' => $this->icd->id, 'resume' => 'ok'])->assertSessionHasNoErrors();
        $this->actingAs($this->user('kasir'))->post("/rawat-inap/{$ri->id}/lunasi", ['metode' => 'tunai', 'bayar' => 10000000])->assertSessionHasNoErrors();

        $rekap = SdmController::jasaMedis(today(), today())->keyBy('id');
        // DPJP: visite 2 × 100rb × 40% = 80rb + infus 50rb × 10% = 5rb
        $this->assertEquals(85000, $rekap[$this->dokter->id]->jasa_ranap);
        // dr. Bedah: visite 150rb × 50% = 75rb + jahit 60rb × 2 = 120rb
        $this->assertEquals(195000, $rekap[$drB->id]->jasa_ranap);
        $this->assertEquals(195000, $rekap[$drB->id]->jasa);
        $this->actingAs($this->user('keuangan'))->get('/erp/sdm/jasa-medis')->assertOk()->assertSee('Rp 195.000')->assertSee('2 visite');
    }

    public function test_pasien_penjamin_menjadi_piutang(): void
    {
        $asuransi = Penjamin::create(['nama' => 'Asuransi X', 'jenis' => 'asuransi']);
        $ri = $this->admisi($this->k3->beds->first(), ['penjamin_id' => $asuransi->id]);
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/pulang", ['cara_pulang' => 'sembuh', 'icd10_id' => $this->icd->id, 'resume' => 'ok'])->assertSessionHasNoErrors();
        $this->actingAs($this->user('kasir'))->post("/rawat-inap/{$ri->id}/lunasi", ['metode' => 'tunai', 'ditanggung_penjamin' => 200000])->assertSessionHasNoErrors();
        $this->assertEquals(200000, $this->saldo('piutang'), 'Minimal 1 hari kamar 200rb ditanggung');
        $this->assertSame('penjamin', $ri->fresh()->metode);
        $this->assertEquals(200000, Piutang::saldo([Outlet::aktif()->id]), 'Masuk laporan umur piutang');
        $this->actingAs($this->user('keuangan'))->get("/erp/piutang/{$asuransi->id}")->assertOk()->assertSee($ri->no_ranap);
    }

    public function test_modul_hanya_untuk_outlet_rawat_inap_dan_kapasitas_tt(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/rawat-inap')->assertOk()->assertSee('Peta tempat tidur')->assertSee('VIP-1');
        $this->actingAs($admin)->get('/rawat-inap/ruang')->assertOk();
        // Kapasitas TT izin = 6; sudah 3 bed → tambah ruang 4 bed ditolak
        $this->actingAs($admin)->post('/rawat-inap/ruang', ['kode' => 'K1', 'nama' => 'Melati', 'kelas' => '1', 'tarif_harian' => 300000, 'jumlah_bed' => 4])->assertSessionHasErrors('jumlah_bed');
        $this->actingAs($admin)->post('/rawat-inap/ruang', ['kode' => 'K1', 'nama' => 'Melati', 'kelas' => '1', 'tarif_harian' => 300000, 'jumlah_bed' => 3])->assertSessionHasNoErrors();
        $this->assertSame(6, Bed::count());

        // Bed rusak tidak dapat dipakai admisi
        $b = $this->k3->beds->first();
        $this->actingAs($this->user('perawat'))->patch("/rawat-inap/bed/{$b->id}", ['status' => 'rusak'])->assertSessionHasNoErrors();
        $this->actingAs($this->user('pendaftaran'))->post('/rawat-inap', ['pasien_id' => $this->pasien->id, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'bed_id' => $b->id, 'asal' => 'poli', 'diagnosa_masuk' => 'x'])->assertSessionHasErrors('bed_id');

        // Outlet tanpa rawat inap: menu & halaman tidak tersedia
        Outlet::aktif()->update(['rawat_inap' => false]);
        $this->actingAs($admin)->get('/rawat-inap')->assertNotFound();
        $this->actingAs($admin)->get('/dashboard')->assertDontSee('Rawat Inap');
        // Apoteker tidak bisa admisi
        Outlet::aktif()->update(['rawat_inap' => true, 'kapasitas_tt' => 6]);
        $this->actingAs($this->user('apoteker'))->get('/rawat-inap/admisi')->assertForbidden();
    }

    public function test_batal_admisi_dan_pemeriksaan_rawat_jalan_menautkan(): void
    {
        $bed = $this->k3->beds->first();
        $ri = $this->admisi($bed);
        $this->actingAs($this->user('perawat'))->get("/rawat-inap/{$ri->id}?tab=kamar")->assertSee('Batalkan admisi');
        $this->actingAs($this->user('perawat'))->post("/rawat-inap/{$ri->id}/batal")->assertRedirect('/rawat-inap');
        $this->assertSame('batal', $ri->fresh()->status);
        $this->assertSame('kosong', $bed->fresh()->status);

        // Dari pemeriksaan rawat jalan
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->dokter->poli_id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id]);
        $k = Kunjungan::latest('id')->first();
        $this->actingAs($this->drUser)->get("/pemeriksaan/{$k->id}")->assertSee('Rawat inapkan pasien');
        $this->actingAs($this->drUser)->get("/rawat-inap/admisi?kunjungan_id={$k->id}")->assertOk()->assertSee($k->no_registrasi);
        $ri2 = $this->admisi($bed, ['kunjungan_id' => $k->id, 'asal' => 'poli', 'icd10_masuk_id' => $this->icd->id]);
        $this->assertSame($k->id, $ri2->kunjungan_id);
        $this->assertSame('selesai', $k->fresh()->status, 'Kunjungan rawat jalan ditutup');
    }

    public function test_admisi_tidak_menutup_kunjungan_yang_masih_harus_dibayar(): void
    {
        $this->obat->mutasi(10, 'masuk', 'Stok awal');
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->dokter->poli_id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id]);
        $k = Kunjungan::latest('id')->first();
        $this->actingAs($this->drUser)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'resep' => [['obat_id' => $this->obat->id, 'qty' => 2, 'aturan_pakai' => '1x1']], 'aksi' => 'selesai'])->assertSessionHasNoErrors();
        $this->assertSame('kasir', $k->fresh()->status);

        $this->admisi($this->k3->beds->first(), ['kunjungan_id' => $k->id, 'asal' => 'poli']);
        $this->assertSame('kasir', $k->fresh()->status, 'Tagihan rawat jalan tetap bisa dibayar di kasir');
    }

    public function test_hapus_order_obat_mengembalikan_stok_dan_membalik_hpp(): void
    {
        $this->obat->mutasi(10, 'masuk', 'Stok awal');
        $ri = $this->admisi($this->k3->beds->first());
        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", ['jenis' => 'obat', 'tanggal' => today()->toDateString(), 'obat_id' => $this->obat->id, 'qty' => 2])->assertSessionHasNoErrors();
        $this->assertEquals(40000, $this->saldo('hpp'));

        $tagihan = $ri->tagihans()->where('jenis', 'obat')->firstOrFail();
        $this->actingAs($perawat)->delete("/rawat-inap/{$ri->id}/order/{$tagihan->id}", ['alasan' => 'Salah input'])->assertSessionHasNoErrors();
        $this->actingAs($perawat)->delete("/rawat-inap/{$ri->id}/order/{$tagihan->id}", ['alasan' => 'Klik ganda']);

        $this->assertSame(30, $this->obat->fresh()->stok, 'Stok kembali satu kali saja (20 awal + 10)');
        $this->assertEquals(0, $this->saldo('hpp'), 'HPP dibalik');
        $this->assertEquals(0, $this->saldo('selisih_persediaan'));
    }
}
