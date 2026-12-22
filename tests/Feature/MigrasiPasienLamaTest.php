<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\RmeAkses;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\DataKepesertaan;
use Tests\TestCase;

/** Migrasi pasien aplikasi lama. Database lama ditiru dengan SQLite di memori. */
class MigrasiPasienLamaTest extends TestCase
{
    use RefreshDatabase;

    private Penjamin $umum;

    private Penjamin $bpjs;

    protected function setUp(): void
    {
        parent::setUp();
        // Laporan migrasi ditulis ke folder sementara agar laporan asli di storage tidak tersentuh
        $this->app->useStoragePath(sys_get_temp_dir().'/klinik-uji-'.uniqid());
        config(['database.connections.arsip' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('arsip');
        foreach ([
            'pasien' => 'no_medrec,no_pasien,nama_pasien,nama_kk,jenkel,tmp_lahir,tgl_lahir,goldar,telp,alamat,desa,kec,kab,tgl_daftar',
            'kk' => 'no_medrec,nama_kk,alamat,desa,kec,kab', 'kartu' => 'id_kartu,nama_kartu', 'status_pasien' => 'no_medrec,no_pasien,id_kartu,no_kartu,ket',
            'dokter' => 'no_dokter,nama_dokter', 'obat' => 'kd_obat,nama_obat', 'diagnosa' => 'kd_diagnosa,nama_diagnosa',
            'tindakan' => 'kd_tindakan,nama_tindakan', 'lab' => 'kd_lab,nama_lab', 'elektro' => 'kd_elektro,nama_elektro',
            'rawat_jalan' => 'no_daftar_jalan,no_medrec,no_dokter,tgl_masuk', 'rawat_inap' => 'no_daftar_inap,no_medrec,no_dokter,tgl_masuk',
            'rawat_lab' => 'no_daftar_lab,no_medrec,no_dokter,tgl_masuk', 'rawat_nebu' => 'no_daftar_nebu,no_medrec,no_dokter,tgl_masuk',
            'penggunaan_diagnosa' => 'no_daftar,no_medrec,tgl_masuk,kd_diagnosa,no_dokter,ket',
            'penggunaan_obat' => 'no_daftar,no_medrec,tgl_masuk,kd_obat,jml_obat,no_dokter,ket',
            'penggunaan_tindakan' => 'no_daftar,no_medrec,tgl_masuk,kd_tindakan,jml_tindakan,no_dokter,ket',
            'penggunaan_lab' => 'no_daftar,no_medrec,tgl_masuk,kd_lab,jml_lab,no_dokter,ket',
            'penggunaan_elektro' => 'no_daftar,no_medrec,tgl_masuk,kd_elektro,jml_elektro,no_dokter,ket',
        ] as $tabel => $kolom) {
            DB::connection('arsip')->statement("create table {$tabel} ({$kolom})");
        }
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS', 'jenis' => 'bpjs']);
        config(['migrasi_pasien.umum' => $this->umum->id, 'migrasi_pasien.kartu' => [12 => $this->bpjs->id, 13 => $this->umum->id]]);
        $this->lama('kartu', ['id_kartu' => 12, 'nama_kartu' => 'BPJS Umum']);
        $this->lama('kartu', ['id_kartu' => 13, 'nama_kartu' => 'Poli Umum']);
    }

    private function lama(string $tabel, array $baris): void
    {
        DB::connection('arsip')->table($tabel)->insert($baris);
    }

    private function pasienLama(string $rm, array $isi = []): void
    {
        $this->lama('pasien', $isi + ['no_medrec' => $rm, 'no_pasien' => 'K1', 'nama_pasien' => 'Siti '.$rm, 'nama_kk' => '', 'jenkel' => 'P',
            'tmp_lahir' => 'Karawang', 'tgl_lahir' => '1980-05-02', 'goldar' => '-', 'telp' => '0', 'alamat' => '', 'desa' => '', 'kec' => '', 'kab' => '', 'tgl_daftar' => '2018-01-02']);
    }

    private function pertanyaan(int $baru): string
    {
        $outlet = Outlet::aktif();

        return "Outlet tujuan: {$outlet->kode} — {$outlet->nama}. Akan menyimpan {$baru} pasien baru. Lanjutkan?";
    }

    /** Mode simpan bertanya dulu; $baru = jumlah pasien baru yang diharapkan di pertanyaan. */
    private function migrasi(array $opsi = [], int $baru = 0): void
    {
        $perintah = $this->artisan('migrasi:pasien-lama', $opsi + ['--outlet' => Outlet::aktif()->kode]);
        if ($baru > 0 && ! isset($opsi['--dry-run'])) {
            $perintah->expectsConfirmation($this->pertanyaan($baru), 'yes');
        }
        $perintah->assertSuccessful();
    }

    /** Isi file laporan terbaru berdasarkan awalan nama (ditolak, berbeda, ringkasan). */
    private function laporan(string $awalan): string
    {
        $file = collect(File::glob(storage_path("app/migrasi/{$awalan}_*")))->sort()->last();

        return $file ? File::get($file) : '';
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    public function test_dry_run_tidak_menulis_lalu_migrasi_dan_jalankan_ulang(): void
    {
        $this->pasienLama('001', ['tgl_lahir' => '1940-01-00', 'tmp_lahir' => '12-03']);
        $this->pasienLama('002', ['nama_pasien' => 'A']);
        $this->pasienLama('002', ['nama_pasien' => 'B']); // nomor ganda: keduanya masuk
        $this->pasienLama('003', ['jenkel' => '']);
        $this->lama('kk', ['no_medrec' => 'K1', 'nama_kk' => 'Pak Ujang', 'alamat' => 'Jl. A', 'desa' => 'Suka', 'kec' => '-', 'kab' => 'Karawang']);
        $this->lama('status_pasien', ['no_medrec' => '001', 'no_pasien' => 'K1', 'id_kartu' => 13, 'no_kartu' => '', 'ket' => 'aktif']);
        $this->lama('status_pasien', ['no_medrec' => '001', 'no_pasien' => 'K1', 'id_kartu' => 12, 'no_kartu' => '0001112223334', 'ket' => 'aktif']);

        $this->migrasi(['--dry-run' => true]);
        $this->assertSame(0, Pasien::count());

        $this->migrasi([], 3);
        $this->migrasi();
        $this->assertSame(3, Pasien::count());
        $p = Pasien::where('no_rm_lama', '001')->firstOrFail();
        $this->assertNull($p->tanggal_lahir);
        $this->assertNull($p->tempat_lahir);
        $this->assertNull($p->no_kk);
        $this->assertSame('K1', $p->no_keluarga_lama);
        $this->assertSame('Pak Ujang', $p->nama_kepala_keluarga);
        $this->assertSame('Jl. A, Ds. Suka, Kab. Karawang', $p->alamat);
        $this->assertSame($this->bpjs->id, $p->penjamin_id);
        $this->assertSame('2018-01-02', $p->created_at->toDateString());
        $this->assertTrue($p->perluDilengkapi());
        $this->assertEqualsCanonicalizing(['001', '002', '002/2'], Pasien::pluck('no_rm')->all());
        $this->assertStringContainsString('"003","jenis kelamin kosong"', File::get(File::glob(storage_path('app/migrasi/ditolak_*.csv'))[0]));
    }

    public function test_berhenti_bila_kartu_belum_dipetakan_atau_tanpa_outlet(): void
    {
        $this->pasienLama('001');
        $this->lama('status_pasien', ['no_medrec' => '001', 'no_pasien' => 'K1', 'id_kartu' => 12, 'no_kartu' => '', 'ket' => 'aktif']);
        config(['migrasi_pasien.kartu' => [13 => $this->umum->id]]);
        $this->artisan('migrasi:pasien-lama', ['--outlet' => Outlet::aktif()->kode])->expectsOutputToContain('Kartu id 12 belum dipetakan')->assertFailed();
        $this->artisan('migrasi:pasien-lama')->expectsOutputToContain('Pilih outlet tujuan')->assertFailed();
        $this->assertSame(0, Pasien::count());
    }

    public function test_pasien_lama_wajib_dilengkapi_sebelum_rawat_jalan_dan_tab_arsip(): void
    {
        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->pasienLama('007', ['tgl_lahir' => '0000-00-00']);
        $this->lama('rawat_jalan', ['no_daftar_jalan' => '1', 'no_medrec' => '007', 'no_dokter' => 'D1', 'tgl_masuk' => '2019-03-04']);
        $this->lama('obat', ['kd_obat' => 'O1', 'nama_obat' => 'Amox Lama']);
        $this->lama('penggunaan_obat', ['no_daftar' => '1', 'no_medrec' => '007', 'tgl_masuk' => '2019-03-04', 'kd_obat' => 'O1', 'jml_obat' => '10', 'no_dokter' => 'D1', 'ket' => 'Jalan']);
        $this->migrasi([], 1);
        $p = Pasien::firstOrFail();
        $data = ['pasien_id' => $p->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $this->umum->id];
        $loket = $this->user('pendaftaran');

        $this->actingAs($loket)->post('/pendaftaran', $data)->assertSessionHasErrors('pasien_id');
        $this->actingAs($loket)->get('/lookup/pasien?q=007')->assertOk()->assertJsonFragment(['perlu_dilengkapi' => true]);
        $this->actingAs($loket)->get("/pasien/{$p->id}")->assertOk()->assertSee('perlu dilengkapi');
        $this->actingAs($loket)->get('/pendaftaran?pasien_id='.$p->id)->assertOk();

        // Antrean dari Mobile JKN masuk tanpa lewat loket: ditandai supaya petugas melengkapi
        \App\Models\Kunjungan::daftarkan($data + ['sumber' => 'mobile_jkn'], today());
        $this->actingAs($loket)->get('/antrean')->assertOk()->assertSee('perlu dilengkapi');
        $this->actingAs($loket)->get('/pendaftaran')->assertOk()->assertSee('perlu dilengkapi');
        \App\Models\Kunjungan::query()->delete();

        // Pasien hasil penggabungan: dicari lewat kedua nomor, riwayat keduanya tampil, dan tidak dimigrasi lagi
        $this->pasienLama('008');
        $this->lama('rawat_jalan', ['no_daftar_jalan' => '2', 'no_medrec' => '008', 'no_dokter' => 'D1', 'tgl_masuk' => '2020-07-08']);
        $p->update(['no_rm_lama' => '007,008', 'no_keluarga_lama' => 'K1']);
        $this->migrasi();
        $this->assertSame(1, Pasien::count());
        $this->assertSame(1, Pasien::cari('008')->count());
        $this->assertCount(2, app(\App\Services\ArsipLama::class)->riwayat($p->fresh()));

        $dr = $this->user('dokter');
        $this->actingAs($dr)->get("/rekam-medis/pasien/{$p->id}?tab=arsip")->assertOk()->assertSee('Amox Lama')->assertSee('Tidak diketahui');
        $this->assertTrue(RmeAkses::where('aksi', 'lihat_arsip')->exists());
        config(['database.connections.arsip.database' => null]);
        $this->actingAs($dr)->get("/rekam-medis/pasien/{$p->id}?tab=arsip")->assertOk()->assertSee('Arsip tidak tersedia di server ini');

        // Form pasien tetap mewajibkan tanggal lahir
        $form = DataKepesertaan::lengkap($this->umum, ['nama' => $p->nama, 'jenis_kelamin' => 'P', 'nik' => '3201000000000123', 'tanggal_lahir' => '']);
        $this->actingAs($loket)->put("/pasien/{$p->id}", $form)->assertSessionHasErrors('tanggal_lahir');
        $this->actingAs($loket)->put("/pasien/{$p->id}", array_replace($form, ['tanggal_lahir' => '1980-05-02']))->assertSessionHasNoErrors();
        $this->assertFalse($p->fresh()->perluDilengkapi());
        $this->actingAs($loket)->post('/pendaftaran', $data)->assertSessionHasNoErrors();
    }

    public function test_u4_nomor_rm_lama_yang_nomor_keluarganya_berubah_ditolak_bukan_dimasukkan_dengan_akhiran(): void
    {
        $this->pasienLama('A00001-1', ['no_pasien' => 'Y']);
        Pasien::create(['no_rm' => 'A00001-1', 'no_rm_lama' => 'A00001-1', 'no_keluarga_lama' => 'X', 'sumber_data' => 'migrasi',
            'nama' => 'Sudah Ada', 'jenis_kelamin' => 'P', 'penjamin_id' => $this->umum->id, 'outlet_id' => Outlet::aktif()->id]);

        $this->migrasi();
        $this->assertSame(1, Pasien::count());
        $this->assertStringContainsString('"A00001-1","nomor RM lama sudah ada dengan nomor keluarga berbeda"', $this->laporan('ditolak'));
    }

    public function test_u5_nomor_ganda_di_dump_yang_belum_pernah_dimigrasi_masuk_dua_dua(): void
    {
        $this->pasienLama('A00002-1', ['nama_pasien' => 'Satu']);
        $this->pasienLama('A00002-1', ['nama_pasien' => 'Dua']);

        $this->migrasi([], 2);
        $this->assertEqualsCanonicalizing(['A00002-1', 'A00002-1/2'], Pasien::pluck('no_rm')->all());
        $this->assertStringNotContainsString('nomor keluarga berbeda', $this->laporan('ditolak'));
    }

    public function test_u6_pasien_yang_sudah_ada_tidak_ditimpa_dan_perbedaan_dilaporkan_tanpa_nilai(): void
    {
        $this->pasienLama('A00005-1', ['nama_pasien' => 'Siti Lama', 'telp' => '081200000001']);
        $this->migrasi([], 1);
        Pasien::where('no_rm_lama', 'A00005-1')->update(['nik' => '3201000000009999', 'telepon' => '081300000002']);
        $sebelum = Pasien::where('no_rm_lama', 'A00005-1')->firstOrFail()->only(['nama', 'telepon', 'nik']);

        $this->migrasi();
        $this->assertSame($sebelum, Pasien::where('no_rm_lama', 'A00005-1')->firstOrFail()->only(['nama', 'telepon', 'nik']));
        $berbeda = $this->laporan('berbeda');
        $this->assertStringContainsString('"A00005-1","telepon"', $berbeda);
        $this->assertStringNotContainsString('0813', $berbeda);
        $this->assertStringNotContainsString('0812', $berbeda);
        $this->assertStringNotContainsString('Siti', $berbeda);
        $this->assertStringContainsString('"berbeda": 1', $this->laporan('ringkasan'));
    }

    public function test_u7_jawaban_tidak_pada_konfirmasi_tidak_menyimpan_apa_pun(): void
    {
        $this->pasienLama('A00006-1');

        $this->artisan('migrasi:pasien-lama', ['--outlet' => Outlet::aktif()->kode])
            ->expectsConfirmation($this->pertanyaan(1), 'no')
            ->expectsOutputToContain('Dibatalkan. Tidak ada yang disimpan.')
            ->assertSuccessful();
        $this->assertSame(0, Pasien::count());
    }

    public function test_u8_dry_run_tidak_bertanya(): void
    {
        $this->pasienLama('A00007-1');

        $this->artisan('migrasi:pasien-lama', ['--outlet' => Outlet::aktif()->kode, '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, Pasien::count());
    }

    public function test_u9_pasien_gabungan_dilewati_bukan_ditolak(): void
    {
        $this->pasienLama('A00003-1', ['no_pasien' => 'Z']);
        $this->pasienLama('A00004-1', ['no_pasien' => 'Z']);
        Pasien::create(['no_rm' => 'A00003-1', 'no_rm_lama' => 'A00003-1,A00004-1', 'no_keluarga_lama' => 'Z', 'sumber_data' => 'migrasi',
            'nama' => 'Gabungan', 'jenis_kelamin' => 'P', 'penjamin_id' => $this->umum->id, 'outlet_id' => Outlet::aktif()->id]);

        $this->migrasi();
        $this->assertSame(1, Pasien::count());
        $this->assertStringNotContainsString('A0000', $this->laporan('ditolak'));
        $this->assertStringContainsString('"dilewati": 2', $this->laporan('ringkasan'));
        $this->assertStringContainsString('"berbeda": 0', $this->laporan('ringkasan'));
    }
}
