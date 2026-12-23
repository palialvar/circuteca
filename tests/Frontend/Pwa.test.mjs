import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import { pwaPlugin } from '../../scripts/pwaPlugin.js';

const publicRoot = new URL('../../frontend/public/', import.meta.url);
const workerTemplate = await readFile(new URL('../../resources/js/pwa/service-worker.js', import.meta.url), 'utf8');

function worker({ offline = false, installationFails = false } = {}) {
    const listeners = new Map();
    const stores = new Map();
    const precached = [];
    const calls = [];
    const installation = [];
    const name = 'circuteca-static-current';
    const files = ['/offline.html', '/icons/icon-192.png', '/assets/app.js'];
    const cache = {
        async addAll(paths) {
            if (installationFails) throw new Error('Asset unavailable');
            precached.push(...paths);
            installation.push('cached');
        },
        async match(path) { return stores.get(name)?.get(path); },
    };
    stores.set(name, new Map([
        ['/offline.html', new Response('Estás sin conexión', { headers: { 'Content-Type': 'text/html' } })],
        ['/assets/app.js', new Response('static-code')],
    ]));
    const context = {
        URL, Response,
        self: {
            location: { origin: 'https://circuteca.test' },
            async skipWaiting() { installation.push('activated'); },
            clients: { async claim() {} },
            addEventListener(type, callback) { listeners.set(type, callback); },
        },
        caches: {
            async open(key) { assert.equal(key, name); return cache; },
            async keys() { return [...stores.keys()]; },
            async delete(key) { return stores.delete(key); },
        },
        async fetch(request) {
            calls.push(request.url);
            if (offline) throw new TypeError('Sin conexión');
            return new Response('network-response', { status: 200 });
        },
    };
    vm.runInNewContext(workerTemplate.replace('__PWA_CACHE_NAME__', name)
        .replace('__PWA_STATIC_FILES__', JSON.stringify(files)), context);
    return {
        stores, calls, precached, listeners, installation,
        request(path, options = {}) {
            let response;
            listeners.get('fetch')({
                request: { url: new URL(path, 'https://circuteca.test').href, method: 'GET', mode: 'cors', ...options },
                respondWith(value) { response = value; },
            });
            return response;
        },
    };
}

test('manifest provides standalone installation and correctly sized PNG icons', async () => {
    const manifest = JSON.parse(await readFile(new URL('manifest.webmanifest', publicRoot), 'utf8'));
    assert.equal(manifest.display, 'standalone');
    assert.equal(manifest.id, '/');
    assert.equal(manifest.start_url, '/');
    assert.equal(manifest.scope, '/');
    assert.equal(manifest.theme_color, '#4A5E2D');
    for (const icon of manifest.icons) {
        const bytes = await readFile(new URL(icon.src.slice(1), publicRoot));
        assert.equal(bytes.subarray(1, 4).toString(), 'PNG');
        assert.equal(bytes.readUInt32BE(16) + 'x' + bytes.readUInt32BE(20), icon.sizes);
    }
    assert.ok(manifest.icons.some((icon) => icon.purpose === 'maskable'));
    const apple = await readFile(new URL('icons/apple-touch-icon.png', publicRoot));
    assert.equal(apple.readUInt32BE(16), 180);
    assert.equal(apple.readUInt32BE(20), 180);
});

test('build creates a versioned worker with static assets only', async () => {
    async function build(bundle) {
        let emitted;
        await pwaPlugin().generateBundle.call({ emitFile(file) { emitted = file; } }, {}, bundle);
        return emitted;
    }
    const first = await build({ 'assets/index-one.js': {}, 'index.html': {} });
    const second = await build({ 'assets/index-two.js': {}, 'index.html': {} });
    assert.equal(first.fileName, 'service-worker.js');
    assert.notEqual(first.source, second.source);
    assert.ok(!first.source.includes('__PWA_'));
    const manifestLine = first.source.split('\n').find((line) => line.startsWith('const STATIC_FILES'));
    assert.ok(manifestLine.includes('/assets/index-one.js'));
    assert.ok(!manifestLine.includes('index.html'));
    assert.ok(!manifestLine.includes('/api/'));
});

test('worker never intercepts API calls, mutations, external covers or private photos', () => {
    const instance = worker();
    for (const [path, options] of [
        ['/api/me', {}], ['/api/library', {}], ['/api', {}],
        ['/api/profile/photo', {}], ['/api/profile', { method: 'POST' }],
        ['/biblioteca', { method: 'POST' }], ['https://books.google.com/cover.png', {}],
        ['/storage/private-photo.png', {}],
    ]) {
        assert.equal(instance.request(path, options), undefined);
    }
    assert.equal(instance.calls.length, 0);
});

test('offline navigation shows the public fallback without caching account pages', async () => {
    const instance = worker({ offline: true });
    const result = await instance.request('/biblioteca', { mode: 'navigate' });
    assert.equal(await result.text(), 'Estás sin conexión');
    assert.deepEqual(instance.calls, ['https://circuteca.test/biblioteca']);
    assert.ok(!instance.stores.get('circuteca-static-current').has('/biblioteca'));
});

test('online navigation always uses the network and preserves authentication checks', async () => {
    const instance = worker();
    const result = await instance.request('/perfil', { mode: 'navigate' });
    assert.equal(await result.text(), 'network-response');
    assert.ok(!instance.stores.get('circuteca-static-current').has('/perfil'));
});

test('static resources use their versioned cache while installation precaches only listed files', async () => {
    const instance = worker({ offline: true });
    let installation;
    instance.listeners.get('install')({ waitUntil(value) { installation = value; } });
    await installation;
    assert.deepEqual(Array.from(instance.precached), ['/offline.html', '/icons/icon-192.png', '/assets/app.js']);
    assert.deepEqual(instance.installation, ['cached', 'activated']);
    assert.equal(await (await instance.request('/assets/app.js')).text(), 'static-code');
    assert.equal(instance.calls.length, 0);
});

test('an incomplete installation keeps the existing worker active', async () => {
    const instance = worker({ installationFails: true });
    let installation;
    instance.listeners.get('install')({ waitUntil(value) { installation = value; } });
    await assert.rejects(installation, /Asset unavailable/);
    assert.deepEqual(instance.installation, []);
});

test('activation clears only outdated Circuteca static caches', async () => {
    const instance = worker();
    instance.stores.set('circuteca-static-old', new Map());
    instance.stores.set('unrelated-cache', new Map());
    let activation;
    instance.listeners.get('activate')({ waitUntil(value) { activation = value; } });
    await activation;
    assert.ok(instance.stores.has('circuteca-static-current'));
    assert.ok(instance.stores.has('unrelated-cache'));
    assert.ok(!instance.stores.has('circuteca-static-old'));
});
