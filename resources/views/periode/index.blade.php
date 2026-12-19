@extends('layouts.app')
@section('judul', 'Tutup Periode')
@section('subjudul', 'Mengunci bulan yang laporannya sudah diserahkan')

@section('isi')

    <div class="mb-4 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
        Menutup periode mengunci seluruh transaksi bertanggal di dalamnya: tidak bisa ditambah, diubah, maupun
        dibatalkan lagi. Inilah satu-satunya pengaman agar laporan yang sudah dicetak tidak berubah diam-diam
        sesudahnya. Periode harus ditutup berurutan, dari yang paling lama.
    </div>

    {{-- Membuka tahun buku baru --}}
    <form method="POST" action="{{ route('periode.tahun-buku') }}"
          class="kartu tanpa-cetak mb-4 flex flex-wrap items-end gap-3 p-4">
        @csrf
        <div>
            <label class="label" for="tahun">Buka tahun buku baru</label>
            <input id="tahun" type="number" name="tahun" min="2000" max="2100" class="kolom angka w-32"
                   value="{{ now()->year + 1 }}">
        </div>
        <button class="tombol-biasa">Buka tahun buku</button>
        <p class="pb-2 text-xs text-slate-500">Dua belas periodenya dibuatkan sekaligus.</p>
    </form>

    @foreach ($tahun as $tb)
        <div class="kartu mb-4 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                <div>
                    <h2 class="font-medium">
                        Tahun buku {{ $tb->nama }}
                        @if ($tb->aktif)
                            <span class="lencana ml-1 bg-rapi-100 text-rapi-800">aktif</span>
                        @endif
                    </h2>
                    <p class="text-xs text-slate-500">
                        {{ tanggal($tb->tanggal_mulai) }} sampai {{ tanggal($tb->tanggal_selesai) }}
                    </p>
                </div>
                <x-status :nilai="$tb->status" />
            </div>

            <div class="overflow-x-auto">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Periode</th>
                            <th>Rentang tanggal</th>
                            <th>Status</th>
                            <th>Ditutup</th>
                            <th class="tanpa-cetak text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tb->periode as $p)
                            <tr>
                                <td class="font-medium">{{ $p->nama }}</td>
                                <td class="whitespace-nowrap text-slate-600">
                                    {{ tanggal($p->tanggal_mulai, true) }} – {{ tanggal($p->tanggal_selesai, true) }}
                                </td>
                                <td><x-status :nilai="$p->status" /></td>
                                <td class="text-slate-500">{{ $p->ditutup_at ? tanggal($p->ditutup_at, true) : '—' }}</td>
                                <td class="tanpa-cetak text-right">
                                    @if ($p->terbuka())
                                        <form method="POST" action="{{ route('periode.tutup', $p) }}" class="inline"
                                              onsubmit="return confirm('Tutup {{ $p->nama }}? Sesudah ini transaksi bertanggal di dalamnya terkunci.')">
                                            @csrf
                                            <button class="text-xs text-rapi-700 hover:underline">Tutup periode</button>
                                        </form>
                                    @elseif ($tb->terbuka())
                                        <details class="inline text-left">
                                            <summary class="cursor-pointer text-xs text-amber-700 hover:underline">Buka kembali</summary>
                                            <form method="POST" action="{{ route('periode.buka', $p) }}"
                                                  class="mt-2 w-72 space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3">
                                                @csrf
                                                <p class="text-xs text-amber-900">
                                                    Laporan yang sudah diserahkan bisa berubah sesudah ini.
                                                    Alasannya dicatat di jejak aktivitas berikut nama Anda.
                                                </p>
                                                <input name="alasan" class="kolom" required maxlength="200"
                                                       placeholder="Alasan membuka kembali">
                                                <button class="tombol-bahaya w-full text-xs">Buka kembali</button>
                                            </form>
                                        </details>
                                    @else
                                        <span class="text-xs text-slate-400">terkunci</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
        <p class="font-medium text-slate-800">Menutup tahun buku</p>
        <p class="mt-1 text-xs">
            Seluruh periode di dalamnya harus ditutup lebih dahulu. Penutupan tahun memindahkan saldo pendapatan
            dan beban ke Saldo Laba lewat jurnal penutup, sehingga tahun berikutnya dimulai dari nol untuk akun
            laba rugi. Karena tidak bisa dibatalkan dengan mudah, penutupan tahun dijalankan lewat baris perintah:
            <code class="rounded bg-slate-100 px-1">php artisan rapikas:tutup-tahun {{ $usahaAktif->slug }}</code>
        </p>
    </div>

@endsection
