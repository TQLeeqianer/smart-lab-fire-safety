// Lost-connection banner: when an admin page can no longer reach the server, say so at the top of the screen, keep
// retrying and say when it is back. Without it a duty screen that lost the server keeps showing an old page with no
// new alerts and nothing to tell anyone. Checks the server's /up health page and watches Livewire's own requests.

const PROBE_EVERY_MS = 15000;
const RETRY_EVERY_MS = 5000;
const PROBE_TIMEOUT_MS = 6000;
const BACK_NOTICE_MS = 6000;

export const INITIAL_CONNECTION = { status: 'up', failures: 0, downSince: null, offline: false };

/**
 * The next connection state. Events: ok (server answered), fail (no answer or a server error), offline and online
 * (the browser's own network events), signed-out (the session ended). One failed check is not enough to show the
 * banner, two in a row or the browser going offline is; signed-out stays until the page is reloaded.
 */
export const nextConnection = (state, event, now) => {
    if (state.status === 'signed-out') return state;
    switch (event) {
        case 'signed-out':
            return { ...state, status: 'signed-out' };
        case 'ok':
            return state.status === 'down'
                ? { status: 'back', failures: 0, downSince: null, offline: false, downFor: now - state.downSince }
                : { ...INITIAL_CONNECTION, status: state.status === 'back' ? 'back' : 'up', downFor: state.downFor };
        case 'settled':
            return state.status === 'back' ? { ...INITIAL_CONNECTION } : state;
        case 'offline':
            return { ...state, status: 'down', offline: true, failures: state.failures + 1, downSince: state.downSince ?? now };
        case 'online':
            return { ...state, offline: false };
        case 'fail': {
            const failures = state.failures + 1;
            if (state.status === 'down' || failures >= 2) return { ...state, status: 'down', failures, downSince: state.downSince ?? now };
            return { ...state, failures };
        }
        default:
            return state;
    }
};

/** "45 s", "2 min 5 s", "1 h 10 min". */
export const formatDowntime = (ms) => {
    const seconds = Math.max(0, Math.round(ms / 1000));
    if (seconds < 60) return `${seconds} s`;
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return seconds % 60 ? `${minutes} min ${seconds % 60} s` : `${minutes} min`;
    return minutes % 60 ? `${Math.floor(minutes / 60)} h ${minutes % 60} min` : `${Math.floor(minutes / 60)} h`;
};

/** What the banner says, or null when there is nothing to show. */
export const bannerFor = (state, now) => {
    switch (state.status) {
        case 'down':
            return {
                tone: 'danger',
                title: state.offline ? 'This computer is offline' : 'Cannot reach the SafeLab server',
                text: `New alerts will not show until the connection is back. Lost ${formatDowntime(now - state.downSince)} ago, retrying every few seconds.`,
                action: 'retry',
            };
        case 'back':
            return {
                tone: 'success',
                title: 'Connected again',
                text: state.downFor >= 30000 ? 'Alerts are updating again. Reload to make sure this page is up to date.' : 'Alerts are updating again.',
                action: state.downFor >= 30000 ? 'reload' : null,
            };
        case 'signed-out':
            return { tone: 'danger', title: 'You have been signed out', text: 'Alerts on this page are no longer updating. Sign in again to keep watching.', action: 'sign-in' };
        default:
            return null;
    }
};

let state = INITIAL_CONNECTION;
let timer = null;
let tick = null;
let settle = null;
let refreshIcons = () => {};

const ACTIONS = {
    retry: { label: 'Retry now', icon: 'rotate-cw' },
    reload: { label: 'Reload page', icon: 'refresh-cw' },
    'sign-in': { label: 'Sign in again', icon: 'log-in' },
};

const bannerElement = () => {
    if (!document.body?.classList.contains('apple-admin-body')) return null;
    let banner = document.querySelector('[data-connection-banner]');
    if (!banner) {
        banner = document.createElement('div');
        banner.className = 'connection-banner';
        banner.dataset.connectionBanner = '';
        banner.setAttribute('role', 'status');
        banner.setAttribute('aria-live', 'assertive');
        banner.hidden = true;
        banner.innerHTML = '<span class="connection-banner__dot" aria-hidden="true"></span><span class="connection-banner__text"><strong></strong><span></span></span><button type="button" class="connection-banner__action"></button>';
        banner.querySelector('button').addEventListener('click', () => {
            const action = banner.dataset.action;
            if (action === 'retry') probe();
            if (action === 'reload') window.location.reload();
            if (action === 'sign-in') window.location.assign('/admin/login');
        });
        document.body.prepend(banner);
    }
    return banner;
};

const render = () => {
    const banner = bannerElement();
    if (!banner) return;
    const content = bannerFor(state, Date.now());
    banner.hidden = !content;
    document.body.classList.toggle('has-connection-banner', Boolean(content));
    if (!content) return;
    banner.dataset.tone = content.tone;
    banner.dataset.action = content.action ?? '';
    banner.querySelector('strong').textContent = content.title;
    banner.querySelector('.connection-banner__text span').textContent = content.text;
    const button = banner.querySelector('button');
    button.hidden = !content.action;
    if (content.action) button.innerHTML = `<i data-lucide="${ACTIONS[content.action].icon}"></i>${ACTIONS[content.action].label}`;
    refreshIcons();
};

const schedule = () => {
    window.clearTimeout(timer);
    if (state.status === 'signed-out') return;
    timer = window.setTimeout(probe, state.status === 'down' ? RETRY_EVERY_MS : PROBE_EVERY_MS);
};

const apply = (event) => {
    const before = state.status;
    state = nextConnection(state, event, Date.now());
    if (state.status === 'back' && before !== 'back') {
        window.clearTimeout(settle);
        settle = window.setTimeout(() => apply('settled'), state.downFor >= 30000 ? BACK_NOTICE_MS * 3 : BACK_NOTICE_MS);
    }
    // While down, the "lost ... ago" time keeps counting.
    window.clearInterval(tick);
    if (state.status === 'down') tick = window.setInterval(render, 1000);
    render();
    if (before !== state.status) schedule();
};

async function probe() {
    window.clearTimeout(timer);
    const controller = new AbortController();
    const abort = window.setTimeout(() => controller.abort(), PROBE_TIMEOUT_MS);
    try {
        const response = await fetch('/up', { cache: 'no-store', headers: { Accept: 'text/html' }, signal: controller.signal });
        apply(response.ok ? 'ok' : 'fail');
    } catch {
        apply('fail');
    } finally {
        window.clearTimeout(abort);
        schedule();
    }
}

/** Starts watching once; after a wire:navigate page change, puts the banner back on the new page. */
export const initializeConnectionWatch = (iconRefresher) => {
    if (!document.body?.classList.contains('apple-admin-body')) return;
    if (iconRefresher) refreshIcons = iconRefresher;
    render();
    if (timer) return;
    window.addEventListener('offline', () => apply('offline'));
    window.addEventListener('online', () => { apply('online'); probe(); });
    // A laptop waking from sleep: check at once instead of waiting for the next round.
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') probe(); });
    document.addEventListener('livewire:init', watchLivewire);
    if (window.Livewire) watchLivewire();
    schedule();
};

let watchingLivewire = false;
function watchLivewire() {
    if (watchingLivewire || !window.Livewire?.hook) return;
    watchingLivewire = true;
    window.Livewire.hook('request', ({ fail, succeed }) => {
        succeed(() => apply('ok'));
        fail(({ status, preventDefault }) => {
            if (status === 401 || status === 419) {
                // Instead of the browser's "This page has expired" pop-up, which blocks an unattended screen.
                preventDefault();
                apply('signed-out');
            } else if (!status || status === 503) {
                // 503: the request never reached the server (Livewire reports a network failure this way) or it is down for maintenance.
                apply('fail');
            }
        });
    });
}
