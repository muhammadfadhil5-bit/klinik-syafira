<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Models\BpjsLog;
use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Outlet;
use App\Models\Poli;
use App\Services\Bpjs\AntreanFktpService;
use App\Services\Bpjs\BpjsService;
use App\Services\Bpjs\PcareException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BpjsController extends Controller
{
    public function __construct(private BpjsService $bpjs) {}

    /** Cek kepesertaan (JSON) — dipakai form pasien & pendaftaran. */
    public function riwayat(Pasien $pasien): JsonResponse
    {
        Audit::catat('bpjs', 'tarik_riwayat', ['objek_tipe' => Pasien::class, 'objek_id' => $pasien->id,
            'keterangan' => "Tarik riwayat PCare {$pasien->nama} ({$pasien->no_rm})"]);
        try {
            return response()->json(['riwayat' => $this->bpjs->riwayatKunjungan($pasien), 'simulasi' => $this->bpjs->client()->simulasi()]);
        } catch (PcareException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function cekPeserta(Request $request)
    {
        $data = $request->validate([
            'pasien_id' => 'nullable|integer|exists:pasiens,id',
            'nomor' => 'required_without:pasien_id|string|max:20',
            'jenis' => 'required_without:pasien_id|in:kartu,nik',
        ]);
        $pasien = isset($data['pasien_id']) ? Pasien::findOrFail($data['pasien_id']) : null;
        $kartu = $pasien?->kartuBpjs();
        if ($pasien) {
            if (! $kartu && blank($pasien->nik)) {
                return response()->json(['ditemukan' => false, 'error' => 'Pasien belum punya NIK atau nomor kartu BPJS.'], 422);
            }
            $data = ['nomor' => $kartu ?: $pasien->nik, 'jenis' => $kartu ? 'kartu' : 'nik'];
        }

        try {
            $hasil = $this->bpjs->cekPeserta($data['nomor'], $data['jenis']);
            // Data mode simulasi adalah karangan: jangan pernah disimpan ke pasien.
            if ($pasien && ! $kartu && $hasil['ditemukan'] && ! $this->bpjs->client()->simulasi() && preg_match('/^\d{13}$/', (string) $hasil['noKartu'])) {
                $pasien->simpanKartuBpjs($hasil['noKartu']);
            }

            return response()->json($hasil);
        } catch (PcareException $e) {
            return response()->json(['ditemukan' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** Referensi rujukan untuk form pemeriksaan (JSON). */
    public function refRujukan(Request $request, string $jenis)
    {
        try {
            return response()->json($this->bpjs->refRujukan($jenis, $request->kode));
        } catch (PcareException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /** Daftar faskes rujukan lanjut yang tersedia (JSON). */
    public function faskesRujukan(Request $request, Kunjungan $kunjungan)
    {
        $p = $request->validate([
            'jenis' => 'required|in:spesialis,khusus', 'tgl' => 'required|date',
            'kd_subspesialis' => 'nullable|string|max:10', 'kd_sarana' => 'nullable|string|max:10', 'kd_khusus' => 'nullable|string|max:10',
        ]);
        if ($p['jenis'] === 'spesialis' && empty($p['kd_subspesialis'])) {
            return response()->json(['error' => 'Pilih sub-spesialis terlebih dahulu.'], 422);
        }
        if ($p['jenis'] === 'khusus' && empty($p['kd_khusus'])) {
            return response()->json(['error' => 'Pilih jenis rujukan khusus terlebih dahulu.'], 422);
        }

        try {
            return response()->json($this->bpjs->cariFaskesRujukan($p + ['no_kartu' => (string) $kunjungan->pasien->kartuBpjs()]));
        } catch (PcareException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /** Monitoring: kunjungan BPJS per tanggal + status sinkronisasi + log. */
    public function index(Request $request)
    {
        $tanggal = $request->date('tanggal') ?? today();
        $kunjungans = Kunjungan::with(['pasien', 'poli', 'dokter'])
            ->whereDate('tanggal', $tanggal)->whereNotNull('bpjs_status')
            ->when($request->status, fn ($q, $s) => $q->where('bpjs_status', $s))
            ->orderBy('id')->get();

        $ringkas = Kunjungan::whereDate('tanggal', $tanggal)->whereNotNull('bpjs_status')
            ->selectRaw('bpjs_status, COUNT(*) n')->groupBy('bpjs_status')->pluck('n', 'bpjs_status');

        $logs = BpjsLog::with('kunjungan.pasien')->latest('id')->limit(30)->get();

        return view('bpjs.index', [
            'kunjungans' => $kunjungans, 'ringkas' => $ringkas, 'logs' => $logs, 'tanggal' => $tanggal,
            'client' => $this->bpjs->client(),
        ]);
    }

    public function sinkron(Kunjungan $kunjungan)
    {
        abort_if($kunjungan->bpjs_status === null, 404);
        try {
            match (true) {
                $kunjungan->status === 'batal' => $this->bpjs->hapusPendaftaran($kunjungan),
                in_array($kunjungan->status, ['kasir', 'farmasi', 'selesai']) => $this->bpjs->kirimKunjungan($kunjungan),
                default => $this->bpjs->daftarkan($kunjungan),
            };
        } catch (PcareException $e) {
            return back()->with('error', 'BPJS: '.$e->getMessage());
        }

        return back()->with('success', "Sinkronisasi BPJS {$kunjungan->pasien->nama} berhasil ({$kunjungan->fresh()->bpjs_status}).");
    }

    public function sinkronSemua(Request $request)
    {
        $tanggal = $request->date('tanggal') ?? today();
        // Booking yang belum check-in dilewati: pasiennya belum datang, jangan didaftarkan ke PCare dulu
        $gagal = Kunjungan::whereDate('tanggal', $tanggal)->where('status', '!=', 'booking')->whereIn('bpjs_status', ['belum', 'gagal_daftar', 'gagal_kirim'])->get();
        $ok = 0;
        $err = 0;
        foreach ($gagal as $k) {
            try {
                in_array($k->status, ['kasir', 'farmasi', 'selesai']) ? $this->bpjs->kirimKunjungan($k) : $this->bpjs->daftarkan($k);
                $ok++;
            } catch (PcareException) {
                $err++;
            }
        }

        return back()->with($err ? 'error' : 'success', "Sinkronisasi ulang: $ok berhasil, $err gagal.");
    }

    /** Antrean Online (Mobile JKN): booking masuk, pelaporan antrean loket, info WS. */
    public function antreanOnline(Request $request)
    {
        $dari = $request->date('tanggal') ?? today();
        $kunjungans = Kunjungan::with(['pasien', 'poli', 'dokter'])
            ->whereDate('tanggal', $dari)->where(fn ($q) => $q->where('sumber', 'mobile_jkn')->orWhereNotNull('bpjs_antrean'))
            ->orderBy('poli_id')->orderBy('no_antrian')->get();

        $mendatang = Kunjungan::with(['poli'])->where('sumber', 'mobile_jkn')->whereDate('tanggal', '>', today())
            ->where('status', '!=', 'batal')->selectRaw('tanggal, poli_id, COUNT(*) n')->groupBy('tanggal', 'poli_id')->orderBy('tanggal')->get();

        return view('bpjs.antrean', [
            'kunjungans' => $kunjungans, 'mendatang' => $mendatang, 'tanggal' => $dari,
            'wsUrl' => rtrim(config('app.url'), '/').'/api/jkn',
            'wsSiap' => filled(($c = Outlet::aktif()->konfigurasi('bpjs'))['jkn_username'] ?? null) && filled($c['jkn_password'] ?? null),
            'dokters' => Dokter::with('poli')->active()->orderBy('poli_id')->get(),
            'client' => $this->bpjs->client(),
        ]);
    }

    public function kirimAntrean(Kunjungan $kunjungan, AntreanFktpService $antrean)
    {
        abort_if($kunjungan->bpjs_antrean === null, 404);
        try {
            $antrean->tambah($kunjungan);
        } catch (PcareException $e) {
            return back()->with('error', 'Antrean BPJS: '.$e->getMessage());
        }

        return back()->with('success', 'Antrean '.$kunjungan->load('poli')->kode_antrian.' berhasil dilaporkan ke BPJS.');
    }

    public function log(BpjsLog $log)
    {
        return response()->json($log->only(['id', 'mode', 'method', 'endpoint', 'request', 'http_status', 'meta_code', 'message', 'response', 'duration_ms', 'created_at']));
    }

    /** Pemetaan kode poli/dokter lokal ke referensi BPJS. */
    public function referensi()
    {
        $err = null;
        try {
            $refPoli = $this->bpjs->referensi('poli');
            $refDokter = $this->bpjs->referensi('dokter');
        } catch (PcareException $e) {
            [$refPoli, $refDokter, $err] = [[], [], $e->getMessage()];
        }

        return view('bpjs.referensi', [
            'polis' => Poli::orderBy('nama')->get(), 'dokters' => Dokter::with('poli')->orderBy('nama')->get(),
            'refPoli' => $refPoli, 'refDokter' => $refDokter, 'err' => $err, 'client' => $this->bpjs->client(),
        ]);
    }

    public function simpanReferensi(Request $request)
    {
        $data = $request->validate(['poli' => 'array', 'poli.*' => 'nullable|string|max:5', 'dokter' => 'array', 'dokter.*' => 'nullable|string|max:20']);
        foreach ($data['poli'] ?? [] as $id => $kd) {
            Poli::whereKey($id)->update(['kd_poli_bpjs' => $kd ?: null]);
        }
        foreach ($data['dokter'] ?? [] as $id => $kd) {
            Dokter::whereKey($id)->update(['kd_dokter_bpjs' => $kd ?: null]);
        }

        return back()->with('success', 'Pemetaan kode BPJS disimpan.');
    }
}
