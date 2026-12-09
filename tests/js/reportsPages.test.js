// ══════════════════════════════════════════════════════════════════
//  reportsPages.test.js
//
//  The Reports builder of Contracts and Sales, by really clicking
//  (Pages/Contracts/Reports.vue, Pages/Sales/Reports.vue):
//   - "no data yet" state instead of the builder
//   - choosing a report type shows exactly the controls that type needs
//   - Ranking offers only rankable fields and restores the default after
//   - Run Report sends every choice to the right address; busy text
//   - every result type shows the right numbers: shares and totals,
//     matrix dashes, trend change vs previous, comparison change / N/A,
//     ranking pop-up, customer nature pop-up, two-factor expand
//   - Clear hides the result
//   - Export sends the choices and names the downloaded file
//   - a failed run leaves the builder usable
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

import axios from 'axios'
import ContractsPage from '../../resources/js/Pages/Contracts/Reports.vue'
import SalesPage from '../../resources/js/Pages/Sales/Reports.vue'
import { openPage } from './_pageHelpers.js'

const TYPES = [
    { key: 'single_dimension', label: 'Single Dimension' }, { key: 'matrix', label: 'Matrix' }, { key: 'trend', label: 'Trend' },
    { key: 'ranking', label: 'Ranking' }, { key: 'period_comparison', label: 'Period Comparison' },
    { key: 'two_factors_trend', label: 'Two Factors Trend' }, { key: 'customer_nature', label: 'Customer Nature' },
]

const CASES = [
    {
        name: 'Contracts', Page: ContractsPage, noun: 'item(s)', runPart: 'store-report', exportMode: 'get', metricKey: 'value_main_currency',
        dims: { contract_start_date: 'Start date', service_category: 'Service', customer_name: 'Customer' }, rankable: ['service_category', 'customer_name'], excludedRank: 'contract_start_date',
        metrics: { value_main_currency: 'Contract Value' },
    },
    {
        name: 'Sales', Page: SalesPage, noun: 'product(s)', runPart: 'company.sales.reports', exportMode: 'post', metricKey: 'net_sales_value',
        dims: { branch: 'Branch', product_category: 'Category', customer_name: 'Customer', date: 'Date' }, rankable: ['product_category', 'customer_name'], excludedRank: 'branch',
        metrics: { net_sales_value: 'Net Sales' },
    },
]

const nature = () => ({ type: 'customer_nature', categories: {
    new: { label: 'new', count: 3, total_sales: 1_000, customers: [{ name: 'Newco', sales: 1_000, percentage: 10 }] },
    dead: { label: 'dead', count: 2, total_sales: 0, customers: [] },
} })

const RESULTS = {
    single_dimension: { type: 'single_dimension', dimension: 'x', metric: 'm', rows: [{ label: 'Audit', value: 8000, transactions: 4 }, { label: 'Tax', value: 2000, transactions: 6 }] },
    matrix: { type: 'matrix', dim1: 'a', dim2: 'b', columns: ['Q1', 'Q2'], rows: [{ label: 'Audit', Q1: 10, Q2: 0 }, { label: 'Tax', Q1: 5, Q2: 7 }] },
    trend: { type: 'trend', metric: 'm', rows: [{ period: 'Jan', value: 100 }, { period: 'Feb', value: 150 }, { period: 'Mar', value: 0 }, { period: 'Apr', value: 40 }] },
    period_comparison: { type: 'period_comparison', period1: { from: '2025-01-01', to: '2025-03-31' }, period2: { from: '2026-01-01', to: '2026-03-31' },
        rows: [{ label: 'Audit', period1: 100, period2: 150, change: 50 }, { label: 'Tax', period1: 100, period2: 80, change: -20 }, { label: 'New', period1: 0, period2: 10, change: null }] },
    ranking: { type: 'ranking', num_ranks: 2, rows: [{ branch: 'Cairo', ranks: { 1: { count: 2, total: 500, products: [{ product: 'Prod One', value: 300 }, { product: 'Prod Two', value: 200 }] }, 2: { count: 0 } } }] },
    two_factors_trend: { type: 'two_factors_trend', dim1: 'a', dim2: 'b', periods: ['Jan', 'Feb'],
        rows: [{ label: 'Audit', total: 30, cells: { Jan: { value: 10, gr: 5 }, Feb: { value: 20, gr: -3 } }, children: [{ label: 'Child row', total: 12, cells: { Jan: { value: 12, gr: 0 }, Feb: { value: 0 } } }] }] },
    customer_nature: nature(),
}

let wrappers = []
function open(C, over = {}) {
    const w = openPage(C.Page, {
        company: { id: 7, name: 'Acme Co' }, hasData: true, fields: C.dims, dimensionFields: C.dims, metricFields: C.metrics, reportTypes: TYPES, ...over,
    })
    wrappers.push(w)
    return w
}
const typeBtn = (w, label) => w.findAll('button').find((b) => b.text() === label)
const btn = (w, txt) => w.findAll('button').find((b) => b.text().trim() === txt)
async function run(w, type, result = RESULTS[type]) {
    axios.post.mockResolvedValueOnce({ data: result })
    await typeBtn(w, TYPES.find((t) => t.key === type).label).trigger('click')
    const [from, to] = w.findAll('input[type=date]')
    if (!from.element.value) { await from.setValue('2026-01-01'); await to.setValue('2026-03-31') }
    await btn(w, 'Run Report').trigger('click'); await flushPromises()
}

beforeEach(() => {
    vi.clearAllMocks()
    window.Chart = class { destroy() {} update() {} }
    const fake = () => new Proxy(function () {}, { get: () => fake(), apply: () => fake() })
    HTMLCanvasElement.prototype.getContext = () => fake()
    vi.spyOn(console, 'error').mockImplementation(() => {})
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.restoreAllMocks() })

for (const C of CASES) {
    describe(`${C.name} — Reports`, () => {
        test('no data → message and link, no builder', () => {
            const w = open(C, { hasData: false })
            expect(w.findAll('button').some((b) => b.text() === 'Run Report')).toBe(false)
            expect(w.findAll('a').some((a) => a.attributes('href').includes('upload-page') || a.attributes('href').includes('upload'))).toBe(true)
        })

        test('one button per report type', () => {
            const w = open(C)
            for (const t of TYPES) expect(typeBtn(w, t.label)).toBeTruthy()
        })

        test('controls follow the report type', async () => {
            const w = open(C)
            const has = (txt) => w.text().includes(txt)
            await typeBtn(w, 'Single Dimension').trigger('click')
            expect(has('Semi-Annually')).toBe(false)
            await typeBtn(w, 'Trend').trigger('click')
            expect(has('Semi-Annually')).toBe(true)
            await typeBtn(w, 'Matrix').trigger('click')
            expect(has('Dimension 1 (Rows)')).toBe(true)
            expect(has('Dimension 2 (Columns)')).toBe(true)
            await typeBtn(w, 'Ranking').trigger('click')
            expect(has('Rank By')).toBe(true)
            expect(has('Dimension 2')).toBe(false)
            await typeBtn(w, 'Two Factors Trend').trigger('click')
            expect(has('Factor 1 (Parent Rows)')).toBe(true)
            expect(has('Factor 2 (Sub Rows)')).toBe(true)
            expect(has('Semi-Annually')).toBe(true)
            await typeBtn(w, 'Customer Nature').trigger('click')
            expect(has('Dimension 1')).toBe(false)
        })

        test('Period Comparison asks for the second date range', async () => {
            const w = open(C)
            const before = w.findAll('input[type=date]').length
            await typeBtn(w, 'Period Comparison').trigger('click')
            expect(w.findAll('input[type=date]').length).toBe(before + 2)
        })

        test('Ranking offers only rankable fields; leaving it restores the default', async () => {
            const w = open(C)
            await typeBtn(w, 'Matrix').trigger('click')
            const dimSelect = () => w.findAll('select').find((s) => s.findAll('option').some((o) => o.attributes('value') === C.excludedRank))
            expect(dimSelect()).toBeTruthy()
            await typeBtn(w, 'Ranking').trigger('click')
            const sel = w.findAll('select').find((s) => s.findAll('option').some((o) => o.attributes('value') === C.rankable[0]))
            expect(sel.findAll('option').map((o) => o.attributes('value'))).toEqual(C.rankable)
            expect(sel.element.value).toBe(C.rankable[0])
            await typeBtn(w, 'Single Dimension').trigger('click')
            expect(w.findAll('select').some((s) => s.findAll('option').some((o) => o.attributes('value') === C.excludedRank))).toBe(true)
        })

        test('Run Report sends every choice to the right address', async () => {
            const w = open(C)
            const [from, to] = w.findAll('input[type=date]')
            await from.setValue('2026-01-01'); await to.setValue('2026-03-31')
            await run(w, 'trend')
            const [url, body] = axios.post.mock.calls[0]
            expect(url).toContain(C.runPart)
            expect(body).toMatchObject({ report_type: 'trend', date_from: '2026-01-01', date_to: '2026-03-31', period: 'monthly', metric: C.metricKey })
        })

        test('the Run button reads Running... while waiting', async () => {
            const w = open(C)
            let release; axios.post.mockReturnValueOnce(new Promise((r) => { release = r }))
            await typeBtn(w, 'Trend').trigger('click')
            await w.findAll('input[type=date]')[0].setValue('2026-01-01'); await w.findAll('input[type=date]')[1].setValue('2026-03-31')
            await btn(w, 'Run Report').trigger('click')
            expect(btn(w, 'Running...')).toBeTruthy()
            release({ data: RESULTS.trend }); await flushPromises()
            expect(btn(w, 'Run Report')).toBeTruthy()
        })

        test('running again clears the previous result while waiting', async () => {
            const w = open(C); await run(w, 'trend')
            expect(btn(w, 'Export to Excel')).toBeTruthy()
            let release; axios.post.mockReturnValueOnce(new Promise((r) => { release = r }))
            await btn(w, 'Run Report').trigger('click')
            expect(btn(w, 'Export to Excel')).toBeUndefined()
            release({ data: RESULTS.trend }); await flushPromises()
            expect(btn(w, 'Export to Excel')).toBeTruthy()
        })

        test('a failed run keeps the builder usable and shows no result', async () => {
            const w = open(C)
            axios.post.mockRejectedValueOnce(new Error('x'))
            await typeBtn(w, 'Trend').trigger('click')
            await w.findAll('input[type=date]')[0].setValue('2026-01-01'); await w.findAll('input[type=date]')[1].setValue('2026-03-31')
            await btn(w, 'Run Report').trigger('click'); await flushPromises()
            expect(btn(w, 'Run Report')).toBeTruthy()
            expect(btn(w, 'Export to Excel')).toBeUndefined()
        })

        test('single dimension: rows, shares and totals', async () => {
            const w = open(C); await run(w, 'single_dimension')
            const t = w.find('table').text()
            expect(t).toContain('Audit'); expect(t).toContain('8,000'); expect(t).toContain('80.0%'); expect(t).toContain('20.0%')
            expect(t).toContain('10,000')       // total value
        })

        test('matrix: zero cells show a dash and rows get totals', async () => {
            const w = open(C); await run(w, 'matrix')
            const rows = w.findAll('tbody tr')
            expect(rows[0].text()).toContain('—')
            expect(rows[0].text()).toContain('10')
            expect(rows[1].text()).toContain('12')   // 5 + 7
        })

        test('trend: change vs previous, dash for the first and when the previous is zero', async () => {
            const w = open(C); await run(w, 'trend')
            const r = w.findAll('tbody tr').map((x) => x.text())
            expect(r[0]).toContain('—')
            expect(r[1]).toContain('+50%')
            expect(r[2]).toContain('-100%')
            expect(r[3]).toContain('—')        // previous period was 0
        })

        test('period comparison: signed change and N/A', async () => {
            const w = open(C); await run(w, 'period_comparison')
            const r = w.findAll('tbody tr').map((x) => x.text())
            expect(r[0]).toContain('+50%'); expect(r[1]).toContain('-20%'); expect(r[2]).toContain('N/A')
            expect(w.text()).toContain('2025-01-01 → 2025-03-31')
        })

        test('ranking: a count button opens the pop-up with the items and total; × closes it', async () => {
            const w = open(C); await run(w, 'ranking')
            expect(w.text()).toContain('Rank 2')
            const countBtn = w.findAll('tbody button').find((b) => b.text() === '2')
            await countBtn.trigger('click')
            expect(document.body.textContent).toContain(`Rank 1 — 2 ${C.noun}`)
            expect(document.body.textContent).toContain('Prod One')
            expect(document.body.textContent).toContain('500')
            document.body.querySelector('.fv-action-btn').click(); await flushPromises()
            expect(document.body.textContent).not.toContain(`Rank 1 — 2 ${C.noun}`)
        })

        test('customer nature: card opens the pop-up with the customers', async () => {
            const w = open(C); await run(w, 'customer_nature')
            expect(w.text()).toContain('New Customers')
            await w.findAll('.cursor-pointer').find((c) => c.text().includes('New Customers')).trigger('click')
            expect(document.body.textContent).toContain('3 customer(s)')
            expect(document.body.textContent).toContain('Newco')
        })

        test('two factors: click a parent row to show / hide its sub rows', async () => {
            const w = open(C); await run(w, 'two_factors_trend')
            expect(w.text()).not.toContain('Child row')
            const parent = w.findAll('tbody tr').find((r) => r.text().includes('Audit'))
            await parent.trigger('click')
            expect(w.text()).toContain('Child row')
            await parent.trigger('click')
            expect(w.text()).not.toContain('Child row')
        })

        test('Clear hides the result', async () => {
            const w = open(C); await run(w, 'trend')
            expect(btn(w, 'Export to Excel')).toBeTruthy()
            const clear = w.findAll('button').find((b) => /Clear/i.test(b.text()))
            await clear.trigger('click')
            expect(btn(w, 'Export to Excel')).toBeUndefined()
        })

        test('Export sends the choices and names the file', async () => {
            const names = []
            URL.createObjectURL = vi.fn(() => 'blob:x'); URL.revokeObjectURL = vi.fn()
            vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function () { names.push(this.download) })
            axios.get.mockResolvedValue({ data: new Blob(['x']) }); axios.post.mockResolvedValue({ data: new Blob(['x']) })
            const w = open(C)
            const [from, to] = w.findAll('input[type=date]')
            await from.setValue('2026-01-01'); await to.setValue('2026-03-31')
            axios.post.mockResolvedValueOnce({ data: RESULTS.trend })
            await typeBtn(w, 'Trend').trigger('click')
            await btn(w, 'Run Report').trigger('click'); await flushPromises()
            axios.post.mockClear()
            await btn(w, 'Export to Excel').trigger('click'); await flushPromises()
            if (C.exportMode === 'get') {
                const url = axios.get.mock.calls.at(-1)[0]
                expect(url).toContain('export-report')
                expect(url).toContain('report_type=trend')
                expect(url).toContain('date_from=2026-01-01')
                expect(url).not.toContain('compare_from')       // empty values are left out
                expect(axios.get.mock.calls.at(-1)[1]).toEqual({ responseType: 'blob' })
            } else {
                const [url, body, cfg] = axios.post.mock.calls.at(-1)
                expect(url).toContain('export-report')
                expect(body).toMatchObject({ report_type: 'trend', date_from: '2026-01-01' })
                expect(cfg).toEqual({ responseType: 'blob' })
            }
            expect(names).toEqual(['Acme Co_Trend_2026-01-01_2026-03-31.xlsx'])
        })
    })
}
