<?php

/*
| Pemetaan kartu aplikasi lama (id_kartu) ke penjamin klinik-syafira (id tabel penjamins).
| Buat dulu penjaminnya di Data Master, lalu isi id-nya di sini atau lewat .env.
| Susunan ini mengikuti usulan PRD bagian 3.3 (PT-7, belum dikonfirmasi klinik).
*/

$umum = env('MIGRASI_PENJAMIN_UMUM');
$bpjs = env('MIGRASI_PENJAMIN_BPJS');

return [
    // Dipakai bila pasien tidak punya kartu (id_kartu 0 atau tidak dikenal).
    'umum' => $umum,

    'kartu' => [
        12 => $bpjs,                             // BPJS Umum
        13 => $umum,                             // Poli Umum
        14 => env('MIGRASI_PENJAMIN_INHEALTH'),  // Inhealt
        15 => $umum,                             // Poli Gigi
        16 => $bpjs,                             // BPJS Gigi
    ],
];
