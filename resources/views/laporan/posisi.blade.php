@extends('layouts.app')
@section('judul', 'Laporan Posisi Keuangan')
@section('subjudul', 'Per '.tanggal($per))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('laporan.posisi')">
        <div>
            <label class="label" for="per">Posisi per tanggal</label>
            <input id="per" type="date" name="per" value="{{ $per }}" class="kolom">
        </div>
    </x-penyaring>

    <x-kepala-laporan judul="LAPORAN POSISI KEUANGAN" :periode="'Per '.tanggal($per)" />

    @if ($data['selisih'] != 0.0)
        <div class="tanpa-cetak mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <strong>Neraca belum seimbang</strong> — selisih Rp {{ rupiah(abs($data['selisih'])) }}.
            Ini menandakan ada jurnal yang tersimpan tanpa melewati pemeriksaan biasa.
            Jalankan <code class="rounded bg-red-100 px-1">php artisan rapikas:periksa</code> untuk menelusurinya.
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">

        {{-- ------------------------------------------------------------ ASET --}}
        <div class="kartu overflow-hidden">
            <div class="border-b border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold uppercase tracking-wide">
                Aset
            </div>
            <table class="tabel">
                <tbody>
                    <tr><td colspan="2" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Aset Lancar</td></tr>
                    @foreach ($data['aset_lancar'] as $b)
                        <tr>
                            <td class="px-3 py-1.5 pl-6">
                                {{ $b->akun->nama }}
                                @if ($b->akun->nama_awam)
                                    <span class="block text-xs text-slate-400">{{ $b->akun->nama_awam }}</span>
                                @endif
                            </td>
                            <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                        </tr>
                    @endforeach
                    <x-baris-total label="Jumlah Aset Lancar" :nilai="$data['total_aset_lancar']" tebal />

                    <tr><td colspan="2" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Aset Tetap</td></tr>
                    @forelse ($data['aset_tetap'] as $b)
                        <tr>
                            <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                            <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="px-3 py-1.5 pl-6 text-slate-400">Belum ada aset tetap.</td></tr>
                    @endforelse
                    <x-baris-total label="Jumlah Aset Tetap" :nilai="$data['total_aset_tetap']" tebal />

                    <x-baris-total label="JUMLAH ASET" :nilai="$data['total_aset']" tebal garis />
                </tbody>
            </table>
        </div>

        {{-- ------------------------------------------- KEWAJIBAN DAN EKUITAS --}}
        <div class="kartu overflow-hidden">
            <div class="border-b border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold uppercase tracking-wide">
                Kewajiban dan Ekuitas
            </div>
            <table class="tabel">
                <tbody>
                    <tr><td colspan="2" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Kewajiban Jangka Pendek</td></tr>
                    @forelse ($data['kewajiban_pendek'] as $b)
                        <tr>
                            <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                            <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="px-3 py-1.5 pl-6 text-slate-400">Tidak ada.</td></tr>
                    @endforelse

                    @if ($data['kewajiban_panjang']->isNotEmpty())
                        <tr><td colspan="2" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Kewajiban Jangka Panjang</td></tr>
                        @foreach ($data['kewajiban_panjang'] as $b)
                            <tr>
                                <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                                <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                            </tr>
                        @endforeach
                    @endif

                    <x-baris-total label="Jumlah Kewajiban" :nilai="$data['total_kewajiban']" tebal />

                    <tr><td colspan="2" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Ekuitas</td></tr>
                    @foreach ($data['ekuitas'] as $b)
                        <tr>
                            <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                            <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                        </tr>
                    @endforeach

                    {{--
                        Laba tahun berjalan belum ada di akun mana pun sampai tahun
                        buku ditutup. Ia disajikan sebagai baris tersendiri, dan
                        akan pindah ke Saldo Laba saat tutup buku.
                    --}}
                    <tr>
                        <td class="px-3 py-1.5 pl-6">
                            Laba (Rugi) Tahun Berjalan
                            <span class="block text-xs text-slate-400">Belum ditutup ke Saldo Laba</span>
                        </td>
                        <td class="kolom-uang {{ $data['laba_berjalan'] < 0 ? 'text-red-700' : '' }}">
                            {{ akuntansi($data['laba_berjalan']) }}
                        </td>
                    </tr>

                    <x-baris-total label="Jumlah Ekuitas" :nilai="$data['total_ekuitas']" tebal />

                    <x-baris-total label="JUMLAH KEWAJIBAN DAN EKUITAS"
                                   :nilai="$data['total_kewajiban'] + $data['total_ekuitas']" tebal garis />
                </tbody>
            </table>
        </div>
    </div>

    <p class="mt-4 text-xs text-slate-500">
        Disusun menurut SAK EMKM. Persediaan diukur pada biaya perolehan dengan rumus rata-rata tertimbang;
        aset tetap diukur pada biaya perolehan dikurangi akumulasi penyusutan garis lurus.
    </p>

@endsection
