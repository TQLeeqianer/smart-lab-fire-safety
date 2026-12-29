// Safety answers for the 3D room: what the sensors cannot see, what a fire reaches first, which way out and which
// extinguisher to grab. Positions use the room-normalised coordinates of the scene payload, where the room's longest
// side spans 0..1. The 3D view draws that side 10 m across, so every distance here is an estimate on that scale.

export const ROOM_METRES = 10;
// Typical reach of the ESP32 smoke and flame sensors used in this project.
export const SENSOR_REACH_METRES = 3;
// Nobody should walk closer than this to the fire.
export const FIRE_KEEP_OUT_METRES = 1.5;
export const DANGER_BANDS = [1, 3, 5];
// Common guideline for labs with flammable liquids: an extinguisher within 15 m.
export const EXTINGUISHER_MAX_METRES = 15;
const CELL_METRES = 0.25;
const ITEM_CLEARANCE_METRES = 0.35;

export const metresBetween = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1]) * ROOM_METRES;

const roundMetres = (value) => Math.round(value * 10) / 10;

export const pointInPolygon = ([x, y], polygon) => {
    let inside = false;
    for (let i = 0, j = polygon.length - 1; i < polygon.length; j = i++) {
        const [xi, yi] = polygon[i];
        const [xj, yj] = polygon[j];
        if ((yi > y) !== (yj > y) && x < ((xj - xi) * (y - yi)) / ((yj - yi) || 0.000001) + xi) inside = !inside;
    }
    return inside;
};

export const buildFloorGrid = (polygon, cellMetres = CELL_METRES) => {
    const step = cellMetres / ROOM_METRES;
    const xs = polygon.map((point) => point[0]);
    const ys = polygon.map((point) => point[1]);
    const originX = Math.min(...xs);
    const originY = Math.min(...ys);
    const cols = Math.max(1, Math.ceil((Math.max(...xs) - originX) / step));
    const rows = Math.max(1, Math.ceil((Math.max(...ys) - originY) / step));
    const cells = [];
    for (let row = 0; row < rows; row++) {
        for (let col = 0; col < cols; col++) {
            const centre = [originX + (col + 0.5) * step, originY + (row + 0.5) * step];
            cells.push({ col, row, centre, inside: pointInPolygon(centre, polygon) });
        }
    }
    return { step, cols, rows, originX, originY, cells };
};

const cellAt = (grid, [x, y]) => {
    const col = Math.min(grid.cols - 1, Math.max(0, Math.floor((x - grid.originX) / grid.step)));
    const row = Math.min(grid.rows - 1, Math.max(0, Math.floor((y - grid.originY) / grid.step)));
    return row * grid.cols + col;
};

const isOnline = (sensor) => sensor.online !== false;

/** Which part of the floor at least one working sensor can see, which items no sensor watches, and the best spot for one more sensor. */
export const analyseCoverage = ({ polygon, sensors = [], assets = [], reachMetres = SENSOR_REACH_METRES }) => {
    const grid = buildFloorGrid(polygon);
    const working = sensors.filter(isOnline);
    const watches = (point) => working.some((sensor) => metresBetween(sensor.position, point) <= reachMetres);
    const covered = grid.cells.map((cell) => cell.inside && watches(cell.centre));
    const insideCells = grid.cells.filter((cell) => cell.inside);
    const coveredCount = covered.filter(Boolean).length;
    const unwatchedAssets = assets.filter((asset) => !watches(asset.position));
    let suggestion = null;
    if (coveredCount < insideCells.length || unwatchedAssets.length) {
        // An unwatched item counts like a few square metres of floor, so the suggestion leans towards protecting equipment.
        let best = -1;
        insideCells.filter((cell) => cell.col % 2 === 0 && cell.row % 2 === 0).forEach((candidate) => {
            const floorGain = grid.cells.filter((cell, index) => cell.inside && !covered[index] && metresBetween(candidate.centre, cell.centre) <= reachMetres).length;
            const itemGain = unwatchedAssets.filter((asset) => metresBetween(candidate.centre, asset.position) <= reachMetres).length * 48;
            if (floorGain + itemGain > best) {
                best = floorGain + itemGain;
                suggestion = candidate.centre;
            }
        });
    }
    return {
        grid,
        covered,
        ratio: insideCells.length ? coveredCount / insideCells.length : 0,
        reachMetres,
        workingSensors: working.length,
        offlineSensors: sensors.length - working.length,
        unwatchedAssets,
        suggestion,
    };
};

/** Items sorted by how close they are to the fire, each tagged with the first danger band it falls inside. */
export const rankByDistance = (source, assets = [], bands = DANGER_BANDS) => assets
    .map((asset) => {
        const metres = roundMetres(metresBetween(source, asset.position));
        return { asset, metres, band: bands.find((band) => metres <= band) ?? null };
    })
    .sort((a, b) => a.metres - b.metres || (b.asset.estimatedValue ?? 0) - (a.asset.estimatedValue ?? 0));

const NEIGHBOURS = [[1, 0], [-1, 0], [0, 1], [0, -1], [1, 1], [1, -1], [-1, 1], [-1, -1]];

/** A* over the floor grid. Cells near the fire cost more, so routes keep their distance even when a shorter way exists. */
const findPath = (grid, walkable, start, goal, fireDistance) => {
    const total = grid.cells.length;
    const cost = new Float64Array(total).fill(Infinity);
    const from = new Int32Array(total).fill(-1);
    const open = new Set([start]);
    const score = new Float64Array(total).fill(Infinity);
    const heuristic = (index) => metresBetween(grid.cells[index].centre, grid.cells[goal].centre);
    cost[start] = 0;
    score[start] = heuristic(start);
    while (open.size) {
        let current = -1;
        open.forEach((index) => { if (current === -1 || score[index] < score[current]) current = index; });
        if (current === goal) break;
        open.delete(current);
        const { col, row } = grid.cells[current];
        NEIGHBOURS.forEach(([dc, dr]) => {
            const nc = col + dc;
            const nr = row + dr;
            if (nc < 0 || nr < 0 || nc >= grid.cols || nr >= grid.rows) return;
            const next = nr * grid.cols + nc;
            if (!walkable[next]) return;
            // No cutting corners past a blocked cell.
            if (dc && dr && (!walkable[row * grid.cols + nc] || !walkable[nr * grid.cols + col])) return;
            const penalty = 1 + 2 * Math.max(0, (DANGER_BANDS[1] - fireDistance[next]) / DANGER_BANDS[1]);
            const tentative = cost[current] + Math.hypot(dc, dr) * grid.step * ROOM_METRES * penalty;
            if (tentative < cost[next]) {
                from[next] = current;
                cost[next] = tentative;
                score[next] = tentative + heuristic(next);
                open.add(next);
            }
        });
    }
    if (from[goal] === -1 && goal !== start) return null;
    const cells = [goal];
    while (cells[0] !== start) cells.unshift(from[cells[0]]);
    return cells;
};

const nearestWalkable = (grid, walkable, point) => {
    let best = -1;
    let bestDistance = Infinity;
    grid.cells.forEach((cell, index) => {
        if (!walkable[index]) return;
        const distance = metresBetween(cell.centre, point);
        if (distance < bestDistance) {
            best = index;
            bestDistance = distance;
        }
    });
    return best;
};

// Grid routes zigzag, so keep only the turns: from each point, jump to the furthest later point in a clear straight line.
const straighten = (grid, walkable, points) => {
    const clear = (a, b) => {
        const samples = Math.ceil(metresBetween(a, b) / (grid.step * ROOM_METRES * 0.5));
        for (let step = 1; step < samples; step++) {
            const t = step / samples;
            if (!walkable[cellAt(grid, [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t])]) return false;
        }
        return true;
    };
    const result = [points[0]];
    let current = 0;
    while (current < points.length - 1) {
        let next = points.length - 1;
        while (next > current + 1 && !clear(points[current], points[next])) next--;
        result.push(points[next]);
        current = next;
    }
    return result;
};

const lengthOf = (points) => points.slice(1).reduce((sum, point, index) => sum + metresBetween(points[index], point), 0);

const distanceToFire = (point, flames) => flames.reduce((nearest, flame) => Math.min(nearest, metresBetween(point, flame)), Infinity);

/**
 * The way out for people near the fire: from the edge of the keep-out zone to the exit with the shortest safe walk.
 * Exits inside the keep-out zone, or with no walkable way round the fire and the furniture, are reported as blocked.
 * `fire` lists any floor already burning besides the source, as predicted by predictSpread(). `from` is where the person
 * stands when that is not right by the source, such as where they stood when the fire started.
 */
export const planEvacuation = ({ polygon, source, exits = [], assets = [], keepOutMetres = FIRE_KEEP_OUT_METRES, fire = [], from = source }) => {
    if (!exits.length) return { reason: 'no-exit', exit: null, path: [], blockedExits: [] };
    const grid = buildFloorGrid(polygon);
    const flames = [source, ...fire];
    const fireDistance = grid.cells.map((cell) => distanceToFire(cell.centre, flames));
    const walkable = grid.cells.map((cell, index) => cell.inside
        && fireDistance[index] > keepOutMetres
        && !assets.some((asset) => metresBetween(cell.centre, asset.position) < ITEM_CLEARANCE_METRES));
    const start = nearestWalkable(grid, walkable, from);
    if (start === -1) return { reason: 'no-floor', exit: null, path: [], blockedExits: exits };
    const blockedExits = [];
    let best = null;
    exits.forEach((exit) => {
        if (distanceToFire(exit.position, flames) <= keepOutMetres) {
            blockedExits.push(exit);
            return;
        }
        const goal = nearestWalkable(grid, walkable, exit.position);
        const cells = goal === -1 ? null : findPath(grid, walkable, start, goal, fireDistance);
        if (!cells) {
            blockedExits.push(exit);
            return;
        }
        const path = [...straighten(grid, walkable, cells.map((index) => grid.cells[index].centre)), exit.position];
        const metres = lengthOf(path);
        if (!best || metres < best.metres) best = { exit, path, metres };
    });
    if (!best) return { reason: 'all-blocked', exit: null, path: [], blockedExits };
    return { reason: null, exit: best.exit, path: best.path, metres: roundMetres(best.metres), blockedExits };
};

/** The closest extinguisher that can be reached without walking into the fire, and any that are too close to use. */
export const nearestExtinguisher = ({ source, extinguishers = [], keepOutMetres = FIRE_KEEP_OUT_METRES, maxMetres = EXTINGUISHER_MAX_METRES, fire = [] }) => {
    const ranked = extinguishers
        .map((asset) => ({ asset, metres: roundMetres(distanceToFire(asset.position, [source, ...fire])) }))
        .sort((a, b) => a.metres - b.metres);
    const tooClose = ranked.filter((item) => item.metres <= keepOutMetres);
    const usable = ranked.find((item) => item.metres > keepOutMetres) ?? null;
    return {
        reason: !ranked.length ? 'none' : !usable ? 'all-too-close' : usable.metres > maxMetres ? 'too-far' : null,
        nearest: usable,
        tooClose,
    };
};

// Fire spread. Rough planning figures, not a fire engineering model: on bare floor a small lab fire creeps about a metre
// a minute, faster when the sensor shows a steep temperature climb, and much faster where it reaches things that burn well.
export const SPREAD_STEPS = [0, 30, 60, 180];
const FLOOR_SPREAD_METRES_PER_SECOND = 0.02;
// Same level as the "Rapid Temperature Rise" warning: a climb this steep or steeper speeds the spread up, up to 3 times.
const RISE_WARNING_PER_MINUTE = 8;
// Items heat the floor around them, so the fire speeds up as it nears them, fading out over this distance.
const FUEL_REACH_METRES = 1.5;
const FUEL_FACTOR = { Critical: 6, High: 4, Medium: 2 };
const SAFETY_CATEGORY = 'Safety Equipment';
// Bigger than a waste bin fire: responders should leave rather than fight it (same rule as the fire card).
export const FIGHTABLE_SQUARE_METRES = 1;

/** Floor spread speed in metres per second. A detected flame counts as at least a moderately steep climb. */
export const spreadSpeed = ({ risePerMinute = null, flame = false } = {}) => {
    const rise = Math.max(Number(risePerMinute) || 0, flame ? RISE_WARNING_PER_MINUTE * 1.5 : 0);
    return FLOOR_SPREAD_METRES_PER_SECOND * Math.min(3, Math.max(1, rise / RISE_WARNING_PER_MINUTE));
};

const fuelFactor = (asset) => (asset.category === SAFETY_CATEGORY ? 1 : FUEL_FACTOR[asset.risk] ?? 1);

/**
 * When the fire reaches each part of the floor, starting at the sensor: a shortest-time search over the floor grid where
 * floor near flammable items is crossed faster. Walls stop it; items do not, since they burn.
 * Returns the seconds each cell catches, plus each item and exit with the time the fire reaches or cuts it off.
 */
export const predictSpread = ({ polygon, source, assets = [], exits = [], risePerMinute = null, flame = false, keepOutMetres = FIRE_KEEP_OUT_METRES }) => {
    const grid = buildFloorGrid(polygon);
    const speed = spreadSpeed({ risePerMinute, flame });
    const fuel = grid.cells.map((cell) => assets.reduce((factor, asset) => Math.max(
        factor,
        1 + (fuelFactor(asset) - 1) * Math.max(0, 1 - metresBetween(cell.centre, asset.position) / FUEL_REACH_METRES),
    ), 1));
    const arrival = new Float64Array(grid.cells.length).fill(Infinity);
    const start = grid.cells[cellAt(grid, source)].inside ? cellAt(grid, source) : nearestWalkable(grid, grid.cells.map((cell) => cell.inside), source);
    const done = new Uint8Array(grid.cells.length);
    if (start !== -1) arrival[start] = 0;
    for (let round = 0; start !== -1 && round < grid.cells.length; round++) {
        let current = -1;
        arrival.forEach((seconds, index) => { if (!done[index] && seconds < Infinity && (current === -1 || seconds < arrival[current])) current = index; });
        if (current === -1) break;
        done[current] = 1;
        const { col, row } = grid.cells[current];
        NEIGHBOURS.forEach(([dc, dr]) => {
            const nc = col + dc;
            const nr = row + dr;
            if (nc < 0 || nr < 0 || nc >= grid.cols || nr >= grid.rows) return;
            const next = nr * grid.cols + nc;
            if (done[next] || !grid.cells[next].inside) return;
            const metres = Math.hypot(dc, dr) * grid.step * ROOM_METRES;
            const seconds = arrival[current] + metres / (speed * (fuel[current] + fuel[next]) / 2);
            if (seconds < arrival[next]) arrival[next] = seconds;
        });
    }
    const catchesAt = (point, reach) => grid.cells.reduce((earliest, cell, index) => (
        cell.inside && metresBetween(cell.centre, point) <= reach ? Math.min(earliest, arrival[index]) : earliest
    ), Infinity);
    return {
        grid,
        arrival,
        speed,
        squareMetres: (seconds) => arrival.filter((value) => value <= seconds).length * (grid.step * ROOM_METRES) ** 2,
        burning: (seconds) => grid.cells.filter((cell, index) => arrival[index] <= seconds).map((cell) => cell.centre),
        items: assets.filter((asset) => asset.category !== SAFETY_CATEGORY)
            .map((asset) => ({ asset, seconds: Math.round(catchesAt(asset.position, grid.step * ROOM_METRES)) }))
            .filter((item) => Number.isFinite(item.seconds))
            .sort((a, b) => a.seconds - b.seconds),
        exits: exits.map((exit) => ({ exit, seconds: Math.round(catchesAt(exit.position, keepOutMetres)) }))
            .sort((a, b) => a.seconds - b.seconds),
    };
};

/** "45 s", "1 min 20 s", "3 min": short enough for a label in the 3D view. */
export const formatSeconds = (seconds) => {
    const rounded = Math.round(seconds);
    if (rounded < 60) return `${rounded} s`;
    const rest = rounded % 60;
    return rest ? `${Math.floor(rounded / 60)} min ${rest} s` : `${rounded / 60} min`;
};

/** The 3D room's text box: what must not be used on a fire in this room, why, and what to take instead. */
export const fireNotes = (advice) => {
    if (!advice?.headline) return { title: null, items: [], use: null, short: null };
    const avoid = advice.avoid ?? [];
    const names = avoid.map(({ what }) => what.toLowerCase().replace('co2', 'CO2'));
    const use = advice.use ? `${names.length ? 'Use instead' : 'Use'}: ${advice.use}.` : null;
    return {
        title: names.length ? `Do not use ${names.join(' or ')} on a fire here` : advice.headline,
        items: avoid.map(({ what, why }) => ({ text: `No ${what.toLowerCase().replace('co2', 'CO2')}: ${why}.`, tone: 'danger' })),
        use,
        // One line for a live alert, where the box already lists what is at risk.
        short: names.length ? { text: `Do not use ${names.join(' or ')}. ${use ?? ''}`.trim(), tone: 'danger' } : null,
    };
};
