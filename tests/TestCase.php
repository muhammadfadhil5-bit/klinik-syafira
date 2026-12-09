<?php

namespace Tests;

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Outlet::lupakanAktif();
        \App\Models\Akun::lupakan();

        // Kemudahan pengujian: petugas yang dibuat langsung ditugaskan di outlet aktif
        // (di aplikasi, penugasan diatur admin lewat menu Pengguna).
        User::created(function (User $u) {
            if ($u->role !== 'admin' && \Illuminate\Support\Facades\Schema::hasTable('outlet_user')) {
                $u->outlets()->syncWithoutDetaching([Outlet::aktif()->id]);
            }
        });
    }

    protected function tearDown(): void
    {
        Outlet::lupakanAktif();
        parent::tearDown();
    }
}
