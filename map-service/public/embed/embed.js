// The embedded map of the ISM map service (ISM-64). Opened in an iframe from a
// signed link; talks only to this service with the page's session token.
// Messages to the host page: ism-map:ready, ism-map:route (with its steps), ism-map:error, ism-map:floor.
// Messages from the host page (allowed origins only): ism-map:navigate, ism-map:floor.
(() => {
    'use strict';

    const config = JSON.parse(document.getElementById('embed-config').textContent);
    const SVG = 'http://www.w3.org/2000/svg';
    const $ = (id) => document.getElementById(id);

    const TEXT = {
        en: {
            indoor: 'Indoor navigation', directory: 'Directory', search: 'Find a destination', noMatch: 'No matching destinations', loadingModel: 'Loading 3D floor…', modelFailed: '3D unavailable. Showing the floor plan.',
            from: 'From', to: 'To', stepFree: 'Step-free', go: 'Show route', fit: 'Fit', ar: 'AR Navigation', openAr: 'Open AR in a new tab',
            arPickTo: 'Choose a destination (To) first to start AR navigation.',
            arAndroidOnly: 'AR navigation is only available in Chrome on an Android phone (WebAR).',
            chooseStart: 'Where are you?', chooseDest: 'Where to?', qr: 'QR codes', shops: 'Shops', facilities: 'Facilities', nearest: 'Nearest', points: 'Places',
            shop: 'Shop', min: 'min', m: 'm', s: 's', loading: 'Loading the map…', failed: 'Something went wrong. Try again.',
            expired: 'This map has expired. Reload the page.', pick: 'Choose where you are and where to go.', updated: 'Route updated: a walkway changed.',
            youAreHere: 'You are here', floor: 'Floor', start: 'Start', closed: 'Closed',
            noRoutes: 'Directions are not available yet. You can explore the 2D and 3D floor views.',
            noPlaces: 'No destinations have been added to this map yet.',
            notOnMap: 'Not on map yet · no direction yet',
            notOnMapSummary: 'This place is not on the map yet — no direction is available yet.',
            types: { toilet: 'Toilet', prayer_room: 'Prayer room', atm: 'ATM', exit: 'Exit', information: 'Information desk', baby_care: 'Baby care', first_aid: 'First aid', parking: 'Parking' },
        },
        bn: {
            indoor: 'ভেতরের পথনির্দেশ', directory: 'স্থানের তালিকা', search: 'গন্তব্য খুঁজুন', noMatch: 'কোনো গন্তব্য পাওয়া যায়নি', loadingModel: 'থ্রিডি তলা লোড হচ্ছে…', modelFailed: 'থ্রিডি পাওয়া যায়নি। তলার নকশা দেখানো হচ্ছে।',
            from: 'কোথা থেকে', to: 'কোথায়', stepFree: 'সিঁড়ি ছাড়া', go: 'পথ দেখাও', fit: 'পুরো ম্যাপ', ar: 'এআর নেভিগেশন', openAr: 'নতুন ট্যাবে এআর খুলুন',
            arPickTo: 'এআর নেভিগেশন শুরু করতে আগে গন্তব্য (কোথায়) বেছে নিন।',
            arAndroidOnly: 'এআর নেভিগেশন কেবল অ্যান্ড্রয়েড ফোনের ক্রোম ব্রাউজারে (WebAR) উপলব্ধ।',
            chooseStart: 'আপনি কোথায় আছেন?', chooseDest: 'কোথায় যাবেন?', qr: 'কিউআর কোড', shops: 'দোকান', facilities: 'সুবিধা', nearest: 'সবচেয়ে কাছের', points: 'স্থান',
            shop: 'দোকান', min: 'মিনিট', m: 'মিটার', s: 'সেকেন্ড', loading: 'ম্যাপ লোড হচ্ছে…', failed: 'কিছু একটা ভুল হয়েছে। আবার চেষ্টা করুন।',
            expired: 'এই ম্যাপের মেয়াদ শেষ। পাতাটি আবার লোড করুন।', pick: 'আপনি কোথায় আছেন এবং কোথায় যাবেন তা বেছে নিন।', updated: 'পথ বদলেছে: একটি হাঁটার পথ বন্ধ বা খোলা হয়েছে।',
            youAreHere: 'আপনি এখানে', floor: 'তলা', start: 'শুরু', closed: 'বন্ধ',
            noRoutes: 'দিকনির্দেশনা এখনো চালু হয়নি। আপনি ২ডি ও ৩ডি তলার ম্যাপ দেখতে পারেন।',
            noPlaces: 'এই ম্যাপে এখনো কোনো গন্তব্য যোগ করা হয়নি।',
            notOnMap: 'ম্যাপে এখনো যুক্ত হয়নি · দিকনির্দেশনা নেই',
            notOnMapSummary: 'এই স্থানটি এখনো ম্যাপে যুক্ত হয়নি — দিকনির্দেশনা এখনো পাওয়া যাচ্ছে না।',
            types: { toilet: 'টয়লেট', prayer_room: 'নামাজের ঘর', atm: 'এটিএম', exit: 'বের হওয়ার পথ', information: 'তথ্য কেন্দ্র', baby_care: 'শিশু যত্ন কক্ষ', first_aid: 'প্রাথমিক চিকিৎসা', parking: 'পার্কিং' },
        },
    };
    const words = TEXT[config.lang] || TEXT.en;
    const t = (key) => words[key] ?? TEXT.en[key] ?? key;
    const typeName = (type) => words.types[type] ?? TEXT.en.types[type] ?? type.replace(/_/g, ' ');

    const state = { data: null, fingerprint: null, refreshingData: false, nodes: new Map(), floor: null, route: null, routeKey: null, view: null, drag: null, pointers: new Map(), pinched: false, tap: null, refresh: null, ar: false };

    function currentRouteKey() {
        return `${$('from').value}|${$('to').value}|${$('step-free').checked ? 1 : 0}`;
    }

    function hasNavigableGraph() {
        return Boolean(state.data?.edges?.length) && $('from').options.length > 1 && $('to').options.length > 1;
    }

    // ---- host page messages ------------------------------------------------
    function post(type, payload = {}) {
        if (window.parent === window) return;
        for (const origin of config.origins) {
            try { window.parent.postMessage({ source: 'ism-map', type: 'ism-map:' + type, mapId: config.mapId, ...payload }, origin); } catch (error) { /* another origin */ }
        }
    }

    window.addEventListener('message', (event) => {
        if (!config.origins.includes(event.origin) || !event.data || typeof event.data !== 'object' || event.data.source === 'ism-map') return;
        if (event.data.type === 'ism-map:navigate') {
            if (typeof event.data.from === 'string') setSelect($('from'), event.data.from);
            if (typeof event.data.to === 'string') setSelect($('to'), event.data.to);
            if (typeof event.data.stepFree === 'boolean') $('step-free').checked = event.data.stepFree;
            updateSwapButton();
            renderDirectory();
            askRoute();
        } else if (event.data.type === 'ism-map:floor' && typeof event.data.floor === 'string') {
            setFloor(event.data.floor);
        } else if (event.data.type === 'ism-map:request-ar-link') {
            handleHostArLinkRequest(typeof event.data.to === 'string' ? event.data.to : '');
        }
    });

    // ---- calls to the service ---------------------------------------------
    async function call(url, params) {
        const target = new URL(url, location.href);
        for (const [name, value] of Object.entries(params || {})) {
            if (Array.isArray(value)) value.forEach((item) => target.searchParams.append(name + '[]', item));
            else if (value !== null && value !== undefined && value !== '') target.searchParams.set(name, value);
        }
        const response = await fetch(target, { headers: { Accept: 'application/json', 'X-Embed-Token': config.token }, credentials: 'omit' });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            const error = new Error(response.status === 401 ? t('expired') : (body.message || t('failed')));
            error.reason = body.reason || 'http_' + response.status;
            throw error;
        }
        return body.data;
    }

    // ---- form --------------------------------------------------------------
    function option(select, value, label, group) {
        const item = document.createElement('option');
        item.value = value;
        item.textContent = label;
        (group || select).appendChild(item);
        return item;
    }

    function group(select, label) {
        const element = document.createElement('optgroup');
        element.label = label;
        select.appendChild(element);
        return element;
    }

    function setSelect(select, value) {
        if (![...select.options].some((item) => item.value === value)) option(select, value, value);
        select.value = value;
    }

    function shopLabel(unit) {
        const sign = state.data.signs[unit.unit_code];
        const name = sign ? `${sign} (${unit.unit_code})` : `${t('shop')} ${unit.unit_code}`;
        return unit.open_now === false ? `${name} · ${t('closed')}` : name;
    }

    // A Smart Mall app shop linked to its doors (ISM-197): its synced name, codes and whether it is open now.
    function syncedShopLabel(shop) {
        const name = shop.codes && shop.codes.length ? `${shop.name} (${shop.codes.join(', ')})` : shop.name;
        return shop.open_now === false ? `${name} · ${t('closed')}` : name;
    }

    function mapFingerprint(data) {
        if (!data) return '';
        return JSON.stringify({
            name: data.map?.name ?? '',
            floors: (data.floors || []).map((f) => [f.floor_code, f.name, f.plan?.url ?? null, f.model_url ?? null]),
            nodes: data.nodes?.length ?? 0,
            edges: data.edges?.length ?? 0,
            labels: data.labels ?? {},
            closed: data.closed ?? [],
        });
    }

    async function refreshMapData() {
        if (state.refreshingData || !state.data) return;
        state.refreshingData = true;
        try {
            const fresh = await call(config.dataUrl);
            const nextPrint = mapFingerprint(fresh);
            if (nextPrint === state.fingerprint) return;

            const prevFrom = $('from').value;
            const prevTo = $('to').value;
            const prevStepFree = $('step-free').checked;
            const prevFloor = state.floor;
            const prevPlan = state.data.floors.find((f) => f.floor_code === prevFloor)?.plan;

            state.data = fresh;
            state.fingerprint = nextPrint;
            state.data.signs = state.data.signs || {};
            state.data.labels = state.data.labels || {};
            state.data.closed = state.data.closed || [];
            state.nodes.clear();
            state.data.nodes.forEach((node) => state.nodes.set(node.code, node));

            const title = fresh.map?.name || '';
            if (title) {
                document.title = title;
                const h1 = document.querySelector('.mast h1');
                if (h1) h1.textContent = title;
                const mapTitle = $('map-title');
                if (mapTitle) mapTitle.textContent = title;
            }

            fillForm(false);
            if ([...$('from').options].some((o) => o.value === prevFrom)) $('from').value = prevFrom;
            if ([...$('to').options].some((o) => o.value === prevTo)) $('to').value = prevTo;
            $('step-free').checked = prevStepFree;
            renderDirectory();
            updateSwapButton();

            const targetFloor = fresh.floors.some((f) => f.floor_code === prevFloor)
                ? prevFloor
                : fresh.floors[0]?.floor_code;
            if (targetFloor) state.floor = targetFloor;

            const nextFloor = fresh.floors.find((f) => f.floor_code === state.floor);
            $('model').disabled = !nextFloor?.model_url;
            if (!prevPlan || prevPlan.width_px !== nextFloor?.plan?.width_px || prevPlan.height_px !== nextFloor?.plan?.height_px || prevPlan.world_origin_x_m !== nextFloor?.plan?.world_origin_x_m || prevPlan.world_origin_y_m !== nextFloor?.plan?.world_origin_y_m) {
                fit();
            }

            $('steps').dataset.empty = hasNavigableGraph() ? t('pick') : t('noRoutes');
            render();
            showArButton();
            if (state.route) {
                askRoute({ quiet: true });
            } else {
                showSummary(hasNavigableGraph() ? t('pick') : t('noRoutes'));
            }
        } catch {
            // Leave the current view untouched on transient background fetch failures.
        } finally {
            state.refreshingData = false;
        }
    }

    function fillForm(applyConfig = true) {
        const places = state.data.places;
        const from = $('from');
        const to = $('to');
        from.innerHTML = '';
        to.innerHTML = '';
        option(from, '', t('chooseStart'));
        option(to, '', t('chooseDest'));

        if (places.checkpoints.length) {
            const qr = group(from, t('qr'));
            places.checkpoints.forEach((item) => option(from, item.place, `${item.label || item.checkpoint_code} (${item.floor_code})`, qr));
        }
        // Linked shops by their synced name; unlinked units (when shown) by sign/code; unplaced mall shops in To marked not on map yet.
        const shops = places.shops || [];
        const units = places.units.filter((unit) => !unit.shop_id);
        const unplacedShops = places.unplaced_shops || [];
        if (shops.length || units.length) {
            const shopsFrom = group(from, t('shops'));
            shops.forEach((shop) => option(from, shop.place, syncedShopLabel(shop), shopsFrom));
            units.forEach((unit) => option(from, unit.place, shopLabel(unit), shopsFrom));
        }
        if (shops.length || units.length || unplacedShops.length) {
            const shopsTo = group(to, t('shops'));
            shops.forEach((shop) => option(to, shop.place, syncedShopLabel(shop), shopsTo));
            units.forEach((unit) => option(to, unit.place, shopLabel(unit), shopsTo));
            unplacedShops.forEach((shop) => {
                const codes = (shop.codes || []).filter(Boolean).join(', ');
                option(to, shop.place, `${shop.name}${codes ? ` (${codes})` : ''} · ${t('notOnMap')}`, shopsTo);
            });
        }
        if (places.facility_types.length) {
            const nearest = group(to, t('nearest'));
            places.facility_types.forEach((item) => option(to, item.place, `${t('nearest')}: ${typeName(item.type)}`, nearest));
        }
        const nodes = (places.end_points || []).filter((item) => (item.kind || 'node') === 'node');
        if (nodes.length) {
            const pointsTo = group(to, t('points'));
            nodes.forEach((item) => option(to, item.place, `${item.name} (${item.floor_code})${item.open_now === false ? ` · ${t('closed')}` : ''}`, pointsTo));
        }
        const unplacedFacilities = places.unplaced_facilities || [];
        if (places.facilities.length || unplacedFacilities.length) {
            const facilities = group(to, t('facilities'));
            places.facilities.forEach((item) => option(to, item.place, `${item.name} (${item.floor_code})${item.open_now === false ? ` · ${t('closed')}` : ''}`, facilities));
            unplacedFacilities.forEach((item) => option(to, item.place, `${item.name}${item.floor_code ? ` (${item.floor_code})` : ''} · ${t('notOnMap')}`, facilities));
        }

        if (applyConfig && config.from) setSelect(from, config.from);
        if (applyConfig && config.to.length) setSelect(to, config.to[0]);
        if (applyConfig) $('step-free').checked = !!config.stepFree;
    }

    function translateChrome() {
        document.querySelectorAll('[data-t]').forEach((element) => { element.textContent = t(element.dataset.t); });
        $('steps').dataset.empty = t('pick');
        $('search').placeholder = t('search');
    }

    function setDirectoryOpen(open) {
        const list = $('directory');
        list.hidden = !open;
        $('search').setAttribute('aria-expanded', String(open));
    }

    function renderDirectory() {
        const list = $('directory');
        list.replaceChildren();
        const query = $('search').value.trim().toLocaleLowerCase();
        for (const entry of $('to').options) {
            if (!entry.value || !entry.textContent.toLocaleLowerCase().includes(query)) continue;
            const button = document.createElement('button');
            button.type = 'button';
            button.role = 'option';
            button.textContent = entry.textContent;
            button.setAttribute('aria-pressed', String(entry.selected));
            button.addEventListener('click', () => {
                $('to').value = entry.value;
                $('to').dispatchEvent(new Event('change'));
                $('search').value = '';
                $('search-clear').hidden = true;
                setDirectoryOpen(false);
                if (isUnplacedPlace(entry.value) || $('from').value) {
                    askRoute();
                } else {
                    $('from').focus();
                }
            });
            list.appendChild(button);
        }
        if (!list.children.length) list.textContent = query === '' ? t('noPlaces') : t('noMatch');
    }

    function updateSwapButton() {
        const fromVal = $('from').value;
        const toVal = $('to').value;
        const canSwap = Boolean(fromVal && toVal)
            && !toVal.startsWith('facility-type:')
            && !isUnplacedPlace(toVal)
            && [...$('from').options].some((o) => o.value === toVal)
            && [...$('to').options].some((o) => o.value === fromVal);
        $('swap').disabled = !canSwap;
    }

    let wantsModel = false;
    let activeModel = null;
    let modelRequest = 0;
    function showPlan() {
        modelRequest++;
        activeModel?.dispose();
        activeModel = null;
        $('scene').hidden = true;
        $('flat').setAttribute('aria-pressed', 'true');
        $('model').setAttribute('aria-pressed', 'false');
        $('model-status').textContent = '';
    }

    async function selectView(useModel) {
        wantsModel = useModel;
        showPlan();
        const url = state.data?.floors.find(f => f.floor_code === state.floor)?.model_url;
        $('model').disabled = !url;
        if (!useModel || !url) return;
        const request = modelRequest;
        $('model-status').textContent = t('loadingModel');
        try {
            const { loadFloorScene } = await import('./floor-scene.js');
            if (request !== modelRequest) return;
            const model = await loadFloorScene($('scene'), url);
            if (request !== modelRequest) { model.dispose(); return; }
            activeModel = model;
            $('scene').hidden = false;
            model.mount();
            model.route(state.route?.path, state.floor);
            $('flat').setAttribute('aria-pressed', 'false');
            $('model').setAttribute('aria-pressed', 'true');
            $('model-status').textContent = '';
        } catch {
            if (request !== modelRequest) return;
            wantsModel = false;
            showPlan();
            $('model-status').textContent = t('modelFailed');
        }
    }

    function isUnplacedPlace(place) {
        return typeof place === 'string' && (place.startsWith('unplaced-shop:') || place.startsWith('unplaced-facility:'));
    }

    // ---- route ------------------------------------------------------------
    let routeRequest = 0;
    async function askRoute(options = {}) {
        const from = $('from').value;
        const to = $('to').value;
        if (isUnplacedPlace(to)) {
            state.route = null;
            state.routeKey = null;
            $('steps').replaceChildren();
            showArButton();
            showSummary(t('notOnMapSummary'), true);
            return;
        }
        if (!from || !to) {
            state.route = null;
            state.routeKey = null;
            showArButton();
            showSummary(hasNavigableGraph() ? t('pick') : t('noRoutes'));
            return;
        }
        if (!(state.data?.edges?.length)) {
            state.route = null;
            state.routeKey = null;
            showArButton();
            showSummary(t('noRoutes'), true);
            return;
        }
        if (options.quiet && $('go').disabled) return;
        const request = ++routeRequest;
        const stops = config.to.length > 1 && to === config.to[0] ? config.to : [to];
        $('go').disabled = true;
        try {
            const route = await call(config.routeUrl, { from, to: stops, step_free: $('step-free').checked ? 1 : 0, cost: config.cost });
            if (request !== routeRequest) return;
            const changed = options.quiet && state.route && JSON.stringify(route.path) !== JSON.stringify(state.route.path);
            if (options.quiet && !changed) return;
            state.route = route;
            state.routeKey = currentRouteKey();
            if (!options.quiet) {
                setFloor(route.path[0].floor_code, false);
                focus();
            }
            render();
            showRoute(changed);
            showArButton();
            post('route', { total: route.total, floors: route.floors, from: route.from, to: route.to, step_free: route.step_free, steps: route.steps.map((step) => ({ type: step.type, instruction: step.instruction, floor_code: step.floor_code, length_m: step.length_m })) });
            scheduleRefresh();
        } catch (error) {
            if (request !== routeRequest) return;
            if (options.quiet && error.reason !== 'unreachable' && error.reason !== 'session') return;
            state.route = null;
            state.routeKey = null;
            showArButton();
            render();
            showSummary(error.message, true);
            $('steps').innerHTML = '';
            post('error', { reason: error.reason, message: error.message });
        } finally {
            if (request === routeRequest) $('go').disabled = false;
        }
    }

    // ---- AR directions (ISM-65) ---------------------------------------------
    // WebXR AR runs in Chrome on Android only, and not inside a frame of
    // another site, so the AR page opens in its own tab from a signed link.
    // Only a destination (To) is required; starting position (From) is optional
    // because the visitor aligns via camera/QR code in WebAR.
    function isAndroidDevice() {
        return /Android/i.test(navigator.userAgent)
            || (navigator.userAgentData && navigator.userAgentData.platform === 'Android');
    }

    async function checkAr() {
        if (window.isSecureContext && navigator.xr && typeof navigator.xr.isSessionSupported === 'function') {
            try {
                if (await navigator.xr.isSessionSupported('immersive-ar')) return true;
            } catch (error) {
                // The host page did not allow xr-spatial-tracking for this frame: fall back to Android check.
                if (isAndroidDevice()) return true;
            }
        }
        return isAndroidDevice();
    }

    function postSelection() {
        post('selection', { to: $('to').value || '', from: $('from').value || '', hasGraph: hasNavigableGraph(), step_free: $('step-free').checked });
    }

    function showArButton() {
        // The administrators' directions tester (ISM-204) has no AR link.
        $('ar').hidden = !config.arLinkUrl || !hasNavigableGraph();
        postSelection();
    }

    async function handleHostArLinkRequest(explicitTo) {
        if (!config.arLinkUrl) {
            post('ar-link', { error: 'AR is not offered here.', reason: 'admin_preview' });
            return;
        }
        const to = explicitTo || $('to').value;
        if (!to) {
            post('ar-link', { error: t('arPickTo'), reason: 'no_to' });
            return;
        }
        try {
            const link = await call(config.arLinkUrl, { to, from: $('from').value || '', step_free: $('step-free').checked ? 1 : 0, cost: config.cost, lang: config.lang });
            post('ar-link', { url: link.url });
        } catch (error) {
            post('ar-link', { error: error.message, reason: error.reason || 'failed' });
        }
    }

    async function openAr() {
        const to = $('to').value;
        if (!to) {
            showSummary(t('arPickTo'), true);
            post('ar-status', { ok: false, reason: 'no_to', message: t('arPickTo') });
            return;
        }
        const maybeSupported = isAndroidDevice() || (window.isSecureContext && Boolean(navigator.xr));
        if (!maybeSupported) {
            showSummary(t('arAndroidOnly'), true);
            post('ar-status', { ok: false, reason: 'android_required', message: t('arAndroidOnly') });
            return;
        }
        // Open the tab during the tap so mobile Chrome does not treat it as a pop-up.
        const tab = window.open('', '_blank');
        $('ar').disabled = true;
        try {
            const supported = await checkAr();
            state.ar = supported;
            if (!supported) {
                if (tab) tab.close();
                showSummary(t('arAndroidOnly'), true);
                post('ar-status', { ok: false, reason: 'android_required', message: t('arAndroidOnly') });
                return;
            }
            const link = await call(config.arLinkUrl, { to, from: $('from').value || '', step_free: $('step-free').checked ? 1 : 0, cost: config.cost, lang: config.lang });
            if (tab) {
                tab.location.href = link.url;
            } else {
                const summary = $('summary');
                summary.textContent = '';
                const anchor = document.createElement('a');
                anchor.href = link.url;
                anchor.target = '_blank';
                anchor.rel = 'noopener';
                anchor.textContent = t('openAr');
                summary.appendChild(anchor);
            }
        } catch (error) {
            if (tab) tab.close();
            showSummary(error.message, true);
        } finally {
            $('ar').disabled = false;
        }
    }

    function scheduleRefresh() {
        clearInterval(state.refresh);
        state.refresh = setInterval(() => {
            if (document.visibilityState !== 'visible') return;
            refreshMapData();
            if (state.route) askRoute({ quiet: true });
        }, 60000);
    }

    function showSummary(text, isError = false) {
        const summary = $('summary');
        summary.textContent = text;
        summary.classList.toggle('error', isError);
    }

    function floorName(code) {
        return state.data.floors.find((floor) => floor.floor_code === code)?.name ?? code;
    }

    function showRoute(changed) {
        const route = state.route;
        const floors = route.floors.map(floorName).join(' → ');
        showSummary(`${changed ? t('updated') + ' ' : ''}${route.total.minutes} ${t('min')} · ${Math.round(route.total.length_m)} ${t('m')} · ${floors}`);
        const list = $('steps');
        list.innerHTML = '';
        route.steps.forEach((step) => {
            const item = document.createElement('li');
            item.className = step.type;
            item.textContent = step.instruction;
            if (step.length_m > 0) {
                const meta = document.createElement('div');
                meta.className = 'meta';
                meta.textContent = `${Math.round(step.length_m)} ${t('m')} · ${Math.round(step.seconds)} ${t('s')} · ${t('floor')} ${step.floor_code}`;
                item.appendChild(meta);
            }
            item.addEventListener('click', () => {
                setFloor(step.floor_code, false);
                render();
                const node = state.nodes.get(step.node_code);
                if (node) centreOn(node.x, -node.y);
            });
            list.appendChild(item);
        });
        renderFloorTabs();
    }

    // ---- drawing ----------------------------------------------------------
    function element(name, attributes, parent) {
        const node = document.createElementNS(SVG, name);
        for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, value);
        if (parent) parent.appendChild(node);
        return node;
    }

    function floorBounds(code) {
        let minX = Infinity; let minY = Infinity; let maxX = -Infinity; let maxY = -Infinity;
        const grow = (x, y) => { minX = Math.min(minX, x); maxX = Math.max(maxX, x); minY = Math.min(minY, y); maxY = Math.max(maxY, y); };
        state.data.nodes.filter((node) => node.floor === code).forEach((node) => grow(node.x, node.y));
        const plan = state.data.floors.find((floor) => floor.floor_code === code)?.plan;
        if (plan) {
            grow(plan.world_origin_x_m, plan.world_origin_y_m);
            grow(plan.world_origin_x_m + plan.width_px * plan.metres_per_pixel, plan.world_origin_y_m - plan.height_px * plan.metres_per_pixel);
        }
        if (!isFinite(minX)) return { x: -10, y: -10, w: 20, h: 20 };
        const pad = Math.max(2, 0.06 * Math.max(maxX - minX, maxY - minY));
        return { x: minX - pad, y: -maxY - pad, w: maxX - minX + 2 * pad, h: maxY - minY + 2 * pad };
    }

    function applyView() {
        const v = state.view;
        $('map').setAttribute('viewBox', `${v.x} ${v.y} ${v.w} ${v.h}`);
    }

    function fit() {
        state.view = floorBounds(state.floor);
        applyView();
    }

    // A long mall fitted whole is a thin strip on a phone or a laptop, so the plan opens
    // on what the visitor needs: the route's part on this floor, else where they stand.
    // At least FOCUS.span metres stay in view so the shops around it can be read.
    const FOCUS = { span: 30, pad: 4 };

    function focusBounds(code) {
        const points = state.route
            ? state.route.path.filter((point) => point.floor_code === code).map((point) => ({ x: point.position.x, y: point.position.y }))
            : [startNode()].filter((node) => node && node.floor === code).map((node) => ({ x: node.x, y: node.y }));
        if (!points.length) return null;
        const xs = points.map((point) => point.x);
        const ys = points.map((point) => point.y);
        const middle = { x: (Math.min(...xs) + Math.max(...xs)) / 2, y: (Math.min(...ys) + Math.max(...ys)) / 2 };
        const w = Math.max(FOCUS.span, Math.max(...xs) - Math.min(...xs) + 2 * FOCUS.pad);
        const h = Math.max(FOCUS.span, Math.max(...ys) - Math.min(...ys) + 2 * FOCUS.pad);
        return { x: middle.x - w / 2, y: -middle.y - h / 2, w, h };
    }

    // Shows the route or the start on this floor; the whole floor when neither is on it.
    function focus() {
        const bounds = focusBounds(state.floor);
        if (!bounds) {
            fit();
            return;
        }
        state.view = bounds;
        applyView();
    }

    function centreOn(x, y) {
        state.view = { ...state.view, x: x - state.view.w / 2, y: y - state.view.h / 2 };
        applyView();
    }

    function setFloor(code, redraw = true) {
        if (!state.data.floors.some((floor) => floor.floor_code === code)) return;
        const changed = state.floor !== code;
        state.floor = code;
        if (changed) {
            focus();
            selectView(wantsModel);
            post('floor', { floor: code });
        }
        if (redraw) render();
    }

    function renderFloorTabs() {
        const tabs = $('floors');
        tabs.innerHTML = '';
        state.data.floors.forEach((floor) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.role = 'tab';
            button.textContent = floor.name;
            button.setAttribute('aria-selected', String(floor.floor_code === state.floor));
            if (state.route && state.route.floors.includes(floor.floor_code)) button.classList.add('on-route');
            button.addEventListener('click', () => setFloor(floor.floor_code));
            tabs.appendChild(button);
        });
    }

    function render() {
        activeModel?.route(state.route?.path, state.floor);
        const svg = $('map');
        [...svg.childNodes].forEach((child) => { if (child.nodeName !== 'title') svg.removeChild(child); });
        const code = state.floor;
        const layer = element('g', {}, svg);

        const plan = state.data.floors.find((floor) => floor.floor_code === code)?.plan;
        if (plan && plan.url) {
            element('image', {
                href: plan.url,
                x: plan.world_origin_x_m,
                y: -plan.world_origin_y_m,
                width: plan.width_px * plan.metres_per_pixel,
                height: plan.height_px * plan.metres_per_pixel,
                preserveAspectRatio: 'none',
                opacity: 0.9,
            }, layer);
        }

        state.data.edges.filter((edge) => edge[2] === code).forEach(([a, b, , status]) => {
            const from = state.nodes.get(a);
            const to = state.nodes.get(b);
            if (from && to) element('line', { x1: from.x, y1: -from.y, x2: to.x, y2: -to.y, class: 'walk' + (status === 'closed' ? ' closed' : '') }, layer);
        });

        const route = state.route;
        if (route) {
            let run = [];
            const flush = () => {
                if (run.length > 1) element('polyline', { points: run.map((point) => `${point.position.x},${-point.position.y}`).join(' '), class: 'route' }, layer);
                run = [];
            };
            route.path.forEach((point) => {
                if (point.floor_code === code) run.push(point);
                else flush();
            });
            flush();
        }

        state.data.nodes.filter((node) => node.floor === code && node.type !== 'junction').forEach((node) => {
            element('circle', { cx: node.x, cy: -node.y, r: node.type === 'checkpoint' ? 0.45 : 0.35, class: 'place ' + node.type }, layer);
            const label = node.type === 'checkpoint' ? 'QR' : (state.data.labels[node.code] ?? null);
            const closed = state.data.closed.includes(node.code);
            if (label) element('text', { x: node.x + 0.6, y: -node.y + 0.3, class: 'label' + (closed ? ' closed' : '') }, layer).textContent = closed ? `${label} · ${t('closed')}` : label;
        });

        if (!route) {
            const start = startNode();
            if (start && start.floor === code) {
                element('circle', { cx: start.x, cy: -start.y, r: 0.8, class: 'marker-start' }, layer);
                element('text', { x: start.x + 1, y: -start.y - 0.8, class: 'label' }, layer).textContent = t('youAreHere');
            }
        }

        if (route) {
            const first = route.path[0];
            const last = route.path[route.path.length - 1];
            if (first.floor_code === code) {
                element('circle', { cx: first.position.x, cy: -first.position.y, r: 0.8, class: 'marker-start' }, layer);
                element('text', { x: first.position.x + 1, y: -first.position.y - 0.8, class: 'label' }, layer).textContent = t('youAreHere');
            }
            if (last.floor_code === code) element('circle', { cx: last.position.x, cy: -last.position.y, r: 0.8, class: 'marker-end' }, layer);
            route.steps.filter((step) => step.type === 'connector' && step.floor_code === code).forEach((step) => {
                const node = state.nodes.get(step.node_code);
                if (!node) return;
                const arrow = route.path.findIndex((point) => point.node_code === step.node_code);
                const up = arrow >= 0 && route.path[arrow + 1] && route.path[arrow + 1].position.z > route.path[arrow].position.z;
                const hop = element('text', { x: node.x + 0.8, y: -node.y - 0.6, class: 'hop', role: 'button', tabindex: 0 }, layer);
                hop.textContent = `${up ? '↑' : '↓'} ${floorName(step.to_floor_code)}`;
                const go = () => setFloor(step.to_floor_code);
                hop.addEventListener('click', go);
                hop.addEventListener('keydown', (event) => { if (event.key === 'Enter') go(); });
            });
        }
        renderFloorTabs();
    }

    // ---- pan and zoom -----------------------------------------------------
    // The plan zooms between 3 m and 2 km across. Points come from the plan's screen
    // transform, so the place under the pointer (or between two fingers) stays under
    // it even when the plan is letterboxed in a frame of another shape.
    const ZOOM = { min: 3, max: 2000, button: 1.3, wheel: 1.15, key: 1.2, tap: 1.8 };

    function svgPoint(event) {
        const matrix = $('map').getScreenCTM();
        if (!matrix) return { x: state.view.x + state.view.w / 2, y: state.view.y + state.view.h / 2 };
        const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(matrix.inverse());
        return { x: point.x, y: point.y };
    }

    function metresPerPixel() {
        const matrix = $('map').getScreenCTM();
        return matrix && matrix.a ? 1 / matrix.a : state.view.w / Math.max(1, $('map').getBoundingClientRect().width);
    }

    function zoom(factor, centre) {
        const c = centre || { x: state.view.x + state.view.w / 2, y: state.view.y + state.view.h / 2 };
        const w = Math.min(ZOOM.max, Math.max(ZOOM.min, state.view.w * factor));
        const h = state.view.h * (w / state.view.w);
        state.view = { x: c.x - (c.x - state.view.x) * (w / state.view.w), y: c.y - (c.y - state.view.y) * (h / state.view.h), w, h };
        applyView();
    }

    function pan(dxPixels, dyPixels, from = state.view) {
        const scale = metresPerPixel();
        state.view = { ...from, x: from.x - dxPixels * scale, y: from.y - dyPixels * scale };
        applyView();
    }

    function bindPanZoom() {
        const svg = $('map');
        const middle = (points) => ({ clientX: (points[0].x + points[1].x) / 2, clientY: (points[0].y + points[1].y) / 2 });
        const spread = (points) => Math.hypot(points[0].x - points[1].x, points[0].y - points[1].y);
        svg.addEventListener('wheel', (event) => { event.preventDefault(); zoom(event.deltaY > 0 ? ZOOM.wheel : 1 / ZOOM.wheel, svgPoint(event)); }, { passive: false });
        svg.addEventListener('dblclick', (event) => { event.preventDefault(); zoom(1 / ZOOM.tap, svgPoint(event)); });
        svg.addEventListener('pointerdown', (event) => {
            try { svg.setPointerCapture(event.pointerId); } catch { /* the pointer is already gone */ }
            if (state.pointers.size === 0) state.pinched = false;
            state.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            state.drag = { x: event.clientX, y: event.clientY, view: { ...state.view } };
        });
        svg.addEventListener('pointermove', (event) => {
            if (!state.pointers.has(event.pointerId)) return;
            const before = [...state.pointers.values()];
            state.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            if (state.pointers.size === 2) {
                // Two fingers: the plan follows their midpoint and zooms with their spread around it.
                const after = [...state.pointers.values()];
                state.pinched = true;
                if (before.length === 2 && spread(after) > 0) {
                    const from = middle(before); const to = middle(after);
                    pan(to.clientX - from.clientX, to.clientY - from.clientY);
                    zoom(spread(before) / spread(after), svgPoint(to));
                }
                return;
            }
            if (state.drag && !state.pinched) pan(event.clientX - state.drag.x, event.clientY - state.drag.y, state.drag.view);
        });
        const end = (event) => {
            const start = state.drag;
            state.pointers.delete(event.pointerId);
            state.drag = null;
            // A second quick tap on the same spot zooms in there (touch and pen; a mouse has dblclick).
            if (event.type !== 'pointerup' || event.pointerType === 'mouse' || !start || state.pinched || state.pointers.size) return;
            const tap = { x: event.clientX, y: event.clientY, at: event.timeStamp };
            if (Math.hypot(tap.x - start.x, tap.y - start.y) > 10) { state.tap = null; return; }
            if (state.tap && tap.at - state.tap.at < 350 && Math.hypot(tap.x - state.tap.x, tap.y - state.tap.y) < 30) {
                state.tap = null;
                zoom(1 / ZOOM.tap, svgPoint(event));
            } else {
                state.tap = tap;
            }
        };
        svg.addEventListener('pointerup', end);
        svg.addEventListener('pointercancel', end);
        svg.addEventListener('keydown', (event) => {
            const step = state.view.w * 0.1;
            const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
            if (moves[event.key]) {
                event.preventDefault();
                state.view = { ...state.view, x: state.view.x + moves[event.key][0], y: state.view.y + moves[event.key][1] };
                applyView();
            } else if (event.key === '+' || event.key === '=') zoom(1 / ZOOM.key);
            else if (event.key === '-') zoom(ZOOM.key);
        });
        $('zoom-in').addEventListener('click', () => zoom(1 / ZOOM.button));
        $('zoom-out').addEventListener('click', () => zoom(ZOOM.button));
        $('zoom-fit').addEventListener('click', fit);
    }

    // The floor of the start place, so a scanned QR code opens where the visitor stands.
    function startFloor() {
        const places = state.data.places;
        const from = config.from || '';
        const match = [...places.checkpoints, ...places.units, ...places.facilities, ...(places.end_points || [])].find((item) => item.place === from);
        if (match) return match.floor_code;
        const shop = (places.shops || []).find((item) => item.place === from);
        if (shop) return shop.floor_codes[0] ?? null;
        if (from.startsWith('node:')) return state.nodes.get(from.slice(5))?.floor ?? null;
        return null;
    }

    // The node of the chosen start when it is a QR code or a graph node.
    function startNode() {
        const from = $('from').value || '';
        if (from.startsWith('node:')) return state.nodes.get(from.slice(5)) ?? null;
        const checkpoint = state.data.places.checkpoints.find((item) => item.place === from);
        return checkpoint ? state.nodes.get(checkpoint.node_code) ?? null : null;
    }

    // ---- start ------------------------------------------------------------
    async function start() {
        translateChrome();
        showSummary(t('loading'));
        try {
            state.data = await call(config.dataUrl);
        } catch (error) {
            showSummary(error.message, true);
            post('error', { reason: error.reason, message: error.message });
            return;
        }
        state.fingerprint = mapFingerprint(state.data);
        state.data.nodes.forEach((node) => state.nodes.set(node.code, node));
        state.data.signs = state.data.signs || {};
        state.data.labels = state.data.labels || {};
        state.data.closed = state.data.closed || [];
        fillForm();
        renderDirectory();
        updateSwapButton();
        setDirectoryOpen(false);
        const onSearchInput = () => {
            $('search-clear').hidden = $('search').value === '';
            renderDirectory();
            setDirectoryOpen(true);
        };
        $('search').addEventListener('focus', () => {
            renderDirectory();
            setDirectoryOpen(true);
        });
        $('search').addEventListener('input', onSearchInput);
        $('search-clear').addEventListener('click', () => {
            $('search').value = '';
            $('search-clear').hidden = true;
            renderDirectory();
            setDirectoryOpen(true);
            $('search').focus();
        });
        document.addEventListener('pointerdown', (event) => {
            if (!event.target.closest('.search-wrap')) setDirectoryOpen(false);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') setDirectoryOpen(false);
        });
        $('swap').addEventListener('click', () => {
            if ($('swap').disabled) return;
            const fromVal = $('from').value;
            const toVal = $('to').value;
            $('from').value = toVal;
            $('to').value = fromVal;
            updateSwapButton();
            renderDirectory();
            askRoute();
        });
        $('flat').addEventListener('click', () => {
            const wasModel = wantsModel;
            selectView(false);
            if (wasModel) refreshMapData();
        });
        $('model').addEventListener('click', () => selectView(true));
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') refreshMapData();
        });
        bindPanZoom();
        setFloor(startFloor() ?? state.data.floors[0].floor_code, false);
        render();
        $('ask').addEventListener('submit', (event) => { event.preventDefault(); askRoute(); });
        const onRouteInputChange = () => {
            showArButton();
            updateSwapButton();
            renderDirectory();
            if ($('from').value && $('to').value && hasNavigableGraph()) {
                askRoute();
            } else if (!$('from').value && !state.route) {
                render();
            }
        };
        $('from').addEventListener('change', onRouteInputChange);
        $('to').addEventListener('change', onRouteInputChange);
        $('step-free').addEventListener('change', onRouteInputChange);
        $('ar').addEventListener('click', openAr);
        showArButton();
        checkAr().then((supported) => { state.ar = supported; showArButton(); });
        $('app').setAttribute('aria-busy', 'false');
        post('ready', { floors: state.data.floors.map((floor) => floor.floor_code), name: state.data.map.name });
        if (!hasNavigableGraph()) {
            $('steps').dataset.empty = t('noRoutes');
        }
        scheduleRefresh();
        if ($('from').value && $('to').value && hasNavigableGraph()) askRoute();
        else showSummary(hasNavigableGraph() ? t('pick') : t('noRoutes'));
    }

    start();
})();
