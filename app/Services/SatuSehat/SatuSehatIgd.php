<?php

namespace App\Services\SatuSehat;

use App\Models\IgdTriase;
use App\Models\Kunjungan;
use Illuminate\Support\Carbon;

/**
 * Triase & gawat darurat (Playbook Pelayanan IGD bab 3): Observation kedatangan, level triase (CTAS),
 * penilaian ABC, tanda vital saat triase, Procedure triase, dan Composition "Triage note".
 * Sarana transportasi kedatangan (ambulans, mobil, motor, lain-lain), surat pengantar rujukan, kategori triase (warna),
 * ABCDE dan kajian risiko jatuh (Morse, Humpty Dumpty, Edmonson) mengikuti Playbook IGD bab 3 dan 5.
 * Skala nyeri triase dikirim sebagai NRS (0–10).
 */
class SatuSehatIgd
{
    private const LOINC = 'http://loinc.org';

    private const SNOMED = 'http://snomed.info/sct';

    private const KEMKES = 'http://terminology.kemkes.go.id';

    private const CLINICAL_TERM = 'http://terminology.kemkes.go.id/CodeSystem/clinical-term';

    /** Level triase 1–5 → jawaban CTAS */
    private const CTAS = [1 => 'LA6112-2', 2 => 'LA6113-0', 3 => 'LA6114-8', 4 => 'LA6115-5', 5 => 'LA10137-0'];

    public function __construct(private SatuSehatClient $client) {}

    /**
     * Idempoten lewat ss_resources['triase']. Dokumen triase diperbarui bila disposisi berubah.
     *
     * @param  array<string, mixed>  $ids
     * @param  array{subject:array<string,mixed>, encounter:array<string,mixed>, dokter:array<string,mixed>, org:string}  $ref
     */
    public function kirim(Kunjungan $k, array &$ids, array $ref, callable $simpan): void
    {
        $t = $k->triase;
        if (! $t || $t->level === null) {
            return;
        }
        $waktu = ($t->triase_at ?? $t->tiba_at)->copy();

        $post = function (string $kunci, string $resource, array $body, string $nama) use (&$ids, $k, $simpan) {
            if (empty($ids['triase'][$kunci])) {
                $res = $this->client->post($resource, $body, $k->id);
                if (! $res->ok() || ! $res->id()) {
                    throw new SatuSehatException("Triase $nama: ".$res->error());
                }
                $ids['triase'][$kunci] = $res->id();
                $simpan($ids);
            }

            return ['reference' => "$resource/".$ids['triase'][$kunci]];
        };

        $kode = fn (string $system, string $code, string $display) => ['coding' => [['system' => $system, 'code' => $code, 'display' => $display]]];
        $obs = fn (string $kategori, array $code, Carbon $pada) => [
            'resourceType' => 'Observation',
            'status' => 'final',
            'category' => [$kode('http://terminology.hl7.org/CodeSystem/observation-category', $kategori, ucwords(str_replace('-', ' ', $kategori)))],
            'code' => $code,
            'subject' => $ref['subject'],
            'performer' => [$ref['dokter']],
            'encounter' => $ref['encounter'],
            'effectiveDateTime' => $pada->toIso8601String(),
            'issued' => $pada->toIso8601String(),
        ];

        // Kedatangan: sarana transportasi, surat pengantar rujukan & kondisi saat tiba.
        // Pasien lama yang hanya punya cara datang "ambulans" tetap dikirim sebagai ambulans.
        $datang = [];
        $sarana = $t->sarana ?: ($t->cara_datang === 'ambulans' ? 'ambulans' : null);
        if ($sarana && isset(IgdTriase::SARANA[$sarana])) {
            [, $sistem, $kodeSarana, $namaSarana] = IgdTriase::SARANA[$sarana];
            $nilai = $kode($sistem, $kodeSarana, $namaSarana);
            if ($sarana === 'lain' && filled($t->sarana_ket)) {
                $nilai['text'] = $t->sarana_ket;
            }
            $datang[] = $post('transportasi', 'Observation', $obs('survey', $kode(self::LOINC, '74286-6', 'Transport mode to hospital'), $t->tiba_at)
                + ['valueCodeableConcept' => $nilai], 'sarana transportasi');
        }
        if ($t->surat_rujukan !== null) {
            $datang[] = $post('surat_rujukan', 'Observation', $obs('survey', $kode(self::CLINICAL_TERM, 'OC000034', 'Surat Pengantar Rujukan'), $t->tiba_at)
                + ['valueBoolean' => (bool) $t->surat_rujukan], 'surat pengantar rujukan');
        }
        $level = (int) $t->level;
        $ctas = $post('ctas', 'Observation', $obs('survey', $kode(self::LOINC, '75910-0', 'Canadian triage and acuity scale [CTAS]'), $waktu)
            + ['valueCodeableConcept' => $level === 0
                ? $kode(self::SNOMED, '63238001', 'Dead on arrival at hospital')
                : $kode(self::LOINC, self::CTAS[$level], (string) $level)], 'level');
        $datang[] = $ctas;

        // Penilaian ABC
        $komponen = [];
        foreach ([['airway', IgdTriase::AIRWAY, '69046-1', 'Airway status'], ['breathing', IgdTriase::BREATHING, '103776-1', 'Breathing'],
            ['circulation', IgdTriase::CIRCULATION, '28256-6', 'Circulation status [OMAHA]']] as [$kolom, $opsi, $loinc, $nama]) {
            if (isset($opsi[$t->$kolom])) {
                $komponen[] = ['code' => $kode(self::LOINC, $loinc, $nama), 'valueString' => $opsi[$t->$kolom]];
            }
        }
        // D (Disability) = GCS yang dicatat di layar triase; E (Exposure) = catatan pemeriksaan tubuh terbuka
        if ($t->gcs() !== null) {
            $komponen[] = ['code' => $kode(self::LOINC, '101720-1', 'Disability status'), 'valueString' => "GCS {$t->gcs()} (E{$t->gcs_e} V{$t->gcs_v} M{$t->gcs_m})"];
        }
        if (trim((string) $t->exposure) !== '') {
            $komponen[] = ['code' => $kode(self::LOINC, '104964-2', 'Exposure description Narrative'), 'valueString' => trim($t->exposure)];
        }
        $abc = $komponen ? $post('abcde', 'Observation', $obs('exam', $kode(self::KEMKES, 'TK000316', 'Penilaian ABCDE'), $waktu) + ['component' => $komponen], 'penilaian ABCDE') : null;

        // Kategori triase (warna) bila petugas memilihnya
        $warna = $t->warna_triase !== null && isset(IgdTriase::WARNA[$t->warna_triase]) ? $post('warna_triase', 'Observation', $obs('exam', $kode(self::SNOMED, '273887006', 'Triage index'), $waktu)
            + ['valueCodeableConcept' => $kode(self::SNOMED, IgdTriase::WARNA[$t->warna_triase][1], IgdTriase::WARNA[$t->warna_triase][2])], 'kategori triase') : null;

        // Kajian risiko jatuh (bab 5): skor dan interpretasinya
        $jatuh = [];
        if ($interpretasi = $t->interpretasiJatuh()) {
            $kodeSkala = match ($t->skala_jatuh) {
                'morse' => $kode(self::LOINC, '59461-4', 'Fall risk level [Morse Fall Scale]'),
                'humpty_dumpty' => $kode(self::CLINICAL_TERM, 'OC000035', 'Humpty Dumpty Scale'),
                default => $kode(self::CLINICAL_TERM, 'OC000036', 'Edmonson Psychiatric Fall Risk Assessment'),
            };
            $jatuh[] = $post('risiko_jatuh', 'Observation', $obs('exam', $kodeSkala, $waktu) + [
                'valueQuantity' => ['value' => (int) $t->skor_jatuh, 'unit' => '{score}', 'system' => 'http://unitsofmeasure.org', 'code' => '{score}'],
                'interpretation' => [['coding' => [['system' => self::CLINICAL_TERM, 'code' => $interpretasi[0], 'display' => $interpretasi[1]]], 'text' => $interpretasi[1]]],
            ], 'risiko jatuh');
        }

        // Tanda vital saat triase (pengukuran tersendiri, bukan yang di layar dokter)
        $vital = [];
        foreach (['sistol' => 'td_sistolik', 'diastol' => 'td_diastolik', 'nadi' => 'nadi', 'respirasi' => 'respirasi', 'suhu' => 'suhu', 'spo2' => 'spo2'] as $kunci => $kolom) {
            if ($t->$kolom === null || (float) $t->$kolom <= 0) {
                continue;
            }
            [$loinc, $display, $unit, $tampil] = SatuSehatService::VITAL[$kunci];
            $vital[] = $post("vital_$kunci", 'Observation', $obs('vital-signs', $kode(self::LOINC, $loinc, $display), $waktu)
                + ['valueQuantity' => ['value' => $t->$kolom + 0, 'unit' => $tampil, 'system' => 'http://unitsofmeasure.org', 'code' => $unit]], $display);
        }

        // Asesmen nyeri (bab 5): skala NRS dikirim dulu, lalu Observation "Pain" merujuknya
        $nyeri = [];
        if ($t->nyeri !== null) {
            $anggota = $t->nyeri > 0 ? [$post('skala_nyeri', 'Observation', $obs('survey', $kode(self::SNOMED, '1172399009', 'Numeric rating scale score'), $waktu)
                + ['valueInteger' => (int) $t->nyeri], 'skala nyeri')] : [];
            $nyeri = [$post('nyeri', 'Observation', $obs('survey', $kode(self::SNOMED, '22253000', 'Pain'), $waktu)
                + ['valueBoolean' => $t->nyeri > 0] + ($anggota ? ['hasMember' => $anggota] : []), 'nyeri'), ...$anggota];
        }

        $prosedur = $post('prosedur', 'Procedure', [
            'resourceType' => 'Procedure',
            'status' => 'completed',
            'category' => $kode(self::KEMKES, 'TK000028', 'Diagnostic procedure'),
            'code' => $kode(self::SNOMED, '225390008', 'Triage'),
            'subject' => $ref['subject'],
            'encounter' => $ref['encounter'],
            'performedPeriod' => ['start' => $t->tiba_at->toIso8601String(), 'end' => $waktu->copy()->max($t->tiba_at)->toIso8601String()],
            'performer' => [['actor' => $ref['dokter']]],
        ], 'prosedur');

        // Catatan dokter IGD, dikirim bila diisi. Sumber: Playbook IGD bab 8 (riwayat perjalanan penyakit), bab 14 (rasional klinis)
        // dan bab 23 (perencanaan pemulangan: Observation OC000055 + CarePlan SNOMED 736372004).
        $catat = $t->disposisi_at ?? $waktu;
        $impresi = fn (array $code, string $teks) => [
            'resourceType' => 'ClinicalImpression',
            'status' => 'completed',
            'code' => $code,
            'subject' => $ref['subject'],
            'encounter' => $ref['encounter'],
            'effectiveDateTime' => $catat->toIso8601String(),
            'date' => $catat->toIso8601String(),
            'assessor' => $ref['dokter'],
            'summary' => $teks,
        ];
        if (filled($t->riwayat_perjalanan)) {
            $post('riwayat', 'ClinicalImpression', $impresi($kode(self::SNOMED, '312850006', 'History of disorder'), $t->riwayat_perjalanan), 'riwayat perjalanan penyakit');
        }
        if (filled($t->rasional_klinis)) {
            $post('rasional', 'ClinicalImpression', $impresi($kode(self::KEMKES, 'TK000056', 'Rasional Klinis'), $t->rasional_klinis), 'rasional klinis');
        }
        if ($t->kriteria_pulang && isset(config('satusehat_igd.kriteria_pulang')[$t->kriteria_pulang])) {
            [$sistem, $kodeKriteria, $namaKriteria] = config('satusehat_igd.kriteria_pulang')[$t->kriteria_pulang];
            $post('kriteria_pulang', 'Observation', $obs('survey', $kode(self::CLINICAL_TERM, 'OC000055', 'Kriteria Pasien yang dilakukan Rencana Pemulangan'), $catat)
                + ['valueCodeableConcept' => $kode($sistem, $kodeKriteria, $namaKriteria)], 'kriteria perencanaan pemulangan');
        }
        if (filled($t->rencana_pulang)) {
            $post('rencana_pulang', 'CarePlan', [
                'resourceType' => 'CarePlan',
                'title' => 'Perencanaan Pemulangan Pasien',
                'status' => 'active',
                'intent' => 'plan',
                'category' => [$kode(self::SNOMED, '736372004', 'Discharge care plan')],
                'description' => $t->rencana_pulang,
                'subject' => $ref['subject'],
                'encounter' => $ref['encounter'],
                'created' => $catat->toIso8601String(),
                'author' => $ref['dokter'],
            ], 'perencanaan pemulangan');
        }

        $bagian = fn (string $judul, array $code, array $entry) => ['title' => $judul, 'code' => $code, 'entry' => $entry];
        $section = [$bagian('Kedatangan', $kode(self::LOINC, '11459-5', 'Mode of arrival'), $datang)];
        if (! empty($ids['keluhan'])) {
            $section[] = $bagian('Keluhan utama', $kode(self::LOINC, '10154-3', 'Chief complaint'), [['reference' => 'Condition/'.$ids['keluhan']]]);
        }
        if ($abc) {
            $section[] = $bagian('Penilaian ABCDE', $kode(self::KEMKES, 'TK000316', 'Penilaian ABCDE'), [$abc]);
        }
        if ($vital) {
            $section[] = $bagian('Tanda Vital', $kode(self::LOINC, '8716-3', 'Vital signs'), $vital);
        }
        $section[] = $bagian('Triase', $kode(self::LOINC, '11283-9', 'Acuity assessment'), [$ctas, ...($warna ? [$warna] : []), ...$jatuh, ...$nyeri, $prosedur]);
        if ($t->disposisi) {
            $section[] = $bagian('Rencana / Disposisi IGD', $kode(self::LOINC, '11302-7', 'ED disposition'), [['reference' => $ref['encounter']['reference']]]);
        }

        $dokumen = [
            'resourceType' => 'Composition',
            'identifier' => ['system' => 'http://sys-ids.kemkes.go.id/composition/'.$ref['org'], 'value' => $k->no_registrasi.'-TRIASE'],
            'status' => 'final',
            'type' => $kode(self::LOINC, '75500-9', 'Triage note'),
            'category' => [$kode(self::LOINC, 'LP173421-1', 'Report')],
            'subject' => $ref['subject'],
            'encounter' => $ref['encounter'],
            'date' => $waktu->toIso8601String(),
            'author' => [$ref['dokter']],
            'title' => 'Dokumen Triase IGD',
            'custodian' => ['reference' => 'Organization/'.$ref['org']],
            'section' => $section,
        ];
        $baru = empty($ids['triase']['dokumen']);
        $post('dokumen', 'Composition', $dokumen, 'dokumen');
        if (! $baru && ($ids['triase']['dokumen_disposisi'] ?? null) !== $t->disposisi) {
            $res = $this->client->put('Composition/'.$ids['triase']['dokumen'], ['id' => $ids['triase']['dokumen']] + $dokumen, $k->id);
            if (! $res->ok()) {
                throw new SatuSehatException('Triase dokumen: '.$res->error());
            }
        }
        $ids['triase']['dokumen_disposisi'] = $t->disposisi;
    }
}
