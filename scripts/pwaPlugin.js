import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';

/** Genera el service worker con una caché diferente para cada versión publicada. */
export function pwaPlugin() {
    return {
        name: 'circuteca-pwa',
        apply: 'build',
        async generateBundle(_, bundle) {
            const publicFiles = ['/offline.html', '/favicon.svg', '/logo.png', '/icono-notif.png',
                '/icons/icon-192.png', '/icons/icon-512.png',
                '/icons/icon-maskable-512.png', '/icons/apple-touch-icon.png'];
            const staticFiles = [...publicFiles, ...Object.keys(bundle)
                .filter((file) => file.startsWith('assets/')).map((file) => '/' + file)].sort();
            const template = await readFile(new URL('../resources/js/pwa/service-worker.js', import.meta.url), 'utf8');
            const hash = createHash('sha256').update(template).update(JSON.stringify(staticFiles));
            for (const file of publicFiles) {
                hash.update(await readFile(new URL('../frontend/public' + file, import.meta.url)));
            }
            const source = template.replace('__PWA_CACHE_NAME__', 'circuteca-static-' + hash.digest('hex').slice(0, 16))
                .replace('__PWA_STATIC_FILES__', JSON.stringify(staticFiles));
            this.emitFile({ type: 'asset', fileName: 'service-worker.js', source });
        },
    };
}
