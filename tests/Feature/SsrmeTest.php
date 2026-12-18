<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\SsrmeAkses;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Kesesuaian dengan Juknis SATUSEHAT Rekam Medis Elektronik (SSRME) v2.0:
 * entry point SSRME (consent normal / bypass darurat).
 */
class SsrmeTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Pasien $pasien;

    private Icd10 $icd;

    private User $dr;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'laboratorium', 'radiologi']]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dr = $this->user('dokter');
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'user_id' => $this->dr->id, 'nama' => 'dr. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nik' => '3201000000000123', 'nama' => 'Ahmad Fauzi', 'jenis_kelamin' => 'L',
            'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $this->umum->id]);
        $this->icd = Icd10::create(['kode' => 'I10', 'nama' => 'Hipertensi esensial']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function daftar(): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();

        return Kunjungan::latest('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $extra */
    private function periksa(Kunjungan $k, string $aksi, array $extra = []): TestResponse
    {
        return $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", $extra + [
            'tekanan_darah' => '150/95', 'nadi' => 88, 'subjektif' => 'Pusing', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'aksi' => $aksi,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function terkirim(string $resource): array
    {
        return SatuSehatLog::where('endpoint', $resource)->where('method', 'POST')->pluck('request')->map(fn ($r) => json_decode($r, true))->all();
    }

    public function test_alur_normal_consent_lalu_buka_rme_nasional(): void
    {
        $k = $this->daftar();
        $this->actingAs($this->dr)->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee(route('ssrme.index', [$this->pasien, 'kunjungan' => $k->id]), false);
        $this->actingAs($this->dr)->get(route('ssrme.index', $this->pasien))->assertOk()->assertSee('Buat tautan persetujuan pasien');

        $this->actingAs($this->dr)->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id, 'kunjungan_id' => $k->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $akses = SsrmeAkses::firstOrFail();
        $this->assertSame(['normal', 'menunggu', $k->id], [$akses->jenis, $akses->status, $akses->kunjungan_id]);
        $this->assertStringStartsWith('https://satusehat.kemkes.go.id/simulasi/consent/', $akses->tautanPersetujuan());
        $this->assertTrue($akses->kedaluwarsa_at->isFuture());
        $chl = json_decode(SatuSehatLog::where('endpoint', 'ssrme/v2/ntl/chl')->firstOrFail()->request, true);
        $this->assertSame(['patient_id', 'patient_name', 'practitioner_id', 'practitioner_name', 'organization_id', 'organization_name'], array_keys($chl));
        $this->assertSame('10000099', $chl['organization_id']);
        // URL rahasia disamarkan di log
        $this->assertStringContainsString('"verificationUrl":"[disamarkan]"', SatuSehatLog::where('endpoint', 'ssrme/v2/ntl/chl')->value('response'));
        $this->actingAs($this->dr)->get(route('ssrme.index', $this->pasien))->assertSee('Menunggu persetujuan pasien')->assertSee($akses->tautanPersetujuan());

        $res = $this->actingAs($this->dr)->post(route('ssrme.buka', $akses))->assertStatus(302);
        $this->assertStringStartsWith('https://satusehat.kemkes.go.id/simulasi/rekammedis/', $res->headers->get('Location'));
        $akses->refresh();
        $this->assertSame(['dibuka', 1], [$akses->status, $akses->jumlah_dibuka]);
        $this->assertStringContainsString('"shlinkUrl":"[disamarkan]"', SatuSehatLog::where('endpoint', 'ssrme/v2/ntl/shl')->value('response'));
        $this->assertTrue(AuditLog::where('kategori', 'ssrme')->where('aksi', 'buka')->exists());
    }

    public function test_belum_consent_ditolak_dan_bisa_dicoba_lagi(): void
    {
        $this->pasien->update(['ihs_number' => 'P00000000009']);
        $this->actingAs($this->dr)->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id]);
        $akses = SsrmeAkses::firstOrFail();

        $this->actingAs($this->dr)->from(route('ssrme.index', $this->pasien))->post(route('ssrme.buka', $akses))
            ->assertRedirect(route('ssrme.index', $this->pasien))->assertSessionHas('error', fn ($m) => str_contains($m, 'belum memberikan persetujuan'));
        $this->assertSame('menunggu', $akses->fresh()->status);

        // Tautan kedaluwarsa tidak bisa dipakai
        $akses->update(['kedaluwarsa_at' => now()->subMinute()]);
        $this->actingAs($this->dr)->post(route('ssrme.buka', $akses))->assertSessionHas('error', fn ($m) => str_contains($m, 'kedaluwarsa'));
    }

    public function test_alur_darurat_bypass_consent_dengan_bukti_pengantar(): void
    {
        $this->pasien->update(['ihs_number' => 'P00000000009']); // belum consent, tetap bisa dibuka saat darurat
        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->post(route('ssrme.darurat', $this->pasien), ['dokter_id' => $this->dokter->id, 'alasan' => 'singkat'])
            ->assertSessionHasErrors(['alasan', 'pengantar_nama', 'pengantar_hubungan', 'pernyataan']);
        $this->assertSame(0, SsrmeAkses::count());

        $res = $this->actingAs($perawat)->post(route('ssrme.darurat', $this->pasien), [
            'dokter_id' => $this->dokter->id, 'alasan' => 'Pasien tidak sadar pasca kecelakaan lalu lintas', 'pengantar_nama' => 'Budi',
            'pengantar_hubungan' => 'Warga', 'pernyataan' => 1,
        ]);
        $this->assertStringStartsWith('https://satusehat.kemkes.go.id/simulasi/rekammedis/', $res->headers->get('Location'));
        $akses = SsrmeAkses::firstOrFail();
        $this->assertSame(['darurat', 'dibuka', 'Budi'], [$akses->jenis, $akses->status, $akses->pengantar_nama]);
        foreach (['chl', 'shl'] as $ep) {
            $this->assertSame('EMERGENCY', json_decode(SatuSehatLog::where('endpoint', "ssrme/v2/ntl/$ep")->value('request'), true)['type_medical_summary']);
        }
        $this->assertStringContainsString('DARURAT', AuditLog::where('aksi', 'buka_darurat')->value('keterangan'));
        $this->actingAs($perawat)->get(route('ssrme.index', $this->pasien))->assertSee('Darurat')->assertSee('Pengantar: Budi (Warga)');
    }

    public function test_galat_ssrme_dan_hak_akses(): void
    {
        // Dokter tidak terdaftar di organisasi (aturan simulator: ID berakhiran 0)
        $this->dokter->update(['ihs_number' => 'N10000000010']);
        $this->actingAs($this->dr)->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak terdaftar sebagai organization'));
        $this->assertSame('gagal', SsrmeAkses::firstOrFail()->status);

        // Nakes ber-id UUID (aturan simulator: NIK berakhiran 55) tersimpan utuh, tidak memicu galat tanpa pesan
        $this->dokter->update(['ihs_number' => null, 'nik' => '3201000000000155']);
        $this->actingAs($this->dr)->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(36, strlen($this->dokter->fresh()->ihs_number));

        // NIK pasien kosong → tidak bisa dicari ID SATUSEHAT-nya
        $tanpaNik = Pasien::create(['no_rm' => '000002', 'nama' => 'Tanpa NIK', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $this->actingAs($this->dr)->post(route('ssrme.consent', $tanpaNik), ['dokter_id' => $this->dokter->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'NIK pasien'));

        $this->actingAs($this->user('kasir'))->get(route('ssrme.index', $this->pasien))->assertForbidden();
        $this->actingAs($this->user('pendaftaran'))->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id])->assertForbidden();

        Outlet::aktif()->update(['pengaturan' => ['modul_satusehat' => false]]);
        $this->actingAs($this->dr)->get(route('ssrme.index', $this->pasien))->assertNotFound();
    }
}
