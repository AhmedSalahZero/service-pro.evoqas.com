<template>
  <Head title="Expense Reports" />
  <AuthenticatedLayout>
    <div class="fv-bg min-h-screen">

      <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex items-center justify-between flex-wrap gap-4">

            <div>
              <p class="fv-breadcrumb text-xs font-semibold uppercase tracking-widest mb-1">
                {{ company.name }} / Expense Analysis
              </p>
              <h1 class="text-xl font-bold fv-text-primary">Expense Reports</h1>
              <p class="fv-text-muted text-sm mt-0.5">Analyse spending across categories, items and periods</p>
            </div>

            <!-- Nav tabs -->
            <div class="flex gap-2 flex-wrap">
              <a :href="`/companies/${company.id}/expenses/dashboard`"
                class="fv-tab-link">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                Dashboard
              </a>
              <a :href="`/companies/${company.id}/expenses`"
                class="fv-tab-link">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
                Upload
              </a>
              <span class="fv-tab-link fv-tab-active">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                Reports
              </span>
              <a :href="`/companies/${company.id}/expenses/breakeven`"
                class="fv-tab-link fv-tab-link-gold">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                Breakeven
              </a>
            </div>

          </div>
        </div>
      </div>

      <!-- ── BODY: SIDEBAR + RESULTS ────────────────────────────── -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">

          <!-- ══ LEFT SIDEBAR: CONTROLS ══════════════════════════ -->
          <div class="lg:col-span-1 space-y-4">

            <!-- Report Type -->
            <div class="fv-card-bg rounded-xl p-5" style="border:1px solid var(--fv-border);">
              <p class="fv-sidebar-label mb-3">Report Type</p>
              <div class="space-y-1.5">
                <button v-for="rt in reportTypes" :key="rt.value"
                  @click="form.report_type = rt.value"
                  :class="[
                    'fv-report-type-btn w-full text-left',
                    form.report_type === rt.value ? 'fv-report-type-active' : ''
                  ]">
                  {{ rt.label }}
                </button>
              </div>
            </div>

            <!-- Date Range -->
            <div class="fv-card-bg rounded-xl p-5" style="border:1px solid var(--fv-border);">
              <p class="fv-sidebar-label mb-3">
                {{ form.report_type === 'period_comparison' ? 'Period 1' : 'Date Range' }}
              </p>
              <div class="space-y-3">
                <div>
                  <label class="fv-field-label">From</label>
                  <input type="date" v-model="form.date_from" :min="minDate" :max="maxDate" class="fv-input w-full" />
                </div>
                <div>
                  <label class="fv-field-label">To</label>
                  <input type="date" v-model="form.date_to" :min="minDate" :max="maxDate" class="fv-input w-full" />
                </div>
              </div>
            </div>

            <!-- Period 2 (Period Comparison only) -->
            <div v-if="form.report_type === 'period_comparison'"
              class="fv-card-bg rounded-xl p-5" style="border:1px solid var(--fv-border);">
              <p class="fv-sidebar-label mb-3">Period 2</p>
              <div class="space-y-3">
                <div>
                  <label class="fv-field-label">Compare From</label>
                  <input type="date" v-model="form.compare_from" :min="minDate" :max="maxDate" class="fv-input w-full" />
                </div>
                <div>
                  <label class="fv-field-label">Compare To</label>
                  <input type="date" v-model="form.compare_to" :min="minDate" :max="maxDate" class="fv-input w-full" />
                </div>
              </div>
            </div>

            <!-- Compare By (Period Comparison) -->
            <div v-if="form.report_type === 'period_comparison'"
              class="fv-card-bg rounded-xl p-5" style="border:1px solid var(--fv-border);">
              <p class="fv-sidebar-label mb-3">Compare By</p>
              <select v-model="form.compare_by" class="fv-select w-full">
                <option value="category">Expense Category</option>
                <option value="sub_category">Sub Category</option>
                <option value="item">Expense Item</option>
              </select>
            </div>

            <!-- Period Group (Trend only) -->
            <div v-if="form.report_type === 'trend'"
              class="fv-card-bg rounded-xl p-5" style="border:1px solid var(--fv-border);">
              <p class="fv-sidebar-label mb-3">Period Group</p>
              <select v-model="form.period" class="fv-select w-full">
                <option value="monthly">Monthly</option>
                <option value="quarterly">Quarterly (Q1–Q4)</option>
                <option value="semi_annually">Semi-Annually (H1–H2)</option>
                <option value="annually">Annually</option>
              </select>
            </div>

            <!-- Category Filter -->
            <div v-if="showCategoryFilter"
              class="fv-card-bg rounded-xl p-5" style="border:1px solid var(--fv-border);">
              <p class="fv-sidebar-label mb-3">Filter by Category</p>
              <select v-model="form.category" class="fv-select w-full">
                <option value="">All Categories</option>
                <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
              </select>
            </div>

            <!-- Run Report -->
            <button @click="runReport" :disabled="loading"
              class="fv-btn-run w-full flex items-center justify-center gap-2 disabled:opacity-40 disabled:cursor-not-allowed">
              <svg v-if="loading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
              </svg>
              {{ loading ? 'Running...' : 'Run Report' }}
            </button>

          </div>

          <!-- ══ RIGHT: RESULTS ════════════════════════════════════ -->
          <div class="lg:col-span-3">

            <!-- Empty state -->
            <div v-if="!result"
              class="fv-card-bg rounded-xl p-16 text-center"
              style="border:2px dashed var(--fv-border);">
              <div class="fv-empty-icon mx-auto mb-4">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
              </div>
              <p class="fv-text-muted text-sm">Select a report type and click <span class="fv-text-primary font-semibold">Run Report</span></p>
            </div>

            <!-- Results panel -->
            <div v-else class="space-y-4">

              <!-- Result header -->
              <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                  <h2 class="text-base font-bold fv-text-primary">{{ currentReportLabel }}</h2>
                  <p class="fv-text-muted text-xs mt-0.5">
                    {{ form.date_from }} → {{ form.date_to }} ·
                    Total Expense:
                    <span class="fv-text-primary font-semibold">{{ fmt(totalExpense) }}</span>
                    <template v-if="totalRevenue > 0">
                      · Revenue: <span class="fv-text-primary font-semibold">{{ fmt(totalRevenue) }}</span>
                    </template>
                  </p>
                </div>
                <button @click="exportReport" class="fv-btn-export flex items-center gap-2">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                  </svg>
                  Export Excel
                </button>
              </div>

              <!-- ── Category Breakdown ────────────────────────── -->
              <div v-if="form.report_type === 'category_breakdown'" class="space-y-4">

                <div class="rounded-xl overflow-hidden" style="border:1px solid var(--fv-border);">
                  <table class="w-full text-sm">
                    <thead>
                      <tr class="fv-thead">
                        <th class="fv-th text-left">Category</th>
                        <th class="fv-th text-right">Total Amount</th>
                        <th class="fv-th text-right">% of Expense</th>
                        <th class="fv-th text-right">% of Revenue</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(row, i) in result" :key="i" class="fv-table-row">
                        <td class="fv-td font-semibold fv-text-primary">{{ row.category }}</td>
                        <td class="fv-td text-right fv-text-primary">{{ fmt(row.total) }}</td>
                        <td class="fv-td text-right">
                          <div class="flex items-center justify-end gap-2">
                            <div class="w-16 rounded-full h-1.5" style="background:var(--fv-border);">
                              <div class="fv-bar-fill h-1.5 rounded-full"
                                :style="`width:${Math.min(row.pct_of_expense,100)}%`"></div>
                            </div>
                            <span class="fv-text-primary w-12 text-right">{{ row.pct_of_expense }}%</span>
                          </div>
                        </td>
                        <td class="fv-td text-right fv-text-muted">{{ row.pct_of_revenue }}%</td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <!-- Horizontal bar chart -->
                <div class="fv-card-bg rounded-xl p-5" style="border:1px solid var(--fv-border);">
                  <p class="fv-section-label mb-4">Category Breakdown Chart</p>
                  <div class="space-y-3">
                    <div v-for="row in result" :key="row.category" class="flex items-center gap-3">
                      <div class="w-36 text-xs fv-text-muted truncate text-right">{{ row.category }}</div>
                      <div class="flex-1 rounded-full h-5 relative" style="background:var(--fv-bg);">
                        <div class="fv-bar-fill h-5 rounded-full flex items-center pl-2"
                          :style="`width:${Math.max(row.pct_of_expense, 2)}%`">
                          <span class="text-xs font-semibold whitespace-nowrap" style="color:#FAEEDA;">{{ fmt(row.total) }}</span>
                        </div>
                      </div>
                      <div class="w-12 text-xs fv-text-muted text-right">{{ row.pct_of_expense }}%</div>
                    </div>
                  </div>
                </div>

              </div>

              <!-- ── Sub-Category Breakdown ─────────────────────── -->
              <div v-if="form.report_type === 'subcategory_breakdown'"
                class="rounded-xl overflow-hidden" style="border:1px solid var(--fv-border);">
                <table class="w-full text-sm">
                  <thead>
                    <tr class="fv-thead">
                      <th class="fv-th text-left">Category</th>
                      <th class="fv-th text-left">Sub Category</th>
                      <th class="fv-th text-right">Total</th>
                      <th class="fv-th text-right">% Expense</th>
                      <th class="fv-th text-right">% Revenue</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, i) in result" :key="i" class="fv-table-row">
                      <td class="fv-td fv-text-muted text-xs">{{ row.category }}</td>
                      <td class="fv-td font-semibold fv-text-primary">{{ row.sub_category }}</td>
                      <td class="fv-td text-right fv-text-primary">{{ fmt(row.total) }}</td>
                      <td class="fv-td text-right fv-text-muted">{{ row.pct_of_expense }}%</td>
                      <td class="fv-td text-right fv-text-muted">{{ row.pct_of_revenue }}%</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- ── Item Breakdown ─────────────────────────────── -->
              <div v-if="form.report_type === 'item_breakdown'"
                class="rounded-xl overflow-hidden" style="border:1px solid var(--fv-border);">
                <table class="w-full text-sm">
                  <thead>
                    <tr class="fv-thead">
                      <th class="fv-th text-left">Category</th>
                      <th class="fv-th text-left">Expense Item</th>
                      <th class="fv-th text-right">Total</th>
                      <th class="fv-th text-right">% Expense</th>
                      <th class="fv-th text-right">% Revenue</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, i) in result" :key="i" class="fv-table-row">
                      <td class="fv-td fv-text-muted text-xs">{{ row.category }}</td>
                      <td class="fv-td font-semibold fv-text-primary">{{ row.item }}</td>
                      <td class="fv-td text-right fv-text-primary">{{ fmt(row.total) }}</td>
                      <td class="fv-td text-right fv-text-muted">{{ row.pct_of_expense }}%</td>
                      <td class="fv-td text-right fv-text-muted">{{ row.pct_of_revenue }}%</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- ── Trend Analysis ─────────────────────────────── -->
              <div v-if="form.report_type === 'trend'"
                class="rounded-xl overflow-x-auto" style="border:1px solid var(--fv-border);">
                <table class="text-sm border-collapse" style="min-width:max-content; width:100%;">
                  <thead>
                    <tr class="fv-thead">
                      <th class="fv-th text-left sticky left-0 z-10 min-w-[220px]"
                        style="background:var(--fv-bg);">
                        Category / Item
                      </th>
                      <th v-for="m in result.months" :key="m"
                        class="fv-th text-center min-w-[130px] whitespace-nowrap">
                        {{ formatPeriod(m) }}
                      </th>
                      <th class="fv-th text-right min-w-[100px]">Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    <template v-for="cat in result.rows" :key="cat.category">

                      <!-- Category row (collapsible) -->
                      <tr class="fv-cat-row cursor-pointer" @click="toggleCat(cat.category)">
                        <td class="fv-td sticky left-0 z-10" style="background:rgba(20,144,168,0.06);">
                          <div class="flex items-center gap-2">
                            <svg class="w-3 h-3 transition-transform flex-shrink-0"
                              style="color:var(--zv-cyan, #48C4D8);"
                              :class="expandedCats.has(cat.category) ? 'rotate-90' : ''"
                              fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                            <span class="fv-text-primary font-semibold text-xs">{{ cat.category }}</span>
                          </div>
                        </td>
                        <td v-for="(m, mi) in result.months" :key="m" class="fv-td text-center">
                          <div class="fv-text-primary text-xs font-semibold">{{ fmt(cat.months[m] || 0) }}</div>
                          <div class="text-xs mt-0.5"
                            :class="getCatGR(cat, result.months, mi) >= 0 ? 'fv-gr-up' : 'fv-gr-down'">
                            <template v-if="mi > 0">
                              [GR {{ getCatGR(cat, result.months, mi) >= 0 ? '+' : '' }}{{ getCatGR(cat, result.months, mi) }}%]
                            </template>
                            <template v-else><span class="fv-text-muted">—</span></template>
                          </div>
                        </td>
                        <td class="fv-td text-right fv-text-primary font-bold text-xs">{{ fmt(cat.total) }}</td>
                      </tr>

                      <!-- Item rows (expanded) -->
                      <template v-if="expandedCats.has(cat.category)">
                        <tr v-for="item in cat.items" :key="item.item" class="fv-item-row">
                          <td class="fv-td pl-10 sticky left-0 z-10 fv-text-muted text-xs"
                            style="background:var(--fv-bg-card);">
                            {{ item.item }}
                          </td>
                          <td v-for="(m, mi) in result.months" :key="m" class="fv-td text-center">
                            <div class="fv-text-muted text-xs">{{ item.months[m] > 0 ? fmt(item.months[m]) : '—' }}</div>
                            <div v-if="item.months[m] > 0 && mi > 0" class="text-xs mt-0.5"
                              :class="getItemGR(item, result.months, mi) >= 0 ? 'fv-gr-up' : 'fv-gr-down'">
                              [{{ getItemGR(item, result.months, mi) >= 0 ? '+' : '' }}{{ getItemGR(item, result.months, mi) }}%]
                            </div>
                          </td>
                          <td class="fv-td text-right fv-text-muted text-xs font-semibold">{{ fmt(item.total) }}</td>
                        </tr>
                      </template>

                    </template>
                  </tbody>
                </table>
              </div>

              <!-- ── Period Comparison ──────────────────────────── -->
              <div v-if="form.report_type === 'period_comparison' && result?.type === 'period_comparison'"
                class="space-y-4">

                <div class="rounded-xl overflow-hidden" style="border:1px solid var(--fv-border);">
                  <table class="w-full text-sm">
                    <thead>
                      <tr class="fv-thead">
                        <th class="fv-th text-left">{{ compareByLabel }}</th>
                        <th class="fv-th text-right">
                          Period 1<br>
                          <span class="font-normal fv-text-muted text-xs">{{ result.period1.from }} → {{ result.period1.to }}</span>
                        </th>
                        <th class="fv-th text-right">
                          Period 2<br>
                          <span class="font-normal fv-text-muted text-xs">{{ result.period2.from }} → {{ result.period2.to }}</span>
                        </th>
                        <th class="fv-th text-right">Change %</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(row, i) in result.rows" :key="row.label" class="fv-table-row">
                        <td class="fv-td font-semibold fv-text-primary">{{ row.label }}</td>
                        <td class="fv-td text-right fv-text-muted">{{ fmt(row.period1) }}</td>
                        <td class="fv-td text-right fv-text-muted">{{ fmt(row.period2) }}</td>
                        <td class="fv-td text-right">
                          <span v-if="row.change !== null"
                            :class="row.change >= 0 ? 'fv-change-up' : 'fv-change-down'"
                            class="font-semibold">
                            {{ row.change >= 0 ? '+' : '' }}{{ row.change }}%
                          </span>
                          <span v-else class="fv-text-muted">N/A</span>
                        </td>
                      </tr>
                    </tbody>
                    <tfoot>
                      <tr style="border-top:2px solid var(--fv-border); background:var(--fv-bg-hover);">
                        <td class="fv-td fv-text-primary font-bold">Total</td>
                        <td class="fv-td text-right fv-text-primary font-bold">{{ fmt(result.rows.reduce((s,r) => s + r.period1, 0)) }}</td>
                        <td class="fv-td text-right fv-text-primary font-bold">{{ fmt(result.rows.reduce((s,r) => s + r.period2, 0)) }}</td>
                        <td class="fv-td text-right">
                          <span :class="periodTotalChange >= 0 ? 'fv-change-up' : 'fv-change-down'" class="font-bold">
                            {{ periodTotalChange >= 0 ? '+' : '' }}{{ periodTotalChange }}%
                          </span>
                        </td>
                      </tr>
                    </tfoot>
                  </table>
                </div>

                <!-- Grouped Bar Chart -->
                <div class="fv-card-bg rounded-xl p-5" style="border:1px solid var(--fv-border);">
                  <p class="fv-section-label mb-4">Period Comparison Chart</p>
                  <div style="height:360px;">
                    <canvas ref="chartCanvas"></canvas>
                  </div>
                </div>

              </div>

              <!-- ── Min / Avg / Max & Outliers ────────────────── -->
              <div v-if="form.report_type === 'min_avg_max'"
                class="rounded-xl overflow-hidden" style="border:1px solid var(--fv-border);">
                <table class="w-full text-sm">
                  <thead>
                    <tr class="fv-thead">
                      <th class="fv-th text-left">Category</th>
                      <th class="fv-th text-left">Expense Item</th>
                      <th class="fv-th text-right">Min (Monthly)</th>
                      <th class="fv-th text-right">Average</th>
                      <th class="fv-th text-right">Max (Monthly)</th>
                      <th class="fv-th text-center">Outliers</th>
                    </tr>
                  </thead>
                  <tbody>
                    <template v-for="(row, i) in result" :key="i">
                      <tr class="fv-table-row cursor-pointer" @click="toggleOutlier(i)">
                        <td class="fv-td fv-text-muted text-xs">{{ row.category }}</td>
                        <td class="fv-td font-semibold fv-text-primary">{{ row.item }}</td>
                        <td class="fv-td text-right" style="color:var(--zv-cyan, #48C4D8);">{{ fmt(row.min) }}</td>
                        <td class="fv-td text-right fv-text-primary font-semibold">{{ fmt(row.avg) }}</td>
                        <td class="fv-td text-right" style="color:var(--zv-red, #f87171);">{{ fmt(row.max) }}</td>
                        <td class="fv-td text-center w-28">
                          <span v-if="row.outlier_count > 0" class="fv-outlier-badge">
                            {{ row.outlier_count }} outlier{{ row.outlier_count > 1 ? 's' : '' }}
                          </span>
                          <span v-else class="fv-text-muted text-xs">—</span>
                        </td>
                      </tr>
                      <!-- Outlier detail row -->
                      <tr v-if="expandedOutliers.has(i) && row.outlier_count > 0"
                        style="background:var(--fv-bg-card);">
                        <td colspan="6" class="px-10 pb-3 pt-1">
                          <div class="flex flex-wrap gap-2">
                            <span v-for="o in row.outlier_months" :key="o.month"
                              class="fv-outlier-pill">
                              {{ formatMonth(o.month) }}: {{ fmt(o.value) }}
                            </span>
                          </div>
                        </td>
                      </tr>
                    </template>
                  </tbody>
                </table>
              </div>

            </div>
          </div>
          <!-- end results -->

        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:    Object,
  minDate:    String,
  maxDate:    String,
  categories: Array,
})

const reportTypes = [
  { value: 'category_breakdown',    label: 'Category Breakdown' },
  { value: 'subcategory_breakdown', label: 'Sub-Category Breakdown' },
  { value: 'item_breakdown',        label: 'Item Breakdown' },
  { value: 'trend',                 label: 'Trend Analysis' },
  { value: 'period_comparison',     label: 'Period Comparison' },
  { value: 'min_avg_max',           label: 'Min / Avg / Max & Outliers' },
]

const form = ref({
  report_type:  'category_breakdown',
  date_from:    props.minDate ?? '',
  date_to:      props.maxDate ?? '',
  category:     '',
  compare_from: '',
  compare_to:   '',
  compare_by:   'category',
  period:       'monthly',
})

const loading          = ref(false)
const result           = ref(null)
const totalExpense     = ref(0)
const totalRevenue     = ref(0)
const expandedCats     = ref(new Set())
const expandedOutliers = ref(new Set())
const chartCanvas      = ref(null)
let Chart              = null
let chartInst          = null

const showCategoryFilter = computed(() =>
  ['item_breakdown', 'trend', 'min_avg_max'].includes(form.value.report_type)
)

const currentReportLabel = computed(() =>
  reportTypes.find(r => r.value === form.value.report_type)?.label ?? ''
)

const compareByLabel = computed(() => ({
  category:     'Expense Category',
  sub_category: 'Sub Category',
  item:         'Expense Item',
})[form.value.compare_by] ?? 'Label')

const periodTotalChange = computed(() => {
  if (!result.value?.rows) return 0
  const t1 = result.value.rows.reduce((s, r) => s + (r.period1 ?? 0), 0)
  const t2 = result.value.rows.reduce((s, r) => s + (r.period2 ?? 0), 0)
  return t1 > 0 ? Math.round((t2 - t1) / t1 * 1000) / 10 : 0
})

function getCatGR(cat, months, mi) {
  if (mi === 0) return 0
  const prev = cat.months[months[mi - 1]] || 0
  const curr = cat.months[months[mi]] || 0
  if (prev === 0) return 0
  return Math.round((curr - prev) / prev * 1000) / 10
}

function getItemGR(item, months, mi) {
  if (mi === 0) return 0
  const prev = item.months[months[mi - 1]] || 0
  const curr = item.months[months[mi]] || 0
  if (prev === 0) return 0
  return Math.round((curr - prev) / prev * 1000) / 10
}

async function loadChartJs() {
  if (Chart) return
  await new Promise((resolve, reject) => {
    if (window.Chart) { Chart = window.Chart; resolve(); return }
    const s = document.createElement('script')
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'
    s.onload = () => { Chart = window.Chart; resolve() }
    s.onerror = reject
    document.head.appendChild(s)
  })
}

watch(result, async (val) => {
  if (!val) { if (chartInst) { chartInst.destroy(); chartInst = null }; return }
  if (form.value.report_type !== 'period_comparison') return
  await nextTick()
  await loadChartJs()
  await nextTick()
  renderComparisonChart(val)
})

function renderComparisonChart(data) {
  if (chartInst) { chartInst.destroy(); chartInst = null }
  if (!chartCanvas.value) return
  const ctx  = chartCanvas.value.getContext('2d')
  const rows = data.rows.slice(0, 20)

  function alpha(hex, a) {
    const r = parseInt(hex.slice(1,3),16), g = parseInt(hex.slice(3,5),16), b = parseInt(hex.slice(5,7),16)
    return `rgba(${r},${g},${b},${a})`
  }

  chartInst = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: rows.map(r => r.label),
      datasets: [
        {
          label: `Period 1 (${data.period1.from} → ${data.period1.to})`,
          data: rows.map(r => r.period1),
          backgroundColor: alpha('#1490A8', 0.70),
          borderColor: '#1490A8',
          borderWidth: 1,
          borderRadius: 3,
        },
        {
          label: `Period 2 (${data.period2.from} → ${data.period2.to})`,
          data: rows.map(r => r.period2),
          backgroundColor: alpha('#BA7517', 0.70),
          borderColor: '#BA7517',
          borderWidth: 1,
          borderRadius: 3,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: '#6B96B8', font: { size: 11 } } },
        tooltip: {
          callbacks: {
            label: ctx => ' ' + ctx.dataset.label.split('(')[0].trim() + ': ' +
              Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 }),
          },
        },
      },
      scales: {
        x: { ticks: { color: '#6B96B8', font: { size: 10 } }, grid: { color: '#1B3558' } },
        y: {
          ticks: {
            color: '#6B96B8', font: { size: 10 },
            callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }),
          },
          grid: { color: '#1B3558' },
        },
      },
    },
  })
}

async function runReport() {
  loading.value = true
  expandedCats.value = new Set()
  expandedOutliers.value = new Set()
  result.value = null
  try {
    const res = await axios.post(`/companies/${props.company.id}/expenses/reports/run`, form.value)
    result.value       = res.data.result
    totalExpense.value = res.data.total_expense
    totalRevenue.value = res.data.total_revenue
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
}

function toggleCat(cat) {
  const s = new Set(expandedCats.value)
  s.has(cat) ? s.delete(cat) : s.add(cat)
  expandedCats.value = s
}

function toggleOutlier(i) {
  const s = new Set(expandedOutliers.value)
  s.has(i) ? s.delete(i) : s.add(i)
  expandedOutliers.value = s
}

async function exportReport() {
  const params = new URLSearchParams({ ...form.value })
  window.location.href = `/companies/${props.company.id}/expenses/export-report?${params}`
}

function fmt(val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function formatMonth(m) {
  if (!m) return ''
  const [y, mo] = m.split('-')
  const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return months[parseInt(mo) - 1] + ' ' + y
}

function formatPeriod(p) {
  if (!p) return ''
  if (/^\d{4}-\d{2}$/.test(p)) return formatMonth(p)
  return p
}
</script>

<style scoped>
/* ═══════════════════════════════════════════════════════════════════
   ZAVERO SERVICE PRO — Expense Reports Page
   All colors via --fv- CSS variables from app.css
═══════════════════════════════════════════════════════════════════ */

/* ── Breadcrumb ────────────────────────────────────────────────── */
.fv-breadcrumb { color: var(--fv-gold); }

/* ── Nav tabs ──────────────────────────────────────────────────── */
.fv-tab-link {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 7px 14px; border-radius: 0.6rem;
  font-size: 0.8125rem; font-weight: 500;
  color: var(--fv-text-muted);
  border: 1px solid var(--fv-border);
  background: var(--fv-bg-card);
  text-decoration: none;
  transition: all 0.15s ease;
}
.fv-tab-link:hover {
  color: var(--zv-cyan, #48C4D8);
  border-color: rgba(20,144,168,0.35);
}
.fv-tab-active {
  color: var(--zv-cyan, #48C4D8) !important;
  border-color: rgba(20,144,168,0.4) !important;
  background: rgba(20,144,168,0.08) !important;
}
.fv-tab-link-gold {
  color: #75fac3 !important;
  border-color: var(--fv-gold-border) !important;
  background: var(--fv-gold-dim) !important;
}
.fv-tab-link-gold:hover { border-color: var(--fv-gold) !important; }

/* ── Sidebar labels ────────────────────────────────────────────── */
.fv-sidebar-label {
  font-size: 0.65rem; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.1em;
  color: var(--fv-gold);
}

/* ── Report type buttons ───────────────────────────────────────── */
.fv-report-type-btn {
  padding: 9px 14px; border-radius: 0.55rem;
  font-size: 0.8125rem;
  color: var(--fv-text-muted);
  background: var(--fv-bg);
  border: 1px solid var(--fv-border);
  cursor: pointer; transition: all 0.15s ease;
}
.fv-report-type-btn:hover {
  color: var(--zv-cyan, #48C4D8);
  border-color: rgba(20,144,168,0.35);
}
.fv-report-type-active {
  color: var(--zv-cyan, #48C4D8) !important;
  background: rgba(20,144,168,0.08) !important;
  border-color: rgba(20,144,168,0.4) !important;
  font-weight: 600;
}

/* ── Form fields ───────────────────────────────────────────────── */
.fv-field-label {
  display: block;
  font-size: 0.65rem; font-weight: 700;
  letter-spacing: 0.07em; text-transform: uppercase;
  color: var(--fv-text-muted);
  margin-bottom: 0.35rem;
}
.fv-input,
.fv-select {
  background-color: var(--fv-bg-input);
  border: 1px solid var(--fv-border);
  color: var(--fv-text-primary);
  border-radius: 0.55rem;
  padding: 0.55rem 0.875rem;
  font-size: 0.8125rem;
  transition: border-color 0.15s ease;
  appearance: auto;
}
.fv-input:focus,
.fv-select:focus {
  outline: none;
  border-color: var(--fv-border-focus);
}

/* ── Run Report button ─────────────────────────────────────────── */
.fv-btn-run {
  padding: 11px 20px; border-radius: 0.65rem;
  font-size: 0.875rem; font-weight: 700;
  background: var(--fv-gold);
  border: 1px solid var(--fv-gold-border);
  color: #FAEEDA;
  cursor: pointer; transition: all 0.15s ease;
}
.fv-btn-run:hover:not(:disabled) { background: var(--fv-gold-hover); }

/* ── Export button ─────────────────────────────────────────────── */
.fv-btn-export {
  display: inline-flex; align-items: center; gap: 7px;
  padding: 7px 16px; border-radius: 0.6rem;
  font-size: 0.8125rem; font-weight: 600;
  background: rgba(20,144,168,0.10);
  border: 1px solid rgba(20,144,168,0.28);
  color: var(--zv-cyan, #48C4D8);
  cursor: pointer; transition: all 0.15s ease;
}
.fv-btn-export:hover {
  background: rgba(20,144,168,0.18);
  border-color: var(--zv-teal, #1490A8);
}

/* ── Empty state icon ──────────────────────────────────────────── */
.fv-empty-icon {
  width: 3.25rem; height: 3.25rem; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  background: var(--fv-blue-dim);
  border: 1px solid var(--fv-blue-border);
  color: var(--zv-cyan, #48C4D8);
}

/* ── Section label (within result cards) ──────────────────────── */
.fv-section-label {
  font-size: 0.65rem; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.1em;
  color: var(--fv-gold);
}

/* ── Tables ────────────────────────────────────────────────────── */
.fv-thead {
  background: var(--fv-bg);
  border-bottom: 1px solid var(--fv-border);
}
.fv-th {
  padding: 10px 20px;
  font-size: 0.65rem; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.09em;
  color: var(--fv-text-muted);
}
.fv-td {
  padding: 11px 20px;
  font-size: 0.875rem;
}
.fv-table-row {
  border-bottom: 1px solid var(--fv-bg);
  background: var(--fv-bg-card);
  transition: background 0.12s ease;
}
.fv-table-row:last-child { border-bottom: none; }
.fv-table-row:hover { background: var(--fv-bg-hover); }

/* Category row in trend */
.fv-cat-row {
  border-bottom: 1px solid var(--fv-border);
  background: rgba(20,144,168,0.06);
  transition: background 0.12s ease;
}
.fv-cat-row:hover { background: rgba(20,144,168,0.11); }

/* Item row in trend */
.fv-item-row {
  border-bottom: 1px solid var(--fv-bg);
  background: var(--fv-bg-card);
  transition: background 0.12s ease;
}
.fv-item-row:hover { background: var(--fv-bg-hover); }

/* ── Bar fill ──────────────────────────────────────────────────── */
.fv-bar-fill { background: linear-gradient(90deg, var(--zv-teal, #1490A8), var(--zv-cyan, #48C4D8)); }

/* ── GR% helpers ───────────────────────────────────────────────── */
/* For expenses: going UP is bad (red), going DOWN is good (teal) */
.fv-gr-up   { color: var(--zv-red, #f87171); }
.fv-gr-down { color: var(--zv-cyan, #48C4D8); }

/* Change % in period comparison — same convention */
.fv-change-up   { color: var(--zv-red, #f87171); }
.fv-change-down { color: var(--zv-cyan, #48C4D8); }

/* ── Outlier badge ─────────────────────────────────────────────── */
.fv-outlier-badge {
  display: inline-flex; align-items: center;
  padding: 3px 10px; border-radius: 9999px;
  font-size: 0.65rem; font-weight: 700;
  white-space: nowrap;
  background: var(--fv-gold-dim);
  border: 1px solid var(--fv-gold-border);
  color: var(--zv-amber, #FAC775);
}
.fv-outlier-pill {
  display: inline-flex; align-items: center;
  padding: 3px 10px; border-radius: 9999px;
  font-size: 0.7rem;
  background: rgba(186,117,23,0.08);
  border: 1px solid var(--fv-gold-border);
  color: var(--zv-amber, #FAC775);
}
</style>