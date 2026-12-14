<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Resep;
use App\Services\RevisiPelayanan;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FarmasiController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('status', 'aktif');
        $reseps = Resep::with(['kunjungan.pasien', 'kunjungan.dokter', 'kunjungan.poli', 'kunjungan.pembayaran', 'items'])
            ->whereHas('kunjungan', fn ($q) => $q->whereDate('tanggal', $request->date('tanggal') ?? today())
                ->whereIn('status', ['kasir', 'farmasi', 'selesai']))
            ->when($status === 'aktif', fn ($q) => $q->where('status', '!=', 'diserahkan')
                ->where(fn ($w) => $w->whereHas('items')->orWhereHas('kunjungan', fn ($k) => $k->where('status', 'kasir'))))
            ->when($status === 'diserahkan', fn ($q) => $q->where('status', 'diserahkan'))
            ->oldest()->get();

        return view('farmasi.index', compact('reseps', 'status'));
    }

    public function show(Resep $resep)
    {
        $resep->load([
            'kunjungan.pasien',
            'kunjungan.dokter',
            'kunjungan.poli',
            'kunjungan.diagnosas.icd10',
            'kunjungan.pembayaran',
            'kunjungan.revisis.user',
            'items.obat',
            'apoteker',
        ]);
        $dokters = Dokter::active()->orderBy('nama')->get(['id', 'nama']);

        return view('farmasi.show', compact('resep', 'dokters'));
    }

    /**
     * Revisi resep oleh farmasi:
     * - Sebelum dibayar: dapat menambah, mengganti, mengubah jumlah/aturan pakai, atau menghapus item obat.
     * - Setelah dibayar (belum diserahkan): hanya aturan pakai & catatan yang dapat diubah agar nominal invoice tetap cocok.
     */
    public function revisi(Request $request, Resep $resep, RevisiPelayanan $revisi)
    {
        if ($resep->status === 'diserahkan') {
            return back()->with('error', 'Resep sudah diserahkan dan tidak dapat direvisi.');
        }

        $kunjungan = $resep->kunjungan()->with('pembayaran')->firstOrFail();

        if ($kunjungan->pembayaran) {
            if ($request->has('resep')) {
                return back()->with('error', 'Resep sudah dibayar di kasir. Untuk mengubah jenis atau jumlah obat, lakukan revisi pembayaran di Kasir terlebih dahulu.');
            }

            $data = $request->validate([
                'aturan' => 'array',
                'aturan.*' => 'nullable|string|max:100',
                'catatan' => 'nullable|string|max:500',
                'alasan' => 'required|string|max:255',
            ], [], ['alasan' => 'alasan revisi']);

            DB::transaction(function () use ($resep, $kunjungan, $data, $revisi): void {
                $sebelum = $revisi->snapshotResep($resep);
                $revisi->simpanAturanResep($resep, $data['aturan'] ?? [], $data['catatan'] ?? null);
                $sesudah = $revisi->snapshotResep($resep->fresh('items.obat'));
                $revisi->catat('resep', $data['alasan'], $sebelum, $sesudah, $kunjungan->id);
            });

            return back()->with('success', 'Aturan pakai & catatan resep berhasil direvisi.');
        }

        $data = $request->validate([
            'resep' => 'array',
            'resep.*.obat_id' => ['required', Rule::exists('obats', 'id')->where('outlet_id', Outlet::aktif()->id)->where('is_active', true)],
            'resep.*.qty' => 'required|integer|min:1|max:999',
            'resep.*.aturan_pakai' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:500',
            'alasan' => 'required|string|max:255',
            // Resep adalah isi rekam medis yang sudah difinalisasi dokter: penggantian obat wajib disetujui dokter
            'dokter_penyetuju_id' => ['required', Rule::exists('dokters', 'id')->where('outlet_id', Outlet::aktif()->id)],
        ], [], ['alasan' => 'alasan revisi', 'resep.*.qty' => 'jumlah obat', 'dokter_penyetuju_id' => 'dokter yang menyetujui']);

        DB::transaction(function () use ($resep, $kunjungan, $data, $revisi): void {
            // Kunci kunjungan agar revisi tidak bentrok dengan pembayaran kasir yang sedang disimpan
            $terkunci = Kunjungan::whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();
            if ($terkunci->pembayaran()->exists() || Resep::whereKey($resep->id)->value('status') === 'diserahkan') {
                throw ValidationException::withMessages(['resep' => 'Resep sudah dibayar di kasir; muat ulang halaman.']);
            }

            $sebelum = $revisi->snapshotResep($resep);
            $revisi->simpanResep($kunjungan, $data['resep'] ?? [], $data['catatan'] ?? null, true);
            $resep->update(['apoteker_id' => auth()->id()]);
            $sesudah = $revisi->snapshotResep($resep->fresh('items.obat'))
                + ['disetujui_dokter' => Dokter::whereKey($data['dokter_penyetuju_id'])->value('nama')];
            $revisi->catat('resep', $data['alasan'], $sebelum, $sesudah, $kunjungan->id);
        });

        return back()->with('success', 'Resep berhasil direvisi. Tagihan kasir otomatis menyesuaikan.');
    }

    public function siapkan(Resep $resep)
    {
        abort_unless($resep->status === 'menunggu', 422);
        $resep->update(['status' => 'disiapkan', 'apoteker_id' => auth()->id()]);

        return back()->with('success', 'Resep ditandai sedang disiapkan.');
    }

    public function serahkan(Resep $resep)
    {
        $kunjungan = $resep->kunjungan;
        if (! $kunjungan->pembayaran) {
            return back()->with('error', 'Resep belum dibayar di kasir.');
        }
        if ($resep->status === 'diserahkan') {
            return back()->with('error', 'Resep sudah diserahkan.');
        }
        if ($resep->items()->doesntExist()) {
            return back()->with('error', 'Resep tidak memiliki item obat untuk diserahkan.');
        }

        try {
            DB::transaction(function () use ($resep, $kunjungan): void {
                // Kunci resep & cek ulang: klik ganda / dua apoteker tidak boleh memotong stok dua kali
                $resep = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();
                if ($resep->status === 'diserahkan') {
                    throw new \DomainException('Resep sudah diserahkan.');
                }

                foreach ($resep->items()->with('obat')->get() as $item) {
                    $item->obat->mutasi(-$item->qty, 'keluar', 'Resep '.$kunjungan->pasien->nama, $resep->no_resep);
                }
                $resep->update(['status' => 'diserahkan', 'apoteker_id' => auth()->id(), 'diserahkan_at' => now()]);
                $kunjungan->update(['status' => 'selesai']);
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Pemberian obat (MedicationDispense) ke SATUSEHAT — kegagalan tidak menghambat pelayanan
        $ss = app(SatuSehatService::class);
        if ($kunjungan->ss_status !== null && $ss->autoSync()) {
            try {
                $ss->kirimKunjungan($kunjungan->fresh());
            } catch (SatuSehatException $e) {
                session()->flash('warning', 'Obat diserahkan, tetapi pengiriman ke SATUSEHAT gagal: '.$e->getMessage());
            }
        }

        return redirect()->route('farmasi.index')->with('success', "Obat untuk {$kunjungan->pasien->nama} telah diserahkan.");
    }

    public function etiket(Resep $resep)
    {
        $resep->load(['kunjungan.pasien', 'items.obat']);

        return view('farmasi.etiket', ['resep' => $resep, 'namaKlinik' => Outlet::aktif()->nama]);
    }
}
