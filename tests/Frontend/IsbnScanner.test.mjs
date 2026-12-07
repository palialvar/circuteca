import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { validatedScannedIsbn } from '../../resources/js/services/isbnScanner.js';
import { compileComponent } from './helpers/compileComponent.mjs';

const source = await readFile(new URL('../../resources/js/components/IsbnScannerDialog.vue', import.meta.url), 'utf8');
const scannerService = 'data:text/javascript;base64,' + Buffer.from(`
    export const createIsbnReader = () => globalThis.__isbnReader();
    export const validatedScannedIsbn = ${validatedScannedIsbn.toString()};
`).toString('base64');
const code = compileComponent(source, 'isbn-scanner-test')
    .replaceAll("'../services/isbnScanner'", JSON.stringify(scannerService))
    .replaceAll("'vue'", JSON.stringify(import.meta.resolve('vue')))
    .replaceAll('from "vue"', 'from ' + JSON.stringify(import.meta.resolve('vue')));
const Scanner = (await import('data:text/javascript;base64,' + Buffer.from(code).toString('base64'))).default;

function scanner(t, getUserMedia) {
    const previous = { window: globalThis.window, navigator: Object.getOwnPropertyDescriptor(globalThis, 'navigator'), reader: globalThis.__isbnReader };
    globalThis.window = { isSecureContext: true };
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: { mediaDevices: { getUserMedia } } });
    const events = [];
    const vm = { ...Scanner.data(), $refs: { video: { srcObject: null }, dialog: { open: true, close() { this.open = false; } } }, $emit: (...args) => events.push(args) };
    for (const [name, method] of Object.entries(Scanner.methods)) vm[name] = method.bind(vm);
    t.after(() => {
        vm.stopCamera();
        globalThis.window = previous.window;
        if (previous.navigator) Object.defineProperty(globalThis, 'navigator', previous.navigator);
        else delete globalThis.navigator;
        globalThis.__isbnReader = previous.reader;
    });
    return { vm, events };
}

test('accepts book ISBN barcodes and rejects product codes and invalid checksums', () => {
    assert.equal(validatedScannedIsbn('9789509681071'), '9789509681071');
    assert.equal(validatedScannedIsbn('978-950-9681-07-1'), '9789509681071');
    assert.equal(validatedScannedIsbn('9791090636071'), '9791090636071');
    for (const value of ['4006381333931', '9789509681072', '9509681075', '', null]) {
        assert.equal(validatedScannedIsbn(value), null);
    }
});

test('a valid ISBN closes the camera and emits only one search result', async t => {
    let stops = 0;
    let callback;
    const { vm, events } = scanner(t, async () => ({ getTracks: () => [{ stop: () => stops++ }] }));
    globalThis.__isbnReader = async () => ({ decodeFromStream: async (stream, video, handler) => {
        callback = handler;
        return { stop() {} };
    } });
    await vm.startCamera();
    callback({ getText: () => '9789509681072' });
    assert.equal(events.length, 0);
    callback({ getText: () => '9789509681071' });
    callback({ getText: () => '9789509681071' });
    assert.deepEqual(events, [['detected', '9789509681071']]);
    assert.equal(stops, 1);
    assert.equal(vm.$refs.dialog.open, false);
    assert.equal(vm.scanning, false);
});

test('closing while camera permission is pending stops a late media stream', async t => {
    let resolveStream;
    let stops = 0;
    let requested;
    const permissionRequested = new Promise(resolve => { requested = resolve; });
    const { vm } = scanner(t, () => { requested(); return new Promise(resolve => { resolveStream = resolve; }); });
    globalThis.__isbnReader = async () => ({ decodeFromStream() { assert.fail('A closed scanner must not start decoding'); } });
    const pending = vm.startCamera();
    await permissionRequested;
    vm.close();
    resolveStream({ getTracks: () => [{ stop: () => stops++ }] });
    await pending;
    assert.equal(stops, 1);
    assert.equal(vm.stream, null);
});

test('permission errors explain the manual alternative without leaving the camera running', async t => {
    const { vm } = scanner(t, async () => { throw Object.assign(new Error(), { name: 'NotAllowedError' }); });
    globalThis.__isbnReader = async () => ({});
    await vm.startCamera();
    assert.match(vm.error, /permiso/);
    assert.equal(vm.starting, false);
    assert.equal(vm.stream, null);
});
