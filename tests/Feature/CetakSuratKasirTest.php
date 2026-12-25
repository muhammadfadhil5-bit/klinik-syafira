<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\McuPemeriksaan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Rujukan;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kasir mencetak surat rujukan dan hasil MCU, hanya setelah tagihannya lunas. */
class CetakSuratKasirTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Pasien $pasien;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi', 'mcu']]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Uji', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        Icd10::create(['kode' => 'Z00.0', 'nama' => 'Pemeriksaan kesehatan umum']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function kunjunganDiKasir(): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();
        $kunjungan = Kunjungan::latest('id')->firstOrFail();
        $kunjungan->forceFill(['status' => 'kasir'])->save();

        return $kunjungan;
    }

    private function rujukan(Kunjungan $kunjungan): Rujukan
    {
        return Rujukan::create(['kunjungan_id' => $kunjungan->id, 'jenis' => 'spesialis', 'nm_spesialis' => 'Poli Penyakit Dalam', 'nm_ppk' => 'RS Uji', 'tgl_est_rujuk' => today(), 'status' => 'lokal']);
    }

    private function mcu(Kunjungan $kunjungan, bool $tervalidasi): McuPemeriksaan
    {
        $paket = Tindakan::create(['kode' => 'MCU-01', 'nama' => 'MCU Uji', 'kategori' => Tindakan::PAKET_MCU, 'tarif' => 100000]);

        return McuPemeriksaan::forceCreate(['kunjungan_id' => $kunjungan->id, 'paket_id' => $paket->id, 'keperluan' => 'kerja', 'divalidasi_at' => $tervalidasi ? now() : null]);
    }

    private function bayar(Kunjungan $kunjungan): void
    {
        $this->actingAs($this->user('kasir'))->post("/kasir/{$kunjungan->id}", ['metode' => 'tunai', 'bayar' => 1000000])->assertSessionHasNoErrors();
    }

    public function test_kasir_belum_bisa_mencetak_surat_sebelum_lunas(): void
    {
        $kunjungan = $this->kunjunganDiKasir();
        $rujukan = $this->rujukan($kunjungan);
        $mcu = $this->mcu($kunjungan, true);
        $kasir = $this->user('kasir');

        $this->actingAs($kasir)->get(route('rujukan.cetak', $rujukan))->assertForbidden();
        $this->actingAs($kasir)->get(route('mcu.cetak', $mcu))->assertForbidden();
    }

    public function test_setelah_lunas_kasir_melihat_tombol_dan_bisa_mencetak(): void
    {
        $kunjungan = $this->kunjunganDiKasir();
        $rujukan = $this->rujukan($kunjungan);
        $mcu = $this->mcu($kunjungan, true);
        $this->bayar($kunjungan);
        $kasir = $this->user('kasir');

        foreach ([route('kasir.invoice', $kunjungan->fresh()->pembayaran), route('kasir.index', ['tab' => 'lunas'])] as $halaman) {
            $this->actingAs($kasir)->get($halaman)->assertOk()
                ->assertSee(route('rujukan.cetak', $rujukan))
                ->assertSee(route('mcu.cetak', $mcu));
        }
        $this->actingAs($kasir)->get(route('rujukan.cetak', $rujukan))->assertOk();
        $this->actingAs($kasir)->get(route('mcu.cetak', $mcu))->assertOk();
        $this->actingAs($kasir)->get(route('rujukan.index'))->assertForbidden();
    }

    public function test_mcu_belum_divalidasi_hanya_diberi_keterangan(): void
    {
        $kunjungan = $this->kunjunganDiKasir();
        $mcu = $this->mcu($kunjungan, false);
        $this->bayar($kunjungan);

        $this->actingAs($this->user('kasir'))->get(route('kasir.invoice', $kunjungan->fresh()->pembayaran))
            ->assertSee('menunggu validasi')
            ->assertDontSee(route('mcu.cetak', $mcu));
    }

    public function test_tanpa_surat_tidak_ada_tombol_tambahan_dan_peran_lain_tetap_bisa_mencetak(): void
    {
        $kunjungan = $this->kunjunganDiKasir();
        $this->bayar($kunjungan);
        $this->actingAs($this->user('kasir'))->get(route('kasir.invoice', $kunjungan->fresh()->pembayaran))
            ->assertDontSee('Cetak Surat Rujukan')->assertDontSee('Cetak Hasil MCU');

        $rujukan = $this->rujukan($this->kunjunganDiKasir());
        $this->actingAs($this->user('pendaftaran'))->get(route('rujukan.cetak', $rujukan))->assertOk();
        $this->actingAs($this->user('dokter'))->get(route('rujukan.cetak', $rujukan))->assertOk();
    }
}
