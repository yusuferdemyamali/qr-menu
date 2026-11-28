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
}
