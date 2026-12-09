// ══════════════════════════════════════════════════════════════════
//  enterActualsPage.test.js
//
//  Enter Actuals (Pages/FinancialPlan/EnterActuals.vue):
//   - header: basis badge, "Actuals Saved", flash, back link
//   - tabs (P&L / Cash Flow / Balance Sheet) and Monthly / Annual view
//   - revenue grid by service and by customer (groups, new customers)
//   - typing, "repeat right", annual totals
//   - the P&L is calculated from what is typed (gross profit … net income)
//   - cash totals, balance-sheet totals and the Balanced / Off check
//   - Save: address, payload (revenue + sections with their ids), "Saving…"
//   - Excel template download and import (progress steps, messages)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

import axios from 'axios'
import Page from '../../resources/js/Pages/FinancialPlan/EnterActuals.vue'
import { route, router } from './_pageHelpers.js'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const m12 = (v = 0) => Array(12).fill(v)
const rev = (v = 0) => Array.from({ length: 12 }, () => ({ quantity: 0, value: v }))

const CASH = ['cash_collections', 'ob_ar_collected', 'nr_collected', 'other_rev_cash', 'lt_dividends_received', 'lt_settlement_received',
    'fa_loan_drawn', 'oda_drawdown', 'extra_equity', 'net_salary_paid', 'bonus_paid', 'expenses_paid', 'other_rev_cost_paid',
    'salary_tax_paid', 'social_ins_paid', 'vat_paid', 'corp_tax_paid', 'fa_payment', 'fa_loan_principal', 'fa_loan_interest',
    'oda_settlement', 'oda_interest', 'ap_paid', 'np_paid', 'lease_rent_paid', 'lease_interest', 'other_creditors_paid',
    'ob_loans_paid', 'ob_other_lt_paid', 'lt_dividends']
const BS = ['lt_investments', 'rou_assets', 'other_lt_assets', 'net_fa', 'ar', 'wht_rec', 'notes_receivable', 'other_debtors', 'cash',
    'fa_loan', 'oda', 'lease_liability', 'other_lt', 'deferred_rev', 'ap', 'notes_payable', 'vat_payable', 'salary_tax_pay',
    'soc_ins_pay', 'corp_tax_pay', 'other_creditors', 'opening_equity', 'extra_equity', 'retained']
const cashRows = () => CASH.map((k) => ({ entity_key: 'cash_' + k, label: k, months: m12() }))
const bsRows = () => BS.map((k) => ({ entity_key: 'bs_' + k, label: k, bs_section: 'x', months: m12() }))

const byService = () => [
    { type: 'service_item', service_item_id: 1, category_name: 'Assurance', service_item_name: 'Audit', months: rev() },
    { type: 'service_item', service_item_id: 2, category_name: null, service_item_name: 'Tax', months: rev() },
]
const byCustomer = () => [
    { type: 'service_header', service_item_id: 1, category_name: 'Assurance', service_item_name: 'Audit' },
    { type: 'customer', customer_id: 11, customer_name: 'Nile Co', service_item_id: 1, months: rev() },
    { type: 'customer', customer_id: 12, customer_name: 'Delta Co', service_item_id: 1, months: rev() },
    { type: 'service_header', is_new_customer_header: true, slot: 1 },
    { type: 'customer', customer_id: null, customer_name: null, service_item_id: 1, is_new_customer: true, new_customer_slot: 1, new_customer_name: null, months: rev() },
]

const base = () => ({
    company: { id: 7, name: 'Acme' },
    plan: { id: 9, name: 'Plan 2026', plan_basis: 'by_service', has_actuals: false, study_currency: 'EGP', corporate_tax_rate: 22.5 },
    monthLabels: MONTHS, planNav: {},
    revenueRows: byService(),
    manpowerRows: [
        { entity_key: 'mp_cos', label: 'Delivery team', cost_center: 'cost_of_service', months: m12() },
        { entity_key: 'mp_sales', label: 'Sales team', cost_center: 'sales_marketing', months: m12() },
        { entity_key: 'mp_admin', label: 'Admin team', cost_center: 'admin_general', months: m12() },
    ],
    expenseRows: [
        { entity_key: 'exp_1', label: 'Rent', cost_center: 'admin_general', tab_type: 'fixed_recurring', months: m12() },
        { entity_key: 'exp_2', label: 'Travel', cost_center: 'cost_of_service', tab_type: 'variable', months: m12() },
        { entity_key: 'exp_3', label: 'Ads', cost_center: 'sales_marketing', tab_type: 'variable', months: m12() },
        { entity_key: 'income_tax', label: 'Corporate Income Tax', cost_center: 'income_tax', months: m12() },
    ],
    otherRevRows: [{ entity_key: 'orev_5', label: 'Mgmt fee', months: m12() }],
    otherRevCostRows: [{ entity_key: 'orev_cost_6', label: 'Commission', cost_center: 'cost_of_service', months: m12() }],
    bonusRows: [{ entity_key: 'bonus_1', label: 'Bonus', department_name: 'Audit', title_name: 'Senior', months: m12() }],
    cashRows: cashRows(), bsRows: bsRows(),
    hasRouAssets: true, hasLeases: true,
})

let wrappers = []
function open(over = {}, flash = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), ...over }, global: { mocks: { route, $page: { props: { flash } } } }, attachTo: document.body })
    wrappers.push(w); return w
}
const customerPlan = () => ({ ...base().plan, plan_basis: 'by_customer' })

const clean = (t) => t.replace('(estimated tax per month during the year; replace with the real tax at year end)', '').trim()
const rowOf = (w, label) => w.findAll('tr').find((r) => r.find('td').exists() && clean(r.find('td').text()) === label)
const groupRow = (w, label) => w.findAll('tr').find((r) => r.find('td').exists() && r.find('td').text().includes(label) && /[▾▸]/.test(r.find('td').text()))
const cell = (w, label, i) => rowOf(w, label).findAll('td')[i + 1].text()        // i = month 0..11 ; 12 = annual
const inputs = (w, label) => rowOf(w, label).findAll('input[type=number]')
async function put(w, label, idx, val) {
    const input = inputs(w, label)[idx]
    input.element.value = String(val)
    await input.trigger('change')
}
const dots = (w, label, idx) => rowOf(w, label).findAll('button').filter((b) => b.text() === '···')[idx]
const btn = (w, t) => w.findAll('button').find((b) => b.text().includes(t))
const panel = (w, startsWith) => {          // the box that holds the heading AND the table
    let e = w.findAll('p').find((p) => p.text().startsWith(startsWith)).element
    while (e && !e.querySelector('table')) e = e.parentElement
    return e
}
const sections = () => router.post.mock.calls[0][1].sections
const section = (key) => sections().find((s) => s.entity_key === key)

beforeEach(() => { router.post.mockClear(); router.reload.mockClear(); axios.get.mockReset(); axios.post.mockReset() })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

describe('Enter actuals — header', () => {
    test('shows the plan basis, company, plan and currency', () => {
        const w = open()
        expect(w.text()).toContain('By Service')
        expect(w.text()).toContain('Acme · Plan 2026 · EGP')
        expect(open({ plan: customerPlan() }).text()).toContain('By Customer')
    })

    test('"Actuals Saved" appears only once actuals exist', () => {
        expect(open().text()).not.toContain('Actuals Saved')
        expect(open({ plan: { ...base().plan, has_actuals: true } }).text()).toContain('Actuals Saved')
    })

    test('a success message from the server is shown', () => {
        expect(open({}, { success: 'Actuals saved.' }).text()).toContain('✓ Actuals saved.')
        expect(open().text()).not.toContain('Actuals saved.')
    })

    test('the back link goes to the opening balances of this plan', () => {
        const a = open().findAll('a').find((x) => x.text().includes('Opening Balances'))
        expect(a.attributes('href')).toBe('/companies/7/plans/9/opening-balance')
    })
})

describe('Enter actuals — tabs and view', () => {
    test('P&L shows first; the other two tabs switch the panel', async () => {
        const w = open()
        const pl = () => panel(w, 'Income Statement').style.display
        const cf = () => panel(w, 'Cash Flow Statement').style.display
        const bs = () => panel(w, 'Balance Sheet — Actuals').style.display
        expect([pl(), cf(), bs()]).toEqual(['', 'none', 'none'])
        await btn(w, 'Cash Flow').trigger('click')
        expect([pl(), cf(), bs()]).toEqual(['none', '', 'none'])
        await btn(w, 'Balance Sheet').trigger('click')
        expect([pl(), cf(), bs()]).toEqual(['none', 'none', ''])
        await btn(w, 'P&L').trigger('click')
        expect([pl(), cf(), bs()]).toEqual(['', 'none', 'none'])
    })

    test('Monthly: twelve month columns plus Annual', () => {
        const w = open()
        const heads = panel(w, 'Income Statement').querySelectorAll('thead th')
        expect([...heads].map((h) => h.textContent.trim())).toEqual(['Line Item', ...MONTHS, 'Annual'])
    })

    test('Annual: one "Annual Total" column and no month inputs', async () => {
        const w = open()
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        const p = panel(w, 'Income Statement')
        expect([...p.querySelectorAll('thead th')].map((h) => h.textContent.trim())).toEqual(['Line Item', 'Annual Total'])
        expect(p.querySelectorAll('input[type=number]').length).toBe(0)
        expect(w.text()).toContain('Annual view')
        await w.findAll('button').find((b) => b.text() === 'Monthly').trigger('click')
        expect(p.querySelectorAll('input[type=number]').length).toBeGreaterThan(0)
    })

    test('the annual view shows the totals of the numbers typed in the monthly view', async () => {
        const w = open()
        await put(w, 'Assurance — Audit', 0, 100)
        await put(w, 'Assurance — Audit', 5, 50)
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(rowOf(w, 'Assurance — Audit').findAll('td')[1].text()).toBe('150')
        expect(rowOf(w, 'Net Revenue').findAll('td')[1].text()).toBe('150')
    })
})

describe('Enter actuals — revenue by service', () => {
    test('each service item is a row (category — name), with 12 inputs', () => {
        const w = open()
        expect(rowOf(w, 'Assurance — Audit')).toBeTruthy()
        expect(rowOf(w, 'Tax')).toBeTruthy()          // no category → name only
        expect(inputs(w, 'Tax').length).toBe(12)
    })

    test('typing a month updates the row total, Net Revenue and Total Revenue', async () => {
        const w = open()
        await put(w, 'Assurance — Audit', 0, 1000)
        await put(w, 'Tax', 0, 500)
        expect(cell(w, 'Assurance — Audit', 12)).toBe('1,000')
        expect(cell(w, 'Net Revenue', 0)).toBe('1,500')
        expect(cell(w, 'Net Revenue', 1)).toBe('0')
        expect(cell(w, 'Total Revenue', 0)).toBe('1,500')
        expect(cell(w, 'Net Revenue', 12)).toBe('1,500')
    })

    test('text or a blank counts as zero', async () => {
        const w = open()
        await put(w, 'Tax', 2, 40)
        await put(w, 'Tax', 2, 'abc')
        expect(cell(w, 'Net Revenue', 2)).toBe('0')
        await put(w, 'Tax', 3, 7)
        await put(w, 'Tax', 3, '')
        expect(cell(w, 'Net Revenue', 3)).toBe('0')
    })

    test('decimals are kept in the total (shown rounded)', async () => {
        const w = open()
        await put(w, 'Tax', 0, 10.5)
        await put(w, 'Tax', 1, 10.4)
        expect(cell(w, 'Tax', 12)).toBe('21')          // 20.9 shown without decimals
        w.findAll('button').find((b) => b.text().includes('Save')).trigger('click')
        expect(router.post.mock.calls[0][1].revenue[1].months[0].value).toBe(10.5)
    })

    test('existing figures are shown when the page opens', () => {
        const rows = byService(); rows[0].months[4].value = 250
        const w = open({ revenueRows: rows })
        expect(inputs(w, 'Assurance — Audit')[4].element.value).toBe('250')
        expect(cell(w, 'Net Revenue', 4)).toBe('250')
    })

    test('the repeat button copies a month to all later months only', async () => {
        const w = open()
        await put(w, 'Tax', 0, 5)
        await put(w, 'Tax', 2, 100)
        await dots(w, 'Tax', 2).trigger('click')
        const v = inputs(w, 'Tax').map((i) => i.element.value)
        expect(v.slice(0, 3)).toEqual(['5', '0', '100'])
        expect(v.slice(3)).toEqual(Array(9).fill('100'))
        expect(cell(w, 'Tax', 12)).toBe('1,005')
    })

    test('repeating the last month changes nothing', async () => {
        const w = open()
        await put(w, 'Tax', 11, 9)
        await put(w, 'Tax', 10, 3)
        await dots(w, 'Tax', 11).trigger('click')
        expect(cell(w, 'Tax', 12)).toBe('12')
    })
})

describe('Enter actuals — months that have not ended', () => {
    const jan2nov = Array.from({ length: 11 }, (_, i) => i)

    test('inputs of a month that has not ended are disabled and a notice names them', () => {
        const w = open({ openMonths: jan2nov })
        const v = inputs(w, 'Tax')
        expect(v.slice(0, 11).every((i) => !i.element.disabled)).toBe(true)
        expect(v[11].element.disabled).toBe(true)
        expect(w.find('[data-test="months-not-ended"]').text()).toContain('Dec')
    })

    test('typing in a locked month changes nothing, and repeat-right skips it', async () => {
        const w = open({ openMonths: jan2nov })
        await put(w, 'Tax', 9, 50)
        await dots(w, 'Tax', 9).trigger('click')
        const v = inputs(w, 'Tax').map((i) => i.element.value)
        expect(v.slice(9, 11)).toEqual(['50', '50'])
        expect(v[11]).toBe('0')
    })

    test('no openMonths prop (older pages) keeps every month open', () => {
        const w = open()
        expect(inputs(w, 'Tax').every((i) => !i.element.disabled)).toBe(true)
        expect(w.find('[data-test="months-not-ended"]').exists()).toBe(false)
    })
})

describe('Enter actuals — revenue by customer', () => {
    const open2 = () => open({ plan: customerPlan(), revenueRows: byCustomer() })

    test('a group per service item, its customers beneath, and a New Customer slot', () => {
        const w = open2()
        expect(groupRow(w, 'Assurance — Audit')).toBeTruthy()
        expect(rowOf(w, 'Nile Co')).toBeTruthy()
        expect(rowOf(w, 'Delta Co')).toBeTruthy()
        expect(w.text()).toContain('✦ New Customer 1')
        expect(rowOf(w, 'New Customer 1')).toBeTruthy()
    })

    test('the group row shows the sum of its customers', async () => {
        const w = open2()
        await put(w, 'Nile Co', 0, 300)
        await put(w, 'Delta Co', 0, 200)
        await put(w, 'New Customer 1', 0, 50)
        const g = groupRow(w, 'Assurance — Audit').findAll('td')
        expect(g[1].text()).toBe('550')
        expect(g[13].text()).toBe('550')
        expect(cell(w, 'Net Revenue', 0)).toBe('550')
        expect(cell(w, 'Nile Co', 12)).toBe('300')
    })

    test('clicking a group hides / shows its customers (▾ / ▸)', async () => {
        const w = open2()
        expect(groupRow(w, 'Assurance — Audit').text()).toContain('▾')
        await groupRow(w, 'Assurance — Audit').trigger('click')
        expect(groupRow(w, 'Assurance — Audit').text()).toContain('▸')
        expect(rowOf(w, 'Nile Co')).toBeUndefined()
        await groupRow(w, 'Assurance — Audit').trigger('click')
        expect(rowOf(w, 'Nile Co')).toBeTruthy()
    })

    test('a hidden customer keeps its numbers in the totals', async () => {
        const w = open2()
        await put(w, 'Nile Co', 1, 90)
        await groupRow(w, 'Assurance — Audit').trigger('click')
        expect(groupRow(w, 'Assurance — Audit').findAll('td')[2].text()).toBe('90')
        expect(cell(w, 'Net Revenue', 1)).toBe('90')
    })

    test('"Expand All" shows every customer even in a closed group', async () => {
        const w = open2()
        await groupRow(w, 'Assurance — Audit').trigger('click')
        expect(rowOf(w, 'Nile Co')).toBeUndefined()
        expect(btn(w, 'Expand All')).toBeTruthy()
        await btn(w, 'Expand All').trigger('click')
        expect(rowOf(w, 'Nile Co')).toBeTruthy()
        expect(btn(w, 'Collapse All')).toBeTruthy()
        expect(btn(w, 'Expand All')).toBeUndefined()
    })

    test('the arrow on a cost group hides and shows its rows', async () => {
        const w = open2()
        expect(rowOf(w, 'Rent')).toBeTruthy(); expect(rowOf(w, 'Travel')).toBeTruthy()
        await groupRow(w, 'Cost of Service').trigger('click')
        expect(groupRow(w, 'Cost of Service').text()).toContain('▸')
        expect(rowOf(w, 'Travel')).toBeUndefined()
        expect(rowOf(w, '👥 Delivery team')).toBeUndefined()
        expect(rowOf(w, 'Rent')).toBeTruthy()          // other groups stay open
        await groupRow(w, 'Cost of Service').trigger('click')
        expect(rowOf(w, 'Travel')).toBeTruthy()
    })

    test('"Collapse All" closes every group, and the arrows work again afterwards', async () => {
        const w = open2()
        await btn(w, 'Expand All')
        expect(btn(w, 'Collapse All')).toBeTruthy()
        await btn(w, 'Collapse All').trigger('click')
        expect(rowOf(w, 'Nile Co')).toBeUndefined()
        expect(rowOf(w, 'Travel')).toBeUndefined()
        expect(btn(w, 'Expand All')).toBeTruthy()
        await groupRow(w, 'Cost of Service').trigger('click')
        expect(rowOf(w, 'Travel')).toBeTruthy()
    })

    test('only the new-customer slot has a name box, empty at first', () => {
        const w = open2()
        expect(rowOf(w, 'Nile Co').find('input[type=text], input:not([type])').exists()).toBe(false)
        const name = rowOf(w, 'New Customer 1').find('input:not([type=number])')
        expect(name.attributes('placeholder')).toBe('Assign name…')
        expect(name.element.value).toBe('')
    })

    test('a name saved earlier is filled in', () => {
        const rows = byCustomer(); rows[4].new_customer_name = 'Giza Ltd'
        const w = open({ plan: customerPlan(), revenueRows: rows })
        expect(rowOf(w, 'New Customer 1').find('input:not([type=number])').element.value).toBe('Giza Ltd')
    })

    test('repeat works inside a customer row', async () => {
        const w = open2()
        await put(w, 'Delta Co', 8, 6)
        await dots(w, 'Delta Co', 8).trigger('click')
        expect(cell(w, 'Delta Co', 12)).toBe('24')
    })

    test('Save sends customers (not headers) with the typed name for the new one', async () => {
        const w = open2()
        await rowOf(w, 'New Customer 1').find('input:not([type=number])').setValue('Giza Ltd')
        await put(w, 'Nile Co', 0, 10)
        await btn(w, 'Save Actuals').trigger('click')
        const r = router.post.mock.calls[0][1].revenue
        expect(r.length).toBe(3)
        expect(r[0]).toMatchObject({ customer_id: 11, service_item_id: 1, is_new_customer: false, new_customer_slot: 0, new_customer_name: null })
        expect(r[0].months[0]).toEqual({ quantity: 0, value: 10 })
        expect(r[2]).toMatchObject({ customer_id: null, is_new_customer: true, new_customer_slot: 1, new_customer_name: 'Giza Ltd' })
    })

    test('a new customer left unnamed is sent with name null', async () => {
        const w = open2()
        await btn(w, 'Save Actuals').trigger('click')
        expect(router.post.mock.calls[0][1].revenue[2].new_customer_name).toBeNull()
    })

    test('a name saved earlier is sent back unchanged', async () => {
        const rows = byCustomer(); rows[4].new_customer_name = 'Giza Ltd'
        const w = open({ plan: customerPlan(), revenueRows: rows })
        await btn(w, 'Save Actuals').trigger('click')
        expect(router.post.mock.calls[0][1].revenue[2].new_customer_name).toBe('Giza Ltd')
    })
})

describe('Enter actuals — the P&L is calculated from what is typed', () => {
    async function fill(w) {
        await put(w, 'Assurance — Audit', 0, 1000)
        await put(w, 'Tax', 0, 500)
        await put(w, 'Mgmt fee', 0, 200)
        await put(w, '👥 Delivery team', 0, 300)
        await put(w, 'Travel', 0, 100)
        await put(w, '📦 Commission', 0, 50)
        await put(w, '👥 Sales team', 0, 100)
        await put(w, 'Ads', 0, 50)
        await put(w, '👥 Admin team', 0, 80)
        await put(w, 'Rent', 0, 20)
        await put(w, 'Audit — Senior', 0, 40)
    }

    test('revenue → gross profit → EBITDA', async () => {
        const w = open()
        await fill(w)
        expect(cell(w, 'Total Other Revenue', 0)).toBe('200')
        expect(cell(w, 'Total Revenue', 0)).toBe('1,700')
        expect(cell(w, 'Total Cost of Service', 0)).toBe('450')      // 300 + 100 + 50
        expect(cell(w, 'GROSS PROFIT', 0)).toBe('1,250')
        expect(cell(w, 'Total Sales & Marketing', 0)).toBe('150')
        expect(cell(w, 'Total Admin & General', 0)).toBe('100')
        expect(cell(w, 'Total Employee Bonus', 0)).toBe('40')
        expect(cell(w, 'EBITDA', 0)).toBe('960')                      // 1250 − 150 − 100 − 40
        expect(cell(w, 'EBIT', 0)).toBe('960')
    })

    test('group headers show their own totals', async () => {
        const w = open()
        await fill(w)
        expect(groupRow(w, 'Cost of Service').findAll('td')[1].text()).toBe('450')
        expect(groupRow(w, 'Sales & Marketing Expenses').findAll('td')[1].text()).toBe('150')
        expect(groupRow(w, 'Admin & General Expenses').findAll('td')[1].text()).toBe('100')
        expect(groupRow(w, 'Employee Bonus').findAll('td')[1].text()).toBe('40')
    })

    test('below EBIT: ROU amortization, dividends and interest reach EBT and net income', async () => {
        const w = open()
        await fill(w)
        await put(w, 'ROU Assets Amortization', 0, 10)
        await put(w, 'LT Investment Dividends / (Loss)', 0, 25)
        await put(w, 'FA Loan Interest', 0, 5)
        await put(w, 'ODA Interest Expense', 0, 3)
        await put(w, 'Lease Interest Expense (IFRS 16)', 0, 2)
        expect(cell(w, 'EBIT', 0)).toBe('960')
        expect(cell(w, 'Earnings Before Tax (EBT)', 0)).toBe('965')   // 960 − 10 + 25 − 10
        await put(w, 'Corporate Income Tax (22.5%)', 0, 100)
        expect(cell(w, 'Net Income (After Tax)', 0)).toBe('865')
        expect(cell(w, 'Net Income (After Tax)', 12)).toBe('865')
    })

    test('a loss shows in brackets', async () => {
        const w = open()
        await put(w, '👥 Admin team', 0, 80)
        expect(cell(w, 'EBITDA', 0)).toBe('(80)')
        expect(cell(w, 'Net Income (After Tax)', 0)).toBe('(80)')
    })

    test('the tax row carries the plan tax rate and a saved tax is filled in', () => {
        const p = base()
        p.expenseRows[3].months = m12(0).map((_, i) => (i === 3 ? 77 : 0))
        const w = open({ expenseRows: p.expenseRows })
        expect(inputs(w, 'Corporate Income Tax (22.5%)')[3].element.value).toBe('77')
        expect(cell(w, 'Net Income (After Tax)', 3)).toBe('(77)')
    })

    test('the tax row is not also listed among the expenses', () => {
        const w = open()
        expect(rowOf(w, 'Corporate Income Tax')).toBeUndefined()
    })

    test('manpower, expense and bonus rows repeat right', async () => {
        const w = open()
        await put(w, 'Rent', 1, 20)
        await dots(w, 'Rent', 1).trigger('click')
        expect(cell(w, 'Rent', 12)).toBe('220')
        expect(cell(w, 'Total Admin & General', 11)).toBe('20')
    })

    test('rows without data stay at zero', () => {
        const w = open()
        expect(cell(w, 'GROSS PROFIT', 5)).toBe('0')
        expect(cell(w, 'Net Income (After Tax)', 12)).toBe('0')
    })

    test('no Other Revenues block and no bonus block when there are none', () => {
        const w = open({ otherRevRows: [], bonusRows: [] })
        expect(w.text()).not.toContain('Total Other Revenue')
        expect(w.text()).not.toContain('Total Employee Bonus')
        expect(cell(w, 'Total Revenue', 0)).toBe('0')
    })
})

describe('Enter actuals — cash flow', () => {
    test('inflows, outflows and net cash', async () => {
        const w = open()
        await put(w, 'Cash Collected from Services', 0, 1000)
        await put(w, 'ODA / Overdraft Drawdown', 0, 200)
        await put(w, 'Net Salary Payment', 0, 300)
        await put(w, 'Operating Expenses Paid', 0, 100)
        await put(w, 'Employee Bonus Payment', 0, 50)
        expect(cell(w, 'Total Cash Inflows', 0)).toBe('1,200')
        expect(cell(w, 'Total Cash Outflows', 0)).toBe('450')
        expect(cell(w, 'Net Cash Movement', 0)).toBe('750')
        expect(cell(w, 'Net Cash Movement', 12)).toBe('750')
    })

    test('net cash can be negative', async () => {
        const w = open()
        await put(w, 'VAT Payment', 4, 90)
        expect(cell(w, 'Net Cash Movement', 4)).toBe('(90)')
    })

    test('every cash line is counted', async () => {
        const w = open()
        const inflow = ['Cash Collected from Services', 'AR Collection — Opening Balance', 'Notes Receivable — Opening Balance', 'Other Revenue Cash Collected',
            'Dividends from LT Investments', 'LT Investment Settlement Proceeds', 'Loan Withdrawal — Fixed Assets', 'ODA / Overdraft Drawdown', 'Extra Equity Injection']
        for (const l of inflow) await put(w, l, 0, 1)
        expect(cell(w, 'Total Cash Inflows', 0)).toBe('9')
        const outflow = ['Net Salary Payment', 'Employee Bonus Payment', 'Operating Expenses Paid', 'Other Revenue Cost Payments', 'Salary Taxes Payment',
            'Social Insurance Payment', 'VAT Payment', 'Corporate Tax Payment', 'Fixed Assets — Supplier Payment', 'FA Loan — Principal Installment',
            'FA Loan — Interest Payment', 'ODA Settlement', 'ODA Interest Payment', 'Accounts Payable — Opening Balance', 'Notes Payable — Opening Balance',
            'Lease Rent Payments (IFRS 16)', 'Lease Interest Payment (IFRS 16)', 'Other Creditors — Opening Balance', 'Loan Installment — Opening Balance',
            'Other LT Liabilities — Opening Balance']
        for (const l of outflow) await put(w, l, 0, 1)
        expect(cell(w, 'Total Cash Outflows', 0)).toBe('20')
        expect(cell(w, 'Net Cash Movement', 0)).toBe('(11)')
    })

    test('interest typed on the P&L is the same figure as on the cash tab', async () => {
        const w = open()
        await put(w, 'FA Loan Interest', 2, 12)
        expect(inputs(w, 'FA Loan — Interest Payment')[2].element.value).toBe('12')
        expect(cell(w, 'Total Cash Outflows', 2)).toBe('12')
        await put(w, 'Lease Interest Payment (IFRS 16)', 2, 3)
        expect(inputs(w, 'Lease Interest Expense (IFRS 16)')[2].element.value).toBe('3')
        expect(cell(w, 'Earnings Before Tax (EBT)', 2)).toBe('(15)')
    })

    test('repeat right on a cash line', async () => {
        const w = open()
        await put(w, 'VAT Payment', 9, 4)
        await dots(w, 'VAT Payment', 9).trigger('click')
        expect(cell(w, 'VAT Payment', 12)).toBe('12')
    })

    test('dividends typed on the P&L are the saved dividends figure', async () => {
        const p = base()
        p.cashRows.find((r) => r.entity_key === 'cash_lt_dividends').months = m12().map((_, i) => (i === 1 ? 8 : 0))
        const w = open({ cashRows: p.cashRows })
        expect(inputs(w, 'LT Investment Dividends / (Loss)')[1].element.value).toBe('8')
        expect(cell(w, 'Earnings Before Tax (EBT)', 1)).toBe('8')
    })
})

describe('Enter actuals — balance sheet', () => {
    test('totals and the check: all zeros is balanced', () => {
        const w = open()
        expect(cell(w, 'Total Assets', 0)).toBe('0')
        expect(cell(w, 'Balance Check', 0)).toBe('✓')
        expect(cell(w, 'Balance Check', 12)).toBe('✓ Balanced')
    })

    test('assets, liabilities, equity and their totals', async () => {
        const w = open()
        await put(w, 'cash', 11, 500)
        await put(w, 'ar', 11, 300)
        await put(w, 'ap', 11, 200)
        await put(w, 'opening_equity', 11, 500)
        await put(w, 'Profit of the Period (Net Income)', 11, 100)
        expect(cell(w, 'Total Assets', 11)).toBe('800')
        expect(cell(w, 'Total Liabilities', 11)).toBe('200')
        expect(cell(w, 'Total Equity', 11)).toBe('600')
        expect(cell(w, 'Total Liabilities + Equity', 11)).toBe('800')
        expect(cell(w, 'Balance Check', 11)).toBe('✓')
        expect(cell(w, 'Balance Check', 12)).toBe('✓ Balanced')
        expect(cell(w, 'Total Assets', 12)).toBe('800')           // annual column = December
    })

    test('one-sided entries show ✗ for that month; the annual cell follows December', async () => {
        const w = open()
        await put(w, 'cash', 0, 500)
        expect(cell(w, 'Balance Check', 0)).toBe('✗')
        expect(cell(w, 'Balance Check', 1)).toBe('✓')
        expect(cell(w, 'Balance Check', 12)).toBe('✓ Balanced')
        await put(w, 'cash', 11, 500)
        expect(cell(w, 'Balance Check', 12)).toBe('✗ Off')
        await put(w, 'opening_equity', 11, 500)
        expect(cell(w, 'Balance Check', 12)).toBe('✓ Balanced')
    })

    test('a difference under 1 is accepted, 1 or more is not', async () => {
        const w = open()
        await put(w, 'cash', 3, 100)
        await put(w, 'ap', 3, 99.5)
        expect(cell(w, 'Balance Check', 3)).toBe('✓')
        await put(w, 'ap', 3, 99)
        expect(cell(w, 'Balance Check', 3)).toBe('✗')
        await put(w, 'ap', 3, 101)
        expect(cell(w, 'Balance Check', 3)).toBe('✗')
    })

    test('every balance-sheet line is counted in its total', async () => {
        const w = open()
        const assets = ['lt_investments', 'rou_assets', 'other_lt_assets', 'net_fa', 'ar', 'wht_rec', 'notes_receivable', 'other_debtors', 'cash']
        const liabs = ['fa_loan', 'oda', 'lease_liability', 'deferred_rev', 'ap', 'notes_payable', 'vat_payable', 'salary_tax_pay', 'soc_ins_pay', 'corp_tax_pay', 'other_lt', 'other_creditors']
        const equity = ['opening_equity', 'extra_equity', 'retained']
        for (const k of assets) await put(w, k, 0, 1)
        for (const k of liabs) await put(w, k, 0, 1)
        for (const k of equity) await put(w, k, 0, 1)
        await put(w, 'Profit of the Period (Net Income)', 0, 1)
        expect(cell(w, 'Total Assets', 0)).toBe('9')
        expect(cell(w, 'Total Liabilities', 0)).toBe('12')
        expect(cell(w, 'Total Equity', 0)).toBe('4')
        expect(cell(w, 'Total Liabilities + Equity', 0)).toBe('16')
    })

    test('the balance sheet is not filled from the P&L', async () => {
        const w = open()
        await put(w, 'Tax', 0, 500)
        expect(inputs(w, 'Profit of the Period (Net Income)')[0].element.value).toBe('0')
        expect(cell(w, 'Total Equity', 0)).toBe('0')
    })

    test('repeat right on a balance-sheet line', async () => {
        const w = open()
        await put(w, 'cash', 4, 70)
        await dots(w, 'cash', 4).trigger('click')
        expect(inputs(w, 'cash').map((i) => i.element.value)).toEqual([...Array(4).fill('0'), ...Array(8).fill('70')])
        expect(cell(w, 'Total Assets', 11)).toBe('70')
    })
})

describe('Enter actuals — Save', () => {
    test('posts to the plan actuals address and keeps the scroll position', async () => {
        const w = open()
        await btn(w, 'Save Actuals').trigger('click')
        expect(router.post).toHaveBeenCalledTimes(1)
        const [url, , opts] = router.post.mock.calls[0]
        expect(url).toBe('/companies/7/plans/9/actuals')
        expect(opts.preserveScroll).toBe(true)
    })

    test('revenue: one entry per service item, 12 months, no customer', async () => {
        const w = open()
        await put(w, 'Assurance — Audit', 2, 40)
        await btn(w, 'Save Actuals').trigger('click')
        const r = router.post.mock.calls[0][1].revenue
        expect(r.length).toBe(2)
        expect(r[0]).toMatchObject({ customer_id: null, service_item_id: 1, is_new_customer: false, new_customer_slot: 0, new_customer_name: null })
        expect(r[0].months.length).toBe(12)
        expect(r[0].months[2]).toEqual({ quantity: 0, value: 40 })
        expect(r[1].service_item_id).toBe(2)
    })

    test('quantities that came with the page are sent back', async () => {
        const rows = byService(); rows[0].months[0] = { quantity: '3', value: '120' }
        const w = open({ revenueRows: rows })
        await btn(w, 'Save Actuals').trigger('click')
        expect(router.post.mock.calls[0][1].revenue[0].months[0]).toEqual({ quantity: 3, value: 120 })
    })

    test('sections carry the right section ids', async () => {
        const w = open()
        await btn(w, 'Save Actuals').trigger('click')
        const id = (k) => sections().filter((s) => s.entity_key === k).map((s) => s.section_id)
        expect(id('mp_cos')).toEqual([10])
        expect(id('mp_sales')).toEqual([10])
        expect(id('exp_1')).toEqual([20])
        expect(id('bonus_1')).toEqual([20])
        expect(id('orev_cost_6')).toEqual([20])
        expect(id('orev_5')).toEqual([30])
        expect(id('cash_cash_collections')).toEqual([30, 30].slice(0, 1))
        expect(id('bs_cash')).toEqual([40])
    })

    test('the five P&L extras are always sent, with their ids', async () => {
        const w = open({ cashRows: [], bsRows: [], expenseRows: [] })
        await btn(w, 'Save Actuals').trigger('click')
        const extras = sections().map((s) => [s.entity_key, s.section_id])
        expect(extras).toContainEqual(['bs_profit', 40])
        expect(extras).toContainEqual(['income_tax', 20])
        expect(extras).toContainEqual(['cash_bonus_paid', 30])
        expect(extras).toContainEqual(['exp_rou_amortization', 20])
        expect(extras).toContainEqual(['cash_lt_dividends', 30])
        expect(extras).toContainEqual(['cash_lease_interest', 30])
    })

    test('no section is sent twice, even when a row sits in two lists', async () => {
        const w = open()
        await btn(w, 'Save Actuals').trigger('click')
        const ids = sections().map((s) => s.section_id + ':' + s.entity_key)
        expect(new Set(ids).size).toBe(ids.length)
    })

    test('the Other Debtors row shows only when the plan sends it, and is saved', async () => {
        const w0 = open()
        expect(rowOf(w0, 'Other Debtors Collected')).toBeUndefined()
        const base = open().props('cashRows')
        const w = open({ cashRows: [...base, { entity_key: 'cash_other_debtors_collected', label: 'x', months: Array(12).fill(0) }] })
        await put(w, 'Other Debtors Collected — Opening Balance', 2, 250)
        await btn(w, 'Save Actuals').trigger('click')
        expect(section('cash_other_debtors_collected').months[2]).toBe(250)
        expect(sections().find((x) => x.entity_key === 'cash_other_debtors_collected').section_id).toBe(30)
    })

    test('typed figures travel in the right sections', async () => {
        const w = open()
        await put(w, '👥 Delivery team', 1, 11)
        await put(w, 'Rent', 2, 22)
        await put(w, 'Mgmt fee', 3, 33)
        await put(w, 'Cash Collected from Services', 4, 44)
        await put(w, 'cash', 5, 55)
        await put(w, 'Profit of the Period (Net Income)', 6, 66)
        await put(w, 'Corporate Income Tax (22.5%)', 7, 77)
        await put(w, 'ROU Assets Amortization', 8, 88)
        await put(w, 'LT Investment Dividends / (Loss)', 9, 99)
        await put(w, 'Lease Interest Expense (IFRS 16)', 10, 12)
        await put(w, 'Employee Bonus Payment', 11, 13)
        await put(w, 'Audit — Senior', 0, 14)
        await btn(w, 'Save Actuals').trigger('click')
        const at = (k, i) => section(k).months[i]
        expect(at('mp_cos', 1)).toBe(11)
        expect(at('exp_1', 2)).toBe(22)
        expect(at('orev_5', 3)).toBe(33)
        expect(at('cash_cash_collections', 4)).toBe(44)
        expect(at('bs_cash', 5)).toBe(55)
        expect(at('bs_profit', 6)).toBe(66)
        expect(at('income_tax', 7)).toBe(77)
        expect(at('exp_rou_amortization', 8)).toBe(88)
        expect(at('cash_lt_dividends', 9)).toBe(99)
        expect(at('cash_lease_interest', 10)).toBe(12)
        expect(at('cash_bonus_paid', 11)).toBe(13)
        expect(at('bonus_1', 0)).toBe(14)
    })

    test('every section has 12 months', async () => {
        const w = open()
        await btn(w, 'Save Actuals').trigger('click')
        expect(sections().every((s) => s.months.length === 12)).toBe(true)
    })

    test('the page shows "Saving…" and ignores a second click until the server answers', async () => {
        const w = open()
        const save = () => w.findAll('button').filter((b) => b.text().includes('Save Actuals') || b.text().includes('Saving'))
        expect(save().length).toBe(2)                  // top and bottom
        await save()[0].trigger('click')
        expect(save().map((b) => b.text())).toEqual(['Saving…', 'Saving…'])
        expect(save().every((b) => b.attributes('disabled') !== undefined)).toBe(true)
        await w.findAll('button').find((b) => b.text() === 'Saving…').trigger('click')
        expect(router.post).toHaveBeenCalledTimes(1)
        router.post.mock.calls[0][2].onFinish()
        await flushPromises()
        expect(save().map((b) => b.text())).toEqual(['💾 Save Actuals', '💾 Save Actuals'])
    })

    test('the bottom Save button saves too', async () => {
        const w = open()
        await w.findAll('button').filter((b) => b.text().includes('Save Actuals'))[1].trigger('click')
        expect(router.post).toHaveBeenCalledTimes(1)
    })
})

describe('Enter actuals — Excel template', () => {
    const openFile = (w) => w.find('input[type=file]')
    async function pick(w, file) {
        const input = openFile(w)
        Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
        await input.trigger('change')
    }
    const file = (name = 'actuals.xlsx', size = 2048) => { const f = new File(['x'], name); Object.defineProperty(f, 'size', { value: size }); return f }
    const startBtn = (w) => w.findAll('button').find((b) => b.text() === 'Start Import' || b.text() === 'Importing…')

    let clicked
    beforeEach(() => {
        clicked = []
        window.URL.createObjectURL = vi.fn(() => 'blob:x'); window.URL.revokeObjectURL = vi.fn()
        vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function () { clicked.push(this.download) })
    })
    afterEach(() => { vi.restoreAllMocks() })

    test('download asks for the template of this plan and saves it under the server filename', async () => {
        axios.get.mockResolvedValue({ data: 'bin', headers: { 'content-disposition': 'attachment; filename="Actuals_Q1.xlsx"' } })
        const w = open()
        await btn(w, 'Download Template').trigger('click')
        await flushPromises()
        expect(axios.get).toHaveBeenCalledWith('/api/companies/7/plans/9/actuals/template/download', { responseType: 'blob' })
        expect(clicked).toEqual(['Actuals_Q1.xlsx'])
        expect(window.URL.revokeObjectURL).toHaveBeenCalled()
        expect(btn(w, 'Download Template')).toBeTruthy()
    })

    test('without a filename from the server one is made from the company and plan', async () => {
        axios.get.mockResolvedValue({ data: 'bin', headers: {} })
        const w = open()
        await btn(w, 'Download Template').trigger('click')
        await flushPromises()
        expect(clicked).toEqual(['acme_plan_2026_actuals_template.xlsx'])
    })

    test('shows "Downloading…" meanwhile and ignores a second click', async () => {
        let done; axios.get.mockReturnValue(new Promise((r) => { done = r }))
        const w = open()
        await btn(w, 'Download Template').trigger('click')
        expect(btn(w, 'Downloading…')).toBeTruthy()
        await btn(w, 'Downloading…').trigger('click')
        expect(axios.get).toHaveBeenCalledTimes(1)
        done({ data: 'x', headers: {} }); await flushPromises()
        expect(btn(w, 'Download Template')).toBeTruthy()
    })

    test('a failed download says so, using the server message when there is one', async () => {
        axios.get.mockRejectedValueOnce(new Error('boom'))
        const w = open()
        await btn(w, 'Download Template').trigger('click'); await flushPromises()
        expect(w.text()).toContain('✗ Could not download the actuals template.')
        axios.get.mockRejectedValueOnce({ response: { data: { message: 'Plan has no template.' } } })
        await btn(w, 'Download Template').trigger('click'); await flushPromises()
        expect(w.text()).toContain('✗ Plan has no template.')
        expect(w.text()).not.toContain('Could not download')
    })

    test('"Upload Actuals" opens the file picker', async () => {
        const w = open()
        const click = vi.spyOn(openFile(w).element, 'click').mockImplementation(() => {})
        await btn(w, 'Upload Actuals').trigger('click')
        expect(click).toHaveBeenCalled()
        expect(openFile(w).attributes('accept')).toBe('.xlsx,.xls')
    })

    test('Start Import is off until a file is chosen; the chosen file shows name and size', async () => {
        const w = open()
        expect(startBtn(w).attributes('disabled')).toBeDefined()
        await pick(w, file('actuals.xlsx', 2048))
        expect(w.text()).toContain('actuals.xlsx')
        expect(w.text()).toContain('2.0 KB')
        expect(startBtn(w).attributes('disabled')).toBeUndefined()
    })

    test('file sizes are written in B, KB and MB', async () => {
        const w = open()
        await pick(w, file('a.xlsx', 500)); expect(w.text()).toContain('500 B')
        await pick(w, file('a.xlsx', 5 * 1024 * 1024)); expect(w.text()).toContain('5.0 MB')
    })

    test('× removes the chosen file', async () => {
        const w = open()
        await pick(w, file())
        await w.findAll('button').find((b) => b.text() === '×').trigger('click')
        expect(w.text()).not.toContain('actuals.xlsx')
        expect(startBtn(w).attributes('disabled')).toBeDefined()
    })

    test('importing does nothing without a file', async () => {
        const w = open()
        await startBtn(w).trigger('click')
        expect(axios.post).not.toHaveBeenCalled()
    })

    test('a good import: posts the workbook, reports the rows, reloads the page', async () => {
        axios.post.mockResolvedValue({ data: { message: 'Actuals imported.', imported_rows: 14 } })
        const seen = vi.fn(); window.addEventListener('actuals-imported', seen)
        const w = open()
        await pick(w, file('actuals.xlsx'))
        await startBtn(w).trigger('click'); await flushPromises()
        const [url, form, cfg] = axios.post.mock.calls[0]
        expect(url).toBe('/api/companies/7/plans/9/actuals/template/import')
        expect(form.get('file').name).toBe('actuals.xlsx')
        expect(cfg.headers['Content-Type']).toBe('multipart/form-data')
        expect(w.text()).toContain('✓ Actuals imported. 14 rows updated.')
        expect(w.text().match(/✓/g).length).toBeGreaterThanOrEqual(4)       // notice + three steps
        expect(w.text()).not.toContain('actuals.xlsx')                          // file cleared
        expect(router.reload).toHaveBeenCalledWith({ preserveScroll: true })
        expect(seen).toHaveBeenCalledTimes(1)
        expect(seen.mock.calls[0][0].detail).toEqual({ companyId: 7, planId: 9 })
        window.removeEventListener('actuals-imported', seen)
    })

    test('shows "Importing…" while the workbook is being processed', async () => {
        let done; axios.post.mockReturnValue(new Promise((r) => { done = r }))
        const w = open()
        await pick(w, file())
        await startBtn(w).trigger('click')
        expect(w.text()).toContain('Importing…')
        expect(w.text()).toContain('Import Queue')
        expect(w.text()).toContain('Upload workbook')
        await startBtn(w).trigger('click')
        expect(axios.post).toHaveBeenCalledTimes(1)
        done({ data: { message: 'ok', imported_rows: 1 } }); await flushPromises()
        expect(w.text()).not.toContain('Importing…')
    })

    test('the upload progress is capped at the first third of the bar', async () => {
        let cfg; axios.post.mockImplementation((u, f, c) => { cfg = c; return new Promise(() => {}) })
        const w = open()
        await pick(w, file())
        await startBtn(w).trigger('click')
        cfg.onUploadProgress({ loaded: 40, total: 100 })
        await flushPromises()
        expect(w.html()).toMatch(/width:\s*14%/)
        cfg.onUploadProgress({ loaded: 500, total: 100 })
        await flushPromises()
        expect(w.html()).toMatch(/width:\s*35%/)
    })

    test('a failed import shows the first server error, else the message, else a default', async () => {
        const w = open()
        const fail = async (err) => {
            axios.post.mockRejectedValueOnce(err)
            await pick(w, file())
            await startBtn(w).trigger('click'); await flushPromises()
        }
        await fail({ response: { data: { errors: ['Row 5 is wrong'], message: 'Invalid workbook' } } })
        expect(w.text()).toContain('✗ Row 5 is wrong')
        await fail({ response: { data: { message: 'Invalid workbook' } } })
        expect(w.text()).toContain('✗ Invalid workbook')
        await fail(new Error('network'))
        expect(w.text()).toContain('✗ Could not import actuals from the selected workbook.')
        expect(router.reload).not.toHaveBeenCalled()
    })

    test('after a failure the steps show ✗ and the file stays for another try', async () => {
        axios.post.mockRejectedValue({ response: { data: { message: 'bad' } } })
        const w = open()
        await pick(w, file('actuals.xlsx'))
        await startBtn(w).trigger('click'); await flushPromises()
        const names = ['Upload workbook', 'Validate and process rows', 'Save actual values']
        const steps = w.findAll('div').filter((d) => d.findAll('span').length === 2 && names.includes(d.findAll('span')[1].text()))
        expect(steps.map((s) => s.findAll('span').map((x) => x.text()).join(' '))).toEqual(['✗ Upload workbook', '✗ Validate and process rows', '○ Save actual values'])
        expect(w.text()).toContain('actuals.xlsx')
        expect(startBtn(w).attributes('disabled')).toBeUndefined()
    })

    test('choosing another file clears the old message and steps', async () => {
        axios.post.mockRejectedValue({ response: { data: { message: 'bad' } } })
        const w = open()
        await pick(w, file('a.xlsx'))
        await startBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('✗ bad')
        await pick(w, file('b.xlsx'))
        expect(w.text()).not.toContain('✗ bad')
        expect(w.text()).not.toContain('Import Queue')
        expect(w.text()).toContain('b.xlsx')
    })
})

describe('Enter actuals — ROU amortization and lease interest rows', () => {
    const labels = ['ROU Assets Amortization', 'Lease Interest Expense (IFRS 16)', 'Lease Rent Payments (IFRS 16)', 'Lease Interest Payment (IFRS 16)']
    const cashLines = [
        { entity_key: 'cash_lease_rent_paid', cf_key: 'lease_rent_paid', label: 'Lease Rent Payments (IFRS 16)', months: m12() },
        { entity_key: 'cash_lease_interest', cf_key: 'lease_interest', label: 'Lease Interest Payment (IFRS 16)', months: m12() },
    ]
    const texts = (w) => w.findAll('tr').filter((r) => r.find('td').exists()).map((r) => clean(r.find('td').text()))

    test('hidden when the company has no ROU assets and no leases', () => {
        const w = open({ hasRouAssets: false, hasLeases: false, cashRows: [] })
        for (const l of labels) expect(texts(w), l).not.toContain(l)
    })

    test('hidden when the flags are missing altogether', () => {
        const w = open({ hasRouAssets: undefined, hasLeases: undefined, cashRows: [] })
        for (const l of labels) expect(texts(w), l).not.toContain(l)
    })

    test('ROU amortization appears with ROU assets, and the lease rows stay hidden', () => {
        const w = open({ hasRouAssets: true, hasLeases: false, cashRows: [] })
        expect(texts(w)).toContain('ROU Assets Amortization')
        expect(texts(w)).not.toContain('Lease Interest Expense (IFRS 16)')
    })

    test('lease rows appear with a lease, and the ROU row stays hidden', () => {
        const w = open({ hasRouAssets: false, hasLeases: true, cashRows: cashLines })
        expect(texts(w)).toContain('Lease Interest Expense (IFRS 16)')
        expect(texts(w)).not.toContain('ROU Assets Amortization')
    })

    test('typing a ROU amortization saves it under the expense section', async () => {
        const w = open({ hasRouAssets: true, hasLeases: false, cashRows: [] })
        await put(w, 'ROU Assets Amortization', 0, 12000)
        await btn(w, 'Save').trigger('click')
        expect(section('exp_rou_amortization').months[0]).toBe(12000)
    })
})
