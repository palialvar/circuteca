// Verifica la interfaz compilada con respuestas de API simuladas, sin modificar cuentas reales.
import assert from 'node:assert/strict';
import http from 'node:http';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

const root = path.resolve('dist');
const people = [
    { id: 2, name: 'Ana', is_active: true, in_circle: false, photo_url: null },
    { id: 3, name: 'Bruno', is_active: true, in_circle: false, photo_url: null },
];
const chats = people.map((person, index) => ({ id: index + 1, person, last_message: { body: 'Hola! No todavía, pero próximamente esperamos novedades. '.repeat(10) }, updated_at: new Date().toISOString() }));
const messages = Array.from({ length: 65 }, (_, index) => ({ id: index + 1, sender_id: index % 2 ? 1 : 2, body: 'Mensaje ' + (index + 1), created_at: new Date().toISOString() }));
let failNextSend = false;
let giftRequested = false;
const server = http.createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname.startsWith('/api/')) {
            const chunks = [];
            for await (const chunk of request) chunks.push(chunk);
            const raw = Buffer.concat(chunks);
            const multipart = request.headers['content-type']?.startsWith('multipart/form-data');
            const input = multipart
                ? Object.fromEntries(await new Response(raw, { headers: { 'Content-Type': request.headers['content-type'] } }).formData())
                : raw.length ? JSON.parse(raw.toString()) : {};
            let result = { items: [], page: 1, last_page: 1 };
            let status = 200;
            if (url.pathname === '/api/me') result = { user: { id: 1, name: 'Lectora', is_admin: false }, csrf_token: 'fixture' };
            else if (url.pathname === '/api/conversations/support') {
                const support = { id: 3, person: { id: 4, name: 'Soporte Circuteca', is_active: true, in_circle: false, photo_url: null }, last_message: null, updated_at: new Date().toISOString() };
                if (!chats.some(chat => chat.id === support.id)) chats.push(support);
                result = { conversation: support };
            }
            else if (url.pathname === '/api/library') result = {
                items: ['not_offered', 'available_for_loan', 'available_for_loan_and_gift'].map((availability_status, index) => ({
                    id: index + 1, reading_status: 'read', availability_status, rating: 4.5,
                    book: { id: index + 1, title: 'El señor de los anillos: La comunidad del anillo', authors: ['J. R. R. Tolkien'], thumbnail: '/no-cover.png' },
                })),
                page: 1, last_page: 1, total: 3, filter_options: { authors: [], genres: [], has_without_genre: false },
            };
            else if (url.pathname === '/api/wishlist') result = Array.from({ length: 5 }, (_, index) => ({
                id: 20 + index,
                book: { id: 20 + index, title: 'Lectura pendiente ' + (index + 1), authors: ['Autora'], thumbnail: '/no-cover.png' },
            }));
            else if (url.pathname === '/api/public/gifts') result = {
                items: [{ id: 50, book: { id: 50, title: 'Un libro para regalar', authors: ['Autora'], thumbnail: '/no-cover.png' },
                    owner: { id: 2, name: 'Ana', city: 'Buenos Aires' }, is_reserved: giftRequested, requested_by_viewer: giftRequested }],
                page: Number(url.searchParams.get('page') || 1), last_page: 2, total: 2,
            };
            else if (url.pathname === '/api/users/search') result = { items: people, page: 1, last_page: 1 };
            else if (url.pathname === '/api/library/50/requests' && request.method === 'POST') {
                giftRequested = true;
                result = { request: { id: 1, status: 'pending' }, message: 'Solicitud enviada.' };
            }
            else if (url.pathname === '/api/conversations' && request.method === 'POST') result = { conversation: chats.find(chat => chat.person.id === input.user_id) };
            else if (url.pathname === '/api/conversations') result = { items: chats, page: 1, last_page: 1 };
            else if (/\/conversations\/\d+\/messages$/.test(url.pathname)) {
                const chat = chats.find(chat => chat.id === Number(url.pathname.split('/')[3]));
                if (request.method === 'POST') {
                    if (failNextSend) { failNextSend = false; status = 503; result = { message: 'Error simulado de conexión.' }; }
                    else {
                        const message = { id: messages.length + 1, sender_id: 1, body: input.body, image_url: input.image ? '/api/messages/fixture/image' : null, created_at: new Date().toISOString() };
                        messages.push(message);
                        result = { message };
                    }
                } else {
                    let items = chat.id === 1 ? messages : [];
                    const before = Number(url.searchParams.get('before_id'));
                    const after = url.searchParams.get('after_id');
                    if (before) items = items.filter(message => message.id < before);
                    if (after !== null) items = items.filter(message => message.id > Number(after));
                    result = { conversation: chat, items: after !== null ? items.slice(0, 50) : items.slice(-50), has_more: items.length > 50 };
                }
            }
            if (url.pathname === '/api/messages/fixture/image') {
                response.writeHead(200, { 'Content-Type': 'image/png', 'Cache-Control': 'private, no-store' });
                response.end(Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aNI8AAAAASUVORK5CYII=', 'base64'));
                return;
            }
            response.writeHead(status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
            response.end(JSON.stringify(result));
            return;
        }
        let file = path.resolve(root, '.' + decodeURIComponent(url.pathname));
        if (!file.startsWith(root + path.sep)) file = path.join(root, 'index.html');
        let body;
        try { body = await readFile(file); } catch { file = path.join(root, 'index.html'); body = await readFile(file); }
        const mime = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.woff2': 'font/woff2', '.svg': 'image/svg+xml' };
        response.writeHead(200, { 'Content-Type': mime[path.extname(file)] ?? 'application/octet-stream' });
        response.end(body);
    } catch (error) { response.writeHead(500); response.end(error.message); }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = 'http://127.0.0.1:' + server.address().port;
const profile = await mkdtemp(path.join(tmpdir(), 'circuteca-messages-review-'));
const browser = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless', '--disable-gpu', '--disable-extensions', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true, stdio: 'ignore' });
let socket;
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
try {
    let port;
    for (let index = 0; index < 100; index++) {
        try { port = (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]; break; } catch { await pause(100); }
    }
    assert.ok(port, 'Chrome debe iniciar.');
    const target = await (await fetch(`http://127.0.0.1:${port}/json/new?about:blank`, { method: 'PUT' })).json();
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let id = 0;
    const pending = new Map();
    const errors = [];
    socket.onmessage = ({ data }) => {
        const message = JSON.parse(data);
        if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
        const entry = pending.get(message.id);
        if (!entry) return;
        pending.delete(message.id);
        clearTimeout(entry.timer);
        message.error ? entry.reject(new Error(JSON.stringify(message.error))) : entry.resolve(message.result);
    };
    function command(method, params = {}) {
        return new Promise((resolve, reject) => {
            const requestId = ++id;
            const timer = setTimeout(() => reject(new Error(method + ': tiempo agotado')), 15000);
            pending.set(requestId, { resolve, reject, timer });
            socket.send(JSON.stringify({ id: requestId, method, params }));
        });
    }
    async function evaluate(expression) {
        const result = await command('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    }
    async function until(expression) {
        for (let index = 0; index < 100; index++) { if (await evaluate(expression)) return; await pause(75); }
        throw new Error('No se cumplió: ' + expression);
    }
    await command('Page.enable');
    await command('Runtime.enable');
    const selectImage = "(() => { const bytes=Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aNI8AAAAASUVORK5CYII='), c=>c.charCodeAt(0)); const transfer=new DataTransfer(); transfer.items.add(new File([bytes],'foto.png',{type:'image/png'})); const input=document.querySelector('input[type=file]'); input.files=transfer.files; input.dispatchEvent(new Event('change',{bubbles:true})); })()";
    const output = path.resolve('storage/app/private/ui-review');
    await mkdir(output, { recursive: true });
    for (const width of [1440, 1024, 768, 440, 360]) {
        await command('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 768 });
        await command('Page.navigate', { url: origin + '/mensajes' });
        await until("document.querySelectorAll('[aria-label=\"Conversaciones recientes\"] .chat-option').length === 2");
        if (width === 1440) console.log('Tipografía de la nav:', await evaluate("[...document.querySelectorAll('.global-nav [data-section]')].map(el=>{ const s=getComputedStyle(el.querySelector('.nav-link-label')); return {text:el.textContent.trim(),size:s.fontSize,weight:s.fontWeight,font:s.fontFamily}; })"));
        assert.equal(await evaluate('document.documentElement.scrollWidth'), await evaluate('document.documentElement.clientWidth'), 'Sin desborde horizontal: ' + width);
        const previewLayout = await evaluate(`(() => {
            const sidebar = document.querySelector('.sidebar-scroll');
            const preview = sidebar.querySelector('.preview-text');
            const style = getComputedStyle(preview);
            return { noOverflow: sidebar.scrollWidth <= sidebar.clientWidth,
                clipped: preview.scrollWidth > preview.clientWidth,
                ellipsis: style.textOverflow === 'ellipsis' && style.whiteSpace === 'nowrap' && style.overflow === 'hidden' };
        })()`);
        assert.ok(previewLayout.noOverflow && previewLayout.clipped && previewLayout.ellipsis, 'Vista previa larga con puntos suspensivos y sin scroll horizontal: ' + width);
        if (width >= 992) {
            const alignment = await evaluate("(() => { const heading=document.querySelector('h1').getBoundingClientRect(); const logo=document.querySelector('.brand-link').getBoundingClientRect(); const account=document.querySelector('.header-account').getBoundingClientRect(); const main=document.querySelector('main'); const rect=main.getBoundingClientRect(); return {left:Math.abs(heading.left-logo.left),right:Math.abs(account.right-(rect.right-parseFloat(getComputedStyle(main).paddingRight)))}; })()");
            assert.ok(alignment.left < 1 && alignment.right < 1, 'Nav y contenido alineados en ambos extremos: ' + width);
        }
        await evaluate("document.querySelector('[aria-label=\"Conversaciones recientes\"] .chat-option').click()");
        await until("document.querySelectorAll('.message-bubble').length === 50");
        await evaluate("document.querySelector('.older-button').click()");
        await until("document.querySelectorAll('.message-bubble').length === 65");
        const composerVisible = await evaluate("(() => { const r=document.querySelector('.message-composer').getBoundingClientRect(); return r.height > 0 && r.right <= innerWidth; })()");
        assert.ok(composerVisible, 'Formulario accesible: ' + width);
        assert.ok(await evaluate("document.querySelector('.conversation-thread').getBoundingClientRect().right <= document.querySelector('main').getBoundingClientRect().right"), 'El panel debe quedar dentro del contenido: ' + width);
        assert.ok(await evaluate('document.documentElement.scrollHeight < 1800'), 'El historial debe desplazarse dentro del panel: ' + width);
        await evaluate(selectImage);
        await until("document.querySelector('.attachment-preview img')?.complete");
        assert.ok(await evaluate("(() => { const button=document.querySelector('.message-composer button[type=submit]'); const panel=document.querySelector('.conversation-thread').getBoundingClientRect(); const box=button.getBoundingClientRect(); return box.bottom <= panel.bottom && box.right <= panel.right; })()"), 'Enviar sigue accesible con vista previa: ' + width);
        await evaluate("document.querySelector('.attachment-preview button').click()");
        await until("!document.querySelector('.attachment-preview')");
        const shot = await command('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(path.join(output, 'messages-' + width + '.png'), Buffer.from(shot.data, 'base64'));
        if (width < 768) {
            await evaluate("document.querySelector('.back-button').click()");
            await until("getComputedStyle(document.querySelector('.conversation-sidebar')).display !== 'none'");
            await evaluate("document.querySelector('[aria-label=\"Conversaciones recientes\"] .chat-option').click()");
            await until("document.querySelectorAll('.message-bubble').length === 50");
        }
        console.log(width + 'px: historial, paginación, navegación y ancho correctos.');
    }
    await evaluate("document.querySelector('textarea').value='Hola desde la prueba'; document.querySelector('textarea').dispatchEvent(new Event('input',{bubbles:true}))");
    failNextSend = true;
    await evaluate("document.querySelector('.message-composer form, form.message-composer').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))");
    await until("document.body.textContent.includes('No pudimos completar la operación. Probá más tarde.')");
    assert.equal(await evaluate("document.querySelector('textarea').value"), 'Hola desde la prueba');
    await evaluate("document.querySelector('.message-composer form, form.message-composer').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))");
    await until("[...document.querySelectorAll('.message-bubble p')].some(p=>p.textContent==='Hola desde la prueba')");
    assert.equal(await evaluate("document.querySelector('textarea').value"), '');
    await evaluate("[...document.querySelectorAll('.messages-heading button')].find(button=>button.textContent.includes('Reportar Problema')).click()");
    await until("document.querySelector('#conversation-heading')?.textContent.includes('Soporte Circuteca') && !document.querySelector('textarea').disabled");
    assert.equal(messages.length, 66, 'Abrir soporte no debe enviar mensajes automáticamente.');
    await evaluate(selectImage);
    await until("!!document.querySelector('.attachment-preview')");
    failNextSend = true;
    await evaluate("document.querySelector('form.message-composer').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))");
    await until("!!document.querySelector('#chat-message-error')");
    assert.ok(await evaluate("!!document.querySelector('.attachment-preview')"), 'El error conserva el adjunto para reintentar.');
    await evaluate("document.querySelector('form.message-composer').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))");
    await until("!!document.querySelector('.chat-image img') && !document.querySelector('.attachment-preview')");
    assert.equal(messages.at(-1).body, '', 'Se puede enviar una imagen sin texto.');
    console.log('Adjuntos: vista previa y quitar en todos los anchos; envío sin texto y reintento correctos.');
    for (const width of [1440, 1024, 440, 360]) {
        await command('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 768 });
        await command('Page.navigate', { url: origin + '/biblioteca' });
        await until("!!document.querySelector('.scan-isbn-button:not(:disabled)') && location.pathname === '/biblioteca'");
        await pause(250);
        await until("document.querySelectorAll('.library-book-card').length === 3");
        await evaluate("document.querySelector('.library-book-card .remove-button').click()");
        await until("document.querySelector('.remove-book-dialog')?.open");
        assert.ok(await evaluate("document.querySelector('.remove-book-dialog').textContent.includes('Tu Biblioteca')"));
        await evaluate("document.querySelector('.remove-book-dialog').dispatchEvent(new Event('cancel', {cancelable:true}))");
        await until("!document.querySelector('.remove-book-dialog')");
        assert.equal(await evaluate("document.querySelectorAll('.library-book-card').length"), 3, 'Cancelar conserva el libro.');
        assert.equal(await evaluate("document.querySelectorAll('.gift-button').length"), 0, 'Regalo se ofrece desde Estado.');
        assert.ok(await evaluate("[...document.querySelectorAll('.library-book-card .wrapping-status-select')].every(el => { const r=el.getBoundingClientRect(); const c=el.closest('.library-book-card').getBoundingClientRect(); return r.left >= c.left && r.right <= c.right; })"), 'Los selectores quedan dentro de la card.');
        await evaluate("document.querySelector('.availability-control .status-trigger').click()");
        await until("!!document.querySelector('.status-options')");
        assert.equal(await evaluate("document.querySelectorAll('.status-options [role=option] img').length"), 7, 'Cada estado muestra su ícono.');
        assert.ok(await evaluate("(() => { const r=document.querySelector('.status-options').getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.bottom <= innerHeight; })()"), 'Las opciones no desbordan la pantalla.');
        const menuShot = await command('Page.captureScreenshot', { format: 'png' });
        await writeFile(path.join(output, 'library-status-menu-' + width + '.png'), Buffer.from(menuShot.data, 'base64'));
        await evaluate("document.querySelector('.availability-control .status-trigger').dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true,cancelable:true}))");
        assert.ok(await evaluate("document.querySelector('.status-options [data-index=\"1\"]').classList.contains('is-highlighted')"), 'Las flechas recorren los estados.');
        await evaluate("document.querySelector('.availability-control .status-trigger').dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true,cancelable:true}))");
        await until("!document.querySelector('.status-options')");
        for (const [selector, count] of [['.reading-control .status-trigger', 3], ['.rating-control .status-trigger', 12]]) {
            await evaluate(`document.querySelector('${selector}').click()`);
            await until("!!document.querySelector('.status-options')");
            assert.equal(await evaluate("document.querySelectorAll('.status-options [role=option] img').length"), count);
            await evaluate(`document.querySelector('${selector}').dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true,cancelable:true}))`);
            await until("!document.querySelector('.status-options')");
        }
        const cardShot = await command('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(path.join(output, 'library-controls-' + width + '.png'), Buffer.from(cardShot.data, 'base64'));
        if (width < 768) {
            await evaluate("document.querySelector('.add-book-mobile').click()");
            await until("document.querySelector('#add-book-dialog').open");
            await until("!!document.querySelector('#add-book-dialog .scan-isbn-button:not(:disabled)')");
        }
        await evaluate("navigator.mediaDevices.getUserMedia = async () => { throw new DOMException('Prueba sin cámara', 'NotAllowedError'); }; document.querySelector('.scan-isbn-button').click()");
        await until("document.querySelector('.isbn-scanner-dialog').open && document.querySelector('.isbn-scanner-dialog [role=alert]')?.textContent.includes('permiso')");
        assert.ok(await evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth'), 'El escáner no desborda horizontalmente.');
        await command('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await command('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await until("!document.querySelector('.isbn-scanner-dialog').open");
        if (width < 768) assert.ok(await evaluate("document.querySelector('#add-book-dialog').open"), 'Escape solo cierra el escáner, conservando Agregar un libro.');
        console.log(width + 'px: escáner abre, informa permisos y cierra correctamente.');
    }
    for (const width of [1440, 1024, 440, 360]) {
        await command('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 768 });
        await command('Page.navigate', { url: origin + '/wishlist' });
        await until("document.querySelectorAll('.wishlist-list > li').length === 5 && document.querySelectorAll('.wishlist-gifts .gift-row').length === 1");
        await pause(300);
        const layout = await evaluate(`(() => {
            const area = document.querySelector('.library-scroll-area');
            const rows = [...document.querySelectorAll('.wishlist-list > li')];
            const bounds = area.getBoundingClientRect();
            const third = rows[2].getBoundingClientRect();
            const first = rows[0].getBoundingClientRect();
            const search = document.querySelector('.wishlist-gifts .catalog-search').getBoundingClientRect();
            const results = document.querySelector('.wishlist-gifts .catalog-results').getBoundingClientRect();
            const wishCard = document.querySelector('.wishlist-book-card').getBoundingClientRect();
            const giftCard = document.querySelector('.wishlist-gifts .gift-row').getBoundingClientRect();
            area.scrollTop = area.scrollHeight;
            return { height: bounds.height, threeRows: third.bottom - first.top,
                cardsAligned: Math.abs(wishCard.left - giftCard.left) <= 1 && Math.abs(wishCard.width - giftCard.width) <= 1,
                cardsCentered: Math.abs((wishCard.left + wishCard.right) / 2 - (bounds.left + bounds.right) / 2) <= 1,
                cardBounds: { wish: [wishCard.left, wishCard.width], gift: [giftCard.left, giftCard.width], area: [bounds.left, bounds.width] },
                scrolls: area.scrollTop > 0, lastVisible: rows[4].getBoundingClientRect().bottom <= bounds.bottom + 1,
                searchRight: search.left > results.right, searchAbove: search.bottom <= results.top,
                noOverflow: document.documentElement.scrollWidth <= document.documentElement.clientWidth };
        })()`);
        assert.ok(Math.abs(layout.height - layout.threeRows) <= 2, 'Wishlist muestra tres libros completos: ' + width);
        assert.ok(layout.scrolls && layout.lastVisible, 'El scroll permite llegar al último libro: ' + width);
        assert.ok(width >= 992 ? layout.searchRight : layout.searchAbove, 'Catálogo y búsqueda responden al ancho: ' + width);
        assert.ok(layout.noOverflow, 'Wishlist sin desborde horizontal: ' + width);
        if (width < 992) assert.ok(layout.cardsAligned && layout.cardsCentered, 'Cards de Wishlist y regalos centradas y del mismo ancho: ' + width + JSON.stringify(layout.cardBounds));
        const screenshot = await command('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(path.join(output, 'wishlist-gifts-' + width + '.png'), Buffer.from(screenshot.data, 'base64'));
        console.log(width + 'px: Wishlist con tres libros visibles, scroll y catálogo con búsqueda correctos.');
    }
    assert.equal(await evaluate("document.querySelector('.wishlist-gifts a[href^=\"/mensajes?user=2\"]')"), null,
        'No se ofrece el chat antes de solicitar el regalo.');
    await evaluate("document.querySelector('.wishlist-gifts .gift-actions button').click()");
    await until("document.querySelector('.wishlist-gifts a[href^=\"/mensajes?user=2\"]') !== null");
    await command('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await pause(300);
    assert.ok(await evaluate(`(() => {
        const state = document.querySelector('.wishlist-gifts .gift-reserved').getBoundingClientRect();
        const link = document.querySelector('.wishlist-gifts .gift-actions a').getBoundingClientRect();
        return link.left >= state.right && Math.abs((link.top + link.height / 2) - (state.top + state.height / 2)) < 2;
    })()`), 'En desktop el chat está a la derecha de Tu reserva.');
    const messageCount = messages.length;
    const expectedDraft = 'Hola! Te escribo porque me interesa el libro Un libro para regalar';
    for (const width of [1440, 360]) {
        await command('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 768 });
        for (const route of ['/', '/wishlist']) {
            await command('Page.navigate', { url: origin + route });
            await until("document.querySelector('.gift-actions a[href^=\"/mensajes?user=2\"]') !== null");
            assert.equal(await evaluate("new URL(document.querySelector('.gift-actions a').href).searchParams.get('book')"), 'Un libro para regalar');
            await evaluate("document.querySelector('.gift-actions a').click()");
            await until("document.querySelector('.conversation-header h2')?.textContent.includes('Ana') && document.querySelector('#chat-message')?.value.startsWith('Hola!')");
            assert.equal(await evaluate("document.querySelector('#chat-message').value"), expectedDraft);
            assert.equal(messages.length, messageCount, 'Abrir el chat prepara el borrador sin enviarlo.');
            await evaluate("const input=document.querySelector('#chat-message'); input.value='Quisiera coordinar la entrega'; input.dispatchEvent(new Event('input',{bubbles:true}));");
            if (width < 768) await evaluate("document.querySelector('.back-button').click()");
            await evaluate("document.querySelectorAll('.chat-list[aria-label] .chat-option')[1].click()");
            await until("document.querySelector('.conversation-header h2')?.textContent.includes('Bruno')");
            if (width < 768) await evaluate("document.querySelector('.back-button').click()");
            await evaluate("document.querySelector('.chat-list[aria-label] .chat-option').click()");
            await until("document.querySelector('#chat-message')?.value === 'Quisiera coordinar la entrega'");
            assert.equal(messages.length, messageCount, 'Editar y cambiar de conversaci?n conserva el borrador sin enviarlo.');
            console.log(width + 'px: ' + route + ' abre el chat del propietario con el t?tulo, editable y sin env?o autom?tico.');
        }
    }
    assert.deepEqual(errors, []);
    console.log('Reportar Problema abre el chat de soporte sin enviar texto automáticamente.');
    console.log('Envío, conservación del borrador ante error y reintento correctos. Sin errores de JavaScript.');
} finally {
    socket?.close();
    browser.kill();
    server.closeAllConnections();
    await new Promise(resolve => server.close(resolve));
    await pause(400);
    const resolvedProfile = path.resolve(profile);
    if (resolvedProfile.startsWith(path.resolve(tmpdir()) + path.sep) && path.basename(resolvedProfile).startsWith('circuteca-messages-review-')) await rm(resolvedProfile, { recursive: true, force: true }).catch(() => {});
}
