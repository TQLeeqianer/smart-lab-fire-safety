import test from 'node:test';
import assert from 'node:assert/strict';

import {
    advanceBoard, advanceRoom, boardReport, createBoardState, createRoomState, FLAME_AFTER_SECONDS, FULL_BATTERY, heartbeatLost, isIncident, LOOSE_DROP, readSensors, toggleBoardProblem, wireGlitch,
} from '../device-simulator.js';

const thresholds = { temperature_threshold: '45.00', smoke_threshold: 450 };
const run = (scenario, seconds, step = 2) => {
    let state = { ...createRoomState(), scenario };
    const history = [state];
    for (let elapsed = 0; elapsed < seconds; elapsed += step) {
        state = advanceRoom(state, step, thresholds);
        history.push(state);
    }
    return history;
};
const perMinute = (history, key, seconds, step = 2) => (history.at(-1)[key] - history.at(-1 - seconds / step)[key]) * (60 / seconds);

test('a normal room stays steady and reports at the slow pace', () => {
    const history = run('normal', 120);
    assert.equal(history.at(-1).temperature, 26);
    assert.equal(history.at(-1).smoke, 120);
    assert.equal(isIncident(history.at(-1), thresholds), false);
});

test('overheating stays under the 8 C a minute warning rule but passes the alarm level', () => {
    const history = run('overheat', 240);
    assert.ok(perMinute(history, 'temperature', 40) < 8);
    assert.ok(history.at(-1).temperature >= 45);
    assert.equal(history.at(-1).flame, false);
});

test('a fire climbs fast enough to warn, then shows a flame', () => {
    const history = run('fire', 120);
    assert.ok(perMinute(history.slice(0, 16), 'temperature', 20) >= 8, 'warning within the first 30 seconds');
    assert.equal(history.find((state) => state.scenarioSeconds === FLAME_AFTER_SECONDS - 2).flame, false);
    assert.equal(history.at(-1).flame, true);
    assert.ok(history.at(-1).temperature >= 45);
});

test('smouldering raises smoke fast while heat barely moves', () => {
    const history = run('smoulder', 60);
    assert.ok(history.at(-1).smoke - history[0].smoke >= 450 * 0.25);
    assert.ok(history.at(-1).temperature - history[0].temperature < 2);
});

test('back to normal settles the readings and clears the flame', () => {
    let state = run('fire', 120).at(-1);
    state = { ...state, scenario: 'recover', scenarioSeconds: 0 };
    for (let i = 0; i < 300; i++) state = advanceRoom(state, 2, thresholds);
    assert.deepEqual([state.temperature, state.smoke, state.flame], [26, 120, false]);
});

test('sensor readings fit the device API limits', () => {
    const reading = readSensors({ temperature: 26.04, humidity: 55, smoke: 5000, flame: false }, () => 1);
    assert.deepEqual(reading, { temperature: 26.2, humidity: 55.5, smoke_level: 4095, flame_detected: false });
});

test('a healthy board reports a full battery and a good signal, and loses no heartbeats', () => {
    const board = advanceBoard(createBoardState(), 600);
    assert.deepEqual(boardReport(board, () => 0), { battery_percentage: FULL_BATTERY, wifi_rssi: -55 });
    assert.equal(heartbeatLost(board, () => 0), false);
});

test('board problems drain the battery, weaken the signal and lose heartbeats until fixed', () => {
    let board = toggleBoardProblem(createBoardState(), 'drain');
    board = advanceBoard(board, 600);
    assert.equal(boardReport(board, () => 0).battery_percentage, 66, '3% a minute for 10 minutes');
    assert.equal(advanceBoard(board, 10_000).battery, 1, 'never below 1%');

    board = toggleBoardProblem(toggleBoardProblem(board, 'weak'), 'patchy');
    assert.equal(boardReport(board, () => 0).wifi_rssi, -88);
    assert.equal(heartbeatLost(board, () => 0.1), true);
    assert.equal(heartbeatLost(board, () => 0.9), false);

    board = toggleBoardProblem(board, 'drain');
    assert.equal(board.battery, FULL_BATTERY, 'fixing the drain fits a new battery');
    assert.deepEqual(board.problems, ['weak', 'patchy']);
});

test('a loose sensor wire drops one temperature reading now and then, never raising it, until fixed', () => {
    const reading = { temperature: 26.4, humidity: 55, smoke_level: 120, flame_detected: false };
    let board = toggleBoardProblem(createBoardState(), 'loose');
    assert.equal(wireGlitch(reading, board, () => 0.1).temperature, Math.round((26.4 - LOOSE_DROP) * 10) / 10);
    assert.deepEqual(wireGlitch(reading, board, () => 0.9), reading);
    board = toggleBoardProblem(board, 'loose');
    assert.deepEqual(wireGlitch(reading, board, () => 0.1), reading);
});
