<template>
  <Head :title="`Edit Contract Data — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background-color: var(--fv-bg); color: var(--fv-text-primary);">

      <!-- ── PAGE HEADER ─────────────────────────────────────────────── -->
      <div style="background-color: var(--fv-bg-header); border-bottom: 1px solid var(--fv-border);">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 py-5">
          <div class="flex items-center justify-between gap-4 flex-wrap">

            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--fv-gold);">
                {{ company.name }} · Contract Analysis
              </p>
              <h1 class="text-xl font-bold" style="color: var(--fv-text-primary);">Edit Contract Data</h1>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">
                Click any cell to edit it inline · Only your active mapped fields are shown · Filtered by Contract Start Date
              </p>
            </div>

            <!-- Back -->
            <Link :href="route('company.contracts.upload-page', { company: company.id })"
              class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg transition-all fv-btn-secondary">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
              </svg>
              Back to Upload
            </Link>

          </div>
        </div>
      </div>
      <!-- ── END HEADER ──────────────────────────────────────────────── -->

      <div class="mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-4" style="max-width: 100%;">

        <!-- ── FILTERS BAR ──────────────────────────────────────────── -->
        <div class="rounded-xl p-4 flex items-end gap-4 flex-wrap"
          style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border);">

          <div class="flex flex-col gap-1">
            <label class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-muted);">
              Start Date From
            </label>
            <input type="date" v-model="filterFrom"
              class="fv-input rounded-lg px-3 py-2 text-sm"
              style="color: var(--zv-cyan, #48C4D8); font-weight: 600; min-width: 160px;" />
          </div>

          <div class="flex flex-col gap-1">
            <label class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-muted);">
              Start Date To
            </label>
            <input type="date" v-model="filterTo"
              class="fv-input rounded-lg px-3 py-2 text-sm"
              style="color: var(--zv-cyan, #48C4D8); font-weight: 600; min-width: 160px;" />
          </div>

          <button @click="applyFilters"
            class="px-5 py-2 rounded-lg text-sm font-semibold transition-all"
            style="background: var(--fv-blue); color: #fff; border: 1px solid transparent;"
            onmouseover="this.style.background='var(--fv-blue-hover)'"
            onmouseout="this.style.background='var(--fv-blue)'">
            Apply Filter
          </button>

          <div class="ml-auto flex items-center gap-2 flex-wrap">
            <span v-if="pendingCount > 0"
              class="text-xs font-semibold px-3 py-1.5 rounded-full"
              style="background: rgba(251,191,36,0.12); color: var(--zv-amber, #FBBF24); border: 1px solid rgba(251,191,36,0.25);">
              {{ pendingCount }} unsaved change{{ pendingCount !== 1 ? 's' : '' }}
            </span>
            <span class="text-xs font-semibold px-3 py-1.5 rounded-full"
              style="background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8); border: 1px solid var(--fv-blue-border);">
              {{ totalCount.toLocaleString() }} contracts in period
            </span>
          </div>

        </div>
        <!-- ── END FILTERS ──────────────────────────────────────────── -->

        <!-- ── FEEDBACK ─────────────────────────────────────────────── -->
        <Transition name="fade">
          <div v-if="savedMsg"
            class="px-4 py-2.5 rounded-lg text-sm flex items-center gap-2"
            style="background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.25); color: var(--zv-green, #34d399);">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            </svg>
            {{ savedMsg }}
          </div>
        </Transition>
        <Transition name="fade">
          <div v-if="errorMsg"
            class="px-4 py-2.5 rounded-lg text-sm flex items-center gap-2"
            style="background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.25); color: var(--zv-red, #f87171);">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            {{ errorMsg }}
          </div>
        </Transition>
        <!-- ── END FEEDBACK ─────────────────────────────────────────── -->

        <!-- ── TABLE ────────────────────────────────────────────────── -->
        <div class="rounded-xl overflow-hidden" style="border: 1px solid var(--fv-border);">
          <div class="overflow-x-auto overflow-y-auto" style="max-height: calc(100vh - 300px);">
            <table class="w-full text-sm border-collapse" style="min-width: max-content;">

              <thead>
                <tr style="background-color: var(--fv-bg-header); border-bottom: 2px solid var(--fv-border);">

                  <!-- Row # sticky left -->
                  <th class="sticky left-0 z-20 text-left px-3 py-3 text-xs font-semibold uppercase tracking-wider whitespace-nowrap"
                    style="background-color: var(--fv-bg-header); color: var(--fv-text-muted); min-width: 52px; border-right: 1px solid var(--fv-border);">
                    #
                  </th>

                  <!-- Dynamic columns from field mapping -->
                  <th
                    v-for="(label, key) in activeFields"
                    :key="key"
                    class="text-left px-3 py-3 text-xs font-semibold uppercase tracking-wider whitespace-nowrap"
                    style="color: var(--fv-text-muted);"
                    :style="colMinWidth(key)">
                    {{ label }}
                  </th>

                  <!-- Save sticky right -->
                  <th class="sticky right-0 z-20 text-center px-3 py-3 text-xs font-semibold uppercase tracking-wider"
                    style="background-color: var(--fv-bg-header); color: var(--fv-text-muted); min-width: 80px; border-left: 1px solid var(--fv-border);">
                    Save
                  </th>

                </tr>
              </thead>

              <tbody>
                <template v-if="tableRows.length === 0">
                  <tr>
                    <td :colspan="Object.keys(activeFields).length + 2"
                      class="text-center py-16 text-sm"
                      style="color: var(--fv-text-muted);">
                      No contract data found for the selected period.
                    </td>
                  </tr>
                </template>

                <tr
                  v-for="(row, idx) in tableRows"
                  :key="row.id"
                  :style="trStyle(row, idx)"
                  @mouseenter="hoveredRow = row.id"
                  @mouseleave="hoveredRow = null">

                  <!-- Row # sticky -->
                  <td class="sticky left-0 z-10 px-3 py-2 text-xs font-medium whitespace-nowrap"
                    :style="`background-color: ${isDirty(row.id) ? 'rgba(251,191,36,0.07)' : rowBg(idx)}; color: var(--fv-text-muted); border-right: 1px solid var(--fv-border);`">
                    {{ rows.from + idx }}
                  </td>

                  <!-- Editable cells -->
                  <td
                    v-for="(label, key) in activeFields"
                    :key="key"
                    class="px-1 py-1"
                    :style="cellContainerStyle(row.id, key)">
                    <input
                      :type="fieldInputType(key)"
                      :value="getCellValue(row.id, key, row[key])"
                      @focus="onFocus(row.id, key, row[key])"
                      @input="onInput(row.id, key, $event.target.value)"
                      @blur="onBlur(row.id, key)"
                      @keydown.enter="$event.target.blur()"
                      @keydown.escape="onEscape(row.id, key)"
                      class="w-full rounded px-2 py-1.5 text-xs transition-all outline-none"
                      :class="{ 'text-right': isNumeric(key) }"
                      :style="cellInputStyle(row.id, key)"
                      :step="isNumeric(key) ? 'any' : undefined"
                    />
                  </td>

                  <!-- Save sticky right -->
                  <td class="sticky right-0 z-10 text-center px-2 py-2"
                    :style="`background-color: ${isDirty(row.id) ? 'rgba(251,191,36,0.07)' : rowBg(idx)}; border-left: 1px solid var(--fv-border);`">
                    <button
                      v-if="isDirty(row.id)"
                      @click="saveRow(row.id)"
                      :disabled="saving[row.id]"
                      class="px-2.5 py-1 rounded text-xs font-semibold transition-all"
                      style="background: rgba(16,185,129,0.15); color: var(--zv-green, #34d399); border: 1px solid rgba(16,185,129,0.3);"
                      onmouseover="this.style.background='rgba(16,185,129,0.25)'"
                      onmouseout="this.style.background='rgba(16,185,129,0.15)'">
                      {{ saving[row.id] ? '...' : 'Save' }}
                    </button>
                    <span v-else class="text-xs" style="color: var(--fv-border);">—</span>
                  </td>

                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <!-- ── END TABLE ────────────────────────────────────────────── -->

        <!-- ── PAGINATION ───────────────────────────────────────────── -->
        <div v-if="rows.last_page > 1"
          class="flex items-center justify-between flex-wrap gap-3 py-2">

          <p class="text-xs" style="color: var(--fv-text-muted);">
            Showing {{ rows.from?.toLocaleString() }}–{{ rows.to?.toLocaleString() }}
            of {{ rows.total?.toLocaleString() }} rows
          </p>

          <div class="flex items-center gap-1 flex-wrap">
            <button v-if="rows.prev_page_url" @click="goToPage(rows.current_page - 1)"
              class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all fv-btn-secondary">← Prev</button>

            <template v-for="page in pageRange" :key="page">
              <span v-if="page === '...'" class="px-2 py-1.5 text-xs" style="color: var(--fv-text-muted);">…</span>
              <button v-else @click="goToPage(page)"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
                :style="page === rows.current_page
                  ? 'background: var(--fv-blue); color: #fff; border: 1px solid transparent;'
                  : 'background: var(--fv-bg-card); color: var(--fv-text-label); border: 1px solid var(--fv-border);'">
                {{ page }}
              </button>
            </template>

            <button v-if="rows.next_page_url" @click="goToPage(rows.current_page + 1)"
              class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all fv-btn-secondary">Next →</button>
          </div>

        </div>
        <!-- ── END PAGINATION ───────────────────────────────────────── -->

      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:       Object,
  rows:          Object,
  activeFields:  Object,   // { field_key: 'Label' } — only active mapped fields
  numericFields: Array,
  dateFields:    Array,
  dateFrom:      String,
  dateTo:        String,
  totalCount:    Number,
})

// ── State ────────────────────────────────────────────────────────────
const filterFrom     = ref(props.dateFrom)
const filterTo       = ref(props.dateTo)
const hoveredRow     = ref(null)
const savedMsg       = ref('')
const errorMsg       = ref('')
const saving         = reactive({})
const dirtyValues    = reactive({})
const originalValues = reactive({})
const focusedCell    = ref(null)
const tableRows      = ref(props.rows.data.map(r => ({ ...r })))

// ── Computed ─────────────────────────────────────────────────────────
const pendingCount = computed(() =>
  Object.keys(dirtyValues).filter(id => Object.keys(dirtyValues[id] || {}).length > 0).length
)

const pageRange = computed(() => {
  const total   = props.rows.last_page
  const current = props.rows.current_page
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1)
  const pages = []
  if (current > 3) pages.push(1, '...')
  for (let p = Math.max(1, current - 2); p <= Math.min(total, current + 2); p++) pages.push(p)
  if (current < total - 2) pages.push('...', total)
  return pages
})

// ── Helpers ──────────────────────────────────────────────────────────
function isNumeric(key) { return props.numericFields.includes(key) }
function isDate(key)    { return props.dateFields.includes(key) }
function isDirty(rowId) { return Object.keys(dirtyValues[rowId] || {}).length > 0 }
function rowBg(idx)     { return idx % 2 === 0 ? 'var(--fv-bg-card)' : 'var(--fv-bg)' }

function fieldInputType(key) {
  if (isDate(key))    return 'date'
  if (isNumeric(key)) return 'number'
  return 'text'
}

function colMinWidth(key) {
  if (isDate(key))                    return 'min-width: 145px;'
  if (isNumeric(key))                 return 'min-width: 140px;'
  if (key === 'customer_name')        return 'min-width: 200px;'
  if (key === 'contract_name')        return 'min-width: 200px;'
  if (key === 'contract_nature')      return 'min-width: 150px;'
  if (key === 'contract_status')      return 'min-width: 140px;'
  return 'min-width: 150px;'
}

function getCellValue(rowId, key, originalVal) {
  if (dirtyValues[rowId] && key in dirtyValues[rowId]) return dirtyValues[rowId][key]
  if (isDate(key) && originalVal) return String(originalVal).substring(0, 10)
  return originalVal ?? ''
}

function trStyle(row, idx) {
  return isDirty(row.id)
    ? 'border-bottom: 1px solid rgba(251,191,36,0.15); background-color: rgba(251,191,36,0.04);'
    : 'border-bottom: 1px solid var(--fv-border);'
}

function cellContainerStyle(rowId, key) {
  const active = dirtyValues[rowId] && key in dirtyValues[rowId]
  return active ? 'background: rgba(251,191,36,0.06);' : ''
}

function cellInputStyle(rowId, key) {
  const focused = focusedCell.value?.rowId === rowId && focusedCell.value?.key === key
  const dirty   = dirtyValues[rowId] && key in dirtyValues[rowId]
  const hovered = hoveredRow.value === rowId

  const color = isNumeric(key) ? '#48C4D8' : 'var(--fv-text-primary)'
  let bg     = 'transparent'
  let border = '1px solid transparent'

  if (focused) {
    bg = 'var(--fv-bg-input)'; border = '1px solid var(--fv-border-focus)'
  } else if (dirty) {
    bg = 'rgba(251,191,36,0.08)'; border = '1px solid rgba(251,191,36,0.3)'
  } else if (hovered) {
    bg = 'var(--fv-bg-hover)'; border = '1px solid var(--fv-border)'
  }

  return `background: ${bg}; border: ${border}; color: ${color}; font-weight: ${isNumeric(key) ? '600' : '400'};`
}

// ── Cell handlers ─────────────────────────────────────────────────────
function onFocus(rowId, key, originalVal) {
  focusedCell.value = { rowId, key }
  if (!originalValues[rowId]) originalValues[rowId] = {}
  if (!(key in originalValues[rowId])) originalValues[rowId][key] = originalVal
}

function onInput(rowId, key, value) {
  if (!dirtyValues[rowId]) dirtyValues[rowId] = {}
  dirtyValues[rowId][key] = value
}

function onBlur(rowId, key) {
  focusedCell.value = null
  const original = originalValues[rowId]?.[key]
  const current  = dirtyValues[rowId]?.[key]
  if (current !== undefined && String(current) === String(original ?? '')) {
    delete dirtyValues[rowId][key]
  }
}

function onEscape(rowId, key) {
  if (dirtyValues[rowId]) delete dirtyValues[rowId][key]
  focusedCell.value = null
}

// ── Save ─────────────────────────────────────────────────────────────
async function saveRow(rowId) {
  if (!isDirty(rowId)) return
  saving[rowId] = true
  errorMsg.value = ''

  try {
    const res = await axios.patch(
      `/companies/${props.company.id}/contracts/edit-data/${rowId}`,
      { ...dirtyValues[rowId] }
    )

    const idx = tableRows.value.findIndex(r => r.id === rowId)
    if (idx !== -1 && res.data.row) Object.assign(tableRows.value[idx], res.data.row)

    delete dirtyValues[rowId]
    delete originalValues[rowId]

    savedMsg.value = 'Row saved successfully.'
    setTimeout(() => { savedMsg.value = '' }, 3000)

  } catch (err) {
    errorMsg.value = err.response?.data?.message || err.response?.data?.error || 'Failed to save. Please try again.'
    setTimeout(() => { errorMsg.value = '' }, 5000)
  } finally {
    saving[rowId] = false
  }
}

// ── Navigation ────────────────────────────────────────────────────────
function applyFilters() {
  router.get(
    `/companies/${props.company.id}/contracts/edit-data`,
    { date_from: filterFrom.value, date_to: filterTo.value },
    { preserveState: false }
  )
}

function goToPage(page) {
  router.get(
    `/companies/${props.company.id}/contracts/edit-data`,
    { date_from: filterFrom.value, date_to: filterTo.value, page },
    { preserveState: false }
  )
}
</script>

<style scoped>
.fade-enter-active, .fade-leave-active { transition: opacity 0.3s ease; }
.fade-enter-from, .fade-leave-to       { opacity: 0; }

input[type=number]::-webkit-outer-spin-button,
input[type=number]::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
input[type=number] { -moz-appearance: textfield; }
</style>