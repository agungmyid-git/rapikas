// Menyalin berkas mesin OCR (Tesseract) ke public/build/ocr sesudah `vite build`.
//
// Mesin OCR berjalan di browser pengguna. Berkasnya disajikan dari server
// RapiKas sendiri, bukan dari CDN: foto nota tidak pernah dikirim ke mana pun,
// dan halaman tidak bergantung pada pihak ketiga.
//
// Dijalankan oleh `npm run build` (lihat package.json), termasuk di tahap
// "assets" Dockerfile, sehingga ikut terbawa bersama public/build.
import { copyFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const tujuan = join(process.cwd(), 'public', 'build', 'ocr');

const dir = (paket) => dirname(require.resolve(`${paket}/package.json`));
const tesseract = dir('tesseract.js');
const inti = dir('tesseract.js-core');
const bahasa = dir('@tesseract.js-data/ind');

const salin = (dari, ke) => {
    mkdirSync(dirname(ke), { recursive: true });
    copyFileSync(dari, ke);
};

salin(join(tesseract, 'dist', 'worker.min.js'), join(tujuan, 'worker.min.js'));

// Tiga varian inti LSTM; browser memilih sendiri sesuai dukungan SIMD-nya
// dan hanya mengunduh satu.
for (const varian of ['tesseract-core-lstm', 'tesseract-core-simd-lstm', 'tesseract-core-relaxedsimd-lstm']) {
    salin(join(inti, `${varian}.wasm.js`), join(tujuan, 'inti', `${varian}.wasm.js`));
}

// Model bahasa Indonesia versi best_int: kecil (~1,2 MB) dan cukup teliti untuk nota.
salin(join(bahasa, '4.0.0_best_int', 'ind.traineddata.gz'), join(tujuan, 'bahasa', 'ind.traineddata.gz'));

console.log('Aset OCR disalin ke public/build/ocr');
