@extends('layouts.app')
@section('judul', $pembayaran->nomor)
@section('subjudul', tanggal($pembayaran->tanggal).' · '.($pembayaran->kontak?->nama ?? '—'))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <div class="mx-auto max-w-3xl space-y-4">

        <div class="kartu p-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <div class="text-xs uppercase tracking-wide text-slate-500">
                        {{ $pembayaran->arah === 'masuk' ? 'Bukti penerimaan pembayaran' : 'Bukti pembayaran kepada pemasok' }}
                    </div>
                    <div class="mt-0.5 text-xl font-semibold">{{ $pembayaran->nomor }}</div>
                </div>
                <x-status :nilai="$pembayaran->status" />
            </div>

            <div class="angka mt-4 text-3xl font-bold {{ $pembayaran->arah === 'masuk' ? 'text-kas-700' : 'text-slate-900' }}">
                Rp {{ rupiah($pembayaran->jumlah) }}
            </div>
            <div class="mt-1 text-sm italic text-slate-500">
                {{ ucfirst(terbilang((float) $pembayaran->jumlah)) }} rupiah
            </div>

            <dl class="mt-5 grid gap-x-6 gap-y-3 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Tanggal</dt>
                    <dd>{{ tanggal($pembayaran->tanggal) }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500">
                        {{ $pembayaran->arah === 'masuk' ? 'Diterima dari' : 'Dibayarkan kepada' }}
                    </dt>
                    <dd>{{ $pembayaran->kontak?->nama ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500">
                        {{ $pembayaran->arah === 'masuk' ? 'Masuk ke' : 'Diambil dari' }}
                    </dt>
                    <dd>{{ $pembayaran->akunKas?->label() }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Cara</dt>
                    <dd>{{ \App\Models\Pembayaran::METODE[$pembayaran->metode] ?? $pembayaran->metode }}</dd>
                </div>
                @if ($pembayaran->referensi)
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">No. bukti</dt>
                        <dd>{{ $pembayaran->referensi }}</dd>
                    </div>
                @endif
                @if ($pembayaran->keterangan)
                    <div class="sm:col-span-2">
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Keterangan</dt>
                        <dd>{{ $pembayaran->keterangan }}</dd>
                    </div>
                @endif
            </dl>

            @if ($pembayaran->status === 'dibatalkan')
                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
                    Dibatalkan: {{ $pembayaran->alasan_batal }}
                </div>
            @endif
        </div>

        {{-- --------------------------------------------- Faktur yang dilunasi --}}
        <div class="kartu overflow-hidden">
            <div class="border-b border-slate-100 px-4 py-3 font-medium">Dialokasikan ke faktur</div>
            @if ($pembayaran->alokasi->isEmpty())
                <x-kosong pesan="Tidak dialokasikan ke faktur mana pun."
                          petunjuk="Seluruhnya dibukukan sebagai uang muka." />
            @else
                <table class="tabel">
                    <thead>
                        <tr><th>Faktur</th><th>Tanggal</th><th class="text-right">Dibayarkan</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($pembayaran->alokasi as $a)
                            @php $dok = $a->penjualan ?? $a->pembelian; @endphp
                            <tr>
                                <td>
                                    @if ($dok)
                                        <a href="{{ route($a->penjualan ? 'penjualan.show' : 'pembelian.show', $dok) }}"
                                           class="font-medium text-rapi-700 hover:underline">{{ $dok->nomor }}</a>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td>{{ $dok ? tanggal($dok->tanggal, true) : '—' }}</td>
                                <td class="kolom-uang font-medium">{{ rupiah($a->jumlah) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-300 font-semibold">
                            <td colspan="2" class="px-3 py-2">Jumlah dialokasikan</td>
                            <td class="kolom-uang px-3 py-2">{{ rupiah($pembayaran->alokasi->sum('jumlah')) }}</td>
                        </tr>
                        @if ($pembayaran->belumDialokasikan() > 0)
                            <tr class="text-slate-600">
                                <td colspan="2" class="px-3 py-1.5">Dibukukan sebagai uang muka</td>
                                <td class="kolom-uang px-3 py-1.5">{{ rupiah($pembayaran->belumDialokasikan()) }}</td>
                            </tr>
                        @endif
                    </tfoot>
                </table>
            @endif
        </div>

        @if ($pembayaran->jurnal)
            <div class="kartu overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                    <h2 class="font-medium">Jurnal yang terbentuk</h2>
                    <a href="{{ route('jurnal.show', $pembayaran->jurnal) }}" class="text-xs text-rapi-700 hover:underline">
                        {{ $pembayaran->jurnal->nomor }}
                    </a>
                </div>
                <table class="tabel">
                    <thead><tr><th>Akun</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead>
                    <tbody>
                        @foreach ($pembayaran->jurnal->baris as $b)
                            <tr>
                                <td>{{ $b->akun->kode }} — {{ $b->akun->nama }}</td>
                                <td class="kolom-uang">{{ (float) $b->debit != 0.0 ? rupiah($b->debit) : '' }}</td>
                                <td class="kolom-uang">{{ (float) $b->kredit != 0.0 ? rupiah($b->kredit) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500">
                    Pembayaran tidak menyentuh akun pendapatan maupun beban — pendapatannya sudah diakui saat
                    fakturnya diposting.
                </p>
            </div>
        @endif

        <x-lampiran :objek="$pembayaran" />

        <div class="tanpa-cetak flex flex-wrap gap-2">
            @if ($pembayaran->status === 'diposting' && boleh('admin', 'akuntan'))
                <form method="POST" action="{{ route('pembayaran.batal', $pembayaran) }}"
                      class="flex flex-wrap items-end gap-2"
                      onsubmit="return confirm('Batalkan pembayaran ini? Sisa tagihan fakturnya akan kembali seperti semula.')">
                    @csrf
                    <div>
                        <label class="label" for="alasan">Alasan pembatalan</label>
                        <input id="alasan" name="alasan" class="kolom w-72" required maxlength="200">
                    </div>
                    <button class="tombol-bahaya">Batalkan pembayaran</button>
                </form>
            @endif
            <a href="{{ route('pembayaran.index') }}" class="tombol-biasa">Kembali ke daftar</a>
        </div>
    </div>

@endsection
