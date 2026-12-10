import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const Vue = require('vue');
const source = path => readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), 'utf8');
const transpile = code => ts.transpileModule(code, {
    compilerOptions: { target: ts.ScriptTarget.ESNext, module: ts.ModuleKind.CommonJS },
}).outputText;
const flush = () => new Promise(resolve => setImmediate(resolve));

function script(path) {
    const content = parse(source(path)).descriptor.scriptSetup.content;
    const file = ts.createSourceFile('component.ts', content, ts.ScriptTarget.Latest, true, ts.ScriptKind.TS);
    return file.statements.filter(item => !ts.isImportDeclaration(item)).map(item => item.getText(file)).join('\n');
}

function memberHeaders(referenceService) {
    const content = parse(source('admin/pages/partnership/members.vue')).descriptor.scriptSetup.content;
    const file = ts.createSourceFile('page.ts', content, ts.ScriptTarget.Latest, true, ts.ScriptKind.TS);
    const declaration = file.statements.find(item => ts.isVariableStatement(item)
        && item.declarationList.declarations.some(item => item.name.getText(file) === 'headers'));
    return new Function('referenceService', `${transpile(declaration.getText(file))}\nreturn headers;`)(referenceService);
}

function dialog(currentFilters = {}, service = {}) {
    const requests = [], events = [];
    const headers = memberHeaders({
        getProvinces: async () => [{ id: 9, name: 'Jawa Barat' }, { id: 35, name: 'Jawa Timur' }],
        getCities: id => new Promise((resolve, reject) => requests.push({ type: 'city', id, resolve, reject })),
        getDistricts: id => new Promise((resolve, reject) => requests.push({ type: 'district', id, resolve, reject })),
        getSubdistricts: id => new Promise((resolve, reject) => requests.push({ type: 'subdistrict', id, resolve, reject })),
        ...service,
    });
    const props = Vue.reactive({ modelValue: false, columns: headers, currentFilters });
    const component = new Function('exports', 'ref', 'computed', 'watch', 'defineProps', 'defineEmits', `${transpile(script('shared/components/FilterDialog.vue'))}
        return { filters, loadedOptions, loadingOptions, optionErrors, setSelectValue, clearColumn, clearAll, apply, close, selectPlaceholder };`)(
        {}, Vue.ref, Vue.computed, Vue.watch, () => props, () => (...args) => events.push(args),
    );
    return { ...component, props, headers, requests, events };
}

test('Data Mitra adds searchable region selects without adding table/export columns', async () => {
    for (const path of ['shared/components/FilterDialog.vue', 'shared/components/BaseDataTable.vue', 'admin/pages/partnership/members.vue']) {
        const { descriptor } = parse(source(path));
        const compiled = compileScript(descriptor, { id: 'region-test' });
        assert.deepEqual(compileTemplate({ source: descriptor.template.content, filename: path, id: 'region-test', compilerOptions: { bindingMetadata: compiled.bindings } }).errors, []);
    }
    const page = dialog();
    const province = page.headers.find(col => col.key === 'province_id');
    const city = page.headers.find(col => col.key === 'city_id');
    const district = page.headers.find(col => col.key === 'district_id');
    const subdistrict = page.headers.find(col => col.key === 'subdistrict_id');
    assert.equal(page.loadedOptions.value.status, undefined);
    assert.equal(page.loadedOptions.value.level, undefined);
    assert.equal(city.dependsOn, province.key);
    assert.equal(district.dependsOn, city.key);
    assert.equal(subdistrict.dependsOn, district.key);
    for (const col of [province, city, district, subdistrict]) {
        assert.equal(col.filter, true);
        assert.equal(col.type, 'select');
        assert.equal(col.visible, false);
        assert.equal(col.export, false);
    }
    page.props.modelValue = true;
    await flush();
    assert.deepEqual(page.loadedOptions.value.province_id, [{ value: '9', label: 'Jawa Barat' }, { value: '35', label: 'Jawa Timur' }]);
    assert.equal(page.requests.length, 0);
    assert.equal(page.selectPlaceholder(city), 'Pilih Provinsi terlebih dahulu');
    assert.equal(page.selectPlaceholder(district), 'Pilih Kabupaten/Kota terlebih dahulu');
    assert.equal(page.selectPlaceholder(subdistrict), 'Pilih Kecamatan terlebih dahulu');
    page.setSelectValue(province, '35');
    assert.equal(page.requests[0].id, '35');
    page.requests[0].resolve([{ id: 3578, name: 'Kota Surabaya' }]);
    await flush();
    assert.deepEqual(page.loadedOptions.value.city_id, [{ value: '3578', label: 'Kota Surabaya' }]);
    page.setSelectValue(city, '3578');
    assert.equal(page.requests[1].id, '3578');
    page.requests[1].resolve([{ id: '357801', name: 'Karang Pilang' }]);
    await flush();
    assert.deepEqual(page.loadedOptions.value.district_id, [{ value: '357801', label: 'Karang Pilang' }]);
    page.setSelectValue(district, '357801');
    assert.equal(page.requests[2].id, '357801');
    page.requests[2].resolve([{ id: 35780101, name: 'Kebraon' }]);
    await flush();
    assert.deepEqual(page.loadedOptions.value.subdistrict_id, [{ value: '35780101', label: 'Kebraon' }]);
    page.setSelectValue(subdistrict, '35780101');
    page.apply();
    assert.deepEqual(page.events.find(([event]) => event === 'apply'), ['apply', {
        'province_id[eq]': '35', 'city_id[eq]': '3578', 'district_id[eq]': '357801', 'subdistrict_id[eq]': '35780101',
    }]);
    page.props.modelValue = false;
    await flush();
    assert.equal(page.loadedOptions.value.status, undefined);
    assert.equal(page.loadedOptions.value.level, undefined);
});

test('reopening keeps all four selected regions and switching city or province clears every descendant', async () => {
    const current = {
        'province_id[eq]': '9', 'city_id[eq]': '376', 'district_id[eq]': '5218', 'subdistrict_id[eq]': '60281',
    };
    const page = dialog(current);
    page.props.modelValue = true;
    await flush();
    assert.deepEqual(page.requests.map(({ type, id }) => [type, id]), [['city', '9'], ['district', '376'], ['subdistrict', '5218']]);
    for (const [key, value] of Object.entries(current)) assert.equal(page.filters.value[key.replace('[eq]', '')].value, value);
    page.requests[0].resolve([{ id: 376, name: 'Kabupaten Purwakarta' }]);
    page.requests[1].resolve([{ id: '5218', name: 'Purwakarta' }]);
    page.requests[2].resolve([{ id: 60281, name: 'Nagrikaler' }]);
    await flush();
    page.setSelectValue(page.headers.find(col => col.key === 'city_id'), '377');
    assert.equal(page.filters.value.district_id.value, null);
    assert.equal(page.filters.value.subdistrict_id.value, null);
    assert.deepEqual(page.loadedOptions.value.subdistrict_id, []);
    assert.equal(page.requests[3].id, '377');
    page.setSelectValue(page.headers.find(col => col.key === 'province_id'), '35');
    for (const key of ['city_id', 'district_id', 'subdistrict_id']) assert.equal(page.filters.value[key].value, null);
    page.requests[3].resolve([{ id: 'other', name: 'Stale District' }]);
    page.requests[4].resolve([{ id: 3578, name: 'Kota Surabaya' }]);
    await flush();
    assert.deepEqual(page.loadedOptions.value.district_id, []);
    assert.deepEqual(page.loadedOptions.value.city_id, [{ value: '3578', label: 'Kota Surabaya' }]);
    assert.deepEqual(page.props.currentFilters, current);
    page.props.modelValue = false;
    await flush();
});

test('switching or clearing district resets only its village and rejects old village responses', async () => {
    const page = dialog({ 'province_id[eq]': '9', 'city_id[eq]': '376', 'district_id[eq]': '5218', 'subdistrict_id[eq]': '60281' });
    page.props.modelValue = true;
    await flush();
    page.setSelectValue(page.headers.find(col => col.key === 'district_id'), '5219');
    assert.equal(page.filters.value.subdistrict_id.value, null);
    assert.equal(page.requests[3].id, '5219');
    page.requests[3].resolve([{ id: 60282, name: 'New Village' }]);
    await flush();
    page.requests[2].resolve([{ id: 60281, name: 'Old Village' }]);
    await flush();
    assert.deepEqual(page.loadedOptions.value.subdistrict_id, [{ value: '60282', label: 'New Village' }]);
    page.setSelectValue(page.headers.find(col => col.key === 'subdistrict_id'), '60282');
    page.clearColumn('district_id');
    assert.equal(page.filters.value.subdistrict_id.value, null);
    assert.equal(page.filters.value.city_id.value, '376');
    assert.equal(page.filters.value.province_id.value, '9');
    assert.deepEqual(page.loadedOptions.value.subdistrict_id, []);
    page.clearAll();
    page.apply();
    assert.deepEqual(page.events.find(([event]) => event === 'apply'), ['apply', {}]);
    page.props.modelValue = false;
    await flush();
});

test('changing province resets the city and ignores older city responses', async () => {
    const page = dialog({ 'province_id[eq]': '9', 'city_id[eq]': '376', 'status[eq]': 1 });
    page.props.modelValue = true;
    await flush();
    assert.equal(page.filters.value.city_id.value, '376');
    page.setSelectValue(page.headers.find(col => col.key === 'province_id'), '35');
    assert.equal(page.filters.value.city_id.value, null);
    assert.equal(page.loadingOptions.value.city_id, true);
    page.requests.find(request => request.type === 'city' && request.id === '35').resolve([{ id: 3578, name: 'Kota Surabaya' }]);
    await flush();
    page.requests[0].resolve([{ id: 376, name: 'Kabupaten Purwakarta' }]);
    await flush();
    assert.deepEqual(page.loadedOptions.value.city_id, [{ value: '3578', label: 'Kota Surabaya' }]);
    assert.equal(page.filters.value.status.value, 1);
    page.props.modelValue = false;
    await flush();
});

test('reset province clears its city, reset all preserves no filters, and cancelled edits do not apply', async () => {
    const current = { 'province_id[eq]': '9', 'city_id[eq]': '376', 'name[like]': '%Siti%' };
    const page = dialog(current);
    page.props.modelValue = true;
    await flush();
    page.clearColumn('province_id');
    assert.equal(page.filters.value.city_id.value, null);
    page.requests[0].resolve([{ id: 376, name: 'Kabupaten Purwakarta' }]);
    await flush();
    assert.deepEqual(page.loadedOptions.value.city_id, []);
    page.clearAll();
    assert.ok(Object.values(page.filters.value).every(entry => entry.value === null));
    page.close();
    assert.equal(page.events.some(([event]) => event === 'apply'), false);
    assert.deepEqual(page.props.currentFilters, current);
    page.props.modelValue = false;
    await flush();
    page.props.modelValue = true;
    await flush();
    assert.equal(page.filters.value.city_id.value, '376');
    const reopenedCityRequest = page.requests.filter(request => request.type === 'city').at(-1);
    assert.equal(reopenedCityRequest.id, '9');
    reopenedCityRequest.resolve([{ id: 376, name: 'Kabupaten Purwakarta' }]);
    await flush();
    page.props.modelValue = false;
    await flush();
});

test('failed region lookups show an error and reopening safely retries', async () => {
    const page = dialog({ 'province_id[eq]': '9' });
    page.props.modelValue = true;
    await flush();
    page.requests[0].reject(new Error('Unavailable'));
    await flush();
    assert.match(page.optionErrors.value.city_id, /Gagal memuat/);
    assert.equal(page.loadingOptions.value.city_id, false);
    page.props.modelValue = false;
    await flush();
    page.props.modelValue = true;
    await flush();
    assert.equal(page.optionErrors.value.city_id, undefined);
    page.props.modelValue = false;
    await flush();
    page.requests[1].resolve([{ id: 376, name: 'Kabupaten Purwakarta' }]);
    await flush();
    assert.deepEqual(page.loadedOptions.value.city_id, []);
});

test('region filters use server pagination and readable chips; removing province also removes city', async () => {
    const props = Vue.reactive({
        url: '/admin/partnership/members', queryParams: {}, search: '', selected: [], headers: memberHeaders({}),
    });
    const requests = [], events = [];
    const page = new Function('ref', 'computed', 'watch', 'defineProps', 'defineEmits', 'defineExpose', 'api', 'useSnackbarStore', `${transpile(script('shared/components/BaseDataTable.vue'))}
        return { currentFilters, lastOptions, handleApplyFilters, handleFilterOptions, getFilterDisplayValue, removeFilter };`)(
        Vue.ref, Vue.computed, Vue.watch, () => props, () => (...args) => events.push(args), () => {},
        { get: async (url, { params }) => { requests.push({ url, params }); return { data: { data: { results: [], pagination: { total_data: 0 } } } }; } },
        () => ({ showError: () => {} }),
    );
    page.lastOptions.value = { page: 5, itemsPerPage: 10, sortBy: [] };
    page.handleApplyFilters({
        'province_id[eq]': '9', 'city_id[eq]': '376', 'district_id[eq]': '5218', 'subdistrict_id[eq]': '60281',
        'status[eq]': 0, 'level[eq]': 'DST',
    });
    await flush();
    assert.equal(requests[0].params.page, 1);
    assert.equal(requests[0].params['filter[province_id]'], '9');
    assert.equal(requests[0].params['filter[city_id]'], '376');
    assert.equal(requests[0].params['filter[district_id]'], '5218');
    assert.equal(requests[0].params['filter[subdistrict_id]'], '60281');
    assert.equal(requests[0].params['filter[status]'], 0);
    assert.equal(requests[0].params['filter[level_code]'], 'DST');
    page.handleFilterOptions('province_id', [{ value: '9', label: 'Jawa Barat' }]);
    page.handleFilterOptions('city_id', [{ value: '376', label: 'Kabupaten Purwakarta' }]);
    page.handleFilterOptions('city_id', [{ value: '3578', label: 'Kota Surabaya' }]);
    page.handleFilterOptions('district_id', [{ value: '5218', label: 'Purwakarta' }]);
    page.handleFilterOptions('subdistrict_id', [{ value: '60281', label: 'Nagrikaler' }]);
    assert.equal(page.getFilterDisplayValue('province_id[eq]', '9'), 'Jawa Barat');
    assert.equal(page.getFilterDisplayValue('city_id[eq]', '376'), 'Kabupaten Purwakarta');
    assert.equal(page.getFilterDisplayValue('district_id[eq]', '5218'), 'Purwakarta');
    assert.equal(page.getFilterDisplayValue('subdistrict_id[eq]', '60281'), 'Nagrikaler');
    assert.equal(page.getFilterDisplayValue('status[eq]', '0'), 'Tidak Aktif');
    page.removeFilter('province_id[eq]');
    await flush();
    assert.equal(requests.length, 2);
    assert.equal(requests[1].params['filter[province_id]'], undefined);
    assert.equal(requests[1].params['filter[city_id]'], undefined);
    assert.equal(requests[1].params['filter[district_id]'], undefined);
    assert.equal(requests[1].params['filter[subdistrict_id]'], undefined);
    assert.deepEqual(page.currentFilters.value, { 'status[eq]': 0, 'level[eq]': 'DST' });
    assert.equal(events.filter(([event]) => event === 'update:filters').length, 2);
});
