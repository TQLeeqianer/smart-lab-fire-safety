const seenIncidentIds = new Set();

const updateTimers = () => {
    document.querySelectorAll('[data-triggered-at]').forEach((element) => {
        const startedAt = Date.parse(element.dataset.triggeredAt);
        if (!Number.isFinite(startedAt)) return;
        const elapsed = Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
        const minutes = String(Math.floor(elapsed / 60)).padStart(2, '0');
        const seconds = String(elapsed % 60).padStart(2, '0');
        element.textContent = `${minutes}:${seconds}`;
    });

    document.querySelectorAll('[data-command-clock]').forEach((element) => {
        element.textContent = new Intl.DateTimeFormat('en-GB', {
            hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
        }).format(new Date());
    });
};

const bindFullscreen = (root) => {
    const button = root.querySelector('[data-command-fullscreen]');
    if (!button || button.dataset.initialized) return;
    button.dataset.initialized = 'true';
    button.addEventListener('click', async () => {
        if (document.fullscreenElement) await document.exitFullscreen();
        else await root.requestFullscreen?.();
    });
};

export function initializeIncidentCommandCentre(root = document.querySelector('[data-command-centre]')) {
    if (!root) return;
    const incidentId = root.dataset.incidentId;
    if (incidentId && !seenIncidentIds.has(incidentId)) {
        seenIncidentIds.add(incidentId);
        root.dataset.firstAppearance = 'true';
        root.querySelector('.cc-rail-state')?.focus?.({ preventScroll: true });
    }
    bindFullscreen(root);
    updateTimers();
}

let commandClock;
export function startIncidentCommandClock() {
    if (commandClock) return;
    commandClock = window.setInterval(updateTimers, 1000);
}
