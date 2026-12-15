<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\IgdTriase;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Skrining;
use App\Services\Notif;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Instalasi Gawat Darurat (24 jam): pendaftaran cepat tanpa jam praktek/kuota/skrining loket, triase 5 level,
 * papan pasien aktif urut kegawatan, mulai penanganan (waktu tanggap) & disposisi.
 * Pemeriksaan, order lab/radiologi, resep, kasir dan rawat inap memakai alur rawat jalan yang sama.
 */
class IgdController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->input('tab', 'aktif');
        $basis = Kunjungan::with(['pasien', 'dokter', 'penjamin', 'triase.petugas'])->whereHas('poli', fn ($q) => $q->where('igd', true));

        $pasien = (clone $basis)
            ->when($tab === 'aktif', fn ($q) => $q->whereNotIn('status', ['selesai', 'batal']))
            ->when($tab !== 'aktif', fn ($q) => $q->whereIn('status', ['selesai', 'batal'])->where('created_at', '>=', now()->subDay()))
            ->get()
            ->sortBy(fn (Kunjungan $k) => [
                $k->triase?->level === null ? 0 : ($k->triase->level === 0 ? 9 : $k->triase->level),
                $k->triase?->tiba_at?->timestamp ?? $k->created_at->timestamp,
            ])->values();

        // Mutu waktu tanggap hari ini: tiba → mulai ditangani dokter dibandingkan target level
        $hariIni = (clone $basis)->hariIni()->hadir()->get()->filter(fn ($k) => $k->triase);
        $ditangani = $hariIni->filter(fn ($k) => $k->triase->level && $k->triase->waktuTanggap() !== null);
        $mutu = [
            'jumlah' => $hariIni->count(),
            'per_level' => $hariIni->countBy(fn ($k) => $k->triase->level ?? 'belum'),
            'rata_tanggap' => $ditangani->isEmpty() ? null : (int) round($ditangani->avg(fn ($k) => $k->triase->waktuTanggap())),
            'sesuai_target' => $ditangani->isEmpty() ? null : (int) round($ditangani->filter(fn ($k) => ! $k->triase->lewatTarget())->count() / $ditangani->count() * 100),
        ];

        return view('igd.index', compact('pasien', 'tab', 'mutu'));
    }

    public function create(): View
    {
        return view('igd.daftar', [
            'dokters' => Dokter::active()->with('poli')->orderBy('nama')->get(),
            'dokterJaga' => Poli::unitIgd()?->dokters()->active()->value('id'),
            'penjamins' => Penjamin::active()->orderBy('nama')->get(),
        ]);
    }

    /** Pendaftaran cepat: pasien lama dicari, atau pasien baru dengan data minimal (identitas boleh dilengkapi kemudian). */
    public function store(Request $request): RedirectResponse
    {
        $o = Outlet::aktif()->id;
        $baru = $request->input('mode') === 'baru';
        $data = $request->validate([
            'mode' => 'required|in:lama,baru',
            'pasien_id' => [Rule::requiredIf(! $baru), 'nullable', Rule::exists('pasiens', 'id')->where('outlet_id', $o)],
            'nama' => [Rule::requiredIf($baru), 'nullable', 'string', 'max:100'],
            'jenis_kelamin' => [Rule::requiredIf($baru), 'nullable', 'in:L,P'],
            'tanggal_lahir' => ['nullable', 'date', 'before_or_equal:today'],
            'umur' => [Rule::requiredIf($baru && ! $request->filled('tanggal_lahir')), 'nullable', 'integer', 'between:0,120'],
            'nik' => ['nullable', 'digits:16', Rule::unique('pasiens', 'nik')->where('outlet_id', $o)],
            'telepon' => 'nullable|string|max:20',
            'alamat' => 'nullable|string|max:255',
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', $o)->where('is_active', true)],
            'penjamin_id' => ['required', Rule::exists('penjamins', 'id')->where('is_active', true)],
            'keluhan' => 'required|string|max:500',
            'cara_datang' => 'required|in:'.implode(',', array_keys(IgdTriase::CARA_DATANG)),
            'pengantar' => 'nullable|string|max:100',
            'rujukan_dari' => 'nullable|required_if:cara_datang,rujukan|string|max:150',
            'sarana' => 'nullable|in:'.implode(',', array_keys(IgdTriase::SARANA)),
            'sarana_ket' => 'nullable|required_if:sarana,lain|string|max:100',
            'surat_rujukan' => 'nullable|in:0,1',
            'jenis_kasus' => 'required|in:trauma,non_trauma',
            'mekanisme' => 'nullable|string|max:255',
        ], ['pasien_id.required' => 'Pilih pasien atau gunakan "Pasien baru".', 'umur.required' => 'Isi tanggal lahir atau perkiraan umur.',
            'rujukan_dari.required_if' => 'Isi asal faskes perujuk.', 'sarana_ket.required_if' => 'Sebutkan sarana transportasinya.'], ['umur' => 'perkiraan umur']);

        $kunjungan = DB::transaction(function () use ($data, $baru): Kunjungan {
            $poli = Poli::unitIgd(buat: true);
            $pasien = $baru
                ? Pasien::create([
                    'no_rm' => Pasien::nextNoRm(), 'nama' => $data['nama'], 'jenis_kelamin' => $data['jenis_kelamin'],
                    'tanggal_lahir' => $data['tanggal_lahir'] ?? today()->subYears((int) $data['umur'])->startOfYear()->toDateString(),
                    'nik' => $data['nik'] ?? null, 'telepon' => $data['telepon'] ?? null, 'alamat' => $data['alamat'] ?? null, 'penjamin_id' => $data['penjamin_id'],
                ])
                : Pasien::whereKey($data['pasien_id'])->lockForUpdate()->firstOrFail();

            $aktif = Kunjungan::where('pasien_id', $pasien->id)->where('poli_id', $poli->id)->whereNotIn('status', ['selesai', 'batal'])->exists();
            if ($aktif) {
                throw ValidationException::withMessages(['pasien_id' => 'Pasien masih tercatat aktif di IGD.']);
            }

            $kunjungan = Kunjungan::daftarkan([
                'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $data['dokter_id'], 'penjamin_id' => $data['penjamin_id'],
                'keluhan' => $data['keluhan'], 'sumber' => 'igd',
            ], today());
            $kunjungan->triase()->create([
                'tiba_at' => now(), 'cara_datang' => $data['cara_datang'], 'pengantar' => $data['pengantar'] ?? null,
                'rujukan_dari' => $data['rujukan_dari'] ?? null, 'jenis_kasus' => $data['jenis_kasus'], 'mekanisme' => $data['mekanisme'] ?? null,
                'sarana' => $data['sarana'] ?? null, 'sarana_ket' => ($data['sarana'] ?? null) === 'lain' ? $data['sarana_ket'] : null,
                'surat_rujukan' => $data['cara_datang'] === 'rujukan' && filled($data['surat_rujukan'] ?? null) ? (bool) $data['surat_rujukan'] : null,
            ]);
            Notif::peran(['perawat', 'dokter'], 'igd', 'Pasien IGD datang: '.$pasien->nama, [
                'pesan' => $data['keluhan'].' · '.IgdTriase::CARA_DATANG[$data['cara_datang']].' · belum ditriase', 'url' => route('igd.triase', $kunjungan), 'level' => 'penting',
            ]);

            return $kunjungan;
        });

        return redirect()->route('igd.triase', $kunjungan)->with('success', "Pasien {$kunjungan->pasien->nama} terdaftar di IGD ({$kunjungan->pasien->no_rm}). Lanjutkan triase.");
    }

    public function triase(Kunjungan $kunjungan): View
    {
        $this->pastikanIgd($kunjungan);
        $kunjungan->load(['pasien', 'dokter', 'penjamin', 'triase']);

        return view('igd.triase', ['kunjungan' => $kunjungan, 't' => $kunjungan->triase]);
    }

    public function simpanTriase(Request $request, Kunjungan $kunjungan): RedirectResponse
    {
        $this->pastikanIgd($kunjungan);
        $data = $request->validate([
            'jenis_kasus' => 'required|in:trauma,non_trauma',
            'mekanisme' => 'nullable|string|max:255',
            'airway' => 'required|in:'.implode(',', array_keys(IgdTriase::AIRWAY)),
            'breathing' => 'required|in:'.implode(',', array_keys(IgdTriase::BREATHING)),
            'circulation' => 'required|in:'.implode(',', array_keys(IgdTriase::CIRCULATION)),
            'gcs_e' => 'nullable|integer|between:1,4',
            'gcs_v' => 'nullable|integer|between:1,5',
            'gcs_m' => 'nullable|integer|between:1,6',
            'td_sistolik' => 'nullable|integer|between:0,300',
            'td_diastolik' => 'nullable|integer|between:0,200',
            'nadi' => 'nullable|integer|between:0,300',
            'respirasi' => 'nullable|integer|between:0,80',
            'suhu' => 'nullable|numeric|between:25,45',
            'spo2' => 'nullable|integer|between:0,100',
            'nyeri' => 'nullable|integer|between:0,10',
            'level' => 'required|integer|in:0,1,2,3,4,5',
            'warna_triase' => 'nullable|in:'.implode(',', array_keys(IgdTriase::WARNA)),
            'exposure' => 'nullable|string|max:500',
            'alasan_level' => 'nullable|string|max:255',
            'kajian_jatuh' => 'nullable|in:umur,edmonson',
            'jatuh' => 'nullable|array',
            'jatuh.*' => 'nullable|integer|min:0|max:30',
            'skor_edmonson' => 'nullable|required_if:kajian_jatuh,edmonson|integer|min:0|max:999',
        ], ['skor_edmonson.required_if' => 'Isi skor Edmonson.'], ['gcs_e' => 'GCS mata', 'gcs_v' => 'GCS verbal', 'gcs_m' => 'GCS motorik', 'td_sistolik' => 'sistolik', 'td_diastolik' => 'diastolik', 'spo2' => 'SpO₂']);

        $jatuh = $this->kajianJatuh($kunjungan, $data);
        unset($data['kajian_jatuh'], $data['jatuh'], $data['skor_edmonson']);
        $data += $jatuh;

        $saran = IgdTriase::saran($data);
        $level = (int) $data['level'];
        if ($level !== 0 && $level > $saran && blank($data['alasan_level'] ?? null)) {
            throw ValidationException::withMessages(['alasan_level' => "Level dipilih lebih ringan dari saran sistem (level {$saran} — ".IgdTriase::LEVEL[$saran][0].'). Tuliskan alasannya.']);
        }

        DB::transaction(function () use ($kunjungan, $data, $saran): void {
            $t = IgdTriase::where('kunjungan_id', $kunjungan->id)->lockForUpdate()->firstOrFail();
            $t->update($data + ['level_saran' => $saran, 'triase_at' => $t->triase_at ?? now(), 'petugas_id' => auth()->id()]);
            if (in_array((int) $data['level'], [1, 2], true) && $t->wasChanged('level')) {
                $k = $kunjungan->loadMissing(['pasien', 'dokter']);
                $judul = 'IGD level '.$data['level'].' ('.IgdTriase::LEVEL[(int) $data['level']][0].'): '.$k->pasien->nama;
                $opsi = ['pesan' => $k->keluhan.' · tangani ≤ '.IgdTriase::LEVEL[(int) $data['level']][2].' menit', 'url' => route('igd.index'), 'level' => 'darurat'];
                Notif::peran(['dokter', 'perawat'], 'igd', $judul, $opsi);
            }
            if ((int) $data['level'] === 0) {
                $t->update(['disposisi' => 'meninggal', 'disposisi_at' => now(), 'catatan_disposisi' => $t->catatan_disposisi ?? 'Meninggal saat tiba (DOA)']);
            }
        });

        return redirect()->route('igd.index')->with('success', "Triase {$kunjungan->pasien->nama}: level {$data['level']} — ".IgdTriase::LEVEL[(int) $data['level']][0].'.');
    }

    /**
     * Skor risiko jatuh dari isian triase: Morse atau Humpty Dumpty menurut umur pasien, atau skor Edmonson yang diketik petugas.
     *
     * @param  array<string, mixed>  $data
     * @return array{skala_jatuh: ?string, skor_jatuh: ?int, item_jatuh: ?array<string, int>}
     */
    private function kajianJatuh(Kunjungan $kunjungan, array $data): array
    {
        $kosong = ['skala_jatuh' => null, 'skor_jatuh' => null, 'item_jatuh' => null];
        if (($data['kajian_jatuh'] ?? null) === 'edmonson') {
            return ['skala_jatuh' => 'edmonson', 'skor_jatuh' => (int) $data['skor_edmonson'], 'item_jatuh' => null];
        }
        if (($data['kajian_jatuh'] ?? null) !== 'umur') {
            return $kosong;
        }
        $hasil = Skrining::hitungJatuh($kunjungan->pasien, $data['jatuh'] ?? []);

        return ['skala_jatuh' => $hasil['skala'], 'skor_jatuh' => $hasil['skor'], 'item_jatuh' => $hasil['item']];
    }

    /** Dokter mulai menangani pasien: waktu tanggap dicatat, lanjut ke halaman pemeriksaan. */
    public function tangani(Kunjungan $kunjungan): RedirectResponse
    {
        $this->pastikanIgd($kunjungan);
        DB::transaction(function () use ($kunjungan): void {
            $k = Kunjungan::with('triase')->whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();
            if ($k->triase?->level === null) {
                throw ValidationException::withMessages(['triase' => 'Lakukan triase sebelum pasien ditangani.']);
            }
            if ($k->status === 'menunggu') {
                $k->update(['status' => 'dipanggil', 'dipanggil_at' => now()]);
            }
        });

        return redirect()->route('pemeriksaan.edit', $kunjungan);
    }

    public function disposisi(Request $request, Kunjungan $kunjungan): RedirectResponse
    {
        $this->pastikanIgd($kunjungan);
        $data = $request->validate([
            'disposisi' => 'required|in:'.implode(',', array_keys(IgdTriase::DISPOSISI)),
            'catatan_disposisi' => 'nullable|required_if:disposisi,rujuk,meninggal,aps|string|max:255',
            'riwayat_perjalanan' => 'nullable|string|max:2000',
            'rasional_klinis' => 'nullable|string|max:2000',
            'kriteria_pulang' => 'nullable|in:'.implode(',', array_keys(config('satusehat_igd.kriteria_pulang'))),
            'rencana_pulang' => 'nullable|string|max:1000',
        ], ['catatan_disposisi.required_if' => 'Isi keterangan (tujuan rujukan / waktu & sebab kematian / alasan APS).']);

        $kunjungan->triase()->firstOrFail()->update($data + ['disposisi_at' => now()]);

        // Keputusan akhir setelah data terkirim: susulkan ke SATUSEHAT. Gagal kirim tidak menghentikan pelayanan.
        $satusehat = app(SatuSehatService::class);
        $k = $kunjungan->fresh();
        if ($satusehat->autoSync() && $k->ss_encounter_id) {
            try {
                $satusehat->kirimKunjungan($k);
            } catch (SatuSehatException $e) {
                session()->flash('warning', 'Disposisi tersimpan, tetapi pengiriman ke SATUSEHAT gagal: '.$e->getMessage());
            }
        }

        if ($data['disposisi'] === 'rawat_inap' && Outlet::aktif()->rawat_inap) {
            return redirect()->route('rawat-inap.create', ['kunjungan_id' => $kunjungan->id]);
        }

        return back()->with('success', 'Disposisi '.IgdTriase::DISPOSISI[$data['disposisi']].' dicatat.');
    }

    private function pastikanIgd(Kunjungan $kunjungan): void
    {
        abort_unless($kunjungan->poli()->value('igd'), 404);
    }
}
