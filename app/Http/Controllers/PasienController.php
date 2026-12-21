<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\PasienAlergi;
use App\Models\Penjamin;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PasienController extends Controller
{
    public function index(Request $request)
    {
        $pasiens = Pasien::with('penjamin')->withCount('kunjungans')
            ->cari($request->q)
            ->when($request->jk, fn ($q, $jk) => $q->where('jenis_kelamin', $jk))
            ->when($request->penjamin_id, fn ($q, $p) => $q->where('penjamin_id', $p))
            ->latest('id')->paginate(15)->withQueryString();

        return view('pasien.index', ['pasiens' => $pasiens, 'penjamins' => Penjamin::active()->get()]);
    }

    public function create(Request $request)
    {
        return view('pasien.form', [
            'pasien' => new Pasien(['jenis_kelamin' => 'L', 'penjamin_id' => Penjamin::where('jenis', 'umum')->value('id')]),
            'penjamins' => Penjamin::active()->get(),
            'from' => $request->from,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $pasien = DB::transaction(fn () => Pasien::create($data + ['no_rm' => Pasien::nextNoRm()]));

        if ($request->from === 'pendaftaran') {
            return redirect()->route('pendaftaran.index', ['pasien_id' => $pasien->id])
                ->with('success', "Pasien {$pasien->nama} terdaftar dengan No. RM {$pasien->no_rm}.");
        }

        return redirect()->route('pasien.show', $pasien)->with('success', "Pasien terdaftar dengan No. RM {$pasien->no_rm}.");
    }

    public function show(Pasien $pasien)
    {
        // Riwayat dibatasi 20 kunjungan terakhir; riwayat lengkap ada di modul rekam medis
        $pasien->load(['penjamin', 'odontogramTerakhir.kunjungan', 'kunjungans' => fn ($q) => $q->with(['poli', 'dokter', 'diagnosas.icd10', 'pemeriksaan', 'rujukan'])->limit(20)])
            ->loadCount('kunjungans');

        return view('pasien.show', compact('pasien'));
    }

    public function edit(Pasien $pasien)
    {
        return view('pasien.form', ['pasien' => $pasien, 'penjamins' => Penjamin::active()->get(), 'from' => null]);
    }

    public function update(Request $request, Pasien $pasien)
    {
        $belumLengkap = $pasien->perluDilengkapi();
        $pasien->update($this->validated($request, $pasien));
        $redirect = redirect()->route('pasien.show', $pasien)->with('success', 'Data pasien diperbarui.');

        if ($belumLengkap && ! $pasien->perluDilengkapi() && Outlet::aktif()->modul('satusehat')) {
            if ($pesan = $this->cariIhs($pasien)) {
                $redirect->with('warning', $pesan);
            }
        }

        return $redirect;
    }

    /** Sekali cari IHS setelah data pasien lama dilengkapi. Hasilnya hanya peringatan, tidak menghalangi. */
    private function cariIhs(Pasien $pasien): ?string
    {
        try {
            $ihs = app(SatuSehatService::class)->ihsPasien($pasien, null, $nama);
        } catch (SatuSehatException $e) {
            return $e->getMessage();
        }
        similar_text(mb_strtolower((string) $nama), mb_strtolower($pasien->nama), $mirip);
        if ($nama && $mirip < 60) {
            return "Nama di SATUSEHAT ({$nama}) jauh berbeda dari nama di data pasien. Periksa lagi NIK-nya.";
        }
        session()->flash('success', "Data pasien diperbarui. IHS ditemukan: {$ihs}.");

        return null;
    }

    public function kartu(Pasien $pasien)
    {
        return view('pasien.kartu', compact('pasien'));
    }

    public function tambahAlergi(Request $request, Pasien $pasien)
    {
        $data = $request->validate([
            'kategori' => ['required', Rule::in(array_keys(PasienAlergi::KATEGORI))],
            'kode' => ['required', 'string', Rule::unique('pasien_alergis', 'kode')->where('pasien_id', $pasien->id)],
            'nama' => 'required|string|max:200',
        ], ['kode.required' => 'Pilih alergen dari hasil pencarian.', 'kode.unique' => 'Alergi ini sudah tercatat.']);

        $obat = $data['kategori'] === 'medication';
        if ($obat ? ! preg_match('/^91\d{6}$/', $data['kode']) : ! isset(config('snomed_alergi')[$data['kode']])) {
            throw ValidationException::withMessages(['kode' => 'Kode tidak sesuai jenis alergen. Pilih dari hasil pencarian.']);
        }
        $pasien->alergis()->create(['nama' => $obat ? $data['nama'] : config('snomed_alergi')[$data['kode']],
            'sistem' => $obat ? 'kfa' : 'snomed', 'user_id' => auth()->id()] + $data);

        return back()->with('success', 'Alergi dicatat.');
    }

    public function hapusAlergi(Pasien $pasien, PasienAlergi $alergi)
    {
        abort_unless($alergi->pasien_id === $pasien->id, 404);
        $alergi->delete();

        return back()->with('success', 'Alergi dihapus dari aplikasi.');
    }

    private function validated(Request $request, ?Pasien $pasien = null): array
    {
        $isBpjs = Penjamin::find($request->penjamin_id)?->jenis === 'bpjs';

        return $request->validate([
            'nik' => ['nullable', 'digits:16', Rule::unique('pasiens', 'nik')->where('outlet_id', Outlet::aktif()->id)->ignore($pasien)],
            'nama' => 'required|string|max:100',
            'nama_kepala_keluarga' => 'nullable|string|max:100',
            'jenis_kelamin' => 'required|in:L,P',
            'tempat_lahir' => 'nullable|string|max:50',
            'tanggal_lahir' => 'required|date|before_or_equal:today',
            'agama' => 'nullable|string|max:20',
            'pekerjaan' => 'nullable|string|max:50',
            'status_nikah' => 'nullable|string|max:20',
            'alamat' => 'nullable|string|max:255',
            'telepon' => 'nullable|string|max:20',
            'penjamin_id' => 'required|exists:penjamins,id',
            'no_kartu' => $isBpjs ? 'required|digits:13' : 'nullable|string|max:30',
        ], ['no_kartu.required' => 'Nomor kartu BPJS wajib diisi untuk pasien BPJS.', 'no_kartu.digits' => 'Nomor kartu BPJS harus 13 digit.'],
            ['nik' => 'NIK', 'nama_kepala_keluarga' => 'nama kepala keluarga', 'tanggal_lahir' => 'tanggal lahir', 'penjamin_id' => 'penjamin', 'no_kartu' => 'no. kartu']);
    }
}
