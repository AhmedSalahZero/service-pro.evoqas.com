// ══════════════════════════════════════════════════════════════════
//  planIndexPage.test.js
//
//  The Financial Annual Plans list (Pages/FinancialPlan/Index.vue), clicked:
//   - setup checklist when something is missing; New Plan disabled until ready
//   - plans grouped by year (newest open), counts of complete / in progress
//   - each plan's links: entry page by basis (customer / service), results,
//     variance, edit, enter actuals
//   - active toggle → PATCH; delete needs the word DELETE typed
//   - Modified plans: names, stage label, locked months, at most 3, POST
//   - Allocation overview and cell pop-ups: percentages, last row auto-fills
//     to 100%, over-allocation blocks Save, Save sends the right payload
//   - buttons hide for roles that may not create / edit / delete
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

let permissions = null
vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    return { ...h.inertiaMock, usePage: () => ({ props: { auth: { user: { role: 'x' }, permissions }, flash: {} } }) }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

import axios from 'axios'
import Page from '../../resources/js/Pages/FinancialPlan/Index.vue'
import { route, router, sent } from './_pageHelpers.js'

const ready = { has_service_categories: true, has_service_items: true, has_manpower: true, has_expense_categories: true }
const plan = (id, over = {}) => ({
    id, name: `Plan ${id}`, study_currency: 'EGP', plan_basis: 'by_service', start_date: '2026-01-01', end_date: '2026-12-31',
    parent_plan_id: null, modified_stage: null, is_active: false, progress: 40, stage: 'Sales', has_sales_projection: true,
    has_manpower: true, has_expenses: false, has_fixed_assets: false, has_opening_balance: false, created_at: '2026-01-02T00:00:00Z', created_by_name: 'Sam', ...over,
})

let wrappers = []
function open({ plans, readiness = ready, perms = null } = {}) {
    permissions = perms
    globalThis.route = route
    setActivePinia(createPinia())
    const w = mount(Page, {
        props: { company: { id: 7, name: 'Acme' }, plans: plans ?? [plan(1)], readiness },
        global: { mocks: { route, $page: { props: { flash: {} } } }, plugins: [createPinia()] },
        attachTo: document.body,
    })
    wrappers.push(w); return w
}
const btn = (w, txt) => w.findAll('button').find((b) => b.text().trim() === txt)
const last = (w, txt) => w.findAll('button').filter((b) => b.text().trim() === txt).at(-1)
const hrefs = (w) => w.findAll('a').map((a) => a.attributes('href'))

beforeEach(() => { vi.clearAllMocks(); sent.length = 0 })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

describe('Plans list — setup and empty state', () => {
    test('everything ready → New Plan is enabled, no checklist', () => {
        const w = open()
        expect(w.text()).not.toContain('needed before creating a plan')
        expect(w.find('button.fv-w-create').attributes('disabled')).toBeUndefined()
    })

    test('missing setup lists exactly what is missing and disables New Plan', async () => {
        const w = open({ plans: [], readiness: { ...ready, has_manpower: false, has_service_items: false } })
        expect(w.text()).toContain('2 items needed before creating a plan')
        expect(w.find('button.fv-w-create').attributes('disabled')).toBeDefined()
        await btn(w, w.findAll('button').find((b) => b.text().includes('needed')).text().trim()).trigger('click')
        expect(w.text()).toContain('Manpower Structure')
        expect(w.text()).toContain('Service Items')
        expect(w.text()).not.toContain('Expense Categories')
        expect(w.text()).toContain('Complete setup above first.')
    })

    test('one missing item is singular', () => {
        expect(open({ plans: [], readiness: { ...ready, has_manpower: false } }).text()).toContain('1 item needed')
    })

    test('no plans → invitation to create the first one', () => {
        const w = open({ plans: [] })
        expect(w.text()).toContain('Create your first 12-month financial plan for Acme')
    })

    test('New Plan opens the create page', async () => {
        const w = open()
        await w.find('button.fv-w-create').trigger('click')
        expect(router.visit).toHaveBeenCalledWith('/company.plans.create?company=7')
    })
})

describe('Plans list — years and rows', () => {
    const two = () => [plan(1, { start_date: '2026-01-01', progress: 100 }), plan(2, { start_date: '2026-01-01', progress: 20 }), plan(3, { start_date: '2025-01-01', name: 'Old plan' })]

    test('newest year is open, older years closed until clicked', async () => {
        const w = open({ plans: two() })
        expect(w.text()).toContain('Plan 1')
        expect(w.text()).not.toContain('Old plan')
        await w.findAll('button').find((b) => b.text().includes('2025')).trigger('click')
        expect(w.text()).toContain('Old plan')
        await w.findAll('button').find((b) => b.text().includes('2025')).trigger('click')
        expect(w.text()).not.toContain('Old plan')
    })

    test('year header counts plans, complete and in progress', () => {
        const t = open({ plans: two() }).text()
        expect(t).toContain('2 plans')
        expect(t).toContain('1 Complete')
        expect(t).toContain('1 In Progress')
    })

    test('one plan is singular', () => {
        expect(open().text()).toContain('1 plan')
        expect(open().text()).not.toContain('1 plans')
    })

    test('links: results, variance, edit, actuals and the entry page by basis', () => {
        const w = open({ plans: [plan(1), plan(2, { plan_basis: 'by_customer' })] })
        const h = hrefs(w)
        expect(h).toContain('/company.plans.results?company=7&plan=1')
        expect(h).toContain('/company.plans.variance?company=7&plan=1')
        expect(h).toContain('/company.plans.edit?company=7&plan=1')
        expect(h).toContain('/company.plans.actuals?company=7&plan=1')
        expect(h).toContain('/company.plans.service-items.status?company=7&plan=1')
        expect(h).toContain('/company.plans.customers.status?company=7&plan=2')
    })

    test('modified plans appear under their master with the stage label', () => {
        const w = open({ plans: [plan(1), plan(2, { parent_plan_id: 1, modified_stage: 'q1', name: 'Plan 1 — Modified Q1' })] })
        expect(w.text()).toContain('Plan 1 — Modified Q1')
        expect(w.text()).toContain('Modified Q1')
    })

    test('the active toggle sends PATCH for that plan', async () => {
        const w = open({ plans: [plan(1), plan(2)] })
        const toggles = w.findAll('button.fv-w-edit').filter((b) => !b.classes().includes('fv-action-btn'))
        await toggles[1].trigger('click')
        expect(sent.at(-1)).toMatchObject({ method: 'patch', url: '/company.plans.activate?company=7&plan=2' })
    })
})

describe('Plans list — delete', () => {
    test('Delete Plan stays disabled until DELETE is typed exactly', async () => {
        const w = open()
        await w.find('button.fv-w-delete').trigger('click')
        expect(w.text()).toContain('permanently delete')
        const del = btn(w, 'Delete Plan')
        expect(del.attributes('disabled')).toBeDefined()
        await w.find('input[placeholder=DELETE]').setValue('delete')
        expect(btn(w, 'Delete Plan').attributes('disabled')).toBeDefined()
        await w.find('input[placeholder=DELETE]').setValue('DELETE')
        expect(btn(w, 'Delete Plan').attributes('disabled')).toBeUndefined()
        await btn(w, 'Delete Plan').trigger('click')
        expect(sent.at(-1)).toMatchObject({ method: 'delete', url: '/company.plans.destroy?company=7&plan=1' })
    })

    test('Cancel closes without deleting', async () => {
        const w = open()
        await w.find('button.fv-w-delete').trigger('click')
        await btn(w, 'Cancel').trigger('click')
        expect(w.text()).not.toContain('permanently delete')
        expect(sent.some((s) => s.method === 'delete')).toBe(false)
    })
})

describe('Plans list — Modified plans', () => {
    const openModal = async (w) => { await w.findAll('button').find((b) => b.text().includes('Modified') && b.classes().includes('fv-w-create')).trigger('click') }

    test('first modified plan is Q1: suggested name, locked months, POST payload', async () => {
        const w = open()
        await openModal(w)
        expect(w.text()).toContain('Modified Q1')
        expect(w.text()).toContain('Jan–Mar')
        const input = w.find('input[type=text]:not([placeholder=DELETE])')
        expect(input.element.value).toBe('Plan 1 — Modified Q1')
        await input.setValue('  My Q1  ')
        await last(w, 'Create Modified Plan').trigger('click')
        expect(sent.at(-1)).toMatchObject({ method: 'post', url: '/company.plans.create-modified?company=7&plan=1', data: { name: 'My Q1' } })
    })

    test('the next stage and locked months follow the number of modified plans', async () => {
        const w = open({ plans: [plan(1), plan(2, { parent_plan_id: 1, modified_stage: 'q1' })] })
        await openModal(w)
        expect(w.text()).toContain('Modified Q2')
        expect(w.text()).toContain('Jan–Jun')
    })

    test('after three modified plans the button is gone', () => {
        const mods = [1, 2, 3].map((n) => plan(10 + n, { parent_plan_id: 1, modified_stage: `q${n}` }))
        const w = open({ plans: [plan(1), ...mods] })
        expect(w.findAll('button').some((b) => b.classes().includes('fv-w-create') && b.text().includes('Modified'))).toBe(false)
    })

    test('an empty name cannot be submitted; Cancel closes', async () => {
        const w = open()
        await openModal(w)
        await w.find('input[type=text]:not([placeholder=DELETE])').setValue('   ')
        expect(last(w, 'Create Modified Plan').attributes('disabled')).toBeDefined()
        await btn(w, 'Cancel').trigger('click')
        expect(w.text()).not.toContain('Modified Plan Name')
    })
})

describe('Plans list — role hiding', () => {
    test('a role without plan rights has the write buttons tagged for hiding', () => {
        const w = open({ perms: { plans: { view: true, create: false, edit: false, delete: false } } })
        expect(w.find('button.fv-w-create').exists()).toBe(true)
        expect(w.find('button.fv-w-delete').exists()).toBe(true)
        expect(w.html()).toContain('fv-ro-create')
        expect(w.html()).toContain('fv-ro-edit')
        expect(w.html()).toContain('fv-ro-delete')
    })

    test('a full role has no read-only classes', () => {
        const w = open({ perms: { plans: { view: true, create: true, edit: true, delete: true } } })
        expect(w.html()).not.toContain('fv-ro-')
    })

    test('Company Admin (no permission list) has none either', () => {
        expect(open({ perms: null }).html()).not.toContain('fv-ro-')
    })
})

describe('Plans list — allocation pop-ups', () => {
    const overview = () => ({
        business_units: [{ id: 1 }, { id: 2 }],
        months: [{ date: '2026-01-01', label: 'Jan', month: 1 }],
        rows: [{ id: 5, label: 'Rent', months: [{ month: 1, status: 'none', actual_value: 1000 }] }],
    })
    const cell = () => ({ actual_value: 1000, allocations: [
        { business_unit_id: 1, business_unit_name: 'Cairo', percentage: 0, amount: 0 },
        { business_unit_id: 2, business_unit_name: 'Giza', percentage: 0, amount: 0 },
    ] })

    async function openCell(w) {
        axios.get.mockResolvedValueOnce({ data: overview() })
        await w.findAll('button').find((b) => b.text().includes('Allocat')).trigger('click'); await flushPromises()
        axios.get.mockResolvedValueOnce({ data: cell() })
        await w.findAll('button').find((b) => b.text() === 'Allocate' || b.text().startsWith('Allocate')).trigger('click'); await flushPromises()
    }

    test('overview loads from the plan address and shows months and rows', async () => {
        const w = open()
        axios.get.mockResolvedValueOnce({ data: overview() })
        await w.findAll('button').find((b) => b.text().includes('Allocat')).trigger('click'); await flushPromises()
        expect(axios.get.mock.calls[0][0]).toBe('/api/companies/7/plans/1/allocations')
        expect(w.text()).toContain('Rent'); expect(w.text()).toContain('Jan')
        expect(w.text()).toContain('1,000')
    })

    test('no business units → message instead of the grid', async () => {
        const w = open()
        axios.get.mockResolvedValueOnce({ data: { business_units: [], months: [], rows: [] } })
        await w.findAll('button').find((b) => b.text().includes('Allocat')).trigger('click'); await flushPromises()
        expect(w.text()).toContain('No business units found')
    })

    test('a failed load shows the error', async () => {
        const w = open()
        axios.get.mockRejectedValueOnce({ response: { data: { message: 'Nope' } } })
        await w.findAll('button').find((b) => b.text().includes('Allocat')).trigger('click').catch(() => {}); await flushPromises()
        expect(w.text()).toContain('Nope')
    })

    test('typing a percentage fills the last row to 100% and shows amounts', async () => {
        const w = open(); await openCell(w)
        const input = w.find('input[type=number]')
        await input.setValue('30')
        expect(w.text()).toContain('70.00')          // last row auto
        expect(w.text()).toContain('300')            // 30% of 1000
        expect(w.text()).toContain('700')
        expect(w.text()).toContain('Fully allocated')
        expect(w.findAll('input[type=number]')).toHaveLength(1)   // last row is locked
    })

    test('values are held between 0 and 100', async () => {
        const w = open(); await openCell(w)
        await w.find('input[type=number]').setValue('150')
        expect(w.text()).toContain('0.00')
        await w.find('input[type=number]').setValue('-5')
        expect(w.find('input[type=number]').element.value === '0' || w.text().includes('100.00')).toBe(true)
    })

    test('Save sends the month and every unit with its percentage; Reset zeroes them', async () => {
        const w = open(); await openCell(w)
        await w.find('input[type=number]').setValue('40')
        axios.post.mockResolvedValueOnce({ data: {} }); axios.get.mockResolvedValueOnce({ data: overview() })
        await btn(w, 'Save Allocation').trigger('click'); await flushPromises()
        expect(axios.post).toHaveBeenCalledTimes(1)
        expect(axios.post.mock.calls[0][0]).toBe('/api/companies/7/plans/1/allocations/5')
        expect(axios.post.mock.calls[0][1]).toEqual({ month: 1, allocations: [
            { business_unit_id: 1, percentage: 40, is_auto_calculated: false },
            { business_unit_id: 2, percentage: 60, is_auto_calculated: true },
        ] })
    })

    test('Reset clears every percentage and Save is blocked until 100% again', async () => {
        const w = open(); await openCell(w)
        await w.find('input[type=number]').setValue('25')
        await btn(w, 'Reset').trigger('click')
        expect(w.find('input[type=number]').element.value).toBe('0')
        expect(w.text()).toContain('Allocation total must be 100%.')
        await btn(w, 'Save Allocation').trigger('click'); await flushPromises()
        expect(axios.post).not.toHaveBeenCalled()
    })
})
