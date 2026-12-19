@extends('layouts.app')
@section('judul', $jurnal ? 'Ubah '.$jurnal->nomor : 'Jurnal manual')
@section('subjudul', 'Debit harus sama dengan kredit sebelum bisa diposting')

@section('isi')

@php
    $barisAwal = old('baris', $jurnal
        ? $jurnal->baris->map(fn ($b) => [
            'akun_id' => $b->akun_id,
            'kontak_id' => $b->kontak_id,
            'debit' => (float) $b->debit,
            'kredit' => (float) $b->kredit,
            'keterangan' => $b->keterangan,
        ])->all()
        : [
            ['akun_id' => '', 'kontak_id' => '', 'debit' => 0, 'kredit' => 0, 'keterangan' => ''],
            ['akun_id' => '', 'kontak_id' => '', 'debit' => 0, 'kredit' => 0, 'keterangan' => ''],
        ]);
@endphp

<form method="POST" action="{{ $jurnal ? route('jurnal.perbarui', $jurnal) : route('jurnal.simpan') }}"
      enctype="multipart/form-data"
      x-data="jurnalManual(@js($barisAwal))"
      @nota-jumlah.window="jumlahDariNota($event.detail.total)"
      class="space-y-4">
    @csrf
    @if ($jurnal) @method('PUT') @endif

    <x-foto-nota :judul="$jurnal ? 'Lampirkan foto bukti' : 'Isi dari foto nota'"
                 keterangan="Foto nota, kuitansi, atau bukti lain. Tanggal, nomor, dan jumlahnya dicoba dibaca otomatis — akun debit dan kreditnya tetap kamu pilih sendiri. Fotonya ikut tersimpan sebagai bukti jurnal."
                 :opsi="['mode' => 'jurnal']" />

    <div class="kartu grid gap-4 p-5 sm:grid-cols-4">
        <div>
            <label class="label" for="tanggal">Tanggal</label>
            <input id="tanggal" type="date" name="tanggal" class="kolom" required
                   value="{{ old('tanggal', $jurnal?->tanggal?->toDateString() ?? now()->toDateString()) }}">
        </div>
        <div>
            <label class="label" for="jenis">Jenis</label>
            <select id="jenis" name="jenis" class="kolom">
                <option value="umum" @selected(old('jenis', $jurnal?->jenis ?? 'umum') === 'umum')>Jurnal Umum</option>
                <option value="penyesuaian" @selected(old('jenis', $jurnal?->jenis) === 'penyesuaian')>Penyesuaian</option>
            </select>
        </div>
        <div>
            <label class="label" for="referensi">Referensi</label>
            <input id="referensi" name="referensi" class="kolom" maxlength="60" value="{{ old('referensi', $jurnal?->referensi) }}">
        </div>
        <div>
            <label class="label" for="keterangan">Keterangan</label>
            <input id="keterangan" name="keterangan" class="kolom" required maxlength="200"
                   value="{{ old('keterangan', $jurnal?->keterangan) }}"
                   placeholder="Mis. Pemakaian perlengkapan bulan Agustus">
        </div>
    </div>

    <div class="kartu overflow-hidden">
        <div class="border-b border-slate-100 px-4 py-3 font-medium">Baris jurnal</div>

        <div class="overflow-x-auto">
            <table class="tabel">
                <thead>
                    <tr>
                        <th class="w-80">Akun</th>
                        <th>Keterangan baris</th>
                        <th class="w-40 text-right">Debit</th>
                        <th class="w-40 text-right">Kredit</th>
                        <th class="w-10"></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(b, i) in baris" :key="i">
                        <tr :class="b.dariNota ? 'bg-amber-50' : ''" @input="b.dariNota = false" @change="b.dariNota = false">
                            <td>
                                <select :name="`baris[${i}][akun_id]`" x-model="b.akun_id" class="kolom">
                                    <option value="">— pilih akun —</option>
                                    @foreach ($akun as $a)
                                        <option value="{{ $a->id }}">{{ $a->kode }} — {{ $a->nama }}</option>
                                    @endforeach
                                </select>
                                <select :name="`baris[${i}][kontak_id]`" x-model="b.kontak_id" class="kolom mt-1">
                                    <option value="">— tanpa lawan transaksi —</option>
                                    @foreach ($kontak as $k)
                                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <input :name="`baris[${i}][keterangan]`" x-model="b.keterangan" class="kolom" maxlength="200">
                            </td>
                            <td>
                                <input type="number" step="0.01" min="0" :name="`baris[${i}][debit]`"
                                       x-model.number="b.debit" @input="b.kredit = 0"
                                       class="kolom angka text-right">
                            </td>
                            <td>
                                <input type="number" step="0.01" min="0" :name="`baris[${i}][kredit]`"
                                       x-model.number="b.kredit" @input="b.debit = 0"
                                       class="kolom angka text-right">
                            </td>
                            <td class="pt-3">
                                <button type="button" @click="hapusBaris(i)" x-show="baris.length > 2"
                                        class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                        aria-label="Hapus baris">&times;</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-slate-300 font-semibold">
                        <td colspan="2" class="px-3 py-2">JUMLAH</td>
                        <td class="kolom-uang px-3 py-2" x-text="rp(totalDebit())"></td>
                        <td class="kolom-uang px-3 py-2" x-text="rp(totalKredit())"></td>
                        <td></td>
                    </tr>
                    <tr :class="seimbang() ? 'text-kas-700' : 'text-red-700'">
                        <td colspan="2" class="px-3 pb-2 text-sm"
                            x-text="seimbang() ? 'Seimbang — siap diposting' : 'Belum seimbang'"></td>
                        <td colspan="2" class="kolom-uang px-3 pb-2 text-sm"
                            x-show="! seimbang()"
                            x-text="'selisih ' + rp(Math.abs(totalDebit() - totalKredit()))"></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="border-t border-slate-100 p-3">
            <button type="button" @click="tambahBaris()" class="tombol-biasa text-xs">
                <x-ikon nama="tambah" class="h-4 w-4" /> Tambah baris
            </button>
        </div>
    </div>

    <label class="flex items-start gap-2 rounded-lg bg-slate-50 p-3 text-sm">
        <input type="checkbox" name="draf" value="1" class="mt-0.5 rounded border-slate-300 text-rapi-700 focus:ring-rapi-600"
               @checked(old('draf'))>
        <span>
            <span class="font-medium">Simpan sebagai draf</span>
            <span class="block text-xs text-slate-500">Draf boleh belum seimbang; yang diposting tidak boleh.</span>
        </span>
    </label>

    <div class="flex gap-2">
        <button class="tombol-utama">Simpan jurnal</button>
        <a href="{{ route('jurnal.index') }}" class="tombol-biasa">Batal</a>
    </div>
</form>

<script>
    /*
     * Penjumlah jurnal di sisi peramban. Ia hanya memberi tahu kasir apakah
     * jurnalnya sudah seimbang sebelum dikirim; keseimbangan yang sebenarnya
     * tetap ditegakkan JurnalService di server.
     */
    function jurnalManual(barisAwal) {
        return {
            baris: barisAwal.map(b => ({
                akun_id: b.akun_id ?? '',
                kontak_id: b.kontak_id ?? '',
                debit: Number(b.debit ?? 0),
                kredit: Number(b.kredit ?? 0),
                keterangan: b.keterangan ?? '',
                dariNota: false,
            })),

            tambahBaris() {
                this.baris.push({ akun_id: '', kontak_id: '', debit: 0, kredit: 0, keterangan: '' });
            },

            /** Total dari foto nota (lihat resources/js/ocr/nota.js): debit baris 1, kredit baris 2. */
            jumlahDariNota(total) {
                total = Number(total) || 0;
                if (!total) return;
                while (this.baris.length < 2) this.tambahBaris();
                Object.assign(this.baris[0], { debit: total, kredit: 0, dariNota: true });
                Object.assign(this.baris[1], { debit: 0, kredit: total, dariNota: true });
            },

            hapusBaris(i) {
                this.baris.splice(i, 1);
            },

            totalDebit() {
                return this.baris.reduce((j, b) => j + (Number(b.debit) || 0), 0);
            },

            totalKredit() {
                return this.baris.reduce((j, b) => j + (Number(b.kredit) || 0), 0);
            },

            seimbang() {
                const d = this.totalDebit();
                return d > 0 && Math.abs(d - this.totalKredit()) < 0.005;
            },

            rp(n) {
                return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);
            },
        };
    }
</script>

@endsection
