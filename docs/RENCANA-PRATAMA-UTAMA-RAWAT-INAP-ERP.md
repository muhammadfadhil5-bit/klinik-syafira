# Rencana: Klinik Pratama & Utama, Rawat Jalan & Rawat Inap, dan ERP Klinik

**Tujuan:** satu aplikasi yang bisa dipasang di klinik dengan profil berbeda-beda (pratama atau utama, rawat jalan saja atau ditambah rawat inap), lengkap dengan manajemen berbasis ERP: keuangan, persediaan, pembelian, SDM, dan aset. Rencana ini menyatu dengan rencana multi-cabang di `RENCANA-MULTI-CABANG.md`.

> Catatan regulasi: ringkasan aturan di dokumen ini adalah gambaran umum untuk perancangan. Ketentuan perizinan klinik, batas tempat tidur, dan aturan BPJS harus dicek kembali ke regulasi dan pedoman yang berlaku saat implementasi.

---

## 1. Empat profil klinik yang didukung

| | **Pratama — Rawat Jalan** | **Pratama — RJ + Rawat Inap** | **Utama — Rawat Jalan** | **Utama — RJ + Rawat Inap** |
|---|---|---|---|---|
| Pelayanan medik | Dasar (umum, gigi, KIA) | Dasar | Spesialistik (atau dasar + spesialistik) | Spesialistik (atau dasar + spesialistik) |
| Posisi di BPJS | FKTP | FKTP (rawat inap tingkat pertama) | FKRTL (rujukan lanjutan) | FKRTL |
| Bridging BPJS | **PCare** + Antrean FKTP *(sudah ada)* | PCare, termasuk kunjungan rawat inap | **V-Claim** (SEP, rujukan masuk) + Antrean FKRTL + **E-Klaim INA-CBG** | V-Claim + E-Klaim INA-CBG (rawat jalan & rawat inap) |
| Penunjang | Lab sederhana | Lab sederhana | Lab, radiologi, dll. | Lab, radiologi, dll. |
| Rawat inap | — | Ya (jumlah tempat tidur dibatasi regulasi) | — | Ya |

**Prinsip desain:** profil diatur **per cabang**. Satu jaringan bisa berisi, misalnya, Cabang A pratama rawat jalan, Cabang B pratama dengan rawat inap, dan Cabang C klinik utama. Menu, alur, dan bridging yang aktif menyesuaikan profil cabangnya, sementara kode aplikasinya tetap satu.

---

## 2. Kondisi aplikasi saat ini

Aplikasi sekarang dirancang untuk **klinik pratama rawat jalan**. Beberapa asumsi di kode harus dilonggarkan:

| Asumsi di kode sekarang | Kenapa jadi masalah | Perubahan |
|---|---|---|
| 1 kunjungan = 1 pemeriksaan (`pemeriksaans` hasOne) | Rawat inap punya catatan harian berkali-kali (CPPT, visite, asuhan keperawatan) | Kunjungan rawat inap punya banyak catatan CPPT. Pemeriksaan rawat jalan tetap seperti sekarang. |
| 1 kunjungan = 1 resep (`reseps.kunjungan_id` unik) | Rawat inap punya order obat harian, obat pulang, dan BHP | Resep jadi banyak per kunjungan, dengan jenis: rawat jalan / order rawat inap / obat pulang |
| 1 kunjungan = 1 pembayaran (`pembayarans.kunjungan_id` unik) | Rawat inap butuh deposit, tagihan berjalan, dan pelunasan; penjamin bisa lebih dari satu | Model tagihan baru: **Billing** (tagihan) + baris tagihan + pembayaran bertahap + piutang penjamin |
| Stok obat tunggal (`obats.stok`) | Klinik besar punya gudang, apotek RJ, depo RI, dan cabang | **Persediaan multi-gudang**: stok per lokasi, batch & kedaluwarsa, FEFO |
| Bridging BPJS hanya PCare (FKTP) | Klinik utama memakai V-Claim, Antrean FKRTL, dan E-Klaim INA-CBG | Modul bridging terpisah per jenis faskes, dipilih dari profil cabang |
| Tarif tunggal per tindakan/dokter | Rawat inap butuh tarif per kelas kamar; klinik utama butuh tarif spesialis | Tarif bertingkat: dasar, per kelas, per penjamin, per cabang |
| Tidak ada akuntansi | Owner butuh laba rugi, neraca, arus kas, piutang/hutang | Modul keuangan dengan **jurnal otomatis** dari setiap transaksi |

Bagian yang tetap dipakai ulang: pendaftaran, antrean, RME (finalisasi, addendum, jejak akses), odontogram, imunisasi, rujukan, SATUSEHAT, multi-cabang (Fase 1).

---

## 3. Modul klinis baru

### 3.1 Profil fasilitas & modularisasi (fondasi)
- Profil di tabel `cabangs`: jenis klinik (pratama/utama), layanan (RJ / RJ+RI), jenis faskes BPJS (FKTP/FKRTL), jumlah tempat tidur.
- Menu, izin, dan bridging aktif sesuai profil. Contoh: menu "Rawat Inap" hanya muncul bila cabang punya layanan rawat inap.
- Master **spesialisasi dokter** dan **poli spesialis** untuk klinik utama.

### 3.2 Rawat inap
| Bagian | Isi |
|---|---|
| Master ruang & tempat tidur | Bangsal/ruang, kelas (I/II/III/VIP), nomor bed, status bed (kosong, terisi, dibersihkan, rusak) |
| Admisi | Dari IGD, poli, atau rujukan masuk; pilih kelas & bed; DPJP (dokter penanggung jawab); penjamin; **deposit** untuk pasien umum; surat persetujuan umum (*general consent*) |
| Peta tempat tidur | Tampilan visual ketersediaan bed real-time; pindah kamar/kelas (biaya ikut berubah) |
| Catatan harian | **CPPT** (catatan perkembangan pasien terintegrasi, format SOAP per profesi), visite dokter, asuhan keperawatan, observasi tanda vital berkala (grafik), *early warning score* |
| Order | Order obat & BHP ke depo farmasi, order lab/radiologi, order tindakan; jadwal pemberian obat (**e-MAR**) |
| Gizi | Diet pasien, order makanan ke dapur |
| Pulang | Kriteria pulang, **resume medis pulang**, obat pulang, surat kontrol, rujuk ke RS, pulang atas permintaan sendiri, meninggal (surat kematian) |
| Billing berjalan | Biaya kamar per hari, visite, tindakan, obat, penunjang terakumulasi otomatis; tagihan sementara bisa dilihat kapan saja |
| Laporan | BOR, ALOS, BTO, TOI (indikator rawat inap), sensus harian |

### 3.3 Klinik utama (spesialistik)
- Poli spesialis dengan template pemeriksaan per spesialisasi (penyakit dalam, anak, obgyn, mata, THT, dll.).
- **Penunjang:** modul **laboratorium** (order, sampel, hasil, nilai rujukan, validasi) dan **radiologi** (order, hasil/ekspertise; integrasi PACS opsional).
- **Rujukan masuk** dari FKTP, lalu rujuk balik (*PRB*) ke FKTP.
- **IGD** (bila ada): triase, observasi, lalu admisi ke rawat inap atau pulang.

### 3.4 Bridging per profil
| Integrasi | Pratama (FKTP) | Utama (FKRTL) |
|---|---|---|
| BPJS pelayanan | PCare *(sudah ada)* | **V-Claim**: cek peserta, rujukan masuk, **SEP**, surat kontrol, SPRI, PRB |
| Antrean online Mobile JKN | WS Antrean FKTP *(sudah ada)* | WS Antrean FKRTL |
| Klaim BPJS | Kapitasi / non-kapitasi | **E-Klaim (INA-CBG)**: grouping, finalisasi, kirim klaim online, pelacakan status klaim, selisih tarif |
| Aplicares (ketersediaan bed) | Bila rawat inap | Ya |
| SATUSEHAT | Rawat jalan *(sudah ada)* + rawat inap (Encounter rawat inap, lokasi bed, resume pulang) | Sama, ditambah hasil lab/radiologi (ServiceRequest, Specimen, DiagnosticReport) |

---

## 4. ERP klinik

ERP menyatukan semua transaksi pelayanan ke dalam manajemen keuangan, persediaan, SDM, dan aset. Setiap transaksi klinis menghasilkan catatan keuangan secara otomatis, jadi tidak ada input ganda.

### 4.1 Keuangan & akuntansi
- **Bagan akun (COA)** standar klinik, bisa disesuaikan, per cabang dengan **konsolidasi** di pusat.
- **Jurnal otomatis:** pembayaran kasir, deposit, piutang penjamin, pembelian obat, penerimaan barang, pemakaian obat (HPP), penggajian, penyusutan aset.
- **Kas & bank:** banyak rekening, setoran harian kasir, rekonsiliasi bank, kas kecil.
- **Piutang (AR):** piutang BPJS (non-kapitasi, INA-CBG), asuransi, perusahaan; umur piutang; penagihan & pelunasan; selisih klaim.
- **Hutang (AP):** hutang supplier, jatuh tempo, pembayaran.
- **Laporan:** laba rugi, neraca, arus kas, buku besar, per cabang & konsolidasi; laba per poli, per dokter, per penjamin.
- **Anggaran** per cabang/unit dan realisasinya.
- **Pajak:** PPh 21 jasa dokter dan karyawan; PPN bila berlaku; bukti potong.
- **Tutup buku** bulanan dan tahunan, dengan penguncian periode.

### 4.2 Persediaan & pembelian (*supply chain*)
- **Multi-gudang:** gudang pusat, gudang cabang, apotek rawat jalan, depo rawat inap, ruang tindakan.
- **Batch & kedaluwarsa** per item, pengeluaran **FEFO** (kedaluwarsa terdekat keluar lebih dulu), peringatan kedaluwarsa.
- **Pembelian:** permintaan (PR), persetujuan, pesanan (PO) ke supplier, penerimaan barang & faktur, retur.
- **Distribusi** antar-gudang dan antar-cabang, berupa amprahan/permintaan unit.
- **Stok opname** dan penyesuaian, dengan selisih dijurnal otomatis.
- **Harga & HPP** rata-rata tertimbang; margin harga jual per penjamin.
- **Barang non-obat:** BHP, alkes, ATK, linen, gizi.
- **Laporan:** kartu stok, mutasi, *slow/fast moving*, ABC-VEN, nilai persediaan.

### 4.3 SDM & penggajian
- Data pegawai & tenaga kesehatan (STR/SIP + **peringatan masa berlaku**), kontrak, dokumen.
- Jadwal dinas (shift rawat inap), presensi (integrasi mesin absen opsional), cuti, lembur.
- **Penggajian:** gaji pokok, tunjangan, potongan, BPJS Ketenagakerjaan & Kesehatan, PPh 21.
- **Jasa medis / fee dokter:** dihitung otomatis dari tindakan, konsultasi, dan visite (persentase atau nominal, per penjamin), termasuk pembagian remunerasi tim.

### 4.4 Aset & pemeliharaan
- Daftar aset (alat medis, gedung, kendaraan, IT) per cabang dan lokasi.
- Penyusutan otomatis (dijurnal), mutasi aset antar-cabang.
- Jadwal **kalibrasi** dan pemeliharaan alat medis, riwayat perbaikan.

### 4.5 Manajemen & mutu
- **Dashboard owner/eksekutif:** pendapatan, kunjungan, BOR, piutang, persediaan, kas per cabang dan konsolidasi.
- **Indikator mutu:** waktu tunggu, kepatuhan, insiden keselamatan pasien.
- **Survei kepuasan pasien** dan pengaduan.
- **Persetujuan berjenjang:** PO, diskon, pembatalan transaksi, penghapusan piutang.

---

## 5. Arsitektur

- **Monolit modular:** satu aplikasi Laravel, dibagi per modul domain (`Klinis`, `RawatInap`, `Penunjang`, `Billing`, `Keuangan`, `Persediaan`, `SDM`, `Aset`, `Integrasi`). Modul diaktifkan per cabang sesuai profil dan lisensi. Ini lebih sederhana dioperasikan di server lokal klinik daripada microservices.
- **Event domain sebagai penghubung ERP**, contoh: `PembayaranDiterima`, `ObatDiserahkan`, `BarangDiterima`, `PasienPulang`. Modul keuangan dan persediaan *mendengarkan* event itu lalu membuat jurnal dan mutasi stok. Modul klinis tidak perlu tahu soal akuntansi.
- **Billing sebagai pusat transaksi:** setiap layanan (RJ, RI, penunjang, apotek) menambah baris tagihan, lalu kasir hanya menagih dan mencatat pembayaran. Ini menggantikan perhitungan biaya yang sekarang tersebar di `KasirController`.
- **Multi-cabang:** semua modul memakai `cabang_id` dan `uuid` dari Fase 1, sehingga ikut tersinkron ke pusat di Fase 2. Keuangan dikonsolidasi di pusat.
- **Hak akses** diperluas menjadi berbasis izin (*permission*), bukan hanya 6 peran. Contoh peran baru: perawat rawat inap, analis lab, radiografer, gudang, pembelian, akuntan, HRD, manajer cabang, owner.

---

## 6. Tahapan pengerjaan

Perkiraan untuk tim kecil (1–2 pengembang) dan masih kasar. Setiap fase menghasilkan sesuatu yang bisa langsung dipakai.

| Fase | Isi | Perkiraan |
|---|---|---|
| **A. Fondasi modular** | Profil fasilitas per cabang, *feature flag* modul, hak akses berbasis izin, refaktor **Billing** (tagihan banyak baris, pembayaran bertahap, deposit, banyak penjamin) | 3–4 minggu |
| **B. Persediaan & pembelian** | Multi-gudang, batch & kedaluwarsa, FEFO, PR/PO/penerimaan, distribusi, opname, HPP. Sekaligus menyelesaikan **stok per cabang** dari rencana multi-cabang. | 4–6 minggu |
| **C. Keuangan & akuntansi** | COA, jurnal otomatis dari billing & persediaan, kas/bank, AR/AP, laporan keuangan per cabang & konsolidasi, tutup buku | 5–7 minggu |
| **D. Rawat inap** | Ruang & bed, admisi, peta bed, CPPT, asuhan keperawatan, order & e-MAR, gizi, pulang & resume, billing berjalan, indikator BOR/ALOS, SATUSEHAT rawat inap, PCare rawat inap (pratama) | 6–8 minggu |
| **E. Klinik utama & penunjang** | Poli spesialis + template, lab, radiologi, IGD, rujukan masuk/PRB | 5–7 minggu |
| **F. Bridging FKRTL** | V-Claim (SEP, rujukan, kontrol, SPRI), Antrean FKRTL, E-Klaim INA-CBG, Aplicares | 5–7 minggu |
| **G. SDM, penggajian, jasa medis** | Pegawai & STR/SIP, jadwal & presensi, payroll + PPh 21, jasa medis otomatis | 4–6 minggu |
| **H. Aset & mutu** | Aset, penyusutan, kalibrasi; indikator mutu, survei, insiden | 3–4 minggu |
| **Multi-cabang Fase 2–3** | Sinkronisasi cabang ↔ pusat, dashboard owner (dari rencana multi-cabang) | 6–8 minggu |

**Total untuk semuanya:** kira-kira **12–15 bulan** dengan 1–2 pengembang. Urutan bisa diubah sesuai prioritas bisnis.

**Urutan yang disarankan:** A → B → C dulu, karena keuangan dan persediaan langsung berguna untuk semua profil klinik dan menjadi dasar rawat inap. Setelah itu D (rawat inap) atau E+F (klinik utama), tergantung klinik mana yang dibuka lebih dulu. Sinkronisasi multi-cabang bisa berjalan paralel bila ada pengembang kedua.

---

## 7. Keputusan yang dibutuhkan dari owner

1. **Rencana bisnis 1–2 tahun:** berapa cabang dari tiap profil (pratama RJ, pratama RI, utama RJ, utama RI)? Mana yang dibuka **paling dulu**? Jawaban ini menentukan urutan fase D, E, dan F.
2. **Rawat inap:** perkiraan jumlah tempat tidur dan kelas kamar? Apakah melayani pasien BPJS rawat inap?
3. **Klinik utama:** spesialisasi apa saja? Apakah lab dan radiologi dikerjakan sendiri atau dirujuk ke pihak luar?
4. **Akuntansi:** sudah memakai software akuntansi (mis. Accurate, Jurnal.id, Zahir)? Pilihannya **membangun modul akuntansi penuh** di aplikasi, atau **integrasi** (aplikasi klinik mengirim jurnal ke software yang sudah ada). Integrasi lebih cepat bila tim keuangan sudah nyaman.
5. **Pengadaan obat:** pembelian terpusat lalu didistribusikan, atau per cabang? (Sama dengan pertanyaan multi-cabang no. 4.)
6. **Jasa medis:** skema pembagian fee dokter (persentase per tindakan/konsul/visite, berbeda per penjamin?).
7. **Prioritas ERP:** dari keuangan, persediaan, SDM/payroll, dan aset, mana yang paling mendesak?
8. **Penggajian:** dihitung di aplikasi ini, atau tetap memakai layanan payroll yang ada?

---

## 8. Risiko & catatan

| Risiko | Mitigasi |
|---|---|
| Ruang lingkup sangat besar | Kerjakan per fase, dengan setiap fase dipakai nyata sebelum lanjut. Jangan membangun semuanya sekaligus. |
| Bridging FKRTL (V-Claim, E-Klaim) butuh registrasi & uji BPJS/Kemenkes per faskes | Mulai pengajuan kredensial sejak awal. Siapkan mode simulasi seperti PCare & SATUSEHAT yang sudah ada. |
| Akuntansi harus benar secara standar | Libatkan akuntan untuk COA & aturan jurnal. Sediakan uji rekonsiliasi otomatis. |
| Perubahan model Billing menyentuh kasir yang sudah berjalan | Refaktor bertahap dengan migrasi data dan test alur pelayanan lama (sudah ada 61 test otomatis). |
| Regulasi berubah (perizinan klinik, BPJS, SATUSEHAT, PPh 21) | Aturan & tarif disimpan sebagai konfigurasi, bukan ditanam di kode. Lakukan tinjauan regulasi berkala. |
| Rawat inap butuh keandalan 24 jam | Selaras dengan arsitektur server lokal + UPS + backup (rencana multi-cabang). Uji beban shift malam. |

---

## Status implementasi (Desember 2026)

**Selesai — ERP tahap 1** (menu *ERP Klinik*), di atas fondasi Organisasi → Outlet (satu server cloud):

| Modul | Isi | Peran |
|---|---|---|
| Dashboard eksekutif | Pendapatan, beban, laba, kas; kinerja per outlet; konsolidasi semua outlet; peringatan (hutang jatuh tempo, stok, STR/SIP, aset) | manajer, keuangan |
| Akuntansi | Bagan akun standar klinik (Data Master → Bagan Akun), jurnal otomatis dari kasir, penyerahan obat (HPP), penerimaan barang, hutang, piutang, gaji, aset; jurnal manual (wajib seimbang); buku besar, laba rugi, neraca, arus kas | keuangan (input), manajer (lihat) |
| Pembelian & hutang | PO (termasuk isi otomatis dari stok menipis), cetak PO, terima barang (batch & kedaluwarsa, stok + HPP rata-rata tertimbang), hutang supplier dengan jatuh tempo dari termin, pembayaran hutang | apoteker (PO/terima), keuangan (bayar) |
| Piutang penjamin | Saldo & umur piutang (0–30/31–60/>60 hari) per penjamin, rincian tagihan untuk klaim, pelunasan dengan selisih klaim | keuangan |
| SDM | Data pegawai, STR/SIP, jasa medis dokter (% konsul & tindakan), penggajian bulanan (gaji + jasa medis − BPJS 4% − PPh 21 estimasi), koreksi draft, bayar → jurnal | keuangan |
| Aset | Aset tetap, penyusutan garis lurus per periode (idempoten), nilai buku | keuangan |

Belum: multi-gudang & stok opname, anggaran, tutup buku/penguncian periode, PPh 21 TER lengkap per PTKP, rawat inap, V-Claim/E-Klaim.

### Rawat inap (selesai, versi cloud tunggal)
- Aktif hanya untuk outlet dengan `rawat_inap = true`; menu & URL 404 untuk outlet rawat jalan.
- Master ruang/kelas (VIP, I, II, III, isolasi) + bed otomatis, dibatasi `kapasitas_tt` izin outlet.
- Peta bed (kosong/terisi/dibersihkan/rusak) + BOR; admisi dari IGD/poli/rujukan/langsung (kunjungan rawat jalan asal ditutup).
- CPPT SOAP terintegrasi + tanda vital, skor EWS (NEWS2 sederhana), grafik tren, verifikasi DPJP.
- Order visite, tindakan, obat (stok & HPP terjurnal; hapus = retur stok), lain-lain; pindah kamar dengan tarif per kelas per hari.
- Deposit (jurnal uang muka), pulang oleh dokter (ICD-10 + resume medis cetak), pelunasan kasir: diskon, porsi penjamin → piutang (masuk laporan umur piutang), kelebihan deposit dikembalikan; invoice cetak.
- Jurnal otomatis: pendapatan kamar/visite/tindakan/obat/lain dipisah per akun.
