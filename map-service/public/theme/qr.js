/**
 * Printed QR codes on the admin pages (ISM-196): a code drawn on its
 * background colour, a sign printed at real size, and SVG and PNG
 * downloads. Codes come from qrcode-generator (window.qrcode, pinned on the
 * jsDelivr CDN); the helpers take any object with getModuleCount() and
 * isDark(row, column), so Node can test them (tests/js/qr.test.mjs).
 *
 * Markup it reads:
 * - [data-qr-item]: one code, with data-url, data-background, data-code,
 *   data-mall and data-width-cm (the printed width of the dark squares).
 * - [data-qr-box] inside it: where the code is drawn (data-margin modules of
 *   background around it, 2 by default).
 * - [data-qr-action="svg|png|print"] inside it: download or print it.
 * - .sign[data-code] with [data-sign-qr]: the real-size signs to print.
 * - input[data-qr-preview="#item"]: a colour field; the item (if named)
 *   redraws on the colour being tried, with the verdict in the form's
 *   [data-qr-verdict].
 */

/** The least contrast between the background and the black squares (App\Rules\ReadableQrBackground). */
export const MIN_CONTRAST = 10;

/** The background when neither the code nor its mall has a colour. */
export const DEFAULT_BACKGROUND = '#ffffff';

/** Modules of background around a downloaded code: the standard quiet zone. */
export const DOWNLOAD_MARGIN = 4;

/** Modules of background around a code on a printed sign; the white page continues it. */
export const SIGN_MARGIN = 1;

/** About how many pixels wide a downloaded PNG is. */
export const PNG_TARGET_PX = 2000;

/** The WCAG contrast ratio between a #rrggbb colour and black: 1 for black, 21 for white. */
export function contrastWithBlack(colour) {
    const [red, green, blue] = [1, 3, 5].map((at) => {
        const value = parseInt(colour.slice(at, at + 2), 16) / 255;
        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    });
    return (0.2126 * red + 0.7152 * green + 0.0722 * blue + 0.05) / 0.05;
}

/** Whether phones read black squares on this colour reliably (#rrggbb, contrast at least MIN_CONTRAST). */
export function isReadableBackground(colour) {
    return /^#[0-9a-f]{6}$/i.test(String(colour)) && contrastWithBlack(colour) >= MIN_CONTRAST;
}

/** What the colour field says about a colour, as the server would. */
export function backgroundVerdict(colour) {
    if (!/^#[0-9a-f]{6}$/i.test(String(colour))) {
        return { ok: false, text: 'Give the colour as #rrggbb.' };
    }
    const contrast = Math.floor(contrastWithBlack(colour) * 10) / 10;
    return contrast >= MIN_CONTRAST
        ? { ok: true, text: `Contrast ${contrast.toFixed(1)}:1 with the black squares: phones read it.` }
        : { ok: false, text: `Too dark: contrast ${contrast.toFixed(1)}:1, phones need at least ${MIN_CONTRAST}:1. Choose a lighter colour.` };
}

/** The dark modules as one SVG path in module units, each row's runs merged, `margin` modules in. */
export function modulePath(qr, margin = 0) {
    const count = qr.getModuleCount();
    const parts = [];
    for (let row = 0; row < count; row++) {
        for (let column = 0; column < count; column++) {
            if (!qr.isDark(row, column)) {
                continue;
            }
            const start = column;
            while (column + 1 < count && qr.isDark(row, column + 1)) {
                column++;
            }
            const run = column - start + 1;
            parts.push(`M${start + margin} ${row + margin}h${run}v1h-${run}z`);
        }
    }
    return parts.join('');
}

function escapeXml(text) {
    return String(text).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' }[character]));
}

/**
 * The code as a complete SVG on its background, `margin` modules of it
 * around the squares. With widthCm the SVG measures so that the dark
 * squares are exactly that wide when printed at 100 %; without, it fills
 * its box.
 */
export function svgMarkup(qr, { background = DEFAULT_BACKGROUND, margin = SIGN_MARGIN, widthCm = null, title = '' } = {}) {
    const count = qr.getModuleCount();
    const size = count + 2 * margin;
    const measure = widthCm ? ` width="${(widthCm * size / count).toFixed(3)}cm" height="${(widthCm * size / count).toFixed(3)}cm"` : '';
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}"${measure} shape-rendering="crispEdges"${title ? ' role="img"' : ''}>`
        + (title ? `<title>${escapeXml(title)}</title>` : '')
        + `<rect width="${size}" height="${size}" fill="${escapeXml(background)}"/>`
        + `<path fill="#000000" d="${modulePath(qr, margin)}"/></svg>`;
}

/** Whole pixels per module for a PNG about `target` pixels wide. */
export function pngScale(count, margin = DOWNLOAD_MARGIN, target = PNG_TARGET_PX) {
    return Math.max(1, Math.round(target / (count + 2 * margin)));
}

/** Draw the code on a 2D canvas context of (count + 2 margin) × scale pixels. */
export function drawOnCanvas(context, qr, { background = DEFAULT_BACKGROUND, margin = DOWNLOAD_MARGIN, scale = 1 } = {}) {
    const count = qr.getModuleCount();
    const size = (count + 2 * margin) * scale;
    context.fillStyle = background;
    context.fillRect(0, 0, size, size);
    context.fillStyle = '#000000';
    for (let row = 0; row < count; row++) {
        for (let column = 0; column < count; column++) {
            if (qr.isDark(row, column)) {
                context.fillRect((column + margin) * scale, (row + margin) * scale, scale, scale);
            }
        }
    }
    return size;
}

/** A download's file name: qr-niagara-city-mall-G-C01.svg. */
export function fileName(mallRef, code, extension) {
    const clean = (text) => String(text ?? '').replace(/[^A-Za-z0-9_.-]+/g, '-').replace(/^-+|-+$/g, '');
    return ['qr', clean(mallRef), clean(code)].filter(Boolean).join('-') + `.${extension}`;
}

// ------------------------------------------------------------------
// The page
// ------------------------------------------------------------------

function makeCode(url, generator) {
    const qr = generator(0, 'M');
    qr.addData(url);
    qr.make();
    return qr;
}

function save(blob, name, page) {
    const link = page.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = name;
    page.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

/** Draw the item's code in its boxes, on its saved colour or on a colour being tried. */
function drawItem(item, generator, background = item.dataset.background) {
    const qr = makeCode(item.dataset.url, generator);
    item.querySelectorAll('[data-qr-box]').forEach((box) => {
        box.innerHTML = svgMarkup(qr, { background, margin: Number(box.dataset.margin ?? 2) });
        box.style.background = background;
    });
}

function printSign(page, code) {
    const sign = [...page.querySelectorAll('.sign[data-code]')].find((element) => element.dataset.code === code);
    if (!sign) {
        return;
    }
    sign.classList.add('printing');
    page.body.classList.add('print-signs', 'print-one');
    window.print();
    page.body.classList.remove('print-signs', 'print-one');
    sign.classList.remove('printing');
}

/** Draw every code and sign of the page and wire its buttons. */
export function mount(page = document, generator = window.qrcode) {
    if (typeof generator !== 'function') {
        page.querySelectorAll('[data-qr-box]').forEach((box) => { box.textContent = 'QR library not loaded'; });
        page.querySelectorAll('[data-qr-action]').forEach((button) => { button.disabled = true; });
        return;
    }
    page.querySelectorAll('[data-qr-item]').forEach((item) => {
        drawItem(item, generator);
        item.querySelectorAll('[data-qr-action]').forEach((button) => button.addEventListener('click', () => {
            const qr = makeCode(item.dataset.url, generator);
            const { background, code, mall } = item.dataset;
            const action = button.dataset.qrAction;
            if (action === 'svg') {
                const markup = svgMarkup(qr, { background, margin: DOWNLOAD_MARGIN, widthCm: Number(item.dataset.widthCm) || null, title: `QR code ${code}` });
                save(new Blob([markup], { type: 'image/svg+xml' }), fileName(mall, code, 'svg'), page);
            } else if (action === 'png') {
                const canvas = page.createElement('canvas');
                const scale = pngScale(qr.getModuleCount());
                canvas.width = canvas.height = (qr.getModuleCount() + 2 * DOWNLOAD_MARGIN) * scale;
                drawOnCanvas(canvas.getContext('2d'), qr, { background, margin: DOWNLOAD_MARGIN, scale });
                canvas.toBlob((blob) => save(blob, fileName(mall, code, 'png'), page), 'image/png');
            } else if (action === 'print') {
                printSign(page, code);
            }
        }));
    });
    // Signs at real size: the dark squares span exactly the code's width, with one module of colour around them.
    page.querySelectorAll('.sign[data-code]').forEach((sign) => {
        const box = sign.querySelector('[data-sign-qr]');
        const qr = makeCode(box.dataset.signQr, generator);
        box.innerHTML = svgMarkup(qr, { background: box.dataset.background || DEFAULT_BACKGROUND, margin: SIGN_MARGIN, widthCm: Number(box.dataset.widthCm) });
    });
    // Trying a colour redraws the code only; prints and downloads keep the saved colour until it is saved.
    page.querySelectorAll('input[data-qr-preview]').forEach((field) => {
        const item = field.dataset.qrPreview ? page.querySelector(field.dataset.qrPreview) : null;
        const verdict = field.form?.querySelector('[data-qr-verdict]');
        field.addEventListener('input', () => {
            const said = backgroundVerdict(field.value);
            if (verdict) {
                verdict.textContent = said.text;
                verdict.classList.toggle('bad', !said.ok);
            }
            if (item) {
                drawItem(item, generator, field.value);
            }
        });
    });
}
