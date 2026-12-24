<?php

namespace Tests\Feature;

use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MigrasiRiwayatLamaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath(sys_get_temp_dir().'/klinik-uji-'.uniqid());
        config(['database.connections.arsip' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('arsip');
        foreach ([
            'dokter' => 'no_dokter,nama_dokter', 'diagnosa' => 'kd_diagnosa,nama_diagnosa',
            'obat' => 'kd_obat,nama_obat,satuan,harga_jual', 'tindakan' => 'kd_tindakan,nama_tindakan', 'elektro' => 'kd_elektro,nama_elektro',
            'rawat_jalan' => 'no_daftar_jalan,no_medrec,no_dokter,tgl_masuk,poli,id_kartu',
            'rawat_inap' => 'no_daftar_inap,no_medrec,no_dokter,tgl_masuk,tgl_keluar,id_kartu',
            'tot_biaya' => 'no_daftar,no_medrec,tgl_masuk,pengeluaran,pengeluaran_asli,bayar,sisa,deposit',
            'penggunaan_dokter' => 'no_daftar,no_medrec,tgl_masuk,besar_biaya',
            'penggunaan_lab' => 'no_daftar,no_medrec,tgl_masuk,kd_lab,biaya_lab',
            'penggunaan_ruangan' => 'no_daftar,no_medrec,tgl_masuk,kd_ruangan',
            'deposit' => 'no_daftar_inap,no_medrec,tgl_masuk,sebesar,tgl_deposit',
            'lab' => 'kd_lab,nama_lab', 'ruangan' => 'kd_ruangan,nama_ruangan,kelas,biaya_ruangan',
            'bagian' => 'kd_bagian,nama_bagian', 'pegawai' => 'nip,nama_pegawai,telp,kd_bagian',
            'supplier' => 'kd_supplier,nama_supplier,telp,alamat',
            'penjualan_obat' => 'no_faktur,tgl_faktur,kd_obat,harga_jual,jml_obat,jml_harga',
            'penerimaan_obat' => 'no_po,kd_obat,jml_obat,harga_beli,tgl_terima,kd_supplier',
            'rawat_lab' => 'no_daftar_lab,no_medrec,no_dokter,tgl_masuk,poli,id_kartu',
            'rawat_nebu' => 'no_daftar_nebu,no_medrec,no_dokter,tgl_masuk,poli,id_kartu',
            'penggunaan_diagnosa' => 'no_daftar,no_medrec,tgl_masuk,kd_diagnosa',
            'penggunaan_obat' => 'no_daftar,no_medrec,tgl_masuk,kd_obat,jml_obat,harga_jual',
            'penggunaan_tindakan' => 'no_daftar,no_medrec,tgl_masuk,kd_tindakan,jml_tindakan,biaya_tindakan',
            'penggunaan_elektro' => 'no_daftar,no_medrec,tgl_masuk,kd_elektro,jml_elektro,biaya_elektro',
        ] as $tabel => $kolom) {
            DB::connection('arsip')->statement("create table {$tabel} ({$kolom})");
        }
        Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        Poli::firstOrCreate(['outlet_id' => Outlet::aktif()->id, 'kode' => 'A'], ['nama' => 'Poli Umum']);
        Pasien::create(['outlet_id' => Outlet::aktif()->id, 'no_rm' => '001', 'no_rm_lama' => '001', 'nama' => 'Siti', 'jenis_kelamin' => 'P']);
    }

    private function lama(string $tabel, array $baris): void
    {
        DB::connection('arsip')->table($tabel)->insert($baris);
    }

    private function isiDataLama(): void
    {
        $kunci = ['no_medrec' => '001', 'tgl_masuk' => '2026-01-05'];
        $this->lama('diagnosa', ['kd_diagnosa' => 'J10', 'nama_diagnosa' => 'INFLUENZA']);
        $this->lama('obat', ['kd_obat' => 'O1', 'nama_obat' => 'Paracetamol', 'satuan' => 'tab', 'harga_jual' => 500]);
        $this->lama('rawat_jalan', $kunci + ['no_daftar_jalan' => '1', 'no_dokter' => 'X', 'poli' => 'P001', 'id_kartu' => 13]);
        $this->lama('rawat_jalan', ['no_medrec' => '999', 'tgl_masuk' => '2026-01-05', 'no_daftar_jalan' => '2', 'no_dokter' => 'X', 'poli' => 'P001', 'id_kartu' => 13]);
        $this->lama('penggunaan_diagnosa', $kunci + ['no_daftar' => '1', 'kd_diagnosa' => 'J10']);
        $this->lama('penggunaan_obat', $kunci + ['no_daftar' => '1', 'kd_obat' => 'O1', 'jml_obat' => 10, 'harga_jual' => 500]);
    }

    private function perintah(array $opsi = [])
    {
        return $this->artisan('migrasi:riwayat-lama', $opsi + ['--outlet' => Outlet::aktif()->kode]);
    }

    public function test_tanpa_simpan_tidak_menulis_apa_pun(): void
    {
        $this->isiDataLama();

        $this->perintah()->assertSuccessful();

        $this->assertSame(0, Kunjungan::count());
        $this->assertSame(0, Obat::count());
    }

    public function test_keluhan_data_lama_tampil_di_detail_kunjungan_dan_resume(): void
    {
        $this->isiDataLama();
        $outlet = Outlet::aktif();
        $this->perintah(['--simpan' => true])->expectsConfirmation("Outlet tujuan: {$outlet->kode} — {$outlet->nama}. Simpan riwayat lama?", 'yes')->assertSuccessful();
        $this->actingAs(User::create(['name' => 'Admin', 'username' => 'adminuji', 'email' => 'admin@t.test', 'password' => 'password', 'role' => 'admin']));
        $kunjungan = Kunjungan::first();

        $this->get(route('rekam-medis.show', $kunjungan))->assertOk()->assertSee('[Data lama] Diagnosa: INFLUENZA');
        $this->get(route('rekam-medis.resume', $kunjungan->pasien_id))->assertOk()->assertSee('[Data lama] Diagnosa: INFLUENZA');
    }

    public function test_opsi_rekam_medis_tidak_memindahkan_tagihan_dan_stok_masuk_keluar(): void
    {
        $this->isiDataLama();
        $this->lama('tot_biaya', ['no_medrec' => '001', 'tgl_masuk' => '2026-01-05', 'no_daftar' => '1', 'pengeluaran' => 5000, 'pengeluaran_asli' => 5000, 'bayar' => 5000, 'sisa' => 0, 'deposit' => 0]);
        $this->lama('penjualan_obat', ['no_faktur' => 'F1', 'tgl_faktur' => '2026-01-06', 'kd_obat' => 'O1', 'harga_jual' => 500, 'jml_obat' => 2, 'jml_harga' => 1000]);
        $outlet = Outlet::aktif();

        $this->perintah(['--simpan' => true, '--rekam-medis' => true])->expectsConfirmation("Outlet tujuan: {$outlet->kode} — {$outlet->nama}. Simpan riwayat lama?", 'yes')->assertSuccessful();

        $this->assertSame(1, Kunjungan::count());
        $this->assertSame(1, DB::table('reseps')->count());
        $this->assertSame(0, DB::table('pembayarans')->count());
        $this->assertSame(0, DB::table('penjualan_bebas')->count());
    }

    public function test_tagihan_inap_dan_stok_obat_masuk_tanpa_jurnal_dan_hutang(): void
    {
        $this->isiDataLama();
        $jalan = ['no_medrec' => '001', 'tgl_masuk' => '2026-01-05', 'no_daftar' => '1'];
        $inap = ['no_medrec' => '001', 'tgl_masuk' => '2026-02-01'];
        $this->lama('tot_biaya', $jalan + ['pengeluaran' => 0, 'pengeluaran_asli' => 8000, 'bayar' => 0, 'sisa' => 0, 'deposit' => 0]);
        $this->lama('rawat_inap', $inap + ['no_daftar_inap' => '9', 'no_dokter' => 'X', 'tgl_keluar' => '2026-02-03', 'id_kartu' => 13]);
        $this->lama('deposit', $inap + ['no_daftar_inap' => '9', 'sebesar' => 100000, 'tgl_deposit' => '2026-02-01']);
        $this->lama('penjualan_obat', ['no_faktur' => 'F1', 'tgl_faktur' => '2026-01-06', 'kd_obat' => 'O1', 'harga_jual' => 500, 'jml_obat' => 2, 'jml_harga' => 1000]);
        $this->lama('penerimaan_obat', ['no_po' => '1', 'kd_obat' => 'O1', 'jml_obat' => 5, 'harga_beli' => 300, 'tgl_terima' => '2026-01-02', 'kd_supplier' => 'S1']);
        $outlet = Outlet::aktif();
        $tanya = "Outlet tujuan: {$outlet->kode} — {$outlet->nama}. Simpan riwayat lama?";

        $this->perintah(['--simpan' => true])->expectsConfirmation($tanya, 'yes')->assertSuccessful();
        $this->perintah(['--simpan' => true])->expectsConfirmation($tanya, 'yes')->assertSuccessful();

        $this->assertSame(1, DB::table('pembayarans')->count());
        $this->assertSame(8000, (int) DB::table('pembayarans')->value('ditanggung_penjamin'));
        $this->assertSame('lunas', DB::table('rawat_inaps')->value('status'));
        $this->assertSame(1, DB::table('ranap_deposits')->count());
        $this->assertSame(1, DB::table('penjualan_bebas')->count());
        $pembelian = DB::table('pembelians')->get();
        $this->assertCount(1, $pembelian);
        $this->assertEquals($pembelian[0]->total, $pembelian[0]->dibayar);
        $this->assertSame(0, DB::table('jurnals')->count());
        $this->assertSame(0, (int) Obat::sum('stok'));
    }

    public function test_simpan_mengisi_keluhan_dari_diagnosa_tanpa_memotong_stok_dan_aman_diulang(): void
    {
        $this->isiDataLama();
        $outlet = Outlet::aktif();
        $tanya = "Outlet tujuan: {$outlet->kode} — {$outlet->nama}. Simpan riwayat lama?";

        $this->perintah(['--simpan' => true])->expectsConfirmation($tanya, 'yes')->assertSuccessful();
        $this->perintah(['--simpan' => true])->expectsConfirmation($tanya, 'yes')->assertSuccessful();

        $this->assertSame(1, Kunjungan::count());
        $kunjungan = Kunjungan::with('diagnosas')->first();
        $this->assertSame('[Data lama] Diagnosa: INFLUENZA', $kunjungan->keluhan);
        $this->assertSame('selesai', $kunjungan->status);
        $this->assertNull($kunjungan->ss_status);
        $this->assertNull($kunjungan->bpjs_status);
        $this->assertSame(1, $kunjungan->diagnosas->count());
        $this->assertSame(10, (int) DB::table('resep_items')->sum('qty'));
        $this->assertSame(0, (int) Obat::sum('stok'));
    }
}
