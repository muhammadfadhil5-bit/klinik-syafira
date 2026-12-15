<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiwayatSatuSehatTest extends TestCase
{
    use RefreshDatabase;

    private Kunjungan $kunjungan;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => '000001', 'nik' => '3201000000000123', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $umum->id]);
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);

        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id]);
        $this->kunjungan = Kunjungan::latest('id')->firstOrFail();
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function selesai(array $riwayat)
    {
        return $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => [
                'riwayat' => $riwayat,
                'kode' => [
                    'rpd' => [['kode' => '161527007', 'nama' => 'diabaikan', 'status' => 'inactive'], ['kode' => '999', 'nama' => 'palsu']],
                    'rpk' => [['kode' => '160357008']],
                    'obat_rutin' => [['kode' => '92000407', 'nama' => 'Amlodipine Besilate 10 mg Tablet'], ['kode' => '123', 'nama' => 'bukan KFA']],
                ],
            ],
        ]);
    }

    private function payload(string $resource): array
    {
        return SatuSehatLog::where('method', 'POST')->where('endpoint', $resource)->get()->map(fn ($l) => json_decode($l->request, true))->all();
    }

    public function test_riwayat_berkode_dikirim_tanpa_dobel(): void
    {
        $this->selesai(['rpd' => 'ya', 'rpk' => 'ya', 'obat_rutin' => 'ya'])->assertSessionHasNoErrors();

        $riwayat = collect($this->payload('Condition'))->where('category.0.coding.0.code', 'previous-condition')->values();
        $this->assertCount(1, $riwayat);
        $this->assertSame('161527007', $riwayat[0]['code']['coding'][0]['code']);
        $this->assertSame(config('snomed_riwayat.161527007'), $riwayat[0]['code']['coding'][0]['display']);
        $this->assertSame('inactive', $riwayat[0]['clinicalStatus']['coding'][0]['code']);

        [$keluarga] = $this->payload('FamilyMemberHistory');
        $this->assertSame(['FAMMEMB', '160357008'], [$keluarga['relationship']['coding'][0]['code'], $keluarga['condition'][0]['code']['coding'][0]['code']]);

        $obat = $this->payload('MedicationStatement');
        $this->assertCount(1, $obat);
        $this->assertSame(['active', '92000407', 'community'], [$obat[0]['status'], $obat[0]['medicationCodeableConcept']['coding'][0]['code'], $obat[0]['category']['coding'][0]['code']]);
        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);

        $this->actingAs($this->user('admin'))->post("/satusehat/kunjungan/{$this->kunjungan->id}");
        $this->assertCount(1, $this->payload('MedicationStatement'));
        $this->assertCount(1, $this->payload('FamilyMemberHistory'));
    }

    public function test_jawaban_tidak_tidak_mengirim_riwayat(): void
    {
        $this->selesai(['rpd' => 'tidak', 'rpk' => 'tidak'])->assertSessionHasNoErrors();

        $this->assertSame([], $this->payload('FamilyMemberHistory'));
        $this->assertSame([], $this->payload('MedicationStatement'));
        $this->assertArrayNotHasKey('kode', $this->kunjungan->asesmenAwal->data);
    }

    public function test_nama_indonesia_bisa_dicari_dan_tercatat_di_rekam_medis(): void
    {
        $this->actingAs($this->user('dokter'))->getJson('/lookup/riwayat?jenis=rpd&q=asma')->assertOk()
            ->assertJsonPath('0.kode', '161527007')->assertJsonPath('0.label', 'Asma');

        $this->selesai(['rpd' => 'ya', 'rpd_ket' => 'maag', 'rpk' => 'tidak'])->assertSessionHasNoErrors();

        $this->assertSame('maag; Asma', $this->kunjungan->asesmenAwal->data['riwayat']['rpd_ket']);
        $riwayat = collect($this->payload('Condition'))->firstWhere('category.0.coding.0.code', 'previous-condition');
        $this->assertSame(config('snomed_riwayat.161527007'), $riwayat['code']['coding'][0]['display']);
    }

    public function test_pencarian_riwayat(): void
    {
        $this->actingAs($this->user('dokter'))->getJson('/lookup/riwayat?jenis=rpd&q=asthma')->assertOk()->assertJsonFragment(['kode' => '161527007']);
        $this->actingAs($this->user('dokter'))->getJson('/lookup/riwayat?jenis=rpk&q=hypertens')->assertOk()->assertJsonFragment(['kode' => '160357008']);
    }

    public function test_status_psikologis_dikirim_sesuai_kode_resmi_dan_data_lama_tidak(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => ['psikososial' => [
                'psikologis' => ['Cemas', 'Lain-lain', 'Kecenderungan bunuh diri', 'Tenang', 'Bukan opsi'], 'psikologis_ket' => 'Sulit tidur',
            ]],
        ])->assertSessionHasNoErrors();

        $obs = collect($this->payload('Observation'))->where('code.coding.0.code', '8693-4')->values();
        $this->assertSame(['48694002', '74964007'], $obs->pluck('valueCodeableConcept.coding.0.code')->all());
        $this->assertSame('survey', $obs[0]['category'][0]['coding'][0]['code']);
        $this->assertSame('Sulit tidur', $obs[1]['valueCodeableConcept']['text']);
        $this->assertSame(['Cemas', 'Lain-lain', 'Kecenderungan bunuh diri', 'Tenang'], $this->kunjungan->asesmenAwal->fresh()->data['psikososial']['psikologis']);
        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);

        $this->actingAs($this->user('admin'))->post("/satusehat/kunjungan/{$this->kunjungan->id}");
        $this->assertCount(2, collect($this->payload('Observation'))->where('code.coding.0.code', '8693-4'));
    }

    public function test_pemeriksaan_fisik_dikirim_per_bagian_tubuh_dan_data_lama_tidak(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => ['fisik' => [
                'kepala' => 'Normal', 'leher' => 'Tidak normal', 'leher_ket' => 'KGB membesar', 'tungkai_bawah' => 'Normal',
                'kulit' => 'Normal', 'ekstremitas' => 'Tidak normal', 'ekstremitas_ket' => 'Data lama',
            ]],
        ])->assertSessionHasNoErrors();

        $obs = collect($this->payload('Observation'))->filter(fn ($o) => str_starts_with($o['code']['coding'][0]['display'] ?? '', 'Physical findings'))->keyBy('code.coding.0.code');
        $this->assertEqualsCanonicalizing(['10199-8', '11411-6', '11389-4'], $obs->keys()->all());
        $this->assertSame('Tidak normal: KGB membesar', $obs['11411-6']['valueString']);
        $this->assertSame(['exam', 'Normal'], [$obs['10199-8']['category'][0]['coding'][0]['code'], $obs['10199-8']['valueString']]);
        $this->assertSame('Tidak normal', $this->kunjungan->asesmenAwal->fresh()->data['fisik']['ekstremitas']);
        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);

        $this->actingAs($this->user('admin'))->post("/satusehat/kunjungan/{$this->kunjungan->id}");
        $this->assertCount(3, collect($this->payload('Observation'))->filter(fn ($o) => str_starts_with($o['code']['coding'][0]['display'] ?? '', 'Physical findings')));
    }

    public function test_kesadaran_dikirim_dengan_kode_resmi_dan_nilai_lama_tidak(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => ['fisik' => ['kesadaran' => 'Berespons dengan kata-kata (Voice)']],
        ])->assertSessionHasNoErrors();

        $obs = collect($this->payload('Observation'))->where('code.coding.0.code', '67775-7')->values();
        $this->assertCount(1, $obs);
        $this->assertSame('300202002', $obs[0]['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('exam', $obs[0]['category'][0]['coding'][0]['code']);
        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);

        $this->actingAs($this->user('admin'))->post("/satusehat/kunjungan/{$this->kunjungan->id}");
        $this->assertCount(1, collect($this->payload('Observation'))->where('code.coding.0.code', '67775-7'));
    }

    public function test_kesadaran_nilai_lama_tersimpan_tapi_tidak_dikirim(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => ['fisik' => ['kesadaran' => 'Compos mentis']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Compos mentis', $this->kunjungan->asesmenAwal->fresh()->data['fisik']['kesadaran']);
        $this->assertCount(0, collect($this->payload('Observation'))->where('code.coding.0.code', '67775-7'));
    }

    public function test_edukasi_dikirim_bila_sudah_diberikan_dan_hanya_topik_berkode(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => ['edukasi' => [
                'kebutuhan' => ['Obat-obatan', 'Diet / nutrisi', 'Tanda bahaya'], 'diberikan' => 'ya', 'penerima' => 'Pasien',
            ]],
        ])->assertSessionHasNoErrors();

        $edu = collect($this->payload('Procedure'))->where('category.coding.0.code', '409073007')->values();
        $this->assertSame(['967006', '61310001'], $edu->map(fn ($p) => $p['code']['coding'][1]['code'])->all());
        $this->assertSame(['10913', 'http://terminology.kemkes.go.id/CodeSystem/kptl'], [$edu[0]['code']['coding'][0]['code'], $edu[0]['code']['coding'][0]['system']]);
        $this->assertSame('ya', $this->kunjungan->asesmenAwal->fresh()->data['edukasi']['diberikan']);
        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);

        $this->actingAs($this->user('admin'))->post("/satusehat/kunjungan/{$this->kunjungan->id}");
        $this->assertCount(2, collect($this->payload('Procedure'))->where('category.coding.0.code', '409073007'));
    }

    /** Spec Tahap 1 B1 (Playbook Gigi bab 9, Tabel 6): empat topik edukasi gigi, hanya dikirim bila sudah diberikan. */
    public function test_empat_topik_edukasi_gigi_dikirim_dengan_kode_playbook_bila_sudah_diberikan(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => ['edukasi' => [
                'hambatan' => ['Tidak ada'], 'kebutuhan' => ['Risiko tindakan', 'Komplikasi', 'Prognosis', 'Alternatif tindakan dan risikonya'], 'diberikan' => 'ya',
            ]],
        ])->assertSessionHasNoErrors();

        $edu = collect($this->payload('Procedure'))->where('category.coding.0.code', '409073007')->values();
        $this->assertSame(['304532001', '706986008', 'ED000001', 'ED000002'], $edu->map(fn ($p) => $p['code']['coding'][1]['code'])->all());
        $this->assertSame(['Treatment failure risk education', 'Education about complication of treatment', 'Edukasi Prognosis', 'Edukasi terkait Alternatif Tindakan dan Resikonya'],
            $edu->map(fn ($p) => $p['code']['coding'][1]['display'])->all());
        $this->assertSame(['http://snomed.info/sct', 'http://snomed.info/sct', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term'],
            $edu->map(fn ($p) => $p['code']['coding'][1]['system'])->all(), 'ED000001 dan ED000002 bukan kode SNOMED CT (ditolak sandbox)');
        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);
    }

    public function test_topik_edukasi_gigi_yang_belum_diberikan_tidak_dikirim(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => ['edukasi' => ['hambatan' => ['Tidak ada'], 'kebutuhan' => ['Prognosis', 'Komplikasi'], 'diberikan' => 'tidak']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([], collect($this->payload('Procedure'))->where('category.coding.0.code', '409073007')->all());
        $this->assertSame(['Prognosis', 'Komplikasi'], $this->kunjungan->asesmenAwal->fresh()->data['edukasi']['kebutuhan'], 'pilihan tetap tersimpan');
    }

    public function test_edukasi_belum_diberikan_tidak_dikirim(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'asesmen_form' => '1', 'asesmen_awal' => ['edukasi' => ['kebutuhan' => ['Obat-obatan'], 'diberikan' => 'tidak']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([], collect($this->payload('Procedure'))->where('category.coding.0.code', '409073007')->all());
    }
}
