<template>
  <Head :title="`Edit Sales Data — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background-color: var(--fv-bg); color: var(--fv-text-primary);">

      <!-- ── PAGE HEADER ─────────────────────────────────────────────── -->
      <div style="background-color: var(--fv-bg-header); border-bottom: 1px solid var(--fv-border);">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 py-5">
          <div class="flex items-center justify-between gap-4 flex-wrap">

            <!-- Title + Breadcrumb -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--fv-gold);">
                {{ company.name }} · Sales Analysis
              </p>
              <h1 class="text-xl font-bold" style="color: var(--fv-text-primary);">Edit Sales Data</h1>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">
                Click any cell to edit it inline · Changes save automatically when you click away
              </p>
            </div>

            <!-- Back button -->
            <Link :href="`/companies/${company.id}/sales/upload`"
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

          <!-- Date From -->
          <div class="flex flex-col gap-1">
            <label class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-muted);">
              Date From
            </label>
            <input
              type="date"
              v-model="filterFrom"
              class="fv-input rounded-lg px-3 py-2 text-sm"
              style="color: var(--zv-cyan, #48C4D8); font-weight: 600; min-width: 160px;"
            />
          </div>

          <!-- Date To -->
          <div class="flex flex-col gap-1">
            <label class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-muted);">
              Date To
            </label>
            <input
              type="date"
              v-model="filterTo"
              class="fv-input rounded-lg px-3 py-2 text-sm"
              style="color: var(--zv-cyan, #48C4D8); font-weight: 600; min-width: 160px;"
            />
          </div>

          <!-- Apply -->
          <button
            @click="applyFilters"
            class="px-5 py-2 rounded-lg text-sm font-semibold transition-all"
            style="background: var(--fv-blue); color: #fff; border: 1px solid transparent;"
            onmouseover="this.style.background='var(--fv-blue-hover)'"
            onmouseout="this.style.background='var(--fv-blue)'">
            Apply Filter
          </button>

          <!-- Row count badge -->
          <div class="ml-auto flex items-center gap-2">
            <span v-if="pendingCount > 0"
              class="text-xs font-semibold px-3 py-1.5 rounded-full"
              style="background: rgba(251,191,36,0.12); color: var(--zv-amber, #FBBF24); border: 1px solid rgba(251,191,36,0.25);">
              {{ pendingCount }} unsaved change{{ pendingCount !== 1 ? 's' : '' }}
            </span>
            <span class="text-xs font-semibold px-3 py-1.5 rounded-full"
              style="background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8); border: 1px solid var(--fv-blue-border);">
              {{ totalCount.toLocaleString() }} rows in period
            </span>
          </div>

        </div>
        <!-- ── END FILTERS ──────────────────────────────────────────── -->

        <!-- ── SAVE FEEDBACK ────────────────────────────────────────── -->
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
        <div class="rounded-xl overflow-hidden"
          style="border: 1px solid var(--fv-border);">

          <!-- Scrollable wrapper -->
          <div class="overflow-x-auto overflow-y-auto" style="max-height: calc(100vh - 300px);">
            <table class="w-full text-sm border-collapse" style="min-width: max-content;">

              <!-- Sticky header -->
              <thead>
                <tr style="background-color: var(--fv-bg-header); border-bottom: 2px solid var(--fv-border);">
                  <!-- Row # -->
                  <th class="sticky left-0 z-20 text-left px-3 py-3 text-xs font-semibold uppercase tracking-wider whitespace-nowrap"
                    style="background-color: var(--fv-bg-header); color: var(--fv-text-muted); min-width: 52px; border-right: 1px solid var(--fv-border);">
                    #
                  </th>
                  <!-- Dynamic columns -->
                  <th
                    v-for="(label, key) in activeFields"
                    :key="key"
                    class="text-left px-3 py-3 text-xs font-semibold uppercase tracking-wider whitespace-nowrap"
                    style="color: var(--fv-text-muted);"
                    :style="colMinWidth(key)">
                    {{ label }}
                  </th>
                  <!-- Save column -->
                  <th class="sticky right-0 z-20 text-center px-3 py-3 text-xs font-semibold uppercase tracking-wider"
                    style="background-color: var(--fv-bg-header); color: var(--fv-text-muted); min-width: 80px; border-left: 1px solid var(--fv-border);">
                    Save
                  </th>
                </tr>
              </thead>

              <!-- Body -->
              <tbody>
                <template v-if="tableRows.length === 0">
                  <tr>
                    <td :colspan="Object.keys(activeFields).length + 2"
                      class="text-center py-16 text-sm"
                      style="color: var(--fv-text-muted);">
                      No sales data found for the selected period.
                    </td>
                  </tr>
                </template>

                <tr
                  v-for="(row, idx) in tableRows"
                  :key="row.id"
                  :style="rowStyle(row)"
                  @mouseenter="hoveredRow = row.id"
                  @mouseleave="hoveredRow = null">

                  <!-- Row number — sticky left -->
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
                      :style="cellInputStyle(row.id, key)"
                      :step="isNumeric(key) ? 'any' : undefined"
                    />
                  </td>

                  <!-- Save button — sticky right -->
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
                      <span v-if="saving[row.id]">...</span>
                      <span v-else>Save</span>
                    </button>
                    <span v-else class="text-xs" style="color: var(--fv-border);">—</span>
                  </td>

                </tr>
              </tbody>

            </table>
          </div>
          <!-- ── END TABLE ──────────────────────────────────────────── -->

        </div>

        <!-- ── PAGINATION ───────────────────────────────────────────── -->
        <div v-if="rows.last_page > 1"
          class="flex items-center justify-between flex-wrap gap-3 py-2">

          <p class="text-xs" style="color: var(--fv-text-muted);">
            Showing {{ rows.from?.toLocaleString() }}–{{ rows.to?.toLocaleString() }}
            of {{ rows.total?.toLocaleString() }} rows
          </p>

          <div class="flex items-center gap-1">
            <!-- Prev -->
            <button
              v-if="rows.prev_page_url"
              @click="goToPage(rows.current_page - 1)"
              class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all fv-btn-secondary">
              ← Prev
            </button>

            <!-- Page numbers -->
            <template v-for="page in pageRange" :key="page">
              <span v-if="page === '...'"
                class="px-2 py-1.5 text-xs"
                style="color: var(--fv-text-muted);">…</span>
              <button
                v-else
                @click="goToPage(page)"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
                :style="page === rows.current_page
                  ? 'background: var(--fv-blue); color: #fff; border: 1px solid transparent;'
                  : 'background: var(--fv-bg-card); color: var(--fv-text-label); border: 1px solid var(--fv-border);'">
                {{ page }}
              </button>
            </template>

            <!-- Next -->
            <button
              v-if="rows.next_page_url"
              @click="goToPage(rows.current_page + 1)"
              class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all fv-btn-secondary">
              Next →
            </button>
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

// ── Props ────────────────────────────────────────────────────────────
const props = defineProps({
  company:       Object,
  rows:          Object,   // Laravel paginator
  activeFields:  Object,   // { field_key: 'Label', ... }
  numericFields: Array,
  dateFrom:      String,
  dateTo:        String,
  totalCount:    Number,
})

// ── State ────────────────────────────────────────────────────────────
const filterFrom  = ref(props.dateFrom)
const filterTo    = ref(props.dateTo)
const hoveredRow  = ref(null)
const savedMsg    = ref('')
const errorMsg    = ref('')
const saving      = reactive({})   // { rowId: true/false }

// dirtyValues: { rowId: { field: newValue } }
// originalValues: { rowId: { field: originalValue } } — for Escape-key revert
const dirtyValues    = reactive({})
const originalValues = reactive({})

// Local copy of row data so we can reflect saves without a page reload
const tableRows = ref(props.rows.data.map(r => ({ ...r })))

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
function isNumeric(key)      { return props.numericFields.includes(key) }
function isDirty(rowId)      { return Object.keys(dirtyValues[rowId] || {}).length > 0 }
function rowBg(idx)          { return idx % 2 === 0 ? 'var(--fv-bg-card)' : 'var(--fv-bg)' }

function colMinWidth(key) {
  if (key === 'date')            return 'min-width: 130px;'
  if (isNumeric(key))            return 'min-width: 130px;'
  if (key === 'customer_name')   return 'min-width: 200px;'
  if (key === 'document_number') return 'min-width: 150px;'
  return 'min-width: 140px;'
}

function fieldInputType(key) {
  if (key === 'date')   return 'date'
  if (isNumeric(key))   return 'number'
  return 'text'
}

function getCellValue(rowId, key, originalVal) {
  if (dirtyValues[rowId] && key in dirtyValues[rowId]) {
    return dirtyValues[rowId][key]
  }
  // Format date for <input type="date"> — needs YYYY-MM-DD
  if (key === 'date' && originalVal) {
    return originalVal.substring(0, 10)
  }
  return originalVal ?? ''
}

function rowStyle(row) {
  const dirty = isDirty(row.id)
  return dirty
    ? 'border-bottom: 1px solid rgba(251,191,36,0.15); background-color: rgba(251,191,36,0.04);'
    : 'border-bottom: 1px solid var(--fv-border);'
}

function cellContainerStyle(rowId, key) {
  const active = dirtyValues[rowId] && key in dirtyValues[rowId]
  return active
    ? 'background: rgba(251,191,36,0.06);'
    : ''
}

function cellInputStyle(rowId, key) {
  const active  = dirtyValues[rowId] && key in dirtyValues[rowId]
  const focused = focusedCell.value?.rowId === rowId && focusedCell.value?.key === key

  let color = 'var(--fv-text-primary)'
  if (isNumeric(key)) color = '#48C4D8'

  let bg     = 'transparent'
  let border = '1px solid transparent'

  if (focused) {
    bg     = 'var(--fv-bg-input)'
    border = '1px solid var(--fv-border-focus)'
  } else if (active) {
    bg     = 'rgba(251,191,36,0.08)'
    border = '1px solid rgba(251,191,36,0.3)'
  } else if (hoveredRow.value === rowId) {
    bg     = 'var(--fv-bg-hover)'
    border = '1px solid var(--fv-border)'
  }

  return `background: ${bg}; border: ${border}; color: ${color}; font-weight: ${isNumeric(key) ? '600' : '400'};`
}

// ── Focus tracking ────────────────────────────────────────────────────
const focusedCell = ref(null)

function onFocus(rowId, key, originalVal) {
  focusedCell.value = { rowId, key }
  // Store original for escape-revert
  if (!originalValues[rowId]) originalValues[rowId] = {}
  if (!(key in originalValues[rowId])) {
    originalValues[rowId][key] = originalVal
  }
}

function onInput(rowId, key, value) {
  if (!dirtyValues[rowId]) dirtyValues[rowId] = {}
  dirtyValues[rowId][key] = value
}

function onBlur(rowId, key) {
  focusedCell.value = null
  // If value is same as original, remove from dirty
  const original = originalValues[rowId]?.[key]
  const current  = dirtyValues[rowId]?.[key]
  if (current !== undefined && String(current) === String(original ?? '')) {
    delete dirtyValues[rowId][key]
  }
}

function onEscape(rowId, key) {
  // Revert to original
  if (dirtyValues[rowId]) {
    delete dirtyValues[rowId][key]
  }
  // Force re-render by triggering input event with original value
  focusedCell.value = null
}

// ── Save ─────────────────────────────────────────────────────────────
async function saveRow(rowId) {
  if (!isDirty(rowId)) return
  saving[rowId] = true
  errorMsg.value = ''

  try {
    const payload = { ...dirtyValues[rowId] }
    const res = await axios.patch(
      `/companies/${props.company.id}/sales/edit-data/${rowId}`,
      payload
    )

    // Update local row data
    const idx = tableRows.value.findIndex(r => r.id === rowId)
    if (idx !== -1 && res.data.row) {
      Object.assign(tableRows.value[idx], res.data.row)
    }

    // Clear dirty state for this row
    delete dirtyValues[rowId]
    delete originalValues[rowId]

    // Show success message
    savedMsg.value = 'Row saved successfully.'
    setTimeout(() => { savedMsg.value = '' }, 3000)

  } catch (err) {
    const msg = err.response?.data?.message
      || err.response?.data?.error
      || 'Failed to save row. Please try again.'
    errorMsg.value = msg
    setTimeout(() => { errorMsg.value = '' }, 5000)
  } finally {
    saving[rowId] = false
  }
}

// ── Filters & Pagination ─────────────────────────────────────────────
function applyFilters() {
  router.get(
    `/companies/${props.company.id}/sales/edit-data`,
    { date_from: filterFrom.value, date_to: filterTo.value },
    { preserveState: false }
  )
}

function goToPage(page) {
  router.get(
    `/companies/${props.company.id}/sales/edit-data`,
    { date_from: filterFrom.value, date_to: filterTo.value, page },
    { preserveState: false }
  )
}
</script>

<style scoped>
.fade-enter-active, .fade-leave-active { transition: opacity 0.3s ease; }
.fade-enter-from, .fade-leave-to       { opacity: 0; }

/* Hide number input spin arrows for a cleaner look */
input[type=number]::-webkit-outer-spin-button,
input[type=number]::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
input[type=number] { -moz-appearance: textfield; }
</style>