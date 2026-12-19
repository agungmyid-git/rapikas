{{-- Pesan berhasil, galat, dan galat penyahihan. Satu tempat, satu bentuk. --}}

@if (session('pesan'))
    <div class="tanpa-cetak mb-4 rounded-lg border border-kas-200 bg-kas-50 px-4 py-3 text-sm text-kas-900">
        {{ session('pesan') }}
    </div>
@endif

@if (session('galat'))
    <div class="tanpa-cetak mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        {{ session('galat') }}
    </div>
@endif

@if ($errors->any())
    <div class="tanpa-cetak mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        <div class="mb-1 font-medium">Ada yang perlu diperbaiki:</div>
        <ul class="list-inside list-disc space-y-0.5">
            @foreach ($errors->all() as $galat)
                <li>{{ $galat }}</li>
            @endforeach
        </ul>
    </div>
@endif
