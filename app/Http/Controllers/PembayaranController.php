<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MelampirkanBukti;
use App\Models\AkunKas;
use App\Models\Kontak;
use App\Models\Pembayaran;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Services\PembayaranService;
use Illuminate\Http\Request;

/**
 * Pelunasan faktur penjualan dan tagihan pembelian.
 *
 * Ada dua jalan masuk: formulir penuh yang bisa membagi satu setoran ke
 * beberapa faktur, dan tombol "lunasi" di halaman faktur untuk keadaan yang
 * paling lazim — satu nota, dibayar penuh, hari ini.
 */
class PembayaranController extends Controller
{
    use MelampirkanBukti;

    public function __construct(private PembayaranService $pembayaran) {}

    public function index(Request $request)
    {
        $daftar = Pembayaran::query()
            ->with(['kontak', 'akunKas'])
            ->when($request->filled('arah'), fn ($q) => $q->where('arah', $request->string('arah')))
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('tanggal', '>=', $request->date('dari')))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('tanggal', '<=', $request->date('sampai')))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('pembayaran.index', ['daftar' => $daftar]);
    }

    public function form(Request $request, string $arah)
    {
        $kontakId = $request->integer('kontak') ?: null;

        // Hanya faktur yang masih menyisakan tagihan yang ditawarkan. Faktur
        // lunas yang tetap muncul di daftar hanya memancing salah pilih.
        $faktur = $arah === Pembayaran::MASUK
            ? Penjualan::belumLunas()->with('kontak')
                ->when($kontakId, fn ($q) => $q->where('kontak_id', $kontakId))
                ->orderBy('jatuh_tempo')->get()
            : Pembelian::belumLunas()->with('kontak')
                ->when($kontakId, fn ($q) => $q->where('kontak_id', $kontakId))
                ->orderBy('jatuh_tempo')->get();

        return view('pembayaran.form', [
            'arah' => $arah,
            'kontakId' => $kontakId,
            'faktur' => $faktur,
            'kontak' => ($arah === Pembayaran::MASUK
                ? Kontak::pelanggan() : Kontak::pemasok())->aktif()->orderBy('nama')->get(),
            'daftarKas' => AkunKas::aktif()->orderByDesc('utama')->get(),
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $request->validate([
            'arah' => ['required', 'in:masuk,keluar'],
            'tanggal' => ['required', 'date'],
            'kontak_id' => ['nullable', 'exists:tenant.kontak,id'],
            'akun_kas_id' => ['required', 'exists:tenant.akun_kas,id'],
            'jumlah' => ['required', 'numeric', 'min:0.01'],
            'metode' => ['required', 'in:tunai,transfer,qris,kartu'],
            'referensi' => ['nullable', 'string', 'max:60'],
            'keterangan' => ['nullable', 'string', 'max:200'],
            'alokasi' => ['nullable', 'array'],
            'alokasi.*.penjualan_id' => ['nullable', 'exists:tenant.penjualan,id'],
            'alokasi.*.pembelian_id' => ['nullable', 'exists:tenant.pembelian,id'],
            'alokasi.*.jumlah' => ['nullable', 'numeric', 'min:0'],
        ], [], [
            'akun_kas_id' => 'tempat uang',
            'jumlah' => 'jumlah',
        ]);

        $this->sahkanBukti($request);

        $alokasi = $data['alokasi'] ?? [];
        unset($data['alokasi']);

        $bayar = $this->pembayaran->buat($data, $alokasi);
        $this->pembayaran->posting($bayar);

        return $this->lampirkanBukti($request, $bayar, redirect()->route('pembayaran.show', $bayar)
            ->with('pesan', "Pembayaran {$bayar->nomor} tercatat."));
    }

    /** Tombol "lunasi" di halaman faktur. */
    public function cepat(Request $request, string $jenis, int $id)
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'akun_kas_id' => ['required', 'exists:tenant.akun_kas,id'],
            'jumlah' => ['nullable', 'numeric', 'min:0.01'],
            'metode' => ['required', 'in:tunai,transfer,qris,kartu'],
            'referensi' => ['nullable', 'string', 'max:60'],
        ], [], ['akun_kas_id' => 'tempat uang']);

        $faktur = $jenis === 'penjualan' ? Penjualan::findOrFail($id) : Pembelian::findOrFail($id);

        $bayar = $this->pembayaran->lunasiSatu($faktur, $data);

        return back()->with('pesan',
            "Pembayaran {$bayar->nomor} sebesar Rp ".rupiah($bayar->jumlah).' tercatat.');
    }

    public function show(Pembayaran $pembayaran)
    {
        $pembayaran->load([
            'kontak', 'akunKas', 'jurnal.baris.akun',
            'alokasi.penjualan', 'alokasi.pembelian',
        ]);

        return view('pembayaran.show', ['pembayaran' => $pembayaran]);
    }

    public function batal(Request $request, Pembayaran $pembayaran)
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:200']], [], ['alasan' => 'alasan pembatalan']);

        $this->pembayaran->batalkan($pembayaran, $data['alasan']);

        return back()->with('pesan',
            "Pembayaran {$pembayaran->nomor} dibatalkan. Sisa tagihan fakturnya dikembalikan seperti semula.");
    }
}
