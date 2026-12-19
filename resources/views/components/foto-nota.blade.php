@props([
    'opsi' => [],
    'judul' => 'Isi dari foto nota',
    'keterangan' => 'Foto struk, nota, atau kuitansi. Jumlah, tanggal, dan nomornya dicoba dibaca otomatis; fotonya ikut tersimpan sebagai bukti.',
])

{{--
    Kotak "Isi dari foto nota". Foto dibaca di browser (Tesseract, tanpa AI,
    tanpa dikirim ke pihak lain), hasilnya mengisi formulir tempat kotak ini
    berada, dan berkasnya ikut terkirim sebagai "bukti" — dilampirkan oleh
    controller sesudah dokumennya tersimpan. Formulirnya harus multipart.
--}}
<div class="kartu space-y-3 p-5" x-data="bacaNota(@js($opsi))">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-medium">{{ $judul }}</h2>
            <p class="text-xs text-slate-500">
                {{ $keterangan }}
            </p>
        </div>
        <label class="tombol-biasa cursor-pointer">
            <x-ikon nama="label" class="h-4 w-4" />
            <span x-text="status === 'siap' ? 'Pilih / ambil foto' : 'Ganti foto'">Pilih / ambil foto</span>
            <input type="file" name="bukti" accept="image/*,application/pdf" class="sr-only"
                   @change="pilih($event)">
        </label>
    </div>

    <div x-show="status === 'memuat'" x-cloak class="text-sm text-slate-600">
        Menyiapkan pembaca nota&hellip; <span class="text-xs text-slate-400">(pertama kali sekitar 5 MB, sesudahnya tersimpan di browser)</span>
    </div>
    <div x-show="status === 'membaca'" x-cloak class="space-y-1">
        <p class="text-sm text-slate-600">Membaca nota&hellip; <span x-text="progres + '%'"></span></p>
        <div class="h-1.5 overflow-hidden rounded-full bg-slate-100">
            <div class="h-full bg-rapi-600 transition-all" :style="`width: ${progres}%`"></div>
        </div>
    </div>
    <p x-show="pesan" x-cloak x-text="pesan"
       class="rounded-lg px-3 py-2 text-sm"
       :class="status === 'selesai' ? 'bg-amber-50 text-amber-900' : 'bg-slate-50 text-slate-600'"></p>
    <details x-show="teks" x-cloak class="text-xs text-slate-500">
        <summary class="cursor-pointer">Lihat teks yang terbaca</summary>
        <pre class="mt-2 max-h-48 overflow-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-3 font-mono" x-text="teks"></pre>
    </details>
</div>
