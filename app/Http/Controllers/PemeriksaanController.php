<?php

namespace App\Http\Controllers;

use App\Models\Asesmen;
use App\Models\Icd10;
use App\Models\Imunisasi;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Odontogram;
use App\Models\OrderPenunjang;
use App\Models\Outlet;
use App\Models\Poli;
use App\Models\Resep;
use App\Models\Rujukan;
use App\Models\Tindakan;
use App\Models\Vaksin;
use App\Services\Bpjs\BpjsService;
use App\Services\Bpjs\PcareException;
use App\Services\Notif;
use App\Services\Penunjang;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use App\Services\Tarif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PemeriksaanController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $dokterId = $user->role === 'dokter' ? $user->dokter?->id : null;

        $kunjungans = Kunjungan::with(['pasien', 'poli', 'dokter', 'penjamin'])
            ->whereDate('tanggal', $request->date('tanggal') ?? today())
            ->when($dokterId, fn ($q) => $q->where('dokter_id', $dokterId))
            ->when($request->poli_id, fn ($q, $p) => $q->where('poli_id', $p))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->hadir())
            ->orderByRaw("FIELD(status,'dipanggil','diperiksa','menunggu','kasir','farmasi','selesai')")
            ->orderBy('no_antrian')->get();

        return view('pemeriksaan.index', ['kunjungans' => $kunjungans, 'polis' => Poli::active()->get()]);
    }

    public function edit(Kunjungan $kunjungan)
    {
        abort_if(in_array($kunjungan->status, ['batal', 'booking'], true), 404);
        // Peserta MCU diperiksa lewat lembar MCU (order paket tidak boleh tertimpa isian penunjang pemeriksaan)
        if ($kunjungan->poli()->value('mcu') && ($mcu = $kunjungan->mcu()->first())) {
            return redirect()->route('mcu.show', $mcu);
        }
        $kunjungan->load(['pasien.penjamin', 'poli', 'dokter', 'penjamin', 'pemeriksaan',
            'diagnosas.icd10', 'tindakans.tindakan', 'resep.items.obat', 'pembayaran', 'odontogram', 'rujukan', 'imunisasis.vaksin', 'skrining.petugas', 'asesmenAwal', 'triase.petugas', 'persalinan.bayis.pasien']);

        // Imunisasi: riwayat & jadwal pasien (hanya untuk poli layanan imunisasi)
        $imunisasi = null;
        if ($kunjungan->poli->imunisasi && Outlet::aktif()->punyaLayanan('imunisasi')) {
            $riwayatImun = Imunisasi::with(['vaksin', 'kunjungan'])->where('pasien_id', $kunjungan->pasien_id)
                ->where('kunjungan_id', '!=', $kunjungan->id)->get();
            $imunisasi = [
                'vaksins' => Vaksin::active()->orderBy('nama')->get(),
                'riwayat' => $riwayatImun,
                'jadwal' => Imunisasi::statusJadwal($kunjungan->pasien, $riwayatImun),
            ];
        }

        // Odontogram: lanjutkan dari kunjungan gigi sebelumnya bila kunjungan ini belum punya
        $odontoSebelumnya = $kunjungan->odontogram ? null : Odontogram::where('pasien_id', $kunjungan->pasien_id)
            ->where('kunjungan_id', '!=', $kunjungan->id)->latest('id')->with('kunjungan')->first();

        $riwayat = Kunjungan::with(['pemeriksaan', 'diagnosas.icd10', 'poli', 'dokter', 'resep.items.obat'])
            ->where('pasien_id', $kunjungan->pasien_id)->where('id', '!=', $kunjungan->id)
            ->where('status', 'selesai')->latest('tanggal')->limit(5)->get();

        // Order laboratorium & radiologi (hanya jenis yang layanannya aktif di outlet)
        $penunjang = collect(OrderPenunjang::JENIS)->keys()->filter(fn ($j) => Penunjang::aktif($j))->mapWithKeys(fn ($j) => [$j => [
            'katalog' => Tindakan::active()->penunjang($j)->orderBy('kategori')->orderBy('nama')->get(['id', 'kode', 'nama', 'tarif']),
            'orders' => $kunjungan->orderPenunjangs()->jenis($j)->with('items.tindakan')->latest('id')->get(),
        ]]);
        $tarif = Tarif::kunjungan($kunjungan);
        $penunjang = $penunjang->map(fn ($p) => $p + ['harga' => $p['katalog']->mapWithKeys(fn ($t) => [$t->id => $tarif->tindakan($t)])]);

        return view('pemeriksaan.edit', compact('kunjungan', 'riwayat', 'odontoSebelumnya', 'imunisasi', 'penunjang'));
    }

    public function update(Request $request, Kunjungan $kunjungan, BpjsService $bpjs, SatuSehatService $satusehat)
    {
        abort_if($request->user()?->hanyaLihatPemeriksaan(), 403, 'Admin hanya dapat melihat lembar pemeriksaan.');
        if ($kunjungan->poli()->value('mcu') && $kunjungan->mcu()->exists()) {
            return redirect()->route('mcu.show', $kunjungan->mcu()->first())->with('error', 'Peserta MCU diisi melalui lembar MCU.');
        }
        if ($kunjungan->pembayaran || in_array($kunjungan->status, ['batal', 'booking', 'selesai', 'farmasi'])) {
            return back()->with('error', 'Pemeriksaan sudah dibayar/selesai dan tidak dapat diubah lagi.');
        }
        if ($kunjungan->pemeriksaan?->isFinal()) {
            return back()->with('error', 'Rekam medis sudah difinalisasi. Koreksi hanya dapat dilakukan melalui addendum.');
        }

        if ($request->user()?->pemeriksaanSebatasObjektif()) {
            return $this->simpanSebatasObjektif($request, $kunjungan);
        }

        $data = $request->validate([
            'tekanan_darah' => ['nullable', 'regex:/^\d{2,3}\/\d{2,3}$/'],
            'nadi' => 'nullable|integer|between:20,250',
            'suhu' => 'nullable|numeric|between:30,45',
            'respirasi' => 'nullable|integer|between:5,80',
            'spo2' => 'nullable|integer|between:50,100',
            'berat_badan' => 'nullable|numeric|between:0.5,400',
            'tinggi_badan' => 'nullable|numeric|between:30,250',
            'subjektif' => 'nullable|string|max:3000',
            'keluhan_snomed' => ['nullable', Rule::in(array_keys(config('snomed_keluhan')))],
            'objektif' => 'nullable|string|max:3000',
            'asesmen' => 'nullable|string|max:3000',
            'plan' => 'nullable|string|max:3000',
            'tindak_lanjut' => 'required|in:pulang,kontrol,rujuk',
            'kondisi_pulang' => 'nullable|in:'.implode(',', array_keys(config('satusehat_kondisi_pulang'))),
            'tanggal_kontrol' => 'nullable|required_if:tindak_lanjut,kontrol|date|after:today',
            'diagnosa' => 'array',
            'diagnosa.*.icd10_id' => 'required|exists:icd10s,id',
            'diagnosa.*.jenis' => 'required|in:primer,sekunder',
            'tindakan' => 'array',
            'tindakan.*.tindakan_id' => ['required', Rule::exists('tindakans', 'id')->whereNull('jenis_penunjang')],
            'tindakan.*.qty' => 'required|integer|min:1|max:99',
            'penunjang' => 'nullable|array',
            'penunjang.*.items' => 'nullable|array|max:40',
            'penunjang.*.items.*' => 'integer',
            'penunjang.*.cito' => 'nullable|boolean',
            'penunjang.*.catatan' => 'nullable|string|max:500',
            'resep' => 'array',
            'resep.*.obat_id' => ['required', Rule::exists('obats', 'id')->where('outlet_id', Outlet::aktif()->id)->where('is_active', true)],
            'resep.*.qty' => 'required|integer|min:1|max:999',
            'resep.*.aturan_pakai' => 'nullable|string|max:100',
            'catatan_resep' => 'nullable|string|max:500',
            'odontogram' => 'nullable|string|max:20000',
            'catatan_odontogram' => 'nullable|string|max:1000',
            'mulut' => 'nullable|array',
            'rujukan' => 'nullable|array',
            'imunisasi' => 'array|max:10',
            'imunisasi.*.vaksin_id' => 'required|exists:vaksins,id',
            'imunisasi.*.dosis_ke' => 'required|integer|between:1,10',
            'imunisasi.*.program' => 'required|in:'.implode(',', array_keys(Imunisasi::PROGRAM)),
            'imunisasi.*.no_batch' => 'required|string|max:30',
            'imunisasi.*.kedaluwarsa' => 'required|date|after_or_equal:'.$kunjungan->tanggal->toDateString(),
            'imunisasi.*.rute' => 'required|in:'.implode(',', array_keys(Imunisasi::RUTE)),
            'imunisasi.*.lokasi' => 'nullable|in:'.implode(',', array_keys(Imunisasi::LOKASI)),
            'imunisasi.*.catatan' => 'nullable|string|max:500',
            'asesmen_awal' => 'nullable|array',
            'golongan_darah' => 'nullable|in:A,B,AB,O',
            'rhesus' => 'nullable|in:+,-',
            'klinis' => 'nullable|array',
            'alergi' => 'nullable|string|max:255',
            'riwayat_penyakit' => 'nullable|string|max:1000',
            'riwayat_keluarga' => 'nullable|string|max:1000',
            'aksi' => 'required|in:simpan,selesai',
        ], [
            'tekanan_darah.regex' => 'Format tekanan darah: 120/80.',
            'tanggal_kontrol.required_if' => 'Tanggal kontrol wajib diisi bila tindak lanjut kontrol.',
            'imunisasi.*.no_batch.required' => 'Nomor batch vaksin wajib diisi.',
            'imunisasi.*.kedaluwarsa.after_or_equal' => 'Vaksin sudah kedaluwarsa — tidak boleh diberikan.',
            'imunisasi.*.kedaluwarsa.required' => 'Tanggal kedaluwarsa vaksin wajib diisi.',
        ]);

        // Dosis yang sama tidak boleh tercatat dua kali untuk satu pasien
        foreach ($data['imunisasi'] ?? [] as $i => $im) {
            $dobel = Imunisasi::where('pasien_id', $kunjungan->pasien_id)->where('kunjungan_id', '!=', $kunjungan->id)
                ->where('dosis_ke', $im['dosis_ke'])
                ->whereHas('vaksin', fn ($q) => $q->where('antigen', Vaksin::find($im['vaksin_id'])->antigen))
                ->with('kunjungan')->first();
            if ($dobel) {
                throw ValidationException::withMessages(["imunisasi.$i.dosis_ke" => "Dosis ke-{$im['dosis_ke']} antigen ini sudah diberikan pada {$dobel->kunjungan->tanggal->format('d/m/Y')}."]);
            }
        }

        if ($data['aksi'] === 'selesai' && empty($data['diagnosa'])) {
            throw ValidationException::withMessages(['diagnosa' => 'Minimal satu diagnosa wajib diisi sebelum menyelesaikan pemeriksaan.']);
        }

        // Asesmen awal terstruktur (akreditasi): item wajib harus lengkap sebelum pemeriksaan diselesaikan
        $asesmen = $request->has('asesmen_form') ? Asesmen::bersihkan((array) ($data['asesmen_awal'] ?? [])) : null;
        if ($data['aksi'] === 'selesai' && Outlet::aktif()->setelan('asesmen_wajib')) {
            $kelengkapan = Asesmen::kelengkapan($asesmen ?? $kunjungan->asesmenAwal?->data ?? []);
            if ($kelengkapan < 100) {
                throw ValidationException::withMessages(['asesmen_awal' => "Asesmen awal belum lengkap ({$kelengkapan}%). Lengkapi item bertanda * pada tab Asesmen Awal."]);
            }
        }

        $rujukan = $data['tindak_lanjut'] === 'rujuk' ? $this->validasiRujukan($request, $kunjungan, $data) : null;

        // Layanan outlet: resep hanya bila farmasi aktif; odontogram/imunisasi hanya bila layanannya aktif
        $outletAktif = Outlet::aktif();
        if (! empty($data['resep']) && ! $outletAktif->punyaLayanan('farmasi')) {
            throw ValidationException::withMessages(['resep' => 'Layanan farmasi tidak aktif di outlet ini; resep tidak dapat dibuat.']);
        }

        // Cek stok obat (agregat per obat)
        $kebutuhan = collect($data['resep'] ?? [])->groupBy('obat_id')->map->sum('qty');
        $obats = Obat::whereIn('id', $kebutuhan->keys())->get()->keyBy('id');
        foreach ($kebutuhan as $obatId => $qty) {
            if ($obats[$obatId]->stok < $qty) {
                throw ValidationException::withMessages(['resep' => "Stok {$obats[$obatId]->nama} tidak cukup (sisa {$obats[$obatId]->stok})."]);
            }
        }

        DB::transaction(function () use ($data, $kunjungan, $obats, $request, $rujukan, $asesmen, $outletAktif) {
            // Kunci kunjungan & cek ulang: klik ganda "Selesai" tidak boleh memfinalisasi/mengirim dua kali
            $terkunci = Kunjungan::with('pemeriksaan')->whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();
            if ($terkunci->pembayaran()->exists() || in_array($terkunci->status, ['batal', 'booking', 'selesai', 'farmasi'])
                || $terkunci->pemeriksaan?->isFinal()) {
                throw ValidationException::withMessages(['aksi' => 'Pemeriksaan sudah diselesaikan atau difinalisasi; muat ulang halaman.']);
            }

            $kunjungan->pemeriksaan()->updateOrCreate([], collect($data)->only([
                'tekanan_darah', 'nadi', 'suhu', 'respirasi', 'spo2', 'berat_badan', 'tinggi_badan',
                'subjektif', 'keluhan_snomed', 'objektif', 'asesmen', 'plan', 'tindak_lanjut', 'kondisi_pulang', 'tanggal_kontrol',
            ])->all() + ['user_id' => auth()->id()]);

            $kunjungan->diagnosas()->delete();
            foreach (collect($data['diagnosa'] ?? [])->unique('icd10_id') as $d) {
                $kunjungan->diagnosas()->create($d);
            }

            $kunjungan->tindakans()->delete();
            $tarif = Tarif::kunjungan($kunjungan);
            $tindakans = Tindakan::whereIn('id', collect($data['tindakan'] ?? [])->pluck('tindakan_id'))->get()->keyBy('id');
            foreach ($data['tindakan'] ?? [] as $t) {
                $harga = $tarif->tindakan($tindakans[$t['tindakan_id']]);
                $kunjungan->tindakans()->create($t + ['tarif' => $harga, 'subtotal' => $harga * $t['qty']]);
            }

            if (! empty($data['resep'])) {
                $resep = $kunjungan->resep ?? $kunjungan->resep()->create([
                    'no_resep' => Outlet::aktif()->awalan('RSP').now()->format('ymd').str_pad($kunjungan->id, 5, '0', STR_PAD_LEFT),
                ]);
                $resep->update(['catatan' => $data['catatan_resep'] ?? null]);
                $resep->items()->delete();
                foreach ($data['resep'] as $r) {
                    $harga = $tarif->obat($obats[$r['obat_id']]);
                    $resep->items()->create($r + ['harga' => $harga, 'subtotal' => $harga * $r['qty']]);
                }
            } else {
                $kunjungan->resep?->delete();
            }

            // Info medis pasien (golongan darah, alergi, riwayat) berlaku lintas kunjungan → disimpan di data pasien
            if ($request->has('info_medis_form')) {
                $kunjungan->pasien->update(collect($data)->only(['golongan_darah', 'rhesus', 'alergi', 'riwayat_penyakit', 'riwayat_keluarga'])
                    ->map(fn ($v) => filled($v) ? trim((string) $v) : null)->all());
            }

            if ($request->has('penunjang_form')) {
                app(Penunjang::class)->sinkronDariPemeriksaan($kunjungan, (array) ($data['penunjang'] ?? []));
            }

            if ($kunjungan->poli->odontogram && $outletAktif->punyaLayanan('gigi') && $request->has('odontogram')) {
                $kunjungan->odontogram()->updateOrCreate([], [
                    'pasien_id' => $kunjungan->pasien_id,
                    'data' => Odontogram::bersihkan($data['odontogram'] ?? null),
                    'catatan' => $data['catatan_odontogram'] ?? null,
                    'mulut' => Odontogram::bersihkanMulut($data['mulut'] ?? null) ?: null,
                    'klinis' => Odontogram::bersihkanKlinis($data['klinis'] ?? null, $kunjungan->pasien->jenis_kelamin === 'P') ?: null,
                    'user_id' => auth()->id(),
                ]);
            }

            if ($kunjungan->poli->imunisasi && $outletAktif->punyaLayanan('imunisasi') && $request->has('imunisasi_form')) {
                $kunjungan->imunisasis()->delete();
                foreach ($data['imunisasi'] ?? [] as $im) {
                    $kunjungan->imunisasis()->create($im + ['pasien_id' => $kunjungan->pasien_id, 'user_id' => auth()->id()]);
                }
            }

            if ($asesmen !== null) {
                $kunjungan->asesmenAwal()->updateOrCreate([], [
                    'data' => $asesmen, 'skor_gizi' => Asesmen::skorGizi($asesmen),
                    'kelengkapan' => Asesmen::kelengkapan($asesmen), 'user_id' => auth()->id(),
                ]);
            }

            if ($rujukan !== null) {
                $kunjungan->rujukan()->updateOrCreate([], $rujukan + ['user_id' => auth()->id()]);
            } else {
                $kunjungan->rujukan()->where('status', '!=', 'terkirim')->delete();
            }

            $kunjungan->update($data['aksi'] === 'selesai'
                ? ['status' => 'kasir', 'selesai_periksa_at' => now()]
                : ['status' => 'diperiksa', 'dipanggil_at' => $kunjungan->dipanggil_at ?? now()]);

            // Selesai = rekam medis difinalisasi (tanda tangan elektronik pemeriksa); koreksi selanjutnya via addendum
            if ($data['aksi'] === 'selesai') {
                Notif::peran('kasir', 'kasir', 'Tagihan baru: '.$kunjungan->pasien->nama, [
                    'pesan' => $kunjungan->poli->nama.' · '.$kunjungan->dokter->nama, 'url' => route('kasir.show', $kunjungan),
                ]);
                $kunjungan->pemeriksaan()->first()->finalisasi(auth()->id());
                $kunjungan->update(['ss_status' => 'belum']);
            }
        });

        if ($data['aksi'] === 'selesai') {
            if ($kunjungan->bpjs_status !== null && $bpjs->autoSync()) {
                try {
                    $bpjs->kirimKunjungan($kunjungan);
                } catch (PcareException $e) {
                    session()->flash('error', 'Pemeriksaan tersimpan, tetapi pengiriman kunjungan ke PCare gagal: '.$e->getMessage());
                }
            }
            if ($satusehat->autoSync()) {
                try {
                    $satusehat->kirimKunjungan($kunjungan->fresh());
                } catch (SatuSehatException $e) {
                    session()->flash('warning', 'Pemeriksaan tersimpan, tetapi pengiriman ke SATUSEHAT gagal: '.$e->getMessage());
                }
            }

            return redirect()->route('pemeriksaan.index')->with('success', "Pemeriksaan {$kunjungan->pasien->nama} selesai, diteruskan ke kasir.");
        }

        return back()->with('success', 'Data pemeriksaan tersimpan.');
    }

    /**
     * Validasi data rujukan. Pasien BPJS: spesialis/khusus + faskes tujuan (dari PCare) dan TACC bila diagnosa
     * non-spesialistik. Non-BPJS: rujukan manual (tujuan diketik bebas) untuk dicetak.
     */
    private function validasiRujukan(Request $request, Kunjungan $kunjungan, array $data): array
    {
        $isBpjs = $kunjungan->bpjs_status !== null;
        $jenis = $isBpjs ? $request->input('rujukan.jenis', 'spesialis') : 'manual';
        $wajib = $data['aksi'] === 'selesai' ? 'required' : 'nullable';
        $p = 'rujukan.';

        $rules = [
            $p.'jenis' => $isBpjs ? 'required|in:spesialis,khusus' : 'nullable',
            $p.'tgl_est_rujuk' => [$wajib, 'date', 'after_or_equal:'.$kunjungan->tanggal->toDateString(), 'before_or_equal:'.$kunjungan->tanggal->copy()->addDays(Rujukan::MASA_BERLAKU_HARI)->toDateString()],
            $p.'nm_ppk' => "$wajib|string|max:150",
            $p.'alamat_ppk' => 'nullable|string|max:255',
            $p.'telp_ppk' => 'nullable|string|max:30',
            $p.'catatan' => 'nullable|string|max:1000',
            $p.'tujuan_perawatan' => "$wajib|in:rawat_jalan,rawat_inap",
        ];
        if ($jenis === 'manual') {
            $rules[$p.'nm_spesialis'] = "$wajib|string|max:100";
        } else {
            $rules += [
                $p.'kd_ppk' => "$wajib|string|max:20",
                $p.'kd_tacc' => 'nullable|integer|in:'.implode(',', array_keys(Rujukan::TACC)),
                $p.'alasan_tacc' => 'nullable|string|max:100',
                $p.'kd_subspesialis' => ($jenis === 'spesialis' ? $wajib : 'nullable').'|string|max:10',
                $p.'nm_subspesialis' => 'nullable|string|max:100',
                $p.'kd_spesialis' => 'nullable|string|max:10',
                $p.'nm_spesialis' => 'nullable|string|max:100',
                $p.'kd_sarana' => 'nullable|string|max:10',
                $p.'nm_sarana' => 'nullable|string|max:100',
                $p.'kd_khusus' => ($jenis === 'khusus' ? $wajib : 'nullable').'|string|max:10',
                $p.'nm_khusus' => 'nullable|string|max:100',
            ];
        }

        $r = $request->validate($rules, [
            $p.'tujuan_perawatan.required' => 'Pilih rujukan untuk rawat jalan atau rawat inap.',
            $p.'nm_ppk.required' => 'Pilih / isi faskes tujuan rujukan.',
            $p.'kd_ppk.required' => 'Pilih faskes rujukan dari daftar PCare.',
            $p.'kd_subspesialis.required' => 'Pilih spesialis / sub-spesialis tujuan.',
            $p.'kd_khusus.required' => 'Pilih jenis rujukan khusus.',
            $p.'nm_spesialis.required' => 'Isi poli / spesialis tujuan.',
            $p.'tgl_est_rujuk.before_or_equal' => 'Tanggal rencana rujuk maksimal '.Rujukan::MASA_BERLAKU_HARI.' hari dari tanggal kunjungan.',
        ], [$p.'tgl_est_rujuk' => 'tanggal rencana rujuk'])['rujukan'] ?? [];

        // Diagnosa yang wajib tuntas di FKTP hanya boleh dirujuk dengan kriteria TACC
        $nonSpesialis = Icd10::whereIn('id', collect($data['diagnosa'] ?? [])->pluck('icd10_id'))->where('non_spesialis', true)->pluck('kode');
        if ($isBpjs && $nonSpesialis->isNotEmpty() && $data['aksi'] === 'selesai') {
            if ((int) ($r['kd_tacc'] ?? -1) <= 0) {
                throw ValidationException::withMessages(['rujukan.kd_tacc' => 'Diagnosa '.$nonSpesialis->join(', ').' termasuk kompetensi FKTP. Rujukan wajib menyertakan kriteria TACC.']);
            }
            if (blank($r['alasan_tacc'] ?? null)) {
                throw ValidationException::withMessages(['rujukan.alasan_tacc' => 'Isi alasan TACC.']);
            }
        }

        $hasil = ['jenis' => $jenis, 'status' => $jenis === 'manual' ? 'lokal' : 'draft', 'error' => null];
        foreach ((new Rujukan)->getFillable() as $f) {
            if (array_key_exists($f, $r) && ! in_array($f, ['jenis', 'status'], true)) {
                $hasil[$f] = $r[$f] === '' ? null : $r[$f];
            }
        }
        if (($hasil['kd_tacc'] ?? -1) <= 0) {
            $hasil['alasan_tacc'] = null;
        }
        if (! empty($hasil['tgl_est_rujuk'])) {
            $hasil['tgl_akhir_rujuk'] = Carbon::parse($hasil['tgl_est_rujuk'])->addDays(Rujukan::MASA_BERLAKU_HARI)->toDateString();
        }

        return $hasil;
    }

    /**
     * Simpan draf perawat: hanya tanda vital, asesmen awal, S, O, dan info medis.
     * Isian dokter (A, P, diagnosa, tindakan, resep, tindak lanjut) tidak disentuh.
     */
    private function simpanSebatasObjektif(Request $request, Kunjungan $kunjungan): RedirectResponse
    {
        abort_if($request->input('aksi') !== 'simpan', 403, 'Pemeriksaan hanya dapat diselesaikan oleh dokter atau bidan.');

        $data = $request->validate([
            'tekanan_darah' => ['nullable', 'regex:/^\d{2,3}\/\d{2,3}$/'],
            'nadi' => 'nullable|integer|between:20,250',
            'suhu' => 'nullable|numeric|between:30,45',
            'respirasi' => 'nullable|integer|between:5,80',
            'spo2' => 'nullable|integer|between:50,100',
            'berat_badan' => 'nullable|numeric|between:0.5,400',
            'tinggi_badan' => 'nullable|numeric|between:30,250',
            'subjektif' => 'nullable|string|max:3000',
            'keluhan_snomed' => ['nullable', Rule::in(array_keys(config('snomed_keluhan')))],
            'objektif' => 'nullable|string|max:3000',
            'asesmen_awal' => 'nullable|array',
            'golongan_darah' => 'nullable|in:A,B,AB,O',
            'rhesus' => 'nullable|in:+,-',
            'alergi' => 'nullable|string|max:255',
            'riwayat_penyakit' => 'nullable|string|max:1000',
            'riwayat_keluarga' => 'nullable|string|max:1000',
        ], ['tekanan_darah.regex' => 'Format tekanan darah: 120/80.']);

        DB::transaction(function () use ($data, $kunjungan, $request) {
            $kunjungan->pemeriksaan()->updateOrCreate([], collect($data)->only([
                'tekanan_darah', 'nadi', 'suhu', 'respirasi', 'spo2', 'berat_badan', 'tinggi_badan', 'subjektif', 'keluhan_snomed', 'objektif',
            ])->all() + ['user_id' => auth()->id()]);

            if ($request->has('info_medis_form')) {
                $kunjungan->pasien->update(collect($data)->only(['golongan_darah', 'rhesus', 'alergi', 'riwayat_penyakit', 'riwayat_keluarga'])
                    ->map(fn ($v) => filled($v) ? trim((string) $v) : null)->all());
            }

            if ($request->has('asesmen_form')) {
                $asesmen = Asesmen::bersihkan((array) ($data['asesmen_awal'] ?? []));
                $kunjungan->asesmenAwal()->updateOrCreate([], [
                    'data' => $asesmen, 'skor_gizi' => Asesmen::skorGizi($asesmen),
                    'kelengkapan' => Asesmen::kelengkapan($asesmen), 'user_id' => auth()->id(),
                ]);
            }

            $kunjungan->update(['status' => 'diperiksa', 'dipanggil_at' => $kunjungan->dipanggil_at ?? now()]);
        });

        return back()->with('success', 'Draf tersimpan. A, P, diagnosa, dan resep diisi oleh dokter.');
    }
}
