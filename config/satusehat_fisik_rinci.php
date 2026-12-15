<?php

/**
 * Pemeriksaan fisik rinci MCU (mata, telinga, hidung, rongga mulut, wajah, ginekologi).
 * Sumber: Playbook MCU SATUSEHAT v1.0, bab 4 "Pengiriman Data Pemeriksaan Fisik" (hlm. 81-119) dan Lampiran 10-11.
 * Isian lama (visus jauh, buta warna, gigi, pendengaran, tulisan bebas) tidak diubah; ini hanya tambahan.
 *
 * Catatan kejanggalan di Playbook (tetap diikuti apa adanya, sesuai keputusan mengikuti SATUSEHAT):
 *  - Lidah dan Gusi memakai pilihan "Normal / Deviasi" (kode 249316004, nama aslinya "Nasal deviation"), sama dengan septum hidung.
 *  - Interpretasi tekanan intraokular: kode 60280003 dan 112222000 dibaca berurutan sebagai Normal dan Meningkat, karena tabel PDF-nya tercampur.
 *  - Nyeri ketok sinus memakai lokasi tubuh septum hidung (68426009), sesuai tabel.
 * Belum dikirim: visus dengan koreksi (jauh dan dekat), karena aplikasi tidak mencatat kacamata, sesuai keputusan.
 */
$sct = 'http://snomed.info/sct';
$loinc = 'http://loinc.org';
$kmk = 'http://terminology.kemkes.go.id';

$normalAbnormal = [
    'normal' => ['Normal', $sct, '17621005', 'Normal'],
    'abnormal' => ['Tidak normal', $sct, '263654008', 'Abnormal'],
];

return [
    // Pilihan jawaban: kunci => [label di layar, system, code, display]
    'opsi' => [
        'na' => $normalAbnormal,
        'segaris' => [
            'normal' => ['Normal', $sct, '17621005', 'Normal'],
            'strabismus' => ['Strabismus', $sct, '22066006', 'Strabismus'],
        ],
        'septum' => [
            'normal' => ['Normal', $sct, '17621005', 'Normal'],
            'deviasi' => ['Deviasi', $sct, '249316004', 'Nasal deviation'],
        ],
        'sinus' => [
            'normal' => ['Normal', $sct, '17621005', 'Normal'],
            'nyeri' => ['Nyeri ketok', $kmk, 'TK000697', 'Nyeri ketok'],
        ],
        'serumen' => [
            'tidak_ada' => ['Tidak ada', $sct, '260413007', 'None'],
            'sebagian' => ['Serumen sebagian', $loinc, 'LA6751-7', 'Moderate'],
            'menutup' => ['Serumen menutup (marked)', $loinc, 'LA17968-1', 'Marked'],
        ],
        'wajah' => [
            'simetris' => ['Simetris', $sct, '272134004', 'Symmetries'],
            'tidak' => ['Tidak simetris', $sct, '4128009', 'Asymmetry'],
        ],
        'ginekologi' => [
            'tidak_curiga' => ['Tidak curiga kanker', $sct, '395100000', 'No evidence of cancer found'],
            'curiga' => ['Curiga kanker', $sct, '315266007', 'Suspected cervical cancer'],
        ],
        // Interpretasi tekanan intraokular
        'tio' => [
            'normal' => ['Normal', $sct, '60280003', 'Normal intraocular pressure'],
            'meningkat' => ['Meningkat', $sct, '112222000', 'Raised intraocular pressure'],
        ],
        // Lampiran 10: Visus dekat
        'visus_dekat' => [
            'j1' => ['J1', $sct, '260248003', 'J1'],
            'j2' => ['J2', $sct, '260252003', 'J2'],
            'j3' => ['J3', $sct, '712693000', 'J3'],
            'j4' => ['J4', $sct, '260253008', 'J4'],
            'j5' => ['J5', $sct, '712694006', 'J5'],
            'j6' => ['J6', $sct, '260254002', 'J6'],
            'lebih_j6' => ['> J6', $kmk, 'TK000688', '> J6'],
        ],
        // Lampiran 11: Kesimpulan visus
        'visus_kesimpulan' => [
            'normal' => ['Penglihatan mata normal (plano)', $sct, '45089002', 'Normal vision'],
            'miopia' => ['Miopia belum terkoreksi', $sct, '57190000', 'Myopia'],
            'miopia_k' => ['Miopia terkoreksi', $kmk, 'TK000691', 'Miopia terkoreksi'],
            'hipermetropia' => ['Hipermetropia belum terkoreksi', $sct, '38101003', 'Hypermetropia'],
            'hipermetropia_k' => ['Hipermetropia terkoreksi', $kmk, 'TK000692', 'Hipermetropia terkoreksi'],
            'presbiopia' => ['Presbiopia belum terkoreksi', $sct, '41256004', 'Presbyopia'],
            'presbiopia_k' => ['Presbiopia terkoreksi', $kmk, 'TK000693', 'Presbiopia terkoreksi'],
            'astigmatisma' => ['Astigmatisma belum terkoreksi', $sct, '82649003', 'Astigmatism'],
            'astigmatisma_k' => ['Astigmatisma terkoreksi', $kmk, 'TK000694', 'Astigmatisma terkoreksi'],
        ],
    ],

    // Buta warna (Observation 193683001), nilainya bertambah dengan parsial dan total.
    'buta_warna' => [
        'normal' => [$sct, '827066007', 'Normal color vision'],
        'parsial' => [$sct, '1208840000', 'Incomplete achromatopsia'],
        'total' => [$sct, '789675009', 'Complete achromatopsia'],
    ],

    // Kelompok yang tampil di layar. Tiap item: kunci, label, opsi, code [system, code, display],
    // site (bodySite tunggal) atau sisi [kanan, kiri] => bodySite, atau code_sisi bila kode datanya berbeda per sisi.
    'kelompok' => [
        'mata' => ['judul' => 'Mata', 'item' => [
            ['kunci' => 'kesegarisan', 'label' => 'Kesegarisan', 'opsi' => 'segaris',
                'code' => [$sct, '313088003', 'Ocular muscle balance'], 'site' => [$sct, '371398005', 'Eye region structure']],
            ['kunci' => 'palpebra', 'label' => 'Kelopak mata (palpebra)', 'opsi' => 'na', 'code' => [$sct, '363929009', 'Eyelid observable'],
                'sisi' => ['kanan' => [$sct, '721066003', 'Structure of right eyelid'], 'kiri' => [$sct, '721065004', 'Structure of left eyelid']]],
            ['kunci' => 'konjungtiva', 'label' => 'Konjungtiva', 'opsi' => 'na', 'code' => [$loinc, '32424-4', 'Physical findings of Conjunctiva'],
                'sisi' => ['kanan' => [$sct, '13014005', 'Structure of conjunctiva of right eye'], 'kiri' => [$sct, '67548002', 'Structure of conjunctiva of left eye']]],
            ['kunci' => 'sklera', 'label' => 'Sklera', 'opsi' => 'na', 'code' => [$loinc, '32471-5', 'Physical findings of Sclera'],
                'sisi' => ['kanan' => [$sct, '771255000', 'Structure of sclera of right eye'], 'kiri' => [$sct, '771256004', 'Structure of sclera of left eye']]],
            ['kunci' => 'lensa', 'label' => 'Lensa', 'opsi' => 'na', 'code' => [$sct, '363959004', 'Crystalline lens observable'],
                'sisi' => ['kanan' => [$sct, '72345007', 'Structure of lens of right eye'], 'kiri' => [$sct, '88258005', 'Structure of lens of left eye']]],
            // Aplikasi tidak mencatat kacamata, jadi visus dekat dikirim sebagai "tanpa koreksi" (kode 98502-8 dan 98501-0).
            ['kunci' => 'visus_dekat', 'label' => 'Visus dekat', 'opsi' => 'visus_dekat',
                'code_sisi' => ['kanan' => [$loinc, '98502-8', 'Visual acuity near uncorrected Right eye'], 'kiri' => [$loinc, '98501-0', 'Visual acuity near uncorrected Left eye']]],
            ['kunci' => 'kesimpulan_visus', 'label' => 'Kesimpulan visus', 'opsi' => 'visus_kesimpulan', 'code' => [$kmk, 'TK000690', 'Kesimpulan visus']],
        ]],
        'telinga' => ['judul' => 'Telinga', 'item' => [
            ['kunci' => 'daun', 'label' => 'Daun telinga', 'opsi' => 'na', 'code' => [$sct, '363995007', 'Pinna observable'],
                'sisi' => ['kanan' => [$sct, '763801002', 'Structure of right pinna'], 'kiri' => [$sct, '763800001', 'Structure of left pinna']]],
            ['kunci' => 'liang', 'label' => 'Liang telinga', 'opsi' => 'na', 'code' => [$sct, '364000004', 'Ear canal feature'],
                'sisi' => ['kanan' => [$sct, '45124007', 'Right external auditory canal structure'], 'kiri' => [$sct, '71471005', 'Left external auditory canal structure']]],
            ['kunci' => 'gendang', 'label' => 'Gendang telinga', 'opsi' => 'na', 'code' => [$sct, '364004008', 'Tympanic membrane observable'],
                'sisi' => ['kanan' => [$sct, '726563001', 'Structure of right tympanic membrane'], 'kiri' => [$sct, '726562006', 'Structure of left tympanic membrane']]],
            ['kunci' => 'serumen', 'label' => 'Serumen', 'opsi' => 'serumen', 'code' => [$loinc, '88341-3', 'Cerumen [Presence] in Ear'],
                'sisi' => ['kanan' => [$sct, '25577004', 'Right ear structure'], 'kiri' => [$sct, '89644007', 'Left ear structure']]],
        ]],
        'hidung' => ['judul' => 'Hidung dan sinus', 'item' => [
            ['kunci' => 'luar', 'label' => 'Hidung luar', 'opsi' => 'na', 'code' => [$sct, '364030007', 'Nose feature'], 'site' => [$sct, '44032009', 'External nose structure']],
            ['kunci' => 'septum', 'label' => 'Septum hidung', 'opsi' => 'septum', 'code' => [$loinc, '32457-4', 'Physical findings of Nasal septum'], 'site' => [$sct, '68426009', 'Nasal septum structure']],
            ['kunci' => 'cavum', 'label' => 'Cavum nasi', 'opsi' => 'na', 'code' => [$sct, '249350008', 'Contents of anterior nasal cavity'], 'site' => [$sct, '279549004', 'Nasal cavity structure']],
            ['kunci' => 'konka', 'label' => 'Konka nasal', 'opsi' => 'na', 'code' => [$kmk, 'TK000695', 'Pemeriksaan fisik konka nasal'], 'site' => [$sct, '46607005', 'Nasal turbinate structure']],
            // Lokasi tubuh mengikuti tabel Playbook apa adanya (68426009, septum hidung), walau untuk sinus tampak janggal.
            ['kunci' => 'sinus', 'label' => 'Nyeri ketok sinus', 'opsi' => 'sinus', 'code' => [$kmk, 'TK000696', 'Pemeriksaan fisik nyeri ketok sinus'], 'site' => [$sct, '68426009', 'Nasal septum structure']],
        ]],
        'mulut' => ['judul' => 'Rongga mulut', 'item' => [
            ['kunci' => 'langit', 'label' => 'Langit-langit', 'opsi' => 'na', 'code' => [$loinc, '32460-8', 'Physical findings of Palat'], 'site' => [$sct, '72914001', 'Palatal structure']],
            ['kunci' => 'lidah', 'label' => 'Lidah', 'opsi' => 'septum', 'code' => [$loinc, '32483-0', 'Physical findings of Tongue'], 'site' => [$sct, '21974007', 'Tongue structure']],
            ['kunci' => 'faring', 'label' => 'Faring', 'opsi' => 'na', 'code' => [$loinc, '32463-2', 'Physical findings of Pharynx'], 'site' => [$sct, '54066008', 'Pharyngeal structure']],
            ['kunci' => 'tonsil', 'label' => 'Tonsil', 'opsi' => 'na', 'code' => [$loinc, '32482-2', 'Physical findings of Tonsil'],
                'sisi' => ['kanan' => [$sct, '1721005', 'Right faucial tonsil structure'], 'kiri' => [$sct, '15058008', 'Left faucial tonsil structure']]],
            ['kunci' => 'gusi', 'label' => 'Gusi', 'opsi' => 'septum', 'code' => [$sct, '249410009', 'Gingivae finding'], 'site' => [$sct, '113279002', 'Gingival structure']],
        ]],
        'wajah' => ['judul' => 'Wajah', 'item' => [
            ['kunci' => 'wajah', 'label' => 'Wajah', 'opsi' => 'wajah', 'code' => [$loinc, '32432-7', 'Physical findings of Face'], 'site' => [$sct, '89545001', 'Face structure']],
        ]],
        'ginekologi' => ['judul' => 'Inspeksi ginekologi', 'item' => [
            ['kunci' => 'ginekologi', 'label' => 'Inspeksi vagina dengan spekulum', 'opsi' => 'ginekologi', 'code' => [$sct, '451024007', 'Inspection of vagina using vaginal speculum']],
        ]],
    ],

    // Isian angka mata. Tekanan intraokular: LOINC 79892-6 (kanan), 79893-4 (kiri), mm[Hg].
    // Refraksi jauh: SNOMED 386714003 (kanan) dan 386716001 (kiri), komponen sferis OC000136, silinder OC000137, axis OC000002.
    // Refraksi dekat: SNOMED 386712004 (kanan) dan 386711006 (kiri), komponen addisi 251796008.
    'angka' => [
        'tio' => ['kanan' => [$loinc, '79892-6', 'Right eye Intraocular pressure'], 'kiri' => [$loinc, '79893-4', 'Left eye Intraocular pressure']],
        'refraksi_jauh' => ['kanan' => [$sct, '386714003', 'Distance visual acuity - right eye'], 'kiri' => [$sct, '386716001', 'Distance visual acuity - left eye']],
        'refraksi_dekat' => ['kanan' => [$sct, '386712004', 'Near visual acuity - right eye'], 'kiri' => [$sct, '386711006', 'Near visual acuity - left eye']],
    ],
];
