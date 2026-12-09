<?php

namespace App\Providers;

use App\Services\Bpjs\BpjsService;
use App\Services\Bpjs\PcareClient;
use App\Services\Bpjs\PcareSimulator;
use App\Services\SatuSehat\SatuSehatClient;
use App\Services\SatuSehat\SatuSehatRawatInap;
use App\Services\SatuSehat\SatuSehatService;
use App\Services\SatuSehat\SatuSehatSimulator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu server cloud: klien dibuat per permintaan dari kredensial outlet aktif (bukan singleton global)
        $this->app->bind(PcareClient::class, function () {
            $cfg = \App\Models\Outlet::aktif()->konfigurasi('bpjs');
            if (($cfg['mode'] ?? 'simulasi') === 'simulasi') {
                // Kredensial tiruan agar jalur enkripsi/dekripsi tetap dijalankan secara lokal
                $cfg = array_merge($cfg, ['cons_id' => 'SIM01', 'secret_key' => 'simulasi-secret', 'user_key' => 'simulasi',
                    'pcare_username' => 'simulasi', 'pcare_password' => 'simulasi']);
                return new PcareClient($cfg, new PcareSimulator($cfg));
            }
            return new PcareClient($cfg);
        });
        $this->app->bind(BpjsService::class);

        $this->app->bind(SatuSehatClient::class, function () {
            $cfg = \App\Models\Outlet::aktif()->konfigurasi('satusehat');
            if (($cfg['mode'] ?? 'simulasi') === 'simulasi') {
                // Simulasi: tidak ada data yang keluar dari server. Org ID asli dipakai bila ada agar referensi konsisten.
                $cfg = array_merge($cfg, ['org_id' => $cfg['org_id'] ?: '10000001', 'client_id' => 'simulasi', 'client_secret' => 'simulasi']);
                return new SatuSehatClient($cfg, new SatuSehatSimulator($cfg));
            }
            return new SatuSehatClient($cfg);
        });
        $this->app->bind(SatuSehatService::class);
        $this->app->bind(SatuSehatRawatInap::class);
    }

    public function boot(): void
    {
        //
    }
}
