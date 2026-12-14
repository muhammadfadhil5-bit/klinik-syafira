<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Imunisasi;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\User;
use App\Models\Vaksin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImunisasiTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Pasien $bayi;

    private Icd10 $z23;

    private Vaksin $dpt;

    private Vaksin $opv;

    private User $dr;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi', 'imunisasi']]);
        $this->poli = Poli::create(['kode' => 'C', 'nama' => 'Poli Anak', 'imunisasi' => true]);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Anak', 'nik' => '3201000000000011', 'tarif_konsul' => 0]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->bayi = Pasien::create(['no_rm' => '000009', 'nik' => '3201000000000456', 'nama' => 'Bayi Nara', 'jenis_kelamin' => 'P',
            'tanggal_lahir' => today()->subMonths(2)->subDays(5)->toDateString(), 'penjamin_id' => $this->umum->id]);
        $this->z23 = Icd10::create(['kode' => 'Z23', 'nama' => 'Imunisasi']);
        $this->dpt = Vaksin::create(['kode' => 'VK-DPT', 'nama' => 'Vaksin DPT-HB-Hib', 'antigen' => 'DPT', 'rute' => 'IM', 'dosis_ml' => 0.5, 'kfa_kode' => '93980004']);
        $this->opv = Vaksin::create(['kode' => 'VK-OPV', 'nama' => 'Vaksin Polio Oral', 'antigen' => 'POLIO', 'rute' => 'PO', 'kfa_kode' => '93980003']);
        $this->dr = User::create(['name' => 'dr', 'username' => 'dr', 'email' => 'dr@t.test', 'password' => 'password', 'role' => 'dokter']);
    }

    private function daftar(): Kunjungan
    {
        $u = User::create(['name' => 'l', 'username' => 'l'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
        $this->actingAs($u)->post('/pendaftaran', ['pasien_id' => $this->bayi->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id]);

        return Kunjungan::latest('id')->first();
    }

    private function dosis(Vaksin $v, int $ke = 1, array $extra = []): array
    {
        return $extra + ['vaksin_id' => $v->id, 'dosis_ke' => $ke, 'program' => 'rutin', 'no_batch' => 'AB1234',
            'kedaluwarsa' => today()->addMonths(6)->toDateString(), 'rute' => $v->rute, 'lokasi' => $v->rute === 'PO' ? 'MO' : 'LT'];
    }

    private function periksa(Kunjungan $k, array $imun, string $aksi = 'selesai')
    {
        return $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", [
            'berat_badan' => 5.4, 'suhu' => 36.7, 'tindak_lanjut' => 'pulang', 'imunisasi_form' => 1, 'imunisasi' => $imun,
            'diagnosa' => [['icd10_id' => $this->z23->id, 'jenis' => 'primer']], 'aksi' => $aksi,
        ]);
    }

    public function test_imunisasi_tersimpan_dan_terkirim_ke_satusehat(): void
    {
        $k = $this->daftar();
        $this->actingAs($this->dr)->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Jadwal imunisasi rutin')->assertSee('DPT-HB-Hib 1');

        $this->periksa($k, [$this->dosis($this->dpt), $this->dosis($this->opv, 2, ['catatan' => 'Demam ringan'])])->assertSessionHasNoErrors();
        $k->refresh();

        $this->assertSame(2, $k->imunisasis()->count());
        $this->assertSame('terkirim', $k->ss_status, (string) $k->ss_error);
        $this->assertCount(2, $k->ss_resources['immunization']);

        $imm = SatuSehatLog::where('endpoint', 'Immunization')->get()->map(fn ($l) => json_decode($l->request, true));
        $dpt = $imm->first(fn ($i) => $i['vaccineCode']['coding'][0]['code'] === '93980004');
        $this->assertSame('completed', $dpt['status']);
        $this->assertSame('AB1234', $dpt['lotNumber']);
        $this->assertSame(1, $dpt['protocolApplied'][0]['doseNumberPositiveInt']);
        $this->assertSame('inj.intramuscular', $dpt['route']['coding'][0]['code']);
        $this->assertSame('LT', $dpt['site']['coding'][0]['code']);
        $this->assertSame(0.5, $dpt['doseQuantity']['value']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $dpt['encounter']['reference']);
        $this->assertTrue($dpt['primarySource']);

        $opv = $imm->first(fn ($i) => $i['vaccineCode']['coding'][0]['code'] === '93980003');
        $this->assertSame('O', $opv['route']['coding'][0]['code']);
        $this->assertSame('Demam ringan', $opv['note'][0]['text']);
        $this->assertArrayNotHasKey('doseQuantity', $opv);

        // Tampil di resume & RME
        $this->actingAs($this->dr)->get("/rekam-medis/{$k->id}")->assertSee('Vaksin DPT-HB-Hib')->assertSee('batch AB1234');
        $this->actingAs($this->dr)->get("/rekam-medis/pasien/{$this->bayi->id}")->assertSee('Vaksin Polio Oral dosis 2');
    }

    public function test_validasi_batch_kedaluwarsa_dan_dosis_ganda(): void
    {
        $k = $this->daftar();
        $this->periksa($k, [$this->dosis($this->dpt, 1, ['no_batch' => '', 'kedaluwarsa' => today()->subDay()->toDateString()])])
            ->assertSessionHasErrors(['imunisasi.0.no_batch', 'imunisasi.0.kedaluwarsa']);
        $this->assertSame(0, Imunisasi::count());

        $this->periksa($k, [$this->dosis($this->dpt, 1)])->assertSessionHasNoErrors();
        $k->update(['status' => 'selesai']);

        // Kunjungan berikutnya: DPT dosis 1 lagi ditolak, dosis 2 boleh
        $k2 = $this->daftar();
        $this->periksa($k2, [$this->dosis($this->dpt, 1)])->assertSessionHasErrors('imunisasi.0.dosis_ke');
        $this->periksa($k2, [$this->dosis($this->dpt, 2)])->assertSessionHasNoErrors();

        // Jadwal mencatat dosis yang sudah diberikan
        $riwayat = Imunisasi::with(['vaksin', 'kunjungan'])->where('pasien_id', $this->bayi->id)->get();
        $jadwal = collect(Imunisasi::statusJadwal($this->bayi, $riwayat))->keyBy('label');
        $this->assertSame('sudah', $jadwal['DPT-HB-Hib 1']['status']);
        $this->assertSame('sudah', $jadwal['DPT-HB-Hib 2']['status']);
        $this->assertSame('jatuh_tempo', $jadwal['PCV 1']['status']);
        $this->assertSame('belum', $jadwal['MR 1']['status']);
    }

    public function test_draf_bisa_diubah_dan_final_terkunci_dalam_hash(): void
    {
        $k = $this->daftar();
        $this->periksa($k, [$this->dosis($this->dpt)], 'simpan')->assertSessionHasNoErrors();
        $this->periksa($k, [$this->dosis($this->opv)], 'simpan');
        $this->assertSame(['POLIO'], $k->imunisasis()->with('vaksin')->get()->pluck('vaksin.antigen')->all());

        $this->periksa($k, [$this->dosis($this->opv)])->assertSessionHasNoErrors();
        $pm = $k->fresh()->pemeriksaan;
        $this->assertTrue($pm->utuh());
        Imunisasi::query()->update(['no_batch' => 'DIUBAH']);
        $this->assertFalse($pm->fresh()->utuh(), 'Perubahan batch setelah final terdeteksi');
    }

    public function test_vaksin_tanpa_kfa_status_sebagian(): void
    {
        $this->dpt->update(['kfa_kode' => null]);
        $k = $this->daftar();
        $this->periksa($k, [$this->dosis($this->dpt)]);
        $k->refresh();
        $this->assertSame('sebagian', $k->ss_status);
        $this->assertStringContainsString('vaksin Vaksin DPT-HB-Hib (kode KFA kosong)', $k->ss_error);

        $this->dpt->update(['kfa_kode' => '93980004']);
        $this->actingAs($this->dr)->post("/satusehat/kunjungan/{$k->id}")->assertSessionHas('success');
        $this->assertSame('terkirim', $k->fresh()->ss_status);
    }

    public function test_poli_tanpa_layanan_imunisasi_mengabaikan_data(): void
    {
        $this->poli->update(['imunisasi' => false]);
        $k = $this->daftar();
        $this->actingAs($this->dr)->get("/pemeriksaan/{$k->id}")->assertOk()->assertDontSee('Jadwal imunisasi rutin');
        $this->periksa($k, [$this->dosis($this->dpt)])->assertSessionHasNoErrors();
        $this->assertSame(0, Imunisasi::count());
    }

    public function test_master_vaksin(): void
    {
        $admin = User::create(['name' => 'a', 'username' => 'a', 'email' => 'a@t.test', 'password' => 'password', 'role' => 'admin']);
        $this->actingAs($admin)->get('/master/vaksin')->assertOk()->assertSee('Vaksin DPT-HB-Hib');
        $this->actingAs($admin)->post('/master/vaksin', ['kode' => 'VK-X', 'nama' => 'X', 'antigen' => 'MR', 'rute' => 'SC', 'kfa_kode' => '12'])->assertSessionHasErrors('kfa_kode');
        $this->actingAs($admin)->post('/master/vaksin', ['kode' => 'VK-X', 'nama' => 'X', 'antigen' => 'MR', 'rute' => 'SC', 'kfa_kode' => '93980099', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('vaksins', ['kode' => 'VK-X', 'antigen' => 'MR']);
    }
}
