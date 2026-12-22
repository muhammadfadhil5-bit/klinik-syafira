<?php

namespace App\Services\Sinkron;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Peta skema untuk sinkronisasi: kolom, foreign key, kolom polimorfik, dan kunci unik setiap tabel.
 * ID lokal berbeda antar-server, jadi setiap foreign key dikirim sebagai uuid baris induknya
 * lalu diterjemahkan kembali ke ID server penerima.
 */
class SkemaSinkron
{
    /** Data master dikelola pusat (diturunkan ke outlet lewat penarikan master), tidak diterima dari server outlet. */
    public const MASTER = ['users', 'outlets', 'organisasis', 'akuns', 'penjamins', 'kelompok_tarifs', 'tarif_khusus', 'icd10s', 'vaksins',
        'tindakans', 'penunjang_parameters', 'fee_dokter_tindakans', 'suppliers', 'sinkron_antreans'];

    /**
     * Urutan penarikan pusat → outlet (induk lebih dulu). Selain MASTER, ikut data referensi milik outlet
     * yang biasanya disiapkan admin di pusat (poli, ruang, bed, dokter + jadwal khususnya, obat), serta setelan umum.
     */
    public const TARIK = ['organisasis', 'outlets', 'users', 'akuns', 'kelompok_tarifs', 'penjamins', 'icd10s', 'vaksins', 'tindakans',
        'penunjang_parameters', 'suppliers', 'polis', 'ruangs', 'beds', 'dokters', 'jadwal_khusus_dokters', 'obats', 'tarif_khusus', 'fee_dokter_tindakans', 'settings'];

    /** Kolom polimorfik: [tabel => [kolom id => kolom tipe (nama kelas model)]]. */
    public const MORPH = ['audit_logs' => ['objek_id' => 'objek_tipe'], 'jurnals' => ['referensi_id' => 'referensi_type'],
        'tarif_khusus' => ['item_id' => 'item_type']];

    /** Relasi yang tidak dibuat sebagai foreign key di basis data. */
    private const FK_TAMBAHAN = ['audit_logs' => ['outlet_id' => 'outlets', 'user_id' => 'users']];

    /** @var array<string, array<string, bool>>|null [tabel => [kolom => boleh null]] */
    private static ?array $kolom = null;

    /** @var array<string, array<string, string>>|null [tabel => [kolom => tabel induk]] */
    private static ?array $fk = null;

    /** @var array<string, list<list<string>>>|null [tabel => daftar kunci unik selain id & uuid] */
    private static ?array $unik = null;

    public static function disinkronkan(string $tabel): bool
    {
        return ! in_array($tabel, self::MASTER, true) && isset(self::kolom($tabel)['uuid']);
    }

    /** @return array<string, bool> */
    public static function kolom(string $tabel): array
    {
        self::muat();

        return self::$kolom[$tabel] ?? [];
    }

    /** @return array<string, string> */
    public static function fk(string $tabel): array
    {
        self::muat();

        return (self::$fk[$tabel] ?? []) + (self::FK_TAMBAHAN[$tabel] ?? []);
    }

    /** @return list<list<string>> */
    public static function unik(string $tabel): array
    {
        self::muat();

        return self::$unik[$tabel] ?? [];
    }

    public static function punyaUuid(string $tabel): bool
    {
        return isset(self::kolom($tabel)['uuid']);
    }

    /** Tabel dari nama kelas model pada kolom tipe polimorfik. */
    public static function tabelMorph(?string $tipe): ?string
    {
        return $tipe && class_exists($tipe) && is_subclass_of($tipe, Model::class) ? (new $tipe)->getTable() : null;
    }

    /**
     * Baris dengan ID lokal → siap kirim: kolom id dibuang, foreign key & kolom polimorfik diganti uuid induknya.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function keUuid(string $tabel, array $data): array
    {
        unset($data['id']);
        foreach (self::fk($tabel) as $kolom => $induk) {
            if (isset($data[$kolom])) {
                $data[$kolom] = self::punyaUuid($induk) ? DB::table($induk)->where('id', $data[$kolom])->value('uuid') : null;
            }
        }
        // Rujukan polimorfik ke tabel tanpa ID global (mis. notifikasi lokal) tidak dapat diterjemahkan: dikosongkan
        foreach (self::MORPH[$tabel] ?? [] as $kolomId => $kolomTipe) {
            if (isset($data[$kolomId])) {
                $induk = self::tabelMorph($data[$kolomTipe] ?? null);
                $data[$kolomId] = $induk && self::punyaUuid($induk) ? DB::table($induk)->where('id', $data[$kolomId])->value('uuid') : null;
            }
        }

        return $data;
    }

    /**
     * Baris kiriman (uuid induk) → ID server ini. Kolom yang tidak dikenal dibuang.
     * Induk yang belum ada membuat baris ditunda (IndukBelumAda) bila kolomnya wajib atau induknya data sinkron
     * (mis. jurnal → pembayaran), agar tautan tidak hilang. Induk master yang tidak dikenal (mis. petugas lokal) dikosongkan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function keId(string $tabel, array $data): array
    {
        $kolom = self::kolom($tabel);
        $data = array_intersect_key($data, $kolom);
        unset($data['id']);
        foreach (self::fk($tabel) as $k => $induk) {
            if (! isset($data[$k])) {
                continue;
            }
            $id = DB::table($induk)->where('uuid', $data[$k])->value('id');
            if ($id === null && (! ($kolom[$k] ?? false) || self::disinkronkan($induk))) {
                throw new IndukBelumAda("Data induk $induk ($k) belum ada; dicoba lagi setelah induknya tiba.");
            }
            $data[$k] = $id;
        }
        foreach (self::MORPH[$tabel] ?? [] as $kolomId => $kolomTipe) {
            if (! isset($data[$kolomId])) {
                continue;
            }
            $induk = self::tabelMorph($data[$kolomTipe] ?? null);
            $id = $induk && self::punyaUuid($induk) ? DB::table($induk)->where('uuid', $data[$kolomId])->value('id') : null;
            if ($id === null && (! ($kolom[$kolomId] ?? false) || ($induk && self::disinkronkan($induk)))) {
                throw new IndukBelumAda("Data induk $induk ($kolomId) belum ada; dicoba lagi setelah induknya tiba.");
            }
            $data[$kolomId] = $id;
        }

        return $data;
    }

    /**
     * Tabel data milik outlet untuk pemulihan server lokal dari pusat: tabel sinkron (bukan master, bukan yang sudah
     * ikut TARIK) yang kepemilikan outletnya dapat ditelusuri. Diurutkan induk lebih dulu.
     *
     * @return list<string>
     */
    public static function pulih(): array
    {
        self::muat();
        $tabel = collect(array_keys(self::$kolom))
            ->filter(fn ($t) => self::disinkronkan($t) && ! in_array($t, self::TARIK, true) && self::punyaJalurOutlet($t))
            ->sort()->values()->all();

        // Urutan topologis (Kahn) atas foreign key antar-tabel pemulihan; sisa siklus ditaruh di akhir
        $urut = [];
        $sisa = $tabel;
        while ($sisa) {
            $siap = array_values(array_filter($sisa, fn ($t) => ! array_diff(
                array_intersect(array_diff(array_values(self::fk($t)), [$t]), $tabel), $urut)));
            if (! $siap) {
                array_push($urut, ...$sisa);
                break;
            }
            array_push($urut, ...$siap);
            $sisa = array_values(array_diff($sisa, $siap));
        }

        return $urut;
    }

    /** Apakah outlet pemilik baris tabel ini dapat ditentukan (kolom outlet_id, atau lewat induk hingga 3 tingkat). */
    public static function punyaJalurOutlet(string $tabel, int $kedalaman = 0): bool
    {
        if (isset(self::kolom($tabel)['outlet_id']) || $tabel === 'transfer_stoks') {
            return true;
        }
        if ($kedalaman >= 3) {
            return false;
        }
        foreach (self::fk($tabel) as $induk) {
            if ($induk !== $tabel && ! in_array($induk, self::MASTER, true) && self::punyaJalurOutlet($induk, $kedalaman + 1)) {
                return true;
            }
        }

        return false;
    }

    /** Kosongkan peta (setelah migrasi). */
    public static function lupakan(): void
    {
        self::$kolom = self::$fk = self::$unik = null;
    }

    private static function muat(): void
    {
        if (self::$kolom !== null) {
            return;
        }
        $db = DB::getDatabaseName();
        self::$kolom = [];
        foreach (DB::select('SELECT TABLE_NAME t, COLUMN_NAME c, IS_NULLABLE n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?', [$db]) as $r) {
            self::$kolom[$r->t][$r->c] = $r->n === 'YES';
        }
        self::$fk = [];
        foreach (DB::select('SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME r FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$db]) as $r) {
            self::$fk[$r->t][$r->c] = $r->r;
        }
        self::$unik = [];
        foreach (DB::select("SELECT TABLE_NAME t, INDEX_NAME i, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) c FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = ? AND NON_UNIQUE = 0 AND INDEX_NAME <> 'PRIMARY' GROUP BY TABLE_NAME, INDEX_NAME", [$db]) as $r) {
            if ($r->c !== 'uuid') {
                self::$unik[$r->t][] = explode(',', $r->c);
            }
        }
    }
}
