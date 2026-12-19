@extends('layouts.app')
@section('judul', 'Rekonsiliasi Bank')
@section('subjudul', 'Membuktikan saldo pembukuan sama dengan saldo di bank')

@section('isi')

<div class="mb-4 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
    Cocokkan mutasi yang tercatat di sini dengan yang tertulis di rekening koran. Selisih di antara keduanya
    hampir selalu berarti ada mutasi bank yang belum dicatat — biaya administrasi, bunga, atau pajak bunga.
    <span class="mt-1 block text-xs">
        Itulah yang dicari. Tanpa rekonsiliasi, selisih seperti itu tidak terlihat sampai saldo bukunya
        jauh berbeda dari saldo bank dan tidak ada yang tahu sejak kapan.
    </span>
</div>

{{-- ------------------------------------------------ Yang belum diselesaikan --}}
@if ($berjalan->isNotEmpty())
    <div class="kartu mb-4 overflow-hidden border-amber-200">
        <div class="border-b border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">
            Rekonsiliasi yang belum diselesaikan
        </div>
        @foreach ($berjalan as $r)
            <a href="{{ route('rekonsiliasi.kerja', $r) }}"
               class="flex items-center justify-between border-b border-slate-100 px-4 py-3 text-sm hover:bg-slate-50">
                <span>
                    <span class="font-medium">{{ $r->akunKas?->nama }}</span>
                    <span class="block text-xs text-slate-500">
                        Per {{ tanggal($r->tanggal) }} &middot; koran Rp {{ rupiah($r->saldo_koran) }}
                    </span>
                </span>
                <span class="text-xs text-rapi-700">Lanjutkan &rarr;</span>
            </a>
        @endforeach
    </div>
@endif

{{-- -------------------------------------------------------- Mulai yang baru --}}
<div class="grid gap-4 lg:grid-cols-3">

    <div class="kartu overflow-hidden lg:col-span-2">
        <div class="border-b border-slate-100 px-4 py-3 font-medium">Tempat uang</div>

        <div class="overflow-x-auto">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Rekening</th>
                        <th class="text-right">Saldo menurut buku</th>
                        <th>Terakhir dicocokkan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftarKas as $k)
                        @php $t = $terakhir[$k->id] ?? null; @endphp
                        <tr>
                            <td>
                                <span class="font-medium">{{ $k->nama }}</span>
                                <span class="block text-xs text-slate-500">
                                    {{ \App\Models\AkunKas::JENIS[$k->jenis] ?? $k->jenis }}
                                </span>
                            </td>
                            <td class="angka text-slate-600">{{ $k->no_rekening ?: '—' }}</td>
                            <td class="kolom-uang font-medium">{{ rupiah($saldo[$k->akun_id] ?? 0) }}</td>
                            <td class="text-slate-600">
                                @if ($t)
                                    {{ tanggal($t->tanggal, true) }}
                                    <span class="block text-xs text-kas-700">cocok pada Rp {{ rupiah($t->saldo_koran, 0) }}</span>
                                @else
                                    <span class="text-slate-400">belum pernah</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500">
            Kas tunai boleh ikut dicocokkan dengan hasil hitung uang di laci, bukan hanya rekening bank.
        </p>
    </div>

    <form method="POST" action="{{ route('rekonsiliasi.mulai') }}" class="kartu space-y-3 self-start p-4">
        @csrf
        <h2 class="font-medium">Mulai rekonsiliasi</h2>

        <div>
            <label class="label" for="akun_kas_id">Tempat uang</label>
            <select id="akun_kas_id" name="akun_kas_id" class="kolom" required>
                @foreach ($daftarKas as $k)
                    <option value="{{ $k->id }}" @selected($k->jenis === 'bank')>{{ $k->label() }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="label" for="tanggal">Tanggal penutupan koran</label>
            <input id="tanggal" type="date" name="tanggal" class="kolom" required
                   value="{{ old('tanggal', now()->endOfMonth()->toDateString()) }}">
        </div>

        <div>
            <label class="label" for="saldo_koran">Saldo akhir menurut koran (Rp)</label>
            <input id="saldo_koran" type="number" step="0.01" name="saldo_koran" class="kolom angka" required
                   value="{{ old('saldo_koran') }}" placeholder="0">
            <p class="mt-1 text-xs text-slate-500">
                Ketik apa adanya dari lembar rekening koran, termasuk bila saldonya minus.
            </p>
        </div>

        <button class="tombol-utama w-full">Mulai mencocokkan</button>
    </form>
</div>

{{-- ------------------------------------------------------------- Riwayat --}}
@if ($riwayat->isNotEmpty())
    <div class="kartu mt-4 overflow-hidden">
        <div class="border-b border-slate-100 px-4 py-3 font-medium">Riwayat rekonsiliasi</div>
        <div class="overflow-x-auto">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Tempat uang</th>
                        <th class="text-right">Saldo koran</th>
                        <th class="text-right">Saldo buku</th>
                        <th>Diselesaikan</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($riwayat as $r)
                        <tr>
                            <td class="whitespace-nowrap">{{ tanggal($r->tanggal, true) }}</td>
                            <td>{{ $r->akunKas?->nama }}</td>
                            <td class="kolom-uang">{{ rupiah($r->saldo_koran) }}</td>
                            <td class="kolom-uang text-slate-600">{{ rupiah($r->saldo_buku) }}</td>
                            <td class="text-slate-500">
                                {{ $r->diselesaikan_at ? tanggal($r->diselesaikan_at, true) : '—' }}
                            </td>
                            <td class="text-right">
                                <a href="{{ route('rekonsiliasi.kerja', $r) }}"
                                   class="text-xs text-rapi-700 hover:underline">Lihat</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@endsection
