<?php

namespace Database\Seeders;

use App\Models\Outlet;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Akun bidan demo & daftar tindakan persalinan (tarif contoh). Aman dijalankan berulang (dicari berdasarkan kode/username).
 * Unit VK dibuat otomatis saat ibu pertama didaftarkan bila layanan persalinan aktif di outlet.
 */
class PersalinanSeeder extends Seeder
{
    public function run(): void
    {
        $tindakan = [
            ['VK-001', 'Pertolongan persalinan normal', 1500000, '73.59'],
            ['VK-002', 'Penjahitan robekan perineum derajat 1–2', 300000, '75.69'],
            ['VK-003', 'Manual plasenta', 500000, '75.4'],
            ['VK-004', 'Pemasangan infus & oksitosin drip', 150000, '99.18'],
            ['VK-005', 'Perawatan bayi baru lahir (IMD, vit K, HB0)', 200000, '99.55'],
            ['VK-006', 'Observasi persalinan / partograf', 250000, '89.29'],
            ['VK-007', 'Ekstraksi vakum', 1000000, '72.79'],
        ];
        foreach ($tindakan as [$kode, $nama, $tarif, $icd9]) {
            Tindakan::updateOrCreate(['kode' => $kode], ['nama' => $nama, 'kategori' => 'Persalinan', 'tarif' => $tarif, 'icd9_kode' => $icd9]);
        }

        $outlet = Outlet::aktif();
        $bidan = User::firstOrCreate(['username' => 'bidan'], ['name' => 'Bd. Nur Aini, S.Keb', 'email' => 'bidan@klinik.test', 'password' => 'password', 'role' => 'bidan']);
        $bidan->outlets()->syncWithoutDetaching([$outlet->id]);
    }
}
