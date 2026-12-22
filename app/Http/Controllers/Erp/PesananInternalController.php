<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\PesananInternal;
use App\Services\Erp\TransferAntarOutlet;
use App\Services\Notif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pesanan obat outlet klinik ke outlet apotek dengan kontrol manajemen pusat:
 * klinik mengajukan → manajer menyetujui (dan menetapkan markup) → apotek mengirim lewat transfer stok → klinik menerima.
 */
class PesananInternalController extends Controller
{
    public function index(Request $request): View
    {
        $aktif = Outlet::aktif();
        $user = $request->user();
        $semua = $user->bisaKonsolidasi() && $request->input('lingkup', 'semua') === 'semua';
        $ids = $user->outletDiizinkan()->pluck('id');

        $pesanans = PesananInternal::with(['pemesan', 'pemasok', 'user'])->withCount('items')
            ->when($semua, fn ($q) => $q->where(fn ($w) => $w->whereIn('outlet_pemesan_id', $ids)->orWhereIn('outlet_pemasok_id', $ids)))
            ->when(! $semua, fn ($q) => $q->where(fn ($w) => $w->where('outlet_pemesan_id', $aktif->id)->orWhere('outlet_pemasok_id', $aktif->id)))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(20)->withQueryString();

        return view('erp.pesanan.index', [
            'pesanans' => $pesanans,
            'outletAktif' => $aktif,
            'semua' => $semua,
            'bisaPesan' => ! $aktif->isApotek() && $this->apotek()->isNotEmpty() && $user->hasRole('inventory', 'purchasing', 'apoteker'),
            'menunggu' => $user->hasRole('manajer') ? PesananInternal::where('status', 'diajukan')->whereIn('outlet_pemesan_id', $ids)->count() : 0,
        ]);
    }

    public function create(Request $request): View
    {
        $aktif = Outlet::aktif();
        abort_if($aktif->isApotek(), 404, 'Outlet apotek tidak memesan ke apotek. Gunakan Purchasing untuk membeli ke supplier.');
        $apoteks = $this->apotek();
        abort_if($apoteks->isEmpty(), 404, 'Belum ada outlet apotek aktif di organisasi.');
        $apotek = $apoteks->firstWhere('id', (int) $request->input('apotek')) ?? $apoteks->first();

        $obats = Obat::withoutGlobalScopes()->where('outlet_id', $apotek->id)->where('is_active', true)->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'satuan', 'stok', 'harga_beli']);
        $stokSaya = Obat::whereIn('kode', $obats->pluck('kode'))->pluck('stok', 'kode');

        return view('erp.pesanan.form', [
            'outletAktif' => $aktif,
            'apoteks' => $apoteks,
            'apotek' => $apotek,
            'obats' => $obats->map(fn (Obat $o): array => [
                'id' => $o->id, 'label' => "{$o->kode} · {$o->nama}", 'satuan' => $o->satuan, 'stok' => (int) $o->stok,
                'harga' => round((float) $o->harga_beli * (1 + $apotek->markupApotek() / 100), 2), 'stok_saya' => (int) ($stokSaya[$o->kode] ?? 0),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $aktif = Outlet::aktif();
        abort_if($aktif->isApotek(), 404);
        $apotekIds = $this->apotek()->pluck('id')->all();
        $data = $request->validate([
            'outlet_pemasok_id' => ['required', 'integer', Rule::in($apotekIds)],
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.obat_id' => ['required', 'integer', 'distinct', Rule::exists('obats', 'id')->where('outlet_id', (int) $request->input('outlet_pemasok_id'))->where('is_active', true)],
            'items.*.qty' => 'required|integer|min:1|max:100000',
        ], ['items.required' => 'Tambahkan minimal satu obat.', 'items.*.obat_id.distinct' => 'Obat yang sama tidak boleh dipilih dua kali.'], ['outlet_pemasok_id' => 'apotek']);

        $pesanan = DB::transaction(function () use ($data, $aktif): PesananInternal {
            $apotek = Outlet::findOrFail($data['outlet_pemasok_id']);
            $awal = $aktif->awalan('PSN').now()->format('ym');
            $seq = PesananInternal::where('no_pesanan', 'like', $awal.'%')->lockForUpdate()->count() + 1;

            $pesanan = PesananInternal::create([
                'no_pesanan' => $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'outlet_pemesan_id' => $aktif->id,
                'outlet_pemasok_id' => $apotek->id,
                'tanggal' => today(),
                'status' => 'diajukan',
                'markup_persen' => $apotek->markupApotek(),
                'catatan' => $data['catatan'] ?? null,
                'user_id' => auth()->id(),
            ]);
            $obats = Obat::withoutGlobalScopes()->whereIn('id', collect($data['items'])->pluck('obat_id'))->get()->keyBy('id');
            foreach ($data['items'] as $row) {
                $obat = $obats[$row['obat_id']];
                $pesanan->items()->create([
                    'obat_pemasok_id' => $obat->id, 'kode_obat' => $obat->kode, 'nama_obat' => $obat->nama,
                    'satuan' => $obat->satuan, 'qty_minta' => (int) $row['qty'],
                ]);
            }
            Notif::peran('manajer', 'pesanan', "Pesanan obat {$pesanan->no_pesanan} menunggu persetujuan", [
                'pesan' => "Outlet {$aktif->kode} → {$apotek->nama}", 'url' => route('erp.pesanan.show', $pesanan),
            ]);

            return $pesanan;
        });

        return redirect()->route('erp.pesanan.show', $pesanan)->with('success', "Pesanan {$pesanan->no_pesanan} diajukan. Menunggu persetujuan manajemen pusat.");
    }

    public function show(PesananInternal $pesanan): View
    {
        $this->pastikanBolehLihat($pesanan);
        $pesanan->load(['pemesan', 'pemasok', 'items.obatPemasok', 'user', 'penyetuju', 'transfer']);

        return view('erp.pesanan.show', ['pesanan' => $pesanan, 'outletAktif' => Outlet::aktif()]);
    }

    public function setujui(Request $request, PesananInternal $pesanan): RedirectResponse
    {
        $this->pastikanBolehLihat($pesanan);
        $data = $request->validate(['markup_persen' => 'required|numeric|min:0|max:100'], [], ['markup_persen' => 'markup']);

        DB::transaction(function () use ($pesanan, $data): void {
            $p = PesananInternal::whereKey($pesanan->id)->lockForUpdate()->firstOrFail();
            $this->wajibStatus($p, 'diajukan');
            $p->update(['status' => 'disetujui', 'markup_persen' => $data['markup_persen'], 'disetujui_oleh' => auth()->id(), 'disetujui_at' => now(), 'alasan_tolak' => null]);
            $this->kabari($p->pemasok, ['apoteker', 'inventory'], "Pesanan {$p->no_pesanan} disetujui pusat, siap dikirim", $p);
            $this->kabari($p->pemesan, ['apoteker', 'inventory', 'purchasing'], "Pesanan {$p->no_pesanan} disetujui pusat", $p);
        });

        return back()->with('success', "Pesanan {$pesanan->no_pesanan} disetujui. Apotek dapat mengirim barang.");
    }

    public function tolak(Request $request, PesananInternal $pesanan): RedirectResponse
    {
        $this->pastikanBolehLihat($pesanan);
        $data = $request->validate(['alasan_tolak' => 'required|string|max:255'], [], ['alasan_tolak' => 'alasan penolakan']);

        DB::transaction(function () use ($pesanan, $data): void {
            $p = PesananInternal::whereKey($pesanan->id)->lockForUpdate()->firstOrFail();
            $this->wajibStatus($p, 'diajukan');
            $p->update(['status' => 'ditolak', 'alasan_tolak' => $data['alasan_tolak'], 'disetujui_oleh' => auth()->id(), 'disetujui_at' => now()]);
            $this->kabari($p->pemesan, ['apoteker', 'inventory', 'purchasing'], "Pesanan {$p->no_pesanan} ditolak pusat", $p, 'penting');
        });

        return back()->with('success', "Pesanan {$pesanan->no_pesanan} ditolak.");
    }

    public function kirim(Request $request, PesananInternal $pesanan): RedirectResponse
    {
        $aktif = Outlet::aktif();
        abort_unless($pesanan->outlet_pemasok_id === $aktif->id, 403, "Pengiriman dilakukan dari outlet apotek. Pindah ke Outlet {$pesanan->pemasok->kode} di topbar.");
        $data = $request->validate([
            'items' => 'required|array',
            'items.*' => 'nullable|integer|min:0|max:100000',
        ]);

        $transfer = DB::transaction(function () use ($pesanan, $data, $aktif) {
            $p = PesananInternal::whereKey($pesanan->id)->lockForUpdate()->with(['items', 'pemesan'])->firstOrFail();
            $this->wajibStatus($p, 'disetujui');

            $baris = [];
            foreach ($p->items as $item) {
                $qty = (int) ($data['items'][$item->id] ?? 0);
                if ($qty > $item->qty_minta) {
                    throw ValidationException::withMessages(['items' => "Qty kirim {$item->nama_obat} melebihi permintaan ({$item->qty_minta})."]);
                }
                $item->update(['qty_kirim' => $qty]);
                if ($qty > 0) {
                    $hpp = (float) Obat::whereKey($item->obat_pemasok_id)->value('harga_beli');
                    $baris[] = ['obat_id' => $item->obat_pemasok_id, 'qty' => $qty, 'harga' => $p->hargaInternal($hpp)];
                }
            }
            if (! $baris) {
                throw ValidationException::withMessages(['items' => 'Isi qty kirim minimal satu obat.']);
            }

            $transfer = TransferAntarOutlet::kirim($aktif, $p->pemesan, $baris, today()->toDateString(), "Pesanan {$p->no_pesanan}");
            $p->update(['status' => 'dikirim', 'transfer_stok_id' => $transfer->id]);
            $this->kabari($p->pemesan, ['apoteker', 'inventory'], "Pesanan {$p->no_pesanan} dikirim apotek, mohon diterima", $p);

            return $transfer;
        });

        return redirect()->route('erp.pesanan.show', $pesanan)->with('success', "Barang dikirim dengan transfer {$transfer->no_transfer}. Outlet {$pesanan->pemesan->kode} tinggal menerima barang.");
    }

    public function batal(PesananInternal $pesanan): RedirectResponse
    {
        $aktif = Outlet::aktif();
        abort_unless($pesanan->outlet_pemesan_id === $aktif->id || auth()->user()->hasRole('manajer'), 403, 'Pembatalan dilakukan dari outlet pemesan.');

        DB::transaction(function () use ($pesanan): void {
            $p = PesananInternal::whereKey($pesanan->id)->lockForUpdate()->firstOrFail();
            if (! in_array($p->status, ['diajukan', 'disetujui'], true)) {
                throw ValidationException::withMessages(['status' => 'Pesanan yang sudah dikirim tidak dapat dibatalkan. Batalkan transfernya dari outlet apotek.']);
            }
            $p->update(['status' => 'batal']);
        });

        return back()->with('success', "Pesanan {$pesanan->no_pesanan} dibatalkan.");
    }

    /** @return Collection<int, Outlet> */
    private function apotek(): Collection
    {
        return Outlet::active()->where('jenis_klinik', 'apotek')->orderBy('kode')->get();
    }

    private function pastikanBolehLihat(PesananInternal $p): void
    {
        $user = auth()->user();
        $aktif = Outlet::aktif();
        $ids = $user->outletDiizinkan()->pluck('id');
        $boleh = ($user->bisaKonsolidasi() && ($ids->contains($p->outlet_pemesan_id) || $ids->contains($p->outlet_pemasok_id)))
            || in_array($aktif->id, [$p->outlet_pemesan_id, $p->outlet_pemasok_id], true);
        abort_unless($boleh, 403, 'Pesanan ini milik outlet lain.');
    }

    private function wajibStatus(PesananInternal $p, string $status): void
    {
        if ($p->status !== $status) {
            throw ValidationException::withMessages(['status' => 'Status pesanan sudah berubah ('.(PesananInternal::STATUS[$p->status][0] ?? $p->status).'). Muat ulang halaman.']);
        }
    }

    /** Notifikasi ke peran di outlet tertentu (bukan outlet aktif pengirim). */
    private function kabari(Outlet $outlet, array $roles, string $judul, PesananInternal $p, string $level = 'info'): void
    {
        $aktif = Outlet::aktif();
        Outlet::pakai($outlet);
        try {
            Notif::peran($roles, 'pesanan', $judul, ['url' => route('erp.pesanan.show', $p), 'level' => $level]);
        } finally {
            Outlet::pakai($aktif);
        }
    }
}
