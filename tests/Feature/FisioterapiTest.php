<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\FisioProgram;
use App\Models\Icd10;
use App\Models\KelompokTarif;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FisioterapiTest extends TestCase
{
    use RefreshDatabase;

    private Dokter $dokter;

    private Penjamin $umum;

    private Pasien $pasien;

    private User $ft;

    private Tindakan $tens;

    private Tindakan $latihan;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi', 'fisioterapi']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Rehab', 'tarif_konsul' => 75000, 'jam_praktek' => '08:00-12:00']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Budi Hartono', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1970-02-02', 'penjamin_id' => $this->umum->id]);
        $this->tens = Tindakan::create(['kode' => 'FT-002', 'nama' => 'TENS', 'kategori' => 'Fisioterapi', 'tarif' => 60000]);
        $this->latihan = Tindakan::create(['kode' => 'FT-006', 'nama' => 'Terapi latihan', 'kategori' => 'Fisioterapi', 'tarif' => 75000]);
        $this->ft = $this->user('fisioterapis');
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function program(array $extra = []): FisioProgram
    {
        $icd = Icd10::firstOrCreate(['kode' => 'M54.5'], ['nama' => 'Low back pain']);
        $this->actingAs($this->ft)->post('/fisioterapi/program', $extra + [
            'pasien_id' => $this->pasien->id, 'dokter_id' => $this->dokter->id, 'mulai' => today()->toDateString(),
            'diagnosa_medis' => 'Low back pain', 'icd10_id' => $icd->id, 'keluhan' => 'Nyeri pinggang 2 bulan', 'vas_awal' => 7,
            'rom' => 'Fleksi lumbal 40°', 'diagnosa_fisio' => 'Gangguan gerak lumbal', 'modalitas' => [$this->tens->id, $this->latihan->id],
            'rencana_sesi' => 2, 'frekuensi' => '2× / minggu',
        ])->assertSessionHasNoErrors();

        return FisioProgram::latest('id')->firstOrFail();
    }

    private function sesi(FisioProgram $p, array $extra = [])
    {
        return $this->actingAs($this->ft)->post("/fisioterapi/program/{$p->id}/sesi", $extra + [
            'penjamin_id' => $this->umum->id, 'modalitas' => [$this->tens->id, $this->latihan->id], 'vas_sebelum' => 6, 'vas_sesudah' => 4, 'catatan' => 'Nyeri berkurang setelah terapi',
        ]);
    }

    public function test_program_sesi_masuk_kasir_dan_evaluasi(): void
    {
        $p = $this->program();
        $this->assertSame('aktif', $p->status);
        $this->assertSame($this->ft->id, $p->fisioterapis_id);
        $this->actingAs($this->ft)->get("/fisioterapi/program/{$p->id}")->assertOk()->assertSee('Catat sesi 1');

        // Program kedua untuk pasien yang sama ditolak selama masih berjalan
        $this->actingAs($this->ft)->post('/fisioterapi/program', [
            'pasien_id' => $this->pasien->id, 'dokter_id' => $this->dokter->id, 'mulai' => today()->toDateString(),
            'diagnosa_medis' => 'x', 'keluhan' => 'x', 'diagnosa_fisio' => 'x', 'rencana_sesi' => 4,
        ])->assertSessionHasErrors('pasien_id');

        $this->sesi($p, ['modalitas' => []])->assertSessionHasErrors('modalitas');
        $this->sesi($p)->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();
        $this->assertTrue($k->poli->fisio);
        $this->assertSame('fisio', $k->sumber);
        $this->assertSame('kasir', $k->status);
        $this->assertEquals(135000, (float) $k->tindakans()->sum('subtotal'));
        $this->assertSame('M54.5', $k->diagnosas()->first()->icd10->kode);
        $this->assertTrue($k->pemeriksaan->isFinal());
        $this->assertStringContainsString('Sesi 1/2', $k->pemeriksaan->plan);
        $this->assertDatabaseHas('notifikasis', ['role' => 'kasir', 'url' => route('kasir.show', $k)]);

        // Satu sesi per hari per program
        $this->sesi($p)->assertSessionHasErrors('catatan');

        // Kasir: konsul dokter tidak ditagihkan untuk sesi fisioterapi
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 200000])->assertSessionHasNoErrors();
        $this->assertEquals(0, (float) $k->fresh()->pembayaran->biaya_konsul);
        $this->assertEquals(135000, (float) $k->fresh()->pembayaran->total);

        Carbon::setTestNow(now()->addDays(3));
        $this->sesi($p, ['vas_sebelum' => 4, 'vas_sesudah' => 2])->assertSessionHas('warning');
        $p->refresh()->load('sesis');
        $this->assertTrue($p->perluEvaluasi());
        $this->assertSame(2, $p->vasTerakhir());
        $this->assertSame(5, $p->perbaikanVas());
        $this->actingAs($this->ft)->get('/fisioterapi')->assertOk()->assertSee('Perlu evaluasi')->assertSee('Budi Hartono');

        $this->actingAs($this->ft)->post("/fisioterapi/program/{$p->id}/selesai", ['status' => 'selesai', 'vas_akhir' => 2])->assertSessionHasErrors('evaluasi');
        $this->actingAs($this->ft)->post("/fisioterapi/program/{$p->id}/selesai", ['status' => 'selesai', 'vas_akhir' => 2, 'evaluasi' => 'Tujuan tercapai, lanjut home program'])
            ->assertSessionHasNoErrors();
        $this->assertSame('selesai', $p->fresh()->status);
        $this->sesi($p)->assertSessionHasErrors('status');
        $this->actingAs($this->user('kasir'))->get("/fisioterapi/program/{$p->id}/cetak")->assertOk()->assertSee('Lembar Program Fisioterapi');
        Carbon::setTestNow();
    }

    public function test_tarif_penjamin_dan_batal_sesi(): void
    {
        $asuransi = Penjamin::create(['nama' => 'Asuransi X', 'jenis' => 'asuransi']);
        $kt = KelompokTarif::create(['kode' => 'ASX', 'nama' => 'Tarif X', 'persen_tindakan' => 20, 'is_active' => true]);
        $asuransi->update(['kelompok_tarif_id' => $kt->id]);
        $p = $this->program();

        $this->sesi($p, ['penjamin_id' => $asuransi->id, 'modalitas' => [$this->tens->id]])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();
        $this->assertEquals(72000, (float) $k->tindakans()->sum('subtotal'));

        $sesi = $p->sesis()->first();
        $this->actingAs($this->ft)->delete("/fisioterapi/program/{$p->id}/sesi/{$sesi->id}")->assertSessionHasNoErrors();
        $this->assertSame('batal', $k->fresh()->status);
        $this->assertSame(0, $p->sesis()->count());
        // Setelah dibatalkan, sesi hari ini boleh dicatat ulang
        $this->sesi($p)->assertSessionHasNoErrors();
    }

    public function test_akses_dan_layanan(): void
    {
        $p = $this->program();
        // Unit fisioterapi tidak muncul di loket rawat jalan
        $this->sesi($p)->assertSessionHasNoErrors();
        $this->assertFalse(Poli::tersedia()->whereKey(Poli::unitFisio()->id)->exists());

        // Dokter boleh melihat & membuat program, tetapi sesi hanya dicatat fisioterapis
        $dokter = $this->user('dokter');
        $this->actingAs($dokter)->get("/fisioterapi/program/{$p->id}")->assertOk()->assertDontSee('Catat sesi');
        $this->actingAs($dokter)->post("/fisioterapi/program/{$p->id}/sesi", ['penjamin_id' => $this->umum->id, 'modalitas' => [$this->tens->id], 'catatan' => 'x'])->assertForbidden();
        $this->actingAs($this->user('kasir'))->get('/fisioterapi')->assertForbidden();
        $this->actingAs($this->ft)->get('/pasien')->assertOk();

        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        Outlet::lupakanAktif();
        $this->actingAs($this->ft)->get('/fisioterapi')->assertNotFound();
        $this->actingAs($this->ft)->get('/dashboard')->assertOk()->assertDontSee(route('fisioterapi.index'));
    }

    private function siapSatuSehat(string $nik = '3201000000000123'): Kunjungan
    {
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        $this->pasien->update(['nik' => $nik]);
        $this->dokter->update(['nik' => '3201000000000011']);
        Tindakan::whereKey([$this->tens->id, $this->latihan->id])->update(['icd9_kode' => '93.39']);
        $this->sesi($this->program())->assertSessionHasNoErrors();

        return Kunjungan::latest('id')->firstOrFail();
    }

    public function test_sesi_terkirim_ke_satusehat_saat_dibayar_bukan_saat_dicatat(): void
    {
        $k = $this->siapSatuSehat();
        $this->assertSame('belum', $k->ss_status);
        $this->assertSame(0, SatuSehatLog::count(), 'Sesi yang belum dibayar masih bisa dibatalkan');

        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 1000000])->assertSessionHasNoErrors();

        $this->assertSame('terkirim', $k->fresh()->ss_status, (string) $k->fresh()->ss_error);
    }

    public function test_gagal_kirim_satusehat_tidak_membatalkan_pembayaran(): void
    {
        $k = $this->siapSatuSehat('3201000000000000');

        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 1000000])
            ->assertSessionHas('success')->assertSessionHas('warning');

        $this->assertNotNull($k->fresh()->pembayaran);
        $this->assertSame('gagal', $k->fresh()->ss_status);
    }
}
