// ══════════════════════════════════════════════════════════════════
//  layoutControls.test.js
//
//  The small controls in the top bar of every screen, which the menu
//  tests (layoutPermissions.test.js) never pressed:
//   - Light / Dark switch (remembered in the browser and on the account)
//   - English / Arabic switch (page direction flips to right-to-left)
//   - sidebar open / collapsed (remembered)
//   - the phone-size menu: its own theme button and the menu button
//   - the "My Tasks" counter
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import i18n, { setLocale } from '../../resources/js/i18n/index.js'

const pageProps = vi.hoisted(() => ({ value: {} }))

vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: { remaining_days: 365, is_expired: false } })) } }))
vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: () => {}, post: () => {}, visit: () => {}, on: () => () => {} },
    usePage: () => ({ props: pageProps.value }),
}))

import Layout from '../../resources/js/Layouts/AuthenticatedLayout.vue'

const route = (name, p) => (name === undefined ? { current: () => false } : p === undefined ? `/${name}` : `/${name}/${p}`)

function setPage({ theme, company = true } = {}) {
    pageProps.value = {
        auth: {
            user: { id: 1, name: 'Mona Ali', email: 'm@x.test', role: company ? 'company_admin' : 'super_admin', company_id: company ? 5 : null, is_super_admin: !company, permissions: null, ...(theme ? { theme } : {}) },
            permissions: null,
        },
        activeCompany: company ? { id: 5, name: 'Acme', enabled_modules: ['contract_analysis'] } : null,
        flash: {},
    }
}

let wrappers = []
let postedTheme
async function open({ count = 0, fetchFails = false } = {}) {
    globalThis.route = route
    vi.stubGlobal('fetch', vi.fn(async () => {
        if (fetchFails) throw new Error('offline')
        return { ok: true, json: async () => ({ count }) }
    }))
    const w = mount(Layout, {
        slots: { default: '<p>page body</p>' },
        global: { plugins: [i18n, createPinia()], mocks: { route }, stubs: { Dropdown: true, DropdownLink: true } },
        attachTo: document.body,
    })
    wrappers.push(w)
    await flushPromises()
    return w
}

beforeEach(() => {
    localStorage.clear()
    postedTheme = vi.fn(() => Promise.resolve())
    window.axios = { post: postedTheme }
    setLocale('en')
    window.history.pushState({}, '', '/dashboard')
    setPage()
})
afterEach(() => {
    wrappers.forEach((w) => w.unmount()); wrappers = []
    document.body.innerHTML = ''
    delete window.axios
    setLocale('en')
    document.documentElement.removeAttribute('data-theme')
    vi.unstubAllGlobals()
})

const themeButton = (w) => w.find('button[title="Switch to Light Mode"], button[title="Switch to Dark Mode"]')
const langButton = (w) => w.find('.fv-lang-btn')
const sidebarButton = (w) => w.find('button[title="Toggle sidebar"]')
const mobileBar = (w) => w.find('.sm\\:hidden.flex.items-center')
const mobileMenu = (w) => w.findAll('div').find((d) => d.classes().includes('sm:hidden') && d.classes().includes('border-t'))

describe('Light / Dark switch', () => {
    test('starts dark when nothing is saved', async () => {
        const w = await open()
        expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
        expect(themeButton(w).attributes('title')).toBe('Switch to Light Mode')
        expect(document.documentElement.style.getPropertyValue('--fv-bg')).toBe('#0C1829')
    })

    test('clicking switches to light, remembers it in the browser and on the account', async () => {
        const w = await open()
        const heard = vi.fn()
        window.addEventListener('fv-theme-changed', heard)
        await themeButton(w).trigger('click')
        expect(document.documentElement.getAttribute('data-theme')).toBe('light')
        expect(document.documentElement.style.getPropertyValue('--fv-bg')).toBe('#F0F8FD')
        expect(localStorage.getItem('fv_theme')).toBe('light')
        expect(postedTheme).toHaveBeenCalledWith('/theme', { theme: 'light' })
        expect(themeButton(w).attributes('title')).toBe('Switch to Dark Mode')
        expect(heard).toHaveBeenCalled()
        window.removeEventListener('fv-theme-changed', heard)

        await themeButton(w).trigger('click')
        expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
        expect(localStorage.getItem('fv_theme')).toBe('dark')
        expect(postedTheme).toHaveBeenLastCalledWith('/theme', { theme: 'dark' })
    })

    test('the browser\'s saved choice wins over the account\'s', async () => {
        localStorage.setItem('fv_theme', 'light')
        setPage({ theme: 'dark' })
        await open()
        expect(document.documentElement.getAttribute('data-theme')).toBe('light')
    })

    test('with nothing saved in the browser the account\'s choice is used', async () => {
        setPage({ theme: 'light' })
        await open()
        expect(document.documentElement.getAttribute('data-theme')).toBe('light')
    })

    test('if the account cannot be told, the screen still switches', async () => {
        window.axios = { post: vi.fn(() => Promise.reject(new Error('offline'))) }
        const w = await open()
        await themeButton(w).trigger('click')
        await flushPromises()
        expect(document.documentElement.getAttribute('data-theme')).toBe('light')
        expect(localStorage.getItem('fv_theme')).toBe('light')
    })

    test('the phone-size bar has its own theme button that does the same', async () => {
        const w = await open()
        const [theme] = mobileBar(w).findAll('button')
        await theme.trigger('click')
        expect(document.documentElement.getAttribute('data-theme')).toBe('light')
        expect(localStorage.getItem('fv_theme')).toBe('light')
    })
})

describe('English / Arabic switch', () => {
    test('shows EN first; clicking flips the page to Arabic, right-to-left, and remembers it', async () => {
        const w = await open()
        expect(langButton(w).attributes('title')).toBe('Switch to Arabic')
        expect(langButton(w).find('.fv-lang-active').text()).toBe('EN')
        await langButton(w).trigger('click')
        expect(document.documentElement.getAttribute('dir')).toBe('rtl')
        expect(document.documentElement.getAttribute('lang')).toBe('ar')
        expect(localStorage.getItem('fv_locale')).toBe('ar')
        expect(langButton(w).find('.fv-lang-active').text()).toBe('ع')
        expect(w.find('.fv-tasks-btn').text()).toContain('مهامي')   // the top-bar label is now Arabic
        expect(w.find('.fv-tasks-btn').text()).not.toContain('My Tasks')
    })

    test('clicking again returns to English, left-to-right', async () => {
        const w = await open()
        await langButton(w).trigger('click')
        await langButton(w).trigger('click')
        expect(document.documentElement.getAttribute('dir')).toBe('ltr')
        expect(document.documentElement.getAttribute('lang')).toBe('en')
        expect(localStorage.getItem('fv_locale')).toBe('en')
        expect(w.find('.fv-tasks-btn').text()).toContain('My Tasks')
    })
})

describe('Sidebar open / collapsed', () => {
    const wide = (w) => w.find('aside').classes()

    test('starts open (wide), collapses on click and remembers it', async () => {
        const w = await open()
        expect(wide(w)).toContain('w-56')
        await sidebarButton(w).trigger('click')
        expect(wide(w)).toContain('w-[60px]')
        expect(wide(w)).not.toContain('w-56')
        expect(localStorage.getItem('fv_sidebar')).toBe('collapsed')
        await sidebarButton(w).trigger('click')
        expect(wide(w)).toContain('w-56')
        expect(localStorage.getItem('fv_sidebar')).toBe('expanded')
    })

    test('a remembered "collapsed" is restored the next time', async () => {
        localStorage.setItem('fv_sidebar', 'collapsed')
        const w = await open()
        expect(wide(w)).toContain('w-[60px]')
    })

    test('outside a company there is no sidebar and no sidebar button', async () => {
        setPage({ company: false })
        const w = await open()
        expect(w.find('aside').exists()).toBe(false)
        expect(sidebarButton(w).exists()).toBe(false)
    })
})

describe('Phone-size menu', () => {
    test('the menu button opens and closes the phone menu', async () => {
        const w = await open()
        const hamburger = mobileBar(w).findAll('button')[1]
        expect(mobileMenu(w).attributes('style')).toContain('display: none')
        await hamburger.trigger('click')
        expect(mobileMenu(w).attributes('style') ?? '').not.toContain('display: none')
        expect(mobileMenu(w).text()).toContain('Log Out')
        expect(mobileMenu(w).text()).toContain('Mona Ali')
        await hamburger.trigger('click')
        expect(mobileMenu(w).attributes('style')).toContain('display: none')
    })
})

describe('My Tasks counter', () => {
    test('shows how many tasks are waiting', async () => {
        const w = await open({ count: 3 })
        expect(w.find('.fv-tasks-btn .fv-badge').text()).toBe('3')
    })

    test('shows no badge for zero tasks', async () => {
        const w = await open({ count: 0 })
        expect(w.find('.fv-tasks-btn .fv-badge').exists()).toBe(false)
    })

    test('if the count cannot be fetched the menu still works', async () => {
        const w = await open({ fetchFails: true })
        expect(w.find('.fv-tasks-btn').exists()).toBe(true)
        expect(w.find('.fv-tasks-btn .fv-badge').exists()).toBe(false)
    })
})
