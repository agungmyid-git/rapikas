-- Hak untuk basis data per usaha.
--
-- Image MariaDB hanya memberi pengguna aplikasi hak atas satu basis data:
-- yang disebut MARIADB_DATABASE, yaitu rapikas_pusat. Itu cukup untuk aplikasi
-- biasa, tetapi RapiKas membuat satu basis data baru untuk setiap UMKM yang
-- mendaftar. Tanpa hak di bawah ini, "Buat pembukuannya" gagal dengan
--
--   Access denied for user 'rapikas'@'%' to database 'rapikas_u_<slug>'
--
-- dan gejalanya menyesatkan: barisnya tetap tercatat di daftar usaha, tetapi
-- basis datanya tidak pernah ada, sehingga pengguna dikembalikan ke formulir
-- seolah tidak terjadi apa-apa. Usaha yatim menumpuk tiap kali dicoba.
--
-- Polanya dibatasi pada awalan rapikas_u_ — bukan *.* — supaya pengguna
-- aplikasi tidak berkuasa atas basis data lain di server yang sama. Garis
-- miring terbalik di depan garis bawah menjadikannya harfiah, bukan jokernya
-- LIKE; tanpa itu polanya juga akan cocok dengan nama lain yang tidak
-- dimaksudkan.
--
-- Berkas ini dijalankan MariaDB hanya saat volume dibuat pertama kali. Untuk
-- basis data yang sudah terlanjur ada, jalankan isinya sekali secara manual.

GRANT ALL PRIVILEGES ON `rapikas\_u\_%`.* TO 'rapikas'@'%';
FLUSH PRIVILEGES;
