# RapiKas

[![Beri Dukungan di Saweria](https://img.shields.io/badge/%E2%99%A5%20Beri%20Dukungan-Saweria-ec4899?style=for-the-badge)](https://saweria.co/agungmyid)
[![Dokumentasi](https://img.shields.io/badge/Dokumentasi-docs.rapikas.web.id-024C9D?style=for-the-badge)](https://docs.rapikas.web.id)
[![Lisensi AGPL-3.0](https://img.shields.io/badge/Lisensi-AGPL--3.0-41b53f?style=for-the-badge)](LICENSE)

Pembukuan sederhana untuk UMKM Indonesia. Satu portal, banyak usaha, dan
pembukuan tiap usaha tersimpan di basis datanya sendiri sehingga tidak mungkin
bercampur.

Laporannya disusun menurut **SAK EMKM** — standar akuntansi yang memang
diperuntukkan bagi entitas mikro, kecil, dan menengah. Pajaknya mengikuti
**PPh Final UMKM 0,5%** menurut PP 55/2022.

---

## Untuk siapa

Pemilik warung, toko kelontong, usaha jasa, dan pedagang yang selama ini
mencatat di buku tulis atau tidak mencatat sama sekali. Sistemnya menanyakan hal
yang mereka tahu jawabannya — "uang ini untuk apa", "berapa yang dibayar" —
bukan hal yang harus dipelajari lebih dulu seperti "debit apa, kredit apa".

Jurnalnya tetap dibuat, lengkap dan benar. Hanya saja dibuatkan.

---

## Yang bisa dikerjakan

**Sehari-hari**
- Uang masuk, uang keluar, pindah antar kas dan rekening
- Faktur penjualan tunai maupun kredit, siap dicetak sebagai nota
- Tagihan pembelian dari pemasok
- Pelunasan piutang dan utang, satu setoran boleh untuk beberapa faktur
- Retur penjualan dan pembelian, memotong tagihan atau mengembalikan uang
- Lampiran bukti: foto nota, rekening koran, faktur pemasok

**Persediaan**
- Kartu stok dengan harga pokok rata-rata bergerak
- Harga pokok penjualan terbentuk sendiri saat barang terjual
- Penyesuaian ke hasil hitung fisik, berikut jurnal selisihnya
- Peringatan stok menipis

**Laporan**
- Laporan Posisi Keuangan, Laporan Laba Rugi, dan Catatan atas Laporan Keuangan
  — ketiga laporan yang diwajibkan SAK EMKM
- Arus kas metode langsung — "uang masuk dari mana, keluar ke mana"
- Umur piutang dan utang
- Laba per barang — yang paling laku belum tentu yang paling menguntungkan
- Neraca saldo dan buku besar
- Semuanya siap cetak tanpa menu dan tombol ikut tercetak

Catatan atas Laporan Keuangan menyusun sendiri rincian kas, piutang, persediaan,
aset tetap, dan utangnya dari buku besar — sehingga jumlah tiap catatan selalu
sama dengan angka yang dijelaskannya. Kalimat kebijakan akuntansinya sudah
disiapkan mengikuti SAK EMKM dan bisa disunting bila usaha Anda memang berbeda.

**Tiap bulan**
- Rekonsiliasi bank — mencocokkan pembukuan dengan rekening koran
- Penyusutan aset tetap garis lurus
- PPh Final 0,5%, berikut pembebasan Rp500 juta setahun bagi orang pribadi
- Tutup periode untuk mengunci bulan yang laporannya sudah diserahkan

**Pindahan**
- Saldo awal: uang, piutang, utang, dan stok yang sudah ada sebelum memakai
  RapiKas

---

## Tiga cara memakai

1. **Layanan resmi** — daftar di <https://rapikas.web.id>, tanpa memasang apa pun.
2. **Pasang sendiri** dengan Docker, di laptop, komputer kantor, atau server
   Anda — data 100% di tangan Anda. Panduan:
   <https://docs.rapikas.web.id/pasang/sendiri/>
3. **Dipasangkan** — tidak mau repot? Hubungi rapikas@agung.my.id.

### Pasang sendiri dengan Docker (ringkas)

```bash
mkdir rapikas && cd rapikas
curl -fsSLO https://raw.githubusercontent.com/agungmyid-git/rapikas/main/compose.yaml
curl -fsSL  https://raw.githubusercontent.com/agungmyid-git/rapikas/main/.env.mandiri.contoh -o .env
# isi .env: APP_KEY, DB_PASSWORD, MARIADB_ROOT_PASSWORD (lihat komentar di dalamnya)
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show   # salin ke APP_KEY
docker compose up -d
docker compose exec app php artisan rapikas:pasang             # akun pengelola
```

Buka <http://localhost:8080>.

### Memasang untuk pengembangan

Yang diperlukan: PHP 8.3+, Composer, Node 20+, dan MySQL 8 atau MariaDB.

```bash
composer install
npm install && npm run build

cp .env.example .env
php artisan key:generate
# atur DB_HOST, DB_USERNAME, DB_PASSWORD di .env

php artisan rapikas:pasang          # basis data pusat + akun pengelola
php artisan rapikas:daftar-usaha    # UMKM pertama
php artisan serve --port=8090
```

Buka <http://localhost:8090>, masuk, lalu mulai dari menu **Kas & Bank**.

Untuk mencoba dengan data contoh sebulan penuh:

```bash
php artisan rapikas:daftar-usaha --nama="Toko Contoh" --pemilik=surel@anda --contoh
```

---

## Bagaimana data antar usaha dipisahkan

Tiap UMKM mendapat **basis data sendiri** — `rapikas_u_nama_usaha`. Tabel
pembukuan tidak punya kolom penanda pemilik sama sekali, sebab tabel milik usaha
yang berbeda memang tidak pernah bertemu dalam satu kueri.

Yang ada di basis data bersama hanyalah daftar usaha dan akun pengguna, supaya
satu orang yang memegang beberapa usaha cukup memakai satu kata sandi.

Berkas lampiran mengikuti cara yang sama: tiap usaha punya direktorinya
sendiri, dan berkasnya hanya bisa dibuka dari dalam pembukuan usaha itu — tidak
ada alamat langsung yang bisa ditebak dari luar.

Akibatnya, satu UMKM bisa dipulihkan dari cadangan atau diserahkan datanya
tanpa menyentuh usaha lain sama sekali.

---

## Perawatan

```bash
php artisan rapikas:periksa          # memeriksa keseimbangan pembukuan
php artisan rapikas:cadangkan        # basis data dan berkas lampiran semua usaha
php artisan rapikas:migrasi-usaha    # setelah memperbarui versi
```

`rapikas:periksa` membandingkan enam pasang angka yang dihitung lewat jalan
berbeda — buku besar, neraca, persediaan, piutang, utang. Kalau semuanya cocok,
pembukuannya sehat. Jalankan sebelum menyerahkan laporan kepada siapa pun.

Rekonsiliasi bank melengkapinya dari sisi lain: pemeriksaan itu membandingkan
angka RapiKas dengan angka RapiKas sendiri, sedangkan rekonsiliasi
membandingkannya dengan lembar rekening koran dari bank — satu-satunya sumber
di luar sistem ini.

---

## Catatan

RapiKas membantu menyusun pembukuan dan menghitung pajak terutang. Ia bukan
pengganti SPT: pelaporan pajaknya tetap lewat DJP Online. Angka yang dihasilkan
sistem sebaiknya diperiksa bersama konsultan pajak sebelum dilaporkan, terutama
pada tahun pertama pemakaian.

Warna sistemnya mengikuti logo RapiKas: biru untuk kerangka, hijau ditahan
hanya untuk hal yang berarti uang masuk dan urusan yang beres — penerimaan kas,
faktur lunas, laba bersih positif. Dengan begitu warna hijau di layar selalu
berarti sesuatu.

Dikembangkan dengan Laravel 13, Tailwind CSS 4, dan Alpine.js.

---

## Lisensi dan atribusi

RapiKas adalah perangkat lunak bebas di bawah **GNU Affero General Public
License v3.0** (`LICENSE`) dengan **syarat tambahan atribusi** (`ATRIBUSI.md`):
baris "© dikembangkan oleh agung.my.id" dan tautan **Beri Dukungan** wajib
tetap tampil di setiap salinan dan turunannya. Nama dan logo RapiKas diatur
`MEREK.md`.

Menjalankan versi ubahan sebagai layanan daring bagi orang lain mewajibkan
Anda membuka kode sumber ubahan itu (AGPL Pasal 13).

## Dukung RapiKas

RapiKas dibagikan cuma-cuma sebagai kontribusi sosial untuk UMKM Indonesia.
Kalau bermanfaat bagi usaha Anda, dukung pengembangannya:

[![Beri Dukungan di Saweria](https://img.shields.io/badge/%E2%99%A5%20Beri%20Dukungan-Saweria-ec4899?style=for-the-badge)](https://saweria.co/agungmyid)

Hak cipta © 2026 [agung.my.id](https://agung.my.id).
