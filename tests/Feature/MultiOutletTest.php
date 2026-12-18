<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Organisasi;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MultiOutletTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    protected function setUp(): void
    {
        parent::setUp();
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    /** Jalankan server sebagai outlet tertentu. */
    private function sebagai(string $kode): Outlet
    {
        config(['klinik.outlet_kode' => $kode]);
        Outlet::lupakanAktif();

        return Outlet::aktif();
    }

    private function pasienBaru(string $nama): Pasien
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pasien', [
            'nama' => $nama, 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();

        return Pasien::where('nama', $nama)->firstOrFail();
    }

    private function daftar(Pasien $p, ?Poli $poli = null, ?Dokter $dokter = null): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $p->id, 'poli_id' => ($poli ?? $this->poli)->id, 'dokter_id' => ($dokter ?? $this->dokter)->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();

        return Kunjungan::latest('id')->first();
    }

    public function test_nomor_berawalan_kode_outlet_dan_identitas_dari_outlet(): void
    {
        Outlet::where('kode', 'A')->firstOrFail()->update(['nama' => 'Klinik Syafira Pusat Kota', 'alamat' => 'Jl. Uji 1']);
        $a = $this->sebagai('A');

        $p1 = $this->pasienBaru('Satu');
        $p2 = $this->pasienBaru('Dua');
        $this->assertSame('A-000001', $p1->no_rm);
        $this->assertSame('A-000002', $p2->no_rm);
        $this->assertSame($a->id, $p1->outlet_id);

        $k = $this->daftar($p1);
        $this->assertSame($a->id, $k->outlet_id);
        $this->assertSame('REG-A-'.today()->format('ymd').'0001', $k->no_registrasi);

        // Kop tiket & logo memakai identitas outlet
        $this->actingAs($this->user('pendaftaran'))->get("/pendaftaran/{$k->id}/tiket")->assertSee('Klinik Syafira Pusat Kota')->assertSee('Jl. Uji 1');

        // Resep & invoice
        $icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
        $obat = Obat::create(['kode' => 'OB1', 'nama' => 'Paracetamol', 'satuan' => 'Tablet', 'harga_beli' => 1, 'harga_jual' => 2, 'stok' => 0]);
        $obat->mutasi(50, 'masuk', 'Stok awal');
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']],
            'resep' => [['obat_id' => $obat->id, 'qty' => 10, 'aturan_pakai' => '3x1']], 'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('RSP-A-', $k->fresh()->resep->no_resep);
        $this->assertSame($a->id, $k->fresh()->resep->outlet_id);

        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 1000000])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('INV-A-', $k->fresh()->pembayaran->no_invoice);
        $this->assertSame($a->id, $obat->mutasis()->latest('id')->value('outlet_id') ?? $a->id);
    }

    public function test_dua_outlet_tidak_bentrok_nomor(): void
    {
        $a = $this->sebagai('A');
        $pa = $this->pasienBaru('Pasien A');
        $ka = $this->daftar($pa);

        Outlet::create(['kode' => 'B', 'nama' => 'Klinik Syafira Outlet B']);
        $b = $this->sebagai('B');
        $poliB = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum B']);   // master per outlet, kode boleh sama
        $dokterB = Dokter::create(['poli_id' => $poliB->id, 'nama' => 'dr. B', 'tarif_konsul' => 50000]);
        $pb = $this->pasienBaru('Pasien B');
        $kb = $this->daftar($pb, $poliB, $dokterB);

        // Urutan dihitung terpisah per outlet
        $this->assertSame('A-000001', $pa->no_rm);
        $this->assertSame('B-000001', $pb->no_rm);
        $this->assertSame(1, $ka->no_antrian);
        $this->assertSame(1, $kb->no_antrian, 'Antrean poli yang sama di outlet lain mulai dari 1');
        $this->assertStringStartsWith('REG-B-', $kb->no_registrasi);
        $this->assertSame($b->id, $kb->outlet_id);
        $this->assertNotSame($ka->uuid, $kb->uuid);

        // Pencarian tetap bisa dengan angka saja (dalam outlet aktif)
        $this->assertFalse(Pasien::cari('A-000001')->exists(), 'Pasien outlet A tidak terlihat di outlet B');
        $this->assertTrue(Pasien::cari('1')->where('id', $pb->id)->exists());
        $this->assertTrue(Pasien::cari('B-000001')->where('id', $pb->id)->exists());
    }

    public function test_id_global_otomatis_dan_unik(): void
    {
        $p = $this->pasienBaru('Global');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $p->uuid, 'ULID 26 karakter');
        $this->assertSame($p->id, Pasien::findByUuid($p->uuid)->id);
        $this->assertNotNull($this->poli->uuid);
        $this->assertNotNull($this->dokter->uuid);

        $this->expectException(QueryException::class);
        DB::table('pasiens')->insert(['uuid' => $p->uuid, 'no_rm' => 'X-1', 'nama' => 'Dup', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01']);
    }

    public function test_kode_outlet_terkunci_setelah_dipakai(): void
    {
        $a = $this->sebagai('A');
        $a->update(['kode' => 'Z']); // belum ada data → boleh
        $this->assertSame('Z', $a->fresh()->kode);

        $z = $this->sebagai('Z');
        $this->pasienBaru('Terkunci');
        $this->expectException(ValidationException::class);
        $z->update(['kode' => 'Q']);
    }

    public function test_setelan_outlet_identitas_dan_biaya_admin_per_outlet(): void
    {
        $admin = $this->user('admin');
        $a = $this->sebagai('A');
        $this->actingAs($admin)->get('/pengaturan')->assertRedirect("/outlet/{$a->id}/edit");
        $this->actingAs($admin)->get("/outlet/{$a->id}/edit")->assertOk()->assertSee('Integrasi BPJS');
        $this->actingAs($admin)->put("/outlet/{$a->id}", [
            'kode' => 'A', 'nama' => 'Klinik Syafira Outlet Timur', 'jenis_klinik' => 'utama', 'rawat_inap' => 1, 'kapasitas_tt' => 12,
            'alamat' => 'Jl. Timur 9', 'is_active' => 1, 'setelan' => ['biaya_admin' => 7000, 'catatan_invoice' => 'Catatan A', 'modul_bpjs' => 1],
        ])->assertSessionHasNoErrors();

        $a = $a->fresh();
        $this->assertSame('Klinik Syafira Outlet Timur', $a->nama);
        $this->assertSame('utama', $a->jenis_klinik);
        $this->assertSame(12, $a->kapasitas_tt);
        $this->assertSame(7000.0, (float) $a->setelan('biaya_admin'));
        $this->assertFalse($a->modul('satusehat'));
        $this->actingAs($admin)->get('/dashboard')->assertSee('Klinik Syafira Outlet Timur')->assertSee('Outlet A');

        // Outlet B punya biaya admin sendiri
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Outlet B', 'pengaturan' => ['biaya_admin' => 12000]]);
        $this->assertSame(12000, (int) $b->setelan('biaya_admin'));
        $this->assertSame($a->organisasi_id, $b->organisasi_id, 'Outlet baru otomatis di bawah organisasi');
    }

    public function test_kredensial_outlet_terenkripsi_dan_tidak_bocor_ke_outlet_lain(): void
    {
        config(['satusehat.client_id' => 'ENV-ID', 'satusehat.client_secret' => 'ENV-SECRET', 'satusehat.org_id' => 'ENV-ORG', 'bpjs.cons_id' => 'ENV-CONS']);
        $a = $this->sebagai('A');
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Outlet B', 'ss_org_id' => 'ORG-B']);
        $b->simpanKredensial(['satusehat' => ['client_id' => 'B-ID', 'client_secret' => 'B-SECRET', 'mode' => 'staging'], 'bpjs' => ['cons_id' => 'B-CONS']]);
        $b->save();

        $mentah = DB::table('outlets')->where('id', $b->id)->value('kredensial');
        $this->assertStringNotContainsString('B-SECRET', $mentah, 'Tersimpan terenkripsi');
        $this->assertArrayNotHasKey('kredensial', $b->toArray());

        $this->assertSame('ENV-ID', $a->konfigurasi('satusehat')['client_id'], 'Outlet bawaan memakai .env');
        $cb = $b->fresh()->konfigurasi('satusehat');
        $this->assertSame(['B-ID', 'B-SECRET', 'ORG-B', 'staging'], [$cb['client_id'], $cb['client_secret'], $cb['org_id'], $cb['mode']]);
        $this->assertSame('B-CONS', $b->fresh()->konfigurasi('bpjs')['cons_id']);

        // Outlet tanpa kredensial sendiri TIDAK mewarisi kredensial .env (identitas faskes lain)
        $c = Outlet::create(['kode' => 'C', 'nama' => 'Outlet C']);
        $this->assertSame('', $c->konfigurasi('satusehat')['client_id']);
        $this->assertSame('simulasi', $c->konfigurasi('satusehat')['mode']);

        // Rahasia yang dikosongkan saat edit tidak menghapus nilai lama
        $b = $b->fresh();
        $b->simpanKredensial(['satusehat' => ['client_id' => 'B-ID2', 'client_secret' => '']]);
        $b->save();
        $this->assertSame('B-SECRET', $b->fresh()->konfigurasi('satusehat')['client_secret']);

        // Klien SATUSEHAT dibangun dari outlet aktif
        Outlet::pakai($b->fresh());
        $this->assertSame('ORG-B', app(SatuSehatClient::class)->orgId());
    }

    public function test_data_terisolasi_per_outlet_dan_tidak_bisa_dibuka_lewat_url(): void
    {
        $this->sebagai('A');
        $pa = $this->pasienBaru('Pasien Outlet A');
        $ka = $this->daftar($pa);

        Outlet::create(['kode' => 'B', 'nama' => 'Outlet B']);
        $b = $this->sebagai('B');
        $petugasB = $this->user('pendaftaran');
        $this->assertSame([$b->id], $petugasB->outlets()->pluck('outlets.id')->all());
        $this->actingAs($petugasB)->withSession(['outlet_id' => $b->id]);

        $this->assertSame(0, Pasien::count(), 'Outlet B tidak melihat pasien outlet A');
        $this->assertSame(1, Pasien::semuaOutlet()->count());
        $this->get('/pasien')->assertOk()->assertDontSee('Pasien Outlet A');
        $this->get("/pasien/{$pa->id}")->assertNotFound();
        $this->get("/pendaftaran/{$ka->id}/tiket")->assertNotFound();

        // Tidak bisa mendaftarkan pasien / poli milik outlet lain
        $this->post('/pendaftaran', [
            'pasien_id' => $pa->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasErrors(['pasien_id', 'poli_id', 'dokter_id']);

        // Kode poli boleh sama antar outlet
        Poli::create(['kode' => 'A', 'nama' => 'Poli Umum B']);
        $this->assertSame(2, Poli::semuaOutlet()->where('kode', 'A')->count());
    }

    public function test_admin_masuk_ke_mode_pusat_secara_bawaan(): void
    {
        $a = $this->sebagai('A');
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik Outlet B']);
        $admin = $this->user('admin');

        // Baru login → tampilan Pusat: dashboard diarahkan ke dashboard eksekutif konsolidasi
        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('erp.dashboard', ['outlet' => 'semua']));
        $this->actingAs($admin)->get('/erp')->assertOk()->assertSee('Pusat · Manajemen')->assertSee('Konsolidasi 2 outlet')
            ->assertSee('Dashboard Pusat')->assertDontSee(route('pendaftaran.index'))->assertDontSee(route('kasir.index'))->assertDontSee('Setelan Outlet');

        // Pilih outlet → bekerja di outlet itu; sidebar mengikuti layanan & modul outlet tersebut
        $a->update(['layanan' => ['rawat_jalan', 'igd']]);
        $b->update(['layanan' => ['rawat_jalan'], 'pengaturan' => ['modul_bpjs' => false]]);
        $this->actingAs($admin)->post('/outlet-aktif', ['outlet_id' => $b->id])->assertRedirect('/dashboard');
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Outlet B · Klinik Outlet B')
            ->assertSee(route('pendaftaran.index'))->assertDontSee(route('igd.index'))->assertDontSee(route('bpjs.index'));
        $this->actingAs($admin)->post('/outlet-aktif', ['outlet_id' => $a->id]);
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee(route('igd.index'))->assertSee(route('bpjs.index'));
        $this->actingAs($admin)->post('/outlet-aktif', ['outlet_id' => $b->id]);
        $this->actingAs($admin)->get('/erp')->assertOk()->assertSee('Outlet B — Klinik Outlet B');

        // Kembali ke Pusat lewat pilihan outlet
        $this->actingAs($admin)->post('/outlet-aktif', ['outlet_id' => 'pusat'])->assertRedirect(route('erp.dashboard', ['outlet' => 'semua']));
        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('erp.dashboard', ['outlet' => 'semua']));

        // Petugas biasa & instalasi satu outlet tidak punya mode Pusat
        $kasir = $this->user('kasir');
        $kasir->outlets()->sync([$a->id, $b->id]);
        $this->actingAs($kasir)->post('/outlet-aktif', ['outlet_id' => 'pusat'])->assertForbidden();
        $b->update(['is_active' => false]);
        $this->flushSession();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertDontSee('Pusat · Manajemen');
    }

    /** Login dengan memilih cabang: tiap cabang punya alamat login sendiri dan akun hanya bisa masuk ke cabang tugasnya. */
    private function masuk(string $login, ?string $cabang, string $password = 'password')
    {
        $this->get('/login');

        return $this->post('/login', array_filter(['login' => $login, 'password' => $password, 'captcha' => session('captcha_answer'), 'cabang' => $cabang]));
    }

    public function test_login_per_cabang(): void
    {
        $a = $this->sebagai('A');
        $a->update(['nama' => 'Klinik Telagasari']);
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik Safira Medika']);
        $kasirB = $this->user('kasir');
        $kasirB->outlets()->sync([$b->id]);
        $admin = $this->user('admin');

        // Halaman login per cabang menampilkan nama cabangnya; kode tak dikenal kembali ke login umum
        $this->get('/login/b')->assertOk()->assertSee('Masuk ke cabang', false)->assertSee('Klinik Safira Medika')->assertSee(route('login.cabang', 'b'));
        $this->get('/login/z')->assertRedirect('/login');

        // Cabang wajib dipilih bila ada lebih dari satu cabang aktif
        $this->masuk($kasirB->username, null)->assertSessionHasErrors('cabang');
        $this->assertGuest();

        // Salah cabang → ditolak dengan petunjuk cabang yang benar, tercatat sebagai login gagal
        $this->masuk($kasirB->username, 'A')->assertSessionHasErrors(['cabang' => 'Akun Anda tidak terdaftar di cabang A · Klinik Telagasari. Silakan pilih: B · Klinik Safira Medika.']);
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['aksi' => 'login_gagal']);
        $this->masuk($kasirB->username, 'pusat')->assertSessionHasErrors('cabang');
        $this->assertGuest();

        // Password salah tetap pesan umum (tidak membocorkan daftar cabang)
        $this->masuk($kasirB->username, 'A', 'salah')->assertSessionHasErrors('login')->assertSessionDoesntHaveErrors('cabang');

        // Cabang yang benar → langsung bekerja di cabang itu, dan perangkat mengingat cabangnya
        $this->masuk($kasirB->username, 'B')->assertRedirect('/dashboard')->assertCookie('cabang_login', 'b');
        $this->assertSame($b->id, session('outlet_id'));
        $this->get('/dashboard')->assertOk()->assertSee('Outlet B · Klinik Safira Medika');
        $this->post('/logout');
        $this->withCookie('cabang_login', 'b')->get('/login')->assertSee('Masuk ke cabang', false)->assertSee('Klinik Safira Medika');

        // Admin bisa memilih cabang tertentu atau Pusat
        $this->masuk($admin->username, 'A')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('Outlet A · Klinik Telagasari');
        $this->post('/logout');
        $this->masuk($admin->username, 'pusat')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('erp.dashboard', ['outlet' => 'semua']));
    }

    public function test_akses_dan_pindah_outlet_sesuai_penugasan(): void
    {
        $a = $this->sebagai('A');
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik Outlet B']);
        $petugasA = $this->user('kasir');               // ditugaskan di A
        $admin = $this->user('admin');                  // semua outlet

        $this->actingAs($petugasA)->post('/outlet-aktif', ['outlet_id' => $b->id])->assertForbidden();

        $this->actingAs($admin)->post('/outlet-aktif', ['outlet_id' => $b->id])->assertRedirect('/dashboard');
        $this->assertSame($b->id, session('outlet_id'));
        $this->actingAs($admin)->get('/dashboard')->assertSee('Klinik Outlet B');

        // Admin menugaskan petugas ke outlet lewat menu Pengguna
        $this->actingAs($admin)->put("/pengguna/{$petugasA->id}", [
            'name' => $petugasA->name, 'username' => $petugasA->username, 'email' => $petugasA->email, 'role' => 'kasir', 'is_active' => 1,
            'outlets' => [$a->id, $b->id],
        ])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $petugasA->outlets()->pluck('outlets.id')->all());
        $this->actingAs($admin)->post('/pengguna', ['name' => 'X', 'username' => 'xx', 'email' => 'xx@t.test', 'role' => 'kasir',
            'password' => 'password1', 'password_confirmation' => 'password1', 'is_active' => 1])->assertSessionHasErrors('outlets');

        // Petugas tanpa outlet tidak bisa bekerja
        $tanpa = $this->user('perawat');
        $tanpa->outlets()->detach();
        $this->actingAs($tanpa)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_kelola_organisasi_dan_outlet(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->put('/organisasi', ['nama' => 'Grup Klinik Uji', 'npwp' => '01.234.567.8-901.000'])->assertSessionHasNoErrors();
        $this->assertSame('Grup Klinik Uji', Organisasi::utama()->nama);
        $this->actingAs($admin)->get('/organisasi')->assertOk()->assertSee('Grup Klinik Uji');

        $this->actingAs($admin)->post('/outlet', ['kode' => 'b', 'nama' => 'Klinik Rawat Inap', 'jenis_klinik' => 'pratama', 'rawat_inap' => 1,
            'is_active' => 1, 'setelan' => ['biaya_admin' => 3000]])->assertSessionHasErrors('kapasitas_tt');
        $this->actingAs($admin)->post('/outlet', ['kode' => 'b', 'nama' => 'Klinik Rawat Inap', 'jenis_klinik' => 'pratama', 'rawat_inap' => 1, 'kapasitas_tt' => 8,
            'is_active' => 1, 'setelan' => ['biaya_admin' => 3000, 'modul_jkn' => 1], 'kredensial' => ['bpjs' => ['jkn_username' => 'wsb', 'jkn_password' => 'rahasia-b']]])->assertSessionHasNoErrors();
        $b = Outlet::where('kode', 'B')->firstOrFail();
        $this->assertTrue($b->rawat_inap);
        $this->assertTrue($b->punyaLayanan('rawat_inap'));
        $this->assertStringContainsString('(8 TT)', $b->layananLabel());
        $this->actingAs($admin)->get('/outlet')->assertOk()->assertSee('Klinik Rawat Inap')->assertSee('Klinik Pratama');

        // Kode outlet unik
        $this->actingAs($admin)->post('/outlet', ['kode' => 'A', 'nama' => 'Dobel', 'jenis_klinik' => 'pratama', 'setelan' => ['biaya_admin' => 0]])->assertSessionHasErrors('kode');

        // WS Mobile JKN per outlet: kredensial outlet B berlaku di /api/jkn/B saja
        $this->getJson('/api/jkn/B/auth', ['x-username' => 'wsb', 'x-password' => 'rahasia-b'])->assertJsonPath('metadata.code', 200);
        $this->getJson('/api/jkn/auth', ['x-username' => 'wsb', 'x-password' => 'rahasia-b'])->assertJsonPath('metadata.code', 201);
        $this->getJson('/api/jkn/ZZ/auth', ['x-username' => 'wsb', 'x-password' => 'rahasia-b'])->assertJsonPath('metadata.code', 201);
    }

    public function test_centang_layanan_per_outlet(): void
    {
        $admin = $this->user('admin');
        $isian = ['kode' => 'C', 'nama' => 'Klinik Utama C', 'jenis_klinik' => 'utama', 'is_active' => 1, 'setelan' => ['biaya_admin' => 0], 'layanan_form' => 1];

        // Rawat inap dicentang wajib kapasitas TT; layanan tidak dikenal ditolak; minimal satu layanan
        $this->actingAs($admin)->post('/outlet', $isian + ['layanan' => ['rawat_jalan', 'rawat_inap']])->assertSessionHasErrors('kapasitas_tt');
        $this->actingAs($admin)->post('/outlet', $isian + ['layanan' => ['rawat_jalan', 'sulap']])->assertSessionHasErrors('layanan.1');
        $this->actingAs($admin)->post('/outlet', $isian)->assertSessionHasErrors('layanan');

        $this->actingAs($admin)->post('/outlet', $isian + ['layanan' => ['rawat_jalan', 'igd', 'rawat_inap', 'laboratorium', 'radiologi'], 'kapasitas_tt' => 10])->assertSessionHasNoErrors();
        $c = Outlet::where('kode', 'C')->firstOrFail();
        $this->assertTrue($c->rawat_inap, 'Kolom rawat_inap mengikuti centang layanan');
        $this->assertTrue($c->punyaLayanan('radiologi'));
        $this->assertFalse($c->punyaLayanan('gigi'));
        $this->actingAs($admin)->get("/outlet/{$c->id}/edit")->assertOk()->assertSee('Laboratorium')->assertSee('Poli eksekutif');

        // Hapus centang rawat inap → modul rawat inap nonaktif & kapasitas dikosongkan
        $this->actingAs($admin)->put("/outlet/{$c->id}", $isian + ['layanan' => ['rawat_jalan', 'igd']])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertFalse($c->rawat_inap);
        $this->assertNull($c->kapasitas_tt);

        // Outlet baru tanpa daftar layanan memakai paket bawaan jenis klinik
        $d = Outlet::create(['kode' => 'D', 'nama' => 'Klinik D', 'jenis_klinik' => 'pratama', 'is_active' => true]);
        $this->assertSame(Outlet::PAKET_LAYANAN['pratama'], $d->layanan);
        $this->assertFalse($d->rawat_inap);
    }

    public function test_logo_berbeda_per_outlet(): void
    {
        Storage::fake('local');
        $admin = $this->user('admin');
        $a = Outlet::aktif();
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Klinik Cabang', 'jenis_klinik' => 'pratama', 'is_active' => true]);
        $isian = fn (Outlet $o) => ['kode' => $o->kode, 'nama' => $o->nama, 'jenis_klinik' => 'pratama', 'is_active' => 1, 'setelan' => ['biaya_admin' => 0]];

        $this->actingAs($admin)->put("/outlet/{$a->id}", $isian($a) + ['logo' => UploadedFile::fake()->image('a.png', 200, 200)])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put("/outlet/{$b->id}", $isian($b) + ['logo' => UploadedFile::fake()->image('b.png', 200, 200)])->assertSessionHasNoErrors();
        $a->refresh();
        $b->refresh();
        $this->assertNotNull($a->logo_path);
        $this->assertNotSame($a->logo_path, $b->logo_path);
        Storage::disk('local')->assertExists([$a->logo_path, $b->logo_path]);

        // Bukan gambar ditolak
        $this->actingAs($admin)->put("/outlet/{$b->id}", $isian($b) + ['logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('logo');

        // Logo publik untuk halaman login & layar antrean; tampil sesuai outlet aktif
        $this->get(route('outlet.logo', $a->uuid))->assertOk();
        $this->actingAs($admin)->post('/outlet-aktif', ['outlet_id' => $b->id])->assertRedirect('/dashboard');
        $this->actingAs($admin)->get('/dashboard')->assertSee('/outlet-logo/'.$b->uuid, false)->assertDontSee('/outlet-logo/'.$a->uuid, false);

        // Hapus logo → file dihapus, kembali ke ikon bawaan
        $lama = $b->logo_path;
        $this->actingAs($admin)->put("/outlet/{$b->id}", $isian($b) + ['hapus_logo' => 1])->assertSessionHasNoErrors();
        $this->assertNull($b->fresh()->logo_path);
        Storage::disk('local')->assertMissing($lama);
        $this->get(route('outlet.logo', $b->uuid))->assertNotFound();
    }

    public function test_pengguna_mengikuti_penugasan_outlet(): void
    {
        $u = $this->user('dokter');
        $this->assertSame([Outlet::aktif()->id], $u->outlets()->pluck('outlets.id')->all());
        $this->assertCount(Outlet::active()->count(), $this->user('admin')->outletDiizinkan());
    }

    public function test_migrasi_mengubah_nomor_data_lama(): void
    {
        $m = require database_path('migrations/2026_12_08_000010_fondasi_multi_outlet.php');
        $cloud = require database_path('migrations/2026_12_08_000011_organisasi_outlet_cloud.php');

        // Turunkan skema ke kondisi sebelum fase 1, isi data format lama, lalu naikkan lagi
        Schema::disableForeignKeyConstraints();
        $cloud->down();
        $m->down();
        Schema::enableForeignKeyConstraints();

        $pasienId = DB::table('pasiens')->insertGetId(['no_rm' => '000777', 'nama' => 'Lama', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1980-01-01', 'created_at' => now(), 'updated_at' => now()]);
        $kunjId = DB::table('kunjungans')->insertGetId(['no_registrasi' => 'REG2612010003', 'pasien_id' => $pasienId, 'poli_id' => $this->poli->id,
            'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'tanggal' => '2026-12-01', 'no_antrian' => 3, 'status' => 'selesai',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('reseps')->insert(['no_resep' => 'RSP26120100009', 'kunjungan_id' => $kunjId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pembayarans')->insert(['no_invoice' => 'INV2612010001', 'kunjungan_id' => $kunjId, 'total' => 0, 'bayar' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('settings')->updateOrInsert(['key' => 'nama_klinik'], ['value' => 'Klinik Lama']);

        $m->up();
        $cloud->up();
        Outlet::lupakanAktif();

        $outlet = Outlet::where('kode', 'A')->first();
        $this->assertSame('Klinik Lama', $outlet->nama, 'Identitas diambil dari pengaturan lama');
        $this->assertSame('A-000777', DB::table('pasiens')->where('id', $pasienId)->value('no_rm'));
        $this->assertSame('REG-A-2612010003', DB::table('kunjungans')->where('id', $kunjId)->value('no_registrasi'));
        $this->assertSame('RSP-A-26120100009', DB::table('reseps')->value('no_resep'));
        $this->assertSame('INV-A-2612010001', DB::table('pembayarans')->value('no_invoice'));
        $this->assertSame($outlet->id, DB::table('kunjungans')->where('id', $kunjId)->value('outlet_id'));
        $this->assertSame(0, DB::table('pasiens')->whereNull('uuid')->count());

        // Pasien baru melanjutkan nomor lama
        $this->assertSame('A-000778', Pasien::nextNoRm());
        $this->assertNotNull($outlet->organisasi_id, 'Outlet lama masuk ke organisasi');
        $this->assertSame('Klinik Lama', $outlet->organisasi->nama);
    }
}
