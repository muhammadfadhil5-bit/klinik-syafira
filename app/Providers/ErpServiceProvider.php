<?php

namespace App\Providers;

use App\Models\ObatMutasi;
use App\Models\Pembayaran;
use App\Services\Erp\Akuntansi;
use Illuminate\Support\ServiceProvider;

/** Menghubungkan transaksi operasional ke ERP: setiap pembayaran & mutasi stok otomatis dijurnal. */
class ErpServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Pembayaran::created(fn (Pembayaran $p) => Akuntansi::pembayaranKasir($p));
        ObatMutasi::created(fn (ObatMutasi $m) => Akuntansi::mutasiStok($m));
    }
}
