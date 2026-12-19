<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota {{ $dokumen->nomor }}</title>
    @vite(['resources/css/app.css'])
</head>
{{--
    Nota siap cetak. Halaman tersendiri, bukan bagian dari tata letak biasa:
    nota dicetak dan diserahkan kepada pembeli, jadi tidak boleh ada menu,
    tombol, atau apa pun yang hanya berarti bagi pemakai sistemnya.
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
                <div class="text-sm">
                    {{ collect([$usahaAktif->kota, $usahaAktif->provinsi, $usahaAktif->kode_pos])->filter()->join(', ') }}
                </div>
                @if ($usahaAktif->telepon)
                    <div class="text-sm">Telp. {{ $usahaAktif->telepon }}</div>
                @endif
                @if ($usahaAktif->npwp)
                    <div class="text-sm">NPWP {{ $usahaAktif->npwp }}</div>
                @endif
            </div>
        </div>
        <div class="text-right">
            <div class="text-lg font-bold uppercase">
                {{ $usahaAktif->memungutPpn() ? 'Faktur Penjualan' : 'Nota Penjualan' }}
            </div>
            <div class="angka mt-1 text-sm">{{ $dokumen->nomor }}</div>
            <div class="text-sm">{{ tanggal($dokumen->tanggal) }}</div>
        </div>
    </div>

    <div class="mt-4 grid grid-cols-2 gap-4 text-sm">
        <div>
            <div class="text-xs uppercase tracking-wide text-slate-500">Kepada</div>
            <div class="font-medium">{{ $dokumen->kontak?->nama ?? 'Pembeli umum' }}</div>
            @if ($dokumen->kontak?->alamat)
                <div>{{ $dokumen->kontak->alamat }}</div>
            @endif
            @if ($dokumen->kontak?->npwp)
                <div>NPWP {{ $dokumen->kontak->npwp }}</div>
            @endif
        </div>
        <div class="text-right">
            <div><span class="text-slate-500">Cara bayar:</span> <span class="capitalize">{{ $dokumen->cara_bayar }}</span></div>
            @if ($dokumen->jatuh_tempo)
                <div><span class="text-slate-500">Jatuh tempo:</span> {{ tanggal($dokumen->jatuh_tempo) }}</div>
            @endif
            @if ($dokumen->referensi)
                <div><span class="text-slate-500">No. pesanan:</span> {{ $dokumen->referensi }}</div>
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
                    <td colspan="3" class="py-1 text-right">Dasar Pengenaan Pajak</td>
                    <td class="angka py-1 text-right">{{ rupiah($dokumen->dpp) }}</td>
                </tr>
                <tr>
                    <td colspan="3" class="py-1 text-right">
                        PPN {{ rtrim(rtrim(number_format((float) $usahaAktif->tarif_ppn, 2, ',', '.'), '0'), ',') }}%
                    </td>
                    <td class="angka py-1 text-right">{{ rupiah($dokumen->ppn) }}</td>
                </tr>
            @endif
            @if ((float) $dokumen->biaya_kirim > 0)
                <tr>
                    <td colspan="3" class="py-1 text-right">Ongkos kirim</td>
                    <td class="angka py-1 text-right">{{ rupiah($dokumen->biaya_kirim) }}</td>
                </tr>
            @endif
            <tr class="border-t-2 border-slate-800 font-bold">
                <td colspan="3" class="py-2 text-right">TOTAL</td>
                <td class="angka py-2 text-right">Rp {{ rupiah($dokumen->total) }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- Jumlah dalam huruf: pengaman lazim terhadap angka yang diubah
         setelah nota ditandatangani. --}}
    <div class="mt-3 border border-slate-300 px-3 py-2 text-sm italic">
        Terbilang: {{ ucfirst(terbilang((float) $dokumen->total)) }} rupiah
    </div>

    @if ($dokumen->cara_bayar === 'kredit' && $dokumen->sisa() > 0)
        <div class="mt-3 text-sm">
            Sudah dibayar Rp {{ rupiah($dokumen->terbayar) }} &middot;
            <strong>Sisa tagihan Rp {{ rupiah($dokumen->sisa()) }}</strong>
        </div>
    @endif

    @if ($dokumen->keterangan)
        <div class="mt-3 text-sm text-slate-600">{{ $dokumen->keterangan }}</div>
    @endif

    <div class="mt-10 grid grid-cols-2 gap-8 text-center text-sm">
        <div>
            <div>Penerima,</div>
            <div class="mt-16 border-t border-slate-400 pt-1">
                {{ $dokumen->kontak?->nama ?? '(...............................)' }}
            </div>
        </div>
        <div>
            <div>{{ $usahaAktif->kota ?: 'Hormat kami' }}, {{ tanggal($dokumen->tanggal) }}</div>
            <div class="mt-16 border-t border-slate-400 pt-1">{{ $usahaAktif->nama }}</div>
        </div>
    </div>

    <p class="mt-8 text-center text-xs text-slate-400">
        Dicetak dari RapiKas pada {{ tanggal(now()) }}
    </p>
</div>

</body>
</html>
