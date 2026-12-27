<?php

use App\Http\Controllers;
use Illuminate\Support\Facades\Route;

// Halaman publik klinik (staf yang sudah masuk diarahkan ke dashboard). Antrean publik hanya memuat nomor, ruang, dan warna poli.
Route::get('/', [Controllers\LandingController::class, 'beranda'])->middleware('throttle:60,1')->name('landing');
Route::get('landing/antrean/{outlet:kode}', [Controllers\LandingController::class, 'antrean'])->middleware('throttle:120,1')->name('landing.antrean');

// Logo outlet: publik (dipakai di halaman login & layar antrean), dicari dengan ULID outlet
Route::get('/outlet-logo/{outlet:uuid}', [Controllers\OutletController::class, 'logo'])->name('outlet.logo');
// Logo organisasi: publik (halaman login & tampilan server pusat)
Route::get('/organisasi-logo', [Controllers\OrganisasiController::class, 'logo'])->name('organisasi.logo');

// Booking online pasien: pilih cabang dulu, lalu formulir per outlet.
Route::get('booking', [Controllers\BookingOnlineController::class, 'pilih'])->middleware('throttle:60,1')->name('booking.pilih');

// Booking online pasien per outlet: /booking/{kode-outlet}
Route::prefix('booking/{outlet:kode}')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [Controllers\BookingOnlineController::class, 'form'])->name('booking.form');
    Route::get('/dokter', [Controllers\BookingOnlineController::class, 'dokter'])->name('booking.dokter');
    Route::post('/', [Controllers\BookingOnlineController::class, 'store'])->middleware('throttle:booking-kirim')->name('booking.store');
    Route::get('/tiket/{kode}', [Controllers\BookingOnlineController::class, 'tiket'])->name('booking.tiket');
    Route::get('/cek', [Controllers\BookingOnlineController::class, 'cekForm'])->name('booking.cek.form');
    Route::post('/cek', [Controllers\BookingOnlineController::class, 'cek'])->middleware('throttle:booking-kirim')->name('booking.cek');
    Route::post('/batal', [Controllers\BookingOnlineController::class, 'batal'])->middleware('throttle:booking-kirim')->name('booking.batal');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [Controllers\AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [Controllers\AuthController::class, 'login'])->middleware('throttle:10,1,login');
    // Alamat login per cabang yang lama (/login/b) tetap bisa dibuka
    Route::redirect('/login/{kode}', '/login')->where('kode', '[A-Za-z0-9]{1,10}');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [Controllers\AuthController::class, 'logout'])->name('logout');
    Route::get('/profil', [Controllers\AuthController::class, 'profil'])->name('profil');
    Route::post('/outlet-aktif', [Controllers\OutletController::class, 'pilih'])->name('outlet.pilih');
    Route::put('/profil', [Controllers\AuthController::class, 'updateProfil']);

    Route::get('/dashboard', Controllers\DashboardController::class)->name('dashboard');
    Route::get('notifikasi', [Controllers\NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::post('notifikasi/baca', [Controllers\NotifikasiController::class, 'baca'])->name('notifikasi.baca');
    Route::get('notifikasi/{notifikasi}', [Controllers\NotifikasiController::class, 'buka'])->name('notifikasi.buka');

    // Lookup JSON (autocomplete)
    Route::prefix('lookup')->name('lookup.')->group(function () {
        Route::get('alergi', [Controllers\LookupController::class, 'alergi'])->middleware(['role:pendaftaran,perawat,bidan,dokter,fisioterapis', 'throttle:60,1'])->name('alergi');
        Route::get('riwayat', [Controllers\LookupController::class, 'riwayat'])->middleware(['role:pendaftaran,perawat,bidan,dokter,fisioterapis', 'throttle:60,1'])->name('riwayat');
        Route::get('pasien', [Controllers\LookupController::class, 'pasien'])->middleware('role:pendaftaran,perawat,bidan,dokter,fisioterapis')->name('pasien');
        Route::get('wilayah', [Controllers\LookupController::class, 'wilayah'])->middleware(['role:pendaftaran,perawat,bidan,dokter,fisioterapis', 'throttle:60,1'])->name('wilayah');
        Route::post('ihs', [Controllers\LookupController::class, 'ihs'])->middleware(['role:pendaftaran,perawat,bidan,dokter,fisioterapis', 'throttle:20,1'])->name('ihs');
        Route::get('icd10', [Controllers\LookupController::class, 'icd10'])->name('icd10');
        Route::get('obat', [Controllers\LookupController::class, 'obat'])->name('obat');
        Route::get('tindakan', [Controllers\LookupController::class, 'tindakan'])->name('tindakan');
        Route::get('dokter', [Controllers\LookupController::class, 'dokter'])->name('dokter');
    });

    // Bridging BPJS (PCare)
    Route::middleware('role:pendaftaran,perawat,dokter,kasir')->group(function () {
        Route::get('bpjs/peserta', [Controllers\BpjsController::class, 'cekPeserta'])->name('bpjs.peserta')->middleware('throttle:30,1');
        Route::get('bpjs', [Controllers\BpjsController::class, 'index'])->name('bpjs.index');
        Route::post('bpjs/kunjungan/{kunjungan}/sinkron', [Controllers\BpjsController::class, 'sinkron'])->name('bpjs.sinkron');
        Route::get('bpjs/antrean-online', [Controllers\BpjsController::class, 'antreanOnline'])->name('bpjs.antrean');
        Route::post('bpjs/kunjungan/{kunjungan}/antrean', [Controllers\BpjsController::class, 'kirimAntrean'])->name('bpjs.kirim-antrean');
        Route::post('bpjs/sinkron-semua', [Controllers\BpjsController::class, 'sinkronSemua'])->name('bpjs.sinkron-semua');
    });
    // SATUSEHAT
    Route::middleware('role:perawat,dokter')->group(function () {
        Route::get('satusehat', [Controllers\SatuSehatController::class, 'index'])->name('satusehat.index');
        Route::post('satusehat/kunjungan/{kunjungan}', [Controllers\SatuSehatController::class, 'kirim'])->name('satusehat.kirim');
        Route::post('satusehat/kirim-semua', [Controllers\SatuSehatController::class, 'kirimSemua'])->name('satusehat.kirim-semua');
    });
    // SATUSEHAT Rekam Medis Elektronik (SSRME / RME Nasional): consent pasien, bypass darurat, buka SHLink
    Route::middleware('role:perawat,bidan,dokter')->group(function () {
        Route::get('pasien/{pasien}/rme-nasional', [Controllers\SsrmeController::class, 'index'])->name('ssrme.index');
        Route::post('pasien/{pasien}/rme-nasional/consent', [Controllers\SsrmeController::class, 'consent'])->middleware('throttle:20,1')->name('ssrme.consent');
        Route::post('pasien/{pasien}/rme-nasional/darurat', [Controllers\SsrmeController::class, 'darurat'])->middleware('throttle:20,1')->name('ssrme.darurat');
        Route::post('rme-nasional/{akses}/buka', [Controllers\SsrmeController::class, 'buka'])->middleware('throttle:30,1')->name('ssrme.buka');
    });
    Route::post('satusehat/pasien/{pasien}', [Controllers\SatuSehatController::class, 'cekPasien'])
        ->middleware(['role:pendaftaran,perawat,dokter', 'throttle:30,1'])->name('satusehat.pasien');
    Route::middleware('role:admin')->group(function () {
        Route::get('satusehat/log/{log}', [Controllers\SatuSehatController::class, 'log'])->name('satusehat.log');
        Route::get('satusehat/referensi', [Controllers\SatuSehatController::class, 'referensi'])->name('satusehat.referensi');
        Route::put('satusehat/referensi', [Controllers\SatuSehatController::class, 'simpanReferensi']);
        Route::post('satusehat/referensi/sinkron', [Controllers\SatuSehatController::class, 'sinkronReferensi'])->name('satusehat.referensi.sinkron');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('bpjs/log/{log}', [Controllers\BpjsController::class, 'log'])->name('bpjs.log');
        Route::get('bpjs/riwayat/{pasien}', [Controllers\BpjsController::class, 'riwayat'])->middleware('throttle:20,1')->name('bpjs.riwayat');
        Route::get('bpjs/referensi', [Controllers\BpjsController::class, 'referensi'])->name('bpjs.referensi');
        Route::put('bpjs/referensi', [Controllers\BpjsController::class, 'simpanReferensi']);
    });

    // Pasien & pendaftaran
    Route::middleware('role:pendaftaran,perawat,bidan,dokter,fisioterapis')->group(function () {
        Route::get('pasien/mirip', [Controllers\PasienController::class, 'mirip'])->name('pasien.mirip');
        Route::resource('pasien', Controllers\PasienController::class)->except('destroy');
        Route::get('pasien/{pasien}/kartu', [Controllers\PasienController::class, 'kartu'])->name('pasien.kartu');
        Route::get('pasien/{pasien}/dokumen/{jenis}', [Controllers\PasienController::class, 'dokumen'])->where('jenis', 'ktp|kis|kk|foto')->name('pasien.dokumen');
        Route::post('pasien/{pasien}/alergi', [Controllers\PasienController::class, 'tambahAlergi'])->name('pasien.alergi.store');
        Route::delete('pasien/{pasien}/alergi/{alergi}', [Controllers\PasienController::class, 'hapusAlergi'])->name('pasien.alergi.destroy');
    });
    Route::middleware('role:pendaftaran')->group(function () {
        Route::get('pendaftaran', [Controllers\PendaftaranController::class, 'index'])->name('pendaftaran.index');
        Route::post('pendaftaran', [Controllers\PendaftaranController::class, 'store'])->name('pendaftaran.store');
        Route::post('pendaftaran/panggil', [Controllers\PendaftaranController::class, 'panggilBerikutnya'])->name('pendaftaran.panggil');
        Route::post('pendaftaran/panggil-ulang', [Controllers\PendaftaranController::class, 'panggilUlang'])->name('pendaftaran.panggil-ulang');
        Route::patch('pendaftaran/{kunjungan}/batal', [Controllers\PendaftaranController::class, 'batal'])->name('pendaftaran.batal');
        Route::post('pendaftaran/{kunjungan}/checkin', [Controllers\PendaftaranController::class, 'checkin'])->name('pendaftaran.checkin');
        Route::get('pendaftaran/{kunjungan}/tiket', [Controllers\PendaftaranController::class, 'tiket'])->name('pendaftaran.tiket');
        Route::get('jadwal-dokter', [Controllers\JadwalDokterController::class, 'index'])->name('jadwal-dokter.index');
        Route::post('jadwal-dokter', [Controllers\JadwalDokterController::class, 'store'])->name('jadwal-dokter.store');
        Route::delete('jadwal-dokter/{jadwal}', [Controllers\JadwalDokterController::class, 'destroy'])->name('jadwal-dokter.destroy');
    });

    // Antrean
    Route::middleware('role:pendaftaran,perawat,dokter')->group(function () {
        Route::get('antrean', [Controllers\AntreanController::class, 'index'])->name('antrean.index');
        Route::post('antrean/{poli}/panggil', [Controllers\AntreanController::class, 'panggilBerikutnya'])->name('antrean.berikutnya');
        Route::post('antrean/kunjungan/{kunjungan}/panggil', [Controllers\AntreanController::class, 'panggil'])->name('antrean.panggil');
    });
    Route::get('antrean/layar', [Controllers\AntreanController::class, 'layar'])->name('antrean.layar');
    Route::get('antrean/layar/data', [Controllers\AntreanController::class, 'layarData'])->name('antrean.layar.data');

    // Pemeriksaan / rekam medis
    Route::middleware('role:perawat,bidan,dokter')->group(function () {
        Route::get('bpjs/ref-rujukan/{jenis}', [Controllers\BpjsController::class, 'refRujukan'])->name('bpjs.ref-rujukan');
        Route::get('bpjs/faskes-rujukan/{kunjungan}', [Controllers\BpjsController::class, 'faskesRujukan'])->name('bpjs.faskes-rujukan');
        Route::get('pemeriksaan', [Controllers\PemeriksaanController::class, 'index'])->name('pemeriksaan.index');
        Route::get('pemeriksaan/{kunjungan}', [Controllers\PemeriksaanController::class, 'edit'])->name('pemeriksaan.edit');
        Route::put('pemeriksaan/{kunjungan}', [Controllers\PemeriksaanController::class, 'update'])->name('pemeriksaan.update');
    });
    // Rekam medis elektronik — hanya tenaga klinis (admin lolos semua)
    Route::middleware('role:perawat,bidan,dokter,fisioterapis')->group(function () {
        Route::get('rekam-medis', [Controllers\RekamMedisController::class, 'index'])->name('rekam-medis.index');
        Route::get('rekam-medis/pasien/{pasien}', [Controllers\RekamMedisController::class, 'pasien'])->name('rekam-medis.pasien');
        Route::get('rekam-medis/pasien/{pasien}/resume', [Controllers\RekamMedisController::class, 'resume'])->name('rekam-medis.resume');
        Route::get('rekam-medis/{kunjungan}', [Controllers\RekamMedisController::class, 'show'])->name('rekam-medis.show');
    });
    Route::post('rekam-medis/{kunjungan}/addendum', [Controllers\RekamMedisController::class, 'addendum'])
        ->middleware('role:dokter')->name('rekam-medis.addendum');

    Route::middleware('role:perawat,bidan,dokter,pendaftaran')->group(function () {
        Route::get('rujukan', [Controllers\RujukanController::class, 'index'])->name('rujukan.index');
    });
    Route::get('rujukan/{rujukan}/cetak', [Controllers\RujukanController::class, 'cetak'])
        ->middleware('role:perawat,bidan,dokter,pendaftaran,kasir')->name('rujukan.cetak');

    // Farmasi
    Route::middleware(['role:apoteker', 'layanan:farmasi'])->group(function () {
        Route::get('farmasi', [Controllers\FarmasiController::class, 'index'])->name('farmasi.index');
        Route::get('farmasi/{resep}', [Controllers\FarmasiController::class, 'show'])->name('farmasi.show');
        Route::put('farmasi/{resep}/revisi', [Controllers\FarmasiController::class, 'revisi'])->middleware('medis')->name('farmasi.revisi');
        Route::patch('farmasi/{resep}/siapkan', [Controllers\FarmasiController::class, 'siapkan'])->middleware('medis')->name('farmasi.siapkan');
        Route::patch('farmasi/{resep}/serahkan', [Controllers\FarmasiController::class, 'serahkan'])->middleware('medis')->name('farmasi.serahkan');
        Route::get('farmasi/{resep}/etiket', [Controllers\FarmasiController::class, 'etiket'])->name('farmasi.etiket');
    });
    // Kasir apotek (POS): penjualan bebas ke pembeli umum
    Route::middleware(['role:kasir,apoteker', 'layanan:pos'])->prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [Controllers\PosController::class, 'index'])->name('index');
        Route::post('/', [Controllers\PosController::class, 'store'])->name('store');
        Route::get('riwayat', [Controllers\PosController::class, 'riwayat'])->name('riwayat');
        Route::get('{penjualan}/struk', [Controllers\PosController::class, 'struk'])->whereNumber('penjualan')->name('struk');
        Route::post('{penjualan}/batal', [Controllers\PosController::class, 'batal'])->whereNumber('penjualan')->name('batal');
    });
    // Master obat & mutasi stok: apoteker + inventory/gudang
    Route::middleware('role:apoteker,inventory')->group(function () {
        Route::resource('obat', Controllers\ObatController::class)->except(['show', 'destroy']);
        Route::get('obat/{obat}/kartu-stok', [Controllers\ObatController::class, 'kartuStok'])->name('obat.kartu-stok');
        Route::post('obat/{obat}/mutasi', [Controllers\ObatController::class, 'mutasi'])->name('obat.mutasi');
    });

    // IGD 24 jam: pendaftaran cepat, triase, papan pasien, mulai penanganan & disposisi
    Route::middleware(['role:pendaftaran,perawat,dokter', 'layanan:igd'])->prefix('igd')->name('igd.')->group(function () {
        Route::get('/', [Controllers\IgdController::class, 'index'])->name('index');
        Route::get('daftar', [Controllers\IgdController::class, 'create'])->name('create');
        Route::post('daftar', [Controllers\IgdController::class, 'store'])->name('store');
        Route::middleware('role:perawat,dokter')->group(function () {
            Route::get('{kunjungan}/triase', [Controllers\IgdController::class, 'triase'])->name('triase');
            Route::put('{kunjungan}/triase', [Controllers\IgdController::class, 'simpanTriase'])->middleware('medis')->name('triase.simpan');
            Route::post('{kunjungan}/tangani', [Controllers\IgdController::class, 'tangani'])->middleware('medis')->name('tangani');
            Route::patch('{kunjungan}/disposisi', [Controllers\IgdController::class, 'disposisi'])->middleware('medis')->name('disposisi');
        });
    });

    // Persalinan (ruang bersalin / VK): pendaftaran ibu bersalin, partograf, kala I–IV, bayi lahir & disposisi
    Route::middleware('layanan:persalinan')->prefix('persalinan')->name('persalinan.')->group(function () {
        Route::middleware('role:pendaftaran,bidan,perawat,dokter')->group(function () {
            Route::get('/', [Controllers\PersalinanController::class, 'index'])->name('index');
            Route::get('daftar', [Controllers\PersalinanController::class, 'create'])->name('create');
            Route::post('daftar', [Controllers\PersalinanController::class, 'store'])->name('store');
        });
        Route::get('{persalinan}/cetak', [Controllers\PersalinanController::class, 'cetak'])
            ->middleware('role:pendaftaran,bidan,perawat,dokter,kasir')->name('cetak');
        Route::middleware('role:bidan,perawat,dokter')->group(function () {
            Route::get('{persalinan}', [Controllers\PersalinanController::class, 'show'])->name('show');
            Route::put('{persalinan}/obstetri', [Controllers\PersalinanController::class, 'obstetri'])->middleware('medis')->name('obstetri');
            Route::post('{persalinan}/observasi', [Controllers\PersalinanController::class, 'observasi'])->middleware('medis')->name('observasi');
            Route::delete('{persalinan}/observasi/{observasi}', [Controllers\PersalinanController::class, 'hapusObservasi'])->middleware('medis')->name('observasi.hapus');
            Route::post('{persalinan}/kala', [Controllers\PersalinanController::class, 'kala'])->middleware('medis')->name('kala');
            Route::post('{persalinan}/bayi', [Controllers\PersalinanController::class, 'bayi'])->middleware('medis')->name('bayi');
            Route::post('{persalinan}/selesai', [Controllers\PersalinanController::class, 'selesai'])->middleware('medis')->name('selesai');
        });
    });

    // Fisioterapi: program terapi per pasien, sesi (langsung ke kasir), evaluasi & cetak
    Route::middleware('layanan:fisioterapi')->prefix('fisioterapi')->name('fisioterapi.')->group(function () {
        Route::middleware('role:fisioterapis,dokter,perawat')->group(function () {
            Route::get('/', [Controllers\FisioterapiController::class, 'index'])->name('index');
            Route::get('program/baru', [Controllers\FisioterapiController::class, 'create'])->name('create');
            Route::post('program', [Controllers\FisioterapiController::class, 'store'])->name('store');
            Route::get('program/{program}', [Controllers\FisioterapiController::class, 'show'])->name('show');
            Route::get('program/{program}/ubah', [Controllers\FisioterapiController::class, 'edit'])->name('edit');
            Route::put('program/{program}', [Controllers\FisioterapiController::class, 'update'])->name('update');
            Route::post('program/{program}/selesai', [Controllers\FisioterapiController::class, 'selesai'])->name('selesai');
        });
        Route::middleware('role:fisioterapis')->group(function () {
            Route::post('program/{program}/sesi', [Controllers\FisioterapiController::class, 'sesi'])->name('sesi');
            Route::delete('program/{program}/sesi/{sesi}', [Controllers\FisioterapiController::class, 'batalSesi'])->name('sesi.batal');
        });
        Route::get('program/{program}/cetak', [Controllers\FisioterapiController::class, 'cetak'])
            ->middleware('role:fisioterapis,dokter,perawat,kasir')->name('cetak');
    });

    // Medical check-up: pendaftaran peserta (perorangan/rombongan), lembar pemeriksaan, kesimpulan dokter, surat hasil & rekap perusahaan
    Route::middleware('layanan:mcu')->prefix('mcu')->name('mcu.')->group(function () {
        Route::middleware('role:pendaftaran,perawat,dokter')->group(function () {
            Route::get('/', [Controllers\McuController::class, 'index'])->name('index');
            Route::get('rekap', [Controllers\McuController::class, 'rekap'])->name('rekap');
        });
        Route::middleware('role:pendaftaran')->group(function () {
            Route::get('daftar', [Controllers\McuController::class, 'create'])->name('create');
            Route::post('daftar', [Controllers\McuController::class, 'store'])->name('store');
        });
        Route::middleware('role:dokter')->group(function () {
            Route::get('paket', [Controllers\McuController::class, 'paket'])->name('paket');
            Route::post('paket', [Controllers\McuController::class, 'simpanPaket'])->name('paket.store');
            Route::put('paket/{paket}', [Controllers\McuController::class, 'simpanPaket'])->name('paket.update');
            Route::post('{mcu}/validasi', [Controllers\McuController::class, 'validasi'])->name('validasi');
        });
        Route::middleware('role:perawat,dokter')->group(function () {
            Route::get('{mcu}', [Controllers\McuController::class, 'show'])->name('show');
            Route::put('{mcu}', [Controllers\McuController::class, 'simpan'])->name('simpan');
        });
        Route::post('{mcu}/tagih', [Controllers\McuController::class, 'tagih'])->middleware('role:pendaftaran,perawat,dokter')->name('tagih');
        Route::get('{mcu}/cetak', [Controllers\McuController::class, 'cetak'])->middleware('role:pendaftaran,perawat,dokter,kasir')->name('cetak');
    });

    // Ambulans: armada, penugasan (panggilan → berangkat → tiba → selesai), waktu tanggap & tagihan
    Route::middleware(['layanan:ambulans', 'role:pendaftaran,perawat,dokter'])->prefix('ambulans')->name('ambulans.')->group(function () {
        Route::get('/', [Controllers\AmbulansController::class, 'index'])->name('index');
        Route::get('panggil', [Controllers\AmbulansController::class, 'create'])->name('create');
        Route::post('panggil', [Controllers\AmbulansController::class, 'store'])->name('store');
        Route::get('tugas/{tugas}', [Controllers\AmbulansController::class, 'show'])->name('show');
        Route::post('tugas/{tugas}/status', [Controllers\AmbulansController::class, 'status'])->name('status');
        Route::post('tugas/{tugas}/selesai', [Controllers\AmbulansController::class, 'selesai'])->name('selesai');
        Route::post('tugas/{tugas}/batal', [Controllers\AmbulansController::class, 'batal'])->name('batal');
        Route::get('tugas/{tugas}/cetak', [Controllers\AmbulansController::class, 'cetak'])->name('cetak');
        Route::patch('armada/{ambulans}', [Controllers\AmbulansController::class, 'armada'])->name('armada');
    });

    // Laboratorium & radiologi: worklist, input hasil, validasi & cetak (layanan lab/radiologi harus aktif di outlet)
    Route::prefix('penunjang/{jenis}')->whereIn('jenis', ['lab', 'rad'])->middleware('layanan:penunjang')->name('penunjang.')->group(function () {
        Route::middleware('role:perawat,dokter,analis,radiografer')->group(function () {
            Route::get('/', [Controllers\PenunjangController::class, 'index'])->name('index');
            Route::get('{order}', [Controllers\PenunjangController::class, 'show'])->name('show');
            Route::patch('{order}/proses', [Controllers\PenunjangController::class, 'proses'])->name('proses');
            Route::put('{order}/hasil', [Controllers\PenunjangController::class, 'hasil'])->name('hasil');
            Route::patch('{order}/batal', [Controllers\PenunjangController::class, 'batal'])->name('batal');
            Route::get('{order}/lampiran/{item}', [Controllers\PenunjangController::class, 'lampiran'])->name('lampiran');
        });
        Route::get('{order}/cetak', [Controllers\PenunjangController::class, 'cetak'])
            ->middleware('role:perawat,dokter,analis,radiografer,kasir,pendaftaran')->name('cetak');
    });

    // Kasir
    Route::middleware('role:kasir')->group(function () {
        Route::get('kasir', [Controllers\KasirController::class, 'index'])->name('kasir.index');
        Route::get('kasir/invoice/{pembayaran}', [Controllers\KasirController::class, 'invoice'])->name('kasir.invoice');
        Route::get('kasir/pembayaran/{pembayaran}/revisi', [Controllers\KasirController::class, 'editPembayaran'])->name('kasir.revisi');
        Route::put('kasir/pembayaran/{pembayaran}/revisi', [Controllers\KasirController::class, 'updatePembayaran'])->name('kasir.revisi.update');
        Route::get('kasir/{kunjungan}', [Controllers\KasirController::class, 'show'])->name('kasir.show');
        Route::put('kasir/{kunjungan}/revisi', [Controllers\KasirController::class, 'revisiTagihan'])->name('kasir.revisi-tagihan');
        Route::post('kasir/{kunjungan}', [Controllers\KasirController::class, 'store'])->name('kasir.store');
        Route::post('kasir/{kunjungan}/ganti-obat/{item}', [Controllers\KasirController::class, 'gantiObat'])->name('kasir.ganti-obat');
    });

    // Laporan
    Route::middleware('role:kasir,dokter,manajer,keuangan')->prefix('laporan')->name('laporan.')->group(function () {
        Route::get('kunjungan', [Controllers\LaporanController::class, 'kunjungan'])->name('kunjungan');
        Route::get('pendapatan', [Controllers\LaporanController::class, 'pendapatan'])->name('pendapatan');
        Route::get('penyakit', [Controllers\LaporanController::class, 'penyakit'])->name('penyakit');
        Route::get('obat', [Controllers\LaporanController::class, 'obat'])->name('obat');
        Route::get('{jenis}/csv', [Controllers\LaporanController::class, 'csv'])->name('csv');
    });

    // Rawat inap (aktif bila profil outlet menyediakan rawat inap)
    Route::prefix('rawat-inap')->name('rawat-inap.')->group(function () {
        Route::middleware('role:pendaftaran,perawat,bidan,dokter,kasir,apoteker')->group(function () {
            Route::get('/', [Controllers\RawatInapController::class, 'index'])->name('index');
            Route::get('{rawatInap}', [Controllers\RawatInapController::class, 'show'])->whereNumber('rawatInap')->name('show');
        });
        Route::middleware('role:pendaftaran,perawat,bidan,dokter')->group(function () {
            Route::get('admisi', [Controllers\RawatInapController::class, 'create'])->name('create');
            Route::post('/', [Controllers\RawatInapController::class, 'store'])->name('store');
            Route::post('{rawatInap}/batal', [Controllers\RawatInapController::class, 'batal'])->name('batal');
            Route::post('{rawatInap}/pindah', [Controllers\RawatInapController::class, 'pindah'])->name('pindah');
            Route::patch('bed/{bed}', [Controllers\RawatInapController::class, 'statusBed'])->name('bed');
        });
        Route::middleware('role:perawat,bidan,dokter')->group(function () {
            Route::post('{rawatInap}/cppt', [Controllers\RawatInapController::class, 'cppt'])->middleware('medis')->name('cppt');
            Route::get('{rawatInap}/resume', [Controllers\RawatInapController::class, 'cetakResume'])->name('resume');
            Route::post('{rawatInap}/satusehat', [Controllers\RawatInapController::class, 'kirimSatuSehat'])->middleware('throttle:30,1')->name('satusehat');
        });
        Route::middleware('role:perawat,bidan,dokter,apoteker,kasir')->group(function () {
            Route::post('{rawatInap}/order', [Controllers\RawatInapController::class, 'order'])->name('order');
            Route::put('{rawatInap}/order/{tagihan}', [Controllers\RawatInapController::class, 'ubahOrder'])->name('order.update');
            Route::delete('{rawatInap}/order/{tagihan}', [Controllers\RawatInapController::class, 'hapusOrder'])->name('order.hapus');
        });
        Route::post('{rawatInap}/cppt/{cppt}/verifikasi', [Controllers\RawatInapController::class, 'verifikasiCppt'])->middleware('role:dokter')->middleware('medis')->name('cppt.verifikasi');
        Route::post('{rawatInap}/pulang', [Controllers\RawatInapController::class, 'pulang'])->middleware('role:dokter')->middleware('medis')->name('pulang');
        Route::middleware('role:kasir')->group(function () {
            Route::post('{rawatInap}/deposit', [Controllers\RawatInapController::class, 'deposit'])->name('deposit');
            Route::post('{rawatInap}/lunasi', [Controllers\RawatInapController::class, 'lunasi'])->name('lunasi');
            Route::get('{rawatInap}/invoice', [Controllers\RawatInapController::class, 'invoice'])->name('invoice');
        });
        Route::middleware('role:admin_outlet')->group(function () {
            Route::get('ruang', [Controllers\RawatInapController::class, 'ruang'])->name('ruang');
            Route::post('ruang', [Controllers\RawatInapController::class, 'simpanRuang'])->name('ruang.store');
            Route::put('ruang/{ruang}', [Controllers\RawatInapController::class, 'simpanRuang'])->name('ruang.update');
        });
    });

    // ERP klinik — keuangan, pembelian & hutang, piutang, SDM, aset
    Route::prefix('erp')->name('erp.')->group(function () {
        Route::get('/', Controllers\Erp\DashboardErpController::class)->middleware('role:manajer,keuangan')->name('dashboard');

        Route::middleware('role:keuangan,manajer')->group(function () {
            Route::get('keuangan/jurnal', [Controllers\Erp\KeuanganController::class, 'jurnal'])->name('keuangan.jurnal');
            Route::get('keuangan/buku-besar', [Controllers\Erp\KeuanganController::class, 'bukuBesar'])->name('keuangan.buku-besar');
            Route::get('keuangan/laba-rugi', [Controllers\Erp\KeuanganController::class, 'labaRugi'])->name('keuangan.laba-rugi');
            Route::get('keuangan/neraca', [Controllers\Erp\KeuanganController::class, 'neraca'])->name('keuangan.neraca');
            Route::get('keuangan/arus-kas', [Controllers\Erp\KeuanganController::class, 'arusKas'])->name('keuangan.arus-kas');
            Route::get('piutang', [Controllers\Erp\PiutangController::class, 'index'])->name('piutang.index');
            Route::get('piutang/{penjamin}', [Controllers\Erp\PiutangController::class, 'show'])->name('piutang.show');
            Route::get('aset', [Controllers\Erp\AsetController::class, 'index'])->name('aset.index');
            Route::get('sdm/jasa-medis', [Controllers\Erp\SdmController::class, 'jasaMedisIndex'])->name('sdm.jasa-medis');
        });
        Route::get('hutang', [Controllers\Erp\PembelianController::class, 'hutang'])
            ->middleware('role:keuangan,manajer,purchasing')->name('hutang');
        Route::middleware('role:keuangan')->group(function () {
            Route::post('keuangan/jurnal', [Controllers\Erp\KeuanganController::class, 'simpanJurnal']);
            Route::post('piutang/{penjamin}/lunasi', [Controllers\Erp\PiutangController::class, 'lunasi'])->name('piutang.lunasi');
            Route::post('pembelian/{pembelian}/bayar', [Controllers\Erp\PembelianController::class, 'bayar'])->name('pembelian.bayar');
            Route::post('aset', [Controllers\Erp\AsetController::class, 'store'])->name('aset.store');
            Route::put('aset/{aset}', [Controllers\Erp\AsetController::class, 'update'])->name('aset.update');
            Route::post('aset/penyusutan', [Controllers\Erp\AsetController::class, 'susutkan'])->name('aset.susutkan');

            Route::get('sdm/pegawai', [Controllers\Erp\SdmController::class, 'pegawai'])->name('sdm.pegawai');
            Route::get('sdm/pegawai/baru', [Controllers\Erp\SdmController::class, 'formPegawai'])->name('sdm.pegawai.create');
            Route::post('sdm/pegawai', [Controllers\Erp\SdmController::class, 'simpanPegawai'])->name('sdm.pegawai.store');
            Route::get('sdm/pegawai/{pegawai}', [Controllers\Erp\SdmController::class, 'formPegawai'])->name('sdm.pegawai.edit');
            Route::put('sdm/pegawai/{pegawai}', [Controllers\Erp\SdmController::class, 'simpanPegawai'])->name('sdm.pegawai.update');
            Route::get('sdm/penggajian', [Controllers\Erp\SdmController::class, 'penggajian'])->name('sdm.penggajian');
            Route::post('sdm/penggajian', [Controllers\Erp\SdmController::class, 'hitungGaji'])->name('sdm.penggajian.hitung');
            Route::get('sdm/penggajian/{penggajian}', [Controllers\Erp\SdmController::class, 'showGaji'])->name('sdm.penggajian.show');
            Route::put('sdm/penggajian/{penggajian}', [Controllers\Erp\SdmController::class, 'koreksiGaji'])->name('sdm.penggajian.koreksi');
            Route::post('sdm/penggajian/{penggajian}/bayar', [Controllers\Erp\SdmController::class, 'bayarGaji'])->name('sdm.penggajian.bayar');
            Route::delete('sdm/penggajian/{penggajian}', [Controllers\Erp\SdmController::class, 'hapusGaji'])->name('sdm.penggajian.hapus');
        });

        // Inventory & Gudang: ringkasan stok, stok opname massal, transfer antar-outlet
        Route::prefix('inventory')->name('inventory.')->group(function () {
            Route::middleware('role:inventory,purchasing,apoteker,keuangan,manajer')->group(function () {
                Route::get('/', [Controllers\Erp\InventoryController::class, 'index'])->name('index');
                Route::get('opname', [Controllers\Erp\InventoryController::class, 'opnameIndex'])->name('opname.index');
                Route::get('opname/{opname}', [Controllers\Erp\InventoryController::class, 'opnameShow'])->whereNumber('opname')->name('opname.show');
                Route::get('transfer', [Controllers\Erp\InventoryController::class, 'transferIndex'])->name('transfer.index');
                Route::get('transfer/{transfer}', [Controllers\Erp\InventoryController::class, 'transferShow'])->whereNumber('transfer')->name('transfer.show');
            });
            Route::middleware('role:inventory,apoteker')->group(function () {
                Route::get('opname/baru', [Controllers\Erp\InventoryController::class, 'opnameCreate'])->name('opname.create');
                Route::post('opname', [Controllers\Erp\InventoryController::class, 'opnameStore'])->name('opname.store');
                Route::get('transfer/baru', [Controllers\Erp\InventoryController::class, 'transferCreate'])->name('transfer.create');
                Route::post('transfer', [Controllers\Erp\InventoryController::class, 'transferStore'])->name('transfer.store');
                Route::post('transfer/{transfer}/terima', [Controllers\Erp\InventoryController::class, 'transferTerima'])->name('transfer.terima');
                Route::post('transfer/{transfer}/batal', [Controllers\Erp\InventoryController::class, 'transferBatal'])->name('transfer.batal');
            });
        });

        // Pesanan obat outlet klinik ke outlet apotek (disetujui manajemen pusat, dikirim lewat transfer stok)
        Route::middleware('role:inventory,purchasing,apoteker,keuangan,manajer')->group(function () {
            Route::get('pesanan', [Controllers\Erp\PesananInternalController::class, 'index'])->name('pesanan.index');
            Route::get('pesanan/{pesanan}', [Controllers\Erp\PesananInternalController::class, 'show'])->whereNumber('pesanan')->name('pesanan.show');
        });
        Route::middleware('role:inventory,purchasing,apoteker')->group(function () {
            Route::get('pesanan/baru', [Controllers\Erp\PesananInternalController::class, 'create'])->name('pesanan.create');
            Route::post('pesanan', [Controllers\Erp\PesananInternalController::class, 'store'])->name('pesanan.store');
        });
        Route::post('pesanan/{pesanan}/batal', [Controllers\Erp\PesananInternalController::class, 'batal'])->middleware('role:inventory,purchasing,apoteker,manajer')->name('pesanan.batal');
        Route::post('pesanan/{pesanan}/kirim', [Controllers\Erp\PesananInternalController::class, 'kirim'])->middleware('role:inventory,apoteker')->name('pesanan.kirim');
        Route::middleware('role:manajer')->group(function () {
            Route::post('pesanan/{pesanan}/setujui', [Controllers\Erp\PesananInternalController::class, 'setujui'])->name('pesanan.setujui');
            Route::post('pesanan/{pesanan}/tolak', [Controllers\Erp\PesananInternalController::class, 'tolak'])->name('pesanan.tolak');
        });

        // Purchasing: PR, PO, Retur Pembelian, Supplier
        Route::middleware('role:inventory,purchasing,apoteker,keuangan,manajer')->group(function () {
            Route::get('pr', [Controllers\Erp\PurchasingController::class, 'prIndex'])->name('pr.index');
            Route::get('pr/{pr}', [Controllers\Erp\PurchasingController::class, 'prShow'])->whereNumber('pr')->name('pr.show');
            Route::get('pembelian', [Controllers\Erp\PembelianController::class, 'index'])->name('pembelian.index');
            Route::get('pembelian/{pembelian}', [Controllers\Erp\PembelianController::class, 'show'])->whereNumber('pembelian')->name('pembelian.show');
            Route::get('pembelian/{pembelian}/cetak', [Controllers\Erp\PembelianController::class, 'cetak'])->name('pembelian.cetak');
            Route::get('retur', [Controllers\Erp\PurchasingController::class, 'returIndex'])->name('retur.index');
            Route::get('supplier', [Controllers\Erp\PurchasingController::class, 'supplierIndex'])->name('supplier.index');
            Route::get('rantai-pasok', Controllers\Erp\RantaiPasokController::class)->name('scm.index');
        });
        Route::middleware('role:inventory,purchasing,apoteker')->group(function () {
            Route::get('pr/baru', [Controllers\Erp\PurchasingController::class, 'prCreate'])->name('pr.create');
            Route::post('pr', [Controllers\Erp\PurchasingController::class, 'prStore'])->name('pr.store');
            Route::post('pembelian/{pembelian}/terima', [Controllers\Erp\PembelianController::class, 'terima'])->name('pembelian.terima');
            Route::get('retur/baru', [Controllers\Erp\PurchasingController::class, 'returCreate'])->name('retur.create');
            Route::post('retur', [Controllers\Erp\PurchasingController::class, 'returStore'])->name('retur.store');
        });
        Route::middleware('role:purchasing,manajer')->group(function () {
            Route::post('pr/{pr}/setujui', [Controllers\Erp\PurchasingController::class, 'prSetujui'])->name('pr.setujui');
            Route::post('pr/{pr}/tolak', [Controllers\Erp\PurchasingController::class, 'prTolak'])->name('pr.tolak');
        });
        Route::middleware('role:purchasing,apoteker')->group(function () {
            Route::get('pembelian/baru', [Controllers\Erp\PembelianController::class, 'create'])->name('pembelian.create');
            Route::post('pembelian', [Controllers\Erp\PembelianController::class, 'store'])->name('pembelian.store');
            Route::post('pembelian/{pembelian}/batal', [Controllers\Erp\PembelianController::class, 'batal'])->name('pembelian.batal');
        });
        Route::middleware('role:purchasing')->group(function () {
            Route::post('supplier', [Controllers\Erp\PurchasingController::class, 'supplierStore'])->name('supplier.store');
            Route::put('supplier/{supplier}', [Controllers\Erp\PurchasingController::class, 'supplierUpdate'])->name('supplier.update');
        });
    });

    // Audit owner (read-only, lintas outlet)
    Route::middleware('role:auditor')->prefix('audit')->name('audit.')->group(function () {
        Route::get('/', [Controllers\AuditController::class, 'index'])->name('index');
        Route::get('pengecualian', [Controllers\AuditController::class, 'pengecualian'])->name('pengecualian');
        Route::get('kepatuhan-rme', [Controllers\AuditController::class, 'kepatuhan'])->name('kepatuhan');
        Route::get('aktivitas', [Controllers\AuditController::class, 'aktivitas'])->name('aktivitas');
        Route::get('aktivitas/ekspor', [Controllers\AuditController::class, 'ekspor'])->name('ekspor');
        Route::get('aktivitas/{log}', [Controllers\AuditController::class, 'detail'])->name('detail');
    });

    // Hibrid cloud: status sinkron (pusat: semua outlet; server lokal: antrean outlet ini)
    Route::get('sinkron', [Controllers\SinkronStatusController::class, 'index'])->middleware('role:auditor')->name('sinkron.index');
    Route::middleware('role:admin')->group(function () {
        Route::post('sinkron/kirim', [Controllers\SinkronStatusController::class, 'kirim'])->name('sinkron.kirim');
        Route::post('sinkron/tarik', [Controllers\SinkronStatusController::class, 'tarik'])->name('sinkron.tarik');
    });

    Route::middleware('role:admin_outlet,kwitansi')->group(function () {
        Route::get('pengaturan/kwitansi', [Controllers\KwitansiController::class, 'edit'])->name('kwitansi.edit');
        Route::put('pengaturan/kwitansi', [Controllers\KwitansiController::class, 'update'])->name('kwitansi.update');
    });

    // Admin pusat & Admin Outlet (PIC): data master milik outlet, petugas, dan setelan operasional outlet yang ditugaskan
    Route::middleware('role:admin_outlet')->group(function () {
        Route::get('master/{entity}', [Controllers\MasterController::class, 'index'])->name('master.index');
        Route::post('master/{entity}', [Controllers\MasterController::class, 'store'])->name('master.store');
        Route::put('master/{entity}/{id}', [Controllers\MasterController::class, 'update'])->name('master.update');
        Route::delete('master/{entity}/{id}', [Controllers\MasterController::class, 'destroy'])->name('master.destroy');
        Route::resource('pengguna', Controllers\UserController::class)->except('show')->parameters(['pengguna' => 'user']);
        Route::get('pengaturan', [Controllers\SettingController::class, 'edit'])->name('pengaturan');
        Route::resource('outlet', Controllers\OutletController::class)->only(['edit', 'update']);
    });

    // Admin pusat: master organisasi (tarif, penjamin, fee), organisasi & daftar outlet
    Route::middleware('role:admin')->group(function () {
        Route::get('penunjang/parameter/{tindakan}', [Controllers\PenunjangMasterController::class, 'parameter'])->name('penunjang.parameter');
        Route::put('penunjang/parameter/{tindakan}', [Controllers\PenunjangMasterController::class, 'simpanParameter'])->name('penunjang.parameter.simpan');
        Route::get('penjamin/{penjamin}/tarif', [Controllers\KelompokTarifController::class, 'penjamin'])->name('penjamin.tarif');
        Route::get('kelompok-tarif/{kelompokTarif}/harga', [Controllers\KelompokTarifController::class, 'harga'])->name('kelompok-tarif.harga');
        Route::put('kelompok-tarif/{kelompokTarif}/harga', [Controllers\KelompokTarifController::class, 'simpanHarga'])->name('kelompok-tarif.harga.simpan');
        Route::get('dokter/{dokter}/fee', [Controllers\FeeDokterController::class, 'index'])->name('fee-dokter.index');
        Route::put('dokter/{dokter}/fee', [Controllers\FeeDokterController::class, 'simpan'])->name('fee-dokter.simpan');

        // Organisasi → outlet → setelan per outlet
        Route::get('organisasi', [Controllers\OrganisasiController::class, 'edit'])->name('organisasi');
        Route::put('organisasi', [Controllers\OrganisasiController::class, 'update']);
        Route::resource('outlet', Controllers\OutletController::class)->only(['index', 'create', 'store']);
    });
});
