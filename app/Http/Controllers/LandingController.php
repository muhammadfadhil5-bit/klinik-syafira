<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Poli;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

/**
 * Halaman publik klinik di "/": tur alur pelayanan 3D, antrean hari ini, cabang, dokter, dan tautan booking.
 *
 * Privasi: halaman ini dan datanya tidak pernah memuat nama pasien lain. Satu-satunya nama yang muncul adalah
 * nama pemilik tiket booking yang tersimpan di cookie perangkat itu sendiri (lihat namaPasienDariCookie).
 */
class LandingController extends Controller
{
    /** Nama merek pada papan nama gedung dan judul halaman. */
    public const MEREK = 'Klinik Syafira';

    /** Cookie berisi kode booking terakhir di perangkat ini; berlaku sampai akhir hari kunjungan. */
    public const COOKIE_TIKET = 'tiket_booking';

    /** Warna poli di tur 3D (urutan sama dengan WARNA_POLI di resources/js/landing/alur.js). */
    private const WARNA_POLI = ['#2f7fbf', '#d98a1c', '#c2477a', '#3f9a5c', '#7a59c2'];

    /** Status kunjungan -> ruang di tur 3D. Booking yang belum check-in, selesai, dan batal tidak digambar. */
    private const RUANG = ['menunggu' => 'tunggu', 'dipanggil' => 'dokter', 'diperiksa' => 'dokter', 'farmasi' => 'kasir', 'kasir' => 'kasir'];

    public function beranda(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $klinik = $this->outletPublik()->map(fn (Outlet $outlet) => $this->ringkasanOutlet($outlet))->values();
        $utama = $klinik->first()['kode'] ?? null;
        $terpilih = $klinik->contains('kode', $request->query('cabang')) ? $request->query('cabang') : $utama;

        $dataJs = [
            'merek' => self::MEREK,
            'namaPasien' => $this->namaPasienDariCookie($request),
            'utama' => $utama,
            'terpilih' => $terpilih,
            'klinik' => $klinik->map(fn (array $k) => [
                'kode' => $k['kode'], 'nama' => $k['nama'], 'booking' => true,
                'poli' => $k['poli'], 'dokterHariIni' => $k['dokter_hari_ini'],
                'jumlahDokter' => count($k['dokter']), 'poliAktif' => count($k['poli']),
            ])->values(),
            'apotek' => [],
            'antrean' => $klinik->mapWithKeys(fn (array $k) => [$k['kode'] => $k['antrean']]),
            'urlAntrean' => url('/landing/antrean'),
            'urlJanji' => url('/booking'),
        ];

        return view('landing.home', [
            'merek' => self::MEREK,
            'klinik' => $klinik,
            'dokter' => $klinik->flatMap(fn (array $k) => collect($k['dokter'])->map(fn (array $d) => $d + ['klinik' => $k['nama'], 'kode' => $k['kode']])),
            'dataJs' => $dataJs,
            'terpilih' => $terpilih,
            'namaPasien' => $dataJs['namaPasien'],
        ]);
    }

    /** Antrean satu klinik untuk tur 3D dan "Antrean hari ini": hanya nomor, ruang, dan warna poli. */
    public function antrean(Request $request, Outlet $outlet): JsonResponse
    {
        abort_unless($outlet->is_active && $outlet->modul('booking'), 404);

        return response()->json($this->snapshotAntrean($outlet, strtoupper(trim($request->string('tiket')->toString()))));
    }

    /** "Bukan saya": hapus kode booking yang tersimpan di perangkat ini. */
    public function lupakanSaya(): RedirectResponse
    {
        return redirect()->route('landing')->withCookie(Cookie::forget(self::COOKIE_TIKET));
    }

    /** Nama pemilik tiket di cookie perangkat ini; kosong bila tiket tidak ada, batal, atau hari kunjungannya sudah lewat. */
    private function namaPasienDariCookie(Request $request): ?string
    {
        $kode = strtoupper(trim((string) $request->cookie(self::COOKIE_TIKET)));
        if ($kode === '') {
            return null;
        }

        $kunjungan = Kunjungan::semuaOutlet()->with('pasien')->where('kode_booking', $kode)
            ->where('status', '!=', 'batal')->whereDate('tanggal', '>=', today())->first();

        return $kunjungan?->pasien?->nama ? mb_strimwidth($kunjungan->pasien->nama, 0, 32, '…') : null;
    }

    /** @return Collection<int, Outlet> */
    private function outletPublik(): Collection
    {
        return Outlet::where('is_active', true)->orderBy('kode')->get()->filter(fn (Outlet $outlet) => $outlet->modul('booking'))->values();
    }

    /** @return array<string, mixed> */
    private function ringkasanOutlet(Outlet $outlet): array
    {
        Outlet::pakai($outlet);

        try {
            $poli = $this->poliPublik();
            $dokter = Dokter::active()->with('poli')->orderBy('nama')->get()->map(fn (Dokter $d) => [
                'name' => $d->nama, 'poli' => $d->poli?->nama ?? 'Poli Umum', 'jam' => (string) $d->jam_praktek,
                'initials' => $this->inisial($d->nama), 'poli_id' => $d->poli_id,
                'kelompok' => $this->kelompokDokter($d),
                'jadwal' => collect(Dokter::HARI)->map(fn (string $label, string $hari) => (string) $d->{"jadwal_$hari"})->all(),
            ])->values();
            $jam = 'Buka '.$outlet->setelan('jam_buka', '08:00').'–'.$outlet->setelan('jam_tutup', '21:00');

            return [
                'kode' => $outlet->kode, 'nama' => $outlet->nama, 'alamat' => $outlet->alamat, 'telepon' => $outlet->telepon,
                'jam' => $jam, 'layanan' => $this->teksLayanan($outlet),
                'poli' => $poli->map(fn (Poli $p) => ['kode' => $p->id, 'nama' => $p->nama])->values()->all(),
                'dokter' => $dokter->all(),
                'dokter_hari_ini' => $dokter->take(4)->map(fn (array $d) => ['name' => $d['name'], 'poli' => $d['poli'], 'jam' => $d['jam']])->all(),
                'antrean' => $this->snapshotAntrean($outlet, ''),
            ];
        } finally {
            Outlet::lupakanAktif();
        }
    }

    /** @return Collection<int, Poli> */
    private function poliPublik(): Collection
    {
        return Poli::tersedia()->where('igd', false)->where('vk', false)->where('fisio', false)->where('mcu', false)->where('ambulans', false)
            ->orderBy('nama')->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotAntrean(Outlet $outlet, string $tiket): array
    {
        Outlet::pakai($outlet);

        try {
            // Antrean menampilkan semua poli, termasuk yang baru ditambah dan yang belum punya kunjungan hari ini.
            $poli = Poli::rawatJalan()->orderBy('nama')->get();
            $kunjungan = Kunjungan::hariIni()->whereIn('poli_id', $poli->pluck('id'))->whereNotIn('status', ['batal'])->get();
            $warna = fn (int $poliId) => self::WARNA_POLI[max(0, $poli->search(fn (Poli $p) => $p->id === $poliId)) % count(self::WARNA_POLI)];

            $pasien = $kunjungan->filter(fn (Kunjungan $k) => isset(self::RUANG[$k->status]))->map(fn (Kunjungan $k) => [
                'kunci' => substr(hash('sha256', (string) $k->id), 0, 12), 'nomor' => (int) $k->no_antrian,
                'ruang' => self::RUANG[$k->status], 'warna' => $warna($k->poli_id),
                'milik' => $tiket !== '' && strtoupper((string) $k->kode_booking) === $tiket,
            ])->values();

            $perPoli = $poli->map(function (Poli $p) use ($kunjungan, $warna) {
                $baris = $kunjungan->where('poli_id', $p->id);

                return [
                    'nama' => $p->nama, 'warna' => $warna($p->id), 'total' => $baris->count(),
                    'dilayani' => $baris->where('status', 'diperiksa')->max('no_antrian'),
                    'menunggu' => $baris->where('status', 'menunggu')->count(),
                    'sampai' => $baris->max('no_antrian'),
                ];
            })->values();

            return [
                'online' => true, 'pasien' => $pasien->all(), 'poli' => $perPoli->all(), 'menunggu' => $perPoli->sum('menunggu'),
                'tiket' => $tiket !== '' ? ['nomor' => $tiket, 'ada' => $pasien->contains('milik', true)] : null,
                'diperbarui' => now()->toIso8601String(),
            ];
        } finally {
            Outlet::lupakanAktif();
        }
    }

    private function teksLayanan(Outlet $outlet): string
    {
        $bagian = collect(['rawat_jalan' => 'rawat jalan', 'gigi' => 'gigi', 'igd' => 'IGD', 'rawat_inap' => 'rawat inap', 'laboratorium' => 'laboratorium'])
            ->filter(fn (string $label, string $kode) => $outlet->punyaLayanan($kode))->values();

        return $bagian->isEmpty() ? 'Klinik' : ucfirst($bagian->count() > 1 ? $bagian->slice(0, -1)->implode(', ').' dan '.$bagian->last() : $bagian->first());
    }

    /** Judul tabel jadwal tempat dokter/bidan ditampilkan. */
    private function kelompokDokter(Dokter $dokter): string
    {
        $poli = $dokter->poli?->nama ?? 'Poli Umum';

        return match (true) {
            (bool) preg_match('/^(bidan|bdn)\b/i', $dokter->nama) => 'Kebidanan',
            (bool) preg_match('/^drg\b/i', $dokter->nama) => 'Dokter Gigi',
            $poli === 'Poli Umum' => 'Dokter Umum',
            default => $poli,
        };
    }

    private function inisial(string $nama): string
    {
        $kata = preg_split('/\s+/', trim(preg_replace('/^(dr|drg|bidan)\.?\s+/i', '', $nama))) ?: [];

        return collect($kata)->filter()->take(2)->map(fn (string $k) => mb_strtoupper(mb_substr($k, 0, 1)))->implode('');
    }
}
