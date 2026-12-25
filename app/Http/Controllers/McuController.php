<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Kunjungan;
use App\Models\McuPemeriksaan;
use App\Models\OrderPenunjang;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\Tindakan;
use App\Services\Notif;
use App\Services\Penunjang;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use App\Services\Tarif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Medical check-up: pendaftaran peserta (perorangan / perusahaan) per paket, order lab & radiologi otomatis dari isi
 * paket (sudah termasuk harga paket), lembar pemeriksaan fisik, kesimpulan kelaikan oleh dokter, surat hasil MCU dan
 * rekap per perusahaan. Harga paket mengikuti tarif penjamin (harga khusus perusahaan lewat kelompok tarif).
 */
class McuController extends Controller
{
    public function index(Request $request): View
    {
        $tanggal = $request->date('tanggal') ?? today();
        $mcu = McuPemeriksaan::with(['kunjungan.pasien', 'kunjungan.penjamin', 'kunjungan.pembayaran', 'paket'])
            ->whereHas('kunjungan', fn ($q) => $q->whereDate('tanggal', $tanggal)->where('status', '!=', 'batal'))
            ->when($request->instansi, fn ($q, $i) => $q->where('instansi', $i))
            ->latest('id')->get();

        $rekap = [
            'peserta' => $mcu->count(),
            'menunggu' => $mcu->filter(fn ($m) => ! $m->tervalidasi())->count(),
            'fit' => $mcu->filter(fn ($m) => in_array($m->kategori, ['fit', 'fit_catatan'], true))->count(),
            'tidak_fit' => $mcu->filter(fn ($m) => in_array($m->kategori, ['sementara', 'tidak_fit'], true))->count(),
        ];
        $instansi = McuPemeriksaan::whereNotNull('instansi')->distinct()->orderBy('instansi')->pluck('instansi');

        return view('mcu.index', compact('mcu', 'tanggal', 'rekap', 'instansi'));
    }

    public function create(): View
    {
        return view('mcu.daftar', [
            'pakets' => Tindakan::active()->paketMcu()->with('paketItems')->orderBy('tarif')->get(),
            'dokters' => Dokter::active()->with('poli')->orderBy('nama')->get(),
            'dokterMcu' => Poli::unitMcu()?->dokters()->active()->value('id'),
            'penjamins' => Penjamin::active()->where('jenis', '!=', 'bpjs')->orderBy('nama')->get(),
            'instansi' => McuPemeriksaan::whereNotNull('instansi')->distinct()->orderBy('instansi')->pluck('instansi'),
        ]);
    }

    /** Daftarkan satu atau banyak peserta (rombongan perusahaan) sekaligus ke paket yang sama. */
    public function store(Request $request): RedirectResponse
    {
        $o = Outlet::aktif()->id;
        $data = $request->validate([
            'paket_id' => ['required', Rule::exists('tindakans', 'id')->where('kategori', Tindakan::PAKET_MCU)->where('is_active', true)],
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', $o)->where('is_active', true)],
            'penjamin_id' => ['required', Rule::exists('penjamins', 'id')->where('is_active', true)->whereNot('jenis', 'bpjs')],
            'keperluan' => 'required|in:'.implode(',', array_keys(McuPemeriksaan::KEPERLUAN)),
            'instansi' => 'nullable|string|max:150',
            'peserta' => 'required|array|min:1|max:100',
            'peserta.*.pasien_id' => ['required', 'distinct', Rule::exists('pasiens', 'id')->where('outlet_id', $o)],
            'peserta.*.jabatan' => 'nullable|string|max:100',
        ], ['peserta.required' => 'Pilih minimal satu peserta.', 'peserta.*.pasien_id.distinct' => 'Peserta yang sama dipilih dua kali.',
            'penjamin_id.exists' => 'MCU tidak ditanggung BPJS; pilih umum, asuransi, atau perusahaan.'], ['paket_id' => 'paket']);

        $paket = Tindakan::with('paketItems')->findOrFail($data['paket_id']);
        $jenisAktif = $paket->paketItems->pluck('jenis_penunjang')->filter()->unique()->reject(fn ($j) => Penunjang::aktif($j));
        if ($jenisAktif->isNotEmpty()) {
            throw ValidationException::withMessages(['paket_id' => 'Paket berisi pemeriksaan '.$jenisAktif->map(fn ($j) => OrderPenunjang::JENIS[$j])->join(' & ').' yang layanannya tidak aktif di outlet ini.']);
        }

        $jumlah = DB::transaction(function () use ($data, $paket): int {
            $poli = Poli::unitMcu(buat: true);
            $tarif = Tarif::untuk(Penjamin::find($data['penjamin_id']), $poli);
            $harga = $tarif->tindakan($paket);
            $icd = Icd10::where('kode', 'Z00.0')->value('id');

            foreach ($data['peserta'] as $row) {
                $pasien = Pasien::whereKey($row['pasien_id'])->lockForUpdate()->firstOrFail();
                $sudah = McuPemeriksaan::whereNull('divalidasi_at')->whereHas('kunjungan', fn ($q) => $q->where('pasien_id', $pasien->id)->whereNotIn('status', ['batal']))->exists();
                if ($sudah) {
                    throw ValidationException::withMessages(['peserta' => "{$pasien->nama} masih memiliki MCU yang belum selesai."]);
                }
                $k = Kunjungan::daftarkan([
                    'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $data['dokter_id'], 'penjamin_id' => $data['penjamin_id'],
                    'keluhan' => 'Medical check-up: '.$paket->nama, 'sumber' => 'mcu',
                ], today());
                $k->update(['status' => 'diperiksa', 'dipanggil_at' => now()]);
                $k->tindakans()->create(['tindakan_id' => $paket->id, 'qty' => 1, 'tarif' => $harga, 'subtotal' => $harga]);
                if ($icd) {
                    $k->diagnosas()->create(['icd10_id' => $icd, 'jenis' => 'primer']);
                }

                // Order lab & radiologi isi paket: tarif item 0 karena sudah termasuk harga paket
                foreach ($paket->paketItems->groupBy('jenis_penunjang') as $jenis => $items) {
                    if (! $jenis) {
                        continue;
                    }
                    $order = OrderPenunjang::create([
                        'kunjungan_id' => $k->id, 'jenis' => $jenis, 'no_order' => OrderPenunjang::nomorBaru($jenis), 'status' => 'diminta',
                        'dokter_id' => $data['dokter_id'], 'diminta_oleh' => auth()->id(), 'catatan_klinis' => 'MCU — '.$paket->nama,
                    ]);
                    foreach ($items as $t) {
                        $order->items()->create(['tindakan_id' => $t->id, 'tarif' => 0]);
                    }
                }

                McuPemeriksaan::create([
                    'kunjungan_id' => $k->id, 'paket_id' => $paket->id, 'keperluan' => $data['keperluan'],
                    'instansi' => $data['instansi'] ?? null, 'jabatan' => $row['jabatan'] ?? null,
                ]);
            }

            foreach ($paket->paketItems->pluck('jenis_penunjang')->filter()->unique() as $jenis) {
                Notif::peran([$jenis === 'lab' ? 'analis' : 'radiografer'], 'penunjang', 'Order MCU: '.count($data['peserta']).' peserta', [
                    'pesan' => $paket->nama.($data['instansi'] ?? null ? ' · '.$data['instansi'] : ''), 'url' => route('penunjang.index', $jenis),
                ]);
            }

            return count($data['peserta']);
        });

        return redirect()->route('mcu.index')->with('success', "{$jumlah} peserta MCU terdaftar ({$paket->nama}). Order lab & radiologi sudah dikirim.");
    }

    public function show(McuPemeriksaan $mcu): View
    {
        $mcu->load(['kunjungan.pasien', 'kunjungan.dokter', 'kunjungan.penjamin', 'kunjungan.pembayaran', 'paket.paketItems', 'pemeriksa', 'validator']);

        return view('mcu.show', ['m' => $mcu, 'k' => $mcu->kunjungan, 'orders' => $mcu->orders()]);
    }

    /** Simpan anamnesis & pemeriksaan fisik (perawat / dokter). */
    /** Pilihan yang tidak berlaku dibuang: pajanan bila dijawab bukan "ya", satuan kerja dan lama bekerja bila tidak bekerja. */
    private function bersihkanPekerjaan(array $a): array
    {
        foreach (array_keys(config('satusehat_mcu.pajanan')) as $g) {
            if (($a["pajanan_$g"] ?? null) !== 'ya') {
                unset($a["pajanan_{$g}_opsi"], $a["pajanan_{$g}_ket"]);
            } elseif (! in_array('lain', $a["pajanan_{$g}_opsi"] ?? [], true)) {
                unset($a["pajanan_{$g}_ket"]);
            }
        }
        if (! in_array($a['merokok_status'] ?? null, ['ya', 'berhenti'], true)) {
            unset($a['merokok_tahun'], $a['merokok_batang']);
        }
        if (($a['status_bekerja'] ?? null) !== 'bekerja') {
            unset($a['satuan_kerja'], $a['lama_bekerja']);
        }

        return $a;
    }

    /**
     * Buang isian kosong, termasuk di dalam kelompok pemeriksaan fisik rinci.
     *
     * @param  array<string, mixed>  $fisik
     * @return array<string, mixed>
     */
    private function bersihkanFisik(array $fisik): array
    {
        if (isset($fisik['rinci'])) {
            $fisik['rinci'] = array_filter($fisik['rinci'], fn ($v) => filled($v));
        }

        return array_filter($fisik, fn ($v) => filled($v));
    }

    public function simpan(Request $request, McuPemeriksaan $mcu): RedirectResponse
    {
        $this->pastikanTerbuka($mcu);
        $rules = ['jabatan' => 'nullable|string|max:100'];
        foreach (array_keys(McuPemeriksaan::ANAMNESIS) as $f) {
            $rules["anamnesis.$f"] = 'nullable|string|max:1000';
        }
        foreach (array_keys(McuPemeriksaan::FISIK) as $f) {
            $rules["fisik.$f"] = 'nullable|string|max:255';
        }
        $rules['anamnesis.pendidikan'] = 'nullable|in:'.implode(',', array_keys(config('satusehat_mcu.pendidikan')));
        $rules['anamnesis.status_bekerja'] = 'nullable|in:bekerja,tidak';
        $rules['anamnesis.satuan_kerja'] = 'nullable|string|max:150';
        $rules['anamnesis.lama_bekerja'] = 'nullable|in:'.implode(',', array_keys(config('satusehat_mcu.lama_bekerja')));
        $rules['anamnesis.merokok_status'] = 'nullable|in:tidak,ya,berhenti';
        $rules['anamnesis.merokok_tahun'] = 'nullable|integer|between:0,80';
        $rules['anamnesis.merokok_batang'] = 'nullable|integer|between:0,100';
        $rules['anamnesis.vape_status'] = 'nullable|in:tidak,ya,berhenti';
        $rules['anamnesis.alkohol_status'] = 'nullable|in:tidak,ya,berhenti';
        $rules['anamnesis.aktivitas_fisik'] = 'nullable|in:kurang,cukup';
        foreach (array_keys(config('satusehat_mcu.tb')) as $n) {
            $rules["anamnesis.tb_$n"] = 'nullable|in:ya,tidak';
        }
        foreach (config('satusehat_mcu.pajanan') as $g => $c) {
            $rules["anamnesis.pajanan_$g"] = 'nullable|in:ya,tidak';
            $rules["anamnesis.pajanan_{$g}_opsi"] = 'nullable|array';
            $rules["anamnesis.pajanan_{$g}_opsi.*"] = 'in:'.implode(',', array_keys($c['opsi']));
            $rules["anamnesis.pajanan_{$g}_ket"] = 'nullable|string|max:255';
        }
        $rules['fisik.tinggi'] = 'nullable|numeric|between:50,250';
        $rules['fisik.berat'] = 'nullable|numeric|between:2,300';
        $rules['fisik.td'] = ['nullable', 'regex:/^\d{2,3}\/\d{2,3}$/'];
        $rules['fisik.buta_warna'] = 'nullable|in:'.implode(',', array_keys(McuPemeriksaan::BUTA_WARNA));
        $rules['fisik.gigi_kondisi'] = 'nullable|array';
        $rules['fisik.gigi_kondisi.*'] = 'in:'.implode(',', array_keys(config('satusehat_mcu.gigi')));
        foreach (['kanan', 'kiri'] as $sisi) {
            $rules["fisik.pendengaran_$sisi"] = 'nullable|in:'.implode(',', array_keys(config('satusehat_mcu.pendengaran')));
        }
        foreach (McuPemeriksaan::isianRinci() as $i) {
            $rules['fisik.rinci.'.$i['kunci']] = 'nullable|in:'.implode(',', array_keys(config('satusehat_fisik_rinci.opsi.'.$i['item']['opsi'])));
        }
        foreach (['kanan', 'kiri'] as $sisi) {
            $rules["fisik.rinci.mata_tio_$sisi"] = 'nullable|numeric|between:0,80';
            $rules["fisik.rinci.mata_tioint_$sisi"] = 'nullable|in:'.implode(',', array_keys(config('satusehat_fisik_rinci.opsi.tio')));
            $rules["fisik.rinci.mata_refjauh_{$sisi}_sph"] = 'nullable|numeric|between:-30,30';
            $rules["fisik.rinci.mata_refjauh_{$sisi}_cyl"] = 'nullable|numeric|between:-15,15';
            $rules["fisik.rinci.mata_refjauh_{$sisi}_axis"] = 'nullable|integer|between:0,180';
            $rules["fisik.rinci.mata_refdekat_$sisi"] = 'nullable|numeric|between:0,10';
        }
        $data = $request->validate($rules, ['fisik.td.regex' => 'Format tekanan darah: 120/80.'], ['fisik.tinggi' => 'tinggi badan', 'fisik.berat' => 'berat badan']);

        $mcu->update([
            'jabatan' => $data['jabatan'] ?? $mcu->jabatan,
            'anamnesis' => array_filter($this->bersihkanPekerjaan($data['anamnesis'] ?? []), fn ($v) => filled($v)),
            'fisik' => $this->bersihkanFisik($data['fisik'] ?? []),
            'diperiksa_oleh' => auth()->id(),
        ]);

        return back()->with('success', 'Pemeriksaan fisik MCU disimpan.');
    }

    /** Kesimpulan & validasi dokter: syarat pemeriksaan fisik terisi dan seluruh hasil penunjang paket sudah divalidasi. */
    public function validasi(Request $request, McuPemeriksaan $mcu): RedirectResponse
    {
        $this->pastikanTerbuka($mcu);
        $data = $request->validate([
            'kategori' => 'required|in:'.implode(',', array_keys(McuPemeriksaan::KATEGORI)),
            'temuan' => 'nullable|required_unless:kategori,fit|string|max:3000',
            'saran' => 'nullable|string|max:3000',
            'hubungan_kerja' => 'nullable|in:ada,tidak',
            'hubungan_kerja_catatan' => 'nullable|string|max:500',
            'status_kesehatan' => 'nullable|in:'.implode(',', array_keys(config('satusehat_mcu.status_kesehatan.nilai'))),
        ], ['temuan.required_unless' => 'Tuliskan temuan yang mendasari kesimpulan selain "Fit".']);
        if (($data['hubungan_kerja'] ?? null) !== 'ada') {
            $data['hubungan_kerja_catatan'] = null;
        }

        DB::transaction(function () use ($mcu, $data): void {
            $m = McuPemeriksaan::whereKey($mcu->id)->lockForUpdate()->firstOrFail();
            $this->pastikanTerbuka($m);
            if (empty($m->fisik['td']) || empty($m->fisik['tinggi']) || empty($m->fisik['berat'])) {
                throw ValidationException::withMessages(['kategori' => 'Lengkapi pemeriksaan fisik (minimal tinggi, berat & tekanan darah) sebelum validasi.']);
            }
            $p = $m->progresPenunjang();
            if ($p['selesai'] < $p['total']) {
                throw ValidationException::withMessages(['kategori' => "Hasil penunjang belum lengkap ({$p['selesai']}/{$p['total']} order selesai)."]);
            }
            $m->update($data + ['divalidasi_oleh' => auth()->id(), 'divalidasi_at' => now()]);

            // Lembar MCU menjadi rekam medis kunjungan (terfinalisasi), kunjungan masuk kasir bila belum dibayar
            $k = Kunjungan::with('pembayaran')->lockForUpdate()->findOrFail($m->kunjungan_id);
            $imt = $m->imt();
            $pm = $k->pemeriksaan()->updateOrCreate([], [
                'tekanan_darah' => $m->fisik['td'] ?? null, 'nadi' => $m->fisik['nadi'] ?? null, 'suhu' => $m->fisik['suhu'] ?? null,
                'respirasi' => $m->fisik['respirasi'] ?? null, 'berat_badan' => $m->fisik['berat'] ?? null, 'tinggi_badan' => $m->fisik['tinggi'] ?? null,
                'subjektif' => collect($m->anamnesis ?? [])->only(array_keys(McuPemeriksaan::ANAMNESIS))->map(fn ($v, $f) => McuPemeriksaan::ANAMNESIS[$f].': '.$v)
                    ->concat(collect($m->ringkasPekerjaan())->map(fn ($v, $l) => $l.': '.$v))->join("\n") ?: 'Medical check-up',
                'objektif' => collect($m->fisik ?? [])->except(['td', 'nadi', 'suhu', 'respirasi', 'berat', 'tinggi', 'gigi_kondisi', 'pendengaran_kanan', 'pendengaran_kiri', 'rinci'])
                    ->map(fn ($v, $f) => McuPemeriksaan::FISIK[$f][0].': '.$v)
                    ->when($m->fisik['gigi_kondisi'] ?? null, fn ($c, $g) => $c->prepend('Gigi: '.collect($g)->map(fn ($x) => config("satusehat_mcu.gigi.$x.0"))->join(', '), 'gigi_kondisi'))
                    ->when(($m->fisik['pendengaran_kanan'] ?? null) || ($m->fisik['pendengaran_kiri'] ?? null), fn ($c) => $c->prepend('Pendengaran kanan: '.(config('satusehat_mcu.pendengaran.'.($m->fisik['pendengaran_kanan'] ?? '').'.0') ?? '—').'; kiri: '.(config('satusehat_mcu.pendengaran.'.($m->fisik['pendengaran_kiri'] ?? '').'.0') ?? '—'), 'pendengaran_sisi'))
                    ->concat(collect($m->ringkasRinci())->map(fn ($v, $l) => $l.': '.$v))
                    ->join("\n").($imt ? "\nIMT {$imt['nilai']} ({$imt['kategori']})" : ''),
                'asesmen' => 'Kesimpulan MCU: '.McuPemeriksaan::KATEGORI[$data['kategori']][0].($data['temuan'] ?? null ? "\n".$data['temuan'] : ''),
                'plan' => $data['saran'] ?? null, 'tindak_lanjut' => 'pulang', 'user_id' => auth()->id(),
            ]);
            $pm->finalisasi(auth()->id());
            if (! $k->pembayaran && in_array($k->status, ['menunggu', 'dipanggil', 'diperiksa'], true)) {
                $k->update(['status' => 'kasir', 'selesai_periksa_at' => now(), 'ss_status' => 'belum']);
                Notif::peran('kasir', 'kasir', 'Tagihan MCU: '.$k->pasien()->value('nama'), ['pesan' => $m->paket->nama, 'url' => route('kasir.show', $k)]);
            }
        });

        $satusehat = app(SatuSehatService::class);
        if ($satusehat->autoSync()) {
            try {
                $satusehat->kirimKunjungan(Kunjungan::findOrFail($mcu->kunjungan_id));
            } catch (SatuSehatException $e) {
                session()->flash('warning', 'Validasi tersimpan, tetapi pengiriman ke SATUSEHAT gagal: '.$e->getMessage());
            }
        }

        return redirect()->route('mcu.show', $mcu)->with('success', 'Kesimpulan MCU divalidasi. Surat hasil MCU siap dicetak.');
    }

    /** Kirim ke kasir lebih awal (bayar di muka sebelum hasil keluar). */
    public function tagih(McuPemeriksaan $mcu): RedirectResponse
    {
        $k = $mcu->kunjungan;
        abort_if($k->pembayaran || ! in_array($k->status, ['menunggu', 'dipanggil', 'diperiksa'], true), 422, 'Tagihan sudah dikirim atau dibayar.');
        $k->update(['status' => 'kasir', 'selesai_periksa_at' => now()]);

        return back()->with('success', 'Tagihan MCU dikirim ke kasir. Hasil tetap dapat dilengkapi setelah pembayaran.');
    }

    public function cetak(McuPemeriksaan $mcu): View
    {
        abort_unless($mcu->tervalidasi(), 404);
        $mcu->kunjungan->pastikanBolehCetakSurat(request()->user());
        $mcu->load(['kunjungan.pasien', 'kunjungan.dokter', 'paket', 'validator']);

        return view('mcu.cetak', ['m' => $mcu, 'k' => $mcu->kunjungan, 'orders' => $mcu->orders(), 'klinik' => Outlet::aktif()->identitas()]);
    }

    /** Rekap hasil MCU satu perusahaan/instansi dalam rentang tanggal (untuk laporan ke HRD). */
    public function rekap(Request $request): View
    {
        $data = $request->validate(['instansi' => 'required|string|max:150', 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        $dari = $request->date('dari') ?? now()->startOfMonth();
        $sampai = $request->date('sampai') ?? today();
        $mcu = McuPemeriksaan::with(['kunjungan.pasien', 'paket', 'validator'])->where('instansi', $data['instansi'])
            ->whereHas('kunjungan', fn ($q) => $q->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])->where('status', '!=', 'batal'))
            ->get()->sortBy(fn ($m) => $m->kunjungan->pasien->nama)->values();

        return view('mcu.rekap', ['mcu' => $mcu, 'instansi' => $data['instansi'], 'dari' => $dari, 'sampai' => $sampai, 'klinik' => Outlet::aktif()->identitas()]);
    }

    /** Daftar paket MCU beserta isi pemeriksaan lab/radiologinya. */
    public function paket(): View
    {
        return view('mcu.paket', [
            'pakets' => Tindakan::paketMcu()->with('paketItems')->orderBy('tarif')->get(),
            'katalog' => Tindakan::active()->whereNotNull('jenis_penunjang')->orderBy('jenis_penunjang')->orderBy('nama')->get(),
        ]);
    }

    /** Buat paket baru atau ubah paket (nama, harga umum, isi pemeriksaan, aktif). */
    public function simpanPaket(Request $request, ?Tindakan $paket = null): RedirectResponse
    {
        abort_if($paket && $paket->kategori !== Tindakan::PAKET_MCU, 404);
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:20', Rule::unique('tindakans', 'kode')->ignore($paket)],
            'nama' => 'required|string|max:150',
            'tarif' => 'required|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'items' => 'required|array|min:1',
            'items.*' => ['integer', Rule::exists('tindakans', 'id')->whereNotNull('jenis_penunjang')],
        ], ['items.required' => 'Pilih minimal satu pemeriksaan isi paket.']);

        DB::transaction(function () use ($data, $paket): void {
            $p = $paket ?? new Tindakan(['kategori' => Tindakan::PAKET_MCU, 'icd9_kode' => '89.7']);
            $p->fill(['kode' => $data['kode'], 'nama' => $data['nama'], 'tarif' => $data['tarif'], 'is_active' => (bool) ($data['is_active'] ?? false)])->save();
            $p->paketItems()->sync($data['items']);
        });

        return redirect()->route('mcu.paket')->with('success', 'Paket '.$data['nama'].' disimpan. Harga khusus perusahaan diatur lewat kelompok tarif penjamin.');
    }

    private function pastikanTerbuka(McuPemeriksaan $mcu): void
    {
        if ($mcu->tervalidasi()) {
            throw ValidationException::withMessages(['kategori' => 'MCU sudah divalidasi dan terkunci.']);
        }
    }
}
