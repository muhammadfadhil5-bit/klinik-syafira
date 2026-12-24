<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Jatah percobaan login tidak boleh habis oleh kunjungan halaman publik dari IP yang sama. */
class BatasLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_kunjungan_halaman_depan_tidak_memakan_jatah_login(): void
    {
        foreach (range(1, 12) as $i) {
            $this->get('/')->assertOk();
        }

        $this->post('/login', [])->assertStatus(302);
    }

    public function test_login_tetap_dibatasi_sepuluh_kali_per_menit(): void
    {
        foreach (range(1, 10) as $i) {
            $this->post('/login', [])->assertStatus(302);
        }

        $this->post('/login', [])->assertStatus(429);
    }
}
