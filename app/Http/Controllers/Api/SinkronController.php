<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Services\Sinkron\PenerimaSinkron;
use App\Services\Sinkron\PenyediaMaster;
use App\Services\Sinkron\SkemaSinkron;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * API pusat untuk server lokal outlet hibrid. Otentikasi: token koneksi outlet (Bearer).
 *  - kirim: menerima antrean sinkron data transaksi outlet
 *  - tarik: menyajikan data master untuk outlet
 *  - pulih: menyajikan seluruh data transaksi milik outlet untuk memulihkan server lokal
 * Setiap permintaan mencatat kontak terakhir & jumlah antrean tertunda yang dilaporkan server lokal (layar Status Sinkron).
 */
class SinkronController extends Controller
{
    public function terima(Request $request, PenerimaSinkron $penerima): JsonResponse
    {
        $outlet = $this->outletDariToken($request);
        if (! $outlet) {
            return $this->tokenDitolak();
        }

        $data = $request->validate([
            'item' => 'required|array|max:200',
            'item.*.tabel' => 'required|string|max:64',
            'item.*.uuid' => 'required|string|size:26',
            'item.*.aksi' => 'required|in:simpan,hapus',
            'item.*.data' => 'nullable|array',
        ]);

        $hasil = $penerima->terima($outlet, $data['item']);
        DB::table('sinkron_riwayats')->insert(['outlet_id' => $outlet->id, 'arah' => 'kirim', 'jumlah' => count($data['item']),
            'diterima' => count($hasil['diterima']), 'gagal' => count($hasil['gagal']), 'galat' => isset($hasil['gagal'][0]) ? mb_substr($hasil['gagal'][0]['galat'], 0, 255) : null]);
        if ($hasil['diterima']) {
            // Antrean yang dilaporkan sebelum kirim langsung dikurangi yang diterima, agar layar status tidak tertinggal
            DB::table('outlets')->where('id', $outlet->id)->update(['sinkron_terima_at' => now(),
                'sinkron_tertunda' => DB::raw('GREATEST(COALESCE(sinkron_tertunda, 0) - '.count($hasil['diterima']).', 0)')]);
        }

        return response()->json($hasil);
    }

    public function tarik(Request $request, string $tabel, PenyediaMaster $penyedia): JsonResponse
    {
        abort_unless(in_array($tabel, SkemaSinkron::TARIK, true), 404);
        $outlet = $this->outletDariToken($request);
        if (! $outlet) {
            return $this->tokenDitolak();
        }

        $data = $request->validate(['setelah_at' => 'nullable|date_format:Y-m-d H:i:s', 'setelah_id' => 'nullable|integer|min:0']);

        return response()->json($penyedia->halaman($outlet, $tabel, $data['setelah_at'] ?? null, (int) ($data['setelah_id'] ?? 0)));
    }

    public function pulih(Request $request, string $tabel, PenyediaMaster $penyedia): JsonResponse
    {
        abort_unless(in_array($tabel, SkemaSinkron::pulih(), true), 404);
        $outlet = $this->outletDariToken($request);
        if (! $outlet) {
            return $this->tokenDitolak();
        }

        $data = $request->validate(['setelah_at' => 'nullable|date_format:Y-m-d H:i:s', 'setelah_id' => 'nullable|integer|min:0']);
        if ($tabel === SkemaSinkron::pulih()[0] && empty($data['setelah_at']) && empty($data['setelah_id'])) {
            DB::table('sinkron_riwayats')->insert(['outlet_id' => $outlet->id, 'arah' => 'pulih', 'galat' => 'Server lokal memulai pemulihan data dari pusat']);
        }

        return response()->json($penyedia->halaman($outlet, $tabel, $data['setelah_at'] ?? null, (int) ($data['setelah_id'] ?? 0), PenyediaMaster::BATAS, true));
    }

    /** Outlet pemilik token; hanya di server pusat, outlet aktif, dan hibrid menyala. */
    private function outletDariToken(Request $request): ?Outlet
    {
        abort_if(config('klinik.peran') === 'outlet', 404);

        $token = (string) $request->bearerToken();
        $outlet = Outlet::where('kode', strtoupper(Str::before($token, '.')))->first();

        if (! $outlet?->is_active || ! $outlet->isHibrid() || ! $outlet->cocokTokenSinkron($token)) {
            return null;
        }
        // Ditulis langsung (tanpa event model) agar kontak rutin tidak membanjiri jejak audit
        $tertunda = $request->header('X-Sinkron-Tertunda');
        DB::table('outlets')->where('id', $outlet->id)->update(['sinkron_kontak_at' => now()]
            + (is_numeric($tertunda) ? ['sinkron_tertunda' => (int) $tertunda] : []));

        return $outlet;
    }

    private function tokenDitolak(): JsonResponse
    {
        return response()->json(['pesan' => 'Token sinkron tidak valid atau hibrid outlet tidak aktif.'], 401);
    }
}
