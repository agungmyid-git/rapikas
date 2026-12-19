<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MelampirkanBukti;
use App\Models\Akun;
use App\Models\Barang;
use App\Models\TahunBuku;
use App\Services\BukuBesarService;
use App\Services\SaldoAwalService;
use Illuminate\Http\Request;

/**
 * Memasukkan keadaan usaha yang sudah berjalan ke dalam RapiKas.
 *
 * Formulirnya menanyakan "berapa saldonya", bukan "debit atau kredit". Yang
 * mengisi adalah pemilik usaha yang baru pindah pembukuan, dan ia tidak perlu
 * tahu istilah itu untuk bisa menyebutkan berapa uang di lacinya.
 */
class SaldoAwalController extends Controller
{
    use MelampirkanBukti;

    public function __construct(private SaldoAwalService $saldoAwal) {}

    public function form(BukuBesarService $bukuBesar)
    {
        $akun = Akun::detail()->aktif()->neraca()->orderBy('kode')->get();

        return view('pengaturan.saldo-awal', [
            'akun' => $akun,
            'saldo' => $bukuBesar->saldoBanyak($akun->pluck('id')->all()),
            'barang' => Barang::berstok()->aktif()->orderBy('kode')->get(),
            'tahun' => TahunBuku::aktif(),
            'boleh' => $this->saldoAwal->masihBolehDiisi(),
            'jurnal' => $this->saldoAwal->jurnalBerlaku(),
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $request->validate([
            'tanggal' => ['nullable', 'date'],
            'akun' => ['nullable', 'array'],
            'akun.*' => ['nullable', 'numeric'],
            'stok' => ['nullable', 'array'],
            'stok.*.qty' => ['nullable', 'numeric', 'min:0'],
            'stok.*.nilai' => ['nullable', 'numeric', 'min:0'],
            'seimbangkan' => ['nullable', 'boolean'],
        ], [], ['akun' => 'saldo akun', 'stok' => 'stok awal']);
        $this->sahkanBukti($request);

        $jurnal = $this->saldoAwal->simpan(
            $data['akun'] ?? [],
            $data['stok'] ?? [],
            $data['tanggal'] ?? null,
            $request->boolean('seimbangkan', true),
        );

        // Foto daftar barang menempel di jurnal saldo awal.
        return $this->lampirkanBukti($request, $jurnal, redirect()->route('laporan.posisi')->with('pesan',
            "Saldo awal tersimpan lewat jurnal {$jurnal->nomor}. "
            .'Periksa Laporan Posisi Keuangan untuk memastikan angkanya sudah sesuai kenyataan.'));
    }
}
