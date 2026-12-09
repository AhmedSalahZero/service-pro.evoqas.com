// ══════════════════════════════════════════════════════════════════
//  dashboardPage.test.js
//
//  The Company Dashboard (Pages/Dashboard/Index.vue), checked by really
//  clicking:
//   - no company assigned → friendly empty state, no picker, no tabs
//   - month / year dropdowns send the chosen period to the dashboard address
//   - the two tabs switch between Performance and Annual Plans & Variance
//   - cards show figures (K / M / B shortening) or the "no data" message
//   - the variance table: On Track / Behind / No Data, signs and percentages
//   - the links point at the right company and plan
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'

vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    return {
        ...h.inertiaMock,
        usePage: () => ({ props: { auth: { user: { name: 'Mona Tester', role: 'company_admin' } }, flash: {} } }),
    }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import Page from '../../resources/js/Pages/Dashboard/Index.vue'
import { openPage, sent, router } from './_pageHelpers.js'

const company = { id: 7, name: 'Acme Services', currency: 'EGP' }

const performance = () => ({
    as_of_label: 'April 2026',
    contracts:     { has_data: true, active_value: 2_000_000, active_count: 12, current: 1_500, l3: 250_000, ytd: 3_400_000_000, monthly: { 'Feb 2026': 100, 'Mar 2026': 200 } },
    sales:         { has_data: true, current: 800, mom_pct: 5,  l3: 2_400, ytd: 9_000, monthly: { 'Mar 2026': 700, 'Apr 2026': 800 } },
    expenses:      { has_data: true, current: 500, mom_pct: 10, l3: 1_500, ytd: 6_000, monthly: { 'Mar 2026': 450, 'Apr 2026': 500 } },
    profitability: { has_data: true, current: -250, mom_pct: -4, l3: 100, ytd: 1_000, monthly: { 'Mar 2026': 50, 'Apr 2026': -250 } },
})

const row = (key, label, over = {}) => ({
    key, label, color: 'teal', ytd_budget: 10_000, ytd_actual: 12_000, ytd_var: 2_000, ytd_var_pct: 20, annual_budget: 40_000, ...over,
})

const annualPlan = () => ({
    plan_id: 99, plan_name: 'Plan 2026', plan_year: 2026, modified_stage: 'q1',
    months_elapsed: 4, max_actual_month: 3,
    rows: [
        row('revenue', 'Revenue'),
        row('expenses', 'Expenses', { ytd_actual: 0, ytd_var: 0, ytd_var_pct: null }),
        row('ebitda', 'EBITDA', { ytd_actual: 9_000, ytd_var: -1_000, ytd_var_pct: -10 }),
    ],
})

const base = (over = {}) => ({
    companies: [company], currentCompany: company, performance: performance(), annualPlan: annualPlan(),
    selectedYear: 2026, selectedMonth: 4, availableYears: [2024, 2025, 2026], ...over,
})

const open = (over) => openPage(Page, base(over))
const tab = (w, label) => w.findAll('button.fv-tab').find((b) => b.text().includes(label))
const cards = (w) => w.findAll('.fv-perf-card')
const cardOf = (w, title) => cards(w).find((c) => c.text().includes(title))

beforeEach(() => { sent.length = 0; vi.clearAllMocks() })

describe('Dashboard — no company', () => {
    test('shows the friendly message and no picker or tabs', () => {
        const w = open({ currentCompany: null, performance: null, annualPlan: null })
        expect(w.text()).toContain('No Company Assigned')
        expect(w.findAll('select')).toHaveLength(0)
        expect(w.findAll('button.fv-tab')).toHaveLength(0)
    })
})

describe('Dashboard — header and date picker', () => {
    test('shows the company, the user and the period', () => {
        const w = open()
        expect(w.find('h1').text()).toBe('Acme Services')
        expect(w.text()).toContain('Mona Tester')
        expect(w.text()).toContain('April 2026')
    })

    test('dropdowns start on the selected period and list the available years', () => {
        const w = open()
        const [m, y] = w.findAll('select.fv-picker-select')
        expect(m.element.value).toBe('4')
        expect(y.element.value).toBe('2026')
        expect(m.findAll('option')).toHaveLength(12)
        expect(y.findAll('option').map((o) => o.text())).toEqual(['2024', '2025', '2026'])
    })

    test('changing the month sends year and month to the dashboard', async () => {
        const w = open()
        await w.findAll('select.fv-picker-select')[0].setValue(9)
        expect(router.get).toHaveBeenCalledTimes(1)
        expect(sent[0].url).toBe('/dashboard')
        expect(sent[0].data).toEqual({ company_id: 7, year: 2026, month: 9 })
        expect(sent[0].options).toMatchObject({ preserveState: true, preserveScroll: true, replace: true })
    })

    test('changing the year sends the new year and keeps the month', async () => {
        const w = open()
        await w.findAll('select.fv-picker-select')[1].setValue(2025)
        expect(sent[0].data).toEqual({ company_id: 7, year: 2025, month: 4 })
    })
})

describe('Dashboard — tabs', () => {
    test('opens on Performance and switches to Variance and back', async () => {
        const w = open()
        expect(w.text()).toContain('Performance Overview')
        expect(w.text()).not.toContain('Year To Date')
        await tab(w, 'Annual Plans').trigger('click')
        expect(w.text()).toContain('Year To Date')
        expect(w.text()).not.toContain('Performance Overview')
        expect(tab(w, 'Annual Plans').classes()).toContain('fv-tab-active')
        await tab(w, 'Performance').trigger('click')
        expect(w.text()).toContain('Performance Overview')
        expect(tab(w, 'Performance').classes()).toContain('fv-tab-active')
    })
})

describe('Dashboard — performance cards', () => {
    test('amounts are shortened to K / M / B and zero shows a dash', () => {
        const w = open()
        const contracts = cardOf(w, 'Contract Analysis').text()
        expect(contracts).toContain('EGP 2.00M')
        expect(contracts).toContain('12 active')
        expect(contracts).toContain('EGP 1.5K')
        expect(contracts).toContain('EGP 250.0K')
        expect(contracts).toContain('EGP 3.40B')
        expect(cardOf(w, 'Sales Revenue').text()).toContain('EGP 800')
    })

    test('a zero value is shown as a dash, not as EGP 0', () => {
        const p = performance(); p.sales.l3 = 0
        const w = open({ performance: p })
        const trio = cardOf(w, 'Sales Revenue').findAll('.fv-trio-val').map((e) => e.text())
        expect(trio).toContain('—')
        expect(cardOf(w, 'Sales Revenue').text()).not.toContain('EGP 0')
    })

    test('month-on-month badges: plus sign, minus sign, and cost direction is inverted', () => {
        const w = open()
        const sales = cardOf(w, 'Sales Revenue').find('.fv-mom-badge')
        expect(sales.text()).toBe('+5%')
        expect(sales.classes()).toContain('fv-mom-pos')
        const exp = cardOf(w, 'Expenses').find('.fv-mom-badge')
        expect(exp.text()).toBe('+10%')
        expect(exp.classes()).toContain('fv-mom-neg')      // more cost = bad
        const prof = cardOf(w, 'Profitability').find('.fv-mom-badge')
        expect(prof.text()).toBe('-4%')
        expect(prof.classes()).toContain('fv-mom-neg')
    })

    test('missing percentage shows a dash on a neutral badge', () => {
        const p = performance(); p.sales.mom_pct = null
        const b = cardOf(open({ performance: p }), 'Sales Revenue').find('.fv-mom-badge')
        expect(b.text()).toBe('—')
        expect(b.classes()).toContain('fv-mom-neutral')
    })

    test('a loss is shown red and a profit green', () => {
        const w = open()
        expect(cardOf(w, 'Profitability').find('.fv-perf-value').classes()).toContain('fv-val-red')
        const p = performance(); p.profitability.current = 300
        expect(cardOf(open({ performance: p }), 'Profitability').find('.fv-perf-value').classes()).toContain('fv-val-green')
    })

    test('mini charts draw one bar per month', () => {
        const w = open()
        expect(cardOf(w, 'Contract Analysis').findAll('.fv-bar-wrap')).toHaveLength(2)
        expect(cardOf(w, 'Contract Analysis').findAll('.fv-bar-label').map((e) => e.text())).toEqual(['Feb', 'Mar'])
    })

    test('cards without data show their own "no data" message', () => {
        const w = open({ performance: { as_of_label: 'April 2026', contracts: { has_data: false }, sales: { has_data: false }, expenses: { has_data: false }, profitability: { has_data: false } } })
        expect(w.text()).toContain('No contract data uploaded yet')
        expect(w.text()).toContain('No sales data uploaded yet')
        expect(w.text()).toContain('No expenses data uploaded yet')
        expect(w.text()).toContain('Upload sales & expenses to compute')
        expect(w.findAll('.fv-trio')).toHaveLength(0)
    })

    test('works when the server sends no performance block at all', () => {
        const w = open({ performance: null })
        expect(w.text()).toContain('No contract data uploaded yet')
    })

    test('module shortcut links go to the company module pages', () => {
        const hrefs = open().findAll('a.fv-action-link').map((a) => a.attributes('href'))
        expect(hrefs).toEqual([
            '/company.contracts.index/7', '/company.sales.index/7',
            '/company.expenses.index/7', '/company.profitability.index/7',
        ])
    })
})

describe('Dashboard — annual plan & variance', () => {
    const variance = async (over) => { const w = open(over); await tab(w, 'Annual Plans').trigger('click'); return w }

    test('no active plan → empty panel with a link to the plans list', async () => {
        const w = await variance({ annualPlan: null })
        expect(w.text()).toContain('No Active Plan')
        const link = w.findAll('a').find((a) => a.text().includes('Open Financial Plans'))
        expect(link.attributes('href')).toBe('/company.plans.index/7')
        expect(w.text()).not.toContain('Enter Actuals')
    })

    test('shows plan name, year, modified stage and months elapsed', async () => {
        const w = await variance()
        const t = w.find('.fv-study-badge').text()
        expect(t).toContain('Plan 2026')
        expect(t).toContain('2026')
        expect(t).toContain('Modified Q1')
        expect(t).toContain('4 months elapsed')
    })

    test('a Master plan shows no "Modified" tag and one month reads "1 month"', async () => {
        const plan = annualPlan(); plan.modified_stage = null; plan.months_elapsed = 1
        const w = await variance({ annualPlan: plan })
        expect(w.find('.fv-study-badge').text()).not.toContain('Modified')
        expect(w.find('.fv-study-badge').text()).toContain('1 month elapsed')
        expect(w.find('.fv-study-badge').text()).not.toContain('1 months')
    })

    test('says how far actuals go, or that none are entered', async () => {
        expect((await variance()).text()).toContain('actuals through month 3')
        const plan = annualPlan(); plan.max_actual_month = 0
        expect((await variance({ annualPlan: plan })).text()).toContain('no actuals entered yet')
    })

    test('rows get On Track, Behind or No Data', async () => {
        const w = await variance()
        const rows = w.findAll('.fv-ytd-row')
        expect(rows).toHaveLength(3)
        expect(rows[0].text()).toContain('On Track')
        expect(rows[0].text()).toContain('+20%')
        expect(rows[0].find('.fv-pct-pill').classes()).toContain('fv-pill-pos')
        expect(rows[1].text()).toContain('No Data')
        expect(rows[1].find('.fv-pct-pill').exists()).toBe(false)
        expect(rows[2].text()).toContain('Behind')
        expect(rows[2].text()).toContain('-10%')
        expect(rows[2].find('.fv-pct-pill').classes()).toContain('fv-pill-neg')
    })

    test('variance carries a plus sign when positive and the right colour', async () => {
        const rows = (await variance()).findAll('.fv-ytd-row')
        expect(rows[0].text()).toContain('+EGP 2.0K')
        expect(rows[0].find('.fv-val-green').exists()).toBe(true)
        expect(rows[2].find('.fv-val-red').exists()).toBe(true)
    })

    test('EBITDA row is bold and the full-year table lists every annual budget', async () => {
        const w = await variance()
        expect(w.findAll('.fv-ytd-row')[2].classes()).toContain('fv-var-row-bold')
        const annual = w.findAll('.fv-annual-row')
        expect(annual).toHaveLength(3)
        expect(annual[0].text()).toContain('EGP 40.0K')
    })

    test('the three buttons open actuals, variance report and results for this plan', async () => {
        const w = await variance()
        const href = (txt) => w.findAll('a').find((a) => a.text().includes(txt)).attributes('href')
        expect(href('Enter Actuals')).toBe('/company.plans.actuals?company=7&plan=99')
        expect(href('Full Variance Report')).toBe('/company.plans.variance?company=7&plan=99')
        expect(href('Financial Results')).toBe('/company.plans.results?company=7&plan=99')
        expect(href('All Plans')).toBe('/company.plans.index/7')
    })
})
