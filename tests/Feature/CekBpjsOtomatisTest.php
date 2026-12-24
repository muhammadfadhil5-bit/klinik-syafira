<?php

namespace Tests\Feature;

use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\User;
use App\Services\Bpjs\PcareClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cek kepesertaan BPJS berdasarkan pasien: kartu bila ada, selain itu NIK. */
class CekBpjsOtomatisTest extends TestCase
{
    use RefreshDatabase;

    private array $dipanggil = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['bpjs.mode' => 'simulasi']);
    }

    private function petugas(): User
    {
        return User::create(['name' => 'daftar', 'username' => 'daftar'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
    }

    private function pasien(array $isi = []): Pasien
    {
        $bpjs = Penjamin::firstOrCreate(['nama' => 'BPJS Kesehatan'], ['jenis' => 'bpjs']);

        return Pasien::create($isi + ['no_rm' => '000001', 'nama' => 'Siti Aminah', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1988-03-04',
            'penjamin_id' => $bpjs->id, 'nik' => '3201010101010001']);
    }

    /** Server BPJS tiruan di mode dev. */
    private function bpjsTiruan(): void
    {
        $cfg = array_merge(config('bpjs'), ['mode' => 'dev', 'cons_id' => '9999', 'secret_key' => 'sk', 'user_key' => 'uk',
            'pcare_username' => 'user', 'pcare_password' => 'pass', 'kd_aplikasi' => '095']);
        $this->app->bind(PcareClient::class, fn () => new PcareClient($cfg, function ($method, $url, $headers) {
            $this->dipanggil[] = $url;

            return [200, json_encode(['response' => PcareClient::encodeResponse(['noKartu' => '0001234567891', 'nama' => 'SITI AMINAH', 'aktif' => true], '9999sk'.$headers['X-timestamp']), 'metaData' => ['message' => 'OK', 'code' => 200]])];
        }));
    }

    public function test_pasien_tanpa_kartu_dicek_dengan_nik_dan_nomornya_disimpan(): void
    {
        $this->bpjsTiruan();
        $p = $this->pasien();

        $this->actingAs($this->petugas())->getJson('/bpjs/peserta?pasien_id='.$p->id)
            ->assertOk()->assertJson(['ditemukan' => true, 'noKartu' => '0001234567891']);

        $this->assertStringContainsString('peserta/nik/3201010101010001', $this->dipanggil[0]);
        $this->assertSame('0001234567891', $p->fresh()->no_kartu);
    }

    public function test_pasien_dengan_kartu_dicek_dengan_nomor_kartu(): void
    {
        $this->bpjsTiruan();
        $p = $this->pasien(['no_kartu' => '0009999999999']);

        $this->actingAs($this->petugas())->getJson('/bpjs/peserta?pasien_id='.$p->id)->assertOk();

        $this->assertStringEndsWith('peserta/0009999999999', $this->dipanggil[0]);
        $this->assertSame('0009999999999', $p->fresh()->no_kartu);
    }

    public function test_hasil_simulasi_tidak_disimpan_ke_pasien(): void
    {
        $p = $this->pasien();

        $this->actingAs($this->petugas())->getJson('/bpjs/peserta?pasien_id='.$p->id)->assertOk()->assertJson(['ditemukan' => true]);

        $this->assertEmpty($p->fresh()->no_kartu);
    }

    public function test_pasien_tanpa_nik_dan_kartu_mendapat_pesan_jelas(): void
    {
        $p = $this->pasien(['nik' => null]);

        $this->actingAs($this->petugas())->getJson('/bpjs/peserta?pasien_id='.$p->id)
            ->assertStatus(422)->assertJsonPath('error', 'Pasien belum punya NIK atau nomor kartu BPJS.');
    }

    public function test_nomor_asuransi_lain_tidak_dikirim_ke_bpjs_dan_kartu_bpjs_disimpan_terpisah(): void
    {
        $this->bpjsTiruan();
        $lain = Penjamin::create(['nama' => 'Asuransi Uji', 'jenis' => 'asuransi']);
        $p = $this->pasien(['penjamin_id' => $lain->id, 'no_kartu' => '7777777777777']);

        $this->actingAs($this->petugas())->getJson('/bpjs/peserta?pasien_id='.$p->id)->assertOk();

        $this->assertStringContainsString('peserta/nik/', $this->dipanggil[0]);
        $this->assertSame('7777777777777', $p->fresh()->no_kartu);
        $this->assertSame('0001234567891', $p->fresh()->kartuBpjs());
        $this->assertSame([[$lain->id, true], [Penjamin::where('jenis', 'bpjs')->value('id'), false]],
            $p->asuransis()->orderByDesc('utama')->get()->map(fn ($a) => [$a->penjamin_id, (bool) $a->utama])->all());
    }
}
