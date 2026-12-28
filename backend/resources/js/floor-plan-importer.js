import { detectRoomContours } from './floor-plan-contour-detector';

const parseProposals = (root) => {
    try {
        return JSON.parse(root.querySelector('[data-floor-proposals]')?.textContent || '[]');
    } catch {
        return [];
    }
};

const emitProposals = (root, proposals, drawnId = null, roomId = null) => {
    root.dispatchEvent(new CustomEvent('floor-plan:proposals', { detail: { proposals, drawnId, roomId } }));
};

const parseFeatures = (root) => {
    try {
        return JSON.parse(root.querySelector('[data-floor-features]')?.textContent || '[]');
    } catch {
        return [];
    }
};

const draw = (canvas, image, proposals, manualPoints = [], features = []) => {
    const context = canvas.getContext('2d');
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    proposals.forEach((proposal, index) => {
        const points = proposal.polygon.map(([x, y]) => [x * canvas.width, y * canvas.height]);
        context.beginPath();
        points.forEach(([x, y], pointIndex) => pointIndex ? context.lineTo(x, y) : context.moveTo(x, y));
        context.closePath();
        context.fillStyle = 'rgba(184, 92, 47, 0.16)';
        context.strokeStyle = '#a84f28';
        context.lineWidth = Math.max(3, canvas.width / 420);
        context.fill();
        context.stroke();
        points.forEach(([x, y]) => {
            context.beginPath();
            context.arc(x, y, Math.max(7, canvas.width / 170), 0, Math.PI * 2);
            context.fillStyle = '#fffaf4';
            context.fill();
            context.stroke();
        });
        const centre = points.reduce((result, [x, y]) => [result[0] + x / points.length, result[1] + y / points.length], [0, 0]);
        context.fillStyle = '#28333b';
        context.font = `600 ${Math.max(16, canvas.width / 58)}px Inter, sans-serif`;
        context.fillText(`Boundary ${index + 1}`, centre[0] - 40, centre[1]);
    });
    if (manualPoints.length > 1) {
        context.beginPath();
        manualPoints.forEach(([x, y], pointIndex) => pointIndex ? context.lineTo(x * canvas.width, y * canvas.height) : context.moveTo(x * canvas.width, y * canvas.height));
        context.strokeStyle = '#d97745';
        context.lineWidth = Math.max(3, canvas.width / 420);
        context.setLineDash([12, 8]);
        context.stroke();
        context.setLineDash([]);
    }
    manualPoints.forEach(([x, y]) => {
        context.beginPath();
        context.arc(x * canvas.width, y * canvas.height, Math.max(7, canvas.width / 170), 0, Math.PI * 2);
        context.fillStyle = '#d97745';
        context.fill();
    });
    features.forEach((feature) => {
        const x = feature.map_x * canvas.width;
        const y = feature.map_y * canvas.height;
        context.save();
        context.translate(x, y);
        context.rotate((feature.rotation_deg || 0) * Math.PI / 180);
        context.fillStyle = feature.feature_type === 'emergency_exit' ? '#167454' : '#314851';
        context.fillRect(-12, -5, 24, 10);
        context.fillStyle = '#fff';
        context.beginPath();
        context.moveTo(6, 0);
        context.lineTo(-2, -4);
        context.lineTo(-2, 4);
        context.closePath();
        context.fill();
        context.restore();
    });
};

export const initializeFloorPlanImporter = (scope = document) => {
    scope.querySelectorAll('[data-floor-plan-importer]').forEach((root) => {
        const canvas = root.querySelector('[data-floor-plan-canvas]');
        const image = root.querySelector('[data-floor-plan-source]');
        if (!canvas || !image) return;
        if (root.__floorPlanCanvas === canvas) {
            root.__floorPlanRefresh?.();
            return;
        }
        root.__floorPlanCanvas = canvas;
        root.dataset.importerInitialized = 'true';

        let proposals = parseProposals(root);
        let features = parseFeatures(root);
        let manualMode = false;
        let featureType = null;
        let manualPoints = [];
        let drawingRoom = null;
        let dragging = null;
        const processing = root.querySelector('[data-floor-plan-processing]');

        const detect = () => {
            processing?.removeAttribute('hidden');
            const context = canvas.getContext('2d');
            context.drawImage(image, 0, 0, canvas.width, canvas.height);
            const pixels = context.getImageData(0, 0, canvas.width, canvas.height);
            proposals = detectRoomContours(pixels, { minAreaRatio: 0.025 });
            window.setTimeout(() => {
                processing?.setAttribute('hidden', '');
                draw(canvas, image, proposals, [], features);
                if (proposals.length) emitProposals(root, proposals);
            }, 700);
        };

        const load = () => {
            if (!image.naturalWidth) return;
            proposals = parseProposals(root);
            features = parseFeatures(root);
            canvas.width = image.naturalWidth;
            canvas.height = image.naturalHeight;
            if (proposals.length === 0) {
                detect();
            } else {
                processing?.setAttribute('hidden', '');
                draw(canvas, image, proposals, [], features);
            }
        };
        root.__floorPlanRefresh = () => {
            // Switching floors swaps the image source, so wait for the new drawing before sizing the canvas.
            if (image.complete && image.naturalWidth) load();
            else image.addEventListener('load', load, { once: true });
        };

        const showLoadError = () => {
            if (!processing) return;
            processing.removeAttribute('hidden');
            processing.innerHTML = '<strong>Floor plan image could not be loaded</strong><small>Upload the plan again or check that the storage link exists.</small>';
        };

        if (image.complete && image.naturalWidth) load();
        else if (image.complete) showLoadError();
        else {
            image.addEventListener('load', load, { once: true });
            image.addEventListener('error', showLoadError, { once: true });
        }

        const finishButton = () => root.querySelector('[data-finish-room]');
        const setManualMode = (enabled, room = null) => {
            manualMode = enabled;
            drawingRoom = room;
            const status = root.querySelector('[data-draw-status]');
            if (status) {
                status.hidden = !enabled;
                status.querySelector('span').textContent = `Drawing ${room?.name ?? 'a room'}: click each corner on the plan, then press Finish room.`;
            }
            manualPoints = [];
            root.querySelector('[data-manual-room]')?.classList.toggle('is-active', enabled);
            canvas.classList.toggle('is-drawing', enabled);
            draw(canvas, image, proposals, manualPoints, features);
        };
        const updateFinishButton = () => {
            const button = finishButton();
            if (button) button.disabled = manualPoints.length < 3;
        };
        const finishManualRoom = () => {
            if (!manualMode || manualPoints.length < 3) return;
            const id = `manual-${Date.now()}`;
            const roomId = drawingRoom?.id ?? null;
            proposals.push({ id, confidence: 1, polygon: manualPoints });
            setManualMode(false);
            emitProposals(root, proposals, id, roomId);
        };

        root.querySelector('[data-manual-room]')?.addEventListener('click', () => {
            featureType = null;
            setManualMode(!manualMode);
            updateFinishButton();
        });
        canvas.addEventListener('dblclick', finishManualRoom);

        // The root outlives the canvas when the stage changes, so bind root and document listeners once and point them at the current canvas.
        root.__floorPlanClick = (event) => {
            if (event.target.closest('[data-finish-room]')) finishManualRoom();
            const drawButton = event.target.closest('[data-draw-room]');
            if (drawButton) {
                featureType = null;
                setManualMode(true, { id: Number(drawButton.dataset.drawRoom), name: drawButton.dataset.drawRoomName });
                updateFinishButton();
                root.querySelector('[data-draw-status]')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
                return;
            }
            if (!event.target.closest('[data-redetect-rooms]') || !image.naturalWidth) return;
            if (!window.confirm('Detect rooms again? Outlines that are not saved yet will be replaced.')) return;
            setManualMode(false);
            detect();
        };
        root.__floorPlanKey = (event) => {
            if (!manualMode) return;
            if (event.key === 'Escape') setManualMode(false);
            if (event.key === 'Enter') finishManualRoom();
        };
        if (!root.__floorPlanBound) {
            root.__floorPlanBound = true;
            root.addEventListener('click', (event) => root.__floorPlanClick?.(event));
            document.addEventListener('keydown', (event) => root.isConnected && root.__floorPlanKey?.(event));
        }

        root.querySelectorAll('[data-feature-type]').forEach((button) => button.addEventListener('click', () => {
            setManualMode(false);
            featureType = button.dataset.featureType;
            root.querySelectorAll('[data-feature-type]').forEach((item) => item.classList.toggle('is-active', item === button));
            canvas.classList.add('is-drawing');
            draw(canvas, image, proposals, [], features);
        }));

        // The canvas is letterboxed with object-fit: contain, so map pointer positions to the drawn image box.
        const drawnBox = () => {
            const rect = canvas.getBoundingClientRect();
            const scale = Math.min(rect.width / (canvas.width || 1), rect.height / (canvas.height || 1));
            const width = canvas.width * scale;
            const height = canvas.height * scale;
            return { left: rect.left + (rect.width - width) / 2, top: rect.top + (rect.height - height) / 2, width, height };
        };

        const normalizedPoint = (event) => {
            const box = drawnBox();
            return [
                Math.max(0, Math.min(1, (event.clientX - box.left) / Math.max(box.width, 1))),
                Math.max(0, Math.min(1, (event.clientY - box.top) / Math.max(box.height, 1))),
            ];
        };

        canvas.addEventListener('pointerdown', (event) => {
            const [x, y] = normalizedPoint(event);
            if (featureType) {
                const areaId = Number(root.querySelector('[data-feature-room]')?.value || 0);
                const rotation = Number(root.querySelector('[data-feature-rotation]')?.value || 0);
                root.dispatchEvent(new CustomEvent('floor-plan:feature', { detail: { type: featureType, areaId, x, y, rotation } }));
                featureType = null;
                canvas.classList.remove('is-drawing');
                root.querySelectorAll('[data-feature-type]').forEach((item) => item.classList.remove('is-active'));
                return;
            }
            const threshold = 16 / Math.max(drawnBox().width, 1);
            if (manualMode) {
                const near = (point) => point && Math.hypot(point[0] - x, point[1] - y) <= threshold;
                // Clicking the first corner closes the room; a repeated click (such as a double-click) adds nothing.
                if (manualPoints.length >= 3 && near(manualPoints[0])) {
                    finishManualRoom();
                    return;
                }
                if (!near(manualPoints[manualPoints.length - 1])) manualPoints.push([x, y]);
                updateFinishButton();
                draw(canvas, image, proposals, manualPoints, features);
                return;
            }
            proposals.some((proposal, proposalIndex) => proposal.polygon.some((point, pointIndex) => {
                if (Math.hypot(point[0] - x, point[1] - y) > threshold) return false;
                dragging = { proposalIndex, pointIndex };
                canvas.setPointerCapture(event.pointerId);
                return true;
            }));
        });
        canvas.addEventListener('pointermove', (event) => {
            if (!dragging) return;
            proposals[dragging.proposalIndex].polygon[dragging.pointIndex] = normalizedPoint(event);
            draw(canvas, image, proposals, [], features);
        });
        canvas.addEventListener('pointerup', () => {
            if (!dragging) return;
            dragging = null;
            emitProposals(root, proposals);
        });
    });
};
