<?php

namespace App\Http\Controllers;

use App\Http\Middleware\OutletAktif;
use App\Models\Kunjungan;
use App\Models\Organisasi;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\SinkronAntrean;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Kelola outlet (klinik) di bawah organisasi, termasuk setelan & kredensial integrasi per outlet. */
class OutletController extends Controller
{
    public function index()
    {
        $outlets = Outlet::with('organisasi')->withCount('users')->orderBy('kode')->get();
        $statistik = [
            'pasien' => Pasien::semuaOutlet()->selectRaw('outlet_id, COUNT(*) n')->groupBy('outlet_id')->pluck('n', 'outlet_id'),
            'kunjungan' => Kunjungan::semuaOutlet()->whereDate('tanggal', today())->hadir()
                ->selectRaw('outlet_id, COUNT(*) n')->groupBy('outlet_id')->pluck('n', 'outlet_id'),
        ];

        return view('outlet.index', ['outlets' => $outlets, 'statistik' => $statistik, 'organisasi' => Organisasi::utama()]);
    }

    public function create()
    {
        return view('outlet.form', ['outlet' => new Outlet(['jenis_klinik' => 'pratama', 'is_active' => true]), 'tab' => 'profil']);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $outlet = new Outlet($data + ['organisasi_id' => Organisasi::utama()->id]);
        $outlet->pengaturan = $this->setelan($request);
        $outlet->simpanKredensial($request->input('kredensial', []));
        $outlet->save();
        $this->simpanLogo($request, $outlet);
        $token = $this->aturTokenSinkron($request, $outlet);

        return redirect()->route('outlet.edit', [$outlet, 'tab' => $token ? 'hibrid' : 'profil'])->with('token_sinkron', $token)
            ->with('success', "Outlet {$outlet->kode} — {$outlet->nama} dibuat. Lengkapi setelan dan tugaskan petugas.");
    }

    public function edit(Request $request, Outlet $outlet)
    {
        abort_unless($request->user()->bisaKelolaOutlet($outlet), 403, 'Anda bukan PIC outlet ini.');
        if ($request->user()->isAdminOutlet()) {
            return view('outlet.setelan-pic', ['outlet' => $outlet]);
        }
        $sinkron = [
            'tertunda' => SinkronAntrean::tertunda()->where('outlet_id', $outlet->id)->count(),
            'terakhir' => SinkronAntrean::where('outlet_id', $outlet->id)->max('terkirim_at'),
            'gagal' => SinkronAntrean::tertunda()->where('outlet_id', $outlet->id)->where('percobaan', '>', 0)->count(),
            'tarik' => DB::table('sinkron_kursors')->max('ditarik_at'),
            'tarik_dilewati' => (int) DB::table('sinkron_kursors')->sum('dilewati'),
            'galat' => SinkronAntrean::tertunda()->where('outlet_id', $outlet->id)->whereNotNull('galat')->latest('updated_at')->value('galat'),
        ];

        return view('outlet.form', ['outlet' => $outlet, 'tab' => $request->query('tab', 'profil'), 'sinkron' => $sinkron]);
    }

    public function update(Request $request, Outlet $outlet)
    {
        abort_unless($request->user()->bisaKelolaOutlet($outlet), 403, 'Anda bukan PIC outlet ini.');
        if ($request->user()->isAdminOutlet()) {
            return $this->updateOlehPic($request, $outlet);
        }
        $data = $this->validated($request, $outlet);
        if ($outlet->id === Outlet::aktif()->id && ! $data['is_active']) {
            return back()->with('error', 'Outlet yang sedang Anda buka tidak dapat dinonaktifkan. Pindah ke outlet lain terlebih dahulu.');
        }
        $outlet->fill($data);
        // Digabung agar pengaturan dari halaman lain (mis. kwitansi) tidak ikut terhapus
        $outlet->pengaturan = array_merge($outlet->pengaturan ?? [], $this->setelan($request));
        $outlet->simpanKredensial($request->input('kredensial', []));
        $outlet->save();
        $this->simpanLogo($request, $outlet);
        $token = $this->aturTokenSinkron($request, $outlet);

        return redirect()->route('outlet.edit', [$outlet, 'tab' => $token ? 'hibrid' : $request->input('tab', 'profil')])
            ->with('token_sinkron', $token)->with('success', 'Outlet diperbarui.');
    }

    /**
     * Admin Outlet (PIC): hanya kontak, logo, dan setelan operasional. Kode, nama, jenis, layanan, status, kredensial integrasi,
     * hibrid, markup apotek, dan kewajiban asesmen tetap ditetapkan administrator pusat.
     */
    private function updateOlehPic(Request $request, Outlet $outlet)
    {
        $data = $request->validate([
            'alamat' => 'nullable|string|max:255',
            'telepon' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024|dimensions:max_width=2000,max_height=2000',
            'hapus_logo' => 'boolean',
            'setelan.biaya_admin' => 'required|numeric|min:0',
            'setelan.catatan_invoice' => 'nullable|string|max:255',
            'setelan.jam_buka' => 'nullable|date_format:H:i',
            'setelan.jam_tutup' => 'nullable|date_format:H:i|after:setelan.jam_buka',
            'setelan.booking_maks_hari' => 'nullable|integer|min:1|max:90',
        ], [], ['setelan.biaya_admin' => 'biaya administrasi', 'setelan.jam_tutup' => 'jam tutup', 'setelan.booking_maks_hari' => 'booking maksimal']);

        $in = $data['setelan'];
        $outlet->fill(collect($data)->only(['alamat', 'telepon', 'email'])->all());
        $outlet->pengaturan = array_merge($outlet->pengaturan ?? [], [
            'biaya_admin' => (float) $in['biaya_admin'],
            'catatan_invoice' => $in['catatan_invoice'] ?? null,
            'jam_buka' => $in['jam_buka'] ?? null,
            'jam_tutup' => $in['jam_tutup'] ?? null,
            'modul_booking' => $request->boolean('setelan.modul_booking'),
            'booking_maks_hari' => (int) ($in['booking_maks_hari'] ?? 14) ?: 14,
        ]);
        $outlet->save();
        $this->simpanLogo($request, $outlet);

        return redirect()->route('outlet.edit', $outlet)->with('success', 'Setelan outlet diperbarui.');
    }

    /** Ganti outlet yang sedang dibuka pengguna (switcher di topbar). */
    public function pilih(Request $request)
    {
        if ($request->input('outlet_id') === 'pusat') {
            abort_unless($request->user()->bisaModePusat(), 403, 'Mode Pusat hanya untuk administrator / manajer dengan lebih dari satu outlet.');
            $request->session()->put(OutletAktif::SESI_PUSAT, true);

            return redirect()->route('erp.dashboard', ['outlet' => 'semua'])->with('success', 'Sekarang di tampilan Pusat — manajemen gabungan semua outlet.');
        }

        $outlet = Outlet::findOrFail($request->integer('outlet_id'));
        abort_unless($request->user()->bolehAksesOutlet($outlet), 403, 'Anda tidak ditugaskan di outlet ini.');
        $request->session()->put(OutletAktif::SESI, $outlet->id);
        $request->session()->put(OutletAktif::SESI_PUSAT, false);

        return redirect()->route('dashboard')->with('success', "Sekarang bekerja di outlet {$outlet->kode} — {$outlet->nama}.");
    }

    private function validated(Request $request, ?Outlet $outlet = null): array
    {
        $data = $request->validate([
            'kode' => ['required', 'alpha_num', 'max:5', Rule::unique('outlets', 'kode')->ignore($outlet)],
            'nama' => 'required|string|max:100',
            'jenis_klinik' => ['required', Rule::in(array_keys(Outlet::JENIS))],
            'rawat_inap' => 'boolean',
            'layanan' => 'array',
            'layanan.*' => Rule::in(array_keys(Outlet::LAYANAN)),
            'kapasitas_tt' => 'nullable|integer|min:1|max:500',
            'alamat' => 'nullable|string|max:255',
            'telepon' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'kode_faskes_bpjs' => 'nullable|string|max:20',
            'ss_org_id' => 'nullable|string|max:64',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024|dimensions:max_width=2000,max_height=2000',
            'hapus_logo' => 'boolean',
            'setelan.biaya_admin' => 'required|numeric|min:0',
            'setelan.catatan_invoice' => 'nullable|string|max:255',
            'setelan.jam_buka' => 'nullable|date_format:H:i',
            'setelan.booking_maks_hari' => 'nullable|integer|min:1|max:90',
            'setelan.markup_apotek' => 'nullable|numeric|min:0|max:100',
            'setelan.jam_tutup' => 'nullable|date_format:H:i|after:setelan.jam_buka',
            'kredensial.bpjs.mode' => 'nullable|in:simulasi,dev,prod',
            'kredensial.bpjs.*' => 'nullable|string|max:255',
            'kredensial.bpjs.pcare_url' => ['nullable', 'url:https', 'max:255', 'regex:/pcare-rest/i'],
            'kredensial.bpjs.antrol_url' => ['nullable', 'url:https', 'max:255', 'regex:/antreanfktp/i'],
            'kredensial.satusehat.mode' => 'nullable|in:simulasi,staging,prod',
            'kredensial.satusehat.*' => 'nullable|string|max:255',
        ], [
            'kredensial.bpjs.pcare_url.url' => 'API URL harus diawali https://.',
            'kredensial.bpjs.antrol_url.url' => 'API URL harus diawali https://.',
            'kredensial.bpjs.antrol_url.regex' => "Antrol API URL tidak dikenali. Periksa ejaan: harus memuat 'antreanfktp'. Kosongkan untuk memakai URL bawaan.",
            'kredensial.bpjs.pcare_url.regex' => 'PCare API URL tidak dikenali. Kosongkan untuk memakai URL bawaan.',
        ], [
            'nama' => 'nama outlet', 'kode' => 'kode outlet', 'kapasitas_tt' => 'kapasitas TT',
            'kredensial.bpjs.pcare_url' => 'PCare API URL', 'kredensial.bpjs.antrol_url' => 'Antrol API URL',
            'setelan.biaya_admin' => 'biaya administrasi', 'setelan.jam_tutup' => 'jam tutup', 'setelan.markup_apotek' => 'markup apotek',
        ]);

        // Centang layanan (form baru) menentukan rawat inap; klien lama tetap boleh mengirim rawat_inap saja
        if ($request->has('layanan_form') || $request->has('layanan')) {
            $data['layanan'] = array_values(array_unique($data['layanan'] ?? []));
            $data['rawat_inap'] = in_array('rawat_inap', $data['layanan'], true);
        } else {
            $data['rawat_inap'] = $request->boolean('rawat_inap');
        }
        if (empty($data['layanan'] ?? true) && ! $data['rawat_inap']) {
            throw ValidationException::withMessages(['layanan' => 'Pilih minimal satu layanan.']);
        }
        if ($data['rawat_inap'] && empty($data['kapasitas_tt'])) {
            throw ValidationException::withMessages(['kapasitas_tt' => 'Isi jumlah tempat tidur untuk outlet rawat inap.']);
        }
        $data['is_active'] = $request->boolean('is_active');

        return collect($data)->except(['setelan', 'kredensial', 'logo', 'hapus_logo'])->all();
    }

    /** Tampilkan logo outlet. Publik agar bisa dipakai di halaman login & layar antrean. */
    public function logo(Outlet $outlet): StreamedResponse
    {
        abort_unless($outlet->logo_path && Storage::disk('local')->exists($outlet->logo_path), 404);

        return Storage::disk('local')->response($outlet->logo_path, null, ['Cache-Control' => 'public, max-age=604800']);
    }

    /** Ganti atau hapus logo outlet. File lama dihapus agar tidak menumpuk. */
    private function simpanLogo(Request $request, Outlet $outlet): void
    {
        $lama = $outlet->logo_path;
        if ($request->hasFile('logo')) {
            $outlet->logo_path = $request->file('logo')->store('logo-outlet', 'local');
        } elseif ($request->boolean('hapus_logo')) {
            $outlet->logo_path = null;
        } else {
            return;
        }
        $outlet->save();
        if ($lama && $lama !== $outlet->logo_path) {
            Storage::disk('local')->delete($lama);
        }
    }

    /**
     * Hibrid aktif tanpa token (atau diminta token baru) → buat token koneksi server lokal; hibrid dimatikan → token dicabut.
     * Mengembalikan token teks asli untuk ditampilkan sekali.
     */
    private function aturTokenSinkron(Request $request, Outlet $outlet): ?string
    {
        if (! $outlet->isHibrid()) {
            if ($outlet->sinkron_token) {
                $outlet->forceFill(['sinkron_token' => null, 'sinkron_token_at' => null])->save();
            }

            return null;
        }

        return ! $outlet->sinkron_token || $request->boolean('token_baru') ? $outlet->buatTokenSinkron() : null;
    }

    private function setelan(Request $request): array
    {
        $in = $request->input('setelan', []);

        return [
            'biaya_admin' => (float) ($in['biaya_admin'] ?? 0),
            'catatan_invoice' => $in['catatan_invoice'] ?? null,
            'jam_buka' => $in['jam_buka'] ?? null,
            'jam_tutup' => $in['jam_tutup'] ?? null,
            'modul_bpjs' => $request->boolean('setelan.modul_bpjs'),
            'modul_antrol' => $request->boolean('setelan.modul_antrol'),
            'modul_satusehat' => $request->boolean('setelan.modul_satusehat'),
            'modul_jkn' => $request->boolean('setelan.modul_jkn'),
            'modul_booking' => $request->boolean('setelan.modul_booking'),
            'asesmen_wajib' => $request->boolean('setelan.asesmen_wajib'),
            'booking_maks_hari' => (int) ($in['booking_maks_hari'] ?? 14) ?: 14,
            'hibrid' => $request->boolean('setelan.hibrid'),
            'markup_apotek' => round((float) ($in['markup_apotek'] ?? 0), 2),
        ];
    }
}
