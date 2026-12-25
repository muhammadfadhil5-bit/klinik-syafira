<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\PasienAlergi;
use App\Models\Penjamin;
use App\Models\RmeAkses;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
            'pasien' => new Pasien(['jenis_kelamin' => 'L', 'kewarganegaraan' => 'WNI', 'ktp_sama_domisili' => true]),
            'penjamins' => Penjamin::active()->get(),
            'from' => $request->from,
            'checkin' => $request->checkin,
        ]);
    }

    public function store(Request $request)
    {
        [$data, $kontak, $pekerjaan, $asuransis] = $this->validated($request);
        if (! $request->boolean('bukan_pasien_sama')) {
            $mirip = Pasien::mirip($data['nik'] ?? null, $data['nama'], $request->input('tanggal_lahir'));
            if ($mirip->isNotEmpty()) {
                throw ValidationException::withMessages(['pasien_mirip' => 'Pasien ini mungkin sudah terdaftar: '.$mirip->map(fn (Pasien $p) => "{$p->nama} ({$p->no_rm})")->implode(', ').'. Pakai data yang lama, atau centang "Bukan orang yang sama" untuk tetap menyimpan.']);
            }
        }
        $pasien = DB::transaction(function () use ($data, $kontak, $pekerjaan, $asuransis, $request) {
            $pasien = Pasien::create($data + ['no_rm' => Pasien::nextNoRm(), 'kepesertaan_lengkap_at' => now()]);
            $this->simpanAnak($pasien, $kontak, $pekerjaan, $asuransis, $request);

            return $pasien;
        });

        return $this->selesai($request, $pasien, "Pasien {$pasien->nama} terdaftar dengan No. RM {$pasien->no_rm}.");
    }

    /** Pasien yang mirip dengan isian Peserta Baru, untuk diperingatkan selagi petugas mengetik. */
    public function mirip(Request $request): JsonResponse
    {
        return response()->json(Pasien::mirip($request->query('nik'), $request->query('nama'), $request->query('tanggal_lahir'))
            ->map(fn (Pasien $p) => ['id' => $p->id, 'umur' => $p->umur, 'no_rm' => $p->no_rm, 'nama' => $p->nama, 'lahir' => $p->tanggal_lahir?->translatedFormat('d M Y'), 'alamat' => $p->alamat,
                'url' => $request->query('from') === 'pendaftaran' ? route('pendaftaran.index', ['pasien_id' => $p->id]) : route('pasien.show', $p)])->values());
    }

    public function show(Pasien $pasien)
    {
        // Riwayat dibatasi 20 kunjungan terakhir; riwayat lengkap ada di modul rekam medis
        $pasien->load(['penjamin', 'odontogramTerakhir.kunjungan', 'kunjungans' => fn ($q) => $q->with(['poli', 'dokter', 'diagnosas.icd10', 'pemeriksaan', 'rujukan'])->limit(20)])
            ->loadCount('kunjungans');

        return view('pasien.show', compact('pasien'));
    }

    public function edit(Request $request, Pasien $pasien)
    {
        $pasien->load(['kontakDarurat', 'kontakPekerjaan', 'asuransis', 'dokumens']);

        return view('pasien.form', ['pasien' => $pasien, 'penjamins' => Penjamin::active()->get(), 'from' => $request->from, 'checkin' => $request->checkin]);
    }

    public function update(Request $request, Pasien $pasien)
    {
        $belumLengkap = $pasien->perluDilengkapi();
        [$data, $kontak, $pekerjaan, $asuransis] = $this->validated($request, $pasien);
        DB::transaction(function () use ($pasien, $data, $kontak, $pekerjaan, $asuransis, $request) {
            $pasien->update($data + ['kepesertaan_lengkap_at' => $pasien->kepesertaan_lengkap_at ?? now()]);
            $this->simpanAnak($pasien, $kontak, $pekerjaan, $asuransis, $request);
        });
        $redirect = $this->selesai($request, $pasien, 'Data pasien diperbarui.');

        if ($belumLengkap && ! $pasien->perluDilengkapi() && Outlet::aktif()->modul('satusehat')) {
            if ($pesan = $this->cariIhs($pasien)) {
                $redirect->with('warning', $pesan);
            }
        }

        return $redirect;
    }

    /** Tujuan setelah Submit: kartu (Submit & Print), kembali ke Pendaftaran (D3), atau halaman pasien. */
    private function selesai(Request $request, Pasien $pasien, string $pesan)
    {
        if ($request->boolean('cetak')) {
            return redirect()->route('pasien.kartu', $pasien)->with('success', $pesan);
        }
        if ($request->from === 'pendaftaran') {
            $arah = $request->filled('checkin') ? ['checkin' => $request->checkin] : ['pasien_id' => $pasien->id];

            return redirect()->route('pendaftaran.index', $arah)->with('success', $pesan);
        }

        return redirect()->route('pasien.show', $pasien)->with('success', $pesan);
    }

    /** Foto dokumen hanya lewat rute ber-login, dan setiap kali dilihat dicatat di jejak akses RM. */
    public function dokumen(Pasien $pasien, string $jenis)
    {
        $dok = $pasien->dokumens()->where('jenis', $jenis)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($dok->path), 404);
        RmeAkses::catat($pasien->id, 'lihat_dokumen');

        return Storage::disk('local')->response($dok->path, null, ['Cache-Control' => 'private, no-store']);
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

    /**
     * Validasi Kepesertaan (spec Kepesertaan D8): NIK wajib, kecuali bayi/anak (NIK Ibu + urutan kelahiran)
     * dan WNA tanpa NIK (paspor/KITAS).
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>, 3: array<int, array<string, mixed>>}
     */
    private function validated(Request $request, ?Pasien $pasien = null): array
    {
        $request->merge(['paspor' => strtoupper(trim((string) $request->paspor)) ?: null]);
        $wna = $request->kewarganegaraan === 'WNA';
        $tanpaNik = blank($request->nik);
        $outlet = Outlet::aktif()->id;
        $cfg = fn (string $k) => Rule::in(config("kepesertaan.{$k}"));
        $kelurahan = Rule::exists('wilayahs', 'kode')->where('tingkat', 'kelurahan');
        $kb = (int) config('kepesertaan.dokumen_maks_kb');

        $rules = [
            'nik' => [Rule::requiredIf(! $wna && blank($request->nik_ibu)), 'nullable', 'digits:16', Rule::unique('pasiens', 'nik')->where('outlet_id', $outlet)->ignore($pasien)],
            'nik_ibu' => [Rule::requiredIf(! $wna && $tanpaNik), 'nullable', 'digits:16'],
            'nik_ayah' => 'nullable|digits:16',
            'paspor' => [Rule::requiredIf($wna && $tanpaNik), 'nullable', 'regex:/^[A-Z]{3}[A-Z0-9]{3,}$/'],
            'urutan_kelahiran' => [Rule::requiredIf(filled($request->nik_ibu) && $tanpaNik), 'nullable', 'integer', 'between:0,9'],
            'kewarganegaraan' => 'required|in:WNI,WNA',
            'ihs_number' => ['nullable', 'string', 'max:20'],
            'negara' => [Rule::requiredIf($wna), 'nullable', 'alpha', 'size:3'],
            'nama' => 'required|string|max:100',
            'nama_kepala_keluarga' => 'nullable|string|max:100',
            'rk_no' => 'nullable|string|max:30',
            'alamat_kk' => 'nullable|string|max:255',
            'jenis_kelamin' => 'required|in:L,P',
            'tempat_lahir' => 'nullable|string|max:50',
            'tanggal_lahir' => 'required|date|before_or_equal:today',
            'golongan_darah' => ['nullable', $cfg('golongan_darah')],
            'rhesus' => ['nullable', $cfg('rhesus')],
            'status_keluarga' => 'nullable|string|max:50',
            'pekerjaan' => 'nullable|string|max:50',
            'alamat' => 'required|string|max:255',
            'alamat_rt' => 'nullable|string|max:5',
            'alamat_rw' => 'nullable|string|max:5',
            'kelurahan_kode' => ['nullable', $kelurahan],
            'kode_pos' => 'nullable|digits_between:4,10',
            'ktp_sama_domisili' => 'nullable|boolean',
            'ktp_alamat' => 'nullable|string|max:255',
            'ktp_rt' => 'nullable|string|max:5',
            'ktp_rw' => 'nullable|string|max:5',
            'ktp_kelurahan_kode' => ['nullable', $kelurahan],
            'ktp_kode_pos' => 'nullable|digits_between:4,10',
            'telepon_rumah' => 'nullable|string|max:20',
            'telepon' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'pendidikan' => 'nullable|string|max:50',
            'status_nikah' => 'nullable|string|max:20',
            'agama' => 'nullable|string|max:20',
            'etnis' => 'nullable|string|max:50',
            'no_kk' => 'nullable|digits:16',
            'nama_ayah' => 'nullable|string|max:100',
            'nama_ibu' => 'nullable|string|max:100',
            'faskes_ini' => 'nullable|boolean',
            'status_bpjs' => 'nullable|string|max:255',
            'prolanis' => 'nullable|array', 'prolanis.*' => ['string', $cfg('prolanis')],
            'prb' => 'nullable|array', 'prb.*' => ['string', $cfg('prb')],
            'penyakit_menular' => 'nullable|array', 'penyakit_menular.*' => ['string', $cfg('penyakit_menular')],

            'kontak.nama' => 'required|string|max:100',
            'kontak.jenis_kelamin' => 'required|in:L,P',
            'kontak.golongan_darah' => ['nullable', $cfg('golongan_darah')],
            'kontak.alamat' => 'nullable|string|max:255',
            'kontak.rt' => 'nullable|string|max:5',
            'kontak.rw' => 'nullable|string|max:5',
            'kontak.kelurahan_kode' => ['nullable', $kelurahan],
            'kontak.kode_pos' => 'nullable|digits_between:4,10',
            'kontak.telepon' => 'nullable|string|max:20',
            'kontak.hp' => 'required|string|max:20',
            'kontak.hubungan' => 'required|string|max:50',

            'pekerjaan_kontak.pemberi_kerja' => 'nullable|string|max:150',
            'pekerjaan_kontak.alamat' => 'nullable|string|max:255',
            'pekerjaan_kontak.telepon' => 'nullable|string|max:20',
            'pekerjaan_kontak.email' => 'nullable|email|max:100',
            'pekerjaan_kontak.nomor_karyawan' => 'nullable|string|max:50',
            'pekerjaan_kontak.departemen' => 'nullable|string|max:100',
            'pekerjaan_kontak.posisi' => 'nullable|string|max:100',
            'pekerjaan_kontak.lokasi_kerja' => 'nullable|string|max:150',

            'asuransi' => 'required|array|min:1',
            'asuransi.*.penjamin_id' => 'required|exists:penjamins,id',
            'asuransi.*.no_kartu' => 'nullable|string|max:30',
            'asuransi_utama' => 'required|integer',
        ];
        foreach (array_keys(config('kepesertaan.dokumen')) as $j) {
            $rules["dok_{$j}"] = "nullable|file|mimes:jpg,jpeg,png|max:{$kb}";
        }

        $pesan = [
            'nik.required' => 'Isi NIK. Untuk bayi/anak yang belum punya NIK, isi NIK Ibu.',
            'nik_ibu.required' => 'Isi NIK. Untuk bayi/anak yang belum punya NIK, isi NIK Ibu.',
            'paspor.required' => 'Pasien WNA tanpa NIK wajib mengisi No. Paspor/KITAS.',
            'paspor.regex' => 'Format paspor: 3 huruf kode negara + nomor, contoh SGP123456.',
            'urutan_kelahiran.required' => 'Isi urutan kelahiran (0 bila tidak kembar).',
            'alamat.required' => 'Alamat domisili wajib diisi.',
            'asuransi.required' => 'Tambahkan minimal satu asuransi.',
            'asuransi_utama.required' => 'Pilih tepat satu asuransi utama.',
            'kontak.nama.required' => 'Nama kontak darurat wajib diisi.',
            'kontak.jenis_kelamin.required' => 'Jenis kelamin kontak darurat wajib diisi.',
            'kontak.hp.required' => 'HP kontak darurat wajib diisi.',
            'kontak.hubungan.required' => 'Hubungan kontak darurat wajib diisi.',
        ];
        $nama = ['nik' => 'NIK', 'nik_ibu' => 'NIK Ibu', 'tanggal_lahir' => 'tanggal lahir', 'no_kk' => 'No. KK', 'kewarganegaraan' => 'kewarganegaraan',
            'kode_pos' => 'kode pos', 'ktp_kode_pos' => 'kode pos KTP', 'kelurahan_kode' => 'kelurahan/desa', 'ktp_kelurahan_kode' => 'kelurahan/desa KTP',
            'asuransi.*.penjamin_id' => 'penjamin', 'asuransi.*.no_kartu' => 'no. kartu'];

        $v = validator($request->all(), $rules, $pesan, $nama);
        $v->after(function ($v) use ($request) {
            $rows = array_values((array) $request->input('asuransi', []));
            $utama = $request->input('asuransi_utama');
            if (! is_numeric($utama) || ! isset($rows[(int) $utama])) {
                $v->errors()->add('asuransi_utama', 'Pilih tepat satu asuransi utama.');
            }
            $bpjs = Penjamin::where('jenis', 'bpjs')->pluck('id')->all();
            foreach ($rows as $i => $r) {
                if (in_array((int) ($r['penjamin_id'] ?? 0), $bpjs, true) && ! preg_match('/^\d{13}$/', (string) ($r['no_kartu'] ?? ''))) {
                    $v->errors()->add("asuransi.{$i}.no_kartu", 'Nomor kartu BPJS wajib diisi dan harus 13 digit.');
                }
            }
        });
        $valid = $v->validate();

        $rows = array_values($valid['asuransi']);
        $utama = $rows[(int) $valid['asuransi_utama']];
        $asuransis = collect($rows)->map(fn ($r, $i) => [
            'penjamin_id' => (int) $r['penjamin_id'], 'no_kartu' => $r['no_kartu'] ?: null, 'utama' => $i === (int) $valid['asuransi_utama'],
        ])->all();

        $data = collect($valid)->only(array_merge(
            ['nik', 'nama', 'nama_kepala_keluarga', 'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir', 'agama', 'pekerjaan', 'status_nikah', 'alamat', 'telepon', 'no_kk', 'nama_ayah', 'golongan_darah', 'rhesus'],
            array_diff(Pasien::KOLOM_KEPESERTAAN, ['kepesertaan_lengkap_at']),
        ))->all();
        $data['ktp_sama_domisili'] = $request->boolean('ktp_sama_domisili');
        $data['faskes_ini'] = $request->boolean('faskes_ini');
        foreach (['prolanis', 'prb', 'penyakit_menular'] as $k) {
            $data[$k] = array_values($valid[$k] ?? []);
        }
        if ($data['ktp_sama_domisili']) {
            $data['ktp_alamat'] = $data['alamat'];
            $data['ktp_rt'] = $data['alamat_rt'] ?? null;
            $data['ktp_rw'] = $data['alamat_rw'] ?? null;
            $data['ktp_kelurahan_kode'] = $data['kelurahan_kode'] ?? null;
            $data['ktp_kode_pos'] = $data['kode_pos'] ?? null;
        }
        $data['kewarganegaraan'] = $valid['kewarganegaraan'];
        // IHS ID dari tombol "Cari IHS ID"; kosong berarti jangan mengubah yang sudah tersimpan
        if (filled($valid['ihs_number'] ?? null)) {
            $data['ihs_number'] = $valid['ihs_number'];
        }
        $data['negara'] = $wna ? strtoupper($valid['negara']) : null;
        $data['penjamin_id'] = (int) $utama['penjamin_id'];
        $data['no_kartu'] = $utama['no_kartu'] ?: null;

        return [$data, $valid['kontak'], $valid['pekerjaan_kontak'] ?? [], $asuransis];
    }

    /**
     * Simpan tabel anak (kontak darurat, pekerjaan, asuransi) dan foto dokumen.
     *
     * @param  array<string, mixed>  $kontak
     * @param  array<string, mixed>  $pekerjaan
     * @param  array<int, array<string, mixed>>  $asuransis
     */
    private function simpanAnak(Pasien $pasien, array $kontak, array $pekerjaan, array $asuransis, Request $request): void
    {
        $pasien->kontakDarurat()->updateOrCreate([], $kontak);
        if (collect($pekerjaan)->filter()->isNotEmpty()) {
            $pasien->kontakPekerjaan()->updateOrCreate([], $pekerjaan);
        } else {
            $pasien->kontakPekerjaan()->delete();
        }
        $pasien->asuransis()->delete();
        foreach ($asuransis as $a) {
            $pasien->asuransis()->create($a);
        }

        foreach (array_keys(config('kepesertaan.dokumen')) as $jenis) {
            $lama = $pasien->dokumens()->where('jenis', $jenis)->first();
            if ($request->hasFile("dok_{$jenis}")) {
                $file = $request->file("dok_{$jenis}");
                $path = $file->storeAs("pasien/{$pasien->id}", $jenis.'-'.Str::random(10).'.'.($file->extension() ?: 'jpg'), 'local');
                if ($lama) {
                    Storage::disk('local')->delete($lama->path);
                }
                $pasien->dokumens()->updateOrCreate(['jenis' => $jenis], ['path' => $path, 'dibuat_oleh' => auth()->id()]);
            } elseif ($request->boolean("hapus_{$jenis}") && $lama) {
                Storage::disk('local')->delete($lama->path);
                $lama->delete();
            }
        }
    }
}
