// Komponen Alpine "bacaNota": foto nota → isian formulir kas, tanpa AI.
//
// Seluruh pembacaan terjadi di browser (Tesseract, WebAssembly). Foto tidak
// dikirim ke mana pun selain sebagai lampiran transaksi saat disimpan.
// Mesin OCR (~5 MB) baru diunduh ketika pengguna benar-benar memilih foto.
import { urai, cocokkanKontak } from './pengurai.js';

const SISI_MAKS = 2000;          // piksel; cukup untuk OCR, berkas tetap di bawah batas lampiran
const MUTU_JPEG = 0.85;
const SOROT = ['ring-2', 'ring-amber-300', 'bg-amber-50'];

async function perkecil(berkas) {
    const gambar = await createImageBitmap(berkas, { imageOrientation: 'from-image' });
    const skala = Math.min(1, SISI_MAKS / Math.max(gambar.width, gambar.height));
    const kanvas = document.createElement('canvas');
    kanvas.width = Math.round(gambar.width * skala);
    kanvas.height = Math.round(gambar.height * skala);
    kanvas.getContext('2d').drawImage(gambar, 0, 0, kanvas.width, kanvas.height);
    gambar.close?.();
    const blob = await new Promise((r) => kanvas.toBlob(r, 'image/jpeg', MUTU_JPEG));
    const nama = berkas.name.replace(/\.[^.]+$/, '') + '.jpg';
    return new File([blob], nama, { type: 'image/jpeg' });
}

export default (opsi = {}) => ({
    status: 'siap',          // siap | memuat | membaca | selesai | gagal
    progres: 0,
    pesan: '',
    teks: '',
    terisi: [],
    jenis: opsi.jenis || 'keluar',
    kontak: opsi.kontak || [],
    saranAkun: opsi.saranAkun || {},

    init() {
        const kontak = this.$root.querySelector('#kontak_id');
        kontak?.addEventListener('change', () => this.sarankanAkun());
        this.$root.addEventListener('input', (e) => this.lepasSorot(e.target));
        this.$root.addEventListener('change', (e) => { if (e.target.id !== 'kontak_id') this.lepasSorot(e.target); });
    },

    async pilih(event) {
        const input = event.target;
        let berkas = input.files?.[0];
        if (!berkas) return;

        this.teks = '';
        this.pesan = '';

        // PDF tidak dibaca; tetap ikut tersimpan sebagai lampiran.
        if (!berkas.type.startsWith('image/')) {
            this.status = 'siap';
            this.pesan = 'Berkas ini akan dilampirkan. Isian hanya bisa dibaca otomatis dari foto.';
            return;
        }

        try {
            berkas = await perkecil(berkas);
            const dt = new DataTransfer();
            dt.items.add(berkas);
            input.files = dt.files;      // yang diunggah = versi kecil
        } catch {
            // Browser lama: pakai berkas aslinya.
        }

        this.status = 'memuat';
        this.progres = 0;

        let pekerja;
        try {
            const { createWorker } = await import('tesseract.js');
            const dasar = `${window.location.origin}/build/ocr`;
            pekerja = await createWorker('ind', 1, {
                workerPath: `${dasar}/worker.min.js`,
                corePath: `${dasar}/inti`,
                langPath: `${dasar}/bahasa`,
                workerBlobURL: false,
                logger: (m) => {
                    if (m.status === 'recognizing text') {
                        this.status = 'membaca';
                        this.progres = Math.round((m.progress || 0) * 100);
                    }
                },
            });
            this.status = 'membaca';
            const { data } = await pekerja.recognize(berkas);
            this.teks = data.text || '';
            this.isi(urai(this.teks));
        } catch (e) {
            console.error(e);
            this.status = 'gagal';
            this.pesan = 'Foto tidak dapat dibaca. Isi formulir secara manual; fotonya tetap dilampirkan.';
        } finally {
            await pekerja?.terminate();
        }
    },

    isi(hasil) {
        this.terisi = [];
        const atur = (id, nilai, label) => {
            const el = this.$root.querySelector(`#${id}`);
            if (!el || nilai === null || nilai === undefined || nilai === '') return;
            el.value = nilai;
            el.classList.add(...SOROT);
            this.terisi.push(label);
        };
        const kosong = (id) => !this.$root.querySelector(`#${id}`)?.value;

        if (hasil.total) atur('jumlah', hasil.total, 'jumlah');
        if (hasil.tanggal) atur('tanggal', hasil.tanggal, 'tanggal');
        if (hasil.nomor && kosong('referensi')) atur('referensi', hasil.nomor, 'no. bukti');

        const kontak = cocokkanKontak(this.teks, this.kontak);
        if (kontak && kosong('kontak_id')) {
            atur('kontak_id', String(kontak.id), 'pihak terkait');
            this.sarankanAkun();
        }

        if (kosong('keterangan')) {
            const nama = kontak?.nama || hasil.toko;
            if (nama) atur('keterangan', (this.jenis === 'masuk' ? 'Diterima dari ' : 'Belanja di ') + nama, 'keterangan');
        }

        if (this.terisi.length) {
            this.status = 'selesai';
            this.pesan = `Terisi dari foto: ${this.terisi.join(', ')}. Periksa yang ditandai kuning sebelum menyimpan.`;
        } else {
            this.status = 'gagal';
            this.pesan = 'Tidak ada angka atau tanggal yang terbaca jelas. Isi manual; fotonya tetap dilampirkan.';
        }
    },

    // "Ingat pemasok": akun yang terakhir dipakai untuk kontak ini.
    sarankanAkun() {
        const kontak = this.$root.querySelector('#kontak_id')?.value;
        const akun = this.$root.querySelector('#akun_lawan_id');
        const saran = this.saranAkun[kontak];
        if (!akun || !saran || akun.value) return;
        if (![...akun.options].some((o) => o.value === String(saran))) return;
        akun.value = String(saran);
        akun.classList.add(...SOROT);
        if (!this.terisi.includes('untuk apa')) this.terisi.push('untuk apa');
    },

    lepasSorot(el) {
        el?.classList?.remove(...SOROT);
    },
});
