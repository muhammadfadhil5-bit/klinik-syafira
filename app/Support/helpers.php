<?php

if (! function_exists('rp')) {
    /** Format rupiah: rp(15000) → "Rp 15.000"; negatif ditulis dalam kurung. */
    function rp($n, bool $kurung = true): string
    {
        $n = (float) $n;
        $s = 'Rp '.number_format(abs($n), 0, ',', '.');
        return $n < 0 ? ($kurung ? "($s)" : "-$s") : $s;
    }
}
