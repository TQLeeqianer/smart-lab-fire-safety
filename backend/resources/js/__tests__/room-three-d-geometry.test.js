import * as THREE from 'three';
import test from 'node:test';
import assert from 'node:assert/strict';

import {
    ASSET_SHAPES,
    buildAssetShape,
    buildExtrudedRoomGeometry,
    calculateOrbitView,
    placeOpenings,
    rendererFallbackState,
    solidWallPieces,
    resolveAssetAppearance,
    toRoomLocalPosition,
} from '../room-three-d-twin.js';

test('rectangle produces one floor and four wall segments', () => {
    const result = buildExtrudedRoomGeometry([[0, 0], [1, 0], [1, 1], [0, 1]], 3.2);

    assert.equal(result.valid, true);
    assert.ok(result.floorGeometry);
    assert.equal(result.wallSegments.length, 4);
    assert.equal(result.ceilingHeight, 3.2);
});

test('irregular room produces one wall per boundary edge', () => {
    const boundary = [[0, 0], [0.8, 0], [1, 0.4], [0.55, 1], [0, 0.7]];
    const result = buildExtrudedRoomGeometry(boundary, 2.8);

    assert.equal(result.valid, true);
    assert.equal(result.wallSegments.length, boundary.length);
    assert.ok(result.wallSegments.every((segment) => segment.length > 0));
});

test('empty and degenerate polygons return invalid scene result', () => {
    assert.equal(buildExtrudedRoomGeometry([], 3).valid, false);
    assert.equal(buildExtrudedRoomGeometry([[0, 0], [0, 0], [0, 0]], 3).valid, false);
});

test('map positions are converted to room local coordinates', () => {
    assert.deepEqual(
        toRoomLocalPosition([0.3, 0.4], { minX: 0.1, minY: 0.1, width: 0.4, height: 0.6 }),
        [0.5, 0.5],
    );
});

test('renderer fallback preserves the 2D action', () => {
    assert.deepEqual(rendererFallbackState(false), {
        available: false,
        title: '3D unavailable',
        action: 'Room map',
    });
    assert.equal(rendererFallbackState(true).available, true);
    assert.equal(rendererFallbackState(true, new Error('renderer failed')).available, false);
});

test('camera orbit is centred on the complete room model', () => {
    const view = calculateOrbitView({
        min: [-5.7, -0.61, -5.7],
        max: [5.7, 3.32, 5.7],
    }, 16 / 9);

    assert.deepEqual(view.target, [0, 1.355, 0]);
    assert.ok(view.distance > 0);
});

test('camera moves farther away on a narrow viewport to keep the model visible', () => {
    const bounds = {
        min: [-5.7, -0.61, -5.7],
        max: [5.7, 3.32, 5.7],
    };

    const landscape = calculateOrbitView(bounds, 16 / 9);
    const portrait = calculateOrbitView(bounds, 3 / 4);

    assert.ok(portrait.distance > landscape.distance);
});

test('floor geometry lies on the same side as the walls', () => {
    const result = buildExtrudedRoomGeometry([[0, 0], [1, 0], [1, 0.5], [0, 0.5]], 3.2);
    result.floorGeometry.computeBoundingBox();
    const { min, max } = result.floorGeometry.boundingBox;
    const wallZ = result.wallSegments.flatMap((segment) => [segment.start[1], segment.end[1]]);

    assert.ok(Math.abs(min.z - Math.min(...wallZ)) < 1e-6);
    assert.ok(Math.abs(max.z - Math.max(...wallZ)) < 1e-6);
    assert.ok(Math.abs(max.y) < 1e-6);
});

test('saved asset appearance wins over the category default', () => {
    assert.deepEqual(resolveAssetAppearance({ category: 'Chemical', appearance: { shape: 'bin', color: '#2E7D32' } }), { shape: 'bin', color: '#2E7D32' });
    assert.deepEqual(resolveAssetAppearance({ category: 'Chemical', appearance: { shape: 'bin', color: 'red' } }), { shape: 'bin', color: '#5B6168' });
});

test('assets without a known appearance fall back to category then a generic box', () => {
    assert.equal(resolveAssetAppearance({ category: 'Electrical / IT' }).shape, 'rack');
    assert.equal(resolveAssetAppearance({ category: 'Safety Equipment', appearance: { shape: 'robot' } }).shape, 'extinguisher');
    assert.equal(resolveAssetAppearance({ category: 'General' }).shape, 'box');
});

test('every preset shape builds a mesh group standing on the floor', () => {
    ASSET_SHAPES.forEach((shape) => {
        const group = buildAssetShape(shape, '#336699');
        assert.ok(group.children.length > 0, shape);
        assert.ok(group.children.every((child) => child.position.y >= 0), shape);
    });
});

test('every preset stays inside one spot on the plan so the assistant can space items', () => {
    ASSET_SHAPES.forEach((shape) => {
        const size = new THREE.Box3().setFromObject(buildAssetShape(shape, '#336699')).getSize(new THREE.Vector3());
        assert.ok(size.x <= 1.2 && size.z <= 1.0, `${shape} is ${size.x.toFixed(2)} x ${size.z.toFixed(2)} m`);
    });
});

test('doors and exits are cut into the nearest wall, and loose features stay markers', () => {
    const { wallSegments } = buildExtrudedRoomGeometry([[0, 0], [1, 0], [1, 1], [0, 1]]);
    const exit = { id: 1, type: 'emergency_exit', position: [0.5, 0.97] };
    const door = { id: 2, type: 'door', position: [0.98, 0.3] };
    const middle = { id: 3, type: 'door', position: [0.5, 0.5] };
    const sign = { id: 4, type: 'assembly_point', position: [0.5, 0.99] };

    const openings = placeOpenings(wallSegments, [exit, door, middle, sign]);

    assert.deepEqual(openings.map((opening) => [opening.feature.id, opening.wallIndex, opening.width]), [[1, 2, 1.2], [2, 1, 1]]);
    assert.equal(openings[0].along, 5);
    assert.equal(openings[1].along, 3);
});

test('an opening near a corner is moved along so it fits inside its wall', () => {
    const { wallSegments } = buildExtrudedRoomGeometry([[0, 0], [1, 0], [1, 1], [0, 1]]);

    const [opening] = placeOpenings(wallSegments, [{ id: 1, type: 'emergency_exit', position: [0.02, 0.01] }]);

    assert.equal(opening.wallIndex, 0);
    assert.equal(opening.along, 0.75);
});

test('an exit marked outside the room, past a corner, is still cut into the nearest wall', () => {
    const polygon = [[0, 0], [1, 0], [1, 1], [0, 1]];
    const { wallSegments } = buildExtrudedRoomGeometry(polygon);
    const exit = { id: 1, type: 'emergency_exit', position: [-0.1, 1.1] };

    assert.deepEqual(placeOpenings(wallSegments, [exit]), []);
    const [opening] = placeOpenings(wallSegments, [exit], 0.8, polygon);

    assert.equal(opening.width, 1.2);
    assert.ok([0.75, 9.25].includes(opening.along));
});

test('a wall with openings is split into the solid pieces around them', () => {
    assert.deepEqual(solidWallPieces(10, []), [[0, 10]]);
    assert.deepEqual(solidWallPieces(10, [{ along: 5, width: 1.2 }]), [[0, 4.4], [5.6, 10]]);
    assert.deepEqual(solidWallPieces(10, [{ along: 7, width: 1 }, { along: 2, width: 1 }]), [[0, 1.5], [2.5, 6.5], [7.5, 10]]);
    assert.deepEqual(solidWallPieces(10, [{ along: 5, width: 2 }, { along: 5.5, width: 2 }]), [[0, 4], [6.5, 10]]);
});
