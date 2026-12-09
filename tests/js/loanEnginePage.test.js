// ══════════════════════════════════════════════════════════════════
//  loanEnginePage.test.js
//
//  Loan Calculator (Pages/LoanEngine/Index.vue), checked by clicking:
//   - mode tabs and what each mode shows / hides (grace, steps, timing)
//   - periods and step-group preview calculated from what is typed
//   - CBE corridor changes (add / remove / net rate)
//   - Calculate: payload per mode, errors, results (cards, strip, table, totals)
//   - Export to Excel: request, filename, errors
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }))

import axios from 'axios'
import Page from '../../resources/js/Pages/LoanEngine/Index.vue'

const norm = (t) => t.replace(/\s+/g, ' ').trim()
let wrappers = []
const open = () => { const w = mount(Page, { attachTo: document.body }); wrappers.push(w); return w }
beforeEach(() => { axios.post.mockReset() })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.restoreAllMocks() })

const box = (w, label) => w.findAll('label').find((l) => norm(l.text()).startsWith(label)).element.parentElement.querySelector('input, select')
const set = async (w, label, v) => { const el = box(w, label); el.value = String(v); el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input')); await w.vm.$nextTick() }
const mode = (w, label) => w.findAll('button').find((b) => b.text() === label)
const calcBtn = (w) => w.findAll('button').find((b) => b.text().includes('Calculate'))
const hasLabel = (w, label) => w.findAll('label').some((l) => norm(l.text()).startsWith(label))
const sentPayload = () => axios.post.mock.calls[0][1]

const ok = (over = {}) => ({
    data: { success: true, data: {
        summary: { original_principal: 1000000, total_interest: 250000.5, total_installments: 1250000.5, total_principal_paid: 1000000 },
        params: { pmt_base: 34722.24, installment_interval: 'monthly', day_count_basis: 'Actual/360', months_per_period: 1, total_periods: 36, grace_periods: 0,
            payment_timing: 'end', schedule_type: 'normal', is_variable: false, is_stepped: false, is_expanded: false, ...over.params },
        schedule: over.schedule ?? [
            { row_type: 'disbursement', period_label: '01 Jan 2026', opening_balance: 0, closing_balance: 1000000, disbursement: 1000000, note: 'Disbursement' },
            { row_type: 'payment', month_num: 1, period_label: '01 Feb 2026', days_in_period: 31, annual_rate: '20.00%', opening_balance: 1000000, interest: 17222.22, principal: 17500, installment: 34722.22, closing_balance: 982500, note: '' },
            { row_type: 'payment', month_num: 2, period_label: '01 Mar 2026', days_in_period: 28, annual_rate: '20.00%', opening_balance: 982500, interest: 15283.33, principal: 19438.89, installment: 34722.22, closing_balance: 0.4, is_last: true, note: 'Final' },
        ],
    } },
})

// ══════════════════════════════════════════════════════════════════
describe('Loan calculator — inputs', () => {
    test('starts with the default loan and five mode tabs', () => {
        const w = open()
        expect(w.text()).toContain('Loan Calculator')
        expect(box(w, 'Principal').value).toBe('1000000')
        expect(box(w, 'Annual Rate').value).toBe('20')
        expect(box(w, 'Term').value).toBe('36')
        expect(box(w, 'Disbursement Date').value).toBe('2026-01-01')
        expect(box(w, 'Installment Interval').value).toBe('monthly')
        expect(box(w, 'Payment Timing').value).toBe('end')
        for (const m of ['Annuity', 'Variable', 'Step-Up', 'Step-Down', 'Grace']) expect(mode(w, m)).toBeTruthy()
    })

    test('the active tab is coloured, the others are not', async () => {
        const w = open()
        expect(mode(w, 'Annuity').attributes('style')).toContain('rgb(29, 78, 216)')
        expect(mode(w, 'Variable').attributes('style')).not.toContain('background')
        await mode(w, 'Variable').trigger('click')
        expect(mode(w, 'Variable').attributes('style')).toContain('rgb(14, 116, 144)')
        expect(mode(w, 'Annuity').attributes('style')).not.toContain('background')
    })

    test('periods = term ÷ months per period, rounded up', async () => {
        const w = open()
        expect(norm(w.text())).toContain('36 periods · 36 months ÷ 1 mo/period')
        await set(w, 'Installment Interval', 'quarterly')
        expect(norm(w.text())).toContain('12 periods · 36 months ÷ 3 mo/period')
        await set(w, 'Installment Interval', 'semi_annual')
        expect(norm(w.text())).toContain('6 periods')
        await set(w, 'Term', 40); await set(w, 'Installment Interval', 'quarterly')
        expect(norm(w.text())).toContain('14 periods')
        await set(w, 'Term', 1); await set(w, 'Installment Interval', 'monthly')
        expect(norm(w.text())).toContain('1 period ·')
        expect(norm(w.text())).not.toContain('1 periods')
    })

    test('Annuity shows timing; no grace or step boxes', () => {
        const w = open()
        expect(hasLabel(w, 'Payment Timing')).toBe(true)
        expect(hasLabel(w, 'Grace Period')).toBe(false)
        expect(w.text()).not.toContain('Step Parameters')
        expect(w.text()).not.toContain('Variable Schedule Logic')
    })

    test('Variable hides timing and shows the logic box with its own grace input', async () => {
        const w = open()
        await mode(w, 'Variable').trigger('click')
        expect(hasLabel(w, 'Payment Timing')).toBe(false)
        expect(w.text()).toContain('Variable Schedule Logic')
        expect(norm(w.text())).toContain('Total Principal ÷ 36 amort. periods')
        expect(norm(w.text())).toContain('Fixed principal / period: 27,778')
        expect(hasLabel(w, 'Grace Period')).toBe(true)
    })

    test('variable: the grace months reduce the amortising periods', async () => {
        const w = open()
        await mode(w, 'Variable').trigger('click')
        await set(w, 'Grace Period', 6)
        expect(norm(w.text())).toContain('÷ 30 amort. periods')
        expect(norm(w.text())).toContain('Fixed principal / period: 33,333')
    })

    test('variable: the fixed principal line disappears with no principal or no amortising periods', async () => {
        const w = open()
        await mode(w, 'Variable').trigger('click')
        await set(w, 'Principal', 0)
        expect(w.text()).not.toContain('Fixed principal / period')
        await set(w, 'Principal', 1000); await set(w, 'Grace Period', 36)
        expect(w.text()).not.toContain('Fixed principal / period')
    })

    test('Step-Up shows step parameters and the group preview', async () => {
        const w = open()
        await mode(w, 'Step-Up').trigger('click')
        expect(w.text()).toContain('Step Parameters')
        expect(hasLabel(w, 'Grace Period')).toBe(false)
        const groups = w.findAll('.space-y-1 > div').map((d) => norm(d.text()))
        expect(groups).toEqual(['Group 1 (p. 1–12)× 1.0000', 'Group 2 (p. 13–24)× 1.0500', 'Group 3 (p. 25–36)× 1.1025'])
    })

    test('Step-Down multiplies by one minus the step', async () => {
        const w = open()
        await mode(w, 'Step-Down').trigger('click')
        const groups = w.findAll('.space-y-1 > div').map((d) => norm(d.text()))
        expect(groups[1]).toBe('Group 2 (p. 13–24)× 0.9500')
        expect(groups[2]).toBe('Group 3 (p. 25–36)× 0.9025')
    })

    test('a semi-annual step gives six groups of six periods', async () => {
        const w = open()
        await mode(w, 'Step-Up').trigger('click')
        await set(w, 'Step Interval', 'semi_annual')
        const groups = w.findAll('.space-y-1 > div').map((d) => norm(d.text()))
        expect(groups.length).toBe(6)
        expect(groups[5]).toBe('Group 6 (p. 31–36)× 1.2763')
    })

    test('quarterly installments make the step groups shorter in periods', async () => {
        const w = open()
        await mode(w, 'Step-Up').trigger('click')
        await set(w, 'Installment Interval', 'quarterly')
        const groups = w.findAll('.space-y-1 > div').map((d) => norm(d.text()))
        expect(groups).toEqual(['Group 1 (p. 1–4)× 1.0000', 'Group 2 (p. 5–8)× 1.0500', 'Group 3 (p. 9–12)× 1.1025'])
    })

    test('no step preview when the step is 0', async () => {
        const w = open()
        await mode(w, 'Step-Up').trigger('click')
        await set(w, 'Step %', 0)
        expect(w.text()).not.toContain('Installment groups:')
    })

    test('the last step group stops at the final period', async () => {
        const w = open()
        await mode(w, 'Step-Up').trigger('click')
        await set(w, 'Term', 30)
        const groups = w.findAll('.space-y-1 > div').map((d) => norm(d.text()))
        expect(groups[2]).toBe('Group 3 (p. 25–30)× 1.1025')
    })

    test('Grace mode shows the grace box in steps of the interval; grace shifts the first group', async () => {
        const w = open()
        await mode(w, 'Grace').trigger('click')
        expect(hasLabel(w, 'Grace Period')).toBe(true)
        expect(box(w, 'Grace Period').getAttribute('step')).toBe('1')
        await set(w, 'Installment Interval', 'quarterly')
        expect(box(w, 'Grace Period').getAttribute('step')).toBe('3')
        expect(w.text()).not.toContain('Step Parameters')
    })

    test('grace months are rounded down to whole periods', async () => {
        const w = open()
        await mode(w, 'Variable').trigger('click')
        await set(w, 'Installment Interval', 'quarterly')
        await set(w, 'Grace Period', 4)
        expect(norm(w.text())).toContain('÷ 11 amort. periods')
        await set(w, 'Grace Period', 2)
        expect(norm(w.text())).toContain('÷ 12 amort. periods')
    })

    test('Step-Down + Grace shows the step parameters and the grace box', async () => {
        const w = open()
        const card = w.findAll('.cursor-pointer').find((c) => c.text().includes('Step-Down + Grace'))
        await card.trigger('click')
        expect(w.text()).toContain('Step Parameters')
        expect(hasLabel(w, 'Grace Period')).toBe(true)
        expect(box(w, 'Schedule Type').value).toBe('step_down_grace')
    })

    test('Step-Up + Grace: groups start after the grace and cover the remaining periods', async () => {
        const w = open()
        await w.findAll('.cursor-pointer').find((c) => c.text().includes('Step-Up + Grace')).trigger('click')
        await set(w, 'Grace Period', 6)
        const groups = w.findAll('.space-y-1 > div').map((d) => norm(d.text()))
        expect(groups).toEqual(['Group 1 (p. 7–18)× 1.0000', 'Group 2 (p. 19–30)× 1.0500', 'Group 3 (p. 31–36)× 1.1025'])
    })

    test('Step-Down + Grace multiplies down after the grace', async () => {
        const w = open()
        await w.findAll('.cursor-pointer').find((c) => c.text().includes('Step-Down + Grace')).trigger('click')
        await set(w, 'Grace Period', 12)
        const groups = w.findAll('.space-y-1 > div').map((d) => norm(d.text()))
        expect(groups).toEqual(['Group 1 (p. 13–24)× 1.0000', 'Group 2 (p. 25–36)× 0.9500'])
    })

    test('the type cards in the empty state pick a type that has no tab (and show the full type list)', async () => {
        const w = open()
        const card = w.findAll('.cursor-pointer').find((c) => c.text().includes('Step-Up + Grace'))
        await card.trigger('click')
        expect(w.text()).toContain('Step Parameters')
        expect(hasLabel(w, 'Grace Period')).toBe(true)
        expect(hasLabel(w, 'Schedule Type')).toBe(true)
        const sel = box(w, 'Schedule Type')
        expect(sel.value).toBe('step_up_grace')
        expect(sel.options.length).toBe(8)
    })

    test('clicking a type card for a tab type just switches tab', async () => {
        const w = open()
        await w.findAll('.cursor-pointer').find((c) => c.text().includes('Variable')).trigger('click')
        expect(w.text()).toContain('Variable Schedule Logic')
        expect(hasLabel(w, 'Schedule Type')).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Loan calculator — corridor changes', () => {
    test('none at first; Add makes a card, ✕ removes it', async () => {
        const w = open()
        expect(w.text()).toContain('No changes — base rate applies throughout.')
        const add = w.findAll('button').find((b) => b.text() === '+ Add')
        await add.trigger('click'); await add.trigger('click')
        expect(w.text()).toContain('Change 1'); expect(w.text()).toContain('Change 2')
        expect(w.text()).not.toContain('No changes')
        await w.findAll('button').find((b) => b.text() === '✕').trigger('click')
        expect(w.text()).not.toContain('Change 2')
        await w.findAll('button').find((b) => b.text() === '✕').trigger('click')
        expect(w.text()).toContain('No changes')
    })

    test('✕ removes the card that was clicked, keeping the others', async () => {
        const w = open()
        const add = w.findAll('button').find((b) => b.text() === '+ Add')
        await add.trigger('click'); await add.trigger('click')
        const dates = () => w.findAll('.grid-cols-3 input[type=date]')
        await dates()[0].setValue('2026-01-01'); await dates()[1].setValue('2026-02-01')
        await w.findAll('button').filter((b) => b.text() === '✕')[0].trigger('click')
        expect(dates().length).toBe(1)
        expect(dates()[0].element.value).toBe('2026-02-01')
    })

    test('net rate = corridor + margin, shown live', async () => {
        const w = open()
        await w.findAll('button').find((b) => b.text() === '+ Add').trigger('click')
        expect(w.text()).toContain('0.00%')
        const [corr, margin] = w.findAll('input[step="0.25"], input[step="0.01"]').filter((i) => i.attributes('type') === 'number' && i.element.closest('.grid-cols-3'))
        await corr.setValue('27.25'); await margin.setValue('1.5')
        expect(norm(w.text())).toContain('28.75%')
    })

    test('changes travel in the request', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await w.findAll('button').find((b) => b.text() === '+ Add').trigger('click')
        const card = w.find('.grid-cols-3')
        await card.find('input[type=date]').setValue('2026-06-01')
        const [corr, margin] = card.findAll('input[type=number]')
        await corr.setValue('27.25'); await margin.setValue('1.5')
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(sentPayload().corridor_changes).toEqual([{ date: '2026-06-01', corridor_rate: 27.25, margin: 1.5 }])
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Loan calculator — Calculate', () => {
    test('posts the default loan to the calculate address', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(axios.post).toHaveBeenCalledTimes(1)
        expect(axios.post.mock.calls[0][0]).toBe('/loan-engine/calculate')
        expect(sentPayload()).toEqual({
            principal: 1000000, annual_rate: 20, term_months: 36, disbursement_date: '2026-01-01', payment_timing: 'end',
            installment_interval: 'monthly', schedule_type: 'normal', grace_months: 0, step_pct: 0, step_interval: 'annual', corridor_changes: [],
        })
    })

    test('typed values are numbers in the request', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await set(w, 'Principal', 500000); await set(w, 'Annual Rate', 18.5); await set(w, 'Term', 24)
        await set(w, 'Disbursement Date', '2026-03-15'); await set(w, 'Installment Interval', 'quarterly'); await set(w, 'Payment Timing', 'begin')
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(sentPayload()).toMatchObject({ principal: 500000, annual_rate: 18.5, term_months: 24, disbursement_date: '2026-03-15', installment_interval: 'quarterly', payment_timing: 'begin' })
    })

    test('Annuity: grace and step values left in the form are not sent', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await mode(w, 'Grace').trigger('click'); await set(w, 'Grace Period', 6)
        await mode(w, 'Step-Up').trigger('click'); await set(w, 'Step %', 8)
        await mode(w, 'Annuity').trigger('click')
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(sentPayload()).toMatchObject({ schedule_type: 'normal', grace_months: 0, step_pct: 0, step_interval: 'annual' })
    })

    test('Step-Up sends its step and keeps grace at 0', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await mode(w, 'Step-Up').trigger('click'); await set(w, 'Step %', 7.5); await set(w, 'Step Interval', 'semi_annual')
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(sentPayload()).toMatchObject({ schedule_type: 'step_up', step_pct: 7.5, step_interval: 'semi_annual', grace_months: 0 })
    })

    test('Grace sends the grace months and no step', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await mode(w, 'Grace').trigger('click'); await set(w, 'Grace Period', 6)
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(sentPayload()).toMatchObject({ schedule_type: 'grace_cap', grace_months: 6, step_pct: 0 })
    })

    test('Variable always pays at the end and keeps its grace', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await set(w, 'Payment Timing', 'begin')
        await mode(w, 'Variable').trigger('click'); await set(w, 'Grace Period', 3)
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(sentPayload()).toMatchObject({ schedule_type: 'variable', payment_timing: 'end', grace_months: 3, step_pct: 0 })
    })

    test('"Calculating…" shows and the button is off until the answer comes', async () => {
        let done
        axios.post.mockImplementationOnce(() => new Promise((r) => { done = () => r(ok()) }))
        const w = open()
        await calcBtn(w).trigger('click')
        expect(w.text()).toContain('Calculating…')
        expect(w.findAll('button').find((b) => b.text().includes('Calculating…')).attributes('disabled')).toBeDefined()
        expect(w.text()).not.toContain('Select a schedule type')              // no empty-state while waiting
        done(); await flushPromises()
        expect(w.text()).toContain('Calculate Schedule')
        expect(calcBtn(w).attributes('disabled')).toBeUndefined()
    })

    test('before any result: empty state, no export button', () => {
        const w = open()
        expect(w.text()).toContain('Select a schedule type and click')
        expect(w.text()).not.toContain('Export to Excel')
        expect(w.text()).not.toContain('Amortisation Schedule')
    })

    test('the four summary cards', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        const cards = w.findAll('.summary-card').map((c) => norm(c.text()))
        expect(cards[0]).toBe('Principal1,000,000.00')
        expect(cards[1]).toBe('PMT (monthly)34,722.24')
        expect(cards[2]).toBe('Total Interest250,000.50')
        expect(cards[3]).toBe('Total Paid1,250,000.50')
    })

    test('the second card is named after the schedule type', async () => {
        axios.post.mockResolvedValueOnce(ok({ params: { is_variable: true, principal_per_period: 27777.78, pmt_base: 27777.78 } }))
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(norm(w.findAll('.summary-card')[1].text())).toContain('Principal / Period')
        axios.post.mockResolvedValueOnce(ok({ params: { is_stepped: true, step_pct: 0.05, step_interval_periods: 12 } }))
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(norm(w.findAll('.summary-card')[1].text())).toContain('Base PMT (Grp 1)')
    })

    test('the facts strip', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        const t = norm(w.text())
        for (const s of ['Basis: Actual/360', 'Interval: monthly (1 mo/period)', 'Periods: 36', 'Grace: 0 periods', 'Timing: end', 'Type: normal']) expect(t).toContain(s)
        expect(t).not.toContain('↳')
    })

    test('variable and stepped notes in the strip; the timing is left out for variable', async () => {
        axios.post.mockResolvedValueOnce(ok({ params: { is_variable: true, principal_per_period: 27777.78 } }))
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(norm(w.text())).toContain('↳ Variable: fixed principal 27,777.78 / period')
        expect(norm(w.text())).not.toContain('Timing:')
        axios.post.mockResolvedValueOnce(ok({ params: { is_stepped: true, step_pct: 0.055, step_interval_periods: 12, pmt_base: 30000 } }))
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(norm(w.text())).toContain('↳ Step: 5.5% every 12 period(s) · Base PMT = 30,000.00')
    })

    test('the schedule table: rows, row count, disbursement and totals', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('3 rows')
        const heads = w.findAll('th').map((h) => h.text())
        expect(heads).toEqual(['#', 'Date', 'Days', 'Annual Rate', 'Opening Balance', 'Interest', 'Principal', 'Installment', 'Closing Balance', 'Note'])
        const rows = w.findAll('tbody tr').map((r) => r.findAll('td').map((c) => norm(c.text())))
        expect(rows[0]).toEqual(['D', '01 Jan 2026', '—', '—', '0.00', '—', '—', '1,000,000.00', '1,000,000.00', 'Disbursement'])
        expect(rows[1]).toEqual(['1', '01 Feb 2026', '31', '20.00%', '1,000,000.00', '17,222.22', '17,500.00', '34,722.22', '982,500.00', ''])
        const foot = w.findAll('tfoot td').map((c) => norm(c.text()))
        expect(foot).toContain('TOTALS'); expect(foot).toContain('250,000.50'); expect(foot).toContain('1,250,000.50')
    })

    test('row types are coloured: disbursement, normal and last', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        const rows = w.findAll('tbody tr')
        expect(rows[0].classes()).toContain('disbursement-row')
        expect(rows[1].classes()).toContain('normal-row')
        expect(rows[2].classes()).toContain('last-row')
    })

    test('a closing balance under 1 is shown in green', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        const last = w.findAll('tbody tr')[2].findAll('td')[8]
        expect(last.attributes('style')).toContain('--zv-green')
        expect(w.findAll('tbody tr')[1].findAll('td')[8].attributes('style') ?? '').not.toContain('--zv-green')
    })

    test('grace, adjusted and accrual rows have their own look', async () => {
        axios.post.mockResolvedValueOnce(ok({ schedule: [
            { row_type: 'payment', month_num: 1, period_label: 'a', days_in_period: 30, annual_rate: '20%', opening_balance: 100, interest: 1, principal: 0, installment: 1, closing_balance: 100, is_grace: true, note: 'Grace' },
            { row_type: 'payment', month_num: 2, period_label: 'b', days_in_period: 30, annual_rate: '20%', opening_balance: 100, interest: 1, principal: 9, installment: 10, closing_balance: 91, is_adjusted: true, note: 'Adj' },
            { row_type: 'accrual', month_num: 3, period_label: 'c', days_in_period: 0, annual_rate: '20%', opening_balance: 91, monthly_interest: 1, interest: 1, principal: 0, installment: 0, closing_balance: 91, note: 'Accrued' },
        ] }))
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        const rows = w.findAll('tbody tr')
        expect(rows[0].classes()).toContain('grace-row')
        expect(rows[2].classes()).toContain('accrual-row')
        expect(rows[0].findAll('td')[9].attributes('style')).toContain('rgb(251, 191, 36)')
        expect(rows[1].findAll('td')[7].attributes('style')).toContain('--zv-amber')
        expect(rows[1].findAll('td')[9].attributes('style')).toContain('rgb(251, 146, 60)')
        expect(rows[2].findAll('td')[5].text()).toBeDefined()
        expect(rows[2].findAll('td')[2].text()).toBe('—')                    // 0 days shows a dash
    })

    test('quarterly / semi-annual results show two interest columns and the expanded note', async () => {
        axios.post.mockResolvedValueOnce(ok({ params: { is_expanded: true, installment_interval: 'quarterly' }, schedule: [
            { row_type: 'disbursement', period_label: 'd', opening_balance: 0, closing_balance: 100, disbursement: 100, note: '' },
            { row_type: 'accrual', month_num: 1, period_label: 'm1', days_in_period: 31, annual_rate: '20%', opening_balance: 100, monthly_interest: 1.5, interest: 1.5, principal: 0, installment: 0, closing_balance: 100, note: '' },
            { row_type: 'payment', month_num: 3, period_label: 'm3', days_in_period: 31, annual_rate: '20%', opening_balance: 100, monthly_interest: 1.6, interest_payment: 4.7, interest: 4.7, principal: 20, installment: 24.7, closing_balance: 80, note: '' },
            { row_type: 'payment', month_num: 6, period_label: 'm6', days_in_period: 30, annual_rate: '20%', opening_balance: 80, monthly_interest: 1.2, interest_payment: 3, principal: 20, installment: 23, closing_balance: 60, is_grace: true, note: '' },
        ] }))
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.findAll('th').map((h) => h.text())).toContain('Monthly Interest')
        expect(w.findAll('th').map((h) => h.text())).toContain('Interest Payment')
        expect(norm(w.text())).toContain('↳ Expanded: accrual rows shown between payment rows')
        const rows = w.findAll('tbody tr').map((r) => r.findAll('td').map((c) => norm(c.text())))
        expect(rows[0].slice(5, 7)).toEqual(['—', '—'])
        expect(rows[1].slice(5, 7)).toEqual(['1.50', '0.00'])               // accrual: monthly interest only
        expect(rows[2].slice(5, 7)).toEqual(['1.60', '4.70'])               // payment: both
        expect(rows[3].slice(5, 7)).toEqual(['1.20', '0.00'])               // grace payment pays no interest
        expect(w.findAll('tfoot td').length).toBe(8)
    })

    test('an answer with success false shows its message, else a default', async () => {
        axios.post.mockResolvedValueOnce({ data: { success: false, error: 'Term too long' } })
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('Term too long')
        expect(w.text()).not.toContain('Amortisation Schedule')
        axios.post.mockResolvedValueOnce({ data: { success: false } })
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('Calculation failed')
    })

    test('validation errors are joined with " | "', async () => {
        axios.post.mockRejectedValueOnce({ response: { data: { errors: { principal: ['Principal is required.'], term_months: ['Too small.', 'Must be whole.'] } } } })
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('Principal is required. | Too small. | Must be whole.')
    })

    test('other failures show the server error, the exception message, or "Server error"', async () => {
        const w = open()
        axios.post.mockRejectedValueOnce({ response: { data: { error: 'Engine offline' } } })
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('Engine offline')
        axios.post.mockRejectedValueOnce(new Error('Network Error'))
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('Network Error')
        axios.post.mockRejectedValueOnce({})
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('Server error')
    })

    test('a new calculation clears the old result and error first; changing tabs clears the result', async () => {
        axios.post.mockResolvedValueOnce(ok())
        const w = open()
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('Amortisation Schedule')
        await mode(w, 'Step-Up').trigger('click')
        expect(w.text()).not.toContain('Amortisation Schedule')
        expect(w.text()).toContain('Select a schedule type')
        axios.post.mockRejectedValueOnce(new Error('boom'))
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).toContain('boom')
        axios.post.mockResolvedValueOnce(ok())
        await calcBtn(w).trigger('click'); await flushPromises()
        expect(w.text()).not.toContain('boom')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Loan calculator — Export to Excel', () => {
    let click, created
    beforeEach(() => {
        created = []
        URL.createObjectURL = vi.fn(() => 'blob:xyz'); URL.revokeObjectURL = vi.fn()
        click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function () { created.push({ href: this.href, download: this.download }) })
    })
    const calcFirst = async (w) => { axios.post.mockResolvedValueOnce(ok()); await calcBtn(w).trigger('click'); await flushPromises() }
    const exportBtns = (w) => w.findAll('button').filter((b) => b.text().includes('Export to Excel'))

    test('two export buttons appear only after a result', async () => {
        const w = open()
        expect(exportBtns(w).length).toBe(0)
        await calcFirst(w)
        expect(exportBtns(w).length).toBe(2)
    })

    test('posts the same request to the export address, asking for a file', async () => {
        const w = open()
        await mode(w, 'Step-Up').trigger('click')
        await calcFirst(w)
        axios.post.mockResolvedValueOnce({ data: new Uint8Array([1]), headers: {} })
        await exportBtns(w)[0].trigger('click'); await flushPromises()
        const [url, body, opts] = axios.post.mock.calls[1]
        expect(url).toBe('/loan-engine/export')
        expect(body).toEqual(axios.post.mock.calls[0][1])
        expect(opts).toEqual({ responseType: 'blob' })
    })

    test('saves under the server\'s filename', async () => {
        const w = open(); await calcFirst(w)
        axios.post.mockResolvedValueOnce({ data: new Uint8Array([1]), headers: { 'content-disposition': 'attachment; filename="Loan_2026.xlsx"' } })
        await exportBtns(w)[1].trigger('click'); await flushPromises()
        expect(created).toEqual([{ href: 'blob:xyz', download: 'Loan_2026.xlsx' }])
        expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:xyz')
    })

    test('without a filename it is LoanSchedule.xlsx', async () => {
        const w = open(); await calcFirst(w)
        axios.post.mockResolvedValueOnce({ data: new Uint8Array([1]), headers: {} })
        await exportBtns(w)[0].trigger('click'); await flushPromises()
        expect(created[0].download).toBe('LoanSchedule.xlsx')
    })

    test('"Preparing…" shows and both buttons are off while the file is made', async () => {
        const w = open(); await calcFirst(w)
        let done
        axios.post.mockImplementationOnce(() => new Promise((r) => { done = () => r({ data: new Uint8Array([1]), headers: {} }) }))
        await exportBtns(w)[0].trigger('click')
        expect(w.findAll('button').filter((b) => b.text().includes('Preparing…')).length).toBe(2)
        expect(w.findAll('button').filter((b) => b.text().includes('Preparing…')).every((b) => b.attributes('disabled') !== undefined)).toBe(true)
        done(); await flushPromises()
        expect(exportBtns(w).length).toBe(2)
    })

    test('a failed export says so and keeps the schedule', async () => {
        const w = open(); await calcFirst(w)
        axios.post.mockRejectedValueOnce(new Error('Request failed with status code 500'))
        await exportBtns(w)[0].trigger('click'); await flushPromises()
        expect(w.text()).toContain('Export failed: Request failed with status code 500')
        expect(w.text()).toContain('Amortisation Schedule')
        axios.post.mockRejectedValueOnce({})
        await exportBtns(w)[0].trigger('click'); await flushPromises()
        expect(w.text()).toContain('Export failed: Unknown error')
    })
})
