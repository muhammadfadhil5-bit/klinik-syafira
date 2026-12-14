<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\PasienAlergi;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlergiTest extends TestCase
{
    use RefreshDatabase;

    private Pasien $pasien;

    private Poli $poli;

    private Dokter $dokter;

    private User $dr;

    private Penjamin $umum;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nik' => '3201000000000123', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $this->umum->id]);
        $this->dr = User::create(['name' => 'dr', 'username' => 'dr', 'email' => 'dr@t.test', 'password' => 'password', 'role' => 'dokter']);
    }

    private function tambah(string $kategori, string $kode, string $nama = 'x')
    {
        return $this->actingAs($this->dr)->post("/pasien/{$this->pasien->id}/alergi", compact('kategori', 'kode', 'nama'));
    }

    private function kunjungan(): Kunjungan
    {
        $u = User::create(['name' => 'l', 'username' => 'l'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
        $this->actingAs($u)->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id]);
        $k = Kunjungan::latest('id')->first();
        $icd = Icd10::firstOrCreate(['kode' => 'I10'], ['nama' => 'Hipertensi']);
        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']]])
            ->assertSessionHasNoErrors();
        $k->update(['status' => 'selesai']);

        return $k->fresh();
    }

    public function test_cari_alergen_dari_snomed_dan_kfa(): void
    {
        $this->actingAs($this->dr)->getJson('/lookup/alergi?kategori=food&q=shrimp')->assertOk()->assertJsonFragment(['kode' => '278840001', 'nama' => 'Shrimp']);
        $this->actingAs($this->dr)->getJson('/lookup/alergi?kategori=medication&q=amox')->assertOk()->assertJsonFragment(['kode' => '91000237', 'nama' => 'Amoxicillin']);
    }

    public function test_simpan_validasi_tampil_dan_hapus(): void
    {
        $this->tambah('food', '278840001', 'nama palsu')->assertSessionHasNoErrors();
        $a = PasienAlergi::firstOrFail();
        $this->assertSame(['snomed', 'Shrimp'], [$a->sistem, $a->nama], 'Nama diambil dari daftar resmi');
        $this->actingAs($this->dr)->get("/pasien/{$this->pasien->id}")->assertOk()->assertSee('Shrimp');

        $this->tambah('food', '278840001')->assertSessionHasErrors('kode');
        $this->tambah('food', '999')->assertSessionHasErrors('kode');
        $this->tambah('medication', '278840001')->assertSessionHasErrors('kode');

        $this->actingAs($this->dr)->delete("/pasien/{$this->pasien->id}/alergi/{$a->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, PasienAlergi::count());
    }

    public function test_alergi_berkode_tampil_di_layar_pemeriksaan(): void
    {
        $this->pasien->update(['alergi' => 'Debu']);
        $this->tambah('food', '278840001');
        $u = User::create(['name' => 'l', 'username' => 'lp', 'email' => 'lp@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
        $this->actingAs($u)->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id]);
        $k = Kunjungan::latest('id')->first();

        $this->actingAs($this->dr)->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Alergi: Debu, Shrimp');
        $this->assertSame('Debu', $this->pasien->fresh()->alergi, 'Teks lama tidak ditimpa');
    }

    public function test_alergi_terkirim_sekali_dengan_sistem_kode_sesuai_jenis(): void
    {
        $this->tambah('food', '278840001');
        $this->tambah('medication', '91000237', 'Amoxicillin');

        $k = $this->kunjungan();
        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $kirim = SatuSehatLog::where('endpoint', 'AllergyIntolerance')->get()->map(fn ($l) => json_decode($l->request, true))->keyBy(fn ($r) => $r['category'][0]);
        $this->assertSame('http://snomed.info/sct', $kirim['food']['code']['coding'][0]['system']);
        $this->assertSame(['system' => 'http://sys-ids.kemkes.go.id/kfa', 'code' => '91000237', 'display' => 'Amoxicillin'], $kirim['medication']['code']['coding'][0]);
        $this->assertSame('active', $kirim['food']['clinicalStatus']['coding'][0]['code']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $kirim['food']['encounter']['reference']);
        $this->assertStringStartsWith('Patient/', $kirim['food']['patient']['reference']);
        $this->assertSame(2, PasienAlergi::whereNotNull('ss_id')->count());

        $this->kunjungan();
        $this->assertSame(2, SatuSehatLog::where('endpoint', 'AllergyIntolerance')->count(), 'Alergi tidak dikirim ulang di kunjungan berikutnya');
    }
}
