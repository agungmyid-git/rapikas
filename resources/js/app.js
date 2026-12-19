import Alpine from 'alpinejs';
import bacaNota from './ocr/nota';
import { mulai as mulaiKolomUang } from './uang';

// Kolom uang dipasang sebelum Alpine mulai, supaya nilai awal dari x-model
// sudah tertangkap oleh kolom yang terlihat.
mulaiKolomUang();

Alpine.data('bacaNota', bacaNota);

window.Alpine = Alpine;
Alpine.start();
