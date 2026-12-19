@if (config('rapikas.layanan_resmi'))
    @include('legal.ketentuan-resmi')
@else
    @include('legal.mandiri', ['judulHalaman' => 'Ketentuan Layanan'])
@endif
