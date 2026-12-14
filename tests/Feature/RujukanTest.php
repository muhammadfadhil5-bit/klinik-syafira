<?php

namespace Tests\Feature;

use App\Models\BpjsLog;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RujukanTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;
    private Dokter $dokter;
    private Penjamin $bpjs;
    private Penjamin $umum;
    private Pasien $pasien;
    private Icd10 $hipertensi;
    private Icd10 $tb;
    private User $dr;

    protected function setUp(): void
    {
        parent::setUp();
        config(['bpjs.mode' => 'simulasi', 'bpjs.auto_sync' => true]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum', 'kd_poli_bpjs' => '001']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'kd_dokter_bpjs' => '100001', 'tarif_konsul' => 50000]);
        $this->bpjs = Penjamin::create(['nama' => 'BPJS Kesehatan', 'jenis' => 'bpjs']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => '000001', 'nama' => 'Siti Aminah', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1960-03-04',
            'penjamin_id' => $this->bpjs->id, 'no_kartu' => '0001234567891']);
        $this->hipertensi = Icd10::create(['kode' => 'I10', 'nama' => 'Hipertensi esensial', 'non_spesialis' => true]);
        $this->tb = Icd10::create(['kode' => 'A15.0', 'nama' => 'Tuberkulosis paru', 'non_spesialis' => false]);
        $this->dr = User::create(['name' => 'dr', 'username' => 'dr', 'email' => 'dr@t.test', 'password' => 'password', 'role' => 'dokter']);
    }

    private function daftar(?Penjamin $pj = null): Kunjungan
    {
        $pj ??= $this->bpjs;
        $u = User::create(['name' => 'l', 'username' => 'l'.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => 'pendaftaran']);
        $this->actingAs($u)->post('/pendaftaran', ['pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $pj->id]);
        return Kunjungan::latest('id')->first();
    }

    private function periksa(Kunjungan $k, Icd10 $dx, array $rujukan, string $aksi = 'selesai')
    {
        return $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", [
            'tekanan_darah' => '170/100', 'subjektif' => 'Pusing', 'tindak_lanjut' => 'rujuk',
            'diagnosa' => [['icd10_id' => $dx->id, 'jenis' => 'primer']], 'rujukan' => $rujukan + ['tujuan_perawatan' => 'rawat_jalan'], 'aksi' => $aksi,
        ]);
    }

    private function rujukanBpjs(array $extra = []): array
    {
        return $extra + ['jenis' => 'spesialis', 'kd_spesialis' => 'JAN', 'nm_spesialis' => 'JANTUNG', 'kd_subspesialis' => '56',
            'nm_subspesialis' => 'JANTUNG DAN PEMBULUH DARAH', 'kd_sarana' => '', 'kd_ppk' => '0114R001', 'nm_ppk' => 'RSUD KOTA CONTOH',
            'alamat_ppk' => 'Jl. Merdeka No. 1', 'tgl_est_rujuk' => today()->addDay()->toDateString(), 'kd_tacc' => '-1', 'catatan' => 'Mohon evaluasi'];
    }

    public function test_referensi_dan_cari_faskes_rujukan(): void
    {
        $k = $this->daftar();
        $this->actingAs($this->dr)->getJson('/bpjs/ref-rujukan/spesialis')->assertOk()->assertJsonFragment(['kdSpesialis' => 'JAN']);
        $this->actingAs($this->dr)->getJson('/bpjs/ref-rujukan/subspesialis?kode=JAN')->assertOk()->assertJsonFragment(['kdSubSpesialis' => '56']);
        $this->actingAs($this->dr)->getJson('/bpjs/ref-rujukan/khusus')->assertOk()->assertJsonFragment(['kdKhusus' => 'HDL']);

        $this->actingAs($this->dr)->getJson("/bpjs/faskes-rujukan/{$k->id}?jenis=spesialis&tgl=".today()->addDay()->toDateString().'&kd_subspesialis=56&kd_sarana=')
            ->assertOk()->assertJsonCount(3)->assertJsonFragment(['kdppk' => '0114R001']);
        $this->actingAs($this->dr)->getJson("/bpjs/faskes-rujukan/{$k->id}?jenis=spesialis&tgl=".today()->toDateString().'&kd_subspesialis=999')
            ->assertOk()->assertJsonCount(0);
        $this->actingAs($this->dr)->getJson("/bpjs/faskes-rujukan/{$k->id}?jenis=spesialis&tgl=".today()->toDateString())->assertStatus(422);
    }

    public function test_rujukan_bpjs_terkirim_bersama_kunjungan(): void
    {
        $k = $this->daftar();
        $this->periksa($k, $this->tb, $this->rujukanBpjs())->assertSessionHasNoErrors()->assertSessionMissing('error');

        $r = $k->fresh()->rujukan;
        $this->assertSame('terkirim', $r->status);
        $this->assertSame($k->fresh()->bpjs_no_kunjungan, $r->no_rujukan);
        $this->assertSame(today()->addDays(91)->toDateString(), $r->tgl_akhir_rujuk->toDateString());

        $req = BpjsLog::where('method', 'POST')->where('endpoint', 'kunjungan')->first()->request;
        $this->assertSame('4', $req['kdStatusPulang']);
        $this->assertSame('0114R001', $req['rujukLanjut']['kdppk']);
        $this->assertSame('56', $req['rujukLanjut']['subSpesialis']['kdSubSpesialis1']);
        $this->assertSame(today()->addDay()->format('d-m-Y'), $req['rujukLanjut']['tglEstRujuk']);
        $this->assertNull($req['rujukLanjut']['khusus']);
        $this->assertSame(-1, $req['kdTacc']);

        $this->actingAs($this->dr)->get("/rujukan/{$r->id}/cetak")->assertOk()->assertSee('RSUD KOTA CONTOH')->assertSee('JANTUNG DAN PEMBULUH DARAH')->assertSee($r->no_rujukan);
        $this->actingAs($this->dr)->get('/rujukan')->assertOk()->assertSee('Siti Aminah');
    }

    public function test_diagnosa_non_spesialistik_wajib_tacc(): void
    {
        $k = $this->daftar();
        $this->periksa($k, $this->hipertensi, $this->rujukanBpjs())->assertSessionHasErrors('rujukan.kd_tacc');
        $this->periksa($k, $this->hipertensi, $this->rujukanBpjs(['kd_tacc' => '2']))->assertSessionHasErrors('rujukan.alasan_tacc');
        $this->assertNull($k->fresh()->rujukan);

        $this->periksa($k, $this->hipertensi, $this->rujukanBpjs(['kd_tacc' => '2', 'alasan_tacc' => '>= 55 Tahun']))->assertSessionHasNoErrors();
        $req = BpjsLog::where('endpoint', 'kunjungan')->first()->request;
        $this->assertSame(2, $req['kdTacc']);
        $this->assertSame('>= 55 Tahun', $req['alasanTacc']);
    }

    public function test_validasi_wajib_faskes_dan_masa_berlaku_tapi_draft_boleh_kosong(): void
    {
        $k = $this->daftar();
        $this->periksa($k, $this->tb, $this->rujukanBpjs(['kd_ppk' => '', 'nm_ppk' => '']))->assertSessionHasErrors(['rujukan.kd_ppk', 'rujukan.nm_ppk']);
        $this->periksa($k, $this->tb, $this->rujukanBpjs(['tgl_est_rujuk' => today()->addDays(120)->toDateString()]))->assertSessionHasErrors('rujukan.tgl_est_rujuk');
        $this->periksa($k, $this->tb, $this->rujukanBpjs(['kd_subspesialis' => '']))->assertSessionHasErrors('rujukan.kd_subspesialis');

        // Simpan draf diperbolehkan tanpa faskes
        $this->periksa($k, $this->tb, ['jenis' => 'spesialis', 'kd_spesialis' => 'JAN'], 'simpan')->assertSessionHasNoErrors();
        $this->assertSame('draft', $k->fresh()->rujukan->status);

        // Ubah tindak lanjut ke pulang menghapus draf rujukan
        $this->actingAs($this->dr)->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'aksi' => 'simpan']);
        $this->assertNull($k->fresh()->rujukan);
    }

    public function test_rujukan_khusus_hemodialisa(): void
    {
        $k = $this->daftar();
        $this->periksa($k, $this->tb, ['jenis' => 'khusus', 'kd_khusus' => 'HDL', 'nm_khusus' => 'HEMODIALISA', 'kd_ppk' => '0114R002',
            'nm_ppk' => 'RS UMUM SEJAHTERA', 'tgl_est_rujuk' => today()->toDateString(), 'kd_tacc' => '-1'])->assertSessionHasNoErrors();
        $req = BpjsLog::where('endpoint', 'kunjungan')->first()->request;
        $this->assertSame('HDL', $req['rujukLanjut']['khusus']['kdKhusus']);
        $this->assertNull($req['rujukLanjut']['subSpesialis']);
        $this->assertSame('HEMODIALISA', $k->fresh()->rujukan->tujuanLabel());
    }

    public function test_rujukan_pasien_umum_manual_tanpa_bpjs(): void
    {
        $this->pasien->update(['penjamin_id' => $this->umum->id]);
        $k = $this->daftar($this->umum);
        $this->periksa($k, $this->hipertensi, ['nm_spesialis' => 'Poli Jantung', 'nm_ppk' => 'RS Swasta Sehat', 'tgl_est_rujuk' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        $r = $k->fresh()->rujukan;
        $this->assertSame('manual', $r->jenis);
        $this->assertSame('lokal', $r->status);
        $this->assertDatabaseCount('bpjs_logs', 0);
        $this->actingAs($this->dr)->get("/rujukan/{$r->id}/cetak")->assertOk()->assertSee('RS Swasta Sehat')->assertDontSee('BPJS KESEHATAN');
    }
}
