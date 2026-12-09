<?php

namespace App\Services\Erp;

use App\Models\Akun;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Perhitungan saldo akun dari jurnal, untuk satu outlet atau konsolidasi beberapa outlet. */
class LaporanKeuangan
{
    /** @param int[] $outletIds */
    public function __construct(private array $outletIds) {}

    /** Mutasi debit/kredit per akun dalam rentang tanggal (null = tanpa batas). */
    public function mutasi(?string $dari, ?string $sampai): Collection
    {
        $rows = DB::table('jurnal_details as d')->join('jurnals as j', 'j.id', '=', 'd.jurnal_id')
            ->whereIn('j.outlet_id', $this->outletIds)
            ->when($dari, fn ($q) => $q->where('j.tanggal', '>=', $dari))
            ->when($sampai, fn ($q) => $q->where('j.tanggal', '<=', $sampai))
            ->groupBy('d.akun_id')->selectRaw('d.akun_id, SUM(d.debit) debit, SUM(d.kredit) kredit')->get()->keyBy('akun_id');

        return Akun::orderBy('kode')->get()->map(function (Akun $a) use ($rows) {
            $r = $rows[$a->id] ?? null;
            $a->debit = (float) ($r->debit ?? 0);
            $a->kredit = (float) ($r->kredit ?? 0);
            // Saldo bertanda menurut sisi normal kelompoknya: aset & beban = debit, lainnya = kredit.
            // Akun kontra (akumulasi penyusutan, diskon) otomatis bernilai negatif.
            $a->saldo = in_array($a->tipe, ['aset', 'beban'], true) ? $a->debit - $a->kredit : $a->kredit - $a->debit;
            return $a;
        });
    }

    public function labaRugi(string $dari, string $sampai): array
    {
        $m = $this->mutasi($dari, $sampai);
        $pend = $m->where('tipe', 'pendapatan')->filter(fn ($a) => $a->debit || $a->kredit)->values();
        $beban = $m->where('tipe', 'beban')->filter(fn ($a) => $a->debit || $a->kredit)->values();
        $tp = $pend->sum('saldo');
        $tb = $beban->sum('saldo');
        return ['pendapatan' => $pend, 'beban' => $beban, 'total_pendapatan' => $tp, 'total_beban' => $tb, 'laba' => $tp - $tb];
    }

    public function neraca(string $per): array
    {
        $m = $this->mutasi(null, $per);
        $labaBerjalan = $m->where('tipe', 'pendapatan')->sum('saldo') - $m->where('tipe', 'beban')->sum('saldo');
        $pick = fn ($tipe) => $m->where('tipe', $tipe)->filter(fn ($a) => $a->debit || $a->kredit)->values();
        $aset = $pick('aset');
        $kew = $pick('kewajiban');
        $eku = $pick('ekuitas');
        return ['aset' => $aset, 'kewajiban' => $kew, 'ekuitas' => $eku, 'laba_berjalan' => $labaBerjalan,
            'total_aset' => $aset->sum('saldo'), 'total_pasiva' => $kew->sum('saldo') + $eku->sum('saldo') + $labaBerjalan];
    }

    /** Arus kas (metode langsung sederhana): pergerakan akun kas & bank per sumber transaksi. */
    public function arusKas(string $dari, string $sampai): array
    {
        $kas = [Akun::sistem('kas'), Akun::sistem('bank')];
        $saldo = fn (?string $s, bool $sebelum) => (float) DB::table('jurnal_details as d')->join('jurnals as j', 'j.id', '=', 'd.jurnal_id')
            ->whereIn('j.outlet_id', $this->outletIds)->whereIn('d.akun_id', $kas)
            ->where('j.tanggal', $sebelum ? '<' : '<=', $s)->sum(DB::raw('d.debit - d.kredit'));
        $per = DB::table('jurnal_details as d')->join('jurnals as j', 'j.id', '=', 'd.jurnal_id')
            ->whereIn('j.outlet_id', $this->outletIds)->whereIn('d.akun_id', $kas)->whereBetween('j.tanggal', [$dari, $sampai])
            ->groupBy('j.sumber')->selectRaw('j.sumber, SUM(d.debit) masuk, SUM(d.kredit) keluar')->get();
        return ['awal' => $saldo($dari, true), 'akhir' => $saldo($sampai, false), 'per_sumber' => $per];
    }

    public function bukuBesar(int $akunId, string $dari, string $sampai): array
    {
        $akun = Akun::findOrFail($akunId);
        $base = fn () => DB::table('jurnal_details as d')->join('jurnals as j', 'j.id', '=', 'd.jurnal_id')
            ->whereIn('j.outlet_id', $this->outletIds)->where('d.akun_id', $akunId);
        $awalRow = $base()->where('j.tanggal', '<', $dari)->selectRaw('SUM(d.debit) debit, SUM(d.kredit) kredit')->first();
        $saldo = $akun->saldoDari((float) $awalRow->debit, (float) $awalRow->kredit);
        $awal = $saldo;
        $rows = $base()->join('outlets as o', 'o.id', '=', 'j.outlet_id')->whereBetween('j.tanggal', [$dari, $sampai])
            ->orderBy('j.tanggal')->orderBy('j.id')
            ->get(['j.id as jurnal_id', 'j.tanggal', 'j.no_jurnal', 'j.keterangan', 'j.sumber', 'o.kode as outlet', 'd.debit', 'd.kredit', 'd.keterangan as ket'])
            ->map(function ($r) use (&$saldo, $akun) {
                $saldo += $akun->saldoDari((float) $r->debit, (float) $r->kredit);
                $r->saldo = $saldo;
                return $r;
            });
        return ['akun' => $akun, 'awal' => $awal, 'rows' => $rows, 'akhir' => $saldo];
    }
}
