<?php

namespace Tests\Feature;

use App\Models\BpjsLog;
use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use App\Services\Booking;
use App\Services\Bpjs\JknAntreanService;
use App\Services\Bpjs\JknToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\DataKepesertaan;
use Tests\TestCase;

/** Alur Pendaftaran dengan Kepesertaan: pasien baru booking/Mobile JKN, check-in, Panggilan Antrean Daftar, pencarian peserta. */
class KepesertaanAlurTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Penjamin $bpjs;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00')); // Rabu
        config(['bpjs.mode' => 'simulasi', 'bpjs.auto_sync' => true, 'bpjs.jkn_username' => 'jkn', 'bpjs.jkn_password' => 'rahasia']);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum', 'kd_poli_bpjs' => '001']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'kd_dokter_bpjs' => '100001', 'tarif_konsul' => 50000, 'kuota_harian' => 20, 'jam_praktek' => '08:00-14:00']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS', 'jenis' => 'bpjs']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'pendaftaran'): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    /** @param array<string, mixed> $ganti */
    private function pasien(array $ganti = []): Pasien
    {
        static $n = 0;
        $n++;

        return Pasien::create($ganti + ['no_rm' => 'A-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT), 'nik' => '32010101019'.str_pad((string) $n, 5, '0', STR_PAD_LEFT),
            'nama' => "Pasien {$n}", 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
    }

    private function bookingHariIni(Pasien $p, string $sumber = 'online', ?Penjamin $pj = null): Kunjungan
    {
        return Booking::buat(['pasien_id' => $p->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => ($pj ?? $this->umum)->id], today(), $sumber);
    }

    public function test_u7_u8_pasien_baru_dari_booking_online_diblok_check_in_sampai_kepesertaan_dilengkapi(): void
    {
        $petugas = $this->user();
        $p = $this->pasien(['sumber_data' => 'booking_online', 'nama' => 'Pasien Online']);
        $k = $this->bookingHariIni($p);

        $this->actingAs($petugas)->get('/pendaftaran')->assertOk()->assertSee('*Pasien Baru');
        $this->actingAs($petugas)->post("/pendaftaran/{$k->id}/checkin", ['penjamin_id' => $this->umum->id, 'skrining_visual' => 1])
            ->assertSessionHasErrors(['checkin' => 'Data kepesertaan pasien baru belum lengkap. Klik tanda ✎ untuk melengkapi sebelum check-in.']);
        $this->assertSame('booking', $k->fresh()->status);

        $this->actingAs($petugas)->put("/pasien/{$p->id}", DataKepesertaan::lengkap($this->umum, ['nama' => 'Pasien Online', 'nik' => $p->nik, 'from' => 'pendaftaran', 'checkin' => $k->id]))
            ->assertSessionHasNoErrors()->assertRedirect(route('pendaftaran.index', ['checkin' => $k->id]));
        $this->assertNotNull($p->fresh()->kepesertaan_lengkap_at);

        $this->actingAs($petugas)->get('/pendaftaran')->assertDontSee('*Pasien Baru');
        $this->actingAs($petugas)->post("/pendaftaran/{$k->id}/checkin", ['penjamin_id' => $this->umum->id, 'skrining_visual' => 1])->assertSessionHasNoErrors();
        $this->assertSame('menunggu', $k->fresh()->status);
    }

    public function test_pasien_baru_mobile_jkn_ditandai_belum_lengkap(): void
    {
        $r = app(JknAntreanService::class)->pasienBaru([
            'nomorkartu' => '0001234567899', 'nik' => '3201010101010009', 'nama' => 'warga baru', 'jeniskelamin' => 'L', 'tanggallahir' => '1990-01-01', 'nohp' => '0812', 'alamat' => 'Jl. A',
        ]);
        $this->assertSame(200, $r['metadata']['code']);
        $p = Pasien::where('nik', '3201010101010009')->firstOrFail();
        $this->assertSame('mobile_jkn', $p->sumber_data);
        $this->assertNull($p->kepesertaan_lengkap_at);
        $this->assertTrue($p->kepesertaanBelumLengkap());
    }

    public function test_u9_u10_mobile_jkn_menjadi_booking_lalu_check_in_tanpa_antrean_add(): void
    {
        $p = $this->pasien(['penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567891', 'nik' => '3201010101010001']);
        $this->postJson('/api/jkn/antrean', [
            'nomorkartu' => '0001234567891', 'nik' => '3201010101010001', 'nohp' => '081234567890', 'kodepoli' => '001', 'norm' => '',
            'tanggalperiksa' => '2026-12-09', 'keluhan' => 'Demam', 'kodedokter' => 100001, 'jampraktek' => '08:00-14:00',
        ], ['x-token' => JknToken::issue('jkn'), 'x-username' => 'jkn'])->assertJsonPath('metadata.code', 200);

        $k = Kunjungan::firstOrFail();
        $this->assertSame('booking', $k->status);
        $this->assertSame('mobile_jkn', $k->sumber);
        $this->assertSame(8, strlen($k->kode_booking));
        $this->assertSame('terkirim', $k->bpjs_antrean);

        $petugas = $this->user();
        $this->actingAs($petugas)->post("/pendaftaran/{$k->id}/checkin", ['penjamin_id' => $this->bpjs->id, 'skrining_visual' => 1])->assertSessionHasNoErrors();
        $k->refresh();
        $this->assertSame('menunggu', $k->status);
        $this->assertSame('terkirim', $k->bpjs_antrean, 'status antrean dari Mobile JKN dipertahankan');
        $this->assertSame('terdaftar', $k->bpjs_status, 'pendaftaran PCare dijalankan saat check-in');
        $this->assertSame(0, BpjsLog::where('endpoint', 'antrean/add')->count());

        // Pembanding: booking petugas pasien BPJS tetap melaporkan antrean saat check-in
        $p2 = $this->pasien(['penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567892']);
        $k2 = $this->bookingHariIni($p2, 'booking', $this->bpjs);
        $this->actingAs($petugas)->post("/pendaftaran/{$k2->id}/checkin", ['penjamin_id' => $this->bpjs->id, 'skrining_visual' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, BpjsLog::where('endpoint', 'antrean/add')->count());
    }

    public function test_sinkron_semua_melewati_booking_yang_belum_check_in(): void
    {
        $p = $this->pasien(['penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567891']);
        $k = $this->bookingHariIni($p, 'mobile_jkn', $this->bpjs);
        $k->update(['bpjs_status' => 'belum']);
        $this->actingAs($this->user('pendaftaran'))->post('/bpjs/sinkron-semua')->assertSessionHasNoErrors();
        $this->assertSame('belum', $k->fresh()->bpjs_status);
        $this->assertSame(0, BpjsLog::where('endpoint', 'pendaftaran')->count());
    }

    public function test_u11_pasien_migrasi_lengkap_tetap_bisa_didaftarkan_tanpa_kepesertaan_baru(): void
    {
        $p = $this->pasien(['sumber_data' => 'migrasi', 'nama' => 'Pasien Lama']);
        $this->assertNull($p->kepesertaan_lengkap_at);
        $this->actingAs($this->user())->post('/pendaftaran', ['pasien_id' => $p->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(1, Kunjungan::where('pasien_id', $p->id)->count());
    }

    public function test_u12_panggilan_antrean_daftar_berurutan_dan_e10_bila_kosong(): void
    {
        $petugas = $this->user();
        $this->actingAs($petugas)->post('/pendaftaran/panggil')->assertSessionHas('error', 'Tidak ada antrean daftar yang menunggu.');

        $kunjungans = collect([1, 2, 3])->map(fn () => $this->bookingHariIni($this->pasien()));
        $this->actingAs($petugas)->get('/pendaftaran')->assertSee('Antrean Panggil:', false)->assertSee('Sisa Antrean:', false);

        $this->actingAs($petugas)->post('/pendaftaran/panggil')->assertSessionHas('success');
        $this->actingAs($petugas)->post('/pendaftaran/panggil')->assertSessionHas('success');
        $this->assertNotNull($kunjungans[1]->fresh()->dipanggil_loket_at);
        $this->assertNull($kunjungans[2]->fresh()->dipanggil_loket_at);

        $html = $this->actingAs($petugas)->get('/pendaftaran')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/Antrean Panggil:.*?'.$kunjungans[1]->load('poli')->kode_antrian.'.*?Sisa Antrean:.*?>1</s', $html);

        // Tombol Panggil memanggil ulang yang sedang dipanggil, tanpa menggeser antrean
        $this->actingAs($petugas)->post('/pendaftaran/panggil-ulang')->assertSessionHas('success');
        $this->assertNull($kunjungans[2]->fresh()->dipanggil_loket_at);
    }

    public function test_pencarian_peserta_per_jenis_nomor_nama_dan_tanggal_lahir(): void
    {
        $p = $this->pasien(['nama' => 'Siti Aminah', 'no_kartu' => '0001234567891', 'telepon' => '081234567890', 'no_rm_lama' => 'R-77', 'paspor' => 'SGP123456', 'tanggal_lahir' => '1988-03-04']);
        $p->kontakPekerjaan()->create(['nomor_karyawan' => 'K-9001']);
        $this->pasien(['nama' => 'Orang Lain']);
        $petugas = $this->user();

        foreach ([['jkn', '0001234567891'], ['rm', 'R-77'], ['rm', $p->no_rm], ['nik', $p->nik], ['hp', '0812345678'], ['karyawan', 'K-9001'], ['identitas', 'SGP123456']] as [$jenis, $nomor]) {
            $this->actingAs($petugas)->get('/pendaftaran?'.http_build_query(['jenis' => $jenis, 'nomor' => $nomor]))->assertOk()
                ->assertSee('Siti Aminah')->assertDontSee('Orang Lain');
        }
        $this->actingAs($petugas)->get('/pendaftaran?nama=aminah&tgl_lahir=1988-03-04')->assertSee('Siti Aminah')->assertDontSee('Orang Lain');
        $this->actingAs($petugas)->get('/pendaftaran?nama=aminah&tgl_lahir=1999-01-01')->assertSee('Peserta tidak ditemukan.');
    }

    public function test_jumlah_belum_up_pcare_dan_tombol_peserta_baru(): void
    {
        $p = $this->pasien(['penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567891']);
        $k = $this->bookingHariIni($p, 'booking', $this->bpjs);
        $k->update(['status' => 'menunggu', 'bpjs_status' => 'belum']);
        $this->actingAs($this->user())->get('/pendaftaran')->assertOk()->assertSee('belum UP P-Care')->assertSee('Peserta Baru')
            ->assertViewHas('belumUpPcare', 1);
    }

    public function test_u1_halaman_pendaftaran_tanpa_parameter_tidak_memuat_form_dan_tabel_lebar_penuh(): void
    {
        $petugas = $this->user();
        $p = $this->pasien();
        $this->bookingHariIni($p);

        $r = $this->actingAs($petugas)->get('/pendaftaran')->assertOk();
        $r->assertSee('Pencarian peserta')->assertSee('Panggilan Antrean Daftar');
        $r->assertDontSee('role="dialog"', false)->assertDontSee('Form pendaftaran')->assertDontSee('Check-in booking');
    }

    public function test_u2_pilih_peserta_membuka_popup_pendaftaran_tanpa_kotak_cari_pasien(): void
    {
        $petugas = $this->user();
        $p = $this->pasien(['nama' => 'Siti Popup']);

        $r = $this->actingAs($petugas)->get('/pendaftaran?pasien_id='.$p->id)->assertOk();
        $r->assertSee('role="dialog"', false)->assertSee('aria-label="Pendaftaran Pasien"', false)->assertSee('Siti Popup');
        $r->assertDontSee('Nama / No. RM / NIK / No. BPJS')->assertDontSee('+ Peserta Baru</a>', false);
        $r->assertSee('name="pasien_id"', false)->assertSee('name="poli_id"', false)->assertSee('name="dokter_id"', false);
    }

    public function test_u3_simpan_tanpa_poli_ditolak_dan_popup_tetap_terbuka_dengan_isian_lama(): void
    {
        $petugas = $this->user();
        $p = $this->pasien();
        $asal = '/pendaftaran?pasien_id='.$p->id;

        $this->actingAs($petugas)->from($asal)->post('/pendaftaran', ['pasien_id' => $p->id, 'keluhan' => 'demam tiga hari', 'penjamin_id' => $this->umum->id, 'skrining_visual' => 1])
            ->assertSessionHasErrors('poli_id')->assertRedirect($asal);
        $this->actingAs($petugas)->withSession(['_old_input' => ['keluhan' => 'demam tiga hari'], 'errors' => new \Illuminate\Support\ViewErrorBag])
            ->get($asal)->assertSee('role="dialog"', false)->assertSee('demam tiga hari');
        $this->assertSame(0, Kunjungan::count());
    }

    public function test_u4_simpan_dari_popup_menyimpan_kunjungan_lalu_kembali_ke_halaman_tanpa_popup(): void
    {
        $petugas = $this->user();
        $p = $this->pasien();

        $this->actingAs($petugas)->from('/pendaftaran?pasien_id='.$p->id)->post('/pendaftaran', [
            'pasien_id' => $p->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
            'keluhan' => 'batuk', 'tanggal' => today()->toDateString(), 'skrining_visual' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Kunjungan::where('pasien_id', $p->id)->count());
        $this->actingAs($petugas)->get('/pendaftaran')->assertOk()->assertDontSee('role="dialog"', false);
    }

    public function test_u5_tanggal_besok_menjadi_booking(): void
    {
        $petugas = $this->user();
        $p = $this->pasien();
        $this->actingAs($petugas)->from('/pendaftaran?pasien_id='.$p->id)->post('/pendaftaran', [
            'pasien_id' => $p->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
            'keluhan' => 'kontrol', 'tanggal' => today()->addDay()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertSame('booking', Kunjungan::where('pasien_id', $p->id)->value('status'));
    }

    public function test_u6_klik_check_in_membuka_popup_check_in_booking(): void
    {
        $petugas = $this->user();
        $k = $this->bookingHariIni($this->pasien(['nama' => 'Budi Check']));

        $this->actingAs($petugas)->get('/pendaftaran')->assertSee(route('pendaftaran.index', ['checkin' => $k->id]));
        $r = $this->actingAs($petugas)->get('/pendaftaran?checkin='.$k->id)->assertOk();
        $r->assertSee('role="dialog"', false)->assertSee('aria-label="Check-in Booking"', false)->assertSee($k->kode_booking)->assertSee('Budi Check');
    }

    public function test_u8_tombol_tutup_mengarah_ke_halaman_tanpa_pasien_id_dan_checkin_dengan_filter_tetap(): void
    {
        $petugas = $this->user();
        $p = $this->pasien();
        $k = $this->bookingHariIni($p);

        $r = $this->actingAs($petugas)->get('/pendaftaran?pasien_id='.$p->id.'&poli_id='.$this->poli->id)->assertOk();
        $tutup = str_replace('/', '\\/', route('pendaftaran.index', ['poli_id' => $this->poli->id]));
        $r->assertSee($tutup, false)->assertDontSee($tutup.'?pasien_id', false);
        $r = $this->actingAs($petugas)->get('/pendaftaran?checkin='.$k->id.'&poli_id='.$this->poli->id)->assertOk();
        $r->assertSee($tutup, false)->assertSee('Batal');
    }

    public function test_u9_kepesertaan_ada_di_grup_rawat_jalan_tepat_di_atas_pendaftaran(): void
    {
        $html = $this->actingAs($this->user())->get('/pendaftaran')->assertOk()->getContent();
        $posRawat = strpos($html, 'Rawat Jalan');
        $posKep = strpos($html, 'Kepesertaan', $posRawat);
        $posPend = strpos($html, route('pendaftaran.index'), $posRawat);
        $this->assertNotFalse($posKep);
        $this->assertLessThan($posPend, $posKep);
        $this->assertStringNotContainsString('Data Pasien &amp; Rekam Medis', substr($html, $posKep, 0));
    }
}
