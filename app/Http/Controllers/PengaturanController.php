<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Pengaturan;
use App\Services\PencatatAktivitas;
use App\Support\GambarUnggahan;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Http\Request;

/**
 * Profil usaha dan penunjukan akun bawaan.
 *
 * Dua hal yang berbeda tempat tinggalnya: profil usaha ada di basis data pusat
 * (karena dipakai untuk memilih usaha sebelum pembukuannya dibuka), sedangkan
 * penunjukan akun ada di basis data usaha itu sendiri.
 */
class PengaturanController extends Controller
{
    public function __construct(
        private PengelolaUsaha $pengelola,
        private PencatatAktivitas $pencatat,
    ) {}

    public function usaha()
    {
        return view('pengaturan.usaha', ['usaha' => $this->pengelola->wajib()]);
    }

    public function simpanUsaha(Request $request)
    {
        $usaha = $this->pengelola->wajib();

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'nama_pemilik' => ['required', 'string', 'max:120'],
            'bidang' => ['nullable', 'string', 'max:120'],
            // 'image' menolak apa pun yang tidak terbaca sebagai gambar,
            // 'mimes' memeriksa isi berkasnya dan bukan namanya. Keduanya
            // dipakai bersama: berkas berbahaya bernama .jpg tidak cukup
            // ditolak oleh salah satunya saja.
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'hapus_logo' => ['nullable', 'boolean'],
            'jenis_usaha' => ['required', 'in:dagang,jasa,manufaktur,campuran'],
            'bentuk_badan' => ['required', 'in:orang_pribadi,cv,firma,pt,koperasi'],
            'skala' => ['required', 'in:mikro,kecil,menengah'],
            'npwp' => ['nullable', 'string', 'max:25'],
            'nib' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:200'],
            'kota' => ['nullable', 'string', 'max:60'],
            'provinsi' => ['nullable', 'string', 'max:60'],
            'kode_pos' => ['nullable', 'string', 'max:10'],
            'telepon' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:180'],
            'skema_pajak' => ['required', 'in:pph_final,pph_normal'],
            'tarif_pph_final' => ['required', 'numeric', 'min:0', 'max:100'],
            'pkp' => ['nullable', 'boolean'],
            'tarif_ppn' => ['required', 'numeric', 'min:0', 'max:100'],
            'pkp_sejak' => ['nullable', 'date'],
        ], [], [
            'nama' => 'nama usaha',
            'nama_pemilik' => 'nama pemilik',
            'logo' => 'logo usaha',
            'tarif_pph_final' => 'tarif PPh Final',
            'tarif_ppn' => 'tarif PPN',
        ]);

        // Nama basis data tidak ikut berubah meski nama usaha diganti. Mengganti
        // nama basis data berarti memindahkan seluruh pembukuan, dan tidak ada
        // yang diperoleh dari itu selain risiko.
        // Logo tidak ikut lewat $data: nilainya jalur berkas, bukan isian
        // formulir, dan menyerahkannya ke update() bersama yang lain akan
        // menuliskan objek unggahan ke dalam kolom.
        unset($data['logo'], $data['hapus_logo']);

        if ($request->boolean('hapus_logo')) {
            GambarUnggahan::buang($usaha->logo);
            $data['logo'] = null;
        } elseif ($request->hasFile('logo')) {
            $data['logo'] = GambarUnggahan::ganti($request->file('logo'), $usaha->logo, 'logo-usaha');
        }

        $usaha->update($data + ['pkp' => $request->boolean('pkp')]);

        $this->pencatat->catat('diubah', 'Mengubah profil usaha');

        return back()->with('pesan', 'Profil usaha diperbarui.');
    }

    public function akun()
    {
        return view('pengaturan.akun', [
            'nilai' => Pengaturan::semua(),
            'akun' => Akun::detail()->aktif()->orderBy('kode')->get(),
        ]);
    }

    /**
     * Menyimpan penunjukan akun bawaan.
     *
     * Semua kunci wajib terisi dan wajib menunjuk akun detail yang aktif. Akun
     * bawaan yang kosong tidak ketahuan sekarang — ia baru meledak nanti, saat
     * seseorang menerbitkan faktur pertamanya di tengah pelanggan menunggu.
     */
    public function simpanAkun(Request $request)
    {
        $kunci = array_keys(Pengaturan::AKUN_BAWAAN);

        $aturan = [];
        $nama = [];

        foreach ($kunci as $k) {
            $aturan[$k] = ['required', 'exists:tenant.akun,id'];
            $nama[$k] = Pengaturan::AKUN_BAWAAN[$k];
        }

        $data = $request->validate($aturan, [], $nama);

        $detail = Akun::whereIn('id', $data)->detail()->aktif()->pluck('id')->all();

        foreach ($data as $k => $id) {
            if (! in_array((int) $id, $detail, true)) {
                return back()->withInput()->with('galat',
                    'Akun untuk "'.Pengaturan::AKUN_BAWAAN[$k].'" harus berupa akun rincian yang aktif, bukan akun induk.');
            }

            Pengaturan::simpan($k, $id, 'akun');
        }

        $this->pencatat->catat('diubah', 'Mengubah penunjukan akun bawaan');

        return back()->with('pesan', 'Akun bawaan diperbarui.');
    }
}
