<?php

namespace App\Services\Sinkron;

use App\Models\Outlet;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Pusat ← server lokal outlet. Menerapkan kiriman per baris (masing-masing dalam transaksi sendiri):
 * uuid induk diterjemahkan ke ID pusat, kepemilikan outlet diperiksa, lalu baris disisipkan / diperbarui / dihapus.
 * Ditulis langsung ke tabel (tanpa event model) agar nomor dokumen, audit, dan notifikasi tidak dibuat ulang.
 */
class PenerimaSinkron
{
    /** Batas penelusuran induk untuk menentukan outlet pemilik baris tanpa kolom outlet_id. */
    private const KEDALAMAN_INDUK = 3;

    /**
     * @param  list<array{tabel: string, uuid: string, aksi: string, data?: array<string, mixed>|null}>  $item
     * @return array{diterima: list<string>, gagal: list<array{uuid: string, galat: string}>}
     */
    public function terima(Outlet $outlet, array $item): array
    {
        $hasil = ['diterima' => [], 'gagal' => []];
        // Baris yang induknya ada di batch yang sama tetapi datang sesudahnya dicoba lagi di putaran berikutnya
        $tunda = [];
        for ($putaran = 0; $putaran < 3 && $item; $putaran++) {
            $tunda = [];
            foreach ($item as $i) {
                try {
                    DB::transaction(fn () => $this->terapkan($outlet, $i));
                    $hasil['diterima'][] = $i['uuid'];
                } catch (IndukBelumAda $e) {
                    $tunda[] = $i + ['_galat' => $e->getMessage()];
                } catch (RuntimeException|QueryException $e) {
                    $galat = $e instanceof QueryException ? 'Basis data pusat menolak: '.($e->errorInfo[2] ?? $e->getMessage()) : $e->getMessage();
                    $hasil['gagal'][] = ['uuid' => $i['uuid'], 'galat' => mb_substr($galat, 0, 255)];
                }
            }
            if (count($tunda) === count($item)) {
                break;
            }
            $item = $tunda;
        }
        foreach ($tunda as $i) {
            $hasil['gagal'][] = ['uuid' => $i['uuid'], 'galat' => mb_substr($i['_galat'], 0, 255)];
        }

        return $hasil;
    }

    /** @param  array{tabel: string, uuid: string, aksi: string, data?: array<string, mixed>|null}  $item */
    private function terapkan(Outlet $outlet, array $item): void
    {
        $tabel = $item['tabel'];
        if (! SkemaSinkron::disinkronkan($tabel)) {
            throw new RuntimeException("Tabel $tabel tidak menerima data dari outlet.");
        }
        $ada = DB::table($tabel)->where('uuid', $item['uuid'])->lockForUpdate()->first();

        if ($item['aksi'] === 'hapus') {
            if ($ada && $tabel !== 'audit_logs') {
                $this->pastikanMilik($outlet, $tabel, (array) $ada);
                DB::table($tabel)->where('id', $ada->id)->delete();
            }

            return;
        }

        $data = ['uuid' => $item['uuid']] + SkemaSinkron::keId($tabel, (array) ($item['data'] ?? []));
        $this->pastikanMilik($outlet, $tabel, $data);

        if (! $ada) {
            DB::table($tabel)->insert($data);

            return;
        }
        $this->pastikanMilik($outlet, $tabel, (array) $ada);
        // Log audit tidak pernah diubah; data yang lebih baru di pusat tidak ditimpa kiriman lama
        if ($tabel === 'audit_logs' || (isset($ada->updated_at, $data['updated_at']) && $ada->updated_at > $data['updated_at'])) {
            return;
        }
        DB::table($tabel)->where('id', $ada->id)->update($data);
    }

    /** @param  array<string, mixed>  $baris  baris dengan ID pusat */
    private function pastikanMilik(Outlet $outlet, string $tabel, array $baris): void
    {
        if ($this->pemilik($outlet, $tabel, $baris, 0) !== $outlet->id) {
            throw new RuntimeException("Data $tabel bukan milik outlet {$outlet->kode}.");
        }
    }

    /**
     * Outlet pemilik baris: kolom outlet_id, atau ditelusuri dari induknya (mis. resep_items → reseps).
     * Cukup satu induk milik outlet ini (data pasien kelak dapat dipakai lintas outlet).
     *
     * @param  array<string, mixed>  $baris
     */
    private function pemilik(Outlet $outlet, string $tabel, array $baris, int $kedalaman): ?int
    {
        if (array_key_exists('outlet_id', SkemaSinkron::kolom($tabel))) {
            return isset($baris['outlet_id']) ? (int) $baris['outlet_id'] : null;
        }
        if ($tabel === 'transfer_stoks') {
            return in_array($outlet->id, [(int) ($baris['outlet_asal_id'] ?? 0), (int) ($baris['outlet_tujuan_id'] ?? 0)], true) ? $outlet->id : null;
        }
        if ($kedalaman >= self::KEDALAMAN_INDUK) {
            return null;
        }
        foreach (SkemaSinkron::fk($tabel) as $k => $induk) {
            if (empty($baris[$k]) || in_array($induk, SkemaSinkron::MASTER, true)) {
                continue;
            }
            $barisInduk = DB::table($induk)->where('id', $baris[$k])->first();
            if ($barisInduk && $this->pemilik($outlet, $induk, (array) $barisInduk, $kedalaman + 1) === $outlet->id) {
                return $outlet->id;
            }
        }

        return null;
    }
}
