// ══════════════════════════════════════════════════════════════════
//  expensesProjectionPage.test.js
//
//  Expenses Projection (Pages/FinancialPlan/ExpensesProjection.vue):
//   - five tabs with counts; add / remove rows per tab
//   - Fixed Recurring: frequency × amount = year-1 total; One-Time: monthly amortisation
//   - Variable %: category → item lists, service category → service items
//   - Per Employee: warning, department / title pick lists
//   - Employee Bonus: department open / close, fixed months, variable switch, pay months
//   - Payment-terms pop-up and Business-Unit allocation pop-up
//   - Save / Calculate / Save & Calculate: address, payload, messages
//   - monthly results table and locked months
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/ExpensesProjection.vue'
import { route } from './_pageHelpers.js'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const base = () => ({
    company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', study_currency: 'EGP', start_month: '2026-01' }, planNav: {},
    expenseCategories: [
        { id: 1, name: 'Premises', items: [{ id: 11, name: 'Rent' }, { id: 12, name: 'Power' }] },
        { id: 2, name: 'People', items: [{ id: 21, name: 'Medical', is_employee_expense: true }] },
    ],
    serviceCategories: [{ id: 1, name: 'Assurance', items: [{ id: 50, name: 'Audit' }] }, { id: 2, name: 'Advisory', items: [{ id: 51, name: 'Tax' }] }],
    departments: [{ id: 100, department_name: 'Sales', business_unit: 'Cairo', cost_center: 'revenue_center', titles: [{ id: 1, title_name: 'Rep' }, { id: 2, title_name: 'Lead' }] }],
    businessUnits: ['Cairo', 'Giza'], savedRows: [], savedResults: [], savedBonusPayment: {}, monthLabels: MONTHS,
})
const fixed = (o = {}) => ({ id: 1, tab_type: 'fixed_recurring', expense_category_id: 1, expense_item_id: 11, frequency: 'monthly', amount: 1000, start_month: '2026-01', end_month: null,
    annual_increase_pct: 0, payment_policy: { preset: 'cash', tranches: [] }, allocation_config: { method: 'equally', splits: {} }, ...o })
let wrappers = []
function open(over = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), ...over }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const tab = (w, label) => w.findAll('button').find((b) => b.text().includes(label) && b.classes().length >= 0 && /^[^\w]*\s*/.test(b.text()) && b.text().trim().replace(/^\S+\s+/, '').startsWith(label))
const addBtn = (w) => w.find('button.fv-add-btn')
const rm = (w) => w.findAll('button.fv-action-btn-danger')
const top = (w, t) => w.findAll('button').find((b) => b.text().trim() === t || b.text().includes(t))
const bodyBtn = (t) => [...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === t)
let fetchMock
beforeEach(() => {
    fetchMock = vi.fn(async () => ({ json: async () => ({ success: true, results: [] }) }))
    globalThis.fetch = fetchMock
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })
const body = (i = 0) => JSON.parse(fetchMock.mock.calls[i][1].body)

describe('Expenses — tabs and rows', () => {
    test('opens on Fixed Recurring; each tab shows its own heading', async () => {
        const w = open()
        expect(w.text()).toContain('Regular Monthly / Annual Costs')
        await tab(w, 'Variable %').trigger('click'); expect(w.text()).toContain('Variable Expenses')
        await tab(w, 'One-Time').trigger('click'); expect(w.text()).toContain('Non-Recurring & Amortized Costs')
        await tab(w, 'Per Employee').trigger('click'); expect(w.text()).toContain('Employee-Linked Benefits')
        await tab(w, 'Employee Bonus').trigger('click'); expect(w.text()).toContain('Fixed & Variable Bonus Configuration')
    })

    test('tab badges and the header count follow the saved rows', () => {
        const w = open({ savedRows: [fixed(), fixed({ id: 2 }), fixed({ id: 3, tab_type: 'one_time', amount: 500, amortization_months: 5 })] })
        expect(w.text()).toContain('3 expense items')
        expect(tab(w, 'Fixed Recurring').text()).toContain('2')
        expect(tab(w, 'One-Time').text()).toContain('1')
    })

    test('Add adds a blank row on that tab only; the trash removes it', async () => {
        const w = open()
        expect(w.text()).not.toContain('expense items')
        await addBtn(w).trigger('click'); await addBtn(w).trigger('click')
        expect(w.text()).toContain('2 expense items')
        await rm(w)[0].trigger('click')
        expect(w.text()).toContain('1 expense items')
        await tab(w, 'One-Time').trigger('click')
        expect(tab(w, 'One-Time').text()).toContain('0')
    })

    test('new rows start from the plan start month', async () => {
        const w = open()
        await addBtn(w).trigger('click')
        expect(w.find('input[type=month]').element.value).toBe('2026-01')
    })
})

describe('Expenses — Fixed Recurring and One-Time', () => {
    test('category picks the expense names; changing category clears the name', async () => {
        const w = open({ savedRows: [fixed()] })
        const [cat, item] = w.findAll('select')
        expect(item.findAll('option').map((o) => o.text()).join('|')).toContain('Rent')
        await cat.setValue(2)
        const items = w.findAll('select')[1].findAll('option').map((o) => o.text()).join('|')
        expect(items).toContain('Medical'); expect(items).not.toContain('Rent')
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(body().rows[0].expense_item_id).toBe(null)
    })

    test('year-1 cost = amount × periods per year, summed', async () => {
        const w = open({ savedRows: [fixed(), fixed({ id: 2, frequency: 'quarterly', amount: 2000 })] })
        expect(w.text()).toContain('Year 1 Annualized Total')
        expect(w.text()).toContain('20,000')                   // 12,000 + 8,000
        await w.findAll('select')[2].setValue('annual')
        expect(w.text()).toContain('9,000')                    // 1,000 + 8,000
        await w.findAll('select')[2].setValue('semi_annual')
        expect(w.text()).toContain('10,000')                   // 2,000 + 8,000
    })

    test('one-time: monthly amortisation = amount ÷ months; total', async () => {
        const w = open({ savedRows: [fixed({ tab_type: 'one_time', amount: 12000, amortization_months: 12 }), fixed({ id: 2, tab_type: 'one_time', amount: 6000, amortization_months: 0 })] })
        await tab(w, 'One-Time').trigger('click')
        expect(w.text()).toContain('One-Time Total')
        expect(w.text()).toContain('18,000')
        expect(w.text()).toContain('1,000')                    // 12000/12
        const nums = w.findAll('input[type=number]')
        await nums.find((i) => i.attributes('min') === '1').setValue('6')
        expect(w.text()).toContain('2,000')
    })

    test('summary box: fixed + one-time per year and per type', () => {
        const w = open({ savedRows: [fixed(), fixed({ id: 2, tab_type: 'one_time', amount: 3000, amortization_months: 3 })] })
        expect(w.text()).toContain('Total Fixed Operating Expenses')
        expect(w.text()).toContain('15,000')                   // 12000 + 3000
        expect(w.text()).toContain('12,000 / yr'); expect(w.text()).toContain('3,000 / yr')
    })
})

describe('Expenses — Variable % and Per Employee', () => {
    test('service category narrows the service items; "all in category" appears once one is chosen', async () => {
        const w = open({ savedRows: [fixed({ tab_type: 'percentage', service_category_id: null, service_item_id: null, pct_basis: 'pct_revenue', rate: 5 })] })
        await tab(w, 'Variable %').trigger('click')
        const sel = () => w.findAll('select')
        const optionsOf = (i) => sel()[i].findAll('option').map((o) => o.text()).join('|')
        expect(optionsOf(3)).toContain('Audit'); expect(optionsOf(3)).toContain('Tax')
        expect(optionsOf(3)).not.toContain('All items in this category')
        await sel()[2].setValue(1)
        expect(optionsOf(3)).toContain('Audit'); expect(optionsOf(3)).not.toContain('Tax')
        expect(optionsOf(3)).toContain('All items in this category')
    })

    test('basis and rate are sent', async () => {
        const w = open({ savedRows: [fixed({ tab_type: 'percentage', service_category_id: null, service_item_id: 50, pct_basis: 'pct_revenue', rate: 5 })] })
        await tab(w, 'Variable %').trigger('click')
        await w.findAll('select')[4].setValue('pct_collection')
        await w.find('input[type=number]').setValue('7.5')
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(body().rows[0]).toMatchObject({ tab_type: 'percentage', service_item_id: 50, pct_basis: 'pct_collection', rate: 7.5 })
    })

    test('Per Employee warns when no expense item is marked as employee expense', async () => {
        const w = open({ expenseCategories: [{ id: 1, name: 'Premises', items: [{ id: 11, name: 'Rent' }] }] })
        await tab(w, 'Per Employee').trigger('click')
        expect(w.text()).toContain('No Employee Expense items configured')
        const ok = open()
        await tab(ok, 'Per Employee').trigger('click')
        expect(ok.text()).not.toContain('No Employee Expense items configured')
    })

    test('department and title multi-selects: choose, chip, remove, titles follow departments', async () => {
        const w = open({ savedRows: [fixed({ tab_type: 'per_employee', expense_item_id: 21, applied_department_ids: [], applied_title_ids: [] })] })
        await tab(w, 'Per Employee').trigger('click')
        expect(w.text()).toContain('All departments'); expect(w.text()).toContain('All titles')
        await w.findAll('span').find((d) => d.text() === 'All departments').trigger('click')
        const box = w.find('input[type=checkbox][value="100"]')
        await box.setValue(true)
        expect(w.text()).toContain('Sales')
        expect(w.text()).not.toContain('All departments')
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(body().rows[0].applied_department_ids).toEqual([100])
    })
})

describe('Expenses — Employee Bonus', () => {
    async function bonus(over = {}) { const w = open(over); await tab(w, 'Employee Bonus').trigger('click'); return w }
    const deptBtn = (w) => w.findAll('button').find((b) => b.text().includes('Sales') && b.text().includes('titles'))

    test('department list starts closed; click opens and closes; configured counter', async () => {
        const w = await bonus()
        expect(w.text()).toContain('0 / 2 configured')
        expect(w.text()).not.toContain('Fixed Bonus (months)')
        await deptBtn(w).trigger('click')
        expect(w.text()).toContain('Fixed Bonus (months)'); expect(w.text()).toContain('Rep'); expect(w.text()).toContain('Lead')
        await deptBtn(w).trigger('click')
        expect(w.text()).not.toContain('Fixed Bonus (months)')
    })

    test('fixed bonus months make a position configured and go into the payload; untouched ones do not', async () => {
        const w = await bonus()
        await deptBtn(w).trigger('click')
        await w.find('input[placeholder="0.00"]').setValue('1.5')
        expect(w.text()).toContain('1 / 2 configured')
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        const rows = body().rows.filter((r) => r.tab_type === 'employee_bonus')
        expect(rows).toHaveLength(1)
        expect(rows[0]).toMatchObject({ manpower_title_id: 1, manpower_department_id: 100, fixed_bonus_months: 1.5, title_name: 'Rep', department_name: 'Sales' })
    })

    test('the variable switch reveals basis / scope / business unit and is saved', async () => {
        const w = await bonus()
        await deptBtn(w).trigger('click')
        expect(w.text()).toContain('Off')
        await w.find('input.sr-only').setValue(true)
        expect(w.text()).toContain('Enabled')
        const selects = w.findAll('select')
        expect(selects[0].findAll('option').map((o) => o.text())).toEqual(['Revenues', 'Gross Profit', 'EBITDA', 'EBIT', 'EBT'])
        await selects[0].setValue('ebitda')
        await selects[1].setValue('business_unit')
        const bu = w.findAll('select')[2]
        expect(bu.findAll('option').map((o) => o.text()).join('|')).toContain('Giza')
        await bu.setValue('Giza')
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        const r = body().rows.find((x) => x.tab_type === 'employee_bonus')
        expect(r.variable_bonus_config).toMatchObject({ enabled: true, basis: 'ebitda', scope: 'business_unit', business_unit_name: 'Giza' })
    })

    test('company-wide pay months: pick months as chips, remove with ×, saved in bonus_payment', async () => {
        const w = await bonus()
        await w.findAll('span').find((d) => d.text() === '— select payment month(s) —').trigger('click')
        await w.find('input[type=checkbox][value="3"]').setValue(true)
        await w.find('input[type=checkbox][value="12"]').setValue(true)
        expect(w.text()).toContain('Mar'); expect(w.text()).toContain('Dec')
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(body().bonus_payment.fixed_months).toEqual([3, 12])
        expect(body().bonus_payment.variable_months).toEqual([])
    })

    test('no departments → message', async () => {
        const w = await bonus({ departments: [] })
        expect(w.text()).toContain('No')
    })

    test('Modified plan: closed months are not offered as pay months at all', async () => {
        const w = await bonus({ lockedMonths: [0, 1, 2] })
        await w.findAll('span').find((d) => d.text() === '— select payment month(s) —').trigger('click')
        expect(w.find('input[type=checkbox][value="1"]').exists()).toBe(false)
        expect(w.find('input[type=checkbox][value="3"]').exists()).toBe(false)
        expect(w.find('input[type=checkbox][value="4"]').exists()).toBe(true)
        expect(w.findAll('input[type=checkbox][value]').length).toBeGreaterThanOrEqual(9)
        expect(w.text()).toContain('The first 3 months are closed as actuals')
        expect(w.text()).toContain('not shown here')
    })
})

describe('Expenses — payment-terms pop-up', () => {
    const pay = (w) => w.findAll('button').find((b) => b.text().includes('Cash'))

    test('preset choice is stored and shown on the row', async () => {
        const w = open({ savedRows: [fixed()] })
        await pay(w).trigger('click')
        expect(document.body.textContent).toContain('When is this expense paid?')
        expect(document.body.textContent).toContain('paid in the same month')
        ;[...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Quarterly').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('every 3 months')
        bodyBtn('Apply').click(); await w.vm.$nextTick()
        expect(document.body.textContent).not.toContain('When is this expense paid?')
        expect(w.text()).toContain('Quarterly')
    })

    test('Cancel keeps the old terms', async () => {
        const w = open({ savedRows: [fixed()] })
        await pay(w).trigger('click')
        ;[...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Annually').click(); await w.vm.$nextTick()
        bodyBtn('Cancel').click(); await w.vm.$nextTick()
        expect(w.text()).toContain('Cash')
    })

    test('Custom needs three tranches adding to 100% before Apply is allowed', async () => {
        const w = open({ savedRows: [fixed()] })
        await pay(w).trigger('click')
        ;[...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Custom').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('Tranches sum to 0% (must equal 100%)')
        expect(bodyBtn('Apply').disabled).toBe(true)
        const pcts = [...document.body.querySelectorAll('input[max="100"]')]
        const put = async (i, v) => { pcts[i].value = v; pcts[i].dispatchEvent(new Event('input')); await w.vm.$nextTick() }
        await put(0, '50'); await put(1, '33')
        expect(document.body.textContent).toContain('Tranches sum to 83% (must equal 100%)')
        expect(bodyBtn('Apply').disabled).toBe(true)
        await put(2, '17')
        expect(document.body.textContent).toContain('Tranches sum to 100% ✓')
        expect(bodyBtn('Apply').disabled).toBe(false)
        bodyBtn('Apply').click(); await w.vm.$nextTick()
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(body().rows[0].payment_policy.preset).toBe('custom')
        expect(body().rows[0].payment_policy.tranches).toHaveLength(3)
    })
})

describe('Expenses — allocation pop-up', () => {
    const open_ = async (w) => { await w.find('button[title="Allocate to Business Units"]').trigger('click') }
    const mb = (t) => [...document.body.querySelectorAll('button')].find((b) => b.textContent.includes(t))

    test('equal split shows 50% each; By Revenue explains it is worked out at calculation', async () => {
        const w = open({ savedRows: [fixed()] })
        await open_(w)
        expect(document.body.textContent).toContain('Business Unit Allocation')
        expect(document.body.textContent).toContain('50.0%')
        expect(document.body.textContent).toContain('Equal split across all 2 business units')
        mb('By Revenue').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain("Split based on each BU's revenue share")
    })

    test('Custom % must add to 100 before Apply; applied choice shows on the row and is sent', async () => {
        const w = open({ savedRows: [fixed()] })
        await open_(w)
        mb('Custom %').click(); await w.vm.$nextTick()
        const inputs = [...document.body.querySelectorAll('.fixed input[type=number]')]
        inputs[0].value = '70'; inputs[0].dispatchEvent(new Event('input'))
        inputs[1].value = '20'; inputs[1].dispatchEvent(new Event('input')); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('(must = 100%)')
        expect(mb('Apply').disabled).toBe(true)
        inputs[1].value = '30'; inputs[1].dispatchEvent(new Event('input')); await w.vm.$nextTick()
        expect(mb('Apply').disabled).toBe(false)
        mb('Apply').click(); await w.vm.$nextTick()
        expect(w.text()).toContain('Custom %')
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(body().rows[0].allocation_config).toMatchObject({ method: 'custom', splits: { Cairo: 70, Giza: 30 } })
    })

    test('no business units → no allocation button on the row', () => {
        expect(open({ savedRows: [fixed()], businessUnits: [] }).text()).not.toContain('Equal Split')
    })
})

describe('Expenses — Save and Calculate', () => {
    test('Save Draft posts rows + bonus months to the expenses address', async () => {
        const w = open({ savedRows: [fixed()] })
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls[0][0]).toBe('/companies/7/plans/9/expenses')
        expect(body().rows[0]).toMatchObject({ tab_type: 'fixed_recurring', expense_item_id: 11, amount: 1000, frequency: 'monthly' })
        expect(body().rows[0]._id).toBeUndefined()
        expect(w.text()).toContain('Expenses saved.')
    })

    test('refused / network messages and busy text', async () => {
        const w = open({ savedRows: [fixed()] })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Pick a category' }) })
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Pick a category')
        fetchMock.mockRejectedValueOnce(new Error('x'))
        await top(w, 'Save Draft').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Network error.')
        let done; fetchMock.mockReturnValueOnce(new Promise((r) => { done = r }))
        await top(w, 'Save Draft').trigger('click')
        expect(w.text()).toContain('Saving…')
        expect(top(w, 'Calculate').attributes('disabled')).toBeDefined()
        done({ json: async () => ({ success: true }) }); await flushPromises()
    })

    test('Calculate alone does not save first, and shows the results', async () => {
        const w = open({ savedRows: [fixed()] })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: true, results: [{ month_index: 1, month: 'Jan', total_fixed_recurring: 1000, total_opex: 1000 }] }) })
        await w.findAll('button').find((b) => b.text().trim() === 'Calculate').trigger('click'); await flushPromises()
        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(fetchMock.mock.calls[0][0]).toBe('/companies/7/plans/9/expenses/calculate')
        expect(w.text()).toContain('Calculation complete.')
        expect(w.text()).toContain('Monthly Expense Schedule')
    })

    test('Save & Calculate does both, in that order', async () => {
        const w = open({ savedRows: [fixed()] })
        await top(w, 'Save & Calculate').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls.map((c) => c[0])).toEqual(['/companies/7/plans/9/expenses', '/companies/7/plans/9/expenses/calculate'])
    })
})

describe('Expenses — results table', () => {
    const res = () => [1, 2, 3].map((i) => ({ month_index: i, month: MONTHS[i - 1], total_percentage: 0, total_fixed_recurring: 1000, total_one_time: i === 1 ? 500 : 0, total_per_employee: 0, total_opex: 1000 + (i === 1 ? 500 : 0) }))

    test('only the expense types that have values get a line; totals add up', () => {
        const w = open({ savedResults: res() })
        const t = w.text()
        expect(t).toContain('Fixed Recurring'); expect(t).toContain('One-Time')
        expect(t).not.toContain('Variable (%)'); expect(t).not.toContain('Per-Employee')
        const opex = w.findAll('tr').find((r) => r.text().includes('Total OPEX')).text()
        expect(opex).toContain('3,500')
        expect(w.findAll('tr').find((r) => r.text().includes('Fixed Recurring') && r.text().includes('Total') === false).text()).toContain('3,000')
    })

    test('no results → no table', () => {
        expect(open().text()).not.toContain('Monthly Expense Schedule')
    })

    test('Modified plan: closed months have no column and the total covers the open months', () => {
        const all = open({ savedResults: res() })
        const w = open({ savedResults: res(), lockedMonths: [0, 1] })
        const heads = (x) => x.findAll('thead th').map((t) => t.text())
        expect(heads(all)).toContain('Jan')
        expect(heads(w)).not.toContain('Jan')
        expect(heads(w)).not.toContain('Feb')
        expect(heads(w)).toContain('Mar')
        expect(heads(w)).toContain('Remaining')
        expect(heads(all)).toContain('Total')
        expect(w.findAll('th.fv-locked-col').length).toBe(0)
    })
})
