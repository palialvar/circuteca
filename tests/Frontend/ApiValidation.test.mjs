import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const source = await readFile(new URL('../../resources/js/api.js', import.meta.url), 'utf8');

async function client(t, status, body) {
    const previousDocument = globalThis.document;
    const previousFetch = globalThis.fetch;
    globalThis.document = { querySelector: () => null };
    globalThis.fetch = async () => new Response(JSON.stringify(body), {
        status, headers: { 'Content-Type': 'application/json' },
    });
    t.after(() => {
        if (previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;
        globalThis.fetch = previousFetch;
    });
    return (await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'))).api;
}

test('registration validation uses a Spanish summary and preserves every field error', async (t) => {
    const errors = {
        name: ['El nombre es obligatorio.'],
        email: ['El email es obligatorio.'],
        password: ['La contraseña es obligatoria.'],
    };
    const api = await client(t, 422, { message: 'El nombre es obligatorio. (and 2 more errors)', errors });
    await assert.rejects(api('/register', 'POST', {}), (error) => {
        assert.equal(error.status, 422);
        assert.equal(error.message, 'Revisá los campos marcados y corregí los datos ingresados.');
        assert.deepEqual(error.errors, errors);
        return true;
    });
});

test('validation without field errors preserves the server explanation', async (t) => {
    const api = await client(t, 422, { message: 'No se puede realizar esta operación.' });
    await assert.rejects(api('/library', 'POST', {}), {
        message: 'No se puede realizar esta operación.', status: 422,
    });
});

test('duplicate confirmation keeps its message and field information', async (t) => {
    const errors = { confirm_duplicate: ['Ya tenés este libro.'] };
    const api = await client(t, 409, { message: 'Confirmá si querés agregar otro ejemplar.', errors });
    await assert.rejects(api('/library', 'POST', {}), (error) => {
        assert.equal(error.status, 409);
        assert.equal(error.message, 'Confirmá si querés agregar otro ejemplar.');
        assert.deepEqual(error.errors, errors);
        return true;
    });
});
