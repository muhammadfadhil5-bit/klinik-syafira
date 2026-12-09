<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use App\Services\Bpjs\BpjsService;
use App\Services\Bpjs\LZString;
use App\Services\Bpjs\PcareClient;
use App\Services\Bpjs\PcareException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BpjsBridgingTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;
    private Dokter $dokter;
    private Penjamin $bpjs;
    private Pasien $pasien;
    private int $icd;

    protected function setUp(): void
    {
        parent::setUp();
        config(['bpjs.mode' => 'simulasi', 'bpjs.auto_sync' => true]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum', 'kd_poli_bpjs' => '001']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000, 'kd_dokter_bpjs' => '100001']);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS Kesehatan', 'jenis' => 'bpjs']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nama' => 'Siti Aminah', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1988-03-04',
            'penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567891', 'nik' => '3201010101010001']);
        $this->icd = Icd10::create(['kode' => 'J06.9', 'nama' => 'ISPA'])->id;
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    public function test_signature_dan_enkripsi_sesuai_spesifikasi(): void
    {
        // HMAC-SHA256("consid&timestamp", secret) → base64
        $this->assertSame(
            base64_encode(hash_hmac('sha256', '1234&1700000000', 'rahasia', true)),
            PcareClient::signature('1234', 'rahasia', '1700000000'),
        );

        // Respons: AES-256-CBC(LZString(json)), key = sha256(consid+secret+timestamp)
        $key = '1234rahasia1700000000';
        $payload = ['noKartu' => '0001234567891', 'nama' => 'SITI AMINAH', 'catatan' => 'Ünïcödé ✓'];
        $client = new PcareClient(array_merge(config('bpjs'), ['cons_id' => '1234', 'secret_key' => 'rahasia']));
        $this->assertSame($payload, $client->decodeResponse(PcareClient::encodeResponse($payload, $key), '1700000000'));

        // Vektor LZString terverifikasi terhadap pustaka JS acuan (pieroxy 1.4.4)
        $this->assertSame('{"a":1}', LZString::decompressFromEncodedURIComponent(LZString::compressToEncodedURIComponent('{"a":1}')));
    }

    public function test_header_authorization_dan_dekripsi_dengan_transport_tiruan(): void
    {
        $cfg = array_merge(config('bpjs'), ['mode' => 'dev', 'cons_id' => '9999', 'secret_key' => 'sk', 'user_key' => 'uk',
            'pcare_username' => 'user', 'pcare_password' => 'pass', 'kd_aplikasi' => '095']);
        $captured = null;
        $client = new PcareClient($cfg, function ($method, $url, $headers, $body) use (&$captured) {
            $captured = compact('method', 'url', 'headers', 'body');
            return [200, json_encode(['response' => PcareClient::encodeResponse(['ok' => true], '9999sk'.$headers['X-timestamp']), 'metaData' => ['message' => 'OK', 'code' => 200]])];
        });

        $res = $client->get('peserta/0001234567891');
        $this->assertTrue($res->ok());
        $this->assertSame(['ok' => true], $res->data);
        $this->assertSame('https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev/peserta/0001234567891', $captured['url']);
        $this->assertSame('Basic '.base64_encode('user:pass:095'), $captured['headers']['X-authorization']);
        $this->assertSame('uk', $captured['headers']['user_key']);
        $this->assertSame(PcareClient::signature('9999', 'sk', $captured['headers']['X-timestamp']), $captured['headers']['X-signature']);
        $this->assertDatabaseHas('bpjs_logs', ['mode' => 'dev', 'endpoint' => 'peserta/0001234567891', 'meta_code' => 200]);
    }

    public function test_kredensial_kosong_ditolak_di_mode_dev(): void
    {
        $client = new PcareClient(array_merge(config('bpjs'), ['mode' => 'dev', 'cons_id' => '']), fn () => [200, '{}']);
        $this->expectException(PcareException::class);
        $client->get('peserta/0001234567891');
    }

    public function test_cek_peserta_aktif_tidak_aktif_dan_tidak_ditemukan(): void
    {
        $u = $this->user('pendaftaran');
        $this->actingAs($u)->getJson('/bpjs/peserta?jenis=kartu&nomor=0001234567891')
            ->assertOk()->assertJson(['ditemukan' => true, 'aktif' => true, 'nama' => 'SITI AMINAH', 'nik' => '3201010101010001', 'tglLahir' => '1988-03-04']);
        $this->actingAs($u)->getJson('/bpjs/peserta?jenis=kartu&nomor=0001234560000')->assertOk()->assertJson(['ditemukan' => true, 'aktif' => false]);
        $this->actingAs($u)->getJson('/bpjs/peserta?jenis=kartu&nomor=9001234567891')->assertOk()->assertJson(['ditemukan' => false]);
        $this->actingAs($u)->getJson('/bpjs/peserta?jenis=kartu&nomor=123')->assertStatus(422)->assertJsonPath('error', 'Nomor kartu BPJS harus 13 digit.');
        $this->actingAs($u)->getJson('/bpjs/peserta?jenis=nik&nomor=3201010101010001')->assertOk()->assertJson(['noKartu' => '0001234567891']);
    }

    public function test_alur_pendaftaran_sampai_kunjungan_terkirim_ke_pcare(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->bpjs->id, 'keluhan' => 'Batuk',
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'Terdaftar di PCare'));

        $k = Kunjungan::latest('id')->first();
        $this->assertSame('terdaftar', $k->bpjs_status);
        $this->assertSame('A1', $k->bpjs_no_urut);

        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", [
            'tekanan_darah' => '130/85', 'nadi' => 88, 'suhu' => 37.8, 'subjektif' => 'Batuk 3 hari', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd, 'jenis' => 'primer']], 'aksi' => 'selesai',
        ])->assertSessionMissing('error');

        $k->refresh();
        $this->assertSame('terkirim', $k->bpjs_status);
        $this->assertStringStartsWith('0114U163', $k->bpjs_no_kunjungan);

        $log = \App\Models\BpjsLog::where('method', 'POST')->where('endpoint', 'kunjungan')->first();
        $this->assertSame('J06.9', $log->request['kdDiag1']);
        $this->assertSame(130, $log->request['sistole']);
        $this->assertSame('001', $log->request['kdPoli']);
        $this->assertSame('100001', $log->request['kdDokter']);
    }

    public function test_peserta_tidak_aktif_pendaftaran_lokal_tetap_jalan_lalu_bisa_dikirim_ulang(): void
    {
        $this->pasien->update(['no_kartu' => '0001234560000']); // simulasi: tidak aktif
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->bpjs->id,
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak aktif'));

        $k = Kunjungan::latest('id')->first();
        $this->assertSame('menunggu', $k->status, 'Pelayanan tidak boleh terhenti karena BPJS gagal');
        $this->assertSame('gagal_daftar', $k->bpjs_status);
        $this->assertStringContainsString('tidak aktif', $k->bpjs_error);

        // Setelah data diperbaiki, kirim ulang dari halaman monitoring
        $this->pasien->update(['no_kartu' => '0001234567891']);
        $this->actingAs($this->user('pendaftaran'))->post("/bpjs/kunjungan/{$k->id}/sinkron")->assertSessionHas('success');
        $this->assertSame('terdaftar', $k->fresh()->bpjs_status);
        $this->assertNull($k->fresh()->bpjs_error);
    }

    public function test_batal_menghapus_pendaftaran_pcare(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->bpjs->id,
        ]);
        $k = Kunjungan::latest('id')->first();
        $this->actingAs($this->user('pendaftaran'))->patch("/pendaftaran/{$k->id}/batal")->assertSessionHas('success');
        $this->assertSame('dibatalkan', $k->fresh()->bpjs_status);
        $this->assertDatabaseHas('bpjs_logs', ['method' => 'DELETE']);
    }

    public function test_pasien_umum_tidak_dikirim_dan_kode_poli_kosong_tercatat(): void
    {
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $umum->id,
        ]);
        $this->assertNull(Kunjungan::latest('id')->first()->bpjs_status);
        $this->assertDatabaseCount('bpjs_logs', 0);

        $this->poli->update(['kd_poli_bpjs' => null]);
        $p2 = Pasien::create(['no_rm' => '000002', 'nama' => 'Dua', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567892']);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $p2->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->bpjs->id,
        ]);
        $this->assertStringContainsString('Kode poli BPJS', Kunjungan::latest('id')->first()->bpjs_error);
    }

    public function test_validasi_no_kartu_bpjs_dan_hak_akses_monitoring(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pasien', [
            'nama' => 'Tanpa Kartu', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->bpjs->id,
        ])->assertSessionHasErrors('no_kartu');

        $this->actingAs($this->user('pendaftaran'))->get('/bpjs')->assertOk()->assertSee('Mode SIMULASI');
        $this->actingAs($this->user('apoteker'))->get('/bpjs')->assertForbidden();
        $this->actingAs($this->user('pendaftaran'))->get('/bpjs/referensi')->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/bpjs/referensi')->assertOk()->assertSee('GIGI &amp; MULUT', false);
    }
}
