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
];
