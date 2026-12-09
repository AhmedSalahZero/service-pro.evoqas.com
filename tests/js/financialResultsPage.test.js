// ══════════════════════════════════════════════════════════════════
//  financialResultsPage.test.js
//
//  Financial Results (Pages/FinancialPlan/FinancialResults.vue):
//   - header (stage, plan, links) and KPI cards with their small bar charts
//   - four tabs and the Monthly / Annual switch
//   - P&L: by service / by customer, groups, conditional lines, signs
//   - Cash Flow: lines that only appear when they have figures,
//     Minimum Cash Balance Policy inputs, live "Extra Cash" / "Net Cash After"
//     recalculation (ODA funding), repeat buttons, Save & Recalculate
//   - Balance Sheet: conditional lines, expandable debtors / creditors,
//     balance check, annual = December
//   - ODA tab
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/FinancialResults.vue'
import { route, router } from './_pageHelpers.js'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const m12 = (v = 0) => Array(12).fill(v)
/** twelve months with only the first set (annual = that value) */
const jan = (v) => [v, ...Array(11).fill(0)]
const sum = (a) => a.reduce((s, v) => s + v, 0)

const bsMonth = (o = {}) => ({
    net_fixed_assets: 0, accounts_receivable: 0, wht_receivable: 0, other_debtors_total: 0, cash_bank: 0, total_assets: 0,
    fa_loan_balance: 0, other_lt_liabilities: 0, oda_balance: 0, deferred_revenue: 0, accounts_payable: 0, vat_payable: 0,
    salary_tax_payable: 0, social_ins_payable: 0, corp_tax_payable: 0, other_creditors_total: 0, total_liabilities: 0,
    opening_equity: 0, extra_equity_injection: 0, retained_earnings: 0, profit_of_period: 0, total_equity: 0,
    total_liabilities_equity: 0, is_balanced: true, ...o,
})

function makeResults(o = {}) {
    return {
        plan: { stage_label: 'Master Plan', oda_interest_rate: 12, min_cash_balance: m12(), extra_equity_injection: m12() },
        month_labels: MONTHS,
        kpis: [],
        pl: {
            net_revenue: jan(1500), total_revenue: jan(1700), other_rev_net: jan(200), cost_of_service: jan(450), gross_profit: jan(1250),
            total_sales: jan(150), total_admin: jan(100), employee_bonus: m12(0), ebitda: jan(1000), depreciation: jan(30), rou_amortization: m12(0),
            ebit: jan(970), lt_dividends: m12(0), fa_loan_interest: jan(5), lease_interest: m12(0), ebt: jan(965), income_tax: jan(100), net_income: jan(865),
            annual: { cost_of_service: 450, sales_expenses: 150, admin_expenses: 100, employee_bonus: 0 },
        },
        revenue: { revenue_tree: [
            { id: 1, name: 'Audit', monthly: jan(1000), annual: 1000, customers: [{ name: 'Nile Co', monthly: jan(600), annual: 600 }, { name: 'Delta Co', monthly: jan(400), annual: 400 }] },
            { id: 2, name: 'Tax', monthly: jan(500), annual: 500, customers: [{ name: 'Nile Co', monthly: jan(500), annual: 500 }] },
        ] },
        other_rev: { lines: [] },
        manpower: { department_lines: [
            { name: 'Delivery', cost_center: 'cost_of_service', gross: jan(300), annual_gross: 300 },
            { name: 'Sales', cost_center: 'sales_marketing', gross: jan(100), annual_gross: 100 },
            { name: 'Admin', cost_center: 'admin_general', gross: jan(80), annual_gross: 80 },
        ] },
        expenses: { expense_lines: [
            { label: 'Travel', cost_center: 'cost_of_service', monthly: jan(100), annual: 100 },
            { label: 'Ads', cost_center: 'sales_marketing', monthly: jan(50), annual: 50 },
            { label: 'Rent', cost_center: 'admin_general', monthly: jan(20), annual: 20 },
        ], direct_expenses: { lines: [], annual: 0 } },
        cash_flow: {
            beginning_cash: jan(1000), ending_cash: jan(1750), total_inflow: jan(1200), total_outflow: jan(450), net_movement: jan(750),
            net_cash_before_policy: m12(0), annual: {},
        },
        balance_sheet: { months: m12().map(() => bsMonth()), opening_balance: {} },
        oda: { oda_opening: m12(), oda_drawdown: m12(), oda_settlement: m12(), oda_interest: m12(), oda_balance: m12(), ending_cash: m12() },
        ...o,
    }
}
const base = (over = {}, plan = {}) => ({
    company: { id: 7, name: 'Acme' },
    plan: { id: 9, name: 'Plan 2026', plan_year: 2026, study_currency: 'EGP', plan_basis: 'by_service', corporate_tax_rate: 22.5, ...plan },
    results: makeResults(over), planNav: {},
})

let wrappers = []
function open(results = {}, plan = {}) {
    globalThis.route = route
    const w = mount(Page, { props: base(results, plan), global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const norm = (t) => t.replace(/\s+/g, ' ').trim()
const panel = (w, startsWith) => {
    let e = w.findAll('p').find((p) => p.text().startsWith(startsWith)).element
    while (e && !e.querySelector('table')) e = e.parentElement
    return e
}
const PL = 'Income Statement (P&L)', CF = 'Direct Cash Flow Statement', BS = 'Balance Sheet', ODA = '🏦 ODA / Overdraft', RA = '📐 Ratio Analysis'
const rowsOf = (w, p) => [...panel(w, p).querySelectorAll('tbody tr')].filter((r) => r.querySelector('td'))
const labelOf = (r) => norm(r.querySelector('td').textContent).replace(' ✎ editable', '')
const rowIn = (w, p, label) => rowsOf(w, p).find((r) => labelOf(r) === label)
const has = (w, p, label) => !!rowIn(w, p, label)
const labels = (w, p) => rowsOf(w, p).map(labelOf).filter(Boolean)
const cells = (r) => [...r.querySelectorAll('td')].slice(1).map((c) => norm(c.textContent))
const val = (w, p, label, i) => cells(rowIn(w, p, label))[i]
const btn = (w, t) => w.findAll('button').find((b) => b.text().includes(t))
const switchTab = (w, t) => btn(w, t).trigger('click')
const policyInputs = (w, label) => [...rowIn(w, CF, label).querySelectorAll('input[type=number]')]

beforeEach(() => { router.post.mockClear() })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

describe('Financial results — header and KPI cards', () => {
    test('stage, company, plan, year and currency', () => {
        const w = open()
        expect(w.text()).toContain('Master Plan')
        expect(w.text()).toContain('Acme · Plan 2026 · 2026 · EGP')
    })

    test('links to the opening balances, variance reports and export', () => {
        const w = open()
        const href = (t) => w.findAll('a').find((a) => a.text().includes(t)).attributes('href')
        expect(href('Opening Balances')).toBe('/companies/7/plans/9/opening-balance')
        expect(href('Variance Report')).toBe('/companies/7/plans/9/variance')
        expect(href('BU Variance')).toBe('/companies/7/plans/9/bu-variance')
        expect(href('Export')).toBe('/companies/7/plans/9/results/export')
    })

    test('one card per KPI with label, annual figure and note', () => {
        const w = open({ kpis: [
            { key: 'rev', label: 'Net Revenue', annual: 12000, monthly: m12(1000), color: 'gold', note: 'Before VAT' },
            { key: 'cash', label: 'Ending Cash', annual: -500, monthly: m12(-40), color: 'red' },
        ] })
        expect(w.text()).toContain('Net Revenue')
        expect(w.text()).toContain('12,000')
        expect(w.text()).toContain('Before VAT')
        expect(w.text()).toContain('Ending Cash')
        expect(w.text()).toContain('(500)')
    })

    test('no cards when there are no KPIs', () => {
        expect(open().text()).not.toContain('Net Revenue Before')
    })

    test('each card draws twelve bars; the tallest is full height, zero is the minimum', () => {
        const w = open({ kpis: [{ key: 'a', label: 'Sales', annual: 1500, monthly: [1000, 500, 0, ...Array(9).fill(0)], color: 'teal' }] })
        const bars = w.find('[style*="align-items: flex-end"]').findAll('div')
        expect(bars.length).toBe(12)
        const h = bars.map((b) => b.attributes('style').match(/height:\s*(\d+)%/)[1])
        expect(h.slice(0, 4)).toEqual(['100', '50', '4', '4'])
    })

    test('bars of negative values are as tall as positive ones and turn red', () => {
        const w = open({ kpis: [{ key: 'a', label: 'Cash', annual: 0, monthly: [-1000, 1000, ...Array(10).fill(0)], color: 'teal' }] })
        const bars = w.find('[style*="align-items: flex-end"]').findAll('div')
        expect(bars[0].attributes('style')).toMatch(/height:\s*100%/)
        expect(bars[0].attributes('style')).toContain('--zv-red')
        expect(bars[1].attributes('style')).not.toContain('--zv-red')
    })

    test('card colours follow the KPI colour', () => {
        const w = open({ kpis: [
            { key: 'a', label: 'Gold KPI', annual: 1, monthly: m12(1), color: 'gold' },
            { key: 'b', label: 'Red KPI', annual: 1, monthly: m12(1), color: 'red' },
            { key: 'c', label: 'Teal KPI', annual: 1, monthly: m12(1), color: 'teal' },
            { key: 'd', label: 'Plain KPI', annual: 1, monthly: m12(1) },
        ] })
        const card = (t) => w.findAll('p').find((p) => p.text() === t).element.parentElement
        expect(card('Gold KPI').getAttribute('style')).toContain('var(--fv-gold)')
        expect(card('Red KPI').getAttribute('style')).toContain('--zv-red')
        expect(card('Teal KPI').getAttribute('style')).toContain('var(--fv-text-cyan)')
        expect(card('Plain KPI').getAttribute('style')).toContain('var(--fv-border)')
    })
})

describe('Financial results — tabs and view', () => {
    test('five tabs; P&L shows first and each tab shows only its panel', async () => {
        const w = open()
        const names = ['P&L', 'Cash Flow', 'Balance Sheet', 'ODA Facility', 'Ratio Analysis']
        names.forEach((n) => expect(btn(w, n)).toBeTruthy())
        const display = () => [PL, CF, BS, ODA, RA].map((p) => panel(w, p).style.display)
        expect(display()).toEqual(['', 'none', 'none', 'none', 'none'])
        await switchTab(w, 'Cash Flow');      expect(display()).toEqual(['none', '', 'none', 'none', 'none'])
        await switchTab(w, 'Balance Sheet');  expect(display()).toEqual(['none', 'none', '', 'none', 'none'])
        await switchTab(w, 'ODA Facility');   expect(display()).toEqual(['none', 'none', 'none', '', 'none'])
        await switchTab(w, 'Ratio Analysis'); expect(display()).toEqual(['none', 'none', 'none', 'none', ''])
        await switchTab(w, 'P&L');            expect(display()).toEqual(['', 'none', 'none', 'none', 'none'])
    })

    test('Monthly shows twelve months, Annual shows one column', async () => {
        const w = open()
        const heads = () => [...panel(w, PL).querySelectorAll('thead th')].map((h) => h.textContent.trim())
        expect(heads()).toEqual(['Line Item', ...MONTHS])
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(heads()).toEqual(['Line Item', 'Annual'])
        expect(w.text()).toContain('Annual view')
        await w.findAll('button').find((b) => b.text() === 'Monthly').trigger('click')
        expect(heads().length).toBe(13)
    })
})

describe('Financial results — P&L', () => {
    test('totals read the right month; negative numbers are in brackets', () => {
        const w = open({ pl: { ...makeResults().pl, net_income: [-250, 40, ...Array(10).fill(0)] } })
        expect(val(w, PL, 'Net Revenue', 0)).toBe('1,500')
        expect(val(w, PL, 'Net Revenue', 1)).toBe('0')
        expect(val(w, PL, 'GROSS PROFIT', 0)).toBe('1,250')
        expect(val(w, PL, 'EBITDA', 0)).toBe('1,000')
        expect(val(w, PL, 'Net Income (After Tax)', 0)).toBe('(250)')
        expect(val(w, PL, 'Net Income (After Tax)', 1)).toBe('40')
    })

    test('the main lines come in the usual order', () => {
        const l = labels(open(), PL)
        const order = ['Revenue', 'Net Revenue', 'Total Revenue', 'Cost of Service', 'Total Cost of Service', 'GROSS PROFIT',
            'Sales & Marketing Expenses', 'Admin & General Expenses', 'EBITDA', 'Depreciation (Fixed Assets)', 'EBIT',
            'Finance Costs', 'FA Loan Interest', 'ODA Interest Expense', 'Earnings Before Tax (EBT)', 'Net Income (After Tax)']
        const idx = order.map((o) => l.findIndex((x) => x.replace(/^[▶▼] /, '') === o))
        expect(idx.every((i) => i >= 0)).toBe(true)
        expect([...idx].sort((a, b) => a - b)).toEqual(idx)
    })

    test('the tax row shows the plan tax rate', () => {
        expect(has(open(), PL, 'Corporate Income Tax (22.5%)')).toBe(true)
        expect(has(open({}, { corporate_tax_rate: 30 }), PL, 'Corporate Income Tax (30%)')).toBe(true)
    })

    test('annual column uses the annual figure, or adds up the months when there is none', async () => {
        const w = open({ pl: { ...makeResults().pl, ebitda: [100, 200, ...Array(10).fill(0)], annual: { ...makeResults().pl.annual, net_revenue: 999 } } })
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(val(w, PL, 'Net Revenue', 0)).toBe('999')               // stored annual wins
        expect(val(w, PL, 'EBITDA', 0)).toBe('300')                    // no stored annual → sum of months
    })

    test('revenue by service: one flat row per service item', () => {
        const w = open()
        expect(val(w, PL, 'Audit', 0)).toBe('1,000')
        expect(val(w, PL, 'Tax', 0)).toBe('500')
        expect(has(w, PL, '· Nile Co')).toBe(false)
    })

    test('revenue group rows are cyan, never red', () => {
        const w = open({}, { plan_basis: 'by_customer' })
        const group = rowsOf(w, PL).find((r) => labelOf(r).endsWith('Audit') && /[▶▼]/.test(labelOf(r)))
        const figures = [...group.querySelectorAll('td')].slice(1)
        expect(figures.length).toBeGreaterThan(0)
        for (const td of figures) {
            expect(td.getAttribute('style')).toContain('var(--fv-revenue-fig)')
            expect(td.getAttribute('style')).not.toContain('--fv-text-red')
        }
    })

    test('cost group rows keep their own colour', () => {
        const w = open({}, { plan_basis: 'by_customer' })
        const cost = rowsOf(w, PL).find((r) => /[▶▼]/.test(labelOf(r)) && !labelOf(r).endsWith('Audit') && !labelOf(r).endsWith('Tax'))
        if (cost) for (const td of [...cost.querySelectorAll('td')].slice(1)) expect(td.getAttribute('style')).not.toContain('--fv-revenue-fig')
    })

    test('revenue by customer: a group per service with customers beneath, closed at first', async () => {
        const w = open({}, { plan_basis: 'by_customer' })
        const group = () => rowsOf(w, PL).find((r) => labelOf(r).endsWith('Audit') && /[▶▼]/.test(labelOf(r)))
        expect(labelOf(group())).toContain('▶')
        expect(cells(group())[0]).toBe('1,000')
        const nile = () => rowsOf(w, PL).filter((r) => labelOf(r) === '· Nile Co')
        expect(nile().length).toBe(2)                                     // under Audit and under Tax
        expect(nile()[0].style.display).toBe('none')
        await group().dispatchEvent(new Event('click')); await flushPromises()
        expect(labelOf(group())).toContain('▼')
        expect(nile()[0].style.display).toBe('')
        expect(nile()[1].style.display).toBe('none')                      // Tax group still closed
        expect(cells(nile()[0])[0]).toBe('600')
        await group().dispatchEvent(new Event('click')); await flushPromises()
        expect(nile()[0].style.display).toBe('none')
    })

    test('"Expand All" opens every group and flips to "Collapse All"', async () => {
        const w = open({}, { plan_basis: 'by_customer' })
        await btn(w, 'Expand All').trigger('click')
        expect(btn(w, 'Collapse All')).toBeTruthy()
        expect(rowsOf(w, PL).filter((r) => labelOf(r).startsWith('·')).every((r) => r.style.display === '')).toBe(true)
        expect(rowsOf(w, PL).filter((r) => /[▼]/.test(labelOf(r))).length).toBeGreaterThan(3)
        await btn(w, 'Collapse All').trigger('click')
        expect(rowsOf(w, PL).filter((r) => labelOf(r).startsWith('·')).every((r) => r.style.display === 'none')).toBe(true)
    })

    test('cost groups list their departments and expenses, closed at first', async () => {
        const w = open()
        const d = rowsOf(w, PL).find((r) => labelOf(r) === '· 👥 Delivery')
        expect(d.style.display).toBe('none')
        expect(cells(d)[0]).toBe('300')
        expect(has(w, PL, '· Travel')).toBe(true)
        expect(has(w, PL, '· 👥 Sales')).toBe(true)
        expect(has(w, PL, '· Ads')).toBe(true)
        expect(has(w, PL, '· 👥 Admin')).toBe(true)
        expect(has(w, PL, '· Rent')).toBe(true)
        const head = rowsOf(w, PL).find((r) => labelOf(r).includes('Cost of Service') && /[▶▼]/.test(labelOf(r)))
        await head.dispatchEvent(new Event('click')); await flushPromises()
        expect(d.style.display).toBe('')
    })

    test('the cost groups show the total of the P&L, not the sum of what is open', () => {
        const w = open()
        const head = (t) => rowsOf(w, PL).find((r) => labelOf(r).includes(t) && /[▶▼]/.test(labelOf(r)))
        expect(cells(head('Cost of Service'))[0]).toBe('450')
        expect(cells(head('Sales & Marketing Expenses'))[0]).toBe('150')
        expect(cells(head('Admin & General Expenses'))[0]).toBe('100')
    })

    test('each cost centre only holds its own lines', () => {
        const rows = labels(open(), PL)
        const cos = rows.indexOf(rows.find((x) => x.includes('Cost of Service') && x.includes('▶')))
        const sales = rows.indexOf(rows.find((x) => x.includes('Sales & Marketing Expenses')))
        const admin = rows.indexOf(rows.find((x) => x.includes('Admin & General Expenses')))
        const at = (l) => rows.indexOf(l)
        expect(at('· 👥 Delivery')).toBeGreaterThan(cos); expect(at('· 👥 Delivery')).toBeLessThan(sales)
        expect(at('· Ads')).toBeGreaterThan(sales); expect(at('· Ads')).toBeLessThan(admin)
        expect(at('· Rent')).toBeGreaterThan(admin)
    })

    test('direct customer expenses are listed per customer; a bare total is used when there is no detail', () => {
        const withLines = open({ expenses: { ...makeResults().expenses, direct_expenses: { lines: [{ customer_name: 'Nile Co', expense_name: 'Courier', monthly: jan(12), annual: 12 }] } } })
        expect(has(withLines, PL, '· 📋 Nile Co — Courier')).toBe(true)
        expect(has(withLines, PL, '· Direct Customer Expenses')).toBe(false)
        const bare = open({ expenses: { ...makeResults().expenses, direct_expenses: { lines: [], monthly: jan(9), annual: 9 } } })
        expect(has(bare, PL, '· Direct Customer Expenses')).toBe(true)
        expect(has(open(), PL, '· Direct Customer Expenses')).toBe(false)
    })

    test('other revenues: block, lines and their costs appear only when there are lines', () => {
        const none = open()
        expect(has(none, PL, 'Other Revenues')).toBe(false)
        expect(has(none, PL, 'Total Other Revenue (Net)')).toBe(false)
        const w = open({ other_rev: { lines: [
            { name: 'Mgmt fee', monthly: jan(200), annual: 200, costs: jan(50) },
            { name: 'Licence', monthly: jan(10), annual: 10, costs: m12(0) },
        ] } })
        expect(has(w, PL, 'Other Revenues')).toBe(true)
        expect(val(w, PL, 'Mgmt fee', 0)).toBe('200')
        expect(val(w, PL, 'Total Other Revenue (Net)', 0)).toBe('200')
        expect(val(w, PL, '· 📦 Mgmt fee — Costs', 0)).toBe('50')
        expect(has(w, PL, '· 📦 Licence — Costs')).toBe(false)            // no cost → no line
    })

    test('employee bonus group appears only when bonus was paid', () => {
        expect(labels(open(), PL).some((l) => l.includes('Employee Bonus'))).toBe(false)
        const w = open({ pl: { ...makeResults().pl, employee_bonus: jan(40), bonus_lines: [{ label: 'Audit — Senior', monthly: jan(40), annual: 40 }],
            annual: { ...makeResults().pl.annual, employee_bonus: 40 } } })
        const head = rowsOf(w, PL).find((r) => labelOf(r).includes('Employee Bonus'))
        expect(cells(head)[0]).toBe('40')
        expect(has(w, PL, '· 🏆 Audit — Senior')).toBe(true)
    })

    test('ROU amortization, other income and lease interest show only when they have figures', () => {
        const none = open()
        expect(has(none, PL, 'ROU Asset Amortization (IFRS 16)')).toBe(false)
        expect(has(none, PL, 'Other Income')).toBe(false)
        expect(has(none, PL, 'Lease Interest Expense (IFRS 16)')).toBe(false)
        const w = open({ pl: { ...makeResults().pl, rou_amortization: jan(10), lt_dividends: jan(25), lease_interest: jan(2) } })
        expect(val(w, PL, 'ROU Asset Amortization (IFRS 16)', 0)).toBe('10')
        expect(has(w, PL, 'Other Income')).toBe(true)
        expect(val(w, PL, 'Dividends from Long-Term Investments', 0)).toBe('25')
        expect(val(w, PL, 'Lease Interest Expense (IFRS 16)', 0)).toBe('2')
    })

    test('a loss on investments is labelled as a loss', () => {
        const w = open({ pl: { ...makeResults().pl, lt_dividends: jan(-15) } })
        expect(has(w, PL, 'Dividends from Long-Term Investments')).toBe(false)
        expect(val(w, PL, 'Loss from Long-Term Investments', 0)).toBe('(15)')
    })

    test('ODA interest is taken from the ODA statement', () => {
        const w = open({ oda: { ...makeResults().oda, oda_interest: [0, 7, ...Array(10).fill(0)] } })
        expect(val(w, PL, 'ODA Interest Expense', 1)).toBe('7')
    })
})

describe('Financial results — Cash Flow', () => {
    const cf = (o = {}) => ({ cash_flow: { ...makeResults().cash_flow, ...o } })

    test('beginning cash, totals and net movement', () => {
        const w = open()
        expect(val(w, CF, 'Beginning Cash & Banks', 0)).toBe('1,000')
        expect(val(w, CF, 'Total Cash Inflows', 0)).toBe('1,200')
        expect(val(w, CF, 'Total Cash Outflows', 0)).toBe('450')
        expect(val(w, CF, 'Net Cash Movement', 0)).toBe('750')
    })

    test('annual column: beginning = first month, totals = sum of months', async () => {
        const w = open(cf({ beginning_cash: [1000, 1200, ...Array(10).fill(0)], total_inflow: [100, 200, ...Array(10).fill(0)] }))
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(val(w, CF, 'Beginning Cash & Banks', 0)).toBe('1,000')
        expect(val(w, CF, 'Total Cash Inflows', 0)).toBe('300')
    })

    test('lines with no figures are left out', () => {
        const l = labels(open(), CF)
        for (const x of ['Notes Receivable — Opening Balance', 'Other Revenue Cash Collected', 'Dividends from Long-Term Investments',
            'Proceeds from LT Investment Settlement', 'Loan Withdrawal — Fixed Assets', 'Equity Injection — Fixed Assets', 'ODA / Overdraft Drawdown',
            'Employee Bonus Payment', 'Salary Taxes Payment', 'Social Insurance Payment', 'VAT Payment (Prior Month)',
            'Fixed Assets — Supplier Payment', 'FA Loan — Principal Installment', 'FA Loan — Interest Payment', 'ODA Settlement', 'ODA Interest Payment',
            'Accounts Payable — Opening Balance', 'Notes Payable — Opening Balance', 'Lease Rent Payments (IFRS 16)', 'Loan Installment — Opening Balance',
            'Other LT Liabilities — Opening Balance']) expect(l, x).not.toContain(x)
        expect(l).toContain('AR Collection — Opening Balance')                // always there
        expect(l).toContain('Net Salary Payment')
        expect(l).toContain('Corporate Tax Payment (April Next Year)')
        expect(l).toContain('Operating Expenses Paid')                          // fallback when no detail rows
    })

    test('every conditional inflow and outflow line shows once it has figures', () => {
        const a = (v) => ({ ...Object.fromEntries(['nr_collected', 'other_rev_cash', 'lt_dividends_received', 'lt_settlement_received', 'fa_loan_drawn', 'equity_fa_injection',
            'oda_drawdown', 'extra_injection', 'salary_tax_paid', 'social_ins_paid', 'vat_paid', 'fa_supplier_payment', 'fa_loan_principal', 'fa_loan_interest',
            'oda_settlement', 'oda_interest', 'ap_paid', 'np_paid', 'lease_rent_paid', 'ob_loans_paid', 'ob_other_lt_paid'].map((k) => [k, v])) })
        const w = open(cf({ annual: a(5), nr_collected: jan(5), lt_dividends_received: jan(5), other_rev_cash: jan(5), lt_settlement_received: jan(5), fa_loan_drawn: jan(5),
            equity_fa_injection: jan(5), oda_drawdown: jan(5), extra_injection: jan(5), salary_tax_paid: jan(5), social_ins_paid: jan(5), vat_paid: jan(5), fa_supplier_payment: jan(5),
            fa_loan_principal: jan(5), fa_loan_interest: jan(5), oda_settlement: jan(5), oda_interest: jan(5), ap_paid: jan(5), np_paid: jan(5), lease_rent_paid: jan(5),
            ob_loans_paid: jan(5), ob_other_lt_paid: jan(5) }))
        const l = labels(w, CF)
        for (const x of ['Notes Receivable — Opening Balance', 'Other Revenue Cash Collected', 'Dividends from Long-Term Investments', 'Proceeds from LT Investment Settlement',
            'Loan Withdrawal — Fixed Assets', 'Equity Injection — Fixed Assets', 'ODA / Overdraft Drawdown', 'Salary Taxes Payment',
            'Social Insurance Payment', 'VAT Payment (Prior Month)', 'Fixed Assets — Supplier Payment', 'FA Loan — Principal Installment', 'FA Loan — Interest Payment',
            'ODA Settlement', 'ODA Interest Payment', 'Accounts Payable — Opening Balance', 'Notes Payable — Opening Balance', 'Lease Rent Payments (IFRS 16)',
            'Loan Installment — Opening Balance', 'Other LT Liabilities — Opening Balance']) expect(l, x).toContain(x)
        expect(val(w, CF, 'VAT Payment (Prior Month)', 0)).toBe('5')
    })

    test('a loss from investments (negative dividends) still shows as a line', () => {
        const w = open(cf({ annual: { lt_dividends_received: -3 }, lt_dividends_received: jan(-3) }))
        expect(val(w, CF, 'Dividends from Long-Term Investments', 0)).toBe('(3)')
    })

    test('collections, other debtors and creditors are listed one by one', () => {
        const w = open(cf({
            collection_rows: [{ label: 'Nile Co', monthly: jan(700), annual: 700 }, { label: 'Delta Co', monthly: jan(300), annual: 300 }],
            other_debtor_rows: [{ label: 'Staff loans', monthly: jan(20), annual: 20 }],
            other_creditor_rows: [{ label: 'Landlord', monthly: jan(60), annual: 60 }],
        }))
        const l = labels(w, CF)
        expect(l).toContain('Collections from Services')
        expect(val(w, CF, 'Nile Co', 0)).toBe('700')
        expect(val(w, CF, 'Delta Co', 0)).toBe('300')
        expect(val(w, CF, 'Staff loans (Other Debtor)', 0)).toBe('20')
        expect(val(w, CF, 'Landlord (Creditor)', 0)).toBe('60')
    })

    test('expense detail rows replace the single "Operating Expenses Paid" line', () => {
        const w = open(cf({ expense_detail_rows: [{ label: 'Rent paid', monthly: jan(20), annual: 20 }] }))
        expect(val(w, CF, 'Rent paid', 0)).toBe('20')
        expect(has(w, CF, 'Operating Expenses Paid')).toBe(false)
    })

    test('"Operating Expenses Paid" reads the total when there is no detail', () => {
        const w = open(cf({ expenses_total_paid: jan(88) }))
        expect(val(w, CF, 'Operating Expenses Paid', 0)).toBe('88')
    })

    test('employee bonus and other-revenue cost payments', () => {
        const w = open(cf({ bonus_payment_cash: jan(40), other_rev_cost_detail_rows: [{ label: 'Commission paid', monthly: jan(50), annual: 50 }] }))
        expect(val(w, CF, 'Employee Bonus Payment', 0)).toBe('40')
        expect(val(w, CF, 'Commission paid', 0)).toBe('50')
        expect(has(w, CF, 'Other Revenue Cost Payments')).toBe(false)
        const w2 = open(cf({ annual: { other_rev_cost_paid: 9 }, other_rev_cost_paid: jan(9) }))
        expect(val(w2, CF, 'Other Revenue Cost Payments', 0)).toBe('9')
    })

    test('the lease rent line also works with the old "lease_paid" key', () => {
        const w = open(cf({ annual: { lease_paid: 12 }, lease_rent_paid: jan(12) }))
        expect(val(w, CF, 'Lease Rent Payments (IFRS 16)', 0)).toBe('12')
    })

    test('policy block lists the five steps in order', () => {
        const l = labels(open(), CF)
        const at = (x) => l.indexOf(x)
        const steps = ['MINIMUM CASH BALANCE POLICY', 'Net Cash Before Minimum Cash Balance Policy', 'Minimum Cash Balance Required',
            'Extra Cash Injections Required', 'Extra Equity Injection', 'Net Cash After Minimum Cash Balance Policy']
        expect(steps.every((s) => at(s) >= 0)).toBe(true)
        expect(steps.map(at)).toEqual([...steps.map(at)].sort((a, b) => a - b))
    })

    test('policy inputs start from the saved values', () => {
        const w = open({ plan: { ...makeResults().plan, oda_interest_rate: 14, min_cash_balance: m12(500), extra_equity_injection: [0, 0, 300, ...Array(9).fill(0)] } })
        expect(w.find('input[step="0.1"]').element.value).toBe('14')
        expect(policyInputs(w, 'Minimum Cash Balance Required').map((i) => i.value)).toEqual(Array(12).fill('500'))
        expect(policyInputs(w, 'Extra Equity Injection').map((i) => i.value)[2]).toBe('300')
    })
})

describe('Financial results — policy engine (recalculates while typing)', () => {
    const withNet = (netBefore, plan = {}) => open({ cash_flow: { ...makeResults().cash_flow, net_cash_before_policy: netBefore }, plan: { ...makeResults().plan, ...plan } })
    const NB = [-100, 50, 500, ...Array(9).fill(0)]
    const type = async (w, label, i, v) => { const el = policyInputs(w, label)[i]; await w.vm.$nextTick(); el.value = String(v); el.dispatchEvent(new Event('input')); await flushPromises() }
    const after = (w) => cells(rowIn(w, CF, 'Net Cash After Minimum Cash Balance Policy'))
    const extra = (w) => cells(rowIn(w, CF, 'Extra Cash Injections Required'))

    test('net cash before policy comes from the server figures', () => {
        expect(val(withNet(NB), CF, 'Net Cash Before Minimum Cash Balance Policy', 0)).toBe('(100)')
    })

    test('nothing required when cash is above a zero minimum', () => {
        expect(extra(withNet(m12(50))).slice(0, 3)).toEqual(['0', '0', '0'])
    })

    test('extra cash required = minimum − net before (never below zero)', async () => {
        const w = withNet(NB)
        await type(w, 'Minimum Cash Balance Required', 0, 200)
        await type(w, 'Minimum Cash Balance Required', 1, 20)
        expect(extra(w).slice(0, 3)).toEqual(['300', '0', '0'])
    })

    test('a shortfall is funded by the overdraft, then repaid out of later surpluses with interest', () => {
        const w = withNet(NB)          // 12 % a year → 1 % a month
        // Jan −100 → ODA 100, cash 0 · Feb +50 less 1 interest → settle 49 → cash 1 · Mar +500 → settle the last 51 → cash 449
        expect(after(w).slice(0, 4)).toEqual(['0', '1', '449', '0'])
    })

    test('the overdraft rate changes the settlement', async () => {
        const w = withNet(NB)
        const rate = w.find('input[step="0.1"]')
        await rate.setValue('0')
        expect(after(w).slice(0, 3)).toEqual(['0', '0', '450'])           // no interest: 50 + 500 − 100
        await rate.setValue('24')
        expect(after(w).slice(0, 3)).toEqual(['0', '2', '448'])
    })

    test('an equity injection covers the shortfall so the overdraft is not used', async () => {
        const w = withNet(NB)
        await type(w, 'Extra Equity Injection', 0, 150)
        expect(after(w)[0]).toBe('50')
        expect(after(w)[1]).toBe('50')                                    // no ODA to repay
    })

    test('a partial injection leaves the rest to the overdraft', async () => {
        const w = withNet(NB)
        await type(w, 'Extra Equity Injection', 0, 40)
        expect(after(w)[0]).toBe('0')
    })

    test('the annual view shows the sum of the policy inputs and results', async () => {
        const w = withNet(NB)
        await type(w, 'Minimum Cash Balance Required', 0, 200)
        await type(w, 'Minimum Cash Balance Required', 1, 100)
        await type(w, 'Extra Equity Injection', 3, 70)
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(val(w, CF, 'Minimum Cash Balance Required', 0)).toBe('300')
        expect(val(w, CF, 'Extra Equity Injection', 0)).toBe('70')
        expect(val(w, CF, 'Extra Cash Injections Required', 0)).toBe('350')    // 300 (Jan) + 50 (Feb)
        expect(panel(w, CF).querySelectorAll('input[step="1000"]').length).toBe(0)       // policy inputs gone (rate box stays)
        expect(val(w, CF, 'Net Cash After Minimum Cash Balance Policy', 0)).toBe('520')   // 0 + 1 + 449 + 70
    })

    test('the three dots repeat a minimum-cash value from that month onward', async () => {
        const w = withNet(NB)
        await type(w, 'Minimum Cash Balance Required', 0, 5)
        await type(w, 'Minimum Cash Balance Required', 4, 900)
        const dots = [...rowIn(w, CF, 'Minimum Cash Balance Required').querySelectorAll('button')]
        dots[4].click(); await flushPromises()
        expect(policyInputs(w, 'Minimum Cash Balance Required').map((i) => i.value)).toEqual(['5', '0', '0', '0', ...Array(8).fill('900')])
    })

    test('the three dots repeat an equity value too, without touching the minimum', async () => {
        const w = withNet(NB)
        await type(w, 'Extra Equity Injection', 2, 80)
        const dots = [...rowIn(w, CF, 'Extra Equity Injection').querySelectorAll('button')]
        dots[2].click(); await flushPromises()
        expect(policyInputs(w, 'Extra Equity Injection').map((i) => i.value)).toEqual(['0', '0', ...Array(10).fill('80')])
        expect(policyInputs(w, 'Minimum Cash Balance Required').every((i) => i.value === '0')).toBe(true)
    })

    test('an opening overdraft is carried into the first month', () => {
        const w = open({ cash_flow: { ...makeResults().cash_flow, net_cash_before_policy: [200, ...Array(11).fill(0)], oda_opening: [100, ...Array(11).fill(0)] } })
        // interest 100 × 1 % = 1 → settle min(199, 100) → cash 100
        expect(after(w)[0]).toBe('100')
    })
})

describe('Financial results — Save & Recalculate', () => {
    test('posts the rate and both policy lists, keeping the scroll position', async () => {
        const w = open({ plan: { ...makeResults().plan, oda_interest_rate: 10, min_cash_balance: m12(100) } })
        await w.find('input[step="0.1"]').setValue('11.5')
        const el = policyInputs(w, 'Extra Equity Injection')[1]; el.value = '25'; el.dispatchEvent(new Event('input')); await flushPromises()
        await btn(w, 'Save & Recalculate').trigger('click')
        const [url, data, opts] = router.post.mock.calls[0]
        expect(url).toBe('/companies/7/plans/9/results/cash-policy')
        expect(data.oda_interest_rate).toBe(11.5)
        expect(data.min_cash_balance).toEqual(m12(100))
        expect(data.extra_equity_injection).toEqual([0, 25, ...Array(10).fill(0)])
        expect(opts.preserveScroll).toBe(true)
    })

    test('shows "Saving…" and ignores a second click until the server answers', async () => {
        const w = open()
        await btn(w, 'Save & Recalculate').trigger('click')
        expect(btn(w, 'Saving…').attributes('disabled')).toBeDefined()
        await btn(w, 'Saving…').trigger('click')
        expect(router.post).toHaveBeenCalledTimes(1)
        router.post.mock.calls[0][2].onFinish(); await flushPromises()
        expect(btn(w, 'Save & Recalculate')).toBeTruthy()
    })
})

describe('Financial results — Balance Sheet', () => {
    const months = (f) => m12().map((_, i) => bsMonth(f(i)))
    const bs = (f, ob = {}) => ({ balance_sheet: { months: months(f), opening_balance: ob } })

    test('always-on lines carry the monthly figures; annual shows December', async () => {
        const w = open(bs((i) => ({ cash_bank: (i + 1) * 100, total_assets: (i + 1) * 100 })))
        expect(val(w, BS, 'Cash & Bank', 0)).toBe('100')
        expect(val(w, BS, 'Cash & Bank', 11)).toBe('1,200')
        expect(val(w, BS, 'Total Assets', 2)).toBe('300')
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(val(w, BS, 'Cash & Bank', 0)).toBe('1,200')
        expect(val(w, BS, 'Total Assets', 0)).toBe('1,200')
    })

    test('the standard lines are all present', () => {
        const l = labels(open(), BS)
        for (const x of ['Non-Current Assets', 'Net Fixed Assets', 'Current Assets', 'Accounts Receivable (Gross)', 'WHT Receivable (Tax Prepaid)', 'Cash & Bank', 'Total Assets',
            'Non-Current Liabilities', 'FA Bank Loan', 'Other LT Liabilities', 'Current Liabilities', 'ODA Balance', 'Deferred Revenue', 'Accounts Payable', 'VAT Payable',
            'Salary Taxes Payable', 'Social Insurance Payable', 'Corporate Tax Payable', 'Total Liabilities', 'Equity', 'Opening Equity', 'Extra Equity Injection',
            'Retained Earnings', 'Profit of the Period', 'Total Equity', 'Total Liabilities + Equity', 'Balance Check (Assets = L+E)']) expect(l, x).toContain(x)
    })

    test('optional lines are hidden until they have a balance', () => {
        const l = labels(open(), BS)
        for (const x of ['Long-Term Investments', 'Right-of-Use Assets (IFRS 16)', 'Other Long-Term Assets', 'Notes Receivable', 'Other Debtors',
            'Lease Rent Liability (IFRS 16)', 'Notes Payable', 'Other Creditors']) expect(l).not.toContain(x)
    })

    test('optional lines show when any month has a balance', () => {
        const w = open(bs((i) => (i === 5 ? { lt_investments: 10, rou_assets: 20, other_lt_assets: 30, notes_receivable: 40, lease_liability: 50, notes_payable: 60 } : {})))
        expect(val(w, BS, 'Long-Term Investments', 5)).toBe('10')
        expect(val(w, BS, 'Right-of-Use Assets (IFRS 16)', 5)).toBe('20')
        expect(val(w, BS, 'Other Long-Term Assets', 5)).toBe('30')
        expect(val(w, BS, 'Notes Receivable', 5)).toBe('40')
        expect(val(w, BS, 'Lease Rent Liability (IFRS 16)', 5)).toBe('50')
        expect(val(w, BS, 'Notes Payable', 5)).toBe('60')
    })

    test('other LT assets, notes receivable and notes payable also show from the opening balance alone', () => {
        const w = open(bs(() => ({}), { other_lt_assets: 5, notes_receivable: 6, notes_payable: 7 }))
        const l = labels(w, BS)
        expect(l).toContain('Other Long-Term Assets'); expect(l).toContain('Notes Receivable'); expect(l).toContain('Notes Payable')
    })

    test('other debtors / creditors: group row with total, sub-rows hidden until opened', async () => {
        const w = open(bs(() => ({
            other_debtors_total: 30, other_debtors_rows: [{ label: 'Staff loans', balance: 20 }, { label: 'Deposits', balance: 10 }],
            other_creditors_total: 8, other_creditors_rows: [{ label: 'Landlord', balance: 8 }],
        })))
        const group = (t) => rowsOf(w, BS).find((r) => labelOf(r).endsWith(t))
        expect(cells(group('Other Debtors'))[0]).toBe('30')
        expect(labelOf(group('Other Debtors'))).toContain('▶')
        const sub = (t) => rowIn(w, BS, '· ' + t)
        expect(sub('Staff loans').style.display).toBe('none')
        expect(cells(sub('Staff loans'))[3]).toBe('20')
        expect(cells(sub('Deposits'))[0]).toBe('10')
        group('Other Debtors').dispatchEvent(new Event('click')); await flushPromises()
        expect(sub('Staff loans').style.display).toBe('')
        expect(sub('Deposits').style.display).toBe('')
        expect(sub('Landlord').style.display).toBe('none')                 // creditors still closed
        group('Other Creditors').dispatchEvent(new Event('click')); await flushPromises()
        expect(sub('Landlord').style.display).toBe('')
    })

    test('"Expand All" also opens the debtor and creditor sub-rows', async () => {
        const w = open(bs(() => ({ other_debtors_total: 5, other_debtors_rows: [{ label: 'Staff loans', balance: 5 }] })))
        await switchTab(w, 'Balance Sheet')
        await btn(w, 'Expand All').trigger('click')
        expect(rowIn(w, BS, '· Staff loans').style.display).toBe('')
    })

    test('sub-row annual value is the December balance', async () => {
        const w = open(bs((i) => ({ other_debtors_total: 1, other_debtors_rows: [{ label: 'Staff loans', balance: i === 11 ? 99 : 1 }] })))
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(cells(rowIn(w, BS, '· Staff loans'))[0]).toBe('99')
    })

    test('balance check: ✓ per month, ✗ for an unbalanced month, annual follows December', async () => {
        const w = open(bs((i) => ({ is_balanced: i !== 3 })))
        const chk = cells(rowIn(w, BS, 'Balance Check (Assets = L+E)'))
        expect(chk.slice(0, 5)).toEqual(['✓', '✓', '✓', '✗', '✓'])
        expect(chk[12 - 1]).toBe('✓')
        const w2 = open(bs((i) => ({ is_balanced: i !== 11 })))
        await w2.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(cells(rowIn(w2, BS, 'Balance Check (Assets = L+E)'))[0]).toBe('✗ Off')
        const w3 = open(bs(() => ({ is_balanced: true })))
        await w3.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(cells(rowIn(w3, BS, 'Balance Check (Assets = L+E)'))[0]).toBe('✓ Balanced')
    })

    test('without balance-sheet data everything shows zero and the check is off', () => {
        const w = open({ balance_sheet: null })
        expect(val(w, BS, 'Cash & Bank', 0)).toBe('0')
        expect(val(w, BS, 'Balance Check (Assets = L+E)', 0)).toBe('✗')
    })
})

describe('Financial results — ODA tab', () => {
    const oda = { oda_opening: jan(0), oda_drawdown: [100, 50, ...Array(10).fill(0)], oda_settlement: [0, 0, 120, ...Array(9).fill(0)], oda_interest: [0, 1, 1, ...Array(9).fill(0)],
        oda_balance: [100, 151, 32, ...Array(9).fill(32)], ending_cash: m12(10) }

    test('rate shown in the header', () => {
        expect(open({ oda, plan: { ...makeResults().plan, oda_interest_rate: 12 } }).text()).toContain('12% per year')
        expect(open({ plan: { ...makeResults().plan, oda_interest_rate: null } }).text()).toContain('0% per year')
    })

    test('movement table rows and monthly figures', () => {
        const w = open({ oda })
        expect(labels(w, ODA)).toEqual(['ODA Opening Balance', 'ODA Drawdown', 'ODA Settlement', 'ODA Interest Expense', 'ODA Ending Balance', 'Ending Cash Balance'])
        expect(val(w, ODA, 'ODA Drawdown', 0)).toBe('100')
        expect(val(w, ODA, 'ODA Drawdown', 1)).toBe('50')
        expect(val(w, ODA, 'ODA Settlement', 2)).toBe('120')
        expect(val(w, ODA, 'ODA Ending Balance', 1)).toBe('151')
        expect(val(w, ODA, 'Ending Cash Balance', 6)).toBe('10')
    })

    test('annual view adds the months up', async () => {
        const w = open({ oda })
        await w.findAll('button').find((b) => b.text() === 'Annual').trigger('click')
        expect(val(w, ODA, 'ODA Drawdown', 0)).toBe('150')
        expect(val(w, ODA, 'ODA Interest Expense', 0)).toBe('2')
    })
})

describe('Financial results — Ratio Analysis', () => {
    const ratio = (key, label, unit, monthly, annual) => ({ key, label, unit, monthly, annual, note: `how ${label} is worked out` })
    const ratios = () => ({ groups: [
        { key: 'profitability', label: 'Profitability Ratios', ratios: [
            ratio('gross_margin', 'Gross Profit Margin', 'pct', [73.53, ...Array(11).fill(null)], 61.25),
            ratio('net_margin', 'Net Profit Margin', 'pct', [50.88, ...Array(11).fill(null)], -4.5),
        ] },
        { key: 'liquidity', label: 'Liquidity Ratios', ratios: [
            ratio('current_ratio', 'Current Ratio', 'x', [1.5, ...Array(11).fill(2)], 2.345),
            ratio('working_capital', 'Working Capital', 'amount', [50000, ...Array(11).fill(0)], -1234),
        ] },
        { key: 'activity', label: 'Activity Ratios', ratios: [
            ratio('dso', 'Receivable Days (DSO)', 'days', [41.6, ...Array(11).fill(null)], 45.4),
        ] },
        { key: 'leverage', label: 'Leverage Ratios', ratios: [
            ratio('interest_coverage', 'Interest Coverage', 'x', Array(12).fill(null), null),
        ] },
    ] })
    const rows = (w) => rowsOf(w, RA)
    const rowFor = (w, label) => rowIn(w, RA, label)

    test('the four groups are listed in order, each with its ratios', () => {
        const w = open({ ratios: ratios() })
        const l = labels(w, RA)
        expect(l.filter((t) => /Ratios$/.test(t))).toEqual(['Profitability Ratios', 'Liquidity Ratios', 'Activity Ratios', 'Leverage Ratios'])
        for (const n of ['Gross Profit Margin', 'Net Profit Margin', 'Current Ratio', 'Working Capital', 'Receivable Days (DSO)', 'Interest Coverage']) {
            expect(l, n).toContain(n)
        }
        expect(l.indexOf('Profitability Ratios')).toBeLessThan(l.indexOf('Current Ratio'))
        expect(l.indexOf('Current Ratio')).toBeLessThan(l.indexOf('Receivable Days (DSO)'))
        expect(l.indexOf('Receivable Days (DSO)')).toBeLessThan(l.indexOf('Interest Coverage'))
    })

    test('percentages, times, days and amounts are each shown in their own way', () => {
        const w = open({ ratios: ratios() })
        expect(val(w, RA, 'Gross Profit Margin', 0)).toBe('73.5%')
        expect(val(w, RA, 'Current Ratio', 0)).toBe('1.50x')
        expect(val(w, RA, 'Receivable Days (DSO)', 0)).toBe('42')
        expect(val(w, RA, 'Working Capital', 0)).toBe('50,000')
    })

    test('a ratio that cannot be worked out shows a dash', () => {
        const w = open({ ratios: ratios() })
        expect(val(w, RA, 'Gross Profit Margin', 1)).toBe('—')
        expect(cells(rowFor(w, 'Interest Coverage')).every((c) => c === '—')).toBe(true)
    })

    test('Monthly: twelve months plus a Full Year column; negative figures keep their sign', () => {
        const w = open({ ratios: ratios() })
        const heads = [...panel(w, RA).querySelectorAll('thead th')].map((h) => h.textContent.trim())
        expect(heads).toEqual(['Ratio', ...MONTHS, 'Full Year'])
        expect(val(w, RA, 'Net Profit Margin', 12)).toBe('-4.5%')
        expect(val(w, RA, 'Working Capital', 12)).toBe('(1,234)')
        expect(val(w, RA, 'Current Ratio', 12)).toBe('2.35x')
    })

    test('Annual: one Full Year column', async () => {
        const w = open({ ratios: ratios() })
        await btn(w, 'Annual').trigger('click')
        const heads = [...panel(w, RA).querySelectorAll('thead th')].map((h) => h.textContent.trim())
        expect(heads).toEqual(['Ratio', 'Full Year'])
        expect(val(w, RA, 'Gross Profit Margin', 0)).toBe('61.3%')
    })

    test('the way a ratio is worked out is in its tooltip', () => {
        const w = open({ ratios: ratios() })
        expect(rowFor(w, 'Current Ratio').querySelector('td').getAttribute('title')).toBe('how Current Ratio is worked out')
    })

    test('no ratios from the server: the tab still opens, with no rows', () => {
        const w = open({})
        expect(rows(w).length).toBe(0)
    })
})


// ── Last 12 months vs Plan (inside the P&L tab) ─────────────────────────────
const prow = (key, label, o = {}) => ({
    key, label, kind: 'cost', prior: 3600, plan: 4800, change: 1200, change_pct: 33.3,
    prior_monthly: m12(300), plan_monthly: m12(400), change_monthly: m12(100), change_pct_monthly: m12(33.3), ...o,
})
const comparison = (o = {}) => ({
    mode: 'monthly',
    rows: [
        prow('rev_si_1', 'Consulting — Audit', { kind: 'revenue', prior: 12000, plan: 14400, change: 2400, change_pct: 20 }),
        prow('cos_manpower', 'Cost of Service — Manpower'),
        prow('admin_expenses', 'Admin & General — Expenses', { prior: 0, plan: 1200, change: 1200, change_pct: null }),
        prow('net_income', 'Net Income (After Tax)', { kind: 'subtotal', prior: 5450, plan: 7800, change: 2350, change_pct: 43.1 }),
    ],
    ...o,
})
function openWith(cmp) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), priorComparison: cmp }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const prior = (w) => w.find('[data-testid="prior-comparison"]')
const prr = (w, key) => w.find(`[data-prior-row="${key}"]`)
const pcells = (w, key) => prr(w, key).findAll('td').map((c) => norm(c.text()))

describe('Financial results — Last 12 months vs Plan', () => {
    test('not shown when the optional form was not filled', () => {
        expect(open().find('[data-testid="prior-comparison"]').exists()).toBe(false)
    })

    test('shown at the top of the P&L tab with a row per line', () => {
        const w = openWith(comparison())
        expect(prior(w).exists()).toBe(true)
        expect(prior(w).text()).toContain('Last 12 Months vs Plan')
        for (const k of ['rev_si_1', 'cos_manpower', 'admin_expenses', 'net_income']) expect(prr(w, k).exists()).toBe(true)
    })

    test('annual columns: last 12 months, plan, change and percent', () => {
        const w = openWith(comparison({ mode: 'annual' }))
        const c = pcells(w, 'rev_si_1')
        expect(c).toEqual(['Consulting — Audit', '12,000', '14,400', '2,400', '20.0%'])
    })

    test('no percent when last year was zero', () => {
        const w = openWith(comparison({ mode: 'annual' }))
        const c = pcells(w, 'admin_expenses')
        expect(c[c.length - 1]).toBe('—')
        expect(c[c.length - 3]).toBe('1,200')
    })

    test('a negative change is written in brackets', () => {
        const w = openWith(comparison({ mode: 'annual', rows: [prow('cos_manpower', 'Cost of Service — Manpower', { change: -1200, change_pct: -20 })] }))
        const c = pcells(w, 'cos_manpower')
        expect(c[c.length - 2]).toBe('(1,200)')
        expect(c[c.length - 1]).toBe('-20.0%')
    })

    test('a rise in a cost is red and a rise in income is green', () => {
        const w = openWith(comparison({ mode: 'annual' }))
        const colour = (k) => prr(w, k).find('[data-col="change"]').attributes('style')
        expect(colour('cos_manpower')).toContain('#f87171')
        expect(colour('rev_si_1')).toContain('#4ade80')
    })

    test('monthly mode in the Monthly view adds a last-year / plan pair for each month', () => {
        const w = openWith(comparison())
        // label + 12 x 2 + 4 summary columns
        expect(prr(w, 'cos_manpower').findAll('td')).toHaveLength(1 + 24 + 4)
        expect(prior(w).findAll('thead tr')[0].findAll('th')).toHaveLength(1 + 12 + 4)
        const sub = prior(w).find('[data-testid="prior-subheads"]')
        expect(sub.findAll('th').map((h) => norm(h.text())).filter(Boolean).slice(0, 4)).toEqual(['Last yr', 'Plan', 'Last yr', 'Plan'])
    })

    test('whole-period mode never shows monthly pairs', () => {
        const w = openWith(comparison({ mode: 'annual', rows: comparison().rows.map(({ prior_monthly, plan_monthly, ...r }) => r) }))
        expect(prr(w, 'cos_manpower').findAll('td')).toHaveLength(5)
        expect(prior(w).find('[data-testid="prior-subheads"]').exists()).toBe(false)
    })

    test('last-year figures are green and plan figures are blue, month by month and for the year', () => {
        const w = openWith(comparison())
        const cells = (kind) => prr(w, 'cos_manpower').findAll(`td[data-fig="${kind}"]`)
        expect(cells('prior')).toHaveLength(13)          // 12 months + the year
        expect(cells('plan')).toHaveLength(13)
        for (const c of cells('prior')) expect(c.attributes('style')).toContain('var(--fv-prior-fig)')
        for (const c of cells('plan')) expect(c.attributes('style')).toContain('var(--fv-plan-fig)')
    })

    test('the Last yr / Plan labels use the same two colours', () => {
        const w = openWith(comparison())
        const heads = prior(w).find('[data-testid="prior-subheads"]').findAll('th').filter((h) => h.text())
        expect(heads[0].attributes('style')).toContain('var(--fv-prior-fig)')
        expect(heads[1].attributes('style')).toContain('var(--fv-plan-fig)')
    })

    test('the Hide button folds the section away', async () => {
        const w = openWith(comparison())
        await w.find('[data-testid="prior-toggle"]').trigger('click')
        expect(prior(w).find('div[style*="overflow-x"]').attributes('style')).toContain('display: none')
    })
})
