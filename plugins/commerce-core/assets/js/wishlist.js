/**
 * Commerce Core — Wishlist Module Controller (Isolated)
 */
(function () {
	'use strict';

	if (typeof window.cpCoreWishlistConfig === 'undefined') {
		return;
	}

	var cfg = window.cpCoreWishlistConfig;
	var LS_WISHLIST = 'cp_core_wishlist_v1';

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

	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function buildRestUrl(ids) {
		var url = cfg.restUrl + '/wishlist?ids=' + encodeURIComponent(ids.join(','));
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

	function hydrateWishlistPage() {
		var app = document.querySelector('[data-cp-wishlist-app]');
		if (!app || wishlistIds.length === 0) return;

		fetch(buildRestUrl(wishlistIds), { credentials: 'same-origin' })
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
		}
	});

	syncButtons();
	hydrateWishlistPage();
})();
