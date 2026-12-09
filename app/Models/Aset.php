<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

/** Aset tetap (alat medis, gedung, kendaraan, inventaris) dengan penyusutan garis lurus. */
class Aset extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'kode', 'nama', 'kategori', 'tgl_perolehan', 'harga_perolehan', 'nilai_residu', 'umur_bulan', 'lokasi', 'kondisi', 'sumber_dana', 'is_active'];
    protected $casts = ['tgl_perolehan' => 'date', 'harga_perolehan' => 'decimal:2', 'nilai_residu' => 'decimal:2', 'is_active' => 'boolean'];

    public const KATEGORI = ['alat_medis' => 'Alat medis', 'gedung' => 'Gedung & renovasi', 'kendaraan' => 'Kendaraan', 'inventaris' => 'Inventaris kantor', 'it' => 'Komputer & IT'];
    public const KONDISI = ['baik' => 'Baik', 'perbaikan' => 'Dalam perbaikan', 'rusak' => 'Rusak'];
    public const SUMBER = ['bank' => 'Dibayar dari bank', 'kas' => 'Dibayar tunai', 'modal' => 'Setoran modal pemilik', 'hutang' => 'Hutang usaha'];

    public function penyusutans() { return $this->hasMany(AsetPenyusutan::class); }

    public function susutPerBulan(): float
    {
        return $this->umur_bulan > 0 ? round(((float) $this->harga_perolehan - (float) $this->nilai_residu) / $this->umur_bulan, 2) : 0;
    }

    public function akumulasi(): float { return (float) $this->penyusutans->sum('nilai'); }
    public function nilaiBuku(): float { return (float) $this->harga_perolehan - $this->akumulasi(); }
}
