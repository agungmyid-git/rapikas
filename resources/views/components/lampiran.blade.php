@props(['objek', 'judul' => 'Bukti transaksi'])

@php
    $daftar = app(\App\Services\LampiranService::class)->untuk($objek);
    $jenis = class_basename($objek);
    $bolehUbah = boleh('admin', 'akuntan', 'kasir');
@endphp

<div class="kartu overflow-hidden">
    <div class="border-b border-slate-100 px-4 py-3">
        <h2 class="font-medium">{{ $judul }}</h2>
        <p class="text-xs text-slate-500">
            Foto nota, rekening koran, atau faktur pemasok. Yang tersimpan di sini hanya bisa dibuka dari
            dalam pembukuan usaha ini.
        </p>
    </div>

    @if ($daftar->isEmpty())
        <p class="px-4 py-4 text-sm text-slate-400">Belum ada bukti yang dilampirkan.</p>
    @else
        <div class="divide-y divide-slate-100">
            @foreach ($daftar as $l)
                <div class="flex items-center gap-3 px-4 py-2.5 text-sm">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500">
                        <x-ikon :nama="$l->gambar() ? 'label' : 'buku'" class="h-5 w-5" />
                    </span>

                    <a href="{{ route('lampiran.tampil', $l) }}" target="_blank"
                       class="min-w-0 flex-1 hover:text-rapi-700">
                        <span class="block truncate font-medium">{{ $l->nama_berkas }}</span>
                        <span class="block text-xs text-slate-500">
                            {{ $l->ukuranTerbaca() }} &middot; {{ tanggal($l->created_at, true) }}
                        </span>
                    </a>

                    @if ($bolehUbah)
                        <form method="POST" action="{{ route('lampiran.hapus', $l) }}"
                              class="tanpa-cetak"
                              onsubmit="return confirm('Hapus lampiran {{ $l->nama_berkas }}?')">
                            @csrf @method('DELETE')
                            <button class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                    aria-label="Hapus lampiran">&times;</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($bolehUbah && $daftar->count() < \App\Services\LampiranService::JUMLAH_MAKSIMUM)
        <form method="POST" action="{{ route('lampiran.unggah') }}" enctype="multipart/form-data"
              class="tanpa-cetak border-t border-slate-100 p-3"
              x-data="{ nama: '' }">
            @csrf
            <input type="hidden" name="objek_jenis" value="{{ $jenis }}">
            <input type="hidden" name="objek_id" value="{{ $objek->getKey() }}">

            <div class="flex flex-wrap items-center gap-2">
                <label class="tombol-biasa cursor-pointer text-xs">
                    <x-ikon nama="tambah" class="h-4 w-4" /> Pilih berkas
                    <input type="file" name="berkas" class="hidden" required
                           accept="image/jpeg,image/png,image/webp,application/pdf"
                           @change="nama = $event.target.files[0]?.name ?? ''">
                </label>

                <span class="min-w-0 flex-1 truncate text-xs text-slate-500" x-text="nama || 'Belum ada berkas dipilih'"></span>

                <button class="tombol-utama text-xs" x-bind:disabled="! nama">Unggah</button>
            </div>

            <p class="mt-2 text-xs text-slate-400">
                Foto atau PDF, paling besar 5 MB. Foto nota dari kamera ponsel biasanya jauh di bawah itu.
            </p>
        </form>
    @endif
</div>
