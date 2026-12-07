import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { createRenderer, nextTick, reactive } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { parse as parseModule } from '@babel/parser';
import { compileComponent } from './helpers/compileComponent.mjs';

const dataModule = (source) => 'data:text/javascript;base64,' + Buffer.from(source).toString('base64');
const apiModule = dataModule('export const api = (...args) => globalThis.__circutecaTestApi(...args);');
const modules = new Map();

// Import the real components and services; replace only the HTTP boundary.
async function loadModule(file) {
    const url = file instanceof URL ? file : new URL('../../' + file, import.meta.url);
    if (modules.has(url.href)) return modules.get(url.href);
    const source = await readFile(url, 'utf8');
    let code = url.pathname.endsWith('.vue') ? compileComponent(source, url.pathname) : source;
    const imports = parseModule(code, { sourceType: 'module' }).program.body
        .filter((node) => node.type === 'ImportDeclaration');
    for (const declaration of imports.reverse()) {
        const name = declaration.source.value;
        let target;
        if (['vue', 'vue-router'].includes(name)) {
            target = import.meta.resolve(name);
        } else {
            const dependency = new URL(/\.(vue|js)$/.test(name) ? name : name + '.js', url);
            target = dependency.pathname.endsWith('/api.js') ? apiModule : (await loadModule(dependency)).url;
        }
        code = code.slice(0, declaration.source.start) + JSON.stringify(target) + code.slice(declaration.source.end);
    }
    const compiledUrl = dataModule(code);
    const result = { url: compiledUrl, exports: await import(compiledUrl) };
    modules.set(url.href, result);
    return result;
}

const Confirmation = (await loadModule('resources/js/components/BookConfirmation.vue')).exports.default;
const BookSearch = (await loadModule('resources/js/components/BookSearch.vue')).exports.default;
const AuthForm = (await loadModule('resources/js/components/AuthForm.vue')).exports.default;
const CollectionPage = (await loadModule('resources/js/pages/CollectionPage.vue')).exports.default;
const LibraryCard = (await loadModule('resources/js/components/LibraryBookCard.vue')).exports.default;
const WishlistCard = (await loadModule('resources/js/components/WishlistBookCard.vue')).exports.default;
const BookRequestsSection = (await loadModule('resources/js/components/BookRequestsSection.vue')).exports.default;
const book = { google_volume_id: 'volume-1', title: 'Libro', authors: ['Autora'] };
const item = { id: 5, reading_status: 'reading', availability_status: 'not_offered', book: { id: 1, title: 'Libro', authors: [] } };

// In-memory host for actual Vue rendering, events and conditional content.
// Vue's text-input directive checks these DOM types when updating focus/value.
globalThis.Document ??= class Document {};
globalThis.ShadowRoot ??= class ShadowRoot {};
const hostDocument = new Document();
hostDocument.activeElement = null;

function element(type, text = '') {
    const node = { type, text, children: [], props: {}, listeners: {}, parent: null };
    node.addEventListener = (name, callback) => { node.listeners[name] = callback; };
    node.querySelector = () => null;
    node.getRootNode = () => hostDocument;
    node.focus = () => {};
    Object.defineProperty(node, 'options', { get: () => node.children.filter((child) => child.type === 'option') });
    Object.defineProperty(node, 'selectedIndex', {
        get: () => node.options.findIndex((option) => option.selected),
        set: (index) => node.options.forEach((option, position) => { option.selected = position === index; }),
    });
    return node;
}

const renderer = createRenderer({
    createElement: element,
    createText: (text) => element('#text', text),
    createComment: (text) => element('#comment', text),
    setText: (node, text) => { node.text = text; },
    setElementText: (node, text) => { node.text = text; node.children = []; },
    patchProp: (node, key, previous, value) => {
        node.props[key] = value;
        if (key === 'value') node.value = value;
    },
    insert(node, parent, anchor = null) {
        if (node.parent) this.remove(node);
        node.parent = parent;
        const index = anchor ? parent.children.indexOf(anchor) : -1;
        parent.children.splice(index < 0 ? parent.children.length : index, 0, node);
    },
    remove(node) {
        if (node.parent) node.parent.children.splice(node.parent.children.indexOf(node), 1);
        node.parent = null;
    },
    parentNode: (node) => node.parent,
    nextSibling: (node) => node.parent?.children[node.parent.children.indexOf(node) + 1] ?? null,
    setScopeId() {},
});
const nodes = (root) => [root, ...root.children.flatMap(nodes)];
const text = (node) => node.type === '#comment' ? '' : node.text + node.children.map(text).join('');

function availabilitySelector(view, id = 'availability-status-5') {
    function find(vnode) {
        if (vnode?.component?.type.name === 'BookStatusSelect' && vnode.component.props.id === id) return vnode.component.proxy;
        if (vnode?.component) return find(vnode.component.subTree);
        for (const child of Array.isArray(vnode?.children) ? vnode.children : []) {
            const result = find(child);
            if (result) return result;
        }
    }
    return find(view.instance.$.subTree);
}

function mount(t, Component, props = {}, router = null) {
    const root = element('root');
    const app = renderer.createApp(Component, props);
    if (router) app.use(router);
    const instance = app.mount(root);
    t.after(async () => {
        await nextTick();
        app.unmount();
    });
    return { root, instance,
        button: (label) => nodes(root).find((node) => node.type === 'button' && text(node).includes(label)),
        select: () => nodes(root).find((node) => node.type === 'select'),
        form: () => nodes(root).find((node) => node.type === 'form') };
}

// Exercise Options API state without mounting browser-only dialog/resize components.
function collection(kind = 'library') {
    const state = reactive({ ...CollectionPage.data(), collection: kind, loading: false });
    for (const [name, getter] of Object.entries(CollectionPage.computed)) {
        Object.defineProperty(state, name, { get: () => getter.call(state) });
    }
    for (const [name, method] of Object.entries(CollectionPage.methods)) state[name] = method.bind(state);
    return state;
}
function libraryPage(items) {
    return { items, page: 1, last_page: 1, total: items.length,
        filter_options: { authors: [], genres: [], has_without_genre: false } };
}

test('both destinations are offered and library requires one of its three reading states', async (t) => {
    const view = mount(t, Confirmation, { book });
    assert.ok(view.button('Agregar a Tu Wishlist'));
    assert.ok(view.button('Agregar a Tu Biblioteca'));
    assert.deepEqual(view.select().options.map((option) => option.value), ['', 'to_read', 'reading', 'read']);
    globalThis.__circutecaTestApi = () => assert.fail('missing status must not send a request');
    await view.form().props.onSubmit({ preventDefault() {} });
    await nextTick();
    assert.match(text(view.root), /Seleccioná el estado de lectura/);
});

test('wishlist addition updates wishlist while the library stays selected', async (t) => {
    const state = collection('library');
    state.library = [item];
    const calls = [];
    globalThis.__circutecaTestApi = async (...args) => { calls.push(args); return item; };
    const view = mount(t, Confirmation, { book, onAdded: state.added });
    await view.button('Agregar a Tu Wishlist').props.onClick();
    await nextTick();
    assert.deepEqual(calls, [['/wishlist', 'POST', { volume_id: 'volume-1' }]]);
    assert.equal(state.currentCollection, 'library');
    assert.deepEqual(state.library, [item]);
    assert.deepEqual(state.wishlist, [item]);
    assert.equal(state.selected, null);
});

test('library addition sends the reading state and reloads the paginated library', async (t) => {
    const state = collection('wishlist');
    const calls = [];
    globalThis.__circutecaTestApi = async (...args) => {
        calls.push(args);
        return args[1] === 'POST' ? item : libraryPage([item]);
    };
    const view = mount(t, Confirmation, { book, onAdded: state.added });
    view.select().selectedIndex = 3;
    view.select().listeners.change();
    await nextTick();
    await view.form().props.onSubmit({ preventDefault() {} });
    await nextTick();
    assert.deepEqual(calls, [
        ['/library', 'POST', { volume_id: 'volume-1', reading_status: 'read' }], ['/library?page=1'],
    ]);
    assert.equal(state.currentCollection, 'wishlist');
    assert.deepEqual(state.wishlist, []);
    assert.deepEqual(state.library, [item]);
    assert.equal(state.total, 1);
});

test('existing catalog metadata is referenced by book_id', async (t) => {
    const calls = [];
    globalThis.__circutecaTestApi = async (...args) => { calls.push(args); return item; };
    const view = mount(t, Confirmation, { book: { ...book, book_id: 12 } });
    await view.button('Agregar a Tu Wishlist').props.onClick();
    assert.deepEqual(calls, [['/wishlist', 'POST', { book_id: 12 }]]);
});

test('wishlist duplicate preserves the book and does not emit an addition', async (t) => {
    globalThis.__circutecaTestApi = async () => {
        throw Object.assign(new Error('Este libro ya está en tu wishlist.'), { status: 409 });
    };
    const view = mount(t, Confirmation, { book, onAdded: () => assert.fail('duplicate must not be added') });
    await view.button('Agregar a Tu Wishlist').props.onClick();
    await nextTick();
    assert.match(text(view.root), /Este libro ya está en tu wishlist/);
    assert.ok(view.button('Agregar a Tu Wishlist'));
    assert.equal(view.instance.saving, false);
});

test('another physical copy requires explicit confirmation after the duplicate warning', async (t) => {
    const calls = [];
    const additions = [];
    globalThis.__circutecaTestApi = async (...args) => {
        calls.push(args);
        if (!args[2].confirm_duplicate) throw Object.assign(new Error('Duplicado'), {
            status: 409, errors: { confirm_duplicate: ['Ya tenés este libro.'] },
        });
        return item;
    };
    const view = mount(t, Confirmation, { book, onAdded: (...args) => additions.push(args) });
    view.select().selectedIndex = 1;
    view.select().listeners.change();
    await nextTick();
    await view.form().props.onSubmit({ preventDefault() {} });
    await nextTick();
    assert.equal(additions.length, 0);
    assert.ok(view.button('Agregar otro ejemplar'));
    await view.button('Agregar otro ejemplar').props.onClick();
    assert.equal(calls.length, 2);
    assert.deepEqual(calls[1], ['/library', 'POST', {
        volume_id: 'volume-1', reading_status: 'to_read', confirm_duplicate: true,
    }]);
    assert.deepEqual(additions, [[item, 'library']]);
});

test('updates preserve the item until success and block concurrent removal', async () => {
    const state = collection();
    state.library = [item];
    let finish;
    const calls = [];
    globalThis.__circutecaTestApi = (...args) => {
        calls.push(args);
        return new Promise((resolve) => { finish = resolve; });
    };
    const pending = state.updateStatus(item, 'read');
    assert.equal(state.updating, true);
    assert.equal(state.library[0].reading_status, 'reading');
    await state.remove(item);
    assert.equal(calls.length, 1);
    finish({ ...item, reading_status: 'read' });
    await pending;
    assert.deepEqual(calls, [['/library/5', 'PATCH', { reading_status: 'read' }]]);
    assert.equal(state.library[0].reading_status, 'read');
    assert.equal(state.isCollectionBusy, false);
});

test('failed changes and removals preserve both collections and release controls', async () => {
    const state = collection();
    state.library = [item];
    state.wishlist = [{ id: 7 }];
    globalThis.__circutecaTestApi = async () => { throw new Error('No se pudo guardar.'); };
    await state.updateStatus(item, 'read');
    await state.remove(item);
    assert.deepEqual(state.library, [item]);
    assert.deepEqual(state.wishlist, [{ id: 7 }]);
    assert.equal(state.isCollectionBusy, false);
    assert.equal(state.error, 'No se pudo guardar.');
});

test('removal requires confirmation and cancellation preserves both collections', async () => {
    for (const destination of ['library', 'wishlist']) {
        const state = collection(destination);
        state.library = [item];
        state.wishlist = [item];
        const calls = [];
        globalThis.__circutecaTestApi = async (...args) => {
            calls.push(args);
            return args[0].startsWith('/library?') ? libraryPage([]) : undefined;
        };
        state.requestRemoval(item);
        assert.equal(calls.length, 0);
        assert.equal(state.pendingRemoval.item.id, item.id);
        state.cancelRemoval();
        await state.confirmRemoval();
        assert.equal(calls.length, 0);
        assert.equal(state.library.length, 1);
        assert.equal(state.wishlist.length, 1);
        state.requestRemoval(item);
        await state.confirmRemoval();
        assert.deepEqual(calls[0], [`/${destination}/5`, 'DELETE']);
        assert.equal(state.pendingRemoval, null);
        assert.equal(destination === 'library' ? state.wishlist.length : state.library.length, 1);
    }
});

test('removal targets the selected collection and preserves the other membership', async () => {
    const state = collection();
    state.library = [item];
    state.wishlist = [{ id: 7, book: item.book }];
    const calls = [];
    globalThis.__circutecaTestApi = async (...args) => {
        calls.push(args);
        return args[0].startsWith('/library?') ? libraryPage([]) : undefined;
    };
    await state.remove(item);
    assert.deepEqual(state.library, []);
    assert.equal(state.wishlist.length, 1);
    state.collection = 'wishlist';
    await state.remove({ id: 7 });
    assert.deepEqual(state.wishlist, []);
    assert.deepEqual(calls, [['/library/5', 'DELETE'], ['/library?page=1'], ['/wishlist/7', 'DELETE']]);
});

test('marking as loaned opens circulation instead of bypassing recipient registration', async () => {
    const state = collection();
    const destinations = [];
    state.$router = { push: (to) => destinations.push(to) };
    globalThis.__circutecaTestApi = () => assert.fail('loan must open the form');
    await state.updateAvailability(item, 'loaned');
    assert.deepEqual(destinations, [{ name: 'library-item', params: { libraryItemId: 5 }, query: { action: 'loan' } }]);
});

test('loading uses server pagination and filters without changing wishlist', async () => {
    const state = collection();
    const calls = [];
    globalThis.__circutecaTestApi = async (path) => {
        calls.push(path);
        return path === '/wishlist' ? [{ id: 7 }] : libraryPage([item]);
    };
    await state.load();
    assert.deepEqual(calls, ['/library?page=1', '/wishlist']);
    await state.changeFilters({ author: 'Autora', genre: 'Novela', withoutGenre: false });
    assert.equal(calls.at(-1), '/library?page=1&author=Autora&genre=Novela');
    assert.deepEqual(state.wishlist, [{ id: 7 }]);
    assert.equal(state.isCollectionBusy, false);
});

test('search emits busy and removes results after selection or clearing', async (t) => {
    const busy = [];
    const selections = [];
    const view = mount(t, BookSearch, { onBusy: (value) => busy.push(value), onSelect: (value) => selections.push(value) });
    const calls = [];
    globalThis.__circutecaTestApi = async (path) => {
        calls.push(path);
        return { items: [book], page: 0, has_more: false };
    };
    const input = nodes(view.root).find((node) => node.type === 'input');
    input.props['onUpdate:modelValue']('Libro');
    await view.instance.run();
    await nextTick();
    assert.deepEqual(calls, ['/books/search?q=Libro&page=0']);
    assert.deepEqual(busy, [true, false]);
    assert.equal(view.instance.results.length, 1);
    view.instance.selectBook(book);
    assert.deepEqual(selections, [null, book]);
    assert.equal(view.instance.results.length, 0);
    view.instance.clear();
    assert.equal(view.instance.query, '');
    assert.equal(selections.at(-1), null);
});

test('auth form emits its fields without managing session or navigation', async (t) => {
    for (const mode of ['login', 'register']) {
        const submissions = [];
        const view = mount(t, AuthForm, { mode, onSubmit: (input) => submissions.push(input) });
        for (const input of nodes(view.root).filter((node) => node.type === 'input')) {
            input.props['onUpdate:modelValue'](input.props.id === 'email' ? 'test@example.com' : 'example-password');
        }
        await view.form().props.onSubmit({ preventDefault() {} });
        assert.deepEqual(Object.keys(submissions[0]).sort(), mode === 'login'
            ? ['email', 'password'] : ['email', 'name', 'password', 'password_confirmation']);
    }
});

test('password visibility is independent per field and preserves submitted values', async (t) => {
    for (const mode of ['login', 'register']) {
        const submissions = [];
        const view = mount(t, AuthForm, { mode, onSubmit: (input) => submissions.push(input) });
        view.instance.form.password = 'Clave1234';
        view.instance.form.password_confirmation = 'Clave1234';
        const passwords = () => nodes(view.root).filter((node) => node.type === 'input' && node.props.id.startsWith('password'));
        const toggles = () => nodes(view.root).filter((node) => node.type === 'button' && node.props['aria-controls']);
        assert.equal(toggles().length, mode === 'login' ? 1 : 2);
        assert.ok(passwords().every((input) => input.props.type === 'password'));
        toggles()[0].props.onClick();
        await nextTick();
        assert.equal(passwords()[0].props.type, 'text');
        assert.equal(toggles()[0].props['aria-label'], 'Ocultar contraseña');
        assert.equal(toggles()[0].props['aria-pressed'], true);
        if (mode === 'register') assert.equal(passwords()[1].props.type, 'password');
        toggles()[0].props.onClick();
        await nextTick();
        assert.equal(passwords()[0].props.type, 'password');
        assert.equal(toggles()[0].props.type, 'button');
        view.instance.submit();
        assert.equal(submissions[0].password, 'Clave1234');
        if (mode === 'register') assert.equal(submissions[0].password_confirmation, 'Clave1234');
    }
});

async function cardRouter() {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/biblioteca/:libraryItemId', name: 'library-item' },
            { path: '/regalos/:libraryItemId', name: 'public-gift' },
            { path: '/perfil/:userId', name: 'user-profile' },
            { path: '/circulo', name: 'circle' },
            { path: '/mensajes', name: 'messages' },
        ].map((route) => ({ ...route, component: { render: () => null } })),
    });
    await router.push('/biblioteca/5');
    return router;
}

test('renamed card properties retain book data and reset failed covers when the URL changes', async (t) => {
    for (const Card of [LibraryCard, WishlistCard]) {
        const entry = reactive({ ...item, book: { ...item.book, authors: ['Autora'], thumbnail: '/first.jpg' } });
        const view = mount(t, Card, { item: entry }, await cardRouter());
        assert.deepEqual(view.instance.bookDetails, entry.book);
        assert.equal(view.instance.authorNamesText, 'Autora');
        assert.ok(text(view.root).includes('Libro'));
        const cover = nodes(view.root).find((node) => node.type === 'img' && node.props.src === '/first.jpg');
        cover.props.onError();
        await nextTick();
        assert.ok(nodes(view.root).some((node) => node.type === 'img' && node.props.src === '/no-cover.png'));
        entry.book.thumbnail = '/second.jpg';
        await nextTick();
        assert.equal(view.instance.failedCover, false);
        assert.ok(nodes(view.root).some((node) => node.type === 'img' && node.props.src === '/second.jpg'));
    }
});

test('renamed library card properties preserve status, gift and removal events', async (t) => {
    const changes = [];
    const gifts = [];
    const removals = [];
    const view = mount(t, LibraryCard, {
        item,
        onStatusChange: (...args) => changes.push(args),
        onAvailabilityChange: (...args) => gifts.push(args),
        onRemove: (entry) => removals.push(entry),
    }, await cardRouter());
    const reading = availabilitySelector(view, 'reading-status-5');
    reading.chooseOption(reading.options.find(option => option.value === 'read'));
    assert.deepEqual(changes, [[item, 'read']]);
    assert.equal(reading.value, 'reading');
    assert.equal(item.reading_status, 'reading');
    const availability = availabilitySelector(view);
    availability.chooseOption(availability.options.find(option => option.value === 'available_for_loan_and_gift'));
    assert.deepEqual(gifts, [[item, 'available_for_loan_and_gift']]);
    assert.equal(availability.value, 'not_offered');
    assert.equal(nodes(view.root).some(node => node.type === 'button' && node.props.class.includes('gift-button')), false);
    nodes(view.root).find((node) => node.type === 'button' && node.props.class.includes('remove-button')).props.onClick();
    assert.deepEqual(removals, [item]);
});

test('availability selector offers private, loan and both offers without gift-only', async (t) => {
    const entry = reactive({ ...item, availability_status: 'available_for_loan_and_gift' });
    const changes = [];
    const view = mount(t, LibraryCard, {
        item: entry, onAvailabilityChange: (...args) => changes.push(args),
    }, await cardRouter());
    assert.equal(availabilitySelector(view).options.some(option => option.value === 'available_for_gift'), false);
    for (const status of ['available_for_loan', 'not_offered', 'available_for_loan_and_gift', 'loaned']) {
        const select = availabilitySelector(view);
        const previousCount = changes.length;
        select.chooseOption(select.options.find(option => option.value === status));
        if (status === entry.availability_status) assert.equal(changes.length, previousCount);
        else assert.equal(changes.at(-1)[1], status);
        assert.equal(entry.availability_status, 'available_for_loan_and_gift', 'Wait for server confirmation.');
    }
    entry.availability_status = 'reserved';
    entry.active_reservation = { requester: { name: 'Ana' } };
    await nextTick();
    const locked = availabilitySelector(view);
    assert.ok(locked.disabled);
    const before = changes.length;
    locked.chooseOption(locked.options.find(option => option.value === 'not_offered'));
    assert.equal(changes.length, before);
    assert.ok(text(view.root).includes('Reservado para:'));
});

test('legacy gift-only cards display the combined availability without a blank field', async (t) => {
    const entry = { ...item, availability_status: 'available_for_gift' };
    const view = mount(t, LibraryCard, { item: entry }, await cardRouter());
    const select = availabilitySelector(view);
    assert.equal(select.value, 'available_for_loan_and_gift');
    assert.equal(select.marker, '/regalo.png');
    assert.ok(text(view.root).includes('Préstamo y Regalo'));
    assert.ok(text(view.root).includes('Ver publicación'));
});

test('accepted gift displays persistent coordination contact and preserves reservation actions', async (t) => {
    const request = reactive({
        id: 12, library_item_id: 5, title: 'Libro', type: 'gift', status: 'pending',
        person: { id: 3, name: 'Agustina' },
    });
    const responses = [];
    const state = reactive({ loaded: true, loading: false, error: '', items: [request], page: 1, lastPage: 1 });
    const view = mount(t, BookRequestsSection, {
        direction: 'incoming', state,
        onRespond: (...args) => responses.push(args),
    }, await cardRouter());

    assert.equal(text(view.root).includes('Contactalo'), false);
    request.status = 'reserved';
    request.reservation_contact = { name: 'Agustina', email: 'agustina@example.com' };
    await nextTick();

    const contact = nodes(view.root).find(node => node.type === 'a' && node.props.href === 'mailto:agustina@example.com');
    assert.ok(contact);
    assert.equal(text(contact).trim(), 'agustina@example.com');
    assert.ok(text(view.root).includes('Contactalo para coordinar la entrega.'));
    assert.ok(view.button('Registrar entrega'));
    assert.ok(nodes(view.root).find(node => node.type === 'a' && node.props.href === '/mensajes?user=3'));
    assert.equal(text(view.root).includes('Ver ejemplar'), false);
    view.button('Cancelar reserva').props.onClick();
    assert.deepEqual(responses, [[request, 'cancel']]);

    request.status = 'cancelled';
    await nextTick();
    assert.equal(text(view.root).includes('agustina@example.com'), false);
});

test('coordination contact is hidden for outgoing gifts and loan reservations', async (t) => {
    for (const [direction, type] of [['outgoing', 'gift'], ['incoming', 'loan']]) {
        const view = mount(t, BookRequestsSection, {
            direction,
            state: {
                loaded: true, loading: false, error: '', page: 1, lastPage: 1,
                items: [{
                    id: 12, library_item_id: 5, title: 'Libro', type, status: 'reserved',
                    person: { id: 3, name: 'Agustina' },
                    reservation_contact: { name: 'Agustina', email: 'agustina@example.com' },
                }],
            },
        }, await cardRouter());
        assert.equal(text(view.root).includes('agustina@example.com'), false);
        assert.equal(text(view.root).includes('Contactalo'), false);
    }
});
