<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Cetak' }}</title>
    @fonts
    @vite(['resources/css/app.css'])
    <style>@page { margin: 8mm; @isset($kertas) size: {{ $kertas }} portrait; @endisset }</style>
</head>
<body class="bg-slate-100 font-sans text-slate-800 antialiased print:bg-white">
    <div class="no-print sticky top-0 z-10 flex justify-center gap-2 bg-white/90 p-3 shadow-sm backdrop-blur">
        <button onclick="window.print()" class="btn btn-primary btn-sm"><x-icon name="printer" class="size-4" /> Cetak</button>
        <button onclick="history.length > 1 ? history.back() : window.close()" class="btn btn-secondary btn-sm">Kembali</button>
    </div>
    {{ $slot }}
    @if($autoprint ?? false)<script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>@endif
</body>
</html>
