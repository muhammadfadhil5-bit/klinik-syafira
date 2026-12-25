<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatasPemeriksaanTest extends TestCase
{
    use RefreshDatabase;

    private Kunjungan $k;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Uji', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01']);
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id,
        ])->assertSessionHasNoErrors();
        $this->k = Kunjungan::latest('id')->firstOrFail();
    }

    /** @param  list<string>  $akses */
    private function user(string $role, array $akses = []): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role, 'akses_tambahan' => $akses]);
    }

    /** @return array<string, mixed> */
    private function isianLengkap(string $aksi): array
    {
        return ['nadi' => 90, 'subjektif' => 'S baru', 'objektif' => 'O baru', 'asesmen' => 'A baru', 'plan' => 'P baru',
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'aksi' => $aksi];
    }

    public function test_perawat_hanya_menyimpan_sampai_objektif_tanpa_menimpa_isian_dokter(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->k->id}", [
            'asesmen' => 'A dokter', 'plan' => 'P dokter', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'aksi' => 'simpan',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user('perawat'))->put("/pemeriksaan/{$this->k->id}", ['nadi' => 80, 'subjektif' => 'batuk', 'objektif' => 'KU baik', 'asesmen' => 'diubah', 'plan' => 'diubah', 'diagnosa' => [], 'aksi' => 'simpan'])
            ->assertSessionHasNoErrors();

        $pm = $this->k->pemeriksaan()->first();
        $this->assertSame(['batuk', 'KU baik', 'A dokter', 'P dokter'], [$pm->subjektif, $pm->objektif, $pm->asesmen, $pm->plan]);
        $this->assertSame(80, (int) $pm->nadi);
        $this->assertSame(1, $this->k->diagnosas()->count());
        $this->assertSame('diperiksa', $this->k->fresh()->status);
    }

    public function test_perawat_tidak_bisa_menyelesaikan_pemeriksaan(): void
    {
        $this->actingAs($this->user('perawat'))->put("/pemeriksaan/{$this->k->id}", $this->isianLengkap('selesai'))->assertForbidden();
        $this->assertNotSame('kasir', $this->k->fresh()->status);
    }

    public function test_akses_tambahan_perawat_ikut_dibatasi(): void
    {
        $this->actingAs($this->user('pendaftaran', ['perawat']))->put("/pemeriksaan/{$this->k->id}", $this->isianLengkap('selesai'))->assertForbidden();
    }

    public function test_admin_hanya_bisa_melihat(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get("/pemeriksaan/{$this->k->id}")->assertOk()->assertDontSee('value="selesai"', false)->assertDontSee('Simpan Draf');
        $this->actingAs($admin)->put("/pemeriksaan/{$this->k->id}", $this->isianLengkap('simpan'))->assertForbidden();
        $this->assertNull($this->k->pemeriksaan()->first());
    }

    public function test_tombol_sesuai_peran(): void
    {
        $this->actingAs($this->user('perawat'))->get("/pemeriksaan/{$this->k->id}")->assertOk()->assertSee('Simpan Draf')->assertDontSee('value="selesai"', false);
        $this->actingAs($this->user('bidan'))->get("/pemeriksaan/{$this->k->id}")->assertOk()->assertSee('value="selesai"', false);
        $this->actingAs($this->user('dokter'))->get("/pemeriksaan/{$this->k->id}")->assertOk()->assertSee('value="selesai"', false);
    }

    public function test_bidan_tetap_bisa_menyelesaikan(): void
    {
        $this->actingAs($this->user('bidan'))->put("/pemeriksaan/{$this->k->id}", $this->isianLengkap('selesai'))->assertSessionHasNoErrors();
        $this->assertSame('kasir', $this->k->fresh()->status);
    }
}
