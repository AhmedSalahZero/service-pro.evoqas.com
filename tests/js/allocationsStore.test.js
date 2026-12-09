// ══════════════════════════════════════════════════════════════════
//  allocationsStore.test.js
//
//  resources/js/stores/allocations.js - talks to the Business Unit
//  allocation endpoints of a plan. The server is replaced by a fake.
//   - every call goes to the right address with the right data
//   - "loading" / "saving" switch on and always switch off again
//   - a failure shows the server's message (or a plain fallback) and the
//     error is still thrown so the screen can react
//   - saving or resetting a cell reloads the overview afterwards
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import axios from 'axios'
import { useAllocationStore } from '../../resources/js/stores/allocations.js'

vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }))

const BASE = '/api/companies/7/plans/42/allocations'

beforeEach(() => {
    setActivePinia(createPinia())
    axios.get.mockReset(); axios.post.mockReset(); axios.delete.mockReset()
})

describe('loading', () => {
    test('overview is read from the plan allocations address', async () => {
        axios.get.mockResolvedValue({ data: { rows: [1, 2] } })
        const s = useAllocationStore()
        const out = await s.loadOverview(7, 42)

        expect(axios.get).toHaveBeenCalledWith(BASE)
        expect(out).toEqual({ rows: [1, 2] })
        expect(s.overview).toEqual({ rows: [1, 2] })
        expect(s.loading).toBe(false)
        expect(s.error).toBe('')
    })

    test('one cell is read with its month', async () => {
        axios.get.mockResolvedValue({ data: { amount: 5 } })
        const s = useAllocationStore()
        await s.loadCell(7, 42, 9, '2026-03')

        expect(axios.get).toHaveBeenCalledWith(`${BASE}/9`, { params: { month: '2026-03' } })
        expect(s.cell).toEqual({ amount: 5 })
    })

    test('a failed overview shows the server message, switches loading off and still throws', async () => {
        axios.get.mockRejectedValue({ response: { data: { message: 'No access' } } })
        const s = useAllocationStore()

        await expect(s.loadOverview(7, 42)).rejects.toBeTruthy()
        expect(s.error).toBe('No access')
        expect(s.loading).toBe(false)
    })

    test('a failure with no server message uses a plain fallback', async () => {
        axios.get.mockRejectedValue(new Error('offline'))
        const s = useAllocationStore()

        await expect(s.loadOverview(7, 42)).rejects.toBeTruthy()
        expect(s.error).toBe('Could not load allocations.')

        await expect(s.loadCell(7, 42, 9, '2026-03')).rejects.toBeTruthy()
        expect(s.error).toBe('Could not load allocation cell.')
    })

    test('a new load clears the old error', async () => {
        axios.get.mockRejectedValueOnce(new Error('x')).mockResolvedValueOnce({ data: {} })
        const s = useAllocationStore()
        await expect(s.loadOverview(7, 42)).rejects.toBeTruthy()
        await s.loadOverview(7, 42)
        expect(s.error).toBe('')
    })
})

describe('saving and resetting', () => {
    test('saving a cell posts it and then reloads the overview', async () => {
        axios.post.mockResolvedValue({ data: { ok: true } })
        axios.get.mockResolvedValue({ data: { rows: ['fresh'] } })
        const s = useAllocationStore()

        const out = await s.saveCell(7, 42, 9, { month: '2026-03', pct: 40 })

        expect(axios.post).toHaveBeenCalledWith(`${BASE}/9`, { month: '2026-03', pct: 40 })
        expect(axios.get).toHaveBeenCalledWith(BASE)
        expect(out).toEqual({ ok: true })
        expect(s.overview).toEqual({ rows: ['fresh'] })
        expect(s.saving).toBe(false)
    })

    test('a failed save shows the message, switches saving off and does not reload', async () => {
        axios.post.mockRejectedValue({ response: { data: { message: 'Total is over 100%' } } })
        const s = useAllocationStore()

        await expect(s.saveCell(7, 42, 9, {})).rejects.toBeTruthy()
        expect(s.error).toBe('Total is over 100%')
        expect(s.saving).toBe(false)
        expect(axios.get).not.toHaveBeenCalled()
    })

    test('resetting a cell deletes it with its month and then reloads', async () => {
        axios.delete.mockResolvedValue({ data: { ok: true } })
        axios.get.mockResolvedValue({ data: { rows: [] } })
        const s = useAllocationStore()

        await s.resetCell(7, 42, 9, '2026-03')

        expect(axios.delete).toHaveBeenCalledWith(`${BASE}/9`, { data: { month: '2026-03' } })
        expect(axios.get).toHaveBeenCalledWith(BASE)
        expect(s.saving).toBe(false)
    })

    test('a failed reset uses the plain fallback message', async () => {
        axios.delete.mockRejectedValue(new Error('offline'))
        const s = useAllocationStore()

        await expect(s.resetCell(7, 42, 9, '2026-03')).rejects.toBeTruthy()
        expect(s.error).toBe('Could not reset allocation.')
        expect(s.saving).toBe(false)
    })
})
