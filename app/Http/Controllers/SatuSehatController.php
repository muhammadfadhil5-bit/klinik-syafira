<?php

namespace App\Http\Controllers;

use App\Models\Bed;
use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\RawatInap;
use App\Models\Ruang;
use App\Models\SatuSehatLog;
use App\Models\Tindakan;
use App\Models\Vaksin;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatRawatInap;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\Request;

class SatuSehatController extends Controller
{
    public function __construct(private SatuSehatService $ss) {}

    public function index(Request $request)
    {
        $tanggal = $request->date('tanggal') ?? today();
        $base = Kunjungan::whereDate('tanggal', $tanggal)->whereNotNull('ss_status');

        $statusFilter = $request->query('status');
        $kunjungans = (clone $base)->with(['pasien', 'poli', 'dokter'])
            ->when($statusFilter, fn ($q, $s) => $q->where('ss_status', $s))
            ->orderBy('id')->get();
        $ringkas = (clone $base)->selectRaw('ss_status, COUNT(*) n')->groupBy('ss_status')->pluck('n', 'ss_status');
        $logs = SatuSehatLog::with(['kunjungan.pasien', 'rawatInap.pasien'])->latest('id')->limit(30)->get();

        // Episode rawat inap: aktif, masuk/keluar pada tanggal terpilih, atau belum/gagal/sebagian
        $ranapAktif = Outlet::aktif()->rawat_inap;
        $ranapBase = $ranapAktif
            ? RawatInap::where('status', '!=', 'batal')
                ->where(fn ($q) => $q->where('status', 'dirawat')
                    ->orWhereDate('masuk_at', $tanggal)
                    ->orWhereDate('keluar_at', $tanggal)
                    ->orWhereNull('ss_status')
                    ->orWhereIn('ss_status', ['belum', 'gagal', 'sebagian']))
            : null;
        $ranaps = $ranapBase
            ? (clone $ranapBase)->with(['pasien', 'dokter', 'bed.ruang'])
                ->when($statusFilter === 'belum', fn ($q) => $q->where(fn ($w) => $w->whereNull('ss_status')->orWhere('ss_status', 'belum')))
                ->when($statusFilter && $statusFilter !== 'belum', fn ($q) => $q->where('ss_status', $statusFilter))
                ->orderByDesc('masuk_at')->limit(100)->get()
            : collect();
        $ringkasRanap = $ranapBase
            ? (clone $ranapBase)->selectRaw("COALESCE(ss_status, 'belum') as st, COUNT(*) n")->groupBy('st')->pluck('n', 'st')
            : collect();

        $kesiapan = [
            'pasien_tanpa_nik' => Pasien::whereNull('nik')->count(),
            'dokter_tanpa_nik' => Dokter::where('is_active', true)->whereNull('nik')->count(),
            'poli_tanpa_lokasi' => Poli::where('is_active', true)->whereNull('ss_location_id')->count(),
            'ruang_tanpa_lokasi' => $ranapAktif ? Ruang::where('is_active', true)->whereNull('ss_location_id')->count() : 0,
            'bed_tanpa_lokasi' => $ranapAktif ? Bed::whereNull('ss_location_id')->whereHas('ruang', fn ($q) => $q->where('is_active', true))->count() : 0,
            'tindakan_tanpa_icd9' => Tindakan::where('is_active', true)->whereNull('icd9_kode')->count(),
            'vaksin_tanpa_kfa' => Vaksin::where('is_active', true)->whereNull('kfa_kode')->count(),
            'obat_tanpa_kfa' => Obat::where('is_active', true)->whereNull('kfa_kode')->count(),
        ];

        return view('satusehat.index', compact('kunjungans', 'ringkas', 'ringkasRanap', 'logs', 'tanggal', 'kesiapan', 'ranaps') + ['client' => $this->ss->client()]);
    }

    public function kirim(Kunjungan $kunjungan)
    {
        abort_if($kunjungan->ss_status === null, 404);
        try {
            $this->ss->kirimKunjungan($kunjungan);
        } catch (SatuSehatException $e) {
            return back()->with('error', 'SATUSEHAT: '.$e->getMessage());
        }

        return back()->with('success', "Kunjungan {$kunjungan->pasien->nama} terkirim ke SATUSEHAT.");
    }

    public function kirimSemua(Request $request)
    {
        $tanggal = $request->date('tanggal') ?? today();
        $ok = $gagal = 0;
        Kunjungan::whereDate('tanggal', $tanggal)->whereIn('ss_status', ['belum', 'sebagian', 'gagal'])->orderBy('id')->limit(100)->get()
            ->each(function ($k) use (&$ok, &$gagal) {
                try {
                    $this->ss->kirimKunjungan($k);
                    $ok++;
                } catch (SatuSehatException) {
                    $gagal++;
                }
            });
        if (Outlet::aktif()->rawat_inap) {
            $ss = app(SatuSehatRawatInap::class);
            RawatInap::where('status', '!=', 'batal')
                ->where(fn ($q) => $q->whereNull('ss_status')->orWhereIn('ss_status', ['belum', 'berjalan', 'sebagian', 'gagal']))
                ->orderBy('id')->limit(50)->get()
                ->each(function ($ri) use ($ss, &$ok, &$gagal) {
                    try {
                        $ss->kirim($ri);
                        $ok++;
                    } catch (SatuSehatException) {
                        $gagal++;
                    }
                });
        }

        return back()->with($gagal ? 'error' : 'success', "Kirim SATUSEHAT: $ok berhasil, $gagal gagal.");
    }

    public function log(SatuSehatLog $log)
    {
        return response()->json($log->only(['id', 'mode', 'method', 'endpoint', 'request', 'http_status', 'message', 'response', 'duration_ms', 'created_at']));
    }

    /** Pemetaan: Location per poli & ruang/bed rawat inap, NIK & IHS dokter. */
    public function referensi()
    {
        return view('satusehat.referensi', [
            'polis' => Poli::orderBy('nama')->get(),
            'dokters' => Dokter::with('poli')->orderBy('nama')->get(),
            'ruangs' => Outlet::aktif()->rawat_inap ? Ruang::with('beds')->orderBy('kode')->get() : collect(),
            'client' => $this->ss->client(),
        ]);
    }

    public function simpanReferensi(Request $request)
    {
        $data = $request->validate([
            'lokasi' => 'array', 'lokasi.*' => 'nullable|string|max:64',
            'lokasi_ruang' => 'array', 'lokasi_ruang.*' => 'nullable|string|max:64',
            'lokasi_bed' => 'array', 'lokasi_bed.*' => 'nullable|string|max:64',
            'nik' => 'array', 'nik.*' => 'nullable|digits:16',
            'ihs' => 'array', 'ihs.*' => 'nullable|string|max:20',
        ], [], ['nik.*' => 'NIK dokter']);
        foreach ($data['lokasi'] ?? [] as $id => $v) {
            Poli::whereKey($id)->update(['ss_location_id' => $v ?: null]);
        }
        foreach ($data['lokasi_ruang'] ?? [] as $id => $v) {
            Ruang::whereKey($id)->update(['ss_location_id' => $v ?: null]);
        }
        foreach ($data['lokasi_bed'] ?? [] as $id => $v) {
            Bed::whereKey($id)->update(['ss_location_id' => $v ?: null]);
        }
        foreach ($data['nik'] ?? [] as $id => $v) {
            $d = Dokter::find($id);
            if (! $d) {
                continue;
            }
            $ihs = $data['ihs'][$id] ?? null;
            // NIK berubah tanpa IHS baru → IHS lama tidak berlaku lagi
            if ($v !== $d->nik && $ihs === $d->ihs_number) {
                $ihs = null;
            }
            $d->update(['nik' => $v ?: null, 'ihs_number' => $ihs ?: null]);
        }

        return back()->with('success', 'Pemetaan SATUSEHAT disimpan.');
    }

    /** Ambil IHS dokter / buat Location poli & ruang/bed rawat inap langsung dari halaman pemetaan. */
    public function sinkronReferensi(Request $request)
    {
        $ok = [];
        $err = [];
        foreach (Dokter::where('is_active', true)->whereNotNull('nik')->whereNull('ihs_number')->get() as $d) {
            try {
                $this->ss->ihsPraktisi($d);
                $ok[] = $d->nama;
            } catch (SatuSehatException $e) {
                $err[] = $e->getMessage();
            }
        }
        foreach (Poli::where('is_active', true)->whereNull('ss_location_id')->get() as $p) {
            try {
                $this->ss->lokasi($p);
                $ok[] = $p->nama;
            } catch (SatuSehatException $e) {
                $err[] = $e->getMessage();
            }
        }
        if (Outlet::aktif()->rawat_inap) {
            $ri = app(SatuSehatRawatInap::class);
            foreach (Ruang::where('is_active', true)->whereNull('ss_location_id')->get() as $r) {
                try {
                    $ri->lokasiRuang($r);
                    $ok[] = 'ruang '.$r->nama;
                } catch (SatuSehatException $e) {
                    $err[] = $e->getMessage();
                }
            }
            foreach (Bed::with('ruang')->whereNull('ss_location_id')->whereHas('ruang', fn ($q) => $q->where('is_active', true))->get() as $b) {
                try {
                    $ri->lokasiBed($b);
                    $ok[] = 'bed '.$b->kode;
                } catch (SatuSehatException $e) {
                    $err[] = $e->getMessage();
                }
            }
        }
        if ($err) {
            return back()->with('error', implode(' ', array_slice($err, 0, 3)));
        }

        return back()->with('success', $ok ? 'Berhasil: '.implode(', ', $ok).'.' : 'Semua sudah terpetakan.');
    }

    /** Cek IHS pasien (dipakai di halaman pasien). */
    public function cekPasien(Pasien $pasien)
    {
        try {
            $this->ss->ihsPasien($pasien);
        } catch (SatuSehatException $e) {
            return back()->with('error', 'SATUSEHAT: '.$e->getMessage());
        }

        return back()->with('success', "IHS Number {$pasien->nama}: {$pasien->ihs_number}");
    }
}
