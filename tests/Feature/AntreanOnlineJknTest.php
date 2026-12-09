<?php

namespace Tests\Feature;

use App\Models\BpjsLog;
use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use App\Services\Bpjs\JknToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AntreanOnlineJknTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;
    private Dokter $dokter;
    private Penjamin $bpjs;
    private Pasien $pasien;
    private string $besok;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 07:30:00')); // Selasa
        config(['bpjs.mode' => 'simulasi', 'bpjs.auto_sync' => true, 'bpjs.jkn_username' => 'jkn', 'bpjs.jkn_password' => 'rahasia']);

        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum', 'kd_poli_bpjs' => '001']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'kd_dokter_bpjs' => '100001', 'jam_praktek' => '08:00-14:00', 'kuota_harian' => 2]);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS Kesehatan', 'jenis' => 'bpjs']);
        Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nama' => 'Siti Aminah', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1988-03-04',
            'penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567891', 'nik' => '3201010101010001']);
        $this->besok = '2026-12-09';
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function h(): array
    {
        return ['x-token' => JknToken::issue('jkn'), 'x-username' => 'jkn'];
    }

    private function ambil(array $extra = [])
    {
        return $this->postJson('/api/jkn/antrean', $extra + [
            'nomorkartu' => '0001234567891', 'nik' => '3201010101010001', 'nohp' => '081234567890', 'kodepoli' => '001',
            'norm' => '', 'tanggalperiksa' => $this->besok, 'keluhan' => 'Demam', 'kodedokter' => 100001, 'jampraktek' => '08:00-14:00',
        ], $this->h());
    }

    public function test_token_valid_salah_dan_kedaluwarsa(): void
    {
        $this->getJson('/api/jkn/auth', ['x-username' => 'jkn', 'x-password' => 'salah'])->assertJsonPath('metadata.code', 201);
        $token = $this->getJson('/api/jkn/auth', ['x-username' => 'jkn', 'x-password' => 'rahasia'])
            ->assertJsonPath('metadata.code', 200)->json('response.token');

        $url = "/api/jkn/antrean/status/001/{$this->besok}";
        $this->getJson($url, ['x-token' => $token, 'x-username' => 'jkn'])->assertJsonPath('metadata.code', 200);
        $this->getJson($url, ['x-token' => $token.'x', 'x-username' => 'jkn'])->assertJsonPath('metadata.message', 'Token tidak valid.');
        $this->getJson($url, ['x-token' => $token, 'x-username' => 'lain'])->assertJsonPath('metadata.code', 201);
        $this->getJson($url)->assertJsonPath('metadata.message', 'Token tidak ditemukan.');

        $lama = JknToken::issue('jkn', -10);
        $this->getJson($url, ['x-token' => $lama, 'x-username' => 'jkn'])->assertJsonPath('metadata.message', 'Token expired.');

        // Ganti password WS membatalkan token lama
        config(['bpjs.jkn_password' => 'baru']);
        $this->getJson($url, ['x-token' => $token, 'x-username' => 'jkn'])->assertJsonPath('metadata.code', 201);
    }

    public function test_ambil_antrean_status_sisa_dan_batal(): void
    {
        $r = $this->ambil()->assertOk()->assertJsonPath('metadata.code', 200)
            ->assertJsonPath('response.nomorantrean', 'A-001')->assertJsonPath('response.angkaantrean', 1)
            ->assertJsonPath('response.namapoli', 'Poli Umum')->assertJsonPath('response.sisaantrean', 0);

        $k = Kunjungan::first();
        $this->assertSame('mobile_jkn', $k->sumber);
        $this->assertSame('2026-12-09', $k->tanggal->toDateString());
        $this->assertSame('belum', $k->bpjs_status, 'PCare didaftarkan saat pasien datang / disinkron');

        // Ambil ulang di poli & tanggal yang sama ditolak
        $this->ambil()->assertJsonPath('metadata.code', 201)->assertJsonPath('metadata.message', fn ($m) => str_contains($m, '1 kali'));

        // Antrean loket berbagi penomoran dengan Mobile JKN
        $p2 = Pasien::create(['no_rm' => '000002', 'nama' => 'Dua', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567892']);
        $this->ambil(['nomorkartu' => '0001234567892', 'nik' => null])->assertJsonPath('response.nomorantrean', 'A-002')->assertJsonPath('response.sisaantrean', 1);

        // Kuota 2 sudah penuh
        Pasien::create(['no_rm' => '000003', 'nama' => 'Tiga', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567893']);
        $this->ambil(['nomorkartu' => '0001234567893', 'nik' => null])->assertJsonPath('metadata.message', fn ($m) => str_contains($m, 'Kuota'));

        $this->getJson("/api/jkn/antrean/status/001/{$this->besok}", $this->h())
            ->assertJsonPath('response.0.totalantrean', 2)->assertJsonPath('response.0.sisaantrean', 2)
            ->assertJsonPath('response.0.kodedokter', 100001)->assertJsonPath('response.0.jampraktek', '08:00-14:00')
            ->assertJsonPath('response.0.antreanpanggil', '-');

        $this->getJson("/api/jkn/antrean/sisapeserta/0001234567892/001/{$this->besok}", $this->h())
            ->assertJsonPath('response.nomorantrean', 'A-002')->assertJsonPath('response.sisaantrean', 1);

        $this->putJson('/api/jkn/antrean/batal', ['tanggalperiksa' => $this->besok, 'kodepoli' => '001', 'nomorkartu' => '0001234567891', 'alasan' => 'Sudah sembuh'], $this->h())
            ->assertJsonPath('metadata.code', 200);
        $this->assertSame('batal', $k->fresh()->status);
        $this->getJson("/api/jkn/antrean/sisapeserta/0001234567892/001/{$this->besok}", $this->h())->assertJsonPath('response.sisaantrean', 0);

        // Setelah batal, kuota terbuka lagi
        $this->ambil(['nomorkartu' => '0001234567893', 'nik' => null])->assertJsonPath('response.nomorantrean', 'A-003');
    }

    public function test_validasi_ambil_antrean(): void
    {
        $this->ambil(['tanggalperiksa' => '2026-12-07'])->assertJsonPath('metadata.message', fn ($m) => str_contains($m, 'sudah lewat'));
        $this->ambil(['tanggalperiksa' => '09-12-2026'])->assertJsonPath('metadata.message', fn ($m) => str_contains($m, 'yyyy-mm-dd'));
        $this->ambil(['tanggalperiksa' => '2026-12-13'])->assertJsonPath('metadata.message', fn ($m) => str_contains($m, 'Minggu'));
        $this->ambil(['tanggalperiksa' => '2026-12-30'])->assertJsonPath('metadata.message', fn ($m) => str_contains($m, 'maksimal'));
        $this->ambil(['kodedokter' => 999])->assertJsonPath('metadata.message', fn ($m) => str_contains($m, 'Jadwal dokter'));
        $this->ambil(['nomorkartu' => '123'])->assertJsonPath('metadata.code', 201);
        $this->ambil(['nomorkartu' => '0009999999999', 'nik' => '3209999999999999'])->assertJsonPath('metadata.code', 202);

        Carbon::setTestNow(Carbon::parse('2026-12-08 15:00:00'));
        $this->ambil(['tanggalperiksa' => '2026-12-08'])->assertJsonPath('metadata.message', fn ($m) => str_contains($m, 'sudah berakhir'));
        $this->assertDatabaseCount('kunjungans', 0);
    }

    public function test_registrasi_pasien_baru_lalu_ambil_antrean(): void
    {
        $data = ['nomorkartu' => '0001112223334', 'nik' => '3201111122223333', 'nomorkk' => '3201111122220000', 'nama' => 'BUDI SANTOSO',
            'jeniskelamin' => 'L', 'tanggallahir' => '1985-07-17', 'nohp' => '0812', 'alamat' => 'Jl. Melati 1', 'rt' => '001', 'rw' => '002',
            'namakel' => 'Sukamaju', 'namakec' => 'Cibeunying', 'namadati2' => 'Kota Bandung', 'namaprop' => 'Jawa Barat'];

        $norm = $this->postJson('/api/jkn/peserta', $data, $this->h())->assertJsonPath('metadata.code', 200)->json('response.norm');
        $p = Pasien::where('no_rm', $norm)->first();
        $this->assertSame('Budi Santoso', $p->nama);
        $this->assertStringContainsString('RT 001/RW 002', $p->alamat);
        $this->assertSame($this->bpjs->id, $p->penjamin_id);

        $this->postJson('/api/jkn/peserta', $data, $this->h())->assertJsonPath('metadata.code', 201);
        $this->ambil(['nomorkartu' => '0001112223334', 'nik' => '3201111122223333'])->assertJsonPath('response.nomorantrean', 'A-001');
    }

    public function test_loket_melapor_antrean_dan_kehadiran_ke_bpjs(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 09:00:00'));
        $petugas = User::create(['name' => 'Loket', 'username' => 'loket', 'email' => 'l@t.test', 'password' => 'password', 'role' => 'pendaftaran']);

        $this->actingAs($petugas)->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->bpjs->id,
        ]);
        $k = Kunjungan::first();
        $this->assertSame('terkirim', $k->bpjs_antrean);
        $add = BpjsLog::where('endpoint', 'antrean/add')->first();
        $this->assertSame('A-001', $add->request['nomorantrean']);
        $this->assertSame('2026-12-08', $add->request['tanggalperiksa']);

        $this->actingAs($petugas)->post("/antrean/kunjungan/{$k->id}/panggil");
        $this->assertSame(1, BpjsLog::where('endpoint', 'antrean/panggil')->first()->request['status']);

        // Panggil ulang tidak melaporkan kehadiran dua kali
        $this->actingAs($petugas)->post("/antrean/kunjungan/{$k->id}/panggil");
        $this->assertSame(1, BpjsLog::where('endpoint', 'antrean/panggil')->count());

        // Pasien umum tidak dilaporkan
        $umum = Penjamin::where('jenis', 'umum')->first();
        $p2 = Pasien::create(['no_rm' => '000002', 'nama' => 'Umum', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $umum->id]);
        $this->actingAs($petugas)->post('/pendaftaran', ['pasien_id' => $p2->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $umum->id]);
        $this->assertSame(1, BpjsLog::where('endpoint', 'antrean/add')->count());

        $this->actingAs($petugas)->get('/bpjs/antrean-online')->assertOk()->assertSee('/api/jkn');
    }
}
