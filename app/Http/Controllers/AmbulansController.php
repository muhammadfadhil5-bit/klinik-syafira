<?php

namespace App\Http\Controllers;

use App\Models\Ambulans;
use App\Models\AmbulansTugas;
use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Models\User;
use App\Services\Notif;
use App\Services\Tarif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Layanan ambulans: armada, penugasan (panggilan → berangkat → tiba → selesai), waktu tanggap & penagihan.
 * Biaya memakai tindakan kategori "Ambulans": satu tarif dasar per jenis tugas dan tarif per km (qty = jarak di atas
 * jarak gratis tarif dasar). Saat selesai, biaya menjadi kunjungan unit ambulans yang langsung masuk kasir.
 */
class AmbulansController extends Controller
{
    /** Kode tindakan tarif per kilometer. */
    public const KODE_PER_KM = 'AMB-KM';

    /** Kode tindakan tarif dasar per jenis tugas. */
    public const KODE_DASAR = ['gawat_darurat' => 'AMB-GD', 'rujukan' => 'AMB-RJK', 'antar_jemput' => 'AMB-AJ', 'jenazah' => 'AMB-JNZ'];

    /** Jarak (km) yang sudah termasuk tarif dasar. */
    public const KM_GRATIS = 10;

    public function index(Request $request): View
    {
        $tab = $request->input('tab', 'aktif');
        $tugas = AmbulansTugas::with(['ambulans', 'pasien', 'pendamping', 'kunjungan.pembayaran'])
            ->when($tab === 'aktif', fn ($q) => $q->whereIn('status', ['diminta', 'berangkat', 'tiba']))
            ->when($tab !== 'aktif', fn ($q) => $q->whereIn('status', ['selesai', 'batal'])->where('diminta_at', '>=', now()->subDays(7)))
            ->orderByDesc('darurat')->latest('diminta_at')->get();

        $bulan = AmbulansTugas::where('diminta_at', '>=', now()->startOfMonth())->where('status', 'selesai');
        $gd = (clone $bulan)->where('darurat', true)->whereNotNull('tiba_at')->get();
        $rekap = [
            'siap' => Ambulans::active()->where('status', 'siap')->count(),
            'armada' => Ambulans::active()->count(),
            'tugas_bulan_ini' => (clone $bulan)->count(),
            'km_bulan_ini' => (int) (clone $bulan)->get()->sum(fn ($t) => $t->jarak() ?? 0),
            'tanggap' => $gd->isEmpty() ? null : (int) round($gd->avg(fn ($t) => $t->waktuTanggap())),
        ];

        return view('ambulans.index', ['tugas' => $tugas, 'tab' => $tab, 'rekap' => $rekap, 'armada' => Ambulans::active()->orderBy('kode')->get()]);
    }

    public function create(): View
    {
        return view('ambulans.panggil', [
            'armada' => Ambulans::active()->where('status', 'siap')->orderBy('kode')->get(),
            'pendamping' => User::whereIn('role', ['perawat', 'bidan', 'dokter'])->where('is_active', true)
                ->whereHas('outlets', fn ($q) => $q->whereKey(Outlet::aktif()->id))->orderBy('name')->get(),
        ]);
    }

    /** Catat panggilan: pasien lama dicari atau pasien baru dengan data minimal (identitas dilengkapi kemudian). */
    public function store(Request $request): RedirectResponse
    {
        $o = Outlet::aktif()->id;
        $baru = $request->input('mode') === 'baru';
        $data = $request->validate([
            'mode' => 'required|in:lama,baru',
            'pasien_id' => [Rule::requiredIf(! $baru), 'nullable', Rule::exists('pasiens', 'id')->where('outlet_id', $o)],
            'nama' => [Rule::requiredIf($baru), 'nullable', 'string', 'max:100'],
            'jenis_kelamin' => [Rule::requiredIf($baru), 'nullable', 'in:L,P'],
            'umur' => [Rule::requiredIf($baru), 'nullable', 'integer', 'between:0,120'],
            'jenis' => 'required|in:'.implode(',', array_keys(AmbulansTugas::JENIS)),
            'darurat' => 'nullable|boolean',
            'pemohon' => 'nullable|string|max:100',
            'telepon' => 'nullable|string|max:20',
            'alamat_jemput' => 'required|string|max:255',
            'tujuan' => 'required|string|max:255',
            'kondisi' => 'nullable|string|max:500',
            'ambulans_id' => ['nullable', Rule::exists('ambulans', 'id')->where('outlet_id', $o)->where('is_active', true)],
            'sopir' => 'nullable|string|max:100',
            'pendamping_id' => 'nullable|exists:users,id',
        ], ['pasien_id.required' => 'Pilih pasien atau gunakan "Pasien baru".', 'umur.required' => 'Isi perkiraan umur.'], ['alamat_jemput' => 'alamat jemput']);

        $tugas = DB::transaction(function () use ($data, $baru): AmbulansTugas {
            $pasien = $baru
                ? Pasien::create(['no_rm' => Pasien::nextNoRm(), 'nama' => $data['nama'], 'jenis_kelamin' => $data['jenis_kelamin'],
                    'tanggal_lahir' => today()->subYears((int) $data['umur'])->startOfYear()->toDateString(), 'alamat' => $data['alamat_jemput'],
                    'telepon' => $data['telepon'] ?? null, 'penjamin_id' => Penjamin::where('jenis', 'umum')->value('id')])
                : Pasien::findOrFail($data['pasien_id']);
            $darurat = $data['jenis'] === 'gawat_darurat' || (bool) ($data['darurat'] ?? false);

            $tugas = AmbulansTugas::create(collect($data)->only(['jenis', 'pemohon', 'telepon', 'alamat_jemput', 'tujuan', 'kondisi', 'sopir', 'pendamping_id'])->all() + [
                'no_tugas' => AmbulansTugas::nomorBaru(), 'pasien_id' => $pasien->id, 'darurat' => $darurat,
                'status' => 'diminta', 'diminta_at' => now(), 'dibuat_oleh' => auth()->id(),
            ]);
            if (! empty($data['ambulans_id'])) {
                $this->pasangArmada($tugas, (int) $data['ambulans_id']);
            }

            Notif::peran(['perawat', 'dokter'], 'ambulans', ($darurat ? 'Ambulans GAWAT DARURAT: ' : 'Tugas ambulans: ').$pasien->nama, [
                'pesan' => AmbulansTugas::JENIS[$data['jenis']].' · '.$data['alamat_jemput'].' → '.$data['tujuan'],
                'url' => route('ambulans.show', $tugas), 'level' => $darurat ? 'darurat' : 'info',
            ]);

            return $tugas;
        });

        return redirect()->route('ambulans.show', $tugas)->with('success', "Tugas {$tugas->no_tugas} dicatat.".($tugas->ambulans_id ? '' : ' Pilih armada sebelum berangkat.'));
    }

    public function show(AmbulansTugas $tugas): View
    {
        $tugas->load(['ambulans', 'pasien', 'pendamping', 'kunjungan.tindakans.tindakan', 'kunjungan.pembayaran']);

        return view('ambulans.show', [
            't' => $tugas,
            'armada' => Ambulans::active()->where(fn ($q) => $q->where('status', 'siap')->orWhere('id', $tugas->ambulans_id))->orderBy('kode')->get(),
            'penjamins' => Penjamin::active()->orderBy('nama')->get(),
            'dokters' => Dokter::active()->orderBy('nama')->get(),
            'estimasi' => $this->estimasi($tugas),
        ]);
    }

    /** Langkah status: berangkat (wajib armada & odometer awal) → tiba di lokasi. */
    public function status(Request $request, AmbulansTugas $tugas): RedirectResponse
    {
        $data = $request->validate([
            'aksi' => 'required|in:berangkat,tiba',
            'ambulans_id' => ['nullable', Rule::exists('ambulans', 'id')->where('outlet_id', Outlet::aktif()->id)->where('is_active', true)],
            'sopir' => 'nullable|string|max:100',
            'km_awal' => 'nullable|integer|min:0',
        ]);

        DB::transaction(function () use ($tugas, $data): void {
            $t = AmbulansTugas::whereKey($tugas->id)->lockForUpdate()->firstOrFail();
            if ($data['aksi'] === 'berangkat') {
                if ($t->status !== 'diminta') {
                    throw ValidationException::withMessages(['aksi' => 'Tugas sudah berangkat atau tidak aktif.']);
                }
                if (! empty($data['ambulans_id']) && (int) $data['ambulans_id'] !== $t->ambulans_id) {
                    $this->pasangArmada($t, (int) $data['ambulans_id']);
                }
                if (! $t->ambulans_id) {
                    throw ValidationException::withMessages(['ambulans_id' => 'Pilih armada yang berangkat.']);
                }
                $odo = $data['km_awal'] ?? $t->ambulans->odometer;
                if ($odo < $t->ambulans->odometer) {
                    throw ValidationException::withMessages(['km_awal' => "Odometer awal tidak boleh lebih kecil dari odometer terakhir armada ({$t->ambulans->odometer} km)."]);
                }
                $t->update(['status' => 'berangkat', 'berangkat_at' => now(), 'km_awal' => $odo, 'sopir' => $data['sopir'] ?? $t->sopir]);

                return;
            }
            if ($t->status !== 'berangkat') {
                throw ValidationException::withMessages(['aksi' => 'Ambulans belum berangkat.']);
            }
            $t->update(['status' => 'tiba', 'tiba_at' => now()]);
        });

        return back()->with('success', $data['aksi'] === 'berangkat' ? 'Ambulans berangkat.' : 'Ambulans tiba di lokasi.');
    }

    /** Selesai: odometer akhir, armada kembali siap, biaya ditagihkan ke kasir sebagai kunjungan unit ambulans. */
    public function selesai(Request $request, AmbulansTugas $tugas): RedirectResponse
    {
        $data = $request->validate([
            'km_akhir' => 'required|integer|min:0',
            'penjamin_id' => ['required', Rule::exists('penjamins', 'id')->where('is_active', true)],
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', Outlet::aktif()->id)],
            'catatan' => 'nullable|string|max:500',
            'gratis' => 'nullable|boolean',
        ], [], ['km_akhir' => 'odometer akhir', 'dokter_id' => 'dokter penanggung jawab']);

        $tugas = DB::transaction(function () use ($tugas, $data): AmbulansTugas {
            $t = AmbulansTugas::with(['ambulans', 'pasien'])->whereKey($tugas->id)->lockForUpdate()->firstOrFail();
            if (! in_array($t->status, ['berangkat', 'tiba'], true)) {
                throw ValidationException::withMessages(['km_akhir' => 'Tugas belum berangkat atau sudah ditutup.']);
            }
            if ($data['km_akhir'] < $t->km_awal) {
                throw ValidationException::withMessages(['km_akhir' => "Odometer akhir harus ≥ odometer awal ({$t->km_awal} km)."]);
            }
            $t->update(['status' => 'selesai', 'selesai_at' => now(), 'tiba_at' => $t->tiba_at ?? now(), 'km_akhir' => $data['km_akhir'], 'catatan' => $data['catatan'] ?? null]);
            $t->ambulans->update(['status' => 'siap', 'odometer' => max($t->ambulans->odometer, $data['km_akhir'])]);

            if (! ($data['gratis'] ?? false)) {
                $poli = Poli::unitAmbulans(buat: true);
                $k = Kunjungan::daftarkan([
                    'pasien_id' => $t->pasien_id, 'poli_id' => $poli->id, 'dokter_id' => $data['dokter_id'], 'penjamin_id' => $data['penjamin_id'],
                    'keluhan' => AmbulansTugas::JENIS[$t->jenis].': '.$t->alamat_jemput.' → '.$t->tujuan, 'sumber' => 'ambulans',
                ], today());
                $tarif = Tarif::untuk(Penjamin::find($data['penjamin_id']), $poli);
                foreach ($this->rincianBiaya($t) as [$tindakan, $qty]) {
                    $harga = $tarif->tindakan($tindakan);
                    $k->tindakans()->create(['tindakan_id' => $tindakan->id, 'qty' => $qty, 'tarif' => $harga, 'subtotal' => $harga * $qty]);
                }
                $k->update(['status' => 'kasir', 'dipanggil_at' => $t->berangkat_at, 'selesai_periksa_at' => now()]);
                $t->update(['kunjungan_id' => $k->id]);
                Notif::peran('kasir', 'kasir', 'Tagihan ambulans: '.$t->pasien->nama, ['pesan' => $t->no_tugas.' · '.$t->jarak().' km', 'url' => route('kasir.show', $k)]);
            }

            return $t;
        });

        return back()->with('success', "Tugas {$tugas->no_tugas} selesai ({$tugas->jarak()} km).".($tugas->kunjungan_id ? ' Tagihan dikirim ke kasir.' : ''));
    }

    public function batal(Request $request, AmbulansTugas $tugas): RedirectResponse
    {
        $data = $request->validate(['alasan_batal' => 'required|string|max:255'], [], ['alasan_batal' => 'alasan pembatalan']);
        DB::transaction(function () use ($tugas, $data): void {
            $t = AmbulansTugas::with('ambulans')->whereKey($tugas->id)->lockForUpdate()->firstOrFail();
            if (! $t->aktif()) {
                throw ValidationException::withMessages(['alasan_batal' => 'Tugas sudah ditutup.']);
            }
            $t->update(['status' => 'batal', 'alasan_batal' => $data['alasan_batal'], 'selesai_at' => now()]);
            $t->ambulans?->update(['status' => 'siap']);
        });

        return back()->with('success', 'Tugas dibatalkan; armada kembali siap.');
    }

    /** Ubah status armada (siap / servis) & odometer dari papan ambulans. */
    public function armada(Request $request, Ambulans $ambulans): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:siap,servis', 'keterangan' => 'nullable|string|max:255']);
        if ($ambulans->status === 'bertugas') {
            throw ValidationException::withMessages(['status' => "Armada {$ambulans->kode} sedang bertugas."]);
        }
        $ambulans->update($data);

        return back()->with('success', "Status {$ambulans->kode}: ".Ambulans::STATUS[$data['status']][0].'.');
    }

    public function cetak(AmbulansTugas $tugas): View
    {
        $tugas->load(['ambulans', 'pasien', 'pendamping', 'kunjungan.tindakans.tindakan']);

        return view('ambulans.cetak', ['t' => $tugas, 'klinik' => Outlet::aktif()->identitas()]);
    }

    private function pasangArmada(AmbulansTugas $t, int $ambulansId): void
    {
        $baru = Ambulans::whereKey($ambulansId)->lockForUpdate()->firstOrFail();
        if ($baru->status !== 'siap' && $baru->id !== $t->ambulans_id) {
            throw ValidationException::withMessages(['ambulans_id' => "Armada {$baru->kode} sedang ".strtolower(Ambulans::STATUS[$baru->status][0]).'.']);
        }
        if ($t->ambulans_id && $t->ambulans_id !== $baru->id) {
            Ambulans::whereKey($t->ambulans_id)->update(['status' => 'siap']);
        }
        $baru->update(['status' => 'bertugas']);
        $t->update(['ambulans_id' => $baru->id]);
    }

    /** @return list<array{0: Tindakan, 1: int}> tarif dasar jenis tugas (qty 1) + per km di atas jarak gratis */
    private function rincianBiaya(AmbulansTugas $t): array
    {
        $baris = [];
        if ($dasar = Tindakan::where('kode', self::KODE_DASAR[$t->jenis] ?? '')->first()) {
            $baris[] = [$dasar, 1];
        }
        $lebih = max(0, ($t->jarak() ?? 0) - self::KM_GRATIS);
        if ($lebih > 0 && ($perKm = Tindakan::where('kode', self::KODE_PER_KM)->first())) {
            $baris[] = [$perKm, $lebih];
        }

        return $baris;
    }

    /** Perkiraan biaya umum (tanpa harga khusus penjamin) untuk ditampilkan sebelum tugas ditutup. */
    private function estimasi(AmbulansTugas $t): array
    {
        return [
            'dasar' => (float) (Tindakan::where('kode', self::KODE_DASAR[$t->jenis] ?? '')->value('tarif') ?? 0),
            'per_km' => (float) (Tindakan::where('kode', self::KODE_PER_KM)->value('tarif') ?? 0),
            'km_gratis' => self::KM_GRATIS,
        ];
    }
}
