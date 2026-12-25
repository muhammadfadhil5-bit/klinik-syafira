<?php

namespace App\Http\Controllers;

use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pembayaran;
use App\Models\Penjamin;
use App\Services\Erp\Akuntansi;
use App\Services\Erp\Piutang;
use App\Services\Notif;
use App\Services\Penunjang;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use App\Services\RevisiPelayanan;
use App\Services\Tarif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KasirController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->get('tab', 'belum');
        $tanggal = $request->date('tanggal') ?? today();

        $kunjungans = Kunjungan::with(['pasien', 'poli', 'dokter', 'penjamin', 'pembayaran', 'rujukan', 'mcu'])
            ->whereDate('tanggal', $tanggal)
            ->when($tab === 'belum', fn ($q) => $q->where('status', 'kasir')->whereDoesntHave('pembayaran'))
            ->when($tab === 'lunas', fn ($q) => $q->whereHas('pembayaran'))
            ->orderBy('selesai_periksa_at')->get();

        $ringkasan = Pembayaran::whereDate('created_at', $tanggal)
            ->selectRaw('metode, COUNT(*) jml, SUM(total - ditanggung_penjamin) nominal')->groupBy('metode')->get();

        return view('kasir.index', compact('kunjungans', 'tab', 'ringkasan', 'tanggal'));
    }

    public function show(Kunjungan $kunjungan)
    {
        if ($kunjungan->pembayaran) {
            return redirect()->route('kasir.invoice', $kunjungan->pembayaran);
        }
        abort_unless($kunjungan->status === 'kasir', 404, 'Kunjungan belum selesai diperiksa.');

        $kunjungan->load([
            'pasien',
            'poli',
            'dokter',
            'penjamin',
            'tindakans.tindakan',
            'resep.items.obat',
            'diagnosas.icd10',
            'revisis.user',
            'orderPenunjangs' => fn ($q) => $q->ditagih()->with('items.tindakan'),
        ]);

        return view('kasir.show', [
            'kunjungan' => $kunjungan,
            'rincian' => $this->rincian($kunjungan),
            'penjamins' => Penjamin::active()->orderBy('nama')->get(),
        ]);
    }

    /** Kasir mengganti merek obat yang stoknya kurang, sebelum pembayaran disimpan. */
    public function gantiObat(Request $request, Kunjungan $kunjungan, int $item, RevisiPelayanan $revisi)
    {
        $data = $request->validate(['obat_id' => 'required|integer']);

        $baru = DB::transaction(function () use ($kunjungan, $item, $data, $revisi) {
            // Kunci kunjungan agar tidak bentrok dengan pembayaran yang sedang disimpan
            $terkunci = Kunjungan::whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();
            abort_if($terkunci->pembayaran()->exists() || $terkunci->status !== 'kasir', 422, 'Kunjungan sudah dibayar atau belum siap.');
            $baris = $terkunci->resep?->items()->with('obat')->findOrFail($item);
            abort_unless($baris !== null, 404);

            return $revisi->gantiObat($terkunci, $baris, (int) $data['obat_id']);
        });

        return back()->with('success', "Obat diganti dengan {$baru->nama}. Tagihan sudah dihitung ulang.");
    }

    /** Revisi resep, tindakan, dan penjamin oleh kasir sebelum pembayaran disimpan. */
    public function revisiTagihan(Request $request, Kunjungan $kunjungan, RevisiPelayanan $revisi)
    {
        abort_if($kunjungan->pembayaran || $kunjungan->status !== 'kasir', 422, 'Kunjungan sudah dibayar atau belum siap.');

        $data = $request->validate([
            'penjamin_id' => 'required|exists:penjamins,id',
            'tindakan' => 'array',
            'tindakan.*.tindakan_id' => 'required|exists:tindakans,id',
            'tindakan.*.qty' => 'required|integer|min:1|max:99',
            'tindakan.*.tarif' => 'nullable|numeric|min:0',
            'alasan' => 'required|string|max:255',
        ], [], ['alasan' => 'alasan revisi', 'penjamin_id' => 'penjamin']);

        DB::transaction(function () use ($kunjungan, $data, $revisi): void {
            $kunjungan = Kunjungan::whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();
            abort_if($kunjungan->pembayaran()->exists() || $kunjungan->status !== 'kasir', 422, 'Kunjungan sudah dibayar atau belum siap.');
            $kunjungan->load(['penjamin', 'tindakans.tindakan', 'resep.items.obat']);
            $sebelum = [
                'penjamin' => $kunjungan->penjamin?->nama,
                'tindakan' => $revisi->snapshotTindakan($kunjungan),
                'resep' => $revisi->snapshotResep($kunjungan->resep),
            ];

            $this->pastikanTindakanTetap($kunjungan, $data['tindakan'] ?? []);
            $gantiPenjamin = (int) $kunjungan->penjamin_id !== (int) $data['penjamin_id'];
            $kunjungan->update(['penjamin_id' => $data['penjamin_id']]);
            if ($gantiPenjamin) {
                $revisi->hargaUlang($kunjungan, $data['tindakan'] ?? []);
            } else {
                $revisi->simpanTindakan($kunjungan, $data['tindakan'] ?? []);
            }

            $kunjungan->refresh()->load(['penjamin', 'tindakans.tindakan', 'resep.items.obat']);
            $sesudah = [
                'penjamin' => $kunjungan->penjamin?->nama,
                'tindakan' => $revisi->snapshotTindakan($kunjungan),
                'resep' => $revisi->snapshotResep($kunjungan->resep),
            ];
            $revisi->catat('tagihan', $data['alasan'], $sebelum, $sesudah, $kunjungan->id);
        });

        return redirect()->route('kasir.show', $kunjungan)->with('success', 'Tagihan (resep/tindakan/penjamin) berhasil direvisi.');
    }

    public function store(Request $request, Kunjungan $kunjungan, RevisiPelayanan $revisi)
    {
        if ($kunjungan->pembayaran) {
            return $this->sudahDibayar($kunjungan->pembayaran);
        }
        abort_if($kunjungan->status !== 'kasir', 422, 'Kunjungan belum siap dibayar.');

        $data = $request->validate([
            'biaya_konsul' => 'nullable|numeric|min:0',
            'biaya_admin' => 'nullable|numeric|min:0',
            'diskon' => 'nullable|numeric|min:0',
            'ditanggung_penjamin' => 'nullable|numeric|min:0',
            'metode' => 'required|in:'.implode(',', array_keys(Pembayaran::METODE)),
            'bayar' => 'nullable|numeric|min:0',
            'alasan_biaya' => 'nullable|string|max:255',
        ]);

        $pembayaran = DB::transaction(function () use ($kunjungan, $data, $revisi) {
            // Kunci kunjungan & cek ulang: klik ganda tidak boleh membuat dua pembayaran, dan rincian
            // dihitung dari data terbaru (bukan sebelum revisi resep farmasi yang terjadi bersamaan)
            $kunjungan = Kunjungan::whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();
            if ($sudahAda = $kunjungan->pembayaran()->first()) {
                return $sudahAda;
            }
            abort_if($kunjungan->status !== 'kasir', 422, 'Kunjungan belum siap dibayar.');
            $kunjungan->load(['penjamin', 'tindakans', 'resep.items', 'dokter']);
            $r = $this->rincian($kunjungan);

            $konsul = array_key_exists('biaya_konsul', $data) && $data['biaya_konsul'] !== null
                ? (float) $data['biaya_konsul']
                : $r['konsul'];
            $admin = array_key_exists('biaya_admin', $data) && $data['biaya_admin'] !== null
                ? (float) $data['biaya_admin']
                : $r['admin'];
            $subtotal = $konsul + $r['tindakan'] + $r['obat'] + $admin;
            $diskon = (float) ($data['diskon'] ?? 0);

            if ($diskon > $subtotal) {
                throw ValidationException::withMessages(['diskon' => 'Diskon tidak boleh melebihi subtotal.']);
            }

            $total = $subtotal - $diskon;
            $ditanggung = $this->ditanggung($kunjungan->penjamin, $data['ditanggung_penjamin'] ?? null, $total);
            $tagihan = $total - $ditanggung;
            if ($data['metode'] === 'penjamin' && $tagihan > 0) {
                throw ValidationException::withMessages(['metode' => 'Metode "ditanggung penjamin" hanya untuk tagihan yang seluruhnya ditanggung penjamin; pilih cara bayar untuk sisa tagihan pasien.']);
            }
            $bayar = $data['metode'] === 'tunai' ? (float) ($data['bayar'] ?? 0) : $tagihan;

            if ($bayar < $tagihan) {
                throw ValidationException::withMessages(['bayar' => 'Jumlah bayar kurang dari tagihan.']);
            }

            $outlet = Outlet::aktif();
            $seq = Pembayaran::whereDate('created_at', today())->lockForUpdate()->count() + 1;
            $p = $kunjungan->pembayaran()->create([
                'no_invoice' => $outlet->awalan('INV').today()->format('ymd').str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'biaya_konsul' => $konsul,
                'biaya_tindakan' => $r['tindakan'],
                'biaya_obat' => $r['obat'],
                'biaya_admin' => $admin,
                'diskon' => $diskon,
                'total' => $total,
                'ditanggung_penjamin' => $ditanggung,
                'bayar' => $bayar,
                'kembali' => $bayar - $tagihan,
                'metode' => $tagihan == 0 ? 'penjamin' : $data['metode'],
                'kasir_id' => auth()->id(),
            ]);

            if ($konsul !== $r['konsul'] || $admin !== $r['admin']) {
                $revisi->catat(
                    'tagihan',
                    $data['alasan_biaya'] ?: 'Penyesuaian biaya konsultasi / administrasi di kasir',
                    ['biaya_konsul' => $r['konsul'], 'biaya_admin' => $r['admin']],
                    ['biaya_konsul' => $konsul, 'biaya_admin' => $admin],
                    $kunjungan->id
                );
            }

            $kunjungan->update(['status' => $kunjungan->resep?->items->count() ? 'farmasi' : 'selesai']);
            if ($kunjungan->resep?->items->count()) {
                Notif::peran('apoteker', 'resep', 'Resep sudah dibayar: '.$kunjungan->pasien()->value('nama'), [
                    'pesan' => $kunjungan->resep->no_resep.' · '.$kunjungan->resep->items->count().' item', 'url' => route('farmasi.show', $kunjungan->resep),
                ]);
            }

            return $p;
        });

        // Kiriman ganda yang baru ketahuan di dalam kunci: pembayarannya milik request pertama
        if (! $pembayaran->wasRecentlyCreated) {
            return $this->sudahDibayar($pembayaran);
        }

        // Sesi fisioterapi dikirim setelah dibayar: sebelum itu sesinya masih bisa dibatalkan
        $satusehat = app(SatuSehatService::class);
        $kunjungan = $kunjungan->fresh();
        if ($satusehat->autoSync() && $kunjungan->ss_status === 'belum' && $kunjungan->fisioSesi()->exists()) {
            try {
                $satusehat->kirimKunjungan($kunjungan);
            } catch (SatuSehatException $e) {
                session()->flash('warning', 'Pembayaran tersimpan, tetapi pengiriman ke SATUSEHAT gagal: '.$e->getMessage());
            }
        }

        return redirect()->route('kasir.invoice', $pembayaran)->with('success', 'Pembayaran berhasil disimpan.');
    }

    private function sudahDibayar(Pembayaran $pembayaran): RedirectResponse
    {
        return redirect()->route('kasir.invoice', $pembayaran)->with('info', 'Kunjungan ini sudah dibayar. Ini kwitansinya, tidak ada pembayaran kedua.');
    }

    /** Form revisi pembayaran yang sudah tersimpan (beserta item resep/tindakan bila obat belum diserahkan). */
    public function editPembayaran(Pembayaran $pembayaran)
    {
        $pembayaran->load([
            'kunjungan.pasien',
            'kunjungan.poli',
            'kunjungan.dokter',
            'kunjungan.penjamin',
            'kunjungan.tindakans.tindakan',
            'kunjungan.resep.items.obat',
            'kunjungan.diagnosas.icd10',
            'kunjungan.revisis.user',
            'kasir',
        ]);
        abort_if($pembayaran->kunjungan->status === 'batal', 422, 'Kunjungan sudah dibatalkan.');

        return view('kasir.revisi', [
            'pembayaran' => $pembayaran,
            'kunjungan' => $pembayaran->kunjungan,
            'penjamins' => Penjamin::active()->orderBy('nama')->get(),
        ]);
    }

    /** Simpan revisi pembayaran beserta jurnal pembalik & jurnal koreksi otomatis. */
    public function updatePembayaran(Request $request, Pembayaran $pembayaran, RevisiPelayanan $revisi)
    {
        $kunjungan = $pembayaran->kunjungan()->with(['penjamin', 'tindakans.tindakan', 'resep.items.obat'])->firstOrFail();
        abort_if($kunjungan->status === 'batal', 422, 'Kunjungan sudah dibatalkan.');

        $rules = [
            'penjamin_id' => 'required|exists:penjamins,id',
            'tindakan' => 'array',
            'tindakan.*.tindakan_id' => 'required|exists:tindakans,id',
            'tindakan.*.qty' => 'required|integer|min:1|max:99',
            'tindakan.*.tarif' => 'nullable|numeric|min:0',
            'biaya_konsul' => 'required|numeric|min:0',
            'biaya_admin' => 'required|numeric|min:0',
            'diskon' => 'nullable|numeric|min:0',
            'ditanggung_penjamin' => 'nullable|numeric|min:0',
            'metode' => 'required|in:'.implode(',', array_keys(Pembayaran::METODE)),
            'bayar' => 'nullable|numeric|min:0',
            'alasan' => 'required|string|max:255',
        ];

        $data = $request->validate($rules, [], ['alasan' => 'alasan revisi', 'penjamin_id' => 'penjamin']);

        DB::transaction(function () use ($request, $pembayaran, $kunjungan, $data, $revisi): void {
            // Kunci & ambil ulang pembayaran: dua revisi bersamaan tidak boleh membalik jurnal versi yang sama dua kali
            $pembayaran = Pembayaran::whereKey($pembayaran->id)->lockForUpdate()->firstOrFail();
            $kunjungan->load(['penjamin', 'tindakans.tindakan', 'resep.items.obat']);
            $sebelumBayar = $pembayaran->toArray();
            $sebelumAudit = [
                'penjamin' => $kunjungan->penjamin?->nama,
                'total' => (float) $pembayaran->total,
                'metode' => $pembayaran->metode,
                'diskon' => (float) $pembayaran->diskon,
                'ditanggung_penjamin' => (float) $pembayaran->ditanggung_penjamin,
                'biaya_konsul' => (float) $pembayaran->biaya_konsul,
                'biaya_admin' => (float) $pembayaran->biaya_admin,
                'tindakan' => $revisi->snapshotTindakan($kunjungan),
                'resep' => $revisi->snapshotResep($kunjungan->resep),
            ];

            $penjaminLamaId = (int) $kunjungan->penjamin_id;
            $gantiPenjamin = (int) $kunjungan->penjamin_id !== (int) $data['penjamin_id'];
            if ($request->boolean('tindakan_form') || $request->has('tindakan')) {
                $this->pastikanTindakanTetap($kunjungan, $data['tindakan'] ?? []);
            }
            $kunjungan->update(['penjamin_id' => $data['penjamin_id']]);
            if ($gantiPenjamin) {
                $revisi->hargaUlang($kunjungan, $request->boolean('tindakan_form') || $request->has('tindakan') ? ($data['tindakan'] ?? []) : null);
            } elseif ($request->boolean('tindakan_form') || $request->has('tindakan')) {
                $revisi->simpanTindakan($kunjungan, $data['tindakan'] ?? []);
            }

            $kunjungan->refresh()->load(['penjamin', 'tindakans.tindakan', 'resep.items.obat']);
            $konsul = (float) $data['biaya_konsul'];
            $admin = (float) $data['biaya_admin'];
            $biayaTindakan = (float) $kunjungan->tindakans->sum('subtotal') + Penunjang::totalKunjungan($kunjungan);
            $biayaObat = (float) ($kunjungan->resep?->items->sum('subtotal') ?? 0);
            $subtotal = $konsul + $biayaTindakan + $biayaObat + $admin;
            $diskon = (float) ($data['diskon'] ?? 0);

            if ($diskon > $subtotal) {
                throw ValidationException::withMessages(['diskon' => 'Diskon tidak boleh melebihi subtotal.']);
            }

            $total = $subtotal - $diskon;
            $ditanggung = $this->ditanggung($kunjungan->penjamin, $data['ditanggung_penjamin'] ?? null, $total);
            $tagihan = $total - $ditanggung;
            if ($data['metode'] === 'penjamin' && $tagihan > 0) {
                throw ValidationException::withMessages(['metode' => 'Metode "ditanggung penjamin" hanya untuk tagihan yang seluruhnya ditanggung penjamin; pilih cara bayar untuk sisa tagihan pasien.']);
            }
            $metode = $tagihan == 0 ? 'penjamin' : $data['metode'];
            $bayar = $metode === 'tunai' ? (float) ($data['bayar'] ?? 0) : $tagihan;

            if ($bayar < $tagihan) {
                throw ValidationException::withMessages(['bayar' => 'Jumlah bayar kurang dari tagihan.']);
            }

            $pembayaran->update([
                'biaya_konsul' => $konsul,
                'biaya_tindakan' => $biayaTindakan,
                'biaya_obat' => $biayaObat,
                'biaya_admin' => $admin,
                'diskon' => $diskon,
                'total' => $total,
                'ditanggung_penjamin' => $ditanggung,
                'bayar' => $bayar,
                'kembali' => $bayar - $tagihan,
                'metode' => $metode,
                'kasir_id' => auth()->id(),
            ]);

            // Piutang penjamin lama yang sudah dilunasi tidak boleh menjadi minus karena revisi
            if ($gantiPenjamin || $ditanggung < (float) $sebelumBayar['ditanggung_penjamin']) {
                $saldoLama = Piutang::perPenjamin([(int) $pembayaran->outlet_id])->firstWhere('id', $penjaminLamaId)?->saldo ?? 0;
                if ($saldoLama < -0.01) {
                    throw ValidationException::withMessages(['ditanggung_penjamin' => 'Tagihan penjamin ini sudah dilunasi; porsi penjamin tidak dapat dikurangi atau dipindah. Catat koreksi lewat modul piutang.']);
                }
            }

            $adaObatBelumDiserahkan = $kunjungan->resep && $kunjungan->resep->status !== 'diserahkan' && $kunjungan->resep->items->isNotEmpty();
            $kunjungan->update(['status' => $adaObatBelumDiserahkan ? 'farmasi' : 'selesai']);

            Akuntansi::revisiPembayaranKasir($sebelumBayar, $pembayaran->fresh(), $data['alasan']);

            $sesudahAudit = [
                'penjamin' => $kunjungan->penjamin?->nama,
                'total' => $total,
                'metode' => $metode,
                'diskon' => $diskon,
                'ditanggung_penjamin' => $ditanggung,
                'biaya_konsul' => $konsul,
                'biaya_admin' => $admin,
                'tindakan' => $revisi->snapshotTindakan($kunjungan),
                'resep' => $revisi->snapshotResep($kunjungan->resep),
            ];
            $revisi->catat('pembayaran', $data['alasan'], $sebelumAudit, $sesudahAudit, $kunjungan->id);
        });

        return redirect()->route('kasir.invoice', $pembayaran)->with('success', "Revisi pembayaran {$pembayaran->no_invoice} berhasil disimpan dan dijurnal.");
    }

    public function invoice(Pembayaran $pembayaran)
    {
        $pembayaran->load([
            'kunjungan.pasien',
            'kunjungan.poli',
            'kunjungan.dokter',
            'kunjungan.penjamin',
            'kunjungan.tindakans.tindakan',
            'kunjungan.resep.items.obat',
            'kunjungan.rujukan',
            'kunjungan.mcu',
            'kasir',
        ]);

        return view('kasir.invoice', [
            'p' => $pembayaran,
            'klinik' => Outlet::aktif()->identitas(),
            'bentuk' => Outlet::aktif()->kwitansi(),
        ]);
    }

    /**
     * Kasir hanya boleh menyesuaikan tarif. Jenis dan jumlah tindakan adalah isi rekam medis yang sudah
     * difinalisasi dokter, sehingga perubahannya harus lewat dokter (addendum), bukan lewat kasir.
     *
     * @param  array<int, array{tindakan_id:int|string, qty:int|string, tarif?:mixed}>  $items
     */
    private function pastikanTindakanTetap(Kunjungan $kunjungan, array $items): void
    {
        $kunci = fn ($rows) => collect($rows)->map(fn ($r) => (int) $r['tindakan_id'].'x'.(int) $r['qty'])->sort()->values()->all();

        if ($kunci($items) !== $kunci($kunjungan->tindakans()->get(['tindakan_id', 'qty'])->toArray())) {
            throw ValidationException::withMessages([
                'tindakan' => 'Kasir hanya dapat mengubah tarif. Penambahan, penghapusan, atau perubahan jumlah tindakan harus dilakukan dokter.',
            ]);
        }
    }

    /**
     * Porsi penjamin: isian kasir bila diisi (dibatasi total), selain itu otomatis dari persen & plafon penjamin.
     * Pasien umum tidak punya porsi penjamin.
     */
    private function ditanggung(?Penjamin $penjamin, mixed $isian, float $total): float
    {
        if (! $penjamin || $penjamin->isUmum()) {
            return 0.0;
        }

        return $isian === null || $isian === '' ? Tarif::tanggungan($penjamin, $total) : min((float) $isian, $total);
    }

    private function rincian(Kunjungan $k): array
    {
        $tarif = Tarif::kunjungan($k);
        // Sesi fisioterapi, MCU & ambulans: yang ditagihkan modalitas terapi / harga paket (tanpa jasa konsul terpisah)
        $konsul = $k->poli?->fisio || $k->poli?->mcu || $k->poli?->ambulans ? 0.0 : $tarif->konsul($k->dokter);
        // Pemeriksaan lab & radiologi ditagihkan sebagai biaya tindakan (akun pendapatan yang sama)
        $penunjang = Penunjang::totalKunjungan($k);
        $tindakan = (float) $k->tindakans->sum('subtotal') + $penunjang;
        $obat = (float) ($k->resep?->items->sum('subtotal') ?? 0);
        // Biaya layanan poli eksekutif digabung ke biaya administrasi (akun pendapatan yang sama)
        $layananEksekutif = $tarif->biayaLayanan();
        $admin = (float) Outlet::aktif()->setelan('biaya_admin', 0) + $layananEksekutif;

        return ['konsul' => $konsul, 'tindakan' => $tindakan, 'penunjang' => $penunjang, 'obat' => $obat, 'admin' => $admin, 'layanan_eksekutif' => $layananEksekutif,
            'subtotal' => $konsul + $tindakan + $obat + $admin];
    }
}
