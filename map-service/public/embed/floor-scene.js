import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

/**
 * A colour of the theme (decision D-028: theme/indoor.css), or the fallback
 * when the page does not load the theme or the token is not #rrggbb.
 */
function themeColour(token, fallback) {
    const value = getComputedStyle(document.documentElement).getPropertyValue(token).trim();
    return /^#[0-9a-f]{6}$/i.test(value) ? value : fallback;
}

export async function loadFloorScene(container, url) {
    const floor = (await new GLTFLoader().loadAsync(url)).scene;
    const renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setPixelRatio(Math.min(devicePixelRatio, 2));
    const scene = new THREE.Scene();
    scene.background = new THREE.Color(themeColour('--map-scene', '#120b08'));
    const routeColour = new THREE.Color(themeColour('--map-walk', '#ff7a2a'));
    scene.add(floor, new THREE.HemisphereLight(0xffffff, 0xb1bfd0, 2));
    const sun = new THREE.DirectionalLight(0xfffaf0, 2);
    sun.position.set(8, 15, 5);
    scene.add(sun);
    const camera = new THREE.PerspectiveCamera(42, 1, 0.05, 10000);
    const controls = new OrbitControls(camera, renderer.domElement);
    controls.maxPolarAngle = Math.PI / 2;
    const bounds = new THREE.Box3().setFromObject(floor);
    const centre = bounds.getCenter(new THREE.Vector3());
    const radius = Math.max(1, bounds.getSize(new THREE.Vector3()).length() / 2);
    const overlay = new THREE.Group();
    scene.add(overlay);
    const draw = () => renderer.render(scene, camera);
    function resize() {
        if (!container.clientWidth || !container.clientHeight) return;
        renderer.setSize(container.clientWidth, container.clientHeight, false);
        camera.aspect = container.clientWidth / container.clientHeight;
        camera.updateProjectionMatrix();
        draw();
    }
    function fit() {
        const halfAngle = THREE.MathUtils.degToRad(camera.fov / 2);
        const distance = radius / Math.sin(Math.min(halfAngle, Math.atan(Math.tan(halfAngle) * camera.aspect)));
        controls.target.copy(centre);
        camera.position.copy(centre).addScaledVector(new THREE.Vector3(1, 1.25, 1.35).normalize(), distance);
        controls.update();
        draw();
    }
    function clearOverlay() {
        for (const part of [...overlay.children]) {
            overlay.remove(part);
            part.geometry.dispose();
            part.material.dispose();
        }
    }
    function route(path, floorCode) {
        clearOverlay();
        let previous = null;
        for (const [index, point] of (path || []).entries()) {
            if (point.floor_code !== floorCode) { previous = null; continue; }
            const { x, y, z } = point.position;
            const position = new THREE.Vector3(x, z + 0.15, -y);
            if (index === 0 || index === path.length - 1) {
                const pin = new THREE.Mesh(
                    new THREE.SphereGeometry(Math.max(0.25, radius / 135), 12, 8),
                    new THREE.MeshBasicMaterial({ color: index === 0 ? 0x22c55e : 0xef4444, depthTest: false })
                );
                pin.position.copy(position);
                pin.renderOrder = 2;
                overlay.add(pin);
            }
            if (previous && previous.distanceTo(position) > 0.001) {
                const segment = new THREE.LineCurve3(previous, position);
                const geometry = new THREE.TubeGeometry(segment, 1, Math.max(0.08, radius / 350), 6, false);
                const tube = new THREE.Mesh(geometry, new THREE.MeshBasicMaterial({ color: routeColour, depthTest: false }));
                tube.renderOrder = 1;
                overlay.add(tube);
            }
            previous = position;
        }
        draw();
    }
    controls.addEventListener('change', draw);
    const observer = new ResizeObserver(resize);
    return {
        mount() {
            container.replaceChildren(renderer.domElement);
            observer.observe(container);
            resize();
            fit();
        },
        route,
        dispose() {
            observer.disconnect();
            controls.dispose();
            clearOverlay();
            floor.traverse(object => {
                object.geometry?.dispose();
                for (const material of [].concat(object.material || [])) {
                    for (const value of Object.values(material)) if (value?.isTexture) value.dispose();
                    material.dispose();
                }
            });
            renderer.domElement.remove();
            renderer.dispose();
            renderer.forceContextLoss();
        }
    };
}
