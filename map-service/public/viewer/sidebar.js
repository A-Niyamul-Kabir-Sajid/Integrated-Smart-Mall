(() => {
    const app = document.getElementById('app');
    const panel = document.getElementById('viewer-sidebar');
    const toggle = document.getElementById('toggle-sidebar');
    const divider = document.getElementById('panel-divider');
    const narrow = matchMedia('(max-width: 800px)');
    const extent = () => narrow.matches ? app.clientHeight : app.clientWidth;
    const maximum = () => narrow.matches ? 80 : 75;
    const percentage = () => 100 * (narrow.matches ? panel.offsetHeight : panel.offsetWidth) / extent();

    function reportSize() {
        if (panel.hidden || !extent()) return;
        divider.setAttribute('aria-orientation', narrow.matches ? 'horizontal' : 'vertical');
        divider.setAttribute('aria-valuemax', maximum());
        const value = Math.round(percentage());
        divider.setAttribute('aria-valuenow', value);
        divider.setAttribute('aria-valuetext', value + '%');
    }

    function resize(value) {
        const size = Math.max(25, Math.min(maximum(), value));
        app.style.setProperty(narrow.matches ? '--panel-height' : '--panel-width', size + '%');
        reportSize();
    }

    toggle.addEventListener('click', () => {
        const hidden = !panel.hidden;
        panel.hidden = divider.hidden = hidden;
        app.classList.toggle('panel-hidden', hidden);
        toggle.setAttribute('aria-expanded', String(!hidden));
        toggle.title = hidden ? 'Show sidebar' : 'Hide sidebar';
        toggle.setAttribute('aria-label', toggle.title);
        reportSize();
    });

    let drag = null;
    const coordinate = event => narrow.matches ? -event.clientY : event.clientX;
    divider.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0) return;
        drag = { start: coordinate(event), size: percentage(), id: event.pointerId };
        divider.setPointerCapture(event.pointerId);
    });
    divider.addEventListener('pointermove', event => {
        if (drag?.id === event.pointerId) resize(drag.size + 100 * (coordinate(event) - drag.start) / extent());
    });
    divider.addEventListener('lostpointercapture', () => { drag = null; });
    divider.addEventListener('keydown', event => {
        const value = percentage();
        const sizes = narrow.matches ? { ArrowUp: value + 2, ArrowDown: value - 2 } : { ArrowRight: value + 2, ArrowLeft: value - 2 };
        sizes.Home = 25;
        sizes.End = maximum();
        if (!Object.hasOwn(sizes, event.key)) return;
        event.preventDefault();
        resize(sizes[event.key]);
    });
    new ResizeObserver(reportSize).observe(app);
    reportSize();
})();
