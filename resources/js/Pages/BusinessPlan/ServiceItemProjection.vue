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
            ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:#34d399;'
            : 'background:rgba(248,113,113,0.08); border:1px solid rgba(248,113,113,0.25); color:#f87171;'">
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

          <div class="px-6 py-4 border-b fv-border"
            style="background:rgba(20,144,168,0.05);">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
              Revenue Projection
            </p>
            <h2 class="text-base font-bold fv-text-primary mt-0.5">{{ serviceItem.service_item_name }}</h2>
            <p class="text-xs fv-text-muted mt-0.5">Enter quantity per month and unit price. Revenue = Qty × Unit Price.</p>
          </div>

          <div class="p-6 space-y-6">

            <!-- ── Top fields row ─────────────────────────────────── -->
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
              <!-- Annual totals summary pill -->
              <div>
                <label class="fv-label">Total Annual Revenue</label>
                <div class="rounded-xl px-3 py-2 text-sm font-bold text-center"
                  style="background:rgba(20,144,168,0.08); border:1px solid rgba(20,144,168,0.2); color:#48C4D8;">
                  {{ fmt(annualRevenue) }}
                </div>
              </div>
            </div>

            <!-- ── 12-month grid ───────────────────────────────────── -->
            <div>
              <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                <p class="text-xs font-semibold uppercase tracking-widest fv-text-muted">
                  Monthly Quantity & Revenue Grid
                </p>
                <button @click="resetGrid"
                  class="text-xs px-3 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:#48C4D8;">
                  ↺ Reset Grid
                </button>
              </div>

              <div class="overflow-x-auto">
                <table class="w-full text-sm grid-table">
                  <thead>
                    <tr style="background:var(--fv-bg);">
                      <th class="grid-th text-left" style="min-width:100px;">Row</th>
                      <th v-for="(lbl, mi) in monthLabels" :key="mi"
                        class="grid-th text-center" style="min-width:72px;">{{ lbl }}</th>
                      <th class="grid-th text-right" style="min-width:90px;">Total</th>
                    </tr>
                  </thead>
                  <tbody>

                    <!-- Quantity row — editable -->
                    <tr style="background:rgba(12,24,41,0.6);">
                      <td class="grid-td text-xs font-semibold fv-text-muted">Quantity</td>
                      <td v-for="(lbl, mi) in monthLabels" :key="mi"
                        class="px-1 py-1.5 text-center relative group">
                        <input type="number" min="0" step="0.01"
                          v-model.number="form.quantity_values[mi]"
                          :disabled="isMonthLocked(mi)"
                          @input="recomputeRevenue"
                          class="grid-cell-input"
                          :style="isMonthLocked(mi)
                            ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;'
                            : ''"/>
                        <!-- Copy-to-right dots -->
                        <button v-if="!isMonthLocked(mi) && mi < 11"
                          @click="copyToRight(form.quantity_values, mi)"
                          class="copy-right-btn"
                          title="Copy quantity to all months to the right">
                          ···
                        </button>
                      </td>
                      <td class="grid-td text-right font-bold" style="color:var(--fv-gold);">
                        {{ fmt(annualQty) }}
                      </td>
                    </tr>

                    <!-- Unit Price row — editable per month -->
                    <tr style="background:rgba(186,117,23,0.04);">
                      <td class="grid-td text-xs font-semibold" style="color:var(--fv-gold);">Unit Price</td>
                      <td v-for="(lbl, mi) in monthLabels" :key="mi"
                        class="px-1 py-1.5 text-center relative group">
                        <input type="number" min="0" step="0.01"
                          v-model.number="form.unit_price_values[mi]"
                          :disabled="isMonthLocked(mi)"
                          @input="recomputeRevenue"
                          class="grid-cell-input-price"
                          :style="isMonthLocked(mi)
                            ? 'opacity:0.4; border-color:transparent; cursor:not-allowed;'
                            : ''"/>
                        <!-- Copy-to-right dots -->
                        <button v-if="!isMonthLocked(mi) && mi < 11"
                          @click="copyToRight(form.unit_price_values, mi)"
                          class="copy-right-btn"
                          title="Copy unit price to all months to the right">
                          ···
                        </button>
                      </td>
                      <td class="grid-td text-right text-xs fv-text-muted">—</td>
                    </tr>

                    <!-- Revenue row — computed, read-only -->
                    <tr style="background:rgba(20,144,168,0.08); border-top:1px solid rgba(20,144,168,0.2);">
                      <td class="grid-td text-xs font-bold" style="color:#48C4D8;">
                        Revenue
                        <span class="text-xs font-normal fv-text-muted ml-1">(Qty × Price)</span>
                      </td>
                      <td v-for="(lbl, mi) in monthLabels" :key="mi"
                        class="grid-td text-center font-bold" style="color:#48C4D8;">
                        {{ fmt(form.monthly_revenue[mi]) }}
                      </td>
                      <td class="grid-td text-right font-bold" style="color:#48C4D8;">
                        {{ fmt(annualRevenue) }}
                      </td>
                    </tr>

                    <!-- VAT row — shown when vat_pct > 0 -->
                    <tr v-if="form.vat_pct > 0" style="background:rgba(17,34,64,0.3);">
                      <td class="grid-td text-xs fv-text-muted">VAT {{ form.vat_pct }}%</td>
                      <td v-for="(lbl, mi) in monthLabels" :key="mi"
                        class="grid-td text-center text-xs font-semibold" style="color:#48C4D8;">
                        {{ fmt(form.monthly_revenue[mi] * form.vat_pct / 100) }}
                      </td>
                      <td class="grid-td text-right text-xs font-bold" style="color:#48C4D8;">
                        {{ fmt(annualRevenue * form.vat_pct / 100) }}
                      </td>
                    </tr>

                    <!-- WHT row — shown when withholding_pct > 0 -->
                    <tr v-if="form.withholding_pct > 0" style="background:rgba(17,34,64,0.3);">
                      <td class="grid-td text-xs fv-text-muted">WHT {{ form.withholding_pct }}%</td>
                      <td v-for="(lbl, mi) in monthLabels" :key="mi"
                        class="grid-td text-center text-xs font-semibold" style="color:#86efac;">
                        {{ fmt(form.monthly_revenue[mi] * form.withholding_pct / 100) }}
                      </td>
                      <td class="grid-td text-right text-xs font-bold" style="color:#86efac;">
                        {{ fmt(annualRevenue * form.withholding_pct / 100) }}
                      </td>
                    </tr>

                  </tbody>
                </table>
              </div>
            </div>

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
                  style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:#48C4D8;">
                  {{ collectionTermLabel(form.collection_terms) }}
                </span>
              </div>

              <!-- Preset pills -->
              <div class="flex flex-wrap gap-2 mb-4">
                <button v-for="preset in collectionPresets" :key="preset.key"
                  @click="applyCollectionPreset(preset.key)"
                  class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all"
                  :style="form.collection_terms.preset === preset.key
                    ? 'background:var(--fv-blue); color:#fff; border:1px solid var(--fv-blue);'
                    : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
                  {{ preset.label }}
                </button>
              </div>

              <!-- Advance % -->
              <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-4">
                <div>
                  <label class="fv-label">Advance Payment %</label>
                  <p class="text-xs fv-text-muted mb-1.5">Upfront % paid at contract signing</p>
                  <div class="relative">
                    <input type="number" min="0" max="100" step="1"
                      v-model.number="form.collection_terms.advance_pct"
                      class="fv-input-pct w-full" placeholder="0"/>
                    <span class="pct-suffix">%</span>
                  </div>
                </div>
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
                      @mouseenter="e=>e.currentTarget.style.color='#f87171'"
                      @mouseleave="e=>e.currentTarget.style.color='var(--fv-text-muted)'">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                      </svg>
                    </button>
                  </div>
                </div>
                <div class="flex items-center justify-between">
                  <span class="text-xs font-medium"
                    :style="trancheSumValid ? 'color:#34d399;' : 'color:#f97316;'">
                    Sum: {{ trancheSum }}%
                    {{ trancheSumValid ? '✓' : '— must equal 100%' }}
                  </span>
                  <button v-if="form.collection_terms.tranches.length < 5"
                    @click="form.collection_terms.tranches.push({ pct: 0, days: 30 })"
                    class="text-xs px-3 py-1 rounded-lg transition-colors"
                    style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:#48C4D8;">
                    + Add Tranche
                  </button>
                </div>
              </div>
            </div>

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

        <!-- ══════════════════════════════════════════════════════════
             (Results are visible live in the grid above)
        ═══════════════════════════════════════════════════════════ -->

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
  company:            { type: Object,  required: true },
  plan:               { type: Object,  required: true },
  // serviceItem: { service_item_id, service_item_name, category_name }
  serviceItem:        { type: Object,  required: true },
  savedData:          { type: Object,  default: () => ({}) },
  lockedMonths:       { type: Array,   default: () => [] },
  expenseItems:       { type: Array,   default: () => [] },
  nextServiceItemId:  { type: Number,  default: null },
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

// ── Form state ─────────────────────────────────────────────────────────
const form = reactive({
  unit_price_fill:  0,   // header field — fills all unlocked months on input
  unit_price_values: [...(props.savedData.unit_price_values ?? Array(12).fill(0))],
  vat_pct:          props.savedData.vat_pct         ?? 0,
  withholding_pct:  props.savedData.withholding_pct ?? 0,
  quantity_values:  [...(props.savedData.quantity_values  ?? Array(12).fill(0))],
  monthly_revenue:  [...(props.savedData.monthly_revenue  ?? Array(12).fill(0))],
  collection_terms: {
    preset:      props.savedData.collection_terms?.preset      ?? 'cash',
    advance_pct: props.savedData.collection_terms?.advance_pct ?? 0,
    tranches: (() => {
        const preset = props.savedData.collection_terms?.preset ?? 'cash'
        const raw    = props.savedData.collection_terms?.tranches
        // Only custom terms should restore saved tranches (capped at 5)
        // All other terms always start with a single clean tranche
        if (preset === 'custom' && Array.isArray(raw) && raw.length) {
          return raw.slice(0, 5).map(t => ({ pct: t.pct ?? 0, days: t.days ?? t.month_offset ?? 0 }))
        }
        return [{ pct: 100, days: 0 }]
      })(),
  },
})

// ── Revenue computation ─────────────────────────────────────────────────
function recomputeRevenue() {
  for (let mi = 0; mi < 12; mi++) {
    if (isMonthLocked(mi)) continue
    form.monthly_revenue[mi] = Math.round(
      (form.quantity_values[mi] || 0) * (form.unit_price_values[mi] || 0) * 10000
    ) / 10000
  }
}

// Fill all unlocked months with the header unit price value
function fillUnitPrice() {
  const val = form.unit_price_fill || 0
  for (let mi = 0; mi < 12; mi++) {
    if (!isMonthLocked(mi)) form.unit_price_values[mi] = val
  }
  recomputeRevenue()
}

function resetGrid() {
  for (let mi = 0; mi < 12; mi++) {
    if (!isMonthLocked(mi)) {
      form.quantity_values[mi]   = 0
      form.unit_price_values[mi] = 0
      form.monthly_revenue[mi]   = 0
    }
  }
  form.unit_price_fill = 0
}

// ── Copy-to-right ──────────────────────────────────────────────────────
function copyToRight(arr, fromIndex) {
  const val = arr[fromIndex] || 0
  for (let i = fromIndex + 1; i < 12; i++) {
    if (!isMonthLocked(i)) {
      arr[i] = val
    }
  }
  recomputeRevenue()
}

// ── Computed totals ────────────────────────────────────────────────────
const annualQty     = computed(() => form.quantity_values.reduce((s, v) => s + (v || 0), 0))
const annualRevenue = computed(() => form.monthly_revenue.reduce((s, v) => s + (v || 0), 0))

// ── Collection terms ───────────────────────────────────────────────────
const collectionPresets = [
  { key: 'cash',        label: 'Cash' },
  { key: 'monthly',     label: 'Monthly' },
  { key: 'quarterly',   label: 'Quarterly' },
  { key: 'semi_annually', label: 'Semi-Annual' },
  { key: 'annually',      label: 'Annual' },
  { key: 'custom',      label: 'Custom' },
]

function applyCollectionPreset(preset) {
  form.collection_terms.preset = preset
  if (preset !== 'custom') {
    form.collection_terms.tranches = [{ pct: 100, days: 0 }]
  } else if (!form.collection_terms.tranches.length) {
    form.collection_terms.tranches = [{ pct: 100, days: 0 }]
  }
}

function collectionTermLabel(terms) {
  const map = { cash: 'Cash', monthly: 'Monthly', quarterly: 'Quarterly', semi_annually: 'Semi-Annual', annually: 'Annual', custom: 'Custom' }
  const adv = terms.advance_pct > 0 ? ` · ${terms.advance_pct}% advance` : ''
  return (map[terms.preset] ?? terms.preset) + adv
}

const trancheSum   = computed(() => (Array.isArray(form.collection_terms.tranches) ? form.collection_terms.tranches : []).reduce((s, t) => s + (t.pct || 0), 0))
const trancheSumValid = computed(() => trancheSum.value === 100)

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
  return {
    unit_price_values: form.unit_price_values,
    vat_pct:           form.vat_pct,
    withholding_pct:   form.withholding_pct,
    quantity_values:   form.quantity_values,
    collection_terms:  form.collection_terms,
  }
}

function getCsrf() {
  const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return c ? decodeURIComponent(c) : ''
}

// mode = 'back'  → save then go to service item status page
// mode = 'next'  → save then go to next service item projection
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
  color: #48C4D8;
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
  color: #86efac;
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
  color: #f1f5f9;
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
  color: #86efac;
  pointer-events: none;
}

.grid-table {
  border-collapse: collapse;
  min-width: 800px;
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
  color: #48C4D8;
  outline: none;
  transition: border-color 0.15s;
}
.grid-cell-input:focus { border-color: var(--fv-border-focus); }
.grid-cell-input::placeholder { color: #475569; font-weight: 400; }

/* Unit Price row — gold inputs */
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

.copy-right-btn {
  display: none;
  position: absolute;
  bottom: -2px;
  left: 50%;
  transform: translateX(-50%);
  font-size: 0.6rem;
  font-weight: 900;
  letter-spacing: 1px;
  color: #48C4D8;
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