@extends('layouts.app')
@section('judul', 'Unduh Semua Data')
@section('subjudul', 'Data pembukuan milik Anda — ambil kapan saja')

@section('isi')
    <div class="max-w-2xl space-y-4">
        <div class="kartu space-y-3 p-5 text-sm text-slate-700">
            <p>
                Seluruh isi pembukuan <strong>{{ $usahaAktif->nama }}</strong> dikemas menjadi satu berkas ZIP:
            </p>
            <ul class="list-disc space-y-1 pl-5">
                <li>satu berkas <strong>CSV</strong> per tabel (akun, jurnal, penjualan, pembelian, kas, stok, aset,
                    kontak, dan lainnya) — bisa langsung dibuka di Excel atau Google Sheets;</li>
                <li>profil usaha;</li>
                <li>seluruh <strong>lampiran</strong> (foto nota, faktur, rekening koran);</li>
                <li><strong>BACA-SAYA.txt</strong> yang menjelaskan isinya.</li>
            </ul>
            <p>
                Gunakan untuk menyimpan salinan sendiri (misalnya di Google Drive Anda), mengolah data di luar
                RapiKas, menyerahkannya ke akuntan, atau memindahkan pembukuan.
            </p>
        </div>

        <div class="kartu space-y-3 border-amber-300 bg-amber-50 p-5 text-sm text-amber-900">
            <p class="font-medium">Berkas ZIP ini tidak terenkripsi.</p>
            <p>
                Di dalamnya ada nomor rekening, NPWP, nama dan kontak pelanggan serta pemasok, dan foto bukti
                transaksi. Begitu diunduh, keamanannya menjadi tanggung jawab Anda: simpan di tempat yang hanya
                Anda yang bisa membuka, dan jangan kirim lewat grup percakapan.
            </p>
        </div>

        <form method="POST" action="{{ route('unduh-data.unduh') }}">
            @csrf
            <button class="tombol-utama">
                <x-ikon nama="unduh" class="h-4 w-4" />
                Unduh semua data (ZIP)
            </button>
            <p class="mt-2 text-xs text-slate-500">
                Hanya pemilik usaha yang bisa mengunduh. Setiap unduhan tercatat di Jejak Aktivitas.
            </p>
        </form>
    </div>
@endsection
