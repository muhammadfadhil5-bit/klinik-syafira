<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\OrderPenunjang;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\PasienAlergi;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\SsrmeAkses;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Kesesuaian dengan Juknis SATUSEHAT Rekam Medis Elektronik (SSRME) v2.0:
 * data alergi & lab/radiologi terkirim (isi RME Nasional) dan entry point SSRME (consent normal / bypass darurat).
 */
class SsrmeTest extends TestCase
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
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'laboratorium', 'radiologi']]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dr = $this->user('dokter');
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'user_id' => $this->dr->id, 'nama' => 'dr. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nik' => '3201000000000123', 'nama' => 'Ahmad Fauzi', 'jenis_kelamin' => 'L',
            'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $this->umum->id]);
        $this->icd = Icd10::create(['kode' => 'I10', 'nama' => 'Hipertensi esensial']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function daftar(): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();

        return Kunjungan::latest('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $extra */
    private function periksa(Kunjungan $k, string $aksi, array $extra = []): TestResponse
    {
        return $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", $extra + [
            'tekanan_darah' => '150/95', 'nadi' => 88, 'subjektif' => 'Pusing', 'tindak_lanjut' => 'pulang',
            'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'aksi' => $aksi,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function terkirim(string $resource): array
    {
        return SatuSehatLog::where('endpoint', $resource)->where('method', 'POST')->pluck('request')->map(fn ($r) => json_decode($r, true))->all();
    }

    public function test_alergi_berkode_tersimpan_dan_terkirim_sebagai_allergy_intolerance(): void
    {
        $k = $this->daftar();
        $this->periksa($k, 'selesai', ['alergi_form' => 1, 'alergis' => [
            ['kategori' => 'obat', 'nama' => 'Amoxicillin', 'sistem' => 'kfa', 'kode' => '91000237', 'reaksi' => 'Ruam kulit'],
            ['kategori' => 'makanan', 'nama' => 'Makanan laut (seafood)', 'sistem' => 'snomed', 'kode' => '44027008', 'reaksi' => ''],
            ['kategori' => 'lingkungan', 'nama' => 'Bulu kucing', 'sistem' => '', 'kode' => ''],
            // Kode SNOMED di luar daftar alergen / kategori tidak cocok → disimpan tanpa kode
            ['kategori' => 'makanan', 'nama' => 'Udang', 'sistem' => 'snomed', 'kode' => '260147004'],
        ]])->assertSessionHasNoErrors();

        $this->pasien->refresh();
        $this->assertSame('Amoxicillin, Makanan laut (seafood), Bulu kucing, Udang', $this->pasien->alergi);
        $alergi = $this->pasien->alergis()->get()->keyBy('nama');
        $this->assertSame(['kfa', '91000237'], [$alergi['Amoxicillin']->sistem, $alergi['Amoxicillin']->kode]);
        $this->assertNull($alergi['Udang']->kode);

        $k->refresh();
        $this->assertSame('sebagian', $k->ss_status, (string) $k->ss_error);
        $this->assertStringContainsString('alergi Bulu kucing (belum berkode', $k->ss_error);
        $kirim = collect($this->terkirim('AllergyIntolerance'));
        $this->assertCount(2, $kirim);
        $obat = $kirim->firstWhere('code.text', 'Amoxicillin');
        $this->assertSame(['medication'], $obat['category']);
        $this->assertSame(['system' => 'http://sys-ids.kemkes.go.id/kfa', 'code' => '91000237', 'display' => 'Amoxicillin'], $obat['code']['coding'][0]);
        $this->assertSame('Ruam kulit', $obat['reaction'][0]['manifestation'][0]['text']);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $obat['encounter']['reference']);
        $this->assertSame('Seafood', $kirim->firstWhere('category', ['food'])['code']['coding'][0]['display']);
        $this->assertNotNull($alergi['Amoxicillin']->fresh()->ss_id);

        // Kunjungan berikutnya: alergi yang sudah terkirim tidak dikirim ulang; data tidak berubah → ss_id tetap
        $idLama = $alergi['Amoxicillin']->fresh()->ss_id;
        $k->update(['status' => 'selesai']);
        $k2 = $this->daftar();
        $this->periksa($k2, 'selesai', ['alergi_form' => 1, 'alergis' => [
            ['kategori' => 'obat', 'nama' => 'Amoxicillin', 'sistem' => 'kfa', 'kode' => '91000237', 'reaksi' => 'Ruam kulit'],
            ['kategori' => 'makanan', 'nama' => 'Makanan laut (seafood)', 'sistem' => 'snomed', 'kode' => '44027008'],
        ]])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->terkirim('AllergyIntolerance'));
        $this->assertSame($idLama, $this->pasien->alergis()->where('kode', '91000237')->value('ss_id'));
        $this->assertSame(2, $this->pasien->alergis()->count());
        $this->assertSame('terkirim', $k2->fresh()->ss_status, (string) $k2->fresh()->ss_error);
    }

    public function test_pencarian_kfa_zat_aktif_untuk_alergi_obat(): void
    {
        $this->actingAs($this->dr)->getJson('/satusehat/kfa?q=penic')->assertOk()
            ->assertJsonFragment(['kode' => '91000490', 'nama' => 'Phenoxymethylpenicillin'])
            ->assertJsonFragment(['kode' => '91000510', 'nama' => 'Penicillin G Procaine']);
        $this->actingAs($this->dr)->getJson('/satusehat/kfa?q=am')->assertOk()->assertExactJson([]);
        $this->actingAs($this->user('kasir'))->getJson('/satusehat/kfa?q=amox')->assertForbidden();
    }

    public function test_hasil_lab_dan_radiologi_terkirim_ke_satusehat(): void
    {
        $darah = Tindakan::create(['kode' => 'LAB-1', 'nama' => 'Darah rutin', 'jenis_penunjang' => 'lab', 'loinc_kode' => '58410-2', 'tarif' => 60000]);
        $hb = $darah->parameters()->create(['nama' => 'Hemoglobin', 'loinc_kode' => '718-7', 'satuan' => 'g/dL', 'rujukan_min' => 12, 'rujukan_max' => 17.5]);
        $leu = $darah->parameters()->create(['nama' => 'Leukosit', 'loinc_kode' => '6690-2', 'satuan' => '10³/µL', 'rujukan_min' => 4, 'rujukan_max' => 11]);
        $gol = $darah->parameters()->create(['nama' => 'Golongan darah', 'loinc_kode' => '883-9']);
        $lain = $darah->parameters()->create(['nama' => 'Morfologi', 'satuan' => 'catatan']);
        $urin = Tindakan::create(['kode' => 'LAB-2', 'nama' => 'Urin rutin', 'jenis_penunjang' => 'lab', 'loinc_kode' => '24356-8', 'spesimen' => 'urin', 'tarif' => 30000]);
        $tanpaLoinc = Tindakan::create(['kode' => 'LAB-3', 'nama' => 'Widal', 'jenis_penunjang' => 'lab', 'tarif' => 40000]);
        $thorax = Tindakan::create(['kode' => 'RAD-1', 'nama' => 'Rontgen thorax PA', 'jenis_penunjang' => 'rad', 'loinc_kode' => '24648-8', 'tarif' => 150000]);

        $k = $this->daftar();
        $this->periksa($k, 'simpan', ['penunjang_form' => 1, 'penunjang' => [
            'lab' => ['items' => [$darah->id, $urin->id, $tanpaLoinc->id], 'cito' => 1],
            'rad' => ['items' => [$thorax->id]],
        ]])->assertSessionHasNoErrors();

        // Lab divalidasi sebelum pemeriksaan selesai
        $analis = $this->user('analis');
        $lab = OrderPenunjang::jenis('lab')->with('items')->firstOrFail();
        $item = fn (Tindakan $t) => $lab->items->firstWhere('tindakan_id', $t->id)->id;
        $this->actingAs($analis)->put("/penunjang/lab/{$lab->id}/hasil", ['aksi' => 'validasi', 'kesimpulan' => 'Anemia ringan', 'items' => [
            $item($darah) => ['parameter' => [$hb->id => ['nilai' => '10,5'], $leu->id => ['nilai' => '8'], $gol->id => ['nilai' => 'O'], $lain->id => ['nilai' => 'Normokrom']]],
            $item($urin) => ['nilai' => 'Dalam batas normal'],
            $item($tanpaLoinc) => ['nilai' => 'Negatif'],
        ]])->assertSessionHasNoErrors();

        $this->periksa($k, 'selesai', ['penunjang_form' => 1, 'penunjang' => ['lab' => ['items' => [$darah->id, $urin->id, $tanpaLoinc->id]], 'rad' => ['items' => [$thorax->id]]]])
            ->assertSessionHasNoErrors();
        $k->refresh();
        $this->assertSame('sebagian', $k->ss_status);
        $this->assertStringContainsString('Laboratorium Widal (kode LOINC kosong)', $k->ss_error);
        $this->assertStringContainsString('parameter Morfologi pada Darah rutin (kode LOINC kosong)', $k->ss_error);

        $sr = collect($this->terkirim('ServiceRequest'));
        $this->assertCount(2, $sr);
        $this->assertSame('stat', $sr->first()['priority']);
        $this->assertSame('108252007', $sr->first()['category'][0]['coding'][0]['code']);
        $this->assertSame(['119297000', '122575003'], collect($this->terkirim('Specimen'))->pluck('type.coding.0.code')->all());

        $obs = collect($this->terkirim('Observation'))->filter(fn ($o) => ($o['category'][0]['coding'][0]['code'] ?? '') === 'laboratory')->keyBy('code.coding.0.code');
        $this->assertSame(['value' => 10.5, 'unit' => 'g/dL', 'system' => 'http://unitsofmeasure.org', 'code' => 'g/dL'], $obs['718-7']['valueQuantity']);
        $this->assertSame('L', $obs['718-7']['interpretation'][0]['coding'][0]['code']);
        $this->assertEquals(12, $obs['718-7']['referenceRange'][0]['low']['value']);
        $this->assertSame('10*3/uL', $obs['6690-2']['valueQuantity']['code']);
        $this->assertSame('O', $obs['883-9']['valueString']);
        $this->assertSame('Dalam batas normal', $obs['24356-8']['valueString']);
        $this->assertNotEmpty($obs['718-7']['issued']);
        $this->assertCount(2, $obs['718-7']['performer']);

        $dr = collect($this->terkirim('DiagnosticReport'));
        $this->assertCount(2, $dr);
        $this->assertSame('LAB', $dr->first()['category'][0]['coding'][0]['code']);
        $this->assertSame('Anemia ringan', $dr->first()['conclusion']);
        $this->assertCount(3, $dr->first()['result']);
        $this->assertStringStartsWith('ServiceRequest/', $dr->first()['basedOn'][0]['reference']);

        // Radiologi divalidasi setelah kunjungan terkirim → hasil menyusul otomatis
        $rad = OrderPenunjang::jenis('rad')->with('items')->firstOrFail();
        $this->actingAs($this->user('radiografer'))->put("/penunjang/rad/{$rad->id}/hasil", ['aksi' => 'validasi', 'items' => [
            $rad->items->first()->id => ['temuan' => 'Cor dan pulmo dalam batas normal', 'kesan' => 'Thorax normal'],
        ]])->assertSessionHasNoErrors();
        $dr = collect($this->terkirim('DiagnosticReport'));
        $this->assertCount(3, $dr);
        $this->assertSame(['RAD', 'Thorax normal'], [$dr->last()['category'][0]['coding'][0]['code'], $dr->last()['conclusion']]);
        $this->assertSame('363679005', collect($this->terkirim('ServiceRequest'))->last()['category'][0]['coding'][0]['code']);
        $this->assertCount(3, collect($k->fresh()->ss_resources['penunjang'])->filter(fn ($p) => ! empty($p['dr']))->values());
        // Kirim ulang tidak menggandakan
        $this->actingAs($this->dr)->post("/satusehat/kunjungan/{$k->id}");
        $this->assertCount(3, $this->terkirim('DiagnosticReport'));
    }

    public function test_alur_normal_consent_lalu_buka_rme_nasional(): void
    {
        $k = $this->daftar();
        $this->actingAs($this->dr)->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee(route('ssrme.index', [$this->pasien, 'kunjungan' => $k->id]), false);
        $this->actingAs($this->dr)->get(route('ssrme.index', $this->pasien))->assertOk()->assertSee('Buat tautan persetujuan pasien');

        $this->actingAs($this->dr)->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id, 'kunjungan_id' => $k->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $akses = SsrmeAkses::firstOrFail();
        $this->assertSame(['normal', 'menunggu', $k->id], [$akses->jenis, $akses->status, $akses->kunjungan_id]);
        $this->assertStringStartsWith('https://satusehat.kemkes.go.id/simulasi/consent/', $akses->tautanPersetujuan());
        $this->assertTrue($akses->kedaluwarsa_at->isFuture());
        $chl = json_decode(SatuSehatLog::where('endpoint', 'ssrme/v2/ntl/chl')->firstOrFail()->request, true);
        $this->assertSame(['patient_id', 'patient_name', 'practitioner_id', 'practitioner_name', 'organization_id', 'organization_name'], array_keys($chl));
        $this->assertSame('10000099', $chl['organization_id']);
        // URL rahasia disamarkan di log
        $this->assertStringContainsString('"verificationUrl":"[disamarkan]"', SatuSehatLog::where('endpoint', 'ssrme/v2/ntl/chl')->value('response'));
        $this->actingAs($this->dr)->get(route('ssrme.index', $this->pasien))->assertSee('Menunggu persetujuan pasien')->assertSee($akses->tautanPersetujuan());

        $res = $this->actingAs($this->dr)->post(route('ssrme.buka', $akses))->assertStatus(302);
        $this->assertStringStartsWith('https://satusehat.kemkes.go.id/simulasi/rekammedis/', $res->headers->get('Location'));
        $akses->refresh();
        $this->assertSame(['dibuka', 1], [$akses->status, $akses->jumlah_dibuka]);
        $this->assertStringContainsString('"shlinkUrl":"[disamarkan]"', SatuSehatLog::where('endpoint', 'ssrme/v2/ntl/shl')->value('response'));
        $this->assertTrue(AuditLog::where('kategori', 'ssrme')->where('aksi', 'buka')->exists());
    }

    public function test_belum_consent_ditolak_dan_bisa_dicoba_lagi(): void
    {
        $this->pasien->update(['ihs_number' => 'P00000000009']);
        $this->actingAs($this->dr)->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id]);
        $akses = SsrmeAkses::firstOrFail();

        $this->actingAs($this->dr)->from(route('ssrme.index', $this->pasien))->post(route('ssrme.buka', $akses))
            ->assertRedirect(route('ssrme.index', $this->pasien))->assertSessionHas('error', fn ($m) => str_contains($m, 'belum memberikan persetujuan'));
        $this->assertSame('menunggu', $akses->fresh()->status);

        // Tautan kedaluwarsa tidak bisa dipakai
        $akses->update(['kedaluwarsa_at' => now()->subMinute()]);
        $this->actingAs($this->dr)->post(route('ssrme.buka', $akses))->assertSessionHas('error', fn ($m) => str_contains($m, 'kedaluwarsa'));
    }

    public function test_alur_darurat_bypass_consent_dengan_bukti_pengantar(): void
    {
        $this->pasien->update(['ihs_number' => 'P00000000009']); // belum consent, tetap bisa dibuka saat darurat
        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->post(route('ssrme.darurat', $this->pasien), ['dokter_id' => $this->dokter->id, 'alasan' => 'singkat'])
            ->assertSessionHasErrors(['alasan', 'pengantar_nama', 'pengantar_hubungan', 'pernyataan']);
        $this->assertSame(0, SsrmeAkses::count());

        $res = $this->actingAs($perawat)->post(route('ssrme.darurat', $this->pasien), [
            'dokter_id' => $this->dokter->id, 'alasan' => 'Pasien tidak sadar pasca kecelakaan lalu lintas', 'pengantar_nama' => 'Budi',
            'pengantar_hubungan' => 'Warga', 'pernyataan' => 1,
        ]);
        $this->assertStringStartsWith('https://satusehat.kemkes.go.id/simulasi/rekammedis/', $res->headers->get('Location'));
        $akses = SsrmeAkses::firstOrFail();
        $this->assertSame(['darurat', 'dibuka', 'Budi'], [$akses->jenis, $akses->status, $akses->pengantar_nama]);
        foreach (['chl', 'shl'] as $ep) {
            $this->assertSame('EMERGENCY', json_decode(SatuSehatLog::where('endpoint', "ssrme/v2/ntl/$ep")->value('request'), true)['type_medical_summary']);
        }
        $this->assertStringContainsString('DARURAT', AuditLog::where('aksi', 'buka_darurat')->value('keterangan'));
        $this->actingAs($perawat)->get(route('ssrme.index', $this->pasien))->assertSee('Darurat')->assertSee('Pengantar: Budi (Warga)');
    }

    public function test_galat_ssrme_dan_hak_akses(): void
    {
        // Dokter tidak terdaftar di organisasi (aturan simulator: ID berakhiran 0)
        $this->dokter->update(['ihs_number' => 'N10000000010']);
        $this->actingAs($this->dr)->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak terdaftar sebagai organization'));
        $this->assertSame('gagal', SsrmeAkses::firstOrFail()->status);

        // Nakes ber-id UUID (aturan simulator: NIK berakhiran 55) tersimpan utuh, tidak memicu galat tanpa pesan
        $this->dokter->update(['ihs_number' => null, 'nik' => '3201000000000155']);
        $this->actingAs($this->dr)->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(36, strlen($this->dokter->fresh()->ihs_number));

        // NIK pasien kosong → tidak bisa dicari ID SATUSEHAT-nya
        $tanpaNik = Pasien::create(['no_rm' => '000002', 'nama' => 'Tanpa NIK', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $this->actingAs($this->dr)->post(route('ssrme.consent', $tanpaNik), ['dokter_id' => $this->dokter->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'NIK pasien'));

        $this->actingAs($this->user('kasir'))->get(route('ssrme.index', $this->pasien))->assertForbidden();
        $this->actingAs($this->user('pendaftaran'))->post(route('ssrme.consent', $this->pasien), ['dokter_id' => $this->dokter->id])->assertForbidden();

        Outlet::aktif()->update(['pengaturan' => ['modul_satusehat' => false]]);
        $this->actingAs($this->dr)->get(route('ssrme.index', $this->pasien))->assertNotFound();
    }
}
