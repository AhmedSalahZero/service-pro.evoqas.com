import { defineStore } from 'pinia'
import axios from 'axios'

export const useAllocationStore = defineStore('allocations', {
  state: () => ({
    loading: false,
    saving: false,
    overview: null,
    cell: null,
    error: '',
  }),

  actions: {
    baseUrl(companyId, planId) {
      return `/api/companies/${companyId}/plans/${planId}/allocations`
    },

    async loadOverview(companyId, planId) {
      this.loading = true
      this.error = ''
      try {
        const response = await axios.get(this.baseUrl(companyId, planId))
        this.overview = response.data
        return response.data
      } catch (error) {
        this.error = error?.response?.data?.message ?? 'Could not load allocations.'
        throw error
      } finally {
        this.loading = false
      }
    },

    async loadCell(companyId, planId, rowId, month) {
      this.loading = true
      this.error = ''
      try {
        const response = await axios.get(`${this.baseUrl(companyId, planId)}/${rowId}`, {
          params: { month },
        })
        this.cell = response.data
        return response.data
      } catch (error) {
        this.error = error?.response?.data?.message ?? 'Could not load allocation cell.'
        throw error
      } finally {
        this.loading = false
      }
    },

    async saveCell(companyId, planId, rowId, payload) {
      this.saving = true
      this.error = ''
      try {
        const response = await axios.post(`${this.baseUrl(companyId, planId)}/${rowId}`, payload)
        await this.loadOverview(companyId, planId)
        return response.data
      } catch (error) {
        this.error = error?.response?.data?.message ?? 'Could not save allocation.'
        throw error
      } finally {
        this.saving = false
      }
    },

    async resetCell(companyId, planId, rowId, month) {
      this.saving = true
      this.error = ''
      try {
        const response = await axios.delete(`${this.baseUrl(companyId, planId)}/${rowId}`, {
          data: { month },
        })
        await this.loadOverview(companyId, planId)
        return response.data
      } catch (error) {
        this.error = error?.response?.data?.message ?? 'Could not reset allocation.'
        throw error
      } finally {
        this.saving = false
      }
    },
  },
})
