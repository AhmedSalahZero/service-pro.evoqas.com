// ══════════════════════════════════════════════════════════════════
//  uploadPages.test.js
//
//  The Upload screens of Contracts, Sales and Expenses, by really clicking:
//   - choosing a file (and dropping one) shows its name and size; the × clears it
//   - Contracts / Sales refuse a dropped file that is not Excel
//   - nothing is sent without a file
//   - Upload sends the file, both dates and the date format to the right address
//   - the button shows its busy text until the server is done
//   - past uploads are listed; Delete opens a question first,
//     Cancel does nothing, "Yes, Delete Everything" sends DELETE and removes the row
//   - a failed delete keeps the row
//   - server flash / error messages are shown
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'

const posted = []
let formRef = null
vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    const { reactive } = await import('vue')
    return {
        ...h.inertiaMock,
        useForm: (init) => {
            const f = reactive({
                ...init, processing: false,
                post(url, opts) { posted.push({ url, file: f.file, period_from: f.period_from, period_to: f.period_to, date_format: f.date_format, confirm_replace: f.confirm_replace, opts }); f.processing = true; f._finish = opts?.onFinish },
            })
            formRef = f
            return f
        },
    }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }))

import axios from 'axios'
import ContractsPage from '../../resources/js/Pages/Contracts/Upload.vue'
import SalesPage from '../../resources/js/Pages/Sales/Upload.vue'
import ExpensePage from '../../resources/js/Pages/ExpenseAnalysis/Upload.vue'
import { route } from './_pageHelpers.js'

const CASES = [
    { name: 'Contracts', Page: ContractsPage, button: 'Upload Contract Data', busy: 'Uploading...', url: '/company.contracts.upload?company=7', del: '/companies/7/contracts/uploads/', excelOnly: true },
    { name: 'Sales', Page: SalesPage, button: 'Upload & Import', busy: 'Uploading & Processing...', url: '/company.sales.upload/7', del: '/companies/7/sales/uploads/', excelOnly: true },
    { name: 'Expenses', Page: ExpensePage, button: 'Upload File', busy: 'Uploading...', url: '/companies/7/expenses/upload', del: '/companies/7/expenses/uploads/', excelOnly: false },
]

const uploads = () => [
    { id: 1, period_from: '2026-01-01', period_to: '2026-03-31', row_count: 1234, status: 'completed', date_format: 'DD/MM/YYYY', created_at: '2026-04-01' },
    { id: 2, period_from: '2025-01-01', period_to: '2025-12-31', row_count: 99, status: 'failed', date_format: 'DD/MM/YYYY', created_at: '2026-02-01' },
]

let wrappers = []
function open(C, { ups = uploads(), flash = {}, errors = {} } = {}) {
    globalThis.route = route
    const w = mount(C.Page, {
        props: { company: { id: 7, name: 'Acme' }, uploads: ups },
        global: { mocks: { route, $page: { props: { flash, errors } } } },
        attachTo: document.body,
    })
    wrappers.push(w)
    return w
}
const file = (name, size = 2048) => { const f = new File(['x'], name); Object.defineProperty(f, 'size', { value: size }); return f }
async function choose(w, f) {
    const input = w.find('input[type=file]')
    Object.defineProperty(input.element, 'files', { value: [f], configurable: true })
    await input.trigger('change')
}
async function drop(w, f) {
    const zone = w.find('input[type=file]').element.parentElement
    const ev = new Event('drop', { bubbles: true, cancelable: true })
    ev.dataTransfer = { files: [f] }
    zone.dispatchEvent(ev)
    await flushPromises()
}
const btn = (root, txt) => [...root.querySelectorAll('button')].find((b) => b.textContent.trim() === txt)
const submit = async (w) => { await w.find('form').trigger('submit'); await flushPromises() }

beforeEach(() => { vi.clearAllMocks(); posted.length = 0; axios.delete.mockResolvedValue({}); vi.spyOn(console, 'error').mockImplementation(() => {}) })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.restoreAllMocks() })

for (const C of CASES) {
    describe(`${C.name} — Upload`, () => {
        test('choosing a file shows its name and size; × clears it', async () => {
            const w = open(C)
            await choose(w, file('data.xlsx', 2048))
            expect(w.text()).toContain('data.xlsx')
            expect(w.text()).toMatch(/2(\.0)? KB/)
            const clear = w.findAll('button').find((b) => b.attributes('type') === 'button' && b.find('svg').exists() && !b.text())
            await clear.trigger('click')
            expect(w.text()).not.toContain('data.xlsx')
        })

        test('dropping an Excel file selects it', async () => {
            const w = open(C)
            await drop(w, file('dropped.xlsx'))
            expect(w.text()).toContain('dropped.xlsx')
        })

        test(C.excelOnly ? 'dropping a non-Excel file is refused' : 'dropping any file is accepted', async () => {
            const w = open(C)
            await drop(w, file('photo.png'))
            expect(w.text().includes('photo.png')).toBe(!C.excelOnly)
        })

        test('nothing is sent without a file', async () => {
            const w = open(C)
            await w.find('button[type=submit]').trigger('click'); await flushPromises()
            expect(posted).toHaveLength(0)
        })

        test('Upload sends the file, dates and date format to the right address', async () => {
            const w = open(C)
            const f = file('data.xlsx')
            await choose(w, f)
            const [from, to] = w.findAll('input[type=date]')
            await from.setValue('2026-01-01'); await to.setValue('2026-03-31')
            await w.find('select').setValue('YYYY-MM-DD')
            await submit(w)
            expect(posted).toHaveLength(1)
            expect(posted[0]).toMatchObject({ url: C.url, period_from: '2026-01-01', period_to: '2026-03-31', date_format: 'YYYY-MM-DD' })
            expect(posted[0].file).toBe(f)
        })

        test('date format starts on DD/MM/YYYY and offers six choices', () => {
            const w = open(C)
            expect(w.find('select').element.value).toBe('DD/MM/YYYY')
            expect(w.findAll('select option')).toHaveLength(6)
        })

        test('the button shows its busy text until the server finishes', async () => {
            const w = open(C)
            await choose(w, file('data.xlsx'))
            await submit(w)
            expect(w.text()).toContain(C.busy)
            formRef.processing = false; formRef._finish?.()
            await flushPromises()
            expect(w.text()).toContain(C.button)
            expect(w.text()).not.toContain(C.busy)
        })

        test('past uploads are listed with their periods and row counts', () => {
            const w = open(C)
            expect(w.text()).toContain('2026-01-01 → 2026-03-31')
            expect(w.text()).toContain('1,234')
            expect(w.text()).toContain('completed')
            expect(w.text()).toContain('failed')
        })

        test('no uploads → no list', () => {
            expect(open(C, { ups: [] }).text()).not.toContain('2026-01-01 → 2026-03-31')
        })

        test('Delete asks first; Cancel changes nothing', async () => {
            const w = open(C)
            await btn(w.element, 'Delete').click(); await flushPromises()
            expect(document.body.textContent).toContain('Delete Upload?')
            expect(document.body.textContent).toContain('1,234')
            btn(document.body, 'Cancel').click(); await flushPromises()
            expect(document.body.textContent).not.toContain('Delete Upload?')
            expect(axios.delete).not.toHaveBeenCalled()
            expect(w.text()).toContain('1,234')
        })

        test('Yes, Delete Everything sends DELETE for that upload and removes its row', async () => {
            const w = open(C)
            await btn(w.element, 'Delete').click(); await flushPromises()
            btn(document.body, 'Yes, Delete Everything').click(); await flushPromises()
            expect(axios.delete).toHaveBeenCalledWith(`${C.del}1`)
            expect(w.text()).not.toContain('1,234')
            expect(w.text()).toContain('failed')                // the other upload stays
            expect(w.text()).toContain('deleted successfully')
        })

        test('a failed delete keeps the row', async () => {
            axios.delete.mockRejectedValueOnce(new Error('x'))
            const w = open(C)
            await btn(w.element, 'Delete').click(); await flushPromises()
            btn(document.body, 'Yes, Delete Everything').click(); await flushPromises()
            expect(w.text()).toContain('1,234')
            expect(w.text()).not.toContain('deleted successfully')
        })

        test('server flash message is shown', () => {
            expect(open(C, { flash: { success: 'Upload imported: 120 rows.' } }).text()).toContain('Upload imported: 120 rows.')
        })
    })
}

describe('Upload — file error from the server', () => {
    test.each(CASES.slice(0, 2))('$name shows the file error', (C) => {
        expect(open(C, { errors: { file: 'The file must be an Excel file.' } }).text()).toContain('The file must be an Excel file.')
    })
})

// ── Replacing an earlier upload is never silent (Sales and Expenses) ──
const WARN = [{ id: 4, period_from: '2026-02-01', period_to: '2026-02-28', row_count: 1200, created_at: '2026-03-01 09:30' }]

describe.each(CASES)('$name — replace warning', (C) => {
    const warned = () => open(C, { flash: { replace_warning: WARN } })

    test('no warning normally', () => {
        expect(open(C).text()).not.toContain('Importing will replace it')
    })

    test('the warning names the upload that would be deleted', () => {
        const t = warned().text().replace(/\s+/g, ' ')
        expect(t).toContain('Importing will replace it')
        expect(t).toContain('2026-02-01 → 2026-02-28')
        expect(t).toContain(C.name === 'Contracts' ? '1,200 contracts' : '1,200 rows')
    })

    test('"Replace and import" sends the file again, this time confirmed', async () => {
        const w = warned()
        const f = file('data.xlsx')
        await choose(w, f)
        await w.find('form').trigger('submit'); await flushPromises()
        expect(posted[0].confirm_replace).toBe(false)             // the normal first attempt asks nothing
        const b = btn(w.element, 'Replace and import')
        b.click(); await flushPromises()
        expect(posted).toHaveLength(2)
        expect(posted[1].confirm_replace).toBe(true)
        expect(posted[1].file).toBe(f)
    })

    test('Cancel hides the warning and sends nothing', async () => {
        const w = warned()
        btn(w.element, 'Cancel').click(); await flushPromises()
        expect(w.text()).not.toContain('Importing will replace it')
        expect(posted).toHaveLength(0)
    })
})

describe('Contracts — rows skipped', () => {
    test('a finished upload shows its note; a failed one shows its error', () => {
        const w = open(CASES[0], { ups: [
            { id: 1, period_from: '2026-01-01', period_to: '2026-03-31', row_count: 10, status: 'done', date_format: 'DD/MM/YYYY', created_at: 'x', note: '2 row(s) skipped because Customer Name is empty - Excel row(s): 3, 5.' },
            { id: 2, period_from: '2025-01-01', period_to: '2025-12-31', row_count: 0, status: 'failed', date_format: 'DD/MM/YYYY', created_at: 'x', error_message: 'Bad file' },
        ] })
        const t = w.text().replace(/\s+/g, ' ')
        expect(t).toContain('2 row(s) skipped because Customer Name is empty')
        expect(t).toContain('Bad file')
    })
})
