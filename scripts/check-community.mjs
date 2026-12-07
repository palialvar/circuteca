// Revisa la interfaz compilada con datos ficticios y un Chrome aislado.
import assert from 'node:assert/strict';
import http from 'node:http';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rm, mkdir, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

let subscriber = true;
let admin = true;
let posts = [];
let comments = [];
let nextId = 1;
const root = path.resolve('dist');
const author = { id: 1, name: 'Lectora', photo_url: null };
const makePost = body => ({ id: nextId++, body, author, image_url: null, created_at: new Date().toISOString(), comments_count: 0, can_delete: true });
posts = Array.from({ length: 11 }, (_, i) => makePost('Una lectura ' + i)).reverse();
const server = http.createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname.startsWith('/api/')) {
            const chunks = [];
            for await (const chunk of request) chunks.push(chunk);
            const raw = Buffer.concat(chunks);
            const input = request.headers['content-type']?.startsWith('multipart/form-data')
                ? Object.fromEntries(await new Response(raw, { headers: { 'Content-Type': request.headers['content-type'] } }).formData())
                : raw.length ? JSON.parse(raw.toString()) : {};
            let result = { items: [], page: 1, last_page: 1, total: 0 };
            let status = 200;
            const page = Number(url.searchParams.get('page') || 1);
            if (url.pathname === '/api/me') result = { user: { ...author, is_admin: admin, is_subscriber: subscriber }, csrf_token: 'fixture' };
            else if (url.pathname === '/api/community/posts' && request.method === 'POST') {
                const post = makePost(input.body);
                if (input.image) post.image_url = '/no-cover.png';
                posts.unshift(post); result = { post }; status = 201;
            } else if (url.pathname === '/api/community/posts') result = { items: posts.slice((page - 1) * 10, page * 10), page, last_page: Math.max(1, Math.ceil(posts.length / 10)), total: posts.length };
            else if (/\/posts\/\d+\/comments$/.test(url.pathname)) {
                if (request.method === 'POST') { const comment = { id: nextId++, author, body: input.body, can_delete: true, created_at: new Date().toISOString() }; comments.unshift(comment); result = { comment }; status = 201; }
                else result = { items: comments, page: 1, last_page: 1, total: comments.length };
            } else if (/\/posts\/\d+$/.test(url.pathname) && request.method === 'DELETE') { posts = posts.filter(post => post.id !== Number(url.pathname.split('/').at(-1))); status = 204; }
            else if (/\/comments\/\d+$/.test(url.pathname) && request.method === 'DELETE') { comments = []; status = 204; }
            response.writeHead(status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
            response.end(status === 204 ? undefined : JSON.stringify(result)); return;
        }
        let file = path.resolve(root, '.' + decodeURIComponent(url.pathname));
        if (!file.startsWith(root + path.sep)) file = path.join(root, 'index.html');
        let body;
        try { body = await readFile(file); } catch { file = path.join(root, 'index.html'); body = await readFile(file); }
        const mime = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.woff2': 'font/woff2', '.svg': 'image/svg+xml' };
        response.writeHead(200, { 'Content-Type': mime[path.extname(file)] ?? 'application/octet-stream' }); response.end(body);
    } catch (error) { response.writeHead(500); response.end(error.message); }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = 'http://127.0.0.1:' + server.address().port;
const profile = await mkdtemp(path.join(tmpdir(), 'circuteca-community-review-'));
const browser = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless', '--disable-gpu', '--disable-extensions', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true, stdio: 'ignore' });
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
try {
    let port;
    for (let i = 0; i < 100; i++) { try { port = (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]; break; } catch { await pause(100); } }
    assert.ok(port, 'Chrome inició');
    const target = await (await fetch(`http://127.0.0.1:${port}/json/new?about:blank`, { method: 'PUT' })).json();
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let id = 0;
    const pending = new Map();
    const errors = [];
    socket.onmessage = event => { const data = JSON.parse(event.data); if (data.id) { const entry = pending.get(data.id); pending.delete(data.id); if (data.error) entry.reject(data.error); else entry.resolve(data.result); } else if (data.method === 'Runtime.exceptionThrown') errors.push(data.params.exceptionDetails.text); };
    const command = (method, params = {}) => new Promise((resolve, reject) => { const key = ++id; pending.set(key, { resolve, reject }); socket.send(JSON.stringify({ id: key, method, params })); });
    const evaluate = async expression => { const result = await command('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }); if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails)); return result.result.value; };
    async function until(expression) { for (let i = 0; i < 100; i++) { if (await evaluate(expression)) return; await pause(75); } throw new Error('No se cumplió: ' + expression); }
    await command('Page.enable'); await command('Runtime.enable');
    const output = path.resolve('storage/app/private/ui-review'); await mkdir(output, { recursive: true });
    for (const width of [1440, 1024, 768, 440, 360]) {
        await command('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 768 });
        await command('Page.navigate', { url: origin + '/comunidad' });
        await until("document.querySelectorAll('.community-post').length === 10");
        assert.equal(await evaluate('document.documentElement.scrollWidth'), await evaluate('document.documentElement.clientWidth'), 'Sin desborde a ' + width);
        if (width >= 992) {
            assert.equal(await evaluate("document.querySelector('.global-nav a[href=\"/admin\"]') === null"), true);
            assert.equal(await evaluate("getComputedStyle(document.querySelector('.header-admin-button')).backgroundColor"), 'rgb(74, 94, 45)');
            await evaluate("window.dispatchEvent(new Event('beforeinstallprompt'))");
            await until("!!document.querySelector('.header-install button')");
            assert.ok(await evaluate("document.querySelector('.header-admin-button').getBoundingClientRect().bottom <= document.querySelector('.header-install').getBoundingClientRect().top"), 'Administración encima de instalar');
        } else {
            await evaluate("document.querySelector('.mobile-menu-toggle').click()");
            assert.ok(await evaluate("document.querySelector('.mobile-community-link').getBoundingClientRect().height > 0"), 'Acceso móvil a Comunidad');
            await evaluate("document.querySelector('.mobile-menu-toggle').click()");
        }
        const shot = await command('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); await writeFile(path.join(output, `community-${width}.png`), Buffer.from(shot.data, 'base64'));
        console.log(width + 'px: navegación y ancho correctos.');
    }
    await evaluate("document.querySelector('[aria-label=\"Beneficio siguiente\"]').click()");
    await until("document.querySelector('.benefit-card h3').textContent === 'El Gato y la Caja'");
    await evaluate("document.querySelector('.post-form').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))");
    await until("document.querySelector('#community-body-error').textContent.includes('Escribí')");
    const setText = (selector, value) => evaluate(`document.querySelector(${JSON.stringify(selector)}).value=${JSON.stringify(value)};document.querySelector(${JSON.stringify(selector)}).dispatchEvent(new Event('input',{bubbles:true}))`);
    await setText('#community-body', 'Una publicación nueva');
    await evaluate("document.querySelector('.post-form').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))");
    await until("document.querySelector('.community-post .post-body').textContent === 'Una publicación nueva'");
    assert.equal(await evaluate("document.querySelector('#community-body').value"), '');
    await evaluate("document.querySelector('.post-actions button').click()");
    await until("document.querySelector('.comments textarea') !== null");
    await setText('.comments textarea', 'Mi comentario');
    await evaluate("document.querySelector('.comments form').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))");
    await until("document.querySelector('.comment p')?.textContent === 'Mi comentario'");
    await evaluate("document.querySelector('.comment button').click()");
    await until("document.querySelector('.comments .alert-warning') !== null");
    await evaluate("document.querySelector('.comments .alert-warning .btn-outline-danger').click()");
    await until("document.querySelectorAll('.comment').length === 0");
    subscriber = false; admin = false;
    await command('Page.navigate', { url: origin + '/comunidad' });
    await until("location.pathname === '/biblioteca'");
    assert.ok(await evaluate("document.querySelector('.global-nav a[href=\"/comunidad\"]') === null"));
    assert.deepEqual(errors, []);
    console.log('Beneficios, validación, publicación, comentarios, eliminación y guard de suscripción correctos.');
} finally {
    socket?.close(); browser.kill(); server.closeAllConnections(); await new Promise(resolve => server.close(resolve)); await pause(400);
    if (path.resolve(profile).startsWith(path.resolve(tmpdir()) + path.sep) && path.basename(profile).startsWith('circuteca-community-review-')) await rm(profile, { recursive: true, force: true }).catch(() => {});
}
