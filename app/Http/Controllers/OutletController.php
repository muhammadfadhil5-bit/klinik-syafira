<?php

namespace App\Http\Controllers;

use App\Http\Middleware\OutletAktif;
use App\Models\Organisasi;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Kunjungan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kelola outlet (klinik) di bawah organisasi, termasuk setelan & kredensial integrasi per outlet. */
class OutletController extends Controller
{
    public function index()
    {
        $outlets = Outlet::with('organisasi')->withCount('users')->orderBy('kode')->get();
        $statistik = [
            'pasien' => Pasien::semuaOutlet()->selectRaw('outlet_id, COUNT(*) n')->groupBy('outlet_id')->pluck('n', 'outlet_id'),
            'kunjungan' => Kunjungan::semuaOutlet()->whereDate('tanggal', today())->where('status', '!=', 'batal')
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
        return redirect()->route('outlet.edit', $outlet)->with('success', "Outlet {$outlet->kode} — {$outlet->nama} dibuat. Lengkapi setelan dan tugaskan petugas.");
    }

    public function edit(Request $request, Outlet $outlet)
    {
        return view('outlet.form', ['outlet' => $outlet, 'tab' => $request->query('tab', 'profil')]);
    }

    public function update(Request $request, Outlet $outlet)
    {
        $data = $this->validated($request, $outlet);
        if ($outlet->id === Outlet::aktif()->id && ! $data['is_active']) {
            return back()->with('error', 'Outlet yang sedang Anda buka tidak dapat dinonaktifkan. Pindah ke outlet lain terlebih dahulu.');
        }
        $outlet->fill($data);
        $outlet->pengaturan = $this->setelan($request);
        $outlet->simpanKredensial($request->input('kredensial', []));
        $outlet->save();

        return redirect()->route('outlet.edit', [$outlet, 'tab' => $request->input('tab', 'profil')])->with('success', 'Outlet diperbarui.');
    }

    /** Ganti outlet yang sedang dibuka pengguna (switcher di topbar). */
    public function pilih(Request $request)
    {
        $outlet = Outlet::findOrFail($request->integer('outlet_id'));
        abort_unless($request->user()->bolehAksesOutlet($outlet), 403, 'Anda tidak ditugaskan di outlet ini.');
        $request->session()->put(OutletAktif::SESI, $outlet->id);

        return redirect()->route('dashboard')->with('success', "Sekarang bekerja di outlet {$outlet->kode} — {$outlet->nama}.");
    }

    private function validated(Request $request, ?Outlet $outlet = null): array
    {
        $data = $request->validate([
            'kode' => ['required', 'alpha_num', 'max:5', Rule::unique('outlets', 'kode')->ignore($outlet)],
            'nama' => 'required|string|max:100',
            'jenis_klinik' => ['required', Rule::in(array_keys(Outlet::JENIS))],
            'rawat_inap' => 'boolean',
            'kapasitas_tt' => 'nullable|required_if:rawat_inap,1|integer|min:1|max:500',
            'alamat' => 'nullable|string|max:255',
            'telepon' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'kode_faskes_bpjs' => 'nullable|string|max:20',
            'ss_org_id' => 'nullable|string|max:64',
            'setelan.biaya_admin' => 'required|numeric|min:0',
            'setelan.catatan_invoice' => 'nullable|string|max:255',
            'setelan.jam_buka' => 'nullable|date_format:H:i',
            'setelan.jam_tutup' => 'nullable|date_format:H:i|after:setelan.jam_buka',
            'kredensial.bpjs.mode' => 'nullable|in:simulasi,dev,prod',
            'kredensial.bpjs.*' => 'nullable|string|max:255',
            'kredensial.satusehat.mode' => 'nullable|in:simulasi,staging,prod',
            'kredensial.satusehat.*' => 'nullable|string|max:255',
        ], ['kapasitas_tt.required_if' => 'Isi jumlah tempat tidur untuk outlet rawat inap.'], [
            'nama' => 'nama outlet', 'kode' => 'kode outlet', 'kapasitas_tt' => 'kapasitas TT',
            'setelan.biaya_admin' => 'biaya administrasi', 'setelan.jam_tutup' => 'jam tutup',
        ]);

        // Klinik utama selalu dapat memiliki rawat inap; klinik pratama juga boleh (rawat inap terbatas)
        $data['rawat_inap'] = $request->boolean('rawat_inap');
        $data['is_active'] = $request->boolean('is_active');
        return collect($data)->except(['setelan', 'kredensial'])->all();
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
            'modul_satusehat' => $request->boolean('setelan.modul_satusehat'),
            'modul_jkn' => $request->boolean('setelan.modul_jkn'),
        ];
    }
}
