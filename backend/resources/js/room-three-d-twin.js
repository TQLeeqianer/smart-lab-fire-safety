import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import {
    analyseCoverage,
    DANGER_BANDS,
    FIGHTABLE_SQUARE_METRES,
    FIRE_KEEP_OUT_METRES,
    formatSeconds,
    nearestExtinguisher,
    planEvacuation,
    pointInPolygon,
    predictSpread,
    rankByDistance,
    SPREAD_STEPS,
} from './room-safety.js';

const ROOM_SCALE = 10;

// Plan y runs down the image and becomes world z. Shapes are drawn with -y because rotateX(-PI/2) maps shape y to -z,
// which keeps the floor facing up and on the same side as the walls and markers.
const toFloorShape = (polygon) => {
    const shape = new THREE.Shape();
    polygon.forEach(([x, y], index) => index ? shape.lineTo(x * ROOM_SCALE, -y * ROOM_SCALE) : shape.moveTo(x * ROOM_SCALE, -y * ROOM_SCALE));
    shape.closePath();
    return shape;
};

const polygonArea = (polygon) => Math.abs(polygon.reduce((sum, point, index) => {
    const next = polygon[(index + 1) % polygon.length];
    return sum + (point[0] * next[1]) - (next[0] * point[1]);
}, 0) / 2);

export const toRoomLocalPosition = ([x, y], bounds) => [
    Number(((x - bounds.minX) / Math.max(bounds.width, 0.000001)).toFixed(4)),
    Number(((y - bounds.minY) / Math.max(bounds.height, 0.000001)).toFixed(4)),
];

export const calculateOrbitView = (bounds, aspect = 1, verticalFov = 36, padding = 1.08) => {
    const min = bounds?.min;
    const max = bounds?.max;
    if (!Array.isArray(min) || !Array.isArray(max) || min.length < 3 || max.length < 3) {
        return { target: [0, 0.7, 0], distance: 20 };
    }

    const target = min.map((value, index) => (value + max[index]) / 2);
    const size = min.map((value, index) => Math.max(max[index] - value, 0.001));
    const radius = Math.hypot(...size) / 2;
    const verticalRadians = verticalFov * Math.PI / 180;
    const horizontalRadians = 2 * Math.atan(Math.tan(verticalRadians / 2) * Math.max(aspect, 0.1));
    const limitingFov = Math.min(verticalRadians, horizontalRadians);

    return {
        target,
        distance: radius / Math.sin(limitingFov / 2) * padding,
    };
};

export const buildExtrudedRoomGeometry = (boundary, ceilingHeight = 3.2) => {
    if (!Array.isArray(boundary) || boundary.length < 3 || polygonArea(boundary) < 0.000001) {
        return { valid: false, floorGeometry: null, wallSegments: [], ceilingHeight };
    }
    const floorGeometry = new THREE.ShapeGeometry(toFloorShape(boundary));
    floorGeometry.rotateX(-Math.PI / 2);
    const wallSegments = boundary.map((point, index) => {
        const next = boundary[(index + 1) % boundary.length];
        const dx = (next[0] - point[0]) * ROOM_SCALE;
        const dz = (next[1] - point[1]) * ROOM_SCALE;
        return {
            start: [point[0] * ROOM_SCALE, point[1] * ROOM_SCALE],
            end: [next[0] * ROOM_SCALE, next[1] * ROOM_SCALE],
            centre: [(point[0] + next[0]) * ROOM_SCALE / 2, (point[1] + next[1]) * ROOM_SCALE / 2],
            length: Math.hypot(dx, dz),
            rotation: -Math.atan2(dz, dx),
        };
    });
    return { valid: true, floorGeometry, wallSegments, ceilingHeight };
};

export const rendererFallbackState = (webglAvailable, rendererError = null) => webglAvailable && !rendererError
    ? { available: true, title: null, action: null }
    : { available: false, title: '3D unavailable', action: 'Room map' };

export const isWebGLAvailable = () => {
    if (typeof document === 'undefined') return false;
    try {
        const canvas = document.createElement('canvas');
        return Boolean(canvas.getContext('webgl2') || canvas.getContext('webgl'));
    } catch {
        return false;
    }
};

const createZoneMesh = (zone) => {
    const geometry = new THREE.ShapeGeometry(toFloorShape(zone.polygon));
    geometry.rotateX(-Math.PI / 2);
    const critical = ['High', 'Critical'].includes(zone.risk) || zone.type === 'Hazard';
    const mesh = new THREE.Mesh(geometry, new THREE.MeshBasicMaterial({ color: critical ? 0xc64d40 : 0xd79a49, transparent: true, opacity: critical ? 0.3 : 0.16, depthWrite: false }));
    mesh.position.y = 0.055;
    mesh.userData.kind = 'zone';
    mesh.userData.item = zone;
    return mesh;
};

const SHAPE_COLORS = {
    drum: '#2F6FD6',
    rack: '#2B2F38',
    extinguisher: '#D70015',
    bench: '#8F9AA0',
    cabinet: '#C9A227',
    cylinder: '#3A8F5C',
    fume_hood: '#B8C2CC',
    bin: '#5B6168',
    box: '#8F9AA0',
};

const CATEGORY_SHAPES = {
    Chemical: 'drum',
    'Electrical / IT': 'rack',
    'Safety Equipment': 'extinguisher',
    'Laboratory Equipment': 'bench',
};

const surface = (color, options = {}) => new THREE.MeshStandardMaterial({ color, roughness: 0.5, metalness: 0.15, ...options });

const part = (geometry, material, x = 0, y = 0, z = 0) => {
    const mesh = new THREE.Mesh(geometry, material);
    mesh.position.set(x, y, z);
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    return mesh;
};

// Each preset is a small group standing on y = 0 and roughly one plan cell wide, so any type fits the same marker spot.
const ASSET_SHAPE_BUILDERS = {
    drum: (color) => [[-0.2, -0.12], [0.2, -0.12], [0, 0.2]].flatMap(([x, z]) => [
        part(new THREE.CylinderGeometry(0.18, 0.18, 0.56, 24), surface(color, { metalness: 0.35 }), x, 0.28, z),
        part(new THREE.CylinderGeometry(0.185, 0.185, 0.04, 24), surface(0x26323a), x, 0.58, z),
    ]),
    rack: (color) => [
        part(new THREE.BoxGeometry(0.62, 1.7, 0.52), surface(color, { roughness: 0.4, metalness: 0.4 }), 0, 0.85, 0),
        ...[0, 1, 2, 3, 4, 5].map((row) => part(new THREE.BoxGeometry(0.05, 0.05, 0.02), new THREE.MeshBasicMaterial({ color: 0x30d158 }), 0.2, 0.35 + row * 0.24, 0.27)),
    ],
    extinguisher: (color) => [
        part(new THREE.CylinderGeometry(0.11, 0.12, 0.6, 20), surface(color, { roughness: 0.3, metalness: 0.2 }), 0, 0.3, 0),
        part(new THREE.CylinderGeometry(0.05, 0.08, 0.1, 16), surface(0x1c1c1e), 0, 0.65, 0),
        part(new THREE.BoxGeometry(0.2, 0.04, 0.05), surface(0x1c1c1e), 0.07, 0.71, 0),
    ],
    bench: (color) => [
        part(new THREE.BoxGeometry(1.1, 0.06, 0.56), surface(0xe7e9ec), 0, 0.76, 0),
        ...[[-0.5, -0.23], [0.5, -0.23], [-0.5, 0.23], [0.5, 0.23]].map(([x, z]) => part(new THREE.BoxGeometry(0.05, 0.73, 0.05), surface(0x6b737a), x, 0.37, z)),
        part(new THREE.BoxGeometry(0.42, 0.3, 0.36), surface(color, { metalness: 0.25 }), 0.12, 0.94, 0),
        part(new THREE.BoxGeometry(0.26, 0.08, 0.24), surface(0x344851), 0.12, 1.13, 0),
    ],
    cabinet: (color) => [
        part(new THREE.BoxGeometry(0.82, 1.4, 0.46), surface(color, { roughness: 0.45 }), 0, 0.7, 0),
        part(new THREE.BoxGeometry(0.012, 1.3, 0.01), surface(0x1c1c1e), 0, 0.7, 0.235),
        ...[-0.06, 0.06].map((x) => part(new THREE.BoxGeometry(0.02, 0.16, 0.03), surface(0xd1d5db, { metalness: 0.6 }), x, 0.75, 0.245)),
    ],
    cylinder: (color) => [-0.15, 0.15].flatMap((x) => [
        part(new THREE.CylinderGeometry(0.13, 0.13, 1.05, 20), surface(color, { metalness: 0.3 }), x, 0.525, 0),
        part(new THREE.SphereGeometry(0.13, 20, 10, 0, Math.PI * 2, 0, Math.PI / 2), surface(color, { metalness: 0.3 }), x, 1.05, 0),
        part(new THREE.CylinderGeometry(0.04, 0.04, 0.12, 12), surface(0x9aa1a8, { metalness: 0.7 }), x, 1.22, 0),
    ]),
    fume_hood: (color) => [
        part(new THREE.BoxGeometry(1.1, 0.85, 0.62), surface(color), 0, 0.425, 0),
        part(new THREE.BoxGeometry(1.1, 0.75, 0.04), surface(0x9fd3ea, { transparent: true, opacity: 0.45, roughness: 0.1 }), 0, 1.23, 0.24),
        part(new THREE.BoxGeometry(0.06, 0.75, 0.6), surface(color), -0.52, 1.23, 0),
        part(new THREE.BoxGeometry(0.06, 0.75, 0.6), surface(color), 0.52, 1.23, 0),
        part(new THREE.BoxGeometry(1.1, 0.24, 0.62), surface(color), 0, 1.72, 0),
    ],
    bin: (color) => [
        part(new THREE.CylinderGeometry(0.24, 0.2, 0.62, 24), surface(color, { roughness: 0.6 }), 0, 0.31, 0),
        part(new THREE.CylinderGeometry(0.265, 0.265, 0.05, 24), surface(new THREE.Color(color).multiplyScalar(0.7)), 0, 0.645, 0),
    ],
    box: (color) => [
        part(new THREE.BoxGeometry(0.55, 0.62, 0.48), surface(color, { roughness: 0.45, metalness: 0.25 }), 0, 0.31, 0),
        part(new THREE.BoxGeometry(0.35, 0.12, 0.32), surface(0x344851, { roughness: 0.35 }), 0, 0.68, 0),
    ],
};

export const ASSET_SHAPES = Object.keys(ASSET_SHAPE_BUILDERS);

// A saved appearance wins; older payloads and unknown shapes fall back to the category default, then a generic box.
export const resolveAssetAppearance = (asset) => {
    const saved = asset?.appearance;
    if (saved && ASSET_SHAPE_BUILDERS[saved.shape]) {
        return { shape: saved.shape, color: /^#[0-9a-f]{6}$/i.test(saved.color || '') ? saved.color : SHAPE_COLORS[saved.shape] };
    }
    const shape = CATEGORY_SHAPES[asset?.category] || 'box';
    return { shape, color: SHAPE_COLORS[shape] };
};

export const buildAssetShape = (shape, color) => {
    const group = new THREE.Group();
    group.add(...(ASSET_SHAPE_BUILDERS[shape] || ASSET_SHAPE_BUILDERS.box)(color || SHAPE_COLORS[shape] || SHAPE_COLORS.box));
    return group;
};

const createAsset = (asset, affected) => {
    const { shape, color } = resolveAssetAppearance(asset);
    const group = buildAssetShape(shape, color);
    if (affected) {
        // Keep the shape recognisable and make it glow red instead of repainting it.
        group.traverse((child) => {
            if (child.material?.emissive) {
                child.material = child.material.clone();
                child.material.emissive.setHex(0xd70015);
                child.material.emissiveIntensity = 0.45;
            }
        });
        const ring = new THREE.Mesh(new THREE.RingGeometry(0.62, 0.74, 40), new THREE.MeshBasicMaterial({ color: 0xff3b30, transparent: true, opacity: 0.85, side: THREE.DoubleSide, depthWrite: false }));
        ring.rotation.x = -Math.PI / 2;
        ring.position.y = 0.03;
        group.add(ring);
        group.userData.alertRing = ring;
    }
    group.position.set(asset.position[0] * ROOM_SCALE, 0.08, asset.position[1] * ROOM_SCALE);
    group.userData.kind = 'asset';
    group.userData.item = asset;
    group.userData.affected = affected;
    group.traverse((child) => { child.userData.selectRoot = group; });
    return group;
};

const createFireColumn = (position) => {
    const group = new THREE.Group();
    const glow = new THREE.Mesh(new THREE.CircleGeometry(1.15, 40), new THREE.MeshBasicMaterial({ color: 0xff3b30, transparent: true, opacity: 0.32, depthWrite: false }));
    glow.rotation.x = -Math.PI / 2;
    glow.position.y = 0.04;
    const column = new THREE.Mesh(new THREE.CylinderGeometry(0.3, 0.5, 2.5, 28, 1, true), new THREE.MeshBasicMaterial({ color: 0xff6a3d, transparent: true, opacity: 0.24, side: THREE.DoubleSide, depthWrite: false }));
    column.position.y = 1.25;
    const outer = new THREE.Mesh(new THREE.ConeGeometry(0.3, 0.95, 20), new THREE.MeshBasicMaterial({ color: 0xff8a1f, transparent: true, opacity: 0.9 }));
    outer.position.y = 0.5;
    const inner = new THREE.Mesh(new THREE.ConeGeometry(0.15, 0.55, 16), new THREE.MeshBasicMaterial({ color: 0xffe08a }));
    inner.position.y = 0.32;
    const light = new THREE.PointLight(0xff5a2a, 7, 7, 1.6);
    light.position.y = 1.1;
    group.add(glow, column, outer, inner, light);
    group.position.set(position[0] * ROOM_SCALE, 0.08, position[1] * ROOM_SCALE);
    group.userData.flame = { glow, outer, inner, light };
    return group;
};

// A flame on an item the spreading fire has reached. No light of its own, so many can burn without slowing the view.
const createSmallFlame = (position) => {
    const group = new THREE.Group();
    const outer = new THREE.Mesh(new THREE.ConeGeometry(0.2, 0.7, 16), new THREE.MeshBasicMaterial({ color: 0xff8a1f, transparent: true, opacity: 0.9 }));
    outer.position.y = 0.95;
    const inner = new THREE.Mesh(new THREE.ConeGeometry(0.1, 0.4, 12), new THREE.MeshBasicMaterial({ color: 0xffe08a }));
    inner.position.y = 0.82;
    group.add(outer, inner);
    group.position.set(position[0] * ROOM_SCALE, 0.08, position[1] * ROOM_SCALE);
    group.userData.flame = { outer, inner };
    return group;
};

// Flat text that always faces the camera, for labels on the floor plan such as "Suggested sensor".
const createLabel = (text, { color = '#1c1c1e', background = 'rgba(255, 255, 255, 0.94)', height = 0.42 } = {}) => {
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');
    const font = '700 40px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
    context.font = font;
    canvas.width = Math.ceil(context.measureText(text).width) + 44;
    canvas.height = 68;
    context.font = font;
    context.fillStyle = background;
    if (context.roundRect) {
        context.beginPath();
        context.roundRect(0, 0, canvas.width, canvas.height, 34);
        context.fill();
    } else {
        context.fillRect(0, 0, canvas.width, canvas.height);
    }
    context.fillStyle = color;
    context.textBaseline = 'middle';
    context.fillText(text, 22, canvas.height / 2 + 2);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: texture, transparent: true, depthTest: false }));
    sprite.scale.set((canvas.width / canvas.height) * height, height, 1);
    sprite.renderOrder = 20;
    return sprite;
};

const flatMaterial = (color, opacity) => new THREE.MeshBasicMaterial({ color, transparent: true, opacity, side: THREE.DoubleSide, depthWrite: false });

const createFloorRing = (position, radius, color, { width = 0.08, opacity = 0.85, y = 0.11 } = {}) => {
    const ring = new THREE.Mesh(new THREE.RingGeometry(Math.max(radius - width, 0.01), radius, 96), flatMaterial(color, opacity));
    ring.rotation.x = -Math.PI / 2;
    ring.position.set(position[0] * ROOM_SCALE, y, position[1] * ROOM_SCALE);
    return ring;
};

// A ring drawn only where it lies inside the room, so reach circles stop at the walls.
const createClippedRing = (polygon, position, radius, color, { width = 0.08, opacity = 0.9, y = 0.12 } = {}) => {
    const vertices = [];
    const steps = 160;
    for (let index = 0; index < steps; index++) {
        const a = (index / steps) * Math.PI * 2;
        const b = ((index + 1) / steps) * Math.PI * 2;
        const point = (angle, r) => [position[0] + (Math.cos(angle) * r) / ROOM_SCALE, position[1] + (Math.sin(angle) * r) / ROOM_SCALE];
        if (!pointInPolygon(point(a, radius - width / 2), polygon) || !pointInPolygon(point(b, radius - width / 2), polygon)) continue;
        const [ax1, az1] = point(a, radius - width);
        const [ax2, az2] = point(a, radius);
        const [bx1, bz1] = point(b, radius - width);
        const [bx2, bz2] = point(b, radius);
        vertices.push(ax1, y, az1, ax2, y, az2, bx2, y, bz2, ax1, y, az1, bx2, y, bz2, bx1, y, bz1);
    }
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.Float32BufferAttribute(vertices.map((value, index) => (index % 3 === 1 ? value : value * ROOM_SCALE)), 3));
    return new THREE.Mesh(geometry, flatMaterial(color, opacity));
};

// One square per grid cell, drawn as a single instanced mesh so a full room stays cheap to render.
const createFloorCells = (grid, indices, color, opacity) => {
    const size = grid.step * ROOM_SCALE;
    const mesh = new THREE.InstancedMesh(new THREE.PlaneGeometry(size, size), flatMaterial(color, opacity), Math.max(indices.length, 1));
    const rotation = new THREE.Quaternion().setFromEuler(new THREE.Euler(-Math.PI / 2, 0, 0));
    const scale = new THREE.Vector3(1, 1, 1);
    const matrix = new THREE.Matrix4();
    indices.forEach((index, slot) => {
        const [x, z] = grid.cells[index].centre;
        mesh.setMatrixAt(slot, matrix.compose(new THREE.Vector3(x * ROOM_SCALE, 0.095, z * ROOM_SCALE), rotation, scale));
    });
    mesh.count = indices.length;
    return mesh;
};

const createCoverageLayer = (payload, coverage) => {
    const group = new THREE.Group();
    const watched = [];
    const blind = [];
    coverage.grid.cells.forEach((cell, index) => {
        if (cell.inside) (coverage.covered[index] ? watched : blind).push(index);
    });
    group.add(createFloorCells(coverage.grid, watched, 0x14a6a0, 0.26), createFloorCells(coverage.grid, blind, 0xff6b3d, 0.2));
    const polygon = payload.boundary.polygon;
    payload.sensors.forEach((sensor) => {
        const online = sensor.online !== false;
        group.add(createClippedRing(polygon, sensor.position, coverage.reachMetres, online ? 0x0f8b86 : 0x8e8e93, { opacity: online ? 0.9 : 0.6 }));
        if (!online) {
            const label = createLabel(`${sensor.code} offline`, { color: '#636366' });
            label.position.set(sensor.position[0] * ROOM_SCALE, 2.05, sensor.position[1] * ROOM_SCALE);
            group.add(label);
        }
    });
    coverage.unwatchedAssets.forEach((asset) => group.add(createFloorRing(asset.position, 0.62, 0xff9500, { width: 0.12, y: 0.13 })));
    if (coverage.suggestion) {
        const [x, z] = coverage.suggestion;
        group.add(createClippedRing(polygon, coverage.suggestion, coverage.reachMetres, 0x007aff, { width: 0.06, opacity: 0.75, y: 0.125 }));
        const marker = new THREE.Mesh(new THREE.TorusGeometry(0.21, 0.05, 10, 28), new THREE.MeshBasicMaterial({ color: 0x007aff }));
        marker.rotation.x = Math.PI / 2;
        marker.position.set(x * ROOM_SCALE, 1.45, z * ROOM_SCALE);
        const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 1.35, 8), flatMaterial(0x007aff, 0.6));
        stem.position.set(x * ROOM_SCALE, 0.78, z * ROOM_SCALE);
        const label = createLabel('Suggested sensor', { color: '#ffffff', background: 'rgba(0, 122, 255, 0.95)' });
        label.position.set(x * ROOM_SCALE, 2.05, z * ROOM_SCALE);
        group.add(marker, stem, label);
    }
    group.visible = false;
    return group;
};

const BAND_COLORS = { 1: 0xff3b30, 3: 0xff9500, 5: 0xffcc00 };

// A flat green ribbon with chevrons along the way out, ending at the exit.
const createRoute = (path) => {
    const group = new THREE.Group();
    const material = flatMaterial(0x34c759, 0.85);
    const chevron = new THREE.Shape();
    chevron.moveTo(-0.13, -0.12);
    chevron.lineTo(0.13, 0);
    chevron.lineTo(-0.13, 0.12);
    chevron.closePath();
    path.slice(1).forEach((end, index) => {
        const start = path[index];
        const dx = (end[0] - start[0]) * ROOM_SCALE;
        const dz = (end[1] - start[1]) * ROOM_SCALE;
        const length = Math.hypot(dx, dz);
        const angle = Math.atan2(dz, dx);
        const ribbon = new THREE.Mesh(new THREE.PlaneGeometry(length, 0.32), material);
        ribbon.rotation.set(-Math.PI / 2, 0, -angle);
        ribbon.position.set((start[0] + end[0]) * ROOM_SCALE / 2, 0.14, (start[1] + end[1]) * ROOM_SCALE / 2);
        group.add(ribbon);
        for (let travelled = 0.4; travelled < length; travelled += 0.8) {
            const mark = new THREE.Mesh(new THREE.ShapeGeometry(chevron), new THREE.MeshBasicMaterial({ color: 0xffffff, side: THREE.DoubleSide }));
            mark.rotation.set(-Math.PI / 2, 0, -angle);
            mark.position.set(start[0] * ROOM_SCALE + Math.cos(angle) * travelled, 0.15, start[1] * ROOM_SCALE + Math.sin(angle) * travelled);
            group.add(mark);
        }
    });
    return group;
};

const labelAt = (text, position, height, options) => {
    const label = createLabel(text, options);
    label.position.set(position[0] * ROOM_SCALE, height, position[1] * ROOM_SCALE);
    return label;
};

// Doors count as ways out as well as marked emergency exits: people leave by the nearest one they can reach.
const waysOut = (payload) => payload.features.filter((feature) => ['emergency_exit', 'door'].includes(feature.type));

const SPREAD_COLORS = [[30, 0xd70015], [60, 0xff3b30], [Infinity, 0xff9500]];

/**
 * The predicted fire for one sensor: floor tiles that light up in the order the fire reaches them, and small flames on
 * items it has reached. show(seconds) moves it along the timeline without rebuilding anything, so playback stays smooth.
 */
const createSpreadLayer = (payload, sensor) => {
    const spread = predictSpread({
        polygon: payload.boundary.polygon,
        source: sensor.position,
        assets: payload.assets,
        exits: waysOut(payload),
        risePerMinute: sensor.risePerMinute,
        flame: Boolean(sensor.reading?.flame),
    });
    const last = SPREAD_STEPS[SPREAD_STEPS.length - 1];
    const order = [...spread.arrival.keys()].filter((index) => spread.arrival[index] <= last).sort((a, b) => spread.arrival[a] - spread.arrival[b]);
    const size = spread.grid.step * ROOM_SCALE;
    const tile = new THREE.PlaneGeometry(size * 0.96, size * 0.96);
    tile.rotateX(-Math.PI / 2);
    const tiles = new THREE.InstancedMesh(tile, new THREE.MeshBasicMaterial({ transparent: true, opacity: 0.6, depthWrite: false }), Math.max(order.length, 1));
    const place = new THREE.Matrix4();
    const color = new THREE.Color();
    order.forEach((index, slot) => {
        const [x, z] = spread.grid.cells[index].centre;
        tiles.setMatrixAt(slot, place.makeTranslation(x * ROOM_SCALE, 0.115, z * ROOM_SCALE));
        tiles.setColorAt(slot, color.setHex(SPREAD_COLORS.find(([until]) => spread.arrival[index] <= until)[1]));
    });
    tiles.count = 0;
    const flames = spread.items.filter((item) => item.seconds <= last).map((item) => {
        const flame = createSmallFlame(item.asset.position);
        flame.userData.seconds = item.seconds;
        flame.visible = false;
        return flame;
    });
    const group = new THREE.Group();
    group.add(tiles, ...flames);
    return {
        spread,
        group,
        flames,
        show: (seconds) => {
            let count = 0;
            while (count < order.length && spread.arrival[order[count]] <= seconds) count++;
            tiles.count = seconds > 0 ? count : 0;
            flames.forEach((flame) => { flame.visible = seconds > 0 && flame.userData.seconds <= seconds; });
        },
    };
};

const RED_LABEL = { color: '#ffffff', background: 'rgba(215, 0, 21, 0.95)' };

/**
 * What a fire at one sensor means for this room after `seconds`: danger rings (at the start), the way out around the
 * fire as it then is, exits it has cut off, items it has reached and the extinguisher to grab. Returns the 3D layer,
 * and the facts and notes the side panel lists.
 */
const createFireScenario = (payload, sensor, seconds = 0, spread = null) => {
    const source = sensor.position;
    const polygon = payload.boundary.polygon;
    const group = new THREE.Group();
    const extinguishers = payload.assets.filter((asset) => resolveAssetAppearance(asset).shape === 'extinguisher');
    const otherAssets = payload.assets.filter((asset) => !extinguishers.includes(asset));
    const exits = waysOut(payload);
    const later = seconds > 0 && spread;
    const fire = later ? spread.burning(seconds) : [];
    const ranked = rankByDistance(source, otherAssets);
    const atStart = planEvacuation({ polygon, source, exits, assets: otherAssets });
    // Later on, the route starts where the person stood when the fire started, or the nearest floor still clear of it.
    const evacuation = later ? planEvacuation({ polygon, source, exits, assets: otherAssets, fire, from: atStart.path[0] ?? source }) : atStart;
    const extinguisher = nearestExtinguisher({ source, extinguishers, fire });
    const squareMetres = later ? Math.round(spread.squareMetres(seconds) * 10) / 10 : 0;
    const tooBig = squareMetres > FIGHTABLE_SQUARE_METRES;
    const burning = later ? spread.items.filter((item) => item.seconds <= seconds) : [];
    const next = spread?.items.find((item) => item.seconds > seconds) ?? null;

    if (!later) {
        group.add(createClippedRing(polygon, source, FIRE_KEEP_OUT_METRES, 0xff3b30, { width: FIRE_KEEP_OUT_METRES, opacity: 0.16, y: 0.1 }));
        DANGER_BANDS.forEach((band) => {
            group.add(createClippedRing(polygon, source, band, BAND_COLORS[band], { width: 0.07, opacity: 0.95, y: 0.12 }));
            const spot = [source[0] + (Math.cos(Math.PI / 4) * band) / ROOM_SCALE, source[1] + (Math.sin(Math.PI / 4) * band) / ROOM_SCALE];
            if (pointInPolygon(spot, polygon)) group.add(labelAt(`${band} m`, spot, 0.3, { height: 0.3 }));
        });
        ranked.filter((item) => item.band).forEach((item) => group.add(createFloorRing(item.asset.position, 0.62, BAND_COLORS[item.band], { width: 0.12, y: 0.13 })));
    } else {
        burning.forEach((item) => group.add(createFloorRing(item.asset.position, 0.62, 0xff3b30, { width: 0.12, y: 0.13 })));
        if (next && next.seconds <= SPREAD_STEPS[SPREAD_STEPS.length - 1]) {
            group.add(createFloorRing(next.asset.position, 0.62, 0xff9500, { width: 0.12, y: 0.13 }));
            group.add(labelAt(`Next · ${formatSeconds(next.seconds)}`, next.asset.position, 1.5, { color: '#1c1c1e', background: 'rgba(255, 204, 0, 0.95)' }));
        }
    }
    if (evacuation.path.length > 1) {
        group.add(createRoute(evacuation.path));
        group.add(labelAt(`Way out · ${evacuation.exit.label || 'Exit'}`, evacuation.exit.position, 1.25, { color: '#ffffff', background: 'rgba(36, 138, 61, 0.95)' }));
    }
    evacuation.blockedExits.forEach((exit) => group.add(labelAt(`${exit.label || 'Exit'} ${later ? 'cut off' : 'blocked'}`, exit.position, 1.25, RED_LABEL)));
    if (extinguisher.nearest && !tooBig) {
        group.add(createFloorRing(extinguisher.nearest.asset.position, 0.7, 0x007aff, { width: 0.14, y: 0.135 }));
        group.add(labelAt(`Grab this · ${extinguisher.nearest.metres} m`, extinguisher.nearest.asset.position, 1.35, { color: '#ffffff', background: 'rgba(0, 122, 255, 0.95)' }));
    }
    if (!tooBig) extinguisher.tooClose.forEach((item) => group.add(labelAt('Too close to the fire', item.asset.position, 1.35, RED_LABEL)));

    const items = [];
    if (later) {
        items.push(tooBig
            ? { text: `About ${squareMetres} m² on fire: too big for an extinguisher. Leave, close the door and call 999.`, tone: 'danger' }
            : { text: `About ${squareMetres} m² on fire, still small enough to fight if you are trained`, tone: 'warning' });
        burning.forEach((item) => items.push({ text: `${item.asset.name} on fire after about ${formatSeconds(item.seconds)}`, tone: 'danger' }));
    } else {
        items.push(...ranked.filter((item) => item.band).map((item) => ({
            text: `${item.asset.name} · about ${item.metres} m${item.asset.estimatedValue ? ` · ${formatMoney(item.asset.estimatedValue)}` : ''}`,
            tone: item.band === 1 ? 'danger' : item.band === 3 ? 'warning' : 'muted',
        })));
        if (!items.length) items.push({ text: 'No equipment within 5 m', tone: 'success' });
    }
    if (next && next.seconds <= SPREAD_STEPS[SPREAD_STEPS.length - 1]) items.push({ text: `Next to catch: ${next.asset.name}, in about ${formatSeconds(next.seconds)}`, tone: 'warning' });
    const changed = later && evacuation.exit && evacuation.blockedExits.includes(atStart.exit);
    items.push(evacuation.reason === 'no-exit'
        ? { text: 'No door or emergency exit is marked for this room, so there is no way out to show.', tone: 'warning', fix: 'exit' }
        : evacuation.reason
            ? { text: later ? 'The fire has cut off every marked exit.' : 'Every marked exit is blocked by the fire.', tone: 'danger' }
            : changed
                ? { text: `Way out changed to ${evacuation.exit.label || 'another exit'}, because the fire cut off ${atStart.exit.label || 'the first one'}`, tone: 'success' }
                : later
                    ? { text: `Way out still open: ${evacuation.exit.label || 'exit'}, keeping clear of the fire`, tone: 'success' }
                    : { text: `Way out: ${evacuation.exit.label || 'exit'}, about ${evacuation.metres} m, keeping clear of the fire`, tone: 'success' });
    evacuation.blockedExits.filter((exit) => !changed || exit !== atStart.exit)
        .forEach((exit) => items.push({ text: `${exit.label || 'An exit'} ${later ? 'is cut off by the fire' : 'is too close to the fire to use'}`, tone: 'danger' }));
    // When each exit that is still open will be cut off: the time people have to get out that way.
    (spread?.exits ?? []).filter((item) => item.seconds > seconds && item.seconds < Infinity && !evacuation.blockedExits.includes(item.exit))
        .forEach((item) => items.push({ text: `${item.exit.label || 'An exit'} will be cut off after about ${formatSeconds(item.seconds)}`, tone: 'warning' }));
    if (!tooBig) {
        items.push({
            none: { text: 'No extinguisher in this room, so responders have nothing to grab.', tone: 'warning', fix: 'extinguisher' },
            'all-too-close': { text: 'The only extinguisher is too close to the fire to reach safely.', tone: 'danger' },
            'too-far': { text: `Nearest extinguisher is about ${extinguisher.nearest?.metres} m away, more than the 15 m guideline.`, tone: 'warning' },
        }[extinguisher.reason] ?? { text: `Grab ${extinguisher.nearest.asset.name}, about ${extinguisher.nearest.metres} m from the fire`, tone: 'accent' });
    }

    const pace = spread ? `${(spread.speed * 60).toFixed(1)} m a minute on open floor${sensor.risePerMinute > 0 ? `, from the ${sensor.risePerMinute} °C a minute climb at ${sensor.code}` : ''}` : null;
    const notes = later
        ? [`Estimate: the fire spreads about ${pace} and faster near items that burn easily.`]
        : ['Rings are 1, 3 and 5 m from the sensor. Distances are estimates: the 3D room is drawn 10 m across.'];

    return { group, items, notes };
};

const formatMoney = (value) => `RM ${new Intl.NumberFormat('en-MY', { maximumFractionDigits: 0 }).format(value)}`;

const createSensor = (sensor, alerting = false) => {
    const group = new THREE.Group();
    const ring = new THREE.Mesh(new THREE.TorusGeometry(0.21, 0.045, 10, 28), new THREE.MeshBasicMaterial({ color: alerting ? 0xff3b30 : 0x14a6a0 }));
    ring.rotation.x = Math.PI / 2;
    const core = new THREE.Mesh(new THREE.SphereGeometry(0.09, 16, 12), new THREE.MeshBasicMaterial({ color: 0xf4fbf8 }));
    group.add(ring, core);
    group.position.set(sensor.position[0] * ROOM_SCALE, 1.45, sensor.position[1] * ROOM_SCALE);
    group.userData.kind = 'sensor';
    group.userData.item = sensor;
    group.userData.pulse = ring;
    group.traverse((child) => { child.userData.selectRoot = group; });
    return group;
};

const createFeature = (feature) => {
    const exit = feature.type === 'emergency_exit';
    const group = new THREE.Group();
    const marker = new THREE.Mesh(new THREE.BoxGeometry(exit ? 0.65 : 0.5, 0.12, 0.16), new THREE.MeshStandardMaterial({ color: exit ? 0x19815e : 0x344851, emissive: exit ? 0x0b3e2c : 0x000000 }));
    const arrow = new THREE.Mesh(new THREE.ConeGeometry(0.12, 0.28, 3), new THREE.MeshBasicMaterial({ color: 0xffffff }));
    arrow.rotation.z = -Math.PI / 2;
    arrow.position.x = 0.15;
    group.add(marker, arrow);
    group.position.set(feature.position[0] * ROOM_SCALE, 0.18, feature.position[1] * ROOM_SCALE);
    group.rotation.y = -feature.rotation * Math.PI / 180;
    group.userData.kind = 'feature';
    group.userData.item = feature;
    group.traverse((child) => { child.userData.selectRoot = group; });
    return group;
};

const parseScene = (root) => {
    try {
        return JSON.parse(root.querySelector('[data-room-three-d-scene]')?.textContent || '{}');
    } catch {
        return null;
    }
};

const showFallback = (root) => {
    root.querySelector('[data-room-three-d-canvas]')?.setAttribute('hidden', '');
    root.querySelector('[data-room-three-d-loading]')?.setAttribute('hidden', '');
    root.querySelector('[data-room-three-d-fallback]')?.removeAttribute('hidden');
    root.dataset.state = 'failed';
};

export const initializeRoomThreeDTwins = (scope = document) => {
    scope.querySelectorAll('[data-room-three-d-root]').forEach((root) => {
        if (root.dataset.threeInitialized === 'true') return;
        root.dataset.threeInitialized = 'true';
        const canvas = root.querySelector('[data-room-three-d-canvas]');
        const payload = parseScene(root);
        const geometry = buildExtrudedRoomGeometry(payload?.boundary?.polygon || [], payload?.room?.ceilingHeight || 3.2);
        if (!canvas || !payload || !geometry.valid || !isWebGLAvailable()) {
            showFallback(root);
            return;
        }

        let renderer;
        try {
            renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
        } catch {
            showFallback(root);
            return;
        }

        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        renderer.shadowMap.enabled = true;
        renderer.shadowMap.type = THREE.PCFSoftShadowMap;
        renderer.outputColorSpace = THREE.SRGBColorSpace;
        const scene = new THREE.Scene();
        scene.background = new THREE.Color(0xf2efe8);
        scene.fog = new THREE.Fog(0xf2efe8, 18, 34);
        const camera = new THREE.PerspectiveCamera(36, 1, 0.1, 80);
        const cameraDirection = new THREE.Vector3(1, 0.82, 1).normalize();
        camera.position.set(10, 9, 10);
        const controls = new OrbitControls(camera, canvas);
        controls.enableDamping = true;
        controls.dampingFactor = 0.08;
        controls.enablePan = false;
        controls.minPolarAngle = Math.PI * 0.08;
        controls.maxPolarAngle = Math.PI * 0.42;

        scene.add(new THREE.HemisphereLight(0xfff9ee, 0x75838a, 2.4));
        const sun = new THREE.DirectionalLight(0xfff4df, 3.6);
        sun.position.set(-8, 14, 9);
        sun.castShadow = true;
        sun.shadow.mapSize.set(1024, 1024);
        scene.add(sun);

        const model = new THREE.Group();
        model.position.set(-5, 0, -5);
        scene.add(model);
        const base = new THREE.Mesh(new THREE.BoxGeometry(11.4, 0.52, 11.4), new THREE.MeshStandardMaterial({ color: 0x4b565b, roughness: 0.58, metalness: 0.18 }));
        base.position.set(5, -0.35, 5);
        base.receiveShadow = true;
        const baseLayer = new THREE.Mesh(new THREE.BoxGeometry(11.1, 0.18, 11.1), new THREE.MeshStandardMaterial({ color: 0xb86a42, roughness: 0.72 }));
        baseLayer.position.set(5, -0.02, 5);
        model.add(base, baseLayer);
        const floor = new THREE.Mesh(geometry.floorGeometry, new THREE.MeshStandardMaterial({ color: 0xdedbd2, roughness: 0.62, metalness: 0.05, side: THREE.DoubleSide }));
        floor.receiveShadow = true;
        floor.position.y = 0.08;
        model.add(floor);
        const grid = new THREE.GridHelper(10, 20, 0xb8b1a5, 0xd7d2c8);
        grid.position.set(5, 0.1, 5);
        grid.material.transparent = true;
        grid.material.opacity = 0.34;
        model.add(grid);
        const wallHeight = Math.min(3.4, Math.max(2.2, geometry.ceilingHeight * 0.85));
        const roof = new THREE.Mesh(geometry.floorGeometry.clone(), new THREE.MeshStandardMaterial({ color: 0xd8d2c5, roughness: 0.5, metalness: 0.08, transparent: true, opacity: 0.94, side: THREE.DoubleSide }));
        roof.position.y = wallHeight + 0.12;
        roof.visible = false;
        roof.castShadow = true;
        model.add(roof);
        geometry.wallSegments.forEach((segment, index) => {
            const displayHeight = index >= 2 ? 0.78 : wallHeight;
            const wall = new THREE.Mesh(new THREE.BoxGeometry(segment.length, displayHeight, 0.14), new THREE.MeshStandardMaterial({ color: index < 2 ? 0xe9e5db : 0xd8d3c7, roughness: 0.52 }));
            wall.position.set(segment.centre[0], displayHeight / 2 + 0.08, segment.centre[1]);
            wall.rotation.y = segment.rotation;
            wall.castShadow = true;
            wall.receiveShadow = true;
            model.add(wall);
        });

        const zones = payload.internalZones.map(createZoneMesh);
        zones.forEach((mesh) => { mesh.visible = false; model.add(mesh); });
        const assets = payload.assets.map((asset) => createAsset(asset, payload.affectedAssetIds.includes(asset.id)));
        assets.forEach((item) => model.add(item));
        const alertSensorId = payload.activeAlert?.sensorId ?? null;
        const sensors = payload.sensors.map((sensor) => createSensor(sensor, sensor.id === alertSensorId));
        sensors.forEach((item) => model.add(item));
        payload.features.map(createFeature).forEach((item) => model.add(item));
        const alertSensor = payload.sensors.find((sensor) => sensor.id === alertSensorId);
        const fire = alertSensor ? createFireColumn(alertSensor.position) : null;
        if (fire) model.add(fire);
        // Risk mode previews a fire at any sensor, starting with the one in alarm, so the plan can be checked before a real alert.
        let drillSensor = alertSensor ?? payload.sensors[0] ?? null;
        let drillFire = null;
        let scenario = null;
        // The fire spread timeline: which step is shown, the spread for the sensor in view, and any playback running.
        const timeline = root.querySelector('[data-room-three-d-timeline]');
        const timelineClock = timeline?.querySelector('[data-room-three-d-clock]');
        const spreads = new Map();
        let spreadLayer = null;
        let spreadSeconds = 0;
        let playback = null;
        const scenarioSensor = (mode) => (mode === 'live' ? alertSensor : mode === 'risk' ? drillSensor : null);
        const showClock = (seconds) => {
            if (timelineClock) timelineClock.textContent = `${Math.floor(seconds / 60)}:${String(Math.floor(seconds % 60)).padStart(2, '0')}`;
        };
        const showScenario = (mode) => {
            if (scenario) model.remove(scenario.group);
            if (drillFire) model.remove(drillFire);
            if (spreadLayer) model.remove(spreadLayer.group);
            drillFire = null;
            spreadLayer = null;
            const sensor = scenarioSensor(mode);
            if (sensor) {
                if (!spreads.has(sensor.id)) spreads.set(sensor.id, createSpreadLayer(payload, sensor));
                spreadLayer = spreads.get(sensor.id);
                spreadLayer.show(playback ? playback.seconds : spreadSeconds);
                model.add(spreadLayer.group);
            }
            scenario = sensor ? createFireScenario(payload, sensor, spreadSeconds, spreadLayer?.spread) : null;
            if (scenario) model.add(scenario.group);
            if (mode === 'risk' && sensor && sensor !== alertSensor) {
                drillFire = createFireColumn(sensor.position);
                model.add(drillFire);
            }
            if (timeline) timeline.hidden = !sensor;
        };

        const coverage = analyseCoverage({ polygon: payload.boundary.polygon, sensors: payload.sensors, assets: payload.assets });
        const coverageLayer = createCoverageLayer(payload, coverage);
        model.add(coverageLayer);

        const inspector = root.querySelector('[data-room-three-d-inspector]');
        const defaultInspector = inspector ? [...inspector.childNodes].map((node) => node.cloneNode(true)) : [];
        // Where an admin fills in what the room is missing. Links only appear for people allowed to make the change.
        const fixes = {
            exit: { label: 'Mark an exit on the floor plan', href: root.dataset.roomThreeDExitUrl, fallback: 'Ask an admin to mark one on the floor plan.' },
            extinguisher: { label: 'Add an extinguisher', button: '.room-3d__add-button', fallback: 'Ask an admin to add one.' },
            sensor: { label: 'Add a sensor', href: root.dataset.roomThreeDSensorUrl, fallback: 'Ask an admin to add one.' },
        };
        const createFixLink = (key) => {
            const fix = fixes[key];
            if (fix.button && root.querySelector(fix.button)) {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = fix.label;
                button.addEventListener('click', () => root.querySelector(fix.button)?.click());
                return button;
            }
            if (fix.href) {
                const link = document.createElement('a');
                link.href = fix.href;
                link.textContent = fix.label;
                return link;
            }
            return document.createTextNode(fix.fallback);
        };
        const roomGaps = () => [
            !payload.sensors.length && { text: 'No sensor is placed in this room, so a fire here would not be detected.', tone: 'danger', fix: 'sensor' },
            !payload.features.some((feature) => feature.type === 'emergency_exit') && { text: 'No emergency exit is marked for this room.', tone: 'warning', fix: 'exit' },
            !payload.assets.some((asset) => resolveAssetAppearance(asset).shape === 'extinguisher') && { text: 'No extinguisher in this room.', tone: 'warning', fix: 'extinguisher' },
        ].filter(Boolean);
        const fillInspector = ({ title, lines = [], items = [], alert = false }) => {
            if (!inspector) return;
            const heading = document.createElement('strong');
            heading.textContent = title;
            const children = [heading, ...lines.filter(Boolean).map((line) => {
                const paragraph = document.createElement('p');
                paragraph.textContent = line;
                return paragraph;
            })];
            if (items.length) {
                const list = document.createElement('ul');
                items.forEach(({ text, tone, fix }) => {
                    const entry = document.createElement('li');
                    entry.textContent = text;
                    if (tone) entry.dataset.tone = tone;
                    const fixLink = fix && createFixLink(fix);
                    if (fixLink) entry.append(' ', fixLink);
                    list.append(entry);
                });
                children.splice(1, 0, list);
            }
            inspector.dataset.alert = String(alert);
            inspector.replaceChildren(...children);
        };
        const showCoverageSummary = () => {
            if (!payload.sensors.length) {
                fillInspector({ title: 'Nothing watches this room', items: roomGaps().slice(0, 1), alert: true });
                return;
            }
            const percent = Math.round(coverage.ratio * 100);
            fillInspector({
                title: `Sensors watch about ${percent}% of the floor`,
                items: [
                    ...coverage.unwatchedAssets.map((asset) => ({ text: `${asset.name} is outside sensor reach`, tone: 'warning' })),
                    ...payload.sensors.filter((sensor) => sensor.online === false).map((sensor) => ({ text: `${sensor.code} is offline, so it watches nothing`, tone: 'muted' })),
                ],
                lines: [
                    coverage.suggestion ? 'The blue marker is the best spot for one more sensor.' : 'Every part of the floor is within reach of a working sensor.',
                    `Teal floor is watched, orange floor is not. Each sensor is assumed to reach about ${coverage.reachMetres} m.`,
                ],
            });
        };
        const affectedAssets = payload.assets.filter((asset) => payload.affectedAssetIds.includes(asset.id));
        const showAlertSummary = () => {
            if (!inspector || !payload.activeAlert) return;
            const title = document.createElement('strong');
            const details = document.createElement('p');
            title.textContent = `${payload.activeAlert.type} · ${alertSensor?.code ?? 'sensor'}`;
            const total = affectedAssets.reduce((sum, asset) => sum + (asset.estimatedValue || 0), 0);
            details.textContent = affectedAssets.length
                ? `At risk: ${affectedAssets.map((asset) => asset.name).join(', ')} (${formatMoney(total)})`
                : 'No mapped assets are linked to this alert.';
            inspector.dataset.alert = 'true';
            inspector.replaceChildren(title, details);
        };
        const selectable = [...assets, ...sensors];
        const raycaster = new THREE.Raycaster();
        const pointer = new THREE.Vector2();
        const placingCursor = new THREE.Mesh(new THREE.RingGeometry(0.42, 0.56, 40), new THREE.MeshBasicMaterial({ color: 0x007aff, transparent: true, opacity: 0.9, side: THREE.DoubleSide, depthWrite: false }));
        placingCursor.rotation.x = -Math.PI / 2;
        placingCursor.visible = false;
        model.add(placingCursor);
        const isPlacing = () => root.dataset.roomThreeDPlacing === 'true';
        // Floor hits are converted to the room-normalised coordinates the scene payload uses; the server maps them back to the plan.
        const floorPoint = (event) => {
            const rect = canvas.getBoundingClientRect();
            pointer.set(((event.clientX - rect.left) / rect.width) * 2 - 1, -((event.clientY - rect.top) / rect.height) * 2 + 1);
            raycaster.setFromCamera(pointer, camera);
            const hit = raycaster.intersectObject(floor, false)[0];
            return hit ? model.worldToLocal(hit.point.clone()) : null;
        };
        canvas.addEventListener('pointermove', (event) => {
            const local = isPlacing() ? floorPoint(event) : null;
            placingCursor.visible = Boolean(local);
            if (local) placingCursor.position.set(local.x, 0.12, local.z);
        });
        canvas.addEventListener('pointerleave', () => { placingCursor.visible = false; });
        canvas.addEventListener('click', (event) => {
            if (isPlacing()) {
                const local = floorPoint(event);
                const component = window.Livewire?.find(root.getAttribute('wire:id'));
                if (local && component) component.placeAt(Number((local.x / ROOM_SCALE).toFixed(4)), Number((local.z / ROOM_SCALE).toFixed(4)));
                return;
            }
            const rect = canvas.getBoundingClientRect();
            pointer.set(((event.clientX - rect.left) / rect.width) * 2 - 1, -((event.clientY - rect.top) / rect.height) * 2 + 1);
            raycaster.setFromCamera(pointer, camera);
            const selected = raycaster.intersectObjects(selectable, true)[0]?.object?.userData?.selectRoot;
            if (!inspector) return;
            if (!selected) {
                showModeSummary();
                return;
            }
            const item = selected.userData.item;
            if (root.dataset.roomMode === 'risk' && selected.userData.kind === 'sensor') {
                drillSensor = item;
                showScenario('risk');
                showModeSummary();
                return;
            }
            const title = document.createElement('strong');
            const details = document.createElement('p');
            title.textContent = item.name || item.code;
            details.textContent = selected.userData.kind === 'sensor'
                ? `${item.status} · ${item.reading ? `${item.reading.temperature} C · smoke ${item.reading.smoke} · flame ${item.reading.flame ? 'detected' : 'clear'}` : 'No latest reading'}`
                : `${item.category} · ${item.type} · ${item.status} · ${item.risk} risk${item.estimatedValue !== null && item.estimatedValue !== undefined ? ` · ${formatMoney(item.estimatedValue)}` : ''}${selected.userData.affected ? ' · at risk' : ''}`;
            const children = [title, details];
            if (selected.userData.kind === 'asset' && item.appearance?.photoUrl) {
                const photo = document.createElement('img');
                photo.src = item.appearance.photoUrl;
                photo.alt = `Photo of ${item.type}`;
                children.unshift(photo);
            }
            inspector.dataset.alert = String(Boolean(selected.userData.affected));
            inspector.replaceChildren(...children);
        });

        const showModeSummary = () => {
            const mode = root.dataset.roomMode;
            const after = spreadSeconds ? ` · after ${formatSeconds(spreadSeconds)}` : '';
            if (mode === 'coverage') {
                showCoverageSummary();
            } else if (mode === 'live' && scenario) {
                fillInspector({ title: `${payload.activeAlert.type} at ${alertSensor.code}${after}`, items: scenario.items, lines: scenario.notes, alert: true });
            } else if (mode === 'risk' && scenario) {
                fillInspector({ title: `If a fire starts at ${drillSensor.code}${after}`, items: scenario.items, lines: ['Click another sensor to try a fire there.', ...scenario.notes] });
            } else if (mode === 'risk') {
                fillInspector({ title: 'No sensor to start from', items: roomGaps(), lines: ['A fire preview needs a sensor to start from.'] });
            } else if (payload.activeAlert && mode !== 'assets') {
                showAlertSummary();
            } else if (roomGaps().length) {
                fillInspector({ title: 'This room is missing safety details', items: roomGaps(), lines: ['Select an item in the room to inspect its current state.'] });
            } else if (inspector) {
                inspector.dataset.alert = 'false';
                inspector.replaceChildren(...defaultInspector.map((node) => node.cloneNode(true)));
            }
        };
        const showStep = (seconds) => {
            spreadSeconds = seconds;
            timeline?.querySelectorAll('[data-room-three-d-time]').forEach((button) => button.setAttribute('aria-selected', String(Number(button.dataset.roomThreeDTime) === seconds)));
            showScenario(root.dataset.roomMode);
            showModeSummary();
        };
        const stopPlayback = () => {
            playback = null;
            timeline?.removeAttribute('data-playing');
        };
        timeline?.querySelectorAll('[data-room-three-d-time]').forEach((button) => button.addEventListener('click', () => {
            stopPlayback();
            showClock(Number(button.dataset.roomThreeDTime));
            showStep(Number(button.dataset.roomThreeDTime));
        }));
        timeline?.querySelector('[data-room-three-d-play]')?.addEventListener('click', () => {
            if (playback) {
                stopPlayback();
                return;
            }
            const end = SPREAD_STEPS[SPREAD_STEPS.length - 1];
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                showClock(end);
                showStep(end);
                return;
            }
            playback = { startedAt: performance.now(), seconds: 0 };
            timeline.dataset.playing = 'true';
            showStep(0);
        });
        // Playback runs the 3 minutes in 9 seconds. The tiles move every frame; the route and panel change at each step.
        const advancePlayback = () => {
            if (!playback || !spreadLayer) return;
            const end = SPREAD_STEPS[SPREAD_STEPS.length - 1];
            playback.seconds = Math.min(end, ((performance.now() - playback.startedAt) / 1000) * 20);
            spreadLayer.show(playback.seconds);
            showClock(playback.seconds);
            const step = [...SPREAD_STEPS].reverse().find((value) => value <= playback.seconds);
            if (step !== spreadSeconds) showStep(step);
            if (playback.seconds >= end) stopPlayback();
        };
        const setMode = (mode) => {
            if (!['live', 'risk'].includes(mode)) stopPlayback();
            zones.forEach((mesh) => { mesh.visible = mode === 'risk'; });
            coverageLayer.visible = mode === 'coverage';
            if (fire) fire.visible = !['assets', 'coverage'].includes(mode);
            showScenario(mode);
            sensors.forEach((item) => { item.visible = mode !== 'assets'; });
            root.dataset.roomMode = mode;
            root.querySelectorAll('[data-room-three-d-mode]').forEach((button) => button.setAttribute('aria-selected', String(button.dataset.roomThreeDMode === mode)));
            showModeSummary();
        };
        root.querySelectorAll('[data-room-three-d-mode]').forEach((button) => button.addEventListener('click', () => setMode(button.dataset.roomThreeDMode)));
        let resetOrbitView = () => {};
        root.querySelector('[data-room-three-d-reset]')?.addEventListener('click', () => resetOrbitView());
        root.querySelector('[data-room-three-d-roof]')?.addEventListener('click', (event) => {
            roof.visible = !roof.visible;
            event.currentTarget.setAttribute('aria-pressed', String(roof.visible));
            const label = event.currentTarget.querySelector('span');
            if (label) label.textContent = roof.visible ? 'Hide roof' : 'Show roof';
        });
        setMode('live');

        let lastAspect = 0;
        const fitOrbitView = () => {
            model.updateWorldMatrix(true, true);
            const box = new THREE.Box3().setFromObject(model);
            const view = calculateOrbitView({ min: box.min.toArray(), max: box.max.toArray() }, camera.aspect, 36, 0.86);
            const target = new THREE.Vector3(...view.target);
            controls.target.copy(target);
            camera.position.copy(target).addScaledVector(cameraDirection, view.distance);
            controls.minDistance = view.distance * 0.68;
            controls.maxDistance = view.distance * 1.7;
            scene.fog.near = view.distance * 0.72;
            scene.fog.far = view.distance * 1.8;
            controls.update();
        };
        resetOrbitView = fitOrbitView;
        const resize = () => {
            const rect = canvas.parentElement.getBoundingClientRect();
            renderer.setSize(rect.width, rect.height, false);
            camera.aspect = rect.width / Math.max(rect.height, 1);
            camera.updateProjectionMatrix();
            if (lastAspect === 0 || Math.abs(camera.aspect - lastAspect) > 0.08) fitOrbitView();
            lastAspect = camera.aspect;
        };
        const resizeObserver = new ResizeObserver(resize);
        resizeObserver.observe(canvas.parentElement);
        resize();
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const clock = new THREE.Clock();
        let frame;
        const animate = () => {
            const elapsed = clock.getElapsedTime();
            if (!reducedMotion) {
                sensors.forEach((item, index) => item.userData.pulse.scale.setScalar(1 + Math.sin(elapsed * 3 + index) * 0.12));
                assets.forEach((item) => {
                    if (item.userData.alertRing) item.userData.alertRing.material.opacity = 0.45 + Math.abs(Math.sin(elapsed * 3)) * 0.5;
                });
                [fire, drillFire].filter(Boolean).forEach((flame) => {
                    const { glow, outer, inner, light } = flame.userData.flame;
                    const flicker = Math.sin(elapsed * 11) * 0.08 + Math.sin(elapsed * 17.3) * 0.05;
                    outer.scale.set(1 - flicker * 0.5, 1 + flicker, 1 - flicker * 0.5);
                    inner.scale.y = 1 - flicker * 1.4;
                    light.intensity = 7 + flicker * 18;
                    glow.material.opacity = 0.28 + Math.abs(Math.sin(elapsed * 2.4)) * 0.14;
                });
            }
            advancePlayback();
            if (!reducedMotion && spreadLayer) {
                spreadLayer.flames.forEach((flame, index) => {
                    if (flame.visible) flame.userData.flame.outer.scale.y = 1 + Math.sin(elapsed * 13 + index) * 0.12;
                });
            }
            controls.update();
            renderer.render(scene, camera);
            frame = requestAnimationFrame(animate);
        };
        animate();
        root.querySelector('[data-room-three-d-loading]')?.setAttribute('hidden', '');
        root.dataset.state = 'ready';
        document.addEventListener('livewire:navigate', () => root.dispatchEvent(new CustomEvent('room-three-d:destroy')), { once: true });
        root.addEventListener('room-three-d:destroy', () => {
            cancelAnimationFrame(frame);
            resizeObserver.disconnect();
            controls.dispose();
            renderer.dispose();
        }, { once: true });
    });
};

// Small turntable used by the asset type form so admins can see the chosen preset before saving.
export const initializeAssetShapePreviews = (scope = document) => {
    scope.querySelectorAll('[data-asset-shape-preview]').forEach((root) => {
        const canvas = root.querySelector('canvas');
        if (!canvas || canvas.dataset.threeInitialized === 'true' || !isWebGLAvailable()) return;
        canvas.dataset.threeInitialized = 'true';
        let renderer;
        try {
            renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
        } catch {
            return;
        }
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        renderer.outputColorSpace = THREE.SRGBColorSpace;
        const scene = new THREE.Scene();
        scene.add(new THREE.HemisphereLight(0xffffff, 0x8a949a, 2.6));
        const sun = new THREE.DirectionalLight(0xffffff, 2.4);
        sun.position.set(3, 5, 4);
        scene.add(sun);
        const floor = new THREE.Mesh(new THREE.CircleGeometry(1, 40), new THREE.MeshStandardMaterial({ color: 0xc9ccd1, roughness: 0.85 }));
        floor.rotation.x = -Math.PI / 2;
        scene.add(floor);
        const camera = new THREE.PerspectiveCamera(32, 1, 0.1, 40);
        let shape = null;
        const rebuild = () => {
            if (shape) scene.remove(shape);
            shape = buildAssetShape(root.dataset.shape, root.dataset.color);
            scene.add(shape);
            const size = new THREE.Box3().setFromObject(shape).getSize(new THREE.Vector3());
            floor.scale.setScalar(Math.max(size.x, size.z) * 0.75 + 0.2);
            const radius = Math.hypot(size.x, size.y, size.z) / 2 + 0.15;
            const distance = radius / Math.sin((camera.fov * Math.PI / 180) / 2) * 1.05;
            camera.position.copy(new THREE.Vector3(1, 0.7, 1).normalize().multiplyScalar(distance)).add(new THREE.Vector3(0, size.y / 2, 0));
            camera.lookAt(0, size.y / 2, 0);
        };
        const resize = () => {
            const rect = canvas.parentElement.getBoundingClientRect();
            renderer.setSize(rect.width, rect.height, false);
            camera.aspect = rect.width / Math.max(rect.height, 1);
            camera.updateProjectionMatrix();
        };
        rebuild();
        const attributes = new MutationObserver(rebuild);
        attributes.observe(root, { attributes: true, attributeFilter: ['data-shape', 'data-color'] });
        const resizeObserver = new ResizeObserver(resize);
        resizeObserver.observe(canvas.parentElement);
        resize();
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        let frame;
        const animate = () => {
            if (!canvas.isConnected) {
                attributes.disconnect();
                resizeObserver.disconnect();
                renderer.dispose();
                return;
            }
            if (shape && !reducedMotion) shape.rotation.y += 0.008;
            renderer.render(scene, camera);
            frame = requestAnimationFrame(animate);
        };
        animate();
        document.addEventListener('livewire:navigate', () => cancelAnimationFrame(frame), { once: true });
    });
};
