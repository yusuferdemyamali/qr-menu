/**
 * Menuvilla platform landing — motion choreography.
 *
 * Progressive enhancement only: without JS the page renders exactly as
 * today. This script only adds gating classes (`mv-js`, `mv-hero-in`,
 * `is-in`) and observes single-trigger IntersectionObserver reveals.
 * No scroll listeners, no animation framework, no network access.
 *
 * Durations/delays live in `resources/css/platform-landing.css`
 * (motion layer, `.mv-landing` scope). Brand tokens:
 * `--mv-ease: cubic-bezier(0.2, 0.8, 0.2, 1)`.
 */

import './landing-demos';

const body: HTMLElement | null = document.body;

if (body !== null && body.classList.contains('mv-landing')) {
    body.classList.add('mv-js');

    const HERO_SETTLE_MS = 1400;
    const REVEAL_SETTLE_MS = 1200;

    const stripAnimating = (el: Element): void => {
        el.classList.remove('is-animating');
    };

    // Hero entrance: flip to the end state only after the motion CSS has
    // been applied. Otherwise the end state can land in the same style
    // recalc as the initial state and the choreography silently skips.
    const heroNodes: NodeListOf<Element> = body.querySelectorAll(
        '.mv-landing [data-hero]',
    );
    heroNodes.forEach((el: Element): void => {
        el.classList.add('is-animating');
    });
    const armHero = (): void => {
        window.requestAnimationFrame((): void => {
            window.requestAnimationFrame((): void => {
                body.classList.add('mv-hero-in');
                window.setTimeout((): void => {
                    heroNodes.forEach(stripAnimating);
                }, HERO_SETTLE_MS);
            });
        });
    };
    const probe: Element | null = body.querySelector(
        '.mv-landing [data-hero="lead"]',
    );
    const cssLive: boolean =
        probe !== null && window.getComputedStyle(probe).opacity === '0';
    if (cssLive || document.readyState === 'complete') {
        armHero();
    } else {
        window.addEventListener('load', armHero, { once: true });
    }
    heroNodes.forEach((el: Element): void => {
        el.addEventListener('transitionend', (): void => stripAnimating(el), {
            once: true,
        });
    });

    // Scroll settle: single trigger (`once`), no re-trigger, no scroll
    // listeners. Missing IntersectionObserver shows everything instantly.
    const revealNodes: NodeListOf<Element> = body.querySelectorAll(
        '.mv-landing [data-mv-reveal]',
    );
    if ('IntersectionObserver' in window && revealNodes.length > 0) {
        const io = new IntersectionObserver(
            (entries: IntersectionObserverEntry[]): void => {
                entries.forEach((entry: IntersectionObserverEntry): void => {
                    if (!entry.isIntersecting) {
                        return;
                    }
                    const el: Element = entry.target;
                    io.unobserve(el);
                    el.classList.add('is-in', 'is-animating');
                    el.addEventListener(
                        'transitionend',
                        (): void => stripAnimating(el),
                        { once: true },
                    );
                    el.addEventListener(
                        'animationend',
                        (): void => stripAnimating(el),
                        { once: true },
                    );
                    window.setTimeout((): void => {
                        stripAnimating(el);
                    }, REVEAL_SETTLE_MS);
                });
            },
            { threshold: 0.2, rootMargin: '-10%' },
        );
        revealNodes.forEach((el: Element): void => {
            io.observe(el);
        });
    } else {
        revealNodes.forEach((el: Element): void => {
            el.classList.add('is-in');
        });
    }

    // Pricing: billing toggle + compare expand. Progressive enhancement:
    // no-JS shows yearly prices + hidden panel stays hidden.
    const pricing: HTMLElement | null = body.querySelector('[data-mv-pricing]');
    if (pricing !== null) {
        const inputs: NodeListOf<HTMLInputElement> = pricing.querySelectorAll(
            '[data-mv-billing] input[name="mv-billing"]',
        );
        const ctas: NodeListOf<HTMLAnchorElement> =
            pricing.querySelectorAll<HTMLAnchorElement>(
                'a.mv-plan-cta[data-plan-key]',
            );
        const setBilling = (mode: string): void => {
            const cycle: string = mode === 'monthly' ? 'monthly' : 'yearly';
            pricing.dataset.billing = cycle;
            ctas.forEach((a: HTMLAnchorElement): void => {
                const key: string | null = a.dataset.planKey ?? null;
                if (key === null || key === '') {
                    return;
                }
                const base: string | null =
                    a.getAttribute('data-cta-base') ?? null;
                const root: string = base ?? a.getAttribute('href') ?? '';
                if (base === null) {
                    a.setAttribute('data-cta-base', root);
                }
                const clean: string =
                    (base ?? root).split('?')[0] ?? base ?? root;
                a.setAttribute(
                    'href',
                    `${clean}?plan=${encodeURIComponent(`${key}-${cycle}`)}`,
                );
            });
            pricing
                .querySelectorAll<HTMLElement>('[data-mv-price]')
                .forEach((el: HTMLElement): void => {
                    const next: string | null =
                        mode === 'monthly'
                            ? (el.dataset.monthly ?? null)
                            : (el.dataset.yearly ?? null);
                    if (next === null) {
                        return;
                    }
                    const reduce: boolean = window.matchMedia(
                        '(prefers-reduced-motion: reduce)',
                    ).matches;
                    if (reduce) {
                        el.textContent = `${next} ₺`;
                        return;
                    }
                    el.classList.add('mv-swapping');
                    window.setTimeout((): void => {
                        el.textContent = `${next} ₺`;
                        el.classList.remove('mv-swapping');
                    }, 140);
                });
            pricing
                .querySelectorAll<HTMLElement>('[data-mv-per]')
                .forEach((el: HTMLElement): void => {
                    el.textContent =
                        mode === 'monthly'
                            ? (el.dataset.monthly ?? '/ay')
                            : (el.dataset.yearly ?? '/yıl');
                });
            pricing
                .querySelectorAll<HTMLElement>('[data-mv-sub]')
                .forEach((el: HTMLElement): void => {
                    el.textContent =
                        mode === 'monthly'
                            ? (el.dataset.monthly ?? '')
                            : (el.dataset.yearly ?? '');
                });
        };
        inputs.forEach((input: HTMLInputElement): void => {
            input.addEventListener('change', (): void => {
                if (input.checked) {
                    setBilling(input.value);
                }
            });
        });
        const checked: HTMLInputElement | null =
            pricing.querySelector<HTMLInputElement>(
                '[data-mv-billing] input[name="mv-billing"]:checked',
            );
        setBilling(checked?.value ?? 'yearly');

        const btn: HTMLButtonElement | null = pricing.querySelector(
            '[data-mv-compare-btn]',
        );
        const panel: HTMLElement | null = pricing.querySelector(
            '[data-mv-compare-panel]',
        );
        if (btn !== null && panel !== null) {
            btn.addEventListener('click', (): void => {
                const open: boolean = panel.hasAttribute('hidden');
                if (open) {
                    panel.removeAttribute('hidden');
                    btn.setAttribute('aria-expanded', 'true');
                } else {
                    panel.setAttribute('hidden', '');
                    btn.setAttribute('aria-expanded', 'false');
                }
            });
        }
    }
}
