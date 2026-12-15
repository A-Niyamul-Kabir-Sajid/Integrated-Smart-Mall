import jsQR from 'jsqr';
import { mountMyLocation } from './location-scanner.js';

/**
 * Reads a QR code in a picture with jsQR. Camera frames are read quickly
 * (dark code on a light sign); photos are read thoroughly (either way round).
 *
 * @param {ImageData} image
 * @param {boolean} thorough
 * @returns {string|null}
 */
const decode = (image, thorough = false) => {
    const found = jsQR(image.data, image.width, image.height, { inversionAttempts: thorough ? 'attemptBoth' : 'dontInvert' });

    return found && found.data ? found.data : null;
};

document.querySelectorAll('[data-my-location]').forEach((root) => mountMyLocation(root, { decode }));
