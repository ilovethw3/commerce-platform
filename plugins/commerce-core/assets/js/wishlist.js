/**
 * Commerce Core — Wishlist Module Controller (Isolated, Idempotent, Paginated)
 *
 * Guarantees:
 *  - Guest storage uses dedicated key `cp_core_wishlist_guest_v2` (zero legacy v1 migration)
 *  - Logged-in users NEVER write to guest localStorage and hydrate dynamically via GET /wishlist?mine=1
 *  - 401/403 authentication errors display an explicit inline notice and NEVER silently fall back to guest storage
 *  - Idempotent PUT /wishlist/{id} and DELETE /wishlist/{id} mutations with per-product in-flight locks
 *  - Race-free removal without `window.location.reload()` (auto-steps back when last item on final page is removed)
 */
(function (root) {
	'use strict';

	var GUEST_KEY = 'cp_core_wishlist_guest_v2';

	function normalizeIds(list) {
		if (!Array.isArray(list)) return [];
		var out = [];
		var seen = {};
		for (var i = 0; i < list.length; i++) {
			var n = Math.floor(Number(list[i]));
			if (Number.isFinite(n) && n > 0 && !seen[n]) {
				seen[n] = true;
				out.push(n);
			}
		}
		return out;
	}

	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function formatPageLabel(tpl, page, totalPages) {
		return String(tpl || 'Page %1$d of %2$d')
			.replace('%1$d', String(page))
			.replace('%2$d', String(totalPages));
	}

	function createWishlistController(env) {
		var cfg = env.config;
		var doc = env.document;
		var storage = env.localStorage;
		var fetchImpl = env.fetch;

		var isLoggedIn = !!cfg.isLoggedIn;
		var perPage = Math.max(1, Math.min(Number(cfg.maxPerPage) || 50, Number(cfg.perPage) || 24));
		var i18n = cfg.i18n || {};

		var state = {
			allIds: isLoggedIn ? [] : readGuestIds(),
			items: [],
			page: 1,
			total: 0,
			totalPages: 0,
			authExpired: false,
			errorMessage: '',
			inFlight: {},
			loadSeq: 0
		};
		if (!isLoggedIn) {
			state.total = state.allIds.length;
			state.totalPages = state.total > 0 ? Math.ceil(state.total / perPage) : 0;
		}

		function readGuestIds() {
			if (isLoggedIn || !storage) return [];
			try {
				var raw = storage.getItem(GUEST_KEY);
				if (!raw) return [];
				return normalizeIds(JSON.parse(raw));
			} catch (e) {
				return [];
			}
		}

		function writeGuestIds(ids) {
			if (isLoggedIn || !storage) return;
			try {
				storage.setItem(GUEST_KEY, JSON.stringify(normalizeIds(ids)));
			} catch (e) {}
		}

		function buildReadUrl(page, idsForGuest) {
			var params = [];
			if (isLoggedIn) {
				params.push('mine=1');
			} else {
				params.push('ids=' + encodeURIComponent(idsForGuest.join(',')));
			}
			params.push('page=' + encodeURIComponent(String(page)));
			params.push('per_page=' + encodeURIComponent(String(perPage)));
			if (cfg.lang) {
				params.push('lang=' + encodeURIComponent(cfg.lang));
			}
			return cfg.restUrl + '/wishlist?' + params.join('&');
		}

		function buildHeaders(withJson) {
			var h = {};
			if (withJson) {
				h['Content-Type'] = 'application/json';
			}
			if (isLoggedIn && cfg.nonce) {
				h['X-WP-Nonce'] = cfg.nonce;
			}
			return h;
		}

		function syncButtonsAndBadges() {
			if (!doc) return;
			var badgeCount = isLoggedIn ? state.total : state.allIds.length;
			doc.querySelectorAll('.cp-core-header-wishlist__badge').forEach(function (badge) {
				badge.textContent = String(badgeCount);
				badge.hidden = badgeCount <= 0;
			});

			doc.querySelectorAll('.cp-core-wishlist-toggle').forEach(function (btn) {
				var pid = Math.floor(Number(btn.getAttribute('data-product-id')));
				var active = state.allIds.indexOf(pid) !== -1;
				btn.classList.toggle('is-active', active);
				btn.setAttribute('aria-pressed', active ? 'true' : 'false');
				btn.disabled = !!state.inFlight[pid];
				var lbl = btn.querySelector('.cp-core-label');
				if (lbl) lbl.textContent = active ? (i18n.wishlistSaved || 'Saved') : (i18n.wishlistAdd || 'Add to Wishlist');
			});
		}

		function showInlineError(msg, anchorEl) {
			state.errorMessage = String(msg || '');
			if (!doc) return;
			var app = doc.querySelector('[data-cp-wishlist-app]');
			if (app) {
				var banner = app.querySelector('.cp-core-wishlist-error');
				if (!banner) {
					banner = doc.createElement('div');
					banner.className = 'cp-core-wishlist-error';
					banner.setAttribute('role', 'alert');
					app.insertBefore(banner, app.firstChild);
				}
				banner.textContent = state.errorMessage;
				banner.hidden = !state.errorMessage;
				return;
			}
			if (anchorEl && anchorEl.parentNode) {
				var sibling = anchorEl.parentNode.querySelector('.cp-core-wishlist-error');
				if (!sibling) {
					sibling = doc.createElement('p');
					sibling.className = 'cp-core-wishlist-error';
					sibling.setAttribute('role', 'alert');
					anchorEl.parentNode.appendChild(sibling);
				}
				sibling.textContent = state.errorMessage;
				sibling.hidden = !state.errorMessage;
			}
		}

		function clearInlineError() {
			state.errorMessage = '';
			if (!doc) return;
			doc.querySelectorAll('.cp-core-wishlist-error').forEach(function (el) {
				el.textContent = '';
				el.hidden = true;
			});
		}

		function renderWishlistApp() {
			if (!doc) return;
			var app = doc.querySelector('[data-cp-wishlist-app]');
			if (!app) return;

			app.innerHTML = '';

			if (state.errorMessage) {
				var err = doc.createElement('div');
				err.className = 'cp-core-wishlist-error';
				err.setAttribute('role', 'alert');
				err.textContent = state.errorMessage;
				app.appendChild(err);
			}

			if (state.authExpired) {
				return;
			}

			if (!state.items || state.items.length === 0) {
				var emptyP = doc.createElement('p');
				emptyP.className = 'cp-core-empty-message';
				emptyP.textContent = i18n.wishlistEmpty || 'Your wishlist is empty.';
				app.appendChild(emptyP);
				return;
			}

			var grid = doc.createElement('div');
			grid.className = 'cp-core-wishlist-grid';
			state.items.forEach(function (item) {
				var card = doc.createElement('div');
				card.className = 'cp-core-wishlist-card';
				card.setAttribute('data-product-id', String(Number(item.id)));
				card.innerHTML =
					'<a href="' + escHtml(item.permalink) + '"><img src="' + escHtml(item.image) + '" alt="' + escHtml(item.name) + '" /></a>' +
					'<h3><a href="' + escHtml(item.permalink) + '">' + escHtml(item.name) + '</a></h3>' +
					'<div class="cp-core-price">' + (item.price_html || '') + '</div>' +
					'<div class="cp-core-wishlist-card__actions">' +
						'<a class="cp-core-btn cp-core-btn--primary" href="' + escHtml(item.permalink) + '">' + escHtml(i18n.viewProduct || 'View Product') + '</a>' +
						'<button type="button" class="cp-core-btn cp-core-wishlist-remove" data-product-id="' + Number(item.id) + '">' + escHtml(i18n.remove || 'Remove') + '</button>' +
					'</div>';
				grid.appendChild(card);
			});
			app.appendChild(grid);

			if (state.totalPages > 1) {
				var nav = doc.createElement('nav');
				nav.className = 'cp-core-wishlist-pagination';
				nav.setAttribute('aria-label', 'Wishlist pagination');

				var prevBtn = doc.createElement('button');
				prevBtn.type = 'button';
				prevBtn.className = 'cp-core-btn cp-core-wishlist-page-btn';
				prevBtn.setAttribute('data-page', String(Math.max(1, state.page - 1)));
				prevBtn.disabled = state.page <= 1;
				prevBtn.textContent = i18n.prevPage || 'Previous';

				var info = doc.createElement('span');
				info.className = 'cp-core-wishlist-pagination__info';
				info.textContent = formatPageLabel(i18n.pageOf, state.page, state.totalPages);

				var nextBtn = doc.createElement('button');
				nextBtn.type = 'button';
				nextBtn.className = 'cp-core-btn cp-core-wishlist-page-btn';
				nextBtn.setAttribute('data-page', String(Math.min(state.totalPages, state.page + 1)));
				nextBtn.disabled = state.page >= state.totalPages;
				nextBtn.textContent = i18n.nextPage || 'Next';

				nav.appendChild(prevBtn);
				nav.appendChild(info);
				nav.appendChild(nextBtn);
				app.appendChild(nav);
			}
		}

		function loadPage(targetPage) {
			var page = Math.max(1, Math.floor(Number(targetPage) || 1));
			var seq = ++state.loadSeq;

			if (!isLoggedIn) {
				state.allIds = readGuestIds();
				if (state.allIds.length === 0) {
					state.items = [];
					state.page = 1;
					state.total = 0;
					state.totalPages = 0;
					syncButtonsAndBadges();
					renderWishlistApp();
					return Promise.resolve({ ok: true, empty: true });
				}
			}

			var url = buildReadUrl(page, state.allIds);
			return fetchImpl(url, {
				method: 'GET',
				credentials: 'same-origin',
				headers: buildHeaders(false)
			}).then(function (resp) {
				if (seq !== state.loadSeq) {
					return { ok: true, stale: true };
				}
				if (isLoggedIn && (resp.status === 401 || resp.status === 403)) {
					state.authExpired = true;
					state.allIds = [];
					state.items = [];
					state.total = 0;
					state.totalPages = 0;
					syncButtonsAndBadges();
					showInlineError(i18n.authError || 'Your session has expired. Please refresh or sign in again.');
					renderWishlistApp();
					return { ok: false, status: resp.status, authExpired: true };
				}
				if (!resp.ok) {
					showInlineError(i18n.requestError || 'Unable to load wishlist.');
					return { ok: false, status: resp.status };
				}
				return resp.json().then(function (data) {
					if (seq !== state.loadSeq) {
						return { ok: true, stale: true };
					}
					state.authExpired = false;
					state.allIds = normalizeIds(data.all_ids || data.ids || []);
					state.total = Number(data.total || 0);
					state.totalPages = Number(data.total_pages || 0);
					state.page = Number(data.page || page);
					state.items = Array.isArray(data.items) ? data.items : [];

					// Auto step back if requested page is past the last non-empty page.
					if (state.total > 0 && state.items.length === 0 && state.page > state.totalPages && state.totalPages >= 1) {
						return loadPage(state.totalPages);
					}

					clearInlineError();
					syncButtonsAndBadges();
					renderWishlistApp();
					return { ok: true, data: data };
				});
			}).catch(function () {
				if (seq !== state.loadSeq) {
					return { ok: true, stale: true };
				}
				showInlineError(i18n.requestError || 'Unable to load wishlist.');
				return { ok: false, networkError: true };
			});
		}

		function setItemSaved(pid, shouldSave, triggerEl) {
			pid = Math.floor(Number(pid));
			if (!pid || state.inFlight[pid]) {
				return Promise.resolve({ ok: false, busy: true });
			}

			if (!isLoggedIn) {
				var cur = readGuestIds();
				var idx = cur.indexOf(pid);
				if (shouldSave && idx === -1) {
					cur.push(pid);
				} else if (!shouldSave && idx !== -1) {
					cur.splice(idx, 1);
				}
				writeGuestIds(cur);
				state.allIds = cur;
				state.total = cur.length;
				state.totalPages = state.total > 0 ? Math.ceil(state.total / perPage) : 0;
				syncButtonsAndBadges();

				if (doc && doc.querySelector('[data-cp-wishlist-app]')) {
					var nextPage = state.totalPages > 0 ? Math.min(state.page, state.totalPages) : 1;
					return loadPage(nextPage);
				}
				return Promise.resolve({ ok: true, saved: shouldSave, allIds: state.allIds.slice() });
			}

			state.inFlight[pid] = true;
			if (triggerEl) {
				triggerEl.disabled = true;
				triggerEl.setAttribute('aria-busy', 'true');
				if (triggerEl.classList && triggerEl.classList.contains('cp-core-wishlist-remove')) {
					triggerEl.textContent = i18n.removing || 'Removing...';
				}
			}
			syncButtonsAndBadges();

			var method = shouldSave ? 'PUT' : 'DELETE';
			var url = cfg.restUrl + '/wishlist/' + encodeURIComponent(String(pid));
			if (cfg.lang) {
				url += '?lang=' + encodeURIComponent(cfg.lang);
			}

			return fetchImpl(url, {
				method: method,
				credentials: 'same-origin',
				headers: buildHeaders(true)
			}).then(function (resp) {
				if (resp.status === 401 || resp.status === 403) {
					state.authExpired = true;
					showInlineError(i18n.authError || 'Your session has expired. Please sign in again.', triggerEl);
					return { ok: false, status: resp.status, authExpired: true };
				}
				if (!resp.ok) {
					showInlineError(i18n.requestError || 'Unable to update your wishlist.', triggerEl);
					return { ok: false, status: resp.status };
				}
				return resp.json().then(function (data) {
					clearInlineError();
					state.allIds = normalizeIds(data.all_ids || []);
					state.total = Number(data.total != null ? data.total : state.allIds.length);
					state.totalPages = state.total > 0 ? Math.ceil(state.total / perPage) : 0;

					// Local DOM update on wishlist page (zero reload): remove card & step back if page emptied.
					if (!shouldSave && state.items.length > 0) {
						state.items = state.items.filter(function (it) { return Number(it.id) !== pid; });
					}
					syncButtonsAndBadges();

					var hasApp = !!(doc && doc.querySelector('[data-cp-wishlist-app]'));
					if (hasApp) {
						if (state.total === 0) {
							state.page = 1;
							state.items = [];
							renderWishlistApp();
						} else if (state.items.length === 0 && state.page > 1) {
							return loadPage(Math.min(state.page - 1, state.totalPages));
						} else if (state.items.length < perPage && state.total > state.items.length) {
							return loadPage(Math.min(state.page, state.totalPages));
						} else {
							renderWishlistApp();
						}
					}
					return { ok: true, saved: !!data.saved, data: data };
				});
			}).catch(function () {
				showInlineError(i18n.requestError || 'Unable to update your wishlist.', triggerEl);
				return { ok: false, networkError: true };
			}).finally(function () {
				delete state.inFlight[pid];
				if (triggerEl) {
					triggerEl.disabled = false;
					triggerEl.removeAttribute('aria-busy');
					if (triggerEl.classList && triggerEl.classList.contains('cp-core-wishlist-remove') && !triggerEl.isConnected) {
						// Removed from DOM cleanly.
					} else if (triggerEl.classList && triggerEl.classList.contains('cp-core-wishlist-remove')) {
						triggerEl.textContent = i18n.remove || 'Remove';
					}
				}
				syncButtonsAndBadges();
			});
		}

		function init() {
			if (doc) {
				doc.addEventListener('click', function (e) {
					var wBtn = e.target.closest('.cp-core-wishlist-toggle');
					if (wBtn) {
						var pid = Math.floor(Number(wBtn.getAttribute('data-product-id')));
						var currentlySaved = state.allIds.indexOf(pid) !== -1;
						setItemSaved(pid, !currentlySaved, wBtn);
						return;
					}
					var wRem = e.target.closest('.cp-core-wishlist-remove');
					if (wRem) {
						var rpid = Math.floor(Number(wRem.getAttribute('data-product-id')));
						setItemSaved(rpid, false, wRem);
						return;
					}
					var pgBtn = e.target.closest('.cp-core-wishlist-page-btn');
					if (pgBtn && !pgBtn.disabled) {
						var targetPg = Math.floor(Number(pgBtn.getAttribute('data-page')));
						if (targetPg >= 1) {
							loadPage(targetPg);
						}
					}
				});
			}

			syncButtonsAndBadges();
			var hasApp = !!(doc && doc.querySelector('[data-cp-wishlist-app]'));
			if (isLoggedIn) {
				// Logged-in users ALWAYS hydrate dynamically via authenticated GET /wishlist?mine=1
				return loadPage(1);
			}
			if (hasApp) {
				return loadPage(1);
			}
			return Promise.resolve({ ok: true });
		}

		return {
			GUEST_KEY: GUEST_KEY,
			getState: function () { return state; },
			init: init,
			loadPage: loadPage,
			setItemSaved: setItemSaved,
			syncButtonsAndBadges: syncButtonsAndBadges
		};
	}

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = {
			GUEST_KEY: GUEST_KEY,
			createWishlistController: createWishlistController
		};
	}

	if (typeof root !== 'undefined' && root && typeof root.cpCoreWishlistConfig !== 'undefined' && typeof document !== 'undefined') {
		var ctrl = createWishlistController({
			config: root.cpCoreWishlistConfig,
			document: document,
			localStorage: root.localStorage,
			fetch: root.fetch.bind(root)
		});
		root.cpCoreWishlistController = ctrl;
		ctrl.init();
	}
})(typeof window !== 'undefined' ? window : globalThis);
