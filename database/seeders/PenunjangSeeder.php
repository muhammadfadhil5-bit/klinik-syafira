<?php

namespace Database\Seeders;

use App\Models\PenunjangParameter;
use App\Models\Tindakan;
use Illuminate\Database\Seeder;

/**
 * Contoh daftar pemeriksaan laboratorium (dengan parameter & nilai rujukan dewasa) dan radiologi.
 * Aman dijalankan berulang: item dicari berdasarkan kode. Nilai rujukan wajib disesuaikan dengan alat & metode lab klinik.
 */
class PenunjangSeeder extends Seeder
{
    /**
     * Kode LOINC & spesimen per pemeriksaan bawaan (diverifikasi ke basis data LOINC).
     *
     * @var array<string, array{0: string, 1: string|null, 2?: array<string, string>}> kode tindakan => [LOINC, spesimen, [nama parameter => LOINC]]
     */
    public const LOINC = [
        'TD-001' => ['2345-7', 'serum', ['Glukosa sewaktu' => '2345-7']],
        'TD-002' => ['2093-3', 'serum', ['Kolesterol total' => '2093-3']],
        'TD-003' => ['3084-1', 'serum', ['Asam urat' => '3084-1']],
        'LAB-001' => ['58410-2', 'darah', ['Hemoglobin' => '718-7', 'Leukosit' => '6690-2', 'Trombosit' => '777-3', 'Hematokrit' => '4544-3', 'Eritrosit' => '789-8']],
        'LAB-002' => ['24356-8', 'urin', ['Warna' => '5778-6', 'Protein' => '20454-5', 'Glukosa' => '25428-4', 'Leukosit' => '5821-4', 'Eritrosit' => '13945-1']],
        'LAB-003' => ['1558-6', 'serum', ['Glukosa puasa' => '1558-6']],
        'LAB-004' => ['4548-4', 'darah', ['HbA1c' => '4548-4']],
        'LAB-005' => ['24325-3', 'serum', ['SGOT (AST)' => '1920-8', 'SGPT (ALT)' => '1742-6']],
        'LAB-006' => ['42959-7', 'serum', ['S. typhi O' => '42959-7', 'S. typhi H' => '42960-5']],
        'LAB-007' => ['2106-3', 'urin', ['HCG' => '2106-3']],
        'RAD-001' => ['24648-8', null],
        'RAD-002' => ['37637-6', null],
        'RAD-003' => ['24558-9', null],
        'RAD-004' => ['11525-3', null],
    ];

    /**
     * Isi kode LOINC & spesimen pemeriksaan bawaan yang masih kosong (isian manual tidak ditimpa).
     *
     * @return int jumlah baris tindakan/parameter yang diisi
     */
    public static function isiKodeLoinc(): int
    {
        $diisi = 0;
        foreach (Tindakan::whereIn('kode', array_keys(self::LOINC))->get() as $tindakan) {
            [$loinc, $spesimen] = self::LOINC[$tindakan->kode];
            $isian = array_filter([
                'loinc_kode' => $tindakan->loinc_kode ? null : $loinc,
                'spesimen' => $tindakan->spesimen ? null : $spesimen,
            ]);
            if ($isian) {
                $tindakan->update($isian);
                $diisi++;
            }

            $kodeParameter = array_change_key_case(self::LOINC[$tindakan->kode][2] ?? [], CASE_LOWER);
            foreach (PenunjangParameter::where('tindakan_id', $tindakan->id)->whereNull('loinc_kode')->get() as $parameter) {
                if ($kode = $kodeParameter[mb_strtolower(trim($parameter->nama))] ?? null) {
                    $parameter->update(['loinc_kode' => $kode]);
                    $diisi++;
                }
            }
        }

        return $diisi;
    }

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
        foreach ($lab as $i => [$kode, $nama, $tarif, $parameter]) {
            $t = Tindakan::updateOrCreate(['kode' => $kode], ['nama' => $nama, 'kategori' => 'Laboratorium', 'jenis_penunjang' => 'lab', 'tarif' => $tarif, 'icd9_kode' => '90.59']);
            if ($t->parameters()->doesntExist()) {
                foreach ($parameter as $u => $p) {
                    $t->parameters()->create(['nama' => $p[0], 'satuan' => $p[1], 'rujukan_min' => $p[2], 'rujukan_max' => $p[3], 'rujukan_teks' => $p[4] ?? null, 'urutan' => $u]);
                }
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

        self::isiKodeLoinc();
    }
}
