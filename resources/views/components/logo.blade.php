@props([
    'varian' => 'penuh',   // penuh | lambang
    'terang' => false,     // untuk latar gelap
    'tinggi' => 'h-16',
])

@php
    /*
     * Berkas gambarnya dibangkitkan dari satu logo sumber oleh perintah
     * rapikas:aset-logo, bukan disunting satu per satu. Kalau logonya berganti,
     * jalankan perintah itu dan seluruh tempat di bawah ikut berganti.
     *
     * Versi "terang" adalah logo yang birunya diputihkan, untuk dipakai di atas
     * menu samping yang berlatar biru tua.
     */
    $berkas = 'gambar/rapikas-'.($varian === 'lambang' ? 'lambang' : 'penuh').($terang ? '-terang' : '').'.png';
@endphp

<img src="{{ asset($berkas) }}"
     alt="RapiKas — Kas Rapi, Bisnis Hepi"
     {{ $attributes->merge(['class' => $tinggi.' w-auto']) }}>
