import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { compileComponent } from './helpers/compileComponent.mjs';

async function loadComponent(name) {
    const source = await readFile(new URL(`../../resources/js/components/${name}.vue`, import.meta.url), 'utf8');
    const code = compileComponent(source, name)
        .replace("import PublicGiftSearchForm from './PublicGiftSearchForm.vue';", 'const PublicGiftSearchForm = { render() { return null; } };')
        .replaceAll('from "vue"', 'from ' + JSON.stringify(import.meta.resolve('vue')));
    return (await import('data:text/javascript;base64,' + Buffer.from(code).toString('base64'))).default;
}

const StatusSelect = await loadComponent('BookStatusSelect');
const Filters = await loadComponent('LibraryFilters');
const RequestFilter = await loadComponent('RequestStatusFilter');
const options = [
    { value: 'reading', label: 'Leyendo' },
    { value: 'read', label: 'Leído' },
];

function assertValidSelectMarkup(html, expectedCount) {
    const selects = html.match(/<select\b[^>]*>/g) ?? [];
    assert.equal(selects.length, expectedCount);
    selects.forEach(select => assert.doesNotMatch(select, /\svalue=/));
}

test('request filters render valid markup for pending and rejected requests', async () => {
    for (const modelValue of ['pending', 'rejected']) {
        const html = await renderToString(createSSRApp(RequestFilter, {
            id: 'requests-status', modelValue, disabled: true,
        }));
        assertValidSelectMarkup(html, 1);
        assert.match(html, /<label for="requests-status"/);
        assert.ok(html.includes(`value="${modelValue}"`));
        assert.match(html, /<select\b[^>]*\sdisabled(?:[\s>])/);
    }
});

test('request filters emit the selected status without modifying the parent value', () => {
    const calls = [];
    const state = { modelValue: 'pending',
        $emit(name, value) { calls.push({ name, value }); } };
    assert.equal(RequestFilter.computed.selectedRequestStatus.get.call(state), 'pending');
    RequestFilter.computed.selectedRequestStatus.set.call(state, 'rejected');
    assert.deepEqual(calls, [{ name: 'update:modelValue', value: 'rejected' }]);
    assert.equal(state.modelValue, 'pending');
    state.modelValue = 'rejected';
    assert.equal(RequestFilter.computed.selectedRequestStatus.get.call(state), 'rejected');
});

test('reading, availability and rating selectors render without a select value attribute', async () => {
    for (const [value, entries] of [
        ['read', options],
        ['available_for_loan', [{ value: 'available_for_loan', label: 'Disponible préstamo' }]],
        ['3.5', [{ value: '', label: 'Sin puntaje' }, { value: '3.5', label: '3,5' }]],
    ]) {
        const html = await renderToString(createSSRApp(StatusSelect, {
            id: 'test-select', value, options: entries, ariaLabel: 'Selección de prueba',
        }));
        assertValidSelectMarkup(html, 1);
        assert.ok(html.includes(`value="${value}"`), 'option keeps its valid value attribute');
    }
});

test('filters render valid markup even if a selected option is missing from the list', async () => {
    const html = await renderToString(createSSRApp(Filters, {
        authors: ['Otra autora'], genres: ['Fantasía'],
        author: 'Autora seleccionada', genre: 'Novela',
    }));
    assertValidSelectMarkup(html, 2);
    assert.match(html, /Autora seleccionada/);
    assert.match(html, /Novela/);
});

test('clear filters is offered only when a filter is active', async () => {
    const empty = await renderToString(createSSRApp(Filters));
    assert.doesNotMatch(empty, /Limpiar filtros/);
    for (const selection of [{ author: 'Ana' }, { genre: 'Novela' }, { withoutGenre: true }]) {
        const html = await renderToString(createSSRApp(Filters, selection));
        assert.match(html, /Limpiar filtros/);
    }
    const disabled = await renderToString(createSSRApp(Filters, { author: 'Ana', disabled: true }));
    assert.match(disabled, /<button\b[^>]*\sdisabled(?:[\s>])/);
});

test('status changes emit the original event and restore the confirmed selection', () => {
    const event = { target: { value: 'read' } };
    const calls = [];
    const state = {
        value: 'reading', selection: 'read', disabled: false,
        $emit(name, emittedEvent) {
            calls.push({ name, sameEvent: emittedEvent === event, value: emittedEvent.target.value });
        },
    };
    StatusSelect.methods.change.call(state, event);
    assert.deepEqual(calls, [{ name: 'change', sameEvent: true, value: 'read' }]);
    assert.equal(state.selection, 'reading');
    assert.equal(event.target.value, 'reading');
    StatusSelect.watch.value.call(state, 'read');
    assert.equal(state.selection, 'read');
});

test('disabled selectors do not emit changes', () => {
    const state = {
        value: 'reading', selection: 'read', disabled: true,
        $emit() { assert.fail('disabled control must not emit'); },
    };
    const event = { target: { value: 'read' } };
    StatusSelect.methods.change.call(state, event);
    assert.equal(state.selection, 'reading');
    assert.equal(event.target.value, 'reading');
});

test('filter events preserve the author, genre and missing-genre contract', () => {
    const calls = [];
    const state = { query: 'libro', author: 'Ana', genre: 'Novela', withoutGenre: false, disabled: false,
        $emit(name, value) { calls.push({ name, ...value }); } };
    Filters.methods.changeAuthor.call(state, 'Beatriz');
    Filters.methods.changeGenre.call(state, 'genre:Fantasía');
    Filters.methods.changeGenre.call(state, 'missing');
    Filters.methods.clear.call(state);
    assert.deepEqual(calls, [
        { name: 'change', q: 'libro', author: 'Beatriz', genre: 'Novela', withoutGenre: false },
        { name: 'change', q: 'libro', author: 'Ana', genre: 'Fantasía', withoutGenre: false },
        { name: 'change', q: 'libro', author: 'Ana', genre: '', withoutGenre: true },
        { name: 'change', q: '', author: '', genre: '', withoutGenre: false },
    ]);
});
