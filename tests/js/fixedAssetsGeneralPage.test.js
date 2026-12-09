// ══════════════════════════════════════════════════════════════════
//  fixedAssetsGeneralPage.test.js
//
//  Fixed Assets — General (Pages/FinancialPlan/FixedAssetsGeneral.vue):
//   - rows: add / remove, asset pick fills name, totals
//   - equity % and debt % always add to 100
//   - loan box only when debt > 0; interval hint
//   - payment pop-up: Installment fields / Customize tranches, saved into the row
//   - Save / Calculate / Save & Next: addresses, payload, messages
//   - results: depreciation, cash payment, loan principal and interest, totals, locked months
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/FixedAssetsGeneral.vue'
import { route, router, sent } from './_pageHelpers.js'

const base = () => ({
    company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', plan_year: 2026 }, planNav: {},
    assetSettings: [{ id: 1, asset_name: 'Office' }, { id: 2, asset_name: 'Truck' }], savedRows: [], calcRows: [],
})
const row = (o = {}) => ({ id: 5, fixed_asset_setting_id: 1, asset_name: 'Office', total_cost: 12000, depreciation_years: 5, start_date: '2026-03', equity_pct: 100, debt_pct: 0, payment_term: 'cash', ...o })
let wrappers = []
function open(over = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { ...base(), ...over }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const btn = (w, t) => w.findAll('button').find((b) => b.text().includes(t))
const interval = (w) => w.findAll('select').find((x) => x.find('option[value=quarterly]').exists())
const ins = (w, sel) => w.findAll(`tbody ${sel}`)
let fetchMock
beforeEach(() => {
    sent.length = 0
    fetchMock = vi.fn(async () => ({ json: async () => ({ success: true, summary: { rows_calculated: 1 } }) }))
    globalThis.fetch = fetchMock
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })
const body = (i = 0) => JSON.parse(fetchMock.mock.calls[i][1].body)

describe('General assets — rows', () => {
    test('empty → invitation; Add Asset adds rows, defaulting to cash, 100% equity, plan-year January', async () => {
        const w = open()
        expect(w.text()).toContain('No assets yet')
        await btn(w, 'Add Asset').trigger('click')
        await btn(w, 'Add Asset').trigger('click')
        expect(w.findAll('tbody tr').length).toBe(2)
        expect(w.text()).toContain('2 asset(s)')
        expect(w.find('input[type=month]').element.value).toBe('2026-01')
        expect(w.findAll('tbody select')[1].element.value).toBe('cash')
        await w.findAll('button.fv-action-btn-danger')[0].trigger('click')
        expect(w.findAll('tbody tr').length).toBe(1)
    })

    test('choosing an asset fills its name for the save', async () => {
        const w = open({ savedRows: [row({ asset_name: '', fixed_asset_setting_id: '' })] })
        await w.find('tbody select').setValue(2)
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(body().rows[0]).toMatchObject({ fixed_asset_setting_id: 2, asset_name: 'Truck' })
    })

    test('the footer sums the cost of all rows', async () => {
        const w = open({ savedRows: [row(), row({ id: 6, total_cost: 3000 })] })
        expect(w.find('tfoot').text()).toContain('15,000')
        await w.find('input[placeholder="0.00"]').setValue('1000')
        expect(w.find('tfoot').text()).toContain('4,000')
    })

    test('no asset settings → warning', () => {
        expect(open({ assetSettings: [] }).text()).toContain('No General Fixed Assets Configured')
        expect(open().text()).not.toContain('No General Fixed Assets Configured')
    })
})

describe('General assets — equity / debt and loan', () => {
    const pct = (w) => w.findAll('tbody input[type=number]').filter((i) => i.attributes('max') === '100' && i.attributes('step') !== '0.01')

    test('equity and debt always add to 100, both directions, clamped', async () => {
        const w = open({ savedRows: [row()] })
        const [eq, debt] = pct(w)
        expect(eq.element.value).toBe('100'); expect(debt.element.value).toBe('0')
        await eq.setValue('70')
        expect(pct(w)[1].element.value).toBe('30')
        await pct(w)[1].setValue('45')
        expect(pct(w)[0].element.value).toBe('55')
        await pct(w)[0].setValue('150')
        expect(pct(w)[1].element.value).toBe('0')
        await pct(w)[1].setValue('-20')
        expect(pct(w)[0].element.value).toBe('100')
    })

    test('the loan box appears only for rows with debt', async () => {
        const w = open({ savedRows: [row(), row({ id: 6, asset_name: 'Truck', equity_pct: 60, debt_pct: 40 })] })
        expect(w.text()).toContain('Loan Config — Truck')
        expect(w.text()).not.toContain('Loan Config — Office')
        await pct_set(w)
    })
    async function pct_set(w) {
        const eq = w.findAll('tbody tr')[1].findAll('input[type=number]').find((i) => i.element.value === '60')
        await eq.setValue('100')
        expect(w.text()).not.toContain('Loan Config')
    }

    test('loan terms are sent; non-monthly interval shows the multiple-of hint', async () => {
        const w = open({ savedRows: [row({ equity_pct: 50, debt_pct: 50, payment_term: 'installment' })] })
        expect(w.text()).not.toContain('multiples of')
        await interval(w).setValue('quarterly')
        expect(w.text()).toContain('multiples of 3 months')
        await interval(w).setValue('semi_annual')
        expect(w.text()).toContain('multiples of 6 months')
        const nums = w.findAll('input[max="50"], input[max="360"], input[max="60"]').filter((i) => i.attributes('step') !== '1' || true).slice(-3)
        await nums[0].setValue('12.5'); await nums[1].setValue('48'); await nums[2].setValue('6')
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(body().rows[0]).toMatchObject({ interest_pct: 12.5, tenor_months: 48, grace_months: 6, installment_interval: 'semi_annual' })
    })
})

describe('General assets — payment pop-up', () => {
    const cfgBtn = (w) => w.find('button[title="Configure payment"]')
    const modal = (w) => w.find('.fixed')

    test('Cash has no configure button', () => {
        expect(cfgBtn(open({ savedRows: [row()] })).exists()).toBe(false)
    })

    test('Installment: fields, remaining balance text, Apply stores config in the row', async () => {
        const w = open({ savedRows: [row({ payment_term: 'installment' })] })
        await cfgBtn(w).trigger('click')
        const m = modal(w)
        expect(m.exists()).toBe(true)
        const f = m.findAll('input[type=number]')
        await f[0].setValue('20'); await f[1].setValue('30'); await f[4].setValue('5')
        expect(m.text()).toContain('Remaining balance: 50%')
        expect(m.text()).toContain('distributed across 5 instalment(s)')
        await m.find('select').setValue('quarterly')
        await btn(w, 'Apply').trigger('click')
        expect(modal(w).exists()).toBe(false)
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(body().rows[0].installment_config).toMatchObject({ reservation_pct: 20, contractual_pct: 30, count: 5, interval: 'quarterly' })
    })

    test('reopening shows what was stored; Cancel discards edits', async () => {
        const w = open({ savedRows: [row({ payment_term: 'installment', installment_config: { reservation_pct: 10, contractual_pct: 10, count: 4, interval: 'annual' } })] })
        await cfgBtn(w).trigger('click')
        expect(modal(w).findAll('input[type=number]')[0].element.value).toBe('10')
        expect(modal(w).text()).toContain('Remaining balance: 80%')
        await modal(w).findAll('input[type=number]')[0].setValue('99')
        await btn(w, 'Cancel').trigger('click')
        expect(modal(w).exists()).toBe(false)
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(body().rows[0].installment_config.reservation_pct).toBe(10)
    })

    test('Customize: five tranches with a running total, stored as rate / days', async () => {
        const w = open({ savedRows: [row({ payment_term: 'customize' })] })
        await cfgBtn(w).trigger('click')
        const m = modal(w)
        expect(m.findAll('input[placeholder="% Rate"]')).toHaveLength(5)
        const rates = m.findAll('input[placeholder="% Rate"]'), days = m.findAll('input[placeholder=Days]')
        await rates[0].setValue('40'); await days[0].setValue('0')
        await rates[1].setValue('60'); await days[1].setValue('90')
        expect(m.text()).toContain('100%')
        await btn(w, 'Apply').trigger('click')
        await btn(w, 'Save').trigger('click'); await flushPromises()
        const t = body().rows[0].custom_payment.tranches
        expect(t).toHaveLength(5)
        expect(t[0]).toEqual({ rate: 40, days: 0 }); expect(t[1]).toEqual({ rate: 60, days: 90 })
        expect(t[2]).toEqual({ rate: 0, days: 0 })
    })

    test('the close cross also closes it', async () => {
        const w = open({ savedRows: [row({ payment_term: 'customize' })] })
        await cfgBtn(w).trigger('click')
        await modal(w).find('button.fv-action-btn-danger').trigger('click')
        expect(modal(w).exists()).toBe(false)
    })
})

describe('General assets — Save, Calculate, Save & Next', () => {
    test('Save posts the rows (no internal ids) to the general address', async () => {
        const w = open({ savedRows: [row()] })
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls[0][0]).toBe('/companies/7/plans/9/fixed-assets/general')
        expect(body().rows[0]._uid).toBeUndefined()
        expect(body().rows[0]).toMatchObject({ id: 5, total_cost: 12000, depreciation_years: 5, start_date: '2026-03', equity_pct: 100, debt_pct: 0, payment_term: 'cash' })
        expect(w.text()).toContain('Assets saved successfully.')
    })

    test('refused / failed save messages', async () => {
        const w = open({ savedRows: [row()] })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Cost required' }) })
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Cost required')
        fetchMock.mockRejectedValueOnce(new Error('x'))
        await btn(w, 'Save').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Save failed.')
    })

    test('Calculate: saves, calculates, reports, reloads; disabled without rows', async () => {
        expect(btn(open(), 'Calculate').attributes('disabled')).toBeDefined()
        const w = open({ savedRows: [row()] })
        await btn(w, 'Calculate').trigger('click'); await flushPromises()
        expect(fetchMock.mock.calls.map((c) => c[0])).toEqual(['/companies/7/plans/9/fixed-assets/general', '/companies/7/plans/9/fixed-assets/general/calculate'])
        expect(w.text()).toContain('Calculated: 1 asset(s)')
        expect(router.reload).toHaveBeenCalledWith({ only: ['calcRows', 'planNav'] })
    })

    test('failed calculation shows the message and does not reload', async () => {
        const w = open({ savedRows: [row()] })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: true }) })
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'Bad dates' }) })
        router.reload.mockClear()
        await btn(w, 'Calculate').trigger('click'); await flushPromises()
        expect(w.text()).toContain('Bad dates')
        expect(router.reload).not.toHaveBeenCalled()
    })

    test('Save & Next goes to Per Employee only when the save worked', async () => {
        const w = open({ savedRows: [row()] })
        await btn(w, 'Next').trigger('click'); await flushPromises()
        expect(router.visit).toHaveBeenCalledWith('/companies/7/plans/9/fixed-assets/per-employee')
        router.visit.mockClear()
        fetchMock.mockResolvedValueOnce({ json: async () => ({ success: false, message: 'No' }) })
        await btn(w, 'Next').trigger('click'); await flushPromises()
        expect(router.visit).not.toHaveBeenCalled()
    })

    test('buttons lock and say Saving… while a save is running', async () => {
        const w = open({ savedRows: [row()] })
        let done; fetchMock.mockReturnValueOnce(new Promise((r) => { done = r }))
        await btn(w, 'Save').trigger('click')
        expect(w.text()).toContain('Saving…')
        expect(btn(w, 'Calculate').attributes('disabled')).toBeDefined()
        done({ json: async () => ({ success: true }) }); await flushPromises()
        expect(w.text()).not.toContain('Saving…')
    })
})

describe('General assets — results', () => {
    const calc = () => [{ asset_row_id: 5, dep: [200, 200, ...Array(10).fill(0)], total_depreciation: 400,
        pay: [6000, ...Array(11).fill(0)], total_equity_payment: 6000,
        loan_principal: [0, 500, ...Array(10).fill(0)], total_loan_principal: 500,
        loan_interest: [0, 30, ...Array(10).fill(0)], total_loan_interest: 30 }]

    test('four lines per asset with their annual totals and the column total', () => {
        const w = open({ savedRows: [row()], calcRows: calc() })
        const t = w.text()
        for (const x of ['Depreciation', 'CAPEX Cash Payment', 'Loan Principal', 'Loan Interest']) expect(t).toContain(x)
        expect(t).toContain('Office')
        expect(w.findAll('tr').find((r) => r.text().includes('Depreciation') && r.text().includes('400'))).toBeTruthy()
        expect(w.findAll('tr').find((r) => r.text().includes('CAPEX Cash Payment')).text()).toContain('6,000')
        expect(w.findAll('tr').find((r) => r.text().includes('Loan Interest')).text()).toContain('30')
    })

    test('loan lines are hidden when there is no loan; an unknown row shows Asset #id', () => {
        const c = calc()[0]
        const w = open({ savedRows: [row()], calcRows: [{ ...c, asset_row_id: 99, total_loan_principal: 0 }] })
        expect(w.text()).not.toContain('Loan Principal')
        expect(w.text()).toContain('Asset #99')
    })

    test('the table follows new results from the server', async () => {
        const w = open({ savedRows: [row()], calcRows: calc() })
        await w.setProps({ calcRows: [] })
        expect(w.text()).not.toContain('CAPEX Cash Payment')
    })

    test('Modified plan: the totals add up the open months only', () => {
        // payment of 6,000 is in Jan (closed) and depreciation is in Jan-Feb (closed): nothing left
        const w = open({ savedRows: [row()], calcRows: calc(), lockedMonths: [0, 1, 2] })
        const line = (label) => w.findAll('tr').find((r) => r.text().includes(label))
        expect(line('CAPEX Cash Payment').text()).not.toContain('6,000')
        expect(line('TOTAL DEPRECIATION').text()).not.toContain('400')
        const all = open({ savedRows: [row()], calcRows: calc() })
        expect(all.findAll('tr').find((r) => r.text().includes('CAPEX Cash Payment')).text()).toContain('6,000')
    })

    test('Modified plan: banner, closed months have no column, totals cover the open months', () => {
        const w = open({ savedRows: [row()], calcRows: calc(), lockedMonths: [0, 1, 2] })
        expect(w.text()).toContain('The first 3 months are closed as actuals')
        const heads = w.findAll('thead th').map((t) => t.text())
        for (const m of ['Jan', 'Feb', 'Mar']) expect(heads, m).not.toContain(m)
        expect(heads).toContain('Apr')
        expect(heads).toContain('Dec')
        expect(heads).toContain('Remaining')
        expect(heads).not.toContain('Annual')
        const full = open({ savedRows: [row()], calcRows: calc() }).findAll('thead th').map((t) => t.text())
        expect(full).toContain('Jan')
        expect(full).toContain('Annual')
    })
})
