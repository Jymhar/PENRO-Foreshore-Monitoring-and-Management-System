/**
 * Offline/PWA entry module.
 *
 * - Registers the service worker (user-confirmed updates, reload once on controller change).
 * - Keeps online Livewire pages untouched; activates #offline-workspace only when
 *   offline/server unreachable or booting from cached HTML while disconnected.
 * - Wires sync triggers/status UI, dashboard conflict deep links, and safe sign-out.
 */
import { allConflicts, allOutbox, clearLocalData } from './offline-db.js';
import {
    checkServerReachable,
    clearCachedPages,
    onSyncStatus,
    refreshDevice,
    registerBackgroundSync,
    setupSyncTriggers,
    sync,
    syncState,
} from './offline-sync.js';
import {
    activateWorkspace,
    closeOfflineModals,
    configureWorkspace,
    deactivateWorkspace,
    isWorkspaceActive,
    isWorkspaceFormDirty,
    isWorkspacePath,
    openConflictModal,
    openSyncModal,
    refreshOpenModalIfSafe,
    refreshWorkspace,
    renderWorkspaceRoute,
    showToast,
    updateDashboardConflictSection,
} from './offline-workspace.js';

let booted = false;
let swReloaded = false;
let swReloadPending = false;
let submittingLogout = false;
let dashboardTimer = null;

function isServerOnline() {
    return navigator.onLine && syncState().serverReachable !== false;
}

function isOfflineLike() {
    return !navigator.onLine || syncState().serverReachable === false;
}

function setOnlinePill() {
    const label = document.querySelector('[data-online-pill-label]');
    const dot = document.querySelector('[data-online-pill-dot]');
    const pill = document.querySelector('[data-online-pill]');
    if (!label || !pill) return;

    const online = isServerOnline();
    const text = !navigator.onLine ? 'Offline' : (syncState().serverReachable === false ? 'Server offline' : 'Online');
    if (label.textContent !== text) label.textContent = text;

    for (const cls of ['bg-success-50', 'text-success-600', 'bg-warning-50', 'text-warning-600']) {
        const shouldHave = online
            ? (cls === 'bg-success-50' || cls === 'text-success-600')
            : (cls === 'bg-warning-50' || cls === 'text-warning-600');
        pill.classList.toggle(cls, shouldHave);
    }
    if (dot) {
        dot.classList.toggle('bg-success-600', online);
        dot.classList.toggle('bg-warning-600', !online);
    }
}

function updateSyncTrigger(state) {
    const label = document.querySelector('[data-sync-trigger-label]');
    const badge = document.querySelector('[data-sync-trigger-badge]');
    const pending = state.pending ?? 0;
    const rejected = state.rejected ?? 0;
    const conflicts = state.conflicts ?? 0;
    const total = pending + rejected + conflicts;

    if (label) label.textContent = state.syncing ? 'Syncing…' : 'Sync';

    if (badge) {
        if (total > 0) {
            badge.hidden = false;
            badge.textContent = total > 99 ? '99+' : String(total);
            badge.className = `inline-flex items-center rounded-full px-1.5 py-0.5 text-[0.65rem] font-semibold leading-none ring-1 ring-inset ${
                rejected > 0 || conflicts > 0
                    ? 'bg-danger-50 text-danger-600 ring-danger-600/20'
                    : 'bg-warning-50 text-warning-600 ring-warning-600/20'
            }`;
        } else {
            badge.hidden = true;
            badge.textContent = '';
        }
    }

    if (conflicts > 0) {
        void updateDashboardConflictSection();
    } else if (dashboardTimer === null) {
        dashboardTimer = window.setTimeout(() => {
            dashboardTimer = null;
            void updateDashboardConflictSection();
        }, 250);
    }
}

function bannerIcon(kind) {
    const paths = {
        offline: '<line x1="2" x2="22" y1="2" y2="22"/><path d="M8.5 16.5a5 5 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 4.17-2.65"/><path d="M10.66 5c4.01-.36 8.14.9 11.34 3.76"/><line x1="12" x2="12.01" y1="20" y2="20"/>',
        warning: '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
        online: '<path d="M21.801 10A10 10 0 1 1 17 3.335"/><path d="m9 11 3 3L22 4"/>',
    };
    return `<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths[kind] ?? paths.warning}</svg>`;
}

function renderBanner() {
    const root = document.getElementById('offline-banner-root');
    if (!root) return;

    const workspace = isWorkspaceActive();
    const onApplications = isWorkspacePath(window.location.pathname);

    if (!isServerOnline()) {
        const unreachableOnly = navigator.onLine && syncState().serverReachable === false;
        root.hidden = false;
        root.innerHTML = `<div class="mb-4 flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-warning-600/30 bg-warning-50 px-4 py-3 text-sm text-ink-800 shadow-sm" role="status">
            <div class="flex min-w-0 items-start gap-2.5">
                <span class="mt-0.5 text-warning-600">${bannerIcon(unreachableOnly ? 'warning' : 'offline')}</span>
                <div class="min-w-0">
                    <p class="font-semibold text-penro-900">${unreachableOnly ? 'Server unreachable' : 'Offline mode'}</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-ink-600">${workspace || onApplications
                        ? 'Offline mode — changes are saved on this device and sync when reconnected.'
                        : 'You are offline. Open the offline register to review and edit cached applications.'}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                ${!workspace && !onApplications ? '<a href="/applications" class="inline-flex items-center rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800">Open offline register</a>' : ''}
                <button type="button" data-banner-sync-now class="inline-flex items-center rounded-lg border border-line-300 bg-white px-3 py-1.5 text-xs font-semibold text-penro-900 transition hover:border-penro-800/30">Sync now</button>
            </div>
        </div>`;
        bindBannerButtons(root);
        return;
    }

    if (workspace && isServerOnline()) {
        root.hidden = false;
        root.innerHTML = `<div class="mb-4 flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-success-600/25 bg-success-50 px-4 py-3 text-sm text-ink-800 shadow-sm" role="status">
            <div class="flex min-w-0 items-start gap-2.5">
                <span class="mt-0.5 text-success-600">${bannerIcon('online')}</span>
                <div class="min-w-0">
                    <p class="font-semibold text-penro-900">Back online — live server data is available.</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-ink-600">Reload to return to the live database view, or finish your offline edits here first.</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-banner-sync-now class="inline-flex items-center rounded-lg border border-line-300 bg-white px-3 py-1.5 text-xs font-semibold text-penro-900 transition hover:border-penro-800/30">Sync now</button>
                <button type="button" data-back-online-reload class="inline-flex items-center rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800">Back online — Reload live data</button>
            </div>
        </div>`;
        bindBannerButtons(root);
        return;
    }

    root.hidden = true;
    root.innerHTML = '';
}

function bindBannerButtons(root) {
    root.querySelector('[data-banner-sync-now]')?.addEventListener('click', async () => {
        await sync({ manual: true });
        renderBanner();
    });
    root.querySelector('[data-back-online-reload]')?.addEventListener('click', () => {
        requestOnlineReload();
    });
}

function requestOnlineReload() {
    if (isWorkspaceFormDirty() && !window.confirm('You have unsaved form changes in the offline workspace. Reloading now will discard them. Continue?')) {
        return;
    }
    window.location.reload();
}

function showSwUpdateBanner(registration) {
    const root = document.getElementById('offline-sw-update');
    if (!root || !registration?.waiting) return;
    root.hidden = false;
    root.innerHTML = `<div class="mb-4 flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-penro-800/20 bg-white px-4 py-3 text-sm text-ink-800 shadow-sm" role="status">
        <div class="min-w-0">
            <p class="font-semibold text-penro-900">Update available</p>
            <p class="mt-0.5 text-xs leading-relaxed text-ink-600">A newer version of the app shell is ready. Update now to switch to it at a safe moment.</p>
        </div>
        <button type="button" data-sw-update-now class="inline-flex items-center rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800">Update now</button>
    </div>`;
    root.querySelector('[data-sw-update-now]')?.addEventListener('click', () => {
        if (isWorkspaceFormDirty() && !window.confirm('You have unsaved offline form changes. Reloading now may discard them. Update anyway?')) {
            return;
        }
        const waiting = registration.waiting;
        if (!waiting) return;
        swReloadPending = true;
        waiting.postMessage({ type: 'SKIP_WAITING' });
    });
}

async function registerServiceWorker() {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;

    try {
        const registration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });

        if (registration.waiting && navigator.serviceWorker.controller) {
            showSwUpdateBanner(registration);
        }

        registration.addEventListener('updatefound', () => {
            const installing = registration.installing;
            if (!installing) return;
            installing.addEventListener('statechange', () => {
                if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                    showSwUpdateBanner(registration);
                }
            });
        });

        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (!swReloadPending || swReloaded) return;
            swReloaded = true;
            window.location.reload();
        });
    } catch (error) {
        console.warn('Service worker registration failed', error);
    }
}

async function handleLogoutSubmit(event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (!form.matches('form[data-logout-form], form[action$="/logout"]')) return;
    if (submittingLogout || form.dataset.logoutConfirmed === 'true') return;

    event.preventDefault();
    event.stopPropagation();

    let pendingCount = 0;
    let rejectedCount = 0;
    let conflictCount = 0;
    try {
        const [outbox, conflicts] = await Promise.all([allOutbox(), allConflicts()]);
        pendingCount = outbox.filter((entry) => entry.status !== 'rejected').length;
        rejectedCount = outbox.filter((entry) => entry.status === 'rejected').length;
        conflictCount = conflicts.filter((entry) => entry.status !== 'resolved').length;
    } catch {
        // IndexedDB may be unavailable; still proceed to clear what is accessible.
    }

    const unsynced = pendingCount + rejectedCount + conflictCount;
    if (unsynced > 0) {
        const confirmed = window.confirm(
            `Sign out with unsynced offline data?\n\n`
            + `Pending changes: ${pendingCount}\n`
            + `Rejected changes needing review: ${rejectedCount}\n`
            + `Open conflicts: ${conflictCount}\n\n`
            + 'Signing out clears offline cached data and unsynced changes on this device. Continue?'
        );
        if (!confirmed) return;
    }

    submittingLogout = true;
    form.dataset.logoutConfirmed = 'true';
    try {
        await clearLocalData();
        await clearCachedPages();
    } catch {
        // Server logout still revokes the device token and clears the cookie.
    }
    form.submit();
}

function confirmLeaveDirtyForm() {
    if (!isWorkspaceFormDirty()) return true;
    return window.confirm('You have unsaved changes in this offline form. Discard them and continue?');
}

function onDocumentClick(event) {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) return;

    const syncOpen = target.closest('[data-open-sync]');
    if (syncOpen) {
        event.preventDefault();
        event.stopPropagation();
        void openSyncModal();
        return;
    }

    const review = target.closest('[data-review-conflict]');
    if (review) {
        event.preventDefault();
        event.stopPropagation();
        const id = review.getAttribute('data-review-conflict');
        if (id) void openConflictModal(id);
        return;
    }

    const backOnline = target.closest('[data-back-online-reload]');
    if (backOnline) {
        event.preventDefault();
        requestOnlineReload();
        return;
    }

    const bannerSync = target.closest('[data-banner-sync-now]');
    if (bannerSync) {
        event.preventDefault();
        void sync({ manual: true }).then(renderBanner);
        return;
    }

    const anchor = target.closest('a[href]');
    if (!anchor) return;
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (anchor.target && anchor.target !== '_self') return;
    if (anchor.hasAttribute('download')) return;

    const href = anchor.getAttribute('href') ?? '';
    if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:')) return;

    const url = new URL(anchor.href, window.location.origin);
    if (url.origin !== window.location.origin) return;

    const conflictId = url.searchParams.get('conflict');
    const conflictsOpen = url.searchParams.get('conflicts') === 'open';
    const isAppsTarget = isWorkspacePath(url.pathname);

    // Dashboard conflict links must be intercepted in ALL states (online and offline).
    if (isAppsTarget && conflictId && !isWorkspaceActive()) {
        event.preventDefault();
        event.stopPropagation();
        void (async () => {
            await sync({ manual: true });
            await openConflictModal(conflictId);
        })();
        return;
    }

    if (isAppsTarget && conflictsOpen && !isWorkspaceActive() && isServerOnline()) {
        event.preventDefault();
        event.stopPropagation();
        void openSyncModal();
        return;
    }

    if (!isWorkspaceActive() && !isOfflineLike()) {
        return;
    }

    if (isAppsTarget) {
        event.preventDefault();
        event.stopPropagation();
        if (isWorkspaceActive() && !confirmLeaveDirtyForm()) return;

        closeOfflineModals({ force: true });
        const nextHref = `${url.pathname}${url.search}`;
        if (!isWorkspaceActive()) {
            activateWorkspace(url.pathname, url.search);
        }
        window.history.pushState({ offlineWorkspace: true }, '', nextHref);
        void renderWorkspaceRoute(url.pathname, url.search);
        window.scrollTo?.({ top: 0, behavior: 'instant' });
        return;
    }

    // Non-register internal links while offline: keep the user on an informative offline screen.
    // When back online with a reachable server, allow normal Livewire/browser navigation.
    if (isOfflineLike()) {
        event.preventDefault();
        event.stopPropagation();
        if (isWorkspaceActive() && !confirmLeaveDirtyForm()) return;
        window.history.pushState({ offlineWorkspace: true }, '', url.pathname + url.search);
        closeOfflineModals({ force: true });
        void renderWorkspaceRoute(url.pathname, url.search);
    }
}

function onPopState() {
    const path = window.location.pathname;
    const search = window.location.search;

    if (isOfflineLike()) {
        if (isWorkspaceActive() || isWorkspacePath(path)) {
            void renderWorkspaceRoute(path, search);
        }
        return;
    }

    if (isWorkspaceActive()) {
        deactivateWorkspace();
        renderBanner();
    }
}

async function boot() {
    if (booted) return;
    booted = true;

    configureWorkspace({
        onNavigate: (href) => {
            const url = new URL(href, window.location.origin);
            window.history.pushState({ offlineWorkspace: true }, '', url.pathname + url.search);
            void renderWorkspaceRoute(url.pathname, url.search);
        },
        onUrlChange: (href, { replace = true } = {}) => {
            if (replace) window.history.replaceState(window.history.state ?? {}, '', href);
            else window.history.pushState({ offlineWorkspace: true }, '', href);
        },
        onRequestOnlineReload: requestOnlineReload,
    });

    setupSyncTriggers();
    registerBackgroundSync();

    onSyncStatus((state) => {
        setOnlinePill();
        updateSyncTrigger(state);
        renderBanner();
        void updateDashboardConflictSection();
        void refreshOpenModalIfSafe();

        if (isWorkspaceActive() && !state.syncing) {
            void refreshWorkspace({ preserveNotice: true });
        }
    });

    // Re-apply pill label after Alpine's online/offline handlers update it.
    window.addEventListener('online', () => window.setTimeout(setOnlinePill, 0));
    window.addEventListener('offline', () => {
        window.setTimeout(setOnlinePill, 0);
        if (isWorkspacePath(window.location.pathname)) {
            void renderWorkspaceRoute(window.location.pathname, window.location.search);
        } else {
            renderBanner();
        }
    });

    document.addEventListener('click', onDocumentClick, true);
    document.addEventListener('submit', handleLogoutSubmit, true);
    window.addEventListener('popstate', onPopState);

    window.addEventListener('penro:local-data-cleared', (event) => {
        closeOfflineModals({ force: true });
        if (isWorkspaceActive()) {
            void renderWorkspaceRoute('/applications', '');
            window.history.replaceState({ offlineWorkspace: true }, '', '/applications');
        }
        renderBanner();
        const reason = event.detail?.reason;
        showToast(
            reason === 'revoked'
                ? 'This device was revoked. Local offline data and cached pages were cleared; sign in online to register again.'
                : 'Local offline data was cleared on this device.',
            'warning',
            8000
        );
    });

    document.addEventListener('livewire:navigated', () => {
        setOnlinePill();
        renderBanner();
        void updateDashboardConflictSection();
        if (isOfflineLike() && isWorkspacePath(window.location.pathname)) {
            void renderWorkspaceRoute(window.location.pathname, window.location.search);
        }
    });

    await registerServiceWorker();

    if (isWorkspacePath(window.location.pathname)) {
        if (!isServerOnline()) {
            await renderWorkspaceRoute(window.location.pathname, window.location.search);
        } else {
            // Check actual server reachability once without hijacking healthy online Livewire pages.
            const reachable = await checkServerReachable(true).catch(() => navigator.onLine);
            renderBanner();
            if (!reachable || !isServerOnline()) {
                await renderWorkspaceRoute(window.location.pathname, window.location.search);
            }
        }
    } else {
        renderBanner();
    }

    if (navigator.onLine) {
        void refreshDevice()
            .then(() => sync())
            .catch(() => {});
    }

    setOnlinePill();
    void updateDashboardConflictSection();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => { void boot(); }, { once: true });
} else {
    void boot();
}
