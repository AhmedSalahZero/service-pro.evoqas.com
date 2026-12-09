<template>
  <Head :title="`Fixed Assets (Per Employee) — ${plan.name}`" />
  <AuthenticatedLayout>

    <!-- ── PLAN NAV ─────────────────────────────────────────────── -->
    <PlanNav v-bind="planNav" />

    <!-- ── MODIFIED PLAN: closed months ─────────────────────────── -->
    <div v-if="lockedMonths.length" class="px-4 sm:px-6 lg:px-8 pt-3">
      <div class="rounded-lg px-4 py-2.5 text-xs flex items-center gap-2"
        style="background:rgba(148,163,184,0.10); border:1px solid var(--fv-border); color:var(--fv-text-muted);">
        <span>🔒</span>
        <span>
          This is a Modified plan. The first {{ lockedMonths.length }} months are closed as actuals and are not shown here.
          You work on the remaining months only, and the totals below cover those months.
        </span>
      </div>
    </div>


    <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
    <div style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
      <div class="w-full px-4 sm:px-6 lg:px-8 py-5">

        <!-- Breadcrumb -->
        <div class="flex items-center gap-2 mb-3 text-xs" style="color:var(--fv-gold);">
          <Link :href="`/companies/${company.id}/plans`">Plans</Link>
          <span style="color:var(--fv-border);">/</span>
          <span style="color:var(--fv-text-muted);">{{ plan.name }}</span>
          <span style="color:var(--fv-border);">/</span>
          <span>Fixed Assets — Per Employee</span>
        </div>

        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
          <div>
            <div class="flex items-center gap-2 mb-1">
              <span class="fv-tag">FIXED ASSETS</span>
              <span class="fv-tag" style="background:rgba(72,196,216,0.08); color:var(--zv-cyan, #48C4D8); border-color:rgba(72,196,216,0.2);">
                PER EMPLOYEE
              </span>
              <span v-if="calcRows.length > 0" class="fv-tag-gold">CALCULATED</span>
            </div>
            <h1 class="text-xl font-bold" style="color:var(--fv-text-primary);">
              Per-Employee Fixed Assets Projection
            </h1>
            <p class="text-sm mt-0.5" style="color:var(--fv-text-muted);">
              {{ company.name }} · {{ plan.name }} · {{ plan.plan_year }}
            </p>
          </div>

          <!-- Action buttons -->
          <div class="flex items-center gap-2 flex-wrap">
            <!-- Summary pill -->
            <div v-if="rows.length > 0"
              class="hidden md:flex items-center gap-4 rounded-lg px-4 py-2 text-xs"
              style="background:var(--fv-bg-card); border:1px solid var(--fv-border);">
              <span style="color:var(--fv-text-muted);">
                Rows: <span class="font-semibold" style="color:var(--fv-text-primary);">{{ rows.length }}</span>
              </span>
              <span style="color:var(--fv-border);">|</span>
              <span style="color:var(--fv-text-muted);">
                Total CAPEX:
                <span class="font-semibold" style="color:var(--fv-gold);">{{ fmt(totalCapex) }}</span>
              </span>
            </div>

            <!-- Save -->
            <button @click="saveRows" :disabled="saving || calculating"
              class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg fv-btn-secondary disabled:opacity-50">
              <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ saving ? 'Saving…' : 'Save' }}
            </button>

            <!-- Calculate -->
            <button @click="calculate" :disabled="calculating || saving || rows.length === 0"
              class="flex items-center gap-2 text-sm font-semibold px-5 py-2 rounded-lg text-white disabled:opacity-50"
              style="background:var(--fv-blue);">
              <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ calculating ? 'Calculating…' : 'Calculate' }}
            </button>

            <!-- Save & Next -->
            <button @click="saveAndNext" :disabled="saving || calculating"
              class="flex items-center gap-2 text-sm font-semibold px-5 py-2 rounded-lg text-white disabled:opacity-50"
              style="background:linear-gradient(135deg,#0C447C,var(--zv-teal, #1490A8));">
              <template v-if="!saving">
                Save &amp; Next
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
              </template>
              <template v-else>
                <svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                Saving…
              </template>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- ── FLASH ─────────────────────────────────────────────────── -->
    <transition name="modal">
      <div v-if="flashMsg"
        class="mx-4 sm:mx-6 lg:mx-8 mt-4 px-4 py-3 rounded-lg text-sm font-medium flex items-center gap-2"
        :style="flashMsg.type === 'success'
          ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3); color:var(--zv-green, #34d399);'
          : 'background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.3); color:var(--zv-red, #f87171);'">
        {{ flashMsg.text }}
      </div>
    </transition>

    <!-- ── NO SETTINGS WARNING ───────────────────────────────────── -->
    <div v-if="assetSettings.length === 0"
      class="mx-4 sm:mx-6 lg:mx-8 mt-6 p-5 rounded-xl"
      style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border);">
      <div class="flex items-start gap-3">
        <svg class="w-5 h-5 mt-0.5 flex-shrink-0" style="color:var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
        </svg>
        <div>
          <p class="font-semibold" style="color:var(--fv-gold);">No Per-Employee Assets Configured</p>
          <p class="text-sm mt-1" style="color:var(--fv-text-muted);">
            Go to <strong>Company Settings → Fixed Assets</strong> and add assets tagged as Employee assets.
          </p>
        </div>
      </div>
    </div>

    <!-- ── MAIN CONTENT ──────────────────────────────────────────── -->
    <div class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-5">

      <!-- Info banner -->
      <div class="rounded-xl px-4 py-3 text-sm flex items-start gap-3"
        style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border);">
        <svg class="w-4 h-4 mt-0.5 flex-shrink-0" style="color:var(--fv-blue);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <span style="color:var(--fv-text-muted);">
          Per-employee assets are always <strong style="color:var(--fv-text-primary);">cash purchases (100% equity)</strong>.
          Select the department, title, asset type, unit cost per employee, headcount, and depreciation life.
          Total cost = Unit Cost × Headcount.
        </span>
      </div>

      <!-- Add Row button -->
      <div class="flex items-center justify-between">
        <p class="text-sm" style="color:var(--fv-text-muted);">
          Define each asset type issued to employees — one row per asset per title.
        </p>
        <button @click="addRow"
          :disabled="assetSettings.length === 0 || allTitles.length === 0"
          class="flex items-center gap-2 text-white text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-40"
          style="background:var(--fv-blue);">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
          </svg>
          Add Row
        </button>
      </div>

      <!-- Empty state -->
      <div v-if="rows.length === 0 && assetSettings.length > 0"
        class="rounded-xl p-16 text-center fv-card">
        <div class="text-5xl mb-3">👤</div>
        <p class="text-sm" style="color:var(--fv-text-muted);">No per-employee assets yet. Click "Add Row" to start.</p>
      </div>

      <!-- ── ASSET ROWS TABLE ──────────────────────────────────── -->
      <div v-if="rows.length > 0" class="fv-card overflow-hidden p-0">
        <div style="border-bottom:1px solid var(--fv-border); padding:14px 20px;"
          class="flex items-center justify-between">
          <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-blue);">
            Asset Rows
          </span>
          <span class="text-xs" style="color:var(--fv-text-muted);">{{ rows.length }} row(s)</span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border);">
                <th class="text-left px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:140px;">Department</th>
                <th class="text-left px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:150px;">Title</th>
                <th class="text-left px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:160px;">Asset Type</th>
                <th class="text-right px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:120px;">Unit Cost</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:90px;">Headcount</th>
                <th class="text-right px-4 py-3 text-xs font-semibold" style="color:var(--fv-gold); min-width:120px;">Total Cost</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:100px;">Dep. Years</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:110px;">Start Date</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:70px;"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in rows" :key="row._uid"
                style="border-bottom:1px solid var(--fv-border);"
                :style="idx % 2 === 0 ? 'background:var(--fv-bg-card);' : 'background:var(--fv-bg);'">

                <!-- Department -->
                <td class="px-4 py-3">
                  <select v-model="row.manpower_department_id"
                    @change="row.manpower_title_id = ''; row.headcount = countForTitle(row)"
                    class="fv-select w-full rounded-lg px-2 py-1.5 text-sm">
                    <option value="">— Dept —</option>
                    <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                  </select>
                </td>

                <!-- Title -->
                <td class="px-4 py-3">
                  <select v-model="row.manpower_title_id"
                    @change="row.headcount = countForTitle(row)"
                    class="fv-select w-full rounded-lg px-2 py-1.5 text-sm"
                    :disabled="!row.manpower_department_id">
                    <option value="">— Title —</option>
                    <option v-for="t in titlesForDept(row.manpower_department_id)"
                      :key="t.id" :value="t.id">
                      {{ t.title_name }}
                    </option>
                  </select>
                </td>

                <!-- Asset Type dropdown -->
                <td class="px-4 py-3">
                  <select v-model="row.fixed_asset_setting_id"
                    @change="onAssetSelected(row)"
                    class="fv-select w-full rounded-lg px-2 py-1.5 text-sm">
                    <option value="">— Asset —</option>
                    <option v-for="s in assetSettings" :key="s.id" :value="s.id">
                      {{ s.asset_name }}
                    </option>
                  </select>
                </td>

                <!-- Unit Cost -->
                <td class="px-4 py-3 text-right">
                  <input v-model.number="row.unit_cost"
                    type="number" min="0" step="0.01"
                    @input="recalcTotal(row)"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm text-right w-full"
                    style="color:var(--zv-cyan, #48C4D8); font-weight:600;"
                    placeholder="0.00" />
                </td>

                <!-- Headcount -->
                <td class="px-4 py-3 text-center">
                  <input v-model.number="row.headcount"
                    type="number" min="1" step="1"
                    @input="recalcTotal(row)"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm text-center w-20 mx-auto block"
                    style="color:var(--zv-cyan, #48C4D8); font-weight:600;" />
                </td>

                <!-- Total Cost (read-only computed) -->
                <td class="px-4 py-3 text-right">
                  <span class="font-bold text-sm" style="color:var(--fv-gold);">
                    {{ fmt(row.total_cost) }}
                  </span>
                </td>

                <!-- Dep Years -->
                <td class="px-4 py-3 text-center">
                  <input v-model.number="row.depreciation_years"
                    type="number" min="1" max="50" step="1"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm text-center w-20 mx-auto block"
                    style="color:var(--zv-cyan, #48C4D8); font-weight:600;"
                    placeholder="3" />
                </td>

                <!-- Start Date -->
                <td class="px-4 py-3 text-center">
                  <input v-model="row.start_date"
                    type="month"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm"
                    :min="`${plan.plan_year}-01`"
                    :max="`${plan.plan_year}-12`" />
                </td>

                <!-- Delete -->
                <td class="px-4 py-3 text-center">
                  <button @click="removeRow(idx)" class="fv-action-btn fv-action-btn-danger mx-auto">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                  </button>
                </td>
              </tr>
            </tbody>

            <!-- Footer totals -->
            <tfoot>
              <tr style="background:var(--fv-bg); border-top:2px solid var(--fv-border);">
                <td colspan="5" class="px-4 py-3 text-xs font-bold" style="color:var(--fv-gold);">TOTAL</td>
                <td class="px-4 py-3 text-right text-sm font-bold" style="color:var(--fv-gold);">{{ fmt(totalCapex) }}</td>
                <td colspan="3"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <!-- ── CALCULATIONS TABLE ────────────────────────────────── -->
      <div v-if="calcRows.length > 0" class="fv-card overflow-hidden p-0">
        <div style="border-bottom:1px solid var(--fv-border); padding:14px 20px;"
          class="flex items-center gap-3">
          <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-gold);">
            Per-Employee Assets Calculations — 12-Month Depreciation
          </span>
          <span class="fv-tag-gold">Persisted</span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-xs">
            <thead>
              <tr style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border);">
                <th class="text-left px-4 py-2 font-semibold" style="color:var(--fv-text-muted); min-width:180px;">Asset / Title</th>
                <th v-for="mi in openIdx" :key="mi"
                  class="text-right px-2 py-2 font-semibold" style="color:var(--fv-text-muted); min-width:72px;">
                    {{ monthLabels[mi] }}
                </th>
                <th class="text-right px-4 py-2 font-semibold" style="color:var(--fv-gold); min-width:90px;">{{ lockedMonths.length ? 'Remaining' : 'Annual' }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(c, ci) in calcRows" :key="'calc-'+c.asset_row_id"
                :style="ci % 2 === 0 ? 'background:var(--fv-bg-card);' : 'background:var(--fv-bg);'"
                style="border-bottom:1px solid var(--fv-border);">
                <td class="px-4 py-2">
                  <div class="font-medium" style="color:var(--fv-text-primary);">
                    {{ rowLabelById(c.asset_row_id) }}
                  </div>
                  <div class="text-xs" style="color:var(--fv-blue);">Depreciation</div>
                </td>
                <td v-for="mi in openIdx" :key="mi"
                  class="px-2 py-2 text-right" style="color:var(--fv-text-primary);">
                  {{ c.dep[mi] > 0 ? fmt(c.dep[mi]) : '—' }}
                </td>
                <td class="px-4 py-2 text-right font-semibold" style="color:var(--fv-gold);">
                  {{ fmt(sumOpen(c.dep)) }}
                </td>
              </tr>

              <!-- Grand total depreciation -->
              <tr style="background:var(--fv-bg-modal); border-top:2px solid var(--fv-gold-border);">
                <td class="px-4 py-3 text-xs font-bold" style="color:var(--fv-gold);">TOTAL DEPRECIATION</td>
                <td v-for="mi in openIdx" :key="mi"
                  class="px-2 py-3 text-right text-xs font-semibold" style="color:var(--fv-gold);">
                  {{ totalDepByMonth[mi] > 0 ? fmt(totalDepByMonth[mi]) : '—' }}
                </td>
                <td class="px-4 py-3 text-right text-xs font-bold" style="color:var(--fv-gold);">
                  {{ fmt(sumOpen(totalDepByMonth)) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

    </div>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

const props = defineProps({
  lockedMonths:  { type: Array,  default: () => [] },
  company:       { type: Object, required: true },
  plan:          { type: Object, required: true },
  assetSettings: { type: Array,  default: () => [] },
  departments:   { type: Array,  default: () => [] },
  allTitles:     { type: Array,  default: () => [] },
  savedRows:     { type: Array,  default: () => [] },
  calcRows:      { type: Array,  default: () => [] },
  planNav:       { type: Object, required: true },
})

// ── Month labels ─────────────────────────────────────────────
const monthLabels = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']

// ── Row helpers ───────────────────────────────────────────────
let _uid = 0
const makeUid = () => ++_uid

function hydrateRow(r = {}) {
  return {
    _uid:                    makeUid(),
    id:                      r.id || null,
    fixed_asset_setting_id:  r.fixed_asset_setting_id || '',
    asset_name:              r.asset_name || '',
    manpower_department_id:  r.manpower_department_id || '',
    manpower_title_id:       r.manpower_title_id || '',
    headcount:               r.headcount || 1,
    unit_cost:               r.unit_cost || 0,
    total_cost:              r.total_cost || 0,
    depreciation_years:      r.depreciation_years || 0,
    start_date:              r.start_date || `${props.plan.plan_year}-01`,
    sort_order:              r.sort_order || 0,
  }
}

const rows     = ref(props.savedRows.map(hydrateRow))
const calcRows = ref([...props.calcRows])
// After Calculate the page reloads calcRows from the server - keep the table in step with it
watch(() => props.calcRows, (v) => { calcRows.value = [...(v || [])] })

// ── Department / Title filtering ──────────────────────────────
function titlesForDept(deptId) {
  if (!deptId) return []
  return props.allTitles.filter(t => t.manpower_department_id === deptId)
}

function countForTitle(row) {
  // Default headcount = 1; user will override
  return row.headcount || 1
}

function onAssetSelected(row) {
  const setting = props.assetSettings.find(s => s.id === row.fixed_asset_setting_id)
  if (setting) row.asset_name = setting.asset_name
}

function recalcTotal(row) {
  row.total_cost = Math.round((row.unit_cost || 0) * (row.headcount || 1) * 100) / 100
}

// ── Add / remove ─────────────────────────────────────────────
function addRow() {
  rows.value.push(hydrateRow())
}

function removeRow(idx) {
  rows.value.splice(idx, 1)
}

// ── Label lookup for calc table ───────────────────────────────
function rowLabelById(assetRowId) {
  const r = rows.value.find(x => x.id === assetRowId)
  if (!r) return `Asset Row #${assetRowId}`
  const titleObj = props.allTitles.find(t => t.id === r.manpower_title_id)
  const titleName = titleObj?.title_name || ''
  return `${r.asset_name}${titleName ? ' — ' + titleName : ''}`
}

// ── Computed totals ───────────────────────────────────────────
const totalCapex = computed(() => rows.value.reduce((s, r) => s + (Number(r.total_cost) || 0), 0))

const totalDepByMonth = computed(() => {
  const totals = Array(12).fill(0)
  calcRows.value.forEach(c => {
    c.dep.forEach((v, mi) => { totals[mi] += v })
  })
  return totals
})
const grandTotalDep = computed(() => totalDepByMonth.value.reduce((s, v) => s + v, 0))

// Closed months of a Modified plan are not shown: only the open months get a column,
// and the totals add up the open months only.
const openIdx = computed(() => monthLabels.map((_, i) => i).filter(i => !props.lockedMonths.includes(i)))
const sumOpen = (arr) => (arr || []).reduce((s, v, i) => (props.lockedMonths.includes(i) ? s : s + (Number(v) || 0)), 0)

// ── Formatting ────────────────────────────────────────────────
function fmt(v) {
  if (!v || v === 0) return '—'
  return Number(v).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── CSRF / fetch ──────────────────────────────────────────────
function csrfToken() {
  const match = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))
  return match ? decodeURIComponent(match.split('=')[1]) : ''
}

async function apiFetch(url, options = {}) {
  return fetch(url, {
    credentials: 'include',
    headers: {
      'Content-Type':  'application/json',
      'Accept':        'application/json',
      'X-XSRF-TOKEN':  csrfToken(),
      ...options.headers,
    },
    ...options,
  })
}

// ── Flash / state ─────────────────────────────────────────────
const saving      = ref(false)
const calculating = ref(false)
const flashMsg    = ref(null)

function showFlash(text, type = 'success') {
  flashMsg.value = { text, type }
  setTimeout(() => { flashMsg.value = null }, 3500)
}

// ── Save ──────────────────────────────────────────────────────
async function saveRows() {
  saving.value = true
  try {
    const payload = rows.value.map(({ _uid, ...rest }) => rest)
    const res  = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/per-employee`,
      { method: 'POST', body: JSON.stringify({ rows: payload }) }
    )
    const json = await res.json()
    if (json.success) showFlash('Per-employee assets saved.')
    else showFlash(json.message || 'Save failed.', 'error')
  } catch { showFlash('Save failed.', 'error') }
  finally { saving.value = false }
}

// ── Calculate ─────────────────────────────────────────────────
async function calculate() {
  if (rows.value.length === 0) return
  saving.value = true
  try {
    const payload = rows.value.map(({ _uid, ...rest }) => rest)
    await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/per-employee`,
      { method: 'POST', body: JSON.stringify({ rows: payload }) }
    )
  } catch { showFlash('Save before calculate failed.', 'error'); saving.value = false; return }
  saving.value = false

  calculating.value = true
  try {
    const res  = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/per-employee/calculate`,
      { method: 'POST', body: JSON.stringify({}) }
    )
    const json = await res.json()
    if (json.success) {
      showFlash(`Calculated: ${json.summary?.rows_calculated ?? 0} row(s) — depreciation persisted.`)
      router.reload({ only: ['calcRows', 'planNav'] })
    } else {
      showFlash(json.message || 'Calculation failed.', 'error')
    }
  } catch { showFlash('Calculation failed.', 'error') }
  finally { calculating.value = false }
}

// ── Save & Next ───────────────────────────────────────────────
async function saveAndNext() {
  saving.value = true
  try {
    const payload = rows.value.map(({ _uid, ...rest }) => rest)
    const res  = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/per-employee`,
      { method: 'POST', body: JSON.stringify({ rows: payload }) }
    )
    const json = await res.json()
    if (json.success) {
      // Next step: Opening Balances
      router.visit(`/companies/${props.company.id}/plans/${props.plan.id}/opening-balances`)
    } else showFlash(json.message || 'Save failed.', 'error')
  } catch { showFlash('Save failed.', 'error') }
  finally { saving.value = false }
}
</script>

<style scoped>
.fv-locked-col { opacity: 0.45; background: rgba(148,163,184,0.08); }
</style>
