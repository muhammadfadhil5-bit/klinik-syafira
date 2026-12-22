<?php

/**
 * Pilihan isian Kepesertaan (spec Kepesertaan D16). Yang tidak terlihat di acuan DoctorTool sengaja dikosongkan:
 * selama daftarnya kosong, isiannya tampil sebagai teks bebas. Isi daftar setelah klinik mengirim pilihannya (PT-4).
 */
return [
    'agama' => ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu'],
    'status_nikah' => ['Belum Menikah', 'Menikah', 'Cerai Hidup', 'Cerai Mati'],
    'golongan_darah' => ['A', 'B', 'AB', 'O'],
    'rhesus' => ['+', '-'],

    'pendidikan' => [],
    'status_keluarga' => [],
    'pekerjaan' => [],
    'hubungan' => [],
    'pemberi_kerja' => [],

    'prolanis' => ['DM', 'HT', 'AS'],
    'prb' => ['Diabetes Mellitus', 'Hipertensi', 'Asthma', 'Penyakit Jantung', 'PPOK', 'Stroke', 'Epilepsi', 'Lupus', 'Schizofrenia'],
    'penyakit_menular' => ['TBC', 'HIV', 'Hepatitis', 'Sifilis'],

    'dokumen' => ['ktp' => 'KTP', 'kis' => 'KIS', 'kk' => 'KK', 'foto' => 'Foto peserta'],
    'dokumen_maks_kb' => 4096,
];
