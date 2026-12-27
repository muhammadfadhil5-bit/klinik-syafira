<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tindakan medis hanya oleh tenaga kesehatan: admin boleh melihat halamannya, tetapi tidak mengisi.
 */
class TenagaKesehatan
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if((bool) $request->user()?->hanyaLihatMedis(), 403, 'Admin hanya dapat melihat. Tindakan medis dilakukan oleh tenaga kesehatan.');

        return $next($request);
    }
}
