@extends('layouts.tamu')
@section('judul', 'Kebijakan Privasi')
@section('lebar', 'max-w-3xl')

@section('isi')
<article class="dokumen-legal">
    <h1>Kebijakan Privasi RapiKas</h1>
    <p class="kecil">Berlaku sejak 19 Desember 2026</p>

    <p>
        RapiKas adalah aplikasi pencatatan keuangan (pembukuan SAK EMKM) untuk usaha mikro, kecil, dan
        menengah. Halaman ini menjelaskan data apa yang kami simpan, di mana, bagaimana kami menjaganya,
        dan apa hak Anda — mengacu pada Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data
        Pribadi (UU PDP).
    </p>

    <h2>1. Siapa bertanggung jawab atas apa</h2>
    <ul>
        <li><strong>Data akun Anda</strong> (nama, alamat surel, nomor telepon, kata sandi): RapiKas
            berperan sebagai <em>pengendali data</em>.</li>
        <li><strong>Data pembukuan usaha Anda</strong> — termasuk data pribadi pelanggan, pemasok, dan
            karyawan yang Anda masukkan: <strong>usaha Anda adalah pengendali data</strong>, dan RapiKas
            berperan sebagai <em>prosesor</em> yang menyimpan dan mengolahnya hanya untuk menjalankan
            fungsi pembukuan atas perintah Anda. Anda bertanggung jawab memastikan data pelanggan dan
            pemasok yang Anda catat diperoleh secara sah.</li>
    </ul>

    <h2>2. Data yang kami simpan</h2>
    <ul>
        <li>Akun: nama, alamat surel, nomor telepon (bila diisi), foto profil (bila diunggah), dan kata
            sandi yang disimpan dalam bentuk hash — kami tidak dapat melihat kata sandi Anda.</li>
        <li>Bila Anda menautkan akun Google untuk masuk: pengenal akun Google dan alamat surelnya saja.
            RapiKas tidak menyimpan token Google dan tidak dapat membaca Gmail, Drive, atau data Google
            lain lewat fitur ini. Tautan bisa diputus kapan saja dari halaman Profil.</li>
        <li>Pembukuan: profil usaha, akun, transaksi, faktur, pembayaran, stok, aset, pajak, kontak
            pelanggan/pemasok, nomor rekening, dan lampiran (foto nota, faktur, rekening koran).</li>
        <li>Jejak teknis: catatan aktivitas (siapa mengubah apa dan kapan, beserta alamat IP) dan cookie
            sesi untuk menjaga Anda tetap masuk. Tidak ada cookie iklan atau pelacak pihak ketiga.</li>
    </ul>

    <h2>3. Di mana data disimpan</h2>
    <ul>
        <li><strong>Server utama</strong> disewa dari Contabo GmbH dan berlokasi di <strong>Prancis
            (Uni Eropa)</strong>. Artinya data Anda ditransfer ke luar wilayah Indonesia, ke negara yang
            tunduk pada GDPR — aturan pelindungan data yang setara atau lebih ketat dari UU PDP. Dengan
            mendaftar, Anda menyetujui transfer ini.</li>
        <li><strong>Cadangan harian</strong> disimpan di Google Drive dalam keadaan
            <strong>terenkripsi</strong> (AES-256). Kunci pembukanya tidak disimpan di server maupun di
            Google, sehingga pihak yang membobol salah satunya tidak dapat membaca cadangan. Cadangan
            disimpan 90 hari lalu dihapus otomatis.</li>
        <li>Setiap usaha memiliki basis data dan folder lampiran sendiri yang terpisah dari usaha lain.</li>
        <li>Fitur <em>isi dari foto nota</em> membaca foto di perangkat (browser) Anda sendiri, tanpa AI dan
            tanpa mengirim foto ke layanan pihak ketiga. Foto baru dikirim ke RapiKas sebagai lampiran saat
            transaksi disimpan.</li>
        <li><strong>Salinan ke Google Drive Anda</strong> (pilihan, hanya bila pemilik usaha menyalakannya):
            RapiKas mengirim salinan data secara terjadwal ke Google Drive milik pemilik. RapiKas hanya
            mendapat izin atas berkas yang dibuatnya sendiri, tidak dapat melihat berkas lain di Drive Anda,
            dan izinnya bisa dicabut kapan saja. Salinan di Drive Anda tidak terenkripsi dan sepenuhnya
            dalam kendali Anda.</li>
    </ul>

    <h2>4. Cara kami menjaga data</h2>
    <ul>
        <li>Seluruh koneksi memakai HTTPS (terenkripsi).</li>
        <li>Basis data tidak dapat diakses langsung dari internet.</li>
        <li>Nomor rekening dan NPWP disimpan terenkripsi di dalam basis data.</li>
        <li>Lampiran (foto nota, faktur, rekening koran) disimpan terenkripsi di server.</li>
        <li>Akses dibatasi menurut peran (pemilik, admin, akuntan, kasir, pelihat) dan setiap perubahan
            tercatat di Jejak Aktivitas.</li>
        <li>Percobaan masuk yang berulang dibatasi untuk menahan penebakan kata sandi.</li>
        <li>Perangkat lunak diperbarui dan diperiksa kerentanannya secara berkala.</li>
    </ul>
    <p>
        Tidak ada sistem yang kebal sepenuhnya. Bila terjadi kegagalan pelindungan data yang menyangkut
        data Anda, kami memberi tahu pemilik usaha yang terdampak <strong>paling lambat 3 × 24 jam</strong>
        sejak diketahui, beserta data apa yang terdampak dan langkah yang sudah dan perlu diambil.
    </p>

    <h2>5. Yang tidak kami lakukan</h2>
    <ul>
        <li>Kami <strong>tidak menjual, menyewakan, atau membagikan</strong> data Anda kepada siapa pun
            untuk iklan atau kepentingan lain.</li>
        <li>Kami tidak membuka isi pembukuan Anda kecuali diminta Anda (misalnya untuk membantu memperbaiki
            masalah), diperlukan untuk pemulihan teknis, atau diwajibkan oleh hukum.</li>
        <li>Pihak lain yang menyentuh data hanya penyedia server (Contabo) dan penyimpanan cadangan
            terenkripsi (Google).</li>
    </ul>

    <h2>6. Hak Anda</h2>
    <ul>
        <li><strong>Mengambil seluruh data</strong> kapan saja lewat menu <em>Pengaturan › Unduh Semua
            Data</em> (pemilik usaha) — CSV untuk Excel beserta seluruh lampiran.</li>
        <li><strong>Memperbaiki</strong> data akun dan pembukuan langsung di aplikasi.</li>
        <li><strong>Menutup</strong> pembukuan dari <em>Pengaturan › Profil Usaha</em>, dan
            <strong>meminta penghapusan permanen</strong> data usaha maupun akun. Penghapusan diproses
            setelah identitas pemohon dipastikan sebagai pemilik; salinan di cadangan ikut hilang paling
            lambat 90 hari kemudian.</li>
        <li>Menarik persetujuan dan menghentikan pemakaian kapan saja.</li>
    </ul>

    <h2>7. Lama penyimpanan</h2>
    <p>
        Data disimpan selama akun dan usaha Anda ada. Pembukuan yang ditutup tetap tersimpan (agar bisa
        dibuka lagi) sampai Anda meminta penghapusan. Perlu diingat, peraturan perpajakan mewajibkan
        pembukuan disimpan 10 tahun — unduh salinannya sebelum meminta penghapusan.
    </p>

    <h2>8. Menghubungi kami</h2>
    <p>
        Pertanyaan, permintaan penghapusan, atau laporan dugaan kebocoran: kirim surel ke
        <a href="mailto:rapikas@agung.my.id">rapikas@agung.my.id</a>. Permintaan penghapusan harus
        dikirim dari alamat surel pemilik usaha yang terdaftar.
        Perubahan kebijakan ini akan diumumkan di halaman ini dengan tanggal berlaku yang baru.
    </p>

    <p class="kecil">Lihat juga <a href="{{ route('ketentuan') }}">Ketentuan Layanan</a>.</p>
</article>
@endsection
