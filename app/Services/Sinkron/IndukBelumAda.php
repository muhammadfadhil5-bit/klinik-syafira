<?php

namespace App\Services\Sinkron;

use RuntimeException;

/**
 * Baris kiriman merujuk data induk yang belum tiba di server ini. Baris ditunda (dicoba lagi setelah induknya tiba),
 * bukan disimpan dengan rujukan kosong, agar tautan seperti jurnal → pembayaran tidak hilang.
 */
class IndukBelumAda extends RuntimeException {}
