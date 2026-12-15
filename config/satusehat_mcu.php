<?php

/*
 * Kode isian MCU yang dikirim ke SATUSEHAT. Sumber: Playbook MCU v1.0 (Kemenkes, 06 Okt 2026),
 * Lampiran 2 (Kategori MCU), Lampiran 12 (Pemeriksaan Gigi), Lampiran 15 (Kesimpulan Audiometri).
 */
$snomed = 'http://snomed.info/sct';
$kemkes = 'http://terminology.kemkes.go.id';

return [
    // Kategori MCU: Observation TK000659; pilihan Lain-lain membawa tulisan di Observation.note.
    // Padanan keperluan aplikasi -> daftar resmi adalah pilihan kami (Berkala karyawan = Berkala, Haji / umrah = TKHI).
    'keperluan' => [
        'kerja' => [$kemkes, 'TK000660', 'Berkala (pekerja formal)/deteksi dini (pekerja informal)'],
        'pra_kerja' => [$snomed, '225061008', 'Pre-employment screening'],
        'haji' => [$kemkes, 'TK000665', 'TKHI dan Calon Jamaah Haji'],
    ],
    'keperluan_lainnya' => [$snomed, '74964007', 'Other'],

    // Pemeriksaan gigi: Observation SNOMED 278544002 (Tooth finding), lokasi 245543004 (Structure of dentition)
    'gigi' => [
        'normal' => ['Normal', $snomed, '162005007', 'No tooth problem'],
        'karies' => ['Karies', $snomed, '80967001', 'Dental caries'],
        'kalkulus' => ['Kalkulus', $snomed, '17552000', 'Dental calculus'],
        'radix' => ['Radix', $snomed, '66569006', 'Retained dental root'],
        'impaksi' => ['Impaksi', $snomed, '129263008', 'Impacted tooth'],
    ],

    // Kesimpulan audiometri per telinga: Observation TK000698; lokasi kanan 25577004, kiri 89644007.
    // "Tuli total" (473421004, bernama "Deafness of right ear") sengaja tidak dipakai: tidak cocok untuk telinga kiri.
    'pendengaran' => [
        'normal' => ['Normal', $snomed, '162339002', 'Hearing normal'],
        'normal_frek_tinggi' => ['Normal dengan peningkatan ambang dengar di frekuensi tinggi', $kemkes, 'TK000699', 'Normal dengan peningkatan ambang dengar di frekuensi tinggi'],
        'konduktif_ringan' => ['Tuli konduktif ringan', $snomed, '1052356002', 'Mild conductive hearing loss'],
        'konduktif_sedang' => ['Tuli konduktif sedang', $snomed, '1055222003', 'Moderate conductive hearing loss'],
        'konduktif_berat' => ['Tuli konduktif berat', $snomed, '1055223008', 'Severe conductive hearing loss'],
        'sensorineural_ringan' => ['Tuli sensorineural ringan', $snomed, '1055226000', 'Mild sensorineural hearing loss'],
        'sensorineural_sedang' => ['Tuli sensorineural sedang', $snomed, '1055227009', 'Moderate sensorineural hearing loss'],
        'sensorineural_berat' => ['Tuli sensorineural berat', $snomed, '1055228004', 'Severe sensorineural hearing loss'],
        'campur_ringan' => ['Tuli campur ringan', $kemkes, 'TK000700', 'Tuli campur ringan'],
        'campur_sedang' => ['Tuli campur sedang', $snomed, '77507001', 'Mixed conductive AND sensorineural hearing loss'],
        'campur_berat' => ['Tuli campur berat', $kemkes, 'TK000701', 'Tuli campur berat'],
    ],
];
