// ══════════════════════════════════════════════════════════════════
//  tasksPage.test.js
//
//  My Tasks (Tasks/Index.vue), checked by clicking and typing:
//   - header counts, the five summary cards, status / priority pills, search
//   - task cards: badges, due / start / planned days, overdue, delay, done
//   - quick status circle (cycles through the stages and tells the server)
//   - New Task / Edit Task box: start values, name required, end date
//     worked out from start + days, actual timeline, delay message,
//     completion notes, company list limited to the user's own company
//   - save and delete: what is sent, and how the list changes afterwards
//  The server is replaced by a recorder (fetch), so nothing leaves the test.
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    return {
        ...h.inertiaMock,
        usePage: () => ({ props: { auth: { user: globalThis.__authUser ?? { role: 'company_admin' } }, flash: {} } }),
    }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import Tasks from '../../resources/js/Pages/Tasks/Index.vue'

const fetchCalls = []
let nextResponse
beforeEach(() => {
    fetchCalls.length = 0
    nextResponse = (url, opts) => ({ success: true })
    globalThis.fetch = vi.fn(async (url, opts) => {
        fetchCalls.push({ url, method: opts?.method, headers: opts?.headers, body: opts?.body ? JSON.parse(opts.body) : null })
        const data = nextResponse(url, opts)
        return { json: async () => data }
    })
})

let wrappers = []
function open(props = {}) {
    const w = mount(Tasks, {
        props: { tasks: tasks(), companies: companies, counts: counts(), ...props },
        global: { stubs: { teleport: true } },
        attachTo: document.body,
    })
    wrappers.push(w)
    return w
}
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = ''; delete globalThis.__authUser })

const norm = (t) => t.replace(/\s+/g, ' ').trim()
const companies = [{ id: 1, name: 'Acme' }, { id: 2, name: 'Beta' }]
const tasks = () => [
    { id: 1, title: 'Prepare budget', description: 'Annual budget draft', priority: 'high', status: 'in_progress', company_id: 1, company_name: 'Acme',
      expected_start_date: '2026-03-02', expected_end_date: '2026-03-10', expected_duration_days: 9, is_overdue: true, is_due_today: false, delay_days: 3,
      actual_start_date: null, actual_end_date: null, reminder_enabled: true },
    { id: 2, title: 'Call the bank', description: null, priority: 'medium', status: 'not_started', company_id: null, company_name: null,
      expected_start_date: null, expected_end_date: '2026-05-20', expected_duration_days: null, is_overdue: false, is_due_today: true, delay_days: null, reminder_enabled: false },
    { id: 3, title: 'Send invoices', description: 'March invoices', priority: 'low', status: 'completed', company_id: null, company_name: null,
      expected_start_date: null, expected_end_date: null, expected_duration_days: null, is_overdue: false, is_due_today: false, delay_days: -2,
      actual_end_date: '2026-02-26', reminder_enabled: true, completion_notes: 'All sent' },
    { id: 4, title: 'Old idea', description: '', priority: 'low', status: 'cancelled', company_id: null, company_name: null,
      expected_start_date: null, expected_end_date: null, expected_duration_days: null, is_overdue: false, is_due_today: false, delay_days: 0, reminder_enabled: false },
]
const counts = () => ({ total: 4, not_started: 1, in_progress: 1, completed: 1, overdue: 1, due_today: 1 })

const cards = (w) => w.findAll('.space-y-3 > div')
const titles = (w) => w.findAll('p.font-semibold.text-sm').map((p) => p.text())
const btn = (w, text) => w.findAll('button').find((b) => norm(b.text()) === text)
const pill = (w, text) => w.findAll('.bg-\\[\\#112240\\].rounded-lg.p-1 button').find((b) => norm(b.text()) === text)
const kpi = (w, label) => w.findAll('.cursor-pointer').find((c) => c.find('p').text().toLowerCase() === label.toLowerCase())
const modalOf = (w) => w.find('.max-w-2xl')
const field = (w, label) => {
    const lab = w.findAll('label').find((l) => norm(l.text()).startsWith(label))
    return lab.element.parentElement.querySelector('input, select, textarea')
}
const setField = async (w, label, value) => {
    const el = field(w, label)
    el.value = value
    await el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }))
    if (el.type === 'date') await el.dispatchEvent(new Event('change', { bubbles: true }))
    await flushPromises()
}

// ══════════════════════════════════════════════════════════════════
describe('Tasks — header and summary cards', () => {
    test('shows the task count with overdue and due-today notes', () => {
        const w = open()
        const t = norm(w.text())
        expect(t).toContain('My Tasks')
        expect(t).toContain('4 tasks')
        expect(t).toContain('1 overdue')
        expect(t).toContain('1 due today')
    })

    test('one task is singular; no notes when nothing is late', () => {
        const w = open({ tasks: [tasks()[1]], counts: { total: 1, in_progress: 0, completed: 0, overdue: 0, due_today: 0 } })
        const t = norm(w.text())
        expect(t).toContain('1 task ·')
        expect(t).not.toContain('1 tasks')
        expect(t).not.toContain('overdue')
        expect(t).not.toContain('due today')
    })

    test('five cards with the right numbers', () => {
        const w = open()
        const values = w.findAll('.grid-cols-2 .cursor-pointer').map((c) => [c.find('p').text(), c.findAll('p')[1].text()])
        expect(values).toEqual([['Total', '4'], ['In Progress', '1'], ['Completed', '1'], ['Overdue', '1'], ['Due Today', '1']])
    })

    test('clicking a card filters the list', async () => {
        const w = open()
        await kpi(w, 'Completed').trigger('click')
        expect(titles(w)).toEqual(['Send invoices'])
        await kpi(w, 'In Progress').trigger('click')
        expect(titles(w)).toEqual(['Prepare budget'])
        await kpi(w, 'Overdue').trigger('click')
        expect(titles(w)).toEqual(['Prepare budget'])
        await kpi(w, 'Due Today').trigger('click')
        expect(titles(w)).toEqual(['Call the bank'])
        await kpi(w, 'Total').trigger('click')
        expect(titles(w)).toHaveLength(4)
    })

    test('the chosen card is highlighted', async () => {
        const w = open()
        await kpi(w, 'Completed').trigger('click')
        expect(kpi(w, 'Completed').classes()).toContain('border-blue-500')
        expect(kpi(w, 'Total').classes()).not.toContain('border-blue-500')
    })
})

describe('Tasks — filters and search', () => {
    test('all four tasks show at first, newest first as sent', () => {
        expect(titles(open())).toEqual(['Prepare budget', 'Call the bank', 'Send invoices', 'Old idea'])
    })

    test('status pills', async () => {
        const w = open()
        await pill(w, '⭕ Not Started').trigger('click')
        expect(titles(w)).toEqual(['Call the bank'])
        await pill(w, '🔵 In Progress').trigger('click')
        expect(titles(w)).toEqual(['Prepare budget'])
        await pill(w, '✅ Completed').trigger('click')
        expect(titles(w)).toEqual(['Send invoices'])
        await pill(w, '🔴 Overdue').trigger('click')
        expect(titles(w)).toEqual(['Prepare budget'])
        await pill(w, 'All').trigger('click')
        expect(titles(w)).toHaveLength(4)
    })

    test('priority pills', async () => {
        const w = open()
        await pill(w, '🔴 High').trigger('click')
        expect(titles(w)).toEqual(['Prepare budget'])
        await pill(w, '🟡 Medium').trigger('click')
        expect(titles(w)).toEqual(['Call the bank'])
        await pill(w, '🟢 Low').trigger('click')
        expect(titles(w)).toEqual(['Send invoices', 'Old idea'])
        await pill(w, 'All Priority').trigger('click')
        expect(titles(w)).toHaveLength(4)
    })

    test('search looks in the title and the description, ignoring capitals', async () => {
        const w = open()
        const box = w.find('input[placeholder*="Search"]')
        await box.setValue('BANK')
        expect(titles(w)).toEqual(['Call the bank'])
        await box.setValue('march invoices')
        expect(titles(w)).toEqual(['Send invoices'])
        await box.setValue('')
        expect(titles(w)).toHaveLength(4)
    })

    test('status, priority and search work together', async () => {
        const w = open()
        await pill(w, '🟢 Low').trigger('click')
        await w.find('input[placeholder*="Search"]').setValue('old')
        expect(titles(w)).toEqual(['Old idea'])
    })

    test('no tasks at all → invitation with an Add First Task button that opens the box', async () => {
        const w = open({ tasks: [], counts: { total: 0 } })
        expect(w.text()).toContain('No tasks found')
        expect(w.text()).toContain('Click "New Task" to add your first task.')
        await btn(w, '+ Add First Task').trigger('click')
        expect(w.text()).toContain('Task Name *')
    })

    test('filters hide everything → "adjust the filters" and no add button', async () => {
        const w = open()
        await w.find('input[placeholder*="Search"]').setValue('zzz')
        expect(w.text()).toContain('No tasks found')
        expect(w.text()).toContain('Try adjusting the filters.')
        expect(btn(w, '+ Add First Task')).toBeUndefined()
    })
})

describe('Tasks — cards', () => {
    test('priority and status badges use readable words', () => {
        const t = norm(open().text())
        expect(t).toContain('🔴 High')
        expect(t).toContain('🟡 Medium')
        expect(t).toContain('🟢 Low')
        expect(t).toContain('🔵 In Progress')
        expect(t).toContain('⭕ Not Started')
        expect(t).toContain('✅ Done')
        expect(t).toContain('❌ Cancelled')
    })

    test('description shows only when there is one', () => {
        const w = open()
        expect(cards(w)[0].text()).toContain('Annual budget draft')
        expect(cards(w)[1].findAll('p.line-clamp-2')).toHaveLength(0)
        expect(cards(w)[3].findAll('p.line-clamp-2')).toHaveLength(0)
    })

    test('due date, start date, planned days and company', () => {
        const w = open()
        const t = norm(cards(w)[0].text())
        expect(t).toMatch(/Due: \d{2} Mar 2026/)
        expect(t).toMatch(/Start: \d{2} Mar 2026/)
        expect(t).toContain('9d planned')
        expect(t).toContain('Acme')
    })

    test('overdue and due-today are flagged in red and amber', () => {
        const w = open()
        expect(cards(w)[0].text()).toContain('Overdue')
        expect(cards(w)[0].classes()).toContain('border-red-700/60')
        expect(cards(w)[1].text()).toContain('Today!')
        expect(cards(w)[1].classes()).toContain('border-amber-600/60')
        expect(cards(w)[2].text()).not.toContain('Overdue')
    })

    test('delay: days late, days early, nothing when on time or unknown', () => {
        const w = open()
        expect(norm(cards(w)[0].text())).toContain('+3d delay')
        expect(norm(cards(w)[2].text())).toContain('2d early')
        expect(norm(cards(w)[3].text())).not.toContain('delay')
        expect(norm(cards(w)[3].text())).not.toContain('early')
        expect(norm(cards(w)[1].text())).not.toContain('delay')
    })

    test('a completed task shows its completion date and a struck-through title', () => {
        const w = open()
        expect(norm(cards(w)[2].text())).toMatch(/Completed: \d{2} Feb 2026/)
        expect(cards(w)[2].find('p.font-semibold').classes()).toContain('line-through')
        expect(cards(w)[0].find('p.font-semibold').classes()).not.toContain('line-through')
    })
})

describe('Tasks — status circle', () => {
    const circle = (w, i) => cards(w)[i].find('button.rounded-full')

    test('not started → in progress, tells the server, updates the card and the numbers', async () => {
        const w = open()
        await circle(w, 1).trigger('click')
        await flushPromises()
        expect(fetchCalls).toHaveLength(1)
        expect(fetchCalls[0]).toMatchObject({ url: '/tasks/2/status', method: 'PATCH' })
        expect(fetchCalls[0].body).toEqual({ status: 'in_progress' })
        expect(norm(cards(w)[1].text())).toContain('🔵 In Progress')
        expect(kpi(w, 'In Progress').findAll('p')[1].text()).toBe('2')
    })

    test('in progress → completed → not started again', async () => {
        const w = open()
        await circle(w, 0).trigger('click'); await flushPromises()
        expect(fetchCalls[0].body.status).toBe('completed')
        expect(kpi(w, 'Completed').findAll('p')[1].text()).toBe('2')
        await circle(w, 0).trigger('click'); await flushPromises()
        expect(fetchCalls[1].body.status).toBe('not_started')
    })

    test('a cancelled task goes back to not started', async () => {
        const w = open()
        await circle(w, 3).trigger('click'); await flushPromises()
        expect(fetchCalls[0].body.status).toBe('not_started')
    })

    test('the safety token from the cookie is sent along', async () => {
        document.cookie = 'XSRF-TOKEN=abc%3D123'
        const w = open()
        await circle(w, 1).trigger('click'); await flushPromises()
        expect(fetchCalls[0].headers['X-XSRF-TOKEN']).toBe('abc=123')
        document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
    })

    test('the circle colour follows the status', () => {
        const w = open()
        expect(circle(w, 2).classes()).toContain('bg-green-500')
        expect(circle(w, 0).classes().join(' ')).toContain('border-blue-500')
        expect(circle(w, 1).classes().join(' ')).toContain('border-gray-600')
    })
})

describe('Tasks — new task box', () => {
    test('opens empty with the right title, defaults and no actual timeline', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        expect(w.find('h2').text()).toBe('New Task')
        expect(field(w, 'Task Name').value).toBe('')
        expect(field(w, 'Priority').value).toBe('medium')
        expect(field(w, 'Status').value).toBe('not_started')
        expect(w.text()).not.toContain('Actual Timeline')
        expect(w.text()).not.toContain('Completion Notes')
        expect(btn(w, 'Create Task')).toBeTruthy()
    })

    test('Cancel and the cross close it without sending anything', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await btn(w, 'Cancel').trigger('click')
        expect(w.text()).not.toContain('Task Name *')
        expect(fetchCalls).toHaveLength(0)
    })

    test('a blank name is refused with a message and nothing is sent', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Task Name', '   ')
        await btn(w, 'Create Task').trigger('click')
        await flushPromises()
        expect(w.text()).toContain('Task name is required.')
        expect(fetchCalls).toHaveLength(0)
    })

    test('a good task is posted, put at the top, counted, and the box closes', async () => {
        const created = { id: 99, title: 'Pay rent', description: '', priority: 'high', status: 'not_started', company_id: null, is_overdue: false, is_due_today: false, delay_days: null }
        nextResponse = () => ({ success: true, task: created })
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Task Name', 'Pay rent')
        await setField(w, 'Priority', 'high')
        await btn(w, 'Create Task').trigger('click')
        await flushPromises()
        expect(fetchCalls).toHaveLength(1)
        expect(fetchCalls[0]).toMatchObject({ url: '/tasks', method: 'POST' })
        expect(fetchCalls[0].body).toMatchObject({ title: 'Pay rent', priority: 'high', status: 'not_started', reminder_enabled: true })
        expect(titles(w)[0]).toBe('Pay rent')
        expect(kpi(w, 'Total').findAll('p')[1].text()).toBe('5')
        expect(w.text()).not.toContain('Task Name *')
    })

    test('if the server says no, the box stays open so nothing typed is lost', async () => {
        nextResponse = () => ({ success: false })
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Task Name', 'Pay rent')
        await btn(w, 'Create Task').trigger('click')
        await flushPromises()
        expect(w.text()).toContain('Task Name *')
        expect(field(w, 'Task Name').value).toBe('Pay rent')
        expect(titles(w)).toHaveLength(4)
    })

    test('the Create button is usable again after the answer comes back', async () => {
        nextResponse = () => ({ success: false })
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Task Name', 'X')
        await btn(w, 'Create Task').trigger('click')
        await flushPromises()
        expect(btn(w, 'Create Task').attributes('disabled')).toBeUndefined()
    })

    test('end date is worked out from start date and days (the start day counts)', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Start Date', '2026-01-05')
        await setField(w, 'Duration (days)', '7')
        expect(field(w, 'End Date').value).toBe('2026-01-11')
    })

    test('one day long ends on the start day', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Start Date', '2026-01-05')
        await setField(w, 'Duration (days)', '1')
        expect(field(w, 'End Date').value).toBe('2026-01-05')
    })

    test('the end date can also be typed directly', async () => {
        nextResponse = () => ({ success: true, task: { id: 50, title: 'Direct', priority: 'medium', status: 'not_started', is_overdue: false, is_due_today: false, delay_days: null } })
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'End Date', '2026-02-02')
        await setField(w, 'Task Name', 'Direct')
        await btn(w, 'Create Task').trigger('click')
        await flushPromises()
        expect(fetchCalls[0].body.expected_end_date).toBe('2026-02-02')
    })

    test('with no start date, days alone change nothing', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Duration (days)', '7')
        expect(field(w, 'End Date').value).toBe('')
    })

    test('choosing Completed shows completion notes and the actual timeline', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Status', 'completed')
        expect(w.text()).toContain('Completion Notes')
        expect(w.text()).toContain('Actual Timeline')
        await setField(w, 'Status', 'in_progress')
        expect(w.text()).not.toContain('Completion Notes')
        expect(w.text()).toContain('Actual Timeline')
    })

    test('actual end date is worked out from actual start and actual days', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Status', 'in_progress')
        await setField(w, 'Actual Start', '2026-01-10')
        await setField(w, 'Actual Duration', '3')
        expect(field(w, 'Actual End').value).toBe('2026-01-12')
    })

    test('delay message: behind, ahead, on schedule, and nothing without both end dates', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Status', 'in_progress')
        expect(w.text()).not.toContain('schedule')
        await setField(w, 'End Date', '2026-01-10')
        await setField(w, 'Actual End', '2026-01-13')
        expect(w.text()).toContain('3 day(s) behind schedule')
        await setField(w, 'Actual End', '2026-01-08')
        expect(w.text()).toContain('2 day(s) ahead of schedule')
        await setField(w, 'Actual End', '2026-01-10')
        expect(w.text()).toContain('On schedule')
    })

    test('the alert toggle starts on and switches off', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        const toggle = () => w.find('button.inline-flex.h-5')
        expect(toggle().classes()).toContain('bg-blue-600')
        await toggle().trigger('click')
        expect(toggle().classes()).toContain('bg-gray-700')
        nextResponse = () => ({ success: true, task: { id: 51, title: 'No alert', priority: 'medium', status: 'not_started', is_overdue: false, is_due_today: false, delay_days: null } })
        await setField(w, 'Task Name', 'No alert')
        await btn(w, 'Create Task').trigger('click')
        await flushPromises()
        expect(fetchCalls[0].body.reminder_enabled).toBe(false)
    })

    test('opening it again after typing gives a clean form', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        await setField(w, 'Task Name', 'Half done')
        await btn(w, 'Cancel').trigger('click')
        await btn(w, 'New Task').trigger('click')
        expect(field(w, 'Task Name').value).toBe('')
    })
})

describe('Tasks — company choice', () => {
    const optionNames = (w) => [...field(w, 'Related Company').querySelectorAll('option')].map((o) => o.textContent.trim())

    test('a user tied to a company only sees that company', async () => {
        globalThis.__authUser = { role: 'analyst', company_id: 2 }
        const w = open()
        await btn(w, 'New Task').trigger('click')
        expect(optionNames(w)).toEqual(['— None —', 'Beta'])
    })

    test('a user not tied to a company sees the list the server sent', async () => {
        const w = open()
        await btn(w, 'New Task').trigger('click')
        expect(optionNames(w)).toEqual(['— None —', 'Acme', 'Beta'])
    })
})

describe('Tasks — edit', () => {
    const edit = async (w, i) => {
        await cards(w)[i].findAll('button').filter((b) => !b.classes().includes('rounded-full'))[0].trigger('click')
    }

    test('the box is filled from the task and says Edit Task / Save Changes', async () => {
        const w = open()
        await edit(w, 0)
        expect(w.find('h2').text()).toBe('Edit Task')
        expect(field(w, 'Task Name').value).toBe('Prepare budget')
        expect(field(w, 'Priority').value).toBe('high')
        expect(field(w, 'Status').value).toBe('in_progress')
        expect(field(w, 'Start Date').value).toBe('2026-03-02')
        expect(field(w, 'End Date').value).toBe('2026-03-10')
        expect(field(w, 'Related Company').value).toBe('1')
        expect(btn(w, 'Save Changes')).toBeTruthy()
        expect(w.text()).toContain('Actual Timeline')
    })

    test('a completed task shows its notes', async () => {
        const w = open()
        await edit(w, 2)
        expect(field(w, 'Completion Notes').value).toBe('All sent')
    })

    test('saving sends a put for that task and replaces it in the list', async () => {
        const updated = { ...tasks()[0], title: 'Prepare budget v2', status: 'in_progress' }
        nextResponse = () => ({ success: true, task: updated })
        const w = open()
        await edit(w, 0)
        await setField(w, 'Task Name', 'Prepare budget v2')
        await btn(w, 'Save Changes').trigger('click')
        await flushPromises()
        expect(fetchCalls[0]).toMatchObject({ url: '/tasks/1', method: 'PUT' })
        expect(fetchCalls[0].body.title).toBe('Prepare budget v2')
        expect(titles(w)).toEqual(['Prepare budget v2', 'Call the bank', 'Send invoices', 'Old idea'])
        expect(kpi(w, 'Total').findAll('p')[1].text()).toBe('4')
        expect(w.text()).not.toContain('Task Name *')
    })

    test('changing the status in the box updates the summary numbers', async () => {
        const updated = { ...tasks()[0], status: 'completed', is_overdue: false }
        nextResponse = () => ({ success: true, task: updated })
        const w = open()
        await edit(w, 0)
        await setField(w, 'Status', 'completed')
        await btn(w, 'Save Changes').trigger('click')
        await flushPromises()
        expect(kpi(w, 'Completed').findAll('p')[1].text()).toBe('2')
        expect(kpi(w, 'In Progress').findAll('p')[1].text()).toBe('0')
        expect(kpi(w, 'Overdue').findAll('p')[1].text()).toBe('0')
    })

    test('a blank name is refused when editing too', async () => {
        const w = open()
        await edit(w, 0)
        await setField(w, 'Task Name', '')
        await btn(w, 'Save Changes').trigger('click')
        await flushPromises()
        expect(w.text()).toContain('Task name is required.')
        expect(fetchCalls).toHaveLength(0)
    })
})

describe('Tasks — delete', () => {
    const trash = (w, i) => {
        const bs = cards(w)[i].findAll('button').filter((b) => !b.classes().includes('rounded-full'))
        return bs[1]
    }

    test('asks first and names the task; Cancel sends nothing', async () => {
        const w = open()
        await trash(w, 1).trigger('click')
        expect(w.text()).toContain('Delete this task?')
        expect(w.text()).toContain('"Call the bank"')
        await btn(w, 'Cancel').trigger('click')
        expect(w.text()).not.toContain('Delete this task?')
        expect(fetchCalls).toHaveLength(0)
        expect(titles(w)).toHaveLength(4)
    })

    test('confirming deletes that task only and refreshes the numbers', async () => {
        const w = open()
        await trash(w, 0).trigger('click')
        await btn(w, 'Delete').trigger('click')
        await flushPromises()
        expect(fetchCalls[0]).toMatchObject({ url: '/tasks/1', method: 'DELETE' })
        expect(titles(w)).toEqual(['Call the bank', 'Send invoices', 'Old idea'])
        expect(kpi(w, 'Total').findAll('p')[1].text()).toBe('3')
        expect(kpi(w, 'Overdue').findAll('p')[1].text()).toBe('0')
        expect(w.text()).not.toContain('Delete this task?')
    })
})
