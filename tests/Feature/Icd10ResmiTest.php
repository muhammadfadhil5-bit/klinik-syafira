<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\User;
use Database\Seeders\Icd10ResmiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Icd10ResmiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    public function test_seeder_mengimpor_daftar_resmi_tanpa_mengubah_nama_yang_ada(): void
    {
        $ada = Icd10::create(['kode' => 'A09', 'nama' => 'Diare dan gastroenteritis', 'non_spesialis' => true]);

        $this->seed(Icd10ResmiSeeder::class);

        $this->assertSame(18542, Icd10::count());
        $ada = $ada->fresh();
        $this->assertSame('Diare dan gastroenteritis', $ada->nama, 'nama di layar tidak diubah');
        $this->assertTrue($ada->non_spesialis, 'penanda non-spesialistik tidak diubah');
        $this->assertSame('Diarrhoea and gastroenteritis of presumed infectious origin', $ada->nama_resmi);

        $baru = Icd10::where('kode', 'A00.0')->firstOrFail();
        $this->assertSame('Cholera due to vibrio cholerae 01, biovar cholerae', $baru->nama);
        $this->assertSame($baru->nama, $baru->nama_resmi);
        $this->assertFalse($baru->non_spesialis);
        $this->assertSame(Icd10ResmiSeeder::uuidDariKode('A00.0'), $baru->uuid, 'id global tetap, sama di setiap server');
        $this->assertSame(26, strlen($baru->uuid));
    }

    public function test_impor_ulang_tidak_menambah_atau_mengubah_apa_pun(): void
    {
        $this->seed(Icd10ResmiSeeder::class);
        $sebelum = Icd10::orderBy('kode')->pluck('uuid', 'kode')->all();

        $this->seed(Icd10ResmiSeeder::class);

        $this->assertCount(18542, Icd10::all());
        $this->assertSame($sebelum, Icd10::orderBy('kode')->pluck('uuid', 'kode')->all());
    }

    public function test_pencarian_diagnosa_menemukan_lewat_nama_resmi_dan_kode(): void
    {
        $this->seed(Icd10ResmiSeeder::class);
        Icd10::where('kode', 'A09')->update(['nama' => 'Diare dan gastroenteritis']);

        $dokter = $this->user('dokter');
        $lewatNamaResmi = $this->actingAs($dokter)->getJson(route('lookup.icd10', ['q' => 'Cholera, unspecified']))->assertOk()->json();
        $this->assertContains('A00.9', array_column($lewatNamaResmi, 'kode'));

        $lewatKode = $this->actingAs($dokter)->getJson(route('lookup.icd10', ['q' => 'S02.0']))->assertOk()->json();
        $this->assertNotEmpty($lewatKode);
        $this->assertStringStartsWith('S02.0', $lewatKode[0]['kode']);

        $lewatNamaLama = $this->actingAs($dokter)->getJson(route('lookup.icd10', ['q' => 'Diare']))->assertOk()->json();
        $this->assertContains('A09', array_column($lewatNamaLama, 'kode'), 'nama Indonesia yang sudah ada tetap bisa dicari');
    }

    public function test_condition_satusehat_memakai_nama_resmi_dan_cadangan_nama_biasa(): void
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => '000001', 'nik' => '3201000000000123', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $umum->id]);
        $resmi = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam, tidak spesifik', 'nama_resmi' => 'Fever, unspecified']);
        $biasa = Icd10::create(['kode' => 'R51', 'nama' => 'Sakit kepala']);

        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id]);
        $k = Kunjungan::latest('id')->firstOrFail();
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'aksi' => 'selesai',
            'diagnosa' => [['icd10_id' => $resmi->id, 'jenis' => 'primer'], ['icd10_id' => $biasa->id, 'jenis' => 'sekunder']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('terkirim', $k->fresh()->ss_status, (string) $k->fresh()->ss_error);
        $tampil = SatuSehatLog::where('method', 'POST')->where('endpoint', 'like', 'Condition%')->get()
            ->mapWithKeys(fn ($l) => [json_decode($l->request, true)['code']['coding'][0]['code'] => json_decode($l->request, true)['code']['coding'][0]['display']]);
        $this->assertSame('Fever, unspecified', $tampil['R50.9'], 'nama resmi yang dikirim');
        $this->assertSame('Sakit kepala', $tampil['R51'], 'tanpa nama resmi memakai nama biasa');

        $selesai = collect(SatuSehatLog::where('method', 'PUT')->where('endpoint', 'like', 'Encounter%')->get())->map(fn ($l) => json_decode($l->request, true))->last();
        $this->assertSame('Fever, unspecified', $selesai['diagnosis'][0]['condition']['display']);
    }
}
