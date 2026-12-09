<?php

namespace App\Http\Controllers\Erp;

use App\Models\Dokter;
use App\Models\KunjunganTindakan;
use App\Models\Pegawai;
use App\Models\Pembayaran;
use App\Models\Penggajian;
use App\Models\User;
use App\Services\Erp\Akuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** SDM: data pegawai, jasa medis dokter, dan penggajian bulanan. */
class SdmController extends ErpController
{
    /** Potongan BPJS ditanggung pegawai: Kesehatan 1% + JHT 2% + JP 1% (dari gaji pokok + tunjangan tetap). */
    public const POTONGAN_BPJS = 0.04;

    public function pegawai(Request $request)
    {
        $pegawais = Pegawai::with(['user', 'dokter'])
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('nama', 'like', "%$s%")->orWhere('nip', 'like', "%$s%")->orWhere('jabatan', 'like', "%$s%")))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('is_active')->orderBy('nama')->paginate(25)->withQueryString();
        return view('erp.sdm.pegawai', compact('pegawais'));
    }

    public function formPegawai(?Pegawai $pegawai = null)
    {
        return view('erp.sdm.pegawai-form', [
            'pegawai' => $pegawai ?? new Pegawai(['status' => 'tetap', 'is_active' => true]),
            'users' => User::where('role', '!=', 'admin')->whereHas('outlets', fn ($q) => $q->whereKey(\App\Models\Outlet::aktif()->id))->orderBy('name')->pluck('name', 'id'),
            'dokters' => Dokter::orderBy('nama')->pluck('nama', 'id'),
        ]);
    }

    public function simpanPegawai(Request $request, ?Pegawai $pegawai = null)
    {
        $o = \App\Models\Outlet::aktif()->id;
        $data = $request->validate([
            'nip' => ['nullable', 'string', 'max:30', Rule::unique('pegawais')->where('outlet_id', $o)->ignore($pegawai)],
            'nama' => 'required|string|max:100',
            'jabatan' => 'required|string|max:100',
            'unit' => 'nullable|string|max:100',
            'status' => 'required|in:'.implode(',', array_keys(Pegawai::STATUS)),
            'user_id' => 'nullable|exists:users,id',
            'dokter_id' => ['nullable', Rule::exists('dokters', 'id')->where('outlet_id', $o)],
            'tgl_masuk' => 'nullable|date',
            'gaji_pokok' => 'required|numeric|min:0',
            'tunjangan' => 'required|numeric|min:0',
            'no_str' => 'nullable|string|max:50',
            'str_berlaku' => 'nullable|date',
            'sip_berlaku' => 'nullable|date',
            'npwp' => 'nullable|string|max:30',
            'telepon' => 'nullable|string|max:30',
            'rekening' => 'nullable|string|max:50',
        ], [], ['dokter_id' => 'data dokter', 'str_berlaku' => 'masa berlaku STR', 'sip_berlaku' => 'masa berlaku SIP']);
        $data['is_active'] = $request->boolean('is_active');

        $pegawai ? $pegawai->update($data) : Pegawai::create($data);
        return redirect()->route('erp.sdm.pegawai')->with('success', 'Data pegawai disimpan.');
    }

    /** Rekap jasa medis per dokter: % dari tarif konsultasi & tindakan pada kunjungan yang sudah dibayar. */
    public static function jasaMedis(Carbon $dari, Carbon $sampai): \Illuminate\Support\Collection
    {
        $range = [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()];
        $konsul = Pembayaran::whereBetween('pembayarans.created_at', $range)->join('kunjungans', 'kunjungans.id', '=', 'pembayarans.kunjungan_id')
            ->groupBy('kunjungans.dokter_id')->selectRaw('kunjungans.dokter_id, COUNT(*) jml, SUM(pembayarans.biaya_konsul) konsul')->get()->keyBy('dokter_id');
        $tindakan = KunjunganTindakan::query()->join('kunjungans', 'kunjungans.id', '=', 'kunjungan_tindakans.kunjungan_id')
            ->join('pembayarans', 'pembayarans.kunjungan_id', '=', 'kunjungans.id')
            ->where('kunjungans.outlet_id', \App\Models\Outlet::aktif()->id)->whereBetween('pembayarans.created_at', $range)
            ->groupBy('kunjungans.dokter_id')->selectRaw('kunjungans.dokter_id, SUM(kunjungan_tindakans.subtotal) tindakan')->pluck('tindakan', 'dokter_id');

        return Dokter::orderBy('nama')->get()->map(function ($d) use ($konsul, $tindakan) {
            $d->jml = (int) ($konsul[$d->id]->jml ?? 0);
            $d->omzet_konsul = (float) ($konsul[$d->id]->konsul ?? 0);
            $d->omzet_tindakan = (float) ($tindakan[$d->id] ?? 0);
            $d->jasa = round($d->omzet_konsul * (float) $d->jasa_konsul_persen / 100 + $d->omzet_tindakan * (float) $d->jasa_tindakan_persen / 100, 2);
            return $d;
        })->filter(fn ($d) => $d->jml > 0 || $d->omzet_tindakan > 0)->values();
    }

    public function jasaMedisIndex(Request $request)
    {
        [$dari, $sampai] = $this->periode($request);
        return view('erp.sdm.jasa-medis', ['rows' => self::jasaMedis($dari, $sampai), 'dari' => $dari, 'sampai' => $sampai]);
    }

    public function penggajian()
    {
        return view('erp.sdm.penggajian', ['penggajians' => Penggajian::withCount('items')->latest('periode')->get()]);
    }

    /** Hitung draft penggajian satu periode (gaji + jasa medis − BPJS − PPh 21 TER sederhana). */
    public function hitungGaji(Request $request)
    {
        $data = $request->validate(['periode' => ['required', 'date_format:Y-m', Rule::unique('penggajians')->where('outlet_id', \App\Models\Outlet::aktif()->id)]],
            ['periode.unique' => 'Penggajian periode ini sudah ada.']);
        $g = self::buatDraft($data['periode']);
        return redirect()->route('erp.sdm.penggajian.show', $g)->with('success', 'Draft penggajian dihitung. Periksa lalu bayarkan.');
    }

    public static function buatDraft(string $periode): Penggajian
    {
        $awal = Carbon::createFromFormat('Y-m-d', $periode.'-01')->startOfMonth();
        $jasa = self::jasaMedis($awal, $awal->copy()->endOfMonth())->pluck('jasa', 'id');

        return DB::transaction(function () use ($periode, $jasa) {
            $g = Penggajian::create(['periode' => $periode, 'user_id' => auth()->id()]);
            foreach (Pegawai::active()->get() as $p) {
                $tetap = $p->status === 'mitra' ? 0 : (float) $p->gaji_pokok + (float) $p->tunjangan;
                $jm = (float) ($p->dokter_id ? ($jasa[$p->dokter_id] ?? 0) : 0);
                if ($tetap + $jm <= 0) continue;
                $bpjs = round($tetap * self::POTONGAN_BPJS, 2);
                $pph = round(self::pph21($tetap + $jm, $p->npwp !== null && $p->npwp !== ''), 2);
                $g->items()->create(['pegawai_id' => $p->id, 'gaji_pokok' => $p->status === 'mitra' ? 0 : $p->gaji_pokok, 'tunjangan' => $p->status === 'mitra' ? 0 : $p->tunjangan,
                    'jasa_medis' => $jm, 'potongan_bpjs' => $bpjs, 'pph21' => $pph, 'netto' => $tetap + $jm - $bpjs - $pph]);
            }
            self::rekap($g);
            return $g;
        });
    }

    /**
     * Estimasi PPh 21 bulanan — tarif efektif sederhana (pendekatan TER). Untuk perhitungan resmi
     * gunakan tabel TER PMK 168/2023 sesuai status PTKP; nilai ini dapat dikoreksi di draft.
     */
    public static function pph21(float $bruto, bool $punyaNpwp = true): float
    {
        $tarif = match (true) {
            $bruto <= 5_400_000 => 0, $bruto <= 7_000_000 => 0.01, $bruto <= 10_050_000 => 0.02,
            $bruto <= 15_100_000 => 0.04, $bruto <= 26_000_000 => 0.08, $bruto <= 52_000_000 => 0.14, default => 0.20,
        };
        return $bruto * $tarif;
    }

    private static function rekap(Penggajian $g): void
    {
        $i = $g->items()->get();
        $g->update(['total_bruto' => $i->sum(fn ($x) => $x->bruto()), 'total_potongan' => $i->sum(fn ($x) => (float) $x->potongan_bpjs + (float) $x->pph21), 'total_netto' => $i->sum('netto')]);
    }

    public function showGaji(Penggajian $penggajian)
    {
        $penggajian->load('items.pegawai');
        return view('erp.sdm.penggajian-show', ['g' => $penggajian]);
    }

    public function koreksiGaji(Request $request, Penggajian $penggajian)
    {
        abort_unless($penggajian->status === 'draft', 422, 'Penggajian sudah dibayar.');
        $data = $request->validate(['items' => 'array', 'items.*.jasa_medis' => 'required|numeric|min:0', 'items.*.pph21' => 'required|numeric|min:0']);
        DB::transaction(function () use ($penggajian, $data) {
            foreach ($penggajian->items as $item) {
                if (! isset($data['items'][$item->id])) continue;
                $item->fill($data['items'][$item->id]);
                $item->netto = $item->bruto() - (float) $item->potongan_bpjs - (float) $item->pph21;
                $item->save();
            }
            self::rekap($penggajian);
        });
        return back()->with('success', 'Draft penggajian diperbarui.');
    }

    public function bayarGaji(Request $request, Penggajian $penggajian)
    {
        abort_unless($penggajian->status === 'draft', 422, 'Penggajian sudah dibayar.');
        $data = $request->validate(['tanggal_bayar' => 'required|date|before_or_equal:today', 'akun' => 'required|in:kas,bank']);
        DB::transaction(function () use ($penggajian, $data) {
            $penggajian->update($data + ['status' => 'dibayar']);
            Akuntansi::penggajian($penggajian->load('items'));
        });
        return back()->with('success', 'Gaji dibayarkan dan dijurnal.');
    }

    public function hapusGaji(Penggajian $penggajian)
    {
        abort_unless($penggajian->status === 'draft', 422, 'Penggajian yang sudah dibayar tidak dapat dihapus.');
        $penggajian->delete();
        return redirect()->route('erp.sdm.penggajian')->with('success', 'Draft penggajian dihapus.');
    }
}
