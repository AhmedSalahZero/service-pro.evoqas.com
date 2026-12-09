// ══════════════════════════════════════════════════════════════════
//  permissionsPage.test.js
//
//  The Roles & Permissions screen (Pages/Permissions/Index.vue), checked
//  by really clicking:
//   - one tab per role, one row per feature, boxes show the saved values
//   - View off clears Create / Edit / Delete; ticking any of those turns View on
//   - the "all" / "none" shortcuts on a row and on a column
//   - each role keeps its own unsaved changes when you switch tabs
//   - Save sends exactly the active role's table to the right address
//   - Reset asks first and only then sends the request
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import Page from '../../resources/js/Pages/Permissions/Index.vue'
import { openPage, sent, router } from './_pageHelpers.js'

const FEATURES = [
    ['contracts', 'Contract Analysis'], ['sales', 'Sales Analysis'], ['expenses', 'Expenses Analysis'],
    ['profitability', 'Profitability'], ['plans', 'Financial Annual Plans'], ['projects', 'Projects & Tasks'],
    ['statistica', 'Statistica'], ['customer_credit', 'Customer Appraisal'], ['loan_calculator', 'Loan Calculator'],
    ['settings', 'Company Settings'],
].map(([key, label]) => ({ key, label }))
const ACTIONS = ['view', 'create', 'edit', 'delete']

const matrix = (flags) => Object.fromEntries(FEATURES.map((f) => [f.key, { ...flags }]))
const FULL = { view: true, create: true, edit: true, delete: true }
const VIEW_ONLY = { view: true, create: false, edit: false, delete: false }

const roles = () => [
    { key: 'manager', label: 'Manager', matrix: matrix(FULL), custom: false },
    { key: 'sales_manager', label: 'Sales Manager', matrix: matrix(VIEW_ONLY), custom: true },
    { key: 'analyst', label: 'Analyst', matrix: matrix({ ...FULL, delete: false }), custom: false },
    { key: 'viewer', label: 'Viewer', matrix: matrix(VIEW_ONLY), custom: false },
]

let w
const mountPage = () => {
    w = openPage(Page, { company: { id: 5, name: 'Acme' }, roles: roles(), features: FEATURES, actions: ACTIONS })
    return w
}
const rows = () => w.findAll('tbody tr')
const row = (feature) => rows()[FEATURES.findIndex((f) => f.key === feature)]
const box = (feature, action) => row(feature).findAll('input[type=checkbox]')[ACTIONS.indexOf(action)]
const tab = (label) => w.findAll('button').find((b) => b.text().startsWith(label))
const btn = (text) => w.findAll('button').find((b) => b.text().includes(text))
const shortcut = (scope, which) => scope.findAll('button').find((b) => b.text() === which)
const ticks = (feature) => ACTIONS.map((a) => box(feature, a).element.checked)

beforeEach(() => {
    sent.length = 0
    document.body.innerHTML = ''
    router.put.mockClear(); router.delete.mockClear()
    vi.stubGlobal('confirm', vi.fn(() => true))
})

describe('what the screen shows', () => {
    test('one tab per role and one row per feature', () => {
        mountPage()
        for (const label of ['Manager', 'Sales Manager', 'Analyst', 'Viewer']) expect(tab(label), label).toBeTruthy()
        expect(tab('Company Admin')).toBeUndefined()      // Company Admin is never editable
        expect(rows()).toHaveLength(10)
        expect(row('statistica').text()).toContain('Statistica')
    })

    test('the first role opens first and its boxes show the saved values', () => {
        mountPage()
        expect(ticks('sales')).toEqual([true, true, true, true])
    })

    test('switching tab shows that role\'s values', async () => {
        mountPage()
        await tab('Analyst').trigger('click')
        expect(ticks('sales')).toEqual([true, true, true, false])
        await tab('Viewer').trigger('click')
        expect(ticks('sales')).toEqual([true, false, false, false])
    })

    test('says whether the role uses standard or custom permissions', async () => {
        mountPage()
        expect(w.text()).toContain('Using the standard permissions')
        await tab('Sales Manager').trigger('click')
        expect(w.text()).toContain('Custom permissions saved')
    })
})

describe('the boxes keep each row sensible', () => {
    test('turning View off also clears Create, Edit and Delete', async () => {
        mountPage()
        await box('sales', 'view').setValue(false)
        expect(ticks('sales')).toEqual([false, false, false, false])
    })

    test('ticking Create, Edit or Delete switches View on', async () => {
        mountPage()
        await tab('Viewer').trigger('click')
        for (const action of ['create', 'edit', 'delete']) {
            await box('sales', 'view').setValue(false)        // reset the row
            await box('sales', action).setValue(true)
            expect(box('sales', 'view').element.checked, action).toBe(true)
            expect(box('sales', action).element.checked, action).toBe(true)
        }
    })

    test('unticking Delete leaves the rest of the row alone', async () => {
        mountPage()
        await box('sales', 'delete').setValue(false)
        expect(ticks('sales')).toEqual([true, true, true, false])
    })

    test('a change shows a dot on the tab until it is saved', async () => {
        mountPage()
        expect(tab('Manager').text()).not.toContain('•')
        await box('sales', 'delete').setValue(false)
        expect(tab('Manager').text()).toContain('•')
    })
})

describe('the all / none shortcuts', () => {
    test('a row "none" clears it and "all" fills it', async () => {
        mountPage()
        await shortcut(row('profitability'), 'none').trigger('click')
        expect(ticks('profitability')).toEqual([false, false, false, false])
        await shortcut(row('profitability'), 'all').trigger('click')
        expect(ticks('profitability')).toEqual([true, true, true, true])
    })

    test('a row shortcut leaves the other rows alone', async () => {
        mountPage()
        await shortcut(row('profitability'), 'none').trigger('click')
        expect(ticks('sales')).toEqual([true, true, true, true])
    })

    test('a column "none" on View clears every row completely', async () => {
        mountPage()
        const view = w.findAll('thead th')[1]
        await shortcut(view, 'none').trigger('click')
        for (const f of FEATURES) expect(ticks(f.key), f.key).toEqual([false, false, false, false])
    })

    test('a column "all" on Delete gives Delete and View on every row', async () => {
        mountPage()
        await tab('Viewer').trigger('click')
        const del = w.findAll('thead th')[4]
        await shortcut(del, 'all').trigger('click')
        for (const f of FEATURES) expect(ticks(f.key), f.key).toEqual([true, false, false, true])
    })

    test('a column "none" on Create clears only Create', async () => {
        mountPage()
        const create = w.findAll('thead th')[2]
        await shortcut(create, 'none').trigger('click')
        for (const f of FEATURES) expect(ticks(f.key), f.key).toEqual([true, false, true, true])
    })
})

describe('each role keeps its own draft', () => {
    test('changing Analyst does not change Manager', async () => {
        mountPage()
        await tab('Analyst').trigger('click')
        await box('sales', 'edit').setValue(false)
        await tab('Manager').trigger('click')
        expect(ticks('sales')).toEqual([true, true, true, true])
        await tab('Analyst').trigger('click')
        expect(ticks('sales')).toEqual([true, true, false, false])
    })
})

describe('Save', () => {
    test('sends the active role\'s table to that role\'s address', async () => {
        mountPage()
        await tab('Analyst').trigger('click')
        await box('statistica', 'view').setValue(false)
        await btn('Save Analyst').trigger('click')

        expect(router.put).toHaveBeenCalledTimes(1)
        const call = sent.find((s) => s.method === 'put')
        expect(call.url).toBe('/company.permissions.update/5/analyst')
        expect(call.data.matrix.statistica).toEqual({ view: false, create: false, edit: false, delete: false })
        expect(call.data.matrix.sales).toEqual({ view: true, create: true, edit: true, delete: false })
        expect(Object.keys(call.data.matrix)).toHaveLength(10)
    })

    test('the button names the role being saved', async () => {
        mountPage()
        expect(btn('Save Manager')).toBeTruthy()
        await tab('Viewer').trigger('click')
        expect(btn('Save Viewer')).toBeTruthy()
    })

    test('nothing is sent until Save is clicked', async () => {
        mountPage()
        await box('sales', 'view').setValue(false)
        expect(router.put).not.toHaveBeenCalled()
    })
})

describe('Reset to standard', () => {
    test('asks first, then asks the server to reset that role', async () => {
        mountPage()
        await tab('Sales Manager').trigger('click')
        await btn('Reset to standard').trigger('click')
        expect(confirm).toHaveBeenCalledTimes(1)
        const call = sent.find((s) => s.method === 'delete')
        expect(call.url).toBe('/company.permissions.reset/5/sales_manager')
    })

    test('saying no sends nothing', async () => {
        confirm.mockReturnValue(false)
        mountPage()
        await btn('Reset to standard').trigger('click')
        expect(router.delete).not.toHaveBeenCalled()
    })
})
