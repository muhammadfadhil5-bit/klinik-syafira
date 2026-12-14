/**
 * Lonceng notifikasi realtime: memuat daftar awal dari server, lalu mendengarkan kanal privat Reverb
 * (outlet.{id}.{peran} dan user.{id}). Notifikasi "darurat" memutar bunyi & tampil sebagai toast lebih lama.
 */
const bunyi = (level) => {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const nada = level === 'darurat' ? [880, 660, 880, 660] : [660, 880];
        nada.forEach((f, i) => {
            const o = ctx.createOscillator(); const g = ctx.createGain();
            o.frequency.value = f; o.type = 'sine'; o.connect(g); g.connect(ctx.destination);
            const t = ctx.currentTime + i * 0.18;
            g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.25, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.16);
            o.start(t); o.stop(t + 0.17);
        });
    } catch (e) { /* browser memblokir audio sebelum ada interaksi */ }
};

export default (cfg) => ({
    items: [], belum: 0, buka: false, toasts: [], terhubung: false,
    async init() {
        await this.muat();
        if (!window.Echo) return;
        const terima = (n) => this.masuk(n);
        cfg.kanal.forEach((k) => window.Echo.private(k).listen('.notifikasi', terima));
        const conn = window.Echo.connector?.pusher?.connection;
        if (conn) {
            this.terhubung = conn.state === 'connected';
            conn.bind('state_change', (s) => { this.terhubung = s.current === 'connected'; if (s.current === 'connected' && s.previous !== 'initialized') this.muat(); });
        }
    },
    async muat() {
        try {
            const r = await fetch(cfg.urlDaftar, { headers: { Accept: 'application/json' } });
            if (!r.ok) return;
            const d = await r.json();
            this.items = d.items; this.belum = d.belum;
        } catch (e) { /* jaringan putus — dicoba lagi saat tersambung */ }
    },
    masuk(n) {
        if (this.items.find((x) => x.id === n.id)) return;
        this.items.unshift({ ...n, dibaca: false }); this.items = this.items.slice(0, 30); this.belum++;
        const t = { ...n, kunci: n.id + '-' + Date.now() };
        this.toasts.push(t);
        setTimeout(() => this.toasts = this.toasts.filter((x) => x.kunci !== t.kunci), n.level === 'darurat' ? 20000 : 8000);
        if (cfg.bunyi) bunyi(n.level);
        if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
            new Notification(n.judul, { body: n.pesan || '', tag: 'klinik-' + n.id });
        }
    },
    async bacaSemua() {
        this.items.forEach((x) => x.dibaca = true); this.belum = 0;
        await fetch(cfg.urlBaca, { method: 'POST', headers: { 'X-CSRF-TOKEN': cfg.csrf, Accept: 'application/json' } });
    },
    href(n) { return cfg.urlBuka.replace('__ID__', n.id); },
    izinkanDesktop() { if ('Notification' in window && Notification.permission === 'default') Notification.requestPermission(); },
    waktu(iso) {
        const s = Math.max(0, (Date.now() - new Date(iso)) / 1000);
        if (s < 60) return 'baru saja'; if (s < 3600) return Math.floor(s / 60) + ' mnt lalu';
        if (s < 86400) return Math.floor(s / 3600) + ' jam lalu'; return new Date(iso).toLocaleDateString('id-ID');
    },
});
