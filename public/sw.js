/**
 * PENRO Foreshore service worker.
 *
 * Caches:
 * - `penro-shell-<sha256>`: precached offline shell (`/offline.html`, manifest),
 *   compiled Vite CSS/JS, self-hosted fonts, and icons. Versioned by the Vite
 *   manifest digest; old shell caches are removed on activate.
 * - `penro-pages`: runtime network-first HTML page cache (never `/login`,
 *   redirects, errors, `/api/`, or `/livewire/`). Purged on sign-out/revocation.
 * - `penro-meta`: tiny persistent record of the active shell cache name so a
 *   restarted service worker never deletes or misidentifies its shell cache.
 *
 * The new service worker never calls `skipWaiting()` on its own; it only
 * activates immediately when the page sends `{ type: 'SKIP_WAITING' }` after
 * explicit user confirmation.
 */
const SHELL_PREFIX = 'penro-shell-';
const PAGE_CACHE = 'penro-pages';
const META_CACHE = 'penro-meta';
const META_KEY = '/__penro-sw-meta/shell-cache';
const META_PENDING_KEY = '/__penro-sw-meta/pending-shell-cache';
const NAVIGATION_TIMEOUT_MS = 4500;

// Survives within the worker instance from install through activate.
let installingShellCacheName = null;

const SHELL_ROUTES = ['/offline.html', '/manifest.webmanifest'];
const STATIC_ASSETS = [
    '/favicon.svg',
    '/favicon.ico',
    '/apple-touch-icon.png',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/icon-maskable-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(installShell());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const pending = await metaStore().get(META_PENDING_KEY);
        let pendingName = null;
        if (pending) {
            try {
                pendingName = (await pending.json())?.shellCacheName ?? null;
            } catch {
                pendingName = null;
            }
        }

        const activeShell = installingShellCacheName
            ?? (typeof pendingName === 'string' && pendingName.startsWith(SHELL_PREFIX) ? pendingName : null)
            ?? (await getActiveShellCacheName());

        await metaStore().put(META_KEY, new Response(JSON.stringify({ shellCacheName: activeShell }), {
            headers: { 'Content-Type': 'application/json' },
        }));

        const names = await caches.keys();

        await Promise.all(
            names
                .filter((name) => name.startsWith(SHELL_PREFIX) && name !== activeShell)
                .map((name) => caches.delete(name)),
        );

        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    const type = event.data?.type;

    if (type === 'SKIP_WAITING') {
        event.waitUntil(self.skipWaiting());
        return;
    }

    if (type === 'CLEAR_PAGE_CACHES') {
        event.waitUntil((async () => {
            const names = await caches.keys();
            await Promise.all(
                names.filter((name) => name.startsWith('penro-pages')).map((name) => caches.delete(name)),
            );
        })());
    }
});

self.addEventListener('sync', (event) => {
    if (event.tag === 'penro-sync-outbox') {
        event.waitUntil(notifyClients({ type: 'RUN_SYNC' }));
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/livewire/')) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(networkFirstNavigation(request, url));
        return;
    }

    if (isCacheableStaticAsset(url.pathname)) {
        event.respondWith(cacheFirstStatic(request, url.pathname));
    }
});

async function installShell() {
    const manifestResponse = await fetch('/build/manifest.json', { cache: 'no-store', credentials: 'same-origin' });
    if (!manifestResponse.ok) {
        throw new Error('Unable to read the Vite build manifest during service worker install.');
    }

    const manifestText = await manifestResponse.text();
    const manifest = JSON.parse(manifestText);
    const version = await digest(manifestText);
    const shellCacheName = `${SHELL_PREFIX}${version}`;
    const shellCache = await caches.open(shellCacheName);

    const buildUrls = new Set();
    for (const entry of Object.values(manifest)) {
        if (!entry || typeof entry !== 'object') {
            continue;
        }
        if (typeof entry.file === 'string') {
            buildUrls.add(entry.file);
        }
        for (const css of entry.css ?? []) {
            if (typeof css === 'string') {
                buildUrls.add(css);
            }
        }
        for (const asset of entry.assets ?? []) {
            if (typeof asset === 'string') {
                buildUrls.add(asset);
            }
        }
    }

    // Discover bundled font files referenced from compiled CSS.
    const cssFiles = [...buildUrls].filter((file) => file.endsWith('.css'));
    const extraAssets = new Set();
    await Promise.allSettled(cssFiles.map(async (cssFile) => {
        const cssUrl = new URL(`/${cssFile.replace(/^\//, '')}`, self.location.origin).pathname;
        const response = await fetch(cssUrl, { cache: 'no-store', credentials: 'same-origin' });
        if (!response.ok) {
            return;
        }
        const cssText = await response.text();
        for (const match of cssText.matchAll(/url\(\s*(['"]?)([^)'"]+)\1\s*\)/g)) {
            const raw = match[2].trim();
            if (!raw || raw.startsWith('data:') || raw.startsWith('blob:') || raw.startsWith('#')) {
                continue;
            }
            const resolved = new URL(raw, self.location.origin + cssUrl);
            if (resolved.origin === self.location.origin) {
                extraAssets.add(resolved.pathname);
            }
        }
    }));

    const precacheUrls = new Set([
        ...SHELL_ROUTES,
        ...STATIC_ASSETS,
        ...[...buildUrls].map((file) => new URL(`/${file.replace(/^\//, '')}`, self.location.origin).pathname),
        ...extraAssets,
    ]);

    await Promise.allSettled([...precacheUrls].map(async (url) => {
        const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
        if (response.ok && response.type === 'basic') {
            await shellCache.put(url, response.clone());
        }
    }));

    installingShellCacheName = shellCacheName;

    // Keep the currently active worker's META_KEY untouched until this worker activates.
    await metaStore().put(META_PENDING_KEY, new Response(JSON.stringify({ shellCacheName, version }), {
        headers: { 'Content-Type': 'application/json' },
    }));

    // Seed the register page so first-time offline visits work even before a manual visit.
    try {
        const pageResponse = await fetchWithTimeout('/applications', { cache: 'no-store', credentials: 'same-origin' }, 8000);
        if (isCacheablePageResponse(pageResponse)) {
            const pages = await caches.open(PAGE_CACHE);
            await pages.put('/applications', pageResponse.clone());
        }
    } catch {
        // Runtime navigations will cache /applications on first online visit.
    }
}

async function networkFirstNavigation(request, url) {
    try {
        const response = await fetchWithTimeout(request, {}, NAVIGATION_TIMEOUT_MS);
        if (isCacheablePageResponse(response, url)) {
            const pages = await caches.open(PAGE_CACHE);
            await pages.put(pageCacheKey(url), response.clone());
        }

        if (response.status >= 500) {
            const fallback = await matchOfflinePage(url);
            if (fallback) {
                return fallback;
            }
        }

        return response;
    } catch {
        const cached = await matchOfflinePage(url);
        if (cached) {
            return cached;
        }

        const shell = await getShellCache();
        const offlinePage = await shell.match('/offline.html');
        if (offlinePage) {
            return offlinePage;
        }
    }

    return new Response('You are offline. Reconnect to load this page or open /applications.', {
        status: 503,
        statusText: 'Service Unavailable',
        headers: { 'Content-Type': 'text/plain; charset=utf-8' },
    });
}

async function matchOfflinePage(url) {
    const pages = await caches.open(PAGE_CACHE);
    const exact = await pages.match(pageCacheKey(url));
    if (exact) {
        return exact;
    }

    if (isApplicationPath(url.pathname)) {
        const pathOnly = await pages.match(url.pathname);
        if (pathOnly) {
            return pathOnly;
        }
        return pages.match('/applications');
    }

    return null;
}

function isApplicationPath(pathname) {
    return pathname === '/applications' || pathname.startsWith('/applications/');
}

function pageCacheKey(url) {
    return `${url.pathname}${url.search}`;
}

function isCacheablePageResponse(response, url = null) {
    if (!response || !response.ok || response.redirected || response.type !== 'basic') {
        return false;
    }

    const contentType = response.headers.get('Content-Type') ?? '';
    if (!contentType.toLowerCase().includes('text/html')) {
        return false;
    }

    if (url && (url.pathname === '/login' || url.pathname.startsWith('/logout'))) {
        return false;
    }

    return true;
}

async function cacheFirstStatic(request, pathname) {
    const cache = await getShellCache();
    const cached = await cache.match(pathname);
    if (cached) {
        return cached;
    }

    // Assets from the previous shell remain reachable while a new worker is waiting.
    const fromOtherShell = await caches.match(pathname);
    if (fromOtherShell) {
        return fromOtherShell;
    }

    const response = await fetch(request);
    if (response.ok && response.type === 'basic' && pathname !== '/build/manifest.json') {
        await cache.put(pathname, response.clone());
    }

    return response;
}

function isCacheableStaticAsset(pathname) {
    if (pathname === '/build/manifest.json' || pathname === '/sw.js') {
        return false;
    }

    return pathname.startsWith('/build/')
        || pathname.startsWith('/icons/')
        || pathname.startsWith('/fonts/')
        || /\.(?:css|js|mjs|woff2?|ttf|otf|png|svg|ico|webmanifest)$/i.test(pathname);
}

async function getShellCache() {
    return caches.open(await getActiveShellCacheName());
}

async function getActiveShellCacheName() {
    const meta = await metaStore().get(META_KEY);
    if (meta) {
        try {
            const data = await meta.json();
            if (typeof data?.shellCacheName === 'string' && data.shellCacheName.startsWith(SHELL_PREFIX)) {
                return data.shellCacheName;
            }
        } catch {
            // Fall through to cache-name discovery.
        }
    }

    const names = (await caches.keys())
        .filter((name) => name.startsWith(SHELL_PREFIX))
        .sort()
        .reverse();

    if (names.length > 0) {
        return names[0];
    }

    // No completed install yet (e.g. offline first load before install finished).
    const fallbackName = `${SHELL_PREFIX}fallback`;
    const fallback = await caches.open(fallbackName);
    const offlinePage = await fallback.match('/offline.html');
    if (!offlinePage) {
        try {
            const response = await fetch('/offline.html', { cache: 'no-store' });
            if (response.ok) {
                await fallback.put('/offline.html', response.clone());
            }
        } catch {
            // Truly offline with no shell cached; networkFirstNavigation handles 503.
        }
    }

    return fallbackName;
}

function metaStore() {
    return caches.open(META_CACHE);
}

async function fetchWithTimeout(resource, init = {}, timeoutMs = NAVIGATION_TIMEOUT_MS) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    try {
        return await fetch(resource, { ...init, signal: controller.signal });
    } finally {
        clearTimeout(timer);
    }
}

async function notifyClients(message) {
    const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const client of clients) {
        client.postMessage(message);
    }
}

async function digest(text) {
    const bytes = new TextEncoder().encode(text);
    const hash = await crypto.subtle.digest('SHA-256', bytes);
    return Array.from(new Uint8Array(hash))
        .slice(0, 8)
        .map((byte) => byte.toString(16).padStart(2, '0'))
        .join('');
}
