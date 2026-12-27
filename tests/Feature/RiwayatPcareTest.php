<?php

namespace Tests\Feature;

use App\Models\BpjsLog;
use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiwayatPcareTest extends TestCase
{
    use RefreshDatabase;

    private Kunjungan $k;

    private Pasien $pasien;

    protected function setUp(): void
    {
        parent::setUp();
        config(['bpjs.mode' => 'simulasi', 'bpjs.auto_sync' => false]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum', 'kd_poli_bpjs' => '001']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $bpjs = Penjamin::create(['nama' => 'BPJS Kesehatan', 'jenis' => 'bpjs']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nama' => 'Siti Aminah', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1988-03-04',
            'penjamin_id' => $bpjs->id, 'no_kartu' => '0001234567891']);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $bpjs->id,
        ])->assertSessionHasNoErrors();
        $this->k = Kunjungan::latest('id')->firstOrFail();
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    public function test_admin_menarik_riwayat_tanpa_isinya_disimpan_di_log(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->getJson("/bpjs/riwayat/{$this->pasien->id}")->assertOk()
            ->assertJsonPath('simulasi', true)
            ->assertJsonPath('riwayat.0.poli', 'POLI UMUM')
            ->assertJsonPath('riwayat.0.diagnosa.0', 'J06.9 - Acute upper respiratory infection');

        $log = BpjsLog::where('endpoint', 'like', 'kunjungan/peserta/%')->firstOrFail();
        $this->assertNull($log->response);
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertDatabaseHas('audit_logs', ['kategori' => 'bpjs', 'aksi' => 'tarik_riwayat', 'objek_id' => $this->pasien->id]);
    }

    public function test_selain_admin_tidak_bisa_menarik(): void
    {
        foreach (['dokter', 'bidan', 'perawat', 'pendaftaran', 'admin_outlet'] as $role) {
            $this->actingAs($this->user($role))->getJson("/bpjs/riwayat/{$this->pasien->id}")->assertForbidden();
        }
    }

    public function test_tombol_hanya_untuk_admin_dan_pasien_berkartu(): void
    {
        $url = "/pasien/{$this->pasien->id}";

        $this->actingAs($this->user('admin'))->get($url)->assertOk()->assertSee('Tarik riwayat PCare');
        $this->actingAs($this->user('dokter'))->get($url)->assertOk()->assertDontSee('Tarik riwayat PCare');
        $this->actingAs($this->user('admin'))->get("/pemeriksaan/{$this->k->id}")->assertOk()->assertDontSee('Tarik riwayat PCare');
        $this->pasien->update(['no_kartu' => null]);
        $this->pasien->asuransis()->delete();
        $this->actingAs($this->user('admin'))->get($url)->assertOk()->assertDontSee('Tarik riwayat PCare');
    }

    public function test_tombol_rme_nasional_di_halaman_pasien_hanya_untuk_admin(): void
    {
        $url = "/pasien/{$this->pasien->id}";
        $tombol = route('ssrme.index', $this->pasien);

        $this->actingAs($this->user('admin'))->get($url)->assertOk()->assertSee($tombol, false);
        $this->actingAs($this->user('dokter'))->get($url)->assertOk()->assertDontSee($tombol, false);
    }
}
