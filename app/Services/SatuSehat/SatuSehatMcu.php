<?php

namespace App\Services\SatuSehat;

use App\Models\Kunjungan;
use App\Models\McuPemeriksaan;

/**
 * Isian khusus MCU: lingkar perut (SNOMED 396552003, Playbook Gizi "Lingkar Perut"), IMT (LOINC 39156-5,
 * Playbook Gizi & Skrining PTM; interpretasi Lampiran 8 MCU), dan buta warna "normal" (contoh resmi MCU).
 * Visus jauh OD/OS (LOINC 98505-1 / 98504-4, Playbook MCU) dikirim sebagai "tanpa koreksi": aplikasi hanya mencatat satu
 * nilai tanpa keterangan kacamata, dan klinik belum meminta isian itu (pilihan kami, bukan ketentuan).
 * Klasifikasi tekanan darah (SNOMED 268607006 "Hypertension risk level", interpretasi Lampiran 9) diturunkan dari tensi lembar MCU;
 * kategorinya diambil yang lebih tinggi antara sistolik dan diastolik (pilihan kami: Playbook hanya memberi rentang).
 * Pendidikan terakhir, status bekerja (dengan nama institusi, satuan kerja, lama bekerja) dan lima kelompok pajanan kerja
 * (Playbook MCU bab 2.1 dan 3.1). Pajanan dikirim hanya bila dijawab "ya", tiap pilihan yang dicentang menjadi komponen bernilai true
 * (mengikuti pola asesmen awal: jawaban "tidak" tidak dikirim).
 * Keperluan MCU, gigi, dan kesimpulan pendengaran per telinga memakai pilihan resmi di config/satusehat_mcu.php (Playbook MCU v1.0).
 * Belum dikirim: visus yang bukan pecahan (mis. "6/6"), buta warna parsial/total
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

        // Data pekerjaan: pendidikan terakhir dan status bekerja (+ institusi, satuan kerja, lama bekerja sebagai komponen).
        $a = $m->anamnesis ?? [];
        if ($c = config('satusehat_mcu.pendidikan.'.($a['pendidikan'] ?? ''))) {
            $daftar['pendidikan'] = [$kode('http://loinc.org', '82589-3', 'Highest level of education'),
                ['valueCodeableConcept' => $kode('http://loinc.org', $c[1], $c[2])], 'social-history'];
        }
        if (in_array($a['status_bekerja'] ?? null, ['bekerja', 'tidak'], true)) {
            $kerja = $a['status_bekerja'] === 'bekerja';
            $komponen = [];
            if ($kerja && filled($m->instansi)) {
                $komponen[] = ['code' => $kode(self::SNOMED, '398321007', 'Institution name'), 'valueString' => $m->instansi];
            }
            if ($kerja && filled($a['satuan_kerja'] ?? null)) {
                $komponen[] = ['code' => $kode('http://terminology.kemkes.go.id', 'TK000653', 'Satuan Kerja / Departemen / Divisi'), 'valueString' => $a['satuan_kerja']];
            }
            if ($kerja && ($l = config('satusehat_mcu.lama_bekerja.'.($a['lama_bekerja'] ?? '')))) {
                $komponen[] = ['code' => $kode('http://terminology.kemkes.go.id', 'TK000654', 'Lama Bekerja'), 'valueCodeableConcept' => $kode('http://terminology.kemkes.go.id', $l[1], $l[2])];
            }
            $daftar['status_bekerja'] = [$kode('http://loinc.org', '67875-5', 'Employment status - current'),
                ['valueCodeableConcept' => $kerja ? $kode(self::SNOMED, '224363007', 'Employed') : $kode('http://loinc.org', 'LA17956-6', 'Unemployed')]
                + ($komponen ? ['component' => $komponen] : []), 'social-history'];
        }

        // Riwayat pajanan di tempat kerja: satu Observation per kelompok yang dijawab "ya".
        foreach (config('satusehat_mcu.pajanan') as $g => $grup) {
            $pilihan = array_values(array_filter((array) ($a["pajanan_{$g}_opsi"] ?? []), fn ($o) => isset($grup['opsi'][$o])));
            if (($a["pajanan_$g"] ?? null) !== 'ya' || ! $pilihan) {
                continue;
            }
            $komponen = array_map(fn ($o) => ['code' => $kode($grup['opsi'][$o][1], $grup['opsi'][$o][2], $grup['opsi'][$o][3]), 'valueBoolean' => true], $pilihan);
            $ket = trim((string) ($a["pajanan_{$g}_ket"] ?? ''));
            $daftar["pajanan_$g"] = [$kode(...$grup['kode']), ['component' => $komponen]
                + (in_array('lain', $pilihan, true) && $ket !== '' ? ['note' => [['text' => $ket]]] : []), 'survey'];
        }

        // Klasifikasi tekanan darah (Playbook MCU bab 4.1c): valueRatio sistolik/diastolik + interpretasi Lampiran 9, derivedFrom 2 Observation tanda vital.
        if (preg_match('~^(\d{2,3})/(\d{2,3})$~', (string) ($m->fisik['td'] ?? ''), $td) && ! empty($ids['observation']['sistol']) && ! empty($ids['observation']['diastol'])) {
            [$sis, $dia] = [(int) $td[1], (int) $td[2]];
            $tingkat = max(match (true) { $sis >= 180 => 5, $sis >= 160 => 4, $sis >= 140 => 3, $sis >= 130 => 2, $sis >= 120 => 1, default => 0 },
                match (true) { $dia >= 110 => 5, $dia >= 100 => 4, $dia >= 90 => 3, $dia >= 85 => 2, $dia >= 80 => 1, default => 0 });
            $klinis = 'http://terminology.kemkes.go.id/CodeSystem/clinical-term';
            [$sistem, $kodeTd, $namaTd] = $sis >= 140 && $dia < 90 ? [self::SNOMED, '56218007', 'Systolic hypertension'] : [
                [$klinis, 'OI000040', 'Tekanan Darah Optimal'], [self::SNOMED, '2004005', 'Normal blood pressure'], [$klinis, 'OI000041', 'Tekanan Darah Normal Tinggi'],
                [self::SNOMED, '827069000', 'Stage 1 hypertension'], [self::SNOMED, '827068008', 'Stage 2 hypertension'], [$klinis, 'OI000042', 'Hipertensi Derajat 3'],
            ][$tingkat];
            $mmhg = fn (int $v) => ['value' => $v, 'unit' => 'mm[Hg]', 'system' => 'http://unitsofmeasure.org', 'code' => 'mm[Hg]'];
            $daftar['klasifikasi_td'] = [$kode(self::SNOMED, '268607006', 'Hypertension risk level'),
                ['valueRatio' => ['numerator' => $mmhg($sis), 'denominator' => $mmhg($dia)],
                    'interpretation' => [$kode($sistem, $kodeTd, $namaTd)],
                    'derivedFrom' => [['reference' => 'Observation/'.$ids['observation']['sistol']], ['reference' => 'Observation/'.$ids['observation']['diastol']]]], 'vital-signs'];
        }

        // Visus jauh: nilai pecahan seperti 6/6 atau 6/7,5, dikirim sebagai valueRatio dalam meter.
        foreach (['visus_od' => ['98505-1', 'Visual acuity far uncorrected Right eye'], 'visus_os' => ['98504-4', 'Visual acuity far uncorrected Left eye']] as $isian => [$loinc, $nama]) {
            if (preg_match('~^\s*(\d+(?:[.,]\d+)?)\s*/\s*(\d+(?:[.,]\d+)?)\s*$~', (string) ($m->fisik[$isian] ?? ''), $x) && (float) $x[2] > 0) {
                $ukuran = fn (string $v) => ['value' => (float) str_replace(',', '.', $v), 'unit' => 'm', 'system' => 'http://unitsofmeasure.org', 'code' => 'm'];
                $daftar[$isian] = [$kode('http://loinc.org', $loinc, $nama), ['valueRatio' => ['numerator' => $ukuran($x[1]), 'denominator' => $ukuran($x[2])]]];
            }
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
                'category' => [$kode('http://terminology.hl7.org/CodeSystem/observation-category', $kategori, ['survey' => 'Survey', 'vital-signs' => 'Vital Signs', 'social-history' => 'Social history'][$kategori] ?? 'Exam')],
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
