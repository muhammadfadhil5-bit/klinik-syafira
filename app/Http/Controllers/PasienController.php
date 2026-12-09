<?php

namespace App\Http\Controllers;

use App\Models\Pasien;
use App\Models\Penjamin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        $pasien->load(['penjamin', 'odontogramTerakhir.kunjungan', 'kunjungans' => fn ($q) => $q->with(['poli', 'dokter', 'diagnosas.icd10', 'pemeriksaan', 'rujukan'])]);
        return view('pasien.show', compact('pasien'));
    }

    public function edit(Pasien $pasien)
    {
        return view('pasien.form', ['pasien' => $pasien, 'penjamins' => Penjamin::active()->get(), 'from' => null]);
    }

    public function update(Request $request, Pasien $pasien)
    {
        $pasien->update($this->validated($request, $pasien));
        return redirect()->route('pasien.show', $pasien)->with('success', 'Data pasien diperbarui.');
    }

    public function kartu(Pasien $pasien)
    {
        return view('pasien.kartu', compact('pasien'));
    }

    private function validated(Request $request, ?Pasien $pasien = null): array
    {
        $isBpjs = \App\Models\Penjamin::find($request->penjamin_id)?->jenis === 'bpjs';
        return $request->validate([
            'nik' => ['nullable', 'digits:16', \Illuminate\Validation\Rule::unique('pasiens', 'nik')->where('outlet_id', \App\Models\Outlet::aktif()->id)->ignore($pasien)],
            'nama' => 'required|string|max:100',
            'jenis_kelamin' => 'required|in:L,P',
            'tempat_lahir' => 'nullable|string|max:50',
            'tanggal_lahir' => 'required|date|before_or_equal:today',
            'golongan_darah' => 'nullable|in:A,B,AB,O',
            'agama' => 'nullable|string|max:20',
            'pekerjaan' => 'nullable|string|max:50',
            'status_nikah' => 'nullable|string|max:20',
            'alamat' => 'nullable|string|max:255',
            'telepon' => 'nullable|string|max:20',
            'penjamin_id' => 'required|exists:penjamins,id',
            'no_kartu' => $isBpjs ? 'required|digits:13' : 'nullable|string|max:30',
            'alergi' => 'nullable|string|max:255',
            'riwayat_penyakit' => 'nullable|string|max:1000',
            'riwayat_keluarga' => 'nullable|string|max:1000',
        ], ['no_kartu.required' => 'Nomor kartu BPJS wajib diisi untuk pasien BPJS.', 'no_kartu.digits' => 'Nomor kartu BPJS harus 13 digit.'],
           ['nik' => 'NIK', 'tanggal_lahir' => 'tanggal lahir', 'penjamin_id' => 'penjamin', 'no_kartu' => 'no. kartu']);
    }
}
