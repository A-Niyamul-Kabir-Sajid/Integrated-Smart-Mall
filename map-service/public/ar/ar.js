/**
 * Direct live-camera + floating instructions AR navigation (ISM-65).
 * Opens the rear camera directly via getUserMedia and overlays step-by-step
 * floating turn instructions without requiring WebXR floor scanning.
 */
import * as M from './ar-math.js';

const config = JSON.parse(document.getElementById('ar-config').textContent);
const $ = (id) => document.getElementById(id);
const PREVIEW = location.hash === '#preview';

const ICONS = {
    ahead: '↑',
    left: '←',
    right: '→',
    'bear-left': '↖',
    'bear-right': '↗',
    back: '↶',
    up: '⇧',
    down: '⇩',
    arrive: '◎',
};

const TEXT = {
    en: {
        title: 'AR Navigation',
        loading: 'Loading route…',
        toPlace: 'To {place}',
        tripSummary: '{metres} m · {minutes} min · {floors}',
        fromLabel: 'From',
        enableCamera: 'Enable camera',
        noCamera: 'Camera is unavailable on this device. Follow the floating steps below.',
        permissionDenied: 'Camera access was denied. Tap Enable camera or follow the floating steps below.',
        cameraFailed: 'Camera could not start ({reason}). Follow the floating steps below.',
        previewNote: 'Preview mode — camera disabled. Use Prev/Next or arrow keys.',
        noDestination: 'No destination was chosen. Go back to the map and choose where to go.',
        expired: 'This AR link has expired. Go back to the map and tap AR Navigation again.',
        noRoute: 'No route available: {reason}',
        noStartPoints: 'No starting points are on this map yet.',
        stepMeta: '{metres} · {floor} · Step {current} of {total}',
        stepMetaNoDist: '{floor} · Step {current} of {total}',
        nextPrefix: 'Next: {instruction}',
        arrivedTitle: 'Arrive at {place}',
        routeSteps: 'Route steps',
        prev: '‹ Prev',
        next: 'Next ›',
        steps: 'Steps',
        qrUpdated: 'Updated start to {code}',
        closeTab: 'You can close this tab to return to the map.',
        floorWord: 'Floor',
        shop: 'Shop',
        nearest: 'Nearest',
        types: {
            toilet: 'toilet',
            prayer_room: 'prayer room',
            atm: 'ATM',
            exit: 'exit',
            information: 'information desk',
            baby_care: 'baby care',
            first_aid: 'first aid',
            parking: 'parking',
        },
    },
    bn: {
        title: 'এআর নেভিগেশন',
        loading: 'পথ লোড হচ্ছে…',
        toPlace: 'গন্তব্য: {place}',
        tripSummary: '{metres} মি · {minutes} মি. · {floors}',
        fromLabel: 'শুরু',
        enableCamera: 'ক্যামেরা চালু করুন',
        noCamera: 'এই ডিভাইসে ক্যামেরা পাওয়া যায়নি। নিচের ভাসমান নির্দেশনা অনুসরণ করুন।',
        permissionDenied: 'ক্যামেরার অনুমতি দেওয়া হয়নি। "ক্যামেরা চালু করুন" চাপুন অথবা নিচের নির্দেশনা দেখুন।',
        cameraFailed: 'ক্যামেরা চালু হয়নি ({reason})। নিচের ভাসমান নির্দেশনা অনুসরণ করুন।',
        previewNote: 'প্রিভিউ মোড — ক্যামেরা বন্ধ। তীর-চাবি বা আগের/পরের বাটন ব্যবহার করুন।',
        noDestination: 'কোনো গন্তব্য বেছে নেওয়া হয়নি। ম্যাপে ফিরে গিয়ে গন্তব্য বেছে নিন।',
        expired: 'এই এআর পাতার মেয়াদ শেষ। ম্যাপে ফিরে গিয়ে আবার এআর খুলুন।',
        noRoute: 'পথ পাওয়া যায়নি: {reason}',
        noStartPoints: 'এই ম্যাপে এখনো কোনো শুরুর স্থান নেই।',
        stepMeta: '{metres} · {floor} · ধাপ {current}/{total}',
        stepMetaNoDist: '{floor} · ধাপ {current}/{total}',
        nextPrefix: 'পরবর্তী: {instruction}',
        arrivedTitle: '{place}-এ পৌঁছেছেন',
        routeSteps: 'পথের ধাপসমূহ',
        prev: '‹ আগের',
        next: 'পরের ›',
        steps: 'ধাপ',
        qrUpdated: 'শুরুর স্থান {code}-এ হালনাগাদ হয়েছে',
        closeTab: 'ম্যাপে ফিরতে এই ট্যাবটি বন্ধ করতে পারেন।',
        floorWord: 'তলা',
        shop: 'দোকান',
        nearest: 'সবচেয়ে কাছের',
        types: {
            toilet: 'টয়লেট',
            prayer_room: 'নামাজের ঘর',
            atm: 'এটিএম',
            exit: 'বের হওয়ার পথ',
            information: 'তথ্য কেন্দ্র',
            baby_care: 'শিশু যত্ন কক্ষ',
            first_aid: 'প্রাথমিক চিকিৎসা',
            parking: 'পার্কিং',
        },
    },
};

const words = TEXT[config.lang] || TEXT.en;
const t = (key, values = {}) =>
    String(words[key] ?? TEXT.en[key] ?? key).replace(/\{(\w+)\}/g, (match, name) => (name in values ? values[name] : match));

const state = {
    data: null,
    floors: new Map(),
    codesBySlug: new Map(),
    destination: '',
    from: config.from || '',
    route: null,
    steps: [],
    stepIndex: 0,
    stream: null,
    qrTimer: null,
    qrBusy: false,
    cameraActive: false,
};

function translate() {
    document.querySelectorAll('[data-t]').forEach((element) => {
        element.textContent = t(element.dataset.t);
    });
}

let toastTimer = null;
function toast(message) {
    const el = $('toast');
    el.textContent = message;
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        el.hidden = true;
    }, 3200);
}

async function call(url, params) {
    const target = new URL(url, location.href);
    for (const [name, value] of Object.entries(params || {})) {
        if (Array.isArray(value)) value.forEach((item) => target.searchParams.append(`${name}[]`, item));
        else if (value !== null && value !== undefined && value !== '') target.searchParams.set(name, value);
    }
    const response = await fetch(target, {
        headers: { Accept: 'application/json', 'X-Embed-Token': config.token },
        credentials: 'omit',
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(response.status === 401 ? t('expired') : body.message || response.statusText);
        error.reason = body.reason || `http_${response.status}`;
        throw error;
    }
    return body.data;
}

function floorName(code) {
    return state.floors.get(code)?.name ?? `${t('floorWord')} ${code}`;
}

function placeLabel(place) {
    const [kind, ...rest] = String(place || '').split(':');
    const value = rest.join(':');
    const places = state.data?.places || {};
    switch (kind) {
        case 'unit': {
            const sign = state.data?.signs?.[value];
            return sign ? `${sign} (${value})` : `${t('shop')} ${value}`;
        }
        case 'shop':
            return (places.shops || []).find((item) => item.shop_id === value)?.name ?? value;
        case 'facility':
            return value;
        case 'facility-id':
            return (places.facilities || []).find((item) => item.facility_id === value)?.name ?? value;
        case 'facility-type':
            return `${t('nearest')} ${words.types?.[value] ?? TEXT.en.types[value] ?? value.replace(/_/g, ' ')}`;
        case 'point':
            return (places.end_points || []).find((item) => item.key === value)?.name ?? value;
        case 'checkpoint': {
            const code = state.codesBySlug.get(value);
            return code ? code.label || code.checkpoint_code : value;
        }
        case 'node':
            return state.data?.labels?.[value] ?? value;
        default:
            return place || '';
    }
}

// ---- camera & optional passive QR refresh --------------------------------------

function showCameraPrompt(message, allowRetry = true) {
    $('camera-status').textContent = message;
    $('start-camera').hidden = !allowRetry;
    $('camera-prompt').hidden = false;
    $('cam-badge').hidden = true;
}

function hideCameraPrompt() {
    $('camera-prompt').hidden = true;
    $('cam-badge').hidden = !state.cameraActive;
}

async function startCamera() {
    if (!navigator.mediaDevices?.getUserMedia) {
        state.cameraActive = false;
        showCameraPrompt(t('noCamera'), false);
        return false;
    }

    stopCamera();
    try {
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false,
            });
        } catch (firstError) {
            if (firstError?.name === 'OverconstrainedError' || firstError?.name === 'NotFoundError') {
                stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            } else {
                throw firstError;
            }
        }
        state.stream = stream;
        state.cameraActive = true;
        const video = $('camera');
        video.muted = true;
        video.playsInline = true;
        video.srcObject = stream;
        await video.play().catch(() => {});
        hideCameraPrompt();
        startQrWatch();
        return true;
    } catch (error) {
        state.cameraActive = false;
        const denied = error?.name === 'NotAllowedError' || error?.name === 'SecurityError';
        showCameraPrompt(
            denied ? t('permissionDenied') : t('cameraFailed', { reason: error?.message || error?.name || 'error' }),
            true
        );
        return false;
    }
}

function stopCamera() {
    clearInterval(state.qrTimer);
    state.qrTimer = null;
    state.qrBusy = false;
    state.cameraActive = false;
    $('cam-badge').hidden = true;
    if (state.stream) {
        state.stream.getTracks().forEach((track) => track.stop());
        state.stream = null;
    }
    const video = $('camera');
    if (video) video.srcObject = null;
}

function startQrWatch() {
    clearInterval(state.qrTimer);
    if (!state.codesBySlug.size || typeof window.BarcodeDetector === 'undefined') return;

    let detector;
    try {
        detector = new window.BarcodeDetector({ formats: ['qr_code'] });
    } catch {
        return;
    }

    state.qrTimer = setInterval(async () => {
        const video = $('camera');
        if (state.qrBusy || !state.cameraActive || !video || video.readyState < 2) return;
        state.qrBusy = true;
        try {
            const found = await detector.detect(video);
            for (const item of found) {
                const slug = M.slugFromCode(item.rawValue);
                const code = slug ? state.codesBySlug.get(slug) : null;
                if (code && `checkpoint:${code.slug}` !== state.from) {
                    const place = `checkpoint:${code.slug}`;
                    state.from = place;
                    const select = $('from-select');
                    if ([...select.options].some((o) => o.value === place)) select.value = place;
                    toast(t('qrUpdated', { code: code.label || code.checkpoint_code }));
                    await loadRoute(place);
                    break;
                }
            }
        } catch {
            // Ignore transient frame decode errors.
        } finally {
            state.qrBusy = false;
        }
    }, 850);
}

// ---- start-point picker & route loading ----------------------------------------

function buildStartOptions() {
    const places = state.data?.places || {};
    const options = [];
    const seen = new Set();
    const push = (place, label, group) => {
        if (!place || place === config.to || seen.has(place)) return;
        seen.add(place);
        options.push({ place, label, group });
    };

    for (const item of places.checkpoints || []) {
        push(item.place, `${item.label || item.checkpoint_code} (${item.floor_code})`, 'checkpoints');
    }
    for (const item of places.end_points || []) {
        if ((item.kind || 'node') === 'node') {
            push(item.place, `${item.name} (${item.floor_code})`, 'points');
        }
    }
    for (const shop of places.shops || []) {
        const codes = shop.codes?.length ? ` (${shop.codes.join(', ')})` : '';
        push(shop.place, `${shop.name}${codes}`, 'shops');
    }
    for (const unit of places.units || []) {
        if (unit.shop_id) continue;
        const sign = state.data?.signs?.[unit.unit_code];
        push(unit.place, sign ? `${sign} (${unit.unit_code})` : `${t('shop')} ${unit.unit_code}`, 'shops');
    }
    for (const item of places.facilities || []) {
        push(item.place, `${item.name} (${item.floor_code})`, 'facilities');
    }
    if (options.length === 0) {
        const firstFloor = state.data?.floors?.[0]?.floor_code;
        for (const node of state.data?.nodes || []) {
            if (!firstFloor || node.floor === firstFloor) {
                push(`node:${node.code}`, state.data?.labels?.[node.code] ?? node.code, 'points');
            }
        }
    }
    return options;
}

function chooseInitialStart(options) {
    if (config.from && config.from !== config.to) {
        return config.from;
    }
    const places = state.data?.places || {};
    const firstCheckpoint = (places.checkpoints || []).find((c) => c.place !== config.to);
    if (firstCheckpoint) return firstCheckpoint.place;

    const firstFloor = state.data?.floors?.[0]?.floor_code;
    const entrancePoint = (places.end_points || []).find(
        (p) => (p.kind || 'node') === 'node' && p.place !== config.to && (!firstFloor || p.floor_code === firstFloor) && /main|entrance|lobby|gate/i.test(p.name)
    );
    if (entrancePoint) return entrancePoint.place;

    return options[0]?.place || '';
}

function fillFromSelect(options, selected) {
    const select = $('from-select');
    select.innerHTML = '';
    for (const item of options) {
        const option = document.createElement('option');
        option.value = item.place;
        option.textContent = item.label;
        select.appendChild(option);
    }
    if (selected && ![...select.options].some((o) => o.value === selected)) {
        const option = document.createElement('option');
        option.value = selected;
        option.textContent = placeLabel(selected);
        select.prepend(option);
    }
    if (selected) select.value = selected;
    $('from-bar').hidden = select.options.length === 0;
}

function renderStep() {
    const steps = state.steps;
    if (!steps.length) return;

    const index = Math.max(0, Math.min(state.stepIndex, steps.length - 1));
    state.stepIndex = index;
    const step = steps[index];
    const next = steps[index + 1] ?? null;
    const iconKey = M.stepIcon(step);

    $('icon').textContent = ICONS[iconKey] ?? ICONS.ahead;
    const arrowBox = $('floating-arrow');
    arrowBox.classList.toggle('is-connector', step.type === 'connector');
    arrowBox.classList.toggle('is-arrive', step.type === 'arrive' || step.type === 'stop');

    const say = $('say');
    say.classList.remove('error');
    say.textContent = step.instruction;

    const floor = step.floor_code ? floorName(step.floor_code) : '';
    const dist = step.length_m > 0 ? `${Math.round(step.length_m)} m` : '';
    $('meta').textContent = dist
        ? t('stepMeta', { metres: dist, floor, current: index + 1, total: steps.length })
        : t('stepMetaNoDist', { floor, current: index + 1, total: steps.length });

    const preview = $('next-preview');
    if (next) {
        preview.textContent = t('nextPrefix', { instruction: next.instruction });
        preview.hidden = false;
    } else {
        preview.hidden = true;
    }

    $('step-count').textContent = `${index + 1}/${steps.length}`;
    $('progress-fill').style.width = `${Math.round(((index + 1) / steps.length) * 100)}%`;
    $('prev-step').disabled = index === 0;
    $('next-step').disabled = index >= steps.length - 1;
    $('toggle-steps').disabled = false;

    for (const btn of $('steps-list').querySelectorAll('button')) {
        btn.classList.toggle('active', Number(btn.dataset.index) === index);
    }
}

function buildStepsList() {
    const list = $('steps-list');
    list.innerHTML = '';
    state.steps.forEach((step, index) => {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.dataset.index = String(index);

        const glyph = document.createElement('span');
        glyph.className = 'step-glyph';
        glyph.textContent = ICONS[M.stepIcon(step)] ?? ICONS.ahead;

        const body = document.createElement('span');
        body.className = 'step-body';
        const title = document.createElement('span');
        title.className = 'step-title';
        title.textContent = step.instruction;
        const sub = document.createElement('span');
        sub.className = 'step-sub';
        const parts = [];
        if (step.length_m > 0) parts.push(`${Math.round(step.length_m)} m`);
        if (step.floor_code) parts.push(floorName(step.floor_code));
        sub.textContent = parts.join(' · ');

        body.append(title, sub);
        btn.append(glyph, body);
        btn.addEventListener('click', () => {
            selectStep(index);
            $('steps-sheet').hidden = true;
        });
        li.appendChild(btn);
        list.appendChild(li);
    });
}

function selectStep(index) {
    if (!state.steps.length) return;
    state.stepIndex = Math.max(0, Math.min(index, state.steps.length - 1));
    renderStep();
}

function nextStep() {
    selectStep(state.stepIndex + 1);
}

function prevStep() {
    selectStep(state.stepIndex - 1);
}

function showRouteError(message) {
    state.route = null;
    state.steps = [];
    $('icon').textContent = '!';
    $('floating-arrow').classList.remove('is-connector', 'is-arrive');
    const say = $('say');
    say.textContent = message;
    say.classList.add('error');
    $('meta').textContent = '';
    $('next-preview').hidden = true;
    $('trip').textContent = '';
    $('step-count').textContent = '';
    $('progress-fill').style.width = '0%';
    $('prev-step').disabled = true;
    $('next-step').disabled = true;
    $('toggle-steps').disabled = true;
    $('steps-list').innerHTML = '';
}

async function loadRoute(from) {
    state.from = from;
    if (!from) {
        showRouteError(t('noStartPoints'));
        return;
    }
    try {
        const route = await call(config.routeUrl, {
            from,
            to: [config.to],
            step_free: config.stepFree ? 1 : 0,
            cost: config.cost,
        });
        state.route = route;
        state.destination = route.to?.[route.to.length - 1]?.label ?? state.destination;
        $('destination').textContent = t('toPlace', { place: state.destination });
        const floors = (route.floors || []).map(floorName).join(' → ');
        $('trip').textContent = t('tripSummary', {
            metres: Math.round(route.total.length_m),
            minutes: Math.max(1, route.total.minutes),
            floors,
        });

        state.steps = Array.isArray(route.steps) ? route.steps : [];
        state.stepIndex = state.steps.length > 1 && state.steps[0].type === 'start' ? 1 : 0;
        buildStepsList();
        renderStep();
    } catch (error) {
        showRouteError(t('noRoute', { reason: error.message }));
    }
}

async function loadMapAndRoute() {
    if (!config.to) {
        showRouteError(t('noDestination'));
        $('hud').setAttribute('aria-busy', 'false');
        return;
    }
    try {
        state.data = await call(config.dataUrl);
        state.data.labels = state.data.labels || {};
        state.data.signs = state.data.signs || {};
        (state.data.floors || []).forEach((floor) => state.floors.set(floor.floor_code, floor));
        (state.data.qr_codes || []).forEach((code) => state.codesBySlug.set(code.slug, code));
        state.destination = placeLabel(config.to);
        $('destination').textContent = t('toPlace', { place: state.destination });

        const options = buildStartOptions();
        const initialFrom = chooseInitialStart(options);
        fillFromSelect(options, initialFrom);
        await loadRoute(initialFrom);
        if (state.cameraActive) startQrWatch();
    } catch (error) {
        showRouteError(error.message);
    } finally {
        $('hud').setAttribute('aria-busy', 'false');
    }
}

function exitPage() {
    stopCamera();
    window.close();
    setTimeout(() => {
        if (window.history.length > 1) {
            window.history.back();
        } else {
            toast(t('closeTab'));
        }
    }, 250);
}

// ---- boot ----------------------------------------------------------------------

function boot() {
    translate();
    $('prev-step').disabled = true;
    $('next-step').disabled = true;
    $('toggle-steps').disabled = true;

    $('exit').addEventListener('click', exitPage);
    $('start-camera').addEventListener('click', startCamera);
    $('prev-step').addEventListener('click', prevStep);
    $('next-step').addEventListener('click', nextStep);
    $('toggle-steps').addEventListener('click', () => {
        $('steps-sheet').hidden = !$('steps-sheet').hidden;
    });
    $('close-steps').addEventListener('click', () => {
        $('steps-sheet').hidden = true;
    });
    $('from-select').addEventListener('change', () => {
        loadRoute($('from-select').value);
    });

    window.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowRight') nextStep();
        else if (event.key === 'ArrowLeft') prevStep();
    });
    window.addEventListener('pagehide', stopCamera);

    if (PREVIEW) {
        toast(t('previewNote'));
    } else {
        startCamera();
    }
    loadMapAndRoute();
}

window.ismAr = { state, nextStep, prevStep, selectStep, loadRoute, startCamera, stopCamera, maths: M };

boot();
