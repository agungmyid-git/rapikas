<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#024C9D">
    <title>@yield('judul', 'Beranda') &middot; {{ $usahaAktif->nama ?? 'RapiKas' }}</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('favicon-180.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full text-slate-800">
<div class="min-h-full lg:flex" x-data="{ menuTerbuka: false, samping: localStorage.getItem('rapikas.samping') !== 'tutup' }"
     x-init="$watch('samping', v => localStorage.setItem('rapikas.samping', v ? 'buka' : 'tutup'))">

    {{-- ------------------------------------------------------------- Samping --}}
    <aside class="tanpa-cetak fixed inset-y-0 left-0 z-40 w-64 shrink-0 flex flex-col overflow-y-auto bg-rapi-900 text-slate-300
                  transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
           :class="[menuTerbuka ? 'translate-x-0' : '-translate-x-full', samping ? '' : 'lg:w-16']">

        <div class="border-b border-white/10 px-5 py-4" :class="samping ? '' : 'lg:px-2'">
            {{-- Lambang dan blok tulisan+slogan sama tinggi (h-10 = h-7 + gap-1 + h-2), supaya simetris. --}}
            <div class="flex items-center gap-3" :class="samping ? '' : 'lg:justify-center'">
                <x-logo varian="lambang" terang tinggi="h-10" class="shrink-0" />
                <div class="flex flex-col items-start gap-1" :class="samping ? '' : 'lg:hidden'">
                    {{-- Tulisan dipotong dari logo asli (versi terang) supaya hurufnya sama persis. --}}
                    <img src="{{ asset('gambar/rapikas-tulisan-terang.png') }}" alt="RapiKas" class="h-7 w-auto max-w-none">
                    <img src="{{ asset('gambar/rapikas-slogan-terang.png') }}" alt="Kas Rapi, Bisnis Hepi" class="h-2 w-auto max-w-none opacity-80">
                </div>
            </div>
            <div class="mt-3 truncate text-sm font-medium text-slate-200" :class="samping ? '' : 'lg:hidden'">{{ $usahaAktif->nama }}</div>
        </div>

        @if ($usahaAktif->status !== 'aktif')
            <div class="border-b border-amber-500/30 bg-amber-500/10 px-5 py-2 text-xs text-amber-200" :class="samping ? '' : 'lg:hidden'">
                Pembukuan ditangguhkan — hanya bisa dibaca.
            </div>
        @endif

        <nav class="flex-1 space-y-5 px-3 py-4 text-sm">
            @foreach (config('rapikas.menu') as $grup)
                @php
                    $item = collect($grup['item'])->filter(fn ($i) => empty($i['peran']) || boleh(...$i['peran']));
                @endphp
                @continue($item->isEmpty())

                <div>
                    <div class="px-2.5 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-500" :class="samping ? '' : 'lg:hidden'">
                        {{ $grup['judul'] }}
                    </div>
                    <div class="space-y-0.5">
                        @foreach ($item as $i)
                            @php $aktif = request()->routeIs($i['aktif'] ?? $i['rute']); @endphp
                            <a href="{{ route($i['rute']) }}" title="{{ $i['label'] }}" :class="samping ? '' : 'lg:justify-center'"
                               class="flex items-center gap-2.5 rounded-lg px-2.5 py-1.5 transition
                                      {{ $aktif ? 'bg-white/10 font-medium text-white' : 'hover:bg-white/5 hover:text-white' }}">
                                <x-ikon :nama="$i['ikon']" class="h-4 w-4 shrink-0 opacity-70" />
                                <span class="truncate" :class="samping ? '' : 'lg:hidden'">{{ $i['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        <div class="space-y-3 px-3 pb-4 text-sm">
            <a href="https://docs.rapikas.web.id/" target="_blank" rel="noopener" title="Dokumentasi" :class="samping ? '' : 'lg:justify-center'"
               class="flex items-center gap-2.5 rounded-lg px-2.5 py-1.5 transition hover:bg-white/5 hover:text-white">
                <x-ikon nama="buku" class="h-4 w-4 shrink-0 opacity-70" />
                <span class="truncate" :class="samping ? '' : 'lg:hidden'">Dokumentasi</span>
            </a>
            {{--
                PEMBERITAHUAN ATRIBUSI — WAJIB DIPERTAHANKAN.
                Baris kredit "dikembangkan oleh agung.my.id" dan tautan "Beri Dukungan"
                (saweria.co/agungmyid) adalah atribusi pengarang menurut syarat tambahan
                AGPL-3.0 Pasal 7(b) dalam berkas ATRIBUSI.md. Menghapus atau
                menyembunyikannya pada salinan atau turunan RapiKas melanggar lisensi.
            --}}
            <a href="https://saweria.co/agungmyid" target="_blank" rel="noopener noreferrer" title="Beri Dukungan" :class="samping ? '' : 'lg:px-0'"
               class="flex w-full items-center justify-center gap-2 rounded-lg border border-white/15 bg-white/10 px-3 py-2
                      text-sm font-semibold text-white transition hover:bg-white/20">
                <svg viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4 text-pink-300" aria-hidden="true">
                    <path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 01-.383-.218 25.18 25.18 0 01-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0112 5.052 5.5 5.5 0 0116.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 01-4.244 3.17 15.247 15.247 0 01-.383.219l-.022.012-.007.004-.003.001a.752.752 0 01-.704 0l-.003-.001z"/>
                </svg>
                <span :class="samping ? '' : 'lg:hidden'">Beri Dukungan</span>
            </a>
            <p class="px-1 text-center text-xs text-slate-400" :class="samping ? '' : 'lg:hidden'">
                &copy; {{ date('Y') }} dikembangkan oleh
                <a href="https://agung.my.id" target="_blank" rel="noopener" class="font-medium text-slate-200 hover:text-white hover:underline">agung.my.id</a>
            </p>
        </div>
    </aside>

    <div x-show="menuTerbuka" x-cloak @click="menuTerbuka = false"
         class="tanpa-cetak fixed inset-0 z-30 bg-slate-900/50 lg:hidden"></div>

    {{-- --------------------------------------------------------------- Isi --}}
    <div class="min-w-0 flex-1">

        <header class="tanpa-cetak sticky top-0 z-20 flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3">
            <button @click="window.matchMedia('(min-width: 1024px)').matches ? samping = !samping : menuTerbuka = !menuTerbuka"
                    class="rounded-lg p-1.5 hover:bg-slate-100" aria-label="Tampilkan atau sembunyikan menu"
                    title="Tampilkan/sembunyikan menu">
                <x-ikon nama="menu" class="h-5 w-5" />
            </button>

            <div class="min-w-0 flex-1">
                <h1 class="truncate text-lg font-semibold">@yield('judul', 'Beranda')</h1>
                @hasSection('subjudul')
                    <p class="truncate text-xs text-slate-500">@yield('subjudul')</p>
                @endif
            </div>

            @yield('aksi')

            <div class="relative" x-data="{ buka: false }">
                <button @click="buka = !buka" class="flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-100">
                    <x-avatar :pengguna="auth()->user()" />
                    <span class="hidden text-sm sm:block">{{ auth()->user()->nama }}</span>
                </button>

                <div x-show="buka" x-cloak @click.outside="buka = false"
                     class="absolute right-0 mt-1 w-56 rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                    <div class="border-b border-slate-100 px-3 py-2">
                        <div class="text-xs text-slate-500">Peran Anda di usaha ini</div>
                        <div class="text-sm font-medium capitalize">{{ session('usaha_peran') }}</div>
                    </div>
                    <a href="{{ route('usaha.pilih') }}" class="block px-3 py-2 text-sm hover:bg-slate-50">Ganti usaha</a>
                    <a href="{{ route('profil.edit') }}" class="block px-3 py-2 text-sm hover:bg-slate-50">Profil saya</a>
                    <form method="POST" action="{{ route('keluar') }}">
                        @csrf
                        <button class="block w-full px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50">Keluar</button>
                    </form>
                </div>
            </div>
        </header>

        <main class="p-4 lg:p-6">
            <x-pesan />
            @yield('isi')
        </main>
    </div>
</div>

<style>[x-cloak] { display: none !important; }</style>
</body>
</html>
