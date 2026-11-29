/* El build reemplaza estas constantes con la versión y los archivos estáticos publicados. */
const CACHE_NAME = '__PWA_CACHE_NAME__';
const STATIC_FILES = __PWA_STATIC_FILES__;
const STATIC_PATHS = new Set(STATIC_FILES);

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_FILES)));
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
