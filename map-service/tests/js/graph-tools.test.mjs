// Run with: node --test tests/js/graph-tools.test.mjs   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as G from '../../public/viewer/graph-tools.js';

const nodesByCode = new Map([
    ['A', { code: 'A', label: 'Atrium centre', floor: 'G' }],
    ['B', { code: 'B', label: null, floor: 'G' }],
    ['C', { code: 'C', label: 'Toilets G', floor: 'G' }],
    ['L', { code: 'L', label: 'Central Lift', floor: '1' }],
]);
const edges = [
    { from: 'A', to: 'B', direction: 'both', step_free: true, closed: false, connector: false, length_m: 4.2 },
    { from: 'A', to: 'C', direction: 'forward', step_free: false, closed: true, connector: false, length_m: 2.5 },
    { from: 'B', to: 'A', direction: 'forward', step_free: true, closed: false, connector: false, length_m: 9.0 },
    { from: 'A', to: 'L', direction: 'both', step_free: true, closed: false, connector: true, length_m: 5.0 },
];

test('the distance to a walkway is measured to its nearest point, ends included', () => {
    assert.equal(G.distanceToSegment(5, 3, 0, 0, 10, 0), 3);
    assert.equal(G.distanceToSegment(-4, 3, 0, 0, 10, 0), 5);
    assert.equal(G.distanceToSegment(13, 4, 0, 0, 10, 0), 5);
    assert.equal(G.distanceToSegment(3, 4, 0, 0, 0, 0), 5);
});

test('a click picks the nearest node near it before any walkway, and nothing far away or behind the camera', () => {
    const drawn = {
        nodes: [
            { code: 'A', x: 100, y: 100, depth: 0.5 },
            { code: 'B', x: 110, y: 100, depth: 0.4 },
            { code: 'Hidden', x: 300, y: 300, depth: 1.2 },
        ],
        edges: [{ index: 7, ax: 100, ay: 100, bx: 100, by: 300, depth: 0.5 }],
    };
    assert.deepEqual(G.pickOnScreen(drawn, 103, 101), { kind: 'node', code: 'A', distance: Math.hypot(3, 1) });
    assert.equal(G.pickOnScreen(drawn, 108, 100).code, 'B');
    // Equally near: the one closer to the camera.
    assert.equal(G.pickOnScreen({ nodes: [{ code: 'Far', x: 0, y: 0, depth: 0.9 }, { code: 'Near', x: 0, y: 0, depth: 0.2 }], edges: [] }, 1, 1).code, 'Near');
    assert.deepEqual(G.pickOnScreen(drawn, 104, 200), { kind: 'edge', index: 7, distance: 4 });
    assert.equal(G.pickOnScreen(drawn, 300, 300), null);
    assert.equal(G.pickOnScreen(drawn, 150, 200), null);
    assert.equal(G.pickOnScreen({ nodes: [], edges: [{ index: 1, ax: 0, ay: 0, bx: 10, by: 0, depth: 1.5 }] }, 5, 0), null);
});

test('labels show names; codes only when asked; nothing when off', () => {
    assert.deepEqual(G.nodeLabel({ code: 'G-N0001', label: 'Atrium centre' }, 'names'), { title: 'Atrium centre', subtitle: null });
    assert.equal(G.nodeLabel({ code: 'G-N0002', label: null }, 'names'), null);
    assert.equal(G.nodeLabel({ code: 'G-N0002', label: '   ' }, 'names'), null);
    assert.deepEqual(G.nodeLabel({ code: 'G-N0001', label: 'Atrium centre' }, 'codes'), { title: 'Atrium centre', subtitle: 'G-N0001' });
    assert.deepEqual(G.nodeLabel({ code: 'G-N0002' }, 'codes'), { title: 'G-N0002', subtitle: null });
    assert.equal(G.nodeLabel({ code: 'G-N0001', label: 'Atrium centre' }, 'none'), null);
});

test('a node lists its walkways from its own side: the other node, the way it can be walked, nearest first', () => {
    const walkways = G.walkwaysOf('A', edges, nodesByCode);
    assert.deepEqual(walkways.map((w) => [w.other, w.otherLabel, w.way, w.length_m]), [
        ['C', 'Toilets G', 'out', 2.5],
        ['B', null, 'both', 4.2],
        ['L', 'Central Lift', 'both', 5.0],
        ['B', null, 'in', 9.0],
    ]);
    assert.equal(G.describeWay(walkways[0]), '2.5 m · one way, away from here · not step-free · closed now');
    assert.equal(G.describeWay(walkways[3]), '9.0 m · one way, towards here');
    assert.equal(G.describeWay(walkways[2]), 'lift, escalator or stairs');
    assert.deepEqual(G.walkwaysOf('C', edges, nodesByCode).map((w) => [w.other, w.way]), [['A', 'in']]);
    assert.deepEqual(G.walkwaysOf('Z', edges, nodesByCode), []);
});

test('the counts are of the graph as it is now', () => {
    const graph = {
        nodes: [{ type: 'junction' }, { type: 'checkpoint' }, { type: 'checkpoint' }, { type: 'entrance' }, { type: 'endpoint' }],
        edges: [{ connector: false }, { connector: false }, { connector: true }],
    };
    assert.deepEqual(G.graphCounts(graph, 2, [1, 2, 3], [1]), { floors: 2, nodes: 5, walkways: 2, qr: 2, entrances: 1, connectors: 1, points: 3, paths: 1 });
    assert.deepEqual(G.graphCounts(null, 1), { floors: 1, nodes: 0, walkways: 0, qr: 0, entrances: 0, connectors: 0, points: 0, paths: 0 });
});

test('labels that would cover each other: the more important one is shown, then the nearer one', () => {
    const box = (id, x, priority, depth = 0.5) => ({ id, x0: x, y0: 100, x1: x + 80, y1: 130, priority, depth });
    assert.deepEqual([...G.declutter([box('junction', 0, 10), box('named', 40, 50), box('apart', 200, 10)])].sort(), ['apart', 'named']);
    assert.deepEqual([...G.declutter([box('far', 0, 30, 0.9), box('near', 30, 30, 0.2)])], ['near']);
    // Touching within the padding counts as covering; behind the camera is never shown.
    assert.deepEqual([...G.declutter([box('a', 0, 20), box('b', 81, 10)])], ['a']);
    assert.deepEqual([...G.declutter([box('a', 0, 20), box('b', 83, 10)])].sort(), ['a', 'b']);
    assert.deepEqual([...G.declutter([box('behind', 0, 99, 1.4)])], []);
});

test('a path corner snaps to the nearest node of its floor, but not to the old corners of the path being redrawn', () => {
    const nodes = [
        { code: 'G-N1', floor: 'G', x: 0, y: 0, label: 'Atrium centre' },
        { code: 'G-N2', floor: 'G', x: 0.3, y: 0, label: null },
        { code: 'W-abc-1', floor: 'G', x: 0.05, y: 0, label: null },
        { code: '1-N1', floor: '1', x: 0, y: 0, label: null },
    ];
    assert.deepEqual(G.snapToNode(nodes, 'G', 0.1, 0, 0.5, 'abc'), { x: 0, y: 0, what: 'Atrium centre (G-N1)', distance: 0.1 });
    assert.equal(G.snapToNode(nodes, 'G', 0.1, 0, 0.5).what, 'W-abc-1');
    assert.equal(G.snapToNode(nodes, 'G', 0.28, 0, 0.5, 'abc').what, 'G-N2');
    assert.equal(G.snapToNode(nodes, 'G', 3, 3, 0.5), null);
    assert.equal(G.snapToNode(nodes, 'B1', 0, 0, 0.5), null);
});

test('a double-click on the floor while drawing a path adds one corner, not two', () => {
    assert.equal(G.sameCorner({ x: 1, y: 2 }, { x: 1, y: 2 }), true);
    assert.equal(G.sameCorner({ x: 1, y: 2 }, { x: 1.03, y: 2.03 }), true);
    assert.equal(G.sameCorner({ x: 1, y: 2 }, { x: 1.1, y: 2 }), false);
});

test('the scene colours come from the theme tokens, and a missing or malformed token keeps its fallback', () => {
    const tokens = { '--map-scene': ' #EEF3F9 ', '--map-walk': '#08c', '--map-shop': 'rgb(1, 2, 3)', '--map-qr': '#12345', '--map-casing': '' };

    const colours = G.sceneColours((token) => tokens[token]);

    assert.equal(colours.scene, 0xeef3f9);
    assert.equal(colours.walk, 0x0088cc);
    assert.equal(colours.shop, 0x16a34a);
    assert.equal(colours.qr, 0x1d4ed8);
    assert.equal(colours.casing, 0xffffff);
    assert.equal(colours.selected, 0x0f172a);
    assert.deepEqual(Object.keys(colours), Object.keys(G.SCENE_COLOURS));
});

test('the indoor theme defines every scene colour token as a #rrggbb colour', async () => {
    const { readFile } = await import('node:fs/promises');
    const css = await readFile(new URL('../../public/theme/indoor.css', import.meta.url), 'utf8');

    const missing = Object.values(G.SCENE_COLOURS).map(([token]) => token)
        .filter((token) => !new RegExp(`${token}:\\s*#[0-9a-f]{6};`, 'i').test(css));

    assert.deepEqual(missing, []);
});

test('a sign is tied like the map service does: chosen node on its floor, else its unit door, else the nearest node', () => {
    const nodes = [
        { code: 'G-N1', floor: 'G', type: 'junction', x: 10, y: 0 },
        { code: 'G-N2', floor: 'G', type: 'junction', x: 20, y: 0 },
        { code: 'E-G-101', floor: 'G', type: 'entrance', x: 20, y: 3, places: ['node:E-G-101', 'unit:G-101'] },
        { code: 'E-G-101-B', floor: 'G', type: 'entrance', x: 12, y: 9, places: ['node:E-G-101-B', 'unit:G-101'] },
        { code: '1-N1', floor: '1', type: 'junction', x: 19, y: 0.5 },
    ];
    const sign = (extra) => ({ floor_code: 'G', unit_code: null, node_code: null, position: { x: 19, y: 0.5, z: 1 }, ...extra });

    assert.deepEqual(G.nodesByDistance(nodes, 'G', { x: 19, y: 0.5 }).map(({ node }) => node.code), ['G-N2', 'E-G-101', 'G-N1', 'E-G-101-B']);
    assert.equal(G.tieNodeFor(sign({}), nodes), 'G-N2');
    assert.equal(G.tieNodeFor(sign({ unit_code: 'G-101' }), nodes), 'E-G-101', 'its unit door, though G-N2 is nearer');
    assert.equal(G.tieNodeFor(sign({ unit_code: 'G-101', position: { x: 13, y: 8 } }), nodes), 'E-G-101-B');
    assert.equal(G.tieNodeFor(sign({ unit_code: 'Z-9' }), nodes), 'G-N2');
    assert.equal(G.tieNodeFor(sign({ node_code: 'G-N1' }), nodes), 'G-N1');
    assert.equal(G.tieNodeFor(sign({ node_code: '1-N1' }), nodes), 'G-N2', 'a node of another floor is not kept');
    assert.equal(G.tieNodeFor(sign({ floor_code: '2' }), nodes), null);
    assert.equal(G.tieNodeFor(sign({}), null), null);
});

test('the hover cards of a node and a walkway say what they are and where', () => {
    const node = { code: 'F1-F-Prayer-Room', floor: 'F1', type: 'facility', x: 3.27, y: -2.4, z: 3.36, label: 'Prayer Room', what: 'Facility “Prayer Room” (prayer room)', places: ['node:F1-F-Prayer-Room', 'facility:Prayer Room'] };
    const card = G.nodeHoverCard(node, { typeName: 'facility', floorLevel: 3.36, walkways: 1, signs: 2 });
    assert.equal(card.title, 'Prayer Room');
    assert.deepEqual(card.lines, [
        'F1-F-Prayer-Room · facility · floor F1',
        'Facility “Prayer Room” (prayer room)',
        'On the floor: x 3.27, y -2.40, 0.00 m above floor F1',
        '1 walkway · 2 signs or ads tied here',
        'Route with node:F1-F-Prayer-Room, facility:Prayer Room',
    ]);
    assert.equal(G.nodeHoverCard({ ...node, label: null, places: undefined }, { walkways: 3 }).title, 'F1-F-Prayer-Room');
    assert.equal(G.nodeHoverCard({ ...node, places: undefined }, { walkways: 3 }).lines[3], '3 walkways');
    const closed = G.nodeHoverCard(node, { walkways: 1, visitors: 'Closed now · shown as closed · Fri 12:00–14:00' });
    assert.equal(closed.lines.at(-1), 'Visitors: Closed now · shown as closed · Fri 12:00–14:00');
    assert.equal(G.nodeHoverCard(node, { walkways: 1 }).lines.length, closed.lines.length - 1, 'no Visitors line without settings');

    assert.deepEqual(G.edgeHoverCard({ from: 'A', to: 'B', direction: 'forward', step_free: false, closed: true, connector: false, length_m: 4.25 }),
        { title: 'Walkway A – B', lines: ['4.3 m · one way A → B', 'not step-free · closed now'] });
    assert.deepEqual(G.edgeHoverCard({ from: 'A', to: 'L', direction: 'both', step_free: true, closed: false, connector: true, length_m: 5 }).lines,
        ['Lift, escalator or stairs · both ways', 'step-free']);
});
