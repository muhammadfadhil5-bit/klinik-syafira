<?php

namespace App\Services\SatuSehat;

use App\Models\SatuSehatLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Klien SATUSEHAT: OAuth2 client_credentials (token di-cache sesuai expires_in) + REST FHIR R4.
 * Transport bisa diganti (simulator / pengujian); seluruh request dicatat di satusehat_logs.
 */
class SatuSehatClient
{
    /** @var callable(string, string, array, ?string, bool): array{0:int,1:string} */
    private $transport;

    private ?int $rawatInapId = null;

    public function __construct(private array $cfg, ?callable $transport = null)
    {
        $this->transport = $transport ?? $this->httpTransport(...);
    }

    /** Request berikutnya dicatat di log sebagai bagian episode rawat inap ini. */
    public function konteksRawatInap(?int $id): static
    {
        $this->rawatInapId = $id;

        return $this;
    }

    public function mode(): string
    {
        return $this->cfg['mode'] ?? 'simulasi';
    }

    public function simulasi(): bool
    {
        return $this->mode() === 'simulasi';
    }

    public function orgId(): string
    {
        return (string) ($this->cfg['org_id'] ?? '');
    }

    public function baseUrl(): string
    {
        return rtrim($this->mode() === 'prod' ? $this->cfg['base_url_prod'] : $this->cfg['base_url_staging'], '/');
    }

    /** URL dasar API non-FHIR: "ssrme" atau "kfa", sesuai mode. */
    public function apiUrl(string $layanan): string
    {
        $mode = $this->mode() === 'prod' ? 'prod' : 'staging';

        return rtrim((string) ($this->cfg[$layanan.'_url_'.$mode] ?? config("satusehat.{$layanan}_url_{$mode}")), '/');
    }

    public function authUrl(): string
    {
        return rtrim($this->mode() === 'prod' ? $this->cfg['auth_url_prod'] : $this->cfg['auth_url_staging'], '/');
    }

    public function configured(): bool
    {
        return collect(['org_id', 'client_id', 'client_secret'])->every(fn ($k) => filled($this->cfg[$k] ?? null));
    }

    public function token(bool $refresh = false): string
    {
        if (! $this->configured()) {
            throw new SatuSehatException('Kredensial SATUSEHAT belum lengkap. Isi SATUSEHAT_ORG_ID, SATUSEHAT_CLIENT_ID, dan SATUSEHAT_CLIENT_SECRET di file .env.');
        }
        $key = 'satusehat_token_'.$this->mode().'_'.md5($this->cfg['client_id']);
        if ($refresh) {
            Cache::forget($key);
        }
        if ($t = Cache::get($key)) {
            return $t;
        }

        $start = microtime(true);
        $url = $this->authUrl().'/accesstoken?grant_type=client_credentials';
        try {
            [$status, $raw] = ($this->transport)('POST', $url, ['Accept' => 'application/json'],
                http_build_query(['client_id' => $this->cfg['client_id'], 'client_secret' => $this->cfg['client_secret']]), true);
        } catch (ConnectionException $e) {
            $this->log('POST', 'oauth2/accesstoken', null, null, 'Koneksi gagal: '.$e->getMessage(), null, $start, null);
            throw new SatuSehatException('Tidak dapat terhubung ke server SATUSEHAT.', 0, $e);
        }
        $json = json_decode($raw, true) ?: [];
        // Jangan simpan token di log
        $this->log('POST', 'oauth2/accesstoken', null, $status, $status < 300 ? 'Token diperoleh' : ($json['error_description'] ?? $json['error'] ?? 'Gagal'), null, $start, null);

        if ($status >= 300 || empty($json['access_token'])) {
            throw new SatuSehatException('Autentikasi SATUSEHAT gagal ('.$status.'): '.($json['error_description'] ?? $json['error'] ?? Str::limit(strip_tags($raw), 120)));
        }
        $ttl = max(60, (int) ($json['expires_in'] ?? 3599) - 60);
        Cache::put($key, $json['access_token'], $ttl);

        return $json['access_token'];
    }

    public function get(string $path, ?int $kunjunganId = null): SatuSehatResponse
    {
        return $this->request('GET', $path, null, $kunjunganId);
    }

    public function post(string $path, array $body, ?int $kunjunganId = null): SatuSehatResponse
    {
        return $this->request('POST', $path, $body, $kunjunganId);
    }

    public function put(string $path, array $body, ?int $kunjunganId = null): SatuSehatResponse
    {
        return $this->request('PUT', $path, $body, $kunjunganId);
    }

    /** Zat aktif obat (kode KFA 91…) yang namanya cocok, diambil dari produk KFA. */
    public function zatAktifKfa(string $q): array
    {
        $url = str_replace('/fhir-r4/v1', '/kfa-v2', $this->baseUrl()).'/products/all?'
            .http_build_query(['page' => 1, 'size' => 100, 'product_type' => 'farmasi', 'keyword' => $q]);
        try {
            [$status, $raw] = ($this->transport)('GET', $url, ['Authorization' => 'Bearer '.$this->token(), 'Accept' => 'application/json'], null, false);
        } catch (ConnectionException $e) {
            throw new SatuSehatException('Tidak dapat terhubung ke KFA.', 0, $e);
        }
        if ($status >= 300) {
            throw new SatuSehatException("Pencarian KFA gagal ($status).");
        }

        return collect(json_decode($raw, true)['items']['data'] ?? [])->flatMap(fn ($p) => $p['active_ingredients'] ?? [])
            ->filter(fn ($z) => mb_stripos($z['zat_aktif'] ?? '', $q) !== false)->unique('kfa_code')
            ->map(fn ($z) => ['kode' => (string) $z['kfa_code'], 'nama' => Str::title(mb_strtolower($z['zat_aktif']))])->values()->all();
    }

    /**
     * Obat KFA untuk riwayat pengobatan: templat (92, tanpa merek) lalu produk (93, bermerek).
     *
     * @return list<array{kode:string, nama:string}>
     */
    public function obatKfa(string $q): array
    {
        $url = str_replace('/fhir-r4/v1', '/kfa-v2', $this->baseUrl()).'/products/all?'
            .http_build_query(['page' => 1, 'size' => 50, 'product_type' => 'farmasi', 'keyword' => $q]);
        try {
            [$status, $raw] = ($this->transport)('GET', $url, ['Authorization' => 'Bearer '.$this->token(), 'Accept' => 'application/json'], null, false);
        } catch (ConnectionException $e) {
            throw new SatuSehatException('Tidak dapat terhubung ke KFA.', 0, $e);
        }
        if ($status >= 300) {
            throw new SatuSehatException("Pencarian KFA gagal ($status).");
        }
        $produk = collect(json_decode($raw, true)['items']['data'] ?? []);
        $templat = $produk->pluck('product_template')->filter()->unique('kfa_code')
            ->map(fn ($t) => ['kode' => (string) $t['kfa_code'], 'nama' => (string) ($t['display_name'] ?? $t['name'])]);

        return $templat->concat($produk->map(fn ($p) => ['kode' => (string) ($p['kfa_code'] ?? ''), 'nama' => (string) ($p['name'] ?? '')]))
            ->filter(fn ($o) => $o['kode'] !== '')->values()->all();
    }

    public function request(string $method, string $path, ?array $body = null, ?int $kunjunganId = null, bool $retry = true): SatuSehatResponse
    {
        $path = ltrim($path, '/');

        return $this->requestUrl($method, $this->baseUrl().'/'.$path, $path, $body, $kunjunganId, $retry);
    }

    /**
     * Permintaan ke URL penuh (FHIR, SSRME, KFA). $label = endpoint yang dicatat di log.
     * $sensitif: kunci JSON berisi URL rahasia (mis. shlinkUrl) yang disamarkan di log; access token tidak pernah dicatat.
     *
     * @param  list<string>  $sensitif
     */
    public function requestUrl(string $method, string $url, string $label, ?array $body = null, ?int $kunjunganId = null, bool $retry = true, array $sensitif = []): SatuSehatResponse
    {
        $token = $this->token();
        $payload = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $start = microtime(true);

        try {
            [$status, $raw] = ($this->transport)($method, $url,
                ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json', 'Content-Type' => 'application/json'], $payload, false);
        } catch (ConnectionException $e) {
            $this->log($method, $label, $payload, null, 'Koneksi gagal: '.$e->getMessage(), null, $start, $kunjunganId);
            throw new SatuSehatException('Tidak dapat terhubung ke server SATUSEHAT.', 0, $e);
        }

        if ($status === 401 && $retry) {
            $this->token(true);

            return $this->requestUrl($method, $url, $label, $body, $kunjunganId, false, $sensitif);
        }

        $res = new SatuSehatResponse((int) $status, json_decode($raw, true), $raw);
        $catat = $sensitif ? (string) preg_replace('/"('.implode('|', array_map('preg_quote', $sensitif)).')"\s*:\s*"[^"]*"/', '"$1":"[disamarkan]"', $raw) : $raw;
        $this->log($method, $label, $payload, $res->http, $res->ok() ? ($res->data['resourceType'] ?? $res->data['message'] ?? 'OK') : $res->error(), $catat, $start, $kunjunganId);

        return $res;
    }

    private function httpTransport(string $method, string $url, array $headers, ?string $body, bool $form): array
    {
        $req = Http::withHeaders($headers)->timeout($this->cfg['timeout'] ?? 30);
        if ($body !== null) {
            $req = $req->withBody($body, $form ? 'application/x-www-form-urlencoded' : 'application/json');
        }
        $res = $req->send($method, $url);

        return [$res->status(), $res->body()];
    }

    /**
     * Mencatat resource yang sengaja tidak dikirim (kode resmi tidak bisa ditentukan atau isian kosong) beserta alasannya.
     * Baris log bermetode SKIP, tanpa status HTTP.
     */
    public function catatLewati(string $endpoint, string $alasan, ?int $kunjunganId = null): void
    {
        $this->log('SKIP', $endpoint, null, null, $alasan, null, microtime(true), $kunjunganId);
    }

    private function log(string $method, string $path, ?string $request, ?int $http, ?string $message, ?string $response, float $start, ?int $kunjunganId): void
    {
        SatuSehatLog::create([
            'mode' => $this->mode(), 'method' => $method, 'endpoint' => Str::limit($path, 250, ''),
            'request' => $request !== null ? Str::limit($request, 60000) : null,
            'http_status' => $http, 'message' => $message !== null ? Str::limit($message, 480) : null,
            'response' => $response !== null ? Str::limit($response, 60000) : null,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
            'kunjungan_id' => $kunjunganId, 'rawat_inap_id' => $this->rawatInapId, 'user_id' => auth()->id(),
        ]);
    }
}
