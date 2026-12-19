@props([
    'pengguna',
    'ukuran' => 'h-8 w-8',
    'teks' => 'text-xs',
])

@php($foto = $pengguna->fotoUrl())

@if ($foto)
    {{-- object-cover, bukan contain: foto profil hampir tidak pernah persegi,
         dan yang diinginkan adalah wajah terpotong rapi di dalam lingkaran,
         bukan gambar utuh dengan pinggiran kosong. --}}
    <img src="{{ $foto }}" alt="Foto {{ $pengguna->nama }}"
         {{ $attributes->merge(['class' => $ukuran.' shrink-0 rounded-full object-cover']) }}>
@else
    <span {{ $attributes->merge(['class' => $ukuran.' '.$teks.' flex shrink-0 items-center justify-center rounded-full bg-rapi-700 font-semibold text-white']) }}>
        {{ $pengguna->inisial() }}
    </span>
@endif
