// Rides admin media preview URL helper (CodeQL 23). Run: node --test scripts/test/rides-media-url.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const { safeMediaUrl } = require(join(dirname(fileURLToPath(import.meta.url)), '../../rides/assets/media-url.js'));

test('https and http image URLs pass, normalized', () => {
	assert.equal(safeMediaUrl('https://aravaiparunning.com/wp-content/uploads/a.jpg'), 'https://aravaiparunning.com/wp-content/uploads/a.jpg');
	assert.equal(safeMediaUrl('  HTTP://Example.com/x.png '), 'http://example.com/x.png');
	assert.equal(safeMediaUrl('https://example.com/a b.jpg'), 'https://example.com/a%20b.jpg');
});

test('script and data schemes are refused', () => {
	assert.equal(safeMediaUrl('javascript:alert(1)'), '');
	assert.equal(safeMediaUrl('JaVaScRiPt:alert(1)'), '');
	assert.equal(safeMediaUrl('data:image/svg+xml,<svg onload=alert(1)>'), '');
	assert.equal(safeMediaUrl('//evil.example/x.png'), '');
});

test('quotes and angle brackets cannot reach HTML', () => {
	assert.equal(safeMediaUrl('https://"><img src=x onerror=alert(1)>'), '');
	const out = safeMediaUrl('https://example.com/a.jpg"><script>alert(1)</script>');
	assert.ok(!/[<>"]/.test(out), out);
});

test('garbage and non-strings are refused', () => {
	for (const v of ['', 'https://', 'not a url', 'ftp://example.com/a.jpg', null, undefined, 42, {}]) {
		assert.equal(safeMediaUrl(v), '', String(v));
	}
});

test('the old regex-only check let unsafe values through', () => {
	const oldCheck = (url) => /^https?:\/\//i.test(url);
	for (const v of ['https://"><img src=x onerror=alert(1)>', 'https://']) {
		assert.equal(oldCheck(v), true);
		assert.equal(safeMediaUrl(v), '');
	}
});
