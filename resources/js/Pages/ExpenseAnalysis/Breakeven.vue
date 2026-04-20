<template>
  <Head :title="`Breakeven Analysis — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen fv-bg fv-text-primary">

      <!-- ── HEADER ── -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex items-center justify-between">
            <div>
              <Link :href="`/portfolio-companies/${company.id}`"
                class="flex items-center gap-2 text-sm fv-text-muted hover:fv-text-primary transition-colors mb-2 w-fit">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
                Back to {{ company.name }}
              </Link>
              <h1 class="text-2xl font-bold fv-text-primary">📊 Breakeven Analysis</h1>
              <p class="fv-text-muted text-sm mt-1">{{ company.name }} — Fixed vs Variable cost classification using correlation with revenue</p>
            </div>
            <div class="flex gap-2">
              <a :href="`/companies/${company.id}/expenses`"
                class="fv-btn-secondary px-4 py-2 rounded-lg text-sm font-medium transition-colors">Dashboard</a>
              <a :href="`/companies/${company.id}/expenses/reports`"
                class="fv-btn-secondary px-4 py-2 rounded-lg text-sm font-medium transition-colors">Reports</a>
              <span class="fv-btn-gold px-4 py-2 rounded-lg text-sm font-medium">Breakeven</span>
            </div>
          </div>

          <!-- Date Range + Run -->
          <div class="flex items-center gap-4 mt-5 flex-wrap">
            <div class="flex items-center gap-3 fv-card-bg fv-border rounded-xl px-4 py-2.5">
              <svg class="w-4 h-4 text-[var(--fv-blue)] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
              </svg>
              <input type="date" v-model="dateFrom" :min="minDate" :max="maxDate"
                class="bg-transparent fv-text-primary text-sm focus:outline-none"/>
              <span class="fv-text-muted">→</span>
              <input type="date" v-model="dateTo" :min="minDate" :max="maxDate"
                class="bg-transparent fv-text-primary text-sm focus:outline-none"/>
            </div>
            <button @click="calculate" :disabled="loading"
              class="flex items-center gap-2 bg-[var(--fv-blue)] hover:bg-[var(--fv-blue-hover)] disabled:opacity-50 text-white text-sm font-medium px-5 py-2.5 rounded-xl transition-colors">
              <svg v-if="loading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
              </svg>
              {{ loading ? 'Calculating...' : 'Calculate Breakeven' }}
            </button>
          </div>
        </div>
      </div>

      <!-- ── NO SALES WARNING ── -->
      <div v-if="!hasRevenues" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <div class="fv-card border-yellow-700/60 bg-yellow-950/20 p-5 flex items-start gap-3">
          <svg class="w-5 h-5 text-yellow-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
          </svg>
          <div>
            <p class="text-yellow-300 font-semibold text-sm">Sales data required for full breakeven calculation</p>
            <p class="text-yellow-400/70 text-xs mt-1">To classify expenses as Fixed vs Variable, the system computes the Pearson correlation between each expense item and monthly revenue. Without sales data, the correlation cannot be calculated and all expenses will be shown as Fixed. Please upload sales data first for accurate results.</p>
          </div>
        </div>
      </div>

      <!-- ── HOW IT WORKS — INFO BOX ── -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
        <div class="fv-card border-[var(--fv-blue-border)] bg-[var(--fv-blue-dim)] p-5">
          <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest mb-2">How Classification Works</p>
          <p class="fv-text-muted text-sm leading-relaxed">
            The system computes the <strong class="fv-text-primary">Pearson correlation coefficient (r)</strong> between each expense item's monthly spending and monthly revenue.
            If <strong class="text-emerald-400">r ≥ 0.65</strong>, the expense moves with revenue → classified as
            <strong class="text-[var(--fv-gold)]">Variable</strong>.
            If <strong class="text-[var(--fv-blue)]">r &lt; 0.65</strong>, the expense is independent → classified as
            <strong class="text-[var(--fv-blue)]">Fixed</strong>.
            Breakeven Revenue = Fixed Costs ÷ Contribution Margin Ratio, where CM Ratio = (Revenue − Variable Costs) ÷ Revenue.
          </p>
        </div>
      </div>

      <!-- ── MAIN CONTENT ── -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12 space-y-8">

        <!-- Placeholder before calculation -->
        <div v-if="!result" class="fv-card border-dashed p-16 text-center">
          <svg class="w-12 h-12 text-[var(--fv-border)] mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
          </svg>
          <p class="fv-text-muted text-sm">Select a date range and click <strong class="fv-text-primary">Calculate Breakeven</strong></p>
          <p class="text-[var(--fv-text-label)] text-xs mt-1">The system will automatically classify each expense as Fixed or Variable using statistical correlation with revenue.</p>
        </div>

        <!-- ── RESULTS ── -->
        <template v-else>

          <!-- ══════════════════════════════════════════════════
               SECTION 1: BREAKEVEN SUMMARY CARDS
          ═══════════════════════════════════════════════════ -->
          <div>
            <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest mb-4">Breakeven Summary</p>
            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">

              <!-- Total Revenue -->
              <div class="fv-card p-4 relative overflow-hidden">
                <div class="absolute top-0 right-0 w-16 h-16 bg-[var(--fv-blue)]/5 rounded-full -translate-y-4 translate-x-4"></div>
                <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Total Revenue</p>
                <p class="text-xl font-bold text-[var(--fv-blue)]">{{ fmt(result.total_revenue) }}</p>
              </div>

              <!-- Fixed Costs -->
              <div class="fv-card p-4 relative overflow-hidden">
                <div class="absolute top-0 right-0 w-16 h-16 bg-[var(--fv-blue)]/5 rounded-full -translate-y-4 translate-x-4"></div>
                <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Fixed Costs</p>
                <p class="text-xl font-bold fv-text-primary">{{ fmt(result.fixed_total) }}</p>
                <p class="text-xs fv-text-muted mt-0.5">{{ fixedPct }}% of expenses</p>
              </div>

              <!-- Variable Costs -->
              <div class="fv-card p-4 relative overflow-hidden">
                <div class="absolute top-0 right-0 w-16 h-16 bg-[var(--fv-gold)]/5 rounded-full -translate-y-4 translate-x-4"></div>
                <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Variable Costs</p>
                <p class="text-xl font-bold text-[var(--fv-gold)]">{{ fmt(result.variable_total) }}</p>
                <p class="text-xs fv-text-muted mt-0.5">{{ variablePct }}% of expenses</p>
              </div>

              <!-- CM Ratio -->
              <div class="fv-card p-4 relative overflow-hidden">
                <div class="absolute top-0 right-0 w-16 h-16 bg-purple-600/5 rounded-full -translate-y-4 translate-x-4"></div>
                <p class="text-xs fv-text-label uppercase tracking-widest mb-1">CM Ratio</p>
                <p class="text-xl font-bold text-purple-400">
                  {{ result.cm_ratio !== null ? result.cm_ratio + '%' : 'N/A' }}
                </p>
                <p class="text-xs fv-text-muted mt-0.5">Contribution Margin</p>
              </div>

              <!-- Breakeven Revenue -->
              <div class="fv-card p-4 relative overflow-hidden"
                :class="breakEvenStatus === 'healthy' ? 'border-emerald-700/60' : breakEvenStatus === 'caution' ? 'border-[var(--fv-gold)]/60' : 'border-red-700/60'">
                <div class="absolute top-0 right-0 w-16 h-16 rounded-full -translate-y-4 translate-x-4"
                  :class="breakEvenStatus === 'healthy' ? 'bg-emerald-600/5' : breakEvenStatus === 'caution' ? 'bg-[var(--fv-gold)]/5' : 'bg-red-600/5'"></div>
                <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Breakeven Revenue</p>
                <p class="text-xl font-bold"
                  :class="breakEvenStatus === 'healthy' ? 'text-emerald-400' : breakEvenStatus === 'caution' ? 'text-[var(--fv-gold)]' : 'text-red-400'">
                  {{ result.breakeven_revenue !== null ? fmt(result.breakeven_revenue) : 'N/A' }}
                </p>
                <p class="text-xs fv-text-muted mt-0.5">
                  {{ result.breakeven_pct !== null ? result.breakeven_pct + '% of revenue' : '' }}
                </p>
              </div>

              <!-- Safety Margin -->
              <div class="fv-card p-4 relative overflow-hidden">
                <div class="absolute top-0 right-0 w-16 h-16 bg-emerald-600/5 rounded-full -translate-y-4 translate-x-4"></div>
                <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Safety Margin</p>
                <p class="text-xl font-bold"
                  :class="(result.safety_margin ?? 0) >= 0 ? 'text-emerald-400' : 'text-red-400'">
                  {{ result.safety_margin !== null ? fmt(result.safety_margin) : 'N/A' }}
                </p>
                <p class="text-xs fv-text-muted mt-0.5">
                  {{ result.safety_margin_pct !== null ? Math.abs(result.safety_margin_pct) + '%' + ((result.safety_margin_pct ?? 0) >= 0 ? ' above breakeven' : ' below breakeven') : '' }}
                </p>
              </div>

            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               SECTION 2: VISUAL BREAKEVEN CHART (Horizontal Bar)
          ═══════════════════════════════════════════════════ -->
          <div v-if="result.breakeven_revenue !== null" class="fv-card p-6">
            <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest mb-6">Revenue vs Breakeven Point</p>

            <!-- Bar visualization -->
            <div class="space-y-5">
              <!-- Fixed Costs bar -->
              <div>
                <div class="flex justify-between items-center mb-1.5">
                  <span class="text-xs fv-text-muted font-medium">Fixed Costs</span>
                  <span class="text-xs fv-text-primary font-semibold">{{ fmt(result.fixed_total) }}</span>
                </div>
                <div class="w-full bg-[var(--fv-bg-hover)] rounded-full h-5 relative overflow-hidden">
                  <div class="h-5 bg-[var(--fv-blue)] rounded-full transition-all duration-700"
                    :style="`width: ${Math.min(fixedPctOfRev, 100)}%`"></div>
                  <span class="absolute right-2 top-0 h-5 flex items-center text-xs fv-text-muted">{{ fixedPctOfRev }}% of revenue</span>
                </div>
              </div>

              <!-- Variable Costs bar -->
              <div>
                <div class="flex justify-between items-center mb-1.5">
                  <span class="text-xs fv-text-muted font-medium">Variable Costs</span>
                  <span class="text-xs fv-text-primary font-semibold">{{ fmt(result.variable_total) }}</span>
                </div>
                <div class="w-full bg-[var(--fv-bg-hover)] rounded-full h-5 relative overflow-hidden">
                  <div class="h-5 bg-[var(--fv-gold)] rounded-full transition-all duration-700"
                    :style="`width: ${Math.min(variablePctOfRev, 100)}%`"></div>
                  <span class="absolute right-2 top-0 h-5 flex items-center text-xs fv-text-muted">{{ variablePctOfRev }}% of revenue</span>
                </div>
              </div>

              <!-- Breakeven line -->
              <div>
                <div class="flex justify-between items-center mb-1.5">
                  <span class="text-xs font-semibold text-[var(--fv-gold)]">Breakeven Revenue</span>
                  <span class="text-xs text-[var(--fv-gold)] font-semibold">{{ fmt(result.breakeven_revenue) }}</span>
                </div>
                <div class="w-full bg-[var(--fv-bg-hover)] rounded-full h-5 relative overflow-hidden">
                  <div class="h-5 rounded-full transition-all duration-700"
                    :class="breakEvenStatus === 'healthy' ? 'bg-emerald-500/60' : 'bg-[var(--fv-gold)]/60'"
                    :style="`width: ${Math.min(result.breakeven_pct, 100)}%`"></div>
                  <!-- Actual revenue line marker -->
                  <div class="absolute top-0 right-0 h-5 w-px bg-white/60"></div>
                  <span class="absolute right-2 top-0 h-5 flex items-center text-xs text-[var(--fv-gold)] font-semibold">
                    {{ result.breakeven_pct }}% of revenue
                  </span>
                </div>
              </div>

              <!-- Actual Revenue bar (always 100%) -->
              <div>
                <div class="flex justify-between items-center mb-1.5">
                  <span class="text-xs fv-text-muted font-medium">Actual Revenue</span>
                  <span class="text-xs text-[var(--fv-blue)] font-semibold">{{ fmt(result.total_revenue) }}</span>
                </div>
                <div class="w-full bg-[var(--fv-bg-hover)] rounded-full h-5 overflow-hidden">
                  <div class="h-5 bg-[var(--fv-blue)]/40 border border-[var(--fv-blue)] rounded-full w-full flex items-center px-3">
                    <span class="text-xs text-[var(--fv-blue)] font-medium">100%</span>
                  </div>
                </div>
              </div>
            </div>

            <!-- Status badge -->
            <div class="mt-6 flex items-center gap-3">
              <span class="text-xs font-semibold px-3 py-1.5 rounded-full"
                :class="{
                  'bg-emerald-900/60 text-emerald-400 border border-emerald-700': breakEvenStatus === 'healthy',
                  'bg-[var(--fv-gold)]/10 text-[var(--fv-gold)] border border-[var(--fv-gold)]': breakEvenStatus === 'caution',
                  'bg-red-900/60 text-red-400 border border-red-700': breakEvenStatus === 'at_risk',
                }">
                {{ breakEvenStatus === 'healthy' ? '✅ Healthy — Revenue well above breakeven' : breakEvenStatus === 'caution' ? '⚠️ Caution — Close to breakeven point' : '🚨 At Risk — Revenue below breakeven' }}
              </span>
              <span v-if="result.safety_margin_pct !== null" class="text-xs fv-text-muted">
                Safety margin: {{ result.safety_margin_pct }}%
              </span>
            </div>
          </div>

          <!-- No breakeven possible -->
          <div v-else class="fv-card border-yellow-700/60 bg-yellow-950/20 p-6 text-center">
            <p class="text-[var(--fv-gold)] font-semibold">Cannot Calculate Breakeven</p>
            <p class="fv-text-muted text-sm mt-1">
              The Contribution Margin Ratio is zero or negative — variable costs equal or exceed revenue.
              Check if sales data exists for this period.
            </p>
          </div>

          <!-- ══════════════════════════════════════════════════
               SECTION 3: EXPENSE ITEM CLASSIFICATION TABLE
          ═══════════════════════════════════════════════════ -->
          <div class="fv-card overflow-hidden">

            <!-- Table Header with filters -->
            <div class="px-6 py-4 border-b fv-border flex items-center justify-between flex-wrap gap-3">
              <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest">Expense Item Classification</p>
              <div class="flex items-center gap-3">
                <!-- Filter buttons -->
                <div class="flex items-center fv-card-bg rounded-lg p-0.5">
                  <button @click="filterNature = 'all'"
                    :class="filterNature === 'all' ? 'bg-[var(--fv-bg-hover)] fv-text-primary' : 'fv-text-muted hover:fv-text-primary'"
                    class="text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                    All ({{ result.items.length }})
                  </button>
                  <button @click="filterNature = 'fixed'"
                    :class="filterNature === 'fixed' ? 'bg-[var(--fv-bg-hover)] fv-text-primary' : 'fv-text-muted hover:fv-text-primary'"
                    class="text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                    Fixed ({{ fixedCount }})
                  </button>
                  <button @click="filterNature = 'variable'"
                    :class="filterNature === 'variable' ? 'bg-[var(--fv-bg-hover)] fv-text-primary' : 'fv-text-muted hover:fv-text-primary'"
                    class="text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                    Variable ({{ variableCount }})
                  </button>
                </div>
                <!-- Legend -->
                <div class="flex items-center gap-3 text-xs fv-text-muted">
                  <span class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-[var(--fv-blue)] inline-block"></span> Fixed
                  </span>
                  <span class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-[var(--fv-gold)] inline-block"></span> Variable
                  </span>
                </div>
              </div>
            </div>

            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="bg-[var(--fv-blue-dim)] border-b fv-border">
                    <th class="text-left text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Category</th>
                    <th class="text-left text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Expense Item</th>
                    <th class="text-right text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Total Amount</th>
                    <th class="text-center text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Correlation (r)</th>
                    <th class="text-center text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Classification</th>
                    <th class="text-right text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">% of Total Expense</th>
                  </tr>
                </thead>
                <tbody class="divide-y fv-divider">
                  <tr v-for="(item, i) in filteredItems" :key="i"
                    :class="i % 2 === 0 ? '' : 'bg-[var(--fv-bg-hover)]'"
                    class="hover:bg-[var(--fv-bg-hover)] transition-colors">
                    <td class="px-5 py-3 fv-text-muted text-xs">{{ item.category }}</td>
                    <td class="px-5 py-3 fv-text-primary font-medium">{{ item.item }}</td>
                    <td class="px-5 py-3 text-right fv-text-primary font-semibold">{{ fmt(item.total) }}</td>
                    <td class="px-5 py-3 text-center">
                      <span v-if="item.correlation !== null" class="font-mono text-xs"
                        :class="{
                          'text-[var(--fv-gold)]': item.correlation >= 0.65,
                          'text-[var(--fv-blue)]': item.correlation >= 0.3 && item.correlation < 0.65,
                          'fv-text-muted': item.correlation < 0.3
                        }">
                        {{ item.correlation >= 0 ? '+' : '' }}{{ item.correlation }}
                      </span>
                      <span v-else class="fv-text-muted text-xs italic">No sales data</span>
                    </td>
                    <td class="px-5 py-3 text-center">
                      <span class="text-xs font-semibold px-3 py-1 rounded-full"
                        :class="item.nature === 'variable'
                          ? 'bg-[var(--fv-gold-dim)] text-[var(--fv-gold)] border border-[var(--fv-gold-border)]'
                          : 'bg-[var(--fv-blue-dim)] text-[var(--fv-blue)] border border-[var(--fv-blue-border)]'">
                        {{ item.nature === 'variable' ? '📈 Variable' : '📌 Fixed' }}
                      </span>
                    </td>
                    <td class="px-5 py-3 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <div class="w-16 bg-[var(--fv-bg-hover)] rounded-full h-1.5">
                          <div class="h-1.5 rounded-full"
                            :class="item.nature === 'variable' ? 'bg-[var(--fv-gold)]' : 'bg-[var(--fv-blue)]'"
                            :style="`width:${Math.min(result.total_expense > 0 ? (item.total/result.total_expense*100) : 0, 100)}%`">
                          </div>
                        </div>
                        <span class="fv-text-muted text-xs w-10 text-right">
                          {{ result.total_expense > 0 ? (item.total/result.total_expense*100).toFixed(1) : 0 }}%
                        </span>
                      </div>
                    </td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr class="border-t-2 border-[var(--fv-border)] bg-[var(--fv-bg-hover)]">
                    <td colspan="2" class="px-5 py-3 fv-text-primary font-bold">Total</td>
                    <td class="px-5 py-3 text-right fv-text-primary font-bold">{{ fmt(result.total_expense) }}</td>
                    <td colspan="3" class="px-5 py-3"></td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               SECTION 4: CATEGORY SUMMARY
          ═══════════════════════════════════════════════════ -->
          <div class="fv-card overflow-hidden">
            <div class="px-6 py-4 border-b fv-border">
              <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest">Fixed vs Variable by Category</p>
            </div>
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="bg-[var(--fv-blue-dim)] border-b fv-border">
                    <th class="text-left text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Category</th>
                    <th class="text-right text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Fixed</th>
                    <th class="text-right text-xs font-semibold text-[var(--fv-gold)] uppercase tracking-widest px-5 py-3">Variable</th>
                    <th class="text-right text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Total</th>
                    <th class="text-center text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Fixed %</th>
                    <th class="text-center text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-5 py-3">Variable %</th>
                  </tr>
                </thead>
                <tbody class="divide-y fv-divider">
                  <tr v-for="(cat, i) in categorySummary" :key="cat.category"
                    :class="i % 2 === 0 ? '' : 'bg-[var(--fv-bg-hover)]'"
                    class="hover:bg-[var(--fv-bg-hover)] transition-colors">
                    <td class="px-5 py-3 fv-text-primary font-medium">{{ cat.category }}</td>
                    <td class="px-5 py-3 text-right text-[var(--fv-blue)]">{{ fmt(cat.fixed) }}</td>
                    <td class="px-5 py-3 text-right text-[var(--fv-gold)]">{{ fmt(cat.variable) }}</td>
                    <td class="px-5 py-3 text-right fv-text-primary font-semibold">{{ fmt(cat.total) }}</td>
                    <td class="px-5 py-3 text-center">
                      <div class="flex items-center justify-center gap-2">
                        <div class="w-20 bg-[var(--fv-bg-hover)] rounded-full h-2 overflow-hidden">
                          <div class="h-2 bg-[var(--fv-blue)] rounded-full"
                            :style="`width:${cat.total > 0 ? (cat.fixed/cat.total*100).toFixed(0) : 0}%`"></div>
                        </div>
                        <span class="text-[var(--fv-blue)] text-xs w-10 text-left">{{ cat.total > 0 ? (cat.fixed/cat.total*100).toFixed(0) : 0 }}%</span>
                      </div>
                    </td>
                    <td class="px-5 py-3 text-center">
                      <div class="flex items-center justify-center gap-2">
                        <div class="w-20 bg-[var(--fv-bg-hover)] rounded-full h-2 overflow-hidden">
                          <div class="h-2 bg-[var(--fv-gold)] rounded-full"
                            :style="`width:${cat.total > 0 ? (cat.variable/cat.total*100).toFixed(0) : 0}%`"></div>
                        </div>
                        <span class="text-[var(--fv-gold)] text-xs w-10 text-left">{{ cat.total > 0 ? (cat.variable/cat.total*100).toFixed(0) : 0 }}%</span>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- ══════════════════════════════════════════════════
               SECTION 5: BREAKEVEN FORMULA EXPLAINER
          ═══════════════════════════════════════════════════ -->
          <div class="fv-card p-6">
            <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest mb-5">Breakeven Formula Breakdown</p>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-center">

              <div class="fv-card-bg fv-border rounded-xl p-4">
                <p class="text-xs fv-text-label mb-2 uppercase tracking-widest">Step 1</p>
                <p class="text-xs fv-text-muted">Contribution Margin</p>
                <p class="text-sm fv-text-primary font-mono mt-1">Revenue − Variable</p>
                <p class="text-lg font-bold text-purple-400 mt-2">{{ fmt(result.total_revenue - result.variable_total) }}</p>
              </div>

              <div class="fv-card-bg fv-border rounded-xl p-4">
                <p class="text-xs fv-text-label mb-2 uppercase tracking-widest">Step 2</p>
                <p class="text-xs fv-text-muted">CM Ratio</p>
                <p class="text-sm fv-text-primary font-mono mt-1">CM ÷ Revenue</p>
                <p class="text-lg font-bold text-purple-400 mt-2">{{ result.cm_ratio !== null ? result.cm_ratio + '%' : 'N/A' }}</p>
              </div>

              <div class="fv-card-bg fv-border rounded-xl p-4">
                <p class="text-xs fv-text-label mb-2 uppercase tracking-widest">Step 3</p>
                <p class="text-xs fv-text-muted">Breakeven Revenue</p>
                <p class="text-sm fv-text-primary font-mono mt-1">Fixed ÷ CM Ratio</p>
                <p class="text-lg font-bold text-[var(--fv-gold)] mt-2">{{ result.breakeven_revenue !== null ? fmt(result.breakeven_revenue) : 'N/A' }}</p>
              </div>

              <div class="fv-card-bg fv-border rounded-xl p-4">
                <p class="text-xs fv-text-label mb-2 uppercase tracking-widest">Result</p>
                <p class="text-xs fv-text-muted">Safety Margin</p>
                <p class="text-sm fv-text-primary font-mono mt-1">Revenue − Breakeven</p>
                <p class="text-lg font-bold mt-2"
                  :class="(result.safety_margin ?? 0) >= 0 ? 'text-emerald-400' : 'text-red-400'">
                  {{ result.safety_margin !== null ? fmt(result.safety_margin) : 'N/A' }}
                </p>
              </div>

            </div>
          </div>

        </template>

      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:     Object,
  defaultFrom: String,
  defaultTo:   String,
  minDate:     String,
  maxDate:     String,
  hasRevenues:    Boolean,
})

const loading     = ref(false)
const result      = ref(null)
const filterNature = ref('all')

const dateFrom = ref(props.defaultFrom ?? props.minDate ?? '')
const dateTo   = ref(props.defaultTo   ?? props.maxDate ?? '')

// ── Computed helpers ──

const breakEvenStatus = computed(() => {
  if (!result.value || result.value.breakeven_pct === null) return 'healthy'
  const pct = result.value.breakeven_pct
  if (pct <= 80) return 'healthy'
  if (pct <= 100) return 'caution'
  return 'at_risk'
})

const fixedPct = computed(() => {
  if (!result.value || result.value.total_expense === 0) return 0
  return Math.round(result.value.fixed_total / result.value.total_expense * 100)
})

const variablePct = computed(() => {
  if (!result.value || result.value.total_expense === 0) return 0
  return Math.round(result.value.variable_total / result.value.total_expense * 100)
})

const fixedPctOfRev = computed(() => {
  if (!result.value || result.value.total_revenue === 0) return 0
  return Math.round(result.value.fixed_total / result.value.total_revenue * 100)
})

const variablePctOfRev = computed(() => {
  if (!result.value || result.value.total_revenue === 0) return 0
  return Math.round(result.value.variable_total / result.value.total_revenue * 100)
})

const fixedCount = computed(() =>
  result.value ? result.value.items.filter(i => i.nature === 'fixed').length : 0
)
const variableCount = computed(() =>
  result.value ? result.value.items.filter(i => i.nature === 'variable').length : 0
)

const filteredItems = computed(() => {
  if (!result.value) return []
  if (filterNature.value === 'all') return result.value.items
  return result.value.items.filter(i => i.nature === filterNature.value)
})

// Build per-category summary from items list
const categorySummary = computed(() => {
  if (!result.value) return []
  const map = {}
  for (const item of result.value.items) {
    if (!map[item.category]) {
      map[item.category] = { category: item.category, fixed: 0, variable: 0, total: 0 }
    }
    map[item.category].total += item.total
    if (item.nature === 'fixed') map[item.category].fixed += item.total
    else map[item.category].variable += item.total
  }
  return Object.values(map).sort((a, b) => b.total - a.total)
})

// ── Calculate ──
async function calculate() {
  loading.value = true
  result.value  = null
  filterNature.value = 'all'
  try {
    const { data } = await axios.post(
      `/companies/${props.company.id}/expenses/breakeven/calculate`,
      { date_from: dateFrom.value, date_to: dateTo.value }
    )
    result.value = data
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
}

// ── Format number ──
function fmt(val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>
