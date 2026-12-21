// Every "saved" message a page shows also pops up as a toast at the bottom of the screen, so a Save button far
// down a long page visibly answers even when the message itself appears at the top, out of view.
const seen = new WeakMap();
let holder = null;
let lastShown = 0;

const show = (text) => {
    lastShown = Date.now();
    if (!holder || !document.body.contains(holder)) {
        holder = document.createElement('div');
        holder.className = 'save-toasts';
        holder.setAttribute('role', 'status');
        holder.setAttribute('aria-live', 'polite');
        document.body.appendChild(holder);
    }
    const toast = document.createElement('div');
    toast.className = 'save-toast';
    toast.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg>';
    toast.append(document.createTextNode(text));
    holder.appendChild(toast);
    setTimeout(() => toast.classList.add('is-leaving'), 3200);
    setTimeout(() => toast.remove(), 3600);
};

const textOf = (element) => element.textContent.trim().replace(/\s+/g, ' ');

const check = () => {
    let shown = false;
    document.querySelectorAll('.apple-action-success').forEach((element) => {
        const text = textOf(element);
        if (text && seen.get(element) !== text) {
            seen.set(element, text);
            show(text);
            shown = true;
        }
    });
    return shown;
};

// Saving the same thing twice leaves the message's text unchanged, so the watcher above would not notice. After a
// click or Enter, whatever message the server answers with is shown again.
let lastAction = 0;
const markAction = (event) => {
    if (event.type === 'click' || event.key === 'Enter') lastAction = Date.now();
};

const watchLivewire = () => {
    window.Livewire?.hook('commit', ({ component, succeed }) => {
        if (Date.now() - lastAction > 2500) return;
        succeed(() => setTimeout(() => {
            if (check() || Date.now() - lastShown < 800) return;
            const element = component.el?.querySelector('.apple-action-success');
            if (element && textOf(element)) show(textOf(element));
        }, 0));
    });
};

export const initializeSaveToasts = () => {
    if (window.__saveToasts) return;
    window.__saveToasts = true;
    new MutationObserver(() => queueMicrotask(check)).observe(document.body, { childList: true, subtree: true, characterData: true });
    document.addEventListener('click', markAction, true);
    document.addEventListener('keydown', markAction, true);
    window.Livewire ? watchLivewire() : document.addEventListener('livewire:init', watchLivewire, { once: true });
    check();
};
