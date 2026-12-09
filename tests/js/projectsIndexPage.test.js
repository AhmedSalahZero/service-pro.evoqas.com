// ══════════════════════════════════════════════════════════════════
//  projectsIndexPage.test.js
//
//  Projects list (Pages/Projects/Index.vue), checked by clicking:
//   - header count, empty state, cards (status, progress, dates, cost)
//   - New / Edit project (what is sent, Saving…, reload after)
//   - Delete project
//   - Team Cost Rates (prefill, payload, flash)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import Page from '../../resources/js/Pages/Projects/Index.vue'

const norm = (t) => t.replace(/[\s ]+/g, ' ').trim()
let wrappers = []
let reload
const realLocation = window.location
const company = { id: 5, name: 'Acme Services', base_currency: 'EGP' }

const projects = () => [
    { id: 1, name: 'Due Diligence', phase: 'Phase 1', description: 'Check the books', status: 'in_progress',
      start_date: '2026-01-15', end_date: '2026-03-20', task_done: 3, task_total: 4, total_cost: 12345, currency: 'USD' },
    { id: 2, name: 'Rebrand', phase: null, description: null, status: 'completed',
      start_date: null, end_date: null, task_done: 0, task_total: 0, total_cost: 0, currency: 'EGP' },
    { id: 3, name: 'Audit', phase: '', description: '', status: 'on_hold',
      start_date: '2026-02-01', end_date: null, task_done: 1, task_total: 3, total_cost: 5000, currency: 'EGP' },
]
const users = () => [{ id: 10, name: 'Sara Ali' }, { id: 11, name: 'Omar Fathy' }]

const open = (over = {}) => {
    const w = mount(Page, { props: { company, projects: projects(), companyUsers: users(), costRates: {}, ...over }, attachTo: document.body })
    wrappers.push(w)
    return w
}

beforeEach(() => {
    reload = vi.fn()
    Object.defineProperty(window, 'location', { value: { ...realLocation, reload }, configurable: true, writable: true })
    globalThis.fetch = vi.fn(async () => ({ ok: true }))
    document.cookie = 'XSRF-TOKEN=abc%3D123'
})
afterEach(() => {
    wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''
    Object.defineProperty(window, 'location', { value: realLocation, configurable: true, writable: true })
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
    vi.useRealTimers()
})

const btn = (w, text) => w.findAll('button').find((b) => norm(b.text()).includes(text))
const card = (w, i) => w.findAll('h3')[i].element.closest('.group')
const modal = () => document.body.querySelector('.fixed.inset-0')
const inModal = (sel) => [...modal().querySelectorAll(sel)]
const mbtn = (text) => inModal('button').find((b) => norm(b.textContent) === text)
const tick = () => new Promise((r) => setTimeout(r))
const setIn = async (el, v) => { el.value = v; el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input')); await tick() }
const sentBody = () => JSON.parse(fetch.mock.calls[0][1].body)

// ══════════════════════════════════════════════════════════════════
describe('Projects list — page and cards', () => {
    test('header: company link, title and project count', () => {
        const w = open()
        expect(norm(w.text())).toContain('Acme Services/Projects')
        expect(w.find('h1').text()).toBe('Project & Task Management')
        expect(norm(w.text())).toContain('3 projects')
        expect(w.findAll('a').map((a) => a.attributes('href'))).toContain('/companies/5')
    })

    test('one project is "1 project", none is "0 projects"', () => {
        expect(norm(open({ projects: [projects()[0]] }).text())).toContain('1 project')
        expect(norm(open({ projects: [projects()[0]] }).text())).not.toContain('1 projects')
        expect(norm(open({ projects: [] }).text())).toContain('0 projects')
    })

    test('no projects → empty state with a Create Project button that opens the form', async () => {
        const w = open({ projects: [] })
        expect(w.text()).toContain('No projects yet')
        await btn(w, '+ Create Project').trigger('click')
        expect(modal().textContent).toContain('New Project')
    })

    test('a card shows phase, name, status, description, task count and dates', () => {
        const w = open()
        const t = norm(card(w, 0).textContent)
        expect(t).toContain('Phase 1')
        expect(t).toContain('Due Diligence')
        expect(t).toContain('In Progress')
        expect(t).toContain('Check the books')
        expect(t).toContain('3 / 4')
        expect(t).toContain('📅 15 Jan 2026')
        expect(t).toContain('→ 20 Mar 2026')
    })

    test('missing phase / description / dates are simply left out', () => {
        const w = open()
        const t = norm(card(w, 1).textContent)
        expect(t).toContain('Rebrand')
        expect(t).not.toContain('📅')
        expect(t).not.toContain('→ 2')
        expect(card(w, 1).querySelector('.uppercase.tracking-widest.mb-1')).toBeNull()
        expect(card(w, 1).querySelector('p.line-clamp-2')).toBeNull()
    })

    test('only a start date shows the start without an arrow', () => {
        const c = card(open(), 2)
        expect(norm(c.textContent)).toContain('📅 01 Feb 2026')
        expect([...c.querySelectorAll('span')].some((s) => s.textContent.startsWith('→'))).toBe(false)
    })

    test.each([
        [0, 'In Progress', 'bg-blue-500', 'text-blue-300'],
        [1, 'Completed', 'bg-green-500', 'text-green-300'],
        [2, 'On Hold', 'bg-yellow-500', 'text-yellow-300'],
    ])('card %i: status %s has its bar and badge colour', (i, label, bar, badge) => {
        const w = open()
        expect(card(w, i).querySelector('.h-1.w-full').className).toContain(bar)
        const b = [...card(w, i).querySelectorAll('span')].find((s) => s.textContent.trim() === label)
        expect(b.className).toContain(badge)
    })

    test.each([['not_started', 'Not Started', 'bg-gray-600'], ['cancelled', 'Cancelled', 'bg-red-500'], ['weird', 'weird', 'bg-gray-600']])(
        'status %s is labelled %s', (status, label, bar) => {
            const w = open({ projects: [{ ...projects()[0], status }] })
            expect(card(w, 0).textContent).toContain(label)
            expect(card(w, 0).querySelector('.h-1.w-full').className).toContain(bar)
        })

    test('progress bar width is done ÷ total, and 0% when there are no tasks', () => {
        const w = open()
        const width = (i) => card(w, i).querySelector('.bg-blue-500.rounded-full').getAttribute('style')
        expect(width(0)).toContain('width: 75%')
        expect(width(1)).toContain('width: 0%')
        expect(width(2)).toContain('width: 33%')
    })

    test('External Cost card appears only when there is a cost, in that currency', () => {
        const w = open()
        expect(norm(card(w, 0).textContent)).toMatch(/External Cost\$12,345(?![.,\d])/)
        expect(norm(card(w, 2).textContent)).toMatch(/External CostEGP 5,000(?![.,\d])/)
        expect(card(w, 1).textContent).not.toContain('External Cost')
    })

    test('Open Project links to that project', () => {
        const w = open()
        const hrefs = w.findAll('a').filter((a) => a.text().includes('Open Project')).map((a) => a.attributes('href'))
        expect(hrefs).toEqual(['/companies/5/projects/1', '/companies/5/projects/2', '/companies/5/projects/3'])
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Projects list — New / Edit project', () => {
    test('New Project opens an empty form with the company currency', async () => {
        const w = open()
        await btn(w, 'New Project').trigger('click')
        expect(modal().querySelector('h3').textContent).toBe('New Project')
        const [name, phase, currency] = inModal('input[type=text]')
        expect([name.value, phase.value, currency.value]).toEqual(['', '', 'EGP'])
        expect(inModal('select')[0].value).toBe('not_started')
        expect(inModal('input[type=date]').map((d) => d.value)).toEqual(['', ''])
        expect(mbtn('Create Project')).toBeTruthy()
    })

    test('a company without a base currency starts at USD', async () => {
        const w = open({ company: { id: 5, name: 'X' } })
        await btn(w, 'New Project').trigger('click')
        expect(inModal('input[type=text]')[2].value).toBe('USD')
    })

    test('the status list has the five statuses', async () => {
        const w = open()
        await btn(w, 'New Project').trigger('click')
        expect(inModal('select option').map((o) => o.value)).toEqual(['not_started', 'in_progress', 'on_hold', 'completed', 'cancelled'])
    })

    test('Create without a name sends nothing', async () => {
        const w = open()
        await btn(w, 'New Project').trigger('click')
        mbtn('Create Project').click(); await tick()
        expect(fetch).not.toHaveBeenCalled()
        expect(reload).not.toHaveBeenCalled()
        await setIn(inModal('input[type=text]')[0], '   ')
        mbtn('Create Project').click(); await tick()
        expect(fetch).not.toHaveBeenCalled()
    })

    test('Create sends a POST with the form, the XSRF token, then reloads', async () => {
        const w = open()
        await btn(w, 'New Project').trigger('click')
        const [name, phase, currency] = inModal('input[type=text]')
        await setIn(name, 'Tax Review'); await setIn(phase, 'Phase 2'); await setIn(currency, 'USD')
        await setIn(inModal('textarea')[0], 'Look at VAT')
        await setIn(inModal('select')[0], 'in_progress')
        const [s, e] = inModal('input[type=date]')
        await setIn(s, '2026-05-01'); await setIn(e, '2026-06-30')
        mbtn('Create Project').click(); await flushPromises()
        expect(fetch).toHaveBeenCalledTimes(1)
        const [url, opts] = fetch.mock.calls[0]
        expect(url).toBe('/companies/5/projects')
        expect(opts.method).toBe('POST')
        expect(opts.credentials).toBe('include')
        expect(opts.headers['X-XSRF-TOKEN']).toBe('abc=123')
        expect(opts.headers['Content-Type']).toBe('application/json')
        expect(sentBody()).toEqual({ name: 'Tax Review', description: 'Look at VAT', phase: 'Phase 2', status: 'in_progress',
            start_date: '2026-05-01', end_date: '2026-06-30', currency: 'USD' })
        expect(reload).toHaveBeenCalledTimes(1)
        expect(modal()).toBeNull()
    })

    test('the button says Saving… and is disabled while the request is running', async () => {
        let done
        globalThis.fetch = vi.fn(() => new Promise((r) => { done = r }))
        const w = open()
        await btn(w, 'New Project').trigger('click')
        await setIn(inModal('input[type=text]')[0], 'Slow one')
        mbtn('Create Project').click(); await tick()
        const b = mbtn('Saving...')
        expect(b).toBeTruthy()
        expect(b.disabled).toBe(true)
        done({ ok: true }); await flushPromises()
        expect(reload).toHaveBeenCalled()
    })

    test('Cancel, ✕ and a click on the dark background all close the form without sending', async () => {
        const w = open()
        await btn(w, 'New Project').trigger('click')
        mbtn('Cancel').click(); await tick()
        expect(modal()).toBeNull()
        await btn(w, 'New Project').trigger('click')
        mbtn('✕').click(); await tick()
        expect(modal()).toBeNull()
        await btn(w, 'New Project').trigger('click')
        modal().dispatchEvent(new MouseEvent('click', { bubbles: true })); await tick()
        expect(modal()).toBeNull()
        await btn(w, 'New Project').trigger('click')
        modal().querySelector('input').dispatchEvent(new MouseEvent('click', { bubbles: true })); await tick()
        expect(modal()).not.toBeNull()
        expect(fetch).not.toHaveBeenCalled()
    })

    test('Edit opens the form filled with that project', async () => {
        const w = open()
        w.findAll('.group')[0].findAll('button')[0].element.click(); await tick()
        expect(modal().querySelector('h3').textContent).toBe('Edit Project')
        const [name, phase, currency] = inModal('input[type=text]')
        expect([name.value, phase.value, currency.value]).toEqual(['Due Diligence', 'Phase 1', 'USD'])
        expect(inModal('textarea')[0].value).toBe('Check the books')
        expect(inModal('select')[0].value).toBe('in_progress')
        expect(inModal('input[type=date]').map((d) => d.value)).toEqual(['2026-01-15', '2026-03-20'])
        expect(mbtn('Update Project')).toBeTruthy()
    })

    test('a project with empty fields opens with empty text, not "null"', async () => {
        const w = open()
        w.findAll('.group')[1].findAll('button')[0].element.click(); await tick()
        expect(inModal('input[type=text]')[1].value).toBe('')
        expect(inModal('textarea')[0].value).toBe('')
        expect(inModal('input[type=date]').map((d) => d.value)).toEqual(['', ''])
    })

    test('Update Project sends a PUT to that project', async () => {
        const w = open()
        w.findAll('.group')[2].findAll('button')[0].element.click(); await tick()
        await setIn(inModal('select')[0], 'completed')
        mbtn('Update Project').click(); await flushPromises()
        const [url, opts] = fetch.mock.calls[0]
        expect(url).toBe('/companies/5/projects/3')
        expect(opts.method).toBe('PUT')
        expect(sentBody()).toMatchObject({ name: 'Audit', status: 'completed', start_date: '2026-02-01', end_date: '' })
        expect(reload).toHaveBeenCalled()
    })

    test('after editing, New Project starts blank again', async () => {
        const w = open()
        w.findAll('.group')[0].findAll('button')[0].element.click(); await tick()
        mbtn('Cancel').click(); await tick()
        await btn(w, 'New Project').trigger('click')
        expect(inModal('input[type=text]')[0].value).toBe('')
        expect(mbtn('Create Project')).toBeTruthy()
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Projects list — delete', () => {
    const openDelete = async (w, i) => { w.findAll('.group')[i].findAll('button')[1].element.click(); await tick() }

    test('the bin asks first, naming the project and what goes with it', async () => {
        const w = open()
        await openDelete(w, 1)
        const t = norm(modal().textContent)
        expect(t).toContain('Delete Project?')
        expect(t).toContain('permanently delete Rebrand and all its tasks, logs, and expenses.')
        expect(fetch).not.toHaveBeenCalled()
    })

    test('Cancel and clicking the background close it without deleting', async () => {
        const w = open()
        await openDelete(w, 0)
        mbtn('Cancel').click(); await tick()
        expect(modal()).toBeNull()
        await openDelete(w, 0)
        modal().dispatchEvent(new MouseEvent('click', { bubbles: true })); await tick()
        expect(modal()).toBeNull()
        expect(fetch).not.toHaveBeenCalled()
    })

    test('Delete sends DELETE for that project, then reloads', async () => {
        const w = open()
        await openDelete(w, 2)
        mbtn('Delete').click(); await flushPromises()
        const [url, opts] = fetch.mock.calls[0]
        expect(url).toBe('/companies/5/projects/3')
        expect(opts.method).toBe('DELETE')
        expect(opts.headers['X-XSRF-TOKEN']).toBe('abc=123')
        expect(reload).toHaveBeenCalledTimes(1)
        expect(modal()).toBeNull()
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Projects list — team cost rates', () => {
    const costRates = { 10: { hourly_rate: 25.5, daily_rate: 200, currency: 'EGP' } }
    const openRates = async (w) => { await btn(w, 'Cost Rates').trigger('click') }
    const rateInputs = () => inModal('tbody tr').map((tr) => [...tr.querySelectorAll('input')])

    test('lists every team member with their saved rates', async () => {
        const w = open({ costRates })
        await openRates(w)
        expect(norm(modal().textContent)).toContain('Team Cost Rates')
        const names = inModal('tbody tr td:first-child').map((t) => t.textContent.trim())
        expect(names).toEqual(['Sara Ali', 'Omar Fathy'])
        const r = rateInputs()
        expect(r[0].map((i) => i.value)).toEqual(['25.5', '200', 'EGP'])
    })

    test('a member without saved rates starts empty with USD', async () => {
        const w = open({ costRates })
        await openRates(w)
        expect(rateInputs()[1].map((i) => i.value)).toEqual(['', '', 'USD'])
    })

    test('Save Rates posts every member; empty rates go as null', async () => {
        const w = open({ costRates })
        await openRates(w)
        await setIn(rateInputs()[1][0], '40')
        await setIn(rateInputs()[1][2], 'EUR')
        mbtn('Save Rates').click(); await flushPromises()
        const [url, opts] = fetch.mock.calls[0]
        expect(url).toBe('/companies/5/projects/cost-rates')
        expect(opts.method).toBe('POST')
        expect(sentBody()).toEqual({ rates: [
            { user_id: 10, hourly_rate: 25.5, daily_rate: 200, currency: 'EGP' },
            { user_id: 11, hourly_rate: 40, daily_rate: null, currency: 'EUR' },
        ] })
    })

    test('an emptied hourly rate goes as null', async () => {
        const w = open({ costRates })
        await openRates(w)
        await setIn(rateInputs()[0][0], '')
        mbtn('Save Rates').click(); await flushPromises()
        expect(sentBody().rates[0]).toEqual({ user_id: 10, hourly_rate: null, daily_rate: 200, currency: 'EGP' })
    })

    test('an emptied currency goes as USD', async () => {
        const w = open({ costRates })
        await openRates(w)
        await setIn(rateInputs()[0][2], '')
        mbtn('Save Rates').click(); await flushPromises()
        expect(sentBody().rates[0].currency).toBe('USD')
    })

    test('after saving: window closes, flash shows, then disappears after 3 seconds', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout'] })
        const w = open({ costRates })
        await openRates(w)
        mbtn('Save Rates').click()
        await vi.advanceTimersByTimeAsync(0); await flushPromises()
        expect(modal()).toBeNull()
        expect(w.text()).toContain('Cost rates saved.')
        await vi.advanceTimersByTimeAsync(2900)
        expect(w.text()).toContain('Cost rates saved.')
        await vi.advanceTimersByTimeAsync(200)
        expect(w.text()).not.toContain('Cost rates saved.')
        expect(reload).not.toHaveBeenCalled()
    })

    test('Cancel, ✕ and the background close it without saving', async () => {
        const w = open({ costRates })
        await openRates(w)
        mbtn('Cancel').click(); await tick()
        expect(modal()).toBeNull()
        await openRates(w)
        mbtn('✕').click(); await tick()
        expect(modal()).toBeNull()
        await openRates(w)
        modal().dispatchEvent(new MouseEvent('click', { bubbles: true })); await tick()
        expect(modal()).toBeNull()
        expect(fetch).not.toHaveBeenCalled()
    })

    test('a company with no users still opens the window', async () => {
        const w = open({ companyUsers: [] })
        await openRates(w)
        expect(inModal('tbody tr')).toHaveLength(0)
    })
})
