<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\SinkronAntrean;
use App\Models\User;
use App\Services\Sinkron\AntreanSinkron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HibridCloudTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'username' => 'admin'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'admin']);
    }

    /** @return array<string, mixed> */
    private function isianOutlet(Outlet $outlet, array $setelan = []): array
    {
        return ['kode' => $outlet->kode, 'nama' => $outlet->nama, 'jenis_klinik' => 'pratama', 'is_active' => 1, 'layanan_form' => 1,
            'layanan' => ['rawat_jalan'], 'setelan' => ['biaya_admin' => 0] + $setelan];
    }

    private function pasien(string $nama = 'Budi'): Pasien
    {
        $penjamin = Penjamin::firstOrCreate(['nama' => 'Umum'], ['jenis' => 'umum']);

        return Pasien::create(['no_rm' => Pasien::nextNoRm(), 'nama' => $nama, 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $penjamin->id]);
    }

    private function aktifkanHibrid(Outlet $outlet, bool $aktif = true): void
    {
        $outlet->update(['pengaturan' => array_merge($outlet->pengaturan ?? [], ['hibrid' => $aktif])]);
    }

    public function test_semua_tabel_sinkron_punya_id_global(): void
    {
        foreach (['akuns', 'audit_logs', 'jurnal_details', 'ranap_tagihans', 'ambulans', 'tarif_khusus', 'transfer_stok_items'] as $tabel) {
            $this->assertTrue(Schema::hasColumn($tabel, 'uuid'), "$tabel belum punya kolom uuid");
        }
        $akun = Akun::create(['kode' => '9-999', 'nama' => 'Uji', 'tipe' => 'beban', 'saldo_normal' => 'D']);
        $this->assertSame(26, strlen($akun->uuid));
    }

    public function test_hibrid_nonaktif_secara_bawaan_dan_tidak_mencatat(): void
    {
        config(['klinik.peran' => 'outlet']);
        $this->assertFalse(Outlet::aktif()->isHibrid());

        $this->pasien();
        $this->assertSame(0, SinkronAntrean::count());
    }

    public function test_server_pusat_tidak_mencatat_walau_outlet_hibrid(): void
    {
        $this->aktifkanHibrid(Outlet::aktif());
        $this->pasien();
        $this->assertSame(0, SinkronAntrean::count());
    }

    public function test_server_lokal_outlet_hibrid_mencatat_perubahan_tanpa_dobel(): void
    {
        config(['klinik.peran' => 'outlet']);
        $outlet = Outlet::aktif();
        $this->aktifkanHibrid($outlet);

        $pasien = $this->pasien();
        $antrean = SinkronAntrean::where('tabel', 'pasiens')->where('uuid', $pasien->uuid)->sole();
        $this->assertSame('simpan', $antrean->aksi);
        $this->assertSame($outlet->id, $antrean->outlet_id);

        // Perubahan berulang sebelum terkirim digabung ke satu baris tertunda
        $pasien->update(['telepon' => '0811']);
        $this->assertSame(1, SinkronAntrean::where('uuid', $pasien->uuid)->count());

        // Setelah terkirim, perubahan berikutnya membuat baris baru
        $antrean->update(['terkirim_at' => now()]);
        $pasien->delete();
        $this->assertSame('hapus', SinkronAntrean::tertunda()->where('uuid', $pasien->uuid)->sole()->aksi);

        // Jejak audit ikut tersinkron, tetapi antrean sinkron sendiri tidak diaudit (tidak berputar)
        $this->assertSame(0, AuditLog::where('objek_tipe', SinkronAntrean::class)->count());
        $this->assertTrue(SinkronAntrean::where('tabel', 'audit_logs')->exists());

        // Data kiriman pusat diterapkan tanpa memantul ke antrean
        AntreanSinkron::tanpaCatat(fn () => $this->pasien('Dari Pusat'));
        $this->assertFalse(SinkronAntrean::where('uuid', Pasien::where('nama', 'Dari Pusat')->value('uuid'))->exists());
    }

    public function test_data_outlet_lain_mengikuti_setelan_outlet_pemiliknya(): void
    {
        config(['klinik.peran' => 'outlet']);
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik B', 'jenis_klinik' => 'pratama', 'is_active' => true]);
        $this->aktifkanHibrid($b);

        $pasienA = $this->pasien('Pasien A');
        $this->assertFalse(SinkronAntrean::where('uuid', $pasienA->uuid)->exists(), 'Outlet A tidak hibrid');

        Outlet::pakai($b);
        $pasienB = $this->pasien('Pasien B');
        $this->assertSame($b->id, SinkronAntrean::where('uuid', $pasienB->uuid)->sole()->outlet_id);
    }

    public function test_setelan_outlet_mengaktifkan_hibrid_dan_mengelola_token(): void
    {
        $admin = $this->admin();
        $outlet = Outlet::aktif();

        $this->actingAs($admin)->get("/outlet/{$outlet->id}/edit?tab=hibrid")->assertOk()->assertSee('Aktifkan hibrid cloud');

        // Aktifkan → token dibuat, ditampilkan sekali, hanya hash yang tersimpan
        $res = $this->actingAs($admin)->put("/outlet/{$outlet->id}", $this->isianOutlet($outlet, ['hibrid' => 1]))->assertSessionHasNoErrors();
        $token = session('token_sinkron');
        $res->assertRedirect(route('outlet.edit', [$outlet, 'tab' => 'hibrid']));
        $outlet->refresh();
        $this->assertTrue($outlet->isHibrid());
        $this->assertStringStartsWith($outlet->kode.'.', $token);
        $this->assertNotSame($token, $outlet->sinkron_token);
        $this->assertTrue($outlet->cocokTokenSinkron($token));
        $this->assertArrayNotHasKey('sinkron_token', $outlet->toArray());

        // Simpan ulang tanpa minta token baru → token tetap
        $this->actingAs($admin)->put("/outlet/{$outlet->id}", $this->isianOutlet($outlet, ['hibrid' => 1]))->assertSessionHasNoErrors();
        $this->assertNull(session('token_sinkron'));
        $this->assertTrue($outlet->refresh()->cocokTokenSinkron($token));

        // Token baru → token lama tidak berlaku
        $this->actingAs($admin)->put("/outlet/{$outlet->id}", $this->isianOutlet($outlet, ['hibrid' => 1]) + ['token_baru' => 1]);
        $tokenBaru = session('token_sinkron');
        $outlet->refresh();
        $this->assertFalse($outlet->cocokTokenSinkron($token));
        $this->assertTrue($outlet->cocokTokenSinkron($tokenBaru));

        // Matikan hibrid → token dicabut
        $this->actingAs($admin)->put("/outlet/{$outlet->id}", $this->isianOutlet($outlet, ['hibrid' => 0]))->assertSessionHasNoErrors();
        $outlet->refresh();
        $this->assertFalse($outlet->isHibrid());
        $this->assertFalse($outlet->cocokTokenSinkron($tokenBaru));
        $this->assertNull($outlet->sinkron_token_at);
    }
}
