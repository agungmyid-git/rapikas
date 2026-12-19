<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bukti Pembelian {{ $dokumen->nomor }}</title>
    @vite(['resources/css/app.css'])
</head>
{{--
    Bukti pembelian untuk arsip sendiri, bukan untuk diserahkan kepada pemasok
    — notanya justru datang dari mereka. Lembar ini dilampirkan pada nota
    aslinya supaya arsip kertas dan pembukuan bisa saling ditelusuri lewat nomor.
--}}
<body class="bg-white p-8 text-slate-900" onload="window.print()">

<div class="mx-auto max-w-2xl">

    <div class="flex items-start justify-between border-b-2 border-slate-800 pb-4">
        <div class="flex items-start gap-3">
            <x-logo varian="lambang" tinggi="h-14" class="mt-0.5 shrink-0" />

            <div>
                <div class="text-xl font-bold uppercase">{{ $usahaAktif->nama }}</div>
                @if ($usahaAktif->alamat)
                    <div class="text-sm">{{ $usahaAktif->alamat }}</div>
                @endif
            </div>
        </div>
        <div class="text-right">
            <div class="text-lg font-bold uppercase">Bukti Pembelian</div>
            <div class="angka mt-1 text-sm">{{ $dokumen->nomor }}</div>
            <div class="text-sm">{{ tanggal($dokumen->tanggal) }}</div>
        </div>
    </div>

    <div class="mt-4 grid grid-cols-2 gap-4 text-sm">
        <div>
            <div class="text-xs uppercase tracking-wide text-slate-500">Pemasok</div>
            <div class="font-medium">{{ $dokumen->kontak?->nama ?? '—' }}</div>
            @if ($dokumen->kontak?->alamat)
                <div>{{ $dokumen->kontak->alamat }}</div>
            @endif
        </div>
        <div class="text-right">
            <div><span class="text-slate-500">Cara bayar:</span> <span class="capitalize">{{ $dokumen->cara_bayar }}</span></div>
            @if ($dokumen->referensi)
                <div><span class="text-slate-500">No. nota pemasok:</span> {{ $dokumen->referensi }}</div>
            @endif
            @if ($dokumen->jatuh_tempo)
                <div><span class="text-slate-500">Jatuh tempo:</span> {{ tanggal($dokumen->jatuh_tempo) }}</div>
            @endif
        </div>
    </div>

    <table class="mt-5 w-full text-sm">
        <thead>
            <tr class="border-y border-slate-400">
                <th class="py-1.5 text-left">Keterangan</th>
                <th class="py-1.5 text-right">Jumlah</th>
                <th class="py-1.5 text-right">Harga</th>
                <th class="py-1.5 text-right">Nilai</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($dokumen->baris as $b)
                <tr class="border-b border-slate-200">
                    <td class="py-1.5">{{ $b->deskripsi }}</td>
                    <td class="angka py-1.5 text-right">{{ qty($b->qty) }} {{ $b->satuan }}</td>
                    <td class="angka py-1.5 text-right">{{ rupiah($b->harga) }}</td>
                    <td class="angka py-1.5 text-right">{{ rupiah($b->jumlah) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="py-1 text-right">Jumlah</td>
                <td class="angka py-1 text-right">{{ rupiah($dokumen->subtotal) }}</td>
            </tr>
            @if ((float) $dokumen->diskon > 0)
                <tr>
                    <td colspan="3" class="py-1 text-right">Diskon</td>
                    <td class="angka py-1 text-right">({{ rupiah($dokumen->diskon) }})</td>
                </tr>
            @endif
            @if ((float) $dokumen->ppn > 0)
                <tr>
                    <td colspan="3" class="py-1 text-right">PPN Masukan</td>
                    <td class="angka py-1 text-right">{{ rupiah($dokumen->ppn) }}</td>
                </tr>
            @endif
            @if ((float) $dokumen->biaya_kirim > 0)
                <tr>
                    <td colspan="3" class="py-1 text-right">Ongkos angkut</td>
                    <td class="angka py-1 text-right">{{ rupiah($dokumen->biaya_kirim) }}</td>
                </tr>
            @endif
            <tr class="border-t-2 border-slate-800 font-bold">
                <td colspan="3" class="py-2 text-right">TOTAL</td>
                <td class="angka py-2 text-right">Rp {{ rupiah($dokumen->total) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="mt-3 border border-slate-300 px-3 py-2 text-sm italic">
        Terbilang: {{ ucfirst(terbilang((float) $dokumen->total)) }} rupiah
    </div>

    <div class="mt-10 grid grid-cols-2 gap-8 text-center text-sm">
        <div>
            <div>Diterima oleh,</div>
            <div class="mt-16 border-t border-slate-400 pt-1">(...............................)</div>
        </div>
        <div>
            <div>Disetujui,</div>
            <div class="mt-16 border-t border-slate-400 pt-1">{{ $usahaAktif->nama_pemilik }}</div>
        </div>
    </div>

    <p class="mt-8 text-center text-xs text-slate-400">
        Dicetak dari RapiKas pada {{ tanggal(now()) }}
    </p>
</div>

</body>
</html>
