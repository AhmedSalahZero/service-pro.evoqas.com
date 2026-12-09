<template>
  <Head :title="`Sales Dashboard — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background-color: var(--fv-bg); color: var(--fv-text-primary);">

      <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
      <div style="background-color: var(--fv-bg-header); border-bottom: 1px solid var(--fv-border);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">

          <!-- Back link -->
          <Link :href="`/companies/${company.id}`"
            class="inline-flex items-center gap-1.5 text-xs font-medium mb-3 transition-colors"
            style="color: var(--fv-text-muted);"
            onmouseover="this.style.color='var(--fv-text-primary)'"
            onmouseout="this.style.color='var(--fv-text-muted)'">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
            Back to {{ company.name }}
          </Link>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <!-- Gold breadcrumb -->
              <p class="text-xs font-semibold uppercase tracking-widest mb-0.5" style="color: var(--fv-gold);">
                {{ company.name }} · Sales Analysis
              </p>
              <h1 class="text-xl font-bold" style="color: var(--fv-text-primary);">Sales Dashboard</h1>
              <p class="text-xs mt-0.5 mb-3" style="color: var(--fv-text-muted);">Real-time sales intelligence</p>

              <!-- Date range picker -->
              <div class="inline-flex items-center gap-2 px-3 py-2 rounded-lg"
                style="background: var(--fv-bg-input); border: 1px solid var(--fv-border);">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                  style="color: var(--fv-blue);">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <input v-model="dateFrom" type="date" @change="loadDashboard"
                  class="bg-transparent text-sm focus:outline-none w-32"
                  style="color: var(--fv-text-primary);" />
                <span class="text-xs" style="color: var(--fv-text-muted);">→</span>
                <input v-model="dateTo" type="date" @change="loadDashboard"
                  class="bg-transparent text-sm focus:outline-none w-32"
                  style="color: var(--fv-text-primary);" />
              </div>
            </div>

            <!-- Action buttons -->
            <div class="flex items-center gap-2 flex-wrap">
              <Link :href="`/companies/${company.id}/sales/reports`"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg transition-all"
                style="background: var(--fv-blue); color: #fff;"
                onmouseover="this.style.background='var(--fv-blue-hover)'"
                onmouseout="this.style.background='var(--fv-blue)'">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Full Reports
              </Link>
              <Link :href="`/companies/${company.id}/profitability`"
                class="flex items-center gap-2  text-sm font-semibold px-4 py-2 rounded-lg transition-all fv-btn-gold ">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Profitability
              </Link>
              <Link :href="`/companies/${company.id}/expenses`"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg transition-all fv-btn-gold">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Expenses
              </Link>
              <Link :href="`/companies/${company.id}/financial-statements`"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg transition-all fv-btn-secondary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Financials
              </Link>
              <Link :href="`/companies/${company.id}/sales/upload`"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg transition-all fv-btn-secondary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Upload
              </Link>
            </div>
          </div>
        </div>
      </div>
      <!-- ── END HEADER ─────────────────────────────────────────── -->

      <!-- Loading state -->
      <div v-if="loading" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 text-center">
        <svg class="animate-spin w-10 h-10 mx-auto mb-4" fill="none" viewBox="0 0 24 24"
          style="color: var(--fv-blue);">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
        </svg>
        <p class="text-sm" style="color: var(--fv-text-muted);">Loading dashboard data...</p>
      </div>

      <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-8">

        <!-- ═══════════════════════════════════════════════════════
             SECTION 1 — SALES UPDATE KPI CARDS
        ════════════════════════════════════════════════════════ -->
        <div>
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-gold);">
            Sales Update
          </p>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">

            <!-- Card: Last Month -->
            <div class="rounded-xl p-5 relative overflow-hidden"
              style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">
              <div class="absolute top-0 right-0 w-24 h-24 rounded-full -translate-y-6 translate-x-6"
                style="background: var(--fv-blue-dim);"></div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--zv-cyan, #48C4D8);">Last Month in Range</p>
              <p class="text-xs mb-2" style="color: var(--zv-white, #ffffff);">{{ kpis.current_month_label }}</p>
              <p class="text-3xl font-bold" style="color: var(--fv-text-primary);">{{ fmt(kpis.current_month) }}</p>
              <p class="text-xs mt-1" style="color: var(--fv-text-muted);">Net Sales Value</p>
              <div class="mt-3">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full"
                  :style="kpis.current_month_gr >= 0
                    ? 'color: var(--zv-green, #34d399); background: rgba(16,185,129,0.10);'
                    : 'color: var(--zv-red, #f87171); background: rgba(239,68,68,0.10);'">
                  {{ kpis.current_month_gr >= 0 ? '▲' : '▼' }} {{ Math.abs(kpis.current_month_gr) }}% vs prior month
                </span>
              </div>
            </div>

            <!-- Card: Last 3 Months -->
            <div class="rounded-xl p-5 relative overflow-hidden"
              style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">
              <div class="absolute top-0 right-0 w-24 h-24 rounded-full -translate-y-6 translate-x-6"
                style="background: var(--fv-gold-dim);"></div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--zv-amber, #FAC775);">Last 3 Months in Range</p>
              <p class="text-xs mb-2" style="color: var(--zv-white, #ffffff);">{{ kpis.last_3_label }}</p>
              <p class="text-3xl font-bold" style="color: var(--fv-text-primary);">{{ fmt(kpis.last_3_months) }}</p>
              <p class="text-xs mt-1" style="color: var(--fv-text-muted);">Net Sales Value</p>
              <div class="mt-3">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full"
                  :style="kpis.last_3_months_gr >= 0
                    ? 'color: var(--zv-green, #34d399); background: rgba(16,185,129,0.10);'
                    : 'color: var(--zv-red, #f87171); background: rgba(239,68,68,0.10);'">
                  {{ kpis.last_3_months_gr >= 0 ? '▲' : '▼' }} {{ Math.abs(kpis.last_3_months_gr) }}% vs prior 3M
                </span>
              </div>
            </div>

            <!-- Card: Year to Date -->
            <div class="rounded-xl p-5 relative overflow-hidden"
              style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">
              <div class="absolute top-0 right-0 w-24 h-24 rounded-full -translate-y-6 translate-x-6"
                style="background: rgba(16,185,129,0.06);"></div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--zv-green, #34d399);">Year to Date</p>
              <p class="text-xs mb-2" style="color: var(--zv-white, #ffffff);">{{ kpis.ytd_label }}</p>
              <p class="text-3xl font-bold" style="color: var(--fv-text-primary);">{{ fmt(kpis.ytd) }}</p>
              <p class="text-xs mt-1" style="color: var(--fv-text-muted);">Net Sales Value</p>
              <div class="mt-3">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full"
                  style="color: var(--zv-cyan, #48C4D8); background: var(--fv-blue-dim);">
                  {{ kpis.avg_monthly > 0 ? fmt(kpis.avg_monthly) + ' / mo avg' : '—' }}
                </span>
              </div>
            </div>

            <!-- Card: Avg Transaction Value -->
            <div class="rounded-xl p-5 relative overflow-hidden"
              style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">
              <div class="absolute top-0 right-0 w-24 h-24 rounded-full -translate-y-6 translate-x-6"
                style="background: var(--fv-gold-dim);"></div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color: var(--zv-amber, #FAC775);">Avg Transaction Value</p>
              <p class="text-3xl font-bold" style="color: var(--fv-text-primary);">{{ fmt(kpis.avg_transaction) }}</p>
              <p class="text-xs mt-1" style="color: var(--fv-text-muted);">Net Sales ÷ Invoice Count</p>
              <div class="mt-3">
                <span class="text-xs" style="color: var(--fv-text-muted);">
                  {{ kpis.total_invoices?.toLocaleString() }} total invoices
                </span>
              </div>
            </div>

            <!-- Card: Active Customers -->
            <div class="rounded-xl p-5 relative overflow-hidden"
              style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">
              <div class="absolute top-0 right-0 w-24 h-24 rounded-full -translate-y-6 translate-x-6"
                style="background: var(--fv-blue-dim);"></div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color: var(--zv-cyan, #48C4D8);">Active Customers</p>
              <p class="text-3xl font-bold" style="color: var(--fv-text-primary);">{{ kpis.active_customers?.toLocaleString() ?? '—' }}</p>
              <p class="text-xs mt-1" style="color: var(--fv-text-muted);">Unique customers in period</p>
              <div class="mt-3">
                <span class="text-xs" style="color: var(--fv-text-muted);">{{ kpis.total_customers?.toLocaleString() }} total ever</span>
              </div>
            </div>

            <!-- Card: Best Month -->
            <div class="rounded-xl p-5 relative overflow-hidden"
              style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">
              <div class="absolute top-0 right-0 w-24 h-24 rounded-full -translate-y-6 translate-x-6"
                style="background: rgba(248,113,113,0.06);"></div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color: var(--zv-red, #f87171);">Best Month</p>
              <p class="text-3xl font-bold" style="color: var(--fv-text-primary);">{{ kpis.best_month_label ?? '—' }}</p>
              <p class="text-xs mt-1" style="color: var(--fv-text-muted);">{{ fmt(kpis.best_month_value) }}</p>
              <div class="mt-3">
                <span class="text-xs" style="color: var(--fv-text-muted);">Worst: {{ kpis.worst_month_label ?? '—' }}</span>
              </div>
            </div>

          </div>

          <!-- Monthly Trend Chart -->
          <div class="mt-4 rounded-xl p-6"
            style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">
            <div class="flex items-center justify-between mb-4">
              <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-muted);">Monthly Net Sales Trend</p>
              <div class="flex items-center gap-4 text-xs" style="color: var(--fv-text-muted);">
                <span class="flex items-center gap-1.5">
                  <span class="w-3 h-0.5 inline-block rounded" style="background: var(--fv-blue);"></span> Net Sales
                </span>
                <span class="flex items-center gap-1.5">
                  <span class="w-3 h-0.5 inline-block rounded" style="background: var(--zv-green, #34d399);"></span> MoM Growth %
                </span>
              </div>
            </div>
            <div style="height: 280px;">
              <canvas ref="trendChartCanvas"></canvas>
            </div>
          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             SECTION 2 — SALES BREAKDOWN ANALYSIS
        ════════════════════════════════════════════════════════ -->
        <div v-if="breakdowns.length > 0">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-gold);">Sales Breakdown Analysis</p>
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div v-for="(bd, idx) in breakdowns" :key="bd.field"
              class="rounded-xl overflow-hidden"
              style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">

              <!-- Card header -->
              <div class="px-6 py-4 flex items-center justify-between"
                style="border-bottom: 1px solid var(--fv-border);">
                <p class="text-sm font-semibold" style="color: var(--fv-text-primary);">{{ bd.label }} Breakdown</p>
                <div class="flex items-center gap-2">
                  <!-- Export button -->
                  <button @click="exportBreakdown(bd)"
                    class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg transition-all fv-btn-gold">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    Export
                  </button>
                  <!-- Tab switcher -->
                  <div class="flex items-center rounded-lg p-0.5"
                    style="background: var(--fv-bg);">
                    <button @click="onTabChange(bd, idx)"
                      class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-md transition-all"
                      :style="bd.tab === 'chart'
                        ? 'background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8);'
                        : 'background: transparent; color: var(--fv-text-muted);'">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                      </svg>
                      Chart
                    </button>
                    <button @click="bd.tab = 'table'"
                      class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-md transition-all"
                      :style="bd.tab === 'table'
                        ? 'background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8);'
                        : 'background: transparent; color: var(--fv-text-muted);'">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18M10 4v16M6 4h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2z" />
                      </svg>
                      Table
                    </button>
                  </div>
                </div>
              </div>

              <!-- Chart view -->
              <div v-if="bd.tab === 'chart'" class="p-6">
                <div style="height: 300px;" class="flex items-center justify-center">
                  <canvas :id="`breakdown-chart-${idx}`"></canvas>
                </div>
              </div>

              <!-- Table view -->
              <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                  <thead>
                    <tr style="border-bottom: 1px solid var(--fv-border);">
                      <th class="text-left text-xs font-semibold uppercase px-5 py-3" style="color: var(--fv-text-muted);">{{ bd.label }}</th>
                      <th class="text-right text-xs font-semibold uppercase px-5 py-3" style="color: var(--fv-text-muted);">Net Sales</th>
                      <th class="text-right text-xs font-semibold uppercase px-5 py-3" style="color: var(--fv-text-muted);">% Share</th>
                      <th class="text-right text-xs font-semibold uppercase px-5 py-3" style="color: var(--fv-text-muted);">Accum %</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, ri) in bd.rows" :key="ri"
                      style="border-bottom: 1px solid var(--fv-border);"
                      onmouseover="this.style.background='var(--fv-bg-hover)'"
                      onmouseout="this.style.background='transparent'">
                      <td class="px-5 py-2.5 text-sm" style="color: var(--fv-text-primary);">{{ row.label }}</td>
                      <td class="px-5 py-2.5 text-right font-semibold text-sm" style="color: var(--zv-cyan, #48C4D8);">{{ fmt(row.value) }}</td>
                      <td class="px-5 py-2.5 text-right text-xs" style="color: var(--fv-text-muted);">{{ row.pct }}%</td>
                      <td class="px-5 py-2.5 text-right text-xs font-semibold" style="color: var(--zv-amber, #FAC775);">{{ row.accum }}%</td>
                    </tr>
                  </tbody>
                  <tfoot>
                    <tr style="border-top: 2px solid var(--fv-border); background: var(--fv-bg-hover);">
                      <td class="px-5 py-2.5 font-bold text-sm" style="color: var(--fv-text-primary);">Total</td>
                      <td class="px-5 py-2.5 text-right font-bold text-sm" style="color: var(--fv-text-primary);">{{ fmt(bd.rows.reduce((s,r) => s + r.value, 0)) }}</td>
                      <td class="px-5 py-2.5 text-right text-xs" style="color: var(--fv-text-muted);">100%</td>
                      <td class="px-5 py-2.5 text-right text-xs font-bold" style="color: var(--zv-amber, #FAC775);">100%</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             SECTION 3 — TOP ACHIEVERS
        ════════════════════════════════════════════════════════ -->
        <div v-if="topAchievers.length > 0">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-gold);">Top Achievers</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <div v-for="achiever in topAchievers" :key="achiever.field"
              class="rounded-xl p-5 transition-all"
              style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);"
              onmouseover="this.style.borderColor='var(--fv-blue-border)'"
              onmouseout="this.style.borderColor='var(--fv-border)'">
              <div class="flex items-start justify-between mb-3">
                <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-muted);">
                  Top {{ achiever.label }}
                </p>
                <button @click="openTakeaway(achiever)"
                  class="flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-lg transition-all"
                  style="background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8); border: 1px solid var(--fv-blue-border);"
                  onmouseover="this.style.background='var(--fv-blue)'; this.style.color='#fff'"
                  onmouseout="this.style.background='var(--fv-blue-dim)'; this.style.color='var(--zv-cyan, #48C4D8)'">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  Takeaways
                </button>
              </div>
              <p class="text-lg font-bold truncate" style="color: var(--fv-text-primary);">{{ achiever.top_label }}</p>
              <p class="text-2xl font-bold mt-1" style="color: var(--zv-cyan, #48C4D8);">{{ fmt(achiever.top_value) }}</p>
              <!-- Progress bar -->
              <div class="mt-3 w-full h-1.5 rounded-full overflow-hidden" style="background: var(--fv-border);">
                <div class="h-full w-full rounded-full"
                  style="background: linear-gradient(90deg, var(--fv-blue), var(--fv-gold));"></div>
              </div>
              <p class="text-xs mt-1.5" style="color: var(--fv-text-muted);">
                {{ achiever.total_items }} total {{ achiever.label.toLowerCase() }}s
              </p>
            </div>
          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             SECTION 4 — CUSTOMER NATURE
        ════════════════════════════════════════════════════════ -->
        <div v-if="customerNature">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-gold);">Customer Nature Analysis</p>
          <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
            <div v-for="(cat, key) in customerNature.categories" :key="key"
              class="rounded-xl border p-4 cursor-pointer transition-opacity hover:opacity-80"
              :style="natureBg(cat.label)"
              @click="openNaturePopup(cat)">
              <p class="text-xs font-semibold uppercase tracking-widest mb-2"
                :style="`color: ${natureColor(cat.label)};`">
                {{ natureLabel(cat.label) }}
              </p>
              <p class="text-3xl font-bold" style="color: var(--fv-text-primary);">{{ cat.count }}</p>
              <p class="text-xs mt-2 font-semibold" :style="`color: ${natureColor(cat.label)};`">{{ fmt(cat.total_sales) }}</p>
              <p class="text-xs mt-1" style="color: var(--fv-text-muted);">Click for details</p>
            </div>
          </div>
          <!-- Retention metrics bar -->
          <div class="mt-3 rounded-xl px-6 py-4 flex flex-wrap gap-6"
            style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">
            <div>
              <p class="text-xs uppercase tracking-widest" style="color: var(--fv-text-muted);">Retention Rate</p>
              <p class="text-xl font-bold mt-0.5" style="color: var(--fv-text-primary);">{{ retentionRate }}%</p>
            </div>
            <div>
              <p class="text-xs uppercase tracking-widest" style="color: var(--fv-text-muted);">Churn (Dead)</p>
              <p class="text-xl font-bold mt-0.5" style="color: var(--zv-red, #f87171);">{{ customerNature.categories?.dead?.count ?? 0 }}</p>
            </div>
            <div>
              <p class="text-xs uppercase tracking-widest" style="color: var(--fv-text-muted);">Reactivated</p>
              <p class="text-xl font-bold mt-0.5" style="color: #c084fc;">{{ customerNature.categories?.stop_reactivated?.count ?? 0 }}</p>
            </div>
            <div>
              <p class="text-xs uppercase tracking-widest" style="color: var(--fv-text-muted);">New This Year</p>
              <p class="text-xl font-bold mt-0.5" style="color: var(--zv-cyan, #48C4D8);">{{ customerNature.categories?.new?.count ?? 0 }}</p>
            </div>
          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             SECTION 5 — AUTO INSIGHTS & ALERTS
        ════════════════════════════════════════════════════════ -->
        <div v-if="insights.length > 0">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-gold);">Auto Insights & Alerts</p>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div v-for="(insight, i) in insights" :key="i"
              class="rounded-xl border p-4 flex gap-3"
              :style="insight.type === 'positive'
                ? 'background: rgba(16,185,129,0.06); border-color: rgba(16,185,129,0.20);'
                : insight.type === 'warning'
                ? 'background: var(--fv-gold-dim); border-color: var(--fv-gold-border);'
                : 'background: rgba(239,68,68,0.06); border-color: rgba(239,68,68,0.20);'">
              <span class="text-2xl flex-shrink-0 mt-0.5">{{ insight.icon }}</span>
              <div>
                <p class="text-sm font-semibold" style="color: var(--fv-text-primary);">{{ insight.title }}</p>
                <p class="text-xs mt-1 leading-relaxed" style="color: var(--fv-text-label);">{{ insight.body }}</p>
              </div>
            </div>
          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             SECTION 6 — ANALYST NOTES
        ════════════════════════════════════════════════════════ -->
        <div>
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-gold);">
            Analyst Notes
            <span class="normal-case font-normal ml-2" style="color: var(--fv-text-muted);">
              Saved per date range — {{ dateFrom }} → {{ dateTo }}
            </span>
          </p>
          <div class="rounded-xl overflow-hidden"
            style="background: var(--fv-bg-card); border: 1px solid var(--fv-border);">

            <!-- Saved notes list -->
            <div v-if="notes.length > 0">
              <div v-for="(n, i) in notes" :key="n.id ?? i"
                class="p-5" style="border-bottom: 1px solid var(--fv-border);">
                <div class="flex items-center justify-between mb-3">
                  <div class="flex items-center gap-2">
                    <div class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold flex-shrink-0"
                      style="background: var(--fv-blue); color: #fff;">
                      {{ (n.author ?? 'U').charAt(0).toUpperCase() }}
                    </div>
                    <div>
                      <p class="text-sm font-semibold" style="color: var(--fv-text-primary);">{{ n.author }}</p>
                      <p class="text-xs" style="color: var(--fv-text-muted);">
                        {{ n.updated_at ? new Date(n.updated_at).toLocaleDateString('en-GB', {day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}) : '' }}
                      </p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <button @click="startEdit(n)"
                      class="flex items-center gap-1 text-xs font-semibold px-3 py-1.5 rounded-lg transition-all"
                      style="color: var(--zv-cyan, #48C4D8); background: var(--fv-blue-dim); border: 1px solid var(--fv-blue-border);"
                      onmouseover="this.style.background='var(--fv-blue)'; this.style.color='#fff'"
                      onmouseout="this.style.background='var(--fv-blue-dim)'; this.style.color='var(--zv-cyan, #48C4D8)'">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                      </svg>
                      Edit
                    </button>
                    <button @click="deleteNote(n.id)"
                      class="flex items-center gap-1 text-xs font-semibold px-3 py-1.5 rounded-lg transition-all"
                      style="color: var(--zv-red, #f87171); background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.20);"
                      onmouseover="this.style.background='rgba(239,68,68,0.16)'"
                      onmouseout="this.style.background='rgba(239,68,68,0.08)'">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                      </svg>
                      Delete
                    </button>
                  </div>
                </div>
                <div class="prose-zavero text-sm leading-relaxed" style="color: var(--fv-text-label);"
                  v-html="n.note"></div>
              </div>
            </div>
            <div v-else class="px-6 py-4 text-xs" style="color: var(--fv-text-muted); border-bottom: 1px solid var(--fv-border);">
              No notes saved for this date range yet. Write one below.
            </div>

            <!-- Rich Text Editor -->
            <div class="p-5">
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color: var(--fv-text-muted);">
                {{ editingNoteId ? '✏️ Editing Note' : '+ New Note' }}
                <button v-if="editingNoteId" @click="cancelEdit"
                  class="ml-3 normal-case font-normal transition-colors"
                  style="color: var(--fv-text-muted);"
                  onmouseover="this.style.color='var(--fv-text-primary)'"
                  onmouseout="this.style.color='var(--fv-text-muted)'">Cancel</button>
              </p>

              <!-- Toolbar -->
              <div class="flex flex-wrap items-center gap-1 rounded-t-lg px-3 py-2"
                style="background: var(--fv-bg); border: 1px solid var(--fv-border);">

                <!-- Text style -->
                <div class="flex items-center gap-0.5 pr-2" style="border-right: 1px solid var(--fv-border);">
                  <button @click="editorCmd('bold')" title="Bold"
                    class="w-7 h-7 rounded flex items-center justify-center text-sm font-bold transition-colors"
                    :style="activeFormats.bold ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'"
                    onmouseover="if(!this.dataset.active) this.style.background='var(--fv-bg-hover)'"
                    onmouseout="if(!this.dataset.active) this.style.background='transparent'">B</button>
                  <button @click="editorCmd('italic')" title="Italic"
                    class="w-7 h-7 rounded flex items-center justify-center text-sm italic transition-colors"
                    :style="activeFormats.italic ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">I</button>
                  <button @click="editorCmd('underline')" title="Underline"
                    class="w-7 h-7 rounded flex items-center justify-center text-sm underline transition-colors"
                    :style="activeFormats.underline ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">U</button>
                  <button @click="editorCmd('strikethrough')" title="Strikethrough"
                    class="w-7 h-7 rounded flex items-center justify-center text-sm line-through transition-colors"
                    :style="isActive('strikethrough') ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">S</button>
                </div>

                <!-- Headings -->
                <div class="flex items-center gap-0.5 px-2" style="border-right: 1px solid var(--fv-border);">
                  <button @click="editorCmd('h1')" title="H1"
                    class="px-2 h-7 rounded text-xs font-bold transition-colors"
                    :style="activeFormats.h1 ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">H1</button>
                  <button @click="editorCmd('h2')" title="H2"
                    class="px-2 h-7 rounded text-xs font-bold transition-colors"
                    :style="activeFormats.h2 ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">H2</button>
                  <button @click="editorCmd('h3')" title="H3"
                    class="px-2 h-7 rounded text-xs font-bold transition-colors"
                    :style="activeFormats.h3 ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">H3</button>
                </div>

                <!-- Lists -->
                <div class="flex items-center gap-0.5 px-2" style="border-right: 1px solid var(--fv-border);">
                  <button @click="editorCmd('bullet')" title="Bullet"
                    class="w-7 h-7 rounded flex items-center justify-center transition-colors"
                    :style="isActive('bullet') ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                  </button>
                  <button @click="editorCmd('ordered')" title="Numbered"
                    class="w-7 h-7 rounded flex items-center justify-center transition-colors"
                    :style="isActive('ordered') ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h10M7 16h10M3 8h.01M3 12h.01M3 16h.01"/></svg>
                  </button>
                  <button @click="editorCmd('blockquote')" title="Quote"
                    class="w-7 h-7 rounded flex items-center justify-center text-lg font-serif transition-colors"
                    :style="isActive('blockquote') ? 'background: var(--fv-blue); color: #fff;' : 'color: var(--fv-text-muted);'">"</button>
                </div>

                <!-- Alignment -->
                <div class="flex items-center gap-0.5 px-2" style="border-right: 1px solid var(--fv-border);">
                  <button @click="editorCmd('alignLeft')" class="w-7 h-7 rounded flex items-center justify-center transition-colors" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M3 5h18v2H3zm0 4h12v2H3zm0 4h18v2H3zm0 4h12v2H3z"/></svg>
                  </button>
                  <button @click="editorCmd('alignCenter')" class="w-7 h-7 rounded flex items-center justify-center transition-colors" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M3 5h18v2H3zm3 4h12v2H6zm-3 4h18v2H3zm3 4h12v2H6z"/></svg>
                  </button>
                  <button @click="editorCmd('alignRight')" class="w-7 h-7 rounded flex items-center justify-center transition-colors" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M3 5h18v2H3zm6 4h12v2H9zm-6 4h18v2H3zm6 4h12v2H9z"/></svg>
                  </button>
                </div>

                <!-- Table -->
                <div class="flex items-center gap-0.5 px-2" style="border-right: 1px solid var(--fv-border);">
                  <button @click="editorCmd('insertTable')" class="flex items-center gap-1 text-xs px-2 h-7 rounded transition-colors" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18M10 3v18M6 3h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5a2 2 0 012-2z"/></svg>
                    Table
                  </button>
                  <button @click="editorCmd('addColBefore')" class="w-7 h-7 rounded flex items-center justify-center text-xs transition-colors" style="color: var(--fv-text-muted);">C+</button>
                  <button @click="editorCmd('addRowAfter')" class="w-7 h-7 rounded flex items-center justify-center text-xs transition-colors" style="color: var(--fv-text-muted);">R+</button>
                  <button @click="editorCmd('deleteTable')" class="w-7 h-7 rounded flex items-center justify-center text-xs transition-colors" style="color: var(--zv-red, #f87171);">✕T</button>
                </div>

                <!-- Highlight -->
                <div class="flex items-center gap-0.5 px-2" style="border-right: 1px solid var(--fv-border);">
                  <button @click="editorCmd('highlight', '#fef08a')" class="w-5 h-5 rounded bg-yellow-300 hover:scale-110 transition-transform" style="border: 1px solid var(--fv-border);"></button>
                  <button @click="editorCmd('highlight', '#bbf7d0')" class="w-5 h-5 rounded bg-green-300 hover:scale-110 transition-transform" style="border: 1px solid var(--fv-border);"></button>
                  <button @click="editorCmd('highlight', '#fecaca')" class="w-5 h-5 rounded bg-red-300 hover:scale-110 transition-transform" style="border: 1px solid var(--fv-border);"></button>
                  <button @click="editorCmd('highlight', '#bfdbfe')" class="w-5 h-5 rounded bg-blue-300 hover:scale-110 transition-transform" style="border: 1px solid var(--fv-border);"></button>
                  <button @click="editorCmd('removeHighlight')" class="w-5 h-5 rounded flex items-center justify-center text-xs hover:scale-110 transition-transform"
                    style="background: var(--fv-border); color: var(--fv-text-primary);">✕</button>
                </div>

                <!-- Undo / Redo -->
                <div class="flex items-center gap-0.5 pl-2">
                  <button @click="editorCmd('undo')" class="w-7 h-7 rounded flex items-center justify-center transition-colors" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                  </button>
                  <button @click="editorCmd('redo')" class="w-7 h-7 rounded flex items-center justify-center transition-colors" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 10H11a8 8 0 00-8 8v2M21 10l-6 6m6-6l-6-6"/></svg>
                  </button>
                </div>
              </div>

              <!-- Editor area -->
              <div
                id="rich-editor"
                ref="editorEl"
                contenteditable="true"
                @input="onEditorInput"
                @keydown="onEditorKeydown"
                class="min-h-[180px] rounded-b-lg px-5 py-4 text-sm leading-relaxed focus:outline-none editor-area"
                style="background: var(--fv-bg-input); border: 1px solid var(--fv-border); border-top: none; color: var(--fv-text-primary);"
                :data-placeholder="'Write your analysis, observations or action items for this period...'"
              ></div>

              <div class="flex items-center justify-between mt-3">
                <p class="text-xs" style="color: var(--fv-text-muted);">Rich text — supports bold, tables, lists, highlights</p>
                <div class="flex items-center gap-3">
                  <span v-if="noteSaved" class="text-xs font-semibold" style="color: var(--zv-green, #34d399);">✓ Note saved</span>
                  <button @click="saveNote" :disabled="savingNote"
                    class="flex items-center gap-2 text-sm font-semibold px-5 py-2 rounded-lg transition-all disabled:opacity-50"
                    style="background: var(--fv-blue); color: #fff;"
                    onmouseover="this.style.background='var(--fv-blue-hover)'"
                    onmouseout="this.style.background='var(--fv-blue)'">
                    <svg v-if="savingNote" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                      <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                      <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                    </svg>
                    <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/>
                    </svg>
                    {{ savingNote ? 'Saving...' : (editingNoteId ? 'Update Note' : 'Save Note') }}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- ── TAKEAWAY POPUP ─────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="takeawayPopup"
        class="fixed inset-0 flex items-center justify-center z-50 p-4"
        style="background: rgba(0,0,0,0.75);"
        @click.self="takeawayPopup = null">
        <div class="fv-modal rounded-2xl w-full max-w-2xl max-h-[85vh] flex flex-col">

          <div class="flex items-center justify-between px-6 py-4 flex-shrink-0"
            style="border-bottom: 1px solid var(--fv-border);">
            <div>
              <p class="font-bold text-lg" style="color: var(--fv-text-primary);">
                {{ takeawaySelected ? takeawaySelected : 'Top ' + takeawayPopup.label }}
              </p>
              <p class="text-sm mt-0.5" style="color: var(--zv-cyan, #48C4D8);">
                {{ takeawaySelected ? takeawayPopup.label + ' drill-down analysis' : takeawayPopup.top_label + ' — ' + fmt(takeawayPopup.top_value) }}
              </p>
            </div>
            <button @click="takeawayPopup = null" class="fv-action-btn">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="p-6 overflow-y-auto flex-1">
            <div v-if="takeawayLoading" class="text-center py-8">
              <svg class="animate-spin w-8 h-8 mx-auto" fill="none" viewBox="0 0 24 24" style="color: var(--fv-blue);">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
            </div>
            <div v-else-if="takeawayData">
              <!-- Breadcrumb -->
              <div v-if="takeawaySelected" class="flex items-center gap-2 mb-4">
                <button @click="resetTakeaway"
                  class="flex items-center gap-1.5 text-xs transition-colors"
                  style="color: var(--zv-cyan, #48C4D8);">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                  </svg>
                  All {{ takeawayPopup.label }}s
                </button>
                <span class="text-xs" style="color: var(--fv-border);">›</span>
                <span class="text-xs font-semibold" style="color: var(--fv-text-primary);">{{ takeawaySelected }}</span>
              </div>

              <!-- Stats grid -->
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color: var(--fv-text-muted);">
                {{ takeawaySelected ? takeawaySelected + ' — Key Stats' : 'Top ' + takeawayPopup.label + ' — Key Stats' }}
              </p>
              <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-6">
                <div v-for="stat in takeawayData.stats" :key="stat.label"
                  class="rounded-xl p-4"
                  style="background: var(--fv-bg); border: 1px solid var(--fv-border);">
                  <p class="text-xs uppercase tracking-widest" style="color: var(--fv-text-muted);">{{ stat.label }}</p>
                  <p class="text-lg font-bold mt-1" style="color: var(--fv-text-primary);">{{ stat.value }}</p>
                </div>
              </div>

              <!-- Ranking table -->
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color: var(--fv-text-muted);">
                {{ takeawaySelected ? 'Back to full ranking ↓' : 'Click any row to drill down ↓' }}
              </p>
              <table class="w-full text-sm">
                <thead>
                  <tr style="border-bottom: 1px solid var(--fv-border);">
                    <th class="text-left text-xs font-semibold uppercase px-3 py-2" style="color: var(--fv-text-muted);">#</th>
                    <th class="text-left text-xs font-semibold uppercase px-3 py-2" style="color: var(--fv-text-muted);">{{ takeawayPopup.label }}</th>
                    <th class="text-right text-xs font-semibold uppercase px-3 py-2" style="color: var(--fv-text-muted);">Net Sales</th>
                    <th class="text-right text-xs font-semibold uppercase px-3 py-2" style="color: var(--fv-text-muted);">% Share</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, i) in takeawayData.ranking" :key="i"
                    @click="drillDown(row.label)"
                    class="cursor-pointer transition-colors"
                    style="border-bottom: 1px solid var(--fv-border);"
                    :style="takeawaySelected === row.label
                      ? 'background: var(--fv-blue-dim); border-left: 2px solid var(--fv-blue);'
                      : i === 0 && !takeawaySelected ? 'background: var(--fv-gold-dim);' : ''"
                    onmouseover="if(!this.style.borderLeft) this.style.background='var(--fv-bg-hover)'"
                    onmouseout="if(!this.style.borderLeft) this.style.background='transparent'">
                    <td class="px-3 py-2.5 text-xs" style="color: var(--fv-text-muted);">{{ i + 1 }}</td>
                    <td class="px-3 py-2.5 font-medium" style="color: var(--fv-text-primary);">
                      <span v-if="i === 0 && !takeawaySelected" style="color: var(--fv-gold);" class="mr-1">★</span>
                      {{ row.label }}
                      <span class="text-xs ml-1" style="color: var(--fv-border);">→</span>
                    </td>
                    <td class="px-3 py-2.5 text-right font-semibold" style="color: var(--zv-cyan, #48C4D8);">{{ fmt(row.value) }}</td>
                    <td class="px-3 py-2.5 text-right text-xs" style="color: var(--fv-text-muted);">{{ row.pct }}%</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

        </div>
      </div>
    </Teleport>

    <!-- ── CUSTOMER NATURE POPUP ──────────────────────────────── -->
    <Teleport to="body">
      <div v-if="naturePopup"
        class="fixed inset-0 flex items-center justify-center z-50 p-4"
        style="background: rgba(0,0,0,0.75);"
        @click.self="naturePopup = null">
        <div class="fv-modal rounded-2xl w-full max-w-2xl flex flex-col max-h-[80vh]">

          <div class="flex items-center justify-between px-6 py-4 flex-shrink-0"
            style="border-bottom: 1px solid var(--fv-border);">
            <div>
              <p class="font-semibold text-lg" style="color: var(--fv-text-primary);">{{ natureLabel(naturePopup.label) }}</p>
              <p class="text-xs mt-0.5" :style="`color: ${natureColor(naturePopup.label)};`">
                {{ naturePopup.count }} customer(s) — Total: {{ fmt(naturePopup.total_sales) }}
              </p>
            </div>
            <button @click="naturePopup = null" class="fv-action-btn">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="overflow-y-auto flex-1">
            <table class="w-full text-sm">
              <thead class="sticky top-0" style="background: var(--fv-bg-modal);">
                <tr style="border-bottom: 1px solid var(--fv-border);">
                  <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">#</th>
                  <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Customer Name</th>
                  <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Net Sales</th>
                  <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">% of Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(customer, i) in naturePopup.customers" :key="customer.name"
                  style="border-bottom: 1px solid var(--fv-border);"
                  onmouseover="this.style.background='var(--fv-bg-hover)'"
                  onmouseout="this.style.background='transparent'">
                  <td class="px-6 py-3 text-xs" style="color: var(--fv-text-muted);">{{ i + 1 }}</td>
                  <td class="px-6 py-3" style="color: var(--fv-text-primary);">{{ customer.name }}</td>
                  <td class="px-6 py-3 text-right font-semibold" style="color: var(--zv-cyan, #48C4D8);">{{ fmt(customer.sales) }}</td>
                  <td class="px-6 py-3 text-right text-xs" style="color: var(--fv-text-muted);">{{ customer.percentage }}%</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { zlLight } from '@/utils/chartTheme.js'
import { ref, computed, onMounted, nextTick, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:          Object,
  defaultDateFrom:  String,
  defaultDateTo:    String,
  dimensionFields:  { type: Object, default: () => ({}) },
})

const loading          = ref(true)
const dateFrom         = ref(props.defaultDateFrom)
const dateTo           = ref(props.defaultDateTo)
const kpis             = ref({})
const breakdowns       = ref([])
const topAchievers     = ref([])
const customerNature   = ref(null)
const insights         = ref([])
const notes            = ref([])
const savingNote       = ref(false)
const noteSaved        = ref(false)
const takeawayPopup    = ref(null)
const takeawayData     = ref(null)
const takeawayLoading  = ref(false)
const takeawaySelected = ref(null)
const naturePopup      = ref(null)
const trendChartCanvas = ref(null)

let Chart = null
let trendChart = null
const breakdownCharts = {}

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

async function loadSheetJs() {
  if (window.XLSX) return
  await new Promise((resolve, reject) => {
    const s = document.createElement('script')
    s.src = 'https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js'
    s.onload = resolve; s.onerror = reject
    document.head.appendChild(s)
  })
}

async function exportBreakdown(bd) {
  await loadSheetJs()
  const XLSX = window.XLSX
  const dataRows = [
    [bd.label, 'Net Sales', '% Share', 'Accumulated %'],
    ...bd.rows.map(r => [r.label, r.value, r.pct + '%', r.accum + '%']),
    ['Total', bd.rows.reduce((s, r) => s + r.value, 0), '100%', '100%'],
  ]
  const ws = XLSX.utils.aoa_to_sheet(dataRows)
  ws['!cols'] = [{ wch: 35 }, { wch: 20 }, { wch: 12 }, { wch: 16 }]
  const lastDataRow = bd.rows.length + 1
  for (let i = 2; i <= lastDataRow; i++) {
    if (ws[`B${i}`]) ws[`B${i}`].z = '#,##0.00'
  }
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, bd.label.slice(0, 31))
  const fileName = [props.company.name.replace(/\s+/g, '_'), bd.label.replace(/\s+/g, '_'), dateFrom.value, dateTo.value].join('_') + '.xlsx'
  XLSX.writeFile(wb, fileName)
}

// ── ZAVERO Palette ──
const PALETTE = [
  '#1490A8','#BA7517','#48C4D8','#FAC775','#0C447C',
  '#10b981','#ef4444','#8b5cf6','#f97316','#6366f1',
  '#14b8a6','#a855f7','#fb923c','#22d3ee','#e879f9',
]
function alpha(hex, a) {
  const r = parseInt(hex.slice(1,3),16), g = parseInt(hex.slice(3,5),16), b = parseInt(hex.slice(5,7),16)
  return `rgba(${r},${g},${b},${a})`
}
function lighten(hex, amt) {
  const r = Math.min(255, parseInt(hex.slice(1,3),16) + Math.round(255*amt))
  const g = Math.min(255, parseInt(hex.slice(3,5),16) + Math.round(255*amt))
  const b = Math.min(255, parseInt(hex.slice(5,7),16) + Math.round(255*amt))
  return `rgb(${r},${g},${b})`
}
function darken(hex, amt) {
  const r = Math.max(0, parseInt(hex.slice(1,3),16) - Math.round(255*amt))
  const g = Math.max(0, parseInt(hex.slice(3,5),16) - Math.round(255*amt))
  const b = Math.max(0, parseInt(hex.slice(5,7),16) - Math.round(255*amt))
  return `rgb(${r},${g},${b})`
}
function compactNum(n) {
  if (n >= 1e9) return (n/1e9).toFixed(1) + 'B'
  if (n >= 1e6) return (n/1e6).toFixed(1) + 'M'
  if (n >= 1e3) return (n/1e3).toFixed(0) + 'K'
  return n.toFixed(0)
}

async function loadDashboard() {
  loading.value = true
  destroyAllCharts()
  try {
    const { data } = await axios.get(
      route('company.sales.data', props.company.id),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    kpis.value           = data.kpis
    breakdowns.value     = (data.breakdowns || []).map(bd => ({ ...bd, tab: 'chart' }))
    topAchievers.value   = data.top_achievers || []
    customerNature.value = data.customer_nature || null
    insights.value       = data.insights || []
    loadNotes()
    loading.value = false
    await nextTick()
    await loadChartJs()
    await nextTick()
    setTimeout(() => {
      renderTrendChart(data.monthly_trend || [])
      renderAllBreakdownCharts()
    }, 100)
  } catch(e) {
    console.error(e)
    loading.value = false
  }
}

function destroyAllCharts() {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  Object.values(breakdownCharts).forEach(c => c?.destroy())
  Object.keys(breakdownCharts).forEach(k => delete breakdownCharts[k])
}

function onTabChange(bd, idx) {
  bd.tab = 'chart'
  nextTick(() => { setTimeout(() => renderSingleBreakdownChart(bd, idx), 50) })
}

function renderTrendChart(rows) {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  const canvas = trendChartCanvas.value
  if (!canvas || !rows.length) return
  const ctx = canvas.getContext('2d')
  const labels = rows.map(r => r.period)
  const values = rows.map(r => r.value)
  const growthRates = rows.map((r, i) => {
    if (i === 0) return null
    const prev = rows[i-1].value
    return prev > 0 ? parseFloat(((r.value - prev)/prev*100).toFixed(1)) : null
  })
  trendChart = new Chart(ctx, {
    data: {
      labels,
      datasets: [
        {
          type: 'line', label: 'Net Sales', data: values,
          borderColor: '#1490A8', backgroundColor: alpha('#1490A8', 0.08),
          pointBackgroundColor: '#1490A8', pointBorderColor: '#48C4D8',
          pointRadius: 4, pointHoverRadius: 6, fill: true, tension: 0.4, yAxisID: 'y',
        },
        {
          type: 'line', label: 'MoM Growth %', data: growthRates,
          borderColor: '#34d399', backgroundColor: 'transparent',
          pointBackgroundColor: '#34d399', pointBorderColor: '#0C1829',
          pointRadius: 4, pointHoverRadius: 6, fill: false,
          tension: 0.4, borderDash: [5, 3], yAxisID: 'y2', spanGaps: true,
        }
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: '#6B96B8', font: { size: 11 } } },
        tooltip: {
          callbacks: {
            label: ctx => {
              if (ctx.datasetIndex === 0) return ' Net Sales: ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })
              return ctx.raw !== null ? ` MoM Growth: ${ctx.raw}%` : ''
            }
          }
        }
      },
      scales: {
        x:  { ticks: { color: '#6B96B8', font: { size: 10 } }, grid: { color: '#1B3558' } },
        y:  { position: 'left',  ticks: { color: '#6B96B8', font: { size: 10 }, callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }) }, grid: { color: '#1B3558' } },
        y2: { position: 'right', ticks: { color: '#34d399', font: { size: 10 }, callback: v => v + '%' }, grid: { drawOnChartArea: false } },
      }
    }
  })
}

function renderAllBreakdownCharts() {
  breakdowns.value.forEach((bd, idx) => { if (bd.tab === 'chart') renderSingleBreakdownChart(bd, idx) })
}

function renderSingleBreakdownChart(bd, idx) {
  if (breakdownCharts[idx]) { breakdownCharts[idx].destroy(); delete breakdownCharts[idx] }
  const canvas = document.getElementById(`breakdown-chart-${idx}`)
  if (!canvas) return
  const ctx = canvas.getContext('2d')
  const rows = bd.rows.slice(0, 12)
  const total = rows.reduce((s, r) => s + r.value, 0)
  const backgroundColors = rows.map((_, i) => {
    const baseColor = PALETTE[i % PALETTE.length]
    if (i === 0) {
      const grad = ctx.createLinearGradient(-150, -150, 150, 150)
      grad.addColorStop(0, lighten(baseColor, 0.35))
      grad.addColorStop(0.45, baseColor)
      grad.addColorStop(1, darken(baseColor, 0.25))
      return grad
    }
    return alpha(baseColor, 0.85)
  })
  breakdownCharts[idx] = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: rows.map(r => r.label),
      datasets: [{
        data: rows.map(r => r.value),
        backgroundColor: backgroundColors,
        borderColor: rows.map((_, i) => PALETTE[i % PALETTE.length]),
        borderWidth: 1.5, hoverOffset: 12, hoverBorderWidth: 2,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false, cutout: '62%',
      plugins: {
        legend: {
          position: 'right',
          labels: {
            color: '#94B8D0', font: { size: 11 }, padding: 12,
            usePointStyle: true, pointStyleWidth: 10,
            generateLabels: (chart) => {
              return chart.data.labels.map((label, i) => {
                const val = chart.data.datasets[0].data[i]
                const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0
                return { text: `${label}  ${pct}%`, fillStyle: PALETTE[i % PALETTE.length], strokeStyle: PALETTE[i % PALETTE.length], fontColor: '#94B8D0', pointStyle: 'rect', index: i }
              })
            }
          }
        },
        tooltip: {
          callbacks: {
            label: ctx => {
              const val = ctx.raw
              const pct = total > 0 ? ((val/total)*100).toFixed(1) : 0
              return ` ${ctx.label}: ${Number(val).toLocaleString('en-US', { maximumFractionDigits: 0 })} (${pct}%)`
            }
          }
        }
      },
      animation: { animateRotate: true, animateScale: true, duration: 700, easing: 'easeOutQuart' }
    },
    plugins: [{
      id: 'centerText',
      afterDraw(chart) {
        const { ctx, chartArea } = chart
        if (!chartArea) return
        const cx = (chartArea.left + chartArea.right) / 2
        const cy = (chartArea.top + chartArea.bottom) / 2
        ctx.save()
        ctx.font = 'bold 10px sans-serif'; ctx.fillStyle = zlLight('#6B96B8', '#556178'); ctx.textAlign = 'center'; ctx.textBaseline = 'middle'
        ctx.fillText('TOTAL', cx, cy - 9)
        ctx.font = 'bold 13px sans-serif'; ctx.fillStyle = zlLight('#F1F5F9', '#101B2E')
        ctx.fillText(compactNum(total), cx, cy + 8)
        ctx.restore()
      }
    }]
  })
}

async function openTakeaway(achiever) {
  takeawayPopup.value = achiever; takeawaySelected.value = null; takeawayData.value = null; takeawayLoading.value = true
  await fetchTakeaway(achiever.field, null)
}
async function drillDown(itemLabel) {
  takeawaySelected.value = itemLabel; takeawayLoading.value = true
  await fetchTakeaway(takeawayPopup.value.field, itemLabel)
}
async function resetTakeaway() {
  takeawaySelected.value = null; takeawayLoading.value = true
  await fetchTakeaway(takeawayPopup.value.field, null)
}
async function fetchTakeaway(field, selectedValue) {
  try {
    const { data } = await axios.get(route('company.sales.takeaway', props.company.id), { params: { field, selected_value: selectedValue, date_from: dateFrom.value, date_to: dateTo.value } })
    takeawayData.value = data
  } catch(e) { console.error(e) } finally { takeawayLoading.value = false }
}

function openNaturePopup(cat) { naturePopup.value = cat }

const retentionRate = computed(() => {
  if (!customerNature.value) return 0
  const cats = customerNature.value.categories || {}
  const retained = (cats.repeating?.count || 0) + (cats.active?.count || 0)
  const total = Object.values(cats).reduce((s, c) => s + (c.count || 0), 0)
  return total > 0 ? ((retained / total) * 100).toFixed(1) : 0
})

function fmt(val) {
  const n = parseFloat(val) || 0
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function natureBg(label) {
  const map = {
    new: 'background: rgba(20,144,168,0.08); border-color: rgba(20,144,168,0.25);',
    repeating: 'background: rgba(16,185,129,0.08); border-color: rgba(16,185,129,0.25);',
    active: 'background: rgba(52,211,153,0.08); border-color: rgba(52,211,153,0.25);',
    stop: 'background: rgba(186,117,23,0.10); border-color: rgba(186,117,23,0.25);',
    dead: 'background: rgba(239,68,68,0.08); border-color: rgba(239,68,68,0.25);',
    stop_reactivated: 'background: rgba(139,92,246,0.08); border-color: rgba(139,92,246,0.25);',
  }
  return map[label] || 'background: var(--fv-bg-hover); border-color: var(--fv-border);'
}
function natureColor(label) {
  const map = { new: '#48C4D8', repeating: '#34d399', active: '#34d399', stop: '#FAC775', dead: '#f87171', stop_reactivated: '#c084fc' }
  return map[label] || 'var(--fv-text-muted)'
}
function natureLabel(label) {
  const map = { new: 'New', repeating: 'Repeating', active: 'Active (3+ yrs)', stop: 'Stop', dead: 'Dead', stop_reactivated: 'Reactivated' }
  return map[label] || label
}

// ── Notes & Rich Editor ──
const editorEl      = ref(null)
const editingNoteId = ref(null)
const activeFormats = ref({})

async function loadNotes() {
  try {
    const { data } = await axios.get(route('company.sales.get-notes', props.company.id), { params: { date_from: dateFrom.value, date_to: dateTo.value } })
    notes.value = data.notes || []
  } catch(e) { console.error(e) }
}
function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => { if (editorEl.value) { editorEl.value.innerHTML = n.note; editorEl.value.focus() } })
  setTimeout(() => editorEl.value?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100)
}
function cancelEdit() {
  editingNoteId.value = null
  if (editorEl.value) editorEl.value.innerHTML = ''
}
async function deleteNote(id) {
  if (!confirm('Are you sure you want to delete this note?')) return
  try {
    await axios.delete(route('company.sales.destroy-note', { company: props.company.id, noteId: id }))
    await loadNotes()
  } catch(e) { console.error(e) }
}
async function saveNote() {
  const html = editorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true; noteSaved.value = false
  try {
    if (editingNoteId.value) {
      await axios.put(route('company.sales.update-note', { company: props.company.id, noteId: editingNoteId.value }), { note: html })
    } else {
      await axios.post(route('company.sales.store-note', props.company.id), { date_from: dateFrom.value, date_to: dateTo.value, note: html })
    }
    noteSaved.value = true; editingNoteId.value = null
    if (editorEl.value) editorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => noteSaved.value = false, 3000)
  } catch(e) { console.error(e) } finally { savingNote.value = false }
}

function editorCmd(cmd, value = null) {
  const el = editorEl.value
  if (!el) return
  el.focus()
  switch(cmd) {
    case 'bold':           document.execCommand('bold'); break
    case 'italic':         document.execCommand('italic'); break
    case 'underline':      document.execCommand('underline'); break
    case 'strikethrough':  document.execCommand('strikeThrough'); break
    case 'h1':             document.execCommand('formatBlock', false, isActive('h1') ? 'p' : 'h1'); break
    case 'h2':             document.execCommand('formatBlock', false, isActive('h2') ? 'p' : 'h2'); break
    case 'h3':             document.execCommand('formatBlock', false, isActive('h3') ? 'p' : 'h3'); break
    case 'bullet':         document.execCommand('insertUnorderedList'); break
    case 'ordered':        document.execCommand('insertOrderedList'); break
    case 'blockquote':     document.execCommand('formatBlock', false, isActive('blockquote') ? 'p' : 'blockquote'); break
    case 'alignLeft':      document.execCommand('justifyLeft'); break
    case 'alignCenter':    document.execCommand('justifyCenter'); break
    case 'alignRight':     document.execCommand('justifyRight'); break
    case 'undo':           document.execCommand('undo'); break
    case 'redo':           document.execCommand('redo'); break
    case 'highlight':      document.execCommand('hiliteColor', false, value); break
    case 'removeHighlight': document.execCommand('hiliteColor', false, 'transparent'); break
    case 'insertTable':    insertTable(); break
    case 'addColBefore':   tableCmd('addCol'); break
    case 'addRowAfter':    tableCmd('addRow'); break
    case 'deleteTable':    tableCmd('deleteTable'); break
  }
  updateActiveFormats()
}

function isActive(format) {
  try {
    switch(format) {
      case 'bold':          return document.queryCommandState('bold')
      case 'italic':        return document.queryCommandState('italic')
      case 'underline':     return document.queryCommandState('underline')
      case 'strikethrough': return document.queryCommandState('strikeThrough')
      case 'bullet':        return document.queryCommandState('insertUnorderedList')
      case 'ordered':       return document.queryCommandState('insertOrderedList')
      case 'blockquote':    return !!getSelectionNode('blockquote')
      case 'h1':            return document.queryCommandValue('formatBlock') === 'h1'
      case 'h2':            return document.queryCommandValue('formatBlock') === 'h2'
      case 'h3':            return document.queryCommandValue('formatBlock') === 'h3'
    }
  } catch(e) {}
  return false
}

function getSelectionNode(tag) {
  let node = window.getSelection()?.anchorNode
  while (node && node !== editorEl.value) {
    if (node.nodeName?.toLowerCase() === tag) return node
    node = node.parentNode
  }
  return null
}

function updateActiveFormats() {
  activeFormats.value = {
    bold: isActive('bold'), italic: isActive('italic'),
    underline: isActive('underline'), h1: isActive('h1'), h2: isActive('h2'), h3: isActive('h3'),
  }
}

function onEditorInput() { updateActiveFormats() }
function onEditorKeydown(e) {
  if (e.key === 'Tab') { e.preventDefault(); document.execCommand('insertHTML', false, '&nbsp;&nbsp;&nbsp;&nbsp;') }
  updateActiveFormats()
}

function insertTable() {
  const rows = 3, cols = 3
  let html = '<table style="border-collapse:collapse;width:100%;margin:8px 0"><tbody>'
  for (let r = 0; r < rows; r++) {
    html += '<tr>'
    for (let c = 0; c < cols; c++) {
      const tag = r === 0 ? 'th' : 'td'
      const style = r === 0
        ? 'border:1px solid var(--zv-line, #1B3558);padding:8px 12px;background:var(--zv-card, #112240);color:var(--zv-cyan, #48C4D8);font-weight:600;text-align:left'
        : 'border:1px solid var(--zv-line, #1B3558);padding:8px 12px;background:var(--zv-card2, #0E1E34);color:var(--zv-muted, #94B8D0)'
      html += `<${tag} style="${style}">&nbsp;</${tag}>`
    }
    html += '</tr>'
  }
  html += '</tbody></table><p><br></p>'
  document.execCommand('insertHTML', false, html)
}

function tableCmd(action) {
  const sel = window.getSelection()
  if (!sel?.anchorNode) return
  let cell = sel.anchorNode
  while (cell && !['TD','TH'].includes(cell.nodeName)) cell = cell.parentNode
  if (!cell) return
  const row = cell.parentNode
  const table = row?.parentNode?.parentNode
  if (action === 'deleteTable' && table) { table.remove(); return }
  if (action === 'addRow' && row) {
    const newRow = document.createElement('tr')
    for (let i = 0; i < row.cells.length; i++) {
      const td = document.createElement('td')
      td.style.cssText = 'border:1px solid var(--zv-line, #1B3558);padding:8px 12px;background:var(--zv-card2, #0E1E34);color:var(--zv-muted, #94B8D0)'
      td.innerHTML = '&nbsp;'
      newRow.appendChild(td)
    }
    row.parentNode.insertBefore(newRow, row.nextSibling)
  }
  if (action === 'addCol' && table) {
    Array.from(table.rows).forEach((r, ri) => {
      const cellIdx = Array.from(row.cells).indexOf(cell)
      const newCell = document.createElement(ri === 0 ? 'th' : 'td')
      newCell.style.cssText = ri === 0
        ? 'border:1px solid var(--zv-line, #1B3558);padding:8px 12px;background:var(--zv-card, #112240);color:var(--zv-cyan, #48C4D8);font-weight:600'
        : 'border:1px solid var(--zv-line, #1B3558);padding:8px 12px;background:var(--zv-card2, #0E1E34);color:var(--zv-muted, #94B8D0)'
      newCell.innerHTML = '&nbsp;'
      r.insertBefore(newCell, r.cells[cellIdx])
    })
  }
}

onMounted(() => loadDashboard())
</script>

<style>
/* Editor placeholder */
.editor-area:empty:before {
  content: attr(data-placeholder);
  color: var(--fv-text-muted, var(--zv-muted, #6B96B8));
  pointer-events: none;
}

/* Prose styles inside rendered notes and editor — ZAVERO palette */
.prose-zavero h1, .editor-area h1 { font-size:1.4em; font-weight:700; color:var(--zv-ink, #F1F5F9); margin:12px 0 6px; }
.prose-zavero h2, .editor-area h2 { font-size:1.2em; font-weight:700; color:var(--zv-muted, #94B8D0); margin:10px 0 4px; }
.prose-zavero h3, .editor-area h3 { font-size:1.05em; font-weight:600; color:var(--zv-muted, #6B96B8); margin:8px 0 4px; }
.prose-zavero p,  .editor-area p  { margin: 4px 0; }
.prose-zavero ul, .editor-area ul { list-style:disc; padding-left:1.5rem; margin:6px 0; color:var(--zv-muted, #94B8D0); }
.prose-zavero ol, .editor-area ol { list-style:decimal; padding-left:1.5rem; margin:6px 0; color:var(--zv-muted, #94B8D0); }
.prose-zavero blockquote, .editor-area blockquote {
  border-left: 3px solid var(--zv-teal, #1490A8);
  padding-left: 12px;
  color: var(--zv-muted, #6B96B8);
  font-style: italic;
  margin: 8px 0;
}
.prose-zavero table, .editor-area table { border-collapse:collapse; width:100%; margin:8px 0; }
.prose-zavero td, .prose-zavero th,
.editor-area td, .editor-area th    { border:1px solid var(--zv-line, var(--zv-line, #1B3558)); padding:8px 12px; }
.prose-zavero th, .editor-area th   { background:var(--zv-card, #112240); color:var(--zv-cyan, #48C4D8); font-weight:600; }
.prose-zavero td, .editor-area td   { background:var(--zv-card2, #0E1E34); color:var(--zv-muted, var(--zv-muted, #94B8D0)); }
.editor-area:focus { outline: none; }
</style>