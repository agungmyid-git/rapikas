@extends('layouts.app')
@section('judul', 'Akun Bawaan')
@section('subjudul', 'Akun mana yang dipakai tiap modul saat membentuk jurnal')

@section('isi')

    <form method="POST" action="{{ route('pengaturan.akun.simpan') }}" class="mx-auto max-w-3xl space-y-4">
        @csrf @method('PUT')

        <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
            Modul penjualan, pembelian, kas, dan pajak tidak mencari akun berdasarkan kodenya, melainkan lewat
            penunjukan di halaman ini. Karena itu bagan akun boleh disusun ulang tanpa mematahkan penerbitan
            faktur — asalkan penunjukan di bawah ikut diperbarui.
        </div>

        @php
            $kelompokTampilan = [
                'Penjualan dan piutang' => ['akun_piutang', 'akun_penjualan', 'akun_retur_penjualan', 'akun_diskon_penjualan', 'akun_ongkos_kirim'],
                'Pembelian dan utang' => ['akun_utang', 'akun_persediaan', 'akun_hpp', 'akun_ongkos_angkut'],
                'Kas dan modal' => ['akun_kas', 'akun_modal', 'akun_prive', 'akun_saldo_laba', 'akun_ikhtisar'],
                'Pajak' => ['akun_ppn_masukan', 'akun_ppn_keluaran', 'akun_utang_pajak', 'akun_pph_final'],
                'Penyesuaian' => ['akun_selisih_stok', 'akun_beban_penyusutan'],
            ];
        @endphp

        @foreach ($kelompokTampilan as $judul => $kunci)
            <div class="kartu p-5">
                <h2 class="mb-4 font-medium">{{ $judul }}</h2>

                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($kunci as $k)
                        <div>
                            <label class="label" for="{{ $k }}">{{ \App\Models\Pengaturan::AKUN_BAWAAN[$k] }}</label>
                            <select id="{{ $k }}" name="{{ $k }}" class="kolom" required>
                                <option value="">— pilih akun —</option>
                                @foreach ($akun as $a)
                                    <option value="{{ $a->id }}" @selected(old($k, $nilai[$k] ?? null) == $a->id)>
                                        {{ $a->kode }} — {{ $a->nama }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan penunjukan</button>
            <a href="{{ route('akun.index') }}" class="tombol-biasa">Lihat bagan akun</a>
        </div>
    </form>

@endsection
