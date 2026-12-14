import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Koneksi WebSocket ke Laravel Reverb. Konfigurasi dibaca dari <meta name="reverb"> (diisi server dari .env),
 * jadi satu build aset berlaku di lokal maupun VPS. Tanpa meta itu Echo tidak dibuat dan notifikasi tetap
 * tampil dari database saat halaman dimuat.
 */
window.Pusher = Pusher;

const meta = document.querySelector('meta[name="reverb"]')?.content;
if (meta) {
    const cfg = JSON.parse(meta);
    const tls = window.location.protocol === 'https:';
    const port = Number(cfg.port) || Number(window.location.port) || (tls ? 443 : 80);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: cfg.key,
        wsHost: window.location.hostname,
        wsPort: port,
        wssPort: port,
        wsPath: cfg.path || '',
        forceTLS: tls,
        enabledTransports: ['ws', 'wss'],
        // Aplikasi bisa berada di sub-path (mis. /klinik) → endpoint otorisasi kanal mengikuti base URL
        authEndpoint: document.querySelector('meta[name="broadcast-auth"]')?.content || '/broadcasting/auth',
        auth: { headers: csrf ? { 'X-CSRF-TOKEN': csrf } : {} },
    });
}
