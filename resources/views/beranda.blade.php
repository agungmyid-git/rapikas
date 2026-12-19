<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#024C9D">
    <title>RapiKas — Pembukuan UMKM gratis, laporan SAK EMKM tersusun sendiri</title>
    <meta name="description" content="RapiKas: pembukuan usaha kecil Indonesia yang gratis dan terbuka. Catat kas, jualan, belanja, dan stok — jurnal, laporan keuangan SAK EMKM, dan PPh Final 0,5% tersusun sendiri.">
    <meta property="og:title" content="RapiKas — Kas Rapi, Bisnis Hepi">
    <meta property="og:description" content="Pembukuan UMKM gratis. Kamu mencatat seperti biasa; jurnal, laporan SAK EMKM, dan pajaknya tersusun sendiri.">
    <meta property="og:image" content="{{ asset('gambar/rapikas-penuh.png') }}">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:type" content="website">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('favicon-180.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $daftar = config('rapikas.pendaftaran_terbuka');
    $ctaUrl = $daftar ? route('daftar') : route('login');
    $ctaTeks = $daftar ? 'Mulai gratis' : 'Masuk';
    $docs = 'https://docs.rapikas.web.id';
@endphp
<body class="bg-white text-slate-700 antialiased">

{{-- ============================================================ Navigasi --}}
<header class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/85 backdrop-blur">
    <nav class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-3">
        <a href="{{ url('/') }}" class="flex shrink-0 items-center gap-2">
            <x-logo varian="lambang" tinggi="h-10" class="shrink-0" />
            {{-- Tulisan dipotong dari logo asli supaya hurufnya sama persis. --}}
            <span class="flex shrink-0 flex-col items-start gap-1">
                <img src="{{ asset('gambar/rapikas-tulisan.png') }}" alt="RapiKas" class="h-7 w-auto max-w-none">
                <img src="{{ asset('gambar/rapikas-slogan.png') }}" alt="Kas Rapi, Bisnis Hepi" class="h-[9px] w-auto max-w-none">
            </span>
        </a>

        <div class="hidden items-center gap-7 text-sm font-medium text-slate-600 md:flex">
            <a href="#cara-kerja" class="hover:text-rapi-700">Cara kerja</a>
            <a href="#fitur" class="hover:text-rapi-700">Fitur</a>
            <a href="#data" class="hover:text-rapi-700">Keamanan data</a>
            <a href="#gratis" class="hover:text-rapi-700">Gratis?</a>
            <a href="{{ $docs }}" target="_blank" rel="noopener" class="hover:text-rapi-700">Dokumentasi</a>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('login') }}" class="tombol-biasa">Masuk</a>
            @if ($daftar)
                <a href="{{ route('daftar') }}" class="tombol-utama">Daftar<span class="hidden sm:inline">gratis</span></a>
            @endif
        </div>
    </nav>
</header>

<main>

{{-- ================================================================ Hero --}}
<section class="relative overflow-hidden">
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-rapi-50 via-white to-white"></div>
    <div class="pointer-events-none absolute -right-32 -top-32 h-96 w-96 rounded-full bg-kas-100/60 blur-3xl"></div>

    <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-5 pb-20 pt-14 lg:grid-cols-[1.1fr_1fr] lg:pt-20">
        <div>
            <p class="mb-4 inline-flex items-center gap-2 rounded-full border border-kas-200 bg-kas-50 px-3 py-1 text-xs font-semibold text-kas-800">
                <span class="h-1.5 w-1.5 rounded-full bg-kas-500"></span>
                Gratis &middot; Kode terbuka &middot; Buatan Indonesia
            </p>

            <h1 class="text-4xl font-bold leading-tight tracking-tight text-tinta sm:text-5xl">
                Catat seperti biasa.<br>
                <span class="text-rapi-600">Laporannya</span> <span class="text-kas-600">tersusun sendiri.</span>
            </h1>

            <p class="mt-5 max-w-xl text-lg leading-relaxed text-slate-600">
                RapiKas adalah pembukuan untuk usaha kecil Indonesia. Kamu cukup mencatat uang masuk, uang keluar,
                jualan, dan belanja &mdash; jurnal, laporan keuangan <strong class="text-slate-800">SAK EMKM</strong>,
                dan <strong class="text-slate-800">PPh Final 0,5%</strong> disusun otomatis.
            </p>

            <div class="mt-8 flex flex-wrap items-center gap-3">
                <a href="{{ $ctaUrl }}" class="tombol-utama px-6 py-3 text-base">{{ $ctaTeks }} &rarr;</a>
                <a href="#cara-kerja" class="tombol-biasa px-6 py-3 text-base">Lihat cara kerjanya</a>
            </div>

            <ul class="mt-8 grid max-w-lg gap-2 text-sm text-slate-600 sm:grid-cols-2">
                @foreach (['Tanpa biaya langganan', 'Tanpa perlu paham debit-kredit', 'Data terenkripsi', 'Bisa diunduh kapan saja'] as $poin)
                    <li class="flex items-center gap-2">
                        <svg viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 shrink-0 text-kas-500"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-8 8a1 1 0 01-1.4 0l-4-4a1 1 0 111.4-1.4L8 12.6l7.3-7.3a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>
                        {{ $poin }}
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Ilustrasi: satu catatan berubah menjadi jurnal dan laporan. Angka contoh. --}}
        <div class="relative mx-auto w-full max-w-md" aria-hidden="true">
            <div class="kartu rotate-[-1.5deg] p-5 shadow-xl shadow-rapi-900/10">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Kamu mencatat</p>
                <div class="mt-3 flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2.5">
                    <div>
                        <p class="text-sm font-medium text-slate-800">Penjualan tunai &mdash; 20 kg beras</p>
                        <p class="text-xs text-slate-500">Kas Toko &middot; hari ini</p>
                    </div>
                    <p class="angka font-semibold text-kas-700">Rp280.000</p>
                </div>
            </div>

            <div class="my-3 flex justify-center text-rapi-300">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-6 w-6"><path d="M12 4v16m0 0l-6-6m6 6l6-6"/></svg>
            </div>

            <div class="kartu rotate-[1deg] p-5 shadow-xl shadow-rapi-900/10">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">RapiKas menyusun</p>
                <div class="mt-3 space-y-1.5 text-sm">
                    <div class="flex justify-between"><span>Kas</span><span class="angka text-slate-500">D 280.000</span></div>
                    <div class="flex justify-between"><span class="pl-4">Penjualan</span><span class="angka text-slate-500">K 280.000</span></div>
                    <div class="flex justify-between"><span>Harga pokok penjualan</span><span class="angka text-slate-500">D 210.000</span></div>
                    <div class="flex justify-between"><span class="pl-4">Persediaan</span><span class="angka text-slate-500">K 210.000</span></div>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-2 text-center text-xs">
                    <div class="rounded-lg bg-rapi-50 px-2 py-2 font-medium text-rapi-800">Laba Rugi</div>
                    <div class="rounded-lg bg-rapi-50 px-2 py-2 font-medium text-rapi-800">Posisi Keuangan</div>
                    <div class="rounded-lg bg-kas-50 px-2 py-2 font-medium text-kas-800">PPh Final</div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ========================================================== Cara kerja --}}
<section id="cara-kerja" class="scroll-mt-20 border-y border-slate-100 bg-slate-50/70">
    <div class="mx-auto max-w-6xl px-5 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold uppercase tracking-wide text-kas-600">Cara kerja</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight text-tinta">Dari nota ke laporan, tiga langkah</h2>
            <p class="mt-3 text-slate-600">Tidak perlu belajar akuntansi dulu. RapiKas yang memikirkan akun dan jurnalnya.</p>
        </div>

        <ol class="mt-12 grid gap-6 md:grid-cols-3">
            @foreach ([
                ['Siapkan usaha', 'Isi nama, jenis, dan bentuk usaha. Bagan akun standar dan tahun buku pertama disiapkan otomatis. Usaha yang sudah berjalan tinggal memasukkan saldo awal.'],
                ['Catat sehari-hari', 'Uang masuk, uang keluar, jualan tunai atau tempo, belanja ke pemasok. Foto notanya bisa ditempel sebagai bukti.'],
                ['Baca laporannya', 'Laba rugi, posisi keuangan, arus kas, catatan atas laporan keuangan, umur piutang, dan pajak terhitung — siap dicetak untuk bank atau kantor pajak.'],
            ] as $i => [$judul, $isi])
                <li class="kartu relative p-6">
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-rapi-600 text-sm font-bold text-white">{{ $i + 1 }}</span>
                    <h3 class="mt-4 font-semibold text-slate-900">{{ $judul }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $isi }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>

{{-- =============================================================== Fitur --}}
<section id="fitur" class="scroll-mt-20">
    <div class="mx-auto max-w-6xl px-5 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold uppercase tracking-wide text-kas-600">Fitur</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight text-tinta">Yang dibutuhkan usaha kecil, tanpa yang tidak perlu</h2>
        </div>

        <div class="mt-12 grid gap-x-8 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                ['Kas dan bank', 'Semua rekening, dompet digital, dan kas laci dalam satu tempat. Transfer antarakun dan rekonsiliasi dengan rekening koran.', 'M3 7h18M3 12h18M3 17h10'],
                ['Penjualan dan piutang', 'Faktur tunai maupun tempo, pembayaran sebagian, retur, dan daftar siapa yang belum bayar beserta umurnya.', 'M7 3h10l3 3v15H4V3h3zm2 6h6m-6 4h6m-6 4h3'],
                ['Pembelian dan utang', 'Catat belanja ke pemasok, utang yang jatuh tempo, dan pembayarannya.', 'M3 4h2l2.5 11h11L21 7H6.5M9 20a1 1 0 100-2 1 1 0 000 2zm9 0a1 1 0 100-2 1 1 0 000 2z'],
                ['Stok dan harga pokok', 'Kartu stok per barang, penyesuaian stok, dan harga pokok penjualan yang terhitung sendiri — laba per barang ikut terlihat.', 'M4 7l8-4 8 4-8 4-8-4zm0 0v10l8 4 8-4V7'],
                ['Laporan SAK EMKM', 'Laporan posisi keuangan, laba rugi, arus kas, dan catatan atas laporan keuangan sesuai standar untuk UMKM.', 'M4 20V10m6 10V4m6 16v-7m4 7H2'],
                ['PPh Final 0,5% dan PPN', 'Omzet bulanan dan PPh Final (PP 55/2022) terhitung otomatis, termasuk batas bebas Rp500 juta untuk orang pribadi.', 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M5 21V5a2 2 0 012-2h10a2 2 0 012 2v16l-3.5-2-3.5 2-3.5-2L5 21z'],
                ['Aset tetap', 'Daftar kendaraan, mesin, dan peralatan; penyusutan bulanannya dijurnal sendiri.', 'M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6'],
                ['Banyak usaha, banyak orang', 'Satu akun untuk beberapa usaha. Undang kasir, akuntan, atau orang yang cukup melihat laporan, dengan hak akses masing-masing, lengkap dengan jejak aktivitas.', 'M17 20h5v-2a4 4 0 00-5-3.9M9 20H2v-2a4 4 0 015-3.9m10-6.1a3 3 0 11-6 0 3 3 0 016 0zM9 8a3 3 0 11-6 0 3 3 0 016 0z'],
                ['Tutup buku yang benar', 'Tutup periode bulanan dan tahunan; transaksi yang sudah ditutup tidak bisa diubah diam-diam.', 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z'],
            ] as [$judul, $isi, $ikon])
                <div class="flex gap-4">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rapi-50 text-rapi-600">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5"><path d="{{ $ikon }}"/></svg>
                    </span>
                    <div>
                        <h3 class="font-semibold text-slate-900">{{ $judul }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $isi }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ======================================================== Datamu milikmu --}}
<section id="data" class="scroll-mt-20 bg-tinta text-slate-200">
    <div class="mx-auto grid max-w-6xl gap-12 px-5 py-20 lg:grid-cols-[1fr_1.2fr]">
        <div>
            <p class="text-sm font-semibold uppercase tracking-wide text-kas-400">Keamanan data</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight text-white">Pembukuanmu tetap milikmu</h2>
            <p class="mt-4 leading-relaxed text-slate-300">
                Catatan keuangan adalah data paling pribadi sebuah usaha. RapiKas dirancang supaya kamu tidak
                terkunci di dalamnya, dan supaya kebocoran pun tidak membuka isinya.
            </p>
            <a href="{{ $docs }}/kenalan/privasi/" target="_blank" rel="noopener"
               class="mt-6 inline-flex items-center gap-1 text-sm font-semibold text-kas-300 hover:text-kas-200">
                Baca penjelasan lengkapnya &rarr;
            </a>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ([
                ['Terenkripsi', 'Nomor rekening, NPWP, dan lampiran disimpan terenkripsi. Cadangan harian dikunci sebelum meninggalkan server.'],
                ['Unduh semua data', 'Satu klik, seluruh pembukuan dan lampiran dalam satu ZIP berformat CSV — bisa dibuka di Excel.'],
                ['Salinan ke Drive-mu', 'Kirim salinan otomatis ke Google Drive milikmu sendiri, harian, mingguan, atau bulanan.'],
                ['Terpisah per usaha', 'Setiap usaha punya basis data sendiri. Data usaha lain tidak pernah tercampur.'],
            ] as [$judul, $isi])
                <div class="rounded-2xl border border-white/10 bg-white/5 p-5">
                    <h3 class="font-semibold text-white">{{ $judul }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-300">{{ $isi }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ============================================================== Gratis --}}
<section id="gratis" class="scroll-mt-20">
    <div class="mx-auto max-w-6xl px-5 py-20">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold uppercase tracking-wide text-kas-600">Gratis?</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight text-tinta">Ya, gratis. Dan kodenya terbuka.</h2>
            <p class="mt-3 text-slate-600">
                RapiKas dibagikan sebagai kontribusi untuk UMKM Indonesia, dengan lisensi perangkat lunak bebas AGPL-3.0.
                Pilih cara memakainya:
            </p>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-3">
            <div class="kartu flex flex-col border-2 border-rapi-600 p-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-rapi-600">Paling mudah</p>
                <h3 class="mt-2 text-lg font-semibold text-slate-900">Pakai di rapikas.web.id</h3>
                <p class="mb-5 mt-2 text-sm leading-relaxed text-slate-600">Daftar, langsung mencatat. Server, cadangan, dan pembaruan diurus.</p>
                <a href="{{ $ctaUrl }}" class="tombol-utama mt-auto w-full">{{ $ctaTeks }}</a>
            </div>
            <div class="kartu flex flex-col p-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Untuk yang bisa</p>
                <h3 class="mt-2 text-lg font-semibold text-slate-900">Pasang sendiri</h3>
                <p class="mb-5 mt-2 text-sm leading-relaxed text-slate-600">Jalankan di server atau komputermu sendiri dengan Docker. Datamu sepenuhnya di tanganmu.</p>
                <a href="{{ $docs }}/pasang/sendiri/" target="_blank" rel="noopener" class="tombol-biasa mt-auto w-full">Panduan pasang</a>
            </div>
            <div class="kartu flex flex-col p-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Untuk yang sibuk</p>
                <h3 class="mt-2 text-lg font-semibold text-slate-900">Dipasangkan</h3>
                <p class="mb-5 mt-2 text-sm leading-relaxed text-slate-600">Mau RapiKas di server milik usahamu tapi tidak sempat memasang? Bisa dipasangkan.</p>
                <a href="{{ $docs }}/pasang/jasa/" target="_blank" rel="noopener" class="tombol-biasa mt-auto w-full">Selengkapnya</a>
            </div>
        </div>

        <p class="mt-8 text-sm text-slate-500">
            Kode sumber di <a href="https://github.com/agungmyid-git/rapikas" target="_blank" rel="noopener" class="font-medium text-rapi-700 hover:underline">GitHub</a>.
            Kalau RapiKas membantu usahamu, kamu bisa
            <a href="https://saweria.co/agungmyid" target="_blank" rel="noopener" class="font-medium text-rapi-700 hover:underline">memberi dukungan</a>
            untuk merawat dan mengembangkannya.
        </p>
    </div>
</section>

{{-- ================================================================= FAQ --}}
<section class="border-t border-slate-100 bg-slate-50/70">
    <div class="mx-auto max-w-3xl px-5 py-20">
        <h2 class="text-center text-3xl font-bold tracking-tight text-tinta">Pertanyaan yang sering muncul</h2>

        <div class="mt-10 space-y-3">
            @foreach ([
                ['Saya tidak paham akuntansi. Bisa?', 'Bisa. Kamu mencatat dengan bahasa sehari-hari — "uang masuk dari jualan", "bayar listrik". Akun dan jurnalnya dipilih RapiKas. Kalau penasaran, jurnalnya tetap bisa dilihat.'],
                ['Apa itu SAK EMKM?', 'Standar Akuntansi Keuangan untuk Entitas Mikro, Kecil, dan Menengah dari Ikatan Akuntan Indonesia. Laporan yang mengikutinya lebih mudah diterima bank saat mengajukan pinjaman.'],
                ['Bisa dipakai di HP?', 'Bisa, lewat browser di HP, tablet, atau laptop. Tidak perlu memasang aplikasi.'],
                ['Kalau suatu saat saya berhenti memakai RapiKas?', 'Unduh semua datamu dalam format CSV, atau aktifkan salinan otomatis ke Google Drive-mu. Datamu tidak tersandera.'],
                ['Di mana data saya disimpan?', 'Di server pusat data di Eropa, terenkripsi untuk bagian yang paling sensitif, dengan cadangan harian yang juga terenkripsi. Rinciannya di Kebijakan Privasi.'],
                ['Benar-benar gratis? Apa ruginya?', 'Benar. Tidak ada paket berbayar dan tidak ada iklan. RapiKas dirawat dari dukungan sukarela penggunanya.'],
            ] as [$tanya, $jawab])
                <details class="group kartu p-5 [&_summary::-webkit-details-marker]:hidden">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-medium text-slate-900">
                        {{ $tanya }}
                        <span class="text-rapi-600 transition group-open:rotate-45">
                            <svg viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5"><path d="M10 4a1 1 0 011 1v4h4a1 1 0 110 2h-4v4a1 1 0 11-2 0v-4H5a1 1 0 110-2h4V5a1 1 0 011-1z"/></svg>
                        </span>
                    </summary>
                    <p class="mt-3 text-sm leading-relaxed text-slate-600">{{ $jawab }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- ========================================================== Ajakan akhir --}}
<section class="bg-gradient-to-br from-rapi-600 to-rapi-800">
    <div class="mx-auto max-w-4xl px-5 py-16 text-center">
        <h2 class="text-3xl font-bold tracking-tight text-white">Kas rapi, bisnis hepi.</h2>
        <p class="mx-auto mt-3 max-w-xl text-rapi-100">Mulai dari satu catatan hari ini. Laporan bulan depan sudah menunggu.</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ $ctaUrl }}" class="tombol bg-white px-6 py-3 text-base font-semibold text-rapi-700 hover:bg-rapi-50">{{ $ctaTeks }} &rarr;</a>
            <a href="{{ $docs }}" target="_blank" rel="noopener" class="tombol border border-white/40 px-6 py-3 text-base text-white hover:bg-white/10">Baca dokumentasi</a>
        </div>
    </div>
</section>

</main>

{{-- ================================================================ Kaki --}}
<footer class="border-t border-slate-200">
    <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-5 py-8 text-sm text-slate-500 md:flex-row">
        <div class="flex items-center gap-3">
            <x-logo varian="lambang" tinggi="h-9" class="shrink-0" />
            <span class="flex shrink-0 flex-col items-start gap-1">
                <img src="{{ asset('gambar/rapikas-tulisan.png') }}" alt="RapiKas" class="h-6 w-auto max-w-none">
                <img src="{{ asset('gambar/rapikas-slogan.png') }}" alt="Kas Rapi, Bisnis Hepi" class="h-2 w-auto max-w-none">
            </span>
            <span class="hidden sm:inline">&middot;</span>
            <span class="hidden sm:inline">Pembukuan SAK EMKM untuk UMKM Indonesia</span>
        </div>
        <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
            <a href="{{ $docs }}" target="_blank" rel="noopener" class="hover:text-rapi-700">Dokumentasi</a>
            <a href="{{ route('privasi') }}" class="hover:text-rapi-700">Privasi</a>
            <a href="{{ route('ketentuan') }}" class="hover:text-rapi-700">Ketentuan</a>
            <a href="https://github.com/agungmyid-git/rapikas" target="_blank" rel="noopener" class="hover:text-rapi-700">GitHub</a>
        </div>
    </div>
    {{--
        PEMBERITAHUAN ATRIBUSI — WAJIB DIPERTAHANKAN (ATRIBUSI.md, AGPL-3.0 Pasal 7(b)).
    --}}
    <p class="pb-8 text-center text-xs text-slate-400">
        &copy; {{ date('Y') }} dikembangkan oleh
        <a href="https://agung.my.id" target="_blank" rel="noopener" class="font-medium text-slate-500 hover:underline">agung.my.id</a>
    </p>
</footer>

</body>
</html>
