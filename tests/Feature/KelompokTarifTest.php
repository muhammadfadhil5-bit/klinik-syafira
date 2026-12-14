<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\KelompokTarif;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Setting;
use App\Models\TarifKhusus;
use App\Models\Tindakan;
use App\Models\User;
use App\Services\Tarif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KelompokTarifTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Penjamin $asuransi;

    private KelompokTarif $kelompok;

    private Pasien $pasien;

    private Obat $obat;

    private Tindakan $tindakan;

    private Tindakan $tindakanKhusus;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put(['nama_klinik' => 'Klinik Uji', 'biaya_admin' => 0]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->kelompok = KelompokTarif::create(['kode' => 'ASR-A', 'nama' => 'Asuransi A', 'persen_tindakan' => 20, 'persen_obat' => 10, 'persen_konsul' => 50]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->asuransi = Penjamin::create(['nama' => 'Asuransi Uji', 'jenis' => 'asuransi', 'kelompok_tarif_id' => $this->kelompok->id, 'persen_tanggungan' => 80, 'plafon_kunjungan' => 100000]);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Tarif', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->asuransi->id]);
        $this->obat = Obat::create(['kode' => 'OB1', 'nama' => 'Paracetamol', 'satuan' => 'Tablet', 'harga_beli' => 300, 'harga_jual' => 1000, 'stok' => 0]);
        $this->obat->mutasi(50, 'masuk', 'Stok awal');
        $this->tindakan = Tindakan::create(['kode' => 'T1', 'nama' => 'Nebulizer', 'tarif' => 50000]);
        $this->tindakanKhusus = Tindakan::create(['kode' => 'T2', 'nama' => 'Gula Darah', 'tarif' => 25000]);
        TarifKhusus::create(['kelompok_tarif_id' => $this->kelompok->id, 'item_type' => 'tindakan', 'item_id' => $this->tindakanKhusus->id, 'harga' => 15000]);
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function kunjungan(Penjamin $penjamin): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id,
            'poli_id' => $this->poli->id,
            'dokter_id' => $this->dokter->id,
            'penjamin_id' => $penjamin->id,
        ])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();

        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'tindakan' => [['tindakan_id' => $this->tindakan->id, 'qty' => 1], ['tindakan_id' => $this->tindakanKhusus->id, 'qty' => 2]],
            'resep' => [['obat_id' => $this->obat->id, 'qty' => 10, 'aturan_pakai' => '3 x 1']],
            'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();

        return $k->fresh(['resep.items', 'tindakans']);
    }

    public function test_harga_mengikuti_persen_kelompok_dan_harga_khusus(): void
    {
        $tarif = Tarif::untuk($this->asuransi);
        $this->assertEquals(60000, $tarif->tindakan($this->tindakan), 'Tarif umum +20%');
        $this->assertEquals(15000, $tarif->tindakan($this->tindakanKhusus), 'Harga khusus menimpa persen');
        $this->assertEquals(1100, $tarif->obat($this->obat));
        $this->assertEquals(75000, $tarif->konsul($this->dokter));

        $umum = Tarif::untuk($this->umum);
        $this->assertEquals(50000, $umum->tindakan($this->tindakan));
        $this->assertEquals(25000, $umum->tindakan($this->tindakanKhusus));

        // Kelompok nonaktif → kembali ke tarif umum
        $this->kelompok->update(['is_active' => false]);
        $this->assertEquals(50000, Tarif::untuk($this->asuransi->fresh())->tindakan($this->tindakan));
    }

    public function test_diskon_persen_negatif_tidak_di_bawah_nol(): void
    {
        $this->kelompok->update(['persen_obat' => -150]);
        $this->assertEquals(0, Tarif::untuk($this->asuransi->fresh())->obat($this->obat));
    }

    public function test_tanggungan_memakai_persen_dan_plafon(): void
    {
        $this->assertEquals(40000, Tarif::tanggungan($this->asuransi, 50000), '80% dari 50rb');
        $this->assertEquals(100000, Tarif::tanggungan($this->asuransi, 500000), 'Dibatasi plafon');
        $this->assertEquals(0, Tarif::tanggungan($this->umum, 500000));
        $tanpaAturan = Penjamin::create(['nama' => 'Perusahaan', 'jenis' => 'perusahaan']);
        $this->assertEquals(70000, Tarif::tanggungan($tanpaAturan, 70000), 'Default penjamin non-umum 100%');
    }

    public function test_pemeriksaan_dan_kasir_memakai_tarif_kelompok(): void
    {
        $k = $this->kunjungan($this->asuransi);

        $this->assertEquals(60000 + 2 * 15000, (float) $k->tindakans->sum('subtotal'));
        $this->assertEquals(11000, (float) $k->resep->items->sum('subtotal'));

        // Kasir tanpa isian "ditanggung" → otomatis 80% dari total, dibatasi plafon 100rb
        // Total = konsul 75rb + tindakan 90rb + obat 11rb = 176rb → 80% = 140,8rb → plafon 100rb
        $this->actingAs($this->user('kasir'))->get("/kasir/{$k->id}")->assertOk()->assertSee('plafon', false);
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 76000])->assertSessionHasNoErrors();

        $bayar = $k->fresh()->pembayaran;
        $this->assertEquals(75000, (float) $bayar->biaya_konsul);
        $this->assertEquals(176000, (float) $bayar->total);
        $this->assertEquals(100000, (float) $bayar->ditanggung_penjamin);
    }

    public function test_kasir_masih_bisa_mengubah_tanggungan(): void
    {
        $k = $this->kunjungan($this->asuransi);
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 176000, 'ditanggung_penjamin' => 0])->assertSessionHasNoErrors();
        $this->assertEquals(0, (float) $k->fresh()->pembayaran->ditanggung_penjamin);
    }

    public function test_pasien_umum_tidak_ada_tanggungan_walau_diisi(): void
    {
        $k = $this->kunjungan($this->umum);
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 200000, 'ditanggung_penjamin' => 50000])->assertSessionHasNoErrors();
        $bayar = $k->fresh()->pembayaran;
        $this->assertEquals(50000 + 50000 + 50000 + 10000, (float) $bayar->total);
        $this->assertEquals(0, (float) $bayar->ditanggung_penjamin);
    }

    public function test_ganti_penjamin_di_kasir_menghitung_ulang_harga(): void
    {
        $k = $this->kunjungan($this->umum);
        $this->assertEquals(100000, (float) $k->tindakans->sum('subtotal'));

        $this->actingAs($this->user('kasir'))->put("/kasir/{$k->id}/revisi", [
            'penjamin_id' => $this->asuransi->id,
            'tindakan' => $k->tindakans->map(fn ($t) => ['tindakan_id' => $t->tindakan_id, 'qty' => $t->qty, 'tarif' => (float) $t->tarif])->all(),
            'alasan' => 'Pasien ternyata pakai asuransi',
        ])->assertSessionHasNoErrors();

        $k->refresh()->load(['tindakans', 'resep.items']);
        $this->assertEquals(90000, (float) $k->tindakans->sum('subtotal'));
        $this->assertEquals(11000, (float) $k->resep->items->sum('subtotal'));

        // Tarif yang diubah kasir saat ganti penjamin tetap dipakai
        $this->actingAs($this->user('kasir'))->put("/kasir/{$k->id}/revisi", [
            'penjamin_id' => $this->umum->id,
            'tindakan' => $k->tindakans->map(fn ($t) => ['tindakan_id' => $t->tindakan_id, 'qty' => $t->qty, 'tarif' => $t->tindakan_id === $this->tindakan->id ? 40000 : (float) $t->tarif])->all(),
            'alasan' => 'Kembali umum, nebulizer paket',
        ])->assertSessionHasNoErrors();

        $k->refresh()->load('tindakans');
        $this->assertEquals(40000, (float) $k->tindakans->firstWhere('tindakan_id', $this->tindakan->id)->tarif);
        $this->assertEquals(25000, (float) $k->tindakans->firstWhere('tindakan_id', $this->tindakanKhusus->id)->tarif);
    }

    public function test_admin_mengelola_kelompok_dan_harga_khusus(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post('/master/kelompok-tarif', [
            'kode' => 'CORP', 'nama' => 'Corporate', 'persen_tindakan' => -10, 'persen_obat' => 0, 'persen_konsul' => 0, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $corp = KelompokTarif::where('kode', 'CORP')->firstOrFail();

        $this->actingAs($admin)->put("/master/penjamin/{$this->umum->id}", [
            'nama' => 'Umum', 'jenis' => 'umum', 'kelompok_tarif_id' => '', 'persen_tanggungan' => '', 'plafon_kunjungan' => '', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertNull($this->umum->fresh()->kelompok_tarif_id);

        $this->actingAs($admin)->get('/master/kelompok-tarif')->assertOk()->assertSee('Corporate');
        $this->actingAs($admin)->get("/kelompok-tarif/{$corp->id}/harga?tipe=obat")->assertOk()->assertSee('Paracetamol');

        $this->actingAs($admin)->put("/kelompok-tarif/{$corp->id}/harga", [
            'tipe' => 'obat', 'harga' => [$this->obat->id => 800],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tarif_khusus', ['kelompok_tarif_id' => $corp->id, 'item_type' => 'obat', 'item_id' => $this->obat->id, 'harga' => 800]);

        // Dikosongkan → harga khusus dihapus
        $this->actingAs($admin)->put("/kelompok-tarif/{$corp->id}/harga", ['tipe' => 'obat', 'harga' => [$this->obat->id => '']]);
        $this->assertDatabaseMissing('tarif_khusus', ['kelompok_tarif_id' => $corp->id, 'item_type' => 'obat']);

        // Non-admin tidak boleh
        $this->actingAs($this->user('kasir'))->get("/kelompok-tarif/{$corp->id}/harga")->assertForbidden();
    }

    public function test_penjamin_bisa_atur_tarif_tindakan_dan_obat_langsung(): void
    {
        $admin = User::create(['name' => 'Admin', 'username' => 'admin2', 'email' => 'a2@t.test', 'password' => 'password', 'role' => 'admin']);
        $mandiri = Penjamin::create(['nama' => 'Asuransi Mandiri', 'jenis' => 'asuransi']);

        $this->actingAs($admin)->get('/master/penjamin')->assertOk()->assertSee(route('penjamin.tarif', $mandiri));

        $lokasi = $this->actingAs($admin)->get(route('penjamin.tarif', $mandiri))->assertRedirect()->headers->get('Location');
        $kelompok = $mandiri->fresh()->kelompokTarif;
        $this->assertNotNull($kelompok);
        $this->assertSame(route('kelompok-tarif.harga', $kelompok), $lokasi);
        $this->actingAs($admin)->get(route('penjamin.tarif', $mandiri))->assertRedirect($lokasi);
        $this->assertSame(1, KelompokTarif::where('nama', 'Tarif Asuransi Mandiri')->count());

        $this->actingAs($admin)->get($lokasi)->assertOk()->assertSee('Asuransi Mandiri');
        $this->actingAs($admin)->put(route('kelompok-tarif.harga.simpan', $kelompok), ['tipe' => 'tindakan', 'harga' => [$this->tindakan->id => 42000]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('kelompok-tarif.harga.simpan', $kelompok), ['tipe' => 'obat', 'harga' => [$this->obat->id => 1750]])->assertSessionHasNoErrors();

        $tarif = Tarif::untuk($mandiri->fresh());
        $this->assertEquals(42000, $tarif->tindakan($this->tindakan));
        $this->assertEquals(1750, $tarif->obat($this->obat));
        $this->assertEquals(25000, $tarif->tindakan($this->tindakanKhusus));
        $this->assertEquals(50000, $tarif->konsul($this->dokter));
    }
}
