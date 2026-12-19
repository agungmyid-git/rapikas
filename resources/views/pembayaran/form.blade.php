@extends('layouts.app')
@section('judul', $arah === 'masuk' ? 'Terima pembayaran' : 'Bayar pemasok')
@section('subjudul', $arah === 'masuk'
    ? 'Pelunasan faktur penjualan dari pelanggan'
    : 'Pelunasan tagihan pembelian kepada pemasok')

@section('isi')

@php
    $fakturJson = $faktur->map(fn ($f) => [
        'id' => $f->id,
        'nomor' => $f->nomor,
        'tanggal' => tanggal($f->tanggal, true),
        'jatuh_tempo' => $f->jatuh_tempo ? tanggal($f->jatuh_tempo, true) : '—',
        'kontak' => $f->kontak?->nama ?? '—',
        'kontak_id' => $f->kontak_id,
        'sisa' => (float) $f->sisa(),
        'lewat' => $f->terlambat(),
    ])->values();
@endphp

<form method="POST" action="{{ route('pembayaran.simpan') }}" enctype="multipart/form-data"
      x-data="pelunasan(@js($fakturJson), @js($arah))"
      @nota-bayar.window="bagiDariNota($event.detail.total)"
      class="space-y-4">
    @csrf
    <input type="hidden" name="arah" value="{{ $arah }}">

    <x-foto-nota :keterangan="$arah === 'masuk'
                     ? 'Foto bukti transfer, kuitansi, atau slip setoran dari pelanggan. Tanggal, jumlah, nomor, dan pelanggannya dicoba dibaca otomatis; fotonya ikut tersimpan sebagai bukti.'
                     : 'Foto kuitansi pemasok atau bukti transfermu. Tanggal, jumlah, nomor, dan pemasoknya dicoba dibaca otomatis; fotonya ikut tersimpan sebagai bukti.'"
                 :opsi="[
                     'mode' => 'pembayaran',
                     'jenis' => $arah,
                     'kontak' => $kontak->map(fn ($k) => ['id' => $k->id, 'nama' => $k->nama])->values(),
                 ]" />

    <div class="kartu grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="label" for="tanggal">Tanggal</label>
            <input id="tanggal" type="date" name="tanggal" class="kolom" required value="{{ old('tanggal', now()->toDateString()) }}">
        </div>

        <div>
            <label class="label" for="kontak_id">{{ $arah === 'masuk' ? 'Pelanggan' : 'Pemasok' }}</label>
            <select id="kontak_id" name="kontak_id" class="kolom" x-model="kontakId">
                <option value="">— semua —</option>
                @foreach ($kontak as $k)
                    <option value="{{ $k->id }}" @selected($kontakId == $k->id)>{{ $k->nama }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-slate-500">Memilih pihak akan menyaring daftar faktur di bawah.</p>
        </div>

        <div>
            <label class="label" for="akun_kas_id">{{ $arah === 'masuk' ? 'Uang diterima di' : 'Dibayar dari' }}</label>
            <select id="akun_kas_id" name="akun_kas_id" class="kolom" required>
                @foreach ($daftarKas as $k)
                    <option value="{{ $k->id }}" @selected($k->utama)>{{ $k->label() }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="label" for="jumlah">Jumlah uang (Rp)</label>
            <input id="jumlah" type="number" step="0.01" min="0.01" name="jumlah" class="kolom angka" required
                   x-model.number="jumlah">
        </div>

        <div>
            <label class="label" for="metode">Cara pembayaran</label>
            <select id="metode" name="metode" class="kolom">
                @foreach (\App\Models\Pembayaran::METODE as $kunci => $label)
                    <option value="{{ $kunci }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="label" for="referensi">No. bukti transfer</label>
            <input id="referensi" name="referensi" class="kolom" maxlength="60">
        </div>

        <div class="sm:col-span-2">
            <label class="label" for="keterangan">Keterangan</label>
            <input id="keterangan" name="keterangan" class="kolom" maxlength="200">
        </div>
    </div>

    {{-- ------------------------------------------------------------ Alokasi --}}
    <div class="kartu overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
            <div>
                <h2 class="font-medium">Untuk faktur yang mana?</h2>
                <p class="text-xs text-slate-500">
                    Satu pembayaran boleh dibagi ke beberapa faktur. Bagian yang tidak dialokasikan
                    dibukukan sebagai uang muka.
                </p>
            </div>
            <button type="button" @click="isiOtomatis()" class="tombol-biasa text-xs">
                Isikan otomatis dari yang terlama
            </button>
        </div>

        @if ($faktur->isEmpty())
            <x-kosong :pesan="$arah === 'masuk'
                ? 'Tidak ada faktur penjualan yang masih menyisakan tagihan.'
                : 'Tidak ada tagihan pembelian yang belum lunas.'" />
        @else
            <div class="overflow-x-auto">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Tanggal</th>
                            <th>{{ $arah === 'masuk' ? 'Pelanggan' : 'Pemasok' }}</th>
                            <th>Jatuh tempo</th>
                            <th class="text-right">Sisa</th>
                            <th class="w-40 text-right">Dibayarkan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(f, i) in tampil()" :key="f.id">
                            <tr :class="f.lewat ? 'bg-red-50/50' : ''">
                                <td class="whitespace-nowrap font-medium" x-text="f.nomor"></td>
                                <td class="whitespace-nowrap" x-text="f.tanggal"></td>
                                <td x-text="f.kontak"></td>
                                <td class="whitespace-nowrap" :class="f.lewat ? 'text-red-700' : ''" x-text="f.jatuh_tempo"></td>
                                <td class="kolom-uang" x-text="rp(f.sisa)"></td>
                                <td>
                                    <input type="hidden"
                                           :name="`alokasi[${f.id}][{{ $arah === 'masuk' ? 'penjualan_id' : 'pembelian_id' }}]`"
                                           :value="f.id">
                                    <input type="number" step="0.01" min="0" :max="f.sisa"
                                           :name="`alokasi[${f.id}][jumlah]`"
                                           x-model.number="alokasi[f.id]"
                                           class="kolom angka text-right" placeholder="0">
                                </td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-300 font-semibold">
                            <td colspan="4" class="px-3 py-2">Jumlah dialokasikan</td>
                            <td class="kolom-uang px-3 py-2" x-text="rp(totalAlokasi())"></td>
                            <td class="kolom-uang px-3 py-2"
                                :class="sisaUang() < 0 ? 'text-red-700' : 'text-slate-500'"
                                x-text="sisaUang() < 0
                                    ? 'lebih ' + rp(-sisaUang())
                                    : (sisaUang() > 0 ? 'uang muka ' + rp(sisaUang()) : 'pas')"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>

    <div class="flex gap-2">
        <button class="tombol-utama" x-bind:disabled="sisaUang() < -0.004">Simpan pembayaran</button>
        <a href="{{ route('pembayaran.index') }}" class="tombol-biasa">Batal</a>
    </div>

    <p class="text-xs text-red-700" x-show="sisaUang() < -0.004" x-cloak>
        Jumlah yang dialokasikan ke faktur melebihi uang yang diterima.
    </p>
</form>

<script>
    function pelunasan(daftarFaktur, arah) {
        return {
            daftarFaktur,
            arah,
            kontakId: @js($kontakId ?? ''),
            jumlah: 0,
            alokasi: {},

            tampil() {
                return this.kontakId
                    ? this.daftarFaktur.filter(f => String(f.kontak_id) === String(this.kontakId))
                    : this.daftarFaktur;
            },

            /*
             * Mengisikan uang ke faktur terlama lebih dahulu. Itu kelaziman
             * penagihan: faktur yang paling tua yang paling perlu ditutup, dan
             * pelanggan pun biasanya bermaksud membayar tunggakannya dulu.
             */
            isiOtomatis() {
                let sisa = Number(this.jumlah) || 0;
                this.alokasi = {};

                for (const f of this.tampil()) {
                    if (sisa <= 0) break;
                    const bagian = Math.min(sisa, f.sisa);
                    this.alokasi[f.id] = Math.round(bagian * 100) / 100;
                    sisa = Math.round((sisa - bagian) * 100) / 100;
                }
            },

            /** Jumlah dari foto nota (resources/js/ocr/nota.js): dibagi ke faktur terlama bila belum dibagi. */
            bagiDariNota(total) {
                this.$nextTick(() => {
                    if (!(Number(this.jumlah) > 0)) this.jumlah = Number(total) || 0;
                    if (this.totalAlokasi() === 0) this.isiOtomatis();
                });
            },

            totalAlokasi() {
                return Object.values(this.alokasi).reduce((j, n) => j + (Number(n) || 0), 0);
            },

            sisaUang() {
                return Math.round(((Number(this.jumlah) || 0) - this.totalAlokasi()) * 100) / 100;
            },

            rp(n) {
                return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);
            },
        };
    }
</script>

@endsection
