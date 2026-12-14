<?php

return [
    /*
    | Kode outlet yang dilayani server ini (awalan nomor RM, registrasi, resep, invoice).
    | Setiap server lokal klinik diisi kode outletnya sendiri, mis. A, B, BDG1.
    | Bila kode tidak ditemukan di tabel outlet, outlet pertama yang dipakai (mode satu klinik).
    */
    'outlet_kode' => strtoupper((string) env('OUTLET_KODE', 'A')),

    /*
    | Hibrid cloud. Peran server ini:
    |  - pusat  : server cloud (bawaan); melayani outlet online dan menerima kiriman server lokal.
    |  - outlet : server lokal di satu outlet; tetap melayani saat cloud / internet bermasalah,
    |             perubahan dicatat ke antrean sinkron bila setelan "Hibrid cloud" outlet aktif.
    | pusat_url & sinkron_token hanya diisi di server lokal (token dibuat dari setelan outlet di pusat).
    */
    'peran' => in_array(env('KLINIK_PERAN'), ['pusat', 'outlet'], true) ? env('KLINIK_PERAN') : 'pusat',
    'pusat_url' => env('KLINIK_PUSAT_URL'),
    'sinkron_token' => env('KLINIK_SINKRON_TOKEN'),
];
