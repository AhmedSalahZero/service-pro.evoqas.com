
<template>
  <Head :title="`Contract Reports — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background-color: var(--fv-bg); color: var(--fv-text-primary);">

      <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
      <div style="background-color: var(--fv-bg-header); border-bottom: 1px solid var(--fv-border);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

          <!-- Gold breadcrumb (kept for navigation clarity but styled to match sales theme) -->
          <nav class="flex items-center gap-1.5 text-xs mb-4" style="color: var(--fv-gold);">
            <Link :href="`/companies/${company.id}`"
              class="font-medium hover:text-[var(--fv-gold-hover)] transition-colors">
              {{ company.name }}
            </Link>
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--fv-border);">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
            </svg>
            <Link :href="route('company.contracts.index', { company: company.id })"
              class="font-medium hover:text-[var(--fv-gold-hover)] transition-colors">
              Contract Analysis
            </Link>
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--fv-border);">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
            </svg>
            <span class="font-medium" style="color: var(--fv-text-muted);">Reports</span>
          </nav>

          <div class="flex items-center justify-between gap-4">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--fv-gold);">
                {{ company.name }} · Contract Reports
              </p>
              <h1 class="text-xl font-bold" style="color: var(--fv-text-primary);">Contract Reports</h1>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">
                Build and run analytical reports on your contract portfolio data
              </p>
            </div>
            <Link :href="route('company.contracts.upload-page', { company: company.id })"
              class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg transition-all fv-btn-secondary">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
              </svg>
              Upload Data
            </Link>
          </div>
        </div>
      </div>
      <!-- ── END HEADER ─────────────────────────────────────────── -->

      <!-- ── NO DATA STATE ─────────────────────────────────────── -->
      <div v-if="!hasData" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="rounded-xl p-8 text-center"
          style="background: var(--fv-gold-dim); border: 1px solid var(--fv-gold-border);">
          <svg class="w-10 h-10 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"
            style="color: var(--fv-gold);">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
          </svg>
          <p class="font-semibold mb-1" style="color: var(--zv-amber, #FAC775);">No Contract Data Yet</p>
          <p class="text-sm mb-5" style="color: var(--fv-text-muted);">
            Upload your contract data first before running reports
          </p>
          <Link :href="route('company.contracts.upload-page', { company: company.id })"
            class="inline-flex items-center gap-2 text-sm font-semibold px-6 py-2.5 rounded-lg transition-all"
            style="background: var(--fv-blue); color: #fff;"
            onmouseover="this.style.background='var(--fv-blue-hover)'"
            onmouseout="this.style.background='var(--fv-blue)'">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
            </svg>
            Upload Data Now
          </Link>
        </div>
      </div>

      <!-- ── MAIN CONTENT ─────────────────────────────────────── -->
      <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- ── REPORT BUILDER CARD ──────────────────────────────── -->
        <div class="rounded-xl p-6 fv-card">

          <p class="text-xs font-semibold uppercase tracking-widest mb-6" style="color: var(--fv-text-label);">
            Report Builder
          </p>

          <div class="space-y-5">

            <!-- Report Type -->
            <div>
              <label class="block text-xs font-semibold uppercase tracking-widest mb-3"
                style="color: var(--fv-text-label);">Report Type</label>
              <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-7 gap-2">
                <button v-for="rt in reportTypes" :key="rt.key"
                  type="button" @click="params.report_type = rt.key"
                  class="flex flex-col items-center gap-1.5 p-3 rounded-xl border-2 cursor-pointer text-center transition-all text-xs font-semibold leading-tight"
                  :style="params.report_type === rt.key
                    ? 'border-color: var(--fv-blue); background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8);'
                    : 'border-color: var(--fv-border); background: transparent; color: var(--fv-text-muted);'">
                  {{ rt.label }}
                </button>
              </div>
            </div>

            <!-- Dates + Period + Metric -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Date From</label>
                <input v-model="params.date_from" type="date" class="fv-input w-full rounded-lg px-3 py-2.5 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Date To</label>
                <input v-model="params.date_to" type="date" class="fv-input w-full rounded-lg px-3 py-2.5 text-sm" />
              </div>
              <div v-if="showPeriodSelector">
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Period Group</label>
                <select v-model="params.period" class="fv-select w-full rounded-lg px-3 py-2.5 text-sm">
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly (Q1–Q4)</option>
                  <option value="semi_annually">Semi-Annually (H1–H2)</option>
                  <option value="annually">Annually</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Metric</label>
                <select v-model="params.metric" class="fv-select w-full rounded-lg px-3 py-2.5 text-sm">
                  <option v-for="(label, key) in metricFields" :key="key" :value="key">{{ label }}</option>
                </select>
              </div>
            </div>

            <!-- Dimension selectors -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4" v-if="showDimension1">
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">{{ dimension1Label }}</label>
                <select v-model="params.dimension1" class="fv-select w-full rounded-lg px-3 py-2.5 text-sm">
                  <template v-if="params.report_type === 'ranking'">
                    <option v-for="(label, key) in rankByFields" :key="key" :value="key">{{ label }}</option>
                  </template>
                  <template v-else>
                    <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
                  </template>
                </select>
              </div>
              <div v-if="showDimension2">
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">{{ dimension2Label }}</label>
                <select v-model="params.dimension2" class="fv-select w-full rounded-lg px-3 py-2.5 text-sm">
                  <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
                </select>
              </div>
            </div>

            <!-- Period Comparison extra dates -->
            <div v-if="params.report_type === 'period_comparison'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Compare Period From</label>
                <input v-model="params.compare_from" type="date" class="fv-input w-full rounded-lg px-3 py-2.5 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Compare Period To</label>
                <input v-model="params.compare_to" type="date" class="fv-input w-full rounded-lg px-3 py-2.5 text-sm" />
              </div>
            </div>

            <!-- Run button row -->
            <div class="flex items-center gap-3 pt-2">
              <button @click="runReport"
                :disabled="running || !params.report_type || !params.date_from || !params.date_to"
                class="flex items-center gap-2 text-sm font-semibold px-8 py-3 rounded-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed"
                style="background: var(--fv-blue); color: #fff;"
                onmouseover="this.style.background='var(--fv-blue-hover)'"
                onmouseout="this.style.background='var(--fv-blue)'">
                <svg v-if="running" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                {{ running ? 'Running...' : 'Run Report' }}
              </button>
              <button v-if="result" @click="result = null"
                class="text-sm font-medium transition-colors"
                style="color: var(--fv-text-muted);"
                onmouseover="this.style.color='var(--fv-text-primary)'"
                onmouseout="this.style.color='var(--fv-text-muted)'">
                Clear Results
              </button>
            </div>

          </div>
        </div>
        <!-- ── END REPORT BUILDER ──────────────────────────────── -->

        <!-- ── RESULTS CARD ────────────────────────────────────── -->
        <div v-if="result" class="rounded-xl overflow-hidden fv-card">

          <!-- Results header -->
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom: 1px solid var(--fv-border);">
            <div>
              <p class="font-semibold" style="color: var(--fv-text-primary);">{{ resultTitle }}</p>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">
                {{ params.date_from }} → {{ params.date_to }}
              </p>
            </div>
            <!-- Export to Excel (now uses fv-btn-gold like salesReports) -->
            <button @click="exportToExcel" :disabled="exporting"
              class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg transition-all disabled:opacity-50 fv-btn-gold">
              <svg v-if="exporting" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
              </svg>
              {{ exporting ? 'Exporting...' : 'Export to Excel' }}
            </button>
          </div>

          <!-- ── Single Dimension ── -->
          <div v-if="result.type === 'single_dimension'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr style="border-bottom: 1px solid var(--fv-border);">
                    <th class="text-left text-xs font-semibold uppercase tracking-widest px-6 py-3" style="color: var(--fv-text-muted);">#</th>
                    <th class="text-left text-xs font-semibold uppercase tracking-widest px-6 py-3" style="color: var(--fv-text-muted);">{{ fields[result.dimension] || result.dimension }}</th>
                    <th class="text-right text-xs font-semibold uppercase tracking-widest px-6 py-3" style="color: var(--fv-text-muted);">{{ metricFields[result.metric] || result.metric }}</th>
                    <th class="text-right text-xs font-semibold uppercase tracking-widest px-6 py-3" style="color: var(--fv-text-muted);">Contracts</th>
                    <th class="text-right text-xs font-semibold uppercase tracking-widest px-6 py-3" style="color: var(--fv-text-muted);">% Share</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, i) in result.rows" :key="i"
                    class="transition-colors"
                    style="border-bottom: 1px solid var(--fv-border);"
                    onmouseover="this.style.background='var(--fv-bg-hover)'"
                    onmouseout="this.style.background='transparent'">
                    <td class="px-6 py-3 text-xs" style="color: var(--fv-text-muted);">{{ i + 1 }}</td>
                    <td class="px-6 py-3 font-medium" style="color: var(--fv-text-primary);">{{ row.label }}</td>
                    <td class="px-6 py-3 text-right font-semibold" style="color: var(--zv-cyan, #48C4D8);">{{ fmt(row.value) }}</td>
                    <td class="px-6 py-3 text-right" style="color: var(--fv-text-muted);">{{ row.transactions }}</td>
                    <td class="px-6 py-3 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <div class="w-16 h-1.5 rounded-full overflow-hidden" style="background: var(--fv-border);">
                          <div class="h-full rounded-full" style="background: var(--fv-blue);"
                            :style="`width:${getShare(row.value, result.rows)}%`"></div>
                        </div>
                        <span class="text-xs w-10 text-right" style="color: var(--fv-text-muted);">
                          {{ getShare(row.value, result.rows).toFixed(1) }}%
                        </span>
                      </div>
                    </td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr style="border-top: 2px solid var(--fv-border); background: var(--fv-bg-hover);">
                    <td colspan="2" class="px-6 py-3 font-bold" style="color: var(--fv-text-primary);">Total</td>
                    <td class="px-6 py-3 text-right font-bold" style="color: var(--fv-text-primary);">
                      {{ fmt(result.rows.reduce((s,r) => s + parseFloat(r.value||0), 0)) }}
                    </td>
                    <td class="px-6 py-3 text-right font-bold" style="color: var(--fv-text-muted);">
                      {{ result.rows.reduce((s,r) => s + parseInt(r.transactions||0), 0) }}
                    </td>
                    <td class="px-6 py-3 text-right" style="color: var(--fv-text-muted);">100%</td>
                  </tr>
                </tfoot>
              </table>
            </div>
            <!-- Chart -->
            <div class="px-6 py-6" style="border-top: 1px solid var(--fv-border);">
              <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-muted);">Chart View</p>
              <div class="rounded-xl p-4" style="background: var(--fv-bg); height: 400px;">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- ── Matrix ── -->
          <div v-else-if="result.type === 'matrix'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr style="border-bottom: 1px solid var(--fv-border);">
                    <th class="text-left text-xs font-semibold uppercase px-4 py-3 sticky left-0 min-w-32"
                      style="color: var(--fv-text-muted); background: var(--fv-bg-card);">
                      {{ dimensionFields[result.dim1] || result.dim1 }}
                    </th>
                    <th v-for="col in result.columns" :key="col"
                      class="text-right text-xs font-semibold uppercase px-4 py-3 whitespace-nowrap"
                      style="color: var(--fv-text-muted);">{{ col }}</th>
                    <th class="text-right text-xs font-semibold uppercase px-4 py-3"
                      style="color: var(--fv-text-muted);">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in result.rows" :key="row.label"
                    style="border-bottom: 1px solid var(--fv-border);"
                    onmouseover="this.style.background='var(--fv-bg-hover)'"
                    onmouseout="this.style.background='transparent'">
                    <td class="px-4 py-3 font-medium sticky left-0"
                      style="color: var(--fv-text-primary); background: var(--fv-bg-card);">{{ row.label }}</td>
                    <td v-for="col in result.columns" :key="col" class="px-4 py-3 text-right"
                      :style="row[col] > 0 ? 'color: var(--zv-cyan, #48C4D8);' : 'color: var(--fv-border);'">
                      {{ row[col] > 0 ? fmt(row[col]) : '—' }}
                    </td>
                    <td class="px-4 py-3 text-right font-bold" style="color: var(--fv-text-primary);">
                      {{ fmt(result.columns.reduce((s,c) => s + (row[c] || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <!-- Chart -->
            <div class="px-6 py-6" style="border-top: 1px solid var(--fv-border);">
              <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-muted);">Chart View — Stacked Bar</p>
              <div class="rounded-xl p-4" style="background: var(--fv-bg); height: 420px;">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- ── Ranking ── -->
          <div v-else-if="result.type === 'ranking'" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr style="border-bottom: 1px solid var(--fv-border);">
                  <th class="text-left text-xs font-semibold uppercase px-6 py-3 sticky left-0"
                    style="color: var(--fv-text-muted); background: var(--fv-bg-card);">Category / Dimension</th>
                  <th v-for="r in result.num_ranks" :key="r"
                    class="text-center text-xs font-semibold uppercase px-4 py-3 whitespace-nowrap"
                    style="color: var(--fv-text-muted);">Rank {{ r }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in result.rows" :key="row.branch"
                  style="border-bottom: 1px solid var(--fv-border);"
                  onmouseover="this.style.background='var(--fv-bg-hover)'"
                  onmouseout="this.style.background='transparent'">
                  <td class="px-6 py-3 font-medium sticky left-0"
                    style="color: var(--fv-text-primary); background: var(--fv-bg-card);">{{ row.branch }}</td>
                  <td v-for="r in result.num_ranks" :key="r" class="px-4 py-3 text-center">
                    <button v-if="row.ranks[r] && row.ranks[r].count > 0"
                      @click="openRankPopup(row.branch, r, row.ranks[r])"
                      class="text-xs font-bold px-3 py-1.5 rounded-lg transition-all"
                      style="background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8); border: 1px solid var(--fv-blue-border);"
                      onmouseover="this.style.background='var(--fv-blue)'; this.style.color='#fff'"
                      onmouseout="this.style.background='var(--fv-blue-dim)'; this.style.color='var(--zv-cyan, #48C4D8)'">
                      {{ row.ranks[r].count }}
                    </button>
                    <span v-else style="color: var(--fv-border);">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- ── Customer Nature ── -->
          <div v-else-if="result.type === 'customer_nature'">
            <div class="p-6">
              <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                <div v-for="(cat, key) in result.categories" :key="key"
                  class="rounded-xl border p-4 cursor-pointer transition-opacity hover:opacity-80"
                  :style="natureBg(cat.label)"
                  @click="openNaturePopup(cat)">
                  <p class="text-xs font-semibold uppercase tracking-widest mb-1"
                    :style="`color: ${natureColor(cat.label)};`">
                    {{ natureLabel(cat.label) }}
                  </p>
                  <p class="text-4xl font-bold" style="color: var(--fv-text-primary);">{{ cat.count }}</p>
                  <p class="text-xs mt-2" :style="`color: ${natureColor(cat.label)};`">
                    {{ fmt(cat.total_sales) }}
                  </p>
                  <p class="text-xs mt-1" style="color: var(--fv-text-muted);">Click to view details</p>
                </div>
              </div>
            </div>
            <!-- Donut Chart -->
            <div class="px-6 py-6" style="border-top: 1px solid var(--fv-border);">
              <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-muted);">Customer Distribution Chart</p>
              <div class="rounded-xl p-4 flex items-center justify-center" style="background: var(--fv-bg); height: 380px;">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- ── Period Comparison ── -->
          <div v-else-if="result.type === 'period_comparison'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr style="border-bottom: 1px solid var(--fv-border);">
                    <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Label</th>
                    <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">
                      Period 1<br>
                      <span class="font-normal" style="color: var(--fv-text-muted); text-transform: none;">
                        {{ result.period1.from }} → {{ result.period1.to }}
                      </span>
                    </th>
                    <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">
                      Period 2<br>
                      <span class="font-normal" style="color: var(--fv-text-muted); text-transform: none;">
                        {{ result.period2.from }} → {{ result.period2.to }}
                      </span>
                    </th>
                    <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Change %</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in result.rows" :key="row.label"
                    style="border-bottom: 1px solid var(--fv-border);"
                    onmouseover="this.style.background='var(--fv-bg-hover)'"
                    onmouseout="this.style.background='transparent'">
                    <td class="px-6 py-3 font-medium" style="color: var(--fv-text-primary);">{{ row.label }}</td>
                    <td class="px-6 py-3 text-right" style="color: var(--fv-text-label);">{{ fmt(row.period1) }}</td>
                    <td class="px-6 py-3 text-right" style="color: var(--fv-text-label);">{{ fmt(row.period2) }}</td>
                    <td class="px-6 py-3 text-right">
                      <span v-if="row.change !== null" class="font-semibold"
                        :style="row.change >= 0 ? 'color: var(--zv-green, #34d399);' : 'color: var(--zv-red, #f87171);'">
                        {{ row.change >= 0 ? '+' : '' }}{{ row.change }}%
                      </span>
                      <span v-else style="color: var(--fv-border);">N/A</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <!-- Chart -->
            <div class="px-6 py-6" style="border-top: 1px solid var(--fv-border);">
              <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-muted);">Period Comparison Chart</p>
              <div class="rounded-xl p-4" style="background: var(--fv-bg); height: 420px;">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- ── Trend ── -->
          <div v-else-if="result.type === 'trend'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr style="border-bottom: 1px solid var(--fv-border);">
                    <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Period</th>
                    <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">{{ metricFields[result.metric] || result.metric }}</th>
                    <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">vs Previous</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, i) in result.rows" :key="i"
                    style="border-bottom: 1px solid var(--fv-border);"
                    onmouseover="this.style.background='var(--fv-bg-hover)'"
                    onmouseout="this.style.background='transparent'">
                    <td class="px-6 py-3 font-medium" style="color: var(--fv-text-primary);">{{ row.period }}</td>
                    <td class="px-6 py-3 text-right font-semibold" style="color: var(--zv-cyan, #48C4D8);">{{ fmt(row.value) }}</td>
                    <td class="px-6 py-3 text-right">
                      <span v-if="i > 0 && getTrendChange(result.rows, i) !== null" class="font-semibold"
                        :style="getTrendChange(result.rows, i) >= 0 ? 'color: var(--zv-green, #34d399);' : 'color: var(--zv-red, #f87171);'">
                        {{ getTrendChange(result.rows, i) >= 0 ? '+' : '' }}{{ getTrendChange(result.rows, i) }}%
                      </span>
                      <span v-else style="color: var(--fv-border);">—</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <!-- Line Chart -->
            <div class="px-6 py-6" style="border-top: 1px solid var(--fv-border);">
              <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-muted);">Trend Chart</p>
              <div class="rounded-xl p-4" style="background: var(--fv-bg); height: 380px;">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- ── Two Factors Trend ── -->
          <div v-else-if="result.type === 'two_factors_trend'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm border-collapse">
                <thead>
                  <tr style="border-bottom: 1px solid var(--fv-border); background: var(--fv-bg-hover);">
                    <th class="text-left text-xs font-semibold uppercase px-4 py-3 sticky left-0 min-w-48"
                      style="color: var(--fv-text-muted); background: var(--fv-bg-hover);">
                      {{ dimensionFields[result.dim1] }} / {{ dimensionFields[result.dim2] }}
                    </th>
                    <th v-for="p in result.periods" :key="p"
                      class="text-center text-xs font-semibold uppercase px-3 py-3 whitespace-nowrap min-w-28"
                      style="color: var(--fv-text-muted);">{{ p }}</th>
                    <th class="text-right text-xs font-semibold uppercase px-4 py-3" style="color: var(--fv-text-muted);">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="row in result.rows" :key="row.label">
                    <!-- Parent row -->
                    <tr class="cursor-pointer transition-colors"
                      style="border-bottom: 1px solid var(--fv-border); background: var(--fv-blue-dim);"
                      @click="toggleExpand(row.label)"
                      onmouseover="this.style.opacity='0.85'" onmouseout="this.style.opacity='1'">
                      <td class="px-4 py-2.5 sticky left-0" style="background: var(--fv-blue-dim);">
                        <div class="flex items-center gap-2">
                          <svg class="w-3 h-3 flex-shrink-0 transition-transform"
                            :class="expanded.has(row.label) ? 'rotate-90' : ''"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                            style="color: var(--zv-cyan, #48C4D8);">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                          </svg>
                          <span class="font-semibold text-xs" style="color: var(--fv-text-primary);">{{ row.label }}</span>
                        </div>
                      </td>
                      <td v-for="p in result.periods" :key="p" class="px-3 py-2.5 text-center">
                        <div class="text-xs font-semibold" style="color: var(--fv-text-primary);">{{ fmt(row.cells[p]?.value || 0) }}</div>
                        <div class="text-xs mt-0.5"
                          :style="(row.cells[p]?.gr || 0) >= 0 ? 'color: var(--zv-green, #34d399);' : 'color: var(--zv-red, #f87171);'">
                          [GR {{ (row.cells[p]?.gr || 0) >= 0 ? '+' : '' }}{{ row.cells[p]?.gr || 0 }}%]
                        </div>
                      </td>
                      <td class="px-4 py-2.5 text-right text-xs font-bold" style="color: var(--fv-text-primary);">{{ fmt(row.total) }}</td>
                    </tr>
                    <!-- Child rows -->
                    <template v-if="expanded.has(row.label)">
                      <tr v-for="child in row.children" :key="child.label"
                        style="border-bottom: 1px solid var(--fv-border);"
                        onmouseover="this.style.background='var(--fv-bg-hover)'"
                        onmouseout="this.style.background='transparent'">
                        <td class="px-4 py-2 pl-10 sticky left-0 text-xs"
                          style="color: var(--fv-text-label); background: var(--fv-bg-card);">{{ child.label }}</td>
                        <td v-for="p in result.periods" :key="p" class="px-3 py-2 text-center">
                          <div class="text-xs" style="color: var(--fv-text-label);">
                            {{ child.cells[p]?.value > 0 ? fmt(child.cells[p].value) : '—' }}
                          </div>
                          <div v-if="child.cells[p]?.value > 0" class="text-xs mt-0.5"
                            :style="(child.cells[p]?.gr || 0) >= 0 ? 'color: var(--zv-green, #34d399);' : 'color: var(--zv-red, #f87171);'">
                            [{{ (child.cells[p]?.gr || 0) >= 0 ? '+' : '' }}{{ child.cells[p]?.gr || 0 }}%]
                          </div>
                        </td>
                        <td class="px-4 py-2 text-right text-xs font-semibold" style="color: var(--fv-text-label);">{{ fmt(child.total) }}</td>
                      </tr>
                    </template>
                  </template>
                </tbody>
              </table>
            </div>
            <!-- Chart -->
            <div class="px-6 py-6" style="border-top: 1px solid var(--fv-border);">
              <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-muted);">Trend Chart — Parent Rows</p>
              <div class="rounded-xl p-4" style="background: var(--fv-bg); height: 420px;">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

        </div>
        <!-- ── END RESULTS CARD ──────────────────────────────────── -->

      </div>

      <!-- ── RANKING POPUP MODAL ────────────────────────────────── -->
      <Teleport to="body">
        <div v-if="rankPopup"
          class="fixed inset-0 flex items-center justify-center z-50 p-4"
          style="background: rgba(0,0,0,0.75);"
          @click.self="rankPopup = null">
          <div class="fv-modal rounded-2xl w-full max-w-lg">

            <div class="flex items-center justify-between px-6 py-4"
              style="border-bottom: 1px solid var(--fv-border);">
              <div>
                <p class="font-semibold" style="color: var(--fv-text-primary);">{{ rankPopup.branch }}</p>
                <p class="text-xs" style="color: var(--zv-cyan, #48C4D8);">
                  Rank {{ rankPopup.rank }} — {{ rankPopup.count }} item(s)
                </p>
              </div>
              <button @click="rankPopup = null" class="fv-action-btn">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
              </button>
            </div>

            <div class="overflow-y-auto max-h-96">
              <table class="w-full text-sm">
                <thead>
                  <tr style="border-bottom: 1px solid var(--fv-border);">
                    <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Item</th>
                    <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Value</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, i) in rankPopup.products" :key="i"
                    style="border-bottom: 1px solid var(--fv-border);"
                    onmouseover="this.style.background='var(--fv-bg-hover)'"
                    onmouseout="this.style.background='transparent'">
                    <td class="px-6 py-3" style="color: var(--fv-text-primary);">{{ item.product }}</td>
                    <td class="px-6 py-3 text-right font-semibold" style="color: var(--zv-cyan, #48C4D8);">{{ fmt(item.value) }}</td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr style="border-top: 2px solid var(--fv-border); background: var(--fv-bg-hover);">
                    <td class="px-6 py-3 font-bold" style="color: var(--fv-text-primary);">Total</td>
                    <td class="px-6 py-3 text-right font-bold" style="color: var(--fv-text-primary);">{{ fmt(rankPopup.total) }}</td>
                  </tr>
                </tfoot>
              </table>
            </div>

          </div>
        </div>
      </Teleport>

      <!-- ── CUSTOMER NATURE POPUP MODAL ────────────────────────── -->
      <Teleport to="body">
        <div v-if="naturePopup"
          class="fixed inset-0 flex items-center justify-center z-50 p-4"
          style="background: rgba(0,0,0,0.75);"
          @click.self="naturePopup = null">
          <div class="fv-modal rounded-2xl w-full max-w-2xl flex flex-col max-h-[80vh]">

            <!-- Header -->
            <div class="flex items-center justify-between px-6 py-4 flex-shrink-0"
              style="border-bottom: 1px solid var(--fv-border);">
              <div>
                <p class="font-semibold text-lg" style="color: var(--fv-text-primary);">
                  {{ natureLabel(naturePopup.label) }}
                </p>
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

            <!-- Table -->
            <div class="overflow-y-auto flex-1">
              <table class="w-full text-sm">
                <thead class="sticky top-0" style="background: var(--fv-bg-modal);">
                  <tr style="border-bottom: 1px solid var(--fv-border);">
                    <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">#</th>
                    <th class="text-left text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Customer Name</th>
                    <th class="text-right text-xs font-semibold uppercase px-6 py-3" style="color: var(--fv-text-muted);">Contract Value</th>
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
                    <td class="px-6 py-3 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <div class="w-12 h-1.5 rounded-full overflow-hidden" style="background: var(--fv-border);">
                          <div class="h-full rounded-full" style="background: var(--fv-blue);"
                            :style="`width:${customer.percentage}%`"></div>
                        </div>
                        <span class="text-xs w-12 text-right" style="color: var(--fv-text-muted);">{{ customer.percentage }}%</span>
                      </div>
                    </td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr style="border-top: 2px solid var(--fv-border); background: var(--fv-bg-hover);">
                    <td colspan="2" class="px-6 py-3 font-bold" style="color: var(--fv-text-primary);">Total</td>
                    <td class="px-6 py-3 text-right font-bold" style="color: var(--fv-text-primary);">{{ fmt(naturePopup.total_sales) }}</td>
                    <td class="px-6 py-3 text-right font-semibold" style="color: var(--fv-text-muted);">
                      {{ naturePopup.customers.reduce((s, c) => s + c.percentage, 0).toFixed(2) }}%
                    </td>
                  </tr>
                </tfoot>
              </table>
            </div>

          </div>
        </div>
      </Teleport>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:         Object,
  hasData:         Boolean,
  fields:          { type: Object, default: () => ({}) },
  dimensionFields: { type: Object, default: () => ({}) },
  metricFields:    { type: Object, default: () => ({}) },
  reportTypes:     { type: Array,  default: () => [] },
})

const running     = ref(false)
const exporting   = ref(false)
const result      = ref(null)
const rankPopup   = ref(null)
const naturePopup = ref(null)
const expanded    = ref(new Set())
const chartCanvas = ref(null)
let chartInstance = null

// Chart.js loaded from CDN (exact same as salesReports.vue)
let Chart = null
async function loadChart() {
  if (Chart) return Chart
  await new Promise((resolve, reject) => {
    if (window.Chart) { Chart = window.Chart; resolve(); return }
    const s = document.createElement('script')
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'
    s.onload = () => { Chart = window.Chart; resolve() }
    s.onerror = reject
    document.head.appendChild(s)
  })
  return Chart
}

// ── ZAVERO Azure & Gold Palette (exact match to salesReports.vue) ──
const COLORS = [
  '#1490A8','#BA7517','#48C4D8','#FAC775','#0C447C',
  '#10b981','#ef4444','#8b5cf6','#f97316','#6366f1',
  '#14b8a6','#a855f7','#fb923c','#22d3ee','#e879f9',
]
function alpha(hex, a) {
  const r = parseInt(hex.slice(1,3),16)
  const g = parseInt(hex.slice(3,5),16)
  const b = parseInt(hex.slice(5,7),16)
  return `rgba(${r},${g},${b},${a})`
}

// ── Render chart after result loads (exact same logic as salesReports.vue) ──
watch(result, async (val) => {
  if (!val) { destroyChart(); return }
  await nextTick()
  await loadChart()
  await nextTick()
  renderChart(val)
})

function destroyChart() {
  if (chartInstance) { chartInstance.destroy(); chartInstance = null }
}

function chartDefaults() {
  return {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { labels: { color: '#6B96B8', font: { size: 11 } } },
      tooltip: {
        callbacks: {
          label: ctx => ' ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 2 })
        }
      }
    },
    scales: {
      x: { ticks: { color: '#6B96B8', font: { size: 10 } }, grid: { color: '#1B3558' } },
      y: {
        ticks: {
          color: '#6B96B8', font: { size: 10 },
          callback: v => Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 })
        },
        grid: { color: '#1B3558' }
      }
    }
  }
}

function renderChart(data) {
  destroyChart()
  if (!chartCanvas.value) return
  const ctx = chartCanvas.value.getContext('2d')

  if (data.type === 'single_dimension') {
    const rows = [...data.rows].slice(0, 20)
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: rows.map(r => r.label),
        datasets: [{
          label: props.metricFields[data.metric] || data.metric,
          data: rows.map(r => parseFloat(r.value) || 0),
          backgroundColor: rows.map((_, i) => alpha(COLORS[i % COLORS.length], 0.85)),
          borderColor: rows.map((_, i) => COLORS[i % COLORS.length]),
          borderWidth: 1,
          borderRadius: 4,
        }]
      },
      options: {
        ...chartDefaults(),
        indexAxis: 'y',
        plugins: { ...chartDefaults().plugins, legend: { display: false } }
      }
    })

  } else if (data.type === 'matrix') {
    const labels = data.rows.map(r => r.label)
    const datasets = (data.columns || []).map((col, i) => ({
      label: col,
      data: data.rows.map(r => r[col] || 0),
      backgroundColor: alpha(COLORS[i % COLORS.length], 0.8),
      borderColor: COLORS[i % COLORS.length],
      borderWidth: 1,
      borderRadius: 2,
    }))
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels, datasets },
      options: {
        ...chartDefaults(),
        scales: {
          x: { stacked: true, ticks: { color: '#6B96B8', font: { size: 10 } }, grid: { color: '#1B3558' } },
          y: { stacked: true, ticks: { color: '#6B96B8', font: { size: 10 }, callback: v => Number(v).toLocaleString('en-US') }, grid: { color: '#1B3558' } }
        }
      }
    })

  } else if (data.type === 'trend') {
    const labels = data.rows.map(r => r.period)
    const values = data.rows.map(r => parseFloat(r.value) || 0)
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: {
        labels,
        datasets: [{
          label: props.metricFields[data.metric] || data.metric,
          data: values,
          borderColor: '#1490A8',
          backgroundColor: alpha('#1490A8', 0.10),
          pointBackgroundColor: '#1490A8',
          pointBorderColor: '#48C4D8',
          pointRadius: 5,
          pointHoverRadius: 7,
          fill: true,
          tension: 0.3,
        }]
      },
      options: chartDefaults()
    })

  } else if (data.type === 'two_factors_trend') {
    const labels = data.periods || []
    const datasets = (data.rows || []).map((row, i) => ({
      label: row.label,
      data: labels.map(p => row.cells[p]?.value || 0),
      borderColor: COLORS[i % COLORS.length],
      backgroundColor: alpha(COLORS[i % COLORS.length], 0.08),
      pointBackgroundColor: COLORS[i % COLORS.length],
      pointBorderColor: '#fff',
      pointRadius: 4,
      fill: false,
      tension: 0.3,
    }))
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: { labels, datasets },
      options: chartDefaults()
    })

  } else if (data.type === 'period_comparison') {
    const rows = data.rows || []
    const labels = rows.map(r => r.label)
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label: `Period 1 (${data.period1?.from} → ${data.period1?.to})`,
            data: rows.map(r => parseFloat(r.period1) || 0),
            backgroundColor: alpha('#1490A8', 0.8),
            borderColor: '#1490A8',
            borderWidth: 1,
            borderRadius: 4,
          },
          {
            label: `Period 2 (${data.period2?.from} → ${data.period2?.to})`,
            data: rows.map(r => parseFloat(r.period2) || 0),
            backgroundColor: alpha('#BA7517', 0.8),
            borderColor: '#BA7517',
            borderWidth: 1,
            borderRadius: 4,
          }
        ]
      },
      options: chartDefaults()
    })

  } else if (data.type === 'customer_nature') {
    const cats = Object.values(data.categories || {})
    chartInstance = new Chart(ctx, {
      type: 'doughnut',
      data: {
        labels: cats.map(c => natureLabel(c.label)),
        datasets: [{
          data: cats.map(c => c.count),
          backgroundColor: cats.map((_, i) => alpha(COLORS[i % COLORS.length], 0.85)),
          borderColor: cats.map((_, i) => COLORS[i % COLORS.length]),
          borderWidth: 2,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'right', labels: { color: '#6B96B8', font: { size: 11 }, padding: 16 } },
          tooltip: {
            callbacks: {
              label: ctx => ` ${ctx.label}: ${ctx.raw} customers`
            }
          }
        }
      }
    })
  }
}

// ── Rank excluded fields (contract-specific) ──
const RANK_EXCLUDED = ['contract_start_date', 'contract_end_date', 'contract_duration_months', 'renewal_count', 'fx_rate']
const rankByFields = computed(() =>
  Object.fromEntries(Object.entries(props.dimensionFields).filter(([k]) => !RANK_EXCLUDED.includes(k)))
)

const defaultDim1    = Object.keys(props.dimensionFields)[0] ?? 'service_category'
const defaultRankDim = computed(() => Object.keys(rankByFields.value)[0] ?? 'service_category')

const params = ref({
  report_type:  '',
  date_from:    '',
  date_to:      '',
  period:       'monthly',
  metric:       Object.keys(props.metricFields)[0] ?? 'value_main_currency',
  dimension1:   defaultDim1,
  dimension2:   Object.keys(props.dimensionFields)[1] ?? 'service_category',
  compare_from: '',
  compare_to:   '',
})

watch(() => params.value.report_type, (newType) => {
  if (newType === 'ranking') {
    params.value.dimension1 = defaultRankDim.value
  } else if (params.value.dimension1 === defaultRankDim.value) {
    params.value.dimension1 = defaultDim1
  }
})

const showPeriodSelector = computed(() =>
  ['trend', 'two_factors_trend'].includes(params.value.report_type)
)
const showDimension1 = computed(() =>
  ['single_dimension', 'matrix', 'ranking', 'period_comparison', 'two_factors_trend'].includes(params.value.report_type)
)
const showDimension2 = computed(() =>
  ['matrix', 'two_factors_trend'].includes(params.value.report_type)
)
const dimension1Label = computed(() => {
  const map = {
    matrix:            'Dimension 1 (Rows)',
    two_factors_trend: 'Factor 1 (Parent Rows)',
    ranking:           'Rank By',
  }
  return map[params.value.report_type] ?? 'Dimension'
})
const dimension2Label = computed(() => {
  const map = {
    matrix:            'Dimension 2 (Columns)',
    two_factors_trend: 'Factor 2 (Sub Rows)',
  }
  return map[params.value.report_type] ?? 'Dimension 2'
})

const resultTitle = computed(() => {
  const rt = props.reportTypes.find(r => r.key === params.value.report_type)
  return rt ? rt.label : 'Report Results'
})

async function runReport() {
  running.value  = true
  result.value   = null
  expanded.value = new Set()
  try {
    const { data } = await axios.post(
      route('company.contracts.store-report', { company: props.company.id }),
      params.value
    )
    result.value = data
  } catch (e) {
    console.error(e)
  } finally {
    running.value = false
  }
}

async function exportToExcel() {
  exporting.value = true
  try {
    const url = route('company.contracts.export-report', { company: props.company.id })
    const qs  = new URLSearchParams()
    Object.entries(params.value).forEach(([k, v]) => { if (v !== '' && v !== null && v !== undefined) qs.append(k, v) })
    const response = await axios.get(`${url}?${qs.toString()}`, { responseType: 'blob' })
    const blob = new Blob([response.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    const urlObj = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = urlObj
    const rt = props.reportTypes.find(r => r.key === params.value.report_type)
    link.download = `${props.company.name}_${rt?.label ?? 'report'}_${params.value.date_from}_${params.value.date_to}.xlsx`
    link.click()
    URL.revokeObjectURL(urlObj)
  } catch (e) {
    console.error(e)
  } finally {
    exporting.value = false
  }
}

function openNaturePopup(cat) { naturePopup.value = cat }

function openRankPopup(branch, rank, rankData) {
  rankPopup.value = { branch, rank, count: rankData.count, products: rankData.products, total: rankData.total }
}

function toggleExpand(label) {
  const s = new Set(expanded.value)
  s.has(label) ? s.delete(label) : s.add(label)
  expanded.value = s
}

function fmt(val) {
  const n = parseFloat(val) || 0
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function getShare(value, rows) {
  const total = rows.reduce((s, r) => s + parseFloat(r.value || 0), 0)
  return total > 0 ? (parseFloat(value) / total) * 100 : 0
}

function getTrendChange(rows, i) {
  const prev = parseFloat(rows[i - 1]?.value || 0)
  const curr = parseFloat(rows[i]?.value || 0)
  if (prev === 0) return null
  return parseFloat(((curr - prev) / prev * 100).toFixed(2))
}

// ── Customer nature styling (exact same as salesReports.vue) ──
function natureBg(label) {
  const map = {
    new:               'background: rgba(20,144,168,0.08); border-color: rgba(20,144,168,0.25);',
    repeating:         'background: rgba(16,185,129,0.08); border-color: rgba(16,185,129,0.25);',
    active:            'background: rgba(52,211,153,0.08); border-color: rgba(52,211,153,0.25);',
    stop:              'background: rgba(186,117,23,0.10); border-color: rgba(186,117,23,0.25);',
    dead:              'background: rgba(239,68,68,0.08); border-color: rgba(239,68,68,0.25);',
    stop_reactivated:  'background: rgba(139,92,246,0.08); border-color: rgba(139,92,246,0.25);',
  }
  return map[label] || `background: var(--fv-bg-hover); border-color: var(--fv-border);`
}
function natureColor(label) {
  const map = { new: '#48C4D8', repeating: '#34d399', active: '#34d399', stop: '#FAC775', dead: '#f87171', stop_reactivated: '#c084fc' }
  return map[label] || 'var(--fv-text-muted)'
}
function natureLabel(label) {
  const map = { new: 'New Customers', repeating: 'Repeating', active: 'Active (3+ yrs)', stop: 'Stop', dead: 'Dead', stop_reactivated: 'Stop Reactivated' }
  return map[label] || label
}
</script>
