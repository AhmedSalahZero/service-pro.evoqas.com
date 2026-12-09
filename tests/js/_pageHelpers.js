// ══════════════════════════════════════════════════════════════════
//  _pageHelpers.js — shared stand-ins for tests that open a whole page
//   - inertiaMock : replaces @inertiajs/vue3 (Head, Link, router, usePage)
//                   and RECORDS every router call in `sent`
//   - route       : stand-in for Ziggy's route() helper
//   - openPage    : mounts a page with the layout replaced by an empty shell
//  Not a test itself.
// ══════════════════════════════════════════════════════════════════

import { vi } from 'vitest'
import { mount } from '@vue/test-utils'

export const sent = []

const record = (method) => vi.fn((url, data, options) => {
    sent.push({ method, url, data, options })
})

export const router = {
    get: record('get'), post: record('post'), put: record('put'), patch: record('patch'),
    delete: vi.fn((url, options) => { sent.push({ method: 'delete', url, options }) }),
    visit: vi.fn(), reload: vi.fn(), on: vi.fn(() => () => {}),
}

export const inertiaMock = {
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router,
    usePage: () => ({ props: { auth: { user: { role: 'company_admin' } }, flash: {} } }),
}

/** Simple stand-in for route(): name, then an id, an array of ids or an object. */
export const route = (name, params) => {
    if (params === undefined) return `/${name}`
    if (Array.isArray(params)) return `/${name}/${params.join('/')}`
    if (typeof params !== 'object') return `/${name}/${params}`
    return `/${name}?${new URLSearchParams(params)}`
}

export function openPage(component, props = {}) {
    globalThis.route = route
    return mount(component, {
        props,
        global: { mocks: { route } },
        attachTo: document.body,
    })
}
