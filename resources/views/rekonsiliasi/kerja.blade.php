@extends('layouts.app')
@section('judul', 'Rekonsiliasi '.$rekonsiliasi->akunKas?->nama)
@section('subjudul', 'Per '.tanggal($rekonsiliasi->tanggal))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

@php
    $draf = $rekonsiliasi->draf();

    /*
     * Mutasi dikirim ke peramban supaya selisihnya berubah seketika saat
     * dicentang. Angka yang mengikuti centang jauh lebih menolong daripada
     * angka yang baru muncul sesudah halaman dimuat ulang: pemakainya sedang
     * mencari mana yang membuat selisih, dan mencarinya dengan mencoba.
     */
    $mutasiJson = $mutasi->map(fn ($b) => [
        'id' => $b->id,
        'debit' => (float) $b->debit,
        'kredit' => (float) $b->kredit,
        'dicentang' => $b->rekonsiliasi_id !== null,
    ])->values();
@endphp

<x-kepala-laporan judul="REKONSILIASI BANK"
                  :periode="$rekonsiliasi->akunKas?->label().' — per '.tanggal($rekonsiliasi->tanggal)" />

<form method="POST" action="{{ route('rekonsiliasi.simpan', $rekonsiliasi) }}"
      x-data="rekonsiliasi(@js($mutasiJson), {{ $ringkas['saldo_buku'] }}, {{ (float) $rekonsiliasi->saldo_koran }})"
      class="space-y-4">
    @csrf @method('PUT')

    @unless ($draf)
        <div class="rounded-lg border border-kas-200 bg-kas-50 px-4 py-3 text-sm text-kas-900">
            <strong>Rekonsiliasi ini sudah selesai.</strong>
            Saldo pembukuan terbukti cocok dengan rekening koran pada
            {{ tanggal($rekonsiliasi->tanggal) }}, sebesar Rp {{ rupiah($rekonsiliasi->saldo_koran) }}.
            Baris jurnal yang tercentang di bawah terkunci dan tidak bisa dibatalkan sebelum rekonsiliasi
            ini dibuka kembali.
        </div>
    @endunless

    {{-- ------------------------------------------------------ Kertas kerja --}}
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="kartu p-5 lg:col-span-2">
            <h2 class="font-medium">Kertas kerja</h2>

            <dl class="mt-3 space-y-1.5 text-sm">
                <div class="flex justify-between">
                    <dt>Saldo menurut buku besar</dt>
                    <dd class="kolom-uang font-medium">{{ akuntansi($ringkas['saldo_buku']) }}</dd>
                </div>
                <div class="flex justify-between text-slate-600">
                    <dt>Dikurangi setoran yang belum masuk bank</dt>
                    <dd class="kolom-uang" x-text="'(' + rp(setoran()) + ')'"></dd>
                </div>
                <div class="flex justify-between text-slate-600">
                    <dt>Ditambah pembayaran yang belum dipotong bank</dt>
                    <dd class="kolom-uang" x-text="rp(pembayaran())"></dd>
                </div>
                <div class="flex justify-between border-t border-slate-200 pt-1.5 font-medium">
                    <dt>Saldo yang seharusnya tertulis di koran</dt>
                    <dd class="kolom-uang" x-text="rp(seharusnya())"></dd>
                </div>

                <div class="flex items-center justify-between gap-3 pt-2">
                    <dt>Saldo menurut rekening koran</dt>
                    <dd>
                        <input type="number" step="0.01" name="saldo_koran"
                               x-model.number="saldoKoran" @disabled(! $draf)
                               class="kolom angka w-48 text-right">
                    </dd>
                </div>

                <div class="flex justify-between border-t-2 border-slate-300 pt-2 text-base font-semibold"
                     :class="cocok() ? 'text-kas-700' : 'text-red-700'">
                    <dt x-text="cocok() ? 'COCOK' : 'SELISIH'"></dt>
                    <dd class="kolom-uang" x-text="rp(selisih())"></dd>
                </div>
            </dl>

            <div x-show="! cocok()" x-cloak
                 class="tanpa-cetak mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                Selisih ini hampir selalu berarti ada mutasi bank yang belum dicatat — biaya administrasi,
                bunga, atau pajak bunga. Catat dahulu lewat
                <a href="{{ route('kas.form', 'keluar') }}" class="underline">Kas &amp; Bank</a>,
                lalu kembali ke sini dan centang mutasinya.
            </div>
        </div>

        <div class="kartu space-y-3 p-5">
            <h2 class="font-medium">Catatan</h2>
            <textarea name="catatan" rows="4" maxlength="500" class="kolom" @disabled(! $draf)
                      placeholder="Mis. koran BRI bulan Agustus, lembar 1 dari 2">{{ old('catatan', $rekonsiliasi->catatan) }}</textarea>

            <dl class="space-y-1 border-t border-slate-100 pt-3 text-xs text-slate-500">
                <div class="flex justify-between">
                    <dt>Mutasi dicentang</dt>
                    <dd class="angka" x-text="jumlahDicentang() + ' dari ' + mutasi.length"></dd>
                </div>
                @if ($rekonsiliasi->diselesaikan_at)
                    <div class="flex justify-between">
                        <dt>Diselesaikan</dt>
                        <dd>{{ tanggal($rekonsiliasi->diselesaikan_at, true) }}</dd>
                    </div>
                @endif
            </dl>

            @if ($draf)
                <button name="selesaikan" value="1"
                        class="tombol-hijau w-full"
                        x-bind:disabled="! cocok()">
                    Nyatakan selesai
                </button>
                <p class="text-xs text-slate-500" x-show="! cocok()" x-cloak>
                    Baru bisa diselesaikan setelah selisihnya nol.
                </p>
            @endif
        </div>
    </div>

    {{-- ------------------------------------------------------------ Mutasi --}}
    <div class="kartu overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
            <div>
                <h2 class="font-medium">Mutasi yang perlu dicocokkan</h2>
                <p class="text-xs text-slate-500">
                    Centang yang muncul di rekening koran. Yang tidak dicentang dianggap belum sampai ke bank.
                </p>
            </div>
            @if ($draf)
                <div class="tanpa-cetak flex gap-2">
                    <button type="button" @click="centangSemua(true)" class="tombol-biasa text-xs">Centang semua</button>
                    <button type="button" @click="centangSemua(false)" class="tombol-biasa text-xs">Kosongkan</button>
                </div>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="tabel">
                <thead>
                    <tr>
                        <th class="w-16 text-center">Cocok</th>
                        <th>Tanggal</th>
                        <th>Nomor</th>
                        <th>Keterangan</th>
                        <th class="text-right">Masuk</th>
                        <th class="text-right">Keluar</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($mutasi as $b)
                        <tr x-bind:class="dicentang({{ $b->id }}) ? 'bg-kas-50/60' : ''">
                            <td class="text-center">
                                <input type="checkbox" name="baris[]" value="{{ $b->id }}"
                                       x-model.number="tercentang"
                                       @disabled(! $draf)
                                       class="rounded border-slate-300 text-kas-600 focus:ring-kas-500">
                            </td>
                            <td class="whitespace-nowrap">{{ tanggal($b->jurnal_tanggal, true) }}</td>
                            <td class="whitespace-nowrap">
                                <a href="{{ route('jurnal.show', $b->jurnal_id) }}"
                                   class="font-medium text-rapi-700 hover:underline">{{ $b->jurnal_nomor }}</a>
                            </td>
                            <td>{{ $b->keterangan ?: $b->jurnal_keterangan }}</td>
                            <td class="kolom-uang text-kas-700">
                                {{ (float) $b->debit != 0.0 ? rupiah($b->debit) : '' }}
                            </td>
                            <td class="kolom-uang text-red-700">
                                {{ (float) $b->kredit != 0.0 ? rupiah($b->kredit) : '' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-kosong pesan="Tidak ada mutasi yang perlu dicocokkan sampai tanggal itu."
                                          petunjuk="Semua mutasi sebelumnya sudah tuntas pada rekonsiliasi terdahulu." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($draf)
        <div class="tanpa-cetak flex flex-wrap gap-2">
            <button class="tombol-utama">Simpan pencocokan</button>
            <a href="{{ route('rekonsiliasi.index') }}" class="tombol-biasa">Kembali</a>
        </div>
    @endif
</form>

{{-- ---------------------------------------------------------------- Aksi --}}
<div class="tanpa-cetak mt-4 flex flex-wrap gap-2">
    @if ($draf)
        <form method="POST" action="{{ route('rekonsiliasi.hapus', $rekonsiliasi) }}"
              onsubmit="return confirm('Hapus rekonsiliasi draf ini? Seluruh centangnya ikut dilepas.')">
            @csrf @method('DELETE')
            <button class="tombol-bahaya">Hapus draf</button>
        </form>
    @else
        <form method="POST" action="{{ route('rekonsiliasi.buka', $rekonsiliasi) }}"
              class="kartu flex flex-wrap items-end gap-2 p-4"
              onsubmit="return confirm('Buka kembali rekonsiliasi ini? Bukti bahwa saldonya pernah cocok dengan bank ikut hilang.')">
            @csrf
            <div>
                <label class="label" for="alasan">Buka kembali — alasan</label>
                <input id="alasan" name="alasan" class="kolom w-80" required maxlength="200"
                       placeholder="Mis. ada mutasi bulan itu yang baru ketahuan">
            </div>
            <button class="tombol-bahaya">Buka kembali</button>
        </form>
    @endif
</div>

<script>
    /*
     * Penghitung selisih di sisi peramban.
     *
     * Rumusnya sama persis dengan RekonsiliasiService: saldo buku dikurangi
     * mutasi yang belum sampai ke bank. Yang menentukan tetap server — di sini
     * hanya supaya angkanya bergerak seiring centangnya.
     */
    function rekonsiliasi(mutasi, saldoBuku, saldoKoranAwal) {
        return {
            mutasi,
            saldoBuku,
            saldoKoran: saldoKoranAwal,
            tercentang: mutasi.filter(m => m.dicentang).map(m => m.id),

            dicentang(id) {
                return this.tercentang.includes(id);
            },

            centangSemua(nyala) {
                this.tercentang = nyala ? this.mutasi.map(m => m.id) : [];
            },

            jumlahDicentang() {
                return this.tercentang.length;
            },

            belum() {
                return this.mutasi.filter(m => ! this.tercentang.includes(m.id));
            },

            /** Uang masuk yang sudah dicatat tetapi belum sampai ke bank. */
            setoran() {
                return this.bulat(this.belum().reduce((j, m) => j + m.debit, 0));
            },

            /** Uang keluar yang sudah dicatat tetapi belum dipotong bank. */
            pembayaran() {
                return this.bulat(this.belum().reduce((j, m) => j + m.kredit, 0));
            },

            seharusnya() {
                return this.bulat(this.saldoBuku - (this.setoran() - this.pembayaran()));
            },

            selisih() {
                return this.bulat(this.seharusnya() - (Number(this.saldoKoran) || 0));
            },

            cocok() {
                return Math.abs(this.selisih()) < 0.005;
            },

            bulat(n) {
                return Math.round((n + Number.EPSILON) * 100) / 100;
            },

            rp(n) {
                const v = Math.abs(n);
                const teks = new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: 2, maximumFractionDigits: 2,
                }).format(v);

                return n < 0 ? '(' + teks + ')' : teks;
            },
        };
    }
</script>

@endsection
