<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Pasien extends Model
{
    use HasGlobalId, MilikOutlet;

    /** Alergi untuk ditampilkan ke petugas: teks bebas lama ditambah alergi berkode, tanpa dobel. */
    public function getAlergiLengkapAttribute(): ?string
    {
        return collect([$this->alergi])->merge($this->alergis->pluck('nama'))->filter()
            ->unique(fn ($a) => mb_strtolower($a))->implode(', ') ?: null;
    }

    public function alergis()
    {
        return $this->hasMany(PasienAlergi::class);
    }

    protected $fillable = ['outlet_id', 'no_rm', 'nik', 'no_kk', 'nama_ayah', 'nama_kepala_keluarga', 'nama', 'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir', 'golongan_darah', 'rhesus',
        'agama', 'pekerjaan', 'status_nikah', 'alamat', 'telepon', 'penjamin_id', 'no_kartu', 'ihs_number', 'alergi', 'riwayat_penyakit', 'riwayat_keluarga', 'no_rm_lama', 'no_keluarga_lama', 'sumber_data'];

    protected $casts = ['tanggal_lahir' => 'date'];

    public function penjamin()
    {
        return $this->belongsTo(Penjamin::class);
    }

    public function ssrmeAkses()
    {
        return $this->hasMany(SsrmeAkses::class)->latest('id');
    }

    public function odontogramTerakhir()
    {
        return $this->hasOne(Odontogram::class)->latestOfMany();
    }

    public function imunisasis()
    {
        return $this->hasMany(Imunisasi::class);
    }

    public function rmeAkses()
    {
        return $this->hasMany(RmeAkses::class)->latest('id');
    }

    public function kunjungans()
    {
        return $this->hasMany(Kunjungan::class)->latest('tanggal')->latest('id');
    }

    /** Pasien pindahan dari aplikasi lama yang NIK atau tanggal lahirnya belum diisi. */
    public function perluDilengkapi(): bool
    {
        return $this->sumber_data === 'migrasi' && (! $this->nik || ! $this->tanggal_lahir);
    }

    /** Pasien lama harus dilengkapi dulu sebelum didaftarkan rawat jalan (IGD tidak lewat sini). */
    public static function pastikanLengkap(int $id): void
    {
        if (static::find($id)?->perluDilengkapi()) {
            throw ValidationException::withMessages(['pasien_id' => 'Data pasien lama belum lengkap. Isi NIK dan tanggal lahir dulu.']);
        }
    }

    public function getUmurAttribute(): string
    {
        if (! $this->tanggal_lahir) {
            return 'umur belum diisi';
        }
        $d = $this->tanggal_lahir->diff(now());

        return $d->y > 0 ? "{$d->y} th" : "{$d->m} bln";
    }

    /**
     * Nomor RM berikutnya untuk outlet server ini, mis. "A-000124".
     * Urutan dihitung per outlet sehingga outlet lain (online/offline) tidak pernah bentrok.
     * Panggil di dalam transaksi.
     */
    public static function nextNoRm(?Outlet $outlet = null): string
    {
        $outlet ??= Outlet::aktif();
        $awal = $outlet->kode.'-';
        $last = DB::table('pasiens')->where('no_rm', 'like', $awal.'%')->lockForUpdate()
            ->max(DB::raw('CAST(SUBSTRING(no_rm, '.(strlen($awal) + 1).') AS UNSIGNED)'));

        return $awal.str_pad(((int) $last) + 1, 6, '0', STR_PAD_LEFT);
    }

    public function scopeCari($q, ?string $s)
    {
        if (! $s) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('nama', 'like', "%$s%")->orWhere('no_rm', 'like', "%$s%")->orWhere('no_rm', 'like', '%-'.ltrim($s, '0'))
            ->orWhere('nik', 'like', "%$s%")->orWhere('no_kk', 'like', "%$s%")->orWhere('no_kartu', 'like', "%$s%")
            // Pasien hasil penggabungan menyimpan beberapa nomor lama, dipisah koma
            ->orWhereRaw('FIND_IN_SET(?, no_rm_lama)', [$s]));
    }
}
