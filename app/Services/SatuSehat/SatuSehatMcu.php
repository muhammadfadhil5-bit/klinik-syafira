<?php

namespace App\Services\SatuSehat;

use App\Models\Kunjungan;
use App\Models\McuPemeriksaan;

/**
 * Isian khusus MCU: lingkar perut (SNOMED 396552003, Playbook Gizi "Lingkar Perut"), IMT (LOINC 39156-5,
 * Playbook Gizi & Skrining PTM; interpretasi Lampiran 8 MCU), dan buta warna "normal" (contoh resmi MCU).
 * Keperluan MCU, gigi, dan kesimpulan pendengaran per telinga memakai pilihan resmi di config/satusehat_mcu.php (Playbook MCU v1.0).
 * Belum dikirim: visus (aplikasi tidak mencatat dengan/tanpa koreksi), buta warna parsial/total
 * (tidak ada kodenya), dan pemeriksaan lain yang diisi teks bebas.
 */
class SatuSehatMcu
{
    private const SNOMED = 'http://snomed.info/sct';

    public function __construct(private SatuSehatClient $client) {}

    /**
     * Idempoten lewat ss_resources['mcu']. Hanya lembar MCU yang sudah divalidasi.
     *
     * @param  array<string, mixed>  $ids
     * @param  array{subject:array<string,mixed>, encounter:array<string,mixed>, dokter:array<string,mixed>}  $ref
     */
    public function kirim(Kunjungan $k, array &$ids, array $ref, callable $simpan): void
    {
        $m = $k->mcu;
        if (! $m?->divalidasi_at) {
            return;
        }
        $kode = fn (string $system, string $code, string $display) => ['coding' => [['system' => $system, 'code' => $code, 'display' => $display]]];
        $daftar = [];

        $perut = (float) str_replace(',', '.', (string) ($m->fisik['lingkar_perut'] ?? ''));
        if ($perut > 0) {
            $daftar['lingkar_perut'] = [$kode(self::SNOMED, '396552003', 'Abdominal circumference'),
                ['valueQuantity' => ['value' => $perut, 'unit' => 'cm', 'system' => 'http://unitsofmeasure.org', 'code' => 'cm']]];
        }
        if ($imt = $m->imt()) {
            [$code, $display] = match (true) {
                $imt['nilai'] < 18.5 => ['248342006', 'Underweight'],
                $imt['nilai'] < 23 => ['43664005', 'Normal weight'],
                $imt['nilai'] < 25 => ['238131007', 'Overweight'],
                $imt['nilai'] < 30 => ['443371000124107', 'Obese class I'],
                default => ['443381000124105', 'Obese class II'],
            };
            $daftar['imt'] = [$kode('http://loinc.org', '39156-5', 'Body mass index (BMI) [Ratio]'),
                ['valueQuantity' => ['value' => $imt['nilai'], 'unit' => 'kg/m2', 'system' => 'http://unitsofmeasure.org', 'code' => 'kg/m2'],
                    'interpretation' => [$kode(self::SNOMED, $code, $display)]]];
        }
        if (($m->fisik['buta_warna'] ?? null) === 'normal') {
            $daftar['buta_warna'] = [$kode(self::SNOMED, '193683001', 'Color blindness'),
                ['valueCodeableConcept' => $kode(self::SNOMED, '827066007', 'Normal color vision')]];
        }

        // Keperluan MCU (Kategori MCU, TK000659). Yang tidak punya padanan resmi dikirim sebagai Lain-lain dengan tulisannya.
        if ($m->keperluan) {
            $padanan = config('satusehat_mcu.keperluan.'.$m->keperluan);
            $lain = config('satusehat_mcu.keperluan_lainnya');
            $pilih = $padanan ?? $lain;
            $daftar['keperluan'] = [$kode('http://terminology.kemkes.go.id', 'TK000659', 'Kategori MCU'),
                ['valueCodeableConcept' => $kode(...$pilih)]
                + ($padanan ? [] : ['note' => [['text' => McuPemeriksaan::KEPERLUAN[$m->keperluan] ?? $m->keperluan]]]), 'survey'];
        }

        // Gigi: satu Observation per pilihan; pendengaran: satu per telinga.
        foreach ((array) ($m->fisik['gigi_kondisi'] ?? []) as $pil) {
            if ($c = config('satusehat_mcu.gigi.'.$pil)) {
                $daftar['gigi_'.$pil] = [$kode(self::SNOMED, '278544002', 'Tooth finding'),
                    ['bodySite' => $kode(self::SNOMED, '245543004', 'Structure of dentition'), 'valueCodeableConcept' => $kode($c[1], $c[2], $c[3])]];
            }
        }
        foreach (['kanan' => ['25577004', 'Right ear structure'], 'kiri' => ['89644007', 'Left ear structure']] as $sisi => [$lokasi, $namaLokasi]) {
            if ($c = config('satusehat_mcu.pendengaran.'.($m->fisik['pendengaran_'.$sisi] ?? ''))) {
                $daftar['dengar_'.$sisi] = [$kode('http://terminology.kemkes.go.id', 'TK000698', 'Kesimpulan Audiometri'),
                    ['bodySite' => $kode(self::SNOMED, $lokasi, $namaLokasi), 'valueCodeableConcept' => $kode($c[1], $c[2], $c[3])]];
            }
        }

        foreach ($daftar as $kunci => $d) {
            [$code, $nilai] = $d;
            $kategori = $d[2] ?? 'exam';
            if (! empty($ids['mcu'][$kunci])) {
                continue;
            }
            $res = $this->client->post('Observation', [
                'resourceType' => 'Observation',
                'status' => 'final',
                'category' => [$kode('http://terminology.hl7.org/CodeSystem/observation-category', $kategori, $kategori === 'survey' ? 'Survey' : 'Exam')],
                'code' => $code,
                'subject' => $ref['subject'],
                'performer' => [$ref['dokter']],
                'encounter' => $ref['encounter'],
                'effectiveDateTime' => $m->divalidasi_at->toIso8601String(),
                'issued' => $m->divalidasi_at->toIso8601String(),
            ] + $nilai, $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("MCU $kunci: ".$res->error());
            }
            $ids['mcu'][$kunci] = $res->id();
            $simpan($ids);
        }
    }
}
