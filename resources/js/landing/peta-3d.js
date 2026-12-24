// Scene 3D hero klinik (diadaptasi dari peta-3d.ts proyek sumber; tipe TypeScript dibuang lewat esbuild, logika sama).
// Bila klinik.glb gagal dimuat, `siap` ditolak supaya halaman memutar video tur.
// Awalan berkas publik; ikut subfolder bila aplikasi dipasang mis. di /klinik (ASSET_URL saat build)
// Alamat dasar aset dari server (data-aset di <html>), supaya benar juga bila aplikasi dipasang di bawah subfolder seperti /klinik.
const ASET = (document.documentElement.dataset.aset || import.meta.env.BASE_URL.replace(/build\/$/, '')).replace(/\/?$/, '/');
import * as THREE from "three";
import { RoomEnvironment } from "three/addons/environments/RoomEnvironment.js";
import { DALAM, JALAN_DATANG, JALAN_KURSI_B, LEBAR, LORONG_Z, PINTU_KELUAR, PINTU_MASUK, RUANG, WARNA_POLI, depanPintu } from "./alur.js";
const JARAK_BUKA_PINTU = 2.2;
const LAJU_PINTU = 5;
const BERHENTI = { loket: 5, kasir: 2.2, farmasi: 2.5 };
const KECEPATAN = 2.2;
const MAKS_KARAKTER = { penuh: 60, ringan: 24 };
const SKALA_ORANG = 1;
const SKALA_BONEKA = 1.5;
const ORANYE = 0x006b61;
const LUAR_JAUH = { pandang: { x: 10.25, z: 10.25, y: 2.8 }, kamera: { x: -10.25, z: 41.75, y: 9 }, geserSempit: 5 };
const LUAR_DEKAT = { pandang: { x: 6.55, z: 12.95, y: 1 }, kamera: { x: -3.75, z: 21.75, y: 4.6 }, geserSempit: 2 };
const LUAR_DEPAN = { pandang: { x: 9, z: 12, y: 3 }, kamera: { x: 9, z: 45, y: 14 }, geserSempit: -1 };
const JARAK_DEKAT_PINTU = 3.5;
/** Warna bahan model yang diganti ke palet brand Syafira (nama bahan di klinik.glb). */
const WARNA_BAHAN = {
  aksen_menara: "#006b61", oranye: "#006b61", papan_047d78: "#006b61", papan_2f9e6b: "#008777",
  // ruang dalam: dinding aksen, lantai, dan perabot mengikuti warna web
  peach: "#8fd0c4", mint: "#c4e9e1", teal: "#008777", garis_hijau: "#00a58f", kursi: "#2f9d8c", kursi_pasien: "#57b5a6", sofa: "#86cabd",
  lantai: "#e9f5f2", lantai_dokter: "#e9f5f2", lantai_kasir: "#e9f5f2", lantai_keluar: "#e9f5f2", lantai_lab: "#e9f5f2", lantai_triage: "#e9f5f2", lantai_tunggu: "#e9f5f2",
};
/** Bagian gedung yang memuat tulisan nama klinik berupa huruf 3D (bahan teks_gelap); diganti papan nama baru. */
const BAGIAN_PAPAN_NAMA = [];
const KAMERA_RUANG = { naik: 15.5, mundur: 12, geser: -4 };
const KAMERA_PULANG = { posisi: { x: 6, z: 20, y: 10 }, pandang: { x: 11.5, z: 8.5, y: 0.5 } };
const ARAH_BAWAH = new THREE.Vector3(0, -1, 0);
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
const termasukFokus = (id, fokus) => id === fokus;
/**
 * Menghentikan kedip pada permukaan sebidang yang saling menutupi dalam satu objek hasil panggang.
 * Dua segitiga yang tepat sebidang berebut kedalaman yang sama, sehingga berkedip saat kamera bergerak.
 * Dari tiap pasangan, yang lebih besar (alas) digeser 2 mm ke belakang per lapis; yang lebih kecil
 * (hiasan atau lis di atasnya) tetap di depan. Tidak ada yang dihapus, jadi tidak ada lubang.
 * Geometri asli tetap tersimpan di userData.indeksAsli.
 * Berupa generator: berhenti sebentar tiap ±8 ms supaya animasi halaman tidak tersendat.
 */
function* geserSebidang(mesh) {
  const geo = mesh.geometry;
  const pos = geo.attributes.position;
  if (!geo.index || !pos) return 0;
  const asli = mesh.userData.indeksAsli || (mesh.userData.indeksAsli = geo.index.array.slice());
  const n = asli.length / 3;
  let mulai = performance.now();
  const habis = () => performance.now() - mulai > 8;
  const V = new Float32Array(n * 9);
  const N = new Float32Array(n * 3);
  const D = new Float32Array(n);
  const LUAS = new Float32Array(n);
  const KOTAK = new Float32Array(n * 6);
  for (let i = 0; i < n; i++) {
    if (i % 1000 === 999 && habis()) {
      yield;
      mulai = performance.now();
    }
    for (let k = 0; k < 3; k++) {
      V[i * 9 + k * 3] = pos.getX(asli[i * 3 + k]);
      V[i * 9 + k * 3 + 1] = pos.getY(asli[i * 3 + k]);
      V[i * 9 + k * 3 + 2] = pos.getZ(asli[i * 3 + k]);
    }
    const bx = V[i * 9 + 3] - V[i * 9], by = V[i * 9 + 4] - V[i * 9 + 1], bz = V[i * 9 + 5] - V[i * 9 + 2];
    const cx = V[i * 9 + 6] - V[i * 9], cy = V[i * 9 + 7] - V[i * 9 + 1], cz = V[i * 9 + 8] - V[i * 9 + 2];
    let nx = by * cz - bz * cy, ny = bz * cx - bx * cz, nz = bx * cy - by * cx;
    const l = Math.hypot(nx, ny, nz) || 1;
    LUAS[i] = l / 2;
    nx /= l; ny /= l; nz /= l;
    N[i * 3] = nx; N[i * 3 + 1] = ny; N[i * 3 + 2] = nz;
    D[i] = nx * V[i * 9] + ny * V[i * 9 + 1] + nz * V[i * 9 + 2];
    for (let a = 0; a < 3; a++) {
      KOTAK[i * 6 + a] = Math.min(V[i * 9 + a], V[i * 9 + 3 + a], V[i * 9 + 6 + a]);
      KOTAK[i * 6 + 3 + a] = Math.max(V[i * 9 + a], V[i * 9 + 3 + a], V[i * 9 + 6 + a]);
    }
  }
  const bidang = new Map();
  for (let i = 0; i < n; i++) {
    const kunci = `${Math.round(N[i * 3] * 50)},${Math.round(N[i * 3 + 1] * 50)},${Math.round(N[i * 3 + 2] * 50)},${Math.round(D[i] * 200)}`;
    const daftar = bidang.get(kunci);
    if (daftar) daftar.push(i);
    else bidang.set(kunci, [i]);
  }
  // Titik (px,py,pz) ada di dalam segitiga j (diukur pada bidang normal segitiga i)
  const didalam = (px, py, pz, j, i) => {
    let plus = 0, minus = 0;
    for (let k = 0; k < 3; k++) {
      const ax = V[j * 9 + k * 3], ay = V[j * 9 + k * 3 + 1], az = V[j * 9 + k * 3 + 2];
      const q = ((k + 1) % 3) * 3;
      const ex = V[j * 9 + q] - ax, ey = V[j * 9 + q + 1] - ay, ez = V[j * 9 + q + 2] - az;
      const fx = px - ax, fy = py - ay, fz = pz - az;
      const s = (ey * fz - ez * fy) * N[i * 3] + (ez * fx - ex * fz) * N[i * 3 + 1] + (ex * fy - ey * fx) * N[i * 3 + 2];
      if (s > 1e-7) plus++;
      else if (s < -1e-7) minus++;
    }
    return plus === 3 || minus === 3;
  };
  const sampel = (i) => {
    const mx = (V[i * 9] + V[i * 9 + 3] + V[i * 9 + 6]) / 3, my = (V[i * 9 + 1] + V[i * 9 + 4] + V[i * 9 + 7]) / 3, mz = (V[i * 9 + 2] + V[i * 9 + 5] + V[i * 9 + 8]) / 3;
    const hasil = [[mx, my, mz]];
    for (let k = 0; k < 3; k++) hasil.push([V[i * 9 + k * 3] * 0.85 + mx * 0.15, V[i * 9 + k * 3 + 1] * 0.85 + my * 0.15, V[i * 9 + k * 3 + 2] * 0.85 + mz * 0.15]);
    return hasil;
  };
  const diBawah = Array.from({ length: n }, () => null); // diBawah[besar] = segitiga lebih kecil yang menimpanya
  const uji = (i, j) => {
    if (i === j || N[i * 3] * N[j * 3] + N[i * 3 + 1] * N[j * 3 + 1] + N[i * 3 + 2] * N[j * 3 + 2] < 0.9995) return;
    for (let k = 0; k < 3; k++) {
      if (Math.abs(N[i * 3] * V[j * 9 + k * 3] + N[i * 3 + 1] * V[j * 9 + k * 3 + 1] + N[i * 3 + 2] * V[j * 9 + k * 3 + 2] - D[i]) > 0.001) return;
    }
    for (let a = 0; a < 3; a++) if (KOTAK[i * 6 + a] > KOTAK[j * 6 + 3 + a] || KOTAK[j * 6 + a] > KOTAK[i * 6 + 3 + a]) return;
    if (!(sampel(j).some((t) => didalam(t[0], t[1], t[2], i, i)) || sampel(i).some((t) => didalam(t[0], t[1], t[2], j, i)))) return;
    const kecil = LUAS[i] < LUAS[j] || (LUAS[i] === LUAS[j] && i < j) ? i : j;
    const besar = kecil === i ? j : i;
    (diBawah[besar] || (diBawah[besar] = [])).push(kecil);
  };
  for (const [kunci, daftar] of bidang) {
    const [a, b, c, d] = kunci.split(",").map(Number);
    const gabung = daftar.slice();
    for (const geser of [-1, 1]) {
      const tetangga = bidang.get(`${a},${b},${c},${d + geser}`);
      if (tetangga) gabung.push(...tetangga);
    }
    if (gabung.length < 2) continue;
    const sel = new Map();
    const besar = [];
    for (const i of gabung) {
      const lo = [0, 1, 2].map((a2) => Math.floor(KOTAK[i * 6 + a2]));
      const hi = [0, 1, 2].map((a2) => Math.floor(KOTAK[i * 6 + 3 + a2]));
      if ((hi[0] - lo[0] + 1) * (hi[1] - lo[1] + 1) * (hi[2] - lo[2] + 1) > 60) { besar.push(i); continue; }
      for (let x = lo[0]; x <= hi[0]; x++) for (let y = lo[1]; y <= hi[1]; y++) for (let z = lo[2]; z <= hi[2]; z++) {
        const kk = `${x},${y},${z}`;
        const isi = sel.get(kk);
        if (isi) isi.push(i);
        else sel.set(kk, [i]);
      }
    }
    for (const isi of sel.values()) {
      if (isi.length >= 400) continue;
      for (let u = 0; u < isi.length; u++) for (let v = u + 1; v < isi.length; v++) uji(Math.min(isi[u], isi[v]), Math.max(isi[u], isi[v]));
    }
    for (const i of besar) for (const j of gabung) uji(Math.min(i, j), Math.max(i, j));
    if (habis()) {
      yield;
      mulai = performance.now();
    }
  }
  // Lapis: segitiga paling kecil di depan (0); yang menimpa lapis lain bergeser satu lapis lebih jauh
  const urut = Array.from({ length: n }, (_, i) => i).sort((p, q) => LUAS[p] - LUAS[q] || p - q);
  const lapis = new Uint8Array(n);
  let bergeser = 0;
  for (const i of urut) {
    if (!diBawah[i]) continue;
    for (const j of diBawah[i]) lapis[i] = Math.max(lapis[i], Math.min(6, lapis[j] + 1));
    bergeser++;
  }
  if (!bergeser) return 0;
  // Segitiga yang bergeser diberi titik sendiri (tidak berbagi dengan tetangga), lalu didorong ke belakang
  const JARAK = 0.002;
  const lama = Object.entries(geo.attributes);
  const baruVertex = [];
  for (let i = 0; i < n; i++) if (lapis[i]) baruVertex.push(i);
  const awal = pos.count;
  const total = awal + baruVertex.length * 3;
  const indeks = new Uint32Array(asli.length);
  indeks.set(asli);
  const salinan = lama.map(([nm, a]) => {
    const arr = new Float32Array(total * a.itemSize);
    const komponen = [a.getX.bind(a), a.itemSize > 1 && a.getY.bind(a), a.itemSize > 2 && a.getZ.bind(a), a.itemSize > 3 && a.getW.bind(a)];
    for (let v = 0; v < awal; v++) for (let c = 0; c < a.itemSize; c++) arr[v * a.itemSize + c] = komponen[c](v);
    return { nm, a, arr, komponen };
  });
  baruVertex.forEach((i, urutan) => {
    const jarak = JARAK * lapis[i];
    for (let k = 0; k < 3; k++) {
      const dari = asli[i * 3 + k];
      const ke = awal + urutan * 3 + k;
      indeks[i * 3 + k] = ke;
      for (const { nm, a, arr, komponen } of salinan) {
        for (let c = 0; c < a.itemSize; c++) {
          let nilai = komponen[c](dari);
          if (nm === "position") nilai -= N[i * 3 + c] * jarak;
          arr[ke * a.itemSize + c] = nilai;
        }
      }
    }
  });
  for (const { nm, a, arr } of salinan) geo.setAttribute(nm, new THREE.BufferAttribute(arr, a.itemSize));
  geo.setIndex(new THREE.BufferAttribute(indeks, 1));
  return bergeser;
}
/** Warna lis hijau di dinding, pintu, dan lantai (garis_hijau). */
const LIS_HIJAU = [0, 165, 143];
const sudahDirata = new WeakSet();
/**
 * Lis hijau di atlas hasil panggang berbintik, bergradasi sampai kehitaman, dan tepinya bercampur latar hitam atlas.
 * Piksel hijau yang jenuh (terang maupun gelap) dijadikan satu warna rata, lalu hijau itu dilebarkan 5 piksel ke latar
 * yang hampir hitam di sekitarnya agar mipmap tidak mencampurnya dengan hitam. Hijau muda (dinding aqua dan sofa) dan
 * permukaan gelap berbayang tidak disentuh. Bagian lis yang kena cahaya (hijau mint) dan satu lapis tepi yang
 * setengah hijau ikut diratakan.
 */
function ratakanHijau(tekstur, anisotropi) {
  const gambar = tekstur?.image;
  if (!gambar || sudahDirata.has(tekstur)) return;
  sudahDirata.add(tekstur);
  const { width: w, height: h } = gambar;
  const kanvas = document.createElement("canvas");
  kanvas.width = w;
  kanvas.height = h;
  const ctx = kanvas.getContext("2d", { willReadFrequently: true });
  ctx.drawImage(gambar, 0, 0);
  const piksel = ctx.getImageData(0, 0, w, h);
  const d = piksel.data;
  const hijau = new Uint8Array(w * h);
  const antre = new Int32Array(w * h);
  let ujung = 0;
  for (let j = 0, i = 0; j < hijau.length; j++, i += 4) {
    const r = d[i], g = d[i + 1], b = d[i + 2];
    const maks = Math.max(r, g, b);
    if (maks < 14) continue;
    const selisih = maks - Math.min(r, g, b);
    const jenuh = selisih / maks;
    if (jenuh < 0.2) continue;
    const warna = maks === g ? 2 + (b - r) / selisih : maks === b ? 4 + (r - g) / selisih : ((g - b) / selisih + 6) % 6;
    const derajat = warna * 60;
    if (derajat > 145 && derajat < 195 && (jenuh >= 0.5 || (jenuh >= 0.36 && maks >= 170))) {
      hijau[j] = 1;
      antre[ujung++] = j;
    }
  }
  const jarak = new Uint8Array(w * h);
  for (let kepala = 0; kepala < ujung; kepala++) {
    const j = antre[kepala];
    if (jarak[j] >= 5) continue;
    const x = j % w;
    for (const n of [x > 0 ? j - 1 : -1, x < w - 1 ? j + 1 : -1, j >= w ? j - w : -1, j < w * h - w ? j + w : -1]) {
      if (n < 0 || hijau[n]) continue;
      const k = n * 4;
      const nr = d[k], ng = d[k + 1], nb = d[k + 2];
      const nMaks = Math.max(nr, ng, nb);
      if (nMaks >= 40) {
        // Tepi lis yang setengah hijau (campuran dengan dinding): ikut diratakan, tapi hanya selapis.
        if (jarak[j] !== 0 || nMaks < 60) continue;
        const nSel = nMaks - Math.min(nr, ng, nb);
        if (nSel / nMaks < 0.22) continue;
        const nWarna = nMaks === ng ? 2 + (nb - nr) / nSel : nMaks === nb ? 4 + (nr - ng) / nSel : ((ng - nb) / nSel + 6) % 6;
        if (nWarna * 60 <= 145 || nWarna * 60 >= 195) continue;
      }
      hijau[n] = 1;
      jarak[n] = jarak[j] + 1;
      antre[ujung++] = n;
    }
  }
  for (let j = 0, i = 0; j < hijau.length; j++, i += 4) {
    if (!hijau[j]) continue;
    d[i] = LIS_HIJAU[0];
    d[i + 1] = LIS_HIJAU[1];
    d[i + 2] = LIS_HIJAU[2];
    d[i + 3] = 255;
  }
  ctx.putImageData(piksel, 0, 0);
  tekstur.image = kanvas;
  tekstur.anisotropy = anisotropi;
  tekstur.needsUpdate = true;
}
class Peta3D {
  constructor(canvas, kualitas, saatPilih, saatGagal, saatKabar = () => {
  }) {
    this.canvas = canvas;
    this.kualitas = kualitas;
    this.saatPilih = saatPilih;
    this.saatGagal = saatGagal;
    this.saatKabar = saatKabar;
    const penuh = kualitas === "penuh";
    this.renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: penuh ? "high-performance" : "low-power" });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, penuh ? 2 : 1.25));
    this.renderer.shadowMap.enabled = penuh;
    this.renderer.shadowMap.type = THREE.VSMShadowMap;
    this.renderer.outputColorSpace = THREE.SRGBColorSpace;
    // Pengolahan warna sama dengan render Blender (AgX); bahan hasil panggang mematikannya sendiri.
    this.renderer.toneMapping = THREE.AgXToneMapping;
    this.renderer.toneMappingExposure = 1;
    this.siapkanMsaa(penuh);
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
  /** Target gambar MSAA 8x di desktop; null = langsung ke kanvas (MSAA 4x bawaan). */
  sasaranMsaa = null;
  adeganSalin = null;
  kameraSalin = null;
  /** Nama pada label di atas kepala pemandu; kosong = tanpa label. Diisi pemanggil sebelum model dimuat. */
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
  /** Permukaan tempat orang berjalan (mesh pijak_* di klinik.glb, tak terlihat), untuk menentukan tinggi pijakan. */
  pijak = [];
  // Atap dan fasad depan dari klinik.glb (objek "luar_*"): tampil saat melihat gedung dari luar,
  // memudar saat kamera masuk ke ruangan supaya isi ruangan terlihat.
  luar = [];
  pudar = 1;
  pintu = [];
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
    } else if (r.kamera) {
      this.pasangKamera(r.kamera);
    } else {
      const tengah = ke3d({ x: r.x + r.w / 2, z: r.z + r.d / 2 });
      this.pandangTujuan.copy(tengah);
      this.posTujuan.copy(tengah).add(new THREE.Vector3(0, KAMERA_RUANG.naik, atas(r) ? KAMERA_RUANG.mundur : -KAMERA_RUANG.mundur));
      if (geserTeks) this.geserKamera();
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
  }
  /**
   * Tempatkan kamera dari data denah: posisi dan titik pandang (x, z, tinggi).
   * Di jendela yang lebih sempit dari 16:9, kamera dimundurkan supaya lebar ruangan tetap terlihat.
   */
  pasangKamera(kamera) {
    this.pandangTujuan.copy(ke3d(kamera.pandang, kamera.pandang.y));
    this.posTujuan.copy(ke3d(kamera.posisi, kamera.posisi.y));
    const mundur = Math.max(1, 16 / 9 / this.kamera.aspect);
    if (mundur > 1) this.posTujuan.sub(this.pandangTujuan).multiplyScalar(mundur).add(this.pandangTujuan);
  }
  /** Di layar lebar, isi scene digeser sedikit ke samping supaya tidak tertutup teks. */
  geserKamera() {
    const maju = this.pandangTujuan.clone().sub(this.posTujuan).normalize();
    const kanan = maju.cross(new THREE.Vector3(0, 1, 0)).normalize();
    const geser = kanan.multiplyScalar(KAMERA_RUANG.geser);
    this.posTujuan.add(geser);
    this.pandangTujuan.add(geser);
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
      const tujuan = this.dipijak(ke3d(p.slot));
      let k = this.karakter.get(p.kunci);
      const warna = p.milik ? "#00524a" : p.pemandu ? "#006b61" : WARNA_POLI[p.urutanPoli % WARNA_POLI.length];
      if (!k) {
        k = this.buatKarakter(warna, p.milik, p.pemandu);
        this.scene.add(k.grup);
        this.karakter.set(p.kunci, k);
        // Hanya pemandu yang berjalan datang dari jalan. Pasien antrean langsung berada di ruangannya, sebab
        // semuanya berangkat dari satu titik akan tampak sebagai satu orang yang lalu pecah jadi banyak.
        if (k.pemandu) {
          const pintu = this.dipijak(ke3d(PINTU_MASUK));
          k.grup.position.copy(this.dipijak(ke3d(JALAN_DATANG[0])));
          k.jalur = [
            ...JALAN_DATANG.slice(1).map((t) => this.dipijak(ke3d(t))),
            pintu,
            ...this.masukRuang(p.ruang, p.slot, k, true)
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
        k.slotKini = p.slot;
      } else if (!k.jalur.length && !k.ruteKhusus && k.grup.position.distanceTo(tujuan) > 0.05) {
        k.jalur = [tujuan];
      }
      k.ruangId = p.ruang.id;
      k.slotKini = p.slot;
      if (k.milik !== p.milik || k.warna !== warna) this.ubahTampilan(k, warna, p.milik);
    }
    for (const [kunci, k] of this.karakter) {
      if (ada.has(kunci) || k.hilang) continue;
      k.hilang = true;
      if (k.diLuar) continue;
      k.diamSampai = void 0;
      k.jalur = [...this.keLorong(k), this.dipijak(ke3d({ x: PINTU_KELUAR.x, z: LORONG_Z })), this.dipijak(ke3d(PINTU_KELUAR))];
    }
  }
  tandai(k, titikRute, acara) {
    (k.acara ??= /* @__PURE__ */ new Map()).set(titikRute, acara);
  }
  /** Naikkan titik ke permukaan pijakan (mesh pijak_*) tepat di bawahnya; tanpa pijakan, y = 0. */
  dipijak(v) {
    if (!this.pijak.length) return v;
    this.raycaster.set(new THREE.Vector3(v.x, 5, v.z), ARAH_BAWAH);
    const kena = this.raycaster.intersectObjects(this.pijak, false)[0];
    v.y = kena ? kena.point.y : 0;
    return v;
  }
  /**
   * Rute masuk ke ruang: dari lorong lewat pintunya, titik antara tiap slot, lalu ke slotnya (tidak menembus kursi).
   * dariLuar: baru datang dari pintu masuk gedung, lewat lobi langsung ke tujuan (tanpa lorong bila tujuannya ruang tunggu).
   * Pemandu punya rute cerita sendiri di dua ruangan:
   * - Pendaftaran: berhenti dulu di loket (mendaftar), baru duduk di kursinya.
   * - Farmasi & kasir: bayar di kasir, ambil obat di farmasi, lalu pulang lewat pintu keluar dan menjauh dari gedung.
   */
  masukRuang(r, slot, k, dariLuar = false) {
    const tunggu = RUANG.find((x) => x.id === "tunggu");
    const titikRute = [];
    if (dariLuar) {
      titikRute.push({ x: PINTU_MASUK.x, z: JALAN_KURSI_B });
      if (r.id !== "tunggu") titikRute.push(...tunggu.masuk.slice().reverse());
    }
    if (!(dariLuar && r.id === "tunggu")) titikRute.push(...r.masuk);
    if (k) {
      k.ruteKhusus = !!k.pemandu && (r.id === "tunggu" || r.id === "kasir" || !!slot.duduk);
      k.dudukDiKursi = !!slot.duduk;
      k.hadapDiam = slot.hadap;
    }
    const rute = titikRute.map((t) => ke3d(t));
    if (k?.pemandu && r.id === "tunggu") {
      const loket = ke3d(r.loket);
      this.tandai(k, loket, { berhenti: BERHENTI.loket, hadap: r.loket.hadap });
      rute.push(loket);
    } else if (k?.pemandu && r.id === "kasir") {
      const kasir = ke3d(r.kasir);
      const farmasi = ke3d(r.farmasi);
      const keluarRuangan = ke3d({ x: r.farmasi.x, z: LORONG_Z });
      const pintuKeluar = ke3d(PINTU_KELUAR);
      this.tandai(k, kasir, { berhenti: BERHENTI.kasir, hadap: r.kasir.hadap });
      this.tandai(k, farmasi, { berhenti: BERHENTI.farmasi, hadap: r.farmasi.hadap });
      this.tandai(k, keluarRuangan, { kabar: "pulang" });
      this.tandai(k, pintuKeluar, { kabar: "keluar" });
      rute.push(kasir, farmasi, keluarRuangan, pintuKeluar, ...r.jalanPulang.map((t) => ke3d(t)));
      return rute.map((v) => this.dipijak(v));
    }
    rute.push(...(slot.via ?? []).map((t) => ke3d(t)), ke3d(slot));
    const jalur = rute.filter((v, i) => i === 0 || v.distanceTo(rute[i - 1]) > 0.01);
    return jalur.map((v) => this.dipijak(v));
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
  /** Kebalikan masukRuang: dari slot mundur lewat titik antaranya, lalu titik masuk ruang dibalik sampai ke lorong. */
  keluarRuang(k) {
    const r = RUANG.find((x) => x.id === k.ruangId);
    if (!r?.masuk) return [];
    const p = k.grup.position;
    const rute = [];
    if (k.jalur.length) {
      // Sedang berjalan di ruang tunggu (mis. dari pintu masuk ke loket): turun dulu ke celah di depan baris kursi.
      if (r.id === "tunggu" && p.z + DALAM / 2 > JALAN_KURSI_B) rute.push(new THREE.Vector3(p.x, 0, JALAN_KURSI_B - DALAM / 2));
    } else {
      rute.push(...(k.slotKini?.via ?? []).slice().reverse().map((t) => ke3d(t)));
    }
    rute.push(...r.masuk.slice().reverse().map((t) => ke3d(t)));
    return rute.map((v) => this.dipijak(v));
  }
  hancurkan() {
    this.sudahDihancurkan = true;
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
    this.scene.environment?.dispose();
    this.sasaranMsaa?.dispose();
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
    try {
      const lingkungan = new THREE.PMREMGenerator(this.renderer);
      this.scene.environment = lingkungan.fromScene(new RoomEnvironment(), 0.04).texture;
      this.scene.environmentIntensity = penuh ? 0.45 : 0.6;
      lingkungan.dispose();
    } catch {
      console.warn("peta-3d: environment dimatikan");
    }
    this.scene.add(new THREE.HemisphereLight(0xe3f0ff, 0xc9d8c6, penuh ? 0.6 : 1.2));
    const matahari = new THREE.DirectionalLight(0xfff1dc, penuh ? 3 : 1.6);
    matahari.position.set(-18, 32, 22);
    if (penuh) {
      matahari.castShadow = true;
      matahari.shadow.mapSize.set(4096, 4096);
      matahari.shadow.bias = -5e-4;
      matahari.shadow.normalBias = 0.03;
      Object.assign(matahari.shadow.camera, { left: -30, right: 30, top: 28, bottom: -28, far: 120 });
      matahari.shadow.radius = 4;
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
    if (pemandu && this.namaPemandu) k.grup.add(this.labelKecil(this.namaPemandu));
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
    const warnaHuruf = /* @__PURE__ */ new Map();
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
      warnaHuruf.set(bagian.name, `#${bahan.color.getHexString()}`);
      lama.push(m);
    });
    // Dibuang, bukan sekadar disembunyikan: bagian "luar_*" diatur lagi tampil-tidaknya saat kamera berpindah.
    for (const m of lama) m.removeFromParent();
    if (!this.namaKlinik) return;
    for (const [nama, kotak] of huruf) akar.add(this.buatPapanNama(nama, kotak, warnaHuruf.get(nama)));
  }
  /** Papan nama: bidang tipis dengan tulisan nama klinik, seukuran dan sepusat dengan huruf lama, berwarna sama dengan huruf lama. */
  buatPapanNama(bagian, kotak, warna = "#00524a") {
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
    g.fillStyle = warna;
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
  /**
   * Strip penutup di atas dinding dekat IGD (tutup_celah) terdiri dari dua petak dengan sela sekitar 0,95 m,
   * sehingga dari atas tampak lubang hitam. Petak ketiga ditambahkan di sela itu, searah dan setekstur petak lain.
   */
  tambalCelah(akar) {
    const mesh = akar.getObjectByName("tutup_celah");
    const geo = mesh?.geometry;
    if (!geo || geo.attributes.position.count !== 8 || !geo.index) return;
    const { position: pos, uv, normal } = geo.attributes;
    const bawahPetakA = Math.min(pos.getZ(0), pos.getZ(1), pos.getZ(2), pos.getZ(3));
    const atasPetakB = Math.max(pos.getZ(4), pos.getZ(5), pos.getZ(6), pos.getZ(7));
    if (!(bawahPetakA > atasPetakB)) return;
    const x0 = Math.min(pos.getX(0), pos.getX(1));
    const x1 = Math.max(pos.getX(0), pos.getX(1));
    const p = [], u = [], n = [];
    for (let i = 0; i < 8; i++) {
      p.push(pos.getX(i), pos.getY(i), pos.getZ(i));
      u.push(uv.getX(i), uv.getY(i));
      n.push(normal.getX(i), normal.getY(i), normal.getZ(i));
    }
    for (const [x, z] of [[x0, bawahPetakA], [x1, bawahPetakA], [x1, atasPetakB], [x0, atasPetakB]]) {
      p.push(x, pos.getY(0), z);
      u.push(uv.getX(0), uv.getY(0));
      n.push(normal.getX(0), normal.getY(0), normal.getZ(0));
    }
    const baru = new THREE.BufferGeometry();
    baru.setAttribute("position", new THREE.Float32BufferAttribute(p, 3));
    baru.setAttribute("uv", new THREE.Float32BufferAttribute(u, 2));
    baru.setAttribute("normal", new THREE.Float32BufferAttribute(n, 3));
    baru.setIndex([...geo.index.array, 8, 9, 10, 8, 10, 11]);
    mesh.geometry = baru;
    geo.dispose();
  }
  /** Menggeser permukaan sebidang satu per satu di sela bingkai, agar halaman tidak tersendat. */
  hentikanKedip(akar) {
    const antre = [];
    akar.traverse((o) => {
      if (o.isMesh && o.name !== "langit" && /^baked_/.test(o.material.name)) antre.push(o);
    });
    let langkah = null;
    const kerjakan = () => {
      if (this.sudahDihancurkan) return;
      try {
        if (!langkah) {
          const mesh = antre.shift();
          if (!mesh) return;
          langkah = geserSebidang(mesh);
        }
        const awal = performance.now();
        while (performance.now() - awal < 8) {
          if (langkah.next().done) {
            langkah = null;
            break;
          }
        }
      } catch (e) {
        console.warn("Penataan permukaan sebidang dilewati", e);
        langkah = null;
      }
      setTimeout(kerjakan, 16);
    };
    setTimeout(kerjakan, 400);
  }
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
        this.hidupkanKendaraan(gltf.scene);
        gltf.scene.traverse((o) => {
          const m = o;
          if (!m.isMesh) return;
          if (/^pijak_/.test(o.name)) {
            m.visible = false;
            m.material.side = THREE.DoubleSide;
            this.pijak.push(m);
            return;
          }
          m.castShadow = m.receiveShadow = this.kualitas === "penuh";
          if (m.material.name === "tile_beton_tex" && m.material.map) {
            m.material.map.anisotropy = Math.min(8, this.renderer.capabilities.getMaxAnisotropy());
          }
          if (m.material.name === "daun_kartu") {
            // Kartu daun: potong lewat alpha gambar, dua sisi; tepi dihaluskan oleh MSAA
            Object.assign(m.material, { alphaTest: 0.5, transparent: false, depthWrite: true, side: THREE.DoubleSide, alphaToCoverage: false });
            m.material.color.setScalar(1.5);
            m.material.emissive.set(0xffffff);
            m.material.emissiveMap = m.material.map;
            m.material.emissiveIntensity = 0.42;
            m.receiveShadow = false;
          }
          if (/^baked_/.test(m.material.name)) {
            // Cahaya sudah dipanggang ke tekstur: pakai bahan tanpa lampu dan tanpa tone mapping (AgX sudah diterapkan saat memanggang)
            if (m.material.name === "baked_gedung" || m.material.name === "baked_luar") ratakanHijau(m.material.map, Math.min(8, this.renderer.capabilities.getMaxAnisotropy()));
            const polos = new THREE.MeshBasicMaterial({ map: m.material.map, toneMapped: false, name: m.material.name });
            m.material.dispose();
            m.material = polos;
            m.receiveShadow = false;
          }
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
        this.tambalCelah(gltf.scene);
        this.hentikanKedip(gltf.scene);
        this.siapkanPintu(gltf.scene);
        gltf.scene.updateMatrixWorld(true);
        if (!this.pijak.length) console.warn("klinik.glb: permukaan pijak_* tidak ada");
        for (const r of RUANG) if (r.masuk && !lantaiModel.some((m) => m.userData["ruangId"] === r.id)) console.warn(`klinik.glb tidak lengkap: objek ruang_${r.id} tidak ada`);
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
        // Bahan hasil panggang selalu menulis kedalaman: tanpa itu sisi dalam yang gelap tergambar di atas sisi luar saat memudar.
        b.depthWrite = b.isMeshBasicMaterial || this.pudar > 0.97;
        m.visible = this.pudar > 0.02;
      }
    }
    for (const [kunci, k] of this.karakter) {
      const berhenti = k.diamSampai !== void 0 && this.waktu < k.diamSampai;
      const jalan = k.jalur.length > 0 && !berhenti;
      if (berhenti) {
        const r = RUANG.find((x) => x.id === k.ruangId);
        if (k.hadapBerhenti !== void 0) k.grup.rotation.y = k.hadapBerhenti;
        else if (r) k.grup.rotation.y = atas(r) ? Math.PI : 0;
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
    this.gambar();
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
    if (a.berhenti) {
      k.diamSampai = this.waktu + a.berhenti;
      k.hadapBerhenti = a.hadap;
    }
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
    this.pasangKamera(KAMERA_PULANG);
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
  /**
   * Kanvas bawaan hanya MSAA 4x, sedangkan tepi kontras tinggi yang bergoyang tampak merayap.
   * Di desktop adegan digambar ke target 8x lalu disalin ke kanvas. Penanda isXRRenderTarget membuat
   * three.js tetap memakai AgX dan menyandikan sRGB seperti ke kanvas, jadi warna tidak berubah.
   * Format RGBA8 dipaksa agar buffer 8x dan hasil resolve-nya sama formatnya (tanpa itu resolve gagal).
   */
  siapkanMsaa(penuh) {
    const gl = this.renderer.getContext();
    const sampel = Math.min(8, gl.getParameter(gl.MAX_SAMPLES));
    if (!penuh || sampel < 8) return;
    const target = new THREE.WebGLRenderTarget(1, 1, { samples: sampel, type: THREE.UnsignedByteType, depthBuffer: true });
    target.texture.colorSpace = THREE.SRGBColorSpace;
    target.texture.internalFormat = "RGBA8";
    target.texture.minFilter = THREE.LinearFilter;
    target.texture.magFilter = THREE.LinearFilter;
    target.isXRRenderTarget = true;
    const bahan = new THREE.ShaderMaterial({
      uniforms: { tPeta: { value: target.texture } },
      vertexShader: "varying vec2 vUv; void main() { vUv = position.xy * 0.5 + 0.5; gl_Position = vec4(position.xy, 0.0, 1.0); }",
      fragmentShader: "uniform sampler2D tPeta; varying vec2 vUv; void main() { gl_FragColor = texture2D(tPeta, vUv); }",
      depthTest: false,
      depthWrite: false,
      toneMapped: false
    });
    const segitiga = new THREE.BufferGeometry();
    segitiga.setAttribute("position", new THREE.BufferAttribute(new Float32Array([-1, -1, 0, 3, -1, 0, -1, 3, 0]), 3));
    const layar = new THREE.Mesh(segitiga, bahan);
    layar.frustumCulled = false;
    this.adeganSalin = new THREE.Scene();
    this.adeganSalin.add(layar);
    this.kameraSalin = new THREE.OrthographicCamera(-1, 1, 1, -1, 0, 1);
    this.sasaranMsaa = target;
  }
  /** Samakan ukuran target MSAA dengan kanvas; resolusinya dibatasi 1,5x agar memori tetap wajar. */
  ukurSasaran() {
    if (!this.sasaranMsaa) return;
    const rasio = Math.min(this.renderer.getPixelRatio(), 1.5);
    const { clientWidth: w, clientHeight: h } = this.canvas;
    this.sasaranMsaa.setSize(Math.max(1, Math.round(w * rasio)), Math.max(1, Math.round(h * rasio)));
  }
  /** Gambar adegan: lewat target MSAA 8x bila ada, lalu salin ke kanvas. */
  gambar() {
    const target = this.sasaranMsaa;
    if (!target) {
      this.renderer.render(this.scene, this.kamera);
      return;
    }
    this.renderer.setRenderTarget(target);
    this.renderer.render(this.scene, this.kamera);
    this.renderer.setRenderTarget(null);
    this.renderer.render(this.adeganSalin, this.kameraSalin);
  }
  ukurUlang() {
    const { clientWidth: w, clientHeight: h } = this.canvas;
    if (!w || !h) return;
    this.renderer.setSize(w, h, false);
    this.kamera.aspect = w / h;
    this.kamera.fov = w / h < 1 ? 44 : 30;
    this.kamera.updateProjectionMatrix();
    this.fokus(this.fokusRuang, this.geserTeks);
    this.ukurSasaran();
    if (!this.aktif) this.gambar();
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
