// Page motion for the Glass look. Only a page change (wire:navigate) animates: the 5-second refresh,
// Livewire partial updates and the alert pop-up never do, because nothing here listens to morph hooks.
// Input is never locked: the new page is already there, its blocks only fade and settle in.

const ENTER_EASE = 'cubic-bezier(.23, 1, .32, 1)';
const SLIDE_EASE = 'cubic-bezier(.32, .72, 0, 1)';
const DELAYS = [0, 45, 80, 105, 125, 140];

let pending = null;
let skipNext = false;

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const canAnimate = (element) => typeof element?.animate === 'function';

/** Ctrl+K search calls this before it navigates, so a keyboard jump lands without motion. */
export const skipNextPageMotion = () => {
    skipNext = true;
};

const navOf = () => document.querySelector('.apple-sidebar-nav');
const shown = (element) => Boolean(element && element.getClientRects().length);
const activeLink = (nav) => {
    const link = nav?.querySelector('a.is-active');
    return shown(link) ? link : null;
};
const linkFor = (nav, url) => {
    if (!nav || !url) return null;
    const path = new URL(url, window.location.href).pathname;
    return [...nav.querySelectorAll('a[data-nav-url]')].find((link) => new URL(link.href, window.location.href).pathname === path) ?? null;
};
const boxOf = (link) => ({ top: link.offsetTop, left: link.offsetLeft, width: link.offsetWidth, height: link.offsetHeight });

/** The grey selection mark behind the current menu item. It is added here, so the menu HTML stays as the server sent it. */
const placeIndicator = (from) => {
    const nav = navOf();
    if (!nav) return;
    nav.querySelector(':scope > .apple-sidebar-indicator')?.remove();
    nav.classList.remove('has-indicator');
    const link = activeLink(nav);
    if (!link) return;

    const box = boxOf(link);
    const mark = document.createElement('span');
    mark.className = 'apple-sidebar-indicator';
    mark.setAttribute('aria-hidden', 'true');
    Object.assign(mark.style, { width: `${box.width}px`, height: `${box.height}px`, transform: `translate(${box.left}px, ${box.top}px)` });
    nav.prepend(mark);
    nav.classList.add('has-indicator');

    if (!from || reducedMotion() || !canAnimate(mark) || from.top === box.top) return;
    mark.animate(
        [{ transform: `translate(${from.left}px, ${from.top}px)`, height: `${from.height}px` }, { transform: `translate(${box.left}px, ${box.top}px)`, height: `${box.height}px` }],
        { duration: 320, easing: SLIDE_EASE },
    );
};

/** The blocks of the new page: the main column's children, or the children of a single Livewire root. */
const blocksOf = () => {
    const main = document.querySelector('.apple-admin-content');
    if (!main) return [];
    let blocks = [...main.children];
    while (blocks.length === 1 && blocks[0].children.length > 1 && !blocks[0].matches('section, article, form, table')) blocks = [...blocks[0].children];
    return blocks.filter((block) => !block.matches('script, style, template, [hidden]') && shown(block));
};

const enterPage = (direction) => {
    const blocks = blocksOf();
    if (!blocks.length || !canAnimate(blocks[0])) return;

    if (reducedMotion()) {
        blocks.forEach((block) => block.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 150, easing: 'ease-out', fill: 'backwards' }));
        return;
    }

    const shift = direction < 0 ? -12 : 12;
    blocks.forEach((block, index) => {
        block.animate(
            [
                { opacity: 0, transform: `translateY(${shift}px) scale(.985)`, filter: 'blur(6px)' },
                { opacity: 1, transform: 'none', filter: 'blur(0)' },
            ],
            { duration: 340, easing: ENTER_EASE, delay: DELAYS[Math.min(index, DELAYS.length - 1)], fill: 'backwards' },
        );
    });
};

const onNavigate = (event) => {
    const nav = navOf();
    const from = activeLink(nav);
    const to = linkFor(nav, event.detail?.url);
    const links = nav ? [...nav.querySelectorAll('a[data-nav-url]')] : [];
    const direction = from && to ? Math.sign(links.indexOf(to) - links.indexOf(from)) || 1 : 1;

    pending = { from: from ? boxOf(from) : null, direction, skip: skipNext || Boolean(event.detail?.history) };
    skipNext = false;
};

const onNavigated = () => {
    const step = pending;
    pending = null;
    if (!step) {
        // First load of the page: no motion, the mark just sits on the current item.
        placeIndicator(null);
        return;
    }
    if (step.skip) {
        placeIndicator(null);
        return;
    }
    placeIndicator(step.from);
    enterPage(step.direction);
};

/** Picking another alert swaps the detail panel with a short fade, not a page entrance. */
export const swapAlertDetail = () => {
    const detail = document.querySelector('.apple-alert-detail');
    if (!canAnimate(detail)) return;
    const frames = reducedMotion() ? [{ opacity: .35 }, { opacity: 1 }] : [{ opacity: .35, filter: 'blur(3px)' }, { opacity: 1, filter: 'blur(0)' }];
    detail.animate(frames, { duration: 170, easing: 'ease-out' });
};

let started = false;
export const initializePageMotion = () => {
    if (started) return;
    started = true;
    document.addEventListener('livewire:navigate', onNavigate);
    document.addEventListener('livewire:navigated', onNavigated);
    window.addEventListener('resize', () => placeIndicator(null));
    document.addEventListener('toggle', (event) => {
        if (event.target instanceof HTMLDetailsElement && event.target.closest('.apple-sidebar-nav')) placeIndicator(null);
    }, true);
};
