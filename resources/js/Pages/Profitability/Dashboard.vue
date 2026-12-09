<template>
  <Head :title="`Profitability — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background-color: var(--fv-bg); color: var(--fv-text-primary);">

      <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
      <div style="background-color: var(--fv-bg-header); border-bottom: 1px solid var(--fv-border);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

          <!-- Back link -->
          <Link :href="`/companies/${company.id}`"
            class="flex items-center gap-2 text-sm font-medium transition-colors mb-4 w-fit"
            style="color: var(--fv-text-muted);">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to {{ company.name }}
          </Link>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--fv-gold);">
                {{ company.name }} · Profitability
              </p>
              <h1 class="text-xl font-bold" style="color: var(--fv-text-primary);">Profitability Dashboard</h1>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">
                P&amp;L waterfall, margins &amp; trends
              </p>
            </div>

            <!-- Controls -->
            <div class="flex items-center gap-2 flex-wrap">
              <!-- Date range -->
              <div class="flex items-center gap-2 rounded-xl px-4 py-2.5"
                style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border);">
                <svg class="w-4 h-4 flex-shrink-0" style="color: var(--fv-blue);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <input v-model="dateFrom" type="date" :min="minDate" :max="maxDate"
                  class="fv-input bg-transparent border-0 text-sm focus:outline-none w-32" />
                <span class="text-xs" style="color: var(--fv-text-muted);">→</span>
                <input v-model="dateTo" type="date" :min="minDate" :max="maxDate"
                  class="fv-input bg-transparent border-0 text-sm focus:outline-none w-32" />
              </div>

              <!-- Period selector -->
              <select v-model="periodType" class="fv-select rounded-xl px-4 py-2.5 text-sm">
                <option value="month">Monthly</option>
                <option value="quarter">Quarterly</option>
                <option value="semi">Semi-Annual</option>
                <option value="year">Annual</option>
              </select>

              <!-- Apply -->
              <button @click="loadData" :disabled="loading"
                class="flex items-center gap-2 text-sm font-semibold px-6 py-2.5 rounded-xl transition-all disabled:opacity-50"
                style="background: var(--fv-blue); color: #fff;"
                onmouseover="this.style.background='var(--fv-blue-hover)'"
                onmouseout="this.style.background='var(--fv-blue)'">
                <svg v-if="loading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ loading ? 'Loading...' : 'Apply' }}
              </button>

              <!-- P&amp;L Mapping -->
              <Link :href="`/companies/${company.id}/profitability/mapping`"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2.5 rounded-xl transition-all fv-btn-gold">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                P&amp;L Mapping
              </Link>
            </div>
          </div>
        </div>
      </div>
      <!-- ── END HEADER ─────────────────────────────────────────── -->

      <!-- ── NO MAPPING WARNING ─────────────────────────────────── -->
      <div v-if="!hasMappings" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
        <div class="rounded-xl p-4 flex items-center gap-3"
          style="background: var(--fv-gold-dim); border: 1px solid var(--fv-gold-border);">
          <svg class="w-5 h-5 flex-shrink-0" style="color: var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
          </svg>
          <p class="text-sm" style="color: var(--fv-gold);">
            P&amp;L mapping not set up yet.
            <Link :href="`/companies/${company.id}/profitability/mapping`" class="underline font-semibold hover:opacity-80">
              Set it up now →
            </Link>
            All expenses will show under OpEx until mapped.
          </p>
        </div>
      </div>

      <!-- ── LOADING ─────────────────────────────────────────────── -->
      <div v-if="loading" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20 text-center">
        <svg class="animate-spin w-10 h-10 mx-auto mb-4" style="color: var(--fv-blue);" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
        </svg>
        <p class="text-sm" style="color: var(--fv-text-muted);">Calculating P&amp;L...</p>
      </div>

      <!-- ── MAIN CONTENT ────────────────────────────────────────── -->
      <div v-else-if="data" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">

        <!-- SECTION 1 — KPI CARDS -->
        <div>
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-label);">
            P&amp;L Summary — {{ dateFrom }} → {{ dateTo }}
          </p>
          <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
            <div v-for="kpi in kpiCards" :key="kpi.key"
              class="fv-card p-4 relative overflow-hidden transition-all">
              <div class="absolute top-0 right-0 w-20 h-20 rounded-full -translate-y-6 translate-x-6 opacity-10"
                :style="`background: ${kpi.color}`"></div>
              <p class="text-xs uppercase tracking-widest mb-1 font-semibold" :style="`color:${kpi.color}`">{{ kpi.label }}</p>
              <p class="text-xl font-bold" :class="kpi.amount >= 0 ? '' : 'text-red-400'">
                {{ fmt(kpi.amount) }}
              </p>
              <div class="mt-3 flex items-center gap-1.5">
                <span class="text-xs font-semibold px-3 py-1 rounded-2xl"
                  :class="kpi.margin >= 20 ? 'bg-green-950/60 text-green-400' :
                         kpi.margin >= 10 ? 'bg-yellow-950/60 text-yellow-400' :
                         kpi.margin >= 0  ? 'bg-blue-950/60 text-blue-400' :
                                            'bg-red-950/60 text-red-400'">
                  {{ kpi.margin }}% margin
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- Unmapped warning -->
        <div v-if="data.kpis.unmapped > 0"
          class="rounded-xl px-5 py-3 flex items-center gap-3 fv-card">
          <svg class="w-4 h-4 flex-shrink-0" style="color: var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M12 2a10 10 0 100 20 10 10 0 000-20z"/>
          </svg>
          <p class="text-sm" style="color: var(--fv-text-muted);">
            <span class="font-semibold" style="color: var(--fv-text-primary);">{{ fmt(data.kpis.unmapped) }}</span> in expenses has no P&amp;L mapping and is excluded from all metrics.
            <Link :href="`/companies/${company.id}/profitability/mapping`" class="underline" style="color: var(--fv-blue);">Fix mappings →</Link>
          </p>
        </div>

        <!-- SECTION 2 — P&amp;L WATERFALL TABLE -->
        <div class="fv-card overflow-hidden">
          <div class="px-6 py-4 border-b" style="border-color: var(--fv-border);">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-label);">P&amp;L Waterfall</p>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr style="border-bottom: 1px solid var(--fv-border);">
                  <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-label);">Line Item</th>
                  <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-label);">Amount</th>
                  <th class="text-right text-xs font-semibold uppercase px-6 py-3 w-28" style="color: var(--fv-text-label);"> % of Revenue</th>
                  <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-label);">Visual</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in data.waterfall" :key="row.label"
                  :class="{
                    'bg-[rgba(20,144,168,0.08)] border-b-2': row.type === 'subtotal',
                    'bg-emerald-950/20 border-b-2 border-emerald-800/30': row.type === 'net',
                    'border-b hover:bg-[var(--fv-bg-hover)]': row.type === 'deduct' || row.type === 'revenue',
                  }"
                  style="border-color: var(--fv-border);">
                  <td class="px-6 py-3">
                    <div class="flex items-center gap-2">
                      <span v-if="row.type === 'deduct'" class="text-xs" style="color: var(--fv-text-muted);">−</span>
                      <span v-else-if="row.type === 'subtotal'" class="text-xs" style="color: var(--fv-blue);">▶</span>
                      <span v-else-if="row.type === 'net'" class="text-xs" style="color: var(--zv-green, #10b981);">★</span>
                      <span :class="{
                        'font-semibold': row.type === 'subtotal' || row.type === 'net' || row.type === 'revenue',
                        'text-xs pl-2': row.type === 'deduct',
                      }" style="color: var(--fv-text-primary);">{{ row.label }}</span>
                    </div>
                  </td>
                  <td class="px-6 py-3 text-right font-semibold"
                    :class="{
                      'text-white': row.type === 'revenue' || row.type === 'subtotal',
                      'text-emerald-400': row.type === 'net' && row.value >= 0,
                      'text-red-400': row.value < 0,
                    }">
                    {{ row.value < 0 ? '(' + fmt(Math.abs(row.value)) + ')' : fmt(row.value) }}
                  </td>
                  <td class="px-6 py-3 text-right text-xs"
                    :class="{
                      'font-semibold': row.type !== 'deduct',
                      'text-green-400': row.margin >= 20 && (row.type === 'subtotal' || row.type === 'net'),
                      'text-yellow-400': row.margin < 20 && row.margin >= 10 && (row.type === 'subtotal' || row.type === 'net'),
                      'text-red-400': row.margin < 0,
                      'text-blue-400': row.type === 'revenue',
                    }">
                    {{ row.type !== 'deduct' ? row.margin + '%' : '' }}
                  </td>
                  <td class="px-6 py-3">
                    <div v-if="row.type !== 'deduct'" class="flex items-center">
                      <div class="w-32 bg-[var(--fv-border)] rounded-full h-2 overflow-hidden">
                        <div class="h-2 rounded-full transition-all"
                          :class="{
                            'bg-[var(--fv-blue)]': row.type === 'revenue',
                            'bg-green-500': row.type === 'subtotal' && row.margin >= 20,
                            'bg-yellow-500': row.type === 'subtotal' && row.margin < 20 && row.margin >= 0,
                            'bg-emerald-500': row.type === 'net' && row.value >= 0,
                            'bg-red-500': row.value < 0,
                          }"
                          :style="`width:${Math.min(Math.max(row.margin, 0), 100)}%`"></div>
                      </div>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- SECTION 3 — TREND CHART -->
        <div class="fv-card overflow-hidden">
          <div class="px-6 py-4 border-b flex items-center justify-between flex-wrap gap-3"
            style="border-color: var(--fv-border);">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-label);">Profitability Trend — All Metrics</p>
            <div class="flex items-center bg-[var(--fv-bg-input)] rounded-xl p-0.5">
              <button @click="trendMode = 'amount'; rerenderTrend()"
                :class="trendMode === 'amount' ? 'bg-[var(--fv-blue)] text-white shadow-sm' : 'text-[var(--fv-text-muted)] hover:text-[var(--fv-text-primary)]'"
                class="text-xs font-medium px-4 py-1.5 rounded-[10px] transition-all">Amount</button>
              <button @click="trendMode = 'margin'; rerenderTrend()"
                :class="trendMode === 'margin' ? 'bg-[var(--fv-blue)] text-white shadow-sm' : 'text-[var(--fv-text-muted)] hover:text-[var(--fv-text-primary)]'"
                class="text-xs font-medium px-4 py-1.5 rounded-[10px] transition-all">Margin %</button>
            </div>
          </div>
          <div class="p-6">
            <div class="rounded-2xl" style="background: var(--fv-bg); height: 380px;">
              <canvas ref="trendCanvas"></canvas>
            </div>
          </div>
          <!-- Trend table -->
          <div class="border-t overflow-x-auto" style="border-color: var(--fv-border);">
            <table class="text-sm w-full border-collapse">
              <thead>
                <tr style="background: var(--fv-bg-hover); border-bottom: 1px solid var(--fv-border);">
                  <th class="text-left text-xs font-semibold uppercase px-5 py-3 sticky left-0 min-w-36" style="color: var(--fv-text-label);">Metric</th>
                  <th v-for="p in data.trend.periods" :key="p"
                    class="text-center text-xs font-semibold uppercase px-3 py-3 whitespace-nowrap min-w-28" style="color: var(--fv-text-label);">
                    {{ p }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="metricKey in trendMetricKeys" :key="metricKey">
                  <tr class="border-b hover:bg-[var(--fv-bg-hover)] transition-colors" style="border-color: var(--fv-border);">
                    <td class="px-5 py-2.5 sticky left-0" style="background: var(--fv-bg-card);">
                      <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full flex-shrink-0" :style="`background:${metricColors[metricKey]}`"></span>
                        <span class="font-semibold text-xs" style="color: var(--fv-text-primary);">{{ metricLabels[metricKey] }}</span>
                      </div>
                    </td>
                    <td v-for="p in data.trend.periods" :key="p" class="px-3 py-2.5 text-center">
                      <div class="text-xs font-semibold" style="color: var(--fv-text-primary);">
                        {{ trendMode === 'amount'
                            ? fmt(data.trend.metrics[metricKey]?.[p]?.value ?? 0)
                            : (data.trend.metrics[metricKey]?.[p]?.margin ?? 0) + '%' }}
                      </div>
                      <div v-if="data.trend.metrics[metricKey]?.[p]?.gr !== null && data.trend.metrics[metricKey]?.[p]?.gr !== undefined"
                        class="text-xs mt-0.5"
                        :class="(data.trend.metrics[metricKey]?.[p]?.gr ?? 0) >= 0 ? 'text-green-400' : 'text-red-400'">
                        [GR {{ (data.trend.metrics[metricKey]?.[p]?.gr ?? 0) >= 0 ? '+' : '' }}{{ data.trend.metrics[metricKey]?.[p]?.gr ?? 0 }}%]
                      </div>
                      <div v-else class="text-xs mt-0.5" style="color: var(--fv-text-muted);">—</div>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- SECTION 4 — MANUAL INPUTS -->
        <div class="fv-card overflow-hidden">
          <div class="px-6 py-4 border-b flex items-center justify-between" style="border-color: var(--fv-border);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-label);">Manual Inputs — D&amp;A / Interest / Tax</p>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">Enter amounts that are not in your uploaded expense data</p>
            </div>
            <span class="text-xs italic" style="color: var(--fv-text-muted);">Auto-saved per period</span>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr style="background: var(--fv-bg-hover); border-bottom: 1px solid var(--fv-border);">
                  <th class="text-left text-xs font-semibold uppercase px-5 py-3" style="color: var(--fv-text-label);">Period</th>
                  <th class="text-right text-xs font-semibold uppercase px-5 py-3" style="color: #a855f7;">D&amp;A Amount</th>
                  <th class="text-right text-xs font-semibold uppercase px-5 py-3" style="color: var(--fv-blue);">Interest Amount</th>
                  <th class="text-right text-xs font-semibold uppercase px-5 py-3" style="color: #22d3ee;">Tax Amount</th>
                  <th class="text-center text-xs font-semibold uppercase px-5 py-3" style="color: var(--fv-text-label);">Action</th>
                </tr>
              </thead>
              <tbody class="divide-y" style="border-color: var(--fv-border);">
                <tr v-for="(row, i) in manualInputs" :key="row.period_label"
                  :class="i % 2 === 0 ? '' : 'bg-[var(--fv-bg-hover)]'">
                  <td class="px-5 py-2.5 font-medium text-xs" style="color: var(--fv-text-primary);">{{ row.period_label }}</td>
                  <td class="px-5 py-2">
                    <input type="number" v-model.number="row.da_amount" min="0" step="1"
                      class="fv-input w-full text-xs text-right" placeholder="0"/>
                  </td>
                  <td class="px-5 py-2">
                    <input type="number" v-model.number="row.interest_amount" min="0" step="1"
                      class="fv-input w-full text-xs text-right" placeholder="0"/>
                  </td>
                  <td class="px-5 py-2">
                    <input type="number" v-model.number="row.tax_amount" min="0" step="1"
                      class="fv-input w-full text-xs text-right" placeholder="0"/>
                  </td>
                  <td class="px-5 py-2 text-center">
                    <button @click="saveManual(row)" :disabled="row.saving"
                      class="text-xs px-4 py-1.5 rounded-xl font-medium transition-all"
                      :class="row.saved ? 'bg-green-700 text-green-200' : 'bg-[var(--fv-blue)] text-white hover:bg-[var(--fv-blue-hover)] disabled:opacity-50'">
                      {{ row.saving ? '...' : row.saved ? '✓ Saved' : 'Save' }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="px-6 py-4 border-t flex justify-end" style="border-color: var(--fv-border);">
            <button @click="saveAllManuals" :disabled="savingAll"
              class="flex items-center gap-2 text-sm font-semibold px-6 py-2.5 rounded-xl transition-all"
              style="background: var(--zv-green, #10b981); color: #fff;"
              onmouseover="this.style.background='#0f9c6f'" onmouseout="this.style.background='var(--zv-green, #10b981)'">
              <svg v-if="savingAll" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ savingAll ? 'Saving all...' : 'Save All &amp; Recalculate' }}
            </button>
          </div>
        </div>

        <!-- SECTION 5 — AUTO INSIGHTS -->
        <div v-if="insights.length > 0">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-label);">Auto Insights &amp; Alerts</p>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div v-for="(insight, i) in insights" :key="i"
              class="rounded-2xl border p-5 flex gap-4 transition-all"
              :class="{
                'border-green-800/40 bg-green-950/10': insight.type === 'positive',
                'border-yellow-800/40 bg-yellow-950/10': insight.type === 'warning',
                'border-red-800/40 bg-red-950/10': insight.type === 'danger',
              }">
              <span class="text-3xl flex-shrink-0 mt-px">{{ insight.icon }}</span>
              <div>
                <p class="font-semibold" style="color: var(--fv-text-primary);">{{ insight.title }}</p>
                <p class="text-sm mt-1" style="color: var(--fv-text-muted);">{{ insight.body }}</p>
              </div>
            </div>
          </div>
        </div>

        <!-- SECTION 6 — ANALYST NOTES -->
        <div>
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-label);">
            Analyst Notes
            <span class="font-normal normal-case ml-2" style="color: var(--fv-text-muted);">Saved for {{ dateFrom }} → {{ dateTo }}</span>
          </p>
          <div class="fv-card overflow-hidden">
            <div v-if="notes.length > 0" class="divide-y" style="border-color: var(--fv-border);">
              <div v-for="(n, i) in notes" :key="n.id ?? i" class="p-6">
                <div class="flex justify-between mb-4">
                  <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-2xl bg-[var(--fv-blue)] flex items-center justify-center text-white font-bold text-sm flex-shrink-0">
                      {{ (n.author ?? 'U').charAt(0).toUpperCase() }}
                    </div>
                    <div>
                      <p class="font-semibold" style="color: var(--fv-text-primary);">{{ n.author }}</p>
                      <p class="text-xs" style="color: var(--fv-text-muted);">{{ n.updated_at ? new Date(n.updated_at).toLocaleDateString('en-GB', {day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}) : '' }}</p>
                    </div>
                  </div>
                  <div class="flex gap-2">
                    <button @click="startEdit(n)" class="flex items-center gap-1 text-xs px-4 py-2 rounded-2xl transition-colors"
                      style="color: var(--fv-blue); background: rgba(20,144,168,0.1);">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                      Edit
                    </button>
                    <button @click="deleteProfNote(n.id)" class="flex items-center gap-1 text-xs px-4 py-2 rounded-2xl transition-colors"
                      style="color: var(--zv-red, #f87171); background: rgba(239,68,68,0.1);">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                      Delete
                    </button>
                  </div>
                </div>
                <div class="prose text-sm" style="color: var(--fv-text-muted);" v-html="n.note"></div>
              </div>
            </div>
            <div v-else class="px-6 py-8 text-center text-sm" style="color: var(--fv-text-muted);">
              No notes saved for this date range yet. Write one below.
            </div>

            <!-- Rich Text Editor -->
            <div class="p-6">
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color: var(--fv-text-label);">
                {{ editingNoteId ? '✏️ Editing Note' : '+ New Note' }}
                <button v-if="editingNoteId" @click="cancelEdit" class="ml-4 text-xs normal-case font-normal" style="color: var(--fv-text-muted);">Cancel</button>
              </p>

              <!-- Toolbar -->
              <div class="flex flex-wrap items-center gap-1 bg-[var(--fv-bg-input)] border border-[var(--fv-border)] rounded-t-2xl px-4 py-3">
                <!-- formatting buttons remain unchanged – they use execCommand -->
                <div class="flex items-center gap-px pr-3 border-r border-[var(--fv-border)]">
                  <button @click="profEditorCmd('bold')" class="w-8 h-8 rounded-2xl flex items-center justify-center text-sm font-bold hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">B</button>
                  <button @click="profEditorCmd('italic')" class="w-8 h-8 rounded-2xl flex items-center justify-center text-sm italic hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">I</button>
                  <button @click="profEditorCmd('underline')" class="w-8 h-8 rounded-2xl flex items-center justify-center text-sm underline hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">U</button>
                </div>
                <div class="flex items-center gap-px px-3 border-r border-[var(--fv-border)]">
                  <button @click="profEditorCmd('h1')" class="px-3 h-8 rounded-2xl text-xs font-bold hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">H1</button>
                  <button @click="profEditorCmd('h2')" class="px-3 h-8 rounded-2xl text-xs font-bold hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">H2</button>
                </div>
                <div class="flex items-center gap-px px-3 border-r border-[var(--fv-border)]">
                  <button @click="profEditorCmd('insertUnorderedList')" class="w-8 h-8 rounded-2xl flex items-center justify-center hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                  </button>
                  <button @click="profEditorCmd('insertOrderedList')" class="w-8 h-8 rounded-2xl flex items-center justify-center hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h10M7 16h10M3 8h.01M3 12h.01M3 16h.01"/></svg>
                  </button>
                </div>
                <div class="flex items-center gap-px px-3 border-r border-[var(--fv-border)]">
                  <button @click="profEditorCmd('highlight', '#fef08a')" class="w-6 h-6 rounded-2xl bg-yellow-300 border border-[var(--fv-border)] hover:scale-110"></button>
                  <button @click="profEditorCmd('highlight', '#bbf7d0')" class="w-6 h-6 rounded-2xl bg-green-300 border border-[var(--fv-border)] hover:scale-110"></button>
                  <button @click="profEditorCmd('highlight', '#fecaca')" class="w-6 h-6 rounded-2xl bg-red-300 border border-[var(--fv-border)] hover:scale-110"></button>
                  <button @click="profEditorCmd('removeHighlight')" class="w-6 h-6 rounded-2xl bg-gray-600 text-white text-xs flex items-center justify-center hover:scale-110">✕</button>
                </div>
                <div class="flex items-center gap-px pl-3">
                  <button @click="profEditorCmd('undo')" class="w-8 h-8 rounded-2xl flex items-center justify-center hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                  </button>
                  <button @click="profEditorCmd('redo')" class="w-8 h-8 rounded-2xl flex items-center justify-center hover:bg-[var(--fv-bg-hover)]" style="color: var(--fv-text-muted);">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 10H11a8 8 0 00-8 8v2M21 10l-6 6m6-6l-6-6"/></svg>
                  </button>
                </div>
              </div>

              <div ref="profEditorEl" contenteditable="true"
                class="min-h-[180px] px-5 py-5 text-sm leading-relaxed rounded-b-2xl focus:outline-none"
                style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border); border-top: 0; color: var(--fv-text-primary);"></div>

              <div class="flex items-center justify-between mt-4">
                <p class="text-xs" style="color: var(--fv-text-muted);">Rich text — bold, lists, highlights</p>
                <div class="flex items-center gap-3">
                  <span v-if="noteSaved" class="text-xs font-semibold" style="color: var(--zv-green, #10b981);">✓ Note saved</span>
                  <button @click="saveProfNote" :disabled="savingNote"
                    class="flex items-center gap-2 text-sm font-semibold px-6 py-2.5 rounded-2xl transition-all"
                    style="background: var(--zv-green, #10b981); color: #fff;"
                    onmouseover="this.style.background='#0f9c6f'" onmouseout="this.style.background='var(--zv-green, #10b981)'">
                    <svg v-if="savingNote" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                      <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                      <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                    </svg>
                    {{ savingNote ? 'Saving...' : (editingNoteId ? 'Update Note' : 'Save Note') }}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

      </div>

      <!-- ── ERROR STATE ─────────────────────────────────────────── -->
      <div v-else-if="errorMsg" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <div class="rounded-2xl p-8 text-center fv-card">
          <svg class="w-12 h-12 mx-auto mb-4" style="color: var(--zv-red, #f87171);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
          </svg>
          <p class="font-semibold mb-1" style="color: var(--zv-red, #f87171);">Could not load data</p>
          <p class="text-sm" style="color: var(--fv-text-muted);">{{ errorMsg }}</p>
          <button @click="loadData" class="mt-6 px-6 py-3 rounded-2xl text-sm font-semibold"
            style="background: var(--fv-blue); color: #fff;">
            Try Again
          </button>
        </div>
      </div>

      <!-- ── EMPTY STATE ─────────────────────────────────────────── -->
      <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20 text-center">
        <svg class="w-12 h-12 mx-auto mb-6" style="color: var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
        </svg>
        <p class="text-lg font-semibold mb-2" style="color: var(--fv-text-primary);">Select your date range and click Apply</p>
        <p class="text-sm" style="color: var(--fv-text-muted);">Your data is ready — just choose the period you want to analyse.</p>
      </div>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, nextTick } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:     Object,
  defaultFrom: String,
  defaultTo:   String,
  minDate:     String,
  maxDate:     String,
  hasMappings: Boolean,
})

// State
const loading       = ref(false)
const savingAll     = ref(false)
const data          = ref(null)
const errorMsg      = ref(null)
const insights      = ref([])
const notes         = ref([])
const savingNote    = ref(false)
const noteSaved     = ref(false)
const editingNoteId = ref(null)
const profEditorEl  = ref(null)
const dateFrom      = ref(props.defaultFrom)
const dateTo        = ref(props.defaultTo)
const periodType    = ref('month')
const trendMode     = ref('amount')
const manualInputs  = ref([])
const trendCanvas   = ref(null)

let Chart      = null
let trendChart = null

const trendMetricKeys = ['gross_profit', 'ebitda', 'ebit', 'ebt', 'net_profit']
const metricLabels = {
  gross_profit: 'Gross Profit',
  ebitda:       'EBITDA',
  ebit:         'EBIT',
  ebt:          'EBT',
  net_profit:   'Net Profit',
}
const metricColors = {
  gross_profit: '#3b82f6',
  ebitda:       '#8b5cf6',
  ebit:         '#10b981',
  ebt:          '#f59e0b',
  net_profit:   '#22d3ee',
}

// KPI cards
const kpiCards = computed(() => {
  if (!data.value) return []
  const k = data.value.kpis
  return [
    { key: 'revenue',      label: 'Revenue',      amount: k.revenue.amount,      margin: k.revenue.margin,      color: '#3b82f6' },
    { key: 'gross_profit', label: 'Gross Profit',  amount: k.gross_profit.amount, margin: k.gross_profit.margin, color: '#6366f1' },
    { key: 'ebitda',       label: 'EBITDA',        amount: k.ebitda.amount,       margin: k.ebitda.margin,       color: '#8b5cf6' },
    { key: 'ebit',         label: 'EBIT',          amount: k.ebit.amount,         margin: k.ebit.margin,         color: '#10b981' },
    { key: 'ebt',          label: 'EBT',           amount: k.ebt.amount,          margin: k.ebt.margin,          color: '#f59e0b' },
    { key: 'net_profit',   label: 'Net Profit',    amount: k.net_profit.amount,   margin: k.net_profit.margin,   color: '#22d3ee' },
  ]
})

// Chart.js loader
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

// Render trend chart (unchanged logic)
function renderTrend() {
  if (!data.value || !trendCanvas.value || !Chart) return
  if (trendChart) { trendChart.destroy(); trendChart = null }

  const ctx     = trendCanvas.value.getContext('2d')
  const periods = data.value.trend.periods
  const metrics = data.value.trend.metrics
  const key     = trendMode.value

  function alpha(hex, a) {
    const r = parseInt(hex.slice(1,3),16), g = parseInt(hex.slice(3,5),16), b = parseInt(hex.slice(5,7),16)
    return `rgba(${r},${g},${b},${a})`
  }

  const datasets = trendMetricKeys.map((mk, i) => ({
    label:                metricLabels[mk],
    data:                 periods.map(p => key === 'amount' ? (metrics[mk]?.[p]?.value ?? 0) : (metrics[mk]?.[p]?.margin ?? 0)),
    borderColor:          metricColors[mk],
    backgroundColor:      alpha(metricColors[mk], 0.08),
    pointBackgroundColor: metricColors[mk],
    pointBorderColor:     '#0C1829',
    pointRadius:          4,
    pointHoverRadius:     6,
    fill:                 i === 0,
    tension:              0.3,
    borderWidth:          2,
  }))

  trendChart = new Chart(ctx, {
    type: 'line',
    data: { labels: periods, datasets },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: '#F1F5F9', font: { size: 11 }, usePointStyle: true } },
        tooltip: {
          callbacks: {
            label: ctx => {
              const raw = ctx.raw
              return ` ${ctx.dataset.label}: ${trendMode.value === 'amount'
                ? Number(raw).toLocaleString('en-US', { maximumFractionDigits: 0 })
                : raw + '%'}`
            }
          }
        }
      },
      scales: {
        x: { ticks: { color: '#94B8D0', font: { size: 10 } }, grid: { color: '#1B3558' } },
        y: {
          ticks: {
            color: '#94B8D0',
            font: { size: 10 },
            callback: v => trendMode.value === 'amount'
              ? Number(v).toLocaleString('en-US', { notation: 'compact' })
              : v + '%'
          },
          grid: { color: '#1B3558' },
        }
      }
    }
  })
}

function rerenderTrend() {
  nextTick(() => renderTrend())
}

// Load data
async function loadData() {
  loading.value  = true
  errorMsg.value = null
  if (trendChart) { trendChart.destroy(); trendChart = null }
  data.value = null
  try {
    const res = await axios.get(`/companies/${props.company.id}/profitability/data`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value, period_type: periodType.value }
    })
    data.value = res.data
    manualInputs.value = (res.data.manual_list || []).map(row => ({
      ...row, saving: false, saved: false,
    }))
    loading.value = false
    await nextTick()
    await loadChartJs()
    await nextTick()
    setTimeout(() => renderTrend(), 100)
    loadInsights()
    loadNotes()
  } catch (e) {
    console.error(e)
    errorMsg.value = e?.response?.data?.message ?? 'Failed to load data. Check date range and try again.'
    loading.value = false
  }
}

// Manual inputs
async function saveManual(row) {
  row.saving = true; row.saved = false
  try {
    await axios.post(`/companies/${props.company.id}/profitability/manual-input`, {
      period_type: periodType.value, period_label: row.period_label,
      da_amount: row.da_amount || 0, interest_amount: row.interest_amount || 0, tax_amount: row.tax_amount || 0,
    })
    row.saved = true
    setTimeout(() => { row.saved = false }, 2500)
  } catch (e) { console.error(e) } finally { row.saving = false }
}

async function saveAllManuals() {
  savingAll.value = true
  try {
    await Promise.all(manualInputs.value.map(row =>
      axios.post(`/companies/${props.company.id}/profitability/manual-input`, {
        period_type: periodType.value, period_label: row.period_label,
        da_amount: row.da_amount || 0, interest_amount: row.interest_amount || 0, tax_amount: row.tax_amount || 0,
      })
    ))
    await loadData()
  } catch (e) { console.error(e) } finally { savingAll.value = false }
}

function fmt(val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// Insights
async function loadInsights() {
  try {
    const res = await axios.get(`/companies/${props.company.id}/profitability/insights`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    insights.value = res.data.insights || []
  } catch(e) { console.error(e) }
}

// Notes
async function loadNotes() {
  try {
    const res = await axios.get(`/companies/${props.company.id}/profitability/notes`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    notes.value = res.data.notes || []
  } catch(e) { console.error(e) }
}

function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => {
    if (profEditorEl.value) { profEditorEl.value.innerHTML = n.note; profEditorEl.value.focus() }
    setTimeout(() => profEditorEl.value?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100)
  })
}

function cancelEdit() {
  editingNoteId.value = null
  if (profEditorEl.value) profEditorEl.value.innerHTML = ''
}

async function deleteProfNote(id) {
  if (!confirm('Delete this note?')) return
  try {
    await axios.delete(`/companies/${props.company.id}/profitability/notes/${id}`)
    await loadNotes()
  } catch(e) { console.error(e) }
}

async function saveProfNote() {
  const html = profEditorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true; noteSaved.value = false
  try {
    if (editingNoteId.value) {
      await axios.put(`/companies/${props.company.id}/profitability/notes/${editingNoteId.value}`, { note: html })
    } else {
      await axios.post(`/companies/${props.company.id}/profitability/notes`, {
        date_from: dateFrom.value, date_to: dateTo.value, note: html
      })
    }
    noteSaved.value = true; editingNoteId.value = null
    if (profEditorEl.value) profEditorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => { noteSaved.value = false }, 3000)
  } catch(e) { console.error(e) } finally { savingNote.value = false }
}

function profEditorCmd(cmd, value = null) {
  const el = profEditorEl.value; if (!el) return; el.focus()
  if (cmd === 'h1') document.execCommand('formatBlock', false, 'h1')
  else if (cmd === 'h2') document.execCommand('formatBlock', false, 'h2')
  else if (cmd === 'highlight') document.execCommand('hiliteColor', false, value)
  else if (cmd === 'removeHighlight') document.execCommand('hiliteColor', false, 'transparent')
  else document.execCommand(cmd, false, value)
}
</script>
