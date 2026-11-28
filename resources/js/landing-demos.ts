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
    const options = Array.from(
        root.querySelectorAll<HTMLInputElement>('[data-mv-theme-choice]'),
    );
    const initial = options.find((option) => option.defaultChecked);
    if (!initial) {
        return;
    }

    const details = root.querySelectorAll<HTMLElement>(
        '[data-mv-theme-detail]',
    );
    const select = (option: HTMLInputElement): void => {
        root.dataset.mvActiveTheme = option.value;
        details.forEach((detail) => {
            detail.hidden = detail.dataset.mvThemeDetail !== option.value;
        });
    };

    initial.checked = true;
    select(initial);
    options.forEach((option) => {
        option.addEventListener('change', () => {
            if (option.checked) {
                select(option);
            }
        });
    });
    root.querySelectorAll<HTMLElement>('[data-mv-theme-controls]').forEach(
        (el) => {
            el.hidden = false;
        },
    );
}

const landing = document.querySelector<HTMLElement>('.mv-landing');
landing?.querySelectorAll<HTMLElement>('[data-mv-live]').forEach(initLiveDemo);
landing
    ?.querySelectorAll<HTMLElement>('[data-mv-themes]')
    .forEach(initThemeDemo);
