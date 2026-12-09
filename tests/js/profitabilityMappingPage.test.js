// ══════════════════════════════════════════════════════════════════
//  profitabilityMappingPage.test.js
//
//  The P&L Mapping screen (Pages/Profitability/Mapping.vue), by clicking:
//   - one row per expense category, each with one pill per P&L line
//   - clicking a pill picks that line for that category only
//   - "All → X" assigns every category; the unmapped counter follows
//   - Save (top and bottom) sends exactly what is on screen
//   - the success message shows only after a successful save
//   - labels read "D&A" (not the raw text "D&amp;A")
// ══════════════════════════════════════════════════════════════════

import { beforeEach, afterEach, describe, expect, test, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

import axios from 'axios'
import Page from '../../resources/js/Pages/Profitability/Mapping.vue'
import { openPage } from './_pageHelpers.js'

const plLines = { cogs: 'Cost of goods', opex: 'Operating', da: 'Depreciation & amortisation', interest: 'Interest', tax: 'Tax', other: 'Other' }
const props = () => ({ company: { id: 7, name: 'Acme' }, categories: ['Salaries', 'Rent', 'Travel'], mappings: { Salaries: 'cogs', Rent: 'opex' }, plLines })

const rows = (w) => w.findAll('.divide-y > div')
const pill = (row, label) => row.findAll('button').find((b) => b.text() === label)
const btn = (w, txt) => w.findAll('button').filter((b) => b.text().trim() === txt)

beforeEach(() => { vi.clearAllMocks(); axios.post.mockResolvedValue({ data: {} }); vi.spyOn(console, 'error').mockImplementation(() => {}) })
afterEach(() => vi.restoreAllMocks())

describe('P&L Mapping', () => {
    test('one row per category with six pills, and the unmapped counter', () => {
        const w = openPage(Page, props())
        expect(rows(w)).toHaveLength(3)
        expect(rows(w)[0].findAll('button')).toHaveLength(6)
        expect(w.text()).toContain('3 Expense Categories')
        expect(w.text()).toContain('1 unmapped')
    })

    test('labels read D&A, not the raw "&amp;" text', () => {
        const w = openPage(Page, props())
        expect(w.text()).toContain('D&A')
        expect(w.text()).not.toContain('&amp;')
    })

    test('clicking a pill sets only that category; the counter drops', async () => {
        const w = openPage(Page, props())
        await pill(rows(w)[2], 'Tax').trigger('click')
        await btn(w, 'Save Mappings')[0].trigger('click'); await flushPromises()
        expect(axios.post.mock.calls[0][1].mappings).toEqual({ Salaries: 'cogs', Rent: 'opex', Travel: 'tax' })
        expect(w.text()).toContain('0 unmapped')
    })

    test('clicking another pill in the same row replaces the choice', async () => {
        const w = openPage(Page, props())
        await pill(rows(w)[0], 'Interest').trigger('click')
        await btn(w, 'Save Mappings')[0].trigger('click'); await flushPromises()
        expect(axios.post.mock.calls[0][1].mappings.Salaries).toBe('interest')
    })

    test('"All → OpEx" assigns every category', async () => {
        const w = openPage(Page, props())
        await w.findAll('button').find((b) => b.text() === 'All → OpEx').trigger('click')
        await btn(w, 'Save All Mappings')[0].trigger('click'); await flushPromises()
        expect(axios.post.mock.calls[0][1].mappings).toEqual({ Salaries: 'opex', Rent: 'opex', Travel: 'opex' })
    })

    test('both Save buttons post to the company mapping address', async () => {
        const w = openPage(Page, props())
        await btn(w, 'Save Mappings')[0].trigger('click'); await flushPromises()
        await btn(w, 'Save All Mappings')[0].trigger('click'); await flushPromises()
        expect(axios.post).toHaveBeenCalledTimes(2)
        expect(axios.post.mock.calls.every((c) => c[0] === '/companies/7/profitability/mapping')).toBe(true)
    })

    test('success message appears after a good save and not after a failed one', async () => {
        const w = openPage(Page, props())
        await btn(w, 'Save Mappings')[0].trigger('click'); await flushPromises()
        expect(w.text()).toContain('Mappings saved successfully')
        const w2 = openPage(Page, props())
        axios.post.mockRejectedValueOnce(new Error('x'))
        await btn(w2, 'Save Mappings')[0].trigger('click'); await flushPromises()
        expect(w2.text()).not.toContain('Mappings saved successfully')
    })
})
