@extends('layouts.app')
@section('judul', $akun ? 'Ubah akun '.$akun->kode : 'Tambah akun')

@section('isi')

    <form method="POST" action="{{ $akun ? route('akun.update', $akun) : route('akun.store') }}"
          class="mx-auto max-w-2xl space-y-4">
        @csrf
        @if ($akun) @method('PUT') @endif

        @if ($akun && ($terpakai ?? false))
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Akun ini sudah dipakai bertransaksi. Kelompok dan saldo normalnya terkunci — mengubahnya akan
                membalik tanda seluruh saldo yang sudah terbukukan tanpa satu pun jurnal koreksi.
            </div>
        @endif

        <div class="kartu space-y-4 p-5">
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="kode">Kode akun</label>
                    <input id="kode" name="kode" class="kolom" required maxlength="20"
                           value="{{ old('kode', $akun?->kode) }}" placeholder="6-1112">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="nama">Nama akun</label>
                    <input id="nama" name="nama" class="kolom" required maxlength="150" value="{{ old('nama', $akun?->nama) }}">
                </div>
            </div>

            <div>
                <label class="label" for="nama_awam">Penjelasan sehari-hari <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                <input id="nama_awam" name="nama_awam" class="kolom" maxlength="150"
                       value="{{ old('nama_awam', $akun?->nama_awam) }}"
                       placeholder="Mis. Biaya bensin dan ongkos antar barang">
                <p class="mt-1 text-xs text-slate-500">
                    Ditampilkan sebagai keterangan di formulir, supaya orang yang tidak terbiasa dengan istilah
                    akuntansi tidak salah pilih akun.
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="kelompok">Kelompok</label>
                    <select id="kelompok" name="kelompok" class="kolom" required
                            @if ($akun && ($terpakai ?? false)) disabled @endif>
                        @foreach (\App\Models\Akun::KELOMPOK as $kunci => $k)
                            <option value="{{ $kunci }}" @selected(old('kelompok', $akun?->kelompok) === $kunci)>{{ $k['nama'] }}</option>
                        @endforeach
                    </select>
                    @if ($akun && ($terpakai ?? false))
                        <input type="hidden" name="kelompok" value="{{ $akun->kelompok }}">
                    @endif
                </div>

                <div>
                    <label class="label" for="sub_kelompok">Subkelompok</label>
                    <select id="sub_kelompok" name="sub_kelompok" class="kolom">
                        <option value="">—</option>
                        @foreach (\App\Models\Akun::SUB_KELOMPOK as $kunci => $label)
                            <option value="{{ $kunci }}" @selected(old('sub_kelompok', $akun?->sub_kelompok) === $kunci)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Menentukan di bawah subjudul mana akun ini dicetak di laporan.</p>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="saldo_normal">Saldo normal</label>
                    <select id="saldo_normal" name="saldo_normal" class="kolom" required
                            @if ($akun && ($terpakai ?? false)) disabled @endif>
                        <option value="D" @selected(old('saldo_normal', $akun?->saldo_normal) === 'D')>Debit — aset dan beban</option>
                        <option value="K" @selected(old('saldo_normal', $akun?->saldo_normal) === 'K')>Kredit — kewajiban, ekuitas, pendapatan</option>
                    </select>
                    @if ($akun && ($terpakai ?? false))
                        <input type="hidden" name="saldo_normal" value="{{ $akun->saldo_normal }}">
                    @endif
                </div>

                <div>
                    <label class="label" for="induk_id">Berada di bawah akun</label>
                    <select id="induk_id" name="induk_id" class="kolom">
                        <option value="">— tanpa induk —</option>
                        @foreach ($induk as $i)
                            <option value="{{ $i->id }}" @selected(old('induk_id', $akun?->induk_id) == $i->id)>
                                {{ $i->kode }} — {{ $i->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="space-y-2 rounded-lg bg-slate-50 p-3 text-sm">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="detail" value="1" @checked(old('detail', $akun?->detail ?? true))
                           class="mt-0.5 rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                    <span>
                        <span class="font-medium">Akun rincian</span>
                        <span class="block text-xs text-slate-500">
                            Hanya akun rincian yang boleh menerima transaksi. Hilangkan centang bila akun ini
                            hanya untuk menjumlahkan akun-akun di bawahnya.
                        </span>
                    </span>
                </label>

                <label class="flex items-start gap-2">
                    <input type="checkbox" name="kontra" value="1" @checked(old('kontra', $akun?->kontra ?? false))
                           class="mt-0.5 rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                    <span>
                        <span class="font-medium">Akun kontra (pengurang)</span>
                        <span class="block text-xs text-slate-500">
                            Seperti Akumulasi Penyusutan atau Potongan Penjualan — saldonya mengurangi kelompoknya
                            di laporan, bukan menambah.
                        </span>
                    </span>
                </label>

                <label class="flex items-center gap-2">
                    <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $akun?->aktif ?? true))
                           class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                    Aktif
                </label>
            </div>

            <div>
                <label class="label" for="keterangan">Keterangan</label>
                <input id="keterangan" name="keterangan" class="kolom" maxlength="200" value="{{ old('keterangan', $akun?->keterangan) }}">
            </div>
        </div>

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan</button>
            <a href="{{ route('akun.index') }}" class="tombol-biasa">Batal</a>
        </div>
    </form>

@endsection
