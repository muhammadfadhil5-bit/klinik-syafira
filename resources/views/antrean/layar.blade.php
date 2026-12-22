<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Layar Antrean · {{ $namaKlinik }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen overflow-hidden bg-brand-950 font-sans text-white antialiased"
      x-data="{
        polis: [], time: '', lastCalls: {}, flash: null, sound: false,
        async load() {
            const r = await fetch('{{ route('antrean.layar.data') }}', { headers: { Accept: 'application/json' } });
            if (!r.ok) return;
            const d = await r.json();
            d.polis.forEach(p => {
                if (p.current && this.lastCalls[p.id] !== undefined && this.lastCalls[p.id] !== p.called_at) this.announce(p);
                this.lastCalls[p.id] = p.called_at;
            });
            this.polis = d.polis; this.time = d.time;
        },
        announce(p) {
            this.flash = p; setTimeout(() => this.flash = null, 6000);
            if (!this.sound || !('speechSynthesis' in window)) return;
            const u = new SpeechSynthesisUtterance(`Nomor antrean, ${p.current.split('-')[0]}, ${parseInt(p.current.split('-')[1])}, silakan menuju ${p.nama}`);
            u.lang = 'id-ID'; u.rate = 0.9; speechSynthesis.speak(u);
        },
      }"
      x-init="load(); setInterval(() => load(), 4000)">
    <div class="flex h-screen flex-col p-6 lg:p-10">
        <header class="flex items-center justify-between">
            <x-logo dark mode="outlet" />
            <div class="flex items-center gap-4">
                <button @click="sound = !sound; sound && speechSynthesis.speak(new SpeechSynthesisUtterance(''))" class="rounded-xl bg-white/10 px-4 py-2 text-sm font-semibold ring-1 ring-white/15" x-text="sound ? '🔊 Suara aktif' : '🔇 Aktifkan suara'"></button>
                <div class="text-right"><div class="font-mono text-4xl font-black" x-text="time"></div><div class="text-sm text-brand-200">{{ now()->translatedFormat('l, d F Y') }}</div></div>
            </div>
        </header>

        <div class="mt-8 grid flex-1 auto-rows-fr gap-6" :class="{ 'md:grid-cols-2': polis.length >= 2, 'xl:grid-cols-3': polis.length >= 3, 'xl:grid-cols-4': polis.length >= 4 }">
            <template x-for="p in polis" :key="p.id">
                <div class="flex flex-col overflow-hidden rounded-3xl bg-white/[0.06] ring-1 ring-white/10" :class="flash?.id === p.id && 'ring-4 ring-amber-400 animate-pulse'">
                    <div class="bg-white/10 px-6 py-4 text-xl font-bold" x-text="p.nama"></div>
                    <div class="flex flex-1 flex-col items-center justify-center p-6">
                        <div class="text-sm font-semibold uppercase tracking-[0.25em] text-brand-200">Nomor dipanggil</div>
                        <div class="my-2 font-mono text-7xl font-black tracking-tight text-amber-300 xl:text-8xl" x-text="p.current ?? '—'"></div>
                        <div class="text-lg text-brand-100" x-text="p.current_nama ?? ''"></div>
                    </div>
                    <div class="flex items-center justify-between border-t border-white/10 px-6 py-4 text-sm">
                        <span class="text-brand-200">Berikutnya: <b class="font-mono text-white" x-text="p.berikutnya.join('  ·  ') || '—'"></b></span>
                        <span class="rounded-full bg-white/10 px-3 py-1 font-semibold" x-text="p.menunggu + ' menunggu'"></span>
                    </div>
                </div>
            </template>
        </div>
        <footer class="mt-6 overflow-hidden whitespace-nowrap rounded-xl bg-white/5 py-3 text-brand-100">
            <div class="inline-block animate-[marquee_30s_linear_infinite] pl-[100%]">Selamat datang di {{ $namaKlinik }} · Mohon menunggu dengan tertib sesuai nomor antrean · Siapkan kartu berobat dan kartu BPJS/asuransi Anda · Semoga lekas sembuh 💚</div>
        </footer>
    </div>
    <style>@keyframes marquee { to { transform: translateX(-100%); } }</style>
</body>
</html>
