<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#024C9D">
    <title>@yield('judul', 'Masuk') &middot; RapiKas</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('favicon-180.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col bg-slate-100">

{{--
    Latar bergradasi tipis dari biru logo. Sengaja sangat samar: halaman masuk
    yang mencolok akan terasa seperti halaman iklan, sedangkan yang dituju di
    sini adalah kesan tempat menyimpan uang.
--}}
<div class="pointer-events-none fixed inset-x-0 top-0 h-64 bg-gradient-to-b from-rapi-50 to-transparent"></div>

<main class="relative flex flex-1 items-center justify-center px-4 py-10">
    <div class="w-full @yield('lebar', 'max-w-md')">

        <div class="mb-7 flex justify-center">
            <x-logo tinggi="h-32" />
        </div>

        <div class="kartu p-6">
            <x-pesan />
            @yield('isi')
        </div>

        @yield('setelah-kartu')

        <p class="mt-6 text-center text-xs text-slate-500">
            Laporan menurut SAK EMKM &middot; PPh Final UMKM 0,5% (PP 55/2022)
        </p>
        <p class="mt-3 text-center text-xs">
            <a href="https://docs.rapikas.web.id/" target="_blank" rel="noopener"
               class="font-medium text-rapi-700 hover:underline">Dokumentasi</a>
            &middot;
            <a href="{{ route('privasi') }}" class="font-medium text-rapi-700 hover:underline">Privasi</a>
            &middot;
            <a href="{{ route('ketentuan') }}" class="font-medium text-rapi-700 hover:underline">Ketentuan</a>
        </p>
        {{--
            PEMBERITAHUAN ATRIBUSI — WAJIB DIPERTAHANKAN.
            Baris kredit "dikembangkan oleh agung.my.id" dan tautan "Beri Dukungan"
            (saweria.co/agungmyid) adalah atribusi pengarang menurut syarat tambahan
            AGPL-3.0 Pasal 7(b) dalam berkas ATRIBUSI.md. Menghapus atau
            menyembunyikannya pada salinan atau turunan RapiKas melanggar lisensi.
        --}}
        <p class="mt-2 text-center text-[11px] text-slate-400">
            &copy; {{ date('Y') }} dikembangkan oleh
            <a href="https://agung.my.id" target="_blank" rel="noopener" class="font-medium text-slate-500 hover:underline">agung.my.id</a>
            &middot;
            <a href="https://saweria.co/agungmyid" target="_blank" rel="noopener" class="font-medium text-pink-600 hover:underline">&hearts; Beri Dukungan</a>
        </p>
    </div>
</main>

</body>
</html>
