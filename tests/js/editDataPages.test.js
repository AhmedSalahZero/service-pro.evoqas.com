// ══════════════════════════════════════════════════════════════════
//  editDataPages.test.js
//
//  The Edit Data grids of Contracts, Sales and Expenses, by really typing:
//   - one row per record, dates trimmed to YYYY-MM-DD, empty-period message
//   - typing in a cell marks the row changed: counter + a Save button for
//     that row only
//   - typing the original value back, or pressing Escape, undoes the change
//   - Save sends only the changed fields of that row to the right address,
//     then shows the saved message and shows the server's version of the row
//   - a failed save shows the server's message (or a default) and keeps the edit
//   - Apply sends the dates; paging sends the dates and the page number
//   - Prev / Next only appear when the server says there is a page there
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), patch: vi.fn() } }))

import axios from 'axios'
import ContractsPage from '../../resources/js/Pages/Contracts/EditData.vue'
import SalesPage from '../../resources/js/Pages/Sales/EditData.vue'
import ExpensePage from '../../resources/js/Pages/ExpenseAnalysis/EditData.vue'
import { openPage, sent } from './_pageHelpers.js'

// text column = the one we edit; num column = numeric; date column = date
const CASES = [
    {
        name: 'Contracts', Page: ContractsPage, url: '/companies/7/contracts/edit-data', empty: 'No contract data found',
        extra: { activeFields: { contract_name: 'Name', value: 'Value', contract_start_date: 'Start' }, numericFields: ['value'], dateFields: ['contract_start_date'] },
        row: (id, t, n, d) => ({ id, contract_name: t, value: n, contract_start_date: d }), text: 'contract_name', num: 'value', textCol: 0, numCol: 1, dateCol: 2,
    },
    {
        name: 'Sales', Page: SalesPage, url: '/companies/7/sales/edit-data', empty: 'No sales data found',
        extra: { activeFields: { customer_name: 'Customer', net_sales_value: 'Net', date: 'Date' }, numericFields: ['net_sales_value'], dateFields: ['date'] },
        row: (id, t, n, d) => ({ id, customer_name: t, net_sales_value: n, date: d }), text: 'customer_name', num: 'net_sales_value', textCol: 0, numCol: 1, dateCol: 2,
    },
    {
        name: 'Expenses', Page: ExpensePage, url: '/companies/7/expenses/edit-data', empty: 'No expense data found',
        extra: { fields: {}, numericFields: ['expense_amount'] },
        row: (id, t, n, d) => ({ id, date: d, expense_category: t, expense_sub_category: 'sub', expense_name: 'name', expense_amount: n }),
        text: 'expense_category', num: 'expense_amount', textCol: 1, numCol: 4, dateCol: 0,
    },
]

const paginator = (data, over = {}) => ({ data, from: 1, to: data.length, total: data.length, last_page: 1, current_page: 1, prev_page_url: null, next_page_url: null, ...over })

let wrappers = []
function open(C, { data, pager = {}, total } = {}) {
    const rows = data ?? [C.row(1, 'Alpha', 100, '2026-01-05T00:00:00.000000Z'), C.row(2, 'Beta', 200, '2026-02-10')]
    const w = openPage(C.Page, {
        company: { id: 7, name: 'Acme' }, rows: paginator(rows, pager), dateFrom: '2026-01-01', dateTo: '2026-03-31',
        totalCount: total ?? rows.length, ...C.extra,
    })
    wrappers.push(w)
    return w
}
const rowsOf = (w) => w.findAll('tbody tr')
const cell = (w, r, c) => rowsOf(w)[r].findAll('input')[c]
const saveBtn = (w, r) => rowsOf(w)[r].findAll('button').find((b) => b.text() === 'Save' || b.text() === '...')
const type = async (w, r, c, v) => { const i = cell(w, r, c); await i.trigger('focus'); await i.setValue(v) }

beforeEach(() => { vi.clearAllMocks(); sent.length = 0; vi.useRealTimers(); vi.spyOn(console, 'error').mockImplementation(() => {}) })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; vi.restoreAllMocks() })

for (const C of CASES) {
    describe(`${C.name} — Edit Data`, () => {
        test('one row per record, values in the cells, dates trimmed to YYYY-MM-DD', () => {
            const w = open(C)
            expect(rowsOf(w)).toHaveLength(2)
            expect(cell(w, 0, C.textCol).element.value).toBe('Alpha')
            expect(Number(cell(w, 0, C.numCol).element.value)).toBe(100)
            expect(cell(w, 0, C.dateCol).element.value).toBe('2026-01-05')
            expect(cell(w, 0, C.numCol).attributes('type')).toBe('number')
            expect(cell(w, 0, C.dateCol).attributes('type')).toBe('date')
        })

        test('empty period shows the message', () => {
            expect(open(C, { data: [] }).text()).toContain(C.empty)
        })

        test('count of records in the period is shown', () => {
            expect(open(C, { total: 1234 }).text()).toContain('1,234')
        })

        test('typing marks only that row as changed, with its own Save button', async () => {
            const w = open(C)
            expect(saveBtn(w, 0)).toBeUndefined()
            await type(w, 0, C.textCol, 'Alpha 2')
            expect(w.text()).toContain('1 unsaved change')
            expect(w.text()).not.toContain('1 unsaved changes')
            expect(saveBtn(w, 0)).toBeTruthy()
            expect(saveBtn(w, 1)).toBeUndefined()
            await type(w, 1, C.numCol, '5')
            expect(w.text()).toContain('2 unsaved changes')
        })

        test('typing the original value back removes the change', async () => {
            const w = open(C)
            await type(w, 0, C.textCol, 'Changed')
            await cell(w, 0, C.textCol).setValue('Alpha')
            await cell(w, 0, C.textCol).trigger('blur')
            expect(w.text()).not.toContain('unsaved')
            expect(saveBtn(w, 0)).toBeUndefined()
        })

        test('Escape throws the change away', async () => {
            const w = open(C)
            await type(w, 0, C.textCol, 'Changed')
            await cell(w, 0, C.textCol).trigger('keydown.escape')
            expect(cell(w, 0, C.textCol).element.value).toBe('Alpha')
            expect(w.text()).not.toContain('unsaved')
        })

        test('Save sends only the changed fields to that row, shows the saved message and the server row', async () => {
            axios.patch.mockResolvedValueOnce({ data: { row: C.row(1, 'Alpha (server)', 100, '2026-01-05') } })
            const w = open(C)
            await type(w, 0, C.textCol, 'Alpha 2')
            await saveBtn(w, 0).trigger('click'); await flushPromises()
            expect(axios.patch).toHaveBeenCalledTimes(1)
            expect(axios.patch.mock.calls[0][0]).toBe(`${C.url}/1`)
            expect(axios.patch.mock.calls[0][1]).toEqual({ [C.text]: 'Alpha 2' })
            expect(w.text()).toContain('saved successfully')
            expect(w.text()).not.toContain('unsaved')
            expect(cell(w, 0, C.textCol).element.value).toBe('Alpha (server)')
            expect(saveBtn(w, 0)).toBeUndefined()
        })

        test('two edited cells in one row go in one request', async () => {
            axios.patch.mockResolvedValueOnce({ data: {} })
            const w = open(C)
            await type(w, 1, C.textCol, 'Beta 2')
            await type(w, 1, C.numCol, '250')
            await saveBtn(w, 1).trigger('click'); await flushPromises()
            expect(axios.patch.mock.calls[0][0]).toBe(`${C.url}/2`)
            expect(axios.patch.mock.calls[0][1]).toEqual({ [C.text]: 'Beta 2', [C.num]: '250' })
        })

        test('a failed save shows the server message and keeps the edit', async () => {
            axios.patch.mockRejectedValueOnce({ response: { data: { message: 'Value must be a number.' } } })
            const w = open(C)
            await type(w, 0, C.numCol, '5')
            await saveBtn(w, 0).trigger('click'); await flushPromises()
            expect(w.text()).toContain('Value must be a number.')
            expect(w.text()).toContain('1 unsaved change')
            expect(saveBtn(w, 0)).toBeTruthy()
        })

        test('a failed save with no message shows a default one', async () => {
            axios.patch.mockRejectedValueOnce(new Error('network'))
            const w = open(C)
            await type(w, 0, C.textCol, 'x')
            await saveBtn(w, 0).trigger('click'); await flushPromises()
            expect(w.text()).toMatch(/Failed to save/)
        })

        test('Apply sends both dates', async () => {
            const w = open(C)
            const [from, to] = w.findAll('input[type=date]').filter((i) => !i.element.closest('tbody'))
            await from.setValue('2026-02-01'); await to.setValue('2026-02-28')
            await w.findAll('button').find((b) => /Apply|Filter/.test(b.text())).trigger('click')
            expect(sent.at(-1).url).toBe(C.url)
            expect(sent.at(-1).data).toEqual({ date_from: '2026-02-01', date_to: '2026-02-28' })
        })

        test('no pagination for a single page', () => {
            expect(open(C).text()).not.toContain('Showing')
        })

        test('paging: numbers, Prev and Next send the dates and the page', async () => {
            const w = open(C, { pager: { last_page: 5, current_page: 3, from: 41, to: 60, total: 100, prev_page_url: '/p2', next_page_url: '/p4' } })
            expect(w.text()).toContain('Showing 41–60')
            expect(w.text()).toContain('of 100 rows')
            const b = (t) => w.findAll('button').find((x) => x.text() === t)
            await b('Next →').trigger('click')
            expect(sent.at(-1).data).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31', page: 4 })
            await b('← Prev').trigger('click')
            expect(sent.at(-1).data.page).toBe(2)
            await b('5').trigger('click')
            expect(sent.at(-1).data.page).toBe(5)
        })

        test('Prev is hidden on the first page and Next on the last', () => {
            const first = open(C, { pager: { last_page: 3, current_page: 1, next_page_url: '/p2' } })
            expect(first.findAll('button').some((x) => x.text() === '← Prev')).toBe(false)
            expect(first.findAll('button').some((x) => x.text() === 'Next →')).toBe(true)
            const last = open(C, { pager: { last_page: 3, current_page: 3, prev_page_url: '/p2' } })
            expect(last.findAll('button').some((x) => x.text() === 'Next →')).toBe(false)
        })

        test('long page lists are shortened with …', () => {
            const w = open(C, { pager: { last_page: 20, current_page: 10, prev_page_url: '/x', next_page_url: '/x' } })
            expect(w.text()).toContain('…')
            expect(w.findAll('button').some((x) => x.text() === '20')).toBe(true)
        })
    })
}
