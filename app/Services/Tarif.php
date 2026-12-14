<?php

namespace App\Services;

use App\Models\Dokter;
use App\Models\KelompokTarif;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Penjamin;
use App\Models\Poli;
use App\Models\TarifKhusus;
use App\Models\Tindakan;
use Illuminate\Support\Collection;

/**
 * Penentu harga satu-satunya untuk tindakan, obat, dan konsultasi sesuai penjamin pasien.
 *
 * Urutan: harga khusus kelompok tarif → tarif umum ± persen kelompok → tarif umum (penjamin tanpa kelompok).
 * Hasil dibulatkan ke rupiah. Harga yang sudah tersimpan di transaksi tidak berubah bila tarif diubah kemudian.
 */
class Tarif
{
    /** @var array<string, Collection<int, float>> harga khusus per "kelompok:tipe" (cache per request) */
    private array $khusus = [];

    public function __construct(private ?KelompokTarif $kelompok = null, private ?Poli $poli = null) {}

    /** Penentu harga untuk penjamin; untuk poli eksekutif/IGD, konsul & tindakan mendapat kenaikan persen poli dan biaya layanan tetap. */
    public static function untuk(?Penjamin $penjamin, ?Poli $poli = null): self
    {
        $kelompok = $penjamin?->kelompokTarif;

        return new self($kelompok?->is_active ? $kelompok : null, $poli?->eksekutif || $poli?->igd || $poli?->vk || $poli?->fisio || $poli?->mcu ? $poli : null);
    }

    /** Penentu harga untuk satu kunjungan rawat jalan (penjamin + poli kunjungan, dibaca ulang dari database). */
    public static function kunjungan(Kunjungan $kunjungan): self
    {
        return self::untuk($kunjungan->penjamin()->first(), $kunjungan->poli()->first());
    }

    /** Biaya layanan tetap poli eksekutif per kunjungan (0 untuk poli biasa). */
    public function biayaLayanan(): float
    {
        return (float) ($this->poli?->biaya_layanan ?? 0);
    }

    public function kelompok(): ?KelompokTarif
    {
        return $this->kelompok;
    }

    public function tindakan(Tindakan $tindakan): float
    {
        return $this->eksekutif($this->hitung('tindakan', $tindakan->id, (float) $tindakan->tarif, 'persen_tindakan'));
    }

    public function obat(Obat $obat): float
    {
        return $this->hitung('obat', $obat->id, (float) $obat->harga_jual, 'persen_obat');
    }

    public function konsul(Dokter $dokter): float
    {
        return $this->eksekutif($this->persen((float) $dokter->tarif_konsul, 'persen_konsul'));
    }

    /** Kenaikan poli eksekutif dihitung dari harga penjamin (obat tidak dinaikkan). */
    private function eksekutif(float $harga): float
    {
        if (! $this->poli) {
            return $harga;
        }

        return max(0, round($harga * (1 + (float) $this->poli->persen_eksekutif / 100)));
    }

    /** Apakah harga item ini berasal dari harga khusus (untuk penanda di layar). */
    public function adaHargaKhusus(string $tipe, int $id): bool
    {
        return $this->kelompok !== null && $this->daftarKhusus($tipe)->has($id);
    }

    private function hitung(string $tipe, int $id, float $umum, string $kolomPersen): float
    {
        if ($this->kelompok && ($harga = $this->daftarKhusus($tipe)->get($id)) !== null) {
            return $harga;
        }

        return $this->persen($umum, $kolomPersen);
    }

    private function persen(float $umum, string $kolom): float
    {
        if (! $this->kelompok) {
            return $umum;
        }

        return max(0, round($umum * (1 + (float) $this->kelompok->{$kolom} / 100)));
    }

    /** @return Collection<int, float> */
    private function daftarKhusus(string $tipe): Collection
    {
        return $this->khusus[$this->kelompok->id.':'.$tipe] ??= TarifKhusus::where('kelompok_tarif_id', $this->kelompok->id)
            ->where('item_type', $tipe)->pluck('harga', 'item_id')->map(fn ($h) => (float) $h);
    }

    /**
     * Porsi yang ditanggung penjamin dari total tagihan: persen tanggungan, dibatasi plafon per kunjungan.
     * Persen kosong → umum 0%, penjamin lain 100% (perilaku lama).
     */
    public static function tanggungan(?Penjamin $penjamin, float $total): float
    {
        if (! $penjamin || $total <= 0) {
            return 0.0;
        }
        $persen = $penjamin->persen_tanggungan !== null ? (float) $penjamin->persen_tanggungan : ($penjamin->isUmum() ? 0.0 : 100.0);
        $nilai = round($total * $persen / 100);
        if ($penjamin->plafon_kunjungan !== null) {
            $nilai = min($nilai, (float) $penjamin->plafon_kunjungan);
        }

        return max(0.0, min($nilai, $total));
    }
}
