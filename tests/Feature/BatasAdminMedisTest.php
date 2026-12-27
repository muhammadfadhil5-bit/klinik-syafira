<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BatasAdminMedisTest extends TestCase
{
    use RefreshDatabase;

    private const AKSI_MEDIS = [
        'igd.triase.simpan', 'igd.tangani', 'igd.disposisi',
        'persalinan.obstetri', 'persalinan.observasi', 'persalinan.observasi.hapus', 'persalinan.kala', 'persalinan.bayi', 'persalinan.selesai',
        'rawat-inap.cppt', 'rawat-inap.cppt.verifikasi', 'rawat-inap.pulang',
        'farmasi.revisi', 'farmasi.siapkan', 'farmasi.serahkan',
    ];

    public function test_semua_aksi_medis_menolak_admin(): void
    {
        foreach (self::AKSI_MEDIS as $nama) {
            $this->assertContains('medis', Route::getRoutes()->getByName($nama)->gatherMiddleware(), $nama);
        }
    }

    public function test_pembatas_menolak_admin_dan_meloloskan_tenaga_kesehatan(): void
    {
        Route::middleware(['web', 'auth', 'medis'])->post('/uji-medis', fn () => 'ok');
        $user = fn (string $role) => User::create(['name' => $role, 'username' => $role, 'email' => $role.'@t.test', 'password' => 'password', 'role' => $role]);

        $this->actingAs($user('admin'))->post('/uji-medis')->assertForbidden();
        $this->actingAs($user('dokter'))->post('/uji-medis')->assertOk();
        $this->actingAs($user('apoteker'))->post('/uji-medis')->assertOk();
    }

    public function test_form_triase_terlihat_tetapi_terkunci_untuk_admin(): void
    {
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'igd']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Jaga', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $user = fn (string $role) => User::create(['name' => $role, 'username' => $role, 'email' => $role.'@t.test', 'password' => 'password', 'role' => $role]);
        $this->actingAs($user('pendaftaran'))->post('/igd/daftar', [
            'mode' => 'baru', 'nama' => 'Tn. X', 'jenis_kelamin' => 'L', 'umur' => 40, 'dokter_id' => $dokter->id,
            'penjamin_id' => $umum->id, 'keluhan' => 'Nyeri dada', 'cara_datang' => 'keluarga', 'jenis_kasus' => 'non_trauma',
        ])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();
        $kunci = '<fieldset class="contents" disabled>';

        $this->actingAs($user('admin'))->get("/igd/{$k->id}/triase")->assertOk()->assertSee($kunci, false);
        $this->actingAs($user('perawat'))->get("/igd/{$k->id}/triase")->assertOk()->assertDontSee($kunci, false);
    }
}
