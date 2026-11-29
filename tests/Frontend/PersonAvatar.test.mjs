import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { compileComponent } from './helpers/compileComponent.mjs';

const source = await readFile(new URL('../../resources/js/components/PersonAvatar.vue', import.meta.url), 'utf8');
const code = compileComponent(source, 'person-avatar-test')
    .replaceAll('from "vue"', 'from ' + JSON.stringify(import.meta.resolve('vue')));
const { default: Avatar } = await import('data:text/javascript;base64,' + Buffer.from(code).toString('base64'));

test('people with a profile photo display its thumbnail instead of the placeholder', async () => {
    const html = await renderToString(createSSRApp(Avatar, { photoUrl: '/api/circle/2/photo' }));
    assert.match(html, /src="\/api\/circle\/2\/photo"/);
    assert.match(html, /class="person-photo"/);
    assert.doesNotMatch(html, /src="\/usuario\.png"/);
});

test('missing and failed profile photos use the user placeholder', async () => {
    const missing = await renderToString(createSSRApp(Avatar));
    assert.match(missing, /src="\/usuario\.png"/);
    const FailedAvatar = { extends: Avatar, data: () => ({ failed: true }) };
    const failed = await renderToString(createSSRApp(FailedAvatar, { photoUrl: '/photo-that-failed.jpg' }));
    assert.match(failed, /src="\/usuario\.png"/);
    assert.doesNotMatch(failed, /src="\/photo-that-failed\.jpg"/);
});
