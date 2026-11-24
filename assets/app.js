/*
 * Entry point loaded on every page (see templates/base.html.twig).
 * Page-specific code lives in its own entry point, e.g. assets/home.js for the homepage.
 */
import './styles/app.css';

/*
 * "Coming soon": any element with data-soon (button, link or form) whose feature is not built yet
 * shows a short message instead of leading to a missing page. data-soon may hold its own message.
 * Remove the attribute from an element as soon as its feature exists.
 */
const toast = document.querySelector('[data-toast]');
let toastTimer;

function announceSoon(element) {
    if (!toast) {
        return;
    }
    toast.textContent = element.dataset.soon || toast.dataset.defaultMessage;
    toast.hidden = false;
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
        toast.hidden = true;
    }, 3500);
}

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-soon]');
    // Clicks inside a "soon" form are handled on submit, so its fields stay usable.
    if (!trigger || trigger.tagName === 'FORM') {
        return;
    }
    event.preventDefault();
    announceSoon(trigger);
});

document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-soon]');
    if (form) {
        event.preventDefault();
        announceSoon(form);
    }
});

/*
 * Mobile menu.
 */
const header = document.querySelector('[data-site-header]');
const menuToggle = document.querySelector('[data-menu-toggle]');
const menu = document.querySelector('[data-mobile-menu]');

function setMenu(open) {
    if (!menuToggle || !menu) {
        return;
    }
    menu.hidden = !open;
    menuToggle.setAttribute('aria-expanded', String(open));
    menuToggle.setAttribute('aria-label', open ? menuToggle.dataset.labelClose : menuToggle.dataset.labelOpen);
    menuToggle.querySelector('[data-menu-icon-open]').hidden = open;
    menuToggle.querySelector('[data-menu-icon-close]').hidden = !open;
    header?.classList.toggle('is-menu-open', open);
}

menuToggle?.addEventListener('click', () => setMenu(menu.hidden));
menu?.addEventListener('click', (event) => {
    if (event.target.closest('a')) {
        setMenu(false);
    }
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menu && !menu.hidden) {
        setMenu(false);
        menuToggle.focus();
    }
});

/*
 * Header laid over a hero: it becomes solid once the hero has been scrolled past.
 */
const overlayHero = document.querySelector('[data-hero]');
if (header?.classList.contains('site-header--overlay') && overlayHero) {
    new IntersectionObserver(
        ([entry]) => header.classList.toggle('is-solid', !entry.isIntersecting),
        { rootMargin: `-${header.offsetHeight}px 0px 0px 0px` },
    ).observe(overlayHero);
}
