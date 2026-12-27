'use strict';
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const make = () => ({ dataset: { light: 'Açık', dark: 'Koyu' }, style: { setProperty(k, v) { this[k] = v; } }, handlers: {}, addEventListener(e, f) { this.handlers[e] = f; } });
const els = { themeToggle: make(), fontInc: make(), fontDec: make(), progressBar: make(), articleContent: make() };
const attrs = {};
const stored = {};
vm.runInNewContext(fs.readFileSync(__dirname + '/../assets/js/frontend.js', 'utf8'), {
	document: { documentElement: { scrollHeight: 2000, setAttribute: (k, v) => { attrs[k] = v; }, getAttribute: (k) => attrs[k] }, getElementById: (id) => els[id], querySelector: () => null, querySelectorAll: () => [] },
	window: { innerHeight: 1000, scrollY: 500, addEventListener() {} },
	localStorage: { getItem: (k) => stored[k] || null, setItem: (k, v) => { stored[k] = v; } },
});

assert.strictEqual(attrs['data-theme'], 'light');
els.themeToggle.handlers.click();
assert.strictEqual(attrs['data-theme'], 'dark');
assert.strictEqual(stored['almanak-theme'], 'dark');
for (let i = 0; i < 10; i++) { els.fontInc.handlers.click(); }
assert.strictEqual(els.articleContent.style['--reading-size'], '1.27rem');
assert.strictEqual(els.progressBar.style.width, '50%');
console.log('  ok   theme, text size and progress bar');

// Lightbox test.
const keyHandlers = {};
const created = [];
const mkEl = (tag) => {
	const node = {
		tag,
		className: '',
		hidden: false,
		textContent: '',
		src: '',
		alt: '',
		style: {},
		children: [],
		handlers: {},
		setAttribute() {},
		appendChild(c) { this.children.push(c); return c; },
		addEventListener(e, f) { this.handlers[e] = f; },
	};
	created.push(node);
	return node;
};
const img1 = { src: 'https://example.org/1.jpg', alt: 'Bir', handlers: {}, addEventListener(e, f) { this.handlers[e] = f; } };
const img2 = { src: 'https://example.org/2.jpg', alt: 'İki', handlers: {}, addEventListener(e, f) { this.handlers[e] = f; } };
const figs = [
	{ querySelector: (s) => (s === 'img' ? img1 : { textContent: 'İlk foto' }) },
	{ querySelector: (s) => (s === 'img' ? img2 : { textContent: 'İkinci foto' }) },
];
const body = mkEl('body');
vm.runInNewContext(fs.readFileSync(__dirname + '/../assets/js/frontend.js', 'utf8'), {
	document: {
		body,
		documentElement: { scrollHeight: 1000, setAttribute() {}, getAttribute() { return 'light'; } },
		getElementById: () => null,
		querySelector: () => null,
		querySelectorAll: (sel) => (sel.includes('figure.wp-block-image') ? figs : []),
		createElement: mkEl,
		addEventListener(e, f) { keyHandlers[e] = f; },
	},
	window: { innerHeight: 1000, scrollY: 0, addEventListener() {} },
	localStorage: { getItem: () => null, setItem() {} },
});
img1.handlers.click();
const overlay = body.children[0];
assert.strictEqual(overlay.hidden, false);
assert.strictEqual(overlay.children[1].src, 'https://example.org/1.jpg');
keyHandlers.keydown({ key: 'ArrowRight' });
assert.strictEqual(overlay.children[1].src, 'https://example.org/2.jpg');
keyHandlers.keydown({ key: 'Escape' });
assert.strictEqual(overlay.hidden, true);
console.log('  ok   lightbox open, next and escape');
