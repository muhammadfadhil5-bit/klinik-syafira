<?php

/**
 * Kondisi saat meninggalkan rumah sakit untuk SATUSEHAT: Condition dengan kode SNOMED CT.
 * Sumber: Playbook Resume Medis Rawat Jalan bab 26 (Tabel 32) dan Lampiran Standar Terminologi SATUSEHAT v12.0, bab 10.5 Condition.code.
 * Kategori Condition: http://terminology.hl7.org/CodeSystem/condition-category, kode problem-list-item.
 * Pilihan lain di bab yang sama (pulang paksa, dirujuk, meninggal, DOA, lain-lain) dikirim lewat Encounter, bukan Condition.
 */
return [
    'stabil' => ['Stabil', '359746009', "Patient's condition stable"],
    'tidak_stabil' => ['Tidak stabil', '162668006', "Patient's condition unstable"],
    'perbaikan' => ['Perbaikan', '268910001', "Patient's condition improved"],
];
