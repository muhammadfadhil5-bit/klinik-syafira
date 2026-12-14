<?php

namespace App\Services\Sinkron;

use App\Models\Outlet;
use App\Models\SinkronAntrean;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Server lokal outlet ← pusat. Menarik data master (lihat SkemaSinkron::TARIK) dan menerapkannya:
 *  - baris dicocokkan lewat uuid; instalasi baru yang belum mengenal uuid pusat dicocokkan lewat kunci unik
 *    (kode outlet, username, kode akun, ...) lalu mengadopsi uuid pusat
 *  - perubahan lokal yang belum terkirim ke pusat tidak ditimpa; data lokal yang lebih baru juga tidak
 *  - baris yang induknya belum ada dilewati dan dicatat (tidak menghentikan penarikan)
 * Penghapusan master di pusat tidak diturunkan; nonaktifkan data master alih-alih menghapusnya.
 * Mode pemulihan memakai aturan yang sama untuk seluruh data transaksi milik outlet (SkemaSinkron::pulih).
 */
class PenarikMaster
{
    /** Batas halaman per tabel sekali jalan, agar satu penarikan tidak berjalan tanpa akhir. */
    private const MAKS_HALAMAN = 200;

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> [tabel, kunci kursor, baris] menunggu induknya */
    private array $ditunda = [];

    /**
     * @param  list<string>|null  $tabel
     * @return array{tabel: array<string, array{diterapkan: int, dilewati: int}>, galat: ?string}
     */
    public function tarik(?array $tabel = null, bool $dariAwal = false, bool $pulih = false): array
    {
        if (blank(config('klinik.pusat_url')) || blank(config('klinik.sinkron_token'))) {
            return ['tabel' => [], 'galat' => 'KLINIK_PUSAT_URL / KLINIK_SINKRON_TOKEN belum diisi di .env server lokal.'];
        }
        $hasil = ['tabel' => [], 'galat' => null];
        try {
            foreach ($tabel ?? ($pulih ? SkemaSinkron::pulih() : SkemaSinkron::TARIK) as $t) {
                $hasil['tabel'][$t] = $this->tarikTabel($t, $dariAwal, $pulih);
            }
            $this->terapkanTertunda($hasil);
        } catch (ConnectionException) {
            $hasil['galat'] = 'Pusat tidak terjangkau (cloud / internet bermasalah); data lokal tetap dipakai.';
        } catch (RuntimeException $e) {
            $hasil['galat'] = $e->getMessage();
        } finally {
            $this->ditunda = [];
            Outlet::lupakanAktif();
            Cache::forget('settings');
        }

        return $hasil;
    }

    /**
     * Penarikan rutin: data master, lalu perubahan data transaksi outlet ini yang terjadi di pusat
     * (mis. koreksi oleh admin di cloud) secara bertahap, agar pusat dan server lokal tidak berbeda.
     *
     * @return array{tabel: array<string, array{diterapkan: int, dilewati: int}>, galat: ?string}
     */
    public function mutakhirkan(): array
    {
        $master = $this->tarik();
        if ($master['galat']) {
            return $master;
        }
        $transaksi = $this->tarik(null, false, true);

        return ['tabel' => $master['tabel'] + collect($transaksi['tabel'])->mapWithKeys(fn ($h, $t) => ["pulih:$t" => $h])->all(), 'galat' => $transaksi['galat']];
    }

    /**
     * Baris yang merujuk induk dari tabel yang ditarik belakangan (mis. jurnal → pembayaran) dicoba lagi
     * setelah semua tabel tiba, agar tautannya tidak hilang.
     *
     * @param  array{tabel: array<string, array{diterapkan: int, dilewati: int}>, galat: ?string}  $hasil
     */
    private function terapkanTertunda(array &$hasil): void
    {
        for ($putaran = 0; $putaran < 3 && $this->ditunda; $putaran++) {
            $sisa = [];
            foreach ($this->ditunda as [$tabel, $kunciKursor, $baris]) {
                try {
                    $pivot = [];
                    DB::transaction(function () use ($tabel, $baris, &$pivot): void {
                        $this->terapkan($tabel, $baris, $pivot);
                    });
                    foreach ($pivot as $terapkan) {
                        $terapkan();
                    }
                    $hasil['tabel'][$tabel]['diterapkan']++;
                    $hasil['tabel'][$tabel]['dilewati']--;
                    DB::table('sinkron_kursors')->where('tabel', $kunciKursor)->where('dilewati', '>', 0)
                        ->update(['dilewati' => DB::raw('dilewati - 1'), 'diterapkan' => DB::raw('diterapkan + 1')]);
                } catch (IndukBelumAda) {
                    $sisa[] = [$tabel, $kunciKursor, $baris];
                } catch (RuntimeException|QueryException) {
                    // tetap terhitung dilewati
                }
            }
            if (count($sisa) === count($this->ditunda)) {
                break;
            }
            $this->ditunda = $sisa;
        }
        $this->ditunda = [];
    }

    /** @return array{diterapkan: int, dilewati: int} */
    private function tarikTabel(string $tabel, bool $dariAwal, bool $pulih): array
    {
        $kunciKursor = $pulih ? 'pulih:'.$tabel : $tabel;
        $kursor = DB::table('sinkron_kursors')->where('tabel', $kunciKursor)->first();
        $at = $dariAwal ? null : $kursor?->kursor_at;
        $id = $dariAwal ? 0 : (int) ($kursor?->kursor_id ?? 0);
        $hitung = ['diterapkan' => 0, 'dilewati' => 0];
        $galat = null;
        $pivot = [];

        for ($halaman = 0; $halaman < self::MAKS_HALAMAN; $halaman++) {
            $respons = AntreanSinkron::http(60)->get(AntreanSinkron::url(($pulih ? 'pulih/' : 'tarik/').$tabel), ['setelah_at' => $at, 'setelah_id' => $id]);
            if (! $respons->successful()) {
                throw new RuntimeException("Pusat menolak penarikan $tabel (".$respons->status().'): '.mb_substr((string) ($respons->json('pesan') ?? $respons->body()), 0, 150));
            }
            foreach ((array) $respons->json('data', []) as $baris) {
                try {
                    DB::transaction(function () use ($tabel, $baris, &$pivot): void {
                        $this->terapkan($tabel, $baris, $pivot);
                    });
                    $hitung['diterapkan']++;
                } catch (RuntimeException|QueryException $e) {
                    $hitung['dilewati']++;
                    if ($e instanceof IndukBelumAda) {
                        $this->ditunda[] = [$tabel, $kunciKursor, $baris];
                    }
                    $galat = mb_substr(($baris['uuid'] ?? $baris['key'] ?? '?').': '.($e instanceof QueryException ? ($e->errorInfo[2] ?? $e->getMessage()) : $e->getMessage()), 0, 255);
                }
            }
            $at = $respons->json('kursor.at');
            $id = (int) $respons->json('kursor.id', 0);
            if ($respons->json('habis', true)) {
                break;
            }
        }
        // Pivot diterapkan setelah seluruh halaman tabel tiba (anggotanya bisa ada di halaman berikutnya)
        foreach ($pivot as $terapkan) {
            $terapkan();
        }

        DB::table('sinkron_kursors')->updateOrInsert(['tabel' => $kunciKursor], [
            'kursor_at' => $at, 'kursor_id' => $id, 'diterapkan' => $hitung['diterapkan'], 'dilewati' => $hitung['dilewati'],
            'galat' => $galat, 'ditarik_at' => now(), 'updated_at' => now(), 'created_at' => $kursor?->created_at ?? now(),
        ]);

        return $hitung;
    }

    /**
     * @param  array<string, mixed>  $baris
     * @param  list<callable(): void>  $pivot
     */
    private function terapkan(string $tabel, array $baris, array &$pivot): void
    {
        if ($tabel === 'settings') {
            DB::table('settings')->updateOrInsert(['key' => $baris['key']], ['value' => $baris['value'] ?? null]);

            return;
        }

        $data = ['uuid' => $baris['uuid']] + SkemaSinkron::keId($tabel, $baris);
        $ada = DB::table($tabel)->where('uuid', $baris['uuid'])->lockForUpdate()->first() ?? $this->cocokkanKunciUnik($tabel, $data);

        if ($ada) {
            $belumTerkirim = SinkronAntrean::tertunda()->where('tabel', $tabel)->where('uuid', $ada->uuid)->exists();
            // Waktu ubah sama = salinan yang sudah identik (biasanya kiriman server ini sendiri): tidak perlu ditulis ulang
            $lokalLebihBaru = isset($ada->updated_at, $data['updated_at']) && $ada->updated_at >= $data['updated_at'] && $ada->uuid === $data['uuid'];
            // Log audit tidak pernah diubah (dilindungi trigger)
            if (! $belumTerkirim && ! $lokalLebihBaru && $tabel !== 'audit_logs') {
                DB::table($tabel)->where('id', $ada->id)->update($data);
            }
            $idLokal = $ada->id;
        } else {
            $idLokal = DB::table($tabel)->insertGetId($data);
        }

        if ($tabel === 'users' && isset($baris['_outlet'])) {
            $pivot[] = fn () => $this->gantiPivot('outlet_user', 'user_id', $idLokal, 'outlet_id', 'outlets', $baris['_outlet']);
        }
        if ($tabel === 'tindakans' && isset($baris['_paket_item'])) {
            $pivot[] = fn () => $this->gantiPivot('mcu_paket_items', 'paket_id', $idLokal, 'tindakan_id', 'tindakans', $baris['_paket_item']);
        }
    }

    /**
     * Instalasi baru membuat datanya sendiri (outlet bawaan, bagan akun, admin) dengan uuid berbeda:
     * cocokkan lewat kunci unik agar baris itu mengadopsi uuid pusat, bukan menjadi data ganda.
     *
     * @param  array<string, mixed>  $data
     */
    private function cocokkanKunciUnik(string $tabel, array $data): ?object
    {
        foreach (SkemaSinkron::unik($tabel) as $kolom) {
            $nilai = array_intersect_key($data, array_flip($kolom));
            if (count($nilai) === count($kolom) && ! in_array(null, $nilai, true)) {
                if ($baris = DB::table($tabel)->where($nilai)->lockForUpdate()->first()) {
                    return $baris;
                }
            }
        }
        // Organisasi tidak punya kunci unik; satu instalasi hanya punya satu organisasi
        if ($tabel === 'organisasis' && DB::table('organisasis')->count() === 1) {
            return DB::table('organisasis')->first();
        }

        return null;
    }

    /** @param  list<string>  $uuidAnggota */
    private function gantiPivot(string $pivot, string $kolomPemilik, int $idPemilik, string $kolomAnggota, string $tabelAnggota, array $uuidAnggota): void
    {
        $idAnggota = DB::table($tabelAnggota)->whereIn('uuid', $uuidAnggota)->pluck('id');
        DB::transaction(function () use ($pivot, $kolomPemilik, $idPemilik, $kolomAnggota, $idAnggota) {
            DB::table($pivot)->where($kolomPemilik, $idPemilik)->whereNotIn($kolomAnggota, $idAnggota)->delete();
            foreach ($idAnggota as $id) {
                DB::table($pivot)->insertOrIgnore([$kolomPemilik => $idPemilik, $kolomAnggota => $id]);
            }
        });
    }
}
