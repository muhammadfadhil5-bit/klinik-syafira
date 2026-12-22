<?php

namespace Tests\Support;

use App\Models\Penjamin;

/** Isian form Kepesertaan yang lolos semua kewajiban, untuk dipakai di test yang menyimpan pasien lewat /pasien. */
class DataKepesertaan
{
    /**
     * @param  array<string, mixed>  $ganti
     * @return array<string, mixed>
     */
    public static function lengkap(Penjamin $penjamin, array $ganti = []): array
    {
        return array_replace_recursive([
            'nik' => (string) random_int(3000000000000000, 3999999999999999), 'nama' => 'Rina Kartika', 'jenis_kelamin' => 'P', 'tanggal_lahir' => '1975-05-05',
            'alamat' => 'Jl. Melati No. 1, Karawang', 'kewarganegaraan' => 'WNI',
            'kontak' => ['nama' => 'Budi Kartika', 'jenis_kelamin' => 'L', 'hp' => '081200000001', 'hubungan' => 'Suami'],
            'asuransi' => [['penjamin_id' => $penjamin->id, 'no_kartu' => '']], 'asuransi_utama' => 0,
        ], $ganti);
    }
}
