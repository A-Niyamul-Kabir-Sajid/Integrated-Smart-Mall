/**
 * Plain helpers of the 3D editor for the navigation graph (ISM-114): picking
 * nodes and walkways by where they are drawn on the screen, the text of node
 * labels, a node's walkways and the counts of what a map has now. No three.js
 * and no DOM, so Node can test them (tests/js/graph-tools.test.mjs).
 */

/** Pixels around a node, and either side of a walkway, that count as a click on it. */
export const NODE_PICK_PX = 14;
export const EDGE_PICK_PX = 7;

/**
 * Distance in pixels from (px, py) to the segment a–b.
 */
export function distanceToSegment(px, py, ax, ay, bx, by) {
    const dx = bx - ax;
    const dy = by - ay;
    const lengthSquared = dx * dx + dy * dy;
    const t = lengthSquared < 1e-9 ? 0 : Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / lengthSquared));
    return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
}

/**
 * The node or walkway drawn under a screen position. Nodes win over walkways:
 * the nearest node within NODE_PICK_PX, otherwise the nearest walkway within
 * EDGE_PICK_PX. Things behind the camera (depth > 1) are left out.
 *
 * @param {{ nodes: Array<{ code: string, x: number, y: number, depth: number }>, edges: Array<{ index: number, ax: number, ay: number, bx: number, by: number, depth: number }> }} drawn  screen positions
 * @returns {{ kind: 'node', code: string, distance: number } | { kind: 'edge', index: number, distance: number } | null}
 */
export function pickOnScreen(drawn, x, y, nodeRadius = NODE_PICK_PX, edgeRadius = EDGE_PICK_PX) {
    let best = null;
    for (const node of drawn.nodes ?? []) {
        if (!(node.depth <= 1)) {
            continue;
        }
        const distance = Math.hypot(node.x - x, node.y - y);
        if (distance <= nodeRadius && (!best || distance < best.distance - 0.01 || (Math.abs(distance - best.distance) <= 0.01 && node.depth < best.depth))) {
            best = { kind: 'node', code: node.code, distance, depth: node.depth };
        }
    }
    if (best) {
        return { kind: 'node', code: best.code, distance: best.distance };
    }
    for (const edge of drawn.edges ?? []) {
        if (!(edge.depth <= 1)) {
            continue;
        }
        const distance = distanceToSegment(x, y, edge.ax, edge.ay, edge.bx, edge.by);
        if (distance <= edgeRadius && (!best || distance < best.distance)) {
            best = { kind: 'edge', index: edge.index, distance };
        }
    }
    return best;
}

/**
 * The text of a node's label: its name, or (mode "codes") its name and code,
 * or only its code when it has no name. Null when nothing is shown.
 *
 * @param {{ code: string, label?: string|null }} node
 * @param {'names'|'codes'|'none'} mode
 * @returns {{ title: string, subtitle: string|null } | null}
 */
export function nodeLabel(node, mode) {
    if (mode === 'none') {
        return null;
    }
    const name = (node.label ?? '').trim();
    if (mode === 'codes') {
        return name ? { title: name, subtitle: node.code } : { title: node.code, subtitle: null };
    }
    return name ? { title: name, subtitle: null } : null;
}

/**
 * The walkways of a node, each seen from that node: the other node, the
 * length and which way it can be walked ("both", "out" from this node or
 * "in" towards it).
 *
 * @param {string} code
 * @param {Array<{ from: string, to: string, direction: 'both'|'forward'|'backward', step_free: boolean, closed: boolean, connector: boolean, length_m: number }>} edges
 * @param {Map<string, { code: string, label?: string|null, floor: string }>} nodesByCode
 */
export function walkwaysOf(code, edges, nodesByCode) {
    const walkways = [];
    for (const edge of edges) {
        if (edge.from !== code && edge.to !== code) {
            continue;
        }
        const outward = edge.from === code;
        const other = nodesByCode.get(outward ? edge.to : edge.from);
        let way = 'both';
        if (edge.direction !== 'both') {
            way = (edge.direction === 'forward') === outward ? 'out' : 'in';
        }
        walkways.push({
            other: outward ? edge.to : edge.from,
            otherLabel: other?.label ?? null,
            otherFloor: other?.floor ?? null,
            length_m: edge.length_m,
            way,
            step_free: edge.step_free,
            closed: edge.closed,
            connector: edge.connector,
        });
    }
    return walkways.sort((a, b) => a.length_m - b.length_m || a.other.localeCompare(b.other));
}

/** How a walkway is walked, in words, seen from one of its nodes. */
export function describeWay(walkway) {
    const parts = [walkway.connector ? 'lift, escalator or stairs' : `${Number(walkway.length_m).toFixed(1)} m`];
    if (walkway.way === 'out') {
        parts.push('one way, away from here');
    } else if (walkway.way === 'in') {
        parts.push('one way, towards here');
    }
    if (!walkway.step_free) {
        parts.push('not step-free');
    }
    if (walkway.closed) {
        parts.push('closed now');
    }
    return parts.join(' · ');
}

/**
 * What the hover card over a node shows: its name, what it is, where (a node
 * is always on its floor's walking surface), its walkways and the places apps
 * route to it with.
 *
 * @param {object} node a node of the graph JSON
 * @param {{ typeName?: string, floorLevel?: number, walkways?: number, signs?: number }} context
 * @returns {{ title: string, lines: string[] }}
 */
export function nodeHoverCard(node, { typeName = node.type, floorLevel = 0, walkways = 0, signs = 0, visitors = '' } = {}) {
    const lines = [
        `${node.code} · ${typeName} · floor ${node.floor}`,
        node.what ?? typeName,
        `On the floor: x ${node.x.toFixed(2)}, y ${node.y.toFixed(2)}, ${(node.z - floorLevel).toFixed(2)} m above floor ${node.floor}`,
        `${walkways} walkway${walkways === 1 ? '' : 's'}${signs ? ` · ${signs} sign${signs === 1 ? '' : 's'} or ads tied here` : ''}`,
        `Route with ${(node.places ?? [`node:${node.code}`]).join(', ')}`,
    ];
    if (visitors) {
        lines.push(`Visitors: ${visitors}`);
    }
    return { title: node.label ?? node.code, lines };
}

/** What the hover card over a walkway shows. */
export function edgeHoverCard(edge) {
    const way = edge.direction === 'both' ? 'both ways' : `one way ${edge.direction === 'forward' ? `${edge.from} → ${edge.to}` : `${edge.to} → ${edge.from}`}`;
    return {
        title: `Walkway ${edge.from} – ${edge.to}`,
        lines: [
            `${edge.connector ? 'Lift, escalator or stairs' : `${Number(edge.length_m).toFixed(1)} m`} · ${way}`,
            `${edge.step_free ? 'step-free' : 'not step-free'}${edge.closed ? ' · closed now' : ''}`,
        ],
    };
}

/**
 * Counts of what a map has now, for the editor's summary: the graph after
 * every edit, not the numbers written in the map package.
 *
 * @param {{ nodes: Array<{ type: string }>, edges: Array<{ connector: boolean }> } | null} graph
 * @param {number} floors
 * @param {Array<unknown>} points
 * @param {Array<unknown>} paths
 */
/**
 * The nodes of a floor, nearest first to a mall position (horizontal
 * distance in metres).
 *
 * @returns {Array<{node: object, distance: number}>}
 */
export function nodesByDistance(nodes, floor, position) {
    return (nodes ?? [])
        .filter((node) => node.floor === floor)
        .map((node) => ({ node, distance: Math.hypot(node.x - position.x, node.y - position.y) }))
        .sort((a, b) => a.distance - b.distance || a.node.code.localeCompare(b.node.code));
}

/**
 * The node that stands for a shop sign or advertisement on its floor, as the
 * map service chooses it (AnnotationNodeTie in app/Services): the chosen node
 * while it is on that floor, else the nearest door of the sign's unit on that
 * floor, else the nearest node of the floor; null when the floor has none.
 */
export function tieNodeFor(annotation, nodes) {
    const onFloor = nodesByDistance(nodes, annotation.floor_code, annotation.position);
    if (!onFloor.length) {
        return null;
    }
    if (annotation.node_code && onFloor.some(({ node }) => node.code === annotation.node_code)) {
        return annotation.node_code;
    }
    const unit = annotation.unit_code ? `unit:${annotation.unit_code}` : null;
    const doors = unit ? onFloor.filter(({ node }) => node.type === 'entrance' && (node.places ?? []).includes(unit)) : [];
    return (doors.length ? doors : onFloor)[0].node.code;
}

export function graphCounts(graph, floors, points = [], paths = []) {
    const nodes = graph?.nodes ?? [];
    const edges = graph?.edges ?? [];
    const count = (type) => nodes.filter((node) => node.type === type).length;
    return {
        floors,
        nodes: nodes.length,
        walkways: edges.filter((edge) => !edge.connector).length,
        qr: count('checkpoint'),
        entrances: count('entrance'),
        connectors: edges.filter((edge) => edge.connector).length,
        points: points.length,
        paths: paths.length,
    };
}

/**
 * Which labels to show so that none covers another: the most important first
 * (higher priority, then nearer the camera), each kept only if its box does
 * not overlap a box already kept. Boxes are in screen pixels.
 *
 * @param {Array<{ id: unknown, x0: number, y0: number, x1: number, y1: number, priority: number, depth: number }>} boxes
 * @returns {Set<unknown>} the ids to show
 */
export function declutter(boxes, padding = 2) {
    const kept = [];
    const shown = new Set();
    const order = [...boxes].sort((a, b) => b.priority - a.priority || a.depth - b.depth);
    for (const box of order) {
        if (!(box.depth <= 1)) {
            continue;
        }
        const overlaps = kept.some((other) => box.x0 < other.x1 + padding && box.x1 + padding > other.x0 && box.y0 < other.y1 + padding && box.y1 + padding > other.y0);
        if (!overlaps) {
            kept.push(box);
            shown.add(box.id);
        }
    }
    return shown;
}

/**
 * Whether a path corner should snap to a node while drawing: nodes of the
 * floor within the snap distance, except the old corners of the path being
 * redrawn (they are replaced when it is saved).
 *
 * @param {Array<{ code: string, floor: string, x: number, y: number, label?: string|null }>} nodes
 * @returns {{ x: number, y: number, what: string, distance: number } | null}
 */
export function snapToNode(nodes, floorCode, x, y, snapM, redrawingKey = null) {
    let best = null;
    for (const node of nodes) {
        if (node.floor !== floorCode || (redrawingKey && node.code.startsWith(`W-${redrawingKey}-`))) {
            continue;
        }
        const distance = Math.hypot(node.x - x, node.y - y);
        if (distance <= snapM && (!best || distance < best.distance)) {
            best = { x: node.x, y: node.y, what: node.label ? `${node.label} (${node.code})` : node.code, distance };
        }
    }
    return best;
}

/** Corners closer than this (metres) are one corner: a double-click on the floor adds it once. */
export const SAME_CORNER_M = 0.05;

/**
 * Whether a new path corner falls on the previous one, so a double-click or a
 * second tap on the same spot does not draw a corner twice.
 *
 * @param {{ x: number, y: number }} previous
 * @param {{ x: number, y: number }} next
 */
export function sameCorner(previous, next) {
    return Math.hypot(next.x - previous.x, next.y - previous.y) < SAME_CORNER_M;
}

/**
 * The colours of the editor's scene, by role, with the CSS token each comes
 * from (decision D-027: theme/indoor.css) and the colour used when the page
 * has no such token.
 */
export const SCENE_COLOURS = {
    scene: ['--map-scene', 0xeef3f9],
    grid: ['--map-grid', 0xd5deea],
    gridMajor: ['--map-grid-major', 0x9fb2cc],
    walk: ['--map-walk', 0x0284c7],
    point: ['--map-point', 0xc026d3],
    shop: ['--map-shop', 0x16a34a],
    facility: ['--map-facility', 0xea580c],
    qr: ['--map-qr', 0x1d4ed8],
    lift: ['--map-lift', 0x7c3aed],
    stairs: ['--map-stairs', 0xd97706],
    closed: ['--map-closed', 0xdc2626],
    muted: ['--map-muted', 0x94a3b8],
    selected: ['--map-selected', 0x0f172a],
    casing: ['--map-casing', 0xffffff],
};

/**
 * The scene's colours as numbers for three.js, read from the theme's CSS
 * tokens. A token that is missing or not a #rrggbb (or #rgb) colour keeps its
 * fallback, so the editor always draws.
 *
 * @param {(token: string) => string|null|undefined} read  e.g. the value of getComputedStyle(document.documentElement).getPropertyValue
 * @returns {Record<keyof typeof SCENE_COLOURS, number>}
 */
export function sceneColours(read) {
    const colours = {};
    for (const [role, [token, fallback]] of Object.entries(SCENE_COLOURS)) {
        const value = String(read(token) ?? '').trim().toLowerCase();
        const short = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/.exec(value);
        const hex = short ? short.slice(1).map((digit) => digit + digit).join('') : /^#([0-9a-f]{6})$/.exec(value)?.[1];
        colours[role] = hex ? parseInt(hex, 16) : fallback;
    }
    return colours;
}
