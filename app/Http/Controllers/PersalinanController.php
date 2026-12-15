<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Persalinan;
use App\Models\PersalinanBayi;
use App\Models\PersalinanObservasi;
use App\Models\Poli;
use App\Services\Notif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ruang bersalin (VK): pendaftaran ibu inpartu tanpa jam praktek/kuota, partograf & pemantauan kala IV, pencatatan
 * tahapan kala I–IV, bayi lahir (otomatis jadi pasien baru) dan disposisi ibu.
 * Diagnosa, tindakan (partus, hecting, dll.), resep, kasir dan rawat inap memakai alur pemeriksaan yang sama.
 */
class PersalinanController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->input('tab', 'aktif');
        $persalinan = Persalinan::with(['kunjungan.pasien', 'kunjungan.dokter', 'kunjungan.penjamin', 'observasis', 'bayis'])
            ->when($tab === 'aktif', fn ($q) => $q->whereIn('status', ['kala1', 'kala2', 'kala3', 'kala4']))
            ->when($tab !== 'aktif', fn ($q) => $q->whereNotIn('status', ['kala1', 'kala2', 'kala3', 'kala4'])->where('selesai_at', '>=', now()->subDays(7)))
            ->latest('masuk_at')->get()
            ->sortBy(fn (Persalinan $p) => [array_search($p->status, ['kala2', 'kala3', 'kala4', 'kala1', 'selesai', 'rujuk'], true), $p->masuk_at->timestamp])
            ->values();

        $bulanIni = Persalinan::where('masuk_at', '>=', now()->startOfMonth());
        $bayiBulanIni = PersalinanBayi::whereHas('persalinan', fn ($q) => $q->where('masuk_at', '>=', now()->startOfMonth()));
        $rekap = [
            'aktif' => Persalinan::whereIn('status', ['kala1', 'kala2', 'kala3', 'kala4'])->count(),
            'lahir_bulan_ini' => (clone $bayiBulanIni)->where('keadaan', 'hidup')->count(),
            'bblr' => (clone $bayiBulanIni)->where('berat_gram', '<', 2500)->count(),
            'rujuk' => (clone $bulanIni)->where('status', 'rujuk')->count(),
        ];

        return view('persalinan.index', compact('persalinan', 'tab', 'rekap'));
    }

    public function create(): View
    {
        return view('persalinan.daftar', [
            'dokters' => Dokter::active()->with('poli')->orderBy('nama')->get(),
            'dokterJaga' => Poli::unitVk()?->dokters()->active()->value('id'),
            'penjamins' => Penjamin::active()->orderBy('nama')->get(),
        ]);
    }

    /** Ibu datang inpartu: pasien lama dicari atau pasien baru dengan data minimal, lalu langsung tercatat di kala I. */
    public function store(Request $request): RedirectResponse
    {
        $o = Outlet::aktif()->id;
        $baru = $request->input('mode') === 'baru';
        $data = $request->validate([
            'mode' => 'required|in:lama,baru',
            'pasien_id' => [Rule::requiredIf(! $baru), 'nullable', Rule::exists('pasiens', 'id')->where('outlet_id', $o)->where('jenis_kelamin', 'P')],
            'nama' => [Rule::requiredIf($baru), 'nullable', 'string', 'max:100'],
            'tanggal_lahir' => [Rule::requiredIf($baru), 'nullable', 'date', 'before:today'],
            'nik' => ['nullable', 'digits:16', Rule::unique('pasiens', 'nik')->where('outlet_id', $o)],
            'no_kk' => ['nullable', 'digits:16'],
            'telepon' => 'nullable|string|max:20',
            'alamat' => 'nullable|string|max:255',
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', $o)->where('is_active', true)],
            'penjamin_id' => ['required', Rule::exists('penjamins', 'id')->where('is_active', true)],
            'keluhan' => 'required|string|max:500',
            'cara_datang' => 'required|in:'.implode(',', array_keys(Persalinan::CARA_DATANG)),
            'rujukan_dari' => 'nullable|required_if:cara_datang,rujukan|string|max:150',
            'gravida' => 'required|integer|between:1,20',
            'para' => 'required|integer|between:0,20|lt:gravida',
            'abortus' => 'required|integer|between:0,20',
            'hpht' => 'nullable|date|before:today|after:'.now()->subMonths(11)->toDateString(),
            'ketuban' => 'required|in:utuh,pecah',
        ], ['pasien_id.required' => 'Pilih pasien atau gunakan "Pasien baru".', 'pasien_id.exists' => 'Pasien tidak ditemukan atau bukan perempuan.',
            'rujukan_dari.required_if' => 'Isi asal bidan / faskes perujuk.', 'para.lt' => 'Para harus lebih kecil dari gravida (kehamilan ini belum lahir).'],
            ['hpht' => 'HPHT', 'no_kk' => 'no. KK']);
        if ($data['gravida'] <= $data['para'] + $data['abortus']) {
            throw ValidationException::withMessages(['abortus' => 'Jumlah para + abortus harus lebih kecil dari gravida.']);
        }

        $kunjungan = DB::transaction(function () use ($data, $baru): Kunjungan {
            $poli = Poli::unitVk(buat: true);
            $pasien = $baru
                ? Pasien::create([
                    'no_rm' => Pasien::nextNoRm(), 'nama' => $data['nama'], 'jenis_kelamin' => 'P', 'tanggal_lahir' => $data['tanggal_lahir'],
                    'nik' => $data['nik'] ?? null, 'no_kk' => $data['no_kk'] ?? null, 'telepon' => $data['telepon'] ?? null,
                    'alamat' => $data['alamat'] ?? null, 'penjamin_id' => $data['penjamin_id'],
                ])
                : Pasien::whereKey($data['pasien_id'])->lockForUpdate()->firstOrFail();

            $aktif = Persalinan::whereIn('status', ['kala1', 'kala2', 'kala3', 'kala4'])->whereHas('kunjungan', fn ($q) => $q->where('pasien_id', $pasien->id))->exists();
            if ($aktif) {
                throw ValidationException::withMessages(['pasien_id' => 'Ibu masih tercatat dalam persalinan aktif.']);
            }

            $kunjungan = Kunjungan::daftarkan([
                'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $data['dokter_id'], 'penjamin_id' => $data['penjamin_id'],
                'keluhan' => $data['keluhan'], 'sumber' => 'vk',
            ], today());
            $kunjungan->update(['status' => 'diperiksa', 'dipanggil_at' => now()]);
            $kunjungan->persalinan()->create([
                'masuk_at' => now(), 'cara_datang' => $data['cara_datang'], 'rujukan_dari' => $data['rujukan_dari'] ?? null,
                'gravida' => $data['gravida'], 'para' => $data['para'], 'abortus' => $data['abortus'],
                'hpht' => $data['hpht'] ?? null, 'hpl' => Persalinan::hitungHpl($data['hpht'] ?? null),
                'ketuban' => $data['ketuban'], 'ketuban_pecah_at' => $data['ketuban'] === 'pecah' ? now() : null,
                'status' => 'kala1', 'penolong_id' => auth()->user()->hasRole('bidan', 'dokter') ? auth()->id() : null,
            ]);
            Notif::peran(['bidan', 'dokter'], 'persalinan', 'Ibu bersalin datang: '.$pasien->nama, [
                'pesan' => $data['keluhan'].' · G'.$data['gravida'].'P'.$data['para'].'A'.$data['abortus'].($data['ketuban'] === 'pecah' ? ' · ketuban pecah' : ''),
                'url' => route('persalinan.show', $kunjungan->persalinan), 'level' => 'penting',
            ]);

            return $kunjungan;
        });

        return redirect()->route('persalinan.show', $kunjungan->persalinan)
            ->with('success', "Ibu {$kunjungan->pasien->nama} masuk ruang bersalin ({$kunjungan->pasien->no_rm}). Catat observasi partograf pertama.");
    }

    public function show(Persalinan $persalinan): View
    {
        $persalinan->load(['kunjungan.pasien', 'kunjungan.dokter', 'kunjungan.penjamin', 'observasis.petugas', 'bayis.pasien', 'penolong']);

        return view('persalinan.show', ['p' => $persalinan, 'k' => $persalinan->kunjungan]);
    }

    public function obstetri(Request $request, Persalinan $persalinan): RedirectResponse
    {
        $data = $request->validate([
            'gravida' => 'required|integer|between:1,20',
            'para' => 'required|integer|between:0,20|lt:gravida',
            'abortus' => 'required|integer|between:0,20',
            'hpht' => 'nullable|date|before:today',
            'ketuban' => 'required|in:utuh,pecah',
            'ketuban_pecah_at' => 'nullable|required_if:ketuban,pecah|date|before_or_equal:now',
            'kala1_at' => ['nullable', 'date', 'before_or_equal:now', $persalinan->lengkap_at ? 'before_or_equal:'.$persalinan->lengkap_at->toDateTimeString() : 'date'],
        ], ['para.lt' => 'Para harus lebih kecil dari gravida.', 'ketuban_pecah_at.required_if' => 'Isi waktu ketuban pecah.',
            'kala1_at.before_or_equal' => 'Waktu mulai kala I tidak boleh setelah pembukaan lengkap.'], ['hpht' => 'HPHT']);
        $persalinan->update($data + ['kala1_at' => $data['kala1_at'] ?? null, 'hpl' => Persalinan::hitungHpl($data['hpht'] ?? null), 'ketuban_pecah_at' => $data['ketuban'] === 'pecah' ? $data['ketuban_pecah_at'] : null]);

        return back()->with('success', 'Data obstetri disimpan.');
    }

    /** Satu baris observasi partograf (kala I–II) atau pemantauan kala IV (TD, nadi, kontraksi uterus, perdarahan). */
    public function observasi(Request $request, Persalinan $persalinan): RedirectResponse
    {
        $this->pastikanAktif($persalinan);
        $data = $request->validate([
            'waktu' => 'required|date|before_or_equal:now|after_or_equal:'.$persalinan->masuk_at->subHours(24)->toDateTimeString(),
            'djj' => 'nullable|integer|between:50,220',
            'pembukaan' => 'nullable|integer|between:0,10',
            'penurunan' => 'nullable|integer|between:0,5',
            'his_per_10' => 'nullable|integer|between:0,10',
            'his_detik' => 'nullable|integer|between:0,120',
            'air_ketuban' => 'nullable|in:'.implode(',', array_keys(Persalinan::AIR_KETUBAN)),
            'molase' => 'nullable|integer|between:0,3',
            'td_sistolik' => 'nullable|integer|between:40,300',
            'td_diastolik' => 'nullable|integer|between:20,200',
            'nadi' => 'nullable|integer|between:20,250',
            'suhu' => 'nullable|numeric|between:30,43',
            'kontraksi_uterus' => 'nullable|in:baik,lembek',
            'perdarahan_ml' => 'nullable|integer|between:0,5000',
            'catatan' => 'nullable|string|max:255',
        ], [], ['djj' => 'DJJ', 'his_per_10' => 'his / 10 menit', 'his_detik' => 'lama his', 'td_sistolik' => 'sistolik', 'td_diastolik' => 'diastolik']);
        if (collect($data)->except(['waktu', 'catatan'])->filter(fn ($v) => $v !== null && $v !== '')->isEmpty()) {
            throw ValidationException::withMessages(['djj' => 'Isi minimal satu hasil observasi.']);
        }
        $terakhir = $persalinan->observasis()->whereNotNull('pembukaan')->reorder('waktu', 'desc')->value('pembukaan');
        if (isset($data['pembukaan']) && $terakhir !== null && $data['pembukaan'] < $terakhir && blank($data['catatan'] ?? null)) {
            throw ValidationException::withMessages(['pembukaan' => "Pembukaan lebih kecil dari observasi sebelumnya ({$terakhir} cm). Tulis catatan bila memang benar."]);
        }

        $persalinan->observasis()->create($data + ['petugas_id' => auth()->id()]);
        $persalinan->load('observasis');

        // Pembukaan lengkap otomatis memulai kala II
        if (($data['pembukaan'] ?? null) === 10 && $persalinan->status === 'kala1') {
            $persalinan->update(['status' => 'kala2', 'lengkap_at' => $data['waktu']]);
        }
        $bahaya = $persalinan->tandaBahaya();
        if ($bahaya) {
            Notif::peran(['bidan', 'dokter'], 'persalinan', 'Tanda bahaya persalinan: '.$persalinan->kunjungan->pasien->nama, [
                'pesan' => implode(' · ', $bahaya), 'url' => route('persalinan.show', $persalinan), 'level' => 'darurat',
            ]);
        }

        return back()->with($bahaya ? 'error' : 'success', $bahaya ? 'Observasi disimpan. Tanda bahaya: '.implode(', ', $bahaya).'.' : 'Observasi disimpan.');
    }

    public function hapusObservasi(Persalinan $persalinan, PersalinanObservasi $observasi): RedirectResponse
    {
        abort_unless($observasi->persalinan_id === $persalinan->id, 404);
        $this->pastikanAktif($persalinan);
        abort_unless($observasi->petugas_id === auth()->id() || auth()->user()->role === 'admin', 403, 'Hanya petugas yang mencatat yang dapat menghapus.');
        abort_if($observasi->created_at->lt(now()->subHour()), 422, 'Observasi lebih dari 1 jam tidak dapat dihapus; tambahkan koreksi.');
        $observasi->delete();

        return back()->with('success', 'Observasi dihapus.');
    }

    /** Catat kejadian tahapan: pembukaan lengkap (kala II), plasenta lahir (kala III → IV). Bayi lahir dicatat lewat form bayi. */
    public function kala(Request $request, Persalinan $persalinan): RedirectResponse
    {
        $this->pastikanAktif($persalinan);
        $data = $request->validate([
            'kejadian' => 'required|in:lengkap,plasenta',
            'waktu' => 'required|date|before_or_equal:now|after_or_equal:'.$persalinan->masuk_at->toDateTimeString(),
            'plasenta_lengkap' => 'nullable|boolean',
            'laserasi' => 'nullable|integer|between:0,4',
            'perdarahan_ml' => 'nullable|integer|between:0,5000',
        ]);

        if ($data['kejadian'] === 'lengkap') {
            abort_unless($persalinan->status === 'kala1', 422, 'Kala II sudah dicatat.');
            $persalinan->update(['status' => 'kala2', 'lengkap_at' => $data['waktu']]);

            return back()->with('success', 'Pembukaan lengkap — kala II dimulai.');
        }

        if ($persalinan->status !== 'kala3') {
            throw ValidationException::withMessages(['kejadian' => 'Plasenta dicatat setelah bayi lahir (kala III).']);
        }
        if ($request->date('waktu')->lt($persalinan->lahir_at)) {
            throw ValidationException::withMessages(['waktu' => 'Waktu plasenta lahir tidak boleh sebelum bayi lahir.']);
        }
        $persalinan->update([
            'status' => 'kala4', 'plasenta_at' => $data['waktu'], 'plasenta_lengkap' => (bool) ($data['plasenta_lengkap'] ?? false),
            'laserasi' => $data['laserasi'] ?? null, 'perdarahan_ml' => $data['perdarahan_ml'] ?? null,
        ]);
        if (! ($data['plasenta_lengkap'] ?? false) || (int) ($data['perdarahan_ml'] ?? 0) >= 500) {
            Notif::peran(['bidan', 'dokter'], 'persalinan', 'Waspada perdarahan pascasalin: '.$persalinan->kunjungan->pasien->nama, [
                'pesan' => (($data['plasenta_lengkap'] ?? false) ? '' : 'Plasenta tidak lengkap · ').'Perdarahan '.((int) ($data['perdarahan_ml'] ?? 0)).' ml',
                'url' => route('persalinan.show', $persalinan), 'level' => 'darurat',
            ]);
        }

        return back()->with('success', 'Plasenta lahir — kala IV: pantau TD, nadi, kontraksi uterus & perdarahan tiap 15 menit (jam ke-1) dan 30 menit (jam ke-2).');
    }

    /** Bayi lahir: data bayi dicatat, bayi lahir hidup didaftarkan sebagai pasien baru (nama "By. Ny. …"), persalinan masuk kala III. */
    public function bayi(Request $request, Persalinan $persalinan): RedirectResponse
    {
        $this->pastikanAktif($persalinan);
        $data = $request->validate([
            'lahir_at' => 'required|date|before_or_equal:now|after_or_equal:'.$persalinan->masuk_at->toDateTimeString(),
            'jenis_kelamin' => 'required|in:L,P',
            'keadaan' => 'required|in:'.implode(',', array_keys(PersalinanBayi::KEADAAN)),
            'jenis_persalinan' => 'required|in:'.implode(',', array_keys(Persalinan::JENIS)),
            'berat_gram' => 'nullable|required_if:keadaan,hidup|integer|between:300,7000',
            'panjang_cm' => 'nullable|numeric|between:20,65',
            'lingkar_kepala_cm' => 'nullable|numeric|between:20,45',
            'apgar_1' => 'nullable|required_if:keadaan,hidup|integer|between:0,10',
            'apgar_5' => 'nullable|required_if:keadaan,hidup|integer|between:0,10',
            'imd' => 'nullable|boolean',
            'vit_k' => 'nullable|boolean',
            'hb0' => 'nullable|boolean',
            'salep_mata' => 'nullable|boolean',
            'kelainan' => 'nullable|string|max:255',
        ], ['berat_gram.required_if' => 'Isi berat lahir.', 'apgar_1.required_if' => 'Isi APGAR menit ke-1.', 'apgar_5.required_if' => 'Isi APGAR menit ke-5.'],
            ['berat_gram' => 'berat lahir', 'apgar_1' => 'APGAR 1', 'apgar_5' => 'APGAR 5']);

        $bayi = DB::transaction(function () use ($persalinan, $data): PersalinanBayi {
            $p = Persalinan::whereKey($persalinan->id)->lockForUpdate()->firstOrFail();
            $ibu = $p->kunjungan->pasien;
            $urutan = $p->bayis()->count() + 1;
            $pasienBayi = $data['keadaan'] === 'hidup' ? Pasien::create([
                'no_rm' => Pasien::nextNoRm(), 'nama' => 'By. Ny. '.$ibu->nama.($urutan > 1 ? ' '.$urutan : ''), 'jenis_kelamin' => $data['jenis_kelamin'],
                'tanggal_lahir' => substr($data['lahir_at'], 0, 10), 'tempat_lahir' => Outlet::aktif()->nama,
                'no_kk' => $ibu->no_kk, 'alamat' => $ibu->alamat, 'telepon' => $ibu->telepon, 'penjamin_id' => $ibu->penjamin_id,
            ]) : null;
            $bayi = $p->bayis()->create(collect($data)->except('jenis_persalinan')->all() + [
                'urutan' => $urutan, 'pasien_id' => $pasienBayi?->id,
                'imd' => (bool) ($data['imd'] ?? false), 'vit_k' => (bool) ($data['vit_k'] ?? false),
                'hb0' => (bool) ($data['hb0'] ?? false), 'salep_mata' => (bool) ($data['salep_mata'] ?? false),
            ]);
            $p->update(['jenis_persalinan' => $data['jenis_persalinan']] + ($urutan === 1 ? [
                'status' => 'kala3', 'lahir_at' => $data['lahir_at'], 'lengkap_at' => $p->lengkap_at ?? $data['lahir_at'],
                'penolong_id' => $p->penolong_id ?? auth()->id(),
            ] : []));

            return $bayi;
        });

        if ($bayi->asfiksia() || $bayi->keadaan === 'meninggal' || $bayi->kategoriBerat() === 'BBLR') {
            Notif::peran(['dokter', 'bidan'], 'persalinan', 'Bayi perlu perhatian: '.($bayi->pasien?->nama ?? 'bayi Ny. '.$persalinan->kunjungan->pasien->nama), [
                'pesan' => collect([$bayi->keadaan === 'meninggal' ? 'Lahir mati' : null, $bayi->asfiksia(), $bayi->kategoriBerat() === 'BBLR' ? 'BBLR '.$bayi->berat_gram.' g' : null])->filter()->join(' · '),
                'url' => route('persalinan.show', $persalinan), 'level' => 'darurat',
            ]);
        }

        return back()->with('success', $bayi->pasien
            ? "Bayi lahir dicatat & didaftarkan sebagai pasien {$bayi->pasien->nama} (RM {$bayi->pasien->no_rm}). Lanjutkan manajemen aktif kala III."
            : 'Data bayi dicatat. Lanjutkan manajemen kala III.');
    }

    /** Akhiri pemantauan VK: ibu ke nifas/rawat inap/pulang, atau dirujuk (boleh dari kala mana pun). */
    public function selesai(Request $request, Persalinan $persalinan): RedirectResponse
    {
        $this->pastikanAktif($persalinan);
        $data = $request->validate([
            'disposisi' => 'required|in:'.implode(',', array_keys(Persalinan::DISPOSISI)),
            'keadaan_ibu' => 'required|in:'.implode(',', array_keys(Persalinan::KEADAAN_IBU)),
            'jenis_penolong' => 'nullable|in:'.implode(',', array_keys(Persalinan::JENIS_PENOLONG)),
            'catatan' => 'nullable|required_if:disposisi,rujuk,meninggal|string|max:500',
        ], ['catatan.required_if' => 'Isi keterangan (tujuan & alasan rujukan / waktu & sebab kematian).']);

        $rujuk = $data['disposisi'] === 'rujuk';
        if (! $rujuk && $persalinan->status !== 'kala4') {
            throw ValidationException::withMessages(['disposisi' => 'Persalinan diakhiri setelah plasenta lahir dan pemantauan kala IV; bila tidak dapat dilanjutkan pilih "Dirujuk".']);
        }
        if ($data['disposisi'] === 'meninggal' && $data['keadaan_ibu'] !== 'meninggal') {
            $data['keadaan_ibu'] = 'meninggal';
        }
        $persalinan->update($data + ['status' => $rujuk ? 'rujuk' : 'selesai', 'selesai_at' => now()]);

        if ($data['disposisi'] === 'rawat_inap' && Outlet::aktif()->rawat_inap) {
            return redirect()->route('rawat-inap.create', ['kunjungan_id' => $persalinan->kunjungan_id])->with('success', 'Persalinan selesai. Lanjutkan admisi rawat inap.');
        }

        return redirect()->route('pemeriksaan.edit', $persalinan->kunjungan_id)
            ->with('success', 'Persalinan ditutup ('.Persalinan::DISPOSISI[$data['disposisi']].'). Lengkapi diagnosa & tindakan lalu selesaikan pemeriksaan untuk tagihan.');
    }

    public function cetak(Persalinan $persalinan): View
    {
        $persalinan->load(['kunjungan.pasien', 'kunjungan.dokter', 'observasis', 'bayis.pasien', 'penolong']);

        return view('persalinan.cetak', ['p' => $persalinan, 'k' => $persalinan->kunjungan, 'klinik' => Outlet::aktif()->identitas()]);
    }

    private function pastikanAktif(Persalinan $persalinan): void
    {
        if (! $persalinan->aktif()) {
            throw ValidationException::withMessages(['status' => 'Persalinan sudah ditutup.']);
        }
    }
}
