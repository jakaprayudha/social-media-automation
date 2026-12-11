'use strict';

const toggle = document.querySelector('.menu-toggle');
const sidebar = document.getElementById('admin-sidebar');
const shell = document.querySelector('.admin-shell');

if (toggle && sidebar && shell) {
    const setExpanded = (expanded) => {
        sidebar.hidden = !expanded;
        shell.classList.toggle('sidebar-collapsed', !expanded);
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.setAttribute('aria-label', `${expanded ? 'Tutup' : 'Buka'} menu admin`);
    };
    toggle.hidden = false;
    const mobile = window.matchMedia('(max-width: 760px)');
    setExpanded(!mobile.matches);
    mobile.addEventListener('change', (event) => setExpanded(!event.matches));
    toggle.addEventListener('click', () => setExpanded(sidebar.hidden));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobile.matches && !sidebar.hidden) {
            setExpanded(false);
            toggle.focus();
        }

    });
}

/* Page-specific behaviour. Runs on first load and again after every soft navigation. */
function initPage(root) {
    root.querySelectorAll('form').forEach((form) => {
        if (form.querySelector('input[name="action"][value="generate_image"]')) {
            form.addEventListener('submit', () => {
                const button = form.querySelector('button[type="submit"]');
                if (button) {
                    button.disabled = true;
                    button.textContent = 'Membuat gambar... tunggu hingga 90 detik';
                }
                form.setAttribute('aria-busy', 'true');
            });
        }
    });

    const contentCreate = document.getElementById('content-create');
    const plannedAt = document.getElementById('content-planned-at');
    const contentTitle = document.getElementById('content-title');
    const contentCompany = document.getElementById('content-company');
    const contentCampaign = document.getElementById('content-campaign');

    if (contentCompany && contentCampaign) {
        const filterCampaigns = () => {
            Array.from(contentCampaign.options).forEach((option) => {
                const unavailable = option.value !== '' && option.dataset.companyId !== contentCompany.value;
                option.hidden = unavailable;
                option.disabled = unavailable;
                if (unavailable && option.selected) contentCampaign.value = '';
            });
        };
        contentCompany.addEventListener('change', filterCampaigns);
        filterCampaigns();
    }

    if (contentCreate && plannedAt && contentTitle) {
        const openContentForm = (date) => {
            const existingTime = plannedAt.value.split('T')[1] || '09:00';
            plannedAt.value = `${date}T${existingTime}`;
            contentCreate.open = true;
            contentCreate.scrollIntoView({ block: 'start' });
            contentTitle.focus({ preventScroll: true });
        };
        document.querySelectorAll('[data-add-date]').forEach((link) => {
            link.addEventListener('click', (event) => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                openContentForm(link.dataset.addDate);
            });
        });
        document.querySelectorAll('[data-calendar-date]').forEach((cell) => {
            cell.addEventListener('click', (event) => {
                if (event.target !== cell) return;
                openContentForm(cell.dataset.calendarDate);
            });
        });
    }
}

initPage(document);

/*
 * Soft navigation: admin links and forms are fetched in the background and only <main> is swapped,
 * so the sidebar never reloads or flashes. Anything unusual falls back to a normal page load.
 */
(() => {
    const main = document.getElementById('main-content');
    if (!main || !window.fetch || !window.DOMParser || !history.pushState) return;

    const progress = document.createElement('div');
    progress.className = 'nav-progress';
    progress.setAttribute('aria-hidden', 'true');
    document.body.appendChild(progress);
    const live = document.createElement('p');
    live.className = 'visually-hidden';
    live.setAttribute('aria-live', 'polite');
    document.body.appendChild(live);

    const cache = new Map();
    const CACHE_MS = 15000;
    let controller = null;
    let progressTimer = 0;

    const startProgress = () => {
        clearTimeout(progressTimer);
        progress.classList.remove('done');
        progress.classList.add('active');
    };
    const endProgress = () => {
        progress.classList.add('done');
        progressTimer = setTimeout(() => progress.classList.remove('active', 'done'), 350);
    };

    const isAdminUrl = (url) => url.origin === location.origin
        && url.pathname === location.pathname
        && url.searchParams.get('page') === 'admin'
        && !url.searchParams.has('download')
        && !url.searchParams.has('image_download');

    const navLink = (url) => {
        const section = url.searchParams.get('section') || 'dashboard';
        document.querySelectorAll('.sidebar .nav-link[href]').forEach((link) => {
            const linkSection = new URL(link.href).searchParams.get('section') || 'dashboard';
            const active = linkSection === section;
            link.classList.toggle('active', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    };

    const swap = (doc, url, { push, scroll }) => {
        const nextMain = doc.getElementById('main-content');
        if (!nextMain || !doc.querySelector('.admin-shell')) return false;
        const apply = () => {
            main.innerHTML = nextMain.innerHTML;
            document.title = doc.title;
            ['.breadcrumb', '.shell-badge'].forEach((selector) => {
                const current = document.querySelector(selector);
                const next = doc.querySelector(selector);
                if (current && next) current.innerHTML = next.innerHTML;
            });
            navLink(url);
            if (push) history.pushState({ soft: true }, '', url.href);
            initPage(main);
            const target = url.hash && document.getElementById(decodeURIComponent(url.hash.slice(1)));
            if (target) target.scrollIntoView({ block: 'start' });
            else if (scroll) window.scrollTo({ top: 0 });
            main.focus({ preventScroll: true });
            live.textContent = `Halaman ${doc.title} dimuat`;
            const mobile = window.matchMedia('(max-width: 760px)').matches;
            if (mobile && toggle && sidebar && !sidebar.hidden) toggle.click();
        };
        main.classList.remove('page-enter');
        if (document.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.startViewTransition(apply);
        } else {
            apply();
            void main.offsetWidth;
            main.classList.add('page-enter');
        }
        return true;
    };

    const fallback = (url, method) => {
        if (method === 'GET') location.assign(url);
        return null;
    };

    const load = async (url, { method = 'GET', body = null, push = true, scroll = true, form = null } = {}) => {
        if (controller) controller.abort();
        controller = new AbortController();
        startProgress();
        try {
            let html = null;
            let finalUrl = url;
            const cached = method === 'GET' && cache.get(url.href);
            if (cached && Date.now() - cached.time < CACHE_MS) {
                html = await cached.promise;
            } else {
                const response = await fetch(url.href, {
                    method,
                    body,
                    credentials: 'same-origin',
                    headers: body ? { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' } : {},
                    signal: controller.signal,
                });
                finalUrl = new URL(response.url);
                const type = response.headers.get('Content-Type') || '';
                if (!type.includes('text/html')) {
                    return fallback(response.redirected ? finalUrl : url, 'GET');
                }
                html = await response.text();
                if (method !== 'GET') cache.clear();
                if (!isAdminUrl(finalUrl)) {
                    // Login, logout or session expiry: let the browser load that page normally.
                    if (response.redirected || method === 'GET') return fallback(finalUrl, 'GET');
                    if (form) { form.dataset.native = '1'; form.submit(); }
                    return null;
                }
            }
            const doc = new DOMParser().parseFromString(html, 'text/html');
            if (!swap(doc, finalUrl, { push, scroll })) {
                if (method === 'GET') location.assign(finalUrl);
                else if (form) { form.dataset.native = '1'; form.submit(); }
            }
        } catch (error) {
            if (error.name === 'AbortError') return null;
            if (method === 'GET') location.assign(url);
            else if (form) { form.dataset.native = '1'; form.submit(); }
        } finally {
            endProgress();
        }
        return null;
    };

    const prefetch = (url) => {
        if (cache.has(url.href) && Date.now() - cache.get(url.href).time < CACHE_MS) return;
        const promise = fetch(url.href, { credentials: 'same-origin' })
            .then((response) => {
                const type = response.headers.get('Content-Type') || '';
                if (!response.ok || response.redirected || !type.includes('text/html')) throw new Error('skip');
                return response.text();
            });
        promise.catch(() => cache.delete(url.href));
        cache.set(url.href, { time: Date.now(), promise });
    };

    const linkTarget = (event) => {
        const link = event.target.closest && event.target.closest('a[href]');
        if (!link || link.target || link.hasAttribute('download') || link.dataset.noSwap !== undefined) return null;
        const url = new URL(link.href, location.href);
        if (!isAdminUrl(url)) return null;
        return { link, url };
    };

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const found = linkTarget(event);
        if (!found) return;
        const { url } = found;
        if (url.hash && url.href.split('#')[0] === location.href.split('#')[0]) return;
        event.preventDefault();
        load(url);
    });

    let hoverTimer = 0;
    document.addEventListener('pointerover', (event) => {
        const found = linkTarget(event);
        if (!found) return;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => prefetch(found.url), 65);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || form.dataset.native === '1' || form.target || form.dataset.noSwap !== undefined) return;
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        const action = new URL(form.getAttribute('action') || location.href, location.href);
        if (!isAdminUrl(action) || !['GET', 'POST'].includes(method)) return;
        const data = new FormData(form);
        const submitter = event.submitter;
        if (submitter && submitter.name) data.append(submitter.name, submitter.value);
        const params = new URLSearchParams();
        data.forEach((value, key) => { if (typeof value === 'string') params.append(key, value); });
        event.preventDefault();
        if (method === 'GET') {
            action.search = params.toString();
            if (!isAdminUrl(action)) { location.assign(action); return; }
            load(action);
        } else {
            load(action, { method: 'POST', body: params.toString(), form });
        }
    });

    history.replaceState({ soft: true }, '', location.href);
    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        if (isAdminUrl(url)) load(url, { push: false, scroll: false });
        else location.reload();
    });
})();
