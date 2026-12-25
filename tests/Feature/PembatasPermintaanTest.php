<?php

namespace Tests\Feature;

use Tests\TestCase;

class PembatasPermintaanTest extends TestCase
{
    public function test_hitungan_throttle_tidak_disimpan_di_database(): void
    {
        // phpunit.xml menimpa dengan "array", jadi yang dicek nilai bawaan di berkas config.
        $this->assertStringContainsString("'limiter' => env('CACHE_LIMITER', 'file')", file_get_contents(config_path('cache.php')));
    }
}
