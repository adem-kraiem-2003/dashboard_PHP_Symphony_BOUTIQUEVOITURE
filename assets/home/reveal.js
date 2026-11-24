/*
 * Listing cards enter as they reach the viewport, a few at a time, to guide the eye through the grid.
 * With reduced motion they are simply visible.
 */
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

export function initCardReveal(cards) {
    if (cards.length === 0 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    gsap.set(cards, { autoAlpha: 0, y: 28 });
    ScrollTrigger.batch(cards, {
        start: 'top 90%',
        once: true,
        onEnter: (batch) =>
            gsap.to(batch, { autoAlpha: 1, y: 0, duration: 0.7, ease: 'power3.out', stagger: 0.08, overwrite: true }),
    });
}
