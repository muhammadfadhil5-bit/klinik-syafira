<?php

namespace App\Http\Controllers;

use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\RmeAkses;
use App\Services\ArsipLama;
use Illuminate\Http\Request;

class RekamMedisController extends Controller
{
    /** Pencarian pasien untuk membuka rekam medis. */
    public function index(Request $request)
    {
        $pasiens = Pasien::with('penjamin')
            ->withCount(['kunjungans as jumlah_kunjungan' => fn ($q) => $q->hadir()])
            ->withMax(['kunjungans as kunjungan_terakhir' => fn ($q) => $q->hadir()], 'tanggal')
            ->when($request->q, fn ($q, $s) => $q->cari($s))
            ->orderByDesc('kunjungan_terakhir')->paginate(20)->withQueryString();

        return view('rekam-medis.index', compact('pasiens'));
    }

    /** Rekam medis elektronik pasien: ringkasan klinis + seluruh episode kunjungan. */
    public function pasien(Request $request, Pasien $pasien, ArsipLama $lama)
    {
        if ($pasien->no_rm_lama && $request->tab === 'arsip') {
            RmeAkses::catat($pasien->id, 'lihat_arsip');
            $arsip = $lama->riwayat($pasien);
            $nomorGanda = $lama->nomorGanda($pasien);
        }
        $tabArsip = isset($nomorGanda);
        $data = $this->kumpulkan($pasien);
        RmeAkses::catat($pasien->id, 'lihat');
        $akses = auth()->user()->hasRole('admin') ? $pasien->rmeAkses()->with('user', 'kunjungan')->limit(30)->get() : collect();

        return view('rekam-medis.pasien', $data + compact('akses', 'tabArsip') + ['arsip' => $arsip ?? null, 'nomorGanda' => $nomorGanda ?? false]);
    }

    /** Resume medis pasien (ringkasan seluruh riwayat) — versi cetak. */
    public function resume(Pasien $pasien)
    {
        $data = $this->kumpulkan($pasien);
        RmeAkses::catat($pasien->id, 'cetak');

        return view('rekam-medis.resume', $data + ['klinik' => $this->klinik()]);
    }

    /** Resume medis satu kunjungan (rawat jalan) — versi cetak. */
    public function show(Kunjungan $kunjungan)
    {
        abort_if($kunjungan->status === 'batal', 404);
        $kunjungan->load(['pasien.penjamin', 'poli', 'dokter', 'penjamin', 'pemeriksaan.finalOleh', 'pemeriksaan.addendums.user',
            'diagnosas.icd10', 'tindakans.tindakan', 'resep.items.obat', 'odontogram', 'rujukan', 'imunisasis.vaksin', 'asesmenAwal.petugas',
            'orderPenunjangs' => fn ($q) => $q->where('status', '!=', 'batal')->with(['items.tindakan', 'validator'])]);
        RmeAkses::catat($kunjungan->pasien_id, 'cetak', $kunjungan->id);

        return view('pemeriksaan.show', ['kunjungan' => $kunjungan, 'klinik' => $this->klinik()]);
    }

    public function addendum(Request $request, Kunjungan $kunjungan)
    {
        $pm = $kunjungan->pemeriksaan;
        abort_unless($pm?->isFinal(), 422, 'Addendum hanya untuk rekam medis yang sudah difinalisasi.');

        $data = $request->validate([
            'isi' => 'required|string|max:3000',
            'alasan' => 'required|string|max:255',
        ], [], ['isi' => 'isi addendum', 'alasan' => 'alasan koreksi']);

        $pm->addendums()->create($data + ['user_id' => auth()->id()]);
        RmeAkses::catat($kunjungan->pasien_id, 'addendum', $kunjungan->id);

        return back()->with('success', 'Addendum ditambahkan ke rekam medis.');
    }

    private function kumpulkan(Pasien $pasien): array
    {
        $pasien->load('penjamin');
        $kunjungans = $pasien->kunjungans()->hadir()
            ->with(['poli', 'dokter', 'pemeriksaan.finalOleh', 'pemeriksaan.addendums.user', 'diagnosas.icd10',
                'tindakans.tindakan', 'resep.items.obat', 'odontogram', 'rujukan', 'imunisasis.vaksin'])
            ->get();

        $diperiksa = $kunjungans->filter(fn ($k) => $k->pemeriksaan);

        // Masalah/diagnosa: dikelompokkan per kode ICD, dengan frekuensi dan tanggal terakhir
        $masalah = $kunjungans->flatMap(fn ($k) => $k->diagnosas->map(fn ($d) => ['icd' => $d->icd10, 'tgl' => $k->tanggal]))
            ->groupBy(fn ($x) => $x['icd']->kode)
            ->map(fn ($g) => ['icd' => $g[0]['icd'], 'kali' => $g->count(), 'terakhir' => $g->max('tgl'), 'pertama' => $g->min('tgl')])
            ->sortByDesc('terakhir')->values();

        // Obat yang pernah diresepkan (terbaru dulu)
        $obat = $kunjungans->filter(fn ($k) => $k->resep)
            ->flatMap(fn ($k) => $k->resep->items->map(fn ($i) => ['obat' => $i->obat, 'aturan' => $i->aturan_pakai, 'tgl' => $k->tanggal]))
            ->groupBy(fn ($x) => $x['obat']->id)
            ->map(fn ($g) => ['obat' => $g[0]['obat'], 'aturan' => $g[0]['aturan'], 'kali' => $g->count(), 'terakhir' => $g[0]['tgl']])
            ->values()->take(15);

        // Tren tanda vital (kronologis)
        $vital = $diperiksa->reverse()->values()->map(fn ($k) => [
            'tgl' => $k->tanggal->format('d/m/y'),
            'sistol' => $k->pemeriksaan->sistol, 'diastol' => $k->pemeriksaan->diastol,
            'nadi' => $k->pemeriksaan->nadi, 'bb' => $k->pemeriksaan->berat_badan !== null ? (float) $k->pemeriksaan->berat_badan : null,
            'suhu' => $k->pemeriksaan->suhu !== null ? (float) $k->pemeriksaan->suhu : null,
        ]);

        $terakhir = $diperiksa->first()?->pemeriksaan;

        return compact('pasien', 'kunjungans', 'masalah', 'obat', 'vital', 'terakhir');
    }

    private function klinik(): array
    {
        return Outlet::aktif()->identitas();
    }
}
