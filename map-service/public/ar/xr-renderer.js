/**
 * Lightweight zero-dependency WebGL renderer for Chrome Android WebXR 6-DoF ARCore.
 * Draws directly into XRWebGLLayer (native 60fps GPU, zero dom-overlay 2D-canvas mailbox issues):
 *  - Walkable translucent 3D floor lane + left/right boundary rails (red on off-route side)
 *  - Static mall-anchored floor chevrons lit by a smooth forward-traveling luminous pulse wave
 *  - Static 3D emerald destination beacon (pulsing floor rings, vertical light pillar, floating diamond)
 *  - Gold (AD) and emerald (SHOP) 3D floor-to-sign anchor beams for placed mall annotations
 */
import * as M from './ar-math.js?v=4';

const VS_SRC = `
attribute vec3 aPos;
attribute vec4 aColor;
uniform mat4 uProj;
uniform mat4 uView;
varying vec4 vColor;
void main() {
    vColor = aColor;
    gl_Position = uProj * uView * vec4(aPos, 1.0);
}
`;

const FS_SRC = `
precision mediump float;
varying vec4 vColor;
void main() {
    gl_FragColor = vColor;
}
`;

function compile(gl, type, src) {
    const s = gl.createShader(type);
    gl.shaderSource(s, src);
    gl.compileShader(s);
    if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) {
        const err = gl.getShaderInfoLog(s);
        gl.deleteShader(s);
        throw new Error(err || 'Shader compile error');
    }
    return s;
}

export class XrSceneRenderer {
    constructor(gl) {
        this.gl = gl;
        const vs = compile(gl, gl.VERTEX_SHADER, VS_SRC);
        const fs = compile(gl, gl.FRAGMENT_SHADER, FS_SRC);
        const prog = gl.createProgram();
        gl.attachShader(prog, vs);
        gl.attachShader(prog, fs);
        gl.linkProgram(prog);
        gl.deleteShader(vs);
        gl.deleteShader(fs);
        if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) {
            throw new Error(gl.getProgramInfoLog(prog) || 'Program link error');
        }
        this.program = prog;
        this.aPos = gl.getAttribLocation(prog, 'aPos');
        this.aColor = gl.getAttribLocation(prog, 'aColor');
        this.uProj = gl.getUniformLocation(prog, 'uProj');
        this.uView = gl.getUniformLocation(prog, 'uView');
        this.vbo = gl.createBuffer();
        this.verts = [];
    }

    pushTri(a, b, c, rgba) {
        const [r, g, bl, al] = rgba;
        this.verts.push(
            a[0], a[1], a[2], r, g, bl, al,
            b[0], b[1], b[2], r, g, bl, al,
            c[0], c[1], c[2], r, g, bl, al
        );
    }

    pushQuad(a, b, c, d, rgba) {
        this.pushTri(a, b, c, rgba);
        this.pushTri(a, c, d, rgba);
    }

    pushRing(xrCenter, innerR, outerR, segs, rgba) {
        const [cx, cy, cz] = xrCenter;
        for (let i = 0; i < segs; i++) {
            const a0 = (i / segs) * Math.PI * 2;
            const a1 = ((i + 1) / segs) * Math.PI * 2;
            const c0 = Math.cos(a0), s0 = Math.sin(a0);
            const c1 = Math.cos(a1), s1 = Math.sin(a1);
            this.pushQuad(
                [cx + innerR * c0, cy, cz + innerR * s0],
                [cx + outerR * c0, cy, cz + outerR * s0],
                [cx + outerR * c1, cy, cz + outerR * s1],
                [cx + innerR * c1, cy, cz + innerR * s1],
                rgba
            );
        }
    }

    pushPillar(xrBase, heightM, halfW, rgbaBottom, rgbaTop) {
        const [x, y, z] = xrBase;
        const planes = [
            [halfW, 0],
            [0, halfW],
        ];
        for (const [dx, dz] of planes) {
            const b0 = [x - dx, y, z - dz];
            const b1 = [x + dx, y, z + dz];
            const t1 = [x + dx, y + heightM, z + dz];
            const t0 = [x - dx, y + heightM, z - dz];
            const [r0, g0, bl0, a0] = rgbaBottom;
            const [r1, g1, bl1, a1] = rgbaTop;
            this.verts.push(
                b0[0], b0[1], b0[2], r0, g0, bl0, a0,
                b1[0], b1[1], b1[2], r0, g0, bl0, a0,
                t1[0], t1[1], t1[2], r1, g1, bl1, a1,
                b0[0], b0[1], b0[2], r0, g0, bl0, a0,
                t1[0], t1[1], t1[2], r1, g1, bl1, a1,
                t0[0], t0[1], t0[2], r1, g1, bl1, a1
            );
        }
    }

    pushDiamond(xrCenter, radius, height, angle, rgbaLight, rgbaDark) {
        const [cx, cy, cz] = xrCenter;
        const top = [cx, cy + height, cz];
        const bot = [cx, cy - height, cz];
        const ring = [];
        for (let i = 0; i < 4; i++) {
            const a = angle + (i * Math.PI) / 2;
            ring.push([cx + Math.cos(a) * radius, cy, cz + Math.sin(a) * radius]);
        }
        for (let i = 0; i < 4; i++) {
            const p0 = ring[i];
            const p1 = ring[(i + 1) % 4];
            this.pushTri(top, p0, p1, i % 2 === 0 ? rgbaLight : rgbaDark);
            this.pushTri(bot, p1, p0, i % 2 === 0 ? rgbaDark : rgbaLight);
        }
    }

    render(view, params) {
        const {
            frame,
            floorZ,
            sampled,
            totalDist,
            visitorAlong,
            goalOnFloor,
            annotations,
            isOffRoute,
            offRouteSide,
            isConnector,
            isArrive,
            sec,
        } = params;

        this.verts.length = 0;
        const toXr = (x, y, z) => M.toXr(frame, { x, y, z });

        const laneColor = isOffRoute
            ? [0.97, 0.44, 0.44, 0.24]
            : isConnector
                ? [0.75, 0.52, 0.99, 0.25]
                : isArrive
                    ? [0.20, 0.83, 0.60, 0.25]
                    : [0.22, 0.74, 0.97, 0.25];
        const railNormal = isOffRoute ? [0.97, 0.44, 0.44, 0.82] : [0.22, 0.74, 0.97, 0.78];
        const railWarn = [0.98, 0.28, 0.28, 0.96];

        // 1. Walkable 3D floor lane + left/right guide rails (fixed to physical floor)
        const laneHalf = 0.52;
        const railW = 0.055;
        const laneZ = floorZ + 0.02;
        const visiblePts = sampled.filter((p) => p.dist >= visitorAlong - 1.5 && p.dist <= visitorAlong + 28);
        for (let i = 0; i + 1 < visiblePts.length; i++) {
            const a = visiblePts[i];
            const b = visiblePts[i + 1];
            const rxA = Math.sin(a.segHeading), ryA = -Math.cos(a.segHeading);
            const rxB = Math.sin(b.segHeading), ryB = -Math.cos(b.segHeading);

            const aL = toXr(a.x - rxA * laneHalf, a.y - ryA * laneHalf, laneZ);
            const aR = toXr(a.x + rxA * laneHalf, a.y + ryA * laneHalf, laneZ);
            const bL = toXr(b.x - rxB * laneHalf, b.y - ryB * laneHalf, laneZ);
            const bR = toXr(b.x + rxB * laneHalf, b.y + ryB * laneHalf, laneZ);
            this.pushQuad(aL, aR, bR, bL, laneColor);

            // Left boundary rail
            const leftCol = isOffRoute && offRouteSide > 0 ? railWarn : railNormal;
            this.pushQuad(
                toXr(a.x - rxA * (laneHalf + railW), a.y - ryA * (laneHalf + railW), laneZ + 0.008),
                toXr(a.x - rxA * laneHalf, a.y - ryA * laneHalf, laneZ + 0.008),
                toXr(b.x - rxB * laneHalf, b.y - ryB * laneHalf, laneZ + 0.008),
                toXr(b.x - rxB * (laneHalf + railW), b.y - ryB * (laneHalf + railW), laneZ + 0.008),
                leftCol
            );

            // Right boundary rail
            const rightCol = isOffRoute && offRouteSide < 0 ? railWarn : railNormal;
            this.pushQuad(
                toXr(a.x + rxA * laneHalf, a.y + ryA * laneHalf, laneZ + 0.008),
                toXr(a.x + rxA * (laneHalf + railW), a.y + ryA * (laneHalf + railW), laneZ + 0.008),
                toXr(b.x + rxB * (laneHalf + railW), b.y + ryB * (laneHalf + railW), laneZ + 0.008),
                toXr(b.x + rxB * laneHalf, b.y + ryB * laneHalf, laneZ + 0.008),
                rightCol
            );
        }

        // 2. Anchored static floor chevrons + smooth FORWARD luminous energy wave
        const spacing = 1.35;
        const waveCycleM = 14;
        const pulseFront = (sec * 5.2) % waveCycleM;
        const firstD = Math.max(spacing, Math.ceil((visitorAlong + 0.7) / spacing) * spacing);
        const lastD = Math.min(totalDist - 0.7, visitorAlong + 26);

        for (let d = firstD; d <= lastD; d += spacing) {
            const pt = interpolate(sampled, d);
            if (!pt) continue;
            const fx = Math.cos(pt.segHeading), fy = Math.sin(pt.segHeading);
            const rx = fy, ry = -fx;
            const cw = 0.44, cl = 0.38, ct = 0.15;
            const cz = floorZ + 0.045;

            const tip = toXr(pt.x + fx * cl, pt.y + fy * cl, cz);
            const rWing = toXr(pt.x - fx * (cl * 0.4) + rx * cw, pt.y - fy * (cl * 0.4) + ry * cw, cz);
            const rIn = toXr(pt.x - fx * (cl * 0.4 + ct) + rx * (cw * 0.72), pt.y - fy * (cl * 0.4 + ct) + ry * (cw * 0.72), cz);
            const notch = toXr(pt.x + fx * (cl - ct * 1.45), pt.y + fy * (cl - ct * 1.45), cz);
            const lIn = toXr(pt.x - fx * (cl * 0.4 + ct) - rx * (cw * 0.72), pt.y - fy * (cl * 0.4 + ct) - ry * (cw * 0.72), cz);
            const lWing = toXr(pt.x - fx * (cl * 0.4) - rx * cw, pt.y - fy * (cl * 0.4) - ry * cw, cz);

            const relAlong = (d - visitorAlong) % waveCycleM;
            let dw = relAlong - pulseFront;
            if (dw > waveCycleM / 2) dw -= waveCycleM;
            if (dw < -waveCycleM / 2) dw += waveCycleM;
            const surge = Math.exp(-(dw * dw) / 4.0);
            const col = isOffRoute
                ? [0.99, 0.55 + 0.35 * surge, 0.55 + 0.35 * surge, 0.48 + 0.46 * surge]
                : [0.22 + 0.72 * surge, 0.78 + 0.20 * surge, 0.98, 0.44 + 0.52 * surge];

            // Left arm and right arm of chevron (2 clean quads = 4 triangles)
            this.pushQuad(tip, notch, lIn, lWing, col);
            this.pushQuad(tip, rWing, rIn, notch, col);
        }

        // 3. STATIC 3D Emerald Destination Beacon permanently pinned at route ending point
        if (goalOnFloor) {
            const gFloor = toXr(goalOnFloor.x, goalOnFloor.y, floorZ + 0.03);
            const pulse = 1 + 0.22 * Math.sin(sec * 3.4);
            this.pushRing(gFloor, 0.28, 0.46, 24, [0.06, 0.73, 0.51, 0.78]);
            this.pushRing(gFloor, 0.55 * pulse, 0.70 * pulse, 28, [0.20, 0.83, 0.60, 0.52]);
            this.pushPillar(gFloor, 1.75, 0.045, [0.06, 0.73, 0.51, 0.82], [0.20, 0.83, 0.60, 0.08]);

            const hoverY = gFloor[1] + 1.85 + Math.sin(sec * 2.6) * 0.10;
            this.pushDiamond(
                [gFloor[0], hoverY, gFloor[2]],
                0.24,
                0.34,
                sec * 1.4,
                [0.20, 0.95, 0.68, 0.94],
                [0.05, 0.65, 0.46, 0.94]
            );
        }

        // 4. 3D Floor Anchor Beams for placed Advertisements (gold) & Shop Signs (emerald)
        for (const ann of annotations || []) {
            if (!ann.position) continue;
            const isAd = ann.kind === 'advertisement';
            const lift = Math.max(1.2, Math.min(2.6, Number(ann.lift_m ?? 1.5)));
            const baseXr = toXr(ann.position.x, ann.position.y, floorZ + 0.03);
            const col = isAd ? [0.98, 0.75, 0.14, 0.82] : [0.20, 0.83, 0.60, 0.78];
            const colTop = isAd ? [0.98, 0.75, 0.14, 0.18] : [0.20, 0.83, 0.60, 0.18];
            this.pushRing(baseXr, 0.12, 0.24, 16, col);
            this.pushPillar(baseXr, lift, 0.025, col, colTop);
        }

        if (!this.verts.length) return;

        const gl = this.gl;
        gl.useProgram(this.program);
        gl.enable(gl.BLEND);
        gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);
        gl.enable(gl.DEPTH_TEST);
        gl.depthMask(false);
        gl.disable(gl.CULL_FACE);

        gl.uniformMatrix4fv(this.uProj, false, view.projectionMatrix);
        gl.uniformMatrix4fv(this.uView, false, view.transform.inverse.matrix);

        gl.bindBuffer(gl.ARRAY_BUFFER, this.vbo);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(this.verts), gl.DYNAMIC_DRAW);

        const stride = 7 * 4;
        gl.enableVertexAttribArray(this.aPos);
        gl.vertexAttribPointer(this.aPos, 3, gl.FLOAT, false, stride, 0);
        gl.enableVertexAttribArray(this.aColor);
        gl.vertexAttribPointer(this.aColor, 4, gl.FLOAT, false, stride, 3 * 4);

        gl.drawArrays(gl.TRIANGLES, 0, this.verts.length / 7);
        gl.depthMask(true);
    }

    dispose() {
        const gl = this.gl;
        if (this.vbo) gl.deleteBuffer(this.vbo);
        if (this.program) gl.deleteProgram(this.program);
        this.vbo = null;
        this.program = null;
    }
}

function interpolate(sampled, dist) {
    if (!sampled.length) return null;
    for (let i = 0; i + 1 < sampled.length; i++) {
        const a = sampled[i];
        const b = sampled[i + 1];
        if (dist >= a.dist && dist <= b.dist) {
            const span = b.dist - a.dist;
            const frac = span > 1e-6 ? (dist - a.dist) / span : 0;
            return {
                x: a.x + (b.x - a.x) * frac,
                y: a.y + (b.y - a.y) * frac,
                segHeading: a.segHeading,
            };
        }
    }
    return sampled[sampled.length - 1];
}
