#!/usr/bin/env node
/**
 * Commerce Platform — Frontend Controller Unit Tests (Node.js built-in assert)
 *
 * Tests plugins/commerce-core/assets/js/wishlist.js and compare.js directly
 * with lightweight DOM/storage/fetch/AbortController stubs (zero npm deps).
 */
'use strict';

const assert = require('assert');
const path = require('path');

const wishlistMod = require(path.resolve(__dirname, '../plugins/commerce-core/assets/js/wishlist.js'));
const compareMod = require(path.resolve(__dirname, '../plugins/commerce-core/assets/js/compare.js'));

function createMemoryStorage(initial = {}) {
  const store = Object.assign({}, initial);
  return {
    _store: store,
    getItem(k) {
      return Object.prototype.hasOwnProperty.call(store, k) ? store[k] : null;
    },
    setItem(k, v) {
      store[k] = String(v);
    },
    removeItem(k) {
      delete store[k];
    },
  };
}

function createFakeElement(tag, attrs = {}) {
  const classes = new Set((attrs.className || '').split(/\s+/).filter(Boolean));
  const attributes = Object.assign({}, attrs.attributes || {});
  const listeners = {};
  let _innerHTML = attrs.innerHTML || '';
  const el = {
    tagName: String(tag || 'DIV').toUpperCase(),
    attributes,
    dataset: Object.assign({}, attrs.dataset || {}),
    textContent: attrs.textContent || '',
    get innerHTML() { return _innerHTML; },
    set innerHTML(v) {
      _innerHTML = String(v);
      if (_innerHTML === '') el.children.length = 0;
    },
    disabled: Boolean(attrs.disabled),
    hidden: Boolean(attrs.hidden),
    children: [],
    style: {},
    classList: {
      add(...cs) { cs.forEach((c) => classes.add(c)); },
      remove(...cs) { cs.forEach((c) => classes.delete(c)); },
      toggle(c, force) {
        if (typeof force === 'boolean') {
          if (force) classes.add(c); else classes.delete(c);
          return force;
        }
        if (classes.has(c)) { classes.delete(c); return false; }
        classes.add(c); return true;
      },
      contains(c) { return classes.has(c); },
    },
    getAttribute(name) {
      if (name === 'data-product-id' && el.dataset.productId !== undefined) return String(el.dataset.productId);
      return Object.prototype.hasOwnProperty.call(attributes, name) ? attributes[name] : null;
    },
    setAttribute(name, value) {
      attributes[name] = String(value);
      if (name === 'data-product-id') el.dataset.productId = String(value);
    },
    removeAttribute(name) {
      delete attributes[name];
    },
    appendChild(child) {
      el.children.push(child);
      return child;
    },
    insertBefore(child) {
      el.children.unshift(child);
      return child;
    },
    get firstChild() {
      return el.children[0] || null;
    },
    addEventListener(type, fn) {
      (listeners[type] = listeners[type] || []).push(fn);
    },
    closest(selector) {
      if (selector === '.cp-core-wishlist-toggle' && classes.has('cp-core-wishlist-toggle')) return el;
      if (selector === '.cp-core-wishlist-remove' && classes.has('cp-core-wishlist-remove')) return el;
      if (selector === '.cp-core-compare-toggle' && classes.has('cp-core-compare-toggle')) return el;
      return null;
    },
    querySelector(sel) {
      if (sel === '.cp-core-label') return el._labelEl || null;
      if (sel === '.cp-core-wishlist-error') return el.children.find((c) => c.className === 'cp-core-wishlist-error') || null;
      return null;
    },
    querySelectorAll() {
      return [];
    },
  };
  return el;
}

function createFakeDom({ href = 'https://qivandra.com/en/wishlist/', appSelector = '[data-cp-wishlist-app]' } = {}) {
  const docListeners = {};
  const winListeners = {};
  const toggles = [];
  const badges = [];
  let appEl = null;
  let trayEl = null;
  const body = createFakeElement('BODY');

  const doc = {
    body,
    _setApp(el) { appEl = el; },
    _addToggle(el) { toggles.push(el); },
    _addBadge(el) { badges.push(el); },
    createElement(tag) {
      const el = createFakeElement(tag);
      return el;
    },
    getElementById(id) {
      if (id === 'cp-core-compare-tray') return trayEl;
      return null;
    },
    querySelector(sel) {
      if (sel === appSelector) return appEl;
      if (sel === '[data-cp-compare-app]' && appSelector === '[data-cp-compare-app]') return appEl;
      if (sel === '[data-cp-wishlist-app]' && appSelector === '[data-cp-wishlist-app]') return appEl;
      if (sel === '#cp-core-compare-tray') return trayEl;
      return null;
    },
    querySelectorAll(sel) {
      if (sel === '.cp-core-wishlist-toggle' || sel === '.cp-core-compare-toggle') return toggles;
      if (sel === '.cp-core-header-wishlist__badge') return badges;
      if (sel === '.cp-core-wishlist-error') return appEl ? appEl.children.filter((c) => c.className === 'cp-core-wishlist-error') : [];
      return [];
    },
    addEventListener(type, fn) {
      (docListeners[type] = docListeners[type] || []).push(fn);
    },
    _dispatch(type, ev) {
      (docListeners[type] || []).forEach((fn) => fn(ev));
    },
  };

  body.appendChild = (child) => {
    body.children.push(child);
    if (child.id === 'cp-core-compare-tray' || child.attributes.id === 'cp-core-compare-tray') {
      trayEl = child;
    }
    return child;
  };

  let currentUrl = new URL(href);
  const historyCalls = [];
  const win = {
    location: {
      get href() { return currentUrl.toString(); },
      set href(v) { currentUrl = new URL(v); },
      get pathname() { return currentUrl.pathname; },
      get search() { return currentUrl.search; },
      get hash() { return currentUrl.hash; },
      reload() {
        throw new Error('FORBIDDEN: window.location.reload() must never be called');
      },
    },
    history: {
      replaceState(state, title, url) {
        historyCalls.push(url);
        currentUrl = new URL(url, currentUrl.origin);
      },
    },
    _historyCalls: historyCalls,
    addEventListener(type, fn) {
      (winListeners[type] = winListeners[type] || []).push(fn);
    },
    _dispatch(type, ev) {
      (winListeners[type] || []).forEach((fn) => fn(ev));
    },
  };
  return { doc, win };
}

function serializeTree(el) {
  if (!el) return '';
  return [el.className || '', el.textContent || '', el.innerHTML || '']
    .concat((el.children || []).map(serializeTree))
    .join(' ');
}

function makeProductItem(id) {
  return {
    id,
    name: `Product #${id}`,
    permalink: `https://qivandra.com/en/product/p-${id}/`,
    image: '',
    price_html: '$10.00',
    sku: `SKU-${id}`,
    in_stock: true,
    stock_text: 'In Stock',
    categories: ['Industrial'],
    attributes: { Material: 'Steel' },
    weight: '1kg',
    dimensions: '10x10cm',
  };
}

let passed = 0;
async function test(name, fn) {
  await fn();
  passed += 1;
  console.log(`  PASS [JS]: ${name}`);
}

async function run() {
  console.log('--- Node.js Unit Tests: Wishlist & Compare Controllers ---');

  await test('Wishlist uses new guest key cp_core_wishlist_guest_v2 (never legacy v1)', async () => {
    assert.strictEqual(wishlistMod.GUEST_KEY, 'cp_core_wishlist_guest_v2');
  });

  await test('Wishlist guest mode persists to cp_core_wishlist_guest_v2 & updates badge/buttons', async () => {
    const storage = createMemoryStorage();
    const { doc } = createFakeDom({ href: 'https://qivandra.com/en/shop/' });
    const btn = createFakeElement('BUTTON', { className: 'cp-core-wishlist-toggle', dataset: { productId: '101' } });
    btn._labelEl = createFakeElement('SPAN');
    const badge = createFakeElement('SPAN', { className: 'cp-core-wishlist-count' });
    doc._addToggle(btn);
    doc._addBadge(badge);

    const ctrl = wishlistMod.createWishlistController({
      config: { restUrl: 'https://qivandra.com/wp-json/commerce-core/v1', isLoggedIn: false, nonce: '', lang: 'en', perPage: 24, i18n: {} },
      document: doc,
      localStorage: storage,
      fetch: async () => ({ ok: true, status: 200, json: async () => ({ items: [], total: 0, total_pages: 0, all_ids: [] }) }),
    });
    await ctrl.init();
    await ctrl.setItemSaved(101, true, btn);
    assert.deepStrictEqual(JSON.parse(storage.getItem('cp_core_wishlist_guest_v2')), [101]);
    assert.strictEqual(badge.textContent, '1');
    assert.strictEqual(badge.hidden, false);
    assert.strictEqual(btn.getAttribute('aria-pressed'), 'true');
  });

  await test('Wishlist logged-in user hydrates via GET ?mine=1 + X-WP-Nonce and NEVER writes guest localStorage', async () => {
    const storage = createMemoryStorage({ cp_core_wishlist_guest_v2: JSON.stringify([999]) });
    const { doc } = createFakeDom({ href: 'https://qivandra.com/en/wishlist/' });
    const app = createFakeElement('DIV');
    doc._setApp(app);

    const calls = [];
    const fetchFn = async (url, opts = {}) => {
      calls.push({ url, method: opts.method || 'GET', headers: opts.headers || {} });
      if ((opts.method || 'GET') === 'GET') {
        return {
          ok: true,
          status: 200,
          json: async () => ({
            page: 1,
            per_page: 24,
            total: 2,
            total_pages: 1,
            all_ids: [10, 20],
            items: [makeProductItem(10), makeProductItem(20)],
          }),
        };
      }
      return {
        ok: true,
        status: 200,
        json: async () => ({ saved: true, ids: [10, 20, 30], total: 3 }),
      };
    };

    const ctrl = wishlistMod.createWishlistController({
      config: { restUrl: 'https://qivandra.com/wp-json/commerce-core/v1', isLoggedIn: true, nonce: 'valid-nonce-123', lang: 'en', perPage: 24, i18n: {} },
      document: doc,
      localStorage: storage,
      fetch: fetchFn,
    });
    await ctrl.init();
    assert.ok(calls[0].url.includes('/wishlist?mine=1&page=1&per_page=24'), `Unexpected GET URL: ${calls[0].url}`);
    assert.strictEqual(calls[0].headers['X-WP-Nonce'], 'valid-nonce-123');
    assert.deepStrictEqual(ctrl.getState().allIds, [10, 20]);

    // Trigger PUT /wishlist/30
    await ctrl.setItemSaved(30, true, null);
    assert.strictEqual(calls[1].method, 'PUT');
    assert.ok(calls[1].url.includes('/wishlist/30'));
    // Guest localStorage MUST remain completely untouched ([999]), NEVER overwritten by logged-in state
    assert.deepStrictEqual(JSON.parse(storage.getItem('cp_core_wishlist_guest_v2')), [999]);
  });

  await test('Wishlist logged-in 401/403 displays explicit auth error & NEVER degrades to guest storage', async () => {
    const storage = createMemoryStorage({ cp_core_wishlist_guest_v2: JSON.stringify([888]) });
    const { doc } = createFakeDom({ href: 'https://qivandra.com/en/wishlist/' });
    const app = createFakeElement('DIV');
    doc._setApp(app);

    const ctrl = wishlistMod.createWishlistController({
      config: {
        restUrl: 'https://qivandra.com/wp-json/commerce-core/v1',
        isLoggedIn: true,
        nonce: 'expired-nonce',
        lang: 'en',
        perPage: 24,
        i18n: { authError: 'Session expired. Please refresh.' },
      },
      document: doc,
      localStorage: storage,
      fetch: async () => ({ ok: false, status: 403, json: async () => ({ code: 'rest_cookie_invalid_nonce' }) }),
    });
    await ctrl.init();
    assert.deepStrictEqual(ctrl.getState().allIds, []);
    assert.strictEqual(ctrl.getState().authExpired, true);
    assert.ok(ctrl.getState().errorMessage.includes('Session expired'), 'Expected explicit auth error state');
    const renderedTexts = app.children.map((c) => `${c.textContent} ${c.innerHTML}`).join(' ');
    assert.ok(renderedTexts.includes('Session expired'), 'Expected auth error rendered on page');
    assert.ok(!renderedTexts.includes('Product #888'), 'Must never fall back to guest items on 403');
  });

  await test('Wishlist race-free DELETE disables button, waits for fetch, never reloads, and steps back from empty last page', async () => {
    const storage = createMemoryStorage();
    const { doc } = createFakeDom({ href: 'https://qivandra.com/en/wishlist/' });
    const app = createFakeElement('DIV');
    doc._setApp(app);

    let serverIds = Array.from({ length: 25 }, (_, i) => i + 1);
    const methodsSeen = [];
    const fetchFn = async (url, opts = {}) => {
      const method = opts.method || 'GET';
      methodsSeen.push({ method, url });
      if (method === 'DELETE') {
        const m = url.match(/\/wishlist\/(\d+)/);
        const delId = Number(m[1]);
        serverIds = serverIds.filter((x) => x !== delId);
        return { ok: true, status: 200, json: async () => ({ saved: false, ids: serverIds.slice(), total: serverIds.length }) };
      }
      const u = new URL(url);
      const page = Number(u.searchParams.get('page') || '1');
      const perPage = Number(u.searchParams.get('per_page') || '24');
      const total = serverIds.length;
      const totalPages = total > 0 ? Math.ceil(total / perPage) : 0;
      const safePage = totalPages > 0 ? Math.min(page, totalPages) : 1;
      const slice = serverIds.slice((safePage - 1) * perPage, safePage * perPage);
      return {
        ok: true,
        status: 200,
        json: async () => ({
          page: safePage,
          per_page: perPage,
          total,
          total_pages: totalPages,
          all_ids: serverIds.slice(),
          items: slice.map(makeProductItem),
        }),
      };
    };

    const ctrl = wishlistMod.createWishlistController({
      config: { restUrl: 'https://qivandra.com/wp-json/commerce-core/v1', isLoggedIn: true, nonce: 'n1', lang: 'en', perPage: 24, i18n: {} },
      document: doc,
      localStorage: storage,
      fetch: fetchFn,
    });
    await ctrl.init();
    assert.strictEqual(ctrl.getState().total, 25);
    assert.strictEqual(ctrl.getState().totalPages, 2);

    // Go to page 2 (1 item: ID 25)
    await ctrl.loadPage(2);
    assert.strictEqual(ctrl.getState().page, 2);
    assert.strictEqual(ctrl.getState().items.length, 1);

    // Remove item 25 (last item on page 2) -> must DELETE and automatically step back to page 1 without reload
    const fakeRemoveBtn = createFakeElement('BUTTON');
    await ctrl.setItemSaved(25, false, fakeRemoveBtn);
    assert.strictEqual(fakeRemoveBtn.disabled, false);
    assert.strictEqual(ctrl.getState().page, 1);
    assert.strictEqual(ctrl.getState().total, 24);
    assert.strictEqual(ctrl.getState().totalPages, 1);
    assert.strictEqual(ctrl.getState().items.length, 24);
    assert.ok(methodsSeen.some((m) => m.method === 'DELETE' && m.url.includes('/wishlist/25')));
  });

  await test('Wishlist failed DELETE keeps card in DOM and displays inline error', async () => {
    const storage = createMemoryStorage();
    const { doc } = createFakeDom({ href: 'https://qivandra.com/en/wishlist/' });
    const app = createFakeElement('DIV');
    doc._setApp(app);

    const fetchFn = async (url, opts = {}) => {
      if ((opts.method || 'GET') === 'DELETE') {
        return { ok: false, status: 500, json: async () => ({ message: 'Server error' }) };
      }
      return {
        ok: true,
        status: 200,
        json: async () => ({ page: 1, per_page: 24, total: 1, total_pages: 1, all_ids: [77], items: [makeProductItem(77)] }),
      };
    };

    const ctrl = wishlistMod.createWishlistController({
      config: { restUrl: 'https://qivandra.com/wp-json/commerce-core/v1', isLoggedIn: true, nonce: 'n1', lang: 'en', perPage: 24, i18n: { requestError: 'Action failed.' } },
      document: doc,
      localStorage: storage,
      fetch: fetchFn,
    });
    await ctrl.init();
    const removeBtn = createFakeElement('BUTTON');
    const res = await ctrl.setItemSaved(77, false, removeBtn);
    assert.strictEqual(res.ok, false);
    assert.strictEqual(ctrl.getState().items.length, 1, 'Item must stay in DOM when DELETE fails');
    assert.strictEqual(ctrl.getState().errorMessage, 'Action failed.');
    assert.strictEqual(removeBtn.disabled, false);
  });

  await test('Compare normalizeCompareIds & parseIdsParam dedupe, drop invalid, and cap at 4', async () => {
    assert.deepStrictEqual(compareMod.normalizeCompareIds([5, '5', 0, -1, 'abc', 8, 9, 10, 11], 4), [5, 8, 9, 10]);
    assert.deepStrictEqual(compareMod.parseIdsParam('?ids=12,15,12,foo,18,20,25&utm=1', 4), { hasParam: true, ids: [12, 15, 18, 20] });
    assert.deepStrictEqual(compareMod.parseIdsParam('?utm=1', 4), { hasParam: false, ids: [] });
  });

  await test('Compare URL ?ids= takes priority on Compare page WITHOUT overwriting localStorage until user edits', async () => {
    const storage = createMemoryStorage({ cp_core_compare_v1: JSON.stringify([201, 202]) });
    const { doc, win } = createFakeDom({
      href: 'https://qivandra.com/zh/compare/?ids=101,102,101,invalid,103,104,105&utm_source=email',
      appSelector: '[data-cp-compare-app]',
    });
    const app = createFakeElement('DIV');
    doc._setApp(app);

    const fetchFn = async (url) => {
      const u = new URL(url);
      const ids = (u.searchParams.get('ids') || '').split(',').map(Number).filter((n) => n > 0);
      return { ok: true, status: 200, json: async () => ({ items: ids.map(makeProductItem) }) };
    };

    const ctrl = compareMod.createCompareController({
      config: { restUrl: 'https://qivandra.com/wp-json/commerce-core/v1', compareUrl: 'https://qivandra.com/zh/compare/', lang: 'zh', maxCompare: 4, i18n: {} },
      document: doc,
      window: win,
      localStorage: storage,
      fetch: fetchFn,
      AbortController,
    });
    await ctrl.init();

    // Shared URL ids active in view, capped at 4
    assert.deepStrictEqual(ctrl.getState().ids, [101, 102, 103, 104]);
    // Local storage MUST NOT be overwritten just from viewing a shared link!
    assert.deepStrictEqual(JSON.parse(storage.getItem('cp_core_compare_v1')), [201, 202]);
    const appTree = serializeTree(app);
    assert.ok(appTree.includes('cp-core-compare-clear'), 'Compare page missing Clear All button');
    assert.ok(appTree.includes('cp-core-compare-remove') && appTree.includes('data-product-id="101"'), 'Compare page missing per-column Remove button');

    // User explicitly removes 102 -> now persists to localStorage AND updates URL preserving /zh/compare/ & ?utm_source=email
    await ctrl.removeProduct(102);
    assert.deepStrictEqual(ctrl.getState().ids, [101, 103, 104]);
    assert.deepStrictEqual(JSON.parse(storage.getItem('cp_core_compare_v1')), [101, 103, 104]);
    assert.strictEqual(win.location.pathname, '/zh/compare/');
    assert.strictEqual(new URL(win.location.href).searchParams.get('utm_source'), 'email');
    assert.strictEqual(new URL(win.location.href).searchParams.get('ids'), '101,103,104');

    // Clear All removes ids param, keeps utm_source, empties storage & DOM
    await ctrl.clearAll();
    assert.deepStrictEqual(ctrl.getState().ids, []);
    assert.deepStrictEqual(JSON.parse(storage.getItem('cp_core_compare_v1')), []);
    assert.strictEqual(new URL(win.location.href).searchParams.get('ids'), null);
    assert.strictEqual(new URL(win.location.href).searchParams.get('utm_source'), 'email');
  });

  await test('Compare AbortController & requestSeq prevent slow stale REST response from overwriting cleared DOM', async () => {
    const storage = createMemoryStorage();
    const { doc, win } = createFakeDom({
      href: 'https://qivandra.com/en/compare/?ids=501,502',
      appSelector: '[data-cp-compare-app]',
    });
    const app = createFakeElement('DIV');
    doc._setApp(app);

    let resolveFirstFetch;
    let firstSignal = null;
    const fetchFn = (url, opts = {}) => {
      if (!firstSignal) {
        firstSignal = opts.signal;
        return new Promise((resolve) => {
          resolveFirstFetch = () => resolve({
            ok: true,
            status: 200,
            json: async () => ({ items: [makeProductItem(501), makeProductItem(502)] }),
          });
        });
      }
      return Promise.resolve({ ok: true, status: 200, json: async () => ({ items: [] }) });
    };

    const ctrl = compareMod.createCompareController({
      config: { restUrl: 'https://qivandra.com/wp-json/commerce-core/v1', compareUrl: 'https://qivandra.com/en/compare/', lang: 'en', maxCompare: 4, i18n: { compareEmpty: 'Empty compare list.' } },
      document: doc,
      window: win,
      localStorage: storage,
      fetch: fetchFn,
      AbortController,
    });

    const initPromise = ctrl.init();
    // While first request is still in-flight, user clicks Clear All
    await ctrl.clearAll();
    assert.strictEqual(firstSignal.aborted, true, 'In-flight fetch signal must be aborted on clearAll');
    assert.ok(serializeTree(app).includes('Empty compare list.'), 'DOM must show empty state immediately after clearAll');

    // Even if the slow stale promise resolves later, requestSeq MUST ignore it!
    resolveFirstFetch();
    await initPromise;
    const finalTree = serializeTree(app);
    assert.ok(finalTree.includes('Empty compare list.'), 'Stale response must NOT overwrite cleared compare DOM');
    assert.ok(!finalTree.includes('Product #501'), 'Stale product card leaked into cleared DOM');
  });

  await test('Compare popstate synchronizes browser back/forward navigation without clobbering localStorage', async () => {
    const storage = createMemoryStorage({ cp_core_compare_v1: JSON.stringify([301]) });
    const { doc, win } = createFakeDom({
      href: 'https://qivandra.com/en/compare/',
      appSelector: '[data-cp-compare-app]',
    });
    const app = createFakeElement('DIV');
    doc._setApp(app);

    const fetchFn = async (url) => {
      const u = new URL(url);
      const ids = (u.searchParams.get('ids') || '').split(',').map(Number).filter((n) => n > 0);
      return { ok: true, status: 200, json: async () => ({ items: ids.map(makeProductItem) }) };
    };

    const ctrl = compareMod.createCompareController({
      config: { restUrl: 'https://qivandra.com/wp-json/commerce-core/v1', compareUrl: 'https://qivandra.com/en/compare/', lang: 'en', maxCompare: 4, i18n: {} },
      document: doc,
      window: win,
      localStorage: storage,
      fetch: fetchFn,
      AbortController,
    });
    await ctrl.init();
    assert.deepStrictEqual(ctrl.getState().ids, [301]);

    // Simulate browser navigating via back/forward to a shared URL
    win.location.href = 'https://qivandra.com/en/compare/?ids=401,402';
    win._dispatch('popstate', {});
    await new Promise((r) => setTimeout(r, 10));
    assert.deepStrictEqual(ctrl.getState().ids, [401, 402]);
    assert.deepStrictEqual(JSON.parse(storage.getItem('cp_core_compare_v1')), [301]);
  });

  console.log(`ALL ${passed} NODE.JS UNIT TESTS PASSED.`);
}

run().catch((err) => {
  console.error('UNIT TEST FAILED:', err);
  process.exit(1);
});
