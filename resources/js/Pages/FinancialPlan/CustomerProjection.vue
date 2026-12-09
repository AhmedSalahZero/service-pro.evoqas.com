<template>
  <Head :title="`Projection — ${customer.customer_name}`" />
  <AuthenticatedLayout>
   <div class="min-h-screen fv-bg">
       <!-- ── PLAN NAV ──────────────────────────────────────────────────── -->
    <PlanNav v-if="planNav" v-bind="planNav" />

      <!-- ══ HEADER ══════════════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="route('company.plans.customers.status', [company.id, plan.id])"
            class="inline-flex items-center gap-2 text-sm fv-text-muted hover:fv-text-primary transition-colors mb-4">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Customer Status
          </Link>

          <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--fv-gold);">
            {{ company.name }} · {{ plan.name }} · Customer Projection
          </p>

          <div class="flex items-start justify-between gap-4 flex-wrap">
            <div>
              <h1 class="text-2xl font-bold fv-text-primary">{{ customer.customer_name }}</h1>
              <p class="text-sm fv-text-muted mt-0.5">
                <template v-if="customer.is_new_customer">
                  Projected new customer · Slot {{ customer.slot }} of {{ plan.new_customer_count ?? '?' }}
                  · {{ serviceItems.length }} service {{ serviceItems.length === 1 ? 'item' : 'items' }}
                  · {{ monthLabels[0] }} – {{ monthLabels[11] }}
                </template>
                <template v-else>
                  {{ customer.business_sector ?? 'No sector' }}
                  · {{ serviceItems.length }} service {{ serviceItems.length === 1 ? 'item' : 'items' }}
                  · {{ monthLabels[0] }} – {{ monthLabels[11] }}
                </template>
              </p>
              <!-- Slot prev / next navigation — only shown for new customers -->
              <div v-if="customer.is_new_customer && (prevSlot || nextSlot)"
                class="flex items-center gap-3 mt-2">
                <Link v-if="prevSlot"
                  :href="`/companies/${company.id}/plans/${plan.id}/projection/new-customer/${prevSlot}`"
                  class="inline-flex items-center gap-1 text-xs font-semibold px-3 py-1 rounded-full transition-all hover:opacity-80"
                  style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--zv-amber, #FAC775);">
                  ← New Customer {{ prevSlot }}
                </Link>
                <Link v-if="nextSlot"
                  :href="`/companies/${company.id}/plans/${plan.id}/projection/new-customer/${nextSlot}`"
                  class="inline-flex items-center gap-1 text-xs font-semibold px-3 py-1 rounded-full transition-all hover:opacity-80"
                  style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--zv-amber, #FAC775);">
                  New Customer {{ nextSlot }} →
                </Link>
              </div>
            </div>
            <!-- Action buttons -->
            <div class="flex items-center gap-2 flex-wrap">
              <button @click="saveDraft" :disabled="saving"
                class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-xl transition-all disabled:opacity-50"
                style="background:transparent; color:var(--fv-text-muted); border:1px solid var(--fv-border);">
                <svg v-if="saving === 'draft'" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving === 'draft' ? 'Saving…' : 'Save Draft' }}
              </button>
              <button @click="saveAndCalculate" :disabled="saving"
                class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-xl transition-all disabled:opacity-50"
                style="background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);">
                <svg v-if="saving === 'calc'" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                {{ saving === 'calc' ? 'Calculating…' : 'Save & Calculate' }}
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
             SECTION 1 — REVENUE PROJECTION per service item
        ═══════════════════════════════════════════════════════════ -->
        <div v-for="svc in serviceItems" :key="svc.service_item_id"
          class="fv-card-bg border fv-border rounded-xl overflow-visible">

          <!-- Service header -->
          <div class="px-6 py-4 border-b fv-border flex items-center justify-between gap-4 flex-wrap"
            style="background:rgba(20,144,168,0.05);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">Revenue Projection</p>
              <h2 class="text-base font-bold fv-text-primary mt-0.5">{{ svc.service_item_name }}</h2>
              <p v-if="svc.category_name" class="text-xs fv-text-muted mt-0.5">{{ svc.category_name }}</p>
            </div>
            <!-- Contract type toggle -->
            <div class="flex items-center gap-1 rounded-xl p-1"
              style="background:var(--fv-bg); border:1px solid var(--fv-border);">
              <button @click="svc.contract_type = 'retainer'"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold transition-all"
                :style="svc.contract_type === 'retainer'
                  ? 'background:var(--fv-blue); color:#fff;'
                  : 'background:transparent; color:var(--fv-text-muted);'">
                Retainer
              </button>
              <button @click="svc.contract_type = 'upon_completion'"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold transition-all"
                :style="svc.contract_type === 'upon_completion'
                  ? 'background:var(--fv-blue); color:#fff;'
                  : 'background:transparent; color:var(--fv-text-muted);'">
                Upon Completion
              </button>
            </div>
          </div>

          <div class="p-6 space-y-6">

            <!-- ── RETAINER ─────────────────────────────────────────── -->
            <template v-if="svc.contract_type === 'retainer'">
              <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
                <div>
                  <label class="fv-label">Start Date</label>
                  <input type="date" v-model="svc.retainer.start_date"
                    @change="autoFillRetainer(svc)" class="fv-input-text w-full"/>
                </div>
                <div>
                  <label class="fv-label">End Date</label>
                  <input type="date" v-model="svc.retainer.end_date"
                    @change="autoFillRetainer(svc)" class="fv-input-text w-full"/>
                </div>
                <div>
                  <label class="fv-label">Monthly Amount</label>
                  <input type="number" min="0" step="0.01" v-model.number="svc.retainer.monthly_amount"
                    @input="autoFillRetainer(svc)" class="fv-input-num w-full" placeholder="0"/>
                </div>
                <!-- VAT % — NEW: before Withholding -->
                <div>
                  <label class="fv-label">VAT %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="svc.retainer.vat_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
                <div>
                  <label class="fv-label">Withholding Tax %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="svc.retainer.withholding_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
                <div>
                  <label class="fv-label">To Be Renewed?</label>
                  <div class="flex items-center gap-2 mt-2">
                    <button @click="svc.retainer.to_be_renewed = !svc.retainer.to_be_renewed"
                      class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors flex-shrink-0"
                      :style="svc.retainer.to_be_renewed
                        ? 'background:var(--fv-gold);'
                        : 'background:rgba(255,255,255,0.12);'">
                      <span class="inline-block h-4 w-4 rounded-full bg-white shadow transition-transform"
                        :style="svc.retainer.to_be_renewed
                          ? 'transform:translateX(20px)'
                          : 'transform:translateX(4px)'"/>
                    </button>
                    <span class="text-sm fv-text-primary">
                      {{ svc.retainer.to_be_renewed ? 'Yes' : 'No' }}
                    </span>
                  </div>
                </div>
              </div>

              <!-- Renewal fields -->
              <div v-if="svc.retainer.to_be_renewed"
                class="rounded-xl p-4"
                style="background:rgba(186,117,23,0.06); border:1px solid rgba(186,117,23,0.18);">
                <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color:var(--fv-gold);">
                  Renewal Terms
                </p>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                  <div>
                    <label class="fv-label">Renewal Duration</label>
                    <div class="flex items-center gap-2">
                      <input type="number" min="1" step="1"
                        v-model.number="svc.retainer.renewal_duration_months"
                        @input="autoFillRetainer(svc)"
                        class="fv-input-num w-full" placeholder="12"/>
                      <span class="text-xs fv-text-muted whitespace-nowrap">months</span>
                    </div>
                  </div>
                  <div>
                    <label class="fv-label">Renewal Increase %</label>
                    <div class="relative">
                      <input type="number" min="0" max="100" step="0.01"
                        v-model.number="svc.retainer.renewal_increase_pct"
                        @input="autoFillRetainer(svc)"
                        class="fv-input-pct w-full" placeholder="0"/>
                      <span class="pct-suffix">%</span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- 12-month revenue grid -->
              <div>
                <div class="flex items-center justify-between mb-3">
                  <p class="text-xs font-semibold uppercase tracking-widest fv-text-muted">
                    Monthly Revenue Grid
                  </p>
                  <button @click="autoFillRetainer(svc)"
                    class="text-xs px-3 py-1 rounded-lg transition-colors"
                    style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                    ↺ Reset Grid from Amount
                  </button>
                </div>
                <div class="overflow-x-auto">
                  <table class="w-full text-sm grid-table">
                    <thead>
                      <tr style="background:var(--fv-bg);">
                        <th class="grid-th text-left w-24">Item</th>
                        <th v-for="(lbl, mi) in monthLabels" :key="mi" class="grid-th text-center" style="min-width:68px;">{{ lbl }}</th>
                        <th class="grid-th text-right">Total</th>
                      </tr>
                    </thead>
                    <tbody>
                      <!-- Revenue row with copy-right dots -->
                      <tr style="background:rgba(12,24,41,0.6);">
                        <td class="grid-td text-xs fv-text-muted font-medium">Revenue</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi" class="px-1 py-1.5 text-center relative group">
                          <input type="number" min="0" step="0.01"
                            v-model.number="svc.retainer.monthly_values[mi]"
                            :disabled="isMonthLocked(mi)"
                            class="grid-cell-input"
                            :style="isMonthLocked(mi) ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;' : ''"/>
                          <!-- Copy-to-right button — appears on hover, hidden on last column and locked -->
                          <button v-if="!isMonthLocked(mi) && mi < 11"
                            @click="copyToRight(svc.retainer.monthly_values, mi)"
                            class="copy-right-btn"
                            title="Copy to all months to the right">
                            ···
                          </button>
                        </td>
                        <td class="grid-td text-right font-bold" style="color:var(--fv-gold);">
                          {{ fmt(svc.retainer.monthly_values.reduce((s,v)=>s+(v||0),0)) }}
                        </td>
                      </tr>
                      <!-- VAT row — shown when vat_pct > 0 -->
                      <tr v-if="svc.retainer.vat_pct > 0" style="background:rgba(17,34,64,0.4);">
                        <td class="grid-td text-xs fv-text-muted">VAT {{ svc.retainer.vat_pct }}%</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt((svc.retainer.monthly_values[mi]||0) * svc.retainer.vat_pct / 100) }}
                        </td>
                        <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt(svc.retainer.monthly_values.reduce((s,v)=>s+(v||0),0) * svc.retainer.vat_pct / 100) }}
                        </td>
                      </tr>
                      <!-- WHT row — shown when withholding_pct > 0 -->
                      <tr v-if="svc.retainer.withholding_pct > 0" style="background:rgba(17,34,64,0.4);">
                        <td class="grid-td text-xs fv-text-muted">WHT {{ svc.retainer.withholding_pct }}%</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold" style="color:var(--zv-pct, #86efac);">
                          {{ fmt((svc.retainer.monthly_values[mi]||0) * svc.retainer.withholding_pct / 100) }}
                        </td>
                        <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-pct, #86efac);">
                          {{ fmt(svc.retainer.monthly_values.reduce((s,v)=>s+(v||0),0) * svc.retainer.withholding_pct / 100) }}
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </template>

            <!-- ── UPON COMPLETION ──────────────────────────────────── -->
            <template v-else>
              <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                <div>
                  <label class="fv-label">Contract Start Date</label>
                  <input type="date" v-model="svc.upon_completion.start_date"
                    class="fv-input-text w-full"/>
                </div>
                <div>
                  <label class="fv-label">Contract Amount</label>
                  <input type="number" min="0" step="0.01"
                    v-model.number="svc.upon_completion.contract_amount"
                    class="fv-input-num w-full" placeholder="0"/>
                </div>
                <!-- VAT % — NEW: before Withholding -->
                <div>
                  <label class="fv-label">VAT %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="svc.upon_completion.vat_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
                <div>
                  <label class="fv-label">Withholding Tax %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="svc.upon_completion.withholding_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
                <div>
                  <label class="fv-label">Allocated vs Contract</label>
                  <div class="rounded-xl px-3 py-2 text-sm font-bold text-center"
                    :style="ucAllocated(svc) === svc.upon_completion.contract_amount && svc.upon_completion.contract_amount > 0
                      ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:var(--zv-green, #34d399);'
                      : 'background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);'">
                    {{ fmt(ucAllocated(svc)) }} / {{ fmt(svc.upon_completion.contract_amount) }}
                  </div>
                </div>
              </div>

              <!-- 12-month allocation grid -->
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest mb-3 fv-text-muted">
                  Revenue Allocation — 12 Months
                </p>
                <div class="overflow-x-auto">
                  <table class="w-full text-sm grid-table">
                    <thead>
                      <tr style="background:var(--fv-bg);">
                        <th class="grid-th text-left w-24">Item</th>
                        <th v-for="(lbl, mi) in monthLabels" :key="mi" class="grid-th text-center" style="min-width:68px;">{{ lbl }}</th>
                        <th class="grid-th text-right">Total</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr style="background:rgba(12,24,41,0.6);">
                        <td class="grid-td text-xs fv-text-muted font-medium">Revenue</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi" class="px-1 py-1.5 text-center relative group">
                          <input type="number" min="0" step="0.01"
                            v-model.number="svc.upon_completion.monthly_values[mi]"
                            :disabled="isMonthLocked(mi)"
                            class="grid-cell-input"
                            :style="isMonthLocked(mi) ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;' : ''"/>
                          <button v-if="!isMonthLocked(mi) && mi < 11"
                            @click="copyToRight(svc.upon_completion.monthly_values, mi)"
                            class="copy-right-btn"
                            title="Copy to all months to the right">
                            ···
                          </button>
                        </td>
                        <td class="grid-td text-right font-bold"
                          :style="ucAllocated(svc) === svc.upon_completion.contract_amount && svc.upon_completion.contract_amount > 0
                            ? 'color:var(--zv-green, #34d399);' : 'color:var(--fv-gold);'">
                          {{ fmt(ucAllocated(svc)) }}
                        </td>
                      </tr>
                      <tr v-if="svc.upon_completion.vat_pct > 0" style="background:rgba(17,34,64,0.4);">
                        <td class="grid-td text-xs fv-text-muted">VAT {{ svc.upon_completion.vat_pct }}%</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt((svc.upon_completion.monthly_values[mi]||0) * svc.upon_completion.vat_pct / 100) }}
                        </td>
                        <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                          {{ fmt(ucAllocated(svc) * svc.upon_completion.vat_pct / 100) }}
                        </td>
                      </tr>
                      <tr v-if="svc.upon_completion.withholding_pct > 0" style="background:rgba(17,34,64,0.4);">
                        <td class="grid-td text-xs fv-text-muted">WHT {{ svc.upon_completion.withholding_pct }}%</td>
                        <td v-for="(lbl, mi) in monthLabels" :key="mi"
                          class="grid-td text-center text-xs font-semibold" style="color:var(--zv-pct, #86efac);">
                          {{ fmt((svc.upon_completion.monthly_values[mi]||0) * svc.upon_completion.withholding_pct / 100) }}
                        </td>
                        <td class="grid-td text-right text-xs font-bold" style="color:var(--zv-pct, #86efac);">
                          {{ fmt(ucAllocated(svc) * svc.upon_completion.withholding_pct / 100) }}
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </template>

            <!-- ══ COLLECTION TERMS ═════════════════════════════════ -->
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
                  {{ collectionTermLabel(svc.collection_terms) }}
                </span>
              </div>

              <!-- Preset pills -->
              <div class="flex flex-wrap gap-2 mb-4">
                <button v-for="preset in collectionPresets" :key="preset.key"
                  @click="applyCollectionPreset(svc, preset.key)"
                  class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
                  :style="svc.collection_terms.preset === preset.key
                    ? 'background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);'
                    : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
                  {{ preset.label }}
                </button>
              </div>

              <!-- Advance Payment % — Upon Completion only -->
              <div v-if="svc.contract_type === 'upon_completion'" class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-4">
                <div>
                  <label class="fv-label">Advance Payment %</label>
                  <p class="text-xs fv-text-muted mb-1.5">% of total contract amount collected at signing</p>
                  <div class="relative">
                    <input type="number" min="0" max="99" step="1"
                      v-model.number="svc.collection_terms.advance_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                  <p v-if="svc.collection_terms.advance_pct > 0 && svc.upon_completion.contract_amount > 0"
                    class="text-xs mt-1.5 font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                    = {{ fmt(svc.upon_completion.contract_amount * svc.collection_terms.advance_pct / 100) }}
                    of {{ fmt(svc.upon_completion.contract_amount) }} contract
                  </p>
                </div>
              </div>

              <!-- Custom tranches -->
              <div v-if="svc.collection_terms.preset === 'custom'" class="space-y-3">
                <p class="text-xs fv-text-muted">Define up to 5 tranches. Must sum to 100%.</p>
                <div v-for="(tranche, ti) in svc.collection_terms.tranches" :key="ti"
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
                    <button v-if="svc.collection_terms.tranches.length > 1"
                      @click="svc.collection_terms.tranches.splice(ti,1)"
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
                    :style="trancheSumValid(svc) ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-orange, #f97316);'">
                    Sum: {{ trancheSum(svc) }}%
                    <template v-if="trancheSumValid(svc)">✓</template>
                    <template v-else>
                      — must equal {{ trancheTargetSum(svc) }}%
                      <span v-if="svc.contract_type === 'upon_completion' && svc.collection_terms.advance_pct > 0"
                        class="opacity-70">(100% − {{ svc.collection_terms.advance_pct }}% advance)</span>
                    </template>
                  </span>
                  <button v-if="svc.collection_terms.tranches.length < 5"
                    @click="svc.collection_terms.tranches.push({ pct: 0, days: 30 })"
                    class="text-xs px-3 py-1 rounded-lg transition-colors"
                    style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                    + Add Tranche
                  </button>
                </div>
              </div>
            </div>

          </div><!-- /service card body -->
        </div><!-- /v-for serviceItems -->


        <!-- ══════════════════════════════════════════════════════════
             SECTION 2 — DIRECT EXPENSES
        ═══════════════════════════════════════════════════════════ -->
        <div class="fv-card-bg border fv-border rounded-xl overflow-visible">

          <div class="px-6 py-4 border-b fv-border flex items-center justify-between gap-4 flex-wrap"
            style="background:rgba(186,117,23,0.05);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                Direct Expenses
              </p>
              <h2 class="text-base font-bold fv-text-primary mt-0.5">Customer-Specific Direct Costs</h2>
              <p class="text-xs fv-text-muted mt-0.5">
                Costs directly attributable to serving {{ customer.customer_name }}
              </p>
            </div>
            <div class="flex items-center gap-2">
              <button @click="addDirectExpense('percentage')"
                class="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-2 rounded-xl transition-all"
                style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                % of Revenue
              </button>
              <button @click="addDirectExpense('fixed')"
                class="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-2 rounded-xl transition-all"
                style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Fixed Repeating
              </button>
            </div>
          </div>

          <!-- Empty state -->
          <div v-if="directExpenses.length === 0"
            class="px-6 py-12 text-center text-sm fv-text-muted">
            No direct expenses yet. Add a percentage-based or fixed repeating expense above.
          </div>

          <!-- Expense rows -->
          <div v-for="(exp, ei) in directExpenses" :key="exp._id"
            class="p-5 border-b fv-border"
            :style="ei % 2 === 0 ? 'background:rgba(12,24,41,0.5);' : 'background:rgba(17,34,64,0.3);'">

            <!-- Row header -->
            <div class="flex items-start justify-between gap-3 mb-4">
              <div class="flex items-center gap-3 flex-wrap">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full flex-shrink-0"
                  :style="exp.expense_type === 'percentage'
                    ? 'background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);'
                    : 'background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);'">
                  {{ exp.expense_type === 'percentage' ? '% of Revenue' : 'Fixed Repeating' }}
                </span>
                <!-- Expense item dropdown from Company Settings -->
                <div class="relative expense-name-wrap" style="width:260px;">
                  <button @click.stop="toggleExpNameDropdown(exp._id)"
                    class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm transition-colors text-left"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"
                    @mouseenter="e=>e.currentTarget.style.borderColor='var(--fv-blue-border)'"
                    @mouseleave="e=>e.currentTarget.style.borderColor='var(--fv-border)'">
                    <span :class="exp.expense_name ? 'fv-text-primary font-semibold' : ''
                      " style="font-size:0.875rem;">
                      {{ exp.expense_name || 'Select expense item…' }}
                    </span>
                    <svg class="w-3.5 h-3.5 flex-shrink-0 fv-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                  </button>
                  <!-- Dropdown -->
                  <div v-if="openExpNameDropdown === exp._id"
                    class="absolute left-0 right-0 mt-1 rounded-xl shadow-2xl z-50 overflow-y-auto"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border); top:100%; max-height:240px;"
                    @click.stop>
                    <div v-for="cat in expenseItems" :key="cat.category_id">
                      <div class="px-4 py-2 text-xs font-bold uppercase tracking-widest"
                        style="color:var(--fv-gold); background:rgba(186,117,23,0.06); border-bottom:1px solid var(--fv-border);">
                        {{ cat.category_name }}
                      </div>
                      <button v-for="item in cat.items" :key="item.id"
                        @click="selectExpenseName(exp, item)"
                        class="w-full text-left px-5 py-2.5 text-sm transition-colors"
                        style="color:var(--fv-text-primary);"
                        @mouseenter="e=>e.currentTarget.style.background='var(--fv-bg-hover)'"
                        @mouseleave="e=>e.currentTarget.style.background='transparent'">
                        {{ item.item_name }}
                      </button>
                    </div>
                    <div v-if="expenseItems.length === 0"
                      class="px-4 py-3 text-xs fv-text-muted text-center">
                      No expense items configured in Company Settings.
                    </div>
                  </div>
                </div>
              </div>
              <button @click="directExpenses.splice(ei,1)"
                class="p-1.5 fv-text-muted transition-colors flex-shrink-0"
                @mouseenter="e=>e.currentTarget.style.color='var(--zv-red, #f87171)'"
                @mouseleave="e=>e.currentTarget.style.color='var(--fv-text-muted)'">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
              </button>
            </div>

            <!-- ── AS PERCENTAGE OF REVENUE ── -->
            <div v-if="exp.expense_type === 'percentage'" class="space-y-4">
              <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">

                <!-- Service multi-select -->
                <div class="col-span-2 lg:col-span-2">
                  <label class="fv-label">Applied to Services</label>
                  <div class="relative">
                    <div class="min-h-[38px] rounded-xl px-3 py-1.5 flex flex-wrap gap-1.5 cursor-pointer"
                      style="background:var(--fv-bg-input); border:1px solid var(--fv-border);"
                      @click.stop="toggleExpDropdown(exp._id)">
                      <span v-if="exp.applied_service_ids.length === 0"
                        class="text-sm leading-6" style="color:#475569;">All services</span>
                      <span v-for="sid in exp.applied_service_ids" :key="sid"
                        class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full"
                        style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                        {{ serviceItems.find(s=>s.service_item_id===sid)?.service_item_name ?? sid }}
                        <button type="button"
                          @click.stop="exp.applied_service_ids = exp.applied_service_ids.filter(x=>x!==sid)"
                          style="color:var(--zv-cyan, #48C4D8); line-height:1;">×</button>
                      </span>
                      <svg class="w-4 h-4 ml-auto self-center flex-shrink-0 fv-text-muted"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                      </svg>
                    </div>
                    <div v-if="openExpDropdown === exp._id"
                      class="absolute left-0 right-0 mt-1 rounded-xl shadow-2xl z-50"
                      style="background:var(--fv-bg-card); border:1px solid var(--fv-border); top:100%;"
                      @click.stop>
                      <label v-for="svc in serviceItems" :key="svc.service_item_id"
                        class="flex items-center gap-3 px-4 py-2.5 cursor-pointer rounded-lg transition-colors"
                        style="color:var(--fv-text-primary);"
                        @mouseenter="e=>e.currentTarget.style.background='var(--fv-bg-hover)'"
                        @mouseleave="e=>e.currentTarget.style.background='transparent'">
                        <input type="checkbox" :value="svc.service_item_id"
                          v-model="exp.applied_service_ids"
                          style="accent-color:var(--fv-blue);"/>
                        <span class="text-sm">{{ svc.service_item_name }}</span>
                      </label>
                    </div>
                  </div>
                </div>

                <div>
                  <label class="fv-label">Rate %</label>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="0.01"
                      v-model.number="exp.rate_pct" class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>

                <div>
                  <label class="fv-label">Payment Terms</label>
                  <button @click="openTermsModal(exp)"
                    class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm transition-colors"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"
                    @mouseenter="e=>e.currentTarget.style.borderColor='var(--fv-blue-border)'"
                    @mouseleave="e=>e.currentTarget.style.borderColor='var(--fv-border)'">
                    <span class="flex items-center gap-2">
                      <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--zv-cyan, #48C4D8);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                      </svg>
                      <span class="text-xs font-medium">{{ paymentTermLabel(exp.payment_terms) }}</span>
                    </span>
                    <svg class="w-3.5 h-3.5 flex-shrink-0 fv-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                  </button>
                </div>
              </div>

              <!-- Computed monthly preview -->
              <div class="overflow-x-auto">
                <table class="w-full text-xs grid-table">
                  <thead>
                    <tr style="background:var(--fv-bg);">
                      <th class="grid-th text-left w-24">Est. Cost</th>
                      <th v-for="(lbl, mi) in monthLabels" :key="mi" class="grid-th text-center" style="min-width:60px;">{{ lbl }}</th>
                      <th class="grid-th text-right">Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr style="background:rgba(12,24,41,0.5);">
                      <td class="grid-td fv-text-muted">{{ exp.rate_pct }}% rev</td>
                      <td v-for="(lbl, mi) in monthLabels" :key="mi"
                        class="grid-td text-center font-semibold" style="color:var(--fv-gold);">
                        {{ fmt(pctExpenseForMonth(exp, mi)) }}
                      </td>
                      <td class="grid-td text-right font-bold" style="color:var(--fv-gold);">
                        {{ fmt(monthLabels.reduce((_,__,mi)=>_ + pctExpenseForMonth(exp, mi), 0)) }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- ── FIXED REPEATING ── -->
            <div v-else class="space-y-4">
              <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                <div>
                  <label class="fv-label">Monthly Amount</label>
                  <input type="number" min="0" step="0.01"
                    v-model.number="exp.monthly_amount"
                    @input="autoFillFixed(exp)"
                    class="fv-input-num w-full" placeholder="0"/>
                </div>
                <div>
                  <label class="fv-label">Start Month</label>
                  <input type="month" v-model="exp.start_month"
                    @change="autoFillFixed(exp)" class="fv-input-text w-full"/>
                </div>
                <div>
                  <label class="fv-label">End Month</label>
                  <input type="month" v-model="exp.end_month"
                    @change="autoFillFixed(exp)" class="fv-input-text w-full"/>
                </div>
                <div class="lg:col-span-2">
                  <label class="fv-label">Payment Terms</label>
                  <button @click="openTermsModal(exp)"
                    class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm transition-colors"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"
                    @mouseenter="e=>e.currentTarget.style.borderColor='var(--fv-blue-border)'"
                    @mouseleave="e=>e.currentTarget.style.borderColor='var(--fv-border)'">
                    <span class="flex items-center gap-2">
                      <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--zv-cyan, #48C4D8);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                      </svg>
                      <span class="text-xs font-medium">{{ paymentTermLabel(exp.payment_terms) }}</span>
                    </span>
                    <svg class="w-3.5 h-3.5 flex-shrink-0 fv-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                  </button>
                </div>
              </div>

              <!-- 12-month override grid -->
              <div class="overflow-x-auto">
                <table class="w-full text-xs grid-table">
                  <thead>
                    <tr style="background:var(--fv-bg);">
                      <th class="grid-th text-left w-24">Amount</th>
                      <th v-for="(lbl, mi) in monthLabels" :key="mi" class="grid-th text-center" style="min-width:60px;">{{ lbl }}</th>
                      <th class="grid-th text-right">Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr style="background:rgba(12,24,41,0.5);">
                      <td class="grid-td fv-text-muted">Monthly</td>
                      <td v-for="(lbl, mi) in monthLabels" :key="mi" class="px-1 py-1 relative group">
                        <input type="number" min="0" step="0.01"
                          v-model.number="exp.monthly_values[mi]"
                          :disabled="isMonthLocked(mi)"
                          class="grid-cell-input"
                          :style="isMonthLocked(mi) ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;' : ''"/>
                        <button v-if="!isMonthLocked(mi) && mi < 11"
                          @click="copyToRight(exp.monthly_values, mi)"
                          class="copy-right-btn"
                          title="Copy to all months to the right">
                          ···
                        </button>
                      </td>
                      <td class="grid-td text-right font-bold" style="color:var(--fv-gold);">
                        {{ fmt(exp.monthly_values.reduce((s,v)=>s+(v||0),0)) }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

          </div><!-- /expense row -->

          <!-- Direct expenses total -->
          <div v-if="directExpenses.length > 0"
            class="px-6 py-3 flex items-center justify-between"
            style="background:rgba(186,117,23,0.05); border-top:1px solid rgba(186,117,23,0.15);">
            <span class="text-xs font-semibold uppercase tracking-widest fv-text-muted">
              Total Direct Expenses (Annual)
            </span>
            <span class="font-bold text-sm" style="color:var(--fv-gold);">
              {{ fmt(totalDirectExpenses) }}
            </span>
          </div>

        </div><!-- /direct expenses card -->

        <!-- Bottom action buttons -->
        <div class="flex justify-end gap-3 pb-6">
          <button @click="saveDraft" :disabled="saving"
            class="inline-flex items-center gap-2 text-sm font-semibold px-6 py-3 rounded-xl transition-all disabled:opacity-50"
            style="background:transparent; color:var(--fv-text-muted); border:1px solid var(--fv-border);">
            {{ saving === 'draft' ? 'Saving…' : 'Save Draft' }}
          </button>
          <button @click="saveAndCalculate" :disabled="saving"
            class="inline-flex items-center gap-2 text-sm font-semibold px-6 py-3 rounded-xl transition-all disabled:opacity-50"
            style="background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);">
            <svg v-if="saving === 'calc'" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            {{ saving === 'calc' ? 'Calculating…' : 'Save & Calculate' }}
          </button>
        </div>

        <!-- ══════════════════════════════════════════════════════════
             SECTION 3 — RESULTS TABLE
             Shown when calculationResult is available (on load if
             data exists, or after Save & Calculate)
        ═══════════════════════════════════════════════════════════ -->
        <div v-if="calculationResult" class="fv-card-bg border fv-border rounded-xl overflow-hidden">

          <div class="px-6 py-4 border-b fv-border flex items-center justify-between gap-4 flex-wrap"
            style="background:rgba(20,144,168,0.05);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
                Projection Summary
              </p>
              <h2 class="text-base font-bold fv-text-primary mt-0.5">
                {{ customer.customer_name }} — Monthly P&L
              </h2>
            </div>
            <span class="text-xs fv-text-muted">
              Plan stage: <strong class="fv-text-primary uppercase">{{ plan.stage }}</strong>
            </span>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-sm results-table">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th class="res-th text-left" style="min-width:200px;">Item</th>
                  <th v-for="(lbl, mi) in monthLabels" :key="mi" class="res-th text-right" style="min-width:76px;">{{ lbl }}</th>
                  <th class="res-th text-right" style="min-width:90px; color:var(--fv-gold);">Annual</th>
                </tr>
              </thead>
              <tbody>

                <!-- ── Revenue by service item ── -->
                <tr v-for="row in calculationResult.revenue_by_service" :key="row.service_item_id"
                  style="background:rgba(12,24,41,0.5);">
                  <td class="res-td font-medium fv-text-muted text-xs">
                    ↳ {{ row.service_item_name }}
                  </td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right text-xs" style="color:var(--zv-ink, #f1f5f9);">
                    {{ fmt(row.revenue[mi]) }}
                  </td>
                  <td class="res-td text-right text-xs font-bold" style="color:var(--zv-ink, #f1f5f9);">
                    {{ fmt(row.revenue.reduce((s,v)=>s+(v||0),0)) }}
                  </td>
                </tr>

                <!-- ── Total Revenue ── -->
                <tr style="background:rgba(20,144,168,0.08); border-top:1px solid rgba(20,144,168,0.2);">
                  <td class="res-td font-bold" style="color:var(--zv-cyan, #48C4D8);">Total Revenue</td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right font-bold" style="color:var(--zv-cyan, #48C4D8);">
                    {{ fmt(calculationResult.total_revenue[mi]) }}
                  </td>
                  <td class="res-td text-right font-bold" style="color:var(--zv-cyan, #48C4D8);">
                    {{ fmt(calculationResult.annual.revenue) }}
                  </td>
                </tr>

                <!-- ── VAT ── -->
                <tr style="background:rgba(12,24,41,0.3);">
                  <td class="res-td text-xs fv-text-muted">VAT</td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right text-xs" style="color:var(--zv-cyan, #48C4D8);">
                    {{ fmt(calculationResult.total_vat[mi]) }}
                  </td>
                  <td class="res-td text-right text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">
                    {{ fmt(calculationResult.annual.vat) }}
                  </td>
                </tr>

                <!-- ── Withholding ── -->
                <tr style="background:rgba(12,24,41,0.3);">
                  <td class="res-td text-xs fv-text-muted">Withholding Tax</td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right text-xs" style="color:var(--zv-pct, #86efac);">
                    ({{ fmt(calculationResult.total_wht[mi]) }})
                  </td>
                  <td class="res-td text-right text-xs font-semibold" style="color:var(--zv-pct, #86efac);">
                    ({{ fmt(calculationResult.annual.wht) }})
                  </td>
                </tr>

                <!-- ── Net Dues ── -->
                <tr style="background:rgba(186,117,23,0.08); border-top:1px solid rgba(186,117,23,0.2); border-bottom:2px solid rgba(186,117,23,0.2);">
                  <td class="res-td font-bold" style="color:var(--fv-gold);">
                    Net Dues
                    <span class="text-xs font-normal fv-text-muted ml-1">(Rev + VAT − WHT)</span>
                  </td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right font-bold" style="color:var(--fv-gold);">
                    {{ fmt(calculationResult.net_dues[mi]) }}
                  </td>
                  <td class="res-td text-right font-bold" style="color:var(--fv-gold);">
                    {{ fmt(calculationResult.annual.net_dues) }}
                  </td>
                </tr>

                <!-- ── Expenses by item ── -->
                <tr v-for="expRow in calculationResult.expense_rows" :key="expRow.expense_name"
                  style="background:rgba(17,34,64,0.4);">
                  <td class="res-td text-xs fv-text-muted">
                    ↳ {{ expRow.expense_name || '—' }}
                    <span class="ml-1 opacity-60">({{ expRow.expense_type === 'percentage' ? '%' : 'fixed' }})</span>
                  </td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right text-xs" style="color:var(--zv-red, #f87171);">
                    {{ fmt(expRow.monthly[mi]) }}
                  </td>
                  <td class="res-td text-right text-xs font-semibold" style="color:var(--zv-red, #f87171);">
                    {{ fmt(expRow.annual) }}
                  </td>
                </tr>

                <!-- ── Total Expenses ── -->
                <tr v-if="calculationResult.expense_rows.length > 0"
                  style="background:rgba(248,113,113,0.06); border-top:1px solid rgba(248,113,113,0.2);">
                  <td class="res-td font-bold" style="color:var(--zv-red, #f87171);">Total Direct Expenses</td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right font-bold" style="color:var(--zv-red, #f87171);">
                    ({{ fmt(calculationResult.total_expenses[mi]) }})
                  </td>
                  <td class="res-td text-right font-bold" style="color:var(--zv-red, #f87171);">
                    ({{ fmt(calculationResult.annual.expenses) }})
                  </td>
                </tr>

                <!-- ── Gross Profit ── -->
                <tr style="background:rgba(52,211,153,0.07); border-top:2px solid rgba(52,211,153,0.25);">
                  <td class="res-td font-bold text-base" style="color:var(--zv-green, #34d399);">
                    Gross Profit
                    <span class="text-xs font-normal fv-text-muted ml-1">(Revenue − Expenses)</span>
                  </td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right font-bold"
                    :style="calculationResult.gross_profit[mi] >= 0 ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-red, #f87171);'">
                    {{ fmt(calculationResult.gross_profit[mi]) }}
                  </td>
                  <td class="res-td text-right font-bold text-base"
                    :style="calculationResult.annual.gross_profit >= 0 ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-red, #f87171);'">
                    {{ fmt(calculationResult.annual.gross_profit) }}
                  </td>
                </tr>

                <!-- ── Customer Dues End Balance ── -->
                <tr style="background:rgba(186,117,23,0.05); border-top:1px solid var(--fv-border);">
                  <td class="res-td font-bold" style="color:var(--fv-gold);">
                    Customer Dues End Balance
                    <span class="text-xs font-normal fv-text-muted ml-1">(cumulative Net Dues)</span>
                  </td>
                  <td v-for="(lbl, mi) in monthLabels" :key="mi"
                    class="res-td text-right font-semibold" style="color:var(--fv-gold);">
                    {{ fmt(calculationResult.end_balance[mi]) }}
                  </td>
                  <td class="res-td text-right font-bold" style="color:var(--fv-gold);">
                    {{ fmt(calculationResult.end_balance[11]) }}
                  </td>
                </tr>

              </tbody>
            </table>
          </div>
        </div><!-- /results table -->

      </div><!-- /body -->
    </div>

    <!-- ══════════════════════════════════════════════════════════════════
         PAYMENT TERMS MODAL
    ════════════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="termsModalExp"
        class="fixed inset-0 z-[10000] flex items-center justify-center"
        style="background:rgba(0,0,0,0.75);"
        @click.self="termsModalExp = null">

        <div class="w-full max-w-md rounded-2xl shadow-2xl overflow-hidden"
          style="background:var(--fv-bg-modal); border:1px solid var(--fv-border); max-height:90vh; display:flex; flex-direction:column;">

          <div class="flex items-center justify-between px-6 py-4 border-b fv-border"
            style="background:var(--fv-bg-header);">
            <div>
              <p class="text-base font-bold fv-text-primary">Payment Terms</p>
              <p class="text-xs fv-text-muted mt-0.5">{{ termsModalExp?.expense_name || 'Direct Expense' }}</p>
            </div>
            <button @click="termsModalExp = null"
              class="p-1.5 rounded-lg fv-text-muted transition-colors"
              @mouseenter="e=>e.currentTarget.style.color='var(--fv-text-primary)'"
              @mouseleave="e=>e.currentTarget.style.color='var(--fv-text-muted)'">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="p-5 space-y-5 overflow-y-auto flex-1">
            <div>
              <p class="text-xs font-bold uppercase tracking-widest mb-3" style="color:var(--fv-gold);">
                Select Preset
              </p>
              <p class="text-xs fv-text-muted mb-3">
                Net 30 = 100% due 30 days after invoice date. Net 60 = 60 days, etc.
              </p>
              <div class="flex flex-wrap gap-2">
                <button v-for="p in paymentPresets" :key="p.key"
                  @click="termsDraft.preset = p.key"
                  class="px-3 py-1.5 rounded-lg text-sm font-semibold transition-all"
                  :style="termsDraft.preset === p.key
                    ? 'background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);'
                    : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
                  {{ p.label }}
                </button>
              </div>
            </div>

            <div v-if="termsDraft.preset === 'custom'" class="space-y-3">
              <p class="text-xs font-bold uppercase tracking-widest mb-1" style="color:var(--fv-gold);">
                Custom Tranches
              </p>
              <p class="text-xs fv-text-muted">Must sum to 100%. Days = days after invoice date.</p>
              <div v-for="(t, ti) in termsDraft.tranches" :key="ti"
                class="rounded-xl p-3" style="background:var(--fv-bg); border:1px solid var(--fv-border);">
                <p class="text-xs font-semibold fv-text-muted mb-2">Tranche {{ ti+1 }}</p>
                <div class="grid grid-cols-2 gap-3">
                  <div>
                    <label class="fv-label">Percentage %</label>
                    <div class="relative">
                      <input type="number" min="0" max="100" step="1"
                        v-model.number="t.pct" class="fv-input-pct w-full text-center"/>
                      <span class="pct-suffix">%</span>
                    </div>
                  </div>
                  <div>
                    <label class="fv-label">Due in (days)</label>
                    <input type="number" min="0" step="1"
                      v-model.number="t.days" class="fv-input-num w-full text-center"/>
                  </div>
                </div>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-xs font-medium"
                  :style="modalTrancheSum === 100 ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-orange, #f97316);'">
                  Sum: {{ modalTrancheSum }}%
                  {{ modalTrancheSum === 100 ? '✓' : '— must equal 100%' }}
                </span>
                <button v-if="termsDraft.tranches.length < 5"
                  @click="termsDraft.tranches.push({pct:0,days:30})"
                  class="text-xs px-3 py-1 rounded-lg"
                  style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                  + Add Tranche
                </button>
              </div>
            </div>
          </div>

          <div class="flex items-center justify-end gap-3 px-5 py-4 border-t fv-border">
            <button @click="termsModalExp = null"
              class="px-4 py-2 text-sm fv-text-muted transition-colors"
              @mouseenter="e=>e.currentTarget.style.color='var(--fv-text-primary)'"
              @mouseleave="e=>e.currentTarget.style.color='var(--fv-text-muted)'">
              Cancel
            </button>
            <button @click="applyTerms"
              :disabled="termsDraft.preset === 'custom' && modalTrancheSum !== 100"
              class="px-5 py-2 text-sm font-bold rounded-xl disabled:opacity-40 transition-colors"
              style="background:var(--fv-blue); color:#fff;"
              @mouseenter="e=>e.currentTarget.style.background='var(--fv-blue-hover)'"
              @mouseleave="e=>e.currentTarget.style.background='var(--fv-blue)'">
              Apply Terms
            </button>
          </div>
        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ── Props ──────────────────────────────────────────────────────────────
const props = defineProps({
  company:           { type: Object, required: true },
  plan:              { type: Object, required: true },
  customer:          { type: Object, required: true },
  savedData:         { type: Object,  default: () => ({}) },
  lockedMonths:      { type: Array,   default: () => [] },
  // expenseItems: [{ category_id, category_name, cost_center, items: [{ id, item_name }] }]
  expenseItems:      { type: Array,   default: () => [] },
  // calculationResult: pre-computed on load when saved data exists
  calculationResult: { type: Object,  default: null },
  // New customer slot navigation (only present when customer.is_new_customer = true)
  prevSlot:          { type: Number,  default: null },
  nextSlot:          { type: Number,  default: null },
  planNav:           { type: Object, default: () => ({}) },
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

// ── Service item state factories ───────────────────────────────────────
function blankRetainer() {
  return {
    start_date:               props.plan.start_date ?? '',
    end_date:                 props.plan.end_date   ?? '',
    monthly_amount:           0,
    vat_pct:                  0,
    withholding_pct:          0,
    to_be_renewed:            false,
    renewal_duration_months:  12,
    renewal_increase_pct:     0,
    monthly_values:           Array(12).fill(0),
  }
}

function blankUponCompletion() {
  return {
    start_date:      props.plan.start_date ?? '',
    contract_amount: 0,
    vat_pct:         0,
    withholding_pct: 0,
    monthly_values:  Array(12).fill(0),
  }
}

function blankCollectionTerms() {
  return { preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] }
}

const serviceItems = reactive(
  props.customer.service_items.map(svc => {
    const saved  = props.savedData?.services?.[svc.service_item_id] ?? {}
    const savedCt = saved.collection_terms ?? {}

    // Normalize old preset keys that may exist in DB before this fix
    const rawPreset = savedCt.preset ?? 'cash'
    const preset = rawPreset === 'semi_annual' ? 'semi_annually'
                 : rawPreset === 'annual'       ? 'annually'
                 : rawPreset

    // Load tranches: prefer 'days' key; if only 'month_offset' exists (old records),
    // convert back to days so the input always shows the correct number (e.g. 30, not 1)
    const rawTranches = Array.isArray(savedCt.tranches) && savedCt.tranches.length
      ? savedCt.tranches.map(t => ({
          pct:  Number(t.pct  ?? 0),
          days: t.days !== undefined
                  ? Number(t.days)
                  : Number(t.month_offset ?? 0) * 30,
        }))
      : [{ pct: 100, days: 0 }]

    return {
      service_item_id:   svc.service_item_id,
      service_item_name: svc.service_item_name,
      category_name:     svc.category_name ?? null,
      contract_type:     saved.contract_type ?? 'retainer',
      retainer:          Object.assign(blankRetainer(),        saved.retainer        ?? {}),
      upon_completion:   Object.assign(blankUponCompletion(),  saved.upon_completion ?? {}),
      collection_terms: {
        preset,
        advance_pct: Number(savedCt.advance_pct ?? 0),
        tranches:    rawTranches,
      },
    }
  })
)

// ── Direct expenses ────────────────────────────────────────────────────
let _eid = 1
const blankExpense = (type) => ({
  _id:                 'e' + (_eid++),
  expense_type:        type,
  expense_name:        '',
  expense_item_id:     null,
  applied_service_ids: [],
  rate_pct:            0,
  monthly_amount:      0,
  start_month:         '',
  end_month:           '',
  monthly_values:      Array(12).fill(0),
  payment_terms:       { preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] },
})

const directExpenses = reactive(
  (props.savedData?.direct_expenses ?? []).map(e => ({ _id: 'e' + (_eid++), ...e }))
)

function addDirectExpense(type) { directExpenses.push(blankExpense(type)) }

// ── Calculation result (reactive — updated on Save & Calculate) ────────
const calculationResult = ref(props.calculationResult ?? null)

// ── Copy to right ──────────────────────────────────────────────────────
function copyToRight(arr, fromIndex) {
  const val = arr[fromIndex] || 0
  for (let i = fromIndex + 1; i < 12; i++) {
    if (!isMonthLocked(i)) {
      arr[i] = val
    }
  }
}

// ── Retainer auto-fill — includes renewal phase ────────────────────────
function autoFillRetainer(svc) {
  const r = svc.retainer
  if (!r.start_date || !r.end_date || !r.monthly_amount) return

  const planStartDate = new Date(planStart.getFullYear(), planStart.getMonth(), 1)
  const contractEnd   = new Date(r.end_date)

  // Renewal phase end date
  let renewalEnd = null
  if (r.to_be_renewed && r.renewal_duration_months > 0) {
    renewalEnd = new Date(contractEnd.getFullYear(), contractEnd.getMonth() + 1 + r.renewal_duration_months, 1)
  }

  const renewedAmount = r.monthly_amount * (1 + (r.renewal_increase_pct || 0) / 100)

  for (let mi = 0; mi < 12; mi++) {
    if (isMonthLocked(mi)) continue
    const mDate = new Date(planStart.getFullYear(), planStart.getMonth() + mi, 1)

    const contractStart = new Date(r.start_date)
    const inOriginal = mDate >= new Date(contractStart.getFullYear(), contractStart.getMonth(), 1) &&
                       mDate <= new Date(contractEnd.getFullYear(), contractEnd.getMonth(), 1)

    const firstRenewalMonth = new Date(contractEnd.getFullYear(), contractEnd.getMonth() + 1, 1)
    const inRenewal = renewalEnd !== null &&
                      mDate >= firstRenewalMonth &&
                      mDate < renewalEnd

    if (inOriginal) {
      r.monthly_values[mi] = r.monthly_amount
    } else if (inRenewal) {
      r.monthly_values[mi] = renewedAmount
    } else {
      r.monthly_values[mi] = 0
    }
  }
}

// ── Fixed expense auto-fill ────────────────────────────────────────────
function autoFillFixed(exp) {
  if (!exp.start_month || !exp.end_month || !exp.monthly_amount) return
  const [sy, sm] = exp.start_month.split('-').map(Number)
  const [ey, em] = exp.end_month.split('-').map(Number)
  for (let mi = 0; mi < 12; mi++) {
    if (isMonthLocked(mi)) continue
    const mDate = new Date(planStart.getFullYear(), planStart.getMonth() + mi, 1)
    exp.monthly_values[mi] =
      (mDate >= new Date(sy, sm - 1, 1) && mDate <= new Date(ey, em - 1, 1))
        ? exp.monthly_amount : 0
  }
}

// ── Upon Completion helpers ────────────────────────────────────────────
function ucAllocated(svc) {
  return svc.upon_completion.monthly_values.reduce((s, v) => s + (v || 0), 0)
}

// ── % expense monthly calc ─────────────────────────────────────────────
function pctExpenseForMonth(exp, mi) {
  const applicable = exp.applied_service_ids.length > 0
    ? serviceItems.filter(s => exp.applied_service_ids.includes(s.service_item_id))
    : serviceItems
  const rev = applicable.reduce((sum, svc) => {
    const vals = svc.contract_type === 'retainer'
      ? svc.retainer.monthly_values
      : svc.upon_completion.monthly_values
    return sum + (vals[mi] || 0)
  }, 0)
  return rev * (exp.rate_pct || 0) / 100
}

const totalDirectExpenses = computed(() =>
  directExpenses.reduce((sum, exp) => {
    if (exp.expense_type === 'fixed') {
      return sum + exp.monthly_values.reduce((s, v) => s + (v || 0), 0)
    }
    return sum + monthLabels.reduce((s, _, mi) => s + pctExpenseForMonth(exp, mi), 0)
  }, 0)
)

// ── Collection terms ───────────────────────────────────────────────────
// Preset keys match the DB enum exactly: cash, monthly, quarterly, semi_annually, annually, custom
const collectionPresets = [
  { key: 'cash',          label: 'Cash' },
  // { key: 'monthly',       label: 'Monthly' },
  { key: 'quarterly',     label: 'Quarterly' },
  { key: 'semi_annually', label: 'Semi-Annual' },
  { key: 'annually',      label: 'Annual' },
  { key: 'custom',        label: 'Custom' },
]

function applyCollectionPreset(svc, preset) {
  svc.collection_terms.preset = preset
  if (preset !== 'custom') svc.collection_terms.tranches = [{ pct: 100, days: 0 }]
  else if (!svc.collection_terms.tranches.length) svc.collection_terms.tranches = [{ pct: 100, days: 0 }]
}

function collectionTermLabel(terms) {
  const map = { cash: 'Cash', monthly: 'Monthly', quarterly: 'Quarterly', semi_annually: 'Semi-Annual', annually: 'Annual', custom: 'Custom' }
  const adv = terms.advance_pct > 0 ? ` · ${terms.advance_pct}% advance` : ''
  return (map[terms.preset] ?? terms.preset) + adv
}

// Tranches must sum to (100 − advance_pct) — advance is collected separately upfront
function trancheTargetSum(svc) {
  return 100 - (Number(svc.collection_terms.advance_pct) || 0)
}
function trancheSum(svc) {
  return (Array.isArray(svc.collection_terms.tranches) ? svc.collection_terms.tranches : []).reduce((s, t) => s + (Number(t.pct) || 0), 0)
}
function trancheSumValid(svc) { return trancheSum(svc) === trancheTargetSum(svc) }

// ── Payment terms modal ────────────────────────────────────────────────
const paymentPresets = [
  { key: 'cash',      label: 'Cash' },
  { key: 'net_30',    label: 'Net 30' },
  { key: 'net_60',    label: 'Net 60' },
  { key: 'net_90',    label: 'Net 90' },
  { key: 'quarterly', label: 'Quarterly' },
  { key: 'custom',    label: 'Custom' },
]

const termsModalExp   = ref(null)
const termsDraft      = ref({ preset: 'cash', advance_pct: 0, tranches: [{ pct: 100, days: 0 }] })
const modalTrancheSum = computed(() =>
  (Array.isArray(termsDraft.value.tranches) ? termsDraft.value.tranches : []).reduce((s, t) => s + (t.pct || 0), 0)
)

function openTermsModal(exp) {
  termsModalExp.value = exp
  termsDraft.value    = JSON.parse(JSON.stringify(exp.payment_terms))
}

function applyTerms() {
  if (!termsModalExp.value) return
  termsModalExp.value.payment_terms = JSON.parse(JSON.stringify(termsDraft.value))
  termsModalExp.value = null
}

function paymentTermLabel(terms) {
  const map = { cash: 'Cash', net_30: 'Net 30', net_60: 'Net 60', net_90: 'Net 90', quarterly: 'Quarterly', custom: 'Custom' }
  return map[terms?.preset] ?? 'Cash'
}

// ── Expense name dropdown ──────────────────────────────────────────────
const openExpNameDropdown = ref(null)

function toggleExpNameDropdown(id) {
  openExpNameDropdown.value = openExpNameDropdown.value === id ? null : id
}

function selectExpenseName(exp, item) {
  exp.expense_name    = item.item_name
  exp.expense_item_id = item.id
  openExpNameDropdown.value = null
}

// ── Service dropdown for % expenses ───────────────────────────────────
const openExpDropdown = ref(null)

function toggleExpDropdown(id) {
  openExpDropdown.value = openExpDropdown.value === id ? null : id
}

function handleOutsideClick() {
  openExpDropdown.value     = null
  openExpNameDropdown.value = null
}
onMounted(()   => document.addEventListener('click', handleOutsideClick))
onUnmounted(() => document.removeEventListener('click', handleOutsideClick))

// ── Save / Calculate ───────────────────────────────────────────────────
// saving: null | 'draft' | 'calc'
const saving   = ref(null)
const flashMsg = ref(null)
let   flashTimer = null

function showFlash(type, text) {
  flashMsg.value = { type, text }
  clearTimeout(flashTimer)
  flashTimer = setTimeout(() => { flashMsg.value = null }, 3500)
}

function buildPayload() {
  const services = {}
  serviceItems.forEach(svc => {
    // Save tranches with 'days' key — never convert to month_offset.
    // Backend applyTerm() reads: days ?? month_offset, so 'days' is canonical.
    const tranches = (Array.isArray(svc.collection_terms.tranches) ? svc.collection_terms.tranches : [])
      .map(t => ({ pct: Number(t.pct || 0), days: Number(t.days || 0) }))

    // advance_pct only applies to Upon Completion contracts
    const advancePct = svc.contract_type === 'upon_completion'
      ? (Number(svc.collection_terms.advance_pct) || 0)
      : 0

    services[svc.service_item_id] = {
      contract_type:   svc.contract_type,
      retainer:        svc.retainer,
      upon_completion: svc.upon_completion,
      collection_terms: {
        preset:      svc.collection_terms.preset,
        advance_pct: advancePct,
        tranches,
      },
    }
  })
  return {
    services,
    direct_expenses: directExpenses.map(({ _id, ...rest }) => rest),
  }
}

function getCsrf() {
  const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return c ? decodeURIComponent(c) : ''
}

async function doSave(mode) {
  saving.value = mode
  try {
    // Route to the correct endpoint depending on whether this is a new customer slot
    const saveUrl = props.customer.is_new_customer
      ? `/companies/${props.company.id}/plans/${props.plan.id}/projection/new-customer/${props.customer.slot}`
      : `/companies/${props.company.id}/plans/${props.plan.id}/projection/customer/${props.customer.customer_id}`

    const res = await fetch(saveUrl, {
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
      if (mode === 'calc' && json.calculationResult) {
        calculationResult.value = json.calculationResult
        showFlash('success', 'Saved and calculated successfully.')
        // Scroll to results
        setTimeout(() => {
          document.querySelector('.results-table')?.closest('.fv-card-bg')
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' })
        }, 150)
      } else {
        showFlash('success', 'Draft saved successfully.')
      }
    } else {
      showFlash('error', json.message ?? 'Save failed. Please try again.')
    }
  } catch {
    showFlash('error', 'Network error. Please try again.')
  } finally {
    saving.value = null
  }
}

function saveDraft()        { doSave('draft') }
function saveAndCalculate() { doSave('calc')  }

// ── Formatter ──────────────────────────────────────────────────────────
function fmt(n) {
  if (n == null || isNaN(n) || n === 0) return n === 0 ? '0' : '—'
  return Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
/* ── Labels ──────────────────────────────────────────────────────── */
.fv-label {
  display: block;
  font-size: 0.7rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.07em;
  margin-bottom: 0.375rem;
  color: var(--fv-text-muted);
}

/* ── Number inputs — cyan ────────────────────────────────────────── */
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

/* ── Percentage inputs — green-300 ───────────────────────────────── */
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

/* ── Text / date inputs — near white ─────────────────────────────── */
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

/* ── % suffix icon ────────────────────────────────────────────────── */
.pct-suffix {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.75rem;
  color: var(--zv-pct, #86efac);
  pointer-events: none;
}

/* ── Grid table (12-month input grids) ───────────────────────────── */
.grid-table {
  border-collapse: collapse;
  min-width: 700px;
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

/* ── Grid cell inputs (inside month columns) ─────────────────────── */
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

/* ── Copy-to-right dots button ───────────────────────────────────── */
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

/* ── Results table ───────────────────────────────────────────────── */
.results-table {
  border-collapse: collapse;
  min-width: 900px;
}

.res-th {
  padding: 10px 12px;
  font-size: 0.68rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--fv-text-muted);
  border-bottom: 1px solid var(--fv-border);
}

.res-td {
  padding: 9px 12px;
  font-size: 0.8rem;
  border-bottom: 1px solid rgba(33,81,139,0.15);
}

/* Remove number spinners */
input[type=number]::-webkit-inner-spin-button,
input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
input[type=number] { -moz-appearance: textfield; }
</style>