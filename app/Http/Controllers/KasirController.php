<?php

namespace App\Http\Controllers;

use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pembayaran;
use App\Models\Penjamin;
use App\Services\Erp\Akuntansi;
use App\Services\RevisiPelayanan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KasirController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->get('tab', 'belum');
        $tanggal = $request->date('tanggal') ?? today();

        $kunjungans = Kunjungan::with(['pasien', 'poli', 'dokter', 'penjamin', 'pembayaran'])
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
        ]);

        return view('kasir.show', [
            'kunjungan' => $kunjungan,
            'rincian' => $this->rincian($kunjungan),
            'penjamins' => Penjamin::active()->orderBy('nama')->get(),
        ]);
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
            'resep' => 'array',
            'resep.*.obat_id' => ['required', Rule::exists('obats', 'id')->where('outlet_id', Outlet::aktif()->id)],
            'resep.*.qty' => 'required|integer|min:1|max:999',
            'resep.*.aturan_pakai' => 'nullable|string|max:100',
            'catatan_resep' => 'nullable|string|max:500',
            'alasan' => 'required|string|max:255',
        ], [], ['alasan' => 'alasan revisi', 'penjamin_id' => 'penjamin']);

        DB::transaction(function () use ($kunjungan, $data, $revisi): void {
            $kunjungan->load(['penjamin', 'tindakans.tindakan', 'resep.items.obat']);
            $sebelum = [
                'penjamin' => $kunjungan->penjamin?->nama,
                'tindakan' => $revisi->snapshotTindakan($kunjungan),
                'resep' => $revisi->snapshotResep($kunjungan->resep),
            ];

            $kunjungan->update(['penjamin_id' => $data['penjamin_id']]);
            $revisi->simpanTindakan($kunjungan, $data['tindakan'] ?? []);
            $revisi->simpanResep($kunjungan, $data['resep'] ?? [], $data['catatan_resep'] ?? null, true);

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
        abort_if($kunjungan->pembayaran || $kunjungan->status !== 'kasir', 422, 'Kunjungan sudah dibayar atau belum siap.');
        $kunjungan->load(['penjamin', 'tindakans', 'resep.items', 'dokter']);
        $r = $this->rincian($kunjungan);

        $data = $request->validate([
            'biaya_konsul' => 'nullable|numeric|min:0',
            'biaya_admin' => 'nullable|numeric|min:0',
            'diskon' => 'nullable|numeric|min:0',
            'ditanggung_penjamin' => 'nullable|numeric|min:0',
            'metode' => 'required|in:'.implode(',', array_keys(Pembayaran::METODE)),
            'bayar' => 'nullable|numeric|min:0',
            'alasan_biaya' => 'nullable|string|max:255',
        ]);

        $konsul = array_key_exists('biaya_konsul', $data) && $data['biaya_konsul'] !== null
            ? (float) $data['biaya_konsul']
            : $r['konsul'];
        $admin = array_key_exists('biaya_admin', $data) && $data['biaya_admin'] !== null
            ? (float) $data['biaya_admin']
            : $r['admin'];
        $subtotal = $konsul + $r['tindakan'] + $r['obat'] + $admin;
        $diskon = (float) ($data['diskon'] ?? 0);

        if ($diskon > $subtotal) {
            return back()->withInput()->withErrors(['diskon' => 'Diskon tidak boleh melebihi subtotal.']);
        }

        $total = $subtotal - $diskon;
        $ditanggung = min((float) ($data['ditanggung_penjamin'] ?? 0), $total);
        $tagihan = $total - $ditanggung;
        $bayar = $data['metode'] === 'tunai' ? (float) ($data['bayar'] ?? 0) : $tagihan;

        if ($bayar < $tagihan) {
            return back()->withInput()->withErrors(['bayar' => 'Jumlah bayar kurang dari tagihan.']);
        }

        $pembayaran = DB::transaction(function () use ($kunjungan, $r, $data, $konsul, $admin, $diskon, $total, $ditanggung, $bayar, $tagihan, $revisi) {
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

            return $p;
        });

        return redirect()->route('kasir.invoice', $pembayaran)->with('success', 'Pembayaran berhasil disimpan.');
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
            'resepTerkunci' => $pembayaran->kunjungan->resep?->status === 'diserahkan',
        ]);
    }

    /** Simpan revisi pembayaran beserta jurnal pembalik & jurnal koreksi otomatis. */
    public function updatePembayaran(Request $request, Pembayaran $pembayaran, RevisiPelayanan $revisi)
    {
        $kunjungan = $pembayaran->kunjungan()->with(['penjamin', 'tindakans.tindakan', 'resep.items.obat'])->firstOrFail();
        abort_if($kunjungan->status === 'batal', 422, 'Kunjungan sudah dibatalkan.');
        $resepTerkunci = $kunjungan->resep?->status === 'diserahkan';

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
        if (! $resepTerkunci) {
            $rules['resep'] = 'array';
            $rules['resep.*.obat_id'] = ['required', Rule::exists('obats', 'id')->where('outlet_id', Outlet::aktif()->id)];
            $rules['resep.*.qty'] = 'required|integer|min:1|max:999';
            $rules['resep.*.aturan_pakai'] = 'nullable|string|max:100';
            $rules['catatan_resep'] = 'nullable|string|max:500';
        }

        $data = $request->validate($rules, [], ['alasan' => 'alasan revisi', 'penjamin_id' => 'penjamin']);

        DB::transaction(function () use ($request, $pembayaran, $kunjungan, $resepTerkunci, $data, $revisi): void {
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

            $kunjungan->update(['penjamin_id' => $data['penjamin_id']]);
            if ($request->boolean('tindakan_form') || $request->has('tindakan')) {
                $revisi->simpanTindakan($kunjungan, $data['tindakan'] ?? []);
            }
            if (! $resepTerkunci && ($request->boolean('resep_form') || $request->has('resep'))) {
                $revisi->simpanResep($kunjungan, $data['resep'] ?? [], $data['catatan_resep'] ?? null, true);
            }

            $kunjungan->refresh()->load(['penjamin', 'tindakans.tindakan', 'resep.items.obat']);
            $konsul = (float) $data['biaya_konsul'];
            $admin = (float) $data['biaya_admin'];
            $biayaTindakan = (float) $kunjungan->tindakans->sum('subtotal');
            $biayaObat = (float) ($kunjungan->resep?->items->sum('subtotal') ?? 0);
            $subtotal = $konsul + $biayaTindakan + $biayaObat + $admin;
            $diskon = (float) ($data['diskon'] ?? 0);

            if ($diskon > $subtotal) {
                throw ValidationException::withMessages(['diskon' => 'Diskon tidak boleh melebihi subtotal.']);
            }

            $total = $subtotal - $diskon;
            $ditanggung = min((float) ($data['ditanggung_penjamin'] ?? 0), $total);
            $tagihan = $total - $ditanggung;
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
            'kasir',
        ]);

        return view('kasir.invoice', [
            'p' => $pembayaran,
            'klinik' => Outlet::aktif()->identitas(),
        ]);
    }

    private function rincian(Kunjungan $k): array
    {
        $konsul = (float) $k->dokter->tarif_konsul;
        $tindakan = (float) $k->tindakans->sum('subtotal');
        $obat = (float) ($k->resep?->items->sum('subtotal') ?? 0);
        $admin = (float) Outlet::aktif()->setelan('biaya_admin', 0);

        return ['konsul' => $konsul, 'tindakan' => $tindakan, 'obat' => $obat, 'admin' => $admin,
            'subtotal' => $konsul + $tindakan + $obat + $admin];
    }
}
