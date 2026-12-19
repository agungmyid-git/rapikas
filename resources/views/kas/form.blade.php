@extends('layouts.app')

@php
    $judul = match ($jenis) {
        'masuk' => 'Catat uang masuk',
        'keluar' => 'Catat uang keluar',
        default => 'Pindahkan uang',
    };
@endphp

@section('judul', $transaksi ? 'Ubah '.$transaksi->nomor : $judul)

@section('isi')

    <form method="POST" enctype="multipart/form-data"
          action="{{ $transaksi ? route('kas.perbarui', $transaksi) : route('kas.simpan') }}"
          class="mx-auto max-w-2xl space-y-4">
        @csrf
        @if ($transaksi) @method('PUT') @endif
        <input type="hidden" name="jenis" value="{{ $jenis }}">

        @if ($jenis === 'transfer')
            <x-foto-nota :judul="$transaksi ? 'Lampirkan foto bukti' : 'Isi dari foto bukti'"
                         keterangan="Foto bukti transfer, slip setoran, atau struk tarik tunai. Jumlah, tanggal, dan nomornya dicoba dibaca otomatis — asal dan tujuannya tetap kamu pilih. Fotonya ikut tersimpan sebagai bukti."
                         :opsi="['jenis' => 'transfer']" />
        @else
            <x-foto-nota :judul="$transaksi ? 'Lampirkan foto nota' : 'Isi dari foto nota'" :opsi="[
                'jenis' => $jenis,
                'kontak' => $kontak->map(fn ($k) => ['id' => $k->id, 'nama' => $k->nama])->values(),
                'saranAkun' => (object) $saranAkun,
            ]" />
        @endif

        <div class="kartu space-y-4 p-5">

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="tanggal">Tanggal</label>
                    <input id="tanggal" type="date" name="tanggal" class="kolom" required
                           value="{{ old('tanggal', $transaksi?->tanggal?->toDateString() ?? now()->toDateString()) }}">
                </div>

                <div>
                    <label class="label" for="jumlah">Jumlah (Rp)</label>
                    <input id="jumlah" type="number" step="0.01" min="0.01" name="jumlah" class="kolom angka" required
                           value="{{ old('jumlah', $transaksi?->jumlah) }}" placeholder="0">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="akun_kas_id">
                        {{ $jenis === 'masuk' ? 'Uang diterima di' : ($jenis === 'keluar' ? 'Uang diambil dari' : 'Dipindahkan dari') }}
                    </label>
                    <select id="akun_kas_id" name="akun_kas_id" class="kolom" required>
                        @foreach ($daftarKas as $k)
                            <option value="{{ $k->id }}"
                                @selected(old('akun_kas_id', $transaksi?->akun_kas_id ?? $daftarKas->firstWhere('utama', true)?->id) == $k->id)>
                                {{ $k->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                @if ($jenis === 'transfer')
                    <div>
                        <label class="label" for="akun_kas_tujuan_id">Dipindahkan ke</label>
                        <select id="akun_kas_tujuan_id" name="akun_kas_tujuan_id" class="kolom" required>
                            <option value="">— pilih —</option>
                            @foreach ($daftarKas as $k)
                                <option value="{{ $k->id }}" @selected(old('akun_kas_tujuan_id', $transaksi?->akun_kas_tujuan_id) == $k->id)>
                                    {{ $k->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <div>
                        <label class="label" for="akun_lawan_id">
                            {{ $jenis === 'masuk' ? 'Uang ini dari apa?' : 'Uang ini untuk apa?' }}
                        </label>
                        <select id="akun_lawan_id" name="akun_lawan_id" class="kolom" required>
                            <option value="">— pilih —</option>
                            @foreach ($akunLawan as $a)
                                <option value="{{ $a->id }}" @selected(old('akun_lawan_id', $transaksi?->akun_lawan_id) == $a->id)>
                                    {{ $a->nama }}{{ $a->nama_awam ? ' — '.$a->nama_awam : '' }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">
                            @if ($jenis === 'masuk')
                                Untuk pelunasan piutang pelanggan, pakailah menu Pembayaran — bukan di sini,
                                supaya penjualannya tidak terhitung dua kali.
                            @else
                                Untuk melunasi tagihan pemasok, pakailah menu Pembayaran.
                            @endif
                        </p>
                    </div>
                @endif
            </div>

            <div>
                <label class="label" for="keterangan">Keterangan</label>
                <input id="keterangan" name="keterangan" class="kolom" required maxlength="200"
                       placeholder="{{ $jenis === 'keluar' ? 'Bayar listrik bulan Agustus' : 'Setoran modal pemilik' }}"
                       value="{{ old('keterangan', $transaksi?->keterangan) }}">
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="metode">Cara pembayaran</label>
                    <select id="metode" name="metode" class="kolom">
                        @foreach (\App\Models\Pembayaran::METODE as $kunci => $label)
                            <option value="{{ $kunci }}" @selected(old('metode', $transaksi?->metode ?? 'tunai') === $kunci)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="referensi">No. bukti <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                    <input id="referensi" name="referensi" class="kolom" maxlength="60" value="{{ old('referensi', $transaksi?->referensi) }}">
                </div>
                @if ($jenis !== 'transfer')
                    <div>
                        <label class="label" for="kontak_id">Pihak terkait <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                        <select id="kontak_id" name="kontak_id" class="kolom">
                            <option value="">—</option>
                            @foreach ($kontak as $k)
                                <option value="{{ $k->id }}" @selected(old('kontak_id', $transaksi?->kontak_id) == $k->id)>{{ $k->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>

            <label class="flex items-start gap-2 rounded-lg bg-slate-50 p-3 text-sm">
                <input type="checkbox" name="draf" value="1" class="mt-0.5 rounded border-slate-300 text-rapi-700 focus:ring-rapi-600"
                       @checked(old('draf'))>
                <span>
                    <span class="font-medium">Simpan sebagai draf</span>
                    <span class="block text-xs text-slate-500">
                        Draf belum masuk buku besar dan masih bisa diubah. Biarkan kosong bila transaksinya sudah pasti.
                    </span>
                </span>
            </label>
        </div>

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan</button>
            <a href="{{ route('kas.index') }}" class="tombol-biasa">Batal</a>
        </div>
    </form>

@endsection
