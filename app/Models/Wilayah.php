<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Master wilayah administrasi Kemendagri (provinsi → kabupaten/kota → kecamatan → kelurahan/desa). Diisi lewat `wilayah:impor`. */
class Wilayah extends Model
{
    protected $fillable = ['kode', 'nama', 'tingkat', 'induk_kode'];

    /** Teks lengkap "Kelurahan, Kec. …, Kab/Kota …, Prov. …" dari kode kelurahan, atau null bila kode tidak dikenal. */
    public static function label(?string $kode): ?string
    {
        if (! $kode || ! $kel = static::where('kode', $kode)->first()) {
            return null;
        }
        $kec = static::where('kode', $kel->induk_kode)->first();
        $kab = $kec ? static::where('kode', $kec->induk_kode)->first() : null;
        $prov = $kab ? static::where('kode', $kab->induk_kode)->first() : null;

        return implode(', ', array_filter([$kel->nama, $kec ? 'Kec. '.$kec->nama : null, $kab?->nama, $prov ? 'Prov. '.$prov->nama : null]));
    }
}
