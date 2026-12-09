// ══════════════════════════════════════════════════════════════════
//  openingBalancesTyping.test.js
//
//  Opening Balances: every box actually typed in.
//  openingBalancesPage.test.js proves rows can be added and removed and
//  that saved data is shown; this file starts from an EMPTY sheet, adds a
//  row to every list, types a name and an amount into every box, and
//  checks that what was typed is what gets saved - and that the balance
//  check moves with it. It also checks the red hover on every row's ✕.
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

function setup() {
    globalThis.route = route
    const w = mount(Page, {
        props: {
            company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026' }, asOfDate: '2025-12-31',
            planMonths: ['2026-01', '2026-02'], fixedAssetOptions: ['Laptops', 'Vehicles'], savedData: null, planNav: {},
        },
        attachTo: document.body, global: { mocks: { route } },
    })
    wrappers.push(w); return w
}
function section(title) {
    const span = [...document.body.querySelectorAll('span')].find((s) => norm(s.textContent) === title)
    if (!span) throw new Error('no section ' + title)
    let e = span
    while (e && !e.querySelector(':scope > div.pb-4')) e = e.parentElement
    if (!e) throw new Error('no wrapper for ' + title)
    return e
}
const nums = (el) => [...el.querySelectorAll('input[type=number]')]
const texts = (el) => [...el.querySelectorAll('input[type=text]')]
const btnIn = (el, t) => [...el.querySelectorAll('button')].find((b) => b.textContent.includes(t))
async function setv(input, v) { input.value = String(v); input.dispatchEvent(new Event('input')); await nextTick() }
async function click(el) { (el.element ?? el).click(); await nextTick() }
const removeBtn = (el) => [...el.querySelectorAll('button')].find((b) => b.className.includes('w-8'))
const topButton = (w, t) => w.findAll('button').find((b) => b.text().includes(t))

beforeEach(() => {
    fetchMock = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ success: true }) }))
    globalThis.fetch = fetchMock
    Object.defineProperty(window, 'location', { configurable: true, value: { set href(v) {}, get href() { return '' } } })
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

// one row per list: [section, add button, name, amount]
const LISTS = [
    ['Long-Term Investments', '+ Add', 'Sub Co', 5000, 'lt_investments'],
    ['Other Long-Term Assets', '+ Add', 'Deposit', 700, 'other_lt_assets'],
    ['Right of Use Assets (IFRS 16)', '+ Add', 'HQ lease', 2000, 'rou_assets'],
    ['Other Debtors', '+ Add', 'Staff loans', 250, 'other_debtors'],
    ['Other Creditors', '+ Add', 'Accrued', 600, 'other_creditors'],
    ['Lease Rent Liabilities (IFRS 16)', '+ Add', 'HQ liability', 1800, 'lease_rent_liabilities'],
    ['Long-Term Bank Loans', '+ Add', 'Term loan', 3000, 'lt_bank_loans'],
    ['Other Long-Term Liabilities', '+ Add', 'Deferred tax', 100, 'other_lt_liabilities'],
]

describe('Opening Balances — typing into every list', () => {
    test.each(LISTS)('%s: a name and an amount are saved with the row', async (title, add, name, amount, key) => {
        const w = setup()
        await click(btnIn(section(title), add))
        await setv(texts(section(title))[0], name)
        await setv(nums(section(title))[0], amount)
        await click(topButton(w, 'Save')); await flushPromises()
        const body = JSON.parse(fetchMock.mock.calls[0][1].body)
        expect(body[key]).toHaveLength(1)
        expect(body[key][0]).toMatchObject({ label: name, amount })
    })

    test.each(LISTS)('%s: the ✕ button turns red when the mouse is over it and back when it leaves', async (title, add) => {
        setup()
        await click(btnIn(section(title), add))
        const x = removeBtn(section(title))
        x.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }))
        expect(x.style.background).toBe('rgb(127, 29, 29)')
        expect(x.style.color).toBe('rgb(255, 255, 255)')
        x.dispatchEvent(new MouseEvent('mouseleave', { bubbles: true }))
        expect(x.style.background).toContain('var(--fv-bg-card)')
        expect(x.style.color).toContain('var(--fv-text')
    })
})

describe('Opening Balances — fixed assets', () => {
    test('every fixed-asset box is saved: asset, gross, accumulated, monthly depreciation, months left', async () => {
        const w = setup()
        await click(btnIn(section('Fixed Assets'), '+ Add Asset'))
        const select = section('Fixed Assets').querySelector('select')
        select.value = 'Vehicles'; select.dispatchEvent(new Event('change')); await nextTick()
        const [gross, acc, monthly, months] = nums(section('Fixed Assets'))
        await setv(gross, 80000); await setv(acc, 20000); await setv(monthly, 1000); await setv(months, 60)
        expect(norm(section('Fixed Assets').textContent)).toContain('Net FA: 60,000')
        await click(topButton(w, 'Save')); await flushPromises()
        const body = JSON.parse(fetchMock.mock.calls[0][1].body)
        expect(body.fixed_assets).toEqual([{ label: 'Vehicles', gross_amount: 80000, accum_dep: 20000, monthly_dep: 1000, dep_months_remaining: 60 }])
        expect(body.totals.total_net_fa).toBe(60000)
    })

    test('the fixed-asset ✕ is red on hover too', async () => {
        setup()
        await click(btnIn(section('Fixed Assets'), '+ Add Asset'))
        const x = removeBtn(section('Fixed Assets'))
        x.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }))
        expect(x.style.background).toBe('rgb(127, 29, 29)')
        x.dispatchEvent(new MouseEvent('mouseleave', { bubbles: true }))
        expect(x.style.background).toContain('var(--fv-bg-card)')
    })
})

describe('Opening Balances — the single boxes', () => {
    test('cash, receivables, notes, ODA, payables and the four equity boxes all reach the save', async () => {
        const w = setup()
        await setv(nums(section('Cash & Bank'))[0], 8000)
        await setv(nums(section('Accounts Receivable'))[0], 3000)
        await setv(nums(section('Notes Receivable'))[0], 500)
        await setv(nums(section('ODA Outstanding Balance'))[0], 1500)
        await setv(nums(section('Accounts Payable'))[0], 2200)
        await setv(nums(section('Notes Payable'))[0], 400)
        const equity = [...document.body.querySelectorAll('input[type=number]')].slice(-4)
        await setv(equity[0], 10000); await setv(equity[1], 500); await setv(equity[2], 300); await setv(equity[3], -200)

        await click(topButton(w, 'Save')); await flushPromises()
        const b = JSON.parse(fetchMock.mock.calls[0][1].body)
        expect(b.cash_bank).toBe(8000)
        expect(b.accounts_receivable.amount).toBe(3000)
        expect(b.notes_receivable.amount).toBe(500)
        expect(b.oda_amount).toBe(1500)
        expect(b.accounts_payable.amount).toBe(2200)
        expect(b.notes_payable.amount).toBe(400)
        expect(b.equity).toMatchObject({ paid_up_capital: 10000, legal_reserve: 500, general_reserve: 300, retained_earnings: -200 })
        // assets 8000 + 3000 + 500 = 11,500 ; liabilities 1500 + 2200 + 400 = 4,100 ; equity 10,600
        expect(b.totals).toMatchObject({ total_assets: 11500, total_liabilities: 4100, total_equity: 10600 })
        expect(b.is_balanced).toBe(false)
    })

    test('typing amounts that balance flips the check to balanced', async () => {
        const w = setup()
        await setv(nums(section('Cash & Bank'))[0], 1000)
        expect(w.text()).toContain('Total Assets: 1,000')
        expect(w.text()).not.toContain('Balance sheet is balanced')
        const equity = [...document.body.querySelectorAll('input[type=number]')].slice(-4)
        await setv(equity[0], 1000)
        expect(w.text()).toContain('Balance sheet is balanced')
        await click(topButton(w, 'Save')); await flushPromises()
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).is_balanced).toBe(true)
    })
})
