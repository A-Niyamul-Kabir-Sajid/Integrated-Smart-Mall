/**
 * Set My Location (ISM-205). A visitor scans the QR code on a location sign;
 * the server asks the map service where that code hangs and keeps it as the
 * visitor's place in this mall. The browser sends only the text of the code,
 * never coordinates.
 *
 * - The camera runs only while the scan window is open: it stops when a code
 *   is read, on Cancel, when the window closes and when the page is hidden.
 * - Without a camera (or on a plain http address, where browsers refuse it),
 *   a photo of the code is read instead.
 * - Only the newest request's answer is shown: an older scan that answers
 *   late is ignored. When requests overlapped, the page asks the server
 *   again once they are all done, so it shows what the server kept.
 * - A refused scan shows why, and the place the visitor had stays.
 *
 * @param {HTMLElement} root the [data-my-location] card
 * @param {{ decode: (image: ImageData, thorough?: boolean) => string|null, fetchImpl?: typeof fetch, media?: MediaDevices }} options
 */
export function mountMyLocation(root, { decode, fetchImpl = window.fetch.bind(window), media = navigator.mediaDevices } = {}) {
    const $ = (selector) => root.querySelector(selector);
    const config = JSON.parse($('[data-my-location-config]').textContent);
    const words = config.words;
    const dialog = $('[data-location-dialog]');
    const video = $('[data-location-video]');
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    let location = config.location;
    let latest = 0;
    let inFlight = 0;
    let overlapped = false;
    let stream = null;
    let frameRequest = 0;
    let scanning = false;
    let lastDecodeAt = 0;

    const fill = (template, values) => Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`:${key}`, value), template);
    const status = (text) => { $('[data-location-status]').textContent = text || ''; };
    const dialogStatus = (text) => { $('[data-location-dialog-status]').textContent = text; };

    function render() {
        $('[data-location-text]').textContent = location ? location.text : words.notSet;
        const time = $('[data-location-time]');
        time.textContent = location ? fill(words.setAt, { time: location.set_at_label }) : '';
        time.classList.toggle('hidden', !location);
        $('[data-location-scan-label]').textContent = location ? words.again : words.set;
        const map = $('[data-location-map]');
        map.classList.toggle('hidden', !location);
        if (location) map.href = location.map_url;
        $('[data-location-clear]').classList.toggle('hidden', !location);
    }

    function changed(previous) {
        if ((previous?.start ?? null) === (location?.start ?? null) && (previous?.set_at ?? null) === (location?.set_at ?? null)) return;
        root.dispatchEvent(new CustomEvent('ism:location-changed', { bubbles: true, detail: location }));
    }

    async function request(method, body = null) {
        const mine = ++latest;
        if (inFlight > 0) overlapped = true;
        inFlight++;
        let response = null;
        let answer = {};
        try {
            response = await fetchImpl(config.url, {
                method,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                body: body === null ? null : JSON.stringify(body),
            });
            answer = await response.json().catch(() => ({}));
        } catch {
            response = null;
        } finally {
            inFlight--;
        }
        const newest = mine === latest;
        if (newest) {
            if (response === null) {
                status(words.unreachable);
            } else {
                const previous = location;
                // The server's word on what is kept, after a refusal too.
                if (Object.prototype.hasOwnProperty.call(answer, 'data')) location = answer.data;
                render();
                changed(previous);
                if (method !== 'GET') status(answer.message || (response.ok ? '' : words.unreachable));
            }
        }
        if (inFlight === 0 && overlapped) {
            overlapped = false;
            request('GET');
        }
    }

    const submit = (text) => {
        status(words.checking);
        request('POST', { code: text });
    };

    function stopCamera() {
        scanning = false;
        cancelAnimationFrame(frameRequest);
        if (stream) stream.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
    }

    function closeScanner() {
        stopCamera();
        if (dialog.open) dialog.close();
    }

    function read(source, width, height, thorough) {
        const scale = Math.min(1, (thorough ? 1280 : 640) / Math.max(width, height));
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        context.drawImage(source, 0, 0, canvas.width, canvas.height);
        return decode(context.getImageData(0, 0, canvas.width, canvas.height), thorough);
    }

    function tick(now) {
        if (!scanning) return;
        if (now - lastDecodeAt >= 120 && video.readyState >= 2 && video.videoWidth > 0) {
            lastDecodeAt = now;
            const text = read(video, video.videoWidth, video.videoHeight, false);
            if (text) {
                closeScanner();
                submit(text);
                return;
            }
        }
        frameRequest = requestAnimationFrame(tick);
    }

    async function openScanner() {
        status('');
        if (!dialog.open) dialog.showModal();
        dialogStatus(words.looking);
        if (!window.isSecureContext || !media || typeof media.getUserMedia !== 'function') {
            dialogStatus(words.noCamera);
            return;
        }
        let opened;
        try {
            opened = await media.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        } catch (error) {
            dialogStatus(error && error.name === 'NotAllowedError' ? words.cameraDenied : words.noCamera);
            return;
        }
        if (!dialog.open) {
            // Closed while the browser was asking: let the camera go at once.
            opened.getTracks().forEach((track) => track.stop());
            return;
        }
        stream = opened;
        video.srcObject = stream;
        await video.play().catch(() => {});
        scanning = true;
        lastDecodeAt = 0;
        frameRequest = requestAnimationFrame(tick);
    }

    $('[data-location-scan]').addEventListener('click', openScanner);
    $('[data-location-cancel]').addEventListener('click', closeScanner);
    dialog.addEventListener('close', stopCamera);
    $('[data-location-clear]').addEventListener('click', () => {
        status(words.clearing);
        request('DELETE');
    });
    $('[data-location-photo]').addEventListener('change', async (event) => {
        const file = event.target.files && event.target.files[0];
        event.target.value = '';
        if (!file) return;
        let text = null;
        try {
            const bitmap = await createImageBitmap(file);
            text = read(bitmap, bitmap.width, bitmap.height, true);
            bitmap.close();
        } catch {
            text = null;
        }
        if (!text) {
            dialogStatus(words.noCodeInPhoto);
            return;
        }
        closeScanner();
        submit(text);
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) closeScanner();
    });
    window.addEventListener('pagehide', stopCamera);

    return { submit, isCameraOn: () => stream !== null, current: () => location };
}
