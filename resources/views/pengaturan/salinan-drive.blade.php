@extends('layouts.app')
@section('judul', 'Salinan ke Google Drive')
@section('subjudul', 'Salinan data otomatis ke Drive milik Anda sendiri')

@section('isi')
    <div class="max-w-2xl space-y-4">
        <div class="kartu space-y-3 p-5 text-sm text-slate-700">
            <p>
                RapiKas mengirim salinan lengkap pembukuan <strong>{{ $usahaAktif->nama }}</strong> — isi yang
                sama dengan <a href="{{ route('unduh-data.tampil') }}" class="font-medium text-rapi-700 hover:underline">Unduh Semua Data</a>:
                CSV per tabel dan seluruh lampiran — ke Google Drive <strong>milik Anda</strong>, secara terjadwal.
            </p>
            <ul class="list-disc space-y-1 pl-5">
                <li>Disimpan di folder <strong>"RapiKas - {{ $usahaAktif->nama }}"</strong>; 12 salinan terbaru
                    dibiarkan, yang lebih tua dibuang otomatis.</li>
                <li>RapiKas hanya meminta izin <strong>berkas yang dibuatnya sendiri</strong>. Berkas lain di Drive
                    Anda tidak bisa dilihat RapiKas.</li>
                <li>Salinan di Drive adalah milik dan kendali Anda: bisa diolah, dibagikan ke akuntan, atau disimpan
                    selamanya — juga bila Anda berhenti memakai RapiKas.</li>
            </ul>
        </div>

        @unless ($aktif)
            <div class="kartu p-5 text-sm text-slate-600">
                Fitur ini belum diaktifkan oleh pengelola portal.
            </div>
        @else
            @if ($sambungan)
                <div class="kartu space-y-4 p-5 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-medium text-slate-900">Tersambung ke {{ $sambungan->email_google ?? 'Google Drive' }}</div>
                            <div class="text-xs text-slate-500">
                                Dihubungkan oleh {{ $sambungan->dihubungkan_oleh_nama ?? '—' }}
                                pada {{ $sambungan->created_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB
                            </div>
                        </div>
                        <span class="rounded-full bg-kas-100 px-2.5 py-0.5 text-xs font-medium text-kas-800">Aktif</span>
                    </div>

                    <dl class="grid grid-cols-2 gap-2 text-sm">
                        <dt class="text-slate-500">Terakhir berhasil</dt>
                        <dd>{{ $sambungan->terakhir_berhasil_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i').' WIB' ?? 'Belum pernah' }}</dd>
                    </dl>

                    @if ($sambungan->galat_terakhir)
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-800">
                            Percobaan terakhir gagal: {{ $sambungan->galat_terakhir }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('salinan-drive.simpan') }}" class="flex flex-wrap items-end gap-2">
                        @csrf @method('PUT')
                        <div>
                            <label class="label" for="frekuensi">Jadwal</label>
                            <select id="frekuensi" name="frekuensi" class="kolom">
                                @foreach (\App\Models\SalinanDrive::FREKUENSI as $nilai => $label)
                                    <option value="{{ $nilai }}" @selected($sambungan->frekuensi === $nilai)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="tombol-biasa">Simpan jadwal</button>
                    </form>
                    <p class="text-xs text-slate-500">Salinan terjadwal dikirim sekitar pukul 02.15 WIB.</p>

                    <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-4">
                        <form method="POST" action="{{ route('salinan-drive.kirim') }}">
                            @csrf
                            <button class="tombol-utama">Kirim salinan sekarang</button>
                        </form>
                        <form method="POST" action="{{ route('salinan-drive.putuskan') }}"
                              onsubmit="return confirm('Putus sambungan Google Drive? Salinan yang sudah ada di Drive tidak dihapus.')">
                            @csrf @method('DELETE')
                            <button class="tombol-bahaya">Putuskan</button>
                        </form>
                    </div>
                </div>
            @else
                <form method="POST" action="{{ route('salinan-drive.hubungkan') }}" class="kartu space-y-3 p-5 text-sm">
                    @csrf
                    <p class="text-slate-700">
                        Anda akan diarahkan ke Google untuk memilih akun dan memberi izin. Setelah kembali, salinan
                        pertama langsung dikirim.
                    </p>
                    <button class="tombol-utama">Hubungkan Google Drive</button>
                </form>
            @endif

            <div class="kartu space-y-2 border-amber-300 bg-amber-50 p-5 text-sm text-amber-900">
                <p class="font-medium">Salinan di Drive tidak terenkripsi.</p>
                <p>
                    Isinya nomor rekening, NPWP, kontak pelanggan dan pemasok, serta foto bukti transaksi. Keamanannya
                    bergantung pada akun Google Anda: pakai kata sandi yang kuat, nyalakan
                    <strong>verifikasi 2 langkah</strong>, dan hati-hati saat membagikan foldernya.
                </p>
            </div>
        @endunless
    </div>
@endsection
