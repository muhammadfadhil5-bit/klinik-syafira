<?php

namespace App\Http\Controllers\Erp;

use App\Models\Outlet;
use App\Models\PelunasanPiutang;
use App\Models\Pembayaran;
use App\Models\Penjamin;
use App\Models\RawatInap;
use App\Services\Erp\Akuntansi;
use App\Services\Erp\Piutang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PiutangController extends ErpController
{
    public function index(Request $request)
    {
        [$ids, $label] = $this->lingkup($request);
        $penjamins = Piutang::perPenjamin($ids);
        $pelunasans = PelunasanPiutang::semuaOutlet()->whereIn('outlet_id', $ids)->with(['penjamin', 'outlet'])->latest('tanggal')->latest('id')->limit(15)->get();

        return view('erp.piutang.index', compact('penjamins', 'pelunasans', 'label'));
    }

    public function show(Request $request, Penjamin $penjamin)
    {
        [$dari, $sampai] = $this->periode($request);
        $tagihan = Pembayaran::with('kunjungan.pasien')->where('ditanggung_penjamin', '>', 0)
            ->whereHas('kunjungan', fn ($q) => $q->where('penjamin_id', $penjamin->id))
            ->whereBetween('created_at', [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()])->latest('id')->paginate(25)->withQueryString();
        $ranap = RawatInap::with('pasien')->where('status', 'lunas')->where('penjamin_id', $penjamin->id)->where('ditanggung_penjamin', '>', 0)
            ->whereBetween('lunas_at', [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()])->latest('lunas_at')->get();
        $saldo = Piutang::perPenjamin([Outlet::aktif()->id])->firstWhere('id', $penjamin->id);

        return view('erp.piutang.show', compact('penjamin', 'tagihan', 'ranap', 'saldo', 'dari', 'sampai'));
    }

    public function lunasi(Request $request, Penjamin $penjamin)
    {
        $data = $request->validate([
            'tanggal' => 'required|date|before_or_equal:today',
            'jumlah' => 'required|numeric|min:0',
            'selisih' => 'nullable|numeric|min:0',
            'akun' => 'required|in:kas,bank',
            'no_bukti' => 'nullable|string|max:50',
            'keterangan' => 'nullable|string|max:200',
        ], [], ['selisih' => 'selisih klaim (tidak dibayar)']);
        $total = (float) $data['jumlah'] + (float) ($data['selisih'] ?? 0);
        if ($total <= 0) {
            return back()->withErrors(['jumlah' => 'Isi jumlah diterima atau selisih klaim.']);
        }

        DB::transaction(function () use ($penjamin, $data, $total) {
            // Baris penjamin dikunci sebagai mutex: dua pelunasan bersamaan tidak boleh sama-sama lolos cek saldo
            Penjamin::whereKey($penjamin->id)->lockForUpdate()->first();
            $saldo = (float) (Piutang::perPenjamin([Outlet::aktif()->id])->firstWhere('id', $penjamin->id)?->saldo ?? 0);
            if ($total > $saldo + 0.009) {
                throw ValidationException::withMessages(['jumlah' => 'Jumlah + selisih melebihi saldo piutang ('.rp($saldo).').']);
            }

            $p = PelunasanPiutang::create($data + ['penjamin_id' => $penjamin->id, 'selisih' => $data['selisih'] ?? 0, 'user_id' => auth()->id()]);
            Akuntansi::pelunasanPiutang($p->load('penjamin'));
        });

        return back()->with('success', "Pelunasan klaim {$penjamin->nama} dicatat.");
    }
}
