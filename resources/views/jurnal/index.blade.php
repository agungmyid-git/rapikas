@extends('layouts.app')
@section('judul', 'Jurnal')
@section('subjudul', 'Seluruh bukti jurnal, baik yang otomatis maupun yang dibuat sendiri')

@section('aksi')
    <a href="{{ route('jurnal.form') }}" class="tombol-utama tanpa-cetak text-xs">
        <x-ikon nama="tambah" class="h-4 w-4" /> Jurnal manual
    </a>
@endsection

@section('isi')

    <div class="tanpa-cetak mb-4 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
        Sebagian besar jurnal di sini terbentuk sendiri dari faktur, kas, dan pembayaran — dan yang seperti itu
        harus diubah lewat dokumennya, bukan dari sini. Jurnal manual dipakai untuk penyesuaian yang tidak punya
        dokumen sendiri: pemakaian perlengkapan, sewa dibayar di muka yang jatuh temponya tiba, atau koreksi.
    </div>

    <x-penyaring :aksi="route('jurnal.index')">
        <div>
            <label class="label" for="cari">Cari</label>
            <input id="cari" name="cari" class="kolom" placeholder="Nomor, keterangan, referensi" value="{{ request('cari') }}">
        </div>
        <div>
            <label class="label" for="jenis">Jenis</label>
            <select id="jenis" name="jenis" class="kolom">
                <option value="">Semua</option>
                @foreach (\App\Models\Jurnal::JENIS as $kunci => $label)
                    <option value="{{ $kunci }}" @selected(request('jenis') === $kunci)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="status">Status</label>
            <select id="status" name="status" class="kolom">
                <option value="">Semua</option>
                <option value="draf" @selected(request('status') === 'draf')>Draf</option>
                <option value="diposting" @selected(request('status') === 'diposting')>Diposting</option>
                <option value="dibatalkan" @selected(request('status') === 'dibatalkan')>Dibatalkan</option>
            </select>
        </div>
        <div>
            <label class="label" for="dari">Dari</label>
            <input id="dari" type="date" name="dari" class="kolom" value="{{ request('dari') }}">
        </div>
        <div>
            <label class="label" for="sampai">Sampai</label>
            <input id="sampai" type="date" name="sampai" class="kolom" value="{{ request('sampai') }}">
        </div>
    </x-penyaring>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Nomor</th>
                    <th>Jenis</th>
                    <th>Keterangan</th>
                    <th>Status</th>
                    <th class="text-right">Nilai</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $j)
                    <tr class="cursor-pointer {{ $j->dibatalkan() ? 'opacity-60' : '' }}"
                        onclick="location='{{ route('jurnal.show', $j) }}'">
                        <td class="whitespace-nowrap">{{ tanggal($j->tanggal, true) }}</td>
                        <td class="whitespace-nowrap font-medium">{{ $j->nomor }}</td>
                        <td class="whitespace-nowrap text-slate-600">{{ $j->namaJenis() }}</td>
                        <td>
                            {{ $j->keterangan ?: '—' }}
                            @if ($j->dariDokumen())
                                <span class="lencana ml-1 bg-slate-100 text-slate-600">otomatis</span>
                            @endif
                        </td>
                        <td><x-status :nilai="$j->status" /></td>
                        <td class="kolom-uang font-medium">{{ rupiah($j->total_debit) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-kosong pesan="Belum ada jurnal." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="tanpa-cetak mt-4">{{ $daftar->links() }}</div>

@endsection
