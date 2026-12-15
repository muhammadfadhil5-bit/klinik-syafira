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
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OdontogramSatuSehatTest extends TestCase
{
    use RefreshDatabase;

    private Kunjungan $kunjungan;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'gigi']]);
        $poli = Poli::create(['kode' => 'G', 'nama' => 'Poli Gigi', 'odontogram' => true]);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'drg. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => '000001', 'nik' => '3201000000000123', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $umum->id]);
        $this->icd = Icd10::create(['kode' => 'K02.1', 'nama' => 'Karies dentin']);

        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id]);
        $this->kunjungan = Kunjungan::latest('id')->firstOrFail();
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function selesai(?array $odontogram, ?string $catatan = null, array $mulut = [], array $klinis = []): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
        ] + ($odontogram === null ? [] : ['odontogram' => json_encode($odontogram), 'catatan_odontogram' => $catatan, 'mulut' => $mulut, 'klinis' => $klinis]))->assertSessionHasNoErrors();
    }

    /** @return array<int, array<string, mixed>> */
    private function observasi(): array
    {
        return SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Observation%')->get()->map(fn ($l) => json_decode($l->request, true))->all();
    }

    private function odontogram(): \Illuminate\Support\Collection
    {
        return collect($this->observasi())->filter(fn ($o) => $o['code']['coding'][0]['code'] === 'OC000061')->values();
    }

    private function kode(array $o, string $komponen): ?string
    {
        $c = collect($o['component'])->first(fn ($x) => $x['code']['coding'][0]['code'] === $komponen);

        return $c['valueCodeableConcept']['coding'][0]['code'] ?? null;
    }

    public function test_odontogram_dikirim_per_temuan_dengan_kode_resmi(): void
    {
        $this->selesai([
            '16' => ['s' => ['O' => 'car', 'M' => 'cof']],
            '26' => ['s' => ['O' => 'car', 'V' => 'car']],
            '36' => ['k' => 'rct', 's' => ['O' => 'amf']],
            '48' => ['k' => 'mis'],
            '55' => ['s' => ['D' => 'car']],
        ], 'Kalkulus +');

        $k = $this->kunjungan->fresh();
        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $o = $this->odontogram();
        $this->assertCount(7, $o, 'karies 16, tambalan 16, karies 26 (2 permukaan digabung), rct 36, amalgam 36, hilang 48, karies sulung 55');

        $karies16 = $o->first(fn ($x) => $x['bodySite']['coding'][0]['code'] === '865995000' && $this->kode($x, '278544002') === '80967001');
        $this->assertTrue($karies16['valueBoolean']);
        $this->assertSame('exam', $karies16['category'][0]['coding'][0]['code']);
        $this->assertSame('http://terminology.kemkes.go.id/CodeSystem/clinical-term', $karies16['code']['coding'][0]['system']);
        $this->assertSame('257885003', $this->kode($karies16, '32889-8'));

        $dua = $o->first(fn ($x) => $x['bodySite']['coding'][0]['code'] === '865988009');
        $this->assertCount(3, $dua['component'], 'dua permukaan + satu kondisi');
        $this->assertEqualsCanonicalizing(['257885003', '302990001'], collect($dua['component'])->filter(fn ($c) => $c['code']['coding'][0]['code'] === '32889-8')->map(fn ($c) => $c['valueCodeableConcept']['coding'][0]['code'])->all());

        $this->assertSame('256447001', $this->kode($o->first(fn ($x) => $x['bodySite']['coding'][0]['code'] === '866006002' && $this->kode($x, '432680005')), '432680005'));
        $this->assertSame('706370006', $this->kode($o->first(fn ($x) => $x['bodySite']['coding'][0]['code'] === '866006002' && $this->kode($x, '251335007')), '251335007'));
        $this->assertSame('234948008', $this->kode($o->first(fn ($x) => $x['bodySite']['coding'][0]['code'] === '38994002'), '278544002'));
        $this->assertNotNull($o->first(fn ($x) => $x['bodySite']['coding'][0]['code'] === '27855007'), 'gigi sulung 55 memakai kode FDI sulung');

        $jumlah = collect($this->observasi())->mapWithKeys(fn ($x) => [$x['code']['coding'][0]['code'] => $x['valueString'] ?? null]);
        $this->assertSame(['3', '1', '1', 'Kalkulus +'], [$jumlah['251319000'], $jumlah['251317003'], $jumlah['251318008'], $jumlah['OC000060']]);
    }

    public function test_pemeriksaan_mulut_dibersihkan_dan_dikirim_dengan_kode_resmi(): void
    {
        $this->selesai([], null, [
            'oklusi' => ['cross', 'obt', 'ngawur'], 'torus_palatinus' => 'kecil', 'torus_mandibularis' => 'kedua', 'palatum' => 'dalam',
            'diastema' => 'ada', 'diastema_ket' => 'antara 11 dan 21', 'anomali' => 'tidak', 'anomali_ket' => 'harus diabaikan', 'palatum_ket' => 'bukan isian',
        ]);

        $this->assertSame(['oklusi' => ['cross', 'obt'], 'torus_palatinus' => 'kecil', 'torus_mandibularis' => 'kedua', 'palatum' => 'dalam', 'diastema' => 'ada',
            'diastema_ket' => 'antara 11 dan 21', 'anomali' => 'tidak'], $this->kunjungan->fresh()->odontogram->mulut);

        $obs = fn (string $kode) => collect($this->observasi())->first(fn ($x) => $x['code']['coding'][0]['code'] === $kode);
        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);

        $oklusi = $obs('25272006');
        $this->assertEqualsCanonicalizing(['109495004', '35580009'], collect($oklusi['component'])->map(fn ($c) => $c['valueCodeableConcept']['coding'][0]['code'])->all());
        $this->assertSame('25272006', $oklusi['component'][0]['code']['coding'][0]['code']);
        $this->assertSame('OV000075', $obs('46752004')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('OV000082', $obs('11625007')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('OV000083', $obs('32460-8')['valueCodeableConcept']['coding'][0]['code']);
        $this->assertSame('http://loinc.org', $obs('32460-8')['code']['coding'][0]['system']);
        $diastema = $obs('734009000')['valueCodeableConcept'];
        $this->assertSame(['OV000087', 'antara 11 dan 21'], [$diastema['coding'][0]['code'], $diastema['text']]);
        $anomali = $obs('81256000')['valueCodeableConcept'];
        $this->assertSame('OV000088', $anomali['coding'][0]['code']);
        $this->assertArrayNotHasKey('text', $anomali);

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(SatuSehatService::class)->kirimKunjungan($this->kunjungan->fresh());
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak boleh membuat data ganda');
    }

    public function test_tanpa_isian_mulut_tidak_ada_observasi_mulut(): void
    {
        $this->selesai(['16' => ['s' => ['O' => 'car']]]);

        $this->assertNull($this->kunjungan->fresh()->odontogram->mulut);
        foreach (['25272006', '46752004', '11625007', '32460-8', '734009000', '81256000'] as $kode) {
            $this->assertNull(collect($this->observasi())->first(fn ($x) => $x['code']['coding'][0]['code'] === $kode), $kode);
        }
    }

    /** Spec Tahap 1 A2 (Playbook Gigi bab 3 Anamnesis, Tabel 3 butir 1): golongan darah dari data pasien. */
    public function test_golongan_darah_pasien_dikirim_di_anamnesis_gigi(): void
    {
        $this->kunjungan->pasien->update(['golongan_darah' => 'AB']);
        $this->selesai(['16' => ['s' => ['O' => 'car']]]);

        $k = $this->kunjungan->fresh();
        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $gd = collect($this->observasi())->first(fn ($o) => $o['code']['coding'][0]['code'] === '883-9');
        $this->assertSame(['http://loinc.org', 'ABO group [Type] in Blood'], [$gd['code']['coding'][0]['system'], $gd['code']['coding'][0]['display']]);
        $this->assertSame(['http://loinc.org', 'LA28449-9', 'Group AB'], array_values($gd['valueCodeableConcept']['coding'][0]));
        $this->assertSame('survey', $gd['category'][0]['coding'][0]['code']);
        $this->assertNotEmpty($k->ss_resources['gigi']['golongan_darah']);

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(SatuSehatService::class)->kirimKunjungan($k);
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak membuat data ganda');
    }

    public function test_semua_golongan_darah_punya_kode_loinc_resmi(): void
    {
        $this->assertSame(['A' => 'LA19710-5', 'B' => 'LA19709-7', 'AB' => 'LA28449-9', 'O' => 'LA19708-9'],
            collect(config('satusehat_gigi.golongan_darah.nilai'))->map(fn ($n) => $n[0])->all());
    }

    public function test_golongan_darah_kosong_tidak_mengirim_dan_tidak_error(): void
    {
        $this->kunjungan->pasien->update(['golongan_darah' => null]);
        $this->selesai(['16' => ['s' => ['O' => 'car']]]);

        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);
        $this->assertNull(collect($this->observasi())->first(fn ($o) => $o['code']['coding'][0]['code'] === '883-9'));
    }

    /** Spec Tahap 1 skenario 4 (Playbook Gigi bab 3 butir 1 dan 2): golongan darah A dengan rhesus +. */
    public function test_golongan_darah_dan_rhesus_dikirim_dengan_kode_playbook_gigi(): void
    {
        $this->kunjungan->pasien->update(['golongan_darah' => 'A', 'rhesus' => '+']);
        $this->selesai(['16' => ['s' => ['O' => 'car']]]);

        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);
        $nilai = fn (string $kode) => collect($this->observasi())->first(fn ($o) => $o['code']['coding'][0]['code'] === $kode);
        $this->assertSame(['http://loinc.org', 'LA19710-5', 'Group A'], array_values($nilai('883-9')['valueCodeableConcept']['coding'][0]));
        $rh = $nilai('10331-7');
        $this->assertSame('Rh [Type] in Blood', $rh['code']['coding'][0]['display']);
        $this->assertSame(['http://loinc.org', 'LA6576-8', 'Positive'], array_values($rh['valueCodeableConcept']['coding'][0]));
        $this->assertSame('survey', $rh['category'][0]['coding'][0]['code']);
    }

    public function test_rhesus_kosong_tidak_dikirim_dan_tidak_error(): void
    {
        $this->kunjungan->pasien->update(['golongan_darah' => 'O', 'rhesus' => null]);
        $this->selesai(['16' => ['s' => ['O' => 'car']]]);

        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);
        $this->assertNull(collect($this->observasi())->first(fn ($o) => $o['code']['coding'][0]['code'] === '10331-7'));
        $this->assertNotNull(collect($this->observasi())->first(fn ($o) => $o['code']['coding'][0]['code'] === '883-9'));
    }

    /** Spec Tahap 1 skenario 8 (Playbook Gigi bab 3 butir 3, bab 4 OHIS, bab 11 prognosis). */
    public function test_kehamilan_ohis_dan_prognosis_dikirim_dengan_kode_playbook(): void
    {
        $this->kunjungan->pasien->update(['jenis_kelamin' => 'P']);
        $this->selesai(['16' => ['s' => ['O' => 'car']]], null, [], [
            'kehamilan' => 'hamil', 'prognosis' => 'dubia_bonam',
            'ohis' => ['debris' => [16 => 2, 11 => 0, 26 => ''], 'kalkulus' => [16 => 3, 46 => 1]],
        ]);

        $k = $this->kunjungan->fresh();
        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $obs = collect($this->observasi());
        $hamil = $obs->first(fn ($o) => $o['code']['coding'][0]['code'] === '82810-3');
        $this->assertSame(['http://snomed.info/sct', '77386006', 'Pregnancy'], array_values($hamil['valueCodeableConcept']['coding'][0]));

        $di = $obs->filter(fn ($o) => $o['code']['coding'][0]['code'] === 'OC000062')->values();
        $this->assertCount(1, $di, 'skor 0 dan kosong tidak dikirim');
        $this->assertSame('865995000', $di[0]['bodySite']['coding'][0]['code']);
        $this->assertSame(['http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000098'], [$di[0]['valueCodeableConcept']['coding'][0]['system'], $di[0]['valueCodeableConcept']['coding'][0]['code']]);
        $this->assertSame('exam', $di[0]['category'][0]['coding'][0]['code']);
        $ci = $obs->filter(fn ($o) => $o['code']['coding'][0]['code'] === 'OC000063')->map(fn ($o) => $o['valueCodeableConcept']['coding'][0]['code'])->sort()->values()->all();
        $this->assertSame(['OV000100', 'OV000102'], $ci);

        $ci = SatuSehatLog::where('method', 'POST')->where('endpoint', 'ClinicalImpression')->get()->map(fn ($l) => json_decode($l->request, true))->all();
        $this->assertCount(1, $ci);
        $this->assertSame(['http://snomed.info/sct', '20481000'], [$ci[0]['code']['coding'][0]['system'], $ci[0]['code']['coding'][0]['code']]);
        $this->assertSame(['http://snomed.info/sct', '65872000', 'Fair prognosis'], array_values($ci[0]['prognosisCodeableConcept'][0]['coding'][0]));
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $ci[0]['encounter']['reference']);

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k);
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak membuat data ganda');
    }

    public function test_status_kehamilan_pasien_laki_laki_tidak_disimpan_dan_data_lama_tampil_normal(): void
    {
        $this->selesai(['16' => ['s' => ['O' => 'car']]], null, [], ['kehamilan' => 'hamil', 'prognosis' => 'baik']);

        $this->assertSame(['prognosis' => 'baik'], $this->kunjungan->fresh()->odontogram->klinis);
        $this->assertNull(collect($this->observasi())->first(fn ($o) => $o['code']['coding'][0]['code'] === '82810-3'));
        $this->assertSame(['Prognosis' => 'Baik'], $this->kunjungan->fresh()->odontogram->ringkasKlinis());
    }

    public function test_kirim_ulang_tidak_membuat_data_ganda(): void
    {
        $this->selesai(['16' => ['s' => ['O' => 'car']], '48' => ['k' => 'mis']]);
        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();

        app(SatuSehatService::class)->kirimKunjungan($this->kunjungan->fresh());

        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count());
    }

    public function test_gigi_tanpa_temuan_hanya_mengirim_jumlah_nol(): void
    {
        $this->selesai([]);

        $this->assertCount(0, $this->odontogram());
        $jumlah = collect($this->observasi())->mapWithKeys(fn ($x) => [$x['code']['coding'][0]['code'] => $x['valueString'] ?? null]);
        $this->assertSame(['0', '0', '0'], [$jumlah['251319000'], $jumlah['251317003'], $jumlah['251318008']]);
        $this->assertArrayNotHasKey('OC000060', $jumlah->all());
    }

    public function test_tanpa_odontogram_tidak_ada_yang_dikirim(): void
    {
        $this->selesai(null);

        $this->assertCount(0, $this->odontogram());
        $this->assertNull(collect($this->observasi())->first(fn ($x) => $x['code']['coding'][0]['code'] === '251319000'));
    }
}
