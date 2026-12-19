@extends('layouts.tamu')
@section('judul', $judulHalaman)
@section('lebar', 'max-w-3xl')

@section('isi')
<article class="dokumen-legal">
    <h1>{{ $judulHalaman }}</h1>

    <p>
        Ini adalah <strong>pemasangan mandiri</strong> RapiKas: aplikasinya dipasang dan dikelola sendiri oleh
        pemilik server ini, bukan oleh pengembang RapiKas. Seluruh data yang dicatat di sini tersimpan di server
        pemasangnya, dan <strong>pengembang RapiKas tidak menyimpan, tidak dapat melihat, dan tidak bertanggung
        jawab</strong> atas data maupun pengelolaan instalasi ini.
    </p>

    <p>
        Pertanyaan tentang data Anda, penghapusan, atau keamanan instalasi ini ditujukan kepada
        <strong>pengelola instalasi ini</strong>. Pengelola instalasi berperan sebagai pengendali data menurut
        UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.
    </p>

    <h2>Tentang perangkat lunaknya</h2>
    <p>
        RapiKas adalah perangkat lunak bebas berlisensi GNU Affero General Public License versi 3 (AGPL-3.0),
        dikembangkan oleh <a href="https://agung.my.id" target="_blank" rel="noopener">agung.my.id</a>, dan
        disediakan <strong>sebagaimana adanya, tanpa jaminan apa pun</strong>. Kode sumbernya terbuka di
        <a href="https://github.com/agungmyid-git/rapikas" target="_blank" rel="noopener">github.com/agungmyid-git/rapikas</a>.
    </p>
    <p>
        Kalau RapiKas bermanfaat, Anda bisa mendukung pengembangnya lewat
        <a href="https://saweria.co/agungmyid" target="_blank" rel="noopener">saweria.co/agungmyid</a>.
    </p>
</article>
@endsection
