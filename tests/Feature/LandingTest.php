<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use App\Services\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    private Poli $poli;

    private Dokter $dokter;

    public function test_jadwal_dokter_tampil_per_hari_dan_kelompok(): void
    {
        $this->dokter->update(['jadwal_senin' => '16:05-23:55']);
        Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'Bdn. Uji', 'tarif_konsul' => 0, 'jadwal_minggu' => 'Siaga 24 jam']);

        $this->get('/')->assertOk()->assertSeeInOrder(['Dokter Umum', 'Libur Nasional', 'dr. Uji Landing', '16:05-23:55', 'Kebidanan', 'Bdn. Uji', 'Siaga 24 jam']);
    }

    private Penjamin $umum;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00')); // Rabu
        $this->outlet = Outlet::aktif();
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji Landing', 'tarif_konsul' => 50000, 'kuota_harian' => 5, 'jam_praktek' => '08:00-14:00']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pasien(string $nama, string $nik): Pasien
    {
        return Pasien::create(['no_rm' => 'A-'.substr($nik, -6), 'nik' => $nik, 'nama' => $nama, 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
    }

    private function kunjungan(Pasien $pasien, string $tanggal, string $status): Kunjungan
    {
        $k = Booking::buat([
            'pasien_id' => $pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'keluhan' => null,
        ], Carbon::parse($tanggal), 'online');
        $k->update(['status' => $status]);

        return $k->refresh();
    }

    public function test_tamu_melihat_halaman_depan_klinik_tanpa_nama_pasien(): void
    {
        $this->kunjungan($this->pasien('Rahasia Pasien Satu', '3201010101900011'), '2026-12-09', 'menunggu');

        $this->get('/')->assertOk()
            ->assertSee('Klinik Syafira')
            ->assertSee($this->outlet->nama)
            ->assertSee('dr. Uji Landing')
            ->assertSee(route('booking.form', $this->outlet->kode), false)
            ->assertDontSee('Rahasia Pasien Satu')
            ->assertDontSee('Halo,');
    }

    public function test_staf_yang_sudah_masuk_diarahkan_ke_dashboard(): void
    {
        $staf = User::create(['name' => 'Staf', 'username' => 'staf'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'admin']);

        $this->actingAs($staf)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_klinik_dengan_booking_dimatikan_tidak_tampil_dan_antreannya_tidak_terbuka(): void
    {
        \App\Models\Organisasi::utama()->update(['nama' => 'Grup Uji']); // footer memuat nama PT; samakan dengan nama outlet menyesatkan asersi
        $this->outlet->update(['pengaturan' => ['modul_booking' => false]]);

        $this->get('/')->assertOk()->assertDontSee($this->outlet->nama);
        $this->getJson(route('landing.antrean', $this->outlet->kode))->assertNotFound();
    }

    public function test_antrean_publik_hanya_memuat_nomor_ruang_dan_warna(): void
    {
        $pemilik = $this->kunjungan($this->pasien('Rahasia Pasien Dua', '3201010101900012'), '2026-12-09', 'menunggu');
        $this->kunjungan($this->pasien('Rahasia Pasien Tiga', '3201010101900013'), '2026-12-09', 'diperiksa');
        $this->kunjungan($this->pasien('Rahasia Pasien Empat', '3201010101900014'), '2026-12-09', 'batal');

        $respons = $this->getJson(route('landing.antrean', $this->outlet->kode))->assertOk();

        $respons->assertJsonPath('online', true)->assertJsonCount(2, 'pasien')->assertJsonPath('poli.0.nama', 'Poli Umum')->assertJsonPath('poli.0.menunggu', 1);
        $this->assertSame(['dokter', 'tunggu'], collect($respons->json('pasien'))->pluck('ruang')->sort()->values()->all());
        $this->assertStringNotContainsString('Rahasia', $respons->getContent());
        $this->assertStringNotContainsString($pemilik->kode_booking, $respons->getContent());
        $this->assertFalse(collect($respons->json('pasien'))->contains('milik', true));
    }

    public function test_antrean_memuat_semua_poli_termasuk_yang_baru_ditambah_tanpa_igd(): void
    {
        Poli::create(['kode' => 'Z', 'nama' => 'Poli Baru']);
        Poli::create(['kode' => 'I', 'nama' => 'IGD', 'igd' => true]);

        $respons = $this->getJson(route('landing.antrean', $this->outlet->kode))->assertOk();

        $this->assertSame(['Poli Baru', 'Poli Umum'], collect($respons->json('poli'))->pluck('nama')->all());
        $respons->assertJsonPath('poli.0.total', 0);
    }

    public function test_cari_saya_menandai_hanya_kunjungan_dengan_kode_booking_itu(): void
    {
        $milik = $this->kunjungan($this->pasien('Rahasia Pasien Lima', '3201010101900015'), '2026-12-09', 'menunggu');
        $this->kunjungan($this->pasien('Rahasia Pasien Enam', '3201010101900016'), '2026-12-09', 'menunggu');

        $respons = $this->getJson(route('landing.antrean', $this->outlet->kode).'?tiket='.strtolower($milik->kode_booking))->assertOk();

        $this->assertSame(1, collect($respons->json('pasien'))->where('milik', true)->count());
        $respons->assertJsonPath('tiket.ada', true);
        $this->assertStringNotContainsString('Rahasia', $respons->getContent());
    }

    public function test_u1_hero_tanpa_kolom_kiri_tapi_tur_3d_dan_bar_langkah_tetap(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('Berobat Tenang')
            ->assertDontSee('id="cari-saya"', false)
            ->assertDontSee('data-kartu aria-live', false)
            ->assertSee('data-kartu-antrean', false)
            ->assertDontSee('data-pilih-klinik', false)
            ->assertDontSee('data-cek-tiket', false)
            ->assertDontSee('data-hero-klinik', false)
            ->assertDontSee('data-hero-gradasi', false)
            ->assertSee('data-hero-3d', false)
            ->assertSee('data-bar-langkah', false)
            ->assertSee('data-filter-antrean', false);
    }

    public function test_u2_booking_online_tidak_menyimpan_cookie_di_perangkat(): void
    {
        $pasien = $this->pasien('Pasien Pemesan', '3201010101900017');

        $respons = $this->post('/booking/'.$this->outlet->kode, [
            'jenis_pasien' => 'lama', 'identitas' => $pasien->nik, 'tanggal_lahir' => '1990-01-01', 'telepon' => '08123',
            'tanggal' => '2026-12-10', 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'setuju' => 1,
        ])->assertSessionHasNoErrors();

        $respons->assertRedirect()->assertSessionHas('success');
        $respons->assertCookieMissing('tiket_booking');
    }

    public function test_u3_cookie_tiket_lama_tidak_lagi_memunculkan_nama_pasien(): void
    {
        $milik = $this->kunjungan($this->pasien('Muhammad Pemilik Tiket', '3201010101900018'), '2026-12-10', 'booking');

        $this->withCookie('tiket_booking', $milik->kode_booking)->get('/')->assertOk()
            ->assertDontSee('Muhammad Pemilik Tiket')->assertDontSee('Bukan saya')->assertDontSee('Halo,');
    }

    public function test_u4_rute_bukan_saya_sudah_tidak_ada(): void
    {
        $this->assertContains($this->post('/landing/lupakan-saya')->getStatusCode(), [404, 405]);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('landing.lupakan'));
    }

    public function test_form_booking_menerima_poli_dan_tanggal_dari_halaman_depan(): void
    {
        $url = '/booking/'.$this->outlet->kode;

        $this->get($url.'?poli_id='.$this->poli->id.'&tanggal=2026-12-11')->assertOk()->assertSee("poli: '{$this->poli->id}'", false)->assertSee("tanggal: '2026-12-11'", false);
        // Nilai yang tidak valid diabaikan, bukan dipercaya
        $this->get($url.'?poli_id=99999&tanggal=2030-01-01')->assertOk()->assertDontSee("tanggal: '2030-01-01'", false)->assertDontSee("poli: '99999'", false);
    }

    public function test_booking_meminta_memilih_cabang_dulu_dan_cek_booking_punya_halaman_sendiri(): void
    {
        $this->get('/booking')->assertRedirect(route('booking.form', $this->outlet->kode));

        $kedua = Outlet::create(['kode' => 'Z', 'nama' => 'Cabang Uji Kedua', 'is_active' => true]);

        $this->get('/booking')->assertOk()
            ->assertSee(route('booking.form', $this->outlet->kode), false)
            ->assertSee(route('booking.form', $kedua->kode), false);

        $this->get(route('booking.cek.form', $this->outlet->kode))->assertOk()->assertSee('name="kode_booking"', false);
        $this->get(route('booking.form', $this->outlet->kode))->assertOk()->assertDontSee('name="kode_booking"', false);
    }

    public function test_model_3d_gedung_dan_poster_ada_dan_tidak_terlalu_besar(): void
    {
        $model = public_path('3d/klinik.glb');
        $poster = public_path('3d/klinik-poster.jpg');

        $this->assertFileExists($model);
        $this->assertFileExists($poster);
        $this->assertLessThanOrEqual(15 * 1024 * 1024, filesize($model));
        $this->assertLessThanOrEqual(400 * 1024, filesize($poster));
    }

    public function test_halaman_depan_tetap_memuat_kanvas_poster_dan_bar_langkah_tur(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('data-hero-3d', false)
            ->assertSee('data-kanvas', false)
            ->assertSee('data-poster', false)
            ->assertSee('data-bar-langkah', false);
    }
}
