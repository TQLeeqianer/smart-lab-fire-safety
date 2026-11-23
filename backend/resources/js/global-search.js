// Ctrl+K search: one box on every admin page that finds pages, rooms, buildings, sensors, equipment, alerts, people
// and help guides. The server decides what each user may see (/admin/search); this file draws the box and the list.

import { skipNextPageMotion } from './page-motion.js';

const DEBOUNCE_MS = 120;

/** Ctrl+K or Cmd+K anywhere, or "/" when not typing in a field. */
export const isOpenShortcut = (event) => {
    const key = event.key?.toLowerCase();
    if (key === 'k' && (event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey) return true;
    if (key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return false;
    const target = event.target;
    const typing = target?.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName);
    return !typing;
};

/** The next highlighted row, wrapping round at either end. */
export const moveSelection = (index, delta, count) => (count < 1 ? -1 : (((index + delta) % count) + count) % count);

/** Splits a label into plain and matched parts so the typed words can be shown in bold without building HTML. */
export const highlight = (label, query) => {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    if (!words.length) return [{ text: label, match: false }];
    const lower = label.toLowerCase();
    const marked = new Array(label.length).fill(false);
    words.forEach((word) => {
        let from = lower.indexOf(word);
        while (from !== -1) {
            for (let i = from; i < from + word.length; i += 1) marked[i] = true;
            from = lower.indexOf(word, from + word.length);
        }
    });
    const parts = [];
    [...label].forEach((character, i) => {
        const last = parts[parts.length - 1];
        if (last && last.match === marked[i]) last.text += character;
        else parts.push({ text: character, match: marked[i] });
    });
    return parts;
};

/** Rows in the order they are shown, for the arrow keys. */
export const flatten = (groups) => groups.flatMap((group) => group.items.map((item) => ({ ...item, group: group.label })));

let dialog = null;
let rows = [];
let selected = -1;
let request = null;
let debounce = null;
let lastFocus = null;
let refreshIcons = () => {};

const go = (url) => {
    close();
    // Help guide links jump to a heading, which a full load handles best.
    if (window.Livewire?.navigate && !url.includes('#')) {
        skipNextPageMotion();
        window.Livewire.navigate(url);
    }
    else window.location.assign(url);
};

const select = (index) => {
    selected = index;
    dialog.querySelectorAll('[role="option"]').forEach((option, i) => {
        option.setAttribute('aria-selected', String(i === index));
        if (i === index) {
            option.scrollIntoView({ block: 'nearest' });
            dialog.querySelector('input').setAttribute('aria-activedescendant', option.id);
        }
    });
};

const renderMessage = (text) => {
    const list = dialog.querySelector('[role="listbox"]');
    list.replaceChildren();
    const message = document.createElement('p');
    message.className = 'global-search__message';
    message.textContent = text;
    list.append(message);
    rows = [];
    selected = -1;
    dialog.querySelector('input').removeAttribute('aria-activedescendant');
};

const renderResults = (groups, query) => {
    const list = dialog.querySelector('[role="listbox"]');
    list.replaceChildren();
    rows = flatten(groups);
    if (!rows.length) {
        renderMessage(`Nothing found for “${query}”. Try a room, sensor code, piece of equipment, alert number or page name.`);
        return;
    }
    let index = 0;
    groups.forEach((group) => {
        const section = document.createElement('div');
        section.className = 'global-search__group';
        section.setAttribute('role', 'group');
        const heading = document.createElement('p');
        heading.className = 'global-search__heading';
        heading.id = `global-search-group-${index}`;
        heading.textContent = group.label;
        section.setAttribute('aria-labelledby', heading.id);
        section.append(heading);
        group.items.forEach((item) => {
            const rowIndex = index;
            const option = document.createElement('a');
            option.className = 'global-search__option';
            option.id = `global-search-option-${rowIndex}`;
            option.href = item.url;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.tabIndex = -1;
            const icon = document.createElement('i');
            icon.dataset.lucide = item.icon;
            const text = document.createElement('span');
            const label = document.createElement('strong');
            highlight(item.label, query).forEach((part) => {
                if (part.match) { const mark = document.createElement('mark'); mark.textContent = part.text; label.append(mark); } else label.append(part.text);
            });
            const sub = document.createElement('small');
            sub.textContent = item.sub;
            text.append(label, sub);
            option.append(icon, text);
            option.addEventListener('click', (event) => { event.preventDefault(); go(item.url); });
            option.addEventListener('mousemove', () => { if (selected !== rowIndex) select(rowIndex); });
            section.append(option);
            index += 1;
        });
        list.append(section);
    });
    refreshIcons();
    select(0);
};

const search = (query) => {
    window.clearTimeout(debounce);
    request?.abort();
    if (!query.trim()) {
        renderMessage('Type to search rooms, sensors, equipment, alerts, people and pages.');
        return;
    }
    debounce = window.setTimeout(async () => {
        request = new AbortController();
        dialog.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(`/admin/search?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' }, signal: request.signal });
            if (!response.ok) throw new Error(String(response.status));
            const { groups } = await response.json();
            if (dialog.querySelector('input').value === query) renderResults(groups, query.trim());
        } catch (error) {
            if (error.name !== 'AbortError') renderMessage('Search is not available right now. Check the connection and try again.');
        } finally {
            dialog.removeAttribute('aria-busy');
        }
    }, DEBOUNCE_MS);
};

const build = () => {
    dialog = document.createElement('div');
    dialog.className = 'global-search';
    dialog.dataset.globalSearch = '';
    dialog.hidden = true;
    dialog.innerHTML = `
        <div class="global-search__backdrop" data-search-close></div>
        <div class="global-search__panel" role="dialog" aria-modal="true" aria-label="Search">
            <label class="global-search__field">
                <i data-lucide="search"></i>
                <input type="search" placeholder="Search rooms, sensors, equipment, alerts, people, pages" autocomplete="off" spellcheck="false" role="combobox" aria-expanded="true" aria-controls="global-search-results" aria-autocomplete="list">
                <kbd>Esc</kbd>
            </label>
            <div class="global-search__results" id="global-search-results" role="listbox" aria-label="Results"></div>
            <p class="global-search__keys"><span><kbd>↑</kbd><kbd>↓</kbd> move</span><span><kbd>Enter</kbd> open</span><span><kbd>Esc</kbd> close</span></p>
        </div>`;
    const input = dialog.querySelector('input');
    input.addEventListener('input', () => search(input.value));
    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            select(moveSelection(selected, event.key === 'ArrowDown' ? 1 : -1, rows.length));
        } else if (event.key === 'Enter' && rows[selected]) {
            event.preventDefault();
            go(rows[selected].url);
        }
    });
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') { event.preventDefault(); close(); }
        // Keep Tab inside the box while it is open.
        if (event.key === 'Tab') { event.preventDefault(); input.focus(); }
    });
    dialog.querySelector('[data-search-close]').addEventListener('click', close);
    document.body.append(dialog);
};

export const open = () => {
    if (!document.body?.classList.contains('apple-admin-body')) return;
    if (!dialog || !dialog.isConnected) build();
    if (!dialog.hidden) return;
    lastFocus = document.activeElement;
    dialog.hidden = false;
    document.body.classList.add('has-global-search');
    const input = dialog.querySelector('input');
    input.value = '';
    renderMessage('Type to search rooms, sensors, equipment, alerts, people and pages.');
    refreshIcons();
    input.focus();
};

export function close() {
    if (!dialog || dialog.hidden) return;
    window.clearTimeout(debounce);
    request?.abort();
    dialog.hidden = true;
    document.body.classList.remove('has-global-search');
    if (lastFocus?.isConnected) lastFocus.focus();
}

let listening = false;
export const initializeGlobalSearch = (iconRefresher) => {
    if (iconRefresher) refreshIcons = iconRefresher;
    // A page change replaces the body; the box is built again the next time it is opened.
    if (dialog && !dialog.isConnected) dialog = null;
    if (listening) return;
    listening = true;
    document.addEventListener('keydown', (event) => {
        if (isOpenShortcut(event)) { event.preventDefault(); open(); }
    });
    document.addEventListener('click', (event) => {
        if (event.target.closest?.('[data-search-open]')) { event.preventDefault(); open(); }
    });
};
