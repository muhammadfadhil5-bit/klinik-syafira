<?php

namespace App\Http\Controllers;

use App\Models\Bed;
use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Pembayaran;
use App\Models\Penjamin;
use App\Models\RanapCppt;
use App\Models\RanapKamar;
use App\Models\RanapTagihan;
use App\Models\RawatInap;
use App\Models\RmeAkses;
use App\Models\Ruang;
use App\Models\Tindakan;
use App\Services\Erp\Akuntansi;
use App\Services\RevisiPelayanan;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatRawatInap;
use App\Services\SatuSehat\SatuSehatService;
use App\Services\Tarif;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Rawat inap: peta bed, admisi, CPPT, order, pindah kamar, deposit, pulang & pelunasan. */
class RawatInapController extends Controller
{
    private function pastikanModul(): void
    {
        abort_unless(Outlet::aktif()->rawat_inap, 404, 'Outlet ini tidak menyediakan layanan rawat inap. Aktifkan di Setelan Outlet → Profil.');
    }

    /** Ambil ulang rawat inap dengan kunci baris (panggil di dalam transaksi) untuk aksi yang mengubah status/bed/tagihan. */
    private function kunciRawatInap(RawatInap $ri): RawatInap
    {
        return RawatInap::whereKey($ri->id)->lockForUpdate()->firstOrFail();
    }

    private function pastikanDirawat(RawatInap $ri): void
    {
        abort_unless($ri->aktif(), 422, 'Pasien sudah pulang; data rawat inap terkunci.');
    }

    private function pastikanBolehOrder(RawatInap $ri, ?string $jenis = null): void
    {
        $role = auth()->user()->role;
        if ($role === 'apoteker') {
            abort_unless($jenis === 'obat', 403, 'Farmasi hanya dapat mengelola order obat.');
            abort_unless(in_array($ri->status, ['dirawat', 'pulang'], true), 422, 'Tagihan rawat inap sudah selesai.');

            return;
        }
        if (in_array($role, ['kasir', 'admin', 'admin_outlet'], true)) {
            abort_unless(in_array($ri->status, ['dirawat', 'pulang'], true), 422, 'Tagihan rawat inap sudah selesai.');

            return;
        }
        $this->pastikanDirawat($ri);
    }

    /** Kirim otomatis ke SATUSEHAT (bila aktif di outlet); kegagalan tidak membatalkan proses klinis. */
    private function sinkronSatuSehat(RawatInap $ri): void
    {
        $ss = app(SatuSehatRawatInap::class);
        if (! $ss->autoSync()) {
            return;
        }
        try {
            $ss->kirim($ri->fresh());
        } catch (SatuSehatException $e) {
            session()->flash('warning', 'Data tersimpan, tetapi pengiriman ke SATUSEHAT gagal: '.$e->getMessage());
        }
    }

    /** Kirim / lanjutkan pengiriman episode ke SATUSEHAT secara manual. */
    public function kirimSatuSehat(RawatInap $rawatInap)
    {
        $this->pastikanModul();
        abort_if($rawatInap->status === 'batal', 422);
        try {
            app(SatuSehatRawatInap::class)->kirim($rawatInap);
        } catch (SatuSehatException $e) {
            return back()->with('error', 'SATUSEHAT: '.$e->getMessage());
        }
        $st = SatuSehatRawatInap::STATUS[$rawatInap->fresh()->ss_status][0] ?? '';

        return back()->with('success', "SATUSEHAT: {$rawatInap->no_ranap} — $st.");
    }

    // ------------------------------------------------------------------ daftar & peta bed

    public function index(Request $request)
    {
        $this->pastikanModul();
        $ruangs = Ruang::active()->with(['beds.rawatInapAktif.pasien', 'beds.rawatInapAktif.dokter'])->orderBy('kode')->get();
        $beds = $ruangs->flatMap->beds;

        $tab = $request->query('tab', 'dirawat');
        $daftar = RawatInap::with(['pasien', 'dokter', 'bed.ruang', 'penjamin'])
            ->when($tab === 'dirawat', fn ($q) => $q->where('status', 'dirawat'))
            ->when($tab === 'pulang', fn ($q) => $q->where('status', 'pulang'))
            ->when($tab === 'selesai', fn ($q) => $q->where('status', 'lunas')->latest('keluar_at')->limit(50))
            ->when($request->q, fn ($q, $s) => $q->whereHas('pasien', fn ($p) => $p->cari($s)))
            ->orderBy('masuk_at')->get();

        $tt = max(1, $beds->whereNotIn('status', ['rusak'])->count());
        $ringkas = [
            'terisi' => $beds->where('status', 'terisi')->count(), 'kosong' => $beds->where('status', 'kosong')->count(),
            'dibersihkan' => $beds->where('status', 'dibersihkan')->count(), 'bor' => round($beds->where('status', 'terisi')->count() / $tt * 100),
            'menunggu_bayar' => RawatInap::where('status', 'pulang')->count(),
        ];

        return view('rawat-inap.index', compact('ruangs', 'daftar', 'tab', 'ringkas'));
    }

    // ------------------------------------------------------------------ admisi

    public function create(Request $request)
    {
        $this->pastikanModul();
        $kunjungan = $request->kunjungan_id ? Kunjungan::with(['pasien', 'dokter', 'penjamin', 'diagnosas.icd10', 'poli'])->find($request->kunjungan_id) : null;

        return view('rawat-inap.admisi', [
            'kunjungan' => $kunjungan,
            'perluDiagnosaMasuk' => $this->ditutupTanpaRekamMedis($kunjungan),
            'pasien' => $kunjungan?->pasien ?? ($request->pasien_id ? Pasien::find($request->pasien_id) : null),
            'beds' => Bed::with('ruang')->where('status', 'kosong')->whereHas('ruang', fn ($q) => $q->where('is_active', true))->get()->sortBy(fn ($b) => $b->ruang->kode.$b->kode),
            'dokters' => Dokter::active()->orderBy('nama')->get(),
            'penjamins' => Penjamin::active()->get(),
        ]);
    }

    /** Kunjungan poli asal yang akan ditutup oleh admisi: belum diperiksa tuntas dan belum ada yang perlu ditagih. */
    private function akanDitutupAdmisi(?Kunjungan $k): bool
    {
        $belumAdaTagihan = ! $k?->pembayaran && ! $k?->tindakans()->exists() && ! $k?->resep()->exists();

        return $k && in_array($k->status, ['menunggu', 'dipanggil', 'diperiksa'], true) && $belumAdaTagihan;
    }

    /** Admisi yang menutup kunjungan poli tanpa rekam medis final dan tanpa diagnosa: diagnosa masuk ICD-10 diwajibkan (Encounter.diagnosis wajib). */
    private function ditutupTanpaRekamMedis(?Kunjungan $k): bool
    {
        return $this->akanDitutupAdmisi($k) && ! $k->pemeriksaan?->isFinal() && ! $k->diagnosas()->exists();
    }

    public function store(Request $request)
    {
        $this->pastikanModul();
        $o = Outlet::aktif()->id;
        $data = $request->validate([
            'pasien_id' => ['required', Rule::exists('pasiens', 'id')->where('outlet_id', $o)],
            'kunjungan_id' => ['nullable', Rule::exists('kunjungans', 'id')->where('outlet_id', $o)],
            'dokter_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', $o)],
            'penjamin_id' => 'required|exists:penjamins,id',
            'bed_id' => ['required', Rule::exists('beds', 'id')->where('outlet_id', $o)],
            'asal' => 'required|in:'.implode(',', array_keys(RawatInap::ASAL)),
            'diagnosa_masuk' => 'required|string|max:255',
            'icd10_masuk_id' => [Rule::requiredIf(fn () => $this->ditutupTanpaRekamMedis($request->filled('kunjungan_id') ? Kunjungan::find($request->kunjungan_id) : null)), 'nullable', 'exists:icd10s,id'],
            'diet' => 'nullable|string|max:100',
            'catatan_admisi' => 'nullable|string|max:1000',
            'deposit' => 'nullable|numeric|min:0',
            'metode_deposit' => 'nullable|required_with:deposit|in:tunai,debit,qris,transfer',
        ], [], ['dokter_id' => 'DPJP', 'bed_id' => 'tempat tidur', 'diagnosa_masuk' => 'diagnosa masuk', 'icd10_masuk_id' => 'diagnosa masuk (ICD-10)']);

        if (RawatInap::where('pasien_id', $data['pasien_id'])->where('status', 'dirawat')->exists()) {
            throw ValidationException::withMessages(['pasien_id' => 'Pasien masih tercatat dirawat.']);
        }

        $ri = DB::transaction(function () use ($data) {
            $bed = Bed::with('ruang')->whereKey($data['bed_id'])->lockForUpdate()->first();
            if ($bed->status !== 'kosong') {
                throw ValidationException::withMessages(['bed_id' => "Bed {$bed->kode} tidak tersedia ({$bed->status})."]);
            }

            $ri = RawatInap::create(collect($data)->except(['deposit', 'metode_deposit'])->all() + [
                'no_ranap' => RawatInap::nomorBaru(Outlet::aktif()), 'masuk_at' => now(), 'status' => 'dirawat', 'user_id' => auth()->id(), 'ss_status' => 'belum',
            ]);
            $ri->kamars()->create(['bed_id' => $bed->id, 'kelas' => $bed->ruang->kelas, 'tarif_harian' => $bed->ruang->tarif_harian, 'mulai' => $ri->masuk_at, 'alasan' => 'Admisi']);
            $bed->update(['status' => 'terisi']);

            if ($ri->kunjungan_id) {
                $k = Kunjungan::find($ri->kunjungan_id);
                // Kunjungan asal ditutup sebagai "dirawat inap" hanya bila belum ada yang perlu ditagih;
                // kunjungan berstatus kasir atau yang sudah berisi tindakan/resep tetap diselesaikan lewat kasir.
                if ($this->akanDitutupAdmisi($k)) {
                    $k->update(['status' => 'selesai']);
                }
            }
            if (! empty($data['deposit']) && $data['deposit'] > 0) {
                $this->catatDeposit($ri, (float) $data['deposit'], $data['metode_deposit']);
            }

            return $ri;
        });

        // Kunjungan asal dikirim lebih dulu (supaya Encounter rawat inap bisa menautkan partOf): yang sudah terkirim disusul permintaan rawat inapnya,
        // dan yang ditutup karena admisi sebelum pemeriksaannya final tetap dikirim tanpa data klinis (PT-5 opsi b). Gagal kirim tidak menghentikan admisi.
        $satusehat = app(SatuSehatService::class);
        $asal = $ri->kunjungan_id ? Kunjungan::find($ri->kunjungan_id) : null;
        $perluDisusul = $asal?->ss_encounter_id && $asal->pemeriksaan?->isFinal();
        $tertutupTanpaRekamMedis = $asal && ! $asal->ss_encounter_id && $asal->status === 'selesai' && ! $asal->pemeriksaan?->isFinal();
        if ($satusehat->autoSync() && ($perluDisusul || $tertutupTanpaRekamMedis)) {
            try {
                $satusehat->kirimKunjungan($asal);
            } catch (SatuSehatException $e) {
                session()->flash('warning', 'Admisi tersimpan, tetapi pengiriman kunjungan asal ke SATUSEHAT gagal: '.$e->getMessage());
            }
        }

        $this->sinkronSatuSehat($ri);

        return redirect()->route('rawat-inap.show', $ri)->with('success', "Pasien diterima rawat inap — {$ri->no_ranap}, bed {$ri->bed->kode}.");
    }

    // ------------------------------------------------------------------ detail

    public function show(Request $request, RawatInap $rawatInap)
    {
        $ri = $rawatInap->load(['pasien.penjamin', 'dokter', 'penjamin', 'bed.ruang', 'kamars.bed.ruang', 'cppts.user', 'cppts.verifikator', 'deposits.user', 'diagnosaAkhir', 'kasir', 'revisis.user']);
        RmeAkses::catat($ri->pasien_id, 'lihat', $ri->kunjungan_id);
        $tab = $request->query('tab', 'cppt');

        return view('rawat-inap.show', [
            'ri' => $ri, 'tab' => $tab, 'rincian' => $ri->rincian(),
            'bedKosong' => $ri->aktif() ? Bed::with('ruang')->where('status', 'kosong')->get()->sortBy(fn ($b) => $b->ruang->kode.$b->kode) : collect(),
            'vital' => $ri->cppts->filter(fn ($c) => $c->nadi || $c->suhu || $c->tekanan_darah)->sortBy('waktu')->values(),
        ]);
    }

    public function cetakResume(RawatInap $rawatInap)
    {
        abort_if($rawatInap->aktif(), 422, 'Resume tersedia setelah pasien pulang.');
        $rawatInap->load(['pasien.penjamin', 'dokter', 'penjamin', 'kamars.bed.ruang', 'diagnosaAkhir', 'cppts']);
        RmeAkses::catat($rawatInap->pasien_id, 'cetak', $rawatInap->kunjungan_id);

        return view('rawat-inap.resume', ['ri' => $rawatInap, 'klinik' => Outlet::aktif()->identitas()]);
    }

    // ------------------------------------------------------------------ CPPT

    public function cppt(Request $request, RawatInap $rawatInap)
    {
        $this->pastikanDirawat($rawatInap);
        $data = $request->validate([
            'profesi' => 'required|in:'.implode(',', array_keys(RawatInap::PROFESI)),
            'waktu' => 'required|date|before_or_equal:now|after_or_equal:'.$rawatInap->masuk_at->toDateTimeString(),
            'subjektif' => 'nullable|string|max:3000', 'objektif' => 'nullable|string|max:3000', 'asesmen' => 'nullable|string|max:3000',
            'plan' => 'nullable|string|max:3000', 'instruksi' => 'nullable|string|max:2000',
            'tekanan_darah' => ['nullable', 'regex:/^\d{2,3}\/\d{2,3}$/'], 'nadi' => 'nullable|integer|between:20,250',
            'suhu' => 'nullable|numeric|between:30,45', 'respirasi' => 'nullable|integer|between:4,80', 'spo2' => 'nullable|integer|between:40,100',
        ], [], ['tekanan_darah' => 'tekanan darah']);
        if (! collect($data)->only(['subjektif', 'objektif', 'asesmen', 'plan', 'instruksi', 'nadi', 'suhu'])->filter()->count()) {
            throw ValidationException::withMessages(['subjektif' => 'Isi minimal satu bagian SOAP atau tanda vital.']);
        }
        $rawatInap->cppts()->create($data + ['user_id' => auth()->id()]);
        if ($rawatInap->ss_encounter_id && collect($data)->only(['tekanan_darah', 'nadi', 'suhu', 'respirasi', 'spo2'])->filter()->isNotEmpty()) {
            $this->sinkronSatuSehat($rawatInap);
        }

        return back()->with('success', 'CPPT dicatat.');
    }

    /** DPJP memverifikasi (tanda tangan) CPPT profesi lain. */
    public function verifikasiCppt(RawatInap $rawatInap, RanapCppt $cppt)
    {
        abort_unless($cppt->rawat_inap_id === $rawatInap->id, 404);
        abort_unless($rawatInap->dokter->user_id === auth()->id() || auth()->user()->role === 'admin', 403, 'Hanya DPJP yang dapat memverifikasi CPPT.');
        $cppt->update(['verifikasi_dpjp_by' => auth()->id(), 'verifikasi_dpjp_at' => now()]);

        return back()->with('success', 'CPPT diverifikasi DPJP.');
    }

    // ------------------------------------------------------------------ order & tagihan

    public function order(Request $request, RawatInap $rawatInap)
    {
        $this->pastikanBolehOrder($rawatInap, (string) $request->input('jenis'));
        $o = Outlet::aktif()->id;
        $data = $request->validate([
            'jenis' => 'required|in:visite,tindakan,obat,lain',
            'tanggal' => 'required|date|before_or_equal:today|after_or_equal:'.$rawatInap->masuk_at->toDateString(),
            'dokter_id' => ['required_if:jenis,visite', 'nullable', Rule::exists('dokters', 'id')->where('outlet_id', $o)],
            'dokter_tindakan_id' => ['nullable', Rule::exists('dokters', 'id')->where('outlet_id', $o)],
            'tindakan_id' => 'required_if:jenis,tindakan|nullable|exists:tindakans,id',
            'obat_id' => ['required_if:jenis,obat', 'nullable', Rule::exists('obats', 'id')->where('outlet_id', $o)],
            'uraian' => 'required_if:jenis,lain|nullable|string|max:200',
            'qty' => 'required|numeric|min:0.5|max:1000',
            'harga' => 'required_if:jenis,lain|nullable|numeric|min:0',
        ], ['dokter_id.required_if' => 'Pilih dokter yang visite.', 'tindakan_id.required_if' => 'Pilih tindakan.', 'obat_id.required_if' => 'Pilih obat.']);

        DB::transaction(function () use ($data, $rawatInap) {
            $tarif = Tarif::untuk($rawatInap->penjamin);
            [$uraian, $harga] = match ($data['jenis']) {
                'visite' => (function () use ($data, $tarif) {
                    $d = Dokter::find($data['dokter_id']);

                    return ['Visite '.$d->nama, $tarif->konsul($d)];
                })(),
                'tindakan' => (function () use ($data, $tarif) {
                    $t = Tindakan::find($data['tindakan_id']);

                    return [$t->nama, $tarif->tindakan($t)];
                })(),
                'obat' => (function () use ($data, $rawatInap, $tarif) {
                    $obat = Obat::find($data['obat_id']);
                    try {
                        $obat->mutasi(-(int) ceil($data['qty']), 'keluar', 'Rawat inap '.$rawatInap->pasien->nama, $rawatInap->no_ranap);
                    } catch (\DomainException $e) {
                        throw ValidationException::withMessages(['obat_id' => $e->getMessage()]);
                    }

                    return [$obat->nama.' ('.$obat->satuan.')', $tarif->obat($obat)];
                })(),
                default => [$data['uraian'], (float) $data['harga']],
            };
            $qty = $data['jenis'] === 'obat' ? ceil($data['qty']) : (float) $data['qty'];
            // Dokter penerima jasa medis: dokter visite, atau pelaksana tindakan (default DPJP)
            $dokterId = match ($data['jenis']) {
                'visite' => $data['dokter_id'],
                'tindakan' => $data['dokter_tindakan_id'] ?? $rawatInap->dokter_id,
                default => null,
            };
            $rawatInap->tagihans()->create([
                'tanggal' => $data['tanggal'], 'jenis' => $data['jenis'], 'uraian' => $uraian, 'qty' => $qty, 'harga' => $harga, 'subtotal' => round($qty * $harga, 2),
                'obat_id' => $data['obat_id'] ?? null, 'tindakan_id' => $data['tindakan_id'] ?? null, 'dokter_id' => $dokterId, 'user_id' => auth()->id(),
            ]);
        });

        return redirect()->route('rawat-inap.show', [$rawatInap, 'tab' => 'tagihan'])->with('success', 'Order dicatat ke tagihan berjalan.');
    }

    /** Revisi jumlah, harga, atau uraian item order/tagihan rawat inap (termasuk koreksi stok obat). */
    public function ubahOrder(Request $request, RawatInap $rawatInap, RanapTagihan $tagihan, RevisiPelayanan $revisi)
    {
        abort_unless($tagihan->rawat_inap_id === $rawatInap->id, 404);
        $this->pastikanBolehOrder($rawatInap, $tagihan->jenis);

        $data = $request->validate([
            'qty' => 'required|numeric|min:0.5|max:1000',
            'harga' => 'nullable|numeric|min:0',
            'uraian' => 'nullable|string|max:200',
            'alasan' => 'required|string|max:255',
        ], [], ['alasan' => 'alasan revisi']);

        DB::transaction(function () use ($rawatInap, $tagihan, $data, $revisi): void {
            $this->kunciRawatInap($rawatInap);
            $tagihan = RanapTagihan::whereKey($tagihan->id)->lockForUpdate()->firstOrFail();
            $sebelum = ['uraian' => $tagihan->uraian, 'qty' => (float) $tagihan->qty, 'harga' => (float) $tagihan->harga, 'subtotal' => (float) $tagihan->subtotal];
            $qtyBaru = $tagihan->jenis === 'obat' ? (float) ceil((float) $data['qty']) : (float) $data['qty'];
            $hargaBaru = array_key_exists('harga', $data) && $data['harga'] !== null && auth()->user()->role !== 'apoteker'
                ? (float) $data['harga']
                : (float) $tagihan->harga;
            $uraianBaru = $tagihan->jenis === 'lain' && filled($data['uraian'] ?? null)
                ? (string) $data['uraian']
                : $tagihan->uraian;

            if ($tagihan->obat_id) {
                $selisih = (int) $qtyBaru - (int) $tagihan->qty;
                if ($selisih !== 0) {
                    $obat = Obat::find($tagihan->obat_id);
                    try {
                        $obat?->mutasi(
                            -$selisih,
                            $selisih > 0 ? 'keluar' : 'koreksi',
                            ($selisih > 0 ? 'Revisi tambah obat rawat inap ' : 'Revisi retur obat rawat inap ').$rawatInap->pasien->nama,
                            $rawatInap->no_ranap
                        );
                    } catch (\DomainException $e) {
                        throw ValidationException::withMessages(['qty' => $e->getMessage()]);
                    }
                }
            }

            $tagihan->update([
                'uraian' => $uraianBaru,
                'qty' => $qtyBaru,
                'harga' => $hargaBaru,
                'subtotal' => round($qtyBaru * $hargaBaru, 2),
            ]);

            $sesudah = ['uraian' => $tagihan->uraian, 'qty' => (float) $tagihan->qty, 'harga' => (float) $tagihan->harga, 'subtotal' => (float) $tagihan->subtotal];
            $revisi->catat('ranap_order', $data['alasan'], $sebelum, $sesudah, null, $rawatInap->id);
        });

        return redirect()->route('rawat-inap.show', [$rawatInap, 'tab' => 'tagihan'])->with('success', 'Item order/tagihan berhasil direvisi.');
    }

    public function hapusOrder(RawatInap $rawatInap, RanapTagihan $tagihan, RevisiPelayanan $revisi)
    {
        abort_unless($tagihan->rawat_inap_id === $rawatInap->id, 404);
        $this->pastikanBolehOrder($rawatInap, $tagihan->jenis);
        DB::transaction(function () use ($rawatInap, $tagihan, $revisi): void {
            $this->kunciRawatInap($rawatInap);
            $tagihan = RanapTagihan::whereKey($tagihan->id)->lockForUpdate()->first();
            if (! $tagihan) {
                return; // sudah dihapus oleh permintaan lain (klik ganda)
            }
            $sebelum = ['uraian' => $tagihan->uraian, 'qty' => (float) $tagihan->qty, 'harga' => (float) $tagihan->harga, 'subtotal' => (float) $tagihan->subtotal];
            if ($tagihan->obat_id) {
                Obat::find($tagihan->obat_id)?->mutasi((int) $tagihan->qty, 'koreksi', 'Retur obat rawat inap', $rawatInap->no_ranap);
            }
            $tagihan->delete();
            $revisi->catat('ranap_order', 'Hapus item '.$sebelum['uraian'], $sebelum, null, null, $rawatInap->id);
        });

        return back()->with('success', 'Item dihapus'.($tagihan->obat_id ? ' dan obat dikembalikan ke stok.' : '.'));
    }

    // ------------------------------------------------------------------ pindah kamar & deposit

    public function pindah(Request $request, RawatInap $rawatInap)
    {
        $this->pastikanDirawat($rawatInap);
        $data = $request->validate(['bed_id' => ['required', Rule::exists('beds', 'id')->where('outlet_id', Outlet::aktif()->id)], 'alasan' => 'required|string|max:200']);
        DB::transaction(function () use ($rawatInap, $data) {
            // Kunci rawat inap dulu (urutan: rawat inap → bed) agar dua pindah kamar bersamaan tidak membuka dua kamar
            $rawatInap = $this->kunciRawatInap($rawatInap);
            $this->pastikanDirawat($rawatInap);
            $baru = Bed::with('ruang')->whereKey($data['bed_id'])->lockForUpdate()->first();
            if ($baru->status !== 'kosong') {
                throw ValidationException::withMessages(['bed_id' => 'Bed tujuan tidak tersedia.']);
            }
            $rawatInap->kamars()->whereNull('selesai')->update(['selesai' => now()]);
            $rawatInap->bed?->update(['status' => 'dibersihkan']);
            $rawatInap->kamars()->create(['bed_id' => $baru->id, 'kelas' => $baru->ruang->kelas, 'tarif_harian' => $baru->ruang->tarif_harian, 'mulai' => now(), 'alasan' => $data['alasan']]);
            $baru->update(['status' => 'terisi']);
            $rawatInap->update(['bed_id' => $baru->id]);
        });
        if ($rawatInap->ss_encounter_id) {
            $this->sinkronSatuSehat($rawatInap);
        }

        return back()->with('success', 'Pasien dipindahkan. Bed lama ditandai "dibersihkan".');
    }

    public function deposit(Request $request, RawatInap $rawatInap)
    {
        abort_if(in_array($rawatInap->status, ['lunas', 'batal'], true), 422, 'Rawat inap sudah selesai.');
        $data = $request->validate(['jumlah' => 'required|numeric|min:1000', 'metode' => 'required|in:tunai,debit,qris,transfer']);
        DB::transaction(function () use ($rawatInap, $data) {
            // Dikunci bersama pelunasan: deposit tidak boleh masuk setelah tagihan dilunasi
            $rawatInap = $this->kunciRawatInap($rawatInap);
            abort_if(in_array($rawatInap->status, ['lunas', 'batal'], true), 422, 'Rawat inap sudah selesai.');
            $this->catatDeposit($rawatInap, (float) $data['jumlah'], $data['metode']);
        });

        return back()->with('success', 'Deposit '.rp($data['jumlah']).' diterima.');
    }

    private function catatDeposit(RawatInap $ri, float $jumlah, string $metode): void
    {
        $d = $ri->deposits()->create(['tanggal' => now(), 'jumlah' => $jumlah, 'metode' => $metode, 'user_id' => auth()->id()]);
        Akuntansi::depositRanap($d, $ri->loadMissing('pasien'));
    }

    // ------------------------------------------------------------------ pulang & pelunasan

    public function pulang(Request $request, RawatInap $rawatInap)
    {
        $this->pastikanDirawat($rawatInap);
        $data = $request->validate([
            'cara_pulang' => 'required|in:'.implode(',', array_keys(RawatInap::CARA_PULANG)),
            'icd10_id' => 'required|exists:icd10s,id',
            'resume' => 'required|string|max:5000',
            'obat_pulang' => 'nullable|string|max:2000',
            'instruksi_pulang' => 'nullable|string|max:2000',
            'tanggal_kontrol' => 'nullable|date|after:today',
        ], [], ['icd10_id' => 'diagnosa utama', 'resume' => 'ringkasan perawatan']);

        DB::transaction(function () use ($rawatInap, $data) {
            $rawatInap = $this->kunciRawatInap($rawatInap);
            $this->pastikanDirawat($rawatInap);
            $rawatInap->kamars()->whereNull('selesai')->update(['selesai' => now()]);
            $rawatInap->bed?->update(['status' => 'dibersihkan']);
            $rawatInap->update($data + ['keluar_at' => now(), 'status' => 'pulang']);
        });
        $rawatInap->refresh();
        $this->sinkronSatuSehat($rawatInap);

        return redirect()->route('rawat-inap.show', [$rawatInap, 'tab' => 'tagihan'])->with('success', 'Pasien dipulangkan. Lanjutkan pelunasan di kasir.');
    }

    public function lunasi(Request $request, RawatInap $rawatInap)
    {
        abort_unless($rawatInap->status === 'pulang', 422, 'Pelunasan hanya untuk pasien yang sudah pulang.');
        $data = $request->validate([
            'diskon' => 'nullable|numeric|min:0',
            'ditanggung_penjamin' => 'nullable|numeric|min:0',
            'metode' => 'required|in:'.implode(',', array_keys(Pembayaran::METODE)),
        ]);

        $dibayar = DB::transaction(function () use ($rawatInap, $data) {
            // Kunci & cek ulang: klik ganda "Lunasi" tidak boleh menjurnal pelunasan dua kali.
            // Rincian (termasuk deposit) dihitung setelah kunci didapat agar deposit yang baru masuk ikut terpakai.
            $rawatInap = $this->kunciRawatInap($rawatInap);
            abort_unless($rawatInap->status === 'pulang', 422, 'Pelunasan hanya untuk pasien yang sudah pulang.');
            $r = $rawatInap->rincian();
            if ((float) ($data['diskon'] ?? 0) > $r['total']) {
                throw ValidationException::withMessages(['diskon' => 'Diskon tidak boleh melebihi total tagihan ('.rp($r['total']).').']);
            }

            $total = $r['total'] - (float) ($data['diskon'] ?? 0);
            $isian = $data['ditanggung_penjamin'] ?? null;
            $ditanggung = $rawatInap->penjamin->isUmum() ? 0.0
                : ($isian === null || $isian === '' ? Tarif::tanggungan($rawatInap->penjamin, $total) : min((float) $isian, $total));
            $sisa = $total - $ditanggung;
            $depositDipakai = $r['deposit'];
            $dibayar = $sisa - $depositDipakai;                     // negatif = kelebihan deposit dikembalikan

            $outlet = Outlet::aktif();
            $awal = $outlet->awalan('INVRI').today()->format('ymd');
            $seq = RawatInap::where('no_invoice', 'like', $awal.'%')->lockForUpdate()->count() + 1;
            $rawatInap->update([
                'no_invoice' => $awal.str_pad((string) $seq, 3, '0', STR_PAD_LEFT), 'total' => $r['total'], 'diskon' => $data['diskon'] ?? 0,
                'ditanggung_penjamin' => $ditanggung, 'deposit_dipakai' => $depositDipakai, 'dibayar' => $dibayar,
                'metode' => $dibayar == 0 && $ditanggung > 0 ? 'penjamin' : $data['metode'], 'lunas_at' => now(), 'kasir_id' => auth()->id(), 'status' => 'lunas',
            ]);
            Akuntansi::pelunasanRanap($rawatInap->load('pasien'), $r['per_jenis']);

            return $dibayar;
        });

        $pesan = $dibayar < 0 ? 'Lunas. Kembalikan kelebihan deposit '.rp(-$dibayar).' kepada pasien.' : 'Pelunasan rawat inap tersimpan.';

        return redirect()->route('rawat-inap.invoice', $rawatInap)->with('success', $pesan);
    }

    public function invoice(RawatInap $rawatInap)
    {
        abort_unless($rawatInap->status === 'lunas', 404);
        $rawatInap->load(['pasien', 'dokter', 'penjamin', 'deposits', 'kasir']);

        return view('rawat-inap.invoice', ['ri' => $rawatInap, 'rincian' => $rawatInap->rincian(), 'klinik' => Outlet::aktif()->identitas()]);
    }

    public function batal(RawatInap $rawatInap)
    {
        abort_unless($rawatInap->aktif() && $rawatInap->tagihans()->doesntExist() && $rawatInap->deposits()->doesntExist() && $rawatInap->masuk_at->gt(now()->subDay()), 422,
            'Admisi hanya dapat dibatalkan dalam 24 jam, tanpa order dan deposit.');
        DB::transaction(function () use ($rawatInap) {
            $rawatInap = $this->kunciRawatInap($rawatInap);
            abort_unless($rawatInap->aktif() && $rawatInap->tagihans()->doesntExist() && $rawatInap->deposits()->doesntExist(), 422,
                'Admisi hanya dapat dibatalkan dalam 24 jam, tanpa order dan deposit.');
            $rawatInap->bed?->update(['status' => 'kosong']);
            $rawatInap->kamars()->whereNull('selesai')->update(['selesai' => now()]);
            $rawatInap->update(['status' => 'batal', 'keluar_at' => now()]);
        });
        $ss = app(SatuSehatRawatInap::class);
        if ($rawatInap->ss_encounter_id && $ss->autoSync()) {
            try {
                $ss->batalkan($rawatInap->fresh());
            } catch (SatuSehatException $e) {
                session()->flash('warning', 'Admisi dibatalkan, tetapi pembatalan Encounter SATUSEHAT gagal: '.$e->getMessage());
            }
        } elseif (! $rawatInap->ss_encounter_id) {
            $rawatInap->update(['ss_status' => null, 'ss_error' => null]);
        }

        return redirect()->route('rawat-inap.index')->with('success', 'Admisi dibatalkan.');
    }

    // ------------------------------------------------------------------ bed & ruang

    public function statusBed(Request $request, Bed $bed)
    {
        $data = $request->validate(['status' => 'required|in:kosong,dibersihkan,rusak']);
        abort_if($bed->status === 'terisi', 422, 'Bed sedang terisi pasien.');
        $bed->update($data);

        return back()->with('success', "Bed {$bed->kode} → ".Bed::STATUS[$data['status']][0].'.');
    }

    public function ruang()
    {
        $this->pastikanModul();

        return view('rawat-inap.ruang', ['ruangs' => Ruang::withCount('beds')->with('beds')->orderBy('kode')->get(), 'outlet' => Outlet::aktif()]);
    }

    public function simpanRuang(Request $request, ?Ruang $ruang = null)
    {
        $this->pastikanModul();
        $o = Outlet::aktif();
        $data = $request->validate([
            'kode' => ['required', 'alpha_dash', 'max:10', Rule::unique('ruangs')->where('outlet_id', $o->id)->ignore($ruang)],
            'nama' => 'required|string|max:100',
            'kelas' => 'required|in:'.implode(',', array_keys(Ruang::KELAS)),
            'tarif_harian' => 'required|numeric|min:0',
            'jumlah_bed' => 'required|integer|min:1|max:50',
        ], [], ['jumlah_bed' => 'jumlah tempat tidur']);
        $data['is_active'] = $request->boolean('is_active', true);

        DB::transaction(function () use (&$ruang, $data, $o) {
            $ruang ? $ruang->update(collect($data)->except('jumlah_bed')->all()) : $ruang = Ruang::create(collect($data)->except('jumlah_bed')->all());
            $ada = $ruang->beds()->count();
            $totalLain = Bed::where('ruang_id', '!=', $ruang->id)->count();
            if ($o->kapasitas_tt && $totalLain + $data['jumlah_bed'] > $o->kapasitas_tt) {
                throw ValidationException::withMessages(['jumlah_bed' => "Melebihi kapasitas tempat tidur outlet ({$o->kapasitas_tt} TT sesuai izin). Ubah kapasitas di Setelan Outlet bila izin bertambah."]);
            }
            for ($i = $ada + 1; $i <= $data['jumlah_bed']; $i++) {
                $ruang->beds()->create(['kode' => $ruang->kode.'-'.$i, 'status' => 'kosong']);
            }
            if ($data['jumlah_bed'] < $ada) {
                $hapus = $ruang->beds()->orderByDesc('id')->take($ada - $data['jumlah_bed'])->get();
                if ($hapus->contains('status', 'terisi')) {
                    throw ValidationException::withMessages(['jumlah_bed' => 'Tidak dapat mengurangi bed yang sedang terisi.']);
                }
                if ($hapus->contains(fn ($b) => RanapKamar::where('bed_id', $b->id)->exists())) {
                    $hapus->each->update(['status' => 'rusak']);   // pernah dipakai → nonaktifkan saja
                } else {
                    $hapus->each->delete();
                }
            }
        });

        return back()->with('success', 'Ruang disimpan.');
    }
}
