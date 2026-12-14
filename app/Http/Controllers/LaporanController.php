<?php

namespace App\Http\Controllers;

use App\Models\Kunjungan;
use App\Models\KunjunganDiagnosa;
use App\Models\Outlet;
use App\Models\Pembayaran;
use App\Models\Poli;
use App\Models\ResepItem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LaporanController extends Controller
{
    private function periode(Request $request): array
    {
        $dari = $request->date('dari') ?? today()->startOfMonth();
        $sampai = $request->date('sampai') ?? today();
        if ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [$dari->startOfDay(), $sampai->endOfDay()];
    }

    /** Mode cetak (?cetak=1) memuat seluruh baris periode (maks. 5.000) agar hasil cetak tidak hanya satu halaman. */
    private function barisPerHalaman(Request $request): int
    {
        return $request->boolean('cetak') ? 5000 : 25;
    }

    public function kunjungan(Request $request)
    {
        [$dari, $sampai] = $this->periode($request);
        $rows = $this->kunjunganQuery($request, $dari, $sampai)->paginate($this->barisPerHalaman($request))->withQueryString();

        $base = Kunjungan::whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])->hadir();
        $ringkas = [
            'total' => (clone $base)->count(),
            'baru' => (clone $base)->where('jenis', 'baru')->count(),
            'lama' => (clone $base)->where('jenis', 'lama')->count(),
            'per_poli' => (clone $base)->join('polis', 'polis.id', '=', 'kunjungans.poli_id')
                ->selectRaw('polis.nama, COUNT(*) total')->groupBy('polis.nama')->orderByDesc('total')->get(),
            'per_penjamin' => (clone $base)->join('penjamins', 'penjamins.id', '=', 'kunjungans.penjamin_id')
                ->selectRaw('penjamins.nama, COUNT(*) total')->groupBy('penjamins.nama')->orderByDesc('total')->get(),
        ];

        return view('laporan.kunjungan', compact('rows', 'ringkas', 'dari', 'sampai') + ['polis' => Poli::all()]);
    }

    public function pendapatan(Request $request)
    {
        [$dari, $sampai] = $this->periode($request);
        $rows = $this->pendapatanQuery($dari, $sampai)->paginate($this->barisPerHalaman($request))->withQueryString();

        $sum = Pembayaran::whereBetween('created_at', [$dari, $sampai])->selectRaw('
            COUNT(*) jml, SUM(biaya_konsul) konsul, SUM(biaya_tindakan) tindakan, SUM(biaya_obat) obat,
            SUM(biaya_admin) admin, SUM(diskon) diskon, SUM(total) total, SUM(ditanggung_penjamin) penjamin')->first();

        $harian = Pembayaran::whereBetween('created_at', [$dari, $sampai])
            ->selectRaw('DATE(created_at) d, SUM(total) total')->groupBy('d')->orderBy('d')->get()
            ->map(fn ($r) => ['label' => Carbon::parse($r->d)->translatedFormat('d M'), 'value' => (float) $r->total]);

        $perMetode = Pembayaran::whereBetween('created_at', [$dari, $sampai])
            ->selectRaw('metode, COUNT(*) jml, SUM(total - ditanggung_penjamin) nominal')->groupBy('metode')->get();

        return view('laporan.pendapatan', compact('rows', 'sum', 'harian', 'perMetode', 'dari', 'sampai'));
    }

    public function penyakit(Request $request)
    {
        [$dari, $sampai] = $this->periode($request);
        $rows = $this->penyakitQuery($dari, $sampai)->get();

        return view('laporan.penyakit', compact('rows', 'dari', 'sampai'));
    }

    public function obat(Request $request)
    {
        [$dari, $sampai] = $this->periode($request);
        $rows = $this->obatQuery($dari, $sampai)->get();

        return view('laporan.obat', compact('rows', 'dari', 'sampai'));
    }

    public function csv(Request $request, string $jenis)
    {
        [$dari, $sampai] = $this->periode($request);

        [$header, $rows] = match ($jenis) {
            'kunjungan' => [
                ['Tanggal', 'No. Registrasi', 'No. RM', 'Nama Pasien', 'L/P', 'Poli', 'Dokter', 'Penjamin', 'Jenis', 'Status'],
                $this->kunjunganQuery($request, $dari, $sampai)->get()->map(fn ($k) => [
                    $k->tanggal->format('Y-m-d'), $k->no_registrasi, $k->pasien->no_rm, $k->pasien->nama, $k->pasien->jenis_kelamin,
                    $k->poli->nama, $k->dokter->nama, $k->penjamin->nama, $k->jenis, $k->statusLabel(),
                ]),
            ],
            'pendapatan' => [
                ['Waktu', 'No. Invoice', 'No. RM', 'Pasien', 'Konsul', 'Tindakan', 'Obat', 'Admin', 'Diskon', 'Total', 'Ditanggung', 'Dibayar Pasien', 'Metode'],
                $this->pendapatanQuery($dari, $sampai)->get()->map(fn ($p) => [
                    $p->created_at->format('Y-m-d H:i'), $p->no_invoice, $p->kunjungan->pasien->no_rm, $p->kunjungan->pasien->nama,
                    $p->biaya_konsul, $p->biaya_tindakan, $p->biaya_obat, $p->biaya_admin, $p->diskon, $p->total,
                    $p->ditanggung_penjamin, $p->total - $p->ditanggung_penjamin, $p->metode,
                ]),
            ],
            'penyakit' => [
                ['Kode ICD-10', 'Nama Penyakit', 'Laki-laki', 'Perempuan', 'Total'],
                $this->penyakitQuery($dari, $sampai)->get()->map(fn ($r) => [$r->kode, $r->nama, $r->l, $r->p, $r->total]),
            ],
            'obat' => [
                ['Kode', 'Nama Obat', 'Satuan', 'Jumlah Keluar', 'Nilai Penjualan'],
                $this->obatQuery($dari, $sampai)->get()->map(fn ($r) => [$r->kode, $r->nama, $r->satuan, $r->qty, $r->nilai]),
            ],
            default => abort(404),
        };

        $filename = "laporan-{$jenis}-{$dari->format('Ymd')}-{$sampai->format('Ymd')}.csv";

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';');
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function kunjunganQuery(Request $request, $dari, $sampai)
    {
        return Kunjungan::with(['pasien', 'poli', 'dokter', 'penjamin'])
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->when($request->poli_id, fn ($q, $p) => $q->where('poli_id', $p))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->orderBy('tanggal')->orderBy('id');
    }

    private function pendapatanQuery($dari, $sampai)
    {
        return Pembayaran::with('kunjungan.pasien')->whereBetween('created_at', [$dari, $sampai])->orderBy('created_at');
    }

    private function penyakitQuery($dari, $sampai)
    {
        return KunjunganDiagnosa::query()
            ->join('kunjungans', 'kunjungans.id', '=', 'kunjungan_diagnosas.kunjungan_id')
            ->where('kunjungans.outlet_id', Outlet::aktif()->id)
            ->join('pasiens', 'pasiens.id', '=', 'kunjungans.pasien_id')
            ->join('icd10s', 'icd10s.id', '=', 'kunjungan_diagnosas.icd10_id')
            ->whereBetween('kunjungans.tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->selectRaw("icd10s.kode, icd10s.nama,
                SUM(pasiens.jenis_kelamin = 'L') l, SUM(pasiens.jenis_kelamin = 'P') p, COUNT(*) total")
            ->groupBy('icd10s.kode', 'icd10s.nama')->orderByDesc('total');
    }

    private function obatQuery($dari, $sampai)
    {
        return ResepItem::query()
            ->join('reseps', 'reseps.id', '=', 'resep_items.resep_id')
            ->where('reseps.outlet_id', Outlet::aktif()->id)
            ->join('obats', 'obats.id', '=', 'resep_items.obat_id')
            ->where('reseps.status', 'diserahkan')
            ->whereBetween('reseps.diserahkan_at', [$dari, $sampai])
            ->selectRaw('obats.kode, obats.nama, obats.satuan, SUM(resep_items.qty) qty, SUM(resep_items.subtotal) nilai')
            ->groupBy('obats.kode', 'obats.nama', 'obats.satuan')->orderByDesc('qty');
    }
}
