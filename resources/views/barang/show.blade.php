@extends('layouts.app')
@section('judul', $barang->nama)
@section('subjudul', $barang->kode.($barang->kategori ? ' · '.$barang->kategori->nama : ''))

@section('aksi')
    @if (boleh('admin', 'akuntan', 'kasir'))
        <a href="{{ route('barang.edit', $barang) }}" class="tombol-biasa tanpa-cetak text-xs">Ubah</a>
    @endif
@endsection

@section('isi')

    <div class="grid gap-4 lg:grid-cols-3">

        <div class="space-y-4 lg:col-span-2">

            @if ($barang->dicatatStoknya())
                <div class="grid gap-3 sm:grid-cols-4">
                    @foreach ([
                        ['Stok', qty($barang->stok).' '.$barang->satuan, $barang->stokMenipis() ? 'text-amber-700' : ''],
                        ['Harga pokok rata-rata', 'Rp '.rupiah($barang->hpp_rata2, 0), ''],
                        ['Harga jual', 'Rp '.rupiah($barang->harga_jual, 0), ''],
                        ['Nilai persediaan', 'Rp '.rupiah($barang->nilai_persediaan, 0), ''],
                    ] as [$label, $nilai, $warna])
                        <div class="kartu p-3">
                            <div class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</div>
                            <div class="angka mt-0.5 font-semibold {{ $warna }}">{{ $nilai }}</div>
                        </div>
                    @endforeach
                </div>

                @if ($barang->marginPersen() !== null)
                    <div class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-600">
                        Margin kotor {{ $barang->marginPersen() }}% — laba Rp
                        {{ rupiah((float) $barang->harga_jual - (float) $barang->hpp_rata2, 0) }} setiap {{ $barang->satuan }} terjual.
                    </div>
                @endif

                {{-- --------------------------------------------------- Kartu stok --}}
                <div class="kartu overflow-hidden">
                    <div class="border-b border-slate-100 px-4 py-3">
                        <h2 class="font-medium">Kartu stok</h2>
                        <p class="text-xs text-slate-500">
                            Tiap baris membawa keadaan sesudah dirinya. Harga pokok rata-rata berubah hanya saat barang masuk.
                        </p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="tabel">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Jenis</th>
                                    <th>Keterangan</th>
                                    <th class="text-right">Masuk</th>
                                    <th class="text-right">Keluar</th>
                                    <th class="text-right">Saldo</th>
                                    <th class="text-right">HPP rata-rata</th>
                                    <th class="text-right">Nilai</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($kartu as $k)
                                    <tr>
                                        <td class="whitespace-nowrap">{{ tanggal($k->tanggal, true) }}</td>
                                        <td class="whitespace-nowrap">{{ $k->namaJenis() }}</td>
                                        <td>{{ $k->keterangan ?: '—' }}</td>
                                        <td class="angka text-right text-kas-700">
                                            {{ (float) $k->qty_masuk > 0 ? qty($k->qty_masuk) : '' }}
                                        </td>
                                        <td class="angka text-right text-red-700">
                                            {{ (float) $k->qty_keluar > 0 ? qty($k->qty_keluar) : '' }}
                                        </td>
                                        <td class="angka text-right font-medium">{{ qty($k->saldo_qty) }}</td>
                                        <td class="kolom-uang text-slate-600">{{ rupiah($k->hpp_rata2) }}</td>
                                        <td class="kolom-uang">{{ rupiah($k->saldo_nilai) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8">
                                            <x-kosong pesan="Belum ada mutasi stok."
                                                      petunjuk="Stok bertambah lewat pembelian dan berkurang lewat penjualan." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="tanpa-cetak p-3">{{ $kartu->links() }}</div>
                </div>
            @else
                <div class="kartu p-5">
                    <h2 class="font-medium">Jasa</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $barang->nama }} tercatat sebagai jasa, sehingga tidak punya stok maupun harga pokok.
                        Penjualannya langsung diakui sebagai pendapatan.
                    </p>
                    <div class="mt-4 text-sm">
                        <span class="text-slate-500">Tarif:</span>
                        <span class="angka font-semibold">Rp {{ rupiah($barang->harga_jual) }}</span> per {{ $barang->satuan }}
                    </div>
                </div>
            @endif
        </div>

        {{-- ------------------------------------------------------ Sisi kanan --}}
        <div class="space-y-4">

            <div class="kartu p-4 text-sm">
                <dl class="space-y-2.5">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Kode</dt>
                        <dd class="font-medium">{{ $barang->kode }}</dd>
                    </div>
                    @if ($barang->barcode)
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">Barcode</dt>
                            <dd>{{ $barang->barcode }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Satuan</dt>
                        <dd>{{ $barang->satuan }}</dd>
                    </div>
                    @if ($barang->catatan)
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">Catatan</dt>
                            <dd>{{ $barang->catatan }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <x-lampiran :objek="$barang" judul="Foto dan dokumen barang" />

            {{-- ----------------------------------------- Penyesuaian stok --}}
            @if ($barang->dicatatStoknya() && boleh('admin', 'akuntan'))
                <form method="POST" action="{{ route('barang.sesuaikan', $barang) }}" enctype="multipart/form-data"
                      class="kartu tanpa-cetak space-y-3 p-4"
                      onsubmit="return confirm('Sesuaikan stok ke hasil hitung fisik? Selisihnya akan dijurnalkan.')">
                    @csrf
                    <h2 class="font-medium">Sesuaikan ke hitung fisik</h2>
                    <p class="text-xs text-slate-500">
                        Masukkan jumlah yang benar-benar ada di rak. Selisihnya dibukukan sebagai
                        Beban Selisih Persediaan, supaya nilai di neraca tetap cocok dengan barangnya.
                    </p>

                    <x-foto-nota judul="Isi dari foto lembar opname"
                                 keterangan="Foto lembar hitung fisik. Jumlah untuk barang ini dan tanggalnya dicoba dibaca otomatis; fotonya ikut tersimpan di jurnal penyesuaiannya."
                                 :opsi="['mode' => 'stok', 'barang' => [['id' => $barang->id, 'nama' => $barang->nama, 'kode' => $barang->kode]]]" />

                    <div>
                        <label class="label" for="sesuai_tanggal">Tanggal hitung</label>
                        <input id="sesuai_tanggal" type="date" name="tanggal" class="kolom" required value="{{ now()->toDateString() }}">
                    </div>
                    <div>
                        <label class="label" for="qty_fisik">Jumlah fisik ({{ $barang->satuan }})</label>
                        <input id="qty_fisik" type="number" step="0.0001" min="0" name="qty_fisik" class="kolom angka" required
                               value="{{ (float) $barang->stok }}">
                        <p class="mt-1 text-xs text-slate-500">Tercatat sekarang: {{ qty($barang->stok) }}</p>
                    </div>
                    <div>
                        <label class="label" for="sesuai_ket">Keterangan</label>
                        <input id="sesuai_ket" name="keterangan" class="kolom" maxlength="200" placeholder="Hasil stok opname">
                    </div>

                    <button class="tombol-utama w-full">Sesuaikan stok</button>
                </form>
            @endif

            <a href="{{ route('barang.index') }}" class="tombol-biasa tanpa-cetak w-full">Kembali ke daftar</a>
        </div>
    </div>

@endsection
