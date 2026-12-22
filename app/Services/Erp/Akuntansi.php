<?php

namespace App\Services\Erp;

use App\Models\Akun;
use App\Models\Aset;
use App\Models\Jurnal;
use App\Models\ObatMutasi;
use App\Models\Outlet;
use App\Models\PelunasanPiutang;
use App\Models\Pembayaran;
use App\Models\PembayaranHutang;
use App\Models\Pembelian;
use App\Models\Penggajian;
use App\Models\PenjualanBebas;
use App\Models\RanapDeposit;
use App\Models\RawatInap;
use App\Models\ReturPembelian;
use App\Models\TransferStok;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jurnal otomatis (double-entry) dari transaksi operasional klinik.
 * Setiap transaksi menghasilkan satu jurnal seimbang; modul klinis tidak perlu tahu akuntansi.
 */
class Akuntansi
{
    /**
     * @param  array<int, array{0:string|int,1:float,2:float,3?:string}>  $baris  [akun (kode_sistem / id), debit, kredit, keterangan]
     */
    public static function catat(Carbon|string $tanggal, string $keterangan, string $sumber, array $baris, ?Model $referensi = null): ?Jurnal
    {
        $baris = array_values(array_filter(array_map(fn ($b) => [$b[0], round((float) $b[1], 2), round((float) $b[2], 2), $b[3] ?? null], $baris),
            fn ($b) => $b[1] > 0 || $b[2] > 0));
        if (! $baris) {
            return null;
        }

        $debit = round(array_sum(array_column($baris, 1)), 2);
        $kredit = round(array_sum(array_column($baris, 2)), 2);
        if (abs($debit - $kredit) > 0.009) {
            throw ValidationException::withMessages(['jurnal' => 'Jurnal tidak seimbang (debit '.number_format($debit, 2).' ≠ kredit '.number_format($kredit, 2).').']);
        }

        return DB::transaction(function () use ($tanggal, $keterangan, $sumber, $baris, $referensi) {
            $tanggal = Carbon::parse($tanggal);
            $outlet = Outlet::aktif();
            $awal = $outlet->awalan('JU').$tanggal->format('ymd');
            $seq = (int) Jurnal::semuaOutlet()->where('no_jurnal', 'like', $awal.'%')->lockForUpdate()
                ->max(DB::raw('CAST(SUBSTRING(no_jurnal, '.(strlen($awal) + 1).') AS UNSIGNED)')) + 1;

            $j = Jurnal::create([
                'no_jurnal' => $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT), 'tanggal' => $tanggal->toDateString(),
                'keterangan' => mb_substr($keterangan, 0, 250), 'sumber' => $sumber, 'user_id' => auth()->id(),
                'referensi_type' => $referensi?->getMorphClass(), 'referensi_id' => $referensi?->getKey(),
            ]);
            foreach ($baris as [$akun, $d, $k, $ket]) {
                $j->details()->create(['akun_id' => is_int($akun) ? $akun : Akun::sistem($akun), 'debit' => $d, 'kredit' => $k, 'keterangan' => $ket]);
            }

            return $j;
        });
    }

    public static function akunKas(string $metode): string
    {
        return in_array($metode, ['tunai', 'kas'], true) ? 'kas' : 'bank';
    }

    /**
     * Susun baris debit/kredit jurnal pembayaran kasir.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array{0:string|int,1:float,2:float,3?:string|null}>
     */
    private static function barisPembayaranKasir(array $data): array
    {
        $ditanggung = (float) ($data['ditanggung_penjamin'] ?? 0);
        $total = (float) ($data['total'] ?? 0);
        $diskon = (float) ($data['diskon'] ?? 0);
        $konsul = (float) ($data['biaya_konsul'] ?? 0);
        $tindakan = (float) ($data['biaya_tindakan'] ?? 0);
        $obat = (float) ($data['biaya_obat'] ?? 0);
        $admin = (float) ($data['biaya_admin'] ?? 0);
        $metode = (string) ($data['metode'] ?? 'tunai');
        $tunai = $total - $ditanggung;

        return [
            [self::akunKas($metode === 'penjamin' ? 'tunai' : $metode), $tunai, 0, Pembayaran::METODE[$metode] ?? $metode],
            ['piutang', $ditanggung, 0, 'Ditanggung penjamin'],
            ['diskon', $diskon, 0],
            ['pend_konsul', 0, $konsul],
            ['pend_tindakan', 0, $tindakan],
            ['pend_obat', 0, $obat],
            ['pend_admin', 0, $admin],
            // Data lama/impor tanpa rincian biaya: sisa diakui sebagai pendapatan konsultasi agar jurnal tetap seimbang
            ['pend_konsul', 0, max(0, $total + $diskon - $konsul - $tindakan - $obat - $admin), 'Selisih rincian'],
        ];
    }

    /** Kasir: pendapatan diakui; bagian penjamin menjadi piutang. */
    public static function pembayaranKasir(Pembayaran $p): ?Jurnal
    {
        return self::catat($p->created_at ?? now(), "Penerimaan kasir {$p->no_invoice}", 'kasir', self::barisPembayaranKasir($p->toArray()), $p);
    }

    /**
     * Revisi pembayaran kasir: balik jurnal sebelumnya lalu catat jurnal baru agar neraca tetap seimbang.
     *
     * @param  array<string, mixed>  $sebelum
     */
    public static function revisiPembayaranKasir(array $sebelum, Pembayaran $sesudah, string $alasan): void
    {
        $kunci = ['biaya_konsul', 'biaya_tindakan', 'biaya_obat', 'biaya_admin', 'diskon', 'total', 'ditanggung_penjamin', 'metode'];
        $berubah = false;
        foreach ($kunci as $k) {
            if ((string) ($sebelum[$k] ?? '') !== (string) ($sesudah->{$k} ?? '')) {
                $berubah = true;
                break;
            }
        }
        if (! $berubah) {
            return;
        }

        $balik = array_map(
            fn (array $b): array => [$b[0], $b[2], $b[1], $b[3] ?? null],
            self::barisPembayaranKasir($sebelum)
        );
        $ket = $alasan !== '' ? " ({$alasan})" : '';
        self::catat(now(), "Pembalik revisi kasir {$sesudah->no_invoice}{$ket}", 'kasir', $balik, $sesudah);
        self::catat(now(), "Revisi penerimaan kasir {$sesudah->no_invoice}{$ket}", 'kasir', self::barisPembayaranKasir($sesudah->toArray()), $sesudah);
    }

    /** Mutasi stok: obat keluar untuk resep = HPP; stok awal = modal; koreksi/manual = selisih persediaan. */
    public static function mutasiStok(ObatMutasi $m): ?Jurnal
    {
        if (in_array($m->jenis, ['pembelian', 'retur_beli', 'transfer'], true)) {
            return null; // dijurnal khusus oleh penerimaan PO, retur pembelian, atau transfer antar-outlet
        }
        $nilai = round(abs($m->qty) * (float) $m->obat->harga_beli, 2);
        $lawan = match (true) {
            (bool) preg_match('/^(RSP|RI|POS)-/', (string) $m->referensi) => 'hpp', // keluar = HPP (resep, rawat inap, penjualan bebas), retur ke stok = pembalik HPP
            $m->qty > 0 && $m->keterangan === 'Stok awal' => 'modal',
            default => 'selisih_persediaan',
        };
        $ket = "{$m->obat->nama} ".($m->qty > 0 ? '+' : '')."{$m->qty} {$m->obat->satuan}";

        return self::catat($m->created_at ?? now(), ($lawan === 'hpp' ? 'HPP ' : 'Mutasi persediaan ').$ket, 'persediaan', $m->qty > 0
            ? [['persediaan', $nilai, 0], [$lawan, 0, $nilai]]
            : [[$lawan, $nilai, 0], ['persediaan', 0, $nilai]], $m);
    }

    /** Retur pembelian ke supplier: mengurangi hutang usaha, persediaan, dan PPN masukan. */
    public static function returPembelian(ReturPembelian $r): ?Jurnal
    {
        return self::catat($r->tanggal, "Retur pembelian {$r->no_retur} — {$r->supplier->nama}", 'pembelian', [
            ['hutang_usaha', (float) $r->total, 0, $r->pembelian?->no_po],
            ['persediaan', 0, (float) $r->subtotal],
            ['ppn_masukan', 0, (float) $r->ppn],
        ], $r);
    }

    /**
     * Transfer stok keluar antar-outlet: persediaan (HPP pengirim) berpindah ke akun transit senilai harga transfer.
     * Pesanan ke apotek bermarkup: selisih harga transfer dan HPP menjadi pendapatan antar-outlet apotek.
     */
    public static function transferKeluar(TransferStok $t, float $nilai): ?Jurnal
    {
        $hpp = $t->loadMissing('items')->totalHppAsal();

        return self::catat($t->tanggal, "Transfer keluar {$t->no_transfer} ke Outlet {$t->outletTujuan->kode}", 'persediaan', [
            ['transfer_persediaan', $nilai, 0, $t->outletTujuan->nama],
            ['persediaan', 0, $hpp],
            ['pend_antar_outlet', 0, round($nilai - $hpp, 2), 'Markup apotek'],
        ], $t);
    }

    /** Transfer stok masuk di outlet tujuan: persediaan bertambah dari akun transit antar-outlet. */
    public static function transferMasuk(TransferStok $t, float $nilai): ?Jurnal
    {
        return self::catat($t->diterima_at ?? today(), "Transfer masuk {$t->no_transfer} dari Outlet {$t->outletAsal->kode}", 'persediaan', [
            ['persediaan', $nilai, 0],
            ['transfer_persediaan', 0, $nilai, $t->outletAsal->nama],
        ], $t);
    }

    /** Pembatalan transfer stok sebelum diterima di outlet tujuan (membalik jurnal transfer keluar). */
    public static function batalTransfer(TransferStok $t, float $nilai): ?Jurnal
    {
        $hpp = $t->loadMissing('items')->totalHppAsal();

        return self::catat(today(), "Batal transfer {$t->no_transfer}", 'persediaan', [
            ['persediaan', $hpp, 0],
            ['pend_antar_outlet', round($nilai - $hpp, 2), 0, 'Markup apotek'],
            ['transfer_persediaan', 0, $nilai],
        ], $t);
    }

    /** Penjualan bebas apotek (POS): kas/bank bertambah, pendapatan obat diakui. HPP dijurnal dari mutasi stok. */
    public static function penjualanBebas(PenjualanBebas $p): ?Jurnal
    {
        return self::catat($p->tanggal, "Penjualan bebas {$p->no_nota}".($p->pembeli_nama ? " — {$p->pembeli_nama}" : ''), 'kasir', [
            [self::akunKas($p->metode), (float) $p->total, 0, PenjualanBebas::METODE[$p->metode] ?? $p->metode],
            ['diskon', (float) $p->diskon, 0],
            ['pend_obat', 0, (float) $p->subtotal],
        ], $p);
    }

    /** Pembatalan penjualan bebas: membalik jurnal penjualan. Pengembalian stok dijurnal dari mutasi stok. */
    public static function batalPenjualanBebas(PenjualanBebas $p): ?Jurnal
    {
        return self::catat(now(), "Batal penjualan bebas {$p->no_nota}".($p->alasan_batal ? " ({$p->alasan_batal})" : ''), 'kasir', [
            ['pend_obat', (float) $p->subtotal, 0],
            [self::akunKas($p->metode), 0, (float) $p->total],
            ['diskon', 0, (float) $p->diskon],
        ], $p);
    }

    public static function penerimaanBarang(Pembelian $po): ?Jurnal
    {
        $dpp = (float) $po->subtotal - (float) $po->diskon;

        return self::catat($po->tanggal_terima ?? today(), "Penerimaan barang {$po->no_po} — {$po->supplier->nama}", 'pembelian', [
            ['persediaan', $dpp, 0], ['ppn_masukan', (float) $po->ppn, 0], ['hutang_usaha', 0, (float) $po->total, $po->no_faktur],
        ], $po);
    }

    public static function bayarHutang(PembayaranHutang $b): ?Jurnal
    {
        return self::catat($b->tanggal, "Pembayaran hutang {$b->pembelian->no_po} — {$b->pembelian->supplier->nama}", 'hutang', [
            ['hutang_usaha', (float) $b->jumlah, 0], [self::akunKas($b->akun), 0, (float) $b->jumlah],
        ], $b);
    }

    public static function pelunasanPiutang(PelunasanPiutang $p): ?Jurnal
    {
        return self::catat($p->tanggal, "Pelunasan klaim {$p->penjamin->nama}".($p->no_bukti ? " ({$p->no_bukti})" : ''), 'piutang', [
            [self::akunKas($p->akun), (float) $p->jumlah, 0], ['selisih_klaim', (float) $p->selisih, 0],
            ['piutang', 0, (float) $p->jumlah + (float) $p->selisih],
        ], $p);
    }

    public static function penggajian(Penggajian $g): ?Jurnal
    {
        $i = $g->items;

        return self::catat($g->tanggal_bayar ?? today(), "Penggajian {$g->periodeLabel()}", 'gaji', [
            ['beban_gaji', $i->sum(fn ($x) => (float) $x->gaji_pokok + (float) $x->tunjangan), 0],
            ['beban_jasa_medis', (float) $i->sum('jasa_medis'), 0],
            ['hutang_bpjs', 0, (float) $i->sum('potongan_bpjs')],
            ['hutang_pph21', 0, (float) $i->sum('pph21')],
            [self::akunKas($g->akun), 0, (float) $i->sum('netto')],
        ], $g);
    }

    /** Deposit rawat inap = uang muka (kewajiban) sampai pelunasan. */
    public static function depositRanap(RanapDeposit $d, RawatInap $ri): ?Jurnal
    {
        return self::catat($d->tanggal, "Deposit rawat inap {$ri->no_ranap} — {$ri->pasien->nama}", 'kasir', [
            [self::akunKas($d->metode), (float) $d->jumlah, 0], ['uang_muka', 0, (float) $d->jumlah],
        ], $d);
    }

    /** Pelunasan rawat inap: pendapatan per jenis; dibayar dari deposit, kas/bank, dan/atau piutang penjamin. */
    public static function pelunasanRanap(RawatInap $ri, array $perJenis): ?Jurnal
    {
        $dibayar = (float) $ri->dibayar;

        return self::catat($ri->lunas_at ?? now(), "Pelunasan rawat inap {$ri->no_invoice} — {$ri->pasien->nama}", 'kasir', [
            ['uang_muka', (float) $ri->deposit_dipakai, 0, 'Deposit dipakai'],
            [self::akunKas($ri->metode ?: 'tunai'), max(0, $dibayar), max(0, -$dibayar), $dibayar < 0 ? 'Kelebihan deposit dikembalikan' : null],
            ['piutang', (float) $ri->ditanggung_penjamin, 0, 'Ditanggung penjamin'],
            ['diskon', (float) $ri->diskon, 0],
            ['pend_kamar', 0, $perJenis['kamar'] ?? 0],
            ['pend_visite', 0, $perJenis['visite'] ?? 0],
            ['pend_tindakan', 0, $perJenis['tindakan'] ?? 0],
            ['pend_obat', 0, $perJenis['obat'] ?? 0],
            ['pend_admin', 0, $perJenis['lain'] ?? 0],
        ], $ri);
    }

    public static function perolehanAset(Aset $a): ?Jurnal
    {
        $lawan = ['bank' => 'bank', 'kas' => 'kas', 'modal' => 'modal', 'hutang' => 'hutang_usaha'][$a->sumber_dana] ?? 'bank';

        return self::catat($a->tgl_perolehan, "Perolehan aset {$a->kode} — {$a->nama}", 'aset', [
            ['aset_tetap', (float) $a->harga_perolehan, 0], [$lawan, 0, (float) $a->harga_perolehan],
        ], $a);
    }

    /** Penyusutan garis lurus semua aset aktif untuk satu periode (Y-m). Idempoten per aset & periode. */
    public static function susutkan(string $periode): array
    {
        $akhir = Carbon::createFromFormat('Y-m-d', $periode.'-01')->endOfMonth();
        $hasil = ['jumlah' => 0, 'nilai' => 0.0];
        DB::transaction(function () use ($periode, $akhir, &$hasil) {
            foreach (Aset::where('is_active', true)->whereDate('tgl_perolehan', '<=', $akhir)->with('penyusutans')->get() as $a) {
                if ($a->penyusutans->contains('periode', $periode)) {
                    continue;
                }
                $sisa = (float) $a->harga_perolehan - (float) $a->nilai_residu - $a->akumulasi();
                $nilai = min($a->susutPerBulan(), max(0, $sisa));
                if ($nilai <= 0) {
                    continue;
                }
                $j = self::catat($akhir, "Penyusutan {$a->nama} periode $periode", 'aset', [['beban_susut', $nilai, 0], ['akum_susut', 0, $nilai]], $a);
                $a->penyusutans()->create(['periode' => $periode, 'nilai' => $nilai, 'jurnal_id' => $j?->id]);
                $hasil['jumlah']++;
                $hasil['nilai'] += $nilai;
            }
        });

        return $hasil;
    }
}
