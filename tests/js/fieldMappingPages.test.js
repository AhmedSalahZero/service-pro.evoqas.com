// ══════════════════════════════════════════════════════════════════
//  fieldMappingPages.test.js
//
//  The Field Mapping screens of Contracts and Sales, by really clicking:
//   - one tile per field, selected ones highlighted, counter on top
//   - clicking a tile toggles that field only
//   - Select All / Deselect All
//   - "Key" badge only on the key fields of each module
//   - Save sends every field with its active flag to the right address
//   - Save button shows "Saving..." until the server finishes
//   - the success flash is shown; Download / Next links point at the module
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'

const posted = []
let finish = null
vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    return {
        ...h.inertiaMock,
        useForm: () => {
            const f = {
                transform(fn) { f._t = fn; return f },
                post(url, opts) { posted.push({ url, data: f._t(), opts }); finish = opts?.onFinish },
            }
            return f
        },
    }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }))

import ContractsPage from '../../resources/js/Pages/Contracts/FieldMapping.vue'
import SalesPage from '../../resources/js/Pages/Sales/FieldMapping.vue'
import { route } from './_pageHelpers.js'

const CASES = [
    { name: 'Contracts', Page: ContractsPage, word: 'contracts', keys: ['contract_start_date', 'customer_name'], plain: 'notes',
      saveUrl: '/company.contracts.save-field-mapping?company=7', tpl: '/company.contracts.template?company=7', next: '/company.contracts.upload-page?company=7' },
    { name: 'Sales', Page: SalesPage, word: 'sales', keys: ['date', 'quantity'], plain: 'notes',
      saveUrl: '/company.sales.save-field-mapping/7', tpl: null, next: null },
]

const fields = (C) => [
    { key: C.keys[0], label: 'Key A', is_active: true },
    { key: C.keys[1], label: 'Key B', is_active: false },
    { key: C.plain, label: 'Notes', is_active: true },
]

function open(C, flash = {}) {
    globalThis.route = route
    return mount(C.Page, {
        props: { company: { id: 7, name: 'Acme' }, fields: fields(C) },
        global: { mocks: { route, $page: { props: { flash } } } },
    })
}
const tiles = (w) => w.findAll('.cursor-pointer')
const btn = (w, txt) => w.findAll('button').find((b) => b.text().trim() === txt)

beforeEach(() => { posted.length = 0; finish = null })

for (const C of CASES) {
    describe(`${C.name} — Field Mapping`, () => {
        test('one tile per field and the selected counter', () => {
            const w = open(C)
            expect(tiles(w)).toHaveLength(3)
            expect(w.text()).toContain('2 selected')
        })

        test('Key badge appears only on key fields', () => {
            const t = tiles(open(C))
            expect(t[0].text()).toContain('Key')
            expect(t[1].text()).toContain('Key')
            expect(t[2].text()).not.toContain('Key')
        })

        test('clicking a tile toggles that field only', async () => {
            const w = open(C)
            await tiles(w)[1].trigger('click')
            expect(w.text()).toContain('3 selected')
            await tiles(w)[0].trigger('click')
            expect(w.text()).toContain('2 selected')
            await btn(w, 'Save Field Mapping').trigger('click')
            expect(posted[0].data.fields).toEqual([
                { key: C.keys[0], active: false }, { key: C.keys[1], active: true }, { key: C.plain, active: true },
            ])
        })

        test('Select All and Deselect All', async () => {
            const w = open(C)
            await btn(w, 'Select All').trigger('click')
            expect(w.text()).toContain('3 selected')
            await btn(w, 'Deselect All').trigger('click')
            expect(w.text()).toContain('0 selected')
            await btn(w, 'Save Field Mapping').trigger('click')
            expect(posted[0].data.fields.every((f) => f.active === false)).toBe(true)
        })

        test('Save posts to the right address', async () => {
            const w = open(C)
            await btn(w, 'Save Field Mapping').trigger('click')
            expect(posted).toHaveLength(1)
            expect(posted[0].url).toBe(C.saveUrl)
        })

        test('button reads Saving... until the server is done', async () => {
            const w = open(C)
            await btn(w, 'Save Field Mapping').trigger('click')
            expect(w.text()).toContain('Saving...')
            finish(); await w.vm.$nextTick()
            expect(w.text()).toContain('Save Field Mapping')
        })

        test('the success flash is shown when present, absent otherwise', () => {
            expect(open(C, { success: 'Field mapping saved.' }).text()).toContain('Field mapping saved.')
            expect(open(C).text()).not.toContain('Field mapping saved.')
        })

        test('Download template and Next links point at this module', () => {
            const w = open(C)
            const hrefs = w.findAll('a').map((a) => a.attributes('href'))
            expect(hrefs.some((h) => h.includes(`company.${C.word}.template`))).toBe(true)
            expect(hrefs.some((h) => h.includes(`company.${C.word}.upload-page`))).toBe(true)
        })
    })
}
