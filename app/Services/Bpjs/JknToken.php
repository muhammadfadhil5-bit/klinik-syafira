<?php

namespace App\Services\Bpjs;

/**
 * Token stateless untuk WS Antrean yang dipanggil Mobile JKN.
 * Format: base64url(json{u,exp}).hmac — ditandatangani APP_KEY + password WS,
 * sehingga mengganti password WS otomatis membatalkan semua token lama.
 */
final class JknToken
{
    public static function issue(string $username, ?int $ttl = null): string
    {
        $payload = self::b64(json_encode(['u' => $username, 'exp' => time() + ($ttl ?? (int) config('bpjs.jkn_token_ttl', 3600))]));
        return $payload.'.'.self::sign($payload);
    }

    /** @return string|null pesan galat, atau null bila valid */
    public static function verify(string $token, string $username): ?string
    {
        $cfgUser = (string) self::cfg('jkn_username');
        if ($cfgUser === '' || (string) self::cfg('jkn_password') === '') return 'WS antrean belum dikonfigurasi di faskes.';
        if ($token === '') return 'Token tidak ditemukan.';

        [$payload, $sig] = array_pad(explode('.', $token, 2), 2, '');
        if (! hash_equals(self::sign($payload), $sig)) return 'Token tidak valid.';

        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        if (! is_array($data) || ! hash_equals((string) ($data['u'] ?? ''), $username) || ! hash_equals($cfgUser, $username)) {
            return 'Token tidak sesuai dengan username.';
        }
        if ((int) ($data['exp'] ?? 0) < time()) return 'Token expired.';

        return null;
    }

    public static function credentialsValid(string $username, string $password): bool
    {
        $u = (string) self::cfg('jkn_username');
        $p = (string) self::cfg('jkn_password');
        return $u !== '' && $p !== '' && hash_equals($u, $username) && hash_equals($p, $password);
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', 'jkn|'.\App\Models\Outlet::aktif()->kode.'|'.$payload, config('app.key').'|'.self::cfg('jkn_password'));
    }

    /** Kredensial WS milik outlet yang sedang dilayani (outlet ikut ditandatangani dalam token). */
    private static function cfg(string $k): string
    {
        return (string) (\App\Models\Outlet::aktif()->konfigurasi('bpjs')[$k] ?? '');
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}
