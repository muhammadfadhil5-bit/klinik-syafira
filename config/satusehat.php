<?php

/*
| Bridging SATUSEHAT (Kemenkes RI) — FHIR R4.
| Kredensial (Organization ID, Client ID, Client Secret) dari portal SATUSEHAT Platform.
| Simpan HANYA di .env.
|
| SATUSEHAT_MODE:
|   simulasi — tidak menghubungi Kemenkes; respons dibuat lokal (demo & pelatihan)
|   staging  — sandbox SATUSEHAT (api-satusehat-stg)
|   prod     — produksi SATUSEHAT
*/

return [
    'mode' => env('SATUSEHAT_MODE', 'simulasi'),

    'org_id' => env('SATUSEHAT_ORG_ID', ''),
    'client_id' => env('SATUSEHAT_CLIENT_ID', ''),
    'client_secret' => env('SATUSEHAT_CLIENT_SECRET', ''),

    'auth_url_staging' => env('SATUSEHAT_AUTH_URL_STG', 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1'),
    'base_url_staging' => env('SATUSEHAT_BASE_URL_STG', 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1'),
    'auth_url_prod' => env('SATUSEHAT_AUTH_URL', 'https://api-satusehat.kemkes.go.id/oauth2/v1'),
    'base_url_prod' => env('SATUSEHAT_BASE_URL', 'https://api-satusehat.kemkes.go.id/fhir-r4/v1'),

    'timeout' => (int) env('SATUSEHAT_TIMEOUT', 30),

    // Kirim otomatis (Encounter + Condition + Observation) saat pemeriksaan diselesaikan
    'auto_sync' => (bool) env('SATUSEHAT_AUTO_SYNC', true),
];
