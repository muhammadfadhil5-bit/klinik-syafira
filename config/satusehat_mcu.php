<?php

/*
 * Kode isian MCU yang dikirim ke SATUSEHAT. Sumber: Playbook MCU v1.0 (Kemenkes, 06 Okt 2026),
 * Lampiran 1 (Pendidikan), 2 (Kategori MCU), 3-7 (Pajanan), 12 (Pemeriksaan Gigi), 15 (Kesimpulan Audiometri), dan bab 2.1 (Status Bekerja).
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

    // Status kelaikan (kesimpulan dokter): Observation SNOMED 901681000000103 "Assessment of fitness for work".
    // Sumber: Playbook MCU v1.0 bab 14 "Pengiriman Data Resume MCU", butir 10 Status Kelaikan (hlm. 204-205).
    // Pilihan aplikasi cocok satu lawan satu dengan empat pilihan resmi.
    'kelaikan' => [
        'fit' => [$snomed, '160926000', 'Fit for work'],
        'fit_catatan' => [$snomed, '225891002', 'Fit for work with restrictions'],
        'sementara' => [$kemkes, 'TK000714', 'Tidak laik sementara'],
        'tidak_fit' => [$snomed, '160910001', 'Unfit for work'],
    ],

    /**
     * Hubungan dengan pekerjaan (Playbook MCU v1.0 bab 14 butir 8, hlm. 202-203): Observation TK000708 bernilai boolean.
     * FALSE = tidak ada indikasi penyakit akibat kerja, TRUE = ada indikasi penyakit akibat kerja; catatan teks di Observation.note.
     */
    'hubungan_kerja' => [
        'kode' => [$kemkes, 'TK000708', 'Hubungan dengan pekerjaan'],
        'label' => ['tidak' => 'Tidak ada indikasi penyakit akibat kerja', 'ada' => 'Ada indikasi penyakit akibat kerja'],
    ],

    /**
     * Status kesehatan (Playbook MCU v1.0 bab 14 butir 9, hlm. 203-204): Observation SNOMED 406221003 "Health status".
     * Di PDF, isian kode dan nama pada baris ini tertukar (kode tertulis "Health status", nama tertulis "406221003"); dipakai 406221003
     * sebagai kode. Nama pilihan ditulis persis seperti di tabel Playbook (nama pilihan keempat di tabel tidak memuat kata "masalah").
     */
    'status_kesehatan' => [
        'kode' => [$snomed, '406221003', 'Health status'],
        'nilai' => [
            'tidak_ada' => [$kemkes, 'TK000710', 'Tidak terdapat masalah kesehatan berdasarkan hasil pemeriksaan yang dilakukan'],
            'gaya_hidup' => [$kemkes, 'TK000711', 'Terdapat masalah kesehatan yang hanya memerlukan modifikasi gaya hidup'],
            'tatalaksana' => [$kemkes, 'TK000712', 'Terdapat masalah kesehatan yang memerlukan tatalaksana lebih lanjut'],
            'segera' => [$kemkes, 'TK000713', 'Terdapat kesehatan yang memerlukan tindak lanjut segera'],
        ],
    ],

    // Pemeriksaan gigi: Observation SNOMED 278544002 (Tooth finding), lokasi 245543004 (Structure of dentition)
    'gigi' => [
        'normal' => ['Normal', $snomed, '162005007', 'No tooth problem'],
        'karies' => ['Karies', $snomed, '80967001', 'Dental caries'],
        'kalkulus' => ['Kalkulus', $snomed, '17552000', 'Dental calculus'],
        'radix' => ['Radix', $snomed, '66569006', 'Retained dental root'],
        'impaksi' => ['Impaksi', $snomed, '129263008', 'Impacted tooth'],
    ],

    // Pendidikan terakhir: Observation LOINC 82589-3, nilai LOINC (Lampiran 1). [label, kode, display]
    'pendidikan' => [
        'tidak_sekolah' => ['Tidak sekolah', 'LA35-1', 'No schooling'],
        'sd' => ['SD', 'LA36-9', '8th grade/less'],
        'sltp' => ['SLTP sederajat', 'LA37-7', '9-11 grades'],
        'slta' => ['SLTA sederajat', 'LA38-5', 'High school'],
        'd1_d3' => ['D1-D3 sederajat', 'LA39-3', 'Technical or trade school'],
        's1' => ['D4 / S1', 'LA12460-4', "Bachelor's degree (e.g., BA, AB, BS)"],
        's2' => ['S2', 'LA12461-2', "Master's degree (e.g., MA, MS, MEng, MEd, MSW, MBA)"],
        's3' => ['S3', 'LA30185-5', 'Doctoral degree (e.g., PhD, EdD)'],
    ],

    // Lama bekerja: komponen TK000654 pada Observation Status Bekerja. [label, kode, display]
    'lama_bekerja' => [
        'kurang_1' => ['< 1 tahun', 'TK000655', '<1 tahun'],
        'tahun_1_5' => ['1-5 tahun', 'TK000656', '1-5 tahun'],
        'tahun_6_10' => ['6-10 tahun', 'TK000657', '6-10 tahun'],
        'lebih_10' => ['> 10 tahun', 'TK000658', '>10 tahun'],
    ],

    // Riwayat pajanan di tempat kerja (Lampiran 3-7): satu Observation per kelompok, tiap pilihan = komponen bernilai true.
    // 'kode' = kode Observation kelompok; pilihan: [label, system, kode, display].
    'pajanan' => [
        'fisika' => ['label' => 'Fisika', 'kode' => [$snomed, '78621006', 'Physical force'], 'opsi' => [
            'bising' => ['Kebisingan', $snomed, '78427001', 'Occupational noise exposure'],
            'panas' => ['Suhu panas', $snomed, '285717004', 'High temperature'],
            'dingin' => ['Suhu dingin', $snomed, '285686007', 'Low temperature'],
            'radiasi_pengion' => ['Radiasi pengion (sinar X, sinar gamma)', $snomed, '125576007', 'Ionizing radiation'],
            'radiasi_non_ion' => ['Radiasi non-ion (infrared, UV)', $snomed, '285323007', 'Non-ionizing radiation'],
            'getaran_lokal' => ['Getaran lokal', $kemkes, 'TK000666', 'Getaran lokal'],
            'getaran_tubuh' => ['Getaran seluruh tubuh', $kemkes, 'TK000667', 'Getaran seluruh tubuh'],
            'hiperbarik' => ['Tekanan udara tinggi (hiperbarik)', $snomed, '285406004', 'High air pressure'],
            'hipobarik' => ['Tekanan udara rendah (hipobarik)', $snomed, '285405000', 'Low air pressure'],
            'lain' => ['Lain-lain', $snomed, '74964007', 'Other'],
        ]],
        'kimia' => ['label' => 'Kimia', 'kode' => [$snomed, '102436002', 'Occupational exposure to chemical pollution'], 'opsi' => [
            'silika' => ['Debu anorganik silika', $snomed, '311429008', 'Silica dust'],
            'asbes' => ['Debu anorganik asbes', $snomed, '838505006', 'Asbestos dust'],
            'debu_organik' => ['Debu organik', $snomed, '91004000', 'Organic dust'],
            'logam_berat' => ['Logam berat', $snomed, '22907001', 'Heavy metal'],
            'hidrokarbon' => ['Hidrokarbon alifatik', $snomed, '117496002', 'Aliphatic hydrocarbon'],
            'pelarut' => ['Pelarut organik', $snomed, '311835000', 'Organic chemical solvent'],
            'asam' => ['Iritan asam', $snomed, '65669009', 'Strong acid'],
            'basa' => ['Iritan basa', $kemkes, 'TK000668', 'Iritan basa'],
            'pestisida' => ['Pestisida', $snomed, '59545008', 'Pesticide'],
            'lain' => ['Lain-lain', $snomed, '74964007', 'Other'],
        ]],
        'biologi' => ['label' => 'Biologi', 'kode' => [$snomed, '418307001', 'Exposure to biological agent'], 'opsi' => [
            'bakteri' => ['Bakteri', $snomed, '41146007', 'Bacterium'],
            'virus' => ['Virus', $snomed, '49872002', 'Virus'],
            'parasit' => ['Parasit', $kemkes, 'TK000669', 'Parasite'],
            'jamur' => ['Jamur', $snomed, '84489001', 'Mold'],
            'prion' => ['Prion', $snomed, '84676004', 'Prion'],
            'bahan_genetik' => ['Bahan genetik', $snomed, '256926007', 'Genetic material'],
            'cairan_tubuh' => ['Cairan tubuh', $snomed, '32457005', 'Body fluid'],
            'alergen' => ['Alergen biologis', $kemkes, 'TK000670', 'Alergen biologis'],
            'toksin' => ['Toksin biologis', $kemkes, 'TK000671', 'Toksin biologis'],
            'vektor' => ['Vektor biologis', $kemkes, 'TK000672', 'Vektor biologis'],
            'vertebrata' => ['Vertebrata yang lebih besar', $kemkes, 'TK000673', 'Vertebrata yang lebih besar'],
            'lain' => ['Lain-lain', $snomed, '74964007', 'Other'],
        ]],
        'ergonomi' => ['label' => 'Ergonomi', 'kode' => [$snomed, '719862003', 'Ergonomic assessment'], 'opsi' => [
            'gerakan_berulang' => ['Gerakan berulang dengan tangan', $kemkes, 'TK000674', 'Gerakan berulang dengan tangan'],
            'angkat_beban' => ['Angkat angkut beban berat', $kemkes, 'TK000675', 'Angkat angkut beban berat'],
            'duduk_lama' => ['Duduk lama > 4 jam terus menerus', $kemkes, 'TK000676', 'Duduk lama > 4 jam terus menerus'],
            'berdiri_lama' => ['Berdiri lama > 4 jam terus menerus', $kemkes, 'TK000677', 'Berdiri lama > 4 jam terus menerus'],
            'posisi_janggal' => ['Posisi tubuh janggal', $kemkes, 'TK000678', 'Posisi tubuh janggal'],
            'cahaya' => ['Pencahayaan tidak sesuai', $kemkes, 'TK000679', 'Pencahayaan tidak sesuai'],
            'monitor' => ['Bekerja dengan layar monitor > 4 jam/hari', $kemkes, 'TK000680', 'Bekerja dengan layar monitor >4 jam/hari'],
            'ketinggian' => ['Bekerja di ketinggian', $kemkes, 'TK000681', 'Bekerja di ketinggian'],
            'lain' => ['Lain-lain', $snomed, '74964007', 'Other'],
        ]],
        'psikososial' => ['label' => 'Psikososial', 'kode' => [$snomed, '371585000', 'Psychosocial assessment'], 'opsi' => [
            'tugas_tidak_jelas' => ['Ketidakjelasan tugas', $kemkes, 'TK000682', 'Ketidakjelasan tugas'],
            'konflik_rekan' => ['Konflik dengan rekan kerja', $kemkes, 'TK000683', 'Konflik dengan rekan kerja'],
            'beban_tidak_sesuai' => ['Beban kerja tidak sesuai', $kemkes, 'TK000684', 'Beban kerja tidak sesuai'],
            'tidak_sesuai_keterampilan' => ['Pekerjaan tidak sesuai keterampilan', $kemkes, 'TK000685', 'Pekerjaan tidak sesuai keterampilan'],
            'karier' => ['Hambatan jenjang karier', $snomed, '37216006', 'Career frustration'],
            'tanggung_jawab' => ['Tanggung jawab terhadap orang lain', $kemkes, 'TK000686', 'Tanggung jawab terhadap orang lain'],
            'shift' => ['Bekerja gilir (shift)', $snomed, '266961004', 'Shift worker'],
            'konflik_keluarga' => ['Konflik dalam keluarga', $snomed, '81935006', 'Family conflict'],
            'teknologi' => ['Teknologi', $snomed, '365394004', 'Finding related to ability to perform IT activities'],
            'lain' => ['Lain-lain', $snomed, '74964007', 'Other'],
        ]],
    ],

    // Riwayat kebiasaan (Playbook MCU bab 3.3). [label, kode, display]; sistem kode: lihat satusehat_mcu.php pengirim.
    'merokok' => [ // Observation LOINC 72166-2, nilai SNOMED
        'tidak' => ['Tidak', '8392000', 'Non-smoker'],
        'ya' => ['Ya', '77176002', 'Smoker'],
        'berhenti' => ['Sudah berhenti', '160617001', 'Stopped smoking'],
    ],
    // Indeks Brinkman (batang per hari x tahun): ringan 0-199, sedang 200-599, berat >=600. Nilai interpretasi SNOMED, Playbook MCU bab 3.3.
    'brinkman' => [
        'ringan' => ['Perokok ringan', '230060001', 'Light cigarette smoker'],
        'sedang' => ['Perokok sedang', '230062009', 'Moderate cigarette smoker'],
        'berat' => ['Perokok berat', '230063004', 'Heavy cigarette smoker'],
    ],
    'vape' => [ // Observation LOINC 105045-9, nilai SNOMED
        'tidak' => ['Tidak', '1137690000', 'Never used electronic cigarette'],
        'ya' => ['Ya', '722499006', 'Electronic cigarette user'],
        'berhenti' => ['Sudah berhenti', '35361000087100', 'Ex-electronic cigarette user'],
    ],
    'alkohol' => [ // Observation LOINC 11331-6, nilai SNOMED
        'tidak' => ['Tidak', '105542008', 'Non - drinker'],
        'ya' => ['Ya', '219006', 'Current drinker'],
        'berhenti' => ['Sudah berhenti', '82581004', 'Ex-drinker'],
    ],
    'aktivitas' => [ // Observation SNOMED 68130003. [label, system, kode, display]
        'kurang' => ['Aktivitas fisik kurang', $snomed, '43994002', 'Lack of physical activity'],
        'cukup' => ['Aktivitas fisik cukup', $kemkes, 'TK000687', 'Aktivitas fisik cukup'],
    ],

    // Skrining gejala TB: QuestionnaireResponse untuk Questionnaire Q0045; linkId = nomor pertanyaan.
    'tb' => [
        1 => 'Apakah anda sering batuk berdahak di pagi hari?',
        2 => 'Apakah anda pernah atau sedang mengalami batuk yang tidak sembuh-sembuh?',
        3 => 'Apakah anda sering merasa sesak saat berjalan cepat atau menanjak?',
        4 => 'Apakah anda sedang mengalami salah satu atau lebih gejala berikut yang telah diobati namun tidak sembuh-sembuh: batuk dalam jangka waktu yang lama / batuk berdarah / sesak napas / nyeri dada / leher bengkak / terdapat benjolan pada leher?',
        5 => 'Apakah berat badan anda turun tanpa penyebab yang jelas?',
        6 => 'Apakah anda mengalami demam hilang timbul tanpa sebab yang jelas?',
        7 => 'Apakah anda mengalami keringat di malam hari tanpa kegiatan?',
        8 => 'Apakah anda ada kontak dengan penderita tuberkulosis?',
        9 => 'Apakah anda terpapar atau menghirup asap rokok dari orang lain dalam 1 bulan terakhir?',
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
