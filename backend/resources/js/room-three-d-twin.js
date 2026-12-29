import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { applyRoomLighting, ASSET_SHAPE_BUILDERS, box as cornerBox, buildCounterRun, buildSensorNode, buildWallDecor, exitSignTexture, floorTileTexture, mat, WALL_DECOR } from './room-three-d-props.js';
import {
    fireNotes,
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

const OPENING_WIDTHS = { emergency_exit: 1.2, door: 1 };
const roundTo = (value) => Number(value.toFixed(4));

/**
 * Doors and emergency exits are cut into the nearest wall, so a way out reads as a gap people walk through. A feature
 * inside the room further than `reach` (world units) from every wall stays a marker on the floor; one marked outside the
 * room (given its `polygon`) always goes into the nearest wall, since a way out is never out in the corridor.
 * `along` is measured from the wall's start.
 */
export const placeOpenings = (wallSegments, features = [], reach = 0.8, polygon = null) => features.flatMap((feature) => {
    const width = OPENING_WIDTHS[feature?.type];
    if (!width || !Array.isArray(feature.position)) return [];
    const [x, z] = [feature.position[0] * ROOM_SCALE, feature.position[1] * ROOM_SCALE];
    let best = null;
    wallSegments.forEach((segment, wallIndex) => {
        const dx = segment.end[0] - segment.start[0];
        const dz = segment.end[1] - segment.start[1];
        const t = Math.min(1, Math.max(0, ((x - segment.start[0]) * dx + (z - segment.start[1]) * dz) / Math.max(segment.length ** 2, 0.000001)));
        const distance = Math.hypot(segment.start[0] + dx * t - x, segment.start[1] + dz * t - z);
        if (!best || distance < best.distance) best = { wallIndex, distance, along: t * segment.length };
    });
    const outside = polygon?.length >= 3 && !pointInPolygon(feature.position, polygon);
    if (!best || (best.distance > reach && !outside)) return [];
    const length = wallSegments[best.wallIndex].length;
    const fitted = Math.min(width, length - 0.3);
    if (fitted < 0.6) return [];
    const along = Math.min(length - fitted / 2 - 0.15, Math.max(fitted / 2 + 0.15, best.along));
    return [{ feature, wallIndex: best.wallIndex, along: roundTo(along), width: roundTo(fitted) }];
});

/** The solid stretches of a wall once its openings are cut out, as [from, to] distances along it. */
export const solidWallPieces = (length, openings = []) => {
    const pieces = [];
    let cursor = 0;
    openings.map((opening) => [opening.along - opening.width / 2, opening.along + opening.width / 2])
        .sort((a, b) => a[0] - b[0])
        .forEach(([from, to]) => {
            if (from > cursor + 0.001) pieces.push([roundTo(cursor), roundTo(Math.min(from, length))]);
            cursor = Math.max(cursor, to);
        });
    if (cursor < length - 0.001) pieces.push([roundTo(cursor), roundTo(length)]);
    return pieces;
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

// Overlays (routes, rings, labels) keep their exact colours instead of going through the film-like tone mapping.
const basic = (parameters) => new THREE.MeshBasicMaterial({ toneMapped: false, ...parameters });

const createZoneMesh = (zone) => {
    const geometry = new THREE.ShapeGeometry(toFloorShape(zone.polygon));
    geometry.rotateX(-Math.PI / 2);
    const critical = ['High', 'Critical'].includes(zone.risk) || zone.type === 'Hazard';
    const mesh = new THREE.Mesh(geometry, basic({ color: critical ? 0xc64d40 : 0xd79a49, transparent: true, opacity: critical ? 0.3 : 0.16, depthWrite: false }));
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
    animal: '#D9893F',
};

const CATEGORY_SHAPES = {
    Chemical: 'drum',
    'Electrical / IT': 'rack',
    'Safety Equipment': 'extinguisher',
    'Laboratory Equipment': 'bench',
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
    (ASSET_SHAPE_BUILDERS[shape] || ASSET_SHAPE_BUILDERS.box)(group, color || SHAPE_COLORS[shape] || SHAPE_COLORS.box);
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
        const ring = new THREE.Mesh(new THREE.RingGeometry(0.62, 0.74, 40), basic({ color: 0xff3b30, transparent: true, opacity: 0.85, side: THREE.DoubleSide, depthWrite: false }));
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
    const glow = new THREE.Mesh(new THREE.CircleGeometry(1.15, 40), basic({ color: 0xff3b30, transparent: true, opacity: 0.32, depthWrite: false }));
    glow.rotation.x = -Math.PI / 2;
    glow.position.y = 0.04;
    const column = new THREE.Mesh(new THREE.CylinderGeometry(0.3, 0.5, 2.5, 28, 1, true), basic({ color: 0xff6a3d, transparent: true, opacity: 0.24, side: THREE.DoubleSide, depthWrite: false }));
    column.position.y = 1.25;
    const outer = new THREE.Mesh(new THREE.ConeGeometry(0.3, 0.95, 20), basic({ color: 0xff8a1f, transparent: true, opacity: 0.9 }));
    outer.position.y = 0.5;
    const inner = new THREE.Mesh(new THREE.ConeGeometry(0.15, 0.55, 16), basic({ color: 0xffe08a }));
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
    const outer = new THREE.Mesh(new THREE.ConeGeometry(0.2, 0.7, 16), basic({ color: 0xff8a1f, transparent: true, opacity: 0.9 }));
    outer.position.y = 0.95;
    const inner = new THREE.Mesh(new THREE.ConeGeometry(0.1, 0.4, 12), basic({ color: 0xffe08a }));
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
    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: texture, transparent: true, depthTest: false, toneMapped: false }));
    sprite.scale.set((canvas.width / canvas.height) * height, height, 1);
    sprite.renderOrder = 20;
    return sprite;
};

const flatMaterial = (color, opacity) => basic({ color, transparent: true, opacity, side: THREE.DoubleSide, depthWrite: false });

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
        const marker = new THREE.Mesh(new THREE.TorusGeometry(0.21, 0.05, 10, 28), basic({ color: 0x007aff }));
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
            const mark = new THREE.Mesh(new THREE.ShapeGeometry(chevron), basic({ color: 0xffffff, side: THREE.DoubleSide }));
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
    const tiles = new THREE.InstancedMesh(tile, basic({ transparent: true, opacity: 0.6, depthWrite: false }), Math.max(order.length, 1));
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
    // Every way out already carries its own sign, so the route needs no label; a cut-off one gets a red note above its sign.
    if (evacuation.path.length > 1) group.add(createRoute(evacuation.path));
    evacuation.blockedExits.forEach((exit) => group.add(labelAt(`${exit.label || 'Exit'} ${later ? 'cut off' : 'blocked'}`, exit.position, 1.75, RED_LABEL)));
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
    buildSensorNode(group, alerting);
    // A thin ring around the node keeps it easy to spot from across the room.
    const ring = new THREE.Mesh(new THREE.TorusGeometry(0.24, 0.02, 10, 40), basic({ color: alerting ? 0xff3b30 : 0x14a6a0, transparent: true, opacity: 0.85 }));
    ring.rotation.x = Math.PI / 2;
    ring.position.y = 0.02;
    group.add(ring);
    group.position.set(sensor.position[0] * ROOM_SCALE, 1.45, sensor.position[1] * ROOM_SCALE);
    group.userData.kind = 'sensor';
    group.userData.item = sensor;
    group.userData.pulse = ring;
    group.traverse((child) => { child.userData.selectRoot = group; });
    return group;
};

const EXIT_GREEN = 0x18a058;
const EXIT_LABEL = { color: '#ffffff', background: 'rgba(24, 160, 88, 0.96)', height: 0.62 };
const DOOR_LABEL = { color: '#1c1c1e', background: 'rgba(255, 255, 255, 0.96)', height: 0.5 };
const featureSign = (feature) => feature.type === 'emergency_exit'
    ? createLabel(`EXIT · ${feature.label || 'Emergency exit'}`, EXIT_LABEL)
    : createLabel(`Door · ${feature.label || 'Door'}`, DOOR_LABEL);

// Arrows on the base outside a way out, pointing away from the room, so the gap in the wall reads as "leave here".
const createOutsideArrows = (point, normal, width, color) => {
    const group = new THREE.Group();
    const angle = Math.atan2(normal[1], normal[0]);
    const length = 1.1;
    const strip = new THREE.Mesh(new THREE.PlaneGeometry(length, width * 0.8), flatMaterial(color, 0.9));
    strip.rotation.set(-Math.PI / 2, 0, -angle);
    strip.position.set(point[0] + normal[0] * (0.12 + length / 2), 0.1, point[1] + normal[1] * (0.12 + length / 2));
    const chevron = new THREE.Shape();
    chevron.moveTo(-0.14, -0.16);
    chevron.lineTo(0.14, 0);
    chevron.lineTo(-0.14, 0.16);
    chevron.lineTo(-0.04, 0);
    chevron.closePath();
    group.add(strip);
    [0.38, 0.8].forEach((travelled) => {
        const mark = new THREE.Mesh(new THREE.ShapeGeometry(chevron), basic({ color: 0xffffff, side: THREE.DoubleSide }));
        mark.rotation.set(-Math.PI / 2, 0, -angle);
        mark.position.set(point[0] + normal[0] * (0.12 + travelled), 0.11, point[1] + normal[1] * (0.12 + travelled));
        group.add(mark);
    });
    return group;
};

const createFeature = (feature) => {
    const exit = feature.type === 'emergency_exit';
    const group = new THREE.Group();
    const marker = new THREE.Mesh(new THREE.BoxGeometry(exit ? 0.65 : 0.5, 0.12, 0.16), new THREE.MeshStandardMaterial({ color: exit ? 0x19815e : 0x344851, emissive: exit ? 0x0b3e2c : 0x000000 }));
    const arrow = new THREE.Mesh(new THREE.ConeGeometry(0.12, 0.28, 3), basic({ color: 0xffffff }));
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

// Livewire updates can drop attributes set from here on the root, so started rooms are remembered by element instead.
const startedRooms = new WeakSet();

export const initializeRoomThreeDTwins = (scope = document) => {
    scope.querySelectorAll('[data-room-three-d-root]').forEach((root) => {
        if (startedRooms.has(root)) return;
        startedRooms.add(root);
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
        // No painted background: the stage behind the canvas is a soft studio backdrop, like a model on a table.
        scene.background = null;
        applyRoomLighting(renderer, scene, 0.55);
        const camera = new THREE.PerspectiveCamera(36, 1, 0.1, 80);
        const cameraDirection = new THREE.Vector3(1, 0.82, 1).normalize();
        camera.position.set(10, 9, 10);
        const controls = new OrbitControls(camera, canvas);
        controls.enableDamping = true;
        controls.dampingFactor = 0.08;
        controls.minPolarAngle = 0;
        controls.maxPolarAngle = Math.PI * 0.44;
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        scene.add(new THREE.HemisphereLight(0xffffff, 0xc9cfd4, 0.65));
        const sun = new THREE.DirectionalLight(0xfff6ea, 2.5);
        sun.position.set(-7, 15, 10);
        sun.castShadow = true;
        sun.shadow.mapSize.set(2048, 2048);
        sun.shadow.camera.left = -9;
        sun.shadow.camera.right = 9;
        sun.shadow.camera.top = 9;
        sun.shadow.camera.bottom = -9;
        sun.shadow.bias = -0.0005;
        sun.shadow.radius = 4;
        scene.add(sun);

        const model = new THREE.Group();
        model.position.set(-5, 0, -5);
        scene.add(model);
        // A white dollhouse: the room stands on a slab a little bigger than its outline, with a soft shadow under it.
        const polygon = payload.boundary.polygon;
        const xs = polygon.map((point) => point[0] * ROOM_SCALE);
        const zs = polygon.map((point) => point[1] * ROOM_SCALE);
        const slabCentre = [(Math.min(...xs) + Math.max(...xs)) / 2, (Math.min(...zs) + Math.max(...zs)) / 2];
        const slabSize = [Math.max(...xs) - Math.min(...xs) + 1, Math.max(...zs) - Math.min(...zs) + 1];
        const slab = new THREE.Mesh(new THREE.BoxGeometry(slabSize[0], 0.4, slabSize[1]), new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.9 }));
        slab.position.set(slabCentre[0], -0.13, slabCentre[1]);
        slab.receiveShadow = true;
        const shadowCanvas = document.createElement('canvas');
        shadowCanvas.width = shadowCanvas.height = 128;
        const shade = shadowCanvas.getContext('2d');
        const gradient = shade.createRadialGradient(64, 64, 20, 64, 64, 64);
        gradient.addColorStop(0, 'rgba(40, 52, 64, 0.3)');
        gradient.addColorStop(1, 'rgba(40, 52, 64, 0)');
        shade.fillStyle = gradient;
        shade.fillRect(0, 0, 128, 128);
        const contactShadow = new THREE.Mesh(new THREE.PlaneGeometry(slabSize[0] * 1.35, slabSize[1] * 1.35), basic({ map: new THREE.CanvasTexture(shadowCanvas), transparent: true, depthWrite: false }));
        contactShadow.rotation.x = -Math.PI / 2;
        contactShadow.position.set(slabCentre[0], -0.3, slabCentre[1]);
        model.add(contactShadow, slab);
        // Floor UVs are in metres, so one texture repeat (2 x 2 vinyl tiles) covers 1.2 m.
        const floor = new THREE.Mesh(geometry.floorGeometry, new THREE.MeshStandardMaterial({ map: floorTileTexture([1 / 1.2, 1 / 1.2]), roughness: 0.42, side: THREE.DoubleSide }));
        floor.receiveShadow = true;
        floor.position.y = 0.08;
        model.add(floor);
        const wallHeight = Math.min(2.6, Math.max(2.2, geometry.ceilingHeight * 0.75));
        const doorHeight = Math.min(2.05, wallHeight - 0.3);
        const roof = new THREE.Mesh(geometry.floorGeometry.clone(), new THREE.MeshStandardMaterial({ color: 0xf4f5f6, roughness: 0.6, transparent: true, opacity: 0.94, side: THREE.DoubleSide }));
        roof.position.y = wallHeight + 0.12;
        roof.visible = false;
        roof.castShadow = true;
        model.add(roof);

        // Walls facing the camera drop to a low cut so the room can be seen into, and all of them do in the plan view, so
        // doorways read as gaps. The cut top is near black, like the section line on an architect's model.
        const WALL_THICKNESS = 0.2;
        const LOW_WALL = 0.45 / wallHeight;
        const roomMiddle = [xs.reduce((sum, x) => sum + x, 0) / xs.length, zs.reduce((sum, z) => sum + z, 0) / zs.length];
        const wallFace = new THREE.MeshStandardMaterial({ color: 0xfbfbfa, roughness: 0.85 });
        const wallCap = new THREE.MeshStandardMaterial({ color: 0x2a2f33, roughness: 0.7 });
        const wallMaterials = [wallFace, wallFace, wallCap, wallFace, wallFace, wallFace];
        const skirtingMaterial = mat(0x5d646b, { roughness: 0.5 });
        const lowerWallMaterial = mat(0xe3ebe7, { roughness: 0.8 });
        const stripeMaterial = mat(0xc3cdc8, { roughness: 0.5 });
        const glassMaterial = new THREE.MeshPhysicalMaterial({ color: 0x9fc7da, roughness: 0.04, metalness: 0.1, transparent: true, opacity: 0.45 });
        const windowFrame = mat(0x30363b, { roughness: 0.4, metalness: 0.5 });
        const windowLedge = mat(0xe9eaea, { roughness: 0.4 });
        const WINDOW_SILL = 0.9;
        const windowHead = Math.min(2.1, wallHeight - 0.25);
        const openings = placeOpenings(geometry.wallSegments, payload.features, 0.8, payload.boundary.polygon);
        const openingFor = new Map();
        const signs = [];
        const ONCE_PER_ROOM = new Set(['clock', 'aircon']);
        const roomDecor = new Set();
        let sinkPlaced = false;
        const walls = geometry.wallSegments.map((segment, index) => {
            const direction = [(segment.end[0] - segment.start[0]) / segment.length, (segment.end[1] - segment.start[1]) / segment.length];
            let normal = [direction[1], -direction[0]];
            if (normal[0] * (segment.centre[0] - roomMiddle[0]) + normal[1] * (segment.centre[1] - roomMiddle[1]) < 0) normal = [-normal[0], -normal[1]];
            // Inside the group, x runs along the wall from its start and y is up.
            const group = new THREE.Group();
            group.position.set(segment.start[0], 0.08, segment.start[1]);
            group.rotation.y = segment.rotation;
            const own = openings.filter((opening) => opening.wallIndex === index);
            // Which side of the wall faces into the room, along the group's own z.
            const inside = -Math.sign(Math.sin(segment.rotation) * normal[0] + Math.cos(segment.rotation) * normal[1]) || 1;
            const faceZ = inside * (WALL_THICKNESS / 2);
            const box = (width, height, depth, material, x, y, z = 0) => {
                const mesh = new THREE.Mesh(new THREE.BoxGeometry(width, height, depth), material);
                mesh.position.set(x, y, z);
                mesh.castShadow = true;
                mesh.receiveShadow = true;
                group.add(mesh);
                return mesh;
            };
            const tops = [];
            const sills = [];
            // Inside finish: dark skirting, a pale mint lower wall and a grey chair rail at 1 m.
            const skirting = (start, end) => {
                box(end - start, 0.1, 0.016, skirtingMaterial, (start + end) / 2, 0.05, faceZ + inside * 0.008);
                box(end - start, 0.9, 0.006, lowerWallMaterial, (start + end) / 2, 0.55, faceZ + inside * 0.003).castShadow = false;
                box(end - start, 0.035, 0.01, stripeMaterial, (start + end) / 2, 1.0, faceZ + inside * 0.005).castShadow = false;
            };
            // Stretch the wall ends by half a thickness so corners close.
            const pieces = solidWallPieces(segment.length, own).map(([from, to]) => [from === 0 ? -WALL_THICKNESS / 2 : from, to === roundTo(segment.length) ? segment.length + WALL_THICKNESS / 2 : to]);
            const longest = pieces.reduce((best, piece) => (!best || piece[1] - piece[0] > best[1] - best[0] ? piece : best), null);
            const windowWidth = longest ? Math.min(2.4, longest[1] - longest[0] - 1.4) : 0;
            const freeStretches = [];
            pieces.forEach((piece) => {
                const [start, end] = piece;
                skirting(start, end);
                if (piece !== longest || windowWidth < 1.2) freeStretches.push([start, end]);
                else freeStretches.push([start, (start + end) / 2 - windowWidth / 2], [(start + end) / 2 + windowWidth / 2, end]);
                if (piece !== longest || windowWidth < 1.2) {
                    box(end - start, wallHeight, WALL_THICKNESS, wallMaterials, (start + end) / 2, wallHeight / 2);
                    return;
                }
                // One window in the longest stretch: sill, head, an aluminium frame with a middle bar, and glass.
                const middle = (start + end) / 2;
                const [left, right] = [middle - windowWidth / 2, middle + windowWidth / 2];
                box(left - start, wallHeight, WALL_THICKNESS, wallMaterials, (start + left) / 2, wallHeight / 2);
                box(end - right, wallHeight, WALL_THICKNESS, wallMaterials, (right + end) / 2, wallHeight / 2);
                const sillGeometry = new THREE.BoxGeometry(windowWidth, WINDOW_SILL, WALL_THICKNESS);
                sillGeometry.translate(0, WINDOW_SILL / 2, 0);
                const sill = new THREE.Mesh(sillGeometry, wallMaterials);
                sill.position.set(middle, 0, 0);
                sill.castShadow = sill.receiveShadow = true;
                group.add(sill);
                sills.push(sill);
                tops.push(box(windowWidth, wallHeight - windowHead, WALL_THICKNESS, wallMaterials, middle, windowHead + (wallHeight - windowHead) / 2));
                const paneHeight = windowHead - WINDOW_SILL;
                tops.push(box(windowWidth, paneHeight, 0.012, glassMaterial, middle, WINDOW_SILL + paneHeight / 2));
                [[windowWidth, 0.05, middle, WINDOW_SILL + 0.025], [windowWidth, 0.05, middle, windowHead - 0.025]].forEach(([w, h, x, y]) => tops.push(box(w, h, 0.07, windowFrame, x, y)));
                [left + 0.025, middle, right - 0.025].forEach((x) => tops.push(box(0.05, paneHeight, 0.07, windowFrame, x, WINDOW_SILL + paneHeight / 2)));
                tops.push(box(windowWidth + 0.1, 0.03, 0.12, windowLedge, middle, WINDOW_SILL + 0.015, faceZ + inside * 0.05));
            });
            own.forEach((opening) => {
                const exit = opening.feature.type === 'emergency_exit';
                const frame = new THREE.MeshStandardMaterial({ color: exit ? EXIT_GREEN : 0x6b737a, roughness: 0.5, emissive: exit ? 0x0a4a2a : 0x000000, emissiveIntensity: 0.4 });
                tops.push(box(opening.width, wallHeight - doorHeight, WALL_THICKNESS, wallMaterials, opening.along, doorHeight + (wallHeight - doorHeight) / 2));
                [-1, 1].forEach((side) => box(0.09, doorHeight, WALL_THICKNESS + 0.06, frame, opening.along + side * (opening.width / 2 + 0.045), doorHeight / 2));
                tops.push(box(opening.width + 0.18, 0.09, WALL_THICKNESS + 0.06, frame, opening.along, doorHeight + 0.045));
                // The door leaf stands open into the room: steel with a push bar for an emergency exit, timber for a door.
                const leaf = new THREE.Group();
                const leafWidth = opening.width - 0.04;
                const leafMaterial = exit ? mat(0x8f9a96, { roughness: 0.4, metalness: 0.45 }) : mat(0xb88a5a, { roughness: 0.55 });
                cornerBox(leaf, 0, 0.01, -0.02, leafWidth, doorHeight - 0.02, 0.02, leafMaterial);
                cornerBox(leaf, leafWidth * 0.3, doorHeight * 0.55, -0.022, leafWidth * 0.7, doorHeight * 0.85, 0.022, glassMaterial, false);
                if (exit) cornerBox(leaf, leafWidth * 0.12, 0.98, -0.07 * inside - 0.015, leafWidth * 0.92, 1.03, -0.07 * inside + 0.015, mat(0xe3e6ea, { roughness: 0.2, metalness: 1 }));
                else cornerBox(leaf, leafWidth - 0.12, 0.98, -0.06, leafWidth - 0.06, 1.0, 0.06, mat(0xe3e6ea, { roughness: 0.2, metalness: 1 }));
                leaf.position.set(opening.along - opening.width / 2 + 0.02, 0, faceZ + inside * 0.025);
                leaf.rotation.y = -inside * Math.PI * 0.56;
                group.add(leaf);
                tops.push(leaf);
                if (exit) {
                    // A lit EXIT box sign over the door on the room side.
                    const face = new THREE.MeshStandardMaterial({ map: exitSignTexture(), emissive: 0xffffff, emissiveMap: exitSignTexture(), emissiveIntensity: 1.1, toneMapped: false });
                    const casing = mat(0xf2f2ef, { roughness: 0.5 });
                    const sign = box(0.46, 0.17, 0.06, inside > 0 ? [casing, casing, casing, casing, face, casing] : [casing, casing, casing, casing, casing, face], opening.along, Math.min(doorHeight + 0.17, wallHeight - 0.1), faceZ + inside * 0.04);
                    tops.push(sign);
                }
                const point = [segment.start[0] + direction[0] * opening.along, segment.start[1] + direction[1] * opening.along];
                const threshold = new THREE.Mesh(new THREE.PlaneGeometry(opening.width, WALL_THICKNESS + 0.04), flatMaterial(exit ? EXIT_GREEN : 0x8e959b, 0.95));
                threshold.rotation.set(-Math.PI / 2, 0, -Math.atan2(direction[1], direction[0]));
                threshold.position.set(point[0], 0.095, point[1]);
                model.add(threshold, createOutsideArrows(point, normal, opening.width, exit ? EXIT_GREEN : 0x8e959b));
                const sign = featureSign(opening.feature);
                sign.position.set(point[0] + normal[0] * 0.05, wallHeight + 0.45, point[1] + normal[1] * 0.05);
                model.add(sign);
                signs.push({ sign, wall: index });
                openingFor.set(opening.feature, { point, normal });
            });
            // Wall dressing: a fitted counter run along each solid stretch, with up to three things on the wall above it,
            // a different mix on each wall. All of it keeps clear of corners, doors, the window and any item standing
            // near the wall, and it only shows while the wall stands at full height.
            const inward = (along, depth) => [segment.start[0] + direction[0] * along - normal[0] * depth, segment.start[1] + direction[1] * along - normal[1] * depth];
            const clearOfItems = (along, halfWidth, depth) => {
                const spot = inward(along, depth);
                return !payload.assets.some((asset) => Math.hypot(asset.position[0] * ROOM_SCALE - spot[0], asset.position[1] * ROOM_SCALE - spot[1]) < halfWidth + 0.55);
            };
            const hang = (object, along) => {
                object.position.set(along, 0, faceZ);
                object.rotation.y = inside > 0 ? 0 : Math.PI;
                group.add(object);
                tops.push(object);
            };
            // The counter also runs under the window, whose sill sits at counter height.
            pieces.forEach(([start, end]) => {
                // Counter runs: 0.3 m steps that are clear of items, joined into runs of at least 1.2 m.
                let runStart = null;
                for (let along = start + 0.35; along <= end - 0.35 + 0.001; along += 0.3) {
                    const clear = along + 0.3 <= end - 0.35 + 0.001 && clearOfItems(along + 0.15, 0.15, 0.3);
                    if (clear && runStart === null) runStart = along;
                    if ((!clear || along + 0.6 > end - 0.35 + 0.001) && runStart !== null) {
                        const runEnd = clear ? along + 0.3 : along;
                        if (runEnd - runStart >= 1.2) {
                            const counter = buildCounterRun(runEnd - runStart, !sinkPlaced && runEnd - runStart >= 1.8);
                            if (runEnd - runStart >= 1.8) sinkPlaced = true;
                            // The run is built along +x from its own start; hung like the rest, then shifted to its start.
                            hang(counter, inside > 0 ? runStart : runEnd);
                        }
                        runStart = null;
                    }
                }
            });
            let placed = 0;
            let turn = index * 2;
            const used = new Set();
            freeStretches.forEach(([start, end]) => {
                let cursor = start + 0.45;
                while (placed < 3 && cursor < end - 0.7) {
                    const room = end - 0.35 - cursor;
                    const order = [...WALL_DECOR.slice(turn % WALL_DECOR.length), ...WALL_DECOR.slice(0, turn % WALL_DECOR.length)];
                    // Big pieces first; a clock or air conditioner once per room, and nothing twice on one wall.
                    const choice = order.find(([kind, width]) => width <= room && width >= 1 && !used.has(kind))
                        ?? order.find(([kind, width]) => width <= room && !used.has(kind) && !(ONCE_PER_ROOM.has(kind) && roomDecor.has(kind)));
                    if (!choice) break;
                    const [kind, width] = choice;
                    const along = cursor + width / 2;
                    if (!clearOfItems(along, width / 2, 0.5)) {
                        cursor += 0.5;
                        continue;
                    }
                    hang(buildWallDecor(kind, wallHeight), along);
                    used.add(kind);
                    roomDecor.add(kind);
                    placed++;
                    turn++;
                    cursor += width + 0.45;
                }
            });
            model.add(group);
            return { group, normal, tops, sills, height: 1 };
        });
        // Two warm ceiling lights inside the room, like lit panels, so the interior is not lit by the sun alone.
        [[-0.22, -0.2], [0.22, 0.2]].forEach(([fx, fz]) => {
            const lamp = new THREE.PointLight(0xfff1dc, 7, 0, 2);
            lamp.position.set(roomMiddle[0] + fx * slabSize[0], wallHeight - 0.15, roomMiddle[1] + fz * slabSize[1]);
            model.add(lamp);
        });
        const updateCutaway = (instant = false) => {
            const viewFrom = camera.position.clone().sub(controls.target);
            const flat = Math.hypot(viewFrom.x, viewFrom.z);
            const topDown = flat < viewFrom.y * 0.35;
            walls.forEach((wall) => {
                const facing = flat > 0.0001 ? (wall.normal[0] * viewFrom.x + wall.normal[1] * viewFrom.z) / flat : 0;
                const goal = roof.visible || (!topDown && facing < 0.25) ? 1 : LOW_WALL;
                wall.height += (goal - wall.height) * (instant || reducedMotion ? 1 : 0.16);
                if (Math.abs(goal - wall.height) < 0.002) wall.height = goal;
                wall.group.scale.y = wall.height;
                wall.tops.forEach((mesh) => { mesh.visible = wall.height > 0.97; });
                // A window sill keeps the same height as the rest of the wall when the wall is cut low.
                wall.sills.forEach((sill) => { sill.scale.y = Math.min(WINDOW_SILL, wall.height * wallHeight) / (WINDOW_SILL * wall.height); });
            });
            signs.forEach(({ sign, wall }) => { sign.position.y = walls[wall].height * wallHeight + 0.45; });
        };

        const zones = payload.internalZones.map(createZoneMesh);
        zones.forEach((mesh) => { mesh.visible = false; model.add(mesh); });
        const assets = payload.assets.map((asset) => createAsset(asset, payload.affectedAssetIds.includes(asset.id)));
        assets.forEach((item) => model.add(item));
        const alertSensorId = payload.activeAlert?.sensorId ?? null;
        const sensors = payload.sensors.map((sensor) => createSensor(sensor, sensor.id === alertSensorId));
        sensors.forEach((item) => model.add(item));
        // Ways out that are not on a wall keep a bigger floor marker, with the same sign as the ones cut into walls.
        payload.features.filter((feature) => !openingFor.has(feature)).forEach((feature) => {
            const marker = createFeature(feature);
            marker.scale.setScalar(1.6);
            model.add(marker);
            if (!OPENING_WIDTHS[feature.type]) return;
            const sign = featureSign(feature);
            sign.position.set(feature.position[0] * ROOM_SCALE, 1.3, feature.position[1] * ROOM_SCALE);
            model.add(sign);
        });
        // With no alarm, the way out from the middle of the room is always drawn, ending through the gap in the wall.
        const calm = planEvacuation({ polygon, source: roomMiddle.map((value) => value / ROOM_SCALE), exits: waysOut(payload), assets: payload.assets, keepOutMetres: -1 });
        let calmRoute = null;
        if (calm.path.length > 1) {
            const gap = openingFor.get(calm.exit);
            const path = gap ? [...calm.path.slice(0, -1), [gap.point[0] / ROOM_SCALE, gap.point[1] / ROOM_SCALE]] : calm.path;
            calmRoute = createRoute(path);
            calmRoute.visible = false;
            model.add(calmRoute);
        }
        const wayOutLine = calm.exit ? `Green line: the nearest way out is ${calm.exit.label || 'the exit'}, about ${calm.metres} m from the middle of the room.` : null;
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
            !payload.assets.some((asset) => resolveAssetAppearance(asset).shape === 'extinguisher') && { text: 'No extinguisher in this room.', tone: 'warning', fix: 'extinguisher' },
        ].filter(Boolean);
        // What must not be used on a fire here, from what is recorded in the room.
        const { title: fireTitle, items: fireItems, use: fireUse, short: fireShort } = fireNotes(payload.fireAdvice);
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
        const placingCursor = new THREE.Mesh(new THREE.RingGeometry(0.42, 0.56, 40), basic({ color: 0x007aff, transparent: true, opacity: 0.9, side: THREE.DoubleSide, depthWrite: false }));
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
        // Letting go after turning the view also fires a click; that must not drop the item there.
        let pressedAt = null;
        canvas.addEventListener('pointerdown', (event) => { pressedAt = [event.clientX, event.clientY]; });
        canvas.addEventListener('click', (event) => {
            if (isPlacing()) {
                if (pressedAt && Math.hypot(event.clientX - pressedAt[0], event.clientY - pressedAt[1]) > 6) return;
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
            if (currentMode === 'risk' && selected.userData.kind === 'sensor') {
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
            const mode = currentMode;
            const after = spreadSeconds ? ` · after ${formatSeconds(spreadSeconds)}` : '';
            if (mode === 'coverage') {
                showCoverageSummary();
            } else if (mode === 'live' && scenario) {
                fillInspector({ title: `${payload.activeAlert.type} at ${alertSensor.code}${after}`, items: [fireShort, ...scenario.items].filter(Boolean), lines: scenario.notes, alert: true });
            } else if (mode === 'risk' && scenario) {
                fillInspector({ title: `If a fire starts at ${drillSensor.code}${after}`, items: scenario.items, lines: ['Click another sensor to try a fire there.', ...scenario.notes] });
            } else if (mode === 'risk') {
                fillInspector({ title: 'No sensor to start from', items: roomGaps(), lines: ['A fire preview needs a sensor to start from.'] });
            } else if (payload.activeAlert && mode !== 'assets') {
                showAlertSummary();
            } else if (fireTitle) {
                fillInspector({ title: fireTitle, items: [...fireItems, ...roomGaps()], lines: [fireUse, wayOutLine] });
            } else if (inspector) {
                inspector.dataset.alert = 'false';
                const wayOut = document.createElement('p');
                wayOut.textContent = wayOutLine ?? '';
                inspector.replaceChildren(...defaultInspector.map((node) => node.cloneNode(true)), ...(wayOutLine ? [wayOut] : []));
            }
        };
        const showStep = (seconds) => {
            spreadSeconds = seconds;
            timeline?.querySelectorAll('[data-room-three-d-time]').forEach((button) => button.setAttribute('aria-selected', String(Number(button.dataset.roomThreeDTime) === seconds)));
            showScenario(currentMode);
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
        let currentMode = 'live';
        const setMode = (mode) => {
            if (!['live', 'risk'].includes(mode)) stopPlayback();
            zones.forEach((mesh) => { mesh.visible = mode === 'risk'; });
            coverageLayer.visible = mode === 'coverage';
            if (fire) fire.visible = !['assets', 'coverage'].includes(mode);
            showScenario(mode);
            if (calmRoute) calmRoute.visible = mode === 'assets' || (mode === 'live' && !scenario);
            sensors.forEach((item) => { item.visible = mode !== 'assets'; });
            currentMode = mode;
            root.dataset.roomMode = mode;
            root.querySelectorAll('[data-room-three-d-mode]').forEach((button) => button.setAttribute('aria-selected', String(button.dataset.roomThreeDMode === mode)));
            showModeSummary();
        };
        root.querySelectorAll('[data-room-three-d-mode]').forEach((button) => button.addEventListener('click', () => setMode(button.dataset.roomThreeDMode)));
        root.querySelector('[data-room-three-d-reset]')?.addEventListener('click', () => showView('overview'));
        root.querySelector('[data-room-three-d-roof]')?.addEventListener('click', (event) => {
            roof.visible = !roof.visible;
            event.currentTarget.setAttribute('aria-pressed', String(roof.visible));
            const label = event.currentTarget.querySelector('span');
            if (label) label.textContent = roof.visible ? 'Hide roof' : 'Show roof';
        });
        setMode('live');

        let lastAspect = 0;
        let fitted = null;
        let currentView = 'overview';
        let flight = null;
        const toWorld = ([x, z], y = 0) => new THREE.Vector3(x, y, z).add(model.position);
        // Camera presets: the whole room from a corner, straight down like a plan, or looking across the room at one way out.
        const viewPose = (name) => {
            const target = new THREE.Vector3(...fitted.target);
            if (name === 'top') return { target, position: target.clone().add(new THREE.Vector3(0, fitted.distance * 1.02, fitted.distance * 0.01)) };
            const feature = name.startsWith('exit:') ? waysOut(payload).find((item) => String(item.id) === name.slice(5)) : null;
            if (!feature) return { target, position: target.clone().addScaledVector(cameraDirection, fitted.distance) };
            const at = openingFor.get(feature)?.point ?? [feature.position[0] * ROOM_SCALE, feature.position[1] * ROOM_SCALE];
            const exitPoint = toWorld(at, 1);
            const middle = toWorld(roomMiddle, 1);
            const away = middle.clone().sub(exitPoint).setY(0);
            if (away.lengthSq() < 0.0001) away.set(1, 0, 1);
            const focus = middle.clone().lerp(exitPoint, 0.4);
            return { target: focus, position: focus.clone().addScaledVector(away.normalize().multiplyScalar(0.78).setY(0.62).normalize(), fitted.distance * 0.82) };
        };
        const pressView = (name) => root.querySelectorAll('[data-room-three-d-view]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.roomThreeDView === name)));
        const showView = (name, instant = false) => {
            currentView = name;
            pressView(name);
            const pose = viewPose(name);
            if (instant || reducedMotion) {
                flight = null;
                controls.target.copy(pose.target);
                camera.position.copy(pose.position);
                controls.update();
                updateCutaway(true);
                return;
            }
            const from = new THREE.Spherical().setFromVector3(camera.position.clone().sub(controls.target));
            const to = new THREE.Spherical().setFromVector3(pose.position.clone().sub(pose.target));
            let turn = to.theta - from.theta;
            if (turn > Math.PI) turn -= Math.PI * 2;
            if (turn < -Math.PI) turn += Math.PI * 2;
            flight = { from, to, turn, fromTarget: controls.target.clone(), toTarget: pose.target, startedAt: performance.now() };
        };
        const fly = () => {
            if (!flight) return;
            const t = Math.min(1, (performance.now() - flight.startedAt) / 650);
            const eased = t < 0.5 ? 2 * t * t : 1 - ((-2 * t + 2) ** 2) / 2;
            const mix = (a, b) => a + (b - a) * eased;
            controls.target.lerpVectors(flight.fromTarget, flight.toTarget, eased);
            const offset = new THREE.Vector3().setFromSpherical(new THREE.Spherical(mix(flight.from.radius, flight.to.radius), mix(flight.from.phi, flight.to.phi), flight.from.theta + flight.turn * eased));
            camera.position.copy(controls.target).add(offset);
            if (t === 1) flight = null;
        };
        controls.addEventListener('start', () => {
            flight = null;
            currentView = null;
            pressView(null);
        });
        const views = root.querySelector('[data-room-three-d-views]');
        waysOut(payload).slice(0, 4).forEach((feature) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.roomThreeDView = `exit:${feature.id}`;
            button.dataset.kind = feature.type;
            button.setAttribute('aria-pressed', 'false');
            button.textContent = feature.label || (feature.type === 'emergency_exit' ? 'Emergency exit' : 'Door');
            button.title = `Look at ${button.textContent}`;
            views?.append(button);
        });
        views?.querySelectorAll('[data-room-three-d-view]').forEach((button) => button.addEventListener('click', () => showView(button.dataset.roomThreeDView)));
        const fitOrbitView = () => {
            model.updateWorldMatrix(true, true);
            // Frame the slab and full-height walls, not the soft shadow or the signs above them.
            const box = new THREE.Box3().setFromObject(slab).expandByPoint(toWorld(slabCentre, wallHeight));
            fitted = calculateOrbitView({ min: box.min.toArray(), max: box.max.toArray() }, camera.aspect, 36, 0.76);
            controls.minDistance = fitted.distance * 0.35;
            controls.maxDistance = fitted.distance * 1.7;
            showView(currentView ?? 'overview', true);
        };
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
        // The room assistant's proposal, drawn as see-through items with a blue ring before anything is saved.
        let preview = null;
        const previewRings = [];
        const ghostOf = (shape, color) => {
            const ghost = buildAssetShape(shape, color);
            ghost.traverse((child) => {
                if (!child.material) return;
                child.material = child.material.clone();
                child.material.transparent = true;
                child.material.opacity = 0.55;
                child.material.depthWrite = false;
                child.castShadow = false;
            });
            return ghost;
        };
        const showPreview = (proposal) => {
            if (preview) model.remove(preview);
            preview = null;
            previewRings.length = 0;
            if (!proposal?.items?.length) return;
            preview = new THREE.Group();
            const kind = proposal.kind;
            const color = kind === 'find' ? 0xff9500 : 0x007aff;
            proposal.items.forEach((item) => {
                const [x, z] = item.position;
                if (kind !== 'find') {
                    const ghost = ghostOf(proposal.shape, proposal.color);
                    ghost.position.set(x * ROOM_SCALE, 0.08, z * ROOM_SCALE);
                    preview.add(ghost);
                }
                const ring = createFloorRing(item.position, 0.72, color, { width: 0.12, y: 0.14 });
                previewRings.push(ring);
                preview.add(ring, labelAt(kind === 'add' ? `New · ${item.name}` : kind === 'move' ? `Move here · ${item.name}` : item.name, item.position, 1.9, { color: '#ffffff', background: kind === 'find' ? 'rgba(201, 108, 0, 0.96)' : 'rgba(0, 122, 255, 0.96)' }));
            });
            if (kind === 'move' && proposal.from) {
                const points = [proposal.from, proposal.items[0].position].map(([x, z]) => new THREE.Vector3(x * ROOM_SCALE, 0.16, z * ROOM_SCALE));
                const line = new THREE.Line(new THREE.BufferGeometry().setFromPoints(points), new THREE.LineDashedMaterial({ color, dashSize: 0.3, gapSize: 0.18 }));
                line.computeLineDistances();
                preview.add(line);
            }
            model.add(preview);
        };
        const stopPreviews = window.Livewire?.on?.('room-assistant-preview', ({ proposal }) => showPreview(proposal));

        // Voice input for the assistant, where the browser offers speech recognition (Chrome and Edge do).
        const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
        document.documentElement.dataset.speech = Recognition ? 'yes' : 'no';
        let listening = null;
        const ask = (text) => {
            const input = root.querySelector('[data-room-assistant-input]');
            if (!input) return;
            input.value = text;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.closest('form')?.requestSubmit();
        };
        root.addEventListener('change', (event) => {
            if (!event.target.matches('[data-room-assistant-language]')) return;
            try { localStorage.setItem('room-assistant-language', event.target.value); } catch { /* the choice is only a convenience */ }
        });
        root.addEventListener('click', (event) => {
            const example = event.target.closest('[data-room-assistant-example]');
            if (example) {
                ask(example.dataset.roomAssistantExample);
                return;
            }
            const mic = event.target.closest('[data-room-assistant-mic]');
            if (!mic || !Recognition) return;
            if (listening) {
                listening.stop();
                return;
            }
            const input = root.querySelector('[data-room-assistant-input]');
            const recognition = new Recognition();
            recognition.lang = root.querySelector('[data-room-assistant-language]')?.value || 'zh-CN';
            recognition.interimResults = true;
            let heard = '';
            recognition.onresult = (result) => {
                heard = [...result.results].map((part) => part[0].transcript).join('');
                if (input) input.value = heard;
            };
            recognition.onerror = (problem) => {
                if (input) input.placeholder = problem.error === 'not-allowed' ? 'Allow the microphone for this site to speak to the room.' : 'Did not catch that. Try again or type it.';
            };
            recognition.onend = () => {
                listening = null;
                root.querySelector('[data-room-assistant-mic]')?.setAttribute('aria-pressed', 'false');
                if (heard.trim()) ask(heard.trim());
            };
            listening = recognition;
            mic.setAttribute('aria-pressed', 'true');
            recognition.start();
        });
        const restoreLanguage = () => {
            const select = root.querySelector('[data-room-assistant-language]');
            try {
                const saved = localStorage.getItem('room-assistant-language');
                if (select && saved && [...select.options].some((option) => option.value === saved)) select.value = saved;
            } catch { /* keep the default */ }
        };
        restoreLanguage();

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
            if (!reducedMotion) previewRings.forEach((ring) => ring.scale.setScalar(1 + Math.abs(Math.sin(elapsed * 3)) * 0.18));
            fly();
            controls.update();
            updateCutaway();
            renderer.render(scene, camera);
            frame = requestAnimationFrame(animate);
        };
        animate();
        root.querySelector('[data-room-three-d-loading]')?.setAttribute('hidden', '');
        root.dataset.state = 'ready';
        document.addEventListener('livewire:navigate', () => root.dispatchEvent(new CustomEvent('room-three-d:destroy')), { once: true });
        root.addEventListener('room-three-d:destroy', () => {
            cancelAnimationFrame(frame);
            stopPreviews?.();
            listening?.abort();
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
        applyRoomLighting(renderer, scene, 0.6);
        scene.add(new THREE.HemisphereLight(0xffffff, 0x8a949a, 1.2));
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
