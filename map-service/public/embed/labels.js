// Map labels of the embedded map that never pile up (ISM-190). Labels keep the
// same size on screen at every zoom; the most important are placed first and a
// label that would overlap one already placed is tried on the other side of its
// dot, then left out until the visitor zooms in. Loaded before embed.js as a
// plain script; tests/js/embed-labels.test.mjs runs it the same way.
(function (root) {
    'use strict';

    /**
     * @param {Array<{x: number, y: number, text: string, priority: number, fixed?: boolean, gap?: number, lift?: number}>} labels
     *   anchors in map units (SVG user units); `gap` and `lift` in screen pixels move the text right of and above the anchor
     * @param {number} unit  map units per screen pixel at the current zoom
     * @param {number} [fontPx]  text height on screen
     * @returns {Array<object>} the labels to draw, each with x, y (text start, baseline), size (font size in map units)
     */
    function placeLabels(labels, unit, fontPx = 11) {
        const size = fontPx * unit;
        const boxes = [];
        const overlaps = (box) => boxes.some((other) => box[0] < other[2] && box[2] > other[0] && box[1] < other[3] && box[3] > other[1]);
        const placed = [];
        const order = labels
            .map((label, index) => ({ label, index }))
            .sort((a, b) => (a.label.fixed === b.label.fixed ? 0 : a.label.fixed ? -1 : 1) || a.label.priority - b.label.priority || a.index - b.index);

        for (const { label } of order) {
            const width = Math.max(1, String(label.text).length) * 0.58 * size;
            const gap = (label.gap ?? 7) * unit;
            const baseline = label.y + 0.35 * size - (label.lift ?? 0) * unit;
            const pad = 1.5 * unit;
            const sides = [label.x + gap, label.x - gap - width];
            let chosen = null;
            for (const left of label.fixed ? sides.slice(0, 1) : sides) {
                const box = [left - pad, baseline - 0.85 * size - pad, left + width + pad, baseline + 0.25 * size + pad];
                if (label.fixed || !overlaps(box)) {
                    chosen = { left, box };
                    break;
                }
            }
            if (chosen === null) continue;
            boxes.push(chosen.box);
            placed.push({ ...label, x: chosen.left, y: baseline, size });
        }

        return placed;
    }

    root.IsmMapLabels = { placeLabels };
})(typeof window !== 'undefined' ? window : globalThis);
