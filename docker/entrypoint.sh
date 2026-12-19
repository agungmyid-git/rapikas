#!/bin/sh
# Disiapkan tiap container menyala, bukan sekali saat image dibangun.
set -e

echo "[rapikas] Menunggu basis data siap"
# MySQL butuh waktu menyalakan diri, dan container app hampir selalu siap lebih
# dulu. Tanpa menunggu, migrasi gagal pada percobaan pertama lalu container
# berulang — terlihat seperti kerusakan padahal hanya soal urutan.
tunggu=0
until php -r '
    $h = getenv("DB_HOST") ?: "db";
    $u = getenv("DB_USERNAME");
    $p = getenv("DB_PASSWORD");
    try { new PDO("mysql:host=$h", $u, $p); exit(0); } catch (Throwable $e) { exit(1); }
' 2>/dev/null; do
    tunggu=$((tunggu + 2))
    if [ "$tunggu" -gt 120 ]; then
        echo "[rapikas] GAGAL: basis data tidak siap setelah 120 detik" >&2
        exit 1
    fi
    sleep 2
done
echo "[rapikas] Basis data siap setelah ${tunggu} detik"

# Tautan public/storage dibuat ulang tiap kali. Berkas unggahan — logo usaha,
# lampiran — hidup di volume, sedangkan public/ ikut di dalam image, sehingga
# tautannya hilang setiap image dibangun ulang. Di Windows tautan itu bahkan
# tersalin sebagai direktori berisi salinan mati yang menutupi tautan aslinya.
if [ ! -L /app/public/storage ]; then
    echo "[rapikas] Membuat tautan public/storage"
    rm -rf /app/public/storage
    php artisan storage:link
fi

# Jalur dan koneksinya disebut tegas. Migrasi RapiKas tidak berada di
# database/migrations melainkan dipisah menjadi pusat/ dan tenant/, sehingga
# `migrate` polos tidak menemukan satu berkas pun — dan diam saja seolah tidak
# ada yang perlu dikerjakan. Gejalanya baru muncul jauh kemudian sebagai
# "Table 'sessions' doesn't exist" pada permintaan pertama.
echo "[rapikas] Menjalankan migrasi basis data pusat"
php artisan migrate --force --database=pusat --path=database/migrations/pusat

# Tiap usaha punya basis datanya sendiri, jadi satu berkas migrasi baru harus
# dijalankan sebanyak jumlah usaha. Perintah ini tidak berhenti pada usaha yang
# gagal — berhenti di tengah akan meninggalkan sebagian usaha berskema lama
# tanpa ada yang tahu yang mana.
echo "[rapikas] Menjalankan migrasi tiap usaha"
php artisan rapikas:migrasi-usaha || echo "[rapikas] PERINGATAN: ada usaha yang migrasinya gagal, periksa keluarannya"

echo "[rapikas] Menyusun cache konfigurasi, rute, dan tampilan"
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
