@props(['aksi' => null])

{{-- Bilah penyaring. Selalu berupa GET agar hasil saringan bisa dijadikan tautan. --}}
<form method="GET" action="{{ $aksi }}" class="tanpa-cetak kartu mb-4 flex flex-wrap items-end gap-3 p-3">
    {{ $slot }}
    <button class="tombol-utama">Tampilkan</button>
</form>
