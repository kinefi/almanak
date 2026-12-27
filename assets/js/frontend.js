(function () {
	'use strict';
	const root = document.documentElement;
	const byId = (id) => document.getElementById(id);
	const store = {
		get(key) { try { return localStorage.getItem(key); } catch (e) { return null; } },
		set(key, value) { try { localStorage.setItem(key, value); } catch (e) { /* private mode */ } },
	};

	const toggle = byId('themeToggle');
	function theme(name) {
		if (!toggle) { return; }
		root.setAttribute('data-theme', name);
		toggle.textContent = name === 'dark' ? '☀ ' + toggle.dataset.light : '☾ ' + toggle.dataset.dark;
	}
	theme(store.get('almanak-theme') === 'dark' ? 'dark' : 'light');
	toggle?.addEventListener('click', () => {
		const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
		theme(next);
		store.set('almanak-theme', next);
	});

	let size = 1.03;
	const resize = (step) => {
		const content = byId('articleContent');
		size = Math.min(1.27, Math.max(0.91, size + step));
		if (content) {
			content.style.setProperty('--reading-size', size.toFixed(2) + 'rem');
		}
	};
	byId('fontInc')?.addEventListener('click', () => resize(0.06));
	byId('fontDec')?.addEventListener('click', () => resize(-0.06));

	// Chart tabs.
	document.querySelectorAll('.chart-panel').forEach((panel) => {
		panel.querySelectorAll('.chart-tab').forEach((tab) => tab.addEventListener('click', () => {
			panel.querySelectorAll('.chart-tab').forEach((t) => t.classList.toggle('active', t === tab));
			panel.querySelectorAll('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== tab.dataset.tab; });
		}));
	});

	// Chronology and archive filters: a row per data attribute, plus the archive's search box.
	document.querySelectorAll('.almanak-filterable').forEach((box) => {
		const items = Array.from(box.querySelectorAll('.timeline-item, .archive-card'));
		const chosen = {};
		let query = '';
		const fold = (text) => text.toLocaleLowerCase('tr-TR');
		const apply = () => {
			let shown = 0;
			items.forEach((item) => {
				const visible = Object.keys(chosen).every((key) => !chosen[key] || (item.dataset[key] || '') === chosen[key])
					&& (!query || fold(item.textContent).includes(query));
				item.classList.toggle('hidden', !visible);
				shown += visible ? 1 : 0;
			});
			const counter = box.querySelector('.almanak-shown');
			if (counter) { counter.textContent = shown; }
		};
		box.querySelectorAll('.filter-row[data-filter]').forEach((row) => {
			row.querySelectorAll('button').forEach((button) => button.addEventListener('click', () => {
				chosen[row.dataset.filter] = button.dataset.value;
				row.querySelectorAll('button').forEach((b) => b.classList.toggle('active', b === button));
				apply();
			}));
		});
		const search = box.querySelector('input[type="search"]');
		if (search) { search.addEventListener('input', () => { query = fold(search.value.trim()); apply(); }); }
	});

	// In the site theme: keep the section menu below a header that stays on screen, on the page's own background.
	const menu = document.querySelector('.almanak-nav');
	if (menu) {
		let top = byId('wpadminbar') && getComputedStyle(byId('wpadminbar')).position === 'fixed' ? byId('wpadminbar').offsetHeight : 0;
		document.querySelectorAll('body header, body .site-header, body .wp-block-template-part > *').forEach((el) => {
			const style = getComputedStyle(el);
			if (!menu.closest('.almanak-embed').contains(el) && (style.position === 'fixed' || style.position === 'sticky') && el.offsetHeight < 240) {
				top = Math.max(top, (parseFloat(style.top) || 0) + el.offsetHeight);
			}
		});
		root.style.setProperty('--almanak-top', top + 'px');
		for (let el = menu; el; el = el.parentElement) {
			const colour = getComputedStyle(el).backgroundColor;
			if (colour !== 'transparent' && colour !== 'rgba(0, 0, 0, 0)' && el !== menu) {
				menu.style.setProperty('--almanak-surface', colour);
				break;
			}
		}
	}

	const links = Array.from(document.querySelectorAll('#tocList a'));
	const targets = links.map((a) => byId(decodeURIComponent(a.hash.slice(1)))).filter(Boolean);
	function onScroll() {
		const height = root.scrollHeight - window.innerHeight;
		const bar = byId('progressBar');
		if (bar) bar.style.width = (height > 0 ? Math.min(100, (window.scrollY / height) * 100) : 0) + '%';
		let current = targets[0] ? targets[0].id : '';
		targets.forEach((el) => { if (el.getBoundingClientRect().top <= 130) { current = el.id; } });
		links.forEach((a) => a.classList.toggle('active', decodeURIComponent(a.hash.slice(1)) === current));
	}
	window.addEventListener('scroll', onScroll, { passive: true });
	onScroll();

	// Lightbox for figure images inside almanac content.
	const figures = Array.from(document.querySelectorAll('.article-content figure.wp-block-image')).filter((f) => f.querySelector && f.querySelector('img'));
	if (figures.length && typeof document.createElement === 'function' && document.body) {
		let overlay = null;
		let lbImg = null;
		let lbCap = null;
		let lbCount = null;
		let index = 0;

		const show = (next) => {
			index = (next + figures.length) % figures.length;
			const fig = figures[index];
			const img = fig.querySelector('img');
			const cap = fig.querySelector('figcaption');
			lbImg.src = img.currentSrc || img.src;
			lbImg.alt = img.alt || '';
			lbCap.textContent = cap ? cap.textContent.trim() : (img.alt || '');
			lbCap.hidden = !lbCap.textContent;
			lbCount.textContent = (index + 1) + ' / ' + figures.length;
		};

		const close = () => {
			if (!overlay) { return; }
			overlay.hidden = true;
			document.body.style.overflow = '';
		};

		const open = (at) => {
			if (!overlay) {
				overlay = document.createElement('div');
				overlay.className = 'almanak-lightbox';
				overlay.setAttribute('role', 'dialog');
				overlay.setAttribute('aria-modal', 'true');
				const bar = document.createElement('div');
				bar.className = 'almanak-lb-bar';
				lbCount = document.createElement('span');
				const nav = document.createElement('div');
				nav.className = 'almanak-lb-nav';
				const mkBtn = (label, fn) => {
					const b = document.createElement('button');
					b.type = 'button';
					b.textContent = label;
					b.addEventListener('click', fn);
					return b;
				};
				if (figures.length > 1) {
					nav.appendChild(mkBtn('←', () => show(index - 1)));
					nav.appendChild(mkBtn('→', () => show(index + 1)));
				}
				nav.appendChild(mkBtn('✕', close));
				bar.appendChild(lbCount);
				bar.appendChild(nav);
				lbImg = document.createElement('img');
				lbImg.className = 'almanak-lb-img';
				lbCap = document.createElement('div');
				lbCap.className = 'almanak-lb-cap';
				overlay.appendChild(bar);
				overlay.appendChild(lbImg);
				overlay.appendChild(lbCap);
				overlay.addEventListener('click', (e) => { if (e.target === overlay) { close(); } });
				document.body.appendChild(overlay);
				document.addEventListener('keydown', (e) => {
					if (!overlay || overlay.hidden) { return; }
					if (e.key === 'Escape') { close(); }
					else if (e.key === 'ArrowLeft' && figures.length > 1) { show(index - 1); }
					else if (e.key === 'ArrowRight' && figures.length > 1) { show(index + 1); }
				});
			}
			show(at);
			overlay.hidden = false;
			document.body.style.overflow = 'hidden';
		};

		figures.forEach((fig, i) => {
			const img = fig.querySelector('img');
			img.addEventListener('click', () => open(i));
		});
	}
}());
