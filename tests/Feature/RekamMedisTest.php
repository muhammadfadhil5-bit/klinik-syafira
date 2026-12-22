<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\RmeAkses;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\DataKepesertaan;
use Tests\TestCase;

class RekamMedisTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Pasien $pasien;

    private Icd10 $icd;

    private User $dr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nama' => 'Rina Kartika', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1975-05-05',
            'penjamin_id' => $this->umum->id, 'alergi' => 'Amoxicillin', 'riwayat_penyakit' => 'Hipertensi sejak 2020']);
        $this->icd = Icd10::create(['kode' => 'I10', 'nama' => 'Hipertensi esensial']);
        $this->dr = $this->user('dokter');
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function kunjunganSelesai(string $td = '150/95'): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ]);
        $k = Kunjungan::latest('id')->first();
        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", [
            'tekanan_darah' => $td, 'nadi' => 88, 'subjektif' => 'Pusing tengkuk', 'asesmen' => 'HT grade 1', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();
        $k->update(['status' => 'selesai']);

        return $k->fresh();
    }

    public function test_selesai_memfinalisasi_dan_mengunci_rekam_medis(): void
    {
        $k = $this->kunjunganSelesai();
        $pm = $k->pemeriksaan;
        $this->assertNotNull($pm->final_at);
        $this->assertSame($this->dr->id, $pm->final_by);
        $this->assertSame(64, strlen($pm->hash));
        $this->assertTrue($pm->utuh());

        // Kunjungan dikembalikan ke status diperiksa pun tetap tidak bisa diubah
        $k->update(['status' => 'diperiksa']);
        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", [
            'subjektif' => 'diubah', 'tindak_lanjut' => 'pulang', 'aksi' => 'simpan',
        ])->assertSessionHas('error');
        $this->assertSame('Pusing tengkuk', $pm->fresh()->subjektif);

        // Perubahan langsung di DB terdeteksi lewat hash
        DB::table('pemeriksaans')->where('id', $pm->id)->update(['asesmen' => 'dimanipulasi']);
        $this->assertFalse($pm->fresh()->utuh());
        $this->actingAs($this->dr)->get("/rekam-medis/{$k->id}")->assertOk()->assertSee('isi berubah setelah finalisasi');
    }

    public function test_draf_belum_final(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ]);
        $k = Kunjungan::latest('id')->first();
        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", ['subjektif' => 'Batuk', 'tindak_lanjut' => 'pulang', 'aksi' => 'simpan']);
        $this->assertNull($k->pemeriksaan->final_at);
        $this->actingAs($this->dr)->get("/rekam-medis/{$k->id}")->assertOk()->assertSee('DRAF');
    }

    public function test_addendum_hanya_dokter_dan_hanya_setelah_final(): void
    {
        $k = $this->kunjunganSelesai();

        $this->actingAs($this->user('perawat'))->post("/rekam-medis/{$k->id}/addendum", ['isi' => 'x', 'alasan' => 'y'])->assertForbidden();
        $this->actingAs($this->dr)->post("/rekam-medis/{$k->id}/addendum", ['isi' => ''])->assertSessionHasErrors(['isi', 'alasan']);

        $this->actingAs($this->dr)->post("/rekam-medis/{$k->id}/addendum", [
            'isi' => 'Hasil lab: kolesterol total 240 mg/dL', 'alasan' => 'Hasil lab menyusul',
        ])->assertRedirect();

        $pm = $k->pemeriksaan->fresh();
        $this->assertCount(1, $pm->addendums);
        $this->assertTrue($pm->utuh(), 'Addendum tidak mengubah isi asli');
        $this->actingAs($this->dr)->get("/rekam-medis/{$k->id}")->assertSee('kolesterol total 240');
        $this->assertDatabaseHas('rme_akses', ['kunjungan_id' => $k->id, 'aksi' => 'addendum']);
    }

    public function test_halaman_rme_pasien_dan_resume(): void
    {
        $this->travelTo(now()->subDays(30));
        $this->kunjunganSelesai('160/100');
        $this->travelBack();
        $this->kunjunganSelesai('140/90');

        $this->actingAs($this->dr)->get('/rekam-medis?q=Rina')->assertOk()->assertSee('Rina Kartika');

        $this->actingAs($this->dr)->get("/rekam-medis/pasien/{$this->pasien->id}")->assertOk()
            ->assertSee('Hipertensi esensial')
            ->assertSee('2×', false)
            ->assertSee('Amoxicillin')
            ->assertSee('Hipertensi sejak 2020')
            ->assertSee('140/90')
            ->assertSee('chartVital');

        $this->actingAs($this->dr)->get("/rekam-medis/pasien/{$this->pasien->id}/resume")->assertOk()
            ->assertSee('Resume Medis')->assertSee('Daftar masalah')->assertSee('160/100');

        $this->assertSame(1, RmeAkses::where('aksi', 'lihat')->count());
        $this->assertSame(1, RmeAkses::where('aksi', 'cetak')->count());
    }

    public function test_hak_akses_dan_jejak_audit(): void
    {
        $k = $this->kunjunganSelesai();

        foreach (['pendaftaran', 'kasir', 'apoteker'] as $role) {
            $u = $this->user($role);
            $this->actingAs($u)->get('/rekam-medis')->assertForbidden();
            $this->actingAs($u)->get("/rekam-medis/pasien/{$this->pasien->id}")->assertForbidden();
            $this->actingAs($u)->get("/rekam-medis/{$k->id}")->assertForbidden();
        }
        $this->assertSame(0, RmeAkses::count());

        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->get("/rekam-medis/pasien/{$this->pasien->id}")->assertOk()->assertDontSee('Jejak akses');

        $admin = $this->user('admin');
        $this->actingAs($admin)->get("/rekam-medis/pasien/{$this->pasien->id}")->assertOk()
            ->assertSee('Jejak akses')->assertSee($perawat->name);
    }

    public function test_info_medis_diisi_di_pemeriksaan_dan_tidak_ditimpa_pendaftaran(): void
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();
        $this->actingAs($this->user('pendaftaran'))->get('/pasien/create')->assertOk()->assertDontSee('Riwayat penyakit keluarga');
        $this->actingAs($this->dr)->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Info medis pasien');

        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'simpan', 'info_medis_form' => 1,
            'golongan_darah' => 'B', 'alergi' => 'Amoxicillin, udang', 'riwayat_penyakit' => 'DM tipe 2', 'riwayat_keluarga' => 'Ibu hipertensi',
        ])->assertSessionHasNoErrors();
        $pasien = $this->pasien->fresh();
        $this->assertSame('B', $pasien->golongan_darah);
        $this->assertSame('Ibu hipertensi', $pasien->riwayat_keluarga);

        // Edit identitas di pendaftaran tidak menghapus info medis
        $this->actingAs($this->user('pendaftaran'))->put("/pasien/{$this->pasien->id}", DataKepesertaan::lengkap($this->umum, [
            'nama' => 'Rina Kartika', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1975-05-05',
            'alergi' => '', 'riwayat_penyakit' => '',
        ]))->assertSessionHasNoErrors();
        $pasien = $this->pasien->fresh();
        $this->assertSame('Amoxicillin, udang', $pasien->alergi);
        $this->assertSame('DM tipe 2', $pasien->riwayat_penyakit);
    }

    public function test_nama_kepala_keluarga_di_pendaftaran(): void
    {
        $petugas = $this->user('pendaftaran');
        $this->actingAs($petugas)->get('/pasien/create')->assertOk()->assertSee('Nama kepala keluarga')
            ->assertSee('No. KK')->assertSee('Nama ayah');
        $data = DataKepesertaan::lengkap($this->umum, ['nama' => 'Rina Kartika', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1975-05-05']);

        $this->actingAs($petugas)->put("/pasien/{$this->pasien->id}", $data + ['nama_kepala_keluarga' => str_repeat('a', 101)])
            ->assertSessionHasErrors('nama_kepala_keluarga');
        $this->actingAs($petugas)->put("/pasien/{$this->pasien->id}", $data + ['nama_kepala_keluarga' => 'Budi Santoso'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Budi Santoso', $this->pasien->fresh()->nama_kepala_keluarga);
        $this->actingAs($petugas)->get("/pasien/{$this->pasien->id}")->assertSee('Budi Santoso');
    }
}
