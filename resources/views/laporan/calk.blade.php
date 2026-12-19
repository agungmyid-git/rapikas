@extends('layouts.app')
@section('judul', 'Catatan atas Laporan Keuangan')
@section('subjudul', tanggal($dari).' sampai '.tanggal($sampai))

@section('aksi')
    @if (boleh('admin', 'akuntan'))
        <a href="{{ route('calk.sunting') }}" class="tombol-biasa tanpa-cetak text-xs">Sunting catatan</a>
    @endif
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('laporan.calk')">
        <div>
            <label class="label" for="dari">Dari tanggal</label>
            <input id="dari" type="date" name="dari" value="{{ $dari }}" class="kolom">
        </div>
        <div>
            <label class="label" for="sampai">Sampai tanggal</label>
            <input id="sampai" type="date" name="sampai" value="{{ $sampai }}" class="kolom">
        </div>
    </x-penyaring>

    <x-kepala-laporan judul="CATATAN ATAS LAPORAN KEUANGAN"
                      :periode="'Periode '.tanggal($dari).' sampai '.tanggal($sampai)" />

    <div class="kartu mx-auto max-w-4xl p-6 print:p-0">

        {{-- ------------------------------------------------------- 1. Umum --}}
        <section>
            <h2 class="text-base font-semibold">1. Umum</h2>

            @php $u = $data['identitas']; @endphp

            <dl class="mt-3 grid gap-x-8 gap-y-2 text-sm sm:grid-cols-2">
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 text-slate-500">Nama usaha</dt>
                    <dd class="font-medium">{{ $u['nama'] }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 text-slate-500">Bentuk usaha</dt>
                    <dd>{{ $u['bentuk_badan'] }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 text-slate-500">Pemilik</dt>
                    <dd>{{ $u['pemilik'] }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 text-slate-500">Kegiatan usaha</dt>
                    <dd>{{ $u['bidang'] }}</dd>
                </div>
                @if ($u['alamat'])
                    <div class="flex gap-2 sm:col-span-2">
                        <dt class="w-36 shrink-0 text-slate-500">Tempat kedudukan</dt>
                        <dd>{{ $u['alamat'] }}</dd>
                    </div>
                @endif
                @if ($u['npwp'])
                    <div class="flex gap-2">
                        <dt class="w-36 shrink-0 text-slate-500">NPWP</dt>
                        <dd class="angka">{{ $u['npwp'] }}</dd>
                    </div>
                @endif
                @if ($u['nib'])
                    <div class="flex gap-2">
                        <dt class="w-36 shrink-0 text-slate-500">NIB</dt>
                        <dd class="angka">{{ $u['nib'] }}</dd>
                    </div>
                @endif
                @if ($u['pkp'])
                    <div class="flex gap-2 sm:col-span-2">
                        <dt class="w-36 shrink-0 text-slate-500">Status PPN</dt>
                        <dd>
                            Pengusaha Kena Pajak
                            @if ($u['pkp_sejak']) sejak {{ tanggal($u['pkp_sejak']) }} @endif
                        </dd>
                    </div>
                @endif
            </dl>

            @unless ($u['alamat'] && $u['npwp'])
                <p class="tanpa-cetak mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                    SAK EMKM paragraf 6.4 menuntut pengungkapan tempat kedudukan dan bentuk hukum entitas.
                    Lengkapi alamat dan NPWP di
                    <a href="{{ route('pengaturan.usaha') }}" class="underline">Profil Usaha</a>
                    sebelum laporan ini diserahkan.
                </p>
            @endunless
        </section>

        {{-- ------------------------------- 2. Ikhtisar kebijakan akuntansi --}}
        <section class="mt-8">
            <h2 class="text-base font-semibold">2. Ikhtisar Kebijakan Akuntansi</h2>

            <div class="mt-3 space-y-4">
                @foreach ($data['kebijakan'] as $i => $k)
                    <div>
                        <h3 class="text-sm font-medium">2.{{ $i + 1 }}. {{ $k->judul }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-slate-700">{{ $k->isi }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- ------------------------------------------- 3. Rincian pos-pos --}}
        <section class="mt-8">
            <h2 class="text-base font-semibold">3. Rincian Pos-Pos Laporan Keuangan</h2>

            @forelse ($data['rincian'] as $pos)
                <div class="mt-5 break-inside-avoid">
                    <h3 class="text-sm font-medium">3.{{ $pos->nomor }}. {{ $pos->judul }}</h3>

                    <div class="mt-2 overflow-x-auto">
                        <table class="tabel">
                            <thead>
                                <tr>
                                    <th>{{ $pos->kolom[0] }}</th>
                                    <th>{{ $pos->kolom[1] }}</th>
                                    @if ($pos->bentuk === 'aset_tetap')
                                        <th class="text-right">Biaya perolehan</th>
                                        <th class="text-right">Akumulasi penyusutan</th>
                                    @endif
                                    <th class="text-right">
                                        {{ $pos->bentuk === 'aset_tetap' ? 'Nilai tercatat' : 'Jumlah' }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pos->baris as $b)
                                    <tr>
                                        <td>{{ $b->nama }}</td>
                                        <td class="text-slate-500">{{ $b->keterangan ?: '—' }}</td>
                                        @if ($pos->bentuk === 'aset_tetap')
                                            <td class="kolom-uang">{{ rupiah($b->perolehan) }}</td>
                                            <td class="kolom-uang text-slate-600">({{ rupiah($b->akumulasi) }})</td>
                                        @endif
                                        <td class="kolom-uang {{ $b->nilai < 0 ? 'text-red-700' : '' }}">
                                            {{ akuntansi($b->nilai) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-slate-300 font-semibold">
                                    <td colspan="2" class="px-3 py-2">Jumlah</td>
                                    @if ($pos->bentuk === 'aset_tetap')
                                        <td class="kolom-uang px-3 py-2">{{ rupiah($pos->total_perolehan) }}</td>
                                        <td class="kolom-uang px-3 py-2">({{ rupiah($pos->total_akumulasi) }})</td>
                                    @endif
                                    <td class="kolom-uang px-3 py-2">{{ akuntansi($pos->total) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            @empty
                <p class="mt-3 text-sm text-slate-500">
                    Belum ada pos yang perlu dirinci pada periode ini.
                </p>
            @endforelse
        </section>

        {{-- --------------------------------------------- 4. Catatan lain --}}
        @if ($data['tambahan']->isNotEmpty())
            <section class="mt-8">
                <h2 class="text-base font-semibold">4. Catatan Lain</h2>

                <div class="mt-3 space-y-4">
                    @foreach ($data['tambahan'] as $i => $c)
                        <div class="break-inside-avoid">
                            <h3 class="text-sm font-medium">4.{{ $i + 1 }}. {{ $c->judul }}</h3>
                            <p class="mt-1 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $c->isi }}</p>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Tanda tangan penanggung jawab. Laporan keuangan yang diserahkan ke
             bank atau koperasi selalu diminta bertanda tangan pemiliknya. --}}
        <div class="mt-12 hidden text-sm print:block">
            <div class="ml-auto w-64 text-center">
                <div>{{ $usahaAktif->kota ?: '' }}{{ $usahaAktif->kota ? ', ' : '' }}{{ tanggal($sampai) }}</div>
                <div class="mt-1">{{ $usahaAktif->nama }}</div>
                <div class="mt-16 border-t border-slate-400 pt-1 font-medium">{{ $usahaAktif->nama_pemilik }}</div>
                <div class="text-xs">Pemilik</div>
            </div>
        </div>
    </div>

    <p class="tanpa-cetak mx-auto mt-4 max-w-4xl text-xs text-slate-500">
        Rincian pos di atas dihitung ulang dari buku besar setiap kali halaman ini dibuka, sehingga jumlahnya
        selalu sama dengan angka pada Laporan Posisi Keuangan dan Laporan Laba Rugi yang dijelaskannya.
    </p>

@endsection
