<?php

namespace Tests\Feature;

use App\Events\NotifikasiDikirim;
use App\Models\Notifikasi;
use App\Models\Outlet;
use App\Models\User;
use App\Services\Notif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class NotifikasiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    public function test_notifikasi_per_peran_dan_pengguna_disiarkan_ke_kanal_yang_tepat(): void
    {
        Event::fake([NotifikasiDikirim::class]);
        $kasir = $this->user('kasir');
        $outlet = Outlet::aktif();

        Notif::peran(['kasir', 'apoteker'], 'tagihan', 'Tagihan baru', ['pesan' => 'Tn. A', 'level' => 'penting']);
        Notif::pengguna($kasir->id, 'pribadi', 'Halo');
        Notif::pengguna(null, 'diabaikan', 'Tidak terkirim');

        $this->assertSame(3, Notifikasi::count());
        Event::assertDispatchedTimes(NotifikasiDikirim::class, 3);
        Event::assertDispatched(NotifikasiDikirim::class, fn ($e) => collect($e->broadcastOn())->map(fn ($c) => $c->name)->all()
            === ["private-outlet.{$outlet->id}.kasir", "private-outlet.{$outlet->id}.admin"]);
        Event::assertDispatched(NotifikasiDikirim::class, fn ($e) => collect($e->broadcastOn())->map(fn ($c) => $c->name)->all() === ["private-user.{$kasir->id}"]);
    }

    public function test_server_websocket_mati_tidak_menggagalkan_pelayanan(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'key' => 'k', 'secret' => 's', 'app_id' => '1',
            'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
            'client_options' => ['timeout' => 1],
        ]]);

        // Seperti pendaftaran: siaran terjadi saat transaksi selesai, di luar rescue pembuat notifikasi
        DB::transaction(fn () => Notif::peran('dokter', 'antrean', 'Pasien baru: Uji'));

        $this->assertDatabaseHas('notifikasis', ['role' => 'dokter', 'judul' => 'Pasien baru: Uji']);
    }

    public function test_otorisasi_kanal(): void
    {
        $kanal = Broadcast::driver()->getChannels();
        $outlet = Outlet::aktif();
        $kasir = $this->user('kasir');
        $admin = $this->user('admin');
        $lain = Outlet::create(['kode' => 'ZZ', 'nama' => 'Outlet Lain']);

        $this->assertTrue((bool) $kanal['user.{id}']($kasir, $kasir->id));
        $this->assertFalse((bool) $kanal['user.{id}']($kasir, $admin->id));
        $this->assertTrue((bool) $kanal['outlet.{outletId}.{role}']($kasir, $outlet->id, 'kasir'));
        $this->assertFalse((bool) $kanal['outlet.{outletId}.{role}']($kasir, $outlet->id, 'dokter'));
        $this->assertFalse((bool) $kanal['outlet.{outletId}.{role}']($kasir, $lain->id, 'kasir'));
        $this->assertTrue((bool) $kanal['outlet.{outletId}.{role}']($admin, $outlet->id, 'apoteker'));

        $kasir->update(['is_active' => false]);
        $this->assertFalse((bool) $kanal['outlet.{outletId}.{role}']($kasir->fresh(), $outlet->id, 'kasir'));
    }

    public function test_daftar_baca_dan_buka_hanya_milik_pengguna(): void
    {
        $kasir = $this->user('kasir');
        $dokter = $this->user('dokter');
        Notif::peran('kasir', 'tagihan', 'Tagihan A', ['url' => url('/kasir')]);
        Notif::peran('kasir', 'tagihan', 'Tagihan B');
        Notif::peran('dokter', 'antrean', 'Pasien baru');
        $untukDokter = Notifikasi::where('role', 'dokter')->firstOrFail();

        $this->actingAs($kasir)->getJson('/notifikasi')->assertOk()->assertJsonPath('belum', 2)->assertJsonCount(2, 'items')
            ->assertDontSee('Pasien baru');
        $this->actingAs($this->user('admin'))->getJson('/notifikasi')->assertJsonPath('belum', 3);

        $a = Notifikasi::where('judul', 'Tagihan A')->firstOrFail();
        $this->actingAs($kasir)->get("/notifikasi/{$a->id}")->assertRedirect(url('/kasir'));
        $this->actingAs($kasir)->get("/notifikasi/{$untukDokter->id}")->assertNotFound();
        $this->actingAs($kasir)->getJson('/notifikasi')->assertJsonPath('belum', 1);

        $this->actingAs($kasir)->postJson('/notifikasi/baca', ['id' => $untukDokter->id])->assertOk();
        $this->actingAs($dokter)->getJson('/notifikasi')->assertJsonPath('belum', 1);

        $this->actingAs($kasir)->postJson('/notifikasi/baca')->assertOk();
        $this->actingAs($kasir)->getJson('/notifikasi')->assertJsonPath('belum', 0)->assertJsonPath('items.0.dibaca', true);
        $this->actingAs($kasir)->get('/dashboard')->assertOk()->assertSee('notifikasi(', false);
    }
}
