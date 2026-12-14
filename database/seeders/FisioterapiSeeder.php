<?php

namespace Database\Seeders;

use App\Models\Outlet;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Daftar modalitas/tindakan fisioterapi (tarif contoh) dan akun fisioterapis demo. Aman dijalankan berulang.
 * Unit fisioterapi dibuat otomatis saat sesi pertama dicatat bila layanan fisioterapi aktif di outlet.
 */
class FisioterapiSeeder extends Seeder
{
    public function run(): void
    {
        $tindakan = [
            ['FT-001', 'Asesmen fisioterapi', 75000, '93.01'],
            ['FT-002', 'TENS (stimulasi listrik)', 60000, '93.39'],
            ['FT-003', 'Ultrasound terapi', 65000, '93.35'],
            ['FT-004', 'Infra red', 40000, '93.35'],
            ['FT-005', 'Microwave diathermy', 60000, '93.34'],
            ['FT-006', 'Terapi latihan / exercise', 75000, '93.19'],
            ['FT-007', 'Manual terapi / mobilisasi sendi', 90000, '93.16'],
            ['FT-008', 'Traksi lumbal / servikal', 70000, '93.21'],
            ['FT-009', 'Kinesio taping', 85000, '93.59'],
            ['FT-010', 'Fisioterapi dada / chest physiotherapy', 70000, '93.99'],
        ];
        foreach ($tindakan as [$kode, $nama, $tarif, $icd9]) {
            Tindakan::updateOrCreate(['kode' => $kode], ['nama' => $nama, 'kategori' => 'Fisioterapi', 'tarif' => $tarif, 'icd9_kode' => $icd9]);
        }

        $ft = User::firstOrCreate(['username' => 'fisioterapis'], ['name' => 'Rizky Fisioterapis, S.Tr.Ft', 'email' => 'fisioterapis@klinik.test', 'password' => 'password', 'role' => 'fisioterapis']);
        $ft->outlets()->syncWithoutDetaching([Outlet::aktif()->id]);
    }
}
