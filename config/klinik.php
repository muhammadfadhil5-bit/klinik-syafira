<?php

return [
    /*
    | Kode outlet yang dilayani server ini (awalan nomor RM, registrasi, resep, invoice).
    | Setiap server lokal klinik diisi kode outletnya sendiri, mis. A, B, BDG1.
    | Bila kode tidak ditemukan di tabel outlet, outlet pertama yang dipakai (mode satu klinik).
    */
    'outlet_kode' => strtoupper((string) env('OUTLET_KODE', 'A')),
];
