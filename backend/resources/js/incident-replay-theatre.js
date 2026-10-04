import { createIcons, Pause, Play } from 'lucide';

const clamp = (value, minimum, maximum) => Math.min(maximum, Math.max(minimum, value));
const asTime = (value) => {
    const parsed = Date.parse(value);
    return Number.isFinite(parsed) ? parsed : null;
};
const formatElapsed = (milliseconds) => {
    const seconds = Math.max(0, Math.floor(milliseconds / 1000));
    return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
};
const stateForEvent = (event) => {
    if (!event || event.type === 'pre_trigger') return 'normal';
    if (event.type === 'acknowledgement') return 'response';
    if (event.type === 'resolution') return 'resolved';
    return 'critical';
};
const stateLabel = (event) => {
    if (!event) return 'Pre-trigger evidence';
    if (event.type === 'acknowledgement') return 'Response in Progress';
    return event.type.split('_').map((word) => word[0].toUpperCase() + word.slice(1)).join(' ');
};
const detailForEvent = (event) => {
    if (!event) return 'No labelled event has occurred at this point.';
    const payload = event.payload ?? {};
    if (event.type === 'notification') return `${payload.channel ?? 'Notification'}: ${payload.status ?? 'status unavailable'}`;
    if (event.type === 'health') return `${payload.from_status ?? 'Unknown'} to ${payload.to_status ?? 'Unknown'}${payload.reason ? ` - ${payload.reason}` : ''}`;
    if (event.type === 'acknowledgement' || event.type === 'resolution') return `${payload.actor ?? 'Former or unavailable user'}${payload.remarks ? ` - ${payload.remarks}` : ''}`;
    return event.label;
};

export function initializeIncidentReplayTheatre(root = document.querySelector('[data-replay-root]')) {
    if (!root) return null;
    if (root.dataset.replayInitialized === 'true') return root.replayController ?? null;

    let payload;
    try {
        payload = JSON.parse(root.dataset.replayPayload);
    } catch {
        root.dataset.replayError = 'invalid-payload';
        return null;
    }

    const start = asTime(payload.window?.starts_at);
    const end = asTime(payload.window?.ends_at);
    if (start === null || end === null || end < start) {
        root.dataset.replayError = 'invalid-window';
        return null;
    }

    const duration = end - start;
    const events = (payload.events ?? []).map((event) => ({ ...event, offset: asTime(event.occurred_at) - start }))
        .filter((event) => Number.isFinite(event.offset) && event.offset >= 0 && event.offset <= duration);
    const samples = (payload.samples ?? []).map((sample) => ({ ...sample, offset: asTime(sample.recorded_at) - start }))
        .filter((sample) => Number.isFinite(sample.offset) && sample.offset >= 0 && sample.offset <= duration);
    const elements = {
        scrubber: root.querySelector('[data-replay-scrubber]'),
        play: root.querySelector('[data-replay-play]'),
        restart: root.querySelector('[data-replay-restart]'),
        previous: root.querySelector('[data-replay-previous]'),
        next: root.querySelector('[data-replay-next]'),
        speed: root.querySelector('[data-replay-speed]'),
        clock: root.querySelector('[data-replay-current-time]'),
        state: root.querySelector('[data-replay-state-label]'),
        evidenceTime: root.querySelector('[data-replay-evidence-time]'),
        eventLabel: root.querySelector('[data-replay-event-label]'),
        eventDetail: root.querySelector('[data-replay-event-detail]'),
        temperature: root.querySelector('[data-replay-temperature]'),
        smoke: root.querySelector('[data-replay-smoke]'),
        flame: root.querySelector('[data-replay-flame]'),
        offline: root.querySelector('[data-replay-offline]'),
    };

    let position = 0;
    let speed = Number(elements.speed?.value ?? 1);
    let playing = false;
    let frame = null;
    let previousFrame = null;

    const latestAt = (items, milliseconds) => [...items].reverse().find((item) => item.offset <= milliseconds) ?? null;
    const updatePlayButton = () => {
        if (!elements.play) return;
        elements.play.setAttribute('aria-label', playing ? 'Pause incident replay' : 'Play incident replay');
        elements.play.title = playing ? 'Pause' : 'Play';
        const icon = elements.play.querySelector('i, svg');
        if (icon) {
            const replacement = document.createElement('i');
            replacement.dataset.lucide = playing ? 'pause' : 'play';
            icon.replaceWith(replacement);
            createIcons({ icons: { Pause, Play }, attrs: { 'aria-hidden': 'true' } });
        }
    };
    const render = () => {
        const event = latestAt(events, position);
        const sample = latestAt(samples, position);
        const state = stateForEvent(event);
        root.dataset.commandState = state;
        if (elements.scrubber) {
            elements.scrubber.value = String(Math.round(position));
            elements.scrubber.setAttribute('aria-valuenow', String(Math.round(position)));
        }
        if (elements.clock) elements.clock.textContent = formatElapsed(position);
        if (elements.state) elements.state.textContent = stateLabel(event);
        if (elements.evidenceTime) elements.evidenceTime.textContent = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }).format(new Date(start + position));
        if (elements.eventLabel) elements.eventLabel.textContent = event?.label ?? 'Pre-trigger window';
        if (elements.eventDetail) elements.eventDetail.textContent = detailForEvent(event);
        if (elements.temperature) elements.temperature.textContent = sample ? `${Number(sample.temperature).toFixed(1)} C` : 'Unavailable';
        if (elements.smoke) elements.smoke.textContent = sample ? `${sample.smoke_level} ppm` : 'Unavailable';
        if (elements.flame) elements.flame.textContent = sample ? (sample.flame_detected ? 'Detected' : 'Not detected') : 'Unavailable';
        root.querySelectorAll('[data-replay-event]').forEach((marker) => marker.classList.toggle('is-active', Number(marker.dataset.replayOffset) <= position));
        root.querySelectorAll('[data-replay-zone]').forEach((zone) => zone.classList.toggle('is-active', state !== 'normal' && Number(zone.dataset.replayZone) === Number(payload.alert.zone_id)));
    };
    const pause = () => {
        playing = false;
        previousFrame = null;
        if (frame !== null) cancelAnimationFrame(frame);
        frame = null;
        updatePlayButton();
    };
    const seek = (milliseconds) => {
        position = clamp(Number(milliseconds) || 0, 0, duration);
        render();
        if (position >= duration) pause();
    };
    const tick = (now) => {
        if (!playing || !root.isConnected) return pause();
        if (previousFrame !== null) seek(position + ((now - previousFrame) * speed));
        previousFrame = now;
        if (playing) frame = requestAnimationFrame(tick);
    };
    const play = () => {
        if (playing) return;
        if (position >= duration) seek(0);
        playing = true;
        previousFrame = null;
        updatePlayButton();
        frame = requestAnimationFrame(tick);
    };
    const restart = () => { pause(); seek(0); };
    const step = (direction) => {
        pause();
        const offsets = [...new Set(events.map((event) => event.offset))];
        const target = direction > 0
            ? offsets.find((offset) => offset > position)
            : [...offsets].reverse().find((offset) => offset < position);
        seek(target ?? (direction > 0 ? duration : 0));
    };
    const setSpeed = (multiplier) => { speed = [0.5, 1, 2].includes(Number(multiplier)) ? Number(multiplier) : 1; };
    const updateConnectivity = () => {
        if (elements.offline) elements.offline.hidden = navigator.onLine;
    };

    elements.play?.addEventListener('click', () => (playing ? pause() : play()));
    elements.restart?.addEventListener('click', restart);
    elements.previous?.addEventListener('click', () => step(-1));
    elements.next?.addEventListener('click', () => step(1));
    elements.speed?.addEventListener('change', (event) => setSpeed(event.target.value));
    elements.scrubber?.addEventListener('input', (event) => { pause(); seek(event.target.value); });
    root.querySelectorAll('[data-replay-event]').forEach((marker) => marker.addEventListener('click', () => { pause(); seek(marker.dataset.replayOffset); }));
    root.addEventListener('keydown', (event) => {
        if (event.target instanceof HTMLSelectElement) return;
        if (event.key === ' ') { event.preventDefault(); playing ? pause() : play(); }
        if (event.key === 'Home') { event.preventDefault(); restart(); }
        if (event.key === 'ArrowLeft') { event.preventDefault(); step(-1); }
        if (event.key === 'ArrowRight') { event.preventDefault(); step(1); }
    });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState !== 'visible') pause(); });
    window.addEventListener('online', updateConnectivity);
    window.addEventListener('offline', updateConnectivity);

    const controller = { play, pause, restart, step, seek, setSpeed, get position() { return position; }, get playing() { return playing; } };
    root.replayController = controller;
    root.dataset.replayInitialized = 'true';
    render();
    updatePlayButton();
    updateConnectivity();

    return controller;
}
