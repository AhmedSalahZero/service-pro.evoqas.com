<template>
  <Head :title="`Service Item Planning Status — ${plan.name}`" />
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
            {{ company.name }} · {{ plan.name }} · Service Item Planning Status
          </p>

          <div class="flex items-center justify-between gap-4 flex-wrap">
            <div>
              <h1 class="text-2xl font-bold fv-text-primary">Service Item Planning Status</h1>
              <p class="text-sm fv-text-muted mt-0.5">By Service Mode · Click a service item row to start planning its projection.</p>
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
                <div class="text-xs fv-text-muted mb-0.5">Items Planned</div>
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

        <!-- Section label -->
        <div class="flex items-center justify-between mb-3">
          <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
            Service Items Planning Status
          </p>
          <div class="flex items-center gap-2 text-xs fv-text-muted">
            <span class="inline-flex items-center gap-1">
              <span class="w-2 h-2 rounded-full inline-block" style="background:var(--zv-green, #34d399);"></span> Planned
            </span>
            <span class="mx-1">·</span>
            <span class="inline-flex items-center gap-1">
              <span class="w-2 h-2 rounded-full inline-block" style="background:var(--zv-red, #f87171);"></span> Not yet
            </span>
          </div>
        </div>

        <div class="fv-card-bg border fv-border rounded-xl overflow-hidden">

          <!-- ── Column headers ────────────────────────────────────── -->
          <div class="grid px-5 py-2.5 border-b fv-border text-xs font-semibold uppercase tracking-wider fv-text-muted"
            style="grid-template-columns: 1fr 180px 160px 140px;">
            <span>Service Item</span>
            <span>Category</span>
            <span>Business Unit</span>
            <span class="text-right pr-2">Action</span>
          </div>

          <!-- ── Service item rows ──────────────────────────────────── -->
          <div v-for="(item, idx) in serviceItems" :key="item.service_item_id">
            <div
              class="grid items-center px-5 py-4 transition-colors"
              :class="idx > 0 ? 'border-t fv-border' : ''"
              style="grid-template-columns: 1fr 180px 160px 140px;"
              @mouseenter="e => e.currentTarget.style.background = 'rgba(255,255,255,0.03)'"
              @mouseleave="e => e.currentTarget.style.background = 'transparent'"
            >
              <!-- Service item name + status dot -->
              <div class="flex items-center gap-3 min-w-0">
                <span class="flex-shrink-0 w-2.5 h-2.5 rounded-full"
                  :style="item.has_projection ? 'background:var(--zv-green, #34d399);' : 'background:var(--zv-red, #f87171);'"
                  :title="item.has_projection ? 'Planned' : 'Not Yet'">
                </span>
                <span class="font-semibold fv-text-primary text-sm truncate">
                  {{ item.service_item_name }}
                </span>
              </div>

              <!-- Category -->
              <div class="text-sm fv-text-muted truncate pr-2">
                {{ item.service_category_name ?? '—' }}
              </div>

              <!-- Business unit -->
              <div class="text-sm fv-text-muted truncate pr-2">
                {{ item.business_unit ?? '—' }}
              </div>

              <!-- Action button + status badge -->
              <div class="flex items-center justify-end gap-2">
                <!-- Status badge (small, beside button) -->
                <span v-if="item.has_projection"
                  class="text-xs font-semibold px-2 py-0.5 rounded-full hidden sm:inline-flex"
                  style="background:rgba(16,185,129,0.10); color:var(--zv-green, #34d399); border:1px solid rgba(16,185,129,0.25);">
                  ✓
                </span>
                <span v-else
                  class="text-xs font-semibold px-2 py-0.5 rounded-full hidden sm:inline-flex"
                  style="background:rgba(248,113,113,0.08); color:var(--zv-red, #f87171); border:1px solid rgba(248,113,113,0.20);">
                  —
                </span>

                <!-- Start Planning / Edit Projection button -->
                <Link
                  :href="`/companies/${company.id}/plans/${plan.id}/projection/service-item/${item.service_item_id}`"
                  class="inline-flex items-center gap-1.5 text-xs font-semibold px-4 py-2 rounded-full transition-all hover:opacity-80 whitespace-nowrap"
                  style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                  {{ item.has_projection ? 'Edit Projection' : 'Start Planning' }}
                </Link>
              </div>
            </div>
          </div>

          <!-- Empty state -->
          <div v-if="!serviceItems?.length"
            class="px-6 py-12 text-center fv-text-muted text-sm">
            No service items found in this plan. Go back and add service items.
          </div>

        </div>

        <!-- ── Summary footer ──────────────────────────────────────── -->
        <div v-if="serviceItems?.length" class="mt-4 flex items-center justify-between flex-wrap gap-3">
          <p class="text-xs fv-text-muted">
            {{ plannedCount }} of {{ totalCount }} service items have projections entered.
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
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

const props = defineProps({
  company:      Object,
  plan:         Object,
  serviceItems: Array,
  planNav:           { type: Object, default: () => ({}) },
})

// ── Progress ────────────────────────────────────────────────────────
const totalCount = computed(() => props.serviceItems?.length ?? 0)

const plannedCount = computed(() =>
  props.serviceItems?.filter(s => s.has_projection).length ?? 0
)

const progressPct = computed(() =>
  totalCount.value > 0 ? Math.round(plannedCount.value / totalCount.value * 100) : 0
)
</script>