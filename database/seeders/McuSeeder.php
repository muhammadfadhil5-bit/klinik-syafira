<?php

namespace Database\Seeders;

use App\Models\Icd10;
use App\Models\Tindakan;
use Illuminate\Database\Seeder;

/**
 * Contoh paket medical check-up (harga umum contoh) berisi item lab & radiologi dari PenunjangSeeder.
 * Aman dijalankan berulang; paket yang sudah ada tidak diubah isinya.
 */
class McuSeeder extends Seeder
{
    public function run(): void
    {
        Icd10::firstOrCreate(['kode' => 'Z00.0'], ['nama' => 'Pemeriksaan kesehatan umum']);

        $paket = [
            ['MCU-01', 'MCU Basic', 250000, ['LAB-001', 'LAB-002', 'TD-001']],
            ['MCU-02', 'MCU Karyawan', 450000, ['LAB-001', 'LAB-002', 'LAB-003', 'TD-002', 'TD-003', 'RAD-001']],
            ['MCU-03', 'MCU Eksekutif', 950000, ['LAB-001', 'LAB-002', 'LAB-003', 'LAB-004', 'LAB-005', 'TD-002', 'TD-003', 'RAD-001', 'RAD-003']],
            ['MCU-04', 'Surat Keterangan Sehat', 75000, []],
        ];
        foreach ($paket as [$kode, $nama, $tarif, $isi]) {
            $p = Tindakan::firstOrCreate(['kode' => $kode], ['nama' => $nama, 'kategori' => Tindakan::PAKET_MCU, 'tarif' => $tarif, 'icd9_kode' => '89.7']);
            if ($p->wasRecentlyCreated && $isi) {
                $p->paketItems()->sync(Tindakan::whereIn('kode', $isi)->whereNotNull('jenis_penunjang')->pluck('id'));
            }
        }
    }
}
