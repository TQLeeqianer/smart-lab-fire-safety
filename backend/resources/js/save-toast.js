// Every "saved" message a page shows also pops up as a toast at the bottom of the screen, so a Save button far
// down a long page visibly answers even when the message itself appears at the top, out of view.
const seen = new WeakMap();
let holder = null;

const show = (text) => {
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

const check = () => {
    document.querySelectorAll('.apple-action-success').forEach((element) => {
        const text = element.textContent.trim().replace(/\s+/g, ' ');
        if (text && seen.get(element) !== text) {
            seen.set(element, text);
            show(text);
        }
    });
};

export const initializeSaveToasts = () => {
    if (window.__saveToasts) return;
    window.__saveToasts = true;
    new MutationObserver(() => queueMicrotask(check)).observe(document.body, { childList: true, subtree: true, characterData: true });
    check();
};
