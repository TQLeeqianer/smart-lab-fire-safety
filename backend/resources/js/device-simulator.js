// A virtual ESP32 that runs in the browser and talks to the system exactly like the real firmware: it reads its
// configuration, sends heartbeats and readings with its device key, and switches to fast incident reporting when
// something is wrong. The room it "measures" follows the scenario the admin picks.

export const SCENARIOS = {
    normal: 'Normal',
    overheat: 'Equipment overheating',
    fire: 'Fire starting',
    smoulder: 'Smouldering',
    recover: 'Back to normal',
};

const NORMAL = { temperature: 26, humidity: 55, smoke: 120 };
// Seconds into "Fire starting" when the flame sensor sees an open flame.
export const FLAME_AFTER_SECONDS = 90;

export const createRoomState = () => ({ ...NORMAL, flame: false, scenario: 'normal', scenarioSeconds: 0 });

const toward = (value, target, perSecond, seconds) => value + Math.sign(target - value) * Math.min(Math.abs(target - value), perSecond * seconds);

/** Moves the virtual room forward by `seconds` under its current scenario. */
export const advanceRoom = (state, seconds, thresholds) => {
    const next = { ...state, scenarioSeconds: state.scenarioSeconds + seconds };
    if (state.scenario === 'overheat') {
        // 6 C a minute stays under the 8 C a minute early-warning rule, so only the fixed threshold catches it.
        next.temperature = Math.min(state.temperature + 0.1 * seconds, Number(thresholds.temperature_threshold) + 8);
        next.smoke = toward(state.smoke, NORMAL.smoke + 40, 1, seconds);
    } else if (state.scenario === 'fire') {
        // 15 C a minute with smoke building, then an open flame.
        next.temperature = Math.min(state.temperature + 0.25 * seconds, 95);
        next.smoke = Math.min(state.smoke + 3 * seconds, 4000);
        next.flame = next.scenarioSeconds >= FLAME_AFTER_SECONDS;
    } else if (state.scenario === 'smoulder') {
        next.smoke = Math.min(state.smoke + 4 * seconds, 4000);
        next.temperature = state.temperature + seconds / 60;
    } else {
        next.temperature = toward(state.temperature, NORMAL.temperature, 0.3, seconds);
        next.smoke = toward(state.smoke, NORMAL.smoke, 15, seconds);
        next.flame = false;
    }
    next.humidity = Math.max(20, NORMAL.humidity - (next.temperature - NORMAL.temperature) * 0.6);
    return next;
};

/** What the sensors report, with a little measurement noise. `noise` returns a number between -1 and 1. */
export const readSensors = (state, noise = () => Math.random() * 2 - 1) => ({
    temperature: Math.round((state.temperature + noise() * 0.15) * 10) / 10,
    humidity: Math.round((state.humidity + noise() * 0.5) * 10) / 10,
    smoke_level: Math.max(0, Math.min(4095, Math.round(state.smoke + noise() * 5))),
    flame_detected: state.flame,
});

/** Like the firmware: report every couple of seconds while anything looks wrong, otherwise at the normal pace. */
export const isIncident = (state, thresholds) => state.scenario !== 'normal'
    || state.flame
    || state.temperature >= Number(thresholds.temperature_threshold) * 0.8
    || state.smoke >= Number(thresholds.smoke_threshold) * 0.8;

// Problems with the board itself, so the "may go offline soon" forecast and the reading checks on the Sensors page
// can be shown.
export const BOARD_PROBLEMS = {
    drain: 'Battery draining',
    weak: 'Weak Wi-Fi',
    patchy: 'Patchy connection',
    loose: 'Loose sensor wire',
};
export const FULL_BATTERY = 96;
// About 3% a minute: from full to empty in roughly half an hour, quick enough to watch the forecast react.
export const DRAIN_PER_SECOND = 0.05;
// Share of heartbeats a patchy connection loses.
export const PATCHY_LOSS = 0.6;
// Share of readings a loose temperature sensor wire spoils, and how far it pulls the temperature down. A drop, not a
// rise, so the glitch never sets off a fire alarm.
export const LOOSE_GLITCH = 0.3;
export const LOOSE_DROP = 12;

export const createBoardState = () => ({ battery: FULL_BATTERY, problems: [] });

export const advanceBoard = (board, seconds) => (board.problems.includes('drain')
    ? { ...board, battery: Math.max(1, board.battery - DRAIN_PER_SECOND * seconds) }
    : board);

/** Turning a problem off fixes it: a drained battery is swapped for a full one. */
export const toggleBoardProblem = (board, problem) => {
    const on = board.problems.includes(problem);
    return {
        battery: on && problem === 'drain' ? FULL_BATTERY : board.battery,
        problems: on ? board.problems.filter((item) => item !== problem) : [...board.problems, problem],
    };
};

/** Battery and signal as the board reports them. `noise` returns a number between -1 and 1. */
export const boardReport = (board, noise = () => Math.random() * 2 - 1) => ({
    battery_percentage: Math.round(board.battery),
    wifi_rssi: Math.round((board.problems.includes('weak') ? -88 : -55) + noise() * 3),
});

/** A loose wire now and then gives one temperature far too low; the next reading is back to normal. */
export const wireGlitch = (reading, board, random = Math.random) => (board.problems.includes('loose') && random() < LOOSE_GLITCH
    ? { ...reading, temperature: Math.round((reading.temperature - LOOSE_DROP) * 10) / 10 }
    : reading);

/** Whether this heartbeat gets lost on the way. `random` returns a number between 0 and 1. */
export const heartbeatLost = (board, random = Math.random) => board.problems.includes('patchy') && random() < PATCHY_LOSS;

const FIRMWARE = 'virtual-esp32 1.0';
const TICK_MS = 1000;
const LOG_LIMIT = 40;

// One virtual board per browser tab. It keeps running while the admin opens other pages, like a real device would.
let device = null;
let keyListenerReady = false;
const readyRoots = new WeakSet();

const keyStorage = (nodeCode) => `device-simulator:${nodeCode}`;
const readStoredKey = (nodeCode) => {
    try {
        return window.sessionStorage.getItem(keyStorage(nodeCode)) ?? '';
    } catch {
        return '';
    }
};
const storeKey = (nodeCode, key) => {
    try {
        window.sessionStorage.setItem(keyStorage(nodeCode), key);
    } catch {
        // Private windows can block storage; the key then lasts until the tab reloads.
    }
};

const createDevice = (nodeCode, key) => {
    let sequence = 0;
    const nextSequence = () => (sequence = Math.max(Date.now(), sequence + 1));
    const listeners = new Set();
    const self = {
        nodeCode,
        state: createRoomState(),
        board: createBoardState(),
        thresholds: null,
        cadence: null,
        connected: false,
        log: [],
        sent: 0,
        alerts: 0,
        lastReadingAt: 0,
        lastHeartbeatAt: 0,
        lastTickAt: 0,
        timer: null,
        onChange: (listener) => {
            listeners.add(listener);
            return () => listeners.delete(listener);
        },
    };
    const changed = () => listeners.forEach((listener) => listener(self));
    const note = (text, tone = 'muted') => {
        self.log.unshift({ at: new Date(), text, tone });
        self.log.length = Math.min(self.log.length, LOG_LIMIT);
        changed();
    };
    const request = async (method, path, body) => {
        const response = await fetch(path, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Device-Key': key },
            body: body ? JSON.stringify(body) : undefined,
        });
        const data = await response.json().catch(() => ({}));
        return { status: response.status, ok: response.ok, data };
    };
    const fail = (result, what) => {
        const reason = result.status === 401 ? 'the device key does not match this sensor'
            : result.status === 409 ? 'this sensor is switched off (Inactive)'
                : result.status === 422 ? (result.data.message ?? 'the data was rejected')
                    : result.status === 0 ? 'the server could not be reached' : `the server answered ${result.status}`;
        note(`${what} failed: ${reason}.`, 'danger');
        if ([401, 409].includes(result.status)) self.disconnect();
    };
    const sendHeartbeat = async () => {
        self.lastHeartbeatAt = Date.now();
        if (heartbeatLost(self.board)) {
            note('Heartbeat lost on the way (patchy connection)', 'warning');
            return;
        }
        const result = await request('POST', '/api/device/heartbeat', {
            node_code: nodeCode,
            device_sequence: nextSequence(),
            incident_mode: isIncident(self.state, self.thresholds),
            ...boardReport(self.board),
            firmware_version: FIRMWARE,
            reported_at: new Date().toISOString(),
        }).catch(() => ({ status: 0 }));
        if (result.ok) note('Heartbeat sent');
        else fail(result, 'Heartbeat');
    };
    const sendReading = async () => {
        self.lastReadingAt = Date.now();
        const reading = wireGlitch(readSensors(self.state), self.board);
        const result = await request('POST', '/api/device/readings', {
            node_code: nodeCode,
            device_sequence_number: nextSequence(),
            ...reading,
            ...boardReport(self.board),
            firmware_version: FIRMWARE,
            recorded_at: new Date().toISOString(),
        }).catch(() => ({ status: 0 }));
        if (!result.ok) {
            fail(result, 'Reading');
            return;
        }
        self.sent += 1;
        const values = `${reading.temperature} °C, smoke ${reading.smoke_level}${reading.flame_detected ? ', flame' : ''}`;
        if (result.data.alert_created) {
            self.alerts += 1;
            note(`Reading sent (${values}). The system raised an alert.`, 'danger');
        } else {
            note(`Reading sent (${values})`);
        }
    };
    const tick = () => {
        const now = Date.now();
        const seconds = (now - self.lastTickAt) / 1000;
        self.state = advanceRoom(self.state, seconds, self.thresholds);
        self.board = advanceBoard(self.board, seconds);
        self.lastTickAt = now;
        const every = isIncident(self.state, self.thresholds) ? self.cadence.incident_reading_seconds : self.cadence.normal_reading_seconds;
        if (now - self.lastReadingAt >= every * 1000) sendReading();
        if (now - self.lastHeartbeatAt >= self.cadence.heartbeat_seconds * 1000) sendHeartbeat();
        changed();
    };
    self.connect = async () => {
        note('Connecting…');
        const result = await request('GET', `/api/device/configuration?node_code=${encodeURIComponent(nodeCode)}`).catch(() => ({ status: 0 }));
        if (!result.ok) {
            fail(result, 'Connecting');
            return false;
        }
        self.thresholds = result.data;
        self.cadence = result.data.cadence;
        self.connected = true;
        self.lastTickAt = Date.now();
        note(`Connected. Alarm levels: ${Number(result.data.temperature_threshold)} °C, smoke ${result.data.smoke_threshold}.`, 'success');
        sendHeartbeat();
        sendReading();
        self.timer = window.setInterval(tick, TICK_MS);
        return true;
    };
    self.disconnect = () => {
        window.clearInterval(self.timer);
        self.timer = null;
        if (self.connected) note('Disconnected. No more heartbeats, so the sensor will show as offline.', 'warning');
        self.connected = false;
        changed();
    };
    self.setScenario = (scenario) => {
        self.state = { ...self.state, scenario, scenarioSeconds: 0 };
        note(`Scenario: ${SCENARIOS[scenario]}`, 'accent');
        if (self.connected) sendReading();
    };
    self.toggleProblem = (problem) => {
        const on = !self.board.problems.includes(problem);
        self.board = toggleBoardProblem(self.board, problem);
        note(on ? `Board problem: ${BOARD_PROBLEMS[problem]}` : `Fixed: ${BOARD_PROBLEMS[problem]}${problem === 'drain' ? ' (new battery fitted)' : ''}`, on ? 'warning' : 'success');
    };
    self.sendNow = () => self.connected && sendReading();
    return self;
};

const formatTime = (date) => date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });

const render = (root, current) => {
    const live = current?.nodeCode === root.querySelector('[data-device-sim-node]')?.selectedOptions[0]?.dataset.nodeCode ? current : null;
    const connected = Boolean(live?.connected);
    root.dataset.connected = String(connected);
    root.querySelectorAll('[data-device-sim-scenario], [data-device-sim-send], [data-device-sim-problem]').forEach((button) => { button.disabled = !connected; });
    root.querySelectorAll('[data-device-sim-problem]').forEach((button) => button.setAttribute('aria-pressed', String(connected && live.board.problems.includes(button.dataset.deviceSimProblem))));
    root.querySelectorAll('[data-device-sim-scenario]').forEach((button) => button.setAttribute('aria-pressed', String(connected && live.state.scenario === button.dataset.deviceSimScenario)));
    const connect = root.querySelector('[data-device-sim-connect]');
    if (connect) connect.textContent = connected ? 'Disconnect' : 'Connect';
    const field = (name, value) => {
        const element = root.querySelector(`[data-device-sim-value="${name}"]`);
        if (element) element.textContent = value;
    };
    const state = live?.state;
    field('temperature', state ? `${state.temperature.toFixed(1)} °C` : '--');
    field('smoke', state ? String(Math.round(state.smoke)) : '--');
    field('flame', state ? (state.flame ? 'Detected' : 'None') : '--');
    field('humidity', state ? `${Math.round(state.humidity)} %` : '--');
    field('battery', live ? `${Math.round(live.board.battery)} %` : '--');
    field('wifi', live ? (live.board.problems.includes('weak') ? 'Weak' : 'Good') + (live.board.problems.includes('patchy') ? ', patchy' : '') : '--');
    field('status', !live ? 'Not connected' : !connected ? 'Disconnected'
        : isIncident(state, live.thresholds) ? `Incident mode: a reading every ${live.cadence.incident_reading_seconds} s`
            : `Normal mode: a reading every ${live.cadence.normal_reading_seconds} s`);
    field('sent', live ? `${live.sent} readings sent · ${live.alerts} alerts raised` : '');
    const log = root.querySelector('[data-device-sim-log]');
    if (log) {
        log.replaceChildren(...(live?.log ?? []).map((entry) => {
            const item = document.createElement('li');
            item.dataset.tone = entry.tone;
            const time = document.createElement('time');
            time.textContent = formatTime(entry.at);
            item.append(time, document.createTextNode(entry.text));
            return item;
        }));
    }
};

export const initializeDeviceSimulators = (scope = document) => {
    scope.querySelectorAll('[data-device-simulator]').forEach((root) => {
        // A WeakSet rather than a data attribute: going back restores a saved copy of the page, attributes included.
        if (readyRoots.has(root)) return;
        readyRoots.add(root);
        const select = root.querySelector('[data-device-sim-node]');
        const keyInput = root.querySelector('[data-device-sim-key]');
        const selectedCode = () => select?.selectedOptions[0]?.dataset.nodeCode ?? '';
        const refresh = () => render(root, device);
        const fillKey = () => {
            if (keyInput) keyInput.value = readStoredKey(selectedCode());
        };
        // Pick up a board that kept running while the admin was on another page.
        if (device && select) {
            const option = [...select.options].find((item) => item.dataset.nodeCode === device.nodeCode);
            if (option && select.value !== option.value) {
                select.value = option.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
        fillKey();
        // Listen for as long as this page is on screen; after navigating away the board keeps running unseen.
        const watch = () => {
            const stop = device.onChange(() => {
                if (root.isConnected) refresh();
                else stop();
            });
        };
        if (device) watch();
        select?.addEventListener('change', () => {
            fillKey();
            refresh();
        });
        root.querySelector('[data-device-sim-connect]')?.addEventListener('click', async () => {
            if (device?.connected && device.nodeCode === selectedCode()) {
                device.disconnect();
                return;
            }
            const key = keyInput?.value.trim() ?? '';
            if (!key) {
                // Say why nothing happened instead of only moving the cursor.
                keyInput?.setCustomValidity("Paste this sensor's device key first. Press Make a new key below if you do not have it.");
                keyInput?.reportValidity();
                keyInput?.addEventListener('input', () => keyInput.setCustomValidity(''), { once: true });
                keyInput?.focus();
                return;
            }
            device?.disconnect();
            storeKey(selectedCode(), key);
            device = createDevice(selectedCode(), key);
            watch();
            refresh();
            await device.connect();
        });
        root.querySelectorAll('[data-device-sim-scenario]').forEach((button) => button.addEventListener('click', () => device?.setScenario(button.dataset.deviceSimScenario)));
        root.querySelectorAll('[data-device-sim-problem]').forEach((button) => button.addEventListener('click', () => device?.toggleProblem(button.dataset.deviceSimProblem)));
        root.querySelector('[data-device-sim-send]')?.addEventListener('click', () => device?.sendNow());
        refresh();
    });
    if (!keyListenerReady && window.Livewire) {
        keyListenerReady = true;
        // A key generated on the page goes straight into the key field and this tab's storage, never into the page source.
        window.Livewire.on('device-simulator-key', ({ nodeCode, key }) => {
            storeKey(nodeCode, key);
            const root = document.querySelector('[data-device-simulator]');
            const input = root?.querySelector('[data-device-sim-key]');
            if (input && root.querySelector('[data-device-sim-node]')?.selectedOptions[0]?.dataset.nodeCode === nodeCode) input.value = key;
        });
    }
};
