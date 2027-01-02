/**
 * Modal shell lifecycle, toast notifications, and dashboard conflict section
 * augmentation. Specific dialog contents live in `offline-modals.js`.
 */
import { allConflicts } from './offline-db.js';
import { esc, fmtDateTime, icon } from './offline-ui.js';

const modalState = {
    active: null, // { kind, title, eyebrow, maxWidth, busy, previousOverflow }
};

let coreHooks = { onNavigate: null };
let coreBound = false;

export function configureModalCore(hooks = {}) {
    coreHooks = { ...coreHooks, ...hooks };
    ensureCoreBound();
}

export function modalRoot() {
    return document.getElementById('offline-modal-root');
}

function toastRoot() {
    return document.getElementById('offline-toast-root');
}

export function getActiveModal() {
    return modalState.active;
}

export function isModalOpen() {
    return Boolean(modalState.active);
}

function ensureCoreBound() {
    if (coreBound) return;
    const root = modalRoot();
    if (!root) return;
    coreBound = true;

    root.addEventListener('click', (event) => {
        const closeTrigger = event.target.closest('[data-close-modal]');
        if (closeTrigger) {
            event.preventDefault();
            event.stopPropagation();
            closeOfflineModals();
            return;
        }

        const anchor = event.target.closest('a[href]');
        if (!anchor) return;
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (anchor.target && anchor.target !== '_self') return;

        const href = anchor.getAttribute('href');
        if (!href || href.startsWith('#')) return;

        event.preventDefault();
        event.stopPropagation();
        closeOfflineModals({ force: true });
        if (coreHooks.onNavigate) {
            coreHooks.onNavigate(href);
        } else {
            window.location.assign(href);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !modalState.active) return;
        if (modalState.active.busy) return;
        event.preventDefault();
        closeOfflineModals();
    });
}

export function openModalShell({ kind, title, eyebrow, maxWidth = 'max-w-3xl', bodyHtml = '' }) {
    ensureCoreBound();
    const root = modalRoot();
    if (!root) return;

    if (!modalState.active) {
        modalState.active = {
            kind,
            title,
            eyebrow,
            maxWidth,
            busy: false,
            previousOverflow: document.body.style.overflow || '',
        };
        document.body.style.overflow = 'hidden';
    } else {
        modalState.active = {
            ...modalState.active,
            kind,
            title,
            eyebrow,
            maxWidth,
        };
    }

    renderShellFrame(bodyHtml);

    const heading = root.querySelector('#offline-modal-title');
    if (heading && typeof heading.focus === 'function') {
        heading.focus({ preventScroll: true });
    }
}

function renderShellFrame(bodyHtml) {
    const root = modalRoot();
    if (!root || !modalState.active) return;

    const { title, eyebrow, maxWidth, busy } = modalState.active;

    root.innerHTML = `<div class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
        <button type="button" data-close-modal class="absolute inset-0 cursor-default bg-penro-950/50" aria-label="Close dialog"${busy ? ' disabled' : ''}></button>
        <div class="relative z-10 flex max-h-[92dvh] w-full ${esc(maxWidth)} flex-col overflow-hidden rounded-t-2xl border border-line-200 bg-parchment-50 shadow-2xl sm:rounded-2xl" role="dialog" aria-modal="true" aria-labelledby="offline-modal-title">
            <div class="flex items-start justify-between gap-3 border-b border-line-200 bg-white px-4 py-3.5 sm:px-6 sm:py-4">
                <div class="min-w-0">
                    <p data-modal-eyebrow class="text-[0.62rem] font-semibold uppercase tracking-[0.16em] text-ink-500">${esc(eyebrow)}</p>
                    <h2 id="offline-modal-title" tabindex="-1" class="mt-0.5 break-words text-base font-semibold text-penro-900 outline-none sm:text-lg">${esc(title)}</h2>
                </div>
                <button type="button" data-close-modal class="rounded-lg p-1.5 text-ink-500 transition hover:bg-parchment-100 hover:text-penro-900 disabled:cursor-not-allowed disabled:opacity-50" aria-label="Close dialog"${busy ? ' disabled' : ''}>${icon('x', 18)}</button>
            </div>
            <div data-modal-body class="min-w-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6 sm:py-5">${bodyHtml}</div>
        </div>
    </div>`;
}

export function setModalHeader({ title, eyebrow } = {}) {
    if (!modalState.active) return;
    if (title !== undefined) modalState.active.title = title;
    if (eyebrow !== undefined) modalState.active.eyebrow = eyebrow;

    const root = modalRoot();
    const heading = root?.querySelector('#offline-modal-title');
    if (heading && title !== undefined) heading.textContent = title;
    const eyebrowEl = root?.querySelector('[data-modal-eyebrow]');
    if (eyebrowEl && eyebrow !== undefined) eyebrowEl.textContent = eyebrow;
}

export function setModalBody(bodyHtml, { preserveScroll = true } = {}) {
    const root = modalRoot();
    if (!root) return;
    const body = root.querySelector('[data-modal-body]');
    if (!body) return;
    const scrollTop = body.scrollTop;
    body.innerHTML = bodyHtml;
    if (preserveScroll) {
        body.scrollTop = scrollTop;
    }
}

export function setModalBusy(busy) {
    if (!modalState.active) return;
    modalState.active.busy = Boolean(busy);
    const root = modalRoot();
    if (!root) return;
    root.querySelectorAll('[data-close-modal]').forEach((el) => {
        el.disabled = Boolean(busy);
    });
    root.querySelectorAll('button[data-resolve-choice], button[data-toggle-merge], form[data-merge-form] button[type="submit"]').forEach((el) => {
        el.disabled = Boolean(busy);
    });
}

export function closeOfflineModals({ force = false } = {}) {
    if (!modalState.active) return;
    if (modalState.active.busy && !force) return;

    const previousOverflow = modalState.active.previousOverflow ?? '';
    modalState.active = null;
    document.body.style.overflow = previousOverflow;
    const root = modalRoot();
    if (root) root.innerHTML = '';
}

export function showToast(message, tone = 'success', durationMs = 5200) {
    if (!message) return;
    const root = toastRoot();
    if (!root) return;

    const tones = {
        success: 'border-success-600/25 bg-white text-ink-800',
        info: 'border-penro-800/20 bg-white text-ink-800',
        warning: 'border-warning-600/30 bg-white text-ink-800',
        danger: 'border-danger-600/30 bg-white text-ink-800',
    };
    const iconColors = {
        success: 'text-success-600',
        info: 'text-penro-800',
        warning: 'text-warning-600',
        danger: 'text-danger-600',
    };
    const iconName = tone === 'danger' || tone === 'warning' ? 'alert-circle' : (tone === 'success' ? 'check-circle' : 'clock');

    const item = document.createElement('div');
    item.className = `pointer-events-auto flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm shadow-lg ring-1 ring-black/5 ${tones[tone] ?? tones.info}`;
    item.setAttribute('role', 'status');
    item.innerHTML = `<span class="mt-0.5 ${iconColors[tone] ?? iconColors.info}">${icon(iconName, 16)}</span>
        <p class="min-w-0 flex-1 leading-snug">${esc(message)}</p>
        <button type="button" class="-mr-1 -mt-1 rounded p-1 text-ink-400 hover:text-ink-700" aria-label="Dismiss notification">${icon('x', 13)}</button>`;

    item.querySelector('button')?.addEventListener('click', () => item.remove());
    root.appendChild(item);

    while (root.children.length > 4) {
        root.firstElementChild?.remove();
    }

    window.setTimeout(() => item.remove(), durationMs);
}

export function errorMessagesFrom(error, fallback = 'Something went wrong. Please try again.') {
    const messages = [];
    const bag = error?.errors ?? error?.payload?.errors;
    if (bag && typeof bag === 'object') {
        for (const value of Object.values(bag)) {
            if (Array.isArray(value)) {
                for (const entry of value) {
                    if (entry) messages.push(String(entry));
                }
            } else if (value) {
                messages.push(String(value));
            }
        }
    }
    if (messages.length === 0 && error?.message) {
        messages.push(String(error.message));
    }
    if (messages.length === 0) {
        messages.push(fallback);
    }
    return [...new Set(messages)];
}

export function errorBoxHtml(messages) {
    const list = (messages ?? []).filter(Boolean);
    if (list.length === 0) return '';
    return `<div class="rounded-xl border border-danger-600/25 bg-danger-50 px-4 py-3 text-xs text-danger-600" role="alert">
        <p class="font-semibold">Could not complete this action</p>
        <ul class="mt-1.5 list-disc space-y-1 pl-4 leading-relaxed">${list.map((message) => `<li>${esc(message)}</li>`).join('')}</ul>
    </div>`;
}

let dashboardUpdatePromise = null;

/**
 * Adds this device's open conflicts that are not already rendered in the
 * server-rendered list, without removing server items. Safe to call repeatedly.
 */
export async function updateDashboardConflictSection() {
    if (dashboardUpdatePromise) return dashboardUpdatePromise;

    dashboardUpdatePromise = (async () => {
        const section = document.querySelector('[data-offline-sync-conflicts-section]');
        if (!section || !document.contains(section)) return;

        const conflicts = (await allConflicts().catch(() => [])).filter((c) => c.status !== 'resolved');
        const listHost = section.querySelector('[data-offline-conflicts]');
        const serverIds = new Set();

        if (listHost) {
            listHost.querySelectorAll('a[href]').forEach((anchor) => {
                if (anchor.closest('[data-offline-local-conflicts]')) return;
                try {
                    const url = new URL(anchor.href, window.location.origin);
                    const id = url.searchParams.get('conflict');
                    if (id) serverIds.add(id);
                } catch {
                    // Ignore malformed href.
                }
            });
        }

        const localOnly = conflicts.filter((conflict) => conflict.public_id && !serverIds.has(conflict.public_id));

        section.querySelectorAll('[data-offline-local-conflicts], [data-offline-local-note]').forEach((el) => el.remove());

        if (localOnly.length > 0 && listHost) {
            const items = localOnly.map((conflict) => {
                const appNumber = conflict.server_payload?.application_number
                    ?? conflict.local_payload?.payload?.application_number
                    ?? conflict.application_public_id
                    ?? 'Application';
                return `<li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                    <div class="min-w-0">
                        <p class="font-semibold text-penro-900">${esc(appNumber)}</p>
                        <p class="mt-0.5 text-xs text-ink-500">This device &middot; Base v${Number(conflict.base_version) || 0} vs server v${Number(conflict.server_version) || 0} &middot; ${esc(fmtDateTime(conflict.created_at))}</p>
                    </div>
                    <button type="button" data-review-conflict="${esc(conflict.public_id)}" data-offline-open-conflicts class="inline-flex items-center gap-1 rounded-lg bg-penro-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-penro-800">Compare &amp; resolve</button>
                </li>`;
            }).join('');

            listHost.insertAdjacentHTML('beforeend', `<div data-offline-local-conflicts>
                <ul class="mt-4 divide-y divide-line-200 rounded-xl border border-warning-600/25 bg-white">${items}</ul>
                <p data-offline-local-note class="mt-2 text-xs text-ink-500">Listed from this device's offline conflict cache. Conflicts are resolved by the device that created them.</p>
            </div>`);
        }

        const countEl = section.querySelector('[data-offline-conflict-count]');
        if (countEl) {
            if (countEl.dataset.serverCount === undefined) {
                const parsed = Number.parseInt(String(countEl.textContent).replace(/[^0-9]/g, ''), 10);
                countEl.dataset.serverCount = String(Number.isFinite(parsed) ? parsed : 0);
            }
            const serverCount = Number.parseInt(countEl.dataset.serverCount, 10) || 0;
            const shown = Math.max(serverCount, conflicts.length);
            countEl.textContent = shown.toLocaleString();
        }
    })().finally(() => {
        dashboardUpdatePromise = null;
    });

    return dashboardUpdatePromise;
}
