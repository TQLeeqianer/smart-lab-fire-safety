import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';

// Props for the room 3D view, built like a small architectural model: real proportions in metres, a few hand-drawn
// canvas textures instead of image files, and many small parts so each item reads as the real thing.
// Every builder adds to a group standing on y = 0, centred on the origin and facing +z, inside about 1.1 m x 0.7 m.

const textures = new Map();

/** A canvas texture drawn once and shared, so ten drums do not paint ten labels. */
export const canvasTexture = (key, size, draw, repeat = [1, 1]) => {
    const cacheKey = `${key}:${repeat.join('x')}`;
    if (textures.has(cacheKey)) return textures.get(cacheKey);
    // Without a page (unit tests) items still build, just without painted labels.
    if (typeof document === 'undefined') return null;
    const canvas = document.createElement('canvas');
    canvas.width = Array.isArray(size) ? size[0] : size;
    canvas.height = Array.isArray(size) ? size[1] : size;
    draw(canvas.getContext('2d'), canvas.width, canvas.height);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.repeat.set(...repeat);
    texture.anisotropy = 8;
    textures.set(cacheKey, texture);
    return texture;
};

export const mat = (color, options = {}) => new THREE.MeshStandardMaterial({ color, roughness: 0.8, metalness: 0, ...options });

const shade = (mesh, cast = true) => {
    mesh.castShadow = cast;
    mesh.receiveShadow = true;
    return mesh;
};

/** A box between two opposite corners, which is easier to place than a centre and a size. */
export const box = (parent, x0, y0, z0, x1, y1, z1, material, cast = true) => {
    const mesh = shade(new THREE.Mesh(new THREE.BoxGeometry(Math.abs(x1 - x0), Math.abs(y1 - y0), Math.abs(z1 - z0)), material), cast);
    mesh.position.set((x0 + x1) / 2, (y0 + y1) / 2, (z0 + z1) / 2);
    parent.add(mesh);
    return mesh;
};

export const cylinder = (parent, radiusTop, radiusBottom, height, material, x, y, z, segments = 24) => {
    const mesh = shade(new THREE.Mesh(new THREE.CylinderGeometry(radiusTop, radiusBottom, height, segments), material));
    mesh.position.set(x, y, z);
    parent.add(mesh);
    return mesh;
};

/** A box with rounded edges, for cushions, seats and moulded plastic. */
export const softBoxGeometry = (width, height, depth, radius) => {
    const geometry = new THREE.BoxGeometry(width, height, depth, 8, 8, 8);
    const position = geometry.attributes.position;
    const point = new THREE.Vector3();
    const inner = new THREE.Vector3();
    const [ix, iy, iz] = [width / 2 - radius, height / 2 - radius, depth / 2 - radius];
    for (let index = 0; index < position.count; index++) {
        point.fromBufferAttribute(position, index);
        inner.set(THREE.MathUtils.clamp(point.x, -ix, ix), THREE.MathUtils.clamp(point.y, -iy, iy), THREE.MathUtils.clamp(point.z, -iz, iz));
        point.sub(inner).normalize().multiplyScalar(radius).add(inner);
        position.setXYZ(index, point.x, point.y, point.z);
    }
    geometry.computeVertexNormals();
    return geometry;
};

const softBox = (parent, width, height, depth, radius, material, x, y, z) => {
    const mesh = shade(new THREE.Mesh(softBoxGeometry(width, height, depth, radius), material));
    mesh.position.set(x, y, z);
    parent.add(mesh);
    return mesh;
};

/** A flat sticker on a face, slightly off the surface so it never flickers. */
const decal = (parent, width, height, texture, x, y, z, rotationY = 0) => {
    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(width, height), new THREE.MeshStandardMaterial({ map: texture, roughness: 0.6, transparent: true }));
    mesh.position.set(x, y, z);
    mesh.rotation.y = rotationY;
    mesh.receiveShadow = true;
    parent.add(mesh);
    return mesh;
};

const glow = (color, intensity = 1.6) => new THREE.MeshStandardMaterial({ color, emissive: color, emissiveIntensity: intensity });

// Shared finishes.
const steel = () => mat(0xb9bec4, { roughness: 0.32, metalness: 0.85 });
const chrome = () => mat(0xe3e6ea, { roughness: 0.18, metalness: 1 });
const blackPlastic = () => mat(0x1d1f22, { roughness: 0.55 });
const whiteLaminate = () => mat(0xf3f3f0, { roughness: 0.45 });
const epoxyTop = () => mat(0x23272b, { roughness: 0.35, metalness: 0.05 });
const brass = () => mat(0xc8a24a, { roughness: 0.3, metalness: 0.9 });

// ---- Textures ----------------------------------------------------------------------------------------------------

const flameIcon = (g, cx, cy, s, color) => {
    g.fillStyle = color;
    g.beginPath();
    g.moveTo(cx, cy - s);
    g.bezierCurveTo(cx + s * 0.9, cy - s * 0.2, cx + s * 0.7, cy + s * 0.8, cx, cy + s * 0.8);
    g.bezierCurveTo(cx - s * 0.7, cy + s * 0.8, cx - s * 0.9, cy - s * 0.1, cx - s * 0.2, cy - s * 0.5);
    g.bezierCurveTo(cx - s * 0.15, cy - s * 0.1, cx + s * 0.1, cy - s * 0.2, cx, cy - s);
    g.fill();
};

const textCentered = (g, text, x, y, font, color) => {
    g.font = font;
    g.fillStyle = color;
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    g.fillText(text, x, y);
};

/** The red flammable diamond used on drums and cabinets. */
export const hazardTexture = () => canvasTexture('hazard', 256, (g, s) => {
    g.clearRect(0, 0, s, s);
    g.save();
    g.translate(s / 2, s / 2);
    g.rotate(Math.PI / 4);
    g.fillStyle = '#ffffff';
    g.fillRect(-s * 0.34, -s * 0.34, s * 0.68, s * 0.68);
    g.fillStyle = '#d7261e';
    g.fillRect(-s * 0.31, -s * 0.31, s * 0.62, s * 0.62);
    g.restore();
    flameIcon(g, s / 2, s * 0.42, s * 0.16, '#111111');
    textCentered(g, '3', s / 2, s * 0.72, `bold ${s * 0.12}px Arial, sans-serif`, '#111111');
});

const cabinetLabelTexture = () => canvasTexture('cabinet-label', [512, 256], (g, w, h) => {
    g.fillStyle = '#f6c21c';
    g.fillRect(0, 0, w, h);
    textCentered(g, 'FLAMMABLE', w / 2, h * 0.36, `900 ${h * 0.26}px Arial, sans-serif`, '#c8161d');
    textCentered(g, 'KEEP FIRE AWAY', w / 2, h * 0.7, `800 ${h * 0.17}px Arial, sans-serif`, '#c8161d');
});

const extinguisherBandTexture = () => canvasTexture('extinguisher-band', [512, 128], (g, w, h) => {
    g.fillStyle = '#f7f5ef';
    g.fillRect(0, 0, w, h);
    g.fillStyle = '#d7261e';
    g.fillRect(0, h * 0.78, w, h * 0.22);
    textCentered(g, 'ABC POWDER', w / 2, h * 0.4, `900 ${h * 0.4}px Arial, sans-serif`, '#1c1c1c');
});

const extinguisherSignTexture = () => canvasTexture('extinguisher-sign', [256, 320], (g, w, h) => {
    g.fillStyle = '#d7261e';
    g.fillRect(0, 0, w, h);
    g.fillStyle = '#ffffff';
    // Extinguisher pictogram.
    g.beginPath();
    g.rect(w * 0.38, h * 0.2, w * 0.24, h * 0.42);
    g.fill();
    g.fillRect(w * 0.45, h * 0.12, w * 0.1, h * 0.08);
    g.fillRect(w * 0.55, h * 0.12, w * 0.14, h * 0.035);
    g.lineWidth = 8;
    g.strokeStyle = '#ffffff';
    g.beginPath();
    g.moveTo(w * 0.6, h * 0.16);
    g.quadraticCurveTo(w * 0.82, h * 0.25, w * 0.72, h * 0.5);
    g.stroke();
    textCentered(g, 'FIRE', w / 2, h * 0.75, `900 ${h * 0.12}px Arial, sans-serif`, '#ffffff');
    textCentered(g, 'EXTINGUISHER', w / 2, h * 0.88, `800 ${h * 0.075}px Arial, sans-serif`, '#ffffff');
});

const ventTexture = () => canvasTexture('vent', 128, (g, s) => {
    g.fillStyle = '#f2f2ef';
    g.fillRect(0, 0, s, s);
    g.fillStyle = '#9aa0a6';
    for (let y = 0; y < 6; y++) g.fillRect(s * 0.15, s * 0.14 + y * s * 0.13, s * 0.7, s * 0.05);
});

const screenTexture = () => canvasTexture('screen', [256, 160], (g, w, h) => {
    g.fillStyle = '#0d1b22';
    g.fillRect(0, 0, w, h);
    g.strokeStyle = '#38e0a6';
    g.lineWidth = 4;
    g.beginPath();
    for (let x = 0; x <= w; x += 8) g.lineTo(x, h * 0.62 - Math.sin(x / 18) * h * 0.16 - (x > w * 0.6 ? 10 : 0));
    g.stroke();
    textCentered(g, '37.0', w * 0.24, h * 0.24, `bold ${h * 0.2}px Arial, sans-serif`, '#e8f6ff');
    g.fillStyle = '#2b8cff';
    g.fillRect(w * 0.62, h * 0.12, w * 0.3, h * 0.18);
});

const woodTexture = () => canvasTexture('wood', 256, (g, s) => {
    g.fillStyle = '#c99a62';
    g.fillRect(0, 0, s, s);
    for (let index = 0; index < 40; index++) {
        g.strokeStyle = `rgba(110, 70, 30, ${0.08 + (index % 5) * 0.03})`;
        g.lineWidth = 1 + (index % 3);
        g.beginPath();
        const y = (index * 37) % s;
        g.moveTo(0, y);
        g.bezierCurveTo(s * 0.3, y + 6, s * 0.6, y - 6, s, y + 3);
        g.stroke();
    }
});

const bottleLabelTexture = () => canvasTexture('bottle-label', [128, 64], (g, w, h) => {
    g.fillStyle = '#ffffff';
    g.fillRect(0, 0, w, h);
    g.fillStyle = '#2b5fd9';
    g.fillRect(0, 0, w, h * 0.25);
    g.fillStyle = '#555';
    for (let line = 0; line < 3; line++) g.fillRect(w * 0.1, h * (0.4 + line * 0.18), w * (0.8 - line * 0.2), h * 0.08);
});

/** Light grey speckled vinyl tiles, 60 cm square, as in most teaching labs. One texture repeat covers 2 x 2 tiles. */
export const floorTileTexture = (repeat = [1, 1]) => canvasTexture('floor-tile', 512, (g, s) => {
    g.fillStyle = '#d2d6d8';
    g.fillRect(0, 0, s, s);
    const random = (seed) => {
        const value = Math.sin(seed * 9301 + 49297) * 233280;
        return value - Math.floor(value);
    };
    for (let index = 0; index < 2600; index++) {
        const tone = 140 + random(index * 3) * 90;
        g.fillStyle = `rgba(${tone}, ${tone + 4}, ${tone + 8}, ${0.18 + random(index * 7) * 0.25})`;
        g.fillRect(random(index) * s, random(index * 5 + 1) * s, 1 + random(index * 11) * 2.5, 1 + random(index * 13) * 2.5);
    }
    // Slight shade change per tile, like real vinyl batches.
    [[0, 0, 0.02], [1, 0, -0.025], [0, 1, -0.015], [1, 1, 0.03]].forEach(([x, y, tint]) => {
        g.fillStyle = tint > 0 ? `rgba(255,255,255,${tint})` : `rgba(0,0,0,${-tint})`;
        g.fillRect(x * s / 2, y * s / 2, s / 2, s / 2);
    });
    g.strokeStyle = 'rgba(105, 112, 118, 0.8)';
    g.lineWidth = 3;
    [0, s / 2].forEach((offset) => {
        g.beginPath();
        g.moveTo(offset + 1, 0);
        g.lineTo(offset + 1, s);
        g.moveTo(0, offset + 1);
        g.lineTo(s, offset + 1);
        g.stroke();
    });
}, repeat);

/** A lit green exit sign with the running man and an arrow. */
export const exitSignTexture = () => canvasTexture('exit-sign', [512, 192], (g, w, h) => {
    g.fillStyle = '#0d9f4f';
    g.fillRect(0, 0, w, h);
    g.strokeStyle = '#ffffff';
    g.lineWidth = 6;
    g.strokeRect(8, 8, w - 16, h - 16);
    // Running man.
    g.fillStyle = '#ffffff';
    g.strokeStyle = '#ffffff';
    g.lineCap = 'round';
    g.lineWidth = 16;
    const x = w * 0.2;
    g.beginPath();
    g.arc(x + 12, h * 0.24, 15, 0, Math.PI * 2);
    g.fill();
    g.beginPath();
    g.moveTo(x + 4, h * 0.38);
    g.lineTo(x - 8, h * 0.62);
    g.lineTo(x - 30, h * 0.82);
    g.moveTo(x - 8, h * 0.62);
    g.lineTo(x + 20, h * 0.68);
    g.lineTo(x + 26, h * 0.86);
    g.moveTo(x + 4, h * 0.38);
    g.lineTo(x - 26, h * 0.46);
    g.moveTo(x + 4, h * 0.38);
    g.lineTo(x + 30, h * 0.5);
    g.stroke();
    textCentered(g, 'EXIT', w * 0.56, h * 0.53, `900 ${h * 0.5}px Arial, sans-serif`, '#ffffff');
    g.beginPath();
    g.moveTo(w * 0.8, h * 0.4);
    g.lineTo(w * 0.9, h * 0.4);
    g.lineTo(w * 0.9, h * 0.3);
    g.lineTo(w * 0.96, h * 0.5);
    g.lineTo(w * 0.9, h * 0.7);
    g.lineTo(w * 0.9, h * 0.6);
    g.lineTo(w * 0.8, h * 0.6);
    g.closePath();
    g.fill();
});

// ---- Helpers for curved parts ------------------------------------------------------------------------------------

const lathe = (parent, profile, material, x, y, z, segments = 32) => {
    const mesh = shade(new THREE.Mesh(new THREE.LatheGeometry(profile.map(([r, h]) => new THREE.Vector2(r, h)), segments), material));
    mesh.position.set(x, y, z);
    parent.add(mesh);
    return mesh;
};

const tube = (parent, points, radius, material) => {
    const curve = new THREE.CatmullRomCurve3(points.map(([x, y, z]) => new THREE.Vector3(x, y, z)));
    const mesh = shade(new THREE.Mesh(new THREE.TubeGeometry(curve, 32, radius, 10), material));
    parent.add(mesh);
    return mesh;
};

const ring = (parent, radius, thickness, material, x, y, z) => {
    const mesh = shade(new THREE.Mesh(new THREE.TorusGeometry(radius, thickness, 8, 40), material), false);
    mesh.rotation.x = Math.PI / 2;
    mesh.position.set(x, y, z);
    parent.add(mesh);
    return mesh;
};

const bottle = (parent, x, z, y, color, height = 0.2, radius = 0.04) => {
    const glass = new THREE.MeshPhysicalMaterial({ color, roughness: 0.08, metalness: 0, transparent: true, opacity: 0.72 });
    lathe(parent, [[0, 0], [radius, 0], [radius, height * 0.72], [radius * 0.45, height * 0.86], [radius * 0.4, height]], glass, x, y, z, 20);
    cylinder(parent, radius * 0.48, radius * 0.48, height * 0.12, blackPlastic(), x, y + height + height * 0.05, z, 14);
    const label = new THREE.Mesh(new THREE.CylinderGeometry(radius * 1.01, radius * 1.01, height * 0.32, 20, 1, true, -Math.PI * 0.35, Math.PI * 0.7), new THREE.MeshStandardMaterial({ map: bottleLabelTexture(), roughness: 0.7 }));
    label.position.set(x, y + height * 0.36, z);
    parent.add(label);
};

const caster = (parent, x, z) => {
    cylinder(parent, 0.012, 0.012, 0.04, steel(), x, 0.07, z, 10);
    const wheel = cylinder(parent, 0.03, 0.03, 0.025, blackPlastic(), x, 0.03, z, 14);
    wheel.rotation.x = Math.PI / 2;
};

// ---- Items --------------------------------------------------------------------------------------------------------

/** Three steel drums on a wooden pallet, ribbed, with bungs and a flammable diamond. */
const buildDrums = (group, color) => {
    const pallet = mat(0xffffff, { map: woodTexture(), roughness: 0.85 });
    for (let index = 0; index < 5; index++) box(group, -0.5, 0.11, -0.4 + index * 0.19, 0.5, 0.135, -0.33 + index * 0.19, pallet);
    [-0.45, 0, 0.45].forEach((x) => box(group, x - 0.05, 0, -0.4, x + 0.05, 0.11, 0.4, pallet));
    const body = mat(color, { roughness: 0.38, metalness: 0.55 });
    const rim = mat(new THREE.Color(color).multiplyScalar(0.75), { roughness: 0.35, metalness: 0.6 });
    [[-0.24, -0.17], [0.24, -0.17], [0, 0.2]].forEach(([x, z], index) => {
        const base = 0.135;
        cylinder(group, 0.2, 0.2, 0.6, body, x, base + 0.3, z, 32);
        [0.2, 0.4].forEach((y) => ring(group, 0.2, 0.012, rim, x, base + y, z));
        ring(group, 0.195, 0.014, rim, x, base + 0.6, z);
        ring(group, 0.195, 0.014, rim, x, base + 0.005, z);
        cylinder(group, 0.03, 0.03, 0.02, rim, x - 0.1, base + 0.61, z - 0.05, 12);
        cylinder(group, 0.018, 0.018, 0.02, rim, x + 0.11, base + 0.61, z + 0.04, 12);
        if (index === 2) decal(group, 0.18, 0.18, hazardTexture(), x, base + 0.3, z + 0.203);
    });
};

/** A 19-inch rack with a perforated door, servers glowing through it, side panels and casters. */
const buildRack = (group, color) => {
    const frame = mat(color, { roughness: 0.45, metalness: 0.45 });
    const [w, d, h] = [0.6, 0.62, 1.8];
    box(group, -w / 2, 0.1, -d / 2, -w / 2 + 0.02, h, d / 2, frame);
    box(group, w / 2 - 0.02, 0.1, -d / 2, w / 2, h, d / 2, frame);
    box(group, -w / 2, h - 0.04, -d / 2, w / 2, h, d / 2, frame);
    box(group, -w / 2, 0.1, -d / 2, w / 2, 0.14, d / 2, frame);
    box(group, -w / 2, 0.1, -d / 2, w / 2, h, -d / 2 + 0.02, frame);
    box(group, -0.12, h, -0.12, 0.12, h + 0.015, 0.12, mat(0xffffff, { map: ventTexture() }));
    [[-0.24, -0.25], [0.24, -0.25], [-0.24, 0.25], [0.24, 0.25]].forEach(([x, z]) => caster(group, x, z));
    const server = mat(0x2a2e33, { roughness: 0.5, metalness: 0.4 });
    const ledColors = [0x30d158, 0x30d158, 0xffb340, 0x30d158, 0x64d2ff];
    for (let unit = 0; unit < 9; unit++) {
        const y = 0.22 + unit * 0.17;
        box(group, -w / 2 + 0.03, y, -d / 2 + 0.05, w / 2 - 0.03, y + 0.12, d / 2 - 0.06, server);
        box(group, -w / 2 + 0.05, y + 0.02, d / 2 - 0.06, -w / 2 + 0.25, y + 0.1, d / 2 - 0.055, mat(0x101215), false);
        [0, 1, 2].forEach((k) => box(group, w / 2 - 0.12 + k * 0.025, y + 0.05, d / 2 - 0.058, w / 2 - 0.11 + k * 0.025, y + 0.06, d / 2 - 0.05, glow(ledColors[(unit + k) % ledColors.length], 2.4), false));
    }
    // Smoked glass door in a thin frame, so the servers and their lights show through.
    box(group, -w / 2 + 0.02, 0.16, d / 2 - 0.004, w / 2 - 0.02, h - 0.06, d / 2 + 0.004, new THREE.MeshPhysicalMaterial({ color: 0x3a4652, roughness: 0.08, metalness: 0.2, transparent: true, opacity: 0.38 }), false);
    [[-w / 2 + 0.02, -w / 2 + 0.05], [w / 2 - 0.05, w / 2 - 0.02]].forEach(([x0, x1]) => box(group, x0, 0.14, d / 2, x1, h - 0.04, d / 2 + 0.012, frame));
    box(group, -w / 2 + 0.02, h - 0.08, d / 2, w / 2 - 0.02, h - 0.04, d / 2 + 0.012, frame);
    box(group, -w / 2 + 0.02, 0.14, d / 2, w / 2 - 0.02, 0.18, d / 2 + 0.012, frame);
    box(group, w / 2 - 0.06, 0.85, d / 2, w / 2 - 0.04, 1.1, d / 2 + 0.03, chrome());
};

/** A red extinguisher on a floor stand with its hose, gauge and a sign on a post so it can be found across the room. */
const buildExtinguisher = (group, color) => {
    const red = mat(color, { roughness: 0.28, metalness: 0.15 });
    box(group, -0.17, 0, -0.26, 0.17, 0.05, 0.17, blackPlastic());
    box(group, -0.15, 0.05, -0.15, 0.15, 0.06, 0.15, mat(0x34373b, { roughness: 0.7 }), false);
    lathe(group, [[0, 0], [0.11, 0], [0.115, 0.02], [0.115, 0.5], [0.1, 0.56], [0.06, 0.6], [0.035, 0.61]], red, 0, 0.06, 0);
    const band = new THREE.Mesh(new THREE.CylinderGeometry(0.1165, 0.1165, 0.14, 32, 1, true, -Math.PI * 0.45, Math.PI * 0.9), new THREE.MeshStandardMaterial({ map: extinguisherBandTexture(), roughness: 0.6 }));
    band.position.set(0, 0.36, 0);
    group.add(band);
    cylinder(group, 0.035, 0.04, 0.07, blackPlastic(), 0, 0.7, 0, 16);
    const lever = box(group, -0.02, 0.74, -0.015, 0.16, 0.755, 0.015, chrome());
    lever.rotation.z = 0.15;
    box(group, -0.02, 0.715, -0.015, 0.13, 0.725, 0.015, chrome());
    const gauge = cylinder(group, 0.024, 0.024, 0.012, mat(0xffffff, { roughness: 0.3 }), 0, 0.71, 0.04, 20);
    gauge.rotation.x = Math.PI / 2;
    box(group, -0.012, 0.712, 0.046, 0.012, 0.716, 0.047, mat(0x30d158), false);
    tube(group, [[0.03, 0.69, 0.02], [0.09, 0.62, 0.08], [0.13, 0.4, 0.09], [0.125, 0.2, 0.06]], 0.011, blackPlastic());
    cylinder(group, 0.02, 0.012, 0.07, blackPlastic(), 0.125, 0.17, 0.06, 12);
    // Sign post behind the stand.
    cylinder(group, 0.015, 0.015, 1.45, steel(), 0, 0.775, -0.22, 12);
    box(group, -0.13, 1.42, -0.215, 0.13, 1.74, -0.2, mat(0xd7261e, { roughness: 0.5 }));
    decal(group, 0.24, 0.3, extinguisherSignTexture(), 0, 1.58, -0.199);
};

/** A teaching lab bench: black epoxy top, white base units with drawers, a reagent shelf, an instrument and a stool. */
const buildBench = (group, color) => {
    const [w, d, top] = [1.1, 0.62, 0.9];
    const carcass = whiteLaminate();
    const front = mat(0xe9ebec, { roughness: 0.4 });
    box(group, -w / 2 + 0.03, 0, -d / 2 + 0.02, w / 2 - 0.03, 0.08, d / 2 - 0.05, blackPlastic());
    box(group, -w / 2 + 0.01, 0.08, -d / 2, w / 2 - 0.01, top - 0.035, d / 2 - 0.03, carcass);
    // Two door units and a drawer stack, with recessed lines and chrome pulls.
    const columns = [[-w / 2 + 0.02, -0.17], [-0.17, 0.17], [0.17, w / 2 - 0.02]];
    columns.forEach(([x0, x1], column) => {
        const face = d / 2 - 0.03;
        if (column === 1) {
            [[0.1, 0.36], [0.38, 0.6], [0.62, top - 0.05]].forEach(([y0, y1]) => {
                box(group, x0 + 0.01, y0, face, x1 - 0.01, y1, face + 0.012, front);
                box(group, (x0 + x1) / 2 - 0.06, y1 - 0.06, face + 0.012, (x0 + x1) / 2 + 0.06, y1 - 0.045, face + 0.03, chrome());
            });
        } else {
            box(group, x0 + 0.01, 0.1, face, x1 - 0.01, top - 0.05, face + 0.012, front);
            const pullX = column === 0 ? x1 - 0.05 : x0 + 0.05;
            box(group, pullX - 0.008, 0.55, face + 0.012, pullX + 0.008, 0.75, face + 0.03, chrome());
        }
    });
    box(group, -w / 2, top - 0.035, -d / 2, w / 2, top + 0.005, d / 2, epoxyTop());
    box(group, -w / 2, top + 0.005, -d / 2, w / 2, top + 0.1, -d / 2 + 0.02, epoxyTop());
    // Reagent shelf on two posts.
    [-w / 2 + 0.06, w / 2 - 0.06].forEach((x) => cylinder(group, 0.012, 0.012, 0.55, steel(), x, top + 0.28, -d / 2 + 0.1, 12));
    box(group, -w / 2 + 0.04, top + 0.5, -d / 2 + 0.03, w / 2 - 0.04, top + 0.515, -d / 2 + 0.2, new THREE.MeshPhysicalMaterial({ color: 0xdfeef2, roughness: 0.05, transparent: true, opacity: 0.45 }));
    [[-0.42, 0x7a4a1f], [-0.32, 0xf2f2f2], [-0.22, 0x7a4a1f], [0.2, 0xf2f2f2], [0.3, 0x2f6fd6], [0.4, 0x7a4a1f]].forEach(([x, glass], index) => {
        bottle(group, x, -d / 2 + 0.115, top + 0.515, glass, 0.16 + (index % 2) * 0.04, 0.035);
    });
    // Instrument in the asset's own colour, with a lit display and two knobs.
    softBox(group, 0.38, 0.22, 0.3, 0.025, mat(color, { roughness: 0.4, metalness: 0.2 }), 0.18, top + 0.115, 0.02);
    const display = new THREE.Mesh(new THREE.PlaneGeometry(0.16, 0.09), new THREE.MeshStandardMaterial({ map: screenTexture(), emissive: 0xffffff, emissiveMap: screenTexture(), emissiveIntensity: 0.9 }));
    display.position.set(0.12, top + 0.13, 0.171);
    group.add(display);
    [0.27, 0.32].forEach((x) => {
        const knob = cylinder(group, 0.014, 0.014, 0.02, blackPlastic(), x, top + 0.1, 0.18, 14);
        knob.rotation.x = Math.PI / 2;
    });
    // A beaker and a flask on the bench.
    bottle(group, -0.3, 0.05, top + 0.005, 0xe8f6fb, 0.12, 0.045);
    lathe(group, [[0, 0], [0.07, 0], [0.07, 0.01], [0.02, 0.12], [0.018, 0.17]], new THREE.MeshPhysicalMaterial({ color: 0xe8f6fb, roughness: 0.05, transparent: true, opacity: 0.6 }), -0.12, top + 0.005, 0.08, 24);
    // Stool tucked in front.
    const stoolZ = d / 2 + 0.18;
    softBox(group, 0.34, 0.06, 0.34, 0.03, mat(0x2b2f35, { roughness: 0.7 }), -0.25, 0.66, stoolZ);
    cylinder(group, 0.018, 0.018, 0.5, chrome(), -0.25, 0.4, stoolZ, 12);
    ring(group, 0.13, 0.008, chrome(), -0.25, 0.28, stoolZ);
    [0, 1, 2, 3].forEach((k) => {
        const a = (k / 4) * Math.PI * 2 + Math.PI / 4;
        const leg = box(group, -0.008, 0, -0.008, 0.008, 0.66, 0.008, chrome());
        leg.position.set(-0.25 + Math.cos(a) * 0.12, 0.33, stoolZ + Math.sin(a) * 0.12);
        leg.rotation.set(-Math.sin(a) * 0.12, 0, Math.cos(a) * 0.12);
    });
};

/** A yellow flammable storage cabinet with two doors, a red warning, flame-arrestor vents and a plinth. */
const buildCabinet = (group, color) => {
    const [w, d, h] = [0.86, 0.46, 1.12];
    const body = mat(color, { roughness: 0.42, metalness: 0.25 });
    box(group, -w / 2 + 0.02, 0, -d / 2 + 0.02, w / 2 - 0.02, 0.06, d / 2 - 0.03, blackPlastic());
    box(group, -w / 2, 0.06, -d / 2, w / 2, h, d / 2 - 0.02, body);
    box(group, -w / 2 - 0.005, h - 0.005, -d / 2 - 0.005, w / 2 + 0.005, h + 0.02, d / 2 - 0.015, body);
    const door = mat(new THREE.Color(color).offsetHSL(0, 0, 0.03), { roughness: 0.4, metalness: 0.25 });
    [[-w / 2 + 0.015, -0.006], [0.006, w / 2 - 0.015]].forEach(([x0, x1]) => box(group, x0, 0.08, d / 2 - 0.02, x1, h - 0.02, d / 2, door));
    box(group, -0.03, 0.55, d / 2, -0.012, 0.75, d / 2 + 0.025, chrome());
    box(group, 0.012, 0.55, d / 2, 0.03, 0.75, d / 2 + 0.025, chrome());
    decal(group, 0.32, 0.16, cabinetLabelTexture(), -w / 4, 0.88, d / 2 + 0.002);
    decal(group, 0.32, 0.16, cabinetLabelTexture(), w / 4, 0.88, d / 2 + 0.002);
    decal(group, 0.16, 0.16, hazardTexture(), -w / 4, 0.35, d / 2 + 0.002);
    decal(group, 0.16, 0.16, hazardTexture(), w / 4, 0.35, d / 2 + 0.002);
    [-1, 1].forEach((side) => {
        const vent = cylinder(group, 0.045, 0.045, 0.025, steel(), side * (w / 2 + 0.012), 0.9, 0, 20);
        vent.rotation.z = Math.PI / 2;
    });
};

/** Two gas cylinders chained to a wall bracket, with shoulder colour, collars, brass valves and caps. */
const buildCylinders = (group, color) => {
    const body = mat(color, { roughness: 0.35, metalness: 0.45 });
    const bracket = mat(0x6b737a, { roughness: 0.4, metalness: 0.6 });
    box(group, -0.36, 0.95, -0.2, 0.36, 1.05, -0.17, bracket);
    box(group, -0.36, 0.45, -0.2, 0.36, 0.55, -0.17, bracket);
    [-0.17, 0.17].forEach((x, index) => {
        lathe(group, [[0, 0], [0.12, 0], [0.13, 0.03], [0.13, 1.1], [0.1, 1.2], [0.045, 1.25], [0.03, 1.27]], body, x, 0, 0);
        cylinder(group, 0.132, 0.132, 0.07, mat(0xf2f2ef, { roughness: 0.5 }), x, 1.04, 0, 32);
        cylinder(group, 0.022, 0.022, 0.08, brass(), x, 1.31, 0, 12);
        const outlet = cylinder(group, 0.012, 0.012, 0.06, brass(), x + 0.03, 1.32, 0, 10);
        outlet.rotation.z = Math.PI / 2;
        lathe(group, [[0, 0], [0.06, 0], [0.065, 0.06], [0.05, 0.12], [0, 0.13]], mat(index ? 0x6b737a : 0x2b2f35, { roughness: 0.4, metalness: 0.5 }), x, 1.33, 0, 20);
        // Restraint chains at two heights.
        [0.5, 1.0].forEach((y) => {
            for (let link = 0; link < 7; link++) {
                const angle = Math.PI * (0.05 + link * 0.13);
                const piece = new THREE.Mesh(new THREE.TorusGeometry(0.016, 0.004, 6, 12), steel());
                piece.position.set(x + Math.cos(angle) * 0.145, y, -0.03 + Math.sin(angle) * 0.145 - 0.12);
                piece.rotation.set(Math.PI / 2, 0, angle + (link % 2) * Math.PI / 2);
                group.add(piece);
            }
        });
        const tag = box(group, x - 0.04, 0.75, 0.128, x + 0.04, 0.85, 0.132, mat(0xffffff), false);
        tag.rotation.y = 0;
    });
};

/** A fume hood: base cabinets, black worktop, glass sash in an aluminium frame, lit interior, monitor and duct. */
const buildFumeHood = (group, color) => {
    const [w, d] = [1.1, 0.7];
    const shell = mat(color, { roughness: 0.4, metalness: 0.15 });
    const frame = mat(0xc4c9ce, { roughness: 0.3, metalness: 0.8 });
    box(group, -w / 2 + 0.02, 0, -d / 2 + 0.02, w / 2 - 0.02, 0.08, d / 2 - 0.05, blackPlastic());
    box(group, -w / 2, 0.08, -d / 2, w / 2, 0.86, d / 2 - 0.03, whiteLaminate());
    [[-w / 2 + 0.02, -0.01], [0.01, w / 2 - 0.02]].forEach(([x0, x1], index) => {
        box(group, x0, 0.1, d / 2 - 0.03, x1, 0.84, d / 2 - 0.018, mat(0xe9ebec, { roughness: 0.4 }));
        const pullX = index ? x0 + 0.05 : x1 - 0.05;
        box(group, pullX - 0.008, 0.6, d / 2 - 0.018, pullX + 0.008, 0.78, d / 2, chrome());
    });
    box(group, -w / 2, 0.86, -d / 2, w / 2, 0.9, d / 2, epoxyTop());
    // Hood body.
    box(group, -w / 2, 0.9, -d / 2, -w / 2 + 0.08, 2.1, d / 2 - 0.05, shell);
    box(group, w / 2 - 0.08, 0.9, -d / 2, w / 2, 2.1, d / 2 - 0.05, shell);
    box(group, -w / 2, 0.9, -d / 2, w / 2, 2.1, -d / 2 + 0.05, mat(0xd9dde1, { roughness: 0.6 }));
    box(group, -w / 2, 1.78, -d / 2, w / 2, 2.1, d / 2 - 0.02, shell);
    box(group, -w / 2 + 0.1, 1.74, -d / 2 + 0.08, w / 2 - 0.1, 1.76, -d / 2 + 0.2, glow(0xfff6e5, 1.4), false);
    // Sash raised to working height.
    const glass = new THREE.MeshPhysicalMaterial({ color: 0xcfe8f0, roughness: 0.04, transparent: true, opacity: 0.32, metalness: 0.1 });
    box(group, -w / 2 + 0.08, 1.28, d / 2 - 0.06, w / 2 - 0.08, 1.78, d / 2 - 0.05, glass, false);
    box(group, -w / 2 + 0.08, 1.26, d / 2 - 0.07, w / 2 - 0.08, 1.3, d / 2 - 0.03, frame);
    box(group, -0.15, 1.24, d / 2 - 0.03, 0.15, 1.26, d / 2 - 0.01, frame);
    // Airflow monitor on the right post.
    box(group, w / 2 - 0.075, 1.45, d / 2 - 0.05, w / 2 - 0.005, 1.6, d / 2 - 0.04, mat(0x2b2f35));
    box(group, w / 2 - 0.068, 1.5, d / 2 - 0.039, w / 2 - 0.012, 1.57, d / 2 - 0.038, glow(0x30d158, 1.2), false);
    // A few things inside.
    bottle(group, -0.25, -0.1, 0.9, 0x7a4a1f, 0.22, 0.045);
    bottle(group, -0.12, -0.15, 0.9, 0xf2f2f2, 0.18, 0.04);
    cylinder(group, 0.09, 0.09, 0.03, mat(0xdfe3e6, { roughness: 0.3, metalness: 0.6 }), 0.2, 0.915, -0.05, 24);
    // Exhaust duct.
    cylinder(group, 0.13, 0.13, 0.5, steel(), 0, 2.35, -0.1, 28);
    ring(group, 0.135, 0.01, steel(), 0, 2.2, -0.1);
};

/** A pedal bin with a hinged lid, foot pedal and a waste label. */
const buildBin = (group, color) => {
    const body = mat(color, { roughness: 0.5, metalness: 0.1 });
    lathe(group, [[0, 0], [0.18, 0], [0.19, 0.02], [0.23, 0.6], [0.235, 0.62]], body, 0, 0, 0);
    const lid = lathe(group, [[0, 0.03], [0.21, 0.03], [0.245, 0.01], [0.245, 0]], mat(new THREE.Color(color).multiplyScalar(0.72), { roughness: 0.45 }), 0, 0.62, 0);
    lid.rotation.x = -0.12;
    box(group, -0.08, 0.02, 0.17, 0.08, 0.045, 0.27, blackPlastic());
    box(group, -0.03, 0.04, 0.16, 0.03, 0.12, 0.19, blackPlastic());
    // The body widens upwards, so the label follows it just outside the surface.
    const label = new THREE.Mesh(new THREE.CylinderGeometry(0.2235, 0.2155, 0.12, 32, 1, true, -Math.PI * 0.25, Math.PI * 0.5), new THREE.MeshStandardMaterial({ map: canvasTexture('waste', [256, 64], (g, w, h) => {
        g.fillStyle = '#ffffff';
        g.fillRect(0, 0, w, h);
        textCentered(g, 'WASTE', w / 2, h / 2 + 2, `900 ${h * 0.6}px Arial, sans-serif`, '#1c1c1e');
    }), roughness: 0.6 }));
    label.position.set(0, 0.4, 0);
    group.add(label);
};

/** A benchtop instrument on a two-shelf steel trolley. */
const buildEquipment = (group, color) => {
    const [w, d] = [0.7, 0.5];
    const frame = steel();
    [[-1, -1], [1, -1], [-1, 1], [1, 1]].forEach(([sx, sz]) => {
        cylinder(group, 0.014, 0.014, 0.82, frame, sx * (w / 2 - 0.03), 0.51, sz * (d / 2 - 0.03), 12);
        caster(group, sx * (w / 2 - 0.03), sz * (d / 2 - 0.03));
    });
    [0.25, 0.9].forEach((y) => box(group, -w / 2, y, -d / 2, w / 2, y + 0.02, d / 2, frame));
    softBox(group, 0.5, 0.3, 0.38, 0.03, mat(color, { roughness: 0.4, metalness: 0.25 }), 0, 1.07, 0);
    const display = new THREE.Mesh(new THREE.PlaneGeometry(0.2, 0.12), new THREE.MeshStandardMaterial({ map: screenTexture(), emissive: 0xffffff, emissiveMap: screenTexture(), emissiveIntensity: 0.9 }));
    display.position.set(-0.08, 1.1, 0.191);
    group.add(display);
    [0.08, 0.15].forEach((x) => {
        const knob = cylinder(group, 0.018, 0.018, 0.02, blackPlastic(), x, 1.08, 0.2, 14);
        knob.rotation.x = Math.PI / 2;
    });
    box(group, 0.16, 1.15, 0.19, 0.2, 1.17, 0.195, glow(0x30d158, 2), false);
    box(group, -0.2, 0.27, -0.15, 0.1, 0.4, 0.12, mat(0xf2f2ef, { roughness: 0.6 }));
};

/** A cat sitting on the floor, for a lab animal: body, head, ears, tail and green eyes. */
const buildAnimal = (parent, color) => {
    // Drawn a little larger than life so it can be picked out in a room drawn 10 m across.
    const group = new THREE.Group();
    group.scale.setScalar(1.7);
    parent.add(group);
    const fur = mat(color, { roughness: 0.95 });
    const dark = mat(new THREE.Color(color).multiplyScalar(0.55), { roughness: 0.95 });
    const ball = (radius, material, x, y, z, sx = 1, sy = 1, sz = 1) => {
        const mesh = new THREE.Mesh(new THREE.SphereGeometry(radius, 24, 16), material);
        mesh.position.set(x, y, z);
        mesh.scale.set(sx, sy, sz);
        mesh.castShadow = true;
        group.add(mesh);
        return mesh;
    };
    ball(0.16, fur, 0, 0.17, -0.03, 0.85, 1.05, 1.1); // body
    ball(0.07, fur, -0.07, 0.05, 0.13, 1, 0.7, 1.2); // front paws
    ball(0.07, fur, 0.07, 0.05, 0.13, 1, 0.7, 1.2);
    ball(0.11, fur, 0, 0.4, 0.05, 1.05, 0.95, 1); // head
    ball(0.045, mat(0xf3e6d8, { roughness: 0.9 }), 0, 0.37, 0.14, 1.2, 0.8, 0.7); // muzzle
    ball(0.012, mat(0xe58a9a, { roughness: 0.6 }), 0, 0.39, 0.165); // nose
    [-1, 1].forEach((side) => {
        const ear = new THREE.Mesh(new THREE.ConeGeometry(0.04, 0.08, 4), dark);
        ear.position.set(side * 0.06, 0.51, 0.04);
        ear.rotation.z = -side * 0.25;
        ear.castShadow = true;
        group.add(ear);
        ball(0.016, glow(0x7bdc5a, 0.6), side * 0.04, 0.42, 0.145, 1, 1.2, 0.6); // eye
    });
    // Tail curls round the side on the floor.
    const tail = new THREE.Mesh(new THREE.TorusGeometry(0.13, 0.025, 10, 24, Math.PI * 1.2), dark);
    tail.rotation.x = Math.PI / 2;
    tail.position.set(0.02, 0.03, -0.02);
    tail.castShadow = true;
    group.add(tail);
};

export const ASSET_SHAPE_BUILDERS = {
    drum: buildDrums,
    rack: buildRack,
    extinguisher: buildExtinguisher,
    bench: buildBench,
    cabinet: buildCabinet,
    cylinder: buildCylinders,
    fume_hood: buildFumeHood,
    bin: buildBin,
    box: buildEquipment,
    animal: buildAnimal,
};

/** The SafeLab sensor node: a white enclosure with a smoke chamber and status light, on a slim stand. */
export const buildSensorNode = (group, alerting) => {
    const white = mat(0xf5f6f4, { roughness: 0.5 });
    cylinder(group, 0.12, 0.13, 0.02, mat(0x8e959b, { roughness: 0.4, metalness: 0.6 }), 0, -1.36, 0, 24);
    cylinder(group, 0.012, 0.012, 1.3, mat(0xb9bec4, { roughness: 0.3, metalness: 0.8 }), 0, -0.7, 0, 10);
    softBox(group, 0.2, 0.12, 0.08, 0.015, white, 0, 0, 0);
    decal(group, 0.12, 0.06, ventTexture(), -0.02, 0, 0.0405);
    lathe(group, [[0, 0], [0.06, 0], [0.06, 0.02], [0.045, 0.05], [0, 0.055]], white, 0, 0.06, 0, 24);
    box(group, 0.065, 0.02, 0.04, 0.08, 0.035, 0.042, glow(alerting ? 0xff3b30 : 0x30d158, 3), false);
    cylinder(group, 0.004, 0.004, 0.12, blackPlastic(), -0.085, 0.11, -0.02, 8);
};

/** Image-based light from a neutral studio room, so metal, glass and lacquer pick up soft reflections. */
export const applyRoomLighting = (renderer, scene, intensity = 0.35) => {
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 0.98;
    const generator = new THREE.PMREMGenerator(renderer);
    scene.environment = generator.fromScene(new RoomEnvironment(), 0.04).texture;
    scene.environmentIntensity = intensity;
    generator.dispose();
};

// ---- Wall dressing -----------------------------------------------------------------------------------------------
// Everyday things on a lab's walls, so a room reads as a furnished space and not an empty box. They are scenery only:
// nothing here is a safety item, so a whiteboard is never mistaken for an extinguisher sign or a call point.
// Each builder hangs on a wall whose inside face is z = 0, facing +z, centred on x = 0, with heights from the floor.

const whiteboardTexture = () => canvasTexture('whiteboard', [512, 288], (g, w, h) => {
    g.fillStyle = '#fbfcfc';
    g.fillRect(0, 0, w, h);
    g.lineCap = 'round';
    g.lineWidth = 5;
    g.strokeStyle = 'rgba(32, 92, 168, 0.55)';
    [[0.08, 0.18, 0.42], [0.08, 0.3, 0.3], [0.08, 0.42, 0.36]].forEach(([x, y, len]) => {
        g.beginPath();
        g.moveTo(w * x, h * y);
        for (let step = 1; step <= 12; step++) g.lineTo(w * (x + (len * step) / 12), h * y + Math.sin(step * 1.7) * 3);
        g.stroke();
    });
    g.strokeStyle = 'rgba(196, 40, 40, 0.5)';
    g.strokeRect(w * 0.58, h * 0.16, w * 0.3, h * 0.34);
    g.beginPath();
    g.moveTo(w * 0.58, h * 0.33);
    g.lineTo(w * 0.88, h * 0.33);
    g.stroke();
    g.strokeStyle = 'rgba(40, 140, 80, 0.5)';
    g.beginPath();
    g.moveTo(w * 0.1, h * 0.75);
    g.bezierCurveTo(w * 0.25, h * 0.55, w * 0.35, h * 0.9, w * 0.5, h * 0.68);
    g.stroke();
});

const corkTexture = () => canvasTexture('cork', [384, 256], (g, w, h) => {
    g.fillStyle = '#c99c6b';
    g.fillRect(0, 0, w, h);
    for (let index = 0; index < 1400; index++) {
        const value = Math.sin(index * 12.9898) * 43758.5453;
        const r = value - Math.floor(value);
        g.fillStyle = `rgba(${r > 0.5 ? '120, 80, 40' : '235, 205, 160'}, 0.35)`;
        g.fillRect(((index * 37) % w), ((index * 61) % h), 2, 2);
    }
    // Pinned notices, a timetable and two sticky notes.
    [[0.06, 0.1, 0.26, 0.5, '#ffffff'], [0.38, 0.08, 0.24, 0.38, '#f4f8ff'], [0.68, 0.14, 0.26, 0.34, '#ffffff'], [0.4, 0.56, 0.18, 0.3, '#ffe16b'], [0.66, 0.58, 0.16, 0.26, '#9fe0c0'], [0.08, 0.66, 0.24, 0.26, '#ffffff']].forEach(([x, y, pw, ph, colour], index) => {
        g.fillStyle = 'rgba(0, 0, 0, 0.18)';
        g.fillRect(w * x + 3, h * y + 4, w * pw, h * ph);
        g.fillStyle = colour;
        g.fillRect(w * x, h * y, w * pw, h * ph);
        g.fillStyle = 'rgba(60, 66, 72, 0.45)';
        for (let line = 0; line < 4; line++) g.fillRect(w * (x + 0.02), h * (y + 0.07 + line * ph / 5), w * (pw - 0.05) * (line === 3 ? 0.6 : 1), 2);
        g.fillStyle = ['#d93a3a', '#2f6fd6', '#18a058'][index % 3];
        g.beginPath();
        g.arc(w * (x + pw / 2), h * y + 5, 5, 0, Math.PI * 2);
        g.fill();
    });
});

const clockFaceTexture = () => canvasTexture('clock-face', 256, (g, s) => {
    g.fillStyle = '#ffffff';
    g.fillRect(0, 0, s, s);
    g.translate(s / 2, s / 2);
    for (let tick = 0; tick < 12; tick++) {
        g.save();
        g.rotate((tick / 12) * Math.PI * 2);
        g.fillStyle = '#23272b';
        g.fillRect(-3, -s * 0.44, 6, tick % 3 ? 14 : 26);
        g.restore();
    }
    g.lineCap = 'round';
    [[-0.9, 0.24, 9], [1.2, 0.36, 6]].forEach(([angle, length, width]) => {
        g.strokeStyle = '#23272b';
        g.lineWidth = width;
        g.beginPath();
        g.moveTo(0, 0);
        g.lineTo(Math.sin(angle) * s * length, -Math.cos(angle) * s * length);
        g.stroke();
    });
    g.strokeStyle = '#d93a3a';
    g.lineWidth = 3;
    g.beginPath();
    g.moveTo(0, 0);
    g.lineTo(Math.sin(2.6) * s * 0.4, -Math.cos(2.6) * s * 0.4);
    g.stroke();
});

const SPINE_COLOURS = [0x2f6fd6, 0xe0a526, 0x18a058, 0xd93a3a, 0x6c5ce7, 0xf2f2ef, 0x23272b, 0x14a6a0];

/** A whiteboard with an aluminium frame and a marker tray. 1.8 m wide. */
const buildWhiteboard = (group) => {
    const frame = mat(0xc4c9ce, { roughness: 0.3, metalness: 0.8 });
    box(group, -0.92, 1.12, 0, 0.92, 2.06, 0.03, frame);
    decal(group, 1.8, 0.92, whiteboardTexture(), 0, 1.59, 0.032);
    box(group, -0.7, 1.1, 0, 0.7, 1.12, 0.08, frame);
    [[-0.5, 0x2f6fd6], [-0.4, 0xd93a3a], [-0.32, 0x23272b]].forEach(([x, colour]) => {
        const pen = cylinder(group, 0.009, 0.009, 0.12, mat(colour, { roughness: 0.5 }), x, 1.132, 0.05, 10);
        pen.rotation.z = Math.PI / 2;
    });
};

/** A cork notice board with pinned sheets. 1.2 m wide. */
const buildNoticeBoard = (group) => {
    const timber = mat(0x8a6a48, { roughness: 0.6 });
    box(group, -0.62, 1.16, 0, 0.62, 1.96, 0.035, timber);
    decal(group, 1.16, 0.72, corkTexture(), 0, 1.56, 0.037);
};

/** A wall shelf of ring binders and box files in mixed colours. 1.4 m wide. */
const buildBinderShelf = (group) => {
    const board = whiteLaminate();
    [1.38, 1.84].forEach((y, row) => {
        box(group, -0.7, y - 0.025, 0, 0.7, y, 0.3, board);
        [-0.62, 0.62].forEach((x) => box(group, x - 0.01, y - 0.12, 0, x + 0.01, y - 0.025, 0.2, steel()));
        let x = -0.64;
        let index = row * 3;
        while (x < (row ? 0.2 : 0.6)) {
            const width = 0.05 + ((index * 7) % 3) * 0.015;
            const height = 0.26 + ((index * 5) % 4) * 0.02;
            const binder = box(group, x, y, 0.04, x + width - 0.005, y + height, 0.27, mat(SPINE_COLOURS[index % SPINE_COLOURS.length], { roughness: 0.55 }));
            if (index % 9 === 8) binder.rotation.z = -0.18;
            x += width;
            index++;
        }
        if (row) {
            // A plant at the end of the top shelf.
            cylinder(group, 0.07, 0.055, 0.12, mat(0xf2f2ef, { roughness: 0.5 }), 0.48, y + 0.06, 0.15, 18);
            [0, 1, 2, 3, 4].forEach((leaf) => {
                const sphere = new THREE.Mesh(new THREE.SphereGeometry(0.07, 10, 8), mat(leaf % 2 ? 0x2f8f4e : 0x3fae5f, { roughness: 0.7 }));
                sphere.position.set(0.48 + Math.cos(leaf * 1.3) * 0.06, y + 0.17 + (leaf % 3) * 0.04, 0.15 + Math.sin(leaf * 1.3) * 0.05);
                group.add(shade(sphere));
            });
        }
    });
};

/** A run of white wall cupboards with slim black pulls. 1.8 m wide. */
const buildWallCupboards = (group) => {
    const carcass = whiteLaminate();
    const door = mat(0xeef0f0, { roughness: 0.35 });
    box(group, -0.9, 1.5, 0, 0.9, 2.2, 0.34, carcass);
    [-0.6, 0, 0.6].forEach((x) => {
        box(group, x - 0.29, 1.52, 0.34, x + 0.29, 2.18, 0.355, door);
        box(group, x + 0.2, 1.56, 0.355, x + 0.22, 1.74, 0.375, blackPlastic());
    });
    box(group, -0.9, 1.48, 0.02, 0.9, 1.5, 0.3, glow(0xfff4dc, 1.2), false);
};

/** A split air conditioner high on the wall. 0.95 m wide. */
const buildAirCon = (group, wallHeight) => {
    const y = Math.min(2.05, wallHeight - 0.4);
    softBox(group, 0.95, 0.3, 0.22, 0.05, mat(0xf6f7f6, { roughness: 0.35 }), 0, y, 0.11);
    box(group, -0.42, y - 0.13, 0.12, 0.42, y - 0.1, 0.225, mat(0xd5d9dc, { roughness: 0.4 }));
    box(group, 0.3, y + 0.04, 0.222, 0.38, y + 0.06, 0.224, glow(0x30d158, 2), false);
};

/** A round wall clock. 0.4 m wide. */
const buildClock = (group, wallHeight) => {
    const y = Math.min(2.05, wallHeight - 0.4);
    const rim = cylinder(group, 0.17, 0.17, 0.05, blackPlastic(), 0, y, 0.025, 40);
    rim.rotation.x = Math.PI / 2;
    const face = new THREE.Mesh(new THREE.CircleGeometry(0.15, 40), new THREE.MeshStandardMaterial({ map: clockFaceTexture(), roughness: 0.4 }));
    face.position.set(0, y, 0.052);
    group.add(face);
};

const posterTexture = (variant) => canvasTexture(`poster-${variant}`, [256, 352], (g, w, h) => {
    const [band, title] = [['#2f6fd6', 'LAB RULES'], ['#18a058', 'GOOD PRACTICE']][variant];
    g.fillStyle = '#ffffff';
    g.fillRect(0, 0, w, h);
    g.fillStyle = band;
    g.fillRect(0, 0, w, h * 0.2);
    textCentered(g, title, w / 2, h * 0.1, `800 ${h * 0.065}px Arial, sans-serif`, '#ffffff');
    for (let row = 0; row < 6; row++) {
        g.fillStyle = band;
        g.beginPath();
        g.arc(w * 0.12, h * (0.3 + row * 0.11), 9, 0, Math.PI * 2);
        g.fill();
        g.fillStyle = 'rgba(40, 46, 52, 0.55)';
        g.fillRect(w * 0.2, h * (0.29 + row * 0.11), w * (0.7 - (row % 3) * 0.12), 7);
    }
});

/** Two framed posters side by side. 1.1 m wide. */
const buildPosters = (group) => {
    const frame = blackPlastic();
    [[-0.28, 0], [0.28, 1]].forEach(([x, variant]) => {
        box(group, x - 0.25, 1.2, 0, x + 0.25, 1.9, 0.025, frame);
        decal(group, 0.46, 0.66, posterTexture(variant), x, 1.55, 0.027);
    });
};

/** A wall drying rack with glassware on pegs over a drip tray, as beside a lab sink. 1.0 m wide. */
const buildDryingRack = (group) => {
    const board = mat(0xf2f3f1, { roughness: 0.4 });
    box(group, -0.5, 1.15, 0, 0.5, 1.95, 0.03, board);
    box(group, -0.5, 1.12, 0, 0.5, 1.15, 0.12, steel());
    const glass = new THREE.MeshPhysicalMaterial({ color: 0xdcf0f6, roughness: 0.05, transparent: true, opacity: 0.6 });
    [1.32, 1.56, 1.8].forEach((y, row) => {
        for (let column = 0; column < 6; column++) {
            const x = -0.4 + column * 0.16 + (row % 2) * 0.05;
            const peg = cylinder(group, 0.006, 0.006, 0.1, steel(), x, y, 0.08, 8);
            peg.rotation.x = Math.PI / 2 - 0.35;
            if ((row + column) % 4 === 3) continue;
            const flask = lathe(group, [[0, 0], [0.045, 0], [0.045, 0.012], [0.016, 0.1], [0.014, 0.14]], glass, x, y - 0.12, 0.1, 16);
            flask.rotation.x = Math.PI;
            flask.position.y = y + 0.02;
        }
    });
};

/** The wall dressing, widest first, as [kind, width in metres, builder]. */
export const WALL_DECOR = [
    ['whiteboard', 1.84, buildWhiteboard],
    ['shelf', 1.4, buildBinderShelf],
    ['cupboards', 1.8, buildWallCupboards],
    ['notice', 1.24, buildNoticeBoard],
    ['posters', 1.1, buildPosters],
    ['rack', 1.0, buildDryingRack],
    ['aircon', 0.95, buildAirCon],
    ['clock', 0.34, buildClock],
];

/**
 * A run of fitted lab counter against a wall: white cupboards on a black plinth, a black epoxy top with an upstand, and
 * a sink with a gooseneck tap when asked. Runs along +x from x = 0 for `length` metres, 0.6 m deep.
 */
export const buildCounterRun = (length, withSink = false) => {
    const group = new THREE.Group();
    const [d, top] = [0.6, 0.9];
    const front = mat(0xeef0ef, { roughness: 0.38 });
    box(group, 0, 0, 0.04, length, 0.1, d - 0.06, blackPlastic());
    box(group, 0, 0.1, 0, length, top - 0.035, d - 0.03, whiteLaminate());
    const doors = Math.max(1, Math.round(length / 0.6));
    const doorWidth = length / doors;
    for (let index = 0; index < doors; index++) {
        const x0 = index * doorWidth;
        box(group, x0 + 0.008, 0.12, d - 0.03, x0 + doorWidth - 0.008, top - 0.05, d - 0.015, front);
        const pull = index % 2 ? x0 + 0.06 : x0 + doorWidth - 0.06;
        box(group, pull - 0.008, 0.62, d - 0.015, pull + 0.008, 0.8, d + 0.005, blackPlastic());
    }
    const epoxy = epoxyTop();
    box(group, -0.01, top - 0.035, 0, length + 0.01, top + 0.005, d + 0.02, epoxy);
    box(group, -0.01, top + 0.005, 0, length + 0.01, top + 0.1, 0.02, epoxy);
    if (withSink && length >= 1.4) {
        const x = Math.min(length - 0.5, 0.75);
        box(group, x - 0.25, top + 0.004, 0.14, x + 0.25, top + 0.007, 0.48, steel(), false);
        const tap = tube(group, [[x, top, 0.08], [x, top + 0.32, 0.08], [x, top + 0.36, 0.16], [x, top + 0.3, 0.24]], 0.012, chrome());
        tap.castShadow = true;
    }
    // A few everyday things on the top, spaced along the run.
    for (let x = 0.35; x < length - 0.3; x += 1.1) {
        const pick = Math.round(x * 7) % 3;
        if (pick === 0) bottle(group, x, 0.35, top + 0.005, 0xe8f6fb, 0.14, 0.05);
        else if (pick === 1) box(group, x - 0.12, top + 0.005, 0.15, x + 0.12, top + 0.06, 0.45, mat([0x2f6fd6, 0xe0a526, 0x3a4046][Math.round(x * 3) % 3], { roughness: 0.6 }));
        else cylinder(group, 0.05, 0.05, 0.12, whiteLaminate(), x, top + 0.065, 0.3, 18);
    }
    group.userData.decor = 'counter';
    return group;
};

export const buildWallDecor = (kind, wallHeight = 2.6) => {
    const group = new THREE.Group();
    WALL_DECOR.find(([name]) => name === kind)?.[2](group, wallHeight);
    group.userData.decor = kind;
    return group;
};
