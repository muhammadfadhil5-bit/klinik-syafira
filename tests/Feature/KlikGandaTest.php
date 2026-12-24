<?php

namespace Tests\Feature;

use App\Http\Controllers\Erp\SdmController;
use App\Http\Controllers\FarmasiController;
use App\Http\Controllers\KasirController;
use App\Http\Controllers\PemeriksaanController;
use App\Http\Controllers\RawatInapController;
use App\Models\Bed;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Jurnal;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Pegawai;
use App\Models\Penggajian;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\RawatInap;
use App\Models\Ruang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Klik ganda / dua tab / dua petugas pada aksi yang mengubah stok, pembayaran, dan jurnal.
 *
 * PHPUnit berjalan dalam satu proses sehingga dua request tidak bisa benar-benar bersamaan.
 * Jendela balapan ditiru dengan memanggil aksi kedua memakai model "basi" (dibaca sebelum aksi
 * pertama selesai), persis seperti yang dilihat request kedua: cek status di luar transaksi lolos,
 * sehingga hanya cek ulang di dalam kunci yang bisa menolaknya.
 */
class KlikGandaTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Pasien $pasien;

    private Obat $obat;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Uji', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $this->obat = Obat::create(['kode' => 'OB1', 'nama' => 'Paracetamol', 'satuan' => 'Tablet', 'harga_beli' => 300, 'harga_jual' => 500, 'stok' => 0]);
        $this->obat->mutasi(100, 'masuk', 'Stok awal');
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    /**
     * Jalankan aksi controller langsung dengan model basi sebagai pengganti route model binding.
     *
     * @param  array<string, mixed>  $parameter
     * @param  array<string, mixed>  $input
     */
    private function panggil(string $controller, string $method, array $parameter, array $input = []): mixed
    {
        return app()->call([app($controller), $method], $parameter + ['request' => Request::create('/', 'POST', $input)]);
    }

    /** Daftar → periksa selesai dengan resep 10 tablet. */
    private function kunjunganSiapKasir(): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']],
            'resep' => [['obat_id' => $this->obat->id, 'qty' => 10, 'aturan_pakai' => '3x1']], 'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();

        return $k->fresh();
    }

    public function test_serah_obat_dua_kali_hanya_memotong_stok_sekali(): void
    {
        $k = $this->kunjunganSiapKasir();
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 100000])->assertSessionHasNoErrors();
        $basi = $k->fresh()->resep;

        $apoteker = $this->user('apoteker');
        $this->actingAs($apoteker)->patch("/farmasi/{$basi->id}/serahkan")->assertSessionHasNoErrors();
        $this->panggil(FarmasiController::class, 'serahkan', ['resep' => $basi]);

        $this->assertSame(90, $this->obat->fresh()->stok, 'Stok hanya berkurang 10 sekali');
        $this->assertSame(1, $this->obat->mutasis()->where('jenis', 'keluar')->count());
        $this->assertSame(1, Jurnal::where('sumber', 'persediaan')->where('keterangan', 'like', 'HPP %')->count(), 'HPP hanya dijurnal sekali');
    }

    public function test_pembayaran_kasir_dua_kali_diarahkan_ke_kwitansi_tanpa_bayar_ganda(): void
    {
        $k = $this->kunjunganSiapKasir();
        $basi = Kunjungan::with('pembayaran')->findOrFail($k->id);

        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 100000])->assertSessionHasNoErrors();

        $ulang = $this->panggil(KasirController::class, 'store', ['kunjungan' => $basi], ['metode' => 'tunai', 'bayar' => 100000]);

        $this->assertSame(route('kasir.invoice', $k->pembayaran()->firstOrFail()), $ulang->getTargetUrl());
        $this->assertSame(1, $k->pembayaran()->count());
    }

    public function test_selesai_periksa_dua_kali_tidak_memfinalisasi_ulang(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ]);
        $k = Kunjungan::latest('id')->firstOrFail();
        $basi = Kunjungan::with(['pemeriksaan', 'pembayaran'])->findOrFail($k->id);
        $isian = ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai'];

        $dokter = $this->user('dokter');
        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", $isian)->assertSessionHasNoErrors();
        $finalPertama = $k->pemeriksaan()->firstOrFail()->final_at;

        $this->travel(5)->minutes();
        $this->assertThrows(
            fn () => $this->panggil(PemeriksaanController::class, 'update', ['kunjungan' => $basi], $isian),
            ValidationException::class,
        );
        $this->assertEquals($finalPertama, $k->pemeriksaan()->firstOrFail()->final_at, 'Finalisasi tidak ditimpa');
    }

    public function test_pendaftaran_ganda_loket_ditolak(): void
    {
        $petugas = $this->user('pendaftaran');
        $isian = ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id];

        $this->actingAs($petugas)->post('/pendaftaran', $isian)->assertSessionHasNoErrors();
        $this->actingAs($petugas)->post('/pendaftaran', $isian)->assertSessionHasErrors('pasien_id');
        $this->assertSame(1, Kunjungan::count());
    }

    public function test_pelunasan_rawat_inap_dua_kali_hanya_dijurnal_sekali(): void
    {
        [$ri] = $this->rawatInapPulang();
        $basi = RawatInap::findOrFail($ri->id);

        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->post("/rawat-inap/{$ri->id}/lunasi", ['metode' => 'tunai'])->assertSessionHasNoErrors();
        $invoice = $ri->fresh()->no_invoice;

        $this->assertThrows(
            fn () => $this->panggil(RawatInapController::class, 'lunasi', ['rawatInap' => $basi], ['metode' => 'tunai']),
            fn (HttpException $e) => $e->getStatusCode() === 422,
        );
        $this->assertSame(1, Jurnal::where('referensi_type', $ri->getMorphClass())->where('referensi_id', $ri->id)->where('keterangan', 'like', 'Pelunasan rawat inap%')->count());
        $this->assertSame($invoice, $ri->fresh()->no_invoice, 'Nomor invoice tidak tertimpa');
    }

    public function test_pindah_kamar_dengan_data_basi_melepas_bed_yang_benar(): void
    {
        [$ri, $bedAwal, $bedX, $bedY] = $this->rawatInapAktif();
        $basi = RawatInap::with('bed')->findOrFail($ri->id);

        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/pindah", ['bed_id' => $bedX->id, 'alasan' => 'Naik kelas'])->assertSessionHasNoErrors();
        $this->panggil(RawatInapController::class, 'pindah', ['rawatInap' => $basi], ['bed_id' => $bedY->id, 'alasan' => 'Pindah lagi']);

        $this->assertSame('dibersihkan', $bedAwal->fresh()->status);
        $this->assertSame('dibersihkan', $bedX->fresh()->status, 'Bed perantara dilepas, tidak tertinggal "terisi"');
        $this->assertSame('terisi', $bedY->fresh()->status);
        $this->assertSame(1, $ri->kamars()->whereNull('selesai')->count(), 'Hanya satu kamar yang berjalan');
    }

    public function test_bayar_gaji_dua_kali_hanya_dijurnal_sekali(): void
    {
        Pegawai::create(['nama' => 'Perawat', 'jabatan' => 'Perawat', 'status' => 'tetap', 'gaji_pokok' => 4000000, 'tunjangan' => 0]);
        $keu = $this->user('keuangan');
        $this->actingAs($keu)->post('/erp/sdm/penggajian', ['periode' => today()->format('Y-m')])->assertSessionHasNoErrors();
        $basi = Penggajian::firstOrFail();
        $isian = ['tanggal_bayar' => today()->toDateString(), 'akun' => 'bank'];

        $this->actingAs($keu)->post("/erp/sdm/penggajian/{$basi->id}/bayar", $isian)->assertSessionHasNoErrors();
        $this->assertThrows(
            fn () => $this->panggil(SdmController::class, 'bayarGaji', ['penggajian' => $basi], $isian),
            fn (HttpException $e) => $e->getStatusCode() === 422,
        );
        $this->assertSame(1, Jurnal::where('referensi_type', $basi->getMorphClass())->where('referensi_id', $basi->id)->count());
    }

    /**
     * @return array{0: RawatInap, 1: Bed, 2: Bed, 3: Bed}
     */
    private function rawatInapAktif(): array
    {
        Outlet::aktif()->update(['rawat_inap' => true, 'kapasitas_tt' => 6]);
        $ruang = Ruang::create(['kode' => 'K3', 'nama' => 'Mawar', 'kelas' => '3', 'tarif_harian' => 200000]);
        [$bedAwal, $bedX, $bedY] = $ruang->beds()->createMany([['kode' => 'K3-1'], ['kode' => 'K3-2'], ['kode' => 'K3-3']])->all();

        $this->actingAs($this->user('pendaftaran'))->post('/rawat-inap', [
            'pasien_id' => $this->pasien->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'bed_id' => $bedAwal->id,
            'asal' => 'igd', 'diagnosa_masuk' => 'Observasi febris',
        ])->assertSessionHasNoErrors();

        return [RawatInap::latest('id')->firstOrFail(), $bedAwal, $bedX, $bedY];
    }

    /**
     * @return array{0: RawatInap}
     */
    private function rawatInapPulang(): array
    {
        [$ri] = $this->rawatInapAktif();
        $this->travel(1)->days();
        $this->actingAs($this->user('dokter'))->post("/rawat-inap/{$ri->id}/pulang", [
            'cara_pulang' => 'membaik', 'icd10_id' => $this->icd->id, 'resume' => 'Membaik.',
        ])->assertSessionHasNoErrors();

        return [$ri->fresh()];
    }
}
