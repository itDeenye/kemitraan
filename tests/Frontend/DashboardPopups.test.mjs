import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { compile } from '@vue/compiler-dom';
import { parse } from '@vue/compiler-sfc';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const Vue = require('vue');
const { renderToString } = createRequire(require.resolve('vue'))('@vue/server-renderer');
const source = path => readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), 'utf8');
const transpile = code => ts.transpileModule(code, {
    compilerOptions: { target: ts.ScriptTarget.ESNext, module: ts.ModuleKind.CommonJS },
}).outputText;

const birthday = { id: 'birthday:2026-12-10', type: 'birthday', title: 'Selamat ulang tahun, Ayu!', message: 'Sehat dan sukses selalu.' };
const points = {
    id: 'monthly-points:2026-12-10', type: 'monthly_points', title: 'Kurang 20 poin lagi!',
    message: 'Poin Anda 30 dari minimum 50.',
    progress: { period: '2026-12', label: 'Desember 2026', total_points: 30, minimum_points: 50, remaining_points: 20, threshold: 20 },
    action: { label: 'Lihat Poin Bulanan', to: '/member/rewards/monthly' },
};
const data = (popups, viewer = 1, date = '2026-12-10') => ({
    success: true, data: { popups, viewer_id: viewer, date, timezone: 'Asia/Jakarta' },
});

function popupState({ panel = 'member', storage = new Map(), initial = data([birthday, points]), blocked = false } = {}) {
    const exports = {};
    const calls = [];
    const listeners = new Map();
    let payload = initial;
    let beforeUnmount;
    let mounted;
    let responder;
    let fail = false;
    const api = { get: async url => {
        calls.push(url);
        if (fail) throw new Error('Offline');
        if (responder) return responder(url);
        return { data: payload };
    } };
    new Function('exports', 'ref', 'computed', 'onMounted', 'onBeforeUnmount', 'api', 'localStorage', 'document',
        transpile(source('shared/composables/useDashboardPopups.ts').replace(/^import .+$/gm, '')),
    )(exports, Vue.ref, Vue.computed, callback => { mounted = callback; }, callback => { beforeUnmount = callback; }, api, {
        getItem: key => { if (blocked) throw new Error('Blocked'); return storage.get(key) ?? null; },
        setItem: (key, value) => { if (blocked) throw new Error('Blocked'); storage.set(key, value); },
    }, {
        visibilityState: 'visible',
        addEventListener: (name, callback) => listeners.set(name, callback),
        removeEventListener: name => listeners.delete(name),
    });
    return {
        ...exports.useDashboardPopups(panel), storage, calls,
        setPayload: value => { payload = value; },
        setResponder: value => { responder = value; },
        offline: () => { fail = true; },
        mount: () => mounted(),
        resume: () => listeners.get('visibilitychange')?.(),
        listeners,
        unmount: () => beforeUnmount(),
    };
}

test('birthday precedes points and dismissal persists per viewer on the same day', async () => {
    const first = popupState();
    await first.refresh();
    assert.equal(first.popup.value.type, 'birthday');
    first.dismiss();
    assert.equal(first.popup.value.type, 'monthly_points');
    first.dismiss();
    assert.equal(first.popup.value, null);
    const second = popupState({ storage: first.storage });
    await second.refresh();
    assert.equal(second.popup.value, null);
    assert.deepEqual(first.calls, ['/member/dashboard/popups']);
});

test('changing points or reaching the target cannot repeat a dismissed daily reminder', async () => {
    const state = popupState({ initial: data([points]) });
    await state.refresh();
    state.dismiss();
    await state.refresh();
    assert.equal(state.popup.value, null);
    for (const [id, title] of [
        [points.id, 'Kurang 48 poin lagi!'],
        ['monthly-points:2026-12:10:2026-12-10', 'Kurang 10 poin lagi!'],
        [points.id, 'Kurang 2 poin lagi!'],
        [points.id, 'Target poin bulanan tercapai!'],
    ]) {
        state.setPayload(data([{ ...points, id, title }]));
        await state.refresh();
        assert.equal(state.popup.value, null);
    }
});

test('a shown points reminder stays visible but cannot repeat after a reload even without closing', async () => {
    const state = popupState({ initial: data([points]) });
    await state.refresh();
    state.markShown();
    assert.equal(state.popup.value.id, points.id);
    const reloaded = popupState({ initial: data([points]), storage: state.storage });
    await reloaded.refresh();
    assert.equal(reloaded.popup.value, null);
    const anotherAccount = popupState({ initial: data([points], 2), storage: state.storage });
    await anotherAccount.refresh();
    assert.equal(anotherAccount.popup.value.id, points.id);
    const tomorrow = { ...points, id: 'monthly-points:2026-12-11' };
    state.setPayload(data([tomorrow], 1, '2026-12-11'));
    await state.refresh();
    assert.equal(state.popup.value.id, tomorrow.id);
});

test('legacy per-band dismissals suppress the new daily reminder on the same day', async () => {
    const storage = new Map([['dny:dashboard-popups:member:1', JSON.stringify({
        date: '2026-12-10', ids: ['monthly-points:2026-12:20:2026-12-10'],
    })]]);
    const state = popupState({ initial: data([points]), storage });
    await state.refresh();
    assert.equal(state.popup.value, null);
});

test('blocked storage still suppresses a shown reminder for the rest of the current session', async () => {
    const state = popupState({ blocked: true, initial: data([points]) });
    await state.refresh();
    state.markShown();
    await state.refresh();
    assert.equal(state.popup.value, null);
});

test('dismissal never hides another account, another panel, or the next day', async () => {
    const original = popupState();
    await original.refresh();
    original.dismiss();
    const another = popupState({ storage: original.storage, initial: data([birthday], 2) });
    await another.refresh();
    assert.equal(another.popup.value.type, 'birthday');
    const admin = popupState({ panel: 'admin', storage: original.storage, initial: data([birthday]) });
    await admin.refresh();
    assert.equal(admin.popup.value.type, 'birthday');
    assert.deepEqual(admin.calls, ['/admin/dashboard/popups']);
    const tomorrow = { ...birthday, id: 'birthday:2026-12-11' };
    original.setPayload(data([tomorrow], 1, '2026-12-11'));
    await original.refresh();
    assert.equal(original.popup.value.id, tomorrow.id);
});

test('broken or blocked storage does not break the dashboard or prevent closing popups', async () => {
    const storage = new Map([['dny:dashboard-popups:member:1', '{invalid']]);
    const corrupt = popupState({ storage });
    await corrupt.refresh();
    assert.equal(corrupt.popup.value.type, 'birthday');
    const blocked = popupState({ blocked: true });
    await blocked.refresh();
    blocked.dismiss();
    await blocked.refresh();
    assert.equal(blocked.popup.value.type, 'monthly_points');
    blocked.dismiss();
    assert.equal(blocked.popup.value, null);
});

test('empty and failed requests are nonblocking and do not leave a stale popup', async () => {
    const state = popupState();
    await state.refresh();
    state.offline();
    await state.refresh();
    assert.equal(state.popup.value, null);
    assert.equal(state.loading.value, false);
    const empty = popupState({ initial: data([]) });
    await empty.refresh();
    assert.equal(empty.popup.value, null);
});

test('a late response cannot reopen a popup after leaving the dashboard', async () => {
    const state = popupState();
    const request = state.refresh();
    state.unmount();
    await request;
    assert.equal(state.popup.value, null);
});

test('opening the dashboard or returning to the app refreshes popups and removes listeners on leave', async () => {
    const state = popupState();
    state.mount();
    await Promise.resolve();
    assert.equal(state.popup.value.type, 'birthday');
    state.dismiss();
    state.setPayload(data([{ ...birthday, id: 'birthday:2026-12-11' }], 1, '2026-12-11'));
    state.resume();
    await Promise.resolve();
    assert.equal(state.popup.value.id, 'birthday:2026-12-11');
    assert.equal(state.calls.length, 2);
    state.unmount();
    assert.equal(state.listeners.size, 0);
});

test('older overlapping requests cannot replace the latest account or point progress', async () => {
    const state = popupState();
    const resolves = [];
    state.setResponder(() => new Promise(resolve => resolves.push(resolve)));
    const first = state.refresh();
    const second = state.refresh();
    resolves[1]({ data: data([points], 2) });
    await second;
    resolves[0]({ data: data([birthday], 1) });
    await first;
    assert.equal(state.popup.value.type, 'monthly_points');
});

function popupComponent(state, paused = false) {
    const descriptor = parse(source('shared/components/DashboardPopups.vue')).descriptor;
    const props = Vue.reactive({ panel: 'member', paused });
    const setup = new Function('computed', 'watch', 'defineProps', 'withDefaults', 'useDashboardPopups', `${transpile(descriptor.scriptSetup.content.replace(/^import .+$/gm, ''))}
        return { popup, dismiss, isBirthdayPopup, hasIllustration };`)(
        Vue.computed, Vue.watch, () => props, props => props, () => state,
    );
    return { descriptor, props, setup };
}

test('a profile reminder delays marking points as shown until the popup is actually visible', async () => {
    const state = popupState({ initial: data([points]) });
    const view = popupComponent(state, true);
    await state.refresh();
    await Vue.nextTick();
    assert.equal(state.storage.size, 0);
    view.props.paused = false;
    await Vue.nextTick();
    assert.deepEqual(JSON.parse(state.storage.get('dny:dashboard-popups:member:1')).ids, [points.id]);
    assert.equal(state.popup.value.id, points.id);
    state.unmount();
});

test('a birthday greeting cannot mark points as shown before the points popup takes its turn', async () => {
    const state = popupState();
    popupComponent(state);
    await state.refresh();
    await Vue.nextTick();
    assert.equal(state.storage.size, 0);
    state.dismiss();
    await Vue.nextTick();
    assert.equal(state.popup.value.type, 'monthly_points');
    assert.deepEqual(JSON.parse(state.storage.get('dny:dashboard-popups:member:1')).ids, [birthday.id, points.id]);
    state.unmount();
});

async function renderPopup(popup, paused = false) {
    const view = popupComponent({ popup: Vue.ref(popup), dismiss: () => {}, markShown: () => {} }, paused);
    const render = new Function('Vue', compile(view.descriptor.template.content, { mode: 'function', prefixIdentifiers: true }).code)(Vue);
    const app = Vue.createSSRApp({ render: () => render(Vue.proxyRefs({ ...view.setup, paused }), []) });
    app.component('v-dialog', {
        props: ['modelValue'], setup: (props, { slots }) => () => props.modelValue ? Vue.h('section', slots.default?.()) : null,
    });
    for (const name of ['v-card', 'v-card-text', 'v-avatar', 'v-icon', 'v-btn', 'v-progress-linear', 'v-card-actions']) {
        app.component(name, { setup: (_, { slots }) => () => Vue.h(name === 'v-btn' ? 'button' : 'div', slots.default?.()) });
    }
    for (const name of ['BirthdayIllustration', 'MonthlyPointsIllustration']) {
        const illustration = parse(source(`shared/components/${name}.vue`)).descriptor;
        app.component(name, {
            render: new Function('Vue', compile(illustration.template.content, { mode: 'function', prefixIdentifiers: true }).code)(Vue),
        });
    }
    return renderToString(app);
}

test('birthday illustration is decorative, local, and appears on member and admin birthday popups', async () => {
    const html = await renderPopup(birthday);
    assert.match(html, /<svg[^>]*viewBox="0 0 320 180"/);
    assert.match(html, /aria-hidden="true"/);
    assert.match(html, /focusable="false"/);
    assert.match(html, /Selamat ulang tahun, Ayu!/);
    assert.match(html, />Tutup</);
    assert.doesNotMatch(html, /<image|<img|<iframe|(?:src|href)="https?:/);
    const pointHtml = await renderPopup(points);
    assert.match(pointHtml, /monthly-points-illustration/);
    assert.doesNotMatch(pointHtml, /birthday-illustration/);
    const admin = await renderPopup({
        id: 'birthdays', type: 'birthdays', title: 'Mitra Ulang Tahun Hari Ini', message: '1 mitra',
        members: [{ id: 1, name: 'Ayu', code: '0001/0000/0000', level: 'Distributor', mobile_phone: '08123', contact_url: 'https://wa.me/628123' }],
    });
    assert.match(admin, /<svg/);
    assert.match(admin, /Mitra Ulang Tahun Hari Ini/);
    assert.match(admin, /birthday-list/);
    assert.match(admin, /08123/);
    assert.match(admin, /href="https:\/\/wa.me\/628123"/);
    assert.match(admin, />Hubungi</);
    assert.doesNotMatch(await renderPopup(birthday, true), /<svg/);
});

test('profile reminder pauses popup display and member point message shows actual progress', async () => {
    assert.doesNotMatch(await renderPopup(points, true), /Kurang 20/);
    const html = await renderPopup(points);
    assert.match(html, /Kurang 20 poin lagi!/);
    assert.match(html, /30 \/ 50 poin/);
    assert.match(html, /Lihat Poin Bulanan/);
    assert.match(source('member/pages/Dashboard.vue'), /<DashboardPopups panel="member" :paused="showReminderModal"/);
    assert.match(source('admin/pages/Dashboard.vue'), /<DashboardPopups panel="admin"/);
});

test('admin birthday names are escaped and contacts are displayed without exposing birth years', async () => {
    const html = await renderPopup({
        id: 'birthdays', type: 'birthdays', title: 'Mitra Ulang Tahun Hari Ini', message: '1 mitra',
        members: [{ id: 1, name: '<script>alert(1)</script>', code: '0001/0000/0000', level: 'Distributor', mobile_phone: '08123', contact_url: null }],
    });
    assert.doesNotMatch(html, /<script>/);
    assert.match(html, /&lt;script&gt;/);
    assert.match(html, /0001\/0000\/0000/);
});
