// ══════════════════════════════════════════════════════════════════
//  usersPages.test.js
//
//  User management: Users/Index.vue, Create.vue, Edit.vue and the shared
//  UserForm.vue, checked by clicking and typing:
//   - list: search, company / role / status filters, count, badges,
//     who sees the action buttons, activate / deactivate, delete with asking
//   - form: start values, company locked unless super admin, role text,
//     user limit box (super admin) and quota bar (company admin), password
//     show / hide, errors, submit to the right address
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { reactive } from 'vue'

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

import Index from '../../resources/js/Pages/Users/Index.vue'
import Create from '../../resources/js/Pages/Users/Create.vue'
import Edit from '../../resources/js/Pages/Users/Edit.vue'
import { route, router, sent } from './_pageHelpers.js'

let wrappers = []
function mountPage(C, props, flash) {
    globalThis.route = route
    const w = mount(C, { props, global: { mocks: { route, $page: { props: { flash: flash ?? {} } } } }, attachTo: document.body })
    wrappers.push(w); return w
}
beforeEach(() => { calls.length = 0; sent.length = 0; globalThis.__errors = {} })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; delete globalThis.__errors })

const norm = (t) => t.replace(/\s+/g, ' ').trim()
const users = () => [
    { id: 1, name: 'Ahmed Hassan', email: 'ahmed@acme.com', job_title: 'CFO', role: 'company_admin', is_active: true, company_id: 1, company: { name: 'Acme' } },
    { id: 2, name: 'Mona Ali', email: 'mona@beta.com', job_title: null, role: 'analyst', is_active: false, company_id: 2, company: { name: 'Beta' } },
    { id: 3, name: 'Sara', email: 'sara@acme.com', job_title: null, role: 'sales_manager', is_active: true, company_id: 1, company: null },
    { id: 4, name: 'Omar Khaled Samir', email: 'omar@acme.com', job_title: null, role: 'viewer', is_active: true, company_id: 1, company: { name: 'Acme' } },
]
const companies = [{ id: 1, name: 'Acme' }, { id: 2, name: 'Beta' }]
const names = (w) => w.findAll('span.text-sm.font-semibold').map((s) => s.text())
const search = (w) => w.find('input[type=text]')
const selects = (w) => w.findAll('select')

// ══════════════════════════════════════════════════════════════════
describe('Users list', () => {
    const open = (o = {}, flash) => mountPage(Index, { users: users(), companies, authRole: 'super_admin', myCompanyId: 1, ...o }, flash)

    test('heading, every user, and the count', () => {
        const w = open()
        expect(w.text()).toContain('User Management')
        expect(names(w)).toEqual(['Ahmed Hassan', 'Mona Ali', 'Sara', 'Omar Khaled Samir'])
        expect(w.text()).toContain('4 users')
    })

    test('"1 user" is singular', async () => {
        const w = open()
        await search(w).setValue('mona')
        expect(w.text()).toContain('1 user')
        expect(w.text()).not.toContain('1 users')
    })

    test('initials are the first letters of the first two words', () => {
        const w = open()
        const av = w.findAll('.fv-avatar').map((a) => a.text())
        expect(av).toEqual(['AH', 'MA', 'S', 'OK'])
    })

    test('email and job title are shown when there is one', () => {
        const w = open()
        expect(w.text()).toContain('ahmed@acme.com')
        expect(w.text()).toContain('CFO')
    })

    test('role badges use the readable name, including Sales Manager', () => {
        const w = open()
        const t = norm(w.text())
        for (const l of ['Company Admin', 'Analyst', 'Sales Manager', 'Viewer']) expect(t).toContain(l)
        expect(t).not.toContain('sales_manager')
    })

    test('an unknown role is shown as written and looks like a viewer', () => {
        const w = open({ users: [{ ...users()[0], role: 'mystery' }] })
        const badge = w.findAll('span').find((s) => s.text() === 'mystery')
        expect(badge).toBeTruthy()
        expect(badge.classes().join(' ')).toContain('text-slate-400')
    })

    test('Sales Manager gets its own badge colour', () => {
        const w = open()
        const badge = w.findAll('span').find((s) => s.text() === 'Sales Manager')
        expect(badge.classes().join(' ')).toContain('emerald')
    })

    test('inactive users carry an Inactive tag; active ones do not', () => {
        const w = open()
        expect(w.findAll('.fv-badge-inactive').length).toBe(1)
        expect(w.findAll('.fv-badge-inactive')[0].element.closest('div.flex-1').textContent).toContain('Mona Ali')
    })

    test('the search matches name or e-mail, ignoring capitals', async () => {
        const w = open()
        await search(w).setValue('ACME.COM')
        expect(names(w)).toEqual(['Ahmed Hassan', 'Sara', 'Omar Khaled Samir'])
        await search(w).setValue('samir')
        expect(names(w)).toEqual(['Omar Khaled Samir'])
    })

    test('the company filter appears for the super admin only', () => {
        expect(selects(open()).length).toBe(3)
        expect(selects(open({ authRole: 'company_admin' })).length).toBe(2)
    })

    test('company filter narrows the list', async () => {
        const w = open()
        await selects(w)[0].setValue(2)
        expect(names(w)).toEqual(['Mona Ali'])
    })

    test('role filter lists all four admin-assignable roles plus Sales Manager', async () => {
        const w = open()
        const opts = [...selects(w)[1].element.options].map((o) => o.text)
        expect(opts).toEqual(['All Roles', 'Company Admin', 'Manager', 'Sales Manager', 'Analyst', 'Viewer'])
        await selects(w)[1].setValue('sales_manager')
        expect(names(w)).toEqual(['Sara'])
    })

    test('status filter: active, inactive, all', async () => {
        const w = open()
        await selects(w)[2].setValue('inactive')
        expect(names(w)).toEqual(['Mona Ali'])
        await selects(w)[2].setValue('active')
        expect(names(w)).toEqual(['Ahmed Hassan', 'Sara', 'Omar Khaled Samir'])
        await selects(w)[2].setValue('')
        expect(names(w).length).toBe(4)
    })

    test('filters work together', async () => {
        const w = open()
        await selects(w)[0].setValue(1); await selects(w)[2].setValue('active'); await search(w).setValue('sa')
        expect(names(w)).toEqual(['Ahmed Hassan', 'Sara', 'Omar Khaled Samir'])      // 'sa' is in Hassan, Sara and Samir
        await search(w).setValue('sar')
        expect(names(w)).toEqual(['Sara'])
    })

    test('nothing found shows the empty message and "0 users"', async () => {
        const w = open()
        await search(w).setValue('zzz')
        expect(w.text()).toContain('No users found')
        expect(w.text()).toContain('0 users')
    })

    test('company name column is for the super admin; a missing company shows a dash', () => {
        const w = open()
        expect(w.text()).toContain('Beta')
        expect(norm(w.findAll('div.md\\:block').map((d) => d.text()).join('|'))).toBe('Acme|Beta|—|Acme')
        expect(open({ authRole: 'company_admin' }).findAll('div.md\\:block').length).toBe(0)
    })

    test('the flash message is shown when there is one', () => {
        expect(open({}, { success: 'User created.' }).text()).toContain('User created.')
        expect(open().text()).not.toContain('User created.')
    })

    test.each([['super_admin', true], ['company_admin', true], ['manager', false], ['analyst', false], ['viewer', false]])(
        '%s: Add User and the row buttons are shown = %s', (role, shown) => {
            const w = open({ authRole: role })
            expect(w.findAll('a').some((a) => a.text().includes('Add User'))).toBe(shown)
            expect(w.findAll('.fv-icon-btn').length).toBe(shown ? 4 * 3 : 0)
        })

    test('Add User and Edit go to the right pages', () => {
        const w = open()
        expect(w.findAll('a').find((a) => a.text().includes('Add User')).attributes('href')).toBe('/users.create')
        expect(w.findAll('a').filter((a) => a.attributes('href').startsWith('/users.edit'))[1].attributes('href')).toBe('/users.edit/2')
    })

    test('the toggle button says Deactivate for active users and Activate for inactive ones', () => {
        const w = open()
        const titles = w.findAll('button[title]').map((b) => b.attributes('title'))
        expect(titles).toEqual(['Deactivate', 'Activate', 'Deactivate', 'Deactivate'])
    })

    test('toggling sends a PATCH for that user and keeps the scroll position', async () => {
        const w = open()
        await w.findAll('button[title]')[1].trigger('click')
        expect(sent).toEqual([{ method: 'patch', url: '/users.toggle-active/2', data: {}, options: { preserveScroll: true } }])
    })

    test('Delete asks first, naming the user, and Cancel sends nothing', async () => {
        const w = open()
        const del = w.findAll('.fv-icon-btn').filter((b) => b.element.tagName === 'BUTTON' && !b.attributes('title'))
        await del[0].trigger('click')
        expect(w.text()).toContain('Delete User')
        expect(w.text()).toContain('Ahmed Hassan')
        expect(w.text()).toContain('cannot be undone')
        await w.findAll('button').find((b) => b.text() === 'Cancel').trigger('click')
        expect(w.text()).not.toContain('Delete User')
        expect(sent.length).toBe(0)
    })

    test('clicking the dark background also cancels', async () => {
        const w = open()
        await w.findAll('.fv-icon-btn').filter((b) => b.element.tagName === 'BUTTON' && !b.attributes('title'))[0].trigger('click')
        await w.find('.absolute.inset-0').trigger('click')
        expect(w.text()).not.toContain('Delete User')
    })

    test('deleting another user sends that user id, not the company id', async () => {
        const w = open()
        await w.findAll('.fv-icon-btn').filter((b) => b.element.tagName === 'BUTTON' && !b.attributes('title'))[3].trigger('click')
        await w.findAll('button').find((b) => b.text() === 'Delete').trigger('click')
        expect(sent[0].url).toBe('/users.destroy/4')
    })

    test('confirming sends DELETE for that user and closes when done', async () => {
        const w = open()
        await w.findAll('.fv-icon-btn').filter((b) => b.element.tagName === 'BUTTON' && !b.attributes('title'))[1].trigger('click')
        await w.findAll('button').find((b) => b.text() === 'Delete').trigger('click')
        expect(sent[0].method).toBe('delete')
        expect(sent[0].url).toBe('/users.destroy/2')
        sent[0].options.onFinish(); await flushPromises()
        expect(w.text()).not.toContain('Delete User')
    })
})

// ══════════════════════════════════════════════════════════════════
const roles = () => [
    { value: 'company_admin', label: 'Company Admin', description: 'Full access + can manage users' },
    { value: 'manager', label: 'Manager', description: 'Full access to all modules' },
    { value: 'sales_manager', label: 'Sales Manager', description: 'Owns the contract pipeline' },
    { value: 'viewer', label: 'Viewer', description: 'Read-only' },
]
const field = (w, label) => w.findAll('.fv-field').find((f) => f.find('label').exists() && f.find('label').text().startsWith(label))
const input = (w, label) => field(w, label).find('input, select')
const chosen = (w, label) => input(w, label).element.selectedOptions[0].text

describe('Add User', () => {
    const open = (o = {}) => mountPage(Create, { companies, roles: roles(), authRole: 'super_admin', myCompanyId: 1, ...o })

    test('title, back link and the empty form', () => {
        const w = open()
        expect(w.text()).toContain('Add User')
        expect(w.findAll('a')[0].attributes('href')).toBe('/users.index')
        expect(input(w, 'Full Name').element.value).toBe('')
        expect(input(w, 'Company').element.value).toBe('1')           // the admin's own company
        expect(chosen(w, 'Role')).toBe('— Select role —')
        expect(w.find('input[type=checkbox]').element.checked).toBe(true)
        expect(w.text()).toContain('Active — user can log in')
    })

    test('the password section is titled Password with required stars', () => {
        const w = open()
        expect(norm(w.text())).toContain('Password')
        expect(norm(field(w, 'Password').find('label').text())).toBe('Password *')
        expect(norm(field(w, 'Confirm Password').find('label').text())).toBe('Confirm Password *')
        expect(w.text()).not.toContain('Leave blank to keep')
    })

    test('the company box can be changed only by the super admin', () => {
        expect(input(open(), 'Company').attributes('disabled')).toBeUndefined()
        expect(input(open({ authRole: 'company_admin' }), 'Company').attributes('disabled')).toBeDefined()
    })

    test('the role list comes from the server', () => {
        const w = open()
        expect([...input(w, 'Role').element.options].map((o) => o.text)).toEqual(['— Select role —', 'Company Admin', 'Manager', 'Sales Manager', 'Viewer'])
    })

    test('choosing a role shows its description', async () => {
        const w = open()
        expect(w.text()).not.toContain('Read-only')
        await input(w, 'Role').setValue('viewer')
        expect(norm(w.text())).toContain('Viewer: Read-only')
    })

    test('the user-limit box is for the super admin choosing Company Admin', async () => {
        const w = open()
        expect(w.text()).not.toContain('User Creation Limit')
        await input(w, 'Role').setValue('manager')
        expect(w.text()).not.toContain('User Creation Limit')
        await input(w, 'Role').setValue('company_admin')
        expect(w.text()).toContain('User Creation Limit')
        const box = w.find('input[placeholder="No limit"]')
        expect(box.attributes('min')).toBe('1'); expect(box.attributes('max')).toBe('9999')
        const w2 = open({ authRole: 'company_admin' })
        await input(w2, 'Role').setValue('company_admin')
        expect(w2.text()).not.toContain('User Creation Limit')
    })

    test('the quota bar shows for a company admin with a limit', () => {
        const w = open({ authRole: 'company_admin', userLimit: 5, userCount: 2 })
        expect(norm(w.text())).toContain('2 / 5')
        expect(w.text()).toContain('3 user slots remaining.')
        expect(w.find('.h-full').attributes('style')).toContain('width: 40%')
        expect(w.find('.h-full').classes()).toContain('bg-blue-500')
    })

    test('"1 user slot" is singular and the bar turns amber from 80 %', () => {
        const w = open({ authRole: 'company_admin', userLimit: 5, userCount: 4 })
        expect(w.text()).toContain('1 user slot remaining.')
        expect(w.find('.h-full').classes()).toContain('bg-amber-500')
        expect(w.find('.h-full').attributes('style')).toContain('width: 80%')
    })

    test('at the limit the bar is red, a message appears and Create is off', () => {
        const w = open({ authRole: 'company_admin', userLimit: 3, userCount: 3 })
        expect(w.text()).toContain('You have reached your limit of 3 users.')
        expect(w.find('.h-full').classes()).toContain('bg-red-500')
        const create = w.findAll('button').find((b) => b.text().includes('Create User'))
        expect(create.attributes('disabled')).toBeDefined()
        expect(create.attributes('title')).toContain('User limit reached')
    })

    test('no quota section without a limit, for the super admin, or for other roles', () => {
        expect(open({ authRole: 'company_admin', userLimit: null }).text()).not.toContain('User Quota')
        expect(open({ userLimit: 5, userCount: 5 }).text()).not.toContain('User Quota')
        const sa = open({ userLimit: 5, userCount: 5 })
        expect(sa.findAll('button').find((b) => b.text().includes('Create User')).attributes('disabled')).toBeUndefined()
    })

    test('the bar never grows past 100 % when there are more users than the limit', () => {
        const w = open({ authRole: 'company_admin', userLimit: 10, userCount: 12 })
        expect(w.find('.h-full').attributes('style')).toContain('width: 100%')
        expect(w.find('.h-full').attributes('style')).not.toContain('120%')
    })

    test('a limit of 0 shows an empty bar', () => {
        const w = open({ authRole: 'company_admin', userLimit: 0, userCount: 0 })
        expect(w.find('.h-full').attributes('style')).toContain('width: 0%')
    })

    test('a limit of 0 users counts as reached', () => {
        const w = open({ authRole: 'company_admin', userLimit: 0, userCount: 0 })
        expect(w.findAll('button').find((b) => b.text().includes('Create User')).attributes('disabled')).toBeDefined()
    })

    test('the eye button shows both password boxes in the clear and back', async () => {
        const w = open()
        const pw = () => [input(w, 'Password'), input(w, 'Confirm Password')].map((i) => i.attributes('type'))
        expect(pw()).toEqual(['password', 'password'])
        await field(w, 'Password').find('button').trigger('click')
        expect(pw()).toEqual(['text', 'text'])
        await field(w, 'Password').find('button').trigger('click')
        expect(pw()).toEqual(['password', 'password'])
    })

    test('the switch flips between Active and Inactive', async () => {
        const w = open()
        await w.find('input[type=checkbox]').setValue(false)
        expect(w.text()).toContain('Inactive — login blocked')
    })

    test('server errors show under their boxes', () => {
        globalThis.__errors = { name: 'The name field is required.', email: 'Taken.', company_id: 'Pick one.', role: 'Pick a role.', password: 'Too short.' }
        const w = open({ authRole: 'company_admin' })
        for (const m of ['The name field is required.', 'Taken.', 'Pick one.', 'Pick a role.', 'Too short.']) expect(w.text()).toContain(m)
        expect(input(w, 'Full Name').classes()).toContain('fv-input-error')
    })

    test('Create posts everything typed to the store address', async () => {
        const w = open()
        await input(w, 'Full Name').setValue('New Person'); await input(w, 'Email').setValue('n@x.com')
        await input(w, 'Job Title').setValue('Analyst'); await input(w, 'Phone').setValue('0100')
        await input(w, 'Role').setValue('company_admin')
        await w.find('input[placeholder="No limit"]').setValue('7')
        await input(w, 'Password').setValue('secret123'); await input(w, 'Confirm Password').setValue('secret123')
        await w.findAll('button').find((b) => b.text().includes('Create User')).trigger('click')
        expect(calls).toEqual([{ method: 'post', url: '/users.store', data: expect.objectContaining({
            name: 'New Person', email: 'n@x.com', job_title: 'Analyst', phone: '0100', role: 'company_admin', company_id: 1,
            password: 'secret123', password_confirmation: 'secret123', is_active: true, max_users: 7 }) }])
    })

    test('Cancel goes back to the list', () => {
        expect(open().findAll('a').filter((a) => a.text() === 'Cancel')[0].attributes('href')).toBe('/users.index')
    })

    test('a super admin with no company of their own starts with none chosen', () => {
        expect(chosen(open({ myCompanyId: undefined }), 'Company')).toBe('— Select company —')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Edit User', () => {
    const user = { id: 9, name: 'Mona Ali', email: 'mona@beta.com', company_id: 2, role: 'manager', job_title: 'Lead', phone: '012', is_active: false, max_users: 4 }
    const open = (o = {}) => mountPage(Edit, { user, companies, roles: roles(), authRole: 'super_admin', myCompanyId: 1, ...o })

    test('shows the user\'s name and starts from the saved values', () => {
        const w = open()
        expect(w.find('h1').text()).toBe('Mona Ali')
        expect(input(w, 'Full Name').element.value).toBe('Mona Ali')
        expect(input(w, 'Email').element.value).toBe('mona@beta.com')
        expect(input(w, 'Company').element.value).toBe('2')
        expect(input(w, 'Role').element.value).toBe('manager')
        expect(input(w, 'Job Title').element.value).toBe('Lead')
        expect(input(w, 'Phone').element.value).toBe('012')
        expect(w.find('input[type=checkbox]').element.checked).toBe(false)
        expect(w.text()).toContain('Inactive — login blocked')
    })

    test('the password part is "Reset Password" and optional', () => {
        const w = open()
        expect(w.text()).toContain('Reset Password')
        expect(w.text()).toContain('Leave blank to keep the current password.')
        expect(norm(field(w, 'New Password').find('label').text())).toBe('New Password')
        expect(input(w, 'New Password').element.value).toBe('')
    })

    test('the saved user limit appears for a Company Admin', async () => {
        const w = open({ user: { ...user, role: 'company_admin' } })
        expect(w.find('input[placeholder="No limit"]').element.value).toBe('4')
    })

    test('missing optional values start empty', () => {
        const w = open({ user: { id: 1, name: 'X', email: 'x@y.com' } })
        expect(input(w, 'Job Title').element.value).toBe('')
        expect(chosen(w, 'Role')).toBe('— Select role —')
        expect(w.find('input[type=checkbox]').element.checked).toBe(true)
    })

    test('Save Changes sends a PUT to that user with the changes', async () => {
        const w = open()
        await input(w, 'Full Name').setValue('Mona A.'); await input(w, 'Role').setValue('viewer')
        await w.find('input[type=checkbox]').setValue(true)
        await w.findAll('button').find((b) => b.text().includes('Save Changes')).trigger('click')
        expect(calls).toEqual([{ method: 'put', url: '/users.update/9', data: expect.objectContaining({ name: 'Mona A.', role: 'viewer', is_active: true, password: '', company_id: 2 }) }])
    })

    test('an edit never shows the quota bar', () => {
        expect(open({ authRole: 'company_admin' }).text()).not.toContain('User Quota')
    })
})
