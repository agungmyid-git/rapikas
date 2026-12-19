import Alpine from 'alpinejs';
import bacaNota from './ocr/nota';

Alpine.data('bacaNota', bacaNota);

window.Alpine = Alpine;
Alpine.start();
