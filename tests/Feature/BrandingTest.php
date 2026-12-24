<?php

namespace Tests\Feature;

use App\Models\Organisasi;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Nama PT hanya di landing & login; setelah login tampilan mengikuti outlet yang dibuka. */
class BrandingTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $a;

    private Outlet $b;

    protected function setUp(): void
    {
        parent::setUp();
        Organisasi::utama()->update(['nama' => 'Grup Uji']);
        $this->a = Outlet::aktif();
        $this->a->update(['nama' => 'Klinik Uji A']);
        $this->b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik Uji B', 'jenis_klinik' => 'pratama', 'is_active' => true]);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function bukaOutlet(User $admin, Outlet $outlet): void
    {
        $this->actingAs($admin)->post('/outlet-aktif', ['outlet_id' => $outlet->id])->assertRedirect('/dashboard');
    }

    public function test_u1_sidebar_mode_outlet_memuat_nama_outlet_bukan_nama_pt(): void
    {
        $admin = $this->user('admin');
        $this->bukaOutlet($admin, $this->a);

        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Klinik Uji A')->assertDontSee('Grup Uji');
    }

    public function test_u2_pindah_outlet_mengganti_nama_di_sidebar(): void
    {
        $admin = $this->user('admin');
        $this->bukaOutlet($admin, $this->b);

        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Klinik Uji B')->assertDontSee('Grup Uji');
    }

    public function test_u3_mode_pusat_memuat_nama_pt(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post('/outlet-aktif', ['outlet_id' => 'pusat'])->assertRedirect();

        $this->actingAs($admin)->get('/erp')->assertOk()->assertSee('Grup Uji');
    }

    public function test_u4_hasil_sama_di_server_pusat_maupun_lokal(): void
    {
        $admin = $this->user('admin');
        foreach (['pusat', 'lokal'] as $peran) {
            config(['klinik.peran' => $peran]);
            $this->bukaOutlet($admin, $this->a);
            $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Klinik Uji A')->assertDontSee('Grup Uji');
        }
    }

    public function test_u5_sidebar_memakai_logo_outlet_bila_ada_selain_itu_logo_pt(): void
    {
        $admin = $this->user('admin');
        Storage::fake('local');
        Storage::disk('local')->put('organisasi/logo.png', UploadedFile::fake()->image('o.png', 200, 200)->getContent());
        Organisasi::utama()->update(['logo_path' => 'organisasi/logo.png']);
        $this->a->update(['logo_path' => 'outlets/a.png']);

        $this->bukaOutlet($admin, $this->a);
        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee('/outlet-logo/'.$this->a->uuid, false)->assertDontSee('src="'.route('organisasi.logo'), false);

        $this->bukaOutlet($admin, $this->b);
        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee(route('organisasi.logo'), false)->assertDontSee('/outlet-logo/', false);
    }

    public function test_u6_halaman_login_memuat_nama_pt(): void
    {
        $this->get('/login')->assertOk()->assertSee('Grup Uji');
    }

    public function test_u7_footer_landing_memuat_nama_pt_bukan_nama_merek(): void
    {
        $tahun = now()->year;

        $this->get('/')->assertOk()->assertSee("© {$tahun} Grup Uji")->assertDontSee("© {$tahun} Klinik Syafira");
    }

    public function test_u9_logo_outlet_tidak_menggantikan_identitas_pt_di_header_landing(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('outlets/a.png', UploadedFile::fake()->image('a.png', 400, 100)->getContent());
        $this->a->update(['logo_path' => 'outlets/a.png']);

        $this->get('/')->assertOk()->assertSee('aria-label="Grup Uji, ke beranda"', false)
            ->assertDontSee('src="'.route('outlet.logo', $this->a->uuid), false);
    }

    public function test_u8_layar_antrean_tetap_memuat_logo_dan_nama_outlet(): void
    {
        $this->a->update(['logo_path' => 'outlets/a.png']);

        $this->actingAs($this->user('perawat'))->get('/antrean/layar')->assertOk()
            ->assertSee('Klinik Uji A')->assertSee('/outlet-logo/'.$this->a->uuid, false)->assertDontSee('Grup Uji');
    }
}
