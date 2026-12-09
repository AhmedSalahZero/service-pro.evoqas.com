// ══════════════════════════════════════════════════════════════════
//  statisticaShowPage.test.js
//
//  One data series (Pages/Statistica/Show.vue), checked by clicking:
//   - header, KPI cards (latest, period change, data points, YoY)
//   - chart: forecast toggle, legend, quick ranges, custom range, tooltip
//   - entries table: newest first, change column, who may edit
//   - select rows → bulk delete
//   - add / edit / delete one entry
//   - import CSV / Excel (file, loading, errors)
//   - forecast table
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => {
    const m = (await import('./_pageHelpers.js')).inertiaMock
    return { ...m, usePage: () => globalThis.__page }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import { sent } from './_pageHelpers.js'
import Page from '../../resources/js/Pages/Statistica/Show.vue'

const norm = (t) => t.replace(/\s+/g, ' ').trim()
let wrappers = []
const setUser = (user, flash = {}) => { globalThis.__page = { props: { auth: { user }, flash } } }
const company = { id: 5, name: 'Acme Services' }

const baseSeries = () => ({ id: 7, name: 'USD / EGP', category: 'fx_rates', frequency: 'daily', unit: 'EGP', source: 'CBE', color: '#3b82f6' })
const baseEntries = () => [
    { id: 11, entry_date: '2026-03-01', value: 50, notes: null },
    { id: 12, entry_date: '2026-03-02', value: 51, notes: 'bump' },
    { id: 13, entry_date: '2026-03-03', value: 49.5, notes: '' },
    { id: 14, entry_date: '2026-03-04', value: 52, notes: 'last' },
]
const baseForecast = () => [
    { date: '2026-03-05', value: 53, lower: 51, upper: 55 },
    { date: '2026-03-06', value: 54, lower: 51.5, upper: 56.5 },
]
const defaults = () => ({
    company, series: baseSeries(), entries: baseEntries(), forecast: baseForecast(),
    growth: { pop: [], yoy: [{ date: '2026-03-04', pct: 4.26 }] },
    filters: { mode: 'all', start_date: '', end_date: '' },
})
const open = (over = {}) => {
    const props = { ...defaults(), ...over }
    const w = mount(Page, { props, attachTo: document.body, global: { mocks: { $page: globalThis.__page } } })
    wrappers.push(w)
    return w
}

beforeEach(() => { sent.length = 0; setUser({ role: 'company_admin' }) })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.useRealTimers() })

const btn = (w, text) => w.findAll('button').find((b) => norm(b.text()) === text || norm(b.text()).includes(text))
const modalBtn = (text) => [...document.body.querySelectorAll('.fixed.inset-0 button')].find((b) => norm(b.textContent) === text)
const modalTitle = () => norm(document.body.querySelector('.fixed.inset-0 h2')?.textContent ?? '')
const modalOpen = () => !!document.body.querySelector('.fixed.inset-0')
const tick = () => new Promise((r) => setTimeout(r))
const setIn = async (el, v) => { el.value = v; el.dispatchEvent(new Event('input')); await tick() }
const rows = (w) => w.findAll('table')[0].findAll('tbody tr')
const cells = (tr) => tr.findAll('td').map((c) => norm(c.text()))
const kpi = (w, title) => norm(w.findAll('p').find((p) => p.text() === title).element.parentElement.textContent)
const tickCheck = async (el, on = true) => { el.checked = on; el.dispatchEvent(new Event('change')); await tick() }
const chartLines = (w) => w.findAll('svg path[stroke-width="1.5"]')

// ══════════════════════════════════════════════════════════════════
describe('Statistica series — header and KPI cards', () => {
    test('shows name, category, frequency, unit and source', () => {
        const w = open()
        expect(w.find('h1').text()).toBe('USD / EGP')
        const t = norm(w.find('.flex-1.min-w-0').text())
        expect(t).toContain('fx rates')
        expect(t).toContain('daily')
        expect(t).toContain('· Unit: EGP')
        expect(t).toContain('· Source: CBE')
        expect(w.findAll('a').map((a) => a.attributes('href'))).toContain('/companies/5/statistica')
    })

    test('no unit and no source → those bits are not shown', () => {
        const w = open({ series: { ...baseSeries(), unit: '', source: null } })
        const t = norm(w.find('.flex-1.min-w-0').text())
        expect(t).not.toContain('Unit:')
        expect(t).not.toContain('Source:')
    })

    test('Latest Value shows the newest entry and its date', () => {
        const w = open()
        const t = kpi(w, 'Latest Value')
        expect(t).toContain('52.00')
        expect(t).toContain('EGP')
        expect(t).toContain('04 Mar 2026')
    })

    test('Period Change = last minus previous, with %, green when up', () => {
        const w = open()
        expect(kpi(w, 'Period Change')).toContain('+2.5000')
        expect(kpi(w, 'Period Change')).toContain('+5.05%')
        expect(w.findAll('p').find((p) => p.text().startsWith('+2.5000')).classes()).toContain('text-green-400')
    })

    test('Period Change is red when the last move was down', () => {
        const e = baseEntries(); e[3].value = 48
        const w = open({ entries: e })
        const p = w.findAll('p').find((x) => x.text().startsWith('-1.5000'))
        expect(p.classes()).toContain('text-red-400')
        expect(kpi(w, 'Period Change')).toContain('-3.03%')
    })

    test('Data Points shows the count and the date range', () => {
        const w = open()
        const t = kpi(w, 'Data Points')
        expect(t).toContain('4')
        expect(t).toContain('01 Mar 2026 → 04 Mar 2026')
    })

    test('YoY Change shows the latest year-on-year, 1 decimal, coloured by sign', () => {
        let w = open()
        expect(kpi(w, 'YoY Change')).toContain('+4.3%')
        expect(w.findAll('p').find((p) => p.text() === '+4.3%').classes()).toContain('text-green-400')
        w = open({ growth: { pop: [], yoy: [{ date: 'x', pct: -3.2 }] } })
        expect(w.findAll('p').find((p) => p.text() === '-3.2%').classes()).toContain('text-red-400')
    })

    test('YoY uses the newest figure, not the first', () => {
        const w = open({ growth: { pop: [], yoy: [{ date: 'a', pct: 1.1 }, { date: 'b', pct: 5.5 }] } })
        expect(kpi(w, 'YoY Change')).toContain('+5.5%')
        expect(kpi(w, 'YoY Change')).not.toContain('1.1')
    })

    test('no year-on-year data → a dash', () => {
        const w = open({ growth: { pop: [], yoy: [] } })
        expect(kpi(w, 'YoY Change')).toContain('—')
        expect(kpi(w, 'YoY Change')).toContain('vs same period last year')
    })

    test('an empty series shows dashes and "No data"', () => {
        const w = open({ entries: [], forecast: [] })
        expect(kpi(w, 'Latest Value')).toContain('—')
        expect(kpi(w, 'Latest Value')).toContain('No data')
        expect(kpi(w, 'Period Change')).toContain('—')
        expect(kpi(w, 'Data Points')).toContain('0')
        expect(kpi(w, 'Data Points')).toContain('No range')
    })

    test('a single entry has no period change', () => {
        const w = open({ entries: [baseEntries()[0]], forecast: [] })
        expect(kpi(w, 'Period Change')).toContain('—')
    })

    test('a success flash is shown', () => {
        setUser({ role: 'company_admin' }, { success: 'Entry saved.' })
        expect(open().text()).toContain('Entry saved.')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica series — chart', () => {
    test('draws the history in the series colour, plus the forecast line and band', () => {
        const w = open()
        const hist = chartLines(w).find((p) => p.attributes('stroke') === '#3b82f6')
        expect(hist).toBeTruthy()
        expect(w.findAll('svg path[stroke="#818cf8"]')).toHaveLength(3)
        expect(w.find('svg path[fill="url(#forecastGrad)"]').exists()).toBe(true)
    })

    test('the forecast line starts at the last real point and ends at the right edge', () => {
        const w = open()
        const d = w.find('svg path[stroke-dasharray="5,4"]').attributes('d')
        const xs = d.slice(1).split(' L').map((p) => Number(p.split(',')[0]))
        expect(xs).toEqual([492, 636, 780])
        const hist = chartLines(w).find((p) => p.attributes('stroke') === '#3b82f6').attributes('d')
        const histXs = hist.slice(1).split(' L').map((p) => Number(p.split(',')[0]))
        expect(histXs).toEqual([60, 204, 348, 492])
    })

    test('the forecast line begins exactly where the history line ends', () => {
        const w = open()
        const pts = (el) => el.attributes('d').slice(1).split(' L')
        const hist = pts(chartLines(w).find((p) => p.attributes('stroke') === '#3b82f6'))
        const fc = pts(w.find('svg path[stroke-dasharray="5,4"]'))
        expect(fc[0]).toBe(hist[hist.length - 1])
    })

    test('the upper and lower dotted lines wrap the forecast line', () => {
        const w = open()
        const ys = (sel) => w.find(sel).attributes('d').slice(1).split(' L').map((p) => Number(p.split(',')[1]))
        const line = ys('svg path[stroke-dasharray="5,4"]').slice(1)
        const up = ys('svg path[stroke-dasharray="2,3"]')
        const lows = w.findAll('svg path[stroke-dasharray="2,3"]').map((p) => p.attributes('d').slice(1).split(' L').map((q) => Number(q.split(',')[1])))
        expect(lows).toHaveLength(2)
        const [upper, lower] = lows
        void up
        line.forEach((y, i) => { expect(upper[i]).toBeLessThan(y); expect(lower[i]).toBeGreaterThan(y) })
    })

    test('with the forecast off, the history uses the whole chart width', async () => {
        const w = open()
        await w.find('div.w-9').trigger('click')
        const d = chartLines(w).find((p) => p.attributes('stroke') === '#3b82f6').attributes('d')
        expect(d.slice(1).split(' L').map((p) => Number(p.split(',')[0]))).toEqual([60, 300, 540, 780])
    })

    test('a rising value is drawn higher up the chart', () => {
        const w = open({ forecast: [] })
        const d = chartLines(w)[0].attributes('d')
        const ys = d.slice(1).split(' L').map((p) => Number(p.split(',')[1]))
        expect(ys[3]).toBeLessThan(ys[0])
        expect(ys[2]).toBeGreaterThan(ys[0])
        expect(ys[2]).toBeCloseTo(180, 5)
        expect(ys[3]).toBeCloseTo(10, 5)
    })

    test('the forecast toggle hides and shows forecast lines and legend', async () => {
        const w = open()
        expect(w.text()).toContain('Forecast (Holt-Winters)')
        expect(w.text()).toContain('Projecting 2 days ahead')
        await w.find('div.w-9').trigger('click')
        expect(w.findAll('svg path[stroke="#818cf8"]')).toHaveLength(0)
        expect(w.find('svg path[fill="url(#forecastGrad)"]').exists()).toBe(false)
        expect(w.text()).not.toContain('Forecast (Holt-Winters)')
        expect(w.find('div.w-9').classes()).toContain('bg-gray-700')
        await w.find('div.w-9').trigger('click')
        expect(w.findAll('svg path[stroke="#818cf8"]')).toHaveLength(3)
        expect(w.find('div.w-9').classes()).toContain('bg-blue-600')
    })

    test.each([['daily', 'days'], ['weekly', 'weeks'], ['monthly', 'months'], ['quarterly', 'quarters']])(
        '%s series projects %s ahead', (freq, word) => {
            const w = open({ series: { ...baseSeries(), frequency: freq } })
            expect(norm(w.text())).toContain(`Projecting 2 ${word} ahead`)
        })

    test('fewer than 2 entries → message instead of a chart', () => {
        const w = open({ entries: [baseEntries()[0]], forecast: [] })
        expect(w.text()).toContain('Not enough data to display chart. Add at least 2 entries.')
        expect(w.find('svg.overflow-visible').exists()).toBe(false)
    })

    test('with 2 or more entries the message is gone', () => {
        expect(open().text()).not.toContain('Not enough data to display chart')
    })
})

describe('Statistica series — date ranges', () => {
    const range = (w, label) => w.findAll('button').find((b) => b.text() === label)
    const active = (w) => ['1M', '3M', '6M', '1Y', 'All'].filter((l) => range(w, l).classes().includes('bg-blue-600'))

    test('All is highlighted when no range is set', () => {
        expect(active(open())).toEqual(['All'])
    })

    test.each([
        ['2026-03-01', '2026-03-31', ['1M']],
        ['2026-01-01', '2026-04-01', ['3M']],
        ['2026-01-01', '2026-06-30', ['6M']],
        ['2025-06-01', '2026-05-31', ['1Y']],
        ['2020-01-01', '2026-05-31', []],
    ])('range %s → %s highlights %j', (start, end, expected) => {
        const w = open({ filters: { mode: 'range', start_date: start, end_date: end } })
        expect(active(w)).toEqual(expected)
    })

    test('the date boxes start from the server filters', () => {
        const w = open({ filters: { mode: 'range', start_date: '2026-01-05', end_date: '2026-02-05' } })
        const [a, b] = w.findAll('input[type=date]')
        expect([a.element.value, b.element.value]).toEqual(['2026-01-05', '2026-02-05'])
    })

    test('All reloads with empty dates', async () => {
        const w = open({ filters: { mode: 'range', start_date: '2026-01-01', end_date: '2026-01-20' } })
        await range(w, 'All').trigger('click')
        expect(sent[0].method).toBe('get')
        expect(sent[0].url).toBe('/companies/5/statistica/7')
        expect(sent[0].data).toEqual({ start_date: '', end_date: '' })
        expect(sent[0].options).toEqual({ preserveScroll: false, preserveState: false })
    })

    test('3M reloads with the last 90 days and fills the date boxes', async () => {
        vi.useFakeTimers({ toFake: ['Date'] })
        vi.setSystemTime(new Date('2026-06-01T12:00:00Z'))
        const w = open()
        await range(w, '3M').trigger('click')
        expect(sent[0].data).toEqual({ start_date: '2026-03-03', end_date: '2026-06-01' })
        const [a, b] = w.findAll('input[type=date]')
        expect([a.element.value, b.element.value]).toEqual(['2026-03-03', '2026-06-01'])
    })

    test.each([['1M', '2026-05-02'], ['6M', '2025-12-03'], ['1Y', '2025-06-01']])('%s starts at %s', async (label, start) => {
        vi.useFakeTimers({ toFake: ['Date'] })
        vi.setSystemTime(new Date('2026-06-01T12:00:00Z'))
        const w = open()
        await range(w, label).trigger('click')
        expect(sent[0].data).toEqual({ start_date: start, end_date: '2026-06-01' })
    })

    test('Apply sends the typed dates', async () => {
        const w = open()
        const [a, b] = w.findAll('input[type=date]')
        await a.setValue('2026-02-01'); await b.setValue('2026-02-20')
        await range(w, 'Apply').trigger('click')
        expect(sent[0].data).toEqual({ start_date: '2026-02-01', end_date: '2026-02-20' })
    })

    test('Apply does nothing while a date is missing', async () => {
        const w = open()
        const [a] = w.findAll('input[type=date]')
        await a.setValue('2026-02-01')
        await range(w, 'Apply').trigger('click')
        expect(sent).toHaveLength(0)
    })
})

describe('Statistica series — chart tooltip', () => {
    const hover = async (w, x) => {
        const svg = w.find('svg.overflow-visible')
        svg.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 800, height: 200, right: 800, bottom: 200 })
        await svg.trigger('mousemove', { clientX: x, clientY: 40 })
    }
    const tip = () => norm(document.body.querySelector('.fixed.z-50')?.textContent ?? '')

    test('hovering a historical point shows its date and value, no forecast tag', async () => {
        const w = open()
        await hover(w, 492)
        expect(tip()).toContain('04 Mar 2026')
        expect(tip()).toContain('52.00')
        expect(tip()).toContain('EGP')
        expect(tip()).not.toContain('Forecast')
    })

    test('hovering the forecast part shows ✨ Forecast with its range', async () => {
        const w = open()
        await hover(w, 636)
        expect(tip()).toContain('05 Mar 2026')
        expect(tip()).toContain('53.00')
        expect(tip()).toContain('✨ Forecast')
        expect(tip()).toContain('Range: 51.00 – 55.00')
    })

    test('with the forecast switched off, the right edge is the last real entry', async () => {
        const w = open()
        await w.find('div.w-9').trigger('click')
        await hover(w, 780)
        expect(tip()).toContain('04 Mar 2026')
        expect(tip()).not.toContain('Forecast')
    })

    test('the left edge picks the first entry', async () => {
        const w = open()
        await hover(w, 60)
        expect(tip()).toContain('01 Mar 2026')
        expect(tip()).toContain('50.00')
    })

    test('the tooltip sits to the right of the point, and flips left near the screen edge', async () => {
        const w = open()
        const svg = w.find('svg.overflow-visible')
        svg.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1000, height: 200, right: 1000, bottom: 200 })
        await svg.trigger('mousemove', { clientX: 75, clientY: 40 })
        expect(document.body.querySelector('.fixed.z-50').style.left).toBe('91px')
        await svg.trigger('mousemove', { clientX: 975, clientY: 40 })
        expect(document.body.querySelector('.fixed.z-50').style.left).toBe('815px')
    })

    test('leaving the chart hides the tooltip', async () => {
        const w = open()
        await hover(w, 300)
        expect(tip()).not.toBe('')
        await w.find('svg.overflow-visible').trigger('mouseleave')
        expect(tip()).toBe('')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica series — entries table', () => {
    test('lists entries newest first with a count', () => {
        const w = open()
        expect(rows(w).map((r) => cells(r)[1])).toEqual(['04 Mar 2026', '03 Mar 2026', '02 Mar 2026', '01 Mar 2026'])
        expect(w.text()).toContain('4 entries · newest first')
    })

    test('each row: value with unit, change vs the day before, notes', () => {
        const w = open()
        const c = rows(w).map(cells)
        expect(c[0].slice(2)).toEqual(['52.00 EGP', '+2.5000', 'last', ''])
        expect(c[1].slice(2)).toEqual(['49.50 EGP', '-1.5000', '', ''])
        expect(c[2].slice(2)).toEqual(['51.00 EGP', '+1.0000', 'bump', ''])
        expect(c[3].slice(2)).toEqual(['50.00 EGP', '—', '', ''])
    })

    test('change is green when up and red when down', () => {
        const w = open()
        const span = (i) => rows(w)[i].findAll('td')[3].find('span')
        expect(span(0).classes()).toContain('text-green-400')
        expect(span(1).classes()).toContain('text-red-400')
    })

    test('an unchanged value shows a dash, not +0.0000', () => {
        const e = baseEntries(); e[3].value = 49.5
        const w = open({ entries: e })
        expect(cells(rows(w)[0])[3]).toBe('—')
    })

    test('with no entries the select-all box is not ticked', () => {
        const w = open({ entries: [], forecast: [] })
        expect(w.find('thead input[type=checkbox]').element.checked).toBe(false)
    })

    test('an empty series says how to start', () => {
        const w = open({ entries: [], forecast: [] })
        expect(w.findAll('table')[0].text()).toContain('No entries yet. Click "Add Entry" to start recording data.')
        expect(w.findAll('table')[0].find('td[colspan]').attributes('colspan')).toBe('6')
    })

    test('values from 1,000 up show at most 2 decimals; smaller ones at least 2', () => {
        const e = baseEntries(); e[3].value = 1500.5; e[2].value = 7
        const w = open({ entries: e })
        expect(cells(rows(w)[0])[2]).toBe('1,500.5 EGP')
        expect(cells(rows(w)[1])[2]).toBe('7.00 EGP')
    })

    test('large values get thousand separators', () => {
        const e = baseEntries(); e[3].value = 12345.678
        const w = open({ entries: e })
        expect(cells(rows(w)[0])[2]).toContain('12,345.68')
    })
})

describe('Statistica series — who may edit', () => {
    test.each([
        ['company_admin', { role: 'company_admin' }, true],
        ['manager', { role: 'manager' }, true],
        ['super admin', { role: 'viewer', is_super_admin: true }, true],
        ['analyst', { role: 'analyst' }, false],
        ['sales manager', { role: 'sales_manager' }, false],
        ['viewer', { role: 'viewer' }, false],
    ])('%s → can edit: %s', (_n, user, can) => {
        setUser(user)
        const w = open()
        expect(!!btn(w, 'Add Entry')).toBe(can)
        expect(!!btn(w, 'Import CSV / Excel')).toBe(can)
        expect(w.text().includes('Template')).toBe(can)
        expect(w.text().includes('View Only')).toBe(!can)
        expect(w.findAll('input[type=checkbox]').length > 0).toBe(can)
        expect(cells(rows(w)[0]).length).toBe(can ? 6 : 5)
        expect(rows(w)[0].findAll('button').length).toBe(can ? 2 : 0)
    })

    test('a viewer sees the shorter "no entries" row', () => {
        setUser({ role: 'viewer' })
        const w = open({ entries: [], forecast: [] })
        expect(w.findAll('table')[0].find('td[colspan]').attributes('colspan')).toBe('5')
    })

    test('the Template link points to the template download', () => {
        const w = open()
        expect(w.findAll('a').find((a) => a.text() === 'Template').attributes('href')).toBe('/companies/5/statistica/template')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica series — select and bulk delete', () => {
    const boxes = (w) => w.findAll('tbody input[type=checkbox]')
    const head = (w) => w.find('thead input[type=checkbox]')

    test('nothing selected → no toolbar', () => {
        const w = open()
        expect(w.text()).not.toContain('selected')
        expect(w.text()).not.toContain('Delete Selected')
    })

    test('ticking a row shows the count and highlights the row', async () => {
        const w = open()
        await tickCheck(boxes(w)[1].element)
        expect(w.text()).toContain('1 selected')
        expect(w.text()).toContain('Delete Selected')
        expect(rows(w)[1].classes()).toContain('bg-blue-950/30')
        expect(rows(w)[0].classes()).not.toContain('bg-blue-950/30')
        await tickCheck(boxes(w)[1].element, false)
        expect(w.text()).not.toContain('selected')
    })

    test('the header box selects everything, then clears it', async () => {
        const w = open()
        await tickCheck(head(w).element)
        expect(w.text()).toContain('4 selected')
        expect(boxes(w).every((b) => b.element.checked)).toBe(true)
        await tickCheck(head(w).element, false)
        expect(w.text()).not.toContain('selected')
        expect(boxes(w).some((b) => b.element.checked)).toBe(false)
    })

    test('a partial selection makes the header box indeterminate', async () => {
        const w = open()
        await tickCheck(boxes(w)[0].element)
        expect(head(w).element.indeterminate).toBe(true)
        expect(head(w).element.checked).toBe(false)
        await tickCheck(head(w).element)
        expect(head(w).element.indeterminate).toBe(false)
        expect(head(w).element.checked).toBe(true)
    })

    test('Clear empties the selection', async () => {
        const w = open()
        await tickCheck(head(w).element)
        await btn(w, 'Clear').trigger('click')
        expect(w.text()).not.toContain('selected')
    })

    test('Delete Selected asks first, with a singular title for one entry', async () => {
        const w = open()
        await tickCheck(boxes(w)[0].element)
        await btn(w, 'Delete Selected').trigger('click')
        expect(modalTitle()).toBe('Delete 1 Entry')
        expect(norm(document.body.textContent)).toContain('permanently delete 1 entry')
        expect(modalBtn('Delete 1 Entry')).toBeTruthy()
        expect(sent).toHaveLength(0)
    })

    test('Cancel keeps everything', async () => {
        const w = open()
        await tickCheck(head(w).element)
        await btn(w, 'Delete Selected').trigger('click')
        expect(modalTitle()).toBe('Delete 4 Entries')
        modalBtn('Cancel').click(); await tick()
        expect(modalOpen()).toBe(false)
        expect(w.text()).toContain('4 selected')
        expect(sent).toHaveLength(0)
    })

    test('confirming posts the ids and clears the selection on success', async () => {
        const w = open()
        await tickCheck(boxes(w)[0].element)   // newest = id 14
        await tickCheck(boxes(w)[3].element)   // oldest = id 11
        await btn(w, 'Delete Selected').trigger('click')
        modalBtn('Delete 2 Entries').click()
        expect(sent).toHaveLength(1)
        expect(sent[0].method).toBe('post')
        expect(sent[0].url).toBe('/companies/5/statistica/7/bulk-delete')
        expect(sent[0].data).toEqual({ ids: [14, 11] })
        expect(sent[0].options.preserveScroll).toBe(false)
        expect(sent[0].options.preserveState).toBe(false)
        sent[0].options.onSuccess(); await tick()
        expect(modalOpen()).toBe(false)
        expect(w.text()).not.toContain('selected')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica series — add, edit and delete one entry', () => {
    test('Add Entry opens a form with today\'s date and an empty value', async () => {
        vi.useFakeTimers({ toFake: ['Date'] })
        vi.setSystemTime(new Date('2026-06-01T12:00:00Z'))
        const w = open()
        await btn(w, 'Add Entry').trigger('click')
        expect(modalTitle()).toBe('Add Entry')
        expect(document.body.querySelector('.fixed.inset-0 input[type=date]').value).toBe('2026-06-01')
        expect(document.body.querySelector('.fixed.inset-0 input[type=number]').value).toBe('')
        expect(norm(document.body.textContent)).toContain('Value (EGP)')
        expect(modalBtn('Add Entry').disabled).toBe(true)
    })

    test('without a unit the label says "number"', async () => {
        const w = open({ series: { ...baseSeries(), unit: '' } })
        await btn(w, 'Add Entry').trigger('click')
        expect(norm(document.body.textContent)).toContain('Value (number)')
    })

    test('a value enables Add; the form posts to this series', async () => {
        const w = open()
        await btn(w, 'Add Entry').trigger('click')
        await setIn(document.body.querySelector('.fixed.inset-0 input[type=date]'), '2026-03-10')
        await setIn(document.body.querySelector('.fixed.inset-0 input[type=number]'), '51.25')
        await setIn(document.body.querySelector('.fixed.inset-0 input[type=text]'), 'CBE fixing')
        expect(modalBtn('Add Entry').disabled).toBe(false)
        modalBtn('Add Entry').click()
        expect(sent[0].method).toBe('post')
        expect(sent[0].url).toBe('/companies/5/statistica/7/entries')
        expect(sent[0].data).toEqual({ entry_date: '2026-03-10', value: 51.25, notes: 'CBE fixing' })
        sent[0].options.onSuccess(); await tick()
        expect(modalOpen()).toBe(false)
    })

    test('a value of 0 is allowed', async () => {
        const w = open()
        await btn(w, 'Add Entry').trigger('click')
        await setIn(document.body.querySelector('.fixed.inset-0 input[type=number]'), '0')
        expect(modalBtn('Add Entry').disabled).toBe(false)
    })

    test('clearing the date disables Add', async () => {
        const w = open()
        await btn(w, 'Add Entry').trigger('click')
        await setIn(document.body.querySelector('.fixed.inset-0 input[type=number]'), '5')
        await setIn(document.body.querySelector('.fixed.inset-0 input[type=date]'), '')
        expect(modalBtn('Add Entry').disabled).toBe(true)
    })

    test('Cancel and ✕ close without sending', async () => {
        const w = open()
        await btn(w, 'Add Entry').trigger('click')
        modalBtn('Cancel').click(); await tick()
        expect(modalOpen()).toBe(false)
        await btn(w, 'Add Entry').trigger('click')
        document.body.querySelector('.fixed.inset-0 .border-b button').click(); await tick()
        expect(modalOpen()).toBe(false)
        expect(sent).toHaveLength(0)
    })

    test('edit opens the row filled in; a missing note becomes empty text', async () => {
        const w = open()
        rows(w)[1].findAll('button')[0].element.click(); await tick()   // 03 Mar, id 13, notes ''
        expect(modalTitle()).toBe('Edit Entry')
        expect(document.body.querySelector('.fixed.inset-0 input[type=date]').value).toBe('2026-03-03')
        expect(document.body.querySelector('.fixed.inset-0 input[type=number]').value).toBe('49.5')
        expect(document.body.querySelector('.fixed.inset-0 input[type=text]').value).toBe('')
        expect(modalBtn('Save Changes')).toBeTruthy()
    })

    test('Save Changes sends a PUT for that entry', async () => {
        const w = open()
        rows(w)[2].findAll('button')[0].element.click(); await tick()   // 02 Mar, id 12
        await setIn(document.body.querySelector('.fixed.inset-0 input[type=number]'), '51.5')
        modalBtn('Save Changes').click()
        expect(sent[0].method).toBe('put')
        expect(sent[0].url).toBe('/companies/5/statistica/7/entries/12')
        expect(sent[0].data).toEqual({ entry_date: '2026-03-02', value: 51.5, notes: 'bump' })
        sent[0].options.onSuccess(); await tick()
        expect(modalOpen()).toBe(false)
    })

    test('an entry without a note is sent with empty notes, not null', async () => {
        const w = open()
        rows(w)[3].findAll('button')[0].element.click(); await tick()   // 01 Mar, id 11, notes null
        modalBtn('Save Changes').click()
        expect(sent[0].url).toBe('/companies/5/statistica/7/entries/11')
        expect(sent[0].data.notes).toBe('')
    })

    test('after editing, Add Entry starts blank again', async () => {
        const w = open()
        rows(w)[0].findAll('button')[0].element.click(); await tick()
        modalBtn('Cancel').click(); await tick()
        await btn(w, 'Add Entry').trigger('click')
        expect(modalTitle()).toBe('Add Entry')
        expect(document.body.querySelector('.fixed.inset-0 input[type=number]').value).toBe('')
        expect(document.body.querySelector('.fixed.inset-0 input[type=text]').value).toBe('')
    })

    test('the bin asks first and names the date', async () => {
        const w = open()
        rows(w)[3].findAll('button')[1].element.click(); await tick()
        expect(modalTitle()).toBe('Delete Entry')
        expect(norm(document.body.textContent)).toContain('Remove the entry for 01 Mar 2026?')
        expect(sent).toHaveLength(0)
        modalBtn('Cancel').click(); await tick()
        expect(modalOpen()).toBe(false)
        expect(sent).toHaveLength(0)
    })

    test('Delete sends DELETE for that entry and closes on success', async () => {
        const w = open()
        rows(w)[0].findAll('button')[1].element.click(); await tick()
        modalBtn('Delete').click()
        expect(sent[0].method).toBe('delete')
        expect(sent[0].url).toBe('/companies/5/statistica/7/entries/14')
        sent[0].options.onSuccess(); await tick()
        expect(modalOpen()).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica series — import', () => {
    const file = (name = 'rates.csv', size = 100) => { const f = new File(['a,b'], name, { type: 'text/csv' }); return f }
    const choose = async (f) => {
        const input = document.body.querySelector('.fixed.inset-0 input[type=file]')
        Object.defineProperty(input, 'files', { value: [f], configurable: true })
        input.dispatchEvent(new Event('change')); await tick()
        return input
    }

    test('opens with the format help, the file picker and a disabled Import', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        expect(modalTitle()).toBe('Import CSV / Excel')
        const t = norm(document.body.textContent)
        expect(t).toContain('Column A: Date')
        expect(t).toContain('Column B: Value (numeric)')
        expect(t).toContain('Duplicate dates will be updated.')
        expect(document.body.querySelector('input[type=file]').getAttribute('accept')).toBe('.csv,.xlsx,.xls')
        expect(modalBtn('Import').disabled).toBe(true)
        const dl = [...document.body.querySelectorAll('.fixed.inset-0 a')].find((a) => a.textContent.includes('Download Template'))
        expect(dl.getAttribute('href')).toBe('/companies/5/statistica/template')
    })

    test('choosing a file enables Import', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        await choose(file())
        expect(modalBtn('Import').disabled).toBe(false)
    })

    test('Import posts the file as form data to this series', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        const f = file('rates.csv')
        await choose(f)
        modalBtn('Import').click(); await tick()
        expect(sent[0].method).toBe('post')
        expect(sent[0].url).toBe('/companies/5/statistica/7/import')
        expect(sent[0].data instanceof FormData).toBe(true)
        expect(sent[0].data.get('file').name).toBe('rates.csv')
        expect(sent[0].options.forceFormData).toBe(true)
        expect(sent[0].options.preserveScroll).toBe(false)
        expect(sent[0].options.preserveState).toBe(false)
    })

    test('while importing the button says Importing… and is disabled', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        await choose(file())
        modalBtn('Import').click(); await tick()
        const b = modalBtn('Importing…')
        expect(b).toBeTruthy()
        expect(b.disabled).toBe(true)
    })

    test('success closes the window', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        await choose(file())
        modalBtn('Import').click(); await tick()
        sent[0].options.onSuccess(); await tick()
        expect(modalOpen()).toBe(false)
    })

    test('an error from the server is shown and Import works again', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        await choose(file())
        modalBtn('Import').click(); await tick()
        sent[0].options.onError({ file: 'No valid rows found.' }); await tick()
        expect(norm(document.body.textContent)).toContain('No valid rows found.')
        expect(modalBtn('Import').disabled).toBe(false)
    })

    test('an error without a message shows the general one', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        await choose(file())
        modalBtn('Import').click(); await tick()
        sent[0].options.onError({}); await tick()
        expect(norm(document.body.textContent)).toContain('Import failed. Please check your file and try again.')
    })

    test('choosing another file clears the error', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        await choose(file())
        modalBtn('Import').click(); await tick()
        sent[0].options.onError({ file: 'Bad file' }); await tick()
        await choose(file('second.csv'))
        expect(norm(document.body.textContent)).not.toContain('Bad file')
    })

    test('trying again clears the old error straight away', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        await choose(file())
        modalBtn('Import').click(); await tick()
        sent[0].options.onError({ file: 'Bad file' }); await tick()
        expect(norm(document.body.textContent)).toContain('Bad file')
        modalBtn('Import').click(); await tick()
        expect(norm(document.body.textContent)).not.toContain('Bad file')
        expect(modalBtn('Importing…')).toBeTruthy()
    })

    test('✕ closes the window and forgets the error', async () => {
        const w = open()
        await btn(w, 'Import CSV / Excel').trigger('click')
        await choose(file())
        modalBtn('Import').click(); await tick()
        sent[0].options.onError({ file: 'Bad file' }); await tick()
        document.body.querySelector('.fixed.inset-0 .border-b button').click(); await tick()
        expect(modalOpen()).toBe(false)
        await btn(w, 'Import CSV / Excel').trigger('click')
        expect(norm(document.body.textContent)).not.toContain('Bad file')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica series — forecast table', () => {
    test('lists each forecast day with value and range', () => {
        const w = open()
        const c = w.findAll('table')[1].findAll('tbody tr').map(cells)
        expect(c).toEqual([
            ['05 Mar 2026', '53.00', '51.00–55.00'],
            ['06 Mar 2026', '54.00', '51.50–56.50'],
        ])
        expect(w.text()).toContain('Holt-Winters exponential smoothing')
    })

    test('no forecast → message and no second table', () => {
        const w = open({ forecast: [] })
        expect(w.text()).toContain('Add at least 4 data points to generate a forecast.')
        expect(w.findAll('table')).toHaveLength(1)
    })
})
