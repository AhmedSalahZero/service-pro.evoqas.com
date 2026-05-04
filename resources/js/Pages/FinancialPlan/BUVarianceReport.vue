<template>
  <Head :title="`BU Variance — ${plan.name}`" />
  <AuthenticatedLayout>
    <PlanNav v-bind="planNav" />

    <div style="min-height:100vh;background:var(--fv-bg);color:var(--fv-text-primary);">
      <div style="background:var(--fv-bg-header);border-bottom:1px solid var(--fv-border);">
        <div class="max-w-full mx-auto px-6 py-5">
          <a :href="`/companies/${company.id}/plans/${plan.id}/results`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--fv-text-muted);text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='var(--fv-text-primary)'"
            onmouseout="this.style.color='var(--fv-text-muted)'">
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
                  Actual − Plan by Business Unit
                </span>
              </div>
              <p style="color:var(--fv-text-muted);font-size:13px;margin-top:4px;">
                {{ company.name }} · {{ plan.name }} · {{ plan.plan_year }} · {{ plan.study_currency }}
              </p>
              <p style="font-size:12px;margin-top:2px;color:var(--fv-text-muted);">
                Variance is distributed using saved allocation percentages from each expense row and month.
              </p>
            </div>

            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <div style="display:flex;background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:8px;overflow:hidden;">
                <button v-for="g in ['Monthly','Annual']" :key="g"
                  @click="granularity = g"
                  :style="`padding:7px 18px;font-size:12px;font-weight:600;border:none;cursor:pointer;transition:all .15s;
                    background:${granularity===g?'var(--fv-blue)':'transparent'};
                    color:${granularity===g?'#fff':'var(--fv-text-muted)'};`">
                  {{ g }}
                </button>
              </div>
              <a :href="`/companies/${company.id}/plans/${plan.id}/variance`"
                style="display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:8px;
                       background:var(--fv-gold-dim);color:var(--fv-gold);border:1px solid var(--fv-gold-border);
                       font-size:13px;font-weight:600;text-decoration:none;">
                📉 Standard Variance
              </a>
            </div>
          </div>
        </div>
      </div>

      <div class="max-w-full px-6 py-6">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px;margin-bottom:24px;">
          <SummaryCard label="Total Budget" :value="report.summary.budget" color="var(--fv-gold)" />
          <SummaryCard label="Total Actual" :value="report.summary.actual" color="var(--fv-text-cyan)" />
          <SummaryCard label="Total Variance" :value="report.summary.variance" :color="varianceColor(report.summary.variance)" />
        </div>

        <div v-if="report.business_units.length === 0"
          style="background:rgba(186,117,23,.12);border:1px solid var(--fv-gold-border);color:var(--fv-gold);
                 border-radius:10px;padding:14px 18px;font-size:13px;">
          No business units are available for this company. Add business unit names in Company Settings, then save allocations.
        </div>

        <div v-else
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:12px;overflow:hidden;">
          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Revenue and Expense Variance by Business Unit</p>
            <p style="font-size:12px;color:var(--fv-text-cyan);margin-top:2px;">
              {{ granularity }} view · unallocated rows show 0 in BU columns until allocations are saved
            </p>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity === 'Monthly' ? 'min-width:2600px' : 'min-width:1100px'">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;width:280px;min-width:280px;
                             text-transform:uppercase;letter-spacing:.05em;">
                    Financial Row
                  </th>
                  <template v-if="granularity === 'Monthly'">
                    <th v-for="month in report.months" :key="month.date" :colspan="3 + report.business_units.length"
                      style="text-align:center;font-size:12px;font-weight:700;padding:9px 6px;
                             color:var(--fv-gold);border-left:2px solid var(--fv-border);">
                      {{ month.label }}
                    </th>
                  </template>
                  <template v-else>
                    <th style="text-align:right;font-size:12px;font-weight:700;padding:9px 16px;color:var(--fv-gold);border-left:2px solid var(--fv-border);">Budget</th>
                    <th style="text-align:right;font-size:12px;font-weight:700;padding:9px 16px;color:var(--fv-gold);">Actual</th>
                    <th style="text-align:right;font-size:12px;font-weight:700;padding:9px 16px;color:var(--fv-gold);">Variance</th>
                    <th v-for="bu in report.business_units" :key="bu.id"
                      style="text-align:right;font-size:12px;font-weight:700;padding:9px 16px;color:var(--fv-gold);">
                      {{ bu.name }}
                    </th>
                  </template>
                </tr>
                <tr v-if="granularity === 'Monthly'" style="background:var(--fv-bg-hover);">
                  <th style="position:sticky;left:0;background:var(--fv-bg-hover);z-index:10;padding:5px 20px;"></th>
                  <template v-for="month in report.months" :key="month.date">
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 6px;border-left:2px solid var(--fv-border);">Budget</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 6px;">Actual</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 6px;">Variance</th>
                    <th v-for="bu in report.business_units" :key="`${month.date}-${bu.id}`"
                      style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 6px;">
                      {{ bu.name }}
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="section in report.sections" :key="section.key">
                  <tr style="background:var(--fv-bg);">
                    <td :colspan="tableColspan"
                      style="padding:9px 20px;font-size:11px;font-weight:800;color:var(--fv-text-cyan);
                             text-transform:uppercase;letter-spacing:.1em;">
                      {{ section.label }}
                    </td>
                  </tr>

                  <tr v-for="row in section.rows" :key="row.row_id" style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:9px 20px;font-size:12px;font-weight:600;color:var(--fv-text-primary);
                               position:sticky;left:0;background:var(--fv-bg-card);z-index:5;">
                      {{ row.label }}
                      <span style="display:block;font-size:10px;color:var(--fv-text-muted);font-weight:500;margin-top:2px;">
                        {{ row.cost_center }}
                      </span>
                    </td>

                    <template v-if="granularity === 'Monthly'">
                      <template v-for="month in row.monthly" :key="month.month">
                        <td :style="cellStyle(true)">{{ fmt(month.budget) }}</td>
                        <td :style="cellStyle()">{{ fmt(month.actual) }}</td>
                        <td :style="[cellStyle(), `color:${varianceColor(month.variance)};`]">{{ fmt(month.variance) }}</td>
                        <td v-for="bu in report.business_units" :key="`${month.month}-${bu.id}`"
                          :style="[cellStyle(), `color:${varianceColor(month.bu_variance[bu.id] ?? 0)};`]">
                          {{ fmt(month.bu_variance[bu.id] ?? 0) }}
                        </td>
                      </template>
                    </template>

                    <template v-else>
                      <td :style="cellStyle(true)">{{ fmt(row.annual.budget) }}</td>
                      <td :style="cellStyle()">{{ fmt(row.annual.actual) }}</td>
                      <td :style="[cellStyle(), `color:${varianceColor(row.annual.variance)};`]">{{ fmt(row.annual.variance) }}</td>
                      <td v-for="bu in report.business_units" :key="bu.id"
                        :style="[cellStyle(), `color:${varianceColor(row.annual.bu_variance[bu.id] ?? 0)};`]">
                        {{ fmt(row.annual.bu_variance[bu.id] ?? 0) }}
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
              <tfoot>
                <tr style="background:rgba(186,117,23,.08);border-top:2px solid var(--fv-gold);">
                  <td style="padding:11px 20px;font-size:13px;font-weight:800;color:var(--fv-gold);
                             position:sticky;left:0;background:rgba(186,117,23,.08);z-index:6;">
                    TOTAL
                  </td>
                  <template v-if="granularity === 'Annual'">
                    <td :style="totalCellStyle">{{ fmt(report.summary.budget) }}</td>
                    <td :style="totalCellStyle">{{ fmt(report.summary.actual) }}</td>
                    <td :style="[totalCellStyle, `color:${varianceColor(report.summary.variance)};`]">{{ fmt(report.summary.variance) }}</td>
                    <td v-for="bu in report.business_units" :key="bu.id"
                      :style="[totalCellStyle, `color:${varianceColor(report.summary.bu_variance[bu.id] ?? 0)};`]">
                      {{ fmt(report.summary.bu_variance[bu.id] ?? 0) }}
                    </td>
                  </template>
                  <template v-else>
                    <td :colspan="report.months.length * (3 + report.business_units.length)"
                      style="padding:11px 20px;font-size:12px;color:var(--fv-text-muted);text-align:left;">
                      Switch to Annual view for report totals.
                    </td>
                  </template>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { computed, ref, h } from 'vue'
import { Head } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

const props = defineProps({
  company: Object,
  plan: Object,
  report: Object,
  planNav: Object,
})

const granularity = ref('Annual')

const tableColspan = computed(() => {
  if (granularity.value === 'Monthly') {
    return 1 + (props.report.months.length * (3 + props.report.business_units.length))
  }

  return 4 + props.report.business_units.length
})

function fmt(value) {
  const number = Number(value || 0)
  if (number === 0) return '0'
  const formatted = Math.abs(number).toLocaleString('en-US', { maximumFractionDigits: 0 })
  return number < 0 ? `(${formatted})` : formatted
}

function varianceColor(value) {
  const number = Number(value || 0)
  if (number > 0) return 'var(--fv-text-cyan)'
  if (number < 0) return '#f87171'
  return 'var(--fv-text-muted)'
}

function cellStyle(hasLeftBorder = false) {
  return `padding:8px 10px;text-align:right;font-size:11px;font-weight:600;font-family:monospace;white-space:nowrap;${hasLeftBorder ? 'border-left:2px solid var(--fv-border);' : ''}`
}

const totalCellStyle = 'padding:11px 16px;text-align:right;font-size:12px;font-weight:800;font-family:monospace;color:var(--fv-gold);white-space:nowrap;'

const SummaryCard = (props) => h('div', {
  style: `background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;padding:14px;border-top:3px solid ${props.color};`,
}, [
  h('p', {
    style: 'font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--fv-text-muted);margin-bottom:4px;',
  }, props.label),
  h('p', {
    style: `font-size:20px;font-weight:700;font-family:monospace;color:${props.color};`,
  }, fmt(props.value)),
])
</script>
