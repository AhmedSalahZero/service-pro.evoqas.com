// ══════════════════════════════════════════════════════════════════
//  manpowerProjectionPage.test.js
//
//  Manpower Projection (Pages/FinancialPlan/ManpowerProjection.vue):
//   - one row per title, saved values merged in, default tax / insurance rates
//   - department tabs; gross pay per month = net ÷ (1 − tax − insurance)
//   - 12-month headcount grid: typing, copy-to-right, row / column / grand totals
//   - Save and Calculate: addresses, payload, messages, busy text
//   - results: total view, by-department view, show / hide
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/ManpowerProjection.vue'
import { route } from './_pageHelpers.js'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const base = () => ({
    company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', study_currency: 'EGP', has_manpower: false },
    departmentData: [
        { id: 100, name: 'Sales', titles: [{ title_id: 1, dept_id: 100, title_name: 'Rep' }, { title_id: 2, dept_id: 100, title_name: 'Lead' }] },
        { id: 200, name: 'Ops', titles: [{ title_id: 3, dept_id: 200, title_name: 'Driver' }] },
    ],
    savedRows: [], savedResults: [], monthLabels: MONTHS, defaultTaxRate: 20, defaultSocInsRate: 10, planNav: {},
})
let wrappers = []
function open(over = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), ...over }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const btn = (w, t) => w.findAll('button').find((b) => b.text().trim() === t)
const salaryInputs = (w) => w.findAll('input[placeholder="0"]')
let fetchMock
beforeEach(() => {
    fetchMock = vi.fn(async () => ({ json: async () => ({ success: true, results: [] }) }))
    globalThis.fetch = fetchMock
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })
const body = (i = 0) => JSON.parse(fetchMock.mock.calls[i][1].body)

describe('Manpower — rows and tabs', () => {
    test('one row per title; first department is open; All shows everything', async () => {
        const w = open()
        expect(w.text()).toContain('Positions: 3')
        expect(w.text()).toContain('Not Started')
        expect(salaryInputs(w)).toHaveLength(2)                  // Sales only
        const tabs = w.findAll('button').filter((b) => /^(Sales|Ops|All)/.test(b.text().trim()))
        await tabs.find((b) => b.text().startsWith('Ops')).trigger('click')
        expect(salaryInputs(w)).toHaveLength(1)
        await tabs.find((b) => b.text().startsWith('All')).trigger('click')
        expect(salaryInputs(w)).toHaveLength(3)
    })

    test('new rows start at the company default tax and insurance rates', () => {
        const w = open()
        const pcts = w.findAll('input[max="100"][step="0.01"]').map((i) => i.element.value)
        expect(pcts.slice(0, 2)).toEqual(['20', '10'])
        expect(w.text()).toContain('Salary Tax (20%)')
        expect(w.text()).toContain('Social Insurance (10%)')
    })

    test('saved values replace the defaults; status says Saved', () => {
        const w = open({ plan: { ...base().plan, has_manpower: true }, savedRows: [{ manpower_title_id: 1, net_salary: 5000, salary_taxes_pct: 15, social_insurance_pct: 5, annual_increase_pct: 3, monthly_count: [2, ...Array(11).fill(2)] }] })
        expect(w.text()).toContain('Saved')
        expect(salaryInputs(w)[0].element.value).toBe('5000')
        expect(w.findAll('input[max="100"][step="0.01"]')[0].element.value).toBe('15')
    })

    test('gross per month = net ÷ (1 − tax − insurance)', async () => {
        const w = open()
        await salaryInputs(w)[0].setValue('7000')               // 7000 / 0.7 = 10000
        expect(w.find('tbody tr').text()).toContain('10,000')
        await w.findAll('input[max="100"][step="0.01"]')[0].setValue('0')   // tax 0 → 7000/0.9
        expect(w.find('tbody tr').text()).toContain('7,778')
    })

    test('no titles configured → warnings', () => {
        const w = open({ departmentData: [] })
        expect(w.text()).toContain('No Department Titles Configured')
        expect(w.text()).toContain('No Department Manpower Titles Found')
        expect(btn(w, 'Calculate').attributes('disabled')).toBeDefined()
    })
})

describe('Manpower — headcount grid', () => {
    const grid = (w) => w.findAll('input[type=number]').filter((i) => i.attributes('min') === '0' && i.attributes('step') === '1' && i.attributes('placeholder') !== '0')
    const row = (w, title) => w.findAll('tr').filter((r) => r.text().includes(title) && r.findAll('input').length >= 12).at(0)

    test('twelve month boxes per position, totals follow typing', async () => {
        const w = open()
        const r = row(w, 'Rep')
        expect(r.findAll('input')).toHaveLength(12)
        await r.findAll('input')[0].setValue('2')
        await r.findAll('input')[11].setValue('5')
        expect(r.text()).toContain('5')                         // Year Total = December
        const total = w.findAll('tr').find((x) => x.text().includes('Total Headcount'))
        expect(total.text()).toContain('2'); expect(total.text()).toContain('5')
    })

    test('Copy to all months → fills every later month from that one', async () => {
        const w = open()
        const r = row(w, 'Rep')
        await r.findAll('input')[3].setValue('4')
        await r.findAll('button[title="Copy to all months →"]')[3].trigger('click')
        const vals = r.findAll('input').map((i) => i.element.value)
        expect(vals.slice(0, 3)).toEqual(['0', '0', '0'])
        expect(vals.slice(3)).toEqual(Array(9).fill('4'))
        expect(r.findAll('button[title="Copy to all months →"]')).toHaveLength(11)   // none on December
    })

    test('grand total = December headcount of all positions; average cost uses year-end ÷ 12', async () => {
        const w = open()
        await row(w, 'Rep').findAll('input')[11].setValue('3')
        await row(w, 'Lead').findAll('input')[11].setValue('1')
        await row(w, 'Driver').findAll('input')[11].setValue('2')
        const total = w.findAll('tr').find((x) => x.text().includes('Total Headcount')).text()
        expect(total.endsWith('6')).toBe(true)
        // Rep: net 6000 → gross 6000/0.7; avg count 3/12
        await salaryInputs(w)[0].setValue('7000')
        expect(w.text()).toContain('2,500')                      // 10000 × 3/12
    })
})

describe('Manpower — Save and Calculate', () => {
    test('Save posts every position (even other tabs) without the internal id', async () => {
        const w = open()
        await salaryInputs(w)[0].setValue('4000')
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls[0][0]).toBe('/companies/7/plans/9/manpower')
        const rows = body().rows
        expect(rows).toHaveLength(3)
        expect(rows[0]).toMatchObject({ manpower_title_id: 1, manpower_dept_id: 100, title_name: 'Rep', department_name: 'Sales', net_salary: 4000, salary_taxes_pct: 20, social_insurance_pct: 10 })
        expect(rows[0]._id).toBeUndefined()
        expect(rows[0].monthly_count).toHaveLength(12)
        expect(w.text()).toContain('Saved successfully')
    })

    test('messages for a refused and a failed save; busy text', async () => {
        const w = open()
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Bad salary' }) })
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Bad salary')
        fetchMock.mockRejectedValueOnce(new Error('offline'))
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Save failed: offline')
        let done; fetchMock.mockReturnValueOnce(new Promise((r) => { done = r }))
        await btn(w, 'Save').trigger('click')
        expect(w.text()).toContain('Saving…')
        expect(btn(w, 'Calculate').attributes('disabled')).toBeDefined()
        done({ json: async () => ({ success: true }) }); await flushPromises()
    })

    test('Calculate saves, then calculates, then shows the results', async () => {
        const w = open()
        const res = [{ month_index: 0, month: 'Jan', net_salary_cost: 7000, salary_taxes_expense: 2000, salary_taxes_payable: 500, social_ins_expense: 1000, social_ins_payable: 300, gross_salary_cost: 10000, department_breakdown: {} }]
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: true }) })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: true, results: res }) })
        expect(w.text()).not.toContain('Total take-home pay')
        await btn(w, 'Calculate').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls.map((c) => c[0])).toEqual(['/companies/7/plans/9/manpower', '/companies/7/plans/9/manpower/calculate'])
        expect(w.text()).toContain('Calculated successfully')
        expect(w.text()).toContain('Total take-home pay')
        expect(w.text()).toContain('10,000')
    })

    test('a failed calculation shows the message and no results', async () => {
        const w = open()
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: true }) })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'No headcount' }) })
        await btn(w, 'Calculate').trigger('click'); await flushPromises()
        expect(w.text()).toContain('No headcount')
        expect(w.text()).not.toContain('Total take-home pay')
    })

    test('if the save step fails the calculation is not attempted', async () => {
        const w = open()
        fetchMock.mockRejectedValueOnce(new Error('down'))
        await btn(w, 'Calculate').trigger('click'); await flushPromises()
        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(w.text()).toContain('Save failed before calculate: down')
    })
})

describe('Manpower — results', () => {
    const results = () => [0, 1].map((i) => ({
        month_index: i, month: MONTHS[i], net_salary_cost: 1000 * (i + 1), salary_taxes_expense: 100, salary_taxes_payable: 50, social_ins_expense: 40, social_ins_payable: 20, gross_salary_cost: 1200 * (i + 1),
        department_breakdown: { Sales: { net: 600 * (i + 1), taxes: 60, soc_ins: 20, gross: 700 * (i + 1) }, Ops: { net: 400 * (i + 1), taxes: 40, soc_ins: 20, gross: 500 * (i + 1) } },
    }))

    test('saved results are shown open, with annual sums per line', () => {
        const w = open({ savedResults: results() })
        const t = w.text()
        expect(t).toContain('Total take-home pay')
        const net = w.findAll('tr').find((r) => r.text().includes('Total take-home pay')).text()
        expect(net).toContain('1,000'); expect(net).toContain('2,000'); expect(net).toContain('3,000')
        const gross = w.findAll('tr').find((r) => r.text().includes('Total Gross Cost')).text()
        expect(gross).toContain('3,600')
    })

    test('Hide / Show collapses the results', async () => {
        const w = open({ savedResults: results() })
        await btn(w, 'Hide').trigger('click')
        expect(w.text()).not.toContain('Total take-home pay')
        await btn(w, 'Show').trigger('click')
        expect(w.text()).toContain('Total take-home pay')
    })

    test('By Department lists each department with net, taxes + insurance and gross', async () => {
        const w = open({ savedResults: results() })
        await btn(w, 'By Department').trigger('click')
        const t = w.text()
        expect(t).toContain('Sales'); expect(t).toContain('Ops')
        const salesNet = w.findAll('tr').find((r) => r.text().startsWith('Net Salary') && r.text().includes('1,800'))
        expect(salesNet).toBeTruthy()                         // 600 + 1200
        const gross = w.findAll('tr').filter((r) => r.text().startsWith('Gross Cost')).map((r) => r.text())
        expect(gross.some((x) => x.includes('2,100'))).toBe(true)   // 700 + 1400
        expect(gross.some((x) => x.includes('1,500'))).toBe(true)   // 500 + 1000
        const tax = w.findAll('tr').find((r) => r.text().includes('Taxes') && r.text().includes('160'))
        expect(tax).toBeTruthy()                              // (60+20)*2
        await btn(w, 'Total').trigger('click')
        expect(w.text()).toContain('Total take-home pay')
    })
})
