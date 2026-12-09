// ══════════════════════════════════════════════════════════════════
//  planNav.test.js
//
//  The Financial Annual Plan navigation bar (Components/Study/PlanNav.vue)
//  that sits on top of every plan page. A wrong address here sends the
//  user to the wrong plan or the wrong company, so we check:
//   - every tab goes to the right address for the company and plan
//   - Sales Projections goes to the Customer or Service status page
//     depending on the plan basis
//   - the current page's tab is highlighted, and only that one
//   - the green (saved) dots follow the statuses
//   - the Fixed Assets menu opens, lists both pages and closes again
// ══════════════════════════════════════════════════════════════════

import { afterEach, describe, expect, test } from 'vitest'
import { mount } from '@vue/test-utils'
import PlanNav from '../../resources/js/Components/Study/PlanNav.vue'

let wrapper
afterEach(() => { wrapper?.unmount(); document.body.innerHTML = '' })

function nav(props = {}) {
    wrapper = mount(PlanNav, {
        props: { companyId: 7, planId: 42, ...props },
        attachTo: document.body,
    })
    return wrapper
}

const link = (w, text) => w.findAll('a').find((a) => a.text().replace(/\s+/g, ' ').trim() === text)
const hrefs = (w) => Object.fromEntries(w.findAll('a').map((a) => [a.text().replace(/\s+/g, ' ').trim(), a.attributes('href')]))

describe('addresses', () => {
    test('every tab points at the right company and plan', () => {
        const h = hrefs(nav())

        expect(h['Study Info']).toBe('/companies/7/plans/42/edit')
        expect(h['Other Revenues']).toBe('/companies/7/plans/42/other-revenues')
        expect(h['Manpower']).toBe('/companies/7/plans/42/manpower')
        expect(h['Expenses']).toBe('/companies/7/plans/42/expenses')
        expect(h['Last Year P&L']).toBe('/companies/7/plans/42/prior-income-statement')
        expect(h['Opening Balances']).toBe('/companies/7/plans/42/opening-balance')
        expect(h['Financial Results']).toBe('/companies/7/plans/42/results')
        expect(h['BU P&L']).toBe('/companies/7/plans/42/bu-pl')
        expect(h['Variance']).toBe('/companies/7/plans/42/variance')
        expect(h['BU Variance']).toBe('/companies/7/plans/42/bu-variance')
    })

    test('a different company and plan change every address', () => {
        const w = nav({ companyId: 99, planId: 5 })
        for (const href of Object.values(hrefs(w))) {
            expect(href.startsWith('/companies/99/plans/5/')).toBe(true)
        }
    })

    test('Sales Projections opens the customer status page for a by-customer plan', () => {
        expect(link(nav({ planBasis: 'by_customer' }), 'Sales Projections').attributes('href'))
            .toBe('/companies/7/plans/42/customers/status')
    })

    test('Sales Projections opens the service item status page for a by-service plan', () => {
        expect(link(nav({ planBasis: 'by_service' }), 'Sales Projections').attributes('href'))
            .toBe('/companies/7/plans/42/service-items/status')
    })
})

describe('the current page is highlighted', () => {
    const activeTabs = (w) => w.findAll('a').filter((a) => /pn-tab--active|pn-tab--accent-active|pn-secondary--active/.test(a.attributes('class') ?? ''))
        .map((a) => a.text().replace(/\s+/g, ' ').trim())

    test.each([
        ['setup', 'Study Info'],
        ['sales', 'Sales Projections'],
        ['sales_customer_18', 'Sales Projections'],
        ['sales_slot_2', 'Sales Projections'],
        ['sales_service_5', 'Sales Projections'],
        ['other_revenues', 'Other Revenues'],
        ['manpower', 'Manpower'],
        ['expenses', 'Expenses'],
        ['opening_balance', 'Opening Balances'],
        ['results', 'Financial Results'],
        ['bu_pl', 'BU P&L'],
        ['variance', 'Variance'],
        ['bu_variance', 'BU Variance'],
    ])('on "%s" only "%s" is highlighted', (currentPage, label) => {
        expect(activeTabs(nav({ currentPage }))).toEqual([label])
    })

    test('with no current page nothing is highlighted', () => {
        expect(activeTabs(nav())).toEqual([])
    })
})

describe('saved dots', () => {
    const dotOf = (w, text) => link(w, text).find('.pn-dot')

    test('a section shows a teal dot only when it is saved', () => {
        const w = nav({ statuses: { manpower: { is_saved: true }, expenses: { is_saved: false } } })

        expect(dotOf(w, 'Manpower').classes()).toContain('pn-dot--teal')
        expect(dotOf(w, 'Expenses').classes()).toContain('pn-dot--slate')
        expect(dotOf(w, 'Other Revenues').classes()).toContain('pn-dot--slate')
    })

    test('Sales Projections turns teal when any customer, slot or service projection is saved', () => {
        for (const key of ['sales', 'sales_customer_18', 'sales_slot_2', 'sales_service_5']) {
            const w = nav({ statuses: { [key]: { is_saved: true } } })
            expect(dotOf(w, 'Sales Projections').classes(), key).toContain('pn-dot--teal')
            w.unmount()
        }
    })

    test('Sales Projections stays slate when none of its projections is saved', () => {
        const w = nav({ statuses: { sales_customer_18: { is_saved: false }, manpower: { is_saved: true } } })
        expect(dotOf(w, 'Sales Projections').classes()).toContain('pn-dot--slate')
    })

    test('Opening Balances shows a dot only once saved', () => {
        expect(link(nav(), 'Opening Balances').find('.pn-dot').exists()).toBe(false)
        wrapper.unmount()
        expect(link(nav({ statuses: { opening_balance: { is_saved: true } } }), 'Opening Balances').find('.pn-dot').exists()).toBe(true)
    })
})

describe('Fixed Assets menu', () => {
    const trigger = (w) => w.find('button.pn-drop-trigger')

    test('is closed at first and opens on click with both pages', async () => {
        const w = nav()
        expect(document.body.querySelector('.pn-fixed-panel')).toBeNull()

        await trigger(w).trigger('click')

        const panel = document.body.querySelector('.pn-fixed-panel')
        expect(panel).not.toBeNull()
        const links = [...panel.querySelectorAll('a')].map((a) => a.getAttribute('href'))
        expect(links).toEqual([
            '/companies/7/plans/42/fixed-assets/general',
            '/companies/7/plans/42/fixed-assets/per-employee',
        ])
    })

    test('a second click closes it', async () => {
        const w = nav()
        await trigger(w).trigger('click')
        await trigger(w).trigger('click')
        expect(document.body.querySelector('.pn-fixed-panel')).toBeNull()
    })

    test('the menu button is highlighted on either fixed assets page', () => {
        expect(trigger(nav({ currentPage: 'fixed_assets_general' })).classes()).toContain('pn-tab--active')
        wrapper.unmount()
        expect(trigger(nav({ currentPage: 'fixed_assets_per_employee' })).classes()).toContain('pn-tab--active')
        wrapper.unmount()
        expect(trigger(nav({ currentPage: 'manpower' })).classes()).not.toContain('pn-tab--active')
    })
})
