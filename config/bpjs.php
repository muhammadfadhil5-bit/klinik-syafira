<?php

/*
| Bridging BPJS Kesehatan — PCare (FKTP / klinik pratama).
| Kredensial diperoleh dari BPJS Kesehatan setelah registrasi bridging (consid, secret key, user key)
| dan akun PCare faskes. Kredensial tiap outlet diisi lewat menu Outlet → Integrasi (tersimpan terenkripsi).
| Nilai di .env hanya cadangan untuk outlet bawaan; jangan menaruh kredensial di repositori.
|
| BPJS_MODE:
|   simulasi — tidak menghubungi BPJS; respons dibuat lokal (untuk demo & pelatihan)
|   dev      — server development/katalog BPJS (apijkn-dev)
|   prod     — server produksi BPJS
*/

return [
    'mode' => env('BPJS_MODE', 'simulasi'),

    'cons_id' => env('BPJS_CONS_ID', ''),
    'secret_key' => env('BPJS_SECRET_KEY', ''),
    'user_key' => env('BPJS_USER_KEY', ''),
    // User Key khusus WS Antrean FKTP (Antrol). Kosong = memakai user_key di atas.
    'antrol_user_key' => env('BPJS_ANTROL_USER_KEY', ''),

    'pcare_username' => env('BPJS_PCARE_USERNAME', ''),
    'pcare_password' => env('BPJS_PCARE_PASSWORD', ''),
    'kd_aplikasi' => env('BPJS_KD_APLIKASI', '095'),

    'url_dev' => env('BPJS_PCARE_URL_DEV', 'https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev'),
    'url_prod' => env('BPJS_PCARE_URL', 'https://apijkn.bpjs-kesehatan.go.id/pcare-rest'),

    // WS Antrean FKTP milik BPJS (faskes melaporkan antrean loket / kehadiran / batal)
    'antrean_url_dev' => env('BPJS_ANTREAN_URL_DEV', 'https://apijkn-dev.bpjs-kesehatan.go.id/antreanfktp_dev'),
    'antrean_url_prod' => env('BPJS_ANTREAN_URL', 'https://apijkn.bpjs-kesehatan.go.id/antreanfktp'),

    // WS Antrean sisi faskes yang dipanggil Mobile JKN ({APP_URL}/api/jkn). Username/password
    // ini didaftarkan ke BPJS saat pengajuan bridging antrean online.
    'jkn_username' => env('JKN_WS_USERNAME', ''),
    'jkn_password' => env('JKN_WS_PASSWORD', ''),
    'jkn_token_ttl' => (int) env('JKN_TOKEN_TTL', 3600),
    'jkn_max_hari' => (int) env('JKN_MAX_HARI', 7),

    'timeout' => (int) env('BPJS_TIMEOUT', 20),

    // Kirim otomatis ke PCare saat pendaftaran disimpan dan saat pemeriksaan diselesaikan
    'auto_sync' => (bool) env('BPJS_AUTO_SYNC', true),
];
