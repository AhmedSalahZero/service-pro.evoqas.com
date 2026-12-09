// ══════════════════════════════════════════════════════════════════
//  companyFormComponent.test.js
//
//  The REAL company form (Companies/CompanyForm.vue) used by "Add Company"
//  and "Edit Company". The page tests in companiesPages.test.js replace
//  this form with a stand-in, so until now nothing typed into it.
//
//  Checked: every box writes into the form, the tax choice, the module
//  tick-boxes with Select All / Deselect All and the progress bar, the
//  subscription end date (including a start on the 31st and a PC in
//  Cairo), error messages, and the Save / Cancel buttons.
// ══════════════════════════════════════════════════════════════════

import { afterEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { reactive } from 'vue'

// The user's PC is in Cairo (UTC+2). The end-date maths used to be a day out there.
vi.hoisted(() => { process.env.TZ = 'Africa/Cairo' })

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)

import CompanyForm from '../../resources/js/Pages/Companies/CompanyForm.vue'
import { route } from './_pageHelpers.js'

const MODULES = { contract_analysis: 'Contract Analysis', sales_analysis: 'Sales Analysis', financial_studies: 'Financial Studies', projects_tasks: 'Projects & Tasks' }

const blank = () => reactive({
    name: '', trade_name: '', legal_structure: '', established_year: null, parent_id: null,
    tax_type: '', currency: '', fiscal_year_start: null, registration_number: '', tax_id: '',
    enabled_modules: [], subscription_start_date: '', subscription_duration_months: null,
    country: '', city: '', address: '', phone: '', email: '', website: '', notes: '', is_active: true,
})

let wrappers = []
function open(over = {}, form = blank()) {
    globalThis.route = route
    const w = mount(CompanyForm, {
        props: { form, modules: MODULES, parents: [], errors: {}, processing: false, submitLabel: 'Save Company', ...over },
        global: { mocks: { route } },
        attachTo: document.body,
    })
    wrappers.push(w)
    return { w, form }
}
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

const input = (w, placeholder) => w.find(`[placeholder="${placeholder}"]`)
const labelOf = (w, text) => w.findAll('label').find((l) => l.text().includes(text))
const norm = (t) => t.replace(/\s+/g, ' ').trim()

describe('Company form — basic information', () => {
    test('typing writes into the company details', async () => {
        const { w, form } = open()
        await input(w, 'e.g. Cairo Consulting Group S.A.E.').setValue('Nile Advisory S.A.E.')
        await input(w, 'e.g. CCG').setValue('Nile')
        await input(w, 'e.g. 2010').setValue('2012')
        expect(form.name).toBe('Nile Advisory S.A.E.')
        expect(form.trade_name).toBe('Nile')
        expect(form.established_year).toBe(2012)            // a number, not text
        expect(input(w, 'e.g. 2010').attributes('min')).toBe('1900')
        expect(input(w, 'e.g. 2010').attributes('max')).toBe('2100')
    })

    test('the legal structure list has the eight choices and sets the value', async () => {
        const { w, form } = open()
        const select = w.findAll('select')[0]
        const texts = select.findAll('option').map((o) => o.text())
        expect(texts[0]).toBe('— Select —')
        expect(texts).toContain('S.A.E. (Joint Stock)')
        expect(texts).toContain('Cooperative')
        expect(texts).toHaveLength(9)
        await select.setValue('Branch')
        expect(form.legal_structure).toBe('Branch')
    })

    test('parent company: "None" by default, a hint when there are no other companies, real choices otherwise', async () => {
        const empty = open()
        const sel = empty.w.findAll('select')[1]
        expect(sel.findAll('option').map((o) => o.text())).toEqual(['— None (top-level) —', 'No other companies exist yet'])
        expect(sel.findAll('option')[1].attributes('disabled')).toBeDefined()

        const { w, form } = open({ parents: [{ id: 4, name: 'Holding One' }, { id: 9, name: 'Holding Two' }] })
        const s2 = w.findAll('select')[1]
        expect(form.parent_id).toBeNull()
        expect(s2.element.selectedIndex).toBe(0)
        expect(s2.findAll('option').map((o) => o.text())).toEqual(['— None (top-level) —', 'Holding One', 'Holding Two'])
        await s2.setValue(9)
        expect(form.parent_id).toBe(9)
    })

    test('a name error shows under the name box', () => {
        const { w } = open({ errors: { name: 'The name field is required.' } })
        expect(w.text()).toContain('The name field is required.')
    })
})

describe('Company form — tax and financial settings', () => {
    test('picking a tax regime highlights it and hides the "no tax type" hint', async () => {
        const { w, form } = open()
        expect(w.text()).toContain('No tax type selected')
        const [corp, zakat] = w.findAll('input[type=radio]')
        await zakat.setValue(true)
        expect(form.tax_type).toBe('zakat')
        expect(w.text()).not.toContain('No tax type selected')
        expect(labelOf(w, 'Zakat').classes()).toContain('fv-radio-active-gold')
        expect(labelOf(w, 'Corporate Income Tax').classes()).not.toContain('fv-radio-active-teal')
        await corp.setValue(true)
        expect(form.tax_type).toBe('corporate_income_tax')
        expect(labelOf(w, 'Corporate Income Tax').classes()).toContain('fv-radio-active-teal')
    })

    test('currency, fiscal year start (as a number), registration number and tax id', async () => {
        const { w, form } = open()
        const [, , currency, fiscal] = w.findAll('select')
        expect(currency.findAll('option').map((o) => o.attributes('value'))).toEqual(['', 'EGP', 'USD', 'EUR', 'GBP', 'SAR', 'AED'])
        await currency.setValue('SAR')
        expect(form.currency).toBe('SAR')
        expect(fiscal.findAll('option')).toHaveLength(13)
        await fiscal.setValue(7)
        expect(form.fiscal_year_start).toBe(7)
        await input(w, 'e.g. 12345678').setValue('99887')
        await input(w, 'e.g. 200-123-456').setValue('200-111-222')
        expect(form.registration_number).toBe('99887')
        expect(form.tax_id).toBe('200-111-222')
    })
})

describe('Company form — modules', () => {
    const boxes = (w) => w.findAll('input[type=checkbox]')

    test('one tick-box per module; ticking adds the module key and updates the progress', async () => {
        const { w, form } = open()
        expect(boxes(w)).toHaveLength(4)
        expect(norm(w.text())).toContain('0 of 4 modules enabled')
        await boxes(w)[1].setValue(true)
        await boxes(w)[3].setValue(true)
        expect(form.enabled_modules.sort()).toEqual(['projects_tasks', 'sales_analysis'])
        expect(norm(w.text())).toContain('2 of 4 modules enabled')
        expect(w.find('.fv-progress-fill').attributes('style')).toContain('width: 50%')
        const cards = w.findAll('.fv-module-card')
        expect(cards[1].classes()).toContain('fv-module-card-active')
        expect(cards[0].classes()).not.toContain('fv-module-card-active')
        await boxes(w)[1].setValue(false)
        expect(form.enabled_modules).toEqual(['projects_tasks'])
        expect(w.find('.fv-progress-fill').attributes('style')).toContain('width: 25%')
    })

    test('Select All ticks every module and turns into Deselect All', async () => {
        const { w, form } = open()
        const toggle = () => w.findAll('button').find((b) => /Select All|Deselect All/.test(b.text()))
        expect(toggle().text()).toBe('Select All')
        await toggle().trigger('click')
        expect(form.enabled_modules).toEqual(Object.keys(MODULES))
        expect(toggle().text()).toBe('Deselect All')
        expect(w.find('.fv-progress-fill').attributes('style')).toContain('width: 100%')
        await toggle().trigger('click')
        expect(form.enabled_modules).toEqual([])
        expect(toggle().text()).toBe('Select All')
    })

    test('Select All completes a partly ticked list, and with no modules to show it never claims "all"', async () => {
        const { w, form } = open({}, Object.assign(blank(), { enabled_modules: ['sales_analysis'] }))
        await w.findAll('button').find((b) => b.text() === 'Select All').trigger('click')
        expect(form.enabled_modules).toHaveLength(4)

        const none = open({ modules: {} })
        expect(none.w.findAll('button').find((b) => /Select All|Deselect All/.test(b.text())).text()).toBe('Select All')
        expect(norm(none.w.text())).toContain('0 of 0 modules enabled')
        expect(none.w.find('.fv-progress-fill').attributes('style')).toContain('width: 0%')
    })
})

describe('Company form — subscription end date', () => {
    const endDate = (w) => w.text().match(/Calculated End Date:\s*(\d{4}-\d{2}-\d{2})/)?.[1]

    test('nothing is shown until both a start date and a duration are given', async () => {
        const { w, form } = open()
        expect(endDate(w)).toBeUndefined()
        form.subscription_start_date = '2026-01-01'
        await w.vm.$nextTick()
        expect(endDate(w)).toBeUndefined()
        form.subscription_duration_months = 0
        await w.vm.$nextTick()
        expect(endDate(w)).toBeUndefined()
    })

    test('start + months gives the end date (the same day, N months later)', async () => {
        const { w } = open({}, Object.assign(blank(), { subscription_start_date: '2026-01-01', subscription_duration_months: 12 }))
        expect(endDate(w)).toBe('2027-01-01')           // used to say 2026-12-31 on a Cairo PC
    })

    test.each([
        ['2026-03-15', 6, '2026-09-15'],
        ['2026-10-20', 3, '2027-01-20'],
        ['2026-12-31', 1, '2027-01-31'],
        ['2026-01-31', 1, '2026-02-28'],                // no spill into March, like the server
        ['2024-01-31', 1, '2024-02-29'],                // leap year
        ['2026-08-31', 6, '2027-02-28'],
        ['2026-05-30', 24, '2028-05-30'],
    ])('start %s + %i months = %s', (start, months, expected) => {
        const { w } = open({}, Object.assign(blank(), { subscription_start_date: start, subscription_duration_months: months }))
        expect(endDate(w)).toBe(expected)
    })

    test('typing in the two boxes updates the end date', async () => {
        const { w, form } = open()
        await w.find('input[type=date]').setValue('2026-02-10')
        await w.find('input[placeholder="e.g. 12"]').setValue('18')
        expect(form.subscription_start_date).toBe('2026-02-10')
        expect(form.subscription_duration_months).toBe(18)
        expect(endDate(w)).toBe('2027-08-10')
    })

    test('subscription errors show under their boxes', () => {
        const { w } = open({ errors: { subscription_start_date: 'Start date is not a valid date.', subscription_duration_months: 'Duration must be at least 1.' } })
        expect(w.text()).toContain('Start date is not a valid date.')
        expect(w.text()).toContain('Duration must be at least 1.')
    })
})

describe('Company form — contact, notes and status', () => {
    test('contact boxes write into the form', async () => {
        const { w, form } = open()
        await input(w, 'e.g. Egypt').setValue('Egypt')
        await input(w, 'e.g. Cairo').setValue('Giza')
        await input(w, 'Street address').setValue('12 Nile St')
        await input(w, '+20 2 1234 5678').setValue('+20 2 555')
        await input(w, 'info@company.com').setValue('hello@nile.com')
        await input(w, 'https://www.company.com').setValue('https://nile.com')
        await w.find('textarea').setValue('VIP client')
        expect(form).toMatchObject({
            country: 'Egypt', city: 'Giza', address: '12 Nile St', phone: '+20 2 555',
            email: 'hello@nile.com', website: 'https://nile.com', notes: 'VIP client',
        })
    })

    test('email and website errors show', () => {
        const { w } = open({ errors: { email: 'Bad email.', website: 'Bad website.' } })
        expect(w.text()).toContain('Bad email.')
        expect(w.text()).toContain('Bad website.')
    })

    test('the Active switch flips on click', async () => {
        const { w, form } = open()
        const row = w.find('.fv-toggle-row')
        expect(w.find('.fv-toggle').classes()).toContain('fv-toggle-on')
        await row.trigger('click')
        expect(form.is_active).toBe(false)
        expect(w.find('.fv-toggle').classes()).toContain('fv-toggle-off')
        await row.trigger('click')
        expect(form.is_active).toBe(true)
    })
})

describe('Company form — buttons', () => {
    test('submitting the form tells the page (and the page, not the form, does the saving)', async () => {
        const { w } = open()
        await w.find('form').trigger('submit')
        expect(w.emitted('submit')).toHaveLength(1)
    })

    test('the save button shows the label it is given, and "Saving..." while busy', async () => {
        const { w } = open({ submitLabel: 'Create Company' })
        const save = () => w.find('button[type=submit]')
        expect(norm(save().text())).toBe('Create Company')
        expect(save().attributes('disabled')).toBeUndefined()
        await w.setProps({ processing: true })
        expect(norm(save().text())).toBe('Saving...')
        expect(save().attributes('disabled')).toBeDefined()
    })

    test('Cancel goes back to the companies list', () => {
        const { w } = open()
        const cancel = w.findAll('a').find((a) => a.text().trim() === 'Cancel')
        expect(cancel.attributes('href')).toBe(route('companies.index'))
    })
})
