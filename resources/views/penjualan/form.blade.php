@extends('layouts.app')
@section('judul', $dokumen ? 'Ubah '.$dokumen->nomor : 'Faktur penjualan baru')

@section('isi')

@php
    // Daftar barang dikirim ke sisi peramban supaya memilih barang langsung
    // mengisi harga dan satuannya. Hanya kolom yang benar-benar dipakai.
    $barangJson = $barang->map(fn ($b) => [
        'id' => $b->id,
        'nama' => $b->nama,
        'kode' => $b->kode,
        'satuan' => $b->satuan,
        'harga' => (float) $b->harga_jual,
        'stok' => (float) $b->stok,
        'berstok' => $b->dicatatStoknya(),
    ])->values();

    $barisAwal = old('baris', $dokumen
        ? $dokumen->baris->map(fn ($b) => [
            'barang_id' => $b->barang_id,
            'akun_id' => $b->akun_id,
            'deskripsi' => $b->deskripsi,
            'qty' => (float) $b->qty,
            'harga' => (float) $b->harga,
            'diskon_persen' => (float) $b->diskon_persen,
        ])->all()
        : [['barang_id' => '', 'deskripsi' => '', 'qty' => 1, 'harga' => 0, 'diskon_persen' => 0]]);

    $ppnPersen = $usahaAktif->memungutPpn() ? (float) $usahaAktif->tarif_ppn : 0;
@endphp

<form method="POST" enctype="multipart/form-data"
      action="{{ $dokumen ? route('penjualan.perbarui', $dokumen) : route('penjualan.simpan') }}"
      x-data="faktur(@js($barangJson), @js($barisAwal), {{ $ppnPersen }})"
      @nota-baris.window="isiDariNota($event.detail)"
      @nota-akun.window="akunDariNota($event.detail.akun)"
      class="space-y-4">
    @csrf
    @if ($dokumen) @method('PUT') @endif

    <x-foto-nota :judul="$dokumen ? 'Lampirkan foto nota' : 'Isi dari foto nota'"
                 keterangan="Foto nota penjualan, pesanan, atau catatan tulisan pelanggan. Tanggal, nomor, pelanggan, dan baris barangnya dicoba dibaca otomatis; fotonya ikut tersimpan sebagai bukti."
                 :opsi="[
                     'mode' => 'penjualan',
                     'kontak' => $kontak->map(fn ($k) => ['id' => $k->id, 'nama' => $k->nama])->values(),
                     'barang' => $barang->map(fn ($b) => ['id' => $b->id, 'nama' => $b->nama, 'kode' => $b->kode])->values(),
                     'saranAkun' => (object) $saranAkun,
                 ]" />

    {{-- ------------------------------------------------------------ Kepala --}}
    <div class="kartu grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="label" for="tanggal">Tanggal</label>
            <input id="tanggal" type="date" name="tanggal" class="kolom" required
                   value="{{ old('tanggal', $dokumen?->tanggal?->toDateString() ?? now()->toDateString()) }}">
        </div>

        <div>
            <label class="label" for="cara_bayar">Cara bayar</label>
            <select id="cara_bayar" name="cara_bayar" class="kolom" x-model="caraBayar">
                <option value="tunai">Tunai — uang diterima sekarang</option>
                <option value="kredit">Kredit — dibayar belakangan</option>
            </select>
        </div>

        <div x-show="caraBayar === 'tunai'">
            <label class="label" for="akun_kas_id">Uang diterima di</label>
            <select id="akun_kas_id" name="akun_kas_id" class="kolom">
                @foreach ($daftarKas as $k)
                    <option value="{{ $k->id }}"
                        @selected(old('akun_kas_id', $dokumen?->akun_kas_id ?? $daftarKas->firstWhere('utama', true)?->id) == $k->id)>
                        {{ $k->label() }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="label" for="kontak_id">
                Pelanggan <span class="font-normal text-slate-400" x-show="caraBayar === 'tunai'">(boleh kosong)</span>
            </label>
            <select id="kontak_id" name="kontak_id" class="kolom">
                <option value="">— pembeli umum —</option>
                @foreach ($kontak as $k)
                    <option value="{{ $k->id }}" @selected(old('kontak_id', $dokumen?->kontak_id) == $k->id)>{{ $k->nama }}</option>
                @endforeach
            </select>
        </div>

        <div x-show="caraBayar === 'kredit'">
            <label class="label" for="jatuh_tempo">Jatuh tempo</label>
            <input id="jatuh_tempo" type="date" name="jatuh_tempo" class="kolom"
                   value="{{ old('jatuh_tempo', $dokumen?->jatuh_tempo?->toDateString()) }}">
        </div>

        <div>
            <label class="label" for="referensi">No. pesanan <span class="font-normal text-slate-400">(boleh kosong)</span></label>
            <input id="referensi" name="referensi" class="kolom" maxlength="60" value="{{ old('referensi', $dokumen?->referensi) }}">
        </div>

        <div class="sm:col-span-2">
            <label class="label" for="keterangan">Keterangan</label>
            <input id="keterangan" name="keterangan" class="kolom" maxlength="200"
                   value="{{ old('keterangan', $dokumen?->keterangan) }}">
        </div>
    </div>

    {{-- ------------------------------------------------------------- Baris --}}
    <div class="kartu overflow-hidden">
        <div class="border-b border-slate-100 px-4 py-3 font-medium">Barang dan jasa yang dijual</div>

        <div class="overflow-x-auto">
            <table class="tabel">
                <thead>
                    <tr>
                        <th class="w-64">Barang</th>
                        <th>Keterangan</th>
                        <th class="w-24 text-right">Jumlah</th>
                        <th class="w-32 text-right">Harga</th>
                        <th class="w-20 text-right">Disk %</th>
                        <th class="w-32 text-right">Nilai</th>
                        <th class="w-10"></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(b, i) in baris" :key="i">
                        <tr :class="b.dariNota ? 'bg-amber-50' : ''" @input="b.dariNota = false" @change="b.dariNota = false">
                            <td>
                                <select :name="`baris[${i}][barang_id]`" x-model="b.barang_id"
                                        @change="pilihBarang(i)" class="kolom">
                                    <option value="">— baris bebas —</option>
                                    <template x-for="g in daftarBarang" :key="g.id">
                                        <option :value="g.id" x-text="`${g.kode} — ${g.nama}`"></option>
                                    </template>
                                </select>
                                <template x-if="! b.barang_id">
                                    <select :name="`baris[${i}][akun_id]`" x-model="b.akun_id" class="kolom mt-1">
                                        <option value="">— akun pendapatan —</option>
                                        @foreach ($akunPendapatan as $a)
                                            <option value="{{ $a->id }}">{{ $a->kode }} — {{ $a->nama }}</option>
                                        @endforeach
                                    </select>
                                </template>
                                <p class="mt-0.5 text-xs text-slate-500" x-show="b.barang_id && stokBarang(i) !== null"
                                   x-text="`Stok tersedia: ${stokBarang(i)}`"></p>
                            </td>
                            <td>
                                <input :name="`baris[${i}][deskripsi]`" x-model="b.deskripsi" class="kolom" maxlength="200">
                            </td>
                            <td>
                                <input type="number" step="0.0001" min="0" :name="`baris[${i}][qty]`"
                                       x-model.number="b.qty" class="kolom angka text-right">
                            </td>
                            <td>
                                <input type="number" step="0.01" min="0" :name="`baris[${i}][harga]`"
                                       x-model.number="b.harga" class="kolom angka text-right">
                            </td>
                            <td>
                                <input type="number" step="0.01" min="0" max="100" :name="`baris[${i}][diskon_persen]`"
                                       x-model.number="b.diskon_persen" class="kolom angka text-right">
                            </td>
                            <td class="kolom-uang pt-4 font-medium" x-text="rp(nilaiBaris(b))"></td>
                            <td class="pt-3">
                                <button type="button" @click="hapusBaris(i)" x-show="baris.length > 1"
                                        class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                        aria-label="Hapus baris">&times;</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="border-t border-slate-100 p-3">
            <button type="button" @click="tambahBaris()" class="tombol-biasa text-xs">
                <x-ikon nama="tambah" class="h-4 w-4" /> Tambah baris
            </button>
        </div>
    </div>

    {{-- ------------------------------------------------------------ Jumlah --}}
    <div class="grid gap-4 lg:grid-cols-2">
        <div class="kartu space-y-3 p-5">
            <div>
                <label class="label" for="diskon">Diskon faktur (Rp)</label>
                <input id="diskon" type="number" step="0.01" min="0" name="diskon" class="kolom angka"
                       x-model.number="diskon" value="{{ old('diskon', $dokumen?->diskon ?? 0) }}">
            </div>
            <div>
                <label class="label" for="biaya_kirim">Ongkos kirim ditagihkan (Rp)</label>
                <input id="biaya_kirim" type="number" step="0.01" min="0" name="biaya_kirim" class="kolom angka"
                       x-model.number="biayaKirim" value="{{ old('biaya_kirim', $dokumen?->biaya_kirim ?? 0) }}">
            </div>
        </div>

        <div class="kartu p-5">
            <dl class="space-y-1.5 text-sm">
                <div class="flex justify-between">
                    <dt>Jumlah barang</dt>
                    <dd class="kolom-uang" x-text="rp(subtotal())"></dd>
                </div>
                <div class="flex justify-between text-slate-600">
                    <dt>Diskon faktur</dt>
                    <dd class="kolom-uang" x-text="'(' + rp(diskon || 0) + ')'"></dd>
                </div>
                <div class="flex justify-between border-t border-slate-100 pt-1.5">
                    <dt>Dasar pengenaan pajak</dt>
                    <dd class="kolom-uang" x-text="rp(dpp())"></dd>
                </div>
                @if ($ppnPersen > 0)
                    <div class="flex justify-between text-slate-600">
                        <dt>PPN {{ rtrim(rtrim(number_format($ppnPersen, 2, ',', '.'), '0'), ',') }}%</dt>
                        <dd class="kolom-uang" x-text="rp(ppn())"></dd>
                    </div>
                @endif
                <div class="flex justify-between text-slate-600">
                    <dt>Ongkos kirim</dt>
                    <dd class="kolom-uang" x-text="rp(biayaKirim || 0)"></dd>
                </div>
                <div class="flex justify-between border-t-2 border-slate-300 pt-2 text-base font-semibold">
                    <dt>TOTAL TAGIHAN</dt>
                    <dd class="kolom-uang" x-text="rp(total())"></dd>
                </div>
            </dl>

            @if ($ppnPersen == 0)
                <p class="mt-3 text-xs text-slate-500">
                    Usaha ini belum dikukuhkan sebagai PKP, sehingga PPN tidak dipungut.
                </p>
            @endif
        </div>
    </div>

    <label class="flex items-start gap-2 rounded-lg bg-slate-50 p-3 text-sm">
        <input type="checkbox" name="draf" value="1" class="mt-0.5 rounded border-slate-300 text-rapi-700 focus:ring-rapi-600"
               @checked(old('draf'))>
        <span>
            <span class="font-medium">Simpan sebagai draf</span>
            <span class="block text-xs text-slate-500">
                Draf belum mengurangi stok dan belum masuk buku besar.
            </span>
        </span>
    </label>

    <div class="flex gap-2">
        <button class="tombol-utama">Simpan faktur</button>
        <a href="{{ route('penjualan.index') }}" class="tombol-biasa">Batal</a>
    </div>
</form>

<script>
    /*
     * Penghitung faktur di sisi peramban.
     *
     * Angka yang ditampilkan di sini hanya untuk dilihat kasir sebelum
     * menyimpan; yang dipakai membukukan adalah hasil hitungan di server.
     * Keduanya sengaja tidak saling percaya — perhitungan di peramban bisa
     * diubah siapa saja lewat alat pengembang.
     */
    function faktur(daftarBarang, barisAwal, ppnPersen) {
        return {
            daftarBarang,
            ppnPersen,
            caraBayar: @js(old('cara_bayar', $dokumen?->cara_bayar ?? 'tunai')),
            diskon: Number(@js(old('diskon', $dokumen?->diskon ?? 0))),
            biayaKirim: Number(@js(old('biaya_kirim', $dokumen?->biaya_kirim ?? 0))),
            baris: barisAwal.map(b => ({
                barang_id: b.barang_id ?? '',
                akun_id: b.akun_id ?? '',
                deskripsi: b.deskripsi ?? '',
                qty: Number(b.qty ?? 1),
                harga: Number(b.harga ?? 0),
                diskon_persen: Number(b.diskon_persen ?? 0),
                dariNota: false,
            })),

            tambahBaris() {
                this.baris.push({ barang_id: '', akun_id: '', deskripsi: '', qty: 1, harga: 0, diskon_persen: 0 });
            },

            /** Masih seperti formulir kosong — belum ada yang diisi pengguna? */
            barisKosong(daftar = this.baris) {
                return daftar.every(b => !b.barang_id && !b.akun_id && !b.deskripsi && !(Number(b.harga) > 0));
            },

            /** Baris dari foto nota (lihat resources/js/ocr/nota.js). Tidak menimpa isian pengguna. */
            isiDariNota({ baris, total, keterangan }) {
                let baru = (baris || []).map(b => ({
                    barang_id: b.barang_id ? String(b.barang_id) : '',
                    akun_id: '',
                    deskripsi: b.deskripsi || '',
                    qty: Number(b.qty) || 1,
                    harga: Number(b.harga) || 0,
                    diskon_persen: 0,
                    dariNota: true,
                }));
                if (!baru.length && total) {
                    baru = [{ barang_id: '', akun_id: '', deskripsi: 'Penjualan',
                              qty: 1, harga: Number(total), diskon_persen: 0, dariNota: true }];
                }
                if (!baru.length) return;
                // Baris dari foto sebelumnya yang belum disentuh diganti, bukan ditumpuk.
                const tetap = this.baris.filter(b => !b.dariNota);
                this.baris = this.barisKosong(tetap) ? baru : tetap.concat(baru);
            },

            /** "Ingat pelanggan": akun pendapatan terakhir untuk baris bebas. */
            akunDariNota(akun) {
                this.baris.forEach(b => {
                    if (!b.barang_id && !b.akun_id) { b.akun_id = String(akun); b.dariNota = true; }
                });
            },

            hapusBaris(i) {
                this.baris.splice(i, 1);
            },

            pilihBarang(i) {
                const g = this.daftarBarang.find(x => String(x.id) === String(this.baris[i].barang_id));
                if (!g) return;
                this.baris[i].deskripsi = g.nama;
                this.baris[i].harga = g.harga;
            },

            stokBarang(i) {
                const g = this.daftarBarang.find(x => String(x.id) === String(this.baris[i].barang_id));
                return g && g.berstok ? g.stok : null;
            },

            nilaiBaris(b) {
                const kotor = (Number(b.qty) || 0) * (Number(b.harga) || 0);
                return kotor - kotor * (Number(b.diskon_persen) || 0) / 100;
            },

            subtotal() {
                return this.baris.reduce((j, b) => j + this.nilaiBaris(b), 0);
            },

            dpp() {
                return Math.max(0, this.subtotal() - (Number(this.diskon) || 0));
            },

            ppn() {
                return this.dpp() * this.ppnPersen / 100;
            },

            total() {
                return this.dpp() + this.ppn() + (Number(this.biayaKirim) || 0);
            },

            rp(n) {
                return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                    .format(Math.round((n + Number.EPSILON) * 100) / 100);
            },
        };
    }
</script>

@endsection
