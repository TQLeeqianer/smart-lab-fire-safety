import './bootstrap';
import { initializeIncidentCommandCentre, startIncidentCommandClock } from './incident-command-centre';
import { initializeIncidentReplayTheatre } from './incident-replay-theatre';
import { initializeFloorPlanImporter } from './floor-plan-importer';
import { planFileToImage } from './pdf-plan';
import { initializeAssetShapePreviews, initializeRoomThreeDTwins } from './room-three-d-twin';
import { initializeDeviceSimulators } from './device-simulator';
import { announceAlerts, initializeVoiceAlerts, syncVoiceToggles } from './voice-alerts';
import { initializeConnectionWatch } from './connection-watch';
import { initializeGlobalSearch } from './global-search';
import { initializePageMotion, swapAlertDetail } from './page-motion.js';
import { initializeSaveToasts } from './save-toast.js';
import { initializeMySafetyLocation } from './my-safety-location.js';
import { initializeDoorScanner } from './door-scanner.js';
import {
    Activity, ArrowRight, Badge, BadgeCheck, Bell, BellRing, Box, Building2, CalendarDays, CalendarRange, CalendarX,
    ChartNoAxesColumn, ChevronLeft, ChevronRight, CircleCheck, CircleCheckBig, CircleDashed, CircleX,
    CircleUserRound, Cloud, ContactRound, Cpu, DoorOpen, Download, EllipsisVertical, Eye, EyeOff,
    Filter, Flame, FlaskConical, Focus, History, KeyRound, LayoutDashboard, Link, List, ListChecks,
    LockKeyhole, LogOut, Mail, Map, MapPin, Maximize2, Menu, Milestone, Monitor, Moon, Package, PackageSearch, Presentation,
    Network, PanelsTopLeft, Pause, Pencil, Play, PlugZap, Plus, Power, Radio, RadioTower, RefreshCw, RotateCcw, RotateCw, Save, Search,
    MapPinCheck, Send, Settings, Settings2, Sheet, ShieldCheck, Signal, Siren, SlidersHorizontal, Smartphone, Sun,
    ScanLine, Signpost, SkipBack, SkipForward, Table2, Tags, Thermometer, Timer, Trash2, TriangleAlert, Upload, UserCheck, UsersRound, Webhook,
    Users, Waypoints, WifiOff, X, House, Wrench, Shapes, SquarePlus, Phone, CircleAlert, ClipboardList, Ruler, Hourglass, Check, CircleHelp, FireExtinguisher, DropletOff, Droplet, Volume2, VolumeX, FileText, Gauge, ClipboardCheck, QrCode, UserRoundCheck, BatteryLow, Wifi, Printer, LogIn, Sparkles, Mic, Crosshair, PhoneCall, PhoneOutgoing, MousePointerClick, MapPinOff, CheckCheck, ClipboardPlus, Image, Receipt, ShieldAlert, createIcons,
} from 'lucide';

const icons = {
    Activity, ArrowRight, Badge, BadgeCheck, Bell, BellRing, Box, Building2, CalendarDays, CalendarRange, CalendarX,
    ChartNoAxesColumn, ChevronLeft, ChevronRight, CircleCheck, CircleCheckBig, CircleDashed, CircleX,
    CircleUserRound, Cloud, ContactRound, Cpu, DoorOpen, Download, EllipsisVertical, Eye, EyeOff,
    Filter, Flame, FlaskConical, Focus, History, KeyRound, LayoutDashboard, Link, List, ListChecks,
    LockKeyhole, LogOut, Mail, Map, MapPin, Maximize2, Menu, Milestone, Monitor, Moon, Package, PackageSearch, Presentation,
    Network, PanelsTopLeft, Password: KeyRound, Pause, Pencil, Play, PlugZap, Plus, Power, RadioTower, RefreshCw,
    Radio, RotateCcw, RotateCw, Save, Search,
    MapPinCheck, Send, Settings, Settings2, Sheet, ShieldCheck, Signal, Siren, SlidersHorizontal, Smartphone, Sun,
    ScanLine, Signpost, SkipBack, SkipForward, Table2, Tags, Thermometer, Timer, Trash2, TriangleAlert, Upload, UserCheck, UsersRound, Webhook,
    Users, Waypoints, WifiOff, X, House, Wrench, Shapes, SquarePlus, Phone, CircleAlert, ClipboardList, Ruler, Hourglass, Check, CircleHelp, FireExtinguisher, DropletOff, Droplet, Volume2, VolumeX, FileText, Gauge, ClipboardCheck, QrCode, UserRoundCheck, BatteryLow, Wifi, Printer, LogIn, Sparkles, Mic, Crosshair, PhoneCall, PhoneOutgoing, MousePointerClick, MapPinOff, CheckCheck, ClipboardPlus, Image, Receipt, ShieldAlert,
};

window.SafeLabPlanFile = { toImage: planFileToImage };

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

    const setOpen = (isOpen) => {
        sidebar.classList.toggle('is-open', isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
    };

    toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));

    // On a phone the open menu covers the toggle, so it needs its own ways to close.
    document.querySelectorAll('[data-sidebar-close]').forEach((button) => {
        button.addEventListener('click', () => {
            setOpen(false);
            toggle.focus({ preventScroll: true });
        });
    });
    sidebar.addEventListener('click', (event) => {
        if (event.target.closest('a[href]')) setOpen(false);
    });
    sidebar.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
            setOpen(false);
            toggle.focus({ preventScroll: true });
        }
    });
};

const themeStorageKey = 'smartlab.theme';
const systemDarkQuery = window.matchMedia('(prefers-color-scheme: dark)');

// Dark is the default look; light is there for people who choose it.
const currentTheme = () => document.documentElement.dataset.theme || 'dark';

const syncThemeToggles = () => {
    const theme = currentTheme();
    const label = `Switch to ${theme === 'dark' ? 'light' : 'dark'} mode`;

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.dataset.current = theme;
        button.setAttribute('aria-label', label);
        button.title = label;
    });
};

const applyStoredTheme = () => {
    let stored = null;
    try { stored = window.localStorage.getItem(themeStorageKey); } catch { stored = null; }

    document.documentElement.dataset.theme = stored === 'light' ? 'light' : 'dark';

    syncThemeToggles();
};

let themeTransitionTimer = null;

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-theme-toggle]');
    if (!button) return;

    const next = currentTheme() === 'dark' ? 'light' : 'dark';
    const root = document.documentElement;

    root.classList.add('is-theme-switching');
    window.clearTimeout(themeTransitionTimer);
    themeTransitionTimer = window.setTimeout(() => root.classList.remove('is-theme-switching'), 320);

    root.dataset.theme = next;
    try { window.localStorage.setItem(themeStorageKey, next); } catch { /* storage unavailable */ }
    syncThemeToggles();
});

systemDarkQuery.addEventListener('change', syncThemeToggles);

const sidebarScrollKey = 'smartlab.sidebarScroll';

const updateSidebarFades = (nav) => {
    nav.classList.toggle('has-fade-top', nav.scrollTop > 2);
    nav.classList.toggle('has-fade-bottom', nav.scrollTop + nav.clientHeight < nav.scrollHeight - 2);
};

const initializeSidebarScroll = () => {
    const nav = document.querySelector('.apple-sidebar-nav');

    if (!nav || nav.dataset.scrollInitialized) return;

    nav.dataset.scrollInitialized = 'true';

    let saved = null;
    try { saved = window.sessionStorage.getItem(sidebarScrollKey); } catch { saved = null; }
    if (saved !== null) nav.scrollTo({ top: Number(saved) || 0, behavior: 'instant' });

    const active = nav.querySelector('a.is-active');
    if (active) {
        const navBox = nav.getBoundingClientRect();
        const box = active.getBoundingClientRect();
        if (box.top < navBox.top + 24 || box.bottom > navBox.bottom - 24) {
            nav.scrollTo({ top: nav.scrollTop + box.top - navBox.top - (nav.clientHeight - box.height) / 2, behavior: 'instant' });
        }
    }

    updateSidebarFades(nav);
    nav.addEventListener('scroll', () => updateSidebarFades(nav), { passive: true });
};

const rememberSidebarScroll = () => {
    const nav = document.querySelector('.apple-sidebar-nav');
    if (!nav) return;
    try { window.sessionStorage.setItem(sidebarScrollKey, String(Math.round(nav.scrollTop))); } catch { /* storage unavailable */ }
};

window.addEventListener('resize', () => {
    const nav = document.querySelector('.apple-sidebar-nav');
    if (nav) updateSidebarFades(nav);
});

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

// On narrow screens the alert detail sits under the list, so bring it into view when an alert is picked or linked.
const showAlertDetail = () => {
    if (!window.matchMedia('(max-width: 1220px)').matches) return;
    document.querySelector('.apple-alert-detail')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};
const showLinkedAlert = () => {
    if (new URLSearchParams(window.location.search).has('alert')) requestAnimationFrame(showAlertDetail);
};

// Help guide links add ?show=<spot>: scroll to that part of the page and outline it for a moment.
const showHelpSpot = () => {
    const url = new URL(window.location.href);
    const spot = url.searchParams.get('show');
    if (!spot) return;
    url.searchParams.delete('show');
    window.history.replaceState(window.history.state, '', url);
    window.setTimeout(() => {
        const target = document.querySelector(`[data-help="${CSS.escape(spot)}"]`);
        if (!target) return;
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        target.classList.add('help-spot');
        window.setTimeout(() => target.classList.remove('help-spot'), 4200);
    }, 350);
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

// Livewire starts Alpine after this module runs, so components registered here are ready for the first page.
document.addEventListener('alpine:init', () => initializeMySafetyLocation(window.Alpine));
document.addEventListener('alpine:init', () => initializeDoorScanner(window.Alpine));

document.addEventListener('DOMContentLoaded', () => {
    initializeSaveToasts();
    refreshIcons();
    applyStoredTheme();
    initializeSidebarToggle();
    initializeSidebarScroll();
    initializeIncidentCommandCentre();
    initializeIncidentReplayTheatre();
    initializeFloorPlanImporter();
    initializeRoomThreeDTwins();
    initializeDeviceSimulators();
    initializeAssetShapePreviews();
    showLinkedAlert();
    showHelpSpot();
    startIncidentCommandClock();
    initializeTwinBuilderReveal();
    updateCommandConnectivity();
    startCommandConnectivityMonitor();
});

document.addEventListener('livewire:navigate', rememberSidebarScroll);
window.addEventListener('pagehide', rememberSidebarScroll);

document.addEventListener('livewire:navigated', () => {
    scheduleIconRefresh();
    applyStoredTheme();
    syncVoiceToggles();
    initializeConnectionWatch(refreshIcons);
    initializeGlobalSearch(refreshIcons);
    initializeSidebarToggle();
    initializeSidebarScroll();
    initializeIncidentCommandCentre();
    initializeIncidentReplayTheatre();
    initializeFloorPlanImporter();
    initializeRoomThreeDTwins();
    initializeDeviceSimulators();
    initializeAssetShapePreviews();
    showLinkedAlert();
    showHelpSpot();
    initializeTwinBuilderReveal();
    updateCommandConnectivity();
    startCommandConnectivityMonitor();
});

document.addEventListener('livewire:initialized', () => {
    // A stage change adds a new canvas after morph.updated has run, so check again once the whole component is morphed.
    window.Livewire.hook('morphed', () => {
        initializeFloorPlanImporter();
        initializeAssetShapePreviews();
    });
    window.Livewire.hook('morph.updated', () => {
        scheduleIconRefresh();
        initializeIncidentCommandCentre();
        initializeIncidentReplayTheatre();
        initializeFloorPlanImporter();
        initializeRoomThreeDTwins();
        initializeDeviceSimulators();
        initializeAssetShapePreviews();
        initializeTwinBuilderReveal();
        updateCommandConnectivity();
        startCommandConnectivityMonitor();
    });
    window.Livewire.on('alert-selected', () => requestAnimationFrame(() => { swapAlertDetail(); showAlertDetail(); }));
    window.Livewire.on('alerts-announce', ({ alerts }) => announceAlerts(alerts));
    // Acknowledging or resolving an alert changes the menu count without a page reload.
    window.Livewire.on('open-alerts-changed', ({ url, count }) => {
        document.querySelectorAll(`.apple-sidebar-nav a[data-nav-url="${url}"]`).forEach((link) => {
            let badge = link.querySelector('.apple-sidebar-badge');
            if (count < 1) { badge?.remove(); return; }
            if (!badge) { badge = document.createElement('b'); badge.className = 'apple-sidebar-badge'; link.append(badge); }
            badge.textContent = String(count);
            badge.setAttribute('aria-label', `${count} waiting`);
        });
    });
});

initializePageMotion();
initializeVoiceAlerts();
initializeConnectionWatch(refreshIcons);
initializeGlobalSearch(refreshIcons);
