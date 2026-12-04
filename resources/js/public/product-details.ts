/**
 * Shared public product-details enhancement (dependency-free).
 *
 * Progressive enhancement for the server-rendered <details>/<summary>
 * product cards in resources/views/themes/menu.blade.php: intercepts the
 * summary trigger and opens one shared native <dialog> instead, filled
 * from the card DOM (name/price/description text) plus a deep clone of
 * the card's own [data-product-full] fallback subtree. No-JS fallback is
 * the <details> body itself.
 *
 * Runs in two contexts with the same code:
 * - Direct public menu: loaded as a Vite entry, called with `document`.
 * - Owner appearance preview: the preview iframe blocks its own scripts
 *   (sandbox without allow-scripts), so the parent appearance page binds
 *   this initializer to the iframe's contentDocument (same-origin).
 */
export function initProductDetails(doc: Document = document): void {
    const root = doc as Document & { __mvDetailsInit?: boolean };
    if (root.__mvDetailsInit) return;
    root.__mvDetailsInit = true;

    const dialog = doc.getElementById(
        'mv-product-dialog',
    ) as HTMLDialogElement | null;
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const win = doc.defaultView;
    if (win && typeof win.HTMLDialogElement !== 'undefined') {
        if (!('closedBy' in win.HTMLDialogElement.prototype)) {
            let pressedOutside = false;
            const isOutside = (e: PointerEvent): boolean => {
                const r = dialog.getBoundingClientRect();
                return (
                    e.clientX < r.left ||
                    e.clientX > r.right ||
                    e.clientY < r.top ||
                    e.clientY > r.bottom
                );
            };
            dialog.addEventListener('pointerdown', (e) => {
                pressedOutside = isOutside(e as PointerEvent);
            });
            dialog.addEventListener('pointerup', (e) => {
                if (pressedOutside && isOutside(e as PointerEvent)) {
                    dialog.close();
                }
            });
        }
    }

    const title = dialog.querySelector('[data-dialog-title]');
    const price = dialog.querySelector('[data-dialog-price]');
    const desc = dialog.querySelector('[data-dialog-desc]');
    const body = dialog.querySelector('[data-dialog-body]');

    const text = (scope: ParentNode, selector: string): string => {
        const node = scope.querySelector(selector);
        return node ? (node.textContent ?? '').trim() : '';
    };

    doc.addEventListener('click', (e) => {
        const target = e.target as Element | null;
        const closer = target?.closest?.('[data-dialog-close]');
        if (closer) {
            dialog.close();
            return;
        }
        const trigger = target?.closest?.('[data-product-trigger]');
        if (!trigger) return;
        const details = trigger.closest?.('[data-product-details]');
        if (!details) return;
        e.preventDefault();

        if (title) title.textContent = text(details, '.mv-product-name');
        if (price) price.textContent = text(details, '.menu-price');
        if (desc) {
            const descText = text(details, '.mv-product-desc');
            desc.textContent = descText;
            (desc as HTMLElement).hidden = descText === '';
        }
        if (body) {
            while (body.firstChild) body.removeChild(body.firstChild);
            const full = details.querySelector('[data-product-full]');
            if (full) body.appendChild(full.cloneNode(true));
        }
        // Focus the invoker (no scroll jump) so the browser's native
        // focus return on close lands deterministically even when the
        // tap/click did not focus the summary itself.
        if (trigger instanceof HTMLElement && doc.activeElement !== trigger) {
            trigger.focus({ preventScroll: true });
        }
        if (!dialog.open) dialog.showModal();
    });
}
