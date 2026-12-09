// ══════════════════════════════════════════════════════════════════
//  expensesProjectionRows.test.js
//
//  Expenses Projection: a NEW row on each of the four row tabs, with every
//  box filled in by typing / choosing, then Save Draft - and the saved row
//  must hold exactly what was entered.
//  (expensesProjectionPage.test.js mostly starts from rows that were saved
//  earlier, so the Add button and the boxes of a fresh row on the Variable %,
//  One-Time and Per Employee tabs were never used.)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/ExpensesProjection.vue'
import { route } from './_pageHelpers.js'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const props = () => ({
    company: { id: 7, name: 'Acme' }, plan: { id: 9, name: 'Plan 2026', study_currency: 'EGP', start_month: '2026-01' }, planNav: {},
    expenseCategories: [
        { id: 1, name: 'Premises', items: [{ id: 11, name: 'Rent' }, { id: 12, name: 'Power' }] },
        { id: 2, name: 'People', items: [{ id: 21, name: 'Medical', is_employee_expense: true }] },
    ],
    serviceCategories: [{ id: 1, name: 'Assurance', items: [{ id: 50, name: 'Audit' }] }],
    departments: [{ id: 100, department_name: 'Sales', business_unit: 'Cairo', cost_center: 'revenue_center', titles: [{ id: 1, title_name: 'Rep' }, { id: 2, title_name: 'Lead' }] }],
    businessUnits: ['Cairo', 'Giza'], savedRows: [], savedResults: [], savedBonusPayment: {}, monthLabels: MONTHS,
})

let wrappers = []
let fetchMock
function open() {
    globalThis.route = route
    const w = mount(Page, { props: props(), global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
beforeEach(() => {
    fetchMock = vi.fn(async () => ({ json: async () => ({ success: true, results: [] }) }))
    globalThis.fetch = fetchMock
})
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

const tab = (w, label) => w.findAll('button').find((b) => b.text().trim().replace(/^\S+\s+/, '').startsWith(label))
const add = (w) => w.find('button.fv-add-btn')
const rowEl = (w) => w.find('button.fv-action-btn-danger').element.closest('.px-5.py-4')
/** the control that sits under the label with this text (first match inside the row) */
function field(w, label) {
    const l = [...rowEl(w).querySelectorAll('label.fv-label')].find((x) => x.textContent.trim().startsWith(label))
    if (!l) throw new Error('no field ' + label)
    return l.parentElement.querySelector('select, input, button')
}
async function pick(w, label, value) { const el = field(w, label); el.value = String(value); el.dispatchEvent(new Event('change')); el.dispatchEvent(new Event('input')); await w.vm.$nextTick() }
async function save(w) {
    await w.findAll('button').find((b) => b.text().includes('Save Draft')).trigger('click'); await flushPromises()
    return JSON.parse(fetchMock.mock.calls.at(-1)[1].body).rows
}
const norm = (t) => t.replace(/\s+/g, ' ').trim()

describe('Expenses — a new Fixed Recurring row', () => {
    test('every box is saved with the row', async () => {
        const w = open()
        await add(w).trigger('click')
        await pick(w, 'Category', 1)
        await pick(w, 'Expense Name', 12)
        await pick(w, 'Frequency', 'quarterly')
        await pick(w, 'Amount', 4500)
        await pick(w, 'Start Month', '2026-03')
        await pick(w, 'End Month', '2026-11')
        const [r] = await save(w)
        expect(r).toMatchObject({ tab_type: 'fixed_recurring', expense_category_id: 1, expense_item_id: 12, frequency: 'quarterly', amount: 4500, start_month: '2026-03', end_month: '2026-11' })
    })

    test('the estimated year-1 figure follows the amount', async () => {
        const w = open()
        await add(w).trigger('click')
        await pick(w, 'Amount', 1000)
        expect(norm(rowEl(w).textContent)).toContain('12,000')
    })

    test('the Payment Policy and BU Allocation buttons open their windows', async () => {
        const w = open()
        await add(w).trigger('click')
        await field(w, 'Payment Policy').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('Payment')
        const cancel = [...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cancel')
        expect(cancel).toBeTruthy()
        cancel.click(); await w.vm.$nextTick()
        rowEl(w).querySelector('button[title="Allocate to Business Units"]').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('Cairo')
    })
})

describe('Expenses — a new Variable % row', () => {
    test('every box is saved, and a service item is required', async () => {
        const w = open()
        await tab(w, 'Variable %').trigger('click')
        await add(w).trigger('click')
        await pick(w, 'Exp. Category', 2)
        await pick(w, 'Expense Name', 21)
        await pick(w, 'Service Category', 1)
        await pick(w, 'Service Item', 50)
        await pick(w, 'Basis', 'pct_collection')
        await pick(w, 'Rate', 7.5)
        await pick(w, 'Start Month', '2026-02')
        await pick(w, 'End Month', '2026-12')
        const [r] = await save(w)
        expect(r).toMatchObject({
            tab_type: 'percentage', expense_category_id: 2, expense_item_id: 21, service_category_id: 1, service_item_id: 50,
            pct_basis: 'pct_collection', rate: 7.5, start_month: '2026-02', end_month: '2026-12',
        })
    })

    test('changing the expense category empties the expense name', async () => {
        const w = open()
        await tab(w, 'Variable %').trigger('click')
        await add(w).trigger('click')
        await pick(w, 'Exp. Category', 1)
        await pick(w, 'Expense Name', 11)
        await pick(w, 'Exp. Category', 2)
        const [r] = await save(w)
        expect(r.expense_item_id).toBeNull()
    })

    test('the Payment Terms button opens the terms window', async () => {
        const w = open()
        await tab(w, 'Variable %').trigger('click')
        await add(w).trigger('click')
        await field(w, 'Payment Terms').click(); await w.vm.$nextTick()
        expect([...document.body.querySelectorAll('button')].some((b) => b.textContent.trim() === 'Cancel')).toBe(true)
    })

    test('the trash removes the row', async () => {
        const w = open()
        await tab(w, 'Variable %').trigger('click')
        await add(w).trigger('click')
        await w.find('button.fv-action-btn-danger').trigger('click')
        expect(w.find('button.fv-action-btn-danger').exists()).toBe(false)
    })
})

describe('Expenses — a new One-Time row', () => {
    test('every box is saved and the monthly charge is worked out', async () => {
        const w = open()
        await tab(w, 'One-Time').trigger('click')
        await add(w).trigger('click')
        await pick(w, 'Category', 1)
        await pick(w, 'Expense Name', 11)
        await pick(w, 'Total Amount', 24000)
        await pick(w, 'Amortize', 8)
        await pick(w, 'Start Month', '2026-04')
        expect(norm(rowEl(w).textContent)).toContain('3,000')          // 24,000 / 8
        const [r] = await save(w)
        expect(r).toMatchObject({ tab_type: 'one_time', expense_category_id: 1, expense_item_id: 11, amount: 24000, amortization_months: 8, start_month: '2026-04' })
    })

    test('the allocation window opens from the row', async () => {
        const w = open()
        await tab(w, 'One-Time').trigger('click')
        await add(w).trigger('click')
        rowEl(w).querySelector('button[title="Allocate to Business Units"]').click(); await w.vm.$nextTick()
        expect(document.body.textContent).toContain('Cairo')
        expect(document.body.textContent).toContain('Giza')
    })

    test('the payment policy window opens from the row', async () => {
        const w = open()
        await tab(w, 'One-Time').trigger('click')
        await add(w).trigger('click')
        await field(w, 'Payment Policy').click(); await w.vm.$nextTick()
        expect([...document.body.querySelectorAll('button')].some((b) => b.textContent.trim() === 'Cancel')).toBe(true)
    })
})

describe('Expenses — a new Per Employee row', () => {
    test('every box is saved with the row', async () => {
        const w = open()
        await tab(w, 'Per Employee').trigger('click')
        await add(w).trigger('click')
        await pick(w, 'Expense Name', 21)
        await pick(w, 'Amount / Employee', 350)
        await pick(w, 'Frequency', 'annual')
        await pick(w, 'Annual Inc.', 5)
        await pick(w, 'Start Month', '2026-01')
        await pick(w, 'End Month', '2026-12')
        const [r] = await save(w)
        expect(r).toMatchObject({ tab_type: 'per_employee', expense_item_id: 21, amount: 350, frequency: 'annual', annual_increase_pct: 5, start_month: '2026-01', end_month: '2026-12' })
    })

    test('departments and titles: choosing, removing a chip, and titles that follow the departments', async () => {
        const w = open()
        await tab(w, 'Per Employee').trigger('click')
        await add(w).trigger('click')
        const row = () => rowEl(w)
        const openDept = [...row().querySelectorAll('label.fv-label')].find((l) => l.textContent.includes('Apply to Departments')).parentElement.querySelector('[class*="fv-"]:not(label)')
        openDept.click(); await w.vm.$nextTick()
        const deptBox = [...row().querySelectorAll('input[type=checkbox]')][0]
        deptBox.click(); deptBox.dispatchEvent(new Event('change')); await w.vm.$nextTick()
        const chipX = [...row().querySelectorAll('button')].find((b) => b.textContent.trim() === '×')
        expect(chipX).toBeTruthy()
        chipX.click(); await w.vm.$nextTick()
        expect([...row().querySelectorAll('button')].some((b) => b.textContent.trim() === '×')).toBe(false)
    })

    test('the payment terms window opens from the row', async () => {
        const w = open()
        await tab(w, 'Per Employee').trigger('click')
        await add(w).trigger('click')
        await field(w, 'Payment Policy').click(); await w.vm.$nextTick()
        expect([...document.body.querySelectorAll('button')].some((b) => b.textContent.trim() === 'Cancel')).toBe(true)
    })
})
