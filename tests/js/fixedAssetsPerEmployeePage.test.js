// ══════════════════════════════════════════════════════════════════
//  fixedAssetsPerEmployeePage.test.js
//
//  Fixed Assets — Per Employee (Pages/FinancialPlan/FixedAssetsPerEmployee.vue):
//   - rows: add / remove, department → titles, asset pick fills the name
//   - total cost = unit cost × headcount, footer totals
//   - Save / Calculate / Save & Next: addresses, payload, flash text, busy text
//   - calculation table: labels, monthly depreciation, totals, locked months
//   - warnings: no asset settings, Modified plan banner
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/FixedAssetsPerEmployee.vue'
import { route, router, sent } from './_pageHelpers.js'

const base = () => ({
    company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', plan_year: 2026 }, planNav: {},
    assetSettings: [{ id: 1, asset_name: 'Laptop' }, { id: 2, asset_name: 'Phone' }],
    departments: [{ id: 100, name: 'Sales' }, { id: 200, name: 'Ops' }],
    allTitles: [{ id: 11, manpower_department_id: 100, title_name: 'Rep' }, { id: 12, manpower_department_id: 100, title_name: 'Lead' }, { id: 21, manpower_department_id: 200, title_name: 'Driver' }],
    savedRows: [], calcRows: [],
})
let wrappers = []
function open(over = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), ...over }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const btn = (w, t) => w.findAll('button').find((b) => b.text().includes(t))
const saved = (o = {}) => ({ id: 5, fixed_asset_setting_id: 1, asset_name: 'Laptop', manpower_department_id: 100, manpower_title_id: 11, headcount: 3, unit_cost: 1000, total_cost: 3000, depreciation_years: 3, start_date: '2026-02', ...o })
let fetchMock
beforeEach(() => {
    sent.length = 0
    fetchMock = vi.fn(async () => ({ json: async () => ({ success: true, summary: { rows_calculated: 2 } }) }))
    globalThis.fetch = fetchMock
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

describe('Per-employee assets — rows', () => {
    test('empty plan shows the invitation and no totals bar', () => {
        const w = open()
        expect(w.text()).toContain('No per-employee assets yet')
        expect(w.text()).not.toContain('Rows:')
    })

    test('Add Row adds a row with headcount 1 and this plan year as start; trash removes it', async () => {
        const w = open()
        await btn(w, 'Add Row').trigger('click')
        await btn(w, 'Add Row').trigger('click')
        expect(w.findAll('tbody tr').length).toBe(2)
        expect(w.find('input[type=month]').element.value).toBe('2026-01')
        expect(w.find('input[placeholder="0.00"]').element.value).toBe('0')
        await w.findAll('button.fv-action-btn-danger')[0].trigger('click')
        expect(w.findAll('tbody tr').length).toBe(1)
    })

    test('saved rows load into the table', () => {
        const w = open({ savedRows: [saved(), saved({ id: 6, headcount: 2, total_cost: 2000 })] })
        expect(w.findAll('tbody tr').length).toBe(2)
        expect(w.text()).toContain('Rows: 2')
        expect(w.find('input[placeholder="0.00"]').element.value).toBe('1000')
    })

    test('the title list follows the department and changing department clears the title', async () => {
        const w = open({ savedRows: [saved()] })
        const [dept, title] = w.findAll('tbody select')
        expect(title.findAll('option').map((o) => o.text()).join(' ')).toContain('Lead')
        expect(title.findAll('option').map((o) => o.text()).join(' ')).not.toContain('Driver')
        await dept.setValue(200)
        const [, title2] = w.findAll('tbody select')
        expect(title2.element.value).toBe('')
        fetchMock.mockClear()
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).rows[0].manpower_title_id).toBe('')
        expect(title2.findAll('option').map((o) => o.text()).join(' ')).toContain('Driver')
        expect(title2.findAll('option').map((o) => o.text()).join(' ')).not.toContain('Lead')
    })

    test('total cost = unit cost × headcount and the footer sums every row', async () => {
        const w = open({ savedRows: [saved(), saved({ id: 6, unit_cost: 500, headcount: 2, total_cost: 1000 })] })
        expect(w.find('tfoot').text()).toContain('4,000')
        await w.findAll('input[type=number][placeholder="0.00"]')[0].setValue('2000')
        expect(w.find('tfoot').text()).toContain('7,000')           // 2000×3 + 1000
        await w.findAll('tbody input[type=number]').find((i) => i.attributes('step') === '1' && i.attributes('min') === '1').setValue('4')
        expect(w.find('tfoot').text()).toContain('9,000')           // 2000×4 + 1000
        expect(w.text()).toContain('Rows: 2')
    })

    test('a cost of zero shows a dash', () => {
        const w = open({ savedRows: [saved({ unit_cost: 0, total_cost: 0 })] })
        expect(w.find('tbody tr').text()).toContain('—')
    })
})

describe('Per-employee assets — Save, Calculate, Save & Next', () => {
    const post = (i = 0) => ({ url: fetchMock.mock.calls[i][0], opts: fetchMock.mock.calls[i][1], body: JSON.parse(fetchMock.mock.calls[i][1].body) })

    test('Save posts every row without the internal id and says so', async () => {
        const w = open({ savedRows: [saved()] })
        await btn(w, 'Save').trigger('click'); await flushPromises()
        const p = post()
        expect(p.url).toBe('/companies/7/plans/9/fixed-assets/per-employee')
        expect(p.opts.method).toBe('POST')
        expect(p.body.rows).toHaveLength(1)
        expect(p.body.rows[0]).toMatchObject({ id: 5, fixed_asset_setting_id: 1, manpower_department_id: 100, manpower_title_id: 11, headcount: 3, unit_cost: 1000, total_cost: 3000, depreciation_years: 3, start_date: '2026-02' })
        expect(p.body.rows[0]._uid).toBeUndefined()
        expect(w.text()).toContain('Per-employee assets saved.')
    })

    test('a refused save shows the server message; a network failure shows a generic one', async () => {
        const w = open({ savedRows: [saved()] })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Title missing' }) })
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Title missing')
        fetchMock.mockRejectedValueOnce(new Error('x'))
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Save failed.')
    })

    test('while saving the buttons are disabled and say Saving…', async () => {
        const w = open({ savedRows: [saved()] })
        let done; fetchMock.mockReturnValueOnce(new Promise((r) => { done = r }))
        await btn(w, 'Save').trigger('click')
        expect(w.text()).toContain('Saving…')
        expect(btn(w, 'Calculate').attributes('disabled')).toBeDefined()
        done({ json: async () => ({ success: true }) }); await flushPromises()
        expect(w.text()).not.toContain('Saving…')
    })

    test('Calculate saves first, then calculates, reports the row count and reloads the results', async () => {
        const w = open({ savedRows: [saved()] })
        await btn(w, 'Calculate').trigger('click'); await flushPromises()
        expect(fetchMock).toHaveBeenCalledTimes(2)
        expect(post(0).url).toBe('/companies/7/plans/9/fixed-assets/per-employee')
        expect(post(1).url).toBe('/companies/7/plans/9/fixed-assets/per-employee/calculate')
        expect(w.text()).toContain('Calculated: 2 row(s)')
        expect(router.reload).toHaveBeenCalledWith({ only: ['calcRows', 'planNav'] })
    })

    test('Calculate is disabled with no rows', () => {
        expect(btn(open(), 'Calculate').attributes('disabled')).toBeDefined()
    })

    test('a failed calculation shows the server message', async () => {
        const w = open({ savedRows: [saved()] })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: true }) })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'No salary data' }) })
        await btn(w, 'Calculate').trigger('click'); await flushPromises()
        expect(w.text()).toContain('No salary data')
        expect(router.reload).not.toHaveBeenCalled()
    })

    test('Save & Next saves then opens Opening Balances; a refusal stays', async () => {
        const w = open({ savedRows: [saved()] })
        await btn(w, 'Next').trigger('click'); await flushPromises()
        expect(router.visit).toHaveBeenCalledWith('/companies/7/plans/9/opening-balances')
        router.visit.mockClear()
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Nope' }) })
        await btn(w, 'Next').trigger('click'); await flushPromises()
        expect(router.visit).not.toHaveBeenCalled()
        expect(w.text()).toContain('Nope')
    })
})

describe('Per-employee assets — results and warnings', () => {
    const calc = () => [
        { asset_row_id: 5, dep: [100, 100, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], total_depreciation: 200 },
        { asset_row_id: 6, dep: [50, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], total_depreciation: 50 },
    ]

    test('table shows asset — title labels, monthly values, annual and column totals', () => {
        const w = open({ savedRows: [saved()], calcRows: calc() })
        expect(w.text()).toContain('CALCULATED')
        const t = w.text()
        expect(t).toContain('Laptop — Rep')
        expect(t).toContain('Asset Row #6')                // row not in the list
        const total = w.findAll('tr').find((r) => r.text().includes('TOTAL DEPRECIATION')).text()
        expect(total).toContain('150')                      // Jan 100 + 50
        expect(total).toContain('100')                      // Feb
        const first = w.findAll('tr').find((r) => r.text().includes('Laptop — Rep')).text()
        expect(first).toContain('200')
    })

    test('no calculations → no table and no CALCULATED tag', () => {
        const w = open({ savedRows: [saved()] })
        expect(w.text()).not.toContain('12-Month Depreciation')
        expect(w.text()).not.toContain('CALCULATED')
    })

    test('new calculations from the server replace the table', async () => {
        const w = open({ savedRows: [saved()], calcRows: calc() })
        await w.setProps({ calcRows: [calc()[1]] })
        expect(w.text()).not.toContain('Laptop — Rep')
        expect(w.text()).toContain('Asset Row #6')
    })

    test('no asset settings → warning pointing to Company Settings', () => {
        expect(open({ assetSettings: [] }).text()).toContain('No Per-Employee Assets Configured')
        expect(open().text()).not.toContain('No Per-Employee Assets Configured')
    })

    test('Modified plan: the total adds up the open months only', () => {
        // asset 5 has 100 in Jan and 100 in Feb; both are closed, so nothing is left
        const w = open({ savedRows: [saved()], calcRows: calc(), lockedMonths: [0, 1, 2] })
        const total = w.findAll('tr').find((r) => r.text().includes('TOTAL DEPRECIATION'))
        expect(total.text()).not.toMatch(/[1-9]/)
        const all = open({ savedRows: [saved()], calcRows: calc() })
        expect(all.findAll('tr').find((r) => r.text().includes('TOTAL DEPRECIATION')).text()).toContain('250')
    })

    test('Modified plan: banner with month count, closed months have no column', () => {
        const w = open({ savedRows: [saved()], calcRows: calc(), lockedMonths: [0, 1, 2] })
        expect(w.text()).toContain('The first 3 months are closed as actuals')
        const heads = w.findAll('thead th').map((t) => t.text())
        for (const m of ['Jan', 'Feb', 'Mar']) expect(heads, m).not.toContain(m)
        expect(heads).toContain('Apr')
        expect(heads).toContain('Remaining')
        expect(open({ savedRows: [saved()], calcRows: calc() }).findAll('thead th').map((t) => t.text())).toContain('Jan')
    })
})
