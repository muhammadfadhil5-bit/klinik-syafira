<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin mencentang akses tambahan per akun: kasir, pendaftaran, perawat, atur kwitansi. */
class AksesTambahanTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $akses = []): User
    {
        $user = User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role, 'akses_tambahan' => $akses]);
        $user->outlets()->sync([Outlet::aktif()->id]);

        return $user;
    }

    public function test_tanpa_centang_tidak_ada_yang_berubah(): void
    {
        $this->actingAs($this->user('pendaftaran'))->get('/kasir')->assertForbidden();
        $this->get('/pengaturan/kwitansi')->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee(route('kasir.index'), false)->assertDontSee(route('kwitansi.edit'), false);
    }

    public function test_centang_menambah_menu_dan_akses_tanpa_menghilangkan_peran_utama(): void
    {
        $this->actingAs($this->user('pendaftaran', ['kasir', 'kwitansi']));

        $this->get('/dashboard')->assertOk()->assertSee(route('kasir.index'), false)->assertSee(route('pendaftaran.index'), false)->assertSee(route('kwitansi.edit'), false);
        $this->get('/kasir')->assertOk();
        $this->get('/pendaftaran')->assertOk();
        $this->get('/pengaturan/kwitansi')->assertOk();
        $this->get('/pengguna')->assertForbidden();
    }

    public function test_hanya_admin_yang_mencentang_dan_pilihannya_dibatasi(): void
    {
        $petugas = $this->user('kasir');
        $isi = fn (array $akses) => ['name' => 'Tono', 'username' => $petugas->username, 'email' => $petugas->email, 'role' => 'kasir', 'is_active' => 1,
            'outlets' => [Outlet::aktif()->id], 'akses_tambahan' => $akses];

        $this->actingAs($this->user('kasir'))->put("/pengguna/{$petugas->id}", $isi(['perawat']))->assertForbidden();
        $this->actingAs($this->user('admin'));
        $this->put("/pengguna/{$petugas->id}", $isi(['admin']))->assertSessionHasErrors('akses_tambahan.0');
        $this->put("/pengguna/{$petugas->id}", $isi(['perawat']))->assertSessionHasNoErrors();
        $this->assertSame(['perawat'], $petugas->fresh()->akses_tambahan);
        $this->get("/pengguna/{$petugas->id}/edit")->assertOk()->assertSee('Akses tambahan');

        $this->put("/pengguna/{$petugas->id}", array_diff_key($isi([]), ['akses_tambahan' => 1]))->assertSessionHasNoErrors();
        $this->assertSame([], $petugas->fresh()->akses_tambahan);
    }

    public function test_notifikasi_peran_tambahan_ikut_diterima(): void
    {
        Notifikasi::create(['outlet_id' => Outlet::aktif()->id, 'role' => 'kasir', 'jenis' => 'uji', 'judul' => 'Untuk kasir', 'pesan' => 'uji']);

        $this->assertSame(0, Notifikasi::untuk($this->user('pendaftaran'))->count());
        $this->assertSame(1, Notifikasi::untuk($this->user('pendaftaran', ['kasir']))->count());
    }
}
