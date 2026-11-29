import { execFileSync } from 'node:child_process';
import { mkdtemp, readFile, writeFile, mkdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

// Convierte el favicon vectorial existente en los tamaños requeridos para la instalación.
// No descarga imágenes ni modifica el dibujo del logo.
const browser = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const publicDirectory = fileURLToPath(new URL('../frontend/public/', import.meta.url));
const svg = await readFile(path.join(publicDirectory, 'favicon.svg'));
const temporaryDirectory = await mkdtemp(path.join(tmpdir(), 'circuteca-pwa-icons-'));
const htmlPath = path.join(temporaryDirectory, 'icons.html');
try {
    const html = `<!DOCTYPE html><html lang="es"><body><pre id="result"></pre><script>
    const image = new Image();
    image.onload = () => {
        const result = {};
        for (const [name, size, padding, opaque] of [
            ['icon-192.png', 192, 0, false], ['icon-512.png', 512, 0, false],
            ['icon-maskable-512.png', 512, .14, true], ['apple-touch-icon.png', 180, .04, true]
        ]) {
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = size;
            const context = canvas.getContext('2d');
            if (opaque) { context.fillStyle = '#4A5E2D'; context.fillRect(0, 0, size, size); }
            context.drawImage(image, size * padding, size * padding, size * (1 - padding * 2), size * (1 - padding * 2));
            result[name] = canvas.toDataURL('image/png').split(',')[1];
        }
        document.getElementById('result').textContent = JSON.stringify(result);
    };
    image.src = 'data:image/svg+xml;base64,${svg.toString('base64')}';
    </script></body></html>`;
    await writeFile(htmlPath, html);
    const output = execFileSync(browser, ['--headless', '--disable-gpu', '--disable-extensions',
        '--no-first-run', '--user-data-dir=' + path.join(temporaryDirectory, 'profile'),
        '--virtual-time-budget=3000', '--dump-dom', pathToFileURL(htmlPath).href],
    { encoding: 'utf8', windowsHide: true, timeout: 30000, maxBuffer: 2 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = output.match(/<pre id="result">(\{[^<]+\})<\/pre>/);
    if (!match) throw new Error('El navegador no pudo generar los íconos.');
    await mkdir(path.join(publicDirectory, 'icons'), { recursive: true });
    for (const [name, data] of Object.entries(JSON.parse(match[1]))) {
        await writeFile(path.join(publicDirectory, 'icons', name), Buffer.from(data, 'base64'));
        console.log('Generado: ' + name);
    }
} finally {
    // Solo se elimina el directorio temporal creado por esta ejecución.
    if (path.dirname(temporaryDirectory) === path.resolve(tmpdir())
        && path.basename(temporaryDirectory).startsWith('circuteca-pwa-icons-')) {
        await rm(temporaryDirectory, { recursive: true, force: true, maxRetries: 5, retryDelay: 300 });
    }
}
