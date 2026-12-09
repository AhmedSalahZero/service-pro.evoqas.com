<template>
  <Head :title="`Projection — ${serviceItem.service_item_name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen fv-bg">
      <!-- ── PLAN NAV ──────────────────────────────────────────────────── -->
      <PlanNav v-if="planNav" v-bind="planNav" />

      <!-- ══ HEADER ══════════════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="route('company.plans.service-items.status', [company.id, plan.id])"
            class="inline-flex items-center gap-2 text-sm fv-text-muted hover:fv-text-primary transition-colors mb-4">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Service Items Status
          </Link>

          <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--fv-gold);">
            {{ company.name }} · {{ plan.name }} · Service Item Projection
          </p>

          <div class="flex items-start justify-between gap-4 flex-wrap">
            <div>
              <h1 class="text-2xl font-bold fv-text-primary">{{ serviceItem.service_item_name }}</h1>
              <p class="text-sm fv-text-muted mt-0.5">
                {{ serviceItem.category_name ?? 'No category' }}
                · {{ monthLabels[0] }} – {{ monthLabels[11] }}
                · <span class="uppercase font-semibold" style="color:var(--fv-gold);">{{ plan.stage }}</span>
              </p>
            </div>
            <!-- Action buttons -->
            <div class="flex items-center gap-2 flex-wrap">
              <button @click="doSave('back')" :disabled="!!saving"
                class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-xl transition-all disabled:opacity-50"
                style="background:transparent; color:var(--fv-text-muted); border:1px solid var(--fv-border);">
                <svg v-if="saving === 'back'" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving === 'back' ? 'Saving…' : 'Save & Back to Status' }}
              </button>
              <button v-if="nextServiceItemId" @click="doSave('next')" :disabled="!!saving"
                class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-xl transition-all disabled:opacity-50"
                style="background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);">
                <svg v-if="saving === 'next'" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save & Next
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                  </svg>
                </template>
              </button>
              <button v-else @click="doSave('back')" :disabled="!!saving"
                class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-xl transition-all disabled:opacity-50"
                style="background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);">
                <svg v-if="saving === 'finish'" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save & Finish
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                  </svg>
                </template>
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

      <!-- ══ BODY ══════════════════════════════════════════════════════ -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- ══════════════════════════════════════════════════════════
             SECTION 1 — REVENUE PROJECTION
        ═══════════════════════════════════════════════════════════ -->
        <div class="fv-card-bg border fv-border rounded-xl overflow-visible">

          <div class="px-6 py-4 border-b fv-border" style="background:rgba(20,144,168,0.05);">
            <div class="flex items-start justify-between gap-4 flex-wrap">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                  Revenue Projection
                </p>
                <h2 class="text-base font-bold fv-text-primary mt-0.5">{{ serviceItem.service_item_name }}</h2>
                <p class="text-xs fv-text-muted mt-0.5">
                  <template v-if="form.projection_mode === 'delivery'">
                    Enter quantity per month and unit price. Revenue = Qty × Unit Price.
                  </template>
                  <template v-else>
                    Enter contract count and value per signing month, then define execution rates per contract.
                  </template>
                </p>
              </div>

              <!-- ── Projection Mode Toggle ─────────────────────── -->
              <div class="flex items-center gap-1 p-1 rounded-xl" style="background:var(--fv-bg); border:1px solid var(--fv-border);">
                <button @click="setProjectionMode('delivery')"
                  class="px-4 py-2 rounded-lg text-xs font-semibold transition-all"
                  :style="form.projection_mode === 'delivery'
                    ? 'background:var(--fv-blue); color:#fff;'
                    : 'background:transparent; color:var(--fv-text-muted);'">
                  📦 Delivery Base
                </button>
                <button @click="setProjectionMode('contract')"
                  class="px-4 py-2 rounded-lg text-xs font-semibold transition-all"
                  :style="form.projection_mode === 'contract'
                    ? 'background:var(--fv-blue); color:#fff;'
                    : 'background:transparent; color:var(--fv-text-muted);'">
                  📄 Contract Base
                </button>
              </div>
            </div>
          </div>

          <div class="p-6 space-y-6">

            <!-- ════════════════════════════════════════════════════
                 DELIVERY BASE MODE
            ═════════════════════════════════════════════════════ -->
            <template v-if="form.projection_mode === 'delivery'">

              <!-- Top fields row -->
              <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div>
                  <label class="fv-label">Unit Price <span class="text-xs font-normal normal-case fv-text-muted">(fills all months)</span></label>
                  <input type="number" min="0" step="0.01"
                    v-model.number="form.unit_price_fill"
                    @input="fillUnitPrice"
                    class="fv-input-num w-full" placeholder="Enter to fill all months"/>
                </div>
                <div>
                  <label class="fv-label">VAT %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="form.vat_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
                <div>
                  <label class="fv-label">Withholding Tax %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="form.withholding_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
                <div>
                  <label class="fv-label">Total Annual Revenue</label>
                  <div class="rounded-xl px-3 py-2 text-sm font-bold text-center"
                    style="background:rgba(20,144,168,0.08); border:1px solid rgba(20,144,168,0.2); color:var(--zv-cyan, #48C4D8);">
                    {{ fmt(annualRevenue) }}
                  </div>
                </div>
              </div>

              <!-- 12-month delivery grid -->
              <div>
                <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                  <p class="text-xs font-semibold uppercase tracking-widest fv-text-muted">
                    Monthly Quantity & Revenue Grid
                  </p>
                  <button @click="resetDeliveryGrid"
                    class="text-xs px-3 py-1 rounded-lg transition-colors"
                    style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                    ↺ Reset Grid
                  </button>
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

                      <!-- Quantity row -->
                      <tr style="background:rgba(12,24,41,0.6);">
                        <td class="grid-td text-xs font-semibold fv-text-muted">Quantity</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="px-1 py-1.5 text-center relative group">
                          <input type="number" min="0" step="0.01"
                            v-model.number="form.quantity_values[mi]"
                            :disabled="isMonthLocked(mi)"
                            @input="recomputeDeliveryRevenue"
                            class="grid-cell-input"
                            :style="isMonthLocked(mi) ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;' : ''"/>
                          <button v-if="!isMonthLocked(mi) && mi < 11"
                            @click="copyToRight(form.quantity_values, mi, recomputeDeliveryRevenue)"
                            class="copy-right-btn" title="Copy to all months to the right">···</button>
                        </td>
                        <td class="grid-td text-right font-bold" style="color:var(--fv-gold);">
                          {{ fmt(annualQty) }}
                        </td>
                      </tr>

                      <!-- Unit Price row -->
                      <tr style="background:rgba(186,117,23,0.04);">
                        <td class="grid-td text-xs font-semibold" style="color:var(--fv-gold);">Unit Price</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="px-1 py-1.5 text-center relative group">
                          <input type="number" min="0" step="0.01"
                            v-model.number="form.unit_price_values[mi]"
                            :disabled="isMonthLocked(mi)"
                            @input="recomputeDeliveryRevenue"
                            class="grid-cell-input-price"
                            :style="isMonthLocked(mi) ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;' : ''"/>
                          <button v-if="!isMonthLocked(mi) && mi < 11"
                            @click="copyToRight(form.unit_price_values, mi, recomputeDeliveryRevenue)"
                            class="copy-right-btn" title="Copy to all months to the right">···</button>
                        </td>
                        <td class="grid-td text-right text-xs fv-text-muted">—</td>
                      </tr>

                      <!-- Revenue row -->
                      <tr style="background:rgba(20,144,168,0.08); border-top:1px solid rgba(20,144,168,0.2);">
                        <td class="grid-td text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          Revenue
                          <span class="text-xs font-normal fv-text-muted ml-1">(Qty × Price)</span>
                        </td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt(form.monthly_revenue[mi]) }}
                        </td>
                        <td class="grid-td text-right font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt(annualRevenue) }}
                        </td>
                      </tr>

                      <!-- VAT row -->
                      <tr v-if="form.vat_pct > 0" style="background:rgba(17,34,64,0.3);">
                        <td class="grid-td text-xs fv-text-muted">VAT {{ form.vat_pct }}%</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt(form.monthly_revenue[mi] * form.vat_pct / 100) }}
                        </td>
                        <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt(annualRevenue * form.vat_pct / 100) }}
                        </td>
                      </tr>

                      <!-- WHT row -->
                      <tr v-if="form.withholding_pct > 0" style="background:rgba(17,34,64,0.3);">
                        <td class="grid-td text-xs fv-text-muted">WHT {{ form.withholding_pct }}%</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold" style="color:var(--zv-pct, #86efac);">
                          {{ fmt(form.monthly_revenue[mi] * form.withholding_pct / 100) }}
                        </td>
                        <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-pct, #86efac);">
                          {{ fmt(annualRevenue * form.withholding_pct / 100) }}
                        </td>
                      </tr>

                    </tbody>
                  </table>
                </div>
              </div>

              <!-- DELIVERY — Collection Terms -->
              <div class="border-t fv-border pt-5">
                <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                  <div>
                    <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                      Collection Terms
                    </p>
                    <p class="text-xs fv-text-muted mt-0.5">How revenue from this service is collected</p>
                  </div>
                  <span class="text-xs font-semibold px-3 py-1 rounded-full"
                    style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                    {{ collectionTermLabel(form.collection_terms) }}
                  </span>
                </div>

                <!-- All presets for delivery base (no advance %) -->
                <div class="flex flex-wrap gap-2 mb-4">
                  <button v-for="preset in allCollectionPresets" :key="preset.key"
                    @click="applyCollectionPreset(preset.key)"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
                    :style="form.collection_terms.preset === preset.key
                      ? 'background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);'
                      : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
                    {{ preset.label }}
                  </button>
                </div>

                <!-- Custom tranches -->
                <div v-if="form.collection_terms.preset === 'custom'" class="space-y-3">
                  <p class="text-xs fv-text-muted">Define up to 5 tranches. Must sum to 100%.</p>
                  <div v-for="(tranche, ti) in form.collection_terms.tranches" :key="ti"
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
                      <button v-if="form.collection_terms.tranches.length > 1"
                        @click="form.collection_terms.tranches.splice(ti, 1)"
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
                      :style="deliveryTrancheSumValid ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-orange, #f97316);'">
                      Sum: {{ deliveryTrancheSum }}%
                      {{ deliveryTrancheSumValid ? '✓' : '— must equal 100%' }}
                    </span>
                    <button v-if="form.collection_terms.tranches.length < 5"
                      @click="form.collection_terms.tranches.push({ pct: 0, days: 30 })"
                      class="text-xs px-3 py-1 rounded-lg transition-colors"
                      style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                      + Add Tranche
                    </button>
                  </div>
                </div>
              </div>

            </template><!-- /delivery base -->


            <!-- ════════════════════════════════════════════════════
                 CONTRACT BASE MODE
            ═════════════════════════════════════════════════════ -->
            <template v-else>

              <!-- Contract settings row -->
              <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div>
                  <label class="fv-label">Execution Duration (Months)</label>
                  <!-- <p class="text-xs fv-text-muted mb-1.5">Months each contract runs</p> -->
                  <input type="number" min="1" max="12" step="1"
                    v-model.number="form.contract_execution_duration"
                    @input="onDurationChange"
                    class="fv-input-num w-full" placeholder="e.g. 3"/>
                </div>
                <div>
                  <label class="fv-label">VAT %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="form.vat_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
                <div>
                  <label class="fv-label">Withholding Tax %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="form.withholding_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
                <div>
                  <label class="fv-label">Total Annual Revenue</label>
                  <div class="rounded-xl px-3 py-2 text-sm font-bold text-center"
                    style="background:rgba(20,144,168,0.08); border:1px solid rgba(20,144,168,0.2); color:var(--zv-cyan, #48C4D8);">
                    {{ fmt(annualContractRevenue) }}
                  </div>
                </div>
              </div>

              <!-- Contract grid -->
              <div>
                <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                  <p class="text-xs font-semibold uppercase tracking-widest fv-text-muted">
                    Contract Count, Value & Execution
                  </p>
                  <button @click="resetContractGrid"
                    class="text-xs px-3 py-1 rounded-lg transition-colors"
                    style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                    ↺ Reset Grid
                  </button>
                </div>

                <div class="overflow-x-auto">
                  <table class="w-full text-sm grid-table">
                    <thead>
                      <tr style="background:var(--fv-bg);">
                        <th class="grid-th text-left" style="min-width:160px;">Row</th>
                        <th v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-th text-center" style="min-width:80px;">{{ lbl }}</th>
                        <th class="grid-th text-right" style="min-width:90px;">Total</th>
                      </tr>
                    </thead>
                    <tbody>

                      <!-- ── Contract Count ─────────────────────── -->
                      <tr style="background:rgba(12,24,41,0.6);">
                        <td class="grid-td text-xs font-semibold fv-text-muted">Contract Count</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="px-1 py-1.5 text-center relative group">
                          <input type="number" min="0" step="1"
                            v-model.number="form.contract_counts[mi]"
                            :disabled="isMonthLocked(mi)"
                            @input="recomputeContractRevenue"
                            class="grid-cell-input"
                            :style="isMonthLocked(mi) ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;' : ''"/>
                          <button v-if="!isMonthLocked(mi) && mi < 11"
                            @click="copyToRight(form.contract_counts, mi, recomputeContractRevenue)"
                            class="copy-right-btn" title="Copy to all months to the right">···</button>
                        </td>
                        <td class="grid-td text-right font-bold" style="color:var(--fv-gold);">
                          {{ fmt(totalContractCount) }}
                        </td>
                      </tr>

                      <!-- ── Contract Value ─────────────────────── -->
                      <tr style="background:rgba(186,117,23,0.04);">
                        <td class="grid-td text-xs font-semibold" style="color:var(--fv-gold);">Contract Value</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="px-1 py-1.5 text-center relative group">
                          <input type="number" min="0" step="0.01"
                            v-model.number="form.contract_values[mi]"
                            :disabled="isMonthLocked(mi)"
                            @input="recomputeContractRevenue"
                            class="grid-cell-input-price"
                            :style="isMonthLocked(mi) ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;' : ''"/>
                          <button v-if="!isMonthLocked(mi) && mi < 11"
                            @click="copyToRight(form.contract_values, mi, recomputeContractRevenue)"
                            class="copy-right-btn" title="Copy to all months to the right">···</button>
                        </td>
                        <td class="grid-td text-right text-xs fv-text-muted">—</td>
                      </tr>

                      <!-- ── Total Contract Value ───────────────── -->
                      <tr style="background:rgba(20,144,168,0.05); border-top:1px solid rgba(20,144,168,0.15);">
                        <td class="grid-td text-xs font-semibold fv-text-muted">Total Contract Value</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold fv-text-muted">
                          {{ form.contract_counts[mi] > 0 ? fmt(form.contract_counts[mi] * form.contract_values[mi]) : '—' }}
                        </td>
                        <td class="grid-td text-right text-xs font-semibold fv-text-muted">
                          {{ fmt(totalContractValue) }}
                        </td>
                      </tr>

                      <!-- ── Per-signing-month execution blocks ─── -->
                      <template v-for="(lbl, mi) in monthLabels" :key="`exec-${mi}`">
                        <template v-if="form.contract_counts[mi] > 0">

                          <!-- Signing month header -->
                          <tr style="background:rgba(186,117,23,0.08); border-top:2px solid rgba(186,117,23,0.3);">
                            <td :colspan="14" class="px-4 py-2">
                              <div class="flex items-center justify-between">
                                <span class="text-xs font-bold" style="color:var(--fv-gold);">
                                  📄 {{ lbl }} Contract —
                                  {{ fmt(form.contract_counts[mi]) }} × {{ fmt(form.contract_values[mi]) }}
                                  = {{ fmt(form.contract_counts[mi] * form.contract_values[mi]) }} EGP
                                </span>
                                <span class="text-xs px-2 py-0.5 rounded-full font-semibold"
                                  :style="execRateSumValid(mi)
                                    ? 'background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.3); color:var(--zv-green, #34d399);'
                                    : 'background:rgba(249,115,22,0.1); border:1px solid rgba(249,115,22,0.3); color:var(--zv-orange, #f97316);'">
                                  Execution rates: {{ execRateSum(mi) }}%
                                  {{ execRateSumValid(mi) ? '✓' : '— must = 100%' }}
                                </span>
                              </div>
                            </td>
                          </tr>

                          <!-- Execution rate rows — one per duration month, if within plan window -->
                          <template v-for="d in effectiveDuration(mi)" :key="`exec-${mi}-${d}`">
                            <tr v-if="(mi + d - 1) < 12"
                              style="background:rgba(12,24,41,0.4);">
                              <!-- Row label -->
                              <td class="grid-td pl-6">
                                <span class="text-xs fv-text-muted">
                                  Exec Month {{ d }}
                                  <span class="text-xs" style="color:var(--fv-gold);">({{ monthLabels[mi + d - 1] }})</span>
                                </span>
                              </td>

                              <!-- Execution Rate % — only the exec month's calendar column is active -->
                              <td v-for="(lbl2, ci) in monthLabels" :key="ci"
                                class="px-1 py-1.5 text-center">
                                <template v-if="ci === mi + d - 1">
                                  <div class="relative">
                                    <input type="number" min="0" max="100" step="0.01"
                                      :value="getExecRate(mi, d - 1)"
                                      @input="setExecRate(mi, d - 1, $event.target.value)"
                                      :disabled="isMonthLocked(mi)"
                                      class="grid-cell-input-pct"
                                      :style="isMonthLocked(mi) ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;' : ''"/>
                                    <span class="exec-pct-suffix">%</span>
                                  </div>
                                </template>
                                <template v-else>
                                  <span class="text-xs" style="color:var(--fv-border);">—</span>
                                </template>
                              </td>

                              <!-- Execution Amount -->
                              <td class="grid-td text-right font-bold" style="color:var(--zv-cyan, #48C4D8);">
                                {{ fmt(getExecAmount(mi, d - 1)) }}
                              </td>
                            </tr>
                          </template>

                          <!-- Execution Amount label row (read-only summary per signing month) -->
                          <tr style="background:rgba(20,144,168,0.06);">
                            <td class="grid-td pl-6 text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                              Execution Amount
                            </td>
                            <td v-for="(lbl2, ci) in monthLabels" :key="ci"
                              class="grid-td text-center text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                              {{ getExecAmountForCalendarMonth(mi, ci) > 0 ? fmt(getExecAmountForCalendarMonth(mi, ci)) : '—' }}
                            </td>
                            <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                              {{ fmt(totalExecAmountForSigningMonth(mi)) }}
                            </td>
                          </tr>

                        </template>
                      </template>

                      <!-- ── Contracts Revenue summary row ─────── -->
                      <tr style="background:rgba(20,144,168,0.12); border-top:2px solid rgba(20,144,168,0.3);">
                        <td class="grid-td text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          Contracts Revenue
                          <span class="text-xs font-normal fv-text-muted ml-1">(all executions)</span>
                        </td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ form.monthly_revenue[mi] > 0 ? fmt(form.monthly_revenue[mi]) : '—' }}
                        </td>
                        <td class="grid-td text-right font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt(annualContractRevenue) }}
                        </td>
                      </tr>

                      <!-- VAT row -->
                      <tr v-if="form.vat_pct > 0" style="background:rgba(17,34,64,0.3);">
                        <td class="grid-td text-xs fv-text-muted">VAT {{ form.vat_pct }}%</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ form.monthly_revenue[mi] > 0 ? fmt(form.monthly_revenue[mi] * form.vat_pct / 100) : '—' }}
                        </td>
                        <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt(annualContractRevenue * form.vat_pct / 100) }}
                        </td>
                      </tr>

                      <!-- WHT row -->
                      <tr v-if="form.withholding_pct > 0" style="background:rgba(17,34,64,0.3);">
                        <td class="grid-td text-xs fv-text-muted">WHT {{ form.withholding_pct }}%</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold" style="color:var(--zv-pct, #86efac);">
                          {{ form.monthly_revenue[mi] > 0 ? fmt(form.monthly_revenue[mi] * form.withholding_pct / 100) : '—' }}
                        </td>
                        <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-pct, #86efac);">
                          {{ fmt(annualContractRevenue * form.withholding_pct / 100) }}
                        </td>
                      </tr>

                    </tbody>
                  </table>
                </div>
              </div>

              <!-- CONTRACT — Collection Terms -->
              <div class="border-t fv-border pt-5">
                <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                  <div>
                    <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                      Collection Terms
                    </p>
                    <p class="text-xs fv-text-muted mt-0.5">
                      Cash = collected upon execution month. Custom = advance at signing + tranches on execution.
                    </p>
                  </div>
                  <span class="text-xs font-semibold px-3 py-1 rounded-full"
                    style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                    {{ collectionTermLabel(form.collection_terms) }}
                  </span>
                </div>

                <!-- Contract presets — Cash & Custom only -->
                <div class="flex flex-wrap gap-2 mb-4">
                  <button v-for="preset in contractCollectionPresets" :key="preset.key"
                    @click="applyCollectionPreset(preset.key)"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
                    :style="form.collection_terms.preset === preset.key
                      ? 'background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);'
                      : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
                    {{ preset.label }}
                  </button>
                </div>

                <!-- Advance Payment % — only for custom in contract mode -->
                <div v-if="form.collection_terms.preset === 'custom'" class="space-y-4">
                  <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    <div>
                      <label class="fv-label">Advance Payment %</label>
                      <p class="text-xs fv-text-muted mb-1.5">Collected at contract signing month</p>
                      <div class="relative">
                        <input type="number" min="0" max="99" step="1"
                          v-model.number="form.collection_terms.advance_pct"
                          class="fv-input-pct w-full" placeholder="0"/>
                        <span class="pct-suffix">%</span>
                      </div>
                    </div>
                    <div class="sm:col-span-3 flex items-end">
                      <div class="rounded-xl px-4 py-2 text-xs"
                        style="background:rgba(186,117,23,0.08); border:1px solid rgba(186,117,23,0.25);">
                        <span style="color:var(--fv-gold);">Remaining for tranches: </span>
                        <span class="font-bold" style="color:var(--fv-gold);">
                          {{ 100 - (form.collection_terms.advance_pct || 0) }}%
                        </span>
                        <span class="fv-text-muted ml-2">— collected based on execution month of contract</span>
                      </div>
                    </div>
                  </div>

                  <!-- Custom tranches — target is 100% - advance% -->
                  <div class="space-y-3">
                    <p class="text-xs fv-text-muted">
                      Define up to 5 tranches. Must sum to
                      <strong style="color:var(--fv-gold);">{{ 100 - (form.collection_terms.advance_pct || 0) }}%</strong>
                      (remaining after advance).
                    </p>
                    <div v-for="(tranche, ti) in form.collection_terms.tranches" :key="ti"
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
                        <label class="fv-label">Due (days after execution month)</label>
                        <input type="number" min="0" step="1"
                          v-model.number="tranche.days" class="fv-input-num w-full" placeholder="30"/>
                      </div>
                      <div class="flex items-end">
                        <button v-if="form.collection_terms.tranches.length > 1"
                          @click="form.collection_terms.tranches.splice(ti, 1)"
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
                        :style="contractTrancheSumValid ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-orange, #f97316);'">
                        Sum: {{ contractTrancheSum }}%
                        {{ contractTrancheSumValid
                          ? '✓'
                          : `— must equal ${100 - (form.collection_terms.advance_pct || 0)}%` }}
                      </span>
                      <button v-if="form.collection_terms.tranches.length < 5"
                        @click="form.collection_terms.tranches.push({ pct: 0, days: 30 })"
                        class="text-xs px-3 py-1 rounded-lg transition-colors"
                        style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                        + Add Tranche
                      </button>
                    </div>
                  </div>
                </div>

              </div>

            </template><!-- /contract base -->

          </div><!-- /card body -->
        </div><!-- /revenue projection card -->

        <!-- Bottom action buttons -->
        <div class="flex justify-end gap-3 pb-6">
          <button @click="doSave('back')" :disabled="!!saving"
            class="inline-flex items-center gap-2 text-sm font-semibold px-6 py-3 rounded-xl transition-all disabled:opacity-50"
            style="background:transparent; color:var(--fv-text-muted); border:1px solid var(--fv-border);">
            {{ saving === 'back' ? 'Saving…' : 'Save & Back to Status' }}
          </button>
          <button v-if="nextServiceItemId" @click="doSave('next')" :disabled="!!saving"
            class="inline-flex items-center gap-2 text-sm font-semibold px-6 py-3 rounded-xl transition-all disabled:opacity-50"
            style="background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);">
            <svg v-if="saving === 'next'" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            {{ saving === 'next' ? 'Saving…' : 'Save & Next →' }}
          </button>
          <button v-else @click="doSave('back')" :disabled="!!saving"
            class="inline-flex items-center gap-2 text-sm font-semibold px-6 py-3 rounded-xl transition-all disabled:opacity-50"
            style="background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);">
            <svg v-if="saving === 'finish'" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            {{ saving === 'finish' ? 'Saving…' : 'Save & Finish ✓' }}
          </button>
        </div>

      </div><!-- /body -->
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ── Props ──────────────────────────────────────────────────────────────
const props = defineProps({
  company:           { type: Object,  required: true },
  plan:              { type: Object,  required: true },
  serviceItem:       { type: Object,  required: true },
  savedData:         { type: Object,  default: () => ({}) },
  lockedMonths:      { type: Array,   default: () => [] },
  expenseItems:      { type: Array,   default: () => [] },
  nextServiceItemId: { type: Number,  default: null },
  planNav:           { type: Object,  default: () => ({}) },
})

// ── Month labels ───────────────────────────────────────────────────────
const MONTH_NAMES = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
const planStart   = new Date(props.plan.start_date)
const monthLabels = Array.from({ length: 12 }, (_, i) => {
  const d = new Date(planStart.getFullYear(), planStart.getMonth() + i, 1)
  return MONTH_NAMES[d.getMonth()] + " '" + String(d.getFullYear()).slice(2)
})

function isMonthLocked(mi) {
  return props.lockedMonths.includes(mi)
}

// ── Restore saved contract execution rates ─────────────────────────────
// Stored as: { "0": [rate0, rate1, rate2], "3": [rate0, rate1, rate2], ... }
// Key = signing month index (string), value = array of rates per exec slot
function restoreExecRates() {
  const saved = props.savedData.contract_execution_rates
  if (saved && typeof saved === 'object') {
    const result = {}
    for (const [k, v] of Object.entries(saved)) {
      result[parseInt(k)] = Array.isArray(v) ? v.map(r => parseFloat(r) || 0) : []
    }
    return result
  }
  return {}
}

// ── Form state ─────────────────────────────────────────────────────────
const form = reactive({
  projection_mode: props.savedData.projection_mode ?? 'delivery',

  // Delivery base fields
  unit_price_fill:   0,
  unit_price_values: [...(props.savedData.unit_price_values ?? Array(12).fill(0))],
  quantity_values:   [...(props.savedData.quantity_values  ?? Array(12).fill(0))],
  monthly_revenue:   [...(props.savedData.monthly_revenue  ?? Array(12).fill(0))],

  // Contract base fields
  contract_execution_duration: props.savedData.contract_execution_duration ?? 1,
  contract_counts: [...(props.savedData.contract_counts ?? Array(12).fill(0))],
  contract_values: [...(props.savedData.contract_values ?? Array(12).fill(0))],
  // execution_rates[signingMonth] = [rate_exec0, rate_exec1, ...] (0-100 scale)
  execution_rates: restoreExecRates(),

  // Shared
  vat_pct:         props.savedData.vat_pct         ?? 0,
  withholding_pct: props.savedData.withholding_pct ?? 0,
  collection_terms: {
    preset:      props.savedData.collection_terms?.preset      ?? 'cash',
    advance_pct: props.savedData.collection_terms?.advance_pct ?? 0,
    tranches: (() => {
      const preset = props.savedData.collection_terms?.preset ?? 'cash'
      const raw    = props.savedData.collection_terms?.tranches
      if (preset === 'custom' && Array.isArray(raw) && raw.length) {
        return raw.slice(0, 5).map(t => ({ pct: t.pct ?? 0, days: t.days ?? 0 }))
      }
      return [{ pct: 100, days: 0 }]
    })(),
  },
})

// ── Projection mode switch ─────────────────────────────────────────────
function setProjectionMode(mode) {
  form.projection_mode = mode
  // Reset collection preset to cash when switching to contract mode
  // if current preset is quarterly/semi/annual (not valid for contract)
  if (mode === 'contract' && !['cash', 'custom'].includes(form.collection_terms.preset)) {
    form.collection_terms.preset = 'cash'
    form.collection_terms.tranches = [{ pct: 100, days: 0 }]
    form.collection_terms.advance_pct = 0
  }
}

// ── Collection presets ─────────────────────────────────────────────────
const allCollectionPresets = [
  { key: 'cash',         label: 'Cash' },
  { key: 'quarterly',    label: 'Quarterly' },
  { key: 'semi_annually', label: 'Semi-Annual' },
  { key: 'annually',     label: 'Annual' },
  { key: 'custom',       label: 'Custom' },
]
const contractCollectionPresets = [
  { key: 'cash',   label: 'Cash' },
  { key: 'custom', label: 'Custom' },
]

function applyCollectionPreset(preset) {
  form.collection_terms.preset = preset
  if (preset !== 'custom') {
    form.collection_terms.tranches = [{ pct: 100, days: 0 }]
    form.collection_terms.advance_pct = 0
  } else if (!form.collection_terms.tranches.length) {
    form.collection_terms.tranches = [{ pct: 100, days: 0 }]
  }
}

function collectionTermLabel(terms) {
  const map = { cash: 'Cash', quarterly: 'Quarterly', semi_annually: 'Semi-Annual', annually: 'Annual', custom: 'Custom' }
  const adv = terms.advance_pct > 0 ? ` · ${terms.advance_pct}% advance` : ''
  return (map[terms.preset] ?? terms.preset) + adv
}

// ── Delivery base computed ─────────────────────────────────────────────
const annualQty     = computed(() => form.quantity_values.reduce((s, v) => s + (v || 0), 0))
const annualRevenue = computed(() => form.monthly_revenue.reduce((s, v) => s + (v || 0), 0))

function recomputeDeliveryRevenue() {
  for (let mi = 0; mi < 12; mi++) {
    if (isMonthLocked(mi)) continue
    form.monthly_revenue[mi] = Math.round(
      (form.quantity_values[mi] || 0) * (form.unit_price_values[mi] || 0) * 10000
    ) / 10000
  }
}

function fillUnitPrice() {
  const val = form.unit_price_fill || 0
  for (let mi = 0; mi < 12; mi++) {
    if (!isMonthLocked(mi)) form.unit_price_values[mi] = val
  }
  recomputeDeliveryRevenue()
}

function resetDeliveryGrid() {
  for (let mi = 0; mi < 12; mi++) {
    if (!isMonthLocked(mi)) {
      form.quantity_values[mi]   = 0
      form.unit_price_values[mi] = 0
      form.monthly_revenue[mi]   = 0
    }
  }
  form.unit_price_fill = 0
}

// ── Contract base computed ─────────────────────────────────────────────
const totalContractCount = computed(() => form.contract_counts.reduce((s, v) => s + (v || 0), 0))
const totalContractValue = computed(() => {
  let sum = 0
  for (let mi = 0; mi < 12; mi++) {
    sum += (form.contract_counts[mi] || 0) * (form.contract_values[mi] || 0)
  }
  return sum
})

// How many exec duration slots actually fall within the 12-month window for a given signing month
function effectiveDuration(signingMonth) {
  const dur = form.contract_execution_duration || 1
  const slots = []
  for (let d = 1; d <= dur; d++) {
    if (signingMonth + d - 1 < 12) slots.push(d)
  }
  return slots
}

// Get/set execution rate for signing month mi, slot index si (0-based)
function getExecRate(mi, si) {
  if (!form.execution_rates[mi]) return 0
  return form.execution_rates[mi][si] ?? 0
}

function setExecRate(mi, si, val) {
  if (!form.execution_rates[mi]) {
    form.execution_rates[mi] = Array(form.contract_execution_duration || 1).fill(0)
  }
  form.execution_rates[mi][si] = parseFloat(val) || 0
  recomputeContractRevenue()
}

// Execution amount for signing month mi, slot si
function getExecAmount(mi, si) {
  const rate      = getExecRate(mi, si) / 100
  const totalVal  = (form.contract_counts[mi] || 0) * (form.contract_values[mi] || 0)
  return Math.round(totalVal * rate * 100) / 100
}

// Execution amount landing in calendar month ci, from signing month mi
function getExecAmountForCalendarMonth(mi, ci) {
  const dur = form.contract_execution_duration || 1
  for (let d = 1; d <= dur; d++) {
    if (mi + d - 1 === ci) {
      return getExecAmount(mi, d - 1)
    }
  }
  return 0
}

// Total execution amount for a signing month (sum across all exec slots)
function totalExecAmountForSigningMonth(mi) {
  const slots = effectiveDuration(mi)
  return slots.reduce((s, d) => s + getExecAmount(mi, d - 1), 0)
}

// Execution rate sum and validation per signing month
function execRateSum(mi) {
  const dur    = form.contract_execution_duration || 1
  let sum = 0
  for (let si = 0; si < dur; si++) {
    if (mi + si < 12) sum += getExecRate(mi, si)
  }
  return Math.round(sum * 100) / 100
}

function execRateSumValid(mi) {
  return Math.abs(execRateSum(mi) - 100) < 0.01
}

// Recompute monthly_revenue from all contract execution amounts
function recomputeContractRevenue() {
  const rev = Array(12).fill(0)
  for (let mi = 0; mi < 12; mi++) {
    if (!form.contract_counts[mi] || form.contract_counts[mi] <= 0) continue
    const dur = form.contract_execution_duration || 1
    for (let d = 1; d <= dur; d++) {
      const calMonth = mi + d - 1
      if (calMonth >= 12) break // drop — outside plan window
      rev[calMonth] += getExecAmount(mi, d - 1)
    }
  }
  for (let mi = 0; mi < 12; mi++) {
    if (!isMonthLocked(mi)) {
      form.monthly_revenue[mi] = Math.round(rev[mi] * 100) / 100
    }
  }
}

const annualContractRevenue = computed(() => form.monthly_revenue.reduce((s, v) => s + (v || 0), 0))

function resetContractGrid() {
  for (let mi = 0; mi < 12; mi++) {
    if (!isMonthLocked(mi)) {
      form.contract_counts[mi] = 0
      form.contract_values[mi] = 0
      form.monthly_revenue[mi] = 0
      delete form.execution_rates[mi]
    }
  }
}

function onDurationChange() {
  // Clear all execution rates when duration changes — they are now stale
  form.execution_rates = {}
  recomputeContractRevenue()
}

// ── Tranche sum validation ─────────────────────────────────────────────
const deliveryTrancheSum  = computed(() =>
  form.collection_terms.tranches.reduce((s, t) => s + (t.pct || 0), 0))
const deliveryTrancheSumValid = computed(() => deliveryTrancheSum.value === 100)

const contractTrancheSum = computed(() =>
  form.collection_terms.tranches.reduce((s, t) => s + (t.pct || 0), 0))
const contractTrancheSumValid = computed(() =>
  Math.abs(contractTrancheSum.value - (100 - (form.collection_terms.advance_pct || 0))) < 0.01)

// ── Copy-to-right ──────────────────────────────────────────────────────
function copyToRight(arr, fromIndex, afterFn) {
  const val = arr[fromIndex] || 0
  for (let i = fromIndex + 1; i < 12; i++) {
    if (!isMonthLocked(i)) arr[i] = val
  }
  if (afterFn) afterFn()
}

// ── Save ───────────────────────────────────────────────────────────────
const saving   = ref(null)
const flashMsg = ref(null)
let   flashTimer = null

function showFlash(type, text) {
  flashMsg.value = { type, text }
  clearTimeout(flashTimer)
  flashTimer = setTimeout(() => { flashMsg.value = null }, 3500)
}

function buildPayload() {
  const base = {
    projection_mode:  form.projection_mode,
    vat_pct:          form.vat_pct,
    withholding_pct:  form.withholding_pct,
    collection_terms: form.collection_terms,
    monthly_revenue:  form.monthly_revenue,
  }

  if (form.projection_mode === 'delivery') {
    return {
      ...base,
      unit_price_values: form.unit_price_values,
      quantity_values:   form.quantity_values,
    }
  } else {
    // Serialise execution_rates with string keys for JSON consistency
    const execRates = {}
    for (const [k, v] of Object.entries(form.execution_rates)) {
      execRates[String(k)] = v
    }
    return {
      ...base,
      contract_execution_duration: form.contract_execution_duration,
      contract_counts:             form.contract_counts,
      contract_values:             form.contract_values,
      contract_execution_rates:    execRates,
    }
  }
}

function getCsrf() {
  const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return c ? decodeURIComponent(c) : ''
}

async function doSave(mode) {
  if (saving.value) return
  saving.value = mode
  try {
    const res = await fetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/projection/service-item/${props.serviceItem.service_item_id}`,
      {
        method: 'POST',
        credentials: 'include',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-XSRF-TOKEN': getCsrf(),
        },
        body: JSON.stringify(buildPayload()),
      }
    )
    const json = await res.json()
    if (json.success) {
      if (mode === 'next' && props.nextServiceItemId) {
        window.location.href = `/companies/${props.company.id}/plans/${props.plan.id}/projection/service-item/${props.nextServiceItemId}`
      } else {
        window.location.href = `/companies/${props.company.id}/plans/${props.plan.id}/service-items/status`
      }
    } else {
      showFlash('error', json.message ?? 'Save failed. Please try again.')
      saving.value = null
    }
  } catch {
    showFlash('error', 'Network error. Please try again.')
    saving.value = null
  }
}

// ── Formatter ──────────────────────────────────────────────────────────
function fmt(n) {
  if (n == null || isNaN(n) || n === 0) return n === 0 ? '0' : '—'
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

.exec-pct-suffix {
  position: absolute;
  right: 4px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.65rem;
  color: var(--zv-pct, #86efac);
  pointer-events: none;
}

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
}
.grid-td {
  padding: 8px 10px;
  font-size: 0.75rem;
}

.grid-cell-input {
  width: 100%;
  text-align: center;
  font-size: 0.75rem;
  font-weight: 700;
  border-radius: 6px;
  padding: 5px 4px;
  background: var(--fv-bg-input);
  border: 1px solid var(--fv-border);
  color: var(--zv-cyan, #48C4D8);
  outline: none;
  transition: border-color 0.15s;
}
.grid-cell-input:focus { border-color: var(--fv-border-focus); }
.grid-cell-input::placeholder { color: #475569; font-weight: 400; }

.grid-cell-input-price {
  width: 100%;
  text-align: center;
  font-size: 0.75rem;
  font-weight: 700;
  border-radius: 6px;
  padding: 5px 4px;
  background: var(--fv-bg-input);
  border: 1px solid rgba(186,117,23,0.35);
  color: var(--fv-gold);
  outline: none;
  transition: border-color 0.15s;
}
.grid-cell-input-price:focus { border-color: var(--fv-gold); }
.grid-cell-input-price::placeholder { color: #475569; font-weight: 400; }

/* Execution rate % input in grid — green, compact */
.grid-cell-input-pct {
  width: 100%;
  text-align: center;
  font-size: 0.72rem;
  font-weight: 700;
  border-radius: 6px;
  padding: 5px 18px 5px 4px;
  background: var(--fv-bg-input);
  border: 1px solid rgba(134,239,172,0.3);
  color: var(--zv-pct, #86efac);
  outline: none;
  transition: border-color 0.15s;
}
.grid-cell-input-pct:focus { border-color: var(--zv-pct, #86efac); }
.grid-cell-input-pct::placeholder { color: #475569; font-weight: 400; }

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