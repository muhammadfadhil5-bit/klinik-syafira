<?php

namespace App\Services\Erp;

use App\Models\Obat;
use App\Models\Outlet;
use App\Models\TransferStok;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Kirim stok dari outlet aktif ke outlet lain: kurangi stok asal, catat transfer, dan jurnal transit antar-outlet. */
class TransferAntarOutlet
{
    /**
     * @param  list<array{obat_id: int, qty: int, harga?: float|null}>  $baris  harga = harga transfer per satuan (bawaan: HPP asal)
     */
    public static function kirim(Outlet $asal, Outlet $tujuan, array $baris, string $tanggal, ?string $catatan = null): TransferStok
    {
        return DB::transaction(function () use ($asal, $tujuan, $baris, $tanggal, $catatan): TransferStok {
            $awal = $asal->awalan('TRF').now()->format('ym');
            $seq = TransferStok::where('no_transfer', 'like', $awal.'%')->lockForUpdate()->count() + 1;
            $noTransfer = $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            $obats = Obat::withoutGlobalScopes()->where('outlet_id', $asal->id)
                ->whereIn('id', collect($baris)->pluck('obat_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($baris as $row) {
                $obat = $obats[$row['obat_id']] ?? throw ValidationException::withMessages(['items' => 'Obat tidak ditemukan di outlet pengirim.']);
                if ($obat->stok < (int) $row['qty']) {
                    throw ValidationException::withMessages(['items' => "Stok {$obat->nama} tidak cukup (sisa {$obat->stok})."]);
                }
            }

            $transfer = TransferStok::create([
                'no_transfer' => $noTransfer,
                'outlet_asal_id' => $asal->id,
                'outlet_tujuan_id' => $tujuan->id,
                'tanggal' => $tanggal,
                'status' => 'dikirim',
                'catatan' => $catatan,
                'dikirim_oleh' => auth()->id(),
            ]);

            $totalNilai = 0.0;
            foreach ($baris as $row) {
                $obat = $obats[$row['obat_id']];
                $qty = (int) $row['qty'];
                $hpp = (float) $obat->harga_beli;
                $harga = round((float) ($row['harga'] ?? $hpp), 2);
                $subtotal = round($qty * $harga, 2);
                $totalNilai += $subtotal;

                $transfer->items()->create([
                    'obat_asal_id' => $obat->id,
                    'kode_obat' => $obat->kode,
                    'nama_obat' => $obat->nama,
                    'satuan' => $obat->satuan,
                    'qty' => $qty,
                    'harga_beli' => $harga,
                    'hpp_asal' => $hpp,
                    'subtotal' => $subtotal,
                    'expired_at' => $obat->expired_at,
                ]);

                $obat->mutasi(-$qty, 'transfer', "Transfer keluar ke Outlet {$tujuan->kode}", $noTransfer);
            }

            Akuntansi::transferKeluar($transfer->load(['outletAsal', 'outletTujuan', 'items']), round($totalNilai, 2));

            return $transfer;
        });
    }
}
