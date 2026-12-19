@extends('layouts.app')
@section('judul', $dokumen->nomor)
@section('subjudul', tanggal($dokumen->tanggal).' · '.($dokumen->kontak?->nama ?? 'Pembeli umum'))

@section('aksi')
    @if ($dokumen->sudahDiposting() && boleh('admin', 'akuntan', 'kasir'))
        <a href="{{ route('retur.jual.form', $dokumen) }}" class="tombol-biasa tanpa-cetak text-xs">
            <x-ikon nama="kembali" class="h-4 w-4" /> Buat retur
        </a>
    @endif
    <a href="{{ route('penjualan.cetak', $dokumen) }}" class="tombol-biasa tanpa-cetak text-xs" target="_blank">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak nota
    </a>
@endsection

@section('isi')

    <div class="grid gap-4 lg:grid-cols-3">

        <div class="space-y-4 lg:col-span-2">

            {{-- ---------------------------------------------------- Rincian --}}
            <div class="kartu overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                    <h2 class="font-medium">Rincian faktur</h2>
                    @if ($dokumen->status === 'diposting')
                        <x-status :nilai="$dokumen->statusBayar()" />
                    @else
                        <x-status :nilai="$dokumen->status" />
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="tabel">
                        <thead>
                            <tr>
                                <th>Barang</th>
                                <th class="text-right">Jumlah</th>
                                <th class="text-right">Harga</th>
                                <th class="text-right">Diskon</th>
                                <th class="text-right">Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($dokumen->baris as $b)
                                <tr>
                                    <td>
                                        {{ $b->deskripsi }}
                                        @if ($b->barang)
                                            <span class="block text-xs text-slate-500">{{ $b->barang->kode }}</span>
                                        @endif
                                    </td>
                                    <td class="angka text-right">{{ qty($b->qty) }} {{ $b->satuan }}</td>
                                    <td class="kolom-uang">{{ rupiah($b->harga) }}</td>
                                    <td class="kolom-uang text-slate-500">
                                        {{ (float) $b->diskon_nilai > 0 ? rupiah($b->diskon_nilai) : '—' }}
                                    </td>
                                    <td class="kolom-uang font-medium">{{ rupiah($b->jumlah) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <dl class="space-y-1 border-t border-slate-100 p-4 text-sm">
                    <div class="flex justify-between"><dt>Jumlah barang</dt><dd class="kolom-uang">{{ rupiah($dokumen->subtotal) }}</dd></div>
                    @if ((float) $dokumen->diskon > 0)
                        <div class="flex justify-between text-slate-600"><dt>Diskon faktur</dt><dd class="kolom-uang">({{ rupiah($dokumen->diskon) }})</dd></div>
                    @endif
                    @if ((float) $dokumen->ppn > 0)
                        <div class="flex justify-between text-slate-600"><dt>Dasar pengenaan pajak</dt><dd class="kolom-uang">{{ rupiah($dokumen->dpp) }}</dd></div>
                        <div class="flex justify-between text-slate-600"><dt>PPN</dt><dd class="kolom-uang">{{ rupiah($dokumen->ppn) }}</dd></div>
                    @endif
                    @if ((float) $dokumen->biaya_kirim > 0)
                        <div class="flex justify-between text-slate-600"><dt>Ongkos kirim</dt><dd class="kolom-uang">{{ rupiah($dokumen->biaya_kirim) }}</dd></div>
                    @endif
                    <div class="flex justify-between border-t-2 border-slate-300 pt-1.5 text-base font-semibold">
                        <dt>TOTAL</dt><dd class="kolom-uang">{{ rupiah($dokumen->total) }}</dd>
                    </div>
                    @if ((float) $dokumen->diretur > 0)
                        <div class="flex justify-between text-slate-600">
                            <dt>Diretur</dt><dd class="kolom-uang">({{ rupiah($dokumen->diretur) }})</dd>
                        </div>
                    @endif
                    @if ($dokumen->cara_bayar === 'kredit' && $dokumen->status === 'diposting')
                        <div class="flex justify-between text-slate-600"><dt>Sudah dibayar</dt><dd class="kolom-uang">{{ rupiah($dokumen->terbayar) }}</dd></div>
                        <div class="flex justify-between font-semibold {{ $dokumen->sisa() > 0 ? 'text-amber-700' : 'text-kas-700' }}">
                            <dt>Sisa tagihan</dt><dd class="kolom-uang">{{ rupiah($dokumen->sisa()) }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            {{-- ----------------------------------------------------- Jurnal --}}
            @if ($dokumen->jurnal)
                <div class="kartu overflow-hidden">
                    <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                        <h2 class="font-medium">Jurnal yang terbentuk</h2>
                        <a href="{{ route('jurnal.show', $dokumen->jurnal) }}" class="text-xs text-rapi-700 hover:underline">
                            {{ $dokumen->jurnal->nomor }}
                        </a>
                    </div>
                    <table class="tabel">
                        <thead>
                            <tr><th>Akun</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($dokumen->jurnal->baris as $b)
                                <tr>
                                    <td>{{ $b->akun->kode }} — {{ $b->akun->nama }}</td>
                                    <td class="kolom-uang">{{ (float) $b->debit != 0.0 ? rupiah($b->debit) : '' }}</td>
                                    <td class="kolom-uang">{{ (float) $b->kredit != 0.0 ? rupiah($b->kredit) : '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500">
                        Laba kotor faktur ini Rp {{ rupiah($dokumen->labaKotor()) }} —
                        penjualan bersih dikurangi harga pokok barang yang keluar.
                    </p>
                </div>
            @endif
        </div>

        {{-- ------------------------------------------------------ Sisi kanan --}}
        <div class="space-y-4">

            <div class="kartu p-4 text-sm">
                <dl class="space-y-2.5">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Pelanggan</dt>
                        <dd>{{ $dokumen->kontak?->nama ?? 'Pembeli umum' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Cara bayar</dt>
                        <dd class="capitalize">{{ $dokumen->cara_bayar }}
                            @if ($dokumen->akunKas) &middot; {{ $dokumen->akunKas->nama }} @endif
                        </dd>
                    </div>
                    @if ($dokumen->jatuh_tempo)
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">Jatuh tempo</dt>
                            <dd class="{{ $dokumen->terlambat() ? 'font-medium text-red-700' : '' }}">
                                {{ tanggal($dokumen->jatuh_tempo) }}
                                @if ($dokumen->terlambat())
                                    (telat {{ (int) $dokumen->jatuh_tempo->diffInDays(now()) }} hari)
                                @endif
                            </dd>
                        </div>
                    @endif
                    @if ($dokumen->referensi)
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">No. pesanan</dt>
                            <dd>{{ $dokumen->referensi }}</dd>
                        </div>
                    @endif
                    @if ($dokumen->keterangan)
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">Keterangan</dt>
                            <dd>{{ $dokumen->keterangan }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($dokumen->status === 'dibatalkan')
                    <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-800">
                        Dibatalkan: {{ $dokumen->alasan_batal }}
                    </div>
                @endif
            </div>

            {{-- ------------------------------------------------- Pelunasan --}}
            @if ($dokumen->status === 'diposting' && $dokumen->cara_bayar === 'kredit' && $dokumen->sisa() > 0 && boleh('admin', 'akuntan', 'kasir'))
                <form method="POST" action="{{ route('pembayaran.cepat', ['penjualan', $dokumen->id]) }}"
                      class="kartu tanpa-cetak space-y-3 p-4">
                    @csrf
                    <h2 class="font-medium">Catat pembayaran</h2>

                    <div>
                        <label class="label" for="bayar_tanggal">Tanggal</label>
                        <input id="bayar_tanggal" type="date" name="tanggal" class="kolom" required value="{{ now()->toDateString() }}">
                    </div>
                    <div>
                        <label class="label" for="bayar_jumlah">Jumlah (Rp)</label>
                        <input id="bayar_jumlah" type="number" step="0.01" min="0.01" max="{{ $dokumen->sisa() }}"
                               name="jumlah" class="kolom angka" value="{{ $dokumen->sisa() }}">
                        <p class="mt-1 text-xs text-slate-500">Sisa tagihan Rp {{ rupiah($dokumen->sisa()) }}.</p>
                    </div>
                    <div>
                        <label class="label" for="bayar_kas">Diterima di</label>
                        <select id="bayar_kas" name="akun_kas_id" class="kolom" required>
                            @foreach (\App\Models\AkunKas::aktif()->orderByDesc('utama')->get() as $k)
                                <option value="{{ $k->id }}">{{ $k->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="bayar_metode">Cara</label>
                        <select id="bayar_metode" name="metode" class="kolom">
                            @foreach (\App\Models\Pembayaran::METODE as $kunci => $label)
                                <option value="{{ $kunci }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="bayar_ref">No. bukti</label>
                        <input id="bayar_ref" name="referensi" class="kolom" maxlength="60">
                    </div>

                    <button class="tombol-utama w-full">Simpan pembayaran</button>
                </form>
            @endif

            {{-- Retur atas faktur ini --}}
            @if ($dokumen->retur->isNotEmpty())
                <div class="kartu">
                    <div class="border-b border-slate-100 px-4 py-3 font-medium">Retur</div>
                    @foreach ($dokumen->retur as $r)
                        <a href="{{ route('retur.jual.show', $r) }}"
                           class="flex items-center justify-between border-b border-slate-100 px-4 py-2 text-sm hover:bg-slate-50
                                  {{ $r->berlaku() ? '' : 'opacity-60' }}">
                            <span>
                                {{ $r->nomor }}
                                <span class="block text-xs text-slate-500">
                                    {{ tanggal($r->tanggal, true) }} &middot; {{ $r->alasan }}
                                </span>
                            </span>
                            <span class="kolom-uang">{{ rupiah($r->total) }}</span>
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- Riwayat pembayaran --}}
            @if ($dokumen->alokasi->isNotEmpty())
                <div class="kartu">
                    <div class="border-b border-slate-100 px-4 py-3 font-medium">Riwayat pembayaran</div>
                    @foreach ($dokumen->alokasi as $a)
                        <a href="{{ route('pembayaran.show', $a->pembayaran) }}"
                           class="flex items-center justify-between border-b border-slate-100 px-4 py-2 text-sm hover:bg-slate-50">
                            <span>
                                {{ $a->pembayaran->nomor }}
                                <span class="block text-xs text-slate-500">{{ tanggal($a->pembayaran->tanggal, true) }}</span>
                            </span>
                            <span class="kolom-uang">{{ rupiah($a->jumlah) }}</span>
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- ------------------------------------------------------ Aksi --}}
            <x-lampiran :objek="$dokumen" judul="Bukti dan dokumen" />

            <div class="tanpa-cetak space-y-2">
                @if ($dokumen->draf() && boleh('admin', 'akuntan', 'kasir'))
                    <form method="POST" action="{{ route('penjualan.posting', $dokumen) }}">
                        @csrf
                        <button class="tombol-utama w-full">Posting faktur</button>
                    </form>
                    <a href="{{ route('penjualan.ubah', $dokumen) }}" class="tombol-biasa w-full">Ubah</a>
                    <form method="POST" action="{{ route('penjualan.hapus', $dokumen) }}"
                          onsubmit="return confirm('Hapus draf {{ $dokumen->nomor }}?')">
                        @csrf @method('DELETE')
                        <button class="tombol-bahaya w-full">Hapus draf</button>
                    </form>
                @endif

                @if ($dokumen->status === 'diposting' && boleh('admin', 'akuntan'))
                    <form method="POST" action="{{ route('penjualan.batal', $dokumen) }}" class="kartu space-y-2 p-4"
                          onsubmit="return confirm('Batalkan faktur ini? Stok akan dikembalikan dan jurnalnya dibatalkan.')">
                        @csrf
                        <label class="label" for="alasan">Batalkan faktur</label>
                        <input id="alasan" name="alasan" class="kolom" required maxlength="200" placeholder="Alasan pembatalan">
                        <button class="tombol-bahaya w-full">Batalkan faktur</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

@endsection
