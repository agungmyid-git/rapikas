@props(['judul', 'periode' => null])

{{--
    Kepala laporan yang hanya muncul saat dicetak. Di layar, nama usaha sudah
    ada di menu samping dan judulnya sudah ada di bilah atas; mengulangnya
    membuang ruang yang lebih berguna untuk angkanya.

    Yang dicetak besar adalah nama UMKM-nya, bukan RapiKas. Laporan ini
    diserahkan ke bank, koperasi, atau kantor pajak — yang perlu menonjol di
    sana adalah usahanya. RapiKas cukup tercantum kecil sebagai penyusunnya.
--}}
<div class="hidden print:mb-5 print:block">
    @php($logoUsaha = $usahaAktif->logoUrl())

    <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
        {{-- Logo usaha berdiri paling kiri, mendahului namanya — susunan yang
             lazim pada kop surat resmi, dan yang dicari mata lebih dulu oleh
             petugas bank atau kantor pajak yang menerima laporan ini. --}}
        <div class="flex items-start gap-3">
            @if ($logoUsaha)
                <img src="{{ $logoUsaha }}" alt="Logo {{ $usahaAktif->nama }}"
                     class="h-14 w-auto max-w-[7rem] shrink-0 object-contain">
            @endif

            <div>
                <div class="text-lg font-bold uppercase">{{ $usahaAktif->nama }}</div>
                @if ($usahaAktif->alamat)
                    <div class="text-xs">{{ $usahaAktif->alamat }}</div>
                @endif
                <div class="text-xs">
                    {{ collect([$usahaAktif->kota, $usahaAktif->provinsi])->filter()->join(', ') }}
                    @if ($usahaAktif->npwp)
                        &middot; NPWP {{ $usahaAktif->npwp }}
                    @endif
                </div>
            </div>
        </div>

        {{-- Lambang RapiKas tetap di kanan, tetapi hanya selama usahanya belum
             punya logo sendiri. Menampilkan keduanya sekaligus membuat pembaca
             ragu lambang mana yang mewakili pelapor — dan yang mewakili pelapor
             selalu yang berdiri di kiri. --}}
        @unless ($logoUsaha)
            <x-logo varian="lambang" tinggi="h-12" class="shrink-0" />
        @endunless
    </div>

    <div class="mt-3 text-center">
        <div class="text-base font-semibold uppercase">{{ $judul }}</div>
        @if ($periode)
            <div class="text-sm">{{ $periode }}</div>
        @endif
        <div class="mt-1 text-[10px] text-slate-500">Disusun menurut SAK EMKM &middot; dicetak dari RapiKas</div>
    </div>
</div>
