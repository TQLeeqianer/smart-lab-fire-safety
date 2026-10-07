import './bootstrap';
import { initializeIncidentCommandCentre, startIncidentCommandClock } from './incident-command-centre';
import { initializeIncidentReplayTheatre } from './incident-replay-theatre';
import {
    Activity, ArrowRight, Badge, BadgeCheck, Bell, BellRing, Building2, CalendarX,
    ChartNoAxesColumn, ChevronLeft, ChevronRight, CircleCheck, CircleCheckBig, CircleDashed,
    CircleUserRound, Cloud, ContactRound, Download, EllipsisVertical, Eye, EyeOff,
    Flame, FlaskConical, Focus, History, KeyRound, LayoutDashboard, Link, ListChecks,
    LockKeyhole, LogOut, Mail, Map, MapPin, Maximize2, Menu, Milestone, Monitor, Package, PackageSearch,
    PanelsTopLeft, Pause, Pencil, Play, PlugZap, Plus, Radio, RadioTower, RefreshCw, RotateCcw, RotateCw, Save, Search,
    Send, Settings, Settings2, Sheet, ShieldCheck, Signal, Siren, SlidersHorizontal, Smartphone,
    ScanLine, SkipBack, SkipForward, Tags, Thermometer, Timer, Trash2, TriangleAlert, Upload, UserCheck, UsersRound, Webhook,
    Users, Waypoints, WifiOff, X, createIcons,
} from 'lucide';

const icons = {
    Activity, ArrowRight, Badge, BadgeCheck, Bell, BellRing, Building2, CalendarX,
    ChartNoAxesColumn, ChevronLeft, ChevronRight, CircleCheck, CircleCheckBig, CircleDashed,
    CircleUserRound, Cloud, ContactRound, Download, EllipsisVertical, Eye, EyeOff,
    Flame, FlaskConical, Focus, History, KeyRound, LayoutDashboard, Link, ListChecks,
    LockKeyhole, LogOut, Mail, Map, MapPin, Maximize2, Menu, Milestone, Monitor, Package, PackageSearch,
    PanelsTopLeft, Password: KeyRound, Pause, Pencil, Play, PlugZap, Plus, RadioTower, RefreshCw,
    Radio, RotateCcw, RotateCw, Save, Search,
    Send, Settings, Settings2, Sheet, ShieldCheck, Signal, Siren, SlidersHorizontal, Smartphone,
    ScanLine, SkipBack, SkipForward, Tags, Thermometer, Timer, Trash2, TriangleAlert, Upload, UserCheck, UsersRound, Webhook,
    Users, Waypoints, WifiOff, X,
};

const refreshIcons = () => {
    document.querySelectorAll('svg[data-lucide]').forEach((icon) => icon.removeAttribute('data-lucide'));
    createIcons({ icons });
};

let iconRefreshQueued = false;

const scheduleIconRefresh = () => {
    if (iconRefreshQueued) return;

    iconRefreshQueued = true;
    requestAnimationFrame(() => {
        refreshIcons();
        iconRefreshQueued = false;
    });
};

const initializeSidebarToggle = () => {
    const sidebar = document.querySelector('#appleSidebar');
    const toggle = document.querySelector('#appleMenuToggle');

    if (!sidebar || !toggle || toggle.dataset.initialized) return;

    toggle.dataset.initialized = 'true';

    toggle.addEventListener('click', () => {
        const isOpen = sidebar.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', String(isOpen));
    });
};

const twinRevealTimers = new WeakMap();
let commandServerReachable = true;
let commandConnectivityTimer = null;

const updateCommandConnectivity = () => {
    document.querySelectorAll('[data-command-centre]').forEach((root) => {
        const offline = !navigator.onLine || !commandServerReachable;
        root.dataset.connectivity = offline ? 'offline' : 'online';
        const banner = root.querySelector('[data-command-offline]');
        if (banner) banner.hidden = !offline;
        root.querySelectorAll('[data-online-mutation]').forEach((control) => {
            control.disabled = offline;
            control.setAttribute('aria-disabled', String(offline));
        });
    });
};

const probeCommandServer = async () => {
    if (!document.querySelector('[data-command-centre]')) return;

    try {
        const response = await fetch('/up', { cache: 'no-store', headers: { Accept: 'text/html' } });
        commandServerReachable = response.ok;
    } catch {
        commandServerReachable = false;
    }
    updateCommandConnectivity();
};

const startCommandConnectivityMonitor = () => {
    if (!document.querySelector('[data-command-centre]')) {
        if (commandConnectivityTimer) window.clearInterval(commandConnectivityTimer);
        commandConnectivityTimer = null;
        return;
    }
    if (commandConnectivityTimer) return;

    probeCommandServer();
    commandConnectivityTimer = window.setInterval(probeCommandServer, 5000);
};

window.addEventListener('online', probeCommandServer);
window.addEventListener('offline', updateCommandConnectivity);

const initializeTwinBuilderReveal = (scope = document) => {
    scope.querySelectorAll('[data-twin-reveal-root]').forEach((stage) => {
        const layers = [...stage.querySelectorAll('[data-twin-reveal]')];
        if (stage.dataset.revealComplete === 'true' || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            layers.forEach((layer) => layer.classList.add('is-revealed'));
            stage.dataset.revealComplete = 'true';
            return;
        }
        if (stage.dataset.revealInitialized === 'true') return;

        stage.dataset.revealInitialized = 'true';
        const order = ['plan', 'zones', 'sensors', 'assets'];
        const timers = order.map((name, index) => window.setTimeout(() => {
            stage.querySelectorAll(`[data-twin-reveal="${name}"]`).forEach((layer) => layer.classList.add('is-revealed'));
        }, 80 + (index * 160)));
        timers.push(window.setTimeout(() => {
            timers.forEach((timer) => window.clearTimeout(timer));
            twinRevealTimers.delete(stage);
            stage.dataset.revealComplete = 'true';
        }, 900));
        twinRevealTimers.set(stage, timers);
    });
};

document.addEventListener('DOMContentLoaded', () => {
    refreshIcons();
    initializeSidebarToggle();
    initializeIncidentCommandCentre();
    initializeIncidentReplayTheatre();
    startIncidentCommandClock();
    initializeTwinBuilderReveal();
    updateCommandConnectivity();
    startCommandConnectivityMonitor();
});

document.addEventListener('livewire:navigated', () => {
    scheduleIconRefresh();
    initializeSidebarToggle();
    initializeIncidentCommandCentre();
    initializeIncidentReplayTheatre();
    initializeTwinBuilderReveal();
    updateCommandConnectivity();
    startCommandConnectivityMonitor();
});

document.addEventListener('livewire:initialized', () => {
    window.Livewire.hook('morph.updated', () => {
        scheduleIconRefresh();
        initializeIncidentCommandCentre();
        initializeIncidentReplayTheatre();
        initializeTwinBuilderReveal();
        updateCommandConnectivity();
        startCommandConnectivityMonitor();
    });
});
