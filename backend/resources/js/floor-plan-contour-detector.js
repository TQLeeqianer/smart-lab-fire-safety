const DEFAULT_OPTIONS = {
    threshold: 180,
    minAreaRatio: 0.02,
    bridgeDoorGaps: true,
    maxDoorGapRatio: 0.09,
    minWallRunRatio: 0.04,
};

function bridgeLineGaps(walls, width, height, settings, horizontal) {
    if (!settings.bridgeDoorGaps) return;
    const axisLength = horizontal ? width : height;
    const lineCount = horizontal ? height : width;
    const maxGap = Math.max(2, Math.floor(axisLength * settings.maxDoorGapRatio));
    const minRun = Math.max(2, Math.floor(axisLength * settings.minWallRunRatio));
    const at = (line, position) => horizontal ? line * width + position : position * width + line;

    for (let line = 0; line < lineCount; line += 1) {
        const runs = [];
        let start = -1;
        for (let position = 0; position <= axisLength; position += 1) {
            const filled = position < axisLength && walls[at(line, position)] === 1;
            if (filled && start < 0) start = position;
            if (!filled && start >= 0) {
                runs.push([start, position - 1]);
                start = -1;
            }
        }
        for (let index = 0; index < runs.length - 1; index += 1) {
            const current = runs[index];
            const next = runs[index + 1];
            const gap = next[0] - current[1] - 1;
            const currentLength = current[1] - current[0] + 1;
            const nextLength = next[1] - next[0] + 1;
            if (gap < 1 || gap > maxGap || currentLength < minRun || nextLength < minRun) continue;
            for (let position = current[1] + 1; position < next[0]; position += 1) {
                walls[at(line, position)] = 1;
            }
        }
    }
}

export function detectRoomContours(source, options = {}) {
    const { width, height, data } = source ?? {};
    if (!Number.isInteger(width) || !Number.isInteger(height) || width < 3 || height < 3 || data?.length !== width * height * 4) {
        return [];
    }

    const settings = { ...DEFAULT_OPTIONS, ...options };
    const count = width * height;
    const walls = new Uint8Array(count);
    const visited = new Uint8Array(count);
    const queue = new Int32Array(count);

    for (let index = 0; index < count; index += 1) {
        const offset = index * 4;
        const luminance = data[offset] * 0.2126 + data[offset + 1] * 0.7152 + data[offset + 2] * 0.0722;
        walls[index] = data[offset + 3] > 0 && luminance <= settings.threshold ? 1 : 0;
    }
    bridgeLineGaps(walls, width, height, settings, true);
    bridgeLineGaps(walls, width, height, settings, false);

    const components = [];
    for (let start = 0; start < count; start += 1) {
        if (walls[start] || visited[start]) continue;

        let head = 0;
        let tail = 0;
        let area = 0;
        let touchesBorder = false;
        let minX = width;
        let minY = height;
        let maxX = 0;
        let maxY = 0;
        queue[tail++] = start;
        visited[start] = 1;

        while (head < tail) {
            const index = queue[head++];
            const x = index % width;
            const y = Math.floor(index / width);
            area += 1;
            minX = Math.min(minX, x);
            minY = Math.min(minY, y);
            maxX = Math.max(maxX, x);
            maxY = Math.max(maxY, y);
            touchesBorder ||= x === 0 || y === 0 || x === width - 1 || y === height - 1;

            const neighbours = [index - 1, index + 1, index - width, index + width];
            for (const neighbour of neighbours) {
                if (neighbour < 0 || neighbour >= count || walls[neighbour] || visited[neighbour]) continue;
                const neighbourX = neighbour % width;
                if (Math.abs(neighbourX - x) > 1) continue;
                visited[neighbour] = 1;
                queue[tail++] = neighbour;
            }
        }

        if (!touchesBorder && area / count >= settings.minAreaRatio) {
            components.push({ area, minX, minY, maxX, maxY });
        }
    }

    return components
        .sort((a, b) => b.area - a.area || a.minX - b.minX || a.minY - b.minY)
        .map((component, index) => ({
            id: `room-${index + 1}`,
            confidence: 0.9,
            polygon: [
                [component.minX / width, component.minY / height],
                [(component.maxX + 1) / width, component.minY / height],
                [(component.maxX + 1) / width, (component.maxY + 1) / height],
                [component.minX / width, (component.maxY + 1) / height],
            ],
        }));
}
