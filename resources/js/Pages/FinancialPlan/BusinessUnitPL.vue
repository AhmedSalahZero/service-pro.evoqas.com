<template>
  <Head :title="`BU P&L — ${plan.name}`" />
  <AuthenticatedLayout>

    <PlanNav v-bind="planNav" />

    <div style="min-height:100vh;background:var(--fv-bg);color:var(--fv-text-primary);">

      <!-- ══ HEADER ══════════════════════════════════════════════════ -->
      <div style="background:var(--fv-bg-header);border-bottom:1px solid var(--fv-border);">
        <div class="max-w-full mx-auto px-6 py-5">

          <a :href="`/companies/${company.id}/plans/${plan.id}/results`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;
                   color:var(--fv-text-muted);text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='var(--fv-text-primary)'"
            onmouseout="this.style.color='var(--fv-text-muted)'">
            ← Financial Results
          </a>

          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
            <div>
              <div style="display:flex;align-items:center;gap:10px;">
                <h1 style="font-size:22px;font-weight:700;color:var(--fv-text-primary);">
                  🏢 Business Unit P&L
                </h1>
                <span style="font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;
                             background:var(--fv-gold-dim);color:var(--fv-gold);border:1px solid var(--fv-gold-border);">
                  {{ plan.stage_label }}
                </span>
              </div>
              <p style="color:var(--fv-text-muted);font-size:13px;margin-top:4px;">
                {{ company.name }} · {{ plan.name }} · {{ plan.plan_year }} · {{ plan.study_currency }}
              </p>
            </div>

            <!-- Monthly / Annual toggle -->
            <div style="display:flex;background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:8px;overflow:hidden;">
              <button v-for="g in ['Monthly','Annual']" :key="g"
                @click="granularity = g"
                :style="`padding:7px 18px;font-size:12px;font-weight:600;border:none;cursor:pointer;transition:all .15s;
                  background:${granularity===g?'var(--fv-blue)':'transparent'};
                  color:${granularity===g?'#fff':'var(--fv-text-muted)'};`">
                {{ g }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ NO BU WARNING ══════════════════════════════════════════ -->
      <div v-if="noBUs" class="max-w-full px-6 py-12" style="text-align:center;">
        <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:12px;padding:40px;max-width:520px;margin:0 auto;">
          <p style="font-size:32px;margin-bottom:12px;">🏗️</p>
          <p style="font-size:16px;font-weight:700;color:var(--fv-text-primary);margin-bottom:8px;">No Business Units Defined</p>
          <p style="font-size:13px;color:var(--fv-text-muted);">
            Assign <strong>Business Unit Name</strong> to departments in Company Settings → Manpower Departments to enable BU P&L.
          </p>
          <a :href="`/companies/${company.id}/settings`"
            style="display:inline-block;margin-top:20px;padding:10px 24px;
                   background:var(--fv-gold);color:#0C1A2E;font-size:13px;font-weight:700;
                   border-radius:8px;text-decoration:none;">
            Go to Company Settings
          </a>
        </div>
      </div>

      <template v-else>
        <div class="max-w-full px-6 py-6">

          <!-- ══ DEPRECIATION ALLOCATION PANEL ══════════════════════ -->
          <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:12px;
                      padding:20px 24px;margin-bottom:24px;">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;margin-bottom:16px;">
              <div>
                <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">
                  Allocation Base
                </p>
                <p style="font-size:12px;color:var(--fv-text-muted);margin-top:3px;">
                  Fill in the % each Business Unit carries of the shared costs: departments and services that
                  belong to no unit, depreciation, ROU amortisation, finance costs and LT dividends.
                  Costs that are linked to a unit (its departments, and expenses tied to its services in Company Settings)
                  are charged to that unit directly. The units always add up to the company statement.
                </p>
              </div>
              <button @click="saveAllocation"
                :disabled="saving || Math.abs(allocTotal - 100) > 0.1"
                style="padding:8px 22px;background:var(--fv-gold);color:#0C1A2E;
                       font-size:13px;font-weight:700;border:none;border-radius:8px;cursor:pointer;"
                :style="(saving || Math.abs(allocTotal - 100) > 0.1) ? 'opacity:0.5;cursor:not-allowed;' : ''">
                {{ saving ? '⏳ Saving…' : '💾 Save Allocation' }}
              </button>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-end;">
              <div v-for="bu in businessUnits" :key="bu" style="min-width:160px;">
                <p style="font-size:11px;font-weight:700;color:var(--fv-text-muted);
                           text-transform:uppercase;letter-spacing:.05em;margin-bottom:6px;">
                  {{ bu }}
                </p>
                <div style="display:flex;align-items:center;gap:8px;">
                  <input type="number" v-model.number="localAlloc[bu]"
                    min="0" max="100" step="0.01"
                    @input="onAllocInput"
                    style="width:90px;padding:7px 10px;border-radius:8px;font-size:13px;
                           font-weight:600;font-family:monospace;
                           border:1px solid var(--fv-border);outline:none;
                           background:var(--fv-bg-card);color:var(--zv-pct, #86efac);" />
                  <span style="font-size:13px;color:var(--fv-text-muted);">%</span>
                </div>
              </div>

              <!-- Total indicator -->
              <div style="min-width:120px;">
                <p style="font-size:11px;font-weight:700;color:var(--fv-text-muted);
                           text-transform:uppercase;letter-spacing:.05em;margin-bottom:6px;">
                  Total
                </p>
                <p style="font-size:20px;font-weight:700;font-family:monospace;"
                  :style="`color:${Math.abs(allocTotal - 100) < 0.1 ? 'var(--fv-gold)' : 'var(--zv-red, #f87171)'}`">
                  {{ allocTotal.toFixed(2) }}%
                </p>
              </div>
            </div>

            <!-- Company info row -->
            <div style="display:flex;flex-wrap:wrap;gap:24px;margin-top:16px;padding-top:16px;border-top:1px solid var(--fv-border);">
              <div>
                <p style="font-size:11px;color:var(--fv-text-muted);margin-bottom:3px;">Company Total Depreciation</p>
                <p style="font-size:13px;font-weight:600;font-family:monospace;color:var(--fv-blue);">
                  {{ fmt(companyDepAnnual) }} {{ plan.study_currency }} / year
                </p>
              </div>
              <div>
                <p style="font-size:11px;color:var(--fv-text-muted);margin-bottom:3px;">Company Total Finance Costs</p>
                <p style="font-size:13px;font-weight:600;font-family:monospace;color:var(--fv-blue);">
                  {{ fmt(companyFCAnnual) }} {{ plan.study_currency }} / year
                </p>
              </div>
              <div>
                <p style="font-size:11px;color:var(--fv-text-muted);margin-bottom:3px;">Corporate Tax Rate</p>
                <p style="font-size:13px;font-weight:600;font-family:monospace;color:var(--fv-blue);">
                  {{ corporateTaxRate }}%
                </p>
              </div>
            </div>
          </div>

          <!-- ══ RECONCILIATION: units vs company statement ═══════════ -->
          <div v-if="reconciliation.length" data-test="reconciliation"
            style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:12px;
                   padding:16px 24px;margin-bottom:24px;">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);margin-bottom:10px;">
              Reconciliation to the Company Statement
            </p>
            <table style="width:100%;font-size:12px;border-collapse:collapse;">
              <thead>
                <tr style="color:var(--fv-text-muted);text-align:right;">
                  <th style="text-align:left;padding:4px 0;">Line (annual)</th>
                  <th>Company</th><th>Sum of Business Units</th><th>Difference</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in reconciliation" :key="r.label" style="text-align:right;font-family:monospace;">
                  <td style="text-align:left;padding:3px 0;font-family:inherit;color:var(--fv-text-primary);">{{ r.label }}</td>
                  <td>{{ fmt(r.company) }}</td>
                  <td>{{ fmt(r.business_units) }}</td>
                  <td :style="Math.abs(r.difference) < 1 ? 'color:var(--fv-gold);' : 'color:var(--zv-red, #f87171);'">
                    {{ Math.abs(r.difference) < 1 ? '✓ 0' : fmt(r.difference) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- ══ BU TABS ═════════════════════════════════════════════ -->
          <div style="display:flex;gap:2px;margin-bottom:0;border-bottom:2px solid var(--fv-border);overflow-x:auto;">
            <button v-for="bu in businessUnits" :key="bu"
              @click="activeBU = bu"
              :style="`padding:11px 20px;font-size:14px;font-weight:600;border:none;cursor:pointer;white-space:nowrap;
                border-bottom:3px solid ${activeBU===bu?'var(--fv-gold)':'transparent'};
                margin-bottom:-2px;background:transparent;
                color:${activeBU===bu?'var(--fv-gold)':'var(--fv-text-muted)'};
                transition:all .15s;`">
              {{ bu }}
              <span v-if="buData[bu]" style="font-size:11px;margin-left:6px;opacity:.7;">
                {{ fmtM(buData[bu].annual?.revenue ?? 0) }}
              </span>
            </button>
          </div>

          <!-- ══ BU P&L TABLE ════════════════════════════════════════ -->
          <div v-for="bu in businessUnits" :key="bu" v-show="activeBU === bu"
            style="background:var(--fv-bg-card);border:1px solid var(--fv-border);
                   border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

            <!-- Table header row -->
            <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);display:flex;align-items:center;justify-content:space-between;">
              <div>
                <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">
                  {{ bu }} — Income Statement
                </p>
                <p style="font-size:12px;color:var(--fv-blue);margin-top:2px;">
                  All figures in {{ plan.study_currency }} · {{ granularity }} view
                  · Revenue share: {{ buData[bu]?.rev_share_pct ?? 0 }}%
                  · Dep allocation: {{ buData[bu]?.alloc_pct ?? 0 }}%
                </p>
              </div>
              <button @click="toggleExpandAll(bu)"
                style="font-size:12px;color:var(--fv-text-muted);background:var(--fv-bg);
                       border:1px solid var(--fv-border);border-radius:6px;padding:5px 12px;cursor:pointer;">
                {{ expandAll[bu] ? '▲ Collapse All' : '▼ Expand All' }}
              </button>
            </div>

            <div style="overflow-x:auto;">
              <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1600px':''">
                <thead>
                  <tr style="background:var(--fv-bg);">
                    <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                               position:sticky;left:0;background:var(--fv-bg);z-index:10;
                               width:260px;min-width:260px;text-transform:uppercase;letter-spacing:.05em;">
                      Line Item
                    </th>
                    <th v-for="col in displayCols" :key="col.key"
                      style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;
                             white-space:nowrap;min-width:110px;color:var(--fv-gold);">
                      {{ col.label }}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(row, ri) in buildPLRows(bu)" :key="ri">

                    <!-- Spacer -->
                    <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayCols.length"></td></tr>

                    <!-- Section header -->
                    <tr v-else-if="row.section" style="background:var(--fv-bg);">
                      <td :colspan="1+displayCols.length"
                        style="padding:9px 20px;font-size:11px;font-weight:700;
                               color:var(--fv-blue);text-transform:uppercase;letter-spacing:.08em;
                               position:sticky;left:0;background:var(--fv-bg);z-index:5;">
                        {{ row.label }}
                      </td>
                    </tr>

                    <!-- Group header (expandable) -->
                    <tr v-else-if="row.groupHeader"
                      style="background:var(--fv-bg-hover);cursor:pointer;border-bottom:1px solid var(--fv-border);"
                      @click="toggleGroup(bu, row.groupKey)">
                      <td style="padding:9px 20px;font-size:13px;font-weight:600;
                                 position:sticky;left:0;background:var(--fv-bg-hover);z-index:5;
                                 display:flex;align-items:center;gap:8px;color:var(--fv-text-primary);">
                        <span style="font-size:10px;color:var(--fv-blue);">
                          {{ isGroupExpanded(bu, row.groupKey) ? '▼' : '▶' }}
                        </span>
                        {{ row.label }}
                      </td>
                      <td v-for="col in displayCols" :key="col.key"
                        style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;font-weight:600;color:var(--fv-blue);">
                        {{ fmt(getVal(bu, col, row)) }}
                      </td>
                    </tr>

                    <!-- Detail row (child) -->
                    <tr v-else-if="row.detail"
                      v-show="isGroupExpanded(bu, row.groupKey)"
                      style="border-bottom:1px solid var(--fv-border);">
                      <td style="padding:7px 20px 7px 40px;font-size:12px;
                                 position:sticky;left:0;z-index:5;
                                 background:var(--fv-bg-card);color:var(--fv-text-muted);">
                        · {{ row.label }}
                      </td>
                      <td v-for="col in displayCols" :key="col.key"
                        style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;background:var(--fv-bg-card);"
                        :style="`color:${numColor(getVal(bu, col, row))};`">
                        {{ fmt(getVal(bu, col, row)) }}
                      </td>
                    </tr>

                    <!-- Total / subtotal row -->
                    <tr v-else
                      :style="`border-bottom:1px solid var(--fv-border);
                        ${row.isTotal ? 'background:var(--fv-bg);font-weight:700;' : ''}
                        ${row.isSubtotal ? 'background:var(--fv-bg-hover);' : ''}
                        ${row.isTax ? 'background:var(--fv-bg-hover);' : ''}`">
                      <td style="padding:10px 20px;font-size:13px;position:sticky;left:0;z-index:5;"
                        :style="`background:${row.isTotal ? 'var(--fv-bg)' : (row.isSubtotal||row.isTax ? 'var(--fv-bg-hover)' : 'var(--fv-bg-card)')};
                                 color:${row.isTotal ? 'var(--fv-text-primary)' : 'var(--fv-text-muted)'};
                                 font-size:${row.isTotal ? '13px' : '12px'};`">
                        {{ row.label }}
                      </td>
                      <td v-for="col in displayCols" :key="col.key"
                        style="text-align:right;padding:10px 16px;font-family:monospace;white-space:nowrap;"
                        :style="`font-size:${row.isTotal ? '13px' : '12px'};
                                 font-weight:${row.isTotal ? 700 : 400};
                                 color:${row.isTax
                                   ? (getVal(bu, col, row) > 0 ? 'var(--zv-red, #f87171)' : 'var(--fv-text-muted)')
                                   : (row.isTotal ? totalColor(getVal(bu, col, row)) : numColor(getVal(bu, col, row)))};
                                 background:${row.isTotal ? 'var(--fv-bg)' : (row.isSubtotal||row.isTax ? 'var(--fv-bg-hover)' : 'var(--fv-bg-card)')};`">
                        {{ fmt(getVal(bu, col, row)) }}
                      </td>
                    </tr>

                  </template>
                </tbody>
              </table>
            </div>
          </div>

        </div>
      </template>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ─────────────────────────────────────────────────────────────────
//  PROPS
// ─────────────────────────────────────────────────────────────────
const props = defineProps({
  company:             Object,
  plan:                Object,
  planNav:             Object,
  buData:              Object,   // { buName: { revenue, gross_profit, ... } }
  businessUnits:       Array,
  noBUs:               Boolean,
  monthLabels:         Array,
  allocation:          Object,   // { buName: pct }
  companyDepreciation: Array,    // [0..11]
  companyRouAmort:     Array,
  companyFinanceCosts: Array,
  corporateTaxRate:    Number,
  reconciliation:      { type: Array, default: () => [] },   // company vs sum of units
})

// ─────────────────────────────────────────────────────────────────
//  STATE
// ─────────────────────────────────────────────────────────────────
const granularity    = ref('Annual')
const activeBU       = ref(props.businessUnits?.[0] ?? '')
const expandAll      = reactive({})   // { buName: bool }
const expandedGroups = reactive({})   // { 'buName::groupKey': bool }
const saving         = ref(false)

// Auto-expand revenue group for all BUs so service item names are visible immediately.
// Key format must match isGroupExpanded: `${bu}::${groupKey}` where groupKey = `${buName}::revenue`
props.businessUnits?.forEach(bu => {
  expandedGroups[`${bu}::${bu}::revenue`] = true
})

// Local allocation (editable)
const localAlloc = reactive({ ...(props.allocation ?? {}) })

// ─────────────────────────────────────────────────────────────────
//  ALLOCATION
// ─────────────────────────────────────────────────────────────────
const allocTotal = computed(() =>
  props.businessUnits.reduce((sum, bu) => sum + (Number(localAlloc[bu]) || 0), 0)
)

function onAllocInput() {
  // just recomputes allocTotal
}

function saveAllocation() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/plans/${props.plan.id}/bu-pl/allocation`,
    { allocation: { ...localAlloc } },
    {
      preserveScroll: true,
      onFinish: () => { saving.value = false },
    }
  )
}

// ─────────────────────────────────────────────────────────────────
//  COMPANY TOTALS (annual)
// ─────────────────────────────────────────────────────────────────
const companyDepAnnual = computed(() =>
  (props.companyDepreciation ?? []).reduce((s, v) => s + v, 0)
  + (props.companyRouAmort ?? []).reduce((s, v) => s + v, 0)
)
const companyFCAnnual = computed(() =>
  (props.companyFinanceCosts ?? []).reduce((s, v) => s + v, 0)
)

// ─────────────────────────────────────────────────────────────────
//  DISPLAY COLUMNS
// ─────────────────────────────────────────────────────────────────
const displayCols = computed(() => {
  if (granularity.value === 'Annual') {
    return [{ key: 'annual', label: 'Annual', idx: null }]
  }
  return (props.monthLabels ?? []).map((label, idx) => ({
    key:   `m${idx}`,
    label,
    idx,
  }))
})

// ─────────────────────────────────────────────────────────────────
//  BUILD P&L ROWS FOR ONE BU
// ─────────────────────────────────────────────────────────────────
function buildPLRows(buName) {
  const b = props.buData?.[buName]
  if (!b) return []

  const rows = []
  const push = (r) => rows.push(r)

  // ── REVENUE ────────────────────────────────────────────────────
  push({ section: true, label: 'REVENUE' })

  // Revenue detail lines — expandable, showing each service item name
  push({
    groupHeader: true,
    groupKey:    `${buName}::revenue`,
    label:       'Service Revenue',
    _monthly:    b.revenue,
    _annual:     b.annual.revenue,
  })
  ;(b.revenue_lines ?? []).forEach(line => {
    push({
      detail:   true,
      groupKey: `${buName}::revenue`,
      label:    line.label,
      _monthly: line.monthly,
      _annual:  line.annual,
    })
  })

  push({ dataKey: 'revenue', label: 'Total Revenue', isTotal: true, _monthly: b.revenue, _annual: b.annual.revenue })

  // ── COST OF SERVICE ────────────────────────────────────────────
  push({ spacer: true })
  push({ section: true, label: 'COST OF SERVICE' })

  push({ dataKey: 'direct_expenses', label: 'Direct Customer Expenses', _monthly: b.direct_expenses, _annual: b.annual.direct_expenses })

  if ((b.annual.cos_manpower ?? 0) !== 0) {
    push({
      groupHeader: true,
      groupKey:    `${buName}::cosMP`,
      label:       'COS Manpower',
      _monthly:    b.cos_manpower,
      _annual:     b.annual.cos_manpower,
    })
    ;(b.cos_manpower_lines ?? []).forEach(line => {
      push({ detail: true, groupKey: `${buName}::cosMP`, label: line.label, _monthly: line.monthly, _annual: line.annual })
    })
  }

  if ((b.annual.cos_expenses ?? 0) !== 0) {
    push({
      groupHeader: true,
      groupKey:    `${buName}::cosExp`,
      label:       'COS Expenses',
      _monthly:    b.cos_expenses,
      _annual:     b.annual.cos_expenses,
    })
    ;(b.cos_expense_lines ?? []).forEach(line => {
      push({ detail: true, groupKey: `${buName}::cosExp`, label: line.label, _monthly: line.monthly, _annual: line.annual })
    })
  }

  push({ dataKey: 'gross_profit', label: 'Gross Profit', isTotal: true, _monthly: b.gross_profit, _annual: b.annual.gross_profit })

  // ── SALES ──────────────────────────────────────────────────────
  if ((b.annual.total_sales ?? 0) !== 0) {
    push({ spacer: true })
    push({ section: true, label: 'SALES & MARKETING' })

    if ((b.annual.sales_manpower ?? 0) !== 0) {
      push({ groupHeader: true, groupKey: `${buName}::salMP`, label: 'Sales Manpower', _monthly: b.sales_manpower, _annual: b.annual.sales_manpower })
      ;(b.sales_mp_lines ?? []).forEach(line => {
        push({ detail: true, groupKey: `${buName}::salMP`, label: line.label, _monthly: line.monthly, _annual: line.annual })
      })
    }
    if ((b.annual.sales_expenses ?? 0) !== 0) {
      push({ groupHeader: true, groupKey: `${buName}::salExp`, label: 'Sales Expenses', _monthly: b.sales_expenses, _annual: b.annual.sales_expenses })
      ;(b.sales_exp_lines ?? []).forEach(line => {
        push({ detail: true, groupKey: `${buName}::salExp`, label: line.label, _monthly: line.monthly, _annual: line.annual })
      })
    }
    push({ isSubtotal: true, label: 'Total Sales & Marketing', _monthly: b.total_sales, _annual: b.annual.total_sales })
  }

  // ── ADMIN ──────────────────────────────────────────────────────
  if ((b.annual.total_admin ?? 0) !== 0) {
    push({ spacer: true })
    push({ section: true, label: 'GENERAL & ADMINISTRATION' })

    if ((b.annual.admin_manpower ?? 0) !== 0) {
      push({ groupHeader: true, groupKey: `${buName}::admMP`, label: 'Admin Manpower', _monthly: b.admin_manpower, _annual: b.annual.admin_manpower })
      ;(b.admin_mp_lines ?? []).forEach(line => {
        push({ detail: true, groupKey: `${buName}::admMP`, label: line.label, _monthly: line.monthly, _annual: line.annual })
      })
    }
    if ((b.annual.admin_expenses ?? 0) !== 0) {
      push({ groupHeader: true, groupKey: `${buName}::admExp`, label: 'Admin Expenses', _monthly: b.admin_expenses, _annual: b.annual.admin_expenses })
      ;(b.admin_exp_lines ?? []).forEach(line => {
        push({ detail: true, groupKey: `${buName}::admExp`, label: line.label, _monthly: line.monthly, _annual: line.annual })
      })
    }
    push({ isSubtotal: true, label: 'Total G&A', _monthly: b.total_admin, _annual: b.annual.total_admin })
  }

  // ── BONUS ──────────────────────────────────────────────────────
  if ((b.annual.employee_bonus ?? 0) !== 0) {
    push({ spacer: true })
    push({ section: true, label: 'EMPLOYEE BONUS' })
    push({
      groupHeader: true,
      groupKey:    `${buName}::bonus`,
      label:       'Employee Bonus',
      _monthly:    b.employee_bonus,
      _annual:     b.annual.employee_bonus,
    })
    ;(b.bonus_lines ?? []).forEach(line => {
      push({ detail: true, groupKey: `${buName}::bonus`, label: line.label, _monthly: line.monthly, _annual: line.annual })
    })
  }

  // ── EBITDA ─────────────────────────────────────────────────────
  push({ spacer: true })
  push({ dataKey: 'ebitda', label: 'EBITDA', isTotal: true, _monthly: b.ebitda, _annual: b.annual.ebitda })

  // ── DEPRECIATION & AMORTIZATION ────────────────────────────────
  push({ spacer: true })
  push({ section: true, label: 'DEPRECIATION & AMORTIZATION' })
  push({ label: `Depreciation (${b.alloc_pct}% allocation)`, _monthly: b.depreciation, _annual: b.annual.depreciation })

  if ((b.annual.rou_amortization ?? 0) !== 0) {
    push({ label: `ROU Amortization (${b.alloc_pct}% allocation)`, _monthly: b.rou_amortization, _annual: b.annual.rou_amortization })
  }
  push({ isSubtotal: true, label: 'Total D&A', _monthly: b.total_da, _annual: b.annual.total_da })

  // ── EBIT ───────────────────────────────────────────────────────
  push({ spacer: true })
  push({ dataKey: 'ebit', label: 'EBIT', isTotal: true, _monthly: b.ebit, _annual: b.annual.ebit })

  // ── FINANCE COSTS ──────────────────────────────────────────────
  push({ spacer: true })
  push({ section: true, label: 'FINANCE COSTS' })
  push({ label: `Finance Costs (${b.alloc_pct}% allocation base)`, _monthly: b.finance_costs, _annual: b.annual.finance_costs })
  if ((b.annual.lt_dividends ?? 0) !== 0) {
    push({ label: `LT Investment Dividends / (Loss) (${b.alloc_pct}% allocation base)`, _monthly: b.lt_dividends, _annual: b.annual.lt_dividends })
  }

  // ── EBT ────────────────────────────────────────────────────────
  push({ spacer: true })
  push({ dataKey: 'ebt', label: 'Earnings Before Tax (EBT)', isTotal: true, _monthly: b.ebt, _annual: b.annual.ebt })

  // ── CORPORATE TAX ──────────────────────────────────────────────
  if ((b.annual.income_tax ?? 0) !== 0) {
    push({ spacer: true })
    push({ section: true, label: 'INCOME TAX' })
    push({ label: `Corporate Tax (${props.corporateTaxRate}% — December)`, _monthly: b.income_tax, _annual: b.annual.income_tax, isTax: true })
  }

  // ── NET INCOME ─────────────────────────────────────────────────
  push({ spacer: true })
  push({ dataKey: 'net_income', label: 'Net Income', isTotal: true, alwaysGold: true, _monthly: b.net_income, _annual: b.annual.net_income })

  return rows
}

// ─────────────────────────────────────────────────────────────────
//  VALUE GETTER
// ─────────────────────────────────────────────────────────────────
function getVal(bu, col, row) {
  if (col.key === 'annual') {
    return row._annual ?? 0
  }
  return (row._monthly ?? [])[col.idx] ?? 0
}

// ─────────────────────────────────────────────────────────────────
//  GROUP EXPAND HELPERS
// ─────────────────────────────────────────────────────────────────
function isGroupExpanded(bu, groupKey) {
  const k = `${bu}::${groupKey}`
  if (expandAll[bu]) return true
  return expandedGroups[k] ?? false
}

function toggleGroup(bu, groupKey) {
  const k = `${bu}::${groupKey}`
  expandedGroups[k] = !(expandedGroups[k] ?? false)
}

function toggleExpandAll(bu) {
  expandAll[bu] = !expandAll[bu]
}

// ─────────────────────────────────────────────────────────────────
//  FORMATTING
// ─────────────────────────────────────────────────────────────────
function fmt(v) {
  if (v === null || v === undefined || v === '') return '—'
  const n = Number(v)
  if (isNaN(n)) return '—'
  if (n === 0) return '0'
  const abs = Math.abs(n)
  const str = abs.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
  return n < 0 ? `(${str})` : str
}

function fmtM(v) {
  // Compact millions format for BU tab badge
  const n = Number(v)
  if (isNaN(n) || n === 0) return ''
  if (Math.abs(n) >= 1_000_000) return (n / 1_000_000).toFixed(1) + 'M'
  if (Math.abs(n) >= 1_000)     return (n / 1_000).toFixed(0) + 'K'
  return n.toFixed(0)
}

function numColor(v) {
  const n = Number(v)
  if (isNaN(n) || n === 0) return 'var(--fv-text-muted)'
  return n > 0 ? 'var(--fv-blue)' : 'var(--zv-red, #f87171)'
}

function totalColor(v) {
  const n = Number(v)
  if (isNaN(n) || n === 0) return 'var(--fv-text-muted)'
  return n > 0 ? 'var(--fv-gold)' : 'var(--zv-red, #f87171)'
}
</script>