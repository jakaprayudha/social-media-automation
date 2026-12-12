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

// Header stays pinned while scrolling; add a shadow once content passes beneath it.
const topbar = document.querySelector('.topbar');
if (topbar) {
    const onScroll = () => topbar.classList.toggle('is-stuck', window.scrollY > 4);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
}

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const open = document.querySelector('[data-calendar-popover][open]');
    if (!open) return;
    open.open = false;
    const summary = open.querySelector('summary');
    if (summary) summary.focus();
});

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

    // Copy buttons: copy the referenced field's text and confirm briefly.
    root.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            const field = document.getElementById(button.dataset.copy);
            if (!field) return;
            const label = button.querySelector('span');
            const original = label ? label.textContent : '';
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(field.value ?? field.textContent);
                } else {
                    field.select();
                    document.execCommand('copy');
                    field.setSelectionRange(0, 0);
                }
                button.classList.add('is-copied');
                if (label) label.textContent = 'Tersalin';
            } catch (error) {
                if (label) label.textContent = 'Gagal menyalin';
            }
            setTimeout(() => {
                button.classList.remove('is-copied');
                if (label) label.textContent = original;
            }, 1800);
        });
    });

    // Studio AI: fill audience and tone from the selected company's brand profile, unless the user typed their own.
    const aiCompany = root.querySelector('#ai-create #content-company');
    if (aiCompany) {
        const fields = { brandAudience: root.querySelector('#ai-audience'), brandTone: root.querySelector('#ai-tone') };
        Object.values(fields).forEach((field) => field && field.addEventListener('input', () => { field.dataset.userEdited = '1'; }));
        aiCompany.addEventListener('change', () => {
            const option = aiCompany.selectedOptions[0];
            if (!option) return;
            Object.entries(fields).forEach(([key, field]) => {
                if (field && field.dataset.userEdited !== '1' && option.dataset[key]) field.value = option.dataset[key];
            });
        });
    }

    // Brand colours: keep the colour picker and the hex text field in sync.
    root.querySelectorAll('[data-color-for]').forEach((picker) => {
        const text = document.getElementById(picker.dataset.colorFor);
        if (!text) return;
        picker.addEventListener('input', () => { text.value = picker.value; });
        text.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(text.value)) picker.value = text.value.toLowerCase(); });
    });

    // Pending AI work: re-check status automatically while the page stays open.
    const autoRefresh = root.querySelector('[data-auto-refresh]');
    if (autoRefresh) {
        const seconds = Math.max(5, Number(autoRefresh.dataset.autoRefresh) || 8);
        setTimeout(() => {
            if (!autoRefresh.isConnected || document.hidden) return;
            document.dispatchEvent(new CustomEvent('postora:refresh'));
        }, seconds * 1000);
    }

    // Calendar: content/observance cards open as a modal; only one at a time.
    root.querySelectorAll('[data-calendar-popover]').forEach((popover) => {
        popover.addEventListener('toggle', () => {
            if (!popover.open) return;
            document.querySelectorAll('[data-calendar-popover][open]').forEach((other) => {
                if (other !== popover) other.open = false;
            });
            document.body.classList.add('popover-open');
        });
        popover.addEventListener('toggle', () => {
            if (!document.querySelector('[data-calendar-popover][open]')) document.body.classList.remove('popover-open');
        });
    });

    // Calendar filter: only offer campaigns of the selected company, so the combination is always valid.
    const filterForm = root.querySelector('[data-calendar-filters]');
    if (filterForm) {
        const company = filterForm.querySelector('select[name="company"]');
        const campaign = filterForm.querySelector('select[name="campaign"]');
        if (company && campaign) {
            const sync = () => {
                Array.from(campaign.options).forEach((option) => {
                    if (!option.dataset.companyId) return;
                    const hide = company.value !== 'all' && option.dataset.companyId !== company.value;
                    option.hidden = hide;
                    option.disabled = hide;
                    if (hide && option.selected) campaign.value = 'all';
                });
            };
            company.addEventListener('change', sync);
            sync();
        }
    }

    // Campaigns: "Kampanye baru" opens the inline form instead of reloading the page.
    root.querySelectorAll('[data-open-details]').forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            const target = document.getElementById(trigger.dataset.openDetails);
            if (!target) return;
            event.preventDefault();
            target.open = true;
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            const field = target.querySelector('input:not([type="hidden"]), select, textarea');
            if (field) field.focus({ preventScroll: true });
        });
    });
    const campaignStart = root.querySelector('[data-campaign-start]');
    const campaignEnd = root.querySelector('[data-campaign-end]');
    if (campaignStart && campaignEnd) {
        campaignStart.addEventListener('change', () => {
            campaignEnd.min = campaignStart.value || '2000-01-01';
            if (campaignEnd.value && campaignStart.value && campaignEnd.value < campaignStart.value) campaignEnd.value = campaignStart.value;
        });
    }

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
                // Any empty area of the day opens the form; links, cards and buttons keep their own behaviour.
                if (event.target.closest('a, details, summary, button, form, input, label')) return;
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
            if (scroll === 'keep') { /* background refresh: stay where the reader is */ }
            else if (target) target.scrollIntoView({ block: 'start' });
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

    document.addEventListener('postora:refresh', () => {
        const url = new URL(location.href);
        cache.delete(url.href);
        load(url, { push: false, scroll: 'keep' });
    });

    history.replaceState({ soft: true }, '', location.href);
    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        if (isAdminUrl(url)) load(url, { push: false, scroll: false });
        else location.reload();
    });
})();
