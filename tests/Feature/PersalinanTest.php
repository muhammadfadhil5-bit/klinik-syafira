<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Notifikasi;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Persalinan;
use App\Models\Poli;
use App\Models\User;
use App\Services\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PersalinanTest extends TestCase
{
    use RefreshDatabase;

    private Dokter $dokter;

    private Penjamin $umum;

    private User $bidan;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi', 'persalinan']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Obgyn', 'tarif_konsul' => 100000, 'jam_praktek' => '08:00-12:00']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->bidan = $this->user('bidan');
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    /** @param  array<string, mixed>  $extra */
    private function datang(array $extra = []): Persalinan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/persalinan/daftar', $extra + [
            'mode' => 'baru', 'nama' => 'Siti Aminah', 'tanggal_lahir' => '1998-03-10', 'no_kk' => '3201234567890001', 'alamat' => 'Jl. Melati 5',
            'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'keluhan' => 'Kenceng-kenceng teratur', 'cara_datang' => 'keluarga',
            'gravida' => 2, 'para' => 1, 'abortus' => 0, 'hpht' => today()->subDays(275)->toDateString(), 'ketuban' => 'utuh',
        ])->assertSessionHasNoErrors();

        return Persalinan::latest('id')->firstOrFail();
    }

    public function test_alur_kala_satu_sampai_selesai_dengan_bayi_jadi_pasien(): void
    {
        Carbon::setTestNow(today()->setTime(2, 0)); // tengah malam, di luar jam praktek
        $p = $this->datang();
        $k = $p->kunjungan;
        $this->assertTrue($k->poli->vk);
        $this->assertSame('vk', $k->sumber);
        $this->assertSame('P', $k->pasien->jenis_kelamin);
        $this->assertSame('kala1', $p->status);
        $this->assertSame('G2P1A0', $p->gpa());
        $this->assertSame('39 minggu 2 hari', $p->usiaKehamilan());
        $this->assertTrue($p->hpl->equalTo(today()->subDays(275)->addDays(280)));
        $this->assertDatabaseHas('notifikasis', ['role' => 'bidan', 'jenis' => 'persalinan']);

        $obs = fn (array $d) => $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/observasi", $d);
        $obs(['waktu' => now()->format('Y-m-d H:i'), 'djj' => 140, 'pembukaan' => 4, 'penurunan' => 4, 'his_per_10' => 3, 'his_detik' => 35, 'td_sistolik' => 120, 'td_diastolik' => 80])->assertSessionHasNoErrors();
        $obs(['waktu' => now()->format('Y-m-d H:i')])->assertSessionHasErrors('djj');
        Carbon::setTestNow(now()->addHours(4));
        $obs(['waktu' => now()->format('Y-m-d H:i'), 'pembukaan' => 3])->assertSessionHasErrors('pembukaan');
        $obs(['waktu' => now()->format('Y-m-d H:i'), 'djj' => 145, 'pembukaan' => 10, 'penurunan' => 1])->assertSessionHasNoErrors();
        $this->assertSame('kala2', $p->fresh()->status);
        $this->assertNotNull($p->fresh()->lengkap_at);

        // Belum boleh ditutup sebelum kala IV (kecuali rujuk)
        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/selesai", ['disposisi' => 'pulang', 'keadaan_ibu' => 'baik'])->assertSessionHasErrors('disposisi');

        Carbon::setTestNow(now()->addMinutes(40));
        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/bayi", [
            'lahir_at' => now()->format('Y-m-d H:i'), 'jenis_kelamin' => 'L', 'keadaan' => 'hidup', 'jenis_persalinan' => 'spontan',
            'berat_gram' => 3200, 'panjang_cm' => 49, 'apgar_1' => 8, 'apgar_5' => 9, 'imd' => 1, 'vit_k' => 1, 'hb0' => 1,
        ])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame('kala3', $p->status);
        $this->assertSame(40, $p->lamaKala()['kala2']);
        $bayi = $p->bayis->first();
        $this->assertSame('By. Ny. Siti Aminah', $bayi->pasien->nama);
        $this->assertSame('3201234567890001', $bayi->pasien->no_kk);
        $this->assertSame(today()->toDateString(), $bayi->pasien->tanggal_lahir->toDateString());
        $this->assertDatabaseMissing('notifikasis', ['level' => 'darurat']);

        Carbon::setTestNow(now()->addMinutes(10));
        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/kala", ['kejadian' => 'plasenta', 'waktu' => now()->format('Y-m-d H:i'), 'plasenta_lengkap' => 1, 'laserasi' => 1, 'perdarahan_ml' => 200])
            ->assertSessionHasNoErrors();
        $this->assertSame('kala4', $p->fresh()->status);
        $this->assertSame(10, $p->fresh()->lamaKala()['kala3']);

        $obs(['waktu' => now()->format('Y-m-d H:i'), 'td_sistolik' => 110, 'td_diastolik' => 70, 'nadi' => 88, 'kontraksi_uterus' => 'baik', 'perdarahan_ml' => 50])->assertSessionHasNoErrors();
        $this->actingAs($this->bidan)->get("/persalinan/{$p->id}")->assertOk()->assertSee('Pemantauan kala IV')->assertSee('By. Ny. Siti Aminah')
            ->assertSee('Grafik pembukaan serviks')->assertSee('pembukaan 10 cm');
        $this->actingAs($this->user('pendaftaran'))->get('/persalinan/daftar')->assertOk()->assertSee('Gravida');

        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/selesai", ['disposisi' => 'nifas', 'keadaan_ibu' => 'baik'])->assertRedirect(route('pemeriksaan.edit', $k));
        $p->refresh();
        $this->assertSame('selesai', $p->status);
        $this->assertSame($this->bidan->id, $p->penolong_id);
        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/observasi", ['waktu' => now()->format('Y-m-d H:i'), 'djj' => 140])->assertSessionHasErrors('status');

        // Bidan menyelesaikan pemeriksaan → tagihan kasir
        $this->actingAs($this->bidan)->get(route('pemeriksaan.edit', $k))->assertOk()->assertSee('Partograf & kala', false);
        $icd = Icd10::create(['kode' => 'O80', 'nama' => 'Persalinan spontan tunggal']);
        $this->actingAs($this->bidan)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai'])
            ->assertSessionHasNoErrors();
        $this->assertSame('kasir', $k->fresh()->status);
        $this->actingAs($this->user('kasir'))->get("/persalinan/{$p->id}/cetak")->assertOk()->assertSee('Partograf')->assertSee('G2P1A0');
        Carbon::setTestNow();
    }

    public function test_tanda_bahaya_garis_waspada_dan_bayi_asfiksia(): void
    {
        Carbon::setTestNow(today()->setTime(8, 0));
        $p = $this->datang();
        $obs = fn (array $d) => $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/observasi", $d + ['waktu' => now()->format('Y-m-d H:i')]);
        $obs(['pembukaan' => 4, 'djj' => 140])->assertSessionHasNoErrors();
        Carbon::setTestNow(now()->addHours(4));
        $obs(['pembukaan' => 5, 'djj' => 100])->assertSessionHas('error');

        $p->refresh()->load('observasis');
        $this->assertTrue($p->melewatiGarisWaspada());
        $this->assertContains('DJJ 100', $p->tandaBahaya());
        $this->assertSame(2, Notifikasi::where('level', 'darurat')->count()); // bidan + dokter
        $this->actingAs($this->bidan)->get('/persalinan')->assertOk()->assertSee('Melewati garis waspada')->assertSee('Siti Aminah');

        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/bayi", [
            'lahir_at' => now()->format('Y-m-d H:i'), 'jenis_kelamin' => 'P', 'keadaan' => 'hidup', 'jenis_persalinan' => 'vakum',
            'berat_gram' => 2300, 'apgar_1' => 3, 'apgar_5' => 5,
        ])->assertSessionHasNoErrors();
        $b = $p->bayis()->first();
        $this->assertSame('BBLR', $b->kategoriBerat());
        $this->assertSame('Asfiksia sedang', $b->asfiksia());
        $this->assertDatabaseHas('notifikasis', ['level' => 'darurat', 'pesan' => 'Asfiksia sedang · BBLR 2300 g']);
        Carbon::setTestNow();
    }

    public function test_validasi_akses_dan_rujuk(): void
    {
        $pria = Pasien::create(['no_rm' => 'A-000900', 'nama' => 'Tn. B', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $this->actingAs($this->user('pendaftaran'))->post('/persalinan/daftar', [
            'mode' => 'lama', 'pasien_id' => $pria->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
            'keluhan' => 'x', 'cara_datang' => 'sendiri', 'gravida' => 1, 'para' => 0, 'abortus' => 0, 'ketuban' => 'utuh',
        ])->assertSessionHasErrors('pasien_id');
        $this->actingAs($this->user('pendaftaran'))->post('/persalinan/daftar', [
            'mode' => 'baru', 'nama' => 'Ny. C', 'tanggal_lahir' => '2000-01-01', 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
            'keluhan' => 'x', 'cara_datang' => 'sendiri', 'gravida' => 2, 'para' => 1, 'abortus' => 1, 'ketuban' => 'utuh',
        ])->assertSessionHasErrors('abortus');

        $p = $this->datang();
        // Ibu yang masih aktif tidak bisa didaftar dua kali
        $this->actingAs($this->user('pendaftaran'))->post('/persalinan/daftar', [
            'mode' => 'lama', 'pasien_id' => $p->kunjungan->pasien_id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
            'keluhan' => 'x', 'cara_datang' => 'sendiri', 'gravida' => 2, 'para' => 1, 'abortus' => 0, 'ketuban' => 'utuh',
        ])->assertSessionHasErrors('pasien_id');

        // Unit VK tidak muncul di loket rawat jalan / antrean; pendaftaran tidak bisa membuka partograf
        $vk = Poli::unitVk();
        $this->assertFalse(Poli::tersedia()->whereKey($vk->id)->exists());
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $p->kunjungan->pasien_id, 'poli_id' => $vk->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasErrors();
        try {
            Booking::pastikanPoliBolehDipakai($vk->id, $this->umum->id);
            $this->fail('Unit VK tidak boleh dipakai di pendaftaran poli.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('menu Persalinan', $e->getMessage());
        }
        $this->actingAs($this->user('pendaftaran'))->get("/persalinan/{$p->id}")->assertForbidden();
        $this->actingAs($this->user('kasir'))->get('/persalinan')->assertForbidden();

        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/selesai", ['disposisi' => 'rujuk', 'keadaan_ibu' => 'baik'])->assertSessionHasErrors('catatan');
        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/selesai", ['disposisi' => 'rujuk', 'keadaan_ibu' => 'baik', 'catatan' => 'RSUD — partus lama'])->assertSessionHasNoErrors();
        $this->assertSame('rujuk', $p->fresh()->status);

        // Layanan dimatikan → menu & halaman hilang
        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        Outlet::lupakanAktif();
        $this->actingAs($this->bidan)->get('/persalinan')->assertNotFound();
        $this->actingAs($this->bidan)->get('/dashboard')->assertOk()->assertDontSee(route('persalinan.index'));
    }

    public function test_data_persalinan_ibu_dikirim_ke_satusehat_tanpa_ganda(): void
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        $this->dokter->update(['nik' => '3201000000000011']);
        $p = $this->datang(['nik' => '3201000000000123']);
        $p->update(['kala1_at' => now()->subHours(6), 'lengkap_at' => now(), 'lahir_at' => now(), 'plasenta_at' => now(), 'jenis_persalinan' => 'spontan', 'keadaan_ibu' => 'baik', 'penolong_id' => $this->bidan->id]);

        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$p->kunjungan_id}", [
            'aksi' => 'selesai', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => Icd10::create(['kode' => 'O80.9', 'nama' => 'Single spontaneous delivery'])->id, 'jenis' => 'primer']],
        ])->assertSessionHasNoErrors();
        $k = $p->kunjungan->fresh();
        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);

        $kode = fn () => \App\Models\SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()
            ->map(fn ($l) => json_decode($l->request, true)['code']['coding'][0]['code'])->all();
        $this->assertEqualsCanonicalizing(['18185-9', '93857-1', '11996-6', '11977-6', '69043-8', '57071-3', '249120008', '249160009', 'OC000018', 'OC000019', '249197004', 'OC000013'], $kode());

        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertCount(12, $kode());
    }

    /**
     * Persalinan selesai lalu terkirim (simulator); atribut persalinan bisa ditimpa.
     *
     * @param  array<string, mixed>  $atribut
     */
    private function persalinanTerkirim(array $atribut): \App\Models\Kunjungan
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        $this->dokter->update(['nik' => '3201000000000011']);
        $p = $this->datang(['nik' => '3201000000000123']);
        $p->update($atribut + ['kala1_at' => now()->subHours(6), 'lengkap_at' => now(), 'lahir_at' => now(), 'plasenta_at' => now(), 'jenis_persalinan' => 'spontan',
            'keadaan_ibu' => 'baik', 'penolong_id' => $this->bidan->id]);

        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$p->kunjungan_id}", [
            'aksi' => 'selesai', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => Icd10::create(['kode' => 'O80.9', 'nama' => 'Single spontaneous delivery'])->id, 'jenis' => 'primer']],
        ])->assertSessionHasNoErrors();

        return $p->kunjungan->fresh();
    }

    /** @return list<string> kode Observation yang terkirim */
    private function kodeObservasiTerkirim(): array
    {
        return \App\Models\SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()
            ->map(fn ($l) => json_decode($l->request, true)['code']['coding'][0]['code'])->all();
    }

    /** Spec penyelesaian T1, skenario 2: kode resmi tidak ada, maka resource tidak dikirim dan alasannya tercatat. */
    public function test_keadaan_ibu_komplikasi_tidak_dikirim_karena_tidak_ada_kode_resmi(): void
    {
        $k = $this->persalinanTerkirim(['keadaan_ibu' => 'komplikasi']);

        $this->assertSame('sebagian', $k->ss_status);
        $this->assertStringContainsString('keadaan ibu', (string) $k->ss_error);
        $kode = $this->kodeObservasiTerkirim();
        $this->assertNotContains('249197004', $kode);
        $this->assertContains('249120008', $kode, 'data persalinan lain tetap terkirim');

        $sebelum = count($kode);
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertCount($sebelum, $this->kodeObservasiTerkirim(), 'kirim ulang tidak menambah resource');
    }

    public function test_keadaan_ibu_meninggal_tidak_dikirim_karena_tidak_ada_kode_resmi(): void
    {
        $k = $this->persalinanTerkirim(['keadaan_ibu' => 'meninggal']);

        $this->assertSame('sebagian', $k->ss_status);
        $this->assertStringContainsString('keadaan ibu', (string) $k->ss_error);
        $this->assertNotContains('249197004', $this->kodeObservasiTerkirim());
    }

    /** @return array<string, mixed>|null Observation terkirim dengan kode tertentu */
    private function observasiPersalinan(string $kode): ?array
    {
        return \App\Models\SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))
            ->first(fn ($o) => $o['code']['coding'][0]['code'] === $kode);
    }

    /** Spec Tahap 1 B3 (Playbook INC Lampiran 1): pilihan keadaan ibu aplikasi = tujuh pilihan resmi, plus "komplikasi" dan "meninggal" yang tidak dikirim. */
    public function test_keadaan_ibu_rinci_sama_dengan_lampiran_1_dan_pilihan_lama_tetap_ada(): void
    {
        $this->assertSame(['baik' => ['102514002', 'Well female adult'], 'sakit' => ['39104002', 'Illness'], 'perdarahan' => ['47821001', 'Postpartum hemorrhage'],
            'demam' => ['386661006', 'Fever'], 'kejang' => ['91175000', 'Seizure'], 'lokhia' => ['249215002', 'Odor of lochia'], 'lain' => ['74964007', 'Other']], config('satusehat_inc.keadaan_ibu'));
        $this->assertSame([], array_diff(['baik', 'komplikasi', 'meninggal'], array_keys(Persalinan::KEADAAN_IBU)), 'pilihan lama tetap ada');
        $this->assertSame([], array_diff(array_keys(config('satusehat_inc.keadaan_ibu')), array_keys(Persalinan::KEADAAN_IBU)), 'setiap pilihan resmi ada di aplikasi');
    }

    public function test_keadaan_ibu_perdarahan_dikirim_dengan_kode_lampiran_1(): void
    {
        $k = $this->persalinanTerkirim(['keadaan_ibu' => 'perdarahan']);

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $o = $this->observasiPersalinan('249197004');
        $this->assertSame(['system' => 'http://snomed.info/sct', 'code' => '47821001', 'display' => 'Postpartum hemorrhage'], $o['valueCodeableConcept']['coding'][0]);
        $this->assertSame('survey', $o['category'][0]['coding'][0]['code']);

        $sebelum = count($this->kodeObservasiTerkirim());
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertCount($sebelum, $this->kodeObservasiTerkirim(), 'kirim ulang tidak menambah resource');
    }

    public function test_form_selesai_menyimpan_keadaan_ibu_rinci_dan_jenis_penolong_serta_menolak_nilai_di_luar_daftar(): void
    {
        $p = $this->datang();
        $p->update(['status' => 'kala4', 'lengkap_at' => now(), 'lahir_at' => now(), 'plasenta_at' => now()]);

        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/selesai", ['disposisi' => 'nifas', 'keadaan_ibu' => 'dukun', 'jenis_penolong' => 'bidan'])->assertSessionHasErrors('keadaan_ibu');
        foreach (['dukun', 'keluarga', 'lainnya'] as $bukanNakes) {
            $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/selesai", ['disposisi' => 'nifas', 'keadaan_ibu' => 'baik', 'jenis_penolong' => $bukanNakes])->assertSessionHasErrors('jenis_penolong');
        }
        $this->actingAs($this->bidan)->post("/persalinan/{$p->id}/selesai", ['disposisi' => 'nifas', 'keadaan_ibu' => 'kejang', 'jenis_penolong' => 'dokter_spesialis'])->assertSessionHasNoErrors();

        $p->refresh();
        $this->assertSame(['kejang', 'dokter_spesialis'], [$p->keadaan_ibu, $p->jenis_penolong]);
    }

    public function test_layar_selesai_menampilkan_pilihan_keadaan_ibu_rinci_dan_jenis_penolong_hanya_tenaga_kesehatan(): void
    {
        $p = $this->datang();
        $p->update(['status' => 'kala4', 'lengkap_at' => now(), 'lahir_at' => now(), 'plasenta_at' => now(), 'penolong_id' => $this->bidan->id]);

        $html = $this->actingAs($this->bidan)->get("/persalinan/{$p->id}")->assertOk()->getContent();
        foreach (['Baik', 'Dengan komplikasi', 'Meninggal', 'Sakit', 'Perdarahan', 'Demam', 'Kejang', 'Lokhia berbau', 'Lain-lain'] as $keadaan) {
            $this->assertStringContainsString('>'.$keadaan.'</option>', $html);
        }
        $this->assertStringContainsString('Jenis penolong', $html);
        foreach (['Bidan', 'Dokter', 'Dokter spesialis kandungan'] as $jenis) {
            $this->assertStringContainsString('>'.$jenis.'</option>', $html);
        }
        foreach (['Dukun', 'Keluarga', 'Lainnya'] as $bukan) {
            $this->assertStringNotContainsString('>'.$bukan.'</option>', $html, 'bukan tenaga kesehatan klinik (keputusan D7)');
        }
        $this->assertMatchesRegularExpression('/<option value="bidan"[^>]*selected/', $html, 'dipilih dari peran petugas penolong');
    }

    /** Spec Tahap 1 B3 (Playbook INC Lampiran 2): jenis penolong tenaga kesehatan klinik; data lama tanpa jenis tetap dipetakan dari peran petugas. */
    public function test_jenis_penolong_dokter_spesialis_dikirim_dengan_kode_lampiran_2(): void
    {
        $this->assertSame(['bidan' => ['309453006', 'Registered midwife'], 'dokter' => ['309343006', 'Physician Occupation'], 'dokter_spesialis' => ['11935004', 'Obstetrician Occupation']],
            config('satusehat_inc.penolong'));

        $k = $this->persalinanTerkirim(['jenis_penolong' => 'dokter_spesialis']);

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $o = $this->observasiPersalinan('OC000013');
        $this->assertSame(['system' => 'http://snomed.info/sct', 'code' => '11935004', 'display' => 'Obstetrician Occupation'], $o['valueCodeableConcept']['coding'][0]);
    }

    public function test_jenis_penolong_kosong_memakai_peran_petugas_seperti_sebelumnya(): void
    {
        $k = $this->persalinanTerkirim(['jenis_penolong' => null]);

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertSame('309453006', $this->observasiPersalinan('OC000013')['valueCodeableConcept']['coding'][0]['code']);
    }

    /** Spec penyelesaian T1, skenario 3 (keputusan D1): sungsang tidak dikirim. */
    public function test_persalinan_sungsang_tidak_mengirim_data_cara_persalinan(): void
    {
        $k = $this->persalinanTerkirim(['jenis_persalinan' => 'sungsang']);

        $kode = $this->kodeObservasiTerkirim();
        $this->assertNotContains('57071-3', $kode, 'Observation cara persalinan tidak dikirim untuk sungsang');
        $this->assertStringContainsString('sungsang', (string) $k->ss_error);
        $this->assertContains('249197004', $kode, 'keadaan ibu baik tetap terkirim');
        foreach (\App\Models\SatuSehatLog::where('method', 'POST')->get() as $log) {
            $this->assertStringNotContainsStringIgnoringCase('sungsang', (string) $log->request);
        }
    }

    public function test_waktu_mulai_kala_satu_tersimpan_dan_tidak_boleh_setelah_pembukaan_lengkap(): void
    {
        $p = $this->datang();
        $isi = ['gravida' => 2, 'para' => 1, 'abortus' => 0, 'ketuban' => 'utuh'];

        $this->actingAs($this->bidan)->put("/persalinan/{$p->id}/obstetri", $isi + ['kala1_at' => now()->subHours(5)->format('Y-m-d H:i')])->assertSessionHasNoErrors();
        $this->assertNotNull($p->fresh()->kala1_at);

        $this->actingAs($this->bidan)->put("/persalinan/{$p->id}/obstetri", $isi + ['kala1_at' => now()->addHour()->format('Y-m-d H:i')])->assertSessionHasErrors('kala1_at');

        $p->update(['lengkap_at' => now()->subHours(2)]);
        $this->actingAs($this->bidan)->put("/persalinan/{$p->id}/obstetri", $isi + ['kala1_at' => now()->subHour()->format('Y-m-d H:i')])
            ->assertSessionHasErrors(['kala1_at' => 'Waktu mulai kala I tidak boleh setelah pembukaan lengkap.']);
    }
}
