<?php

namespace App\Http\Controllers\Erp;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Services\Erp\Akuntansi;
use App\Services\Erp\LaporanKeuangan;
use Illuminate\Http\Request;

class KeuanganController extends ErpController
{
    public function jurnal(Request $request)
    {
        [$ids, $label] = $this->lingkup($request);
        [$dari, $sampai] = $this->periode($request);
        $jurnals = Jurnal::semuaOutlet()->whereIn('outlet_id', $ids)->with(['details.akun', 'outlet', 'user'])
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->when($request->sumber, fn ($q, $s) => $q->where('sumber', $s))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('keterangan', 'like', "%$s%")->orWhere('no_jurnal', 'like', "%$s%")))
            ->latest('tanggal')->latest('id')->paginate(25)->withQueryString();

        return view('erp.keuangan.jurnal', compact('jurnals', 'label', 'dari', 'sampai') + ['akuns' => Akun::active()->orderBy('kode')->get()]);
    }

    public function simpanJurnal(Request $request)
    {
        $data = $request->validate([
            'tanggal' => 'required|date|before_or_equal:today',
            'keterangan' => 'required|string|max:250',
            'baris' => 'required|array|min:2',
            'baris.*.akun_id' => 'required|exists:akuns,id',
            'baris.*.debit' => 'nullable|numeric|min:0',
            'baris.*.kredit' => 'nullable|numeric|min:0',
        ], [], ['baris' => 'baris jurnal']);

        $baris = collect($data['baris'])->map(fn ($b) => [(int) $b['akun_id'], (float) ($b['debit'] ?? 0), (float) ($b['kredit'] ?? 0)])
            ->filter(fn ($b) => $b[1] > 0 || $b[2] > 0)->values()->all();
        if (count($baris) < 2) {
            return back()->withInput()->withErrors(['baris' => 'Isi minimal dua baris dengan nominal.']);
        }

        Akuntansi::catat($data['tanggal'], $data['keterangan'], 'manual', $baris);

        return back()->with('success', 'Jurnal manual dicatat.');
    }

    public function bukuBesar(Request $request)
    {
        [$ids, $label] = $this->lingkup($request);
        [$dari, $sampai] = $this->periode($request);
        $akuns = Akun::orderBy('kode')->get();
        $akunId = (int) ($request->akun_id ?: Akun::where('kode_sistem', 'kas')->value('id'));
        $bb = (new LaporanKeuangan($ids))->bukuBesar($akunId, $dari->toDateString(), $sampai->toDateString());

        return view('erp.keuangan.buku-besar', compact('akuns', 'bb', 'label', 'dari', 'sampai'));
    }

    public function labaRugi(Request $request)
    {
        [$ids, $label] = $this->lingkup($request);
        [$dari, $sampai] = $this->periode($request);
        $lr = (new LaporanKeuangan($ids))->labaRugi($dari->toDateString(), $sampai->toDateString());

        return view('erp.keuangan.laba-rugi', compact('lr', 'label', 'dari', 'sampai'));
    }

    public function neraca(Request $request)
    {
        [$ids, $label] = $this->lingkup($request);
        $per = $request->date('per') ?? today();
        $nr = (new LaporanKeuangan($ids))->neraca($per->toDateString());

        return view('erp.keuangan.neraca', compact('nr', 'label', 'per'));
    }

    public function arusKas(Request $request)
    {
        [$ids, $label] = $this->lingkup($request);
        [$dari, $sampai] = $this->periode($request);
        $ak = (new LaporanKeuangan($ids))->arusKas($dari->toDateString(), $sampai->toDateString());

        return view('erp.keuangan.arus-kas', compact('ak', 'label', 'dari', 'sampai'));
    }
}
