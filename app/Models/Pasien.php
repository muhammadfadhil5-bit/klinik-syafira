<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Pasien extends Model
{
    use Concerns\PunyaIdSatuSehat;

    public function kolomIdSatuSehat(): string
    {
        return 'ihs_number';
    }

    use HasGlobalId, MilikOutlet;

    public function __construct(array $attributes = [])
    {
        $this->mergeFillable(self::KOLOM_KEPESERTAAN);
        parent::__construct($attributes);
    }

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

    /** Isian Kepesertaan (spec Kepesertaan T1) yang boleh diisi massal. */
    public const KOLOM_KEPESERTAAN = ['rk_no', 'alamat_kk', 'nik_ibu', 'nama_ibu', 'nik_ayah', 'paspor', 'urutan_kelahiran', 'email', 'telepon_rumah',
        'pendidikan', 'status_keluarga', 'kewarganegaraan', 'negara', 'etnis', 'alamat_rt', 'alamat_rw', 'kelurahan_kode', 'kode_pos',
        'ktp_sama_domisili', 'ktp_alamat', 'ktp_rt', 'ktp_rw', 'ktp_kelurahan_kode', 'ktp_kode_pos', 'faskes_ini', 'status_bpjs',
        'prolanis', 'prb', 'penyakit_menular', 'kepesertaan_lengkap_at'];

    protected $casts = ['tanggal_lahir' => 'date', 'prolanis' => 'array', 'prb' => 'array', 'penyakit_menular' => 'array',
        'ktp_sama_domisili' => 'boolean', 'faskes_ini' => 'boolean', 'kepesertaan_lengkap_at' => 'datetime'];

    public function kontakDarurat()
    {
        return $this->hasOne(PasienKontakDarurat::class);
    }

    public function kontakPekerjaan()
    {
        return $this->hasOne(PasienPekerjaan::class);
    }

    public function asuransis()
    {
        return $this->hasMany(PasienAsuransi::class)->orderByDesc('utama')->orderBy('id');
    }

    public function dokumens()
    {
        return $this->hasMany(PasienDokumen::class);
    }

    /**
     * Nomor kartu BPJS pasien: dari baris asuransi BPJS, atau kolom no_kartu bila penjamin utamanya BPJS / belum diisi.
     * Kolom no_kartu milik penjamin lain tidak pernah dipakai.
     */
    public function kartuBpjs(): ?string
    {
        $dariBaris = $this->asuransis()->whereIn('penjamin_id', Penjamin::where('jenis', 'bpjs')->select('id'))->value('no_kartu');
        $utama = $this->penjamin;
        foreach ([$dariBaris, ! $utama || $utama->jenis === 'bpjs' ? $this->no_kartu : null] as $nomor) {
            $angka = preg_replace('/\D/', '', (string) $nomor);
            if (strlen($angka) === 13) {
                return $angka;
            }
        }

        return null;
    }

    /** Simpan kartu BPJS hasil pengecekan tanpa mengubah penjamin utama pasien. */
    public function simpanKartuBpjs(string $noKartu): void
    {
        $bpjs = Penjamin::where('jenis', 'bpjs')->orderByDesc('id')->pluck('id');
        $utama = $this->penjamin;
        $utamaBpjs = $utama?->jenis === 'bpjs';

        DB::transaction(function () use ($noKartu, $bpjs, $utama, $utamaBpjs): void {
            if ($utamaBpjs || ! $utama) {
                $this->update(['no_kartu' => $noKartu]);
            }
            if ($baris = $this->asuransis()->whereIn('penjamin_id', $bpjs)->first()) {
                $baris->update(['no_kartu' => $noKartu]);

                return;
            }
            // Form Kepesertaan mewajibkan satu penjamin utama: buat barisnya dulu bila pasien lama belum punya baris.
            if ($utama && ! $utamaBpjs && ! $this->asuransis()->exists()) {
                $this->asuransis()->create(['penjamin_id' => $utama->id, 'no_kartu' => $this->no_kartu, 'utama' => true]);
            }
            $this->asuransis()->create([
                'penjamin_id' => $utamaBpjs ? $utama->id : $bpjs->last(), 'no_kartu' => $noKartu, 'utama' => ! $this->asuransis()->exists(),
            ]);
        });
    }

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

    /** Pasien yang dibuat dari booking online / Mobile JKN dan Kepesertaannya belum dilengkapi petugas (spec Kepesertaan D12). */
    public function kepesertaanBelumLengkap(): bool
    {
        return in_array($this->sumber_data, ['booking_online', 'mobile_jkn'], true) && $this->kepesertaan_lengkap_at === null;
    }

    /**
     * Pasien lama harus dilengkapi dulu sebelum didaftarkan rawat jalan (IGD tidak lewat sini). Pasien baru dari
     * booking online / Mobile JKN juga harus dilengkapi Kepesertaannya dulu. $kunci: nama field tempat pesan ditampilkan.
     */
    public static function pastikanLengkap(int $id, string $kunci = 'pasien_id'): void
    {
        $pasien = static::find($id);
        if ($pasien?->perluDilengkapi()) {
            throw ValidationException::withMessages([$kunci => 'Data pasien lama belum lengkap. Isi NIK dan tanggal lahir dulu.']);
        }
        if ($pasien?->kepesertaanBelumLengkap()) {
            throw ValidationException::withMessages([$kunci => 'Data kepesertaan pasien baru belum lengkap. Klik tanda ✎ untuk melengkapi sebelum check-in.']);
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

    /**
     * Pasien yang kemungkinan orang yang sama: NIK sama, atau nama sama dengan tanggal lahir sama.
     * Data lama sering tidak punya tanggal lahir, jadi yang kosong ikut dianggap mirip.
     *
     * @return Collection<int, Pasien>
     */
    public static function mirip(?string $nik, ?string $nama, ?string $tanggalLahir): Collection
    {
        $nik = preg_match('/^\d{16}$/', (string) $nik) ? $nik : null;
        $nama = trim((string) $nama);
        $tanggalLahir = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $tanggalLahir) ? $tanggalLahir : null;
        if (! $nik && ($nama === '' || ! $tanggalLahir)) {
            return new Collection;
        }

        return static::where(fn ($w) => $w
            ->when($nik, fn ($q) => $q->orWhere('nik', $nik))
            ->when($nama !== '' && $tanggalLahir, fn ($q) => $q->orWhere(fn ($n) => $n->where('nama', $nama)
                ->where(fn ($t) => $t->whereNull('tanggal_lahir')->orWhereDate('tanggal_lahir', $tanggalLahir)))))
            ->orderBy('no_rm')->limit(5)->get();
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
