// ══════════════════════════════════════════════════════════════════
//  businessUnitPages.test.js
//
//  Business Unit P&L (Pages/FinancialPlan/BusinessUnitPL.vue) and
//  BU Variance (Pages/FinancialPlan/BUVarianceReport.vue):
//   - "No business units" message
//   - a tab per BU, with the revenue / variance next to its name
//   - income statement rows, groups that open and close, conditional blocks
//   - Monthly / Annual figures, brackets for negatives
//   - BU P&L: allocation boxes, total must be 100 %, Save Allocation
//   - BU Variance: plan / actual / variance triples and summary cards
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import BuPL from '../../resources/js/Pages/FinancialPlan/BusinessUnitPL.vue'
import BuVar from '../../resources/js/Pages/FinancialPlan/BUVarianceReport.vue'
import { route, router } from './_pageHelpers.js'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const m12 = (v = 0) => Array(12).fill(v)
const jan = (v) => [v, ...Array(11).fill(0)]

/** one BU's figures; `k` scales everything so two BUs differ */
function bu(k = 1, o = {}) {
    const A = { revenue: 1000 * k, direct_expenses: 0, cos_manpower: 200 * k, cos_expenses: 100 * k, gross_profit: 700 * k, sales_manpower: 0, sales_expenses: 0, total_sales: 0,
        admin_manpower: 0, admin_expenses: 0, total_admin: 0, employee_bonus: 0, ebitda: 700 * k, depreciation: 50 * k, rou_amortization: 0, total_da: 50 * k, ebit: 650 * k,
        finance_costs: 20 * k, ebt: 630 * k, income_tax: 0, net_income: 630 * k, ...(o.annual ?? {}) }
    const out = { rev_share_pct: 50, alloc_pct: 40,
        revenue: jan(A.revenue), direct_expenses: jan(A.direct_expenses), cos_manpower: jan(A.cos_manpower), cos_expenses: jan(A.cos_expenses), gross_profit: jan(A.gross_profit),
        sales_manpower: jan(A.sales_manpower), sales_expenses: jan(A.sales_expenses), total_sales: jan(A.total_sales),
        admin_manpower: jan(A.admin_manpower), admin_expenses: jan(A.admin_expenses), total_admin: jan(A.total_admin), employee_bonus: jan(A.employee_bonus),
        ebitda: jan(A.ebitda), depreciation: jan(A.depreciation), rou_amortization: jan(A.rou_amortization), total_da: jan(A.total_da), ebit: jan(A.ebit),
        finance_costs: jan(A.finance_costs), ebt: jan(A.ebt), income_tax: jan(A.income_tax), net_income: jan(A.net_income),
        revenue_lines: [{ label: 'Audit', monthly: jan(600 * k), annual: 600 * k }, { label: 'Tax', monthly: jan(400 * k), annual: 400 * k }],
        cos_manpower_lines: [{ label: 'Delivery team', monthly: jan(200 * k), annual: 200 * k }],
        cos_expense_lines: [{ label: 'Travel', monthly: jan(100 * k), annual: 100 * k }],
        sales_mp_lines: [{ label: 'Sales team', monthly: jan(80 * k), annual: 80 * k }], sales_exp_lines: [{ label: 'Ads', monthly: jan(20 * k), annual: 20 * k }],
        admin_mp_lines: [{ label: 'Admin team', monthly: jan(60 * k), annual: 60 * k }], admin_exp_lines: [{ label: 'Rent', monthly: jan(40 * k), annual: 40 * k }],
        bonus_lines: [{ label: 'Audit — Senior', monthly: jan(30 * k), annual: 30 * k }],
        annual: A, ...o }
    out.annual = A
    return out
}
const withBlocks = (k = 1) => bu(k, { annual: {
    total_sales: 100 * k, sales_manpower: 80 * k, sales_expenses: 20 * k, total_admin: 100 * k, admin_manpower: 60 * k, admin_expenses: 40 * k,
    employee_bonus: 30 * k, rou_amortization: 5 * k, income_tax: 150 * k } })

let wrappers = []
function mountPage(C, props) {
    globalThis.route = route
    const w = mount(C, { props, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const norm = (t) => t.replace(/\s+/g, ' ').trim()
const common = (o = {}) => ({
    company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', plan_year: 2026, study_currency: 'EGP', stage_label: 'Master Plan' },
    planNav: {}, monthLabels: MONTHS, businessUnits: ['Cairo', 'Dubai'], noBUs: false, corporateTaxRate: 22.5, ...o,
})
const plProps = (o = {}) => common({ buData: { Cairo: bu(1), Dubai: bu(2) }, allocation: { Cairo: 60, Dubai: 40 }, companyDepreciation: m12(10), companyRouAmort: m12(2), companyFinanceCosts: m12(5), ...o })
const varProps = (o = {}) => {
    const p = { Cairo: bu(1), Dubai: bu(2) }
    const a = { Cairo: bu(1, { annual: { revenue: 900, gross_profit: 650, net_income: 600 } }), Dubai: bu(2) }
    a.Cairo.revenue = jan(900); a.Cairo.revenue_lines = [{ label: 'Audit', monthly: jan(500), annual: 500 }, { label: 'Tax', monthly: jan(400), annual: 400 }]
    const v = {}
    for (const b of Object.keys(p)) {
        v[b] = {}
        for (const key of Object.keys(p[b])) {
            if (key === 'annual') v[b].annual = Object.fromEntries(Object.keys(p[b].annual).map((x) => [x, (a[b].annual[x] ?? 0) - (p[b].annual[x] ?? 0)]))
            else if (Array.isArray(p[b][key]) && typeof p[b][key][0] === 'number') v[b][key] = p[b][key].map((x, i) => (a[b][key]?.[i] ?? 0) - x)
            else if (key.endsWith('_lines')) v[b][key] = p[b][key].map((l, i) => ({ label: l.label, monthly: l.monthly.map((x, j) => ((a[b][key]?.[i]?.monthly?.[j]) ?? 0) - x), annual: ((a[b][key]?.[i]?.annual) ?? 0) - l.annual }))
        }
    }
    return common({ planData: p, actualData: a, varianceData: v, allocation: {}, companyDepreciation: [], companyRouAmort: [], companyFinanceCosts: [], ...o })
}

const rowsOf = (w) => [...document.body.querySelectorAll('[style*="display"]')].length && w.findAll('table').filter((t) => t.isVisible?.() !== false)
const visibleTable = (w) => w.findAll('table').find((t) => { let e = t.element; while (e && e !== w.element) { if (e.style?.display === 'none') return false; e = e.parentElement } return true })
const tableRows = (w) => [...visibleTable(w).element.querySelectorAll('tbody tr')].filter((r) => r.querySelector('td'))
const labelOf = (r) => norm(r.querySelector('td').textContent)
const rowByLabel = (w, label) => tableRows(w).find((r) => labelOf(r).replace(/^[▼▶] /, '') === label)
const cells = (r) => [...r.querySelectorAll('td')].slice(1).map((c) => norm(c.textContent))
const labels = (w) => tableRows(w).map((r) => labelOf(r).replace(/^[▼▶] /, ''))
const has = (w, l) => labels(w).includes(l)
const tab = (w, name) => w.findAll('button').find((b) => b.text().startsWith(name))
const btn = (w, t) => w.findAll('button').find((b) => b.text().includes(t))

beforeEach(() => { router.post.mockClear() })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

// ══════════════════════════════════════════════════════════════════
describe('Business unit P&L', () => {
    const open = (o = {}) => mountPage(BuPL, plProps(o))

    test('header: title, stage, company, plan, year, currency, back link', () => {
        const w = open()
        expect(w.text()).toContain('Business Unit P&L')
        expect(w.text()).toContain('Master Plan')
        expect(w.text()).toContain('Acme · Plan 2026 · 2026 · EGP')
        expect(w.findAll('a').find((a) => a.text().includes('Financial Results')).attributes('href')).toBe('/companies/7/plans/9/results')
    })

    test('without business units a message and a link to the company settings are shown', () => {
        const w = open({ noBUs: true, businessUnits: [], buData: {} })
        expect(w.text()).toContain('No Business Units Defined')
        expect(w.findAll('a').find((a) => a.text().includes('Company Settings')).attributes('href')).toBe('/companies/7/settings')
        expect(w.find('table').exists()).toBe(false)
        expect(w.text()).not.toContain('Save Allocation')
    })

    test('one tab per BU with its annual revenue in short form; first BU shown first', async () => {
        const w = open({ buData: { Cairo: bu(1), Dubai: bu(2) } })
        expect(tab(w, 'Cairo').text()).toContain('1K')
        expect(tab(w, 'Dubai').text()).toContain('2K')
        expect(w.text()).toContain('Cairo — Income Statement')
        const panels = w.findAll('div').filter((d) => d.attributes('style')?.includes('display: none'))
        expect(panels.length).toBeGreaterThan(0)
        await tab(w, 'Dubai').trigger('click')
        expect(visibleTable(w).element.closest('div[style]')).toBeTruthy()
        expect(w.findAll('p').filter((p) => p.text().includes('Income Statement')).some((p) => p.text().startsWith('Dubai'))).toBe(true)
    })

    test('revenue on a tab is shown in thousands and millions', () => {
        const w = open({ buData: { Cairo: bu(1000), Dubai: bu(0.1) } })
        expect(tab(w, 'Cairo').text()).toContain('1.0M')
        expect(tab(w, 'Dubai').text()).toContain('100')
    })

    test('the table lists the standard lines in order and the BU percentages', () => {
        const w = open()
        const l = labels(w)
        const order = ['REVENUE', 'Service Revenue', 'Total Revenue', 'COST OF SERVICE', 'Direct Customer Expenses', 'COS Manpower', 'COS Expenses', 'Gross Profit',
            'EBITDA', 'DEPRECIATION & AMORTIZATION', 'Depreciation (40% allocation)', 'Total D&A', 'EBIT', 'FINANCE COSTS', 'Finance Costs (40% allocation base)',
            'Earnings Before Tax (EBT)', 'Net Income']
        const idx = order.map((o) => l.indexOf(o))
        expect(idx.every((i) => i >= 0), JSON.stringify(order.filter((o, i) => idx[i] < 0))).toBe(true)
        expect([...idx].sort((a, b) => a - b)).toEqual(idx)
        expect(w.text()).toContain('Revenue share: 50%')
        expect(w.text()).toContain('Dep allocation: 40%')
    })

    test('the reconciliation panel shows company vs units and flags a difference', () => {
        const w = open({ reconciliation: [
            { label: 'EBITDA', company: 1000, business_units: 1000, difference: 0 },
            { label: 'Net income', company: 800, business_units: 700, difference: -100 },
        ] })
        const t = w.find('[data-test="reconciliation"]').text()
        expect(t).toContain('EBITDA')
        expect(t).toContain('✓ 0')
        expect(t).toContain('(100)')
    })

    test('without reconciliation data the panel is hidden', () => {
        expect(open().find('[data-test="reconciliation"]').exists()).toBe(false)
    })

    test('Annual figures, with negatives in brackets', () => {
        const w = open({ buData: { Cairo: bu(1, { annual: { net_income: -250, ebt: 0 } }), Dubai: bu(2) } })
        expect(cells(rowByLabel(w, 'Total Revenue'))).toEqual(['1,000'])
        expect(cells(rowByLabel(w, 'Gross Profit'))).toEqual(['700'])
        expect(cells(rowByLabel(w, 'Net Income'))).toEqual(['(250)'])
        expect(cells(rowByLabel(w, 'Earnings Before Tax (EBT)'))).toEqual(['0'])
    })

    test('Monthly: twelve columns with each month\'s figure', async () => {
        const w = open()
        await btn(w, 'Monthly').trigger('click')
        const heads = [...visibleTable(w).element.querySelectorAll('thead th')].map((h) => h.textContent.trim())
        expect(heads).toEqual(['Line Item', ...MONTHS])
        const c = cells(rowByLabel(w, 'Total Revenue'))
        expect(c.length).toBe(12)
        expect(c[0]).toBe('1,000'); expect(c[1]).toBe('0')
        await btn(w, 'Annual').trigger('click')
        expect(cells(rowByLabel(w, 'Total Revenue')).length).toBe(1)
    })

    test('the revenue group is open at first; clicking hides and shows the service lines', async () => {
        const w = open()
        const group = () => tableRows(w).find((r) => labelOf(r).includes('Service Revenue'))
        const audit = () => tableRows(w).find((r) => labelOf(r) === '· Audit')
        expect(labelOf(group())).toContain('▼')
        expect(audit().style.display).toBe('')
        expect(cells(audit())).toEqual(['600'])
        group().dispatchEvent(new Event('click')); await flushPromises()
        expect(labelOf(group())).toContain('▶')
        expect(audit().style.display).toBe('none')
        group().dispatchEvent(new Event('click')); await flushPromises()
        expect(audit().style.display).toBe('')
    })

    test('cost groups start closed, open on click, and "Expand All" opens every group of that BU only', async () => {
        const w = open()
        const delivery = () => tableRows(w).find((r) => labelOf(r) === '· Delivery team')
        expect(delivery().style.display).toBe('none')
        await btn(w, 'Expand All').trigger('click')
        expect(delivery().style.display).toBe('')
        expect(btn(w, 'Collapse All')).toBeTruthy()
        await tab(w, 'Dubai').trigger('click')
        expect(btn(w, 'Expand All')).toBeTruthy()                          // Dubai has its own state
        expect(tableRows(w).find((r) => labelOf(r) === '· Delivery team').style.display).toBe('none')
    })

    test('blocks with no figures are left out; blocks with figures appear', () => {
        const none = open()
        for (const x of ['SALES & MARKETING', 'Total Sales & Marketing', 'GENERAL & ADMINISTRATION', 'Total G&A', 'EMPLOYEE BONUS', 'INCOME TAX']) expect(has(none, x), x).toBe(false)
        expect(has(none, 'ROU Amortization (40% allocation)')).toBe(false)
        const w = open({ buData: { Cairo: withBlocks(1), Dubai: withBlocks(2) } })
        for (const x of ['SALES & MARKETING', 'Sales Manpower', 'Sales Expenses', 'Total Sales & Marketing', 'GENERAL & ADMINISTRATION', 'Admin Manpower', 'Admin Expenses',
            'Total G&A', 'EMPLOYEE BONUS', 'Employee Bonus', 'ROU Amortization (40% allocation)', 'INCOME TAX', 'Corporate Tax (22.5% — December)']) expect(has(w, x), x).toBe(true)
        expect(cells(rowByLabel(w, 'Corporate Tax (22.5% — December)'))).toEqual(['150'])
        expect(cells(rowByLabel(w, 'Total G&A'))).toEqual(['100'])
    })

    test('a manpower-only or expense-only block shows just that group', () => {
        const only = bu(1, { annual: { total_sales: 80, sales_manpower: 80, sales_expenses: 0 } })
        const w = open({ buData: { Cairo: only, Dubai: bu(2) } })
        expect(has(w, 'Sales Manpower')).toBe(true)
        expect(has(w, 'Sales Expenses')).toBe(false)
    })

    test('allocation boxes start from the saved percentages and the total is shown', () => {
        const w = open()
        const inputs = w.findAll('input[type=number]')
        expect(inputs.map((i) => i.element.value)).toEqual(['60', '40'])
        expect(w.text()).toContain('100.00%')
    })

    test('company totals: depreciation (incl. ROU), finance costs and the tax rate', () => {
        const w = open()
        expect(w.text()).toContain('144 EGP / year')                       // (10 + 2) × 12
        expect(w.text()).toContain('60 EGP / year')                        // 5 × 12
        expect(w.text()).toContain('22.5%')
    })

    test('the total turns red and Save is off unless it is exactly 100 %', async () => {
        const w = open()
        const save = () => btn(w, 'Save Allocation')
        expect(save().attributes('disabled')).toBeUndefined()
        const total = () => w.findAll('p').find((p) => /^\d+\.\d\d%$/.test(p.text()))
        await w.findAll('input[type=number]')[0].setValue('70')
        expect(total().text()).toBe('110.00%')
        expect(total().attributes('style')).toContain('--zv-red')
        expect(save().attributes('disabled')).toBeDefined()
        await w.findAll('input[type=number]')[0].setValue('60')
        expect(total().text()).toBe('100.00%')
        expect(save().attributes('disabled')).toBeUndefined()
    })

    test('a total within 0.1 of 100 is accepted, further is not', async () => {
        const w = open()
        await w.findAll('input[type=number]')[0].setValue('60.05')
        expect(btn(w, 'Save Allocation').attributes('disabled')).toBeUndefined()
        await w.findAll('input[type=number]')[0].setValue('60.2')
        expect(btn(w, 'Save Allocation').attributes('disabled')).toBeDefined()
        const total = w.findAll('p').find((p) => /^\d+\.\d\d%$/.test(p.text()))
        expect(total.attributes('style')).toContain('--zv-red')
    })

    test('clearing a box counts as 0', async () => {
        const w = open()
        await w.findAll('input[type=number]')[1].setValue('')
        expect(w.text()).toContain('60.00%')
    })

    test('Save Allocation posts every BU percentage, keeping the scroll position', async () => {
        const w = open()
        await w.findAll('input[type=number]')[0].setValue('55.5')
        await w.findAll('input[type=number]')[1].setValue('44.5')
        await btn(w, 'Save Allocation').trigger('click')
        const [url, data, opts] = router.post.mock.calls[0]
        expect(url).toBe('/companies/7/plans/9/bu-pl/allocation')
        expect(data).toEqual({ allocation: { Cairo: 55.5, Dubai: 44.5 } })
        expect(opts.preserveScroll).toBe(true)
    })

    test('shows "Saving…" and is off until the server answers', async () => {
        const w = open()
        await btn(w, 'Save Allocation').trigger('click')
        expect(btn(w, 'Saving…').attributes('disabled')).toBeDefined()
        router.post.mock.calls[0][2].onFinish(); await flushPromises()
        expect(btn(w, 'Save Allocation')).toBeTruthy()
    })
})

// ══════════════════════════════════════════════════════════════════
describe('BU variance report', () => {
    const open = (o = {}) => mountPage(BuVar, varProps(o))

    test('header: title, stage, company line and the three links', () => {
        const w = open()
        expect(w.text()).toContain('BU Variance Report')
        expect(w.text()).toContain('Master Plan')
        expect(w.text()).toContain('Acme · Plan 2026 · 2026 · EGP')
        const href = (t) => w.findAll('a').find((a) => a.text().includes(t)).attributes('href')
        expect(href('Financial Results')).toBe('/companies/7/plans/9/results')
        expect(href('BU P&L')).toBe('/companies/7/plans/9/bu-pl')
        expect(href('Standard Variance')).toBe('/companies/7/plans/9/variance')
    })

    test('without business units a message replaces the report', () => {
        const w = open({ noBUs: true, businessUnits: [], planData: {}, actualData: {}, varianceData: {} })
        expect(w.text()).toContain('No Business Units Defined')
        expect(w.find('table').exists()).toBe(false)
        expect(w.text()).not.toContain('Planned Revenue')
    })

    test('summary cards for the active BU', () => {
        const w = open()
        const val = (label) => norm(w.findAll('p').find((p) => p.text() === label).element.nextElementSibling.textContent)
        expect(val('Planned Revenue')).toBe('1,000')
        expect(val('Actual Revenue')).toBe('900')
        expect(val('Revenue Variance')).toBe('(100)')
        expect(val('Plan Net Income')).toBe('630')
        expect(val('Actual Net Income')).toBe('600')
        expect(val('NI Variance')).toBe('(30)')
    })

    test('switching BU changes the cards', async () => {
        const w = open()
        await tab(w, 'Dubai').trigger('click')
        const val = (label) => norm(w.findAll('p').find((p) => p.text() === label).element.nextElementSibling.textContent)
        expect(val('Planned Revenue')).toBe('2,000')
        expect(val('Revenue Variance')).toBe('0')
    })

    test('BU tabs carry the net-income variance in short form', () => {
        const w = open()
        expect(tab(w, 'Cairo').text()).toContain('Δ -30')
        expect(tab(w, 'Dubai').text()).toContain('Δ 0')
        const big = open({ varianceData: { Cairo: { annual: { net_income: -2_500_000 } }, Dubai: { annual: { net_income: 4200 } } } })
        expect(tab(big, 'Cairo').text()).toContain('Δ -2.5M')
        expect(tab(big, 'Dubai').text()).toContain('Δ 4K')
    })

    test('Annual is the first view: Plan / Actual / Variance for each line', () => {
        const w = open()
        expect([...visibleTable(w).element.querySelectorAll('thead th')].map((h) => h.textContent.trim())).toEqual(['Line Item', 'Annual', 'Plan', 'Actual', 'Variance'])
        expect(cells(rowByLabel(w, 'Total Revenue'))).toEqual(['1,000', '900', '(100)'])
        expect(cells(rowByLabel(w, 'Net Income'))).toEqual(['630', '600', '(30)'])
        expect(cells(rowByLabel(w, 'EBITDA'))).toEqual(['700', '700', '0'])
        expect(w.text()).toContain('Revenue share: 50%')
    })

    test('Monthly: 12 × (Plan, Actual, Variance)', async () => {
        const w = open()
        await btn(w, 'Monthly').trigger('click')
        const c = cells(rowByLabel(w, 'Total Revenue'))
        expect(c.length).toBe(36)
        expect(c.slice(0, 3)).toEqual(['1,000', '900', '(100)'])
        expect(c.slice(3, 6)).toEqual(['0', '0', '0'])
        const sub = [...visibleTable(w).element.querySelectorAll('thead tr')][1]
        expect([...sub.querySelectorAll('th')].slice(0, 3).map((h) => h.textContent.trim())).toEqual(['Plan', 'Actual', 'Var'])
    })

    test('revenue lines are listed under the open revenue group, with variance per service', async () => {
        const w = open()
        const audit = () => tableRows(w).find((r) => labelOf(r) === '· Audit')
        expect(audit().style.display).toBe('')
        expect(cells(audit())).toEqual(['600', '500', '(100)'])
        expect(cells(tableRows(w).find((r) => labelOf(r) === '· Tax'))).toEqual(['400', '400', '0'])
    })

    test('other groups start closed; click opens; Expand All opens all, per BU', async () => {
        const w = open()
        const delivery = () => tableRows(w).find((r) => labelOf(r) === '· Delivery team')
        expect(delivery().style.display).toBe('none')
        const head = tableRows(w).find((r) => labelOf(r).includes('COS Manpower'))
        head.dispatchEvent(new Event('click')); await flushPromises()
        expect(delivery().style.display).toBe('')
        head.dispatchEvent(new Event('click')); await flushPromises()
        expect(delivery().style.display).toBe('none')
        await btn(w, 'Expand All').trigger('click')
        expect(delivery().style.display).toBe('')
        expect(btn(w, 'Collapse All')).toBeTruthy()
        await tab(w, 'Dubai').trigger('click')
        expect(btn(w, 'Expand All')).toBeTruthy()
    })

    test('blocks only appear when the plan or the actual has figures', () => {
        const none = open()
        for (const x of ['SALES & MARKETING', 'GENERAL & ADMINISTRATION', 'EMPLOYEE BONUS', 'INCOME TAX']) expect(has(none, x), x).toBe(false)
        const w = open({
            planData: { Cairo: bu(1), Dubai: bu(2) },
            actualData: { Cairo: withBlocks(1), Dubai: bu(2) },
        })
        for (const x of ['SALES & MARKETING', 'GENERAL & ADMINISTRATION', 'EMPLOYEE BONUS', 'INCOME TAX']) expect(has(w, x), x).toBe(true)
        const w2 = open({ planData: { Cairo: withBlocks(1), Dubai: bu(2) } })
        expect(has(w2, 'SALES & MARKETING')).toBe(true)
    })

    test('the ROU line follows the PLAN only', () => {
        const w = open({ planData: { Cairo: bu(1, { annual: { rou_amortization: 5 } }), Dubai: bu(2) } })
        expect(has(w, 'ROU Amortization (40% allocation)')).toBe(true)
        const w2 = open({ actualData: { Cairo: bu(1, { annual: { rou_amortization: 5 } }), Dubai: bu(2) } })
        expect(has(w2, 'ROU Amortization (40% allocation)')).toBe(false)
    })

    test('a BU without figures in one of the three data sets shows an empty table, not an error', () => {
        const w = open({ actualData: { Dubai: bu(2) } })
        expect(w.text()).toContain('BU Variance Report')
        expect(tab(w, 'Cairo')).toBeTruthy()
    })

    test('the variance of a BU missing from the variance data shows no Δ', () => {
        const w = open({ varianceData: { Dubai: varProps().varianceData.Dubai } })
        expect(tab(w, 'Cairo').text()).not.toContain('Δ')
    })
})
