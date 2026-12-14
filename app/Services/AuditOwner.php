<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Pembayaran;
use App\Models\RevisiTransaksi;
use App\Models\RmeAddendum;
use App\Models\RmeAkses;
use App\Models\StokOpnameItem;
use App\Models\Tindakan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Analisis audit untuk owner (lintas outlet, read-only):
 *  - pengecualian transaksi berisiko kecurangan,
 *  - kepatuhan rekam medis per dokter,
 *  - ringkasan & skor risiko per outlet dan per petugas.
 */
class AuditOwner
{
    /** Ambang default pengecualian. */
    public const DISKON_PERSEN = 20;

    /** @param  array<int, int>  $outletIds */
    public function __construct(private Carbon $dari, private Carbon $sampai, private array $outletIds) {}

    /** @return array{0: Carbon, 1: Carbon} */
    private function rentang(): array
    {
        return [$this->dari->copy()->startOfDay(), $this->sampai->copy()->endOfDay()];
    }

    /**
     * Daftar pengecualian transaksi. Setiap baris: jenis, bobot risiko (1–3), tanggal, outlet, petugas, uraian, nilai, tautan.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function pengecualian(): Collection
    {
        $r = $this->rentang();
        $hasil = collect();
        $outlets = Outlet::whereIn('id', $this->outletIds)->get()->keyBy('id');

        $bayar = Pembayaran::withoutGlobalScopes()->with(['kunjungan' => fn ($q) => $q->withoutGlobalScopes()->with(['pasien' => fn ($p) => $p->withoutGlobalScopes(), 'dokter' => fn ($d) => $d->withoutGlobalScopes()])])
            ->whereIn('outlet_id', $this->outletIds)->whereBetween('created_at', $r)->get();
        $kasir = User::whereIn('id', $bayar->pluck('kasir_id')->filter())->pluck('name', 'id');

        foreach ($bayar as $p) {
            $sub = (float) $p->total + (float) $p->diskon;
            $dasar = ['tanggal' => $p->created_at, 'outlet' => $outlets[$p->outlet_id]?->kode, 'petugas' => $kasir[$p->kasir_id] ?? '—', 'petugas_id' => $p->kasir_id,
                'referensi' => $p->no_invoice.' · '.($p->kunjungan?->pasien?->nama ?? '-')];
            if ($sub > 0 && (float) $p->diskon / $sub * 100 >= self::DISKON_PERSEN) {
                $hasil->push($dasar + ['jenis' => 'Diskon besar', 'bobot' => 3, 'nilai' => (float) $p->diskon,
                    'uraian' => 'Diskon '.round((float) $p->diskon / $sub * 100).'% dari subtotal']);
            }
            $konsulNormal = (float) ($p->kunjungan?->dokter?->tarif_konsul ?? 0);
            if ($konsulNormal > 0 && (float) $p->biaya_konsul < $konsulNormal * 0.5) {
                $hasil->push($dasar + ['jenis' => 'Konsul di bawah tarif', 'bobot' => 2, 'nilai' => $konsulNormal - (float) $p->biaya_konsul,
                    'uraian' => 'Jasa konsul '.rp($p->biaya_konsul).' (tarif '.rp($konsulNormal).')']);
            }
            $jam = $p->created_at->format('H:i');
            $buka = (string) ($outlets[$p->outlet_id]?->setelan('jam_buka') ?? '00:00');
            $tutup = (string) ($outlets[$p->outlet_id]?->setelan('jam_tutup') ?? '23:59');
            if ($jam < $buka || $jam > $tutup) {
                $hasil->push($dasar + ['jenis' => 'Transaksi di luar jam operasional', 'bobot' => 2, 'nilai' => (float) $p->total,
                    'uraian' => "Dibayar pukul $jam (jam operasional {$buka}–{$tutup})"]);
            }
        }

        $revisi = RevisiTransaksi::withoutGlobalScopes()->with('user')->whereIn('outlet_id', $this->outletIds)->whereBetween('created_at', $r)->get();
        foreach ($revisi as $rv) {
            $setelahBayar = str_contains($rv->bagian, 'pembayaran') || (str_contains($rv->bagian, 'tagihan') && isset($rv->sebelum['total']));
            $hasil->push(['jenis' => 'Revisi transaksi', 'bobot' => $setelahBayar ? 3 : 1, 'tanggal' => $rv->created_at, 'outlet' => $outlets[$rv->outlet_id]?->kode,
                'petugas' => $rv->user?->name ?? '—', 'petugas_id' => $rv->user_id, 'referensi' => $rv->bagianLabel(),
                'nilai' => isset($rv->sebelum['total'], $rv->sesudah['total']) ? (float) $rv->sebelum['total'] - (float) $rv->sesudah['total'] : null,
                'uraian' => $rv->alasan]);
        }

        $batal = Kunjungan::withoutGlobalScopes()->with(['pasien' => fn ($p) => $p->withoutGlobalScopes()])->whereIn('outlet_id', $this->outletIds)
            ->where('status', 'batal')->whereBetween('updated_at', $r)->whereNotNull('dipanggil_at')->get();
        foreach ($batal as $k) {
            $hasil->push(['jenis' => 'Kunjungan dibatalkan setelah dipanggil', 'bobot' => 2, 'tanggal' => $k->updated_at, 'outlet' => $outlets[$k->outlet_id]?->kode,
                'petugas' => '—', 'petugas_id' => null, 'referensi' => $k->no_registrasi.' · '.($k->pasien?->nama ?? '-'), 'nilai' => null, 'uraian' => 'Pasien sudah dipanggil lalu dibatalkan']);
        }

        $opname = StokOpnameItem::with(['opname' => fn ($q) => $q->withoutGlobalScopes(), 'obat' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereHas('opname', fn ($q) => $q->withoutGlobalScopes()->whereIn('outlet_id', $this->outletIds)->whereBetween('tanggal', [$this->dari->toDateString(), $this->sampai->toDateString()]))
            ->where('selisih', '<', 0)->get();
        foreach ($opname as $i) {
            $hasil->push(['jenis' => 'Selisih kurang stok opname', 'bobot' => abs((float) $i->nilai_selisih) >= 500000 ? 3 : 1, 'tanggal' => Carbon::parse($i->opname->tanggal),
                'outlet' => $outlets[$i->opname->outlet_id]?->kode, 'petugas' => User::find($i->opname->user_id)?->name ?? '—', 'petugas_id' => $i->opname->user_id,
                'referensi' => $i->opname->no_opname, 'nilai' => abs((float) $i->nilai_selisih), 'uraian' => ($i->obat?->nama ?? 'Obat').": {$i->selisih} unit"]);
        }

        $hapus = AuditLog::whereIn('outlet_id', $this->outletIds)->whereBetween('created_at', $r)->where('kategori', 'data')->where('aksi', 'dihapus')
            ->whereIn('objek_tipe', [Pasien::class, Pembayaran::class, Obat::class, Tindakan::class, User::class])->get();
        foreach ($hapus as $h) {
            $hasil->push(['jenis' => 'Penghapusan data penting', 'bobot' => 3, 'tanggal' => $h->created_at, 'outlet' => $outlets[$h->outlet_id]?->kode,
                'petugas' => $h->user_nama ?? '—', 'petugas_id' => $h->user_id, 'referensi' => $h->objekLabel(), 'nilai' => null, 'uraian' => 'Data dihapus']);
        }

        $gagal = AuditLog::whereBetween('created_at', $r)->where('aksi', 'login_gagal')->get()->groupBy(fn ($l) => $l->ip.'|'.$l->created_at->toDateString());
        foreach ($gagal as $daftar) {
            if ($daftar->count() >= 5) {
                $l = $daftar->first();
                $hasil->push(['jenis' => 'Login gagal berulang', 'bobot' => 2, 'tanggal' => $l->created_at, 'outlet' => '—', 'petugas' => $l->user_nama ?: '—', 'petugas_id' => $l->user_id,
                    'referensi' => 'IP '.$l->ip, 'nilai' => null, 'uraian' => $daftar->count().' kali gagal login dalam sehari']);
            }
        }

        return $hasil->sortByDesc(fn ($x) => [$x['bobot'], $x['tanggal']->timestamp])->values();
    }

    /**
     * Kepatuhan rekam medis per dokter.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function kepatuhanRme(): Collection
    {
        $r = $this->rentang();
        $kunjungans = Kunjungan::withoutGlobalScopes()->with(['dokter' => fn ($q) => $q->withoutGlobalScopes(), 'pemeriksaan', 'asesmenAwal' => fn ($q) => $q->withoutGlobalScopes()])
            ->withCount('diagnosas')->whereIn('outlet_id', $this->outletIds)->whereBetween('tanggal', [$this->dari->toDateString(), $this->sampai->toDateString()])
            ->whereIn('status', ['kasir', 'farmasi', 'selesai'])->get();

        $addendum = RmeAddendum::whereHas('pemeriksaan.kunjungan', fn ($q) => $q->withoutGlobalScopes()->whereIn('outlet_id', $this->outletIds))
            ->whereBetween('created_at', $r)->with('pemeriksaan.kunjungan')->get()
            ->groupBy(fn ($a) => $a->pemeriksaan?->kunjungan?->dokter_id);

        return $kunjungans->groupBy('dokter_id')->map(function (Collection $ks) use ($addendum) {
            $n = $ks->count();
            $pct = fn (callable $f) => $n ? (int) round($ks->filter($f)->count() / $n * 100) : 0;
            $terlambat = $ks->filter(fn ($k) => $k->pemeriksaan && (! $k->pemeriksaan->final_at || $k->pemeriksaan->final_at->diffInHours($k->selesai_periksa_at ?? $k->created_at) > 24))->count();

            return [
                'dokter' => $ks->first()->dokter?->nama ?? '—',
                'kunjungan' => $n,
                'soap' => $pct(fn ($k) => $k->pemeriksaan && filled($k->pemeriksaan->subjektif) && filled($k->pemeriksaan->objektif) && filled($k->pemeriksaan->asesmen) && filled($k->pemeriksaan->plan)),
                'tanda_vital' => $pct(fn ($k) => $k->pemeriksaan && filled($k->pemeriksaan->tekanan_darah) && filled($k->pemeriksaan->nadi) && filled($k->pemeriksaan->suhu)),
                'diagnosa' => $pct(fn ($k) => $k->diagnosas_count > 0),
                'asesmen' => $pct(fn ($k) => ($k->asesmenAwal?->kelengkapan ?? 0) === 100),
                'final' => $pct(fn ($k) => $k->pemeriksaan?->final_at !== null),
                'belum_final_24j' => $terlambat,
                'addendum' => ($addendum[$ks->first()->dokter_id] ?? collect())->count(),
            ];
        })->map(fn ($d) => $d + ['skor' => (int) round(($d['soap'] + $d['tanda_vital'] + $d['diagnosa'] + $d['asesmen'] + $d['final']) / 5)])
            ->sortBy('skor')->values();
    }

    /** @return Collection<int, RmeAkses> Akses RME oleh pengguna di luar dokter/perawat (perlu ditinjau). */
    public function aksesRmeTidakLazim(): Collection
    {
        return RmeAkses::withoutGlobalScopes()->with(['user', 'pasien' => fn ($q) => $q->withoutGlobalScopes()])->whereIn('outlet_id', $this->outletIds)
            ->whereBetween('created_at', $this->rentang())->whereHas('user', fn ($q) => $q->whereNotIn('role', ['dokter', 'perawat']))
            ->latest('id')->limit(100)->get();
    }

    /**
     * Ringkasan per outlet & per petugas dengan skor risiko (jumlah bobot pengecualian).
     *
     * @return array{outlet: Collection, petugas: Collection, total: array<string, int|float>}
     */
    public function ringkasan(?Collection $pengecualian = null): array
    {
        $pengecualian ??= $this->pengecualian();
        $r = $this->rentang();
        $aktivitas = AuditLog::whereIn('outlet_id', $this->outletIds)->whereBetween('created_at', $r)
            ->selectRaw('outlet_id, kategori, COUNT(*) n')->groupBy('outlet_id', 'kategori')->get()->groupBy('outlet_id');

        $outlet = Outlet::whereIn('id', $this->outletIds)->orderBy('kode')->get()->map(fn (Outlet $o) => [
            'kode' => $o->kode, 'nama' => $o->nama,
            'pengecualian' => $pengecualian->where('outlet', $o->kode)->count(),
            'risiko' => $pengecualian->where('outlet', $o->kode)->sum('bobot'),
            'perubahan' => (int) ($aktivitas[$o->id] ?? collect())->where('kategori', 'data')->sum('n'),
            'aksi' => (int) ($aktivitas[$o->id] ?? collect())->where('kategori', 'request')->sum('n'),
            'pendapatan' => (float) Pembayaran::withoutGlobalScopes()->where('outlet_id', $o->id)->whereBetween('created_at', $r)->sum('total'),
        ]);

        $petugas = $pengecualian->whereNotNull('petugas_id')->groupBy('petugas_id')->map(fn ($xs) => [
            'nama' => $xs->first()['petugas'], 'jumlah' => $xs->count(), 'risiko' => $xs->sum('bobot'),
            'jenis' => $xs->countBy('jenis')->sortDesc()->keys()->take(3)->implode(', '),
        ])->sortByDesc('risiko')->values();

        return ['outlet' => $outlet, 'petugas' => $petugas, 'total' => [
            'pengecualian' => $pengecualian->count(),
            'risiko_tinggi' => $pengecualian->where('bobot', 3)->count(),
            'login' => AuditLog::whereBetween('created_at', $r)->where('aksi', 'login')->count(),
            'login_gagal' => AuditLog::whereBetween('created_at', $r)->where('aksi', 'login_gagal')->count(),
        ]];
    }
}
