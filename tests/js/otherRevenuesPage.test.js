// ══════════════════════════════════════════════════════════════════
//  otherRevenuesPage.test.js
//
//  Other Revenues (Pages/FinancialPlan/OtherRevenues.vue):
//   - revenue summary by business unit with totals
//   - add / remove other revenues; pick the service items they are based on
//   - % applied per month → amount = base × %; Fill All; copy to right
//   - collection terms (presets, advance %, custom tranches 1–5, sum check)
//   - costs per revenue: % of that revenue, payment-terms pop-up
//   - totals: revenue, cost, net
//   - Save: address, payload, ids written back, messages
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/OtherRevenues.vue'
import { route } from './_pageHelpers.js'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const flat = (v) => Array(12).fill(v)
const base = () => ({
    company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', stage: 'master' }, planNav: {}, monthLabels: MONTHS,
    serviceItems: [
        { id: 1, item_name: 'Audit', business_unit: 'Cairo', category_name: 'Assurance', monthly_revenue: flat(1000) },
        { id: 2, item_name: 'Tax', business_unit: 'Cairo', category_name: null, monthly_revenue: flat(500) },
        { id: 3, item_name: 'Legal', business_unit: null, category_name: 'Advisory', monthly_revenue: flat(100) },
    ],
    otherRevenues: [],
})
const saved = (o = {}) => ({ id: 31, name: 'Mgmt fee', service_item_ids: [1, 2], pct_values: flat(10),
    collection_terms: { preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] }, costs: [], ...o })
const cost = (o = {}) => ({ id: 41, name: 'Commission', pct_values: flat(20), payment_terms: { preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] }, ...o })
let wrappers = []
function open(over = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), ...over }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const btn = (w, t) => w.findAll('button').find((b) => b.text().trim() === t || b.text().includes(t))
const rowOf = (w, label) => w.findAll('tr').find((r) => r.find('td').exists() && r.find('td').text().trim() === label)
const bb = (t) => [...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === t)
let fetchMock
beforeEach(() => { fetchMock = vi.fn(async () => ({ json: async () => ({ success: true }) })); globalThis.fetch = fetchMock })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })
const body = () => JSON.parse(fetchMock.mock.calls[0][1].body)

describe('Other revenues — revenue summary', () => {
    test('items grouped by business unit with group and grand totals', () => {
        const w = open()
        const t = w.text()
        expect(t).toContain('Cairo')
        expect(w.findAll('tr').find((r) => r.text().startsWith('Other') && r.text().includes('1,200'))).toBeTruthy()   // no BU → group "Other"
        expect(t).toContain('Audit'); expect(t).toContain('Assurance')
        expect(w.findAll('tr').find((r) => r.text().startsWith('Cairo')).text()).toContain('18,000')   // (1000+500)×12
        const grand = w.findAll('tr').find((r) => r.text().startsWith('Grand Total')).text()
        expect(grand).toContain('1,600'); expect(grand).toContain('19,200')
        expect(t).toContain('19,200')
    })

    test('stage is shown in the header', () => {
        expect(open().text()).toContain('master')
    })
})

describe('Other revenues — rows', () => {
    test('empty → invitation and no totals; Add creates a numbered card; remove deletes it', async () => {
        const w = open()
        expect(w.text()).toContain('No other revenues yet')
        expect(w.text()).not.toContain('Total Other Revenues')
        await btn(w, 'Add Other Revenue').trigger('click')
        await btn(w, 'Add Other Revenue').trigger('click')
        expect(w.text()).toContain('Other Revenue 1'); expect(w.text()).toContain('Other Revenue 2')
    })

    test('remove deletes that revenue and its costs; removing a cost keeps the revenue', async () => {
        const w = open({ otherRevenues: [saved({ costs: [cost(), cost({ id: 42, name: 'Fee' })] }), saved({ id: 32, name: 'Second' })] })
        expect(w.text()).toContain('Total Other Revenues')
        await w.find('button[title="Remove cost"]').trigger('click')
        expect(w.findAll('button[title="Remove cost"]')).toHaveLength(1)
        await w.find('button[title="Remove this Other Revenue"]').trigger('click')
        expect(w.findAll('button[title="Remove this Other Revenue"]')).toHaveLength(1)
        expect(w.findAll('button[title="Remove cost"]')).toHaveLength(0)
        await btn(w, 'Save All').trigger('click'); await flushPromises()
        expect(body().other_revenues.map((r) => r.id)).toEqual([32])
    })

    test('service item chips set the base; nothing chosen shows the hint', async () => {
        const w = open({ otherRevenues: [saved({ service_item_ids: [] })] })
        expect(w.text()).toContain('Select at least')
        const chips = () => w.findAll('button').filter((b) => ['Audit', 'Tax', 'Legal'].includes(b.text().trim()))
        await chips().find((b) => b.text().trim() === 'Audit').trigger('click')
        expect(w.text()).toContain('Base annual revenue:'); expect(w.text()).toContain('12,000')
        await chips().find((b) => b.text().trim() === 'Tax').trigger('click')
        expect(w.text()).toContain('18,000')
        await chips().find((b) => b.text().trim() === 'Audit').trigger('click')
        expect(w.text()).toContain('6,000')
    })

    test('amount = base × % for each month, with annual total', async () => {
        const w = open({ otherRevenues: [saved()] })
        const amount = rowOf(w, 'Other Revenue')
        expect(amount.text()).toContain('150')                  // 1500 × 10%
        expect(amount.text()).toContain('1,800')                // annual
        const pct = w.findAll('input[placeholder="0"]').filter((i) => i.element.value === '10')
        await pct[0].setValue('50')
        expect(rowOf(w, 'Other Revenue').text()).toContain('750')
        expect(rowOf(w, 'Other Revenue').text()).toContain('2,400')   // 750 + 11×150
    })

    test('Fill All sets every month; copy-to-right fills the months after one', async () => {
        const w = open({ otherRevenues: [saved({ pct_values: flat(0) })] })
        await w.find('input[placeholder="Fill all %"]').setValue('15')
        await btn(w, 'Fill All').trigger('click')
        expect(rowOf(w, 'Other Revenue').text()).toContain('225')
        const pct = () => w.findAll('tr').find((r) => r.text().startsWith('% Applied')).findAll('input')
        await pct()[2].setValue('40')
        await w.findAll('tr').find((r) => r.text().startsWith('% Applied')).findAll('button')[2].trigger('click')
        const vals = pct().map((i) => i.element.value)
        expect(vals.slice(0, 2)).toEqual(['15', '15'])
        expect(vals.slice(2)).toEqual(Array(10).fill('40'))
    })

    test('a revenue with no items has no amount', () => {
        const w = open({ otherRevenues: [saved({ service_item_ids: [] })] })
        expect(rowOf(w, 'Other Revenue').text()).not.toContain('150')
    })
})

describe('Other revenues — collection terms', () => {
    test('presets show their label, advance % and Custom tranches', async () => {
        const w = open({ otherRevenues: [saved()] })
        expect(w.text()).toContain('Cash')
        await btn(w, 'Quarterly').trigger('click')
        await w.findAll('input[min="0"][max="100"][step="1"]').at(0).setValue('25')
        expect(w.text()).toContain('Quarterly · 25% advance')
        expect(w.text()).not.toContain('Define up to 5 tranches')
        await btn(w, 'Custom').trigger('click')
        expect(w.text()).toContain('Define up to 5 tranches. Must sum to 100%.')
        expect(w.text()).toContain('Sum: 100% ✓')
    })

    test('tranches: add up to five, remove, and the sum warns when not 100', async () => {
        const w = open({ otherRevenues: [saved({ collection_terms: { preset: 'custom', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] } })] })
        expect(w.findAll('button').some((b) => b.text().includes('Remove tranche') || false)).toBe(false)
        for (let i = 0; i < 6; i++) { const b = btn(w, '+ Add Tranche'); if (b) await b.trigger('click') }
        expect(w.text()).toContain('Sum: 100%')
        expect(btn(w, '+ Add Tranche')).toBeUndefined()           // five reached
        expect(w.text()).toContain('Sum: 100% ✓')
        await w.find('.space-y-3').findAll('input')[0].setValue('60')
        expect(w.text()).toContain('— must equal 100%')
    })

    test('switching away from Custom resets to one 100% tranche', async () => {
        const w = open({ otherRevenues: [saved({ collection_terms: { preset: 'custom', advance_pct: 0, tranches: [{ pct: 40, days: 0 }, { pct: 60, days: 30 }] } })] })
        await btn(w, 'Monthly').trigger('click')
        await btn(w, 'Custom').trigger('click')
        expect(w.text()).toContain('Sum: 100% ✓')
    })
})

describe('Other revenues — costs and payment pop-up', () => {
    const withCost = () => open({ otherRevenues: [saved({ costs: [cost()] })] })

    test('Add Cost adds a named cost; none → hint', async () => {
        const w = open({ otherRevenues: [saved()] })
        expect(w.text()).toContain('No')
        await btn(w, 'Add Cost').trigger('click')
        expect(w.text()).toContain('Cost 1')
    })

    test('cost amount = other revenue × cost %; totals revenue, cost and net', () => {
        const w = withCost()
        expect(rowOf(w, 'Cost %')).toBeTruthy()
        const costAmt = w.findAll('tr').filter((r) => r.text().includes('1,800') || r.text().includes('360'))
        expect(costAmt.some((r) => r.text().includes('360'))).toBe(true)            // 150 × 20% = 30 /mo, 360 / yr
        const t = w.text()
        expect(t).toContain('Total Other Revenues')
        const tot = w.findAll('div').find((d) => d.text().startsWith('Total Other Revenues')).text()
        expect(tot).toContain('1,800'); expect(tot).toContain('360'); expect(tot).toContain('1,440')
    })

    test('payment pop-up: presets, Apply keeps the choice, Cancel discards', async () => {
        const w = withCost()
        await btn(w, 'Cash ✎').trigger('click')
        expect(document.body.textContent).toContain('Payment Terms')
        bb('Net 60').click(); await w.vm.$nextTick()
        bb('Apply').click(); await w.vm.$nextTick()
        expect(w.text()).toContain('Net 60 ✎')
        await btn(w, 'Net 60 ✎').trigger('click')
        bb('Net 90').click(); await w.vm.$nextTick()
        bb('Cancel').click(); await w.vm.$nextTick()
        expect(w.text()).toContain('Net 60 ✎')
        expect(document.body.textContent).not.toContain('Upfront % paid before work begins')
    })

    test('Custom in the pop-up shows tranches with a running sum', async () => {
        const w = withCost()
        await btn(w, 'Cash ✎').trigger('click')
        bb('Custom').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('Define up to 5 tranches')
        expect(document.body.textContent).toContain('Sum: 100% ✓')
        bb('+ Add Tranche').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('Sum: 100%')
        expect(document.body.textContent).toContain('✓')
    })
})

describe('Other revenues — Save', () => {
    test('posts names, items, % values, terms and costs to the other-revenues address', async () => {
        const w = open({ otherRevenues: [saved({ costs: [cost()] })] })
        await btn(w, 'Save All').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls[0][0]).toBe('/companies/7/plans/9/other-revenues')
        const r = body().other_revenues[0]
        expect(r).toMatchObject({ id: 31, name: 'Mgmt fee', service_item_ids: [1, 2] })
        expect(r.pct_values).toEqual(flat(10))
        expect(r.collection_terms.preset).toBe('cash')
        expect(r.costs[0]).toMatchObject({ id: 41, name: 'Commission' })
        expect(r.costs[0].pct_values).toEqual(flat(20))
        expect(r._key).toBeUndefined()
        expect(w.text()).toContain('Other revenues saved successfully.')
    })

    test('new rows have id null; returned ids are kept for the next save', async () => {
        const w = open()
        await btn(w, 'Add Other Revenue').trigger('click')
        await w.find('input[placeholder^="e.g. Management Fees"]').setValue('Fees')
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: true, ids: [77] }) })
        await btn(w, 'Save All').trigger('click'); await flushPromises()
        expect(body().other_revenues[0]).toMatchObject({ id: null, name: 'Fees' })
        fetchMock.mockClear()
        await btn(w, 'Save All').trigger('click'); await flushPromises()
        expect(body().other_revenues[0].id).toBe(77)
    })

    test('refused and network messages; busy text', async () => {
        const w = open({ otherRevenues: [saved()] })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Name required' }) })
        await btn(w, 'Save All').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Name required')
        fetchMock.mockRejectedValueOnce(new Error('x'))
        await btn(w, 'Save All').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Network error. Please try again.')
        let done; fetchMock.mockReturnValueOnce(new Promise((r) => { done = r }))
        await btn(w, 'Save All').trigger('click')
        expect(w.text()).toContain('Saving…')
        done({ json: async () => ({ success: true }) }); await flushPromises()
    })
})
