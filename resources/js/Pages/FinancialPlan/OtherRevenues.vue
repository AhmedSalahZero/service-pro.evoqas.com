<template>
  <Head :title="`Other Revenues — ${plan.name}`" />
  <AuthenticatedLayout>
    <PlanNav v-if="planNav" v-bind="planNav" />
    <div class="min-h-screen fv-bg">

      <!-- ══ HEADER ═══════════════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5">

          <!-- Breadcrumb -->
          <Link :href="`/companies/${company.id}/plans`"
            class="inline-flex items-center gap-2 text-sm fv-text-muted hover:fv-text-primary transition-colors mb-4">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Plans
          </Link>

          <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--fv-gold);">
            {{ company.name }} · {{ plan.name }} · Other Revenues
          </p>

          <div class="flex items-start justify-between gap-4 flex-wrap">
            <div>
              <h1 class="text-2xl font-bold fv-text-primary">Other Revenues</h1>
              <p class="text-sm fv-text-muted mt-0.5">
                Revenue summary + additional revenue streams
                · <span class="uppercase font-semibold" style="color:var(--fv-gold);">{{ plan.stage }}</span>
              </p>
            </div>
            <!-- Save button -->
            <div class="flex items-center gap-2">
              <button @click="doSave" :disabled="!!saving"
                class="inline-flex items-center gap-2 text-sm font-semibold px-6 py-2.5 rounded-xl transition-all disabled:opacity-50"
                style="background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save All' }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Flash -->
      <div v-if="flashMsg" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4">
        <div class="px-4 py-3 rounded-xl text-sm font-medium flex items-center gap-2"
          :style="flashMsg.type === 'success'
            ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:var(--zv-green, #34d399);'
            : 'background:rgba(248,113,113,0.08); border:1px solid rgba(248,113,113,0.25); color:var(--zv-red, #f87171);'">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path v-if="flashMsg.type==='success'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          {{ flashMsg.text }}
        </div>
      </div>

      <!-- ══ BODY ══════════════════════════════════════════════════════════ -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-8">

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 1 — CORE REVENUE SUMMARY (read-only)
        ════════════════════════════════════════════════════════════════ -->
        <div class="fv-card-bg border fv-border rounded-xl overflow-hidden">

          <div class="px-6 py-4 border-b fv-border flex items-center justify-between"
            style="background:rgba(20,144,168,0.05);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                Core Revenue Summary
              </p>
              <p class="text-sm font-bold fv-text-primary mt-0.5">Projected Revenue by Business Unit & Service Item</p>
            </div>
            <div class="text-right">
              <p class="text-xs fv-text-muted">Total Annual</p>
              <p class="text-lg font-bold" style="color:var(--zv-cyan, #48C4D8);">{{ fmt(grandTotalAnnual) }}</p>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-sm grid-table">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th class="grid-th text-left sticky-col" style="min-width:220px;">Service Item</th>
                  <th v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="grid-th text-right" style="min-width:80px;">{{ lbl }}</th>
                  <th class="grid-th text-right" style="min-width:100px; color:var(--fv-gold);">Year Total</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(group, bu) in revenueByBusinessUnit" :key="bu">

                  <!-- Business Unit header row -->
                  <tr style="background:rgba(186,117,23,0.06); border-top:1px solid rgba(186,117,23,0.15);">
                    <td class="px-4 py-2 text-xs font-bold uppercase tracking-wider sticky-col"
                      style="color:var(--fv-gold); letter-spacing:0.08em;">
                      {{ bu }}
                    </td>
                    <td v-for="(lbl, mi) in monthLabels" :key="mi"
                      class="px-3 py-2 text-right text-xs font-semibold" style="color:var(--fv-gold);">
                      {{ fmt(group.monthTotals[mi]) }}
                    </td>
                    <td class="px-3 py-2 text-right text-xs font-bold" style="color:var(--fv-gold);">
                      {{ fmt(group.annual) }}
                    </td>
                  </tr>

                  <!-- Service item rows -->
                  <tr v-for="si in group.items" :key="si.id"
                    class="border-t fv-border"
                    style="background:rgba(12,24,41,0.4);">
                    <td class="px-4 py-2.5 sticky-col">
                      <div class="text-xs font-semibold fv-text-primary">{{ si.item_name }}</div>
                      <div class="text-xs fv-text-muted mt-0.5">{{ si.category_name ?? '—' }}</div>
                    </td>
                    <td v-for="(lbl, mi) in monthLabels" :key="mi"
                      class="px-3 py-2.5 text-right text-xs font-medium" style="color:var(--zv-cyan, #48C4D8);">
                      {{ fmt(si.monthly_revenue[mi]) }}
                    </td>
                    <td class="px-3 py-2.5 text-right text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                      {{ fmt(si.monthly_revenue.reduce((s,v)=>s+v,0)) }}
                    </td>
                  </tr>
                </template>

                <!-- Grand Total row -->
                <tr style="background:rgba(20,144,168,0.10); border-top:2px solid rgba(20,144,168,0.3);">
                  <td class="px-4 py-3 text-sm font-bold sticky-col" style="color:var(--zv-cyan, #48C4D8);">Grand Total</td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="px-3 py-3 text-right text-sm font-bold" style="color:var(--zv-cyan, #48C4D8);">
                    {{ fmt(grandTotalByMonth[mi]) }}
                  </td>
                  <td class="px-3 py-3 text-right text-sm font-bold" style="color:var(--zv-cyan, #48C4D8);">
                    {{ fmt(grandTotalAnnual) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 2 — OTHER REVENUES (repeater)
        ════════════════════════════════════════════════════════════════ -->
        <div>
          <div class="flex items-center justify-between mb-4">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                Other Revenues
              </p>
              <p class="text-sm fv-text-muted mt-0.5">Additional revenues as a % of selected service item revenues</p>
            </div>
            <button @click="addOtherRevenue"
              class="inline-flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-xl transition-all hover:opacity-80"
              style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Other Revenue
            </button>
          </div>

          <!-- Empty state -->
          <div v-if="!otherRevenues.length"
            class="fv-card-bg border fv-border rounded-xl px-8 py-12 text-center">
            <div class="w-12 h-12 mx-auto rounded-full flex items-center justify-center mb-3"
              style="background:rgba(186,117,23,0.10); border:1px solid rgba(186,117,23,0.20);">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color:var(--fv-gold);">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                  d="M12 4v16m8-8H4"/>
              </svg>
            </div>
            <p class="text-sm font-semibold fv-text-primary">No other revenues yet</p>
            <p class="text-xs fv-text-muted mt-1">Click "Add Other Revenue" to define additional revenue streams</p>
          </div>

          <!-- Other Revenue cards -->
          <div v-for="(or, orIdx) in otherRevenues" :key="or._key" class="space-y-0 mb-6">
            <div class="fv-card-bg border fv-border rounded-xl overflow-visible">

              <!-- Card header -->
              <div class="px-6 py-4 border-b fv-border flex items-center gap-4"
                style="background:rgba(186,117,23,0.04);">
                <div class="flex-1 min-w-0">
                  <p class="text-xs font-semibold uppercase tracking-widest mb-1.5" style="color:var(--fv-gold);">
                    Other Revenue {{ orIdx + 1 }}
                  </p>
                  <input type="text"
                    v-model="or.name"
                    placeholder="e.g. Management Fees, Consulting Commission…"
                    class="fv-input-text w-full max-w-sm"
                    style="font-size:0.9rem; font-weight:700;"/>
                </div>
                <!-- Delete button -->
                <button @click="removeOtherRevenue(orIdx)"
                  class="p-2 rounded-lg transition-colors fv-text-muted"
                  @mouseenter="e=>e.currentTarget.style.color='var(--zv-red, #f87171)'"
                  @mouseleave="e=>e.currentTarget.style.color='var(--fv-text-muted)'"
                  title="Remove this Other Revenue">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>

              <div class="p-6 space-y-6">

                <!-- ── Service Items multi-select ───────────────────────── -->
                <div>
                  <label class="fv-label">Base Service Items
                    <span class="normal-case font-normal fv-text-muted ml-1">
                      (revenue from selected items is summed as the base)
                    </span>
                  </label>
                  <div class="flex flex-wrap gap-2 mt-2">
                    <button v-for="si in serviceItems" :key="si.id"
                      @click="toggleServiceItem(or, si.id)"
                      class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
                      :style="or.service_item_ids.includes(si.id)
                        ? 'background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);'
                        : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
                      {{ si.item_name }}
                    </button>
                  </div>
                  <p v-if="!or.service_item_ids.length" class="text-xs text-orange-400 mt-2">
                    ⚠ Select at least one service item
                  </p>
                  <!-- Base revenue preview -->
                  <div v-if="or.service_item_ids.length" class="mt-3 flex items-center gap-3 flex-wrap">
                    <span class="text-xs fv-text-muted">Base annual revenue:</span>
                    <span class="text-sm font-bold" style="color:var(--zv-cyan, #48C4D8);">
                      {{ fmt(orBaseAnnual(or)) }}
                    </span>
                  </div>
                </div>

                <!-- ── 12-month % grid ──────────────────────────────────── -->
                <div>
                  <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                    <p class="text-xs font-semibold uppercase tracking-widest fv-text-muted">
                      Monthly Revenue % Grid
                    </p>
                    <!-- Fill-all -->
                    <div class="flex items-center gap-2">
                      <input type="number" min="0" max="100" step="0.01"
                        v-model.number="or._fillPct"
                        placeholder="Fill all %"
                        class="fv-input-pct" style="width:110px; padding-right:28px;"/>
                      <span class="text-xs fv-text-muted">%</span>
                      <button @click="fillAllPct(or)"
                        class="text-xs px-3 py-1.5 rounded-lg font-semibold transition-colors"
                        style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                        Fill All
                      </button>
                    </div>
                  </div>

                  <div class="overflow-x-auto">
                    <table class="w-full text-sm grid-table">
                      <thead>
                        <tr style="background:var(--fv-bg);">
                          <th class="grid-th text-left" style="min-width:120px;">Row</th>
                          <th v-for="(lbl, mi) in monthLabels" :key="mi"
                            class="grid-th text-center" style="min-width:72px;">{{ lbl }}</th>
                          <th class="grid-th text-right" style="min-width:90px;">Total</th>
                        </tr>
                      </thead>
                      <tbody>
                        <!-- Base Revenue (read-only) -->
                        <tr style="background:rgba(12,24,41,0.5);">
                          <td class="grid-td text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                            Base Revenue
                          </td>
                          <td v-for="(lbl, mi) in monthLabels" :key="mi"
                            class="grid-td text-center text-xs font-medium" style="color:var(--zv-cyan, #48C4D8);">
                            {{ fmt(orBaseByMonth(or)[mi]) }}
                          </td>
                          <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                            {{ fmt(orBaseAnnual(or)) }}
                          </td>
                        </tr>

                        <!-- % Input row -->
                        <tr style="background:rgba(12,24,41,0.3);">
                          <td class="grid-td text-xs font-semibold fv-text-muted">% Applied</td>
                          <td v-for="(lbl, mi) in monthLabels" :key="mi"
                            class="px-1 py-1.5 text-center relative group">
                            <div class="relative">
                              <input type="number" min="0" max="100" step="0.01"
                                v-model.number="or.pct_values[mi]"
                                class="grid-cell-input-pct"
                                placeholder="0"/>
                              <button v-if="mi < 11"
                                @click="copyPctToRight(or.pct_values, mi)"
                                class="copy-right-btn"
                                title="Copy to all months to the right">
                                ···
                              </button>
                            </div>
                          </td>
                          <td class="grid-td text-right text-xs fv-text-muted">—</td>
                        </tr>

                        <!-- Computed amount row (read-only, gold) -->
                        <tr style="background:rgba(186,117,23,0.05); border-top:1px solid rgba(186,117,23,0.15);">
                          <td class="grid-td text-xs font-semibold" style="color:var(--fv-gold);">
                            Other Revenue
                          </td>
                          <td v-for="(lbl, mi) in monthLabels" :key="mi"
                            class="grid-td text-center text-xs font-bold" style="color:var(--fv-gold);">
                            {{ fmt(orAmount(or, mi)) }}
                          </td>
                          <td class="grid-td text-right text-xs font-bold" style="color:var(--fv-gold);">
                            {{ fmt(orAnnualAmount(or)) }}
                          </td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>

                <!-- ── Collection Terms ─────────────────────────────────── -->
                <div class="border-t fv-border pt-5">
                  <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                    <div>
                      <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                        Collection Terms
                      </p>
                      <p class="text-xs fv-text-muted mt-0.5">How this other revenue is collected</p>
                    </div>
                    <span class="text-xs font-semibold px-3 py-1 rounded-full"
                      style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                      {{ collectionTermLabel(or.collection_terms) }}
                    </span>
                  </div>

                  <!-- Preset pills -->
                  <div class="flex flex-wrap gap-2 mb-4">
                    <button v-for="preset in collectionPresets" :key="preset.key"
                      @click="applyCollectionPreset(or, preset.key)"
                      class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
                      :style="or.collection_terms.preset === preset.key
                        ? 'background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);'
                        : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
                      {{ preset.label }}
                    </button>
                  </div>

                  <!-- Advance % -->
                  <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-4">
                    <div>
                      <label class="fv-label">Advance Payment %</label>
                      <p class="text-xs fv-text-muted mb-1.5">Upfront % paid at signing</p>
                      <div class="relative">
                        <input type="number" min="0" max="100" step="1"
                          v-model.number="or.collection_terms.advance_pct"
                          class="fv-input-pct w-full" placeholder="0"/>
                        <span class="pct-suffix">%</span>
                      </div>
                    </div>
                  </div>

                  <!-- Custom tranches -->
                  <div v-if="or.collection_terms.preset === 'custom'" class="space-y-3">
                    <p class="text-xs fv-text-muted">Define up to 5 tranches. Must sum to 100%.</p>
                    <div v-for="(tranche, ti) in or.collection_terms.tranches" :key="ti"
                      class="grid grid-cols-3 gap-3 items-end rounded-xl p-3"
                      style="background:var(--fv-bg); border:1px solid var(--fv-border);">
                      <div>
                        <label class="fv-label">Tranche {{ ti + 1 }} %</label>
                        <div class="relative">
                          <input type="number" min="0" max="100" step="1"
                            v-model.number="tranche.pct" class="fv-input-pct w-full" placeholder="0"/>
                          <span class="pct-suffix">%</span>
                        </div>
                      </div>
                      <div>
                        <label class="fv-label">Due (days after invoice)</label>
                        <input type="number" min="0" step="1"
                          v-model.number="tranche.days" class="fv-input-num w-full" placeholder="30"/>
                      </div>
                      <div class="flex items-end">
                        <button v-if="or.collection_terms.tranches.length > 1"
                          @click="or.collection_terms.tranches.splice(ti, 1)"
                          class="p-2 fv-text-muted transition-colors"
                          @mouseenter="e=>e.currentTarget.style.color='var(--zv-red, #f87171)'"
                          @mouseleave="e=>e.currentTarget.style.color='var(--fv-text-muted)'">
                          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                          </svg>
                        </button>
                      </div>
                    </div>
                    <div class="flex items-center justify-between">
                      <span class="text-xs font-medium"
                        :style="orTrancheValid(or) ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-orange, #f97316);'">
                        Sum: {{ orTrancheSum(or) }}%
                        {{ orTrancheValid(or) ? '✓' : '— must equal 100%' }}
                      </span>
                      <button v-if="or.collection_terms.tranches.length < 5"
                        @click="or.collection_terms.tranches.push({ pct: 0, days: 30 })"
                        class="text-xs px-3 py-1 rounded-lg transition-colors"
                        style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                        + Add Tranche
                      </button>
                    </div>
                  </div>
                </div>

                <!-- ── Cost of Other Revenue ────────────────────────────── -->
                <div class="border-t fv-border pt-5">
                  <div class="flex items-center justify-between mb-4">
                    <div>
                      <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                        Cost of Other Revenue
                      </p>
                      <p class="text-xs fv-text-muted mt-0.5">Cost as a % of this other revenue</p>
                    </div>
                    <button @click="addCost(or)"
                      class="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg transition-all hover:opacity-80"
                      style="background:rgba(186,117,23,0.10); border:1px solid rgba(186,117,23,0.25); color:var(--fv-gold);">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                      </svg>
                      Add Cost
                    </button>
                  </div>

                  <!-- No costs yet -->
                  <p v-if="!or.costs.length" class="text-xs fv-text-muted italic">
                    No costs defined. Click "Add Cost" to add one.
                  </p>

                  <!-- Cost rows -->
                  <div v-for="(cost, cIdx) in or.costs" :key="cost._key"
                    class="rounded-xl border fv-border mb-4 overflow-hidden"
                    style="background:rgba(12,24,41,0.3);">

                    <!-- Cost header -->
                    <div class="px-4 py-3 border-b fv-border flex items-center gap-3"
                      style="background:rgba(186,117,23,0.03);">
                      <span class="text-xs font-semibold fv-text-muted uppercase tracking-widest">
                        Cost {{ cIdx + 1 }}
                      </span>
                      <input type="text"
                        v-model="cost.name"
                        placeholder="Cost name (e.g. Commission, Agency Fee)…"
                        class="fv-input-text flex-1" style="max-width:280px;"/>
                      <button @click="or.costs.splice(cIdx, 1)"
                        class="ml-auto p-1.5 fv-text-muted transition-colors rounded"
                        @mouseenter="e=>e.currentTarget.style.color='var(--zv-red, #f87171)'"
                        @mouseleave="e=>e.currentTarget.style.color='var(--fv-text-muted)'"
                        title="Remove cost">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                      </button>
                    </div>

                    <div class="p-4 space-y-4">
                      <!-- Fill-all for cost % -->
                      <div class="flex items-center gap-2">
                        <input type="number" min="0" max="100" step="0.01"
                          v-model.number="cost._fillPct"
                          placeholder="Fill all %"
                          class="fv-input-pct" style="width:110px; padding-right:28px;"/>
                        <span class="text-xs fv-text-muted">%</span>
                        <button @click="fillAllPct(cost)"
                          class="text-xs px-3 py-1.5 rounded-lg font-semibold transition-colors"
                          style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                          Fill All
                        </button>
                      </div>

                      <!-- Cost grid table -->
                      <div class="overflow-x-auto">
                        <table class="w-full text-sm grid-table">
                          <thead>
                            <tr style="background:var(--fv-bg);">
                              <th class="grid-th text-left" style="min-width:130px;">Row</th>
                              <th v-for="(lbl, mi) in monthLabels" :key="mi"
                                class="grid-th text-center" style="min-width:72px;">{{ lbl }}</th>
                              <th class="grid-th text-right" style="min-width:90px;">Total</th>
                            </tr>
                          </thead>
                          <tbody>
                            <!-- Other Revenue base (read-only, gold) -->
                            <tr style="background:rgba(186,117,23,0.04);">
                              <td class="grid-td text-xs font-semibold" style="color:var(--fv-gold);">
                                Other Revenue
                              </td>
                              <td v-for="(lbl, mi) in monthLabels" :key="mi"
                                class="grid-td text-center text-xs font-medium" style="color:var(--fv-gold);">
                                {{ fmt(orAmount(or, mi)) }}
                              </td>
                              <td class="grid-td text-right text-xs font-bold" style="color:var(--fv-gold);">
                                {{ fmt(orAnnualAmount(or)) }}
                              </td>
                            </tr>

                            <!-- Cost % input row -->
                            <tr style="background:rgba(12,24,41,0.3);">
                              <td class="grid-td text-xs font-semibold fv-text-muted">Cost %</td>
                              <td v-for="(lbl, mi) in monthLabels" :key="mi"
                                class="px-1 py-1.5 text-center relative group">
                                <div class="relative">
                                  <input type="number" min="0" max="100" step="0.01"
                                    v-model.number="cost.pct_values[mi]"
                                    class="grid-cell-input-pct"
                                    placeholder="0"/>
                                  <button v-if="mi < 11"
                                    @click="copyPctToRight(cost.pct_values, mi)"
                                    class="copy-right-btn"
                                    title="Copy to all months to the right">
                                    ···
                                  </button>
                                </div>
                              </td>
                              <td class="grid-td text-right text-xs fv-text-muted">—</td>
                            </tr>

                            <!-- Computed cost amount (read-only, red) -->
                            <tr style="background:rgba(248,113,113,0.05); border-top:1px solid rgba(248,113,113,0.15);">
                              <td class="grid-td text-xs font-semibold" style="color:var(--zv-red, #f87171);">
                                Cost Amount
                              </td>
                              <td v-for="(lbl, mi) in monthLabels" :key="mi"
                                class="grid-td text-center text-xs font-bold" style="color:var(--zv-red, #f87171);">
                                {{ fmt(costAmount(or, cost, mi)) }}
                              </td>
                              <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-red, #f87171);">
                                {{ fmt(costAnnualAmount(or, cost)) }}
                              </td>
                            </tr>
                          </tbody>
                        </table>
                      </div>

                      <!-- Payment Terms -->
                      <div class="border-t fv-border pt-4">
                        <div class="flex items-center justify-between mb-2">
                          <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                            Payment Terms
                          </p>
                          <button @click="openPaymentModal(cost)"
                            class="text-xs font-semibold px-3 py-1.5 rounded-lg transition-all"
                            style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                            {{ paymentTermLabel(cost.payment_terms) }} ✎
                          </button>
                        </div>
                        <p class="text-xs fv-text-muted">How the cost payment is made to the vendor</p>
                      </div>
                    </div>
                  </div><!-- /cost row -->
                </div><!-- /cost section -->

              </div><!-- /card body -->
            </div><!-- /card -->
          </div><!-- /other revenue loop -->

          <!-- Total Other Revenues summary bar -->
          <div v-if="otherRevenues.length"
            class="fv-card-bg border fv-border rounded-xl px-6 py-4 flex items-center justify-between flex-wrap gap-4"
            style="background:rgba(186,117,23,0.04); border-color:rgba(186,117,23,0.2);">
            <p class="text-sm font-bold" style="color:var(--fv-gold);">Total Other Revenues</p>
            <div class="flex items-center gap-6 flex-wrap">
              <div class="text-center">
                <p class="text-xs fv-text-muted mb-0.5">Annual Revenue</p>
                <p class="text-base font-bold" style="color:var(--fv-gold);">
                  {{ fmt(totalOtherRevenueAnnual) }}
                </p>
              </div>
              <div class="text-center">
                <p class="text-xs fv-text-muted mb-0.5">Annual Cost</p>
                <p class="text-base font-bold" style="color:var(--zv-red, #f87171);">
                  {{ fmt(totalOtherCostAnnual) }}
                </p>
              </div>
              <div class="text-center">
                <p class="text-xs fv-text-muted mb-0.5">Net</p>
                <p class="text-base font-bold" :style="totalOtherNet >= 0 ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-red, #f87171);'">
                  {{ fmt(totalOtherNet) }}
                </p>
              </div>
            </div>
          </div>
        </div>

        <!-- Bottom save row -->
        <div class="flex justify-end pt-2 pb-8">
          <button @click="doSave" :disabled="!!saving"
            class="inline-flex items-center gap-2 text-sm font-semibold px-8 py-3 rounded-xl transition-all disabled:opacity-50"
            style="background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);">
            <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            {{ saving ? 'Saving…' : 'Save All Changes' }}
          </button>
        </div>

      </div><!-- /body -->
    </div>
  </AuthenticatedLayout>

  <!-- ════════════════════════════════════════════════════════════════════
       PAYMENT TERMS MODAL
  ════════════════════════════════════════════════════════════════════ -->
  <Teleport to="body">
    <div v-if="paymentModalTarget"
      class="fixed inset-0 z-[10000] flex items-center justify-center"
      style="background:rgba(0,0,0,0.75);"
      @click.self="paymentModalTarget = null">

      <div class="w-full max-w-md rounded-2xl shadow-2xl overflow-hidden"
        style="background:var(--fv-bg-modal); border:1px solid var(--fv-border); max-height:90vh; display:flex; flex-direction:column;">

        <!-- Modal header -->
        <div class="flex items-center justify-between px-6 py-4 border-b fv-border"
          style="background:var(--fv-bg-header);">
          <div>
            <p class="text-base font-bold fv-text-primary">Payment Terms</p>
            <p class="text-xs fv-text-muted mt-0.5">
              Net 30 = 100% due 30 days after invoice date. Custom allows split tranches.
            </p>
          </div>
          <button @click="paymentModalTarget = null" class="fv-text-muted hover:fv-text-primary transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>

        <div class="px-6 py-5 space-y-5 overflow-y-auto">
          <!-- Preset pills -->
          <div class="flex flex-wrap gap-2">
            <button v-for="preset in paymentPresets" :key="preset.key"
              @click="applyPaymentPreset(preset.key)"
              class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
              :style="paymentDraft.preset === preset.key
                ? 'background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);'
                : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
              {{ preset.label }}
            </button>
          </div>

          <!-- Advance % -->
          <div>
            <label class="fv-label">Advance Payment %</label>
            <p class="text-xs fv-text-muted mb-1.5">Upfront % paid before work begins</p>
            <div class="relative w-36">
              <input type="number" min="0" max="100" step="1"
                v-model.number="paymentDraft.advance_pct"
                class="fv-input-pct w-full" placeholder="0"/>
              <span class="pct-suffix">%</span>
            </div>
          </div>

          <!-- Custom tranches -->
          <div v-if="paymentDraft.preset === 'custom'" class="space-y-3">
            <p class="text-xs fv-text-muted">Define up to 5 tranches. Must sum to 100%.</p>
            <div v-for="(t, ti) in paymentDraft.tranches" :key="ti"
              class="grid grid-cols-3 gap-3 items-end rounded-xl p-3"
              style="background:var(--fv-bg); border:1px solid var(--fv-border);">
              <div>
                <label class="fv-label">Tranche {{ ti + 1 }} %</label>
                <div class="relative">
                  <input type="number" min="0" max="100" step="1"
                    v-model.number="t.pct" class="fv-input-pct w-full" placeholder="0"/>
                  <span class="pct-suffix">%</span>
                </div>
              </div>
              <div>
                <label class="fv-label">Due (days)</label>
                <input type="number" min="0" step="1"
                  v-model.number="t.days" class="fv-input-num w-full" placeholder="30"/>
              </div>
              <div class="flex items-end">
                <button v-if="paymentDraft.tranches.length > 1"
                  @click="paymentDraft.tranches.splice(ti, 1)"
                  class="p-2 fv-text-muted"
                  @mouseenter="e=>e.currentTarget.style.color='var(--zv-red, #f87171)'"
                  @mouseleave="e=>e.currentTarget.style.color='var(--fv-text-muted)'">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium"
                :style="modalTrancheSum === 100 ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-orange, #f97316);'">
                Sum: {{ modalTrancheSum }}%
                {{ modalTrancheSum === 100 ? '✓' : '— must equal 100%' }}
              </span>
              <button v-if="paymentDraft.tranches.length < 5"
                @click="paymentDraft.tranches.push({ pct: 0, days: 30 })"
                class="text-xs px-3 py-1 rounded-lg"
                style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                + Add Tranche
              </button>
            </div>
          </div>
        </div>

        <div class="px-6 py-4 border-t fv-border flex gap-3 justify-end"
          style="background:var(--fv-bg-header);">
          <button @click="paymentModalTarget = null"
            class="px-4 py-2 text-sm fv-text-muted rounded-lg"
            style="border:1px solid var(--fv-border);">
            Cancel
          </button>
          <button @click="applyPaymentTerms"
            class="px-5 py-2 text-sm font-semibold rounded-lg text-white"
            style="background:var(--fv-blue); border:1px solid var(--fv-blue);">
            Apply
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ── Props ──────────────────────────────────────────────────────────────
const props = defineProps({
  company:        { type: Object, required: true },
  plan:           { type: Object, required: true },
  serviceItems:   { type: Array,  default: () => [] },  // { id, item_name, business_unit, category_name, monthly_revenue[12] }
  otherRevenues:  { type: Array,  default: () => [] },  // saved rows from DB
  monthLabels:    { type: Array,  default: () => [] },
  planNav:           { type: Object, default: () => ({}) },
})

// ── Unique key helper (for v-for stability) ────────────────────────────
let _uid = 0
function uid() { return ++_uid }

// ── Reactive other revenues state ──────────────────────────────────────
const otherRevenues = reactive(
  props.otherRevenues.map(or => ({
    ...or,
    _key:       uid(),
    _fillPct:   0,
    pct_values: [...(or.pct_values ?? Array(12).fill(0))],
    service_item_ids: [...(or.service_item_ids ?? [])],
    collection_terms: {
      preset:      or.collection_terms?.preset      ?? 'cash',
      advance_pct: or.collection_terms?.advance_pct ?? 0,
      tranches:    or.collection_terms?.tranches    ?? [{ pct: 100, days: 0 }],
    },
    costs: (or.costs ?? []).map(c => ({
      ...c,
      _key:       uid(),
      _fillPct:   0,
      pct_values: [...(c.pct_values ?? Array(12).fill(0))],
      payment_terms: {
        preset:      c.payment_terms?.preset      ?? 'cash',
        advance_pct: c.payment_terms?.advance_pct ?? 0,
        tranches:    c.payment_terms?.tranches    ?? [{ pct: 100, days: 0 }],
      },
    })),
  }))
)

// ── Revenue summary computeds ──────────────────────────────────────────

const revenueByBusinessUnit = computed(() => {
  const groups = {}
  for (const si of props.serviceItems) {
    const bu = si.business_unit || 'Other'
    if (!groups[bu]) groups[bu] = { items: [], monthTotals: Array(12).fill(0), annual: 0 }
    groups[bu].items.push(si)
    for (let m = 0; m < 12; m++) {
      groups[bu].monthTotals[m] += si.monthly_revenue[m] ?? 0
    }
    groups[bu].annual += (si.monthly_revenue ?? []).reduce((s, v) => s + (v ?? 0), 0)
  }
  return groups
})

const grandTotalByMonth = computed(() => {
  const totals = Array(12).fill(0)
  for (const si of props.serviceItems) {
    for (let m = 0; m < 12; m++) totals[m] += si.monthly_revenue[m] ?? 0
  }
  return totals
})

const grandTotalAnnual = computed(() =>
  grandTotalByMonth.value.reduce((s, v) => s + v, 0)
)

// ── Other revenue helpers ──────────────────────────────────────────────

function orBaseByMonth(or) {
  const totals = Array(12).fill(0)
  for (const siId of or.service_item_ids) {
    const si = props.serviceItems.find(s => s.id === siId)
    if (!si) continue
    for (let m = 0; m < 12; m++) totals[m] += si.monthly_revenue[m] ?? 0
  }
  return totals
}

function orBaseAnnual(or) {
  return orBaseByMonth(or).reduce((s, v) => s + v, 0)
}

function orAmount(or, mi) {
  return (orBaseByMonth(or)[mi] ?? 0) * ((or.pct_values[mi] ?? 0) / 100)
}

function orAnnualAmount(or) {
  return Array.from({ length: 12 }, (_, mi) => orAmount(or, mi)).reduce((s, v) => s + v, 0)
}

function costAmount(or, cost, mi) {
  return orAmount(or, mi) * ((cost.pct_values[mi] ?? 0) / 100)
}

function costAnnualAmount(or, cost) {
  return Array.from({ length: 12 }, (_, mi) => costAmount(or, cost, mi)).reduce((s, v) => s + v, 0)
}

const totalOtherRevenueAnnual = computed(() =>
  otherRevenues.reduce((s, or) => s + orAnnualAmount(or), 0)
)

const totalOtherCostAnnual = computed(() =>
  otherRevenues.reduce((s, or) =>
    s + or.costs.reduce((cs, cost) => cs + costAnnualAmount(or, cost), 0), 0)
)

const totalOtherNet = computed(() => totalOtherRevenueAnnual.value - totalOtherCostAnnual.value)

// ── Add / remove ──────────────────────────────────────────────────────

function addOtherRevenue() {
  otherRevenues.push({
    id:               null,
    _key:             uid(),
    _fillPct:         0,
    name:             '',
    service_item_ids: [],
    pct_values:       Array(12).fill(0),
    collection_terms: { preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] },
    costs:            [],
  })
}

function removeOtherRevenue(idx) {
  otherRevenues.splice(idx, 1)
}

function addCost(or) {
  or.costs.push({
    id:           null,
    _key:         uid(),
    _fillPct:     0,
    name:         '',
    pct_values:   Array(12).fill(0),
    payment_terms: { preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] },
  })
}

// ── Service item toggle ────────────────────────────────────────────────

function toggleServiceItem(or, siId) {
  const idx = or.service_item_ids.indexOf(siId)
  if (idx === -1) {
    or.service_item_ids.push(siId)
  } else {
    or.service_item_ids.splice(idx, 1)
  }
}

// ── Fill all % ─────────────────────────────────────────────────────────

function fillAllPct(obj) {
  const val = obj._fillPct || 0
  for (let i = 0; i < 12; i++) obj.pct_values[i] = val
}

// ── Copy to right ─────────────────────────────────────────────────────

function copyPctToRight(arr, fromIndex) {
  const val = arr[fromIndex] || 0
  for (let i = fromIndex + 1; i < 12; i++) arr[i] = val
}

// ── Collection Terms ──────────────────────────────────────────────────

const collectionPresets = [
  { key: 'cash',        label: 'Cash' },
  { key: 'monthly',     label: 'Monthly' },
  { key: 'quarterly',   label: 'Quarterly' },
  { key: 'semi_annual', label: 'Semi-Annual' },
  { key: 'annual',      label: 'Annual' },
  { key: 'custom',      label: 'Custom' },
]

function applyCollectionPreset(or, preset) {
  or.collection_terms.preset = preset
  if (preset !== 'custom') {
    or.collection_terms.tranches = [{ pct: 100, days: 0 }]
  } else if (!or.collection_terms.tranches.length) {
    or.collection_terms.tranches = [{ pct: 100, days: 0 }]
  }
}

function collectionTermLabel(terms) {
  const map = {
    cash: 'Cash', monthly: 'Monthly', quarterly: 'Quarterly',
    semi_annual: 'Semi-Annual', annual: 'Annual', custom: 'Custom'
  }
  const adv = terms?.advance_pct > 0 ? ` · ${terms.advance_pct}% advance` : ''
  return (map[terms?.preset] ?? terms?.preset ?? 'Cash') + adv
}

function orTrancheSum(or) {
  return or.collection_terms.tranches.reduce((s, t) => s + (t.pct || 0), 0)
}
function orTrancheValid(or) { return orTrancheSum(or) === 100 }

// ── Payment Terms Modal ───────────────────────────────────────────────

const paymentPresets = [
  { key: 'cash',      label: 'Cash' },
  { key: 'net_30',    label: 'Net 30' },
  { key: 'net_60',    label: 'Net 60' },
  { key: 'net_90',    label: 'Net 90' },
  { key: 'quarterly', label: 'Quarterly' },
  { key: 'custom',    label: 'Custom' },
]

const paymentModalTarget = ref(null)
const paymentDraft       = reactive({ preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] })

const modalTrancheSum = computed(() =>
  paymentDraft.tranches.reduce((s, t) => s + (t.pct || 0), 0)
)

function openPaymentModal(cost) {
  paymentModalTarget.value = cost
  paymentDraft.preset      = cost.payment_terms?.preset      ?? 'cash'
  paymentDraft.advance_pct = cost.payment_terms?.advance_pct ?? 0
  paymentDraft.tranches    = JSON.parse(JSON.stringify(cost.payment_terms?.tranches ?? [{ pct: 100, days: 0 }]))
}

function applyPaymentPreset(preset) {
  paymentDraft.preset = preset
  if (preset !== 'custom') paymentDraft.tranches = [{ pct: 100, days: 0 }]
  else if (!paymentDraft.tranches.length) paymentDraft.tranches = [{ pct: 100, days: 0 }]
}

function applyPaymentTerms() {
  if (!paymentModalTarget.value) return
  paymentModalTarget.value.payment_terms = JSON.parse(JSON.stringify(paymentDraft))
  paymentModalTarget.value = null
}

function paymentTermLabel(terms) {
  const map = { cash: 'Cash', net_30: 'Net 30', net_60: 'Net 60', net_90: 'Net 90', quarterly: 'Quarterly', custom: 'Custom' }
  return map[terms?.preset] ?? 'Cash'
}

// ── Save ──────────────────────────────────────────────────────────────

const saving   = ref(false)
const flashMsg = ref(null)
let   flashTimer = null

function showFlash(type, text) {
  flashMsg.value = { type, text }
  clearTimeout(flashTimer)
  flashTimer = setTimeout(() => { flashMsg.value = null }, 3500)
}

function getCsrf() {
  const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return c ? decodeURIComponent(c) : ''
}

function buildPayload() {
  return {
    other_revenues: otherRevenues.map(or => ({
      id:               or.id,
      name:             or.name,
      service_item_ids: or.service_item_ids,
      pct_values:       or.pct_values,
      collection_terms: or.collection_terms,
      costs:            or.costs.map(c => ({
        id:            c.id,
        name:          c.name,
        pct_values:    c.pct_values,
        payment_terms: c.payment_terms,
      })),
    })),
  }
}

async function doSave() {
  if (saving.value) return
  saving.value = true
  try {
    const res = await fetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/other-revenues`,
      {
        method: 'POST',
        credentials: 'include',
        headers: {
          'Content-Type': 'application/json',
          'Accept':       'application/json',
          'X-XSRF-TOKEN': getCsrf(),
        },
        body: JSON.stringify(buildPayload()),
      }
    )
    const json = await res.json()
    if (json.success) {
      // Patch IDs back from response if server returns them
      if (json.ids) {
        json.ids.forEach((newId, i) => {
          if (otherRevenues[i]) otherRevenues[i].id = newId
        })
      }
      showFlash('success', 'Other revenues saved successfully.')
    } else {
      showFlash('error', json.message ?? 'Save failed. Please try again.')
    }
  } catch {
    showFlash('error', 'Network error. Please try again.')
  } finally {
    saving.value = false
  }
}

// ── Formatter ─────────────────────────────────────────────────────────
function fmt(n) {
  if (n == null || isNaN(n)) return '—'
  if (n === 0) return '0'
  return Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
.fv-label {
  display: block;
  font-size: 0.7rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.07em;
  margin-bottom: 0.375rem;
  color: var(--fv-text-muted);
}

.fv-input-num {
  background: var(--fv-bg-input);
  border: 1px solid var(--fv-border);
  border-radius: 10px;
  padding: 8px 12px;
  color: var(--zv-cyan, #48C4D8);
  font-weight: 700;
  font-size: 0.875rem;
  outline: none;
  transition: border-color 0.15s;
  width: 100%;
}
.fv-input-num:focus { border-color: var(--fv-border-focus); }
.fv-input-num::placeholder { color: #475569; font-weight: 400; }

.fv-input-pct {
  background: var(--fv-bg-input);
  border: 1px solid var(--fv-border);
  border-radius: 10px;
  padding: 8px 28px 8px 12px;
  color: var(--zv-pct, #86efac);
  font-weight: 700;
  font-size: 0.875rem;
  outline: none;
  transition: border-color 0.15s;
  width: 100%;
}
.fv-input-pct:focus { border-color: var(--fv-border-focus); }
.fv-input-pct::placeholder { color: #475569; font-weight: 400; }

.fv-input-text {
  background: var(--fv-bg-input);
  border: 1px solid var(--fv-border);
  border-radius: 10px;
  padding: 8px 12px;
  color: var(--zv-ink, #f1f5f9);
  font-size: 0.875rem;
  outline: none;
  transition: border-color 0.15s;
  width: 100%;
}
.fv-input-text:focus { border-color: var(--fv-border-focus); }

.pct-suffix {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.75rem;
  color: var(--zv-pct, #86efac);
  pointer-events: none;
}

/* ── Grid tables ─────────────────────────────── */
.grid-table {
  border-collapse: collapse;
  min-width: 900px;
}
.grid-th {
  padding: 8px 10px;
  font-size: 0.65rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--fv-text-muted);
  white-space: nowrap;
}
.grid-td {
  padding: 8px 10px;
  font-size: 0.75rem;
  white-space: nowrap;
}

/* Sticky first column for summary table */
.sticky-col {
  position: sticky;
  left: 0;
  z-index: 1;
  background: inherit;
}

/* Green % input in grid cells */
.grid-cell-input-pct {
  width: 100%;
  text-align: center;
  font-size: 0.75rem;
  font-weight: 700;
  border-radius: 6px;
  padding: 5px 4px;
  background: var(--fv-bg-input);
  border: 1px solid rgba(134,239,172,0.25);
  color: var(--zv-pct, #86efac);
  outline: none;
  transition: border-color 0.15s;
}
.grid-cell-input-pct:focus { border-color: var(--zv-pct, #86efac); }
.grid-cell-input-pct::placeholder { color: #475569; font-weight: 400; }

/* Copy-to-right button */
.copy-right-btn {
  display: none;
  position: absolute;
  bottom: -2px;
  left: 50%;
  transform: translateX(-50%);
  font-size: 0.6rem;
  font-weight: 900;
  letter-spacing: 1px;
  color: var(--zv-cyan, #48C4D8);
  background: var(--fv-bg-card);
  border: 1px solid var(--fv-blue-border);
  border-radius: 4px;
  padding: 1px 5px;
  cursor: pointer;
  white-space: nowrap;
  z-index: 10;
  line-height: 1.4;
}
.group:hover .copy-right-btn { display: block; }

input[type=number]::-webkit-inner-spin-button,
input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
input[type=number] { -moz-appearance: textfield; }
</style>