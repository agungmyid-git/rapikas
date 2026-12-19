@if (config('rapikas.layanan_resmi'))
    @include('legal.privasi-resmi')
@else
    @include('legal.mandiri', ['judulHalaman' => 'Kebijakan Privasi'])
@endif
