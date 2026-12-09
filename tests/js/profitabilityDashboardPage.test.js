// ══════════════════════════════════════════════════════════════════
//  profitabilityDashboardPage.test.js
//
//  The Profitability dashboard (Pages/Profitability/Dashboard.vue), checked by
//  really clicking, with the server answers faked:
//   - opens with the "choose a range and click Apply" message, nothing loaded
//   - Apply asks for the P&L with the dates and the period type chosen
//   - KPI cards, margin colours, waterfall rows, brackets for negatives
//   - Amount / Margin % switch changes the trend table
//   - manual D&A / Interest / Tax inputs: Save sends one row, Save All sends
//     every row then reloads
//   - a failed load shows the error and Try Again
//   - notes: save (POST) / edit (PUT) / delete (asks first) / empty never sent
//   - the no-mapping and unmapped-expenses warnings
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() } }))

import axios from 'axios'
import Page from '../../resources/js/Pages/Profitability/Dashboard.vue'
import { openPage } from './_pageHelpers.js'

const kpi = (amount, margin) => ({ amount, margin })
const result = (over = {}) => ({
    kpis: {
        revenue: kpi(1_000_000, 100), gross_profit: kpi(400_000, 40), ebitda: kpi(150_000, 15),
        ebit: kpi(50_000, 5), ebt: kpi(-20_000, -2), net_profit: kpi(-30_000, -3), unmapped: 0,
    },
    waterfall: [
        { label: 'Revenue', type: 'revenue', value: 1_000_000, margin: 100 },
        { label: 'Direct costs', type: 'deduct', value: 600_000, margin: 60 },
        { label: 'Gross Profit', type: 'subtotal', value: 400_000, margin: 40 },
        { label: 'Net Profit', type: 'net', value: -30_000, margin: -3 },
    ],
    trend: {
        periods: ['Jan 2026', 'Feb 2026'],
        metrics: Object.fromEntries(['gross_profit', 'ebitda', 'ebit', 'ebt', 'net_profit'].map((k) => [k, {
            'Jan 2026': { value: 1000, margin: 10, gr: null }, 'Feb 2026': { value: 1500, margin: 12, gr: 50 },
        }])),
    },
    manual_list: [
        { period_label: 'Jan 2026', da_amount: 100, interest_amount: 0, tax_amount: 5 },
        { period_label: 'Feb 2026', da_amount: 0, interest_amount: 20, tax_amount: 0 },
    ],
    ...over,
})
const insight = { type: 'warning', icon: '⚠️', title: 'Margin slipping', body: 'EBITDA margin fell.' }
const note = { id: 9, author: 'omar', note: '<i>Review</i>', updated_at: '2026-04-02T10:00:00Z' }

function serve({ data = result(), notes = [note], insights = [insight], fail = false } = {}) {
    axios.get.mockImplementation(async (url) => {
        if (url.endsWith('/profitability/data')) {
            if (fail) { const e = new Error('x'); e.response = { data: { message: 'Date range too wide' } }; throw e }
            return { data }
        }
        if (url.endsWith('/insights')) return { data: { insights } }
        if (url.endsWith('/notes')) return { data: { notes } }
    })
    axios.post.mockResolvedValue({ data: {} }); axios.put.mockResolvedValue({ data: {} }); axios.delete.mockResolvedValue({ data: {} })
}

const baseProps = { company: { id: 7, name: 'Acme' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31', hasMappings: true }
const btn = (w, txt) => w.findAll('button').find((b) => b.text().trim() === txt)
const urls = (m) => m.mock.calls.map((c) => c[0])

async function open(over = {}, { apply = true } = {}) {
    const w = openPage(Page, { ...baseProps, ...over })
    await flushPromises()
    if (apply) {
        await btn(w, 'Apply').trigger('click')
        await flushPromises()
        await new Promise((r) => setTimeout(r, 150))
        await flushPromises()
    }
    return w
}

beforeEach(() => {
    vi.clearAllMocks()
    window.Chart = class { destroy() {} update() {} }
    const fake = () => new Proxy(function () {}, { get: () => fake(), apply: () => fake() })
    HTMLCanvasElement.prototype.getContext = () => fake()
    Element.prototype.scrollIntoView = () => {}
    vi.spyOn(console, 'error').mockImplementation(() => {})
    serve()
})
afterEach(() => { vi.restoreAllMocks() })

describe('Profitability dashboard — before Apply', () => {
    test('nothing is requested until Apply is clicked', async () => {
        const w = await open({}, { apply: false })
        expect(axios.get).not.toHaveBeenCalled()
        expect(w.text()).toContain('Select your date range and click Apply')
    })
    test('shows the dates and period choices', async () => {
        const w = await open({}, { apply: false })
        const [from, to] = w.findAll('input[type=date]')
        expect(from.element.value).toBe('2026-01-01')
        expect(to.element.value).toBe('2026-03-31')
        expect(w.find('select').element.value).toBe('month')
    })
    test('warns when P&L mapping is not set up, with a link to it', async () => {
        const w = await open({ hasMappings: false }, { apply: false })
        expect(w.text()).toContain('P&L mapping not set up yet')
        expect(w.findAll('a').some((a) => a.attributes('href') === '/companies/7/profitability/mapping')).toBe(true)
    })
    test('no warning when mapping exists', async () => {
        expect((await open({}, { apply: false })).text()).not.toContain('not set up yet')
    })
})

describe('Profitability dashboard — Apply', () => {
    test('asks for the P&L with the chosen dates and period type', async () => {
        const w = await open({}, { apply: false })
        await w.findAll('input[type=date]')[0].setValue('2026-02-01')
        await w.find('select').setValue('quarter')
        await btn(w, 'Apply').trigger('click'); await flushPromises()
        expect(axios.get.mock.calls[0][0]).toBe('/companies/7/profitability/data')
        expect(axios.get.mock.calls[0][1].params).toEqual({ date_from: '2026-02-01', date_to: '2026-03-31', period_type: 'quarter' })
    })

    test('then loads insights and notes for the same dates', async () => {
        await open()
        expect(urls(axios.get)).toEqual(expect.arrayContaining(['/companies/7/profitability/insights', '/companies/7/profitability/notes']))
    })

    test('KPI cards show amounts and margins; losses are red', async () => {
        const w = await open()
        const t = w.text()
        expect(t).toContain('1,000,000')
        expect(t).toContain('40% margin')
        expect(t).toContain('-20,000')
        const ebt = w.findAll('.fv-card').find((c) => c.find('p.uppercase')?.text() === 'EBT' && c.text().includes('margin'))
        expect(ebt.find('p.text-xl').classes()).toContain('text-red-400')
        expect(ebt.find('span.px-3').classes()).toContain('text-red-400')
    })

    test('margin badge colours: 20+ green, 10–20 yellow, 0–10 blue', async () => {
        const w = await open()
        const badge = (label) => w.findAll('.fv-card').find((c) => c.find('p.uppercase')?.text() === label && c.text().includes('margin')).find('span.px-3')
        expect(badge('Gross Profit').classes()).toContain('text-green-400')
        expect(badge('EBITDA').classes()).toContain('text-yellow-400')
        expect(badge('EBIT').classes()).toContain('text-blue-400')
    })

    test('waterfall: deductions have a minus, negatives are in brackets, bars never go below 0', async () => {
        const w = await open()
        const rows = w.findAll('tbody tr').slice(0, 4)
        expect(rows[1].text()).toContain('600,000')
        expect(rows[1].text()).not.toContain('60%')            // deductions show no %
        expect(rows[3].text()).toContain('(30,000)')
        expect(rows[3].text()).toContain('-3%')
        expect(rows[3].find('.transition-all').attributes('style')).toContain('width: 0%')
    })

    test('unmapped expenses warning only when something is unmapped', async () => {
        expect((await open()).text()).not.toContain('has no P&L mapping')
        serve({ data: result({ kpis: { ...result().kpis, unmapped: 12_345 } }) })
        const w = await open()
        expect(w.text()).toContain('12,345')
        expect(w.text()).toContain('has no P&L mapping')
    })
})

describe('Profitability dashboard — trend table', () => {
    test('Amount shows values and growth; Margin % shows percentages; switching back works', async () => {
        const w = await open()
        const trend = () => w.findAll('table')[1].text()
        expect(trend()).toContain('1,500')
        expect(trend()).toContain('[GR +50%]')
        await btn(w, 'Margin %').trigger('click')
        expect(trend()).toContain('12%')
        expect(trend()).not.toContain('1,500')
        await btn(w, 'Amount').trigger('click')
        expect(trend()).toContain('1,500')
    })
})

describe('Profitability dashboard — manual inputs', () => {
    const rowInputs = (w, i) => w.findAll('table')[2].findAll('tbody tr')[i].findAll('input')

    test('rows start with the saved values', async () => {
        const w = await open()
        expect(rowInputs(w, 0).map((i) => i.element.value)).toEqual(['100', '0', '5'])
    })

    test('Save sends only that row with the typed numbers', async () => {
        const w = await open()
        await rowInputs(w, 1)[0].setValue('777')
        await w.findAll('table')[2].findAll('tbody tr')[1].find('button').trigger('click')
        await flushPromises()
        expect(axios.post).toHaveBeenCalledTimes(1)
        expect(axios.post).toHaveBeenCalledWith('/companies/7/profitability/manual-input',
            { period_type: 'month', period_label: 'Feb 2026', da_amount: 777, interest_amount: 20, tax_amount: 0 })
        expect(w.text()).toContain('✓ Saved')
    })

    test('a cleared box is sent as 0, not as an empty value', async () => {
        const w = await open()
        await rowInputs(w, 0)[0].setValue('')
        await w.findAll('table')[2].findAll('tbody tr')[0].find('button').trigger('click')
        await flushPromises()
        expect(axios.post.mock.calls[0][1].da_amount).toBe(0)
    })

    test('Save All & Recalculate sends every row and then reloads the P&L', async () => {
        const w = await open()
        axios.get.mockClear()
        await btn(w, 'Save All & Recalculate').trigger('click')
        await flushPromises()
        expect(axios.post).toHaveBeenCalledTimes(2)
        expect(axios.post.mock.calls.map((c) => c[1].period_label)).toEqual(['Jan 2026', 'Feb 2026'])
        expect(urls(axios.get)).toContain('/companies/7/profitability/data')
    })

    test('if one save fails the P&L is not reloaded', async () => {
        const w = await open()
        axios.post.mockRejectedValueOnce(new Error('boom'))
        axios.get.mockClear()
        await btn(w, 'Save All & Recalculate').trigger('click')
        await flushPromises()
        expect(urls(axios.get)).not.toContain('/companies/7/profitability/data')
    })
})

describe('Profitability dashboard — errors', () => {
    test('a failed load shows the server message and Try Again reloads', async () => {
        serve({ fail: true })
        const w = await open()
        expect(w.text()).toContain('Could not load data')
        expect(w.text()).toContain('Date range too wide')
        serve()
        await btn(w, 'Try Again').trigger('click')
        await flushPromises()
        expect(w.text()).toContain('P&L Waterfall')
    })
})

describe('Profitability dashboard — insights and notes', () => {
    const editor = (w) => w.find('[contenteditable]')

    test('insights and saved notes are shown', async () => {
        const w = await open()
        expect(w.text()).toContain('Margin slipping')
        expect(w.text()).toContain('omar')
    })

    test('no notes → friendly message', async () => {
        serve({ notes: [] })
        expect((await open()).text()).toContain('No notes saved for this date range yet')
    })

    test('a new note is posted with the date range', async () => {
        const w = await open()
        editor(w).element.innerHTML = '<p>Good quarter</p>'
        await btn(w, 'Save Note').trigger('click'); await flushPromises()
        expect(axios.post).toHaveBeenCalledWith('/companies/7/profitability/notes',
            { date_from: '2026-01-01', date_to: '2026-03-31', note: '<p>Good quarter</p>' })
        expect(editor(w).element.innerHTML).toBe('')
        expect(w.text()).toContain('Note saved')
    })

    test('an empty note is never sent', async () => {
        const w = await open()
        await btn(w, 'Save Note').trigger('click')
        editor(w).element.innerHTML = '<br>'
        await btn(w, 'Save Note').trigger('click'); await flushPromises()
        expect(axios.post).not.toHaveBeenCalled()
    })

    test('Edit → Update sends PUT to that note', async () => {
        const w = await open()
        await btn(w, 'Edit').trigger('click'); await flushPromises()
        expect(editor(w).element.innerHTML).toBe('<i>Review</i>')
        editor(w).element.innerHTML = '<i>Reviewed</i>'
        await btn(w, 'Update Note').trigger('click'); await flushPromises()
        expect(axios.put).toHaveBeenCalledWith('/companies/7/profitability/notes/9', { note: '<i>Reviewed</i>' })
        expect(axios.post).not.toHaveBeenCalled()
    })

    test('Delete asks first', async () => {
        const w = await open()
        const c = vi.spyOn(window, 'confirm')
        c.mockReturnValueOnce(false)
        await btn(w, 'Delete').trigger('click'); await flushPromises()
        expect(axios.delete).not.toHaveBeenCalled()
        c.mockReturnValueOnce(true)
        await btn(w, 'Delete').trigger('click'); await flushPromises()
        expect(axios.delete).toHaveBeenCalledWith('/companies/7/profitability/notes/9')
    })
})
