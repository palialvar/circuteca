import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { parse } from '@babel/parser';
import { authenticatedDestination, createSessionGuard } from '../../resources/js/router/guards.js';

const dataModule = (source) => 'data:text/javascript;base64,' + Buffer.from(source).toString('base64');

async function loadRouter(session) {
    let code = await readFile(new URL('../../resources/js/router/index.js', import.meta.url), 'utf8');
    const imports = parse(code, { sourceType: 'module' }).program.body
        .filter((node) => node.type === 'ImportDeclaration');
    globalThis.__circutecaRouterSession = session;
    for (const declaration of imports.reverse()) {
        const source = declaration.source.value;
        let replacement;
        if (source === 'vue-router') {
            replacement = `import { createRouter, createMemoryHistory as createWebHistory } from ${JSON.stringify(import.meta.resolve('vue-router'))};`;
        } else {
            const target = source.endsWith('.vue')
                ? dataModule(`export default { name: ${JSON.stringify(declaration.specifiers[0].local.name)}, render() { return null; } };`)
                : source.endsWith('services/auth')
                    ? dataModule('export const ensureSession = () => globalThis.__circutecaRouterSession.ensureSession(); export const getAuthState = () => globalThis.__circutecaRouterSession.getAuthState();')
                    : source.endsWith('admin/router')
                        ? dataModule('export default [];')
                    : new URL('../../resources/js/router/guards.js', import.meta.url).href;
            replacement = code.slice(declaration.start, declaration.source.start)
                + JSON.stringify(target) + code.slice(declaration.source.end, declaration.end);
        }
        code = code.slice(0, declaration.start) + replacement + code.slice(declaration.end);
    }
    return (await import(dataModule(code + '\n// ' + Math.random()))).default;
}

function session(user = null) {
    const state = { user: { value: user }, ensureSession: async () => {} };
    state.getAuthState = () => ({ user: state.user.value });
    return state;
}

test('messages requires authentication and preserves its destination after login', async () => {
    const auth = session();
    const router = await loadRouter(auth);
    await router.push('/mensajes');
    assert.equal(router.currentRoute.value.name, 'login');
    assert.equal(router.currentRoute.value.query.redirect, '/mensajes');
    auth.user.value = { id: 1 };
    await router.replace(authenticatedDestination('/mensajes'));
    assert.equal(router.currentRoute.value.name, 'messages');
});

test('private deep links redirect guests and preserve the destination after login', async () => {
    const auth = session();
    const router = await loadRouter(auth);
    await router.push('/wishlist');
    assert.equal(router.currentRoute.value.name, 'login');
    assert.equal(router.currentRoute.value.query.redirect, '/wishlist');
    auth.user.value = { id: 1 };
    await router.replace(authenticatedDestination(router.currentRoute.value.query.redirect));
    assert.equal(router.currentRoute.value.name, 'wishlist');
    assert.equal(router.currentRoute.value.matched[0].props.default.collection, 'wishlist');
    await router.push('/login?redirect=/wishlist');
    assert.equal(router.currentRoute.value.name, 'wishlist');
});

test('login and registration route to their own pages', async () => {
    const router = await loadRouter(session());
    await router.push('/registro');
    assert.equal(router.currentRoute.value.name, 'register');
    assert.equal(router.currentRoute.value.matched[0].components.default.name, 'RegisterPage');
    await router.push('/login');
    assert.equal(router.currentRoute.value.matched[0].components.default.name, 'LoginPage');
});

test('landing is public and keeps the gift catalogue as the home page', async () => {
    for (const account of [null, { id: 1 }]) {
        const router = await loadRouter(session(account));
        await router.push('/conoce-circuteca');
        assert.equal(router.currentRoute.value.name, 'about');
        assert.equal(router.currentRoute.value.matched[0].components.default.name, 'AboutPage');
        await router.push('/');
        assert.equal(router.currentRoute.value.name, 'home');
        assert.equal(router.currentRoute.value.matched[0].components.default.name, 'GiftCatalogPage');
    }
});

test('collection routes reuse the same page and preserve their collection props', async () => {
    const router = await loadRouter(session({ id: 1 }));
    await router.push('/biblioteca');
    const page = router.currentRoute.value.matched[0].components.default;
    assert.equal(page.name, 'CollectionPage');
    assert.equal(router.currentRoute.value.matched[0].props.default.collection, 'library');
    await router.push('/wishlist');
    assert.equal(router.currentRoute.value.matched[0].components.default, page);
    assert.equal(router.currentRoute.value.matched[0].props.default.collection, 'wishlist');
});

test('authenticated navigation supports root, both collections, history and unknown URLs', async () => {
    const router = await loadRouter(session({ id: 1 }));
    await router.push('/');
    assert.equal(router.currentRoute.value.name, 'home');
    await router.push('/wishlist');
    const returned = new Promise((resolve) => {
        const stop = router.afterEach(() => { stop(); resolve(); });
    });
    router.back();
    await returned;
    assert.equal(router.currentRoute.value.name, 'home');
    await router.push('/registro');
    assert.equal(router.currentRoute.value.name, 'library');
    await router.push('/no-existe');
    assert.equal(router.currentRoute.value.name, 'home');
});

test('guards await session initialization before granting private access', async () => {
    const auth = session();
    auth.ensureSession = async () => { auth.user.value = { id: 1 }; };
    assert.equal(await createSessionGuard(auth)({ meta: { requiresAuth: true }, query: {} }), true);
});

test('login redirects accept only known local paths', () => {
    for (const target of ['https://example.com', '//example.com', '/login', ['/wishlist'], undefined]) {
        assert.equal(authenticatedDestination(target), '/biblioteca');
    }
    assert.equal(authenticatedDestination('/wishlist?pagina=2'), '/wishlist?pagina=2');
    for (const target of ['/perfil', '/circulo?person=2', '/circulo/2/libros']) {
        assert.equal(authenticatedDestination(target), target);
    }
});

test('profile and circle links use the new canonical paths', async () => {
    const router = await loadRouter(session({ id: 1 }));
    assert.equal(router.resolve({ name: 'profile' }).href, '/perfil');
    assert.equal(router.resolve({ name: 'circle' }).href, '/circulo');
    assert.equal(router.resolve({ name: 'circle-books', params: { userId: 2 } }).href, '/circulo/2/libros');
    assert.equal(router.resolve({ name: 'user-profile', params: { userId: 2 } }).href, '/perfil/2');
    for (const [oldPath, expected] of [
        ['/mi-perfil', '/perfil'],
        ['/mi-circulo?person=2#solicitudes', '/circulo?person=2#solicitudes'],
        ['/mi-circulo/2/libros?availability=all', '/circulo/2/libros?availability=all'],
    ]) {
        await router.push(oldPath);
        assert.equal(router.currentRoute.value.fullPath, expected);
    }
});

test('profile and circle remain protected and retain the login destination', async () => {
    const auth = session();
    const router = await loadRouter(auth);
    for (const path of ['/perfil', '/circulo?person=2', '/circulo/2/libros']) {
        auth.user.value = null;
        await router.push(path);
        assert.equal(router.currentRoute.value.name, 'login');
        assert.equal(router.currentRoute.value.query.redirect, path);
        auth.user.value = { id: 1 };
        await router.replace(authenticatedDestination(router.currentRoute.value.query.redirect));
        assert.equal(router.currentRoute.value.fullPath, path);
    }
});

test('legacy URLs remain protected and login returns to the canonical destination', async () => {
    const auth = session();
    const router = await loadRouter(auth);
    for (const [oldPath, destination] of [
        ['/mi-perfil?edit=1', '/perfil?edit=1'],
        ['/mi-circulo?person=2#solicitudes', '/circulo?person=2#solicitudes'],
        ['/mi-circulo/2/libros?availability=all', '/circulo/2/libros?availability=all'],
        ['/perfil/2', '/perfil/2'],
    ]) {
        auth.user.value = null;
        await router.push(oldPath);
        assert.equal(router.currentRoute.value.name, 'login');
        assert.equal(router.currentRoute.value.query.redirect, destination);
        auth.user.value = { id: 1 };
        await router.replace(authenticatedDestination(router.currentRoute.value.query.redirect));
        assert.equal(router.currentRoute.value.fullPath, destination);
    }
});
