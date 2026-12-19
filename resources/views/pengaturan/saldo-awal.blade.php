@extends('layouts.app')
@section('judul', 'Saldo Awal')
@section('subjudul', 'Memindahkan keadaan usaha yang sudah berjalan ke dalam RapiKas')

@section('isi')

    @if (! $boleh)
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-medium">Saldo awal sudah terkunci.</p>
            <p class="mt-1">
                Pembukuan sudah memuat transaksi, sehingga saldo awal tidak dapat diubah lagi — mengubahnya
                akan menggeser seluruh angka sesudahnya, termasuk harga pokok penjualan yang mungkin sudah
                terlanjur dilaporkan. Koreksi lewat
                <a href="{{ route('jurnal.form') }}" class="underline">jurnal penyesuaian</a> bila memang ada yang keliru.
            </p>
            @if ($jurnal)
                <p class="mt-2">
                    Jurnal saldo awal yang berlaku:
                    <a href="{{ route('jurnal.show', $jurnal) }}" class="font-medium underline">{{ $jurnal->nomor }}</a>
                    &middot; {{ tanggal($jurnal->tanggal) }} &middot; Rp {{ rupiah($jurnal->total_debit) }}
                </p>
            @endif
        </div>
    @else
        <div class="mb-4 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
            Isikan keadaan usaha Anda pada
            <strong>{{ tanggal($tahun?->tanggal_mulai) }}</strong> — berapa uang yang ada, berapa piutang yang
            belum tertagih, berapa utang ke pemasok, dan barang apa saja yang masih di rak. Yang ditanya cukup
            <em>berapa saldonya</em>; sisi debit atau kreditnya ditentukan sistem.
            <span class="mt-1 block">
                Kosongkan yang tidak ada. Selisihnya dibukukan sebagai Modal Pemilik — sebab apa pun yang
                tersisa sesudah harta dikurangi utang memang hak Anda.
            </span>
        </div>
    @endif

    <form method="POST" action="{{ route('saldo-awal.simpan') }}" enctype="multipart/form-data"
          x-data="saldoAwal()" @nota-baris.window="isiDariNota($event.detail)" class="space-y-4">
        @csrf

        @if ($boleh && $barang->isNotEmpty())
            <x-foto-nota judul="Isi stok awal dari foto"
                         keterangan="Foto daftar barang di rak atau lembar stok opname. Jumlah dan nilai modal tiap barang yang namanya cocok dicoba dibaca otomatis; fotonya ikut tersimpan di jurnal saldo awal."
                         :opsi="['mode' => 'saldo', 'barang' => $barang->map(fn ($b) => ['id' => $b->id, 'nama' => $b->nama, 'kode' => $b->kode])->values()]" />
        @endif

        <div class="kartu p-5">
            <label class="label" for="tanggal">Saldo awal per tanggal</label>
            <input id="tanggal" type="date" name="tanggal" class="kolom sm:w-64"
                   value="{{ old('tanggal', $tahun?->tanggal_mulai?->toDateString()) }}" @disabled(! $boleh)>
            <p class="mt-1 text-xs text-slate-500">Bawaannya awal tahun buku yang aktif.</p>
        </div>

        {{-- ------------------------------------------------------ Stok awal --}}
        @if ($barang->isNotEmpty())
            <div class="kartu overflow-hidden">
                <div class="border-b border-slate-100 px-4 py-3">
                    <h2 class="font-medium">Barang yang masih ada di rak</h2>
                    <p class="text-xs text-slate-500">
                        Nilai diisi dengan modal barangnya — berapa yang Anda bayarkan untuk memperolehnya,
                        bukan harga jualnya. Angka inilah yang nanti menjadi harga pokok saat barangnya terjual.
                    </p>
                </div>

                <div class="overflow-x-auto">
                    <table class="tabel">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Barang</th>
                                <th class="w-40 text-right">Jumlah</th>
                                <th class="w-48 text-right">Nilai modal seluruhnya (Rp)</th>
                                <th class="w-36 text-right">Modal per satuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($barang as $b)
                                <tr :class="dariNota[{{ $b->id }}] ? 'bg-amber-50' : ''" @input="dariNota[{{ $b->id }}] = false">
                                    <td class="whitespace-nowrap font-medium">{{ $b->kode }}</td>
                                    <td>{{ $b->nama }}</td>
                                    <td>
                                        <input type="number" step="0.0001" min="0" class="kolom angka text-right"
                                               name="stok[{{ $b->id }}][qty]"
                                               x-model.number="stok[{{ $b->id }}].qty" @disabled(! $boleh)>
                                        <span class="mt-0.5 block text-right text-xs text-slate-400">{{ $b->satuan }}</span>
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" class="kolom angka text-right"
                                               name="stok[{{ $b->id }}][nilai]"
                                               x-model.number="stok[{{ $b->id }}].nilai" @disabled(! $boleh)>
                                    </td>
                                    <td class="kolom-uang pt-4 text-slate-600"
                                        x-text="perSatuan({{ $b->id }})"></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-slate-300 font-semibold">
                                <td colspan="3" class="px-3 py-2">Nilai persediaan awal</td>
                                <td class="kolom-uang px-3 py-2" x-text="rp(totalStok())"></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500">
                    Nilai persediaan pada neraca diambil dari jumlah di atas, bukan diketik terpisah — supaya
                    angka di neraca dan angka di kartu stok tidak mungkin berbeda.
                </p>
            </div>
        @endif

        {{-- --------------------------------------------------- Saldo akun --}}
        @php
            $kelompokTampil = [
                'Harta yang dimiliki' => $akun->where('kelompok', 'aset'),
                'Utang yang harus dibayar' => $akun->where('kelompok', 'kewajiban'),
                'Modal' => $akun->where('kelompok', 'ekuitas'),
            ];
            $akunPersediaanId = \App\Models\Pengaturan::ambil('akun_persediaan');
        @endphp

        @foreach ($kelompokTampil as $judul => $daftar)
            <div class="kartu overflow-hidden">
                <div class="border-b border-slate-100 px-4 py-3 font-medium">{{ $judul }}</div>
                <table class="tabel">
                    <tbody>
                        @foreach ($daftar as $a)
                            @php $persediaan = (int) $akunPersediaanId === $a->id; @endphp
                            <tr>
                                <td class="w-1/2">
                                    {{ $a->nama }}
                                    @if ($a->nama_awam)
                                        <span class="block text-xs text-slate-400">{{ $a->nama_awam }}</span>
                                    @endif
                                </td>
                                <td class="w-64">
                                    @if ($persediaan)
                                        <div class="kolom bg-slate-100 text-right text-slate-500"
                                             x-text="rp(totalStok())"></div>
                                        <span class="mt-0.5 block text-right text-xs text-slate-400">
                                            diambil dari daftar barang di atas
                                        </span>
                                    @else
                                        <input type="number" step="0.01" class="kolom angka text-right"
                                               name="akun[{{ $a->id }}]"
                                               value="{{ old('akun.'.$a->id, $saldo[$a->id] ?? null) ?: '' }}"
                                               placeholder="0" @disabled(! $boleh)>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach

        @if ($boleh)
            <label class="flex items-start gap-2 rounded-lg bg-slate-50 p-3 text-sm">
                <input type="checkbox" name="seimbangkan" value="1" checked
                       class="mt-0.5 rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                <span>
                    <span class="font-medium">Bukukan selisihnya sebagai Modal Pemilik</span>
                    <span class="block text-xs text-slate-500">
                        Biarkan tercentang bila Anda tidak tahu persis berapa modal yang sudah disetor. Sistem
                        akan menghitungnya sendiri: harta dikurangi utang.
                    </span>
                </span>
            </label>

            <div class="flex gap-2">
                <button class="tombol-utama">Simpan saldo awal</button>
                <a href="{{ route('dasbor') }}" class="tombol-biasa">Batal</a>
            </div>
        @endif
    </form>

<script>
    function saldoAwal() {
        return {
            stok: @js($barang->mapWithKeys(fn ($b) => [$b->id => ['qty' => null, 'nilai' => null]])),
            dariNota: {},

            /** Dari foto (resources/js/ocr/nota.js). Hanya mengisi yang masih kosong. */
            isiDariNota({ baris }) {
                for (const b of baris || []) {
                    const s = this.stok[b.barang_id];
                    if (!s) continue;
                    let terisi = false;
                    if (b.qty !== null && !(Number(s.qty) > 0)) { s.qty = Number(b.qty); terisi = true; }
                    if (b.nilai !== null && !(Number(s.nilai) > 0)) { s.nilai = Number(b.nilai); terisi = true; }
                    if (terisi) this.dariNota[b.barang_id] = true;
                }
            },

            totalStok() {
                return Object.values(this.stok).reduce((j, s) => j + (Number(s.nilai) || 0), 0);
            },

            perSatuan(id) {
                const s = this.stok[id];
                const qty = Number(s?.qty) || 0;
                const nilai = Number(s?.nilai) || 0;

                return qty > 0 ? this.rp(nilai / qty) : '—';
            },

            rp(n) {
                return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);
            },
        };
    }
</script>

@endsection
