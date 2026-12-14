<?php

namespace App\Services\Sinkron;

use App\Models\Outlet;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Pusat → server lokal outlet. Menyajikan data master per tabel, berhalaman dengan kursor (updated_at, id)
 * sehingga ribuan baris dengan waktu ubah yang sama (mis. ICD-10 hasil impor) tetap terambil semua.
 * Hanya data yang relevan untuk outlet peminta: referensi milik outlet itu, petugasnya, dan master organisasi.
 * Mode pemulihan menyajikan seluruh data transaksi milik outlet (lihat SkemaSinkron::pulih) untuk memulihkan server lokal.
 */
class PenyediaMaster
{
    public const BATAS = 500;

    /** Peran yang boleh membuka semua outlet sehingga akunnya ikut diturunkan ke setiap server lokal. */
    private const PERAN_SEMUA_OUTLET = ['admin', 'auditor'];

    /**
     * @return array{data: list<array<string, mixed>>, kursor: array{at: ?string, id: int}, habis: bool}
     */
    public function halaman(Outlet $outlet, string $tabel, ?string $setelahAt, int $setelahId, int $batas = self::BATAS, bool $pulih = false): array
    {
        if ($tabel === 'settings') {
            $data = DB::table('settings')->get()->map(fn ($r) => (array) $r)->all();

            return ['data' => $data, 'kursor' => ['at' => null, 'id' => 0], 'habis' => true];
        }

        // Kursor memakai waktu ubah; tabel tanpa updated_at memakai created_at, tanpa keduanya cukup urutan id
        $kolom = SkemaSinkron::kolom($tabel);
        $kolomWaktu = isset($kolom['updated_at']) ? 'updated_at' : (isset($kolom['created_at']) ? 'created_at' : null);
        $waktu = DB::raw($kolomWaktu ? "COALESCE($kolomWaktu, '1970-01-01 00:00:00')" : "'1970-01-01 00:00:00'");
        $query = $pulih ? $this->lingkupMilik($outlet, $tabel, DB::table($tabel), 0) : $this->lingkup($outlet, $tabel, DB::table($tabel));
        $baris = $query
            ->when($setelahAt !== null || $setelahId > 0, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where($waktu, '>', $setelahAt ?? '1970-01-01 00:00:00')
                ->orWhere(fn (Builder $s) => $s->where($waktu, '=', $setelahAt ?? '1970-01-01 00:00:00')->where('id', '>', $setelahId))))
            ->orderBy($waktu)->orderBy('id')->limit($batas)->get();

        $terakhir = $baris->last();
        $data = $baris->map(fn ($r) => $this->siapkan($outlet, $tabel, (array) $r))->all();

        return [
            'data' => $data,
            'kursor' => $terakhir ? ['at' => ($kolomWaktu ? $terakhir->{$kolomWaktu} : null) ?? '1970-01-01 00:00:00', 'id' => (int) $terakhir->id] : ['at' => $setelahAt, 'id' => $setelahId],
            'habis' => $baris->count() < $batas,
        ];
    }

    private function lingkup(Outlet $outlet, string $tabel, Builder $q): Builder
    {
        return match (true) {
            $tabel === 'users' => $q->where(fn (Builder $w) => $w->whereIn('role', self::PERAN_SEMUA_OUTLET)
                ->orWhereIn('id', DB::table('outlet_user')->where('outlet_id', $outlet->id)->select('user_id'))),
            $tabel === 'fee_dokter_tindakans' => $q->whereIn('dokter_id', DB::table('dokters')->where('outlet_id', $outlet->id)->select('id')),
            isset(SkemaSinkron::kolom($tabel)['outlet_id']) => $q->where('outlet_id', $outlet->id),
            default => $q,
        };
    }

    /** Batasi ke baris milik outlet: kolom outlet_id, atau induk milik outlet (mis. resep_items → reseps). */
    private function lingkupMilik(Outlet $outlet, string $tabel, Builder $q, int $kedalaman): Builder
    {
        if (isset(SkemaSinkron::kolom($tabel)['outlet_id'])) {
            return $q->where($tabel.'.outlet_id', $outlet->id);
        }
        if ($tabel === 'transfer_stoks') {
            return $q->where(fn (Builder $w) => $w->where('outlet_asal_id', $outlet->id)->orWhere('outlet_tujuan_id', $outlet->id));
        }
        $induk = collect(SkemaSinkron::fk($tabel))
            ->filter(fn ($t) => $t !== $tabel && ! in_array($t, SkemaSinkron::MASTER, true) && SkemaSinkron::punyaJalurOutlet($t, $kedalaman + 1));
        if ($induk->isEmpty()) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where(function (Builder $w) use ($outlet, $induk, $kedalaman) {
            foreach ($induk as $kolom => $tabelInduk) {
                $w->orWhereIn($kolom, $this->lingkupMilik($outlet, $tabelInduk, DB::table($tabelInduk)->select($tabelInduk.'.id'), $kedalaman + 1));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $baris
     * @return array<string, mixed>
     */
    private function siapkan(Outlet $outlet, string $tabel, array $baris): array
    {
        $id = $baris['id'];
        $data = SkemaSinkron::keUuid($tabel, $baris);

        if ($tabel === 'outlets') {
            unset($data['sinkron_token'], $data['sinkron_token_at'], $data['sinkron_kontak_at'], $data['sinkron_tertunda'], $data['sinkron_terima_at']);
            // Kredensial BPJS / SATUSEHAT hanya untuk outlet itu sendiri (terenkripsi APP_KEY yang sama)
            if ($id !== $outlet->id) {
                $data['kredensial'] = null;
            }
        }
        if ($tabel === 'users') {
            unset($data['remember_token']);
            $data['_outlet'] = DB::table('outlet_user')->join('outlets', 'outlets.id', '=', 'outlet_user.outlet_id')
                ->where('outlet_user.user_id', $id)->pluck('outlets.uuid')->all();
        }
        if ($tabel === 'tindakans') {
            $data['_paket_item'] = DB::table('mcu_paket_items')->join('tindakans', 'tindakans.id', '=', 'mcu_paket_items.tindakan_id')
                ->where('mcu_paket_items.paket_id', $id)->pluck('tindakans.uuid')->all();
        }

        return $data;
    }
}
