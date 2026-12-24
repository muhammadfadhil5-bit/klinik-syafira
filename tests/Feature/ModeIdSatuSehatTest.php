<?php

namespace Tests\Feature;

use App\Models\Dokter;
use App\Models\Poli;
use App\Services\SatuSehat\SatuSehatClient;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModeIdSatuSehatTest extends TestCase
{
    use RefreshDatabase;

    private function pakaiMode(string $mode): void
    {
        $this->app->bind(SatuSehatClient::class, fn () => new SatuSehatClient(
            array_merge(config('satusehat'), ['mode' => $mode, 'org_id' => '1', 'client_id' => 'x', 'client_secret' => 'y']),
            fn (string $method, string $url) => str_contains($url, 'accesstoken')
                ? [200, json_encode(['access_token' => 't', 'expires_in' => 3000])]
                : [201, json_encode(['resourceType' => 'Location', 'id' => 'lokasi-produksi'])],
        ));
    }

    public function test_id_uji_coba_diabaikan_dan_didaftarkan_ulang_di_produksi(): void
    {
        $this->pakaiMode('staging');
        $poli = Poli::create(['kode' => 'Z', 'nama' => 'Poli Uji', 'ss_location_id' => 'lokasi-staging']);
        $this->assertSame('lokasi-staging', $poli->idSatuSehat());

        $this->pakaiMode('prod');
        $this->assertNull($poli->fresh()->idSatuSehat());
        $this->assertTrue(Poli::belumPunyaIdSatuSehat()->whereKey($poli->id)->exists());

        $this->assertSame('lokasi-produksi', app(SatuSehatService::class)->lokasi($poli->fresh()));
        $this->assertSame('lokasi-produksi', $poli->fresh()->idSatuSehat());
        $this->assertFalse(Poli::belumPunyaIdSatuSehat()->whereKey($poli->id)->exists());
    }

    public function test_menyimpan_ulang_tanpa_mengubah_id_tidak_mengesahkannya(): void
    {
        $this->pakaiMode('staging');
        $poli = Poli::create(['kode' => 'Z', 'nama' => 'Poli Uji']);
        $dokter = Dokter::create(['poli_id' => $poli->id, 'nama' => 'dr. Uji', 'ihs_number' => '100']);

        $this->pakaiMode('prod');
        $dokter->update(['ihs_number' => '100', 'nama' => 'dr. Uji Baru']);
        $this->assertNull($dokter->fresh()->idSatuSehat());

        $dokter->update(['ihs_number' => '200']);
        $this->assertSame('200', $dokter->fresh()->idSatuSehat());
    }
}
