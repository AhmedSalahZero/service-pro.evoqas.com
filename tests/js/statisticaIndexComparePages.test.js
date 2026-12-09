// ══════════════════════════════════════════════════════════════════
//  statisticaIndexComparePages.test.js
//
//  Statistica list (Pages/Statistica/Index.vue) and Compare
//  (Pages/Statistica/Compare.vue), checked by clicking:
//   - category tabs and counts, cards, change badge, sparkline
//   - who may create / edit / delete (View Only for everyone else)
//   - New / Edit series modal (presets, disabled Save, payloads)
//   - Delete modal
//   - Compare: pick series, dual-axis warning, ranges, stats, tooltip
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => {
    const m = (await import('./_pageHelpers.js')).inertiaMock
    return { ...m, useForm: undefined, usePage: () => globalThis.__page }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import { sent } from './_pageHelpers.js'
import Index from '../../resources/js/Pages/Statistica/Index.vue'
import Compare from '../../resources/js/Pages/Statistica/Compare.vue'

const norm = (t) => t.replace(/\s+/g, ' ').trim()
let wrappers = []
const setUser = (user, flash = {}) => { globalThis.__page = { props: { auth: { user }, flash } } }
const company = { id: 5, name: 'Acme Services' }

const series = () => [
    { id: 1, name: 'USD / EGP', category: 'fx_rates', frequency: 'daily', source: 'CBE', unit: 'EGP', color: '#3b82f6',
      description: 'Dollar', latest_value: 50.1234, latest_date: '2026-04-01', entry_count: 30, change_pct: 1.5,
      sparkline: [{ value: 1 }, { value: 3 }, { value: 2 }] },
    { id: 2, name: 'Brent Crude Oil', category: 'oil_energy', frequency: 'weekly', source: null, unit: 'USD/bbl', color: '#10b981',
      description: null, latest_value: 1234.5, latest_date: '2026-03-30', entry_count: 12, change_pct: -2.1, sparkline: [] },
    { id: 3, name: 'My Index', category: 'custom', frequency: 'monthly', source: 'Me', unit: '%', color: '#f59e0b',
      description: '', latest_value: null, latest_date: null, entry_count: 0, change_pct: null, sparkline: null },
    { id: 4, name: 'Flat One', category: 'fx_rates', frequency: 'daily', source: 'X', unit: 'EGP', color: '#ef4444',
      description: '', latest_value: 10, latest_date: '2026-04-01', entry_count: 2, change_pct: 0, sparkline: [] },
]

const open = (Comp, props, flash) => {
    const w = mount(Comp, { props, attachTo: document.body, global: { mocks: { $page: globalThis.__page } } })
    wrappers.push(w)
    return w
}
const openIndex = (list = series()) => open(Index, { company, series: list })

beforeEach(() => { sent.length = 0; setUser({ role: 'company_admin' }) })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.useRealTimers() })

const btn = (w, text) => w.findAll('button').find((b) => norm(b.text()).includes(text))
const bodyBtn = (text) => [...document.body.querySelectorAll('.fixed.inset-0 button')].find((b) => norm(b.textContent).includes(text))
const cards = (w) => w.findAll('h3').map((h) => h.text())
const setIn = async (el, v) => { el.value = v; el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input')); await new Promise((r) => setTimeout(r)) }

// ══════════════════════════════════════════════════════════════════
describe('Statistica list — page and cards', () => {
    test('shows the company and one card per series', () => {
        const w = openIndex()
        expect(norm(w.text())).toContain('Acme Services · Macro market data tracker')
        expect(cards(w)).toEqual(['USD / EGP', 'Brent Crude Oil', 'My Index', 'Flat One'])
    })

    test('category tabs show their counts', () => {
        const w = openIndex()
        const tabs = w.findAll('button').map((b) => norm(b.text()))
        for (const t of ['All (4)', 'FX Rates (2)', 'Oil & Energy (1)', 'Commodities (0)', 'Interest Rates (0)', 'Custom (1)']) {
            expect(tabs.some((x) => x.includes(t))).toBe(true)
        }
    })

    test('clicking a tab filters the cards and the active tab is blue', async () => {
        const w = openIndex()
        await btn(w, 'FX Rates').trigger('click')
        expect(cards(w)).toEqual(['USD / EGP', 'Flat One'])
        expect(btn(w, 'FX Rates').classes()).toContain('bg-blue-600')
        expect(btn(w, 'All (4)').classes()).not.toContain('bg-blue-600')
        await btn(w, 'Custom').trigger('click')
        expect(cards(w)).toEqual(['My Index'])
        await btn(w, 'All (4)').trigger('click')
        expect(cards(w)).toHaveLength(4)
    })

    test('a category with no series shows the empty state', async () => {
        const w = openIndex()
        await btn(w, 'Commodities').trigger('click')
        expect(w.text()).toContain('No data series yet')
        expect(w.findAll('h3')).toHaveLength(0)
        expect(w.text()).toContain('+ Create First Series')
    })

    test('a card shows value, unit, date, entries, category, frequency and source', () => {
        const w = openIndex()
        const t = norm(w.findAll('h3')[0].element.closest('.group').textContent)
        expect(t).toContain('USD / EGP')
        expect(t).toContain('50.1234')
        expect(t).toContain('EGP')
        expect(t).toContain('01 Apr 2026')
        expect(t).toContain('30 entries')
        expect(t).toContain('FX Rates')
        expect(t).toContain('daily')
        expect(t).toContain('Source: CBE')
    })

    test('values of 1,000 or more get thousand separators, at most 2 decimals', () => {
        const w = openIndex()
        expect(norm(w.findAll('h3')[1].element.closest('.group').textContent)).toContain('1,234.5')
    })

    test('no source → no "Source:" line', () => {
        const w = openIndex()
        expect(w.findAll('h3')[1].element.closest('.group').textContent).not.toContain('Source:')
    })

    test('a series without data says "No data yet"', () => {
        const w = openIndex()
        const t = w.findAll('h3')[2].element.closest('.group').textContent
        expect(t).toContain('No data yet')
        expect(t).not.toContain('entries')
    })

    test('change badge: up is green ▲, down is red ▼, zero is grey –, null has none', () => {
        const w = openIndex()
        const badge = (i) => w.findAll('h3')[i].element.closest('.group').querySelector('.text-sm.font-semibold.px-2')
        expect(norm(badge(0).textContent)).toBe('▲1.5%')
        expect(badge(0).className).toContain('text-green-400')
        expect(norm(badge(1).textContent)).toBe('▼2.1%')
        expect(badge(1).className).toContain('text-red-400')
        expect(norm(badge(3).textContent)).toBe('–0%')
        expect(badge(3).className).toContain('text-gray-400')
        expect(badge(2)).toBeNull()
    })

    test('the sparkline is drawn only when there are 2 or more points', () => {
        const w = openIndex()
        const group = (i) => w.findAll('h3')[i].element.closest('.group')
        const paths = group(0).querySelectorAll('svg path[stroke]')
        expect(paths).toHaveLength(1)
        expect(paths[0].getAttribute('d')).toMatch(/^M4,/)
        expect(paths[0].getAttribute('stroke')).toBe('#3b82f6')
        expect(group(1).querySelectorAll('svg path[stroke]')).toHaveLength(0)
        expect(group(2).querySelectorAll('svg path[stroke]')).toHaveLength(0)
    })

    test('a single point is not enough for a sparkline (flat line shown instead)', () => {
        const one = [{ ...series()[0], sparkline: [{ value: 5 }] }]
        const w = openIndex(one)
        const g = w.findAll('h3')[0].element.closest('.group')
        expect(g.querySelectorAll('svg path[stroke]')).toHaveLength(0)
        expect(g.querySelector('.h-px')).not.toBeNull()
    })

    test('values keep exactly the right decimals', () => {
        const w = openIndex()
        const big = w.findAll('h3')[1].element.closest('.group').querySelector('.text-3xl').textContent.trim()
        const small = w.findAll('h3')[0].element.closest('.group').querySelector('.text-3xl').textContent.trim()
        expect(big).toBe('1,234.5')
        expect(small).toBe('50.1234')
        const w2 = openIndex([{ ...series()[0], latest_value: 7 }])
        expect(w2.find('.text-3xl').text()).toBe('7.00')
    })

    test('sparkline: highest value is at the top, lowest at the bottom', () => {
        const w = openIndex()
        const d = w.findAll('h3')[0].element.closest('.group').querySelector('svg path[stroke]').getAttribute('d')
        const ys = d.slice(1).split(' L').map((p) => Number(p.split(',')[1]))
        expect(ys).toEqual([44, 4, 24])
    })

    test('the fill path closes along the bottom', () => {
        const w = openIndex()
        const d = w.findAll('h3')[0].element.closest('.group').querySelector('svg path[fill^="url"]').getAttribute('d')
        expect(d.endsWith('L196,44 L4,44 Z')).toBe(true)
    })

    test('each card links to its detail page and Compare is linked in the header', () => {
        const w = openIndex()
        const hrefs = w.findAll('a').map((a) => a.attributes('href'))
        expect(hrefs).toContain('/companies/5/statistica/1')
        expect(hrefs).toContain('/companies/5/statistica/4')
        expect(hrefs).toContain('/companies/5/statistica/compare')
    })

    test('a success flash is shown', () => {
        setUser({ role: 'company_admin' }, { success: 'Series created.' })
        const w = openIndex()
        expect(w.text()).toContain('Series created.')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica list — who may edit', () => {
    test.each([
        ['company_admin', { role: 'company_admin' }, true],
        ['manager', { role: 'manager' }, true],
        ['super admin', { role: 'viewer', is_super_admin: true }, true],
        ['analyst', { role: 'analyst' }, false],
        ['sales manager', { role: 'sales_manager' }, false],
        ['viewer', { role: 'viewer' }, false],
    ])('%s → can edit: %s', (_n, user, can) => {
        setUser(user)
        const w = openIndex()
        expect(!!btn(w, 'New Series')).toBe(can)
        expect(w.text().includes('View Only')).toBe(!can)
        expect(w.findAll('div.opacity-0 button').length > 0).toBe(can)
    })

    test('a viewer sees no "Create First Series" button on the empty page', () => {
        setUser({ role: 'viewer' })
        const w = openIndex([])
        expect(w.text()).toContain('No data series yet')
        expect(w.text()).not.toContain('Create First Series')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica list — New / Edit series', () => {
    test('New Series opens an empty form with FX Rates selected', async () => {
        const w = openIndex()
        await btn(w, 'New Series').trigger('click')
        expect(document.body.textContent).toContain('New Data Series')
        const inputs = document.body.querySelectorAll('input[type=text]')
        expect([...inputs].map((i) => i.value)).toEqual(['', '', ''])
        expect(document.body.querySelector('select').value).toBe('daily')
        expect(bodyBtn('FX Rates').className).toContain('border-blue-500')
        expect(bodyBtn('Create Series').disabled).toBe(true)
    })

    test('presets follow the category', async () => {
        const w = openIndex()
        await btn(w, 'New Series').trigger('click')
        expect(document.body.textContent).toContain('Quick Presets')
        expect(bodyBtn('USD / EGP')).toBeTruthy()
        bodyBtn('Oil & Energy').click(); await w.vm.$nextTick()
        expect(bodyBtn('Brent Crude Oil')).toBeTruthy()
        expect(bodyBtn('USD / EGP')).toBeFalsy()
        bodyBtn('Custom').click(); await w.vm.$nextTick()
        expect(document.body.textContent).not.toContain('Quick Presets')
    })

    test('a preset fills name, unit, frequency and source', async () => {
        const w = openIndex()
        await btn(w, 'New Series').trigger('click')
        bodyBtn('Oil & Energy').click(); await w.vm.$nextTick()
        bodyBtn('Gasoline Egypt').click(); await w.vm.$nextTick()
        const [name, unit, source] = document.body.querySelectorAll('input[type=text]')
        expect(name.value).toBe('Gasoline Egypt')
        expect(unit.value).toBe('EGP/L')
        expect(source.value).toBe('EGPC')
        expect(document.body.querySelector('select').value).toBe('monthly')
        expect(bodyBtn('Create Series').disabled).toBe(false)
    })

    test('a colour swatch sets the colour', async () => {
        const w = openIndex()
        await btn(w, 'New Series').trigger('click')
        const sw = [...document.body.querySelectorAll('button.rounded-full')]
        expect(sw).toHaveLength(10)
        sw[3].click(); await w.vm.$nextTick()
        expect(document.body.querySelector('input[type=color]').value).toBe('#ef4444')
        expect(sw[3].className).toContain('border-white')
    })

    test('Create Series posts the form and closes on success', async () => {
        const w = openIndex()
        await btn(w, 'New Series').trigger('click')
        const [name, unit, source] = document.body.querySelectorAll('input[type=text]')
        await setIn(name, 'Gold spot'); await setIn(unit, 'USD/oz'); await setIn(source, 'LBMA')
        await setIn(document.body.querySelector('select'), 'weekly')
        await setIn(document.body.querySelector('textarea'), 'Notes here')
        bodyBtn('Create Series').click()
        expect(sent).toHaveLength(1)
        expect(sent[0].method).toBe('post')
        expect(sent[0].url).toBe('/companies/5/statistica')
        expect(sent[0].data).toEqual({ name: 'Gold spot', category: 'fx_rates', unit: 'USD/oz', frequency: 'weekly',
            color: '#3b82f6', description: 'Notes here', source: 'LBMA' })
        sent[0].options.onSuccess(); await w.vm.$nextTick()
        expect(document.body.textContent).not.toContain('New Data Series')
    })

    test('Cancel and ✕ close the form without sending', async () => {
        const w = openIndex()
        await btn(w, 'New Series').trigger('click')
        bodyBtn('Cancel').click(); await w.vm.$nextTick()
        expect(document.body.textContent).not.toContain('New Data Series')
        await btn(w, 'New Series').trigger('click')
        document.body.querySelector('.fixed.inset-0 .border-b button').click(); await w.vm.$nextTick()
        expect(document.body.textContent).not.toContain('New Data Series')
        expect(sent).toHaveLength(0)
    })

    test('opening New Series again starts empty (nothing kept from before)', async () => {
        const w = openIndex()
        await btn(w, 'New Series').trigger('click')
        await setIn(document.body.querySelector('input[type=text]'), 'Half typed')
        bodyBtn('Cancel').click(); await w.vm.$nextTick()
        await btn(w, 'New Series').trigger('click')
        expect(document.body.querySelector('input[type=text]').value).toBe('')
    })

    test('Edit opens the form filled with the series', async () => {
        const w = openIndex()
        w.findAll('div.opacity-0')[1].findAll('button')[0].element.click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('Edit Series')
        const [name, unit, source] = document.body.querySelectorAll('input[type=text]')
        expect([name.value, unit.value, source.value]).toEqual(['Brent Crude Oil', 'USD/bbl', ''])
        expect(document.body.querySelector('select').value).toBe('weekly')
        expect(bodyBtn('Oil & Energy').className).toContain('border-blue-500')
        expect(bodyBtn('Save Changes')).toBeTruthy()
    })

    test('Save Changes sends a PUT to that series', async () => {
        const w = openIndex()
        w.findAll('div.opacity-0')[0].findAll('button')[0].element.click(); await w.vm.$nextTick()
        await setIn(document.body.querySelector('input[type=text]'), 'USD / EGP (CBE)')
        bodyBtn('Save Changes').click()
        expect(sent[0].method).toBe('put')
        expect(sent[0].url).toBe('/companies/5/statistica/1')
        expect(sent[0].data.name).toBe('USD / EGP (CBE)')
        expect(sent[0].data.description).toBe('Dollar')
        expect(sent[0].data.source).toBe('CBE')
        sent[0].options.onSuccess(); await w.vm.$nextTick()
        expect(document.body.textContent).not.toContain('Edit Series')
    })

    test('clearing the name disables Save', async () => {
        const w = openIndex()
        w.findAll('div.opacity-0')[0].findAll('button')[0].element.click(); await w.vm.$nextTick()
        await setIn(document.body.querySelector('input[type=text]'), '')
        expect(bodyBtn('Save Changes').disabled).toBe(true)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Statistica list — delete', () => {
    test('the bin button asks first and names the series', async () => {
        const w = openIndex()
        w.findAll('div.opacity-0')[1].findAll('button')[1].element.click(); await w.vm.$nextTick()
        const t = norm(document.body.textContent)
        expect(t).toContain('Delete Series')
        expect(t).toContain('Brent Crude Oil')
        expect(t).toContain('This action cannot be undone.')
        expect(sent).toHaveLength(0)
    })

    test('Cancel closes without deleting', async () => {
        const w = openIndex()
        w.findAll('div.opacity-0')[1].findAll('button')[1].element.click(); await w.vm.$nextTick()
        bodyBtn('Cancel').click(); await w.vm.$nextTick()
        expect(document.body.textContent).not.toContain('cannot be undone')
        expect(sent).toHaveLength(0)
    })

    test('Delete Series sends DELETE for that series and closes on success', async () => {
        const w = openIndex()
        w.findAll('div.opacity-0')[2].findAll('button')[1].element.click(); await w.vm.$nextTick()
        bodyBtn('Delete Series').click()
        expect(sent).toHaveLength(1)
        expect(sent[0].method).toBe('delete')
        expect(sent[0].url).toBe('/companies/5/statistica/3')
        sent[0].options.onSuccess(); await w.vm.$nextTick()
        expect(document.body.textContent).not.toContain('cannot be undone')
    })
})

// ══════════════════════════════════════════════════════════════════
const cmpAll = () => [
    { id: 1, name: 'USD / EGP', unit: 'EGP', color: '#3b82f6' },
    { id: 2, name: 'EUR / EGP', unit: 'EGP', color: '#10b981' },
    { id: 3, name: 'Brent', unit: 'USD/bbl', color: '#f59e0b' },
]
const cmpData = () => [
    { id: 1, entries: { '2026-01-01': 10, '2026-01-02': 12, '2026-01-03': 15 } },
    { id: 2, entries: { '2026-01-01': 20, '2026-01-02': 18, '2026-01-03': 10 } },
    { id: 3, entries: { '2026-01-01': 80, '2026-01-03': 100 } },
]
const openCompare = (selected = [1, 2], all = cmpAll(), data = cmpData()) =>
    open(Compare, { company, allSeries: all, seriesData: data, selected })
const sel = (w, name) => w.findAll('button').find((b) => b.text().startsWith(name))

describe('Statistica compare — choosing series', () => {
    test('one button per series; chosen ones are highlighted', () => {
        const w = openCompare()
        expect(sel(w, 'USD / EGP').classes()).toContain('scale-105')
        expect(sel(w, 'EUR / EGP').classes()).toContain('scale-105')
        expect(sel(w, 'Brent').classes()).not.toContain('scale-105')
        expect(norm(sel(w, 'Brent').text())).toBe('Brent USD/bbl')
    })

    test('nothing chosen → hint, no chart, no table', () => {
        const w = openCompare([])
        expect(w.text()).toContain('Select 2 or more series to compare them on the chart.')
        expect(w.text()).not.toContain('Overlay Chart')
        expect(w.text()).not.toContain('Summary Statistics')
    })

    test('one chosen → chart but no stats table', () => {
        const w = openCompare([1])
        expect(w.text()).toContain('Overlay Chart')
        expect(w.text()).not.toContain('Summary Statistics')
    })

    test('clicking an unchosen series reloads with it added', async () => {
        const w = openCompare()
        await sel(w, 'Brent').trigger('click')
        expect(sent[0].method).toBe('get')
        expect(sent[0].url).toBe('/companies/5/statistica/compare')
        expect(sent[0].data).toEqual({ series: '1,2,3' })
        expect(sent[0].options).toEqual({ preserveState: true, replace: true })
    })

    test('clicking a chosen series reloads without it', async () => {
        const w = openCompare()
        await sel(w, 'USD / EGP').trigger('click')
        expect(sent[0].data).toEqual({ series: '2' })
        await sel(w, 'EUR / EGP').trigger('click')
        expect(sent[1].data).toEqual({ series: '' })
    })

    test('different units → dual-axis warning; same units → none', () => {
        expect(openCompare([1, 3]).text()).toContain('Series have different units')
        expect(openCompare([1, 2]).text()).not.toContain('Series have different units')
    })

    test('no series at all → empty message with a link back', () => {
        const w = openCompare([], [], [])
        expect(w.text()).toContain('No series available.')
        expect(w.findAll('a').map((a) => a.attributes('href'))).toContain('/companies/5/statistica')
    })
})

describe('Statistica compare — chart and table', () => {
    test('one line and one area per chosen series, with legend', () => {
        const w = openCompare()
        expect(w.findAll('svg path[stroke-width="1.5"]')).toHaveLength(2)
        expect(w.findAll('svg path[fill^="url(#cg-"]')).toHaveLength(2)
        const legend = norm(w.find('.border-t.border-gray-800').text())
        expect(legend).toContain('USD / EGP(EGP)')
        expect(legend).toContain('EUR / EGP(EGP)')
    })

    test('the line uses the series colour', () => {
        const w = openCompare()
        expect(w.findAll('svg path[stroke-width="1.5"]').map((p) => p.attributes('stroke'))).toEqual(['#3b82f6', '#10b981'])
    })

    test('a series that rises ends higher than it started; one that falls ends lower', () => {
        const w = openCompare()
        const ys = (p) => p.attributes('d').slice(1).split(' L').map((s) => Number(s.split(',')[1]))
        const [up, down] = w.findAll('svg path[stroke-width="1.5"]').map(ys)
        expect(up[2]).toBeLessThan(up[0])
        expect(down[2]).toBeGreaterThan(down[0])
    })

    test('stats table: latest, min, max, avg, change, points', () => {
        const w = openCompare()
        const rows = w.findAll('tbody tr').map((r) => r.findAll('td').map((c) => norm(c.text())))
        expect(rows[0]).toEqual(['USD / EGPEGP', '15.00', '10.00', '15.00', '12.3333', '+50.00%', '3', 'View →'])
        expect(rows[1]).toEqual(['EUR / EGPEGP', '10.00', '10.00', '20.00', '16.00', '-50.00%', '3', 'View →'])
    })

    test('change % is green when up, red when down; each row links to the series', () => {
        const w = openCompare()
        const tds = w.findAll('tbody tr').map((r) => r.findAll('td')[5])
        expect(tds[0].classes()).toContain('text-green-400')
        expect(tds[1].classes()).toContain('text-red-400')
        expect(w.findAll('tbody a').map((a) => a.attributes('href'))).toEqual(['/companies/5/statistica/1', '/companies/5/statistica/2'])
    })

    test('a series starting at 0 has no change % (shows —)', () => {
        const data = cmpData(); data[0].entries = { '2026-01-01': 0, '2026-01-02': 5 }
        const w = openCompare([1, 2], cmpAll(), data)
        expect(norm(w.findAll('tbody tr')[0].findAll('td')[5].text())).toBe('—')
    })

    test('range buttons: All is active at first; a short range hides old data', async () => {
        vi.useFakeTimers({ toFake: ['Date'] })
        vi.setSystemTime(new Date('2026-06-01T00:00:00Z'))
        const w = openCompare()
        const r = (l) => w.findAll('button').find((b) => b.text() === l)
        expect(r('All').classes()).toContain('bg-blue-600')
        expect(w.findAll('svg path[stroke-width="1.5"]')).toHaveLength(2)
        await r('1M').trigger('click')
        expect(r('1M').classes()).toContain('bg-blue-600')
        expect(r('All').classes()).not.toContain('bg-blue-600')
        expect(w.findAll('svg path[stroke-width="1.5"]')).toHaveLength(0)
        await r('1Y').trigger('click')
        expect(w.findAll('svg path[stroke-width="1.5"]')).toHaveLength(2)
    })
})

describe('Statistica compare — range lengths', () => {
    test('1M and 3M cut at different ages', async () => {
        vi.useFakeTimers({ toFake: ['Date'] })
        vi.setSystemTime(new Date('2026-03-01T00:00:00Z'))
        const w = openCompare()
        const r = (l) => w.findAll('button').find((b) => b.text() === l)
        await r('1M').trigger('click')
        expect(w.findAll('svg path[stroke-width="1.5"]')).toHaveLength(0)
        await r('3M').trigger('click')
        expect(w.findAll('svg path[stroke-width="1.5"]')).toHaveLength(2)
        await r('6M').trigger('click')
        expect(w.findAll('svg path[stroke-width="1.5"]')).toHaveLength(2)
    })
})

describe('Statistica compare — tooltip', () => {
    const hover = async (w, x) => {
        const svg = w.find('svg[viewBox]')
        svg.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 800, height: 240, right: 800, bottom: 240 })
        await svg.trigger('mousemove', { clientX: x, clientY: 50 })
    }

    test('hovering shows the nearest date with every series value', async () => {
        const w = openCompare()
        await hover(w, 430)
        const t = norm(document.body.textContent)
        expect(t).toContain('02 Jan 2026')
        expect(t).toContain('12.00 EGP')
        expect(t).toContain('18.00 EGP')
    })

    test('near the left edge picks the first date, near the right edge the last', async () => {
        const w = openCompare()
        await hover(w, 70)
        expect(document.body.textContent).toContain('01 Jan 2026')
        await hover(w, 790)
        expect(document.body.textContent).toContain('03 Jan 2026')
    })

    test('a series with no value on that date is left out', async () => {
        const w = openCompare([1, 3])
        await hover(w, 430)
        const t = norm(document.body.textContent)
        expect(t).toContain('02 Jan 2026')
        expect(t).toContain('12.00 EGP')
        expect(t).not.toContain('Brent 8')
        expect(document.body.querySelectorAll('.fixed .justify-between')).toHaveLength(1)
    })

    test('leaving the chart hides the tooltip', async () => {
        const w = openCompare()
        await hover(w, 430)
        expect(document.body.textContent).toContain('02 Jan 2026')
        await w.find('svg[viewBox]').trigger('mouseleave')
        expect(document.body.textContent).not.toContain('02 Jan 2026')
    })
})
