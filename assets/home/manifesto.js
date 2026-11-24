/*
 * Manifesto: words light up as the visitor scrolls, so the sentence is read at the pace it is revealed.
 * With reduced motion the text simply stays fully visible.
 */
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

export function initManifesto(section) {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const text = section.querySelector('[data-manifesto-text]');
    const words = section.querySelectorAll('[data-word]');
    if (!text || words.length === 0) {
        return;
    }

    gsap.fromTo(
        words,
        { opacity: 0.16 },
        {
            opacity: 1,
            ease: 'none',
            stagger: 0.1,
            scrollTrigger: { trigger: text, start: 'top 82%', end: 'bottom 50%', scrub: 0.5 },
        },
    );
}
