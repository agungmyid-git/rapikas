// Komponen Alpine "bacaNota": foto nota → isian formulir kas, tanpa AI.
//
// Seluruh pembacaan terjadi di browser (Tesseract, WebAssembly). Foto tidak
// dikirim ke mana pun selain sebagai lampiran transaksi saat disimpan.
// Mesin OCR (~5 MB) baru diunduh ketika pengguna benar-benar memilih foto.
import { urai, uraiBaris, uraiLabel, cocokkanKontak, cariJumlahBarang } from './pengurai.js';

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
    mengisi: false,
    jenis: opsi.jenis || 'keluar',
    kontak: opsi.kontak || [],
    saranAkun: opsi.saranAkun || {},

    mode: opsi.mode || 'kas',            // kas | pembelian | penjualan | jurnal | pembayaran | retur | aset | stok | saldo | barang
    barang: opsi.barang || [],

    /** Formulir tempat kotak foto ini berada; semua isian dicari di sana. */
    cakupan() {
        return this.$root.closest('form') || this.$root;
    },

    init() {
        const form = this.cakupan();
        const kontak = form.querySelector('#kontak_id');
        kontak?.addEventListener('change', () => this.sarankanAkun());
        form.addEventListener('input', (e) => this.lepasSorot(e.target));
        form.addEventListener('change', (e) => { if (e.target.id !== 'kontak_id') this.lepasSorot(e.target); });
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
            const el = this.cakupan().querySelector(`#${id}`);
            if (!el || nilai === null || nilai === undefined || nilai === '') return;
            el.value = nilai;
            // Beri tahu kolom uang (pemisah ribuan) dan Alpine bahwa nilainya berubah.
            this.mengisi = true;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
            this.mengisi = false;
            el.classList.add(...SOROT);
            this.terisi.push(label);
        };
        const kosong = (id) => !this.cakupan().querySelector(`#${id}`)?.value;

        if (this.mode === 'barang') {
            // Label harga / kemasan. Hanya kolom yang masih kosong (atau harga nol).
            const label = uraiLabel(this.teks);
            const nol = (id) => !(Number(this.cakupan().querySelector(`#${id}`)?.value) > 0);
            if (label.nama && kosong('nama')) atur('nama', label.nama, 'nama');
            if (label.harga && nol('harga_jual')) atur('harga_jual', label.harga, 'harga jual');
            if (label.barcode && kosong('barcode')) atur('barcode', label.barcode, 'barcode');
            if (label.satuan) atur('satuan', label.satuan, 'satuan');
        } else if (this.mode === 'saldo') {
            // Daftar barang di rak: jumlah dan nilai modal per barang yang dikenali.
            const dariBaris = new Map(uraiBaris(this.teks, this.barang).filter((b) => b.barang_id)
                .map((b) => [String(b.barang_id), b]));
            const baris = [];
            for (const g of this.barang) {
                const r = dariBaris.get(String(g.id));
                const qty = cariJumlahBarang(this.teks, g) ?? r?.qty ?? null;
                const nilai = r ? Math.round(r.qty * r.harga * 100) / 100 : null;
                if (qty !== null || nilai !== null) baris.push({ barang_id: g.id, qty, nilai });
            }
            if (baris.length) {
                window.dispatchEvent(new CustomEvent('nota-baris', { detail: { baris } }));
                this.terisi.push(`${baris.length} barang`);
            }
        } else if (this.mode === 'stok') {
            // Lembar stok opname: jumlah fisik barang ini saja.
            const jumlah = this.barang[0] ? cariJumlahBarang(this.teks, this.barang[0]) : null;
            if (jumlah !== null) atur('qty_fisik', jumlah, 'jumlah fisik');
            if (hasil.tanggal) atur('sesuai_tanggal', hasil.tanggal, 'tanggal hitung');
            if (kosong('sesuai_ket')) {
                atur('sesuai_ket', hasil.nomor ? `Hasil stok opname, lembar ${hasil.nomor}` : 'Hasil stok opname', 'keterangan');
            }
        } else if (this.mode === 'aset') {
            if (hasil.total) atur('harga_perolehan', hasil.total, 'harga perolehan');
            if (hasil.tanggal) atur('tanggal_perolehan', hasil.tanggal, 'tanggal perolehan');
            // Nama aset hanya diambil bila notanya berisi satu barang — kalau lebih,
            // tidak jelas yang mana asetnya.
            const baris = uraiBaris(this.teks);
            if (baris.length === 1 && kosong('nama')) atur('nama', baris[0].deskripsi, 'nama aset');
            if (kosong('keterangan') && (hasil.toko || hasil.nomor)) {
                const teks = [hasil.toko && `Dibeli di ${hasil.toko}`, hasil.nomor && `nota ${hasil.nomor}`].filter(Boolean).join(', ');
                atur('keterangan', teks, 'keterangan');
            }
        } else if (this.mode === 'retur') {
            // Hanya barang yang cocok dengan baris dokumen asal; jumlahnya saja yang dipakai.
            const baris = uraiBaris(this.teks, this.barang).filter((b) => b.barang_id);
            if (baris.length) {
                window.dispatchEvent(new CustomEvent('nota-baris', { detail: { baris } }));
                this.terisi.push(`jumlah ${baris.length} barang`);
            }
            if (hasil.nomor && kosong('alasan')) atur('alasan', `Sesuai nota retur ${hasil.nomor}`, 'alasan');
        } else if (this.modeBaris()) {
            const baris = uraiBaris(this.teks, this.barang);
            if (baris.length || hasil.total) {
                window.dispatchEvent(new CustomEvent('nota-baris', {
                    detail: { baris, total: hasil.total, keterangan: hasil.toko },
                }));
                this.terisi.push(baris.length ? `${baris.length} baris barang` : 'satu baris senilai total');
            }
        } else if (this.mode === 'jurnal') {
            // Total masuk ke debit baris pertama dan kredit baris kedua — hanya bila
            // belum ada angka sama sekali. Akunnya tetap dipilih pengguna.
            const angka = [...this.cakupan().querySelectorAll('input[name$="[debit]"], input[name$="[kredit]"]')];
            if (hasil.total && angka.every((el) => !(Number(el.value) > 0))) {
                window.dispatchEvent(new CustomEvent('nota-jumlah', { detail: { total: hasil.total } }));
                this.terisi.push('jumlah debit & kredit');
            }
        } else if (hasil.total) {
            atur('jumlah', hasil.total, 'jumlah');
        }
        if (hasil.tanggal) atur('tanggal', hasil.tanggal, 'tanggal');
        if (hasil.nomor && kosong('referensi')) atur('referensi', hasil.nomor, 'no. bukti');

        const kontak = cocokkanKontak(this.teks, this.kontak);
        if (kontak && kosong('kontak_id')) {
            atur('kontak_id', String(kontak.id), 'pihak terkait');
            this.sarankanAkun();
        }

        if (this.mode === 'kas' && this.jenis === 'transfer') {
            // Di bukti transfer, nama di kepala struk adalah nama bank — bukan pihak lawan.
            if (kosong('keterangan')) {
                atur('keterangan', hasil.nomor ? `Pindah dana, bukti ${hasil.nomor}` : 'Pindah dana antar tempat uang', 'keterangan');
            }
        } else if (kosong('keterangan')) {
            // Di nota penjualan, nama di kepala nota biasanya nama usaha sendiri; di
            // bukti transfer, nama bank. Keterangan hanya diisi bila kontaknya dikenali.
            const hanyaKontak = this.mode === 'penjualan' || this.mode === 'pembayaran';
            const nama = hanyaKontak ? kontak?.nama : (kontak?.nama || hasil.toko);
            const awalan = {
                pembelian: 'Pembelian dari ',
                penjualan: 'Penjualan ke ',
                jurnal: 'Sesuai nota ',
                pembayaran: this.jenis === 'masuk' ? 'Pembayaran dari ' : 'Pembayaran ke ',
            }[this.mode] ?? (this.jenis === 'masuk' ? 'Diterima dari ' : 'Belanja di ');
            if (nama) atur('keterangan', awalan + nama, 'keterangan');
        }

        // Pembayaran: bagikan jumlahnya ke faktur terlama, bila belum dibagi.
        if (this.mode === 'pembayaran' && hasil.total) {
            window.dispatchEvent(new CustomEvent('nota-bayar', { detail: { total: hasil.total } }));
        }

        if (this.terisi.length) {
            this.status = 'selesai';
            this.pesan = `Terisi dari foto: ${this.terisi.join(', ')}. Periksa yang ditandai kuning sebelum menyimpan.`;
        } else {
            this.status = 'gagal';
            this.pesan = 'Tidak ada angka atau tanggal yang terbaca jelas. Isi manual; fotonya tetap dilampirkan.';
        }
    },

    /** Formulir berbaris (pembelian/penjualan): hasilnya dikirim sebagai baris, bukan satu jumlah. */
    modeBaris() {
        return this.mode === 'pembelian' || this.mode === 'penjualan';
    },

    // "Ingat pemasok/pelanggan": akun yang terakhir dipakai untuk kontak ini.
    sarankanAkun() {
        const kontak = this.cakupan().querySelector('#kontak_id')?.value;
        const saran = this.saranAkun[kontak];
        if (this.modeBaris()) {
            // Baris bebas (bukan barang dagangan) yang akunnya masih kosong.
            if (saran) window.dispatchEvent(new CustomEvent('nota-akun', { detail: { akun: saran } }));
            return;
        }
        const akun = this.cakupan().querySelector('#akun_lawan_id');
        if (!akun || !saran || akun.value) return;
        if (![...akun.options].some((o) => o.value === String(saran))) return;
        akun.value = String(saran);
        akun.classList.add(...SOROT);
        if (!this.terisi.includes('untuk apa')) this.terisi.push('untuk apa');
    },

    lepasSorot(el) {
        if (this.mengisi) return;
        el?.classList?.remove(...SOROT);
    },
});
