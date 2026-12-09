// ══════════════════════════════════════════════════════════════════
//  contractsSalesDashboardPage.test.js
//
//  The Contracts dashboard and the Sales dashboard are built the same way,
//  so the same checks run on both (Pages/Contracts/Dashboard.vue and
//  Pages/Sales/Dashboard.vue), by really clicking, server answers faked:
//   - opens by loading its figures and notes for the default dates
//   - changing either date loads again with the new dates
//   - KPI cards (growth arrows up/down, averages, best/worst month)
//   - breakdown cards: Chart / Table switch, totals, Export to Excel
//   - Top performers → Takeaways pop-up → drill into a row → back to all
//   - Client nature cards → pop-up with the clients, retention rate
//   - notes: save (POST) / edit (PUT) / delete (asks first) / empty not sent
//   - a failed load leaves the page standing
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() } }))

import axios from 'axios'
import ContractsPage from '../../resources/js/Pages/Contracts/Dashboard.vue'
import SalesPage from '../../resources/js/Pages/Sales/Dashboard.vue'
import { openPage } from './_pageHelpers.js'

const CASES = [
    { name: 'Contracts', Page: ContractsPage, word: 'contracts', who: 'client(s)', valueHead: 'Contract Value', file: 'Acme_Co_Service_2026-01-01_2026-03-31.xlsx' },
    { name: 'Sales', Page: SalesPage, word: 'sales', who: 'customer(s)', valueHead: 'Net Sales', file: 'Acme_Co_Service_2026-01-01_2026-03-31.xlsx' },
]

const data = () => ({
    kpis: {
        current_month: 5_000, current_month_label: 'Mar 2026', current_month_gr: 12,
        last_3_months: 14_000, last_3_label: 'Jan–Mar 2026', last_3_months_gr: -8,
        ytd: 14_000, ytd_label: '2026', avg_monthly: 4_667,
        avg_loan_size: 700, total_loans: 20, avg_transaction: 650, total_invoices: 21,
        active_customers: 9, total_customers: 30, best_month_label: 'Mar 2026', best_month_value: 5_000, worst_month_label: 'Jan 2026',
    },
    monthly_trend: [{ period: 'Jan 2026', value: 4_000 }, { period: 'Feb 2026', value: 5_000 }],
    breakdowns: [{ field: 'service', label: 'Service', rows: [
        { label: 'Audit', value: 8_000, pct: 80, accum: 80 }, { label: 'Tax', value: 2_000, pct: 20, accum: 100 },
    ] }],
    top_achievers: [{ field: 'service', label: 'Service', top_label: 'Audit', top_value: 8_000, total_items: 2 }],
    customer_nature: { categories: {
        new:       { label: 'new', count: 3, total_sales: 1_000, customers: [{ name: 'Newco', sales: 1_000, percentage: 10 }] },
        repeating: { label: 'repeating', count: 4, total_sales: 4_000, customers: [] },
        active:    { label: 'active', count: 2, total_sales: 3_000, customers: [] },
        stop:      { label: 'stop', count: 1, total_sales: 0, customers: [] },
        dead:      { label: 'dead', count: 5, total_sales: 0, customers: [] },
        stop_reactivated: { label: 'stop_reactivated', count: 0, total_sales: 0, customers: [] },
    } },
    insights: [{ type: 'positive', icon: '📈', title: 'Strong March', body: 'March was the best month.' }],
})
const takeaway = (selected) => ({
    stats: [{ label: 'Share', value: selected ? '20%' : '80%' }],
    ranking: [{ label: 'Audit', value: 8_000, pct: 80 }, { label: 'Tax', value: 2_000, pct: 20 }],
})
const note = { id: 4, author: 'sara', note: '<u>Watch Tax</u>', updated_at: '2026-04-02T10:00:00Z' }

function serve({ fail = false, notes = [note], d = data() } = {}) {
    axios.get.mockImplementation(async (url, cfg) => {
        if (url.includes('takeaway')) return { data: takeaway(cfg.params.selected_value) }
        if (url.includes('get-notes')) return { data: { notes } }
        if (url.includes('.data')) { if (fail) throw new Error('boom'); return { data: d } }
    })
    axios.post.mockResolvedValue({ data: {} }); axios.put.mockResolvedValue({ data: {} }); axios.delete.mockResolvedValue({ data: {} })
}

const props = () => ({ company: { id: 7, name: 'Acme Co' }, defaultDateFrom: '2026-01-01', defaultDateTo: '2026-03-31', dimensionFields: {} })
const btn = (root, txt) => [...root.querySelectorAll('button')].find((b) => b.textContent.trim() === txt)
const click = async (el) => { el.click(); await flushPromises() }
const wait = (ms) => new Promise((r) => setTimeout(r, ms))
const calls = (m, part) => m.mock.calls.filter((c) => c[0].includes(part))

let wrappers = []
beforeEach(() => {
    vi.clearAllMocks()
    window.Chart = class { destroy() {} update() {} }
    const fake = () => new Proxy(function () {}, { get: () => fake(), apply: () => fake() })
    HTMLCanvasElement.prototype.getContext = () => fake()
    Element.prototype.scrollIntoView = () => {}
    vi.spyOn(console, 'error').mockImplementation(() => {})
    serve()
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.restoreAllMocks(); delete window.XLSX })

for (const C of CASES) {
    describe(`${C.name} dashboard`, () => {
        async function open() {
            const w = openPage(C.Page, props())
            wrappers.push(w)
            await flushPromises(); await wait(160); await flushPromises()
            return { w, root: w.element.parentElement ?? document.body }
        }
        const body = () => document.body

        test('loads figures and notes for the default dates', async () => {
            await open()
            expect(calls(axios.get, '.data')).toHaveLength(1)
            expect(calls(axios.get, '.data')[0][1].params).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31' })
            expect(calls(axios.get, 'get-notes')[0][1].params).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31' })
        })

        test('changing a date loads again with the new dates', async () => {
            const { w } = await open()
            axios.get.mockClear()
            await w.findAll('input[type=date]')[0].setValue('2026-02-01')
            await w.findAll('input[type=date]')[0].trigger('change'); await flushPromises()
            expect(calls(axios.get, '.data')[0][1].params).toEqual({ date_from: '2026-02-01', date_to: '2026-03-31' })
            await w.findAll('input[type=date]')[1].setValue('2026-03-15')
            await w.findAll('input[type=date]')[1].trigger('change'); await flushPromises()
            expect(calls(axios.get, '.data').at(-1)[1].params).toEqual({ date_from: '2026-02-01', date_to: '2026-03-15' })
        })

        test('KPI cards show the figures, growth arrows and best / worst month', async () => {
            const { w } = await open()
            const t = w.text()
            expect(t).toContain('5,000')
            expect(t).toContain('▲ 12% vs prior month')
            expect(t).toContain('▼ 8% vs prior 3M')
            expect(t).toContain('4,667 / mo avg')
            expect(t).toContain('Worst: Jan 2026')
            expect(t).toContain('9')                   // active customers
            expect(t).toContain('30 total ever')
        })

        test('a zero monthly average shows a dash instead of "0 / mo avg"', async () => {
            const d = data(); d.kpis.avg_monthly = 0
            serve({ d })
            const { w } = await open()
            expect(w.text()).not.toContain('0 / mo avg')
        })

        test('breakdown: Chart by default; Table lists rows and a total; Chart again', async () => {
            const { w } = await open()
            expect(document.getElementById('breakdown-chart-0')).not.toBeNull()
            await click(btn(w.element, 'Table'))
            expect(document.getElementById('breakdown-chart-0')).toBeNull()
            const t = w.find('table').text()
            expect(t).toContain('Audit'); expect(t).toContain('8,000'); expect(t).toContain('80%')
            expect(t).toContain('Total'); expect(t).toContain('10,000')
            await click(btn(w.element, 'Chart'))
            expect(document.getElementById('breakdown-chart-0')).not.toBeNull()
        })

        test('Export builds the sheet (header, rows, total) and saves the right file name', async () => {
            const aoa = []; const writeFile = vi.fn()
            window.XLSX = {
                utils: { aoa_to_sheet: (rows) => { aoa.push(...rows); return {} }, book_new: () => ({}), book_append_sheet: vi.fn() },
                writeFile,
            }
            const { w } = await open()
            await click(btn(w.element, 'Export')); await flushPromises()
            expect(aoa[0]).toEqual(['Service', C.valueHead, '% Share', 'Accumulated %'])
            expect(aoa[1]).toEqual(['Audit', 8_000, '80%', '80%'])
            expect(aoa.at(-1)).toEqual(['Total', 10_000, '100%', '100%'])
            expect(writeFile).toHaveBeenCalledTimes(1)
            expect(writeFile.mock.calls[0][1]).toBe(C.file)
        })

        test('Top performers: Takeaways opens the pop-up with stats and ranking', async () => {
            const { w } = await open()
            expect(w.text()).toContain('Top Service')
            await click(btn(w.element, 'Takeaways'))
            const call = calls(axios.get, 'takeaway')[0]
            expect(call[1].params).toEqual({ field: 'service', selected_value: null, date_from: '2026-01-01', date_to: '2026-03-31' })
            expect(body().textContent).toContain('Key Stats')
            expect(body().textContent).toContain('80%')
            expect(body().textContent).toContain('Click any row to drill down')
        })

        test('clicking a ranking row drills in; the breadcrumb takes you back to all', async () => {
            const { w } = await open()
            await click(btn(w.element, 'Takeaways'))
            const row = [...body().querySelectorAll('tbody tr')].find((r) => r.textContent.includes('Tax'))
            await click(row)
            expect(calls(axios.get, 'takeaway').at(-1)[1].params.selected_value).toBe('Tax')
            expect(body().textContent).toContain('drill-down analysis')
            expect(body().textContent).toContain('20%')
            await click(btn(body(), 'All Services'))
            expect(calls(axios.get, 'takeaway').at(-1)[1].params.selected_value).toBeNull()
            expect(body().textContent).not.toContain('drill-down analysis')
        })

        test('the × button closes the takeaway pop-up', async () => {
            const { w } = await open()
            await click(btn(w.element, 'Takeaways'))
            expect(body().textContent).toContain('Key Stats')
            const close = [...body().querySelectorAll('.fv-modal button')].at(0)
            await click(close)
            expect(body().textContent).not.toContain('Key Stats')
        })

        test('client nature: one card per type, retention rate and churn figures', async () => {
            const { w } = await open()
            const t = w.text()
            expect(t).toContain('Active (3+ yrs)')
            expect(t).toContain('Reactivated')
            expect(t).toContain('Retention Rate')
            expect(t).toContain('40.0%')                 // (4 repeating + 2 active) / 15
            expect(t).toContain('Churn (Dead)')
        })

        test('clicking a nature card lists its clients, and × closes it', async () => {
            const { w } = await open()
            const card = w.findAll('.cursor-pointer').find((c) => c.text().startsWith('New'))
            await card.trigger('click'); await flushPromises()
            expect(body().textContent).toContain(`3 ${C.who}`)
            expect(body().textContent).toContain('Newco')
            await click([...body().querySelectorAll('.fv-modal button')].at(0))
            expect(body().textContent).not.toContain('Newco')
        })

        test('insights are shown', async () => {
            expect((await open()).w.text()).toContain('Strong March')
        })

        test('the page survives a failed load', async () => {
            serve({ fail: true })
            const { w } = await open()
            expect(w.text()).toContain('Analyst Notes')
        })

        describe('notes', () => {
            const editor = (w) => w.find('[contenteditable]')

            test('saved notes appear with the date range', async () => {
                const { w } = await open()
                expect(w.text()).toContain('sara')
                expect(w.text()).toContain('2026-01-01 → 2026-03-31')
            })

            test('a new note is posted with the dates, then the list reloads', async () => {
                const { w } = await open()
                editor(w).element.innerHTML = '<p>Fine</p>'
                axios.get.mockClear()
                await click(btn(w.element, 'Save Note'))
                const post = axios.post.mock.calls[0]
                expect(post[0]).toContain('store-note')
                expect(post[1]).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31', note: '<p>Fine</p>' })
                expect(calls(axios.get, 'get-notes')).toHaveLength(1)
                expect(editor(w).element.innerHTML).toBe('')
                expect(w.text()).toContain('Note saved')
            })

            test('an empty note is never sent', async () => {
                const { w } = await open()
                await click(btn(w.element, 'Save Note'))
                editor(w).element.innerHTML = '<br>'
                await click(btn(w.element, 'Save Note'))
                expect(axios.post).not.toHaveBeenCalled()
            })

            test('Edit → Update sends PUT to that note only', async () => {
                const { w } = await open()
                await click(btn(w.element, 'Edit'))
                expect(editor(w).element.innerHTML).toBe('<u>Watch Tax</u>')
                editor(w).element.innerHTML = '<u>Tax watched</u>'
                await click(btn(w.element, 'Update Note'))
                const put = axios.put.mock.calls[0]
                expect(put[0]).toContain('update-note')
                expect(put[0]).toContain('7'); expect(put[0]).toContain('4')
                expect(put[1]).toEqual({ note: '<u>Tax watched</u>' })
                expect(axios.post).not.toHaveBeenCalled()
            })

            test('Cancel leaves edit mode', async () => {
                const { w } = await open()
                await click(btn(w.element, 'Edit'))
                await click(btn(w.element, 'Cancel'))
                expect(editor(w).element.innerHTML).toBe('')
                expect(btn(w.element, 'Save Note')).toBeTruthy()
            })

            test('Delete asks first', async () => {
                const { w } = await open()
                const c = vi.spyOn(window, 'confirm')
                c.mockReturnValueOnce(false)
                await click(btn(w.element, 'Delete'))
                expect(axios.delete).not.toHaveBeenCalled()
                c.mockReturnValueOnce(true)
                await click(btn(w.element, 'Delete'))
                expect(axios.delete).toHaveBeenCalledTimes(1)
                expect(axios.delete.mock.calls[0][0]).toContain('destroy-note')
            })
        })
    })
}
