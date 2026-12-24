<?php

namespace App\Providers;

use App\Models\Outlet;
use App\Services\Audit;
use App\Services\Bpjs\BpjsService;
use App\Services\Bpjs\PcareClient;
use App\Services\Bpjs\PcareSimulator;
use App\Services\SatuSehat\SatuSehatClient;
use App\Services\SatuSehat\SatuSehatRawatInap;
use App\Services\SatuSehat\SatuSehatService;
use App\Services\SatuSehat\SatuSehatSimulator;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu server cloud: klien dibuat per permintaan dari kredensial outlet aktif (bukan singleton global)
        $this->app->bind(PcareClient::class, function () {
            $cfg = Outlet::aktif()->konfigurasi('bpjs');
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
            $cfg = Outlet::aktif()->konfigurasi('satusehat');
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
        $this->arahkanAlamatFont();

        // Halaman booking online publik: batasi pengiriman form per IP agar tidak dipakai menebak data pasien / membanjiri kuota
        RateLimiter::for('booking-kirim', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // API sinkron hibrid: jatah terpisah untuk kirim / tarik / pulih, dihitung per koneksi outlet (token) agar
        // penarikan master atau pemulihan yang banyak halamannya tidak menghabiskan jatah pengiriman antrean
        foreach (['sinkron-kirim' => 120, 'sinkron-tarik' => 600, 'sinkron-pulih' => 1200] as $nama => $perMenit) {
            RateLimiter::for($nama, fn (Request $request) => Limit::perMinute($perMenit)
                ->by($request->bearerToken() ? hash('sha256', $request->bearerToken()) : $request->ip()));
        }

        // Jejak audit: semua perubahan model & peristiwa login dicatat (lihat App\Services\Audit)
        foreach (['created' => 'dibuat', 'updated' => 'diubah', 'deleted' => 'dihapus'] as $event => $aksi) {
            Event::listen("eloquent.$event: *", function (string $nama, array $data) use ($aksi): void {
                if (($data[0] ?? null) instanceof Model) {
                    Audit::model($aksi, $data[0]);
                }
            });
        }
        Event::listen(Login::class, fn (Login $e) => Audit::catat('auth', 'login', ['user' => $e->user, 'objek_tipe' => $e->user::class, 'objek_id' => $e->user->getAuthIdentifier()]));
        Event::listen(Logout::class, fn (Logout $e) => $e->user ? Audit::catat('auth', 'logout', ['user' => $e->user]) : null);
        Event::listen(Failed::class, fn (Failed $e) => Audit::catat('auth', 'login_gagal', [
            'user' => $e->user, 'user_nama' => mb_substr((string) ($e->credentials['username'] ?? $e->credentials['email'] ?? ''), 0, 100),
            'keterangan' => 'Percobaan login gagal untuk "'.($e->credentials['username'] ?? $e->credentials['email'] ?? '?').'"',
        ]));
    }

    /**
     * CSS font hasil build memuat alamat "/build/..." dari akar domain, sehingga gagal dimuat bila aplikasi
     * dipasang di subfolder (mis. /klinik). Arahkan ke alamat aset aplikasi saat halaman ditampilkan.
     */
    private function arahkanAlamatFont(): void
    {
        Blade::directive('fonts', fn (): string => "<?php echo str_replace('url(\"/build/', 'url(\"'.asset('build').'/', app(\\Illuminate\\Foundation\\Vite::class)->fonts()->toHtml()); ?>");
    }
}
