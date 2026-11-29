import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { optimizeBookCover, coverDimensions, MAX_ORIGINAL_BYTES } from '../../resources/js/services/bookCoverImage.js';
import { compileComponent } from './helpers/compileComponent.mjs';

const source = await readFile(new URL('../../resources/js/components/ManualBookForm.vue', import.meta.url), 'utf8');
const code = compileComponent(source, 'manual-cover-test')
    .replaceAll("'../services/bookCoverImage'", JSON.stringify(new URL('../../resources/js/services/bookCoverImage.js', import.meta.url).href))
    .replaceAll("'../services/formFeedback'", JSON.stringify(new URL('../../resources/js/services/formFeedback.js', import.meta.url).href))
    .replaceAll('from "vue"', 'from ' + JSON.stringify(import.meta.resolve('vue')));
const Form = (await import('data:text/javascript;base64,' + Buffer.from(code).toString('base64'))).default;

function browser(t, { width = 4000, height = 6000, encodeSize = () => 120_000, decode } = {}) {
    const previous = { document: globalThis.document, bitmap: globalThis.createImageBitmap };
    const calls = { closed: 0, draws: [], encodes: [], decodes: [] };
    const bitmap = { width, height, close() { calls.closed++; } };
    const canvas = { width: 0, height: 0 };
    const context = { drawImage(...args) { calls.draws.push(args); } };
    canvas.getContext = () => context;
    canvas.toBlob = (callback, type, quality) => {
        calls.encodes.push({ type, quality, width: canvas.width, height: canvas.height });
        const size = encodeSize(calls.encodes.length);
        callback(size === null ? null : new Blob([new Uint8Array(size)], { type }));
    };
    globalThis.document = { createElement: () => canvas };
    globalThis.createImageBitmap = async (file, options) => {
        calls.decodes.push({ file, options });
        return decode ? decode(file) : bitmap;
    };
    t.after(() => {
        if (previous.document === undefined) delete globalThis.document;
        else globalThis.document = previous.document;
        if (previous.bitmap === undefined) delete globalThis.createImageBitmap;
        else globalThis.createImageBitmap = previous.bitmap;
    });
    return { calls, canvas, bitmap };
}

test('cover dimensions preserve proportions and never enlarge small images', () => {
    assert.deepEqual(coverDimensions(4000, 6000), { width: 800, height: 1200 });
    assert.deepEqual(coverDimensions(4000, 2000), { width: 800, height: 400 });
    assert.deepEqual(coverDimensions(100, 150), { width: 100, height: 150 });
    assert.throws(() => coverDimensions(0, 200));
    assert.throws(() => coverDimensions(10_000, 10_000));
});

test('a phone image over 2 MB becomes an oriented, resized WebP before upload', async (t) => {
    const { calls, canvas } = browser(t);
    const file = new File([new Uint8Array(3 * 1024 * 1024)], 'celular.jpg', { type: 'image/jpeg' });
    const optimized = await optimizeBookCover(file);
    assert.equal(optimized.type, 'image/webp');
    assert.equal(optimized.name, 'celular.webp');
    assert.equal(optimized.size, 120_000);
    assert.deepEqual(calls.decodes[0].options, { imageOrientation: 'from-image' });
    assert.deepEqual(calls.draws[0].slice(1), [0, 0, 800, 1200]);
    assert.equal(calls.closed, 1);
    assert.equal(canvas.width, 0);
});

test('compression reduces quality then dimensions when a cover still exceeds the target', async (t) => {
    const { calls } = browser(t, { encodeSize: (attempt) => attempt <= 3 ? 400_000 : 150_000 });
    const result = await optimizeBookCover(new File(['image'], 'portada.png', { type: 'image/png' }));
    assert.equal(result.size, 150_000);
    assert.deepEqual(calls.encodes.map((entry) => entry.quality), [0.82, 0.72, 0.62, 0.82]);
    assert.deepEqual(calls.draws.at(-1).slice(1), [0, 0, 680, 1020]);
});

test('invalid types and originals above 20 MB are rejected before decoding', async (t) => {
    const { calls } = browser(t);
    await assert.rejects(optimizeBookCover({ type: 'image/heic', size: 20 }), /HEIC/);
    await assert.rejects(optimizeBookCover({ type: 'image/jpeg', size: MAX_ORIGINAL_BYTES + 1 }), /20 MB/);
    assert.equal(calls.decodes.length, 0);
});

test('failed encoding releases the decoded image and canvas', async (t) => {
    const { calls, canvas } = browser(t, { encodeSize: () => null });
    await assert.rejects(optimizeBookCover(new File(['image'], 'foto.jpg', { type: 'image/jpeg' })), /preparar/);
    assert.equal(calls.closed, 1);
    assert.equal(canvas.height, 0);
});

function formState() {
    const events = [];
    const state = { ...Form.data(), busy: false, $emit: (...args) => events.push(args) };
    for (const [name, method] of Object.entries(Form.methods)) state[name] = method.bind(state);
    return { state, events };
}

test('the form blocks submission while preparing and emits only the optimized file', async (t) => {
    let finish;
    const { bitmap } = browser(t, { decode: () => new Promise((resolve) => { finish = resolve; }) });
    const { state, events } = formState();
    const original = new File(['photo'], 'celular.jpg', { type: 'image/jpeg' });
    const pending = state.selectCover({ target: { files: [original] } });
    assert.equal(state.isPreparingCover, true);
    state.submit();
    assert.equal(events.some(([name]) => name === 'submit'), false);
    finish(bitmap);
    await pending;
    state.submit();
    const payload = events.find(([name]) => name === 'submit')[1];
    assert.equal(state.isPreparingCover, false);
    assert.notEqual(payload.cover, original);
    assert.equal(payload.cover.type, 'image/webp');
});

test('clearing a selection ignores an older optimization result', async (t) => {
    let finish;
    const { bitmap } = browser(t, { decode: () => new Promise((resolve) => { finish = resolve; }) });
    const { state } = formState();
    const pending = state.selectCover({ target: { files: [new File(['x'], 'first.jpg', { type: 'image/jpeg' })] } });
    await state.selectCover({ target: { files: [] } });
    finish(bitmap);
    await pending;
    assert.equal(state.cover, null);
    assert.equal(state.isPreparingCover, false);
});

test('invalid files display a field error without submitting or retaining the original', async (t) => {
    browser(t);
    const { state, events } = formState();
    const input = { files: [new File(['x'], 'file.pdf', { type: 'application/pdf' })], value: 'file.pdf' };
    await state.selectCover({ target: input });
    state.submit();
    assert.equal(state.cover, null);
    assert.equal(input.value, '');
    assert.match(state.coverError, /JPG, PNG o WebP/);
    assert.equal(events.some(([name]) => name === 'submit'), false);
});
