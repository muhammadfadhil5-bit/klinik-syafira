<?php

use App\Models\SinkronAntrean;
use App\Services\Booking;
use App\Services\Sinkron\PenarikMaster;
use App\Services\Sinkron\PengirimSinkron;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('kunjungan:booking-kedaluwarsa', function () {
    $this->info('Booking dibatalkan: '.Booking::batalkanKedaluwarsa());
})->purpose('Batalkan booking pendaftaran yang tidak check-in sampai tanggal kunjungan berakhir');

Schedule::command('kunjungan:booking-kedaluwarsa')->dailyAt('00:10');

Artisan::command('klinik:sinkron {--batch=20 : Jumlah batch maksimal sekali jalan}', function (PengirimSinkron $pengirim) {
    if (config('klinik.peran') !== 'outlet') {
        $this->warn('Server ini berperan pusat; pengiriman sinkron hanya dijalankan di server lokal outlet (KLINIK_PERAN=outlet).');

        return;
    }
    for ($i = 0; $i < (int) $this->option('batch'); $i++) {
        $hasil = $pengirim->kirimBatch();
        if ($hasil['dikirim'] === 0 && $hasil['gagal'] === 0) {
            break;
        }
        $this->line("Dikirim {$hasil['dikirim']}, diterima {$hasil['diterima']}, gagal {$hasil['gagal']}".($hasil['galat'] ? " — {$hasil['galat']}" : ''));
        if ($hasil['galat'] || $hasil['diterima'] === 0) {
            break; // pusat tidak terjangkau / semua ditolak: coba lagi pada jadwal berikutnya
        }
    }
    $this->info('Antrean tertunda: '.SinkronAntrean::tertunda()->count());
})->purpose('Kirim antrean sinkron server lokal outlet ke pusat (hibrid cloud)');

Schedule::command('klinik:sinkron')->everyMinute()->withoutOverlapping()->when(fn () => config('klinik.peran') === 'outlet');

Artisan::command('klinik:tarik-master {--awal : Tarik ulang semua data master dari awal} {--tabel=* : Hanya tabel tertentu}', function (PenarikMaster $penarik) {
    if (config('klinik.peran') !== 'outlet') {
        $this->warn('Server ini berperan pusat; penarikan master hanya dijalankan di server lokal outlet (KLINIK_PERAN=outlet).');

        return;
    }
    $hasil = $this->option('tabel') || $this->option('awal')
        ? $penarik->tarik($this->option('tabel') ?: null, (bool) $this->option('awal'))
        : $penarik->mutakhirkan();
    foreach ($hasil['tabel'] as $tabel => $h) {
        if ($h['diterapkan'] || $h['dilewati']) {
            $this->line("$tabel: {$h['diterapkan']} diterapkan".($h['dilewati'] ? ", {$h['dilewati']} dilewati" : ''));
        }
    }
    $hasil['galat'] ? $this->error($hasil['galat']) : $this->info('Data master mutakhir.');
})->purpose('Tarik data master (user, tarif, tindakan, obat, setelan outlet, ...) dan perubahan data outlet ini di pusat ke server lokal');

Artisan::command('klinik:pulihkan {--force : Jalankan tanpa konfirmasi}', function (PenarikMaster $penarik) {
    if (config('klinik.peran') !== 'outlet') {
        $this->warn('Pemulihan hanya dijalankan di server lokal outlet (KLINIK_PERAN=outlet).');

        return 1;
    }
    $this->info('Pemulihan server lokal outlet '.config('klinik.outlet_kode').' dari pusat: data master lalu seluruh data transaksi outlet.');
    $this->line('Data lokal yang belum terkirim ke pusat tidak ditimpa. Proses dapat diulang dengan aman bila terputus.');
    if (! $this->option('force') && ! $this->confirm('Lanjutkan pemulihan?', true)) {
        return 1;
    }

    $total = ['diterapkan' => 0, 'dilewati' => 0];
    foreach ([false => 'Data master', true => 'Data transaksi outlet'] as $pulih => $judul) {
        $this->newLine();
        $this->info($judul);
        $hasil = $penarik->tarik(null, true, (bool) $pulih);
        foreach ($hasil['tabel'] as $tabel => $h) {
            $total['diterapkan'] += $h['diterapkan'];
            $total['dilewati'] += $h['dilewati'];
            if ($h['diterapkan'] || $h['dilewati']) {
                $this->line("  $tabel: {$h['diterapkan']}".($h['dilewati'] ? " ({$h['dilewati']} dilewati)" : ''));
            }
        }
        if ($hasil['galat']) {
            $this->error($hasil['galat']);

            return 1;
        }
    }
    $this->newLine();
    $this->info("Pemulihan selesai: {$total['diterapkan']} baris diterapkan".($total['dilewati'] ? ", {$total['dilewati']} dilewati (lihat Status Sinkron)" : '').'.');

    return 0;
})->purpose('Pulihkan server lokal outlet hibrid dari pusat (server baru / rusak): data master + seluruh data transaksi outlet');

Schedule::command('klinik:tarik-master')->everyFiveMinutes()->withoutOverlapping()->when(fn () => config('klinik.peran') === 'outlet');
