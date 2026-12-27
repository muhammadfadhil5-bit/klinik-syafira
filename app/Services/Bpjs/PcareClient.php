<?php

namespace App\Services\Bpjs;

use App\Models\BpjsLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Klien HTTP PCare.
 *
 * Header: X-cons-id, X-timestamp (detik UTC), X-signature = base64(HMAC-SHA256("consid&timestamp", secret)),
 * X-authorization = "Basic " + base64("username:password:kdAplikasi"), user_key.
 * Respons terenkripsi: AES-256-CBC, key = SHA256(consid + secret + timestamp), IV = 16 byte pertama key,
 * lalu dekompresi LZString (EncodedURIComponent).
 */
class PcareClient
{
    /** @var callable(string,string,array,?string):array{0:int,1:string} */
    private $transport;

    public function __construct(private array $cfg, ?callable $transport = null)
    {
        $this->transport = $transport ?? $this->httpTransport(...);
    }

    public function mode(): string
    {
        return $this->cfg['mode'] ?? 'simulasi';
    }

    public function simulasi(): bool
    {
        return $this->mode() === 'simulasi';
    }

    /** URL PCare: isian outlet (bila Mode bukan simulasi), selain itu bawaan config sesuai Mode. */
    public function baseUrl(): string
    {
        if (! $this->simulasi() && filled($this->cfg['pcare_url'] ?? null)) {
            return rtrim((string) $this->cfg['pcare_url'], '/');
        }

        return rtrim($this->mode() === 'prod' ? $this->cfg['url_prod'] : $this->cfg['url_dev'], '/');
    }

    /** URL WS Antrean FKTP (Antrol): isian outlet (bila Mode bukan simulasi), selain itu bawaan config sesuai Mode. */
    public function antrolUrl(): string
    {
        if (! $this->simulasi() && filled($this->cfg['antrol_url'] ?? null)) {
            return rtrim((string) $this->cfg['antrol_url'], '/');
        }

        return rtrim($this->mode() === 'prod' ? $this->cfg['antrean_url_prod'] : $this->cfg['antrean_url_dev'], '/');
    }

    /** Endpoint "antrean/..." menuju WS Antrean FKTP; selainnya ke PCare. */
    public static function untukAntrol(string $path): bool
    {
        return str_starts_with(ltrim($path, '/'), 'antrean/');
    }

    public function urlFor(string $path): string
    {
        $path = ltrim($path, '/');

        return (self::untukAntrol($path) ? $this->antrolUrl() : $this->baseUrl()).'/'.$path;
    }

    public function configured(): bool
    {
        return $this->simulasi() || collect(['cons_id', 'secret_key', 'user_key', 'pcare_username', 'pcare_password'])
            ->every(fn ($k) => filled($this->cfg[$k] ?? null));
    }

    public function get(string $path, ?int $kunjunganId = null): PcareResponse { return $this->request('GET', $path, null, $kunjunganId); }
    public function post(string $path, array $body, ?int $kunjunganId = null): PcareResponse { return $this->request('POST', $path, $body, $kunjunganId); }
    public function put(string $path, array $body, ?int $kunjunganId = null): PcareResponse { return $this->request('PUT', $path, $body, $kunjunganId); }
    public function delete(string $path, ?int $kunjunganId = null): PcareResponse { return $this->request('DELETE', $path, null, $kunjunganId); }

    public function request(string $method, string $path, ?array $body = null, ?int $kunjunganId = null): PcareResponse
    {
        if (! $this->configured()) {
            throw new PcareException('Kredensial BPJS PCare outlet ini belum lengkap. Isi Consumer ID, Consumer Secret, PCare User Key, Username, dan Password di menu Outlet → Integrasi.');
        }

        $timestamp = (string) time();
        $url = $this->urlFor($path);
        $payload = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $start = microtime(true);

        try {
            [$status, $raw] = ($this->transport)($method, $url, $this->headers($timestamp, $path), $payload);
        } catch (ConnectionException $e) {
            $this->log($method, $path, $body, null, null, 'Koneksi gagal: '.$e->getMessage(), null, $start, $kunjunganId);
            throw new PcareException('Tidak dapat terhubung ke server BPJS. Periksa koneksi internet atau coba lagi nanti.', 0, $e);
        }

        $json = json_decode($raw, true);
        $meta = is_array($json) ? ($json['metaData'] ?? $json['metadata'] ?? []) : [];
        $data = is_array($json) ? ($json['response'] ?? null) : null;

        if (is_string($data) && $data !== '') {
            $data = $this->decodeResponse($data, $timestamp);
        }

        $res = new PcareResponse(
            (int) $status,
            (int) ($meta['code'] ?? $status),
            isset($meta['message']) ? (string) $meta['message'] : (is_array($json) ? null : Str::limit(strip_tags($raw), 150)),
            $data,
            $raw,
        );

        $this->log($method, $path, $body, $res->http, $res->code, $res->message, $data, $start, $kunjunganId);
        return $res;
    }

    /** Path "antrean/..." memakai Antrol User Key bila terisi; selain itu (dan path PCare) memakai PCare User Key. */
    public function headers(string $timestamp, string $path = ''): array
    {
        $c = $this->cfg;
        $userKey = self::untukAntrol($path) && filled($c['antrol_user_key'] ?? null) ? $c['antrol_user_key'] : $c['user_key'];

        return [
            'X-cons-id' => (string) $c['cons_id'],
            'X-timestamp' => $timestamp,
            'X-signature' => self::signature((string) $c['cons_id'], (string) $c['secret_key'], $timestamp),
            'X-authorization' => 'Basic '.base64_encode("{$c['pcare_username']}:{$c['pcare_password']}:{$c['kd_aplikasi']}"),
            'user_key' => (string) $userKey,
            'Accept' => 'application/json',
        ];
    }

    public static function signature(string $consId, string $secret, string $timestamp): string
    {
        return base64_encode(hash_hmac('sha256', $consId.'&'.$timestamp, $secret, true));
    }

    public function decodeResponse(string $encrypted, string $timestamp): mixed
    {
        $plain = self::decrypt($encrypted, $this->cfg['cons_id'].$this->cfg['secret_key'].$timestamp);
        if ($plain === false) {
            throw new PcareException('Gagal mendekripsi respons BPJS. Periksa consid dan secret key.');
        }
        $json = LZString::decompressFromEncodedURIComponent($plain);
        return json_decode((string) $json, true) ?? $json;
    }

    public static function decrypt(string $base64, string $keyString): string|false
    {
        $key = hash('sha256', $keyString, true);
        return openssl_decrypt(base64_decode($base64), 'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr($key, 0, 16));
    }

    public static function encrypt(string $plain, string $keyString): string
    {
        $key = hash('sha256', $keyString, true);
        return base64_encode(openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr($key, 0, 16)));
    }

    /** Bentuk respons persis seperti server PCare (dipakai simulator & pengujian). */
    public static function encodeResponse(mixed $response, string $keyString): string
    {
        return self::encrypt(LZString::compressToEncodedURIComponent(json_encode($response, JSON_UNESCAPED_UNICODE)), $keyString);
    }

    private function httpTransport(string $method, string $url, array $headers, ?string $payload): array
    {
        $req = Http::withHeaders($headers)->timeout($this->cfg['timeout'] ?? 20);
        $res = $payload === null
            ? $req->send($method, $url)
            : $req->withBody($payload, 'text/plain')->send($method, $url);

        return [$res->status(), $res->body()];
    }

    private function log(string $method, string $path, ?array $body, ?int $http, ?int $code, ?string $message, mixed $data, float $start, ?int $kunjunganId): void
    {
        // Riwayat medis peserta tidak disimpan di log; yang tercatat hanya siapa menarik, kapan, dan untuk kunjungan mana
        if (str_starts_with($path, 'kunjungan/peserta/')) {
            $data = null;
        }

        BpjsLog::create([
            'mode' => $this->mode(),
            'method' => $method,
            'endpoint' => Str::limit($path, 250, ''),
            'request' => $body,
            'http_status' => $http,
            'meta_code' => $code,
            'message' => $message !== null ? Str::limit($message, 250) : null,
            'response' => $data === null ? null : Str::limit(is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE), 60000),
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
            'kunjungan_id' => $kunjunganId,
            'user_id' => auth()->id(),
        ]);
    }
}
