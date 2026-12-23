import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { prepareLocalities, searchLocalities } from '../../resources/js/services/localities.js';
import { compileComponent } from './helpers/compileComponent.mjs';

const snapshot = JSON.parse(await readFile(new URL('../../resources/js/data/argentina-localities.json', import.meta.url), 'utf8'));
const entries = prepareLocalities(snapshot.localities);
const source = await readFile(new URL('../../resources/js/components/LocalitySelect.vue', import.meta.url), 'utf8');
const code = compileComponent(source, 'LocalitySelect')
    .replace("from '../services/localities'", 'from ' + JSON.stringify(new URL('../../resources/js/services/localities.js', import.meta.url).href))
    .replaceAll('from "vue"', 'from ' + JSON.stringify(import.meta.resolve('vue')));
const Component = (await import('data:text/javascript;base64,' + Buffer.from(code).toString('base64'))).default;

function state(modelValue = '') {
    const emitted = [];
    const instance = { id: 'profile-location', modelValue, disabled: false, invalid: false, describedby: '',
        $emit: (...args) => emitted.push(args), $refs: { input: { focus() {} } }, $nextTick() {} };
    Object.assign(instance, Component.data.call(instance));
    for (const [key, method] of Object.entries(Component.methods)) instance[key] = method.bind(instance);
    for (const [key, getter] of Object.entries(Component.computed)) Object.defineProperty(instance, key, { get: () => getter.call(instance) });
    instance.entries = entries;
    return { instance, emitted };
}

test('official snapshot covers 24 jurisdictions and produces unique labels compatible with profile storage', () => {
    assert.equal(new Set(snapshot.localities.map(row => row[2])).size, 24);
    assert.equal(snapshot.localities.length, 4038);
    assert.equal(new Set(entries.map(entry => entry.label)).size, entries.length);
    assert.ok(entries.every(entry => entry.label.length <= 100));
    assert.ok(entries.some(entry => entry.name === 'Ushuaia'));
    assert.ok(entries.some(entry => entry.name === 'La Quiaca'));
});

test('search ignores accents, includes provinces and departments, and recognizes CABA', () => {
    assert.equal(searchLocalities(entries, 'cordoba')[0].name, 'Córdoba');
    assert.equal(searchLocalities(entries, 'caba')[0].id, '02000010');
    assert.equal(searchLocalities(entries, 'capital federal')[0].id, '02000010');
    assert.ok(searchLocalities(entries, 'san martin buenos aires').some(entry => entry.province === 'Buenos Aires'));
    assert.ok(searchLocalities(entries, 'espartillar saavedra').every(entry => entry.department === 'Saavedra'));
    const repeated = entries.filter(entry => entry.name === 'Espartillar' && entry.province === 'Buenos Aires');
    assert.equal(repeated.length, 2);
    assert.ok(repeated.every(entry => entry.label.includes(`(${entry.department})`)));
    assert.equal(searchLocalities(entries, 'zzzznonexistent').length, 0);
});

test('typing does not save arbitrary text and choosing an option emits its full location', () => {
    const { instance, emitted } = state('CABA');
    instance.input({ target: { value: 'cordoba' } });
    assert.deepEqual(emitted, []);
    assert.equal(instance.validate(), false);
    assert.ok(instance.selectionError);
    const selected = instance.visibleOptions[0];
    instance.choose(selected);
    assert.deepEqual(emitted, [['update:modelValue', 'Córdoba, Córdoba']]);
    assert.equal(instance.query, selected.label);
    assert.equal(instance.open, false);
});

test('legacy values remain valid without loading the dataset and a cleared location stays optional', () => {
    const { instance, emitted } = state('Ubicación anterior');
    instance.entries = [];
    assert.equal(instance.validate(), true);
    assert.deepEqual(emitted, []);
    instance.clear();
    assert.deepEqual(emitted, [['update:modelValue', '']]);
    instance.modelValue = '';
    assert.equal(instance.validate(), true);
});

test('keyboard selection and Escape preserve the confirmed choice', () => {
    const { instance, emitted } = state('CABA');
    instance.input({ target: { value: 'rosario santa fe' } });
    instance.keydown({ key: 'Enter', preventDefault() {} });
    assert.equal(emitted[0][1], 'Rosario, Santa Fe');
    instance.query = 'Búsqueda sin elegir';
    instance.keydown({ key: 'Escape', preventDefault() {} });
    assert.equal(instance.query, 'CABA');
    assert.equal(instance.open, false);
});

test('combobox renders the saved location and accessible associations', async () => {
    const html = await renderToString(createSSRApp(Component, {
        id: 'profile-location', modelValue: 'CABA', disabled: true, describedby: 'profile-error-location',
    }));
    assert.match(html, /role="combobox"/);
    assert.match(html, /value="CABA"/);
    assert.match(html, /aria-describedby="profile-error-location profile-location-help profile-location-selection-error"/);
    assert.match(html, /<input[^>]*disabled/);
});
