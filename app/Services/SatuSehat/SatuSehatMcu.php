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
 * Riwayat kebiasaan (merokok, lama merokok, batang per hari, vape, alkohol, aktivitas fisik) dan skrining gejala TB
 * (QuestionnaireResponse Q0045, hanya pertanyaan yang dijawab). Indeks Brinkman: kode 72166-2, nilai {index}, interpretasi SNOMED menurut rentang
 * Playbook. Playbook menulis sistem kodenya SNOMED, tetapi sandbox SATUSEHAT menolaknya ("Code not found: '72166-2' in system
 * http://snomed.info/sct"), jadi dipakai sistem LOINC yang diterima server.
 * Keperluan MCU, gigi, dan kesimpulan pendengaran per telinga memakai pilihan resmi di config/satusehat_mcu.php (Playbook MCU v1.0).
 * Pemeriksaan fisik rinci (mata, telinga, hidung, rongga mulut, wajah, ginekologi) dan buta warna normal/parsial/total memakai
 * config/satusehat_fisik_rinci.php (Playbook MCU bab 4), termasuk lidah, gusi, dan interpretasi tekanan intraokular (lihat catatan di config).
 * Belum dikirim: visus yang bukan pecahan (mis. "6/6") dan pemeriksaan lain yang diisi teks bebas.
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
        if ($warna = config('satusehat_fisik_rinci.buta_warna.'.($m->fisik['buta_warna'] ?? ''))) {
            $daftar['buta_warna'] = [$kode(self::SNOMED, '193683001', 'Color blindness'), ['valueCodeableConcept' => $kode(...$warna)]];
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

        // Riwayat kebiasaan (Playbook MCU bab 3.3).
        $sosial = 'social-history';
        $unit = 'http://unitsofmeasure.org';
        if ($c = config('satusehat_mcu.merokok.'.($a['merokok_status'] ?? ''))) {
            $daftar['merokok'] = [$kode('http://loinc.org', '72166-2', 'Tobacco smoking status'), ['valueCodeableConcept' => $kode(self::SNOMED, $c[1], $c[2])], $sosial];
            if ($a['merokok_status'] !== 'tidak' && is_numeric($a['merokok_tahun'] ?? null)) {
                $daftar['merokok_tahun'] = [$kode(self::SNOMED, '228487000', 'Total time smoked'),
                    ['valueQuantity' => ['value' => (float) $a['merokok_tahun'], 'unit' => 'year', 'system' => $unit, 'code' => 'a']], $sosial];
            }
            if ($a['merokok_status'] !== 'tidak' && is_numeric($a['merokok_batang'] ?? null)) {
                $daftar['merokok_batang'] = [$kode('http://loinc.org', '67744-3', 'Approximately how many cigarettes did you smoke on average'),
                    ['valueRatio' => ['numerator' => ['value' => (float) $a['merokok_batang'], 'unit' => 'number', 'system' => $unit, 'code' => '{#}'],
                        'denominator' => ['value' => 1, 'unit' => 'day', 'system' => $unit, 'code' => 'd']]], $sosial];
            }
            if ($ib = $m->brinkman()) {
                $daftar['brinkman'] = [$kode('http://loinc.org', '72166-2', 'Tobacco smoking status'),
                    ['valueQuantity' => ['value' => $ib['nilai'], 'unit' => '{index}', 'system' => $unit, 'code' => '{index}'],
                        'interpretation' => [$kode(self::SNOMED, config("satusehat_mcu.brinkman.{$ib['kategori']}.1"), config("satusehat_mcu.brinkman.{$ib['kategori']}.2"))]],
                    $sosial, ['merokok_batang', 'merokok_tahun']];
            }
        }
        if ($c = config('satusehat_mcu.vape.'.($a['vape_status'] ?? ''))) {
            $daftar['vape'] = [$kode('http://loinc.org', '105045-9', 'Electronic cigarette status'), ['valueCodeableConcept' => $kode(self::SNOMED, $c[1], $c[2])], $sosial];
        }
        if ($c = config('satusehat_mcu.alkohol.'.($a['alkohol_status'] ?? ''))) {
            $daftar['alkohol'] = [$kode('http://loinc.org', '11331-6', 'History of Alcohol use'), ['valueCodeableConcept' => $kode(self::SNOMED, $c[1], $c[2])], $sosial];
        }
        if ($c = config('satusehat_mcu.aktivitas.'.($a['aktivitas_fisik'] ?? ''))) {
            $daftar['aktivitas_fisik'] = [$kode(self::SNOMED, '68130003', 'Physical activity'), ['valueCodeableConcept' => $kode($c[1], $c[2], $c[3])], $sosial];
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

        // Status kelaikan (Playbook MCU v1.0 bab 14 Resume MCU, butir 10): kesimpulan dokter saat lembar divalidasi.
        if ($pilih = config('satusehat_mcu.kelaikan.'.$m->kategori)) {
            $daftar['kelaikan'] = [$kode(self::SNOMED, '901681000000103', 'Assessment of fitness for work'), ['valueCodeableConcept' => $kode(...$pilih)]];
        }

        // Hubungan dengan pekerjaan (bab 14 butir 8, boolean + catatan) dan status kesehatan (butir 9): kesimpulan dokter saat validasi.
        if (in_array($m->hubungan_kerja, ['ada', 'tidak'], true)) {
            $daftar['hubungan_kerja'] = [$kode(...config('satusehat_mcu.hubungan_kerja.kode')), ['valueBoolean' => $m->hubungan_kerja === 'ada']
                + ($m->hubungan_kerja === 'ada' && filled($m->hubungan_kerja_catatan) ? ['note' => [['text' => $m->hubungan_kerja_catatan]]] : [])];
        }
        if ($pilih = config('satusehat_mcu.status_kesehatan.nilai.'.$m->status_kesehatan)) {
            $daftar['status_kesehatan'] = [$kode(...config('satusehat_mcu.status_kesehatan.kode')), ['valueCodeableConcept' => $kode(...$pilih)]];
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

        // Pemeriksaan fisik rinci (Playbook MCU bab 4): satu Observation per isian dan sisi.
        $rinci = $m->fisik['rinci'] ?? [];
        foreach (McuPemeriksaan::isianRinci() as $i) {
            $item = $i['item'];
            $pilih = config('satusehat_fisik_rinci.opsi.'.$item['opsi'].'.'.($rinci[$i['kunci']] ?? ''));
            if (! $pilih) {
                continue;
            }
            $dataKode = $i['sisi'] && isset($item['code_sisi']) ? $item['code_sisi'][$i['sisi']] : $item['code'];
            $lokasi = $i['sisi'] && isset($item['sisi']) ? $item['sisi'][$i['sisi']] : ($item['site'] ?? null);
            $daftar['r_'.$i['kunci']] = [$kode(...$dataKode),
                ($lokasi ? ['bodySite' => $kode(...$lokasi)] : []) + ['valueCodeableConcept' => $kode($pilih[1], $pilih[2], $pilih[3])],
                'exam', $item['kunci'] === 'kesimpulan_visus' ? ['visus_od', 'visus_os', 'r_mata_visus_dekat_kanan', 'r_mata_visus_dekat_kiri'] : []];
        }
        $angka = fn (string $isian) => str_replace(',', '.', (string) ($rinci[$isian] ?? ''));
        $diopter = fn (float $nilai, string $satuan = '[diop]') => ['value' => $nilai, 'unit' => $satuan, 'system' => 'http://unitsofmeasure.org', 'code' => $satuan];
        foreach (config('satusehat_fisik_rinci.angka.tio') as $sisi => $kodeTio) {
            if (is_numeric($angka("mata_tio_$sisi"))) {
                $interpretasi = config('satusehat_fisik_rinci.opsi.tio.'.($rinci["mata_tioint_$sisi"] ?? ''));
                $daftar["r_mata_tio_$sisi"] = [$kode(...$kodeTio), ['valueQuantity' => $diopter((float) $angka("mata_tio_$sisi"), 'mm[Hg]')]
                    + ($interpretasi ? ['interpretation' => [$kode($interpretasi[1], $interpretasi[2], $interpretasi[3])]] : [])];
            }
        }
        foreach (config('satusehat_fisik_rinci.angka.refraksi_jauh') as $sisi => $kodeRef) {
            $komponen = [];
            foreach ([['sph', 'OC000136', 'Trial lens sferis', '[diop]'], ['cyl', 'OC000137', 'Trial lens silinder', '[diop]'], ['axis', 'OC000002', 'Trial lens axis', 'deg']] as [$bagian, $kodeKomponen, $nama, $satuan]) {
                if (is_numeric($angka("mata_refjauh_{$sisi}_$bagian"))) {
                    $komponen[] = ['code' => $kode('http://terminology.kemkes.go.id/CodeSystem/clinical-term', $kodeKomponen, $nama),
                        'valueQuantity' => $diopter((float) $angka("mata_refjauh_{$sisi}_$bagian"), $satuan)];
                }
            }
            if ($komponen) {
                $daftar["r_mata_refjauh_$sisi"] = [$kode(...$kodeRef), ['valueString' => McuPemeriksaan::refraksiJauhTeks($rinci, $sisi), 'component' => $komponen]];
            }
        }
        foreach (config('satusehat_fisik_rinci.angka.refraksi_dekat') as $sisi => $kodeRef) {
            if (is_numeric($angka("mata_refdekat_$sisi"))) {
                $daftar["r_mata_refdekat_$sisi"] = [$kode(...$kodeRef), ['valueString' => 'Add '.$angka("mata_refdekat_$sisi"),
                    'component' => [['code' => $kode(self::SNOMED, '251796008', 'Spherical addition'), 'valueQuantity' => $diopter((float) $angka("mata_refdekat_$sisi"))]]]];
            }
        }

        foreach ($daftar as $kunci => $d) {
            [$code, $nilai] = $d;
            $kategori = $d[2] ?? 'exam';
            if (! empty($ids['mcu'][$kunci])) {
                continue;
            }
            if (! empty($d[3])) {
                $asal = collect($d[3])->map(fn ($x) => $ids['mcu'][$x] ?? null)->filter()->map(fn ($id) => ['reference' => 'Observation/'.$id])->values()->all();
                if ($asal) {
                    $nilai['derivedFrom'] = $asal;
                }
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

        // Skrining gejala TB (Questionnaire Q0045): hanya pertanyaan yang dijawab ya atau tidak.
        if (empty($ids['mcu']['tb'])) {
            $item = [];
            foreach (config('satusehat_mcu.tb') as $no => $teks) {
                $jawab = $a["tb_$no"] ?? null;
                if (in_array($jawab, ['ya', 'tidak'], true)) {
                    $item[] = ['linkId' => (string) $no, 'text' => $teks, 'answer' => [['valueBoolean' => $jawab === 'ya']]];
                }
            }
            if ($item) {
                $res = $this->client->post('QuestionnaireResponse', [
                    'resourceType' => 'QuestionnaireResponse',
                    'questionnaire' => 'https://fhir.kemkes.go.id/Questionnaire/Q0045',
                    'status' => 'completed',
                    'subject' => $ref['subject'],
                    'encounter' => $ref['encounter'],
                    'authored' => $m->divalidasi_at->toIso8601String(),
                    'author' => $ref['dokter'],
                    'source' => $ref['subject'],
                    'item' => $item,
                ], $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException('MCU skrining TB: '.$res->error());
                }
                $ids['mcu']['tb'] = $res->id();
                $simpan($ids);
            }
        }
    }
}
