// Kolom uang dengan pemisah ribuan: tampil "1.850.000,50", terkirim "1850000.50".
//
// Berlaku otomatis untuk setiap <input type="number" step="0.01"> kecuali yang
// berbatas 100 (persen) atau ditandai data-bukan-uang. Kolom aslinya diubah
// menjadi hidden — tetap membawa name, x-model, dan nilainya — dan di
// sampingnya dipasang kolom teks yang memformat angka saat diketik.
//
// Tanpa JavaScript, kolom angka biasa tetap berfungsi.

const PILIH = 'input[type="number"][step="0.01"]:not([max="100"]):not([data-bukan-uang])';
const ASLI = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
const DIPINDAH = ['class', 'placeholder', 'required', 'autofocus', 'readonly', 'disabled', 'aria-label', 'aria-describedby'];

/** "1.850.000,5" → "1850000.5"; "" → "". */
export function mentah(teks) {
    let s = String(teks ?? '').replace(/\./g, '').replace(',', '.').replace(/[^\d.-]/g, '');
    const [bulat, ...pecahan] = s.split('.');
    s = pecahan.length ? `${bulat}.${pecahan.join('').slice(0, 2)}` : bulat;
    return s === '-' ? '' : s;
}

/** "1850000.5" → "1.850.000,5" (pecahan dibiarkan seperti diketik). */
export function tampilan(nilai, pertahankanKoma = false) {
    const s = String(nilai ?? '').trim();
    if (s === '' || s === '-') return s;
    const negatif = s.startsWith('-');
    const [bulat, pecahan] = s.replace('-', '').split('.');
    const ribuan = (bulat.replace(/^0+(?=\d)/, '') || '0').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    let hasil = (negatif ? '-' : '') + ribuan;
    if (pecahan !== undefined) {
        const p = pertahankanKoma ? pecahan : pecahan.replace(/0+$/, '');
        if (p !== '' || pertahankanKoma) hasil += ',' + p;
    }
    return hasil;
}

function pasang(asli) {
    if (asli.dataset.uangTerpasang) return;
    asli.dataset.uangTerpasang = '1';

    const terlihat = document.createElement('input');
    terlihat.type = 'text';
    terlihat.inputMode = 'decimal';
    terlihat.autocomplete = 'off';
    for (const a of DIPINDAH) {
        if (asli.hasAttribute(a)) terlihat.setAttribute(a, asli.getAttribute(a));
    }
    if (asli.id) {
        terlihat.id = asli.id;          // label for= dan skrip lain menunjuk kolom yang terlihat
        asli.removeAttribute('id');
    }
    asli.removeAttribute('required');
    asli.type = 'hidden';
    asli.after(terlihat);

    const segarkan = () => {
        const raw = ASLI.get.call(asli);
        // Saat sedang diketik, jangan ganggu tampilan yang setara (mis. "1.850," vs "1850").
        if (document.activeElement === terlihat && Number(mentah(terlihat.value)) === Number(raw)) return;
        terlihat.value = tampilan(raw);
    };

    // Nilai yang diatur dari luar (Alpine x-model, skrip lain) ikut tampil.
    Object.defineProperty(asli, 'value', {
        configurable: true,
        get() { return ASLI.get.call(asli); },
        set(v) { ASLI.set.call(asli, v); segarkan(); },
    });

    terlihat.addEventListener('input', () => {
        const posisi = terlihat.selectionStart ?? terlihat.value.length;
        const sebelum = terlihat.value.slice(0, posisi).replace(/[^\d,]/g, '').length;
        const raw = mentah(terlihat.value);
        const adaKoma = terlihat.value.includes(',');

        terlihat.value = tampilan(raw, adaKoma);

        // Kursor tetap sesudah digit yang sama.
        let hitung = 0, baru = 0;
        while (baru < terlihat.value.length && hitung < sebelum) {
            if (/[\d,]/.test(terlihat.value[baru])) hitung++;
            baru++;
        }
        terlihat.setSelectionRange(baru, baru);

        ASLI.set.call(asli, raw);
        asli.dispatchEvent(new Event('input', { bubbles: true }));
    });

    terlihat.addEventListener('blur', () => {
        terlihat.value = tampilan(ASLI.get.call(asli));
        asli.dispatchEvent(new Event('change', { bubbles: true }));
    });

    terlihat.value = tampilan(ASLI.get.call(asli));
}

export function pasangSemua(akar = document) {
    akar.querySelectorAll?.(PILIH).forEach(pasang);
    if (akar.matches?.(PILIH)) pasang(akar);
}

export function mulai() {
    pasangSemua();
    // Baris tabel yang ditambahkan belakangan (x-for) ikut terpasang.
    new MutationObserver((daftar) => {
        for (const m of daftar) m.addedNodes.forEach((n) => n.nodeType === 1 && pasangSemua(n));
    }).observe(document.body, { childList: true, subtree: true });
}
