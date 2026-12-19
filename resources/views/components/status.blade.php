@props(['nilai'])

@php
    $gaya = [
        // Biru untuk keadaan sistem, hijau untuk yang berarti urusannya beres.
        'draf' => 'bg-slate-100 text-slate-700',
        'diposting' => 'bg-rapi-100 text-rapi-800',
        'terbuka' => 'bg-rapi-100 text-rapi-800',

        'lunas' => 'bg-kas-100 text-kas-800',
        'disetor' => 'bg-kas-100 text-kas-800',
        'aktif' => 'bg-kas-100 text-kas-800',

        'sebagian' => 'bg-amber-100 text-amber-800',
        'dihitung' => 'bg-amber-100 text-amber-800',

        'belum' => 'bg-slate-100 text-slate-700',
        'ditutup' => 'bg-slate-200 text-slate-700',
        'dilepas' => 'bg-slate-200 text-slate-700',
        'dibatalkan' => 'bg-red-100 text-red-700',
    ][$nilai] ?? 'bg-slate-100 text-slate-700';
@endphp

<span class="lencana {{ $gaya }}">{{ str_replace('_', ' ', $nilai) }}</span>
