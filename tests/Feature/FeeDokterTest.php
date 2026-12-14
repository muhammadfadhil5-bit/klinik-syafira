<?php

namespace Tests\Feature;

use App\Http\Controllers\Erp\SdmController;
use App\Models\Dokter;
use App\Models\FeeDokterTindakan;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Setting;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeeDokterTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $drA;

    private Dokter $drB;

    private Penjamin $umum;

    private Tindakan $nebu;

    private Tindakan $jahit;

    private Tindakan $gds;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put(['nama_klinik' => 'Klinik Uji', 'biaya_admin' => 0]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->drA = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Ani', 'tarif_konsul' => 50000, 'jasa_konsul_persen' => 40, 'jasa_tindakan_persen' => 10]);
        $this->drB = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Budi', 'tarif_konsul' => 50000, 'jasa_konsul_persen' => 40, 'jasa_tindakan_persen' => 10]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->nebu = Tindakan::create(['kode' => 'T1', 'nama' => 'Nebulizer', 'tarif' => 60000]);
        $this->jahit = Tindakan::create(['kode' => 'T2', 'nama' => 'Jahit Luka', 'tarif' => 100000]);
        $this->gds = Tindakan::create(['kode' => 'T3', 'nama' => 'Gula Darah', 'tarif' => 25000]);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    /** @param  array<int, array{0: Tindakan, 1: int}>  $tindakan */
    private function kunjunganTerbayar(Dokter $dokter, array $tindakan): Kunjungan
    {
        $p = Pasien::create(['no_rm' => 'A-'.uniqid(), 'nama' => 'Pasien', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $p->id, 'poli_id' => $this->poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $this->umum->id])->assertSessionHasNoErrors();
        $k = Kunjungan::latest('id')->firstOrFail();
        $icd = Icd10::firstOrCreate(['kode' => 'R50.9'], ['nama' => 'Demam']);
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']], 'aksi' => 'selesai',
            'tindakan' => array_map(fn ($t) => ['tindakan_id' => $t[0]->id, 'qty' => $t[1]], $tindakan),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 1000000])->assertSessionHasNoErrors();

        return $k;
    }

    public function test_fee_tindakan_berbeda_per_dokter(): void
    {
        FeeDokterTindakan::create(['dokter_id' => $this->drA->id, 'tindakan_id' => $this->nebu->id, 'jenis' => 'persen', 'nilai' => 30]);
        FeeDokterTindakan::create(['dokter_id' => $this->drA->id, 'tindakan_id' => $this->jahit->id, 'jenis' => 'nominal', 'nilai' => 35000]);
        FeeDokterTindakan::create(['dokter_id' => $this->drB->id, 'tindakan_id' => $this->jahit->id, 'jenis' => 'nominal', 'nilai' => 20000]);

        $tindakan = [[$this->nebu, 1], [$this->jahit, 2], [$this->gds, 1]];
        $this->kunjunganTerbayar($this->drA, $tindakan);
        $this->kunjunganTerbayar($this->drB, $tindakan);

        $rekap = SdmController::jasaMedis(today(), today())->keyBy('id');

        // dr. Ani: nebu 30% × 60rb = 18rb; jahit 35rb × 2 = 70rb; GDS default 10% × 25rb = 2,5rb; konsul 40% × 50rb = 20rb
        $this->assertEquals(90500, $rekap[$this->drA->id]->jasa_tindakan);
        $this->assertEquals(110500, $rekap[$this->drA->id]->jasa);
        // dr. Budi: nebu default 10% = 6rb; jahit 20rb × 2 = 40rb; GDS 2,5rb; konsul 20rb
        $this->assertEquals(48500, $rekap[$this->drB->id]->jasa_tindakan);
        $this->assertEquals(68500, $rekap[$this->drB->id]->jasa);

        $this->actingAs($this->user('keuangan'))->get('/erp/sdm/jasa-medis')->assertOk()->assertSee('Rp 110.500')->assertSee('2 fee khusus');
    }

    public function test_admin_mengatur_fee_tindakan_dokter(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/master/dokter')->assertOk()->assertSee('Fee tindakan');
        $this->actingAs($admin)->get("/dokter/{$this->drA->id}/fee")->assertOk()->assertSee('Jahit Luka');

        $this->actingAs($admin)->put("/dokter/{$this->drA->id}/fee", ['fee' => [
            $this->nebu->id => ['jenis' => 'persen', 'nilai' => 25],
            $this->jahit->id => ['jenis' => 'nominal', 'nilai' => 40000],
            $this->gds->id => ['jenis' => 'persen', 'nilai' => ''],
        ]])->assertSessionHasNoErrors();

        $this->assertEquals(2, $this->drA->feeTindakans()->count());
        $this->assertDatabaseHas('fee_dokter_tindakans', ['dokter_id' => $this->drA->id, 'tindakan_id' => $this->jahit->id, 'jenis' => 'nominal', 'nilai' => 40000]);
        $this->assertEquals(0, $this->drB->feeTindakans()->count(), 'Fee dokter lain tidak terpengaruh');

        // Persen > 100 ditolak; dikosongkan menghapus fee
        $this->actingAs($admin)->put("/dokter/{$this->drA->id}/fee", ['fee' => [$this->nebu->id => ['jenis' => 'persen', 'nilai' => 150]]])
            ->assertSessionHasErrors("fee.{$this->nebu->id}.nilai");
        $this->actingAs($admin)->put("/dokter/{$this->drA->id}/fee", ['fee' => [$this->nebu->id => ['jenis' => 'persen', 'nilai' => '']]]);
        $this->assertDatabaseMissing('fee_dokter_tindakans', ['dokter_id' => $this->drA->id, 'tindakan_id' => $this->nebu->id]);

        $this->actingAs($this->user('kasir'))->get("/dokter/{$this->drA->id}/fee")->assertForbidden();
    }
}
