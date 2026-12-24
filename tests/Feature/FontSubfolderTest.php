<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FontSubfolderTest extends TestCase
{
    public function test_alamat_font_mengikuti_subfolder_tempat_aplikasi_dipasang(): void
    {
        URL::forceRootUrl('http://contoh.test/klinik');

        $html = Blade::render('@fonts');

        $this->assertStringContainsString('url("http://contoh.test/klinik/build/assets/', $html);
        $this->assertStringNotContainsString('url("/build/', $html);
    }
}
