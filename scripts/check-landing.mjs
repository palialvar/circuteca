import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rm, mkdir, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

const origin = process.env.LANDING_REVIEW_URL ?? 'http://127.0.0.1:5173';
const browser = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const profile = await mkdtemp(path.join(tmpdir(), 'circuteca-landing-review-'));
const child = spawn(browser, ['--headless', '--disable-gpu', '--disable-extensions', '--no-first-run',
    '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true, stdio: 'ignore' });
const outputDirectory = new URL('../storage/app/private/ui-review/', import.meta.url);
let socket;
try {
    let port;
    for (let attempt = 0; attempt < 100; attempt++) {
        try { port = (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]; break; }
        catch { await new Promise((resolve) => setTimeout(resolve, 100)); }
    }
    assert.ok(port);
    const target = await (await fetch('http://127.0.0.1:' + port + '/json/new?about:blank', { method: 'PUT' })).json();
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let id = 0;
    const pending = new Map();
    const errors = [];
    socket.onmessage = ({ data }) => {
        const message = JSON.parse(data);
        if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
        const request = pending.get(message.id);
        if (!request) return;
        clearTimeout(request.timer);
        pending.delete(message.id);
        if (message.error) request.reject(new Error(JSON.stringify(message.error)));
        else request.resolve(message.result);
    };
    function command(method, params = {}) {
        return new Promise((resolve, reject) => {
            const requestId = ++id;
            const timer = setTimeout(() => { pending.delete(requestId); reject(new Error('Tiempo agotado: ' + method)); }, 20000);
            pending.set(requestId, { resolve, reject, timer });
            socket.send(JSON.stringify({ id: requestId, method, params }));
        });
    }
    async function evaluate(expression) {
        const result = await command('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    }
    async function ready() {
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate("!!document.querySelector('.about-page') && document.readyState === 'complete'")) break;
            await new Promise((resolve) => setTimeout(resolve, 100));
        }
        await evaluate(`(async () => {
            document.querySelectorAll('img').forEach(image => image.loading = 'eager');
            await Promise.all([...document.images].map(image => image.decode().catch(() => {})));
            await document.fonts.ready;
        })()`);
    }
    await command('Page.enable');
    await command('Runtime.enable');
    await mkdir(outputDirectory, { recursive: true });

    for (const [name, width, height] of [['desktop', 1440, 1000], ['wide-desktop', 1920, 1080], ['medium-desktop', 1280, 900], ['small-desktop', 1024, 900], ['tablet', 768, 1024], ['mobile', 412, 900], ['android', 360, 800]]) {
        await command('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 992 });
        await command('Page.navigate', { url: origin + '/conoce-circuteca' });
        await ready();
        const review = await evaluate(`(() => {
            const box = element => { const r = element.getBoundingClientRect(); return { x: r.x, y: r.y, width: r.width, height: r.height }; };
            return { width: document.documentElement.clientWidth, documentWidth: document.documentElement.scrollWidth,
                fontAvailable: document.fonts.check('600 20px "Nunito Sans"'),
                height: document.documentElement.scrollHeight, heading: document.querySelector('h1').textContent,
                hero: { phone: box(document.querySelector('.hero-phone')), title: box(document.querySelector('.landing-hero h1')), description: box(document.querySelector('.hero-description')) },
                images: [...document.images].map(image => ({ source: image.getAttribute('src'), current: image.currentSrc, loaded: image.naturalWidth > 0, ...box(image) })),
                sections: [...document.querySelectorAll('.landing-hero, .landing-feature, .landing-gifts, .landing-subscription, .landing-footer')].map(element => ({name:element.id || element.className,...box(element)})) };
        })()`);
        assert.equal(review.documentWidth, review.width, 'No debe haber desplazamiento horizontal en ' + name);
        assert.ok(review.images.every((image) => image.loaded), 'Todas las imágenes deben cargar.');
        if (width >= 992) {
            for (const label of ['title', 'description']) {
                assert.ok(review.hero[label].x + review.hero[label].width <= review.hero.phone.x - 24,
                    'El texto del masthead debe quedar separado del celular en ' + name);
            }
        }
        assert.ok(await evaluate("document.querySelector('.gift-steps li:nth-child(2) img').getAttribute('src') === '/regalo-unmarked.png'"));
        const screenshot = await command('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true,
            clip: { x: 0, y: 0, width, height: review.height, scale: 1 } });
        await writeFile(new URL('landing-' + name + '.png', outputDirectory), Buffer.from(screenshot.data, 'base64'));
        await writeFile(new URL('landing-' + name + '.json', outputDirectory), JSON.stringify(review, null, 2));
        console.log(name + ': ' + width + 'px, alto ' + review.height + 'px; imágenes correctas y sin desborde.');
        if (name === 'mobile') {
            await evaluate("document.querySelector('.mobile-menu-toggle').click()");
            assert.ok(await evaluate("document.querySelector('.mobile-menu-toggle').getAttribute('aria-expanded') === 'true'"));
            assert.ok(await evaluate("document.querySelector('[data-section=about]').getBoundingClientRect().height > 0"));
        }
    }

    await evaluate("document.querySelector('.subscribe-button').click()");
    assert.ok(await evaluate("document.querySelector('dialog').open && document.querySelector('dialog h2').textContent === 'Próximamente'"));
    await evaluate("document.querySelector('dialog button').click()");
    const oldOrder = await evaluate("[...document.querySelectorAll('.partner-card h3')].map(element=>element.textContent).join(',')");
    await evaluate("document.querySelector('.partner-arrow.next').click()");
    const newOrder = await evaluate("[...document.querySelectorAll('.partner-card h3')].map(element=>element.textContent).join(',')");
    assert.notEqual(oldOrder, newOrder);
    await evaluate("document.querySelector('.library-demo a.btn').click()");
    for (let attempt = 0; attempt < 50; attempt++) {
        if (await evaluate("location.pathname === '/login'")) break;
        await new Promise((resolve) => setTimeout(resolve, 100));
    }
    assert.ok(await evaluate("location.pathname === '/login' && new URLSearchParams(location.search).get('redirect') === '/biblioteca/carga-manual'"));
    assert.deepEqual(errors, []);
    console.log('Menú móvil, carrusel, aviso de suscripción y protección de carga manual: correctos.');
} finally {
    socket?.close();
    child.kill();
    await new Promise((resolve) => setTimeout(resolve, 500));
    if (path.dirname(profile) === path.resolve(tmpdir()) && path.basename(profile).startsWith('circuteca-landing-review-')) {
        await rm(profile, { recursive: true, force: true, maxRetries: 6, retryDelay: 300 });
    }
}
