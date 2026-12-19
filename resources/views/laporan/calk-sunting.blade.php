@extends('layouts.app')
@section('judul', 'Sunting Catatan')
@section('subjudul', 'Bagian bertulisan dari Catatan atas Laporan Keuangan')

@section('isi')

@php
    $tambahanAwal = old('tambahan', $tambahan->map(fn ($c) => [
        'judul' => $c->judul,
        'isi' => $c->isi,
    ])->all());
@endphp

<form method="POST" action="{{ route('calk.simpan') }}"
      x-data="{ tambahan: @js(array_values($tambahanAwal)) }"
      class="mx-auto max-w-3xl space-y-4">
    @csrf @method('PUT')

    <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
        Yang disunting di sini hanya kalimatnya. Rincian angkanya — kas, piutang, persediaan, aset tetap,
        utang — dihitung sendiri dari buku besar dan tidak bisa diketik, supaya catatan dan laporan yang
        dijelaskannya tidak mungkin berselisih.
        <span class="mt-1 block text-xs">
            Kalimat bawaan sudah disusun mengikuti SAK EMKM dan apa yang benar-benar dikerjakan RapiKas.
            Ubah hanya bila usaha Anda memang berbeda.
        </span>
    </div>

    {{-- ------------------------------------------- Ikhtisar kebijakan --}}
    <div class="kartu p-5">
        <h2 class="font-medium">Ikhtisar kebijakan akuntansi</h2>

        <div class="mt-4 space-y-5">
            @foreach ($kebijakan as $k)
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <label class="label mb-0" for="judul-{{ $k->kunci }}">{{ $k->baku_judul }}</label>
                        @if ($k->diubah)
                            <span class="lencana bg-amber-100 text-amber-800">diubah dari bawaan</span>
                        @endif
                    </div>

                    <input id="judul-{{ $k->kunci }}" name="kebijakan[{{ $k->kunci }}][judul]"
                           class="kolom mt-1" maxlength="150"
                           value="{{ old('kebijakan.'.$k->kunci.'.judul', $k->judul) }}">

                    <textarea name="kebijakan[{{ $k->kunci }}][isi]" rows="4" maxlength="4000"
                              class="kolom mt-2 leading-relaxed">{{ old('kebijakan.'.$k->kunci.'.isi', $k->isi) }}</textarea>

                    @if ($k->diubah)
                        <details class="mt-1 text-xs text-slate-500">
                            <summary class="cursor-pointer">Lihat kalimat bawaannya</summary>
                            <p class="mt-1 rounded bg-slate-50 p-2 leading-relaxed">{{ $k->baku_isi }}</p>
                            <p class="mt-1">Kosongkan kotak di atas untuk kembali memakai kalimat bawaan.</p>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- ---------------------------------------------- Catatan tambahan --}}
    <div class="kartu p-5">
        <h2 class="font-medium">Catatan lain</h2>
        <p class="mt-1 text-sm text-slate-500">
            Untuk hal yang perlu dijelaskan tetapi tidak masuk kebijakan akuntansi — misalnya peristiwa
            penting setelah tanggal pelaporan, jaminan yang diberikan atas pinjaman, atau perkara yang
            sedang berjalan.
        </p>

        <div class="mt-4 space-y-4">
            <template x-for="(c, i) in tambahan" :key="i">
                <div class="rounded-lg border border-slate-200 p-3">
                    <div class="flex items-start gap-2">
                        <input :name="`tambahan[${i}][judul]`" x-model="c.judul" maxlength="150"
                               class="kolom" placeholder="Judul catatan">
                        <button type="button" @click="tambahan.splice(i, 1)"
                                class="mt-1 rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                aria-label="Hapus catatan">&times;</button>
                    </div>
                    <textarea :name="`tambahan[${i}][isi]`" x-model="c.isi" rows="3" maxlength="4000"
                              class="kolom mt-2 leading-relaxed" placeholder="Isi catatan"></textarea>
                </div>
            </template>

            <p x-show="tambahan.length === 0" class="text-sm text-slate-400">Belum ada catatan tambahan.</p>
        </div>

        <button type="button" @click="tambahan.push({ judul: '', isi: '' })"
                class="tombol-biasa mt-4 text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Tambah catatan
        </button>
    </div>

    <div class="flex gap-2">
        <button class="tombol-utama">Simpan catatan</button>
        <a href="{{ route('laporan.calk') }}" class="tombol-biasa">Batal</a>
    </div>
</form>

@endsection
