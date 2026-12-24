<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Odontogram;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Setting;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\DataKepesertaan;
use Tests\TestCase;

class AlurPelayananTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Penjamin $bpjs;

    private Pasien $pasien;

    private Obat $obat;

    private int $icd;

    private int $tx;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put(['nama_klinik' => 'Klinik Uji', 'biaya_admin' => 5000]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS', 'jenis' => 'bpjs']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nama' => 'Pasien Uji', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $this->obat = Obat::create(['kode' => 'OB1', 'nama' => 'Paracetamol', 'satuan' => 'Tablet', 'harga_beli' => 300, 'harga_jual' => 500, 'stok' => 0]);
        $this->obat->mutasi(100, 'masuk', 'Stok awal');
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam'])->id;
        $this->tx = Tindakan::create(['kode' => 'T1', 'nama' => 'Nebulizer', 'tarif' => 60000])->id;
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function daftar(array $extra = []): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', $extra + [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'keluhan' => 'Demam',
        ])->assertRedirect('/pendaftaran');

        return Kunjungan::latest('id')->first();
    }

    public function test_login_butuh_captcha_benar(): void
    {
        $u = $this->user('admin');
        $this->get('/login');
        $jawaban = session('captcha_answer');

        $this->post('/login', ['login' => $u->username, 'password' => 'password', 'captcha' => $jawaban + 1])
            ->assertSessionHasErrors('captcha');
        $this->assertGuest();

        $this->get('/login');
        $this->post('/login', ['login' => $u->email, 'password' => 'password', 'captcha' => session('captcha_answer')])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
    }

    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        $u = $this->user('kasir');
        $u->update(['is_active' => false]);
        $this->get('/login');
        $this->post('/login', ['login' => $u->username, 'password' => 'password', 'captcha' => session('captcha_answer')])
            ->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_akun_yang_dinonaktifkan_saat_login_langsung_dikeluarkan(): void
    {
        $kasir = $this->user('kasir');
        $kasir->forceFill(['remember_token' => 'token-lama'])->save();
        $this->actingAs($kasir)->get('/kasir')->assertOk();

        $this->actingAs($this->user('admin'))->delete("/pengguna/{$kasir->id}")->assertSessionHas('success');
        $this->assertNull($kasir->fresh()->remember_token, 'Cookie "Ingat saya" dicabut');

        // Sesi kasir yang masih terbuka ditolak pada request berikutnya
        $this->actingAs($kasir->fresh())->get('/kasir')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_ganti_password_mencabut_cookie_ingat_saya(): void
    {
        $u = $this->user('kasir');
        $u->forceFill(['remember_token' => 'token-lama'])->save();

        $this->actingAs($u)->put('/profil', [
            'name' => $u->name, 'email' => $u->email,
            'current_password' => 'password', 'password' => 'passwordBaru123', 'password_confirmation' => 'passwordBaru123',
        ])->assertSessionHasNoErrors();

        $this->assertNull($u->fresh()->remember_token);
        // Perangkat yang mengganti password tetap login
        $this->actingAs($u->fresh())->get('/kasir')->assertOk();
    }

    public function test_sesi_di_perangkat_lain_berakhir_setelah_password_direset_admin(): void
    {
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->get('/kasir')->assertOk();   // sesi kasir menyimpan sidik password lama

        // Admin mereset password kasir (mis. akun dicurigai dibobol) — langsung di DB, sesi kasir tetap sama
        $kasir->forceFill(['password' => 'passwordReset123'])->save();

        $this->actingAs($kasir->fresh())->get('/kasir')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_alur_lengkap_daftar_periksa_bayar_serahkan_obat(): void
    {
        // 1. Pendaftaran -> nomor antrean berurutan per poli
        $k = $this->daftar();
        $this->assertSame(1, $k->no_antrian);
        $this->assertSame('menunggu', $k->status);
        $this->assertSame('A-001', $k->kode_antrian);

        // 2. Antrean dipanggil
        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->post("/antrean/{$this->poli->id}/panggil")->assertRedirect();
        $this->assertSame('dipanggil', $k->fresh()->status);

        // 3. Dokter menyelesaikan pemeriksaan
        $dokter = $this->user('dokter');
        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", [
            'tekanan_darah' => '120/80', 'suhu' => 38.2, 'subjektif' => 'Demam 2 hari', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd, 'jenis' => 'primer']],
            'tindakan' => [['tindakan_id' => $this->tx, 'qty' => 1]],
            'resep' => [['obat_id' => $this->obat->id, 'qty' => 10, 'aturan_pakai' => '3 x 1']],
            'aksi' => 'selesai',
        ])->assertRedirect('/pemeriksaan')->assertSessionHasNoErrors();
        $k->refresh();
        $this->assertSame('kasir', $k->status);
        $this->assertSame(1, $k->diagnosas()->count());
        $this->assertSame(10, $k->resep->items->first()->qty);
        $this->assertSame(100, $this->obat->fresh()->stok, 'Stok belum boleh berkurang sebelum obat diserahkan');

        // 4. Farmasi belum boleh menyerahkan sebelum bayar
        $apoteker = $this->user('apoteker');
        $this->actingAs($apoteker)->patch("/farmasi/{$k->resep->id}/serahkan")->assertSessionHas('error');
        $this->assertSame(100, $this->obat->fresh()->stok);

        // 5. Kasir: 50.000 konsul + 60.000 tindakan + 5.000 obat + 5.000 admin = 120.000
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 100000])->assertSessionHasErrors('bayar');
        $this->actingAs($kasir)->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 150000])->assertRedirect();
        $p = $k->fresh()->pembayaran;
        $this->assertEquals(120000, $p->total);
        $this->assertEquals(30000, $p->kembali);
        $this->assertSame('farmasi', $k->fresh()->status);

        // Tidak boleh bayar dua kali: kiriman ulang diarahkan ke kwitansi yang sudah ada
        $this->actingAs($kasir)->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 150000])
            ->assertRedirect("/kasir/invoice/{$p->id}")->assertSessionHas('info');
        $this->assertSame(1, $k->pembayaran()->count());
        $this->actingAs($kasir)->get("/kasir/invoice/{$p->id}")->assertOk();

        // 6. Serahkan obat -> stok berkurang + kartu stok tercatat, kunjungan selesai
        $this->actingAs($apoteker)->patch("/farmasi/{$k->resep->id}/serahkan")->assertRedirect('/farmasi');
        $this->assertSame(90, $this->obat->fresh()->stok);
        $this->assertSame('selesai', $k->fresh()->status);
        $this->assertDatabaseHas('obat_mutasis', ['obat_id' => $this->obat->id, 'jenis' => 'keluar', 'qty' => -10, 'stok_akhir' => 90]);

        // 7. Pemeriksaan terkunci setelah dibayar
        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'aksi' => 'simpan'])->assertSessionHas('error');
    }

    public function test_penjamin_bpjs_ditanggung_penuh(): void
    {
        $k = $this->daftar(['penjamin_id' => $this->bpjs->id]);
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd, 'jenis' => 'primer']], 'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'ditanggung_penjamin' => 55000])->assertSessionHasNoErrors()->assertRedirect();
        $p = $k->fresh()->pembayaran;
        $this->assertEquals(55000, $p->total);
        $this->assertEquals(55000, $p->ditanggung_penjamin);
        $this->assertSame('penjamin', $p->metode);
        $this->assertSame('selesai', $k->fresh()->status, 'Tanpa resep langsung selesai');
    }

    public function test_tidak_bisa_selesai_tanpa_diagnosa_dan_stok_kurang_ditolak(): void
    {
        $k = $this->daftar();
        $dokter = $this->user('dokter');

        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'aksi' => 'selesai'])
            ->assertSessionHasErrors('diagnosa');

        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd, 'jenis' => 'primer']],
            'resep' => [['obat_id' => $this->obat->id, 'qty' => 500]], 'aksi' => 'selesai',
        ])->assertSessionHasErrors('resep');

        $this->assertNotSame('kasir', $k->fresh()->status);
    }

    public function test_pendaftaran_ganda_ditolak_dan_nomor_antrean_bertambah(): void
    {
        $this->daftar();
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasErrors('pasien_id');

        $p2 = Pasien::create(['no_rm' => '000002', 'nama' => 'Pasien Dua', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '2000-01-01', 'penjamin_id' => $this->umum->id]);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $p2->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ]);
        $this->assertSame(2, Kunjungan::latest('id')->first()->no_antrian);
    }

    public function test_pasien_baru_dapat_no_rm_otomatis(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pasien', DataKepesertaan::lengkap($this->umum, [
            'nama' => 'Baru Sekali', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1995-05-05', 'nik' => '3201234567890123',
        ]))->assertRedirect();
        $this->assertSame('A-000001', Pasien::where('nama', 'Baru Sekali')->value('no_rm'), 'Nomor RM per outlet; pasien uji lama tanpa awalan tidak dihitung');

        $this->post('/pasien', DataKepesertaan::lengkap($this->umum, ['nama' => 'X', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1995-05-05', 'nik' => '3201234567890123']))
            ->assertSessionHasErrors('nik');
    }

    public function test_stok_opname_dan_stok_tidak_boleh_minus(): void
    {
        $apoteker = $this->user('apoteker');
        $this->actingAs($apoteker)->post("/obat/{$this->obat->id}/mutasi", ['jenis' => 'koreksi', 'qty' => 80, 'keterangan' => 'Opname'])->assertSessionHas('success');
        $this->assertSame(80, $this->obat->fresh()->stok);

        $this->actingAs($apoteker)->post("/obat/{$this->obat->id}/mutasi", ['jenis' => 'keluar', 'qty' => 999, 'keterangan' => 'Rusak'])->assertSessionHas('error');
        $this->assertSame(80, $this->obat->fresh()->stok);
    }

    public function test_hak_akses_per_peran(): void
    {
        $this->actingAs($this->user('kasir'))->get('/pemeriksaan')->assertForbidden();
        $this->actingAs($this->user('apoteker'))->get('/kasir')->assertForbidden();
        $this->actingAs($this->user('pendaftaran'))->get('/master/poli')->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/master/poli')->assertOk();
        $this->actingAs($this->user('dokter'))->get('/pemeriksaan')->assertOk();
    }

    public function test_form_poli_baru_hanya_mencentang_aktif(): void
    {
        // Penanda unit khusus yang tercentang otomatis membuat poli baru hilang dari pilihan "Poli tujuan" di pendaftaran
        $this->actingAs($this->user('admin'))->get('/master/poli')->assertOk()
            ->assertSee('\\u0022is_active\\u0022:true', false)
            ->assertSee('\\u0022odontogram\\u0022:false', false)
            ->assertSee('\\u0022imunisasi\\u0022:false', false);
    }

    public function test_layar_antrean_menyamarkan_nama_pasien(): void
    {
        $k = $this->daftar();
        $k->update(['status' => 'dipanggil', 'dipanggil_at' => now()]);
        $this->actingAs($this->user('perawat'))->getJson('/antrean/layar/data')
            ->assertOk()->assertJsonPath('polis.0.current', 'A-001')->assertJsonPath('polis.0.current_nama', 'Pasien U.');
    }

    public function test_odontogram_poli_gigi_disimpan_dibersihkan_dan_dilanjutkan(): void
    {
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi', 'gigi']]);
        $gigi = Poli::create(['kode' => 'B', 'nama' => 'Poli Gigi', 'odontogram' => true]);
        $drg = Dokter::create(['poli_id' => $gigi->id, 'nama' => 'drg. Uji', 'tarif_konsul' => 75000]);
        $daftarGigi = function () use ($gigi, $drg) {
            $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
                'pasien_id' => $this->pasien->id, 'poli_id' => $gigi->id, 'dokter_id' => $drg->id, 'penjamin_id' => $this->umum->id,
            ]);

            return Kunjungan::latest('id')->first();
        };

        $k = $daftarGigi();
        $dokter = $this->user('dokter');
        $this->actingAs($dokter)->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Odontogram');

        $input = [
            '16' => ['s' => ['O' => 'car', 'M' => 'cof', 'X' => 'car']],   // X permukaan tidak valid
            '36' => ['k' => 'rct', 's' => ['O' => 'amf']],
            '48' => ['k' => 'mis'],
            '99' => ['k' => 'mis'],                                         // nomor gigi tidak valid
            '55' => ['s' => ['D' => 'car']],                                // gigi sulung
            '11' => ['k' => 'tidakada'],                                    // kondisi tidak valid -> dibuang
        ];
        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd, 'jenis' => 'primer']],
            'odontogram' => json_encode($input), 'catatan_odontogram' => 'Kalkulus +', 'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();

        $o = $k->fresh()->odontogram;
        $this->assertNotNull($o);
        $this->assertSame([16, 36, 48, 55], array_keys($o->data));
        $this->assertSame(['O' => 'car', 'M' => 'cof'], $o->data[16]['s']);
        $this->assertSame('Kalkulus +', $o->catatan);

        // DMF-T: 16 karies (D), 36 tambal+PSA (F), 48 hilang (M); def-t: 55 karies (d)
        $dmf = Odontogram::dmf($o->data);
        $this->assertSame([1, 1, 1, 3, 1], [$dmf['D'], $dmf['M'], $dmf['F'], $dmf['DMF'], $dmf['d']]);

        // Rekam medis menampilkan odontogram
        $this->actingAs($dokter)->get("/rekam-medis/{$k->id}")->assertOk()->assertSee('Karies (O)', false);

        // Kunjungan gigi berikutnya memuat odontogram sebelumnya
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'qris']);
        $k2 = $daftarGigi();
        $this->actingAs($dokter)->get("/pemeriksaan/{$k2->id}")->assertOk()->assertSee('Dilanjutkan dari kunjungan');

        // Poli non-gigi tidak menyimpan odontogram
        $k3 = $this->daftar();
        $this->actingAs($dokter)->put("/pemeriksaan/{$k3->id}", ['tindak_lanjut' => 'pulang', 'odontogram' => json_encode($input), 'aksi' => 'simpan']);
        $this->assertNull($k3->fresh()->odontogram);
        $this->actingAs($dokter)->get("/pemeriksaan/{$k3->id}")->assertDontSee('Kondisi permukaan');
    }
}
