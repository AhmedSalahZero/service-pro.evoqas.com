// ══════════════════════════════════════════════════════════════════
//  expenseReportsBreakevenPages.test.js
//
//  The Expenses Reports builder and the Breakeven screen, by really clicking
//  (Pages/ExpenseAnalysis/Reports.vue, Pages/ExpenseAnalysis/Breakeven.vue):
//
//  Reports
//   - one button per report type; the right controls for each type
//   - Run sends the form to the right address (dates start on the data range)
//   - category / sub-category / item tables, trend with growth and item
//     expand, period comparison with total change and N/A, min/avg/max with
//     outlier expand
//   - Export goes to the export address with the chosen values
//  Breakeven
//   - warning when there is no sales data
//   - Calculate sends the dates; status Healthy / Caution / At Risk
//   - fixed / variable shares, N/A handling, "cannot calculate" panel
//   - Fixed / Variable filter on the item table
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

import axios from 'axios'
import ReportsPage from '../../resources/js/Pages/ExpenseAnalysis/Reports.vue'
import BreakevenPage from '../../resources/js/Pages/ExpenseAnalysis/Breakeven.vue'
import { openPage } from './_pageHelpers.js'

let wrappers = []
const btn = (w, txt) => w.findAll('button').find((b) => b.text().trim() === txt)

beforeEach(() => {
    vi.clearAllMocks()
    window.Chart = class { destroy() {} update() {} }
    const fake = () => new Proxy(function () {}, { get: () => fake(), apply: () => fake() })
    HTMLCanvasElement.prototype.getContext = () => fake()
    vi.spyOn(console, 'error').mockImplementation(() => {})
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.restoreAllMocks() })

// ───────────────────────── Reports ─────────────────────────
describe('Expenses — Reports', () => {
    const LABELS = ['Category Breakdown', 'Sub-Category Breakdown', 'Item Breakdown', 'Trend Analysis', 'Period Comparison', 'Min / Avg / Max & Outliers']
    const open = () => {
        const w = openPage(ReportsPage, { company: { id: 7, name: 'Acme Co' }, minDate: '2026-01-01', maxDate: '2026-06-30', categories: ['Salaries', 'Rent'] })
        wrappers.push(w); return w
    }
    const pick = (w, label) => btn(w, label).trigger('click')
    async function run(w, type, label, payload) {
        axios.post.mockResolvedValueOnce({ data: { result: payload, total_expense: 10_000, total_revenue: 40_000 } })
        await pick(w, label)
        await btn(w, 'Run Report').trigger('click'); await flushPromises()
    }

    test('one button per report type', () => {
        const w = open()
        for (const l of LABELS) expect(btn(w, l)).toBeTruthy()
    })

    test('empty state before a run; dates start on the data range', () => {
        const w = open()
        const [from, to] = w.findAll('input[type=date]')
        expect(from.element.value).toBe('2026-01-01')
        expect(to.element.value).toBe('2026-06-30')
        expect(w.findAll('table')).toHaveLength(0)
    })

    test('controls follow the report type', async () => {
        const w = open()
        const hasCat = () => w.text().includes('All Categories')
        const hasPeriod = () => w.text().includes('Semi-Annually')
        const hasCompare = () => w.text().includes('Sub Category') && w.findAll('input[type=date]').length === 4
        expect(hasCat()).toBe(false); expect(hasPeriod()).toBe(false)
        await pick(w, 'Item Breakdown'); expect(hasCat()).toBe(true); expect(hasPeriod()).toBe(false)
        await pick(w, 'Trend Analysis'); expect(hasCat()).toBe(true); expect(hasPeriod()).toBe(true)
        await pick(w, 'Min / Avg / Max & Outliers'); expect(hasCat()).toBe(true); expect(hasPeriod()).toBe(false)
        await pick(w, 'Period Comparison'); expect(hasCompare()).toBe(true); expect(hasCat()).toBe(false)
        await pick(w, 'Category Breakdown'); expect(hasCompare()).toBe(false)
    })

    test('Run sends the whole form to the right address', async () => {
        const w = open()
        await run(w, 'item', 'Item Breakdown', [])
        const [url, body] = axios.post.mock.calls[0]
        expect(url).toBe('/companies/7/expenses/reports/run')
        expect(body).toMatchObject({ report_type: 'item_breakdown', date_from: '2026-01-01', date_to: '2026-06-30', category: '', period: 'monthly' })
    })

    test('the chosen category goes with the request', async () => {
        const w = open()
        await pick(w, 'Item Breakdown')
        await w.find('select').setValue('Rent')
        axios.post.mockResolvedValueOnce({ data: { result: [], total_expense: 0, total_revenue: 0 } })
        await btn(w, 'Run Report').trigger('click'); await flushPromises()
        expect(axios.post.mock.calls[0][1].category).toBe('Rent')
    })

    test('Run Report reads Running... while waiting', async () => {
        const w = open()
        let release; axios.post.mockReturnValueOnce(new Promise((r) => { release = r }))
        await btn(w, 'Run Report').trigger('click')
        expect(btn(w, 'Running...')).toBeTruthy()
        release({ data: { result: [], total_expense: 0, total_revenue: 0 } }); await flushPromises()
        expect(btn(w, 'Run Report')).toBeTruthy()
    })

    test('a failed run leaves the builder usable', async () => {
        const w = open()
        axios.post.mockRejectedValueOnce(new Error('x'))
        await btn(w, 'Run Report').trigger('click'); await flushPromises()
        expect(btn(w, 'Run Report')).toBeTruthy()
        expect(w.findAll('button').some((b) => /Export/.test(b.text()))).toBe(false)
    })

    test('category breakdown: rows with amounts and shares; totals in the header', async () => {
        const w = open()
        await run(w, 'c', 'Category Breakdown', [
            { category: 'Salaries', total: 7_000, pct_of_expense: 70, pct_of_revenue: 17.5 },
            { category: 'Rent', total: 3_000, pct_of_expense: 30, pct_of_revenue: 7.5 },
        ])
        const t = w.text()
        expect(t).toContain('Salaries'); expect(t).toContain('7,000'); expect(t).toContain('70%'); expect(t).toContain('17.5%')
        expect(t).toContain('10,000')           // total expense
        expect(t).toContain('Revenue')
        expect(t).toContain('40,000')
    })

    test('revenue is left out of the header when there is none', async () => {
        const w = open()
        axios.post.mockResolvedValueOnce({ data: { result: [], total_expense: 10_000, total_revenue: 0 } })
        await btn(w, 'Run Report').trigger('click'); await flushPromises()
        expect(w.text()).not.toContain('Revenue:')
    })

    test('sub-category and item breakdown tables', async () => {
        const w = open()
        await run(w, 's', 'Sub-Category Breakdown', [{ category: 'Salaries', sub_category: 'Bonus', total: 900, pct_of_expense: 9, pct_of_revenue: 2.2 }])
        expect(w.find('table').text()).toContain('Bonus')
        await run(w, 'i', 'Item Breakdown', [{ category: 'Rent', item: 'Office', total: 1_200, pct_of_expense: 12, pct_of_revenue: 3 }])
        expect(w.find('table').text()).toContain('Office')
        expect(w.find('table').text()).toContain('1,200')
    })

    test('trend: month headers, growth, and click a category to see its items', async () => {
        const w = open()
        await run(w, 't', 'Trend Analysis', { months: ['2026-01', '2026-02', '2026-03'], rows: [
            { category: 'Salaries', total: 450, months: { '2026-01': 100, '2026-02': 150, '2026-03': 200 },
              items: [{ item: 'Basic pay', total: 450, months: { '2026-01': 100, '2026-02': 150, '2026-03': 200 } }] },
        ] })
        const t = w.find('table').text()
        expect(t).toContain('Jan 2026')
        expect(t).toContain('[GR +50%]')          // 100 → 150
        expect(t).toContain('[GR +33.3%]')        // 150 → 200
        expect(t).not.toContain('Basic pay')
        await w.find('tr.fv-cat-row').trigger('click')
        expect(w.find('table').text()).toContain('Basic pay')
        await w.find('tr.fv-cat-row').trigger('click')
        expect(w.find('table').text()).not.toContain('Basic pay')
    })

    test('trend: growth from a zero month shows +0%, not a crash', async () => {
        const w = open()
        await run(w, 't', 'Trend Analysis', { months: ['2026-01', '2026-02'], rows: [{ category: 'Rent', total: 50, months: { '2026-02': 50 }, items: [] }] })
        expect(w.find('table').text()).toContain('[GR +0%]')
    })

    test('period comparison: totals, signed change, N/A and total change', async () => {
        const w = open()
        await pick(w, 'Period Comparison')
        axios.post.mockResolvedValueOnce({ data: { total_expense: 0, total_revenue: 0, result: {
            type: 'period_comparison', period1: { from: '2025-01-01', to: '2025-03-31' }, period2: { from: '2026-01-01', to: '2026-03-31' },
            rows: [{ label: 'Salaries', period1: 100, period2: 150, change: 50 }, { label: 'Rent', period1: 100, period2: 50, change: -50 }, { label: 'New', period1: 0, period2: 10, change: null }] } } })
        await btn(w, 'Run Report').trigger('click'); await flushPromises()
        const t = w.find('table').text()
        expect(t).toContain('+50%'); expect(t).toContain('-50%'); expect(t).toContain('N/A')
        expect(t).toContain('2025-01-01 → 2025-03-31')
        expect(t).toContain('200')                 // period 1 total
        expect(t).toContain('210')                 // period 2 total
        expect(t).toContain('+5%')                 // (210-200)/200
    })

    test('min / avg / max: values, outlier badge and click to see the months', async () => {
        const w = open()
        await run(w, 'm', 'Min / Avg / Max & Outliers', [
            { category: 'Rent', item: 'Office', min: 10, avg: 20, max: 90, outlier_count: 2, outlier_months: [{ month: '2026-03', value: 90 }, { month: '2026-04', value: 85 }] },
            { category: 'Rent', item: 'Parking', min: 1, avg: 2, max: 3, outlier_count: 0, outlier_months: [] },
        ])
        const t = w.find('table').text()
        expect(t).toContain('2 outliers')
        expect(t).not.toContain('Mar 2026: 90')
        await w.findAll('tr.cursor-pointer')[0].trigger('click')
        expect(w.find('table').text()).toContain('Mar 2026: 90')
        await w.findAll('tr.cursor-pointer')[1].trigger('click')   // no outliers → nothing extra
        expect(w.find('table').text()).not.toContain('Parking: ')
    })

    test('1 outlier is singular', async () => {
        const w = open()
        await run(w, 'm', 'Min / Avg / Max & Outliers', [{ category: 'A', item: 'B', min: 1, avg: 2, max: 3, outlier_count: 1, outlier_months: [{ month: '2026-01', value: 3 }] }])
        expect(w.text()).toContain('1 outlier')
        expect(w.text()).not.toContain('1 outliers')
    })

    test('Export goes to the export address with the chosen values', async () => {
        const w = open()
        await run(w, 'c', 'Category Breakdown', [])
        const loc = { href: '' }
        const saved = window.location
        delete window.location; window.location = loc
        const exp = w.findAll('button').find((b) => /Export/.test(b.text()))
        await exp.trigger('click')
        window.location = saved
        expect(loc.href).toContain('/companies/7/expenses/export-report?')
        expect(loc.href).toContain('report_type=category_breakdown')
        expect(loc.href).toContain('date_from=2026-01-01')
    })
})

// ───────────────────────── Breakeven ─────────────────────────
describe('Expenses — Breakeven', () => {
    const data = (over = {}) => ({
        total_revenue: 100_000, total_expense: 60_000, fixed_total: 40_000, variable_total: 20_000,
        cm_ratio: 80, breakeven_revenue: 50_000, breakeven_pct: 50, safety_margin: 50_000, safety_margin_pct: 50,
        items: [
            { category: 'Rent', item: 'Office', total: 40_000, nature: 'fixed', correlation: 0.1 },
            { category: 'Ops', item: 'Fuel', total: 15_000, nature: 'variable', correlation: 0.92 },
            { category: 'Ops', item: 'Tolls', total: 5_000, nature: 'variable', correlation: null },
        ], ...over,
    })
    const open = (over = {}) => {
        const w = openPage(BreakevenPage, { company: { id: 7, name: 'Acme Co' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31', hasRevenues: true, ...over })
        wrappers.push(w); return w
    }
    async function calc(w, d = data()) {
        axios.post.mockResolvedValueOnce({ data: d })
        await btn(w, 'Calculate Breakeven').trigger('click'); await flushPromises()
    }

    test('warns when there is no sales data', () => {
        expect(open({ hasRevenues: false }).text()).toContain('Sales data required for full breakeven calculation')
        expect(open().text()).not.toContain('Sales data required')
    })

    test('nothing is calculated until the button is clicked; dates start on the defaults', () => {
        const w = open()
        expect(axios.post).not.toHaveBeenCalled()
        expect(w.findAll('input[type=date]')[0].element.value).toBe('2026-01-01')
    })

    test('Calculate sends the dates to the right address; busy text meanwhile', async () => {
        const w = open()
        await w.findAll('input[type=date]')[1].setValue('2026-02-28')
        let release; axios.post.mockReturnValueOnce(new Promise((r) => { release = r }))
        await btn(w, 'Calculate Breakeven').trigger('click')
        expect(btn(w, 'Calculating...')).toBeTruthy()
        release({ data: data() }); await flushPromises()
        expect(axios.post).toHaveBeenCalledWith('/companies/7/expenses/breakeven/calculate', { date_from: '2026-01-01', date_to: '2026-02-28' })
        expect(btn(w, 'Calculate Breakeven')).toBeTruthy()
    })

    test('headline figures and shares', async () => {
        const w = open(); await calc(w)
        const t = w.text()
        expect(t).toContain('100,000'); expect(t).toContain('40,000'); expect(t).toContain('20,000')
        expect(t).toContain('67% of expenses')       // 40/60
        expect(t).toContain('33% of expenses')       // 20/60
        expect(t).toContain('80%')                   // CM ratio
        expect(t).toContain('50,000')
        expect(t).toContain('40% of revenue')        // fixed vs revenue
    })

    test.each([
        [50, 'Healthy'], [80, 'Healthy'], [81, 'Caution'], [90, 'Caution'], [100, 'Caution'], [101, 'At Risk'], [120, 'At Risk'],
    ])('breakeven at %i%% of revenue is "%s"', async (pct, word) => {
        const w = open(); await calc(w, data({ breakeven_pct: pct }))
        expect(w.text()).toContain(word)
    })

    test('safety margin: above breakeven is green, below is red', async () => {
        const w = open(); await calc(w)
        expect(w.text()).toContain('above breakeven')
        const w2 = open(); await calc(w2, data({ safety_margin: -10_000, safety_margin_pct: -10 }))
        expect(w2.text()).toContain('below breakeven')
    })

    test('when breakeven cannot be worked out it says so and shows N/A', async () => {
        const w = open(); await calc(w, data({ cm_ratio: null, breakeven_revenue: null, breakeven_pct: null, safety_margin: null, safety_margin_pct: null }))
        expect(w.text()).toContain('Cannot Calculate Breakeven')
        expect(w.text()).toContain('N/A')
    })

    test('zero revenue or expense never divides by zero', async () => {
        const w = open(); await calc(w, data({ total_revenue: 0, total_expense: 0 }))
        expect(w.text()).toContain('0% of expenses')
        expect(w.text()).not.toContain('NaN')
        expect(w.text()).not.toContain('Infinity')
    })

    test('item table: All / Fixed / Variable filter and counts', async () => {
        const w = open(); await calc(w)
        expect(w.text()).toContain('All (3)'); expect(w.text()).toContain('Fixed (1)'); expect(w.text()).toContain('Variable (2)')
        const rows = () => w.findAll('tbody tr').map((r) => r.text()).join('|')
        expect(rows()).toContain('Office'); expect(rows()).toContain('Fuel')
        await btn(w, 'Fixed (1)').trigger('click')
        expect(rows()).toContain('Office'); expect(rows()).not.toContain('Fuel')
        await btn(w, 'Variable (2)').trigger('click')
        expect(rows()).not.toContain('Office'); expect(rows()).toContain('Fuel')
        await btn(w, 'All (3)').trigger('click')
        expect(rows()).toContain('Office')
    })

    test('correlation shows with a sign; missing shows "No sales data"', async () => {
        const w = open(); await calc(w)
        expect(w.text()).toContain('+0.92')
        expect(w.text()).toContain('No sales data')
    })

    test('a failed calculation leaves the button usable', async () => {
        const w = open()
        axios.post.mockRejectedValueOnce(new Error('x'))
        await btn(w, 'Calculate Breakeven').trigger('click'); await flushPromises()
        expect(btn(w, 'Calculate Breakeven')).toBeTruthy()
    })
})
