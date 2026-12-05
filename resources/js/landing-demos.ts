import '../css/landing-demos.css';

const maxPriceInKurus = 9_999_999;
const guestPriceFormat = new Intl.NumberFormat('tr-TR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const inputPriceFormat = new Intl.NumberFormat('tr-TR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
    useGrouping: false,
});

function priceInKurus(input: string): number | null {
    const value = input.trim();
    if (!/^\d{1,10}(?:[,.]\d{1,2})?$/u.test(value)) {
        return null;
    }

    const [lira, kurus = ''] = value.split(/[,.]/u);
    const price = Number(lira) * 100 + Number(kurus.padEnd(2, '0'));
    return price <= maxPriceInKurus ? price : null;
}

function initLiveDemo(root: HTMLElement): void {
    const controls = root.querySelector<HTMLElement>('[data-mv-live-controls]');
    const input = root.querySelector<HTMLInputElement>('[data-mv-price-input]');
    const error = root.querySelector<HTMLElement>('[data-mv-price-error]');
    const available = root.querySelector<HTMLInputElement>(
        '[data-mv-available]',
    );
    const reset = root.querySelector<HTMLButtonElement>('[data-mv-reset]');
    const guestPrice = root.querySelector<HTMLElement>('[data-mv-guest-price]');
    const sold = root.querySelector<HTMLElement>('[data-mv-guest-sold]');
    const status = root.querySelector<HTMLElement>('[data-mv-live-status]');

    if (
        !controls ||
        !input ||
        !error ||
        !available ||
        !reset ||
        !guestPrice ||
        !sold ||
        !status
    ) {
        return;
    }

    const initialPrice = priceInKurus(input.defaultValue);
    if (initialPrice === null) {
        return;
    }

    const defaultDescription = input.getAttribute('aria-describedby') ?? '';
    const motion = window.matchMedia('(prefers-reduced-motion: no-preference)');
    const priceHelp = `0 ile ${guestPriceFormat.format(maxPriceInKurus / 100)} ₺ arasında, en fazla iki ondalık basamaklı bir fiyat girin.`;
    let price = initialPrice;
    let announcement: number | undefined;
    let pulse: Animation | undefined;
    let timing: EffectTiming | undefined;

    const announce = (message: string): void => {
        window.clearTimeout(announcement);
        announcement = window.setTimeout(() => {
            status.textContent = error.hidden
                ? message
                : `${message} Fiyat: ${priceHelp}`;
        }, 240);
    };

    function highlight(target: HTMLElement): void {
        pulse?.cancel();
        if (!motion.matches || typeof target.animate !== 'function') {
            return;
        }

        if (!timing) {
            const tokens = window.getComputedStyle(root);
            const duration = tokens.getPropertyValue('--mv-dur-comp').trim();
            const easing = tokens.getPropertyValue('--mv-ease').trim();
            const ms =
                Number.parseFloat(duration) *
                (duration.endsWith('ms') ? 1 : 1000);
            if (!Number.isFinite(ms) || !easing) {
                return;
            }
            timing = { duration: ms, easing };
        }

        pulse = target.animate(
            [
                { transform: 'translateY(3px) scale(0.97)' },
                { transform: 'translateY(0) scale(1)' },
            ],
            timing,
        );
    }

    motion.addEventListener('change', () => pulse?.cancel());

    const setError = (show: boolean): void => {
        error.hidden = !show;
        error.textContent = show ? priceHelp : '';
        input.setAttribute('aria-invalid', String(show));
        const description = show
            ? `${defaultDescription} ${error.id}`.trim()
            : defaultDescription;
        if (description) {
            input.setAttribute('aria-describedby', description);
        } else {
            input.removeAttribute('aria-describedby');
        }
    };

    const renderPrice = (): void => {
        guestPrice.textContent = `${guestPriceFormat.format(price / 100)} ₺`;
    };

    const summary = (): string =>
        `Misafir menüsü: Flat White, ${guestPrice.textContent}. ${available.checked ? 'Stokta var.' : 'Tükendi.'}`;

    const updatePrice = (finished: boolean): void => {
        const next = priceInKurus(input.value);
        if (next === null) {
            // Do not replace the last valid price with a partial or invalid edit.
            if (finished && error.hidden) {
                setError(true);
                announce('Menüde son geçerli fiyat gösteriliyor.');
            }
            return;
        }

        const wasInvalid = !error.hidden;
        if (wasInvalid) {
            setError(false);
        }
        if (finished) {
            input.value = inputPriceFormat.format(next / 100);
        }
        if (next !== price) {
            price = next;
            renderPrice();
            highlight(guestPrice);
            announce(summary());
        } else if (wasInvalid) {
            announce(summary());
        }
    };

    const restore = (): void => {
        input.value = input.defaultValue;
        available.checked = available.defaultChecked;
        price = initialPrice;
        setError(false);
        renderPrice();
        sold.hidden = available.checked;
    };

    input.addEventListener('input', () => updatePrice(false));
    input.addEventListener('blur', () => updatePrice(true));
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            updatePrice(true);
        }
    });
    available.addEventListener('change', () => {
        sold.hidden = available.checked;
        highlight(available.checked ? guestPrice : sold);
        announce(summary());
    });
    reset.addEventListener('click', () => {
        restore();
        highlight(guestPrice);
        announce(`Demo sıfırlandı. ${summary()}`);
    });

    restore();
    controls.hidden = false;
    root.querySelectorAll<HTMLElement>('[data-mv-live-fallback]').forEach(
        (el) => {
            el.hidden = true;
        },
    );
}

function initThemeDemo(root: HTMLElement): void {
    const rail = root.querySelector<HTMLElement>('[data-mv-rail]');
    const stageImg = root.querySelector<HTMLImageElement>(
        '[data-mv-stage-img]',
    );
    const stageLabel = root.querySelector<HTMLElement>('[data-mv-stage-label]');
    const stageDesc = root.querySelector<HTMLElement>('[data-mv-stage-desc]');
    const stageCount = root.querySelector<HTMLElement>('[data-mv-stage-count]');
    const status = root.querySelector<HTMLElement>('[data-mv-theme-status]');
    const prev = root.querySelector<HTMLButtonElement>('[data-mv-theme-prev]');
    const next = root.querySelector<HTMLButtonElement>('[data-mv-theme-next]');
    if (
        !rail ||
        !stageImg ||
        !stageLabel ||
        !stageDesc ||
        !stageCount ||
        !status
    ) {
        return;
    }

    const links = Array.from(
        rail.querySelectorAll<HTMLAnchorElement>('a[data-mv-rail-item]'),
    );
    if (links.length === 0) {
        return;
    }

    // SSR bağlantılarını JS düğmesine çevir: JS yokken her öğe gerçek
    // görsel bağlantısı olarak kalır; JS varken seçim düğmesi olur.
    const items = links.map((link, linkIndex) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = link.className;
        for (const key of Object.keys(link.dataset)) {
            const value = link.dataset[key];
            if (value !== undefined) {
                button.dataset[key] = value;
            }
        }
        button.setAttribute(
            'aria-label',
            link.getAttribute('aria-label') ?? link.textContent?.trim() ?? '',
        );
        button.setAttribute('aria-pressed', linkIndex === 0 ? 'true' : 'false');
        button.append(...link.childNodes);
        link.replaceWith(button);
        return button;
    });

    const total = items.length;
    const motion = window.matchMedia('(prefers-reduced-motion: no-preference)');
    let current = 0;
    // Yalnızca en yeni seçim sahneye yansır; hızlı gezinmede bayat
    // decode sahneyi geri sarmaz.
    let request = 0;

    const countText = (index: number): string => `${index + 1} / ${total}`;

    const announce = (message: string): void => {
        status.textContent = message;
    };

    const keepInStrip = (item: HTMLButtonElement): void => {
        // Kutu farkıyla ortala: yalnızca yatay kayar, sayfa konumu korunur.
        const strip = rail.getBoundingClientRect();
        const box = item.getBoundingClientRect();
        const delta =
            box.left - strip.left - (rail.clientWidth - box.width) / 2;
        rail.scrollTo({
            left: rail.scrollLeft + delta,
            behavior: motion.matches ? 'smooth' : 'auto',
        });
    };

    const flash = (target: HTMLImageElement): void => {
        if (!motion.matches || typeof target.animate !== 'function') {
            return;
        }
        target.animate([{ opacity: 0.35 }, { opacity: 1 }], {
            duration: 220,
            easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)',
        });
    };

    const paint = (index: number): void => {
        const item = items[index];
        const full = item.dataset.mvFull ?? '';
        const label = item.dataset.mvLabel ?? item.textContent?.trim() ?? '';
        const desc = item.dataset.mvDesc ?? '';
        if (!full) {
            return;
        }

        const seen = ++request;
        // Metin ve alt anında doğru; yüksek çözünürlük yalnızca decode
        // olursa sahneye çıkar, bozuk tam kare asla yükseltilmez.
        stageImg.alt = `Örnek ${label} teması: ${desc}`;
        stageLabel.textContent = label;
        stageDesc.textContent = desc;
        stageCount.textContent = countText(index);
        items.forEach((other, otherIndex) => {
            other.setAttribute('aria-pressed', String(otherIndex === index));
        });
        announce(`${label}, ${countText(index)}. ${desc}`);

        const thumb = item.dataset.mvThumb ?? '';
        if (thumb && stageImg.src !== thumb) {
            stageImg.src = thumb;
        }
        flash(stageImg);
        const probe = new Image();
        probe.decoding = 'async';
        probe.src = full;
        const commit = (): void => {
            if (seen !== request) {
                return;
            }
            stageImg.src = full;
        };
        if (typeof probe.decode === 'function') {
            probe
                .decode()
                .then(commit)
                .catch(() => {
                    // Düşük kare sahnede kalır; hatalı tam kare yüklenmez.
                });
        } else {
            probe.addEventListener('load', commit, { once: true });
        }
    };

    const select = (index: number, focusItem = false): void => {
        const wrapped = (index + total) % total;
        current = wrapped;
        paint(wrapped);
        const item = items[wrapped];
        keepInStrip(item);
        if (focusItem) {
            item.focus({ preventScroll: true });
        }
    };

    items.forEach((item, index) => {
        item.addEventListener('click', () => {
            select(index);
        });
    });

    rail.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
            event.preventDefault();
            select(current + 1, true);
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
            event.preventDefault();
            select(current - 1, true);
        } else if (event.key === 'Home') {
            event.preventDefault();
            select(0, true);
        } else if (event.key === 'End') {
            event.preventDefault();
            select(total - 1, true);
        }
    });

    prev?.addEventListener('click', () => {
        select(current - 1);
    });
    next?.addEventListener('click', () => {
        select(current + 1);
    });

    prev?.removeAttribute('hidden');
    next?.removeAttribute('hidden');
    stageCount.textContent = countText(current);
}

const landing = document.querySelector<HTMLElement>('.mv-landing');
landing?.querySelectorAll<HTMLElement>('[data-mv-live]').forEach(initLiveDemo);
landing
    ?.querySelectorAll<HTMLElement>('[data-mv-themes]')
    .forEach(initThemeDemo);
