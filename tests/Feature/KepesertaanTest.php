<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\RmeAkses;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DataKepesertaan;
use Tests\TestCase;

/** Menu Kepesertaan: form 4 tab, aturan NIK/bayi/WNA, asuransi, foto dokumen privat, master wilayah. */
class KepesertaanTest extends TestCase
{
    use RefreshDatabase;

    private Penjamin $umum;

    private Penjamin $bpjs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS', 'jenis' => 'bpjs']);
        Storage::fake('local');
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    /** @param array<string, mixed> $ganti */
    private function simpan(array $ganti = [], string $role = 'pendaftaran')
    {
        return $this->actingAs($this->user($role))->post('/pasien', DataKepesertaan::lengkap($this->umum, $ganti));
    }

    public function test_pasien_dengan_nama_dan_tanggal_lahir_sama_diperingatkan_sebelum_disimpan(): void
    {
        $lama = Pasien::create(['no_rm' => 'M00001-1', 'nama' => 'Siti Aminah', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1990-05-05', 'penjamin_id' => $this->umum->id]);
        $data = ['nama' => 'SITI AMINAH', 'tanggal_lahir' => '1990-05-05'];

        $this->simpan($data)->assertSessionHasErrors('pasien_mirip');
        $this->assertSame(1, Pasien::count());

        $this->getJson('/pasien/mirip?nama=siti+aminah&tanggal_lahir=1990-05-05')->assertOk()->assertJsonPath('0.no_rm', 'M00001-1');
        $this->getJson('/pasien/mirip?nama=siti+aminah&tanggal_lahir=1991-01-01')->assertOk()->assertExactJson([]);

        $lama->update(['tanggal_lahir' => null]);
        $this->getJson('/pasien/mirip?nama=siti+aminah&tanggal_lahir=1990-05-05')->assertJsonPath('0.no_rm', 'M00001-1');

        $this->simpan($data + ['bukan_pasien_sama' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, Pasien::count());
    }

    public function test_u1_peserta_baru_tersimpan_dari_pendaftaran_dan_kembali_dengan_peserta_terpilih(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pasien', DataKepesertaan::lengkap($this->umum, ['from' => 'pendaftaran', 'nama' => 'Siti Aminah']))
            ->assertSessionHasNoErrors();
        $p = Pasien::where('nama', 'Siti Aminah')->firstOrFail();
        $this->assertNotNull($p->kepesertaan_lengkap_at);
        $this->assertStringStartsWith('A-', $p->no_rm);
        $this->assertSame('Budi Kartika', $p->kontakDarurat->nama);
        $this->actingAs($this->user('pendaftaran'))->post('/pasien', DataKepesertaan::lengkap($this->umum, ['from' => 'pendaftaran', 'nama' => 'Lain']))
            ->assertRedirect(route('pendaftaran.index', ['pasien_id' => Pasien::where('nama', 'Lain')->value('id')]));
    }

    public function test_u2_isian_wajib_dicek_di_server(): void
    {
        $this->simpan(['alamat' => ''])->assertSessionHasErrors('alamat');
        $this->simpan(['kontak' => ['hp' => '']])->assertSessionHasErrors('kontak.hp');
        $this->simpan(['tanggal_lahir' => ''])->assertSessionHasErrors('tanggal_lahir');
    }

    public function test_u3_bayi_tanpa_nik_memakai_nik_ibu_dan_urutan_kelahiran(): void
    {
        $this->simpan(['nik' => '', 'nik_ibu' => '3215010101900002', 'urutan_kelahiran' => '0', 'nama' => 'Bayi Ny. Dewi'])->assertSessionHasNoErrors();
        $p = Pasien::where('nama', 'Bayi Ny. Dewi')->firstOrFail();
        $this->assertNull($p->nik);
        $this->assertSame('3215010101900002', $p->nik_ibu);
        $this->assertSame(0, $p->urutan_kelahiran);
    }

    public function test_u4_tanpa_nik_dan_nik_ibu_ditolak_e2_dan_urutan_kelahiran_wajib_e5(): void
    {
        $this->simpan(['nik' => ''])->assertSessionHasErrors(['nik' => 'Isi NIK. Untuk bayi/anak yang belum punya NIK, isi NIK Ibu.']);
        $this->simpan(['nik' => '', 'nik_ibu' => '3215010101900002'])->assertSessionHasErrors(['urutan_kelahiran' => 'Isi urutan kelahiran (0 bila tidak kembar).']);
    }

    public function test_u5_wna_tanpa_nik_dengan_paspor_tersimpan(): void
    {
        $this->simpan(['nik' => '', 'kewarganegaraan' => 'WNA', 'negara' => 'sgp', 'paspor' => 'sgp123456', 'nama' => 'John Tan'])->assertSessionHasNoErrors();
        $p = Pasien::where('nama', 'John Tan')->firstOrFail();
        $this->assertSame('SGP123456', $p->paspor);
        $this->assertSame('SGP', $p->negara);
        $this->assertSame('WNA', $p->kewarganegaraan);
    }

    public function test_u6_wna_tanpa_nik_dan_paspor_ditolak_e3_format_salah_e4(): void
    {
        $this->simpan(['nik' => '', 'kewarganegaraan' => 'WNA', 'negara' => 'SGP'])->assertSessionHasErrors(['paspor' => 'Pasien WNA tanpa NIK wajib mengisi No. Paspor/KITAS.']);
        $this->simpan(['nik' => '', 'kewarganegaraan' => 'WNA', 'negara' => 'SGP', 'paspor' => '123456'])
            ->assertSessionHasErrors(['paspor' => 'Format paspor: 3 huruf kode negara + nomor, contoh SGP123456.']);
    }

    public function test_wna_dengan_nik_memakai_jalur_nik_tanpa_paspor(): void
    {
        $this->simpan(['kewarganegaraan' => 'WNA', 'negara' => 'JPN', 'nama' => 'Taro'])->assertSessionHasNoErrors();
        $this->assertNull(Pasien::where('nama', 'Taro')->value('paspor'));
    }

    public function test_asuransi_utama_menjadi_penjamin_pasien_dan_e9_bila_tidak_valid(): void
    {
        $this->simpan(['nama' => 'Dua Asuransi', 'asuransi' => [1 => ['penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567890']], 'asuransi_utama' => 1])
            ->assertSessionHasNoErrors();
        $p = Pasien::where('nama', 'Dua Asuransi')->firstOrFail();
        $this->assertSame($this->bpjs->id, $p->penjamin_id);
        $this->assertSame('0001234567890', $p->no_kartu);
        $this->assertCount(2, $p->asuransis);
        $this->assertSame(1, $p->asuransis->where('utama', true)->count());

        $this->simpan(['asuransi_utama' => 5])->assertSessionHasErrors('asuransi_utama');
        $this->simpan(['asuransi' => [['penjamin_id' => $this->bpjs->id, 'no_kartu' => '123']]])->assertSessionHasErrors('asuransi.0.no_kartu');
    }

    public function test_u15_foto_dokumen_privat_butuh_login_dan_tercatat(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pasien', DataKepesertaan::lengkap($this->umum, [
            'nama' => 'Berfoto', 'dok_ktp' => UploadedFile::fake()->image('ktp.jpg', 200, 120),
        ]))->assertSessionHasNoErrors();
        $p = Pasien::where('nama', 'Berfoto')->firstOrFail();
        $dok = $p->dokumens()->where('jenis', 'ktp')->firstOrFail();
        Storage::disk('local')->assertExists($dok->path);
        $this->assertStringNotContainsString('public', $dok->path);

        auth()->logout();
        $this->get("/pasien/{$p->id}/dokumen/ktp")->assertRedirect('/login');
        $this->actingAs($this->user('dokter'))->get("/pasien/{$p->id}/dokumen/ktp")->assertOk();
        $this->assertTrue(RmeAkses::where('pasien_id', $p->id)->where('aksi', 'lihat_dokumen')->exists());
        $this->actingAs($this->user('kasir'))->get("/pasien/{$p->id}/dokumen/ktp")->assertForbidden();

        $this->actingAs($this->user('pendaftaran'))->put("/pasien/{$p->id}", DataKepesertaan::lengkap($this->umum, ['nama' => 'Berfoto', 'nik' => $p->nik, 'hapus_ktp' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $p->dokumens()->count());
        Storage::disk('local')->assertMissing($dok->path);
    }

    public function test_foto_bukan_gambar_atau_terlalu_besar_ditolak(): void
    {
        $this->simpan(['dok_kk' => UploadedFile::fake()->create('kk.pdf', 10, 'application/pdf')])->assertSessionHasErrors('dok_kk');
        $this->simpan(['dok_kk' => UploadedFile::fake()->image('kk.jpg')->size(config('kepesertaan.dokumen_maks_kb') + 1)])->assertSessionHasErrors('dok_kk');
    }

    public function test_kelurahan_dari_master_wilayah_dan_pencarian_min_3_huruf(): void
    {
        foreach ([['32', 'JAWA BARAT', 'provinsi', null], ['32.15', 'KAB. KARAWANG', 'kabupaten', '32'], ['32.15.01', 'PANGKALAN', 'kecamatan', '32.15'],
            ['32.15.01.2001', 'SUKAMERTA', 'kelurahan', '32.15.01']] as [$kode, $nama, $tingkat, $induk]) {
            Wilayah::create(['kode' => $kode, 'nama' => $nama, 'tingkat' => $tingkat, 'induk_kode' => $induk]);
        }
        $petugas = $this->user('pendaftaran');
        $this->actingAs($petugas)->getJson('/lookup/wilayah?q=su')->assertOk()->assertExactJson([]);
        $this->actingAs($petugas)->getJson('/lookup/wilayah?q=suka')->assertOk()
            ->assertJsonPath('0.kode', '32.15.01.2001')->assertJsonPath('0.label', 'SUKAMERTA, Kec. PANGKALAN, KAB. KARAWANG, Prov. JAWA BARAT');

        $this->simpan(['nama' => 'Warga', 'kelurahan_kode' => '32.15.01.2001'])->assertSessionHasNoErrors();
        $this->actingAs($petugas)->get('/pasien/'.Pasien::where('nama', 'Warga')->value('id').'/edit')->assertOk()->assertSee('SUKAMERTA, Kec. PANGKALAN', false);
        $this->simpan(['kelurahan_kode' => '99.99.99.9999'])->assertSessionHasErrors('kelurahan_kode');
    }

    public function test_impor_wilayah_dari_csv_idempoten(): void
    {
        $berkas = tempnam(sys_get_temp_dir(), 'wil');
        file_put_contents($berkas, "32,JAWA BARAT\n32.15,KAB. KARAWANG\n32.15.01,PANGKALAN\n32.15.01.2001,SUKAMERTA\nrusak,X\n");
        $this->artisan('wilayah:impor', ['file' => $berkas])->assertSuccessful();
        $this->artisan('wilayah:impor', ['file' => $berkas])->assertSuccessful();
        $this->assertSame(4, Wilayah::count());
        $this->assertSame('32.15.01', Wilayah::where('kode', '32.15.01.2001')->value('induk_kode'));
        $this->assertSame('kelurahan', Wilayah::where('kode', '32.15.01.2001')->value('tingkat'));
        unlink($berkas);
    }

    public function test_form_menampilkan_empat_tab_dan_menu_kepesertaan(): void
    {
        $petugas = $this->user('pendaftaran');
        $this->actingAs($petugas)->get('/pasien/create')->assertOk()
            ->assertSee('Identitas')->assertSee('Kontak Darurat')->assertSee('Kontak Pekerjaan')->assertSee('Asuransi')
            ->assertSee('Submit &amp; Print', false)->assertSee('Nama lengkap')->assertSee('Kewarganegaraan');
        $this->actingAs($petugas)->get('/dashboard')->assertSee('Kepesertaan');
    }

    public function test_hanya_outlet_aktif_yang_dipakai_untuk_kode_faskes_di_form(): void
    {
        Outlet::aktif()->update(['kode_faskes_bpjs' => '0000U000']);
        $this->actingAs($this->user('pendaftaran'))->get('/pasien/create')->assertOk()->assertSee('0000U000');
    }

    public function test_cari_ihs_per_nik_nik_ibu_dan_nama_lewat_simulasi_satusehat(): void
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.org_id' => '10000099']);
        $petugas = $this->user('pendaftaran');

        $r = $this->actingAs($petugas)->postJson('/lookup/ihs', ['mode' => 'nik', 'nik' => '3201010101900001'])->assertOk()->assertJsonPath('ok', true);
        $this->assertCount(1, $r->json('hasil'));
        $this->assertMatchesRegularExpression('/^P\d{11}$/', $r->json('hasil.0.ihs'));

        $this->actingAs($petugas)->postJson('/lookup/ihs', ['mode' => 'nik_ibu', 'nik_ibu' => '3201010101800002'])->assertJsonPath('ok', true)->assertJsonCount(1, 'hasil');
        $this->actingAs($petugas)->postJson('/lookup/ihs', ['mode' => 'nama', 'nama' => 'Rina Kartika', 'tanggal_lahir' => '1990-01-01', 'jenis_kelamin' => 'P'])
            ->assertJsonPath('ok', true)->assertJsonPath('hasil.0.nama', 'Rina Kartika');

        // E7: nama kurang dari 3 huruf, NIK bukan 16 digit, dan pasien yang tidak ada di SATUSEHAT
        $this->actingAs($petugas)->postJson('/lookup/ihs', ['mode' => 'nama', 'nama' => 'Ri', 'tanggal_lahir' => '1990-01-01', 'jenis_kelamin' => 'P'])
            ->assertJsonPath('ok', false)->assertJsonPath('pesan', 'Nama minimal 3 huruf untuk mencari IHS ID.');
        $this->actingAs($petugas)->postJson('/lookup/ihs', ['mode' => 'nik', 'nik' => '123'])->assertJsonPath('ok', false);
        $this->actingAs($petugas)->postJson('/lookup/ihs', ['mode' => 'nama', 'nama' => 'Tidak Ada', 'tanggal_lahir' => '1990-01-01', 'jenis_kelamin' => 'L'])
            ->assertJsonPath('ok', true)->assertJsonPath('pesan', 'Tidak ditemukan di SATUSEHAT.')->assertJsonCount(0, 'hasil');

        // Peran yang tidak berhak ditolak
        $this->actingAs($this->user('kasir'))->postJson('/lookup/ihs', ['mode' => 'nik', 'nik' => '3201010101900001'])->assertForbidden();
    }

    public function test_ihs_dari_form_disimpan_dan_tidak_terhapus_bila_kosong(): void
    {
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $petugas = $this->user('pendaftaran');
        $payload = DataKepesertaan::lengkap($umum, ['ihs_number' => 'P00000000123']);
        $this->actingAs($petugas)->post('/pasien', $payload)->assertSessionHasNoErrors();
        $p = Pasien::latest('id')->firstOrFail();
        $this->assertSame('P00000000123', $p->ihs_number);

        $this->actingAs($petugas)->put("/pasien/{$p->id}", DataKepesertaan::lengkap($umum, ['nik' => $p->nik, 'ihs_number' => '']))->assertSessionHasNoErrors();
        $this->assertSame('P00000000123', $p->fresh()->ihs_number, 'kolom kosong tidak menghapus IHS ID yang sudah ada');
    }
}
