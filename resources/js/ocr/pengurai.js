// Mengurai teks hasil OCR nota/kuitansi menjadi isian formulir.
//
// Murni aturan, tanpa AI: mencari total, tanggal, nomor bukti, dan nama toko.
// Hasilnya hanya usulan — pengguna selalu memeriksa sebelum menyimpan.

const BULAN = {
    jan: 1, januari: 1, january: 1,
    feb: 2, februari: 2, pebruari: 2, february: 2,
    mar: 3, maret: 3, march: 3,
    apr: 4, april: 4,
    mei: 5, may: 5,
    jun: 6, juni: 6, june: 6,
    jul: 7, juli: 7, july: 7,
    agu: 8, agt: 8, ags: 8, agus: 8, agustus: 8, aug: 8, august: 8,
    sep: 9, sept: 9, september: 9,
    okt: 10, oktober: 10, oct: 10, october: 10,
    nov: 11, nop: 11, november: 11, nopember: 11,
    des: 12, desember: 12, dec: 12, december: 12,
};

// Kata yang menandai baris total, dari yang paling meyakinkan.
const KATA_TOTAL = [
    /grand\s*total/i,
    /total\s*(bayar|belanja|tagihan|harga|pembayaran|akhir)/i,
    /jumlah\s*(bayar|tagihan|total)/i,
    /\btotal\b/i,
    /\bjumlah\b/i,
    /\bnetto?\b/i,
    /\btagihan\b/i,
];

// Baris yang memuat angka tetapi bukan total yang dibayar.
const BUKAN_TOTAL = /sub\s*-?\s*total|tunai|cash|kembali|change|diskon|discount|hemat|potongan|dpp|ppn|pajak|tax|poin|point|qty|item|kuantitas|telp|tel\b|phone|hp\b|wa\b|npwp|no\.?\s*rek|kartu|card|tanggal|tgl|jam|waktu/i;

/** "Rp 1.250.000,00" → 1250000; "28,500" → 28500. null bila bukan angka uang. */
export function angka(teks) {
    let s = String(teks).replace(/rp\.?/gi, '').replace(/\s+/g, '');
    s = s.replace(/[oO](?=\d)|(?<=\d)[oO]/g, '0');        // O yang terbaca sebagai nol
    s = s.replace(/[^\d.,-]/g, '');
    if (!/\d/.test(s)) return null;

    // Dua digit di ujung sesudah pemisah = sen (",00" / ".00"), bila sisanya
    // tanpa pemisah atau berakhir kelompok ribuan: "12500,00", "1.250.000,00".
    const sen = s.match(/^(.*\d)[.,](\d{2})$/);
    if (sen && (!/[.,]/.test(sen[1]) || /[.,]\d{3}$/.test(sen[1]))) s = sen[1];

    s = s.replace(/[.,]/g, '');
    const n = parseInt(s, 10);
    return Number.isFinite(n) && n > 0 ? n : null;
}

/** Semua angka uang di satu baris (minimal 3 digit, supaya nomor kecil tidak ikut). */
function angkaDiBaris(baris) {
    const cocok = baris.match(/(?:rp\.?\s*)?\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{2})?|(?:rp\.?\s*)?(?<![\d.,])\d{3,9}(?![\d])(?:[.,]\d{2})?/gi) || [];
    return cocok.map(angka).filter((n) => n !== null && n >= 100);
}

export function cariTotal(barisan) {
    for (const pola of KATA_TOTAL) {
        for (let i = 0; i < barisan.length; i++) {
            const b = barisan[i];
            if (!pola.test(b) || BUKAN_TOTAL.test(b)) continue;
            let nilai = angkaDiBaris(b);
            // Angka kadang turun ke baris berikutnya.
            if (!nilai.length && barisan[i + 1]) nilai = angkaDiBaris(barisan[i + 1]);
            if (nilai.length) return nilai[nilai.length - 1];
        }
    }

    // Tanpa kata kunci: ambil angka terbesar yang bukan uang tunai/kembalian.
    const semua = barisan.filter((b) => !BUKAN_TOTAL.test(b)).flatMap(angkaDiBaris);
    return semua.length ? Math.max(...semua) : null;
}

function tanggalSah(t, b, h) {
    if (t < 100) t += 2000;
    if (t < 2000 || b < 1 || b > 12 || h < 1 || h > 31) return null;
    const d = new Date(Date.UTC(t, b - 1, h));
    if (d.getUTCMonth() !== b - 1) return null;
    // Nota dari masa depan, atau lebih tua dari ±13 bulan, hampir pasti salah baca.
    if (d.getTime() > Date.now() + 2 * 86400000) return null;
    if (d.getTime() < Date.now() - 400 * 86400000) return null;
    return `${t}-${String(b).padStart(2, '0')}-${String(h).padStart(2, '0')}`;
}

export function cariTanggal(teks) {
    let m;
    // 2026-12-19
    if ((m = teks.match(/\b(20\d{2})[-/.](\d{1,2})[-/.](\d{1,2})\b/))) {
        const r = tanggalSah(+m[1], +m[2], +m[3]);
        if (r) return r;
    }
    // 19/12/2026, 19-12-26, 19.12.2026
    const pola = /\b(\d{1,2})[-/.](\d{1,2})[-/.](\d{2,4})\b/g;
    while ((m = pola.exec(teks))) {
        const r = tanggalSah(+m[3], +m[2], +m[1]);
        if (r) return r;
    }
    // 19 Des 2026, 19-Dec-26
    const nama = /\b(\d{1,2})[\s\-.]*([a-z]{3,9})[\s\-.,]*(\d{2,4})\b/gi;
    while ((m = nama.exec(teks))) {
        const b = BULAN[m[2].toLowerCase()];
        if (!b) continue;
        const r = tanggalSah(+m[3], b, +m[1]);
        if (r) return r;
    }
    return null;
}

export function cariNomor(barisan) {
    const pola = /\b(?:no\.?\s*(?:nota|faktur|invoice|struk|transaksi|trx|bukti|ref(?:erensi)?)?|nota|faktur|invoice|inv|struk|trx|ref(?:erensi)?|receipt)\s*[.:#]?\s*([A-Z0-9][A-Z0-9/\-.]{2,30})/i;
    for (const b of barisan) {
        const m = b.match(pola);
        if (m && /\d/.test(m[1])) return m[1].replace(/[.\-/]+$/, '');
    }
    return null;
}

const BUKAN_NAMA = /^(kuitansi|kwitansi|receipt|bukti|jl|jln|jalan|telp|tel|phone|hp|wa|npwp|no|tanggal|tgl|kasir|cashier|struk|nota|faktur|invoice|www|http)\b/i;

export function cariToko(barisan) {
    for (const b of barisan.slice(0, 5)) {
        const bersih = b.replace(/[^A-Za-z0-9&.'\- ]/g, ' ').replace(/\s+/g, ' ').trim();
        const huruf = (bersih.match(/[A-Za-z]/g) || []).length;
        if (huruf < 3 || BUKAN_NAMA.test(bersih)) continue;
        if (huruf / bersih.length < 0.5) continue;
        return bersih.slice(0, 60);
    }
    return null;
}

/** Normalisasi nama untuk dicocokkan: huruf kecil, tanpa tanda baca dan badan usaha. */
export function normalNama(s) {
    return String(s).toLowerCase()
        .replace(/\b(pt|cv|ud|tb|toko|tk|apotek|warung|wr|kopkar|koperasi)\b\.?/g, ' ')
        .replace(/[^a-z0-9]+/g, ' ').trim();
}

/** Kontak yang namanya muncul di nota. Nama terpanjang menang. */
export function cocokkanKontak(teks, daftarKontak) {
    const isi = ` ${normalNama(teks)} `;
    let terbaik = null;
    for (const k of daftarKontak) {
        const n = normalNama(k.nama);
        if (n.length < 3) continue;
        if (isi.includes(` ${n} `) && (!terbaik || n.length > normalNama(terbaik.nama).length)) terbaik = k;
    }
    return terbaik;
}

export function urai(teks) {
    const barisan = teks.split(/\r?\n/).map((b) => b.trim()).filter(Boolean);
    return {
        total: cariTotal(barisan),
        tanggal: cariTanggal(teks),
        nomor: cariNomor(barisan),
        toko: cariToko(barisan),
    };
}

// ------------------------------------------------------------ baris barang

const SATUAN = /^(x|pcs|pc|sak|kg|gr|g|ons|buah|bh|unit|ltr|liter|l|rit|dus|pak|pack|lusin|m|btg|batang|lbr|lembar|roll|set|kotak|box|botol|btl|ikat|karung|krg|zak|biji|bks|bungkus|sachet|saset|renceng|rcg|tablet|strip|kaleng|klg|cup|gelas|porsi|lembar|pasang|psg|rim|meter|ekor|sisir|tandan)$/i;
const BUKAN_BARIS = /^(no|nota|faktur|invoice|kasir|cashier|npwp|jl|jln|jalan|tgl|tanggal|telp|hp)\b/i;

/** "650.000" atau "10" → angka; kuantitas kecil tanpa pemisah juga diterima. */
function angkaLonggar(t) {
    if (/^\d{1,4}$/.test(t)) return parseInt(t, 10);
    if (/^\d{10,}$/.test(t)) return null;          // nomor pelanggan/telepon, bukan uang
    return angka(t);
}

/**
 * Baris barang dari teks nota: "SEMEN 10 SAK 650.000", "AQUA 600ML 2 3.500 7.000".
 * Yang diambil hanya baris sebelum baris total; yang tidak meyakinkan dilewati.
 *
 * @return {Array<{deskripsi: string, qty: number, harga: number, barang_id: (number|string)}>}
 */
export function uraiBaris(teks, daftarBarang = []) {
    const barisan = teks.split(/\r?\n/).map((b) => b.trim()).filter(Boolean);
    const hasil = [];

    for (const b of barisan) {
        if (KATA_TOTAL.some((p) => p.test(b)) && !/sub\s*-?\s*total/i.test(b)) break;
        if (BUKAN_TOTAL.test(b) || BUKAN_BARIS.test(b) || /sub\s*-?\s*total/i.test(b)) continue;
        if (b.includes(':')) continue;               // "HARGA JUAL : 22.500" = label ringkasan, bukan barang

        // Pisahkan blok angka (dan satuan) di ujung baris dari deskripsinya.
        const token = b.split(/\s+/);
        const ujung = [];
        while (token.length && (/^(rp\.?)?[\d.,]+$/i.test(token[token.length - 1]) || /^rp\.?$/i.test(token[token.length - 1]) || SATUAN.test(token[token.length - 1]))) {
            ujung.unshift(token.pop());
        }
        const deskripsi = token.join(' ').replace(/[^A-Za-z0-9&.'/\- ]/g, '').trim();
        const angkaUjung = ujung.filter((t) => !SATUAN.test(t) && !/^rp\.?$/i.test(t)).map((t) => angkaLonggar(t.replace(/^rp\.?/i, ''))).filter((n) => n !== null);

        if ((deskripsi.match(/[A-Za-z]/g) || []).length < 3 || !angkaUjung.length) continue;
        const nilai = angkaUjung[angkaUjung.length - 1];
        if (nilai < 100) continue;

        let qty = 1;
        let harga = nilai;
        if (angkaUjung.length >= 3) {
            const [q, h] = angkaUjung;
            if (q > 0 && Math.abs(q * h - nilai) <= Math.max(1, nilai * 0.01)) { qty = q; harga = h; }
        } else if (angkaUjung.length === 2) {
            const [a] = angkaUjung;
            if (a > 0 && a < 1000 && Number.isInteger(nilai / a)) { qty = a; harga = nilai / a; }
        }

        const cocok = cocokkanBarang(deskripsi, daftarBarang);
        hasil.push({ deskripsi: deskripsi.slice(0, 200), qty, harga, barang_id: cocok ? cocok.id : '' });
    }

    return hasil;
}

/** Barang yang nama/kodenya muncul di deskripsi baris. Nama terpanjang menang. */
export function cocokkanBarang(deskripsi, daftarBarang) {
    const isi = ` ${normalNama(deskripsi)} `;
    let terbaik = null;
    for (const g of daftarBarang) {
        for (const calon of [g.nama, g.kode]) {
            const n = normalNama(calon || '');
            if (n.length < 3) continue;
            if ((isi.includes(` ${n} `) || ` ${n} `.includes(isi)) && (!terbaik || n.length > terbaik.panjang)) {
                terbaik = { id: g.id, panjang: n.length };
            }
        }
    }
    return terbaik;
}

/** "12" → 12, "2,5" → 2.5, "1.250" → 1250. Jumlah barang, bukan uang. */
function angkaJumlah(t) {
    if (/^\d{1,3}(\.\d{3})+$/.test(t)) return parseInt(t.replace(/\./g, ''), 10);
    if (/^\d+([.,]\d+)?$/.test(t)) return parseFloat(t.replace(',', '.'));
    return null;
}

/**
 * Jumlah hasil hitung untuk satu barang dari lembar stok opname:
 * "JERUK MEDAN 42 KG" → 42. Diambil angka pertama sesudah nama (atau kodenya).
 *
 * @param {{nama: string, kode?: string}} barang
 * @return {number|null}
 */
export function cariJumlahBarang(teks, barang) {
    const calon = [barang.nama, barang.kode].filter(Boolean)
        .map((n) => normalNama(n).split(' ').filter(Boolean))
        .filter((k) => k.join(' ').length >= 3);

    for (const b of teks.split(/\r?\n/)) {
        const token = b.trim().split(/\s+/);
        const normal = token.map((t) => normalNama(t));
        for (const kata of calon) {
            const frasa = kata.join(' ');
            for (let i = 0; i < normal.length; i++) {
                // Per kata ("jeruk" "medan"), atau satu token utuh ("BRG-01" → "brg 01").
                let lewat = 0;
                if (normal[i] === frasa) lewat = 1;
                else if (kata.every((k, j) => normal[i + j] === k)) lewat = kata.length;
                if (!lewat) continue;
                for (const t of token.slice(i + lewat)) {
                    const n = angkaJumlah(t.replace(/[^\d.,]/g, ''));
                    if (n !== null) return n;
                }
            }
        }
    }
    return null;
}

// ------------------------------------------------------------ label barang

/**
 * Label harga atau kemasan: nama barang, harga jual, barcode, dan satuan.
 * "INDOMIE GORENG / Rp 3.500 / pcs / 089686010947".
 *
 * @return {{nama: (string|null), harga: (number|null), barcode: (string|null), satuan: (string|null)}}
 */
export function uraiLabel(teks) {
    const barisan = teks.split(/\r?\n/).map((b) => b.trim()).filter(Boolean);

    // EAN-8 / UPC / EAN-13: deret 8 atau 12-14 digit utuh.
    const kodeBatang = teks.match(/(?<![\d.,])(\d{12,14}|\d{8})(?![\d.,])/);
    const barcode = kodeBatang ? kodeBatang[1] : null;
    const tanpaKode = barisan.map((b) => (barcode ? b.replace(barcode, ' ') : b));

    // Harga: utamakan baris yang menyebut Rp atau "harga".
    const berharga = tanpaKode.filter((b) => /rp|harga/i.test(b)).flatMap(angkaDiBaris);
    const harga = berharga.length ? Math.max(...berharga) : cariTotal(tanpaKode);

    const satuanCocok = teks.match(/(?:\/|per\s+)\s*([a-z]{1,8})\b/i);
    const satuan = satuanCocok && SATUAN.test(satuanCocok[1]) ? satuanCocok[1].toLowerCase() : null;

    // Nama toko di kepala label bukan nama barang.
    const calon = barisan.filter((b) => !/rp|harga|^\d/i.test(b));
    const bukanToko = calon.filter((b) => !/^(toko|tk|tb|warung|wr|ud|cv|pt|apotek|minimarket|swalayan)\b|mart\b/i.test(b));
    const nama = cariToko(bukanToko.length ? bukanToko : calon);

    return { nama, harga, barcode, satuan };
}
