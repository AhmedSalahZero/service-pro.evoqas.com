<template>
  <Head title="Expense Dashboard" />
  <AuthenticatedLayout>
    <div class="min-h-screen fv-bg fv-text-primary">

      <!-- HEADER -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex items-center justify-between">
            <div>
              <h1 class="text-2xl font-bold fv-text-primary">Expense Dashboard</h1>
              <p class="fv-text-muted text-sm mt-1">{{ company.name }}</p>
            </div>
            <div class="flex gap-2">
              <!-- Active tab -->
              <span class="px-4 py-2 rounded-lg text-sm bg-[var(--fv-blue)] text-white font-medium">Dashboard</span>

              <!-- Secondary nav buttons -->
              <a :href="`/companies/${company.id}/expenses`"
                class="fv-btn-secondary flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                ↑ Upload
              </a>
              <a :href="`/companies/${company.id}/expenses/reports`"
                class="fv-btn-secondary flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                Full Reports
              </a>

              <!-- Gold accent buttons -->
              <a :href="`/companies/${company.id}/expenses/breakeven`"
                class="fv-btn-gold flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-colors">
                📊 Breakeven
              </a>

              <!-- Azure accent buttons -->
              <a :href="`/companies/${company.id}/profitability`"
                class="flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm bg-[var(--fv-blue)] hover:bg-[var(--fv-blue-hover)] text-white font-medium transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Profitability
              </a>
              <a :href="`/companies/${company.id}/sales`"
                class="flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm bg-[var(--fv-blue)] hover:bg-[var(--fv-blue-hover)] text-white font-medium transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Sales Dashboard
              </a>
              <a :href="`/portfolio-companies/${company.id}/financial-statements`"
                class="flex items-center gap-2 bg-[var(--fv-blue)] hover:bg-[var(--fv-blue-hover)] text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Financial Statements
              </a>
            </div>
          </div>

          <!-- Date Range -->
          <div class="flex items-center gap-4 mt-5">
            <div class="flex items-center gap-3 fv-card-bg fv-border rounded-xl px-4 py-2.5">
              <svg class="w-4 h-4 text-[var(--fv-blue)] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
              </svg>
              <input type="date" v-model="dateFrom" :min="minDate" :max="maxDate"
                class="bg-transparent fv-text-primary text-sm focus:outline-none"/>
              <span class="fv-text-muted">→</span>
              <input type="date" v-model="dateTo" :min="minDate" :max="maxDate"
                class="bg-transparent fv-text-primary text-sm focus:outline-none"/>
              <button @click="loadData"
                class="ml-2 bg-[var(--fv-blue)] hover:bg-[var(--fv-blue-hover)] text-white text-xs font-medium px-3 py-1.5 rounded-lg transition-colors">
                Apply
              </button>
            </div>
            <div v-if="loading" class="flex items-center gap-2 fv-text-muted text-sm">
              <svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              Loading...
            </div>
          </div>
        </div>
      </div>

      <div v-if="!loading" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">

        <!-- ── SECTION 1: KPI CARDS ── -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
          <div class="fv-card p-4">
            <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Total Expenses</p>
            <p class="text-lg font-bold fv-text-primary">{{ fmt(kpis.total_expense) }}</p>
          </div>
          <div class="fv-card p-4">
            <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Total Revenue</p>
            <p class="text-lg font-bold text-emerald-400">{{ fmt(kpis.total_revenue) }}</p>
          </div>
          <div class="fv-card p-4">
            <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Expense / Revenue</p>
            <p class="text-lg font-bold" :class="kpis.expense_to_rev > 80 ? 'text-red-400' : kpis.expense_to_rev > 60 ? 'text-yellow-400' : 'text-emerald-400'">
              {{ kpis.expense_to_rev }}%
            </p>
          </div>
          <div class="fv-card p-4">
            <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Avg Monthly</p>
            <p class="text-lg font-bold fv-text-primary">{{ fmt(kpis.avg_monthly) }}</p>
          </div>
          <div class="fv-card p-4">
            <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Categories</p>
            <p class="text-lg font-bold fv-text-primary">{{ kpis.category_count }}</p>
          </div>
          <div class="fv-card p-4">
            <p class="text-xs fv-text-label uppercase tracking-widest mb-1">Expense Items</p>
            <p class="text-lg font-bold fv-text-primary">{{ kpis.item_count }}</p>
          </div>
        </div>

        <!-- ── SECTION 2: MONTHLY TREND LINE CHART ── -->
        <div class="fv-card p-6">
          <div class="flex items-center justify-between mb-4">
            <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest">Monthly Expense Trend</p>
            <div class="flex items-center gap-4 text-xs fv-text-muted">
              <span class="flex items-center gap-1.5"><span class="w-3 h-0.5 bg-[var(--fv-blue)] inline-block rounded"></span> Total Expense</span>
              <span class="flex items-center gap-1.5"><span class="w-3 h-0.5 bg-[var(--zv-gold, #BA7517)] inline-block rounded" style="border-top: 2px dashed var(--zv-gold, #BA7517); background: transparent; display:inline-block"></span> MoM Growth %</span>
            </div>
          </div>
          <div style="height:280px">
            <canvas ref="trendChartCanvas"></canvas>
          </div>
        </div>

        <!-- ── SECTION 3: CATEGORY BREAKDOWN ── -->
        <div class="fv-card overflow-hidden">
          <div class="px-6 py-4 border-b fv-border flex items-center justify-between">
            <p class="text-sm font-semibold fv-text-primary">Category Breakdown</p>
            <div class="flex items-center fv-card-bg rounded-lg p-0.5">
              <button @click="onBreakdownTabChange('chart')"
                :class="breakdownTab === 'chart' ? 'bg-[var(--fv-bg-hover)] fv-text-primary' : 'fv-text-muted hover:fv-text-primary'"
                class="flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                </svg>
                Chart
              </button>
              <button @click="breakdownTab = 'table'"
                :class="breakdownTab === 'table' ? 'bg-[var(--fv-bg-hover)] fv-text-primary' : 'fv-text-muted hover:fv-text-primary'"
                class="flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18M10 4v16M6 4h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2z"/>
                </svg>
                Table
              </button>
            </div>
          </div>

          <!-- Chart -->
          <div v-if="breakdownTab === 'chart'" class="p-6">
            <div style="height:300px" class="flex items-center justify-center">
              <canvas id="breakdown-donut-chart"></canvas>
            </div>
          </div>

          <!-- Table -->
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b fv-border">
                  <th class="text-left text-xs font-semibold text-[var(--fv-blue)] uppercase px-5 py-3">Category</th>
                  <th class="text-right text-xs font-semibold text-[var(--fv-blue)] uppercase px-5 py-3">Total</th>
                  <th class="text-right text-xs font-semibold text-[var(--fv-blue)] uppercase px-5 py-3">% Share</th>
                </tr>
              </thead>
              <tbody class="divide-y fv-divider">
                <tr v-for="(cat, i) in categoryBreakdown" :key="cat.category" class="hover:bg-[var(--fv-bg-hover)] transition-colors">
                  <td class="px-5 py-2.5 fv-text-primary">
                    <div class="flex items-center gap-2">
                      <div class="w-3 h-3 rounded-full flex-shrink-0" :style="`background:${PALETTE[i % PALETTE.length]}`"></div>
                      {{ cat.category }}
                    </div>
                  </td>
                  <td class="px-5 py-2.5 text-right text-emerald-400 font-semibold">{{ fmt(cat.total) }}</td>
                  <td class="px-5 py-2.5 text-right fv-text-muted">{{ cat.pct }}%</td>
                </tr>
              </tbody>
              <tfoot>
                <tr class="border-t-2 border-[var(--fv-border)] bg-[var(--fv-bg-hover)]">
                  <td class="px-5 py-2.5 fv-text-primary font-bold">Total</td>
                  <td class="px-5 py-2.5 text-right fv-text-primary font-bold">{{ fmt(kpis.total_expense) }}</td>
                  <td class="px-5 py-2.5 text-right fv-text-muted">100%</td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>

        <!-- ── SECTION 4: TOP EXPENSE ITEMS ── -->
        <div class="fv-card p-6">
          <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest mb-4">Top 10 Expense Items</p>
          <div class="space-y-2">
            <div v-for="item in topItems" :key="item.item" class="flex items-center gap-4">
              <div class="w-40 text-xs fv-text-muted truncate text-right">
                <span class="text-[var(--fv-text-label)] text-xs">{{ item.category }}</span><br/>
                <span class="fv-text-primary">{{ item.item }}</span>
              </div>
              <div class="flex-1 bg-[var(--fv-bg-hover)] rounded-full h-4 relative">
                <div class="bg-gradient-to-r from-[var(--fv-blue)] to-[var(--zv-cyan, #48C4D8)] h-4 rounded-full"
                  :style="`width:${Math.max(item.pct, 1)}%`"></div>
              </div>
              <div class="w-28 text-right">
                <span class="text-xs fv-text-primary">{{ fmt(item.total) }}</span>
                <span class="text-xs fv-text-muted ml-1">{{ item.pct }}%</span>
              </div>
            </div>
          </div>
        </div>

        <!-- ── SECTION 5: MIN / AVG / MAX PER CATEGORY ── -->
        <div class="fv-card overflow-x-auto">
          <div class="px-6 py-4 border-b fv-border">
            <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest">Min / Avg / Max per Category</p>
          </div>
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b fv-border">
                <th class="text-left text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-4 py-3">Category</th>
                <th class="text-right text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-4 py-3">Total</th>
                <th class="text-right text-xs font-semibold text-emerald-400 uppercase tracking-widest px-4 py-3">Min</th>
                <th class="text-right text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-4 py-3">Avg</th>
                <th class="text-right text-xs font-semibold text-red-400 uppercase tracking-widest px-4 py-3">Max</th>
                <th class="text-left text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest px-4 py-3">Distribution</th>
              </tr>
            </thead>
            <tbody class="divide-y fv-divider">
              <tr v-for="(s, i) in statsPerCategory" :key="s.category"
                :class="i % 2 === 0 ? '' : 'bg-[var(--fv-bg-hover)]'"
                class="hover:bg-[var(--fv-bg-hover)] transition-colors">
                <td class="px-4 py-3 font-medium fv-text-primary">{{ s.category }}</td>
                <td class="px-4 py-3 text-right fv-text-primary">{{ fmt(s.total) }}</td>
                <td class="px-4 py-3 text-right text-emerald-400">{{ fmt(s.min) }}</td>
                <td class="px-4 py-3 text-right text-[var(--fv-blue)] font-semibold">{{ fmt(s.avg) }}</td>
                <td class="px-4 py-3 text-right text-red-400">{{ fmt(s.max) }}</td>
                <td class="px-4 py-3">
                  <div class="relative w-full h-4 bg-[var(--fv-bg-hover)] rounded-full overflow-hidden" style="min-width:120px">
                    <div class="absolute h-4 bg-[var(--fv-blue)]/40 rounded-full"
                      :style="`left:${minPct(s)}%;width:${rangePct(s)}%`"></div>
                    <div class="absolute w-1 h-4 bg-[var(--fv-blue)]"
                      :style="`left:${avgPct(s)}%`"></div>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- ── SECTION 6: AUTO INSIGHTS ── -->
        <div v-if="insights.length > 0">
          <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest mb-4">Auto Insights & Alerts</p>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div v-for="(insight, i) in insights" :key="i"
              :class="{
                'bg-emerald-950/30 border-emerald-800/60':   insight.type === 'positive',
                'bg-yellow-950/30 border-yellow-800/60': insight.type === 'warning',
                'bg-red-950/30 border-red-800/60':       insight.type === 'danger',
              }"
              class="rounded-xl border p-4 flex gap-3">
              <span class="text-2xl flex-shrink-0 mt-0.5">{{ insight.icon }}</span>
              <div>
                <p class="text-sm font-semibold fv-text-primary">{{ insight.title }}</p>
                <p class="text-xs fv-text-muted mt-1 leading-relaxed">{{ insight.body }}</p>
              </div>
            </div>
          </div>
        </div>

        <!-- ── SECTION 7: ANALYST NOTES ── -->
        <div>
          <p class="text-xs font-semibold text-[var(--fv-blue)] uppercase tracking-widest mb-4">
            Analyst Notes
            <span class="fv-text-muted normal-case font-normal ml-2">Saved per date range — {{ dateFrom }} → {{ dateTo }}</span>
          </p>
          <div class="fv-card overflow-hidden">
            <div v-if="notes.length > 0" class="divide-y fv-divider">
              <div v-for="(n, i) in notes" :key="n.id ?? i" class="p-5">
                <div class="flex items-center justify-between mb-3">
                  <div class="flex items-center gap-2">
                    <div class="w-7 h-7 rounded-full bg-[var(--fv-blue)] flex items-center justify-center text-xs font-bold text-white flex-shrink-0">
                      {{ (n.author ?? 'U').charAt(0).toUpperCase() }}
                    </div>
                    <div>
                      <p class="text-sm font-semibold fv-text-primary">{{ n.author }}</p>
                      <p class="text-xs fv-text-muted">{{ n.updated_at ? new Date(n.updated_at).toLocaleDateString('en-GB', {day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}) : '' }}</p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <button @click="startEdit(n)"
                      class="flex items-center gap-1 text-xs text-[var(--fv-blue)] hover:text-[var(--zv-cyan, #48C4D8)] bg-[var(--fv-blue-dim)] hover:bg-[var(--fv-blue-dim)] px-3 py-1.5 rounded-lg transition-colors">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                      Edit
                    </button>
                    <button @click="deleteNote(n.id)"
                      class="flex items-center gap-1 text-xs text-red-400 hover:text-red-300 bg-red-950/40 hover:bg-red-950/70 px-3 py-1.5 rounded-lg transition-colors">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                      Delete
                    </button>
                  </div>
                </div>
                <div class="prose-dark text-sm fv-text-muted leading-relaxed" v-html="n.note"></div>
              </div>
            </div>
            <div v-else class="px-6 py-4 text-xs fv-text-muted border-b fv-border">
              No notes saved for this date range yet. Write one below.
            </div>
            <!-- Rich Text Editor -->
            <div class="p-5">
              <p class="text-xs font-semibold fv-text-muted uppercase tracking-widest mb-3">
                {{ editingNoteId ? '✏️ Editing Note' : '+ New Note' }}
                <button v-if="editingNoteId" @click="cancelEdit" class="ml-3 fv-text-muted hover:fv-text-primary normal-case font-normal">Cancel</button>
              </p>
              <div class="flex flex-wrap items-center gap-1 fv-card-bg fv-border rounded-t-lg px-3 py-2">
                <div class="flex items-center gap-0.5 pr-2 border-r fv-border">
                  <button @click="editorCmd('bold')" class="w-7 h-7 rounded flex items-center justify-center text-sm font-bold fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] transition-colors">B</button>
                  <button @click="editorCmd('italic')" class="w-7 h-7 rounded flex items-center justify-center text-sm italic fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] transition-colors">I</button>
                  <button @click="editorCmd('underline')" class="w-7 h-7 rounded flex items-center justify-center text-sm underline fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] transition-colors">U</button>
                </div>
                <div class="flex items-center gap-0.5 px-2 border-r fv-border">
                  <button @click="editorCmd('h1')" class="px-2 h-7 rounded text-xs font-bold fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] transition-colors">H1</button>
                  <button @click="editorCmd('h2')" class="px-2 h-7 rounded text-xs font-bold fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] transition-colors">H2</button>
                </div>
                <div class="flex items-center gap-0.5 px-2 border-r fv-border">
                  <button @click="editorCmd('insertUnorderedList')" title="Bullet List" class="w-7 h-7 rounded fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                  </button>
                  <button @click="editorCmd('insertOrderedList')" title="Numbered List" class="w-7 h-7 rounded fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h10M7 16h10M3 8h.01M3 12h.01M3 16h.01"/></svg>
                  </button>
                </div>
                <div class="flex items-center gap-0.5 px-2 border-r fv-border">
                  <button @click="editorCmd('highlight', '#fef08a')" class="w-5 h-5 rounded bg-yellow-300 border border-[var(--fv-border)] hover:scale-110 transition-transform"></button>
                  <button @click="editorCmd('highlight', '#bbf7d0')" class="w-5 h-5 rounded bg-emerald-300 border border-[var(--fv-border)] hover:scale-110 transition-transform"></button>
                  <button @click="editorCmd('highlight', '#fecaca')" class="w-5 h-5 rounded bg-red-300 border border-[var(--fv-border)] hover:scale-110 transition-transform"></button>
                  <button @click="editorCmd('highlight', '#bfdbfe')" class="w-5 h-5 rounded bg-[var(--fv-blue)]/30 border border-[var(--fv-border)] hover:scale-110 transition-transform"></button>
                  <button @click="editorCmd('removeHighlight')" class="w-5 h-5 rounded bg-[var(--fv-border)] border border-[var(--fv-border)] hover:scale-110 transition-transform fv-text-primary text-xs flex items-center justify-center">✕</button>
                </div>
                <div class="flex items-center gap-0.5 pl-2">
                  <button @click="editorCmd('undo')" class="w-7 h-7 rounded fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                  </button>
                  <button @click="editorCmd('redo')" class="w-7 h-7 rounded fv-text-muted hover:fv-text-primary hover:bg-[var(--fv-bg-hover)] flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 10H11a8 8 0 00-8 8v2M21 10l-6 6m6-6l-6-6"/></svg>
                  </button>
                </div>
              </div>
              <div id="exp-rich-editor" ref="editorEl" contenteditable="true"
                @input="onEditorInput"
                class="min-h-[180px] fv-bg-input fv-border border-t-0 rounded-b-lg px-5 py-4 fv-text-primary text-sm leading-relaxed focus:outline-none"
                :data-placeholder="'Write your analysis, observations or action items for this period...'"></div>
              <div class="flex items-center justify-between mt-3">
                <p class="text-xs fv-text-muted">Rich text — supports bold, lists, highlights</p>
                <div class="flex items-center gap-3">
                  <span v-if="noteSaved" class="text-xs text-emerald-400 font-semibold">✓ Note saved</span>
                  <button @click="saveNote" :disabled="savingNote"
                    class="flex items-center gap-2 bg-[var(--fv-blue)] hover:bg-[var(--fv-blue-hover)] disabled:opacity-50 text-white text-sm font-medium px-5 py-2 rounded-lg transition-colors">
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
  </AuthenticatedLayout>
</template>

<script setup>
import { zlLight } from '@/utils/chartTheme.js'
import { ref, onMounted, nextTick } from 'vue'
import { Head } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:     Object,
  defaultFrom: String,
  defaultTo:   String,
  minDate:     String,
  maxDate:     String,
})

const dateFrom      = ref(props.defaultFrom)
const dateTo        = ref(props.defaultTo)
const loading       = ref(true)
const insights      = ref([])
const notes         = ref([])
const savingNote    = ref(false)
const noteSaved     = ref(false)
const editingNoteId = ref(null)
const editorEl      = ref(null)

const kpis              = ref({ total_expense: 0, total_revenue: 0, expense_to_rev: 0, category_count: 0, item_count: 0, avg_monthly: 0 })
const categoryBreakdown = ref([])
const monthlyTrend      = ref([])
const topItems          = ref([])
const statsPerCategory  = ref([])
const breakdownTab      = ref('chart')

// ── Canvas refs ──
const trendChartCanvas = ref(null)

// ── Chart.js instances ──
let Chart         = null
let trendChart    = null
let donutChart    = null

// ── Azure & Gold palette (replaces the old Sales Dashboard palette) ──
const PALETTE = [
  '#1490A8', '#0F6E7E', '#BA7517', '#FAC775', '#48C4D8',
  '#0C447C', '#9A6012', '#14b8a6', '#f59e0b', '#ec4899',
  '#22d3ee', '#a855f7', '#fb923c', '#6366f1', '#84cc16'
]

function alpha(hex, a) {
  const r = parseInt(hex.slice(1,3),16)
  const g = parseInt(hex.slice(3,5),16)
  const b = parseInt(hex.slice(5,7),16)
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

// ── Load Chart.js from CDN ──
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

function destroyAllCharts() {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  if (donutChart) { donutChart.destroy(); donutChart = null }
}

// ── TREND CHART — Updated with Azure (teal) + Gold accents ──
function renderTrendChart(rows) {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  const canvas = trendChartCanvas.value
  if (!canvas || !rows.length) return
  const ctx = canvas.getContext('2d')

  const labels = rows.map(r => r.period ?? r.month)
  const values = rows.map(r => r.value ?? r.expense)
  const growthRates = rows.map((r, i) => {
    if (i === 0) return null
    const curr = r.value ?? r.expense
    const prev = (rows[i-1].value ?? rows[i-1].expense)
    return prev > 0 ? parseFloat(((curr - prev)/prev*100).toFixed(1)) : null
  })

  trendChart = new Chart(ctx, {
    data: {
      labels,
      datasets: [
        {
          type: 'line',
          label: 'Total Expense',
          data: values,
          borderColor: '#1490A8',
          backgroundColor: alpha('#1490A8', 0.08),
          pointBackgroundColor: '#1490A8',
          pointBorderColor: '#0C1829',
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: true,
          tension: 0.4,
          yAxisID: 'y',
        },
        {
          type: 'line',
          label: 'MoM Growth %',
          data: growthRates,
          borderColor: '#BA7517',
          backgroundColor: 'transparent',
          pointBackgroundColor: '#BA7517',
          pointBorderColor: '#0C1829',
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: false,
          tension: 0.4,
          borderDash: [5, 3],
          yAxisID: 'y2',
          spanGaps: true,
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: '#F1F5F9', font: { size: 11 } } },
        tooltip: {
          callbacks: {
            label: ctx => {
              if (ctx.datasetIndex === 0) return ' Total Expense: ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })
              return ctx.raw !== null ? ` MoM Growth: ${ctx.raw}%` : ''
            }
          }
        }
      },
      scales: {
        x:  { ticks: { color: '#F1F5F9', font: { size: 10 } }, grid: { color: '#1B3558' } },
        y:  { position: 'left',  ticks: { color: '#F1F5F9', font: { size: 10 }, callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }) }, grid: { color: '#1B3558' } },
        y2: { position: 'right', ticks: { color: '#BA7517', font: { size: 10 }, callback: v => v + '%' }, grid: { drawOnChartArea: false } },
      }
    }
  })
}

// ── DONUT CHART — Uses new Azure & Gold palette ──
function renderDonutChart() {
  if (donutChart) { donutChart.destroy(); donutChart = null }
  const canvas = document.getElementById('breakdown-donut-chart')
  if (!canvas) return

  const ctx  = canvas.getContext('2d')
  const rows = categoryBreakdown.value.slice(0, 12)
  const total = rows.reduce((s, r) => s + r.total, 0)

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

  donutChart = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: rows.map(r => r.category),
      datasets: [{
        data: rows.map(r => r.total),
        backgroundColor: backgroundColors,
        borderColor: rows.map((_, i) => PALETTE[i % PALETTE.length]),
        borderWidth: 1.5,
        hoverOffset: 12,
        hoverBorderWidth: 2,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '60%',
      plugins: {
        legend: {
          position: 'right',
          labels: {
            color: '#F1F5F9',
            font: { size: 11 },
            padding: 10,
            usePointStyle: true,
            pointStyleWidth: 10,
            generateLabels: (chart) => {
              return chart.data.labels.map((label, i) => {
                const val = chart.data.datasets[0].data[i]
                const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0
                return {
                  text: `${label}  ${pct}%`,
                  fillStyle: PALETTE[i % PALETTE.length],
                  strokeStyle: PALETTE[i % PALETTE.length],
                  fontColor: '#F1F5F9',
                  pointStyle: 'rect',
                  index: i,
                }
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
        ctx.font = 'bold 10px sans-serif'
        ctx.fillStyle = zlLight('#94B8D0', '#556178')
        ctx.textAlign = 'center'
        ctx.textBaseline = 'middle'
        ctx.fillText('TOTAL', cx, cy - 9)
        ctx.font = 'bold 13px sans-serif'
        ctx.fillStyle = zlLight('#F1F5F9', '#101B2E')
        ctx.fillText(compactNum(total), cx, cy + 8)
        ctx.restore()
      }
    }]
  })
}

function onBreakdownTabChange(tab) {
  breakdownTab.value = tab
  if (tab === 'chart') {
    nextTick(() => {
      setTimeout(() => renderDonutChart(), 50)
    })
  }
}

async function loadData() {
  loading.value = true
  destroyAllCharts()
  try {
    const res = await axios.get(`/companies/${props.company.id}/expenses/dashboard-data`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    kpis.value              = res.data.kpis
    categoryBreakdown.value = res.data.category_breakdown
    monthlyTrend.value      = res.data.monthly_trend
    topItems.value          = res.data.top_items
    statsPerCategory.value  = res.data.stats_per_category

    loading.value = false
    await nextTick()
    await loadChartJs()
    await nextTick()
    setTimeout(() => {
      renderTrendChart(res.data.monthly_trend || [])
      renderDonutChart()
    }, 100)
  } catch (e) {
    console.error(e)
    loading.value = false
  }
}

async function loadInsights() {
  try {
    const res = await axios.get(`/companies/${props.company.id}/expenses/insights`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    insights.value = res.data.insights || []
  } catch(e) { console.error(e) }
}

async function loadNotes() {
  try {
    const res = await axios.get(`/companies/${props.company.id}/expenses/notes`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    notes.value = res.data.notes || []
  } catch(e) { console.error(e) }
}

function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => {
    if (editorEl.value) { editorEl.value.innerHTML = n.note; editorEl.value.focus() }
    setTimeout(() => editorEl.value?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100)
  })
}

function cancelEdit() {
  editingNoteId.value = null
  if (editorEl.value) editorEl.value.innerHTML = ''
}

async function deleteNote(id) {
  if (!confirm('Delete this note?')) return
  try {
    await axios.delete(`/companies/${props.company.id}/expenses/notes/${id}`)
    await loadNotes()
  } catch(e) { console.error(e) }
}

async function saveNote() {
  const html = editorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true; noteSaved.value = false
  try {
    if (editingNoteId.value) {
      await axios.put(`/companies/${props.company.id}/expenses/notes/${editingNoteId.value}`, { note: html })
    } else {
      await axios.post(`/companies/${props.company.id}/expenses/notes`, { date_from: dateFrom.value, date_to: dateTo.value, note: html })
    }
    noteSaved.value = true; editingNoteId.value = null
    if (editorEl.value) editorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => { noteSaved.value = false }, 3000)
  } catch(e) { console.error(e) } finally { savingNote.value = false }
}

function onEditorInput() {}

function editorCmd(cmd, value = null) {
  const el = editorEl.value; if (!el) return; el.focus()
  if (cmd === 'h1') { document.execCommand('formatBlock', false, 'h1') }
  else if (cmd === 'h2') { document.execCommand('formatBlock', false, 'h2') }
  else if (cmd === 'highlight') { document.execCommand('hiliteColor', false, value) }
  else if (cmd === 'removeHighlight') { document.execCommand('hiliteColor', false, 'transparent') }
  else { document.execCommand(cmd, false, value) }
}

// Override loadData to also reload insights and notes
const _origLoadData = loadData

onMounted(async () => {
  await loadData()
  await loadInsights()
  await loadNotes()
})

// ── MIN/AVG/MAX BAR HELPERS ──
function minPct(s) { return 0 }
function avgPct(s) {
  if (s.max === s.min) return 50
  return ((s.avg - s.min) / (s.max - s.min)) * 100
}
function rangePct(s) { return 100 }

function fmt(val) {
  if (!val && val !== 0) return '—'
  return Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>
