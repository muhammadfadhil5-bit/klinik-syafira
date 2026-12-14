<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\OrderPenunjang;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\SatuSehatLog;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabSatuSehatTest extends TestCase
{
    use RefreshDatabase;

    private Kunjungan $kunjungan;

    private Tindakan $darah;

    private Tindakan $sgot;

    private Icd10 $icd;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.mode' => 'simulasi', 'satusehat.auto_sync' => true, 'satusehat.org_id' => '10000099']);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'laboratorium']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'nik' => '3201000000000011', 'tarif_konsul' => 50000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => '000001', 'nik' => '3201000000000123', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1980-01-01', 'penjamin_id' => $umum->id]);
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
        $this->darah = Tindakan::create(['kode' => 'LAB-1', 'nama' => 'Darah rutin', 'jenis_penunjang' => 'lab', 'tarif' => 60000, 'loinc' => '58410-2', 'spesimen' => 'darah']);
        $this->darah->parameters()->create(['nama' => 'Hemoglobin', 'satuan' => 'g/dL', 'loinc' => '718-7', 'rujukan_min' => 12, 'rujukan_max' => 17]);
        $this->darah->parameters()->create(['nama' => 'Leukosit', 'satuan' => '10³/µL', 'loinc' => '26464-8']);
        $this->sgot = Tindakan::create(['kode' => 'LAB-2', 'nama' => 'SGOT / SGPT', 'jenis_penunjang' => 'lab', 'tarif' => 60000, 'spesimen' => 'darah']);
        $this->sgot->parameters()->create(['nama' => 'SGOT', 'satuan' => 'U/L', 'loinc' => '1920-8']);
        $this->sgot->parameters()->create(['nama' => 'SGPT', 'satuan' => 'U/L', 'loinc' => '1742-6']);

        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id]);
        $this->kunjungan = Kunjungan::latest('id')->firstOrFail();
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function order(Tindakan $t): OrderPenunjang
    {
        $o = OrderPenunjang::create(['kunjungan_id' => $this->kunjungan->id, 'jenis' => 'lab', 'no_order' => 'LAB'.uniqid(), 'status' => 'diminta', 'dokter_id' => $this->kunjungan->dokter_id]);
        $o->items()->create(['tindakan_id' => $t->id, 'tarif' => $t->tarif]);

        return $o;
    }

    private function validasi(OrderPenunjang $o): void
    {
        $item = $o->items()->first();
        $par = $item->tindakan->parameters()->get();
        $this->actingAs($this->user('analis'))->put("/penunjang/lab/{$o->id}/hasil", ['aksi' => 'validasi', 'items' => [$item->id => ['parameter' => [
            $par[0]->id => ['nilai' => '18,5'], $par[1]->id => ['nilai' => 'Negatif'],
        ]]]])->assertSessionHasNoErrors();
    }

    private function selesai(): void
    {
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$this->kunjungan->id}", ['tindak_lanjut' => 'pulang', 'aksi' => 'selesai', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']]])
            ->assertSessionHasNoErrors();
        $this->kunjungan->refresh();
    }

    private function payload(string $resource): array
    {
        return SatuSehatLog::where('endpoint', $resource)->where('method', 'POST')->get()->map(fn ($l) => json_decode($l->request, true))->all();
    }

    public function test_hasil_yang_divalidasi_sebelum_selesai_periksa_ikut_terkirim(): void
    {
        $o = $this->order($this->darah);
        $this->validasi($o);
        $this->assertSame([], $this->payload('ServiceRequest'), 'Kunjungan belum ada di SATUSEHAT');

        $this->selesai();

        $this->assertSame('terkirim', $this->kunjungan->ss_status, (string) $this->kunjungan->ss_error);
        [$sr] = $this->payload('ServiceRequest');
        $this->assertSame('58410-2', $sr['code']['coding'][0]['code']);
        $this->assertSame('108252007', $sr['category'][0]['coding'][0]['code']);
        [$sp] = $this->payload('Specimen');
        $this->assertSame('119297000', $sp['type']['coding'][0]['code']);
        [$hb, $leu] = $this->payload('Observation');
        $this->assertSame(['value' => 18.5, 'unit' => 'g/dL', 'system' => 'http://unitsofmeasure.org', 'code' => 'g/dL'], $hb['valueQuantity']);
        $this->assertSame('H', $hb['interpretation'][0]['coding'][0]['code']);
        $this->assertSame('Negatif', $leu['valueString']);
        [$dr] = $this->payload('DiagnosticReport');
        $this->assertStringEndsWith('/10000099/lab', $dr['identifier'][0]['system']);
        $this->assertCount(2, $dr['result']);
        $this->assertSame('58410-2', $dr['code']['coding'][0]['code']);
    }

    public function test_validasi_sesudah_selesai_periksa_langsung_dikirim_tanpa_dobel(): void
    {
        $o = $this->order($this->sgot);
        $this->selesai();
        $this->assertSame([], $this->payload('ServiceRequest'), 'Belum ada hasil');

        $this->validasi($o);

        // Tanpa kode gabungan: satu permintaan per parameter
        $this->assertSame(['1920-8', '1742-6'], collect($this->payload('ServiceRequest'))->pluck('code.coding.0.code')->all());
        $this->assertCount(2, $this->payload('DiagnosticReport'));
        $this->assertNotEmpty($o->fresh()->ss_resources);

        $this->actingAs($this->user('admin'))->post("/satusehat/kunjungan/{$this->kunjungan->id}");
        $this->assertCount(2, $this->payload('ServiceRequest'));
    }

    public function test_tanpa_kode_loinc_kunjungan_berstatus_sebagian(): void
    {
        $this->sgot->parameters()->update(['loinc' => null]);
        $this->validasi($this->order($this->sgot));
        $this->selesai();

        $this->assertSame('sebagian', $this->kunjungan->ss_status);
        $this->assertStringContainsString('LOINC', $this->kunjungan->ss_error);
    }

    public function test_kode_loinc_diisi_dari_layar_parameter(): void
    {
        $p = $this->darah->parameters()->first();
        $this->actingAs($this->user('admin'))->put("/penunjang/parameter/{$this->darah->id}", ['loinc' => '57021-8', 'spesimen' => 'urine',
            'parameter' => [['id' => $p->id, 'nama' => 'Hemoglobin', 'loinc' => '30313-1']]])->assertSessionHasNoErrors();

        $this->assertSame(['57021-8', 'urine'], [$this->darah->fresh()->loinc, $this->darah->fresh()->spesimen]);
        $this->assertSame('30313-1', $p->fresh()->loinc);
    }
}
