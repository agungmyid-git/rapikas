@extends('layouts.tamu')
@section('judul', 'Ketentuan Layanan')
@section('lebar', 'max-w-3xl')

@section('isi')
<article class="dokumen-legal">
    <h1>Ketentuan Layanan RapiKas</h1>
    <p class="kecil">Berlaku sejak 19 Desember 2026</p>

    <h2>1. Layanan</h2>
    <p>
        RapiKas adalah <strong>alat bantu pencatatan</strong>. RapiKas menyusun jurnal dan laporan
        keuangan dari transaksi yang Anda masukkan, tetapi tidak memeriksa kebenaran transaksi itu dan
        bukan pengganti akuntan, konsultan pajak, atau nasihat profesional.
    </p>

    <h2>2. Tanggung jawab Anda</h2>
    <ul>
        <li>Kebenaran dan kelengkapan data yang dimasukkan, serta keputusan dan pelaporan pajak yang
            diambil berdasarkan laporan RapiKas.</li>
        <li>Menjaga kerahasiaan kata sandi, dan hanya memberi akses kepada orang yang Anda percayai,
            dengan peran sesuai kebutuhannya.</li>
        <li>Memperoleh data pribadi pelanggan, pemasok, dan karyawan yang Anda catat secara sah — dalam
            hal ini usaha Anda adalah pengendali data (lihat <a href="{{ route('privasi') }}">Kebijakan
            Privasi</a>).</li>
        <li>Menyimpan dengan aman setiap salinan data yang Anda unduh. Berkas unduhan tidak terenkripsi
            dan berada di luar kendali RapiKas.</li>
        <li>Tidak memakai RapiKas untuk kegiatan yang melanggar hukum.</li>
    </ul>

    <h2>3. Tanggung jawab kami</h2>
    <ul>
        <li>Menjaga data sesuai <a href="{{ route('privasi') }}">Kebijakan Privasi</a>, membuat cadangan
            terenkripsi setiap hari, dan memberi tahu dalam 3 × 24 jam bila terjadi kegagalan pelindungan
            data.</li>
        <li>Memastikan Anda selalu bisa mengambil seluruh data Anda.</li>
    </ul>

    <h2>4. Batasan</h2>
    <p>
        Layanan disediakan sebagaimana adanya. Kami berupaya agar RapiKas selalu tersedia dan benar,
        tetapi tidak menjamin bebas gangguan atau galat. Sejauh diizinkan hukum, kami tidak bertanggung
        jawab atas kerugian tidak langsung — termasuk sanksi pajak atau keputusan usaha — yang timbul dari
        pemakaian laporan RapiKas. Simpan salinan data Anda secara berkala lewat menu
        <em>Unduh Semua Data</em>.
    </p>

    <h2>5. Penghentian</h2>
    <p>
        Anda boleh berhenti kapan saja dan meminta data dihapus. Kami dapat menangguhkan akun yang dipakai
        untuk kegiatan melanggar hukum atau yang membahayakan keamanan pengguna lain, dengan pemberitahuan
        bila memungkinkan, dan tetap memberi kesempatan mengunduh data.
    </p>

    <h2>6. Perubahan</h2>
    <p>
        Ketentuan ini dapat diperbarui. Perubahan penting diumumkan di halaman ini dengan tanggal berlaku
        yang baru. Hukum yang berlaku adalah hukum Republik Indonesia.
    </p>

    <h2>7. Kontak</h2>
    <p>
        <a href="mailto:rapikas@agung.my.id">rapikas@agung.my.id</a>
    </p>
</article>
@endsection
