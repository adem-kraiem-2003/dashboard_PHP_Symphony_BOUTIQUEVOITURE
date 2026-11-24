/*
 * Homepage entry point (templates/home/index.html.twig).
 * ScrollTriggers are created in page order: hero (pinned), listing cards, manifesto.
 */
import './styles/home.css';
import './styles/listings.css';
import './search.js';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { initHero } from './home/hero.js';
import { initCardReveal } from './home/reveal.js';
import { initManifesto } from './home/manifesto.js';

const hero = document.querySelector('[data-hero]');
if (hero) {
    initHero(hero);
}

initCardReveal([...document.querySelectorAll('[data-reveal-card]')]);

const manifesto = document.querySelector('[data-manifesto]');
if (manifesto) {
    initManifesto(manifesto);
}

// The variable font can change line breaks once loaded: recompute scroll positions.
document.fonts?.ready.then(() => ScrollTrigger.refresh());
