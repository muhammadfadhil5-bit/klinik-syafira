<?php

namespace App\Http\Middleware;

use App\Services\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Catat setiap aktivitas pengguna yang login: halaman yang dibuka dan aksi (POST/PUT/PATCH/DELETE) beserta isian form.
 * Isian rahasia (password, token, kredensial) tidak pernah disimpan. Request data JSON/polling tidak dicatat agar log tetap terbaca.
 */
class CatatAktivitas
{
    private const RAHASIA = ['password', 'password_confirmation', 'password_lama', 'current_password', '_token', '_method', 'kredensial', 'captcha'];

    /** Endpoint latar (polling, lookup, aset) yang tidak bermakna sebagai aktivitas. */
    private const ABAIKAN = ['lookup/*', 'antrean/layar/data', 'outlet-logo/*', 'organisasi-logo', 'up', 'notifikasi*', 'broadcasting/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        if (! $user || $request->is(...self::ABAIKAN) || ($request->isMethod('GET') && $request->expectsJson())) {
            return $response;
        }

        $ubah = ! $request->isMethod('GET') && ! $request->isMethod('HEAD');
        $nama = $request->route()?->getName();
        Audit::catat('request', $ubah ? $request->method() : 'lihat', [
            'keterangan' => ($nama ?: $request->path()).($ubah ? ' → '.$response->getStatusCode() : ''),
            'sesudah' => $ubah ? $this->isian($request) : null,
        ]);

        return $response;
    }

    /** @return array<string, mixed>|null */
    private function isian(Request $request): ?array
    {
        $data = collect($request->except(self::RAHASIA))->map(function ($v) {
            if ($v instanceof UploadedFile) {
                return '[file '.$v->getClientOriginalName().']';
            }

            return is_string($v) && mb_strlen($v) > 300 ? mb_substr($v, 0, 300).'…' : $v;
        })->all();
        $json = json_encode($data);

        return $data === [] ? null : (strlen((string) $json) > 20000 ? ['_ringkas' => mb_substr((string) $json, 0, 20000)] : $data);
    }
}
