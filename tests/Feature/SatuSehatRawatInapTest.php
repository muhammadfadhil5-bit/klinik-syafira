<?php

namespace Tests\Feature;

use App\Models\Bed;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\RawatInap;
use App\Models\Ruang;
use App\Models\SatuSehatLog;
use App\Models\Tindakan;
use App\Models\User;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatRawatInap;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SatuSehatRawatInapTest extends TestCase
{
    use RefreshDatabase;

    private const ORG = '10000099';

    private Poli $poli;

    private Dokter $dokter;

    private User $drUser;

    private Penjamin $umum;

    private Pasien $pasien;

    private Ruang $vip;

    private Ruang $k3;

    private Obat $obat;

    private Tindakan $tindakan;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => self::ORG]);
        Outlet::aktif()->update(['rawat_inap' => true, 'kapasitas_tt' => 6, 'ss_org_id' => self::ORG]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->drUser = $this->user('dokter');
        $this->dokter = Dokter::create([
            'poli_id' => $this->poli->id,
            'nama' => 'dr. DPJP',
            'nik' => '3201000000000011',
            'tarif_konsul' => 100000,
            'user_id' => $this->drUser->id,
        ]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create([
            'no_rm' => 'A-000001',
            'nik' => '3201000000000123',
            'nama' => 'Budi Rawat',
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '1980-01-01',
            'penjamin_id' => $this->umum->id,
        ]);
        $this->vip = Ruang::create(['kode' => 'VIP', 'nama' => 'Anggrek', 'kelas' => 'vip', 'tarif_harian' => 500000]);
        $this->vip->beds()->create(['kode' => 'VIP-1']);
        $this->k3 = Ruang::create(['kode' => 'K3', 'nama' => 'Mawar', 'kelas' => '3', 'tarif_harian' => 200000]);
        $this->k3->beds()->createMany([['kode' => 'K3-1'], ['kode' => 'K3-2']]);
        $this->obat = Obat::create([
            'kode' => 'OB1',
            'nama' => 'Ceftriaxone 1 g',
            'kfa_kode' => '93000001',
            'satuan' => 'Vial',
            'harga_beli' => 20000,
            'harga_jual' => 50000,
            'stok' => 0,
        ]);
        $this->obat->mutasi(20, 'masuk', 'Stok awal');
        $this->tindakan = Tindakan::create(['kode' => 'T1', 'nama' => 'Injeksi IV', 'icd9_kode' => '99.29', 'tarif' => 50000]);
        $this->icd = Icd10::create(['kode' => 'A09', 'nama' => 'Diare dan gastroenteritis']);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'username' => $role.uniqid(),
            'email' => uniqid().'@t.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }

    private function admisi(Bed $bed, array $extra = []): RawatInap
    {
        $this->actingAs($this->user('pendaftaran'))->post('/rawat-inap', $extra + [
            'pasien_id' => $this->pasien->id,
            'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id,
            'bed_id' => $bed->id,
            'asal' => 'igd',
            'diagnosa_masuk' => 'GEA dehidrasi sedang',
        ])->assertSessionHasNoErrors();

        return RawatInap::latest('id')->firstOrFail();
    }

    /** @return array<int, array<string, mixed>> */
    private function payload(string $resource, string $method = 'POST'): array
    {
        return SatuSehatLog::where('endpoint', 'like', $resource.'%')
            ->where('method', $method)
            ->orderBy('id')
            ->get()
            ->map(fn ($l) => json_decode($l->request, true))
            ->all();
    }

    public function test_alur_lengkap_bridging_satusehat_rawat_inap(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $bedAwal = $this->k3->beds->first();
        $ri = $this->admisi($bedAwal);

        // 1. Admisi otomatis mengirim Location (Ward + Bed) dan Encounter IMP in-progress
        $this->assertSame('berjalan', $ri->ss_status, (string) $ri->ss_error);
        $this->assertNotNull($ri->ss_encounter_id);
        $this->assertNotNull($this->k3->fresh()->ss_location_id);
        $this->assertNotNull($bedAwal->fresh()->ss_location_id);

        [$encAwal] = $this->payload('Encounter', 'POST');
        $this->assertSame('IMP', $encAwal['class']['code']);
        $this->assertSame('in-progress', $encAwal['status']);
        $this->assertSame('emd', $encAwal['hospitalization']['admitSource']['coding'][0]['code']);
        $this->assertSame('Location/'.$bedAwal->fresh()->ss_location_id, $encAwal['location'][0]['location']['reference']);

        // 2. CPPT dengan tanda vital otomatis menyinkronkan Observation
        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/cppt", [
            'profesi' => 'perawat',
            'waktu' => now()->format('Y-m-d H:i'),
            'tekanan_darah' => '120/80',
            'nadi' => 84,
            'suhu' => 37.2,
            'subjektif' => 'Keluhan membaik',
        ])->assertSessionHasNoErrors();

        $ri->refresh();
        $this->assertCount(4, $ri->ss_resources['observation']);

        // 3. Pindah kamar memperbarui Encounter.location via PUT
        $bedVip = $this->vip->beds->first();
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/pindah", [
            'bed_id' => $bedVip->id,
            'alasan' => 'Naik kelas',
        ])->assertSessionHasNoErrors();

        $puts = $this->payload('Encounter/', 'PUT');
        $this->assertCount(1, $puts);
        $this->assertCount(2, $puts[0]['location']);
        $this->assertSame('completed', $puts[0]['location'][0]['status']);
        $this->assertSame('active', $puts[0]['location'][1]['status']);

        // 4. Order tindakan (ICD-9-CM) & obat (KFA), lalu pulang → terkirim lengkap
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", [
            'jenis' => 'tindakan',
            'tanggal' => today()->toDateString(),
            'tindakan_id' => $this->tindakan->id,
            'qty' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", [
            'jenis' => 'obat',
            'tanggal' => today()->toDateString(),
            'obat_id' => $this->obat->id,
            'qty' => 2,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/pulang", [
            'cara_pulang' => 'membaik',
            'icd10_id' => $this->icd->id,
            'resume' => 'Pasien membaik setelah rehidrasi dan antibiotik.',
            'obat_pulang' => 'Oralit bila perlu',
            'instruksi_pulang' => 'Minum cukup air',
            'tanggal_kontrol' => today()->addDays(5)->toDateString(),
        ])->assertSessionHasNoErrors();

        $ri->refresh();
        $this->assertSame('terkirim', $ri->ss_status, (string) $ri->ss_error);
        $this->assertCount(1, $ri->ss_resources['procedure']);
        $this->assertCount(1, $ri->ss_resources['medication']);
        $this->assertCount(1, $ri->ss_resources['medication_request']);
        $this->assertCount(1, $ri->ss_resources['medication_dispense']);
        $this->assertNotEmpty($ri->ss_resources['condition']);
        $this->assertNotEmpty($ri->ss_resources['composition']);
        $this->assertTrue($ri->ss_resources['finished']);

        $encAkhir = collect($this->payload('Encounter/', 'PUT'))->last();
        $this->assertSame('finished', $encAkhir['status']);
        $this->assertSame('Condition/'.$ri->ss_resources['condition'], $encAkhir['diagnosis'][0]['condition']['reference']);
        $this->assertSame('home', $encAkhir['hospitalization']['dischargeDisposition']['coding'][0]['code']);

        [$comp] = $this->payload('Composition', 'POST');
        // Playbook Rawat Inap bab 30 (Tabel 37): tipe 34105-7 dan bagian resmi
        $this->assertSame(['http://loinc.org', '34105-7', 'Hospital Discharge summary'], array_values($comp['type']['coding'][0]));
        $kodeBagian = array_map(fn ($s) => $s['code']['coding'][0]['code'], $comp['section']);
        $this->assertContains('TK000004', $kodeBagian, 'diagnosis');
        $this->assertContains('8648-8', $kodeBagian, 'perjalanan kunjungan');
        $this->assertNotContains('10183-2', $kodeBagian, 'kode di luar Playbook tidak dipakai lagi');
        $farmasi = collect($comp['section'])->first(fn ($s) => $s['code']['coding'][0]['code'] === 'TK000013');
        $this->assertContains('75311-1', array_map(fn ($s) => $s['code']['coding'][0]['code'], $farmasi['section']), 'obat pulang');

        [$mr] = $this->payload('MedicationRequest', 'POST');
        $this->assertSame('inpatient', $mr['category'][0]['coding'][0]['code']);

        [$md] = $this->payload('MedicationDispense', 'POST');
        $this->assertSame('inpatient', $md['category']['coding'][0]['code']);

        // 5. Idempoten: kirim ulang tidak membuat resource baru
        $jumlahPost = SatuSehatLog::where('method', 'POST')->count();
        app(SatuSehatRawatInap::class)->kirim($ri);
        $this->assertSame($jumlahPost, SatuSehatLog::where('method', 'POST')->count());

        // 6. Halaman detail & daftar rawat inap menampilkan status SATUSEHAT
        $this->actingAs($this->drUser)->get("/rawat-inap/{$ri->id}")
            ->assertOk()
            ->assertSee('SATUSEHAT')
            ->assertSee('Terkirim lengkap');
        $this->actingAs($this->drUser)->get('/rawat-inap?tab=pulang')
            ->assertOk()
            ->assertSee('Terkirim lengkap');
    }

    public function test_admisi_dari_rawat_jalan_menautkan_part_of_encounter(): void
    {
        $k = Kunjungan::create([
            'no_registrasi' => 'REG-A-001',
            'pasien_id' => $this->pasien->id,
            'poli_id' => $this->poli->id,
            'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id,
            'tanggal' => today(),
            'no_antrian' => 1,
            'status' => 'selesai',
            'ss_status' => 'terkirim',
            'ss_encounter_id' => 'enc-rj-12345',
        ]);

        $ri = $this->admisi($this->k3->beds->first(), ['kunjungan_id' => $k->id, 'asal' => 'poli']);
        $this->assertSame('berjalan', $ri->ss_status);

        [$enc] = $this->payload('Encounter', 'POST');
        $this->assertSame('Encounter/enc-rj-12345', $enc['partOf']['reference']);
    }

    private function kunjunganPoliBelumFinal(string $reg, int $no, string $status = 'dipanggil'): Kunjungan
    {
        return Kunjungan::create([
            'no_registrasi' => $reg, 'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'tanggal' => today(), 'no_antrian' => $no, 'status' => $status,
        ]);
    }

    /**
     * Spec penyelesaian T2, skenario 4 (keputusan PT-5 opsi b): rawat inap diklik sebelum pemeriksaan poli selesai.
     * Admisi wajib memuat diagnosa ICD-10; kunjungan poli tetap dikirim dengan diagnosa itu (Encounter.diagnosis wajib menurut Playbook),
     * tanpa data klinis yang tidak pernah diisi dokter.
     */
    public function test_admisi_sebelum_pemeriksaan_poli_selesai_mengirim_kunjungan_poli_dengan_diagnosa_masuk(): void
    {
        $this->icd->update(['nama_resmi' => 'Diarrhoea and gastroenteritis of presumed infectious origin']);
        $k = $this->kunjunganPoliBelumFinal('REG-A-002', 2);
        $this->assertNull($k->fresh()->pemeriksaan, 'dokter belum mengisi atau menyelesaikan pemeriksaan');

        $ri = $this->admisi($this->k3->beds->first(), ['kunjungan_id' => $k->id, 'asal' => 'poli', 'icd10_masuk_id' => $this->icd->id]);

        $k = $k->fresh();
        $this->assertSame($this->icd->id, $ri->icd10_masuk_id);
        $this->assertSame('selesai', $k->status, 'kunjungan poli ikut ditutup oleh admisi');
        $this->assertNull($k->pemeriksaan, 'tanpa rekam medis final');
        $this->assertSame(0, $k->diagnosas()->count(), 'diagnosa admisi tidak disimpan sebagai diagnosa dokter');
        $this->assertSame('sebagian', $k->ss_status, (string) $k->ss_error);
        $this->assertNotNull($k->ss_encounter_id, 'Encounter kunjungan poli terkirim');
        $this->assertStringContainsString('diagnosa dari admisi', (string) $k->ss_error);

        $encounters = $this->payload('Encounter', 'POST');
        $this->assertCount(2, $encounters, 'Encounter poli lebih dulu, lalu Encounter rawat inap');
        $this->assertSame(['REG-A-002', 'AMB'], [$encounters[0]['identifier'][0]['value'], $encounters[0]['class']['code']]);
        $this->assertSame('Encounter/'.$k->ss_encounter_id, $encounters[1]['partOf']['reference'], 'rawat inap menautkan kunjungan poli sebagai induk');
        $this->assertSame('berjalan', $ri->fresh()->ss_status);

        $condition = $this->payload('Condition');
        $this->assertCount(1, $condition);
        $this->assertSame(['A09', 'Diarrhoea and gastroenteritis of presumed infectious origin'], [$condition[0]['code']['coding'][0]['code'], $condition[0]['code']['coding'][0]['display']]);

        $selesai = $this->payload('Encounter', 'PUT');
        $this->assertCount(1, $selesai);
        $this->assertSame('finished', $selesai[0]['status']);
        $this->assertSame('Diarrhoea and gastroenteritis of presumed infectious origin', $selesai[0]['diagnosis'][0]['condition']['display']);
        $this->assertSame(['AD', 'Admission diagnosis'], [$selesai[0]['diagnosis'][0]['use']['coding'][0]['code'], $selesai[0]['diagnosis'][0]['use']['coding'][0]['display']], 'diagnosa dari admisi berperan Admission diagnosis');

        $permintaan = $this->payload('ServiceRequest');
        $this->assertEqualsCanonicalizing(['737481003', 'spri'], array_map(fn ($s) => $s['code']['coding'][0]['code'], $permintaan));
        foreach ($permintaan as $sr) {
            $this->assertSame('A09', $sr['reasonCode'][0]['coding'][0]['code']);
        }
        $this->assertSame([], $this->payload('Observation'), 'tanpa pemeriksaan tidak ada tanda vital');

        $sebelum = SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count();
        app(SatuSehatService::class)->kirimKunjungan($k);
        $this->assertSame($sebelum, SatuSehatLog::whereIn('method', ['POST', 'PUT'])->count(), 'kirim ulang tidak membuat data ganda');
    }

    public function test_admisi_dari_poli_yang_belum_final_mewajibkan_diagnosa_masuk_icd10(): void
    {
        $k = $this->kunjunganPoliBelumFinal('REG-A-004', 4);
        $this->actingAs($this->user('dokter'))->get('/rawat-inap/admisi?kunjungan_id='.$k->id)->assertOk()->assertSee('Diagnosa masuk (ICD-10)');

        $this->actingAs($this->user('pendaftaran'))->post('/rawat-inap', [
            'pasien_id' => $this->pasien->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'bed_id' => $this->k3->beds->first()->id,
            'asal' => 'poli', 'diagnosa_masuk' => 'GEA', 'kunjungan_id' => $k->id,
        ])->assertSessionHasErrors('icd10_masuk_id');
        $this->assertNull(RawatInap::first(), 'admisi ditolak, tidak ada yang tersimpan');
        $this->assertSame('dipanggil', $k->fresh()->status);
    }

    public function test_diagnosa_masuk_icd10_tidak_diwajibkan_untuk_admisi_langsung_atau_kunjungan_yang_tidak_ditutup(): void
    {
        $this->admisi($this->k3->beds->first(), ['asal' => 'langsung']);

        $kasir = $this->kunjunganPoliBelumFinal('REG-A-005', 5, 'kasir');
        $this->actingAs($this->user('dokter'))->get('/rawat-inap/admisi?kunjungan_id='.$kasir->id)->assertOk()->assertDontSee('Diagnosa masuk (ICD-10)');
        $this->actingAs($this->user('pendaftaran'))->post('/rawat-inap', [
            'pasien_id' => $this->pasien->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id, 'bed_id' => $this->k3->beds->get(1)->id,
            'asal' => 'poli', 'diagnosa_masuk' => 'GEA', 'kunjungan_id' => $kasir->id,
        ])->assertSessionDoesntHaveErrors('icd10_masuk_id');
    }

    /** Kunjungan yang sudah ditutup admisi sebelum ada diagnosa masuk (data lama): tetap dikirim, Encounter dibiarkan berjalan. */
    public function test_kunjungan_lama_ditutup_admisi_tanpa_diagnosa_tetap_dikirim_tanpa_menyelesaikan_encounter(): void
    {
        $k = $this->kunjunganPoliBelumFinal('REG-A-003', 3, 'selesai');
        RawatInap::create(['pasien_id' => $k->pasien_id, 'dokter_id' => $k->dokter_id, 'penjamin_id' => $k->penjamin_id, 'kunjungan_id' => $k->id, 'asal' => 'poli',
            'diagnosa_masuk' => 'Data lama', 'no_ranap' => 'RI-LAMA-1', 'masuk_at' => now(), 'status' => 'batal', 'ss_status' => 'batal', 'user_id' => $this->drUser->id]);

        app(SatuSehatService::class)->kirimKunjungan($k->fresh());

        $k = $k->fresh();
        $this->assertSame('sebagian', $k->ss_status);
        $this->assertStringContainsString('belum ada diagnosa', (string) $k->ss_error);
        $this->assertSame('in-progress', $this->payload('Encounter', 'POST')[0]['status']);
        $this->assertSame([], $this->payload('Encounter', 'PUT'), 'server menolak Encounter finished tanpa diagnosis');
        foreach ($this->payload('ServiceRequest') as $sr) {
            $this->assertArrayNotHasKey('reasonCode', $sr);
        }
        $this->assertSame([], $this->payload('Condition'));
    }

    public function test_kunjungan_poli_belum_final_tanpa_admisi_tetap_ditolak(): void
    {
        $k = Kunjungan::create([
            'no_registrasi' => 'REG-A-003', 'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id,
            'penjamin_id' => $this->umum->id, 'tanggal' => today(), 'no_antrian' => 3, 'status' => 'dipanggil',
        ]);

        $this->expectException(SatuSehatException::class);
        $this->expectExceptionMessage('belum difinalisasi');
        app(SatuSehatService::class)->kirimKunjungan($k);
    }

    /**
     * Pasien rawat inap yang meninggal setelah $jam jam; mengembalikan dischargeDisposition pada Encounter yang diselesaikan.
     *
     * @return array<string, mixed>
     */
    private function meninggalSetelahJam(int $jam): array
    {
        $ri = $this->admisi($this->k3->beds->first());
        $ri->update(['masuk_at' => now()->subHours($jam)]);
        $ri->kamars()->update(['mulai' => $ri->masuk_at]);

        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/pulang", [
            'cara_pulang' => 'meninggal', 'icd10_id' => $this->icd->id, 'resume' => 'Meninggal dunia',
        ])->assertSessionHasNoErrors();

        $selesai = collect($this->payload('Encounter', 'PUT'))->first(fn ($e) => $e['status'] === 'finished');
        $this->assertNotNull($selesai, 'Encounter rawat inap diselesaikan');

        return $selesai['hospitalization']['dischargeDisposition'];
    }

    /** Spec Tahap 1 A1 (Playbook Rawat Inap bab 27, Tabel 35): meninggal kurang dari 48 jam. */
    public function test_pasien_rawat_inap_meninggal_kurang_dari_48_jam_memakai_exp_lt48h(): void
    {
        $disposisi = $this->meninggalSetelahJam(20);

        $this->assertSame(['system' => 'http://terminology.kemkes.go.id/CodeSystem/discharge-disposition', 'code' => 'exp-lt48h', 'display' => 'Meninggal <48 jam'], $disposisi['coding'][0]);
        $this->assertSame('Meninggal', $disposisi['text']);
    }

    public function test_pasien_rawat_inap_meninggal_48_jam_atau_lebih_memakai_exp_gt48h(): void
    {
        $this->assertSame(['exp-gt48h', 'Meninggal >48 jam'], array_values(array_intersect_key($this->meninggalSetelahJam(72)['coding'][0], ['code' => 1, 'display' => 1])));
    }

    public function test_tepat_48_jam_dihitung_sebagai_exp_gt48h(): void
    {
        $this->assertSame('exp-gt48h', $this->meninggalSetelahJam(48)['coding'][0]['code']);
    }

    public function test_kode_exp_lama_tidak_pernah_dikirim(): void
    {
        $this->meninggalSetelahJam(5);

        foreach ($this->payload('Encounter', 'PUT') as $e) {
            $this->assertNotSame('exp', $e['hospitalization']['dischargeDisposition']['coding'][0]['code'] ?? null);
        }
    }

    public function test_waktu_masuk_atau_keluar_kosong_tidak_mengirim_kode_meninggal_dan_alasan_tercatat(): void
    {
        $ri = $this->admisi($this->k3->beds->first());
        $ri->update(['status' => 'pulang', 'cara_pulang' => 'meninggal', 'icd10_id' => $this->icd->id, 'keluar_at' => null]);

        $tidakAda = new \ReflectionMethod(SatuSehatRawatInap::class, 'kodeMeninggal');
        $kode = $tidakAda->invoke(app(SatuSehatRawatInap::class), $ri->fresh());

        $this->assertSame('oth', $kode[1], 'pilihan resmi Lain-lain, bukan kode exp tebakan');
        $log = SatuSehatLog::where('method', 'SKIP')->latest('id')->first();
        $this->assertStringContainsString('waktu masuk atau waktu keluar rawat inap kosong', $log->message);
        $this->assertNull($log->http_status);
        $this->assertSame($ri->kunjungan_id, $log->kunjungan_id);
    }

    public function test_tanpa_kode_kfa_atau_icd9_status_sebagian_lalu_dilengkapi_manual(): void
    {
        $this->obat->update(['kfa_kode' => null]);
        $this->tindakan->update(['icd9_kode' => null]);

        $ri = $this->admisi($this->k3->beds->first());
        $perawat = $this->user('perawat');
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", [
            'jenis' => 'tindakan',
            'tanggal' => today()->toDateString(),
            'tindakan_id' => $this->tindakan->id,
            'qty' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($perawat)->post("/rawat-inap/{$ri->id}/order", [
            'jenis' => 'obat',
            'tanggal' => today()->toDateString(),
            'obat_id' => $this->obat->id,
            'qty' => 1,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/pulang", [
            'cara_pulang' => 'sembuh',
            'icd10_id' => $this->icd->id,
            'resume' => 'Sembuh',
        ])->assertSessionHasNoErrors();

        $ri->refresh();
        $this->assertSame('sebagian', $ri->ss_status);
        $this->assertStringContainsString('kode KFA kosong', (string) $ri->ss_error);
        $this->assertStringContainsString('kode ICD-9-CM kosong', (string) $ri->ss_error);
        $this->actingAs($this->drUser)->get("/rawat-inap/{$ri->id}")
            ->assertOk()
            ->assertSee('Sinkron SATUSEHAT');

        // Lengkapi kode, lalu kirim ulang manual dari tombol rawat inap
        $this->obat->update(['kfa_kode' => '93000001']);
        $this->tindakan->update(['icd9_kode' => '99.29']);
        $this->actingAs($this->drUser)->post("/rawat-inap/{$ri->id}/satusehat")->assertSessionHas('success');

        $ri->refresh();
        $this->assertSame('terkirim', $ri->ss_status);
        $this->assertNull($ri->ss_error);
        $this->assertCount(1, $ri->ss_resources['procedure']);
        $this->assertCount(1, $ri->ss_resources['medication_dispense']);
    }

    public function test_batal_admisi_membatalkan_encounter_satusehat(): void
    {
        $ri = $this->admisi($this->k3->beds->first());
        $this->assertNotNull($ri->ss_encounter_id);

        $this->actingAs($this->user('perawat'))->post("/rawat-inap/{$ri->id}/batal")->assertRedirect('/rawat-inap');

        $ri->refresh();
        $this->assertSame('batal', $ri->status);
        $this->assertSame('batal', $ri->ss_status);

        $puts = $this->payload('Encounter/', 'PUT');
        $this->assertCount(1, $puts);
        $this->assertSame('cancelled', $puts[0]['status']);
    }

    public function test_halaman_satusehat_kirim_semua_dan_pemetaan_lokasi_ruang_bed(): void
    {
        // Episode lama / hasil seeder dengan ss_status null tetap tampil dan dapat dikirim massal
        $bed = $this->k3->beds->first();
        $ri = RawatInap::create([
            'no_ranap' => 'RI-A-990001',
            'pasien_id' => $this->pasien->id,
            'penjamin_id' => $this->umum->id,
            'dokter_id' => $this->dokter->id,
            'bed_id' => $bed->id,
            'asal' => 'poli',
            'diagnosa_masuk' => 'Observasi febris',
            'masuk_at' => now()->subDay(),
            'status' => 'dirawat',
            'ss_status' => null,
        ]);
        $ri->kamars()->create(['bed_id' => $bed->id, 'kelas' => $this->k3->kelas, 'tarif_harian' => $this->k3->tarif_harian, 'mulai' => $ri->masuk_at, 'alasan' => 'Admisi']);

        $this->actingAs($this->drUser)->get('/satusehat')
            ->assertOk()
            ->assertSee('RI-A-990001')
            ->assertSee('Belum dikirim');

        $this->actingAs($this->drUser)->post('/satusehat/kirim-semua')->assertSessionHas('success');
        $this->assertSame('berjalan', $ri->fresh()->ss_status);

        // Pemetaan Location Ruang & Bed di halaman referensi SATUSEHAT
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/satusehat/referensi')
            ->assertOk()
            ->assertSee('Ruang &amp; Bed Rawat Inap', false)
            ->assertSee('Anggrek')
            ->assertSee('VIP-1');

        $bedVip = $this->vip->beds->first();
        $this->actingAs($admin)->put('/satusehat/referensi', [
            'lokasi_ruang' => [$this->vip->id => 'loc-ward-vip'],
            'lokasi_bed' => [$bedVip->id => 'loc-bed-vip-1'],
        ])->assertSessionHas('success');
        $this->assertSame('loc-ward-vip', $this->vip->fresh()->ss_location_id);
        $this->assertSame('loc-bed-vip-1', $bedVip->fresh()->ss_location_id);

        // Sinkron referensi otomatis membuat Location untuk bed yang belum terpetakan
        $bedK3Dua = $this->k3->beds[1];
        $this->assertNull($bedK3Dua->ss_location_id);
        $this->actingAs($admin)->post('/satusehat/referensi/sinkron')->assertSessionHas('success');
        $this->assertNotNull($bedK3Dua->fresh()->ss_location_id);
    }
}
