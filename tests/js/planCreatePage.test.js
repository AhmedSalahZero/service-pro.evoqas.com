// ══════════════════════════════════════════════════════════════════
//  planCreatePage.test.js
//
//  The New / Edit Financial Plan form (Pages/FinancialPlan/Create.vue), clicked:
//   - new plan: defaults, end month worked out from start month, basis cards
//   - by service: pick items, Select All, payload
//   - by customer: add / remove rows, search customer, pick services,
//     new-customer count, incomplete rows dropped from the payload
//   - edit: saved values loaded, basis cards hidden, removing something that
//     holds projection data asks first, PUT to the plan
//   - server errors shown; busy text
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { reactive } from 'vue'

const calls = []
vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    return {
        ...h.inertiaMock,
        useForm: (init) => {
            const f = reactive({ ...JSON.parse(JSON.stringify(init)), errors: globalThis.__errors ?? {}, processing: false })
            let tf = (d) => d
            f.transform = (fn) => { tf = fn; return f }
            f.post = (url) => calls.push({ method: 'post', url, data: tf(JSON.parse(JSON.stringify(f))) })
            f.put = (url) => calls.push({ method: 'put', url, data: tf(JSON.parse(JSON.stringify(f))) })
            return f
        },
    }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav class="plannav" />' } }))

import Page from '../../resources/js/Pages/FinancialPlan/Create.vue'
import { route } from './_pageHelpers.js'

const company = { id: 7, name: 'Acme', currency: 'USD' }
const categories = [
    { id: 1, name: 'Assurance', items: [{ id: 10, name: 'Audit', business_unit: 'Cairo' }, { id: 11, name: 'Review', business_unit: null }] },
    { id: 2, name: 'Advisory', items: [{ id: 12, name: 'Tax' }] },
]
const customers = [{ id: 1, name: 'Alpha', sector: 'Banking' }, { id: 2, name: 'Beta', sector: 'Retail' }, { id: 3, name: 'Gamma', sector: null }]

let wrappers = []
function open(extra = {}) {
    globalThis.route = route
    const w = mount(Page, { props: { company, serviceCategories: categories, customers, ...extra }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const btn = (w, t) => w.findAll('button').find((b) => b.text().includes(t))
const body = () => document.body.textContent
const bodyBtn = (t) => [...document.body.querySelectorAll('button')].find((b) => b.textContent.includes(t))
const rm = (w) => w.findAll('button.fv-action-btn-danger')
const label = (w, t) => w.findAll('label').find((l) => l.text().includes(t))
beforeEach(() => { calls.length = 0; globalThis.__errors = {} })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

describe('New plan — study info', () => {
    test('starts blank with the company currency and default rates', () => {
        const w = open()
        expect(w.text()).toContain('New Plan — Study Info')
        expect(w.find('input[placeholder="e.g. Annual Plan 2026"]').element.value).toBe('')
        expect(w.find('select').element.value).toBe('USD')
        const nums = w.findAll('input[type=number]').map((i) => i.element.value)
        expect(nums.slice(0, 3)).toEqual(['22.5', '20', '12'])
    })

    test('end month is the month before the start month, a year later', async () => {
        const w = open()
        expect(w.text()).toContain('—')
        await w.find('input[type=month]').setValue('2026-01')
        expect(w.text()).toContain('December 2026')
        await w.find('input[type=month]').setValue('2026-04')
        expect(w.text()).toContain('March 2027')
    })

    test('Create Plan posts name, currency, start month and rates to the store address', async () => {
        const w = open()
        await w.find('input[placeholder="e.g. Annual Plan 2026"]').setValue('Plan A')
        await w.find('select').setValue('EUR')
        await w.find('input[type=month]').setValue('2026-01')
        await w.findAll('input[type=number]')[0].setValue('25')
        await btn(w, 'Create Plan').trigger('click')
        expect(calls).toHaveLength(1)
        expect(calls[0]).toMatchObject({ method: 'post', url: '/company.plans.store/7' })
        expect(calls[0].data).toMatchObject({ name: 'Plan A', study_currency: 'EUR', start_date: '2026-01', plan_basis: 'by_service', corporate_tax_rate: 25 })
    })

    test('server errors are listed and shown under the field', () => {
        globalThis.__errors = { name: 'The name is required.', start_date: 'Pick a month.' }
        const w = open()
        expect(w.text().split('The name is required.').length - 1).toBe(2)
        expect(w.text()).toContain('Pick a month.')
    })
})

describe('New plan — by service', () => {
    test('basis cards switch the selector', async () => {
        const w = open()
        expect(w.text()).toContain('Audit')
        const byCustomer = w.findAll('button').find((b) => b.text().includes('By Customer'))
        await byCustomer.trigger('click')
        expect(w.text()).toContain('Add Customer × Service Item')
        expect(w.text()).not.toContain('Select All')
    })

    test('categories, items and business units are listed', () => {
        const t = open().text()
        for (const x of ['Assurance', 'Advisory', 'Audit', 'Review', 'Tax', 'Cairo']) expect(t).toContain(x)
    })

    test('ticking items and Select All go into the payload', async () => {
        const w = open()
        await w.find('input[type=checkbox][value="10"]').setValue(true)
        await btn(w, 'Create Plan').trigger('click')
        expect(calls[0].data.selected_service_items).toEqual([10])
        calls.length = 0
        await btn(w, 'Select All').trigger('click')
        await btn(w, 'Create Plan').trigger('click')
        expect(calls[0].data.selected_service_items.sort()).toEqual([10, 11, 12])
    })

    test('no service items set up → message', () => {
        expect(open({ serviceCategories: [] }).text()).toContain('No')
    })
})

describe('New plan — by customer', () => {
    async function byCustomer() {
        const w = open()
        await w.findAll('button').find((b) => b.text().includes('By Customer')).trigger('click')
        return w
    }

    test('Add row / Remove row and the row counter', async () => {
        const w = await byCustomer()
        expect(w.text()).toContain('0 row(s)')
        await btn(w, 'Add Customer × Service Item').trigger('click')
        await btn(w, 'Add Customer × Service Item').trigger('click')
        expect(w.text()).toContain('2 row(s)'); expect(w.text()).toContain('Row 2')
        await rm(w)[0].trigger('click')
        expect(w.text()).toContain('1 row(s)')
    })

    test('the customer search filters by name and sector and picks one', async () => {
        const w = await byCustomer()
        await btn(w, 'Add Customer × Service Item').trigger('click')
        const input = w.find('input[placeholder="Search customer…"]')
        await input.trigger('focus')
        expect(w.text()).toContain('Gamma')
        await input.setValue('retail')
        expect(w.text()).toContain('Beta'); expect(w.text()).not.toContain('Alpha')
        await input.setValue('zzz')
        expect(w.text()).toContain('No customers found')
        await input.setValue('alp')
        expect(w.text()).toContain('No customers found'.slice(0, 0) + 'Alpha')
        await w.findAll('button').find((b) => b.text().startsWith('Alpha')).trigger('mousedown')
        expect(input.element.value).toBe('Alpha')
        expect(w.text()).not.toContain('Gamma')           // list closed
    })

    test('a complete row is sent, an incomplete row is dropped', async () => {
        const w = await byCustomer()
        await btn(w, 'Add Customer × Service Item').trigger('click')
        await btn(w, 'Add Customer × Service Item').trigger('click')
        // first row: customer 1 + Audit
        const inputs = w.findAll('input[placeholder="Search customer…"]')
        await inputs[0].trigger('focus')
        const opt = w.findAll('button').find((b) => b.text().startsWith('Alpha'))
        await opt.trigger('mousedown'); await opt.trigger('click')
        await inputs[1].trigger('focus')
        const beta = w.findAll('button').find((b) => b.text().startsWith('Beta'))
        await beta.trigger('mousedown')        // row 2: customer but no service
        const rows = w.findAll('input[type=checkbox]')
        await rows[0].setValue(true)           // Audit on row 1
        await btn(w, 'Create Plan').trigger('click')
        const sent = calls.at(-1).data.selected_customers
        expect(sent).toHaveLength(1)
        expect(sent[0]).toEqual({ customer_id: 1, service_item_ids: [10] })
    })

    test('new-customer count reveals the service picker and is sent', async () => {
        const w = await byCustomer()
        expect(w.text()).not.toContain('Their Service Item(s)')
        const count = w.findAll('input[type=number]').at(-1)
        await count.setValue('3')
        expect(w.text()).toContain('Their Service Item(s)')
        await w.findAll('input[type=checkbox]').at(-1).setValue(true)
        await btn(w, 'Create Plan').trigger('click')
        expect(calls[0].data.new_customer_count).toBe(3)
        expect(calls[0].data.new_customer_service_item_ids).toEqual([12])
    })
})

describe('Edit plan', () => {
    const savedByService = () => ({ id: 9, name: 'Saved', study_currency: 'EGP', start_date: '2026-01', plan_basis: 'by_service', corporate_tax_rate: 30,
        salary_tax_rate: 20, social_insurance_rate: 12, selected_service_items: [10, 12], selected_customers: [], new_customer_count: 0, new_customer_service_item_ids: [] })
    const savedByCustomer = () => ({ ...savedByService(), plan_basis: 'by_customer', selected_service_items: [],
        selected_customers: [{ customer_id: '1', service_item_ids: ['10', '11'] }, { customer_id: 2, service_item_ids: [12] }], new_customer_count: 2, new_customer_service_item_ids: ['12'] })

    test('saved values are loaded; basis cards are gone; PlanNav is shown', () => {
        const w = open({ plan: savedByService(), planNav: { a: 1 } })
        expect(w.text()).toContain('Edit Plan')
        expect(w.find('input[placeholder="e.g. Annual Plan 2026"]').element.value).toBe('Saved')
        expect(w.find('select').element.value).toBe('EGP')
        expect(w.find('input[type=month]').element.value).toBe('2026-01')
        expect(w.text()).toContain('By Service Item — Plan Structure')
        expect(w.find('.plannav').exists()).toBe(true)
        expect(w.text()).not.toContain('Create Plan →')
    })

    test('Save Changes puts to the plan address', async () => {
        const w = open({ plan: savedByService() })
        await w.find('input[placeholder="e.g. Annual Plan 2026"]').setValue('Renamed')
        await btn(w, 'Save Changes').trigger('click')
        expect(calls[0]).toMatchObject({ method: 'put', url: '/company.plans.update?company=7&plan=9' })
        expect(calls[0].data).toMatchObject({ name: 'Renamed', selected_service_items: [10, 12], corporate_tax_rate: 30 })
    })

    test('unticking an item without data removes it straight away', async () => {
        const w = open({ plan: savedByService(), hasProjectionMap: {} })
        await label(w, 'Audit').trigger('click')
        await btn(w, 'Save Changes').trigger('click')
        expect(calls[0].data.selected_service_items).toEqual([12])
        expect(body()).not.toContain('Delete Projection Data?')
    })

    test('unticking an item that has projections asks first; Cancel keeps it', async () => {
        const w = open({ plan: savedByService(), hasProjectionMap: { 10: true } })
        expect(w.text()).toContain('Has projection data')
        await label(w, 'Audit').trigger('click')
        expect(body()).toContain('Delete Projection Data?')
        expect(body()).toContain('Removing "Audit"')
        bodyBtn('Cancel').click(); await w.vm.$nextTick()
        expect(body()).not.toContain('Delete Projection Data?')
        await btn(w, 'Save Changes').trigger('click')
        expect(calls[0].data.selected_service_items).toEqual([10, 12])
    })

    test('confirming removes the item and warns that expenses need recalculating', async () => {
        const w = open({ plan: { ...savedByService(), has_expenses: true }, hasProjectionMap: { 10: true } })
        await label(w, 'Audit').trigger('click')
        bodyBtn('Yes, Remove').click(); await w.vm.$nextTick()
        expect(body()).not.toContain('Delete Projection Data?')
        expect(w.text()).toContain('Expenses Need Recalculation')
        await btn(w, 'Save Changes').trigger('click')
        expect(calls[0].data.selected_service_items).toEqual([12])
    })

    test('by customer: rows load, customers with data cannot be swapped, removing one asks first', async () => {
        const w = open({ plan: savedByCustomer(), hasProjectionMap: { '1_10': true } })
        expect(w.text()).toContain('Alpha'); expect(w.text()).toContain('Beta')
        expect(w.text()).toContain('Customer cannot be swapped once it has projection data')
        await rm(w)[0].trigger('click')
        expect(body()).toContain('Removing "Alpha"')
        bodyBtn('Yes, Remove').click(); await w.vm.$nextTick()
        await btn(w, 'Save Changes').trigger('click')
        const sent = calls[0].data.selected_customers
        expect(sent.map((r) => r.customer_id)).toEqual([2])
    })

    test('by customer: a customer without data is removed with no question', async () => {
        const w = open({ plan: savedByCustomer(), hasProjectionMap: { '1_10': true } })
        await rm(w)[1].trigger('click')
        expect(body()).not.toContain('Delete Projection Data?')
        await btn(w, 'Save Changes').trigger('click')
        expect(calls[0].data.selected_customers.map((r) => r.customer_id)).toEqual([1])
    })

    test('ids saved as text come back as numbers', async () => {
        const w = open({ plan: savedByCustomer() })
        await btn(w, 'Save Changes').trigger('click')
        expect(calls[0].data.selected_customers[0]).toEqual({ customer_id: 1, service_item_ids: [10, 11] })
        expect(calls[0].data.new_customer_service_item_ids).toEqual([12])
    })
})
