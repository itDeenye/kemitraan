import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import test from 'node:test';
import { parse } from '@vue/compiler-sfc';
import ts from 'typescript';
import { computed, ref } from 'vue';

const resource = (path) => new URL(`../../resources/js/${path}`, import.meta.url);
const source = (path) => readFileSync(resource(path), 'utf8');
const transpile = (code) => ts.transpileModule(code, {
    compilerOptions: { target: ts.ScriptTarget.ESNext, module: ts.ModuleKind.CommonJS },
}).outputText;

function loadReport(monthlyProgress) {
    const page = 'admin/pages/rewards/monthly-point-achievement-report.vue';
    assert.ok(existsSync(resource(page)), 'Monthly points needs its own admin page');
    const view = parse(source('admin/components/rewards/PointAchievementReport.vue')).descriptor;
    class JakartaMonthBoundary extends Intl.DateTimeFormat {
        formatToParts(date = new Date('2026-12-31T17:00:00Z')) {
            return super.formatToParts(date);
        }
    }
    const { useDateFilter, PROJECT_START_YEAR } = new Function('ref', `${transpile(source('shared/composables/useDateFilter.ts')
        .replace(/^import .+$/gm, '').replace(/^export /gm, ''))}
        return { useDateFilter, PROJECT_START_YEAR };`)(ref);
    const evaluate = new Function('computed', 'ref', 'defineProps', 'useFormatter', 'useDateFilter', 'Intl', 'PROJECT_START_YEAR',
        `${transpile(view.scriptSetup.content.replace(/^import .+$/gm, ''))}
        return { extraParams, selectedYear, selectedMonth, selectedYearFrom, selectedMonthFrom, headers, endpoint, detailOpen, detailParams, openDetail }; `);
    const model = evaluate(computed, ref, () => ({ monthlyProgress }), () => ({
        formatPrice: String, formatDateTime: String,
    }), useDateFilter, { DateTimeFormat: JakartaMonthBoundary }, PROJECT_START_YEAR);

    return { ...model, template: view.template.content };
}

test('progress report requests only the selected Jakarta month and year', () => {
    const model = loadReport(true);

    assert.equal(model.endpoint.value, '/admin/rewards/monthly-point-achievements');
    assert.deepEqual(model.extraParams.value, { year_from: 2027, month_from: 1, year_to: 2027, month_to: 1 });

    model.selectedYear.value = 2026;
    model.selectedMonth.value = 11;
    assert.deepEqual(model.extraParams.value, { year_from: 2026, month_from: 11, year_to: 2026, month_to: 11 });
    assert.match(model.template, /v-model="selectedMonth"/);
    assert.match(model.template, /v-model="selectedYear"/);
});

test('progress report table and Excel omit customers and the provisional label', () => {
    const model = loadReport(true);

    assert.doesNotMatch(model.template, /item\.is_provisional|>\s*Berjalan\s*</);
    assert.ok(!model.headers.some((header) => header.key === 'customer_count'));
    assert.equal(model.headers.find((header) => header.key === 'created_at').title, 'Waktu Pencapaian Terakhir');
    assert.equal(model.headers.find((header) => header.key === 'actions').export, false);
    assert.equal(model.headers.find((header) => header.key === 'period').exportValue({
        period: { year: 2026, month: 11 }, is_provisional: true,
    }), 'November 2026');
});

test('detail opens the log for the selected row member and period', () => {
    const model = loadReport(true);

    assert.equal(model.detailOpen.value, false);
    assert.match(model.template, /monthly-point-achievements\/logs/);
    model.openDetail({ member: { id: 8, name: 'Dewi', code: '0007/0000/0000' }, period: { year: 2026, month: 11 } });
    assert.equal(model.detailOpen.value, true);
    assert.deepEqual(model.detailParams.value, { member_id: 8, year: 2026, month: 11 });
});

test('detail icon keeps its square size inside the table cell alignment wrapper', () => {
    const model = loadReport(true);
    const actionSlot = model.template.match(/#item\.actions[^>]*>([\s\S]*?)<\/template>/)?.[1];

    assert.match(actionSlot, /<div class="d-flex justify-center">\s*<v-btn/);
    assert.match(actionSlot, /:width="36"/);
    assert.match(actionSlot, /:height="36"/);
    assert.match(actionSlot, /class="rounded flex-shrink-0"/);
    assert.ok(model.headers.find((header) => header.key === 'actions').minWidth >= 70);
});

test('original achievement report keeps a period range and the customer column', () => {
    const model = loadReport(false);

    assert.equal(model.endpoint.value, '/admin/rewards/point-achievements');
    assert.ok(model.headers.some((header) => header.key === 'customer_count'));
    assert.equal(model.headers.find((header) => header.key === 'created_at').title, 'Waktu Pencapaian');
    assert.ok(!model.headers.some((header) => header.key === 'actions'));
    const { year_to, month_to } = model.extraParams.value;
    model.selectedYearFrom.value = 2026;
    model.selectedMonthFrom.value = 11;
    assert.deepEqual(model.extraParams.value, { year_from: 2026, month_from: 11, year_to, month_to });
});
