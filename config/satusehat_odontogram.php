<?php

/**
 * Kode odontogram untuk SATUSEHAT. Sumber: Playbook "Gigi" (rawat-jalan-gigi) bab 5 dan Lampiran Terminologi Gigi
 * (https://satusehat.kemkes.go.id/platform/docs/id/terminology/lampiran-terminologi/rawat-jalan-gigi/), dibaca Desember 2026.
 *
 * Catatan tentang tabel sumber: kolom pada tabel "Permukaan Gigi" di halaman Lampiran bergeser, sehingga pasangan kode,
 * nama, dan huruf permukaan dibaca per tiga sel berurutan. Playbook memakai label "rrx" untuk dua kode berbeda
 * (Sisa Akar OV000093 dan Retained dental root 66569006); yang dipakai di sini OV000093 karena namanya sama dengan label aplikasi.
 */
return [
    'sct' => 'http://snomed.info/sct',
    'kemkes' => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term',

    // Observation "Pemeriksaan Odontogram" dan komponennya
    'kode' => [
        'odontogram' => ['OC000061', 'Pemeriksaan Odontogram'],
        'permukaan' => ['http://loinc.org', '32889-8', 'Surface [Identifier] Tooth'],
        'keadaan' => ['http://snomed.info/sct', '278544002', 'Tooth finding'],
        'bahan_restorasi' => ['http://snomed.info/sct', '432680005', 'Dental filling material'],
        'restorasi' => ['http://snomed.info/sct', '251335007', 'Dental restoration or prosthesis shade'],
        'protesa' => ['http://loinc.org', '34026-5', 'Dental prosthesis'],
        'catatan' => ['OC000060', 'Kondisi Gigi dan Mulut Lainnya'],
        'decayed' => ['251319000', 'Decayed tooth count'],
        'missing' => ['251317003', 'Missing tooth count'],
        'filled' => ['251318008', 'Filled tooth count'],
    ],

    /**
     * Pemeriksaan mulut (bab 5 butir 2-7). Tiap isian: [label, [sistem, kode, nama] kode Observation, opsi, jenis].
     * Opsi: kunci aplikasi => [label, sistem, kode, nama]. Jenis: multi (oklusi, Lampiran 10) atau satu pilihan; 'ket' = boleh diberi teks.
     */
    'mulut' => [
        'oklusi' => ['Oklusi', ['http://snomed.info/sct', '25272006', 'Dental occlusion'], 'multi', [
            'normal' => ['Normal bite', 'http://snomed.info/sct', '278683009', 'No malocclusion'],
            'cross' => ['Cross bite', 'http://snomed.info/sct', '109495004', 'Crossbite'],
            'steep' => ['Steep bite', 'http://snomed.info/sct', '60476005', 'Deep overbite'],
            'dio' => ['Distal occlusion', 'http://snomed.info/sct', '49827005', 'Disto-occlusion of teeth'],
            'dis' => ['Displacement (midline)', 'http://snomed.info/sct', '405258007', 'Displacement of tooth'],
            'ebt' => ['Edge to edge bite', 'http://snomed.info/sct', '110321001', 'Edge to edge occlusion of teeth'],
            'hbt' => ['Horizontal overlap', 'http://snomed.info/sct', '70305005', 'Horizontal overbite'],
            'meo' => ['Mesial occlusion', 'http://snomed.info/sct', '110322008', 'Mesial step occlusion of primary dentition'],
            'mig' => ['Migration', 'http://snomed.info/sct', '50033000', 'Tooth migration, function'],
            'obt' => ['Open bite', 'http://snomed.info/sct', '35580009', 'Open bite'],
            'rbt' => ['Reverse overbite', 'http://snomed.info/sct', '235088005', 'Reverse overjet'],
            'rot' => ['Rotation', 'http://snomed.info/sct', '38089000', 'Rotation of tooth'],
            'sbt' => ['Scissors bite', 'http://snomed.info/sct', '23234003', 'Vertical overbite'],
            'spa' => ['Spacing', 'http://snomed.info/sct', '734008008', 'Spacing of teeth'],
            'til' => ['Tilted tooth', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000111', 'Tilted Tooth'],
        ]],
        'torus_palatinus' => ['Torus palatinus', ['http://snomed.info/sct', '46752004', 'Torus palatinus'], 'satu', [
            'tidak' => ['Tidak ada', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000074', 'Tidak ada Torus Palatinus'],
            'kecil' => ['Kecil', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000075', 'Torus Palatinus Kecil'],
            'sedang' => ['Sedang', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000076', 'Torus Palatinus Sedang'],
            'besar' => ['Besar', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000077', 'Torus Palatinus Besar'],
            'multiple' => ['Multiple', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000078', 'Multiple Torus Palatinus'],
        ]],
        'torus_mandibularis' => ['Torus mandibularis', ['http://snomed.info/sct', '11625007', 'Torus mandibularis'], 'satu', [
            'tidak' => ['Tidak ada', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000079', 'Tidak ada Torus Mandibularis'],
            'kiri' => ['Sisi kiri', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000080', 'Torus Mandibularis Sisi Kiri'],
            'kanan' => ['Sisi kanan', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000081', 'Torus Mandibularis Sisi Kanan'],
            'kedua' => ['Kedua sisi', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000082', 'Torus Mandibularis pada Kedua Sisi'],
        ]],
        'palatum' => ['Palatum', ['http://loinc.org', '32460-8', 'Physical findings of Palate'], 'satu', [
            'dalam' => ['Dalam', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000083', 'Palatum Dalam'],
            'sedang' => ['Sedang', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000084', 'Palatum Sedang'],
            'rendah' => ['Rendah', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000085', 'Palatum Rendah'],
        ]],
        'diastema' => ['Diastema', ['http://snomed.info/sct', '734009000', 'Diastema of teeth'], 'ket', [
            'tidak' => ['Tidak ada', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000086', 'Tidak Ada Diastema'],
            'ada' => ['Ada', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000087', 'Ada Diastema'],
        ]],
        'anomali' => ['Gigi anomali', ['http://snomed.info/sct', '81256000', 'Anomaly of tooth position'], 'ket', [
            'tidak' => ['Tidak ada', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000088', 'Tidak Ada Gigi Anomali'],
            'ada' => ['Ada', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000089', 'Ada Gigi Anomali'],
        ]],
    ],

    // Lampiran 3: nomenklatur FDI → bodySite SNOMED [kode, nama]
    'fdi' => [
        11 => ['422653006', 'Structure of permanent maxillary right central incisor tooth'],
        12 => ['424877001', 'Structure of permanent maxillary right lateral incisor tooth'],
        13 => ['860767006', 'Structure of permanent maxillary right canine tooth'],
        14 => ['57826002', 'Structure of permanent maxillary right first premolar tooth'],
        15 => ['36492000', 'Structure of permanent maxillary right second premolar tooth'],
        16 => ['865995000', 'Structure of permanent maxillary right first molar tooth'],
        17 => ['863902006', 'Structure of permanent maxillary right second molar tooth'],
        18 => ['68085002', 'Structure of permanent maxillary right third molar tooth'],
        21 => ['424399000', 'Structure of permanent maxillary left central incisor tooth'],
        22 => ['423185002', 'Structure of permanent maxillary left lateral incisor tooth'],
        23 => ['860780009', 'Structure of permanent maxillary left canine tooth'],
        24 => ['61897005', 'Structure of permanent maxillary left first premolar tooth'],
        25 => ['23226009', 'Structure of permanent maxillary left second premolar tooth'],
        26 => ['865988009', 'Structure of permanent maxillary left first molar tooth'],
        27 => ['863901004', 'Structure of permanent maxillary left second molar tooth'],
        28 => ['87704003', 'Structure of permanent maxillary left third molar tooth'],
        31 => ['425106001', 'Structure of permanent mandibular left central incisor tooth'],
        32 => ['423331005', 'Structure of permanent mandibular left lateral incisor tooth'],
        33 => ['860782001', 'Structure of permanent mandibular left canine tooth'],
        34 => ['2400006', 'Structure of permanent mandibular left first premolar tooth'],
        35 => ['24573005', 'Structure of permanent mandibular left second premolar tooth'],
        36 => ['866006002', 'Structure of permanent mandibular left first molar tooth'],
        37 => ['863898000', 'Structure of permanent mandibular left second molar tooth'],
        38 => ['74344005', 'Structure of permanent mandibular left third molar tooth'],
        41 => ['424575004', 'Structure of permanent mandibular right central incisor tooth'],
        42 => ['423937004', 'Structure of permanent mandibular right lateral incisor tooth'],
        43 => ['860785004', 'Structure of permanent mandibular right canine tooth'],
        44 => ['80140008', 'Structure of permanent mandibular right first premolar tooth'],
        45 => ['8873007', 'Structure of permanent mandibular right second premolar tooth'],
        46 => ['866005003', 'Structure of permanent mandibular right first molar tooth'],
        47 => ['863899008', 'Structure of permanent mandibular right second molar tooth'],
        48 => ['38994002', 'Structure of permanent mandibular right third molar tooth'],
        51 => ['88824007', 'Structure of deciduous maxillary right central incisor tooth'],
        52 => ['65624003', 'Structure of deciduous maxillary right lateral incisor tooth'],
        53 => ['30618001', 'Structure of deciduous maxillary right canine tooth'],
        54 => ['17505006', 'Structure of deciduous maxillary right first molar tooth'],
        55 => ['27855007', 'Structure of deciduous maxillary right second molar tooth'],
        61 => ['51678005', 'Structure of deciduous maxillary left central incisor tooth'],
        62 => ['43622005', 'Structure of deciduous maxillary left lateral incisor tooth'],
        63 => ['73937000', 'Structure of deciduous maxillary left canine tooth'],
        64 => ['45234009', 'Structure of deciduous maxillary left first molar tooth'],
        65 => ['51943008', 'Structure of deciduous maxillary left second molar tooth'],
        71 => ['89552004', 'Structure of deciduous mandibular left central incisor tooth'],
        72 => ['14770005', 'Structure of deciduous mandibular left lateral incisor tooth'],
        73 => ['43281008', 'Structure of deciduous mandibular left canine tooth'],
        74 => ['38896004', 'Structure of deciduous mandibular left first molar tooth'],
        75 => ['49330006', 'Structure of deciduous mandibular left second molar tooth'],
        81 => ['67834006', 'Structure of deciduous mandibular right central incisor tooth'],
        82 => ['22445006', 'Structure of deciduous mandibular right lateral incisor tooth'],
        83 => ['6062009', 'Structure of deciduous mandibular right canine tooth'],
        84 => ['58646007', 'Structure of deciduous mandibular right first molar tooth'],
        85 => ['61868007', 'Structure of deciduous mandibular right second molar tooth'],
    ],

    // Lampiran 4: permukaan gigi (huruf aplikasi → [sistem, kode, nama])
    'permukaan' => [
        'M' => ['http://snomed.info/sct', '710099007', 'Mesial'],
        'O' => ['http://snomed.info/sct', '257885003', 'Occlusion-action'],
        'D' => ['http://snomed.info/sct', '46053002', 'Distal'],
        'V' => ['http://snomed.info/sct', '302990001', 'Buccalis'],
        'L' => ['http://snomed.info/sct', '255579002', 'Palatal-lingual'],
    ],

    /**
     * Kondisi satu gigi penuh (kunci aplikasi → komponen): [jenis komponen, sistem, kode, nama].
     * Jenis: keadaan (Lampiran 5), restorasi (Lampiran 7), protesa (Lampiran 9).
     */
    'gigi' => [
        'mis' => ['keadaan', 'http://snomed.info/sct', '234948008', 'Tooth absent'],
        'rrx' => ['keadaan', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000093', 'Sisa Akar'],
        'nvt' => ['keadaan', 'http://terminology.kemkes.go.id/CodeSystem/clinical-term', 'OV000092', 'Gigi Non-Vital'],
        'cfr' => ['keadaan', 'http://snomed.info/sct', '278590005', 'Fractured dental crown'],
        'une' => ['keadaan', 'http://snomed.info/sct', '278658009', 'Tooth Unerupted'],
        'pre' => ['keadaan', 'http://snomed.info/sct', '278660006', 'Tooth partially erupted'],
        'imp' => ['keadaan', 'http://snomed.info/sct', '129263008', 'Impacted tooth'],
        'rct' => ['restorasi', 'http://snomed.info/sct', '706370006', 'Root canal post'],
        'fmc' => ['restorasi', 'http://snomed.info/sct', '468240009', 'Dental crown, metal'],
        'poc' => ['restorasi', 'http://snomed.info/sct', '468254001', 'Dental crown, ceramic'],
        'ipx' => ['restorasi', 'http://snomed.info/sct', '468993001', 'Dental implant system'],
        'prd' => ['protesa', 'http://snomed.info/sct', '272256008', 'Partial denture'],
    ],

    /**
     * Kondisi per permukaan (kunci aplikasi → komponen): karies = keadaan gigi (Lampiran 5);
     * tambalan dan sealant = bahan restorasi (Lampiran 6).
     */
    'permukaan_kondisi' => [
        'car' => ['keadaan', 'http://snomed.info/sct', '80967001', 'Dental caries'],
        'amf' => ['bahan_restorasi', 'http://snomed.info/sct', '256447001', 'Amalgam (silver) dental filling material'],
        'cof' => ['bahan_restorasi', 'http://snomed.info/sct', '256452006', 'Composite dental filling material'],
        'gic' => ['bahan_restorasi', 'http://snomed.info/sct', '256454007', 'Glass-ionomer dental material'],
        'fis' => ['bahan_restorasi', 'http://snomed.info/sct', '256455008', 'Fissure sealant material'],
    ],
];
