/*
 * The 3D editor's two side panels: "Map and tools" on the left and the
 * Inspector (what is selected, then the map's and the Smart Mall app's
 * content) on the right.
 *
 * Desktop: each panel has a collapse button and a divider that resizes it
 * (drag, or the arrow keys); collapsing gives its space to the map. Phones and
 * narrow tablets (900 px or less): the map fills the screen and the panels open
 * as bottom drawers from the "Tools" and "Inspector" tabs, at most one at a
 * time. Panels are only shown or hidden, never redrawn, so searches, filters,
 * forms and the selection stay as they are.
 *
 * window.ismPanels lets viewer.js reveal a panel or a section of it.
 */
(() => {
    const app = document.getElementById('app');
    const narrow = matchMedia('(max-width: 900px)');
    const panels = {
        tools: { panel: document.getElementById('tools-panel'), toggle: document.getElementById('toggle-tools'), divider: document.getElementById('tools-divider'), tab: document.getElementById('drawer-tools'), catalogue: document.getElementById('tools-catalogue'), variable: '--tools-width', grows: 1, fallback: 24, name: 'map and tools' },
        inspector: { panel: document.getElementById('inspector-panel'), toggle: document.getElementById('toggle-inspector'), divider: document.getElementById('inspector-divider'), tab: document.getElementById('drawer-inspector'), catalogue: document.getElementById('inspector-catalogue'), variable: '--inspector-width', grows: -1, fallback: 26, name: 'selection and mall content' },
    };
    const MIN = 15;
    const MAX = 40;
    /** The open drawer on a narrow screen: null, 'tools' or 'inspector'. */
    let drawer = null;

    const isOpen = (key) => (narrow.matches ? drawer === key : !app.classList.contains(`${key}-collapsed`));

    /** Move the focus out of a panel that is about to be hidden, to the control that brings it back. */
    function keepFocus(key) {
        const { panel, toggle, tab } = panels[key];
        if (panel.contains(document.activeElement)) {
            (narrow.matches ? tab : toggle).focus({ preventScroll: true });
        }
    }

    function reportState() {
        for (const [key, { toggle, tab, divider, panel }] of Object.entries(panels)) {
            const desktopOpen = !app.classList.contains(`${key}-collapsed`);
            toggle.setAttribute('aria-expanded', String(desktopOpen));
            const verb = desktopOpen ? 'Hide' : 'Show';
            toggle.title = `${verb} ${panels[key].name}`;
            toggle.setAttribute('aria-label', toggle.title);
            tab.setAttribute('aria-expanded', String(drawer === key));
            if (desktopOpen && !narrow.matches && app.clientWidth) {
                const value = Math.round((100 * panel.offsetWidth) / app.clientWidth);
                divider.setAttribute('aria-valuenow', value);
                divider.setAttribute('aria-valuetext', `${value}%`);
            }
        }
        app.classList.toggle('drawer-tools', drawer === 'tools');
        app.classList.toggle('drawer-inspector', drawer === 'inspector');
    }

    /** Show or hide a panel (a drawer on narrow screens). */
    function setOpen(key, open) {
        if (narrow.matches) {
            if (!open && drawer === key) {
                keepFocus(key);
                drawer = null;
            } else if (open) {
                if (drawer && drawer !== key) {
                    keepFocus(drawer);
                }
                drawer = key;
            }
        } else {
            if (!open) {
                keepFocus(key);
            }
            app.classList.toggle(`${key}-collapsed`, !open);
        }
        reportState();
    }

    /** Scroll only this panel so that the element is at its top. */
    function scrollPanelTo(key, element) {
        const { panel } = panels[key];
        const top = element.getBoundingClientRect().top - panel.getBoundingClientRect().top + panel.scrollTop - 8;
        panel.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
    }

    /**
     * Show a panel, open one of its sections and scroll the panel (only) to it.
     * With soft, a hidden panel is not opened: the Inspector button gets a dot instead.
     */
    function reveal(key, { section = null, soft = false } = {}) {
        if (!isOpen(key)) {
            if (soft) {
                return false;
            }
            setOpen(key, true);
        }
        if (section) {
            const details = section.matches('.panel-section') ? section : section.querySelector('.panel-section') ?? section.closest('.panel-section');
            if (details) {
                details.open = true;
            }
            requestAnimationFrame(() => scrollPanelTo(key, section));
        }
        return true;
    }

    /** The section shortcuts of each panel: the panel's visible sections, each opening and scrolling to its section. */
    function renderCatalogues() {
        for (const [key, { panel, catalogue }] of Object.entries(panels)) {
            const sections = [...panel.querySelectorAll(':scope > section[data-section-label]')].filter((section) => !section.hidden);
            catalogue.hidden = sections.length === 0;
            catalogue.replaceChildren(...sections.map((section) => {
                const pill = document.createElement('button');
                pill.type = 'button';
                pill.style.setProperty('--pill-accent', section.style.getPropertyValue('--sec-accent') || '#64748b');
                const dot = document.createElement('span');
                dot.className = 'sec-dot';
                pill.append(dot, document.createTextNode(section.dataset.sectionLabel));
                pill.addEventListener('click', () => reveal(key, { section }));
                return pill;
            }));
        }
    }

    /** Whether the Inspector holds something now (a details or edit form, a new point, a sign or advertisement). */
    function watchSelection() {
        const parts = ['edit-form', 'editor', 'point-new'].map((id) => document.getElementById(id)).filter(Boolean);
        const update = () => app.classList.toggle('has-selection', parts.some((part) => !part.hidden));
        const observer = new MutationObserver(update);
        for (const part of parts) {
            observer.observe(part, { attributes: true, attributeFilter: ['hidden'] });
        }
        update();
    }

    for (const [key, item] of Object.entries(panels)) {
        item.toggle.addEventListener('click', () => setOpen(key, !isOpen(key)));
        item.tab.addEventListener('click', () => setOpen(key, drawer !== key));

        const percentage = () => (100 * item.panel.offsetWidth) / app.clientWidth;
        const resize = (value) => {
            const size = Math.max(MIN, Math.min(MAX, value));
            app.style.setProperty(item.variable, `${size}%`);
            reportState();
        };
        let drag = null;
        item.divider.addEventListener('pointerdown', (event) => {
            if (!event.isPrimary || event.button !== 0) return;
            drag = { start: event.clientX, size: percentage(), id: event.pointerId };
            item.divider.setPointerCapture(event.pointerId);
        });
        item.divider.addEventListener('pointermove', (event) => {
            if (drag?.id === event.pointerId) resize(drag.size + (item.grows * 100 * (event.clientX - drag.start)) / app.clientWidth);
        });
        item.divider.addEventListener('lostpointercapture', () => { drag = null; });
        item.divider.addEventListener('keydown', (event) => {
            const value = percentage();
            const sizes = { ArrowRight: value + 2 * item.grows, ArrowLeft: value - 2 * item.grows, Home: MIN, End: MAX };
            if (!Object.hasOwn(sizes, event.key)) return;
            event.preventDefault();
            resize(sizes[event.key]);
        });
    }

    narrow.addEventListener('change', () => {
        drawer = null;
        reportState();
    });
    new ResizeObserver(reportState).observe(app);
    // A section is shown or hidden by what the map and the administrator's access allow: the shortcuts follow.
    const sectionObserver = new MutationObserver(renderCatalogues);
    for (const { panel } of Object.values(panels)) {
        for (const section of panel.querySelectorAll(':scope > section[data-section-label]')) {
            sectionObserver.observe(section, { attributes: true, attributeFilter: ['hidden'] });
        }
    }
    renderCatalogues();
    watchSelection();
    reportState();

    window.ismPanels = { reveal, setOpen, isOpen, isNarrow: () => narrow.matches, scrollPanelTo, renderCatalogues };
})();
