<template>
  <Head :title="`Last 12 Months Income Statement — ${plan.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background:var(--fv-bg); color:var(--fv-text-primary);">

      <PlanNav v-bind="planNav" />

      <!-- ── HEADER ── -->
      <div style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">
          <div class="flex items-center gap-2 text-xs mb-4" style="color:var(--fv-gold);">
            <Link :href="`/companies/${company.id}/plans`">Plans</Link>
            <span style="color:var(--fv-border);">/</span>
            <span style="color:var(--fv-text-primary);">Last 12 Months Income Statement</span>
          </div>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-gold);">Optional</span>
                <span v-if="isSaved" data-testid="saved-badge"
                  class="text-xs px-2 py-0.5 rounded-full font-semibold bg-green-900/60 text-green-300">✓ Saved</span>
              </div>
              <h1 class="text-2xl font-bold" style="color:var(--fv-text-primary);">Last 12 Months Income Statement</h1>
              <p class="text-sm mt-0.5" style="color:var(--fv-text-muted);">
                {{ company.name }} · {{ plan.name }} · {{ plan.study_currency }}
                <span class="ml-2 px-2 py-0.5 rounded text-xs font-medium"
                  style="background:var(--fv-gold-dim); color:var(--fv-gold); border:1px solid var(--fv-gold-border);">
                  {{ priorMonths[0] }} – {{ priorMonths[11] }}
                </span>
              </p>
              <p class="text-xs mt-2" style="color:var(--fv-text-muted);max-width:760px;">
                Fill this in only if you want Financial Results to compare the plan with last year. Leave it empty and
                nothing changes. It is saved once, on the master plan, and is used by every Modified plan.
              </p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <button v-if="isSaved" @click="askRemove = true" data-testid="remove-btn"
                class="text-sm font-medium px-4 py-2 rounded-lg"
                style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);">
                Remove last year data
              </button>
              <button @click="save" :disabled="saving" data-testid="save-btn"
                class="text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--fv-gold); color:#0C2A4A;">
                {{ saving ? 'Saving…' : 'Save' }}
              </button>
            </div>
          </div>

          <div v-if="askRemove" data-testid="remove-confirm"
            class="mt-4 flex items-center gap-3 rounded-lg px-4 py-3 text-sm"
            style="background:var(--fv-bg-card); border:1px solid var(--fv-gold-border);">
            <span>Remove the saved last year figures? The comparison in Financial Results will disappear.</span>
            <button @click="remove" data-testid="remove-yes" class="px-3 py-1 rounded font-semibold"
              style="background:var(--fv-gold); color:#0C2A4A;">Yes, remove</button>
            <button @click="askRemove = false" data-testid="remove-no" class="px-3 py-1 rounded"
              style="border:1px solid var(--fv-border); color:var(--fv-text-muted);">No</button>
          </div>

          <p v-if="message" data-testid="message" class="mt-3 text-sm"
            :style="messageIsError ? 'color:var(--zv-red, #f87171);' : 'color:var(--zv-green, #4ade80);'">{{ message }}</p>
        </div>
      </div>

      <div class="w-full px-4 sm:px-6 lg:px-8 py-6">

        <!-- ── MODE ── -->
        <div class="flex items-center gap-3 mb-4 flex-wrap">
          <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-text-muted);">Enter the figures</span>
          <div style="display:flex;border:1px solid var(--fv-border);border-radius:8px;overflow:hidden;">
            <button v-for="m in modes" :key="m.key" @click="setMode(m.key)" :data-testid="`mode-${m.key}`"
              :style="`padding:7px 16px;font-size:13px;font-weight:600;border:none;cursor:pointer;
                background:${mode===m.key ? 'var(--fv-gold)' : 'var(--fv-bg-card)'};
                color:${mode===m.key ? '#0C2A4A' : 'var(--fv-text-muted)'};`">
              {{ m.label }}
            </button>
          </div>
          <span class="text-xs" style="color:var(--fv-text-muted);">
            {{ mode === 'monthly'
                ? 'One box per month. The comparison lines up each plan month with the same month of last year.'
                : 'One figure for the whole 12 months. The comparison is shown for the full year.' }}
          </span>
        </div>

        <!-- ── TABLE ── -->
        <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:12px;overflow:hidden;">
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="mode==='monthly' ? 'min-width:1500px' : ''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;position:sticky;left:0;
                             background:var(--fv-bg);z-index:10;min-width:300px;text-transform:uppercase;letter-spacing:.05em;">
                    Line
                  </th>
                  <template v-if="mode==='monthly'">
                    <th v-for="(lbl, i) in priorMonths" :key="i"
                      style="text-align:right;font-size:12px;font-weight:700;padding:10px 6px;white-space:nowrap;min-width:104px;color:var(--fv-gold);">
                      {{ lbl }}
                    </th>
                    <th style="text-align:right;font-size:12px;font-weight:700;padding:10px 14px;min-width:110px;color:var(--fv-gold);">Total</th>
                  </template>
                  <th v-else style="text-align:right;font-size:12px;font-weight:700;padding:10px 14px;min-width:160px;color:var(--fv-gold);">
                    Last 12 months
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="row in rows" :key="row.id">
                  <!-- section heading -->
                  <tr v-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="colCount" style="padding:8px 20px;font-size:11px;font-weight:700;color:var(--fv-gold);
                            text-transform:uppercase;letter-spacing:.05em;">{{ row.label }}</td>
                  </tr>

                  <!-- computed row -->
                  <tr v-else-if="row.calc" :data-row="row.id" style="border-bottom:1px solid var(--fv-border);background:var(--fv-bg);">
                    <td style="padding:9px 20px;font-size:13px;font-weight:700;color:var(--fv-gold);position:sticky;left:0;background:var(--fv-bg);">
                      {{ row.label }}
                    </td>
                    <template v-if="mode==='monthly'">
                      <td v-for="(v, i) in calcMonthly(row.id)" :key="i"
                        style="text-align:right;padding:9px 8px;font-family:monospace;font-size:12px;font-weight:700;color:var(--fv-gold);">
                        {{ fmt(v) }}
                      </td>
                      <td style="text-align:right;padding:9px 14px;font-family:monospace;font-size:12px;font-weight:700;color:var(--fv-gold);">
                        {{ fmt(sum(calcMonthly(row.id))) }}
                      </td>
                    </template>
                    <td v-else style="text-align:right;padding:9px 14px;font-family:monospace;font-size:13px;font-weight:700;color:var(--fv-gold);">
                      {{ fmt(calcAnnual(row.id)) }}
                    </td>
                  </tr>

                  <!-- input row -->
                  <tr v-else :data-row="row.key" style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:6px 20px;font-size:13px;color:var(--fv-text-primary);position:sticky;left:0;background:var(--fv-bg-card);">
                      {{ row.label }}
                    </td>
                    <template v-if="mode==='monthly'">
                      <td v-for="(v, i) in monthly[row.key]" :key="i" style="padding:3px 3px 1px;vertical-align:top;">
                        <input type="text" inputmode="decimal" autocomplete="off"
                          :value="fmtCell(v)" :data-cell="`${row.key}-${i}`"
                          @focus="onFocus"
                          @change="commitMonth(row.key, i, $event)"
                          @blur="commitMonth(row.key, i, $event)"
                          placeholder="0"
                          :style="inputStyle(96)" />
                        <button v-if="i < 11" type="button" @click="repeatRight(row.key, i)"
                          :title="`Copy ${priorMonths[i]} to every month after it`"
                          :data-testid="`repeat-${row.key}-${i}`"
                          style="display:block;margin:0 auto;font-size:11px;line-height:1;padding:1px 6px;color:var(--fv-text-muted);
                                 background:none;border:none;cursor:pointer;"
                          onmouseover="this.style.color='var(--fv-gold)'"
                          onmouseout="this.style.color='var(--fv-text-muted)'">···</button>
                      </td>
                      <td style="text-align:right;padding:6px 14px;font-family:monospace;font-size:12px;color:var(--fv-text-primary);vertical-align:top;">
                        {{ fmt(sum(monthly[row.key])) }}
                      </td>
                    </template>
                    <td v-else style="padding:4px 14px;text-align:right;">
                      <input type="text" inputmode="decimal" autocomplete="off"
                        :value="fmtCell(annual[row.key])" :data-cell="`${row.key}-annual`"
                        @focus="onFocus"
                        @change="commitAnnual(row.key, $event)"
                        @blur="commitAnnual(row.key, $event)"
                        placeholder="0"
                        :style="inputStyle(170)" />
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- notes -->
        <div class="mt-4">
          <label class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-text-muted);">Notes (optional)</label>
          <textarea v-model="notes" rows="2" data-testid="notes"
            style="width:100%;margin-top:6px;padding:8px 10px;border-radius:8px;background:var(--fv-bg-input);
                   border:1px solid var(--fv-border);color:var(--fv-text-primary);"
            placeholder="For example: audited figures, or management accounts"></textarea>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

const props = defineProps({
  company:     { type: Object, required: true },
  plan:        { type: Object, required: true },
  priorMonths: { type: Array,  required: true },
  lines:       { type: Array,  required: true },
  saved:       { type: Object, default: null },
  planNav:     { type: Object, default: () => ({}) },
})

const modes = [
  { key: 'monthly', label: 'Month by month' },
  { key: 'annual',  label: 'Whole period' },
]

// ── state ──────────────────────────────────────────────────────────
const mode      = ref(props.saved?.mode ?? 'monthly')
const notes     = ref(props.saved?.notes ?? '')
const saving    = ref(false)
const isSaved   = ref(!!props.saved)
const askRemove = ref(false)
const message   = ref('')
const messageIsError = ref(false)

const zeros = () => Array(12).fill(0)
const monthly = reactive({})
const annual  = reactive({})
for (const l of props.lines) {
  const v = props.saved?.values?.[l.key]
  if (props.saved?.mode === 'annual') {
    annual[l.key]  = Number(v) || 0
    monthly[l.key] = zeros()
  } else {
    monthly[l.key] = Array.isArray(v) ? v.map((x) => Number(x) || 0) : zeros()
    annual[l.key]  = 0
  }
}

// ── rows: sections, input lines and computed lines ────────────────
const revenueLines = props.lines.filter((l) => l.kind === 'revenue')
const costLines    = props.lines.filter((l) => l.kind === 'cost')
const below        = (k) => props.lines.find((l) => l.key === k)

const rows = computed(() => {
  const r = []
  r.push({ id: 'h-rev', section: true, label: 'Revenue' })
  revenueLines.forEach((l) => r.push({ id: l.key, ...l }))
  r.push({ id: 'total_revenue', calc: true, label: 'Total Revenue' })
  r.push({ id: 'h-cost', section: true, label: 'Costs' })
  costLines.slice(0, 3).forEach((l) => r.push({ id: l.key, ...l }))
  r.push({ id: 'gross_profit', calc: true, label: 'Gross Profit' })
  costLines.slice(3).forEach((l) => r.push({ id: l.key, ...l }))
  r.push({ id: 'ebitda', calc: true, label: 'EBITDA' })
  r.push({ id: 'h-below', section: true, label: 'Depreciation, finance and tax' })
  for (const k of ['depreciation', 'rou_amortization']) r.push({ id: k, ...below(k) })
  r.push({ id: 'ebit', calc: true, label: 'EBIT' })
  r.push({ id: 'other_income', ...below('other_income') })
  r.push({ id: 'finance_costs', ...below('finance_costs') })
  r.push({ id: 'ebt', calc: true, label: 'Earnings Before Tax (EBT)' })
  r.push({ id: 'income_tax', ...below('income_tax') })
  r.push({ id: 'net_income', calc: true, label: 'Net Income (After Tax)' })
  return r
})
const colCount = computed(() => (mode.value === 'monthly' ? 14 : 2))

// ── maths: the same formulas the plan's P&L uses ──────────────────
const sum = (a) => (a ?? []).reduce((s, v) => s + (Number(v) || 0), 0)
const at = (key, i) => (mode.value === 'monthly' ? Number(monthly[key]?.[i]) || 0 : Number(annual[key]) || 0)

function calc(id, i) {
  const rev   = () => revenueLines.reduce((s, l) => s + at(l.key, i), 0)
  const cos   = () => at('cos_manpower', i) + at('cos_expenses', i) + at('direct_expenses', i)
  const gross = () => rev() - cos()
  const ebitda = () => gross() - at('sm_manpower', i) - at('sm_expenses', i) - at('admin_manpower', i) - at('admin_expenses', i) - at('bonus', i)
  const ebit  = () => ebitda() - at('depreciation', i) - at('rou_amortization', i)
  const ebt   = () => ebit() + at('other_income', i) - at('finance_costs', i)
  return ({ total_revenue: rev, gross_profit: gross, ebitda, ebit, ebt, net_income: () => ebt() - at('income_tax', i) })[id]()
}
const calcMonthly = (id) => Array.from({ length: 12 }, (_, i) => calc(id, i))
const calcAnnual  = (id) => calc(id, 0)

// ── editing ───────────────────────────────────────────────────────
// what the user types may carry commas or spaces; the figure is kept to zero decimals
const num = (v) => {
  if (v === '' || v === null || v === undefined) return 0
  const n = Number(String(v).replace(/[,\s]/g, ''))
  return Number.isNaN(n) ? 0 : Math.round(n)
}
/** 1234567 -> "1,234,567"; zero shows as an empty box (the grey 0 is the placeholder) */
function fmtCell(v) {
  const n = Number(v) || 0
  return n === 0 ? '' : n.toLocaleString('en-US', { maximumFractionDigits: 0 })
}
/** smaller type and a monospace face so millions fit in the box */
const inputStyle = (w) => `width:${w}px;text-align:right;padding:4px 6px;border-radius:6px;font-weight:700;font-size:12px;
  font-family:monospace;background:var(--fv-bg-input);border:1px solid var(--fv-border);color:var(--zv-cyan, #48C4D8);`
/** while typing, show the plain number (no commas) and select it */
function onFocus(e) {
  const n = num(e.target.value)
  e.target.value = n === 0 ? '' : String(n)
  e.target.select?.()
}
/** on leaving the box: keep the figure and show it formatted with zero decimals */
function commitMonth(key, i, e) {
  const n = num(e.target.value)
  monthly[key][i] = n
  e.target.value = fmtCell(n)
}
function commitAnnual(key, e) {
  const n = num(e.target.value)
  annual[key] = n
  e.target.value = fmtCell(n)
}
/** the three dots under a box: copy this month's figure to every month after it */
function repeatRight(key, from) {
  const v = monthly[key][from]
  for (let i = from + 1; i < 12; i++) monthly[key][i] = v
}

/** Switching keeps the figures: months add up into one figure; one figure is spread evenly over the months. */
function setMode(next) {
  if (next === mode.value) return
  for (const l of props.lines) {
    if (next === 'annual') {
      annual[l.key] = Math.round(sum(monthly[l.key]) * 100) / 100
    } else {
      const each = Math.round((annual[l.key] / 12) * 100) / 100
      monthly[l.key] = Array(12).fill(each)
    }
  }
  mode.value = next
}

function fmt(v) {
  const n = Number(v)
  if (!v && v !== 0) return '—'
  if (Number.isNaN(n)) return '—'
  if (n === 0) return '0'
  const s = Math.abs(n).toLocaleString('en-US', { maximumFractionDigits: 0 })
  return n < 0 ? `(${s})` : s
}

// ── save / remove ─────────────────────────────────────────────────
const url = `/companies/${props.company.id}/plans/${props.plan.id}/prior-income-statement`

async function save() {
  if (saving.value) return
  saving.value = true
  message.value = ''
  const values = {}
  for (const l of props.lines) {
    values[l.key] = mode.value === 'monthly' ? monthly[l.key].map(num) : num(annual[l.key])
  }
  try {
    await axios.post(url, { mode: mode.value, values, notes: notes.value || null })
    isSaved.value = true
    messageIsError.value = false
    message.value = 'Saved. Financial Results now compares the plan with these figures.'
  } catch (e) {
    messageIsError.value = true
    message.value = e?.response?.data?.message || 'Could not save. Please check the figures and try again.'
  } finally {
    saving.value = false
  }
}

async function remove() {
  askRemove.value = false
  try {
    await axios.delete(url)
    isSaved.value = false
    for (const l of props.lines) { monthly[l.key] = zeros(); annual[l.key] = 0 }
    notes.value = ''
    messageIsError.value = false
    message.value = 'Last year figures removed.'
  } catch (e) {
    messageIsError.value = true
    message.value = e?.response?.data?.message || 'Could not remove the figures.'
  }
}
</script>
