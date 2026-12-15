/**
 * Test directions (ISM-204). The visitors' map runs in the frame and posts
 * ism-map:selection, ism-map:route and ism-map:error to this page. With
 * diagnostics on, each new route (or refusal) is described by the admin
 * diagnostics endpoint, which uses the visitors' route engine.
 */
(() => {
    const root = document.querySelector('.directions-test');
    const frame = document.getElementById('directions-viewer');
    if (!root || !frame) return;
    const $ = (id) => document.getElementById(id);
    const toggle = $('diagnostics-toggle');
    const panel = $('diagnostics');
    const KEY = 'ism-directions-diagnostics';
    let selection = { from: '', to: '' };
    let lastAsked = null;
    let request = 0;

    const element = (tag, attributes = {}, children = []) => {
        const node = document.createElement(tag);
        for (const [name, value] of Object.entries(attributes)) {
            if (name === 'text') node.textContent = value;
            else node.setAttribute(name, value);
        }
        for (const child of children) node.append(child);
        return node;
    };
    const metres = (value) => `${Number(value).toFixed(1)} m`;
    const seconds = (value) => `${Math.round(Number(value))} s`;

    function renderGraph(graph) {
        const box = $('diagnostics-graph');
        box.replaceChildren();
        const floors = graph.floors.map((floor) => `${floor.name} (${floor.floor_code}): ${floor.nodes}`).join(' · ');
        const connectors = graph.connectors.length ? graph.connectors.map((c) => `${c.name} (${c.type})`).join(', ') : 'none';
        box.append(
            element('h3', { text: 'Graph' }),
            element('dl', { class: 'directions-facts' }, [
                element('dt', { text: 'Map' }), element('dd', { text: graph.status === 'published' ? 'published' : 'draft' }),
                element('dt', { text: 'Nodes' }), element('dd', { text: `${graph.nodes} (${floors || 'no floors'})` }),
                element('dt', { text: 'Nodes without walkways' }), element('dd', { text: String(graph.nodes_without_walkways) }),
                element('dt', { text: 'Walkway records' }), element('dd', { text: `${graph.edges_open} open, ${graph.edges_closed} closed (one per direction)` }),
                element('dt', { text: 'Lifts, escalators, stairs' }), element('dd', { text: connectors }),
                element('dt', { text: 'QR codes placed' }), element('dd', { text: String(graph.qr_codes) }),
            ]),
        );
    }

    function renderRoute(data) {
        const box = $('diagnostics-route');
        box.replaceChildren();
        if (data.error) {
            box.append(
                element('h3', { text: 'No route' }),
                element('p', { class: 'warn', text: `${data.error.message} (${data.error.reason})` }),
            );
            if (data.error.explanation.length) {
                box.append(element('ul', { class: 'directions-why' }, data.error.explanation.map((line) => element('li', { text: line }))));
            }
            return;
        }
        const route = data.route;
        box.append(
            element('h3', { text: 'Route' }),
            element('p', { text: `${route.from.label} → ${route.to.map((stop) => stop.label).join(' → ')}: ${metres(route.total.length_m)}, ${seconds(route.total.seconds)}, by ${route.cost}${route.step_free ? ', step-free' : ''}; floors ${route.floors.join(', ')}.` }),
        );
        if (data.connectors_used.length) {
            box.append(element('p', { text: 'Takes: ' + data.connectors_used.map((c) => `${c.name} (${c.type}, ${c.from_floor} → ${c.to_floor})`).join(', ') }));
        }
        const rows = data.segments.map((segment, index) => element('tr', {}, [
            element('td', { text: String(index + 1) }),
            element('td', { text: segment.from }),
            element('td', { text: segment.to }),
            element('td', { text: segment.floor_code === segment.to_floor_code ? segment.floor_code : `${segment.floor_code} → ${segment.to_floor_code}` }),
            element('td', { text: metres(segment.length_m) }),
            element('td', { text: seconds(segment.seconds) }),
            element('td', { text: segment.step_free ? 'yes' : 'no' }),
            element('td', { text: segment.connector ? segment.connector.name : '' }),
        ]));
        box.append(element('div', { class: 'table-scroll' }, [element('table', { class: 'directions-segments' }, [
            element('caption', { text: `${data.segments.length} segments` }),
            element('thead', {}, [element('tr', {}, ['#', 'From node', 'To node', 'Floor', 'Length', 'Time', 'Step-free', 'Connector'].map((h) => element('th', { text: h })))]),
            element('tbody', {}, rows),
        ])]));
    }

    async function describe() {
        if (!toggle.checked || !selection.from || !selection.to) return;
        const asked = JSON.stringify(selection);
        if (asked === lastAsked) return;
        lastAsked = asked;
        const mine = ++request;
        const url = new URL(root.dataset.diagnosticsUrl, location.href);
        url.searchParams.set('from', selection.from);
        url.searchParams.append('to[]', selection.to);
        if (selection.stepFree) url.searchParams.set('step_free', '1');
        $('diagnostics-status').textContent = 'Checking…';
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const body = await response.json().catch(() => ({}));
            if (mine !== request) return; // A newer route was asked for meanwhile.
            if (!response.ok) {
                $('diagnostics-status').textContent = body.message || `The diagnostics could not be loaded (${response.status}).`;
                return;
            }
            $('diagnostics-status').textContent = '';
            renderGraph(body.data.graph);
            renderRoute(body.data);
        } catch {
            if (mine === request) $('diagnostics-status').textContent = 'The diagnostics could not be loaded.';
        }
    }

    window.addEventListener('message', (event) => {
        if (event.source !== frame.contentWindow || event.origin !== location.origin) return;
        const data = event.data;
        if (!data || data.source !== 'ism-map') return;
        if (data.type === 'ism-map:selection') {
            selection = { from: data.from || '', to: data.to || '', stepFree: Boolean(data.step_free) };
        } else if (data.type === 'ism-map:route') {
            lastAsked = null;
            describe();
        } else if (data.type === 'ism-map:error') {
            lastAsked = null;
            describe();
        }
    });

    try {
        toggle.checked = localStorage.getItem(KEY) === '1';
    } catch {}
    panel.hidden = !toggle.checked;
    toggle.addEventListener('change', () => {
        panel.hidden = !toggle.checked;
        try {
            localStorage.setItem(KEY, toggle.checked ? '1' : '0');
        } catch {}
        lastAsked = null;
        describe();
    });
})();
