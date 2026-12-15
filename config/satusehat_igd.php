<?php

/**
 * Kode resmi SATUSEHAT untuk catatan dokter IGD. Sumber: Playbook IGD
 * https://satusehat.kemkes.go.id/platform/docs/id/interoperability/igd/
 *
 * 'kriteria_pulang' : bab 23 "Perencanaan Pemulangan Pasien", Tabel 26,
 *                     Observation.code OC000055 "Kriteria Pasien yang dilakukan Rencana Pemulangan".
 *                     Satu pilihan (satu valueCodeableConcept). Nama tampilan = display di Playbook apa adanya
 *                     (tiga di antaranya memang berbahasa Inggris di Playbook).
 *                     [system, code, display]
 */
return [
    'kriteria_pulang' => [
        'lansia' => ['http://snomed.info/sct', '105436006', 'Elderly person'],
        'muskuloskeletal' => ['http://snomed.info/sct', '928000', 'Musculoskeletal disorder'],
        'berkelanjutan' => ['http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000072', 'Pasien dengan perawatan berkelanjutan atau panjang'],
        'ketergantungan' => ['http://snomed.info/sct', '443430002', 'Requires assistance with all daily activities'],
        'bukan_kriteria' => ['http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000073', 'Tidak masuk kriteria'],
    ],
];
