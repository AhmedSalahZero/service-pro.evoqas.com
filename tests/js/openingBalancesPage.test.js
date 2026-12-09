// ══════════════════════════════════════════════════════════════════
//  openingBalancesPage.test.js
//
//  Opening Balances (Pages/FinancialPlan/OpeningBalances.vue):
//   - restoring saved data, empty-state messages
//   - adding / removing rows in every section
//   - totals, balance check banner and header pill
//   - the schedule window (title, months, pre-fill, Apply, Clear All)
//   - Save and Save & Next: payload, headers, errors, redirect
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/OpeningBalances.vue'
import { route } from './_pageHelpers.js'

const norm = (t) => t.replace(/\s+/g, ' ').trim()
let wrappers = []
let fetchMock
let hrefSet

function setup(o = {}) {
    globalThis.route = route
    const w = mount(Page, {
        props: {
            company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026' }, asOfDate: '2025-12-31',
            planMonths: ['2026-01', '2026-02', '2026-03'], fixedAssetOptions: ['Laptops', 'Vehicles'],
            savedData: null, planNav: {}, ...o,
        },
        attachTo: document.body, global: { mocks: { route } },
    })
    wrappers.push(w); return w
}

/** the card section whose title span has exactly this text */
function section(title) {
    const span = [...document.body.querySelectorAll('span')].find((s) => norm(s.textContent) === title)
    if (!span) throw new Error('no section ' + title)
    const row = span.closest('div.flex.items-center.gap-3')            // the equity rows have no body block
    let e = span
    while (e && !e.querySelector(':scope > div.pb-4')) e = e.parentElement
    if (!e) { if (row) return row; throw new Error('no wrapper for ' + title) }
    return e
}
const nums = (el) => [...el.querySelectorAll('input[type=number]')]
const texts = (el) => [...el.querySelectorAll('input[type=text]')]
const btnIn = (el, t) => [...el.querySelectorAll('button')].find((b) => b.textContent.includes(t))
async function setv(input, v) { input.value = String(v); input.dispatchEvent(new Event('input')); await nextTick() }
async function click(el) { (el.element ?? el).click(); await nextTick() }
const modalEl = () => document.body.querySelector('.fixed')
const modalTitle = () => norm(modalEl().querySelector('p.text-base').textContent)
const modalInputs = () => [...modalEl().querySelectorAll('input')]
const modalLabels = () => [...modalEl().querySelectorAll('label')].map((l) => norm(l.textContent))
const applyBtn = () => [...modalEl().querySelectorAll('button')].find((b) => b.textContent.includes('Apply Schedule'))
const clearBtn = () => [...modalEl().querySelectorAll('button')].find((b) => b.textContent.includes('Clear All'))
const closeBtn = () => modalEl().querySelector('button')
const header = (w) => w.text()
const topButton = (w, t) => w.findAll('button').find((b) => b.text().includes(t))

const full = () => ({
    fixed_assets: [{ label: 'Laptops', gross_amount: 10000, accum_dep: 4000, monthly_dep: 100, dep_months_remaining: 60 }],
    lt_investments: [{ label: 'Sub Co', amount: 5000, dividend_schedule: [{ month: '2026-02', amount: 300 }], settlement_schedule: [] }],
    other_lt_assets: [{ label: 'Deposit', amount: 700, settlement_schedule: [] }],
    rou_assets: [{ label: 'HQ lease', amount: 2000, amortization_schedule: [{ month: '2026-01', amount: 100 }] }],
    cash_bank: 8000,
    accounts_receivable: { amount: 3000, settlement_schedule: [{ month: '2026-01', amount: 1000 }] },
    notes_receivable: { amount: 500, settlement_schedule: [] },
    other_debtors: [{ label: 'Staff loans', amount: 250, settlement_schedule: [] }],
    oda_amount: 1500,
    accounts_payable: { amount: 2200, settlement_schedule: [] },
    notes_payable: { amount: 400, settlement_schedule: [] },
    other_creditors: [{ label: 'Accrued', amount: 600, settlement_schedule: [] }],
    lease_rent_liabilities: [{ label: 'HQ liability', amount: 1800, rent_schedule: [], interest_schedule: [] }],
    lt_bank_loans: [{ label: 'Term loan', amount: 3000, installment_schedule: [], interest_schedule: [] }],
    other_lt_liabilities: [{ label: 'Deferred tax', amount: 100, settlement_schedule: [] }],
    equity: { paid_up_capital: 10000, legal_reserve: 500, general_reserve: 300, retained_earnings: 2000, retained_earnings_dividend_schedule: [] },
})
// assets: net FA 6000 + 5000 + 700 + 2000 + 8000 + 3000 + 500 + 250 = 25,450
// liabilities: 1500 + 2200 + 400 + 600 + 1800 + 3000 + 100 = 9,600 ; equity 12,800 ; L+E 22,400

beforeEach(() => {
    fetchMock = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ success: true }) }))
    globalThis.fetch = fetchMock
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
    hrefSet = vi.fn()
    Object.defineProperty(window, 'location', { configurable: true, value: { set href(v) { hrefSet(v) }, get href() { return '' } } })
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.useRealTimers() })

// ══════════════════════════════════════════════════════════════════
describe('first look', () => {
    test('header shows the title, plan and the "as of" date', () => {
        const w = setup()
        expect(w.text()).toContain('Opening Balances')
        expect(w.text()).toContain('Acme · Plan 2026')
        expect(norm(w.text())).toContain('As of 31 Dec 2025')
        expect(w.findAll('a').find((a) => a.text() === 'Plans').attributes('href')).toBe('/companies/7/plans')
    })

    test('without an as-of date no date badge is shown', () => {
        const w = setup({ asOfDate: null })
        expect(w.text()).not.toContain('As of')
    })

    test('a new form is empty: every section says so, and all totals are zero and balanced', () => {
        const w = setup()
        for (const m of ['No fixed assets', 'No long-term investments', 'No other long-term assets', 'No right-of-use assets', 'No other debtors',
            'No other creditors', 'No lease liabilities', 'No long-term bank loans', 'No other long-term liabilities']) expect(w.text()).toContain(m)
        expect(w.text()).toContain('✓ Balanced')
        expect(w.text()).toContain('Balance sheet is balanced')
        expect(w.text()).toContain('Total Assets = Total Liabilities + Total Equity')
        expect(norm(section('Cash & Bank').textContent)).toContain('Seeds opening cash balance')
    })

    test('the single-value boxes start at 0', () => {
        setup()
        const all = [...document.body.querySelectorAll('input[type=number]')]
        expect(all.length).toBe(10)                                          // cash, AR, NR, ODA, AP, NP + 4 equity boxes
        expect(all.every((i) => i.value === '0')).toBe(true)
    })

    test('saved data fills every section', () => {
        const w = setup({ savedData: full() })
        expect(w.find('select').element.value).toBe('Laptops')
        expect(nums(section('Fixed Assets')).map((i) => i.value)).toEqual(['10000', '4000', '100', '60'])
        expect(texts(section('Long-Term Investments'))[0].element?.value ?? texts(section('Long-Term Investments'))[0].value).toBe('Sub Co')
        expect(nums(section('Cash & Bank'))[0].value).toBe('8000')
        expect(nums(section('Accounts Receivable'))[0].value).toBe('3000')
        expect(nums(section('ODA Outstanding Balance'))[0].value).toBe('1500')
        expect(nums(section('Lease Rent Liabilities (IFRS 16)'))[0].value).toBe('1800')
        expect(w.text()).not.toContain('No fixed assets')
    })

    test('totals follow the saved figures', () => {
        const w = setup({ savedData: full() })
        const t = norm(w.text())
        expect(t).toContain('Total Assets: 25,450')
        expect(t).toContain('Total Liabilities: 9,600')
        expect(t).toContain('Total Equity: 12,800')
        expect(t).toContain('Total Net FA: 6,000')
        expect(t).toContain('Net FA: 6,000')
        expect(t).toContain('Assets: 25,450')
        expect(t).toContain('L + E: 22,400')
        expect(t).toContain('Liabilities + Equity: 22,400')
    })

    test('a schedule that was saved shows its total on the button', () => {
        setup({ savedData: full() })
        expect(norm(btnIn(section('Long-Term Investments'), 'Dividends').textContent)).toContain('(300)')
        expect(norm(btnIn(section('Long-Term Investments'), 'Settlement').textContent)).not.toContain('(')
        expect(norm(btnIn(section('Right of Use Assets (IFRS 16)'), 'Amortization').textContent)).toContain('(100)')
        expect(norm(btnIn(section('Accounts Receivable'), 'Settlement').textContent)).toContain('(1,000)')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('balance check', () => {
    test('unbalanced figures show the difference and the warning', async () => {
        const w = setup({ savedData: full() })
        expect(w.text()).toContain('Not Balanced')
        expect(w.text()).toContain('Balance sheet does not balance')
        expect(w.text()).toContain('Difference: 3,050 — please review your figures')
        expect(w.text()).not.toContain('✓ Balanced')
    })

    test('typing the missing amount into equity balances it and the message flips', async () => {
        const w = setup({ savedData: full() })
        await setv(nums(section('Paid-up Capital'))[0], 13050)
        expect(w.text()).toContain('✓ Balanced')
        expect(w.text()).toContain('Balance sheet is balanced')
    })

    test('a difference of less than 1 still counts as balanced; 1 does not', async () => {
        const w = setup()
        await setv(nums(section('Cash & Bank'))[0], 100.5)
        await setv(nums(section('ODA Outstanding Balance'))[0], 100)
        expect(w.text()).toContain('✓ Balanced')
        await setv(nums(section('ODA Outstanding Balance'))[0], 99.5)
        expect(w.text()).toContain('Not Balanced')
    })

    test('a cleared box counts as 0, not as an error', async () => {
        const w = setup({ savedData: full() })
        await setv(nums(section('Cash & Bank'))[0], '')
        expect(norm(w.text())).toContain('Total Assets: 17,450')
    })

    test('retained earnings may be negative and reduce equity', async () => {
        const w = setup({ savedData: full() })
        const re = nums(section('Retained Earnings (Carried Forward)'))[0]
        expect(re.getAttribute('min')).toBeNull()
        await setv(re, -2000)
        expect(norm(w.text())).toContain('Total Equity: 8,800')
    })

    test('the balance banner and the header pill use the same figures', () => {
        const w = setup({ savedData: full() })
        expect(norm(w.text()).match(/Assets: 25,450/g).length).toBeGreaterThanOrEqual(2)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('adding and removing rows', () => {
    const cases = [
        ['Fixed Assets', '+ Add Asset', 4, 'No fixed assets'],
        ['Long-Term Investments', '+ Add', 1, 'No long-term investments'],
        ['Other Long-Term Assets', '+ Add', 1, 'No other long-term assets'],
        ['Right of Use Assets (IFRS 16)', '+ Add', 1, 'No right-of-use assets'],
        ['Other Debtors', '+ Add', 1, 'No other debtors'],
        ['Other Creditors', '+ Add', 1, 'No other creditors'],
        ['Lease Rent Liabilities (IFRS 16)', '+ Add', 1, 'No lease liabilities'],
        ['Long-Term Bank Loans', '+ Add', 1, 'No long-term bank loans'],
        ['Other Long-Term Liabilities', '+ Add', 1, 'No other long-term liabilities'],
    ]
    test.each(cases)('%s: Add gives a blank row, ✕ removes it', async (title, addText, nNums, emptyMsg) => {
        const w = setup()
        await click(btnIn(section(title), addText))
        expect(nums(section(title)).length).toBe(nNums)
        expect(nums(section(title)).every((i) => i.value === '0')).toBe(true)
        expect(section(title).textContent).not.toContain(emptyMsg)
        await click([...section(title).querySelectorAll('button')].find((b) => b.className.includes('w-8')))
        expect(section(title).textContent).toContain(emptyMsg)
    })

    test('rows are independent: removing the first keeps the second', async () => {
        setup()
        const s = () => section('Other Debtors')
        await click(btnIn(s(), '+ Add')); await click(btnIn(s(), '+ Add'))
        await setv(texts(s())[0], 'first'); await setv(texts(s())[1], 'second')
        await click([...s().querySelectorAll('button')].find((b) => b.className.includes('w-8')))
        expect(texts(s()).length).toBe(1)
        expect(texts(s())[0].value).toBe('second')
    })

    test('the fixed-asset dropdown lists the company options; a row shows its own net', async () => {
        const w = setup()
        await click(btnIn(section('Fixed Assets'), '+ Add Asset'))
        expect([...w.find('select').element.options].map((o) => o.text)).toEqual(['— Select Fixed Asset —', 'Laptops', 'Vehicles'])
        const [gross, acc] = nums(section('Fixed Assets'))
        await setv(gross, 9000); await setv(acc, 2500)
        expect(norm(section('Fixed Assets').textContent)).toContain('Net FA: 6,500')
        expect(norm(section('Fixed Assets').textContent)).toContain('Total Net FA: 6,500')
    })

    test('adding a row to a section raises its subtotal and the grand total', async () => {
        const w = setup()
        await click(btnIn(section('Other Debtors'), '+ Add'))
        await setv(nums(section('Other Debtors'))[0], 1200)
        expect(norm(section('Other Debtors').textContent)).toContain('1,200')
        expect(norm(w.text())).toContain('Total Assets: 1,200')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('schedule window', () => {
    test('title, opening amount and one box per plan month', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Other Long-Term Assets'), 'Settlement'))
        expect(modalTitle()).toBe('Deposit — Settlement Schedule')
        expect(norm(modalEl().textContent)).toContain('Opening balance: 700')
        expect(modalLabels()).toEqual(['Jan 2026', 'Feb 2026', 'Mar 2026'])
        expect(modalInputs().every((i) => i.value === '0')).toBe(true)
    })

    test('a blank name falls back to a standard word in the title', async () => {
        setup()
        await click(btnIn(section('Long-Term Investments'), '+ Add'))
        await click(btnIn(section('Long-Term Investments'), 'Dividends'))
        expect(modalTitle()).toBe('Investment — Dividends / Loss Schedule (P&L + CF)')
    })

    const titles = [
        ['Long-Term Investments', 'Dividends', 'Sub Co — Dividends / Loss Schedule (P&L + CF)'],
        ['Long-Term Investments', 'Settlement', 'Sub Co — Settlement Schedule (CF + BS)'],
        ['Right of Use Assets (IFRS 16)', 'Amortization', 'HQ lease — Amortization Schedule (P&L + BS)'],
        ['Other Debtors', 'Settlement', 'Staff loans — Settlement Schedule'],
        ['Accounts Receivable', 'Settlement', 'Accounts Receivable — Settlement Schedule'],
        ['Notes Receivable', 'Settlement', 'Notes Receivable — Settlement Schedule'],
        ['Accounts Payable', 'Settlement', 'Accounts Payable — Settlement Schedule'],
        ['Notes Payable', 'Settlement', 'Notes Payable — Settlement Schedule'],
        ['Other Creditors', 'Settlement', 'Accrued — Settlement Schedule'],
        ['Lease Rent Liabilities (IFRS 16)', 'Rent Payment', 'HQ liability — Rent Payment Schedule'],
        ['Lease Rent Liabilities (IFRS 16)', 'Interest', 'HQ liability — Interest Schedule'],
        ['Long-Term Bank Loans', 'Principal Installment', 'Term loan — Principal Installment Schedule'],
        ['Long-Term Bank Loans', 'Interest', 'Term loan — Interest Payment Schedule'],
        ['Other Long-Term Liabilities', 'Settlement', 'Deferred tax — Settlement Schedule'],
    ]
    test.each(titles)('%s / %s opens "%s"', async (sec, btn, expected) => {
        setup({ savedData: full() })
        await click(btnIn(section(sec), btn))
        expect(modalTitle()).toBe(expected)
    })

    test('retained earnings opens the dividend distribution schedule', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Retained Earnings (Carried Forward)'), 'Dividend Distribution'))
        expect(modalTitle()).toBe('Retained Earnings — Dividend Distribution Schedule')
        expect(norm(modalEl().textContent)).toContain('Opening balance: 2,000')
    })

    test('saved amounts are put in their month; other months stay 0', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Long-Term Investments'), 'Dividends'))
        expect(modalInputs().map((i) => i.value)).toEqual(['0', '300', '0'])
    })

    test('scheduled total and the remaining amount update as you type', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Other Long-Term Assets'), 'Settlement'))
        expect(norm(modalEl().textContent)).toContain('(700 remaining)')
        await setv(modalInputs()[0], 200)
        expect(norm(modalEl().textContent)).toContain('Scheduled: 200')
        expect(norm(modalEl().textContent)).toContain('(500 remaining)')
        await setv(modalInputs()[1], 500)
        expect(norm(modalEl().textContent)).not.toContain('remaining')
        expect(norm(modalEl().textContent)).toContain('Total: 700')
    })

    test('"remaining" is not shown when the opening amount is 0', async () => {
        setup()
        await click(btnIn(section('Other Debtors'), '+ Add'))
        await click(btnIn(section('Other Debtors'), 'Settlement'))
        await setv(modalInputs()[0], 40)
        expect(norm(modalEl().textContent)).not.toContain('remaining')
    })

    test('the total is green when it matches the balance and gold when it does not', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Other Long-Term Assets'), 'Settlement'))
        const tot = () => [...modalEl().querySelectorAll('span.font-bold')].find((s) => s.closest('div.flex.items-center.gap-3'))
        expect(tot().getAttribute('style')).toContain('var(--fv-gold)')
        await setv(modalInputs()[0], 700)
        expect(tot().getAttribute('style')).toContain('--zv-green')
    })

    test('Apply Schedule saves only months with an amount, shows the total on the button and closes', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Other Long-Term Assets'), 'Settlement'))
        await setv(modalInputs()[0], 250); await setv(modalInputs()[2], 450)
        await click(applyBtn())
        expect(modalEl()).toBeNull()
        expect(norm(btnIn(section('Other Long-Term Assets'), 'Settlement').textContent)).toContain('(700)')
        await click(btnIn(section('Other Long-Term Assets'), 'Settlement'))
        expect(modalInputs().map((i) => i.value)).toEqual(['250', '0', '450'])
    })

    test('an applied schedule travels in the Save payload as {month, amount}', async () => {
        const w = setup({ savedData: full() })
        await click(btnIn(section('Lease Rent Liabilities (IFRS 16)'), 'Rent Payment'))
        await setv(modalInputs()[1], 600)
        await click(applyBtn())
        await click(topButton(w, 'Save'))
        await flushPromises()
        const body = JSON.parse(fetchMock.mock.calls[0][1].body)
        expect(body.lease_rent_liabilities[0].rent_schedule).toEqual([{ month: '2026-02', amount: 600 }])
        expect(body.lease_rent_liabilities[0].interest_schedule).toEqual([])
    })

    test('the two schedules of one row do not overwrite each other', async () => {
        const w = setup({ savedData: full() })
        await click(btnIn(section('Long-Term Bank Loans'), 'Principal Installment')); await setv(modalInputs()[0], 100); await click(applyBtn())
        await click(btnIn(section('Long-Term Bank Loans'), 'Interest')); await setv(modalInputs()[2], 30); await click(applyBtn())
        await click(topButton(w, 'Save')); await flushPromises()
        const loan = JSON.parse(fetchMock.mock.calls[0][1].body).lt_bank_loans[0]
        expect(loan.installment_schedule).toEqual([{ month: '2026-01', amount: 100 }])
        expect(loan.interest_schedule).toEqual([{ month: '2026-03', amount: 30 }])
    })

    test('the single-value sections (AR, AP, notes) save their schedule too', async () => {
        const w = setup({ savedData: full() })
        for (const [s, key] of [['Accounts Receivable', 'accounts_receivable'], ['Notes Receivable', 'notes_receivable'], ['Accounts Payable', 'accounts_payable'], ['Notes Payable', 'notes_payable']]) {
            await click(btnIn(section(s), 'Settlement')); await setv(modalInputs()[2], 11); await click(applyBtn())
        }
        await click(topButton(w, 'Save')); await flushPromises()
        const b = JSON.parse(fetchMock.mock.calls[0][1].body)
        for (const k of ['notes_receivable', 'accounts_payable', 'notes_payable']) expect(b[k].settlement_schedule).toEqual([{ month: '2026-03', amount: 11 }])
        expect(b.accounts_receivable.settlement_schedule).toEqual([{ month: '2026-01', amount: 1000 }, { month: '2026-03', amount: 11 }])   // the saved January amount is kept
    })

    test('the retained-earnings schedule is stored inside equity', async () => {
        const w = setup({ savedData: full() })
        await click(btnIn(section('Retained Earnings (Carried Forward)'), 'Dividend Distribution'))
        await setv(modalInputs()[0], 900); await click(applyBtn())
        await click(topButton(w, 'Save')); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).equity.retained_earnings_dividend_schedule).toEqual([{ month: '2026-01', amount: 900 }])
    })

    test('clearing every month and applying empties the schedule', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Long-Term Investments'), 'Dividends'))
        await click(clearBtn())
        expect(modalInputs().every((i) => i.value === '0')).toBe(true)
        await click(applyBtn())
        expect(norm(btnIn(section('Long-Term Investments'), 'Dividends').textContent)).not.toContain('(')
    })

    test('Clear All does not save by itself, and ✕ closes without saving', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Long-Term Investments'), 'Dividends'))
        await click(clearBtn())
        await click(closeBtn())
        expect(modalEl()).toBeNull()
        expect(norm(btnIn(section('Long-Term Investments'), 'Dividends').textContent)).toContain('(300)')
    })

    test('amounts of zero or less are not saved', async () => {
        const w = setup({ savedData: full() })
        await click(btnIn(section('Other Debtors'), 'Settlement'))
        await setv(modalInputs()[0], -5); await setv(modalInputs()[1], 0); await setv(modalInputs()[2], 7)
        await click(applyBtn())
        await click(topButton(w, 'Save')); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).other_debtors[0].settlement_schedule).toEqual([{ month: '2026-03', amount: 7 }])
    })

    test('with no plan months the window opens with no boxes', async () => {
        setup({ planMonths: [], savedData: full() })
        await click(btnIn(section('Other Debtors'), 'Settlement'))
        expect(modalInputs().length).toBe(0)
    })

    test('the window is reopened fresh each time (no leftovers from a closed one)', async () => {
        setup({ savedData: full() })
        await click(btnIn(section('Other Debtors'), 'Settlement')); await setv(modalInputs()[0], 99); await click(closeBtn())
        await click(btnIn(section('Other Creditors'), 'Settlement'))
        expect(modalInputs().map((i) => i.value)).toEqual(['0', '0', '0'])
        expect(modalTitle()).toBe('Accrued — Settlement Schedule')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Save', () => {
    test('posts to the plan\'s opening-balance URL with the headers Laravel needs', async () => {
        document.cookie = 'XSRF-TOKEN=abc%3D%3D123'
        const w = setup({ savedData: full() })
        await click(topButton(w, 'Save')); await flushPromises()
        const [url, opts] = fetchMock.mock.calls[0]
        expect(url).toBe('/companies/7/plans/9/opening-balance')
        expect(opts.method).toBe('POST')
        expect(opts.headers).toEqual({ 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': 'abc==123', 'X-Requested-With': 'XMLHttpRequest' })
    })

    test('with no cookie the token header is empty', async () => {
        const w = setup()
        await click(topButton(w, 'Save')); await flushPromises()
        expect(fetchMock.mock.calls[0][1].headers['X-XSRF-TOKEN']).toBe('')
    })

    test('the body carries every section, numbers as numbers, and the totals', async () => {
        const w = setup({ savedData: full() })
        await click(topButton(w, 'Save')); await flushPromises()
        const b = JSON.parse(fetchMock.mock.calls[0][1].body)
        expect(b.notes).toBeNull()
        expect(b.fixed_assets).toEqual([{ label: 'Laptops', gross_amount: 10000, accum_dep: 4000, monthly_dep: 100, dep_months_remaining: 60 }])
        expect(b.lt_investments[0]).toMatchObject({ label: 'Sub Co', amount: 5000, dividend_schedule: [{ month: '2026-02', amount: 300 }] })
        expect(b.other_lt_assets[0].amount).toBe(700)
        expect(b.rou_assets[0].amortization_schedule).toEqual([{ month: '2026-01', amount: 100 }])
        expect(b.cash_bank).toBe(8000)
        expect(b.accounts_receivable.amount).toBe(3000)
        expect(b.notes_receivable.amount).toBe(500)
        expect(b.other_debtors[0].label).toBe('Staff loans')
        expect(b.oda_amount).toBe(1500)
        expect(b.accounts_payable.amount).toBe(2200)
        expect(b.notes_payable.amount).toBe(400)
        expect(b.other_creditors[0].amount).toBe(600)
        expect(b.lease_rent_liabilities[0].amount).toBe(1800)
        expect(b.lt_bank_loans[0].amount).toBe(3000)
        expect(b.other_lt_liabilities[0].amount).toBe(100)
        expect(b.equity).toMatchObject({ paid_up_capital: 10000, legal_reserve: 500, general_reserve: 300, retained_earnings: 2000 })
        expect(b.totals).toEqual({ total_assets: 25450, total_liabilities: 9600, total_equity: 12800, total_net_fa: 6000 })
        expect(b.is_balanced).toBe(false)
    })

    test('a balanced sheet is sent with is_balanced true', async () => {
        const w = setup({ savedData: full() })
        await setv(nums(section('Paid-up Capital'))[0], 13050)
        await click(topButton(w, 'Save')); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).is_balanced).toBe(true)
    })

    test('blank or text in a fixed-asset box is sent as 0 (months as a whole number)', async () => {
        const w = setup()
        await click(btnIn(section('Fixed Assets'), '+ Add Asset'))
        const [g, a, m, d] = nums(section('Fixed Assets'))
        await setv(g, ''); await setv(d, 12)
        await click(topButton(w, 'Save')); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).fixed_assets).toEqual([{ label: '', gross_amount: 0, accum_dep: 0, monthly_dep: 0, dep_months_remaining: 12 }])
    })

    test('remaining depreciation months are sent as whole numbers', async () => {
        const w = setup()
        await click(btnIn(section('Fixed Assets'), '+ Add Asset'))
        await setv(nums(section('Fixed Assets'))[3], 12.7)
        await click(topButton(w, 'Save')); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).fixed_assets[0].dep_months_remaining).toBe(12)
    })

    test('success shows a message that disappears after 3.5 seconds', async () => {
        vi.useFakeTimers()
        const w = setup()
        await click(topButton(w, 'Save')); await vi.advanceTimersByTimeAsync(0)
        expect(w.text()).toContain('Opening balance saved successfully.')
        await vi.advanceTimersByTimeAsync(3400)
        expect(w.text()).toContain('Opening balance saved successfully.')
        await vi.advanceTimersByTimeAsync(200)
        expect(w.text()).not.toContain('Opening balance saved successfully.')
    })

    test('the button reads "Saving…" and is off while the server works, then returns', async () => {
        let release
        fetchMock.mockImplementationOnce(() => new Promise((r) => { release = () => r({ ok: true, status: 200, json: async () => ({ success: true }) }) }))
        const w = setup()
        await click(topButton(w, 'Save'))
        const saving = topButton(w, 'Saving…')
        expect(saving.attributes('disabled')).toBeDefined()
        expect(topButton(w, 'Save & Next').attributes('disabled')).toBeDefined()
        release(); await flushPromises()
        expect(topButton(w, 'Saving…')).toBeUndefined()
        expect(topButton(w, 'Save').attributes('disabled')).toBeUndefined()
    })

    test('a refusal shows the server\'s message and no success message', async () => {
        fetchMock.mockResolvedValueOnce({ ok: false, status: 422, json: async () => ({ success: false, message: 'Balance sheet must balance.' }) })
        const w = setup()
        await click(topButton(w, 'Save')); await flushPromises()
        expect(w.text()).toContain('⚠ Balance sheet must balance.')
        expect(w.text()).not.toContain('saved successfully')
    })

    test('a reply that is not JSON shows "Server error (status)"', async () => {
        fetchMock.mockResolvedValueOnce({ ok: false, status: 500, json: async () => { throw new Error('bad json') } })
        const w = setup()
        await click(topButton(w, 'Save')); await flushPromises()
        expect(w.text()).toContain('⚠ Server error (500)')
    })

    test('an answer with ok but success=false is still an error', async () => {
        fetchMock.mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ success: false }) })
        const w = setup()
        await click(topButton(w, 'Save')); await flushPromises()
        expect(w.text()).toContain('⚠ Server error (200)')
    })

    test('a network failure shows its message; the next successful Save clears it', async () => {
        fetchMock.mockRejectedValueOnce(new Error('Failed to fetch'))
        const w = setup()
        await click(topButton(w, 'Save')); await flushPromises()
        expect(w.text()).toContain('⚠ Failed to fetch')
        expect(topButton(w, 'Save').attributes('disabled')).toBeUndefined()
        await click(topButton(w, 'Save')); await flushPromises()
        expect(w.text()).not.toContain('Failed to fetch')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Save & Next', () => {
    test('saves, then goes to the address the server gives', async () => {
        fetchMock.mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ success: true, redirect: '/somewhere/else' }) })
        const w = setup()
        await click(topButton(w, 'Save & Next')); await flushPromises()
        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(hrefSet).toHaveBeenCalledWith('/somewhere/else')
    })

    test('without an address from the server it goes to Financial Results', async () => {
        const w = setup()
        await click(topButton(w, 'Save & Next')); await flushPromises()
        expect(hrefSet).toHaveBeenCalledWith('/companies/7/plans/9/results')
    })

    test('it sends the same body as Save', async () => {
        const w = setup({ savedData: full() })
        await click(topButton(w, 'Save & Next')); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).totals.total_assets).toBe(25450)
    })

    test('on failure it stays on the page and shows the error', async () => {
        fetchMock.mockResolvedValueOnce({ ok: false, status: 422, json: async () => ({ success: false, message: 'Nope' }) })
        const w = setup()
        await click(topButton(w, 'Save & Next')); await flushPromises()
        expect(hrefSet).not.toHaveBeenCalled()
        expect(w.text()).toContain('⚠ Nope')
        expect(topButton(w, 'Save & Next').attributes('disabled')).toBeUndefined()
    })

    test('while it works both buttons are off', async () => {
        let release
        fetchMock.mockImplementationOnce(() => new Promise((r) => { release = () => r({ ok: true, status: 200, json: async () => ({ success: true }) }) }))
        const w = setup()
        await click(topButton(w, 'Save & Next'))
        const all = w.findAll('button').filter((b) => b.text() === 'Save' || b.text().includes('Financial Results'))
        expect(all.every((b) => b.attributes('disabled') !== undefined)).toBe(true)
        release(); await flushPromises()
    })
})
