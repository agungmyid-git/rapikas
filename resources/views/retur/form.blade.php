@extends('layouts.app')

@php
    $jual = $jenis === 'penjualan';
    $pihak = $jual ? 'pelanggan' : 'pemasok';
@endphp

@section('judul', $jual ? 'Retur Penjualan' : 'Retur Pembelian')
@section('subjudul', 'Atas '.$dokumen->nomor.' · '.($dokumen->kontak?->nama ?? '—'))

@section('isi')

@php
    /*
     * Harga bersih tiap baris — sesudah diskon per baris. Dihitung di sini,
     * bukan di peramban, supaya angka yang ditampilkan sama persis dengan yang
     * dipakai server saat returnya disimpan.
     */
    $barisJson = $dokumen->baris->map(fn ($b) => [
        'id' => $b->id,
        'deskripsi' => $b->deskripsi,
        'satuan' => $b->satuan ?: '',
        'terjual' => (float) $b->qty,
        'sisa' => (float) ($sisa[$b->id] ?? 0),
        'harga' => (float) $b->qty > 0 ? round((float) $b->jumlah / (float) $b->qty, 2) : 0.0,
    ])->values();

    $adaSisa = collect($sisa)->sum() > 0;

    // Tarif PPN diambil dari dokumennya, bukan dari pengaturan sekarang: yang
    // dikembalikan adalah pajak yang dahulu benar-benar dipungut.
    $tarifPpn = (float) $dokumen->dpp > 0 ? round((float) $dokumen->ppn / (float) $dokumen->dpp * 100, 6) : 0.0;

    $bolehPotong = $dokumen->cara_bayar === 'kredit';
@endphp

@if (! $adaSisa)
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Seluruh barang pada {{ $dokumen->nomor }} sudah pernah diretur. Tidak ada lagi yang bisa dikembalikan.
        <a href="{{ route($jual ? 'penjualan.show' : 'pembelian.show', $dokumen) }}" class="underline">
            Kembali ke dokumennya
        </a>
    </div>
@else

<form method="POST" enctype="multipart/form-data"
      action="{{ route($jual ? 'retur.jual.simpan' : 'retur.beli.simpan', $dokumen) }}"
      x-data="returForm(@js($barisJson), {{ $tarifPpn }}, {{ (float) $dokumen->diskon }}, {{ (float) $dokumen->subtotal }})"
      @nota-baris.window="isiDariNota($event.detail)"
      class="space-y-4">
    @csrf

    <x-foto-nota keterangan="Foto nota retur atau surat jalan pengembalian. Tanggal dan jumlah tiap barang yang namanya cocok dengan baris di bawah dicoba dibaca otomatis; fotonya ikut tersimpan sebagai bukti."
                 :opsi="[
                     'mode' => 'retur',
                     'barang' => $barisJson->filter(fn ($b) => $b['sisa'] > 0)
                         ->map(fn ($b) => ['id' => $b['id'], 'nama' => $b['deskripsi']])->values(),
                 ]" />

    <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
        Isikan berapa banyak yang benar-benar kembali. Harga pokoknya diambil dari
        {{ $jual ? 'harga saat barang itu dijual' : 'biaya perolehan saat barang itu dibeli' }},
        bukan dari rata-rata yang berlaku sekarang — supaya laba yang sudah dilaporkan tidak ikut berubah.
    </div>

    {{-- ------------------------------------------------------------ Kepala --}}
    <div class="kartu grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="label" for="tanggal">Tanggal retur</label>
            <input id="tanggal" type="date" name="tanggal" class="kolom" required
                   value="{{ old('tanggal', now()->toDateString()) }}">
        </div>

        <div class="sm:col-span-2">
            <label class="label" for="alasan">Alasan</label>
            <input id="alasan" name="alasan" class="kolom" required maxlength="200"
                   value="{{ old('alasan') }}"
                   placeholder="{{ $jual ? 'Mis. buah busuk saat diterima' : 'Mis. barang tidak sesuai pesanan' }}">
        </div>

        <div>
            <label class="label" for="cara_kembali">Cara pengembalian</label>
            <select id="cara_kembali" name="cara_kembali" class="kolom" x-model="cara">
                @if ($bolehPotong)
                    <option value="potong_tagihan">
                        {{ $jual ? 'Potong sisa tagihan' : 'Potong sisa utang' }}
                    </option>
                @endif
                <option value="uang_kembali">
                    {{ $jual ? 'Uang dikembalikan ke pelanggan' : 'Uang diterima dari pemasok' }}
                </option>
            </select>
            @unless ($bolehPotong)
                <p class="mt-1 text-xs text-slate-500">
                    Dokumen ini tunai dan sudah lunas, jadi tidak ada tagihan yang bisa dipotong.
                </p>
            @endunless
        </div>

        <div x-show="cara === 'uang_kembali'" class="lg:col-span-2">
            <label class="label" for="akun_kas_id">
                {{ $jual ? 'Uang dikeluarkan dari' : 'Uang diterima di' }}
            </label>
            <select id="akun_kas_id" name="akun_kas_id" class="kolom">
                @foreach ($daftarKas as $k)
                    <option value="{{ $k->id }}" @selected($k->utama)>{{ $k->label() }}</option>
                @endforeach
            </select>
        </div>

        <div x-show="cara === 'potong_tagihan'" class="lg:col-span-2">
            <div class="rounded-lg bg-slate-50 px-3 py-2 text-sm">
                <span class="text-slate-500">{{ $jual ? 'Sisa tagihan' : 'Sisa utang' }} sekarang:</span>
                <span class="angka font-semibold">Rp {{ rupiah($dokumen->sisa()) }}</span>
                <span class="mt-0.5 block text-xs text-slate-500"
                      x-show="total() > {{ $dokumen->sisa() }} + 0.004">
                    Nilai retur melebihi sisa itu — pilih pengembalian uang, atau kurangi kuantitasnya.
                </span>
            </div>
        </div>
    </div>

    {{-- ------------------------------------------------------------- Baris --}}
    <div class="kartu overflow-hidden">
        <div class="border-b border-slate-100 px-4 py-3 font-medium">Barang yang dikembalikan</div>

        <div class="overflow-x-auto">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Barang</th>
                        <th class="text-right">{{ $jual ? 'Terjual' : 'Dibeli' }}</th>
                        <th class="text-right">Masih bisa diretur</th>
                        <th class="text-right">Harga</th>
                        <th class="w-40 text-right">Dikembalikan</th>
                        <th class="text-right">Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(b, i) in baris" :key="b.id">
                        <tr :class="[b.sisa <= 0 ? 'opacity-50' : '', b.dariNota ? 'bg-amber-50' : '']"
                            @input="b.dariNota = false">
                            <td>
                                <span x-text="b.deskripsi"></span>
                                <input type="hidden" :name="`baris[${i}][baris_id]`" :value="b.id">
                            </td>
                            <td class="angka text-right" x-text="qtyTeks(b.terjual) + ' ' + b.satuan"></td>
                            <td class="angka text-right" x-text="qtyTeks(b.sisa) + ' ' + b.satuan"></td>
                            <td class="kolom-uang" x-text="rp(b.harga)"></td>
                            <td>
                                <input type="number" step="0.0001" min="0" :max="b.sisa"
                                       :name="`baris[${i}][qty]`" x-model.number="b.qty"
                                       :disabled="b.sisa <= 0"
                                       class="kolom angka text-right" placeholder="0">
                            </td>
                            <td class="kolom-uang pt-4 font-medium" x-text="rp(nilaiBaris(b))"></td>
                        </tr>
                    </template>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5" class="px-3 py-1.5 text-right">Nilai barang yang kembali</td>
                        <td class="kolom-uang px-3 py-1.5" x-text="rp(kotor())"></td>
                    </tr>
                    <tr x-show="diskonTeralokasi() > 0" class="text-slate-600">
                        <td colspan="5" class="px-3 py-1.5 text-right">
                            Bagian diskon faktur yang ikut batal
                        </td>
                        <td class="kolom-uang px-3 py-1.5" x-text="'(' + rp(diskonTeralokasi()) + ')'"></td>
                    </tr>
                    @if ($tarifPpn > 0)
                        <tr class="text-slate-600">
                            <td colspan="5" class="px-3 py-1.5 text-right">PPN yang ikut dikembalikan</td>
                            <td class="kolom-uang px-3 py-1.5" x-text="rp(ppn())"></td>
                        </tr>
                    @endif
                    <tr class="border-t-2 border-slate-300 text-base font-semibold">
                        <td colspan="5" class="px-3 py-2 text-right">NILAI RETUR</td>
                        <td class="kolom-uang px-3 py-2" x-text="rp(total())"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="flex gap-2">
        <button class="tombol-utama" x-bind:disabled="kotor() <= 0">Simpan retur</button>
        <a href="{{ route($jual ? 'penjualan.show' : 'pembelian.show', $dokumen) }}" class="tombol-biasa">Batal</a>
    </div>
</form>

<script>
    /*
     * Penghitung retur di sisi peramban. Angkanya hanya untuk dilihat sebelum
     * disimpan; yang membukukan tetap server, dengan rumus yang sama.
     */
    function returForm(baris, tarifPpn, diskonFaktur, subtotalFaktur) {
        return {
            tarifPpn,
            diskonFaktur,
            subtotalFaktur,
            cara: @js($bolehPotong ? 'potong_tagihan' : 'uang_kembali'),
            baris: baris.map(b => ({ ...b, qty: null, dariNota: false })),

            /*
             * Jumlah dari foto nota retur (resources/js/ocr/nota.js). Hanya baris
             * yang cocok dan masih kosong; tidak pernah melebihi sisa yang bisa diretur.
             */
            isiDariNota({ baris }) {
                for (const n of baris || []) {
                    const b = this.baris.find(x => String(x.id) === String(n.barang_id));
                    if (!b || b.sisa <= 0 || Number(b.qty) > 0) continue;
                    b.qty = Math.min(Number(n.qty) || 1, b.sisa);
                    b.dariNota = true;
                }
            },

            nilaiBaris(b) {
                return (Number(b.qty) || 0) * b.harga;
            },

            kotor() {
                return this.baris.reduce((j, b) => j + this.nilaiBaris(b), 0);
            },

            /*
             * Diskon faktur diberikan atas seluruh belanjaan. Kalau separuh
             * barangnya kembali, separuh diskonnya pun ikut batal — kalau tidak,
             * yang dikembalikan lebih banyak daripada yang dahulu dibayarkan.
             */
            diskonTeralokasi() {
                if (this.subtotalFaktur <= 0 || this.diskonFaktur <= 0) return 0;

                return Math.round(this.diskonFaktur * (this.kotor() / this.subtotalFaktur) * 100) / 100;
            },

            dpp() {
                return this.kotor() - this.diskonTeralokasi();
            },

            ppn() {
                return Math.round(this.dpp() * this.tarifPpn) / 100;
            },

            total() {
                return this.dpp() + this.ppn();
            },

            qtyTeks(n) {
                return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(n || 0);
            },

            rp(n) {
                return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                    .format(Math.round((n + Number.EPSILON) * 100) / 100);
            },
        };
    }
</script>

@endif

@endsection
