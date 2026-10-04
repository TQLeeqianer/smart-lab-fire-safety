import './bootstrap';
import { initializeIncidentCommandCentre, startIncidentCommandClock } from './incident-command-centre';
import { initializeIncidentReplayTheatre } from './incident-replay-theatre';
import {
    Activity, ArrowRight, Badge, BadgeCheck, Bell, BellRing, Building2, CalendarX,
    ChartNoAxesColumn, ChevronLeft, ChevronRight, CircleCheck, CircleCheckBig,
    CircleUserRound, Cloud, ContactRound, Download, EllipsisVertical, Eye, EyeOff,
    Flame, FlaskConical, Focus, History, KeyRound, LayoutDashboard, Link, ListChecks,
    LockKeyhole, LogOut, Mail, Map, MapPin, Maximize2, Menu, Monitor, Package, PackageSearch,
    PanelsTopLeft, Pause, Pencil, Play, PlugZap, Plus, Radio, RadioTower, RefreshCw, RotateCcw, RotateCw, Save, Search,
    Send, Settings, Settings2, Sheet, ShieldCheck, Signal, Siren, SlidersHorizontal, Smartphone,
    ScanLine, SkipBack, SkipForward, Tags, Thermometer, Timer, Trash2, TriangleAlert, Upload, UserCheck, UsersRound, Webhook,
    WifiOff, X, createIcons,
} from 'lucide';

const icons = {
    Activity, ArrowRight, Badge, BadgeCheck, Bell, BellRing, Building2, CalendarX,
    ChartNoAxesColumn, ChevronLeft, ChevronRight, CircleCheck, CircleCheckBig,
    CircleUserRound, Cloud, ContactRound, Download, EllipsisVertical, Eye, EyeOff,
    Flame, FlaskConical, Focus, History, KeyRound, LayoutDashboard, Link, ListChecks,
    LockKeyhole, LogOut, Mail, Map, MapPin, Maximize2, Menu, Monitor, Package, PackageSearch,
    PanelsTopLeft, Password: KeyRound, Pause, Pencil, Play, PlugZap, Plus, RadioTower, RefreshCw,
    Radio, RotateCcw, RotateCw, Save, Search,
    Send, Settings, Settings2, Sheet, ShieldCheck, Signal, Siren, SlidersHorizontal, Smartphone,
    ScanLine, SkipBack, SkipForward, Tags, Thermometer, Timer, Trash2, TriangleAlert, Upload, UserCheck, UsersRound, Webhook,
    WifiOff, X,
};

const refreshIcons = () => createIcons({ icons });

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

document.addEventListener('DOMContentLoaded', () => {
    refreshIcons();
    initializeSidebarToggle();
    initializeIncidentCommandCentre();
    initializeIncidentReplayTheatre();
    startIncidentCommandClock();
});

document.addEventListener('livewire:navigated', () => {
    scheduleIconRefresh();
    initializeSidebarToggle();
    initializeIncidentCommandCentre();
    initializeIncidentReplayTheatre();
});

document.addEventListener('livewire:initialized', () => {
    window.Livewire.hook('morph.updated', () => {
        scheduleIconRefresh();
        initializeIncidentCommandCentre();
        initializeIncidentReplayTheatre();
    });
});
