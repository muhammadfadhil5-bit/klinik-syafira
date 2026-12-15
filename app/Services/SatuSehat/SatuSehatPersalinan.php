<?php

namespace App\Services\SatuSehat;

use App\Models\Kunjungan;

/**
 * Data persalinan ibu (Playbook INC bab 4–5): Observation usia kehamilan, waktu lahir, gravida, para, abortus,
 * cara persalinan, keadaan ibu, penolong, dan waktu mulai kala I–IV (kala I dari isian "Mulai kala I", bukan waktu masuk).
 * Belum dikirim: cara sungsang (tidak ada kodenya),
 * keadaan ibu selain "baik", serta seluruh data bayi.
 */
class SatuSehatPersalinan
{
    private const LOINC = 'http://loinc.org';

    private const SNOMED = 'http://snomed.info/sct';

    private const CLINICAL_TERM = 'http://terminology.kemkes.go.id/CodeSystem/clinical-term';

    private const CARA = [
        'spontan' => ['48782003', 'Delivery normal'],
        'vakum' => ['200138003', 'Vacuum extractor delivery - delivered'],
        'sc' => ['200144004', 'Deliveries by cesarean'],
    ];

    public function __construct(private SatuSehatClient $client) {}

    /**
     * Idempoten lewat ss_resources['persalinan'].
     *
     * @param  array<string, mixed>  $ids
     * @param  array{subject:array<string,mixed>, encounter:array<string,mixed>, dokter:array<string,mixed>}  $ref
     * @return list<string> yang dilewati
     */
    public function kirim(Kunjungan $k, array &$ids, array $ref, callable $simpan): array
    {
        $p = $k->persalinan;
        if (! $p) {
            return [];
        }
        $pada = $p->lahir_at ?? $p->masuk_at;
        $waktu = fn ($t) => $t ? ['valueDateTime' => $t->toIso8601String()] : null;
        $angka = fn (?int $n) => $n === null ? null : ['valueInteger' => $n];
        $cara = self::CARA[$p->jenis_persalinan] ?? null;
        $pilihan = fn (string $kode, string $nama) => ['valueCodeableConcept' => ['coding' => [['system' => self::SNOMED, 'code' => $kode, 'display' => $nama]]]];

        $daftar = [
            'usia_kehamilan' => [self::LOINC, '18185-9', 'Gestational age', $p->hpht
                ? ['valueQuantity' => ['value' => round($p->hpht->diffInDays($pada->copy()->startOfDay()) / 7, 1), 'unit' => 'wk', 'system' => 'http://unitsofmeasure.org', 'code' => 'wk']] : null],
            'waktu_lahir' => [self::LOINC, '93857-1', 'Date and time of obstetric delivery', $waktu($p->lahir_at)],
            'gravida' => [self::LOINC, '11996-6', '[#] Pregnancies', $angka($p->gravida)],
            'para' => [self::LOINC, '11977-6', '[#] Parity', $angka($p->para)],
            'abortus' => [self::LOINC, '69043-8', 'Other pregnancy outcomes #', $angka($p->abortus)],
            // Lampiran 1 & 2 INC
            'keadaan_ibu' => [self::SNOMED, '249197004', 'Postpartum condition of mother', ($kodeIbu = config('satusehat_inc.keadaan_ibu.'.$p->keadaan_ibu))
                ? $pilihan(...$kodeIbu) : null],
            // Jenis penolong yang dipilih petugas; bila kosong (data lama), dari peran petugas penolong seperti sebelumnya.
            'penolong' => [self::CLINICAL_TERM, 'OC000013', 'Penolong Persalinan', ($kodePenolong = config('satusehat_inc.penolong.'.($p->jenis_penolong ?: match (true) {
                (bool) $p->penolong?->hasRole('bidan') => 'bidan',
                (bool) $p->penolong?->hasRole('dokter') => 'dokter',
                default => '',
            }))) ? $pilihan(...$kodePenolong) : null],
            'cara' => [self::LOINC, '57071-3', 'Obstetric delivery method', $cara
                ? ['valueCodeableConcept' => ['coding' => [['system' => self::SNOMED, 'code' => $cara[0], 'display' => $cara[1]]]]] : null],
            'kala1' => [self::SNOMED, '249120008', 'Onset of labor first stage', $waktu($p->kala1_at)],
            'kala2' => [self::SNOMED, '249160009', 'Onset of labor second stage', $waktu($p->lengkap_at)],
            'kala3' => [self::CLINICAL_TERM, 'OC000018', 'Onset Kala III', $waktu($p->lahir_at)],
            'kala4' => [self::CLINICAL_TERM, 'OC000019', 'Onset Kala IV', $waktu($p->plasenta_at)],
        ];

        foreach ($daftar as $kunci => [$system, $kode, $nama, $nilai]) {
            if ($nilai === null || ! empty($ids['persalinan'][$kunci])) {
                continue;
            }
            $res = $this->client->post('Observation', [
                'resourceType' => 'Observation',
                'status' => 'final',
                'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'survey', 'display' => 'Survey']]]],
                'code' => ['coding' => [['system' => $system, 'code' => $kode, 'display' => $nama]]],
                'subject' => $ref['subject'],
                'performer' => [$ref['dokter']],
                'encounter' => $ref['encounter'],
                'effectiveDateTime' => $pada->toIso8601String(),
                'issued' => $pada->toIso8601String(),
            ] + $nilai, $k->id);
            if (! $res->ok() || ! $res->id()) {
                throw new SatuSehatException("Persalinan $nama: ".$res->error());
            }
            $ids['persalinan'][$kunci] = $res->id();
            $simpan($ids);
        }

        return array_values(array_filter([
            $p->jenis_persalinan === 'sungsang' ? 'cara persalinan sungsang (tidak ada kodenya)' : null,
            in_array($p->keadaan_ibu, ['komplikasi', 'meninggal'], true) ? 'keadaan ibu (tidak ada di Lampiran 1 INC)' : null,
        ]));
    }
}
