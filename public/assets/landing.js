'use strict';

document.documentElement.classList.add('js');
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Header gains a glass background once the page scrolls.
const header = document.querySelector('[data-header]');
if (header) {
    const onScroll = () => header.classList.toggle('scrolled', window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
}

// Mobile menu.
const nav = document.querySelector('[data-nav]');
const toggle = document.querySelector('[data-nav-toggle]');
if (nav && toggle) {
    const mobile = window.matchMedia('(max-width: 820px)');
    const setOpen = (open) => {
        nav.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    };
    const sync = () => { toggle.hidden = !mobile.matches; if (!mobile.matches) setOpen(false); };
    sync();
    mobile.addEventListener('change', sync);
    toggle.addEventListener('click', () => setOpen(!nav.classList.contains('open')));
    nav.addEventListener('click', (event) => { if (event.target.closest('a')) setOpen(false); });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && nav.classList.contains('open')) { setOpen(false); toggle.focus(); }
    });
}

// Typing effect for the AI demo, started when it scrolls into view.
const typeText = (element) => {
    const text = element.dataset.typing || '';
    if (reducedMotion) { element.textContent = text; return; }
    let index = 0;
    element.classList.add('is-typing');
    const step = () => {
        index += 1;
        element.textContent = text.slice(0, index);
        if (index < text.length) setTimeout(step, 22 + Math.random() * 30);
        else setTimeout(() => element.classList.remove('is-typing'), 1200);
    };
    step();
};

// Reveal sections as they enter the viewport.
const revealables = document.querySelectorAll('.reveal, [data-typing]');
if ('IntersectionObserver' in window && !reducedMotion) {
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            const element = entry.target;
            if (element.dataset.typing !== undefined) typeText(element);
            else element.classList.add('visible');
            observer.unobserve(element);
        });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });
    revealables.forEach((element) => observer.observe(element));
} else {
    revealables.forEach((element) => {
        if (element.dataset.typing !== undefined) typeText(element);
        else element.classList.add('visible');
    });
}
