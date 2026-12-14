<?php

namespace Tests\Feature;

use App\Models\Asesmen;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AsesmenTest extends TestCase
{
    use RefreshDatabase;

    protected bool $wajibkanAsesmen = true;

    private Kunjungan $kunjungan;

    private Icd10 $icd;

    private User $dokter;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put(['asesmen_wajib' => '1']);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Asesmen', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1990-01-01',
            'penjamin_id' => $umum->id, 'alergi' => 'Amoksisilin', 'pekerjaan' => 'Guru']);
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
        $this->dokter = User::create(['name' => 'Dokter', 'username' => 'dok'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'dokter']);
        $this->actingAs(User::create(['name' => 'Loket', 'username' => 'lk'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'pendaftaran']))
            ->post('/pendaftaran', ['pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id, 'keluhan' => 'Demam 3 hari'])->assertSessionHasNoErrors();
        $this->kunjungan = Kunjungan::latest('id')->firstOrFail();
    }

    /** @return array<string, array<string, mixed>> */
    private function asesmenLengkap(): array
    {
        return [
            'riwayat' => ['rps' => 'Demam 3 hari', 'rpd' => 'tidak', 'alergi' => 'ya', 'alergi_ket' => 'Amoksisilin', 'merokok' => 'Tidak'],
            'psikososial' => ['psikologis' => ['Cemas'], 'mental' => 'Sadar & orientasi baik', 'ibadah' => 'ya', 'ibadah_ket' => 'Obat harus halal'],
            'fungsional' => ['aktivitas' => 'Mandiri'],
            'gizi' => ['bb_turun' => '1–5 kg', 'nafsu_makan' => 'Ya'],
            'fisik' => ['keadaan_umum' => 'Sedang', 'kesadaran' => 'Compos mentis', 'thoraks' => 'Tidak normal', 'thoraks_ket' => 'Ronkhi basah kasar'],
            'edukasi' => ['hambatan' => ['Tidak ada'], 'kebutuhan' => ['Obat-obatan', 'Tanda bahaya']],
            'rencana' => ['general_consent' => 'ya', 'hak_kewajiban' => 'ya'],
        ];
    }

    private function periksa(array $extra): TestResponse
    {
        return $this->actingAs($this->dokter)->put("/pemeriksaan/{$this->kunjungan->id}", $extra + [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'asesmen_form' => 1,
        ]);
    }

    public function test_form_menampilkan_asesmen_dengan_isian_otomatis_dari_data_pasien(): void
    {
        $this->actingAs($this->dokter)->get("/pemeriksaan/{$this->kunjungan->id}")->assertOk()
            ->assertSee('Asesmen awal rawat jalan')->assertSee('Skrining gizi (MST)')->assertSee('Semua normal')
            ->assertSee('Amoksisilin')->assertSee('Guru')
            ->assertSee('<datalist id="saran_riwayat_obat_rutin">', false)
            ->assertSee('Hari pertama haid terakhir', false);
    }

    public function test_selesai_ditolak_bila_asesmen_belum_lengkap_dan_tersimpan_bila_lengkap(): void
    {
        $sebagian = $this->asesmenLengkap();
        unset($sebagian['rencana']);
        $this->periksa(['aksi' => 'selesai', 'asesmen_awal' => $sebagian])->assertSessionHasErrors('asesmen_awal');
        $this->assertSame('menunggu', $this->kunjungan->fresh()->status);

        // Simpan draf boleh walau belum lengkap
        $this->periksa(['aksi' => 'simpan', 'asesmen_awal' => $sebagian])->assertSessionHasNoErrors();
        $this->assertLessThan(100, $this->kunjungan->fresh()->asesmenAwal->kelengkapan);

        // Isian liar dibuang: opsi di luar daftar & kunci tak dikenal
        $isian = $this->asesmenLengkap();
        $isian['fisik']['kesadaran'] = 'Compos mentis';
        $isian['riwayat']['hacker'] = '<script>';
        $isian['psikososial']['psikologis'][] = 'Bukan opsi';
        $this->periksa(['aksi' => 'selesai', 'asesmen_awal' => $isian])->assertSessionHasNoErrors();

        $as = $this->kunjungan->fresh()->asesmenAwal;
        $this->assertSame(100, $as->kelengkapan);
        $this->assertSame(2, $as->skor_gizi, 'MST: BB turun 1–5 kg (1) + nafsu makan turun (1)');
        $this->assertTrue($as->risikoGizi());
        $this->assertArrayNotHasKey('hacker', $as->data['riwayat']);
        $this->assertSame(['Cemas'], $as->data['psikososial']['psikologis']);
        $this->assertContains('Alergi: Amoksisilin', $as->temuan());

        $this->actingAs($this->dokter)->get("/rekam-medis/{$this->kunjungan->id}")->assertOk()
            ->assertSee('Asesmen awal rawat jalan')->assertSee('Ronkhi basah kasar')->assertSee('Risiko malnutrisi');
    }

    public function test_kewajiban_asesmen_bisa_dimatikan_per_outlet(): void
    {
        Setting::put(['asesmen_wajib' => '0']);
        $this->periksa(['aksi' => 'selesai'])->assertSessionHasNoErrors();
        $this->assertSame('kasir', $this->kunjungan->fresh()->status);
    }

    public function test_skor_dan_kelengkapan(): void
    {
        $this->assertNull(Asesmen::skorGizi([]));
        $this->assertSame(4, Asesmen::skorGizi(['gizi' => ['bb_turun' => '> 15 kg', 'nafsu_makan' => 'Tidak']]));
        $this->assertSame(0, Asesmen::kelengkapan([]));
        $this->assertSame(100, Asesmen::kelengkapan(Asesmen::bersihkan($this->asesmenLengkap())));
    }
}
