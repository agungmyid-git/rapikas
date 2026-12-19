@extends('layouts.app')
@section('judul', $jurnal->nomor)
@section('subjudul', tanggal($jurnal->tanggal).' · '.$jurnal->namaJenis())

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <div class="mx-auto max-w-4xl space-y-4">

        <x-kepala-laporan judul="BUKTI JURNAL" :periode="$jurnal->nomor" />

        <div class="kartu overflow-hidden">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-4 py-3">
                <div>
                    <div class="font-medium">{{ $jurnal->keterangan ?: '—' }}</div>
                    <div class="mt-0.5 text-xs text-slate-500">
                        {{ tanggal($jurnal->tanggal) }}
                        @if ($jurnal->referensi) &middot; ref. {{ $jurnal->referensi }} @endif
                        @if ($jurnal->periode) &middot; periode {{ $jurnal->periode->nama }} @endif
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    @if ($jurnal->dariDokumen())
                        <span class="lencana bg-slate-100 text-slate-600">terbentuk otomatis</span>
                    @endif
                    <x-status :nilai="$jurnal->status" />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Akun</th>
                            <th>Keterangan</th>
                            <th class="text-right">Debit</th>
                            <th class="text-right">Kredit</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($jurnal->baris as $b)
                            <tr>
                                <td>
                                    <a href="{{ route('laporan.buku-besar', ['akun' => $b->akun_id]) }}"
                                       class="hover:text-rapi-700 hover:underline">
                                        {{ $b->akun->kode }} — {{ $b->akun->nama }}
                                    </a>
                                    @if ($b->kontak)
                                        <span class="block text-xs text-slate-500">{{ $b->kontak->nama }}</span>
                                    @endif
                                </td>
                                <td class="text-slate-600">{{ $b->keterangan ?: '—' }}</td>
                                <td class="kolom-uang">{{ (float) $b->debit != 0.0 ? rupiah($b->debit) : '' }}</td>
                                <td class="kolom-uang">{{ (float) $b->kredit != 0.0 ? rupiah($b->kredit) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-300 font-semibold">
                            <td colspan="2" class="px-3 py-2">JUMLAH</td>
                            <td class="kolom-uang px-3 py-2">{{ rupiah($jurnal->total_debit) }}</td>
                            <td class="kolom-uang px-3 py-2">{{ rupiah($jurnal->total_kredit) }}</td>
                        </tr>
                        @unless ($jurnal->seimbang())
                            <tr class="text-red-700">
                                <td colspan="4" class="px-3 pb-2 text-sm">
                                    Belum seimbang — selisih Rp {{ rupiah(abs($jurnal->selisih())) }}.
                                </td>
                            </tr>
                        @endunless
                    </tfoot>
                </table>
            </div>

            @if ($jurnal->dibatalkan())
                <div class="border-t border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    Dibatalkan {{ tanggal($jurnal->dibatalkan_at) }}: {{ $jurnal->alasan_batal }}
                </div>
            @endif
        </div>

        @if ($jurnal->dariDokumen())
            <div class="tanpa-cetak rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
                Jurnal ini terbentuk dari
                <strong>{{ $jurnal->sumber_jenis }} #{{ $jurnal->sumber_id }}</strong>.
                Untuk mengubahnya, ubahlah dokumen asalnya — supaya dokumen dan jurnalnya tidak pernah bercerita berbeda.
            </div>
        @endif

        <x-lampiran :objek="$jurnal" judul="Bukti jurnal" />

        <div class="tanpa-cetak flex flex-wrap gap-2">
            @if ($jurnal->draf())
                <form method="POST" action="{{ route('jurnal.posting', $jurnal) }}">
                    @csrf
                    <button class="tombol-utama">Posting ke buku besar</button>
                </form>
                @unless ($jurnal->dariDokumen())
                    <a href="{{ route('jurnal.ubah', $jurnal) }}" class="tombol-biasa">Ubah</a>
                    <form method="POST" action="{{ route('jurnal.hapus', $jurnal) }}"
                          onsubmit="return confirm('Hapus draf {{ $jurnal->nomor }}?')">
                        @csrf @method('DELETE')
                        <button class="tombol-bahaya">Hapus draf</button>
                    </form>
                @endunless
            @endif

            @if ($jurnal->sudahDiposting() && ! $jurnal->dariDokumen())
                <form method="POST" action="{{ route('jurnal.batal', $jurnal) }}" class="flex flex-wrap items-end gap-2"
                      onsubmit="return confirm('Batalkan jurnal ini?')">
                    @csrf
                    <div>
                        <label class="label" for="alasan">Alasan pembatalan</label>
                        <input id="alasan" name="alasan" class="kolom w-72" required maxlength="200">
                    </div>
                    <button class="tombol-bahaya">Batalkan jurnal</button>
                </form>
            @endif

            <a href="{{ route('jurnal.index') }}" class="tombol-biasa">Kembali ke daftar</a>
        </div>
    </div>

@endsection
