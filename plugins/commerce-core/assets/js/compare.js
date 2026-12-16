/**
 * Commerce Core — Product Comparison Module Controller (Isolated, Unified State Sync)
 *
 * Guarantees:
 *  - Single state sync entrypoint `setCompareIds(nextIds, options)` updating localStorage,
 *    all toggle buttons, floating tray, URL `?ids=` via `history.replaceState` (preserving
 *    language path & unrelated query params), and comparison table DOM
 *  - Initialization priority on Compare page: valid URL `?ids=` first (deduped, capped at maxCompare,
 *    invalid IDs dropped; viewing a shared link NEVER overwrites localStorage until user actively edits),
 *    else localStorage; listens to `popstate` for browser back/forward sync
 *  - AbortController + monotonic request sequence prevents slow/stale REST responses from
 *    overwriting cleared or updated comparison tables
 */
(function (root) {
	'use strict';

	var LS_COMPARE = 'cp_core_compare_v1';

	function normalizeCompareIds(rawList, maxCompare) {
		var limit = Math.max(1, Number(maxCompare) || 4);
		if (!Array.isArray(rawList)) return [];
		var out = [];
		var seen = {};
		for (var i = 0; i < rawList.length; i++) {
			var n = Math.floor(Number(rawList[i]));
			if (Number.isFinite(n) && n > 0 && !seen[n]) {
				seen[n] = true;
				out.push(n);
				if (out.length >= limit) break;
			}
		}
		return out;
	}

	function parseIdsParam(searchStr, maxCompare) {
		try {
			var params = new URLSearchParams(searchStr || '');
			if (!params.has('ids')) {
				return { hasParam: false, ids: [] };
			}
			var raw = String(params.get('ids') || '');
			var parts = raw.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
			return { hasParam: true, ids: normalizeCompareIds(parts, maxCompare) };
		} catch (e) {
			return { hasParam: false, ids: [] };
		}
	}

	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function createCompareController(env) {
		var cfg = env.config;
		var doc = env.document;
		var win = env.window;
		var storage = env.localStorage;
		var fetchImpl = env.fetch;
		var AbortControllerCtor = env.AbortController || (typeof AbortController !== 'undefined' ? AbortController : null);

		var maxCompare = Math.max(1, Number(cfg.maxCompare) || 4);
		var i18n = cfg.i18n || {};

		var state = {
			ids: [],
			isSharedView: false,
			requestSeq: 0,
			activeController: null,
			lastRenderedItems: []
		};

		function readLocalIds() {
			if (!storage) return [];
			try {
				var raw = storage.getItem(LS_COMPARE);
				if (!raw) return [];
				return normalizeCompareIds(JSON.parse(raw), maxCompare);
			} catch (e) {
				return [];
			}
		}

		function writeLocalIds(ids) {
			if (!storage) return;
			try {
				storage.setItem(LS_COMPARE, JSON.stringify(normalizeCompareIds(ids, maxCompare)));
			} catch (e) {}
		}

		function isComparePage() {
			return !!(doc && doc.querySelector('[data-cp-compare-app]'));
		}

		function buildRestUrl(ids) {
			var url = cfg.restUrl + '/compare?ids=' + encodeURIComponent(ids.join(','));
			if (cfg.lang) {
				url += '&lang=' + encodeURIComponent(cfg.lang);
			}
			return url;
		}

		function syncAddressBar(ids) {
			if (!isComparePage() || !win || !win.location || !win.history || typeof win.history.replaceState !== 'function') {
				return;
			}
			try {
				var params = new URLSearchParams(win.location.search || '');
				if (ids.length > 0) {
					params.set('ids', ids.join(','));
				} else {
					params.delete('ids');
				}
				var qs = params.toString();
				var nextUrl = (win.location.pathname || '/') + (qs ? '?' + qs : '') + (win.location.hash || '');
				win.history.replaceState(null, '', nextUrl);
			} catch (e) {}
		}

		function syncButtonsAndTray(ids) {
			if (!doc) return;

			doc.querySelectorAll('.cp-core-compare-toggle').forEach(function (btn) {
				var pid = Math.floor(Number(btn.getAttribute('data-product-id')));
				var active = ids.indexOf(pid) !== -1;
				btn.classList.toggle('is-active', active);
				btn.setAttribute('aria-pressed', active ? 'true' : 'false');
				var lbl = btn.querySelector('.cp-core-label');
				if (lbl) lbl.textContent = active ? (i18n.compareAdded || 'Comparing') : (i18n.compareAdd || 'Compare');
			});

			var tray = doc.getElementById('cp-core-compare-tray');
			if (tray) {
				if (ids.length > 0) {
					tray.hidden = false;
					var countEl = tray.querySelector('.cp-core-compare-tray__count');
					var goEl = tray.querySelector('.cp-core-compare-go');
					if (countEl) {
						countEl.textContent = (i18n.compareBarText || 'Compare Products') + ' (' + ids.length + '/' + maxCompare + ')';
					}
					if (goEl) {
						if (cfg.compareUrl) {
							var sep = cfg.compareUrl.indexOf('?') === -1 ? '?' : '&';
							goEl.href = cfg.compareUrl + sep + 'ids=' + encodeURIComponent(ids.join(','));
							goEl.hidden = false;
						} else {
							goEl.hidden = true;
						}
					}
				} else {
					tray.hidden = true;
				}
			}
		}

		function renderEmptyTable(errorMsg) {
			if (!doc) return;
			var app = doc.querySelector('[data-cp-compare-app]');
			if (!app) return;
			state.lastRenderedItems = [];
			app.innerHTML = '';
			if (errorMsg) {
				var err = doc.createElement('div');
				err.className = 'cp-core-compare-error';
				err.setAttribute('role', 'alert');
				err.textContent = errorMsg;
				app.appendChild(err);
			}
			var emptyP = doc.createElement('p');
			emptyP.className = 'cp-core-empty-message';
			emptyP.textContent = i18n.compareEmpty || 'Select products to compare side by side.';
			app.appendChild(emptyP);
		}

		function renderCompareTable(items) {
			if (!doc) return;
			var app = doc.querySelector('[data-cp-compare-app]');
			if (!app) return;

			if (!Array.isArray(items) || items.length === 0) {
				renderEmptyTable('');
				return;
			}

			state.lastRenderedItems = items.slice();
			app.innerHTML = '';

			// Page-level toolbar with Clear All button
			var toolbar = doc.createElement('div');
			toolbar.className = 'cp-core-compare-toolbar';
			toolbar.innerHTML =
				'<span class="cp-core-compare-toolbar__count">' +
					escHtml((i18n.compareBarText || 'Compare Products') + ' (' + items.length + '/' + maxCompare + ')') +
				'</span>' +
				'<button type="button" class="cp-core-btn cp-core-compare-clear cp-core-compare-page-clear">' +
					escHtml(i18n.compareClear || 'Clear All') +
				'</button>';
			app.appendChild(toolbar);

			var wrap = doc.createElement('div');
			wrap.className = 'cp-core-compare-scroll';

			var rows = [
				[escHtml(i18n.product || 'Product'), items.map(function (i) {
					return '<a href="' + escHtml(i.permalink) + '"><img src="' + escHtml(i.image) + '" alt="' + escHtml(i.name) + '" /><br><strong>' + escHtml(i.name) + '</strong></a>';
				})],
				[escHtml(i18n.price || 'Price'), items.map(function (i) { return i.price_html || '—'; })],
				[escHtml(i18n.sku || 'SKU'), items.map(function (i) { return escHtml(i.sku || '—'); })],
				[escHtml(i18n.availability || 'Availability'), items.map(function (i) {
					return escHtml(i.in_stock ? (i18n.inStock || 'In Stock') : (i18n.outOfStock || 'Out of Stock'));
				})],
				[escHtml(i18n.rating || 'Rating'), items.map(function (i) {
					return i.rating ? (Number(i.rating).toFixed(1) + ' / 5') : '—';
				})],
				[escHtml(i18n.action || 'Action'), items.map(function (i) {
					return '<div class="cp-core-compare-cell-actions">' +
						'<a class="cp-core-btn cp-core-btn--primary" href="' + escHtml(i.permalink) + '">' + escHtml(i18n.viewProduct || 'View Product') + '</a>' +
						'<button type="button" class="cp-core-btn cp-core-compare-remove" data-product-id="' + Number(i.id) + '">' + escHtml(i18n.remove || 'Remove') + '</button>' +
					'</div>';
				})]
			];

			var html = '<table class="cp-core-compare-table"><tbody>';
			rows.forEach(function (row) {
				html += '<tr><th>' + row[0] + '</th>' + row[1].map(function (c) { return '<td>' + c + '</td>'; }).join('') + '</tr>';
			});
			html += '</tbody></table>';
			wrap.innerHTML = html;
			app.appendChild(wrap);
		}

		function abortPendingRequest() {
			if (state.activeController) {
				try {
					state.activeController.abort();
				} catch (e) {}
				state.activeController = null;
			}
		}

		function fetchAndRenderTable(ids) {
			if (!isComparePage()) {
				return Promise.resolve({ ok: true, skipped: true });
			}

			abortPendingRequest();
			var seq = ++state.requestSeq;

			if (ids.length === 0) {
				renderEmptyTable('');
				return Promise.resolve({ ok: true, empty: true });
			}

			var controller = AbortControllerCtor ? new AbortControllerCtor() : null;
			state.activeController = controller;
			var fetchOpts = { credentials: 'same-origin' };
			if (controller) {
				fetchOpts.signal = controller.signal;
			}

			return fetchImpl(buildRestUrl(ids), fetchOpts)
				.then(function (resp) {
					if (seq !== state.requestSeq || (controller && controller.signal && controller.signal.aborted)) {
						return { ok: true, stale: true };
					}
					if (!resp.ok) {
						renderEmptyTable(i18n.requestError || 'Unable to load comparison.');
						return { ok: false, status: resp.status };
					}
					return resp.json().then(function (data) {
						if (seq !== state.requestSeq || (controller && controller.signal && controller.signal.aborted)) {
							return { ok: true, stale: true };
						}
						var items = (data && Array.isArray(data.items)) ? data.items : [];
						renderCompareTable(items);
						return { ok: true, items: items };
					});
				})
				.catch(function (err) {
					if (seq !== state.requestSeq || (err && err.name === 'AbortError') || (controller && controller.signal && controller.signal.aborted)) {
						return { ok: true, aborted: true };
					}
					renderEmptyTable(i18n.requestError || 'Unable to load comparison.');
					return { ok: false, networkError: true };
				})
				.finally(function () {
					if (state.activeController === controller) {
						state.activeController = null;
					}
				});
		}

		/**
		 * Single authoritative state synchronization entrypoint.
		 *
		 * @param {number[]} nextIds
		 * @param {{ persist?: boolean, syncUrl?: boolean, sharedView?: boolean }} [options]
		 */
		function setCompareIds(nextIds, options) {
			var opts = options || {};
			var persist = opts.persist !== false;
			var syncUrl = opts.syncUrl !== false;

			var normalized = normalizeCompareIds(nextIds, maxCompare);
			state.ids = normalized;
			state.isSharedView = !!opts.sharedView;

			if (persist) {
				writeLocalIds(normalized);
			}
			if (syncUrl) {
				syncAddressBar(normalized);
			}
			syncButtonsAndTray(normalized);
			return fetchAndRenderTable(normalized);
		}

		function toggleProduct(pid) {
			pid = Math.floor(Number(pid));
			if (!pid) return Promise.resolve({ ok: false });

			var current = state.ids.slice();
			var idx = current.indexOf(pid);
			if (idx !== -1) {
				current.splice(idx, 1);
			} else {
				if (current.length >= maxCompare) {
					if (win && typeof win.alert === 'function') {
						win.alert(i18n.compareMax || 'You can compare up to 4 products at a time.');
					}
					return Promise.resolve({ ok: false, maxReached: true });
				}
				current.push(pid);
			}
			return setCompareIds(current, { persist: true, syncUrl: true, sharedView: false });
		}

		function removeProduct(pid) {
			pid = Math.floor(Number(pid));
			if (!pid) return Promise.resolve({ ok: false });
			var next = state.ids.filter(function (id) { return id !== pid; });
			return setCompareIds(next, { persist: true, syncUrl: true, sharedView: false });
		}

		function clearAll() {
			return setCompareIds([], { persist: true, syncUrl: true, sharedView: false });
		}

		function syncFromCurrentLocation() {
			var onComparePage = isComparePage();
			var parsed = (onComparePage && win && win.location)
				? parseIdsParam(win.location.search, maxCompare)
				: { hasParam: false, ids: [] };

			if (onComparePage && parsed.hasParam && parsed.ids.length > 0) {
				// URL takes priority on Compare page; viewing a shared link does NOT overwrite localStorage.
				return setCompareIds(parsed.ids, { persist: false, syncUrl: true, sharedView: true });
			}
			return setCompareIds(readLocalIds(), { persist: false, syncUrl: onComparePage, sharedView: false });
		}

		function init() {
			if (doc) {
				doc.addEventListener('click', function (e) {
					var cBtn = e.target.closest('.cp-core-compare-toggle');
					if (cBtn) {
						toggleProduct(cBtn.getAttribute('data-product-id'));
						return;
					}
					var remBtn = e.target.closest('.cp-core-compare-remove');
					if (remBtn) {
						removeProduct(remBtn.getAttribute('data-product-id'));
						return;
					}
					if (e.target.closest('.cp-core-compare-clear')) {
						clearAll();
					}
				});
			}
			if (win && typeof win.addEventListener === 'function') {
				win.addEventListener('popstate', function () {
					syncFromCurrentLocation();
				});
			}
			return syncFromCurrentLocation();
		}

		return {
			LS_COMPARE: LS_COMPARE,
			getState: function () { return state; },
			init: init,
			setCompareIds: setCompareIds,
			toggleProduct: toggleProduct,
			removeProduct: removeProduct,
			clearAll: clearAll,
			syncFromCurrentLocation: syncFromCurrentLocation
		};
	}

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = {
			LS_COMPARE: LS_COMPARE,
			normalizeCompareIds: normalizeCompareIds,
			parseIdsParam: parseIdsParam,
			createCompareController: createCompareController
		};
	}

	if (typeof root !== 'undefined' && root && typeof root.cpCoreCompareConfig !== 'undefined' && typeof document !== 'undefined') {
		var ctrl = createCompareController({
			config: root.cpCoreCompareConfig,
			document: document,
			window: root,
			localStorage: root.localStorage,
			fetch: root.fetch.bind(root),
			AbortController: typeof AbortController !== 'undefined' ? AbortController : null
		});
		root.cpCoreCompareController = ctrl;
		ctrl.init();
	}
})(typeof window !== 'undefined' ? window : globalThis);
