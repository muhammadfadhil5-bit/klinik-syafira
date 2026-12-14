<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\KunjunganDiagnosa;
use App\Models\Notifikasi;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SinkronAntrean;
use App\Models\User;
use App\Services\Sinkron\PengirimSinkron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HibridSinkronTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    private string $token;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet = Outlet::aktif();
        $this->outlet->update(['pengaturan' => ['hibrid' => true]]);
        $this->token = $this->outlet->buatTokenSinkron();
        $this->poli = Poli::create(['kode' => 'U', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
    }

    /** Jalankan sebagai server lokal outlet yang terhubung ke pusat. */
    private function sebagaiServerLokal(): void
    {
        config(['klinik.peran' => 'outlet', 'klinik.pusat_url' => 'https://pusat.test/klinik', 'klinik.sinkron_token' => $this->token]);
    }

    private function pasien(string $nama = 'Budi'): Pasien
    {
        return Pasien::create(['no_rm' => Pasien::nextNoRm(), 'nama' => $nama, 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
    }

    private function kunjungan(Pasien $pasien, int $antrian = 1): Kunjungan
    {
        return Kunjungan::create(['no_registrasi' => 'REG-A-'.$antrian, 'pasien_id' => $pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'tanggal' => today(), 'no_antrian' => $antrian, 'status' => 'menunggu']);
    }

    /** Paket kiriman untuk baris baru (uuid & nomor baru) berdasarkan baris lokal yang ada. */
    private function paketBaru(string $tabel, string $uuid, array $ubah = []): array
    {
        $antrean = new SinkronAntrean(['tabel' => $tabel, 'uuid' => $uuid, 'aksi' => 'simpan']);
        $paket = app(PengirimSinkron::class)->paket($antrean);
        $paket['uuid'] = (string) Str::ulid();
        $paket['data'] = array_merge($paket['data'], $ubah);

        return $paket;
    }

    private function kirim(array $item, ?string $token = null)
    {
        return $this->postJson('/api/sinkron/kirim', ['item' => $item], ['Authorization' => 'Bearer '.($token ?? $this->token)]);
    }

    public function test_pengirim_mengubah_foreign_key_menjadi_uuid_dan_menandai_terkirim(): void
    {
        $this->sebagaiServerLokal();
        $pasien = $this->pasien();
        $kunjungan = $this->kunjungan($pasien);

        $terkirim = null;
        Http::fake(function (HttpRequest $request) use (&$terkirim, $kunjungan) {
            $terkirim = $request;
            $semua = collect($request['item'])->pluck('uuid')->reject(fn ($u) => $u === $kunjungan->uuid)->values();

            return Http::response(['diterima' => $semua, 'gagal' => [['uuid' => $kunjungan->uuid, 'galat' => 'Data induk pasiens belum ada di pusat']]]);
        });

        $hasil = app(PengirimSinkron::class)->kirimBatch();

        $this->assertSame('https://pusat.test/klinik/api/sinkron/kirim', $terkirim->url());
        $this->assertSame('Bearer '.$this->token, $terkirim->header('Authorization')[0]);
        $paket = collect($terkirim['item'])->firstWhere('uuid', $kunjungan->uuid);
        $this->assertSame('kunjungans', $paket['tabel']);
        $this->assertArrayNotHasKey('id', $paket['data']);
        $this->assertSame($pasien->uuid, $paket['data']['pasien_id']);
        $this->assertSame($this->outlet->uuid, $paket['data']['outlet_id']);
        $this->assertSame($this->dokter->uuid, $paket['data']['dokter_id']);

        $this->assertSame(1, $hasil['gagal']);
        $this->assertNotNull(SinkronAntrean::where('uuid', $pasien->uuid)->value('terkirim_at'));
        $gagal = SinkronAntrean::tertunda()->where('uuid', $kunjungan->uuid)->sole();
        $this->assertSame(1, $gagal->percobaan);
        $this->assertStringContainsString('belum ada di pusat', $gagal->galat);
    }

    public function test_baris_bermasalah_tidak_menahan_antrean_dan_rujukan_tanpa_uuid_dikosongkan(): void
    {
        $this->sebagaiServerLokal();
        $pasien = $this->pasien();
        // Log audit yang merujuk tabel tanpa ID global (notifikasi lokal)
        $log = AuditLog::create(['outlet_id' => $this->outlet->id, 'kategori' => 'data', 'aksi' => 'dibuat', 'objek_tipe' => Notifikasi::class, 'objek_id' => 1]);
        // Baris yang tidak dapat disusun (tabel tidak ada)
        $rusak = SinkronAntrean::create(['outlet_id' => $this->outlet->id, 'tabel' => 'tabel_hilang', 'uuid' => (string) Str::ulid(), 'aksi' => 'simpan', 'berubah_at' => now()]);

        $terkirim = null;
        Http::fake(function (HttpRequest $r) use (&$terkirim) {
            $terkirim = $r;

            return Http::response(['diterima' => collect($r['item'])->pluck('uuid'), 'gagal' => []]);
        });
        app(PengirimSinkron::class)->kirimBatch();

        $this->assertNull(collect($terkirim['item'])->firstWhere('uuid', $log->uuid)['data']['objek_id']);
        $this->assertNotNull(SinkronAntrean::where('uuid', $pasien->uuid)->value('terkirim_at'), 'Baris lain tetap terkirim');
        $this->assertStringContainsString('Gagal disusun', $rusak->refresh()->galat);

        // Baris yang berulang kali gagal tidak berada di depan antrean berikutnya
        $baru = $this->pasien('Baru');
        $urutan = SinkronAntrean::tertunda()->orderBy('percobaan')->orderBy('id')->pluck('uuid');
        $this->assertContains($baru->uuid, $urutan);
        $this->assertSame($rusak->uuid, $urutan->last());
    }

    public function test_cloud_mati_data_tetap_di_antrean_lalu_terkirim_saat_pulih(): void
    {
        $this->sebagaiServerLokal();
        $pasien = $this->pasien();

        $cloudHidup = false;
        Http::fake(function (HttpRequest $r) use (&$cloudHidup) {
            return $cloudHidup
            ? Http::response(['diterima' => collect($r['item'])->pluck('uuid'), 'gagal' => []])
                : Http::failedConnection();
        });
        $this->artisan('klinik:sinkron')->assertSuccessful();
        $antrean = SinkronAntrean::where('uuid', $pasien->uuid)->sole();
        $this->assertNull($antrean->terkirim_at);
        $this->assertStringContainsString('Pusat tidak terjangkau', $antrean->galat);

        $cloudHidup = true;
        $this->artisan('klinik:sinkron')->assertSuccessful();
        $this->assertSame(0, SinkronAntrean::tertunda()->count());
        $this->assertNull($antrean->refresh()->galat);
    }

    public function test_perubahan_selama_pengiriman_tidak_hilang(): void
    {
        $this->sebagaiServerLokal();
        $pasien = $this->pasien();

        Http::fake(function (HttpRequest $r) use ($pasien) {
            $pasien->update(['telepon' => '0812']); // berubah saat batch sedang dikirim

            return Http::response(['diterima' => collect($r['item'])->pluck('uuid'), 'gagal' => []]);
        });
        app(PengirimSinkron::class)->kirimBatch();

        $this->assertSame(2, SinkronAntrean::tertunda()->where('uuid', $pasien->uuid)->sole()->versi);
    }

    public function test_pusat_menolak_token_salah_dan_outlet_tidak_hibrid(): void
    {
        $paket = $this->paketBaru('pasiens', $this->pasien()->uuid, ['no_rm' => 'A-900001']);

        $this->kirim([$paket], 'A.salah')->assertUnauthorized();
        $this->kirim([$paket], 'ZZ.'.Str::after($this->token, '.'))->assertUnauthorized();
        $this->outlet->update(['pengaturan' => ['hibrid' => false]]);
        $this->kirim([$paket])->assertUnauthorized();
    }

    public function test_pusat_menerjemahkan_uuid_menyisipkan_memperbarui_dan_menghapus(): void
    {
        $pasien = $this->pasien();
        $paket = $this->paketBaru('kunjungans', $this->kunjungan($pasien)->uuid, ['no_registrasi' => 'REG-A-77', 'no_antrian' => 77]);

        $this->kirim([$paket])->assertOk()->assertJsonPath('diterima', [$paket['uuid']])->assertJsonPath('gagal', []);
        $baru = Kunjungan::findByUuid($paket['uuid']);
        $this->assertSame($pasien->id, $baru->pasien_id);
        $this->assertSame($this->outlet->id, $baru->outlet_id);
        $this->assertSame($this->dokter->id, $baru->dokter_id);

        // Kiriman lebih baru menimpa; kiriman lama tidak menimpa perubahan pusat yang lebih baru
        $paket['data']['status'] = 'selesai';
        $paket['data']['updated_at'] = now()->addMinute()->format('Y-m-d H:i:s');
        $this->kirim([$paket])->assertOk();
        $this->assertSame('selesai', $baru->refresh()->status);
        $paket['data']['status'] = 'menunggu';
        $paket['data']['updated_at'] = now()->subDay()->format('Y-m-d H:i:s');
        $this->kirim([$paket])->assertOk()->assertJsonPath('diterima', [$paket['uuid']]);
        $this->assertSame('selesai', $baru->refresh()->status);

        $this->kirim([['tabel' => 'kunjungans', 'uuid' => $paket['uuid'], 'aksi' => 'hapus']])->assertOk();
        $this->assertNull(Kunjungan::findByUuid($paket['uuid']));
    }

    public function test_pusat_memeriksa_kepemilikan_outlet_dan_data_induk(): void
    {
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik B', 'jenis_klinik' => 'pratama', 'is_active' => true]);
        $pasien = $this->pasien();
        $kunjunganA = $this->kunjungan($pasien);
        $icd = Icd10::create(['kode' => 'J00', 'nama' => 'Common cold']);

        // Data berstempel outlet lain ditolak
        $milikB = $this->paketBaru('kunjungans', $kunjunganA->uuid, ['outlet_id' => $b->uuid, 'no_registrasi' => 'REG-B-1']);
        // Tabel master tidak diterima dari outlet
        $master = ['tabel' => 'users', 'uuid' => (string) Str::ulid(), 'aksi' => 'simpan', 'data' => ['name' => 'Penyusup']];
        // Induk belum ada di pusat → ditunda (dicoba lagi)
        $yatim = $this->paketBaru('kunjungans', $kunjunganA->uuid, ['pasien_id' => (string) Str::ulid(), 'no_registrasi' => 'REG-A-88', 'no_antrian' => 88]);

        // Baris turunan tanpa outlet_id: kepemilikan ditelusuri dari induknya
        Outlet::pakai($b);
        $kunjunganB = Kunjungan::create(['no_registrasi' => 'REG-B-2', 'pasien_id' => $pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'tanggal' => today(), 'no_antrian' => 2, 'status' => 'menunggu']);
        Outlet::pakai($this->outlet);
        $dxA = ['tabel' => 'kunjungan_diagnosas', 'uuid' => (string) Str::ulid(), 'aksi' => 'simpan',
            'data' => ['kunjungan_id' => $kunjunganA->uuid, 'icd10_id' => $icd->uuid, 'jenis' => 'primer', 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]];
        $dxB = ['data' => ['kunjungan_id' => $kunjunganB->uuid] + $dxA['data'], 'uuid' => (string) Str::ulid()] + $dxA;

        $res = $this->kirim([$milikB, $master, $yatim, $dxA, $dxB])->assertOk();

        $this->assertSame([$dxA['uuid']], $res->json('diterima'));
        $galat = collect($res->json('gagal'))->pluck('galat', 'uuid');
        $this->assertStringContainsString('bukan milik outlet A', $galat[$milikB['uuid']]);
        $this->assertStringContainsString('tidak menerima data', $galat[$master['uuid']]);
        $this->assertStringContainsString('belum ada', $galat[$yatim['uuid']]);
        $this->assertStringContainsString('bukan milik outlet A', $galat[$dxB['uuid']]);
        $this->assertSame($kunjunganA->id, KunjunganDiagnosa::where('uuid', $dxA['uuid'])->value('kunjungan_id'));
        $this->assertFalse(User::where('name', 'Penyusup')->exists());

        // Menghapus data outlet lain lewat uuid juga ditolak
        $res = $this->kirim([['tabel' => 'kunjungans', 'uuid' => $kunjunganB->uuid, 'aksi' => 'hapus']]);
        $this->assertCount(1, $res->json('gagal'));
        $this->assertNotNull(Kunjungan::semuaOutlet()->find($kunjunganB->id));
    }

    public function test_baris_yang_tiba_sebelum_induknya_ditunda_bukan_dikosongkan(): void
    {
        $kunjungan = $this->kunjungan($this->pasien());
        $induk = $this->paketBaru('kunjungans', $kunjungan->uuid, ['no_registrasi' => 'REG-A-90', 'no_antrian' => 90]);
        $jurnal = ['tabel' => 'jurnals', 'uuid' => (string) Str::ulid(), 'aksi' => 'simpan', 'data' => [
            'outlet_id' => $this->outlet->uuid, 'no_jurnal' => 'JU-UJI-1', 'tanggal' => today()->toDateString(), 'keterangan' => 'Uji',
            'sumber' => 'kasir', 'referensi_type' => Kunjungan::class, 'referensi_id' => $induk['uuid'],
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]];

        // Jurnal lebih dulu dalam batch: menunggu induknya lalu ditautkan
        $this->kirim([$jurnal, $induk])->assertOk()->assertJsonPath('gagal', [])->assertJsonCount(2, 'diterima');
        $this->assertSame(Kunjungan::findByUuid($induk['uuid'])->id, DB::table('jurnals')->where('uuid', $jurnal['uuid'])->value('referensi_id'));

        // Induk tidak pernah datang: ditolak agar dicoba lagi, bukan disimpan tanpa tautan
        $yatim = ['uuid' => (string) Str::ulid(), 'data' => ['referensi_id' => (string) Str::ulid(), 'no_jurnal' => 'JU-UJI-2'] + $jurnal['data']] + $jurnal;
        $res = $this->kirim([$yatim])->assertOk()->assertJsonPath('diterima', []);
        $this->assertStringContainsString('belum ada', $res->json('gagal.0.galat'));
        $this->assertFalse(DB::table('jurnals')->where('uuid', $yatim['uuid'])->exists());
    }

    public function test_ujung_ke_ujung_server_lokal_ke_pusat(): void
    {
        $this->sebagaiServerLokal();
        $pasien = $this->pasien();
        $this->kunjungan($pasien);
        $this->assertSame(0, SinkronAntrean::where('tabel', 'users')->count());

        // Pusat disimulasikan oleh aplikasi yang sama (peran pusat) memakai basis data yang sama
        Http::fake(function (HttpRequest $r) {
            config(['klinik.peran' => 'pusat']);
            $res = $this->kirim($r['item'], $r->header('Authorization')[0] ? Str::after($r->header('Authorization')[0], 'Bearer ') : null);
            config(['klinik.peran' => 'outlet']);

            return Http::response($res->json(), $res->status());
        });

        $this->artisan('klinik:sinkron')->assertSuccessful();
        $this->assertSame(0, SinkronAntrean::tertunda()->count(), (string) SinkronAntrean::tertunda()->pluck('galat')->implode('; '));
        $this->assertSame(1, DB::table('kunjungans')->count());
    }
}
