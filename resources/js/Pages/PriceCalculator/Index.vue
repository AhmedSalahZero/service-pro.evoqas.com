<template>
  <Head title="Price Calculator" />
  <AuthenticatedLayout>
    <div class="max-w-7xl mx-auto px-4 py-8">

      <!-- ══ PAGE HEADER ══════════════════════════════════════════════ -->
      <div class="flex flex-wrap items-center justify-between gap-3 mb-8">
        <div>
          <nav class="flex items-center gap-2 text-xs mb-2">
            <span class="fv-text-muted">Tools</span>
            <span class="fv-text-muted opacity-40">/</span>
            <span style="color:var(--fv-gold); font-weight:600;">Price Calculator</span>
          </nav>
          <h1 class="text-2xl font-bold fv-text-primary">Price Calculator</h1>
          <p class="fv-text-label text-sm mt-1">
            Work out the price to quote for a service. All prices are in {{ company.currency }}.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <button v-if="canDo('create') && tab === 'plans'" @click="openPlanModal(null)" data-test="new-plan"
            class="fv-btn-gold px-4 py-2 rounded-lg text-sm font-semibold">
            + New Pricing Plan
          </button>
          <Link v-if="canDo('create') && tab === 'calculators'" :href="route('company.price-calc.create', company.id)" data-test="new-calc"
            class="fv-btn-gold px-4 py-2 rounded-lg text-sm font-semibold">
            + New Calculator
          </Link>
        </div>
      </div>

      <!-- ══ TABS ═════════════════════════════════════════════════════ -->
      <div class="flex gap-2 mb-6" role="tablist" data-test="tabs">
        <button v-for="t in tabs" :key="t.key" @click="setTab(t.key)" role="tab"
          :aria-selected="tab === t.key" :data-test="'tab-' + t.key"
          class="pc-tab px-4 py-2 rounded-lg text-sm font-semibold" :class="{ 'pc-tab-on': tab === t.key }">
          {{ t.label }}
          <span class="pc-count">{{ t.count }}</span>
        </button>
      </div>

      <!-- ══ TAB 1: PRICING PLANS ═════════════════════════════════════ -->
      <template v-if="tab === 'plans'">
        <div v-if="plans.length === 0" class="fv-card text-center py-14" data-test="empty-plans">
          <div class="text-3xl mb-3" style="color:var(--fv-gold);">▤</div>
          <p class="fv-text-primary font-semibold mb-1">No pricing plans yet</p>
          <p class="fv-text-label text-sm mb-5">A pricing plan keeps several calculators together, for example "2026 Price List".</p>
          <button v-if="canDo('create')" @click="openPlanModal(null)"
            class="fv-btn-gold px-5 py-2 rounded-lg text-sm font-semibold">+ New Pricing Plan</button>
        </div>

        <!-- ══ PRICING PLANS ════════════════════════════════════════════ -->
        <div v-for="plan in plans" :key="plan.id" class="pc-card mb-5" data-test="plan-card">
          <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
            <div class="flex items-center gap-3">
              <span class="w-7 h-7 rounded-lg flex items-center justify-center text-sm font-bold"
                style="background:var(--fv-gold-dim); color:var(--fv-gold); border:1px solid var(--fv-gold-border);">▤</span>
              <div>
                <h2 class="fv-text-primary font-bold">{{ plan.name }}</h2>
                <div class="text-xs fv-text-label">
                  {{ plan.calculators.length }} calculator{{ plan.calculators.length === 1 ? '' : 's' }}
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2">
              <Link v-if="canDo('create')" :href="route('company.price-calc.create', company.id) + '?plan=' + plan.id"
                class="fv-btn-secondary px-3 py-1.5 rounded-lg text-xs font-medium">+ Calculator</Link>
              <button v-if="canDo('edit')" @click="openPlanModal(plan)" data-test="rename-plan"
                class="fv-btn-secondary px-3 py-1.5 rounded-lg text-xs font-medium">Rename</button>
              <button v-if="canDo('delete')" @click="deletePlan(plan)" data-test="delete-plan"
                class="fv-btn-secondary px-3 py-1.5 rounded-lg text-xs font-medium"
                style="color:var(--zv-red, #f87171);">Delete</button>
            </div>
          </div>
          <PriceCalcTable :rows="plan.calculators" :company="company" :canDelete="canDo('delete')" @remove="deleteCalc" />
        </div>
      </template>

      <!-- ══ TAB 2: CALCULATORS (not in a plan) ═══════════════════════ -->
      <template v-else>
        <div v-if="loose.length === 0" class="fv-card text-center py-14" data-test="empty-calcs">
          <div class="text-3xl mb-3" style="color:var(--fv-gold);">◈</div>
          <p class="fv-text-primary font-semibold mb-1">No saved calculators yet</p>
          <p class="fv-text-label text-sm mb-5">Price a service on its own. Calculators kept inside a pricing plan are listed under that plan.</p>
          <Link v-if="canDo('create')" :href="route('company.price-calc.create', company.id)"
            class="fv-btn-gold px-5 py-2 rounded-lg text-sm font-semibold inline-block">+ New Calculator</Link>
        </div>
        <div v-else class="pc-card pc-loose mb-5" data-test="loose-card">
          <h2 class="fv-text-primary font-bold mb-3">Calculators not in a pricing plan</h2>
          <PriceCalcTable :rows="loose" :company="company" :canDelete="canDo('delete')" @remove="deleteCalc" />
        </div>
      </template>

      <!-- ══ PLAN MODAL ═══════════════════════════════════════════════ -->
      <div v-if="planModal.open" class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(0,0,0,0.55);" @click.self="planModal.open = false" data-test="plan-modal">
        <div class="fv-modal rounded-xl p-6 w-full max-w-md" style="border:1px solid var(--fv-border);">
          <h3 class="fv-text-primary font-bold mb-4">{{ planModal.plan ? 'Rename Pricing Plan' : 'New Pricing Plan' }}</h3>
          <label class="block text-xs fv-text-label mb-1">Plan name</label>
          <input v-model="planModal.name" class="fv-input w-full rounded-lg px-3 py-2" data-test="plan-name"
            placeholder="e.g. 2026 Price List" @keyup.enter="savePlan" />
          <p v-if="planModal.error" class="text-xs mt-2" style="color:var(--zv-red, #f87171);">{{ planModal.error }}</p>
          <div class="flex justify-end gap-2 mt-5">
            <button @click="planModal.open = false" class="fv-btn-secondary px-4 py-2 rounded-lg text-sm">Cancel</button>
            <button @click="savePlan" :disabled="!planModal.name.trim()" data-test="save-plan"
              class="fv-btn-gold px-4 py-2 rounded-lg text-sm font-semibold disabled:opacity-50">Save</button>
          </div>
        </div>
      </div>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { reactive, ref, computed } from 'vue'
import { router, Head, Link, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PriceCalcTable from '@/Components/PriceCalcTable.vue'

const props = defineProps({
  company: { type: Object, required: true },
  plans:   { type: Array,  default: () => [] },
  loose:   { type: Array,  default: () => [] },
})

// ── Tabs: Pricing Plans | Calculators ──────────────────────────────────
// Opens on the tab the user used last (so a saved calculator is seen straight away);
// first time, it opens on Pricing Plans, or on Calculators when there are only calculators.
const readSaved = () => { try { return sessionStorage.getItem('pc-tab') } catch (e) { return null } }
const saved = readSaved()
const tab = ref(
  saved === 'plans' || saved === 'calculators'
    ? saved
    : (props.plans.length === 0 && props.loose.length > 0 ? 'calculators' : 'plans')
)
const setTab = (k) => {
  tab.value = k
  try { sessionStorage.setItem('pc-tab', k) } catch (e) { /* not important */ }
}
const tabs = computed(() => [
  { key: 'plans',       label: 'Pricing Plans', count: props.plans.length },
  { key: 'calculators', label: 'Calculators',   count: props.loose.length },
])

// What this user's role may do (null permissions = Company Admin: everything)
const canDo = (action) => {
  const p = usePage().props.auth?.permissions ?? null
  return p === null || !!p?.price_calculator?.[action]
}

// ── Plan modal ─────────────────────────────────────────────────────────
const planModal = reactive({ open: false, plan: null, name: '', error: '' })

const openPlanModal = (plan) => {
  planModal.plan  = plan
  planModal.name  = plan ? plan.name : ''
  planModal.error = ''
  planModal.open  = true
}

const savePlan = () => {
  const name = planModal.name.trim()
  if (!name) return
  const opts = {
    preserveScroll: true,
    onSuccess: () => { planModal.open = false },
    onError:   (e) => { planModal.error = e.name || 'Could not save the plan.' },
  }
  if (planModal.plan) {
    router.put(route('company.price-calc.plans.update', [props.company.id, planModal.plan.id]), { name }, opts)
  } else {
    router.post(route('company.price-calc.plans.store', props.company.id), { name }, opts)
  }
}

const deletePlan = (plan) => {
  if (plan.calculators.length) {
    window.alert('This pricing plan still has calculators. Delete or move them first.')
    return
  }
  if (window.confirm(`Delete the pricing plan "${plan.name}"?`)) {
    router.delete(route('company.price-calc.plans.destroy', [props.company.id, plan.id]), { preserveScroll: true })
  }
}

const deleteCalc = (calc) => {
  if (window.confirm(`Delete the calculator "${calc.name}"?`)) {
    router.delete(route('company.price-calc.destroy', [props.company.id, calc.id]), { preserveScroll: true })
  }
}
</script>

<style scoped>
/* Same card look as the dashboard: coloured top bar, soft tint, rounded corners */
.pc-card {
  --pc: var(--fv-gold, #BA7517);
  position: relative; overflow: hidden;
  border: 1px solid var(--fv-border, #1B3558); border-radius: 14px; padding: 1.1rem 1.25rem;
  background: linear-gradient(180deg, color-mix(in srgb, var(--pc) 9%, transparent), var(--fv-bg-card, #112240) 55%);
  box-shadow: var(--fv-shadow, none);
}
.pc-card::before { content: ''; position: absolute; left: 0; right: 0; top: 0; height: 4px; background: var(--pc); }
.pc-loose { --pc: #64748B; }
.pc-tab {
  display: inline-flex; align-items: center; gap: 0.5rem;
  border: 1px solid var(--fv-border, #1B3558); color: var(--fv-text-label, #94a3b8);
  background: transparent; transition: all .15s;
}
.pc-tab:hover { border-color: var(--fv-gold, #BA7517); }
.pc-tab-on { background: var(--fv-gold-dim); color: var(--fv-gold, #BA7517); border-color: var(--fv-gold-border, var(--fv-gold, #BA7517)); }
.pc-count {
  min-width: 1.4rem; text-align: center; font-size: 0.7rem; padding: 0.05rem 0.4rem; border-radius: 999px;
  background: var(--fv-bg-card, #112240); border: 1px solid var(--fv-border, #1B3558);
}
</style>
