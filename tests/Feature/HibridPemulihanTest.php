<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\KunjunganDiagnosa;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SinkronAntrean;
use App\Models\User;
use App\Services\Sinkron\PenarikMaster;
use App\Services\Sinkron\SkemaSinkron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HibridPemulihanTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $a;

    private Outlet $b;

    private string $token;

    private Penjamin $umum;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Outlet::aktif();
        $this->a->update(['pengaturan' => ['hibrid' => true]]);
        $this->token = $this->a->buatTokenSinkron();
        $this->b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik B', 'jenis_klinik' => 'pratama', 'is_active' => true]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
    }

    private function admin(string $role = 'admin'): User
    {
        return User::create(['name' => 'Owner', 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    /** Pasien + kunjungan + diagnosa di outlet yang sedang aktif. */
    private function riwayat(string $nama): KunjunganDiagnosa
    {
        $poli = Poli::firstOrCreate(['kode' => 'U'], ['nama' => 'Poli Umum']);
        $dokter = Dokter::firstOrCreate(['poli_id' => $poli->id], ['nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $pasien = Pasien::create(['no_rm' => Pasien::nextNoRm(), 'nama' => $nama, 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1985-05-05', 'penjamin_id' => $this->umum->id]);
        $k = Kunjungan::create(['no_registrasi' => 'REG-'.$nama, 'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id,
            'penjamin_id' => $this->umum->id, 'tanggal' => today(), 'no_antrian' => Kunjungan::count() + 1, 'status' => 'selesai']);

        return KunjunganDiagnosa::create(['kunjungan_id' => $k->id, 'icd10_id' => Icd10::firstOrCreate(['kode' => 'J00'], ['nama' => 'Common cold'])->id, 'jenis' => 'primer']);
    }

    private function pulih(string $tabel)
    {
        return $this->getJson('/api/sinkron/pulih/'.$tabel, ['Authorization' => 'Bearer '.$this->token, 'X-Sinkron-Tertunda' => '7']);
    }

    public function test_daftar_pemulihan_berurutan_induk_lebih_dulu_tanpa_master(): void
    {
        $urut = SkemaSinkron::pulih();
        $this->assertLessThan(array_search('kunjungans', $urut), array_search('pasiens', $urut));
        $this->assertLessThan(array_search('kunjungan_diagnosas', $urut), array_search('kunjungans', $urut));
        $this->assertLessThan(array_search('resep_items', $urut), array_search('reseps', $urut));
        $this->assertNotContains('users', $urut);
        $this->assertNotContains('polis', $urut, 'Referensi outlet sudah ikut penarikan master');
    }

    public function test_pusat_menyajikan_hanya_data_milik_outlet_dan_mencatat_kontak(): void
    {
        $dxA = $this->riwayat('Ani');
        Outlet::pakai($this->b);
        $dxB = $this->riwayat('Budi');
        Outlet::pakai($this->a);

        $pasien = $this->pulih('pasiens')->assertOk()->json('data');
        $this->assertSame(['Ani'], array_column($pasien, 'nama'));
        // Baris turunan tanpa outlet_id ditelusuri dari induknya
        $dx = array_column($this->pulih('kunjungan_diagnosas')->json('data'), 'uuid');
        $this->assertSame([$dxA->uuid], $dx);
        $this->assertNotContains($dxB->uuid, $dx);
        $this->pulih('users')->assertNotFound();
        $this->pulih(SkemaSinkron::pulih()[0])->assertOk();

        $this->a->refresh();
        $this->assertNotNull($this->a->sinkron_kontak_at);
        $this->assertSame(7, $this->a->sinkron_tertunda);
        $this->assertSame(1, DB::table('sinkron_riwayats')->where(['outlet_id' => $this->a->id, 'arah' => 'pulih'])->count(), 'Awal pemulihan tercatat sekali');
    }

    public function test_server_lokal_dipulihkan_dari_pusat(): void
    {
        $dx = $this->riwayat('Citra');
        $pasien = Pasien::where('nama', 'Citra')->first();
        $kunjungan = Kunjungan::find($dx->kunjungan_id);

        // Rekam jawaban pusat (master + pemulihan), lalu "server lokal" kehilangan datanya
        $jawaban = [];
        foreach (SkemaSinkron::TARIK as $t) {
            $jawaban["tarik/$t"] = $this->getJson('/api/sinkron/tarik/'.$t, ['Authorization' => 'Bearer '.$this->token])->assertOk()->json();
        }
        foreach (SkemaSinkron::pulih() as $t) {
            $jawaban["pulih/$t"] = $this->pulih($t)->assertOk()->json();
        }
        DB::table('kunjungan_diagnosas')->delete();
        DB::table('kunjungans')->delete();
        DB::table('pasiens')->where('id', '!=', $pasien->id)->delete();
        DB::table('pasiens')->where('id', $pasien->id)->update(['telepon' => '0899-lokal']);
        SinkronAntrean::create(['outlet_id' => $this->a->id, 'tabel' => 'pasiens', 'uuid' => $pasien->uuid, 'aksi' => 'simpan', 'berubah_at' => now()]);

        config(['klinik.peran' => 'outlet', 'klinik.pusat_url' => 'https://pusat.test', 'klinik.sinkron_token' => $this->token]);
        Http::fake(fn (HttpRequest $r) => Http::response($jawaban[Str::after(parse_url($r->url(), PHP_URL_PATH), '/api/sinkron/')]));

        $this->artisan('klinik:pulihkan', ['--force' => true])->assertSuccessful()->expectsOutputToContain('Pemulihan selesai');

        $baru = Kunjungan::findByUuid($kunjungan->uuid);
        $this->assertNotNull($baru);
        $this->assertSame($pasien->id, $baru->pasien_id);
        $this->assertSame($baru->id, KunjunganDiagnosa::where('uuid', $dx->uuid)->value('kunjungan_id'));
        $this->assertSame('0899-lokal', $pasien->refresh()->telepon, 'Perubahan lokal belum terkirim tidak ditimpa');
        $this->assertSame(0, SinkronAntrean::where('tabel', 'kunjungans')->count(), 'Data pulihan tidak dikirim balik');
    }

    public function test_pemulihan_menautkan_baris_yang_ditarik_sebelum_induknya(): void
    {
        $kunjungan = Kunjungan::find($this->riwayat('Eka')->kunjungan_id);
        DB::table('jurnals')->insert(['uuid' => (string) Str::ulid(), 'outlet_id' => $this->a->id, 'no_jurnal' => 'JU-UJI-9', 'tanggal' => today(),
            'keterangan' => 'Uji', 'sumber' => 'kasir', 'referensi_type' => Kunjungan::class, 'referensi_id' => $kunjungan->id, 'created_at' => now(), 'updated_at' => now()]);
        $jawaban = ['jurnals' => $this->pulih('jurnals')->json(), 'kunjungans' => $this->pulih('kunjungans')->json()];
        DB::table('jurnals')->delete();
        DB::table('kunjungan_diagnosas')->delete();
        DB::table('kunjungans')->delete();

        config(['klinik.peran' => 'outlet', 'klinik.pusat_url' => 'https://pusat.test', 'klinik.sinkron_token' => $this->token]);
        Http::fake(fn (HttpRequest $r) => Http::response($jawaban[Str::afterLast(parse_url($r->url(), PHP_URL_PATH), '/')]));

        // Jurnal ditarik lebih dulu daripada kunjungan yang dirujuknya
        $hasil = app(PenarikMaster::class)->tarik(['jurnals', 'kunjungans'], true, true);

        $this->assertNull($hasil['galat']);
        $this->assertSame(['diterapkan' => 1, 'dilewati' => 0], $hasil['tabel']['jurnals']);
        $this->assertSame(Kunjungan::findByUuid($kunjungan->uuid)->id, DB::table('jurnals')->where('no_jurnal', 'JU-UJI-9')->value('referensi_id'));
        $this->assertSame(0, (int) DB::table('sinkron_kursors')->where('tabel', 'pulih:jurnals')->value('dilewati'));
    }

    public function test_penarikan_rutin_menurunkan_koreksi_cloud_yang_lebih_baru(): void
    {
        $this->riwayat('Dewi');
        $pasien = Pasien::where('nama', 'Dewi')->first();
        DB::table('pasiens')->where('id', $pasien->id)->update(['alamat' => 'Dari CLOUD', 'updated_at' => now()->addMinute()]);
        $jawaban = $this->pulih('pasiens')->json();

        // Server lokal: perubahan lama sudah terkirim (tidak tertunda), cloud mengoreksi sesudahnya
        DB::table('pasiens')->where('id', $pasien->id)->update(['alamat' => 'Dari LOKAL', 'updated_at' => now()]);
        config(['klinik.peran' => 'outlet', 'klinik.pusat_url' => 'https://pusat.test', 'klinik.sinkron_token' => $this->token]);
        Http::fake(fn (HttpRequest $r) => Http::response(str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/pulih/pasiens')
            ? $jawaban : ['data' => [], 'kursor' => ['at' => null, 'id' => 0], 'habis' => true]));

        $hasil = app(PenarikMaster::class)->mutakhirkan();

        $this->assertNull($hasil['galat']);
        $this->assertSame('Dari CLOUD', $pasien->refresh()->alamat);
        $this->assertArrayHasKey('pulih:kunjungans', $hasil['tabel']);
    }

    public function test_layar_status_pusat_dan_server_lokal(): void
    {
        $this->a->forceFill(['sinkron_kontak_at' => now()->subMinutes(2), 'sinkron_tertunda' => 3])->save();
        DB::table('sinkron_riwayats')->insert(['outlet_id' => $this->a->id, 'arah' => 'kirim', 'jumlah' => 5, 'diterima' => 4, 'gagal' => 1, 'galat' => 'Data induk pasiens belum ada']);

        $this->actingAs($this->admin('auditor'))->get('/sinkron')->assertOk()
            ->assertSee('Status Sinkron Hibrid Cloud')->assertSee('Online')->assertSee('Langsung di cloud')->assertSee('Data induk pasiens belum ada');
        $this->actingAs($this->admin('kasir'))->get('/sinkron')->assertForbidden();

        config(['klinik.peran' => 'outlet', 'klinik.pusat_url' => 'https://pusat.test', 'klinik.sinkron_token' => $this->token]);
        SinkronAntrean::create(['outlet_id' => $this->a->id, 'tabel' => 'pasiens', 'uuid' => (string) Str::ulid(), 'aksi' => 'simpan',
            'berubah_at' => now(), 'percobaan' => 2, 'galat' => 'Pusat tidak terjangkau']);
        $admin = $this->admin();
        $this->actingAs($admin)->get('/sinkron')->assertOk()->assertSee('Server Lokal Outlet A')->assertSee('Pusat tidak terjangkau');

        Http::fake(['*' => Http::failedConnection()]);
        $this->actingAs($admin)->post('/sinkron/kirim')->assertSessionHas('error');
        $this->actingAs($this->admin('auditor'))->post('/sinkron/kirim')->assertForbidden();
    }
}
