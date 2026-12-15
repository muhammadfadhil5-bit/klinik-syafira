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

    private function selesai(?array $odontogram, ?string $catatan = null, array $mulut = []): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
        ] + ($odontogram === null ? [] : ['odontogram' => json_encode($odontogram), 'catatan_odontogram' => $catatan, 'mulut' => $mulut]))->assertSessionHasNoErrors();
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
