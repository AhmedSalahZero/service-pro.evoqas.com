<template>
  <Head :title="`BU Variance — ${plan.name}`" />
  <AuthenticatedLayout>

    <PlanNav v-bind="planNav" />

    <div style="min-height:100vh;background:var(--fv-bg);color:var(--fv-text-primary);">

      <!-- ══ HEADER ═══════════════════════════════════════════════════ -->
      <div style="background:var(--fv-bg-header);border-bottom:1px solid var(--fv-border);">
        <div class="max-w-full mx-auto px-6 py-5">

          <a :href="`/companies/${company.id}/plans/${plan.id}/results`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;
                   color:var(--fv-text-muted);text-decoration:none;margin-bottom:12px;">
            ← Financial Results
          </a>

          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
            <div>
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <h1 style="font-size:22px;font-weight:700;color:var(--fv-text-primary);">
                  🧩 BU Variance Report
                </h1>
                <span style="font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;
                             background:var(--fv-gold-dim);color:var(--fv-gold);border:1px solid var(--fv-gold-border);">
                  {{ plan.stage_label }}
                </span>
              </div>
              <p style="color:var(--fv-text-muted);font-size:13px;margin-top:4px;">
                {{ company.name }} · {{ plan.name }} · {{ plan.plan_year }} · {{ plan.study_currency }}
              </p>
              <p style="font-size:12px;margin-top:2px;color:var(--fv-text-muted);">
                Planned values are sourced from the BU P&L engine. Actuals are read from Enter Actuals and attributed
                to each BU using the same allocation logic.
              </p>
            </div>

            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <div style="display:flex;background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:8px;overflow:hidden;">
                <button v-for="g in ['Annual','Monthly']" :key="g"
                  @click="granularity = g"
                  :style="`padding:7px 18px;font-size:12px;font-weight:600;border:none;cursor:pointer;transition:all .15s;
                    background:${granularity===g?'var(--fv-blue)':'transparent'};
                    color:${granularity===g?'#fff':'var(--fv-text-muted)'};`">
                  {{ g }}
                </button>
              </div>
              <a :href="`/companies/${company.id}/plans/${plan.id}/bu-pl`"
                style="display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:8px;
                       background:var(--fv-bg-card);color:var(--fv-text-primary);border:1px solid var(--fv-border);
                       font-size:13px;font-weight:600;text-decoration:none;">
                🏢 BU P&L
              </a>
              <a :href="`/companies/${company.id}/plans/${plan.id}/variance`"
                style="display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:8px;
                       background:var(--fv-gold-dim);color:var(--fv-gold);
                       border:1px solid var(--fv-gold-border);
                       font-size:13px;font-weight:600;text-decoration:none;">
                📉 Standard Variance
              </a>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ NO BU WARNING ════════════════════════════════════════════ -->
      <div v-if="noBUs" class="max-w-full px-6 py-12" style="text-align:center;">
        <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:12px;padding:40px;max-width:520px;margin:0 auto;">
          <p style="font-size:32px;margin-bottom:12px;">🏗️</p>
          <p style="font-size:16px;font-weight:700;color:var(--fv-text-primary);margin-bottom:8px;">No Business Units Defined</p>
          <p style="font-size:13px;color:var(--fv-text-muted);">
            Assign <strong>Business Unit Name</strong> to departments in Company Settings → Manpower Departments to enable BU Variance.
          </p>
        </div>
      </div>

      <template v-else>
        <div class="max-w-full px-6 py-6">

          <!-- ══ SUMMARY CARDS (active BU) ══════════════════════════════ -->
          <div v-if="activeBu" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-bottom:18px;">
            <SummaryCard label="Planned Revenue"  :value="planData[activeBu]?.annual?.revenue ?? 0"  color="var(--fv-gold)" />
            <SummaryCard label="Actual Revenue"   :value="actualData[activeBu]?.annual?.revenue ?? 0" color="var(--fv-text-cyan)" />
            <SummaryCard label="Revenue Variance" :value="varianceData[activeBu]?.annual?.revenue ?? 0" :color="varianceColor(varianceData[activeBu]?.annual?.revenue ?? 0)" />
            <SummaryCard label="Plan Net Income"  :value="planData[activeBu]?.annual?.net_income ?? 0"  color="var(--fv-gold)" />
            <SummaryCard label="Actual Net Income" :value="actualData[activeBu]?.annual?.net_income ?? 0" color="var(--fv-text-cyan)" />
            <SummaryCard label="NI Variance"      :value="varianceData[activeBu]?.annual?.net_income ?? 0" :color="varianceColor(varianceData[activeBu]?.annual?.net_income ?? 0)" />
          </div>

          <!-- ══ BU TABS ═══════════════════════════════════════════════ -->
          <div style="display:flex;gap:2px;margin-bottom:0;border-bottom:2px solid var(--fv-border);overflow-x:auto;">
            <button v-for="bu in businessUnits" :key="bu"
              @click="activeBu = bu"
              :style="`padding:11px 20px;font-size:14px;font-weight:600;border:none;cursor:pointer;white-space:nowrap;
                border-bottom:3px solid ${activeBu===bu?'var(--fv-gold)':'transparent'};
                margin-bottom:-2px;background:transparent;
                color:${activeBu===bu?'var(--fv-gold)':'var(--fv-text-muted)'};
                transition:all .15s;`">
              {{ bu }}
              <span v-if="varianceData[bu]" style="font-size:11px;margin-left:6px;opacity:.7;"
                :style="`color:${varianceColor(varianceData[bu]?.annual?.net_income ?? 0)};`">
                Δ {{ fmtM(varianceData[bu]?.annual?.net_income ?? 0) }}
              </span>
            </button>
          </div>

          <!-- ══ BU TABLE ══════════════════════════════════════════════ -->
          <div v-for="bu in businessUnits" :key="bu" v-show="activeBu === bu"
            style="background:var(--fv-bg-card);border:1px solid var(--fv-border);
                   border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

            <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);display:flex;align-items:center;justify-content:space-between;">
              <div>
                <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">
                  {{ bu }} — Income Statement (Plan vs Actual)
                </p>
                <p style="font-size:12px;color:var(--fv-blue);margin-top:2px;">
                  All figures in {{ plan.study_currency }} · {{ granularity }} view
                  · Revenue share: {{ planData[bu]?.rev_share_pct ?? 0 }}%
                  · Dep allocation: {{ planData[bu]?.alloc_pct ?? 0 }}%
                </p>
              </div>
              <button @click="toggleExpandAll(bu)"
                style="font-size:12px;color:var(--fv-text-muted);background:var(--fv-bg);
                       border:1px solid var(--fv-border);border-radius:6px;padding:5px 12px;cursor:pointer;">
                {{ expandAll[bu] ? '▲ Collapse All' : '▼ Expand All' }}
              </button>
            </div>

            <div style="overflow-x:auto;">
              <table style="width:100%;border-collapse:collapse;"
                :style="granularity==='Monthly' ? 'min-width:3600px' : 'min-width:760px'">
                <thead>
                  <!-- Period header row -->
                  <tr style="background:var(--fv-bg);">
                    <th rowspan="2"
                      style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:280px;min-width:280px;text-transform:uppercase;letter-spacing:.05em;
                             border-right:1px solid var(--fv-border);">
                      Line Item
                    </th>
                    <template v-if="granularity === 'Monthly'">
                      <th v-for="(label, idx) in monthLabels" :key="idx" colspan="3"
                        style="text-align:center;font-size:12px;font-weight:700;padding:9px 6px;
                               color:var(--fv-gold);border-left:2px solid var(--fv-border);">
                        {{ label }}
                      </th>
                    </template>
                    <template v-else>
                      <th colspan="3"
                        style="text-align:center;font-size:12px;font-weight:700;padding:9px 16px;
                               color:var(--fv-gold);border-left:2px solid var(--fv-border);">
                        Annual
                      </th>
                    </template>
                  </tr>

                  <!-- Plan/Actual/Variance sub-header -->
                  <tr style="background:var(--fv-bg-hover);">
                    <template v-if="granularity === 'Monthly'">
                      <template v-for="(label, idx) in monthLabels" :key="idx">
                        <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:5px 8px;border-left:2px solid var(--fv-border);">Plan</th>
                        <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:5px 8px;">Actual</th>
                        <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:5px 8px;">Var</th>
                      </template>
                    </template>
                    <template v-else>
                      <th style="text-align:right;font-size:11px;color:var(--fv-text-muted);padding:5px 14px;border-left:2px solid var(--fv-border);">Plan</th>
                      <th style="text-align:right;font-size:11px;color:var(--fv-text-muted);padding:5px 14px;">Actual</th>
                      <th style="text-align:right;font-size:11px;color:var(--fv-text-muted);padding:5px 14px;">Variance</th>
                    </template>
                  </tr>
                </thead>

                <tbody>
                  <template v-for="(row, ri) in buildPLRows(bu)" :key="ri">
                    <!-- Spacer -->
                    <tr v-if="row.spacer" style="height:6px;"><td :colspan="totalColspan"></td></tr>

                    <!-- Section header -->
                    <tr v-else-if="row.section" style="background:var(--fv-bg);">
                      <td :colspan="totalColspan"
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
                                 border-right:1px solid var(--fv-border);
                                 display:flex;align-items:center;gap:8px;color:var(--fv-text-primary);">
                        <span style="font-size:10px;color:var(--fv-blue);">
                          {{ isGroupExpanded(bu, row.groupKey) ? '▼' : '▶' }}
                        </span>
                        {{ row.label }}
                      </td>
                      <PavCells :row="row" :granularity="granularity" :strong="true" />
                    </tr>

                    <!-- Detail row -->
                    <tr v-else-if="row.detail"
                      v-show="isGroupExpanded(bu, row.groupKey)"
                      style="border-bottom:1px solid var(--fv-border);">
                      <td style="padding:7px 20px 7px 40px;font-size:12px;
                                 position:sticky;left:0;z-index:5;background:var(--fv-bg-card);
                                 color:var(--fv-text-muted);border-right:1px solid var(--fv-border);">
                        · {{ row.label }}
                      </td>
                      <PavCells :row="row" :granularity="granularity" :detail="true" />
                    </tr>

                    <!-- Total / subtotal -->
                    <tr v-else
                      :style="`border-bottom:1px solid var(--fv-border);
                        ${row.isTotal ? 'background:var(--fv-bg);font-weight:700;' : ''}
                        ${row.isSubtotal ? 'background:var(--fv-bg-hover);' : ''}
                        ${row.isTax ? 'background:var(--fv-bg-hover);' : ''}`">
                      <td style="padding:10px 20px;font-size:13px;position:sticky;left:0;z-index:5;
                                 border-right:1px solid var(--fv-border);"
                        :style="`background:${row.isTotal ? 'var(--fv-bg)' : (row.isSubtotal||row.isTax ? 'var(--fv-bg-hover)' : 'var(--fv-bg-card)')};
                                 color:${row.isTotal ? 'var(--fv-text-primary)' : 'var(--fv-text-muted)'};
                                 font-size:${row.isTotal ? '13px' : '12px'};`">
                        {{ row.label }}
                      </td>
                      <PavCells :row="row" :granularity="granularity" :total="row.isTotal" :subtotal="row.isSubtotal || row.isTax" />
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
import { ref, computed, reactive, h } from 'vue'
import { Head } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ─────────────────────────────────────────────────────────────────
//  PROPS
// ─────────────────────────────────────────────────────────────────
const props = defineProps({
  company:              Object,
  plan:                 Object,
  planNav:              Object,
  businessUnits:        Array,
  planData:             Object,
  actualData:           Object,
  varianceData:         Object,
  noBUs:                Boolean,
  monthLabels:          Array,
  allocation:           Object,
  companyDepreciation:  Array,
  companyRouAmort:      Array,
  companyFinanceCosts:  Array,
  corporateTaxRate:     Number,
})

// ─────────────────────────────────────────────────────────────────
//  STATE
// ─────────────────────────────────────────────────────────────────
const granularity     = ref('Annual')
const activeBu        = ref(props.businessUnits?.[0] ?? '')
const expandAll       = reactive({})
const expandedGroups  = reactive({})

props.businessUnits?.forEach(bu => {
  expandedGroups[`${bu}::${bu}::revenue`] = true
})

const totalColspan = computed(() =>
  granularity.value === 'Monthly'
    ? 1 + (props.monthLabels?.length ?? 12) * 3
    : 4
)

// ─────────────────────────────────────────────────────────────────
//  ROW BUILDER — mirrors BU P&L structure with plan/actual/variance refs
// ─────────────────────────────────────────────────────────────────
function buildPLRows(buName) {
  const p = props.planData?.[buName]
  const a = props.actualData?.[buName]
  const v = props.varianceData?.[buName]
  if (!p || !a || !v) return []

  const rows = []
  const push = (r) => rows.push(r)

  const triple = (planMonthly, planAnnual, actualMonthly, actualAnnual, varMonthly, varAnnual) => ({
    _planMonthly:    planMonthly,
    _planAnnual:     planAnnual,
    _actualMonthly:  actualMonthly,
    _actualAnnual:   actualAnnual,
    _varianceMonthly: varMonthly,
    _varianceAnnual:  varAnnual,
  })

  // ── REVENUE ─────────────────────────────────────────────────────
  push({ section: true, label: 'REVENUE' })
  push({
    groupHeader: true,
    groupKey: `${buName}::revenue`,
    label: 'Service Revenue',
    ...triple(p.revenue, p.annual.revenue, a.revenue, a.annual.revenue, v.revenue, v.annual.revenue),
  })
  ;(p.revenue_lines ?? []).forEach((pLine, idx) => {
    const aLine = a.revenue_lines?.[idx] ?? {}
    const vLine = v.revenue_lines?.[idx] ?? {}
    push({
      detail: true,
      groupKey: `${buName}::revenue`,
      label: pLine.label,
      ...triple(pLine.monthly, pLine.annual, aLine.monthly, aLine.annual, vLine.monthly, vLine.annual),
    })
  })
  push({ label: 'Total Revenue', isTotal: true,
    ...triple(p.revenue, p.annual.revenue, a.revenue, a.annual.revenue, v.revenue, v.annual.revenue) })

  // ── COST OF SERVICE ────────────────────────────────────────────
  push({ spacer: true })
  push({ section: true, label: 'COST OF SERVICE' })

  push({ label: 'Direct Customer Expenses',
    ...triple(p.direct_expenses, p.annual.direct_expenses, a.direct_expenses, a.annual.direct_expenses,
              v.direct_expenses, v.annual.direct_expenses) })

  if ((p.annual.cos_manpower ?? 0) !== 0 || (a.annual.cos_manpower ?? 0) !== 0) {
    push({ groupHeader: true, groupKey: `${buName}::cosMP`, label: 'COS Manpower',
      ...triple(p.cos_manpower, p.annual.cos_manpower, a.cos_manpower, a.annual.cos_manpower,
                v.cos_manpower, v.annual.cos_manpower) })
    ;(p.cos_manpower_lines ?? []).forEach((pLine, idx) => {
      const aLine = a.cos_manpower_lines?.[idx] ?? {}
      const vLine = v.cos_manpower_lines?.[idx] ?? {}
      push({ detail: true, groupKey: `${buName}::cosMP`, label: pLine.label,
        ...triple(pLine.monthly, pLine.annual, aLine.monthly, aLine.annual, vLine.monthly, vLine.annual) })
    })
  }

  if ((p.annual.cos_expenses ?? 0) !== 0 || (a.annual.cos_expenses ?? 0) !== 0) {
    push({ groupHeader: true, groupKey: `${buName}::cosExp`, label: 'COS Expenses',
      ...triple(p.cos_expenses, p.annual.cos_expenses, a.cos_expenses, a.annual.cos_expenses,
                v.cos_expenses, v.annual.cos_expenses) })
    ;(p.cos_expense_lines ?? []).forEach((pLine, idx) => {
      const aLine = a.cos_expense_lines?.[idx] ?? {}
      const vLine = v.cos_expense_lines?.[idx] ?? {}
      push({ detail: true, groupKey: `${buName}::cosExp`, label: pLine.label,
        ...triple(pLine.monthly, pLine.annual, aLine.monthly, aLine.annual, vLine.monthly, vLine.annual) })
    })
  }

  push({ label: 'Gross Profit', isTotal: true,
    ...triple(p.gross_profit, p.annual.gross_profit, a.gross_profit, a.annual.gross_profit,
              v.gross_profit, v.annual.gross_profit) })

  // ── SALES ──────────────────────────────────────────────────────
  if ((p.annual.total_sales ?? 0) !== 0 || (a.annual.total_sales ?? 0) !== 0) {
    push({ spacer: true })
    push({ section: true, label: 'SALES & MARKETING' })

    if ((p.annual.sales_manpower ?? 0) !== 0 || (a.annual.sales_manpower ?? 0) !== 0) {
      push({ groupHeader: true, groupKey: `${buName}::salMP`, label: 'Sales Manpower',
        ...triple(p.sales_manpower, p.annual.sales_manpower, a.sales_manpower, a.annual.sales_manpower,
                  v.sales_manpower, v.annual.sales_manpower) })
      ;(p.sales_mp_lines ?? []).forEach((pLine, idx) => {
        const aLine = a.sales_mp_lines?.[idx] ?? {}
        const vLine = v.sales_mp_lines?.[idx] ?? {}
        push({ detail: true, groupKey: `${buName}::salMP`, label: pLine.label,
          ...triple(pLine.monthly, pLine.annual, aLine.monthly, aLine.annual, vLine.monthly, vLine.annual) })
      })
    }

    if ((p.annual.sales_expenses ?? 0) !== 0 || (a.annual.sales_expenses ?? 0) !== 0) {
      push({ groupHeader: true, groupKey: `${buName}::salExp`, label: 'Sales Expenses',
        ...triple(p.sales_expenses, p.annual.sales_expenses, a.sales_expenses, a.annual.sales_expenses,
                  v.sales_expenses, v.annual.sales_expenses) })
      ;(p.sales_exp_lines ?? []).forEach((pLine, idx) => {
        const aLine = a.sales_exp_lines?.[idx] ?? {}
        const vLine = v.sales_exp_lines?.[idx] ?? {}
        push({ detail: true, groupKey: `${buName}::salExp`, label: pLine.label,
          ...triple(pLine.monthly, pLine.annual, aLine.monthly, aLine.annual, vLine.monthly, vLine.annual) })
      })
    }

    push({ isSubtotal: true, label: 'Total Sales & Marketing',
      ...triple(p.total_sales, p.annual.total_sales, a.total_sales, a.annual.total_sales,
                v.total_sales, v.annual.total_sales) })
  }

  // ── ADMIN ──────────────────────────────────────────────────────
  if ((p.annual.total_admin ?? 0) !== 0 || (a.annual.total_admin ?? 0) !== 0) {
    push({ spacer: true })
    push({ section: true, label: 'GENERAL & ADMINISTRATION' })

    if ((p.annual.admin_manpower ?? 0) !== 0 || (a.annual.admin_manpower ?? 0) !== 0) {
      push({ groupHeader: true, groupKey: `${buName}::admMP`, label: 'Admin Manpower',
        ...triple(p.admin_manpower, p.annual.admin_manpower, a.admin_manpower, a.annual.admin_manpower,
                  v.admin_manpower, v.annual.admin_manpower) })
      ;(p.admin_mp_lines ?? []).forEach((pLine, idx) => {
        const aLine = a.admin_mp_lines?.[idx] ?? {}
        const vLine = v.admin_mp_lines?.[idx] ?? {}
        push({ detail: true, groupKey: `${buName}::admMP`, label: pLine.label,
          ...triple(pLine.monthly, pLine.annual, aLine.monthly, aLine.annual, vLine.monthly, vLine.annual) })
      })
    }

    if ((p.annual.admin_expenses ?? 0) !== 0 || (a.annual.admin_expenses ?? 0) !== 0) {
      push({ groupHeader: true, groupKey: `${buName}::admExp`, label: 'Admin Expenses',
        ...triple(p.admin_expenses, p.annual.admin_expenses, a.admin_expenses, a.annual.admin_expenses,
                  v.admin_expenses, v.annual.admin_expenses) })
      ;(p.admin_exp_lines ?? []).forEach((pLine, idx) => {
        const aLine = a.admin_exp_lines?.[idx] ?? {}
        const vLine = v.admin_exp_lines?.[idx] ?? {}
        push({ detail: true, groupKey: `${buName}::admExp`, label: pLine.label,
          ...triple(pLine.monthly, pLine.annual, aLine.monthly, aLine.annual, vLine.monthly, vLine.annual) })
      })
    }

    push({ isSubtotal: true, label: 'Total G&A',
      ...triple(p.total_admin, p.annual.total_admin, a.total_admin, a.annual.total_admin,
                v.total_admin, v.annual.total_admin) })
  }

  // ── BONUS ──────────────────────────────────────────────────────
  if ((p.annual.employee_bonus ?? 0) !== 0 || (a.annual.employee_bonus ?? 0) !== 0) {
    push({ spacer: true })
    push({ section: true, label: 'EMPLOYEE BONUS' })
    push({ groupHeader: true, groupKey: `${buName}::bonus`, label: 'Employee Bonus',
      ...triple(p.employee_bonus, p.annual.employee_bonus, a.employee_bonus, a.annual.employee_bonus,
                v.employee_bonus, v.annual.employee_bonus) })
    ;(p.bonus_lines ?? []).forEach((pLine, idx) => {
      const aLine = a.bonus_lines?.[idx] ?? {}
      const vLine = v.bonus_lines?.[idx] ?? {}
      push({ detail: true, groupKey: `${buName}::bonus`, label: pLine.label,
        ...triple(pLine.monthly, pLine.annual, aLine.monthly, aLine.annual, vLine.monthly, vLine.annual) })
    })
  }

  // ── EBITDA ─────────────────────────────────────────────────────
  push({ spacer: true })
  push({ label: 'EBITDA', isTotal: true,
    ...triple(p.ebitda, p.annual.ebitda, a.ebitda, a.annual.ebitda, v.ebitda, v.annual.ebitda) })

  // ── DEPRECIATION & AMORTIZATION ────────────────────────────────
  push({ spacer: true })
  push({ section: true, label: 'DEPRECIATION & AMORTIZATION' })
  push({ label: `Depreciation (${p.alloc_pct}% allocation)`,
    ...triple(p.depreciation, p.annual.depreciation, a.depreciation, a.annual.depreciation,
              v.depreciation, v.annual.depreciation) })
  if ((p.annual.rou_amortization ?? 0) !== 0) {
    push({ label: `ROU Amortization (${p.alloc_pct}% allocation)`,
      ...triple(p.rou_amortization, p.annual.rou_amortization, a.rou_amortization, a.annual.rou_amortization,
                v.rou_amortization, v.annual.rou_amortization) })
  }
  push({ isSubtotal: true, label: 'Total D&A',
    ...triple(p.total_da, p.annual.total_da, a.total_da, a.annual.total_da, v.total_da, v.annual.total_da) })

  // ── EBIT ───────────────────────────────────────────────────────
  push({ spacer: true })
  push({ label: 'EBIT', isTotal: true,
    ...triple(p.ebit, p.annual.ebit, a.ebit, a.annual.ebit, v.ebit, v.annual.ebit) })

  // ── FINANCE COSTS ──────────────────────────────────────────────
  push({ spacer: true })
  push({ section: true, label: 'FINANCE COSTS' })
  push({ label: `Finance Costs (${p.rev_share_pct}% revenue share)`,
    ...triple(p.finance_costs, p.annual.finance_costs, a.finance_costs, a.annual.finance_costs,
              v.finance_costs, v.annual.finance_costs) })

  // ── EBT ────────────────────────────────────────────────────────
  push({ spacer: true })
  push({ label: 'Earnings Before Tax (EBT)', isTotal: true,
    ...triple(p.ebt, p.annual.ebt, a.ebt, a.annual.ebt, v.ebt, v.annual.ebt) })

  // ── TAX ────────────────────────────────────────────────────────
  if ((p.annual.income_tax ?? 0) !== 0 || (a.annual.income_tax ?? 0) !== 0) {
    push({ spacer: true })
    push({ section: true, label: 'INCOME TAX' })
    push({ label: `Corporate Tax (${props.corporateTaxRate}% — December)`, isTax: true,
      ...triple(p.income_tax, p.annual.income_tax, a.income_tax, a.annual.income_tax,
                v.income_tax, v.annual.income_tax) })
  }

  // ── NET INCOME ─────────────────────────────────────────────────
  push({ spacer: true })
  push({ label: 'Net Income', isTotal: true,
    ...triple(p.net_income, p.annual.net_income, a.net_income, a.annual.net_income,
              v.net_income, v.annual.net_income) })

  return rows
}

// ─────────────────────────────────────────────────────────────────
//  GROUP EXPAND HELPERS
// ─────────────────────────────────────────────────────────────────
function isGroupExpanded(bu, groupKey) {
  if (expandAll[bu]) return true
  return expandedGroups[`${bu}::${groupKey}`] ?? false
}
function toggleGroup(bu, groupKey) {
  expandedGroups[`${bu}::${groupKey}`] = !(expandedGroups[`${bu}::${groupKey}`] ?? false)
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
  if (Math.abs(n) < 0.5) return '0'
  const abs = Math.abs(n)
  const str = abs.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
  return n < 0 ? `(${str})` : str
}

function fmtM(v) {
  const n = Number(v)
  if (isNaN(n) || Math.abs(n) < 0.5) return '0'
  if (Math.abs(n) >= 1_000_000) return (n / 1_000_000).toFixed(1) + 'M'
  if (Math.abs(n) >= 1_000)     return (n / 1_000).toFixed(0) + 'K'
  return n.toFixed(0)
}

function varianceColor(v) {
  const n = Number(v || 0)
  if (Math.abs(n) < 0.5) return 'var(--fv-text-muted)'
  return n > 0 ? 'var(--fv-text-cyan)' : 'var(--zv-red, #f87171)'
}

// ─────────────────────────────────────────────────────────────────
//  PavCells — renders Plan / Actual / Variance triples for a row
// ─────────────────────────────────────────────────────────────────
const PavCells = (cellProps) => {
  const { row, granularity: gran, total = false, subtotal = false, strong = false, detail = false } = cellProps

  const baseStyle = (extra = '') =>
    `padding:${total ? '10px' : '7px'} ${gran === 'Monthly' ? '8px' : '14px'};` +
    `text-align:right;font-family:monospace;white-space:nowrap;` +
    `font-size:${total ? '13px' : (detail ? '11px' : '12px')};` +
    `font-weight:${total || strong ? 700 : (detail ? 400 : 500)};` +
    `background:${total ? 'var(--fv-bg)' : (subtotal ? 'var(--fv-bg-hover)' : (strong ? 'var(--fv-bg-hover)' : 'var(--fv-bg-card)'))};` +
    extra

  const planCell = (val, leftBorder = false) => h('td', {
    style: baseStyle(`color:${total ? 'var(--fv-gold)' : 'var(--fv-text-muted)'};${leftBorder ? 'border-left:2px solid var(--fv-border);' : ''}`),
  }, fmt(val))

  const actualCell = (val) => h('td', {
    style: baseStyle(`color:${total ? 'var(--fv-text-cyan)' : 'var(--fv-blue)'};`),
  }, fmt(val))

  const varianceCell = (val) => h('td', {
    style: baseStyle(`color:${varianceColor(val)};font-weight:${total || strong ? 800 : 600};`),
  }, fmt(val))

  if (gran === 'Monthly') {
    const cells = []
    for (let m = 0; m < 12; m++) {
      cells.push(planCell(row._planMonthly?.[m] ?? 0, true))
      cells.push(actualCell(row._actualMonthly?.[m] ?? 0))
      cells.push(varianceCell(row._varianceMonthly?.[m] ?? 0))
    }
    return cells
  }

  return [
    planCell(row._planAnnual ?? 0, true),
    actualCell(row._actualAnnual ?? 0),
    varianceCell(row._varianceAnnual ?? 0),
  ]
}

// ─────────────────────────────────────────────────────────────────
//  SummaryCard
// ─────────────────────────────────────────────────────────────────
const SummaryCard = (cardProps) => h('div', {
  style: `background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;padding:14px;border-top:3px solid ${cardProps.color};`,
}, [
  h('p', {
    style: 'font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--fv-text-muted);margin-bottom:4px;',
  }, cardProps.label),
  h('p', {
    style: `font-size:20px;font-weight:700;font-family:monospace;color:${cardProps.color};`,
  }, fmt(cardProps.value)),
])
</script>
