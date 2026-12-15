<?php

/**
 * Kode resmi tambahan untuk kunjungan poli gigi.
 * Sumber: Playbook Gigi (satusehat.kemkes.go.id/platform/docs/id/interoperability/rawat-jalan-gigi/),
 * bab 3 "Pengiriman Data Anamnesis", Tabel 3 butir 1 "Golongan Darah" (Observation kategori survey).
 */
return [
    // Observation.code LOINC 883-9; nilai LOINC per golongan darah di data pasien (A, B, AB, O)
    'golongan_darah' => [
        'kode' => ['http://loinc.org', '883-9', 'ABO group [Type] in Blood'],
        'nilai' => [
            'A' => ['LA19710-5', 'Group A'],
            'B' => ['LA19709-7', 'Group B'],
            'AB' => ['LA28449-9', 'Group AB'],
            'O' => ['LA19708-9', 'Group O'],
        ],
    ],

    // Rhesus: Observation LOINC 10331-7 (Playbook Gigi bab 3 butir 2)
    'rhesus' => [
        'kode' => ['http://loinc.org', '10331-7', 'Rh [Type] in Blood'],
        'nilai' => ['+' => ['LA6576-8', 'Positive'], '-' => ['LA6577-6', 'Negative']],
    ],

    // Status kehamilan: Observation LOINC 82810-3 (Playbook Gigi bab 3 butir 3). Label = pilihan jawaban di Playbook.
    'kehamilan' => [
        'kode' => ['http://loinc.org', '82810-3', 'Pregnancy status'],
        'nilai' => ['hamil' => ['Hamil', '77386006', 'Pregnancy'], 'tidak_hamil' => ['Tidak Hamil', '60001007', 'Not pregnant']],
    ],

    /**
     * Oral Hygiene Index Simplified (Playbook Gigi bab 4 butir 1, Tabel 4; nilai di Lampiran 2 dan 3, gigi di Lampiran 1).
     * Enam gigi indeks: FDI => permukaan yang dinilai. Skor 1-3 punya kode; skor 0 tidak punya kode di Lampiran, jadi tidak dikirim.
     * Skor total DI/CI/OHIS dan interpretasinya (OC000056, OC000057, OC000058, OI000029-31) tidak dikirim: Playbook merujuk rumus
     * ke Permenkes 30/2022 yang belum dibaca.
     */
    'ohis' => [
        'gigi' => [16 => 'bukal', 11 => 'labial', 26 => 'bukal', 36 => 'lingual', 31 => 'labial', 46 => 'lingual'],
        'sistem' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term',
        'debris' => ['OC000062', 'Debris Indeks', [
            1 => ['OV000097', 'Terdapat debris pada 1/3 permukaan servikal gigi atau dijumpai stain ekstrinsik'],
            2 => ['OV000098', 'Terdapat debris pada 1/3 – 2/3 permukaan gigi'],
            3 => ['OV000099', 'Terdapat debris pada > 2/3 permukaan gigi'],
        ]],
        'kalkulus' => ['OC000063', 'Kalkulus Indeks', [
            1 => ['OV000100', 'Terdapat kalkulus supragingiva pada 1/3 permukaan servikal gigi tanpa kalkulus subgingiva'],
            2 => ['OV000101', 'Terdapat kalkulus supragingiva pada 1/3 – 2/3 permukaan gigi dan/atau terdapat kalkulus subgingiva berupa titik-titik yang tidak melingkari leher gigi'],
            3 => ['OV000102', 'Terdapat kalkulus supragingiva pada > 2/3 permukaan gigi dan/atau terdapat kalkulus subgingiva yang melingkari leher gigi'],
        ]],
    ],

    // Prognosis: ClinicalImpression kode SNOMED 20481000 (Playbook Gigi bab 11 merujuk ke Resume Medis RJ bab 23, Tabel 27)
    'prognosis' => [
        'kode' => ['http://snomed.info/sct', '20481000', 'Determination of prognosis'],
        'nilai' => [
            'baik' => ['Baik', '170968001', 'Prognosis good'],
            'dubia_bonam' => ['Dubia et bonam / cenderung baik', '65872000', 'Fair prognosis'],
            'dubia_malam' => ['Dubia et malam / cenderung tidak baik', '67334001', 'Guarded prognosis'],
            'tidak_baik' => ['Tidak baik', '170969009', 'Prognosis bad'],
        ],
    ],
];
