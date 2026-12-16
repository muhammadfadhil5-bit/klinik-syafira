// Halaman publik Klinik Syafira (diadaptasi dari landing HealtyCare). Terpisah dari resources/js/app.js milik aplikasi staf.
import { mulaiHero } from './hero.js';
import { aturAntrean, dengar, gambarKartuAntrean, mulaiPolling } from './antrean.js';

const kurangiGerak = matchMedia('(prefers-reduced-motion: reduce)').matches;
const gulir = (el) => el?.scrollIntoView({ behavior: kurangiGerak ? 'auto' : 'smooth' });
const heroEl = document.querySelector('[data-hero]');
const dataEl = document.querySelector('[data-landing]');

if (heroEl && dataEl) {
  const data = JSON.parse(dataEl.textContent);
  aturAntrean(data.urlAntrean, data.antrean);
  const bagian = (s) => heroEl.querySelector(s);
  let terpilih = data.terpilih;

  const hero = mulaiHero(heroEl, data, { saatPilihApotek: () => pilih(data.apotek[0], true) });

  // Pilihan cabang (§5): mengganti hero dan disimpan di alamat `/?cabang=`.
  function pilih(kode, keHero = false) {
    if (!kode) return;
    terpilih = kode;
    const apotek = data.apotek.includes(kode);
    ['[data-hero-3d]', '[data-hero-klinik]', '[data-hero-bar]'].forEach((s) => bagian(s).classList.toggle('hidden', apotek));
    bagian('[data-hero-gradasi]').classList.toggle('lg:block', !apotek);
    bagian('[data-hero-apotek]').classList.toggle('hidden', !apotek);
    if (apotek) hero.jeda(true); else { hero.pilihKlinik(kode); hero.jeda(false); }
    document.querySelectorAll('[data-pilih-klinik]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.pilihKlinik === kode)));
    const url = new URL(location.href);
    url.searchParams.set('cabang', kode);
    history.replaceState(null, '', url);
    if (keHero) gulir(heroEl);
  }

  document.querySelectorAll('[data-pilih-klinik]').forEach((b) => b.addEventListener('click', () => pilih(b.dataset.pilihKlinik)));

  // Antrean hari ini: kartu per klinik + filter (filter klinik juga mengganti hero; "Semua" = klinik utama).
  document.querySelectorAll('[data-kartu-antrean]').forEach((el) => {
    const k = data.klinik.find((x) => x.kode === el.dataset.kartuAntrean);
    dengar(k.kode, (d) => {
      gambarKartuAntrean(el, k.nama, d);
      const m = document.querySelector(`[data-menunggu-cabang="${CSS.escape(k.kode)}"]`);
      if (m) m.textContent = d.online ? `${d.menunggu ?? 0} orang menunggu saat ini` : 'Antrean tidak tersedia';
    });
  });
  const tombolFilter = (sel, aktif) => document.querySelectorAll(`[${sel}]`).forEach((b) => {
    const on = b.getAttribute(sel) === aktif;
    b.classList.toggle('btn-primary', on); b.classList.toggle('btn-ghost', !on); b.classList.toggle('border-base-300', !on);
    b.setAttribute('aria-pressed', String(on));
  });
  const saringAntrean = (kode) => {
    tombolFilter('data-filter-antrean', kode);
    document.querySelectorAll('[data-kartu-antrean]').forEach((el) => el.classList.toggle('hidden', !!kode && el.dataset.kartuAntrean !== kode));
  };
  document.querySelectorAll('[data-filter-antrean]').forEach((b) => b.addEventListener('click', () => {
    const kode = b.dataset.filterAntrean;
    saringAntrean(kode);
    pilih(kode || data.utama);
  }));
  saringAntrean('');

  // Pilih cabang: filter jenis + "Lihat cabang".
  const saringCabang = (jenis) => {
    tombolFilter('data-filter-cabang', jenis);
    document.querySelectorAll('[data-kartu-cabang]').forEach((el) => el.classList.toggle('hidden', !!jenis && el.dataset.kartuCabang !== jenis));
  };
  document.querySelectorAll('[data-filter-cabang]').forEach((b) => b.addEventListener('click', () => saringCabang(b.dataset.filterCabang)));
  saringCabang('');
  document.querySelectorAll('[data-lihat-cabang]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); pilih(a.dataset.lihatCabang, true); }));

  // Dokter: filter per poli.
  const saringDokter = (poli) => {
    tombolFilter('data-filter-dokter', poli);
    document.querySelectorAll('[data-kartu-dokter]').forEach((el) => el.classList.toggle('hidden', !!poli && el.dataset.kartuDokter !== poli));
  };
  document.querySelectorAll('[data-filter-dokter]').forEach((b) => b.addEventListener('click', () => saringDokter(b.dataset.filterDokter)));
  saringDokter('');

  document.querySelector('[data-cek-tiket]')?.addEventListener('click', (e) => {
    e.preventDefault();
    if (data.apotek.includes(terpilih)) pilih(data.utama);
    gulir(heroEl);
    setTimeout(() => document.querySelector('#cari-saya [name=tiket]')?.focus({ preventScroll: true }), 400);
  });

  pilih(terpilih);
  mulaiPolling();
}

// Menu HP
const menu = document.querySelector('[data-menu-hp]');
const buka = document.querySelector('[data-menu-buka]');
const setMenu = (b) => { menu?.classList.toggle('hidden', !b); buka?.setAttribute('aria-expanded', String(b)); document.body.classList.toggle('overflow-hidden', b); };
buka?.addEventListener('click', () => setMenu(true));
menu?.querySelectorAll('[data-menu-tutup]').forEach((x) => x.addEventListener('click', () => setMenu(false)));
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setMenu(false); });

// Tombol ke atas
const keAtas = document.querySelector('[data-ke-atas]');
if (keAtas) {
  addEventListener('scroll', () => keAtas.classList.toggle('hidden', scrollY < 800), { passive: true });
  keAtas.addEventListener('click', () => scrollTo({ top: 0, behavior: kurangiGerak ? 'auto' : 'smooth' }));
}

// Kartu muncul saat digulir
if ('IntersectionObserver' in window && !kurangiGerak) {
  const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('muncul-tampil'); io.unobserve(e.target); } }), { rootMargin: '0px 0px -10% 0px' });
  document.querySelectorAll('.muncul').forEach((x) => { x.classList.add('muncul-awal'); io.observe(x); });
}
