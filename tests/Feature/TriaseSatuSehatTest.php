<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TriaseSatuSehatTest extends TestCase
{
    use RefreshDatabase;

    private Kunjungan $kunjungan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'igd']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Jaga', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);

        $this->actingAs($this->user('pendaftaran'))->post('/igd/daftar', [
            'mode' => 'baru', 'nama' => 'Tn. X', 'nik' => '3201000000000123', 'jenis_kelamin' => 'L', 'umur' => 40, 'dokter_id' => $dokter->id,
            'penjamin_id' => $umum->id, 'keluhan' => 'Nyeri dada', 'cara_datang' => 'ambulans', 'jenis_kasus' => 'non_trauma',
        ])->assertSessionHasNoErrors();
        $this->kunjungan = Kunjungan::latest('id')->firstOrFail();
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function triaseLaluSelesai(array $tambahan = []): void
    {
        $this->actingAs($this->user('perawat'))->put("/igd/{$this->kunjungan->id}/triase", [
            'jenis_kasus' => 'non_trauma', 'airway' => 'bebas', 'breathing' => 'distres_ringan', 'circulation' => 'normal',
            'gcs_e' => 4, 'gcs_v' => 5, 'gcs_m' => 6, 'td_sistolik' => 150, 'td_diastolik' => 95, 'nadi' => 100, 'nyeri' => 7, 'level' => 2,
            'warna_triase' => 'kuning', 'exposure' => 'Memar di dada kiri',
        ] + $tambahan)->assertSessionHasNoErrors();
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'aksi' => 'selesai', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => Icd10::create(['kode' => 'R07.4', 'nama' => 'Nyeri dada'])->id, 'jenis' => 'primer']],
        ])->assertSessionHasNoErrors();
    }

    private function payload(string $resource, string $method = 'POST'): array
    {
        return SatuSehatLog::where('method', $method)->where('endpoint', 'like', $resource.'%')->get()->map(fn ($l) => json_decode($l->request, true))->all();
    }

    private function disposisi(string $pilihan): void
    {
        $this->actingAs($this->user('dokter'))->patch("/igd/{$this->kunjungan->id}/disposisi", ['disposisi' => $pilihan, 'catatan_disposisi' => 'uji'])->assertSessionHasNoErrors();
    }

    public function test_triase_dikirim_lengkap_dengan_dokumen(): void
    {
        $this->triaseLaluSelesai();
        $k = $this->kunjungan->fresh();

        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $kode = array_map(fn ($o) => $o['code']['coding'][0]['code'], $this->payload('Observation'));
        foreach (['74286-6', '75910-0', 'TK000316', '22253000', '1172399009', '8480-6', '8462-4', '8867-4'] as $wajib) {
            $this->assertContains($wajib, $kode);
        }
        $this->assertSame('225390008', $this->payload('Procedure')[0]['code']['coding'][0]['code']);

        $obs = collect($this->payload('Observation'));
        $abcde = $obs->first(fn ($o) => $o['code']['coding'][0]['code'] === 'TK000316');
        $komponen = collect($abcde['component'])->mapWithKeys(fn ($c) => [$c['code']['coding'][0]['code'] => $c['valueString']]);
        $this->assertSame('GCS 15 (E4 V5 M6)', $komponen['101720-1']);
        $this->assertSame('Memar di dada kiri', $komponen['104964-2']);
        $warna = $obs->first(fn ($o) => $o['code']['coding'][0]['code'] === '273887006');
        $this->assertSame(['371244009', 'Yellow', 'exam'], [$warna['valueCodeableConcept']['coding'][0]['code'], $warna['valueCodeableConcept']['coding'][0]['display'], $warna['category'][0]['coding'][0]['code']]);
        $dokumen = $this->payload('Composition')[0];
        $this->assertSame('75500-9', $dokumen['type']['coding'][0]['code']);
        $this->assertContains('11283-9', array_map(fn ($s) => $s['code']['coding'][0]['code'], $dokumen['section']));
        $this->assertContains('triaged', array_column($this->payload('Encounter', 'PUT')[0]['statusHistory'], 'status'));
    }

    /** @return array<string, mixed> Observation dengan kode tertentu dari log, atau null */
    private function obsKode(string $kode): ?array
    {
        return collect($this->payload('Observation'))->first(fn ($o) => $o['code']['coding'][0]['code'] === $kode);
    }

    public function test_sarana_transportasi_dan_surat_pengantar_dikirim_dengan_kode_resmi(): void
    {
        $this->kunjungan->triase->update(['sarana' => 'lain', 'sarana_ket' => 'becak', 'surat_rujukan' => true]);
        $this->triaseLaluSelesai();

        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);
        $sarana = $this->obsKode('74286-6');
        $this->assertSame(['LA46-8', 'becak'], [$sarana['valueCodeableConcept']['coding'][0]['code'], $sarana['valueCodeableConcept']['text']]);
        $surat = $this->obsKode('OC000034');
        $this->assertTrue($surat['valueBoolean']);
        $this->assertSame('survey', $surat['category'][0]['coding'][0]['code']);

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($this->kunjungan->fresh());
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak boleh membuat data ganda');
    }

    public function test_mobil_dan_motor_memakai_kode_snomed(): void
    {
        $this->kunjungan->triase->update(['sarana' => 'mobil', 'surat_rujukan' => false]);
        $this->triaseLaluSelesai();

        $this->assertSame(['71783008', 'http://snomed.info/sct'], [$this->obsKode('74286-6')['valueCodeableConcept']['coding'][0]['code'], $this->obsKode('74286-6')['valueCodeableConcept']['coding'][0]['system']]);
        $this->assertFalse($this->obsKode('OC000034')['valueBoolean']);
    }

    public function test_risiko_jatuh_morse_dihitung_dan_dikirim_dengan_interpretasi(): void
    {
        $this->triaseLaluSelesai(['kajian_jatuh' => 'umur', 'jatuh' => ['riwayat_jatuh' => 25, 'diagnosis_sekunder' => 15, 'alat_bantu' => 0, 'infus' => 20, 'gaya_berjalan' => 0, 'status_mental' => 0]]);

        $t = $this->kunjungan->triase->fresh();
        $this->assertSame(['morse', 60], [$t->skala_jatuh, $t->skor_jatuh]);
        $jatuh = $this->obsKode('59461-4');
        $this->assertEquals(60, $jatuh['valueQuantity']['value']);
        $this->assertSame('{score}', $jatuh['valueQuantity']['code']);
        $this->assertSame('OI000028', $jatuh['interpretation'][0]['coding'][0]['code']);
        $this->assertSame('exam', $jatuh['category'][0]['coding'][0]['code']);
    }

    public function test_risiko_jatuh_edmonson_memakai_skor_yang_diketik(): void
    {
        $this->triaseLaluSelesai(['kajian_jatuh' => 'edmonson', 'skor_edmonson' => 95]);

        $jatuh = $this->obsKode('OC000036');
        $this->assertEquals(95, $jatuh['valueQuantity']['value']);
        $this->assertSame('OI000024', $jatuh['interpretation'][0]['coding'][0]['code']);
    }

    public function test_edmonson_tanpa_skor_ditolak(): void
    {
        $this->actingAs($this->user('perawat'))->put("/igd/{$this->kunjungan->id}/triase", [
            'jenis_kasus' => 'non_trauma', 'airway' => 'bebas', 'breathing' => 'normal', 'circulation' => 'normal', 'level' => 3, 'kajian_jatuh' => 'edmonson',
        ])->assertSessionHasErrors('skor_edmonson');
    }

    public function test_tanpa_kajian_jatuh_tidak_ada_yang_dikirim(): void
    {
        $this->triaseLaluSelesai();

        $this->assertNull($this->obsKode('59461-4'));
        $this->assertNull($this->obsKode('OC000036'));
        $this->assertNull($this->kunjungan->triase->fresh()->skala_jatuh);
    }

    public function test_pendaftaran_menyimpan_sarana_dan_surat_pengantar_hanya_untuk_rujukan(): void
    {
        $data = fn (array $tambah) => $tambah + [
            'mode' => 'baru', 'nama' => 'Ny. Y', 'jenis_kelamin' => 'P', 'umur' => 30, 'dokter_id' => \App\Models\Dokter::firstOrFail()->id,
            'penjamin_id' => Penjamin::firstOrFail()->id, 'keluhan' => 'Demam', 'jenis_kasus' => 'non_trauma',
        ];
        $pendaftar = $this->user('pendaftaran');

        $this->actingAs($pendaftar)->post('/igd/daftar', $data(['cara_datang' => 'sendiri', 'sarana' => 'lain']))->assertSessionHasErrors('sarana_ket');

        $this->actingAs($pendaftar)->post('/igd/daftar', $data(['cara_datang' => 'rujukan', 'rujukan_dari' => 'Puskesmas A', 'sarana' => 'motor', 'surat_rujukan' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(['motor', true], [Kunjungan::latest('id')->first()->triase->sarana, Kunjungan::latest('id')->first()->triase->surat_rujukan]);

        $this->actingAs($pendaftar)->post('/igd/daftar', $data(['nama' => 'Tn. Z', 'cara_datang' => 'sendiri', 'surat_rujukan' => '1']))->assertSessionHasNoErrors();
        $this->assertNull(Kunjungan::latest('id')->first()->triase->surat_rujukan);
    }

    public function test_disposisi_setelah_terkirim_disusulkan_tanpa_data_ganda(): void
    {
        $this->triaseLaluSelesai();
        $sebelum = count($this->payload('Observation'));

        $this->disposisi('rawat_inap');

        $this->assertSame($sebelum, count($this->payload('Observation')));
        $this->assertSame(['737481003', 'spri'], array_map(fn ($s) => $s['code']['coding'][0]['code'], $this->payload('ServiceRequest')));
        $this->assertCount(1, $this->payload('Composition'));
        $this->assertContains('11302-7', array_map(fn ($s) => $s['code']['coding'][0]['code'], $this->payload('Composition', 'PUT')[0]['section']));
    }

    public function test_disposisi_pulang_mengisi_cara_keluar(): void
    {
        $this->triaseLaluSelesai();
        $this->disposisi('pulang');

        $puts = $this->payload('Encounter', 'PUT');
        $this->assertSame('home', end($puts)['hospitalization']['dischargeDisposition']['coding'][0]['code']);
    }
}
