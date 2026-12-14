<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\RawatInap;
use App\Models\RevisiTransaksi;
use App\Models\Ruang;
use App\Models\Setting;
use App\Models\Tindakan;
use App\Models\User;
use App\Services\Erp\LaporanKeuangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RevisiFarmasiKasirTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Penjamin $asuransi;

    private Pasien $pasien;

    private Obat $obatA;

    private Obat $obatB;

    private Tindakan $txA;

    private Tindakan $txB;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put(['nama_klinik' => 'Klinik Uji', 'biaya_admin' => 5000]);
        Outlet::aktif()->update(['rawat_inap' => true, 'kapasitas_tt' => 6, 'pengaturan' => ['biaya_admin' => 5000]]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->asuransi = Penjamin::create(['nama' => 'Asuransi Uji', 'jenis' => 'asuransi']);
        $this->pasien = Pasien::create([
            'no_rm' => 'A-000001',
            'nama' => 'Pasien Revisi',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '1990-01-01',
            'penjamin_id' => $this->umum->id,
        ]);
        $this->obatA = Obat::create(['kode' => 'OB1', 'nama' => 'Paracetamol', 'satuan' => 'Tablet', 'harga_beli' => 300, 'harga_jual' => 500, 'stok' => 0]);
        $this->obatA->mutasi(50, 'masuk', 'Stok awal');
        $this->obatB = Obat::create(['kode' => 'OB2', 'nama' => 'Ibuprofen', 'satuan' => 'Tablet', 'harga_beli' => 500, 'harga_jual' => 1000, 'stok' => 0]);
        $this->obatB->mutasi(30, 'masuk', 'Stok awal');
        $this->txA = Tindakan::create(['kode' => 'T1', 'nama' => 'Nebulizer', 'tarif' => 60000]);
        $this->txB = Tindakan::create(['kode' => 'T2', 'nama' => 'Gula Darah', 'tarif' => 25000]);
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'username' => $role.uniqid(),
            'email' => uniqid().'@t.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }

    private function kunjunganSelesaiPeriksa(): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id,
            'poli_id' => $this->poli->id,
            'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();

        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'tindakan' => [['tindakan_id' => $this->txA->id, 'qty' => 1]],
            'resep' => [['obat_id' => $this->obatA->id, 'qty' => 10, 'aturan_pakai' => '3 x 1']],
            'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();

        return $k->fresh(['resep.items', 'tindakans']);
    }

    private function saldo(string $kode): float
    {
        return (float) (new LaporanKeuangan([Outlet::aktif()->id]))->mutasi(null, null)->firstWhere('kode_sistem', $kode)->saldo;
    }

    public function test_farmasi_revisi_resep_sebelum_dan_sesudah_bayar(): void
    {
        $k = $this->kunjunganSelesaiPeriksa();
        $apoteker = $this->user('apoteker');

        // Sebelum bayar: stok melebihi sisa ditolak
        $this->actingAs($apoteker)->put("/farmasi/{$k->resep->id}/revisi", [
            'resep' => [['obat_id' => $this->obatB->id, 'qty' => 99, 'aturan_pakai' => '2 x 1']],
            'alasan' => 'Ganti obat',
            'dokter_penyetuju_id' => $this->dokter->id,
        ])->assertSessionHasErrors('resep');

        // Penggantian obat tanpa persetujuan dokter ditolak
        $this->actingAs($apoteker)->put("/farmasi/{$k->resep->id}/revisi", [
            'resep' => [['obat_id' => $this->obatB->id, 'qty' => 10, 'aturan_pakai' => '2 x 1']],
            'alasan' => 'Ganti obat',
        ])->assertSessionHasErrors('dokter_penyetuju_id');

        // Substitusi obat A -> obat B (10 x 1.000 = 10.000) + catatan
        $this->actingAs($apoteker)->put("/farmasi/{$k->resep->id}/revisi", [
            'resep' => [['obat_id' => $this->obatB->id, 'qty' => 10, 'aturan_pakai' => '2 x 1 sesudah makan']],
            'catatan' => 'Substitusi sesuai persetujuan dokter',
            'alasan' => 'Pasien alergi paracetamol',
            'dokter_penyetuju_id' => $this->dokter->id,
        ])->assertSessionHas('success');

        $k->refresh()->load('resep.items');
        $this->assertSame($this->obatB->id, $k->resep->items->first()->obat_id);
        $this->assertEquals(10000, (float) $k->resep->items->sum('subtotal'));
        $this->assertDatabaseHas('revisi_transaksis', ['kunjungan_id' => $k->id, 'bagian' => 'resep', 'alasan' => 'Pasien alergi paracetamol']);
        $this->assertSame($this->dokter->nama, RevisiTransaksi::where('kunjungan_id', $k->id)->latest('id')->first()->sesudah['disetujui_dokter']);

        // Kasir memproses bayar dengan nominal obat baru (50rb + 60rb + 10rb + 5rb = 125.000)
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 125000])->assertRedirect();
        $this->assertEquals(125000, (float) $k->fresh()->pembayaran->total);

        // Setelah bayar (belum diserahkan): ubah item ditolak, tetapi ubah aturan pakai & catatan diperbolehkan
        $this->actingAs($apoteker)->put("/farmasi/{$k->resep->id}/revisi", [
            'resep' => [['obat_id' => $this->obatA->id, 'qty' => 5]],
            'alasan' => 'Coba ubah item setelah bayar',
        ])->assertSessionHas('error');

        $item = $k->resep->items->first();
        $this->actingAs($apoteker)->put("/farmasi/{$k->resep->id}/revisi", [
            'aturan' => [$item->id => '3 x 1 sesudah makan (habiskan)'],
            'catatan' => 'Minum banyak air',
            'alasan' => 'Lengkapi aturan pakai',
        ])->assertSessionHas('success');
        $this->assertSame('3 x 1 sesudah makan (habiskan)', $item->fresh()->aturan_pakai);

        // Setelah diserahkan, revisi terkunci
        $this->actingAs($apoteker)->patch("/farmasi/{$k->resep->id}/serahkan")->assertRedirect('/farmasi');
        $this->actingAs($apoteker)->put("/farmasi/{$k->resep->id}/revisi", [
            'aturan' => [$item->id => 'x'],
            'alasan' => 'Coba setelah diserahkan',
        ])->assertSessionHas('error');
    }

    public function test_kasir_revisi_tagihan_sebelum_bayar_dan_sesuaikan_biaya(): void
    {
        $k = $this->kunjunganSelesaiPeriksa();
        $kasir = $this->user('kasir');

        $this->actingAs($kasir)->get("/kasir/{$k->id}")
            ->assertOk()
            ->assertSee('Revisi Penjamin & Tarif', false);

        // Kasir tidak boleh menambah tindakan (isi rekam medis dokter)
        $this->actingAs($kasir)->put("/kasir/{$k->id}/revisi", [
            'penjamin_id' => $this->asuransi->id,
            'tindakan' => [
                ['tindakan_id' => $this->txA->id, 'qty' => 1, 'tarif' => 50000],
                ['tindakan_id' => $this->txB->id, 'qty' => 1, 'tarif' => 25000],
            ],
            'alasan' => 'Tambah cek gula darah',
        ])->assertSessionHasErrors('tindakan');

        // Kasir tidak bisa mengubah resep: field resep diabaikan
        // Revisi penjamin & tarif tindakan diperbolehkan
        $this->actingAs($kasir)->put("/kasir/{$k->id}/revisi", [
            'penjamin_id' => $this->asuransi->id,
            'tindakan' => [['tindakan_id' => $this->txA->id, 'qty' => 1, 'tarif' => 50000]],
            'resep' => [['obat_id' => $this->obatB->id, 'qty' => 4, 'aturan_pakai' => '2 x 1']],
            'alasan' => 'Pasien pakai asuransi, tarif nebulizer paket',
        ])->assertRedirect("/kasir/{$k->id}");

        $k->refresh()->load(['tindakans', 'resep.items']);
        $this->assertSame($this->asuransi->id, $k->penjamin_id);
        $this->assertEquals(50000, (float) $k->tindakans->sum('subtotal'));
        $this->assertEquals(5000, (float) $k->resep->items->sum('subtotal'), 'Resep dokter tidak berubah');
        $this->assertSame($this->obatA->id, $k->resep->items->first()->obat_id);

        // Bayar dengan jasa konsul disesuaikan menjadi 0 (kontrol gratis) & biaya admin 0
        $this->actingAs($kasir)->post("/kasir/{$k->id}", [
            'biaya_konsul' => 0,
            'biaya_admin' => 0,
            'alasan_biaya' => 'Kontrol bebas biaya konsul & admin',
            'metode' => 'qris',
            'ditanggung_penjamin' => 50000,
        ])->assertRedirect();

        $p = $k->fresh()->pembayaran;
        $this->assertEquals(0, (float) $p->biaya_konsul);
        $this->assertEquals(0, (float) $p->biaya_admin);
        $this->assertEquals(55000, (float) $p->total);
        $this->assertEquals(50000, (float) $p->ditanggung_penjamin);
        $this->assertEquals(5000, (float) $p->bayar);
        $this->assertSame(2, RevisiTransaksi::where('kunjungan_id', $k->id)->count());
    }

    public function test_kasir_revisi_pembayaran_membuat_jurnal_pembalik_dan_neraca_seimbang(): void
    {
        $k = $this->kunjunganSelesaiPeriksa();
        $kasir = $this->user('kasir');

        // Bayar awal: 50rb konsul + 60rb tindakan + 5rb obat + 5rb admin = 120.000 tunai
        $this->actingAs($kasir)->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 120000])->assertRedirect();
        $p = $k->fresh()->pembayaran;
        $this->assertEquals(120000, $this->saldo('kas'));
        $this->assertEquals(0, $this->saldo('bank'));

        $this->actingAs($kasir)->get("/kasir/pembayaran/{$p->id}/revisi")
            ->assertOk()
            ->assertSee('Revisi Pembayaran '.$p->no_invoice);

        // Revisi: tarif nebulizer naik ke 65.000, diskon 5.000, metode QRIS (bank). Resep tidak bisa diubah kasir.
        // Subtotal baru = 50rb + 65rb + 5rb + 5rb = 125rb - diskon 5rb = 120rb (QRIS)
        $this->actingAs($kasir)->put("/kasir/pembayaran/{$p->id}/revisi", [
            'penjamin_id' => $this->umum->id,
            'tindakan_form' => 1,
            'tindakan' => [['tindakan_id' => $this->txA->id, 'qty' => 1, 'tarif' => 65000]],
            'resep_form' => 1,
            'resep' => [['obat_id' => $this->obatB->id, 'qty' => 10, 'aturan_pakai' => '2 x 1']],
            'biaya_konsul' => 50000,
            'biaya_admin' => 5000,
            'diskon' => 5000,
            'ditanggung_penjamin' => 0,
            'metode' => 'qris',
            'alasan' => 'Pasien ubah pembayaran ke QRIS dan ganti obat',
        ])->assertRedirect("/kasir/invoice/{$p->id}");

        $p->refresh();
        $this->assertSame('qris', $p->metode);
        $this->assertEquals(5000, (float) $p->biaya_obat, 'Resep dokter tidak berubah oleh kasir');
        $this->assertEquals(65000, (float) $p->biaya_tindakan);
        $this->assertEquals(5000, (float) $p->diskon);
        $this->assertEquals(120000, (float) $p->total);

        // Akuntansi: kas kembali 0, bank = 120.000, pend_obat = 10.000, diskon = 5.000, semua jurnal & neraca balance
        $this->assertEquals(0, $this->saldo('kas'));
        $this->assertEquals(120000, $this->saldo('bank'));
        $this->assertEquals(5000, $this->saldo('pend_obat'));
        $this->assertEquals(-5000, $this->saldo('diskon'), 'Akun kontra pendapatan bersaldo debit (negatif)');
        $this->assertSame(0, DB::table('jurnal_details')->select('jurnal_id')->groupBy('jurnal_id')->havingRaw('ABS(SUM(debit) - SUM(kredit)) > 0.01')->count());
        $nr = (new LaporanKeuangan([Outlet::aktif()->id]))->neraca(today()->toDateString());
        $this->assertEqualsWithDelta($nr['total_aset'], $nr['total_pasiva'], 0.01);
    }

    public function test_rawat_inap_farmasi_dan_kasir_bisa_revisi_order_dan_stok_menyesuaikan(): void
    {
        $ruang = Ruang::create(['kode' => 'K3', 'nama' => 'Mawar', 'kelas' => '3', 'tarif_harian' => 200000]);
        $bed = $ruang->beds()->create(['kode' => 'K3-1']);
        $this->actingAs($this->user('pendaftaran'))->post('/rawat-inap', [
            'pasien_id' => $this->pasien->id,
            'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id,
            'bed_id' => $bed->id,
            'asal' => 'igd',
            'diagnosa_masuk' => 'Demam tinggi',
        ])->assertSessionHasNoErrors();
        $ri = RawatInap::latest('id')->firstOrFail();

        // Apoteker bisa tambah & revisi order obat, tetapi ditolak untuk order non-obat
        $apoteker = $this->user('apoteker');
        $this->actingAs($apoteker)->post("/rawat-inap/{$ri->id}/order", [
            'jenis' => 'tindakan',
            'tanggal' => today()->toDateString(),
            'tindakan_id' => $this->txA->id,
            'qty' => 1,
        ])->assertForbidden();

        $this->actingAs($apoteker)->post("/rawat-inap/{$ri->id}/order", [
            'jenis' => 'obat',
            'tanggal' => today()->toDateString(),
            'obat_id' => $this->obatA->id,
            'qty' => 10,
        ])->assertSessionHasNoErrors();
        $this->assertSame(40, $this->obatA->fresh()->stok);

        // Revisi qty obat dari 10 -> 6: 4 tablet otomatis kembali ke stok (40 -> 44)
        $tagihanObat = $ri->tagihans()->firstOrFail();
        $this->actingAs($apoteker)->put("/rawat-inap/{$ri->id}/order/{$tagihanObat->id}", [
            'qty' => 6,
            'alasan' => 'Retur 4 tablet tidak terpakai',
        ])->assertSessionHas('success');
        $this->assertSame(44, $this->obatA->fresh()->stok);
        $this->assertEquals(3000, (float) $tagihanObat->fresh()->subtotal);

        // Kasir bisa tambah & revisi harga/qty item lain bahkan setelah status pulang sebelum lunas
        $this->actingAs($this->user('dokter'))->post("/rawat-inap/{$ri->id}/pulang", [
            'cara_pulang' => 'sembuh',
            'icd10_id' => $this->icd->id,
            'resume' => 'Sembuh',
        ])->assertSessionHasNoErrors();

        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->post("/rawat-inap/{$ri->id}/order", [
            'jenis' => 'lain',
            'tanggal' => today()->toDateString(),
            'uraian' => 'Oksigen',
            'harga' => 25000,
            'qty' => 2,
        ])->assertSessionHasNoErrors();
        $tagihanLain = $ri->tagihans()->where('jenis', 'lain')->firstOrFail();

        $this->actingAs($kasir)->put("/rawat-inap/{$ri->id}/order/{$tagihanLain->id}", [
            'uraian' => 'Oksigen nasal',
            'qty' => 1,
            'harga' => 20000,
            'alasan' => 'Koreksi pemakaian oksigen',
        ])->assertSessionHas('success');
        $this->assertSame('Oksigen nasal', $tagihanLain->fresh()->uraian);
        $this->assertEquals(20000, (float) $tagihanLain->fresh()->subtotal);
        $this->assertDatabaseHas('revisi_transaksis', ['rawat_inap_id' => $ri->id, 'bagian' => 'ranap_order', 'alasan' => 'Koreksi pemakaian oksigen']);
    }
}
