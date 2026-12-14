<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\SinkronAntrean;
use App\Services\Sinkron\PenarikMaster;
use App\Services\Sinkron\PengirimSinkron;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Layar Status Sinkron hibrid cloud.
 *  - Di pusat: kondisi setiap outlet hibrid (kontak terakhir server lokal, antrean yang dilaporkan, riwayat kiriman).
 *  - Di server lokal outlet: antrean sinkron, data yang gagal, penarikan master, serta tombol kirim / tarik sekarang.
 */
class SinkronStatusController extends Controller
{
    /** Batas menit sejak kontak terakhir untuk status online / terlambat. */
    public const MENIT_ONLINE = 10;

    public const MENIT_TERLAMBAT = 60;

    public function index(): View
    {
        if (config('klinik.peran') === 'outlet') {
            return view('sinkron.lokal', [
                'outlet' => Outlet::aktif(),
                'tertunda' => SinkronAntrean::tertunda()->count(),
                'terkirimHariIni' => SinkronAntrean::whereDate('terkirim_at', today())->count(),
                'gagal' => SinkronAntrean::tertunda()->where('percobaan', '>', 0)->orderByDesc('percobaan')->orderBy('id')->limit(50)->get(),
                'perTabel' => SinkronAntrean::tertunda()->selectRaw('tabel, COUNT(*) n')->groupBy('tabel')->orderByDesc('n')->pluck('n', 'tabel'),
                'kursor' => DB::table('sinkron_kursors')->orderBy('tabel')->get(),
            ]);
        }

        $outlets = Outlet::orderBy('kode')->get();
        $gagal24 = DB::table('sinkron_riwayats')->where('created_at', '>=', now()->subDay())
            ->selectRaw('outlet_id, SUM(gagal) n')->groupBy('outlet_id')->pluck('n', 'outlet_id');

        return view('sinkron.pusat', [
            'outlets' => $outlets->map(fn (Outlet $o) => ['outlet' => $o, 'status' => $this->status($o), 'gagal24' => (int) ($gagal24[$o->id] ?? 0)]),
            'riwayat' => DB::table('sinkron_riwayats')->join('outlets', 'outlets.id', '=', 'sinkron_riwayats.outlet_id')
                ->select('sinkron_riwayats.*', 'outlets.kode')->latest('sinkron_riwayats.id')->limit(50)->get(),
        ]);
    }

    public function kirim(PengirimSinkron $pengirim): RedirectResponse
    {
        abort_unless(config('klinik.peran') === 'outlet', 404);
        $diterima = 0;
        for ($i = 0; $i < 10; $i++) {
            $hasil = $pengirim->kirimBatch();
            $diterima += $hasil['diterima'];
            if ($hasil['galat'] || $hasil['diterima'] === 0) {
                break;
            }
        }

        return $hasil['galat']
            ? back()->with('error', $hasil['galat'])
            : back()->with('success', "Terkirim ke pusat: $diterima data. Tertunda: ".SinkronAntrean::tertunda()->count().'.');
    }

    public function tarik(PenarikMaster $penarik): RedirectResponse
    {
        abort_unless(config('klinik.peran') === 'outlet', 404);
        $hasil = $penarik->mutakhirkan();
        $jumlah = collect($hasil['tabel'])->sum('diterapkan');

        return $hasil['galat']
            ? back()->with('error', $hasil['galat'])
            : back()->with('success', "Data master mutakhir ($jumlah baris diperiksa).");
    }

    /** @return array{0: string, 1: string} [label, warna] */
    private function status(Outlet $outlet): array
    {
        if (! $outlet->isHibrid()) {
            return ['Langsung di cloud', 'sky'];
        }
        if (! $outlet->sinkron_kontak_at) {
            return ['Belum terhubung', 'slate'];
        }
        $menit = $outlet->sinkron_kontak_at->diffInMinutes(now());

        return match (true) {
            $menit <= self::MENIT_ONLINE => ['Online', 'emerald'],
            $menit <= self::MENIT_TERLAMBAT => ['Terlambat', 'amber'],
            default => ['Offline', 'rose'],
        };
    }
}
