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
use App\Services\SatuSehat\SatuSehatService;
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
        $this->darah = Tindakan::create(['kode' => 'LAB-001', 'nama' => 'Darah rutin', 'kategori' => 'Laboratorium', 'jenis_penunjang' => 'lab', 'tarif' => 60000, 'loinc' => '58410-2', 'spesimen' => 'darah']);
        $this->darah->parameters()->create(['nama' => 'Hemoglobin', 'satuan' => 'g/dL', 'loinc' => '718-7', 'rujukan_min' => 12, 'rujukan_max' => 17.5]);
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

    private function validasiDenganSatuSehat(string $nik, array $fisikTambahan = [], array $anamnesis = [], ?string $instansi = null, string $kategori = 'fit', array $kesimpulan = []): McuPemeriksaan
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        $this->dokter->update(['nik' => '3201000000000011']);
        $this->paket->update(['icd9_kode' => '89.7']);
        $p = $this->pasien('Citra');
        $p->update(['nik' => $nik]);
        $this->daftar([$p], $this->umum)->assertSessionHasNoErrors();
        $m = McuPemeriksaan::latest('id')->firstOrFail();
        if ($instansi) {
            $m->update(['instansi' => $instansi]);
        }
        $this->actingAs($this->user('perawat'))->put("/mcu/{$m->id}", ['fisik' => array_merge(['tinggi' => 170, 'berat' => 70, 'td' => '120/80'], $fisikTambahan)] + ($anamnesis ? ['anamnesis' => $anamnesis] : []))->assertSessionHasNoErrors();
        $this->selesaikanPenunjang($m->kunjungan);
        $this->assertSame(0, SatuSehatLog::count());
        $this->actingAs($this->dokterUser)->post("/mcu/{$m->id}/validasi", ['kategori' => $kategori] + $kesimpulan + ($kategori === 'fit' ? [] : ['temuan' => 'Data uji: temuan yang mendasari kesimpulan']))->assertSessionHasNoErrors();

        return $m->fresh();
    }

    /** Spec Tahap 1 A3 (Playbook MCU v1.0 bab 14 Resume MCU, butir 10 Status Kelaikan): empat pilihan aplikasi = empat pilihan resmi. */
    public function test_status_kelaikan_dikirim_dengan_kode_resmi_untuk_keempat_kesimpulan(): void
    {
        $resmi = ['fit' => ['http://snomed.info/sct', '160926000', 'Fit for work'], 'fit_catatan' => ['http://snomed.info/sct', '225891002', 'Fit for work with restrictions'],
            'sementara' => ['http://terminology.kemkes.go.id', 'TK000714', 'Tidak laik sementara'], 'tidak_fit' => ['http://snomed.info/sct', '160910001', 'Unfit for work']];
        $this->assertSame(array_keys($resmi), array_keys(McuPemeriksaan::KATEGORI), 'setiap kesimpulan aplikasi punya padanan resmi');
        $this->assertEquals($resmi, config('satusehat_mcu.kelaikan'));

        $m = $this->validasiDenganSatuSehat('3201000000000123', [], [], null, 'fit_catatan');

        $this->assertSame('terkirim', $m->kunjungan->ss_status, (string) $m->kunjungan->ss_error);
        $obs = SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($o) => $o['code']['coding'][0]['code'] === '901681000000103');
        $this->assertSame('Assessment of fitness for work', $obs['code']['coding'][0]['display']);
        $this->assertSame('exam', $obs['category'][0]['coding'][0]['code']);
        $this->assertSame(['system' => 'http://snomed.info/sct', 'code' => '225891002', 'display' => 'Fit for work with restrictions'], $obs['valueCodeableConcept']['coding'][0]);

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($m->kunjungan->fresh());
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak membuat data ganda');
    }

    private function observasiMcu(string $kode): ?array
    {
        return SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($o) => $o['code']['coding'][0]['code'] === $kode);
    }

    /** Spec Tahap 1 B2 (Playbook MCU v1.0 bab 14 butir 8 Hubungan dengan Pekerjaan): boolean TK000708 dan catatan. */
    public function test_hubungan_dengan_pekerjaan_ada_dikirim_sebagai_boolean_true_dengan_catatan(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [], [], null, 'fit', ['hubungan_kerja' => 'ada', 'hubungan_kerja_catatan' => 'Data uji: batuk memburuk di area berdebu']);

        $this->assertSame('terkirim', $m->kunjungan->ss_status, (string) $m->kunjungan->ss_error);
        $obs = $this->observasiMcu('TK000708');
        $this->assertSame(['system' => 'http://terminology.kemkes.go.id', 'code' => 'TK000708', 'display' => 'Hubungan dengan pekerjaan'], $obs['code']['coding'][0]);
        $this->assertSame('exam', $obs['category'][0]['coding'][0]['code']);
        $this->assertTrue($obs['valueBoolean']);
        $this->assertSame('Data uji: batuk memburuk di area berdebu', $obs['note'][0]['text']);
        $this->assertArrayHasKey('hubungan_kerja', $m->kunjungan->fresh()->ss_resources['mcu']);

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($m->kunjungan->fresh());
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak membuat data ganda');
    }

    public function test_hubungan_dengan_pekerjaan_tidak_dikirim_false_tanpa_catatan_walau_catatan_diisi(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [], [], null, 'fit', ['hubungan_kerja' => 'tidak', 'hubungan_kerja_catatan' => 'harus dibuang']);

        $obs = $this->observasiMcu('TK000708');
        $this->assertFalse($obs['valueBoolean']);
        $this->assertArrayNotHasKey('note', $obs);
        $this->assertNull($m->hubungan_kerja_catatan);
    }

    /** Spec Tahap 1 B2 (butir 9 Status Kesehatan): SNOMED 406221003 dengan empat pilihan TK000710-TK000713. */
    public function test_status_kesehatan_dikirim_dengan_kode_resmi(): void
    {
        $this->assertSame(['TK000710', 'TK000711', 'TK000712', 'TK000713'], array_column(array_values(config('satusehat_mcu.status_kesehatan.nilai')), 1));

        $m = $this->validasiDenganSatuSehat('3201000000000123', [], [], null, 'fit', ['status_kesehatan' => 'gaya_hidup']);

        $this->assertSame('terkirim', $m->kunjungan->ss_status, (string) $m->kunjungan->ss_error);
        $obs = $this->observasiMcu('406221003');
        $this->assertSame(['system' => 'http://snomed.info/sct', 'code' => '406221003', 'display' => 'Health status'], $obs['code']['coding'][0]);
        $this->assertSame('exam', $obs['category'][0]['coding'][0]['code']);
        $this->assertSame(['system' => 'http://terminology.kemkes.go.id', 'code' => 'TK000711'], array_intersect_key($obs['valueCodeableConcept']['coding'][0], ['system' => 1, 'code' => 1]));
        $this->assertArrayHasKey('status_kesehatan', $m->kunjungan->fresh()->ss_resources['mcu']);
    }

    public function test_status_kesehatan_dan_hubungan_pekerjaan_kosong_tidak_dikirim_dan_nilai_tak_dikenal_ditolak(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123');
        $this->assertNull($this->observasiMcu('TK000708'));
        $this->assertNull($this->observasiMcu('406221003'));
        $this->assertArrayNotHasKey('status_kesehatan', $m->kunjungan->fresh()->ss_resources['mcu']);

        $lain = $this->pasien('Dewi');
        $this->daftar([$lain], $this->umum);
        $baru = McuPemeriksaan::latest('id')->firstOrFail();
        $this->actingAs($this->dokterUser)->post("/mcu/{$baru->id}/validasi", ['kategori' => 'fit', 'status_kesehatan' => 'dikarang', 'hubungan_kerja' => 'mungkin'])
            ->assertSessionHasErrors(['status_kesehatan', 'hubungan_kerja']);
    }

    public function test_status_kelaikan_tidak_laik_sementara_memakai_kode_kemkes(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [], [], null, 'sementara');

        $obs = SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($o) => $o['code']['coding'][0]['code'] === '901681000000103');
        $this->assertSame(['system' => 'http://terminology.kemkes.go.id', 'code' => 'TK000714', 'display' => 'Tidak laik sementara'], $obs['valueCodeableConcept']['coding'][0]);
        $this->assertSame('terkirim', $m->kunjungan->ss_status, (string) $m->kunjungan->ss_error);
    }

    public function test_validasi_mcu_mengirim_ke_satusehat(): void
    {
        $k = $this->validasiDenganSatuSehat('3201000000000123')->kunjungan;

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertEqualsCanonicalizing(['sistol', 'diastol', 'berat_badan', 'tinggi_badan'], array_keys($k->ss_resources['observation']));
        $this->assertEqualsCanonicalizing(['imt', 'kelaikan', 'keperluan', 'klasifikasi_td'], array_keys($k->ss_resources['mcu']));
    }

    public function test_keperluan_gigi_dan_pendengaran_dikirim_dengan_kode_resmi(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', ['gigi_kondisi' => ['karies', 'kalkulus'], 'pendengaran_kanan' => 'normal', 'pendengaran_kiri' => 'campur_ringan']);
        $k = $m->kunjungan;

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertEqualsCanonicalizing(['imt', 'kelaikan', 'keperluan', 'klasifikasi_td', 'gigi_karies', 'gigi_kalkulus', 'dengar_kanan', 'dengar_kiri'], array_keys($k->ss_resources['mcu']));

        $badan = fn (string $kode) => SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()
            ->map(fn ($l) => json_decode($l->request, true))->first(fn ($d) => ($d['code']['coding'][0]['code'] ?? '') === $kode);
        $this->assertSame('TK000660', $badan('TK000659')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('survey', $badan('TK000659')['category'][0]['coding'][0]['code']);
        $this->assertSame('245543004', $badan('278544002')['bodySite']['coding'][0]['code']);
        $this->assertSame('TK000700', collect(SatuSehatLog::where('method', 'POST')->get())->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($d) => ($d['code']['coding'][0]['code'] ?? '') === 'TK000698' && ($d['bodySite']['coding'][0]['code'] ?? '') === '89644007')['valueCodeableConcept']['coding'][0]['code']);

        $mulai = SatuSehatLog::where('method', 'POST')->count();
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertSame($mulai, SatuSehatLog::where('method', 'POST')->count());
    }

    public function test_visus_jauh_dikirim_sebagai_rasio_tanpa_koreksi_dan_bukan_pecahan_dilewati(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', ['visus_od' => '6/6', 'visus_os' => '6/7,5']);
        $k = $m->kunjungan;

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertEqualsCanonicalizing(['imt', 'kelaikan', 'keperluan', 'klasifikasi_td', 'visus_od', 'visus_os'], array_keys($k->ss_resources['mcu']));
        $badan = fn (string $kode) => SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()
            ->map(fn ($l) => json_decode($l->request, true))->first(fn ($d) => ($d['code']['coding'][0]['code'] ?? '') === $kode);
        $this->assertEquals(6, $badan('98505-1')['valueRatio']['numerator']['value']);
        $this->assertEquals(6, $badan('98505-1')['valueRatio']['denominator']['value']);
        $this->assertEquals(7.5, $badan('98504-4')['valueRatio']['denominator']['value']);
        $this->assertSame('m', $badan('98504-4')['valueRatio']['numerator']['code']);

        $mulai = SatuSehatLog::where('method', 'POST')->count();
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertSame($mulai, SatuSehatLog::where('method', 'POST')->count());
    }

    public function test_visus_bukan_pecahan_tidak_dikirim(): void
    {
        $k = $this->validasiDenganSatuSehat('3201000000000123', ['visus_od' => 'Normal', 'visus_os' => '6/0'])->kunjungan;

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertEqualsCanonicalizing(['imt', 'kelaikan', 'keperluan', 'klasifikasi_td'], array_keys($k->ss_resources['mcu']));
    }


    public function test_klasifikasi_tekanan_darah_dan_jenis_pelayanan_mcu_dikirim(): void
    {
        $k = $this->validasiDenganSatuSehat('3201000000000123', ['td' => '150/95'])->kunjungan;

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $obs = SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($d) => ($d['code']['coding'][0]['code'] ?? '') === '268607006');
        $this->assertSame('827069000', $obs['interpretation'][0]['coding'][0]['code']);
        $this->assertSame('vital-signs', $obs['category'][0]['coding'][0]['code']);
        $this->assertEquals([150, 95], [$obs['valueRatio']['numerator']['value'], $obs['valueRatio']['denominator']['value']]);
        $this->assertCount(2, $obs['derivedFrom']);

        $enc = SatuSehatLog::where('method', 'POST')->where('endpoint', 'Encounter')->get()->map(fn ($l) => json_decode($l->request, true))->first();
        $this->assertSame('TK000322', $enc['serviceType']['coding'][0]['code']);
    }

    public function test_klasifikasi_tekanan_darah_sistolik_terisolasi_dan_derajat_tiga(): void
    {
        $badan = fn () => SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($d) => ($d['code']['coding'][0]['code'] ?? '') === '268607006');

        $this->validasiDenganSatuSehat('3201000000000123', ['td' => '150/80']);
        $this->assertSame('56218007', $badan()['interpretation'][0]['coding'][0]['code']);
    }

    public function test_klasifikasi_tekanan_darah_derajat_tiga(): void
    {
        $this->validasiDenganSatuSehat('3201000000000123', ['td' => '185/95']);
        $obs = SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($d) => ($d['code']['coding'][0]['code'] ?? '') === '268607006');
        $this->assertSame('OI000042', $obs['interpretation'][0]['coding'][0]['code']);
    }


    private function obsMcu(string $kode): ?array
    {
        return SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($d) => ($d['code']['coding'][0]['code'] ?? '') === $kode);
    }

    public function test_pendidikan_status_bekerja_dan_pajanan_dikirim_dengan_kode_resmi(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [], [
            'pendidikan' => 'slta', 'status_bekerja' => 'bekerja', 'satuan_kerja' => 'Bagian Produksi', 'lama_bekerja' => 'tahun_1_5',
            'pajanan_fisika' => 'ya', 'pajanan_fisika_opsi' => ['bising', 'lain'], 'pajanan_fisika_ket' => 'Getaran mesin press',
            'pajanan_kimia' => 'tidak', 'pajanan_kimia_opsi' => ['silika'],
        ], 'PT Maju Jaya');
        $k = $m->kunjungan;

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertEqualsCanonicalizing(['imt', 'kelaikan', 'keperluan', 'klasifikasi_td', 'pendidikan', 'status_bekerja', 'pajanan_fisika'], array_keys($k->ss_resources['mcu']));

        $this->assertSame('LA38-5', $this->obsMcu('82589-3')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('social-history', $this->obsMcu('82589-3')['category'][0]['coding'][0]['code']);

        $kerja = $this->obsMcu('67875-5');
        $this->assertSame('224363007', $kerja['valueCodeableConcept']['coding'][0]['code']);
        $komp = collect($kerja['component'])->keyBy(fn ($c) => $c['code']['coding'][0]['code']);
        $this->assertSame('PT Maju Jaya', $komp['398321007']['valueString']);
        $this->assertSame('Bagian Produksi', $komp['TK000653']['valueString']);
        $this->assertSame('TK000656', $komp['TK000654']['valueCodeableConcept']['coding'][0]['code']);

        $fisika = $this->obsMcu('78621006');
        $this->assertEqualsCanonicalizing(['78427001', '74964007'], collect($fisika['component'])->pluck('code.coding.0.code')->all());
        $this->assertTrue(collect($fisika['component'])->every(fn ($c) => $c['valueBoolean'] === true));
        $this->assertSame('Getaran mesin press', $fisika['note'][0]['text']);
        $this->assertNull($this->obsMcu('102436002'), 'pajanan yang dijawab tidak tidak boleh dikirim');
    }

    public function test_tidak_bekerja_dikirim_tanpa_institusi_dan_pilihan_pajanan_dibuang(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [], [
            'status_bekerja' => 'tidak', 'satuan_kerja' => 'Produksi', 'lama_bekerja' => 'lebih_10',
        ], 'PT Maju Jaya');

        $this->assertSame('terkirim', $m->kunjungan->ss_status, (string) $m->kunjungan->ss_error);
        $kerja = $this->obsMcu('67875-5');
        $this->assertSame('LA17956-6', $kerja['valueCodeableConcept']['coding'][0]['code']);
        $this->assertArrayNotHasKey('component', $kerja);
        $this->assertArrayNotHasKey('satuan_kerja', $m->anamnesis);
        $this->assertArrayNotHasKey('lama_bekerja', $m->anamnesis);
        $this->assertNull($this->obsMcu('82589-3'), 'pendidikan kosong tidak boleh dikirim');
    }


    public function test_riwayat_kebiasaan_dikirim_dengan_kode_resmi(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [], [
            'merokok_status' => 'ya', 'merokok_tahun' => 10, 'merokok_batang' => 12,
            'vape_status' => 'tidak', 'alkohol_status' => 'berhenti', 'aktivitas_fisik' => 'kurang',
        ]);

        $this->assertSame('terkirim', $m->kunjungan->ss_status, (string) $m->kunjungan->ss_error);
        $this->assertEqualsCanonicalizing(['imt', 'kelaikan', 'keperluan', 'klasifikasi_td', 'merokok', 'merokok_tahun', 'merokok_batang', 'brinkman', 'vape', 'alkohol', 'aktivitas_fisik'], array_keys($m->kunjungan->ss_resources['mcu']));

        $this->assertSame('77176002', $this->obsMcu('72166-2')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('social-history', $this->obsMcu('72166-2')['category'][0]['coding'][0]['code']);
        $tahun = $this->obsMcu('228487000');
        $this->assertEquals(10, $tahun['valueQuantity']['value']);
        $this->assertSame('a', $tahun['valueQuantity']['code']);
        $batang = $this->obsMcu('67744-3');
        $this->assertEquals([12, 1], [$batang['valueRatio']['numerator']['value'], $batang['valueRatio']['denominator']['value']]);
        $this->assertSame('{#}', $batang['valueRatio']['numerator']['code']);
        $brinkman = SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($d) => ($d['valueQuantity']['code'] ?? '') === '{index}');
        $this->assertSame('http://loinc.org', $brinkman['code']['coding'][0]['system'], 'sandbox menolak 72166-2 di sistem SNOMED');
        $this->assertSame('72166-2', $brinkman['code']['coding'][0]['code']);
        $this->assertEquals(120, $brinkman['valueQuantity']['value']);
        $this->assertSame('230060001', $brinkman['interpretation'][0]['coding'][0]['code']);
        $this->assertCount(2, $brinkman['derivedFrom']);
        $this->assertSame('1137690000', $this->obsMcu('105045-9')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('82581004', $this->obsMcu('11331-6')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('43994002', $this->obsMcu('68130003')['valueCodeableConcept']['coding'][0]['code']);

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($m->kunjungan->fresh());
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak boleh membuat data ganda');
    }

    public function test_tidak_merokok_membuang_lama_dan_batang_serta_tidak_mengirimnya(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [], ['merokok_status' => 'tidak', 'merokok_tahun' => 5, 'merokok_batang' => 3, 'aktivitas_fisik' => 'cukup']);

        $this->assertArrayNotHasKey('merokok_tahun', $m->anamnesis);
        $this->assertArrayNotHasKey('merokok_batang', $m->anamnesis);
        $this->assertSame('8392000', $this->obsMcu('72166-2')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertNull($this->obsMcu('228487000'));
        $this->assertNull($this->obsMcu('67744-3'));
        $this->assertSame('TK000687', $this->obsMcu('68130003')['valueCodeableConcept']['coding'][0]['code']);
    }

    public function test_skrining_tb_dikirim_hanya_pertanyaan_yang_dijawab(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [], ['tb_1' => 'ya', 'tb_2' => 'tidak', 'tb_5' => 'ya']);

        $this->assertSame('terkirim', $m->kunjungan->ss_status, (string) $m->kunjungan->ss_error);
        $this->assertArrayHasKey('tb', $m->kunjungan->ss_resources['mcu']);
        $qr = SatuSehatLog::where('method', 'POST')->where('endpoint', 'QuestionnaireResponse')->get()->map(fn ($l) => json_decode($l->request, true))->last();
        $this->assertSame('https://fhir.kemkes.go.id/Questionnaire/Q0045', $qr['questionnaire']);
        $this->assertSame(['1', '2', '5'], collect($qr['item'])->pluck('linkId')->all());
        $this->assertSame([true, false, true], collect($qr['item'])->map(fn ($i) => $i['answer'][0]['valueBoolean'])->all());

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($m->kunjungan->fresh());
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak boleh membuat data ganda');
    }

    public function test_tanpa_jawaban_tb_tidak_ada_kuesioner_dikirim(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123');

        $this->assertArrayNotHasKey('tb', $m->kunjungan->ss_resources['mcu']);
        $this->assertSame(0, SatuSehatLog::where('method', 'POST')->where('endpoint', 'QuestionnaireResponse')->count());
    }

    public function test_keperluan_tanpa_padanan_resmi_dikirim_sebagai_lain_lain_dengan_tulisan(): void
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        $m = $this->validasiDenganSatuSehat('3201000000000123');
        $m->update(['keperluan' => 'sekolah']);
        $k = $m->kunjungan->fresh();
        $ss = $k->ss_resources;
        unset($ss['mcu']['keperluan']);
        $k->update(['ss_resources' => $ss]);
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k->fresh());

        $d = SatuSehatLog::where('method', 'POST')->get()->map(fn ($l) => json_decode($l->request, true))
            ->filter(fn ($d) => ($d['code']['coding'][0]['code'] ?? '') === 'TK000659')->last();
        $this->assertSame('74964007', $d['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('Sekolah / kuliah', $d['note'][0]['text']);
    }

    public function test_gagal_kirim_satusehat_tidak_membatalkan_validasi_mcu(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000000');

        $this->assertTrue($m->tervalidasi());
        $this->assertSame('gagal', $m->kunjungan->ss_status);
    }

    public function test_pemeriksaan_fisik_rinci_dikirim_dengan_kode_resmi(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', [
            'buta_warna' => 'parsial', 'visus_od' => '6/6',
            'rinci' => [
                'mata_palpebra_kanan' => 'normal', 'mata_konjungtiva_kiri' => 'abnormal', 'mata_visus_dekat_kanan' => 'j2',
                'mata_kesimpulan_visus' => 'miopia', 'mata_tio_kanan' => '15.5', 'mata_tioint_kanan' => 'meningkat', 'mulut_lidah' => 'deviasi', 'mulut_gusi' => 'normal',
                'mata_refjauh_kanan_sph' => '-1.5', 'mata_refjauh_kanan_cyl' => '-0.5', 'mata_refjauh_kanan_axis' => '90', 'mata_refdekat_kiri' => '1.25',
                'telinga_serumen_kanan' => 'sebagian', 'hidung_septum' => 'deviasi', 'hidung_sinus' => 'nyeri', 'mulut_tonsil_kiri' => 'abnormal', 'wajah_wajah' => 'tidak',
            ],
        ]);
        $k = $m->kunjungan;

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $palpebra = $this->obsMcu('363929009');
        $this->assertSame('721066003', $palpebra['bodySite']['coding'][0]['code']);
        $this->assertSame('17621005', $palpebra['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('67548002', $this->obsMcu('32424-4')['bodySite']['coding'][0]['code']);
        $this->assertSame('263654008', $this->obsMcu('32424-4')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('260252003', $this->obsMcu('98502-8')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('57190000', $this->obsMcu('TK000690')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertCount(2, $this->obsMcu('TK000690')['derivedFrom'], 'kesimpulan visus menunjuk visus jauh kanan dan visus dekat kanan');
        $this->assertSame(15.5, $this->obsMcu('79892-6')['valueQuantity']['value']);
        $this->assertSame('112222000', $this->obsMcu('79892-6')['interpretation'][0]['coding'][0]['code']);
        $this->assertSame('21974007', $this->obsMcu('32483-0')['bodySite']['coding'][0]['code']);
        $this->assertSame('249316004', $this->obsMcu('32483-0')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('113279002', $this->obsMcu('249410009')['bodySite']['coding'][0]['code']);
        $this->assertSame('Sph -1.5 Cyl -0.5 Axis 90', $this->obsMcu('386714003')['valueString']);
        $this->assertCount(3, $this->obsMcu('386714003')['component']);
        $this->assertSame(1.25, $this->obsMcu('386711006')['component'][0]['valueQuantity']['value']);
        $this->assertSame('LA6751-7', $this->obsMcu('88341-3')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('249316004', $this->obsMcu('32457-4')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('TK000697', $this->obsMcu('TK000696')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('15058008', $this->obsMcu('32482-2')['bodySite']['coding'][0]['code']);
        $this->assertSame('4128009', $this->obsMcu('32432-7')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('1208840000', $this->obsMcu('193683001')['valueCodeableConcept']['coding'][0]['code']);

        $kirim = SatuSehatLog::where('method', 'POST')->count();
        app(SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertSame($kirim, SatuSehatLog::where('method', 'POST')->count(), 'kirim ulang tidak membuat data dobel');
    }

    public function test_pemeriksaan_fisik_rinci_kosong_tidak_mengirim_apa_pun(): void
    {
        $m = $this->validasiDenganSatuSehat('3201000000000123', ['rinci' => ['mata_palpebra_kanan' => '', 'hidung_luar' => '']]);

        $this->assertSame([], array_filter(array_keys($m->kunjungan->ss_resources['mcu']), fn ($x) => str_starts_with($x, 'r_')));
        $this->assertArrayNotHasKey('rinci', $m->fisik ?? []);
    }

    public function test_pemeriksaan_fisik_rinci_menolak_pilihan_di_luar_daftar(): void
    {
        $this->daftar([$this->pasien('Dani')], $this->umum)->assertSessionHasNoErrors();
        $m = McuPemeriksaan::latest('id')->firstOrFail();

        $this->actingAs($this->user('perawat'))->put("/mcu/{$m->id}", ['fisik' => ['tinggi' => 170, 'berat' => 70, 'td' => '120/80', 'rinci' => ['hidung_septum' => 'bengkok']]])
            ->assertSessionHasErrors('fisik.rinci.hidung_septum');
    }
}
