<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Badan usaha / manajemen yang menaungi satu atau lebih outlet klinik. */
class Organisasi extends Model
{
    use HasGlobalId;

    protected $fillable = ['nama', 'nama_badan_hukum', 'npwp', 'alamat', 'telepon', 'email', 'penanggung_jawab'];

    public function outlets() { return $this->hasMany(Outlet::class)->orderBy('kode'); }

    /** Organisasi pertama (instalasi satu manajemen). */
    public static function utama(): self
    {
        return static::orderBy('id')->first() ?? static::create(['nama' => Setting::get('nama_klinik', config('app.name'))]);
    }
}
