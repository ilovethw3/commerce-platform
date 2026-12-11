/**
 * Commerce Core — Vanilla JS Wishlist & Product Comparison Controller
 */
(function () {
	'use strict';

	if (typeof window.cpCoreConfig === 'undefined') {
		return;
	}

	var cfg = window.cpCoreConfig;
	var LS_WISHLIST = 'cp_core_wishlist_v1';
	var LS_COMPARE = 'cp_core_compare_v1';

	function readStore(key, fallback) {
		try {
			var raw = window.localStorage.getItem(key);
			if (!raw) return fallback.slice();
			var parsed = JSON.parse(raw);
			return Array.isArray(parsed) ? parsed.map(Number).filter(Boolean) : fallback.slice();
		} catch (e) {
			return fallback.slice();
		}
	}

	function writeStore(key, ids) {
		try {
			window.localStorage.setItem(key, JSON.stringify(ids));
		} catch (e) {}
	}

	var wishlistIds = cfg.isLoggedIn && Array.isArray(cfg.wishlistIds)
		? cfg.wishlistIds.map(Number).filter(Boolean)
		: readStore(LS_WISHLIST, []);
	var compareIds = readStore(LS_COMPARE, []);

	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function buildRestUrl(path, ids) {
		var sep = '?';
		var url = cfg.restUrl + path + sep + 'ids=' + encodeURIComponent(ids.join(','));
		if (cfg.lang) {
			url += '&lang=' + encodeURIComponent(cfg.lang);
		}
		return url;
	}

	function syncButtons() {
		document.querySelectorAll('.cp-core-header-wishlist__badge').forEach(function (badge) {
			badge.textContent = String(wishlistIds.length);
			badge.hidden = wishlistIds.length === 0;
		});

		document.querySelectorAll('.cp-core-wishlist-toggle').forEach(function (btn) {
			var pid = Number(btn.getAttribute('data-product-id'));
			var active = wishlistIds.indexOf(pid) !== -1;
			btn.classList.toggle('is-active', active);
			btn.setAttribute('aria-pressed', active ? 'true' : 'false');
			var lbl = btn.querySelector('.cp-core-label');
			if (lbl) lbl.textContent = active ? cfg.i18n.wishlistSaved : cfg.i18n.wishlistAdd;
		});

		document.querySelectorAll('.cp-core-compare-toggle').forEach(function (btn) {
			var pid = Number(btn.getAttribute('data-product-id'));
			var active = compareIds.indexOf(pid) !== -1;
			btn.classList.toggle('is-active', active);
			btn.setAttribute('aria-pressed', active ? 'true' : 'false');
			var lbl = btn.querySelector('.cp-core-label');
			if (lbl) lbl.textContent = active ? cfg.i18n.compareAdded : cfg.i18n.compareAdd;
		});

		var tray = document.getElementById('cp-core-compare-tray');
		if (tray) {
			if (compareIds.length > 0) {
				tray.hidden = false;
				var countEl = tray.querySelector('.cp-core-compare-tray__count');
				var goEl = tray.querySelector('.cp-core-compare-go');
				if (countEl) countEl.textContent = cfg.i18n.compareBarText + ' (' + compareIds.length + '/' + cfg.maxCompare + ')';
				if (goEl) goEl.href = cfg.compareUrl + '?ids=' + encodeURIComponent(compareIds.join(','));
			} else {
				tray.hidden = true;
			}
		}
	}

	function toggleWishlist(pid) {
		var idx = wishlistIds.indexOf(pid);
		if (idx !== -1) {
			wishlistIds.splice(idx, 1);
		} else {
			wishlistIds.push(pid);
		}
		writeStore(LS_WISHLIST, wishlistIds);
		syncButtons();

		if (cfg.isLoggedIn) {
			fetch(cfg.restUrl + '/wishlist', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce
				},
				body: JSON.stringify({ product_id: pid })
			}).catch(function () {});
		}
	}

	function toggleCompare(pid) {
		var idx = compareIds.indexOf(pid);
		if (idx !== -1) {
			compareIds.splice(idx, 1);
		} else {
			if (compareIds.length >= cfg.maxCompare) {
				window.alert(cfg.i18n.compareMax);
				return;
			}
			compareIds.push(pid);
		}
		writeStore(LS_COMPARE, compareIds);
		syncButtons();
	}

	function hydrateWishlistPage() {
		var app = document.querySelector('[data-cp-wishlist-app]');
		if (!app || wishlistIds.length === 0) return;

		fetch(buildRestUrl('/wishlist', wishlistIds), { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (!data || !Array.isArray(data.items) || data.items.length === 0) return;
				var grid = document.createElement('div');
				grid.className = 'cp-core-wishlist-grid';
				data.items.forEach(function (item) {
					var card = document.createElement('div');
					card.className = 'cp-core-wishlist-card';
					card.innerHTML =
						'<a href="' + escHtml(item.permalink) + '"><img src="' + escHtml(item.image) + '" alt="' + escHtml(item.name) + '" /></a>' +
						'<h3><a href="' + escHtml(item.permalink) + '">' + escHtml(item.name) + '</a></h3>' +
						'<div class="cp-core-price">' + item.price_html + '</div>' +
						'<div class="cp-core-wishlist-card__actions">' +
							'<a class="cp-core-btn cp-core-btn--primary" href="' + escHtml(item.permalink) + '">' + escHtml(cfg.i18n.viewProduct || 'View Product') + '</a>' +
							'<button type="button" class="cp-core-btn cp-core-wishlist-remove" data-product-id="' + Number(item.id) + '">' + escHtml(cfg.i18n.remove || 'Remove') + '</button>' +
						'</div>';
					grid.appendChild(card);
				});
				app.innerHTML = '';
				app.appendChild(grid);
			})
			.catch(function () {});
	}

	function hydrateComparePage() {
		var app = document.querySelector('[data-cp-compare-app]');
		if (!app) return;

		var params = new URLSearchParams(window.location.search);
		var urlIds = params.get('ids');
		var ids = urlIds ? urlIds.split(',').map(Number).filter(Boolean) : compareIds;
		if (ids.length === 0) return;

		fetch(buildRestUrl('/compare', ids), { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (!data || !Array.isArray(data.items) || data.items.length === 0) return;
				var items = data.items;
				var wrap = document.createElement('div');
				wrap.className = 'cp-core-compare-scroll';
				var rows = [
					[escHtml(cfg.i18n.product || 'Product'), items.map(function (i) { return '<a href="' + escHtml(i.permalink) + '"><img src="' + escHtml(i.image) + '" alt="' + escHtml(i.name) + '" /><br><strong>' + escHtml(i.name) + '</strong></a>'; })],
					[escHtml(cfg.i18n.price || 'Price'), items.map(function (i) { return i.price_html || '—'; })],
					[escHtml(cfg.i18n.sku || 'SKU'), items.map(function (i) { return escHtml(i.sku || '—'); })],
					[escHtml(cfg.i18n.availability || 'Availability'), items.map(function (i) { return escHtml(i.in_stock ? (cfg.i18n.inStock || 'In Stock') : (cfg.i18n.outOfStock || 'Out of Stock')); })],
					[escHtml(cfg.i18n.rating || 'Rating'), items.map(function (i) { return i.rating ? (i.rating.toFixed(1) + ' / 5') : '—'; })],
					[escHtml(cfg.i18n.action || 'Action'), items.map(function (i) { return '<a class="cp-core-btn cp-core-btn--primary" href="' + escHtml(i.permalink) + '">' + escHtml(cfg.i18n.viewProduct || 'View Product') + '</a>'; })]
				];

				var html = '<table class="cp-core-compare-table"><tbody>';
				rows.forEach(function (row) {
					html += '<tr><th>' + row[0] + '</th>' + row[1].map(function (c) { return '<td>' + c + '</td>'; }).join('') + '</tr>';
				});
				html += '</tbody></table>';
				wrap.innerHTML = html;
				app.innerHTML = '';
				app.appendChild(wrap);
			})
			.catch(function () {});
	}

	document.addEventListener('click', function (e) {
		var wBtn = e.target.closest('.cp-core-wishlist-toggle');
		if (wBtn) {
			toggleWishlist(Number(wBtn.getAttribute('data-product-id')));
			return;
		}
		var wRem = e.target.closest('.cp-core-wishlist-remove');
		if (wRem) {
			toggleWishlist(Number(wRem.getAttribute('data-product-id')));
			window.location.reload();
			return;
		}
		var cBtn = e.target.closest('.cp-core-compare-toggle');
		if (cBtn) {
			toggleCompare(Number(cBtn.getAttribute('data-product-id')));
			return;
		}
		if (e.target.closest('.cp-core-compare-clear')) {
			compareIds = [];
			writeStore(LS_COMPARE, compareIds);
			syncButtons();
		}
	});

	syncButtons();
	hydrateWishlistPage();
	hydrateComparePage();
})();
