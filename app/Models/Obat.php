<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Obat extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'kode', 'nama', 'kategori', 'kandungan', 'dosis', 'bentuk', 'kfa_kode', 'satuan', 'harga_beli', 'harga_jual', 'stok', 'stok_minimal', 'expired_at', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'expired_at' => 'date', 'harga_beli' => 'decimal:2', 'harga_jual' => 'decimal:2'];

    public function mutasis() { return $this->hasMany(ObatMutasi::class); }
    public function scopeActive($q) { return $q->where('is_active', true); }
    public function scopeMenipis($q) { return $q->whereColumn('stok', '<=', 'stok_minimal'); }

    /**
     * Merek lain yang kandungan, dosis, dan bentuknya sama dan stoknya cukup.
     * Kosong bila salah satu isian obat ini belum diisi.
     */
    public function pengganti(int $qty): \Illuminate\Support\Collection
    {
        if (! $this->kandungan || ! $this->dosis || ! $this->bentuk) {
            return collect();
        }

        $query = static::active()->where('outlet_id', $this->outlet_id)->whereKeyNot($this->id)->where('stok', '>=', $qty);
        foreach (['kandungan', 'dosis', 'bentuk'] as $kolom) {
            $query->whereRaw("lower(trim({$kolom})) = ?", [mb_strtolower(trim($this->{$kolom}))]);
        }

        return $query->orderBy('nama')->get();
    }

    public function isMenipis(): bool { return $this->stok <= $this->stok_minimal; }

    /** Penerimaan dari PO: stok bertambah & harga beli = rata-rata tertimbang (HPP). */
    public function terimaPembelian(int $qty, float $harga, string $referensi, ?string $expired = null): ObatMutasi
    {
        return DB::transaction(function () use ($qty, $harga, $referensi, $expired) {
            $obat = static::whereKey($this->id)->lockForUpdate()->first();
            $stokLama = max(0, (int) $obat->stok);
            $rata = ($stokLama + $qty) > 0 ? round(($stokLama * (float) $obat->harga_beli + $qty * $harga) / ($stokLama + $qty), 2) : $harga;
            $obat->update(['harga_beli' => $rata] + ($expired && (! $obat->expired_at || $obat->stok <= 0) ? ['expired_at' => $expired] : []));
            $this->harga_beli = $rata;
            return $this->mutasi($qty, 'pembelian', 'Penerimaan pembelian', $referensi);
        });
    }

    /** Penerimaan dari transfer antar-outlet: stok bertambah dengan HPP rata-rata tertimbang. */
    public function terimaTransfer(int $qty, float $harga, string $referensi, string $keterangan, ?string $expired = null): ObatMutasi
    {
        return DB::transaction(function () use ($qty, $harga, $referensi, $keterangan, $expired) {
            $obat = static::withoutGlobalScopes()->whereKey($this->id)->lockForUpdate()->first();
            $stokLama = max(0, (int) $obat->stok);
            $rata = ($stokLama + $qty) > 0 ? round(($stokLama * (float) $obat->harga_beli + $qty * $harga) / ($stokLama + $qty), 2) : $harga;
            $obat->update(['harga_beli' => $rata] + ($expired && (! $obat->expired_at || $obat->stok <= 0) ? ['expired_at' => $expired] : []));
            $this->harga_beli = $rata;

            return $this->mutasi($qty, 'transfer', $keterangan, $referensi);
        });
    }

    /** Ubah stok secara atomik dan catat mutasi. $qty positif = masuk, negatif = keluar. */
    public function mutasi(int $qty, string $jenis, ?string $keterangan = null, ?string $referensi = null): ObatMutasi
    {
        return DB::transaction(function () use ($qty, $jenis, $keterangan, $referensi) {
            $obat = static::whereKey($this->id)->lockForUpdate()->first();
            $baru = $obat->stok + $qty;
            if ($baru < 0) {
                throw new \DomainException("Stok {$obat->nama} tidak cukup (sisa {$obat->stok}).");
            }
            $obat->update(['stok' => $baru]);
            $this->stok = $baru;

            return $obat->mutasis()->create([
                'jenis' => $jenis, 'qty' => $qty, 'stok_akhir' => $baru,
                'keterangan' => $keterangan, 'referensi' => $referensi, 'user_id' => auth()->id(),
            ]);
        });
    }
}
