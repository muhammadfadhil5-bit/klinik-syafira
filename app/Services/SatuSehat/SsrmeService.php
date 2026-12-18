<?php

namespace App\Services\SatuSehat;

use App\Models\Outlet;
use App\Models\SsrmeAkses;
use Illuminate\Support\Carbon;

/**
 * SATUSEHAT Rekam Medis Elektronik (SSRME) — Petunjuk Teknis v2.0 (1 September 2026).
 *  1. CHLink: POST {ssrme}/chl → verificationUrl yang dibuka pasien di SATUSEHAT Mobile untuk menyetujui (consent).
 *  2. SHLink: POST {ssrme}/shl → shlinkUrl untuk membuka RME Nasional pasien.
 * Darurat: parameter type_medical_summary = EMERGENCY (bypass consent demi keselamatan pasien).
 * shlinkUrl diperlakukan sebagai URL sensitif: tidak disimpan & disamarkan di log; access token tidak pernah dicatat.
 */
class SsrmeService
{
    public function __construct(private SatuSehatService $ss) {}

    /** Buat tautan persetujuan (CHLink) dan simpan ke jejak akses. */
    public function mintaConsent(SsrmeAkses $akses): SsrmeAkses
    {
        $res = $this->kirim('chl', $akses);
        $akses->update([
            'shlink_id' => $res->data['data']['shlinkId'] ?? null,
            'kedaluwarsa_at' => $this->waktu($res->data['data']['expiredAt'] ?? null),
            'request_id' => $res->data['request_id'] ?? null,
            'status' => 'menunggu',
            'galat' => null,
        ]);
        $akses->simpanTautanPersetujuan($res->data['data']['verificationUrl'] ?? null);

        return $akses;
    }

    /**
     * Buat SHLink untuk membuka RME Nasional. Mengembalikan shlinkUrl (tidak disimpan).
     *
     * @throws SatuSehatException termasuk saat pasien belum menyetujui (CONSENT_REQUIRED)
     */
    public function bukaRme(SsrmeAkses $akses): string
    {
        $res = $this->kirim('shl', $akses);
        $url = (string) ($res->data['data']['shlinkUrl'] ?? '');
        if ($url === '' || ! str_starts_with($url, 'https://')) {
            throw new SatuSehatException('SATUSEHAT tidak mengembalikan tautan RME Nasional yang valid.');
        }
        $akses->update([
            'status' => 'dibuka',
            'consent_id' => $res->data['data']['consentId'] ?? $akses->consent_id,
            'dibuka_at' => now(),
            'jumlah_dibuka' => $akses->jumlah_dibuka + 1,
            'request_id' => $res->data['request_id'] ?? $akses->request_id,
            'galat' => collect($res->data['data']['warnings'] ?? [])->map(fn ($w) => is_string($w) ? $w : json_encode($w))->implode('; ') ?: null,
        ]);

        return $url;
    }

    /** Body 6 atribut wajib (+ EMERGENCY untuk akses darurat). */
    private function body(SsrmeAkses $akses): array
    {
        $akses->loadMissing(['pasien', 'dokter']);
        if (! $akses->dokter) {
            throw new SatuSehatException('Pilih dokter penanggung jawab (DPJP) pasien.');
        }

        $body = [
            'patient_id' => $this->ss->ihsPasien($akses->pasien, $akses->kunjungan_id),
            'patient_name' => $akses->pasien->nama,
            'practitioner_id' => $this->ss->ihsPraktisi($akses->dokter, $akses->kunjungan_id),
            'practitioner_name' => $akses->dokter->nama,
            'organization_id' => $this->ss->client()->orgId(),
            'organization_name' => Outlet::aktif()->nama,
        ];
        if ($akses->darurat()) {
            $body['type_medical_summary'] = 'EMERGENCY';
        }

        return $body;
    }

    private function kirim(string $endpoint, SsrmeAkses $akses): SatuSehatResponse
    {
        $client = $this->ss->client();
        if (blank($client->orgId())) {
            throw new SatuSehatException('Organization ID SATUSEHAT outlet ini belum diisi (Setelan Outlet → SATUSEHAT).');
        }
        $res = $client->requestUrl('POST', $client->apiUrl('ssrme').'/'.$endpoint, 'ssrme/v2/ntl/'.$endpoint, $this->body($akses),
            $akses->kunjungan_id, sensitif: ['shlinkUrl', 'verificationUrl']);
        if ($res->ok()) {
            return $res;
        }

        // Normal: gagal membuka (mis. belum consent) tetap menunggu agar bisa dicoba lagi dengan tautan yang sama
        $akses->update(['status' => $endpoint === 'shl' && $akses->status === 'menunggu' && ! $akses->darurat() ? 'menunggu' : 'gagal',
            'galat' => mb_substr($res->error(), 0, 500), 'request_id' => $res->data['request_id'] ?? null]);

        throw new SatuSehatException(match (true) {
            ($res->data['data']['code'] ?? null) === 'CONSENT_REQUIRED' => 'Pasien belum memberikan persetujuan. Minta pasien membuka tautan persetujuan di SATUSEHAT Mobile, lalu coba lagi.',
            str_contains(mb_strtolower($res->error()), 'wrong organization') => 'Organization ID tidak sesuai dengan kredensial SATUSEHAT outlet ini.',
            $res->http === 401 => 'Autentikasi SATUSEHAT gagal; periksa Client ID & Secret outlet.',
            default => 'SSRME '.strtoupper($endpoint).': '.$res->error(),
        });
    }

    private function waktu(?string $iso): ?Carbon
    {
        return rescue(fn () => $iso ? Carbon::parse(trim($iso))->setTimezone(config('app.timezone')) : null, null, false);
    }
}
