<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Models\User;
use App\Services\AuditOwner;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->user('auditor');
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'username' => $role.uniqid(), 'email' => uniqid().'@t.test', 'password' => 'password', 'role' => $role]);
    }

    public function test_perubahan_data_tercatat_sebelum_sesudah_tanpa_rahasia(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $tx = Tindakan::create(['kode' => 'T1', 'nama' => 'Nebulizer', 'tarif' => 60000]);
        $tx->update(['tarif' => 75000]);

        $log = AuditLog::where('objek_tipe', Tindakan::class)->where('objek_id', $tx->id)->where('aksi', 'diubah')->firstOrFail();
        $this->assertEquals(60000, $log->sebelum['tarif']);
        $this->assertEquals(75000, $log->sesudah['tarif']);
        $this->assertSame($admin->id, $log->user_id);

        $this->owner->update(['password' => 'rahasia-baru-123']);
        $logUser = AuditLog::where('objek_tipe', User::class)->where('objek_id', $this->owner->id)->where('aksi', 'diubah')->latest('id')->first();
        $this->assertArrayNotHasKey('password', $logUser->sesudah ?? []);
    }

    public function test_log_tidak_dapat_diubah_atau_dihapus(): void
    {
        $this->actingAs($this->owner)->get('/audit')->assertOk();
        $log = AuditLog::firstOrFail();

        try {
            AuditLog::whereKey($log->id)->update(['aksi' => 'palsu']);
            $this->fail('Update log seharusnya ditolak');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tidak dapat diubah', $e->getMessage());
        }
        try {
            AuditLog::whereKey($log->id)->delete();
            $this->fail('Hapus log seharusnya ditolak');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tidak dapat dihapus', $e->getMessage());
        }
    }

    public function test_login_logout_gagal_dan_aktivitas_tercatat(): void
    {
        $kasir = $this->user('kasir');
        $this->get('/login');
        $jawab = session('captcha_answer');
        $this->post('/login', ['login' => $kasir->username, 'password' => 'salah', 'captcha' => $jawab]);
        $this->assertDatabaseHas('audit_logs', ['aksi' => 'login_gagal']);

        $this->get('/login');
        $this->post('/login', ['login' => $kasir->username, 'password' => 'password', 'captcha' => session('captcha_answer')])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['aksi' => 'login', 'user_id' => $kasir->id]);

        $this->get('/kasir');
        $this->assertDatabaseHas('audit_logs', ['kategori' => 'request', 'aksi' => 'lihat', 'user_id' => $kasir->id, 'keterangan' => 'kasir.index']);
        $this->post('/logout');
        $this->assertDatabaseHas('audit_logs', ['aksi' => 'logout', 'user_id' => $kasir->id]);
    }

    public function test_hanya_owner_auditor_yang_membuka_audit_dan_tetap_read_only(): void
    {
        foreach (['/audit', '/audit/pengecualian', '/audit/kepatuhan-rme', '/audit/aktivitas'] as $url) {
            $this->actingAs($this->owner)->get($url)->assertOk();
            $this->actingAs($this->user('manajer'))->get($url)->assertForbidden();
            $this->actingAs($this->user('kasir'))->get($url)->assertForbidden();
        }
        $this->actingAs($this->owner)->get('/audit/aktivitas/ekspor')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // Owner/auditor tidak dapat mengubah data operasional / master
        $this->actingAs($this->owner)->get('/kasir')->assertForbidden();
        $this->actingAs($this->owner)->get('/master/tindakan')->assertForbidden();
        $this->actingAs($this->owner)->get('/pengguna')->assertForbidden();

        // Melihat seluruh outlet tanpa ditugaskan
        $b = Outlet::create(['kode' => 'B', 'nama' => 'Cabang B', 'jenis_klinik' => 'pratama', 'is_active' => true]);
        $this->assertTrue($this->owner->bolehAksesOutlet($b));
        $this->actingAs($this->owner)->get('/audit?outlet_id='.$b->id)->assertOk()->assertSee('Cabang B');
    }

    public function test_pengecualian_diskon_besar_dan_kepatuhan_rme(): void
    {
        $poli = Poli::create(['kode' => 'A', 'nama' => 'Poli Umum']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Patuh', 'tarif_konsul' => 100000]);
        $umum = Penjamin::create(['nama' => 'Umum', 'jenis' => 'umum']);
        $pasien = Pasien::create(['no_rm' => 'A-000001', 'nama' => 'Pasien Diskon', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01', 'penjamin_id' => $umum->id]);
        $this->actingAs($this->user('pendaftaran'))->post('/pendaftaran', ['pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter->id, 'penjamin_id' => $umum->id]);
        $k = Kunjungan::latest('id')->firstOrFail();
        $icd = Icd10::create(['kode' => 'R50.9', 'nama' => 'Demam']);
        $this->actingAs($this->user('dokter'))->put("/pemeriksaan/{$k->id}", ['tindak_lanjut' => 'pulang', 'diagnosa' => [['icd10_id' => $icd->id, 'jenis' => 'primer']],
            'subjektif' => 'Demam', 'objektif' => 'Suhu 38', 'asesmen' => 'Febris', 'plan' => 'Antipiretik', 'tekanan_darah' => '120/80', 'nadi' => 80, 'suhu' => 38, 'aksi' => 'selesai'])->assertSessionHasNoErrors();
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->post("/kasir/{$k->id}", ['metode' => 'tunai', 'bayar' => 100000, 'diskon' => 15000, 'biaya_konsul' => 40000, 'biaya_admin' => 0, 'alasan_biaya' => 'teman'])->assertSessionHasNoErrors();

        $audit = new AuditOwner(today(), today(), [Outlet::aktif()->id]);
        $jenis = $audit->pengecualian()->pluck('jenis');
        $this->assertContains('Konsul di bawah tarif', $jenis);
        $this->assertTrue($jenis->contains(fn ($j) => str_starts_with($j, 'Diskon')));
        $this->assertTrue($audit->pengecualian()->contains(fn ($x) => $x['jenis'] === 'Konsul di bawah tarif' && $x['petugas_id'] === $kasir->id));

        $rme = $audit->kepatuhanRme()->firstWhere('dokter', 'dr. Patuh');
        $this->assertSame(1, $rme['kunjungan']);
        $this->assertSame(100, $rme['soap']);
        $this->assertSame(100, $rme['diagnosa']);
        $this->assertSame(100, $rme['final']);

        $this->actingAs($this->owner)->get('/audit/pengecualian')->assertOk()->assertSee('Konsul di bawah tarif');
        $this->actingAs($this->owner)->get('/audit/kepatuhan-rme')->assertOk()->assertSee('dr. Patuh');
        $this->actingAs($this->owner)->get('/audit/aktivitas?objek=Pembayaran')->assertOk()->assertSee('Pembayaran #');
    }

    public function test_password_lama_di_form_profil_tidak_tercatat(): void
    {
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->put('/profil', ['name' => 'Kasir', 'email' => 'kasir@t.test', 'current_password' => 'password', 'password' => 'BaruSekali123!', 'password_confirmation' => 'BaruSekali123!']);

        $log = AuditLog::where('user_id', $kasir->id)->where('url', 'like', '%profil%')->latest('id')->firstOrFail();
        $this->assertArrayNotHasKey('current_password', $log->sesudah ?? []);
        $this->assertStringNotContainsString('password', json_encode($log->sesudah));
    }

    public function test_pencarian_pasien_hanya_untuk_petugas_pelayanan(): void
    {
        $this->actingAs($this->user('kasir'))->getJson('/lookup/pasien?q=ab')->assertForbidden();
        $this->actingAs($this->user('inventory'))->getJson('/lookup/pasien?q=ab')->assertForbidden();
        $this->actingAs($this->user('pendaftaran'))->getJson('/lookup/pasien?q=ab')->assertOk();
    }
}
