<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\ResepItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kasir mengganti obat yang stoknya kurang dengan merek lain yang kandungan, dosis, dan bentuknya sama. */
class GantiObatKasirTest extends TestCase
{
    use RefreshDatabase;

    private Kunjungan $kunjungan;

    private ResepItem $item;

    private Obat $habis;

    private Obat $pengganti;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Uji', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01']);
        $this->habis = $this->obat('OB-1', 'Merek A', 2, 500);
        $this->pengganti = $this->obat('OB-2', 'Merek B', 100, 700, 'amoxicillin ');

        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id,
        ])->assertSessionHasNoErrors();
        $this->kunjungan = Kunjungan::latest('id')->firstOrFail();
        $this->kunjungan->forceFill(['status' => 'kasir'])->save();
        $resep = $this->kunjungan->resep()->create(['no_resep' => 'RSP-UJI']);
        $this->item = $resep->items()->create(['obat_id' => $this->habis->id, 'qty' => 10, 'aturan_pakai' => '3x1', 'harga' => 500, 'subtotal' => 5000]);
    }

    private function obat(string $kode, string $nama, int $stok, int $harga, ?string $kandungan = 'Amoxicillin', string $dosis = '500 mg', string $bentuk = 'Tablet'): Obat
    {
        return Obat::create(['kode' => $kode, 'nama' => $nama, 'satuan' => 'Tablet', 'harga_beli' => 100, 'harga_jual' => $harga, 'stok' => $stok, 'stok_minimal' => 0, 'is_active' => true,
            'kandungan' => $kandungan, 'dosis' => $dosis, 'bentuk' => $bentuk]);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function ganti(Obat $obat, string $role = 'kasir')
    {
        return $this->actingAs($this->user($role))->post("/kasir/{$this->kunjungan->id}/ganti-obat/{$this->item->id}", ['obat_id' => $obat->id]);
    }

    public function test_hanya_obat_sepadan_dan_cukup_stok_yang_ditawarkan(): void
    {
        $this->obat('OB-3', 'Beda Dosis', 100, 500, 'Amoxicillin', '250 mg');
        $this->obat('OB-4', 'Beda Bentuk', 100, 500, 'Amoxicillin', '500 mg', 'Sirup');
        $this->obat('OB-5', 'Beda Kandungan', 100, 500, 'Paracetamol');
        $this->obat('OB-6', 'Stok Kurang', 9, 500);

        $this->assertSame(['Merek B'], $this->habis->pengganti(10)->pluck('nama')->all());
        $this->actingAs($this->user('kasir'))->get("/kasir/{$this->kunjungan->id}")->assertOk()->assertSee('Merek B')->assertDontSee('Beda Dosis');
    }

    public function test_kasir_mengganti_obat_dan_harga_dihitung_ulang_serta_tercatat(): void
    {
        $this->ganti($this->pengganti)->assertSessionHasNoErrors();

        $item = $this->item->fresh();
        $this->assertSame([$this->pengganti->id, 10, '3x1', 7000.0], [$item->obat_id, (int) $item->qty, $item->aturan_pakai, (float) $item->subtotal]);
        $catatan = $this->kunjungan->revisis()->firstOrFail();
        $this->assertStringContainsString('Merek A', $catatan->alasan);
        $this->assertStringContainsString('Merek B', $catatan->alasan);
        $this->assertNotNull($catatan->user_id);
    }

    public function test_ditolak_bila_tidak_sepadan_stok_masih_cukup_sudah_dibayar_atau_bukan_kasir(): void
    {
        $lain = $this->obat('OB-5', 'Beda Kandungan', 100, 500, 'Paracetamol');
        $this->ganti($lain)->assertSessionHasErrors('ganti');
        $this->ganti($this->pengganti, 'pendaftaran')->assertForbidden();

        $this->habis->update(['stok' => 50]);
        $this->ganti($this->pengganti)->assertSessionHasErrors('ganti');
        $this->habis->update(['stok' => 2]);

        $this->actingAs($this->user('kasir'))->post("/kasir/{$this->kunjungan->id}", ['metode' => 'tunai', 'bayar' => 1000000])->assertSessionHasNoErrors();
        $this->ganti($this->pengganti)->assertStatus(422);
        $this->assertSame($this->habis->id, $this->item->fresh()->obat_id);
    }

    public function test_obat_tanpa_isian_kandungan_tidak_punya_pengganti_dan_apoteker_bisa_mengisinya(): void
    {
        $this->habis->update(['kandungan' => null]);
        $this->assertCount(0, $this->habis->pengganti(10));

        $this->actingAs($this->user('apoteker'))->put("/obat/{$this->habis->id}", [
            'kode' => 'OB-1', 'nama' => 'Merek A', 'satuan' => 'Tablet', 'harga_beli' => 100, 'harga_jual' => 500, 'stok_minimal' => 0, 'is_active' => 1,
            'kandungan' => 'Amoxicillin', 'dosis' => '500 mg', 'bentuk' => 'Tablet',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Merek B'], $this->habis->fresh()->pengganti(10)->pluck('nama')->all());
    }
}
