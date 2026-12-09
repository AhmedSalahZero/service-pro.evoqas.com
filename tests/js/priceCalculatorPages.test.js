// ══════════════════════════════════════════════════════════════════
//  priceCalculatorPages.test.js
//
//  The Price Calculator screens (Pages/PriceCalculator/Index.vue and
//  Calculator.vue). A business user reads a list, adds positions and
//  reads a price, so we check by really clicking:
//   - the list shows plans and calculators, an empty state, and hides
//     create/delete buttons from roles that may not use them
//   - creating a plan sends the name to the right address
//   - choosing a position fills the cost per day suggested by the plan,
//     and "use" puts the suggestion back after the user typed another cost
//   - freelancer lines appear only when "use freelancers" is ticked
//   - the price shown is what the server returned
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: vi.fn(), }))
import axios from 'axios'

import IndexPage from '../../resources/js/Pages/PriceCalculator/Index.vue'
import CalcPage from '../../resources/js/Pages/PriceCalculator/Calculator.vue'
import { openPage, sent } from './_pageHelpers.js'

const company = { id: 7, name: 'Acme', currency: 'EGP' }
const row = { id: 1, name: 'Audit small', calc_date: '2026-12-07', service_item_name: 'Audit', delivery_days: 10, price_ex_vat: 18461.54, price_inc_vat: 21046.15, net_profit: 3692.31, net_profit_pct: 20 }

beforeEach(() => { sent.length = 0; axios.post = vi.fn(); try { sessionStorage.clear() } catch (e) {} })

describe('list page', () => {
    test('shows an empty state on each tab when nothing exists', async () => {
        const w = openPage(IndexPage, { company, plans: [], loose: [] })
        expect(w.find('[data-test="empty-plans"]').exists()).toBe(true)
        await w.find('[data-test="tab-calculators"]').trigger('click')
        expect(w.find('[data-test="empty-calcs"]').exists()).toBe(true)
    })

    test('there are two tabs, Pricing Plans and Calculators, each with its count', () => {
        const w = openPage(IndexPage, { company, plans: [{ id: 2, name: '2026 List', calculators: [row] }], loose: [{ ...row, id: 3 }, { ...row, id: 4 }] })
        expect(w.find('[data-test="tab-plans"]').text()).toContain('Pricing Plans')
        expect(w.find('[data-test="tab-plans"]').text()).toContain('1')
        expect(w.find('[data-test="tab-calculators"]').text()).toContain('Calculators')
        expect(w.find('[data-test="tab-calculators"]').text()).toContain('2')
    })

    test('the Pricing Plans tab shows only plans, the Calculators tab only loose calculators', async () => {
        const w = openPage(IndexPage, { company, plans: [{ id: 2, name: '2026 List', calculators: [row] }], loose: [{ ...row, id: 3 }] })
        expect(w.findAll('[data-test="plan-card"]')).toHaveLength(1)
        expect(w.find('[data-test="loose-card"]').exists()).toBe(false)
        expect(w.text()).toContain('18,461.54')
        expect(w.text()).toContain('2026 List')

        await w.find('[data-test="tab-calculators"]').trigger('click')
        expect(w.find('[data-test="plan-card"]').exists()).toBe(false)
        expect(w.find('[data-test="loose-card"]').exists()).toBe(true)
        expect(w.text()).toContain('18,461.54')
    })

    test('the top button follows the tab: New Pricing Plan on one, New Calculator on the other', async () => {
        const w = openPage(IndexPage, { company, plans: [{ id: 2, name: 'L', calculators: [] }], loose: [row] })
        expect(w.find('[data-test="new-plan"]').exists()).toBe(true)
        expect(w.find('[data-test="new-calc"]').exists()).toBe(false)
        await w.find('[data-test="tab-calculators"]').trigger('click')
        expect(w.find('[data-test="new-plan"]').exists()).toBe(false)
        expect(w.find('[data-test="new-calc"]').exists()).toBe(true)
    })

    test('opens on Calculators when there are only loose calculators, and remembers the last tab', async () => {
        const w1 = openPage(IndexPage, { company, plans: [], loose: [row] })
        expect(w1.find('[data-test="loose-card"]').exists()).toBe(true)

        sessionStorage.clear()
        const w2 = openPage(IndexPage, { company, plans: [{ id: 2, name: 'L', calculators: [] }], loose: [row] })
        expect(w2.find('[data-test="plan-card"]').exists()).toBe(true)
        await w2.find('[data-test="tab-calculators"]').trigger('click')
        // coming back to the page after saving a calculator
        const w3 = openPage(IndexPage, { company, plans: [{ id: 2, name: 'L', calculators: [] }], loose: [row] })
        expect(w3.find('[data-test="loose-card"]').exists()).toBe(true)
    })

    test('each calculator row has an Excel link to its own file', () => {
        const w = openPage(IndexPage, { company, plans: [], loose: [row] })
        const a = w.find('[data-test="export-row"]')
        expect(a.exists()).toBe(true)
        expect(a.attributes('href')).toBe('/company.price-calc.export/7/1')
    })

    test('creating a plan sends its name to the right address', async () => {
        const w = openPage(IndexPage, { company, plans: [], loose: [] })
        await w.find('[data-test="new-plan"]').trigger('click')
        await w.find('[data-test="plan-name"]').setValue('  2027 List ')
        await w.find('[data-test="save-plan"]').trigger('click')
        expect(sent).toHaveLength(1)
        expect(sent[0].method).toBe('post')
        expect(sent[0].data).toEqual({ name: '2027 List' })
    })

    test('the save button stays off while the name is empty', async () => {
        const w = openPage(IndexPage, { company, plans: [], loose: [] })
        await w.find('[data-test="new-plan"]').trigger('click')
        expect(w.find('[data-test="save-plan"]').attributes('disabled')).toBeDefined()
    })
})

const calcProps = {
    company, plans: [], serviceItems: [], expenseItems: [],
    titles: [{ id: 5, title_name: 'Consultant', department: 'Delivery' }],
    suggestions: { plan: { id: 1, name: 'Budget 2026' }, working_days: 22, titles: [{ manpower_title_id: 5, title_name: 'Consultant', cost_per_day: 484.8485 }] },
    groups: { manpower: 'Direct Manpower', freelancer: 'Freelancers', general: 'General & Administrative' },
    currencies: ['USD', 'EUR'], defaultPlanId: null, calculator: null,
}
const withGroups = {
    ...calcProps,
    groups: { manpower: 'Direct Manpower', other_variable: 'Other Variable Manpower Costs', freelancer: 'Freelancers', other_direct: 'Other Direct Operating Costs', general: 'General & Administrative' },
    expenseItems: [
        { id: 1, name: 'Travel allowance', category: 'Staff', cost_center: 'cost_of_service', is_employee: true },
        { id: 2, name: 'Office rent', category: 'Premises', cost_center: 'admin_general', is_employee: false },
    ],
}

describe('calculator page', () => {
    test('choosing a position fills the cost per day suggested by the plan', async () => {
        const w = openPage(CalcPage, calcProps)
        const sel = w.find('[data-test="pick-title"]')
        await sel.setValue('5')
        await sel.trigger('change')
        const unit = w.find('[data-test="unit"]')
        expect(Number(unit.element.value)).toBe(484.85)
        expect(w.text()).toContain('Budget 2026')
    })

    test('"use" puts the suggestion back after typing another cost', async () => {
        const w = openPage(CalcPage, calcProps)
        const sel = w.find('[data-test="pick-title"]')
        await sel.setValue('5'); await sel.trigger('change')
        await w.find('[data-test="unit"]').setValue('900')
        const use = w.findAll('button').find(b => b.text() === 'use')
        expect(use).toBeTruthy()
        await use.trigger('click')
        expect(Number(w.find('[data-test="unit"]').element.value)).toBe(484.85)
    })

    test('freelancer block shows only when ticked', async () => {
        const w = openPage(CalcPage, calcProps)
        expect(w.find('[data-test="group-freelancer"]').exists()).toBe(false)
        await w.find('[data-test="use-freelancer"]').setValue(true)
        expect(w.find('[data-test="group-freelancer"]').exists()).toBe(true)
    })

    test('the price shown is what the server returned', async () => {
        vi.useFakeTimers()
        const results = { price_ex_vat: 18461.54, price_inc_vat: 21046.15, total_fixed_cost: 12000, price_per_day_ex_vat: 1846.15, price_per_day_inc_vat: 2104.62, net_profit: 3692.31, net_profit_per_day: 369.23, sens_price_ex_vat: 20307.69, sens_price_inc_vat: 23150.77, sens_net_profit: 5021.54, sens_net_profit_pct: 24.73 }
        axios.post = vi.fn().mockResolvedValue({ data: { results, converted: null } })
        const w = openPage(CalcPage, calcProps)
        await w.find('[data-test="days"]').setValue('10')
        vi.advanceTimersByTime(500)
        await flushPromises()
        expect(w.find('[data-test="price-ex"]').text()).toBe('18,461.54')
        expect(w.find('[data-test="price-inc"]').text()).toBe('21,046.15')
        vi.useRealTimers()
    })

    test('a server message is shown instead of a price', async () => {
        vi.useFakeTimers()
        axios.post = vi.fn().mockRejectedValue({ response: { data: { message: 'Targets add up to 100% or more.' } } })
        const w = openPage(CalcPage, calcProps)
        await w.find('[data-test="days"]').setValue('10')
        vi.advanceTimersByTime(500)
        await flushPromises()
        expect(w.find('[data-test="error"]').text()).toContain('100%')
        expect(w.find('[data-test="price-ex"]').exists()).toBe(false)
        vi.useRealTimers()
    })

    test('every cost type gets its own card', () => {
        const w = openPage(CalcPage, withGroups)
        for (const g of ['manpower', 'other_variable', 'other_direct', 'general']) {
            expect(w.find(`[data-test="group-${g}"]`).exists()).toBe(true)
        }
        expect(w.findAll('.pc-card').length).toBeGreaterThanOrEqual(4)
    })

    test('other variable manpower offers only employee expenses, other cards the rest', () => {
        const w = openPage(CalcPage, withGroups)
        const ov = w.find('[data-test="pick-expense-other_variable"]').findAll('option').map(o => o.text())
        expect(ov.some(t => t.includes('Travel allowance'))).toBe(true)
        expect(ov.some(t => t.includes('Office rent'))).toBe(false)
        const gen = w.find('[data-test="pick-expense-general"]').findAll('option').map(o => o.text())
        expect(gen.some(t => t.includes('Office rent'))).toBe(true)
        expect(gen.some(t => t.includes('Travel allowance'))).toBe(false)
    })

    test('picking an employee expense adds a line to that card only, with its own total', async () => {
        const w = openPage(CalcPage, withGroups)
        const sel = w.find('[data-test="pick-expense-other_variable"]')
        await sel.setValue('1'); await sel.trigger('change')
        const card = w.find('[data-test="group-other_variable"]')
        expect(card.findAll('[data-test="line"]')).toHaveLength(1)
        expect(w.find('[data-test="group-general"]').findAll('[data-test="line"]')).toHaveLength(0)
        await card.find('[data-test="qty"]').setValue('2')
        await card.find('[data-test="unit"]').setValue('150')
        expect(card.find('[data-test="group-total"]').text()).toBe('300.00')
    })

    test('the expense selector is grouped by category with its cost centre', () => {
        const w = openPage(CalcPage, {
            ...withGroups,
            expenseItems: [
                { id: 1, name: 'Travel allowance', category: 'Staff', cost_center: 'cost_of_service', is_employee: true },
                { id: 2, name: 'Office rent', category: 'Premises', cost_center: 'admin_general', is_employee: false },
                { id: 3, name: 'Cleaning', category: 'Premises', cost_center: 'admin_general', is_employee: false },
                { id: 4, name: 'Software', category: 'Tools', cost_center: 'cost_of_service', is_employee: false },
            ],
        })
        const sel = w.find('[data-test="pick-expense-general"]')
        const groups = sel.findAll('optgroup')
        expect(groups.map(g => g.attributes('label'))).toEqual(['Premises — Admin & General', 'Tools — Cost of Service'])
        expect(groups[0].findAll('option').map(o => o.text())).toEqual(['Office rent', 'Cleaning'])
        const ov = w.find('[data-test="pick-expense-other_variable"]').findAll('optgroup')
        expect(ov.map(g => g.attributes('label'))).toEqual(['Staff — Cost of Service'])
    })

    test('the Excel button is off until there is a price, then asks the server for the file', async () => {
        vi.useFakeTimers()
        const results = { price_ex_vat: 1, price_inc_vat: 1, total_fixed_cost: 1, price_per_day_ex_vat: 1, price_per_day_inc_vat: 1, net_profit: 1, net_profit_per_day: 1, sens_price_ex_vat: 1, sens_price_inc_vat: 1, sens_net_profit: 1, sens_net_profit_pct: 1 }
        axios.post = vi.fn().mockResolvedValue({ data: { results, converted: null } })
        globalThis.URL.createObjectURL = vi.fn(() => 'blob:x'); globalThis.URL.revokeObjectURL = vi.fn()
        const w = openPage(CalcPage, calcProps)
        expect(w.find('[data-test="download"]').attributes('disabled')).toBeDefined()

        await w.find('[data-test="days"]').setValue('10')
        vi.advanceTimersByTime(500); await flushPromises()
        expect(w.find('[data-test="download"]').attributes('disabled')).toBeUndefined()

        axios.post = vi.fn().mockResolvedValue({ data: new Blob(['x']), headers: { 'content-disposition': 'attachment; filename="PriceCalc Audit 2026-12-07.xlsx"' } })
        await w.find('[data-test="download"]').trigger('click'); await flushPromises()
        expect(axios.post).toHaveBeenCalledTimes(1)
        expect(axios.post.mock.calls[0][0]).toBe('/company.price-calc.export-draft/7')
        expect(axios.post.mock.calls[0][2]).toEqual({ responseType: 'blob' })
        vi.useRealTimers()
    })

    test('picking a currency keeps the currency and rate boxes on screen, with the message under them', async () => {
        vi.useFakeTimers()
        axios.post = vi.fn().mockRejectedValue({ response: { data: { message: 'Please type the exchange rate.' } } })
        const w = openPage(CalcPage, calcProps)
        await w.find('[data-test="days"]').setValue('10')
        await w.find('[data-test="currency"]').setValue('USD')
        vi.advanceTimersByTime(500); await flushPromises()
        // the boxes are still there so the user can type the rate
        expect(w.find('[data-test="currency"]').exists()).toBe(true)
        expect(w.find('[data-test="rate"]').exists()).toBe(true)
        // the message sits under the boxes, not in place of the whole panel
        expect(w.find('[data-test="rate-error"]').text()).toContain('exchange rate')
        expect(w.find('[data-test="error"]').exists()).toBe(false)

        // typing the rate brings the price back
        const results = { price_ex_vat: 1000, price_inc_vat: 1140, total_fixed_cost: 800, price_per_day_ex_vat: 100, price_per_day_inc_vat: 114, net_profit: 100, net_profit_per_day: 10, sens_price_ex_vat: 1100, sens_price_inc_vat: 1254, sens_net_profit: 200, sens_net_profit_pct: 18 }
        axios.post = vi.fn().mockResolvedValue({ data: { results, converted: { currency: 'USD', price_ex_vat: 20, price_inc_vat: 22.8, price_per_day_ex_vat: 2 } } })
        await w.find('[data-test="rate"]').setValue('50')
        vi.advanceTimersByTime(500); await flushPromises()
        expect(w.find('[data-test="rate-error"]').exists()).toBe(false)
        expect(w.find('[data-test="price-ex"]').text()).toBe('1,000.00')
        expect(w.find('[data-test="converted"]').exists()).toBe(true)
        vi.useRealTimers()
    })

    test('other server messages still replace the price panel as before', async () => {
        vi.useFakeTimers()
        axios.post = vi.fn().mockRejectedValue({ response: { data: { message: 'Targets add up to 100% or more.' } } })
        const w = openPage(CalcPage, calcProps)
        await w.find('[data-test="days"]').setValue('10')
        vi.advanceTimersByTime(500); await flushPromises()
        expect(w.find('[data-test="error"]').exists()).toBe(true)
        expect(w.find('[data-test="rate-error"]').exists()).toBe(false)
        vi.useRealTimers()
    })
})
