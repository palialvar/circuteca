/* El build reemplaza estas constantes con la versión y los archivos estáticos publicados. */
const CACHE_NAME = '__PWA_CACHE_NAME__';
const STATIC_FILES = __PWA_STATIC_FILES__;
const STATIC_PATHS = new Set(STATIC_FILES);

// El vínculo de cuenta persiste entre reinicios del worker, sin guardar mensajes ni sesiones.
async function pushAccount(value, write = false) {
    const database = await new Promise((resolve, reject) => {
        const request = self.indexedDB.open('circuteca-push', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('settings');
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
    try {
        return await new Promise((resolve, reject) => {
            const transaction = database.transaction('settings', write ? 'readwrite' : 'readonly');
            const store = transaction.objectStore('settings');
            const request = write ? store.put(value, 'account') : store.get('account');
            transaction.oncomplete = () => resolve(write ? value : request.result ?? null);
            transaction.onerror = () => reject(transaction.error);
            transaction.onabort = () => reject(transaction.error);
        });
    } finally { database.close(); }
}

self.addEventListener('message', event => {
    if (event.data?.type !== 'PUSH_ACCOUNT') return;
    const userId = Number.isSafeInteger(event.data.userId) && event.data.userId > 0 ? event.data.userId : null;
    event.waitUntil((async () => {
        const previous = await pushAccount();
        await pushAccount(userId, true);
        if (previous !== userId) {
            for (const notification of await self.registration.getNotifications()) notification.close();
        }
        event.ports?.[0]?.postMessage({ ok: true });
    })().catch(() => event.ports?.[0]?.postMessage({ ok: false })));
});

function pushDestination(path) {
    return typeof path === 'string' && (/^\/mensajes\?user=[1-9]\d*$/.test(path) || path === '/circulo')
        ? new URL(path, self.location.origin).href : new URL('/', self.location.origin).href;
}

self.addEventListener('push', event => {
    event.waitUntil((async () => {
        let payload;
        try { payload = event.data?.json(); } catch { return; }
        if (!payload || !Number.isSafeInteger(payload.user_id) || await pushAccount() !== payload.user_id) return;
        await self.registration.showNotification('Circuteca', {
            body: typeof payload.body === 'string' ? payload.body : 'Tenés novedades en Circuteca.',
            icon: '/icons/icon-192.png', badge: '/icono-notif.png',
            tag: typeof payload.tag === 'string' ? payload.tag : 'circuteca',
            data: { url: pushDestination(payload.url), userId: payload.user_id },
        });
    })());
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil((async () => {
        if (await pushAccount() !== event.notification.data?.userId) return;
        const url = new URL(event.notification.data.url, self.location.origin);
        if (url.origin !== self.location.origin) return;
        const destination = pushDestination(url.pathname + url.search);
        for (const client of await self.clients.matchAll({ type: 'window', includeUncontrolled: true })) {
            if (new URL(client.url).origin !== self.location.origin) continue;
            const navigated = await client.navigate(destination);
            if (navigated) { await navigated.focus(); return; }
        }
        await self.clients.openWindow(destination);
    })());
});

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        await (await caches.open(CACHE_NAME)).addAll(STATIC_FILES);
        // Activa también las correcciones de notificaciones si quedaron pestañas abiertas.
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        for (const name of await caches.keys()) {
            if (name.startsWith('circuteca-static-') && name !== CACHE_NAME) {
                await caches.delete(name);
            }
        }
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    // Los formularios, la API, las fotos privadas y los servicios externos siempre usan la red.
    if (request.method !== 'GET' || url.origin !== self.location.origin
        || url.pathname === '/api' || url.pathname.startsWith('/api/')) return;

    if (request.mode === 'navigate') {
        // No se guarda HTML de páginas autenticadas, enlaces de recupero ni datos de las cuentas.
        event.respondWith(fetch(request).catch(async () => {
            const cache = await caches.open(CACHE_NAME);
            return await cache.match('/offline.html')
                ?? Response.error();
        }));
        return;
    }

    if (STATIC_PATHS.has(url.pathname) && !url.search) {
        event.respondWith((async () => {
            const cache = await caches.open(CACHE_NAME);
            return await cache.match(url.pathname) ?? fetch(request);
        })());
    }
});
