<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

/**
 * Alergi pasien berkode, dikirim ke SATUSEHAT sebagai AllergyIntolerance (data "Alergi" pada SSRME).
 * Obat memakai kode KFA zat aktif (91xxxxxx); makanan & lingkungan memakai SNOMED CT dari daftar ALERGEN.
 * Alergi tanpa kode tetap tersimpan & tampil sebagai peringatan, tetapi tidak dikirim (SATUSEHAT mewajibkan kode).
 */
class PasienAlergi extends Model
{
    use HasGlobalId, MilikOutlet;

    /** [kategori aplikasi => [label, kategori FHIR]] */
    public const KATEGORI = [
        'obat' => ['Obat', 'medication'],
        'makanan' => ['Makanan', 'food'],
        'lingkungan' => ['Lingkungan', 'environment'],
    ];

    public const SISTEM = ['kfa' => 'http://sys-ids.kemkes.go.id/kfa', 'snomed' => 'http://snomed.info/sct'];

    /**
     * Alergen makanan & lingkungan umum (SNOMED CT substance). Seluruh kode telah diterima sandbox SATUSEHAT (17-12-2026).
     * [kode => [kategori, nama Indonesia, display SNOMED]]
     */
    public const ALERGEN = [
        '44027008' => ['makanan', 'Makanan laut (seafood)', 'Seafood'],
        '227037002' => ['makanan', 'Ikan', 'Fish'],
        '762952008' => ['makanan', 'Kacang tanah', 'Peanut'],
        '227493005' => ['makanan', 'Kacang mete', 'Cashew nut'],
        '102263004' => ['makanan', 'Telur', 'Eggs'],
        '3718001' => ['makanan', 'Susu sapi', "Cow's milk"],
        '89811004' => ['makanan', 'Gluten', 'Gluten'],
        '412071004' => ['makanan', 'Gandum', 'Wheat'],
        '102262009' => ['makanan', 'Cokelat', 'Chocolate'],
        '260147004' => ['lingkungan', 'Debu rumah', 'House dust'],
        '256259004' => ['lingkungan', 'Serbuk sari', 'Pollen'],
        '264287008' => ['lingkungan', 'Bulu hewan', 'Animal dander'],
        '111088007' => ['lingkungan', 'Lateks (sarung tangan karet)', 'Latex'],
        '288328004' => ['lingkungan', 'Sengatan lebah', 'Bee venom'],
    ];

    protected $fillable = ['outlet_id', 'pasien_id', 'kategori', 'sistem', 'kode', 'nama', 'reaksi', 'kunjungan_id', 'user_id', 'ss_id'];

    public function pasien()
    {
        return $this->belongsTo(Pasien::class);
    }

    public function berkode(): bool
    {
        return filled($this->sistem) && filled($this->kode);
    }

    public function kategoriLabel(): string
    {
        return self::KATEGORI[$this->kategori][0] ?? $this->kategori;
    }

    /** Display kode untuk FHIR: nama SNOMED (bahasa Inggris) bila dari daftar, selain itu nama yang tercatat. */
    public function display(): string
    {
        return $this->sistem === 'snomed' ? (self::ALERGEN[$this->kode][2] ?? $this->nama) : $this->nama;
    }
}
