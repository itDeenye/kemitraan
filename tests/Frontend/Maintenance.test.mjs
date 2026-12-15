import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { compile } from '@vue/compiler-dom';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const Vue = require('vue');
const { renderToString } = createRequire(require.resolve('vue'))('@vue/server-renderer');
const source = path => readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), 'utf8');
const transpile = code => ts.transpileModule(code, { compilerOptions: { target: ts.ScriptTarget.ESNext, module: ts.ModuleKind.CommonJS } }).outputText;
const flush = () => new Promise(resolve => setImmediate(resolve));

function state(api, storage = new Map(), administratorId = 1) {
    const exports = {};
    new Function('exports', 'ref', 'computed', 'api', 'crypto', 'useAuthStore', 'localStorage', transpile(source('admin/composables/useMaintenance.ts').replace(/^import .+$/gm, '')))(
        exports, Vue.ref, Vue.computed, api, { randomUUID: () => 'deposit-fixed-reference' },
        () => ({ user: { id: administratorId } }), {
            getItem: key => storage.get(key) ?? null,
            setItem: (key, value) => storage.set(key, value),
            removeItem: key => storage.delete(key),
        },
    );
    return exports.useMaintenance();
}

const rows = [{ period: '2026-11', month_formatted: 'November', bill: 4000000, paid: 0, unpaid: 4000000, royalty: 4000000, min_royalty: 4000000, insufficient: 0, top_up: 0, saldo: -4000000, status: 'Belum Lunas' }];
const response = results => ({ data: { success: true, data: { results } } });

function pageBindings(page, route = Vue.reactive({ query: { topup: '1' } })) {
    const { descriptor } = parse(source('admin/pages/report/maintenance.vue'));
    const script = descriptor.scriptSetup.content.replace(/^import .+$/gm, '');
    return new Function('useMaintenance', 'useFormatter', 'useSnackbarStore', 'onMounted', 'watch', 'computed', 'useRoute', `${transpile(script)}\nreturn { ...maintenance, headers, moneyColumns, showTopUp, formattedDeposit, syncDepositInput, saveDeposit };`)(
        () => page, () => ({ formatPrice: value => Number(value).toLocaleString('id-ID') }), () => ({ showMessage: () => {} }), () => {}, Vue.watch, Vue.computed, () => route,
    );
}

test('maintenance loads the chosen year and balance without writing or calling Kobela', async () => {
    const calls = [];
    const page = state({ get: async (url, options) => { calls.push([url, options]); return response(url.endsWith('summary') ? { balance: -8000000 } : rows); } });
    page.year.value = 2026;
    await page.reload();
    assert.equal(page.balance.value, -8000000);
    assert.deepEqual(page.months.value, rows);
    assert.deepEqual(calls, [['/admin/maintenance/summary', undefined], ['/admin/maintenance/monthly', { params: { year: 2026 } }]]);
    page.openHistory(rows[0]);
    assert.deepEqual(page.historyParams.value, { year: 2026, month: 11 });
    assert.equal(page.historyTitle.value, 'November 2026');
});

test('deposit retries preserve the reference and refresh balance and months only after a confirmed save', async () => {
    const posts = [], gets = [];
    let reject = true;
    const page = state({
        get: async url => { gets.push(url); return response(url.endsWith('summary') ? { balance: -3000000 } : rows); },
        post: async (url, body) => { posts.push([url, body]); if (reject) throw { response: { data: { message: 'Offline' } } }; return { data: { success: true } }; },
    });
    page.openDeposit();
    page.deposit.value = '5000000'; page.note.value = 'Transfer diterima';
    assert.equal(await page.submitDeposit(), false);
    assert.equal(page.depositOpen.value, true);
    assert.equal(page.depositError.value, 'Offline');
    assert.equal(gets.length, 0);
    reject = false;
    assert.equal(await page.submitDeposit(), true);
    assert.deepEqual(posts[0], ['/admin/maintenance/topup', { value: 5000000, note: 'Transfer diterima', reference: 'deposit-fixed-reference' }]);
    assert.deepEqual(posts[1], posts[0]);
    assert.equal(page.depositOpen.value, false);
    assert.equal(page.balance.value, -3000000);
    assert.equal(gets.length, 2);
});

test('invalid or concurrent deposits cannot issue a write', async () => {
    const posts = [];
    let resolve;
    const page = state({ get: async url => response(url.endsWith('summary') ? { balance: 0 } : rows), post: (...args) => { posts.push(args); return new Promise(done => { resolve = done; }); } });
    page.openDeposit();
    for (const value of ['0', '-1', '1.5', '4294967296', 'abc']) {
        page.deposit.value = value; page.note.value = 'Test';
        assert.equal(await page.submitDeposit(), false);
    }
    assert.equal(posts.length, 0);
    page.deposit.value = '4000000'; page.note.value = 'Confirmed';
    const first = page.submitDeposit();
    assert.equal(await page.submitDeposit(), false);
    assert.equal(posts.length, 1);
    resolve({ data: { success: true } }); await first;
});

test('an unconfirmed deposit survives reopening and recreation for the same admin only', async () => {
    const storage = new Map(), posts = [];
    const api = { get: async url => response(url.endsWith('summary') ? { balance: -3000000 } : rows), post: async (url, body) => { posts.push(body); throw new Error('Response lost'); } };
    const first = state(api, storage);
    first.openDeposit(); first.deposit.value = '5000000'; first.note.value = 'Bank transfer';
    assert.equal(await first.submitDeposit(), false);
    first.depositOpen.value = false; first.openDeposit();
    assert.equal(first.deposit.value, '5000000');
    const other = state(api, storage, 2); other.openDeposit();
    assert.equal(other.deposit.value, '');
    const restored = state(api, storage); restored.openDeposit();
    assert.equal(restored.deposit.value, '5000000');
    assert.equal(restored.note.value, 'Bank transfer');
    assert.equal(restored.pendingDeposit.value, true);
    restored.deposit.value = '6000000';
    assert.equal(await restored.submitDeposit(), false);
    assert.equal(posts.length, 1);
    restored.openDeposit();
    api.post = async (url, body) => { posts.push(body); return { data: { success: true } }; };
    assert.equal(await restored.submitDeposit(), true);
    assert.deepEqual(posts[1], posts[0]);
    assert.equal(storage.size, 0);
    restored.openDeposit();
    assert.equal(restored.deposit.value, '');
});

test('a definitive validation rejection allows correcting the deposit without retaining a pending write', async () => {
    const storage = new Map();
    const page = state({ post: async () => { throw { response: { status: 422, data: { message: 'Batas total deposit bulanan terlampaui' } } }; } }, storage);
    page.openDeposit(); page.deposit.value = '4000000'; page.note.value = 'Confirmed';
    assert.equal(await page.submitDeposit(), false);
    assert.equal(page.pendingDeposit.value, false);
    assert.equal(storage.size, 0);
    assert.match(page.depositError.value, /Batas total/);
    page.deposit.value = '1000000';
    assert.equal(page.validDeposit.value, true);
});

test('a delayed confirmation cannot delete the recovery reference of a newer deposit from another tab', async () => {
    const storage = new Map();
    let confirm;
    const page = state({
        get: async url => response(url.endsWith('summary') ? { balance: -3000000 } : rows),
        post: async () => new Promise(resolve => { confirm = resolve; }),
    }, storage);
    page.openDeposit(); page.deposit.value = '4000000'; page.note.value = 'First transfer';
    const saving = page.submitDeposit();
    const key = [...storage.keys()][0];
    const newer = { value: 2000000, note: 'Next transfer', reference: 'newer-reference' };
    storage.set(key, JSON.stringify(newer));
    confirm({ data: { success: true } });
    assert.equal(await saving, true);
    assert.deepEqual(JSON.parse(storage.get(key)), newer);
    page.openDeposit();
    assert.equal(page.deposit.value, '2000000');
});

test('an older year response cannot overwrite the selected year and errors do not show old rows', async () => {
    const pending = [];
    const page = state({ get: (url, options) => new Promise((resolve, reject) => pending.push({ url, options, resolve, reject })) });
    page.year.value = 2026; const old = page.reload();
    page.year.value = 2027; const current = page.reload();
    pending[2].resolve(response({ balance: -12000000 })); pending[3].resolve(response([{ period: '2027-01' }]));
    await current;
    pending[0].resolve(response({ balance: -8000000 })); pending[1].resolve(response(rows)); await old;
    assert.deepEqual(page.months.value, [{ period: '2027-01' }]);
    assert.equal(page.balance.value, -12000000);
    const failed = page.reload(); pending[4].reject(new Error('Unavailable')); pending[5].resolve(response(rows)); await failed;
    assert.equal(page.months.value.length, 0);
    assert.equal(page.balance.value, null);
    assert.ok(page.error.value);
});

test('deposit button and form are visible only for the exact topup=1 query and react to URL changes', async () => {
    const { parseQuery } = require('vue-router');
    const { descriptor } = parse(source('admin/pages/report/maintenance.vue'));
    const render = new Function('Vue', compile(descriptor.template.content, { mode: 'function', prefixIdentifiers: true }).code)(Vue);
    let posts = 0;
    const page = state({ post: async () => { posts++; return { data: { success: true } }; } });
    const route = Vue.reactive({ query: {} });
    const bindings = pageBindings(page, route);
    for (const [query, visible] of [['', false], ['topup=0', false], ['topup=true', false], ['topup=01', false], ['topup=1&topup=0', false], ['topup=1', true]]) {
        route.query = parseQuery(query);
        await Vue.nextTick();
        assert.equal(bindings.showTopUp.value, visible, query);
        page.depositOpen.value = true;
        const app = Vue.createSSRApp({ render: () => render(Vue.proxyRefs({ ...bindings, formatPrice: String }), []) });
        app.component('BaseDataTable', { setup: (_, { slots }) => () => Vue.h('div', slots['header-actions']?.()) });
        for (const name of ['v-card', 'v-card-text', 'v-card-title', 'v-card-actions', 'v-btn', 'v-select', 'v-icon', 'v-alert', 'v-text-field', 'v-textarea', 'v-form', 'v-chip', 'v-spacer']) app.component(name, { setup: (_, { slots }) => () => Vue.h('div', slots.default?.()) });
        app.component('v-dialog', { props: ['modelValue'], setup: (props, { slots }) => () => props.modelValue ? Vue.h('section', slots.default?.()) : null });
        const html = await renderToString(app);
        assert.equal(html.includes('Catat Deposit'), visible, query);
    }
    route.query = {};
    await Vue.nextTick();
    assert.equal(page.depositOpen.value, false);
    await bindings.saveDeposit();
    assert.equal(posts, 0);
});

test('deposit money mask formats rupiah but sends the original integer and retains validation', async () => {
    const posts = [];
    const page = state({ get: async url => response(url.endsWith('summary') ? { balance: 0 } : rows), post: async (url, body) => { posts.push(body); return { data: { success: true } }; } });
    const bindings = pageBindings(page);
    page.openDeposit();
    assert.equal(bindings.formattedDeposit.value, '');
    bindings.formattedDeposit.value = '4000000';
    assert.equal(bindings.formattedDeposit.value, '4.000.000');
    assert.equal(page.deposit.value, '4000000');
    bindings.formattedDeposit.value = '1.250.000';
    assert.equal(page.deposit.value, '1250000');
    for (const invalid of ['-1', '1,5', '4e6', 'abc']) {
        bindings.formattedDeposit.value = invalid;
        assert.equal(page.deposit.value, '1250000');
    }
    const input = { value: '-1', selectionStart: 2, setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; } };
    bindings.syncDepositInput({ target: input });
    assert.equal(input.value, '1.250.000');
    input.value = '1250000'; input.selectionStart = 3;
    bindings.syncDepositInput({ target: input });
    assert.equal(input.value, '1.250.000');
    assert.equal(input.selectionStart, 4);
    bindings.formattedDeposit.value = '4.294.967.296';
    page.note.value = 'Confirmed';
    assert.equal(page.validDeposit.value, false);
    bindings.formattedDeposit.value = '';
    assert.equal(page.validDeposit.value, false);
    bindings.formattedDeposit.value = '4.000.000';
    assert.equal(await page.submitDeposit(), true);
    assert.equal(posts[0].value, 4000000);
    assert.equal(typeof posts[0].value, 'number');
});

test('page shows the simplified Maintenance columns and safe history/deposit dialogs', async () => {
    const path = 'admin/pages/report/maintenance.vue';
    const { descriptor } = parse(source(path));
    const compiled = compileScript(descriptor, { id: 'maintenance-test' });
    assert.deepEqual(compileTemplate({ source: descriptor.template.content, filename: path, id: 'maintenance-test', compilerOptions: { bindingMetadata: compiled.bindings } }).errors, []);
    const page = state({ get: async url => response(url.endsWith('summary') ? { balance: -4000000 } : rows) });
    await page.reload();
    const bindings = pageBindings(page);
    assert.deepEqual(bindings.headers.map(col => col.title), ['Detail', 'Bulan', 'Top Up (Rp)', 'Maintenance (Rp)', 'Tagihan (Rp)', 'Terbayar (Rp)', 'Belum Terbayar (Rp)', 'Saldo (Rp)', 'Status']);
    assert.equal(bindings.headers.some(col => ['min_royalty', 'insufficient'].includes(col.key)), false);
    assert.equal(bindings.moneyColumns.some(col => ['min_royalty', 'insufficient'].includes(col.key)), false);
    const render = new Function('Vue', compile(descriptor.template.content, { mode: 'function', prefixIdentifiers: true }).code)(Vue);
    const app = Vue.createSSRApp({ render: () => render(Vue.proxyRefs({ ...bindings, formatPrice: value => Number(value).toLocaleString('id-ID') }), []) });
    let detailButton;
    const runningMonth = { ...rows[0], period: '2026-12', royalty: 0, bill: 4000000, saldo: -8000000 };
    const unopenedMonth = { ...runningMonth, period: '2027-01', bill: 0, saldo: 0 };
    app.component('BaseDataTable', { setup: (_, { slots }) => () => Vue.h('div', [
        slots['header-actions']?.(), slots['item.detail']?.({ item: rows[0] }),
        Vue.h('div', { 'data-test': 'running-maintenance' }, slots['item.royalty']?.({ item: runningMonth })),
        Vue.h('div', { 'data-test': 'running-balance' }, slots['item.saldo']?.({ item: runningMonth })),
        Vue.h('div', { 'data-test': 'unopened-maintenance' }, slots['item.royalty']?.({ item: unopenedMonth })),
    ]) });
    app.component('v-btn', { props: ['icon', 'variant', 'size', 'width', 'height', 'color'], setup: (props, { attrs, slots }) => {
        if (attrs['aria-label'] === 'Detail Maintenance November 2026') detailButton = { ...props, class: attrs.class, onClick: attrs.onClick };
        return () => Vue.h('button', slots.default?.());
    } });
    for (const name of ['v-card', 'v-card-text', 'v-card-title', 'v-card-actions', 'v-select', 'v-icon', 'v-alert', 'v-text-field', 'v-textarea', 'v-form', 'v-chip', 'v-spacer']) app.component(name, { setup: (_, { slots }) => () => Vue.h('div', slots.default?.()) });
    app.component('v-dialog', { props: ['modelValue'], setup: (props, { slots }) => () => props.modelValue ? Vue.h('section', slots.default?.()) : null });
    const html = await renderToString(app);
    assert.match(html, /Laporan Maintenance/);
    assert.match(html, /8\.000\.000/);
    assert.match(html, /Catat Deposit/);
    const cellText = name => html.match(new RegExp(`<div data-test="${name}">([\\s\\S]*?)</div>`))[1].replace(/<[^>]*>/g, '').trim();
    assert.equal(cellText('running-maintenance'), '4.000.000');
    assert.equal(cellText('running-balance'), '-8.000.000');
    assert.equal(cellText('unopened-maintenance'), '0');
    assert.equal(page.balance.value, -4000000);
    assert.equal(runningMonth.royalty, 0);
    assert.doesNotMatch(html, /Royalti IT|Royalty IT|Kobela/);
    assert.equal(detailButton.icon, 'mdi-eye-outline');
    assert.equal(detailButton.variant, 'outlined');
    assert.equal(detailButton.color, 'primary');
    assert.equal(detailButton.width, 36);
    assert.equal(detailButton.height, 36);
    assert.equal(detailButton.class, 'rounded flex-shrink-0');
    detailButton.onClick();
    assert.equal(page.historyOpen.value, true);
    assert.deepEqual(page.historyParams.value, { year: 2026, month: 11 });
});
