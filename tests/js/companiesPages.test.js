// ══════════════════════════════════════════════════════════════════
//  companiesPages.test.js
//
//  Super-admin company management:
//   - Companies/Index  : cards, counts, search, status and subscription
//                        filters, remaining-time wording, delete with asking
//   - Companies/Show   : profile header, details, stats, modules, structure,
//                        users, notes, delete with asking
//   - Companies/Create : starting values, goes to the store address
//   - Companies/Edit   : values come from the company, goes to the update address
//  (The big shared form box, CompanyForm, is replaced by a small stand-in here;
//   these tests check what each PAGE gives it and does with its answer.)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, reactive } from 'vue'

const calls = []
vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    return {
        ...h.inertiaMock,
        useForm: (init) => {
            const f = reactive({ ...JSON.parse(JSON.stringify(init)), errors: globalThis.__errors ?? {}, processing: false })
            f.post = (url) => calls.push({ method: 'post', url, data: JSON.parse(JSON.stringify(f)) })
            f.put = (url) => calls.push({ method: 'put', url, data: JSON.parse(JSON.stringify(f)) })
            return f
        },
    }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('../../resources/js/Pages/Companies/CompanyForm.vue', async () => {
    const { defineComponent: dc } = await import('vue')
    return {
        default: dc({
            name: 'CompanyFormStub',
            props: ['form', 'errors', 'parents', 'modules', 'processing', 'submitLabel'],
            emits: ['submit'],
            template: '<div class="company-form"><button class="go" @click="$emit(\'submit\')">{{ submitLabel }}</button></div>',
        }),
    }
})

import Index from '../../resources/js/Pages/Companies/Index.vue'
import Show from '../../resources/js/Pages/Companies/Show.vue'
import Create from '../../resources/js/Pages/Companies/Create.vue'
import Edit from '../../resources/js/Pages/Companies/Edit.vue'
import { route, router, sent } from './_pageHelpers.js'

let wrappers = []
function mountPage(C, props, flash) {
    globalThis.route = route
    const w = mount(C, {
        props,
        global: { mocks: { route, $page: { props: { flash: flash ?? {} } } } },
        attachTo: document.body,
    })
    wrappers.push(w)
    return w
}
beforeEach(() => { calls.length = 0; sent.length = 0; globalThis.__errors = {} })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; delete globalThis.__errors })

const norm = (t) => t.replace(/\s+/g, ' ').trim()
const btn = (w, text) => w.findAll('button').find((b) => norm(b.text()) === text)

const companies = () => [
    { id: 1, name: 'Acme Consulting', trade_name: 'Acme', is_active: true, legal_structure: 'LLC', country: 'Egypt', city: 'Cairo', currency: 'EGP', tax_type: 'zakat',
      subscription_end_date: '2027-01-31', remaining_days: 200, is_expired: false, is_expiring_soon: false, enabled_modules: ['a', 'b', 'c'], users_count: 5, parent: null },
    { id: 2, name: 'Beta Services', trade_name: null, is_active: false, legal_structure: null, country: 'UAE', city: null, currency: 'AED', tax_type: 'corporate_income_tax',
      subscription_end_date: '2026-01-01', remaining_days: -5, is_expired: true, is_expiring_soon: false, enabled_modules: [], users_count: 0, parent: { name: 'Acme Consulting' } },
    { id: 3, name: 'Gamma', trade_name: 'Gamma Group', is_active: true, legal_structure: null, country: null, city: null, currency: null, tax_type: null,
      subscription_end_date: null, remaining_days: null, is_expired: false, is_expiring_soon: false, enabled_modules: undefined, users_count: undefined, parent: null },
    { id: 4, name: 'Delta Works', trade_name: null, is_active: true, legal_structure: null, country: null, city: null, currency: null, tax_type: null,
      subscription_end_date: '2026-12-20', remaining_days: 12, is_expired: false, is_expiring_soon: true, enabled_modules: [], users_count: 2, parent: null },
]
const cards = (w) => w.findAll('.fv-company-card')
const cardNames = (w) => cards(w).map((c) => c.find('h3').text())

// ══════════════════════════════════════════════════════════════════
describe('Companies list', () => {
    const open = (o = {}, flash) => mountPage(Index, { companies: companies(), ...o }, flash)

    test('heading, count and one card per company', () => {
        const w = open()
        expect(w.text()).toContain('Companies')
        expect(w.text()).toContain('4 companies registered')
        expect(cardNames(w)).toEqual(['Acme Consulting', 'Beta Services', 'Gamma', 'Delta Works'])
    })

    test('one company is written in the singular', () => {
        const w = open({ companies: [companies()[0]] })
        expect(w.text()).toContain('1 company registered')
    })

    test('the New Company link goes to the create address', () => {
        const w = open()
        const link = w.findAll('a').find((a) => norm(a.text()) === 'New Company')
        expect(link.attributes('href')).toBe('/companies.create')
    })

    test('initials come from the first two words', () => {
        const w = open()
        expect(cards(w).map((c) => c.find('.fv-avatar').text())).toEqual(['AC', 'BS', 'G', 'DW'])
    })

    test('trade name shows only when there is one', () => {
        const w = open()
        expect(cards(w)[0].text()).toContain('Acme')
        expect(cards(w)[2].text()).toContain('Gamma Group')
        expect(cards(w)[1].findAll('p.text-xs.truncate')).toHaveLength(0)
    })

    test('Active / Inactive badge follows the company', () => {
        const w = open()
        expect(cards(w)[0].find('.fv-badge').text()).toBe('Active')
        expect(cards(w)[0].find('.fv-badge').classes()).toContain('fv-badge-active')
        expect(cards(w)[1].find('.fv-badge').text()).toBe('Inactive')
        expect(cards(w)[1].find('.fv-badge').classes()).toContain('fv-badge-inactive')
    })

    test('location shows "city, country" or just the country', () => {
        const w = open()
        expect(norm(cards(w)[0].text())).toContain('Cairo, Egypt')
        expect(norm(cards(w)[1].text())).toContain('UAE')
        expect(norm(cards(w)[1].text())).not.toContain(', UAE')
    })

    test('tax tag says Zakat or Corp. Tax and is left out when not set', () => {
        const w = open()
        expect(cards(w)[0].find('.fv-tag-gold').text()).toBe('Zakat')
        expect(cards(w)[1].find('.fv-tag-gold').text()).toBe('Corp. Tax')
        expect(cards(w)[2].find('.fv-tag-gold').exists()).toBe(false)
    })

    test('subscription end date, or "Not set"', () => {
        const w = open()
        expect(norm(cards(w)[0].text())).toContain('2027-01-31')
        expect(norm(cards(w)[2].text())).toContain('Not set')
    })

    test('remaining time: months when far away, days when close, Expired when past, Not set when empty', () => {
        const w = open()
        const remaining = (i) => cards(w)[i].findAll('.text-xs .flex.items-center.justify-between')[1].findAll('span')[1].text()
        expect(remaining(0)).toBe('7 months')      // 200 days / 30, rounded up
        expect(remaining(1)).toBe('Expired')
        expect(remaining(2)).toBe('Not set')
        expect(remaining(3)).toBe('12 days')
    })

    test('exactly one day is singular, and the warning limit itself still counts as days', () => {
        const w = open({ companies: [
            { ...companies()[0], remaining_days: 1 },
            { ...companies()[0], id: 9, name: 'Edge', remaining_days: 30 },
            { ...companies()[0], id: 10, name: 'Edge2', remaining_days: 31 },
        ] })
        const txt = (i) => norm(cards(w)[i].text())
        expect(txt(0)).toContain('1 day')
        expect(txt(0)).not.toContain('1 days')
        expect(txt(1)).toContain('30 days')
        expect(txt(2)).toContain('2 months')
    })

    test('the warning days and days-per-month settings are respected', () => {
        const w = open({ warningDays: 10, displayDaysPerMonth: 20, companies: [{ ...companies()[0], remaining_days: 25 }] })
        expect(norm(w.text())).toContain('2 months') // 25 > 10 warning, ceil(25/20)
    })

    test('remaining time is red when close or expired and green when comfortable', () => {
        const w = open()
        const span = (i) => cards(w)[i].findAll('.text-xs .flex.items-center.justify-between')[1].findAll('span')[1]
        expect(span(0).classes()).toContain('text-emerald-400')
        expect(span(1).classes()).toContain('text-red-400')
        expect(span(3).classes()).toContain('text-red-400')
        expect(span(2).classes()).toContain('fv-text-muted')
    })

    test('module bar shows count out of 12 and a matching width; hidden when none', () => {
        const w = open()
        expect(norm(cards(w)[0].text())).toContain('3/12 modules')
        expect(cards(w)[0].find('.fv-module-mini-fill').attributes('style')).toContain('width: 25%')
        expect(cards(w)[1].find('.fv-module-mini-fill').exists()).toBe(false)
        expect(cards(w)[2].find('.fv-module-mini-fill').exists()).toBe(false)
    })

    test('user count (0 when missing) and the parent company', () => {
        const w = open()
        expect(norm(cards(w)[0].text())).toContain('5 users')
        expect(norm(cards(w)[2].text())).toContain('0 users')
        expect(norm(cards(w)[1].text())).toContain('Sub of Acme Consulting')
        expect(norm(cards(w)[0].text())).not.toContain('Sub of')
    })

    test('view and edit links point at that company', () => {
        const w = open()
        const links = cards(w)[0].findAll('a').map((a) => a.attributes('href'))
        expect(links).toContain('/companies.show/1')
        expect(links).toContain('/companies.edit/1')
    })

    test('search matches the name or the trade name, ignoring capitals', async () => {
        const w = open()
        const box = w.find('input[type=text]')
        await box.setValue('beta')
        expect(cardNames(w)).toEqual(['Beta Services'])
        await box.setValue('GAMMA GROUP')
        expect(cardNames(w)).toEqual(['Gamma'])
        await box.setValue('')
        expect(cards(w)).toHaveLength(4)
    })

    test('status filter: active and inactive', async () => {
        const w = open()
        const [status] = w.findAll('select')
        await status.setValue('active')
        expect(cardNames(w)).toEqual(['Acme Consulting', 'Gamma', 'Delta Works'])
        await status.setValue('inactive')
        expect(cardNames(w)).toEqual(['Beta Services'])
        await status.setValue('')
        expect(cards(w)).toHaveLength(4)
    })

    test('subscription filter: expired, expiring soon, active', async () => {
        const w = open()
        const sub = w.findAll('select')[1]
        await sub.setValue('expired')
        expect(cardNames(w)).toEqual(['Beta Services'])
        await sub.setValue('expiring')
        expect(cardNames(w)).toEqual(['Delta Works'])
        await sub.setValue('active')
        expect(cardNames(w)).toEqual(['Acme Consulting', 'Gamma'])
    })

    test('filters combine', async () => {
        const w = open()
        await w.findAll('select')[0].setValue('active')
        await w.findAll('select')[1].setValue('active')
        await w.find('input[type=text]').setValue('acme')
        expect(cardNames(w)).toEqual(['Acme Consulting'])
    })

    test('no companies at all → invitation to create the first one', () => {
        const w = open({ companies: [] })
        expect(w.text()).toContain('No Companies Found')
        expect(w.text()).toContain('Get started by creating your first company.')
        expect(w.text()).toContain('Create First Company')
        expect(w.text()).toContain('0 companies registered')
    })

    test('nothing matches the filters → "adjust" message and no create button', async () => {
        const w = open()
        await w.find('input[type=text]').setValue('zzz')
        expect(w.text()).toContain('No Companies Found')
        expect(w.text()).toContain('Try adjusting your search or filters.')
        expect(w.text()).not.toContain('Create First Company')
    })

    test('success and error messages from the server show', () => {
        const ok = open({}, { success: 'Company saved.' })
        expect(ok.text()).toContain('Company saved.')
        const bad = open({}, { error: 'Something failed.' })
        expect(bad.text()).toContain('Something failed.')
        expect(open().text()).not.toContain('Company saved.')
    })

    test('delete asks first, names the company, and Cancel changes nothing', async () => {
        const w = open()
        await cards(w)[0].find('button[title=Delete]').trigger('click')
        expect(w.text()).toContain('Are you sure you want to delete')
        expect(w.text()).toContain('Acme Consulting')
        await btn(w, 'Cancel').trigger('click')
        expect(w.text()).not.toContain('Are you sure you want to delete')
        expect(sent).toHaveLength(0)
    })

    test('confirming sends a delete for that company only', async () => {
        const w = open()
        await cards(w)[1].find('button[title=Delete]').trigger('click')
        await btn(w, 'Delete Company').trigger('click')
        expect(sent).toHaveLength(1)
        expect(sent[0].method).toBe('delete')
        expect(sent[0].url).toBe('/companies.destroy/2')
    })

    test('the box closes when the request finishes', async () => {
        const w = open()
        await cards(w)[1].find('button[title=Delete]').trigger('click')
        await btn(w, 'Delete Company').trigger('click')
        sent[0].options.onFinish()
        await w.vm.$nextTick()
        expect(w.text()).not.toContain('Are you sure you want to delete')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Company profile', () => {
    const company = () => ({
        id: 7, name: 'Acme Consulting', trade_name: 'Acme', is_active: true, tax_type: 'corporate_income_tax',
        legal_structure: 'LLC', established_year: 2015, currency: 'EGP', fiscal_year_start: 7,
        registration_number: 'CR-123', tax_id: null, country: 'Egypt', city: 'Cairo', phone: null, email: 'info@acme.com', website: null,
        enabled_modules: ['sales_analysis', 'kpis'], notes: 'Line one\nLine two',
        parent: { id: 3, name: 'Acme Holding' },
        subsidiaries: [{ id: 8, name: 'Acme Training', legal_structure: 'LLC', is_active: false }],
        users: [
            { id: 1, name: 'Ahmed Hassan', email: 'ahmed@acme.com', job_title: 'CFO', role: 'company_admin', is_active: true },
            { id: 2, name: 'Mona Ali', email: 'mona@acme.com', job_title: null, role: 'sales_manager', is_active: false },
            { id: 3, name: 'Omar', email: 'omar@acme.com', job_title: null, role: 'custom_role', is_active: true },
        ],
    })
    const modules = { sales_analysis: 'Sales Analysis', kpis: 'KPIs', loan_calculator: 'Loan Calculator' }
    const open = (o = {}) => mountPage(Show, { company: company(), userCount: 3, adminCount: 1, modules, ...o })
    const detail = (w, label) => {
        const row = w.findAll('.fv-detail-row').find((r) => r.find('.fv-detail-label').text() === label)
        return row.find('.fv-detail-value').text()
    }

    test('header: name, status, tax tag, trade name', () => {
        const w = open()
        expect(w.find('h1').text()).toBe('Acme Consulting')
        expect(w.text()).toContain('Companies · Profile')
        expect(w.find('.fv-badge').text()).toBe('Active')
        expect(w.find('.fv-tag-gold').text()).toBe('Corp. Tax')
        expect(w.text()).toContain('Acme')
        expect(w.find('.fv-avatar-lg').text()).toBe('AC')
    })

    test('an inactive company says so; zakat is named Zakat; no tax type, no tag', () => {
        const w1 = open({ company: { ...company(), is_active: false, tax_type: 'zakat' } })
        expect(w1.find('.fv-badge').text()).toBe('Inactive')
        expect(w1.find('.fv-tag-gold').text()).toBe('Zakat')
        const w2 = open({ company: { ...company(), tax_type: null } })
        expect(w2.find('.fv-tag-gold').exists()).toBe(false)
    })

    test('links: back to list, edit, and add user', () => {
        const w = open()
        const hrefs = w.findAll('a').map((a) => a.attributes('href'))
        expect(hrefs).toContain('/companies.index')
        expect(hrefs).toContain('/companies.edit/7')
        expect(hrefs).toContain('/users.create')
    })

    test('Open Company goes to the dashboard of this company', () => {
        const w = open()
        const link = w.findAll('a').find((a) => norm(a.text()) === 'Open Company')
        expect(link.attributes('href')).toBe('/dashboard?company_id=7')
        expect(w.text()).toContain('for Acme Consulting')
    })

    test('details: values shown, empty ones as a dash, tax type and month in words', () => {
        const w = open()
        expect(detail(w, 'Legal Structure')).toBe('LLC')
        expect(detail(w, 'Established Year')).toBe('2015')
        expect(detail(w, 'Tax Type')).toBe('Corporate Income Tax')
        expect(detail(w, 'Currency')).toBe('EGP')
        expect(detail(w, 'Fiscal Year Start')).toBe('July')
        expect(detail(w, 'Registration No.')).toBe('CR-123')
        expect(detail(w, 'Tax ID')).toBe('—')
        expect(detail(w, 'Phone')).toBe('—')
        expect(detail(w, 'Website')).toBe('—')
        expect(detail(w, 'Email')).toBe('info@acme.com')
    })

    test('Zakat is written Zakat in the details; unknown tax type is a dash', () => {
        expect(detail(open({ company: { ...company(), tax_type: 'zakat' } }), 'Tax Type')).toBe('Zakat')
        expect(detail(open({ company: { ...company(), tax_type: null } }), 'Tax Type')).toBe('—')
    })

    test('fiscal year start saved as text (07) shows the month name', () => {
        expect(detail(open({ company: { ...company(), fiscal_year_start: '07' } }), 'Fiscal Year Start')).toBe('July')
    })

    test('fiscal year start January and December both read correctly', () => {
        expect(detail(open({ company: { ...company(), fiscal_year_start: 1 } }), 'Fiscal Year Start')).toBe('January')
        expect(detail(open({ company: { ...company(), fiscal_year_start: 12 } }), 'Fiscal Year Start')).toBe('December')
        expect(detail(open({ company: { ...company(), fiscal_year_start: null } }), 'Fiscal Year Start')).toBe('—')
    })

    test('stat cards: users, admins, active modules', () => {
        const w = open()
        const stats = w.findAll('.fv-stat-card').map((c) => [c.find('p.text-2xl').text(), c.find('p.text-xs').text()])
        expect(stats).toEqual([['3', 'Total Users'], ['1', 'Company Admins'], ['2', 'Active Modules']])
    })

    test('active modules is 0 when none are set', () => {
        const w = open({ company: { ...company(), enabled_modules: undefined } })
        expect(w.findAll('.fv-stat-card')[2].find('p.text-2xl').text()).toBe('0')
    })

    test('only the enabled modules are listed, by their readable names', () => {
        const w = open()
        expect(w.findAll('.fv-tag').map((t) => t.text())).toEqual(['Sales Analysis', 'KPIs'])
        expect(w.text()).not.toContain('Loan Calculator')
    })

    test('no modules → the section is left out', () => {
        const w = open({ company: { ...company(), enabled_modules: [] } })
        expect(w.text()).not.toContain('Enabled Modules')
    })

    test('structure: parent with link, subsidiaries with count, status and link', () => {
        const w = open()
        expect(w.text()).toContain('Company Structure')
        expect(w.text()).toContain('Parent Company')
        expect(w.text()).toContain('Acme Holding')
        expect(w.text()).toContain('Subsidiaries (1)')
        expect(w.text()).toContain('Acme Training')
        const hrefs = w.findAll('a').map((a) => a.attributes('href'))
        expect(hrefs).toContain('/companies.show/3')
        expect(hrefs).toContain('/companies.show/8')
    })

    test('no parent and no subsidiaries → no structure section', () => {
        const w = open({ company: { ...company(), parent: null, subsidiaries: [] } })
        expect(w.text()).not.toContain('Company Structure')
    })

    test('users: names, email with job title, readable role, status, edit link, count', () => {
        const w = open()
        expect(w.text()).toContain('Users')
        expect(w.text()).toContain('(3)')
        expect(w.text()).toContain('ahmed@acme.com · CFO')
        expect(w.text()).toContain('mona@acme.com')
        expect(w.text()).not.toContain('mona@acme.com ·')
        expect(w.findAll('.fv-role-tag').map((t) => t.text())).toEqual(['Admin', 'Sales Mgr', 'custom_role'])
        expect(w.findAll('a').map((a) => a.attributes('href'))).toContain('/users.edit/2')
    })

    test('no users → friendly message', () => {
        const w = open({ company: { ...company(), users: [] } })
        expect(w.text()).toContain('No users assigned to this company yet.')
        expect(w.text()).toContain('(0)')
    })

    test('notes show when there are some and are left out otherwise', () => {
        expect(open().text()).toContain('Internal Notes')
        expect(open().text()).toContain('Line one')
        expect(open({ company: { ...company(), notes: null } }).text()).not.toContain('Internal Notes')
    })

    test('delete asks first and Cancel sends nothing', async () => {
        const w = open()
        expect(w.text()).not.toContain('permanently delete')
        await btn(w, 'Delete').trigger('click')
        expect(w.text()).toContain('permanently delete')
        await btn(w, 'Cancel').trigger('click')
        expect(w.text()).not.toContain('permanently delete')
        expect(sent).toHaveLength(0)
    })

    test('confirming sends a delete for this company', async () => {
        const w = open()
        await btn(w, 'Delete').trigger('click')
        await btn(w, 'Delete Company').trigger('click')
        expect(sent).toHaveLength(1)
        expect(sent[0].method).toBe('delete')
        expect(sent[0].url).toBe('/companies.destroy/7')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Create company', () => {
    const open = (o = {}) => mountPage(Create, { parents: [{ id: 1, name: 'Acme' }], modules: { kpis: 'KPIs' }, ...o })
    const formBox = (w) => w.findComponent({ name: 'CompanyFormStub' })

    test('heading, back link and the button label', () => {
        const w = open()
        expect(w.find('h1').text()).toBe('Create Company')
        expect(w.text()).toContain('Companies · New')
        expect(w.findAll('a').map((a) => a.attributes('href'))).toContain('/companies.index')
        expect(formBox(w).props('submitLabel')).toBe('Create Company')
    })

    test('hands the form the parents list and the modules', () => {
        const w = open()
        expect(formBox(w).props('parents')).toEqual([{ id: 1, name: 'Acme' }])
        expect(formBox(w).props('modules')).toEqual({ kpis: 'KPIs' })
    })

    test('without parents or modules it still opens, with empty lists', () => {
        const w = mountPage(Create, {})
        expect(formBox(w).props('parents')).toEqual([])
        expect(formBox(w).props('modules')).toEqual({})
    })

    test('a new company starts with sensible values', () => {
        const f = formBox(open()).props('form')
        expect(f).toMatchObject({
            name: '', currency: 'EGP', country: 'Egypt', is_active: true, enabled_modules: [],
            tax_type: '', parent_id: null, subscription_duration_months: null,
        })
    })

    test('Create sends the form to the store address', async () => {
        const w = open()
        await w.find('.go').trigger('click')
        expect(calls).toHaveLength(1)
        expect(calls[0].method).toBe('post')
        expect(calls[0].url).toBe('/companies.store')
    })

    test('server errors reach the form', () => {
        globalThis.__errors = { name: 'The name field is required.' }
        expect(formBox(open()).props('errors')).toEqual({ name: 'The name field is required.' })
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Edit company', () => {
    const company = () => ({
        id: 7, name: 'Acme Consulting', trade_name: null, legal_structure: 'LLC', established_year: 2015, parent_id: 3,
        tax_type: 'zakat', currency: 'USD', fiscal_year_start: 4, registration_number: 'CR-1', tax_id: 'T-9',
        enabled_modules: ['kpis'], country: 'Egypt', city: 'Cairo', address: 'Street 1', phone: '123', email: 'a@a.com', website: 'a.com',
        notes: 'hello', is_active: false, subscription_start_date: '2026-01-01T00:00:00.000000Z',
        subscription_duration_months: 12, subscription_end_date: '2026-12-31T00:00:00.000000Z',
    })
    const open = (c = company()) => mountPage(Edit, { company: c, parents: [], modules: { kpis: 'KPIs' } })
    const formBox = (w) => w.findComponent({ name: 'CompanyFormStub' })

    test('heading shows the company name, back goes to its profile, button says Save Changes', () => {
        const w = open()
        expect(w.find('h1').text()).toBe('Acme Consulting')
        expect(w.text()).toContain('Companies · Edit')
        expect(w.findAll('a').map((a) => a.attributes('href'))).toContain('/companies.show/7')
        expect(formBox(w).props('submitLabel')).toBe('Save Changes')
    })

    test('the form starts with the saved values', () => {
        const f = formBox(open()).props('form')
        expect(f).toMatchObject({
            name: 'Acme Consulting', legal_structure: 'LLC', established_year: 2015, parent_id: 3,
            tax_type: 'zakat', currency: 'USD', fiscal_year_start: 4, registration_number: 'CR-1', tax_id: 'T-9',
            enabled_modules: ['kpis'], country: 'Egypt', city: 'Cairo', address: 'Street 1', phone: '123',
            email: 'a@a.com', website: 'a.com', notes: 'hello', is_active: false, subscription_duration_months: 12,
        })
    })

    test('the fiscal year start saved by the database as text (04) fills the month box', () => {
        // the database keeps '01'..'12'; the month list uses numbers 1..12
        expect(formBox(open({ ...company(), fiscal_year_start: '04' })).props('form').fiscal_year_start).toBe(4)
        expect(formBox(open({ ...company(), fiscal_year_start: '01' })).props('form').fiscal_year_start).toBe(1)
        expect(formBox(open({ ...company(), fiscal_year_start: '12' })).props('form').fiscal_year_start).toBe(12)
    })

    test('subscription dates are cut to YYYY-MM-DD for the date boxes', () => {
        const f = formBox(open()).props('form')
        expect(f.subscription_start_date).toBe('2026-01-01')
        expect(f.subscription_end_date).toBe('2026-12-31')
    })

    test('missing values fall back to safe blanks', () => {
        const f = formBox(open({
            id: 9, name: 'Bare', subscription_start_date: null, subscription_end_date: null,
        })).props('form')
        expect(f).toMatchObject({
            trade_name: '', legal_structure: '', established_year: null, parent_id: null, tax_type: '',
            currency: 'EGP', fiscal_year_start: null, enabled_modules: [], country: '', is_active: true,
            subscription_start_date: '', subscription_end_date: '', subscription_duration_months: null,
        })
    })

    test('a company that is switched off stays switched off', () => {
        expect(formBox(open()).props('form').is_active).toBe(false)
    })

    test('Save Changes sends a put to the update address of THIS company', async () => {
        const w = open()
        await w.find('.go').trigger('click')
        expect(calls).toHaveLength(1)
        expect(calls[0].method).toBe('put')
        expect(calls[0].url).toBe('/companies.update/7')
    })
})
