<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\JadwalKhususDokter;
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

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Penjamin $bpjs;

    private Pasien $pasien;

    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00')); // Rabu
        $this->outlet = Outlet::aktif();
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000, 'kuota_harian' => 2, 'jam_praktek' => '08:00-14:00']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS', 'jenis' => 'bpjs']);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nik' => '3201010101900001', 'nama' => 'Pasien Booking', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function bookingPetugas(string $tanggal = '2026-12-10', ?Pasien $pasien = null): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => ($pasien ?? $this->pasien)->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'tanggal' => $tanggal, 'skrining_visual' => null,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        return Kunjungan::latest('id')->firstOrFail();
    }

    public function test_daftar_dokter_booking_hanya_yang_dijadwalkan_pada_tanggal_itu(): void
    {
        $this->dokter->update(['jadwal_kamis' => '07:00-21:00']);
        $jumat = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Jumat', 'tarif_konsul' => 0, 'kuota_harian' => 2, 'jadwal_jumat' => '07:00-21:00']);
        $url = route('booking.dokter', $this->outlet->kode).'?poli_id='.$this->poli->id.'&tanggal=';

        $this->assertSame([$this->dokter->id], $this->getJson($url.'2026-12-10')->json('*.id'));
        $this->assertSame([$jumat->id], $this->getJson($url.'2026-12-11')->json('*.id'));

        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $jumat->id,
            'penjamin_id' => $this->umum->id, 'tanggal' => '2026-12-10',
        ])->assertSessionHasErrors('dokter_id');
    }

    public function test_jam_khusus_membuat_dokter_bisa_dipilih_di_luar_jadwal_mingguan(): void
    {
        $this->dokter->update(['jadwal_jumat' => '07:00-21:00']);
        $this->assertFalse($this->dokter->praktikPada(Carbon::parse('2026-12-10')));

        JadwalKhususDokter::create(['dokter_id' => $this->dokter->id, 'tanggal_mulai' => '2026-12-10', 'tanggal_selesai' => '2026-12-10', 'jenis' => 'ubah_jam', 'jam_praktek' => '09:00-10:00']);

        $this->assertTrue($this->dokter->fresh()->praktikPada(Carbon::parse('2026-12-10')));
    }

    public function test_petugas_booking_lalu_checkin_di_hari_kunjungan(): void
    {
        $k = $this->bookingPetugas();
        $this->assertSame('booking', $k->status);
        $this->assertSame('booking', $k->sumber);
        $this->assertSame(1, $k->no_antrian);
        $this->assertSame(8, strlen($k->kode_booking));
        $this->assertNull($k->skrining);

        // Booking belum tampil di antrean & tidak dihitung sebagai kunjungan hadir
        $this->assertSame(0, Kunjungan::hadir()->count());

        // Pendaftaran langsung pada hari yang sama mendapat nomor setelah booking
        Carbon::setTestNow(Carbon::parse('2026-12-10 08:30'));
        $lain = Pasien::create(['no_rm' => 'A-000002', 'nama' => 'Pasien Walk-in', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1985-05-05', 'penjamin_id' => $this->umum->id]);
        $petugas = $this->user('pendaftaran');
        $this->actingAs($petugas)->post('/pendaftaran', ['pasien_id' => $lain->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id])->assertSessionHasNoErrors();
        $this->assertSame(2, Kunjungan::latest('id')->first()->no_antrian);

        // Antrean memanggil pasien yang sudah hadir, bukan booking
        $this->actingAs($this->user('perawat'))->post("/antrean/{$this->poli->id}/panggil");
        $this->assertSame('booking', $k->fresh()->status);

        $this->actingAs($petugas)->get('/pendaftaran?checkin='.$k->id)->assertOk()->assertSee('Check-in booking')->assertSee($k->kode_booking);
        $this->actingAs($petugas)->get('/pendaftaran?q='.$k->kode_booking)->assertOk()->assertSee('Pasien Booking');

        $this->actingAs($petugas)->post("/pendaftaran/{$k->id}/checkin", ['penjamin_id' => $this->umum->id])->assertSessionHasErrors('skrining_visual');
        $this->actingAs($petugas)->post("/pendaftaran/{$k->id}/checkin", ['penjamin_id' => $this->umum->id, 'skrining_visual' => 2])
            ->assertSessionHasNoErrors()->assertSessionHas('print_tiket');

        $k->refresh();
        $this->assertSame('menunggu', $k->status);
        $this->assertSame(1, $k->no_antrian, 'Nomor antrean booking tetap');
        $this->assertNotNull($k->checkin_at);
        $this->assertSame(2, $k->skrining->visual);

        // Tidak bisa check-in dua kali
        $this->actingAs($petugas)->post("/pendaftaran/{$k->id}/checkin", ['penjamin_id' => $this->umum->id, 'skrining_visual' => 1])->assertSessionHasErrors('checkin');
    }

    public function test_checkin_booking_online_memperingatkan_petugas_bila_mirip_pasien_lama(): void
    {
        $k = $this->bookingPetugas();
        Pasien::create(['no_rm' => 'A-000900', 'nama' => $k->pasien->nama, 'jenis_kelamin' => 'L']);
        $petugas = $this->user('pendaftaran');

        $this->actingAs($petugas)->get('/pendaftaran?checkin='.$k->id)->assertOk()->assertDontSee('pasien-mirip-checkin', false);

        $k->pasien->update(['sumber_data' => 'booking_online']);
        $this->actingAs($petugas)->get('/pendaftaran?checkin='.$k->id)->assertOk()->assertSee('pasien-mirip-checkin', false)->assertSee('A-000900');
    }

    public function test_checkin_hanya_pada_tanggal_kunjungan_dan_aturan_booking(): void
    {
        $k = $this->bookingPetugas();
        $this->actingAs($this->user('pendaftaran'))->post("/pendaftaran/{$k->id}/checkin", ['penjamin_id' => $this->umum->id, 'skrining_visual' => 1])
            ->assertSessionHasErrors('checkin');

        // Duplikat pasien di poli & tanggal yang sama
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'tanggal' => '2026-12-10'])
            ->assertSessionHasErrors('pasien_id');
        // Hari Minggu & melewati batas hari
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'tanggal' => '2026-12-13'])
            ->assertSessionHasErrors('tanggal');
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'tanggal' => '2027-02-01'])
            ->assertSessionHasErrors('tanggal');

        // Kuota dokter (2) penuh
        $p2 = Pasien::create(['no_rm' => 'A-000002', 'nama' => 'P2', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $p3 = Pasien::create(['no_rm' => 'A-000003', 'nama' => 'P3', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $this->bookingPetugas('2026-12-10', $p2);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $p3->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'tanggal' => '2026-12-10'])
            ->assertSessionHasErrors('dokter_id');
    }

    public function test_booking_kedaluwarsa_dibatalkan_otomatis(): void
    {
        $k = $this->bookingPetugas();
        Carbon::setTestNow(Carbon::parse('2026-12-11 00:10'));
        $this->artisan('kunjungan:booking-kedaluwarsa')->assertSuccessful();
        $this->assertSame('batal', $k->fresh()->status);
    }

    public function test_booking_online_pasien_lama_dan_baru(): void
    {
        $url = '/booking/'.$this->outlet->kode;
        $this->get($url)->assertOk()->assertSee('Booking pendaftaran online')->assertSee('Poli Umum')->assertDontSee('>BPJS<', false);
        $this->getJson($url.'/dokter?poli_id='.$this->poli->id.'&tanggal=2026-12-10')->assertOk()->assertJsonPath('0.sisa', 2);

        $isian = ['tanggal' => '2026-12-10', 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'telepon' => '08123', 'setuju' => 1];

        // Pasien lama: tanggal lahir salah → ditolak tanpa membocorkan data
        $this->post($url, $isian + ['jenis_pasien' => 'lama', 'identitas' => 'A-000001', 'tanggal_lahir' => '1991-01-01'])->assertSessionHasErrors('identitas');
        // BPJS tidak tersedia online
        $this->post($url, ['penjamin_id' => $this->bpjs->id] + $isian + ['jenis_pasien' => 'lama', 'identitas' => 'A-000001', 'tanggal_lahir' => '1990-01-01'])->assertSessionHasErrors('penjamin_id');

        $this->post($url, $isian + ['jenis_pasien' => 'lama', 'identitas' => '3201010101900001', 'tanggal_lahir' => '1990-01-01'])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();
        $this->assertSame('online', $k->sumber);
        $this->assertSame($this->pasien->id, $k->pasien_id);
        $this->assertSame('08123', $this->pasien->fresh()->telepon);
        $this->get("$url/tiket/{$k->kode_booking}")->assertOk()->assertSee($k->kode_booking)->assertSee('A-001');

        // Pasien baru otomatis mendapat No. RM
        $this->post($url, $isian + ['jenis_pasien' => 'baru', 'nik' => '3201010101950002', 'nama' => 'Pasien Online Baru', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1995-02-02'])->assertSessionHasNoErrors()->assertRedirectContains('/tiket/');
        $baru = Pasien::where('nik', '3201010101950002')->firstOrFail();
        $this->assertSame('A-000002', $baru->no_rm);
        // NIK yang sudah ada tidak boleh dibuat ulang
        $this->post($url, $isian + ['jenis_pasien' => 'baru', 'nik' => '3201010101950002', 'nama' => 'Dobel', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1995-02-02', 'tanggal' => '2026-12-11'])->assertSessionHasErrors('nik');

        // Kuota habis (2/2)
        $this->getJson($url.'/dokter?poli_id='.$this->poli->id.'&tanggal=2026-12-10')->assertJsonPath('0.sisa', 0);

        // Cek & batal butuh tanggal lahir yang cocok
        $this->post("$url/cek", ['kode_booking' => strtolower($k->kode_booking), 'tanggal_lahir' => '1990-01-01'])->assertRedirect("$url/tiket/{$k->kode_booking}");
        $this->post("$url/batal", ['kode_booking' => $k->kode_booking, 'tanggal_lahir' => '1999-09-09'])->assertSessionHasErrors('kode_booking');
        $this->post("$url/batal", ['kode_booking' => $k->kode_booking, 'tanggal_lahir' => '1990-01-01'])->assertSessionHas('success');
        $this->assertSame('batal', $k->fresh()->status);
        $this->get("$url/tiket/TIDAKADA")->assertNotFound();
    }

    public function test_booking_online_dapat_dinonaktifkan_per_outlet(): void
    {
        $this->outlet->update(['pengaturan' => ['modul_booking' => false]]);
        $this->get('/booking/'.$this->outlet->kode)->assertNotFound();
        $this->get('/booking/ZZ')->assertNotFound();
        $this->assertSame(14, Booking::maksHari());
    }
}
