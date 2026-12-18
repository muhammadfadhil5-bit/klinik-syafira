<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\SsrmeAkses;
use App\Services\Audit;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use App\Services\SatuSehat\SsrmeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Entry point SATUSEHAT Rekam Medis Elektronik (SSRME) di RME klinik — Juknis v2.0:
 *  - alur normal: minta persetujuan pasien (CHLink) → pasien menyetujui di SATUSEHAT Mobile → buka RME Nasional (SHLink)
 *  - alur darurat: isi alasan & data pengantar/wali → bypass consent (EMERGENCY) → buka RME Nasional
 * Setiap pembukaan tercatat di jejak akses SSRME & log audit.
 */
class SsrmeController extends Controller
{
    /** Diresolusi saat dipakai (bukan di konstruktor): klien SATUSEHAT harus memakai kredensial outlet aktif hasil middleware. */
    private function ssrme(): SsrmeService
    {
        return app(SsrmeService::class);
    }

    public function index(Request $request, Pasien $pasien): View
    {
        $this->pastikanAktif();
        $kunjungan = $request->integer('kunjungan') ? Kunjungan::where('pasien_id', $pasien->id)->find($request->integer('kunjungan')) : null;
        $dokters = Dokter::active()->orderBy('nama')->get();
        $user = $request->user();
        $dpjp = $user->dokter?->id
            ?? $kunjungan?->dokter_id
            ?? Kunjungan::where('pasien_id', $pasien->id)->whereDate('tanggal', today())->latest('id')->value('dokter_id');
        $riwayat = $pasien->ssrmeAkses()->with(['user', 'dokter'])->limit(20)->get();
        $berjalan = $riwayat->first(fn (SsrmeAkses $a) => $a->jenis === 'normal' && $a->status === 'menunggu' && $a->masihBerlaku());
        $client = app(SatuSehatService::class)->client();

        return view('ssrme.index', [
            'pasien' => $pasien, 'kunjungan' => $kunjungan, 'dokters' => $dokters, 'dpjp' => $dpjp, 'riwayat' => $riwayat, 'berjalan' => $berjalan,
            'mode' => $client->mode(),
            'prasyarat' => [
                'NIK pasien 16 digit' => preg_match('/^\d{16}$/', (string) $pasien->nik) === 1,
                'Organization ID outlet' => filled($client->orgId()),
                'Pasien sudah KYC di SATUSEHAT Mobile (dicek oleh SATUSEHAT)' => null,
                'Dokter terdaftar di organisasi & SIP masih berlaku (dicek oleh SATUSEHAT)' => null,
            ],
        ]);
    }

    /** Alur normal langkah 1: buat tautan persetujuan untuk pasien. */
    public function consent(Request $request, Pasien $pasien): RedirectResponse
    {
        $this->pastikanAktif();
        $data = $request->validate([
            'dokter_id' => ['required', 'integer', fn ($a, $v, $gagal) => Dokter::active()->whereKey($v)->exists() ?: $gagal('Dokter tidak ditemukan di outlet ini.')],
            'kunjungan_id' => 'nullable|integer',
        ], [], ['dokter_id' => 'dokter penanggung jawab']);

        $akses = $this->buat($pasien, $data, ['jenis' => 'normal']);
        try {
            $this->ssrme()->mintaConsent($akses);
        } catch (SatuSehatException $e) {
            $akses->update(['status' => 'gagal', 'galat' => mb_substr($e->getMessage(), 0, 500)]);

            return back()->with('error', $e->getMessage());
        }
        Audit::catat('ssrme', 'minta_consent', ['objek_tipe' => Pasien::class, 'objek_id' => $pasien->id,
            'keterangan' => "Tautan persetujuan RME Nasional untuk {$pasien->nama} ({$pasien->no_rm})"]);

        return back()->with('success', 'Tautan persetujuan dibuat. Minta pasien membuka tautan di SATUSEHAT Mobile, lalu klik "Buka RME Nasional".');
    }

    /** Alur normal langkah 2: setelah pasien menyetujui, buka RME Nasional (SHLink). */
    public function buka(SsrmeAkses $akses): RedirectResponse
    {
        $this->pastikanAktif();
        abort_if($akses->darurat(), 404);
        if (! $akses->masihBerlaku()) {
            return back()->with('error', 'Tautan persetujuan sudah kedaluwarsa. Buat permintaan persetujuan baru.');
        }

        return $this->bukaRme($akses);
    }

    /** Alur darurat: bypass persetujuan pasien dengan alasan & data pengantar/wali sebagai bukti. */
    public function darurat(Request $request, Pasien $pasien): RedirectResponse
    {
        $this->pastikanAktif();
        $data = $request->validate([
            'dokter_id' => ['required', 'integer', fn ($a, $v, $gagal) => Dokter::active()->whereKey($v)->exists() ?: $gagal('Dokter tidak ditemukan di outlet ini.')],
            'kunjungan_id' => 'nullable|integer',
            'alasan' => 'required|string|min:10|max:500',
            'pengantar_nama' => 'required|string|max:100',
            'pengantar_hubungan' => 'required|string|max:50',
            'pengantar_telepon' => 'nullable|string|max:30',
            'pernyataan' => 'accepted',
        ], ['pernyataan.accepted' => 'Centang pernyataan bahwa kondisi pasien darurat.'],
            ['dokter_id' => 'dokter penanggung jawab', 'pengantar_nama' => 'nama pengantar / wali', 'pengantar_hubungan' => 'hubungan dengan pasien']);

        $akses = $this->buat($pasien, $data, ['jenis' => 'darurat'] + collect($data)->only(['alasan', 'pengantar_nama', 'pengantar_hubungan', 'pengantar_telepon'])->all());
        try {
            $this->ssrme()->mintaConsent($akses);
        } catch (SatuSehatException $e) {
            $akses->update(['status' => 'gagal', 'galat' => mb_substr($e->getMessage(), 0, 500)]);

            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->bukaRme($akses);
    }

    private function bukaRme(SsrmeAkses $akses): RedirectResponse
    {
        try {
            $url = $this->ssrme()->bukaRme($akses);
        } catch (SatuSehatException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $pasien = $akses->pasien;
        Audit::catat('ssrme', $akses->darurat() ? 'buka_darurat' : 'buka', ['objek_tipe' => Pasien::class, 'objek_id' => $pasien->id,
            'keterangan' => 'Membuka RME Nasional '.$pasien->nama.' ('.$pasien->no_rm.')'.($akses->darurat() ? ' — DARURAT: '.$akses->alasan : '')]);

        return redirect()->away($url);
    }

    /** @param  array<string, mixed>  $data */
    private function buat(Pasien $pasien, array $data, array $isian): SsrmeAkses
    {
        $kunjunganId = ! empty($data['kunjungan_id']) ? Kunjungan::where('pasien_id', $pasien->id)->whereKey($data['kunjungan_id'])->value('id') : null;

        return SsrmeAkses::create($isian + [
            'pasien_id' => $pasien->id, 'kunjungan_id' => $kunjunganId, 'dokter_id' => $data['dokter_id'],
            'user_id' => auth()->id(), 'status' => 'menunggu',
        ]);
    }

    private function pastikanAktif(): void
    {
        abort_unless(Outlet::aktif()->modul('satusehat'), 404, 'Modul SATUSEHAT tidak aktif di outlet ini.');
    }

    /** Cari kode KFA zat aktif untuk alergi obat (hasil di-cache 1 hari). */
    public function kfa(Request $request, SatuSehatService $ss): array
    {
        $kata = trim((string) $request->query('q'));
        if (mb_strlen($kata) < 3) {
            return [];
        }
        $client = $ss->client();

        $kunci = 'kfa_zat_'.$client->mode().'_'.md5(mb_strtolower($kata));
        if (Cache::has($kunci)) {
            return Cache::get($kunci);
        }
        $res = rescue(fn () => $client->requestUrl('GET', $client->apiUrl('kfa').'/products/all?'.http_build_query([
            'page' => 1, 'size' => 50, 'product_type' => 'farmasi', 'keyword' => $kata,
        ]), 'kfa-v2/products/all?keyword='.$kata), null, false);
        if (! $res?->ok()) {
            return [];
        }
        $zat = collect($res->data['items']['data'] ?? [])->flatMap(fn ($p) => $p['active_ingredients'] ?? [])
            ->filter(fn ($z) => filled($z['kfa_code'] ?? null) && filled($z['zat_aktif'] ?? null) && ($z['active'] ?? true))
            ->unique('kfa_code')->map(fn ($z) => ['kode' => (string) $z['kfa_code'], 'nama' => (string) $z['zat_aktif']])
            ->sortBy(fn ($z) => [! str_starts_with(mb_strtolower($z['nama']), mb_strtolower($kata)), $z['nama']])->values()->take(15)->all();
        Cache::put($kunci, $zat, now()->addDay());

        return $zat;
    }
}
