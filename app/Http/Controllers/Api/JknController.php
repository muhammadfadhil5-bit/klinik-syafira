<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Bpjs\JknAntreanService;
use App\Services\Bpjs\JknToken;
use Illuminate\Http\Request;

/**
 * WS Antrean FKTP sisi faskes — endpoint yang didaftarkan ke BPJS untuk dipanggil Mobile JKN.
 * Base URL: {APP_URL}/api/jkn
 */
class JknController extends Controller
{
    public function __construct(private JknAntreanService $svc) {}

    public function token(Request $request)
    {
        if (! JknToken::credentialsValid((string) $request->header('x-username'), (string) $request->header('x-password'))) {
            return response()->json(JknAntreanService::fail('Username atau password tidak sesuai.'));
        }

        return response()->json(JknAntreanService::ok(['token' => JknToken::issue((string) $request->header('x-username'))]));
    }

    public function status(string $kodepoli, string $tanggalperiksa)
    {
        return response()->json($this->svc->status($kodepoli, $tanggalperiksa));
    }

    public function ambil(Request $request)
    {
        return response()->json($this->svc->ambil($request->all()));
    }

    public function sisa(string $nomorkartu, string $kodepoli, string $tanggalperiksa)
    {
        return response()->json($this->svc->sisa($nomorkartu, $kodepoli, $tanggalperiksa));
    }

    public function batal(Request $request)
    {
        return response()->json($this->svc->batal($request->all()));
    }

    public function peserta(Request $request)
    {
        return response()->json($this->svc->pasienBaru($request->all()));
    }
}
