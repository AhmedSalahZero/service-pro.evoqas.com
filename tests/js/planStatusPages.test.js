// ══════════════════════════════════════════════════════════════════
//  planStatusPages.test.js
//
//  The two "what is left to plan" pages, clicked:
//   - Customer status (by-customer plans): expand / collapse, planned dots,
//     Start Planning vs Edit Projection, new-customer slots, progress
//   - Service item status (by-service plans): rows, links, progress
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('@/Components/Study/PlanNav.vue', () => ({ default: { template: '<nav class="plannav" />' } }))

import CustomerStatus from '../../resources/js/Pages/FinancialPlan/CustomerStatus.vue'
import ServiceItemStatus from '../../resources/js/Pages/FinancialPlan/ServiceItemStatus.vue'
import { route } from './_pageHelpers.js'

const company = { id: 7, name: 'Acme' }
const plan = { id: 9, name: 'Plan 2026', new_customer_count: 2 }
let wrappers = []
function open(C, props) {
    globalThis.route = route
    const w = mount(C, { props: { company, plan, ...props }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w); return w
}
const hrefs = (w) => w.findAll('a').map((a) => a.attributes('href'))
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

describe('Customer status page', () => {
    const customers = () => [
        { customer_id: 1, customer_name: 'Alpha', sector: 'Banking', all_planned: true,
          service_items: [{ service_item_id: 10, service_item_name: 'Audit', has_projection: true }] },
        { customer_id: 2, customer_name: 'Beta', sector: null, all_planned: false,
          service_items: [{ service_item_id: 10, service_item_name: 'Audit', has_projection: true }, { service_item_id: 11, service_item_name: 'Tax', has_projection: false }] },
    ]
    const slots = () => [{ slot: 1, label: 'New Customer 1', has_projection: false }, { slot: 2, label: 'New Customer 2', has_projection: true }]
    const page = () => open(CustomerStatus, { customers: customers(), newCustomerSlots: slots() })

    test('header names the company, plan and mode', () => {
        const t = page().text()
        expect(t).toContain('Acme · Plan 2026 · Customer Planning Status')
    })

    test('progress counts customer × item pairs plus new-customer slots', () => {
        // pairs: 1 + 2 = 3, slots 2 → total 5 ; planned: 1 + 1 + 1 slot = 3 → 60%
        const t = page().text()
        expect(t).toContain('3 / 5')
        expect(t).toContain('60%')
        expect(t).toContain('3 of 5 pairs have projections entered.')
        expect(t).not.toContain('All projections complete')
    })

    test('buttons say Edit Projection when fully planned, Start Planning otherwise', () => {
        const w = page()
        const links = w.findAll('a').filter((a) => a.attributes('href').includes('/projection/'))
        const by = (h) => links.find((a) => a.attributes('href') === h).text()
        expect(by('/companies/7/plans/9/projection/customer/1')).toBe('Edit Projection')
        expect(by('/companies/7/plans/9/projection/customer/2')).toBe('Start Planning')
        expect(by('/companies/7/plans/9/projection/new-customer/1')).toBe('Start Planning')
        expect(by('/companies/7/plans/9/projection/new-customer/2')).toBe('Edit Projection')
    })

    test('customer rows show sector, item count and N / M done', () => {
        const t = page().text()
        expect(t).toContain('Alpha'); expect(t).toContain('· Banking')
        expect(t).toContain('1 service item')
        expect(t).toContain('2 service items')
        expect(t).toContain('1 / 2 Done')
    })

    test('unplanned customers start expanded, finished ones collapsed; click toggles', async () => {
        const w = page()
        const row = (name) => w.findAll('div').find((d) => d.text().startsWith(name) && d.classes().includes('cursor-pointer'))
        // Beta is open: its item names appear in a list (Tax appears only there + dots' title)
        expect(w.text()).toContain('Tax')
        expect(w.text().split('Audit').length - 1).toBeGreaterThanOrEqual(1)
        const alpha = row('Alpha')
        expect(alpha).toBeTruthy()
        const before = w.text().split('Audit').length
        await alpha.trigger('click')
        expect(w.text().split('Audit').length).toBeGreaterThan(before)
        await alpha.trigger('click')
        expect(w.text().split('Audit').length).toBe(before)
    })

    test('Expand All opens every customer, Collapse All closes them', async () => {
        const w = page()
        const count = () => w.text().split('Audit').length - 1
        const b = (t) => w.findAll('button').find((x) => x.text().includes(t))
        await b('Expand All').trigger('click'); const open = count()
        await b('Collapse All').trigger('click'); const shut = count()
        expect(open).toBeGreaterThan(shut)
        await b('Expand All').trigger('click'); expect(count()).toBe(open)
    })

    test('new-customer slots show label and position', () => {
        const t = page().text()
        expect(t).toContain('New Customer 1')
        expect(t).toContain('Slot 1 of 2')
        expect(t).toContain('Slot 2 of 2')
    })

    test('Other Revenues links exist; Back link goes to the plans list', () => {
        const h = hrefs(page())
        expect(h.filter((x) => x === '/companies/7/plans/9/other-revenues').length).toBe(2)
        expect(h).toContain('/company.plans.index/7')
    })

    test('everything planned → complete message and All Done link', () => {
        const done = [{ customer_id: 1, customer_name: 'Alpha', all_planned: true, service_items: [{ service_item_id: 1, service_item_name: 'Audit', has_projection: true }] }]
        const w = open(CustomerStatus, { customers: done, newCustomerSlots: [{ slot: 1, label: 'N1', has_projection: true }] })
        expect(w.text()).toContain('All projections complete')
        expect(w.text()).toContain('All Done — Back to Plans')
        expect(w.text()).toContain('100%')
    })

    test('no customers and no new slots → empty message, no progress sentence', () => {
        const w = open(CustomerStatus, { customers: [], newCustomerSlots: [], plan: { ...plan, new_customer_count: 0 } })
        expect(w.text()).toContain('No')
        expect(w.text()).not.toContain('pairs have projections')
        expect(w.text()).toContain('0%')
    })
})

describe('Service item status page', () => {
    const items = () => [
        { service_item_id: 10, service_item_name: 'Audit', service_category_name: 'Assurance', business_unit: 'Cairo', has_projection: true },
        { service_item_id: 11, service_item_name: 'Tax', service_category_name: null, business_unit: null, has_projection: false },
    ]
    const page = (list = items()) => open(ServiceItemStatus, { serviceItems: list })

    test('rows show name, category and business unit; blanks show a dash', () => {
        const t = page().text()
        expect(t).toContain('Audit'); expect(t).toContain('Assurance'); expect(t).toContain('Cairo')
        expect(t).toContain('Tax')
        expect(t.split('—').length - 1).toBeGreaterThanOrEqual(2)
    })

    test('progress and the footer sentence', () => {
        const t = page().text()
        expect(t).toContain('1 / 2'); expect(t).toContain('50%')
        expect(t).toContain('1 of 2 service items have projections entered.')
        expect(t).not.toContain('All projections complete')
    })

    test('button label and link per item', () => {
        const w = page()
        const a = (id) => w.findAll('a').find((x) => x.attributes('href') === `/companies/7/plans/9/projection/service-item/${id}`)
        expect(a(10).text()).toBe('Edit Projection')
        expect(a(11).text()).toBe('Start Planning')
    })

    test('status dots carry Planned / Not Yet', () => {
        const w = page()
        expect(w.find('[title=Planned]').exists()).toBe(true)
        expect(w.find('[title="Not Yet"]').exists()).toBe(true)
    })

    test('complete plan shows the success message and Back link', () => {
        const w = page([{ ...items()[0] }])
        expect(w.text()).toContain('All projections complete')
        expect(w.text()).toContain('All Done — Back to Plans')
        expect(w.text()).toContain('100%')
    })

    test('empty list shows the message', () => {
        const w = page([])
        expect(w.text()).toContain('No service items found in this plan')
        expect(w.text()).toContain('0%')
    })

    test('Other Revenues button appears in header and footer', () => {
        expect(hrefs(page()).filter((x) => x === '/companies/7/plans/9/other-revenues').length).toBe(2)
    })
})
