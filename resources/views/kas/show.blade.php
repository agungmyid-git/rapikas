@extends('layouts.app')
@section('judul', $transaksi->nomor)
@section('subjudul', tanggal($transaksi->tanggal))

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
                        {{ match ($transaksi->jenis) {
                            'masuk' => 'Bukti penerimaan uang',
                            'keluar' => 'Bukti pengeluaran uang',
                            default => 'Bukti pemindahan uang',
                        } }}
                    </div>
                    <div class="mt-0.5 text-xl font-semibold">{{ $transaksi->nomor }}</div>
                </div>
                <x-status :nilai="$transaksi->status" />
            </div>

            <div class="angka mt-4 text-3xl font-bold {{ $transaksi->jenis === 'masuk' ? 'text-kas-700' : 'text-slate-900' }}">
                Rp {{ rupiah($transaksi->jumlah) }}
            </div>
            <div class="mt-1 text-sm italic text-slate-500">
                {{ ucfirst(terbilang((float) $transaksi->jumlah)) }} rupiah
            </div>

            <dl class="mt-5 grid gap-x-6 gap-y-3 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Tanggal</dt>
                    <dd>{{ tanggal($transaksi->tanggal) }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500">
                        {{ $transaksi->jenis === 'masuk' ? 'Diterima di' : 'Diambil dari' }}
                    </dt>
                    <dd>{{ $transaksi->akunKas?->label() }}</dd>
                </div>
                @if ($transaksi->jenis === 'transfer')
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Dipindahkan ke</dt>
                        <dd>{{ $transaksi->akunKasTujuan?->label() }}</dd>
                    </div>
                @else
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">
                            {{ $transaksi->jenis === 'masuk' ? 'Berasal dari' : 'Untuk' }}
                        </dt>
                        <dd>{{ $transaksi->akunLawan?->nama }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Cara pembayaran</dt>
                    <dd>{{ \App\Models\Pembayaran::METODE[$transaksi->metode] ?? $transaksi->metode }}</dd>
                </div>
                @if ($transaksi->referensi)
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">No. bukti</dt>
                        <dd>{{ $transaksi->referensi }}</dd>
                    </div>
                @endif
                @if ($transaksi->kontak)
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Pihak terkait</dt>
                        <dd>{{ $transaksi->kontak->nama }}</dd>
                    </div>
                @endif
                <div class="sm:col-span-2">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Keterangan</dt>
                    <dd>{{ $transaksi->keterangan }}</dd>
                </div>
            </dl>

            @if ($transaksi->status === 'dibatalkan')
                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
                    Dibatalkan: {{ $transaksi->alasan_batal }}
                </div>
            @endif
        </div>

        {{-- Jurnal yang terbentuk. Ditampilkan supaya siapa pun bisa memeriksa
             bahwa uang yang dicatat memang masuk ke akun yang benar. --}}
        @if ($transaksi->jurnal)
            <div class="kartu overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                    <h2 class="font-medium">Jurnal yang terbentuk</h2>
                    <a href="{{ route('jurnal.show', $transaksi->jurnal) }}" class="text-xs text-rapi-700 hover:underline">
                        {{ $transaksi->jurnal->nomor }}
                    </a>
                </div>
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Akun</th>
                            <th class="text-right">Debit</th>
                            <th class="text-right">Kredit</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transaksi->jurnal->baris as $b)
                            <tr>
                                <td>{{ $b->akun->kode }} — {{ $b->akun->nama }}</td>
                                <td class="kolom-uang">{{ (float) $b->debit != 0.0 ? rupiah($b->debit) : '' }}</td>
                                <td class="kolom-uang">{{ (float) $b->kredit != 0.0 ? rupiah($b->kredit) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-lampiran :objek="$transaksi" />

        {{-- ----------------------------------------------------------- Aksi --}}
        <div class="tanpa-cetak flex flex-wrap gap-2">
            @if ($transaksi->status === 'draf' && boleh('admin', 'akuntan', 'kasir'))
                <form method="POST" action="{{ route('kas.posting', $transaksi) }}">
                    @csrf
                    <button class="tombol-utama">Posting ke buku besar</button>
                </form>
                <a href="{{ route('kas.ubah', $transaksi) }}" class="tombol-biasa">Ubah</a>

                <form method="POST" action="{{ route('kas.hapus', $transaksi) }}"
                      onsubmit="return confirm('Hapus draf {{ $transaksi->nomor }}?')">
                    @csrf @method('DELETE')
                    <button class="tombol-bahaya">Hapus draf</button>
                </form>
            @endif

            @if ($transaksi->status === 'diposting' && boleh('admin', 'akuntan'))
                <form method="POST" action="{{ route('kas.batal', $transaksi) }}" class="flex flex-wrap items-end gap-2"
                      onsubmit="return confirm('Batalkan transaksi ini? Jurnalnya akan dibatalkan juga.')">
                    @csrf
                    <div>
                        <label class="label" for="alasan">Alasan pembatalan</label>
                        <input id="alasan" name="alasan" class="kolom w-72" required maxlength="200"
                               placeholder="Mis. salah tempat uang">
                    </div>
                    <button class="tombol-bahaya">Batalkan</button>
                </form>
            @endif

            <a href="{{ route('kas.index') }}" class="tombol-biasa">Kembali ke daftar</a>
        </div>
    </div>

@endsection
