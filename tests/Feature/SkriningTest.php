<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SkriningTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->petugas = User::create(['name' => 'Loket', 'username' => 'loket', 'email' => 'loket@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
    }

    private function pasien(string $tanggalLahir, string $jk = 'L'): Pasien
    {
        return Pasien::create(['no_rm' => 'A-'.uniqid(), 'nik' => '3201000000000123', 'nama' => 'Pasien '.$tanggalLahir, 'jenis_kelamin' => $jk,
            'tanggal_lahir' => $tanggalLahir, 'penjamin_id' => $this->umum->id]);
    }

    /** @param  array<string, mixed>  $skrining */
    private function daftar(Pasien $pasien, array $skrining): TestResponse
    {
        return $this->actingAs($this->petugas)->post('/pendaftaran', [
            'pasien_id' => $pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ] + $skrining);
    }

    public function test_pendaftaran_ditolak_bila_skrining_visual_belum_dipilih(): void
    {
        $pasien = $this->pasien('1990-01-01');
        $this->daftar($pasien, ['skrining_visual' => null])->assertSessionHasErrors('skrining_visual');
        $this->daftar($pasien, ['skrining_visual' => '4'])->assertSessionHasErrors('skrining_visual');
        $this->assertSame(0, Kunjungan::count());
    }

    public function test_form_pendaftaran_menampilkan_tiga_pilihan_skrining_visual(): void
    {
        $this->actingAs($this->petugas)->get('/pendaftaran?pasien_id='.$this->pasien('1990-01-01')->id)->assertOk()
            ->assertSee('Pilih Skrining Visual Pasien')
            ->assertSee('Pasien stabil')
            ->assertSee('korban tindak kekerasan dan pasien percobaan bunuh diri')
            ->assertSee('Pasien kegawatdaruratan')
            ->assertDontSee('Morse Fall Scale');
    }

    public function test_pasien_stabil_tanpa_penanda(): void
    {
        $this->daftar($this->pasien('1990-01-01'), ['skrining_visual' => '1'])->assertSessionHasNoErrors()->assertSessionMissing('warning');

        $s = Kunjungan::latest('id')->firstOrFail()->skrining;
        $this->assertSame(1, $s->visual);
        $this->assertFalse($s->gawat());
        $this->assertFalse($s->punyaRincian());
        $this->assertSame([], $s->penanda());
    }

    public function test_pasien_prioritas_diberi_penanda_di_semua_layar(): void
    {
        $this->daftar($this->pasien('1950-01-01'), ['skrining_visual' => '2'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn ($pesan) => str_contains($pesan, 'prioritas'));

        $s = Kunjungan::latest('id')->firstOrFail()->skrining;
        $this->assertSame([['Prioritas', 'violet']], $s->penanda());

        $this->actingAs($this->petugas)->get('/antrean')->assertSee('Prioritas');
        $perawat = User::create(['name' => 'Perawat', 'username' => 'perawat', 'email' => 'p@t.test', 'password' => 'password', 'role' => 'perawat']);
        $this->actingAs($perawat)->get('/pemeriksaan/'.$s->kunjungan_id)->assertOk()
            ->assertSee('Skrining visual')->assertSee('pasien dialisis');
    }

    public function test_gawat_darurat_memberi_peringatan_tanpa_mengubah_urutan_antrean(): void
    {
        $this->daftar($this->pasien('1990-01-01'), ['skrining_visual' => '1'])->assertSessionHasNoErrors();
        $this->daftar($this->pasien('1985-01-01'), ['skrining_visual' => '3'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn ($pesan) => str_contains($pesan, 'GAWAT DARURAT'));

        $gawat = Kunjungan::latest('id')->firstOrFail();
        $this->assertTrue($gawat->skrining->gawat());
        $this->assertSame(2, $gawat->no_antrian, 'Nomor antrean tetap berurutan');
        $this->actingAs($this->petugas)->get('/pendaftaran')->assertSee('GAWAT DARURAT');

        // Panggil berikutnya tetap mengikuti nomor urut
        $this->actingAs($this->petugas)->post("/antrean/{$this->poli->id}/panggil")->assertRedirect();
        $this->assertSame('dipanggil', Kunjungan::where('no_antrian', 1)->first()->status);
        $this->assertSame('menunggu', $gawat->fresh()->status);
    }

    public function test_skrining_visual_tidak_mengirim_resource_skrining_ke_satusehat(): void
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        $this->daftar($this->pasien('1980-01-01'), ['skrining_visual' => '1'])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();

        $icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
        $dokter = User::create(['name' => 'dr', 'username' => 'dr', 'email' => 'dr@t.test', 'password' => 'password', 'role' => 'dokter']);
        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai',
        ])->assertSessionHasNoErrors();

        $k->refresh();
        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertArrayNotHasKey('skrining', $k->ss_resources);
    }
}
