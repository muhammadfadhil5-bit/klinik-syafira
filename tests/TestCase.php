<?php

namespace Tests;

use App\Models\Akun;
use App\Models\Outlet;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    /** Set true di test yang menguji kewajiban asesmen awal. */
    protected bool $wajibkanAsesmen = false;

    protected function setUp(): void
    {
        parent::setUp();
        Outlet::lupakanAktif();
        Akun::lupakan();

        // Asesmen awal wajib lengkap sebelum "selesai" diuji khusus di AsesmenTest; alur lain tidak perlu mengisinya
        if (! $this->wajibkanAsesmen) {
            Setting::put(['asesmen_wajib' => '0']);
        }

        // Kemudahan pengujian: petugas yang dibuat langsung ditugaskan di outlet aktif
        // (di aplikasi, penugasan diatur admin lewat menu Pengguna).
        User::created(function (User $u) {
            if ($u->role !== 'admin' && Schema::hasTable('outlet_user')) {
                $u->outlets()->syncWithoutDetaching([Outlet::aktif()->id]);
            }
        });
    }

    /**
     * Pendaftaran loket mewajibkan skrining visual. Agar test alur lain tidak perlu mengisinya satu per satu,
     * POST /pendaftaran tanpa field skrining dianggap "pasien stabil" (skrining_visual = 1).
     * Test skrining sendiri mengirim `skrining_visual` secara eksplisit.
     *
     * @param  string  $uri
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public function post($uri, array $data = [], array $headers = [])
    {
        if ($uri === '/pendaftaran' && ! array_key_exists('skrining_visual', $data)) {
            $data['skrining_visual'] = '1';
        }

        return parent::post($uri, $data, $headers);
    }

    protected function tearDown(): void
    {
        Outlet::lupakanAktif();
        parent::tearDown();
    }
}
