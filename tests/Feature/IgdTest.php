<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\IgdTriase;
use App\Models\Kunjungan;
use App\Models\Notifikasi;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use App\Services\Tarif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IgdTest extends TestCase
{
    use RefreshDatabase;

    private Dokter $dokter;

    private Penjamin $umum;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi', 'igd']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Jaga', 'tarif_konsul' => 50000, 'jam_praktek' => '08:00-12:00']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    public function test_pasien_baru_igd_diperingatkan_bila_mirip_pasien_lama_tanpa_ditahan(): void
    {
        $lama = Pasien::create(['no_rm' => 'M00001-1', 'nama' => 'Siti Aminah', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1990-05-05']);

        $this->actingAs($this->user('pendaftaran'))->get('/igd/daftar')->assertOk()->assertSee('pasien-mirip-igd', false);
        $this->getJson('/pasien/mirip?nama=siti+aminah&tanggal_lahir=1990-05-05')->assertJsonPath('0.id', $lama->id)->assertJsonPath('0.umur', $lama->umur);

        $this->datang(['nama' => 'Siti Aminah', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1990-05-05']);
        $this->assertSame(2, Pasien::count());
    }

    /** @param  array<string, mixed>  $extra */
    private function datang(array $extra = []): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/igd/daftar', $extra + [
            'mode' => 'baru', 'nama' => 'Tn. X', 'jenis_kelamin' => 'L', 'umur' => 40, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'keluhan' => 'Nyeri dada', 'cara_datang' => 'keluarga', 'jenis_kasus' => 'non_trauma',
        ])->assertSessionHasNoErrors();

        return Kunjungan::latest('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $extra */
    private function triase(Kunjungan $k, array $extra = []): TestResponse
    {
        return $this->actingAs($this->user('perawat'))->put("/igd/{$k->id}/triase", $extra + [
            'jenis_kasus' => 'non_trauma', 'airway' => 'bebas', 'breathing' => 'normal', 'circulation' => 'normal',
            'gcs_e' => 4, 'gcs_v' => 5, 'gcs_m' => 6, 'td_sistolik' => 120, 'td_diastolik' => 80, 'nadi' => 88, 'respirasi' => 20, 'suhu' => 36.8, 'spo2' => 98, 'nyeri' => 0, 'level' => 5,
        ]);
    }

    public function test_saran_level_triase(): void
    {
        $normal = ['airway' => 'bebas', 'breathing' => 'normal', 'circulation' => 'normal', 'gcs_e' => 4, 'gcs_v' => 5, 'gcs_m' => 6, 'td_sistolik' => 120, 'nadi' => 80, 'respirasi' => 18, 'spo2' => 98, 'suhu' => 36.5, 'nyeri' => 0];
        $this->assertSame(5, IgdTriase::saran($normal));
        $this->assertSame(1, IgdTriase::saran(['circulation' => 'syok'] + $normal));
        $this->assertSame(1, IgdTriase::saran(['gcs_e' => 1, 'gcs_v' => 2, 'gcs_m' => 4] + $normal));
        $this->assertSame(2, IgdTriase::saran(['spo2' => 88] + $normal));
        $this->assertSame(2, IgdTriase::saran(['nyeri' => 9] + $normal));
        $this->assertSame(3, IgdTriase::saran(['suhu' => 39.5] + $normal));
        $this->assertSame(3, IgdTriase::saran(['jenis_kasus' => 'trauma'] + $normal));
        $this->assertSame(4, IgdTriase::saran(['nyeri' => 3] + $normal));
    }

    public function test_pasien_baru_didaftar_cepat_24_jam_lalu_triase_dan_ditangani(): void
    {
        Carbon::setTestNow(today()->setTime(23, 30)); // di luar jam praktek dokter & jam operasional
        $k = $this->datang();

        $this->assertTrue($k->poli->igd);
        $this->assertSame('igd', $k->sumber);
        $this->assertSame('Tn. X', $k->pasien->nama);
        $this->assertNotNull($k->triase->tiba_at);
        $this->assertNull($k->triase->level);

        // Belum ditriase → tidak bisa langsung ditangani
        $dokter = $this->user('dokter');
        $this->actingAs($dokter)->post("/igd/{$k->id}/tangani")->assertSessionHasErrors('triase');

        // Level lebih ringan dari saran wajib beralasan
        $this->triase($k, ['spo2' => 88, 'level' => 4])->assertSessionHasErrors('alasan_level');
        $this->triase($k, ['spo2' => 88, 'level' => 2])->assertSessionHasNoErrors();
        $t = $k->triase()->first();
        $this->assertSame(2, $t->level);
        $this->assertSame(2, $t->level_saran);

        Carbon::setTestNow(now()->addMinutes(7));
        $this->actingAs($dokter)->post("/igd/{$k->id}/tangani")->assertRedirect(route('pemeriksaan.edit', $k));
        $this->assertSame('dipanggil', $k->fresh()->status);
        $this->assertSame(7, $t->fresh()->waktuTanggap());
        $this->assertFalse($t->fresh()->lewatTarget());

        $this->actingAs($dokter)->get(route('pemeriksaan.edit', $k))->assertOk()->assertSee('Triase IGD')->assertSee('Emergensi');
        $this->actingAs($dokter)->get('/igd')->assertOk()->assertSee('Tn. X')->assertSee('100%');
        Carbon::setTestNow();
    }

    public function test_papan_diurutkan_kegawatan_dan_igd_terpisah_dari_rawat_jalan(): void
    {
        $ringan = $this->datang(['nama' => 'Pasien Ringan']);
        $this->triase($ringan)->assertSessionHasNoErrors();
        $berat = $this->datang(['nama' => 'Pasien Berat']);
        $this->triase($berat, ['circulation' => 'syok', 'level' => 1])->assertSessionHasNoErrors();

        $html = $this->actingAs($this->user('perawat'))->get('/igd')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Pasien Ringan'), strpos($html, 'Pasien Berat'));

        // Poli IGD tidak muncul di loket rawat jalan, booking & layar antrean
        $igd = Poli::unitIgd();
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $ringan->pasien_id, 'poli_id' => $igd->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasErrors();
        $this->assertFalse(Poli::tersedia()->whereKey($igd->id)->exists());
        $this->actingAs($this->user('perawat'))->get('/antrean')->assertOk()->assertDontSee('Pasien Berat');

        // Pasien yang masih aktif di IGD tidak bisa didaftarkan dua kali
        $this->actingAs($this->user('pendaftaran'))->post('/igd/daftar', [
            'mode' => 'lama', 'pasien_id' => $ringan->pasien_id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
            'keluhan' => 'x', 'cara_datang' => 'sendiri', 'jenis_kasus' => 'non_trauma',
        ])->assertSessionHasErrors('pasien_id');
    }

    public function test_alur_sampai_kasir_dan_disposisi(): void
    {
        $k = $this->datang();
        $this->triase($k)->assertSessionHasNoErrors();
        $dokter = $this->user('dokter');
        $this->actingAs($dokter)->post("/igd/{$k->id}/tangani");
        $icd = Icd10::create(['kode' => 'R07.4', 'nama' => 'Nyeri dada']);
        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai'])
            ->assertSessionHasNoErrors();

        $this->actingAs($dokter)->patch("/igd/{$k->id}/disposisi", ['disposisi' => 'rujuk'])->assertSessionHasErrors('catatan_disposisi');
        $this->actingAs($dokter)->patch("/igd/{$k->id}/disposisi", ['disposisi' => 'rujuk', 'catatan_disposisi' => 'RSUD Kota'])->assertSessionHasNoErrors();
        $this->assertSame('rujuk', $k->triase()->first()->disposisi);

        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 100000])->assertSessionHasNoErrors();
        $this->assertEquals(50000, (float) $k->fresh()->pembayaran->biaya_konsul);
    }

    public function test_tarif_igd_dan_layanan_tidak_aktif(): void
    {
        $k = $this->datang();
        Poli::unitIgd()->update(['persen_eksekutif' => 20, 'biaya_layanan' => 25000]);
        $tarif = Tarif::kunjungan($k->fresh());
        $this->assertEquals(60000, $tarif->konsul($this->dokter));
        $this->assertEquals(25000, $tarif->biayaLayanan());

        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        Outlet::lupakanAktif();
        $this->actingAs($this->user('perawat'))->get('/igd')->assertNotFound();
        $this->actingAs($this->user('perawat'))->get('/dashboard')->assertOk()->assertDontSee(route('igd.index'));
    }

    public function test_notifikasi_kedatangan_triase_gawat_dan_tagihan(): void
    {
        $k = $this->datang();
        $this->assertDatabaseHas('notifikasis', ['role' => 'dokter', 'jenis' => 'igd', 'level' => 'penting']);
        $this->assertDatabaseHas('notifikasis', ['role' => 'perawat', 'jenis' => 'igd']);

        $this->triase($k)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('notifikasis', ['level' => 'darurat']);
        $this->triase($k, ['circulation' => 'syok', 'level' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, Notifikasi::where('level', 'darurat')->count());

        $dokter = $this->user('dokter');
        $this->actingAs($dokter)->post("/igd/{$k->id}/tangani");
        $icd = Icd10::create(['kode' => 'R07.4', 'nama' => 'Nyeri dada']);
        $this->actingAs($dokter)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai']);
        $this->assertDatabaseHas('notifikasis', ['role' => 'kasir', 'url' => route('kasir.show', $k)]);
    }
}
