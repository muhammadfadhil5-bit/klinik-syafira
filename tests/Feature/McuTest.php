<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\KelompokTarif;
use App\Models\Kunjungan;
use App\Models\McuPemeriksaan;
use App\Models\OrderPenunjang;
use App\Models\OrderPenunjangItem;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McuTest extends TestCase
{
    use RefreshDatabase;

    private Dokter $dokter;

    private User $dokterUser;

    private Penjamin $umum;

    private Tindakan $paket;

    private Tindakan $darah;

    private Tindakan $thorax;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi', 'laboratorium', 'radiologi', 'mcu']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokterUser = $this->user('dokter');
        $this->dokter = Dokter::create(['poli_id' => $poli->id, 'user_id' => $this->dokterUser->id, 'nama' => 'dr. Okupasi', 'tarif_konsul' => 75000, 'jam_praktek' => '08:00-12:00']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        Icd10::create(['kode' => 'Z00.0', 'nama' => 'Pemeriksaan kesehatan umum']);
        $this->darah = Tindakan::create(['kode' => 'LAB-001', 'nama' => 'Darah rutin', 'kategori' => 'Laboratorium', 'jenis_penunjang' => 'lab', 'tarif' => 60000]);
        $this->darah->parameters()->create(['nama' => 'Hemoglobin', 'satuan' => 'g/dL', 'rujukan_min' => 12, 'rujukan_max' => 17.5]);
        $this->thorax = Tindakan::create(['kode' => 'RAD-001', 'nama' => 'Rontgen thorax', 'kategori' => 'Radiologi', 'jenis_penunjang' => 'rad', 'tarif' => 150000]);
        $this->paket = Tindakan::create(['kode' => 'MCU-02', 'nama' => 'MCU Karyawan', 'kategori' => Tindakan::PAKET_MCU, 'tarif' => 400000]);
        $this->paket->paketItems()->sync([$this->darah->id, $this->thorax->id]);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function pasien(string $nama): Pasien
    {
        return Pasien::create(['no_rm' => Pasien::nextNoRm(), 'nama' => $nama, 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-05-05', 'penjamin_id' => $this->umum->id]);
    }

    /** @param  list<Pasien>  $peserta */
    private function daftar(array $peserta, Penjamin $penjamin, array $extra = [])
    {
        return $this->actingAs($this->user('pendaftaran'))->post('/mcu/daftar', $extra + [
            'paket_id' => $this->paket->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $penjamin->id, 'keperluan' => 'kerja',
            'instansi' => 'PT Maju Jaya', 'peserta' => collect($peserta)->map(fn ($p) => ['pasien_id' => $p->id, 'jabatan' => 'Operator'])->all(),
        ]);
    }

    private function selesaikanPenunjang(Kunjungan $k): void
    {
        $lab = OrderPenunjang::where('kunjungan_id', $k->id)->where('jenis', 'lab')->firstOrFail();
        $item = $lab->items()->first();
        $par = $this->darah->parameters()->first();
        $this->actingAs($this->user('analis'))->put("/penunjang/lab/{$lab->id}/hasil", ['aksi' => 'validasi', 'items' => [$item->id => ['parameter' => [$par->id => ['nilai' => '14']]]]])
            ->assertSessionHasNoErrors();
        $rad = OrderPenunjang::where('kunjungan_id', $k->id)->where('jenis', 'rad')->firstOrFail();
        $this->actingAs($this->user('radiografer'))->put("/penunjang/rad/{$rad->id}/hasil", ['aksi' => 'validasi', 'items' => [$rad->items()->first()->id => ['temuan' => 'Cor & pulmo normal', 'kesan' => 'Normal']]])
            ->assertSessionHasNoErrors();
    }

    public function test_rombongan_perusahaan_harga_khusus_hasil_dan_surat(): void
    {
        $pt = Penjamin::create(['nama' => 'PT Maju Jaya', 'jenis' => 'perusahaan', 'persen_tanggungan' => 100]);
        $kt = KelompokTarif::create(['kode' => 'PJ-PT', 'nama' => 'Tarif PT', 'is_active' => true]);
        $kt->tarifKhusus()->create(['item_type' => 'tindakan', 'item_id' => $this->paket->id, 'harga' => 350000]);
        $pt->update(['kelompok_tarif_id' => $kt->id]);
        [$a, $b] = [$this->pasien('Andi'), $this->pasien('Bayu')];

        $this->daftar([$a, $b], $pt)->assertSessionHasNoErrors();
        $this->assertSame(2, McuPemeriksaan::count());
        $m = McuPemeriksaan::whereHas('kunjungan', fn ($q) => $q->where('pasien_id', $a->id))->firstOrFail();
        $k = $m->kunjungan;
        $this->assertTrue($k->poli->mcu);
        $this->assertSame('diperiksa', $k->status);
        $this->assertEquals(350000, (float) $k->tindakans()->sum('subtotal'));
        $this->assertSame(2, OrderPenunjang::where('kunjungan_id', $k->id)->count());
        $this->assertEquals(0, (float) OrderPenunjangItem::sum('tarif'));

        // Peserta yang MCU-nya belum selesai tidak bisa didaftarkan lagi
        $this->daftar([$a], $pt)->assertSessionHasErrors('peserta');

        // Pemeriksaan dokter diarahkan ke lembar MCU
        $this->actingAs($this->dokterUser)->get(route('pemeriksaan.edit', $k))->assertRedirect(route('mcu.show', $m));

        // Validasi butuh fisik & hasil penunjang lengkap
        $this->actingAs($this->dokterUser)->post("/mcu/{$m->id}/validasi", ['kategori' => 'fit'])->assertSessionHasErrors('kategori');
        $this->actingAs($this->user('perawat'))->put("/mcu/{$m->id}", ['fisik' => ['tinggi' => 170, 'berat' => 78, 'td' => '120 per 80']])->assertSessionHasErrors('fisik.td');
        $this->actingAs($this->user('perawat'))->put("/mcu/{$m->id}", [
            'anamnesis' => ['merokok' => '10 batang/hari'], 'fisik' => ['tinggi' => 170, 'berat' => 78, 'td' => '120/80', 'visus_od' => '6/6', 'buta_warna' => 'normal'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['nilai' => 27.0, 'kategori' => 'Obesitas I'], $m->fresh()->imt());
        $this->actingAs($this->dokterUser)->post("/mcu/{$m->id}/validasi", ['kategori' => 'fit'])->assertSessionHasErrors('kategori');

        $this->selesaikanPenunjang($k);
        $this->actingAs($this->dokterUser)->post("/mcu/{$m->id}/validasi", ['kategori' => 'fit_catatan'])->assertSessionHasErrors('temuan');
        $this->actingAs($this->dokterUser)->post("/mcu/{$m->id}/validasi", ['kategori' => 'fit_catatan', 'temuan' => 'Obesitas I', 'saran' => 'Turunkan BB'])
            ->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertTrue($m->tervalidasi());
        $k->refresh();
        $this->assertSame('kasir', $k->status);
        $this->assertTrue($k->pemeriksaan->isFinal());
        $this->assertStringContainsString('Fit dengan catatan', $k->pemeriksaan->asesmen);

        // Terkunci setelah validasi
        $this->actingAs($this->user('perawat'))->put("/mcu/{$m->id}", ['fisik' => ['tinggi' => 170, 'berat' => 70, 'td' => '110/70']])->assertSessionHasErrors('kategori');

        // Kasir: harga paket khusus perusahaan, tanpa konsul, ditanggung penuh perusahaan
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 0])->assertSessionHasNoErrors();
        $bayar = $k->fresh()->pembayaran;
        $this->assertEquals(0, (float) $bayar->biaya_konsul);
        $this->assertEquals(350000, (float) $bayar->biaya_tindakan);
        $this->assertEquals(350000, (float) $bayar->ditanggung_penjamin);

        $this->actingAs($this->user('kasir'))->get("/mcu/{$m->id}/cetak")->assertOk()->assertSee('FIT DENGAN CATATAN')->assertSee('Kesan:')->assertSee('Hemoglobin');
        $this->actingAs($this->dokterUser)->get('/mcu/rekap?instansi=PT+Maju+Jaya')->assertOk()->assertSee('Andi')->assertSee('Bayu')->assertSee('Rekapitulasi');
        $this->actingAs($this->dokterUser)->get('/mcu?instansi=PT+Maju+Jaya')->assertOk()->assertSee('Andi');
    }

    public function test_validasi_pendaftaran_paket_dan_akses(): void
    {
        $bpjs = Penjamin::create(['nama' => 'BPJS', 'jenis' => 'bpjs']);
        $p = $this->pasien('Citra');
        $this->daftar([$p], $bpjs)->assertSessionHasErrors('penjamin_id');
        $this->daftar([$p, $p], $this->umum)->assertSessionHasErrors();

        // Paket berisi radiologi tidak bisa dipakai bila layanan radiologi mati
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'laboratorium', 'mcu']]);
        Outlet::lupakanAktif();
        $this->daftar([$p], $this->umum)->assertSessionHasErrors('paket_id');

        // Dokter membuat paket baru (isi wajib pemeriksaan lab/radiologi)
        $this->actingAs($this->dokterUser)->post('/mcu/paket', ['kode' => 'MCU-09', 'nama' => 'MCU Lab', 'tarif' => 150000, 'is_active' => 1, 'items' => []])->assertSessionHasErrors('items');
        $this->actingAs($this->dokterUser)->post('/mcu/paket', ['kode' => 'MCU-09', 'nama' => 'MCU Lab', 'tarif' => 150000, 'is_active' => 1, 'items' => [$this->darah->id]])
            ->assertSessionHasNoErrors();
        $baru = Tindakan::where('kode', 'MCU-09')->firstOrFail();
        $this->assertSame(Tindakan::PAKET_MCU, $baru->kategori);
        $this->assertSame([$this->darah->id], $baru->paketItems()->pluck('tindakans.id')->all());
        $this->actingAs($this->user('pendaftaran'))->get('/mcu/paket')->assertForbidden();

        $this->daftar([$p], $this->umum, ['paket_id' => $baru->id])->assertSessionHasNoErrors();
        $m = McuPemeriksaan::latest('id')->firstOrFail();
        $this->assertFalse(Poli::tersedia()->whereKey(Poli::unitMcu()->id)->exists());

        // Bayar di muka: masuk kasir sebelum hasil keluar, lembar tetap bisa dilengkapi
        $this->actingAs($this->user('pendaftaran'))->post("/mcu/{$m->id}/tagih")->assertSessionHasNoErrors();
        $this->assertSame('kasir', $m->kunjungan->fresh()->status);
        $this->actingAs($this->user('perawat'))->put("/mcu/{$m->id}", ['fisik' => ['tinggi' => 160, 'berat' => 55, 'td' => '110/70']])->assertSessionHasNoErrors();
        $this->actingAs($this->user('kasir'))->get('/mcu')->assertForbidden();
        $this->actingAs($this->user('kasir'))->get("/mcu/{$m->id}/cetak")->assertNotFound();

        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        Outlet::lupakanAktif();
        $this->actingAs($this->dokterUser)->get('/mcu')->assertNotFound();
    }

    private function validasiDenganSatuSehat(string $nik): McuPemeriksaan
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        $this->dokter->update(['nik' => '3201000000000011']);
        $this->paket->update(['icd9_kode' => '89.7']);
        $this->darah->update(['loinc_kode' => '58410-2']);
        $this->darah->parameters()->update(['loinc_kode' => '718-7']);
        $this->thorax->update(['loinc_kode' => '24648-8']);
        $p = $this->pasien('Citra');
        $p->update(['nik' => $nik]);
        $this->daftar([$p], $this->umum)->assertSessionHasNoErrors();
        $m = McuPemeriksaan::latest('id')->firstOrFail();
        $this->actingAs($this->user('perawat'))->put("/mcu/{$m->id}", ['fisik' => ['tinggi' => 170, 'berat' => 70, 'td' => '120/80']])->assertSessionHasNoErrors();
        $this->selesaikanPenunjang($m->kunjungan);
        $this->assertSame(0, SatuSehatLog::count());
        $this->actingAs($this->dokterUser)->post("/mcu/{$m->id}/validasi", ['kategori' => 'fit'])->assertSessionHasNoErrors();

        return $m->fresh();
    }

    public function test_validasi_mcu_mengirim_ke_satusehat(): void
    {
        $k = $this->validasiDenganSatuSehat('3201000000000123')->kunjungan;

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        // Hasil lab & rontgen MCU ikut terkirim (data "Lab & Radiologi" pada SATUSEHAT Rekam Medis)
        $this->assertSame(2, SatuSehatLog::where('endpoint', 'DiagnosticReport')->count());
    }

    public function test_gagal_kirim_satusehat_tidak_membatalkan_validasi_mcu(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000000');

        $this->assertTrue($m->tervalidasi());
        $this->assertSame('gagal', $m->kunjungan->ss_status);
    }
}
