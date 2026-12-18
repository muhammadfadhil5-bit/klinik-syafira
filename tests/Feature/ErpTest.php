<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Jurnal;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Pegawai;
use App\Models\Pembelian;
use App\Models\Penggajian;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Erp\Akuntansi;
use App\Services\Erp\LaporanKeuangan;
use App\Services\Erp\Piutang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ErpTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Penjamin $asuransi;

    private Obat $obat;

    private User $keu;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['pengaturan' => ['biaya_admin' => 5000]]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000, 'jasa_konsul_persen' => 40]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->asuransi = Penjamin::create(['nama' => 'Asuransi Uji', 'jenis' => 'asuransi']);
        $this->obat = Obat::create(['kode' => 'OB1', 'nama' => 'Paracetamol', 'satuan' => 'Tablet', 'harga_beli' => 100, 'harga_jual' => 500, 'stok' => 0]);
        $this->keu = $this->user('keuangan');
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function lk(): LaporanKeuangan
    {
        return new LaporanKeuangan([Outlet::aktif()->id]);
    }

    private function saldo(string $kodeSistem): float
    {
        return (float) $this->lk()->mutasi(null, null)->firstWhere('kode_sistem', $kodeSistem)->saldo;
    }

    /** Alur pelayanan lengkap sampai kasir. */
    private function kunjunganTerbayar(Penjamin $pj, array $bayar): Kunjungan
    {
        $p = Pasien::create(['no_rm' => 'A-'.uniqid(), 'nama' => 'Pasien', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $pj->id]);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $p->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $pj->id]);
        $k = Kunjungan::latest('id')->first();
        $icd = Icd10::firstOrCreate(['kode' => 'R50.9'], ['nama' => 'Demam']);
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']],
            'resep' => [['obat_id' => $this->obat->id, 'qty' => 10, 'aturan_pakai' => '3x1']], 'aksi' => 'selesai'])->assertSessionHasNoErrors();
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", $bayar)->assertSessionHasNoErrors();

        return $k->fresh();
    }

    public function test_pembelian_terima_barang_hpp_rata_rata_dan_hutang(): void
    {
        $this->obat->mutasi(100, 'masuk', 'Stok awal');              // 100 @100 → persediaan 10.000 (modal)
        $sup = Supplier::create(['kode' => 'S1', 'nama' => 'PT Uji', 'termin_hari' => 30]);
        $apt = $this->user('apoteker');

        $this->actingAs($apt)->get('/erp/pembelian/baru?saran=1')->assertOk();
        $this->actingAs($apt)->post('/erp/pembelian', ['supplier_id' => $sup->id, 'tanggal' => today()->toDateString(), 'ppn_persen' => 11, 'diskon' => 0,
            'items' => [['obat_id' => $this->obat->id, 'qty' => 100, 'harga' => 200]]])->assertSessionHasNoErrors();
        $po = Pembelian::firstOrFail();
        $this->assertSame('dipesan', $po->status);
        $this->assertEquals(22200, (float) $po->total, '20.000 + PPN 11%');
        $this->assertStringStartsWith('PO-A-', $po->no_po);

        // Kasir tidak boleh membuat PO; apoteker tidak boleh membayar hutang
        $this->actingAs($this->user('kasir'))->get('/erp/pembelian')->assertForbidden();

        $this->actingAs($apt)->post("/erp/pembelian/{$po->id}/terima", ['no_faktur' => 'F-1', 'tanggal_terima' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->obat->refresh();
        $this->assertSame(200, $this->obat->stok);
        $this->assertEquals(150, (float) $this->obat->harga_beli, 'Rata-rata tertimbang (100×100 + 100×200) / 200');
        $this->assertEquals(30000, $this->saldo('persediaan'));
        $this->assertEquals(22200, $this->saldo('hutang_usaha'));
        $this->assertEquals(2200, $this->saldo('ppn_masukan'));
        $this->assertSame(today()->addDays(30)->toDateString(), $po->fresh()->jatuh_tempo->toDateString());

        $this->actingAs($apt)->post("/erp/pembelian/{$po->id}/bayar", ['tanggal' => today()->toDateString(), 'jumlah' => 1000, 'akun' => 'bank'])->assertForbidden();
        $this->actingAs($this->keu)->post("/erp/pembelian/{$po->id}/bayar", ['tanggal' => today()->toDateString(), 'jumlah' => 99999, 'akun' => 'bank'])->assertSessionHasErrors('jumlah');
        $this->actingAs($this->keu)->post("/erp/pembelian/{$po->id}/bayar", ['tanggal' => today()->toDateString(), 'jumlah' => 22200, 'akun' => 'bank'])->assertSessionHasNoErrors();
        $this->assertTrue($po->fresh()->lunas());
        $this->assertEquals(0, $this->saldo('hutang_usaha'));
        $this->assertEquals(-22200, $this->saldo('bank'));
    }

    public function test_kasir_dan_farmasi_otomatis_dijurnal_dan_piutang_penjamin(): void
    {
        $this->obat->mutasi(100, 'masuk', 'Stok awal');
        // Pasien umum: konsul 50.000 + obat 5.000 + admin 5.000 = 60.000 tunai
        $k = $this->kunjunganTerbayar($this->umum, ['metode' => 'tunai', 'bayar' => 100000]);
        $this->assertEquals(60000, $this->saldo('kas'));
        $this->assertEquals(50000, $this->saldo('pend_konsul'));
        $this->assertEquals(5000, $this->saldo('pend_obat'));
        $this->assertEquals(5000, $this->saldo('pend_admin'));

        // Penyerahan obat → HPP 10 × 100
        $this->actingAs($this->user('apoteker'))->patch("/farmasi/{$k->resep->id}/serahkan")->assertSessionHasNoErrors();
        $this->assertEquals(1000, $this->saldo('hpp'));
        $this->assertEquals(9000, $this->saldo('persediaan'));

        // Asuransi menanggung seluruhnya → piutang
        $this->kunjunganTerbayar($this->asuransi, ['metode' => 'tunai', 'ditanggung_penjamin' => 60000]);
        $this->assertEquals(60000, $this->saldo('piutang'));
        $this->assertEquals(60000, Piutang::saldo([Outlet::aktif()->id]));

        // Pelunasan klaim dengan selisih (klaim ditolak sebagian)
        $this->actingAs($this->keu)->post("/erp/piutang/{$this->asuransi->id}/lunasi", ['tanggal' => today()->toDateString(), 'jumlah' => 70000, 'akun' => 'bank'])
            ->assertSessionHasErrors('jumlah');
        $this->actingAs($this->keu)->post("/erp/piutang/{$this->asuransi->id}/lunasi", ['tanggal' => today()->toDateString(), 'jumlah' => 55000, 'selisih' => 5000, 'akun' => 'bank', 'no_bukti' => 'BAST-1'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(0, Piutang::saldo([Outlet::aktif()->id]));
        $this->assertEquals(0, $this->saldo('piutang'));
        $this->assertEquals(5000, $this->saldo('selisih_klaim'));

        // Semua jurnal seimbang dan neraca balance
        $this->assertSame(0, DB::table('jurnal_details')->select('jurnal_id')->groupBy('jurnal_id')->havingRaw('ABS(SUM(debit) - SUM(kredit)) > 0.01')->count());
        $nr = $this->lk()->neraca(today()->toDateString());
        $this->assertEqualsWithDelta($nr['total_aset'], $nr['total_pasiva'], 0.01);
        $lr = $this->lk()->labaRugi(today()->toDateString(), today()->toDateString());
        $this->assertEquals(120000, $lr['total_pendapatan']);
        $this->assertEquals(1000 + 5000, $lr['total_beban']);
    }

    public function test_jurnal_manual_harus_seimbang_dan_laporan_tampil(): void
    {
        $listrik = Akun::where('kode', '6-2100')->value('id');
        $bank = Akun::sistem('bank');
        $this->actingAs($this->keu)->post('/erp/keuangan/jurnal', ['tanggal' => today()->toDateString(), 'keterangan' => 'Tidak seimbang',
            'baris' => [['akun_id' => $listrik, 'debit' => 100], ['akun_id' => $bank, 'kredit' => 90]]])->assertSessionHasErrors('jurnal');
        $this->assertSame(0, Jurnal::count());

        $this->actingAs($this->keu)->post('/erp/keuangan/jurnal', ['tanggal' => today()->toDateString(), 'keterangan' => 'Bayar listrik',
            'baris' => [['akun_id' => $listrik, 'debit' => 1500000], ['akun_id' => $bank, 'kredit' => 1500000]]])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('JU-A-', Jurnal::first()->no_jurnal);

        foreach (['/erp', '/erp/keuangan/jurnal', "/erp/keuangan/buku-besar?akun_id=$bank", '/erp/keuangan/laba-rugi', '/erp/keuangan/neraca', '/erp/keuangan/arus-kas',
            '/erp/piutang', '/erp/hutang', '/erp/aset', '/erp/sdm/pegawai', '/erp/sdm/jasa-medis', '/erp/sdm/penggajian', '/erp/pembelian'] as $url) {
            $this->actingAs($this->keu)->get($url)->assertOk();
        }
        $this->actingAs($this->keu)->get('/erp/keuangan/laba-rugi')->assertSee('Beban Listrik, Air &amp; Internet', false)->assertSee('RUGI BERSIH');
        $this->actingAs($this->keu)->get('/erp/keuangan/neraca')->assertSee('Neraca seimbang');

        // Peran klinis tidak bisa membuka ERP keuangan
        $this->actingAs($this->user('dokter'))->get('/erp/keuangan/jurnal')->assertForbidden();
        $this->actingAs($this->user('kasir'))->get('/erp')->assertForbidden();
        // Manajer: hanya lihat laporan, tidak bisa input
        $mgr = $this->user('manajer');
        $this->actingAs($mgr)->get('/erp')->assertOk();
        $this->actingAs($mgr)->post('/erp/keuangan/jurnal', [])->assertForbidden();
    }

    public function test_aset_penyusutan_idempoten(): void
    {
        $this->actingAs($this->keu)->post('/erp/aset', ['kode' => 'AST-1', 'nama' => 'USG', 'kategori' => 'alat_medis', 'tgl_perolehan' => today()->subMonths(3)->toDateString(),
            'harga_perolehan' => 12000000, 'nilai_residu' => 0, 'umur_bulan' => 60, 'kondisi' => 'baik', 'sumber_dana' => 'modal'])->assertSessionHasNoErrors();
        $this->assertEquals(12000000, $this->saldo('aset_tetap'));
        $periode = today()->subMonthNoOverflow()->format('Y-m');
        $this->actingAs($this->keu)->post('/erp/aset/penyusutan', ['periode' => $periode])->assertSessionHasNoErrors();
        $this->actingAs($this->keu)->post('/erp/aset/penyusutan', ['periode' => $periode]);
        $this->assertEquals(200000, $this->saldo('beban_susut'), 'Sekali per periode: 12 jt / 60 bln');
        $this->assertEquals(-200000, (float) $this->lk()->neraca(today()->toDateString())['aset']->firstWhere('kode_sistem', 'akum_susut')->saldo, 'Akun kontra mengurangi aset');
        $this->actingAs($this->keu)->post('/erp/aset/penyusutan', ['periode' => today()->addMonth()->format('Y-m')])->assertSessionHasErrors('periode');
    }

    public function test_penggajian_dengan_jasa_medis(): void
    {
        $this->obat->mutasi(100, 'masuk', 'Stok awal');
        $this->kunjunganTerbayar($this->umum, ['metode' => 'tunai', 'bayar' => 100000]);   // konsul 50.000 → jasa 40% = 20.000
        Pegawai::create(['nama' => 'dr. Uji', 'jabatan' => 'Dokter', 'status' => 'tetap', 'dokter_id' => $this->dokter->id, 'gaji_pokok' => 5000000, 'tunjangan' => 0, 'npwp' => '1']);
        Pegawai::create(['nama' => 'Perawat', 'jabatan' => 'Perawat', 'status' => 'tetap', 'gaji_pokok' => 4000000, 'tunjangan' => 500000]);

        $this->actingAs($this->keu)->get('/erp/sdm/jasa-medis')->assertSee('dr. Uji')->assertSee('Rp 20.000');
        $this->actingAs($this->keu)->post('/erp/sdm/penggajian', ['periode' => today()->format('Y-m')])->assertSessionHasNoErrors();
        $g = Penggajian::with('items.pegawai')->firstOrFail();
        $dr = $g->items->firstWhere('pegawai.nama', 'dr. Uji');
        $this->assertEquals(20000, (float) $dr->jasa_medis);
        $this->assertEquals(200000, (float) $dr->potongan_bpjs, '4% dari gaji tetap');
        $this->assertEquals(5020000 - 200000 - 0, (float) $dr->netto, 'Bruto ≤ 5,4 jt → PPh 0%');
        $this->actingAs($this->keu)->post('/erp/sdm/penggajian', ['periode' => today()->format('Y-m')])->assertSessionHasErrors('periode');

        $this->actingAs($this->keu)->post("/erp/sdm/penggajian/{$g->id}/bayar", ['tanggal_bayar' => today()->toDateString(), 'akun' => 'bank'])->assertSessionHasNoErrors();
        $this->assertEquals(9500000, $this->saldo('beban_gaji'));
        $this->assertEquals(20000, $this->saldo('beban_jasa_medis'));
        $this->assertEquals((float) $g->items->sum('potongan_bpjs'), $this->saldo('hutang_bpjs'));
        $this->assertEquals(-(float) $g->fresh()->total_netto, $this->saldo('bank'));
        $this->actingAs($this->keu)->delete("/erp/sdm/penggajian/{$g->id}")->assertStatus(422);
    }

    public function test_keuangan_terpisah_per_outlet_dan_konsolidasi(): void
    {
        $listrik = Akun::where('kode', '6-2100')->value('id');
        Akuntansi::catat(today(), 'Listrik A', 'manual', [[$listrik, 1000, 0], ['bank', 0, 1000]]);
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Outlet B']);
        Outlet::pakai($b);
        Akuntansi::catat(today(), 'Listrik B', 'manual', [[$listrik, 3000, 0], ['bank', 0, 3000]]);
        $this->assertStringStartsWith('JU-B-', Jurnal::latest('id')->first()->no_jurnal);
        Outlet::lupakanAktif();

        $a = Outlet::aktif();
        $this->assertEquals(1000, (new LaporanKeuangan([$a->id]))->labaRugi(today()->toDateString(), today()->toDateString())['total_beban']);
        $this->assertEquals(4000, (new LaporanKeuangan([$a->id, $b->id]))->labaRugi(today()->toDateString(), today()->toDateString())['total_beban']);

        // Konsolidasi hanya untuk manajer/admin
        $owner = $this->user('manajer');
        $owner->outlets()->syncWithoutDetaching([$b->id]);
        $this->actingAs($owner)->get('/erp/keuangan/laba-rugi?outlet=semua')->assertSee('Konsolidasi 2 outlet')->assertSee('Rp 4.000');
        $this->actingAs($this->keu)->get('/erp/keuangan/laba-rugi?outlet=semua')->assertDontSee('Konsolidasi')->assertSee('Rp 1.000');
    }

    public function test_menu_erp_dikelompokkan_sesuai_departemen_dan_hak_akses(): void
    {
        $this->actingAs($this->keu)->get('/erp/keuangan/jurnal')
            ->assertOk()
            ->assertSee('ERP Klinik')
            ->assertSee('Dashboard Eksekutif')
            ->assertSee('Inventory & Gudang')
            ->assertSee('Purchasing')
            ->assertSee('Rantai Pasok')
            ->assertSee('Keuangan & Akuntansi')
            ->assertSee('SDM & Penggajian')
            ->assertSee('Umum & Aset')
            ->assertSee('Pegawai')
            ->assertSee('Penggajian');

        $this->actingAs($this->user('manajer'))->get('/erp')
            ->assertOk()
            ->assertSee('Dashboard Eksekutif')
            ->assertSee('Inventory & Gudang')
            ->assertSee('Purchasing')
            ->assertSee('Rantai Pasok')
            ->assertSee('Keuangan & Akuntansi')
            ->assertSee('SDM & Penggajian')
            ->assertSee('Jasa Medis')
            ->assertSee('Umum & Aset')
            ->assertDontSee(route('erp.sdm.pegawai'), false)
            ->assertDontSee(route('erp.sdm.penggajian'), false);

        $this->actingAs($this->user('apoteker'))->get('/erp/pembelian')
            ->assertOk()
            ->assertSee('ERP Klinik')
            ->assertSee('Inventory & Gudang')
            ->assertSee('Purchasing')
            ->assertSee('Rantai Pasok')
            ->assertSee('Pembelian (PO)')
            ->assertDontSee('Dashboard Eksekutif')
            ->assertDontSee('Hutang Supplier')
            ->assertDontSee('Keuangan & Akuntansi')
            ->assertDontSee('SDM & Penggajian')
            ->assertDontSee('Umum & Aset');

        $this->actingAs($this->user('inventory'))->get('/erp/inventory')
            ->assertOk()
            ->assertSee('Inventory & Gudang')
            ->assertSee('Stok Opname')
            ->assertDontSee('Transfer Antar-Outlet')
            ->assertSee('Permintaan Beli (PR)')
            ->assertSee('Rantai Pasok')
            ->assertDontSee('Dashboard Eksekutif')
            ->assertDontSee('Hutang Supplier')
            ->assertDontSee('Keuangan & Akuntansi');

        // Transfer antar-outlet baru muncul bila ada lebih dari satu outlet aktif
        \App\Models\Outlet::create(['kode' => 'B', 'nama' => 'Outlet B']);
        $this->actingAs($this->user('inventory'))->get('/erp/inventory')->assertOk()->assertSee('Transfer Antar-Outlet');

        $this->actingAs($this->user('purchasing'))->get('/erp/pr')
            ->assertOk()
            ->assertSee('Inventory & Gudang')
            ->assertSee('Purchasing')
            ->assertSee('Hutang Supplier')
            ->assertSee('Daftar Supplier')
            ->assertSee('Rantai Pasok')
            ->assertDontSee('Dashboard Eksekutif')
            ->assertDontSee('Keuangan & Akuntansi');

        $this->actingAs($this->user('dokter'))->get('/dashboard')
            ->assertOk()
            ->assertDontSee('ERP Klinik')
            ->assertDontSee('Inventory & Gudang')
            ->assertDontSee('Rantai Pasok')
            ->assertDontSee('Keuangan & Akuntansi');
    }

    public function test_metode_penjamin_ditolak_bila_pasien_masih_harus_membayar(): void
    {
        $this->obat->mutasi(100, 'masuk', 'Stok awal');
        $p = Pasien::create(['no_rm' => 'A-'.uniqid(), 'nama' => 'Pasien', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->asuransi->id]);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $p->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->asuransi->id]);
        $k = Kunjungan::latest('id')->first();
        $icd = Icd10::firstOrCreate(['kode' => 'R50.9'], ['nama' => 'Demam']);
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai'])
            ->assertSessionHasNoErrors();

        // Total 55.000, penjamin menanggung 40.000 → pasien masih membayar 15.000
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'penjamin', 'ditanggung_penjamin' => 40000])->assertSessionHasErrors('metode');
        $this->assertNull($k->fresh()->pembayaran);
        $this->assertEquals(0, $this->saldo('kas'), 'Kas tidak boleh bertambah tanpa uang diterima');

        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'penjamin', 'ditanggung_penjamin' => 55000])->assertSessionHasNoErrors();
        $this->assertSame('penjamin', $k->fresh()->pembayaran->metode);
    }

    public function test_diskon_po_masuk_ke_hpp_dan_retur_memakai_harga_netto(): void
    {
        $sup = Supplier::create(['kode' => 'S1', 'nama' => 'PT Uji', 'termin_hari' => 30]);
        $apt = $this->user('apoteker');
        // 100 × 200 = 20.000, diskon 2.000 → harga netto 180
        $this->actingAs($apt)->post('/erp/pembelian', ['supplier_id' => $sup->id, 'tanggal' => today()->toDateString(), 'ppn_persen' => 0, 'diskon' => 2000,
            'items' => [['obat_id' => $this->obat->id, 'qty' => 100, 'harga' => 200]]])->assertSessionHasNoErrors();
        $po = Pembelian::firstOrFail();
        $this->actingAs($apt)->post("/erp/pembelian/{$po->id}/terima", ['no_faktur' => 'F-1', 'tanggal_terima' => today()->toDateString()])->assertSessionHasNoErrors();

        $this->obat->refresh();
        $this->assertEquals(180, (float) $this->obat->harga_beli);
        $this->assertEquals($this->obat->stok * (float) $this->obat->harga_beli, $this->saldo('persediaan'), 'Nilai stok = saldo akun persediaan');
    }
}
