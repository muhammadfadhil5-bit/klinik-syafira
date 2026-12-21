// Hero `/`: tur 3D klinik terpilih, langkah 01–06, kartu per langkah, Cari saya, ganti klinik
// tanpa memuat ulang model. Cadangan: video tur (perangkat lemah / 3D gagal / >8 detik); poster saja bila kurangi gerakan.
import { RUANG, WARNA_POLI, posisiSlot } from './alur.js';
import { tentukanTingkat } from './tingkat-3d.js';
import { TUR, durasiLangkah, DURASI_LANGKAH_VIDEO } from './tur.js';
import { ambil, cariTiket, dengar, pesanOffline } from './antrean.js';

const BATAS_3D = 8000;
const LAMA_PENUTUP = 4500;
const PEMERIKSAAN = ['Darah lengkap', 'Gula darah', 'Kolesterol', 'Asam urat', 'Urine lengkap', 'Fungsi hati', 'Fungsi ginjal', 'Rontgen']; // PT-15: daftar tetap
// Bagian kartu yang dipakai di beberapa langkah tur
const KEPALA = (judul, ket) => `<p class="text-base font-extrabold leading-tight">${judul}</p><p class="text-xs text-base-content/65 mt-0.5">${ket}</p>`;
const BUTIR = (teks, kelas = '') => `<li class="flex items-center gap-2 min-w-0 rounded-2xl bg-base-200 px-2.5 py-2 ${kelas}"><span class="size-5 shrink-0 rounded-full bg-primary text-primary-content grid place-items-center" aria-hidden="true"><svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="3.5"><path d="m5 12 5 5 9-10"/></svg></span><span class="text-[13px] font-semibold leading-tight">${teks}</span></li>`;
const PANAH = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

export function mulaiHero(el, data, { saatPilihApotek }) {
  const $ = (s) => el.querySelector(s);
  const kanvas = $('[data-kanvas]'), poster = $('[data-poster]'), video = $('[data-video]'), bar = $('[data-bar-langkah]');
  const tombolJeda = $('[data-jeda]'), kartu = $('[data-kartu]'), formTiket = $('[data-cari-saya]'), pesanTiket = $('[data-pesan-tiket]');
  const kurangiGerak = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const layarLebar = matchMedia('(min-width: 1024px)');
  const tingkat = tentukanTingkat();
  let tampilan = kurangiGerak ? 'poster' : tingkat === '2d' ? 'video' : '3d';

  let klinik = null, berhenti = null, antrean = { online: true, pasien: [], poli: [] };
  let langkah = 0, jeda = kurangiGerak, putaran = 0, pulang = false, timer, timerPenutup, peta = null, siap = false, terlihat = true, dimulai = false;
  let tiketDicari = '';

  // ---- Bar langkah ----
  TUR.forEach((t, i) => {
    const li = document.createElement('li');
    li.innerHTML = `<button type="button" class="w-full text-left cursor-pointer group">
      <span class="block text-[11px] font-bold tabular-nums" data-no>0${i + 1}</span>
      <span class="block text-xs font-semibold truncate" data-label></span>
      <span class="block h-0.5 mt-1.5 bg-base-content/15 rounded-full overflow-hidden"><span class="block h-full bg-primary" data-isi style="width:0"></span></span></button>`;
    li.querySelector('[data-label]').textContent = t.label;
    li.firstChild.addEventListener('click', () => keLangkah(i));
    bar.appendChild(li);
  });

  function gambarBar() {
    [...bar.children].forEach((li, i) => {
      const b = li.firstChild, isi = li.querySelector('[data-isi]'), aktif = i === langkah;
      b.toggleAttribute('aria-current', aktif); if (aktif) b.setAttribute('aria-current', 'step');
      li.querySelector('[data-no]').className = `block text-[11px] font-bold tabular-nums ${aktif ? 'text-primary' : 'text-base-content/50'}`;
      li.querySelector('[data-label]').className = `block text-xs font-semibold truncate ${aktif ? '' : 'text-base-content/65 group-hover:text-base-content'}`;
      isi.style.animation = 'none'; void isi.offsetWidth;
      if (i < langkah) isi.style.width = '100%';
      else if (!aktif) isi.style.width = '0';
      else if (jeda || tampilan === 'poster') isi.style.width = '100%';
      else { isi.style.width = '0'; isi.style.animation = `isi-langkah ${tampilan === 'video' ? DURASI_LANGKAH_VIDEO : durasiLangkah(i)}ms linear forwards`; }
    });
    tombolJeda.innerHTML = jeda
      ? '<svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><path d="M7 4v16l13-8z"/></svg>'
      : '<svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg>';
    tombolJeda.setAttribute('aria-label', jeda ? 'Putar tur' : 'Jeda tur');
    const item = bar.children[langkah];
    if (bar.scrollWidth > bar.clientWidth && item) bar.scrollTo({ left: item.offsetLeft - bar.offsetLeft - 16, behavior: kurangiGerak ? 'auto' : 'smooth' });
  }

  // ---- Kartu per langkah (§6.3) ----
  function gambarKartu() {
    if (!klinik) return;
    const id = TUR[langkah].id, k = klinik;
    const janji = (q = {}) => `${data.urlJanji}/${encodeURIComponent(k.kode)}${Object.keys(q).length ? '?' + new URLSearchParams(q) : ''}`;
    let h = '';
    if (id === 'ikhtisar') {
      const hari = [0, 1, 2, 3, 4, 5, 6].map((n) => { const d = new Date(); d.setDate(d.getDate() + n); return d; });
      const nilai = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
      const label = (d, n) => (n === 0 ? 'Hari ini' : n === 1 ? 'Besok' : d.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' }));
      const pilih = 'block min-w-0 rounded-2xl bg-base-200 px-3 py-1.5 focus-within:ring-2 focus-within:ring-primary/40';
      h = `<p class="text-base font-extrabold leading-tight">Cari jadwal dokter</p>
        <form data-cari-jadwal class="grid grid-cols-2 gap-1.5 mt-2.5">
        <label class="${pilih}"><span class="block text-[10px] font-bold uppercase tracking-wider text-base-content/55">Poliklinik</span>
          <select name="poli" class="w-full bg-transparent text-sm font-bold outline-none cursor-pointer"><option value="">Pilih poli</option>${k.poli.map((p) => `<option value="${esc(p.kode)}">${esc(p.nama)}</option>`).join('')}</select></label>
        <label class="${pilih}"><span class="block text-[10px] font-bold uppercase tracking-wider text-base-content/55">Tanggal</span>
          <select name="date" class="w-full bg-transparent text-sm font-bold outline-none cursor-pointer"><option value="">Kapan saja</option>${hari.map((d, n) => (d.getDay() === 0 ? '' : `<option value="${nilai(d)}">${label(d, n)}</option>`)).join('')}</select></label>
        <button class="btn btn-primary col-span-2 w-full h-10 rounded-full">Cari jadwal ${PANAH}</button></form>
        <dl class="grid grid-cols-3 gap-1.5 mt-2.5">
          ${[[k.jumlahDokter, 'Dokter hari ini'], [k.poliAktif, 'Poli aktif'], [antrean.online ? antrean.menunggu ?? 0 : '-', 'Menunggu']].map(([n, l]) =>
            `<div class="min-w-0 flex flex-col-reverse rounded-2xl border border-base-300 px-2 py-1.5 text-center"><dt class="text-[11px] leading-tight text-base-content/65">${l}</dt><dd class="text-lg font-extrabold tabular-nums leading-tight text-primary">${n}</dd></div>`).join('')}
        </dl>`;
    } else if (id === 'tunggu') {
      h = `<div class="flex items-start justify-between gap-3">
          <div class="min-w-0"><p class="text-base font-extrabold leading-tight">Antrean hari ini</p><p class="text-xs text-base-content/65 truncate mt-0.5">${esc(k.nama)}</p></div>
          ${antrean.online ? '<span class="shrink-0 inline-flex items-center gap-1.5 rounded-full bg-primary/10 text-primary px-2.5 py-1 text-[11px] font-bold"><span class="size-1.5 rounded-full bg-primary animate-pulse"></span>Langsung</span>' : ''}
        </div>`;
      if (!antrean.online) h += `<p class="text-sm text-warning font-semibold py-2">${esc(pesanOffline(k.nama))}</p>`;
      else h += `<ul class="mt-2 space-y-1.5 max-h-[9.5rem] overflow-y-auto">${antrean.poli.length ? antrean.poli.map((p) => `<li class="flex items-center justify-between gap-3 rounded-2xl bg-base-200 py-1 pl-3.5 pr-1.5">
          <span class="min-w-0"><span class="block text-sm font-bold truncate">${esc(p.nama)}</span><span class="block text-xs text-base-content/65">${p.menunggu ? `${p.menunggu} orang menunggu` : 'Tidak ada yang menunggu'}</span></span>
          <span class="shrink-0 min-w-20 rounded-xl bg-base-100 px-3 py-1 text-center"><span class="block text-[10px] font-bold uppercase tracking-wider text-base-content/55">Dilayani</span><span class="block text-lg leading-tight font-extrabold tabular-nums text-primary">${esc(p.dilayani ?? '-')}</span></span></li>`).join('') : '<li class="rounded-2xl bg-base-200 p-3 text-sm text-base-content/70">Belum ada antrean hari ini.</li>'}</ul>`;
      if (k.booking) h += `<a href="${data.urlJanji}" class="btn btn-primary w-full rounded-full mt-2 h-10">Ambil nomor lewat Booking
        <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>`;
    } else if (id === 'dokter') {
      const inisial = (nama) => nama.replace(/^(drg|dr|bidan)\.?\s+/i, '').split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
      h = `<p class="text-xs font-bold text-base-content/70">Dokter praktik hari ini</p><ul class="mt-2 space-y-2">${k.dokterHariIni.length
        ? k.dokterHariIni.slice(0, 4).map((d) => `<li class="flex items-center gap-2.5 rounded-2xl bg-base-200 p-2">
            <span class="size-9 shrink-0 rounded-full bg-primary text-primary-content text-xs font-extrabold grid place-items-center" aria-hidden="true">${esc(inisial(d.name))}</span>
            <span class="min-w-0 flex-1"><span class="block text-sm font-bold truncate">${esc(d.name)}</span><span class="block text-xs text-base-content/65 truncate">${esc(d.poli)}</span></span>
            <span class="shrink-0 rounded-full bg-base-100 border border-base-300 px-2 py-1 text-[11px] font-bold tabular-nums text-primary">${esc(d.jam)}</span></li>`).join('')
        : '<li class="text-sm text-base-content/70">Belum ada jadwal praktik hari ini.</li>'}</ul>`;
    } else if (id === 'lab') {
      h = `${KEPALA('Pemeriksaan tersedia', 'Sesuai pengantar dari dokter')}<ul class="grid grid-cols-2 gap-1.5 mt-2.5">${PEMERIKSAAN.map((x) => BUTIR(x)).join('')}</ul>`;
    } else {
      const cara = ['BPJS Kesehatan', 'Asuransi swasta', 'Tunai', 'QRIS', 'Kartu debit'];
      h = `${KEPALA('Cara bayar', 'Dibayar di kasir sebelum ambil obat')}<ul class="grid grid-cols-2 gap-1.5 mt-2.5">${cara.map((x, i) => BUTIR(x, i === cara.length - 1 ? 'col-span-2' : '')).join('')}</ul>
        ${data.apotek.length ? '<a href="#hero" data-ke-apotek class="link text-sm mt-3 inline-block">Butuh obat lain? Pesan di apotek kami</a>' : ''}`;
    }
    kartu.innerHTML = h;
    kartu.querySelector('[data-cari-jadwal]')?.addEventListener('submit', (e) => {
      e.preventDefault();
      const f = new FormData(e.target), q = {};
      if (f.get('poli')) q.poli_id = f.get('poli');
      if (f.get('date')) q.tanggal = f.get('date');
      location.href = janji(q);
    });
    kartu.querySelector('[data-ke-apotek]')?.addEventListener('click', (e) => { e.preventDefault(); saatPilihApotek(); });
  }

  function tampilkan() {
    const t = TUR[langkah];
    // Nama klinik hanya di bagian pembuka; bagian lain tanpa label di atas judul
    $('[data-kicker]').textContent = t.id === 'ikhtisar' ? klinik?.nama ?? '' : '';
    $('[data-judul]').textContent = t.judul;
    $('[data-aksen]').textContent = t.aksen;
    $('[data-teks]').textContent = t.teks;
    gambarBar();
    gambarKartu();
    if (siap) { peta.fokus(t.ruangId, layarLebar.matches); peta.perbarui(penempatan()); }
    jadwalkan();
  }

  // ---- Orang di 3D ----
  function penempatan() {
    const hasil = [], isi = new Map();
    const tambah = (kunci, ruangId, urutanPoli, pemandu, milik) => {
      const ruang = RUANG.find((r) => r.id === ruangId);
      if (!ruang) return;
      const i = isi.get(ruang.id) ?? 0;
      isi.set(ruang.id, i + 1);
      hasil.push({ kunci, ruang, slot: posisiSlot(ruang, i), urutanPoli, milik, pemandu });
    };
    if (!pulang) tambah(`pemandu-${putaran}`, TUR[langkah].ruangId ?? 'tunggu', 0, true, false);
    for (const p of antrean.online ? antrean.pasien : []) tambah(`${klinik.kode}-${p.kunci}`, p.ruang, Math.max(0, WARNA_POLI.indexOf(p.warna)), false, !!p.milik);
    return hasil;
  }

  function jadwalkan() {
    clearTimeout(timer);
    if (jeda || tampilan !== '3d') return;
    const i = langkah;
    const tunggu = () => { timer = setTimeout(() => (document.hidden || !terlihat ? tunggu() : maju(i)), durasiLangkah(i)); };
    tunggu();
  }
  function maju(i) { if (i === TUR.length - 1) putaran++; langkah = (i + 1) % TUR.length; tampilkan(); }
  function keLangkah(i) {
    langkah = i;
    if (tampilan === 'video') { video.currentTime = (i * DURASI_LANGKAH_VIDEO) / 1000 + 0.05; jeda = false; video.play().catch(() => {}); }
    else jeda = true;
    tampilkan();
  }
  function saatKabar(kabar) {
    if (jeda || tampilan !== '3d') return;
    if (kabar === 'masuk' && langkah === 0) maju(0);
    if (kabar === 'keluar' && langkah === TUR.length - 1) {
      pulang = true; langkah = 0; tampilkan();
      clearTimeout(timerPenutup);
      timerPenutup = setTimeout(() => { putaran++; pulang = false; tampilkan(); }, LAMA_PENUTUP);
    }
  }
  tombolJeda.addEventListener('click', () => {
    jeda = !jeda;
    if (tampilan === 'video') jeda ? video.pause() : video.play().catch(() => {});
    tampilkan();
  });
  $('[data-lewati]').addEventListener('click', () => document.querySelector('[data-setelah-hero]')?.scrollIntoView({ behavior: kurangiGerak ? 'auto' : 'smooth' }));

  // ---- Cari saya (§6.3, §11) ----
  formTiket.addEventListener('submit', async (e) => {
    e.preventDefault();
    tiketDicari = formTiket.elements.tiket.value.trim().toUpperCase();
    if (!klinik || !tiketDicari) return;
    await cariTiket(klinik.kode, tiketDicari);
  });
  function pesanCari() {
    if (!tiketDicari) { pesanTiket.classList.add('hidden'); return; }
    const milik = antrean.pasien?.find((p) => p.milik);
    const ruang = milik && RUANG.find((r) => r.id === milik.ruang);
    pesanTiket.textContent = !antrean.online ? pesanOffline(klinik.nama)
      : ruang ? `Tiket ${tiketDicari} sedang di ${ruang.nama.toLowerCase()} (disorot di peta).` : `Nomor ${tiketDicari} tidak ada di antrean ${klinik.nama} hari ini.`;
    pesanTiket.classList.remove('hidden');
    if (ruang && tampilan === '3d') { const i = TUR.findIndex((t) => t.ruangId === ruang.id); if (i >= 0 && i !== langkah) { langkah = i; jeda = true; tampilkan(); } }
  }

  // ---- Video / 3D ----
  function keVideo() {
    if (!video) {
      // Tanpa video cadangan: tampilkan gambar poster saja dan hentikan putaran otomatis.
      tampilan = 'poster';
      siap = false;
      jeda = true;
      peta?.hancurkan(); peta = null;
      kanvas.classList.add('opacity-0');
      poster.classList.remove('opacity-0');
      formTiket.classList.add('hidden'); pesanTiket.classList.add('hidden');
      tampilkan();
      return;
    }
    if (tampilan === 'video' && !video.classList.contains('hidden')) return;
    tampilan = 'video';
    siap = false;
    peta?.hancurkan(); peta = null;
    kanvas.classList.add('opacity-0');
    formTiket.classList.add('hidden'); pesanTiket.classList.add('hidden');
    const s = video.querySelector('source');
    if (!s.src) { s.src = s.dataset.src; video.load(); }
    video.classList.remove('hidden');
    video.addEventListener('canplay', () => poster.classList.add('opacity-0'), { once: true });
    video.addEventListener('timeupdate', () => {
      const i = Math.floor((video.currentTime * 1000) / DURASI_LANGKAH_VIDEO) % TUR.length;
      if (i !== langkah) { langkah = i; tampilkan(); }
    });
    if (!jeda) video.play().catch(() => {});
    tampilkan();
  }

  async function muat3d() {
    const batas = setTimeout(keVideo, BATAS_3D);
    try {
      const { Peta3D } = await import('./peta-3d.js');
      if (tampilan !== '3d') return;
      peta = new Peta3D(kanvas, tingkat, (id) => { const i = TUR.findIndex((t) => t.ruangId === id); if (i >= 0) keLangkah(i); }, keVideo, saatKabar);
      peta.namaKlinik = data.merek ?? '';
      peta.namaPemandu = data.namaPasien ?? '';
      peta.fokus(TUR[langkah].ruangId, layarLebar.matches);
      peta.setAktif(terlihat && !document.hidden);
      await peta.siap;
      clearTimeout(batas);
      if (tampilan !== '3d') return;
      siap = true;
      kanvas.classList.remove('opacity-0');
      poster.classList.add('opacity-0');
      tampilkan();
    } catch {
      clearTimeout(batas);
      keVideo();
    }
  }

  new IntersectionObserver(([e]) => { terlihat = e.isIntersecting; peta?.setAktif(terlihat && !document.hidden); }).observe(el);
  document.addEventListener('visibilitychange', () => peta?.setAktif(terlihat && !document.hidden));
  layarLebar.addEventListener('change', () => peta?.fokus(TUR[langkah].ruangId, layarLebar.matches));

  function mulai() {
    if (dimulai) return;
    dimulai = true;
    if (tampilan === '3d') {
      const muat = () => muat3d();
      'requestIdleCallback' in window ? requestIdleCallback(muat, { timeout: 1500 }) : setTimeout(muat, 300);
    } else if (tampilan === 'video') keVideo();
  }

  return {
    /** Ganti klinik di hero: model 3D tidak dimuat ulang, hanya orang-orangnya (§6.5). */
    pilihKlinik(kode) {
      const baru = data.klinik.find((k) => k.kode === kode);
      if (!baru) return;
      berhenti?.();
      klinik = baru;
      tiketDicari = ''; pesanTiket.classList.add('hidden'); formTiket.reset();
      antrean = { online: true, pasien: [], poli: [] };
      berhenti = dengar(kode, (d) => { antrean = d; gambarKartu(); pesanCari(); if (siap) peta.perbarui(penempatan()); });
      ambil(kode);
      if (tampilan !== '3d') { tampilkan(); } else { tampilkan(); }
      mulai();
    },
    jeda(b) { if (b && !jeda) { jeda = true; if (tampilan === 'video') video.pause(); gambarBar(); clearTimeout(timer); peta?.setAktif(false); } else if (!b) peta?.setAktif(terlihat && !document.hidden); },
  };
}
