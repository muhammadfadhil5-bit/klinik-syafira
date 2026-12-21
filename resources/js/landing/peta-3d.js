// Scene 3D hero klinik (diadaptasi dari peta-3d.ts proyek sumber; tipe TypeScript dibuang lewat esbuild, logika sama).
// Bila klinik.glb gagal dimuat, `siap` ditolak supaya halaman memutar video tur.
// Awalan berkas publik; ikut subfolder bila aplikasi dipasang mis. di /klinik (ASSET_URL saat build)
const ASET = import.meta.env.BASE_URL.replace(/build\/$/, '');
import * as THREE from "three";
import { DALAM, JALAN_DATANG, LEBAR, LORONG_Z, PINTU_KELUAR, PINTU_MASUK, RUANG, WARNA_POLI, depanPintu } from "./alur.js";
const JARAK_BUKA_PINTU = 2.2;
const LAJU_PINTU = 5;
const KURSI_PASIEN = {
  triage: { u: 1, v: 2.47, hadap: Math.PI },
  // kursi di depan meja perawat
  dokter: { u: 1.7, v: 2.47, hadap: Math.PI },
  // kursi di depan meja dokter
  lab: { u: 5.2, v: 2.05, hadap: -Math.PI / 2 }
  // kursi ambil darah, menghadap analis
};
const BERHENTI = { loket: 5, kasir: 2.2, farmasi: 2.5 };
const KECEPATAN = 2.2;
const MAKS_KARAKTER = { penuh: 60, ringan: 24 };
const SKALA_ORANG = 1;
const SKALA_BONEKA = 1.5;
const ORANYE = 0x006b61;
const LUAR_JAUH = { pandang: { x: -2, z: 4, y: 3 }, kamera: { x: -25.6, z: 54.5, y: 53.2 }, geserSempit: 16 };
const LUAR_DEKAT = { pandang: { x: -4, z: 8, y: 1.5 }, kamera: { x: -16.1, z: 20.1, y: 7.1 }, geserSempit: 7 };
const LUAR_DEPAN = { pandang: { x: 19, z: 6, y: 0.5 }, kamera: { x: 43, z: 36.7, y: 16.2 }, geserSempit: -3 };
const JARAK_DEKAT_PINTU = 3.5;
/** Warna bahan model yang diganti ke palet brand Syafira (nama bahan di klinik.glb). */
const WARNA_BAHAN = {
  aksen_menara: "#006b61", oranye: "#006b61", papan_047d78: "#006b61", papan_2f9e6b: "#008777",
  // ruang dalam: dinding aksen, lantai, dan perabot mengikuti warna web
  peach: "#8fd0c4", mint: "#c4e9e1", teal: "#008777", garis_hijau: "#00a58f", kursi: "#2f9d8c", kursi_pasien: "#57b5a6", sofa: "#86cabd",
  lantai: "#e9f5f2", lantai_dokter: "#e9f5f2", lantai_kasir: "#e9f5f2", lantai_keluar: "#e9f5f2", lantai_lab: "#e9f5f2", lantai_triage: "#e9f5f2", lantai_tunggu: "#e9f5f2",
};
/** Posisi x (dunia) bekas sekat antara ruang pendaftaran dan bekas ruang triage (x 6 pada denah). */
const X_SEKAT_TRIAGE = 6 - LEBAR / 2;
/** Posisi x (dunia) pintu bekas ruang triage yang kini ditutup tembok (x 8 pada denah). */
const X_PINTU_TRIAGE = 8 - LEBAR / 2;
/** Jarak meja loket beserta petugasnya digeser ke bekas ruang triage. */
const GESER_LOKET = 5.8;
const BAHAN_ORANG = /^(jas|kemeja|kulit|rambut|celana|baju|hijab|sepatu|seragam)/;
/** Orang di ruang keluarga dengan posisi x (dunia) di bawah nilai ini duduk di kursi samping, bukan di sofa. */
const BATAS_KURSI_SAMPING = 13;
/** Bagian gedung yang memuat tulisan nama klinik berupa huruf 3D (bahan teks_gelap); diganti papan nama baru. */
const BAGIAN_PAPAN_NAMA = ["gedung_menara", "luar_kanopi"];
const KAMERA_RUANG = { naik: 15.5, mundur: 12, geser: -4 };
const KAMERA_PULANG = { x: 30, z: 4.5 };
const ke3d = (p, y = 0) => new THREE.Vector3(p.x - LEBAR / 2, y, p.z - DALAM / 2);
const atas = (r) => r.z < LORONG_Z;
const titik = (r, u, v) => ({ x: r.x + u, z: atas(r) ? r.z + r.d - v : r.z + v });
/**
 * Geometri baru berisi titik-titik terpilih dengan SEMUA atributnya (posisi, normal, warna titik) sebagai float.
 * Warna titik wajib ikut: tanpanya bahan model yang memakai warna titik tampil hitam.
 */
function salinTitik(geometri, titik) {
  const hasil = new THREE.BufferGeometry();
  for (const [nama, atribut] of Object.entries(geometri.attributes)) {
    const isi = new Float32Array(titik.length * atribut.itemSize);
    titik.forEach((sumber, i) => {
      for (let c = 0; c < atribut.itemSize; c++) isi[i * atribut.itemSize + c] = atribut.getComponent(sumber, c);
    });
    hasil.setAttribute(nama, new THREE.BufferAttribute(isi, atribut.itemSize));
  }
  return hasil;
}
/** Bekas ruang triage sudah menyatu dengan ruang pendaftaran, jadi lantainya ikut tersorot bersama. */
const termasukFokus = (id, fokus) => id === fokus || id === "triage" && fokus === "tunggu";
class Peta3D {
  constructor(canvas, kualitas, saatPilih, saatGagal, saatKabar = () => {
  }) {
    this.canvas = canvas;
    this.kualitas = kualitas;
    this.saatPilih = saatPilih;
    this.saatGagal = saatGagal;
    this.saatKabar = saatKabar;
    const penuh = kualitas === "penuh";
    this.renderer = new THREE.WebGLRenderer({ canvas, antialias: penuh, alpha: true, powerPreference: penuh ? "high-performance" : "low-power" });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, penuh ? 2 : 1.25));
    this.renderer.shadowMap.enabled = penuh;
    this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    this.renderer.outputColorSpace = THREE.SRGBColorSpace;
    canvas.addEventListener("webglcontextlost", this.kontekHilang);
    canvas.addEventListener("click", this.klik);
    this.bangunGedung();
    this.scene.add(this.dekor);
    this.kamera.position.copy(this.posKamera);
    this.amati = new ResizeObserver(() => this.ukurUlang());
    this.amati.observe(canvas);
    this.ukurUlang();
    this.putar();
    this.siap = this.muatModel();
  }
  canvas;
  kualitas;
  /** Nama pada label di atas kepala pemandu; kosong = "Pasien contoh". Diisi pemanggil sebelum model dimuat. */
  namaPemandu = "";
  /** Mobil dan motor yang berjalan di jalan depan gedung. */
  kendaraan = [];
  /** Nama klinik untuk papan nama di gedung. Diisi pemanggil sebelum model dimuat. */
  namaKlinik = "";
  saatPilih;
  saatGagal;
  saatKabar;
  renderer;
  scene = new THREE.Scene();
  // Jarak dekat 1 m (kamera terdekat ±19 m dari ruangan): presisi kedalaman cukup untuk lapisan jalan/lantai yang
  // hanya berselisih 1-2 cm walau dilihat dari ±140 m, jadi tidak muncul bintik (z-fighting).
  kamera = new THREE.PerspectiveCamera(30, 1, 1, 400);
  // Bangunan bawaan dari kode: pelat, lorong, jalur, lantai, dinding, perabot, petugas.
  // Semuanya disembunyikan bila klinik.glb berhasil dimuat.
  dekor = new THREE.Group();
  karakter = /* @__PURE__ */ new Map();
  lantai = [];
  // Atap dan fasad depan dari klinik.glb (objek "luar_*"): tampil saat melihat gedung dari luar,
  // memudar saat kamera masuk ke ruangan supaya isi ruangan terlihat.
  luar = [];
  pudar = 1;
  pintu = [];
  papan = /* @__PURE__ */ new Map();
  jam = new THREE.Clock();
  raycaster = new THREE.Raycaster();
  amati;
  aktif = true;
  frame = 0;
  waktu = 0;
  // Kamera bergerak halus menuju posisi dan titik pandang tujuan.
  posKamera = new THREE.Vector3(0, 30, 30);
  pandang = new THREE.Vector3();
  posTujuan = new THREE.Vector3(0, 17, 17.5);
  pandangTujuan = new THREE.Vector3();
  fokusRuang = null;
  geserTeks = true;
  /** Selesai saat model .glb sudah dimuat (atau gagal dimuat): halaman baru menampilkan scene sesudahnya. */
  siap;
  // Panggilan fokus() pertama langsung menempatkan kamera (tanpa meluncur dari posisi awal sembarang).
  kameraDitempatkan = false;
  modelOrang = null;
  salinKerangka = null;
  // ------------------------------------------------------------------ dipanggil dari komponen
  setAktif(aktif) {
    if (aktif === this.aktif) return;
    this.aktif = aktif;
    if (aktif) {
      this.jam.getDelta();
      this.putar();
    } else cancelAnimationFrame(this.frame);
  }
  /**
   * Arahkan kamera ke satu ruangan, atau ke seluruh denah (null).
   * geserTeks: di layar lebar, isi scene digeser ke kanan supaya tidak tertutup teks di kiri.
   */
  fokus(ruangId, geserTeks) {
    this.fokusRuang = ruangId;
    this.geserTeks = geserTeks;
    const r = RUANG.find((x) => x.id === ruangId);
    if (!r) {
      this.kameraLuar();
    } else {
      const tengah = ke3d({ x: r.fokusX ?? r.x + r.w / 2, z: r.z + r.d / 2 });
      this.pandangTujuan.copy(tengah);
      this.posTujuan.copy(tengah).add(new THREE.Vector3(0, KAMERA_RUANG.naik, atas(r) ? KAMERA_RUANG.mundur : -KAMERA_RUANG.mundur).multiplyScalar(r.jarak ?? 1));
    }
    if (geserTeks && r) {
      const maju = this.pandangTujuan.clone().sub(this.posTujuan).normalize();
      const kanan = maju.cross(new THREE.Vector3(0, 1, 0)).normalize();
      const geser = kanan.multiplyScalar(KAMERA_RUANG.geser);
      this.posTujuan.add(geser);
      this.pandangTujuan.add(geser);
    }
    if (!this.kameraDitempatkan) {
      this.kameraDitempatkan = true;
      this.posKamera.copy(this.posTujuan);
      this.pandang.copy(this.pandangTujuan);
    }
    for (const m of this.lantai) {
      const bahan = m.material;
      bahan.emissive?.setHex(termasukFokus(m.userData["ruangId"], ruangId) ? 2758150 : 0);
    }
    for (const [id, p] of this.papan) p.sprite.visible = id === ruangId;
  }
  /**
   * Kamera langkah Datang: jauh dulu, mendekat ke pintu masuk saat pasien contoh sudah dekat pintu.
   * Sebelum pasien contoh berikutnya datang, selama pemandu sebelumnya berjalan pulang di luar gedung,
   * kamera memperlihatkan klinik tampak depan.
   */
  kameraLuar() {
    const pemandu = [...this.karakter.values()].find((k) => k.pemandu && !k.hilang);
    const pulang = [...this.karakter.values()].some((k) => k.pemandu && k.hilang && k.diLuar);
    if (pemandu && pemandu.grup.position.distanceTo(ke3d(PINTU_MASUK)) < JARAK_DEKAT_PINTU) pemandu.lewatPintu = true;
    const dekat = !!pemandu?.lewatPintu;
    const { pandang, kamera, geserSempit } = !pemandu && pulang ? LUAR_DEPAN : dekat ? LUAR_DEKAT : LUAR_JAUH;
    const geser = this.geserTeks ? 0 : geserSempit;
    this.pandangTujuan.copy(ke3d({ x: pandang.x + geser, z: pandang.z }, pandang.y));
    this.posTujuan.copy(ke3d({ x: kamera.x + geser, z: kamera.z }, kamera.y));
    const mundur = this.geserTeks ? Math.max(1, 16 / 9 / this.kamera.aspect) : 1;
    if (mundur > 1) this.posTujuan.sub(this.pandangTujuan).multiplyScalar(mundur).add(this.pandangTujuan);
  }
  /** Samakan karakter pasien dengan daftar terbaru. */
  perbarui(daftar) {
    const maks = MAKS_KARAKTER[this.kualitas];
    // Di ruang dokter hanya ada dokter, pemandu, dan pasien milik perangkat ini; pasien antrean lain tidak digambar.
    const tampil = daftar.filter((p, i) => p.milik || p.pemandu || p.ruang.id !== "dokter" && i < maks);
    const ada = new Set(tampil.map((p) => p.kunci));
    for (const p of tampil) {
      const tujuan = ke3d(p.slot);
      let k = this.karakter.get(p.kunci);
      const warna = p.milik ? "#00524a" : p.pemandu ? "#006b61" : WARNA_POLI[p.urutanPoli % WARNA_POLI.length];
      if (!k) {
        k = this.buatKarakter(warna, p.milik, p.pemandu);
        this.scene.add(k.grup);
        this.karakter.set(p.kunci, k);
        // Hanya pemandu yang berjalan datang dari jalan. Pasien antrean langsung berada di ruangannya, sebab
        // semuanya berangkat dari satu titik akan tampak sebagai satu orang yang lalu pecah jadi banyak.
        if (k.pemandu) {
          const pintu = ke3d(PINTU_MASUK);
          k.grup.position.copy(ke3d(JALAN_DATANG[0]));
          k.jalur = [
            ...JALAN_DATANG.slice(1).map((t) => ke3d(t)),
            pintu,
            ke3d({ x: PINTU_MASUK.x, z: LORONG_Z }),
            ...this.masukRuang(p.ruang, p.slot, k)
          ];
          this.tandai(k, pintu, { kabar: "masuk" });
        } else {
          k.grup.position.copy(tujuan);
        }
      } else if (k.ruangId !== p.ruang.id) {
        k.pulang = false;
        k.diamSampai = void 0;
        const lorong = this.keLorong(k);
        k.dudukDiKursi = false;
        k.hadapDiam = void 0;
        k.jalur = [...lorong, ...this.masukRuang(p.ruang, p.slot, k)];
      } else if (!k.jalur.length && !k.ruteKhusus && k.grup.position.distanceTo(tujuan) > 0.05) {
        k.jalur = [tujuan];
      }
      k.ruangId = p.ruang.id;
      if (k.milik !== p.milik || k.warna !== warna) this.ubahTampilan(k, warna, p.milik);
    }
    for (const [kunci, k] of this.karakter) {
      if (ada.has(kunci) || k.hilang) continue;
      k.hilang = true;
      if (k.diLuar) continue;
      k.diamSampai = void 0;
      k.jalur = [...this.keLorong(k), ke3d({ x: PINTU_KELUAR.x, z: LORONG_Z }), ke3d(PINTU_KELUAR)];
    }
  }
  // Jarak "di depan" kursi (ke arah loket), tempat berjalan menyamping di antara baris kursi ruang tunggu.
  // Ruangan lain tidak berkursi, jadi pasien langsung menyamping di garis tempatnya berdiri.
  static depan(r) {
    return r.id === "tunggu" ? atas(r) ? -0.5 : 0.5 : 0;
  }
  tandai(k, titikRute, acara) {
    (k.acara ??= /* @__PURE__ */ new Map()).set(titikRute, acara);
  }
  /**
   * Masuk lurus lewat pintu ruangan, menyamping di depan barisnya, lalu ke posisinya (tidak menembus kursi).
   * Pemandu punya rute cerita sendiri di dua ruangan:
   * - Pendaftaran: berhenti dulu di loket (mendaftar), baru duduk di kursinya.
   * - Farmasi & kasir: ambil obat di farmasi, bayar di kasir, lalu pulang lewat pintu keluar dan menjauh dari gedung.
   */
  masukRuang(r, slot, k) {
    const pintu = depanPintu(r);
    if (k) k.ruteKhusus = !!k.pemandu && (r.id === "tunggu" || r.id === "kasir" || !!KURSI_PASIEN[r.id]);
    if (k?.pemandu && r.id === "tunggu") {
      const meja = titik(r, 3.2 + GESER_LOKET, 2.35);
      const loket = ke3d(meja);
      const depan2 = slot.z + Peta3D.depan(r);
      this.tandai(k, loket, { berhenti: BERHENTI.loket });
      return [
        ke3d(pintu),
        ke3d({ x: pintu.x, z: meja.z }),
        loket,
        ke3d({ x: pintu.x, z: meja.z }),
        ke3d({ x: pintu.x, z: depan2 }),
        ke3d({ x: slot.x, z: depan2 }),
        ke3d(slot)
      ];
    }
    const kursi = KURSI_PASIEN[r.id];
    if (k?.pemandu && kursi) {
      const duduk = titik(r, kursi.u, kursi.v);
      k.dudukDiKursi = true;
      k.hadapDiam = kursi.hadap;
      return [ke3d(pintu), ke3d({ x: pintu.x, z: duduk.z }), ke3d(duduk)];
    }
    if (k?.pemandu && r.id === "kasir") {
      const kasir = ke3d(titik(r, 4.95, 2));
      const farmasi = ke3d(titik(r, 1.85, 2));
      const tengah = ke3d({ x: pintu.x, z: kasir.z + DALAM / 2 });
      const keluarRuangan = tengah.clone();
      const pintuKeluar = ke3d(PINTU_KELUAR);
      this.tandai(k, kasir, { berhenti: BERHENTI.kasir });
      this.tandai(k, farmasi, { berhenti: BERHENTI.farmasi });
      this.tandai(k, keluarRuangan, { kabar: "pulang" });
      this.tandai(k, pintuKeluar, { kabar: "keluar" });
      return [
        ke3d(pintu),
        tengah,
        kasir,
        farmasi,
        keluarRuangan,
        ke3d(pintu),
        pintuKeluar,
        ke3d({ x: LEBAR + 3.5, z: LORONG_Z }),
        ke3d({ x: LEBAR + 3.5, z: JALAN_DATANG[0].z }),
        ke3d({ x: LEBAR + 7, z: JALAN_DATANG[0].z })
      ];
    }
    const depan = slot.z + Peta3D.depan(r);
    const jalur = [ke3d(pintu), ke3d({ x: pintu.x, z: depan }), ke3d({ x: slot.x, z: depan }), ke3d(slot)];
    return jalur.filter((v, i) => i === 0 || v.distanceTo(jalur[i - 1]) > 0.01);
  }
  /**
   * Rute dari posisi sekarang sampai garis lorong, selalu lewat pintu ruangan (tidak menembus dinding/kursi,
   * tidak berbalik arah). Bila sedang berjalan dan rutenya masih melewati lorong, rute itu dilanjutkan saja.
   */
  keLorong(k) {
    const zLorong = LORONG_Z - DALAM / 2;
    const i = k.jalur.findIndex((v) => Math.abs(v.z - zLorong) < 0.01);
    if (i >= 0) return k.jalur.slice(0, i + 1);
    return this.keluarRuang(k);
  }
  /** Kebalikan masukRuang: maju ke depan barisnya, menyamping ke tengah ruangan, lalu keluar lewat pintu. */
  keluarRuang(k) {
    const r = RUANG.find((x) => x.id === k.ruangId);
    if (!r) return [];
    const p = k.grup.position;
    const pintu = ke3d(depanPintu(r));
    if (Math.abs(p.x - pintu.x) < 0.05) return [pintu];
    const depan = k.jalur.length ? p.z : p.z + Peta3D.depan(r);
    return [new THREE.Vector3(p.x, 0, depan), new THREE.Vector3(pintu.x, 0, depan), pintu];
  }
  hancurkan() {
    cancelAnimationFrame(this.frame);
    this.amati.disconnect();
    this.canvas.removeEventListener("webglcontextlost", this.kontekHilang);
    this.canvas.removeEventListener("click", this.klik);
    this.scene.traverse((o) => {
      const m = o;
      m.geometry?.dispose();
      const bahan = m.material;
      for (const b of Array.isArray(bahan) ? bahan : bahan ? [bahan] : []) {
        b.map?.dispose();
        b.dispose();
      }
    });
    this.renderer.dispose();
  }
  // ------------------------------------------------------------------ gedung dan perabot
  bahan(warna, kasar = 0.85) {
    return new THREE.MeshStandardMaterial({ color: warna, roughness: kasar, metalness: 0 });
  }
  kotak(w, h, d, warna, pos, induk = this.dekor) {
    const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), this.bahan(warna));
    m.position.copy(pos);
    m.castShadow = m.receiveShadow = this.kualitas === "penuh";
    induk.add(m);
    return m;
  }
  bangunGedung() {
    const penuh = this.kualitas === "penuh";
    this.scene.fog = new THREE.Fog(15857654, 140, 280);
    this.scene.add(new THREE.HemisphereLight(0xffffff, 0xcfe6e1, penuh ? 1.5 : 2.1));
    const matahari = new THREE.DirectionalLight(0xfdfffe, penuh ? 2.2 : 1.4);
    matahari.position.set(-18, 32, 22);
    if (penuh) {
      matahari.castShadow = true;
      matahari.shadow.mapSize.set(4096, 4096);
      matahari.shadow.bias = -5e-4;
      matahari.shadow.normalBias = 0.03;
      Object.assign(matahari.shadow.camera, { left: -24, right: 24, top: 20, bottom: -20, far: 100 });
    }
    this.scene.add(matahari);
    const halaman = new THREE.Mesh(new THREE.PlaneGeometry(140, 140), this.bahan(15857654, 1));
    halaman.rotation.x = -Math.PI / 2;
    halaman.position.y = -0.32;
    halaman.receiveShadow = penuh;
    this.scene.add(halaman);
    const kisi = new THREE.GridHelper(140, 70, 14018276, 14872300);
    kisi.position.y = -0.31;
    this.scene.add(kisi);
    this.kotak(LEBAR + 2.4, 0.3, DALAM + 2.4, 16777215, new THREE.Vector3(0, -0.15, 0));
    this.kotak(LEBAR + 2.4, 0.02, 4, 15134959, new THREE.Vector3(0, 0.01, LORONG_Z - DALAM / 2));
    this.jalurOranye();
    for (const r of RUANG) {
      const lantai = new THREE.Mesh(new THREE.BoxGeometry(r.w - 0.15, 0.06, r.d - 0.15), this.bahan(r.warna, 0.95));
      lantai.position.copy(ke3d({ x: r.x + r.w / 2, z: r.z + r.d / 2 }, 0.03));
      lantai.receiveShadow = penuh;
      lantai.userData["ruangId"] = r.id;
      this.lantai.push(lantai);
      this.dekor.add(lantai);
      this.dinding(r);
      this.perabot(r);
      this.tulisPapan(r);
    }
  }
  /** Garis oranye di lantai: dari pintu masuk menyusuri lorong, bercabang ke setiap pintu ruangan. */
  jalurOranye() {
    const bahan = new THREE.MeshBasicMaterial({ color: ORANYE, transparent: true, opacity: 0.75 });
    const garis = (a, b) => {
      const panjang = Math.hypot(b.x - a.x, b.z - a.z);
      const g = new THREE.Mesh(new THREE.BoxGeometry(panjang + 0.12, 0.015, 0.12), bahan);
      g.position.copy(ke3d({ x: (a.x + b.x) / 2, z: (a.z + b.z) / 2 }, 0.035));
      g.rotation.y = -Math.atan2(b.z - a.z, b.x - a.x);
      this.dekor.add(g);
    };
    garis({ x: PINTU_MASUK.x, z: DALAM }, { x: PINTU_MASUK.x, z: LORONG_Z });
    garis({ x: PINTU_MASUK.x, z: LORONG_Z }, PINTU_KELUAR);
    for (const r of RUANG) garis(depanPintu(r), titik(r, r.w / 2, 1.1));
  }
  dinding(r) {
    const tinggi = 1.15;
    const putih = this.bahan(16777215, 0.9);
    const lis = new THREE.MeshBasicMaterial({ color: ORANYE });
    const tembok = (a, b, t, beriLis) => {
      const panjang = Math.hypot(b.x - a.x, b.z - a.z);
      if (panjang < 0.05) return;
      const sudut = -Math.atan2(b.z - a.z, b.x - a.x);
      const m = new THREE.Mesh(new THREE.BoxGeometry(panjang + 0.14, t, 0.14), putih);
      m.position.copy(ke3d({ x: (a.x + b.x) / 2, z: (a.z + b.z) / 2 }, t / 2));
      m.rotation.y = sudut;
      m.castShadow = m.receiveShadow = this.kualitas === "penuh";
      this.dekor.add(m);
      if (!beriLis) return;
      const garis = new THREE.Mesh(new THREE.BoxGeometry(panjang + 0.16, 0.06, 0.16), lis);
      garis.position.copy(m.position).setY(t + 0.03);
      garis.rotation.y = sudut;
      this.dekor.add(garis);
    };
    const jauh = atas(r) ? r.z : r.z + r.d;
    const dekat = atas(r) ? r.z + r.d : r.z;
    tembok({ x: r.x, z: jauh }, { x: r.x + r.w, z: jauh }, tinggi, true);
    tembok({ x: r.x, z: r.z }, { x: r.x, z: r.z + r.d }, tinggi, true);
    tembok({ x: r.x + r.w, z: r.z }, { x: r.x + r.w, z: r.z + r.d }, tinggi, true);
    const pintu = 1.5;
    tembok({ x: r.x, z: dekat }, { x: r.x + r.w / 2 - pintu / 2, z: dekat }, 0.35, false);
    tembok({ x: r.x + r.w / 2 + pintu / 2, z: dekat }, { x: r.x + r.w, z: dekat }, 0.35, false);
  }
  /** Perabot sederhana per ruangan. Petugas ditaruh di balik meja menghadap pasien. */
  perabot(r) {
    const v = (u, w, y) => ke3d(titik(r, u, w), y);
    const kayu = 15325378, putih = 16777215, mint = 12575701, gelap = 2829099, oranye = ORANYE;
    const hadap = atas(r) ? 0 : Math.PI;
    switch (r.id) {
      case "tunggu": {
        this.kotak(3.6, 0.85, 0.6, putih, v(2.2, 3.05, 0.42));
        this.kotak(3.6, 0.05, 0.66, kayu, v(2.2, 3.05, 0.87));
        this.kotak(3.62, 0.18, 0.04, oranye, v(2.2, 2.73, 0.6));
        for (const u of [1.3, 3.1]) {
          this.kotak(0.45, 0.3, 0.05, gelap, v(u, 3.1, 1.05));
          this.petugas(v(u, 3.6, 0), hadap, 3104138);
        }
        for (const w of [0.9, 1.8]) for (const du of [0, 0.55]) {
          this.kotak(0.45, 0.08, 0.45, oranye, v(5 + du, w, 0.42));
          this.kotak(0.45, 0.42, 0.08, oranye, v(5 + du, w + 0.22, 0.62));
        }
        this.tanaman(v(0.5, 3.5, 0));
        break;
      }
      case "triage": {
        this.kotak(1.9, 0.45, 0.8, putih, v(1.3, 3.2, 0.28));
        this.kotak(1.9, 0.1, 0.8, mint, v(1.3, 3.2, 0.55));
        this.kotak(0.4, 0.06, 0.4, putih, v(3.3, 2.6, 0.06));
        this.kotak(0.06, 1.3, 0.06, 10134440, v(3.3, 2.78, 0.68));
        this.petugas(v(2.6, 3, 0), hadap, 5223322);
        break;
      }
      case "dokter": {
        for (const u of [1.1, 3, 4.9]) {
          this.kotak(1.2, 0.72, 0.6, kayu, v(u, 3.1, 0.36));
          this.kotak(0.4, 0.3, 0.05, gelap, v(u, 3.15, 0.9));
          this.petugas(v(u, 3.6, 0), hadap, 16053492);
          if (u < 4) this.kotak(0.06, 1, 1, mint, v(u + 0.95, 3, 0.5));
        }
        break;
      }
      case "lab": {
        this.kotak(4.4, 0.85, 0.6, putih, v(2.6, 3.1, 0.42));
        this.kotak(4.4, 0.05, 0.66, 14673902, v(2.6, 3.1, 0.87));
        for (const u of [1, 1.8, 3.4]) this.kotak(0.3, 0.35, 0.3, 13621475, v(u, 3.15, 1.07));
        this.kotak(0.8, 1.6, 0.7, 15659766, v(5.3, 3.35, 0.8));
        this.petugas(v(2.4, 3.65, 0), hadap, 16053492);
        break;
      }
      case "kasir": {
        this.kotak(2.4, 1.5, 0.35, putih, v(1.4, 3.65, 0.75));
        const warna = [15902298, 6990296, 14704766, 8176795, 15913067];
        for (let i = 0; i < 12; i++) {
          this.kotak(0.32, 0.22, 0.2, warna[i % warna.length], v(0.5 + i % 6 * 0.36, 3.55, 0.45 + Math.floor(i / 6) * 0.45));
        }
        this.kotak(1.8, 0.85, 0.55, putih, v(1.3, 2.75, 0.42));
        this.kotak(1.2, 0.85, 0.55, putih, v(3.25, 2.75, 0.42));
        this.kotak(1.2, 0.16, 0.04, oranye, v(3.25, 2.46, 0.6));
        this.petugas(v(1.3, 3.15, 0), hadap, 16053492);
        this.petugas(v(3.25, 3.15, 0), hadap, 3104138);
        break;
      }
      case "keluar": {
        this.kotak(1.6, 2, 0.16, 14472135, v(3, 3.9, 1));
        this.kotak(1.1, 1.7, 0.18, mint, v(3, 3.85, 0.85));
        this.tanaman(v(0.6, 3.4, 0));
        this.tanaman(v(5.4, 3.4, 0));
        break;
      }
    }
  }
  tanaman(pos) {
    this.kotak(0.4, 0.4, 0.4, 15260877, pos.clone().setY(0.2));
    const daun = new THREE.Mesh(new THREE.IcosahedronGeometry(0.45, 0), this.bahan(6267755));
    daun.position.copy(pos).setY(0.78);
    daun.castShadow = this.kualitas === "penuh";
    this.dekor.add(daun);
  }
  petugas(pos, hadap, baju) {
    const o = this.bonekaKotak(new THREE.Color(baju).getStyle());
    o.position.copy(pos);
    o.rotation.y = hadap;
    this.dekor.add(o);
  }
  /** Papan nama oranye melayang di atas ruangan, berisi nomor langkah dan nama ruangan. */
  tulisPapan(r) {
    if (!r.singkat) return;
    const teks = `${r.nomor ? `${r.nomor}  ` : ""}${r.singkat.toUpperCase()}`;
    const lama = this.papan.get(r.id);
    if (lama?.teks === teks) return;
    const c = document.createElement("canvas");
    const g = c.getContext("2d");
    const font = '700 38px "Plus Jakarta Sans", system-ui, sans-serif';
    g.font = font;
    c.width = Math.ceil(g.measureText(teks).width) + 64;
    c.height = 72;
    g.font = font;
    g.fillStyle = "#006b61";
    g.beginPath();
    g.roundRect(0, 0, c.width, c.height, 14);
    g.fill();
    g.fillStyle = "#ffffff";
    g.textBaseline = "middle";
    g.fillText(teks, 32, c.height / 2 + 2);
    const tekstur = new THREE.CanvasTexture(c);
    tekstur.colorSpace = THREE.SRGBColorSpace;
    const sprite = lama?.sprite ?? new THREE.Sprite(new THREE.SpriteMaterial({ depthTest: false, transparent: true }));
    const bahan = sprite.material;
    bahan.map?.dispose();
    bahan.map = tekstur;
    bahan.needsUpdate = true;
    const tinggi = 0.5;
    sprite.scale.set(tinggi * c.width / c.height, tinggi, 1);
    sprite.position.copy(ke3d(titik(r, r.w / 2, r.d - 0.3), 3));
    sprite.renderOrder = 10;
    if (!lama) this.scene.add(sprite);
    sprite.visible = this.fokusRuang === r.id;
    this.papan.set(r.id, { sprite, teks });
  }
  // ------------------------------------------------------------------ karakter
  /** Orang sederhana dari bentuk dasar: kaki, badan kapsul, kepala, rambut. Menghadap +z. */
  bonekaKotak(warnaBaju) {
    const segi = this.kualitas === "penuh" ? 12 : 7;
    const g = new THREE.Group();
    const celana = this.bahan(3160138);
    for (const x of [-0.07, 0.07]) {
      const kaki = new THREE.Mesh(new THREE.CapsuleGeometry(0.055, 0.32, 3, segi), celana);
      kaki.position.set(x, 0.22, 0);
      kaki.name = x < 0 ? "kakiKiri" : "kakiKanan";
      g.add(kaki);
    }
    const badan = new THREE.Mesh(new THREE.CapsuleGeometry(0.15, 0.3, 4, segi), this.bahan(warnaBaju));
    badan.position.y = 0.64;
    badan.name = "baju";
    const kepala = new THREE.Mesh(new THREE.SphereGeometry(0.13, segi, segi), this.bahan(15319712));
    kepala.position.y = 1;
    const rambut = new THREE.Mesh(new THREE.SphereGeometry(0.135, segi, segi, 0, Math.PI * 2, 0, Math.PI / 2), this.bahan(2760988));
    rambut.position.y = 1.02;
    rambut.rotation.x = -0.25;
    g.add(badan, kepala, rambut);
    g.scale.setScalar(SKALA_BONEKA);
    g.traverse((o) => {
      o.castShadow = this.kualitas === "penuh";
    });
    return g;
  }
  buatKarakter(warna, milik, pemandu) {
    const k = { grup: new THREE.Group(), badan: new THREE.Group(), jalur: [], ruangId: "", hilang: false, fase: Math.random() * 6, warna, milik, pemandu };
    if (pemandu) k.grup.add(this.labelKecil(this.namaPemandu || "Pasien contoh"));
    this.pasangBadan(k);
    return k;
  }
  /** Isi grup karakter dengan model orang.glb bila sudah dimuat, atau boneka sederhana. */
  pasangBadan(k) {
    k.grup.remove(k.badan);
    k.campur?.stopAllAction();
    k.campur = void 0;
    k.aksi = void 0;
    k.gaya = void 0;
    if (this.modelOrang && this.salinKerangka) {
      const badan = this.salinKerangka(this.modelOrang.scene);
      badan.scale.setScalar(SKALA_ORANG);
      badan.traverse((o) => {
        const m = o;
        if (!m.isMesh) return;
        m.castShadow = this.kualitas === "penuh";
        const bahan = m.material;
        if (/baju|shirt|kaos/i.test(bahan.name) || /baju|shirt|kaos/i.test(m.name)) {
          m.material = bahan.clone();
          m.name = "baju";
        }
      });
      k.campur = new THREE.AnimationMixer(badan);
      const klip = (pola) => this.modelOrang.animations.find((a) => pola.test(a.name));
      const jalan = klip(/jalan|walk/i);
      const diam = klip(/diam|idle/i);
      const duduk = klip(/duduk|sit/i);
      k.aksi = { jalan: jalan && k.campur.clipAction(jalan), diam: diam && k.campur.clipAction(diam), duduk: duduk && k.campur.clipAction(duduk) };
      k.badan = badan;
    } else {
      k.badan = this.bonekaKotak(k.warna);
    }
    k.grup.add(k.badan);
    this.ubahTampilan(k, k.warna, k.milik);
  }
  ubahTampilan(k, warna, milik) {
    k.warna = warna;
    k.milik = milik;
    k.badan.traverse((o) => {
      const m = o;
      if (m.isMesh && m.name === "baju") m.material.color.set(warna);
    });
    const lama = k.grup.getObjectByName("cincin");
    if (lama) k.grup.remove(lama);
    k.grup.scale.setScalar(milik ? 1.12 : 1);
    if (!milik) return;
    const c = new THREE.Mesh(new THREE.RingGeometry(0.28, 0.38, 28), new THREE.MeshBasicMaterial({ color: 222047, side: THREE.DoubleSide }));
    c.name = "cincin";
    c.rotation.x = -Math.PI / 2;
    c.position.y = 0.07;
    k.grup.add(c);
  }
  /** Ganti warna bahan ke palet Syafira dan tutup huruf "HealtyCare" di gedung dengan papan nama klinik ini. */
  sesuaikanMerek(akar) {
    akar.updateMatrixWorld(true);
    const sudah = /* @__PURE__ */ new Set();
    const huruf = /* @__PURE__ */ new Map();
    const lama = [];
    akar.traverse((o) => {
      const m = o;
      if (!m.isMesh) return;
      const bahan = m.material;
      if (bahan && WARNA_BAHAN[bahan.name] && !sudah.has(bahan)) {
        bahan.color.set(WARNA_BAHAN[bahan.name]);
        sudah.add(bahan);
      }
      if (bahan?.name !== "teks_gelap") return;
      let bagian = m;
      while (bagian && !BAGIAN_PAPAN_NAMA.includes(bagian.name)) bagian = bagian.parent;
      if (!bagian) return;
      const kotak = huruf.get(bagian.name) ?? new THREE.Box3();
      kotak.union(new THREE.Box3().setFromObject(m));
      huruf.set(bagian.name, kotak);
      lama.push(m);
    });
    // Dibuang, bukan sekadar disembunyikan: bagian "luar_*" diatur lagi tampil-tidaknya saat kamera berpindah.
    for (const m of lama) m.removeFromParent();
    if (!this.namaKlinik) return;
    for (const [nama, kotak] of huruf) akar.add(this.buatPapanNama(nama, kotak));
  }
  /** Papan nama: bidang tipis dengan tulisan nama klinik, seukuran dan sepusat dengan huruf lama. */
  buatPapanNama(bagian, kotak) {
    const ukuran = kotak.getSize(new THREE.Vector3());
    const pusat = kotak.getCenter(new THREE.Vector3());
    const hadapX = ukuran.x < ukuran.z;
    const lebar = hadapX ? ukuran.z : ukuran.x;
    const tinggi = ukuran.y;
    const c = document.createElement("canvas");
    c.width = 1024;
    c.height = Math.max(64, Math.round(1024 * tinggi / lebar));
    const g = c.getContext("2d");
    let fs = c.height * 0.8;
    const font = (px) => `800 ${px}px "Plus Jakarta Sans", system-ui, sans-serif`;
    g.font = font(fs);
    while (g.measureText(this.namaKlinik).width > c.width * 0.94 && fs > 12) g.font = font(fs -= 4);
    g.fillStyle = "#00524a";
    g.textAlign = "center";
    g.textBaseline = "middle";
    g.fillText(this.namaKlinik, c.width / 2, c.height / 2 + fs * 0.04);
    const tekstur = new THREE.CanvasTexture(c);
    tekstur.colorSpace = THREE.SRGBColorSpace;
    tekstur.anisotropy = 4;
    const papan = new THREE.Mesh(new THREE.PlaneGeometry(lebar, tinggi), new THREE.MeshBasicMaterial({ map: tekstur, transparent: true, depthWrite: false, toneMapped: false }));
    papan.name = `papan_nama_${bagian}`;
    papan.renderOrder = 5;
    papan.position.copy(pusat);
    if (hadapX) papan.rotation.y = Math.PI / 2;
    papan.position[hadapX ? "x" : "z"] += (hadapX ? ukuran.x : ukuran.z) / 2 + 0.01;
    papan.userData["bagian"] = bagian;
    return papan;
  }
  /** Ruang pendaftaran diperluas ke bekas ruang triage: perabot triage dan sekatnya dibuang, loket digeser ke sana. */
  aturRuangPendaftaran(akar) {
    akar.updateMatrixWorld(true);
    akar.getObjectByName("perabot_triage")?.removeFromParent();
    this.bongkarSekat(akar);
    this.ratakanLantaiPendaftaran(akar);
    this.pindahkanLoket(akar);
    this.tutupPintuTriage(akar);
    this.isiPojokPendaftaran(akar);
    this.rapikanRuangKeluarga(akar);
  }
  /** Buang sekat antara ruang pendaftaran dan bekas ruang triage. */
  bongkarSekat(akar) {
    for (const nama of ["dinding", "dinding_lorong", "dinding_pintu"]) {
      akar.getObjectByName(nama)?.traverse((o) => {
        if (!o.isMesh) return;
        const g = o.geometry.index ? o.geometry.toNonIndexed() : o.geometry;
        const posisi = g.getAttribute("position"), titik = new THREE.Vector3(), dipakai = [];
        for (let i = 0; i < posisi.count; i += 3) {
          const diSekat = [0, 1, 2].every((j) => {
            titik.fromBufferAttribute(posisi, i + j).applyMatrix4(o.matrixWorld);
            return Math.abs(titik.x - X_SEKAT_TRIAGE) < 0.25 && Math.abs(titik.z) < DALAM / 2 + 0.2;
          });
          if (!diSekat) dipakai.push(i, i + 1, i + 2);
        }
        if (dipakai.length < posisi.count) o.geometry = salinTitik(g, dipakai);
      });
    }
  }
  /**
   * Segitiga yang seluruh titiknya memenuhi syarat (koordinat dunia) dibuang dari satu bagian model.
   */
  buangSegitiga(akar, nama, syarat) {
    akar.getObjectByName(nama)?.traverse((o) => {
      if (!o.isMesh) return;
      const g = o.geometry.index ? o.geometry.toNonIndexed() : o.geometry;
      const posisi = g.getAttribute("position"), titik = new THREE.Vector3(), dipakai = [];
      for (let i = 0; i < posisi.count; i += 3) {
        const dibuang = [0, 1, 2].every((j) => syarat(titik.fromBufferAttribute(posisi, i + j).applyMatrix4(o.matrixWorld)));
        if (!dibuang) dipakai.push(i, i + 1, i + 2);
      }
      if (dipakai.length < posisi.count) o.geometry = salinTitik(g, dipakai);
    });
  }
  /** Hapus garis lantai ke pintu bekas triage beserta kusennya, lalu sambung temboknya. */
  tutupPintuTriage(akar) {
    const dekatPintu = (t, lebar) => Math.abs(t.x - X_PINTU_TRIAGE) < lebar;
    this.buangSegitiga(akar, "jalur", (t) => dekatPintu(t, 0.7) && t.z < 2.1);
    // garis lorong disambung lurus di bekas belokannya
    this.balok(akar, "#006b61", [1.4, 0.004, 0.1], [X_PINTU_TRIAGE, 0.03, 2]);
    this.ratakanTembokDepan(akar);
  }
  /**
   * Tembok depan ruang pendaftaran (dari kusen pintu sampai ruang dokter) diganti satu potong utuh, supaya tidak
   * tampak sambungan antar potongan model. Bahannya sama dengan model, tanpa bayangan bawaan.
   */
  ratakanTembokDepan(akar) {
    const [kiri, kanan] = [-12.33, -5.92];
    const bahan = {};
    akar.getObjectByName("dinding_lorong")?.traverse((o) => {
      if (o.isMesh) {
        bahan[o.material.name] = o.material.clone();
        bahan[o.material.name].vertexColors = false;
      }
    });
    // kusen pintu ruang tunggu (x sampai -12,14) dipertahankan
    this.buangSegitiga(akar, "dinding_lorong", (t) => t.x > kiri - 0.01 && t.x < kanan + 0.02 && t.z > 0.35 && t.z < 0.65);
    const panjang = kanan - kiri, tengah = (kiri + kanan) / 2;
    for (const [nama, tinggi, y] of [["putih", 0.5, 0.25], ["peach", 0.03, 0.515]]) {
      const m = this.balok(akar, "#ffffff", [panjang, tinggi, 0.16], [tengah, y, 0.5]);
      if (bahan[nama]) m.material = bahan[nama];
    }
    for (const x of [-12.24]) {
      const kusen = this.balok(akar, "#ffffff", [0.18, 0.75, 0.2], [x, 0.375, 0.5]);
      if (bahan.peach) kusen.material = bahan.peach;
    }
  }
  /** Kursi antrean berisi pasien di depan loket: salinan dua kelompok kursi ruang tunggu. */
  isiPojokPendaftaran(akar) {
    // layar antrean yang dulu menempel di sekat ikut dibuang, supaya tidak berdiri sendiri di tengah ruangan
    this.buangSegitiga(akar, "perabot_tunggu", (t) => t.x > -10.6 && t.x < -10.1 && t.z > -0.22 && t.z < 0.35);
    const mesh = [];
    akar.getObjectByName("perabot_tunggu")?.traverse((o) => o.isMesh && mesh.push(o));
    // [batas kiri, batas kanan, geser] dalam koordinat dunia
    for (const [kiri, kanan, geser] of [[-15.7, -13.4, 5.6], [-12.1, -10.4, 4.1]]) {
      // hanya kursi dan orangnya yang disalin
      for (const o of mesh.filter((m) => /^(kursi|logam|baju|celana|kulit|rambut|hijab|sepatu)/.test(m.material.name))) {
        const g = o.geometry.index ? o.geometry.toNonIndexed() : o.geometry;
        const posisi = g.getAttribute("position"), tengah = new THREE.Vector3(), titik = new THREE.Vector3();
        const dipakai = [];
        for (let i = 0; i < posisi.count; i += 3) {
          tengah.set(0, 0, 0);
          for (let j = 0; j < 3; j++) tengah.add(titik.fromBufferAttribute(posisi, i + j).applyMatrix4(o.matrixWorld));
          tengah.divideScalar(3);
          if (tengah.x > kiri && tengah.x < kanan && tengah.z > -1.9 && tengah.z < 0.1) dipakai.push(i, i + 1, i + 2);
        }
        if (!dipakai.length) continue;
        const salinan = new THREE.Mesh(salinTitik(g, dipakai).applyMatrix4(o.matrixWorld).translate(geser, 0, 0), o.material);
        salinan.castShadow = o.castShadow;
        salinan.receiveShadow = o.receiveShadow;
        akar.add(salinan);
      }
    }
  }
  /** Balok sederhana untuk perabot dan tembok tambahan. */
  balok(akar, warna, ukuran, posisi) {
    const m = new THREE.Mesh(new THREE.BoxGeometry(...ukuran), this.bahan(new THREE.Color(warna).getHex()));
    m.position.set(...posisi);
    m.castShadow = this.kualitas === "penuh";
    m.receiveShadow = m.castShadow;
    akar.add(m);
    return m;
  }
  /** Hilangkan bayangan bawaan model di lantai ruang pendaftaran dan lorong: perabot dan pintunya sudah berubah. */
  ratakanLantaiPendaftaran(akar) {
    let bahan = null;
    for (const nama of ["ruang_triage", "ruang_tunggu", "pelat_lorong"]) {
      akar.getObjectByName(nama)?.traverse((o) => {
        if (!o.isMesh) return;
        o.material = o.material.clone();
        o.material.vertexColors = false;
        if (nama !== "pelat_lorong") {
          bahan = o.material;
        }
      });
    }
    if (!bahan) return;
    const celah = new THREE.Mesh(new THREE.PlaneGeometry(0.4, 4), bahan);
    celah.rotation.x = -Math.PI / 2;
    celah.position.set(X_SEKAT_TRIAGE, 0.012, -1.56);
    celah.receiveShadow = true;
    akar.add(celah);
  }
  /**
   * Meja loket, petugas, dan monitornya menyatu dengan perabot ruang tunggu, jadi dipisahkan per segitiga:
   * yang berada di sudut belakang kiri (bukan tanaman) digeser ke ruang pendaftaran.
   */
  pindahkanLoket(akar) {
    const mesh = [];
    akar.getObjectByName("perabot_tunggu")?.traverse((o) => o.isMesh && mesh.push(o));
    for (const o of mesh) {
      if (/^(pot|tanah|daun)/.test(o.material.name)) continue;
      const g = o.geometry.index ? o.geometry.toNonIndexed() : o.geometry;
      const posisi = g.getAttribute("position"), tengah = new THREE.Vector3(), titik = new THREE.Vector3();
      const tetap = [], pindah = [];
      for (let i = 0; i < posisi.count; i += 3) {
        tengah.set(0, 0, 0);
        for (let j = 0; j < 3; j++) tengah.add(titik.fromBufferAttribute(posisi, i + j).applyMatrix4(o.matrixWorld));
        tengah.divideScalar(3);
        (tengah.z < -1.9 && tengah.x < -11.8 ? pindah : tetap).push(i, i + 1, i + 2);
      }
      if (!pindah.length) continue;
      const salinan = new THREE.Mesh(salinTitik(g, pindah).applyMatrix4(o.matrixWorld).translate(GESER_LOKET, 0, 0), o.material);
      salinan.castShadow = o.castShadow;
      salinan.receiveShadow = o.receiveShadow;
      akar.add(salinan);
      o.geometry = salinTitik(g, tetap);
    }
  }
  /** Ruang keluarga: orang di kursi samping tertutup dinding, jadi hanya dua orang di sofa yang dipertahankan. */
  rapikanRuangKeluarga(akar) {
    akar.updateMatrixWorld(true);
    akar.getObjectByName("perabot_keluar")?.traverse((o) => {
      if (!o.isMesh || !BAHAN_ORANG.test(o.material?.name ?? "")) return;
      const g = o.geometry.index ? o.geometry.toNonIndexed() : o.geometry;
      const posisi = g.getAttribute("position"), titikDunia = new THREE.Vector3(), dipakai = [];
      for (let i = 0; i < posisi.count; i += 3) {
        let x = 0;
        for (let j = 0; j < 3; j++) x += titikDunia.fromBufferAttribute(posisi, i + j).applyMatrix4(o.matrixWorld).x / 3;
        if (x >= BATAS_KURSI_SAMPING) dipakai.push(i, i + 1, i + 2);
      }
      o.geometry = this.majukanKeTepiSofa(salinTitik(g, dipakai), o.matrixWorld);
    });
  }
  /**
   * Di model, paha dan betis penunggu tertanam di bantalan sehingga tampak berlutut. Badan digeser ke tepi depan
   * sofa dan diangkat ke atas bantalan; kaki bagian bawah diregangkan supaya telapaknya tetap di lantai.
   */
  majukanKeTepiSofa(geometri, matriksDunia) {
    const maju = 0.32, naik = 0.14, lutut = 0.5, telapak = 0.08;
    geometri.applyMatrix4(matriksDunia);
    const posisi = geometri.getAttribute("position");
    for (let i = 0; i < posisi.count; i++) {
      const y = posisi.getY(i);
      const tinggiBaru = y >= lutut ? y + naik : y <= telapak ? y : telapak + (y - telapak) * (lutut + naik - telapak) / (lutut - telapak);
      posisi.setXYZ(i, posisi.getX(i), tinggiBaru, posisi.getZ(i) + maju);
    }
    return geometri.applyMatrix4(matriksDunia.clone().invert());
  }
  /**
   * Mobil di model menyatu dengan objek "taman". Segitiga milik tiap mobil dipisahkan menjadi grup sendiri supaya
   * bisa berjalan, lalu ditambah dua sepeda motor buatan kode. Arah maju mengikuti letak lampu depan.
   */
  hidupkanKendaraan(akar) {
    this.kendaraan = [];
    const taman = akar.getObjectByName("taman");
    const jalan = akar.getObjectByName("halaman_jalan");
    if (!taman || !jalan) return;
    akar.updateMatrixWorld(true);
    const mesh = [];
    let aspal = null;
    taman.traverse((o) => o.isMesh && mesh.push(o));
    jalan.traverse((o) => o.isMesh && o.material?.name === "aspal" && (aspal = o));
    if (!aspal) return;
    const batas = new THREE.Box3().setFromObject(aspal);
    const mobil = mesh.filter((m) => /^mobil_/.test(m.material.name)).map((m) => {
      const kotak = new THREE.Box3().setFromObject(m).expandByVector(new THREE.Vector3(0.35, 0.8, 0.35));
      return { kotak, pusat: kotak.getCenter(new THREE.Vector3()), grup: new THREE.Group(), lampu: [] };
    });
    const v = new THREE.Vector3(), tengah = new THREE.Vector3();
    for (const m of mesh) {
      if (!/^(mobil_|kaca_mobil|lampu|gelap)/.test(m.material.name)) continue;
      const g = m.geometry.index ? m.geometry.toNonIndexed() : m.geometry;
      const posisi = g.getAttribute("position");
      const bagian = new Map();
      for (let i = 0; i < posisi.count; i += 3) {
        tengah.set(0, 0, 0);
        for (let j = 0; j < 3; j++) tengah.add(v.fromBufferAttribute(posisi, i + j).applyMatrix4(m.matrixWorld));
        tengah.divideScalar(3);
        const pemilik = mobil.find((c) => c.kotak.containsPoint(tengah)) ?? null;
        if (!bagian.has(pemilik)) bagian.set(pemilik, []);
        bagian.get(pemilik).push(i, i + 1, i + 2);
        if (pemilik && m.material.name === "lampu") pemilik.lampu.push(tengah.x);
      }
      for (const [pemilik, titik] of bagian) {
        if (!pemilik) continue;
        // applyMatrix4 aman di sini: salinTitik sudah mengubah atribut terkuantisasi menjadi float.
        const gb = salinTitik(g, titik).applyMatrix4(m.matrixWorld);
        gb.translate(-pemilik.pusat.x, -pemilik.pusat.y, -pemilik.pusat.z);
        const salinan = new THREE.Mesh(gb, m.material);
        salinan.castShadow = this.kualitas === "penuh";
        pemilik.grup.add(salinan);
      }
      // sisa segitiga (bukan milik mobil) tetap di objek asal, dalam koordinat lokalnya
      m.geometry = salinTitik(g, bagian.get(null) ?? []);
    }
    const gerak = (grup, x, y, z, arah, laju) => {
      grup.position.set(x, y, z);
      this.scene.add(grup);
      this.kendaraan.push({ grup, arah, laju, min: batas.min.x + 1.5, maks: batas.max.x - 1.5 });
    };
    const tengahJalan = (batas.min.z + batas.max.z) / 2;
    for (const c of mobil) {
      const depan = c.lampu.length ? c.lampu.reduce((a, b) => a + b, 0) / c.lampu.length - c.pusat.x : 1;
      const arah = Math.abs(depan) < 0.05 ? c.pusat.z < tengahJalan ? -1 : 1 : Math.sign(depan);
      gerak(c.grup, c.pusat.x, c.pusat.y, c.pusat.z, arah, 0);
    }
    const jalur = (bagian) => batas.min.z + (batas.max.z - batas.min.z) * bagian;
    for (const [arah, warna, bagian] of [[1, "#006b61", 0.64], [-1, "#d98a1c", 0.36]]) {
      const searah = this.kendaraan.filter((k) => k.arah === arah);
      const z = searah.length ? searah.reduce((a, k) => a + k.grup.position.z, 0) / searah.length : jalur(bagian);
      gerak(this.buatMotor(warna, arah), 0, batas.max.y, z, arah, 0);
    }
    this.rapikanLajur();
  }
  /** Kendaraan searah berbagi satu kecepatan dan berjarak rata, supaya tidak saling menembus. */
  rapikanLajur() {
    for (const arah of [1, -1]) {
      const searah = this.kendaraan.filter((k) => k.arah === arah);
      searah.forEach((k, i) => {
        k.laju = arah > 0 ? 3.2 : 2.8;
        k.grup.position.x = k.min + (k.maks - k.min) * (i + (arah > 0 ? 0 : 0.5)) / searah.length;
      });
    }
  }
  /** Sepeda motor beserta pengendaranya, menghadap arah jalannya. Pengendara orang.glb dipasang setelah model dimuat. */
  buatMotor(warna, arah) {
    const g = new THREE.Group();
    const tambah = (geo, c, x, y, z = 0, induk = g) => {
      const m = new THREE.Mesh(geo, new THREE.MeshLambertMaterial({ color: c }));
      m.position.set(x, y, z);
      m.castShadow = this.kualitas === "penuh";
      induk.add(m);
      return m;
    };
    const hitam = 0x24242a, logam = 0x9aa3ad;
    for (const x of [-0.55, 0.58]) {
      tambah(new THREE.TorusGeometry(0.22, 0.075, 10, 24), hitam, x, 0.3);
      tambah(new THREE.CylinderGeometry(0.13, 0.13, 0.07, 18), logam, x, 0.3).rotation.x = Math.PI / 2;
      tambah(new THREE.TorusGeometry(0.31, 0.035, 8, 16, Math.PI * 0.75), warna, x, 0.3).rotation.z = Math.PI * 0.125;
    }
    tambah(new THREE.BoxGeometry(0.5, 0.2, 0.2), hitam, 0, 0.36);
    tambah(new THREE.CapsuleGeometry(0.13, 0.3, 4, 12), warna, 0.14, 0.58).rotation.z = Math.PI / 2 - 0.25;
    tambah(new THREE.BoxGeometry(0.58, 0.16, 0.24), warna, -0.3, 0.54).rotation.z = 0.1;
    tambah(new THREE.CapsuleGeometry(0.085, 0.46, 4, 10), hitam, -0.24, 0.68).rotation.z = Math.PI / 2;
    for (const z of [-0.09, 0.09]) tambah(new THREE.CylinderGeometry(0.028, 0.028, 0.66, 8), logam, 0.48, 0.6, z).rotation.z = 0.32;
    tambah(new THREE.BoxGeometry(0.16, 0.3, 0.24), warna, 0.4, 0.78).rotation.z = 0.32;
    tambah(new THREE.SphereGeometry(0.075, 12, 10), 0xfff7d6, 0.49, 0.82);
    tambah(new THREE.CylinderGeometry(0.024, 0.024, 0.56, 8), hitam, 0.33, 0.95).rotation.x = Math.PI / 2;
    tambah(new THREE.CylinderGeometry(0.045, 0.055, 0.55, 10), logam, -0.42, 0.33, 0.15).rotation.z = Math.PI / 2 + 0.08;
    tambah(new THREE.BoxGeometry(0.06, 0.08, 0.14), 0xd9382f, -0.62, 0.62);
    // boneka sementara; dipakai bila orang.glb tidak bisa dimuat
    const boneka = new THREE.Group();
    g.add(boneka);
    tambah(new THREE.CapsuleGeometry(0.17, 0.38, 4, 10), 0x3a4150, -0.12, 1.08, 0, boneka).rotation.z = -0.3;
    tambah(new THREE.SphereGeometry(0.17, 14, 12), warna, 0.06, 1.54, 0, boneka);
    g.userData.pengendara = { boneka, warna };
    g.rotation.y = arah > 0 ? 0 : Math.PI;
    g.scale.setScalar(1.25);
    return g;
  }
  /** Ganti boneka di atas motor dengan orang.glb berpose duduk, tangan ke setang, memakai helm. */
  dudukkanPengendara() {
    if (!this.modelOrang || !this.salinKerangka) return;
    const klip = this.modelOrang.animations.find((a) => /duduk|sit/i.test(a.name));
    if (!klip) return;
    for (const { grup } of this.kendaraan) {
      const data = grup.userData.pengendara;
      if (!data) continue;
      const orang = this.salinKerangka(this.modelOrang.scene);
      orang.scale.setScalar(SKALA_ORANG / grup.scale.x);
      const campur = new THREE.AnimationMixer(orang);
      campur.clipAction(klip).play();
      campur.update(0);
      orang.updateMatrixWorld(true);
      // Putaran pada sumbu samping badan (model menghadap +z), dihitung di ruang dunia agar tak bergantung sumbu tulang.
      const putar = (nama, sudut) => {
        const tulang = orang.getObjectByName(nama);
        if (!tulang) return;
        const dunia = tulang.parent.getWorldQuaternion(new THREE.Quaternion());
        const tambahan = new THREE.Quaternion().setFromAxisAngle(new THREE.Vector3(1, 0, 0), sudut);
        tulang.quaternion.premultiply(dunia.clone().invert().multiply(tambahan).multiply(dunia));
        orang.updateMatrixWorld(true);
      };
      putar("badan", 0.2);
      putar("lengan_l", -0.72);
      putar("lengan_r", -0.72);
      const titik = (nama) => orang.getObjectByName(nama)?.getWorldPosition(new THREE.Vector3());
      const paha = [titik("paha_l"), titik("paha_r")];
      if (!paha[0] || !paha[1]) continue;
      const pinggul = paha[0].add(paha[1]).multiplyScalar(0.5);
      let rambut = null;
      orang.traverse((o) => {
        if (!o.isMesh) return;
        o.castShadow = this.kualitas === "penuh";
        o.frustumCulled = false;
        if (/baju/i.test(o.material.name)) {
          o.material = o.material.clone();
          o.material.color.set(data.warna);
        }
        if (/rambut/i.test(o.material.name)) rambut = o;
      });
      const wadah = new THREE.Group();
      if (rambut) {
        rambut.computeBoundingBox();
        const kotak = rambut.boundingBox.clone().applyMatrix4(rambut.matrixWorld);
        const ukuran = kotak.getSize(new THREE.Vector3());
        const jari = Math.max(ukuran.x, ukuran.z) * 0.58;
        const helm = new THREE.Mesh(new THREE.SphereGeometry(jari, 18, 14), new THREE.MeshLambertMaterial({ color: data.warna }));
        helm.position.copy(kotak.getCenter(new THREE.Vector3()));
        const kaca = new THREE.Mesh(new THREE.SphereGeometry(jari * 1.03, 18, 8, Math.PI * 0.2, Math.PI * 0.6, Math.PI * 0.38, Math.PI * 0.22), new THREE.MeshLambertMaterial({ color: 0x1d2733 }));
        kaca.position.copy(helm.position);
        kaca.rotation.y = 0;
        wadah.add(helm, kaca);
        rambut.visible = false;
      }
      wadah.add(orang);
      orang.position.sub(pinggul);
      for (const anak of wadah.children) if (anak !== orang) anak.position.sub(pinggul);
      wadah.rotation.y = Math.PI / 2;
      wadah.position.set(-0.2, 0.8, 0);
      data.boneka.removeFromParent();
      grup.add(wadah);
    }
  }
  /** Majukan kendaraan; yang sampai ujung jalan muncul lagi di ujung satunya. */
  jalankanKendaraan(dt) {
    for (const k of this.kendaraan) {
      let x = k.grup.position.x + k.arah * k.laju * dt;
      if (x > k.maks) x = k.min;
      if (x < k.min) x = k.maks;
      k.grup.position.x = x;
    }
  }
  /** Label kecil putih yang melayang di atas kepala karakter. */
  labelKecil(teks) {
    const c = document.createElement("canvas");
    const g = c.getContext("2d");
    const font = '700 30px "Plus Jakarta Sans", system-ui, sans-serif';
    g.font = font;
    c.width = Math.ceil(g.measureText(teks).width) + 36;
    c.height = 50;
    g.font = font;
    g.fillStyle = "#ffffff";
    g.beginPath();
    g.roundRect(0, 0, c.width, c.height, 25);
    g.fill();
    g.fillStyle = "#00524a";
    g.textBaseline = "middle";
    g.fillText(teks, 18, c.height / 2 + 1);
    const tekstur = new THREE.CanvasTexture(c);
    tekstur.colorSpace = THREE.SRGBColorSpace;
    const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: tekstur, depthTest: true, depthWrite: false, transparent: true }));
    const tinggi = 0.26;
    s.scale.set(tinggi * c.width / c.height, tinggi, 1);
    s.position.y = 2.05;
    s.renderOrder = 11;
    return s;
  }
  // ------------------------------------------------------------------ model .glb opsional
  async muatModel() {
    const ada = async (url) => {
      try {
        const r = await fetch(url, { method: "HEAD" });
        return r.ok && !(r.headers.get("content-type") ?? "").includes("text/html");
      } catch {
        return false;
      }
    };
    const [adaKlinik, adaOrang] = await Promise.all([ada(`${ASET}3d/klinik.glb`), ada(`${ASET}3d/orang.glb`)]);
    if (!adaKlinik) throw new Error('klinik.glb tidak tersedia');
    const [{ GLTFLoader }, { MeshoptDecoder }, { clone }] = await Promise.all([
      import("three/addons/loaders/GLTFLoader.js"),
      import("three/addons/libs/meshopt_decoder.module.js"),
      import("three/addons/utils/SkeletonUtils.js")
    ]);
    const loader = new GLTFLoader().setMeshoptDecoder(MeshoptDecoder);
    if (adaKlinik) {
      try {
        const gltf = await loader.loadAsync(`${ASET}3d/klinik.glb`);
        const lantaiModel = [];
        this.sesuaikanMerek(gltf.scene);
        this.aturRuangPendaftaran(gltf.scene);
        this.hidupkanKendaraan(gltf.scene);
        gltf.scene.traverse((o) => {
          const m = o;
          if (!m.isMesh) return;
          m.castShadow = m.receiveShadow = this.kualitas === "penuh";
          if (/^luar_/.test(o.name) || /^luar_/.test(o.parent?.name ?? "")) {
            const b = m.material.clone();
            b.userData["alpha"] = b.opacity;
            b.transparent = true;
            m.material = b;
            this.luar.push(m);
          }
          const id = /^ruang_(\w+)/.exec(o.name)?.[1];
          if (id) {
            m.userData["ruangId"] = id;
            lantaiModel.push(m);
          }
        });
        this.scene.add(gltf.scene);
        this.dekor.visible = false;
        this.siapkanPintu(gltf.scene);
        if (lantaiModel.length) this.lantai.splice(0, this.lantai.length, ...lantaiModel);
        else for (const m of this.lantai) this.scene.attach(m);
        this.fokus(this.fokusRuang, this.geserTeks);
      } catch (e) {
        throw e; // 3D gagal: halaman memakai gambar poster
      }
    }
    if (adaOrang) {
      try {
        this.modelOrang = await loader.loadAsync(`${ASET}3d/orang.glb`);
        this.salinKerangka = clone;
        for (const k of this.karakter.values()) this.pasangBadan(k);
        this.dudukkanPengendara();
      } catch (e) {
        console.warn("orang.glb gagal dimuat, memakai karakter bawaan.", e);
      }
    }
  }
  // ------------------------------------------------------------------ animasi dan interaksi
  putar = () => {
    if (!this.aktif) return;
    this.frame = requestAnimationFrame(this.putar);
    const dt = Math.min(this.jam.getDelta(), 0.1);
    this.waktu += dt;
    this.jalankanKendaraan(dt);
    if (!this.fokusRuang) this.kameraLuar();
    else if (this.fokusRuang === "kasir") this.kameraPulang();
    const a = 1 - Math.exp(-dt * (this.fokusRuang ? 2.2 : 1.2));
    this.posKamera.lerp(this.posTujuan, a);
    this.pandang.lerp(this.pandangTujuan, a);
    const goyang = this.fokusRuang ? 0.25 : 0.6;
    this.kamera.position.set(this.posKamera.x + Math.sin(this.waktu * 0.25) * goyang, this.posKamera.y, this.posKamera.z);
    this.kamera.lookAt(this.pandang);
    const pudar = this.fokusRuang ? 0 : 1;
    if (Math.abs(this.pudar - pudar) > 1e-3) {
      this.pudar += (pudar - this.pudar) * (1 - Math.exp(-dt * 3));
      for (const m of this.luar) {
        const b = m.material;
        b.opacity = this.pudar * (b.userData["alpha"] ?? 1);
        b.depthWrite = this.pudar > 0.97;
        m.visible = this.pudar > 0.02;
      }
    }
    for (const [kunci, k] of this.karakter) {
      const berhenti = k.diamSampai !== void 0 && this.waktu < k.diamSampai;
      const jalan = k.jalur.length > 0 && !berhenti;
      if (berhenti) {
        const r = RUANG.find((x) => x.id === k.ruangId);
        if (r) k.grup.rotation.y = atas(r) ? Math.PI : 0;
      } else if (jalan) {
        const tujuan = k.jalur[0];
        const arah = tujuan.clone().sub(k.grup.position);
        const jarak = arah.length();
        const langkah = KECEPATAN * dt;
        if (jarak > 1e-3) k.grup.rotation.y = Math.atan2(arah.x, arah.z);
        if (jarak <= langkah) {
          k.grup.position.copy(tujuan);
          k.jalur.shift();
          this.capai(k, tujuan);
        } else k.grup.position.add(arah.multiplyScalar(langkah / jarak));
        if (!k.jalur.length && k.hilang) {
          this.scene.remove(k.grup);
          this.karakter.delete(kunci);
          continue;
        }
      } else {
        const r = RUANG.find((x) => x.id === k.ruangId);
        if (k.hadapDiam !== void 0) k.grup.rotation.y = k.hadapDiam;
        else if (r) k.grup.rotation.y = atas(r) ? Math.PI : 0;
      }
      this.gerakkan(k, jalan, berhenti, dt);
    }
    this.gerakkanPintu(dt);
    this.renderer.render(this.scene, this.kamera);
  };
  /** Cari daun pintu geser di model: tiap pasangan kiri/kanan bergeser menjauhi tengahnya sejauh lebar daunnya. */
  siapkanPintu(model) {
    model.updateMatrixWorld(true);
    for (const nama of ["luar_pintu_masuk", "pintu_keluar"]) {
      const daun = ["kiri", "kanan"].map((s) => model.getObjectByName(`${nama}_${s}`)).filter((o) => !!o);
      if (daun.length !== 2) continue;
      const kotak = daun.map((o) => new THREE.Box3().setFromObject(o));
      const pusat = kotak.map((b) => b.getCenter(new THREE.Vector3()));
      const tengah = pusat[0].clone().add(pusat[1]).multiplyScalar(0.5).setY(0);
      daun.forEach((o, i) => {
        const arah = pusat[i].clone().sub(tengah).setY(0);
        const ukuran = kotak[i].getSize(new THREE.Vector3());
        const lebar = Math.abs(arah.x) > Math.abs(arah.z) ? ukuran.x : ukuran.z;
        this.pintu.push({ daun: o, dasar: o.position.clone(), geser: arah.normalize().multiplyScalar(lebar * 0.92), tengah, buka: 0 });
      });
    }
  }
  /** Pintu otomatis: membuka saat ada orang mendekat, menutup lagi setelah semua orang menjauh. */
  gerakkanPintu(dt) {
    const a = 1 - Math.exp(-dt * LAJU_PINTU);
    for (const p of this.pintu) {
      let ada = false;
      for (const k of this.karakter.values()) {
        const dx = k.grup.position.x - p.tengah.x, dz = k.grup.position.z - p.tengah.z;
        if (dx * dx + dz * dz < JARAK_BUKA_PINTU * JARAK_BUKA_PINTU) {
          ada = true;
          break;
        }
      }
      p.buka += ((ada ? 1 : 0) - p.buka) * a;
      p.daun.position.copy(p.dasar).addScaledVector(p.geser, p.buka);
    }
  }
  /** Jalankan acara di titik rute yang baru dicapai. */
  capai(k, titikRute) {
    const a = k.acara?.get(titikRute);
    if (!a) return;
    k.acara.delete(titikRute);
    if (a.berhenti) k.diamSampai = this.waktu + a.berhenti;
    if (a.kabar === "pulang") k.pulang = true;
    else if (a.kabar) {
      if (a.kabar === "keluar") k.diLuar = true;
      if (k.pemandu && !k.hilang) this.saatKabar(a.kabar);
    }
  }
  /** Saat pemandu berjalan pulang dari kasir, kamera mengikuti ke lorong dan pintu keluar. */
  kameraPulang() {
    const pemandu = [...this.karakter.values()].find((k) => k.pemandu && !k.hilang);
    if (!pemandu?.pulang) return;
    const t = ke3d(KAMERA_PULANG);
    this.pandangTujuan.copy(t);
    this.posTujuan.copy(t).add(new THREE.Vector3(0, KAMERA_RUANG.naik, KAMERA_RUANG.mundur));
    if (this.geserTeks) {
      const kanan = t.clone().sub(this.posTujuan).normalize().cross(new THREE.Vector3(0, 1, 0)).normalize().multiplyScalar(KAMERA_RUANG.geser);
      this.posTujuan.add(kanan);
      this.pandangTujuan.add(kanan);
    }
  }
  gerakkan(k, jalan, berhenti, dt) {
    if (k.campur) {
      const diKursi = k.ruangId === "tunggu" || k.dudukDiKursi;
      const gaya = jalan ? "jalan" : diKursi && !berhenti && !k.jalur.length && k.aksi?.duduk ? "duduk" : "diam";
      if (k.gaya !== gaya) {
        k.aksi?.[gaya]?.reset().fadeIn(0.3).play();
        if (k.gaya) k.aksi?.[k.gaya]?.fadeOut(0.3);
        k.gaya = gaya;
      }
      k.campur.update(dt);
      return;
    }
    k.fase += jalan ? dt * 10 : 0;
    const ayun = jalan ? Math.sin(k.fase) * 0.5 : 0;
    const kiri = k.badan.getObjectByName("kakiKiri");
    const kanan = k.badan.getObjectByName("kakiKanan");
    if (kiri) kiri.rotation.x = ayun;
    if (kanan) kanan.rotation.x = -ayun;
    k.badan.position.y = jalan ? Math.abs(Math.sin(k.fase)) * 0.04 : 0;
  }
  ukurUlang() {
    const { clientWidth: w, clientHeight: h } = this.canvas;
    if (!w || !h) return;
    this.renderer.setSize(w, h, false);
    this.kamera.aspect = w / h;
    this.kamera.fov = w / h < 1 ? 44 : 30;
    this.kamera.updateProjectionMatrix();
    this.fokus(this.fokusRuang, this.geserTeks);
    if (!this.aktif) this.renderer.render(this.scene, this.kamera);
  }
  klik = (e) => {
    const kotak = this.canvas.getBoundingClientRect();
    const titikLayar = new THREE.Vector2((e.clientX - kotak.left) / kotak.width * 2 - 1, -((e.clientY - kotak.top) / kotak.height) * 2 + 1);
    this.raycaster.setFromCamera(titikLayar, this.kamera);
    const kena = this.raycaster.intersectObjects(this.lantai, false)[0];
    if (kena) this.saatPilih(kena.object.userData["ruangId"]);
  };
  kontekHilang = (e) => {
    e.preventDefault();
    this.setAktif(false);
    this.saatGagal();
  };
}
export {
  Peta3D
};
