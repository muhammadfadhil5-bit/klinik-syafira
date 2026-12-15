<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mengimpor daftar resmi ICD-10 versi 2010 SATUSEHAT ke master diagnosis `icd10s`.
 *
 * Sumber: dokumen "Terminologi ICD-10" di https://satusehat.kemkes.go.id/platform/docs/id/terminology/icd/icd-10/
 * (kolom CODE, DISPLAY, VERSION = ICD10_2010; 18.542 kode), disimpan di database/seeders/data/icd10_2010.csv.
 *
 * - Kode yang sudah ada: `nama` (yang tampil di layar) tidak diubah, hanya `nama_resmi` diisi.
 * - Kode baru: `nama` dan `nama_resmi` memakai DISPLAY resmi (Inggris), `non_spesialis` = false (daftar itu bukan bagian dokumen resmi ini).
 * - Idempoten. ID global (uuid) diturunkan dari kode, sehingga seeder ini menghasilkan id yang sama di setiap server (pusat dan lokal outlet).
 *   Impor memakai insert massal, jadi tidak masuk antrean sinkron: jalankan di setiap server.
 *
 * Perintah: php artisan db:seed --class=Database\\Seeders\\Icd10ResmiSeeder
 */
class Icd10ResmiSeeder extends Seeder
{
    public function run(): void
    {
        $berkas = database_path('seeders/data/icd10_2010.csv');
        $f = fopen($berkas, 'r');
        fgetcsv($f, 0, ',', '"', '');

        $ada = DB::table('icd10s')->pluck('nama_resmi', 'kode')->all();
        $sekarang = now();
        $baru = [];
        $ditambah = 0;
        $diperbarui = 0;

        while (($baris = fgetcsv($f, 0, ',', '"', '')) !== false) {
            [$kode, $display] = $baris;
            if (array_key_exists($kode, $ada)) {
                if ($ada[$kode] !== $display) {
                    DB::table('icd10s')->where('kode', $kode)->update(['nama_resmi' => $display, 'updated_at' => $sekarang]);
                    $diperbarui++;
                }

                continue;
            }
            $baru[] = ['uuid' => self::uuidDariKode($kode), 'kode' => $kode, 'nama' => $display, 'nama_resmi' => $display,
                'non_spesialis' => false, 'created_at' => $sekarang, 'updated_at' => $sekarang];
            if (count($baru) === 500) {
                DB::table('icd10s')->insert($baru);
                $ditambah += count($baru);
                $baru = [];
            }
        }
        fclose($f);
        if ($baru) {
            DB::table('icd10s')->insert($baru);
            $ditambah += count($baru);
        }

        $this->command?->info("ICD-10 resmi: {$ditambah} kode ditambahkan, {$diperbarui} nama resmi diperbarui.");
    }

    /** 26 karakter Crockford base32 (bentuk ULID) yang tetap untuk satu kode. */
    public static function uuidDariKode(string $kode): string
    {
        $alfabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        $bit = '';
        foreach (str_split(md5('icd10-2010:'.$kode, true)) as $b) {
            $bit .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }
        $bit = str_pad($bit, 130, '0');
        $hasil = $alfabet[bindec(substr($bit, 0, 5)) & 7];
        for ($i = 1; $i < 26; $i++) {
            $hasil .= $alfabet[bindec(substr($bit, $i * 5, 5))];
        }

        return $hasil;
    }
}
