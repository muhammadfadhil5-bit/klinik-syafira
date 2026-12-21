<?php

namespace App\Services;

use App\Models\Pasien;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Riwayat pasien dari database aplikasi lama. Hanya membaca. */
class ArsipLama
{
    private const KUNJUNGAN = ['Jalan' => 'rawat_jalan', 'Inap' => 'rawat_inap', 'Lab' => 'rawat_lab', 'Nebu' => 'rawat_nebu'];

    /** Jenis rincian => [tabel pemakaian, kolom kode, tabel master, kolom nama, kolom jumlah] */
    private const RINCIAN = [
        'diagnosa' => ['penggunaan_diagnosa', 'kd_diagnosa', 'diagnosa', 'nama_diagnosa', null],
        'obat' => ['penggunaan_obat', 'kd_obat', 'obat', 'nama_obat', 'jml_obat'],
        'tindakan' => ['penggunaan_tindakan', 'kd_tindakan', 'tindakan', 'nama_tindakan', 'jml_tindakan'],
        'lab' => ['penggunaan_lab', 'kd_lab', 'lab', 'nama_lab', 'jml_lab'],
        'elektro' => ['penggunaan_elektro', 'kd_elektro', 'elektro', 'nama_elektro', 'jml_elektro'],
    ];

    /** @return Collection|null kunjungan lama (terbaru dulu), null bila arsip tidak tersedia */
    public function riwayat(Pasien $pasien): ?Collection
    {
        if (! config('database.connections.arsip.database')) {
            return null;
        }
        try {
            $arsip = DB::connection('arsip');

            return collect($this->nomorLama($pasien))->flatMap(fn (string $rm) => $this->susun($arsip, $rm))
                ->sortByDesc('tanggal')->values();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return array<int, string> pasien hasil penggabungan punya lebih dari satu nomor lama */
    private function nomorLama(Pasien $pasien): array
    {
        return array_values(array_unique(explode(',', $pasien->no_rm_lama)));
    }

    /** Nomor RM lama yang dipakai lebih dari satu pasien: riwayatnya tidak bisa dipisahkan. */
    public function nomorGanda(Pasien $pasien): bool
    {
        foreach ($this->nomorLama($pasien) as $rm) {
            if (DB::table('pasiens')->where('id', '!=', $pasien->id)->whereRaw('FIND_IN_SET(?, no_rm_lama)', [$rm])->exists()) {
                return true;
            }
        }

        return false;
    }

    private function susun(ConnectionInterface $db, string $rm): Collection
    {
        $kunci = fn (string $ket, $no, $tgl) => ucfirst(strtolower($ket)).'|'.$no.'|'.$tgl;
        $kunjungan = [];
        $baru = fn (string $jenis, $tgl, $dokter = null) => ['jenis' => $jenis, 'tanggal' => (string) $tgl, 'dokter' => $dokter,
            'rincian' => array_fill_keys(array_keys(self::RINCIAN), [])];

        foreach (self::KUNJUNGAN as $jenis => $tabel) {
            foreach ($db->table($tabel)->where('no_medrec', $rm)->get() as $r) {
                $no = $r->{'no_daftar_'.strtolower($jenis)};
                $kunjungan[$kunci($jenis, $no, $r->tgl_masuk)] = $baru($jenis, $r->tgl_masuk, $r->no_dokter);
            }
        }

        foreach (self::RINCIAN as $nama => [$tabel, $kode, $master, $kolomNama, $jumlah]) {
            $baris = $db->table($tabel)->where('no_medrec', $rm)->get();
            $daftar = $db->table($master)->whereIn($kode, $baris->pluck($kode)->unique()->values())->pluck($kolomNama, $kode);
            foreach ($baris as $r) {
                $ket = ucfirst(strtolower(trim($r->ket)));
                $ket = in_array($ket, ['Pulang', 'Jaga'], true) ? 'Inap' : ($ket ?: 'Jalan');
                $k = $kunci($ket, $r->no_daftar, $r->tgl_masuk);
                $kunjungan[$k] ??= $baru($ket, $r->tgl_masuk, $r->no_dokter ?? null);
                $kunjungan[$k]['rincian'][$nama][] = ['kode' => $r->$kode, 'nama' => $daftar[$r->$kode] ?? null,
                    'jumlah' => $jumlah ? $r->$jumlah : null];
            }
        }

        $dokter = $db->table('dokter')->pluck('nama_dokter', 'no_dokter');

        return collect($kunjungan)->map(fn ($k) => ['dokter' => $dokter[$k['dokter']] ?? 'Tidak diketahui'] + $k)
            ->sortByDesc('tanggal')->values();
    }
}
