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

class TindakLanjutSatuSehatTest extends TestCase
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

    private function selesai(array $extra)
    {
        return $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", $extra + ['aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']]]);
    }

    private function rujuk(?string $tujuan): array
    {
        return ['tindak_lanjut' => 'rujuk', 'rujukan' => ['tgl_est_rujuk' => now()->addDay()->toDateString(), 'nm_ppk' => 'RS Uji', 'nm_spesialis' => 'Penyakit Dalam', 'tujuan_perawatan' => $tujuan]];
    }

    private function payload(string $resource, string $method = 'POST'): array
    {
        return SatuSehatLog::where('method', $method)->where('endpoint', 'like', $resource.'%')->get()->map(fn ($l) => json_decode($l->request, true))->all();
    }

    private function caraKeluar(): ?string
    {
        return $this->payload('Encounter/', 'PUT')[0]['hospitalization']['dischargeDisposition']['coding'][0]['code'] ?? null;
    }

    public function test_kontrol(): void
    {
        $tanggal = now()->addDays(7)->toDateString();
        $this->selesai(['tindak_lanjut' => 'kontrol', 'tanggal_kontrol' => $tanggal])->assertSessionHasNoErrors();

        [$sr] = $this->payload('ServiceRequest');
        $this->assertSame('185389009', $sr['code']['coding'][0]['code']);
        $this->assertStringStartsWith($tanggal, $sr['occurrenceDateTime']);
        $this->assertStringStartsWith('Practitioner/', $sr['performer'][0]['reference']);
        $this->assertStringStartsWith('Location/', $sr['locationReference'][0]['reference']);
        $this->assertSame('home', $this->caraKeluar());
        $this->assertSame('terkirim', $this->kunjungan->fresh()->ss_status, (string) $this->kunjungan->fresh()->ss_error);
    }

    public function test_rujuk_rawat_jalan_tanpa_dobel(): void
    {
        $this->selesai($this->rujuk('rawat_jalan'))->assertSessionHasNoErrors();

        [$sr] = $this->payload('ServiceRequest');
        $this->assertSame('737492002', $sr['code']['coding'][0]['code']);
        $this->assertSame('RS Uji · Penyakit Dalam', $sr['locationCode'][0]['text']);
        $this->assertSame('other-hcf', $this->caraKeluar());

        $this->actingAs($this->user('admin'))->post("/satusehat/kunjungan/{$this->kunjungan->id}");
        $this->assertCount(1, $this->payload('ServiceRequest'));
    }

    public function test_rujuk_rawat_inap_disertai_surat_perintah_rawat_inap(): void
    {
        $this->selesai($this->rujuk('rawat_inap'))->assertSessionHasNoErrors();

        [$sr, $spri] = $this->payload('ServiceRequest');
        $this->assertSame('737481003', $sr['code']['coding'][0]['code']);
        $this->assertSame('spri', $spri['code']['coding'][0]['code']);
        $this->assertSame('inpatient-admission', $spri['category'][0]['coding'][0]['code']);
    }

    public function test_pulang_hanya_mengirim_cara_keluar(): void
    {
        $this->selesai(['tindak_lanjut' => 'pulang'])->assertSessionHasNoErrors();

        $this->assertSame([], $this->payload('ServiceRequest'));
        $this->assertSame('home', $this->caraKeluar());
    }

    public function test_tujuan_perawatan_wajib_saat_merujuk(): void
    {
        $this->selesai($this->rujuk(null))->assertSessionHasErrors('rujukan.tujuan_perawatan');
    }

    public function test_pasien_poli_yang_dirawat_inapkan_mengirim_permintaan_dan_spri(): void
    {
        $this->selesai(['tindak_lanjut' => 'pulang'])->assertSessionHasNoErrors();
        $k = $this->kunjungan->fresh();
        \App\Models\RawatInap::create(['outlet_id' => $k->outlet_id, 'no_ranap' => 'RI-UJI', 'pasien_id' => $k->pasien_id, 'kunjungan_id' => $k->id, 'penjamin_id' => $k->penjamin_id,
            'dokter_id' => $k->dokter_id, 'asal' => 'poli', 'diagnosa_masuk' => 'Demam', 'masuk_at' => now(), 'status' => 'dirawat']);

        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k);
        app(\App\Services\SatuSehat\SatuSehatService::class)->kirimKunjungan($k->fresh());

        $this->assertSame(['737481003', 'spri'], array_map(fn ($s) => $s['code']['coding'][0]['code'], $this->payload('ServiceRequest')));
        $puts = $this->payload('Encounter', 'PUT');
        $this->assertArrayNotHasKey('hospitalization', end($puts));
    }
}
