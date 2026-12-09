// ══════════════════════════════════════════════════════════════════
//  subscriptionStore.test.js
//
//  resources/js/stores/subscription.js - holds the subscription status
//  (days remaining, expired, expiring soon) that drives the warning
//  banner. The server is replaced by a fake.
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import axios from 'axios'
import { useSubscriptionStore } from '../../resources/js/stores/subscription.js'

vi.mock('axios', () => ({ default: { get: vi.fn() } }))

beforeEach(() => {
    setActivePinia(createPinia())
    axios.get.mockReset()
    globalThis.route = vi.fn((name) => `/${name}`)
})

describe('subscription store', () => {
    test('starts blank and not loaded', () => {
        const s = useSubscriptionStore()
        expect(s.loaded).toBe(false)
        expect(s.isExpired).toBe(false)
        expect(s.remainingDays).toBeNull()
    })

    test('reads its status from the subscription.status route', async () => {
        axios.get.mockResolvedValue({ data: { remaining_days: 12 } })
        await useSubscriptionStore().fetchStatus()

        expect(globalThis.route).toHaveBeenCalledWith('subscription.status')
        expect(axios.get).toHaveBeenCalledWith('/subscription.status')
    })

    test('copies every field from the server answer', async () => {
        axios.get.mockResolvedValue({ data: {
            is_super_admin: false, remaining_days: 5, warning_days: 14, is_expired: false,
            is_expiring_soon: true, subscription_end_date: '2026-12-31', message: 'Renew soon',
        } })
        const s = useSubscriptionStore()
        await s.fetchStatus()

        expect(s).toMatchObject({
            isSuperAdmin: false, remainingDays: 5, warningDays: 14, isExpired: false,
            isExpiringSoon: true, subscriptionEndDate: '2026-12-31', message: 'Renew soon', loaded: true,
        })
    })

    test('an expired subscription is flagged', async () => {
        axios.get.mockResolvedValue({ data: { is_expired: true, remaining_days: 0 } })
        const s = useSubscriptionStore()
        await s.fetchStatus()
        expect(s.isExpired).toBe(true)
        expect(s.remainingDays).toBe(0)
    })

    test('missing flags become false rather than undefined', async () => {
        axios.get.mockResolvedValue({ data: {} })
        const s = useSubscriptionStore()
        await s.fetchStatus()
        expect(s.isSuperAdmin).toBe(false)
        expect(s.isExpired).toBe(false)
        expect(s.isExpiringSoon).toBe(false)
    })

    test('a failed request marks the store loaded and does not crash the page', async () => {
        axios.get.mockRejectedValue(new Error('offline'))
        const s = useSubscriptionStore()

        await expect(s.fetchStatus()).resolves.toBeUndefined()
        expect(s.loaded).toBe(true)
        expect(s.isExpired).toBe(false)
    })
})
