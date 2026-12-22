<?php

use App\Http\Controllers\Api\JknController;
use App\Http\Controllers\Api\SinkronController;
use App\Http\Middleware\JknAuth;
use App\Http\Middleware\JknOutlet;
use Illuminate\Support\Facades\Route;

// WS Antrean FKTP (Mobile JKN) — base URL yang didaftarkan ke BPJS per outlet/faskes:
//   {APP_URL}/api/jkn/{kode-outlet}   mis. /api/jkn/B
//   {APP_URL}/api/jkn                 outlet bawaan (OUTLET_KODE)
$jkn = function () {
    Route::get('auth', [JknController::class, 'token']);

    Route::middleware(JknAuth::class)->group(function () {
        Route::get('antrean/status/{kodepoli}/{tanggalperiksa}', [JknController::class, 'status']);
        Route::post('antrean', [JknController::class, 'ambil']);
        Route::get('antrean/sisapeserta/{nomorkartu}/{kodepoli}/{tanggalperiksa}', [JknController::class, 'sisa']);
        Route::put('antrean/batal', [JknController::class, 'batal']);
        Route::post('peserta', [JknController::class, 'peserta']);
    });
};
Route::prefix('jkn')->middleware(['throttle:120,1', JknOutlet::class])->group($jkn);
Route::prefix('jkn/{outlet}')->where(['outlet' => '[A-Za-z0-9]{1,5}'])->middleware(['throttle:120,1', JknOutlet::class])->group($jkn);

// Hibrid cloud: server lokal outlet mengirim antrean sinkron ke pusat (token koneksi outlet sebagai Bearer)
Route::post('sinkron/kirim', [SinkronController::class, 'terima'])->middleware('throttle:sinkron-kirim');
// Hibrid cloud: server lokal outlet menarik data master dari pusat
Route::get('sinkron/tarik/{tabel}', [SinkronController::class, 'tarik'])->where('tabel', '[a-z0-9_]+')->middleware('throttle:sinkron-tarik');
// Hibrid cloud: pemulihan server lokal outlet (seluruh data transaksi milik outlet)
Route::get('sinkron/pulih/{tabel}', [SinkronController::class, 'pulih'])->where('tabel', '[a-z0-9_]+')->middleware('throttle:sinkron-pulih');
