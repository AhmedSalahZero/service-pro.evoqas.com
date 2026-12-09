<template>
  <Head :title="`Customer Planning Status — ${plan.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen fv-bg">

     <!-- ── PLAN NAV ──────────────────────────────────────────────────── -->
    <PlanNav v-if="planNav" v-bind="planNav" />

      <!-- ══ HEADER ═══════════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="route('company.plans.index', company.id)"
            class="inline-flex items-center gap-2 text-sm fv-text-muted hover:fv-text-primary transition-colors mb-4">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Plans
          </Link>

          <!-- Gold breadcrumb -->
          <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--fv-gold);">
            {{ company.name }} · {{ plan.name }} · Customer Planning Status
          </p>

          <div class="flex items-center justify-between gap-4 flex-wrap">
            <div>
              <h1 class="text-2xl font-bold fv-text-primary">Customer Planning Status</h1>
              <p class="text-sm fv-text-muted mt-0.5">By Customer Mode · Click a customer row to expand their services.</p>
            </div>
            <!-- Stats + Other Revenues button -->
            <div class="flex items-center gap-4 flex-wrap">
              <!-- Other Revenues button -->
              <Link
                :href="`/companies/${company.id}/plans/${plan.id}/other-revenues`"
                class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-full transition-all hover:opacity-85"
                style="background:rgba(186,117,23,0.15); border:1px solid rgba(186,117,23,0.40); color:var(--fv-gold);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 4v16m8-8H4"/>
                </svg>
                Other Revenues
              </Link>

              <div class="text-right">
                <div class="text-xs fv-text-muted mb-0.5">Pairs Planned</div>
                <div class="text-xl font-bold" style="color:var(--zv-cyan, #48C4D8);">{{ plannedCount }} / {{ totalCount }}</div>
              </div>
              <div class="w-32">
                <div class="flex items-center justify-between mb-1">
                  <span class="text-xs fv-text-muted">Progress</span>
                  <span class="text-xs font-semibold" style="color:var(--zv-cyan, #48C4D8);">{{ progressPct }}%</span>
                </div>
                <div class="h-2 rounded-full overflow-hidden" style="background:var(--fv-bg);">
                  <div class="h-full rounded-full transition-all duration-500"
                    :style="`width:${progressPct}%; background:var(--fv-blue);`"></div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ BODY ═══════════════════════════════════════════════════ -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-7">

        <!-- Expand / Collapse all controls -->
        <div class="flex items-center justify-between mb-3">
          <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
            Customers Planning Status
          </p>
          <div class="flex items-center gap-3">
            <button @click="expandAll"
              class="text-xs text-white hover:fv-text-primary transition-colors underline underline-offset-2">
              Expand All
            </button>
            <span class="text-xs fv-text-muted">·</span>
            <button @click="collapseAll"
              class="text-xs text-white hover:fv-text-primary transition-colors underline underline-offset-2">
              Collapse All
            </button>
          </div>
        </div>

        <div class="fv-card-bg border fv-border rounded-xl overflow-hidden">

          <!-- ── Customer rows ──────────────────────────────────────── -->
          <div v-for="(customer, ci) in customers" :key="customer.customer_id">

            <!-- Customer header row — clickable toggle -->
            <div
              @click="toggleCustomer(customer.customer_id)"
              class="flex items-center justify-between px-5 py-4 cursor-pointer select-none transition-colors"
              :class="ci > 0 ? 'border-t fv-border' : ''"
              :style="expandedCustomers.has(customer.customer_id)
                ? 'background:rgba(20,144,168,0.06);'
                : 'background:transparent;'"
              style="transition: background 0.15s ease;"
              @mouseenter="e => e.currentTarget.style.background = expandedCustomers.has(customer.customer_id) ? 'rgba(20,144,168,0.10)' : 'rgba(255,255,255,0.03)'"
              @mouseleave="e => e.currentTarget.style.background = expandedCustomers.has(customer.customer_id) ? 'rgba(20,144,168,0.06)' : 'transparent'"
            >
              <!-- Left: customer info -->
              <div class="flex items-center gap-4 min-w-0">
                <!-- Expand arrow -->
                <div class="flex-shrink-0 w-5 h-5 flex items-center justify-center rounded transition-transform duration-200"
                  :style="expandedCustomers.has(customer.customer_id) ? 'color:var(--fv-blue); transform:rotate(90deg);' : 'color:var(--fv-text-muted);'">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/>
                  </svg>
                </div>

                <div class="min-w-0">
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-semibold fv-text-primary text-sm">{{ customer.customer_name }}</span>
                    <span v-if="customer.sector" class="text-xs fv-text-muted">· {{ customer.sector }}</span>
                  </div>
                  <div class="text-xs fv-text-muted mt-0.5">
                    {{ customer.service_items.length }} service {{ customer.service_items.length === 1 ? 'item' : 'items' }}
                  </div>
                </div>
              </div>

              <!-- Right: Start Planning button + status badge -->
              <div class="flex-shrink-0 flex items-center gap-3 ml-4" @click.stop>
                <!-- Mini progress pills -->
                <div class="hidden sm:flex items-center gap-1">
                  <span v-for="sItem in customer.service_items" :key="sItem.service_item_id"
                    class="w-2 h-2 rounded-full"
                    :style="sItem.has_projection ? 'background:var(--zv-green, #34d399);' : 'background:var(--zv-red, #f87171);'"
                    :title="sItem.service_item_name + (sItem.has_projection ? ' — Planned' : ' — Not Yet')">
                  </span>
                </div>

                <!-- Start Planning / Edit Projection button -->
                <Link
                  :href="`/companies/${company.id}/plans/${plan.id}/projection/customer/${customer.customer_id}`"
                 class="inline-flex items-center gap-1.5 text-xs font-semibold px-4 py-2 rounded-full transition-all hover:opacity-80"
                  style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                  {{ customer.all_planned ? 'Edit Projection' : 'Start Planning' }}
                </Link>

                <!-- Status badge -->
                <span v-if="customer.all_planned"
                  class="text-xs font-semibold px-3 py-1 rounded-full"
                  style="background:rgba(16,185,129,0.10); color:var(--zv-green, #34d399); border:1px solid rgba(16,185,129,0.25);">
                  ✓ All Planned
                </span>
                <span v-else
                  class="text-xs font-semibold px-3 py-1 rounded-full"
                  style="background:rgba(248,113,113,0.08); color:var(--zv-red, #f87171); border:1px solid rgba(248,113,113,0.20);">
                  {{ customerPlannedCount(customer) }} / {{ customer.service_items.length }} Done
                </span>
              </div>
            </div>

            <!-- Expanded: service items — info only, no actions -->
            <Transition
              enter-active-class="transition-all duration-200 ease-out"
              enter-from-class="opacity-0 max-h-0"
              enter-to-class="opacity-100 max-h-screen"
              leave-active-class="transition-all duration-150 ease-in"
              leave-from-class="opacity-100 max-h-screen"
              leave-to-class="opacity-0 max-h-0"
            >
              <div v-if="expandedCustomers.has(customer.customer_id)"
                class="overflow-hidden border-t px-6 pb-3 pt-2"
                style="border-color:rgba(20,144,168,0.15); background:rgba(20,144,168,0.03);">
                <p class="text-xs fv-text-muted mb-2 pl-9">Services included in this customer's projection:</p>
                <div class="flex flex-wrap gap-2 pl-9">
                  <span v-for="sItem in customer.service_items" :key="sItem.service_item_id"
                    class="inline-flex items-center gap-1.5 text-xs px-3 py-1 rounded-full"
                    :style="sItem.has_projection
                      ? 'background:rgba(16,185,129,0.08); color:var(--zv-green, #34d399); border:1px solid rgba(16,185,129,0.20);'
                      : 'background:rgba(255,255,255,0.04); color:var(--fv-text-primary); border:1px solid var(--fv-border);'">
                    <span class="w-1.5 h-1.5 rounded-full flex-shrink-0"
                      :style="sItem.has_projection ? 'background:var(--zv-green, #34d399);' : 'background:#64748b;'"></span>
                    {{ sItem.service_item_name }}
                  </span>
                </div>
              </div>
            </Transition>
          </div>

          <!-- ── New Customer slot rows (one per projected new customer) ── -->
          <div v-for="(slot, si) in newCustomerSlots" :key="slot.slot"
            class="flex items-center justify-between px-5 py-4 border-t"
            style="border-color:rgba(186,117,23,0.20); background:rgba(186,117,23,0.04);">
            <div class="flex items-center gap-4">
              <!-- Spacer to align with customer rows (no expand arrow) -->
              <div class="w-5"></div>
              <div>
                <div class="font-semibold text-sm" style="color:var(--zv-amber, #FAC775);">{{ slot.label }}</div>
                <div class="text-xs fv-text-muted mt-0.5">
                  Projected new customer · Slot {{ slot.slot }} of {{ plan.new_customer_count }}
                </div>
              </div>
            </div>
            <div class="flex items-center gap-3">
              <Link
                :href="`/companies/${company.id}/plans/${plan.id}/projection/new-customer/${slot.slot}`"
                class="inline-flex items-center gap-1.5 text-xs font-semibold px-4 py-2 rounded-full transition-all hover:opacity-80"
                style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--zv-amber, #FAC775);">
                {{ slot.has_projection ? 'Edit Projection' : 'Start Planning' }}
              </Link>
              <span v-if="slot.has_projection"
                class="text-xs font-semibold px-3 py-1 rounded-full"
                style="background:rgba(16,185,129,0.10); color:var(--zv-green, #34d399); border:1px solid rgba(16,185,129,0.25);">
                ✓ Planned
              </span>
              <span v-else
                class="text-xs font-semibold px-3 py-1 rounded-full"
                style="background:rgba(248,113,113,0.08); color:var(--zv-red, #f87171); border:1px solid rgba(248,113,113,0.20);">
                Not Yet
              </span>
            </div>
          </div>

          <!-- Empty state -->
          <div v-if="!customers?.length && !plan.new_customer_count"
            class="px-6 py-12 text-center fv-text-muted text-sm">
            No customers found in this plan. Go back and add customers.
          </div>

        </div>

        <!-- ── Summary footer ──────────────────────────────────────── -->
        <div v-if="totalCount > 0" class="mt-4 flex items-center justify-between flex-wrap gap-3">
          <p class="text-xs fv-text-muted">
            {{ plannedCount }} of {{ totalCount }} pairs have projections entered.
            <span v-if="plannedCount === totalCount" style="color:var(--zv-green, #34d399);" class="font-semibold ml-1">
              ✓ All projections complete!
            </span>
          </p>
          <div class="flex items-center gap-3 flex-wrap">
            <!-- Other Revenues footer button — always visible -->
            <Link
              :href="`/companies/${company.id}/plans/${plan.id}/other-revenues`"
              class="inline-flex items-center gap-1.5 text-xs font-semibold px-5 py-2 rounded-full transition-all hover:opacity-85"
              style="background:rgba(186,117,23,0.15); border:1px solid rgba(186,117,23,0.40); color:var(--fv-gold);">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Other Revenues
            </Link>
            <!-- All Done back link — only when complete -->
            <Link
              v-if="plannedCount === totalCount"
              :href="route('company.plans.index', company.id)"
              class="inline-flex items-center gap-1.5 text-xs font-semibold px-5 py-2 rounded-full transition-all hover:opacity-80"
              style="background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.30); color:var(--zv-green, #34d399);">
              ✓ All Done — Back to Plans
            </Link>
          </div>
        </div>

      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

const props = defineProps({
  company:          Object,
  plan:             Object,
  customers:        Array,
  newCustomerSlots: Array,   // [{ slot, label, has_projection }] — one per new customer
  planNav:           { type: Object, default: () => ({}) },
})

// ── Expand / Collapse state ──────────────────────────────────────────
// Auto-expand customers that still have unplanned items
const expandedCustomers = ref(new Set(
  props.customers
    .filter(c => !c.all_planned)
    .map(c => c.customer_id)
))

function toggleCustomer(id) {
  const s = new Set(expandedCustomers.value)
  if (s.has(id)) { s.delete(id) } else { s.add(id) }
  expandedCustomers.value = s
}

function expandAll() {
  expandedCustomers.value = new Set(props.customers.map(c => c.customer_id))
}

function collapseAll() {
  expandedCustomers.value = new Set()
}

// ── Progress ────────────────────────────────────────────────────────
function customerPlannedCount(customer) {
  return customer.service_items.filter(s => s.has_projection).length
}

const totalCount = computed(() =>
  props.customers.reduce((sum, c) => sum + c.service_items.length, 0) +
  (props.newCustomerSlots?.length ?? 0)
)

const plannedCount = computed(() =>
  props.customers.reduce((sum, c) =>
    sum + c.service_items.filter(s => s.has_projection).length, 0) +
  (props.newCustomerSlots?.filter(s => s.has_projection).length ?? 0)
)

const progressPct = computed(() =>
  totalCount.value > 0 ? Math.round(plannedCount.value / totalCount.value * 100) : 0
)
</script>