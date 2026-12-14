<?php

namespace Database\Seeders;

use App\Models\Ambulans;
use App\Models\Tindakan;
use Illuminate\Database\Seeder;

/**
 * Tarif ambulans (dasar per jenis tugas termasuk 10 km pertama + per km berikutnya; harga contoh) dan dua armada demo
 * di outlet aktif. Aman dijalankan berulang.
 */
class AmbulansSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['AMB-GD', 'Ambulans gawat darurat (≤ 10 km)', 350000],
            ['AMB-RJK', 'Ambulans rujukan (≤ 10 km)', 300000],
            ['AMB-AJ', 'Ambulans antar / jemput pasien (≤ 10 km)', 200000],
            ['AMB-JNZ', 'Mobil jenazah (≤ 10 km)', 300000],
            ['AMB-KM', 'Ambulans per km (di atas 10 km)', 7500],
        ] as [$kode, $nama, $tarif]) {
            Tindakan::updateOrCreate(['kode' => $kode], ['nama' => $nama, 'kategori' => 'Ambulans', 'tarif' => $tarif]);
        }

        foreach ([['AMB-1', 'B 1234 KLS', 'gawat_darurat', 45210], ['AMB-2', 'B 5678 KLS', 'transport', 23870]] as [$kode, $nopol, $jenis, $km]) {
            Ambulans::firstOrCreate(['kode' => $kode], ['nopol' => $nopol, 'jenis' => $jenis, 'odometer' => $km]);
        }
    }
}
