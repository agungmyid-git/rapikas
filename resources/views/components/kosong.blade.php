@props(['pesan' => 'Belum ada data.', 'petunjuk' => null])

<div class="px-4 py-12 text-center">
    <p class="text-sm text-slate-500">{{ $pesan }}</p>
    @if ($petunjuk)
        <p class="mt-1 text-xs text-slate-400">{{ $petunjuk }}</p>
    @endif
    {{ $slot }}
</div>
