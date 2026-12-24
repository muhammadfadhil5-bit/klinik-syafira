<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\OrderPenunjang;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PenunjangTest extends TestCase
{
    use RefreshDatabase;

    private Poli $poli;

    private Dokter $dokter;

    private Penjamin $umum;

    private Pasien $pasien;

    private Icd10 $icd;

    private Tindakan $darah;

    private Tindakan $gds;

    private Tindakan $thorax;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'farmasi', 'laboratorium', 'radiologi', 'gigi', 'imunisasi']]);
        $this->poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $this->poli->id, 'nama' => 'dr. Uji', 'tarif_konsul' => 50000]);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Lab', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $this->umum->id]);
        $this->icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
        $this->darah = Tindakan::create(['kode' => 'LAB-1', 'nama' => 'Darah rutin', 'kategori' => 'Laboratorium', 'jenis_penunjang' => 'lab', 'tarif' => 60000]);
        $this->darah->parameters()->create(['nama' => 'Hemoglobin', 'satuan' => 'g/dL', 'rujukan_min' => 12, 'rujukan_max' => 17.5]);
        $this->darah->parameters()->create(['nama' => 'Leukosit', 'satuan' => '10³/µL', 'rujukan_min' => 4, 'rujukan_max' => 11]);
        $this->gds = Tindakan::create(['kode' => 'LAB-2', 'nama' => 'Gula darah sewaktu', 'jenis_penunjang' => 'lab', 'tarif' => 25000]);
        $this->thorax = Tindakan::create(['kode' => 'RAD-1', 'nama' => 'Rontgen thorax', 'jenis_penunjang' => 'rad', 'tarif' => 150000]);
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function daftar(?Poli $poli = null): Kunjungan
    {
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => ($poli ?? $this->poli)->id, 'dokter_id' => $this->dokter->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasNoErrors();

        return Kunjungan::latest('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $extra */
    private function periksa(Kunjungan $k, string $aksi = 'simpan', array $extra = []): TestResponse
    {
        return $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", $extra + [
            'tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $this->icd->id, 'jenis' => 'primer']], 'aksi' => $aksi, 'penunjang_form' => 1,
        ]);
    }

    public function test_pemeriksaan_tanpa_order_penunjang_lolos_seperti_dikirim_browser(): void
    {
        $k = $this->daftar();

        // Tanpa centang, browser tetap mengirim input tersembunyi items="" (menjadi null oleh ConvertEmptyStringsToNull)
        $this->periksa($k, 'simpan', ['penunjang' => ['lab' => ['items' => ''], 'rad' => ['items' => '']]])->assertSessionHasNoErrors();

        $this->assertSame(0, OrderPenunjang::where('kunjungan_id', $k->id)->count());
    }

    public function test_dokter_order_lab_dan_radiologi_lalu_hasil_divalidasi_dan_ditagihkan(): void
    {
        $k = $this->daftar();
        $this->actingAs($this->user('dokter'))->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Order Laboratorium')->assertSee('Order Radiologi');

        $this->periksa($k, 'simpan', ['penunjang' => [
            'lab' => ['items' => [$this->darah->id, $this->gds->id], 'cito' => 1, 'catatan' => 'Curiga infeksi'],
            'rad' => ['items' => [$this->thorax->id]],
        ]])->assertSessionHasNoErrors();

        $lab = OrderPenunjang::jenis('lab')->firstOrFail();
        $this->assertSame('diminta', $lab->status);
        $this->assertTrue($lab->cito);
        $this->assertEquals(85000, $lab->load('items')->total());
        $this->assertStringStartsWith('LAB-', $lab->no_order);

        // Simpan ulang tanpa gula darah: draf order ikut berubah, bukan menggandakan
        $this->periksa($k, 'simpan', ['penunjang' => ['lab' => ['items' => [$this->darah->id]], 'rad' => ['items' => [$this->thorax->id]]]])->assertSessionHasNoErrors();
        $this->assertSame(1, OrderPenunjang::jenis('lab')->count());
        $this->assertEquals(60000, $lab->fresh('items')->total());

        // Analis memproses & mengisi hasil; nilai di luar rujukan ditandai
        $analis = $this->user('analis');
        $this->actingAs($analis)->get('/penunjang/lab')->assertOk()->assertSee('Pasien Lab');
        $this->actingAs($analis)->get("/penunjang/lab/{$lab->id}")->assertOk()->assertSee('Hemoglobin')->assertSee('12 – 17,5', false)->assertSee('Leukosit');
        $this->actingAs($analis)->patch("/penunjang/lab/{$lab->id}/proses")->assertSessionHasNoErrors();
        $item = $lab->items()->first();
        $par = $this->darah->parameters()->get();
        $this->actingAs($analis)->put("/penunjang/lab/{$lab->id}/hasil", ['aksi' => 'validasi', 'items' => [$item->id => ['parameter' => [
            $par[0]->id => ['nilai' => '10,5'], $par[1]->id => ['nilai' => '8'],
        ]]]])->assertSessionHasNoErrors();

        $lab->refresh();
        $this->assertSame('selesai', $lab->status);
        $this->assertSame($analis->id, $lab->divalidasi_oleh);
        $hasil = $lab->items()->first()->hasil['parameter'];
        $this->assertSame('L', $hasil[0]['flag']);
        $this->assertNull($hasil[1]['flag']);

        // Hasil terkunci setelah validasi
        $this->actingAs($analis)->put("/penunjang/lab/{$lab->id}/hasil", ['aksi' => 'simpan', 'items' => [$item->id => ['parameter' => [$par[0]->id => ['nilai' => '14']]]]])
            ->assertSessionHasErrors('status');

        // Dokter tidak bisa membuang item yang sudah dikerjakan
        $this->periksa($k, 'selesai', ['penunjang' => ['lab' => ['items' => []], 'rad' => ['items' => [$this->thorax->id]]]])->assertSessionHasNoErrors();
        $this->assertSame('selesai', $lab->fresh()->status);

        // Kasir: tindakan = lab 60.000 + radiologi 150.000
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->get("/kasir/{$k->id}")->assertOk()->assertSee('Darah rutin')->assertSee('Rontgen thorax');
        $this->actingAs($kasir)->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 1000000])->assertSessionHasNoErrors();
        $p = $k->fresh()->pembayaran;
        $this->assertEquals(210000, (float) $p->biaya_tindakan);
        $this->assertEquals(260000, (float) $p->total);

        // Cetak hasil & rekam medis memuat nilai lab
        $this->actingAs($analis)->get("/penunjang/lab/{$lab->id}/cetak")->assertOk()->assertSee('Hemoglobin')->assertSee('10,5');
        $this->actingAs($this->user('dokter'))->get("/rekam-medis/{$k->id}")->assertOk()->assertSee('Hemoglobin');
    }

    public function test_order_batal_tidak_ditagihkan_dan_radiologi_wajib_isi_kesan(): void
    {
        $k = $this->daftar();
        $this->periksa($k, 'selesai', ['penunjang' => ['rad' => ['items' => [$this->thorax->id]]]])->assertSessionHasNoErrors();
        $rad = OrderPenunjang::jenis('rad')->firstOrFail();
        $radiografer = $this->user('radiografer');

        $item = $rad->items()->first();
        $this->actingAs($radiografer)->put("/penunjang/rad/{$rad->id}/hasil", ['aksi' => 'validasi', 'items' => [$item->id => ['temuan' => '', 'kesan' => '']]])
            ->assertSessionHasErrors('items');
        $this->actingAs($radiografer)->get("/penunjang/rad/{$rad->id}")->assertOk()->assertSee('Temuan / uraian');
        $this->actingAs($radiografer)->get('/penunjang/lab')->assertForbidden();
        $this->actingAs($radiografer)->patch("/penunjang/rad/{$rad->id}/batal", ['alasan_batal' => 'Pasien menolak'])->assertSessionHasNoErrors();
        $this->assertSame('batal', $rad->fresh()->status);

        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 1000000])->assertSessionHasNoErrors();
        $this->assertEquals(0, (float) $k->fresh()->pembayaran->biaya_tindakan);
    }

    public function test_layanan_tidak_dicentang_menutup_modul(): void
    {
        $gigi = Poli::create(['kode' => 'B', 'nama' => 'Poli Gigi', 'odontogram' => true]);
        $drg = Dokter::create(['poli_id' => $gigi->id, 'nama' => 'drg. Uji', 'tarif_konsul' => 50000]);
        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        Outlet::lupakanAktif();

        // Menu & halaman lab, radiologi, farmasi tertutup
        $dokter = $this->user('dokter');
        $this->actingAs($dokter)->get('/dashboard')->assertOk()->assertDontSee('Laboratorium')->assertDontSee('Radiologi');
        $this->actingAs($this->user('analis'))->get('/penunjang/lab')->assertNotFound();
        $this->actingAs($this->user('apoteker'))->get('/farmasi')->assertNotFound();

        // Poli gigi tidak bisa dipilih saat daftar
        $this->actingAs($this->user('pendaftaran'))->get('/pendaftaran')->assertOk()->assertDontSee('Poli Gigi');
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', [
            'pasien_id' => $this->pasien->id, 'poli_id' => $gigi->id, 'dokter_id' => $drg->id, 'penjamin_id' => $this->umum->id,
        ])->assertSessionHasErrors('poli_id');

        // Pemeriksaan: tanpa tab lab/resep; order lab & resep ditolak
        $k = $this->daftar();
        $this->actingAs($dokter)->get("/pemeriksaan/{$k->id}")->assertOk()->assertDontSee('Order Laboratorium')->assertDontSee('Resep obat');
        $this->periksa($k, 'simpan', ['penunjang' => ['lab' => ['items' => [$this->darah->id]]]])->assertSessionHasErrors('penunjang');
        $obat = Obat::create(['kode' => 'OB1', 'nama' => 'Paracetamol', 'satuan' => 'Tablet', 'harga_beli' => 300, 'harga_jual' => 1000, 'stok' => 0]);
        $obat->mutasi(10, 'masuk', 'Stok awal');
        $this->periksa($k, 'simpan', ['resep' => [['obat_id' => $obat->id, 'qty' => 1]]])->assertSessionHasErrors('resep');
    }

    public function test_item_penunjang_tidak_bisa_dipakai_sebagai_tindakan_biasa(): void
    {
        $k = $this->daftar();
        $this->periksa($k, 'simpan', ['tindakan' => [['tindakan_id' => $this->darah->id, 'qty' => 1]]])->assertSessionHasErrors('tindakan.0.tindakan_id');
        $this->actingAs($this->user('dokter'))->getJson('/lookup/tindakan?q=Darah')->assertOk()->assertJsonCount(0);
    }

    public function test_admin_mengatur_parameter_hasil_lab(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/master/tindakan')->assertOk()->assertSee(route('penunjang.parameter', $this->gds));
        $this->actingAs($admin)->put(route('penunjang.parameter.simpan', $this->gds), ['parameter' => [
            ['nama' => 'Glukosa', 'satuan' => 'mg/dL', 'rujukan_min' => 70, 'rujukan_max' => 199],
        ]])->assertSessionHasNoErrors();
        $this->assertSame('70 – 199', $this->gds->parameters()->first()->rujukan());
        $this->actingAs($admin)->put(route('penunjang.parameter.simpan', $this->gds), ['parameter' => [
            ['nama' => 'Glukosa', 'rujukan_min' => 200, 'rujukan_max' => 100],
        ]])->assertSessionHasErrors('parameter.0.rujukan_max');
        $this->actingAs($admin)->get(route('penunjang.parameter', $this->thorax))->assertNotFound();
    }
}
