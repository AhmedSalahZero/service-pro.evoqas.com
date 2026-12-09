// ══════════════════════════════════════════════════════════════════
//  customerProjectionPage.test.js
//
//  Customer Projection (Pages/FinancialPlan/CustomerProjection.vue), by-customer plans:
//   - header, new-customer slot navigation
//   - Retainer: dates + amount fill the months, renewal phase with increase %,
//     VAT / WHT lines, copy-to-right, locked months stay untouched
//   - Upon Completion: allocated vs contract amount, VAT / WHT
//   - collection terms: presets, advance %, custom tranches, sum rule
//   - direct costs: % of revenue (all or chosen services), fixed (start / end), name pick,
//     payment-terms pop-up, total
//   - Save Draft / Save & Calculate: address, payload, messages; results table
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/CustomerProjection.vue'
import { route } from './_pageHelpers.js'

const base = () => ({
    company: { id: 7, name: 'Acme' },
    plan: { id: 9, name: 'Plan 2026', start_date: '2026-01-01', end_date: '2026-12-31', stage: 'master', new_customer_count: 3 },
    customer: { customer_id: 5, customer_name: 'Alpha', business_sector: 'Banking', is_new_customer: false,
        service_items: [{ service_item_id: 10, service_item_name: 'Audit', category_name: 'Assurance' }, { service_item_id: 11, service_item_name: 'Tax', category_name: null }] },
    savedData: {}, lockedMonths: [], calculationResult: null, planNav: {},
    expenseItems: [{ category_id: 1, category_name: 'Travel', cost_center: 'x', items: [{ id: 91, item_name: 'Flights' }, { id: 92, item_name: 'Hotels' }] }],
})
let wrappers = []
function open(over = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), ...over }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const btn = (w, t) => w.findAll('button').find((b) => b.text().trim() === t)
const rowOf = (w, label, i = 0) => w.findAll('tr').filter((r) => r.find('td').exists() && r.find('td').text().trim() === label)[i]
const bb = (t) => [...document.body.querySelectorAll('.fixed button')].find((b) => b.textContent.trim() === t)
const flat = (v) => Array(12).fill(v)
let fetchMock
beforeEach(() => { fetchMock = vi.fn(async () => ({ json: async () => ({ success: true }) })); globalThis.fetch = fetchMock })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })
const body = () => JSON.parse(fetchMock.mock.calls[0][1].body)
const vals = (w, label = 'Revenue', i = 0) => rowOf(w, label, i).findAll('input').map((x) => Number(x.element.value))

describe('Customer projection — header', () => {
    test('name, sector, item count and the 12 month range', () => {
        const t = open().text()
        expect(t).toContain('Alpha'); expect(t).toContain('Banking'); expect(t).toContain('2 service items')
        expect(t).toContain("Jan '26 – Dec '26")
    })

    test('no sector and one item read correctly; plan starting mid-year shifts the labels', () => {
        const c = { ...base().customer, business_sector: null, service_items: [base().customer.service_items[0]] }
        const t = open({ customer: c, plan: { ...base().plan, start_date: '2026-04-01' } }).text()
        expect(t).toContain('No sector'); expect(t).toContain('1 service item')
        expect(t).toContain("Apr '26 – Mar '27")
    })

    test('new customer: slot text and previous / next links', () => {
        const c = { ...base().customer, is_new_customer: true, slot: 2, customer_name: 'New Customer 2' }
        const w = open({ customer: c, prevSlot: 1, nextSlot: 3 })
        expect(w.text()).toContain('Projected new customer · Slot 2 of 3')
        const h = w.findAll('a').map((a) => a.attributes('href'))
        expect(h).toContain('/companies/7/plans/9/projection/new-customer/1')
        expect(h).toContain('/companies/7/plans/9/projection/new-customer/3')
        expect(open({ customer: c }).text()).not.toContain('← New Customer')
    })
})

describe('Customer projection — retainer', () => {
    async function fill(w, start, end, amount) {
        const d = w.findAll('input[type=date]')
        await d[0].setValue(start); await d[1].setValue(end)
        await w.find('input[type=number][step="0.01"]').setValue(amount)
    }

    test('dates and monthly amount fill only the months inside the contract', async () => {
        const w = open()
        await fill(w, '2026-03-01', '2026-05-31', '1000')
        expect(vals(w)).toEqual([0, 0, 1000, 1000, 1000, 0, 0, 0, 0, 0, 0, 0])
        expect(rowOf(w, 'Revenue').text()).toContain('3,000')
    })

    test('renewal: after the end date months carry the amount plus the increase, for the renewal length', async () => {
        const w = open()
        await fill(w, '2026-03-01', '2026-05-31', '1000')
        await w.find('button.w-11').trigger('click')                // to be renewed → Yes
        expect(w.text()).toContain('Yes')
        const panel = w.findAll('div').find((d) => d.text().startsWith('Renewal Terms') && d.classes().includes('rounded-xl'))
        await panel.findAll('input')[0].setValue('3')
        await panel.findAll('input')[1].setValue('10')
        const v = vals(w)
        expect(v.slice(2, 5)).toEqual([1000, 1000, 1000])
        expect(v.slice(5, 8)).toEqual([1100, 1100, 1100])
        expect(v.slice(8)).toEqual([0, 0, 0, 0])
    })

    test('VAT and WHT lines appear only with a rate and use it', async () => {
        const w = open({ savedData: { services: { 10: { contract_type: 'retainer', retainer: { monthly_values: flat(1000), vat_pct: 14, withholding_pct: 5 } } } } })
        expect(rowOf(w, 'VAT 14%').text()).toContain('140')
        expect(rowOf(w, 'VAT 14%').text()).toContain('1,680')
        expect(rowOf(w, 'WHT 5%').text()).toContain('50')
        const none = open({ savedData: { services: { 10: { retainer: { monthly_values: flat(1000) } } } } })
        expect(none.text()).not.toContain('VAT 0%')
    })

    test('copy-to-right fills later months from that one', async () => {
        const w = open()
        const inputs = () => rowOf(w, 'Revenue').findAll('input')
        await inputs()[3].setValue('700')
        await rowOf(w, 'Revenue').findAll('button')[3].trigger('click')
        const v = vals(w)
        expect(v.slice(0, 3)).toEqual([0, 0, 0]); expect(v.slice(3)).toEqual(Array(9).fill(700))
        expect(rowOf(w, 'Revenue').findAll('button')).toHaveLength(11)
    })

    test('locked months: inputs disabled, no copy button, never overwritten by the fill', async () => {
        const saved = { services: { 10: { retainer: { monthly_values: [555, 555, ...Array(10).fill(0)] } } } }
        const w = open({ lockedMonths: [0, 1], savedData: saved })
        const ins = rowOf(w, 'Revenue').findAll('input')
        expect(ins[0].attributes('disabled')).toBeDefined(); expect(ins[1].attributes('disabled')).toBeDefined()
        expect(ins[2].attributes('disabled')).toBeUndefined()
        expect(rowOf(w, 'Revenue').findAll('button')).toHaveLength(9)
        await fill(w, '2026-01-01', '2026-12-31', '100')
        const v = vals(w)
        expect(v.slice(0, 2)).toEqual([555, 555]); expect(v.slice(2)).toEqual(Array(10).fill(100))
    })

    test('Auto-fill button re-applies the contract', async () => {
        const w = open({ savedData: { services: { 10: { retainer: { start_date: '2026-01-01', end_date: '2026-02-28', monthly_amount: 50, monthly_values: flat(7) } } } } })
        const b = w.findAll('button').find((x) => x.text().includes('Reset Grid from Amount'))
        await b.trigger('click')
        expect(vals(w).slice(0, 3)).toEqual([50, 50, 0])
    })
})

describe('Customer projection — upon completion', () => {
    const uc = (o = {}) => ({ services: { 10: { contract_type: 'upon_completion', upon_completion: { contract_amount: 10000, vat_pct: 14, withholding_pct: 0, monthly_values: [4000, 0, 3000, ...Array(9).fill(0)], ...o } } } })

    test('switching type shows the lump-sum form; allocated vs contract amount; VAT line', async () => {
        const w = open()
        await btn(w, 'Upon Completion').trigger('click')
        expect(w.text()).toContain('0 / 0')
        const w2 = open({ savedData: uc() })
        expect(w2.text()).toContain('7,000 / 10,000')
        expect(rowOf(w2, 'VAT 14%').text()).toContain('560')       // 4000 × 14%
        expect(rowOf(w2, 'VAT 14%').text()).toContain('980')       // 7000 × 14%
        expect(w2.text()).not.toContain('WHT 0%')
    })

    test('advance % is available here and shows the advance amount', async () => {
        const w = open({ savedData: uc() })
        await w.find('input[max="99"]').setValue('20')
        expect(w.text()).toContain('2,000')
        expect(w.text()).toContain('10,000 contract')
    })
})

describe('Customer projection — collection terms', () => {
    test('retainer has no advance box; label updates with preset', async () => {
        const w = open()
        expect(w.text()).not.toContain('Advance Payment %')
        await btn(w, 'Quarterly').trigger('click')
        expect(w.text()).toContain('Quarterly')
    })

    test('older saved presets are shown as the new ones; old month offsets become days', async () => {
        const w = open({ savedData: { services: { 10: { collection_terms: { preset: 'semi_annual', tranches: [{ pct: 50, month_offset: 1 }, { pct: 50, month_offset: 2 }] } } } } })
        expect(w.text()).toContain('Semi-Annual')
        await w.findAll('button').find((b) => b.text().trim() === 'Custom').trigger('click')
        await w.findAll('button').find((b) => b.text().trim() === 'Save Draft').trigger('click'); await flushPromises()
        expect(body().services[10].collection_terms.preset).toBe('custom')
    })

    test('custom tranches: sum must equal 100 − advance; add up to five', async () => {
        const w = open({ savedData: { services: { 10: { contract_type: 'upon_completion', upon_completion: { contract_amount: 100 }, collection_terms: { preset: 'custom', advance_pct: 30, tranches: [{ pct: 70, days: 0 }] } } } } })
        expect(w.text()).toContain('Sum: 70%')
        expect(w.text()).toContain('✓')
        await w.find('input[max="99"]').setValue('40')
        expect(w.text()).toContain('— must equal 60%')
        expect(w.text()).toContain('(100% − 40% advance)')
        for (let i = 0; i < 6; i++) { const b = btn(w, '+ Add Tranche'); if (b) await b.trigger('click') }
        expect(btn(w, '+ Add Tranche')).toBeUndefined()
    })
})

describe('Customer projection — direct costs', () => {
    const rev = () => ({ services: { 10: { retainer: { monthly_values: flat(1000) } }, 11: { retainer: { monthly_values: flat(500) } } } })

    test('empty → hint, no total; add percentage and fixed rows', async () => {
        const w = open()
        expect(w.text()).not.toContain('Total Direct')
        const adds = w.findAll('button').filter((b) => /Percentage|%|Fixed/i.test(b.text()) && b.text().includes('Add') || false)
        await w.findAll('button').find((b) => /Add.*%|% of Revenue|Percentage/.test(b.text())).trigger('click')
        expect(w.text()).toContain('% of Revenue')
    })

    test('percentage cost = rate × revenue of all services, or only the chosen ones', async () => {
        const w = open({ savedData: { ...rev(), direct_expenses: [{ expense_type: 'percentage', expense_name: 'Fees', applied_service_ids: [], rate_pct: 10, payment_terms: { preset: 'cash', advance_pct: 0, tranches: [] } }] } })
        expect(w.text()).toContain('10% rev')
        expect(w.findAll('tr').find((r) => r.text().includes('10% rev')).text()).toContain('150')     // 1500 × 10%
        expect(w.findAll('tr').find((r) => r.text().includes('10% rev')).text()).toContain('1,800')
        await w.findAll('span').find((s) => s.text() === 'All services').trigger('click')
        await w.find('input[type=checkbox]').setValue(true)           // Audit only
        expect(w.findAll('tr').find((r) => r.text().includes('10% rev')).text()).toContain('100')
        expect(w.findAll('tr').find((r) => r.text().includes('10% rev')).text()).toContain('1,200')
    })

    test('fixed cost: start / end month fill the grid; total counts both kinds', async () => {
        const w = open({ savedData: { ...rev(), direct_expenses: [
            { expense_type: 'percentage', expense_name: 'Fees', applied_service_ids: [], rate_pct: 10, payment_terms: { preset: 'cash', tranches: [] } },
            { expense_type: 'fixed', expense_name: 'Rent', monthly_amount: 0, start_month: '', end_month: '', monthly_values: flat(0), payment_terms: { preset: 'cash', tranches: [] } }] } })
        await w.findAll('input[type=month]')[0].setValue('2026-02')
        await w.findAll('input[type=month]')[1].setValue('2026-04')
        const lab = w.findAll('label').filter((l) => l.text() === 'Monthly Amount').at(-1)
        await w.findAll('input').find((i) => i.element.parentElement === lab.element.parentElement).setValue('200')
        expect(vals(w, 'Monthly')).toEqual([0, 200, 200, 200, 0, 0, 0, 0, 0, 0, 0, 0])
        const total = w.findAll('div').find((d) => d.text().startsWith('Total Direct'))
        expect(total.text()).toContain('2,400')                                 // 1,800 (10% of 18,000) + 600
    })

    test('expense name pick-list and remove', async () => {
        const w = open({ savedData: { direct_expenses: [{ expense_type: 'fixed', expense_name: '', monthly_amount: 0, monthly_values: flat(0), payment_terms: { preset: 'cash', tranches: [] } }] } })
        await w.findAll('button').find((b) => b.text().includes('Select expense item')).trigger('click')
        expect(w.text()).toContain('Travel'); expect(w.text()).toContain('Hotels')
        await w.findAll('button').find((b) => b.text().trim() === 'Hotels').trigger('click')
        expect(w.text()).toContain('Hotels')
        expect(w.text()).not.toContain('Select expense item')
        await w.find('button[class*="p-1.5"][class*="flex-shrink-0"]').trigger('click')
        expect(w.text()).toContain('No direct expenses yet')
    })

    test('payment-terms pop-up: preset applied or cancelled; custom needs 100%', async () => {
        const w = open({ savedData: { direct_expenses: [{ expense_type: 'fixed', expense_name: 'Rent', monthly_amount: 0, monthly_values: flat(0), payment_terms: { preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] } }] } })
        await w.findAll('button').find((b) => b.classes().includes('rounded-xl') && b.text().trim() === 'Cash').trigger('click')
        expect(document.body.textContent).toContain('Payment Terms')
        bb('Net 60').click(); await w.vm.$nextTick(); bb('Apply Terms').click(); await w.vm.$nextTick()
        expect(w.text()).toContain('Net 60')
        await w.findAll('button').find((b) => b.classes().includes('rounded-xl') && b.text().trim() === 'Net 60').trigger('click')
        bb('Custom').click(); await w.vm.$nextTick()
        bb('+ Add Tranche').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('Sum: 100%')
        const pcts = [...document.body.querySelectorAll('input.fv-input-pct.text-center')]
        pcts[0].value = '70'; pcts[0].dispatchEvent(new Event('input')); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('— must equal 100%')
        expect(bb('Apply Terms').disabled).toBe(true)
        bb('Cancel').click(); await w.vm.$nextTick()
        expect(w.text()).toContain('Net 60')
    })
})

describe('Customer projection — Save and results', () => {
    const calc = () => ({ revenue_by_service: [{ service_item_id: 10, service_item_name: 'Audit', revenue: flat(1000) }],
        total_revenue: flat(1000), total_vat: flat(140), total_wht: flat(50), net_dues: flat(1090), expense_rows: [{ expense_name: 'Fees', expense_type: 'percentage', monthly: flat(100), annual: 1200 }],
        total_expenses: flat(100), gross_profit: flat(900), end_balance: flat(5000),
        annual: { revenue: 12000, vat: 1680, wht: 600, net_dues: 13080, expenses: 1200, gross_profit: 10800 } })

    test('Save Draft posts to the customer address with services, terms and direct costs', async () => {
        const w = open({ savedData: { services: { 10: { retainer: { monthly_values: flat(1000) } } }, direct_expenses: [{ expense_type: 'fixed', expense_name: 'Rent', monthly_values: flat(10), payment_terms: { preset: 'cash', tranches: [] } }] } })
        await btn(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls[0][0]).toBe('/companies/7/plans/9/projection/customer/5')
        const b = body()
        expect(Object.keys(b.services)).toEqual(['10', '11'])
        expect(b.services[10]).toMatchObject({ contract_type: 'retainer', collection_terms: { preset: 'cash', advance_pct: 0 } })
        expect(b.services[10].retainer.monthly_values).toEqual(flat(1000))
        expect(b.direct_expenses[0]).toMatchObject({ expense_name: 'Rent' })
        expect(b.direct_expenses[0]._id).toBeUndefined()
        expect(w.text()).toContain('Draft saved successfully.')
    })

    test('a new-customer slot saves to its own address', async () => {
        const c = { ...base().customer, is_new_customer: true, slot: 2 }
        const w = open({ customer: c })
        await btn(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls[0][0]).toBe('/companies/7/plans/9/projection/new-customer/2')
    })

    test('advance % is only sent for Upon Completion; tranches are sent with days', async () => {
        const w = open({ savedData: { services: {
            10: { contract_type: 'retainer', collection_terms: { preset: 'custom', advance_pct: 25, tranches: [{ pct: '60', days: '30' }, { pct: 40, days: 60 }] } },
            11: { contract_type: 'upon_completion', collection_terms: { preset: 'custom', advance_pct: 25, tranches: [{ pct: 75, days: 0 }] } } } } })
        await btn(w, 'Save Draft').trigger('click'); await flushPromises()
        const s = body().services
        expect(s[10].collection_terms.advance_pct).toBe(0)
        expect(s[11].collection_terms.advance_pct).toBe(25)
        expect(s[10].collection_terms.tranches).toEqual([{ pct: 60, days: 30 }, { pct: 40, days: 60 }])
    })

    test('refused and network messages; busy text on each button', async () => {
        const w = open()
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Dates wrong' }) })
        await btn(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Dates wrong')
        fetchMock.mockRejectedValueOnce(new Error('x'))
        await btn(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Network error. Please try again.')
        let done; fetchMock.mockReturnValueOnce(new Promise((r) => { done = r }))
        await btn(w, 'Save & Calculate').trigger('click')
        expect(w.text()).toContain('Calculating…')
        expect(btn(w, 'Save Draft').attributes('disabled')).toBeDefined()
        done({ json: async () => ({ success: true }) }); await flushPromises()
    })

    test('Save & Calculate shows the monthly P&L from the server', async () => {
        Element.prototype.scrollIntoView = vi.fn()
        const w = open()
        expect(w.text()).not.toContain('Monthly P&L')
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: true, calculationResult: calc() }) })
        await btn(w, 'Save & Calculate').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Saved and calculated successfully.')
        expect(w.text()).toContain('Alpha — Monthly P&L')
        expect(w.text()).toContain('MASTER'.toLowerCase())
        const t = w.text()
        for (const x of ['Total Revenue', 'VAT', 'Withholding Tax', 'Net Dues', 'Total Direct Expenses', 'Gross Profit', 'Customer Dues End Balance']) expect(t).toContain(x)
        expect(w.findAll('tr').find((r) => r.text().startsWith('Gross Profit')).text()).toContain('10,800')
        expect(w.findAll('tr').find((r) => r.text().startsWith('Withholding Tax')).text()).toContain('(50)')
    })

    test('saved results are shown on arrival', () => {
        expect(open({ calculationResult: calc() }).text()).toContain('Alpha — Monthly P&L')
    })
})
