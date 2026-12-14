<?php

namespace Tests\Feature;

use App\Models\Ambulans;
use App\Models\AmbulansTugas;
use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Models\User;
use Database\Seeders\AmbulansSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AmbulansTest extends TestCase
{
    use RefreshDatabase;

    private Dokter $dokter;

    private Penjamin $umum;

    private Pasien $pasien;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::aktif()->update(['layanan' => ['rawat_jalan', 'ambulans']]);
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $this->dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Jaga', 'tarif_konsul' => 50000, 'jam_praktek' => '08:00-12:00']);
        $this->umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $this->pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Hasan', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1950-01-01', 'alamat' => 'Jl. Kenanga 3', 'penjamin_id' => $this->umum->id]);
        $this->seed(AmbulansSeeder::class);
        $this->petugas = $this->user('perawat');
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    private function panggil(array $extra = []): AmbulansTugas
    {
        $this->actingAs($this->user('pendaftaran'))->post('/ambulans/panggil', $extra + [
            'mode' => 'lama', 'pasien_id' => $this->pasien->id, 'jenis' => 'gawat_darurat', 'alamat_jemput' => 'Jl. Kenanga 3',
            'tujuan' => 'IGD klinik', 'kondisi' => 'Sesak napas', 'pemohon' => 'Anak pasien', 'telepon' => '0812',
        ])->assertSessionHasNoErrors();

        return AmbulansTugas::latest('id')->firstOrFail();
    }

    public function test_alur_panggilan_berangkat_tiba_selesai_dan_tagihan_per_km(): void
    {
        Carbon::setTestNow(today()->setTime(21, 0));
        $amb = Ambulans::where('kode', 'AMB-1')->firstOrFail();
        $t = $this->panggil();
        $this->assertTrue($t->darurat);
        $this->assertSame('diminta', $t->status);
        $this->assertDatabaseHas('notifikasis', ['jenis' => 'ambulans', 'level' => 'darurat']);

        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/status", ['aksi' => 'tiba'])->assertSessionHasErrors('aksi');
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/status", ['aksi' => 'berangkat'])->assertSessionHasErrors('ambulans_id');
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/status", ['aksi' => 'berangkat', 'ambulans_id' => $amb->id, 'km_awal' => 100])->assertSessionHasErrors('km_awal');
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/status", ['aksi' => 'berangkat', 'ambulans_id' => $amb->id, 'sopir' => 'Pak Udin'])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame('berangkat', $t->status);
        $this->assertSame(45210, $t->km_awal);
        $this->assertSame('bertugas', $amb->fresh()->status);

        // Armada bertugas tidak bisa dipakai tugas lain
        $lain = $this->panggil(['jenis' => 'antar_jemput']);
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$lain->id}/status", ['aksi' => 'berangkat', 'ambulans_id' => $amb->id])->assertSessionHasErrors('ambulans_id');

        Carbon::setTestNow(now()->addMinutes(18));
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/status", ['aksi' => 'tiba'])->assertSessionHasNoErrors();
        $this->assertSame(18, $t->fresh()->waktuTanggap());
        $this->assertFalse($t->fresh()->lewatTarget());

        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/selesai", ['km_akhir' => 45000, 'penjamin_id' => $this->umum->id, 'dokter_id' => $this->dokter->id])
            ->assertSessionHasErrors('km_akhir');
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/selesai", ['km_akhir' => 45234, 'penjamin_id' => $this->umum->id, 'dokter_id' => $this->dokter->id])
            ->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame('selesai', $t->status);
        $this->assertSame(24, $t->jarak());
        $amb->refresh();
        $this->assertSame('siap', $amb->status);
        $this->assertSame(45234, $amb->odometer);

        // Tagihan: dasar gawat darurat 350.000 + (24 − 10) km × 7.500 = 455.000, tanpa konsul
        $k = $t->kunjungan;
        $this->assertTrue($k->poli->ambulans);
        $this->assertSame('kasir', $k->status);
        $this->assertEquals(455000, (float) $k->tindakans()->sum('subtotal'));
        $this->assertSame(14, (int) $k->tindakans()->whereHas('tindakan', fn ($q) => $q->where('kode', 'AMB-KM'))->value('qty'));
        $this->actingAs($this->user('kasir'))->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 500000])->assertSessionHasNoErrors();
        $this->assertEquals(0, (float) $k->fresh()->pembayaran->biaya_konsul);
        $this->assertEquals(455000, (float) $k->fresh()->pembayaran->total);

        $this->actingAs($this->petugas)->get("/ambulans/tugas/{$t->id}/cetak")->assertOk()->assertSee('Surat Tugas')->assertSee('24 km');
        $this->actingAs($this->petugas)->get('/ambulans?tab=selesai')->assertOk()->assertSee($t->no_tugas);
        Carbon::setTestNow();
    }

    public function test_pasien_baru_gratis_batal_dan_akses(): void
    {
        $t = $this->panggil(['mode' => 'baru', 'pasien_id' => null, 'nama' => 'Tn. X', 'jenis_kelamin' => 'L', 'umur' => 60, 'jenis' => 'jenazah']);
        $this->assertSame('Tn. X', $t->pasien->nama);
        $this->assertFalse($t->darurat);
        $amb = Ambulans::where('kode', 'AMB-2')->firstOrFail();
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/status", ['aksi' => 'berangkat', 'ambulans_id' => $amb->id])->assertSessionHasNoErrors();
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$t->id}/selesai", ['km_akhir' => 23880, 'gratis' => 1, 'penjamin_id' => $this->umum->id, 'dokter_id' => $this->dokter->id])
            ->assertSessionHasNoErrors();
        $this->assertNull($t->fresh()->kunjungan_id);
        $this->assertSame(0, Kunjungan::count());

        // Batal: armada kembali siap
        $b = $this->panggil(['ambulans_id' => $amb->id]);
        $this->assertSame('bertugas', $amb->fresh()->status);
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$b->id}/batal", [])->assertSessionHasErrors('alasan_batal');
        $this->actingAs($this->petugas)->post("/ambulans/tugas/{$b->id}/batal", ['alasan_batal' => 'Pasien dibawa keluarga'])->assertSessionHasNoErrors();
        $this->assertSame('batal', $b->fresh()->status);
        $this->assertSame('siap', $amb->fresh()->status);

        // Servis armada
        $this->actingAs($this->petugas)->patch("/ambulans/armada/{$amb->id}", ['status' => 'servis'])->assertSessionHasNoErrors();
        $this->actingAs($this->user('pendaftaran'))->post('/ambulans/panggil', [
            'mode' => 'lama', 'pasien_id' => $this->pasien->id, 'jenis' => 'rujukan', 'alamat_jemput' => 'x', 'tujuan' => 'RSUD', 'ambulans_id' => $amb->id,
        ])->assertSessionHasErrors('ambulans_id');

        // Master armada (admin) & unit tidak muncul di loket
        $this->actingAs($this->user('admin'))->get('/master/ambulans')->assertOk()->assertSee('B 1234 KLS');
        $this->assertNull(Poli::unitAmbulans());
        $this->actingAs($this->user('kasir'))->get('/ambulans')->assertForbidden();
        $this->assertSame(5, Tindakan::where('kategori', 'Ambulans')->count());

        Outlet::aktif()->update(['layanan' => ['rawat_jalan']]);
        Outlet::lupakanAktif();
        $this->actingAs($this->petugas)->get('/ambulans')->assertNotFound();
        $this->actingAs($this->petugas)->get('/dashboard')->assertOk()->assertDontSee(route('ambulans.index'));
    }
}
