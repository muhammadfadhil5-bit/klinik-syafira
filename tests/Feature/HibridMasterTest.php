<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Outlet;
use App\Models\Poli;
use App\Models\SinkronAntrean;
use App\Models\Tindakan;
use App\Models\User;
use App\Services\Sinkron\PenyediaMaster;
use App\Services\Sinkron\SkemaSinkron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HibridMasterTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $a;

    private Outlet $b;

    private string $token;

    private User $petugasA;

    private User $petugasB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Outlet::aktif();
        $this->a->pengaturan = ['hibrid' => true];
        $this->a->simpanKredensial(['bpjs' => ['cons_id' => 'cons-a']]);
        $this->a->save();
        $this->token = $this->a->buatTokenSinkron();
        $this->b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik B', 'jenis_klinik' => 'pratama', 'is_active' => true]);
        $this->b->simpanKredensial(['bpjs' => ['cons_id' => 'cons-b']]);
        $this->b->save();

        $this->petugasA = $this->user('pendaftaran', 'petugas-a');
        $this->petugasA->outlets()->sync([$this->a->id]);
        $this->petugasB = $this->user('pendaftaran', 'petugas-b');
        $this->petugasB->outlets()->sync([$this->b->id]);
        $this->user('admin', 'admin-pusat');

        $poliA = Poli::create(['kode' => 'U', 'nama' => 'Poli Umum A']);
        Dokter::create(['poli_id' => $poliA->id, 'nama' => 'dr. A', 'tarif_konsul' => 50000]);
        Outlet::pakai($this->b);
        Poli::create(['kode' => 'U', 'nama' => 'Poli Umum B']);
        Outlet::pakai($this->a);
    }

    private function user(string $role, string $username): User
    {
        return User::create(['name' => $username, 'username' => $username, 'email' => $username.'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function tarik(string $tabel, ?string $token = null)
    {
        return $this->getJson('/api/sinkron/tarik/'.$tabel, ['Authorization' => 'Bearer '.($token ?? $this->token)]);
    }

    public function test_pusat_menyajikan_master_sesuai_outlet_peminta(): void
    {
        $this->tarik('polis', 'A.salah')->assertUnauthorized();
        $this->tarik('pasiens')->assertNotFound();

        $polis = $this->tarik('polis')->assertOk()->json('data');
        $this->assertSame(['Poli Umum A'], array_column($polis, 'nama'));
        $this->assertSame($this->a->uuid, $polis[0]['outlet_id']);
        $this->assertArrayNotHasKey('id', $polis[0]);

        $dokter = $this->tarik('dokters')->json('data.0');
        $this->assertSame(Poli::where('nama', 'Poli Umum A')->value('uuid'), $dokter['poli_id']);

        $users = collect($this->tarik('users')->json('data'))->keyBy('username');
        $this->assertTrue($users->has('petugas-a'));
        $this->assertTrue($users->has('admin-pusat'));
        $this->assertFalse($users->has('petugas-b'), 'Petugas outlet lain tidak diturunkan');
        $this->assertSame([$this->a->uuid], $users['petugas-a']['_outlet']);
        $this->assertArrayNotHasKey('remember_token', $users['petugas-a']);

        $outlets = collect($this->tarik('outlets')->json('data'))->keyBy('kode');
        $this->assertNotNull($outlets['A']['kredensial']);
        $this->assertNull($outlets['B']['kredensial'], 'Kredensial outlet lain tidak ikut');
        $this->assertArrayNotHasKey('sinkron_token', $outlets['A']);
    }

    public function test_kursor_tidak_melewatkan_baris_dengan_waktu_ubah_sama(): void
    {
        $waktu = now()->subDay()->startOfSecond();
        foreach (range(1, 7) as $i) {
            DB::table('icd10s')->insert(['uuid' => (string) Str::ulid(), 'kode' => "Z0$i", 'nama' => "Uji $i", 'created_at' => $waktu, 'updated_at' => $waktu]);
        }
        $penyedia = app(PenyediaMaster::class);

        $diambil = [];
        $kursor = ['at' => null, 'id' => 0];
        do {
            $halaman = $penyedia->halaman($this->a, 'icd10s', $kursor['at'], $kursor['id'], 3);
            array_push($diambil, ...array_column($halaman['data'], 'uuid'));
            $kursor = $halaman['kursor'];
        } while (! $halaman['habis']);

        $this->assertSame(Icd10::count(), count($diambil));
        $this->assertSame(count($diambil), count(array_unique($diambil)));
    }

    public function test_server_lokal_menerapkan_master_dari_pusat(): void
    {
        $paket = Tindakan::create(['kode' => 'MCU1', 'nama' => 'Paket MCU', 'kategori' => 'mcu', 'tarif' => 300000]);
        $lab = Tindakan::create(['kode' => 'LAB1', 'nama' => 'Darah rutin', 'kategori' => 'lab', 'tarif' => 50000]);
        $paket->paketItems()->attach($lab);
        $rontgen = Tindakan::create(['kode' => 'RAD1', 'nama' => 'Rontgen', 'kategori' => 'radiologi', 'tarif' => 150000]);
        DB::table('settings')->insert(['key' => 'nama_klinik', 'value' => 'Grup Syafira']);
        $poli = Poli::where('nama', 'Poli Umum A')->first();

        // Rekam jawaban pusat untuk semua tabel master
        $jawaban = collect(SkemaSinkron::TARIK)->mapWithKeys(fn ($t) => [$t => $this->tarik($t)->assertOk()->json()]);
        $uuidOutletPusat = $this->a->uuid;

        // Ubah keadaan "server lokal": instalasi baru (uuid outlet berbeda), data hilang, perubahan lokal
        DB::table('outlets')->where('id', $this->a->id)->update(['uuid' => (string) Str::ulid(), 'pengaturan' => null]);
        DB::table('mcu_paket_items')->delete();
        DB::table('tindakans')->where('id', $lab->id)->delete();
        DB::table('outlet_user')->where('user_id', $this->petugasA->id)->delete();
        DB::table('settings')->delete();
        DB::table('tindakans')->where('id', $rontgen->id)->update(['nama' => 'Rontgen (lokal)', 'updated_at' => now()->addHour()]);
        DB::table('polis')->where('id', $poli->id)->update(['nama' => 'Poli Lokal Belum Terkirim']);
        SinkronAntrean::create(['outlet_id' => $this->a->id, 'tabel' => 'polis', 'uuid' => $poli->uuid, 'aksi' => 'simpan', 'berubah_at' => now()]);

        config(['klinik.peran' => 'outlet', 'klinik.pusat_url' => 'https://pusat.test', 'klinik.sinkron_token' => $this->token]);
        Http::fake(fn (HttpRequest $r) => Http::response(str_contains($r->url(), '/tarik/')
            ? $jawaban[Str::afterLast(parse_url($r->url(), PHP_URL_PATH), '/')]
            : ['data' => [], 'kursor' => ['at' => null, 'id' => 0], 'habis' => true]));

        $this->artisan('klinik:tarik-master')->assertSuccessful()->expectsOutput('Data master mutakhir.');

        $this->assertSame($uuidOutletPusat, DB::table('outlets')->where('kode', 'A')->value('uuid'), 'Outlet bawaan mengadopsi uuid pusat');
        $this->assertSame(2, Outlet::count(), 'Tidak ada outlet ganda');
        $this->assertTrue(Outlet::where('kode', 'A')->first()->isHibrid());
        $this->assertSame($lab->uuid, Tindakan::where('kode', 'LAB1')->value('uuid'));
        $this->assertSame([Tindakan::where('kode', 'LAB1')->value('id')], DB::table('mcu_paket_items')->where('paket_id', $paket->id)->pluck('tindakan_id')->all());
        $this->assertTrue(DB::table('outlet_user')->where(['user_id' => $this->petugasA->id, 'outlet_id' => $this->a->id])->exists());
        $this->assertSame('Grup Syafira', DB::table('settings')->where('key', 'nama_klinik')->value('value'));
        $this->assertSame('Rontgen (lokal)', $rontgen->refresh()->nama, 'Data lokal yang lebih baru tidak ditimpa');
        $this->assertSame('Poli Lokal Belum Terkirim', $poli->refresh()->nama, 'Perubahan lokal yang belum terkirim tidak ditimpa');
        $this->assertSame(1, DB::table('users')->where('username', 'petugas-a')->count());
        $this->assertNotNull(DB::table('sinkron_kursors')->where('tabel', 'tindakans')->value('ditarik_at'));
    }

    public function test_cloud_mati_penarikan_berhenti_tanpa_merusak_data_lokal(): void
    {
        config(['klinik.peran' => 'outlet', 'klinik.pusat_url' => 'https://pusat.test', 'klinik.sinkron_token' => $this->token]);
        Http::fake(['*' => Http::failedConnection()]);

        $this->artisan('klinik:tarik-master')->assertSuccessful()->expectsOutputToContain('Pusat tidak terjangkau');
        $this->assertSame(2, Poli::semuaOutlet()->count());
        $this->assertSame(0, DB::table('sinkron_kursors')->count());
    }
}
