<?php

/**
 * Resume medis: satu Composition yang merujuk data kunjungan pada bagian yang sesuai. Bagian tanpa data tidak dikirim.
 * Sumber (satusehat.kemkes.go.id/platform/docs/id/interoperability/):
 *  - rawat_jalan: Resume Medis Rawat Jalan (rme-rawat-jalan), bab 29 "Pengiriman Data Resume Medis", Tabel 35.
 *  - igd        : Playbook IGD (igd), bab 29 "Pengiriman Data Resume Medis", Tabel 34.
 *  - rawat_inap : Playbook Rawat Inap (rawat-inap-new), bab 30 "Pengiriman Data Resume Medis", Tabel 37.
 * Bagian yang datanya belum ada di aplikasi (keluhan penyerta, diagnosis awal, rasional klinis, riwayat perjalanan penyakit,
 * diet, radiologi, tujuan perawatan) tidak diisi.
 */
$loinc = 'http://loinc.org';
$kemkes = 'http://terminology.kemkes.go.id';

$anamnesis = ['Anamnesis', [$kemkes, 'TK000003', 'Anamnesis'], [
    'keluhan_utama' => ['Keluhan Utama', [$loinc, '10154-3', 'Chief complaint Narrative - Reported']],
    'riwayat_alergi' => ['Riwayat Alergi', [$loinc, '48765-2', 'Allergies']],
    'riwayat_dahulu' => ['Riwayat Penyakit Pribadi Terdahulu', [$loinc, '11348-0', 'History of Past illness Narrative']],
    'riwayat_sekarang' => ['Riwayat Penyakit Pribadi Sekarang', [$loinc, '10164-2', 'History of Present illness Narrative']],
    'riwayat_keluarga' => ['Riwayat Penyakit Keluarga', [$loinc, '10157-6', 'History of family member diseases Narrative']],
    'riwayat_pengobatan' => ['Riwayat Pengobatan', [$loinc, '10160-0', 'History of Medication use Narrative']],
]];
$fisik = ['Pemeriksaan Fisik', [$kemkes, 'TK000007', 'Pemeriksaan Fisik'], [
    'tanda_vital' => ['Tanda Vital', [$loinc, '8716-3', 'Vital signs']],
    'head_to_toe' => ['Pemeriksaan Fisik Head to Toe', [$loinc, '10187-3', 'Review of systems Narrative - Reported']],
]];
$fungsional = ['Pemeriksaan Fungsional', [$loinc, '47420-5', 'Functional status assessment note']];
$perencanaan = ['Perencanaan Perawatan', [$loinc, '18776-5', 'Plan of care note']];
$penunjang = ['Pemeriksaan Penunjang', [$kemkes, 'TK000009', 'Hasil Pemeriksaan Penunjang'], [
    'laboratorium' => ['Hasil Pemeriksaan Laboratorium', [$loinc, '11502-2', 'Laboratory report']],
]];
$diagnosis = ['Diagnosis', [$kemkes, 'TK000004', 'Diagnosis'], [
    'diagnosis_akhir' => ['Diagnosis Akhir', [$loinc, '78375-3', 'Discharge diagnosis Narrative']],
]];
$tindakan = ['Tindakan/Prosedur Medis', [$kemkes, 'TK000005', 'Tindakan/Prosedur Medis']];
$farmasi = ['Farmasi', [$kemkes, 'TK000013', 'Obat'], [
    'obat_saat_kunjungan' => ['Obat Saat Kunjungan', [$loinc, '42346-7', 'Medications on admission (narrative)']],
    'obat_pulang' => ['Obat Pulang', [$loinc, '75311-1', 'Discharge medications Narrative']],
]];
$edukasi = ['Edukasi', [$loinc, '34895-3', 'Education note']];
$kondisi = ['Kondisi Saat Meninggalkan Rumah Sakit', [$loinc, '10184-0', 'Hospital discharge physical findings Narrative']];
$tindakLanjut = ['Rencana Tindak Lanjut', [$loinc, '8653-8', 'Hospital Discharge instructions']];
$perjalanan = ['Perjalanan Kunjungan Pasien', [$loinc, '8648-8', 'Hospital course Narrative']];

return [
    'rawat_jalan' => [
        'type' => [$loinc, '88645-7', 'Outpatient hospital Discharge summary'],
        'category' => [$loinc, 'LP173421-1', 'Report'],
        'judul' => 'Resume Medis Rawat Jalan',
        'bagian' => ['anamnesis' => $anamnesis, 'fisik' => $fisik, 'fungsional' => $fungsional, 'perencanaan' => $perencanaan, 'penunjang' => $penunjang,
            'diagnosis' => $diagnosis, 'tindakan' => $tindakan, 'farmasi' => $farmasi, 'edukasi' => $edukasi, 'kondisi_pulang' => $kondisi,
            'tindak_lanjut' => $tindakLanjut, 'perjalanan' => $perjalanan],
    ],
    'igd' => [
        'type' => [$loinc, '97663-9', 'Emergency medicine Emergency department Discharge summary'],
        'category' => [$loinc, 'LP173421-1', 'Report'],
        'judul' => 'Resume Medis IGD',
        'bagian' => ['asesmen_igd' => ['Asesmen Awal IGD', [$loinc, '97667-0', 'Emergency medicine Emergency department Initial evaluation note']],
            'skrining' => ['Skrining', [$kemkes, 'TK000129', 'Skrining']],
            'anamnesis' => $anamnesis, 'fisik' => $fisik, 'fungsional' => $fungsional, 'perencanaan' => $perencanaan, 'penunjang' => $penunjang,
            'diagnosis' => $diagnosis, 'tindakan' => $tindakan, 'farmasi' => $farmasi, 'kondisi_pulang' => $kondisi,
            'tindak_lanjut' => $tindakLanjut, 'perjalanan' => $perjalanan],
    ],
    'rawat_inap' => [
        'type' => [$loinc, '34105-7', 'Hospital Discharge summary'],
        'category' => [$loinc, 'LP173421-1', 'Report'],
        'judul' => 'Resume Medis Pulang Rawat Inap',
        'bagian' => ['anamnesis' => $anamnesis, 'fisik' => $fisik, 'fungsional' => $fungsional, 'perencanaan' => $perencanaan, 'penunjang' => $penunjang,
            'diagnosis' => $diagnosis, 'tindakan' => $tindakan, 'farmasi' => $farmasi, 'edukasi' => $edukasi, 'kondisi_pulang' => $kondisi,
            'tindak_lanjut' => $tindakLanjut, 'perjalanan' => $perjalanan],
    ],
];
