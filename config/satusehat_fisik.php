<?php

// Pemeriksaan fisik Head to Toe: Observation LOINC "Physical findings of ... Narrative", kategori exam, nilai berupa teks.
// Sumber: Playbook Rawat Jalan SATUSEHAT, bab "Pemeriksaan Fisik Head to Toe"
// https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/
// Kunci = nama isian di Asesmen::katalog()['fisik']. "Kulit" dan "ekstremitas" (data lama) tidak punya kode resmi.
return [
    'kepala' => ['10199-8', 'Physical findings of Head Narrative'],
    'leher' => ['11411-6', 'Physical findings of Neck Narrative'],
    'thoraks' => ['11391-0', 'Physical findings of Chest Narrative'],
    'abdomen' => ['10191-5', 'Physical findings of Abdomen Narrative'],
    'lengan_atas' => ['11386-0', 'Physical findings of Upper Arm Narrative'],
    'lengan_bawah' => ['11398-5', 'Physical findings of Forearm Narrative'],
    'tungkai_atas' => ['11414-0', 'Physical findings of Thigh Narrative'],
    'tungkai_bawah' => ['11389-4', 'Physical findings of Calf Narrative'],
];
