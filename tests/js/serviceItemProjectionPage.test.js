// ══════════════════════════════════════════════════════════════════
//  serviceItemProjectionPage.test.js
//
//  Service Item Projection (Pages/FinancialPlan/ServiceItemProjection.vue), by-service plans:
//   - Delivery base: quantity × unit price = revenue; fill all prices; copy-to-right; reset
//   - Contract base: count × value per signing month, execution rates over N months,
//     rate sums, months falling outside the plan year are dropped
//   - VAT / WHT lines; collection terms (Delivery has more presets than Contract)
//   - locked months stay untouched
//   - Save & Back / Save & Next / Finish: payload per mode, where it goes next, messages
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/ServiceItemProjection.vue'
import { route } from './_pageHelpers.js'

const flat = (v) => Array(12).fill(v)
const base = () => ({
    company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', start_date: '2026-01-01' },
    serviceItem: { service_item_id: 10, service_item_name: 'Audit', category_name: 'Assurance' },
    savedData: {}, lockedMonths: [], expenseItems: [], nextServiceItemId: null, planNav: {},
})
let wrappers = []
function open(over = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), ...over }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const btn = (w, t) => w.findAll('button').find((b) => b.text().trim().includes(t))
const rowOf = (w, label, i = 0) => w.findAll('tr').filter((r) => r.find('td').exists() && r.find('td').text().trim().startsWith(label))[i]
const nums = (w, label) => rowOf(w, label).findAll('input').map((x) => Number(x.element.value))
const cellText = (w, label) => rowOf(w, label).findAll('td').map((t) => t.text())
let fetchMock
beforeEach(() => {
    fetchMock = vi.fn(async () => ({ json: async () => ({ success: true }) })); globalThis.fetch = fetchMock
    delete window.location; window.location = { href: '' }
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })
const body = () => JSON.parse(fetchMock.mock.calls[0][1].body)

describe('Service item projection — header', () => {
    test('item, category and month range', () => {
        const t = open().text()
        expect(t).toContain('Audit'); expect(t).toContain('Assurance'); expect(t).toContain("Jan '26 – Dec '26")
        expect(open({ serviceItem: { ...base().serviceItem, category_name: null } }).text()).toContain('No category')
    })

    test('mode switch: delivery by default, contract on click', async () => {
        const w = open()
        expect(w.text()).toContain('Revenue = Qty × Unit Price')
        await btn(w, 'Contract Base').trigger('click')
        expect(w.text()).toContain('contract count and value per signing month')
        await btn(w, 'Delivery Base').trigger('click')
        expect(w.text()).toContain('Revenue = Qty × Unit Price')
    })
})

describe('Service item projection — delivery base', () => {
    test('revenue = quantity × unit price, monthly and annual', async () => {
        const w = open()
        await rowOf(w, 'Quantity').findAll('input')[0].setValue('4')
        await rowOf(w, 'Unit Price').findAll('input')[0].setValue('250')
        await rowOf(w, 'Quantity').findAll('input')[1].setValue('2')
        await rowOf(w, 'Unit Price').findAll('input')[1].setValue('300')
        const rev = cellText(w, 'Revenue')
        expect(rev[1]).toBe('1,000'); expect(rev[2]).toBe('600')
        expect(rev.at(-1)).toBe('1,600')
        expect(w.text()).toContain('1,600')
    })

    test('"Enter to fill all months" sets every month price and recomputes', async () => {
        const w = open({ savedData: { quantity_values: flat(2) } })
        await w.find('input[placeholder="Enter to fill all months"]').setValue('100')
        expect(nums(w, 'Unit Price')).toEqual(flat(100))
        expect(cellText(w, 'Revenue')[1]).toBe('200')
        expect(cellText(w, 'Revenue').at(-1)).toBe('2,400')
    })

    test('copy-to-right on quantity and on price', async () => {
        const w = open({ savedData: { unit_price_values: flat(10) } })
        await rowOf(w, 'Quantity').findAll('input')[4].setValue('3')
        await rowOf(w, 'Quantity').findAll('button')[4].trigger('click')
        expect(nums(w, 'Quantity')).toEqual([0, 0, 0, 0, 3, 3, 3, 3, 3, 3, 3, 3])
        expect(cellText(w, 'Revenue')[5]).toBe('30')
        await rowOf(w, 'Unit Price').findAll('input')[0].setValue('20')
        await rowOf(w, 'Unit Price').findAll('button')[0].trigger('click')
        expect(nums(w, 'Unit Price')).toEqual(flat(20))
        expect(rowOf(w, 'Quantity').findAll('button')).toHaveLength(11)
    })

    test('Reset Grid clears quantities, prices and revenue', async () => {
        const w = open({ savedData: { quantity_values: flat(2), unit_price_values: flat(5), monthly_revenue: flat(10) } })
        await btn(w, 'Reset Grid').trigger('click')
        expect(nums(w, 'Quantity')).toEqual(flat(0)); expect(nums(w, 'Unit Price')).toEqual(flat(0))
        expect(cellText(w, 'Revenue').at(-1)).toBe('0')
    })

    test('VAT and WHT lines follow the rates', async () => {
        const w = open({ savedData: { quantity_values: flat(1), unit_price_values: flat(1000), monthly_revenue: flat(1000), vat_pct: 14, withholding_pct: 5 } })
        expect(cellText(w, 'VAT 14%')[1]).toBe('140'); expect(cellText(w, 'VAT 14%').at(-1)).toBe('1,680')
        expect(cellText(w, 'WHT 5%')[1]).toBe('50')
        const plain = open({ savedData: { monthly_revenue: flat(1000) } })
        expect(plain.text()).not.toContain('VAT 0%')
    })

    test('locked months: disabled, no copy button, fill and reset leave them alone', async () => {
        const saved = { quantity_values: flat(1), unit_price_values: flat(100), monthly_revenue: flat(100) }
        const w = open({ lockedMonths: [0, 1], savedData: saved })
        expect(rowOf(w, 'Quantity').findAll('input')[0].attributes('disabled')).toBeDefined()
        expect(rowOf(w, 'Quantity').findAll('button')).toHaveLength(9)
        await w.find('input[placeholder="Enter to fill all months"]').setValue('7')
        expect(nums(w, 'Unit Price')).toEqual([100, 100, ...Array(10).fill(7)])
        await btn(w, 'Reset Grid').trigger('click')
        expect(nums(w, 'Quantity')).toEqual([1, 1, ...Array(10).fill(0)])
    })
})

describe('Service item projection — contract base', () => {
    const contract = (o = {}) => open({ savedData: { projection_mode: 'contract', contract_execution_duration: 2, contract_counts: [2, ...Array(11).fill(0)], contract_values: [1000, ...Array(11).fill(0)], ...o } })

    test('total contract value = count × value; month totals', () => {
        const w = contract()
        expect(cellText(w, 'Total Contract Value')[1]).toBe('2,000')
        expect(cellText(w, 'Total Contract Value').at(-1)).toBe('2,000')
        expect(cellText(w, 'Contract Count').at(-1)).toBe('2')
    })

    test('execution rates spread a contract over its months and drive revenue', async () => {
        const w = contract()
        expect(w.text()).toContain('Execution rates: 0%')
        expect(w.text()).toContain('— must = 100%')
        const ex = w.findAll('input.grid-cell-input-pct')
        expect(ex).toHaveLength(2)
        await ex[0].setValue('60'); await ex[1].setValue('40')
        expect(w.text()).toContain('Execution rates: 100%')
        expect(w.text()).toContain('✓')
        const rev = cellText(w, 'Contracts Revenue')
        expect(rev[1]).toBe('1,200'); expect(rev[2]).toBe('800'); expect(rev.at(-1)).toBe('2,000')
    })

    test('a contract signed late drops the executions that fall after the plan year', async () => {
        const counts = [...Array(11).fill(0), 1]
        const values = [...Array(11).fill(0), 3000]
        const w = contract({ contract_counts: counts, contract_values: values, contract_execution_duration: 3 })
        expect(w.findAll('input.grid-cell-input-pct')).toHaveLength(1)       // only the first slot is inside the year
        await w.find('input.grid-cell-input-pct').setValue('100')
        expect(cellText(w, 'Contracts Revenue')[12]).toBe('3,000')
        expect(w.text()).toContain('Execution rates: 100%')
    })

    test('rates that run past December count only the months inside the plan year', () => {
        const counts = [...Array(11).fill(0), 1], values = [...Array(11).fill(0), 3000]
        const w = contract({ contract_counts: counts, contract_values: values, contract_execution_duration: 3, contract_execution_rates: { 11: [50, 25, 25] }, monthly_revenue: [...Array(11).fill(0), 1500] })
        expect(w.text()).toContain('Execution rates: 50%')
        expect(w.text()).toContain('— must = 100%')
        expect(cellText(w, 'Contracts Revenue')[12]).toBe('1,500')
        const dec = w.findAll('tr').find((r) => r.text().includes('Exec Month 1'))
        expect(dec.text()).toContain('1,500')
        expect(w.text()).not.toContain('Exec Month 2')
        expect(cellText(w, 'Execution Amount').at(-1)).toBe('1,500')       // not 3,000
    })

    test('changing the duration clears the rates; revenue goes back to zero', async () => {
        const w = contract()
        const ex = w.findAll('input.grid-cell-input-pct')
        await ex[0].setValue('100')
        expect(cellText(w, 'Contracts Revenue')[1]).toBe('2,000')
        await w.find('input[placeholder="e.g. 3"]').setValue('3')
        expect(w.text()).toContain('Execution rates: 0%')
        expect(cellText(w, 'Contracts Revenue')[1]).toBe('—')
    })

    test('copy-to-right on counts recalculates; Reset Grid empties', async () => {
        const w = contract()
        await rowOf(w, 'Contract Count').findAll('button')[0].trigger('click')
        expect(nums(w, 'Contract Count')).toEqual(flat(2))
        await btn(w, 'Reset Grid').trigger('click')
        expect(nums(w, 'Contract Count')).toEqual(flat(0)); expect(nums(w, 'Contract Value')).toEqual(flat(0))
    })

    test('VAT and WHT on contract revenue', () => {
        const w = contract({ vat_pct: 10, withholding_pct: 5, monthly_revenue: [2000, ...Array(11).fill(0)] })
        expect(cellText(w, 'VAT 10%')[1]).toBe('200')
        expect(cellText(w, 'WHT 5%')[1]).toBe('100')
    })
})

describe('Service item projection — collection terms', () => {
    test('delivery offers Cash, Quarterly, Semi-Annual, Annual, Custom; contract offers Cash and Custom', async () => {
        const w = open()
        for (const p of ['Cash', 'Quarterly', 'Semi-Annual', 'Annual', 'Custom']) expect(w.findAll('button').some((b) => b.text().trim() === p)).toBe(true)
        await btn(w, 'Contract Base').trigger('click')
        expect(w.findAll('button').some((b) => b.text().trim() === 'Quarterly')).toBe(false)
        expect(w.findAll('button').some((b) => b.text().trim() === 'Custom')).toBe(true)
    })

    test('moving to Contract resets a Quarterly choice to Cash', async () => {
        const w = open({ savedData: { collection_terms: { preset: 'quarterly', advance_pct: 0 } } })
        expect(w.text()).toContain('Quarterly')
        await btn(w, 'Contract Base').trigger('click')
        await btn(w, 'Save & Back').trigger('click'); await flushPromises()
        expect(body().collection_terms).toMatchObject({ preset: 'cash', advance_pct: 0 })
    })

    test('delivery custom tranches: sum rule and a five-tranche limit', async () => {
        const w = open({ savedData: { collection_terms: { preset: 'custom', tranches: [{ pct: 60, days: 0 }, { pct: 40, days: 30 }] } } })
        expect(w.text()).toContain('Sum: 100% ✓')
        await w.find('.space-y-3').findAll('input')[0].setValue('50')
        expect(w.text()).toContain('— must equal 100%')
        for (let i = 0; i < 5; i++) { const b = btn(w, '+ Add Tranche'); if (b) await b.trigger('click') }
        expect(btn(w, '+ Add Tranche')).toBeUndefined()
    })

    test('contract custom: tranches must add to 100 minus the advance', async () => {
        const w = open({ savedData: { projection_mode: 'contract', collection_terms: { preset: 'custom', advance_pct: 30, tranches: [{ pct: 70, days: 0 }] } } })
        expect(w.text()).toContain('Sum: 70%'); expect(w.text()).toContain('✓')
        const lab = w.findAll('label').find((l) => l.text().startsWith('Advance'))
        await w.findAll('input').find((i) => i.element.parentElement.parentElement === lab.element.parentElement).setValue('40')
        expect(w.text()).not.toContain('Sum: 70% ✓')
        expect(w.text()).toContain('— must equal')
    })
})

describe('Service item projection — Save', () => {
    test('delivery payload has prices, quantities and revenue only', async () => {
        const w = open({ savedData: { quantity_values: flat(2), unit_price_values: flat(5), monthly_revenue: flat(10), vat_pct: 14 } })
        await btn(w, 'Save & Back').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls[0][0]).toBe('/companies/7/plans/9/projection/service-item/10')
        const b = body()
        expect(b).toMatchObject({ projection_mode: 'delivery', vat_pct: 14 })
        expect(b.quantity_values).toEqual(flat(2)); expect(b.unit_price_values).toEqual(flat(5)); expect(b.monthly_revenue).toEqual(flat(10))
        expect(b.contract_counts).toBeUndefined()
    })

    test('contract payload has counts, values, duration and rates by signing month', async () => {
        const w = open({ savedData: { projection_mode: 'contract', contract_execution_duration: 2, contract_counts: [2, ...Array(11).fill(0)], contract_values: [1000, ...Array(11).fill(0)], contract_execution_rates: { 0: [60, 40] } } })
        await btn(w, 'Save & Back').trigger('click'); await flushPromises()
        const b = body()
        expect(b.projection_mode).toBe('contract')
        expect(b.contract_execution_duration).toBe(2)
        expect(b.contract_execution_rates).toEqual({ 0: [60, 40] })
        expect(b.unit_price_values).toBeUndefined()
    })

    test('Save & Back goes to the status page; Save & Next to the next item; last item says Finish', async () => {
        const w = open()
        await btn(w, 'Save & Back').trigger('click'); await flushPromises()
        expect(window.location.href).toBe('/companies/7/plans/9/service-items/status')
        const w2 = open({ nextServiceItemId: 11 })
        await btn(w2, 'Save & Next').trigger('click'); await flushPromises()
        expect(window.location.href).toBe('/companies/7/plans/9/projection/service-item/11')
        expect(open().text()).toContain('Save & Finish ✓')
        expect(open().text()).not.toContain('Save & Next')
    })

    test('a refusal stays on the page with the message; network failure too', async () => {
        const w = open()
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Rates must be 100%' }) })
        await btn(w, 'Save & Back').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Rates must be 100%')
        expect(window.location.href).toBe('')
        fetchMock.mockRejectedValueOnce(new Error('x'))
        await btn(w, 'Save & Back').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Network error. Please try again.')
    })

    test('while saving the buttons lock', async () => {
        const w = open({ nextServiceItemId: 11 })
        let done; fetchMock.mockReturnValueOnce(new Promise((r) => { done = r }))
        await btn(w, 'Save & Next').trigger('click')
        expect(w.text()).toContain('Saving…')
        expect(btn(w, 'Save & Back').attributes('disabled')).toBeDefined()
        done({ json: async () => ({ success: false, message: 'x' }) }); await flushPromises()
    })
})
