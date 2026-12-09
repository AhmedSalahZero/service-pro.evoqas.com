// ══════════════════════════════════════════════════════════════════
//  customerAppraisalPage.test.js
//
//  The Customer Appraisal Calculator screen
//  (Pages/CustomerCreditRating/Index.vue). A business user clicks answers
//  and reads a score and a rating, so we check by really clicking:
//   - the live score is the sum of (option score x weight) for answered criteria
//   - number criteria pass or fail the threshold (>= or <=)
//   - changing an answer replaces the old one, clearing a number removes it
//   - the rating bands (80 / 65 / 50 / 35) and that they match the server's
//   - Save stays disabled until there is a name and at least one answer,
//     then sends exactly the right data to the right address
//   - loading a past session restores its answers, deleting asks first
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import Page from '../../resources/js/Pages/CustomerCreditRating/Index.vue'
import { openPage, sent, router } from './_pageHelpers.js'
import { ROOT } from './_helpers.js'

const yesNo = [{ label: 'Yes', score: 100 }, { label: 'Partly', score: 50 }, { label: 'No', score: 0 }]

const criteria = [
    { criterion_key: 'history', criterion_label: 'Payment history', criterion_type: 'qualitative', weight: 40, options: yesNo },
    { criterion_key: 'size', criterion_label: 'Company size', criterion_type: 'qualitative', weight: 30, options: yesNo },
    { criterion_key: 'current_ratio', criterion_label: 'Current ratio', criterion_type: 'quantitative', weight: 20, unit: 'x', threshold_operator: 'gte', threshold_value: 1.5 },
    { criterion_key: 'debt_ratio', criterion_label: 'Debt ratio', criterion_type: 'quantitative', weight: 10, unit: '%', threshold_operator: 'lte', threshold_value: 60 },
]

const company = { id: 7, name: 'Acme' }
const customers = [{ id: 3, customer_name: 'Nile Co', business_sector: 'Retail' }]

let w
const mountPage = (extra = {}) => { w = openPage(Page, { company, criteria, customers, sessions: [], ...extra }); return w }
const vm = () => w.vm.$.setupState

const card = (key) => w.findAll('.fv-card').find((c) => c.text().includes(criteria.find((x) => x.criterion_key === key).criterion_label))
const pill = (key, label) => card(key).findAll('button').find((b) => b.text().startsWith(label))
const numberBox = (key) => card(key).find('input[type=number]')
const saveButton = () => w.findAll('button').find((b) => b.text().includes('Save'))

beforeEach(() => {
    sent.length = 0
    document.body.innerHTML = ''
    router.post.mockClear(); router.delete.mockClear()
})

describe('the live score', () => {
    test('starts at zero with nothing answered', () => {
        mountPage()
        expect(vm().liveScore).toBe(0)
        expect(vm().answeredCount).toBe(0)
        expect(vm().liveRating).toBe('High Risk')
    })

    test('clicking the best option earns the full weight of that criterion', async () => {
        mountPage()
        await pill('history', 'Yes').trigger('click')
        expect(vm().liveScore).toBe(40)
    })

    test('a half-score option earns half the weight', async () => {
        mountPage()
        await pill('history', 'Partly').trigger('click')
        expect(vm().liveScore).toBe(20)
    })

    test('answers add up across criteria', async () => {
        mountPage()
        await pill('history', 'Yes').trigger('click')       // 40
        await pill('size', 'Partly').trigger('click')       // 15
        expect(vm().liveScore).toBe(55)
        expect(vm().answeredCount).toBe(2)
        expect(vm().progressPct).toBe(50)
    })

    test('changing an answer replaces the old one instead of adding to it', async () => {
        mountPage()
        await pill('history', 'Yes').trigger('click')
        await pill('history', 'No').trigger('click')
        expect(vm().liveScore).toBe(0)
        expect(vm().answeredCount).toBe(1)
    })

    test('answering every criterion at the best option gives exactly 100', async () => {
        mountPage()
        await pill('history', 'Yes').trigger('click')
        await pill('size', 'Yes').trigger('click')
        await numberBox('current_ratio').setValue('2')
        await numberBox('debt_ratio').setValue('40')
        expect(vm().liveScore).toBe(100)
        expect(vm().liveRating).toBe('Excellent')
    })
})

describe('number criteria', () => {
    test('at least (>=): meeting the threshold earns the weight, missing it earns nothing', async () => {
        mountPage()
        await numberBox('current_ratio').setValue('1.5')
        expect(vm().liveScore).toBe(20)
        await numberBox('current_ratio').setValue('1.49')
        expect(vm().liveScore).toBe(0)
    })

    test('at most (<=): meeting the threshold earns the weight, going over earns nothing', async () => {
        mountPage()
        await numberBox('debt_ratio').setValue('60')
        expect(vm().liveScore).toBe(10)
        await numberBox('debt_ratio').setValue('60.5')
        expect(vm().liveScore).toBe(0)
    })

    test('each box shows its threshold with the right sign', () => {
        mountPage()
        expect(card('current_ratio').text()).toContain('Threshold: \u2265 1.5 x')
        expect(card('debt_ratio').text()).toContain('Threshold: \u2264 60 %')
    })

    test('clearing the box removes the answer completely', async () => {
        mountPage()
        await numberBox('current_ratio').setValue('2')
        expect(vm().answeredCount).toBe(1)
        await numberBox('current_ratio').setValue('')
        expect(vm().answeredCount).toBe(0)
        expect(vm().liveScore).toBe(0)
    })

    test('the label shows the value with its unit', async () => {
        mountPage()
        await numberBox('current_ratio').setValue('2')
        expect(vm().answers.current_ratio.label).toBe('2 x')
    })
})

describe('the rating bands', () => {
    test.each([
        [100, 'Excellent'], [80, 'Excellent'], [79.9, 'Good'], [65, 'Good'], [64.9, 'Acceptable'],
        [50, 'Acceptable'], [49.9, 'Marginal'], [35, 'Marginal'], [34.9, 'High Risk'], [0, 'High Risk'],
    ])('a score of %s is rated %s', (score, rating) => {
        mountPage()
        expect(vm().resolveRating(score)).toBe(rating)
    })

    test('the screen uses exactly the same bands as the server', () => {
        mountPage()
        const php = fs.readFileSync(path.join(ROOT, 'app/Models/CustomerCreditSession.php'), 'utf8')
        const bands = [...php.matchAll(/\$score >= (\d+)\s*=> '([^']+)'/g)].map((m) => [Number(m[1]), m[2]])

        expect(bands.length).toBe(4)
        for (const [from, rating] of bands) {
            expect(vm().resolveRating(from), `${from} on screen`).toBe(rating)
            expect(vm().resolveRating(from - 0.1), `${from - 0.1} on screen`).not.toBe(rating)
        }
        expect(vm().resolveRating(0)).toBe('High Risk')
    })
})

describe('saving', () => {
    test('Save is disabled until there is a session name and at least one answer', async () => {
        mountPage()
        expect(saveButton().attributes('disabled')).toBeDefined()

        await pill('history', 'Yes').trigger('click')
        expect(saveButton().attributes('disabled')).toBeDefined()      // answer, but no name

        await w.find('input.fv-input').setValue('Q4 review')
        expect(saveButton().attributes('disabled')).toBeUndefined()
    })

    test('a name with no answers cannot be saved', async () => {
        mountPage()
        await w.find('input.fv-input').setValue('Q4 review')
        expect(saveButton().attributes('disabled')).toBeDefined()
        saveButton().element.click()
        expect(router.post).not.toHaveBeenCalled()
    })

    test('sends the name, the customer and every answer to the save address', async () => {
        mountPage()
        await w.find('select').setValue(3)
        await w.find('input.fv-input').setValue('  Q4 review  ')
        await pill('history', 'Partly').trigger('click')
        await numberBox('current_ratio').setValue('2')
        await saveButton().trigger('click')

        expect(router.post).toHaveBeenCalledTimes(1)
        const { url, data } = sent.find((s) => s.method === 'post')
        expect(url).toBe('/company.customer-credit.save/7')
        expect(data).toEqual({
            session_name: 'Q4 review',
            customer_id: 3,
            answers: [
                { criterion_key: 'history', selected_option_label: 'Partly', score: 50, earned: 20 },
                { criterion_key: 'current_ratio', selected_option_label: '2 x', score: 100, earned: 20 },
            ],
        })
    })

    test('with no customer picked the customer is sent as null', async () => {
        mountPage()
        await w.find('input.fv-input').setValue('Walk-in')
        await pill('history', 'Yes').trigger('click')
        await saveButton().trigger('click')
        expect(sent.find((s) => s.method === 'post').data.customer_id).toBeNull()
    })

    test('a saved session is added to the history list', async () => {
        mountPage()
        await w.find('input.fv-input').setValue('Q4 review')
        await pill('history', 'Yes').trigger('click')
        await saveButton().trigger('click')

        const options = router.post.mock.calls[0][2]
        options.onSuccess({ props: { newSession: { id: 9, session_name: 'Q4 review', overall_score: 40, overall_rating: 'High Risk', answers: [] } } })
        options.onFinish()
        await w.vm.$nextTick()

        expect(vm().localSessions.map((s) => s.id)).toEqual([9])
        expect(vm().saving).toBe(false)
    })

    test('a failed save shows an error message and frees the button', async () => {
        mountPage()
        await w.find('input.fv-input').setValue('Q4 review')
        await pill('history', 'Yes').trigger('click')
        await saveButton().trigger('click')

        const options = router.post.mock.calls[0][2]
        options.onError()
        options.onFinish()
        await w.vm.$nextTick()

        expect(vm().flashMsg.type).toBe('error')
        expect(vm().saving).toBe(false)
    })
})

describe('history', () => {
    const sessions = [{
        id: 5, session_name: 'Last year', customer_id: 3, overall_score: 60, overall_rating: 'Acceptable',
        answers: [
            { criterion_key: 'history', selected_option_label: 'Yes', score: 100, earned: 40 },
            { criterion_key: 'size', selected_option_label: 'Partly', score: 50, earned: 15 },
            { criterion_key: 'removed_criterion', selected_option_label: 'Yes', score: 100, earned: 99 },
        ],
    }]

    test('loading a past session restores its name, customer and answers', async () => {
        window.scrollTo = vi.fn()
        mountPage({ sessions })
        vm().loadSession(sessions[0])
        await w.vm.$nextTick()

        expect(vm().form.session_name).toBe('Last year')
        expect(vm().form.customer_id).toBe(3)
        expect(vm().liveScore).toBe(55)
    })

    test('an answer for a criterion that no longer exists is ignored', () => {
        window.scrollTo = vi.fn()
        mountPage({ sessions })
        vm().loadSession(sessions[0])
        expect(vm().answers.removed_criterion).toBeUndefined()
        expect(vm().liveScore).toBe(55)
    })

    test('loading replaces whatever was answered before', async () => {
        window.scrollTo = vi.fn()
        mountPage({ sessions })
        await numberBox('current_ratio').setValue('2')
        vm().loadSession(sessions[0])
        expect(vm().answers.current_ratio).toBeUndefined()
    })

    test('deleting asks first, and does nothing if the user says no', () => {
        mountPage({ sessions })
        vi.stubGlobal('confirm', vi.fn(() => false))
        vm().deleteSession(5)
        expect(router.delete).not.toHaveBeenCalled()
    })

    test('deleting sends the delete and removes the row from the list', () => {
        mountPage({ sessions })
        vi.stubGlobal('confirm', vi.fn(() => true))
        vm().deleteSession(5)

        expect(sent.find((s) => s.method === 'delete').url).toBe('/company.customer-credit.destroy/7/5')
        router.delete.mock.calls[0][1].onSuccess()
        expect(vm().localSessions).toEqual([])
    })

    test('a session returned by the server after saving is not listed twice', () => {
        mountPage({ sessions, newSession: sessions[0] })
        expect(vm().localSessions.map((s) => s.id)).toEqual([5])
    })
})
