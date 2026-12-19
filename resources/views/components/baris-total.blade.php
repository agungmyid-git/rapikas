@props(['label', 'nilai', 'tebal' => false, 'garis' => false])

<tr class="{{ $tebal ? 'font-semibold' : '' }} {{ $garis ? 'border-t-2 border-slate-300' : '' }}">
    <td class="px-3 py-1.5">{{ $label }}</td>
    <td class="kolom-uang px-3 py-1.5 {{ $nilai < 0 ? 'text-red-700' : '' }}">{{ akuntansi($nilai) }}</td>
</tr>
