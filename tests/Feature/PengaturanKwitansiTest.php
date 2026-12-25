<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Pembayaran;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bentuk kwitansi kasir bisa diatur per outlet; data pasien dan biaya tetap otomatis. */
class PengaturanKwitansiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function pembayaran(): Pembayaran
    {
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Uji', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01']);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id,
        ])->assertSessionHasNoErrors();
        $kunjungan = Kunjungan::latest('id')->firstOrFail();
        $kunjungan->forceFill(['status' => 'kasir'])->save();
        $this->actingAs($this->user('kasir'))->post("/kasir/{$kunjungan->id}", ['metode' => 'tunai', 'bayar' => 1000000])->assertSessionHasNoErrors();

        return Pembayaran::latest('id')->firstOrFail();
    }

    /** @param array<string, mixed> $isi */
    private function simpan(array $isi = [], string $role = 'admin')
    {
        return $this->actingAs($this->user($role))->put('/pengaturan/kwitansi', $isi + [
            'kertas' => 'A5', 'judul' => 'INVOICE', 'logo' => 0, 'kop' => 'Izin Klinik 123', 'catatan' => 'Obat tidak dapat dikembalikan', 'penanda' => 'Petugas Kasir',
        ]);
    }

    public function test_bawaan_sama_dengan_kwitansi_sekarang(): void
    {
        $p = $this->pembayaran();

        $this->actingAs($this->user('kasir'))->get("/kasir/invoice/{$p->id}")->assertOk()
            ->assertSee('KWITANSI')->assertSee('size: A4', false)->assertDontSee('kwitansi-a5', false);
    }

    public function test_isian_admin_dipakai_di_kwitansi(): void
    {
        $p = $this->pembayaran();
        $this->simpan()->assertSessionHasNoErrors()->assertRedirect('/pengaturan/kwitansi');

        $this->actingAs($this->user('kasir'))->get("/kasir/invoice/{$p->id}")->assertOk()
            ->assertSee('INVOICE')->assertSee('Izin Klinik 123')->assertSee('Obat tidak dapat dikembalikan')->assertSee('Petugas Kasir')
            ->assertSee('size: A5', false)->assertSee('kwitansi-a5', false)->assertSee('Pasien Uji')->assertSee($p->no_invoice);
    }

    public function test_hanya_admin_dan_ukuran_hanya_a4_atau_a5(): void
    {
        $this->simpan([], 'kasir')->assertForbidden();
        $this->simpan(['kertas' => 'A3'])->assertSessionHasErrors('kertas');
        $this->actingAs($this->user('admin'))->get('/pengaturan/kwitansi')->assertOk()->assertSee('Ukuran kertas');
    }

    public function test_menyimpan_setelan_outlet_tidak_menghapus_pengaturan_kwitansi(): void
    {
        $this->simpan()->assertSessionHasNoErrors();
        $outlet = Outlet::aktif()->fresh();

        $this->actingAs($this->user('admin'))->put("/outlet/{$outlet->id}", [
            'kode' => $outlet->kode, 'nama' => $outlet->nama, 'jenis_klinik' => $outlet->jenis_klinik, 'is_active' => 1, 'layanan' => ['rawat_jalan'],
            'setelan' => ['biaya_admin' => 5000],
        ])->assertSessionHasNoErrors();

        $this->assertSame('A5', $outlet->fresh()->setelan('kwitansi_kertas'));
    }
}
