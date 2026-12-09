<?php

namespace Tests\Feature;

use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pembelian;
use App\Models\PermintaanBeli;
use App\Models\ReturPembelian;
use App\Models\StokOpname;
use App\Models\Supplier;
use App\Models\TransferStok;
use App\Models\User;
use App\Services\Erp\LaporanKeuangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScmTest extends TestCase
{
    use RefreshDatabase;

    private Obat $obat;
    private Supplier $supplier;
    private User $inv;
    private User $pur;
    private User $keu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->obat = Obat::create([
            'kode' => 'OB-SCM1',
            'nama' => 'Amoxicillin 500mg',
            'satuan' => 'Kapsul',
            'harga_beli' => 1000,
            'harga_jual' => 2500,
            'stok' => 0,
            'stok_minimal' => 20,
        ]);
        $this->supplier = Supplier::create([
            'kode' => 'SUP-UJI',
            'nama' => 'PT Distribusi Farma',
            'kontak' => 'Budi',
            'termin_hari' => 30,
            'lead_time_hari' => 3,
            'is_active' => true,
        ]);
        $this->inv = $this->makeUser('inventory');
        $this->pur = $this->makeUser('purchasing');
        $this->keu = $this->makeUser('keuangan');
    }

    private function makeUser(string $role): User
    {
        $u = User::create([
            'name' => ucfirst($role).' Uji',
            'username' => $role.uniqid(),
            'email' => uniqid().'@scm.test',
            'password' => 'password',
            'role' => $role,
        ]);
        $u->outlets()->syncWithoutDetaching([Outlet::aktif()->id]);

        return $u;
    }

    /** @param array<int, int>|null $outletIds */
    private function lk(?array $outletIds = null): LaporanKeuangan
    {
        return new LaporanKeuangan($outletIds ?? [Outlet::aktif()->id]);
    }

    /** @param array<int, int>|null $outletIds */
    private function saldo(string $kodeSistem, ?array $outletIds = null): float
    {
        return (float) $this->lk($outletIds)->mutasi(null, null)->firstWhere('kode_sistem', $kodeSistem)->saldo;
    }

    /** @param array<int, int>|null $outletIds */
    private function assertNeracaSeimbang(?array $outletIds = null): void
    {
        $n = $this->lk($outletIds)->neraca(today()->toDateString());
        $this->assertEquals(round($n['total_aset'], 2), round($n['total_pasiva'], 2), 'Neraca harus seimbang');
    }

    public function test_alur_pr_setujui_konversi_po_terima_gudang_dan_retur_pembelian(): void
    {
        // 1. Inventory mengajukan PR
        $this->actingAs($this->inv)->get('/erp/pr/baru?saran=1')->assertOk();
        $this->actingAs($this->inv)->post('/erp/pr', [
            'tanggal' => today()->toDateString(),
            'dibutuhkan_tgl' => today()->addDays(5)->toDateString(),
            'prioritas' => 'mendesak',
            'catatan' => 'Stok habis',
            'items' => [
                ['obat_id' => $this->obat->id, 'qty' => 50, 'estimasi_harga' => 200, 'catatan' => 'Segera'],
            ],
        ])->assertSessionHasNoErrors();

        $pr = PermintaanBeli::firstOrFail();
        $this->assertSame('diajukan', $pr->status);
        $this->assertStringStartsWith('PR-A-', $pr->no_pr);

        // Inventory tidak boleh menyetujui PR atau membuat PO
        $this->actingAs($this->inv)->post("/erp/pr/{$pr->id}/setujui")->assertForbidden();
        $this->actingAs($this->inv)->get('/erp/pembelian/baru')->assertForbidden();

        // 2. Purchasing menyetujui PR lalu mengonversi menjadi PO
        $this->actingAs($this->pur)->post("/erp/pr/{$pr->id}/setujui")->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $pr->fresh()->status);

        $this->actingAs($this->pur)->get("/erp/pembelian/baru?pr_id={$pr->id}")
            ->assertOk()
            ->assertSee($pr->no_pr);

        $this->actingAs($this->pur)->post('/erp/pembelian', [
            'permintaan_beli_id' => $pr->id,
            'supplier_id' => $this->supplier->id,
            'tanggal' => today()->toDateString(),
            'ppn_persen' => 11,
            'diskon' => 0,
            'items' => [
                ['obat_id' => $this->obat->id, 'qty' => 50, 'harga' => 200],
            ],
        ])->assertSessionHasNoErrors();

        $po = Pembelian::firstOrFail();
        $pr->refresh();
        $this->assertSame('dipesan', $pr->status);
        $this->assertSame($po->id, $pr->pembelian_id);
        $this->assertEquals(11100.0, (float) $po->total);

        // 3. Inventory menerima barang PO
        $this->actingAs($this->inv)->post("/erp/pembelian/{$po->id}/terima", [
            'no_faktur' => 'INV-SCM-001',
            'tanggal_terima' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->obat->refresh();
        $this->assertSame(50, $this->obat->stok);
        $this->assertEquals(10000.0, $this->saldo('persediaan'));
        $this->assertEquals(1100.0, $this->saldo('ppn_masukan'));
        $this->assertEquals(11100.0, $this->saldo('hutang_usaha'));

        // 4. Inventory melakukan retur 10 unit ke supplier
        $this->actingAs($this->inv)->get("/erp/retur/baru?pembelian_id={$po->id}")->assertOk()->assertSee($po->no_po);
        $this->actingAs($this->inv)->post('/erp/retur', [
            'pembelian_id' => $po->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Kemasan penyok saat diterima',
            'items' => [
                ['obat_id' => $this->obat->id, 'qty' => 10],
            ],
        ])->assertSessionHasNoErrors();

        $retur = ReturPembelian::firstOrFail();
        $this->assertStringStartsWith('RTB-A-', $retur->no_retur);
        $this->assertEquals(2220.0, (float) $retur->total);

        $this->obat->refresh();
        $po->refresh();
        $this->assertSame(40, $this->obat->stok);
        $this->assertEquals(2220.0, (float) $po->retur_total);
        $this->assertEquals(8880.0, $po->sisa());

        // Saldo akuntansi dan Neraca setelah retur
        $this->assertEquals(8000.0, $this->saldo('persediaan'));
        $this->assertEquals(880.0, $this->saldo('ppn_masukan'));
        $this->assertEquals(8880.0, $this->saldo('hutang_usaha'));
        $this->assertNeracaSeimbang();

        // Keuangan melunasi sisa hutang setelah retur
        $this->actingAs($this->keu)->post("/erp/pembelian/{$po->id}/bayar", [
            'tanggal' => today()->toDateString(),
            'akun' => 'bank',
            'jumlah' => 8880,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($po->fresh()->lunas());
        $this->assertEquals(0.0, $this->saldo('hutang_usaha'));
    }

    public function test_pr_dapat_ditolak_oleh_manajer(): void
    {
        $this->actingAs($this->inv)->post('/erp/pr', [
            'tanggal' => today()->toDateString(),
            'prioritas' => 'normal',
            'items' => [['obat_id' => $this->obat->id, 'qty' => 10, 'estimasi_harga' => 1000]],
        ])->assertSessionHasNoErrors();

        $pr = PermintaanBeli::firstOrFail();
        $manajer = $this->makeUser('manajer');

        $this->actingAs($manajer)->post("/erp/pr/{$pr->id}/tolak", [
            'alasan_tolak' => 'Gunakan stok cabang lain terlebih dahulu',
        ])->assertSessionHasNoErrors();

        $pr->refresh();
        $this->assertSame('ditolak', $pr->status);
        $this->assertSame('Gunakan stok cabang lain terlebih dahulu', $pr->alasan_tolak);
        $this->actingAs($this->pur)->post("/erp/pr/{$pr->id}/setujui")->assertStatus(422);
    }

    public function test_stok_opname_massal_menyesuaikan_stok_dan_jurnal_selisih(): void
    {
        $this->obat->mutasi(100, 'masuk', 'Stok awal');
        $this->assertEquals(100000.0, $this->saldo('persediaan'));

        $this->actingAs($this->inv)->get('/erp/inventory/opname/baru')->assertOk();
        $this->actingAs($this->inv)->post('/erp/inventory/opname', [
            'tanggal' => today()->toDateString(),
            'catatan' => 'Opname bulanan',
            'items' => [
                ['obat_id' => $this->obat->id, 'stok_fisik' => 95, 'catatan' => 'Rusak 5 kapsul'],
            ],
        ])->assertSessionHasNoErrors();

        $opname = StokOpname::firstOrFail();
        $this->assertStringStartsWith('SO-A-', $opname->no_opname);
        $this->assertSame(1, $opname->total_item);
        $this->assertSame(1, $opname->item_selisih);
        $this->assertEquals(-5000.0, (float) $opname->nilai_selisih);

        $this->assertSame(95, $this->obat->fresh()->stok);
        $this->assertEquals(95000.0, $this->saldo('persediaan'));
        $this->assertEquals(5000.0, $this->saldo('selisih_persediaan'));
        $this->assertNeracaSeimbang();

        $this->actingAs($this->inv)->get("/erp/inventory/opname/{$opname->id}")
            ->assertOk()
            ->assertSee($opname->no_opname);
    }

    public function test_transfer_stok_antar_outlet_terima_dan_konsolidasi_neraca(): void
    {
        $outletA = Outlet::aktif();
        $outletB = Outlet::create(['kode' => 'B', 'nama' => 'Cabang Timur', 'is_active' => true]);
        $this->inv->outlets()->syncWithoutDetaching([$outletA->id, $outletB->id]);

        $this->obat->mutasi(100, 'masuk', 'Stok awal A');

        // Kirim 40 unit dari A ke B
        $this->actingAs($this->inv)->get('/erp/inventory/transfer/baru')->assertOk();
        $this->actingAs($this->inv)->post('/erp/inventory/transfer', [
            'outlet_tujuan_id' => $outletB->id,
            'tanggal' => today()->toDateString(),
            'catatan' => 'Drop stok cabang timur',
            'items' => [
                ['obat_id' => $this->obat->id, 'qty' => 40],
            ],
        ])->assertSessionHasNoErrors();

        $transfer = TransferStok::firstOrFail();
        $this->assertStringStartsWith('TRF-A-', $transfer->no_transfer);
        $this->assertSame('dikirim', $transfer->status);
        $this->assertSame(60, $this->obat->fresh()->stok);
        $this->assertEquals(60000.0, $this->saldo('persediaan', [$outletA->id]));
        $this->assertEquals(40000.0, $this->saldo('transfer_persediaan', [$outletA->id]));

        // Menerima dari outlet asal (A) ditolak; harus dari outlet tujuan (B)
        $this->actingAs($this->inv)->post("/erp/inventory/transfer/{$transfer->id}/terima")->assertForbidden();

        // Terima barang dari Outlet B
        $this->actingAs($this->inv)
            ->withSession(['outlet_id' => $outletB->id])
            ->post("/erp/inventory/transfer/{$transfer->id}/terima")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertSame('diterima', $transfer->status);
        $this->assertNotNull($transfer->diterima_at);

        $obatB = Obat::withoutGlobalScopes()
            ->where('outlet_id', $outletB->id)
            ->where('kode', $this->obat->kode)
            ->firstOrFail();
        $this->assertSame(40, $obatB->stok);
        $this->assertEquals(1000.0, (float) $obatB->harga_beli);

        // Neraca konsolidasi A + B: persediaan tetap 100.000 & transfer_persediaan net 0
        $konsolidasiIds = [$outletA->id, $outletB->id];
        $this->assertEquals(100000.0, $this->saldo('persediaan', $konsolidasiIds));
        $this->assertEquals(0.0, $this->saldo('transfer_persediaan', $konsolidasiIds));
        $this->assertNeracaSeimbang($konsolidasiIds);
    }

    public function test_transfer_stok_dapat_dibatalkan_mengembalikan_stok_asal(): void
    {
        $outletA = Outlet::aktif();
        $outletB = Outlet::create(['kode' => 'C', 'nama' => 'Cabang Barat', 'is_active' => true]);
        $this->inv->outlets()->syncWithoutDetaching([$outletA->id, $outletB->id]);

        $this->obat->mutasi(50, 'masuk', 'Stok awal');

        $this->actingAs($this->inv)->post('/erp/inventory/transfer', [
            'outlet_tujuan_id' => $outletB->id,
            'tanggal' => today()->toDateString(),
            'items' => [['obat_id' => $this->obat->id, 'qty' => 20]],
        ])->assertSessionHasNoErrors();

        $transfer = TransferStok::firstOrFail();
        $this->assertSame(30, $this->obat->fresh()->stok);

        $this->actingAs($this->inv)->post("/erp/inventory/transfer/{$transfer->id}/batal")
            ->assertSessionHasNoErrors();

        $this->assertSame('batal', $transfer->fresh()->status);
        $this->assertSame(50, $this->obat->fresh()->stok);
        $this->assertEquals(50000.0, $this->saldo('persediaan', [$outletA->id]));
        $this->assertEquals(0.0, $this->saldo('transfer_persediaan', [$outletA->id]));
        $this->assertNeracaSeimbang([$outletA->id]);
    }

    public function test_manajemen_supplier_dan_analitik_rantai_pasok(): void
    {
        // Purchasing membuat dan memperbarui supplier
        $this->actingAs($this->pur)->post('/erp/supplier', [
            'kode' => 'SUP-BARU',
            'nama' => 'PT Kimia Nusantara',
            'kontak' => 'Dewi',
            'telepon' => '08123456789',
            'termin_hari' => 45,
            'lead_time_hari' => 5,
            'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $baru = Supplier::where('kode', 'SUP-BARU')->firstOrFail();
        $this->assertSame('Dewi', $baru->kontak);
        $this->assertSame(5, $baru->lead_time_hari);

        $this->actingAs($this->pur)->put("/erp/supplier/{$baru->id}", [
            'kode' => 'SUP-BARU',
            'nama' => 'PT Kimia Nusantara Tbk',
            'kontak' => 'Dewi Lestari',
            'termin_hari' => 60,
            'lead_time_hari' => 4,
            'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(4, $baru->fresh()->lead_time_hari);

        // Inventory tidak boleh menambah/mengubah supplier
        $this->actingAs($this->inv)->post('/erp/supplier', [
            'kode' => 'SUP-NO',
            'nama' => 'Dilarang',
            'termin_hari' => 30,
            'lead_time_hari' => 3,
        ])->assertForbidden();

        // Konsumsi obat 30 hari & cek halaman Analitik Rantai Pasok
        $this->obat->mutasi(40, 'masuk', 'Stok awal');
        $this->obat->mutasi(-30, 'keluar', 'Resep pasien');

        $this->actingAs($this->pur)->get('/erp/rantai-pasok')
            ->assertOk()
            ->assertSee('Analitik Rantai Pasok')
            ->assertSee('Amoxicillin 500mg')
            ->assertSee('PT Kimia Nusantara Tbk');

        $this->actingAs($this->inv)->get('/erp/rantai-pasok?filter=perlu')
            ->assertOk()
            ->assertSee('Amoxicillin 500mg');
    }

    public function test_batas_hak_akses_role_inventory_purchasing_keuangan_dan_non_erp(): void
    {
        // Inventory: boleh modul inventory, PR, retur, stok obat; dilarang buat PO, hutang, akuntansi
        $this->actingAs($this->inv)->get('/erp/inventory')->assertOk();
        $this->actingAs($this->inv)->get('/obat')->assertOk();
        $this->actingAs($this->inv)->get('/erp/hutang')->assertForbidden();
        $this->actingAs($this->inv)->get('/erp/keuangan/jurnal')->assertForbidden();

        // Purchasing: boleh PR, PO, hutang, supplier, lihat inventory; dilarang buat opname/transfer & akuntansi
        $this->actingAs($this->pur)->get('/erp/pr')->assertOk();
        $this->actingAs($this->pur)->get('/erp/pembelian/baru')->assertOk();
        $this->actingAs($this->pur)->get('/erp/hutang')->assertOk();
        $this->actingAs($this->pur)->get('/erp/supplier')->assertOk();
        $this->actingAs($this->pur)->get('/erp/inventory')->assertOk();
        $this->actingAs($this->pur)->get('/erp/inventory/opname/baru')->assertForbidden();
        $this->actingAs($this->pur)->get('/erp/inventory/transfer/baru')->assertForbidden();
        $this->actingAs($this->pur)->get('/erp/keuangan/jurnal')->assertForbidden();

        // Keuangan: boleh baca semua SCM/inventory/purchasing; dilarang input operasional gudang/PO
        $this->actingAs($this->keu)->get('/erp/inventory')->assertOk();
        $this->actingAs($this->keu)->get('/erp/pr')->assertOk();
        $this->actingAs($this->keu)->get('/erp/retur')->assertOk();
        $this->actingAs($this->keu)->get('/erp/rantai-pasok')->assertOk();
        $this->actingAs($this->keu)->get('/erp/inventory/opname/baru')->assertForbidden();
        $this->actingAs($this->keu)->get('/erp/pr/baru')->assertForbidden();
        $this->actingAs($this->keu)->get('/erp/pembelian/baru')->assertForbidden();

        // Non-ERP (dokter & kasir): dilarang mengakses semua rute SCM/inventory/purchasing
        foreach ([$this->makeUser('dokter'), $this->makeUser('kasir')] as $u) {
            $this->actingAs($u)->get('/erp/inventory')->assertForbidden();
            $this->actingAs($u)->get('/erp/pr')->assertForbidden();
            $this->actingAs($u)->get('/erp/retur')->assertForbidden();
            $this->actingAs($u)->get('/erp/supplier')->assertForbidden();
            $this->actingAs($u)->get('/erp/rantai-pasok')->assertForbidden();
        }
    }
}
