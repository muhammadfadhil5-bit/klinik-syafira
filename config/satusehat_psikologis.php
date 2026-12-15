<?php

// Status psikologis (Observation LOINC 8693-4 "Mental Status", kategori survey).
// Sumber: Playbook Rawat Jalan SATUSEHAT, bab "Status Psikologis"
// https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/
// Kunci = nama pilihan di aplikasi; "Kecenderungan bunuh diri" dan data lama "Tenang" sengaja tidak ada (tidak punya kode resmi).
return [
    'Tidak ada kelainan' => ['17326005', 'Well in self'],
    'Cemas' => ['48694002', 'Feeling anxious'],
    'Takut' => ['1402001', 'Afraid'],
    'Marah' => ['75408008', 'Feeling angry'],
    'Sedih' => ['420038007', 'Feeling unhappy'],
    'Lain-lain' => ['74964007', 'Other'],
];
