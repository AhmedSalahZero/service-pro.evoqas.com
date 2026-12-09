// ══════════════════════════════════════════════════════════════════
//  noteEditorToolbar.test.js
//
//  The "write your analysis note" box that sits at the bottom of four
//  dashboards: Contracts, Sales, Expenses and Profitability.
//  Its formatting buttons (Bold, Italic, Underline, Headings, Lists,
//  Quote, Alignment, Table, Undo, Redo, Highlight colours) were never
//  clicked by any test. Here every button is clicked and we check the
//  right formatting command is sent to the browser's editor.
//
//  jsdom (the pretend browser) has no `document.execCommand`, so it is
//  replaced by a recorder. For "insertHTML" the recorder really puts the
//  HTML into the box, so the table buttons can be checked on a real table.
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() } }))

import axios from 'axios'
import ContractsPage from '../../resources/js/Pages/Contracts/Dashboard.vue'
import SalesPage from '../../resources/js/Pages/Sales/Dashboard.vue'
import ExpensesPage from '../../resources/js/Pages/ExpenseAnalysis/Dashboard.vue'
import ProfitabilityPage from '../../resources/js/Pages/Profitability/Dashboard.vue'
import { openPage } from './_pageHelpers.js'

// ── pretend server (just enough for each page to draw itself) ─────

const contractsData = () => ({
    kpis: {
        current_month: 5_000, current_month_label: 'Mar 2026', current_month_gr: 12,
        last_3_months: 14_000, last_3_label: 'Jan–Mar 2026', last_3_months_gr: -8,
        ytd: 14_000, ytd_label: '2026', avg_monthly: 4_667, avg_loan_size: 700, total_loans: 20,
        avg_transaction: 650, total_invoices: 21, active_customers: 9, total_customers: 30,
        best_month_label: 'Mar 2026', best_month_value: 5_000, worst_month_label: 'Jan 2026',
    },
    monthly_trend: [{ period: 'Jan 2026', value: 4_000 }],
    breakdowns: [], top_achievers: [], customer_nature: { categories: {} }, insights: [],
})
const expensesData = () => ({
    kpis: { total_expense: 1_000, total_revenue: 2_000, expense_to_rev: 50, category_count: 1, item_count: 1, avg_monthly: 100 },
    category_breakdown: [{ category: 'Rent', total: 1_000, pct: 100 }],
    monthly_trend: [{ period: 'Jan 2026', value: 100 }], top_items: [], stats_per_category: [],
})
const kpi = (amount, margin) => ({ amount, margin })
const profitabilityData = () => ({
    kpis: { revenue: kpi(1000, 100), gross_profit: kpi(400, 40), ebitda: kpi(150, 15), ebit: kpi(50, 5), ebt: kpi(20, 2), net_profit: kpi(10, 1), unmapped: 0 },
    waterfall: [{ label: 'Revenue', type: 'revenue', value: 1000, margin: 100 }],
    trend: { periods: [], metrics: {} }, manual_list: [],
})

function serve() {
    axios.get.mockImplementation(async (url) => {
        if (url.includes('takeaway')) return { data: { stats: [], ranking: [] } }
        if (url.includes('get-notes')) return { data: { notes: [] } }
        if (url.endsWith('dashboard-data')) return { data: expensesData() }
        if (url.endsWith('/profitability/data')) return { data: profitabilityData() }
        if (url.endsWith('/insights')) return { data: { insights: [] } }
        if (url.endsWith('/notes')) return { data: { notes: [] } }
        if (url.includes('.data')) return { data: contractsData() }
    })
    axios.post.mockResolvedValue({ data: {} }); axios.put.mockResolvedValue({ data: {} }); axios.delete.mockResolvedValue({ data: {} })
}

// ── pretend editor commands ──────────────────────────────────────

let exec          // every document.execCommand(...) call, as [command, showUi, value]
let state         // what the pretend browser says is currently bold / italic / heading ...

function installEditorStubs() {
    exec = []
    state = { bold: false, italic: false, underline: false, block: '' }
    document.execCommand = vi.fn((cmd, ui, value) => {
        exec.push([cmd, ui, value])
        if (cmd === 'insertHTML') document.querySelector('[contenteditable=true]').insertAdjacentHTML('beforeend', value)
        return true
    })
    document.queryCommandState = vi.fn((name) => !!state[name])
    document.queryCommandValue = vi.fn(() => state.block)
}

const PAGES = [
    {
        name: 'Contracts', Page: ContractsPage, apply: false, total: 19, row: 14, col: 15, del: 16, undo: 17, redo: 18,
        props: { company: { id: 7, name: 'Acme' }, defaultDateFrom: '2026-01-01', defaultDateTo: '2026-03-31', dimensionFields: {} },
    },
    {
        name: 'Sales', Page: SalesPage, apply: false, total: 24, col: 14, row: 15, del: 16, hl: [17, 18, 19, 20], noHl: 21, undo: 22, redo: 23,
        props: { company: { id: 7, name: 'Acme' }, defaultDateFrom: '2026-01-01', defaultDateTo: '2026-03-31', dimensionFields: {} },
    },
    {
        name: 'Expenses', Page: ExpensesPage, apply: false,
        props: { company: { id: 7, name: 'Acme' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31' },
    },
    {
        name: 'Profitability', Page: ProfitabilityPage, apply: true,
        props: { company: { id: 7, name: 'Acme' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31', hasMappings: true },
    },
]

let wrapper
async function open(c) {
    wrapper = openPage(c.Page, c.props)
    await flushPromises()
    if (c.apply) {
        const go = wrapper.findAll('button').find((b) => b.text().trim() === 'Apply')
        await go.trigger('click')
        await flushPromises()
    }
    await new Promise((r) => setTimeout(r, 160))
    await flushPromises()
    const editor = document.querySelector('[contenteditable=true]')
    expect(editor, 'the note box must be on the page').not.toBeNull()
    // a real browser keeps the cursor where it is when the box is focused again;
    // jsdom moves it to the start, so focusing is switched off to behave like a browser
    editor.focus = () => {}
    return { editor, bar: [...editor.previousElementSibling.querySelectorAll('button')] }
}
const press = async (button) => { button.click(); await flushPromises() }

beforeEach(() => {
    vi.clearAllMocks()
    window.Chart = class { destroy() {} update() {} }
    const fake = () => new Proxy(function () {}, { get: (_t, k) => (k === 'measureText' ? () => ({ width: 10 }) : fake()), apply: () => fake() })
    HTMLCanvasElement.prototype.getContext = () => fake()
    Element.prototype.scrollIntoView = () => {}
    vi.spyOn(console, 'error').mockImplementation(() => {})
    installEditorStubs()
    serve()
})
afterEach(() => { wrapper?.unmount(); wrapper = null; document.body.innerHTML = ''; vi.restoreAllMocks() })

// ══════════════════════════════════════════════════════════════════
//  Contracts and Sales: the full toolbar (19 buttons)
// ══════════════════════════════════════════════════════════════════

for (const c of PAGES.slice(0, 2)) {
    describe(`${c.name} dashboard — note toolbar`, () => {
        // the first 13 buttons, in the order they appear
        const ORDER = [
            ['bold'], ['italic'], ['underline'], ['strikeThrough'],
            ['formatBlock', false, 'h1'], ['formatBlock', false, 'h2'], ['formatBlock', false, 'h3'],
            ['insertUnorderedList'], ['insertOrderedList'], ['formatBlock', false, 'blockquote'],
            ['justifyLeft'], ['justifyCenter'], ['justifyRight'],
        ]

        test('every simple button sends its own command', async () => {
            const { bar } = await open(c)
            expect(bar).toHaveLength(c.total)
            for (let i = 0; i < ORDER.length; i++) {
                exec.length = 0
                await press(bar[i])
                const [cmd, ui, value] = ORDER[i]
                expect(exec[0][0], `button ${i + 1}`).toBe(cmd)
                if (ui !== undefined) { expect(exec[0][1]).toBe(false); expect(exec[0][2]).toBe(value) }
            }
        })

        if (c.hl) {
            test('Sales also has four highlight colours and a clear-highlight button', async () => {
                const { bar } = await open(c)
                const want = ['#fef08a', '#bbf7d0', '#fecaca', '#bfdbfe']
                for (const [n, i] of c.hl.entries()) {
                    exec.length = 0
                    await press(bar[i])
                    expect(exec[0]).toEqual(['hiliteColor', false, want[n]])
                }
                exec.length = 0
                await press(bar[c.noHl])
                expect(exec[0]).toEqual(['hiliteColor', false, 'transparent'])
            })
        }

        test('Undo and Redo send undo / redo', async () => {
            const { bar } = await open(c)
            exec.length = 0
            await press(bar[c.undo]); await press(bar[c.redo])
            expect(exec.map((e) => e[0])).toEqual(['undo', 'redo'])
        })

        test('a heading button switches back to a normal paragraph when that heading is already on', async () => {
            const { bar } = await open(c)
            state.block = 'h1'
            exec.length = 0
            await press(bar[4])
            expect(exec[0]).toEqual(['formatBlock', false, 'p'])
        })

        test('Bold, Italic and Underline light up when the text under the cursor has that format', async () => {
            const { bar, editor } = await open(c)
            const lit = (b) => (b.getAttribute('style') || '').includes('fv-blue')
            expect([bar[0], bar[1], bar[2]].map(lit)).toEqual([false, false, false])
            state.bold = true; state.italic = true
            await press(bar[0])                    // pressing a button refreshes the lit-up state
            expect([bar[0], bar[1], bar[2]].map(lit)).toEqual([true, true, false])
            state.bold = false; state.underline = true
            editor.dispatchEvent(new Event('input'))   // typing refreshes it too
            await flushPromises()
            expect([bar[0], bar[1], bar[2]].map(lit)).toEqual([false, true, true])
            state.block = 'h2'
            editor.dispatchEvent(new KeyboardEvent('keydown', { key: 'a' }))
            await flushPromises()
            expect(lit(bar[5])).toBe(true)
            expect(lit(bar[4])).toBe(false)
        })

        test('Tab inserts four spaces instead of leaving the box', async () => {
            const { editor } = await open(c)
            const tab = new KeyboardEvent('keydown', { key: 'Tab', cancelable: true })
            editor.dispatchEvent(tab)
            expect(tab.defaultPrevented).toBe(true)
            expect(exec.at(-1)).toEqual(['insertHTML', false, '&nbsp;&nbsp;&nbsp;&nbsp;'])

            exec.length = 0
            const other = new KeyboardEvent('keydown', { key: 'x', cancelable: true })
            editor.dispatchEvent(other)
            expect(other.defaultPrevented).toBe(false)
            expect(exec).toEqual([])
        })

        test('Table inserts a 3 x 3 table with a header row', async () => {
            const { bar, editor } = await open(c)
            await press(bar[13])
            const table = editor.querySelector('table')
            expect(table).not.toBeNull()
            expect(table.querySelectorAll('tr')).toHaveLength(3)
            expect(table.querySelectorAll('th')).toHaveLength(3)
            expect(table.querySelectorAll('td')).toHaveLength(6)
            expect(exec.at(-1)[0]).toBe('insertHTML')
        })

        function putCursorIn(cell) {
            const range = document.createRange()
            range.selectNodeContents(cell)
            const sel = window.getSelection()
            sel.removeAllRanges(); sel.addRange(range)
        }

        test('+Row adds a row under the cursor, +Col adds a column, Del removes the table', async () => {
            const { bar, editor } = await open(c)
            await press(bar[13])
            const table = () => editor.querySelector('table')

            putCursorIn(table().rows[1].cells[1])
            await press(bar[c.row])                                     // add row
            expect(table().rows).toHaveLength(4)
            expect(table().rows[2].cells).toHaveLength(3)
            expect(table().rows[2].cells[0].tagName).toBe('TD')

            putCursorIn(table().rows[1].cells[1])
            await press(bar[c.col])                                     // add column
            for (const row of table().rows) expect(row.cells).toHaveLength(4)
            expect(table().rows[0].cells[1].tagName).toBe('TH')         // header stays a header
            expect(table().rows[1].cells[1].tagName).toBe('TD')

            putCursorIn(table().rows[0].cells[0])
            await press(bar[c.del])                                     // delete table
            expect(editor.querySelector('table')).toBeNull()
        })

        test('table buttons do nothing when the cursor is not in a table', async () => {
            const { bar, editor } = await open(c)
            await press(bar[13])
            window.getSelection().removeAllRanges()
            for (const i of [c.row, c.col, c.del]) await press(bar[i])
            expect(editor.querySelectorAll('tr')).toHaveLength(3)

            const outside = document.createElement('p')
            outside.textContent = 'plain'
            editor.appendChild(outside)
            const range = document.createRange(); range.selectNodeContents(outside)
            window.getSelection().removeAllRanges(); window.getSelection().addRange(range)
            for (const i of [c.row, c.col, c.del]) await press(bar[i])
            expect(editor.querySelectorAll('tr')).toHaveLength(3)
            expect(editor.querySelector('table')).not.toBeNull()
        })

        test('a quote only counts as "on" when the cursor is inside a quote', async () => {
            const { bar, editor } = await open(c)
            const quote = document.createElement('blockquote')
            quote.textContent = 'said'
            editor.appendChild(quote)
            const range = document.createRange(); range.selectNodeContents(quote)
            window.getSelection().removeAllRanges(); window.getSelection().addRange(range)
            exec.length = 0
            await press(bar[9])
            expect(exec[0]).toEqual(['formatBlock', false, 'p'])
        })
    })
}

// ══════════════════════════════════════════════════════════════════
//  Expenses and Profitability: the shorter toolbar
// ══════════════════════════════════════════════════════════════════

const SHORT = [
    { c: PAGES[2], highlights: ['#fef08a', '#bbf7d0', '#fecaca', '#bfdbfe'] },
    { c: PAGES[3], highlights: ['#fef08a', '#bbf7d0', '#fecaca'] },
]
for (const { c, highlights } of SHORT) {
    describe(`${c.name} dashboard — note toolbar`, () => {
        test('every button sends its own command', async () => {
            const { bar } = await open(c)
            const expected = [
                ['bold', false, null], ['italic', false, null], ['underline', false, null],
                ['formatBlock', false, 'h1'], ['formatBlock', false, 'h2'],
                ['insertUnorderedList', false, null], ['insertOrderedList', false, null],
                ...highlights.map((h) => ['hiliteColor', false, h]),
                ['hiliteColor', false, 'transparent'],
                ['undo', false, null], ['redo', false, null],
            ]
            expect(bar).toHaveLength(expected.length)
            for (let i = 0; i < expected.length; i++) {
                exec.length = 0
                await press(bar[i])
                expect(exec, `button ${i + 1}`).toEqual([expected[i]])
            }
        })

        test('buttons do nothing harmful while no note is being typed (typing and saving still work)', async () => {
            const { editor } = await open(c)
            editor.innerHTML = '<b>My note</b>'
            editor.dispatchEvent(new Event('input'))
            await flushPromises()
            const save = [...document.querySelectorAll('button')].find((b) => /Save Note/.test(b.textContent))
            expect(save).toBeTruthy()
            await press(save)
            expect(axios.post).toHaveBeenCalledTimes(1)
            expect(axios.post.mock.calls[0][1].note).toBe('<b>My note</b>')
            expect(editor.innerHTML).toBe('')
        })
    })
}
