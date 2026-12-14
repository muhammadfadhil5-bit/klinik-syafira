<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PoliEksekutifTest extends TestCase
{
    use RefreshDatabase;

    private Poli $eksekutif;

    private Dokter $dokter;

    private Penjamin $umum;

    private Penjamin $bpjs;

    private Pasien $pasien;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'poli_eksekutif', 'farmasi'], 'pengaturan' => ['biaya_admin' => 5000]]);
        Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->eksekutif = Poli::create(['kode' => 'E', 'nama' => 'Poli Eksekutif', 'eksekutif' => true, 'persen_eksekutif' => 50, 'biaya_layanan' => 25000]);
        $this->dokter = Dokter::create(['poli_id' => $this->eksekutif->id, 'nama' => 'dr. VIP', 'tarif_konsul' => 100000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS', 'jenis' => 'bpjs']);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien VIP', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $this->umum->id, 'no_kartu' => '0001234567890']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    public function test_tarif_eksekutif_dan_biaya_layanan_sampai_kasir(): void
    {
        $tx = Tindakan::create(['kode' => 'T1', 'nama' => 'Nebulizer', 'tarif' => 60000]);
        $this->actingAs($this->user('pendaftaran'))->get('/pendaftaran')->assertSee('Eksekutif');
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->eksekutif->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();
        $icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']],
            'tindakan' => [['tindakan_id' => $tx->id, 'qty' => 1]], 'aksi' => 'selesai'])->assertSessionHasNoErrors();
        $this->assertEquals(90000, (float) $k->tindakans()->sum('subtotal'), 'Tindakan +50%');

        $this->actingAs($this->user('kasir'))->get("/kasir/{$k->id}")->assertOk()->assertSee('termasuk layanan Poli Eksekutif');
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 500000])->assertSessionHasNoErrors();
        $p = $k->fresh()->pembayaran;
        $this->assertEquals(150000, (float) $p->biaya_konsul, 'Konsul +50%');
        $this->assertEquals(30000, (float) $p->biaya_admin, 'Admin 5rb + layanan eksekutif 25rb');
        $this->assertEquals(270000, (float) $p->total);
    }

    public function test_bpjs_ditolak_dan_poli_tersembunyi_bila_layanan_tidak_aktif(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->eksekutif->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->bpjs->id])
            ->assertSessionHasErrors('penjamin_id');

        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi']]);
        $this->actingAs($this->user('pendaftaran'))->get('/pendaftaran')->assertOk()->assertDontSee('Poli Eksekutif');
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->eksekutif->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id])
            ->assertSessionHasErrors('poli_id');
    }

    public function test_admin_mengatur_poli_eksekutif_di_master(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/master/poli')->assertOk()->assertSee('Kenaikan tarif eksekutif');
        $this->actingAs($admin)->post('/master/poli', ['kode' => 'V', 'nama' => 'Poli VIP Anak', 'warna' => 'amber', 'eksekutif' => 1, 'persen_eksekutif' => 30, 'biaya_layanan' => '', 'is_active' => 1])->assertSessionHasNoErrors();
        $v = Poli::where('kode', 'V')->firstOrFail();
        $this->assertTrue($v->eksekutif);
        $this->assertEquals(0, (float) $v->biaya_layanan);

        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        $this->actingAs($admin)->get('/master/poli')->assertOk()->assertDontSee('Kenaikan tarif eksekutif');
    }
}
