/**
 * ISM map viewer: shows a map package (floor models, navigation graph, QR
 * checkpoints) and lets you place, edit and save shop signs and
 * advertisements in 3D.
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { LineSegments2 } from 'three/addons/lines/LineSegments2.js';
import { LineSegmentsGeometry } from 'three/addons/lines/LineSegmentsGeometry.js';
import { LineMaterial } from 'three/addons/lines/LineMaterial.js';
import * as A from './annotations.js?v=5';
import * as G from './graph-tools.js?v=2';
import * as E from './edit-list.js';
import * as V from './view-gizmo.js';
import * as S from './schedule.js?v=2';
import * as H from './hidden.js?v=2';
import * as L from './map-lists.js?v=8';
import { pointHeightField, setMarkerHeight } from './point-height.js';
import * as F from './floor-editor.js';
import * as N from './camera-nav.js';

/** The colours of the editor's drawing, from the indoor theme's --map-* tokens (decision D-027). */
const COLOURS = G.sceneColours((token) => getComputedStyle(document.documentElement).getPropertyValue(token));
const NODE_COLOURS = { junction: COLOURS.walk, checkpoint: COLOURS.qr, entrance: COLOURS.shop, connector: COLOURS.lift, facility: COLOURS.facility };
const NODE_TYPE_NAMES = { junction: 'junction', entrance: 'shop entrance', facility: 'facility', checkpoint: 'QR code spot', connector: 'lift, escalator or stairs stop', endpoint: 'point' };
const $ = (id) => document.getElementById(id);

const params = new URLSearchParams(location.search);
const service = params.get('map')
    ? {
        mapId: params.get('map'),
        packageUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/package`,
        annotationsUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/annotations`,
        endPointsUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/end-points`,
        pathsUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/paths`,
        graphUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/graph`,
        nodeNamesUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/node-names`,
        nodeSettingsUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/node-settings`,
        qrCodesUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/qr-codes`,
        closuresUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/closures`,
        shopsUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/shops`,
        entranceShopUrl: (code) => `/admin/maps/${encodeURIComponent(params.get('map'))}/entrances/${encodeURIComponent(code)}/shop`,
        facilitiesUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/facilities`,
        facilityNodeUrl: (id) => `/admin/maps/${encodeURIComponent(params.get('map'))}/facilities/${encodeURIComponent(id)}/node`,
        displaysUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/displays`,
        floorUrl: (code) => `/admin/maps/${encodeURIComponent(params.get('map'))}/floors/${encodeURIComponent(code)}`,
        visitorVisibilityUrl: `/admin/maps/${encodeURIComponent(params.get('map'))}/visitor-visibility`,
    }
    : null;

const state = {
    /** The mall's time zone; opening hours are read in it. */
    timezone: 'Asia/Dhaka',
    points: [],
    paths: [],
    /** The Smart Mall app shops attached to this map (ISM-197), for the Shop selector. */
    shops: [],
    /** Eligible synced shops of this map's designated shop-editor mall, for the shop-sign picker. */
    shopDirectory: [],
    shopEditorMallId: null,
    shopDirectoryState: service ? 'loading' : 'idle',
    shopDirectoryError: '',
    /** Per-sign UI state for the shop-sign picker (search query and "+ New" provisional input). */
    shopPicker: { id: null, forceNew: false, query: '', draftCode: '' },
    /** The Smart Mall app facilities listed on this map (ISM-94), placed or not. */
    facilities: [],
    facilityQuery: '',
    facilityFilter: 'all',
    shopQuery: '',
    shopFilter: 'all',
    /** The Smart Mall app ads and signs listed on this map (ISM-198), placed or not. */
    displays: [],
    displayQuery: '',
    displayFilter: 'all',
    /** The display the next click places (tool "display"). */
    placingDisplay: null,
    graph: null,
    graphNodes: new Map(),
    overlay: { edges: [] },
    markers: [],
    labelMode: 'names',
    previewObjects: [],
    pending: null,
    pkg: null,
    resolve: null,
    sourceLabel: '',
    floors: new Map(),
    connectorGroup: null,
    annotations: [],
    objects: new Map(),
    images: new Map(),
    selectedId: null,
    tool: null,
    storageKey: null,
    editFilter: { category: 'all', query: '' },
    /** Node code → its dot in the graph drawing, so the view can leave single nodes out. */
    nodeDots: new Map(),
    /** Point key → the graph node of the point. */
    pointNodes: new Map(),
    /** Codes of the nodes visitors do not see now (hidden, or outside their hours). */
    hiddenNodes: new Set(),
    /** The map's QR codes and walkways, for the QR codes and Closures sections. */
    codes: [],
    walkways: [],
    /** Raw map: the 3D model alone, every overlay left out. */
    raw: false,
    hiddenQuery: '',
    qrQuery: '',
    closureFilter: { show: 'all', query: '' },
    viewerMode: 'admin',
    permissions: { annotations: true, displays: true, shops: true, facilities: true, graph: true },
};

// ---------------------------------------------------------------------------
// Scene
// ---------------------------------------------------------------------------

const host = $('canvas-host');
const renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
renderer.outputColorSpace = THREE.SRGBColorSpace;
host.appendChild(renderer.domElement);

const scene = new THREE.Scene();
scene.background = new THREE.Color(COLOURS.scene);
scene.fog = new THREE.FogExp2(COLOURS.scene, 0.004);
const camera = new THREE.PerspectiveCamera(50, 1, 0.05, 2000);
camera.position.set(10, 12, 14);
const controls = new OrbitControls(camera, renderer.domElement);
/** The navigation globe's state (drawn by drawGizmo, bottom right). */
const AXIS_COLOURS = { x: '#dc2626', y: '#16a34a', z: '#2563eb' };
const gizmo = { canvas: $('gizmo-globe'), tips: [], drag: null, bars: {} };
controls.enableDamping = true;
controls.dampingFactor = 0.1;
// Wheel and pinch zoom at the pointer are handled below (navigation that follows the pointer);
// one finger turns the view, two fingers pan while the pinch zooms. The middle button still zooms.
controls.touches = { ONE: THREE.TOUCH.ROTATE, TWO: THREE.TOUCH.PAN };
/** How to move around, for the status line (touch screens get their own words). */
const NAV_HELP = matchMedia('(pointer: coarse)').matches
    ? 'Drag to orbit · two fingers to pan · pinch to zoom at your fingers · double-tap a spot to turn around it'
    : 'Drag to orbit · right-drag to pan · scroll to zoom at the pointer · double-click a spot to turn around it';
controls.addEventListener('change', () => {
    scheduleDeclutter();
    drawGizmo();
});

scene.add(new THREE.HemisphereLight(0xffffff, 0x9aa7ba, 1.6));
const sun = new THREE.DirectionalLight(0xffffff, 1.4);
sun.position.set(20, 40, 10);
scene.add(sun);

const grid = new THREE.GridHelper(40, 40, COLOURS.gridMajor, COLOURS.grid);
grid.material.transparent = true;
grid.material.opacity = 0.9;
scene.add(grid);

// ---------------------------------------------------------------------------
// Drawing (D-027): walkways as lines and nodes as dots in clear colours,
// each with a white outline so they read on the light scene and on the scan.
// ---------------------------------------------------------------------------

const lineMaterials = new Set();

// The scene is drawn only when something changed (the camera moved, or the
// map, a layer or a selection changed): an idle editor costs nothing.
let renderQueued = true;

function requestRender() {
    renderQueued = true;
}

/**
 * Outlined line segments: a wider white casing under the coloured core, as
 * on a printed map, drawn over the scan so the graph is never hidden behind a
 * wall.
 *
 * @param {THREE.Vector3[]} points  two per segment
 * @param {{ width?: number, casing?: number, dashed?: boolean, opacity?: number }} options  widths in pixels; casing 0 draws no outline
 */
function casedLines(points, colour, { width = 2.4, casing = 5, dashed = false, opacity = 1 } = {}) {
    const group = new THREE.Group();
    if (!points.length) {
        return group;
    }
    const positions = points.flatMap((p) => [p.x, p.y, p.z]);
    const layer = (linewidth, options, renderOrder) => {
        const material = new LineMaterial({ color: colour, linewidth, worldUnits: false, dashed, dashSize: 0.28, gapSize: 0.18, depthTest: false, fog: false, ...options });
        material.resolution.set(host.clientWidth || 1, host.clientHeight || 1);
        lineMaterials.add(material);
        const lines = new LineSegments2(new LineSegmentsGeometry().setPositions(positions), material);
        if (dashed) {
            lines.computeLineDistances();
        }
        lines.renderOrder = renderOrder;
        return lines;
    };
    if (casing > 0) {
        // The casing is solid (never dashed), so a dashed walkway still shows where it runs.
        group.add(layer(width + casing, { color: COLOURS.casing, dashed: false, transparent: true, opacity: 0.9 * opacity, depthWrite: false }, 1));
    }
    // Transparent like the casing, so both are drawn in the same pass and renderOrder puts the core on top.
    group.add(layer(width, { transparent: true, opacity }, 2));
    return group;
}

let glowTexture = null;

/** A soft round halo, shared by every dot. */
function glowMap() {
    if (!glowTexture) {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 64;
        const ctx = canvas.getContext('2d');
        const gradient = ctx.createRadialGradient(32, 32, 0, 32, 32, 32);
        gradient.addColorStop(0, 'rgba(255,255,255,1)');
        gradient.addColorStop(0.25, 'rgba(255,255,255,0.55)');
        gradient.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = gradient;
        ctx.fillRect(0, 0, 64, 64);
        glowTexture = new THREE.CanvasTexture(canvas);
    }
    return glowTexture;
}

/** A coloured dot on a soft white halo, drawn over the scan. */
function haloDot(position, colour, radius = 0.09, halo = 6) {
    const group = new THREE.Group();
    // Transparent like the halo, so renderOrder draws the dot over it.
    const core = new THREE.Mesh(new THREE.SphereGeometry(radius, 14, 10), new THREE.MeshBasicMaterial({ color: colour, transparent: true, depthTest: false, fog: false }));
    core.renderOrder = 3;
    const glow = new THREE.Sprite(new THREE.SpriteMaterial({ map: glowMap(), color: COLOURS.casing, transparent: true, opacity: 0.95, depthWrite: false, depthTest: false, fog: false }));
    glow.scale.setScalar(radius * halo * 0.6);
    glow.renderOrder = 2;
    group.add(glow, core);
    group.position.copy(position);
    return group;
}

const annotationRoot = new THREE.Group();
scene.add(annotationRoot);

function resize() {
    // The canvas follows the panels: its size, the camera's shape, line widths and labels; the camera stays where it is.
    const { clientWidth, clientHeight } = host;
    renderer.setSize(clientWidth, clientHeight, false);
    camera.aspect = clientWidth / Math.max(1, clientHeight);
    camera.updateProjectionMatrix();
    for (const material of lineMaterials) {
        material.resolution.set(clientWidth || 1, clientHeight || 1);
    }
    requestRender();
}
new ResizeObserver(() => {
    resize();
    $('hover-card').hidden = true;
    scheduleDeclutter();
}).observe(host);
resize();

/** A camera move in progress: { from, to, start, ms }, or null. */
let cameraTween = null;

/**
 * Stop a camera move in progress and the glide left from the last drag (the
 * controls' damping): the administrator took the camera, or a view button set
 * it, so Fit and the view buttons land exactly and a zoomed spot stays put.
 */
function stopCameraTween() {
    cameraTween = null;
    controls._sphericalDelta?.set(0, 0, 0); // three.js 0.170 OrbitControls: what damping still has to turn and pan
    controls._panOffset?.set(0, 0, 0);
}

renderer.setAnimationLoop((now) => {
    if (cameraTween) {
        const t = Math.min(1, (now - cameraTween.start) / cameraTween.ms);
        const eased = 1 - (1 - t) ** 3;
        camera.position.lerpVectors(cameraTween.from.camera, cameraTween.to.camera, eased);
        controls.target.lerpVectors(cameraTween.from.target, cameraTween.to.target, eased);
        if (t >= 1) {
            cameraTween = null;
        }
        renderQueued = true;
    }
    const moved = controls.update();
    if (moved || renderQueued) {
        renderQueued = false;
        renderer.render(scene, camera);
    }
});

const v3 = (mallPoint) => new THREE.Vector3(...A.mallToThree(mallPoint));

// ---------------------------------------------------------------------------
// Loading a map package
// ---------------------------------------------------------------------------

async function loadFromUrl(base) {
    const baseUrl = new URL(base.endsWith('/') ? base : `${base}/`, location.href);
    const response = await fetch(new URL('map_package.json', baseUrl));
    if (!response.ok) {
        throw new Error(`Could not read ${new URL('map_package.json', baseUrl)} (HTTP ${response.status}).`);
    }
    const pkg = await response.json();
    await loadPackage(pkg, (file) => new URL(file, baseUrl).href, base);
}

async function loadFromService() {
    const response = await fetch(service.packageUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (response.status === 401 || response.status === 419) {
        throw new Error('Sign in to the map service first (/login), then open this map again from the Maps page.');
    }
    if (!response.ok) {
        throw new Error(`The map service could not load this map (HTTP ${response.status}).`);
    }
    const pkg = await response.json();
    state.viewerMode = pkg.viewer_mode === 'scoped' ? 'scoped' : 'admin';
    if (pkg.viewer_permissions && typeof pkg.viewer_permissions === 'object') {
        state.permissions = {
            annotations: Boolean(pkg.viewer_permissions.annotations),
            displays: Boolean(pkg.viewer_permissions.displays),
            shops: Boolean(pkg.viewer_permissions.shops),
            facilities: Boolean(pkg.viewer_permissions.facilities),
            graph: Boolean(pkg.viewer_permissions.graph),
        };
    } else {
        state.permissions = { annotations: true, displays: true, shops: true, facilities: true, graph: true };
    }
    applyViewerPermissions();
    const unlinkedBox = $('hide-unlinked-items');
    if (unlinkedBox) {
        unlinkedBox.checked = Boolean(pkg.hide_unlinked_items);
    }
    const urls = pkg.file_urls ?? {};
    await loadPackage(pkg, (file) => {
        if (!urls[file]) {
            throw new Error(`The map service sent no link for ${file}.`);
        }
        return urls[file];
    }, pkg.map?.name ?? 'map service');
}

async function loadFromFolder(fileList) {
    const files = [...fileList];
    const manifest = files.find((f) => f.name === 'map_package.json');
    if (!manifest) {
        throw new Error('That folder has no map_package.json. Choose the package folder written by the export command.');
    }
    const prefix = manifest.webkitRelativePath.slice(0, -'map_package.json'.length);
    const urls = new Map(files.map((f) => [f.webkitRelativePath.slice(prefix.length), URL.createObjectURL(f)]));
    const pkg = JSON.parse(await manifest.text());
    await loadPackage(pkg, (file) => {
        const url = urls.get(file);
        if (!url) {
            throw new Error(`The folder is missing ${file}.`);
        }
        return url;
    }, prefix.replace(/\/$/, '') || 'package folder');
}

async function loadPackage(pkg, resolve, label) {
    if (pkg.format !== 'ism-map-package') {
        throw new Error('This is not an ism-map-package file.');
    }
    showOverlay('Loading floor models…');
    clearPackage();
    state.pkg = pkg;
    state.resolve = resolve;
    state.sourceLabel = label;

    const loader = new GLTFLoader();
    const nodesByCode = new Map(pkg.nodes.map((n) => [n.node_code, n]));

    for (const floor of pkg.floors) {
        const group = new THREE.Group();
        group.name = `floor ${floor.floor_code}`;
        const entry = {
            floor,
            group,
            modelMeshes: [],
            graph: new THREE.Group(),
            nodeDots: new THREE.Group(),
            checkpoints: new THREE.Group(),
            overlay: new THREE.Group(),
            pointMarks: new THREE.Group(),
            qrMarks: new THREE.Group(),
            labels: new THREE.Group(),
            originalMaterials: new Map(),
        };

        const gltf = await loader.loadAsync(resolve(floor.model.file));
        gltf.scene.traverse((object) => {
            if (object.isMesh) {
                object.userData.floorCode = floor.floor_code;
                entry.modelMeshes.push(object);
                entry.originalMaterials.set(object, object.material);
            }
        });
        group.add(gltf.scene);
        group.add(entry.graph, entry.nodeDots, entry.checkpoints, entry.overlay, entry.pointMarks, entry.qrMarks, entry.labels);
        scene.add(group);
        state.floors.set(floor.floor_code, entry);
    }

    buildGraph(pkg, nodesByCode);
    buildCheckpoints(pkg);
    applyUnlit($('unlit').checked);
    fillFloorSelect();
    showStats();
    state.storageKey = service ? null : `ism-annotations:${label}:${pkg.generated_at}`;
    await loadInitialAnnotations();
    fitView('3d');
    hideOverlay();
}

function clearPackage() {
    for (const entry of state.floors.values()) {
        scene.remove(entry.group);
    }
    if (state.connectorGroup) {
        scene.remove(state.connectorGroup);
    }
    state.floors.clear();
    setAnnotations([]);
}

function buildGraph(pkg, nodesByCode) {
    for (const node of pkg.nodes) {
        const entry = state.floors.get(node.floor_code);
        const colour = NODE_COLOURS[node.node_type] ?? NODE_COLOURS.junction;
        entry.graph.add(haloDot(v3({ x: node.x_m, y: node.y_m, z: node.z_m + 0.05 }), colour, node.node_type === 'junction' ? 0.08 : 0.13));
    }

    const perFloor = new Map();
    const vertical = [];
    const seen = new Set();
    for (const edge of pkg.edges) {
        const key = [edge.from_node_code, edge.to_node_code].sort().join('|');
        if (seen.has(key)) {
            continue;
        }
        seen.add(key);
        const a = nodesByCode.get(edge.from_node_code);
        const b = nodesByCode.get(edge.to_node_code);
        const points = [v3({ x: a.x_m, y: a.y_m, z: a.z_m + 0.05 }), v3({ x: b.x_m, y: b.y_m, z: b.z_m + 0.05 })];
        if (edge.connector) {
            vertical.push(...points);
        } else {
            if (!perFloor.has(a.floor_code)) {
                perFloor.set(a.floor_code, []);
            }
            perFloor.get(a.floor_code).push(...points);
        }
    }
    for (const [code, points] of perFloor) {
        state.floors.get(code).graph.add(casedLines(points, COLOURS.walk));
    }
    state.connectorGroup = new THREE.Group();
    if (vertical.length) {
        state.connectorGroup.add(casedLines(vertical, COLOURS.lift, { dashed: true, width: 2 }));
    }
    scene.add(state.connectorGroup);
}

function buildCheckpoints(pkg) {
    for (const checkpoint of pkg.checkpoints) {
        const entry = state.floors.get(checkpoint.floor_code);
        const size = checkpoint.qr.physical_width_m;
        const group = new THREE.Group();
        group.userData.nodeCode = checkpoint.node_code;
        group.add(...qrMarker(size, COLOURS.qr));
        group.position.copy(v3({ x: checkpoint.qr.x_m, y: checkpoint.qr.y_m, z: checkpoint.qr.z_m }));
        group.rotation.y = A.yawToRotationY(checkpoint.qr.yaw_deg);
        const tag = makeTag(checkpoint.checkpoint_code, checkpoint.label ?? null, NODE_COLOURS.checkpoint, 0.03, 35);
        tag.position.set(0, 0.25, 0);
        group.add(tag);
        entry.checkpoints.add(group);
    }
}

/** A QR code on a wall: a coloured square on a white halo facing the room and an arrow showing where it faces. */
function qrMarker(size, colour) {
    const face = new THREE.Mesh(new THREE.PlaneGeometry(size, size), new THREE.MeshBasicMaterial({ color: colour, side: THREE.DoubleSide, transparent: true, fog: false }));
    face.renderOrder = 1;
    const glow = new THREE.Sprite(new THREE.SpriteMaterial({ map: glowMap(), color: COLOURS.casing, transparent: true, opacity: 0.9, depthWrite: false, fog: false }));
    glow.scale.setScalar(size * 2.6);
    const arrow = new THREE.ArrowHelper(new THREE.Vector3(0, 0, 1), new THREE.Vector3(0, 0, 0.01), 0.6, colour, 0.15, 0.08);
    return [glow, face, arrow];
}

/**
 * A label that keeps the same size on the screen at every zoom: a title and
 * an optional second line on a white rounded tag with a soft shadow, and a dot
 * in the colour of what it names. It stands on the point it is placed at.
 */
function makeTag(title, subtitle, colour, height = 0.03, priority = 20) {
    const titleFont = '700 29px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
    const subtitleFont = '500 20px ui-monospace, SFMono-Regular, "Cascadia Code", Consolas, monospace';
    const clip = (text) => (text.length > 42 ? `${text.slice(0, 41)}…` : text);
    title = clip(String(title));
    subtitle = subtitle ? clip(String(subtitle)) : null;
    const measure = document.createElement('canvas').getContext('2d');
    measure.font = titleFont;
    let width = measure.measureText(title).width;
    if (subtitle) {
        measure.font = subtitleFont;
        width = Math.max(width, measure.measureText(subtitle).width);
    }
    const shadow = 8;
    const plateHeight = subtitle ? 78 : 50;
    const canvas = document.createElement('canvas');
    canvas.width = Math.ceil(width + 62 + shadow * 2);
    canvas.height = plateHeight + shadow * 2;
    const ctx = canvas.getContext('2d');
    const hex = `#${colour.toString(16).padStart(6, '0')}`;
    const [x0, y0, x1, y1, radius] = [shadow, shadow, canvas.width - shadow, canvas.height - shadow, 14];
    ctx.beginPath();
    ctx.moveTo(x0 + radius, y0);
    ctx.arcTo(x1, y0, x1, y1, radius);
    ctx.arcTo(x1, y1, x0, y1, radius);
    ctx.arcTo(x0, y1, x0, y0, radius);
    ctx.arcTo(x0, y0, x1, y0, radius);
    ctx.closePath();
    ctx.shadowColor = 'rgba(15, 23, 42, 0.22)';
    ctx.shadowBlur = shadow;
    ctx.shadowOffsetY = 2;
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.shadowColor = 'transparent';
    ctx.lineWidth = 2;
    ctx.strokeStyle = '#d5deea';
    ctx.stroke();
    const firstLine = y0 + (subtitle ? 25 : plateHeight / 2);
    ctx.beginPath();
    ctx.arc(x0 + 21, firstLine, 7, 0, Math.PI * 2);
    ctx.fillStyle = hex;
    ctx.fill();
    const textCentre = (x0 + 34 + x1 - 14) / 2;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = '#0f172a';
    ctx.font = titleFont;
    ctx.fillText(title, textCentre, firstLine + 1);
    if (subtitle) {
        ctx.fillStyle = '#56657c';
        ctx.font = subtitleFont;
        ctx.fillText(subtitle, textCentre, y0 + 56);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: texture, depthTest: false, sizeAttenuation: false, transparent: true, fog: false }));
    const scale = height * (canvas.height / 50);
    sprite.scale.set(scale * (canvas.width / canvas.height), scale, 1);
    sprite.center.set(0.5, 0);
    sprite.renderOrder = 6;
    sprite.userData.tag = { priority };
    return sprite;
}

function disposeChildren(group) {
    for (const child of [...group.children]) {
        group.remove(child);
        disposeObject(child);
    }
}

let declutterQueued = false;

/** Hide labels that would cover more important ones, after the view or the layers change. */
function scheduleDeclutter() {
    requestRender();
    if (declutterQueued) {
        return;
    }
    declutterQueued = true;
    requestAnimationFrame(() => {
        declutterQueued = false;
        declutterLabels();
    });
}

function declutterLabels() {
    const rect = renderer.domElement.getBoundingClientRect();
    const pixelsPerUnit = rect.height / (2 * Math.tan((camera.fov * Math.PI) / 360));
    const selectedCode = state.pending?.graphNode?.code ?? null;
    const shownInScene = (object) => {
        for (let parent = object.parent; parent; parent = parent.parent) {
            if (!parent.visible) {
                return false;
            }
        }
        return true;
    };
    const tags = [];
    for (const entry of state.floors.values()) {
        for (const layer of [entry.labels, entry.pointMarks, entry.qrMarks, entry.checkpoints]) {
            layer.traverse((object) => {
                if (object.isSprite && object.userData.tag) {
                    tags.push(object);
                }
            });
        }
    }
    const boxes = [];
    for (const sprite of tags) {
        if (sprite.userData.filteredOut || !shownInScene(sprite)) {
            continue;
        }
        const at = sprite.getWorldPosition(new THREE.Vector3()).project(camera);
        const x = ((at.x + 1) / 2) * rect.width;
        const y = ((1 - at.y) / 2) * rect.height;
        const width = sprite.scale.x * pixelsPerUnit;
        const height = sprite.scale.y * pixelsPerUnit;
        const priority = sprite.userData.nodeCode && sprite.userData.nodeCode === selectedCode ? 100 : sprite.userData.tag.priority;
        boxes.push({ id: sprite, x0: x - width / 2, y0: y - height, x1: x + width / 2, y1: y, priority, depth: at.z });
    }
    const shown = G.declutter(boxes);
    for (const sprite of tags) {
        sprite.visible = shown.has(sprite);
    }
    requestRender();
}

function applyUnlit(unlit) {
    for (const entry of state.floors.values()) {
        for (const mesh of entry.modelMeshes) {
            const original = entry.originalMaterials.get(mesh);
            if (!unlit) {
                mesh.material = original;
                continue;
            }
            if (!mesh.userData.unlitMaterial) {
                mesh.userData.unlitMaterial = new THREE.MeshBasicMaterial({
                    map: original.map ?? null,
                    color: original.map ? 0xffffff : original.color,
                    side: original.side,
                });
            }
            mesh.material = mesh.userData.unlitMaterial;
        }
    }
    requestRender();
}

function fillFloorSelect() {
    const select = $('floor-select');
    select.replaceChildren();
    const all = new Option('All floors', '');
    select.add(all);
    for (const floor of state.pkg.floors) {
        select.add(new Option(F.floorLabel(floor), floor.floor_code));
    }
    select.value = state.pkg.floors.length > 1 ? '' : state.pkg.floors[0].floor_code;
    applyVisibility();
    showFloorDetails();
}

/**
 * Floor details (map service only): the code, name and height of the floor
 * chosen in the Floor selector, which import gave by order (G, F1…). The
 * name can always change; the code and height only while the map is a draft.
 */
function showFloorDetails() {
    const code = $('floor-select').value;
    const floor = state.pkg?.floors.find((f) => f.floor_code === code);
    $('floor-details').hidden = !service || !floor || !state.permissions.graph;
    if (!service || !floor || !state.permissions.graph) {
        return;
    }
    const locked = F.isLocked(state.pkg);
    $('floor-details-code').textContent = floor.floor_code;
    $('floor-code').value = floor.floor_code;
    $('floor-name').value = floor.name;
    $('floor-height').value = String(floor.elevation_m);
    $('floor-code').disabled = locked;
    $('floor-height').disabled = locked;
    $('floor-details-lock').hidden = !locked;
    $('floor-effect').hidden = true;
    $('floor-error').hidden = true;
}

function floorForm() {
    return { floor_code: $('floor-code').value, name: $('floor-name').value, elevation_m: $('floor-height').value };
}

function previewFloorChange() {
    const check = F.checkFloor(floorForm(), state.pkg.floors, $('floor-select').value, F.isLocked(state.pkg));
    const note = check.error ? '' : F.effectNote(check);
    $('floor-effect').textContent = note;
    $('floor-effect').hidden = !note;
    $('floor-error').hidden = true;
}

async function saveFloor() {
    const current = $('floor-select').value;
    const check = F.checkFloor(floorForm(), state.pkg.floors, current, F.isLocked(state.pkg));
    const showError = (text) => {
        $('floor-error').textContent = text;
        $('floor-error').hidden = false;
    };
    if (check.error) {
        showError(check.error);
        return;
    }
    if (saving || editNumber !== savedNumber || conflict) {
        showError('Signs and advertisements are still being saved. Save the floor again once they are saved.');
        return;
    }
    $('floor-save').disabled = true;
    try {
        const data = await callEdits(service.floorUrl(current), 'PATCH', check.body);
        showOverlay('Loading the map with the changed floor…');
        await loadFromService();
        await reloadAll();
        $('floor-select').value = data.floor.floor_code;
        applyVisibility();
        fitView('3d');
        showFloorDetails();
        message(data.message);
        setStatus(data.message);
    } catch (error) {
        hideOverlay();
        showError(error.message);
    } finally {
        $('floor-save').disabled = false;
    }
}

/**
 * The map's counts: as the package wrote them until the map service sends
 * the graph as it is now (with every point, path and graph change).
 */
function showStats() {
    const s = state.pkg.stats;
    $('package-name').textContent = `${state.sourceLabel} · exported ${state.pkg.generated_at.replace('T', ' ').replace('+00:00', ' UTC')}`;
    let items = [['floors', s.floors], ['nodes', s.nodes], ['edges', s.edges], ['QR codes', s.checkpoints], ['entrances', s.shop_entrances], ['connectors', s.connectors]];
    if (state.graph) {
        const c = G.graphCounts(state.graph, state.pkg.floors.length, state.points, state.paths);
        items = [['floors', c.floors], ['nodes', c.nodes], ['walkways', c.walkways], ['QR codes', c.qr], ['entrances', c.entrances], ['connectors', c.connectors], ['added points', c.points], ['drawn paths', c.paths]];
    }
    $('stats-title').textContent = state.graph ? 'Map now' : 'Map package';
    $('stats').replaceChildren(...items.map(([name, value]) => {
        const div = document.createElement('div');
        div.className = 'stat';
        const b = document.createElement('b');
        b.textContent = value;
        const span = document.createElement('span');
        span.textContent = name;
        div.append(b, span);
        return div;
    }));
}

/**
 * What the View section and the Raw map button let the scene draw. Walkways
 * and the package's QR codes cannot be hidden from visitors, so "Show only
 * hidden items" leaves them out; Raw map leaves every overlay out.
 */
function viewLayers() {
    const onlyHidden = $('only-hidden').checked;
    const on = (id) => !state.raw && $(id).checked;
    return {
        nodes: on('show-graph'),
        walkways: on('show-graph') && !onlyHidden,
        points: on('show-points'),
        qrPoints: on('show-checkpoints'),
        packageCodes: on('show-checkpoints') && !onlyHidden,
        annotations: on('show-annotations'),
        hidden: { withHidden: $('show-hidden').checked, onlyHidden },
    };
}

/** Whether visitors do not see the node now. */
function nodeHidden(code) {
    return state.hiddenNodes.has(code);
}

/** Whether visitors do not see the point now (by its graph node). */
function pointHidden(key) {
    const node = state.pointNodes.get(key);
    return node ? nodeHidden(node.code) : false;
}

function applyVisibility() {
    const only = $('floor-select').value;
    const layers = viewLayers();
    const shows = (hidden) => H.shownInView(hidden, layers.hidden);
    for (const [code, entry] of state.floors) {
        entry.group.visible = !only || only === code;
        entry.graph.visible = layers.walkways;
        entry.overlay.visible = layers.walkways;
        entry.nodeDots.visible = layers.nodes;
        entry.labels.visible = layers.nodes && state.labelMode !== 'none';
        entry.checkpoints.visible = layers.packageCodes;
        entry.qrMarks.visible = layers.qrPoints;
        entry.pointMarks.visible = layers.points;
        for (const tag of entry.labels.children) {
            tag.userData.filteredOut = !shows(nodeHidden(tag.userData.nodeCode));
        }
        for (const marker of [...entry.pointMarks.children, ...entry.qrMarks.children]) {
            marker.visible = shows(pointHidden(marker.userData.pointKey));
        }
    }
    for (const [code, dot] of state.nodeDots) {
        dot.visible = shows(nodeHidden(code));
    }
    if (state.connectorGroup) {
        state.connectorGroup.visible = !only && layers.walkways;
    }
    grid.visible = !state.raw;
    // The highlight of what is open goes with Raw map; a tool's own preview (a pin, a path) stays.
    for (const object of state.previewObjects.filter((preview) => preview.userData.highlight)) {
        object.visible = !state.raw;
    }
    annotationRoot.visible = layers.annotations;
    for (const [id, object] of state.objects) {
        const floor = object.userData.floorCode;
        object.visible = (!only || !floor || floor === only) && shows(Boolean(object.userData.hidden));
    }
    scheduleDeclutter();
}

// ---------------------------------------------------------------------------
// Camera views
// ---------------------------------------------------------------------------

function visibleBox() {
    const box = new THREE.Box3();
    for (const entry of state.floors.values()) {
        if (entry.group.visible) {
            for (const mesh of entry.modelMeshes) {
                box.expandByObject(mesh);
            }
        }
    }
    if (box.isEmpty()) {
        box.setFromCenterAndSize(new THREE.Vector3(), new THREE.Vector3(10, 3, 10));
    }
    return box;
}

function fitView(mode) {
    stopCameraTween();
    const box = visibleBox();
    const centre = box.getCenter(new THREE.Vector3());
    const size = box.getSize(new THREE.Vector3());
    const span = Math.max(size.x, size.z, 4);
    grid.position.set(centre.x, box.min.y - 0.01, centre.z);
    grid.scale.setScalar(Math.max(1, span / 30));
    controls.target.copy(centre);
    const distance = span / (2 * Math.tan((camera.fov * Math.PI) / 360));
    if (mode === 'top') {
        camera.up.set(0, 0, -1);
        camera.position.set(centre.x, centre.y + distance * 1.1, centre.z + 0.001);
    } else {
        camera.up.set(0, 1, 0);
        camera.position.set(centre.x + span * 0.35, centre.y + distance * 0.75, centre.z + distance * 0.75);
    }
    camera.lookAt(centre);
    controls.update();
    drawGizmo();
}

// ---------------------------------------------------------------------------
// Navigation globe (bottom right): turns with the camera; drag it, click an
// axis or use the X tilt and Z heading bars to turn the view (view-gizmo.js).
// ---------------------------------------------------------------------------


/** The camera's right, up and back directions in the mall frame. */
function cameraBasis() {
    const along = (x, y, z) => A.threeToMall(new THREE.Vector3(x, y, z).applyQuaternion(camera.quaternion));
    return { right: along(1, 0, 0), up: along(0, 1, 0), back: along(0, 0, 1) };
}

/** Heading, tilt and roll of the view now. */
function currentView() {
    const angles = V.viewAngles(A.threeToMall(camera.position.clone().sub(controls.target)));
    const basis = cameraBasis();
    const roll = V.rollOf({ x: -basis.back.x, y: -basis.back.y, z: -basis.back.z }, basis.up);
    return { ...angles, roll, basis };
}

/** Turn the camera around the point it orbits to a heading and tilt, keeping its distance. */
function setView(heading, tilt) {
    stopCameraTween();
    const { distance } = currentView();
    const offset = V.offsetFor(V.wrapDegrees(heading), tilt, distance || 10);
    camera.up.set(0, 1, 0);
    camera.position.copy(controls.target.clone().add(new THREE.Vector3(...A.mallToThree(offset))));
    camera.lookAt(controls.target);
    controls.update();
    requestRender();
    drawGizmo();
}

function buildGizmoBars() {
    const make = (axis, label, min, max, step, onInput) => {
        const row = Object.assign(document.createElement('label'), { className: 'gizmo-bar' });
        row.style.setProperty('--axis', AXIS_COLOURS[axis]);
        const name = document.createElement('span');
        name.append(Object.assign(document.createElement('b'), { textContent: axis.toUpperCase() }), ` ${label}`);
        const input = Object.assign(document.createElement('input'), { type: 'range', min, max, step });
        input.setAttribute('aria-label', `${axis.toUpperCase()} ${label}`);
        const value = document.createElement('output');
        if (onInput) {
            input.addEventListener('input', () => onInput(Number(input.value)));
        } else {
            input.disabled = true;
            row.title = 'The view never rolls: the floor stays level (in Top, north is up).';
        }
        row.append(name, input, value);
        gizmo.bars[axis] = { input, value };
        return row;
    };
    $('gizmo-bars').replaceChildren(
        make('x', 'tilt', V.MIN_TILT, V.MAX_TILT, 0.5, (tilt) => setView(currentView().heading, tilt)),
        make('y', 'roll', -180, 180, 1, null),
        make('z', 'heading', 0, 359, 1, (heading) => setView(heading, currentView().tilt)),
    );
}

/** Draw the globe as the camera sees it, and sync the bars. */
function drawGizmo() {
    const canvas = gizmo.canvas;
    const ratio = Math.min(window.devicePixelRatio || 1, 2);
    const size = 120;
    if (canvas.width !== size * ratio) {
        canvas.width = canvas.height = size * ratio;
    }
    const ctx = canvas.getContext('2d');
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.clearRect(0, 0, size, size);
    const view = currentView();
    const radius = 40;
    const [cx, cy] = [size / 2, size / 2];
    const at = (direction, r = radius) => {
        const p = V.projectOnGlobe(direction, view.basis);
        return { x: cx + p.x * r, y: cy - p.y * r, depth: p.depth };
    };

    const sphere = ctx.createRadialGradient(cx - 12, cy - 14, 6, cx, cy, radius);
    sphere.addColorStop(0, '#ffffff');
    sphere.addColorStop(1, '#dbe5f2');
    ctx.beginPath();
    ctx.arc(cx, cy, radius, 0, Math.PI * 2);
    ctx.fillStyle = sphere;
    ctx.fill();
    ctx.strokeStyle = '#b8c6d9';
    ctx.lineWidth = 1;
    ctx.stroke();

    // The equator and the two meridians through the axes, faint behind the globe.
    const circles = [
        [(a) => ({ x: Math.cos(a), y: Math.sin(a), z: 0 }), AXIS_COLOURS.z],
        [(a) => ({ x: Math.cos(a), y: 0, z: Math.sin(a) }), AXIS_COLOURS.y],
        [(a) => ({ x: 0, y: Math.cos(a), z: Math.sin(a) }), AXIS_COLOURS.x],
    ];
    for (const [point, colour] of circles) {
        for (let i = 0; i < 48; i++) {
            const a = at(point((i / 48) * Math.PI * 2));
            const b = at(point(((i + 1) / 48) * Math.PI * 2));
            ctx.beginPath();
            ctx.moveTo(a.x, a.y);
            ctx.lineTo(b.x, b.y);
            ctx.globalAlpha = (a.depth + b.depth) / 2 >= 0 ? 0.55 : 0.14;
            ctx.strokeStyle = colour;
            ctx.stroke();
        }
    }
    ctx.globalAlpha = 1;

    // The axes, the far ones first.
    const axes = [];
    for (const [axis, direction] of [['x', { x: 1, y: 0, z: 0 }], ['y', { x: 0, y: 1, z: 0 }], ['z', { x: 0, y: 0, z: 1 }]]) {
        axes.push({ axis, sign: 1, tip: at(direction, radius + 10) });
        axes.push({ axis, sign: -1, tip: at({ x: -direction.x, y: -direction.y, z: -direction.z }, radius + 10) });
    }
    axes.sort((a, b) => a.tip.depth - b.tip.depth);
    gizmo.tips = [];
    for (const { axis, sign, tip } of axes) {
        const colour = AXIS_COLOURS[axis];
        ctx.globalAlpha = tip.depth >= -0.05 ? 1 : 0.55;
        if (sign > 0) {
            ctx.beginPath();
            ctx.moveTo(cx, cy);
            ctx.lineTo(tip.x, tip.y);
            ctx.strokeStyle = colour;
            ctx.lineWidth = 2.5;
            ctx.stroke();
        }
        ctx.beginPath();
        ctx.arc(tip.x, tip.y, sign > 0 ? 9 : 6, 0, Math.PI * 2);
        ctx.fillStyle = sign > 0 ? colour : '#ffffff';
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = colour;
        ctx.stroke();
        if (sign > 0) {
            ctx.fillStyle = '#ffffff';
            ctx.font = '700 11px system-ui, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(axis.toUpperCase(), tip.x, tip.y + 0.5);
        }
        gizmo.tips.push({ axis, sign, x: tip.x, y: tip.y, depth: tip.depth });
    }
    ctx.globalAlpha = 1;
    ctx.lineWidth = 1;

    for (const bar of V.barsFor(view)) {
        const control = gizmo.bars[bar.axis];
        if (!control) {
            continue;
        }
        if (document.activeElement !== control.input) {
            control.input.value = String(bar.value);
        }
        control.input.style.setProperty('--fill', `${(bar.fill * 100).toFixed(1)}%`);
        control.value.textContent = `${Math.round(bar.value)}°`;
    }
}

/** Look at the orbit point from an axis end: from above for +Z, level for X and Y. */
function viewFromAxis(axis, sign) {
    const view = currentView();
    if (axis === 'z') {
        setView(view.heading, sign > 0 ? V.MAX_TILT : V.MIN_TILT);
    } else {
        setView(axis === 'x' ? (sign > 0 ? 0 : 180) : (sign > 0 ? 90 : 270), 0);
    }
}

gizmo.canvas.addEventListener('pointerdown', (event) => {
    gizmo.canvas.setPointerCapture(event.pointerId);
    const view = currentView();
    gizmo.drag = { x: event.clientX, y: event.clientY, heading: view.heading, tilt: view.tilt, moved: false };
});
gizmo.canvas.addEventListener('pointermove', (event) => {
    const drag = gizmo.drag;
    if (!drag) {
        return;
    }
    const [dx, dy] = [event.clientX - drag.x, event.clientY - drag.y];
    if (Math.hypot(dx, dy) > 3) {
        drag.moved = true;
    }
    if (drag.moved) {
        setView(drag.heading - dx * 0.8, drag.tilt + dy * 0.8);
    }
});
gizmo.canvas.addEventListener('pointerup', (event) => {
    const drag = gizmo.drag;
    gizmo.drag = null;
    if (!drag || drag.moved) {
        return;
    }
    const rect = gizmo.canvas.getBoundingClientRect();
    const [x, y] = [(event.clientX - rect.left) * (120 / rect.width), (event.clientY - rect.top) * (120 / rect.height)];
    const hit = [...gizmo.tips].sort((a, b) => b.depth - a.depth).find((tip) => Math.hypot(tip.x - x, tip.y - y) <= 11);
    if (hit) {
        viewFromAxis(hit.axis, hit.sign);
    }
});
gizmo.canvas.addEventListener('pointercancel', () => { gizmo.drag = null; });
gizmo.canvas.addEventListener('keydown', (event) => {
    const view = currentView();
    const turns = { ArrowLeft: [15, 0], ArrowRight: [-15, 0], ArrowUp: [0, 15], ArrowDown: [0, -15] }[event.key];
    if (turns) {
        event.preventDefault();
        setView(view.heading + turns[0], view.tilt + turns[1]);
    }
});
buildGizmoBars();
drawGizmo();

function focusOn(annotation) {
    stopCameraTween();
    const target = v3(annotation.position);
    const offset = camera.position.clone().sub(controls.target);
    const length = Math.min(Math.max(offset.length(), 3), 8);
    controls.target.copy(target);
    camera.position.copy(target.clone().add(offset.setLength(length)));
}

// ---------------------------------------------------------------------------
// Annotation rendering
// ---------------------------------------------------------------------------

function drawPanel(annotation) {
    const kind = A.KINDS[annotation.kind];
    const width = 1024;
    const height = Math.round(width / kind.aspect);
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    const radius = Math.min(width, height) * 0.08;

    ctx.fillStyle = annotation.background;
    ctx.beginPath();
    ctx.roundRect(0, 0, width, height, radius);
    ctx.fill();
    ctx.lineWidth = Math.max(6, height * 0.02);
    ctx.strokeStyle = 'rgba(255,255,255,0.25)';
    ctx.stroke();

    ctx.fillStyle = annotation.color;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    const family = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';

    const fitLines = (text, maxWidth, maxHeight, maxLines, weight) => ({
        weight,
        ...A.fitText(text, maxWidth, maxHeight, maxLines, (t, size) => {
            ctx.font = `${weight} ${size}px ${family}`;
            return ctx.measureText(t).width;
        }),
    });

    const drawBlock = (block, centreY) => {
        ctx.font = `${block.weight} ${block.size}px ${family}`;
        const top = centreY - ((block.lines.length - 1) * block.size * 1.15) / 2;
        block.lines.forEach((line, i) => ctx.fillText(line, width / 2, top + i * block.size * 1.15));
    };

    const image = annotation.image ? state.images.get(annotation.image) : null;
    if (annotation.kind === 'shop_sign') {
        const hasSubtitle = annotation.subtitle.trim() !== '';
        const title = fitLines(annotation.text, width * 0.88, height * (hasSubtitle ? 0.42 : 0.55), hasSubtitle ? 1 : 2, 800);
        drawBlock(title, height * (hasSubtitle ? 0.4 : 0.5));
        if (hasSubtitle) {
            ctx.globalAlpha = 0.85;
            drawBlock(fitLines(annotation.subtitle, width * 0.85, height * 0.2, 1, 500), height * 0.76);
            ctx.globalAlpha = 1;
        }
        if (image?.complete && image.naturalWidth) {
            const size = height * 0.7;
            ctx.save();
            ctx.beginPath();
            ctx.roundRect(height * 0.15, height * 0.15, size, size, radius * 0.6);
            ctx.clip();
            drawCover(ctx, image, height * 0.15, height * 0.15, size, size);
            ctx.restore();
        }
    } else {
        let textTop = height * 0.12;
        if (image?.complete && image.naturalWidth) {
            const pad = width * 0.06;
            ctx.save();
            ctx.beginPath();
            ctx.roundRect(pad, pad, width - 2 * pad, height * 0.58, radius * 0.6);
            ctx.clip();
            drawCover(ctx, image, pad, pad, width - 2 * pad, height * 0.58);
            ctx.restore();
            textTop = height * 0.66;
        }
        const titleHeight = image ? height * 0.1 : height * 0.16;
        const title = fitLines(annotation.text, width * 0.86, titleHeight, image ? 2 : 3, 800);
        drawBlock(title, textTop + (image ? height * 0.1 : height * 0.3));
        if (annotation.subtitle.trim() !== '') {
            ctx.globalAlpha = 0.8;
            drawBlock(fitLines(annotation.subtitle, width * 0.84, height * 0.05, 2, 500), image ? height * 0.9 : height * 0.72);
            ctx.globalAlpha = 1;
        }
        ctx.font = `600 ${height * 0.025}px ${family}`;
        ctx.globalAlpha = 0.6;
        ctx.textAlign = 'left';
        ctx.fillText('AD', width * 0.05, height * 0.035);
        ctx.globalAlpha = 1;
    }
    return canvas;
}

function drawCover(ctx, image, x, y, w, h) {
    const scale = Math.max(w / image.naturalWidth, h / image.naturalHeight);
    const sw = w / scale;
    const sh = h / scale;
    ctx.drawImage(image, (image.naturalWidth - sw) / 2, (image.naturalHeight - sh) / 2, sw, sh, x, y, w, h);
}

function ensureImage(annotation) {
    if (!annotation.image || state.images.has(annotation.image)) {
        return;
    }
    const image = new Image();
    image.onload = () => {
        for (const item of state.annotations) {
            if (item.image === annotation.image) {
                rebuildObject(item);
            }
        }
    };
    image.src = annotation.image;
    state.images.set(annotation.image, image);
}

function buildObject(annotation) {
    ensureImage(annotation);
    const width = annotation.width_m;
    const height = A.panelHeight(annotation);
    const group = new THREE.Group();
    group.userData.annotationId = annotation.id;

    const texture = new THREE.CanvasTexture(drawPanel(annotation));
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.anisotropy = renderer.capabilities.getMaxAnisotropy();
    const geometry = new THREE.PlaneGeometry(width, height);
    const front = new THREE.Mesh(geometry, new THREE.MeshBasicMaterial({ map: texture, side: THREE.FrontSide }));
    const back = new THREE.Mesh(geometry, new THREE.MeshBasicMaterial({ color: 0x2b313c, side: THREE.FrontSide }));
    back.rotation.y = Math.PI;
    const panel = new THREE.Group();
    panel.add(front, back);

    const base = v3(annotation.position);
    if (annotation.mount === 'wall') {
        panel.position.set(0, annotation.lift_m, 0.03);
    } else {
        panel.position.set(0, annotation.lift_m + height / 2, 0);
        const poleHeight = annotation.lift_m;
        if (poleHeight > 0.05) {
            const pole = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.025, poleHeight, 10), new THREE.MeshBasicMaterial({ color: 0x8a94a6 }));
            pole.position.set(0, poleHeight / 2, -0.03);
            const foot = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.2, 0.03, 20), new THREE.MeshBasicMaterial({ color: 0x5d6675 }));
            foot.position.set(0, 0.015, -0.03);
            group.add(pole, foot);
        }
    }
    group.add(panel);
    group.position.copy(base);
    group.rotation.y = A.yawToRotationY(annotation.yaw_deg);

    if (annotation.id === state.selectedId) {
        const outline = new THREE.LineSegments(new THREE.EdgesGeometry(new THREE.PlaneGeometry(width + 0.06, height + 0.06)), new THREE.LineBasicMaterial({ color: COLOURS.selected, depthTest: false }));
        outline.position.z = 0.005;
        outline.renderOrder = 4;
        panel.add(outline);
    }
    return group;
}

function rebuildObject(annotation) {
    const old = state.objects.get(annotation.id);
    if (old) {
        annotationRoot.remove(old);
        disposeObject(old);
    }
    const object = buildObject(annotation);
    dimIfUnseen(object, annotation);
    const seen = signVisibility(annotation);
    Object.assign(object.userData, { floorCode: annotation.floor_code ?? null, seenState: seen.state, hidden: !seen.visible });
    annotationRoot.add(object);
    state.objects.set(annotation.id, object);
    applyVisibility();
}

function disposeObject(object) {
    object.traverse((child) => {
        child.geometry?.dispose();
        if (child.material) {
            if (child.material.map && child.material.map !== glowTexture) {
                child.material.map.dispose();
            }
            child.material.dispose();
            lineMaterials.delete(child.material);
        }
    });
}

function setAnnotations(list) {
    for (const object of state.objects.values()) {
        annotationRoot.remove(object);
        disposeObject(object);
    }
    state.objects.clear();
    state.annotations = list;
    state.selectedId = null;
    list.forEach(rebuildObject);
    renderList();
    renderEditor();
}

// ---------------------------------------------------------------------------
// Picking and placing
// ---------------------------------------------------------------------------

const raycaster = new THREE.Raycaster();
const pointer = new THREE.Vector2();

function setPointer(event) {
    // The canvas's own box: both side panels change where it starts and how wide it is.
    camera.updateMatrixWorld();
    const rect = renderer.domElement.getBoundingClientRect();
    pointer.set(((event.clientX - rect.left) / rect.width) * 2 - 1, -((event.clientY - rect.top) / rect.height) * 2 + 1);
    raycaster.setFromCamera(pointer, camera);
}

/**
 * Where the pointer meets the scan. With allowPlane, a click that misses the
 * scan (a hole in it, or the floor beyond it) meets the floor's level instead,
 * when one floor is shown: points, paths and moved nodes can go there too.
 */
function pickSurface(allowPlane = false) {
    const visible = [...state.floors.values()].filter((e) => e.group.visible);
    const hit = raycaster.intersectObjects(visible.flatMap((e) => e.modelMeshes), false)[0];
    if (hit) {
        const normal = hit.face.normal.clone().transformDirection(hit.object.matrixWorld).normalize();
        if (normal.dot(raycaster.ray.direction) > 0) {
            normal.negate();
        }
        return { point: hit.point.clone(), normal, floorCode: hit.object.userData.floorCode };
    }
    if (!allowPlane || visible.length !== 1) {
        return null;
    }
    const floor = visible[0].floor;
    const point = raycaster.ray.intersectPlane(new THREE.Plane(new THREE.Vector3(0, 1, 0), -floor.elevation_m), new THREE.Vector3());
    return point ? { point, normal: new THREE.Vector3(0, 1, 0), floorCode: floor.floor_code, plane: true } : null;
}

/**
 * Where the graph's nodes, the points' markers and the walkways are drawn on
 * the screen now, for picking them by a click (floors and layers that are
 * hidden are left out).
 */
function drawnOnScreen() {
    const rect = renderer.domElement.getBoundingClientRect();
    const only = $('floor-select').value;
    const shown = (floorCode) => !only || only === floorCode;
    const project = (x, y, z) => {
        const v = v3({ x, y, z }).project(camera);
        return { x: ((v.x + 1) / 2) * rect.width, y: ((1 - v.y) / 2) * rect.height, depth: v.z };
    };
    const nodes = [];
    const edges = [];
    const layers = viewLayers();
    const drawn = (hidden) => H.shownInView(hidden, layers.hidden);
    if (state.graph && layers.nodes) {
        for (const node of state.graph.nodes) {
            // A point's own node is picked by its marker.
            if (shown(node.floor) && !node.point_key && drawn(nodeHidden(node.code))) {
                nodes.push({ code: node.code, ...project(node.x, node.y, node.z + 0.05) });
            }
        }
    }
    if (state.graph && layers.walkways) {
        state.graph.edges.forEach((edge, index) => {
            const a = state.graphNodes.get(edge.from);
            const b = state.graphNodes.get(edge.to);
            if (a && b && shown(a.floor) && shown(b.floor)) {
                const pa = project(a.x, a.y, a.z + 0.04);
                const pb = project(b.x, b.y, b.z + 0.04);
                edges.push({ index, ax: pa.x, ay: pa.y, bx: pb.x, by: pb.y, depth: Math.max(pa.depth, pb.depth) });
            }
        });
    }
    for (const marker of state.markers) {
        if (shown(marker.floor) && (marker.qr ? layers.qrPoints : layers.points) && drawn(pointHidden(marker.point.key))) {
            nodes.push({ code: `marker:${marker.point.key}`, ...project(marker.x, marker.y, marker.z) });
        }
    }
    return { nodes, edges };
}

/**
 * The node, walkway or point under the pointer, by where they are drawn.
 *
 * @returns {{ kind: 'node', node: object } | { kind: 'edge', edge: object, a: object, b: object } | { kind: 'point', point: object } | null}
 */
function pickGraphAt(event) {
    const label = pickLabel();
    if (label) {
        return label;
    }
    const rect = renderer.domElement.getBoundingClientRect();
    const picked = G.pickOnScreen(drawnOnScreen(), event.clientX - rect.left, event.clientY - rect.top);
    if (!picked) {
        return null;
    }
    if (picked.kind === 'edge') {
        const edge = state.graph.edges[picked.index];
        return { kind: 'edge', edge, a: state.graphNodes.get(edge.from), b: state.graphNodes.get(edge.to) };
    }
    if (picked.code.startsWith('marker:')) {
        const point = state.points.find((p) => p.key === picked.code.slice('marker:'.length));
        const node = point && state.graph?.nodes.find((n) => n.point_key === point.key);
        return node ? { kind: 'node', node } : point ? { kind: 'point', point } : null;
    }
    const node = state.graphNodes.get(picked.code);
    return node ? { kind: 'node', node } : null;
}

/** Whether an object and every group it is in are shown. */
function shownInScene(object) {
    for (let current = object; current; current = current.parent) {
        if (!current.visible) {
            return false;
        }
    }
    return true;
}

/** The node code or point key an object stands for, from itself or the marker group it is in. */
function markerOwner(object) {
    for (let current = object; current; current = current.parent) {
        if (current.userData.nodeCode || current.userData.pointKey) {
            return { nodeCode: current.userData.nodeCode, pointKey: current.userData.pointKey };
        }
    }
    return null;
}

/**
 * The node or point whose label (such as "Unit G-03 main door"), QR code
 * square or point marker is under the pointer: labels are drawn over
 * everything, so they are picked first.
 */
function pickLabel() {
    const candidates = [];
    for (const entry of state.floors.values()) {
        for (const group of [entry.labels, entry.pointMarks, entry.checkpoints]) {
            group?.traverse((child) => {
                if ((child.isSprite || child.isMesh) && markerOwner(child) && shownInScene(child)) {
                    candidates.push(child);
                }
            });
        }
    }
    if (!candidates.length) {
        return null;
    }
    const hit = raycaster.intersectObjects(candidates, false)[0];
    if (!hit) {
        return null;
    }
    const { nodeCode, pointKey } = markerOwner(hit.object);
    if (pointKey) {
        const node = state.graph?.nodes.find((n) => n.point_key === pointKey);
        const point = state.points.find((p) => p.key === pointKey);
        return node ? { kind: 'node', node, fromLabel: true } : point ? { kind: 'point', point } : null;
    }
    const node = state.graphNodes.get(nodeCode);
    return node ? { kind: 'node', node, fromLabel: true } : null;
}

function pickAnnotation() {
    if (!annotationRoot.visible) {
        return null;
    }
    const hit = raycaster.intersectObjects([...state.objects.values()].filter((o) => o.visible), true)[0];
    if (!hit) {
        return null;
    }
    let object = hit.object;
    while (object && !object.userData.annotationId) {
        object = object.parent;
    }
    return object?.userData.annotationId ?? null;
}

function placement(surface) {
    const mount = A.mountForNormal(surface.normal);
    let yaw;
    if (mount === 'wall') {
        yaw = A.threeDirectionToYaw(surface.normal);
    } else {
        const toCamera = camera.position.clone().sub(surface.point);
        yaw = A.threeDirectionToYaw(toCamera);
    }
    return { mount, yaw: A.roundYaw(yaw), position: A.threeToMall(surface.point), floorCode: surface.floorCode };
}

function floorLevel(code) {
    return state.pkg?.floors.find((f) => f.floor_code === code)?.elevation_m ?? 0;
}

let downAt = null;
renderer.domElement.addEventListener('pointerdown', (event) => {
    downAt = { x: event.clientX, y: event.clientY };
});
/** True while a click on the map is handled: what it selects shows in the Inspector without opening it. */
let clickOnMap = false;
/** What was under the pointer at the last click without a tool: { pivot, x, y, time }. */
let clickPivot = null;
renderer.domElement.addEventListener('pointerup', (event) => {
    if (!downAt || Math.hypot(event.clientX - downAt.x, event.clientY - downAt.y) > 5 || event.button !== 0) {
        return;
    }
    setPointer(event);
    if (event.altKey) {
        // Alt+click (Option+click) sets the point the view turns around, in any mode; it never selects or places.
        setPivotAt(event);
        return;
    }
    const secondOfPair = clickPivot && performance.now() - clickPivot.time < 800 && Math.hypot(event.clientX - clickPivot.x, event.clientY - clickPivot.y) <= 24;
    if (!state.tool && state.pkg && !secondOfPair) {
        // A double-click turns around what was under its first click, before that click moves the view.
        clickPivot = { pivot: pivotUnderPointer(event), x: event.clientX, y: event.clientY, time: performance.now() };
    }
    clickOnMap = true;
    try {
        handleClick(event);
    } finally {
        clickOnMap = false;
    }
});

// ---------------------------------------------------------------------------
// Navigation that follows the pointer: the wheel and a pinch zoom at the spot
// under the pointer (or between the fingers), and a double-click or double-tap
// (Alt+click in any mode) chooses the spot the view turns around. They move the
// camera only: nothing is selected, placed, saved or deleted by them.
// ---------------------------------------------------------------------------

/** The last spot zoomed at and where the pointer was: a wheel gesture keeps it while the pointer stays. */
const zoomAnchor = { point: null, x: NaN, y: NaN, time: 0 };

/** The visible scan under the pointer (raycaster set): hidden floors, labels, markers and signs are left out. */
function scanUnderPointer() {
    const meshes = [...state.floors.values()].filter((entry) => shownInScene(entry.group)).flatMap((entry) => entry.modelMeshes);
    return raycaster.intersectObjects(meshes, false)[0]?.point ?? null;
}

/** Where to zoom for the pointer at (x, y) on the page: the scan, the shown floor's level, the view plane, or the last spot. */
function zoomAnchorAt(x, y) {
    const now = performance.now();
    if (zoomAnchor.point && now - zoomAnchor.time < 400 && Math.hypot(x - zoomAnchor.x, y - zoomAnchor.y) < 3) {
        // Zooming keeps the spot under the pointer, so it is still the right one: no new raycast.
        zoomAnchor.time = now;
        return zoomAnchor.point;
    }
    setPointer({ clientX: x, clientY: y });
    const ray = raycaster.ray;
    const shown = [...state.floors.values()].filter((entry) => shownInScene(entry.group));
    const floorPoint = shown.length === 1
        ? ray.intersectPlane(new THREE.Plane(new THREE.Vector3(0, 1, 0), -shown[0].floor.elevation_m), new THREE.Vector3())
        : null;
    const forward = camera.getWorldDirection(new THREE.Vector3());
    const chosen = N.chooseAnchor({
        surface: scanUnderPointer(),
        floorPoint,
        viewPoint: N.viewPlaneAnchor(ray.origin, ray.direction, controls.target, forward),
        last: zoomAnchor.point,
        camera: camera.position,
        orbitDistance: camera.position.distanceTo(controls.target),
    });
    if (!chosen) {
        return null;
    }
    Object.assign(zoomAnchor, { point: new THREE.Vector3(chosen.point.x, chosen.point.y, chosen.point.z), x, y, time: now, source: chosen.source });
    return zoomAnchor.point;
}

/** Move the camera and the point it turns around by factor about the anchor (below 1 comes closer). */
function zoomAt(anchor, factor) {
    if (!anchor || factor === 1) {
        return;
    }
    stopCameraTween();
    const next = N.zoomAbout(camera.position, controls.target, anchor, factor, {
        minDistance: controls.minDistance,
        maxDistance: Math.min(controls.maxDistance, camera.far / 2),
    });
    camera.position.set(next.camera.x, next.camera.y, next.camera.z);
    controls.target.set(next.target.x, next.target.y, next.target.z);
    camera.updateMatrixWorld();
    controls.update();
    requestRender();
}

// The wheel over the map zooms at the pointer; over a side panel it scrolls that panel (it never reaches here).
host.addEventListener('wheel', (event) => {
    if (event.target !== renderer.domElement || !state.pkg) {
        return;
    }
    event.preventDefault();
    event.stopPropagation(); // OrbitControls would zoom at the middle of the map instead.
    $('hover-card').hidden = true;
    const pixels = N.wheelPixels(event.deltaY, event.deltaMode, host.clientHeight);
    zoomAt(zoomAnchorAt(event.clientX, event.clientY), N.wheelScale(pixels, { pinch: event.ctrlKey }));
}, { capture: true, passive: false });

/** Fingers on the map now, and a pinch in progress: { spread, anchor }. */
const touches = new Map();
let pinch = null;
/** True from a second finger until every finger is lifted: those touches are not taps. */
let multiTouch = false;

const spreadOf = () => {
    const [a, b] = [...touches.values()];
    return Math.hypot(a.x - b.x, a.y - b.y);
};

renderer.domElement.addEventListener('pointerdown', (event) => {
    stopCameraTween();
    if (event.pointerType !== 'touch') {
        return;
    }
    touches.set(event.pointerId, { x: event.clientX, y: event.clientY });
    if (touches.size === 2) {
        multiTouch = true;
        const [a, b] = [...touches.values()];
        zoomAnchor.point = null; // a pinch looks again for the spot between the fingers
        pinch = { spread: spreadOf(), anchor: zoomAnchorAt((a.x + b.x) / 2, (a.y + b.y) / 2) };
    } else {
        pinch = null;
    }
});
renderer.domElement.addEventListener('pointermove', (event) => {
    if (!touches.has(event.pointerId)) {
        return;
    }
    touches.set(event.pointerId, { x: event.clientX, y: event.clientY });
    if (pinch && touches.size === 2) {
        const spread = spreadOf();
        zoomAt(pinch.anchor, N.pinchScale(pinch.spread, spread));
        pinch.spread = spread;
    }
});
const liftFinger = (event) => {
    touches.delete(event.pointerId);
    if (touches.size < 2) {
        pinch = null;
    }
};
renderer.domElement.addEventListener('pointerup', liftFinger);
renderer.domElement.addEventListener('pointercancel', liftFinger);

/** The spot under the pointer to turn around: a node or point, else a sign or advertisement, else the scan or the shown floor. */
function pivotUnderPointer(event) {
    const picked = pickGraphAt(event);
    if (picked?.kind === 'node') {
        return v3({ x: picked.node.x, y: picked.node.y, z: picked.node.z });
    }
    if (picked?.kind === 'point') {
        return v3({ x: picked.point.x, y: picked.point.y, z: picked.point.z ?? floorLevel(picked.point.floor_code) });
    }
    const annotationId = pickAnnotation();
    const object = annotationId ? state.objects.get(annotationId) : null;
    if (object) {
        return new THREE.Box3().setFromObject(object).getCenter(new THREE.Vector3());
    }
    return pickSurface(true)?.point ?? null;
}

/**
 * Turn the view around the spot under the pointer, looking at it from where the
 * camera is. A double-click or double-tap uses the spot found at its first
 * click, because that click may have moved the view (a label click flies to its node).
 */
function setPivotAt(event) {
    const first = clickPivot && performance.now() - clickPivot.time < 800 && Math.hypot(event.clientX - clickPivot.x, event.clientY - clickPivot.y) <= 24 ? clickPivot : null;
    clickPivot = null;
    setPointer(event);
    const pivot = first?.pivot ?? pivotUnderPointer(event);
    if (!pivot) {
        setStatus('Nothing there to turn around: double-click the scan, a node or a sign.');
        return;
    }
    const pose = N.focusPose(camera.position, controls.target, pivot);
    cameraTween = {
        from: { camera: camera.position.clone(), target: controls.target.clone() },
        to: { camera: new THREE.Vector3(pose.camera.x, pose.camera.y, pose.camera.z), target: pivot.clone() },
        start: performance.now(),
        ms: 260,
    };
    zoomAnchor.point = null;
    requestRender();
    setStatus('The view now turns around that spot. Fit shows the whole map again.');
}

/** Whether each of the last two presses on the map began while a tool waited for a click (then a double-click is no focus). */
const pressedWithTool = [false, false];
let lastTouchUp = -Infinity;
const taps = N.createTapCounter();

renderer.domElement.addEventListener('pointerdown', (event) => {
    if (event.isPrimary) {
        pressedWithTool.shift();
        pressedWithTool.push(Boolean(state.tool));
    }
});
renderer.domElement.addEventListener('dblclick', (event) => {
    if (performance.now() - lastTouchUp < 700 || pressedWithTool.some(Boolean) || !state.pkg) {
        return; // a touch double-tap is counted below; a tool keeps its clicks
    }
    setPivotAt(event);
});
renderer.domElement.addEventListener('pointerup', (event) => {
    if (event.pointerType !== 'touch') {
        return;
    }
    lastTouchUp = performance.now();
    const still = downAt && Math.hypot(event.clientX - downAt.x, event.clientY - downAt.y) <= 5;
    const counts = still && !multiTouch && !state.tool && !pressedWithTool[1] && Boolean(state.pkg);
    if (taps(event.clientX, event.clientY, lastTouchUp, counts)) {
        setPivotAt(event);
    }
    if (touches.size === 0) {
        multiTouch = false;
    }
});

let lastHover = 0;

/** The hover card of what the pointer is over. */
function hoverCardOf(picked) {
    if (picked.kind === 'node') {
        const node = picked.node;
        return G.nodeHoverCard(node, {
            typeName: NODE_TYPE_NAMES[node.type] ?? node.type,
            floorLevel: floorLevel(node.floor),
            walkways: G.walkwaysOf(node.code, state.graph?.edges ?? [], state.graphNodes).length,
            signs: annotationsAt(node.code).length,
            visitors: node.visibility ? S.summary(S.stateOf(node.visibility, new Date(), state.timezone)) : '',
        });
    }
    if (picked.kind === 'edge') {
        return G.edgeHoverCard(picked.edge);
    }
    const point = picked.point;
    return { title: point.name, lines: [`${point.kind_label} · ${point.key} · floor ${point.floor_code}`, `${Number(point.height_m).toFixed(2)} m above the floor`, `Route with point:${point.key}`] };
}

/** The hover card of the sign or advertisement under the pointer, if any. */
function signHoverCard() {
    const id = pickAnnotation();
    const annotation = id && state.annotations.find((a) => a.id === id);
    if (!annotation) {
        return null;
    }
    const node = tiedNode(annotation);
    const shopTag = annotation.unit_code ? ` · unit ${annotation.unit_code}` : (annotation.shop_name ? ` · ${annotation.shop_name}` : '');
    return {
        title: annotation.text,
        lines: [
            `${A.KINDS[annotation.kind].label} · ${annotation.id} · floor ${annotation.floor_code ?? '?'}${shopTag}`,
            `${heightAboveFloor(annotation).toFixed(2)} m above the floor`,
            node ? `Tied to ${node.label ?? node.code} (${node.code})` : 'Not tied to a node',
            `Visitors: ${S.summary(signVisibility(annotation))}`,
            'Click to edit',
        ],
    };
}

/** Show a hover card next to the pointer, or hide it (card null). */
function showHoverCard(event, card) {
    const box = $('hover-card');
    if (!card) {
        box.hidden = true;
        return;
    }
    const title = Object.assign(document.createElement('b'), { textContent: card.title });
    box.replaceChildren(title, ...card.lines.map((line) => Object.assign(document.createElement('span'), { textContent: line })));
    box.hidden = false;
    const area = box.parentElement.getBoundingClientRect();
    const [x, y] = [event.clientX - area.left, event.clientY - area.top];
    const left = x + 16 + box.offsetWidth > area.width ? x - 16 - box.offsetWidth : x + 16;
    const top = y + 16 + box.offsetHeight > area.height ? y - 16 - box.offsetHeight : y + 16;
    box.style.left = `${Math.max(4, left)}px`;
    box.style.top = `${Math.max(4, top)}px`;
}

renderer.domElement.addEventListener('pointerleave', () => { $('hover-card').hidden = true; });
renderer.domElement.addEventListener('pointerdown', () => { $('hover-card').hidden = true; });
renderer.domElement.addEventListener('pointermove', (event) => {
    const now = performance.now();
    if (now - lastHover < 90 || !state.pkg) {
        return;
    }
    lastHover = now;
    setPointer(event);
    const picking = !state.tool || ['graph', 'graph-connect', 'graph-pick'].includes(state.tool);
    const picked = picking ? pickGraphAt(event) : null;
    showHoverCard(event, picked ? hoverCardOf(picked) : (!state.tool ? signHoverCard() : null));
    if (picked) {
        renderer.domElement.style.cursor = 'pointer';
        if (picked.kind === 'node') {
            const node = picked.node;
            setStatus(`${node.label ? `${node.label} · ` : ''}${node.code} · ${node.what ?? NODE_TYPE_NAMES[node.type] ?? node.type} · click for details`);
        } else if (picked.kind === 'edge') {
            setStatus(`Walkway ${picked.edge.from} – ${picked.edge.to} · ${picked.edge.length_m} m · click for details`);
        } else {
            setStatus(`${picked.point.kind_label} “${picked.point.name}” · ${picked.point.key}`);
        }
        return;
    }
    renderer.domElement.style.cursor = state.tool ? 'crosshair' : '';
    const surface = pickSurface();
    if (!surface) {
        setStatus(`${NAV_HELP} · click a node, walkway or point for details`);
        return;
    }
    const p = A.threeToMall(surface.point);
    const mount = A.mountForNormal(surface.normal);
    setStatus(`x ${p.x.toFixed(2)} · y ${p.y.toFixed(2)} · z ${p.z.toFixed(2)} m · floor ${surface.floorCode} · ${mount}`);
});

function handleClick(event) {
    // Nodes and walkways are picked where they are drawn, so ones over a hole in the scan work too.
    if (['graph', 'graph-connect', 'graph-pick'].includes(state.tool)) {
        const picked = pickGraphAt(event);
        if (state.tool === 'graph') {
            graphClick(picked);
        } else if (state.tool === 'graph-connect') {
            graphConnect(picked);
        } else {
            graphPick(picked);
        }
        return;
    }
    if (['point', 'qr', 'path', 'move-edit', 'graph-move'].includes(state.tool)) {
        const needsWall = state.tool === 'qr' || (state.tool === 'move-edit' && state.pending?.kind === 'checkpoint');
        const surface = pickSurface(!needsWall);
        if (!surface) {
            showEditError(needsWall
                ? 'That click missed the scanned walls. Click on a wall or pillar face of the scan.'
                : 'That click missed the scan. Click on the scan, or choose one floor in View to click beside it.');
            return;
        }
        if (state.tool === 'point') {
            startPoint(surface);
        } else if (state.tool === 'qr') {
            startQr(surface);
        } else if (state.tool === 'move-edit') {
            moveEdited(surface);
        } else if (state.tool === 'graph-move') {
            graphMove(surface);
        } else {
            addPathCorner(surface);
        }
        return;
    }
    if (state.tool === 'shop_sign' || state.tool === 'advertisement' || state.tool === 'display') {
        const surface = pickSurface();
        if (!surface) {
            return;
        }
        const where = placement(surface);
        if (where.mount === 'floor') {
            where.position.z = Math.max(where.position.z, floorLevel(where.floorCode));
        }
        const display = state.tool === 'display' ? state.placingDisplay : null;
        const kind = display ? display.kind : state.tool;
        const annotation = A.createAnnotation(kind, where.position, { yaw_deg: where.yaw, mount: where.mount, floor_code: where.floorCode, existing: state.annotations });
        if (display) {
            // A mall ad or sign (ISM-198): its content comes from the Smart Mall app; it stands once on a map.
            Object.assign(annotation, L.displayContent(display));
            markDisplayPlaced(display.display_id, annotation);
        }
        retie(annotation);
        state.annotations.push(annotation);
        const previous = selected();
        state.selectedId = annotation.id;
        if (previous) {
            rebuildObject(previous);
        }
        rebuildObject(annotation);
        renderList();
        renderEditor();
        if (!event.shiftKey || display) {
            setTool(null);
        }
        changed();
        window.ismPanels?.reveal('inspector', { section: $('selection-section') });
        if (!display) {
            $('f-text').focus();
            $('f-text').select();
        }
        return;
    }
    if (state.tool === 'move') {
        const annotation = selected();
        const surface = pickSurface();
        if (annotation && surface) {
            const where = placement(surface);
            Object.assign(annotation, { position: where.position, mount: where.mount, yaw_deg: where.yaw, floor_code: where.floorCode, lift_m: A.defaultLift(annotation.kind, where.mount) });
            retie(annotation);
            touch(annotation);
        }
        setTool(null);
        return;
    }
    // No tool: a label first (it is drawn over everything), then a sign or
    // advertisement, then a node, walkway or point.
    const label = pickLabel();
    if (label && !(state.pending && !state.pending.inspector)) {
        select(null);
        inspect(label);
        return;
    }
    const annotationId = pickAnnotation();
    select(annotationId);
    if (annotationId) {
        return;
    }
    const picked = pickGraphAt(event);
    if (!picked) {
        if (state.pending?.inspector) {
            closeEditForm();
        }
        return;
    }
    if (state.pending && !state.pending.inspector) {
        showEditError('Save or cancel the form that is open, then click again.');
        return;
    }
    inspect(picked);
}

/** Open the details of what a click picked. */
function inspect(picked) {
    formAnchor = null;
    if (picked.kind === 'node') {
        openNodeForm(picked.node);
        if (picked.fromLabel) {
            focusOn({ position: { x: picked.node.x, y: picked.node.y, z: picked.node.z } });
        }
    } else if (picked.kind === 'edge') {
        openEdgeForm(picked.edge, picked.a, picked.b);
    } else {
        closeEditForm();
        openPointForm(picked.point, null);
    }
}

function setTool(tool) {
    state.tool = tool;
    if (tool !== 'display') {
        state.placingDisplay = null;
        renderDisplays();
    }
    $('add-sign').classList.toggle('active', tool === 'shop_sign');
    $('add-ad').classList.toggle('active', tool === 'advertisement');
    $('move').classList.toggle('active', tool === 'move');
    $('add-point').classList.toggle('active', tool === 'point');
    $('add-qr').classList.toggle('active', tool === 'qr');
    $('add-path').classList.toggle('active', tool === 'path');
    $('edit-graph').classList.toggle('active', ['graph', 'graph-move', 'graph-connect', 'graph-pick'].includes(tool));
    renderer.domElement.style.cursor = tool ? 'crosshair' : '';
    $('app').classList.toggle('tool-active', Boolean(tool));
    const hints = {
        shop_sign: 'Click a wall or the floor to place the shop sign (Shift+click to keep adding, Esc to stop)',
        advertisement: 'Click a wall or the floor to place the advertisement (Shift+click to keep adding, Esc to stop)',
        display: `Click a wall or the floor to place “${state.placingDisplay?.text ?? ''}” (Esc to cancel)`,
        move: 'Click where the selected item should go (Esc to cancel)',
        point: 'Click the floor where the point goes (Esc to stop)',
        qr: 'Click the wall or pillar face where the QR code hangs (Esc to stop)',
        path: 'Click the floor at each corner of the path; a yellow dot joins an existing node or path end (Esc to cancel)',
        'move-edit': 'Click where it should go (Esc to cancel)',
        graph: 'Click a node (dot) or a walkway (line) to edit it (Esc to stop)',
        'graph-move': 'Click the new place of the node (Esc to cancel)',
        'graph-connect': state.pending?.graphAction === 'add_connector'
            ? `Click a landing node on another floor (not floor ${state.pending?.graphNode?.floor ?? ''}) — Esc to cancel`
            : 'Click the node to connect to (Esc to cancel)',
        'graph-pick': 'Click the node to pick (Esc to cancel)',
    };
    $('hint').textContent = hints[tool] ?? '';
    $('hint').style.display = tool ? 'block' : 'none';
}

// ---------------------------------------------------------------------------
// Selection, editor and list
// ---------------------------------------------------------------------------

function selected() {
    return state.annotations.find((a) => a.id === state.selectedId) ?? null;
}

function select(id) {
    const previous = state.selectedId;
    state.selectedId = id;
    if (id) {
        if (state.pending?.inspector) {
            // One inspector: the details of a node or walkway give way to the sign (an unfinished edit stays).
            closeEditForm();
        }
        $('selection-section').querySelector('.panel-section').open = true;
        window.ismPanels?.reveal('inspector', { section: $('selection-section'), soft: clickOnMap });
    }
    for (const changedId of new Set([previous, id])) {
        const annotation = state.annotations.find((a) => a.id === changedId);
        if (annotation) {
            rebuildObject(annotation);
        }
    }
    renderList();
    renderEditor();
}

/** The graph node a sign or advertisement is tied to, or null (no graph, or no node on its floor). */
function tiedNode(annotation) {
    const code = G.tieNodeFor(annotation, state.graph?.nodes);
    return code ? state.graphNodes.get(code) ?? null : null;
}

/** Tie a sign again to the best node, after it moved or its unit changed. */
function retie(annotation) {
    if (state.graph) {
        annotation.node_code = G.tieNodeFor({ ...annotation, node_code: null }, state.graph.nodes);
    }
}

/** Height of the panel's centre above its floor, in metres. */
function heightAboveFloor(annotation) {
    return A.panelCentre(annotation).z - floorLevel(annotation.floor_code);
}

/** The annotations tied to a node. */
function annotationsAt(code) {
    return state.annotations.filter((annotation) => tiedNode(annotation)?.code === code);
}

const tieGroup = new THREE.Group();
tieGroup.renderOrder = 5;
scene.add(tieGroup);

/** A dashed line from the selected sign down to its node, with a ring on the node. */
function drawTie() {
    disposeChildren(tieGroup);
    tieGroup.visible = !state.raw;
    const annotation = selected();
    const node = annotation && tiedNode(annotation);
    if (!node) {
        requestRender();
        return;
    }
    const colour = COLOURS.selected;
    const centre = A.panelCentre(annotation);
    const points = [v3({ x: node.x, y: node.y, z: node.z + 0.06 }), v3({ x: centre.x, y: centre.y, z: node.z + 0.06 }), v3(centre)];
    const line = new THREE.Line(new THREE.BufferGeometry().setFromPoints(points), new THREE.LineDashedMaterial({ color: colour, dashSize: 0.18, gapSize: 0.1, depthTest: false, transparent: true, opacity: 0.85, fog: false }));
    line.computeLineDistances();
    line.renderOrder = 5;
    tieGroup.add(line, haloDot(v3({ x: node.x, y: node.y, z: node.z + 0.08 }), colour, 0.2, 5));
    requestRender();
}

function renderNodeTie(annotation) {
    const node = tiedNode(annotation);
    $('f-node-block').hidden = !state.graph;
    if (!state.graph) {
        return;
    }
    const options = G.nodesByDistance(state.graph.nodes, annotation.floor_code, annotation.position).slice(0, 30);
    if (node && !options.some((option) => option.node.code === node.code)) {
        options.unshift({ node, distance: Math.hypot(node.x - annotation.position.x, node.y - annotation.position.y) });
    }
    $('f-node').replaceChildren(...options.map(({ node: option, distance }) => new Option(`${option.code} · ${option.label ?? option.what ?? option.type} · ${distance.toFixed(1)} m away`, option.code)));
    $('f-node').value = node?.code ?? '';
    $('f-node').disabled = !options.length;
    $('go-node').disabled = !node;
    $('v-node').textContent = node
        ? `${heightAboveFloor(annotation).toFixed(2)} m above floor ${annotation.floor_code}`
        : `no node on floor ${annotation.floor_code ?? '?'}`;
}

function renderEditor() {
    const annotation = selected();
    $('editor').hidden = !annotation;
    drawTie();
    if (!annotation) {
        return;
    }
    renderNodeTie(annotation);
    const fromMall = Boolean(annotation.display_id);
    const canEdit = fromMall
        ? (state.permissions.displays || state.permissions.annotations)
        : state.permissions.annotations;
    $('f-display-note').hidden = !fromMall && canEdit;
    $('f-display-note').textContent = !canEdit
        ? 'Read-only: this API key does not have permission to edit this item.'
        : (fromMall ? 'From the Smart Mall app: its kind, text, second line, picture, hours and hidden state are changed there. Here you set where it stands, its size and colours.' : '');
    for (const id of ['f-kind', 'f-text', 'f-subtitle', 'pick-image', 'duplicate']) {
        $(id).disabled = !canEdit || fromMall;
    }
    for (const id of ['f-mount', 'f-background', 'f-color', 'f-width', 'f-lift', 'f-yaw', 'face-camera', 'move', 'delete']) {
        $(id).disabled = !canEdit;
    }
    $('delete').textContent = fromMall ? 'Unplace' : 'Delete';
    $('delete').title = fromMall ? 'Take it off the map; it stays listed under Mall ads and signs' : '';
    $('f-kind').value = annotation.kind;
    $('f-mount').value = annotation.mount;
    $('f-text').value = annotation.text;
    $('f-subtitle').value = annotation.subtitle;
    renderSignShopPicker(annotation);
    $('f-shop-select').disabled = !canEdit;
    $('f-shop-search').disabled = !canEdit;
    $('f-unit').disabled = !canEdit;
    $('f-node').disabled = !canEdit || $('f-node').disabled;
    $('f-background').value = annotation.background;
    $('f-color').value = annotation.color;
    $('f-width').value = annotation.width_m;
    $('f-lift').value = annotation.lift_m;
    $('f-yaw').value = annotation.yaw_deg;
    $('clear-image').disabled = !canEdit || fromMall || !annotation.image;
    if (fromMall || !canEdit) {
        $('f-visibility').replaceChildren(Object.assign(document.createElement('p'), { className: 'muted', textContent: fromMall ? `${S.summary(signVisibility(annotation))} (set in the Smart Mall app)` : S.summary(signVisibility(annotation)) }));
        updateEditorLabels(annotation);
        return;
    }
    $('f-visibility').replaceChildren(visibilityControls(
        { hidden: Boolean(annotation.hidden), when_closed: annotation.when_closed ?? 'hide', schedule: annotation.schedule ?? null },
        (value) => {
            Object.assign(annotation, value);
            annotation.updated_at = new Date().toISOString();
            rebuildObject(annotation);
            renderList();
            changed();
        },
        annotation.kind === 'advertisement' ? 'advertisement' : 'sign',
    ));
    updateEditorLabels(annotation);
}

/**
 * Mall-aware shop / unit code picker for shop signs in the Selected panel.
 * Keeps the legacy unit input only for advertisements; preserves existing
 * manual codes and unavailable directory links across unrelated edits.
 */
function renderSignShopPicker(annotation, { focusNew = false } = {}) {
    if (state.shopPicker.id !== annotation.id) {
        state.shopPicker = { id: annotation.id, forceNew: false, query: '', draftCode: '' };
        $('f-shop-search').value = '';
    }
    const supportsShopPicker = annotation.kind === 'shop_sign' || annotation.kind === 'advertisement';
    $('f-shop-block').hidden = !supportsShopPicker;
    $('f-unit-block').hidden = supportsShopPicker;
    if (!supportsShopPicker) {
        $('f-unit').value = annotation.unit_code ?? '';
        return;
    }

    const pickerLabel = $('f-shop-block').querySelector('label[for="f-shop-select"]');
    if (pickerLabel) {
        pickerLabel.textContent = annotation.kind === 'advertisement'
            ? 'Advertisement for (optional — leave empty for mall advertisement)'
            : 'Shop / unit code (optional)';
    }

    const result = L.signShopChoices(state.shopDirectory, {
        query: state.shopPicker.query,
        annotation,
        forceNew: state.shopPicker.forceNew,
    });
    $('f-shop-search').hidden = state.shopDirectory.length === 0;
    const select = $('f-shop-select');
    select.replaceChildren(...result.options.map((choice) => new Option(choice.label, choice.value)));
    select.value = result.value;

    const isNew = result.value === L.SIGN_SHOP_NEW;
    $('f-new-unit-block').hidden = !isNew;
    const newInput = $('f-new-unit');
    const problemBox = $('f-shop-problem');
    if (isNew) {
        if (document.activeElement !== newInput) {
            newInput.value = state.shopPicker.draftCode;
        }
        const problem = L.unitCodeProblem(newInput.value);
        problemBox.textContent = problem;
        problemBox.hidden = !problem;
        newInput.setAttribute('aria-invalid', problem ? 'true' : 'false');
        if (focusNew) {
            newInput.focus();
        }
    } else {
        problemBox.textContent = '';
        problemBox.hidden = true;
        newInput.removeAttribute('aria-invalid');
    }

    const notes = L.signShopNotes({
        hasService: Boolean(service),
        loadState: state.shopDirectoryState,
        error: state.shopDirectoryError,
        editorMallId: state.shopEditorMallId,
        directoryCount: state.shopDirectory.length,
        annotation,
        selectedValue: result.value,
    });
    const noteEl = $('f-shop-note');
    noteEl.textContent = notes.directoryNote;
    noteEl.className = notes.directoryWarn ? 'warn' : 'muted';
    noteEl.hidden = !notes.directoryNote;
    const statusEl = $('f-shop-status');
    statusEl.textContent = notes.selectionNote;
    statusEl.hidden = !notes.selectionNote;
}

/** What visitors see of a sign or advertisement now. */
function signVisibility(annotation) {
    return S.state(Boolean(annotation.hidden), annotation.when_closed ?? 'hide', annotation.schedule ?? null, new Date(), state.timezone);
}

/** A sign visitors do not see now (hidden or closed) is drawn faint in the editor. */
function dimIfUnseen(object, annotation) {
    if (signVisibility(annotation).open_now) {
        return;
    }
    object.traverse((child) => {
        if (child.material) {
            child.material.transparent = true;
            child.material.opacity = (child.material.opacity ?? 1) * 0.35;
        }
    });
}

/**
 * Hide, opening hours and what visitors see outside them, for a sign,
 * advertisement, shop door, facility or point. onChange gets
 * {hidden, when_closed, schedule} each time the controls hold a valid
 * setting; a wrong one shows its problem and is not passed on.
 */
function visibilityControls(value, onChange, what = 'it') {
    const box = document.createElement('div');
    box.className = 'visibility';
    let current = { hidden: value.hidden, when_closed: value.when_closed, schedule: value.schedule, shop: value.shop ?? null };
    const [hideLabel, hide] = checkbox(`Hide this ${what} from visitors`, current.hidden);
    hide.title = 'Visitors never see it and apps cannot route to it, whatever its hours.';
    const type = document.createElement('select');
    type.append(...S.TYPES.map((option) => new Option(option.label, option.value)));
    type.value = current.schedule?.type ?? 'always';
    const whenClosed = document.createElement('select');
    whenClosed.append(...S.WHEN_CLOSED.map((option) => new Option(option.label, option.value)));
    whenClosed.value = current.when_closed;
    const hours = document.createElement('div');
    hours.className = 'hours';
    const status = textBlock('muted visibility-status', '');
    const problem = textBlock('warn', '');

    const timeInput = (time) => Object.assign(document.createElement('input'), { type: 'time', value: time, step: 60 });
    /**
     * The opening intervals of one day (or of every chosen day): up to
     * S.MAX_INTERVALS rows of opens and closes, for a lunch break or a late
     * evening. read() gives {opens, closes} for one, {intervals} for several.
     */
    const intervalList = (dayHours, name = '') => {
        const list = document.createElement('div');
        list.className = 'intervals';
        const rows = [];
        const more = button('+ hours', () => { addRow({ opens: '17:00', closes: '22:00' }); hours.dispatchEvent(new Event('change')); }, 'more-hours');
        more.title = `Add opening hours to the same day (at most ${S.MAX_INTERVALS}), for a break in the day`;
        const sync = () => {
            more.hidden = rows.length >= S.MAX_INTERVALS;
            rows.forEach((row, index) => { row.drop.hidden = rows.length === 1; row.element.dataset.index = String(index); });
        };
        const addRow = (interval) => {
            const opens = timeInput(interval.opens);
            const closes = timeInput(interval.closes);
            opens.setAttribute('aria-label', `${name ? `${name} ` : ''}opens`);
            closes.setAttribute('aria-label', `${name ? `${name} ` : ''}closes`);
            const element = document.createElement('div');
            element.className = 'interval';
            const row = { element, opens, closes };
            row.drop = button('×', () => {
                rows.splice(rows.indexOf(row), 1);
                element.remove();
                sync();
                hours.dispatchEvent(new Event('change'));
            });
            row.drop.title = 'Remove these hours';
            element.append(opens, closes, row.drop);
            list.insertBefore(element, more);
            rows.push(row);
            sync();
        };
        list.append(more);
        const initial = S.intervalsOf(dayHours);
        (initial.length ? initial : [{ opens: '10:00', closes: '22:00' }]).forEach(addRow);
        return {
            element: list,
            read: () => (rows.length === 1
                ? { opens: rows[0].opens.value, closes: rows[0].closes.value }
                : { intervals: rows.map((row) => ({ opens: row.opens.value, closes: row.closes.value })) }),
            setDisabled: (disabled) => {
                for (const row of rows) {
                    row.opens.disabled = row.closes.disabled = row.drop.disabled = disabled;
                }
                more.disabled = disabled;
            },
        };
    };
    const intervalHead = (indented = false) => {
        const head = document.createElement('div');
        head.className = `interval-head muted${indented ? ' indented' : ''}`;
        head.append(textBlock('', 'Opens'), textBlock('', 'Closes'));
        return head;
    };
    const localNow = () => {
        const parts = S.localParts(new Date(), state.timezone);
        return `${parts.date}T${parts.time}`;
    };
    let read = () => null;

    const drawHours = (schedule) => {
        hours.replaceChildren();
        const kind = type.value;
        whenClosed.disabled = kind === 'always';
        if (kind === 'always') {
            read = () => null;
            return;
        }
        if (kind === 'once') {
            const start = Object.assign(document.createElement('input'), { type: 'datetime-local', value: schedule?.start ?? localNow() });
            const endDefault = new Date(Date.now() + 7 * 86400000);
            const endParts = S.localParts(endDefault, state.timezone);
            const end = Object.assign(document.createElement('input'), { type: 'datetime-local', value: schedule?.end ?? `${endParts.date}T${endParts.time}` });
            const row = document.createElement('div');
            row.className = 'grid2';
            row.append(field('Starts', start), field('Ends', end));
            hours.append(row);
            read = () => ({ type: 'once', start: start.value, end: end.value });
            return;
        }
        if (kind === 'daily') {
            const list = intervalList(schedule?.type === 'daily' ? schedule : null);
            hours.append(intervalHead(), list.element);
            read = () => ({ type: 'daily', ...list.read() });
            return;
        }
        if (kind === 'weekly') {
            const days = document.createElement('div');
            days.className = 'days';
            const chosen = new Set(schedule?.days ?? [5, 6]);
            const boxes = S.DAY_NAMES.map((name, day) => {
                const [label, box] = checkbox(name, chosen.has(day));
                days.append(label);
                return box;
            });
            const list = intervalList(schedule?.type === 'weekly' ? schedule : null);
            hours.append(days, intervalHead(), list.element);
            read = () => ({ type: 'weekly', days: boxes.flatMap((box, day) => (box.checked ? [day] : [])), ...list.read() });
            return;
        }
        const rows = S.DAY_NAMES.map((name, day) => {
            const own = schedule?.hours?.[String(day)];
            const row = document.createElement('div');
            row.className = 'day-hours';
            const [label, box] = checkbox(name, schedule ? Boolean(own) : true);
            const list = intervalList(own ?? null, name);
            const sync = () => list.setDisabled(!box.checked);
            box.addEventListener('change', sync);
            sync();
            row.append(label, list.element);
            hours.append(row);
            return { day, box, list };
        });
        hours.prepend(intervalHead(true));
        read = () => ({
            type: 'per_day',
            hours: Object.fromEntries(rows.filter((row) => row.box.checked).map((row) => [String(row.day), row.list.read()])),
        });
    };

    const showStatus = () => {
        status.textContent = `${S.summary(S.stateOf(current, new Date(), state.timezone))} (times in ${current.shop?.timezone ?? state.timezone})`;
    };
    const update = () => {
        let schedule;
        try {
            schedule = S.normalise(read());
        } catch (error) {
            problem.textContent = error.message;
            return;
        }
        problem.textContent = '';
        current = { hidden: hide.checked, when_closed: whenClosed.value, schedule, shop: current.shop };
        showStatus();
        onChange(current);
    };

    drawHours(current.schedule);
    showStatus();
    type.addEventListener('change', () => { drawHours(null); update(); });
    hide.addEventListener('change', update);
    whenClosed.addEventListener('change', update);
    hours.addEventListener('change', update);
    if (current.shop) {
        // A door of a synced shop opens and closes with the shop (ISM-197); its own hours stay stored, unused.
        const shopHours = textBlock('', `${S.describeShop(current.shop.schedule)} · from the shop “${current.shop.name}” in the Smart Mall app`);
        read = () => current.schedule;
        whenClosed.disabled = false;
        box.append(hideLabel, field('Opening hours', shopHours), field('Outside its hours', whenClosed), status, problem);
        return box;
    }
    box.append(hideLabel, field('Shown', type), hours, field('Outside its hours', whenClosed), status, problem);
    return box;
}

function updateEditorLabels(annotation) {
    $('v-width').textContent = `${annotation.width_m.toFixed(2)} m × ${A.panelHeight(annotation).toFixed(2)} m`;
    $('v-lift').textContent = annotation.mount === 'floor' ? `${annotation.lift_m.toFixed(2)} m above the floor` : `${annotation.lift_m >= 0 ? '+' : ''}${annotation.lift_m.toFixed(2)} m from the clicked point`;
    $('v-yaw').textContent = `${Math.round(annotation.yaw_deg)}°`;
    const p = annotation.position;
    $('f-where').textContent = `${annotation.id} · floor ${annotation.floor_code ?? '?'} · x ${p.x.toFixed(2)}, y ${p.y.toFixed(2)}, z ${p.z.toFixed(2)} m`;
    if (state.graph) {
        renderNodeTie(annotation);
        drawTie();
    }
}

const signFilter = { kind: 'all', floor: '', query: '' };

function setupSignFilter() {
    const buttons = A.SIGN_FILTERS.map(({ value, label }) => {
        const control = button(label, () => {
            signFilter.kind = value;
            for (const other of buttons) {
                other.classList.toggle('active', other === control);
                other.setAttribute('aria-pressed', String(other === control));
            }
            renderList();
        });
        control.classList.toggle('active', value === signFilter.kind);
        control.setAttribute('aria-pressed', String(value === signFilter.kind));
        return control;
    });
    $('sign-kind').replaceChildren(...buttons);
    $('sign-search').addEventListener('input', (event) => {
        signFilter.query = event.target.value;
        renderList();
    });
    $('sign-floor').addEventListener('change', (event) => {
        signFilter.floor = event.target.value;
        renderList();
    });
}
setupSignFilter();

/** The floor choices of the sign list: every floor of the package, then floors only signs name. */
function renderSignFloors() {
    const codes = [...new Set([...(state.pkg?.floors ?? []).map((floor) => floor.floor_code), ...state.annotations.map((a) => a.floor_code).filter(Boolean)])];
    const select = $('sign-floor');
    const current = [...select.options].slice(1).map((option) => option.value);
    if (codes.join('|') !== current.join('|')) {
        select.replaceChildren(new Option('All floors', ''), ...codes.map((code) => new Option(`Floor ${code}`, code)));
        if (!codes.includes(signFilter.floor)) {
            signFilter.floor = '';
        }
        select.value = signFilter.floor;
    }
}

function renderList() {
    renderSignFloors();
    const shown = A.filterSigns(state.annotations, { ...signFilter, isHidden: (annotation) => !signVisibility(annotation).visible });
    $('count').textContent = E.countLabel(shown.length, state.annotations.length);
    $('list').replaceChildren(...shown.map((annotation) => {
        const li = document.createElement('li');
        li.classList.toggle('selected', annotation.id === state.selectedId);
        const swatch = document.createElement('span');
        swatch.className = 'swatch';
        swatch.style.background = annotation.background;
        const name = document.createElement('span');
        name.className = 'name';
        name.textContent = annotation.text;
        const meta = document.createElement('span');
        meta.className = 'muted';
        const seen = signVisibility(annotation);
        const shownAs = seen.state === 'hidden' ? ' · hidden' : (seen.open_now ? '' : (seen.visible ? ' · closed now' : ' · closed, hidden now'));
        const shopBadge = annotation.unit_code || annotation.shop_name || '';
        const kindBadge = annotation.kind === 'shop_sign'
            ? 'sign'
            : (annotation.shop_id || annotation.shop_name ? 'shop ad' : 'mall ad');
        meta.textContent = `${kindBadge} · ${annotation.floor_code ?? ''}${shopBadge ? ` · ${shopBadge}` : ''}${shownAs}`;
        li.classList.toggle('unseen', !seen.open_now);
        li.title = S.summary(seen);
        li.append(swatch, name, meta);
        li.addEventListener('click', () => {
            select(annotation.id);
            focusOn(annotation);
        });
        return li;
    }));
    if (!shown.length) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.style.cursor = 'default';
        const words = signFilter.query.trim();
        li.textContent = !state.annotations.length ? 'None yet. Use “Add in 3D”.'
            : words ? `Nothing here matches “${words}”.`
                : signFilter.kind === 'hidden' ? `Nothing${signFilter.floor ? ' on this floor' : ''} is hidden from visitors now.` : 'None of this kind on this floor.';
        $('list').append(li);
    }
    scheduleHiddenList();
    if (service) {
        renderDisplays();
    }
}

function touch(annotation) {
    annotation.updated_at = new Date().toISOString();
    rebuildObject(annotation);
    renderList();
    renderEditor();
    changed();
}

function bindField(id, apply, event = 'input') {
    $(id).addEventListener(event, () => {
        const annotation = selected();
        if (!annotation) {
            return;
        }
        apply(annotation, $(id).value);
        annotation.updated_at = new Date().toISOString();
        rebuildObject(annotation);
        updateEditorLabels(annotation);
        renderList();
        changed();
    });
}

bindField('f-text', (a, v) => { a.text = v.trim() === '' ? a.text : v.slice(0, 60); });
bindField('f-subtitle', (a, v) => { a.subtitle = v.slice(0, 80); });
bindField('f-unit', (a, v) => {
    a.unit_code = v.trim() === '' ? null : v.trim().slice(0, 40);
    retie(a);
});
$('f-shop-search').addEventListener('input', () => {
    state.shopPicker.query = $('f-shop-search').value;
    const annotation = selected();
    if (annotation && annotation.kind === 'shop_sign') {
        renderSignShopPicker(annotation);
    }
});
$('f-shop-select').addEventListener('change', () => {
    const annotation = selected();
    if (!annotation || annotation.kind !== 'shop_sign') {
        return;
    }
    const picked = L.parseSignShopValue($('f-shop-select').value);
    if (picked.mode === 'new') {
        state.shopPicker.forceNew = true;
        state.shopPicker.draftCode = !annotation.shop_id && annotation.unit_code ? annotation.unit_code : '';
        renderSignShopPicker(annotation, { focusNew: true });
        return;
    }
    state.shopPicker.forceNew = false;
    state.shopPicker.draftCode = '';
    if (picked.mode === 'manual' || picked.mode === 'unavailable') {
        renderSignShopPicker(annotation);
        return;
    }
    if (picked.mode === 'none') {
        annotation.shop_id = null;
        annotation.shop_name = null;
        annotation.unit_code = null;
    } else if (picked.mode === 'shop') {
        const shop = state.shopDirectory.find((entry) => entry.shop_id === picked.shop_id) ?? null;
        annotation.shop_id = picked.shop_id;
        annotation.shop_name = shop?.name ?? null;
        annotation.unit_code = picked.unit_code;
        // The sign shows the shop's name as the Smart Mall app has it.
        const text = L.signTextForShop(shop?.name);
        if (text) {
            annotation.text = text;
            $('f-text').value = text;
        }
    }
    annotation.updated_at = new Date().toISOString();
    rebuildObject(annotation);
    updateEditorLabels(annotation);
    renderList();
    renderSignShopPicker(annotation);
    changed();
});
$('f-new-unit').addEventListener('input', () => {
    const annotation = selected();
    if (!annotation || annotation.kind !== 'shop_sign') {
        return;
    }
    const raw = $('f-new-unit').value;
    state.shopPicker.draftCode = raw;
    const problem = L.unitCodeProblem(raw);
    const problemBox = $('f-shop-problem');
    problemBox.textContent = problem;
    problemBox.hidden = !problem;
    $('f-new-unit').setAttribute('aria-invalid', problem ? 'true' : 'false');
    if (problem) {
        return;
    }
    const code = L.normaliseUnitCode(raw);
    annotation.shop_id = null;
    annotation.shop_name = null;
    annotation.unit_code = code === '' ? null : code;
    annotation.updated_at = new Date().toISOString();
    rebuildObject(annotation);
    updateEditorLabels(annotation);
    renderList();
    changed();
});
bindField('f-node', (a, v) => { a.node_code = v || null; }, 'change');
$('go-node').addEventListener('click', () => {
    const node = selected() && tiedNode(selected());
    if (node) {
        openNodeForm(node);
        focusOn({ position: { x: node.x, y: node.y, z: node.z } });
    }
});
bindField('f-background', (a, v) => { a.background = v; });
bindField('f-color', (a, v) => { a.color = v; });
bindField('f-width', (a, v) => { a.width_m = Number(v); });
bindField('f-lift', (a, v) => { a.lift_m = Number(v); });
bindField('f-yaw', (a, v) => { a.yaw_deg = Number(v); });
bindField('f-kind', (a, v) => {
    a.kind = v;
    a.width_m = A.KINDS[v].width;
    a.lift_m = A.defaultLift(v, a.mount);
    if (v !== 'shop_sign' && v !== 'advertisement') {
        a.shop_id = null;
        a.shop_name = null;
        state.shopPicker.forceNew = false;
    }
    if (v === 'advertisement' && a.subtitle === '') {
        a.subtitle = 'Your offer here';
    }
    renderEditor();
}, 'change');
bindField('f-mount', (a, v) => {
    a.mount = v;
    a.lift_m = A.defaultLift(a.kind, v);
    if (v === 'floor') {
        a.position.z = floorLevel(a.floor_code);
    }
    renderEditor();
}, 'change');

$('face-camera').addEventListener('click', () => {
    const annotation = selected();
    if (!annotation) {
        return;
    }
    annotation.yaw_deg = A.roundYaw(A.threeDirectionToYaw(camera.position.clone().sub(v3(annotation.position))));
    touch(annotation);
});
$('move').addEventListener('click', () => setTool(state.tool === 'move' ? null : 'move'));
$('pick-image').addEventListener('click', () => $('image-input').click());
$('image-input').addEventListener('change', async () => {
    const file = $('image-input').files[0];
    $('image-input').value = '';
    const annotation = selected();
    if (!file || !annotation) {
        return;
    }
    annotation.image = await shrinkImage(file, 1024);
    touch(annotation);
});
$('clear-image').addEventListener('click', () => {
    const annotation = selected();
    if (annotation) {
        annotation.image = null;
        touch(annotation);
    }
});
$('duplicate').addEventListener('click', () => {
    const annotation = selected();
    if (!annotation) {
        return;
    }
    const copy = structuredClone(annotation);
    copy.id = A.nextId(state.annotations);
    const yaw = (annotation.yaw_deg * Math.PI) / 180;
    const shift = annotation.width_m + 0.3;
    copy.position.x += Math.sin(yaw) * shift;
    copy.position.y -= Math.cos(yaw) * shift;
    copy.created_at = copy.updated_at = new Date().toISOString();
    state.annotations.push(copy);
    select(copy.id);
    changed();
});
$('annotation-done').addEventListener('click', () => {
    if (['move', 'shop_sign', 'advertisement', 'display'].includes(state.tool)) setTool(null);
    select(null);
    $('list').closest('details').querySelector('summary').focus({ preventScroll: true });
});

$('delete').addEventListener('click', deleteSelected);

function deleteSelected() {
    const annotation = selected();
    if (!annotation) {
        return;
    }
    const object = state.objects.get(annotation.id);
    annotationRoot.remove(object);
    disposeObject(object);
    state.objects.delete(annotation.id);
    state.annotations = state.annotations.filter((a) => a.id !== annotation.id);
    state.selectedId = null;
    if (annotation.display_id) {
        markDisplayPlaced(annotation.display_id, null);
    }
    renderList();
    renderEditor();
    changed();
    requestRender();
}

async function shrinkImage(file, maxSide) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    return canvas.toDataURL('image/jpeg', 0.85);
}

// ---------------------------------------------------------------------------
// Saving and loading annotations
// ---------------------------------------------------------------------------

let saveTimer = null;
let saving = false;
let editNumber = 0;
let savedNumber = 0;
let baseline = null;
let conflict = null;
let drafts = null;
if (service) {
    try {
        drafts = new A.AnnotationDrafts(localStorage, service.mapId, crypto.randomUUID?.() ?? (Date.now() + '-' + Math.random()));
    } catch { /* The server and unload warning still work when local storage is disabled. */ }
}
let recoveredDraft = null;

function saveStatus(text) {
    $('save-note').textContent = text;
    $('retry-save').hidden = !text.startsWith('Not saved');
    message(text);
}

function guardExit(event) {
    event.preventDefault();
    event.returnValue = '';
}

function keepDraft() {
    if (!service || !baseline || editNumber === savedNumber) return;
    try {
        if (!drafts) throw new Error('Storage unavailable');
        drafts.keep(baseline, state.annotations);
    } catch {
        saveStatus('Browser storage is full or unavailable. Keep this tab open or use Save annotations to export your edits.');
    }
}

function offerDraft() {
    try {
        $('recover-draft').hidden = !drafts?.otherKeys().length;
    } catch {
        $('recover-draft').hidden = true;
    }
}

function showMerged(items) {
    const selectedId = state.selectedId;
    setAnnotations(items);
    if (items.some((item) => item.id === selectedId)) select(selectedId);
    requestRender();
}

function reconcile(base, latest, choice = null) {
    const result = A.mergeAnnotations(base.annotations, state.annotations, latest.annotations, choice);
    if (result.conflicts.length && !choice) {
        conflict = { base, latest };
        $('save-conflict').hidden = false;
        saveStatus('Both editors changed ' + result.conflicts.join(', ') + '. Choose which edits to keep.');
        keepDraft();
        return false;
    }
    baseline = latest;
    conflict = null;
    $('save-conflict').hidden = true;
    showMerged(result.annotations);
    return true;
}

$('retry-save').addEventListener('click', () => void saveToService());

for (const [button, choice] of [['keep-local', 'local'], ['use-remote', 'remote']]) {
    $(button).addEventListener('click', () => {
        if (conflict && reconcile(conflict.base, conflict.latest, choice)) changed();
    });
}

$('recover-draft').addEventListener('click', () => {
    if (!baseline || editNumber !== savedNumber) return;
    try {
        const entry = drafts?.latest();
        if (!entry) return offerDraft();
        const { draft, key, raw } = entry;
        const latest = baseline;
        recoveredDraft = { key, raw };
        baseline = draft.baseline;
        showMerged(draft.annotations);
        changed();
        reconcile(draft.baseline, latest);
    } catch (error) {
        saveStatus('Could not restore the draft: ' + error.message);
    }
});

if (service) {
    window.addEventListener('pagehide', keepDraft);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && editNumber !== savedNumber) {
            keepDraft();
            clearTimeout(saveTimer);
            void saveToService();
        }
    });
}

function changed() {
    clearTimeout(saveTimer);
    if (service) {
        editNumber++;
        window.addEventListener('beforeunload', guardExit);
        $('recover-draft').hidden = true;
        if (!conflict) {
            saveStatus('Unsaved edits. Saving…');
            saveTimer = setTimeout(saveToService, 350);
        }
        return;
    }
    saveTimer = setTimeout(() => {
        try {
            localStorage.setItem(state.storageKey, JSON.stringify(A.serialise(state.annotations, state.pkg)));
        } catch {
            message('This browser did not keep the changes (storage blocked or full). Use “Save annotations…”.');
        }
    }, 300);
}

function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

async function saveToService() {
    if (saving || conflict || !baseline || editNumber === savedNumber) return;
    saving = true;
    const sending = editNumber;
    const sent = structuredClone(state.annotations);
    let retry = false;
    try {
        const response = await fetch(service.annotationsUrl, {
            method: 'PUT',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify({ revision: baseline.revision, annotations: sent }),
        });
        if (response.status === 409) {
            const latest = await readAnnotations();
            retry = reconcile(baseline, latest);
            return;
        }
        if (response.status === 422) {
            const body = await response.json();
            saveStatus(`Not saved: ${Object.values(body.errors ?? {}).flat().join(' ') || body.message}`);
            return;
        }
        if (response.status === 401 || response.status === 419) {
            saveStatus('Not saved: your sign-in expired. Sign in again in another tab, then retry the save.');
            return;
        }
        if (!response.ok) {
            saveStatus(`Not saved: the map service answered HTTP ${response.status}.`);
            return;
        }
        const document = await response.json();
        const saved = A.parse(document).annotations;
        baseline = { revision: document.revision, annotations: saved };
        savedNumber = sending;
        const byId = new Map(saved.map((a) => [a.id, a]));
        const sentImages = new Map(sent.map((a) => [a.id, a.image]));
        for (const annotation of state.annotations) {
            const stored = byId.get(annotation.id);
            if (stored && stored.shop_id === (annotation.shop_id ?? null)) {
                annotation.shop_name = stored.shop_name ?? null;
            }
            if (stored?.display_id && stored.display_id === annotation.display_id) {
                // The Smart Mall app's content as the map service has it now (ISM-198).
                Object.assign(annotation, { kind: stored.kind, text: stored.text, subtitle: stored.subtitle, image: stored.image, hidden: stored.hidden, when_closed: stored.when_closed, schedule: stored.schedule });
                rebuildObject(annotation);
                continue;
            }
            if (stored?.image && annotation.image?.startsWith('data:') && annotation.image === sentImages.get(annotation.id)) {
                state.images.set(stored.image, state.images.get(annotation.image));
                annotation.image = stored.image;
            }
        }
        if (editNumber === savedNumber) {
            window.removeEventListener('beforeunload', guardExit);
            try {
                drafts?.saved(recoveredDraft);
                recoveredDraft = null;
                offerDraft();
            } catch { /* Server save succeeded even if browser storage is unavailable. */ }
            saveStatus('Saved ' + saved.length + ' item(s) at ' + new Date().toLocaleTimeString() + '.');
            renderList();
            renderEditor();
            loadDisplays();
        }
    } catch (error) {
        saveStatus('Not saved: ' + error.message + '. Retry the save or export your changes.');
    } finally {
        saving = false;
        if (!conflict && (retry || editNumber !== sending)) {
            clearTimeout(saveTimer);
            saveTimer = setTimeout(saveToService, 150);
        }
    }
}

async function readAnnotations() {
    const response = await fetch(service.annotationsUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
    if (!response.ok) throw new Error('Could not read annotations (HTTP ' + response.status + ').');
    const document = await response.json();
    if (typeof document.timezone === 'string' && document.timezone) {
        state.timezone = document.timezone;
    }
    const { annotations, errors } = A.parse(document);
    if (!Number.isInteger(document.revision) || errors.length) throw new Error('Could not load the complete annotation revision. Reload the editor.');
    return { revision: document.revision, annotations };
}

async function loadInitialAnnotations() {
    if (service) {
        baseline = await readAnnotations();
        setAnnotations(structuredClone(baseline.annotations));
        offerDraft();
        return;
    }
    const param = new URLSearchParams(location.search).get('annotations');
    if (param) {
        try {
            const response = await fetch(new URL(param, location.href));
            if (response.ok) {
                applyParsed(A.parse(await response.json()), `Loaded ${param}`);
                return;
            }
            message(`Could not read ${param} (HTTP ${response.status}).`);
        } catch (error) {
            message(`Could not read ${param}: ${error.message}`);
        }
    }
    try {
        const stored = state.storageKey ? localStorage.getItem(state.storageKey) : null;
        if (stored) {
            applyParsed(A.parse(stored), 'Restored the signs and advertisements kept in this browser.');
        }
    } catch {
        // Storage unavailable: start empty.
    }
}

function applyParsed(result, note) {
    setAnnotations(result.annotations);
    message([note, ...result.errors.map((e) => `Skipped: ${e}`)].filter(Boolean).join('\n'));
}

$('save').addEventListener('click', async () => {
    const text = JSON.stringify(A.serialise(state.annotations, state.pkg), null, 2);
    if (window.showSaveFilePicker) {
        try {
            const handle = await window.showSaveFilePicker({ suggestedName: 'annotations.json', types: [{ description: 'Annotations', accept: { 'application/json': ['.json'] } }] });
            const writable = await handle.createWritable();
            await writable.write(text);
            await writable.close();
            message(`Saved ${state.annotations.length} item(s) to ${handle.name}.`);
            return;
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
        }
    }
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([text], { type: 'application/json' }));
    link.download = 'annotations.json';
    link.click();
    URL.revokeObjectURL(link.href);
    message(`Downloaded annotations.json with ${state.annotations.length} item(s).`);
});
$('load').addEventListener('click', () => $('annotations-input').click());
$('annotations-input').addEventListener('change', async () => {
    const file = $('annotations-input').files[0];
    $('annotations-input').value = '';
    if (!file) {
        return;
    }
    try {
        if (state.annotations.length && !confirm(`Replace the ${state.annotations.length} item(s) on screen with ${file.name}?`)) {
            return;
        }
        applyParsed(A.parse(await file.text()), `Opened ${file.name}.`);
        changed();
    } catch (error) {
        message(`${file.name} is not a valid annotations file: ${error.message}`);
    }
});

// ---------------------------------------------------------------------------
// Wiring
// ---------------------------------------------------------------------------

$('add-sign').addEventListener('click', () => setTool(state.tool === 'shop_sign' ? null : 'shop_sign'));
$('add-ad').addEventListener('click', () => setTool(state.tool === 'advertisement' ? null : 'advertisement'));
$('add-point').addEventListener('click', () => {
    closeEditForm();
    setTool(state.tool === 'point' ? null : 'point');
});
$('add-qr').addEventListener('click', () => {
    closeEditForm();
    setTool(state.tool === 'qr' ? null : 'qr');
});
$('edit-graph').addEventListener('click', () => {
    const editing = ['graph', 'graph-move', 'graph-connect', 'graph-pick'].includes(state.tool);
    closeEditForm();
    setTool(editing ? null : 'graph');
});
$('add-path').addEventListener('click', () => {
    const drawing = state.tool === 'path';
    closeEditForm();
    setTool(drawing ? null : 'path');
    if (!drawing) {
        startPath();
    }
});
$('floor-select').addEventListener('change', () => {
    applyVisibility();
    fitView('3d');
    showFloorDetails();
});
for (const id of ['floor-code', 'floor-name', 'floor-height']) {
    $(id).addEventListener('input', previewFloorChange);
}
$('floor-save').addEventListener('click', () => void saveFloor());
for (const id of ['show-graph', 'show-checkpoints', 'show-annotations', 'show-points', 'show-hidden']) {
    $(id).addEventListener('change', applyVisibility);
}
$('only-hidden').addEventListener('change', () => {
    // Only hidden items shows them, whatever "Show hidden items too" says.
    $('show-hidden').disabled = $('only-hidden').checked;
    if ($('only-hidden').checked) {
        $('show-hidden').checked = true;
    }
    applyVisibility();
});
$('view-raw').addEventListener('click', () => {
    state.raw = !state.raw;
    $('view-raw').classList.toggle('active', state.raw);
    $('view-raw').setAttribute('aria-pressed', String(state.raw));
    $('view-raw').title = state.raw
        ? 'Show the graph, points, QR codes, signs and labels again'
        : 'Show the 3D model alone, without the graph, points, QR codes, signs and labels';
    tieGroup.visible = !state.raw;
    setStatus(state.raw ? 'Raw map: the 3D model alone. Click Raw map again to show everything.' : NAV_HELP);
    applyVisibility();
});
$('label-mode').addEventListener('change', () => {
    state.labelMode = $('label-mode').value;
    buildNodeLabels();
    applyVisibility();
});
$('unlit').addEventListener('change', () => applyUnlit($('unlit').checked));
$('view-3d').addEventListener('click', () => fitView('3d'));
$('view-top').addEventListener('click', () => fitView('top'));
$('view-fit').addEventListener('click', () => fitView(camera.up.z < 0 ? 'top' : '3d'));
$('open-folder').addEventListener('click', () => $('folder-input').click());
$('folder-input').addEventListener('change', () => {
    loadFromFolder($('folder-input').files).catch(fail);
});

window.addEventListener('keydown', (event) => {
    if (event.target.matches('input, select, textarea')) {
        return;
    }
    if (event.key === 'Escape') {
        if (state.tool || state.pending) {
            setTool(null);
            closeEditForm();
        } else {
            select(null);
        }
    }
    if (state.pending) {
        return;
    }
    if ((event.key === 'Delete' || event.key === 'Backspace') && state.selectedId) {
        deleteSelected();
    }
});

// ---------------------------------------------------------------------------
// Points and paths (ISM-114): administrators add a node, shop entrance,
// facility or QR code by clicking, draw walkways corner by corner, and edit,
// move, redraw or merge them. The map service joins them to the graph and
// gives each a unique key.
// ---------------------------------------------------------------------------

const KIND_COLOURS = { node: COLOURS.point, shop_entrance: COLOURS.shop, facility: COLOURS.facility, checkpoint: COLOURS.qr };
const FACILITY_TYPES = { toilet: 'Toilet', prayer_room: 'Prayer room', information: 'Information desk', exit: 'Exit', atm: 'ATM', lift: 'Lift', baby_care: 'Baby care', first_aid: 'First aid', other: 'Other' };
const DEFAULT_HEIGHT = 1.5;
const DEFAULT_QR_HEIGHT = 1.4;
const SNAP_M = 0.5;

async function callEdits(url, method = 'GET', body = null) {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
        credentials: 'same-origin',
        body: body ? JSON.stringify(body) : null,
    });
    const data = response.status === 204 ? {} : await response.json().catch(() => ({}));
    if (response.status === 401 || response.status === 419) {
        throw new Error('Your sign-in has expired. Sign in again on /login, then reopen this map.');
    }
    if (!response.ok) {
        const detail = data.errors ? Object.values(data.errors).flat().join(' ') : data.message;
        throw new Error(detail || `The map service answered HTTP ${response.status}.`);
    }
    return data;
}

async function loadEdits() {
    try {
        const data = await callEdits(service.endPointsUrl);
        state.points = data.data ?? [];
        state.paths = data.paths ?? [];
        state.overlay = data.overlay ?? { edges: [] };
    } catch (error) {
        showEditError(error.message);
    }
    renderEdits();
}

function showEditError(text) {
    const box = $('edit-error');
    box.textContent = text;
    box.hidden = !text;
    if (text) {
        box.closest('.panel-section').open = true;
        message(text);
    }
}

// --- Small form helpers ----------------------------------------------------

function field(labelText, control) {
    const label = document.createElement('label');
    label.append(labelText, control);
    return label;
}

function textInput(attributes) {
    return Object.assign(document.createElement('input'), { type: 'text', ...attributes });
}

function numberInput(value, attributes = {}) {
    return Object.assign(document.createElement('input'), { type: 'number', value: String(value), step: '0.05', ...attributes });
}

function checkbox(text, checked = false) {
    const box = Object.assign(document.createElement('input'), { type: 'checkbox', checked });
    const label = document.createElement('label');
    label.className = 'check';
    label.append(box, ` ${text}`);
    return [label, box];
}

function button(text, onClick, className = '') {
    const element = Object.assign(document.createElement('button'), { type: 'button', textContent: text, className });
    element.addEventListener('click', onClick);
    return element;
}

/**
 * Where the edit form opens: under the list row whose Details or Edit was
 * clicked ({ list: id of the list, key }), or, when null, at the top of the
 * Map points and edits section (a click on the map).
 */
let formAnchor = null;

/** Open a form from a list row, so it shows under that row. */
function openFromRow(list, key, open) {
    closeEditForm();
    formAnchor = { list, key };
    open();
}

/** Keep the edit form in its one place, the Inspector's Selected section (lists may be redrawn around it). */
function homeEditForm() {
    const box = $('edit-form');
    if (box.previousElementSibling !== $('edit-error')) {
        $('edit-error').after(box);
    }
}

/**
 * The form a click opened: the details and actions stay in the Inspector and the
 * row it was opened from, if listed now, is outlined. With scroll the Inspector
 * shows it: a form opened from a row or for a new item opens the Inspector; one
 * opened by a click on the map does not open a closed Inspector (its button gets a dot).
 */
function placeEditForm(scroll = false) {
    const box = $('edit-form');
    homeEditForm();
    document.querySelectorAll('#points li.open, #paths li.open, #graph-edits li.open, #hidden-items li.open, #qr-codes li.open, #closures li.open, #shops li.open, #facilities li.open').forEach((li) => li.classList.remove('open'));
    const row = formAnchor && !box.hidden ? [...$(formAnchor.list).children].find((li) => li.dataset.key === formAnchor.key) : null;
    row?.classList.add('open');
    if (scroll && !box.hidden) {
        revealSelection();
    }
}

/**
 * Show the Inspector's Selected section. The details of something clicked on the
 * map show only if the Inspector is open already; a new item to fill in always shows.
 */
function revealSelection() {
    const details = !state.pending || state.pending.inspector;
    window.ismPanels?.reveal('inspector', { section: $('selection-section'), soft: clickOnMap && details });
}

function closeEditForm() {
    formAnchor = null;
    $('edit-form').replaceChildren();
    $('edit-form').hidden = true;
    placeEditForm();
    state.pending = null;
    if (['move-edit', 'path', 'graph-move', 'graph-connect', 'graph-pick'].includes(state.tool)) {
        setTool(null);
    }
    clearPreview();
    scheduleDeclutter();
}

function showForm(title, fields, actions) {
    const box = $('edit-form');
    box.closest('.panel-section').open = true;
    const heading = Object.assign(document.createElement('div'), { className: 'muted', id: 'edit-heading', textContent: title });
    const row = document.createElement('div');
    row.className = 'row';
    row.append(...actions);
    box.replaceChildren(heading, ...fields, row);
    box.hidden = false;
    placeEditForm(true);
}

function setHeading(text) {
    const heading = $('edit-heading');
    if (heading) {
        heading.textContent = text;
    }
}

function where(pending) {
    const facing = pending.kind === 'checkpoint' ? `, facing ${Math.round(pending.yaw)}°` : '';
    return `floor ${pending.floorCode} · x ${pending.x.toFixed(2)} · y ${pending.y.toFixed(2)}${facing}`;
}

// --- Points: add or edit a node, shop entrance or facility ---------------

function startPoint(surface) {
    const position = A.threeToMall(surface.point);
    setTool(null);
    openPointForm(null, { kind: 'node', floorCode: surface.floorCode, x: position.x, y: position.y });
}

function startQr(surface) {
    if (A.mountForNormal(surface.normal) !== 'wall') {
        showEditError('Click a wall or pillar face: a QR code hangs on a wall. Visitors stand 0.8 m in front of it.');
        return;
    }
    const position = A.threeToMall(surface.point);
    setTool(null);
    openPointForm(null, { kind: 'checkpoint', floorCode: surface.floorCode, x: position.x, y: position.y, yaw: A.roundYaw(A.threeDirectionToYaw(surface.normal)) });
}

/**
 * The form for a new point (point = null) or for editing one. QR codes have
 * their own fields; other points can switch between node, shop entrance and
 * facility. "Move" lets the next click choose a new place.
 */
function openPointForm(point, place) {
    showEditError('');
    const isQr = (point?.kind ?? place.kind) === 'checkpoint';
    state.pending = {
        edit: point,
        kind: point?.kind ?? place.kind,
        floorCode: point?.floor_code ?? place.floorCode,
        x: point?.position.x ?? place.x,
        y: point?.position.y ?? place.y,
        yaw: point?.qr?.yaw_deg ?? place?.yaw ?? 0,
        height: point?.height_m ?? (isQr ? DEFAULT_QR_HEIGHT : DEFAULT_HEIGHT),
    };
    showPendingPin();

    const name = textInput({ maxLength: 120, value: point?.name ?? '' });
    const height = pointHeightField(state.pending.height, isQr, value => {
        state.pending.height = value;
        setMarkerHeight(state.pending.previewStem, state.pending.previewHead, value);
        requestRender();
    });
    const fields = [];
    let collect;

    if (isQr) {
        const code = textInput({ maxLength: 60, placeholder: 'G-C10', value: point?.checkpoint_code ?? '' });
        const facing = numberInput(Math.round(state.pending.yaw), { step: '1', min: '0', max: '359' });
        facing.addEventListener('input', () => {
            state.pending.yaw = Number(facing.value) || 0;
            setHeading(heading());
        });
        name.placeholder = 'e.g. Pillar by the lift, south face';
        fields.push(field('QR code', code), field('Where (label)', name), height, field('Facing (degrees: 0 east, 90 north, 180 west, 270 south)', facing));
        collect = () => ({ kind: 'checkpoint', checkpoint_code: code.value.trim(), qr_yaw: Number(facing.value) || 0 });
        state.pending.facingInput = facing;
    } else {
        const kind = document.createElement('select');
        kind.innerHTML = '<option value="node">Node (a place to go)</option><option value="shop_entrance">Shop entrance</option><option value="facility">Facility</option>';
        kind.value = state.pending.kind;
        const shop = shopSelector(point?.shop_id ?? '', point?.unit_code ?? null);
        const [primaryLabel, primary] = checkbox('Main door', point?.is_primary ?? false);
        primaryLabel.title = 'A shop may have several main doors: a route goes to whichever of its doors is nearest.';
        const [alsoSignLabel, alsoSign] = checkbox('Also create a shop sign', false);
        alsoSignLabel.title = 'Creates an independently editable shop sign above this doorway inheriting the selected shop.';
        const signAtDoorNote = Object.assign(document.createElement('p'), { className: 'muted' });
        const signLiftInput = numberInput(2.4, { step: '0.1', min: '0.5', max: '5' });
        const signLiftField = field('Sign height above door (m)', signLiftInput);
        const type = document.createElement('select');
        type.innerHTML = Object.entries(FACILITY_TYPES).map(([value, label]) => `<option value="${value}">${label}</option>`).join('');
        type.value = point?.facility_type ?? 'toilet';
        const unitField = field('Shop', shop.element);
        const typeField = field('Facility type', type);
        const sync = () => {
            state.pending.kind = kind.value;
            const isEntrance = kind.value === 'shop_entrance';
            unitField.hidden = !isEntrance;
            primaryLabel.hidden = !isEntrance;
            alsoSignLabel.hidden = !isEntrance;
            signLiftField.hidden = !isEntrance || !alsoSign.checked;
            const signsHere = A.signsAtDoor(state.annotations, { x: state.pending.x, y: state.pending.y, floor_code: state.pending.floorCode });
            signAtDoorNote.textContent = signsHere.length === 0 ? ''
                : `A shop sign already hangs at this door: ${signsHere.map((sign) => `“${sign.text}”`).join(', ')}. Ticking the box adds another.`;
            signAtDoorNote.hidden = !isEntrance || signsHere.length === 0;
            typeField.hidden = kind.value !== 'facility';
            state.pending.previewSignLift = (isEntrance && alsoSign.checked) ? (Number(signLiftInput.value) || 2.4) : null;
            showPendingPin();
            name.placeholder = { node: 'e.g. Kiosk by the entrance', shop_entrance: 'e.g. Gadget Hub side door', facility: 'e.g. Washroom near the lift' }[kind.value];
        };
        kind.addEventListener('change', sync);
        alsoSign.addEventListener('change', sync);
        signLiftInput.addEventListener('input', sync);
        state.pending.afterMove = sync;
        sync();
        fields.push(field('What is it', kind), field('Name', name), unitField, primaryLabel, alsoSignLabel, signAtDoorNote, signLiftField, typeField, height);
        collect = () => {
            const body = { kind: kind.value };
            if (kind.value === 'shop_entrance') {
                Object.assign(body, { shop_id: shop.value(), is_primary: primary.checked });
                if (alsoSign.checked) {
                    body._alsoCreateSign = { lift_m: Number(signLiftInput.value) };
                }
            }
            if (kind.value === 'facility') {
                body.facility_type = type.value;
            }
            return body;
        };
    }

    const heading = () => `${point ? `Edit ${point.kind_label.toLowerCase()} ${point.key}` : isQr ? 'New QR code' : 'New point'} · ${where(state.pending)}`;
    const save = button(point ? 'Save changes' : isQr ? 'Save QR code' : 'Save point', async () => {
        save.disabled = true;
        try {
            const collected = collect();
            const alsoSignOpts = collected._alsoCreateSign ?? null;
            delete collected._alsoCreateSign;
            const body = { ...collected, name: name.value.trim(), floor_code: state.pending.floorCode, x: state.pending.x, y: state.pending.y, height: state.pending.height };
            const saved = (await callEdits(point ? point.update_url : service.endPointsUrl, point ? 'PATCH' : 'POST', body)).data;
            const savedFloor = state.pending.floorCode;
            const savedX = state.pending.x;
            const savedY = state.pending.y;
            closeEditForm();
            await afterSave(saved, Boolean(point));

            // Optional companion shop sign above the doorway, for a new or an edited door (independently editable from the route endpoint)
            if (alsoSignOpts && body.kind === 'shop_entrance') {
                const linkedShop = body.shop_id ? state.shops.find((s) => s.shop_id === body.shop_id) : null;
                const annotation = A.doorShopSign({ x: savedX, y: savedY, z: floorLevel(savedFloor) }, {
                    shop: linkedShop,
                    name: body.name,
                    unitCode: saved?.unit_code ?? null,
                    liftM: alsoSignOpts.lift_m,
                    floorCode: savedFloor,
                    existing: state.annotations,
                });
                retie(annotation);
                state.annotations.push(annotation);
                rebuildObject(annotation);
                renderList();
                changed();
            }
        } catch (error) {
            showEditError(error.message);
            save.disabled = false;
        }
    }, 'primary');
    const move = button(isQr ? 'Move (click a wall)' : 'Move (click the floor)', () => {
        setTool('move-edit');
    });
    const actions = [save, move];
    if (point) actions.push(deletePointButton(point));
    showForm(heading(), fields, [...actions, button('Cancel', closeEditForm)]);
    state.pending.heading = heading;
    (point ? name : isQr ? fields[0].querySelector('input') : name).focus();
}

/** "Move": the next click gives the point (or QR code) a new place. */
function moveEdited(surface) {
    const pending = state.pending;
    if (!pending) {
        return;
    }
    if (pending.kind === 'checkpoint') {
        if (A.mountForNormal(surface.normal) !== 'wall') {
            showEditError('Click a wall or pillar face for the QR code.');
            return;
        }
        pending.yaw = A.roundYaw(A.threeDirectionToYaw(surface.normal));
        if (pending.facingInput) {
            pending.facingInput.value = String(Math.round(pending.yaw));
        }
    }
    const position = A.threeToMall(surface.point);
    Object.assign(pending, { floorCode: surface.floorCode, x: position.x, y: position.y });
    showEditError('');
    setTool(null);
    showPendingPin();
    pending.afterMove?.();
    setHeading(pending.heading());
}

function showPendingPin() {
    const pending = state.pending;
    clearPreview();
    const pin = new THREE.Group();
    pin.position.copy(v3({ x: pending.x, y: pending.y, z: floorLevel(pending.floorCode) }));
    const colour = KIND_COLOURS[pending.kind] ?? KIND_COLOURS.node;
    pending.previewStem = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.05, 1, 12), new THREE.MeshBasicMaterial({ color: colour }));
    pending.previewHead = haloDot(new THREE.Vector3(), colour, 0.2, 5);
    setMarkerHeight(pending.previewStem, pending.previewHead, pending.height);
    pin.add(pending.previewStem, pending.previewHead);
    if (pending.previewSignLift) {
        const signBoard = new THREE.Mesh(
            new THREE.BoxGeometry(1.4, 0.42, 0.06),
            new THREE.MeshBasicMaterial({ color: 0x10b981, transparent: true, opacity: 0.78 })
        );
        signBoard.position.set(0, pending.previewSignLift, 0);
        pin.add(signBoard);
    }
    scene.add(pin);
    state.previewObjects.push(pin);
    requestRender();
}

// --- Paths: draw, redraw, edit and merge ----------------------------------

/** Start drawing a new path, or redraw an existing one from its corners. */
function startPath(path = null) {
    const floorCode = path?.floor_code ?? null;
    state.pending = {
        path: true,
        edit: path,
        floorCode,
        corners: path ? path.points.map(([x, y]) => ({ x, y, z: floorLevel(floorCode), snapped: false })) : [],
    };
    showEditError('');
    setTool('path');
    const name = textInput({ maxLength: 120, placeholder: '(optional)', value: path?.name ?? '' });
    const [stepFreeLabel, stepFree] = checkbox('Step-free', path ? path.step_free : true);
    const [oneWayLabel, oneWay] = checkbox('One way (first corner to last)', path ? path.one_way : false);
    const counter = Object.assign(document.createElement('div'), { id: 'path-counter', className: 'muted' });
    const finish = button(path ? 'Save corners' : 'Finish path', async () => {
        if (state.pending.corners.length < 2) {
            showEditError('Click at least two corners on the floor.');
            return;
        }
        finish.disabled = true;
        try {
            const body = {
                floor_code: state.pending.floorCode,
                points: state.pending.corners.map((corner) => [corner.x, corner.y]),
                step_free: stepFree.checked,
                one_way: oneWay.checked,
                name: name.value.trim() || null,
            };
            const saved = (await callEdits(path ? path.update_url : service.pathsUrl, path ? 'PATCH' : 'POST', body)).data;
            closeEditForm();
            message(`Path ${saved.key} ${path ? 'saved' : 'added'}: ${saved.length_m} m with ${saved.corners} corners${saved.joined ? '' : ' (not joined to the rest of the map yet)'}.`);
            await loadEdits();
        } catch (error) {
            showEditError(error.message);
            finish.disabled = false;
        }
    }, 'primary');
    const undo = button('Undo last corner', () => {
        state.pending.corners.pop();
        if (!state.pending.corners.length) {
            state.pending.floorCode = null;
        }
        drawPathPreview();
    });
    const title = path
        ? `Redraw path ${path.key}: click more corners, Undo to remove the last one, then Save corners.`
        : 'New path: click the floor at each corner. A corner within 0.5 m of a node, a path end or a walkway joins it.';
    showForm(title, [counter, field('Name', name), stepFreeLabel, oneWayLabel], [finish, undo, button('Cancel', closeEditForm)]);
    drawPathPreview();
}

/**
 * The nearest node within 0.5 m on the floor, if any: of the graph as it is
 * now (moved and added nodes, path corners and points included), or of the
 * package when the map service sent no graph.
 */
function snapTarget(floorCode, x, y) {
    const nodes = state.graph
        ? state.graph.nodes
        : (state.pkg?.nodes ?? []).map((node) => ({ code: node.node_code, floor: node.floor_code, x: node.x_m, y: node.y_m, label: null }));
    return G.snapToNode(nodes, floorCode, x, y, SNAP_M, state.pending?.edit?.key ?? null);
}

function addPathCorner(surface) {
    const pending = state.pending;
    if (pending.floorCode && surface.floorCode !== pending.floorCode) {
        showEditError(`A path stays on one floor (floor ${pending.floorCode}). Finish it, then draw another.`);
        return;
    }
    showEditError('');
    pending.floorCode = surface.floorCode;
    const corner = A.threeToMall(surface.point);
    const target = snapTarget(surface.floorCode, corner.x, corner.y);
    const last = pending.corners.at(-1);
    if (last && G.sameCorner(last, target ?? corner)) {
        // A double-click (or a second tap on the same spot) adds one corner, not two.
        return;
    }
    pending.corners.push({
        x: target ? target.x : corner.x,
        y: target ? target.y : corner.y,
        z: floorLevel(surface.floorCode),
        snapped: Boolean(target),
        joins: target?.what ?? null,
    });
    drawPathPreview();
}

function drawPathPreview() {
    clearPreview();
    const corners = state.pending?.corners ?? [];
    let length = 0;
    const segments = [];
    corners.forEach((corner, index) => {
        const dot = haloDot(v3({ ...corner, z: corner.z + 0.05 }), corner.snapped ? COLOURS.selected : COLOURS.walk, corner.snapped ? 0.16 : 0.11, 5);
        scene.add(dot);
        state.previewObjects.push(dot);
        if (index > 0) {
            length += Math.hypot(corner.x - corners[index - 1].x, corner.y - corners[index - 1].y);
            segments.push(v3({ ...corners[index - 1], z: corners[index - 1].z + 0.05 }), v3({ ...corner, z: corner.z + 0.05 }));
        }
    });
    if (segments.length) {
        const line = casedLines(segments, COLOURS.walk, { width: 3, casing: 5 });
        scene.add(line);
        state.previewObjects.push(line);
    }
    requestRender();
    const counter = $('path-counter');
    if (counter) {
        const last = corners[corners.length - 1];
        counter.textContent = corners.length
            ? `${corners.length} corner${corners.length > 1 ? 's' : ''} · ${length.toFixed(1)} m on floor ${state.pending.floorCode}${last?.joins ? ` · last corner joins ${last.joins}` : ''}`
            : 'Click the floor at the first corner.';
    }
}

/** Edit a path's name and flags, redraw its corners, or merge another path into it. */
function openPathForm(path) {
    closeEditForm();
    showEditError('');
    state.pending = { pathEdit: path };
    const name = textInput({ maxLength: 120, placeholder: '(optional)', value: path.name ?? '' });
    const [stepFreeLabel, stepFree] = checkbox('Step-free', path.step_free);
    const [oneWayLabel, oneWay] = checkbox('One way (first corner to last)', path.one_way);
    const meets = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1]) <= SNAP_M;
    const partners = state.paths.filter((other) => other.key !== path.key && other.floor_code === path.floor_code
        && path.ends.some((end) => other.ends.some((otherEnd) => meets(end, otherEnd))));
    const mergeWith = document.createElement('select');
    mergeWith.innerHTML = partners.length
        ? partners.map((other) => `<option value="${other.key}">${other.key}${other.name ? ` · ${other.name}` : ''} (${other.length_m} m)</option>`).join('')
        : '<option value="">No other path meets this one at an end</option>';
    mergeWith.disabled = !partners.length;

    const save = button('Save changes', async () => {
        save.disabled = true;
        try {
            await callEdits(path.update_url, 'PATCH', { name: name.value.trim() || null, step_free: stepFree.checked, one_way: oneWay.checked });
            closeEditForm();
            message(`Path ${path.key} saved.`);
            await loadEdits();
        } catch (error) {
            showEditError(error.message);
            save.disabled = false;
        }
    }, 'primary');
    const merge = button('Merge', async () => {
        if (!mergeWith.value) {
            return;
        }
        merge.disabled = true;
        try {
            const merged = (await callEdits(path.merge_url, 'POST', { with: mergeWith.value })).data;
            closeEditForm();
            message(`Path ${mergeWith.value} merged into ${merged.key}: ${merged.length_m} m with ${merged.corners} corners.`);
            await loadEdits();
        } catch (error) {
            showEditError(error.message);
            merge.disabled = false;
        }
    });
    merge.disabled = !partners.length;
    showForm(`Edit path ${path.key} · floor ${path.floor_code} · ${path.corners} corners · ${path.length_m} m`, [
        field('Name', name), stepFreeLabel, oneWayLabel,
        field('Merge with a path that meets this one at an end', mergeWith),
    ], [save, button('Redraw corners', () => startPath(path)), merge, button('Cancel', closeEditForm)]);
}

// --- Shared ---------------------------------------------------------------

function clearPreview() {
    for (const object of state.previewObjects) {
        scene.remove(object);
        disposeObject(object);
    }
    state.previewObjects = [];
    requestRender();
}

async function afterSave(saved, edited) {
    if (!edited) {
        showNewKey(saved);
    }
    message(`${saved.kind_label} “${saved.name}” ${edited ? 'saved' : `added with key ${saved.key}`}.${saved.link_m === null && !saved.connected ? ' It is not joined to a walkway yet: draw a path to it with ＋ Path.' : ''}`);
    await reloadAll();
}

function showNewKey(point) {
    const parts = [
        Object.assign(document.createElement('span'), { className: 'muted', textContent: `${point.kind_label} “${point.name}” added. Key:` }),
        Object.assign(document.createElement('span'), { className: 'key', textContent: point.key }),
        Object.assign(document.createElement('span'), { className: 'muted', textContent: `Route to it with ${point.place}` }),
    ];
    if (point.link_m === null && !point.connected) {
        parts.push(Object.assign(document.createElement('span'), { className: 'warn', textContent: 'Not joined to a walkway yet: draw a path to it.' }));
    }
    if (point.qr_url) {
        parts.push(Object.assign(document.createElement('span'), { className: 'muted', textContent: `QR address: ${point.qr_url}` }));
    }
    $('point-new').replaceChildren(...parts);
    $('point-new').hidden = false;
}

/**
 * The walkways points and paths added, the points' pins and the QR codes
 * added in this editor, each in its floor's layer; the markers are kept for
 * picking by a click.
 */
function buildEditObjects() {
    for (const entry of state.floors.values()) {
        disposeChildren(entry.overlay);
        disposeChildren(entry.pointMarks);
        disposeChildren(entry.qrMarks);
    }
    state.markers = [];
    const layer = (floorCode, name) => state.floors.get(floorCode)?.[name] ?? null;

    // Walkways that points and paths added: paths solid, a point's link dashed, closed ones red.
    const overlay = new Map();
    for (const edge of state.overlay?.edges ?? []) {
        const colour = edge.closed ? COLOURS.closed : edge.kind === 'path' ? COLOURS.walk : COLOURS.point;
        const dashed = edge.kind !== 'path';
        const key = `${edge.floor_code}|${colour}|${dashed}`;
        if (!overlay.has(key)) {
            overlay.set(key, { floor: edge.floor_code, colour, dashed, points: [] });
        }
        overlay.get(key).points.push(v3({ ...edge.from, z: edge.from.z + 0.06 }), v3({ ...edge.to, z: edge.to.z + 0.06 }));
    }
    for (const batch of overlay.values()) {
        layer(batch.floor, 'overlay')?.add(casedLines(batch.points, batch.colour, { dashed: batch.dashed, width: 2, casing: 4 }));
    }

    for (const point of state.points) {
        const colour = point.problem ? COLOURS.muted : KIND_COLOURS[point.kind] ?? KIND_COLOURS.node;
        if (point.kind === 'checkpoint' && point.qr) {
            const qr = new THREE.Group();
            qr.add(...qrMarker(0.18, colour));
            const tag = makeTag(point.checkpoint_code, `${point.name} · ${point.key}`, colour, 0.03, 35);
            tag.position.set(0, 0.2, 0);
            qr.add(tag);
            qr.position.copy(v3({ x: point.qr.x_m, y: point.qr.y_m, z: point.qr.z_m }));
            qr.rotation.y = A.yawToRotationY(point.qr.yaw_deg);
            qr.userData.pointKey = point.key;
            layer(point.floor_code, 'qrMarks')?.add(qr);
            state.markers.push({ point, qr: true, floor: point.floor_code, x: point.qr.x_m, y: point.qr.y_m, z: point.qr.z_m });
            continue;
        }
        const height = point.height_m ?? DEFAULT_HEIGHT;
        const group = new THREE.Group();
        // A thin light beam from the floor to a glowing head.
        const pin = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.05, 1, 12), new THREE.MeshBasicMaterial({ color: colour, transparent: true, opacity: 0.75, fog: false }));
        const head = haloDot(new THREE.Vector3(), colour, 0.16, 5);
        setMarkerHeight(pin, head, height);
        const base = new THREE.Mesh(new THREE.RingGeometry(0.16, 0.24, 24), new THREE.MeshBasicMaterial({ color: colour, transparent: true, opacity: 0.6, side: THREE.DoubleSide, depthWrite: false, fog: false }));
        base.rotation.x = -Math.PI / 2;
        base.position.y = 0.03;
        const tag = makeTag(point.name, `${point.kind_label} · ${point.key}`, colour, 0.03, 40);
        tag.userData.pointKey = point.key;
        tag.position.set(0, height + 0.25, 0);
        group.add(base, pin, head, tag);
        group.userData.pointKey = point.key;
        group.position.copy(v3(point.position));
        layer(point.floor_code, 'pointMarks')?.add(group);
        state.markers.push({ point, qr: false, floor: point.floor_code, x: point.position.x, y: point.position.y, z: point.position.z + height });
    }
    applyVisibility();
}

function listItem(keyText, metaText, metaClass, actions, onClick) {
    const li = document.createElement('li');
    li.dataset.key = keyText;
    const key = Object.assign(document.createElement('span'), { className: 'key', textContent: keyText });
    const box = Object.assign(document.createElement('span'), { className: 'actions' });
    box.append(...actions);
    const meta = Object.assign(document.createElement('span'), { className: metaClass, textContent: metaText });
    li.append(key, box, meta);
    li.addEventListener('click', onClick);
    return li;
}

function pointTypeLabel(point) {
    return point.kind === 'node' ? 'point' : point.kind === 'checkpoint' ? 'QR code' : point.kind_label.toLowerCase();
}

function deletePointButton(point) {
    return removeButton(`Delete ${point.name} (${point.key})? Links that use its key stop working.`, point.update_url, `${point.kind_label} ${point.key} deleted.`, `Delete ${pointTypeLabel(point)}`);
}

function removeButton(question, url, done, label = 'Delete') {
    return button(label, async (event) => {
        event.stopPropagation();
        if (!window.confirm(question)) {
            return;
        }
        const control = event.currentTarget;
        control.disabled = true;
        try {
            await callEdits(url, 'DELETE');
            closeEditForm();
            message(done);
            await reloadAll();
        } catch (error) {
            control.disabled = false;
            showEditError(error.message);
        }
    }, 'danger');
}

/** Text the search box looks in, per kind of list item. */
const editSearchText = {
    mapPoint: (entry) => entry.node
        ? [entry.node.code, entry.node.label, entry.node.what, `floor ${entry.node.floor}`, ...(entry.node.places ?? [])].filter(Boolean).join(' ')
        : editSearchText.point(entry.point),
    point: (point) => [point.key, point.kind_label, point.name, `floor ${point.floor_code}`, point.unit_code, point.shop_name, point.assignment, point.facility_type, point.checkpoint_code].filter(Boolean).join(' '),
    path: (path) => [path.key, path.name ?? 'Path', `floor ${path.floor_code}`].join(' '),
    graph: (edit) => [edit.key, edit.description, edit.node_code, edit.from_code, edit.to_code].filter(Boolean).join(' '),
};

/**
 * Every point on the map: the points added in the editor, then the nodes of
 * the navigation graph that are not an added point (imported from the scan or
 * corners of drawn paths), each with when an administrator last edited it.
 */
function mapPoints() {
    const added = state.points.map((point) => ({ point, edited_at: point.edited_at, created_at: point.created_at }));
    const nodes = (state.graph?.nodes ?? []).filter((node) => !node.point_key)
        .map((node) => ({ node, edited_at: node.edited_at }));
    return [...added, ...nodes];
}

/** The items of one list that the All / Recently edited / Previously edited buttons and the search box let through. */
function filteredEdits(items, kind) {
    return E.filterEdits(items, { ...state.editFilter, text: editSearchText[kind] });
}

/** The message of a list with nothing to show: none at all, or none matching the filter. */
function emptyEditItem(total, noneText) {
    const text = total ? E.noMatchText(state.editFilter.category, state.editFilter.query) : noneText;
    return Object.assign(document.createElement('li'), { className: 'muted', textContent: text });
}

function setupEditFilter() {
    const buttons = E.CATEGORIES.map(({ value, label, title }) => {
        const control = button(label, () => {
            state.editFilter.category = value;
            for (const other of buttons) {
                other.classList.toggle('active', other === control);
                other.setAttribute('aria-pressed', String(other === control));
            }
            renderEditLists();
        });
        control.classList.toggle('active', value === state.editFilter.category);
        control.setAttribute('aria-pressed', String(value === state.editFilter.category));
        control.title = title;
        return control;
    });
    $('edit-category').replaceChildren(...buttons);
    $('edit-search').addEventListener('input', (event) => {
        state.editFilter.query = event.target.value;
        renderEditLists();
    });
}

/** Redraw the three lists only (the filter or search changed), and the hidden catalogue. */
function renderEditLists() {
    renderPointAndPathLists();
    renderGraphEdits();
    renderHiddenList();
}

function renderEdits() {
    renderPointAndPathLists();
    buildEditObjects();
    if (state.pkg) {
        showStats();
    }
}

/** A row for a point added in the editor. */
function addedPointItem(point) {
    const copy = button('Copy', (event) => {
        event.stopPropagation();
        navigator.clipboard?.writeText(point.key).then(() => { copy.textContent = 'Copied'; });
    });
    const edit = button('Edit', (event) => {
        event.stopPropagation();
        openFromRow('points', point.key, () => openPointForm(point, null));
        focusOn(point);
    });
    const detail = { shop_entrance: ` · ${point.assignment ?? L.entranceAssignment({ unitCode: point.unit_code })}${point.is_primary ? ', main door' : ''}`, facility: ` · ${point.facility_type}`, checkpoint: ` · ${point.checkpoint_code}` }[point.kind] ?? '';
    const status = point.problem ? ` · not applied: ${point.problem}` : point.connected ? '' : ' · not connected: draw a path to it';
    return listItem(
        point.key,
        `${point.kind_label}${detail} · ${point.name} · floor ${point.floor_code} · ${Number(point.height_m).toFixed(2)} m high${status}`,
        point.problem || !point.connected ? 'warn' : 'muted',
        [edit, copy, deletePointButton(point)],
        () => focusOn(point),
    );
}

/** A row for a node of the navigation graph that is not an added point. */
function mapNodeItem(node) {
    const show = () => {
        focusOn({ position: { x: node.x, y: node.y, z: node.z } });
        openFromRow('points', node.code, () => openNodeForm(node));
    };
    const place = node.places?.[0] ?? `node:${node.code}`;
    const copy = button('Copy', (event) => {
        event.stopPropagation();
        navigator.clipboard?.writeText(place).then(() => { copy.textContent = 'Copied'; });
    });
    copy.title = `Copy ${place}`;
    const details = button('Details', (event) => {
        event.stopPropagation();
        show();
    });
    const origin = node.added ? 'corner of a drawn path' : 'from the scan';
    return listItem(
        node.code,
        `${node.what} · ${node.label ?? 'no name'} · floor ${node.floor} · ${origin}`,
        'muted',
        [details, copy],
        show,
    );
}

function renderPointAndPathLists() {
    homeEditForm();
    const everyPoint = mapPoints();
    const points = filteredEdits(everyPoint, 'mapPoint');
    const paths = filteredEdits(state.paths, 'path');
    $('points-count').textContent = E.countLabel(points.length, everyPoint.length);
    $('paths-count').textContent = E.countLabel(paths.length, state.paths.length);

    const pointItems = points.map(({ point, node }) => node ? mapNodeItem(node) : addedPointItem(point));
    if (!pointItems.length) {
        pointItems.push(emptyEditItem(everyPoint.length, 'None yet. Use “＋ Point” or “＋ QR code”.'));
    }
    $('points').replaceChildren(...pointItems);

    const pathItems = paths.map((path) => listItem(
        path.key,
        `${path.name ?? 'Path'} · floor ${path.floor_code} · ${path.corners} corners · ${path.length_m} m${path.step_free ? '' : ' · not step-free'}${path.one_way ? ' · one way' : ''}${path.problem ? ` · ${path.problem}` : path.joined ? '' : ' · not joined to the map'}`,
        path.problem || !path.joined ? 'warn' : 'muted',
        [
            button('Edit', (event) => {
                event.stopPropagation();
                openFromRow('paths', path.key, () => openPathForm(path));
            }),
            removeButton(`Delete path ${path.key}?`, path.update_url, `Path ${path.key} deleted.`),
        ],
        () => focusOn({ position: { x: path.points[0][0], y: path.points[0][1], z: floorLevel(path.floor_code) } }),
    ));
    if (!pathItems.length) {
        pathItems.push(emptyEditItem(state.paths.length, 'None yet. Use “＋ Path”.'));
    }
    $('paths').replaceChildren(...pathItems);
    placeEditForm();
    if (service) {
        renderShops();
        renderFacilities();
    }
}

// ---------------------------------------------------------------------------
// The navigation graph itself (ISM-114): drawn as it is now on the server;
// with "✎ Graph" an administrator clicks a node or a walkway and moves,
// connects, removes or changes it. Every change can be undone.
// ---------------------------------------------------------------------------

const GRAPH_COLOURS = { walk: COLOURS.walk, stairs: COLOURS.stairs, closed: COLOURS.muted, connector: COLOURS.lift, selected: COLOURS.selected };
const GRAPH_NODE_COLOURS = { junction: COLOURS.walk, checkpoint: COLOURS.qr, entrance: COLOURS.shop, connector: COLOURS.lift, facility: COLOURS.facility, endpoint: COLOURS.point };

async function loadGraph() {
    try {
        state.graph = await callEdits(service.graphUrl);
        if (state.graph.timezone) {
            state.timezone = state.graph.timezone;
        }
    } catch (error) {
        showEditError(error.message);
        return;
    }
    state.graphNodes = new Map(state.graph.nodes.map((node) => [node.code, node]));
    state.pointNodes = new Map(state.graph.nodes.filter((node) => node.point_key).map((node) => [node.point_key, node]));
    refreshHiddenNodes();
    renderGraph();
    renderEditLists();
    if (selected()) {
        renderEditor();
    }
}

/**
 * The graph as the map service sends it: walkways blue, not step-free
 * amber, closed grey, lifts and stairs violet; one-way and closed walkways
 * dashed, one-way ones with an arrow; nodes as dots on white halos.
 */
function renderGraph() {
    for (const entry of state.floors.values()) {
        disposeChildren(entry.graph);
        disposeChildren(entry.nodeDots);
    }
    state.nodeDots.clear();
    const point = (node, lift = 0.04) => v3({ x: node.x, y: node.y, z: node.z + lift });
    const batches = new Map();
    for (const edge of state.graph.edges) {
        const a = state.graphNodes.get(edge.from);
        const b = state.graphNodes.get(edge.to);
        const entry = a && b ? state.floors.get(a.floor) : null;
        if (!entry) {
            continue;
        }
        const colour = edge.closed ? GRAPH_COLOURS.closed : edge.connector ? GRAPH_COLOURS.connector : edge.step_free ? GRAPH_COLOURS.walk : GRAPH_COLOURS.stairs;
        const dashed = edge.direction !== 'both' || edge.closed || edge.connector;
        const key = `${a.floor}|${colour}|${dashed}`;
        if (!batches.has(key)) {
            batches.set(key, { entry, colour, dashed, points: [] });
        }
        batches.get(key).points.push(point(a), point(b));
        if (edge.direction !== 'both' && !edge.connector) {
            const [from, to] = edge.direction === 'forward' ? [a, b] : [b, a];
            const middle = v3({ x: (from.x + to.x) / 2, y: (from.y + to.y) / 2, z: from.z + 0.06 });
            const arrow = new THREE.ArrowHelper(v3({ x: to.x - from.x, y: to.y - from.y, z: 0 }).normalize(), middle, 0.5, colour, 0.3, 0.18);
            arrow.traverse((part) => {
                if (part.material) {
                    Object.assign(part.material, { depthTest: false, fog: false });
                }
            });
            arrow.renderOrder = 3;
            entry.graph.add(arrow);
        }
    }
    for (const batch of batches.values()) {
        batch.entry.graph.add(casedLines(batch.points, batch.colour, { dashed: batch.dashed, opacity: batch.colour === GRAPH_COLOURS.closed ? 0.7 : 1 }));
    }
    for (const node of state.graph.nodes) {
        const entry = state.floors.get(node.floor);
        if (!entry || node.type === 'endpoint') {
            continue;
        }
        const dot = haloDot(point(node, 0.05), GRAPH_NODE_COLOURS[node.type] ?? GRAPH_NODE_COLOURS.junction, node.type === 'junction' ? 0.08 : 0.12);
        entry.nodeDots.add(dot);
        state.nodeDots.set(node.code, dot);
    }
    buildNodeLabels();
    showStats();
    applyVisibility();
}

/**
 * Labels over the graph's nodes: their names (an administrator's, or what
 * stands on them), with "Names and codes" also the codes. A point's own node
 * is labelled by its marker instead.
 */
function buildNodeLabels() {
    for (const entry of state.floors.values()) {
        disposeChildren(entry.labels);
    }
    for (const node of state.graph?.nodes ?? []) {
        const entry = state.floors.get(node.floor);
        const text = entry && !node.point_key ? G.nodeLabel(node, state.labelMode) : null;
        if (!text) {
            continue;
        }
        const priority = node.name ? 60 : node.label ? 30 : 10;
        const tag = makeTag(text.title, text.subtitle, GRAPH_NODE_COLOURS[node.type] ?? GRAPH_NODE_COLOURS.junction, node.type === 'junction' && !node.label ? 0.024 : 0.028, priority);
        tag.userData.nodeCode = node.code;
        tag.position.copy(v3({ x: node.x, y: node.y, z: node.z + 0.3 }));
        entry.labels.add(tag);
    }
    scheduleDeclutter();
}

function renderGraphEdits() {
    homeEditForm();
    const allEdits = state.graph?.edits ?? [];
    const edits = filteredEdits(allEdits, 'graph');
    $('graph-count').textContent = E.countLabel(edits.length, allEdits.length);
    const items = edits.map((edit) => listItem(
        edit.key,
        `${edit.description}${edit.problem ? ` · not applied: ${edit.problem}` : ''}`,
        edit.problem ? 'warn' : 'muted',
        [
            button('Edit', (event) => {
                event.stopPropagation();
                openFromRow('graph-edits', edit.key, () => openGraphEditForm(edit));
            }),
            button('Undo', async (event) => {
                event.stopPropagation();
                try {
                    await callEdits(edit.undo_url, 'DELETE');
                    closeEditForm();
                    message(`Undone: ${edit.description}.`);
                    await reloadAll();
                } catch (error) {
                    showEditError(error.message);
                }
            }),
        ],
        () => showGraphEdit(edit, true),
    ));
    if (!items.length) {
        items.push(emptyEditItem(allEdits.length, 'No changes. Use “✎ Graph” and click a node or a walkway.'));
    }
    $('graph-edits').replaceChildren(...items);
    placeEditForm();
}

async function reloadAll() {
    await loadEdits();
    await loadGraph();
    await loadMapLists();
}

// ---------------------------------------------------------------------------
// Hidden items, QR codes and closures (ISM-195): what visitors do not see now
// (in Map points and edits), the map's QR codes, and closing or reopening a
// walkway, lift or escalator for a while.
// ---------------------------------------------------------------------------

/** Work out again which nodes visitors do not see now; true when that changed. */
function refreshHiddenNodes(moment = new Date()) {
    const hidden = new Set((state.graph?.nodes ?? []).filter((node) => H.isHidden(node.visibility, moment, state.timezone)).map((node) => node.code));
    const changed = hidden.size !== state.hiddenNodes.size || [...hidden].some((code) => !state.hiddenNodes.has(code));
    state.hiddenNodes = hidden;
    return changed;
}

let hiddenListQueued = false;

/**
 * Redraw the hidden catalogue once after the signs changed (a slider sends
 * many changes at once). A timer, not an animation frame, so the list also
 * follows in a tab that draws no frames.
 */
function scheduleHiddenList() {
    if (!service || hiddenListQueued) {
        return;
    }
    hiddenListQueued = true;
    setTimeout(() => {
        hiddenListQueued = false;
        renderHiddenList();
    }, 0);
}

/** A muted line in a list that has nothing to show. */
function emptyItem(text) {
    return Object.assign(document.createElement('li'), { className: 'muted', textContent: text });
}

/**
 * Run a list redraw without losing an edit form opened from one of its
 * rows: the form goes home first and back under its row afterwards.
 */
function redrawList(listId, draw) {
    const holdsForm = formAnchor?.list === listId || $(listId).contains($('edit-form'));
    if (holdsForm) {
        homeEditForm();
    }
    draw();
    if (holdsForm) {
        placeEditForm();
    }
}

/** The signs, advertisements, shop doors, facilities and points visitors do not see now, narrowed by the search box. */
function renderHiddenList() {
    if (!service) {
        return;
    }
    const items = H.hiddenCatalogue({ annotations: state.annotations, nodes: state.graph?.nodes ?? [], moment: new Date(), timeZone: state.timezone });
    const shown = H.filterCatalogue(items, state.hiddenQuery);
    $('hidden-count').textContent = E.countLabel(shown.length, items.length);
    redrawList('hidden-items', () => {
        const rows = shown.map((item) => {
            const actions = [];
            if (item.reason === 'hidden') {
                const show = button('Show', (event) => {
                    event.stopPropagation();
                    showToVisitors(item, show);
                });
                show.title = 'Show it to visitors again (its opening hours still count)';
                actions.push(show);
            }
            actions.push(button('Details', (event) => {
                event.stopPropagation();
                openHiddenItem(item);
            }));
            const li = listItem(item.label, H.describe(item), 'muted', actions, () => openHiddenItem(item));
            li.dataset.key = item.id;
            return li;
        });
        if (!rows.length) {
            const words = state.hiddenQuery.trim();
            rows.push(emptyItem(items.length ? `Nothing hidden matches “${words}”.` : 'Nothing is hidden from visitors now.'));
        }
        $('hidden-items').replaceChildren(...rows);
    });
}

/** Go to a hidden item and open it: a sign in Selected, a node in its form under the row. */
function openHiddenItem(item) {
    if (item.type === 'annotation') {
        const annotation = state.annotations.find((a) => a.id === item.id);
        if (annotation) {
            select(annotation.id);
            focusOn(annotation);
        }
        return;
    }
    const node = state.graphNodes.get(item.id);
    if (node) {
        focusOn({ position: { x: node.x, y: node.y, z: node.z } });
        openFromRow('hidden-items', node.code, () => openNodeForm(node));
    }
}

/** Take away an administrator's hide; opening hours, if any, still decide. */
async function showToVisitors(item, control) {
    if (item.type === 'annotation') {
        const annotation = state.annotations.find((a) => a.id === item.id);
        if (annotation) {
            annotation.hidden = false;
            touch(annotation);
            message(`“${annotation.text}”: ${S.summary(signVisibility(annotation))}.`);
        }
        return;
    }
    const node = state.graphNodes.get(item.id);
    if (!node?.visibility) {
        return;
    }
    control.disabled = true;
    try {
        const saved = (await callEdits(service.nodeSettingsUrl, 'POST', { node_code: node.code, hidden: false, when_closed: node.visibility.when_closed, schedule: node.visibility.schedule })).data;
        message(`${nodeTitle(node.code)}: ${S.summary(saved)}.`);
        await reloadAll();
    } catch (error) {
        control.disabled = false;
        showEditError(error.message);
    }
}

/** Show or clear the problem line of the QR codes or Closures section. */
function showListError(id, text) {
    $(id).textContent = text;
    $(id).hidden = !text;
}

/** The map's QR codes and walkways, read again after every change. */
async function loadMapLists() {
    if (!service) {
        return;
    }
    await Promise.all([loadCodes(), loadWalkways(), loadShops(), loadFacilities(), loadDisplays()]);
}

/** The Smart Mall app ads and signs listed on the map (ISM-198): the Mall ads and signs list. */
async function loadDisplays() {
    if (!service) {
        return;
    }
    try {
        state.displays = (await callEdits(service.displaysUrl)).data ?? [];
        showListError('display-error', '');
    } catch (error) {
        state.displays = [];
        showListError('display-error', error.message);
    }
    renderDisplays();
}

function renderDisplays() {
    if (!service) {
        return;
    }
    const mode = state.displayFilter || 'all';
    const shown = L.filterDisplays(state.displays, state.displayQuery).filter((display) => {
        if (mode === 'map_only') return false;
        if (mode === 'shop_sign') return display.kind === 'shop_sign';
        if (mode === 'shop_ad') return display.kind === 'advertisement' && Boolean(display.shop_id);
        if (mode === 'mall_ad') return display.kind === 'advertisement' && !display.shop_id;
        return true;
    });
    const mapOnlyAll = state.annotations.filter((annotation) => !annotation.display_id);
    const mapOnlyShown = mode === 'mall' ? [] : L.mapOnlyDisplays(state.annotations, state.displayQuery).filter((annotation) => {
        if (mode === 'shop_sign') return annotation.kind === 'shop_sign';
        if (mode === 'shop_ad') return annotation.kind === 'advertisement' && Boolean(annotation.shop_id || annotation.shop_name);
        if (mode === 'mall_ad') return annotation.kind === 'advertisement' && !annotation.shop_id && !annotation.shop_name;
        return true;
    });
    const unplaced = state.displays.filter(L.displayNeedsLook).length;
    const countParts = [];
    if (state.displays.length) {
        countParts.push(`${unplaced} to place of ${state.displays.length}`);
    }
    if (mapOnlyAll.length) {
        countParts.push(`${mapOnlyAll.length} on map only`);
    }
    $('displays-count').textContent = countParts.length ? `(${countParts.join(' · ')})` : '';
    const rows = shown.map((display) => {
        const hours = display.schedule ? S.describe(display.schedule) : '';
        const placing = state.tool === 'display' && state.placingDisplay?.display_id === display.display_id;
        const actionBtn = button(
            placing ? 'Cancel' : (display.placement === 'placed' ? 'Select' : 'Place'),
            (event) => {
                event.stopPropagation();
                goToDisplay(display);
            },
            placing ? 'active' : '',
        );
        const li = listItem(display.text, placing ? 'click a wall or the floor to place it (Esc to cancel)' : L.describeDisplay(display, hours), L.displayNeedsLook(display) ? 'warn' : 'muted', [actionBtn], () => goToDisplay(display));
        li.dataset.key = display.display_id;
        li.classList.toggle('selected', placing || (display.annotation_id !== null && display.annotation_id === state.selectedId));
        return li;
    });
    for (const annotation of mapOnlyShown) {
        const openAd = () => {
            setTool(null);
            select(annotation.id);
            focusOn(annotation);
        };
        const selectBtn = button('Edit', (event) => {
            event.stopPropagation();
            openAd();
        });
        const li = listItem(
            annotation.text || (annotation.kind === 'shop_sign' ? 'Shop sign' : 'Advertisement'),
            L.describeMapOnlyDisplay(annotation),
            'warn',
            [selectBtn],
            openAd,
        );
        li.dataset.key = `map-only:${annotation.id}`;
        li.classList.toggle('selected', annotation.id === state.selectedId);
        rows.push(li);
    }
    if (!rows.length) {
        const words = state.displayQuery.trim();
        const total = state.displays.length + mapOnlyAll.length;
        rows.push(emptyItem(total ? (words ? `No ad or sign matches “${words}”.` : 'No ads or signs in this category.') : 'No ads or signs listed on this map. The Smart Mall app lists its mall\'s ads and signs on the maps the mall edits.'));
    }
    $('displays').replaceChildren(...rows);
}

/** Select a placed display's annotation; choose one that is not placed for the next click. */
function goToDisplay(display) {
    const annotation = state.annotations.find((item) => item.display_id === display.display_id);
    if (annotation) {
        setTool(null);
        select(annotation.id);
        focusOn(annotation);
        return;
    }
    if (state.tool === 'display' && state.placingDisplay?.display_id === display.display_id) {
        setTool(null);
        return;
    }
    if (!state.permissions.displays && !state.permissions.annotations) {
        return;
    }
    state.placingDisplay = display;
    setTool('display');
    renderDisplays();
}

/** Show a display as placed by $annotation (or not placed) before the save answers. */
function markDisplayPlaced(displayId, annotation) {
    const display = state.displays.find((item) => item.display_id === displayId);
    if (display) {
        Object.assign(display, annotation
            ? { placement: 'placed', annotation_id: annotation.id, floor_code: annotation.floor_code ?? null }
            : { placement: 'not_placed', annotation_id: null, floor_code: null });
    }
    renderDisplays();
}

/** The Smart Mall app facilities listed on the map (ISM-94): the Mall facilities list and each node's Facility field. */
async function loadFacilities() {
    try {
        state.facilities = (await callEdits(service.facilitiesUrl)).data ?? [];
        showListError('facility-error', '');
    } catch (error) {
        state.facilities = [];
        showListError('facility-error', error.message);
    }
    renderFacilities();
}

function renderFacilities() {
    const mode = state.facilityFilter || 'all';
    const shown = mode === 'map_only' ? [] : L.filterFacilities(state.facilities, state.facilityQuery).filter((facility) => {
        if (mode === 'placed') return facility.placement === 'placed';
        if (mode === 'unplaced') return facility.placement !== 'placed';
        return true;
    });
    const mapOnlyAll = state.points.filter((point) => point.kind === 'facility');
    const mapOnlyShown = (mode === 'mall' || mode === 'unplaced') ? [] : L.mapOnlyFacilities(state.points, state.facilityQuery);
    const unplaced = state.facilities.filter(L.facilityNeedsLook).length;
    const countParts = [];
    if (state.facilities.length) {
        countParts.push(`${unplaced} to place of ${state.facilities.length}`);
    }
    if (mapOnlyAll.length) {
        countParts.push(`${mapOnlyAll.length} on map only`);
    }
    $('facilities-count').textContent = countParts.length ? `(${countParts.join(' · ')})` : '';
    redrawList('facilities', () => {
        const rows = shown.map((facility) => {
            const actions = facility.placement === 'placed'
                ? [button('Details', (event) => {
                    event.stopPropagation();
                    goToFacility(facility);
                })]
                : [];
            const li = listItem(facility.name, L.describeFacility(facility), L.facilityNeedsLook(facility) ? 'warn' : 'muted', actions, () => goToFacility(facility));
            li.dataset.key = facility.facility_id;
            return li;
        });
        for (const point of mapOnlyShown) {
            const openPoint = () => {
                focusOn(point);
                const node = state.pointNodes.get(point.key);
                if (node) {
                    openFromRow('facilities', `map-only:${point.key}`, () => openNodeForm(node));
                } else {
                    openFromRow('facilities', `map-only:${point.key}`, () => openPointForm(point, null));
                }
            };
            const detailsBtn = button('Details', (event) => {
                event.stopPropagation();
                openPoint();
            });
            const li = listItem(
                point.name,
                L.describeMapOnlyFacility(point),
                'warn',
                [detailsBtn],
                openPoint,
            );
            li.dataset.key = `map-only:${point.key}`;
            rows.push(li);
        }
        if (!rows.length) {
            const words = state.facilityQuery.trim();
            const total = state.facilities.length + mapOnlyAll.length;
            rows.push(emptyItem(total ? (words ? `No facility matches “${words}”.` : 'No facilities in this category.') : 'No facilities listed on this map. The Smart Mall app lists its mall\'s facilities on the maps the mall edits.'));
        }
        $('facilities').replaceChildren(...rows);
    });
}

function renderShops() {
    if (!service || !$('shops')) {
        return;
    }
    const mode = state.shopFilter || 'all';
    const shown = mode === 'map_only' ? [] : L.filterMallShops(state.shops, state.shopQuery).filter((shop) => {
        const placed = (shop.entrances ?? []).length > 0;
        if (mode === 'placed') return placed;
        if (mode === 'unplaced') return !placed;
        return true;
    });
    const mapOnlyAll = L.mapOnlyShopEntrances(state.points, state.graphNodes, '');
    const mapOnlyShown = (mode === 'mall' || mode === 'unplaced') ? [] : L.mapOnlyShopEntrances(state.points, state.graphNodes, state.shopQuery);
    const unplaced = state.shops.filter(L.mallShopNeedsLook).length;
    const countParts = [];
    if (state.shops.length) {
        countParts.push(`${unplaced} to place of ${state.shops.length}`);
    }
    if (mapOnlyAll.length) {
        countParts.push(`${mapOnlyAll.length} on map only`);
    }
    $('shops-count').textContent = countParts.length ? `(${countParts.join(' · ')})` : '';
    redrawList('shops', () => {
        const rows = shown.map((shop) => {
            const firstDoor = (shop.entrances ?? [])[0] ?? null;
            const openShop = () => {
                const node = firstDoor ? state.graphNodes.get(firstDoor.node_code) : null;
                if (!node) {
                    message(`${shop.name}: not assigned to an entrance yet. Click a shop entrance node on the map and choose it under Shop.`);
                    return;
                }
                focusOn({ position: { x: node.x, y: node.y, z: node.z } });
                openFromRow('shops', shop.shop_id, () => openNodeForm(node));
            };
            const actions = firstDoor
                ? [button('Details', (event) => {
                    event.stopPropagation();
                    openShop();
                })]
                : [];
            const li = listItem(shop.name, L.describeMallShop(shop), L.mallShopNeedsLook(shop) ? 'warn' : 'muted', actions, openShop);
            li.dataset.key = shop.shop_id;
            return li;
        });
        for (const point of mapOnlyShown) {
            const openEntrance = () => {
                focusOn(point);
                const node = state.pointNodes.get(point.key);
                if (node) {
                    openFromRow('shops', `map-only:${point.key}`, () => openNodeForm(node));
                } else {
                    openFromRow('shops', `map-only:${point.key}`, () => openPointForm(point, null));
                }
            };
            const detailsBtn = button('Details', (event) => {
                event.stopPropagation();
                openEntrance();
            });
            const li = listItem(point.name || point.unit_code || point.key, L.describeMapOnlyShopEntrance(point), 'warn', [detailsBtn], openEntrance);
            li.dataset.key = `map-only:${point.key}`;
            rows.push(li);
        }
        if (!rows.length) {
            const words = state.shopQuery.trim();
            const total = state.shops.length + mapOnlyAll.length;
            rows.push(emptyItem(total ? (words ? `No shop matches “${words}”.` : 'No shops in this category.') : 'No shops synced on this map yet. Click “Push shops & facilities to map” in Smart Mall.'));
        }
        $('shops').replaceChildren(...rows);
    });
}

/** Go to a placed facility's node and open its form; say how to place one that is not. */
function goToFacility(facility) {
    const node = facility.placement === 'placed' ? state.graphNodes.get(facility.node_code) : null;
    if (!node) {
        message(`${facility.name}: ${L.facilityPlacement(facility)}. Open a node on floor ${facility.floor_code} and choose it under Facility.`);
        return;
    }
    focusOn({ position: { x: node.x, y: node.y, z: node.z } });
    openFromRow('facilities', facility.facility_id, () => openNodeForm(node));
}

/**
 * A node's Facility field (ISM-94): None or a Smart Mall app facility of the
 * node's floor. Saving links it here (moving it from another node) or
 * unlinks the one that was here. The node and its walkways do not change.
 */
function facilityField(node) {
    const here = state.facilities.find((facility) => facility.node_code === node.code) ?? null;
    const select = document.createElement('select');
    select.setAttribute('aria-label', 'Facility');
    select.replaceChildren(...L.facilityChoices(state.facilities, node.floor, node.code).map((choice) => new Option(choice.label, choice.value)));
    select.value = here?.facility_id ?? '';
    const save = button('Save facility', async () => {
        save.disabled = true;
        try {
            const chosen = select.value;
            if (chosen) {
                await callEdits(service.facilityNodeUrl(chosen), 'PUT', { node_code: node.code });
            } else if (here) {
                await callEdits(service.facilityNodeUrl(here.facility_id), 'DELETE');
            }
            const name = state.facilities.find((facility) => facility.facility_id === (chosen || here?.facility_id))?.name;
            message(chosen ? `${node.code}: ${name} placed here. Its walkways did not change.` : `${node.code}: ${name ?? 'no facility'} unlinked. The node and its walkways stay.`);
            await reloadAll();
            const fresh = state.graphNodes.get(node.code);
            if (fresh) {
                openNodeForm(fresh);
            }
        } catch (error) {
            showEditError(error.message);
            save.disabled = false;
        }
    }, 'primary');
    const box = document.createElement('div');
    box.className = 'shop-selector';
    const row = document.createElement('div');
    row.className = 'row';
    row.append(save);
    box.append(select, row);
    if (state.facilities.length <= 0) {
        box.append(textBlock('muted', 'No facilities listed on this map. The Smart Mall app lists them.'));
    }
    return field('Facility', box);
}

/** The shops attached to the map (ISM-197) and the designated mall's synced directory for shop signs. */
async function loadShops() {
    try {
        const body = await callEdits(service.shopsUrl);
        state.shops = body.data ?? [];
        state.shopDirectory = body.directory ?? [];
        state.shopEditorMallId = body.editor_mall_id ?? null;
        state.shopDirectoryState = 'loaded';
        state.shopDirectoryError = '';
    } catch (error) {
        state.shops = [];
        state.shopDirectoryState = 'error';
        state.shopDirectoryError = error.message;
        showEditError(error.message);
    }
    const current = selected();
    if (current && (current.kind === 'shop_sign' || current.kind === 'advertisement')) {
        renderSignShopPicker(current);
    }
    renderShops();
}

/**
 * The searchable Shop selector of a shop entrance (ISM-197): Unassigned and
 * the shops attached to this map, by name with their codes. A door with a
 * unit code and no shop says so; it is never linked by matching names.
 *
 * @returns {{element: HTMLElement, value: () => string}}
 */
function shopSelector(chosen = '', unitCode = null) {
    const box = document.createElement('div');
    box.className = 'shop-selector';
    const search = Object.assign(document.createElement('input'), { type: 'search', placeholder: 'Search shops by name or code' });
    search.setAttribute('aria-label', 'Search the shops attached to this map');
    const select = document.createElement('select');
    select.setAttribute('aria-label', 'Shop');
    const fill = () => {
        const wanted = select.value || chosen;
        select.replaceChildren(...L.shopChoices(state.shops, search.value, wanted).map((choice) => new Option(choice.label, choice.value)));
        select.value = wanted;
    };
    search.addEventListener('input', fill);
    select.addEventListener('change', () => { chosen = select.value; });
    fill();
    if (state.shops.length) {
        box.append(search);
    }
    box.append(select);
    if (!state.shops.length) {
        box.append(textBlock('muted', 'No shops attached to this map. The Smart Mall app attaches them; until then the entrance stays Unassigned.'));
    }
    if (!chosen && unitCode) {
        box.append(textBlock('muted', `Now: unit ${unitCode} (not linked). Its code stays, so unit:${unitCode} links keep working. Choose its shop to link it.`));
    }
    return { element: box, value: () => select.value };
}

async function loadCodes() {
    try {
        const data = await callEdits(service.qrCodesUrl);
        state.codes = data.codes ?? [];
        $('qr-page').href = data.page_url;
        showListError('qr-error', '');
    } catch (error) {
        showListError('qr-error', error.message);
    }
    renderCodes();
}

function renderCodes() {
    const shown = L.filterCodes(state.codes, state.qrQuery);
    $('qr-count').textContent = E.countLabel(shown.length, state.codes.length);
    redrawList('qr-codes', () => {
        const rows = shown.map((code) => {
            const page = Object.assign(document.createElement('a'), { className: 'small', href: code.page_url, target: '_blank', rel: 'noopener', textContent: 'Page' });
            page.title = `The page of ${code.checkpoint_code}: check, print, download, rename, colour (opens a new tab)`;
            page.addEventListener('click', (event) => event.stopPropagation());
            const details = button('Details', (event) => {
                event.stopPropagation();
                goToCode(code);
            });
            const li = listItem(code.checkpoint_code, L.describeCode(code), L.codeNeedsLook(code) ? 'warn' : 'muted', [details, page], () => goToCode(code));
            li.dataset.key = code.node_code;
            return li;
        });
        if (!rows.length) {
            const words = state.qrQuery.trim();
            rows.push(emptyItem(state.codes.length ? `No QR code matches “${words}”.` : 'No QR codes in this map yet. Use “＋ QR code”.'));
        }
        $('qr-codes').replaceChildren(...rows);
    });
}

/** Go to a QR code and open the form of the node visitors stand on. */
function goToCode(code) {
    focusOn({ position: code.position });
    const node = state.graphNodes.get(code.node_code);
    if (node) {
        openFromRow('qr-codes', node.code, () => openNodeForm(node));
    }
}

async function loadWalkways() {
    try {
        const data = await callEdits(service.closuresUrl);
        state.walkways = data.walkways ?? [];
        $('closures-page').href = data.page_url;
        showListError('closure-error', '');
    } catch (error) {
        showListError('closure-error', error.message);
    }
    renderWalkways();
}

function setupClosureFilter() {
    const buttons = L.CLOSURE_FILTERS.map(({ value, label }) => {
        const control = button(label, () => {
            state.closureFilter.show = value;
            for (const other of buttons) {
                other.classList.toggle('active', other === control);
                other.setAttribute('aria-pressed', String(other === control));
            }
            renderWalkways();
        });
        control.classList.toggle('active', value === state.closureFilter.show);
        control.setAttribute('aria-pressed', String(value === state.closureFilter.show));
        return control;
    });
    $('closure-filter').replaceChildren(...buttons);
}

/** Both ends of a walkway are the same pair of nodes, in either order. */
function samePair(a, b) {
    return (a.from === b.from && a.to === b.to) || (a.from === b.to && a.to === b.from);
}

/** The walkway of the Closures list for a walkway of the graph, or one made from the graph's. */
function walkwayOf(edge) {
    return state.walkways.find((walkway) => samePair(walkway, edge)) ?? {
        from: edge.from,
        to: edge.to,
        from_label: state.graphNodes.get(edge.from)?.label ?? null,
        to_label: state.graphNodes.get(edge.to)?.label ?? null,
        closed: edge.closed,
    };
}

function renderWalkways() {
    const shown = L.filterWalkways(state.walkways, state.closureFilter);
    const closed = state.walkways.filter((walkway) => walkway.closed).length;
    $('closures-count').textContent = state.walkways.length ? `(${closed} closed of ${state.walkways.length})` : '';
    redrawList('closures', () => {
        const rows = shown.map((walkway) => {
            const li = listItem(L.walkwayName(walkway), L.describeWalkway(walkway), walkway.closed ? 'warn' : 'muted', [closureButton(walkway)], () => goToWalkway(walkway));
            li.dataset.key = `${walkway.from}|${walkway.to}`;
            return li;
        });
        if (!rows.length) {
            const words = state.closureFilter.query.trim();
            rows.push(emptyItem(!state.walkways.length ? 'No walkways yet. Use “＋ Path”.' : words ? `No walkway matches “${words}”.` : 'No walkway is closed.'));
        }
        $('closures').replaceChildren(...rows);
    });
}

/** Close… for an open walkway, Reopen for a closed one. */
function closureButton(walkway) {
    const control = walkway.closed
        ? button('Reopen', (event) => {
            event.stopPropagation();
            setWalkway(walkway, 'open', control);
        })
        : button('Close…', (event) => {
            event.stopPropagation();
            setWalkway(walkway, 'closed', control);
        }, 'danger');
    control.title = walkway.closed ? 'Open it again: routes may use it at once' : 'Close it for a while: routes go around it at once';
    return control;
}

/** Go to a walkway and open its form under its row. */
function goToWalkway(walkway) {
    const edge = state.graph?.edges.find((candidate) => samePair(candidate, walkway));
    const a = state.graphNodes.get(walkway.from);
    const b = state.graphNodes.get(walkway.to);
    if (!a || !b) {
        return;
    }
    focusOn({ position: { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, z: (a.z + b.z) / 2 } });
    if (edge) {
        openFromRow('closures', `${walkway.from}|${walkway.to}`, () => openEdgeForm(edge, state.graphNodes.get(edge.from), state.graphNodes.get(edge.to)));
    } else {
        highlight([highlightEdge(a, b)]);
    }
}

/**
 * Close a walkway (both directions, with an optional reason) or reopen it.
 * Routes follow at once; the graph, the lists and an open walkway form are
 * read again.
 */
async function setWalkway(walkway, status, control) {
    let reason = null;
    if (status === 'closed') {
        reason = window.prompt(`Close ${L.walkwayName(walkway)}? Routes go around it at once.\n\nReason (optional), for example “Cleaning until 15:00”:`, '');
        if (reason === null) {
            return;
        }
    }
    const formOpen = state.pending?.graphEdge && samePair(state.pending.graphEdge, walkway);
    control.disabled = true;
    try {
        const result = await callEdits(service.closuresUrl, 'POST', { from: walkway.from, to: walkway.to, status, reason: reason?.trim().slice(0, 200) || null, both_ways: true });
        showListError('closure-error', '');
        message(result.message);
        await reloadAll();
        const fresh = formOpen ? state.graph?.edges.find((edge) => samePair(edge, walkway)) : null;
        if (fresh) {
            openEdgeForm(fresh, state.graphNodes.get(fresh.from), state.graphNodes.get(fresh.to));
        }
    } catch (error) {
        control.disabled = false;
        showListError('closure-error', error.message);
        showEditError(error.message);
    }
}

/**
 * Opening hours start and end while the editor is open: once a minute, redraw
 * the signs and nodes whose state for visitors changed, and the lists.
 */
function checkHoursEveryMinute() {
    setInterval(() => {
        let changed = false;
        for (const annotation of state.annotations) {
            const object = state.objects.get(annotation.id);
            if (object && object.userData.seenState !== signVisibility(annotation).state) {
                rebuildObject(annotation);
                changed = true;
            }
        }
        if (refreshHiddenNodes()) {
            changed = true;
            applyVisibility();
        }
        if (changed) {
            renderList();
        }
    }, 60000);
}

function highlight(objects) {
    clearPreview();
    for (const object of objects) {
        object.userData.highlight = true;
        object.visible = !state.raw;
        scene.add(object);
        state.previewObjects.push(object);
    }
    requestRender();
}

function highlightNode(node) {
    return haloDot(v3({ x: node.x, y: node.y, z: node.z + 0.08 }), GRAPH_COLOURS.selected, 0.19, 5);
}

function highlightEdge(a, b) {
    return casedLines([v3({ x: a.x, y: a.y, z: a.z + 0.1 }), v3({ x: b.x, y: b.y, z: b.z + 0.1 })], GRAPH_COLOURS.selected, { width: 4, casing: 6 });
}

async function sendGraphChange(body, done) {
    try {
        const response = await callEdits(service.graphUrl, 'POST', body);
        const saved = response?.data;
        if (saved?.problem) {
            showEditError(saved.problem);
            await reloadAll();
            return;
        }
        closeEditForm();
        message(done);
        await reloadAll();
    } catch (error) {
        showEditError(error.message);
    }
}

function graphClick(picked) {
    if (!picked) {
        showEditError('Nothing there: click on a node (a dot), a walkway (a line) or a point.');
        return;
    }
    showEditError('');
    inspect(picked);
}

/** "Name (code)" of a node, or its code alone. */
function nodeTitle(code) {
    const node = state.graphNodes.get(code);
    return node?.label ? `${node.label} (${code})` : code;
}

function textBlock(className, text) {
    return Object.assign(document.createElement('div'), { className, textContent: text });
}

/**
 * The details of a node and what can be done with it: its name (to change
 * here), what stands on it, where it is, its walkways (click one to go to the
 * node at its other end), the places apps route to it with, and moving,
 * connecting or removing it.
 */
function openNodeForm(node) {
    if (formAnchor?.key !== node.code) {
        formAnchor = null;
    }
    showEditError('');
    state.pending = { graphNode: node, kind: node.type, inspector: true };
    highlight([highlightNode(node)]);
    const isPoint = Boolean(node.point_key);
    const fields = [
        textBlock('node-name', node.label ?? 'No name yet'),
        textBlock('muted', `${node.code} · ${NODE_TYPE_NAMES[node.type] ?? node.type} · floor ${node.floor}`),
        field('What it is', textBlock('', node.what ?? NODE_TYPE_NAMES[node.type] ?? node.type)),
        field('Where', textBlock('', `x ${node.x.toFixed(2)} · y ${node.y.toFixed(2)} · z ${node.z.toFixed(2)} m · ${node.added ? 'added in this editor' : 'from the map package'}`)),
    ];

    const inherited = !isPoint && !node.name ? (node.label ?? '') : '';
    if (state.permissions.graph) {
        const name = textInput({ maxLength: 120, value: isPoint ? (node.label ?? '') : (node.name ?? node.label ?? ''), placeholder: 'e.g. Atrium centre' });
        const saveName = async (value) => {
            if (inherited && value === inherited) {
                message(`“${inherited}” is already its name (from what stands on it). Type another name to show that instead.`);
                return;
            }
            try {
                const saved = (await callEdits(service.nodeNamesUrl, 'POST', { node_code: node.code, name: value })).data;
                message(saved.label ? `Node ${node.code} is now called “${saved.label}”.` : `Node ${node.code} has no name now.`);
                await reloadAll();
                const fresh = state.graphNodes.get(node.code);
                if (fresh) {
                    openNodeForm(fresh);
                }
            } catch (error) {
                showEditError(error.message);
            }
        };
        const nameRow = document.createElement('div');
        nameRow.className = 'row';
        name.style.flex = '1';
        nameRow.append(name, button(isPoint ? 'Rename point' : 'Save name', () => saveName(name.value.trim()), 'primary'));
        if (!isPoint && node.name) {
            nameRow.append(button('Clear', () => saveName('')));
        }
        name.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                saveName(name.value.trim());
            }
        });
        fields.push(field(isPoint ? 'Point name' : 'Name (shown over the node)', nameRow));
        if (inherited) {
            fields.push(textBlock('muted', `Named after what stands on it. Type another name to show that instead; Clear on a given name goes back to “${inherited}”.`));
        }
    } else if (node.name || node.label) {
        fields.push(field(isPoint ? 'Point name' : 'Name', textBlock('', node.name ?? node.label ?? '')));
    }

    const walkways = G.walkwaysOf(node.code, state.graph?.edges ?? [], state.graphNodes);
    const list = document.createElement('ul');
    list.className = 'walkways';
    for (const walkway of walkways) {
        const item = document.createElement('li');
        item.append(
            button(nodeTitle(walkway.other), () => {
                const other = state.graphNodes.get(walkway.other);
                if (other) {
                    openNodeForm(other);
                    focusOn({ position: { x: other.x, y: other.y, z: other.z } });
                }
            }, 'link'),
            textBlock('muted', G.describeWay(walkway)),
        );
        list.append(item);
    }
    fields.push(field(`Walkways (${walkways.length})`, walkways.length ? list : textBlock('warn', 'None: no route reaches this node.')));

    const tied = annotationsAt(node.code);
    if (tied.length) {
        const signs = document.createElement('ul');
        signs.className = 'walkways';
        for (const annotation of tied) {
            const item = document.createElement('li');
            item.append(
                button(annotation.text, () => {
                    select(annotation.id);
                    focusOn(annotation);
                }, 'link'),
                textBlock('muted', `${A.KINDS[annotation.kind].label} · ${heightAboveFloor(annotation).toFixed(2)} m above the floor · ${Math.hypot(annotation.position.x - node.x, annotation.position.y - node.y).toFixed(1)} m away`),
            );
            signs.append(item);
        }
        fields.push(field(`Signs and advertisements here (${tied.length})`, signs));
    }

    if (node.entrance && service) {
        if (isPoint || !state.permissions.shops) {
            fields.push(field('Shop', textBlock('', `${node.entrance.assignment}${node.entrance.main_door ? ' · main door' : ''}`)));
        } else {
            const shop = shopSelector(node.entrance.shop_id ?? '', node.entrance.unit_code);
            const saveShop = button('Save shop', async () => {
                saveShop.disabled = true;
                try {
                    const saved = (await callEdits(service.entranceShopUrl(node.code), 'PUT', { shop_id: shop.value() || null })).data;
                    message(`${node.code}: ${saved?.assignment ?? 'saved'}. Its place and walkways did not change.`);
                    await reloadAll();
                    const fresh = state.graphNodes.get(node.code);
                    if (fresh) {
                        openNodeForm(fresh);
                    }
                } catch (error) {
                    showEditError(error.message);
                    saveShop.disabled = false;
                }
            }, 'primary');
            const row = document.createElement('div');
            row.className = 'row';
            row.append(saveShop);
            shop.element.append(row);
            fields.push(field('Shop', shop.element));
        }
    }

    if (service && !node.entrance && !isPoint && state.permissions.facilities) {
        fields.push(facilityField(node));
    }

    if (node.visibility && service && state.permissions.graph) {
        let wanted = { hidden: node.visibility.hidden, when_closed: node.visibility.when_closed, schedule: node.visibility.schedule, shop: node.visibility.shop ?? null };
        const save = button('Save visibility', async () => {
            try {
                const saved = (await callEdits(service.nodeSettingsUrl, 'POST', { node_code: node.code, ...wanted })).data;
                message(`${nodeTitle(node.code)}: ${S.summary(saved)}.`);
                await reloadAll();
                const fresh = state.graphNodes.get(node.code);
                if (fresh) {
                    openNodeForm(fresh);
                }
            } catch (error) {
                showEditError(error.message);
            }
        }, 'primary');
        save.disabled = true;
        const controls = visibilityControls(wanted, (value) => {
            wanted = value;
            save.disabled = false;
        }, node.type === 'facility' ? 'facility' : (node.type === 'entrance' ? 'door' : 'place'));
        const row = document.createElement('div');
        row.className = 'row';
        row.append(save);
        controls.append(row);
        fields.push(field('Visitors see it', controls));
    }

    const places = document.createElement('div');
    places.className = 'places';
    for (const place of node.places ?? [`node:${node.code}`]) {
        const chip = button(place, () => {
            navigator.clipboard?.writeText(place).then(() => message(`Copied ${place}.`)).catch(() => message(place));
        }, 'chip');
        chip.title = 'Copy';
        places.append(chip);
    }
    fields.push(field('Apps route here with', places));

    const actions = [];
    if (state.permissions.graph) {
        const [stepFreeLabel, stepFree] = checkbox('New walkway is step-free', true);
        const [oneWayLabel, oneWay] = checkbox('New walkway is one way (from this node)');
        const heldByPoint = node.holds === 'belongs to a point';
        if (node.holds && !isPoint) {
            fields.push(textBlock('warn', heldByPoint
                ? `It ${node.holds}, so it cannot be removed here: edit or delete the point.`
                : `It ${node.holds}. Removing it also removes that (${removalEffect(node)}).`));
        }
        fields.push(stepFreeLabel, oneWayLabel);

        if (isPoint) {
            const point = state.points.find((p) => p.key === node.point_key);
            if (point) {
                actions.push(button(`Edit ${pointTypeLabel(point)}`, () => {
                    closeEditForm();
                    openPointForm(point, null);
                }), deletePointButton(point));
            } else {
                fields.push(textBlock('warn', 'Point details are unavailable. Reopen the map to refresh them.'));
            }
        } else {
            actions.push(button('Move (click the new place)', () => {
                state.pending.graphAction = 'move';
                setTool('graph-move');
            }));
        }
        actions.push(button('Connect to… (click another node)', () => {
            state.pending.graphAction = 'connect';
            state.pending.connectOptions = () => ({ step_free: stepFree.checked, one_way: oneWay.checked });
            setTool('graph-connect');
        }));
        if ((state.pkg?.floors?.length ?? 0) > 1) {
            const connectorDetails = document.createElement('details');
            const connectorSummary = document.createElement('summary');
            connectorSummary.textContent = 'Connect to another floor (stairs / lift)';
            connectorDetails.append(connectorSummary);
            const connectorType = document.createElement('select');
            connectorType.innerHTML = '<option value="stairs">Stairs (not step-free)</option><option value="elevator">Lift / elevator (step-free)</option><option value="escalator">Escalator (one-way, not step-free)</option>';
            const connectorName = textInput({ maxLength: 80, placeholder: 'e.g. Central Stairs' });
            const connectorDirection = document.createElement('select');
            connectorDirection.innerHTML = '<option value="both">Both ways</option><option value="up">Up only</option><option value="down">Down only</option>';
            connectorType.addEventListener('change', () => {
                if (connectorType.value === 'escalator' && connectorDirection.value === 'both') {
                    connectorDirection.value = 'up';
                }
            });
            const otherFloorNodes = [...state.graphNodes.values()]
                .filter((candidate) => candidate.floor !== node.floor)
                .sort((a, b) => a.floor.localeCompare(b.floor, undefined, { numeric: true })
                    || nodeTitle(a.code).localeCompare(nodeTitle(b.code), undefined, { sensitivity: 'base', numeric: true }));
            const connectorPayload = () => ({
                action: 'add_connector',
                connector_type: connectorType.value,
                connector_name: connectorName.value.trim(),
                direction: connectorDirection.value,
            });
            const pickLanding = button('Pick landing on other floor…', () => {
                if (!otherFloorNodes.length) {
                    showEditError(`No nodes exist on any other floor yet. Switch View → Floor to another floor and add a point, QR code, or path there first.`);
                    return;
                }
                showEditError('');
                state.pending.graphAction = 'add_connector';
                state.pending.connectOptions = connectorPayload;
                // Make sure nodes on other floors are actually visible to click in 3D.
                const floorSelect = $('floor-select');
                if (floorSelect && floorSelect.value === node.floor) {
                    const otherFloors = (state.pkg?.floors ?? []).map((f) => f.floor_code).filter((code) => code !== node.floor);
                    floorSelect.value = otherFloors.length === 1 ? otherFloors[0] : '';
                    applyVisibility();
                    fitView('3d');
                    showFloorDetails();
                }
                setTool('graph-connect');
                pickLanding.classList.add('active');
            });
            connectorDetails.append(
                field('Connector kind', connectorType),
                field('Name (optional)', connectorName),
                field('Direction', connectorDirection),
            );
            if (otherFloorNodes.length > 0) {
                const landingSelect = document.createElement('select');
                landingSelect.setAttribute('aria-label', 'Landing node on another floor');
                landingSelect.append(new Option('Choose landing node…', ''));
                for (const candidate of otherFloorNodes) {
                    landingSelect.append(new Option(`Floor ${candidate.floor} · ${nodeTitle(candidate.code)}`, candidate.code));
                }
                const connectDirect = button('Connect floors', () => {
                    const targetCode = landingSelect.value;
                    if (!targetCode) {
                        showEditError('Choose a landing node on another floor, or click “Pick landing on other floor…”.');
                        return;
                    }
                    showEditError('');
                    setTool(null);
                    sendGraphChange(
                        { ...connectorPayload(), from_code: node.code, to_code: targetCode },
                        `Connector ${nodeTitle(node.code)} – ${nodeTitle(targetCode)} added.`,
                    );
                }, 'primary');
                const connectorActions = document.createElement('div');
                connectorActions.className = 'row';
                connectorActions.append(connectDirect, pickLanding);
                connectorDetails.append(field('Landing node (other floor)', landingSelect), connectorActions);
            } else {
                connectorDetails.append(
                    textBlock('muted', 'No nodes exist on another floor yet. Switch View → Floor to another floor and add a point, QR code, or path there first.'),
                    pickLanding,
                );
            }
            fields.push(connectorDetails);
        }
        if (!isPoint) {
            const held = Boolean(node.holds);
            const remove = button(held ? 'Remove anyway…' : 'Remove node', () => {
                const question = held
                    ? `Remove node ${nodeTitle(node.code)}?\n\nIt ${node.holds}. Removing it also removes that: ${removalEffect(node)}.\n\nIts walkways go too. You can take this back with Undo in Graph changes.`
                    : `Remove node ${nodeTitle(node.code)} and its walkways?`;
                if (window.confirm(question)) {
                    sendGraphChange({ action: 'remove_node', node_code: node.code, ...(held ? { force: true } : {}) }, `Node ${node.code} removed.`);
                }
            }, 'danger');
            remove.disabled = heldByPoint;
            actions.push(remove);
        }
    }
    actions.push(button('Close', closeEditForm));
    showForm('Node', fields, actions);
    scheduleDeclutter();
}

/** What else stops working when a node that holds something is removed. */
function removalEffect(node) {
    const places = (node.places ?? []).filter((place) => !place.startsWith('node:'));
    const routes = places.length ? `apps can no longer route to ${places.join(', ')} here` : 'apps can no longer route to it';
    return {
        'is a shop entrance': `the shop door; ${routes}`,
        'is a facility': `the facility; ${routes}`,
        'is where visitors stand at a QR code': `the QR code's standing place; scans of it no longer start a route here`,
        'is a stop of a lift, escalator or stairs': 'this stop of the lift, escalator or stairs; with only one stop left, the whole link between floors goes',
    }[node.holds] ?? routes;
}

function openEdgeForm(edge, a, b) {
    showEditError('');
    state.pending = { graphEdge: edge, inspector: true };
    highlight([highlightEdge(a, b)]);
    const ends = document.createElement('div');
    ends.className = 'row';
    for (const code of [edge.from, edge.to]) {
        ends.append(button(nodeTitle(code), () => {
            const node = state.graphNodes.get(code);
            if (node) {
                openNodeForm(node);
            }
        }, 'link'));
    }
    const walkway = walkwayOf(edge);
    const closedNow = edge.closed ? ` · closed now${walkway.reason ? `: ${walkway.reason}` : ''}` : '';
    const facts = textBlock(edge.closed ? 'warn' : 'muted', `${edge.length_m} m · ${edge.direction === 'both' ? 'both ways' : 'one way'} · ${edge.step_free ? 'step-free' : 'not step-free'}${closedNow}`);
    if (edge.connector) {
        showForm('Lift, escalator or stairs', [
            field('Between', ends),
            facts,
            textBlock('muted', 'Lifts, escalators and stairs come from the map package (Blender). Close one for a while here or in Closures.'),
        ], [closureButton(walkway), button('Close', closeEditForm)]);
        return;
    }
    const [stepFreeLabel, stepFree] = checkbox('Step-free', edge.step_free);
    const direction = document.createElement('select');
    direction.innerHTML = `<option value="both">Both ways</option><option value="forward">One way ${edge.from} → ${edge.to}</option><option value="backward">One way ${edge.to} → ${edge.from}</option>`;
    direction.value = edge.direction;
    const save = button('Save walkway', () => {
        const body = { action: 'edit_edge', from_code: edge.from, to_code: edge.to };
        if (stepFree.checked !== edge.step_free) {
            body.step_free = stepFree.checked;
        }
        if (direction.value !== edge.direction) {
            body.direction = direction.value;
        }
        if (body.step_free === undefined && body.direction === undefined) {
            showEditError('Nothing changed.');
            return;
        }
        sendGraphChange(body, `Walkway ${edge.from} – ${edge.to} changed.`);
    }, 'primary');
    const remove = button('Remove walkway', () => {
        if (window.confirm(`Remove the walkway ${edge.from} – ${edge.to}?`)) {
            sendGraphChange({ action: 'remove_edge', from_code: edge.from, to_code: edge.to }, `Walkway ${edge.from} – ${edge.to} removed.`);
        }
    }, 'danger');
    showForm('Walkway', [field('Between', ends), facts, stepFreeLabel, field('Direction', direction)], [save, closureButton(walkway), remove, button('Close', closeEditForm)]);
}

/**
 * Show where a change to the graph acts: its node, or the walkway between its
 * two nodes (where it was, for a removed one). Returns whether it was found.
 */
function showGraphEdit(edit, focus = false) {
    const nodes = (edit.node_code ? [edit.node_code] : [edit.from_code, edit.to_code]).map((code) => state.graphNodes.get(code));
    if (nodes.some((node) => !node)) {
        clearPreview();
        if (focus) {
            message(edit.action === 'remove_node' ? `Node ${edit.node_code} is removed by this change, so it is not drawn.` : `This change names a node that is not on the map now${edit.problem ? `: ${edit.problem}` : '.'}`);
        }
        return false;
    }
    highlight(nodes.length === 1 ? [highlightNode(nodes[0])] : [highlightEdge(nodes[0], nodes[1]), highlightNode(nodes[0]), highlightNode(nodes[1])]);
    if (focus) {
        const [a, b = a] = nodes;
        focusOn({ position: { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, z: (a.z + b.z) / 2 } });
    }
    return true;
}

/** A node code box with a "Pick" button: the next click on a node fills it. */
function nodeCodeField(labelText, value) {
    const input = textInput({ maxLength: 80, value: value ?? '' });
    input.setAttribute('list', 'graph-node-codes');
    input.style.flex = '1';
    const pick = button('Pick', () => {
        state.pending.pickTarget = input;
        setTool('graph-pick');
    });
    const row = document.createElement('div');
    row.className = 'row';
    row.append(input, pick);
    return [field(labelText, row), input];
}

function fillNodeCodes() {
    let list = $('graph-node-codes');
    if (!list) {
        list = Object.assign(document.createElement('datalist'), { id: 'graph-node-codes' });
        document.body.append(list);
    }
    list.replaceChildren(...(state.graph?.nodes ?? []).map((node) => Object.assign(document.createElement('option'), { value: node.code, label: `${node.label ? `${node.label} · ` : ''}${NODE_TYPE_NAMES[node.type] ?? node.type} · floor ${node.floor}` })));
}

/** Edit a change to the graph: its nodes, its new place, its settings. */
function openGraphEditForm(edit) {
    closeEditForm();
    showEditError('');
    state.pending = { graphEdit: edit };
    fillNodeCodes();
    showGraphEdit(edit);
    const data = edit.data ?? {};
    const fields = [];
    const actions = [];
    let collect;

    if (edit.action === 'move_node' || edit.action === 'remove_node') {
        const [nodeField, node] = nodeCodeField('Node', edit.node_code);
        fields.push(nodeField);
        collect = () => ({ node_code: node.value.trim() });
        if (edit.action === 'move_node') {
            const x = numberInput(data.x ?? 0, { step: '0.01' });
            const y = numberInput(data.y ?? 0, { step: '0.01' });
            fields.push(field('New x (m)', x), field('New y (m)', y));
            state.pending.moveInputs = { node, x, y };
            collect = () => ({ node_code: node.value.trim(), x: Number(x.value), y: Number(y.value) });
            actions.push(button('Pick the new place (click the floor)', () => setTool('graph-move')));
        }
    } else {
        const [fromField, from] = nodeCodeField('From node', edit.from_code);
        const [toField, to] = nodeCodeField('To node', edit.to_code);
        fields.push(fromField, toField);
        const codes = () => ({ from_code: from.value.trim(), to_code: to.value.trim() });
        collect = codes;
        if (edit.action === 'connect') {
            const [stepFreeLabel, stepFree] = checkbox('Step-free', data.step_free ?? true);
            const [oneWayLabel, oneWay] = checkbox('One way (from → to)', data.one_way ?? false);
            fields.push(stepFreeLabel, oneWayLabel);
            collect = () => ({ ...codes(), step_free: stepFree.checked, one_way: oneWay.checked });
        } else if (edit.action === 'add_connector') {
            const connectorType = document.createElement('select');
            connectorType.innerHTML = '<option value="stairs">Stairs (not step-free)</option><option value="elevator">Lift / elevator (step-free)</option><option value="escalator">Escalator (one-way, not step-free)</option>';
            connectorType.value = data.connector_type ?? 'stairs';
            const connectorName = textInput({ maxLength: 80, value: data.connector_name ?? '' });
            const connectorDirection = document.createElement('select');
            connectorDirection.innerHTML = '<option value="both">Both ways</option><option value="up">Up only</option><option value="down">Down only</option>';
            connectorDirection.value = data.direction ?? 'both';
            fields.push(field('Connector kind', connectorType), field('Connector name (optional)', connectorName), field('Direction', connectorDirection));
            collect = () => ({ ...codes(), connector_type: connectorType.value, connector_name: connectorName.value.trim(), direction: connectorDirection.value });
        } else if (edit.action === 'edit_edge') {
            const direction = document.createElement('select');
            direction.innerHTML = '<option value="">(unchanged)</option><option value="both">Both ways</option><option value="forward">One way, from → to</option><option value="backward">One way, to → from</option>';
            direction.value = data.direction ?? '';
            const stepFree = document.createElement('select');
            stepFree.innerHTML = '<option value="">(unchanged)</option><option value="1">Step-free</option><option value="0">Not step-free (stairs)</option>';
            stepFree.value = data.step_free === undefined ? '' : data.step_free ? '1' : '0';
            fields.push(field('Direction', direction), field('Step-free', stepFree));
            collect = () => ({ ...codes(), direction: direction.value || null, step_free: stepFree.value === '' ? null : stepFree.value === '1' });
        }
    }
    if (edit.problem) {
        fields.unshift(Object.assign(document.createElement('div'), { className: 'warn', textContent: `Not applied now: ${edit.problem}` }));
    }

    const save = button('Save change', async () => {
        save.disabled = true;
        try {
            const saved = (await callEdits(edit.update_url, 'PATCH', collect())).data;
            closeEditForm();
            message(`Change ${saved.key} saved: ${saved.description}.`);
            await reloadAll();
        } catch (error) {
            showEditError(error.message);
            save.disabled = false;
        }
    }, 'primary');
    showForm(`Edit change ${edit.key} · ${edit.description}`, fields, [save, ...actions, button('Cancel', closeEditForm)]);
}

/** "Pick": the next click on a node puts its code in the box. */
function graphPick(picked) {
    const input = state.pending?.pickTarget;
    setTool(null);
    if (!input || !picked || picked.kind !== 'node') {
        showEditError('Click on a node (a dot) to pick it.');
        return;
    }
    showEditError('');
    input.value = picked.node.code;
    highlight([highlightNode(picked.node)]);
}

function graphMove(surface) {
    const editing = state.pending?.moveInputs;
    if (editing) {
        setTool(null);
        const node = state.graphNodes.get(editing.node.value.trim());
        if (node && surface.floorCode !== node.floor) {
            showEditError(`Keep node ${node.code} on floor ${node.floor}.`);
            return;
        }
        const at = A.threeToMall(surface.point);
        editing.x.value = at.x.toFixed(2);
        editing.y.value = at.y.toFixed(2);
        showEditError('');
        const marker = highlightNode({ x: at.x, y: at.y, z: node?.z ?? floorLevel(surface.floorCode) });
        highlight(node ? [highlightNode(node), marker, highlightEdge(node, { x: at.x, y: at.y, z: node.z })] : [marker]);
        message(`New place x ${at.x.toFixed(2)}, y ${at.y.toFixed(2)}: click Save change to keep it.`);
        return;
    }
    const node = state.pending?.graphNode;
    setTool(null);
    if (!node) {
        return;
    }
    if (surface.floorCode !== node.floor) {
        showEditError(`Keep node ${node.code} on floor ${node.floor}.`);
        return;
    }
    const at = A.threeToMall(surface.point);
    sendGraphChange({ action: 'move_node', node_code: node.code, x: at.x, y: at.y }, `Node ${node.code} moved.`);
}

function graphConnect(picked) {
    const node = state.pending?.graphNode;
    const options = state.pending?.connectOptions?.() ?? {};
    const action = options.action ?? 'connect';
    if (!node) {
        setTool(null);
        return;
    }
    if (!picked || picked.kind !== 'node') {
        showEditError(action === 'add_connector'
            ? `Click on a landing node (a dot or a point) on another floor (not floor ${node.floor}), or pick it from the Landing node list.`
            : 'Click on another node (a dot or a point) to connect to.');
        return;
    }
    if (picked.node.code === node.code) {
        showEditError('Choose a different node to connect to.');
        return;
    }
    if (action === 'add_connector' && picked.node.floor === node.floor) {
        showEditError(`Choose a landing node on a different floor than ${node.floor} (${picked.node.code} is also on floor ${node.floor}).`);
        return;
    }
    setTool(null);
    showEditError('');
    const verb = action === 'add_connector' ? 'Connector' : 'Walkway';
    sendGraphChange({ action, from_code: node.code, to_code: picked.node.code, ...options }, `${verb} ${nodeTitle(node.code)} – ${nodeTitle(picked.node.code)} added.`);
}

function setStatus(text) {
    $('status').textContent = text;
}

function message(text) {
    $('messages').textContent = text;
}

function showOverlay(text) {
    $('overlay-text').textContent = text;
    $('overlay').style.display = 'flex';
}

function hideOverlay() {
    $('overlay').style.display = 'none';
    requestRender();
}

function fail(error) {
    console.error(error);
    showOverlay(`${error.message}`);
    $('overlay').querySelector('.card').append(Object.assign(document.createElement('p'), {
        className: 'muted',
        textContent: 'Choose the package folder with “Open package folder…” on the left, or open this page with ?package=<folder>/ in the address.',
    }));
}

/**
 * With the map service: the title goes to the main menu (the maps list), and
 * the back arrow to the page before, or the maps list when the editor was
 * opened directly.
 */
let viewerHomeUrl = '/admin/maps';
let backNavigationBound = false;

function setupBackNavigation() {
    $('home-link').href = viewerHomeUrl;
    $('home-link').title = 'Back to the maps list';
    $('back-button').hidden = false;
    if (backNavigationBound) {
        return;
    }
    backNavigationBound = true;
    $('back-button').addEventListener('click', () => {
        let cameFromHere = false;
        try {
            cameFromHere = document.referrer !== '' && new URL(document.referrer).origin === location.origin;
        } catch {
            cameFromHere = false;
        }
        if (cameFromHere && history.length > 1) {
            history.back();
        } else {
            location.href = viewerHomeUrl;
        }
    });
}

function applyViewerPermissions() {
    const scoped = state.viewerMode === 'scoped';
    const p = state.permissions;

    if (scoped) {
        // Standalone Smart Mall viewer: no back button, no header link, and no map-service admin page links.
        $('back-button').hidden = true;
        $('home-link').removeAttribute('href');
        $('home-link').removeAttribute('title');
        for (const id of ['points-page', 'qr-page', 'closures-page']) {
            const link = $(id);
            if (link) {
                link.hidden = true;
            }
        }
    } else if (service) {
        setupBackNavigation();
        for (const id of ['points-page', 'qr-page', 'closures-page']) {
            const link = $(id);
            if (link) {
                link.hidden = false;
            }
        }
    }

    $('add-sign').hidden = !p.annotations;
    $('add-ad').hidden = !p.annotations;
    $('add-point').hidden = !service || !p.graph;
    $('add-qr').hidden = !service || !p.graph;
    $('add-path').hidden = !service || !p.graph;
    $('edit-graph').hidden = !service || !p.graph;
    $('authoring-tools').hidden = !p.annotations && (!service || !p.graph);

    $('edits-section').hidden = !service || (!p.graph && !p.shops && !p.facilities);
    $('qr-section').hidden = !service || !p.graph;
    $('closures-section').hidden = !service || !p.graph;
    $('shops-section').hidden = !service || (!p.shops && !p.graph);
    $('facilities-section').hidden = !service || (!p.facilities && !p.graph);
    $('displays-section').hidden = !service || (!p.displays && !p.annotations);
    const unlinkedBlock = $('visitor-unlinked-block');
    const unlinkedInput = $('hide-unlinked-items');
    if (unlinkedBlock && unlinkedInput) {
        const canToggleVisitor = Boolean(service) && (state.viewerMode === 'admin' || Object.values(p).some(Boolean));
        unlinkedBlock.hidden = !service;
        unlinkedInput.disabled = !canToggleVisitor;
    }
    renderSectionCatalogue();

    const canEditAnyAnnotations = p.annotations || p.displays;
    $('save').hidden = scoped && !canEditAnyAnnotations;
    $('load').hidden = scoped && !p.annotations;

    if (scoped) {
        const labels = [];
        if (p.annotations) labels.push('signs & ads');
        if (p.displays) labels.push('mall displays');
        if (p.shops) labels.push('shop entrances');
        if (p.facilities) labels.push('facilities');
        if (p.graph) labels.push('graph, points & closures');
        $('save-note').textContent = labels.length
            ? `Edit access for this API key: ${labels.join(', ')}. Every allowed change saves automatically.`
            : 'Read-only access for this API key.';
    }
}

/** The section shortcuts of both panels follow the sections shown now (sidebar.js draws them). */
function renderSectionCatalogue() {
    window.ismPanels?.renderCatalogues();
}

function setupFilterGroup(containerId, filters, getValue, setValue, onChange) {
    const container = $(containerId);
    if (!container) {
        return;
    }
    const buttons = filters.map(({ value, label }) => {
        const control = button(label, () => {
            setValue(value);
            for (const other of buttons) {
                const on = other === control;
                other.classList.toggle('active', on);
                other.setAttribute('aria-pressed', String(on));
            }
            onChange();
        });
        const on = value === getValue();
        control.classList.toggle('active', on);
        control.setAttribute('aria-pressed', String(on));
        return control;
    });
    container.replaceChildren(...buttons);
}

renderList();
checkHoursEveryMinute();
const packageParam = params.get('package');
if (service) {
    $('open-folder').hidden = true;
    $('save-note').textContent = 'Every change is saved to the map service automatically.';
    $('points-page').href = service.endPointsUrl;
    setupEditFilter();
    setupClosureFilter();
    setupFilterGroup('shop-filter', L.SHOP_FILTERS, () => state.shopFilter, (v) => { state.shopFilter = v; }, renderShops);
    setupFilterGroup('facility-filter', L.FACILITY_FILTERS, () => state.facilityFilter, (v) => { state.facilityFilter = v; }, renderFacilities);
    setupFilterGroup('display-filter', L.DISPLAY_FILTERS, () => state.displayFilter, (v) => { state.displayFilter = v; }, renderDisplays);
    $('hidden-search').addEventListener('input', (event) => {
        state.hiddenQuery = event.target.value;
        renderHiddenList();
    });
    $('qr-search').addEventListener('input', (event) => {
        state.qrQuery = event.target.value;
        renderCodes();
    });
    $('closure-search').addEventListener('input', (event) => {
        state.closureFilter.query = event.target.value;
        renderWalkways();
    });
    $('shop-search').addEventListener('input', (event) => {
        state.shopQuery = event.target.value;
        renderShops();
    });
    $('facility-search').addEventListener('input', (event) => {
        state.facilityQuery = event.target.value;
        renderFacilities();
    });
    $('display-search').addEventListener('input', (event) => {
        state.displayQuery = event.target.value;
        renderDisplays();
    });
    const unlinkedCheckbox = $('hide-unlinked-items');
    if (unlinkedCheckbox) {
        unlinkedCheckbox.addEventListener('change', async () => {
            const wanted = unlinkedCheckbox.checked;
            unlinkedCheckbox.disabled = true;
            try {
                const body = await callEdits(service.visitorVisibilityUrl, 'PATCH', { hide_unlinked_items: wanted });
                unlinkedCheckbox.checked = Boolean(body.hide_unlinked_items);
                message(unlinkedCheckbox.checked
                    ? 'Map-only facilities, unlinked shop signs, and unlinked shop entrances are now hidden from visitors (advertisements stay visible unless hidden manually).'
                    : 'Map-only facilities, shop signs, and shop entrances are now visible to visitors.');
            } catch (error) {
                unlinkedCheckbox.checked = !wanted;
                showEditError(error.message);
            } finally {
                unlinkedCheckbox.disabled = false;
            }
        });
    }
    loadFromService().then(reloadAll).catch(fail);
} else if (packageParam) {
    loadFromUrl(packageParam).catch(fail);
} else {
    showOverlay('Open a map package: use “Open package folder…” on the left and choose the folder that contains map_package.json (for example tools/blender/work/sample/package). To save signs and advertisements to the map service instead, open the map from its Maps page.');
}

setStatus(NAV_HELP);
window.ismViewer = { state, scene, camera, controls, select, fitView, renderer, navigation: { zoomAnchorAt, zoomAt, setPivotAt, setPointer, anchor: () => zoomAnchor } };
