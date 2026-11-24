/*
 * Scroll-driven hero: the film does not play by itself, scrolling moves it forward.
 *
 * The hero is pinned for SCROLL_LENGTH viewport heights. One GSAP timeline, scrubbed by the scroll,
 * moves the film's playhead (frame drawn on the canvas) and reveals the texts. Its positions are
 * expressed in seconds of film, so the cues match the storyboard (docs/STORYBOARD_PROMPTS.md).
 *
 * With reduced motion, or when the frames are missing, the hero is a still image of the final shot
 * with every text visible (class "is-static").
 */
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { createFrameSequence } from './frame-sequence.js';

gsap.registerPlugin(ScrollTrigger);

/** Footage covered by the frames: 217 frames at 24 fps, about 9 s (the last fade is cut). */
const FILM_SECONDS = 9;

/** Text cues in film seconds. Shots: 0-2 s coupe, 2-4 s tunnel, 4-6 s SUV, 6-8 s details, 8-9 s studio. */
const CUES = {
    // The opening title card (headline, line, and the search on phones) leaves just before the first word...
    titleLeave: 1.8,
    words: [2.2, 4.2, 6.2],
    wordHold: 1.4,
    // ...and comes back with the final shot.
    title: 7.9,
    details: 8.3,
};

/** Start of each step (01 to 05) in film seconds: one step per shot. */
const STEP_STARTS = [0, 2, 4, 6, 8];

/** Where each step marker jumps to, in film seconds: inside the shot, once its word is on screen. */
const STEP_TARGETS = [0, 2.9, 4.9, 6.9, FILM_SECONDS];

/** Scroll distance of the pinned film, in viewport heights. */
const SCROLL_LENGTH = 3;

const saveData = () => navigator.connection?.saveData === true;

export function initHero(hero) {
    const canvas = hero.querySelector('[data-hero-canvas]');
    const frameCount = Number(hero.dataset.frameCount || 0);
    const frameUrl = hero.dataset.frameUrl;
    const stepButtons = [...hero.querySelectorAll('[data-hero-step]')];
    const progressBar = hero.querySelector('[data-hero-progress]');

    if (!canvas || frameCount === 0 || !frameUrl || saveData()) {
        showStill(hero);

        return;
    }

    const film = createFrameSequence(canvas, {
        count: frameCount,
        urlFor: (index) => frameUrl.replace('{n}', String(index + 1).padStart(4, '0')),
    });

    let timeline = null;

    function updateProgress(progress) {
        if (progressBar) {
            progressBar.style.transform = `scaleX(${progress})`;
        }
        const time = progress * FILM_SECONDS;
        let active = 0;
        STEP_STARTS.forEach((start, index) => {
            if (time >= start - 0.01) {
                active = index;
            }
        });
        stepButtons.forEach((button, index) => {
            if (index === active) {
                button.setAttribute('aria-current', 'step');
            } else {
                button.removeAttribute('aria-current');
            }
        });
    }

    stepButtons.forEach((button, index) => {
        button.addEventListener('click', () => {
            const trigger = timeline?.scrollTrigger;
            if (!trigger) {
                return;
            }
            const progress = STEP_TARGETS[index] / FILM_SECONDS;
            window.scrollTo({ top: trigger.start + (trigger.end - trigger.start) * progress, behavior: 'smooth' });
        });
    });

    // GSAP runs this callback only when at least one condition matches: "desktop" and "mobile" are
    // complementary so it always runs, and it re-runs (after reverting) when the viewport crosses 1024 px.
    gsap.matchMedia().add(
        {
            reduce: '(prefers-reduced-motion: reduce)',
            desktop: '(min-width: 1024px)',
            mobile: '(max-width: 1023.98px)',
        },
        (context) => {
            const { reduce, desktop } = context.conditions;

            if (reduce) {
                showStill(hero);

                return () => hero.classList.remove('is-static');
            }

            hero.classList.remove('is-static');
            film.start();
            film.show(0);

            timeline = buildFilmTimeline(hero, film, frameCount, { searchStepsAside: !desktop, onProgress: updateProgress });
            document.documentElement.classList.add('intro-ready');
            updateProgress(0);

            // The opening title card: the first thing seen, so it comes in by itself (time, not scroll).
            gsap.from(hero.querySelector('.hero__content'), { opacity: 0, y: 20, duration: 0.9, delay: 0.2, ease: 'power3.out', clearProps: 'opacity,transform' });

            return () => {
                timeline = null;
            };
        },
    );

    requestParticles(hero);
}

function buildFilmTimeline(hero, film, frameCount, { searchStepsAside, onProgress }) {
    const words = hero.querySelectorAll('[data-hero-word]');
    const titleWords = hero.querySelectorAll('[data-hero-title-word]');
    const details = hero.querySelectorAll('[data-hero-detail]');
    const search = hero.querySelector('[data-hero-search]');

    const playhead = { frame: 0 };

    const timeline = gsap.timeline({
        defaults: { duration: 0.6, ease: 'power3.out' },
        scrollTrigger: {
            trigger: hero,
            start: 'top top',
            end: () => `+=${window.innerHeight * SCROLL_LENGTH}`,
            pin: true,
            scrub: 0.35,
            anticipatePin: 1,
            invalidateOnRefresh: true,
            onUpdate: (self) => onProgress(self.progress),
        },
    });

    // The film itself: linear, so scroll distance and footage stay proportional.
    timeline.to(
        playhead,
        {
            frame: frameCount - 1,
            duration: FILM_SECONDS,
            ease: 'none',
            onUpdate: () => film.show(Math.round(playhead.frame)),
        },
        0,
    );

    // One word per shot: it rises with the cut, holds, then leaves upwards before the next cut.
    CUES.words.forEach((at, index) => {
        if (!words[index]) {
            return;
        }
        timeline
            .fromTo(words[index], { yPercent: 110 }, { yPercent: 0 }, at)
            .to(words[index], { yPercent: -110, duration: 0.45, ease: 'power2.in' }, at + CUES.wordHold);
    });

    // The headline is there from the first image. It leaves before the first word, and comes back with the
    // final shot ("immediateRender: false": the opening state is the one written in the CSS, not the "from" one).
    timeline
        .to(titleWords, { yPercent: -110, duration: 0.45, ease: 'power2.in', stagger: 0.04 }, CUES.titleLeave)
        .to(details, { autoAlpha: 0, y: -8, duration: 0.3 }, CUES.titleLeave)
        .fromTo(titleWords, { yPercent: 110 }, { yPercent: 0, duration: 0.7, stagger: 0.06, ease: 'expo.out', immediateRender: false }, CUES.title)
        .fromTo(details, { autoAlpha: 0, y: 16 }, { autoAlpha: 1, y: 0, stagger: 0.1, immediateRender: false }, CUES.details);

    // On phones and tablets the search panel is part of the opening card, but it would cover the film: it steps
    // aside with the headline and returns with the final shot.
    if (searchStepsAside && search) {
        timeline
            .to(search, { autoAlpha: 0, y: 24, duration: 0.3 }, CUES.titleLeave)
            .fromTo(search, { autoAlpha: 0, y: 24 }, { autoAlpha: 1, y: 0, immediateRender: false }, CUES.details);
    }

    return timeline;
}

function showStill(hero) {
    hero.classList.add('is-static');
    document.documentElement.classList.add('intro-ready');
}

/*
 * Optional Three.js dust over the film: desktop, fine pointer, WebGL, no reduced motion or data saver.
 */
function requestParticles(hero) {
    if (!canRenderParticles()) {
        return;
    }
    const media = hero.querySelector('[data-hero-media]');
    const whenIdle = window.requestIdleCallback ?? ((callback) => window.setTimeout(callback, 600));

    whenIdle(async () => {
        try {
            const { mountParticles } = await import('./hero-particles.js');
            if (hero.classList.contains('is-static')) {
                return;
            }
            const particles = mountParticles(media);
            gsap.to(particles.canvas, { opacity: 1, duration: 2.4, ease: 'power1.out' });

            // Render only while the hero is on screen.
            new IntersectionObserver(([entry]) => (entry.isIntersecting ? particles.start() : particles.stop()), {
                threshold: 0.05,
            }).observe(hero);
        } catch (error) {
            // Decorative layer only: the hero is complete without it.
            console.warn('AUTOVISION: hero particles disabled.', error);
        }
    });
}

function canRenderParticles() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || saveData()) {
        return false;
    }
    if (!window.matchMedia('(min-width: 1024px) and (pointer: fine)').matches) {
        return false;
    }
    const probe = document.createElement('canvas');
    const context = probe.getContext('webgl2') ?? probe.getContext('webgl');
    context?.getExtension('WEBGL_lose_context')?.loseContext();

    return context !== null;
}
