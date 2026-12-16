<?php

namespace Database\Seeders;

use App\Models\Dokter;
use App\Models\Kunjungan;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Poli;
use App\Services\Sinkron\AntreanSinkron;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh antrean HARI INI untuk tiap poli di setiap klinik, agar halaman depan tidak kosong saat demo.
 * Jalankan: php artisan db:seed --class=AntreanHariIniSeeder
 *
 * Aman diulang: poli yang sudah diisi hari ini dilewati. Hanya memakai pasien non-BPJS, tidak memanggil
 * layanan SATUSEHAT/BPJS, dan tidak dicatat ke antrean sinkron. Tidak berjalan di server produksi.
 */
class AntreanHariIniSeeder extends Seeder
{
    public const KELUHAN = 'Data contoh antrean';

    private const STATUS = ['diperiksa', 'menunggu', 'menunggu'];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Data contoh tidak diisikan di server produksi.');

            return;
        }

        AntreanSinkron::tanpaCatat(function (): void {
            foreach (Outlet::where('is_active', true)->orderBy('kode')->get()->filter(fn (Outlet $outlet) => $outlet->modul('booking')) as $outlet) {
                Outlet::pakai($outlet);

                try {
                    $this->isiOutlet($outlet);
                } finally {
                    Outlet::lupakanAktif();
                }
            }
        });
    }

    private function isiOutlet(Outlet $outlet): void
    {
        $polis = Poli::rawatJalan()->orderBy('nama')->get();

        foreach ($polis as $poli) {
            $dokter = Dokter::active()->where('poli_id', $poli->id)->first();

            if (Kunjungan::hariIni()->where('poli_id', $poli->id)->where('keluhan', self::KELUHAN)->exists()) {
                continue;
            }

            $pasiens = Pasien::whereHas('penjamin', fn ($query) => $query->where('jenis', '!=', 'bpjs'))
                ->whereNotIn('id', Kunjungan::hariIni()->pluck('pasien_id'))
                ->inRandomOrder()->limit(count(self::STATUS))->get();

            foreach ($pasiens as $urutan => $pasien) {
                DB::transaction(function () use ($pasien, $poli, $dokter, $urutan): void {
                    Kunjungan::daftarkan([
                        'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'dokter_id' => $dokter?->id, 'penjamin_id' => $pasien->penjamin_id,
                        'keluhan' => self::KELUHAN, 'jam_praktek' => $dokter?->jam_praktek,
                    ], today())->update(['status' => self::STATUS[$urutan]]);
                });
            }

            $this->command?->info("{$outlet->nama} - {$poli->nama}: {$pasiens->count()} antrean contoh");
        }
    }
}
