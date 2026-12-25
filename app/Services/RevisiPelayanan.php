<?php

namespace App\Services;

use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Resep;
use App\Models\ResepItem;
use App\Models\RevisiTransaksi;
use App\Models\Tindakan;
use Illuminate\Validation\ValidationException;

/** Layanan terpusat untuk revisi resep, tindakan, dan pencatatan jejak audit revisi. */
class RevisiPelayanan
{
    /**
     * Ambil ringkasan resep saat ini untuk jejak audit.
     *
     * @return array<string, mixed>
     */
    public function snapshotResep(?Resep $resep): array
    {
        if (! $resep) {
            return ['catatan' => null, 'items' => []];
        }

        $resep->loadMissing('items.obat');

        return [
            'no_resep' => $resep->no_resep,
            'catatan' => $resep->catatan,
            'items' => $resep->items->map(fn ($item): array => [
                'obat_id' => $item->obat_id,
                'nama' => $item->obat?->nama,
                'qty' => (int) $item->qty,
                'aturan_pakai' => $item->aturan_pakai,
                'harga' => (float) $item->harga,
                'subtotal' => (float) $item->subtotal,
            ])->values()->all(),
        ];
    }

    /**
     * Ambil ringkasan tindakan kunjungan saat ini untuk jejak audit.
     *
     * @return array<int, array<string, mixed>>
     */
    public function snapshotTindakan(Kunjungan $kunjungan): array
    {
        $kunjungan->loadMissing('tindakans.tindakan');

        return $kunjungan->tindakans->map(fn ($item): array => [
            'tindakan_id' => $item->tindakan_id,
            'nama' => $item->tindakan?->nama,
            'qty' => (int) $item->qty,
            'tarif' => (float) $item->tarif,
            'subtotal' => (float) $item->subtotal,
        ])->values()->all();
    }

    /**
     * Simpan revisi penuh item resep (validasi stok per obat, buat/ubah item, dan tandai ulang SATUSEHAT).
     *
     * @param  array<int, array{obat_id:int|string,qty:int|string,aturan_pakai?:string|null}>  $items
     */
    public function simpanResep(Kunjungan $kunjungan, array $items, ?string $catatan = null, bool $updateCatatan = true): ?Resep
    {
        $kebutuhan = collect($items)->groupBy('obat_id')->map->sum('qty');
        $obats = Obat::whereIn('id', $kebutuhan->keys())->get()->keyBy('id');

        foreach ($kebutuhan as $obatId => $qty) {
            $obat = $obats[$obatId] ?? null;
            if (! $obat || $obat->stok < $qty) {
                $nama = $obat?->nama ?? "Obat #{$obatId}";
                $sisa = $obat?->stok ?? 0;
                throw ValidationException::withMessages(['resep' => "Stok {$nama} tidak cukup (sisa {$sisa})."]);
            }
        }

        $resep = $kunjungan->resep;
        $tarif = Tarif::kunjungan($kunjungan);
        if (! empty($items)) {
            if (! $resep) {
                $resep = $kunjungan->resep()->create([
                    'no_resep' => Outlet::aktif()->awalan('RSP').now()->format('ymd').str_pad((string) $kunjungan->id, 5, '0', STR_PAD_LEFT),
                ]);
            }
            if ($updateCatatan) {
                $resep->update(['catatan' => $catatan ?: null]);
            }
            $resep->items()->delete();
            foreach ($items as $row) {
                $harga = $tarif->obat($obats[$row['obat_id']]);
                $qty = (int) $row['qty'];
                $resep->items()->create([
                    'obat_id' => (int) $row['obat_id'],
                    'qty' => $qty,
                    'aturan_pakai' => $row['aturan_pakai'] ?? null,
                    'harga' => $harga,
                    'subtotal' => $harga * $qty,
                ]);
            }
        } elseif ($resep) {
            if ($updateCatatan) {
                $resep->update(['catatan' => $catatan ?: null]);
            }
            $resep->items()->delete();
        }

        $this->tandaiUlangSatuSehat($kunjungan, ['medication', 'medication_request']);

        return $resep?->fresh('items.obat');
    }

    /**
     * Ganti merek satu obat resep yang stoknya kurang (belum dibayar). Jumlah dan aturan pakai tetap.
     */
    public function gantiObat(Kunjungan $kunjungan, ResepItem $item, int $obatId): Obat
    {
        $lama = $item->obat;
        if ($lama->stok >= $item->qty) {
            throw ValidationException::withMessages(['ganti' => "Stok {$lama->nama} masih cukup."]);
        }

        $baru = $lama->pengganti((int) $item->qty)->firstWhere('id', $obatId);
        if (! $baru) {
            throw ValidationException::withMessages(['ganti' => 'Obat pengganti harus sama kandungan, dosis, dan bentuknya, dengan stok cukup.']);
        }

        $sebelum = $this->snapshotResep($kunjungan->resep);
        $harga = Tarif::kunjungan($kunjungan)->obat($baru);
        $item->update(['obat_id' => $baru->id, 'harga' => $harga, 'subtotal' => round($harga * $item->qty, 2)]);
        $sesudah = $this->snapshotResep($kunjungan->resep->fresh('items.obat'));
        $this->catat('resep', "Ganti obat: {$lama->nama} → {$baru->nama} (stok tidak cukup)", $sebelum, $sesudah, $kunjungan->id);
        $this->tandaiUlangSatuSehat($kunjungan, ['medication', 'medication_request']);

        return $baru;
    }

    /**
     * Sesuaikan harga ke kelompok tarif penjamin kunjungan saat penjamin diganti.
     * Obat selalu dihitung ulang. Tarif tindakan yang dikirim kasir dipertahankan bila memang diubah
     * (berbeda dari tarif tersimpan); tarif yang tidak disentuh mengikuti kelompok tarif baru.
     *
     * @param  array<int, array{tindakan_id: int, qty: int, tarif?: float|string|null}>|null  $tindakan  null = tindakan tidak dikirim
     */
    public function hargaUlang(Kunjungan $kunjungan, ?array $tindakan = null): void
    {
        $tarif = Tarif::kunjungan($kunjungan);
        $tersimpan = $kunjungan->tindakans()->get();

        $baris = $tindakan ?? $tersimpan->map(fn ($t) => ['tindakan_id' => $t->tindakan_id, 'qty' => $t->qty])->all();
        $baris = array_map(function (array $row) use ($tersimpan): array {
            $lama = $tersimpan->firstWhere('tindakan_id', (int) $row['tindakan_id']);
            if ($lama && isset($row['tarif']) && (float) $row['tarif'] === (float) $lama->tarif) {
                $row['tarif'] = null;
            }

            return $row;
        }, $baris);
        $this->simpanTindakan($kunjungan, $baris);

        foreach ($kunjungan->resep?->items()->with('obat')->get() ?? [] as $item) {
            $harga = $tarif->obat($item->obat);
            $item->update(['harga' => $harga, 'subtotal' => round($harga * $item->qty, 2)]);
        }

        app(Penunjang::class)->hargaUlang($kunjungan);
    }

    /**
     * Perbarui aturan pakai dan catatan pada resep yang sudah dibayar tanpa mengubah nominal tagihan.
     *
     * @param  array<int|string, string|null>  $aturanByItemId
     */
    public function simpanAturanResep(Resep $resep, array $aturanByItemId, ?string $catatan = null): Resep
    {
        $resep->loadMissing('items');
        foreach ($resep->items as $item) {
            if (array_key_exists($item->id, $aturanByItemId)) {
                $item->update(['aturan_pakai' => $aturanByItemId[$item->id] ?: null]);
            }
        }
        $resep->update(['catatan' => $catatan ?: null, 'apoteker_id' => auth()->id()]);

        return $resep->fresh('items.obat');
    }

    /**
     * Simpan revisi daftar tindakan kunjungan (termasuk penyesuaian qty & tarif bila diubah kasir).
     *
     * @param  array<int, array{tindakan_id:int|string,qty:int|string,tarif?:float|int|string|null}>  $items
     */
    public function simpanTindakan(Kunjungan $kunjungan, array $items): void
    {
        $kunjungan->tindakans()->delete();
        if (empty($items)) {
            $this->tandaiUlangSatuSehat($kunjungan, ['procedure']);

            return;
        }

        $master = Tindakan::whereIn('id', collect($items)->pluck('tindakan_id'))->get()->keyBy('id');
        $harga = Tarif::kunjungan($kunjungan);
        foreach ($items as $row) {
            $tindakan = $master[$row['tindakan_id']];
            $qty = (int) $row['qty'];
            $tarif = isset($row['tarif']) && $row['tarif'] !== '' && $row['tarif'] !== null
                ? (float) $row['tarif']
                : $harga->tindakan($tindakan);
            $kunjungan->tindakans()->create([
                'tindakan_id' => $tindakan->id,
                'qty' => $qty,
                'tarif' => $tarif,
                'subtotal' => round($tarif * $qty, 2),
            ]);
        }

        $this->tandaiUlangSatuSehat($kunjungan, ['procedure']);
    }

    /**
     * Catat jejak audit revisi transaksi.
     *
     * @param  array<string, mixed>|null  $sebelum
     * @param  array<string, mixed>|null  $sesudah
     */
    public function catat(
        string $bagian,
        string $alasan,
        ?array $sebelum,
        ?array $sesudah,
        ?int $kunjunganId = null,
        ?int $rawatInapId = null,
    ): RevisiTransaksi {
        return RevisiTransaksi::create([
            'kunjungan_id' => $kunjunganId,
            'rawat_inap_id' => $rawatInapId,
            'bagian' => $bagian,
            'alasan' => mb_substr(trim($alasan), 0, 255),
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
            'user_id' => auth()->id(),
        ]);
    }

    /**
     * Bersihkan referensi resource SATUSEHAT yang sudah berubah agar disinkronkan ulang saat pengiriman berikutnya.
     *
     * @param  array<int, string>  $keys
     */
    private function tandaiUlangSatuSehat(Kunjungan $kunjungan, array $keys): void
    {
        if ($kunjungan->ss_status === null) {
            return;
        }

        $resources = $kunjungan->ss_resources ?? [];
        foreach ($keys as $key) {
            unset($resources[$key]);
        }

        $updates = ['ss_resources' => $resources ?: null];
        if ($kunjungan->ss_status === 'terkirim') {
            $updates['ss_status'] = 'sebagian';
            $updates['ss_error'] = 'Resep/tindakan direvisi — kirim ulang untuk memperbarui data di SATUSEHAT.';
        }
        $kunjungan->update($updates);
    }
}
