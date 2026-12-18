<?php

namespace App\Http\Controllers;

use App\Models\OrderPenunjang;
use App\Models\OrderPenunjangItem;
use App\Models\Outlet;
use App\Services\Notif;
use App\Services\SatuSehat\SatuSehatException;
use App\Services\SatuSehat\SatuSehatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Worklist & input hasil laboratorium / radiologi.
 * Status: diminta → diproses (sampel diambil / pasien difoto) → selesai (hasil divalidasi, terkunci).
 */
class PenunjangController extends Controller
{
    /** Petugas khusus tiap jenis: analis hanya laboratorium, radiografer hanya radiologi (perawat & dokter keduanya). */
    private const PETUGAS = ['lab' => 'analis', 'rad' => 'radiografer'];

    public function __construct(Request $request)
    {
        $jenis = (string) $request->route('jenis');
        $user = $request->user();
        if ($user && isset(self::PETUGAS[$jenis])) {
            $lain = array_diff(self::PETUGAS, [self::PETUGAS[$jenis]]);
            abort_if(in_array($user->role, $lain, true), 403, 'Anda tidak memiliki akses ke modul ini.');
        }
    }

    public function index(Request $request, string $jenis): View
    {
        $tanggal = $request->date('tanggal') ?? today();
        $status = $request->input('status', 'aktif');

        $orders = OrderPenunjang::jenis($jenis)
            ->with(['kunjungan.pasien', 'kunjungan.poli', 'kunjungan.penjamin', 'dokter', 'items.tindakan'])
            ->when($status === 'aktif', fn ($q) => $q->whereIn('status', ['diminta', 'diproses']))
            ->when($status !== 'aktif' && $status !== 'semua', fn ($q) => $q->where('status', $status))
            ->when($status !== 'aktif', fn ($q) => $q->whereDate('created_at', $tanggal))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('no_order', 'like', "%$s%")
                ->orWhereHas('kunjungan.pasien', fn ($p) => $p->where('nama', 'like', "%$s%")->orWhere('no_rm', 'like', "%$s%"))))
            ->orderByDesc('cito')->orderByRaw("FIELD(status,'diminta','diproses','selesai','batal')")->orderBy('created_at')
            ->paginate(30)->withQueryString();

        $ringkas = OrderPenunjang::jenis($jenis)->whereDate('created_at', today())
            ->selectRaw('status, COUNT(*) jml')->groupBy('status')->pluck('jml', 'status');

        return view('penunjang.index', compact('jenis', 'orders', 'tanggal', 'status', 'ringkas'));
    }

    public function show(string $jenis, OrderPenunjang $order): View
    {
        abort_unless($order->jenis === $jenis, 404);
        $order->load(['kunjungan.pasien', 'kunjungan.poli', 'kunjungan.penjamin', 'kunjungan.diagnosas.icd10', 'dokter', 'peminta', 'pemroses', 'validator', 'items.tindakan.parameters']);

        return view('penunjang.show', compact('jenis', 'order'));
    }

    public function proses(string $jenis, OrderPenunjang $order): RedirectResponse
    {
        abort_unless($order->jenis === $jenis, 404);
        DB::transaction(function () use ($order): void {
            $order = OrderPenunjang::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'diminta') {
                throw ValidationException::withMessages(['status' => 'Order sudah diproses atau tidak aktif.']);
            }
            $order->update(['status' => 'diproses', 'diproses_at' => now(), 'diproses_oleh' => auth()->id()]);
        });

        return back()->with('success', 'Order '.$order->no_order.' mulai diproses.');
    }

    /** Simpan hasil (draf) atau simpan & validasi (selesai, terkunci). */
    public function hasil(Request $request, string $jenis, OrderPenunjang $order): RedirectResponse
    {
        abort_unless($order->jenis === $jenis, 404);
        $data = $request->validate([
            'items' => 'required|array',
            'items.*.parameter' => 'array',
            'items.*.parameter.*.nilai' => 'nullable|string|max:60',
            'items.*.nilai' => 'nullable|string|max:255',
            'items.*.temuan' => 'nullable|string|max:5000',
            'items.*.kesan' => 'nullable|string|max:1000',
            'items.*.lampiran' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'kesimpulan' => 'nullable|string|max:1000',
            'aksi' => 'required|in:simpan,validasi',
        ], [], ['items.*.lampiran' => 'lampiran']);

        $baru = [];
        DB::transaction(function () use ($request, $data, $order, &$baru): void {
            $order = OrderPenunjang::whereKey($order->id)->lockForUpdate()->with(['items.tindakan.parameters', 'dokter', 'kunjungan.pasien'])->firstOrFail();
            if (! in_array($order->status, ['diminta', 'diproses'], true)) {
                throw ValidationException::withMessages(['status' => 'Hasil sudah divalidasi dan tidak dapat diubah.']);
            }

            foreach ($order->items as $item) {
                $isian = $data['items'][$item->id] ?? [];
                $item->hasil = $order->jenis === 'lab' ? $this->hasilLab($item, $isian) : [
                    'temuan' => trim((string) ($isian['temuan'] ?? '')) ?: null,
                    'kesan' => trim((string) ($isian['kesan'] ?? '')) ?: null,
                ];
                if ($request->hasFile("items.{$item->id}.lampiran")) {
                    $lama = $item->lampiran_path;
                    $item->lampiran_path = $request->file("items.{$item->id}.lampiran")->store('penunjang/'.$order->outlet_id, 'local');
                    $baru[] = $item->lampiran_path;
                    if ($lama) {
                        DB::afterCommit(fn () => Storage::disk('local')->delete($lama));
                    }
                }
                $item->save();
            }

            $order->kesimpulan = $data['kesimpulan'] ?? null;
            if ($order->status === 'diminta') {
                $order->fill(['status' => 'diproses', 'diproses_at' => now(), 'diproses_oleh' => auth()->id()]);
            }
            if ($data['aksi'] === 'validasi') {
                $kosong = $order->items->filter(fn (OrderPenunjangItem $i) => ! $this->adaHasil($order->jenis, $i->hasil));
                if ($kosong->isNotEmpty()) {
                    throw ValidationException::withMessages(['items' => 'Hasil belum lengkap: '.$kosong->map(fn ($i) => $i->tindakan->nama)->implode(', ').'.']);
                }
                $order->fill(['status' => 'selesai', 'selesai_at' => now(), 'divalidasi_oleh' => auth()->id()]);
                $kritis = $order->items->contains(fn (OrderPenunjangItem $i) => $i->abnormal());
                $tujuan = $order->dokter?->user_id;
                $opsi = ['pesan' => $order->items->map(fn ($i) => $i->tindakan->nama)->implode(', ').($kritis ? ' · ada nilai di luar rujukan' : ''),
                    'url' => route('pemeriksaan.edit', $order->kunjungan_id), 'level' => $kritis ? 'penting' : 'info'];
                $judul = 'Hasil '.$order->jenisLabel().' selesai: '.$order->kunjungan->pasien->nama;
                $tujuan ? Notif::pengguna($tujuan, 'hasil', $judul, $opsi) : Notif::peran('dokter', 'hasil', $judul, $opsi);
            }
            $order->save();
        });

        // Hasil yang divalidasi setelah pemeriksaan difinalisasi menyusul ke SATUSEHAT (pengiriman melanjutkan langkah yang belum)
        if ($data['aksi'] === 'validasi') {
            $kunjungan = $order->kunjungan()->with('pemeriksaan')->first();
            $satusehat = app(SatuSehatService::class);
            if ($kunjungan?->pemeriksaan?->isFinal() && $kunjungan->ss_status !== null && $satusehat->autoSync()) {
                try {
                    $satusehat->kirimKunjungan($kunjungan);
                } catch (SatuSehatException $e) {
                    session()->flash('warning', 'Hasil divalidasi, tetapi pengiriman ke SATUSEHAT gagal: '.$e->getMessage());
                }
            }
        }

        return $data['aksi'] === 'validasi'
            ? redirect()->route('penunjang.index', $jenis)->with('success', 'Hasil '.$order->no_order.' divalidasi.')
            : back()->with('success', 'Hasil tersimpan (draf).');
    }

    public function batal(Request $request, string $jenis, OrderPenunjang $order): RedirectResponse
    {
        abort_unless($order->jenis === $jenis, 404);
        $data = $request->validate(['alasan_batal' => 'required|string|max:255']);
        DB::transaction(function () use ($order, $data): void {
            $order = OrderPenunjang::whereKey($order->id)->lockForUpdate()->with('kunjungan')->firstOrFail();
            if (in_array($order->status, ['selesai', 'batal'], true)) {
                throw ValidationException::withMessages(['status' => 'Order yang sudah selesai tidak dapat dibatalkan.']);
            }
            if ($order->kunjungan->pembayaran()->exists()) {
                throw ValidationException::withMessages(['status' => 'Kunjungan sudah dibayar; pembatalan harus melalui revisi kasir.']);
            }
            $order->update(['status' => 'batal', 'alasan_batal' => $data['alasan_batal']]);
        });

        return redirect()->route('penunjang.index', $jenis)->with('success', 'Order '.$order->no_order.' dibatalkan.');
    }

    public function cetak(string $jenis, OrderPenunjang $order): View
    {
        abort_unless($order->jenis === $jenis && $order->status === 'selesai', 404);
        $order->load(['kunjungan.pasien', 'kunjungan.poli', 'kunjungan.penjamin', 'dokter', 'pemroses', 'validator', 'items.tindakan']);

        return view('penunjang.cetak', ['order' => $order, 'klinik' => Outlet::aktif()->identitas()]);
    }

    public function lampiran(string $jenis, OrderPenunjang $order, OrderPenunjangItem $item): StreamedResponse
    {
        abort_unless($order->jenis === $jenis && $item->order_penunjang_id === $order->id && $item->lampiran_path
            && Storage::disk('local')->exists($item->lampiran_path), 404);

        return Storage::disk('local')->response($item->lampiran_path);
    }

    /**
     * Hasil lab: nilai per parameter (dengan satuan, rujukan & flag H/L dibekukan saat disimpan)
     * atau satu nilai bebas bila pemeriksaan belum punya parameter.
     *
     * @param  array<string, mixed>  $isian
     * @return array<string, mixed>
     */
    private function hasilLab(OrderPenunjangItem $item, array $isian): array
    {
        $parameters = $item->tindakan->parameters;
        if ($parameters->isEmpty()) {
            return ['nilai' => trim((string) ($isian['nilai'] ?? '')) ?: null];
        }

        return ['parameter' => $parameters->map(function ($p) use ($isian) {
            $nilai = trim((string) ($isian['parameter'][$p->id]['nilai'] ?? ''));

            return ['id' => $p->id, 'nama' => $p->nama, 'nilai' => $nilai !== '' ? $nilai : null, 'satuan' => $p->satuan,
                'rujukan' => $p->rujukan(), 'flag' => $p->flag($nilai)];
        })->values()->all()];
    }

    /** @param  array<string, mixed>|null  $hasil */
    private function adaHasil(string $jenis, ?array $hasil): bool
    {
        if ($jenis === 'rad') {
            return filled($hasil['kesan'] ?? null) || filled($hasil['temuan'] ?? null);
        }
        if (isset($hasil['parameter'])) {
            return collect($hasil['parameter'])->every(fn ($p) => filled($p['nilai']));
        }

        return filled($hasil['nilai'] ?? null);
    }
}
