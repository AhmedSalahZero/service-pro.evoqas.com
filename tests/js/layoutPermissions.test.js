// ══════════════════════════════════════════════════════════════════
//  layoutPermissions.test.js
//
//  The main layout (menu + sidebar) used by every signed-in page.
//  What a person SEES in the menu depends on three things, so each is
//  checked here by mounting the real layout:
//   1. the modules the company has switched on
//   2. the role's View permission for each feature (Permissions screen)
//   3. the role itself (Users / Permissions links are Company Admin only)
//  Plus the message box: a saved / refused message shows, then goes away.
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import i18n from '../../resources/js/i18n/index.js'

const pageProps = vi.hoisted(() => ({ value: {} }))

// the subscription warning asks the server for its status; answer "nothing to warn about"
vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: { remaining_days: 365, is_expired: false } })) } }))

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: () => {}, post: () => {}, visit: () => {}, on: () => () => {} },
    usePage: () => ({ props: pageProps.value }),
}))

import Layout from '../../resources/js/Layouts/AuthenticatedLayout.vue'

// route('name', id) -> '/name/id' ; route() -> { current: () => false }
const route = (name, p) => (name === undefined ? { current: () => false } : p === undefined ? `/${name}` : `/${name}/${p}`)

const ALL_MODULES = ['contract_analysis', 'sales_analysis', 'expenses_analysis', 'profitability',
    'financial_studies', 'projects_tasks', 'statistica', 'loan_calculator', 'customer_rating']

const ALL_ON = Object.fromEntries(['contracts', 'sales', 'expenses', 'profitability', 'plans', 'projects',
    'statistica', 'customer_credit', 'loan_calculator', 'settings'].map((f) => [f, { view: true, create: true, edit: true, delete: true }]))

function setPage({ role = 'company_admin', superAdmin = false, modules = ALL_MODULES, permissions = null, flash = {} } = {}) {
    pageProps.value = {
        auth: { user: { id: 1, name: 'Test User', email: 't@x.test', role, company_id: superAdmin ? null : 5, is_super_admin: superAdmin, permissions }, permissions },
        activeCompany: { id: 5, name: 'Acme', enabled_modules: modules },
        flash,
    }
}

function open() {
    globalThis.route = route
    return mount(Layout, {
        slots: { default: '<p>page body</p>' },
        global: { plugins: [i18n, createPinia()], mocks: { route }, stubs: { Dropdown: true, DropdownLink: true } },
    })
}

/** Texts of every link in the left sidebar. */
const sidebar = (w) => w.find('aside').findAll('a').map((a) => a.text())
/** Texts of every link in the top bar. */
const topbar = (w) => w.find('nav').findAll('a').map((a) => a.text())

beforeEach(() => {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, json: async () => ({ count: 0 }) })))
    window.history.pushState({}, '', '/dashboard')
})
afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals() })

describe('the sidebar follows the switched-on modules', () => {
    test('a company with every module shows every feature', () => {
        setPage()
        const s = sidebar(open())
        for (const label of ['Contract Analysis', 'Sales Analysis', 'Expenses Analysis', 'Profitability',
            'Financial Annual Plans', 'Projects & Tasks', 'Statistica', 'Loan Calculator', 'Customer Appraisal', 'Settings']) {
            expect(s, label).toContain(label)
        }
    })

    test('a module the company has not switched on is not in the menu', () => {
        setPage({ modules: ['sales_analysis', 'statistica'] })
        const s = sidebar(open())
        expect(s).toContain('Sales Analysis')
        expect(s).toContain('Statistica')
        for (const gone of ['Contract Analysis', 'Expenses Analysis', 'Profitability', 'Financial Annual Plans', 'Loan Calculator', 'Customer Appraisal']) {
            expect(s, gone).not.toContain(gone)
        }
    })
})

describe('the sidebar follows the role permissions', () => {
    test('View switched off hides that feature, even though the module is on', () => {
        setPage({ role: 'analyst', permissions: { ...ALL_ON, statistica: { view: false, create: false, edit: false, delete: false } } })
        const s = sidebar(open())
        expect(s).not.toContain('Statistica')
        expect(s).toContain('Sales Analysis')
    })

    test('each feature is tied to its own permission', () => {
        const pairs = { contracts: 'Contract Analysis', sales: 'Sales Analysis', expenses: 'Expenses Analysis',
            profitability: 'Profitability', plans: 'Financial Annual Plans', projects: 'Projects & Tasks',
            statistica: 'Statistica', loan_calculator: 'Loan Calculator', customer_credit: 'Customer Appraisal' }
        for (const [feature, label] of Object.entries(pairs)) {
            setPage({ role: 'viewer', permissions: { ...ALL_ON, [feature]: { view: false, create: false, edit: false, delete: false } } })
            const s = sidebar(open())
            expect(s, `${feature} off`).not.toContain(label)
            // every other feature is still there
            expect(s.length, `${feature} off keeps the rest`).toBeGreaterThanOrEqual(Object.keys(pairs).length)
        }
    })

    test('Settings shows only with the Settings View permission', () => {
        setPage({ role: 'viewer', permissions: { ...ALL_ON, settings: { view: false, create: false, edit: false, delete: false } } })
        expect(sidebar(open())).not.toContain('Settings')
        setPage({ role: 'viewer', permissions: ALL_ON })
        expect(sidebar(open())).toContain('Settings')
    })

    test('Company Admin (no permission table) sees everything', () => {
        setPage({ role: 'company_admin', permissions: null })
        expect(sidebar(open())).toEqual(expect.arrayContaining(['Statistica', 'Settings', 'Loan Calculator']))
    })
})

describe('Users and Permissions links', () => {
    test('Company Admin sees both and Permissions opens the right company', () => {
        setPage({ role: 'company_admin' })
        const w = open()
        expect(topbar(w)).toEqual(expect.arrayContaining(['Users', 'Permissions']))
        const link = w.find('nav').findAll('a').find((a) => a.text() === 'Permissions')
        expect(link.attributes('href')).toBe('/company.permissions.index/5')
    })

    test.each(['manager', 'sales_manager', 'analyst', 'viewer'])('%s sees neither', (role) => {
        setPage({ role, permissions: ALL_ON })
        const t = topbar(open())
        expect(t).not.toContain('Users')
        expect(t).not.toContain('Permissions')
    })

    test('a Super Admin outside any company sees Users but not Permissions', () => {
        setPage({ role: 'company_admin', superAdmin: true })
        const t = topbar(open())
        expect(t).toContain('Users')
        expect(t).not.toContain('Permissions')
    })

    test('a Super Admin inside a company address also sees Permissions for that company', () => {
        window.history.pushState({}, '', '/companies/9/permissions')
        setPage({ role: 'company_admin', superAdmin: true })
        const w = open()
        const link = w.find('nav').findAll('a').find((a) => a.text() === 'Permissions')
        expect(link.attributes('href')).toBe('/company.permissions.index/9')
    })
})

describe('the message box', () => {
    test('a saved message shows in green and goes away by itself', async () => {
        vi.useFakeTimers()
        setPage({ flash: { success: 'Analyst permissions saved.' } })
        const w = open()
        await w.vm.$nextTick()
        expect(w.text()).toContain('Analyst permissions saved.')
        vi.advanceTimersByTime(4600)
        await w.vm.$nextTick()
        expect(w.text()).not.toContain('Analyst permissions saved.')
    })

    test('an error message shows in red', async () => {
        setPage({ flash: { error: 'Something went wrong' } })
        const w = open()
        await w.vm.$nextTick()
        const box = w.findAll('div').find((d) => d.text() === 'Something went wrong')
        expect(box.attributes('style')).toContain('rgb(127, 29, 29)')
    })

    test('a refused action (403) raised by the app shows the message', async () => {
        setPage()
        const w = open()
        window.dispatchEvent(new CustomEvent('fv-toast', { detail: { type: 'error', text: 'Your role is not allowed to do this.' } }))
        await w.vm.$nextTick()
        expect(w.text()).toContain('Your role is not allowed to do this.')
    })

    test('no message shows when there is none', () => {
        setPage()
        expect(open().text()).not.toContain('not allowed')
    })
})
