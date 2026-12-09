// ══════════════════════════════════════════════════════════════════
//  projectsShowPage.test.js
//
//  One project (Pages/Projects/Show.vue), checked by clicking:
//   - header, KPI row, overall progress
//   - task list (badges, overdue, assignees, expand logs) and Kanban
//   - Add / Edit task, Log time, delete task / log
//   - External expenses (table, add, delete, list refreshes)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import Page from '../../resources/js/Pages/Projects/Show.vue'

const norm = (t) => t.replace(/[\s ]+/g, ' ').trim()
let wrappers = []
let refreshData
const company = { id: 5, name: 'Acme Services' }
const users = () => [{ id: 10, name: 'Sara Ali' }, { id: 11, name: 'Omar Fathy' }, { id: 12, name: 'Lina Said' }]
const person = (id, name) => ({ id, name })

const project = () => ({
    id: 3, name: 'Due Diligence', phase: 'Phase 1', status: 'in_progress', currency: 'USD',
    start_date: '2026-04-01', end_date: '2026-06-30',
    total_internal_cost: 1234, total_external_cost: 3766, total_project_cost: 5000,
    tasks: [
        { id: 21, order: 1, name: 'Review accounts', description: 'Check ledger', status: 'in_progress', priority: 'high',
          progress_pct: 50, due_date: '2026-05-01', start_date: '2026-04-01', estimated_days: 5, depends_on_task_id: null,
          assignees: [person(10, 'Sara Ali'), person(11, 'Omar Fathy'), person(12, 'Lina Said'), person(13, 'Karim N')],
          total_hours: 2.5,
          logs: [{ id: 101, user_name: 'Sara Ali', log_date: '2026-04-10', hours: 2.5, progress_pct: 50, notes: 'First pass' }] },
        { id: 22, order: 2, name: 'Write report', description: null, status: 'completed', priority: 'low',
          progress_pct: 100, due_date: '2026-04-01', start_date: null, estimated_days: null, depends_on_task_id: 21,
          assignees: [person(10, 'Sara Ali')], total_hours: 4, logs: [] },
        { id: 23, order: 3, name: 'Sign off', description: '', status: 'blocked', priority: 'medium',
          progress_pct: 0, due_date: null, start_date: null, estimated_days: null, depends_on_task_id: null,
          assignees: [], total_hours: 0, logs: [{ id: 102, user_name: 'Omar Fathy', log_date: '2026-04-12', hours: 1, progress_pct: 0, notes: '' }] },
        { id: 24, order: 4, name: 'Kickoff', description: '', status: 'not_started', priority: 'medium',
          progress_pct: 0, due_date: '2026-07-01', start_date: null, estimated_days: null, depends_on_task_id: null,
          assignees: [], total_hours: 0, logs: [] },
    ],
    expenses: [
        { id: 51, category: 'legal', display_category: null, description: 'SPA review', expense_date: '2026-04-15', amount: 2500, created_by_name: 'Sara Ali' },
        { id: 52, category: 'travel', display_category: 'Cairo trip', description: 'Flights', expense_date: '2026-04-20', amount: 1266, created_by_name: 'Omar Fathy' },
    ],
})

const open = (over = {}) => {
    const w = mount(Page, { props: { company, project: project(), companyUsers: users(), ...over }, attachTo: document.body })
    wrappers.push(w)
    return w
}

beforeEach(() => {
    refreshData = project()
    globalThis.fetch = vi.fn(async () => ({ ok: true, json: async () => refreshData }))
    document.cookie = 'XSRF-TOKEN=tok%3D1'
    vi.spyOn(window, 'confirm').mockReturnValue(true)
})
afterEach(() => {
    wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
    vi.restoreAllMocks(); vi.useRealTimers()
})

const tick = () => new Promise((r) => setTimeout(r))
const btn = (w, text) => w.findAll('button').find((b) => norm(b.text()).includes(text))
const modal = () => document.body.querySelector('.fixed.inset-0')
const inModal = (sel) => [...modal().querySelectorAll(sel)]
const mbtn = (text) => inModal('button').find((b) => norm(b.textContent) === text)
const setIn = async (el, v) => { el.value = v; el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input')); await tick() }
const kpi = (w, title) => norm(w.findAll('p').find((p) => p.text() === title).element.parentElement.textContent)
const rowSel = 'div.flex.items-center.gap-3.px-4.py-3.cursor-pointer'
const taskRow = (w, i) => w.findAll(rowSel)[i]
const taskCard = (w, i) => taskRow(w, i).element.parentElement
const calls = () => fetch.mock.calls.map(([url, o]) => ({ url, method: o?.method ?? 'GET', body: o?.body ? JSON.parse(o.body) : undefined, opts: o }))
const base = '/companies/5/projects/3'
const setNow = (iso) => { vi.useFakeTimers({ toFake: ['Date'] }); vi.setSystemTime(new Date(iso)) }

// ══════════════════════════════════════════════════════════════════
describe('Project — header, KPIs and progress', () => {
    test('shows back link, phase, name and status badge', () => {
        const w = open()
        expect(w.find('h1').text()).toBe('Due Diligence')
        expect(w.text()).toContain('Phase 1')
        expect(w.findAll('a').map((a) => a.attributes('href'))).toContain('/companies/5/projects')
        const badge = w.findAll('span').find((s) => s.text() === 'In Progress' && s.classes().includes('rounded-full'))
        expect(badge.classes()).toContain('text-blue-300')
    })

    test('no phase → no phase line', () => {
        const w = open({ project: { ...project(), phase: null } })
        expect(w.find('.sticky .text-xs.text-blue-400').exists()).toBe(false)
    })

    test('KPI row: tasks, done, hours, internal cost, total cost', () => {
        const w = open()
        expect(kpi(w, 'Tasks')).toContain('4')
        expect(kpi(w, 'Done')).toContain('1')
        expect(kpi(w, 'Hours Logged')).toContain('6.5')
        expect(kpi(w, 'Internal Cost')).toContain('$1,234')
        expect(kpi(w, 'Total Cost')).toContain('$5,000')
    })

    test('the Done count only counts completed tasks', () => {
        const p = project()
        p.tasks[0].status = 'completed'; p.tasks[2].status = 'completed'
        p.tasks[3].status = 'blocked'
        const w = open({ project: p })
        expect(kpi(w, 'Done')).toContain('3')
        expect(kpi(w, 'Done')).not.toContain('1')
    })

    test('money uses the project currency', () => {
        const w = open({ project: { ...project(), currency: 'EGP' } })
        expect(kpi(w, 'Total Cost')).toContain('EGP 5,000')
    })

    test('overall progress is the average of the tasks, rounded', () => {
        const w = open()
        expect(norm(w.text())).toContain('Overall Progress38%')
        expect(w.find('.h-2\\.5 > div').attributes('style')).toContain('width: 38%')
        expect(w.find('.h-2\\.5 > div').classes()).toContain('bg-blue-500')
    })

    test('100% turns the bar green; no tasks is 0%', () => {
        const p = project(); p.tasks.forEach((t) => { t.progress_pct = 100 })
        expect(open({ project: p }).find('.h-2\\.5 > div').classes()).toContain('bg-green-500')
        const none = open({ project: { ...project(), tasks: [] } })
        expect(norm(none.text())).toContain('Overall Progress0%')
    })

    test('start and end dates, with fallbacks', () => {
        let w = open()
        expect(norm(w.text())).toContain('📅 01 Apr 2026')
        expect(norm(w.text())).toContain('🏁 30 Jun 2026')
        w = open({ project: { ...project(), start_date: null, end_date: null } })
        expect(norm(w.text())).toContain('📅 No start date')
        expect(norm(w.text())).toContain('🏁 No end date')
    })

    test('List is the starting view; Kanban switches and back', async () => {
        const w = open()
        expect(btn(w, 'List').classes()).toContain('bg-blue-600')
        expect(w.findAll(rowSel)).toHaveLength(4)
        await btn(w, 'Kanban').trigger('click')
        expect(btn(w, 'Kanban').classes()).toContain('bg-blue-600')
        expect(btn(w, 'List').classes()).not.toContain('bg-blue-600')
        expect(w.findAll(rowSel)).toHaveLength(0)
        await btn(w, 'List').trigger('click')
        expect(w.findAll(rowSel)).toHaveLength(4)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Project — task list', () => {
    test('each row shows order, name, description, priority, status, progress, hours', () => {
        const w = open()
        const t = norm(taskRow(w, 0).text())
        expect(t).toContain('1')
        expect(t).toContain('Review accounts')
        expect(t).toContain('Check ledger')
        expect(t).toContain('high')
        expect(t).toContain('In Progress')
        expect(t).toContain('50%')
        expect(t).toContain('⏱ 2.5h')
        expect(taskRow(w, 0).find('.h-1\\.5 > div').attributes('style')).toContain('width: 50%')
    })

    test('a completed task says Done; dependencies name the order number', () => {
        const w = open()
        expect(norm(taskRow(w, 1).text())).toContain('Done')
        expect(norm(taskRow(w, 1).text())).toContain('← depends on #1')
        expect(norm(taskRow(w, 0).text())).not.toContain('depends on')
    })

    test('status dot colours', () => {
        const w = open()
        const dot = (i) => taskRow(w, i).find('span.w-2\\.5.h-2\\.5').classes()
        expect(dot(0)).toContain('bg-blue-500')
        expect(dot(1)).toContain('bg-green-500')
        expect(dot(2)).toContain('bg-red-500')
        expect(dot(3)).toContain('bg-gray-600')
    })

    test('priority colours', () => {
        const w = open()
        const pr = (i) => taskRow(w, i).findAll('span').find((s) => ['high', 'low', 'medium'].includes(s.text())).classes()
        expect(pr(0)).toContain('text-red-300')
        expect(pr(1)).toContain('text-gray-400')
        expect(pr(2)).toContain('text-yellow-300')
    })

    test('overdue dates are red, unless the task is completed; no date shows a dash', () => {
        setNow('2026-06-01T12:00:00Z')
        const w = open()
        const due = (i) => taskRow(w, i).findAll('span').find((s) => s.classes().includes('flex-shrink-0') && /^\d{2} \w{3} \d{4}$|^—$/.test(s.text()))
        expect(due(0).text()).toBe('01 May 2026')
        expect(due(0).classes()).toContain('text-red-400')
        expect(due(1).classes()).not.toContain('text-red-400')
        expect(due(2).text()).toBe('—')
        expect(due(3).classes()).not.toContain('text-red-400')
    })

    test('up to 3 assignee initials, then +N', () => {
        const w = open()
        const avatars = taskRow(w, 0).findAll('[title]').filter((e) => ['Sara Ali', 'Omar Fathy', 'Lina Said', 'Karim N'].includes(e.attributes('title')))
        expect(avatars.map((a) => a.text())).toEqual(['S', 'O', 'L'])
        expect(norm(taskRow(w, 0).text())).toContain('+1')
        expect(norm(taskRow(w, 1).text())).not.toContain('+')
    })

    test('no tasks → hint', () => {
        const w = open({ project: { ...project(), tasks: [] } })
        expect(w.text()).toContain('No tasks yet — click "Add Task" to get started')
    })

    test('clicking a row opens its time logs; clicking again closes', async () => {
        const w = open()
        await taskRow(w, 0).trigger('click')
        let t = norm(taskCard(w, 0).textContent)
        expect(t).toContain('Sara Ali')
        expect(t).toContain('10 Apr 2026')
        expect(t).toContain('2.5h')
        expect(t).toContain('→ 50% progress')
        expect(t).toContain('First pass')
        await taskRow(w, 0).trigger('click')
        expect(norm(taskCard(w, 0).textContent)).not.toContain('First pass')
    })

    test('a task without logs says so; a log without progress or notes shows neither', async () => {
        const w = open()
        await taskRow(w, 1).trigger('click')
        expect(taskCard(w, 1).textContent).toContain('No time logs yet')
        await taskRow(w, 2).trigger('click')
        const t = norm(taskCard(w, 2).textContent)
        expect(t).toContain('Omar Fathy')
        expect(t).not.toContain('% progress')
    })

    test('the row buttons do not open or close the logs', async () => {
        const w = open()
        await taskRow(w, 0).find('button[title="Edit task"]').trigger('click')
        expect(norm(taskCard(w, 0).textContent)).not.toContain('First pass')
        modal().querySelector('button').click(); await tick()
    })

    test('✕ on a log deletes it and refreshes the project', async () => {
        const w = open()
        await taskRow(w, 0).trigger('click')
        const del = taskCard(w, 0).querySelector('.ml-auto'); del.click(); await flushPromises()
        const c = calls()
        expect(c[0]).toMatchObject({ url: `${base}/tasks/21/logs/101`, method: 'DELETE' })
        expect(c[0].opts.headers['X-XSRF-TOKEN']).toBe('tok=1')
        expect(c[1]).toMatchObject({ url: `${base}/refresh`, method: 'GET' })
    })

    test('the refreshed data replaces what is on screen', async () => {
        const w = open()
        refreshData = { ...project(), tasks: project().tasks.slice(0, 2) }
        await taskRow(w, 0).trigger('click')
        taskCard(w, 0).querySelector('.ml-auto').click(); await flushPromises()
        expect(w.findAll(rowSel)).toHaveLength(2)
        expect(kpi(w, 'Tasks')).toContain('2')
    })

    test('deleting a task asks first; No does nothing', async () => {
        window.confirm.mockReturnValue(false)
        const w = open()
        await taskRow(w, 0).find('button[title="Delete"]').trigger('click')
        expect(window.confirm).toHaveBeenCalledWith('Delete this task and all its time logs?')
        expect(fetch).not.toHaveBeenCalled()
    })

    test('deleting a task sends DELETE then refreshes', async () => {
        const w = open()
        await taskRow(w, 2).find('button[title="Delete"]').trigger('click'); await flushPromises()
        expect(calls().map((c) => [c.method, c.url])).toEqual([['DELETE', `${base}/tasks/23`], ['GET', `${base}/refresh`]])
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Project — Kanban', () => {
    const open2 = async () => { const w = open(); await btn(w, 'Kanban').trigger('click'); return w }
    const cols = (w) => w.findAll('.grid.grid-cols-2.md\\:grid-cols-4 > div')

    test('four columns with counts', async () => {
        const w = await open2()
        expect(cols(w).map((c) => norm(c.find('.px-4.py-3').text()))).toEqual(['Not Started1', 'In Progress1', 'Blocked1', 'Completed1'])
    })

    test('a card shows name, priority initial, due date and hours', async () => {
        const w = await open2()
        const t = norm(cols(w)[1].text())
        expect(t).toContain('Review accounts')
        expect(t).toContain('H')
        expect(t).toContain('01 May 2026')
        expect(t).toContain('⏱ 2.5h')
        expect(cols(w)[1].find('.h-1 > div').attributes('style')).toContain('width: 50%')
    })

    test('a task is in the column of its status', async () => {
        const w = await open2()
        expect(cols(w)[0].text()).toContain('Kickoff')
        expect(cols(w)[2].text()).toContain('Sign off')
        expect(cols(w)[3].text()).toContain('Write report')
    })

    test('an empty column says "No tasks"', async () => {
        const p = project(); p.tasks = p.tasks.filter((t) => t.status !== 'blocked')
        const w = open({ project: p }); await btn(w, 'Kanban').trigger('click')
        expect(cols(w)[2].text()).toContain('No tasks')
    })

    test('a card with no due date shows a dash', async () => {
        const w = await open2()
        expect(norm(cols(w)[2].text())).toContain('—')
    })

    test('the card buttons open Log Time and Edit Task', async () => {
        const w = await open2()
        cols(w)[1].findAll('.opacity-0 button')[0].element.click(); await tick()
        expect(modal().querySelector('h3').textContent).toBe('Log Time')
        mbtn('Cancel').click(); await tick()
        cols(w)[1].findAll('.opacity-0 button')[1].element.click(); await tick()
        expect(modal().querySelector('h3').textContent).toBe('Edit Task')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Project — add and edit a task', () => {
    test('Add Task opens an empty form with the defaults', async () => {
        const w = open()
        await btn(w, 'Add Task').trigger('click')
        expect(modal().querySelector('h3').textContent).toBe('Add Task')
        expect(inModal('input[type=text]')[0].value).toBe('')
        const [status, priority, depends] = inModal('select')
        expect([status.value, priority.value]).toEqual(['not_started', 'medium'])
        expect(depends.selectedOptions[0].text).toBe('— None —')
        expect(inModal('input[type=number]').map((i) => i.value)).toEqual(['', '0'])
        expect(mbtn('Add Task')).toBeTruthy()
    })

    test('the Depends On list shows every task, and is hidden for a project without tasks', async () => {
        let w = open()
        await btn(w, 'Add Task').trigger('click')
        expect(inModal('select')[2].options.length).toBe(5)
        expect(norm(inModal('select')[2].options[1].text)).toBe('#1 Review accounts')
        w.unmount(); document.body.innerHTML = ''
        w = open({ project: { ...project(), tasks: [] } })
        await btn(w, 'Add Task').trigger('click')
        expect(inModal('select')).toHaveLength(2)
    })

    test('an empty name sends nothing', async () => {
        const w = open()
        await btn(w, 'Add Task').trigger('click')
        mbtn('Add Task').click(); await flushPromises()
        expect(fetch).not.toHaveBeenCalled()
        expect(modal()).not.toBeNull()
    })

    test('assignee pills toggle on and off', async () => {
        const w = open()
        await btn(w, 'Add Task').trigger('click')
        const pill = (n) => inModal('button').find((b) => norm(b.textContent).endsWith(n))
        pill('Sara Ali').click(); await tick()
        expect(pill('Sara Ali').className).toContain('bg-blue-600')
        expect(pill('Omar Fathy').className).not.toContain('bg-blue-600')
        pill('Sara Ali').click(); await tick()
        expect(pill('Sara Ali').className).not.toContain('bg-blue-600')
    })

    test('Add Task posts the form, closes, then refreshes', async () => {
        const w = open()
        await btn(w, 'Add Task').trigger('click')
        await setIn(inModal('input[type=text]')[0], 'Prepare data room')
        await setIn(inModal('textarea')[0], 'All contracts')
        await setIn(inModal('select')[0], 'in_progress')
        await setIn(inModal('select')[1], 'high')
        const [s, d] = inModal('input[type=date]'); await setIn(s, '2026-05-01'); await setIn(d, '2026-05-20')
        const [est, pct] = inModal('input[type=number]'); await setIn(est, '4'); await setIn(pct, '10')
        inModal('select')[2].value = '22'; inModal('select')[2].dispatchEvent(new Event('change')); await tick()
        inModal('button').find((b) => norm(b.textContent).endsWith('Omar Fathy')).click(); await tick()
        refreshData = { ...project(), tasks: [...project().tasks, { ...project().tasks[3], id: 25, order: 5, name: 'Prepare data room' }] }
        mbtn('Add Task').click(); await flushPromises()
        const c = calls()
        expect(c[0].url).toBe(`${base}/tasks`)
        expect(c[0].method).toBe('POST')
        expect(c[0].body).toEqual({ name: 'Prepare data room', description: 'All contracts', status: 'in_progress', priority: 'high',
            estimated_days: 4, start_date: '2026-05-01', due_date: '2026-05-20', progress_pct: 10, depends_on_task_id: 22, assignee_ids: [11] })
        expect(c[1]).toMatchObject({ url: `${base}/refresh`, method: 'GET' })
        expect(modal()).toBeNull()
        expect(kpi(w, 'Tasks')).toContain('5')
    })

    test('Saving... shows while the request runs', async () => {
        let done
        globalThis.fetch = vi.fn((u, o) => o?.method === 'POST' ? new Promise((r) => { done = r }) : Promise.resolve({ ok: true, json: async () => refreshData }))
        const w = open()
        await btn(w, 'Add Task').trigger('click')
        await setIn(inModal('input[type=text]')[0], 'Slow')
        mbtn('Add Task').click(); await tick()
        const b = mbtn('Saving...')
        expect(b.disabled).toBe(true)
        done({ ok: true }); await flushPromises()
        expect(modal()).toBeNull()
    })

    test('Cancel, ✕ and the background close it and forget what was typed', async () => {
        const w = open()
        await btn(w, 'Add Task').trigger('click')
        await setIn(inModal('input[type=text]')[0], 'Half typed')
        mbtn('Cancel').click(); await tick()
        expect(modal()).toBeNull()
        await btn(w, 'Add Task').trigger('click')
        expect(inModal('input[type=text]')[0].value).toBe('')
        mbtn('✕').click(); await tick()
        expect(modal()).toBeNull()
        await btn(w, 'Add Task').trigger('click')
        modal().dispatchEvent(new MouseEvent('click', { bubbles: true })); await tick()
        expect(modal()).toBeNull()
        expect(fetch).not.toHaveBeenCalled()
    })

    test('Edit Task opens filled in with the task', async () => {
        const w = open()
        await taskRow(w, 0).find('button[title="Edit task"]').trigger('click')
        expect(modal().querySelector('h3').textContent).toBe('Edit Task')
        expect(inModal('input[type=text]')[0].value).toBe('Review accounts')
        expect(inModal('textarea')[0].value).toBe('Check ledger')
        expect(inModal('select')[0].value).toBe('in_progress')
        expect(inModal('select')[1].value).toBe('high')
        expect(inModal('input[type=date]').map((d) => d.value)).toEqual(['2026-04-01', '2026-05-01'])
        expect(inModal('input[type=number]').map((i) => i.value)).toEqual(['5', '50'])
        const on = inModal('button').filter((b) => b.className.includes('bg-blue-600') && b.className.includes('border-blue-500'))
        expect(on.map((b) => norm(b.textContent).slice(1).trim())).toEqual(['Sara Ali', 'Omar Fathy', 'Lina Said'])
        expect(mbtn('Update Task')).toBeTruthy()
    })

    test('editing a task that depends on another pre-selects it, and leaves itself out of the list', async () => {
        const w = open()
        await taskRow(w, 1).find('button[title="Edit task"]').trigger('click')
        const dep = inModal('select')[2]
        expect(dep.value).toBe('21')
        expect([...dep.options].map((o) => norm(o.text))).toEqual(['— None —', '#1 Review accounts', '#3 Sign off', '#4 Kickoff'])
    })

    test('Update Task sends a PUT for that task, then refreshes', async () => {
        const w = open()
        await taskRow(w, 0).find('button[title="Edit task"]').trigger('click')
        await setIn(inModal('input[type=text]')[0], 'Review accounts v2')
        mbtn('Update Task').click(); await flushPromises()
        const c = calls()
        expect(c[0]).toMatchObject({ url: `${base}/tasks/21`, method: 'PUT' })
        expect(c[0].body).toMatchObject({ name: 'Review accounts v2', status: 'in_progress', depends_on_task_id: null, assignee_ids: [10, 11, 12, 13] })
        expect(c[1].url).toBe(`${base}/refresh`)
        expect(modal()).toBeNull()
    })

    test('after editing, Add Task starts blank', async () => {
        const w = open()
        await taskRow(w, 0).find('button[title="Edit task"]').trigger('click')
        mbtn('Cancel').click(); await tick()
        await btn(w, 'Add Task').trigger('click')
        expect(modal().querySelector('h3').textContent).toBe('Add Task')
        expect(inModal('input[type=text]')[0].value).toBe('')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Project — log time', () => {
    const openLog = async (w, i = 0) => { await taskRow(w, i).find('button[title="Log time"]').trigger('click') }

    test('opens with today, no hours, the task name and its current progress', async () => {
        setNow('2026-06-01T12:00:00Z')
        const w = open()
        await openLog(w, 0)
        expect(modal().querySelector('h3').textContent).toBe('Log Time')
        expect(norm(modal().textContent)).toContain('Review accounts')
        expect(inModal('input[type=date]')[0].value).toBe('2026-06-01')
        expect(inModal('input[type=number]')[0].value).toBe('')
        expect(inModal('input[type=range]')[0].value).toBe('50')
        expect(norm(modal().textContent)).toContain('50%')
    })

    test('missing hours sends nothing', async () => {
        const w = open()
        await openLog(w)
        mbtn('Log Time').click(); await flushPromises()
        expect(fetch).not.toHaveBeenCalled()
        expect(modal()).not.toBeNull()
    })

    test('missing date sends nothing', async () => {
        const w = open()
        await openLog(w)
        await setIn(inModal('input[type=number]')[0], '2')
        await setIn(inModal('input[type=date]')[0], '')
        mbtn('Log Time').click(); await flushPromises()
        expect(fetch).not.toHaveBeenCalled()
    })

    test('Log Time posts to that task, closes and refreshes', async () => {
        const w = open()
        await openLog(w, 1)
        await setIn(inModal('input[type=date]')[0], '2026-05-03')
        await setIn(inModal('input[type=number]')[0], '3.5')
        await setIn(inModal('input[type=range]')[0], '80')
        await setIn(inModal('textarea')[0], 'Wrote summary')
        expect(norm(modal().textContent)).toContain('80%')
        mbtn('Log Time').click(); await flushPromises()
        const c = calls()
        expect(c[0]).toMatchObject({ url: `${base}/tasks/22/logs`, method: 'POST' })
        expect(c[0].body).toEqual({ log_date: '2026-05-03', hours: 3.5, notes: 'Wrote summary', progress_pct: '80' })
        expect(c[1].url).toBe(`${base}/refresh`)
        expect(modal()).toBeNull()
    })

    test('Cancel, ✕ and the background close it', async () => {
        const w = open()
        await openLog(w)
        mbtn('Cancel').click(); await tick()
        expect(modal()).toBeNull()
        await openLog(w)
        mbtn('✕').click(); await tick()
        expect(modal()).toBeNull()
        await openLog(w)
        modal().dispatchEvent(new MouseEvent('click', { bubbles: true })); await tick()
        expect(modal()).toBeNull()
        expect(fetch).not.toHaveBeenCalled()
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Project — external expenses', () => {
    test('the table shows category, description, date, amount and who added it', () => {
        const w = open()
        const rows = w.findAll('tbody tr').map((r) => r.findAll('td').map((c) => norm(c.text())))
        expect(rows[0].slice(0, 5)).toEqual(['legal', 'SPA review', '15 Apr 2026', '$2,500', 'Sara Ali'])
        expect(rows[1].slice(0, 5)).toEqual(['Cairo trip', 'Flights', '20 Apr 2026', '$1,266', 'Omar Fathy'])
    })

    test('a custom label replaces the category name, which keeps its colour', () => {
        const w = open()
        const badge = (i) => w.findAll('tbody tr')[i].find('span')
        expect(badge(0).classes()).toContain('text-red-300')
        expect(badge(1).classes()).toContain('text-green-300')
    })

    test('totals: external in the header, internal and project in the footer', () => {
        const w = open()
        expect(norm(w.text())).toContain('Total External$3,766')
        const foot = norm(w.find('tfoot').text())
        expect(foot).toContain('Total Internal Labor + External')
        expect(foot).toContain('Internal: $1,234')
        expect(foot).toContain('$5,000')
    })

    test('no expenses → message and no table', () => {
        const w = open({ project: { ...project(), expenses: [] } })
        expect(w.text()).toContain('No external expenses logged yet')
        expect(w.find('table').exists()).toBe(false)
    })

    test('the ✕ asks first; No does nothing', async () => {
        window.confirm.mockReturnValue(false)
        const w = open()
        await w.findAll('tbody tr')[0].find('button').trigger('click')
        expect(window.confirm).toHaveBeenCalledWith('Delete this expense?')
        expect(fetch).not.toHaveBeenCalled()
    })

    test('Yes sends DELETE for that expense, then refreshes', async () => {
        const w = open()
        refreshData = { ...project(), expenses: [project().expenses[0]] }
        await w.findAll('tbody tr')[1].find('button').trigger('click'); await flushPromises()
        expect(calls().map((c) => [c.method, c.url])).toEqual([['DELETE', `${base}/expenses/52`], ['GET', `${base}/refresh`]])
        expect(w.findAll('tbody tr')).toHaveLength(1)
    })

    test('Add Expense opens a form with the category groups and Consultant first', async () => {
        const w = open()
        await btn(w, 'Add Expense').trigger('click')
        expect(modal().querySelector('h3').textContent).toBe('Add External Expense')
        const sel = inModal('select')[0]
        expect(sel.value).toBe('consultant')
        expect([...sel.querySelectorAll('optgroup')].map((g) => g.label)).toEqual(['People', 'Technology', 'Operations', 'Commercial', 'Finance & Admin', 'Other'])
        expect(sel.options.length).toBe(19)
    })

    test('the label hint follows the category; a custom label is previewed', async () => {
        const w = open()
        await btn(w, 'Add Expense').trigger('click')
        const label = () => inModal('input[type=text]')[0]
        expect(label().placeholder).toBe('McKinsey Strategy Review')
        await setIn(inModal('select')[0], 'travel')
        expect(label().placeholder).toBe('Board Meeting — Dubai')
        expect(modal().textContent).not.toContain('Will display as')
        await setIn(label(), 'Cairo trip')
        expect(norm(modal().textContent)).toContain('Will display as: Cairo trip')
    })

    test.each([
        ['', '100', '2026-05-01'],
        ['Fee', '', '2026-05-01'],
        ['Fee', '100', ''],
    ])('missing field (%j, %j, %j) sends nothing', async (desc, amount, date) => {
        const w = open()
        await btn(w, 'Add Expense').trigger('click')
        await setIn(inModal('input[type=text]')[1], desc)
        await setIn(inModal('input[type=number]')[0], amount)
        await setIn(inModal('input[type=date]')[0], date)
        mbtn('Add Expense').click(); await flushPromises()
        expect(fetch).not.toHaveBeenCalled()
        expect(modal()).not.toBeNull()
    })

    test('Add Expense posts it, closes, and the new expense shows up in the table', async () => {
        const w = open()
        await btn(w, 'Add Expense').trigger('click')
        await setIn(inModal('select')[0], 'legal')
        await setIn(inModal('input[type=text]')[0], 'Notary')
        await setIn(inModal('input[type=text]')[1], 'Notary stamp')
        await setIn(inModal('input[type=number]')[0], '75.5')
        await setIn(inModal('input[type=date]')[0], '2026-05-02')
        refreshData = { ...project(), expenses: [...project().expenses, { id: 53, category: 'legal', display_category: 'Notary', description: 'Notary stamp', expense_date: '2026-05-02', amount: 76, created_by_name: 'Me' }] }
        mbtn('Add Expense').click(); await flushPromises()
        const c = calls()
        expect(c[0]).toMatchObject({ url: `${base}/expenses`, method: 'POST' })
        expect(c[0].body).toEqual({ category: 'legal', custom_category: 'Notary', description: 'Notary stamp', amount: 75.5, expense_date: '2026-05-02' })
        expect(modal()).toBeNull()
        expect(c[1]).toMatchObject({ url: `${base}/refresh`, method: 'GET' })
        expect(w.findAll('tbody tr')).toHaveLength(3)
    })

    test('the form is empty again the next time it opens', async () => {
        const w = open()
        await btn(w, 'Add Expense').trigger('click')
        await setIn(inModal('input[type=text]')[1], 'Fee')
        await setIn(inModal('input[type=number]')[0], '10')
        await setIn(inModal('input[type=date]')[0], '2026-05-02')
        mbtn('Add Expense').click(); await flushPromises()
        await btn(w, 'Add Expense').trigger('click')
        expect(inModal('input[type=text]')[1].value).toBe('')
        expect(inModal('input[type=number]')[0].value).toBe('')
        expect(inModal('select')[0].value).toBe('consultant')
    })

    test('Cancel, ✕ and the background close it', async () => {
        const w = open()
        await btn(w, 'Add Expense').trigger('click')
        mbtn('Cancel').click(); await tick()
        expect(modal()).toBeNull()
        await btn(w, 'Add Expense').trigger('click')
        mbtn('✕').click(); await tick()
        expect(modal()).toBeNull()
        await btn(w, 'Add Expense').trigger('click')
        modal().dispatchEvent(new MouseEvent('click', { bubbles: true })); await tick()
        expect(modal()).toBeNull()
        expect(fetch).not.toHaveBeenCalled()
    })
})
