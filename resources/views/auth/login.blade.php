<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · SIKLINIK</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans antialiased">
<div class="grid min-h-screen lg:grid-cols-[1.1fr_1fr]">
    {{-- Panel kiri: identitas --}}
    <div class="relative hidden overflow-hidden bg-brand-900 p-12 text-white lg:flex lg:flex-col">
        <div class="absolute -right-32 -top-32 size-[28rem] rounded-full bg-brand-700/50 blur-3xl"></div>
        <div class="absolute -bottom-40 -left-20 size-[30rem] rounded-full bg-brand-600/30 blur-3xl"></div>
        <svg class="absolute inset-0 h-full w-full opacity-[0.06]" xmlns="http://www.w3.org/2000/svg"><defs><pattern id="p" width="32" height="32" patternUnits="userSpaceOnUse"><path d="M14 10h4v4h4v4h-4v4h-4v-4h-4v-4h4z" fill="white"/></pattern></defs><rect width="100%" height="100%" fill="url(#p)"/></svg>

        <div class="relative"><x-logo dark /></div>
        <div class="relative my-auto max-w-md">
            <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-brand-100 ring-1 ring-white/15">
                <span class="size-1.5 rounded-full bg-amber-400"></span> Sistem Informasi Manajemen Klinik
            </span>
            <h1 class="mt-5 text-4xl font-extrabold leading-tight tracking-tight">Pelayanan pasien yang rapi, dari pendaftaran sampai kasir.</h1>
            <p class="mt-4 text-brand-100/90">Antrean, rekam medis elektronik, resep, stok obat, dan laporan dalam satu tempat.</p>
            <div class="mt-10 grid grid-cols-3 gap-3">
                @foreach([['ticket', 'Antrean'], ['stethoscope', 'Rekam Medis'], ['pill', 'Farmasi']] as [$i, $l])
                    <div class="rounded-2xl bg-white/[0.07] p-4 ring-1 ring-white/10">
                        <x-icon :name="$i" class="size-5 text-amber-300" />
                        <div class="mt-3 text-sm font-semibold">{{ $l }}</div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="relative text-xs text-brand-200/70">© {{ date('Y') }} {{ \App\Models\Outlet::aktif()->nama }}</div>
    </div>

    {{-- Panel kanan: form --}}
    <div class="flex items-center justify-center p-6 sm:p-12">
        <div class="w-full max-w-sm">
            <div class="mb-8 lg:hidden"><x-logo /></div>
            @php
                $pilihCabang = $cabangs->count() > 1;
                $cabangAktif = $cabangs->firstWhere('kode', $cabangDipilih);
            @endphp
            <h2 class="text-2xl font-extrabold tracking-tight text-slate-800">Selamat datang 👋</h2>
            <p class="mt-1.5 text-sm text-slate-500">
                @if($cabangDipilih === 'pusat')
                    Masuk ke <b class="text-slate-700">Pusat · Manajemen</b> (gabungan semua cabang).
                @elseif($cabangAktif)
                    Masuk ke cabang <b class="text-slate-700">{{ $cabangAktif->kode }} · {{ $cabangAktif->nama }}</b>.
                @else
                    Masuk dengan akun yang telah terdaftar.
                @endif
            </p>

            <form method="POST" action="{{ url('/login') }}" class="mt-8 space-y-4" x-data="{ show: false }">
                @csrf
                @if($pilihCabang)
                    <div>
                        <label class="label" for="cabang">Cabang <span class="text-rose-500">*</span></label>
                        <select id="cabang" name="cabang" required class="input @error('cabang') input-error @enderror"
                                @change="window.location = @js(url('login')) + '/' + $event.target.value.toLowerCase()">
                            <option value="" disabled @selected(! $cabangDipilih)>— Pilih cabang tempat Anda bertugas —</option>
                            @foreach($cabangs as $c)
                                <option value="{{ $c->kode }}" @selected($cabangDipilih === $c->kode)>Cabang {{ $c->kode }} · {{ $c->nama }}</option>
                            @endforeach
                            <option value="pusat" @selected($cabangDipilih === 'pusat')>Pusat · Manajemen (admin / owner)</option>
                        </select>
                        @error('cabang')<p class="error">{{ $message }}</p>@enderror
                        @if($cabangDipilih && $cabangDipilih !== 'pusat')
                            <p class="mt-1 text-[11px] text-slate-400">Alamat khusus cabang ini: <span class="font-mono">{{ route('login.cabang', strtolower($cabangDipilih)) }}</span></p>
                        @endif
                    </div>
                @endif
                <x-field name="login" label="Username atau email" required :autofocus="! $pilihCabang || filled($cabangDipilih)" autocomplete="username" placeholder="mis. admin" />
                <div>
                    <label class="label" for="pw">Password <span class="text-rose-500">*</span></label>
                    <div class="relative">
                        <input id="pw" :type="show ? 'text' : 'password'" type="password" name="password" required autocomplete="current-password" class="input pr-11" placeholder="••••••••">
                        <button type="button" @click="show=!show" class="absolute inset-y-0 right-0 grid w-11 place-items-center text-slate-400 hover:text-slate-600"><x-icon name="eye" class="size-4" /></button>
                    </div>
                    @error('password')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="cap">Verifikasi: berapa hasil <span class="rounded-md bg-brand-50 px-1.5 py-0.5 font-mono font-bold text-brand-700">{{ $captcha }}</span> ?</label>
                    <input id="cap" type="number" name="captcha" required inputmode="numeric" class="input @error('captcha') input-error @enderror" placeholder="Jawaban">
                    @error('captcha')<p class="error">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-600">
                    <input type="checkbox" name="remember" class="size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"> Ingat saya
                </label>
                <button class="btn btn-primary w-full py-3">Masuk <x-icon name="chevron-right" class="size-4" /></button>
            </form>
            <p class="mt-8 text-center text-xs text-slate-400">Lupa password? Hubungi administrator klinik.</p>
        </div>
    </div>
</div>
</body>
</html>
