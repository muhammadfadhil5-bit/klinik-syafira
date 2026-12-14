<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\FisioProgram;
use App\Models\FisioSesi;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Services\Notif;
use App\Services\Tarif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Fisioterapi: program terapi per pasien (asesmen awal, diagnosa & tujuan fisioterapi, modalitas, rencana sesi)
 * dan pencatatan sesi. Satu sesi = satu kunjungan unit fisioterapi: modalitas ditagihkan sebagai tindakan sesuai
 * tarif penjamin, catatan sesi menjadi rekam medis (difinalisasi) dan kunjungan langsung masuk antrean kasir.
 */
class FisioterapiController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->input('tab', 'aktif');
        $program = FisioProgram::with(['pasien', 'dokter', 'fisioterapis', 'sesis'])
            ->when($tab === 'aktif', fn ($q) => $q->where('status', 'aktif'), fn ($q) => $q->where('status', '!=', 'aktif')->where('selesai_at', '>=', now()->subDays(60)))
            ->when($request->q, fn ($q, $s) => $q->whereHas('pasien', fn ($p) => $p->cari($s)))
            ->latest('mulai')->get();

        $sesiHariIni = FisioSesi::whereHas('program')->whereDate('waktu', today())->with(['program.pasien', 'kunjungan'])->latest('waktu')->get();
        $rekap = [
            'aktif' => FisioProgram::where('status', 'aktif')->count(),
            'sesi_hari_ini' => $sesiHariIni->count(),
            'sesi_bulan_ini' => FisioSesi::whereHas('program')->where('waktu', '>=', now()->startOfMonth())->count(),
            'evaluasi' => FisioProgram::where('status', 'aktif')->withCount('sesis')->get()->filter->perluEvaluasi()->count(),
        ];

        return view('fisioterapi.index', compact('program', 'tab', 'rekap', 'sesiHariIni'));
    }

    public function create(Request $request): View
    {
        return view('fisioterapi.program', [
            'program' => new FisioProgram(['rencana_sesi' => 8, 'frekuensi' => '2× / minggu', 'mulai' => today()]),
            'pasien' => $request->filled('pasien_id') ? Pasien::find($request->integer('pasien_id')) : null,
            'dokters' => Dokter::active()->with('poli')->orderBy('nama')->get(),
            'katalog' => $this->katalog(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasiProgram($request, true);
        if (FisioProgram::where('pasien_id', $data['pasien_id'])->where('status', 'aktif')->exists()) {
            throw ValidationException::withMessages(['pasien_id' => 'Pasien masih memiliki program fisioterapi yang berjalan; evaluasi atau selesaikan dulu.']);
        }
        $program = FisioProgram::create($data + ['status' => 'aktif', 'fisioterapis_id' => auth()->user()->hasRole('fisioterapis') ? auth()->id() : null]);

        return redirect()->route('fisioterapi.show', $program)->with('success', 'Program fisioterapi dibuat. Catat sesi pertama saat pasien diterapi.');
    }

    public function show(FisioProgram $program): View
    {
        $program->load(['pasien.penjamin', 'dokter', 'fisioterapis', 'icd10', 'sesis.kunjungan.tindakans.tindakan', 'sesis.kunjungan.pembayaran', 'sesis.fisioterapis']);

        return view('fisioterapi.show', [
            'p' => $program,
            'katalog' => $this->katalog(),
            'penjamins' => Penjamin::active()->orderBy('nama')->get(),
        ]);
    }

    public function edit(FisioProgram $program): View
    {
        abort_unless($program->status === 'aktif', 404);

        return view('fisioterapi.program', [
            'program' => $program, 'pasien' => $program->pasien,
            'dokters' => Dokter::active()->with('poli')->orderBy('nama')->get(), 'katalog' => $this->katalog(),
        ]);
    }

    public function update(Request $request, FisioProgram $program): RedirectResponse
    {
        abort_unless($program->status === 'aktif', 404);
        $program->update($this->validasiProgram($request, false));

        return redirect()->route('fisioterapi.show', $program)->with('success', 'Program fisioterapi diperbarui.');
    }

    /**
     * Catat satu sesi: buat kunjungan unit fisioterapi, tagihkan modalitas, finalisasi catatan sesi sebagai rekam medis
     * dan kirim ke kasir.
     */
    public function sesi(Request $request, FisioProgram $program): RedirectResponse
    {
        if ($program->status !== 'aktif') {
            throw ValidationException::withMessages(['status' => 'Program sudah ditutup; buat program baru.']);
        }
        $data = $request->validate([
            'penjamin_id' => ['required', Rule::exists('penjamins', 'id')->where('is_active', true)],
            'modalitas' => 'required|array|min:1',
            'modalitas.*' => ['integer', Rule::exists('tindakans', 'id')->where('kategori', 'Fisioterapi')->where('is_active', true)],
            'vas_sebelum' => 'nullable|integer|between:0,10',
            'vas_sesudah' => 'nullable|integer|between:0,10',
            'catatan' => 'required|string|max:2000',
        ], ['modalitas.required' => 'Pilih minimal satu modalitas / tindakan yang diberikan.', 'catatan.required' => 'Tuliskan respons pasien & progres sesi ini.'],
            ['vas_sebelum' => 'VAS sebelum', 'vas_sesudah' => 'VAS sesudah']);

        $sesi = DB::transaction(function () use ($program, $data): FisioSesi {
            $p = FisioProgram::with(['pasien', 'icd10'])->whereKey($program->id)->lockForUpdate()->firstOrFail();
            $ke = $p->sesis()->count() + 1;
            $sudahHariIni = FisioSesi::where('fisio_program_id', $p->id)->whereDate('waktu', today())->exists();
            if ($sudahHariIni) {
                throw ValidationException::withMessages(['catatan' => 'Sesi program ini sudah dicatat hari ini.']);
            }

            $poli = Poli::unitFisio(buat: true);
            $kunjungan = Kunjungan::daftarkan([
                'pasien_id' => $p->pasien_id, 'poli_id' => $poli->id, 'dokter_id' => $p->dokter_id, 'penjamin_id' => $data['penjamin_id'],
                'keluhan' => "Fisioterapi sesi {$ke}: ".$p->diagnosa_medis, 'sumber' => 'fisio',
            ], today());

            $tarif = Tarif::untuk(Penjamin::find($data['penjamin_id']), $poli);
            foreach (Tindakan::whereIn('id', $data['modalitas'])->get() as $t) {
                $harga = $tarif->tindakan($t);
                $kunjungan->tindakans()->create(['tindakan_id' => $t->id, 'qty' => 1, 'tarif' => $harga, 'subtotal' => $harga]);
            }
            if ($p->icd10_id) {
                $kunjungan->diagnosas()->create(['icd10_id' => $p->icd10_id, 'jenis' => 'primer']);
            }

            $vas = fn ($v) => $v === null ? '—' : $v;
            $pm = $kunjungan->pemeriksaan()->create([
                'subjektif' => $p->keluhan.' · VAS sebelum terapi '.$vas($data['vas_sebelum'] ?? null),
                'objektif' => trim(collect(['ROM: '.$p->rom, 'MMT: '.$p->kekuatan_otot])->filter(fn ($s) => ! str_ends_with($s, ': '))->join("\n")) ?: null,
                'asesmen' => $p->diagnosa_fisio,
                'plan' => 'Sesi '.$ke.'/'.$p->rencana_sesi.' · '.Tindakan::whereIn('id', $data['modalitas'])->pluck('nama')->join(', ')
                    .' · VAS sesudah '.$vas($data['vas_sesudah'] ?? null)."\n".$data['catatan'],
                'tindak_lanjut' => 'pulang', 'user_id' => auth()->id(),
            ]);
            $pm->finalisasi(auth()->id());
            $kunjungan->update(['status' => 'kasir', 'dipanggil_at' => now(), 'selesai_periksa_at' => now(), 'ss_status' => $p->icd10_id ? 'belum' : null]);

            $sesi = $p->sesis()->create([
                'kunjungan_id' => $kunjungan->id, 'sesi_ke' => $ke, 'waktu' => now(), 'vas_sebelum' => $data['vas_sebelum'] ?? null,
                'vas_sesudah' => $data['vas_sesudah'] ?? null, 'catatan' => $data['catatan'], 'fisioterapis_id' => auth()->id(),
            ]);
            $p->fisioterapis_id ??= auth()->id();
            $p->save();

            Notif::peran('kasir', 'kasir', 'Tagihan baru: '.$p->pasien->nama, [
                'pesan' => "Fisioterapi sesi {$ke}", 'url' => route('kasir.show', $kunjungan),
            ]);

            return $sesi;
        });

        $program->refresh();

        return back()->with($program->perluEvaluasi() ? 'warning' : 'success', "Sesi {$sesi->sesi_ke} dicatat dan dikirim ke kasir."
            .($program->perluEvaluasi() ? ' Rencana sesi sudah tercapai — lakukan evaluasi program.' : ''));
    }

    /** Sesi yang belum dibayar boleh dibatalkan (salah catat); kunjungannya ikut dibatalkan. */
    public function batalSesi(FisioProgram $program, FisioSesi $sesi): RedirectResponse
    {
        abort_unless($sesi->fisio_program_id === $program->id, 404);
        DB::transaction(function () use ($sesi): void {
            $k = Kunjungan::whereKey($sesi->kunjungan_id)->lockForUpdate()->firstOrFail();
            if ($k->pembayaran()->exists()) {
                throw ValidationException::withMessages(['sesi' => 'Sesi sudah dibayar; pembatalan dilakukan lewat revisi kasir.']);
            }
            $k->update(['status' => 'batal']);
            $sesi->delete();
        });

        return back()->with('success', 'Sesi dibatalkan dan tagihannya dihapus dari antrean kasir.');
    }

    /** Evaluasi akhir & tutup program (selesai sesuai tujuan atau dihentikan). */
    public function selesai(Request $request, FisioProgram $program): RedirectResponse
    {
        abort_unless($program->status === 'aktif', 422, 'Program sudah ditutup.');
        $data = $request->validate([
            'status' => 'required|in:selesai,dihentikan',
            'vas_akhir' => 'nullable|integer|between:0,10',
            'evaluasi' => 'required|string|max:2000',
        ], ['evaluasi.required' => 'Tuliskan evaluasi hasil program (capaian tujuan, saran lanjutan / home program).']);
        $program->update($data + ['selesai_at' => now()]);

        return redirect()->route('fisioterapi.show', $program)->with('success', 'Program fisioterapi ditutup ('.FisioProgram::STATUS[$data['status']][0].').');
    }

    public function cetak(FisioProgram $program): View
    {
        $program->load(['pasien', 'dokter', 'fisioterapis', 'icd10', 'sesis.fisioterapis', 'sesis.kunjungan.tindakans.tindakan']);

        return view('fisioterapi.cetak', ['p' => $program, 'klinik' => Outlet::aktif()->identitas()]);
    }

    /** @return array<string, mixed> */
    private function validasiProgram(Request $request, bool $baru): array
    {
        $o = Outlet::aktif()->id;

        return $request->validate([
            'pasien_id' => [Rule::requiredIf($baru), Rule::exists('pasiens', 'id')->where('outlet_id', $o)],
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', $o)],
            'mulai' => 'required|date|before_or_equal:today',
            'diagnosa_medis' => 'required|string|max:255',
            'icd10_id' => 'nullable|exists:icd10s,id',
            'keluhan' => 'required|string|max:2000',
            'vas_awal' => 'nullable|integer|between:0,10',
            'rom' => 'nullable|string|max:2000',
            'kekuatan_otot' => 'nullable|string|max:2000',
            'pemeriksaan_khusus' => 'nullable|string|max:2000',
            'diagnosa_fisio' => 'required|string|max:2000',
            'tujuan' => 'nullable|string|max:2000',
            'modalitas' => 'nullable|array',
            'modalitas.*' => ['integer', Rule::exists('tindakans', 'id')->where('kategori', 'Fisioterapi')],
            'rencana_sesi' => 'required|integer|between:1,60',
            'frekuensi' => 'nullable|string|max:30',
        ], ['pasien_id.required' => 'Pilih pasien.', 'diagnosa_fisio.required' => 'Isi diagnosa fisioterapi (gangguan fungsi & keterbatasan aktivitas).'],
            ['diagnosa_medis' => 'diagnosa medis', 'icd10_id' => 'kode ICD-10', 'vas_awal' => 'VAS awal', 'rom' => 'ROM', 'rencana_sesi' => 'rencana sesi'])
            + ['modalitas' => []];
    }

    /** @return Collection<int, Tindakan> */
    private function katalog()
    {
        return Tindakan::where('kategori', 'Fisioterapi')->where('is_active', true)->orderBy('nama')->get();
    }
}
