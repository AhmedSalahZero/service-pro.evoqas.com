// ══════════════════════════════════════════════════════════════════
//  priorIncomeStatementPage.test.js
//
//  Last 12 Months Income Statement (Pages/FinancialPlan/PriorIncomeStatement.vue),
//  the optional form before Opening Balances:
//   - the 12 month headings, the lines, "Optional", saved badge
//   - Month by month / Whole period switch (figures are kept)
//   - computed lines follow the plan P&L formulas
//   - save: payload for both modes, message, errors
//   - remove: asks first, then deletes and clears
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))
vi.mock('axios', () => ({ default: { post: vi.fn(), delete: vi.fn() } }))

import axios from 'axios'
import Page from '../../resources/js/Pages/FinancialPlan/PriorIncomeStatement.vue'

const MONTHS = ['Jan 2025', 'Feb 2025', 'Mar 2025', 'Apr 2025', 'May 2025', 'Jun 2025', 'Jul 2025', 'Aug 2025', 'Sep 2025', 'Oct 2025', 'Nov 2025', 'Dec 2025']
const LINES = [
    { key: 'rev_si_1', label: 'Consulting — Audit', kind: 'revenue', service_item_id: 1 },
    { key: 'rev_other', label: 'Other Revenues (net of their costs)', kind: 'revenue' },
    { key: 'cos_manpower', label: 'Cost of Service — Manpower', kind: 'cost' },
    { key: 'cos_expenses', label: 'Cost of Service — Expenses', kind: 'cost' },
    { key: 'direct_expenses', label: 'Direct Customer Expenses', kind: 'cost' },
    { key: 'sm_manpower', label: 'Sales & Marketing — Manpower', kind: 'cost' },
    { key: 'sm_expenses', label: 'Sales & Marketing — Expenses', kind: 'cost' },
    { key: 'admin_manpower', label: 'Admin & General — Manpower', kind: 'cost' },
    { key: 'admin_expenses', label: 'Admin & General — Expenses', kind: 'cost' },
    { key: 'bonus', label: 'Employee Bonus', kind: 'cost' },
    { key: 'depreciation', label: 'Depreciation', kind: 'below' },
    { key: 'rou_amortization', label: 'ROU Assets Amortization', kind: 'below' },
    { key: 'other_income', label: 'Other Income (Dividends / (Loss))', kind: 'income' },
    { key: 'finance_costs', label: 'Finance Costs (Interest)', kind: 'below' },
    { key: 'income_tax', label: 'Corporate Income Tax', kind: 'below' },
]

let wrappers = []
function open(o = {}) {
    const w = mount(Page, {
        props: {
            company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', study_currency: 'EGP' },
            priorMonths: MONTHS, lines: LINES, saved: null, planNav: {}, ...o,
        },
        attachTo: document.body,
    })
    wrappers.push(w); return w
}
const norm = (t) => t.replace(/\s+/g, ' ').trim()
const row = (w, key) => w.find(`tr[data-row="${key}"]`)
const inputs = (w, key) => row(w, key).findAll('input')
const type = async (input, v) => { input.element.value = String(v); await input.trigger('change') }
const leave = async (input, v) => { await input.trigger('focus'); input.element.value = String(v); await input.trigger('blur') }
const calcCells = (w, id) => w.findAll(`tr[data-row="${id}"] td`).slice(1).map((c) => norm(c.text()))

beforeEach(() => { axios.post.mockReset(); axios.delete.mockReset(); axios.post.mockResolvedValue({ data: { success: true } }); axios.delete.mockResolvedValue({ data: { success: true } }) })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

describe('layout', () => {
    test('says it is optional and shows the twelve months before the plan', () => {
        const w = open()
        expect(w.text()).toContain('Optional')
        expect(w.text()).toContain('Jan 2025 – Dec 2025')
        const heads = w.findAll('thead th').map((h) => norm(h.text()))
        for (const m of MONTHS) expect(heads).toContain(m)
        expect(heads).toContain('Total')
    })

    test('one input row per line and a computed row per subtotal', () => {
        const w = open()
        for (const l of LINES) expect(row(w, l.key).exists()).toBe(true)
        for (const id of ['total_revenue', 'gross_profit', 'ebitda', 'ebit', 'ebt', 'net_income']) expect(row(w, id).exists()).toBe(true)
        expect(inputs(w, 'cos_manpower')).toHaveLength(12)
    })

    test('no saved badge before saving, no remove button', () => {
        const w = open()
        expect(w.find('[data-testid="saved-badge"]').exists()).toBe(false)
        expect(w.find('[data-testid="remove-btn"]').exists()).toBe(false)
    })

    test('a saved statement shows its badge, figures and notes', () => {
        const w = open({ saved: { mode: 'monthly', values: { cos_manpower: Array(12).fill(300) }, notes: 'Audited' } })
        expect(w.find('[data-testid="saved-badge"]').exists()).toBe(true)
        expect(w.find('[data-testid="remove-btn"]').exists()).toBe(true)
        expect(inputs(w, 'cos_manpower')[4].element.value).toBe('300')
        expect(w.find('[data-testid="notes"]').element.value).toBe('Audited')
    })

    test('a saved whole-period statement opens in whole-period mode', () => {
        const w = open({ saved: { mode: 'annual', values: { cos_manpower: 3600 }, notes: null } })
        expect(inputs(w, 'cos_manpower')).toHaveLength(1)
        expect(inputs(w, 'cos_manpower')[0].element.value).toBe('3,600')
    })
})

describe('computed lines', () => {
    test('follow the plan P&L formulas', async () => {
        const w = open({ saved: { mode: 'annual', notes: null, values: {
            rev_si_1: 10000, cos_manpower: 3000, admin_expenses: 1000, depreciation: 500, other_income: 200, finance_costs: 100, income_tax: 150,
        } } })
        expect(calcCells(w, 'total_revenue')[0]).toBe('10,000')
        expect(calcCells(w, 'gross_profit')[0]).toBe('7,000')
        expect(calcCells(w, 'ebitda')[0]).toBe('6,000')
        expect(calcCells(w, 'ebit')[0]).toBe('5,500')
        expect(calcCells(w, 'ebt')[0]).toBe('5,600')
        expect(calcCells(w, 'net_income')[0]).toBe('5,450')
    })

    test('typing a month updates the row total and the subtotals', async () => {
        const w = open()
        await type(inputs(w, 'rev_si_1')[0], 1000)
        await type(inputs(w, 'cos_manpower')[0], 400)
        expect(calcCells(w, 'gross_profit')[0]).toBe('600')
        expect(calcCells(w, 'gross_profit')[12]).toBe('600')       // Total column
        expect(calcCells(w, 'gross_profit')[1]).toBe('0')
    })

    test('negative results show in brackets', async () => {
        const w = open()
        await type(inputs(w, 'cos_manpower')[0], 250)
        expect(calcCells(w, 'gross_profit')[0]).toBe('(250)')
    })

    test('the three dots under a box copy that figure to every month after it', async () => {
        const w = open()
        await type(inputs(w, 'admin_expenses')[2], 80)
        await w.find('[data-testid="repeat-admin_expenses-2"]').trigger('click')
        const v = inputs(w, 'admin_expenses').map((i) => i.element.value)
        expect(v.slice(0, 2)).toEqual(['', ''])             // months before are untouched
        expect(v.slice(2)).toEqual(Array(10).fill('80'))   // this month and all after
    })

    test('there are dots under every month except the last, and none in whole-period mode', async () => {
        const w = open()
        const dots = w.findAll('[data-testid^="repeat-cos_manpower-"]')
        expect(dots).toHaveLength(11)
        expect(w.find('[data-testid="repeat-cos_manpower-11"]').exists()).toBe(false)
        await w.find('[data-testid="mode-annual"]').trigger('click')
        expect(w.findAll('[data-testid^="repeat-"]')).toHaveLength(0)
    })

    test('copying changes the row total and the subtotals', async () => {
        const w = open()
        await type(inputs(w, 'rev_si_1')[0], 1500000)
        await w.find('[data-testid="repeat-rev_si_1-0"]').trigger('click')
        expect(calcCells(w, 'total_revenue')[12]).toBe('18,000,000')
    })
})

describe('typing and formatting', () => {
    test('leaving a box shows the figure with thousands separators and no decimals', async () => {
        const w = open()
        const box = inputs(w, 'rev_si_1')[0]
        await leave(box, '1234567.89')
        expect(box.element.value).toBe('1,234,568')
    })

    test('commas typed by the user are accepted', async () => {
        const w = open()
        const box = inputs(w, 'rev_si_1')[1]
        await leave(box, '2,500,000')
        expect(box.element.value).toBe('2,500,000')
        expect(calcCells(w, 'total_revenue')[1]).toBe('2,500,000')
    })

    test('clicking into a box shows the plain number to edit', async () => {
        const w = open({ saved: { mode: 'monthly', notes: null, values: { cos_manpower: Array(12).fill(1500000) } } })
        const box = inputs(w, 'cos_manpower')[0]
        expect(box.element.value).toBe('1,500,000')
        await box.trigger('focus')
        expect(box.element.value).toBe('1500000')
    })

    test('text or an empty box counts as zero and shows empty', async () => {
        const w = open()
        const box = inputs(w, 'cos_manpower')[0]
        await leave(box, 'abc')
        expect(box.element.value).toBe('')
        expect(calcCells(w, 'gross_profit')[0]).toBe('0')
    })

    test('a negative figure keeps its sign', async () => {
        const w = open()
        const box = inputs(w, 'other_income')[0]
        await leave(box, '-12000')
        expect(box.element.value).toBe('-12,000')
    })

    test('the boxes use a small monospace type so millions fit', () => {
        const style = inputs(open(), 'cos_manpower')[0].attributes('style')
        expect(style).toContain('font-size: 12px')
        expect(style).toContain('monospace')
    })

    test('what is saved is the whole-number figure', async () => {
        const w = open()
        await leave(inputs(w, 'rev_si_1')[0], '1,234,567.6')
        await w.find('[data-testid="save-btn"]').trigger('click')
        await flushPromises()
        expect(axios.post.mock.calls[0][1].values.rev_si_1[0]).toBe(1234568)
    })
})

describe('Month by month / Whole period', () => {
    test('months add up into one figure', async () => {
        const w = open({ saved: { mode: 'monthly', notes: null, values: { cos_manpower: Array(12).fill(100) } } })
        await w.find('[data-testid="mode-annual"]').trigger('click')
        expect(inputs(w, 'cos_manpower')).toHaveLength(1)
        expect(inputs(w, 'cos_manpower')[0].element.value).toBe('1,200')
    })

    test('one figure is spread evenly over the months', async () => {
        const w = open({ saved: { mode: 'annual', notes: null, values: { cos_manpower: 1200 } } })
        await w.find('[data-testid="mode-monthly"]').trigger('click')
        expect(inputs(w, 'cos_manpower')).toHaveLength(12)
        expect(inputs(w, 'cos_manpower')[11].element.value).toBe('100')
    })
})

describe('save', () => {
    test('month by month sends twelve numbers per line', async () => {
        const w = open()
        await type(inputs(w, 'rev_si_1')[2], 500)
        await w.find('[data-testid="notes"]').setValue('Mgmt accounts')
        await w.find('[data-testid="save-btn"]').trigger('click')
        await flushPromises()

        const [url, body] = axios.post.mock.calls[0]
        expect(url).toBe('/companies/7/plans/9/prior-income-statement')
        expect(body.mode).toBe('monthly')
        expect(body.values.rev_si_1).toHaveLength(12)
        expect(body.values.rev_si_1[2]).toBe(500)
        expect(body.notes).toBe('Mgmt accounts')
        expect(w.find('[data-testid="saved-badge"]').exists()).toBe(true)
        expect(w.find('[data-testid="message"]').text()).toContain('Saved')
    })

    test('whole period sends one number per line', async () => {
        const w = open()
        await w.find('[data-testid="mode-annual"]').trigger('click')
        await type(inputs(w, 'cos_manpower')[0], 3600)
        await w.find('[data-testid="save-btn"]').trigger('click')
        await flushPromises()

        const body = axios.post.mock.calls[0][1]
        expect(body.mode).toBe('annual')
        expect(body.values.cos_manpower).toBe(3600)
    })

    test('a refused save shows the server message and no saved badge', async () => {
        axios.post.mockRejectedValueOnce({ response: { data: { message: 'The values are not valid.' } } })
        const w = open()
        await w.find('[data-testid="save-btn"]').trigger('click')
        await flushPromises()

        expect(w.find('[data-testid="message"]').text()).toContain('not valid')
        expect(w.find('[data-testid="saved-badge"]').exists()).toBe(false)
    })
})

describe('remove', () => {
    const saved = { mode: 'monthly', notes: 'x', values: { cos_manpower: Array(12).fill(100) } }

    test('asks first and does nothing on No', async () => {
        const w = open({ saved })
        await w.find('[data-testid="remove-btn"]').trigger('click')
        expect(w.find('[data-testid="remove-confirm"]').exists()).toBe(true)
        await w.find('[data-testid="remove-no"]').trigger('click')
        expect(axios.delete).not.toHaveBeenCalled()
        expect(w.find('[data-testid="remove-confirm"]').exists()).toBe(false)
    })

    test('Yes deletes and clears the figures', async () => {
        const w = open({ saved })
        await w.find('[data-testid="remove-btn"]').trigger('click')
        await w.find('[data-testid="remove-yes"]').trigger('click')
        await flushPromises()

        expect(axios.delete).toHaveBeenCalledWith('/companies/7/plans/9/prior-income-statement')
        expect(w.find('[data-testid="saved-badge"]').exists()).toBe(false)
        expect(inputs(w, 'cos_manpower')[0].element.value).toBe('')
    })
})
