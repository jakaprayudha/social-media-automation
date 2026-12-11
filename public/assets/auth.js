'use strict';

/* Form behaviour for the auth card. Runs on first load and again after every soft navigation. */
function initAuth(root) {
    root.querySelectorAll('[data-toggle-password]').forEach((button) => {
        const input = document.getElementById(button.dataset.togglePassword);
        if (!input) return;
        button.hidden = false;
        button.addEventListener('click', () => {
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(visible));
            const label = input.id === 'confirmation' ? 'konfirmasi kata sandi' : 'kata sandi';
            button.setAttribute('aria-label', `${visible ? 'Sembunyikan' : 'Tampilkan'} ${label}`);
        });
    });

    root.querySelectorAll('[data-auth-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('[type="submit"]');
            const status = form.querySelector('[data-submit-status]');
            if (button) {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            }
            if (status) status.textContent = 'Memproses permintaan Anda…';
        });
    });
}

initAuth(document);

window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-auth-form] [aria-busy="true"]').forEach((button) => {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    });
    document.querySelectorAll('[data-submit-status]').forEach((status) => {
        status.textContent = '';
    });
});

/*
 * Soft navigation between login, forgot and reset: only the form card is swapped, so the brand panel
 * never reloads. Pages with another layout (the admin dashboard) load normally.
 */
(() => {
    const card = document.getElementById('auth-form');
    if (!card || !window.fetch || !window.DOMParser || !history.pushState) return;

    const AUTH_PAGES = ['login', 'forgot', 'reset'];
    const cache = new Map();
    let controller = null;

    const isAuthUrl = (url) => url.origin === location.origin
        && url.pathname === location.pathname
        && AUTH_PAGES.includes(url.searchParams.get('page') || 'home');

    const swap = (doc, url, push) => {
        const next = doc.getElementById('auth-form');
        if (!next || !doc.querySelector('.auth-shell')) return false;
        const apply = () => {
            card.innerHTML = next.innerHTML;
            document.title = doc.title;
            if (push) history.pushState({ soft: true }, '', url.href);
            initAuth(card);
            const field = card.querySelector('.alert-error') ? card.querySelector('input:not([type="hidden"])') : null;
            (field || card).focus({ preventScroll: true });
        };
        if (document.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.startViewTransition(apply);
        } else {
            apply();
            card.style.animation = 'none';
            void card.offsetWidth;
            card.style.animation = '';
        }
        return true;
    };

    const load = async (url, { method = 'GET', body = null, push = true, form = null } = {}) => {
        if (controller) controller.abort();
        controller = new AbortController();
        const nativeFallback = () => {
            if (form) { form.dataset.native = '1'; form.submit(); } else location.assign(url);
        };
        try {
            const cached = method === 'GET' ? cache.get(url.href) : null;
            let html;
            let finalUrl = url;
            if (cached) {
                html = await cached;
            } else {
                const response = await fetch(url.href, {
                    method,
                    body,
                    credentials: 'same-origin',
                    headers: body ? { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' } : {},
                    signal: controller.signal,
                });
                finalUrl = new URL(response.url);
                if (!(response.headers.get('Content-Type') || '').includes('text/html')) return nativeFallback();
                html = await response.text();
                if (method !== 'GET') cache.clear();
                if (!isAuthUrl(finalUrl)) {
                    // Signed in (dashboard) or any other layout: load it as a normal page.
                    if (response.redirected || method === 'GET') { location.assign(finalUrl); return null; }
                    return nativeFallback();
                }
            }
            const doc = new DOMParser().parseFromString(html, 'text/html');
            if (!swap(doc, finalUrl, push)) {
                if (method === 'GET') location.assign(finalUrl); else nativeFallback();
            }
        } catch (error) {
            if (error.name !== 'AbortError') nativeFallback();
        }
        return null;
    };

    const linkUrl = (event) => {
        const link = event.target.closest && event.target.closest('a[href]');
        if (!link || link.target || link.hasAttribute('download')) return null;
        const url = new URL(link.href, location.href);
        // Reset links carry a one-time token: never prefetch or cache them.
        return isAuthUrl(url) ? url : null;
    };

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const url = linkUrl(event);
        if (!url) return;
        event.preventDefault();
        load(url);
    });

    document.addEventListener('pointerover', (event) => {
        const url = linkUrl(event);
        if (!url || url.searchParams.has('token') || cache.has(url.href)) return;
        const promise = fetch(url.href, { credentials: 'same-origin' }).then((response) => {
            if (!response.ok || response.redirected) throw new Error('skip');
            return response.text();
        });
        promise.catch(() => cache.delete(url.href));
        cache.set(url.href, promise);
        setTimeout(() => cache.delete(url.href), 15000);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (form.dataset.native === '1' || form.target) return;
        const action = new URL(form.getAttribute('action') || location.href, location.href);
        if ((form.getAttribute('method') || 'GET').toUpperCase() !== 'POST' || !isAuthUrl(action)) return;
        const params = new URLSearchParams();
        new FormData(form).forEach((value, key) => { if (typeof value === 'string') params.append(key, value); });
        event.preventDefault();
        load(action, { method: 'POST', body: params.toString(), form });
    });

    history.replaceState({ soft: true }, '', location.href);
    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        if (isAuthUrl(url)) load(url, { push: false }); else location.reload();
    });
})();
