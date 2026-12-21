import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse } from '@vue/compiler-sfc';
import ts from 'typescript';
import { computed, reactive, ref } from 'vue';

const source = path => readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), 'utf8');
const transpile = code => ts.transpileModule(code, {
    compilerOptions: { target: ts.ScriptTarget.ESNext, module: ts.ModuleKind.CommonJS },
}).outputText;
const evaluate = (code, dependencies) => new Function(...Object.keys(dependencies), code)(...Object.values(dependencies));

const page = parse(source('admin/pages/report/member-rankings/[report].vue')).descriptor;

function reportPage(report, initialPeriod = false) {
    const route = reactive({ params: { report } });
    class JakartaMonthBoundary extends Intl.DateTimeFormat {
        formatToParts(date = new Date('2026-11-30T17:00:00Z')) {
            return super.formatToParts(date);
        }
    }
    const state = evaluate(
        transpile(page.scriptSetup.content.replace(/^import .+$/gm, ''))
            + '\nreturn { year, month, report, params, headers, exportFileName };',
        { computed, ref, useRoute: () => route, useFormatter: () => ({ formatPrice: String }), Intl: { DateTimeFormat: JakartaMonthBoundary } },
    );
    if (!initialPeriod) {
        state.year.value = 2026;
        state.month.value = 10;
    }
    return { route, ...state };
}

test('four report URLs select distinct columns and annual points only uses the year', () => {
    const state = reportPage('purchases');
    for (const [report, monthly, metrics] of [
        ['purchases', true, ['purchase_amount']],
        ['recruitment', true, ['recruit_count']],
        ['monthly-rewards', true, ['monthly_points', 'reward_amount']],
        ['annual-points', false, ['annual_points']],
    ]) {
        state.route.params.report = report;
        assert.deepEqual(state.params.value, { report, year: 2026, ...(monthly ? { month: 10 } : {}) });
        assert.deepEqual(state.headers.value.map(header => header.key), ['name', 'level', 'code', 'area', ...metrics]);
    }
    assert.equal(state.exportFileName('all'), 'dny-annual-points-2026.xlsx');
});

test('Mitra Belum Belanja defaults to the current Jakarta month and follows month and year changes', () => {
    const state = reportPage('no-purchases', true);
    assert.equal(state.report.value?.title, 'Mitra Belum Belanja');
    assert.deepEqual(state.params.value, { report: 'no-purchases', year: 2026, month: 12 });
    assert.deepEqual(state.headers.value.map(header => header.key), ['name', 'level', 'code', 'area']);
    state.month.value = 11;
    state.year.value = 2027;
    assert.deepEqual(state.params.value, { report: 'no-purchases', year: 2027, month: 11 });
    assert.equal(state.exportFileName('all'), 'dny-no-purchases-2027-11.xlsx');
});

async function exportReportRows(report, filters = {}) {
    const state = reportPage(report);
    assert.match(page.template.content, /:export-all-without-filters="false"/);
    const setup = parse(source('shared/components/BaseDataTable.vue')).descriptor.scriptSetup.content;
    const table = ts.createSourceFile('BaseDataTable.ts', setup, ts.ScriptTarget.Latest, true, ts.ScriptKind.TS);
    const exportDeclarations = new Set(['supportedFilterOperators', 'buildQueryParams', 'exportColumns', 'getNestedValue', 'exportData']);
    const code = table.statements.filter(statement => ts.isVariableStatement(statement)
        && statement.declarationList.declarations.some(declaration => exportDeclarations.has(declaration.name.getText(table))));

    let workbook;
    let filename;
    let requested;
    const exports = {};
    evaluate(transpile(source('shared/utils/simpleXlsx.ts')), {
        exports,
        URL: { createObjectURL: blob => { workbook = blob; return 'blob:export'; }, revokeObjectURL: () => {} },
        document: {
            createElement: () => ({ setAttribute: (name, value) => { if (name === 'download') filename = value; }, click: () => {} }),
            body: { appendChild: () => {}, removeChild: () => {} },
        },
    });
    const props = {
        title: state.report.value.title, url: '/admin/reports/member-rankings', headers: state.headers.value,
        queryParams: state.params.value, exportFileName: state.exportFileName, exportAllWithoutFilters: false,
    };
    const exportData = evaluate(transpile(code.map(statement => statement.getText(table)).join('\n')) + '\nreturn exportData;', {
        props, computed, debouncedSearch: ref('Citra'), searchableFields: ref(''), currentFilters: ref(filters),
        visibleColumns: ref(props.headers.map(header => header.key)), lastOptions: ref({ page: 2, itemsPerPage: 1 }),
        isExporting: ref(false), snackbar: { showMessage: () => {}, showError: message => assert.fail(message) },
        api: { get: async (url, { params }) => {
            requested = [url, params];
            return { data: { data: { results: [
                { level: 'Distributor', name: 'Citra Pagi', id: 7654321, code: '0001/0000/0000', area: 'Surabaya', purchase_amount: 175 },
                { level: 'Distributor', name: '=Citra Siang', id: 2, code: '0002/0000/0000', area: '-', purchase_amount: 90 },
            ] } } };
        } },
        downloadXlsx: exports.downloadXlsx,
    });

    await exportData('all');
    return { props, state, requested, filename, zip: Buffer.from(await workbook.arrayBuffer()) };
}

test('all-row export keeps the report period and search and writes a typed Excel workbook', async () => {
    const { props, state, requested, filename, zip } = await exportReportRows('purchases');
    assert.deepEqual(requested, [props.url, {
        search: 'Citra', sort: undefined, ...state.params.value, pagination: false, pagination_bool: false,
    }]);
    assert.equal(filename, 'dny-purchases-2026-10.xlsx');
    assert.equal(zip.readUInt32LE(), 0x04034b50);
    const xml = zip.toString('utf8');
    assert.match(xml, /t="inlineStr"[^>]*><is><t xml:space="preserve">0001\/0000\/0000<\/t>/);
    assert.match(xml, /t="inlineStr"[^>]*><is><t xml:space="preserve">=Citra Siang<\/t>/);
    assert.doesNotMatch(xml, />ID<|>7654321</);
    assert.match(xml, /r="E2" s="3"><v>175<\/v>/);
});

test('Mitra Belum Belanja exports the selected month, filters, and four member columns', async () => {
    const { props, requested, filename, zip } = await exportReportRows('no-purchases', { 'level[eq]': 'DST', 'area[like]': 'Surabaya' });
    assert.deepEqual(requested, [props.url, {
        report: 'no-purchases', year: 2026, month: 10, search: 'Citra', sort: undefined,
        'filter[level_code]': 'DST', 'filter[city_name][like]': '%Surabaya%', pagination: false, pagination_bool: false,
    }]);
    assert.equal(filename, 'dny-no-purchases-2026-10.xlsx');
    const xml = zip.toString('utf8');
    assert.match(xml, /Kode Mitra/);
    assert.match(xml, /0001\/0000\/0000/);
    assert.doesNotMatch(xml, /Pembelanjaan \(Rp\)|>7654321<|r="E[12]"/);
});
