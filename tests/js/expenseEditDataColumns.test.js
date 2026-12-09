// ══════════════════════════════════════════════════════════════════
//  expenseEditDataColumns.test.js
//
//  Expenses > Edit Data has FIVE editable columns: Date, Category,
//  Sub-category, Name and Amount. editDataPages.test.js only edits
//  Category and Amount, so the other three columns were never typed in.
//  Here every column gets the same treatment:
//   - typing marks the row changed, Escape undoes it, typing the original
//     back undoes it, Enter leaves the cell
//   - Save sends exactly that one field, to that row
//   - all five edited at once go in one request
//   - rows keep their own edits (editing row 1 does not touch row 2)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), patch: vi.fn() } }))

import axios from 'axios'
import Page from '../../resources/js/Pages/ExpenseAnalysis/EditData.vue'
import { openPage } from './_pageHelpers.js'

const COLUMNS = [
    { key: 'date', col: 0, original: '2026-01-05', changed: '2026-02-20', type: 'date' },
    { key: 'expense_category', col: 1, original: 'Rent', changed: 'Utilities', type: 'text' },
    { key: 'expense_sub_category', col: 2, original: 'Office', changed: 'Warehouse', type: 'text' },
    { key: 'expense_name', col: 3, original: 'March rent', changed: 'April rent', type: 'text' },
    { key: 'expense_amount', col: 4, original: 1500, changed: '1750.5', type: 'number' },
]
const row = (id, over = {}) => ({
    id, date: '2026-01-05', expense_category: 'Rent', expense_sub_category: 'Office', expense_name: 'March rent', expense_amount: 1500, ...over,
})

let wrappers = []
function open(rows = [row(1), row(2, { expense_category: 'Salaries', expense_name: 'Payroll', expense_amount: 9000 })]) {
    const w = openPage(Page, {
        company: { id: 7, name: 'Acme' },
        rows: { data: rows, from: 1, to: rows.length, total: rows.length, last_page: 1, current_page: 1, prev_page_url: null, next_page_url: null },
        dateFrom: '2026-01-01', dateTo: '2026-03-31', totalCount: rows.length, fields: {}, numericFields: ['expense_amount'],
    })
    wrappers.push(w)
    return w
}
const rowsOf = (w) => w.findAll('tbody tr')
const cell = (w, r, c) => rowsOf(w)[r].findAll('input')[c]
const saveBtn = (w, r) => rowsOf(w)[r].findAll('button').find((b) => b.text() === 'Save')
const type = async (w, r, c, v) => { const i = cell(w, r, c); await i.trigger('focus'); await i.setValue(v) }

beforeEach(() => { vi.clearAllMocks(); vi.spyOn(console, 'error').mockImplementation(() => {}) })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; vi.restoreAllMocks() })

describe.each(COLUMNS)('Expenses Edit Data — $key column', ({ key, col, original, changed, type: kind }) => {
    test('shows the saved value in a box of the right kind', () => {
        const w = open()
        expect(cell(w, 0, col).attributes('type')).toBe(kind)
        expect(String(cell(w, 0, col).element.value)).toBe(String(original))
    })

    test('typing marks the row changed and gives it a Save button', async () => {
        const w = open()
        await type(w, 0, col, changed)
        expect(w.text()).toContain('1 unsaved change')
        expect(saveBtn(w, 0)).toBeTruthy()
        expect(saveBtn(w, 1)).toBeUndefined()
    })

    test('Escape throws the change away', async () => {
        const w = open()
        await type(w, 0, col, changed)
        await cell(w, 0, col).trigger('keydown.escape')
        expect(String(cell(w, 0, col).element.value)).toBe(String(original))
        expect(w.text()).not.toContain('unsaved')
    })

    test('typing the original value back removes the change', async () => {
        const w = open()
        await type(w, 0, col, changed)
        await cell(w, 0, col).setValue(String(original))
        await cell(w, 0, col).trigger('blur')
        expect(w.text()).not.toContain('unsaved')
        expect(saveBtn(w, 0)).toBeUndefined()
    })

    test('Enter leaves the cell but keeps what was typed', async () => {
        const w = open()
        const input = cell(w, 0, col)
        const blur = vi.spyOn(input.element, 'blur')
        await type(w, 0, col, changed)
        await input.trigger('keydown.enter')
        expect(blur).toHaveBeenCalled()
        expect(w.text()).toContain('1 unsaved change')
    })

    test('Save sends only this field, to this row', async () => {
        axios.patch.mockResolvedValueOnce({ data: {} })
        const w = open()
        await type(w, 1, col, changed)
        await saveBtn(w, 1).trigger('click'); await flushPromises()
        expect(axios.patch).toHaveBeenCalledTimes(1)
        expect(axios.patch.mock.calls[0][0]).toBe('/companies/7/expenses/edit-data/2')
        expect(axios.patch.mock.calls[0][1]).toEqual({ [key]: changed })
    })
})

describe('Expenses Edit Data — several cells', () => {
    test('all five columns edited together go in one request', async () => {
        axios.patch.mockResolvedValueOnce({ data: {} })
        const w = open()
        for (const c of COLUMNS) await type(w, 0, c.col, c.changed)
        expect(w.text()).toContain('1 unsaved change')            // one row, however many cells
        await saveBtn(w, 0).trigger('click'); await flushPromises()
        expect(axios.patch).toHaveBeenCalledTimes(1)
        expect(axios.patch.mock.calls[0][1]).toEqual(Object.fromEntries(COLUMNS.map((c) => [c.key, c.changed])))
        expect(w.text()).toContain('saved successfully')
    })

    test('editing one row leaves the other row untouched', async () => {
        const w = open()
        await type(w, 0, 3, 'Changed name')
        expect(cell(w, 1, 3).element.value).toBe('Payroll')
        expect(w.text()).toContain('1 unsaved change')
        await type(w, 1, 4, '1')
        expect(w.text()).toContain('2 unsaved changes')
        await cell(w, 0, 3).trigger('keydown.escape')
        expect(w.text()).toContain('1 unsaved change')
        expect(cell(w, 1, 4).element.value).toBe('1')
    })

    test('a failed save keeps every typed value and shows the server message', async () => {
        axios.patch.mockRejectedValueOnce({ response: { data: { message: 'Amount must be a number.' } } })
        const w = open()
        await type(w, 0, 0, '2026-03-01')
        await type(w, 0, 2, 'Branch')
        await saveBtn(w, 0).trigger('click'); await flushPromises()
        expect(w.text()).toContain('Amount must be a number.')
        expect(cell(w, 0, 0).element.value).toBe('2026-03-01')
        expect(cell(w, 0, 2).element.value).toBe('Branch')
        expect(saveBtn(w, 0)).toBeTruthy()
    })
})
