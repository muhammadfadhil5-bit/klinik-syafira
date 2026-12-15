<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Pembayaran;
use App\Models\Tindakan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\User;
use App\Services\SatuSehat\SatuSehatClient;
use App\Services\SatuSehat\SatuSehatService;
use App\Services\SatuSehat\SatuSehatSimulator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SatuSehatTest extends TestCase
{
    use RefreshDatabase;

    private const ORG = '10000099';

    private Poli $poli;
    private Dokter $dokter;
    private Penjamin $umum;
    private Pasien $pasien;
    private Icd10 $icd;
    private User $dr;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => self::ORG]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nik' => '3201000000000123', 'nama' => 'Ahmad Fauzi', 'jenis_kelamin' => 'L',
            'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $this->umum->id]);
        $this->icd = Icd10::create(['kode' => 'I10', 'nama' => 'Hipertensi esensial']);
        $this->dr = User::create(['name' => 'dr', 'username' => 'dr', 'email' => 'dr@t.test', 'password' => 'password', 'role' => 'dokter']);
    }

    private function selesai(array $extra = []): Kunjungan
    {
        $u = User::create(['name' => 'l', 'username' => 'l'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
        $this->actingAs($u)->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id]);
        $k = Kunjungan::latest('id')->first();
        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", $extra + [
            'tekanan_darah' => '150/95', 'nadi' => 88, 'suhu' => 36.8, 'berat_badan' => 70, 'subjektif' => 'Pusing', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();

        return $k->fresh();
    }

    public function test_selesai_periksa_mengirim_encounter_condition_observation(): void
    {
        $k = $this->selesai();

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertNotNull($k->ss_encounter_id);
        $this->assertCount(1, $k->ss_resources['condition']);
        $this->assertEqualsCanonicalizing(['sistol', 'diastol', 'nadi', 'suhu', 'berat_badan'], array_keys($k->ss_resources['observation']));
        $this->assertTrue($k->ss_resources['finished']);

        // IHS & Location tersimpan untuk dipakai ulang
        $this->assertNotNull($this->pasien->fresh()->ihs_number);
        $this->assertNotNull($this->dokter->fresh()->ihs_number);
        $this->assertNotNull($this->poli->fresh()->ss_location_id);

        // Payload Encounter sesuai FHIR: class AMB, serviceProvider = organisasi, finished punya diagnosis
        $put = SatuSehatLog::where('method', 'PUT')->latest('id')->first();
        $enc = json_decode($put->request, true);
        $this->assertSame('finished', $enc['status']);
        $this->assertSame('AMB', $enc['class']['code']);
        $this->assertSame('Organization/'.self::ORG, $enc['serviceProvider']['reference']);
        $this->assertSame($k->no_registrasi, $enc['identifier'][0]['value']);
        $this->assertSame('Condition/'.$k->ss_resources['condition']['I10'], $enc['diagnosis'][0]['condition']['reference']);

        $obs = SatuSehatLog::where('endpoint', 'Observation')->get()->map(fn ($l) => json_decode($l->request, true));
        $sistol = $obs->first(fn ($o) => $o['code']['coding'][0]['code'] === '8480-6');
        $this->assertSame(150, $sistol['valueQuantity']['value']);
        $this->assertSame('mm[Hg]', $sistol['valueQuantity']['code']);

        // Token tidak pernah tercatat di log
        $this->assertSame(0, SatuSehatLog::where('response', 'like', '%access_token%')->orWhere('request', 'like', '%client_secret%')->count());
    }

    public function test_gagal_lalu_kirim_ulang_melanjutkan_tanpa_duplikasi(): void
    {
        // NIK berakhiran 0000 = pasien tidak ditemukan di SATUSEHAT
        $this->pasien->update(['nik' => '3201000000000000']);
        $k = $this->selesai();
        $this->assertSame('gagal', $k->ss_status);
        $this->assertStringContainsString('tidak ditemukan', $k->ss_error);
        $this->assertSame('kasir', $k->status, 'Kegagalan SATUSEHAT tidak menghambat pelayanan');

        // Perbaiki NIK, kirim ulang manual
        $this->pasien->update(['nik' => '3201000000000123']);
        $this->actingAs($this->dr)->post("/satusehat/kunjungan/{$k->id}")->assertSessionHas('success');
        $k->refresh();
        $this->assertSame('terkirim', $k->ss_status);

        // Kirim ulang lagi tidak membuat resource baru
        $jumlah = SatuSehatLog::where('method', 'POST')->count();
        app(SatuSehatService::class)->kirimKunjungan($k);
        $this->assertSame($jumlah, SatuSehatLog::where('method', 'POST')->count());
    }

    public function test_dokter_tanpa_nik_ditolak_dengan_pesan_jelas(): void
    {
        $this->dokter->update(['nik' => null]);
        $k = $this->selesai();
        $this->assertSame('gagal', $k->ss_status);
        $this->assertStringContainsString('NIK dr. Uji belum diisi', $k->ss_error);
    }

    public function test_draf_tidak_dikirim(): void
    {
        $u = User::create(['name' => 'l', 'username' => 'lx', 'email' => 'lx@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
        $this->actingAs($u)->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id]);
        $k = Kunjungan::latest('id')->first();
        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", ['subjektif' => 'x', 'tindak_lanjut' => 'pulang', 'aksi' => 'simpan']);
        $this->assertNull($k->fresh()->ss_status);
        $this->assertSame(0, SatuSehatLog::count());
    }

    public function test_autentikasi_salah_dan_token_dicache(): void
    {
        $cfg = config('satusehat');
        $sim = new SatuSehatSimulator(array_merge($cfg, ['client_id' => 'benar', 'client_secret' => 'benar']));

        $salah = new SatuSehatClient(array_merge($cfg, ['client_id' => 'benar', 'client_secret' => 'salah']), $sim);
        try {
            $salah->token();
            $this->fail('Harus gagal');
        } catch (\App\Services\SatuSehat\SatuSehatException $e) {
            $this->assertStringContainsString('Autentikasi SATUSEHAT gagal (401)', $e->getMessage());
        }

        $benar = new SatuSehatClient(array_merge($cfg, ['client_id' => 'benar', 'client_secret' => 'benar']), $sim);
        $this->assertSame($benar->token(), $benar->token());
        $this->assertSame(1, SatuSehatLog::where('endpoint', 'oauth2/accesstoken')->where('http_status', 200)->count());

        $kosong = new SatuSehatClient(array_merge($cfg, ['client_id' => '', 'client_secret' => '']), $sim);
        $this->expectExceptionMessage('Kredensial SATUSEHAT belum lengkap');
        $kosong->token();
    }

    public function test_halaman_dan_hak_akses(): void
    {
        $k = $this->selesai();
        $admin = User::create(['name' => 'a', 'username' => 'a', 'email' => 'a@t.test', 'password' => 'password', 'role' => 'admin']);

        $this->actingAs($this->dr)->get('/satusehat')->assertOk()->assertSee('Ahmad Fauzi')->assertSee('Mode SIMULASI');
        $this->actingAs($this->dr)->get('/satusehat/referensi')->assertForbidden();
        $this->actingAs($admin)->get('/satusehat/referensi')->assertOk()->assertSee(self::ORG);

        $kasir = User::create(['name' => 'k', 'username' => 'k', 'email' => 'k@t.test', 'password' => 'password', 'role' => 'kasir']);
        $this->actingAs($kasir)->get('/satusehat')->assertForbidden();
        $this->actingAs($kasir)->post("/satusehat/kunjungan/{$k->id}")->assertForbidden();

        // Pemetaan: NIK dokter divalidasi; ganti NIK menghapus IHS lama
        $this->actingAs($admin)->put('/satusehat/referensi', ['nik' => [$this->dokter->id => '123']])->assertSessionHasErrors('nik.'.$this->dokter->id);
        $lama = $this->dokter->fresh()->ihs_number;
        $this->actingAs($admin)->put('/satusehat/referensi', [
            'nik' => [$this->dokter->id => '3201000000000099'], 'ihs' => [$this->dokter->id => $lama],
        ])->assertSessionHasNoErrors();
        $this->assertNull($this->dokter->fresh()->ihs_number);

        $this->actingAs($admin)->post('/satusehat/referensi/sinkron')->assertSessionHas('success');
        $this->assertNotNull($this->dokter->fresh()->ihs_number);
    }

    public function test_cek_ihs_pasien_dari_halaman_pasien(): void
    {
        $perawat = User::create(['name' => 'p', 'username' => 'p', 'email' => 'p@t.test', 'password' => 'password', 'role' => 'perawat']);
        $this->actingAs($perawat)->get("/pasien/{$this->pasien->id}")->assertSee('Cek IHS Number');
        $this->actingAs($perawat)->post("/satusehat/pasien/{$this->pasien->id}")->assertSessionHas('success');
        $this->assertMatchesRegularExpression('/^P\d{11}$/', $this->pasien->fresh()->ihs_number);
    }

    private function resepTindakan(?string $kfa = '93000001', ?string $icd9 = '93.94'): array
    {
        $obat = Obat::create(['kode' => 'OB1', 'nama' => 'Amlodipine 5 mg', 'kfa_kode' => $kfa, 'satuan' => 'Tablet', 'harga_beli' => 400, 'harga_jual' => 700, 'stok' => 0]);
        $obat->mutasi(100, 'masuk', 'Stok awal');
        $tx = Tindakan::create(['kode' => 'T1', 'nama' => 'Nebulizer', 'icd9_kode' => $icd9, 'tarif' => 60000]);

        return [
            'tindakan' => [['tindakan_id' => $tx->id, 'qty' => 2]],
            'resep' => [['obat_id' => $obat->id, 'qty' => 30, 'aturan_pakai' => '1 x 1 pagi']],
        ];
    }

    private function payload(string $resource): array
    {
        return SatuSehatLog::where('endpoint', $resource)->where('method', 'POST')->get()->map(fn ($l) => json_decode($l->request, true))->all();
    }

    public function test_tindakan_dan_resep_terkirim_sebagai_procedure_dan_medication_request(): void
    {
        $k = $this->selesai($this->resepTindakan());

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertCount(1, $k->ss_resources['procedure']);
        $this->assertCount(1, $k->ss_resources['medication']);
        $this->assertCount(1, $k->ss_resources['medication_request']);
        $this->assertArrayNotHasKey('medication_dispense', $k->ss_resources, 'Belum diserahkan apotek');

        [$proc] = $this->payload('Procedure');
        $this->assertSame('http://hl7.org/fhir/sid/icd-9-cm', $proc['code']['coding'][0]['system']);
        $this->assertSame('93.94', $proc['code']['coding'][0]['code']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $proc['encounter']['reference']);
        $this->assertSame('I10', $proc['reasonCode'][0]['coding'][0]['code']);
        $this->assertSame('Dilakukan 2 kali', $proc['note'][0]['text']);

        [$med] = $this->payload('Medication');
        $this->assertSame(['system' => 'http://sys-ids.kemkes.go.id/kfa', 'code' => '93000001', 'display' => 'Amlodipine 5 mg'], $med['code']['coding'][0]);

        [$mr] = $this->payload('MedicationRequest');
        $this->assertSame('Medication/'.$k->ss_resources['medication'][array_key_first($k->ss_resources['medication'])], $mr['medicationReference']['reference']);
        $this->assertSame('1 x 1 pagi', $mr['dosageInstruction'][0]['text']);
        $this->assertSame(30, $mr['dispenseRequest']['quantity']['value']);
        $this->assertSame($k->resep->no_resep, $mr['identifier'][0]['value']);
        $this->assertStringStartsWith('Practitioner/', $mr['requester']['reference']);
    }

    public function test_penyerahan_obat_mengirim_medication_dispense(): void
    {
        $k = $this->selesai($this->resepTindakan());
        $k->resep->update(['status' => 'disiapkan']);
        Pembayaran::create(['no_invoice' => 'INV1', 'kunjungan_id' => $k->id, 'total' => 1, 'bayar' => 1, 'metode' => 'tunai']);

        $apoteker = User::create(['name' => 'ap', 'username' => 'ap', 'email' => 'ap@t.test', 'password' => 'password', 'role' => 'apoteker']);
        $this->actingAs($apoteker)->patch("/farmasi/{$k->resep->id}/serahkan")->assertSessionHas('success')->assertSessionMissing('warning');

        $k->refresh();
        $this->assertCount(1, $k->ss_resources['medication_dispense']);
        [$md] = $this->payload('MedicationDispense');
        $mrIds = $k->ss_resources['medication_request'];
        $this->assertSame('MedicationRequest/'.reset($mrIds), $md['authorizingPrescription'][0]['reference']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $md['context']['reference']);
        $this->assertSame(1, SatuSehatLog::where('endpoint', 'MedicationRequest')->count(), 'MedicationRequest tidak dikirim ulang');
        $this->assertSame(1, SatuSehatLog::where('endpoint', 'Encounter')->where('method', 'POST')->count(), 'Encounter tidak dikirim ulang');
    }

    public function test_tanpa_kode_kfa_atau_icd9_status_sebagian_lalu_dilengkapi(): void
    {
        $k = $this->selesai($this->resepTindakan(null, null));

        $this->assertSame('sebagian', $k->ss_status);
        $this->assertStringContainsString('Amlodipine 5 mg (kode KFA kosong)', $k->ss_error);
        $this->assertStringContainsString('Nebulizer (kode ICD-9-CM kosong)', $k->ss_error);
        $this->assertTrue($k->ss_resources['finished'], 'Data inti tetap terkirim');

        Obat::first()->update(['kfa_kode' => '93000001']);
        Tindakan::first()->update(['icd9_kode' => '93.94']);
        $this->actingAs($this->dr)->post("/satusehat/kunjungan/{$k->id}")->assertSessionHas('success');

        $k->refresh();
        $this->assertSame('terkirim', $k->ss_status);
        $this->assertNull($k->ss_error);
        $this->assertCount(1, $k->ss_resources['procedure']);
        $this->assertSame(1, SatuSehatLog::where('endpoint', 'Condition')->count(), 'Condition tidak dikirim ulang');
    }

    public function test_rencana_rawat_terkirim_sebagai_careplan_sekali(): void
    {
        $k = $this->selesai(['plan' => 'Kontrol tekanan darah, diet rendah garam']);

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        [$cp] = $this->payload('CarePlan');
        $this->assertSame(['system' => 'http://snomed.info/sct', 'code' => '736271009', 'display' => 'Outpatient care plan'], $cp['category'][0]['coding'][0]);
        $this->assertSame('Kontrol tekanan darah, diet rendah garam', $cp['description']);
        $this->assertSame('Rencana Rawat Pasien', $cp['title']);
        $this->assertSame('active', $cp['status']);
        $this->assertSame('plan', $cp['intent']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $cp['encounter']['reference']);
        $this->assertStringStartsWith('Patient/', $cp['subject']['reference']);
        $this->assertStringStartsWith('Practitioner/', $cp['author']['reference']);
        $this->assertNotEmpty($cp['created']);
        $this->assertNotEmpty($k->ss_resources['careplan']);

        app(SatuSehatService::class)->kirimKunjungan($k);
        $this->assertCount(1, $this->payload('CarePlan'), 'CarePlan tidak dikirim ulang');
    }

    public function test_rencana_rawat_kosong_tidak_dikirim(): void
    {
        $k = $this->selesai();

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertSame([], $this->payload('CarePlan'));
        $this->assertArrayNotHasKey('careplan', $k->ss_resources);
    }

    public function test_rencana_rawat_dikirim_setelah_resep(): void
    {
        $this->selesai($this->resepTindakan() + ['plan' => 'Minum obat teratur']);

        $id = fn (string $e) => SatuSehatLog::where('endpoint', $e)->where('method', 'POST')->value('id');
        $this->assertGreaterThan($id('MedicationRequest'), $id('CarePlan'), 'Kegagalan CarePlan tidak boleh menahan resep');
    }

    /** Playbook Resume Medis RJ bab 3: keluhan utama = Condition kategori chief-complaint, dan Encounter finished memuatnya dengan peran CC. */
    public function test_keluhan_utama_snomed_dikirim_sebagai_chief_complaint_dan_masuk_encounter_diagnosis_tanpa_dobel(): void
    {
        $k = $this->selesai($this->resepTindakan() + ['keluhan_snomed' => '386661006']);

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $c = collect($this->payload('Condition'))->first(fn ($c) => $c['category'][0]['coding'][0]['code'] === 'chief-complaint');
        $this->assertSame(['system' => 'http://terminology.kemkes.go.id', 'code' => 'chief-complaint', 'display' => 'Chief Complaint'], $c['category'][0]['coding'][0]);
        $this->assertSame(['system' => 'http://snomed.info/sct', 'code' => '386661006', 'display' => 'Fever'], $c['code']['coding'][0]);
        $this->assertSame('active', $c['clinicalStatus']['coding'][0]['code']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $c['encounter']['reference']);
        $this->assertNotEmpty($c['onsetDateTime']);
        $this->assertNotEmpty($k->ss_resources['keluhan']);
        $this->assertCount(1, $k->ss_resources['condition'], 'Keluhan bukan diagnosa kunjungan');

        $selesai = collect(SatuSehatLog::where('method', 'PUT')->where('endpoint', 'like', 'Encounter%')->get())->map(fn ($l) => json_decode($l->request, true))->last();
        $cc = collect($selesai['diagnosis'])->first(fn ($d) => $d['use']['coding'][0]['code'] === 'CC');
        $this->assertSame('Condition/'.$k->ss_resources['keluhan'], $cc['condition']['reference']);
        $this->assertSame(['http://terminology.hl7.org/CodeSystem/diagnosis-role', 'Chief Complaint'], [$cc['use']['coding'][0]['system'], $cc['use']['coding'][0]['display']]);
        $this->assertSame(['DD'], collect($selesai['diagnosis'])->map(fn ($d) => $d['use']['coding'][0]['code'])->reject(fn ($kode) => $kode === 'CC')->unique()->values()->all(), 'diagnosa dokter tetap DD');
        $this->assertLessThan(SatuSehatLog::where('method', 'PUT')->where('endpoint', 'like', 'Encounter%')->max('id'), SatuSehatLog::where('endpoint', 'Condition')->max('id'), 'keluhan dikirim sebelum Encounter diselesaikan');

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(SatuSehatService::class)->kirimKunjungan($k);
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak membuat data ganda');
        $this->assertCount(2, $this->payload('Condition'));
    }

    /** Kunjungan yang sudah selesai sebelum aturan CC: pada pengiriman berikutnya Encounter diperbarui satu kali dengan CC. */
    public function test_encounter_lama_diperbarui_sekali_dengan_keluhan_utama(): void
    {
        $k = $this->selesai($this->resepTindakan() + ['keluhan_snomed' => '386661006']);
        $ids = $k->ss_resources;
        unset($ids['finished_cc']);
        $k->update(['ss_resources' => $ids]);
        $sebelum = SatuSehatLog::where('method', 'PUT')->where('endpoint', 'like', 'Encounter%')->count();

        app(SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertSame($sebelum + 1, SatuSehatLog::where('method', 'PUT')->where('endpoint', 'like', 'Encounter%')->count());
        app(SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertSame($sebelum + 1, SatuSehatLog::where('method', 'PUT')->where('endpoint', 'like', 'Encounter%')->count(), 'hanya satu kali');
    }

    /** Playbook Resume Medis RJ bab 26 (Tabel 32): Stabil, Tidak stabil, Perbaikan = Condition SNOMED CT kategori problem-list-item. */
    public function test_kondisi_saat_pulang_dikirim_sebagai_condition_snomed(): void
    {
        $k = $this->selesai($this->resepTindakan() + ['kondisi_pulang' => 'tidak_stabil']);

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $c = collect($this->payload('Condition'))->first(fn ($c) => ($c['code']['coding'][0]['code'] ?? '') === '162668006');
        $this->assertSame(['system' => 'http://snomed.info/sct', 'code' => '162668006', 'display' => "Patient's condition unstable"], $c['code']['coding'][0]);
        $this->assertSame('problem-list-item', $c['category'][0]['coding'][0]['code']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $c['encounter']['reference']);
        $this->assertNotEmpty($k->ss_resources['kondisi_pulang']);

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(SatuSehatService::class)->kirimKunjungan($k);
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak membuat data ganda');
    }

    public function test_kondisi_saat_pulang_opsional_dan_nilainya_divalidasi(): void
    {
        $k = $this->selesai($this->resepTindakan());
        $this->assertArrayNotHasKey('kondisi_pulang', $k->ss_resources);

        $u = User::create(['name' => 'k', 'username' => 'kdraf', 'email' => 'kdraf@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
        $this->actingAs($u)->post('/pendaftaran', ['pasien_id' => Pasien::create(['no_rm' => '000003', 'nama' => 'Draf Kondisi', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id])->id,
            'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id])->assertSessionHasNoErrors();
        $draf = Kunjungan::latest('id')->first();
        $this->actingAs($this->dr)->get("/pemeriksaan/{$draf->id}")->assertOk()->assertSee('Kondisi saat meninggalkan RS');
        $this->actingAs($this->dr)->put("/pemeriksaan/{$draf->id}", ['tindak_lanjut' => 'pulang', 'aksi' => 'simpan', 'kondisi_pulang' => 'sembuh total'])
            ->assertSessionHasErrors('kondisi_pulang');
    }

    /** Spec Tahap 1 A4 (Playbook Resume Medis RJ bab 29, Tabel 35): Composition resume rawat jalan merujuk data kunjungan. */
    public function test_resume_rawat_jalan_dikirim_sebagai_composition_yang_merujuk_data_kunjungan(): void
    {
        $k = $this->selesai($this->resepTindakan() + ['keluhan_snomed' => '386661006', 'kondisi_pulang' => 'stabil']);

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        [$c] = $this->payload('Composition');
        $this->assertSame(['http://loinc.org', '88645-7', 'Outpatient hospital Discharge summary'], array_values($c['type']['coding'][0]));
        $this->assertSame(['http://loinc.org', 'LP173421-1', 'Report'], array_values($c['category'][0]['coding'][0]));
        $this->assertSame('final', $c['status']);
        $this->assertSame('Resume Medis Rawat Jalan', $c['title']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $c['encounter']['reference']);
        $this->assertStringStartsWith('Practitioner/', $c['author'][0]['reference']);

        $bagian = collect($c['section'])->keyBy(fn ($b) => $b['code']['coding'][0]['code']);
        $anak = fn (string $induk, string $kode) => collect($bagian[$induk]['section'])->first(fn ($b) => $b['code']['coding'][0]['code'] === $kode);
        $this->assertSame(['Condition/'.$k->ss_resources['keluhan']], array_column($anak('TK000003', '10154-3')['entry'], 'reference'));
        $this->assertEqualsCanonicalizing(array_map(fn ($id) => 'Observation/'.$id, array_values($k->ss_resources['observation'])), array_column($anak('TK000007', '8716-3')['entry'], 'reference'));
        $this->assertSame(['Condition/'.array_values($k->ss_resources['condition'])[0]], array_column($anak('TK000004', '78375-3')['entry'], 'reference'));
        $this->assertSame(['Procedure/'.array_values($k->ss_resources['procedure'])[0]], array_column($bagian['TK000005']['entry'], 'reference'));
        $this->assertSame(['MedicationRequest/'.array_values($k->ss_resources['medication_request'])[0]], array_column($anak('TK000013', '75311-1')['entry'], 'reference'));
        $this->assertSame(['Condition/'.$k->ss_resources['kondisi_pulang']], array_column($bagian['10184-0']['entry'], 'reference'));
        $this->assertStringContainsString('Diagnosis: I10', $bagian['8648-8']['text']['div']);
        $this->assertStringContainsString('Kondisi saat pulang: Stabil.', $bagian['8648-8']['text']['div']);
        $this->assertArrayNotHasKey('34895-3', $bagian->all(), 'bagian tanpa data tidak dikirim');
        $this->assertSame($c['section'], array_values(array_filter($c['section'], fn ($b) => ! empty($b['entry']) || ! empty($b['section']) || ! empty($b['text']))), 'tidak ada bagian kosong');
        $this->assertNotEmpty($k->ss_resources['resume']['id']);
    }

    public function test_resume_rawat_jalan_diperbarui_saat_obat_diserahkan_dan_tidak_dobel(): void
    {
        $k = $this->selesai($this->resepTindakan());
        $this->assertCount(1, $this->payload('Composition'));
        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(SatuSehatService::class)->kirimKunjungan($k->fresh());
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'isi sama: tidak dikirim lagi');

        $k->resep->update(['status' => 'disiapkan']);
        Pembayaran::create(['no_invoice' => 'INV2', 'kunjungan_id' => $k->id, 'total' => 1, 'bayar' => 1, 'metode' => 'tunai']);
        $apoteker = User::create(['name' => 'ap2', 'username' => 'ap2', 'email' => 'ap2@t.test', 'password' => 'password', 'role' => 'apoteker']);
        $this->actingAs($apoteker)->patch("/farmasi/{$k->resep->id}/serahkan")->assertSessionHas('success');

        $k = $k->fresh();
        $this->assertCount(1, $this->payload('Composition'), 'tetap satu dokumen');
        $put = SatuSehatLog::where('endpoint', 'like', 'Composition/%')->where('method', 'PUT')->latest('id')->first();
        $this->assertNotNull($put, 'resume diperbarui lewat PUT setelah obat diserahkan');
        $farmasi = collect(json_decode($put->request, true)['section'])->first(fn ($b) => $b['code']['coding'][0]['code'] === 'TK000013');
        $this->assertStringStartsWith('MedicationDispense/', collect($farmasi['section'][0]['entry'])->pluck('reference')->last());
        $this->assertSame($k->ss_resources['resume']['id'], json_decode($put->request, true)['id']);
    }

    public function test_keluhan_utama_opsional_dan_kode_divalidasi(): void
    {
        $k = $this->selesai();
        $this->assertArrayNotHasKey('keluhan', $k->ss_resources);
        $this->assertCount(1, $this->payload('Condition'));

        $u = User::create(['name' => 'l', 'username' => 'ldraf', 'email' => 'ldraf@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
        $this->actingAs($u)->post('/pendaftaran', ['pasien_id' => Pasien::create(['no_rm' => '000002', 'nama' => 'Draf', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id])->id,
            'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->first();
        $this->actingAs($this->dr)->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Keluhan utama (SNOMED CT');
        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'aksi' => 'simpan', 'keluhan_snomed' => '123'])
            ->assertSessionHasErrors('keluhan_snomed');
    }

    public function test_validasi_kode_di_master(): void
    {
        $admin = User::create(['name' => 'a', 'username' => 'a2', 'email' => 'a2@t.test', 'password' => 'password', 'role' => 'admin']);
        $this->actingAs($admin)->post('/master/tindakan', ['kode' => 'TX', 'nama' => 'X', 'tarif' => 0, 'icd9_kode' => 'abc'])->assertSessionHasErrors('icd9_kode');
        $this->actingAs($admin)->post('/master/tindakan', ['kode' => 'TX', 'nama' => 'X', 'tarif' => 0, 'icd9_kode' => '93.94'])->assertSessionHasNoErrors();
        $this->assertSame('93.94', Tindakan::where('kode', 'TX')->value('icd9_kode'));

        $base = ['kode' => 'OBX', 'nama' => 'Obat X', 'satuan' => 'Tablet', 'harga_beli' => 1, 'harga_jual' => 2, 'stok_minimal' => 1];
        $apoteker = User::create(['name' => 'ap', 'username' => 'ap2', 'email' => 'ap2@t.test', 'password' => 'password', 'role' => 'apoteker']);
        $this->actingAs($apoteker)->post('/obat', $base + ['kfa_kode' => '123'])->assertSessionHasErrors('kfa_kode');
        $this->actingAs($apoteker)->post('/obat', $base + ['kfa_kode' => '93000123'])->assertSessionHasNoErrors();
        $this->assertSame('93000123', Obat::where('kode', 'OBX')->value('kfa_kode'));
    }
}
