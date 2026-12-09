<template>
  <Head title="Dashboard — ZAVERO Service Pro" />
  <AuthenticatedLayout>
    <div class="fv-bg zd-page min-h-screen">

      <!-- ══ PAGE HEADER ══════════════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">

            <div>
              <p class="text-xs font-bold uppercase tracking-widest fv-breadcrumb mb-0.5">
                ZAVERO Service Pro · Command Center
              </p>
              <h1 class="text-xl font-bold fv-text-primary">
                {{ currentCompany ? currentCompany.name : 'Dashboard' }}
              </h1>
              <p class="text-xs fv-text-muted mt-0.5">{{ todayFormatted }} · {{ user.name }}</p>
            </div>

            <!-- ── Date Picker ── -->
            <div v-if="currentCompany" class="flex items-center gap-2 flex-wrap">
              <div class="fv-picker-wrap">
                <select v-model="pickerMonth" class="fv-picker-select" @change="applyPicker">
                  <option v-for="m in months" :key="m.value" :value="m.value">{{ m.label }}</option>
                </select>
              </div>
              <div class="fv-picker-wrap">
                <select v-model="pickerYear" class="fv-picker-select" @change="applyPicker">
                  <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
                </select>
              </div>
              <div class="fv-period-pill">
                <span class="fv-period-dot"></span>
                {{ perf.as_of_label ?? currentMonth }}
              </div>
            </div>

          </div>
        </div>
      </div>

      <!-- ══ NO COMPANY ════════════════════════════════════════════════════════ -->
      <div v-if="!currentCompany" class="flex flex-col items-center justify-center min-h-[60vh] text-center px-4">
        <div class="fv-empty-icon mb-4">🏢</div>
        <h2 class="text-lg font-bold fv-text-primary mb-2">No Company Assigned</h2>
        <p class="fv-text-muted text-sm">You haven't been assigned to a company yet. Contact your administrator.</p>
      </div>

      <!-- ══ MAIN DASHBOARD ═════════════════════════════════════════════════════ -->
      <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

        <!-- NAV TABS -->
        <div class="fv-tabs mb-6">
          <button v-for="tab in tabs" :key="tab.key"
            class="fv-tab" :class="{ 'fv-tab-active': activeTab === tab.key }"
            @click="activeTab = tab.key">
            <span class="fv-tab-icon">{{ tab.icon }}</span>
            <span>{{ tab.label }}</span>
          </button>
        </div>

        <!-- ───────────────────────────────────────────────────────────────────
             TAB 1 — PERFORMANCE
        ──────────────────────────────────────────────────────────────────── -->
        <div v-if="activeTab === 'performance'" class="fv-tab-content">

          <div class="fv-section-header mb-5">
            <div>
              <h2 class="fv-section-title">Performance Overview</h2>
              <p class="fv-section-sub">
                Current month · Last 3 months · Year-to-date
                <span v-if="perf.as_of_label"> · as of <strong class="fv-text-primary">{{ perf.as_of_label }}</strong></span>
              </p>
            </div>
            <div class="fv-section-actions">
              <Link :href="route('company.contracts.index', currentCompany.id)" class="fv-action-link">Contracts →</Link>
              <Link :href="route('company.sales.index', currentCompany.id)" class="fv-action-link">Sales →</Link>
              <Link :href="route('company.expenses.index', currentCompany.id)" class="fv-action-link">Expenses →</Link>
              <Link :href="route('company.profitability.index', currentCompany.id)" class="fv-action-link">Profitability →</Link>
            </div>
          </div>

          <!-- 2×2 Performance Grid -->
          <div class="fv-perf-grid">

            <!-- CONTRACT ANALYSIS -->
            <div class="fv-perf-card fv-perf-teal">
              <div class="fv-perf-card-top">
                <div>
                  <p class="fv-perf-label">Contract Analysis</p>
                  <div v-if="perf.contracts?.has_data" class="fv-perf-value">
                    {{ fmt(perf.contracts.active_value) }}
                    <span class="fv-mom-badge fv-mom-neutral">
                      {{ perf.contracts.active_count }} active
                    </span>
                  </div>
                  <p v-else class="fv-no-data">No contract data uploaded yet</p>
                </div>
                <div class="fv-perf-icon fv-perf-icon-teal">📋</div>
              </div>
              <div v-if="perf.contracts?.has_data" class="fv-trio">
                <div class="fv-trio-item">
                  <span class="fv-trio-label">New This Month</span>
                  <span class="fv-trio-val fv-val-teal">{{ fmt(perf.contracts.current) }}</span>
                </div>
                <div class="fv-trio-item">
                  <span class="fv-trio-label">Last 3 Months</span>
                  <span class="fv-trio-val fv-val-teal">{{ fmt(perf.contracts.l3) }}</span>
                </div>
                <div class="fv-trio-item">
                  <span class="fv-trio-label">YTD New</span>
                  <span class="fv-trio-val fv-val-teal">{{ fmt(perf.contracts.ytd) }}</span>
                </div>
              </div>
              <div v-if="perf.contracts?.has_data && Object.keys(perf.contracts.monthly ?? {}).length" class="fv-mini-chart">
                <div v-for="(val, lbl) in perf.contracts.monthly" :key="lbl" class="fv-bar-wrap">
                  <div class="fv-bar fv-bar-teal" :style="{ height: barH(val, perf.contracts.monthly) + '%' }">
                    <span class="fv-bar-tip">{{ lbl }}: {{ fmt(val) }}</span>
                  </div>
                  <span class="fv-bar-label">{{ lbl.split(' ')[0] }}</span>
                </div>
              </div>
            </div>

            <!-- SALES REVENUE -->
            <div class="fv-perf-card fv-perf-cyan">
              <div class="fv-perf-card-top">
                <div>
                  <p class="fv-perf-label">Sales Revenue</p>
                  <div v-if="perf.sales?.has_data" class="fv-perf-value">
                    {{ fmt(perf.sales.current) }}
                    <span class="fv-mom-badge" :class="momClass(perf.sales.mom_pct)">
                      {{ momLabel(perf.sales.mom_pct) }}
                    </span>
                  </div>
                  <p v-else class="fv-no-data">No sales data uploaded yet</p>
                </div>
                <div class="fv-perf-icon fv-perf-icon-cyan">💰</div>
              </div>
              <div v-if="perf.sales?.has_data" class="fv-trio">
                <div class="fv-trio-item">
                  <span class="fv-trio-label">This Month</span>
                  <span class="fv-trio-val fv-val-cyan">{{ fmt(perf.sales.current) }}</span>
                </div>
                <div class="fv-trio-item">
                  <span class="fv-trio-label">Last 3 Months</span>
                  <span class="fv-trio-val fv-val-cyan">{{ fmt(perf.sales.l3) }}</span>
                </div>
                <div class="fv-trio-item">
                  <span class="fv-trio-label">Year-to-Date</span>
                  <span class="fv-trio-val fv-val-cyan">{{ fmt(perf.sales.ytd) }}</span>
                </div>
              </div>
              <div v-if="perf.sales?.has_data && Object.keys(perf.sales.monthly ?? {}).length" class="fv-mini-chart">
                <div v-for="(val, lbl) in perf.sales.monthly" :key="lbl" class="fv-bar-wrap">
                  <div class="fv-bar fv-bar-cyan" :style="{ height: barH(val, perf.sales.monthly) + '%' }">
                    <span class="fv-bar-tip">{{ lbl }}: {{ fmt(val) }}</span>
                  </div>
                  <span class="fv-bar-label">{{ lbl.split(' ')[0] }}</span>
                </div>
              </div>
            </div>

            <!-- EXPENSES -->
            <div class="fv-perf-card fv-perf-gold">
              <div class="fv-perf-card-top">
                <div>
                  <p class="fv-perf-label">Expenses Analysis</p>
                  <div v-if="perf.expenses?.has_data" class="fv-perf-value">
                    {{ fmt(perf.expenses.current) }}
                    <span class="fv-mom-badge" :class="momClass(perf.expenses.mom_pct, true)">
                      {{ momLabel(perf.expenses.mom_pct) }}
                    </span>
                  </div>
                  <p v-else class="fv-no-data">No expenses data uploaded yet</p>
                </div>
                <div class="fv-perf-icon fv-perf-icon-gold">💸</div>
              </div>
              <div v-if="perf.expenses?.has_data" class="fv-trio">
                <div class="fv-trio-item">
                  <span class="fv-trio-label">This Month</span>
                  <span class="fv-trio-val fv-val-gold">{{ fmt(perf.expenses.current) }}</span>
                </div>
                <div class="fv-trio-item">
                  <span class="fv-trio-label">Last 3 Months</span>
                  <span class="fv-trio-val fv-val-gold">{{ fmt(perf.expenses.l3) }}</span>
                </div>
                <div class="fv-trio-item">
                  <span class="fv-trio-label">Year-to-Date</span>
                  <span class="fv-trio-val fv-val-gold">{{ fmt(perf.expenses.ytd) }}</span>
                </div>
              </div>
              <div v-if="perf.expenses?.has_data && Object.keys(perf.expenses.monthly ?? {}).length" class="fv-mini-chart">
                <div v-for="(val, lbl) in perf.expenses.monthly" :key="lbl" class="fv-bar-wrap">
                  <div class="fv-bar fv-bar-gold" :style="{ height: barH(val, perf.expenses.monthly) + '%' }">
                    <span class="fv-bar-tip">{{ lbl }}: {{ fmt(val) }}</span>
                  </div>
                  <span class="fv-bar-label">{{ lbl.split(' ')[0] }}</span>
                </div>
              </div>
            </div>

            <!-- PROFITABILITY -->
            <div class="fv-perf-card fv-perf-navy">
              <div class="fv-perf-card-top">
                <div>
                  <p class="fv-perf-label">Profitability</p>
                  <div v-if="perf.profitability?.has_data" class="fv-perf-value"
                    :class="perf.profitability.current >= 0 ? 'fv-val-green' : 'fv-val-red'">
                    {{ fmt(perf.profitability.current) }}
                    <span class="fv-mom-badge" :class="momClass(perf.profitability.mom_pct)">
                      {{ momLabel(perf.profitability.mom_pct) }}
                    </span>
                  </div>
                  <p v-else class="fv-no-data">Upload sales &amp; expenses to compute</p>
                </div>
                <div class="fv-perf-icon fv-perf-icon-navy">📊</div>
              </div>
              <div v-if="perf.profitability?.has_data" class="fv-trio">
                <div class="fv-trio-item">
                  <span class="fv-trio-label">Net Result</span>
                  <span class="fv-trio-val" :class="perf.profitability.current >= 0 ? 'fv-val-green' : 'fv-val-red'">
                    {{ fmt(perf.profitability.current) }}
                  </span>
                </div>
                <div class="fv-trio-item">
                  <span class="fv-trio-label">Last 3 Months</span>
                  <span class="fv-trio-val fv-val-teal">{{ fmt(perf.profitability.l3) }}</span>
                </div>
                <div class="fv-trio-item">
                  <span class="fv-trio-label">Year-to-Date</span>
                  <span class="fv-trio-val fv-val-teal">{{ fmt(perf.profitability.ytd) }}</span>
                </div>
              </div>
              <div v-if="perf.profitability?.has_data && Object.keys(perf.profitability.monthly ?? {}).length" class="fv-mini-chart">
                <div v-for="(val, lbl) in perf.profitability.monthly" :key="lbl" class="fv-bar-wrap">
                  <div class="fv-bar" :class="val >= 0 ? 'fv-bar-green' : 'fv-bar-red'"
                    :style="{ height: Math.max(10, barH(Math.abs(val), perf.profitability.monthly, true)) + '%' }">
                    <span class="fv-bar-tip">{{ lbl }}: {{ fmt(val) }}</span>
                  </div>
                  <span class="fv-bar-label">{{ lbl.split(' ')[0] }}</span>
                </div>
              </div>
            </div>

          </div><!-- /perf-grid -->
        </div>

        <!-- ───────────────────────────────────────────────────────────────────
             TAB 2 — ANNUAL PLANS & VARIANCE
        ──────────────────────────────────────────────────────────────────── -->
        <div v-if="activeTab === 'variance'" class="fv-tab-content">

          <div class="fv-section-header mb-5">
            <div>
              <h2 class="fv-section-title">Annual Plans &amp; Variance</h2>
              <p class="fv-section-sub">YTD Actuals vs Full-Year Budget · Active plan</p>
            </div>
            <Link :href="route('company.plans.index', currentCompany.id)" class="fv-action-link">
              All Plans →
            </Link>
          </div>

          <!-- No active plan -->
          <div v-if="!annualPlan" class="fv-empty-panel">
            <div class="fv-empty-panel-icon">📋</div>
            <h3 class="fv-empty-panel-title">No Active Plan</h3>
            <p class="fv-empty-panel-sub">Go to Financial Annual Plans and activate a plan to show budget vs actuals here.</p>
            <Link :href="route('company.plans.index', currentCompany.id)" class="fv-btn-primary mt-4">
              Open Financial Plans →
            </Link>
          </div>

          <!-- Variance Table -->
          <div v-else>
            <div class="fv-study-badge mb-4">
              <span class="fv-study-dot"></span>
              <span class="fv-text-primary font-semibold">{{ annualPlan.plan_name }}</span>
              <span class="fv-tag ml-2">{{ annualPlan.plan_year }}</span>
              <span v-if="annualPlan.modified_stage" class="fv-tag fv-tag-gold ml-1">
                Modified {{ annualPlan.modified_stage.toUpperCase() }}
              </span>
              <span class="fv-text-muted text-xs ml-2">
                · {{ annualPlan.months_elapsed }} month{{ annualPlan.months_elapsed !== 1 ? 's' : '' }} elapsed
              </span>
            </div>

            <!-- Two-section layout -->
            <div class="fv-two-section-grid">

              <!-- ── SECTION 1: Year To Date ─────────────────────────── -->
              <div class="fv-plan-section">
                <div class="fv-plan-section-head">
                  <span class="fv-plan-section-icon">📅</span>
                  <div>
                    <div class="fv-plan-section-title">Year To Date</div>
                    <div class="fv-plan-section-sub">
                      {{ annualPlan.months_elapsed }} month{{ annualPlan.months_elapsed !== 1 ? 's' : '' }} elapsed
                      <span v-if="annualPlan.max_actual_month > 0" class="fv-plan-section-sub-note">
                        · actuals through month {{ annualPlan.max_actual_month }}
                      </span>
                      <span v-else class="fv-plan-section-sub-note fv-text-warn">· no actuals entered yet</span>
                    </div>
                  </div>
                </div>

                <div class="fv-var-table-wrap">
                  <div class="fv-var-colheads fv-ytd-colheads">
                    <span>Metric</span>
                    <span class="text-right">YTD Budget</span>
                    <span class="text-right">YTD Actual</span>
                    <span class="text-right">Variance</span>
                    <span class="text-right">Var %</span>
                    <span>Status</span>
                  </div>
                  <div>
                    <div v-for="row in annualPlan.rows" :key="row.key"
                      class="fv-var-row fv-ytd-row"
                      :class="['ebitda','net_profit'].includes(row.key) ? 'fv-var-row-bold' : ''">
                      <div class="fv-var-row-label">
                        <span class="fv-var-dot" :class="`fv-dot-${row.color}`"></span>
                        <span>{{ row.label }}</span>
                      </div>
                      <div class="text-right fv-num-cell fv-num-budget">{{ fmt(row.ytd_budget) }}</div>
                      <div class="text-right fv-num-cell"
                        :class="row.ytd_actual !== 0 ? 'fv-num-actual' : 'fv-text-muted'">
                        {{ row.ytd_actual !== 0 ? fmt(row.ytd_actual) : '—' }}
                      </div>
                      <div class="text-right fv-num-cell"
                        :class="row.ytd_actual === 0 ? 'fv-text-muted' : (row.ytd_var >= 0 ? 'fv-val-green' : 'fv-val-red')">
                        {{ row.ytd_actual === 0 ? '—' : (row.ytd_var >= 0 ? '+' : '') + fmt(row.ytd_var) }}
                      </div>
                      <div class="text-right">
                        <span v-if="row.ytd_actual !== 0 && row.ytd_var_pct != null"
                          class="fv-pct-pill"
                          :class="row.ytd_var_pct >= 0 ? 'fv-pill-pos' : 'fv-pill-neg'">
                          {{ row.ytd_var_pct >= 0 ? '+' : '' }}{{ row.ytd_var_pct }}%
                        </span>
                        <span v-else class="fv-text-muted">—</span>
                      </div>
                      <div>
                        <span v-if="row.ytd_actual === 0" class="fv-status-chip fv-chip-nodata">No Data</span>
                        <span v-else-if="row.ytd_var >= 0" class="fv-status-chip fv-chip-ontrack">✓ On Track</span>
                        <span v-else class="fv-status-chip fv-chip-behind">✗ Behind</span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- ── SECTION 2: Full Year Budget ────────────────────── -->
              <div class="fv-plan-section">
                <div class="fv-plan-section-head">
                  <span class="fv-plan-section-icon">📆</span>
                  <div>
                    <div class="fv-plan-section-title">Full Year Budget</div>
                    <div class="fv-plan-section-sub">Total annual forecast · {{ annualPlan.plan_year }}</div>
                  </div>
                </div>

                <div class="fv-var-table-wrap">
                  <div class="fv-var-colheads fv-annual-colheads">
                    <span>Metric</span>
                    <span class="text-right">Annual Budget</span>
                  </div>
                  <div>
                    <div v-for="row in annualPlan.rows" :key="row.key"
                      class="fv-var-row fv-annual-row"
                      :class="['ebitda','net_profit'].includes(row.key) ? 'fv-var-row-bold' : ''">
                      <div class="fv-var-row-label">
                        <span class="fv-var-dot" :class="`fv-dot-${row.color}`"></span>
                        <span>{{ row.label }}</span>
                      </div>
                      <div class="text-right fv-num-cell fv-num-budget">{{ fmt(row.annual_budget) }}</div>
                    </div>
                  </div>
                </div>
              </div>

            </div><!-- /two-section-grid -->

            <div class="flex gap-3 mt-4 flex-wrap">
              <Link
                :href="route('company.plans.actuals', { company: currentCompany.id, plan: annualPlan.plan_id })"
                class="fv-btn-secondary text-sm px-4 py-2 rounded-lg">✏️ Enter Actuals</Link>
              <Link
                :href="route('company.plans.variance', { company: currentCompany.id, plan: annualPlan.plan_id })"
                class="fv-btn-secondary text-sm px-4 py-2 rounded-lg">📊 Full Variance Report</Link>
              <Link
                :href="route('company.plans.results', { company: currentCompany.id, plan: annualPlan.plan_id })"
                class="fv-btn-secondary text-sm px-4 py-2 rounded-lg">📈 Financial Results</Link>
            </div>
          </div>
        </div>

      </div><!-- /main dashboard -->
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  companies:      { type: Array,  default: () => [] },
  currentCompany: { type: Object, default: null },
  performance:    { type: Object, default: null },
  annualPlan:     { type: Object, default: null },
  selectedYear:   { type: Number, default: () => new Date().getFullYear() },
  selectedMonth:  { type: Number, default: () => new Date().getMonth() + 1 },
  availableYears: { type: Array,  default: () => [] },
})

const page      = usePage()
const user      = computed(() => page.props.auth.user)
const activeTab = ref('performance')

// ── Date picker state ─────────────────────────────────────────────────────────
const pickerYear  = ref(props.selectedYear)
const pickerMonth = ref(props.selectedMonth)

const months = [
  { value: 1,  label: 'January'   },
  { value: 2,  label: 'February'  },
  { value: 3,  label: 'March'     },
  { value: 4,  label: 'April'     },
  { value: 5,  label: 'May'       },
  { value: 6,  label: 'June'      },
  { value: 7,  label: 'July'      },
  { value: 8,  label: 'August'    },
  { value: 9,  label: 'September' },
  { value: 10, label: 'October'   },
  { value: 11, label: 'November'  },
  { value: 12, label: 'December'  },
]

function applyPicker() {
  router.get(route('dashboard'), {
    ...(props.currentCompany?.id ? { company_id: props.currentCompany.id } : {}),
    year:  pickerYear.value,
    month: pickerMonth.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

// ── Display ───────────────────────────────────────────────────────────────────
const now            = new Date()
const todayFormatted = now.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })
const currentMonth   = now.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })

const tabs = [
  { key: 'performance', icon: '📈', label: 'Performance'             },
  { key: 'variance',    icon: '📋', label: 'Annual Plans & Variance' },
]

const perf = computed(() => props.performance ?? {})

// ── Currency formatter ────────────────────────────────────────────────────────
const currency = computed(() => props.currentCompany?.currency ?? 'EGP')

function fmt(val) {
  if (val == null || val === 0) return '—'
  const abs = Math.abs(val)
  let formatted
  if (abs >= 1_000_000_000)  formatted = (val / 1_000_000_000).toFixed(2) + 'B'
  else if (abs >= 1_000_000) formatted = (val / 1_000_000).toFixed(2) + 'M'
  else if (abs >= 1_000)     formatted = (val / 1_000).toFixed(1) + 'K'
  else                       formatted = val.toFixed(0)
  return currency.value + ' ' + formatted
}

// ── MoM helpers ───────────────────────────────────────────────────────────────
function momClass(pct, inverse = false) {
  if (pct == null) return 'fv-mom-neutral'
  if (inverse) return pct > 0 ? 'fv-mom-neg' : pct < 0 ? 'fv-mom-pos' : 'fv-mom-neutral'
  return pct > 0 ? 'fv-mom-pos' : pct < 0 ? 'fv-mom-neg' : 'fv-mom-neutral'
}
function momLabel(pct) {
  if (pct == null) return '—'
  return (pct >= 0 ? '+' : '') + pct + '%'
}

// ── Mini bar chart ────────────────────────────────────────────────────────────
function barH(val, monthly, abs = false) {
  const vals = Object.values(monthly).map(v => abs ? Math.abs(v) : v)
  const max  = Math.max(...vals, 1)
  return Math.max(8, Math.round((abs ? Math.abs(val) : val) / max * 90))
}
</script>

<style scoped>
/* ═══════════════════════════════════════════════════════════════════
   ZAVERO SERVICE PRO — Dashboard
   All colors via --fv- variables from app.css
═══════════════════════════════════════════════════════════════════ */

.fv-breadcrumb { color: var(--fv-gold, #BA7517); }

/* ── Date Picker ──────────────────────────────────────────────── */
.fv-picker-wrap {
  position: relative;
}
.fv-picker-select {
  appearance: none;
  background-color: var(--fv-bg-card, #112240);
  border: 1px solid var(--fv-border, #1B3558);
  border-radius: 0.5rem;
  color: var(--fv-text-primary, #F1F5F9);
  font-size: 0.8125rem; font-weight: 600;
  padding: 6px 28px 6px 12px;
  cursor: pointer;
  transition: border-color 0.15s;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath d='M1 1l4 4 4-4' stroke='%236B96B8' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 10px center;
}
.fv-picker-select:hover,
.fv-picker-select:focus { border-color: var(--fv-border-focus, #1490A8); outline: none; }
.fv-picker-select option { background: #112240; color: #F1F5F9; }

/* Period pill */
.fv-period-pill {
  display: flex; align-items: center; gap: 6px;
  background-color: var(--fv-bg-card, #112240);
  border: 1px solid var(--fv-border, #1B3558);
  border-radius: 9999px; padding: 5px 14px;
  font-size: 0.8125rem; color: var(--fv-text-primary, #F1F5F9); font-weight: 500;
}
.fv-period-dot {
  width: 7px; height: 7px; border-radius: 50%;
  background: #48C4D8; box-shadow: 0 0 6px #48C4D8;
  animation: fv-pulse 2s infinite;
}
@keyframes fv-pulse { 0%,100% { opacity:1; } 50% { opacity:0.4; } }

/* Tabs */
.fv-tabs {
  display: flex; gap: 2px;
  border-bottom: 1px solid var(--fv-border, #1B3558);
  overflow-x: auto;
}
.fv-tab {
  display: flex; align-items: center; gap: 6px;
  padding: 10px 18px; font-size: 0.875rem; font-weight: 600;
  color: var(--fv-text-muted, #6B96B8);
  background: transparent; border: none;
  border-bottom: 2px solid transparent;
  cursor: pointer; transition: all 0.15s;
  white-space: nowrap; margin-bottom: -1px;
}
.fv-tab:hover { color: var(--fv-text-primary, #F1F5F9); }
.fv-tab-active { color: #48C4D8 !important; border-bottom-color: #48C4D8 !important; }
.fv-tab-icon { font-size: 0.875rem; }
.fv-tab-content { animation: fv-fadein 0.2s ease; }
@keyframes fv-fadein { from { opacity:0; transform:translateY(4px); } to { opacity:1; transform:none; } }

/* Section header */
.fv-section-header  { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.fv-section-title   { font-size: 1.125rem; font-weight: 700; color: var(--fv-text-primary, #F1F5F9); margin: 0 0 4px; }
.fv-section-sub     { font-size: 0.75rem; color: var(--fv-text-muted, #6B96B8); margin: 0; }
.fv-section-actions { display: flex; gap: 8px; flex-wrap: wrap; }

.fv-action-link {
  font-size: 0.75rem; font-weight: 600;
  color: var(--fv-blue, #1490A8); text-decoration: none;
  padding: 5px 12px; border: 1px solid var(--fv-blue-border, rgba(20,144,168,0.2));
  border-radius: 0.5rem; transition: all 0.15s;
  background-color: var(--fv-blue-dim, rgba(20,144,168,0.08));
}
.fv-action-link:hover { border-color: var(--fv-border-focus, #1490A8); color: #48C4D8; }

/* ── Performance Grid ─────────────────────────────────────────── */
.fv-perf-grid {
  display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px;
}
@media (max-width: 900px) { .fv-perf-grid { grid-template-columns: 1fr; } }

.fv-perf-card {
  background-color: var(--fv-bg-card, #112240);
  border: 1px solid var(--fv-border, #1B3558);
  border-radius: 1rem; padding: 1.25rem;
  position: relative; overflow: hidden; transition: border-color 0.2s;
}
.fv-perf-card:hover { border-color: var(--fv-blue-border); }
.fv-perf-card::before {
  content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
}
.fv-perf-teal::before  { background: linear-gradient(90deg, #1490A8, transparent); }
.fv-perf-cyan::before  { background: linear-gradient(90deg, #48C4D8, transparent); }
.fv-perf-gold::before  { background: linear-gradient(90deg, #BA7517, transparent); }
.fv-perf-navy::before  { background: linear-gradient(90deg, #0C447C, transparent); }

.fv-perf-card-top { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 1rem; }
.fv-perf-label    { font-size: 0.7rem; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: var(--fv-text-muted, #6B96B8); margin: 0 0 8px; }
.fv-perf-value    { font-size: 1.375rem; font-weight: 800; color: var(--fv-text-primary, #F1F5F9); display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.fv-perf-icon     { width: 2.5rem; height: 2.5rem; border-radius: 0.75rem; display: flex; align-items: center; justify-content: center; font-size: 1.125rem; flex-shrink: 0; border: 1px solid; }
.fv-perf-icon-teal { background-color: var(--fv-blue-dim);  border-color: var(--fv-blue-border); }
.fv-perf-icon-cyan { background: rgba(72,196,216,0.1);       border-color: rgba(72,196,216,0.25); }
.fv-perf-icon-gold { background-color: var(--fv-gold-dim);   border-color: var(--fv-gold-border); }
.fv-perf-icon-navy { background: rgba(12,68,124,0.3);        border-color: var(--fv-blue-border); }

.fv-no-data { font-size: 0.8125rem; color: var(--fv-border, #1B3558); font-style: italic; }

.fv-mom-badge   { font-size: 0.7rem; font-weight: 700; padding: 2px 8px; border-radius: 9999px; }
.fv-mom-pos     { background: rgba(34,197,94,0.15);  color: #4ade80; }
.fv-mom-neg     { background: rgba(239,68,68,0.15);  color: #f87171; }
.fv-mom-neutral { background: var(--fv-border);      color: var(--fv-text-muted); }

.fv-trio       { display: grid; grid-template-columns: repeat(3,1fr); gap: 12px; margin-bottom: 1rem; }
.fv-trio-item  { display: flex; flex-direction: column; gap: 3px; }
.fv-trio-label { font-size: 0.65rem; color: var(--fv-text-muted, #6B96B8); text-transform: uppercase; letter-spacing: 0.07em; }
.fv-trio-val   { font-size: 1rem; font-weight: 700; }

.fv-val-teal  { color: #1490A8; }
.fv-val-cyan  { color: #48C4D8; }
.fv-val-gold  { color: #FAC775; }
.fv-val-green { color: #4ade80; }
.fv-val-red   { color: #f87171; }

.fv-mini-chart { display: flex; align-items: flex-end; gap: 4px; height: 50px; padding-top: 8px; border-top: 1px solid var(--fv-border, #1B3558); }
.fv-bar-wrap   { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 3px; height: 100%; justify-content: flex-end; position: relative; }
.fv-bar        { width: 100%; border-radius: 3px 3px 0 0; min-height: 4px; cursor: default; position: relative; }
.fv-bar:hover .fv-bar-tip { display: block; }
.fv-bar-tip {
  display: none; position: absolute; bottom: calc(100% + 4px); left: 50%; transform: translateX(-50%);
  background: var(--fv-bg-modal, #0E1E34); border: 1px solid var(--fv-border, #1B3558);
  color: var(--fv-text-primary); font-size: 0.7rem; padding: 3px 7px; border-radius: 4px;
  white-space: nowrap; z-index: 10; pointer-events: none;
}
.fv-bar-label { font-size: 0.6rem; color: var(--fv-text-muted); }
.fv-bar-teal  { background: rgba(20,144,168,0.55); }
.fv-bar-cyan  { background: rgba(72,196,216,0.55); }
.fv-bar-gold  { background: rgba(186,117,23,0.55); }
.fv-bar-green { background: rgba(34,197,94,0.55);  }
.fv-bar-red   { background: rgba(239,68,68,0.55);  }

/* ── Two-section Annual Plan layout ──────────────────────────── */
.fv-two-section-grid {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 16px;
  align-items: start;
}
@media (max-width: 960px) {
  .fv-two-section-grid { grid-template-columns: 1fr; }
}

.fv-plan-section { display: flex; flex-direction: column; gap: 10px; }

.fv-plan-section-head {
  display: flex; align-items: flex-start; gap: 10px;
  padding: 12px 16px;
  background-color: var(--fv-bg-card, #112240);
  border: 1px solid var(--fv-border, #1B3558);
  border-radius: 0.75rem;
}
.fv-plan-section-icon { font-size: 1.25rem; flex-shrink: 0; margin-top: 1px; }
.fv-plan-section-title {
  font-size: 0.875rem; font-weight: 700; color: var(--fv-text-primary, #F1F5F9); margin-bottom: 2px;
}
.fv-plan-section-sub {
  font-size: 0.7rem; color: var(--fv-text-muted, #6B96B8);
}
.fv-plan-section-sub-note { color: var(--fv-text-muted); }
.fv-text-warn { color: #f87171; }

/* YTD table — 6 columns */
.fv-ytd-colheads {
  grid-template-columns: 1fr 110px 110px 110px 80px 90px !important;
}
.fv-ytd-row {
  grid-template-columns: 1fr 110px 110px 110px 80px 90px !important;
}

/* Annual Budget table — 2 columns, narrow */
.fv-annual-colheads {
  grid-template-columns: 1fr 130px !important;
}
.fv-annual-row {
  grid-template-columns: 1fr 130px !important;
  min-width: 280px;
}


.fv-study-badge { display: flex; align-items: center; gap: 8px; font-size: 0.8125rem; color: var(--fv-text-muted); }
.fv-study-dot   { width: 8px; height: 8px; border-radius: 50%; background: #48C4D8; box-shadow: 0 0 6px #48C4D8; }
.fv-tag {
  font-size: 0.65rem; font-weight: 700; letter-spacing: 0.07em; text-transform: uppercase;
  background-color: var(--fv-blue-dim, rgba(20,144,168,0.08));
  border: 1px solid var(--fv-blue-border, rgba(20,144,168,0.2));
  color: #48C4D8; border-radius: 4px; padding: 2px 7px;
}
.fv-tag-gold {
  background-color: var(--fv-gold-dim, rgba(186,117,23,0.08));
  border-color: var(--fv-gold-border, rgba(186,117,23,0.25));
  color: #FAC775;
}
.fv-var-table-wrap  { border: 1px solid var(--fv-border, #1B3558); border-radius: 0.875rem; overflow: hidden; }
.fv-var-colheads {
  display: grid; grid-template-columns: 1fr 130px 130px 130px 100px 110px;
  padding: 10px 18px; background-color: var(--fv-bg, #0C1829);
  border-bottom: 1px solid var(--fv-border, #1B3558);
  font-size: 0.65rem; font-weight: 700; letter-spacing: 0.09em;
  text-transform: uppercase; color: var(--fv-text-muted); gap: 8px;
}
.fv-var-row {
  display: grid; grid-template-columns: 1fr 130px 130px 130px 100px 110px;
  padding: 12px 18px; border-bottom: 1px solid var(--fv-bg, #0C1829);
  align-items: center; gap: 8px; transition: background 0.12s;
  background-color: var(--fv-bg-card, #112240);
}
.fv-var-row:last-child { border-bottom: none; }
.fv-var-row:hover { background-color: var(--fv-bg-hover, #163050); }
.fv-var-row-bold { border-left: 2px solid var(--fv-blue-border); padding-left: 16px; }
.fv-var-row-label { display: flex; align-items: center; gap: 10px; font-size: 0.875rem; font-weight: 500; color: var(--fv-text-primary); }
.fv-var-row-bold .fv-var-row-label { font-weight: 700; }

.fv-var-dot   { display: inline-block; width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
.fv-dot-teal  { background: #1490A8; }
.fv-dot-cyan  { background: #48C4D8; }
.fv-dot-navy  { background: #0C447C; }
.fv-dot-gold  { background: #BA7517; }
.fv-dot-muted { background: var(--fv-border); }

.fv-num-cell   { font-size: 0.875rem; color: var(--fv-text-primary); }
.fv-num-budget { color: #48C4D8; }
.fv-num-actual { color: var(--fv-text-primary); }

.fv-pct-pill { display: inline-block; font-size: 0.7rem; font-weight: 700; padding: 2px 8px; border-radius: 9999px; }
.fv-pill-pos { background: rgba(34,197,94,0.12); color: #4ade80; border: 1px solid rgba(34,197,94,0.25); }
.fv-pill-neg { background: rgba(239,68,68,0.12); color: #f87171; border: 1px solid rgba(239,68,68,0.25); }

.fv-status-chip  { display: inline-block; border-radius: 9999px; padding: 3px 10px; font-size: 0.65rem; font-weight: 700; }
.fv-chip-ontrack { background: rgba(34,197,94,0.1);  color: #4ade80; }
.fv-chip-behind  { background: rgba(239,68,68,0.1);  color: #f87171; }
.fv-chip-nodata  { background: var(--fv-border);     color: var(--fv-text-muted); }

.fv-btn-secondary {
  display: inline-block; background-color: var(--fv-bg-card, #112240);
  border: 1px solid var(--fv-border, #1B3558); color: var(--fv-text-primary, #F1F5F9);
  text-decoration: none; transition: all 0.15s;
}
.fv-btn-secondary:hover { border-color: var(--fv-border-focus, #1490A8); color: #48C4D8; }

.fv-btn-primary {
  display: inline-block; background-color: var(--fv-blue-dim);
  border: 1px solid var(--fv-border-focus, #1490A8); color: #48C4D8;
  border-radius: 0.5rem; padding: 8px 18px; font-size: 0.8125rem; font-weight: 600;
  text-decoration: none; transition: all 0.15s;
}
.fv-btn-primary:hover { background-color: var(--fv-blue, #1490A8); color: white; }

.fv-empty-icon        { font-size: 3rem; margin-bottom: 1rem; }
.fv-empty-panel       { background-color: var(--fv-bg-card, #112240); border: 1px dashed var(--fv-border, #1B3558); border-radius: 1rem; padding: 3rem 1.5rem; text-align: center; }
.fv-empty-panel-icon  { font-size: 2.5rem; margin-bottom: 0.75rem; }
.fv-empty-panel-title { font-size: 1rem; font-weight: 700; color: var(--fv-text-muted); margin: 0 0 6px; }
.fv-empty-panel-sub   { font-size: 0.8125rem; color: var(--fv-border); max-width: 360px; margin: 0 auto; }

.mt-4 { margin-top: 1rem; }
.text-right { text-align: right; }

/* ═══════════════════════════════════════════════════════════════════
   LIGHT THEME — FinVero look (page content only).
   The dark theme above is untouched. Top bar and left menu stay dark blue.
═══════════════════════════════════════════════════════════════════ */
[data-theme="light"] .zd-page {
  --fv-bg:#F3F5F9; --fv-bg-header:#FFFFFF; --fv-bg-card:#FFFFFF; --fv-bg-hover:#F7F9FC;
  --fv-border:#E3E8F0; --fv-border-focus:#2158D6;
  --fv-text-primary:#101B2E; --fv-text-muted:#556178;
  --fv-blue:#2158D6; --fv-blue-dim:rgba(33,88,214,0.08); --fv-blue-border:rgba(33,88,214,0.22);
  --fv-gold:#B7791F; --fv-gold-dim:rgba(235,162,26,0.12); --fv-gold-border:rgba(235,162,26,0.35);
  background-color:#F3F5F9;
}
[data-theme="light"] .zd-page .fv-header-bg { box-shadow:0 1px 0 #E3E8F0, 0 2px 10px rgba(16,40,100,.05); }
[data-theme="light"] .zd-page .fv-breadcrumb { color:#B7791F; }
[data-theme="light"] .zd-page .fv-picker-select option { background:#fff; color:#101B2E; }
[data-theme="light"] .zd-page .fv-picker-select { box-shadow:0 1px 2px rgba(16,40,100,.06); }
[data-theme="light"] .zd-page .fv-period-dot { background:#168A4A; box-shadow:0 0 6px rgba(22,138,74,.5); }
[data-theme="light"] .zd-page .fv-tab-active { color:#2158D6 !important; border-bottom-color:#2158D6 !important; }
[data-theme="light"] .zd-page .fv-action-link:hover { color:#2158D6; background:rgba(33,88,214,.14); }

/* KPI cards — white, 4px coloured top bar, soft shadow */
[data-theme="light"] .zd-page .fv-perf-card {
  border:1px solid rgba(16,40,100,.10); border-radius:16px;
  box-shadow:0 2px 10px rgba(16,40,100,.06);
}
[data-theme="light"] .zd-page .fv-perf-card:hover { border-color:rgba(33,88,214,.35); }
[data-theme="light"] .zd-page .fv-perf-card::before { height:4px; }
[data-theme="light"] .zd-page .fv-perf-teal { background:linear-gradient(180deg, rgba(37,99,235,.07), #fff 55%); }
[data-theme="light"] .zd-page .fv-perf-cyan { background:linear-gradient(180deg, rgba(8,145,178,.07), #fff 55%); }
[data-theme="light"] .zd-page .fv-perf-gold { background:linear-gradient(180deg, rgba(245,158,11,.09), #fff 55%); }
[data-theme="light"] .zd-page .fv-perf-navy { background:linear-gradient(180deg, rgba(124,58,237,.07), #fff 55%); }
[data-theme="light"] .zd-page .fv-perf-teal::before { background:#2563EB; }
[data-theme="light"] .zd-page .fv-perf-cyan::before { background:#0891B2; }
[data-theme="light"] .zd-page .fv-perf-gold::before { background:#F59E0B; }
[data-theme="light"] .zd-page .fv-perf-navy::before { background:#7C3AED; }
[data-theme="light"] .zd-page .fv-perf-icon-teal { background:rgba(37,99,235,.10);  border-color:rgba(37,99,235,.25); }
[data-theme="light"] .zd-page .fv-perf-icon-cyan { background:rgba(8,145,178,.10);  border-color:rgba(8,145,178,.25); }
[data-theme="light"] .zd-page .fv-perf-icon-gold { background:rgba(245,158,11,.14); border-color:rgba(245,158,11,.35); }
[data-theme="light"] .zd-page .fv-perf-icon-navy { background:rgba(124,58,237,.10); border-color:rgba(124,58,237,.25); }
[data-theme="light"] .zd-page .fv-no-data { color:#8A94A8; }

/* Numbers and badges — darker accent text so they read on white */
[data-theme="light"] .zd-page .fv-val-teal  { color:#2158D6; }
[data-theme="light"] .zd-page .fv-val-cyan  { color:#0891B2; }
[data-theme="light"] .zd-page .fv-val-gold  { color:#B7791F; }
[data-theme="light"] .zd-page .fv-val-green { color:#168A4A; }
[data-theme="light"] .zd-page .fv-val-red   { color:#D6383F; }
[data-theme="light"] .zd-page .fv-mom-pos   { background:rgba(22,138,74,.12); color:#168A4A; }
[data-theme="light"] .zd-page .fv-mom-neg   { background:rgba(214,56,63,.12); color:#D6383F; }
[data-theme="light"] .zd-page .fv-mom-neutral { background:#EEF2F7; color:#556178; }
[data-theme="light"] .zd-page .fv-bar-teal  { background:rgba(37,99,235,.60); }
[data-theme="light"] .zd-page .fv-bar-cyan  { background:rgba(8,145,178,.60); }
[data-theme="light"] .zd-page .fv-bar-gold  { background:rgba(245,158,11,.70); }
[data-theme="light"] .zd-page .fv-bar-green { background:rgba(22,138,74,.65); }
[data-theme="light"] .zd-page .fv-bar-red   { background:rgba(214,56,63,.65); }

/* Annual plan tab */
[data-theme="light"] .zd-page .fv-plan-section-head { border-radius:16px; box-shadow:0 2px 10px rgba(16,40,100,.06); border-top:4px solid #2158D6; }
[data-theme="light"] .zd-page .fv-var-table-wrap { border-radius:16px; box-shadow:0 2px 10px rgba(16,40,100,.06); border-color:#E3E8F0; }
[data-theme="light"] .zd-page .fv-var-colheads { background-color:#F7F9FC; border-bottom:1px solid #CED6E2; }
[data-theme="light"] .zd-page .fv-var-row { border-bottom:1px solid #EEF2F7; }
[data-theme="light"] .zd-page .fv-var-row-bold { border-left-color:#2158D6; background-color:#F7F9FC; }
[data-theme="light"] .zd-page .fv-study-dot { background:#168A4A; box-shadow:0 0 6px rgba(22,138,74,.5); }
[data-theme="light"] .zd-page .fv-tag { color:#2158D6; }
[data-theme="light"] .zd-page .fv-tag-gold { color:#B7791F; }
[data-theme="light"] .zd-page .fv-text-warn { color:#D6383F; }
[data-theme="light"] .zd-page .fv-dot-teal { background:#2563EB; }
[data-theme="light"] .zd-page .fv-dot-cyan { background:#0891B2; }
[data-theme="light"] .zd-page .fv-dot-navy { background:#7C3AED; }
[data-theme="light"] .zd-page .fv-dot-gold { background:#F59E0B; }
[data-theme="light"] .zd-page .fv-num-budget { color:#2158D6; }
[data-theme="light"] .zd-page .fv-pill-pos { background:rgba(22,138,74,.10); color:#168A4A; border-color:rgba(22,138,74,.30); }
[data-theme="light"] .zd-page .fv-pill-neg { background:rgba(214,56,63,.10); color:#D6383F; border-color:rgba(214,56,63,.30); }
[data-theme="light"] .zd-page .fv-chip-ontrack { background:rgba(22,138,74,.10); color:#168A4A; }
[data-theme="light"] .zd-page .fv-chip-behind  { background:rgba(214,56,63,.10); color:#D6383F; }
[data-theme="light"] .zd-page .fv-chip-nodata  { background:#EEF2F7; color:#556178; }
[data-theme="light"] .zd-page .fv-btn-secondary { box-shadow:0 1px 2px rgba(16,40,100,.06); }
[data-theme="light"] .zd-page .fv-btn-secondary:hover { color:#2158D6; }
[data-theme="light"] .zd-page .fv-btn-primary { color:#fff; background-color:#2158D6; border-color:#2158D6; }
[data-theme="light"] .zd-page .fv-btn-primary:hover { background-color:#0E2350; border-color:#0E2350; }
[data-theme="light"] .zd-page .fv-empty-panel { border-color:#CED6E2; border-radius:16px; }
[data-theme="light"] .zd-page .fv-empty-panel-sub { color:#556178; }
</style>