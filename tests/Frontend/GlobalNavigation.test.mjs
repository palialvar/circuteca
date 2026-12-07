import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createRouter, createMemoryHistory } from 'vue-router';
import { parse } from '@babel/parser';
import { compileComponent } from './helpers/compileComponent.mjs';

const source = await readFile(new URL('../../resources/js/components/GlobalHeader.vue', import.meta.url), 'utf8');
let code = compileComponent(source, 'global-header-test');
const imports = parse(code, { sourceType: 'module' }).program.body
    .filter((node) => node.type === 'ImportDeclaration');
for (const declaration of imports.reverse()) {
    const target = declaration.source.value === 'vue'
        ? import.meta.resolve('vue')
        : declaration.source.value.endsWith('.vue')
            ? 'data:text/javascript,' + encodeURIComponent('export default { render() { return null; } };')
        : 'data:text/javascript,' + encodeURIComponent(
            'export const refreshCircleRequests = () => Promise.resolve(false);'
            + 'export const subscribeToCircleRequests = () => () => {};'
            + 'export const refreshMessageNotifications = () => Promise.resolve(false);'
            + 'export const subscribeToMessageNotifications = () => () => {};'
        );
    code = code.slice(0, declaration.source.start) + JSON.stringify(target) + code.slice(declaration.source.end);
}
const { default: Header } = await import('data:text/javascript;base64,' + Buffer.from(code).toString('base64'));

const links = [
    { name: 'library', label: 'Tu Biblioteca' },
    { name: 'wishlist', label: 'Tu Wishlist' },
    { name: 'circle', label: 'Tu Círculo' },
    { name: 'profile', label: 'Tu Perfil' },
    { name: 'messages', label: 'Mensajes' },
];

async function header({ user = { id: 1, name: 'Lectora' }, path = '/biblioteca', active = 'library', pending = false, unread = false, busy = false, libraryView = false, menuOpen = false } = {}) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            ['/', 'home'], ['/biblioteca', 'library'], ['/wishlist', 'wishlist'],
            ['/circulo', 'circle'], ['/perfil', 'profile'],
            ['/mensajes', 'messages'],
            ['/biblioteca/1', 'library-item'], ['/login', 'login'], ['/registro', 'register'],
            ['/admin', 'admin-dashboard'],
            ['/conoce-circuteca', 'about'],
        ].map(([path, name]) => ({ path, name, component: { render: () => null } })),
    });
    await router.push(path);
    const navigation = user
        ? [...links, ...(user.is_admin ? [{ name: 'admin-dashboard', label: 'Administración' }] : [])]
        : [{ name: 'about', label: 'Conocé Circuteca' }, { name: 'login', label: 'Ingresar' }, { name: 'register', label: 'Crear cuenta' }];
    const component = { extends: Header, data: () => ({ hasPendingRequests: pending, hasUnreadMessages: unread, menuOpen }) };
    return renderToString(createSSRApp(component, { user, navigation, activeSection: active, busy, libraryView }).use(router));
}

function mobileNav(html) {
    return html.match(/<nav[^>]*aria-label="Navegación principal móvil"[^>]*>(.*?)<\/nav>/s)?.[1];
}

test('unread messages show the same green dot on desktop and the mobile menu independently of circle requests', async () => {
    const html = await header({ unread: true, menuOpen: true });
    assert.equal((html.match(/Tenés mensajes sin leer/g) ?? []).length, 2);
    assert.equal((html.match(/class="request-dot"/g) ?? []).length, 2);
    assert.ok(!mobileNav(html).includes('request-dot'));
    assert.ok(!(await header()).includes('Tenés mensajes sin leer'));
});

test('guests can open the landing link from an accessible mobile menu', async () => {
    const html = await header({ user: null, path: '/conoce-circuteca', active: 'about', menuOpen: true });
    assert.ok(html.includes('href="/conoce-circuteca"'));
    assert.ok(html.includes('Conocé Circuteca'));
    assert.ok(html.includes('aria-label="Cerrar menú de navegación"'));
    assert.ok(html.includes('aria-expanded="true"'));
    assert.equal(mobileNav(html), undefined);
});

test('mobile navigation exposes the four destinations with their Figma icons', async () => {
    const html = await header();
    const mobile = mobileNav(html);
    assert.ok(mobile);
    assert.equal((mobile.match(/<a /g) ?? []).length, 4);
    for (const [label, path, icon] of [
        ['Tu Biblioteca', '/biblioteca', '/biblioteca.png'],
        ['Tu Wishlist', '/wishlist', '/regalo.png'],
        ['Tu Círculo', '/circulo', '/marcador-prestado.png'],
        ['Tu Perfil', '/perfil', '/usuario.png'],
    ]) {
        assert.ok(mobile.includes(label));
        assert.ok(mobile.includes(`href="${path}"`));
        assert.ok(mobile.includes(`src="${icon}"`));
    }
    assert.match(html, /class="mobile-menu-toggle"/);
    assert.match(html, /aria-expanded="false"/);
});

test('navigation marks the selected destination and its nested book page', async () => {
    for (const [path, active, current] of [
        ['/wishlist', 'wishlist', 'page'],
        ['/biblioteca/1', 'library', 'location'],
    ]) {
        const mobile = mobileNav(await header({ path, active }));
        const activeLink = mobile.match(/<a\b[^>]*class="[^"]*is-active[^"]*"[^>]*>/)?.[0];
        assert.ok(activeLink);
        assert.ok(activeLink.includes(`aria-current="${current}"`));
        assert.equal((mobile.match(/aria-current=/g) ?? []).length, 1);
    }
});

test('pending requests keep their visual and accessible indication', async () => {
    const mobile = mobileNav(await header({ pending: true }));
    assert.match(mobile, /request-dot/);
    assert.match(mobile, /Tenés solicitudes recibidas pendientes/);
    assert.doesNotMatch(mobileNav(await header()), /request-dot/);
});

test('guests retain sign-in links without authenticated navigation', async () => {
    const html = await header({ user: null, path: '/login', active: 'login' });
    assert.equal(mobileNav(html), undefined);
    assert.match(html, /href="\/login"/);
    assert.match(html, /href="\/registro"/);
    assert.doesNotMatch(html, /href="\/biblioteca"/);
});

test('account actions and administrator access remain available', async () => {
    const html = await header({ user: { id: 1, name: 'Administradora', is_admin: true }, busy: true });
    assert.match(html, /Administradora/);
    assert.match(html, /mobile-admin-link/);
    assert.match(html, /href="\/admin"/);
    assert.match(html, /disabled/);
    assert.match(mobileNav(html), /aria-disabled="true"/);
    assert.equal((mobileNav(html).match(/<a /g) ?? []).length, 4);
});

test('library and wishlist share the global logo, labels and mobile account menu', async () => {
    const html = await header({ libraryView: true });
    assert.match(html, /src="\/logo\.png"/);
    assert.doesNotMatch(html, /library-header/);
    for (const label of ['Tu Biblioteca', 'Tu Wishlist', 'Tu Círculo', 'Tu Perfil']) {
        assert.ok(html.includes(label));
    }
    const toggle = html.match(/<button\b[^>]*class="mobile-menu-toggle"[^>]*>/)?.[0];
    assert.ok(toggle);
    assert.match(toggle, /aria-expanded="false"/);
    assert.match(toggle, /aria-controls="header-account-menu"/);
    assert.match(toggle, /aria-label="Abrir menú de cuenta"/);
    assert.match(html, /id="header-account-menu"/);
    assert.equal((mobileNav(html).match(/<a /g) ?? []).length, 4);
    assert.match(html, /Cerrar sesión/);

    const standardHeader = await header({ path: '/wishlist', active: 'wishlist' });
    assert.match(standardHeader, /src="\/logo\.png"/);
    assert.match(standardHeader, /class="mobile-menu-toggle"/);
});

test('expanded library menu exposes its accessible state and administrator account controls', async () => {
    const html = await header({
        libraryView: true,
        menuOpen: true,
        user: { id: 1, name: 'Administradora', is_admin: true },
    });
    assert.match(html, /aria-expanded="true"/);
    assert.match(html, /aria-label="Cerrar menú de cuenta"/);
    assert.match(html, /class="header-menu is-authenticated is-open"/);
    assert.match(html, /href="\/admin"/);
    assert.match(html, /Cerrar sesión/);
});

test('navigation closes the account menu and refreshes pending requests', () => {
    let refreshes = 0;
    const state = { menuOpen: true, refreshRequests() { refreshes++; } };
    Header.watch['$route.fullPath'].call(state);
    assert.equal(state.menuOpen, false);
    assert.equal(refreshes, 1);
});

test('messages is available in desktop navigation and the mobile account menu', async () => {
    const html = await header({ path: '/mensajes', active: 'messages', menuOpen: true });
    assert.match(html, /href="\/mensajes"/);
    assert.match(html, /mobile-messages-link is-active/);
    assert.doesNotMatch(mobileNav(html), /href="\/mensajes"/);
});
