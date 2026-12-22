<?php

namespace App\Console\Commands;

use App\Models\Wilayah;
use Illuminate\Console\Command;

/**
 * Impor master wilayah Kemendagri dari file CSV dua kolom: kode, nama (mis. 32.15.01.2001, Nama Kelurahan).
 * Tingkat ditentukan dari banyaknya titik pada kode: 0 provinsi, 1 kabupaten/kota, 2 kecamatan, 3 kelurahan/desa.
 * Aman dijalankan ulang: baris yang sudah ada diperbarui, tidak digandakan.
 */
class WilayahImpor extends Command
{
    protected $signature = 'wilayah:impor {file : Path file CSV (kode,nama)}';

    protected $description = 'Impor master wilayah Kemendagri untuk dropdown Kelurahan/Desa di Kepesertaan';

    private const TINGKAT = ['provinsi', 'kabupaten', 'kecamatan', 'kelurahan'];

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file) || ! is_readable($file)) {
            $this->error("File tidak ditemukan: {$file}");

            return self::FAILURE;
        }

        $baris = [];
        $dilewati = 0;
        $h = fopen($file, 'r');
        while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
            $kode = trim((string) ($r[0] ?? ''), " \t\n\r\0\x0B\xEF\xBB\xBF");
            $nama = trim((string) ($r[1] ?? ''));
            if (! preg_match('/^\d{2}(\.\d{2}){0,2}(\.\d{4})?$/', $kode) || $nama === '') {
                $dilewati++;

                continue;
            }
            $bagian = explode('.', $kode);
            $tingkat = self::TINGKAT[count($bagian) - 1] ?? null;
            if ($tingkat === null) {
                $dilewati++;

                continue;
            }
            $baris[] = ['kode' => $kode, 'nama' => mb_substr($nama, 0, 150), 'tingkat' => $tingkat,
                'induk_kode' => count($bagian) > 1 ? implode('.', array_slice($bagian, 0, -1)) : null,
                'created_at' => now(), 'updated_at' => now()];
            if (count($baris) >= 1000) {
                $this->simpan($baris);
                $baris = [];
            }
        }
        fclose($h);
        $this->simpan($baris);

        $this->info('Wilayah terimpor: '.Wilayah::count().". Baris dilewati: {$dilewati}.");

        return self::SUCCESS;
    }

    /** @param list<array<string, mixed>> $baris */
    private function simpan(array $baris): void
    {
        if ($baris) {
            Wilayah::upsert($baris, ['kode'], ['nama', 'tingkat', 'induk_kode', 'updated_at']);
        }
    }
}
