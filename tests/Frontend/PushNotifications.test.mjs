import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const source = (await readFile(new URL('../../resources/js/pwa/service-worker.js', import.meta.url), 'utf8'))
    .replace('__PWA_CACHE_NAME__', 'test-cache').replace('__PWA_STATIC_FILES__', '[]');

function worker(storage = new Map()) {
    const listeners = new Map(), shown = [], opened = [], navigated = [], closed = [];
    const database = {
        close() {},
        transaction() {
            const transaction = {};
            transaction.objectStore = () => ({
                get(key) {
                    const request = { result: storage.get(key) };
                    queueMicrotask(() => transaction.oncomplete());
                    return request;
                },
                put(value, key) {
                    storage.set(key, value);
                    queueMicrotask(() => transaction.oncomplete());
                    return {};
                },
            });
            return transaction;
        },
    };
    const client = { url: 'https://circuteca.test/biblioteca',
        async navigate(url) { navigated.push(url); return this; }, async focus() {} };
    vm.runInNewContext(source, {
        URL, self: {
            location: { origin: 'https://circuteca.test' },
            indexedDB: { open() { const request = { result: database }; queueMicrotask(() => request.onsuccess()); return request; } },
            addEventListener(type, callback) { listeners.set(type, callback); },
            registration: {
                async showNotification(title, options) { shown.push({ title, ...options }); },
                async getNotifications() { return [{ close() { closed.push(true); } }]; },
            },
            clients: {
                async matchAll() { return [client]; },
                async openWindow(url) { opened.push(url); },
            },
        },
    });
    async function dispatch(type, event) {
        let pending;
        listeners.get(type)({ ...event, waitUntil(promise) { pending = promise; } });
        await pending;
    }
    return {
        storage, shown, opened, navigated, closed,
        async account(userId) {
            let acknowledged = false;
            await dispatch('message', { data: { type: 'PUSH_ACCOUNT', userId }, ports: [{ postMessage(result) { acknowledged = result.ok; } }] });
            assert.equal(acknowledged, true);
        },
        push(payload) { return dispatch('push', { data: { json() { return payload; } } }); },
        click(data) { return dispatch('notificationclick', { notification: { data, close() {} } }); },
    };
}

test('push shows a notification only for the account bound to this device, including after a worker restart', async () => {
    const first = worker();
    await first.account(7);
    const restarted = worker(first.storage);
    await restarted.push({ user_id: 7, body: 'Ana te envió un mensaje.', url: '/mensajes?user=2', tag: 'message-12' });
    assert.equal(restarted.shown.length, 1);
    assert.equal(restarted.shown[0].data.url, 'https://circuteca.test/mensajes?user=2');
    assert.equal(restarted.shown[0].icon, '/icons/icon-192.png');
    assert.equal(restarted.shown[0].badge, '/icono-notif.png');
    await restarted.push({ user_id: 8, body: 'Otra cuenta', url: '/circulo' });
    assert.equal(restarted.shown.length, 1);
    assert.deepEqual([...first.storage.keys()], ['account']);
});

test('logout and account changes close notifications and reject late notifications for the previous user', async () => {
    const instance = worker();
    await instance.account(7);
    await instance.account(null);
    await instance.push({ user_id: 7, body: 'Mensaje anterior', url: '/mensajes?user=2' });
    assert.equal(instance.shown.length, 0);
    await instance.account(8);
    await instance.push({ user_id: 7, body: 'Otra cuenta', url: '/circulo' });
    assert.equal(instance.shown.length, 0);
    await instance.push({ user_id: 8, body: 'Solicitud', url: '/circulo' });
    assert.equal(instance.shown.length, 1);
    assert.ok(instance.closed.length >= 2);
    await instance.click({ userId: 7, url: '/mensajes?user=2' });
    assert.equal(instance.navigated.length, 0);
});

test('click opens the correct destination in the existing app and never follows external URLs', async () => {
    const instance = worker();
    await instance.account(7);
    await instance.click({ userId: 7, url: 'https://circuteca.test/circulo' });
    assert.deepEqual(instance.navigated, ['https://circuteca.test/circulo']);
    await instance.click({ userId: 7, url: 'https://elsewhere.test/mensajes?user=2' });
    assert.equal(instance.navigated.length, 1);
    await instance.push({ user_id: 7, body: 'Solicitud', url: '//elsewhere.test/' });
    assert.equal(instance.shown[0].data.url, 'https://circuteca.test/');
    await instance.push(null);
    await instance.push({ user_id: '7' });
    assert.equal(instance.shown.length, 1);
});
