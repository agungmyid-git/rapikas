@extends('layouts.app')
@section('judul', 'Pajak UMKM')
@section('subjudul', 'PPh Final 0,5% dari peredaran bruto — PP 55/2022 Pasal 57')

@section('isi')

    @php
        $batasBebas = (float) config('rapikas.pajak.batas_omzet_bebas');
        $batasPkp = (float) config('rapikas.pajak.batas_pkp');
    @endphp

    {{-- ------------------------------------------------- Pemantau dua batas --}}
    <div class="mb-4 grid gap-3 lg:grid-cols-3">
        <div class="kartu p-4">
            <div class="text-xs uppercase tracking-wide text-slate-500">Peredaran bruto {{ now()->year }}</div>
            <div class="angka mt-0.5 text-2xl font-semibold">Rp {{ rupiah($omzetTahunIni, 0) }}</div>
            <div class="mt-1 text-xs text-slate-500">Dihitung dari seluruh akun pendapatan, dikurangi retur dan potongan.</div>
        </div>

        @if ($usahaAktif->orangPribadi())
            <div class="kartu p-4">
                <div class="text-xs uppercase tracking-wide text-slate-500">Sisa pembebasan Rp500 juta</div>
                @php $sisaBebas = max(0, $batasBebas - $omzetTahunIni); @endphp
                <div class="angka mt-0.5 text-2xl font-semibold {{ $sisaBebas > 0 ? 'text-kas-700' : 'text-slate-400' }}">
                    Rp {{ rupiah($sisaBebas, 0) }}
                </div>
                <div class="mt-1 text-xs text-slate-500">
                    PP 55/2022 Pasal 60 ayat (2) — berlaku bagi wajib pajak orang pribadi.
                </div>
            </div>
        @endif

        <div class="kartu p-4">
            <div class="text-xs uppercase tracking-wide text-slate-500">Jarak ke kewajiban PKP</div>
            @php $sisaPkp = max(0, $batasPkp - $omzetTahunIni); @endphp
            <div class="angka mt-0.5 text-2xl font-semibold {{ $sisaPkp < 500_000_000 ? 'text-amber-700' : '' }}">
                Rp {{ rupiah($sisaPkp, 0) }}
            </div>
            <div class="mt-1 text-xs text-slate-500">
                Omzet setahun melewati Rp4,8 miliar mewajibkan pengukuhan sebagai PKP.
            </div>
        </div>
    </div>

    @unless ($usahaAktif->skema_pajak === 'pph_final')
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Usaha ini tidak memakai skema PPh Final UMKM, sehingga perhitungan di bawah tidak berlaku.
            Ubah di <a href="{{ route('pengaturan.usaha') }}" class="underline">Profil Usaha</a> bila keliru.
        </div>
    @endunless

    {{-- ----------------------------------------------------- Hitung sebulan --}}
    @if ($usahaAktif->skema_pajak === 'pph_final' && $periode->isNotEmpty())
        <form method="POST" action="{{ route('pajak.hitung') }}"
              class="kartu tanpa-cetak mb-4 flex flex-wrap items-end gap-3 p-4">
            @csrf
            <div>
                <label class="label" for="periode_id">Hitung PPh Final untuk bulan</label>
                <select id="periode_id" name="periode_id" class="kolom">
                    @foreach ($periode as $p)
                        <option value="{{ $p->id }}" @selected($p->bulan == now()->month)>{{ $p->nama }}</option>
                    @endforeach
                </select>
            </div>
            <button class="tombol-utama">Hitung</button>
            <p class="pb-2 text-xs text-slate-500">
                Dasarnya peredaran bruto — omzet sebelum dikurangi modal barang maupun beban.
            </p>
        </form>
    @endif

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Masa pajak</th>
                    <th class="text-right">Peredaran bruto</th>
                    <th class="text-right">Dibebaskan</th>
                    <th class="text-right">Dasar pengenaan</th>
                    <th class="text-right">Tarif</th>
                    <th class="text-right">PPh terutang</th>
                    <th>Batas setor</th>
                    <th>Status</th>
                    <th class="tanpa-cetak"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $p)
                    <tr>
                        <td class="whitespace-nowrap font-medium">{{ $p->namaBulan() }}</td>
                        <td class="kolom-uang">{{ rupiah($p->omzet_bruto, 0) }}</td>
                        <td class="kolom-uang text-slate-500">
                            {{ (float) $p->omzet_dibebaskan > 0 ? rupiah($p->omzet_dibebaskan, 0) : '—' }}
                        </td>
                        <td class="kolom-uang">{{ rupiah($p->dasar_pengenaan, 0) }}</td>
                        <td class="angka text-right text-slate-600">
                            {{ rtrim(rtrim(number_format((float) $p->tarif, 2, ',', '.'), '0'), ',') }}%
                        </td>
                        <td class="kolom-uang font-medium">{{ rupiah($p->jumlah) }}</td>
                        <td class="whitespace-nowrap {{ $p->terlambat() ? 'font-medium text-red-700' : '' }}">
                            {{ tanggal($p->jatuhTempoSetor(), true) }}
                            @if ($p->terlambat())
                                <span class="block text-xs">lewat tempo</span>
                            @endif
                        </td>
                        <td>
                            <x-status :nilai="$p->status" />
                            @if ($p->jurnal_id)
                                <a href="{{ route('jurnal.show', $p->jurnal_id) }}"
                                   class="ml-1 text-xs text-rapi-700 hover:underline">jurnal</a>
                            @endif
                        </td>
                        <td class="tanpa-cetak whitespace-nowrap text-right">
                            @if (! $p->jurnal_id && (float) $p->jumlah > 0)
                                <form method="POST" action="{{ route('pajak.jurnalkan', $p) }}" class="inline">
                                    @csrf
                                    <button class="text-xs text-rapi-700 hover:underline">Bukukan</button>
                                </form>
                            @elseif ($p->status === 'dihitung')
                                <details class="inline text-left">
                                    <summary class="cursor-pointer text-xs text-rapi-700 hover:underline">Catat setoran</summary>
                                    <form method="POST" action="{{ route('pajak.setor', $p) }}"
                                          class="mt-2 w-64 space-y-2 rounded-lg border border-slate-200 bg-white p-3">
                                        @csrf
                                        <div>
                                            <label class="label">Tanggal setor</label>
                                            <input type="date" name="tanggal_setor" class="kolom" required value="{{ now()->toDateString() }}">
                                        </div>
                                        <div>
                                            <label class="label">Dibayar dari</label>
                                            <select name="akun_kas_id" class="kolom" required>
                                                @foreach ($daftarKas as $k)
                                                    <option value="{{ $k->id }}">{{ $k->label() }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="label">NTPN</label>
                                            <input name="ntpn" class="kolom" maxlength="40" placeholder="Dari bukti penerimaan negara">
                                        </div>
                                        <button class="tombol-utama w-full text-xs">Simpan setoran</button>
                                    </form>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9">
                            <x-kosong pesan="Belum ada perhitungan PPh Final."
                                      petunjuk="Hitung setiap awal bulan untuk masa pajak bulan sebelumnya." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
        <p class="font-medium text-slate-800">Yang perlu diingat</p>
        <ul class="mt-1 list-inside list-disc space-y-1 text-xs">
            <li>PPh Final dihitung dari <strong>omzet</strong>, bukan dari laba. Rugi pun tetap terutang pajak.</li>
            <li>Batas setor tanggal 15 bulan berikutnya; laporan nihil tetap wajib disampaikan.</li>
            <li>Pembebasan Rp500 juta setahun hanya untuk wajib pajak orang pribadi, dan dihitung atas akumulasi sejak Januari.</li>
            <li>Angka di sini alat bantu pembukuan, bukan pengganti SPT. Pelaporannya tetap lewat DJP Online.</li>
        </ul>
    </div>

@endsection
