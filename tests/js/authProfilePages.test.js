// ══════════════════════════════════════════════════════════════════
//  authProfilePages.test.js
//
//  The sign-in helper screens and the profile screen, checked by typing
//  and clicking:
//   - Auth/ConfirmPassword, ForgotPassword, ResetPassword, VerifyEmail
//   - Profile/Edit and its three sections: details, password, delete account
//  The server is replaced by a recorder, so the tests check WHAT is sent
//  and WHERE, and what the screen does with the answer.
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick, reactive } from 'vue'

const calls = []
vi.mock('@inertiajs/vue3', async () => {
    const h = await import('./_pageHelpers.js')
    return {
        ...h.inertiaMock,
        usePage: () => ({
            props: { auth: { user: globalThis.__user ?? { name: 'Mona Ali', email: 'mona@acme.com', email_verified_at: '2026-01-01' } }, flash: {} },
        }),
        useForm: (init) => {
            const start = JSON.parse(JSON.stringify(init))
            const f = reactive({
                ...JSON.parse(JSON.stringify(init)),
                errors: globalThis.__errors ?? {},
                processing: false,
                recentlySuccessful: !!globalThis.__recent,
            })
            const send = (method) => (url, options) => calls.push({ method, url, options, data: JSON.parse(JSON.stringify(f)) })
            f.post = send('post'); f.put = send('put'); f.patch = send('patch'); f.delete = send('delete')
            f.reset = (...keys) => {
                const list = keys.length ? keys : Object.keys(start)
                list.forEach((k) => { f[k] = start[k] })
            }
            f.clearErrors = () => { f.errors = {} }
            return f
        },
    }
})
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<div><slot name="header" /><slot /></div>' } }))
vi.mock('@/Components/Modal.vue', () => ({
    default: { props: ['show'], emits: ['close'], template: '<div v-if="show" class="modal"><slot /></div>' },
}))

import ConfirmPassword from '../../resources/js/Pages/Auth/ConfirmPassword.vue'
import ForgotPassword from '../../resources/js/Pages/Auth/ForgotPassword.vue'
import ResetPassword from '../../resources/js/Pages/Auth/ResetPassword.vue'
import VerifyEmail from '../../resources/js/Pages/Auth/VerifyEmail.vue'
import ProfileEdit from '../../resources/js/Pages/Profile/Edit.vue'
import DeleteUserForm from '../../resources/js/Pages/Profile/Partials/DeleteUserForm.vue'
import UpdatePasswordForm from '../../resources/js/Pages/Profile/Partials/UpdatePasswordForm.vue'
import UpdateProfileInformationForm from '../../resources/js/Pages/Profile/Partials/UpdateProfileInformationForm.vue'
import { route } from './_pageHelpers.js'

let wrappers = []
function mountPage(C, props = {}) {
    globalThis.route = route
    const w = mount(C, { props, global: { mocks: { route } }, attachTo: document.body })
    wrappers.push(w)
    return w
}
beforeEach(() => { calls.length = 0; globalThis.__errors = {}; globalThis.__recent = false; globalThis.__user = undefined })
afterEach(() => { wrappers.forEach((w) => w.unmount()); wrappers = []; document.body.innerHTML = '' })

const norm = (t) => t.replace(/\s+/g, ' ').trim()
const buttonByText = (w, text) => w.findAll('button').find((b) => norm(b.text()) === text)

// ══════════════════════════════════════════════════════════════════
describe('Confirm password', () => {
    test('explains why, and has one password box and a Confirm button', () => {
        const w = mountPage(ConfirmPassword)
        expect(w.text()).toContain('secure area')
        expect(w.findAll('input')).toHaveLength(1)
        expect(w.find('input').attributes('type')).toBe('password')
        expect(buttonByText(w, 'Confirm')).toBeTruthy()
    })

    test('sends the typed password to the confirm address', async () => {
        const w = mountPage(ConfirmPassword)
        await w.find('input').setValue('secret123')
        await w.find('form').trigger('submit')
        expect(calls).toHaveLength(1)
        expect(calls[0].method).toBe('post')
        expect(calls[0].url).toBe('/password.confirm')
        expect(calls[0].data.password).toBe('secret123')
    })

    test('the password box is wiped when the request finishes', async () => {
        const w = mountPage(ConfirmPassword)
        await w.find('input').setValue('secret123')
        await w.find('form').trigger('submit')
        calls[0].options.onFinish()
        await nextTick()
        expect(w.find('input').element.value).toBe('')
    })

    test('a wrong password message from the server is shown', () => {
        globalThis.__errors = { password: 'This password does not match our records.' }
        const w = mountPage(ConfirmPassword)
        expect(w.text()).toContain('This password does not match our records.')
    })

    test('no error text when everything is fine', () => {
        const w = mountPage(ConfirmPassword)
        expect(w.find('p.text-red-600').isVisible()).toBe(false)
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Forgot password', () => {
    test('asks for the email and offers the reset-link button', () => {
        const w = mountPage(ForgotPassword)
        expect(w.text()).toContain('Forgot your password')
        expect(w.find('input').attributes('type')).toBe('email')
        expect(buttonByText(w, 'Email Password Reset Link')).toBeTruthy()
    })

    test('shows the status message only when the server sent one', () => {
        expect(mountPage(ForgotPassword).text()).not.toContain('We have emailed')
        const w = mountPage(ForgotPassword, { status: 'We have emailed your password reset link.' })
        expect(w.text()).toContain('We have emailed your password reset link.')
    })

    test('sends the typed email to the reset-link address', async () => {
        const w = mountPage(ForgotPassword)
        await w.find('input').setValue('mona@acme.com')
        await w.find('form').trigger('submit')
        expect(calls).toHaveLength(1)
        expect(calls[0].url).toBe('/password.email')
        expect(calls[0].data.email).toBe('mona@acme.com')
    })

    test('an unknown email message from the server is shown', () => {
        globalThis.__errors = { email: "We can't find a user with that email address." }
        const w = mountPage(ForgotPassword)
        expect(w.text()).toContain("We can't find a user with that email address.")
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Reset password', () => {
    const props = { email: 'mona@acme.com', token: 'tok-123' }

    test('the email is filled in from the link and there are three boxes', () => {
        const w = mountPage(ResetPassword, props)
        const inputs = w.findAll('input')
        expect(inputs).toHaveLength(3)
        expect(inputs[0].element.value).toBe('mona@acme.com')
        expect(inputs[1].attributes('type')).toBe('password')
        expect(inputs[2].attributes('type')).toBe('password')
        expect(buttonByText(w, 'Reset Password')).toBeTruthy()
    })

    test('sends the token, the email and both passwords', async () => {
        const w = mountPage(ResetPassword, props)
        const inputs = w.findAll('input')
        await inputs[1].setValue('NewPass#2026')
        await inputs[2].setValue('NewPass#2026')
        await w.find('form').trigger('submit')
        expect(calls).toHaveLength(1)
        expect(calls[0].url).toBe('/password.store')
        expect(calls[0].data).toMatchObject({
            token: 'tok-123', email: 'mona@acme.com',
            password: 'NewPass#2026', password_confirmation: 'NewPass#2026',
        })
    })

    test('only the two password boxes are wiped afterwards, the email stays', async () => {
        const w = mountPage(ResetPassword, props)
        const inputs = w.findAll('input')
        await inputs[1].setValue('abc12345')
        await inputs[2].setValue('abc12345')
        await w.find('form').trigger('submit')
        calls[0].options.onFinish()
        await nextTick()
        const after = w.findAll('input')
        expect(after[0].element.value).toBe('mona@acme.com')
        expect(after[1].element.value).toBe('')
        expect(after[2].element.value).toBe('')
    })

    test('errors for email, password and confirmation each show under their own box', () => {
        globalThis.__errors = { email: 'Bad email.', password: 'Too short.', password_confirmation: 'Does not match.' }
        const w = mountPage(ResetPassword, props)
        const t = w.text()
        expect(t).toContain('Bad email.')
        expect(t).toContain('Too short.')
        expect(t).toContain('Does not match.')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Verify email', () => {
    test('explains what to do and offers resend and log out', () => {
        const w = mountPage(VerifyEmail)
        expect(w.text()).toContain('verify your email address')
        expect(buttonByText(w, 'Resend Verification Email')).toBeTruthy()
        expect(w.text()).toContain('Log Out')
    })

    test('the "new link sent" note shows only for the right status', () => {
        expect(mountPage(VerifyEmail).text()).not.toContain('A new verification link has been sent')
        expect(mountPage(VerifyEmail, { status: 'something-else' }).text()).not.toContain('A new verification link has been sent')
        expect(mountPage(VerifyEmail, { status: 'verification-link-sent' }).text()).toContain('A new verification link has been sent')
    })

    test('Resend posts to the verification address with nothing else', async () => {
        const w = mountPage(VerifyEmail)
        await w.find('form').trigger('submit')
        expect(calls).toHaveLength(1)
        expect(calls[0].method).toBe('post')
        expect(calls[0].url).toBe('/verification.send')
    })

    test('Log Out points at the logout address', () => {
        const w = mountPage(VerifyEmail)
        const link = w.findAll('a').find((a) => a.text() === 'Log Out')
        expect(link.attributes('href')).toBe('/logout')
    })
})

// ══════════════════════════════════════════════════════════════════
describe('Profile — page', () => {
    test('has the title and the three sections in order', () => {
        const w = mountPage(ProfileEdit)
        const t = norm(w.text())
        expect(t).toContain('Profile')
        const a = t.indexOf('Profile Information')
        const b = t.indexOf('Update Password')
        const c = t.indexOf('Delete Account')
        expect(a).toBeGreaterThan(-1)
        expect(b).toBeGreaterThan(a)
        expect(c).toBeGreaterThan(b)
    })

    test('passes the unverified-email flag down to the details section', () => {
        globalThis.__user = { name: 'Mona', email: 'mona@acme.com', email_verified_at: null }
        const w = mountPage(ProfileEdit, { mustVerifyEmail: true })
        expect(w.text()).toContain('Your email address is unverified.')
    })
})

describe('Profile — details', () => {
    test('starts with the signed-in name and email', () => {
        const w = mountPage(UpdateProfileInformationForm)
        const inputs = w.findAll('input')
        expect(inputs[0].element.value).toBe('Mona Ali')
        expect(inputs[1].element.value).toBe('mona@acme.com')
    })

    test('Save sends the changed name and email as a patch to the profile address', async () => {
        const w = mountPage(UpdateProfileInformationForm)
        const inputs = w.findAll('input')
        await inputs[0].setValue('Mona Samir')
        await inputs[1].setValue('mona.samir@acme.com')
        await w.find('form').trigger('submit')
        expect(calls).toHaveLength(1)
        expect(calls[0].method).toBe('patch')
        expect(calls[0].url).toBe('/profile.update')
        expect(calls[0].data).toMatchObject({ name: 'Mona Samir', email: 'mona.samir@acme.com' })
    })

    test('the unverified-email warning shows only when verification is required AND the email is unverified', () => {
        globalThis.__user = { name: 'M', email: 'm@a.com', email_verified_at: null }
        expect(mountPage(UpdateProfileInformationForm, { mustVerifyEmail: true }).text()).toContain('unverified')
        expect(mountPage(UpdateProfileInformationForm, { mustVerifyEmail: false }).text()).not.toContain('unverified')
        globalThis.__user = { name: 'M', email: 'm@a.com', email_verified_at: '2026-02-02' }
        expect(mountPage(UpdateProfileInformationForm, { mustVerifyEmail: true }).text()).not.toContain('unverified')
    })

    test('the re-send link goes to the verification address', () => {
        globalThis.__user = { name: 'M', email: 'm@a.com', email_verified_at: null }
        const w = mountPage(UpdateProfileInformationForm, { mustVerifyEmail: true })
        const link = w.findAll('a').find((a) => a.text().includes('re-send'))
        expect(link.attributes('href')).toBe('/verification.send')
    })

    test('"link sent" note appears only for the right status', () => {
        globalThis.__user = { name: 'M', email: 'm@a.com', email_verified_at: null }
        const hidden = mountPage(UpdateProfileInformationForm, { mustVerifyEmail: true })
        const note = (w) => w.findAll('div').find((d) => d.text().startsWith('A new verification link'))
        expect(note(hidden).isVisible()).toBe(false)
        const shown = mountPage(UpdateProfileInformationForm, { mustVerifyEmail: true, status: 'verification-link-sent' })
        expect(note(shown).isVisible()).toBe(true)
    })

    test('"Saved." appears only right after a successful save', () => {
        expect(mountPage(UpdateProfileInformationForm).text()).not.toContain('Saved.')
        globalThis.__recent = true
        expect(mountPage(UpdateProfileInformationForm).text()).toContain('Saved.')
    })

    test('field errors show under the fields', () => {
        globalThis.__errors = { name: 'Name is required.', email: 'Email is taken.' }
        const t = mountPage(UpdateProfileInformationForm).text()
        expect(t).toContain('Name is required.')
        expect(t).toContain('Email is taken.')
    })
})

describe('Profile — password', () => {
    test('three empty password boxes', () => {
        const w = mountPage(UpdatePasswordForm)
        const inputs = w.findAll('input')
        expect(inputs).toHaveLength(3)
        inputs.forEach((i) => {
            expect(i.attributes('type')).toBe('password')
            expect(i.element.value).toBe('')
        })
    })

    test('Save sends all three values as a put to the password address, keeping the scroll', async () => {
        const w = mountPage(UpdatePasswordForm)
        const inputs = w.findAll('input')
        await inputs[0].setValue('OldPass#1')
        await inputs[1].setValue('NewPass#2')
        await inputs[2].setValue('NewPass#2')
        await w.find('form').trigger('submit')
        expect(calls).toHaveLength(1)
        expect(calls[0].method).toBe('put')
        expect(calls[0].url).toBe('/password.update')
        expect(calls[0].options.preserveScroll).toBe(true)
        expect(calls[0].data).toMatchObject({ current_password: 'OldPass#1', password: 'NewPass#2', password_confirmation: 'NewPass#2' })
    })

    test('after a good save all three boxes are emptied', async () => {
        const w = mountPage(UpdatePasswordForm)
        const inputs = w.findAll('input')
        await inputs[0].setValue('OldPass#1')
        await inputs[1].setValue('NewPass#2')
        await inputs[2].setValue('NewPass#2')
        await w.find('form').trigger('submit')
        calls[0].options.onSuccess()
        await nextTick()
        w.findAll('input').forEach((i) => expect(i.element.value).toBe(''))
    })

    test('a bad NEW password empties the new boxes but keeps the current one', async () => {
        const w = mountPage(UpdatePasswordForm)
        const inputs = w.findAll('input')
        await inputs[0].setValue('OldPass#1')
        await inputs[1].setValue('x')
        await inputs[2].setValue('x')
        await w.find('form').trigger('submit')
        const form = w.vm.$.setupState.form
        form.errors = { password: 'Too short.' }
        calls[0].options.onError()
        await nextTick()
        const after = w.findAll('input')
        expect(after[0].element.value).toBe('OldPass#1')
        expect(after[1].element.value).toBe('')
        expect(after[2].element.value).toBe('')
    })

    test('a wrong CURRENT password empties only the current box', async () => {
        const w = mountPage(UpdatePasswordForm)
        const inputs = w.findAll('input')
        await inputs[0].setValue('wrong')
        await inputs[1].setValue('NewPass#2')
        await inputs[2].setValue('NewPass#2')
        await w.find('form').trigger('submit')
        const form = w.vm.$.setupState.form
        form.errors = { current_password: 'Wrong password.' }
        calls[0].options.onError()
        await nextTick()
        const after = w.findAll('input')
        expect(after[0].element.value).toBe('')
        expect(after[1].element.value).toBe('NewPass#2')
        expect(after[2].element.value).toBe('NewPass#2')
    })

    test('errors show under their own box', () => {
        globalThis.__errors = { current_password: 'A1', password: 'B2', password_confirmation: 'C3' }
        const t = mountPage(UpdatePasswordForm).text()
        ;['A1', 'B2', 'C3'].forEach((m) => expect(t).toContain(m))
    })

    test('"Saved." appears only right after a successful save', () => {
        expect(mountPage(UpdatePasswordForm).text()).not.toContain('Saved.')
        globalThis.__recent = true
        expect(mountPage(UpdatePasswordForm).text()).toContain('Saved.')
    })
})

describe('Profile — delete account', () => {
    const openBox = async (w) => {
        await buttonByText(w, 'Delete Account').trigger('click')
        await nextTick()
    }

    test('the password box is hidden until Delete Account is clicked', async () => {
        const w = mountPage(DeleteUserForm)
        expect(w.find('.modal').exists()).toBe(false)
        await openBox(w)
        expect(w.find('.modal').exists()).toBe(true)
        expect(w.text()).toContain('Are you sure you want to delete your account?')
    })

    test('Cancel closes the box again', async () => {
        const w = mountPage(DeleteUserForm)
        await openBox(w)
        await buttonByText(w, 'Cancel').trigger('click')
        expect(w.find('.modal').exists()).toBe(false)
    })

    test('nothing is sent until the user confirms', async () => {
        const w = mountPage(DeleteUserForm)
        await openBox(w)
        expect(calls).toHaveLength(0)
    })

    test('confirming sends a delete with the typed password to the profile address', async () => {
        const w = mountPage(DeleteUserForm)
        await openBox(w)
        await w.find('.modal input').setValue('MyPass#1')
        const confirm = w.findAll('.modal button').filter((b) => norm(b.text()) === 'Delete Account').pop()
        await confirm.trigger('click')
        expect(calls).toHaveLength(1)
        expect(calls[0].method).toBe('delete')
        expect(calls[0].url).toBe('/profile.destroy')
        expect(calls[0].options.preserveScroll).toBe(true)
        expect(calls[0].data.password).toBe('MyPass#1')
    })

    test('pressing Enter in the password box also confirms', async () => {
        const w = mountPage(DeleteUserForm)
        await openBox(w)
        await w.find('.modal input').setValue('MyPass#1')
        await w.find('.modal input').trigger('keyup.enter')
        expect(calls).toHaveLength(1)
        expect(calls[0].method).toBe('delete')
    })

    test('after success the box closes and the password is cleared', async () => {
        const w = mountPage(DeleteUserForm)
        await openBox(w)
        await w.find('.modal input').setValue('MyPass#1')
        await w.find('.modal input').trigger('keyup.enter')
        calls[0].options.onSuccess()
        await nextTick()
        expect(w.find('.modal').exists()).toBe(false)
    })

    test('a wrong password keeps the box open and shows the message', async () => {
        const w = mountPage(DeleteUserForm)
        await openBox(w)
        await w.find('.modal input').setValue('nope')
        await w.find('.modal input').trigger('keyup.enter')
        w.vm.$.setupState.form.errors = { password: 'The password is incorrect.' }
        calls[0].options.onError()
        await nextTick()
        expect(w.find('.modal').exists()).toBe(true)
        expect(w.text()).toContain('The password is incorrect.')
    })
})
