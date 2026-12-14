<?php

namespace Database\Seeders;

use App\Models\Tindakan;
use Illuminate\Database\Seeder;

/**
 * Contoh daftar pemeriksaan laboratorium (dengan parameter & nilai rujukan dewasa) dan radiologi.
 * Aman dijalankan berulang: item dicari berdasarkan kode. Nilai rujukan wajib disesuaikan dengan alat & metode lab klinik.
 */
class PenunjangSeeder extends Seeder
{
    public function run(): void
    {
        $lab = [
            ['TD-001', 'Pemeriksaan gula darah sewaktu', 25000, [['Glukosa sewaktu', 'mg/dL', 70, 199]]],
            ['TD-002', 'Pemeriksaan kolesterol', 35000, [['Kolesterol total', 'mg/dL', null, 200]]],
            ['TD-003', 'Pemeriksaan asam urat', 25000, [['Asam urat', 'mg/dL', 2.4, 7.0]]],
            ['LAB-001', 'Darah rutin', 60000, [
                ['Hemoglobin', 'g/dL', 12, 17.5], ['Leukosit', '10³/µL', 4, 11], ['Trombosit', '10³/µL', 150, 450],
                ['Hematokrit', '%', 36, 52], ['Eritrosit', '10⁶/µL', 4.0, 6.0],
            ]],
            ['LAB-002', 'Urine rutin', 40000, [
                ['Warna', null, null, null, 'Kuning jernih'], ['Protein', null, null, null, 'Negatif'], ['Glukosa', null, null, null, 'Negatif'],
                ['Leukosit', '/LPB', 0, 5], ['Eritrosit', '/LPB', 0, 2],
            ]],
            ['LAB-003', 'Gula darah puasa', 25000, [['Glukosa puasa', 'mg/dL', 70, 99]]],
            ['LAB-004', 'HbA1c', 150000, [['HbA1c', '%', null, 5.7]]],
            ['LAB-005', 'SGOT / SGPT', 70000, [['SGOT (AST)', 'U/L', null, 35], ['SGPT (ALT)', 'U/L', null, 45]]],
            ['LAB-006', 'Widal', 50000, [['S. typhi O', null, null, null, '< 1/80'], ['S. typhi H', null, null, null, '< 1/80']]],
            ['LAB-007', 'Tes kehamilan (HCG urine)', 30000, [['HCG', null, null, null, 'Negatif']]],
        ];
        // Kode LOINC (lampiran LOINC Laboratorium SATUSEHAT): [jenis sampel, kode panel, kode tiap parameter]
        $loinc = [
            'TD-001' => ['darah', null, ['2345-7']],
            'TD-002' => ['darah', null, ['2093-3']],
            'TD-003' => ['darah', null, ['3084-1']],
            'LAB-001' => ['darah', '58410-2', ['718-7', '26464-8', '26515-7', '20570-8', '26453-1']],
            'LAB-002' => ['urine', '24356-8', ['5778-6', '2887-8', '2349-9', '20455-2', '32776-7']],
            'LAB-003' => ['darah', null, ['1558-6']],
            'LAB-004' => ['darah', null, ['4548-4']],
            'LAB-005' => ['darah', null, ['1920-8', '1742-6']],
            'LAB-006' => ['darah', null, ['17566-1', '22529-2']],
            'LAB-007' => ['urine', null, ['2112-1']],
        ];
        foreach ($lab as $i => [$kode, $nama, $tarif, $parameter]) {
            $t = Tindakan::updateOrCreate(['kode' => $kode], ['nama' => $nama, 'kategori' => 'Laboratorium', 'jenis_penunjang' => 'lab', 'tarif' => $tarif, 'icd9_kode' => '90.59']);
            if ($t->parameters()->doesntExist()) {
                foreach ($parameter as $u => $p) {
                    $t->parameters()->create(['nama' => $p[0], 'satuan' => $p[1], 'rujukan_min' => $p[2], 'rujukan_max' => $p[3], 'rujukan_teks' => $p[4] ?? null, 'urutan' => $u]);
                }
            }
            // Hanya mengisi yang masih kosong, supaya kode yang diubah lewat layar master tidak tertimpa
            [$spesimen, $panel, $kodeParameter] = $loinc[$kode];
            $t->update(['spesimen' => $t->spesimen ?? $spesimen, 'loinc' => $t->loinc ?? $panel]);
            foreach ($parameter as $u => $p) {
                $t->parameters()->where('nama', $p[0])->whereNull('loinc')->update(['loinc' => $kodeParameter[$u]]);
            }
        }

        foreach ([
            ['RAD-001', 'Rontgen thorax PA', 150000, '87.44'],
            ['RAD-002', 'Rontgen ekstremitas', 125000, '88.29'],
            ['RAD-003', 'USG abdomen', 250000, '88.76'],
            ['RAD-004', 'USG kehamilan (obstetri)', 200000, '88.78'],
        ] as [$kode, $nama, $tarif, $icd9]) {
            Tindakan::updateOrCreate(['kode' => $kode], ['nama' => $nama, 'kategori' => 'Radiologi', 'jenis_penunjang' => 'rad', 'tarif' => $tarif, 'icd9_kode' => $icd9]);
        }
    }
}
