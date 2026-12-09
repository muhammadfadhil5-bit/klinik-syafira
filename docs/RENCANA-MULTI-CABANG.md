# Rencana Implementasi Multi-Klinik dengan Server Lokal (Offline-First)

**Tujuan:** satu manajemen untuk banyak klinik. Setiap klinik tetap bisa melayani pasien penuh walaupun internetnya putus, lalu otomatis menyamakan data dengan pusat begitu internet tersambung lagi.

---

## 1. Gambaran arsitektur

```
                         ┌──────────────────────────────────────┐
                         │      SERVER PUSAT (cloud / VPS)        │
                         │  • Dashboard owner (semua cabang)      │
                         │  • Master data: dokter, tarif, obat,   │
                         │    vaksin, ICD, penjamin, pengguna     │
                         │  • Indeks pasien gabungan (per NIK)    │
                         │  • Laporan konsolidasi & monitoring    │
                         └───────▲───────────────────▲───────────┘
                    sinkron (HTTPS, antrean, retry) │
          ┌─────────────────────┘                   └──────────────────┐
┌─────────┴──────────────┐                               ┌─────────────┴──────────┐
│  SERVER LOKAL KLINIK A  │                               │  SERVER LOKAL KLINIK B  │
│  aplikasi + database    │                               │  aplikasi + database    │
│  lengkap, jalan di LAN  │        ... klinik C, D ...    │  lengkap, jalan di LAN  │
│  ─► BPJS / SATUSEHAT    │                               │  ─► BPJS / SATUSEHAT    │
│     (antre bila offline)│                               │     (antre bila offline)│
└───────▲────────────────┘                               └───────▲────────────────┘
        │ LAN (kabel/Wi-Fi lokal)                                │
  PC pendaftaran, dokter, apotek, kasir, layar antrean      PC-PC klinik B
```

**Prinsip utama:**

1. **Server lokal adalah sumber kebenaran untuk pelayanan cabangnya.** Semua pekerjaan harian (pendaftaran, antrean, pemeriksaan, RME, resep, kasir, farmasi, cetak) berjalan dari server di klinik lewat jaringan lokal. Klinik tidak bergantung pada internet.
2. **Pusat adalah sumber kebenaran untuk data master dan manajemen.** Pusat menentukan tarif, daftar obat, dokter, pengguna, dan menerima salinan semua transaksi untuk laporan owner.
3. **Sinkronisasi berbasis antrean (outbox), bukan replikasi database langsung.** Setiap perubahan dicatat dulu di cabang, lalu dikirim ke pusat bertahap. Kalau gagal, dicoba ulang. Cara ini aman untuk internet yang putus-sambung, berbeda dengan replikasi master-master yang mudah rusak di jaringan tidak stabil.
4. **Satu kode aplikasi untuk semua.** Aplikasi yang sama dipasang di cabang dan di pusat, dibedakan oleh setelan `APP_NODE=cabang` atau `APP_NODE=pusat`.

---

## 2. Apa yang tetap jalan saat internet putus

| Fungsi | Internet putus | Catatan |
|---|---|---|
| Pendaftaran, antrean, layar antrean | ✅ Jalan | Murni lokal |
| Pemeriksaan, RME, odontogram, imunisasi, rujukan (cetak) | ✅ Jalan | Murni lokal |
| Farmasi & stok obat cabang | ✅ Jalan | Stok dikelola per cabang |
| Kasir & invoice | ✅ Jalan | |
| Login pengguna | ✅ Jalan | Akun disalin dari pusat ke cabang |
| Riwayat pasien **dari cabang lain** | ⚠️ Terbatas | Hanya yang sudah tersalin sebelumnya (lihat §5.4) |
| Cek peserta & pendaftaran BPJS PCare | ⚠️ Tertunda | Disimpan sebagai "belum dikirim" dan dikirim otomatis saat online. Status kepesertaan diverifikasi manual sementara. |
| Antrean online Mobile JKN | ❌ Tidak bisa | BPJS tidak dapat menghubungi server klinik. Pasien datang langsung tetap dilayani. |
| SATUSEHAT | ⚠️ Tertunda | Aplikasi sudah punya status belum/gagal dan kirim ulang, sehingga data menyusul |
| Dashboard owner (pusat) | ⚠️ Tertunda | Data cabang yang offline tampil per waktu sinkron terakhir |

Bagian penting yang **sudah ada** di aplikasi saat ini dan bisa dipakai ulang: pengiriman BPJS dan SATUSEHAT sudah punya status "belum/gagal" serta tombol kirim ulang yang tidak membuat data ganda. Yang perlu ditambah hanyalah pengirim otomatis terjadwal.

---

## 3. Perubahan yang dibutuhkan pada aplikasi saat ini

Hasil pemeriksaan kode yang ada sekarang (aplikasi ini masih dirancang untuk **satu klinik**):

| Temuan di kode | Masalah bila banyak cabang | Perubahan |
|---|---|---|
| Semua tabel memakai ID angka berurutan (`id` auto-increment) | Cabang A dan B sama-sama punya kunjungan `id=100`, sehingga bentrok di pusat | Tambah kolom `uuid` (ULID) global di semua tabel yang disinkronkan. Relasi lokal tetap memakai `id`, sinkronisasi memakai `uuid`. |
| `Pasien::nextNoRm()` mengambil angka terbesar + 1 | Dua cabang menerbitkan No. RM yang sama | No. RM berawalan kode cabang, mis. `A-000123`, ditambah indeks pasien gabungan di pusat (§5.4) |
| No. registrasi `REG…`, no. resep `RSP…`, no. invoice | Bisa sama antar-cabang | Tambah kode cabang: `REG-A-2612080001` |
| Tabel `settings` (nama, alamat, telepon klinik) bersifat global | Setiap cabang punya identitas sendiri | Tabel `cabangs` baru (kode, nama, alamat, izin, kode faskes BPJS, Organization ID SATUSEHAT), dan setiap server cabang tahu dirinya cabang mana |
| Kredensial BPJS, JKN, dan SATUSEHAT di `.env` | Setiap klinik adalah faskes tersendiri dengan kredensial berbeda | Tetap di `.env` **masing-masing server cabang**. Pusat tidak menyimpan kredensial cabang. |
| Stok obat (`obats.stok`) tunggal | Stok berbeda per cabang | Katalog obat dari pusat, stok dan mutasi per cabang |
| Tidak ada kolom cabang di transaksi | Pusat tidak tahu data dari cabang mana | Tambah `cabang_id` di pasien (cabang asal), kunjungan, resep, pembayaran, mutasi obat, log |

---

## 4. Kepemilikan data (siapa boleh mengubah apa)

Aturan ini menghindari sebagian besar konflik sinkronisasi.

| Kelompok data | Pemilik | Arah sinkron |
|---|---|---|
| Pengguna & peran, dokter, poli, tindakan & tarif, katalog obat, vaksin, ICD-10, penjamin | **Pusat** | Pusat → cabang (cabang hanya membaca) |
| Pengaturan khusus cabang (poli aktif, jam praktik, kuota, pemetaan kode BPJS/SATUSEHAT) | **Cabang** | Cabang → pusat |
| Kunjungan, pemeriksaan, diagnosa, tindakan, resep, imunisasi, rujukan, odontogram, pembayaran, addendum, log akses RME, log BPJS/SATUSEHAT | **Cabang tempat pelayanan** | Cabang → pusat (tidak pernah diubah di tempat lain, jadi tidak ada konflik) |
| Stok & mutasi obat | **Cabang** | Cabang → pusat (untuk laporan) |
| Data identitas pasien (nama, alamat, telepon, alergi, riwayat penyakit) | **Bersama** | Dua arah, dengan aturan konflik §5.3 |

---

## 5. Desain sinkronisasi

### 5.1 Mekanisme

1. **Pencatatan:** trait `Syncable` pada model. Setiap simpan atau hapus menulis satu baris ke tabel `sync_outbox` (uuid, tabel, operasi, isi data, versi, waktu) **dalam transaksi yang sama** dengan data aslinya. Dengan begitu tidak ada perubahan yang hilang.
2. **Kirim ke pusat:** penjadwal Laravel menjalankan `php artisan sync:push` setiap menit. Perubahan dikirim per batch (mis. 200 baris, terkompresi) ke `POST /api/sync/push` di pusat. Pusat menyimpan secara **idempoten**: uuid dan versi yang sama tidak diproses dua kali.
3. **Ambil dari pusat:** `php artisan sync:pull` setiap menit mengambil perubahan data master sejak penanda (cursor) terakhir.
4. **Gagal atau offline:** baris tetap di outbox, dicoba ulang dengan jeda bertambah (1 menit, 2, 4, … maks. 15 menit). Tidak ada yang perlu dilakukan petugas.
5. **Urutan:** data induk dikirim sebelum anaknya (pasien → kunjungan → pemeriksaan → resep), dijaga lewat urutan outbox.
6. **Keamanan:** HTTPS. Setiap cabang punya token API sendiri plus tanda tangan HMAC per permintaan, dan token bisa dicabut dari pusat.

### 5.2 Waktu

Semua server memakai sinkronisasi waktu otomatis (NTP) dan menyimpan waktu dalam zona yang konsisten. Ini penting untuk urutan data, finalisasi RME, dan aturan konflik.

### 5.3 Konflik data pasien

Konflik hanya mungkin terjadi pada identitas pasien yang diubah di dua cabang saat keduanya offline.

- **Aturan otomatis:** per kolom, perubahan terbaru yang menang. Contoh: cabang A mengubah telepon, cabang B mengubah alamat, maka keduanya dipakai.
- **Kolom klinis penting (alergi):** tidak ditimpa. Kedua isian digabung, lalu masuk daftar "perlu ditinjau" di dashboard pusat.
- **Semua konflik dicatat** dan bisa ditinjau admin pusat.

### 5.4 Pasien yang berobat di lebih dari satu cabang

- **Indeks pasien gabungan di pusat**, dicocokkan lewat **NIK**. Kalau NIK tidak ada, dicocokkan lewat nama, tanggal lahir, dan nomor kartu BPJS.
- **Cabang online:** saat mendaftarkan pasien, cabang mencari dulu di pusat, menyalin data identitas, lalu menampilkan riwayat dari cabang lain (resume, alergi, diagnosis, obat) di RME.
- **Cabang offline:** pasien didaftarkan sebagai pasien baru lokal. Saat online, pusat mendeteksi NIK yang sama lalu **menggabungkan** rekam medisnya dengan persetujuan admin. Nomor RM lama tetap disimpan sebagai alias.
- **Opsional:** cabang menyimpan salinan ringkas pasien dari cabang lain di wilayah yang sama, agar riwayatnya tetap terlihat saat offline.

---

## 6. Integrasi eksternal per cabang

- **BPJS PCare dan SATUSEHAT:** tambah perintah terjadwal `bpjs:kirim-tertunda` dan `satusehat:kirim-tertunda` (setiap 5 menit) yang memakai fungsi kirim ulang yang sudah ada. Saat internet kembali, semua antrean terkirim tanpa tindakan manual.
- **Ketentuan waktu BPJS:** ada aturan batas waktu pelaporan kunjungan dan antrean. Dashboard menampilkan peringatan bila data tertunda mendekati batas.
- **Mobile JKN:** endpoint harus bisa diakses BPJS dari internet. Rekomendasi: server cabang dibuka lewat tunnel aman (mis. Cloudflare Tunnel) tanpa membuka port router, dengan alamat tetap per cabang yang didaftarkan ke BPJS.
- **Kredensial:** setiap klinik mendaftar bridging sendiri ke BPJS dan SATUSEHAT, karena masing-masing faskes punya kode sendiri. Kredensial disimpan di `.env` server cabang masing-masing.

---

## 7. Infrastruktur per cabang

| Komponen | Rekomendasi minimum |
|---|---|
| Server lokal | Mini PC: CPU 4 core, RAM 16 GB, SSD 512 GB (lebih baik 2 SSD mirror/RAID-1), Linux (Ubuntu Server LTS) |
| Listrik | UPS minimal 30–60 menit untuk server dan router. Server dimatikan otomatis dengan aman bila baterai hampir habis. |
| Jaringan lokal | Router/switch terpisah dari Wi-Fi tamu. Alamat server tetap, mis. `http://klinik.lokal`. |
| Internet | ISP utama + modem 4G/5G cadangan (failover otomatis di router) |
| Backup | Backup database otomatis tiap malam ke disk lokal kedua + salinan terenkripsi ke pusat atau cloud storage. Uji pemulihan tiap bulan. |
| Server cadangan (opsional) | PC kedua dengan salinan database (replikasi lokal) untuk mengambil alih bila server utama rusak |
| Keamanan | Enkripsi disk (data rekam medis), ruangan terkunci, akun admin OS terbatas |

**Pusat:** VPS di pusat data dalam negeri (pertimbangkan regulasi data kesehatan dan UU PDP), backup harian, dan monitoring.

---

## 8. Dashboard owner (pusat)

- **Ringkasan semua cabang:** kunjungan hari ini, pendapatan, 10 besar penyakit, pemakaian obat, status BPJS dan SATUSEHAT.
- **Bandingkan cabang:** tren kunjungan, pendapatan, dan rata-rata waktu tunggu.
- **Kesehatan sistem per cabang:** online/offline, **waktu sinkron terakhir**, jumlah data tertunda, data BPJS/SATUSEHAT gagal, dan backup terakhir. Peringatan bila cabang offline lebih dari X jam.
- **Manajemen terpusat:** pengguna dan hak akses per cabang, master data, tarif (seragam atau khusus cabang).
- **Peran baru:**
  - **Owner/manajemen:** melihat semua cabang, tanpa mengubah RME.
  - **Admin cabang:** mengelola cabangnya sendiri.

---

## 9. Tahapan pengerjaan

Durasi adalah perkiraan kasar untuk satu pengembang dan akan disesuaikan setelah keputusan di §10.

| Fase | Isi | Perkiraan |
|---|---|---|
| **0. Keputusan & persiapan** | Jawab pertanyaan §10, daftar cabang, pengadaan perangkat pilot | 1–2 minggu |
| **1. Fondasi multi-cabang** | Tabel `cabangs`; `uuid` dan `cabang_id` di semua tabel; penomoran berawalan cabang; identitas klinik per cabang; stok per cabang; migrasi data klinik yang sudah berjalan | 2–3 minggu |
| **2. Mesin sinkronisasi** | `sync_outbox`, trait `Syncable`, API push/pull di pusat, retry, idempoten, urutan, keamanan token+HMAC, aturan konflik, layar status sinkron | 3–4 minggu |
| **3. Server pusat & dashboard owner** | Mode `APP_NODE=pusat`, laporan konsolidasi, monitoring cabang, manajemen master & pengguna terpusat, indeks pasien gabungan + penggabungan pasien | 3–4 minggu |
| **4. Integrasi eksternal per cabang** | Pengirim otomatis BPJS/SATUSEHAT tertunda, peringatan batas waktu BPJS, tunnel Mobile JKN per cabang | 1–2 minggu |
| **5. Infrastruktur & operasional** | Skrip instalasi server cabang (otomatis), backup + uji pemulihan, NTP, monitoring, prosedur pembaruan aplikasi ke semua cabang | 1–2 minggu (paralel dengan fase 3–4) |
| **6. Pilot 1 cabang** | Jalankan di 1 klinik + pusat; uji skenario §11; perbaikan | 2–4 minggu |
| **7. Peluncuran bertahap** | Tambah cabang satu per satu, pelatihan petugas, SOP offline | ±1 minggu per cabang |

**Total sampai pilot berjalan:** sekitar 3–4 bulan.

---

## 10. Keputusan yang dibutuhkan dari owner

1. **Nomor rekam medis:** per cabang (`A-000123`, lebih sederhana dan aman offline) **atau** satu nomor RM untuk semua cabang (perlu nomor diterbitkan pusat; pasien baru saat offline memakai nomor sementara)? *Rekomendasi: per cabang + indeks pasien gabungan.*
2. **Izin dan kredensial:** apakah setiap klinik punya izin operasional, kode faskes BPJS, dan Organization ID SATUSEHAT sendiri? (Umumnya ya.)
3. **Tarif:** seragam di semua cabang, atau boleh berbeda per cabang?
4. **Obat:** pengadaan terpusat (pusat mengirim ke cabang, perlu modul distribusi/mutasi antarcabang) atau setiap cabang membeli sendiri?
5. **Akses riwayat lintas cabang:** apakah dokter di cabang B boleh melihat RME lengkap pasien dari cabang A, atau hanya ringkasan (alergi, diagnosis, obat)?
6. **Jumlah cabang** saat ini dan target 1–2 tahun ke depan (untuk ukuran server pusat).
7. **Anggaran perangkat** per cabang (server, UPS, internet cadangan).

---

## 11. Skenario uji wajib sebelum peluncuran

1. Cabut internet cabang selama **1 hari kerja penuh**: semua layanan berjalan, lalu setelah tersambung semua data (termasuk BPJS dan SATUSEHAT) terkirim tanpa campur tangan.
2. Internet putus-sambung setiap beberapa menit: tidak ada data ganda atau hilang.
3. Pasien yang sama datang ke **dua cabang yang sama-sama offline**: terdeteksi sebagai duplikat di pusat dan bisa digabung.
4. Identitas pasien diubah di dua cabang saat offline: aturan konflik berjalan, dan alergi tidak hilang.
5. Listrik padam: UPS menahan, server mati dengan aman, data utuh setelah menyala.
6. Server cabang rusak total: dipulihkan dari backup (target maksimal X jam), data yang hilang maksimal sejak sinkron terakhir.
7. Pembaruan aplikasi saat sebagian cabang offline: cabang dengan versi lama tetap bisa sinkron sampai diperbarui.
8. Token cabang dicabut: cabang tidak bisa lagi mengirim atau mengambil data dari pusat.

---

## 12. Risiko & mitigasi

| Risiko | Mitigasi |
|---|---|
| Server cabang rusak dan data belum tersinkron | Disk mirror, backup lokal tiap malam, sinkron tiap menit saat online, server cadangan opsional |
| Data pasien ganda antar-cabang | Pencarian NIK di pusat saat online, penggabungan terkontrol di pusat |
| Pelaporan BPJS terlambat karena offline lama | Internet cadangan 4G, peringatan batas waktu di dashboard |
| Versi aplikasi berbeda antar-cabang | Format sinkronisasi diberi nomor versi, pusat menerima beberapa versi, pembaruan terjadwal |
| Kebocoran data rekam medis di cabang | Enkripsi disk, akses fisik terbatas, log akses RME (sudah ada), hak akses per cabang |
| Beban kerja IT di banyak lokasi | Instalasi otomatis dengan skrip, monitoring terpusat, akses remote aman ke server cabang |

---

## Status

**Fase 1 — SELESAI (2026-12-08).** Keputusan owner: nomor RM per cabang.
- Tabel `cabangs`. Server tahu cabangnya dari `CABANG_KODE` di `.env`. Identitas klinik (nama, alamat, telepon, kode faskes BPJS, Org ID SATUSEHAT) kini per cabang, diatur di menu Pengaturan.
- Kolom `uuid` (ULID) global di 22 tabel yang akan disinkronkan, terisi otomatis untuk data baru dan data lama.
- Kolom `cabang_id` di pasien, kunjungan, resep, pembayaran, mutasi obat, log akses RME, dan pengguna (kosong = semua cabang).
- Nomor berawalan kode cabang, dengan urutan dihitung per cabang: RM `A-000123`, `REG-A-…`, `RSP-A-…`, `INV-A-…`. Nomor antrean unik per cabang.
- Data lama otomatis diubah ke format baru oleh migrasi `2026_12_08_000010`, dan migrasinya bisa dibatalkan (rollback).
- Kode cabang dikunci setelah dipakai di nomor RM atau dokumen.
- Belum di Fase 1 (dipindah ke fase berikutnya): stok obat per cabang (dikerjakan bersama keputusan pengadaan obat §10 no. 4) dan pembatasan login pengguna per cabang.

## 13. Langkah berikutnya yang disarankan

1. Owner menjawab pertanyaan di §10.
2. Mulai **Fase 1** di kode ini (uuid, `cabang_id`, penomoran berawalan, tabel cabang). Langkah ini aman dikerjakan sekarang, karena aplikasi tetap bisa dipakai untuk satu klinik.
3. Siapkan satu klinik sebagai lokasi pilot.
