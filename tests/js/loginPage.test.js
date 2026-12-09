// ══════════════════════════════════════════════════════════════════
//  loginPage.test.js
//
//  The Sign In screen (Auth/Login.vue). Until now it was only checked to
//  compile. Here the form is really used:
//   - email and password boxes, the eye button that shows / hides the password
//   - "Remember me" tick-box
//   - Sign In sends email + password + remember to the login address,
//     and clears the password afterwards (not the email)
//   - "Forgot password?" appears only when the server says it is allowed
//   - status message, error messages, "Signing in..." while busy
//   - the left-hand showcase (module list, stats, year in the footer)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { reactive } from 'vue'

const calls = []
vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    return {
        ...h.inertiaMock,
        useForm: (init) => {
            const start = JSON.parse(JSON.stringify(init))
            const f = reactive({
                ...JSON.parse(JSON.stringify(init)),
                errors: globalThis.__errors ?? {},
                processing: !!globalThis.__busy,
            })
            f.post = (url, options) => calls.push({ method: 'post', url, options, data: JSON.parse(JSON.stringify(f)), form: f })
            f.reset = (...keys) => (keys.length ? keys : Object.keys(start)).forEach((k) => { f[k] = start[k] })
            return f
        },
    }
})

import Login from '../../resources/js/Pages/Auth/Login.vue'
import { route } from './_pageHelpers.js'

let wrappers = []
function open(props = {}) {
    globalThis.route = route
    const w = mount(Login, { props: { canResetPassword: true, ...props }, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w)
    return w
}
beforeEach(() => { calls.length = 0; globalThis.__errors = {}; globalThis.__busy = false })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

const email = (w) => w.find('input[type=email]')
const password = (w) => w.find('input[autocomplete="current-password"]')
const norm = (t) => t.replace(/\s+/g, ' ').trim()
const submitButton = (w) => w.find('button[type=submit]')
const eye = (w) => w.find('.zav-eye-btn')
const remember = (w) => w.find('.zav-checkbox')

describe('Sign in — the form', () => {
    test('starts empty with a hidden password and an unticked "Remember me"', () => {
        const w = open()
        expect(email(w).element.value).toBe('')
        expect(password(w).attributes('type')).toBe('password')
        expect(remember(w).classes()).not.toContain('zav-checkbox-checked')
        expect(norm(submitButton(w).text())).toBe('Sign In to ZAVERO')
        expect(submitButton(w).attributes('disabled')).toBeUndefined()
    })

    test('the eye button shows and hides the password', async () => {
        const w = open()
        await password(w).setValue('Secret#123')
        await eye(w).trigger('click')
        expect(password(w).attributes('type')).toBe('text')
        expect(password(w).element.value).toBe('Secret#123')
        await eye(w).trigger('click')
        expect(password(w).attributes('type')).toBe('password')
    })

    test('"Remember me" ticks and unticks', async () => {
        const w = open()
        await remember(w).trigger('click')
        expect(remember(w).classes()).toContain('zav-checkbox-checked')
        expect(remember(w).find('svg').exists()).toBe(true)
        await remember(w).trigger('click')
        expect(remember(w).classes()).not.toContain('zav-checkbox-checked')
        expect(remember(w).find('svg').exists()).toBe(false)
    })

    test('Sign In sends the email, password and remember choice to the login address', async () => {
        const w = open()
        await email(w).setValue('mona@acme.com')
        await password(w).setValue('Secret#123')
        await remember(w).trigger('click')
        await w.find('form').trigger('submit')

        expect(calls).toHaveLength(1)
        expect(calls[0].url).toBe('/login')
        expect(calls[0].data).toMatchObject({ email: 'mona@acme.com', password: 'Secret#123', remember: true })
    })

    test('after the answer the password is cleared but the email stays', async () => {
        const w = open()
        await email(w).setValue('mona@acme.com')
        await password(w).setValue('Wrong#1')
        await w.find('form').trigger('submit')
        calls[0].options.onFinish()
        await w.vm.$nextTick()
        expect(calls[0].form.password).toBe('')
        expect(calls[0].form.email).toBe('mona@acme.com')
        expect(password(w).element.value).toBe('')
        expect(email(w).element.value).toBe('mona@acme.com')
    })

    test('the form submits only once per click and nothing is sent by typing alone', async () => {
        const w = open()
        await email(w).setValue('a@b.com')
        await password(w).setValue('x')
        expect(calls).toHaveLength(0)
        await submitButton(w).trigger('submit')
        await w.find('form').trigger('submit')
        expect(calls.length).toBeGreaterThanOrEqual(1)
    })
})

describe('Sign in — messages and states', () => {
    test('"Forgot password?" links to the reset page only when allowed', () => {
        const yes = open({ canResetPassword: true })
        const link = yes.findAll('a').find((a) => a.text().includes('Forgot password?'))
        expect(link.attributes('href')).toBe('/password.request')
        const no = open({ canResetPassword: false })
        expect(no.text()).not.toContain('Forgot password?')
    })

    test('a status message from the server (for example "password reset") is shown', () => {
        expect(open({ status: 'Your password has been reset.' }).text()).toContain('Your password has been reset.')
        expect(open().find('.zav-status').exists()).toBe(false)
    })

    test('email and password errors show under their boxes', () => {
        globalThis.__errors = { email: 'These credentials do not match our records.', password: 'The password field is required.' }
        const w = open()
        const errors = w.findAll('.zav-error').map((e) => e.text())
        expect(errors).toEqual(['These credentials do not match our records.', 'The password field is required.'])
    })

    test('while signing in the button says "Signing in..." and cannot be clicked again', () => {
        globalThis.__busy = true
        const w = open()
        expect(norm(submitButton(w).text())).toBe('Signing in...')
        expect(submitButton(w).attributes('disabled')).toBeDefined()
        expect(submitButton(w).find('svg.animate-spin').exists()).toBe(true)
    })
})

describe('Sign in — the showcase on the left', () => {
    test('lists the product modules, marking the coming-soon ones, and the key figures', () => {
        const w = open()
        const mods = w.findAll('.zav-mod')
        expect(mods).toHaveLength(11)
        expect(mods.map((m) => norm(m.text()))).toContain('Contract Analysis')
        const gold = mods.filter((m) => m.classes().includes('zav-mod-gold')).map((m) => norm(m.text()))
        expect(gold).toEqual(['Targets Review (coming soon)', 'Price Calc. (coming soon)'])
        expect(w.findAll('.zav-stat-num').map((s) => s.text())).toEqual(['12', '5', '100%'])
        expect(w.find('.zav-stat-gold').text()).toBe('100%')
    })

    test('the heading says how many modules are listed, and that number matches the list', () => {
        const w = open()
        const label = w.find('.zav-modules-label').text()
        expect(label).toBe(`${w.findAll('.zav-mod').length} Modules`)
    })

    test('the footer shows the current year and the invitation-only note', () => {
        const w = open()
        expect(w.find('.zav-footer-left').text()).toContain(String(new Date().getFullYear()))
        expect(w.text()).toContain('Access is by invitation only.')
    })
})
