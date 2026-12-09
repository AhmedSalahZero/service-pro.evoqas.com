// ══════════════════════════════════════════════════════════════════
//  companySettingsPage.test.js
//
//  Company Settings (Pages/CompanySettings/Index.vue), checked by clicking:
//   - header, six tabs, flash
//   - Customers (add, edit, delete, import from Sales)
//   - Company Services (categories and items)
//   - Manpower Structure (departments and titles, business unit picker)
//   - Costs & Expenses (categories and items, CoA code, employee flag)
//   - Fixed Assets
//   - Customer Appraisal Factors (weights, balance check, save, defaults)
//   - role hiding (which write buttons a role keeps)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => {
    const m = (await import('./_pageHelpers.js')).inertiaMock
    return { ...m, usePage: () => globalThis.__page }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import { route, sent } from './_pageHelpers.js'
import Page from '../../resources/js/Pages/CompanySettings/Index.vue'

const norm = (t) => t.replace(/[\s ]+/g, ' ').trim()
let wrappers = []
const setPage = (permissions = null, flash = {}) => { globalThis.__page = { props: { auth: { user: { role: 'company_admin' }, permissions }, flash } } }
const company = { id: 5, legal_name: 'Acme Legal Ltd', trade_name: 'Acme Services' }

const data = () => ({
    company,
    customers: [
        { id: 1, customer_name: 'Acme Corp', business_sector: 'Tech', source: 'imported' },
        { id: 2, customer_name: 'Beta Ltd', business_sector: null, source: 'manual' },
    ],
    serviceCategories: [
        { id: 1, category_name: 'Consulting', items: [
            { id: 11, item_name: 'Audit', business_unit_name: 'Advisory' },
            { id: 12, item_name: 'Tax', business_unit_name: null },
        ] },
        { id: 2, category_name: 'Training', items: [] },
    ],
    departments: [
        { id: 1, department_name: 'Delivery', cost_center: 'cost_of_service', business_unit_name: 'Advisory', titles: [
            { id: 21, title_name: 'Senior', cost_center: 'cost_of_service' },
            { id: 22, title_name: 'Junior', cost_center: 'opex' },
        ] },
        { id: 2, department_name: 'Finance', cost_center: 'admin_general', business_unit_name: null, titles: [] },
    ],
    expenseCategories: [
        { id: 1, category_name: 'Rent', cost_center: 'opex', items: [
            { id: 31, item_name: 'Office rent', coa_code: '5100', is_employee_expense: false, is_active: true },
            { id: 32, item_name: 'Laptop lease', coa_code: null, is_employee_expense: true, is_active: false },
        ] },
        { id: 2, category_name: 'Marketing', cost_center: 'sales_marketing', items: [] },
    ],
    fixedAssets: [
        { id: 41, asset_name: 'Laptop', is_employee_asset: true, is_active: true },
        { id: 42, asset_name: 'Server', is_employee_asset: false, is_active: false },
    ],
    costCenters: [
        { value: 'cost_of_service', label: 'Cost of Service' }, { value: 'opex', label: 'OPEX' },
        { value: 'sales_marketing', label: 'Sales & Marketing' }, { value: 'admin_general', label: 'Admin & General' },
    ],
    businessUnits: ['Advisory', 'Training'],
    creditCriteria: [
        { criterion_key: 'a', criterion_label: 'Alpha', criterion_type: 'qualitative', weight: 60, is_active: true,
          options: [{ label: 'Yes', score: 100 }, { label: 'No', score: 0 }] },
        { criterion_key: 'b', criterion_label: 'Beta', criterion_type: 'qualitative', weight: 30, is_active: true,
          options: [{ label: 'Hi', score: 80 }, { label: 'Mid', score: 50 }, { label: 'Low', score: 30 }, { label: 'Bad', score: 10 }] },
        { criterion_key: 'c', criterion_label: 'Gamma', criterion_type: 'quantitative', weight: 10, is_active: true,
          threshold_operator: 'gte', threshold_value: 10, unit: '%', options: null },
    ],
})

const open = (over = {}) => {
    const w = mount(Page, { props: { ...data(), ...over }, attachTo: document.body, global: { mocks: { $page: globalThis.__page } } })
    wrappers.push(w)
    return w
}
const tab = async (w, label) => { await w.findAll('button').find((b) => b.text() === label).trigger('click') }
const goTab = async (label, over) => { const w = open(over); await tab(w, label); return w }

beforeEach(() => { sent.length = 0; globalThis.route = route; setPage() })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; vi.useRealTimers() })

const tick = () => new Promise((r) => setTimeout(r))
const setIn = async (el, v) => {
    el.value = v
    el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input'))
    await tick()
}
const b = (scope, text) => scope.findAll('button').find((x) => norm(x.text()) === text)
const ph = (w, placeholder) => w.find(`input[placeholder="${placeholder}"]`)
const last = () => sent[sent.length - 1]
const rowOf = (w, text) => w.findAll('tr').find((r) => r.text().includes(text))
const cardOf = (w, text) => w.findAll('.fv-card').find((c) => c.text().includes(text))

// ══════════════════════════════════════════════════════════════════
describe('Company settings — page', () => {
    test('shows the trade name, or the legal name when there is none', () => {
        expect(open().text()).toContain('Acme Services')
        expect(open({ company: { id: 5, legal_name: 'Acme Legal Ltd', trade_name: null } }).text()).toContain('Acme Legal Ltd')
    })

    test('six tabs, Customers first and active', () => {
        const w = open()
        const tabs = w.findAll('.overflow-x-auto button').map((x) => x.text())
        expect(tabs).toEqual(['Customers', 'Company Services', 'Manpower Structure', 'Costs & Expenses', 'Fixed Assets', 'Customer Appraisal Factors'])
        expect(w.findAll('.overflow-x-auto button')[0].classes()).toContain('tab-active')
        expect(w.findAll('.overflow-x-auto button')[1].classes()).toContain('tab-inactive')
    })

    test.each([
        ['Company Services', 'Company Services'],
        ['Manpower Structure', 'Departments & Titles'],
        ['Costs & Expenses', 'Define expense categories'],
        ['Fixed Assets', 'Fixed Assets Settings'],
        ['Customer Appraisal Factors', 'Total Weight:'],
    ])('the %s tab shows its own content and hides the others', async (label, text) => {
        const w = await goTab(label)
        expect(w.text()).toContain(text)
        expect(w.text()).not.toContain('Manage your customer list')
        expect(w.findAll('.overflow-x-auto button').find((x) => x.text() === label).classes()).toContain('tab-active')
    })

    test('a success flash is shown', () => {
        setPage(null, { success: 'Saved.' })
        expect(open().text()).toContain('Saved.')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Company settings — customers', () => {
    test('lists customers with sector, source badge and a dash for no sector', () => {
        const w = open()
        const rows = w.findAll('tbody tr').map((r) => r.findAll('td').map((c) => norm(c.text())).slice(0, 3))
        expect(rows).toEqual([['Acme Corp', 'Tech', 'Imported'], ['Beta Ltd', '—', 'Manual']])
    })

    test('no customers → empty message', () => {
        expect(open({ customers: [] }).text()).toContain('No customers yet. Add one manually or import from Sales Data.')
    })

    test('Add Customer opens a form; Add stays disabled until there is a name', async () => {
        const w = open()
        await b(w, 'Add Customer').trigger('click')
        expect(w.text()).toContain('New Customer')
        expect(b(w, 'Add').element.disabled).toBe(true)
        await setIn(ph(w, 'e.g. Acme Corporation').element, 'Gamma')
        expect(b(w, 'Add').element.disabled).toBe(false)
    })

    test('Add posts the customer and closes the form on success', async () => {
        const w = open()
        await b(w, 'Add Customer').trigger('click')
        await setIn(ph(w, 'e.g. Acme Corporation').element, 'Gamma')
        await setIn(ph(w, 'e.g. Technology').element, 'Retail')
        await b(w, 'Add').trigger('click')
        expect(last().method).toBe('post')
        expect(last().url).toBe('/company.settings.customers.store/5')
        expect(last().data).toEqual({ customer_name: 'Gamma', business_sector: 'Retail' })
        expect(last().options.preserveScroll).toBe(true)
        last().options.onSuccess(); await tick()
        expect(w.text()).not.toContain('New Customer')
    })

    test('✕ closes the add form without sending', async () => {
        const w = open()
        await b(w, 'Add Customer').trigger('click')
        await b(w.find('.fv-card.mb-4'), '✕').trigger('click')
        expect(w.text()).not.toContain('New Customer')
        expect(sent).toHaveLength(0)
    })

    test('✎ turns the row into inputs filled with the customer', async () => {
        const w = open()
        await b(rowOf(w, 'Acme Corp'), '✎').trigger('click')
        const inputs = rowOf(w, 'Source').exists ? w.findAll('tbody tr')[0].findAll('input') : []
        expect(inputs.map((i) => i.element.value)).toEqual(['Acme Corp', 'Tech'])
    })

    test('✓ saves with a PUT to that customer and leaves edit mode on success', async () => {
        const w = open()
        await b(w.findAll('tbody tr')[1], '✎').trigger('click')
        const [name, sector] = w.findAll('tbody tr')[1].findAll('input')
        await setIn(name.element, 'Beta Limited'); await setIn(sector.element, 'Retail')
        await b(w.findAll('tbody tr')[1], '✓').trigger('click')
        expect(last().method).toBe('put')
        expect(last().url).toBe('/company.settings.customers.update/5/2')
        expect(last().data).toEqual({ customer_name: 'Beta Limited', business_sector: 'Retail' })
        last().options.onSuccess(); await tick()
        expect(w.findAll('tbody tr')[1].findAll('input')).toHaveLength(0)
    })

    test('a customer with no sector edits as empty text', async () => {
        const w = open()
        await b(w.findAll('tbody tr')[1], '✎').trigger('click')
        expect(w.findAll('tbody tr')[1].findAll('input')[1].element.value).toBe('')
    })

    test('✕ while editing cancels without sending', async () => {
        const w = open()
        await b(w.findAll('tbody tr')[0], '✎').trigger('click')
        await b(w.findAll('tbody tr')[0], '✕').trigger('click')
        expect(w.findAll('tbody tr')[0].findAll('input')).toHaveLength(0)
        expect(sent).toHaveLength(0)
    })

    test('✕ on a row deletes that customer and keeps the scroll position', async () => {
        const w = open()
        await b(w.findAll('tbody tr')[0], '✕').trigger('click')
        expect(last().method).toBe('delete')
        expect(last().url).toBe('/company.settings.customers.destroy/5/1')
        expect(last().options).toEqual({ preserveScroll: true })
    })

    test('Import from Sales Data posts, shows Importing… and then how many were new', async () => {
        const w = open()
        await b(w, 'Import from Sales Data').trigger('click')
        expect(last().method).toBe('post')
        expect(last().url).toBe('/company.settings.customers.import/5')
        const btn = b(w, 'Importing…')
        expect(btn.element.disabled).toBe(true)
        last().options.onSuccess({ props: { flash: { importCount: 3 } } })
        last().options.onFinish(); await tick()
        expect(w.text()).toContain('✓ 3 new customer(s) imported')
        expect(b(w, 'Import from Sales Data').element.disabled).toBe(false)
    })

    test('nothing new to import says so', async () => {
        const w = open()
        await b(w, 'Import from Sales Data').trigger('click')
        last().options.onSuccess({ props: { flash: {} } }); last().options.onFinish(); await tick()
        expect(w.text()).toContain('No new customers found')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Company settings — company services', () => {
    const open2 = () => goTab('Company Services')

    test('categories with their items and business units', async () => {
        const w = await open2()
        const c = cardOf(w, 'Consulting')
        expect(c.text()).toContain('Consulting')
        const rows = c.findAll('tbody tr').map((r) => r.findAll('td').map((x) => norm(x.text())).slice(0, 2))
        expect(rows).toEqual([['Audit', 'Advisory'], ['Tax', '—']])
        expect(cardOf(w, 'Training').findAll('table')).toHaveLength(0)
    })

    test('adding a category: form, post, form closes', async () => {
        const w = await open2()
        await b(w, '+ Add Service Category').trigger('click')
        await setIn(ph(w, 'Service category name').element, 'Advisory')
        await b(w, 'Add Category').trigger('click')
        expect(last()).toMatchObject({ method: 'post', url: '/company.settings.service-categories.store/5', data: { category_name: 'Advisory' } })
        expect(last().options.preserveScroll).toBe(true)
        expect(w.text()).not.toContain('Add Category')
        expect(b(w, '+ Add Service Category')).toBeTruthy()
    })

    test('✕ on the add-category form closes it', async () => {
        const w = await open2()
        await b(w, '+ Add Service Category').trigger('click')
        await b(w.findAll('.space-y-4 > .fv-card').pop(), '✕').trigger('click')
        expect(ph(w, 'Service category name').exists()).toBe(false)
        expect(sent).toHaveLength(0)
    })

    test('rename a category: ✎, type, ✓ sends a PUT', async () => {
        const w = await open2()
        const c = () => w.findAll('.space-y-4 > .fv-card')[0]
        await c().find('.fv-action-btn').trigger('click')
        const input = ph(c(), 'Category name')
        expect(input.element.value).toBe('Consulting')
        await setIn(input.element, 'Advisory services')
        await b(c(), '✓').trigger('click')
        expect(last()).toMatchObject({ method: 'put', url: '/company.settings.service-categories.update/5/1', data: { category_name: 'Advisory services' } })
        expect(ph(w, 'Category name').exists()).toBe(false)
    })

    test('✕ while renaming cancels', async () => {
        const w = await open2()
        const c = () => w.findAll('.space-y-4 > .fv-card')[0]
        await c().find('.fv-action-btn').trigger('click')
        await b(c(), '✕').trigger('click')
        expect(ph(w, 'Category name').exists()).toBe(false)
        expect(sent).toHaveLength(0)
    })

    test('deleting a category sends DELETE', async () => {
        const w = await open2()
        await cardOf(w, 'Training').find('.fv-action-btn-danger').trigger('click')
        expect(last()).toMatchObject({ method: 'delete', url: '/company.settings.service-categories.destroy/5/2' })
        expect(last().options).toEqual({ preserveScroll: true })
    })

    test('adding a service item with a business unit', async () => {
        const w = await open2()
        await b(cardOf(w, 'Training'), '+ Add Service Item').trigger('click')
        await setIn(ph(w, 'Service item name').element, 'Workshop')
        await setIn(ph(w, 'Business unit name').element, 'Training')
        await b(cardOf(w, 'Training'), 'Add').trigger('click')
        expect(last()).toMatchObject({ method: 'post', url: '/company.settings.service-items.store/5/2', data: { item_name: 'Workshop', business_unit_name: 'Training' } })
        expect(ph(w, 'Service item name').exists()).toBe(false)
    })

    test('editing a service item shows both fields and sends a PUT', async () => {
        const w = await open2()
        await b(rowOf(w, 'Audit'), '✎').trigger('click')
        const [name, bu] = rowOf(w, '✓').findAll('input')
        expect([name.element.value, bu.element.value]).toEqual(['Audit', 'Advisory'])
        await setIn(bu.element, 'Assurance')
        await b(rowOf(w, '✓'), '✓').trigger('click')
        expect(last()).toMatchObject({ method: 'put', url: '/company.settings.service-items.update/5/11', data: { item_name: 'Audit', business_unit_name: 'Assurance' } })
    })

    test('a service item with no business unit edits as empty text', async () => {
        const w = await open2()
        await b(rowOf(w, 'Tax'), '✎').trigger('click')
        expect(rowOf(w, '✓').findAll('input')[1].element.value).toBe('')
    })

    test('deleting a service item', async () => {
        const w = await open2()
        await b(rowOf(w, 'Tax'), '✕').trigger('click')
        expect(last()).toMatchObject({ method: 'delete', url: '/company.settings.service-items.destroy/5/12' })
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Company settings — manpower structure', () => {
    const open2 = () => goTab('Manpower Structure')
    const deptBox = (w, name) => w.findAll('.rounded-lg.p-3').find((d) => d.text().includes(name))

    test('departments show cost centre, and a business unit only for Cost of Service', async () => {
        const w = await open2()
        expect(norm(deptBox(w, 'Delivery').text())).toContain('Advisory')
        expect(norm(deptBox(w, 'Delivery').text())).toContain('Cost of Service')
        expect(norm(deptBox(w, 'Finance').text())).toContain('Admin & Gen')
    })

    test('titles list with their cost centre label', async () => {
        const w = await open2()
        const t = norm(deptBox(w, 'Delivery').text())
        expect(t).toContain('• Senior')
        expect(t).toContain('• Junior')
        expect(t).toContain('OPEX')
    })

    test('an unknown cost centre value is shown as it is', async () => {
        const d = data().departments; d[1].cost_center = 'weird'
        const w = await goTab('Manpower Structure', { departments: d })
        expect(norm(deptBox(w, 'Finance').text())).toContain('weird')
    })

    test('new department: business unit picker appears only for Cost of Service', async () => {
        const w = await open2()
        await b(w, '+ Add Department').trigger('click')
        const sel = () => w.findAll('select')
        expect(sel()).toHaveLength(1)
        await setIn(sel()[0].element, 'cost_of_service')
        expect(sel()).toHaveLength(2)
        expect([...sel()[1].element.options].map((o) => o.text)).toEqual(['— No Business Unit —', 'Advisory', 'Training'])
        await setIn(sel()[0].element, 'opex')
        expect(sel()).toHaveLength(1)
    })

    test('adding a department sends its fields and closes the form', async () => {
        const w = await open2()
        await b(w, '+ Add Department').trigger('click')
        await setIn(ph(w, 'Department name').element, 'Sales')
        await setIn(w.findAll('select')[0].element, 'cost_of_service')
        await setIn(w.findAll('select')[1].element, 'Training')
        await b(w.find('.flex.flex-wrap.gap-2'), 'Add').trigger('click')
        expect(last()).toMatchObject({ method: 'post', url: '/company.settings.departments.store/5',
            data: { department_name: 'Sales', cost_center: 'cost_of_service', business_unit_name: 'Training' } })
        expect(b(w, '+ Add Department')).toBeTruthy()
    })

    test('editing a department fills the form and sends a PUT', async () => {
        const w = await open2()
        await b(deptBox(w, 'Delivery'), '✎').trigger('click')
        const box = deptBox(w, '✓')
        expect(ph(box, 'Department name').element.value).toBe('Delivery')
        expect(box.findAll('select')[0].element.value).toBe('cost_of_service')
        expect(box.findAll('select')[1].element.value).toBe('Advisory')
        await setIn(ph(box, 'Department name').element, 'Service Delivery')
        await b(deptBox(w, '✓').find('.flex.flex-wrap'), '✓').trigger('click')
        expect(last()).toMatchObject({ method: 'put', url: '/company.settings.departments.update/5/1',
            data: { department_name: 'Service Delivery', cost_center: 'cost_of_service', business_unit_name: 'Advisory' } })
    })

    test('the Business Unit box only shows while editing a Cost of Service department', async () => {
        const w = await open2()
        await b(deptBox(w, 'Finance'), '✎').trigger('click')
        let box = deptBox(w, '✓')
        expect(box.findAll('select').length).toBe(1)
        await box.findAll('select')[0].setValue('cost_of_service')
        box = deptBox(w, '✓')
        expect(box.findAll('select').length).toBe(2)
        await box.findAll('select')[0].setValue('opex')
        expect(deptBox(w, '✓').findAll('select').length).toBe(1)
    })

    test('deleting a department', async () => {
        const w = await open2()
        await b(deptBox(w, 'Finance'), '✕').trigger('click')
        expect(last()).toMatchObject({ method: 'delete', url: '/company.settings.departments.destroy/5/2' })
    })

    test('adding a title: sends its department and marks it not a branch title', async () => {
        const w = await open2()
        await b(deptBox(w, 'Finance'), '+ Add Title').trigger('click')
        await setIn(ph(w, 'Title name').element, 'Accountant')
        await setIn(deptBox(w, 'Finance').find('select').element, 'admin_general')
        await b(deptBox(w, 'Finance'), 'Add').trigger('click')
        expect(last()).toMatchObject({ method: 'post', url: '/company.settings.titles.store/5',
            data: { title_name: 'Accountant', cost_center: 'admin_general', manpower_department_id: 2, is_branch_title: false } })
    })

    test('editing and deleting a title', async () => {
        const w = await open2()
        const dept = () => deptBox(w, 'Delivery')
        const row = () => dept().findAll('.pl-3 > div').find((r) => r.text().includes('Junior') || r.find('input').exists())
        await b(dept().findAll('.pl-3 > div')[1], '✎').trigger('click')
        const box = dept().findAll('.pl-3 > div')[1]
        expect(box.find('input').element.value).toBe('Junior')
        expect(box.find('select').element.value).toBe('opex')
        await setIn(box.find('input').element, 'Assistant')
        await b(dept().findAll('.pl-3 > div')[1], '✓').trigger('click')
        expect(last()).toMatchObject({ method: 'put', url: '/company.settings.titles.update/5/22', data: { title_name: 'Assistant', cost_center: 'opex' } })
        await b(dept().findAll('.pl-3 > div')[0], '✕').trigger('click')
        expect(last()).toMatchObject({ method: 'delete', url: '/company.settings.titles.destroy/5/21' })
        void row
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Company settings — costs & expenses', () => {
    const open2 = () => goTab('Costs & Expenses')

    test('categories with cost centre; items with CoA code and employee flag', async () => {
        const w = await open2()
        const c = cardOf(w, 'Rent')
        expect(norm(c.text())).toContain('OPEX')
        const rows = c.findAll('tbody tr').map((r) => r.findAll('td').map((x) => norm(x.text())).slice(0, 3))
        expect(rows).toEqual([['Office rent', '5100', '—'], ['Laptop lease', '', '✓']])
    })

    test('inactive items are struck through', async () => {
        const w = await open2()
        expect(rowOf(w, 'Laptop lease').find('span').classes()).toContain('line-through')
        expect(rowOf(w, 'Office rent').find('span').classes()).not.toContain('line-through')
    })

    test('adding a category sends name and cost centre', async () => {
        const w = await open2()
        await b(w, '+ Add Expense Category').trigger('click')
        await setIn(ph(w, 'Category name').element, 'Travel')
        await setIn(w.find('select').element, 'opex')
        await b(w, 'Add Category').trigger('click')
        expect(last()).toMatchObject({ method: 'post', url: '/company.settings.expense-categories.store/5', data: { category_name: 'Travel', cost_center: 'opex' } })
    })

    test('renaming and deleting a category', async () => {
        const w = await open2()
        const c = () => w.findAll('.space-y-4 > .fv-card')[1]
        await c().find('.fv-action-btn').trigger('click')
        expect(c().find('input').element.value).toBe('Marketing')
        expect(c().find('select').element.value).toBe('sales_marketing')
        await setIn(c().find('input').element, 'Marketing & PR')
        await b(c(), '✓').trigger('click')
        expect(last()).toMatchObject({ method: 'put', url: '/company.settings.expense-categories.update/5/2', data: { category_name: 'Marketing & PR', cost_center: 'sales_marketing' } })
        await c().find('.fv-action-btn-danger').trigger('click')
        expect(last()).toMatchObject({ method: 'delete', url: '/company.settings.expense-categories.destroy/5/2' })
    })

    test('adding an item with a CoA code and the employee flag', async () => {
        const w = await open2()
        await b(cardOf(w, 'Marketing'), '+ Add Expense Item').trigger('click')
        await setIn(ph(w, 'Expense item name').element, 'Ads')
        await setIn(ph(w, 'CoA code (optional)').element, '6100')
        const box = w.find('label input[type=checkbox]').element
        box.checked = true; box.dispatchEvent(new Event('change')); await tick()
        await b(cardOf(w, 'Marketing'), 'Add').trigger('click')
        expect(last()).toMatchObject({ method: 'post', url: '/company.settings.expense-items.store/5/2',
            data: { item_name: 'Ads', coa_code: '6100', is_employee_expense: true } })
    })

    test('editing an item shows its values and sends them back', async () => {
        const w = await open2()
        await b(rowOf(w, 'Laptop lease'), '✎').trigger('click')
        const r = rowOf(w, '✓')
        const [name, coa] = r.findAll('input[type=text], input:not([type])')
        expect([name.element.value, coa.element.value]).toEqual(['Laptop lease', ''])
        expect(r.find('input[type=checkbox]').element.checked).toBe(true)
        await setIn(coa.element, '5200')
        const box = r.find('input[type=checkbox]').element
        box.checked = false; box.dispatchEvent(new Event('change')); await tick()
        await b(rowOf(w, '✓'), '✓').trigger('click')
        expect(last()).toMatchObject({ method: 'put', url: '/company.settings.expense-items.update/5/32',
            data: { item_name: 'Laptop lease', coa_code: '5200', is_employee_expense: false } })
    })

    test('deleting an item', async () => {
        const w = await open2()
        await b(rowOf(w, 'Office rent'), '✕').trigger('click')
        expect(last()).toMatchObject({ method: 'delete', url: '/company.settings.expense-items.destroy/5/31' })
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Company settings — fixed assets', () => {
    const open2 = () => goTab('Fixed Assets')

    test('lists assets with the employee flag and status', async () => {
        const w = await open2()
        const rows = w.findAll('tbody tr').map((r) => r.findAll('td').map((x) => norm(x.text())).slice(0, 3))
        expect(rows).toEqual([['Laptop', '✓', 'Active'], ['Server', '—', 'Inactive']])
    })

    test('adding an asset: a new row, then POST with the flag', async () => {
        const w = await open2()
        await b(w, '+ Add Fixed Asset').trigger('click')
        expect(b(w, '+ Add Fixed Asset')).toBeUndefined()
        await setIn(ph(w, 'Asset name').element, 'Printer')
        const box = w.findAll('tbody tr')[2].find('input[type=checkbox]').element
        box.checked = true; box.dispatchEvent(new Event('change')); await tick()
        await b(w.findAll('tbody tr')[2], 'Add').trigger('click')
        expect(last()).toMatchObject({ method: 'post', url: '/company.settings.fixed-assets.store/5', data: { asset_name: 'Printer', is_employee_asset: true } })
        expect(b(w, '+ Add Fixed Asset')).toBeTruthy()
    })

    test('✕ on the new row closes it', async () => {
        const w = await open2()
        await b(w, '+ Add Fixed Asset').trigger('click')
        await b(w.findAll('tbody tr')[2], '✕').trigger('click')
        expect(w.findAll('tbody tr')).toHaveLength(2)
        expect(sent).toHaveLength(0)
    })

    test('editing an asset and deleting one', async () => {
        const w = await open2()
        await b(rowOf(w, 'Laptop'), '✎').trigger('click')
        const r = () => rowOf(w, '✓')
        expect(r().find('input[type=text], input:not([type])').element.value).toBe('Laptop')
        expect(r().find('input[type=checkbox]').element.checked).toBe(true)
        await setIn(r().find('input:not([type=checkbox])').element, 'Laptop Pro')
        await b(r(), '✓').trigger('click')
        expect(last()).toMatchObject({ method: 'put', url: '/company.settings.fixed-assets.update/5/41', data: { asset_name: 'Laptop Pro', is_employee_asset: true } })
        await b(rowOf(w, 'Server'), '✕').trigger('click')
        expect(last()).toMatchObject({ method: 'delete', url: '/company.settings.fixed-assets.destroy/5/42' })
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Company settings — customer appraisal factors', () => {
    const open2 = (over) => goTab('Customer Appraisal Factors', over)
    const total = (w) => norm(w.find('.text-xl.font-bold').text())
    const weight = (w, i) => w.findAll('input[type=number]').filter((n) => n.attributes('max') === '100' && n.attributes('step') === '0.5')[i]
    const active = (w, i) => w.findAll('label input[type=checkbox]')[i]

    test('shows the total weight and "Balanced" when it is 100', async () => {
        const w = await open2()
        expect(total(w)).toBe('100.0%')
        expect(w.text()).toContain('✓ Balanced')
        expect(w.find('.text-xl.font-bold').attributes('style')).toContain('--zv-green')
        expect(b(w, 'Save Settings').element.disabled).toBe(false)
    })

    test('a total other than 100 warns and blocks Save', async () => {
        const w = await open2()
        await setIn(weight(w, 0).element, '50')
        expect(total(w)).toBe('90.0%')
        expect(w.text()).toContain('Must equal 100%')
        expect(w.find('.text-xl.font-bold').attributes('style')).toContain('--zv-amber')
        expect(b(w, 'Save Settings').element.disabled).toBe(true)
    })

    test('a small difference (under 0.5) is still accepted', async () => {
        const w = await open2()
        await setIn(weight(w, 0).element, '60.4')
        expect(w.text()).toContain('✓ Balanced')
        await setIn(weight(w, 0).element, '60.5')
        expect(w.text()).toContain('Must equal 100%')
    })

    test('switching a criterion off removes its weight from the total', async () => {
        const w = await open2()
        active(w, 2).element.checked = false; active(w, 2).element.dispatchEvent(new Event('change')); await tick()
        expect(total(w)).toBe('90.0%')
    })

    test('Distribute Evenly spreads 100% over the active criteria only', async () => {
        const w = await open2()
        active(w, 2).element.checked = false; active(w, 2).element.dispatchEvent(new Event('change')); await tick()
        await b(w, 'Distribute Evenly').trigger('click')
        expect(weight(w, 0).element.value).toBe('50')
        expect(weight(w, 1).element.value).toBe('50')
        expect(weight(w, 2).element.value).toBe('10')
        expect(total(w)).toBe('100.0%')
    })

    test('three active criteria: 33.33 each is close enough to 100', async () => {
        const w = await open2()
        await b(w, 'Distribute Evenly').trigger('click')
        expect(weight(w, 0).element.value).toBe('33.33')
        expect(w.text()).toContain('✓ Balanced')
    })

    test('qualitative criteria list their options with editable scores', async () => {
        const w = await open2()
        const alpha = cardOf(w, 'Alpha')
        expect(norm(alpha.text())).toContain('Qualitative')
        expect(norm(alpha.text())).toContain('Scoring Options')
        const scores = alpha.findAll('input[step="5"]')
        expect(scores.map((s) => s.element.value)).toEqual(['100', '0'])
    })

    test('a quantitative criterion shows its pass threshold instead', async () => {
        const w = await open2()
        const gamma = cardOf(w, 'Gamma')
        expect(norm(gamma.text())).toContain('Quantitative')
        expect(norm(gamma.text())).toContain('Pass Threshold')
        expect(norm(gamma.text())).toContain('% of total sales')
        expect(gamma.find('select').element.value).toBe('gte')
        expect(gamma.findAll('input[type=number]').pop().element.value).toBe('10')
        expect(norm(gamma.text())).not.toContain('Scoring Options')
    })

    test('score bar colour follows the score', async () => {
        const w = await open2()
        const bar = (card, i) => card.findAll('.h-1\\.5.rounded-full > div, .rounded-full.h-1\\.5 > div')[i]
        const beta = cardOf(w, 'Beta')
        const colours = beta.findAll('.w-16 > div').map((d) => d.attributes('style'))
        expect(colours[0]).toContain('rgb(52, 211, 153)')    // 80  → green
        expect(colours[1]).toContain('var(--fv-blue)')         // 50  → teal
        expect(colours[2]).toContain('rgb(251, 191, 36)')      // 30  → amber
        expect(colours[3]).toContain('rgb(248, 113, 113)')     // 10  → red
        void bar
    })

    test('Save posts the whole list with the edited values and shows ✓ Saved for 2.5 seconds', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout'] })
        const w = await open2()
        const alpha = cardOf(w, 'Alpha')
        alpha.findAll('input[step="5"]')[1].element.value = '10'
        alpha.findAll('input[step="5"]')[1].element.dispatchEvent(new Event('input'))
        await vi.advanceTimersByTimeAsync(0)
        await b(w, 'Save Settings').trigger('click')
        expect(last().method).toBe('post')
        expect(last().url).toBe('/company.settings.customer-credit.criteria/5')
        expect(last().data.criteria.map((c) => c.criterion_key)).toEqual(['a', 'b', 'c'])
        expect(last().data.criteria[0].options[1].score).toBe(10)
        expect(last().options.preserveScroll).toBe(true)
        expect(b(w, 'Saving…').element.disabled).toBe(true)
        last().options.onSuccess(); last().options.onFinish()
        await vi.advanceTimersByTimeAsync(0)
        expect(w.text()).toContain('✓ Saved')
        await vi.advanceTimersByTimeAsync(2600)
        expect(w.text()).not.toContain('✓ Saved')
        expect(b(w, 'Save Settings')).toBeTruthy()
    })

    test('without saved criteria the page offers the 20 standard ones, adding up to 100%', async () => {
        const w = await open2({ creditCriteria: [] })
        expect(w.findAll('.space-y-4 > .fv-card')).toHaveLength(20)
        expect(total(w)).toBe('100.0%')
        expect(w.text()).toContain('✓ Balanced')
        expect(w.text()).toContain('Payment Behavior')
        expect(w.text()).toContain('Sales Contribution to Company Total Sales')
        expect(w.findAll('.space-y-4 > .fv-card').filter((c) => c.text().includes('Pass Threshold'))).toHaveLength(1)
    })

    test('the rating scale reference lists the five ratings', async () => {
        const w = await open2()
        const cards = w.findAll('.sm\\:grid-cols-5 > div').map((c) => c.findAll('div').map((d) => norm(d.text())))
        expect(cards).toEqual([
            ['Excellent', '80 – 100%'], ['Good', '65 – 79%'], ['Acceptable', '50 – 64%'], ['Marginal', '35 – 49%'], ['High Risk', '0 – 34%'],
        ])
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Company settings — role hiding', () => {
    const root = (w) => w.find('.max-w-7xl')

    test('company admin (no permission list) keeps everything', () => {
        setPage(null)
        const r = root(open())
        expect(r.classes()).not.toContain('fv-ro-create')
        expect(r.classes()).not.toContain('fv-ro-edit')
        expect(r.classes()).not.toContain('fv-ro-delete')
    })

    test.each([
        [{ create: true, edit: true, delete: true }, []],
        [{ create: true, edit: true, delete: false }, ['fv-ro-delete']],
        [{ create: true, edit: false, delete: false }, ['fv-ro-edit', 'fv-ro-delete']],
        [{ create: false, edit: true, delete: false }, ['fv-ro-create', 'fv-ro-delete']],
        [{ create: false, edit: false, delete: false }, ['fv-ro-create', 'fv-ro-edit', 'fv-ro-delete']],
    ])('settings permissions %j hide %j', (settings, hidden) => {
        setPage({ settings })
        const cls = root(open()).classes().filter((c) => c.startsWith('fv-ro-')).sort()
        expect(cls).toEqual([...hidden].sort())
    })

    test('a role with no settings entry at all can do nothing', () => {
        setPage({ sales: { create: true } })
        const cls = root(open()).classes().filter((c) => c.startsWith('fv-ro-')).sort()
        expect(cls).toEqual(['fv-ro-create', 'fv-ro-delete', 'fv-ro-edit'])
    })

    test('the buttons that the classes target do carry the marker classes', async () => {
        const w = open()
        expect(b(w, 'Add Customer').classes()).toContain('fv-write')
        expect(w.find('tbody .fv-action-btn:not(.fv-action-btn-danger)').exists()).toBe(true)
        expect(w.find('tbody .fv-action-btn-danger').exists()).toBe(true)
    })
})
