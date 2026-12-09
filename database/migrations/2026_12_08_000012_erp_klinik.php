<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP klinik tahap 1: akuntansi (COA + jurnal), pembelian & hutang, piutang penjamin,
 * SDM (pegawai, jasa medis, penggajian), aset & penyusutan. Semua transaksi milik outlet.
 */
return new class extends Migration
{
    /** Bagan akun standar klinik. kode_sistem dipakai jurnal otomatis. */
    public const COA = [
        ['1-1100', 'Kas', 'aset', 'D', 'kas'],
        ['1-1200', 'Bank', 'aset', 'D', 'bank'],
        ['1-1300', 'Piutang Penjamin', 'aset', 'D', 'piutang'],
        ['1-1400', 'Persediaan Obat & BHP', 'aset', 'D', 'persediaan'],
        ['1-1500', 'PPN Masukan', 'aset', 'D', 'ppn_masukan'],
        ['1-2100', 'Aset Tetap', 'aset', 'D', 'aset_tetap'],
        ['1-2900', 'Akumulasi Penyusutan', 'aset', 'K', 'akum_susut'],
        ['2-1100', 'Hutang Usaha (Supplier)', 'kewajiban', 'K', 'hutang_usaha'],
        ['2-1300', 'Hutang BPJS Karyawan', 'kewajiban', 'K', 'hutang_bpjs'],
        ['2-1400', 'Hutang PPh 21', 'kewajiban', 'K', 'hutang_pph21'],
        ['3-1000', 'Modal Pemilik', 'ekuitas', 'K', 'modal'],
        ['4-1100', 'Pendapatan Konsultasi', 'pendapatan', 'K', 'pend_konsul'],
        ['4-1200', 'Pendapatan Tindakan', 'pendapatan', 'K', 'pend_tindakan'],
        ['4-1300', 'Pendapatan Obat', 'pendapatan', 'K', 'pend_obat'],
        ['4-1400', 'Pendapatan Administrasi', 'pendapatan', 'K', 'pend_admin'],
        ['4-1900', 'Diskon Pelayanan', 'pendapatan', 'D', 'diskon'],
        ['5-1100', 'Harga Pokok Obat (HPP)', 'beban', 'D', 'hpp'],
        ['5-1200', 'Selisih Persediaan', 'beban', 'D', 'selisih_persediaan'],
        ['6-1100', 'Beban Gaji & Tunjangan', 'beban', 'D', 'beban_gaji'],
        ['6-1200', 'Beban Jasa Medis', 'beban', 'D', 'beban_jasa_medis'],
        ['6-1300', 'Beban Penyusutan', 'beban', 'D', 'beban_susut'],
        ['6-1400', 'Beban Selisih Klaim Penjamin', 'beban', 'D', 'selisih_klaim'],
        ['6-2100', 'Beban Listrik, Air & Internet', 'beban', 'D', null],
        ['6-2200', 'Beban Sewa Gedung', 'beban', 'D', null],
        ['6-2300', 'Beban Alat Tulis & Cetak', 'beban', 'D', null],
        ['6-2900', 'Beban Lain-lain', 'beban', 'D', null],
    ];

    public function up(): void
    {
        Schema::create('akuns', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 20)->unique();
            $t->string('nama');
            $t->string('tipe', 12);           // aset, kewajiban, ekuitas, pendapatan, beban
            $t->char('saldo_normal', 1);      // D / K
            $t->string('kode_sistem', 30)->nullable()->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        $now = now();
        DB::table('akuns')->insert(array_map(fn ($a) => ['kode' => $a[0], 'nama' => $a[1], 'tipe' => $a[2], 'saldo_normal' => $a[3],
            'kode_sistem' => $a[4], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now], self::COA));

        Schema::create('jurnals', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->string('no_jurnal', 30)->unique();
            $t->date('tanggal');
            $t->string('keterangan');
            $t->string('sumber', 20)->index(); // manual, kasir, persediaan, pembelian, hutang, piutang, gaji, aset
            $t->nullableMorphs('referensi');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['outlet_id', 'tanggal']);
        });
        Schema::create('jurnal_details', function (Blueprint $t) {
            $t->id();
            $t->foreignId('jurnal_id')->constrained()->cascadeOnDelete();
            $t->foreignId('akun_id')->constrained('akuns');
            $t->decimal('debit', 15, 2)->default(0);
            $t->decimal('kredit', 15, 2)->default(0);
            $t->string('keterangan')->nullable();
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->string('kode', 20)->unique();
            $t->string('nama');
            $t->string('alamat')->nullable();
            $t->string('telepon', 30)->nullable();
            $t->string('email')->nullable();
            $t->string('npwp', 30)->nullable();
            $t->unsignedSmallInteger('termin_hari')->default(30);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('pembelians', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->string('no_po', 30)->unique();
            $t->foreignId('supplier_id')->constrained();
            $t->date('tanggal');
            $t->string('status', 20)->default('dipesan'); // diajukan, dipesan, diterima, batal
            $t->decimal('subtotal', 15, 2)->default(0);
            $t->decimal('diskon', 15, 2)->default(0);
            $t->decimal('ppn_persen', 5, 2)->default(0);
            $t->decimal('ppn', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->decimal('dibayar', 15, 2)->default(0);
            $t->date('jatuh_tempo')->nullable();
            $t->string('no_faktur', 50)->nullable();
            $t->date('tanggal_terima')->nullable();
            $t->text('catatan')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('diterima_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('pembelian_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pembelian_id')->constrained()->cascadeOnDelete();
            $t->foreignId('obat_id')->constrained();
            $t->integer('qty');
            $t->decimal('harga', 15, 2);
            $t->decimal('subtotal', 15, 2);
            $t->string('batch', 30)->nullable();
            $t->date('expired_at')->nullable();
        });
        Schema::create('pembayaran_hutangs', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->foreignId('pembelian_id')->constrained();
            $t->date('tanggal');
            $t->decimal('jumlah', 15, 2);
            $t->string('akun', 10)->default('bank');
            $t->string('keterangan')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('pelunasan_piutangs', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->foreignId('penjamin_id')->constrained();
            $t->date('tanggal');
            $t->decimal('jumlah', 15, 2);
            $t->decimal('selisih', 15, 2)->default(0);
            $t->string('akun', 10)->default('bank');
            $t->string('no_bukti', 50)->nullable();
            $t->string('keterangan')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('pegawais', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->string('nip', 30)->nullable();
            $t->string('nama');
            $t->string('jabatan', 100);
            $t->string('unit', 100)->nullable();
            $t->string('status', 20)->default('tetap'); // tetap, kontrak, mitra
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('dokter_id')->nullable()->constrained()->nullOnDelete();
            $t->date('tgl_masuk')->nullable();
            $t->decimal('gaji_pokok', 15, 2)->default(0);
            $t->decimal('tunjangan', 15, 2)->default(0);
            $t->string('no_str', 50)->nullable();
            $t->date('str_berlaku')->nullable();
            $t->date('sip_berlaku')->nullable();
            $t->string('npwp', 30)->nullable();
            $t->string('telepon', 30)->nullable();
            $t->string('rekening', 50)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['outlet_id', 'nip']);
        });
        Schema::table('dokters', function (Blueprint $t) {
            $t->decimal('jasa_konsul_persen', 5, 2)->default(0)->after('tarif_konsul');
            $t->decimal('jasa_tindakan_persen', 5, 2)->default(0)->after('jasa_konsul_persen');
        });
        Schema::create('penggajians', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->string('periode', 7); // Y-m
            $t->string('status', 10)->default('draft'); // draft, dibayar
            $t->date('tanggal_bayar')->nullable();
            $t->string('akun', 10)->default('bank');
            $t->decimal('total_bruto', 15, 2)->default(0);
            $t->decimal('total_potongan', 15, 2)->default(0);
            $t->decimal('total_netto', 15, 2)->default(0);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['outlet_id', 'periode']);
        });
        Schema::create('penggajian_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('penggajian_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pegawai_id')->constrained();
            $t->decimal('gaji_pokok', 15, 2)->default(0);
            $t->decimal('tunjangan', 15, 2)->default(0);
            $t->decimal('jasa_medis', 15, 2)->default(0);
            $t->decimal('potongan_bpjs', 15, 2)->default(0);
            $t->decimal('pph21', 15, 2)->default(0);
            $t->decimal('netto', 15, 2)->default(0);
        });

        Schema::create('asets', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->string('kode', 30)->unique();
            $t->string('nama');
            $t->string('kategori', 30);
            $t->date('tgl_perolehan');
            $t->decimal('harga_perolehan', 15, 2);
            $t->decimal('nilai_residu', 15, 2)->default(0);
            $t->unsignedSmallInteger('umur_bulan');
            $t->string('lokasi', 100)->nullable();
            $t->string('kondisi', 20)->default('baik');
            $t->string('sumber_dana', 15)->default('bank');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('aset_penyusutans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('aset_id')->constrained()->cascadeOnDelete();
            $t->string('periode', 7);
            $t->decimal('nilai', 15, 2);
            $t->foreignId('jurnal_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['aset_id', 'periode']);
        });
    }

    public function down(): void
    {
        foreach (['aset_penyusutans', 'asets', 'penggajian_items', 'penggajians', 'pegawais', 'pelunasan_piutangs', 'pembayaran_hutangs',
                     'pembelian_items', 'pembelians', 'suppliers', 'jurnal_details', 'jurnals', 'akuns'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
        Schema::table('dokters', fn (Blueprint $t) => $t->dropColumn(['jasa_konsul_persen', 'jasa_tindakan_persen']));
    }
};
