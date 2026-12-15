<?php

/**
 * Pilihan jawaban Playbook Persalinan (INC), bab 5 "Pengiriman Data Persalinan" dan Lampiran Terminologi INC.
 * Semua kode memakai sistem SNOMED CT (http://snomed.info/sct), seperti tertulis di Lampiran.
 */
return [
    // Lampiran 1: Observation.valueCodeableConcept untuk Keadaan Ibu (code 249197004 "Postpartum condition of mother").
    // Kunci = nilai tersimpan di persalinans.keadaan_ibu. "komplikasi" dan "meninggal" tidak ada di Lampiran 1, jadi tidak dikirim.
    // Playbook menulis satu valueCodeableConcept dan satu pilihan jawaban, sehingga isian ini pilihan tunggal.
    'keadaan_ibu' => [
        'baik' => ['102514002', 'Well female adult'],          // Sehat
        'sakit' => ['39104002', 'Illness'],                    // Sakit
        'perdarahan' => ['47821001', 'Postpartum hemorrhage'], // Perdarahan
        'demam' => ['386661006', 'Fever'],                     // Demam
        'kejang' => ['91175000', 'Seizure'],                   // Kejang
        'lokhia' => ['249215002', 'Odor of lochia'],           // Lokhia berbau
        'lain' => ['74964007', 'Other'],                       // Lain-lain
    ],

    // Lampiran 2: Observation.valueCodeableConcept untuk Penolong Persalinan (code OC000013 "Penolong Persalinan").
    // Hanya tenaga kesehatan klinik yang dipilih (keputusan D7): Keluarga (303071001), Dukun (OV000012), dan Lainnya (74964007) tidak ditambahkan.
    'penolong' => [
        'bidan' => ['309453006', 'Registered midwife'],               // Bidan
        'dokter' => ['309343006', 'Physician Occupation'],            // Dokter
        'dokter_spesialis' => ['11935004', 'Obstetrician Occupation'], // Dokter Spesialis
    ],
];
