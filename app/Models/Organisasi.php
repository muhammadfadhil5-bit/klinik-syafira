<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Badan usaha / manajemen yang menaungi satu atau lebih outlet klinik. */
class Organisasi extends Model
{
    use HasGlobalId;

    protected $fillable = ['nama', 'nama_badan_hukum', 'npwp', 'alamat', 'telepon', 'email', 'penanggung_jawab', 'logo_path'];

    public function outlets()
    {
        return $this->hasMany(Outlet::class)->orderBy('kode');
    }

    /** Organisasi pertama (instalasi satu manajemen). */
    public static function utama(): self
    {
        return static::orderBy('id')->first() ?? static::create(['nama' => Setting::get('nama_klinik', config('app.name'))]);
    }

    /** Berkas logo ada di server ini (server lokal hanya menerima kolom logo_path dari sinkron master, tanpa berkasnya). */
    public function punyaLogo(): bool
    {
        return $this->logo_path && Storage::disk('local')->exists($this->logo_path);
    }

    /** URL logo organisasi (versi ikut waktu ubah agar cache browser diperbarui), null bila belum ada. */
    public function logoUrl(): ?string
    {
        return $this->punyaLogo() ? route('organisasi.logo', ['v' => $this->updated_at?->timestamp]) : null;
    }

    /** Logo berbentuk melebar (logo + tulisan) ditampilkan utuh tanpa nama di sampingnya. */
    public function logoMelebar(): bool
    {
        if (! $this->punyaLogo()) {
            return false;
        }
        $ukuran = @getimagesize(Storage::disk('local')->path($this->logo_path));

        return $ukuran && $ukuran[0] > $ukuran[1] * 1.6;
    }
}
