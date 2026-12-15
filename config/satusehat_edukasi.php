<?php

// Edukasi: Procedure dengan kategori SNOMED 409073007 (Education) dan dua kode sekaligus: KPTL 10913 "Edukasi Kesehatan Individu"
// + kode SNOMED per topik. Sumber: Playbook Rawat Jalan SATUSEHAT, bab "Pengiriman Data Edukasi" (Tabel 25)
// https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/
// Kunci = nama pilihan "Kebutuhan edukasi" di aplikasi. "Pencegahan infeksi" dan "Tanda bahaya" tidak punya padanan resmi,
// jadi hanya disimpan di aplikasi.
return [
    'Diagnosis & penyakit' => ['84635008', 'Disease process or condition education'],
    'Obat-obatan' => ['967006', 'Medication education'],
    'Rehabilitasi' => ['410082002', 'Rehabilitation therapy education'],
    'Manajemen nyeri' => ['712651001', 'Education about pain'],
    'Diet / nutrisi' => ['61310001', 'Nutrition education'],
    // Playbook Gigi bab 9 "Pengiriman Data Edukasi" (Tabel 6). Elemen ketiga = sistem kode bila bukan SNOMED CT.
    // Tabel Playbook menulis SNOMED CT untuk ED000001 dan ED000002, tetapi sandbox menolaknya ("Code not found ... http://snomed.info/sct").
    'Risiko tindakan' => ['304532001', 'Treatment failure risk education'],
    'Komplikasi' => ['706986008', 'Education about complication of treatment'],
    'Prognosis' => ['ED000001', 'Edukasi Prognosis', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term'],
    'Alternatif tindakan dan risikonya' => ['ED000002', 'Edukasi terkait Alternatif Tindakan dan Resikonya', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term'],
];
