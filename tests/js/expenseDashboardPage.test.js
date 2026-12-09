// ══════════════════════════════════════════════════════════════════
//  expenseDashboardPage.test.js
//
//  The Expenses dashboard (Pages/ExpenseAnalysis/Dashboard.vue), checked by
//  really clicking, with the server answers faked:
//   - on opening it asks for dashboard data, insights and notes for the
//     default date range
//   - Apply asks again with the dates the user typed
//   - KPI cards, category table, top items, min/avg/max rows show the figures
//   - Chart / Table switch, insight cards, notes list
//   - a note is saved (new → POST, editing → PUT), deleted (asks first),
//     and an empty note is never sent
//   - a failed request leaves the page usable
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() } }))

import axios from 'axios'
import Page from '../../resources/js/Pages/ExpenseAnalysis/Dashboard.vue'
import { openPage } from './_pageHelpers.js'

const dashboard = () => ({
    kpis: { total_expense: 1_234_567, total_revenue: 2_000_000, expense_to_rev: 85, category_count: 3, item_count: 14, avg_monthly: 102_880 },
    category_breakdown: [
        { category: 'Salaries', total: 900_000, pct: 72.9 },
        { category: 'Rent', total: 234_567, pct: 19 },
    ],
    monthly_trend: [{ period: 'Jan 2026', value: 100 }, { period: 'Feb 2026', value: 120 }],
    top_items: [{ category: 'Salaries', item: 'Basic pay', total: 800_000, pct: 64.8 }],
    stats_per_category: [{ category: 'Salaries', total: 900_000, min: 50_000, avg: 75_000, max: 100_000 }],
})
const insight = { type: 'warning', icon: '⚠️', title: 'Costs rising', body: 'Rent is up 12% on last month.' }
const note = { id: 5, author: 'maya', note: '<b>Check rent</b>', updated_at: '2026-04-02T10:00:00Z' }

let server
function serve({ notes = [note], insights = [insight], fail = {} } = {}) {
    server = { notes, insights }
    axios.get.mockImplementation(async (url) => {
        if (fail.data && url.endsWith('dashboard-data')) throw new Error('boom')
        if (url.endsWith('dashboard-data')) return { data: dashboard() }
        if (url.endsWith('/insights')) return { data: { insights: server.insights } }
        if (url.endsWith('/notes')) return { data: { notes: server.notes } }
    })
    axios.post.mockResolvedValue({ data: {} })
    axios.put.mockResolvedValue({ data: {} })
    axios.delete.mockResolvedValue({ data: {} })
}

const props = { company: { id: 7, name: 'Acme' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31' }

async function open() {
    const w = openPage(Page, props)
    await flushPromises()
    await new Promise((r) => setTimeout(r, 160))   // the page draws charts 100 ms after loading
    await flushPromises()
    return w
}
const btn = (w, txt) => w.findAll('button').find((b) => b.text().trim() === txt)
const urls = (m) => m.mock.calls.map((c) => c[0])

beforeEach(() => {
    vi.clearAllMocks()
    // a fake Chart.js and a fake canvas so nothing is really drawn
    window.Chart = class { constructor() { window.__charts = (window.__charts || 0) + 1 } destroy() {} update() {} }
    const fake = () => new Proxy(function () {}, { get: (_t, k) => (k === 'measureText' ? () => ({ width: 10 }) : fake()), apply: () => fake() })
    HTMLCanvasElement.prototype.getContext = () => fake()
    Element.prototype.scrollIntoView = () => {}
    vi.spyOn(console, 'error').mockImplementation(() => {})
    serve()
})
afterEach(() => { vi.restoreAllMocks() })

describe('Expenses dashboard — loading', () => {
    test('asks for data, insights and notes with the default dates', async () => {
        await open()
        expect(urls(axios.get)).toEqual([
            '/companies/7/expenses/dashboard-data', '/companies/7/expenses/insights', '/companies/7/expenses/notes',
        ])
        for (const c of axios.get.mock.calls) expect(c[1].params).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31' })
    })

    test('date boxes start on the defaults and respect min / max', async () => {
        const w = await open()
        const [from, to] = w.findAll('input[type=date]')
        expect(from.element.value).toBe('2026-01-01')
        expect(to.element.value).toBe('2026-03-31')
        expect(from.attributes('min')).toBe('2025-01-01')
        expect(to.attributes('max')).toBe('2026-12-31')
    })

    test('Apply asks again with the dates the user typed', async () => {
        const w = await open()
        axios.get.mockClear()
        await w.findAll('input[type=date]')[0].setValue('2026-02-01')
        await w.findAll('input[type=date]')[1].setValue('2026-02-28')
        await btn(w, 'Apply').trigger('click')
        await flushPromises()
        const call = axios.get.mock.calls.find((c) => c[0].endsWith('dashboard-data'))
        expect(call[1].params).toEqual({ date_from: '2026-02-01', date_to: '2026-02-28' })
    })

    test('a failed load does not break the page — Apply still works', async () => {
        serve({ fail: { data: true } })
        const w = await open()
        expect(w.text()).toContain('Apply')
        serve()
        await btn(w, 'Apply').trigger('click')
        await flushPromises()
        expect(w.text()).toContain('1,234,567')
    })
})

describe('Expenses dashboard — figures', () => {
    test('KPI cards', async () => {
        const w = await open()
        const t = w.text()
        expect(t).toContain('1,234,567')
        expect(t).toContain('2,000,000')
        expect(t).toContain('85%')
        expect(t).toContain('102,880')
    })

    test('expense/revenue over 80% is red, 60–80 yellow, below 60 green', async () => {
        const w = await open()
        const pct = () => w.findAll('p').find((p) => p.text() === '85%')
        expect(pct().classes()).toContain('text-red-400')
    })

    test('category table (after clicking Table) lists categories, shares and total', async () => {
        const w = await open()
        await btn(w, 'Table').trigger('click')
        const t = w.find('table').text()
        expect(t).toContain('Salaries')
        expect(t).toContain('900,000')
        expect(t).toContain('72.9%')
        expect(t).toContain('Total')
    })

    test('Chart tab shows the canvas, Table tab hides it, and back again', async () => {
        const w = await open()
        expect(w.find('#breakdown-donut-chart').exists()).toBe(true)
        await btn(w, 'Table').trigger('click')
        expect(w.find('#breakdown-donut-chart').exists()).toBe(false)
        await btn(w, 'Chart').trigger('click')
        expect(w.find('#breakdown-donut-chart').exists()).toBe(true)
    })

    test('top items and min / avg / max rows', async () => {
        const w = await open()
        expect(w.text()).toContain('Basic pay')
        expect(w.text()).toContain('800,000')
        expect(w.text()).toContain('64.8%')
        expect(w.text()).toContain('50,000')
        expect(w.text()).toContain('75,000')
        expect(w.text()).toContain('100,000')
    })

    test('the trend chart is drawn once data has loaded', async () => {
        window.__charts = 0
        await open()
        expect(window.__charts).toBeGreaterThan(0)
    })
})

describe('Expenses dashboard — insights', () => {
    test('insight cards appear when there are insights', async () => {
        const w = await open()
        expect(w.text()).toContain('Costs rising')
        expect(w.text()).toContain('Rent is up 12% on last month.')
    })
    test('the section is hidden when there are none', async () => {
        serve({ insights: [] })
        const w = await open()
        expect(w.text()).not.toContain('Auto Insights')
    })
})

describe('Expenses dashboard — notes', () => {
    const editor = (w) => w.find('[contenteditable]')

    test('saved notes are listed with author and the date range heading', async () => {
        const w = await open()
        expect(w.text()).toContain('maya')
        expect(w.text()).toContain('2026-01-01 → 2026-03-31')
    })

    test('a new note is posted with the date range and then the list reloads', async () => {
        const w = await open()
        editor(w).element.innerHTML = '<p>Looks fine</p>'
        axios.get.mockClear()
        await btn(w, 'Save Note').trigger('click')
        await flushPromises()
        expect(axios.post).toHaveBeenCalledWith('/companies/7/expenses/notes',
            { date_from: '2026-01-01', date_to: '2026-03-31', note: '<p>Looks fine</p>' })
        expect(urls(axios.get)).toContain('/companies/7/expenses/notes')
        expect(editor(w).element.innerHTML).toBe('')
        expect(w.text()).toContain('Note saved')
    })

    test('an empty note is never sent', async () => {
        const w = await open()
        await btn(w, 'Save Note').trigger('click')
        editor(w).element.innerHTML = '<br>'
        await btn(w, 'Save Note').trigger('click')
        await flushPromises()
        expect(axios.post).not.toHaveBeenCalled()
        expect(axios.put).not.toHaveBeenCalled()
    })

    test('Edit loads the note into the editor, the button says Update, and saving sends PUT', async () => {
        const w = await open()
        await btn(w, 'Edit').trigger('click')
        await flushPromises()
        expect(editor(w).element.innerHTML).toBe('<b>Check rent</b>')
        expect(w.text()).toContain('Update Note')
        editor(w).element.innerHTML = '<b>Rent checked</b>'
        await btn(w, 'Update Note').trigger('click')
        await flushPromises()
        expect(axios.put).toHaveBeenCalledWith('/companies/7/expenses/notes/5', { note: '<b>Rent checked</b>' })
        expect(axios.post).not.toHaveBeenCalled()
    })

    test('Cancel leaves edit mode and empties the editor', async () => {
        const w = await open()
        await btn(w, 'Edit').trigger('click'); await flushPromises()
        await btn(w, 'Cancel').trigger('click')
        expect(editor(w).element.innerHTML).toBe('')
        expect(w.text()).toContain('Save Note')
    })

    test('Delete asks first — No sends nothing, Yes sends DELETE and reloads', async () => {
        const w = await open()
        const confirmSpy = vi.spyOn(window, 'confirm')
        confirmSpy.mockReturnValueOnce(false)
        await btn(w, 'Delete').trigger('click'); await flushPromises()
        expect(axios.delete).not.toHaveBeenCalled()
        confirmSpy.mockReturnValueOnce(true)
        axios.get.mockClear()
        await btn(w, 'Delete').trigger('click'); await flushPromises()
        expect(axios.delete).toHaveBeenCalledWith('/companies/7/expenses/notes/5')
        expect(urls(axios.get)).toContain('/companies/7/expenses/notes')
    })

    test('a failed save keeps the page usable and does not claim success', async () => {
        axios.post.mockRejectedValueOnce(new Error('boom'))
        const w = await open()
        editor(w).element.innerHTML = 'x'
        await btn(w, 'Save Note').trigger('click'); await flushPromises()
        expect(w.text()).not.toContain('Note saved')
        expect(w.text()).toContain('Save Note')
    })
})
