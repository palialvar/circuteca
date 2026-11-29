import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

// Comprobación local sobre npm run preview. Usa un perfil temporal, sin cuentas ni cookies reales.
const origin = process.env.PWA_PREVIEW_URL ?? 'http://127.0.0.1:4173';
const browser = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const profile = await mkdtemp(path.join(tmpdir(), 'circuteca-pwa-review-'));
const processHandle = spawn(browser, ['--headless', '--disable-gpu', '--disable-extensions', '--no-first-run',
    '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'],
{ windowsHide: true, stdio: 'ignore' });
let socket;
let workerSocket;
let port;
try {
    for (let attempt = 0; attempt < 100; attempt++) {
        try { port = (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]; break; }
        catch { await new Promise((resolve) => setTimeout(resolve, 100)); }
    }
    assert.ok(port, 'Chrome no inició el puerto de inspección.');
    const target = await (await fetch('http://127.0.0.1:' + port + '/json/new?about:blank', { method: 'PUT' })).json();
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let id = 0;
    const pending = new Map();
    socket.onmessage = ({ data }) => {
        const message = JSON.parse(data);
        const request = pending.get(message.id);
        if (request) {
            pending.delete(message.id);
            clearTimeout(request.timer);
            if (message.error) request.reject(new Error(JSON.stringify(message.error)));
            else request.resolve(message.result);
        }
    };
    function command(method, params = {}) {
        return new Promise((resolve, reject) => {
            const requestId = ++id;
            const timer = setTimeout(() => { pending.delete(requestId); reject(new Error('Tiempo agotado: ' + method)); }, 15000);
            pending.set(requestId, { resolve, reject, timer });
            socket.send(JSON.stringify({ id: requestId, method, params }));
        });
    }
    async function evaluate(expression) {
        const result = await command('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    }
    await command('Page.enable');
    await command('Network.enable');
    await command('Page.navigate', { url: origin });
    for (let attempt = 0; attempt < 60; attempt++) {
        if (await evaluate("document.readyState === 'complete' && !!document.querySelector('h1')")) break;
        await new Promise((resolve) => setTimeout(resolve, 200));
    }
    const workerUrl = await evaluate('navigator.serviceWorker.ready.then(registration => registration.active.scriptURL)');
    assert.equal(workerUrl, origin + '/service-worker.js');
    const manifest = await command('Page.getAppManifest');
    assert.deepEqual(manifest.errors, []);
    assert.equal(JSON.parse(manifest.data).display, 'standalone');
    const installability = await command('Page.getInstallabilityErrors');
    assert.deepEqual(installability.installabilityErrors, []);
    const cachedUrls = await evaluate(`(async () => {
        const result = [];
        for (const name of await caches.keys()) {
            const cache = await caches.open(name);
            result.push(...(await cache.keys()).map(request => request.url));
        }
        return result;
    })()`);
    assert.ok(cachedUrls.some((url) => url.endsWith('/offline.html')));
    assert.ok(cachedUrls.every((url) => !new URL(url).pathname.startsWith('/api')));
    assert.ok(cachedUrls.every((url) => !new URL(url).pathname.includes('restablecer-contrasena')));
    console.log('Chrome: manifiesto válido, instalación habilitada y service worker activo.');
    console.log('Caché comprobada: solo recursos públicos, sin datos de cuentas ni API.');
    // Chrome aplica la emulación por destino: el worker tiene su propia conexión de inspección.
    const targets = await (await fetch('http://127.0.0.1:' + port + '/json/list')).json();
    const workerTarget = targets.find((entry) => entry.type === 'service_worker' && entry.url === workerUrl);
    assert.ok(workerTarget, 'No se encontró el destino del service worker.');
    workerSocket = new WebSocket(workerTarget.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { workerSocket.onopen = resolve; workerSocket.onerror = reject; });
    let workerId = 0;
    async function workerCommand(method, params = {}) {
        return new Promise((resolve, reject) => {
            const requestId = ++workerId;
            const timer = setTimeout(() => reject(new Error('Tiempo agotado en worker: ' + method)), 10000);
            workerSocket.onmessage = ({ data }) => {
                const message = JSON.parse(data);
                if (message.id !== requestId) return;
                clearTimeout(timer);
                if (message.error) reject(new Error(JSON.stringify(message.error)));
                else resolve(message.result);
            };
            workerSocket.send(JSON.stringify({ id: requestId, method, params }));
        });
    }
    await workerCommand('Network.enable');
    await workerCommand('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: 0, uploadThroughput: 0 });
    await command('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: 0, uploadThroughput: 0 });
    await command('Page.navigate', { url: origin + '/biblioteca' });
    for (let attempt = 0; attempt < 50; attempt++) {
        if (await evaluate("document.body?.textContent.includes('Estás sin conexión')")) break;
        await new Promise((resolve) => setTimeout(resolve, 200));
    }
    assert.ok(await evaluate("document.body?.textContent.includes('Estás sin conexión')"));
    console.log('Sin conexión: se muestra el aviso previsto.');
} finally {
    workerSocket?.close();
    socket?.close();
    processHandle.kill();
    await new Promise((resolve) => setTimeout(resolve, 500));
    if (path.dirname(profile) === path.resolve(tmpdir()) && path.basename(profile).startsWith('circuteca-pwa-review-')) {
        await rm(profile, { recursive: true, force: true, maxRetries: 6, retryDelay: 300 });
    }
}
