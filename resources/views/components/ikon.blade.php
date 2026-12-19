@props(['nama' => 'titik'])

@php
    /*
     * Ikon digambar langsung sebagai path SVG, bukan diambil dari pustaka ikon.
     * Pustaka ikon menambah berkas yang harus diunduh untuk hal yang di sini
     * cuma dua puluh gambar, dan RapiKas dipakai lewat jaringan seluler.
     */
    $jalur = [
        'rumah' => 'M3 10.5 12 3l9 7.5M5 9.5V20a1 1 0 0 0 1 1h3v-6h6v6h3a1 1 0 0 0 1-1V9.5',
        'dompet' => 'M3 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2m-16 0v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-3m-16-7h16m0 7h-4a2 2 0 1 1 0-4h4',
        'keranjang' => 'M3 4h2l2.4 11a2 2 0 0 0 2 1.6h7.8a2 2 0 0 0 2-1.6L21 8H6M9 20.5h.01M17 20.5h.01',
        'kotak' => 'm3 7.5 9-4.5 9 4.5m-18 0v9l9 4.5 9-4.5v-9m-18 0 9 4.5m9-4.5-9 4.5m0 0V21',
        'uang' => 'M12 6v12m3-9c0-1.1-1.3-2-3-2s-3 .9-3 2 1.3 2 3 2 3 .9 3 2-1.3 2-3 2-3-.9-3-2M3 5h18v14H3z',
        'neraca' => 'M4 4h16v16H4zM4 10h16M10 10v10',
        'grafik' => 'M4 19V5m0 14h16M8 15l3.5-4L15 14l4-6',
        'arus' => 'M4 8h11l-3-3m3 3-3 3M20 16H9l3-3m-3 3 3 3',
        'jam' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-13.5V12l3.5 2',
        'daftar' => 'M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01',
        'buku' => 'M4 5a2 2 0 0 1 2-2h13v18H6a2 2 0 0 1-2-2zm3 0v14',
        'orang' => 'M16 20v-1.5a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4V20M10 10.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM17 11a3 3 0 1 0 0-6M20 20v-1.5a3.6 3.6 0 0 0-2.5-3.4',
        'label' => 'M3 12V5a2 2 0 0 1 2-2h7l9 9-9 9-9-9Zm5-5h.01',
        'gedung' => 'M4 21V6a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v15M15 21V10h4a1 1 0 0 1 1 1v10M3 21h18M7.5 9h3M7.5 13h3M7.5 17h3',
        'meterai' => 'M12 3 4 6v6c0 4.5 3.2 8.3 8 9 4.8-.7 8-4.5 8-9V6l-8-3Zm-3 9 2 2 4-4',
        'gembok' => 'M6 11h12a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1Zm2 0V7.5a4 4 0 1 1 8 0V11',
        'toko' => 'M3 9.5 4.5 4h15L21 9.5M3 9.5a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0M4.5 12v8h15v-8',
        'gir' => 'M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm8-3.5a8 8 0 0 0-.15-1.5l2-1.6-2-3.4-2.4 1a8 8 0 0 0-2.6-1.5L14.5 2h-5l-.35 2.5a8 8 0 0 0-2.6 1.5l-2.4-1-2 3.4 2 1.6a8 8 0 0 0 0 3l-2 1.6 2 3.4 2.4-1a8 8 0 0 0 2.6 1.5L9.5 22h5l.35-2.5a8 8 0 0 0 2.6-1.5l2.4 1 2-3.4-2-1.6c.1-.5.15-1 .15-1.5Z',
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'tambah' => 'M12 5v14M5 12h14',
        'cetak' => 'M7 8V3h10v5M7 18H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 15h10v6H7z',
        'unduh' => 'M12 3v12m0 0-4-4m4 4 4-4M4 19h16',
        'cari' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Zm5.5-1.5L21 21',
        'kembali' => 'M19 12H5m0 0 6-6m-6 6 6 6',
        'titik' => 'M12 12h.01',
    ][$nama] ?? 'M12 12h.01';
@endphp

<svg {{ $attributes->merge(['class' => 'h-5 w-5']) }} viewBox="0 0 24 24" fill="none"
     stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="{{ $jalur }}" />
</svg>
