@extends('layouts.app')
@section('judul', $aset->nama)
@section('subjudul', $aset->kode.' · diperoleh '.tanggal($aset->tanggal_perolehan))

@section('isi')

    <div class="grid gap-4 lg:grid-cols-3">

        <div class="space-y-4 lg:col-span-2">

            <div class="grid gap-3 sm:grid-cols-4">
                @foreach ([
                    ['Harga perolehan', $aset->harga_perolehan],
                    ['Penyusutan per bulan', $aset->penyusutanPerBulan()],
                    ['Akumulasi', $aset->akumulasi],
                    ['Nilai buku', $aset->nilaiBuku()],
                ] as [$label, $nilai])
                    <div class="kartu p-3">
                        <div class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</div>
                        <div class="angka mt-0.5 font-semibold">Rp {{ rupiah($nilai, 0) }}</div>
                    </div>
                @endforeach
            </div>

            @if ($aset->tersusutPenuh() && $aset->status === 'aktif')
                <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
                    Aset ini sudah tersusut penuh, sehingga tidak lagi menghasilkan beban penyusutan.
                    Ia tetap tercatat di neraca sampai benar-benar dilepas.
                </div>
            @endif

            <div class="kartu overflow-hidden">
                <div class="border-b border-slate-100 px-4 py-3">
                    <h2 class="font-medium">Riwayat penyusutan</h2>
                </div>
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Periode</th>
                            <th>Tanggal</th>
                            <th>Jurnal</th>
                            <th class="text-right">Beban</th>
                            <th class="text-right">Akumulasi sesudahnya</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($aset->penyusutan as $p)
                            <tr>
                                <td>{{ $p->periode?->nama ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ tanggal($p->tanggal, true) }}</td>
                                <td>
                                    @if ($p->jurnal_id)
                                        <a href="{{ route('jurnal.show', $p->jurnal_id) }}" class="text-rapi-700 hover:underline">
                                            lihat
                                        </a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="kolom-uang">{{ rupiah($p->jumlah) }}</td>
                                <td class="kolom-uang text-slate-600">{{ rupiah($p->akumulasi_setelah) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-kosong pesan="Belum ada penyusutan yang dihitung."
                                              petunjuk="Jalankan dari daftar aset, sekali tiap akhir bulan." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-4">
            <div class="kartu p-4 text-sm">
                <dl class="space-y-2.5">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Status</dt>
                        <dd><x-status :nilai="$aset->status" /></dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Umur manfaat</dt>
                        <dd>{{ $aset->umur_bulan }} bulan
                            <span class="text-slate-500">({{ round($aset->umur_bulan / 12, 1) }} tahun)</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Nilai sisa</dt>
                        <dd>Rp {{ rupiah($aset->nilai_residu) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Akun aset</dt>
                        <dd>{{ $aset->akunAset?->kode }} — {{ $aset->akunAset?->nama }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Akun akumulasi</dt>
                        <dd>{{ $aset->akunAkumulasi?->kode }} — {{ $aset->akunAkumulasi?->nama }}</dd>
                    </div>
                    @if ($aset->tanggal_pelepasan)
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">Dilepas</dt>
                            <dd>{{ tanggal($aset->tanggal_pelepasan) }} seharga Rp {{ rupiah($aset->nilai_pelepasan) }}</dd>
                        </div>
                    @endif
                    @if ($aset->keterangan)
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">Keterangan</dt>
                            <dd>{{ $aset->keterangan }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <x-lampiran :objek="$aset" judul="Bukti perolehan" />

            @if ($aset->status === 'aktif' && boleh('admin', 'akuntan'))
                <form method="POST" action="{{ route('aset.lepas', $aset) }}" class="kartu space-y-3 p-4"
                      onsubmit="return confirm('Lepas aset ini? Selisih dengan nilai bukunya akan dibukukan sebagai untung atau rugi pelepasan.')">
                    @csrf
                    <h2 class="font-medium">Lepas aset ini</h2>
                    <p class="text-xs text-slate-500">
                        Untuk aset yang dijual, dihibahkan, atau dibuang. Nilai buku sekarang
                        Rp {{ rupiah($aset->nilaiBuku()) }}.
                    </p>

                    <div>
                        <label class="label" for="lepas_tanggal">Tanggal pelepasan</label>
                        <input id="lepas_tanggal" type="date" name="tanggal" class="kolom" required value="{{ now()->toDateString() }}">
                    </div>
                    <div>
                        <label class="label" for="nilai_pelepasan">Uang yang diterima (Rp)</label>
                        <input id="nilai_pelepasan" type="number" step="0.01" min="0" name="nilai_pelepasan"
                               class="kolom angka" required value="0">
                        <p class="mt-1 text-xs text-slate-500">Isi nol bila dibuang atau dihibahkan.</p>
                    </div>
                    <div>
                        <label class="label" for="lepas_kas">Uang diterima di</label>
                        <select id="lepas_kas" name="akun_kas_id" class="kolom">
                            <option value="">— tidak ada uang diterima —</option>
                            @foreach ($daftarKas as $k)
                                <option value="{{ $k->id }}">{{ $k->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="lepas_ket">Keterangan</label>
                        <input id="lepas_ket" name="keterangan" class="kolom" maxlength="200" placeholder="Dijual ke ...">
                    </div>

                    <button class="tombol-bahaya w-full">Catat pelepasan</button>
                </form>
            @endif

            <a href="{{ route('aset.index') }}" class="tombol-biasa w-full">Kembali ke daftar</a>
        </div>
    </div>

@endsection
