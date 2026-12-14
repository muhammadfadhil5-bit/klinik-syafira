<?php

namespace App\Http\Controllers;

use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Poli;
use App\Services\Bpjs\AntreanFktpService;

class AntreanController extends Controller
{
    public function index()
    {
        $polis = Poli::active()->where('igd', false)->where('vk', false)->where('fisio', false)->where('mcu', false)->where('ambulans', false)->with(['kunjungans' => fn ($q) => $q->hariIni()
            ->whereIn('status', ['menunggu', 'dipanggil', 'diperiksa'])->with(['pasien', 'dokter', 'skrining'])->orderBy('no_antrian')])->get();

        return view('antrean.index', compact('polis'));
    }

    public function panggilBerikutnya(Poli $poli)
    {
        $next = Kunjungan::hariIni()->where('poli_id', $poli->id)->where('status', 'menunggu')->orderBy('no_antrian')->first();
        if (! $next) {
            return back()->with('error', "Tidak ada antrean menunggu di {$poli->nama}.");
        }

        return $this->panggil($next);
    }

    public function panggil(Kunjungan $kunjungan)
    {
        abort_unless(in_array($kunjungan->status, ['menunggu', 'dipanggil']), 422, 'Pasien sudah diperiksa.');
        $pertama = $kunjungan->status === 'menunggu';
        $kunjungan->update(['status' => 'dipanggil', 'dipanggil_at' => now()]);

        if ($pertama && $kunjungan->bpjs_antrean === 'terkirim') {
            $antrean = app(AntreanFktpService::class);
            if ($antrean->aktif()) {
                rescue(fn () => $antrean->panggil($kunjungan, 1), report: false);
            }
        }

        return back()->with('success', "Memanggil {$kunjungan->load('poli')->kode_antrian} — {$kunjungan->pasien->nama}.");
    }

    public function layar()
    {
        return view('antrean.layar', ['namaKlinik' => Outlet::aktif()->nama]);
    }

    public function layarData()
    {
        $polis = Poli::active()->where('igd', false)->where('vk', false)->where('fisio', false)->where('mcu', false)->where('ambulans', false)->get()->map(function ($poli) {
            $base = Kunjungan::hariIni()->where('poli_id', $poli->id);
            $current = (clone $base)->whereIn('status', ['dipanggil', 'diperiksa'])->whereNotNull('dipanggil_at')
                ->with('pasien')->latest('dipanggil_at')->first();

            return [
                'id' => $poli->id, 'nama' => $poli->nama, 'warna' => $poli->warna,
                'current' => $current?->setRelation('poli', $poli)->kode_antrian,
                'current_nama' => $current ? self::samarkan($current->pasien->nama) : null,
                'called_at' => $current?->dipanggil_at?->timestamp,
                'menunggu' => (clone $base)->where('status', 'menunggu')->count(),
                'berikutnya' => (clone $base)->where('status', 'menunggu')->orderBy('no_antrian')->limit(3)->get()
                    ->map(fn ($k) => $k->setRelation('poli', $poli)->kode_antrian),
            ];
        });

        return response()->json(['polis' => $polis, 'time' => now()->format('H:i')]);
    }

    /** Nama pasien di layar publik disamarkan untuk menjaga privasi. */
    private static function samarkan(string $nama): string
    {
        return collect(explode(' ', $nama))->map(fn ($w, $i) => $i === 0 ? $w : mb_substr($w, 0, 1).'.')->join(' ');
    }
}
