// ══════════════════════════════════════════════════════════════════
//  varianceReportPage.test.js
//
//  Variance Report (Pages/FinancialPlan/VarianceReport.vue):
//   - header, links, five summary cards (plan / actual / variance / %)
//   - tabs P&L / Cash Flow / Balance Sheet; Monthly / Accumulated / Annual
//   - variance = actual − plan, % of plan, colours, brackets for negatives
//   - groups (by customer), conditional lines, named cash lines
//   - Balance Sheet: "Annual" = the December position, not a sum
//   - notes: ✎ / 📝, modal, Save posts to the server and updates the icon
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/VarianceReport.vue'
import { route } from './_pageHelpers.js'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const m12 = (v = 0) => Array(12).fill(v)
const arr = (...first) => [...first, ...Array(12 - first.length).fill(0)]

function base(over = {}, plan = {}) {
    return {
        company: { id: 7, name: 'Acme' },
        plan: { id: 9, master_plan_id: 5, name: 'Plan 2026', study_currency: 'EGP', plan_basis: 'by_service', corporate_tax_rate: 22.5, ...plan },
        monthLabels: MONTHS, planNav: {},
        planData: {
            net_revenue: arr(1000, 1000), total_revenue: arr(1000, 1000), other_rev_net: m12(), total_cos: arr(400, 400), gross_profit: arr(600, 600),
            total_sales: arr(100, 100), total_admin: arr(50, 50), employee_bonus: m12(), ebitda: arr(450, 450), depreciation: arr(10, 10), ebit: arr(440, 440),
            fa_loan_interest: m12(), total_interest: m12(), lease_interest: m12(), ebt: arr(440, 440), income_tax: m12(), net_income: arr(440, 440),
            rev_si_1: arr(700, 700), rev_si_2: arr(300, 300), mp_cos: arr(300, 300), exp_2: arr(100, 100), mp_sales: arr(100, 100), mp_admin: arr(50, 50),
            lt_dividends: m12(), rou_amortization: m12(),
            cash_cash_collections: arr(900, 900), cash_ob_ar_collected: m12(), cash_nr_collected: m12(), cash_other_rev_cash: m12(),
            cash_net_salary_paid: arr(300, 300), cash_expenses_paid: arr(150, 150), cash_salary_tax_paid: m12(), cash_social_ins_paid: m12(), cash_vat_paid: m12(), cash_corp_tax_paid: m12(),
            total_inflow: arr(900, 900), total_outflow: arr(450, 450), net_cash: arr(450, 450),
            bs_net_fa: m12(100), bs_ar: m12(0), bs_wht_rec: m12(0), bs_other_debtors: m12(0), bs_cash: m12(500), total_assets: m12(600),
            bs_fa_loan: m12(0), bs_other_lt: m12(0), bs_oda: m12(0), bs_deferred_rev: m12(0), bs_ap: m12(100), bs_vat_payable: m12(0), bs_salary_tax_pay: m12(0), bs_soc_ins_pay: m12(0),
            bs_corp_tax_pay: m12(0), bs_other_creditors: m12(0), total_liabilities: m12(100), bs_opening_equity: m12(500), bs_extra_equity: m12(0), bs_retained: m12(0), bs_profit: m12(0),
            total_equity: m12(500), total_le: m12(600),
        },
        actualData: {
            net_revenue: arr(900, 1100), total_revenue: arr(900, 1100), gross_profit: arr(540, 700), net_income: arr(400, 500), employee_bonus: m12(), total_inflow: arr(800, 1000),
            rev_si_1: arr(600, 800), rev_si_2: arr(300, 300), bs_cash: m12(450), bs_net_fa: m12(100), total_assets: m12(550), ebitda: arr(0), income_tax: m12(),
        },
        savedNotes: {},
        revenueRows: [
            { type: 'service_item', service_item_id: 1, category_name: 'Assurance', service_item_name: 'Audit' },
            { type: 'service_item', service_item_id: 2, category_name: null, service_item_name: 'Tax' },
        ],
        manpowerRows: [
            { entity_key: 'mp_cos', label: 'Delivery', cost_center: 'cost_of_service' },
            { entity_key: 'mp_sales', label: 'Sales', cost_center: 'sales_marketing' },
            { entity_key: 'mp_admin', label: 'Admin', cost_center: 'admin_general' },
        ],
        expenseRows: [{ entity_key: 'exp_2', label: 'Travel', cost_center: 'cost_of_service' }],
        otherRevRows: [], otherRevCostRows: [], cashRows: [], bsRows: [],
        collectionRows: [], expensePayRows: [],
        ...over,
    }
}

let wrappers = []
function open(over = {}, plan = {}) {
    globalThis.route = route
    const w = mount(Page, { props: base(over, plan), global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const norm = (t) => t.replace(/\s+/g, ' ').trim()
const panel = (w, startsWith) => {
    let e = w.findAll('p').find((p) => p.text().startsWith(startsWith)).element
    while (e && !e.querySelector('table')) e = e.parentElement
    return e
}
const PL = 'Income Statement — Variance', CF = 'Cash Flow — Variance', BS = 'Balance Sheet — Variance'
const rowsOf = (w, p) => [...panel(w, p).querySelectorAll('tbody tr')].filter((r) => r.querySelector('td'))
const labelOf = (r) => norm(r.querySelector('td').textContent)
const rowIn = (w, p, label) => rowsOf(w, p).find((r) => labelOf(r) === label)
const has = (w, p, label) => !!rowIn(w, p, label)
const labels = (w, p) => rowsOf(w, p).map(labelOf)
const cells = (r) => [...r.querySelectorAll('td')].slice(1).map((c) => norm(c.textContent))
/** wide layout: month m → [plan, actual, var, note] */
const month = (w, p, label, m) => cells(rowIn(w, p, label)).slice(m * 4, m * 4 + 4)
const setGran = (w, g) => w.findAll('button').find((b) => b.text() === g).trigger('click')
const card = (w, label) => w.findAll('p').find((p) => p.text() === label).element.parentElement
const cardTexts = (w, label) => [...card(w, label).querySelectorAll('p')].map((p) => norm(p.textContent))

let fetchMock
beforeEach(() => { fetchMock = vi.fn(async () => ({ ok: true })); globalThis.fetch = fetchMock })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

describe('Variance report — header and cards', () => {
    test('title, company, plan and currency', () => {
        const w = open()
        expect(w.text()).toContain('Variance Report')
        expect(w.text()).toContain('Master Plan vs Actuals')
        expect(w.text()).toContain('Acme · Plan 2026 · EGP')
    })

    test('links: back to results, and Enter / Update Actuals of the MASTER plan', () => {
        const w = open()
        const href = (t) => w.findAll('a').find((a) => a.text().includes(t)).attributes('href')
        expect(href('Financial Results')).toBe('/companies/7/plans/9/results')
        expect(href('Enter / Update Actuals')).toBe('/companies/7/plans/5/actuals')
        const w2 = open({}, { master_plan_id: null })
        expect(w2.findAll('a').find((a) => a.text().includes('Enter / Update')).attributes('href')).toBe('/companies/7/plans/9/actuals')
    })

    test('summary cards: plan, actual, variance and variance %', () => {
        const w = open()
        expect(cardTexts(w, 'Plan Revenue')[1]).toBe('2,000')
        expect(cardTexts(w, 'Actual Revenue')[1]).toBe('2,000')
        const rv = cardTexts(w, 'Revenue Variance')
        expect(rv[1]).toBe('0'); expect(rv[2]).toBe('+0.0%')
    })

    test('a shortfall shows in brackets with a minus percentage', () => {
        const w = open({ actualData: { ...base().actualData, total_revenue: arr(900, 900), gross_profit: arr(300, 300), net_income: arr(500, 500) } })
        const rv = cardTexts(w, 'Revenue Variance')
        expect(rv[1]).toBe('(200)'); expect(rv[2]).toBe('-10.0%')
        expect(cardTexts(w, 'Gross Profit Variance')[1]).toBe('(600)')
        expect(cardTexts(w, 'Gross Profit Variance')[2]).toBe('-50.0%')
        expect(cardTexts(w, 'Net Income Variance')[1]).toBe('120')
    })

    test('an overshoot has a plus sign; no plan means no percentage', () => {
        const w = open({ actualData: { ...base().actualData, total_revenue: arr(2200) } })
        expect(cardTexts(w, 'Revenue Variance')[2]).toBe('+10.0%')
        const w2 = open({ planData: { ...base().planData, total_revenue: m12() } })
        expect(cardTexts(w2, 'Revenue Variance')[2]).toBe('—')
    })

    test('card top-border colour: ahead of plan, behind plan, on plan', () => {
        const ahead = open({ actualData: { ...base().actualData, total_revenue: arr(5000) } })
        expect(card(ahead, 'Revenue Variance').getAttribute('style')).toContain('var(--fv-text-cyan)')
        const behind = open({ actualData: { ...base().actualData, total_revenue: arr(1) } })
        expect(card(behind, 'Revenue Variance').getAttribute('style')).toContain('--zv-red')
        expect(card(open(), 'Revenue Variance').getAttribute('style')).toContain('var(--fv-text-muted)')
    })
})

describe('Variance report — tabs and views', () => {
    test('P&L first; each tab shows only its own panel', async () => {
        const w = open()
        const d = () => [PL, CF, BS].map((p) => panel(w, p).style.display)
        expect(d()).toEqual(['', 'none', 'none'])
        await w.findAll('button').find((b) => b.text().includes('Cash Flow')).trigger('click')
        expect(d()).toEqual(['none', '', 'none'])
        await w.findAll('button').find((b) => b.text().includes('Balance Sheet')).trigger('click')
        expect(d()).toEqual(['none', 'none', ''])
    })

    test('Monthly: 12 month groups; Annual: Plan / Actual / Variance / Var % / Note', async () => {
        const w = open()
        const th = () => [...panel(w, PL).querySelectorAll('thead tr')].map((r) => [...r.querySelectorAll('th')].map((h) => h.textContent.trim()))
        expect(th()[0]).toEqual(['Line Item', ...MONTHS])
        expect(th()[1].slice(1, 5)).toEqual(['Plan', 'Act', 'Var', 'Note'])
        await setGran(w, 'Annual')
        expect(th().length).toBe(1)
        expect(th()[0].slice(1)).toEqual(['Plan', 'Actual', 'Variance', 'Var %', 'Note'])
    })

    test('Accumulated: same wide layout with YTD headings', async () => {
        const w = open()
        await setGran(w, 'Accumulated')
        const sub = [...panel(w, PL).querySelectorAll('thead tr')][1]
        expect([...sub.querySelectorAll('th')].slice(1, 4).map((h) => h.textContent.trim())).toEqual(['YTD Plan', 'YTD Act', 'YTD Var'])
        expect(w.text()).toContain('Accumulated YTD view')
    })

    test('Monthly cells: plan, actual and actual − plan, per month', () => {
        const w = open()
        expect(month(w, PL, 'Net Revenue', 0).slice(0, 3)).toEqual(['1,000', '900', '(100)'])
        expect(month(w, PL, 'Net Revenue', 1).slice(0, 3)).toEqual(['1,000', '1,100', '100'])
        expect(month(w, PL, 'Net Revenue', 2).slice(0, 3)).toEqual(['0', '0', '0'])
    })

    test('Accumulated cells: running totals', async () => {
        const w = open()
        await setGran(w, 'Accumulated')
        expect(month(w, PL, 'Net Revenue', 0).slice(0, 3)).toEqual(['1,000', '900', '(100)'])
        expect(month(w, PL, 'Net Revenue', 1).slice(0, 3)).toEqual(['2,000', '2,000', '0'])
        expect(month(w, PL, 'Net Revenue', 5).slice(0, 3)).toEqual(['2,000', '2,000', '0'])
    })

    test('Annual cells: year totals, variance and variance %', async () => {
        const w = open({ actualData: { ...base().actualData, net_revenue: arr(900, 900) } })
        await setGran(w, 'Annual')
        expect(cells(rowIn(w, PL, 'Net Revenue')).slice(0, 4)).toEqual(['2,000', '1,800', '(200)', '-10.0%'])
    })

    test('a zero plan gives no percentage', async () => {
        const w = open()
        await setGran(w, 'Annual')
        expect(cells(rowIn(w, PL, 'EBITDA')).slice(0, 4)).toEqual(['900', '0', '(900)', '-100.0%'])
        expect(cells(rowIn(w, PL, 'Corporate Income Tax (22.5%)')).slice(0, 4)).toEqual(['0', '0', '0', '—'])
    })
})

describe('Variance report — P&L rows', () => {
    test('revenue by service, totals, cost groups and the tax rate', () => {
        const w = open()
        const l = labels(w, PL)
        for (const x of ['Revenue', 'Assurance — Audit', 'Tax', 'Net Revenue', 'Total Revenue', 'Total Cost of Service', 'GROSS PROFIT', 'Total Sales & Marketing',
            'Total Admin & General', 'EBITDA', 'Depreciation (Fixed Assets)', 'EBIT', 'Finance Costs', 'FA Loan Interest', 'ODA Interest Expense',
            'Earnings Before Tax (EBT)', 'Corporate Income Tax (22.5%)', 'Net Income (After Tax)']) expect(l.some((t) => t.replace(/^[▾▸] /, '') === x), x).toBe(true)
        expect(month(w, PL, 'Assurance — Audit', 0).slice(0, 3)).toEqual(['700', '600', '(100)'])
    })

    test('each cost centre holds its own departments and expenses', () => {
        const w = open()
        const l = labels(w, PL)
        const at = (x) => l.findIndex((t) => t.replace(/^[▾▸] /, '') === x)
        expect(at('👥 Delivery')).toBeGreaterThan(at('Cost of Service')); expect(at('👥 Delivery')).toBeLessThan(at('Total Cost of Service'))
        expect(at('Travel')).toBeGreaterThan(at('Cost of Service')); expect(at('Travel')).toBeLessThan(at('Total Cost of Service'))
        expect(at('👥 Sales')).toBeGreaterThan(at('Sales & Marketing')); expect(at('👥 Sales')).toBeLessThan(at('Total Sales & Marketing'))
        expect(at('👥 Admin')).toBeGreaterThan(at('Admin & General')); expect(at('👥 Admin')).toBeLessThan(at('Total Admin & General'))
    })

    test('a group header is the sum of its children', () => {
        const w = open()
        const g = labels(w, PL).findIndex((t) => /Cost of Service/.test(t) && /[▾▸]/.test(t))
        const head = rowsOf(w, PL)[g]
        expect(cells(head).slice(0, 3)).toEqual(['400', '0', '(400)'])       // Delivery 300 + Travel 100, no actuals
    })

    test('clicking a group hides / shows its children; Expand All opens everything', async () => {
        const w = open()
        const head = () => rowsOf(w, PL).find((r) => /Cost of Service/.test(labelOf(r)) && /[▾▸]/.test(labelOf(r)))
        const child = () => rowIn(w, PL, '👥 Delivery')
        expect(child().style.display).toBe('')
        expect(labelOf(head())).toContain('▾')
        head().dispatchEvent(new Event('click')); await flushPromises()
        expect(labelOf(head())).toContain('▸')
        expect(child().style.display).toBe('none')
        await w.findAll('button').find((b) => b.text().includes('Expand All')).trigger('click')
        expect(child().style.display).toBe('')
        expect(w.findAll('button').find((b) => b.text().includes('Collapse All'))).toBeTruthy()
    })

    test('by customer: service group with its customers; new customers in one "New Customers" parent with a sub-row each', () => {
        const w = open({
            revenueRows: [
                { type: 'service_header', service_item_id: 1, category_name: 'Assurance', service_item_name: 'Audit' },
                { type: 'customer', customer_id: 11, customer_name: 'Nile Co', service_item_id: 1 },
                { type: 'customer', customer_id: null, customer_name: null, is_new_customer: true, new_customer_slot: 2, service_item_id: 1 },
                { type: 'customer', customer_id: null, customer_name: 'Delta Tech', new_customer_name: 'Delta Tech', is_new_customer: true, new_customer_slot: 3, service_item_id: 1 },
            ],
            planData: { ...base().planData, rev_c_11_s_1: arr(500), rev_newc_2: arr(200), rev_newc_3: arr(300) },
            actualData: { ...base().actualData, rev_c_11_s_1: arr(450), rev_newc_2: arr(0), rev_newc_3: arr(320) },
        }, { plan_basis: 'by_customer' })
        // the service group holds only the existing customers
        const head = rowsOf(w, PL).find((r) => /Assurance — Audit/.test(labelOf(r)))
        expect(cells(head).slice(0, 3)).toEqual(['500', '450', '(50)'])
        expect(month(w, PL, 'Nile Co', 0).slice(0, 3)).toEqual(['500', '450', '(50)'])
        // new customers: a parent row with the total, one sub-row per new customer
        const parent = rowsOf(w, PL).find((r) => /New Customers — Total/.test(labelOf(r)))
        expect(cells(parent).slice(0, 3)).toEqual(['500', '320', '(180)'])
        expect(month(w, PL, 'New Customer 2', 0).slice(0, 3)).toEqual(['200', '0', '(200)'])
        expect(month(w, PL, 'Delta Tech', 0).slice(0, 3)).toEqual(['300', '320', '20'])
    })

    test('other revenues and their costs only when there are rows', () => {
        expect(has(open(), PL, 'Total Other Revenue')).toBe(false)
        const w = open({
            otherRevRows: [{ entity_key: 'orev_5', label: 'Mgmt fee' }], otherRevCostRows: [{ entity_key: 'orev_cost_6', label: 'Commission', cost_center: 'cost_of_service' }],
            planData: { ...base().planData, orev_5: arr(80), other_rev_net: arr(80), orev_cost_6: arr(30) },
        })
        expect(month(w, PL, 'Mgmt fee', 0)[0]).toBe('80')
        expect(has(w, PL, 'Total Other Revenue')).toBe(true)
        expect(month(w, PL, '📦 Commission', 0)[0]).toBe('30')
    })

    test('employee bonus line shows when plan or actual has any bonus', () => {
        expect(has(open(), PL, 'Employee Bonus')).toBe(false)
        expect(has(open({ planData: { ...base().planData, employee_bonus: arr(40) } }), PL, 'Employee Bonus')).toBe(true)
        expect(has(open({ actualData: { ...base().actualData, employee_bonus: arr(0, 25) } }), PL, 'Employee Bonus')).toBe(true)
    })

    test('ROU, lease interest and other income show only when the PLAN has figures', () => {
        const none = open()
        for (const x of ['ROU Asset Amortization (IFRS 16)', 'Other Income', 'Lease Interest Expense (IFRS 16)']) expect(has(none, PL, x)).toBe(false)
        const w = open({ planData: { ...base().planData, rou_amortization: arr(5), lt_dividends: arr(9), lease_interest: arr(2) } })
        expect(has(w, PL, 'ROU Asset Amortization (IFRS 16)')).toBe(true)
        expect(has(w, PL, 'Other Income')).toBe(true)
        expect(has(w, PL, 'Dividends from Long-Term Investments')).toBe(true)
        expect(has(w, PL, 'Lease Interest Expense (IFRS 16)')).toBe(true)
        const loss = open({ planData: { ...base().planData, lt_dividends: arr(-9) } })
        expect(has(loss, PL, 'Loss from Long-Term Investments')).toBe(true)
    })
})

describe('Variance report — Cash Flow rows', () => {
    test('standard lines and totals', () => {
        const w = open()
        expect(has(w, CF, 'Cash Collected from Services')).toBe(true)
        expect(has(w, CF, 'Net Salary Payment')).toBe(true)
        expect(has(w, CF, 'Operating Expenses Paid')).toBe(true)
        for (const x of ['AR Collection — Opening Balance', 'Notes Receivable — Opening Balance', 'Other Revenue Cash Collected', 'Salary Taxes Payment',
            'Social Insurance Payment', 'VAT Payment', 'Corporate Tax Payment', 'Total Cash Inflows', 'Total Cash Outflows', 'Net Cash Movement']) expect(has(w, CF, x), x).toBe(true)
        expect(month(w, CF, 'Total Cash Inflows', 0).slice(0, 3)).toEqual(['900', '800', '(100)'])
        expect(month(w, CF, 'Cash Collected from Services', 0)[0]).toBe('900')
    })

    test('optional lines appear only when the plan has figures', () => {
        const w = open()
        for (const x of ['Dividends from Long-Term Investments', 'Proceeds from LT Investment Settlement', 'Loan Withdrawal — Fixed Assets', 'ODA / Overdraft Drawdown',
            'Extra Equity Injection', 'Employee Bonus Payment', 'Other Revenue Cost Payments', 'Fixed Assets — Supplier Payment', 'FA Loan — Principal Installment',
            'FA Loan — Interest Payment', 'ODA Settlement', 'ODA Interest Payment', 'Accounts Payable — Opening Balance', 'Notes Payable — Opening Balance',
            'Lease Rent Payments (IFRS 16)', 'Other Creditors — Opening Balance', 'Loan Installment — Opening Balance', 'Other LT Liabilities — Opening Balance']) expect(has(w, CF, x), x).toBe(false)
        const keys = { cash_lt_dividends_received: 'Dividends from Long-Term Investments', cash_lt_settlement_received: 'Proceeds from LT Investment Settlement',
            cash_fa_loan_drawn: 'Loan Withdrawal — Fixed Assets', cash_oda_drawdown: 'ODA / Overdraft Drawdown', cash_extra_equity: 'Extra Equity Injection',
            cash_fa_payment: 'Fixed Assets — Supplier Payment', cash_fa_loan_principal: 'FA Loan — Principal Installment', cash_fa_loan_interest: 'FA Loan — Interest Payment',
            cash_oda_settlement: 'ODA Settlement', cash_oda_interest: 'ODA Interest Payment', cash_ap_paid: 'Accounts Payable — Opening Balance',
            cash_np_paid: 'Notes Payable — Opening Balance', cash_lease_rent_paid: 'Lease Rent Payments (IFRS 16)', cash_other_creditors_paid: 'Other Creditors — Opening Balance',
            cash_ob_loans_paid: 'Loan Installment — Opening Balance', cash_ob_other_lt_paid: 'Other LT Liabilities — Opening Balance' }
        const planData = { ...base().planData, ...Object.fromEntries(Object.keys(keys).map((k) => [k, arr(3)])) }
        const w2 = open({ planData })
        Object.values(keys).forEach((x) => expect(has(w2, CF, x), x).toBe(true))
    })

    test('bonus and other-revenue cost payments also show when only the actuals have them', () => {
        const w = open({ actualData: { ...base().actualData, cash_bonus_paid: arr(0, 7), cash_other_rev_cost_paid: arr(4) } })
        expect(has(w, CF, 'Employee Bonus Payment')).toBe(true)
        expect(has(w, CF, 'Other Revenue Cost Payments')).toBe(true)
    })

    test('named collection and expense-payment lines carry plan figures and always 0 actual', () => {
        const w = open({
            collectionRows: [{ label: 'Nile Co', plan_key: 'cf_col_0' }, { label: 'Delta Co', plan_key: 'cf_col_1' }],
            planData: { ...base().planData, cf_col_0: arr(500), cf_col_1: arr(400) },
            expensePayRows: [{ label: 'Rent paid', plan_monthly: arr(60), plan_annual: 720 }],
        })
        expect(has(w, CF, 'Collections from Services')).toBe(true)
        expect(has(w, CF, 'Cash Collected from Services')).toBe(false)
        expect(month(w, CF, 'Nile Co', 0).slice(0, 3)).toEqual(['500', '0', '(500)'])
        expect(month(w, CF, 'Delta Co', 0)[0]).toBe('400')
        expect(has(w, CF, 'Operating Expense Payments')).toBe(true)
        expect(has(w, CF, 'Operating Expenses Paid')).toBe(false)
        expect(month(w, CF, 'Rent paid', 0).slice(0, 3)).toEqual(['60', '0', '(60)'])
    })
})

describe('Variance report — Balance Sheet', () => {
    test('monthly: plan, actual and variance per month-end', () => {
        const w = open()
        expect(month(w, BS, 'Cash & Bank', 3).slice(0, 3)).toEqual(['500', '450', '(50)'])
        expect(month(w, BS, 'Total Assets', 0).slice(0, 3)).toEqual(['600', '550', '(50)'])
    })

    test('optional lines only with a plan balance', () => {
        const w = open()
        for (const x of ['Long-Term Investments', 'Right-of-Use Assets (IFRS 16)', 'Other Long-Term Assets', 'Notes Receivable', 'Lease Rent Liability (IFRS 16)', 'Notes Payable']) expect(has(w, BS, x), x).toBe(false)
        const w2 = open({ planData: { ...base().planData, bs_lt_investments: m12(1), bs_rou_assets: m12(1), bs_other_lt_assets: m12(1), bs_notes_receivable: m12(1), bs_lease_liability: m12(1), bs_notes_payable: m12(1) } })
        for (const x of ['Long-Term Investments', 'Right-of-Use Assets (IFRS 16)', 'Other Long-Term Assets', 'Notes Receivable', 'Lease Rent Liability (IFRS 16)', 'Notes Payable']) expect(has(w2, BS, x), x).toBe(true)
    })

    test('Annual shows the December position, NOT the sum of twelve month-ends', async () => {
        const w = open()
        await setGran(w, 'Annual')
        expect(cells(rowIn(w, BS, 'Cash & Bank')).slice(0, 4)).toEqual(['500', '450', '(50)', '-10.0%'])
        expect(cells(rowIn(w, BS, 'Total Assets')).slice(0, 3)).toEqual(['600', '550', '(50)'])
    })

    test('Annual uses December even when the year-end differs from the other months', async () => {
        const cash = [...m12(500).slice(0, 11), 800]
        const w = open({ planData: { ...base().planData, bs_cash: cash }, actualData: { ...base().actualData, bs_cash: [...m12(450).slice(0, 11), 700] } })
        await setGran(w, 'Annual')
        expect(cells(rowIn(w, BS, 'Cash & Bank')).slice(0, 3)).toEqual(['800', '700', '(100)'])
    })

    test('Accumulated on the balance sheet also shows the year-end figures', async () => {
        const w = open()
        await setGran(w, 'Accumulated')
        expect(cells(rowIn(w, BS, 'Cash & Bank')).slice(0, 3)).toEqual(['500', '450', '(50)'])
    })
})

describe('Variance report — notes', () => {
    const noteBtn = (w, p, label, m) => {
        const r = rowIn(w, p, label)
        const btns = [...r.querySelectorAll('button')]
        return btns[m]      // monthly: one note button per month ; annual: a single one
    }
    const clickNote = async (...a) => { noteBtn(...a).click(); await flushPromises() }
    const modal = () => document.body.querySelector('.fixed') ?? [...document.body.querySelectorAll('div')].find((d) => d.textContent.includes('Save Note') && getComputedStyle(d).position === 'fixed')
    const area = (ph) => document.body.querySelector(`textarea[placeholder^="${ph}"]`)

    test('notes already saved show 📝, empty rows show ✎', () => {
        const w = open({ savedNotes: { 'tot_net_revenue_2': { note: 'Late invoices', action: '' }, 'tot_gp_annual': { note: '', action: 'Review pricing' }, 'tot_cos_1': { note: '  ', action: '' } } })
        expect(noteBtn(w, PL, 'Net Revenue', 1).textContent.trim()).toBe('📝')       // March (2)? month 2 = Feb → index 1
        expect(noteBtn(w, PL, 'Net Revenue', 0).textContent.trim()).toBe('✎')
        expect(noteBtn(w, PL, 'Total Cost of Service', 0).textContent.trim()).toBe('✎')   // blank text does not count
    })

    test('an action alone also counts as a note (annual)', async () => {
        const w = open({ savedNotes: { 'tot_gp_annual': { note: '', action: 'Review pricing' } } })
        await setGran(w, 'Annual')
        expect(noteBtn(w, PL, 'GROSS PROFIT', 0).textContent.trim()).toBe('📝')
    })

    test('clicking opens the pop-up for that row and month, pre-filled with the saved note', async () => {
        const w = open({ savedNotes: { 'tot_net_revenue_2': { note: 'Late invoices', action: 'Chase clients' } } })
        await clickNote(w, PL, 'Net Revenue', 1)
        expect(norm(document.body.textContent)).toContain('Net Revenue · Feb')
        expect(area('What caused').value).toBe('Late invoices')
        expect(area('What action').value).toBe('Chase clients')
    })

    test('annual notes are titled "Annual"', async () => {
        const w = open()
        await setGran(w, 'Annual')
        await clickNote(w, PL, 'EBITDA', 0)
        expect(norm(document.body.textContent)).toContain('EBITDA · Annual')
    })

    test('Cancel and × close the pop-up without saving', async () => {
        const w = open()
        await clickNote(w, PL, 'Net Revenue', 0)
        ;[...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cancel').click(); await flushPromises()
        expect(area('What caused')).toBeNull()
        expect(fetchMock).not.toHaveBeenCalled()
    })

    test('Save posts the note and action for that row and month, then closes and shows 📝', async () => {
        const w = open()
        await clickNote(w, PL, 'Net Revenue', 0)
        area('What caused').value = 'Late invoices'; area('What caused').dispatchEvent(new Event('input'))
        area('What action').value = 'Chase clients'; area('What action').dispatchEvent(new Event('input'))
        ;[...document.body.querySelectorAll('button')].find((b) => b.textContent.includes('Save Note')).click(); await flushPromises()
        const [url, opts] = fetchMock.mock.calls[0]
        expect(url).toBe('/companies/7/plans/9/variance-note')
        expect(opts.method).toBe('POST')
        expect(JSON.parse(opts.body)).toEqual({ row_key: 'tot_net_revenue', month: 1, note: 'Late invoices', action: 'Chase clients' })
        expect(opts.headers['Content-Type']).toBe('application/json')
        expect(area('What caused')).toBeNull()
        expect(noteBtn(w, PL, 'Net Revenue', 0).textContent.trim()).toBe('📝')
    })

    test('an annual note is sent with month null', async () => {
        const w = open()
        await setGran(w, 'Annual')
        await clickNote(w, PL, 'GROSS PROFIT', 0)
        ;[...document.body.querySelectorAll('button')].find((b) => b.textContent.includes('Save Note')).click(); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toMatchObject({ row_key: 'tot_gp', month: null })
    })

    test('notes on a group header or a detail row use their own key', async () => {
        const w = open()
        await clickNote(w, PL, '👥 Delivery', 2)
        ;[...document.body.querySelectorAll('button')].find((b) => b.textContent.includes('Save Note')).click(); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toMatchObject({ row_key: 'mp_mp_cos', month: 3 })
    })

    test('"Saving…" shows while the request is out, and a second click is ignored', async () => {
        let done; fetchMock.mockReturnValue(new Promise((r) => { done = r }))
        const w = open()
        await clickNote(w, PL, 'Net Revenue', 0)
        const save = () => [...document.body.querySelectorAll('button')].find((b) => /Save Note|Saving/.test(b.textContent))
        save().click(); await flushPromises()
        expect(save().textContent.trim()).toBe('Saving…')
        expect(save().disabled).toBe(true)
        save().click(); await flushPromises()
        expect(fetchMock).toHaveBeenCalledTimes(1)
        done({ ok: true }); await flushPromises()
        expect(area('What caused')).toBeNull()
    })

    const save = () => [...document.body.querySelectorAll('button')].find((b) => /Save Note|Saving/.test(b.textContent))

    test('a network failure keeps the pop-up open, says so, and lets the user try again', async () => {
        fetchMock.mockRejectedValueOnce(new Error('offline'))
        const w = open()
        await clickNote(w, PL, 'Net Revenue', 0)
        area('What caused').value = 'Late invoices'; area('What caused').dispatchEvent(new Event('input'))
        save().click(); await flushPromises()
        expect(area('What caused')).not.toBeNull()
        expect(area('What caused').value).toBe('Late invoices')           // nothing typed is lost
        expect(document.body.textContent).toContain('The note could not be saved')
        expect(save().textContent).toContain('Save Note')
        expect(noteBtn(w, PL, 'Net Revenue', 0).textContent.trim()).toBe('✎')
        save().click(); await flushPromises()                              // second try works
        expect(area('What caused')).toBeNull()
        expect(noteBtn(w, PL, 'Net Revenue', 0).textContent.trim()).toBe('📝')
    })

    test('a refusal from the server (e.g. session expired) is not shown as saved', async () => {
        fetchMock.mockResolvedValueOnce({ ok: false, status: 419 })
        const w = open()
        await clickNote(w, PL, 'Net Revenue', 0)
        save().click(); await flushPromises()
        expect(area('What caused')).not.toBeNull()
        expect(document.body.textContent).toContain('The note could not be saved')
        expect(noteBtn(w, PL, 'Net Revenue', 0).textContent.trim()).toBe('✎')
    })

    test('the error message is gone when the pop-up is opened again', async () => {
        fetchMock.mockResolvedValueOnce({ ok: false })
        const w = open()
        await clickNote(w, PL, 'Net Revenue', 0)
        save().click(); await flushPromises()
        ;[...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cancel').click(); await flushPromises()
        await clickNote(w, PL, 'Net Revenue', 1)
        expect(document.body.textContent).not.toContain('The note could not be saved')
    })
})
