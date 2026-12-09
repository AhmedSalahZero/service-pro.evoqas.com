<template>
  <Head :title="calculator ? 'Edit Calculator' : 'New Calculator'" />
  <AuthenticatedLayout>
    <div class="max-w-7xl mx-auto px-4 py-8">

      <!-- ══ HEADER ═══════════════════════════════════════════════════ -->
      <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
          <nav class="flex items-center gap-2 text-xs mb-2">
            <Link :href="route('company.price-calc.index', company.id)" class="fv-text-muted">Price Calculator</Link>
            <span class="fv-text-muted opacity-40">/</span>
            <span style="color:var(--fv-gold); font-weight:600;">{{ calculator ? 'Edit' : 'New' }}</span>
          </nav>
          <h1 class="text-2xl font-bold fv-text-primary">{{ form.name || 'New Calculator' }}</h1>
          <p class="fv-text-label text-sm mt-1">All amounts are in {{ company.currency }}.</p>
        </div>
        <div class="flex items-center gap-2">
          <Link :href="route('company.price-calc.index', company.id)" class="fv-btn-secondary px-4 py-2 rounded-lg text-sm">Cancel</Link>
          <button @click="downloadExcel" :disabled="downloading || !!error || !results" data-test="download"
            class="fv-btn-secondary px-4 py-2 rounded-lg text-sm font-medium disabled:opacity-50">
            {{ downloading ? 'Preparing…' : '⬇ Excel' }}
          </button>
          <button v-if="canSaveHere" @click="save" :disabled="saving || !!error" data-test="save"
            class="fv-btn-gold px-5 py-2 rounded-lg text-sm font-semibold disabled:opacity-50">
            {{ saving ? 'Saving…' : 'Save' }}
          </button>
        </div>
      </div>

      <div v-if="saveError" class="mb-4 px-4 py-3 rounded-lg text-sm"
        style="background:rgba(248,113,113,0.1); border:1px solid rgba(248,113,113,0.3); color:var(--zv-red, #f87171);">{{ saveError }}</div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- ══ LEFT: INPUTS ════════════════════════════════════════════ -->
        <div class="lg:col-span-2 space-y-5">

          <!-- Step 1: service -->
          <div class="pc-card pc-service">
            <h2 class="pc-title mb-4">The service</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs fv-text-label mb-1">Calculator name *</label>
                <input v-model="form.name" class="fv-input w-full rounded-lg px-3 py-2" data-test="name" placeholder="e.g. Audit – small company" />
              </div>
              <div>
                <label class="block text-xs fv-text-label mb-1">Date *</label>
                <input v-model="form.calc_date" type="date" class="fv-input w-full rounded-lg px-3 py-2" />
              </div>
              <div>
                <label class="block text-xs fv-text-label mb-1">Pricing plan</label>
                <select v-model="form.pricing_plan_id" class="fv-select w-full rounded-lg">
                  <option :value="null">— Not in a plan —</option>
                  <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
              </div>
              <div>
                <label class="block text-xs fv-text-label mb-1">Service item</label>
                <select v-model="form.service_item_id" class="fv-select w-full rounded-lg">
                  <option :value="null">— Select —</option>
                  <option v-for="s in serviceItems" :key="s.id" :value="s.id">{{ s.category }} · {{ s.name }}</option>
                </select>
                <div v-if="pickedItem?.business_unit" class="text-xs fv-text-label mt-1">Business unit: {{ pickedItem.business_unit }}</div>
              </div>
              <div>
                <label class="block text-xs fv-text-label mb-1">Service nature</label>
                <select v-model="form.service_nature" class="fv-select w-full rounded-lg">
                  <option :value="null">— Select —</option>
                  <option value="retainer">Retainer</option>
                  <option value="job_order">Job order</option>
                </select>
              </div>
              <div>
                <label class="block text-xs fv-text-label mb-1">Delivery days *</label>
                <input v-model.number="form.delivery_days" type="number" min="0" step="any" data-test="days"
                  class="fv-input w-full rounded-lg px-3 py-2" style="color:var(--zv-cyan, #48C4D8); font-weight:700;" />
              </div>
              <div>
                <label class="block text-xs fv-text-label mb-1">Working days per month (for cost per day)</label>
                <input v-model.number="form.working_days_per_month" type="number" min="1" max="31" step="any"
                  class="fv-input w-full rounded-lg px-3 py-2" style="color:var(--zv-cyan, #48C4D8); font-weight:700;" />
              </div>
              <label class="flex items-center gap-2 text-sm fv-text-primary mt-6">
                <input type="checkbox" v-model="form.use_freelancer" data-test="use-freelancer" /> Use freelancers on this service
              </label>
            </div>
          </div>

          <!-- Step 2: one card per cost type -->
          <div class="pc-hint" data-test="plan-hint">
            <template v-if="suggestions.plan">
              Suggested costs per day come from your active plan <b>{{ suggestions.plan.name }}</b>. Accept them or type your own.
            </template>
            <template v-else>No active Financial Annual Plan was found, so type the cost per day yourself.</template>
          </div>

          <div v-for="(g, gKey) in visibleGroups" :key="gKey" class="pc-card" :class="'pc-' + gKey"
            :data-test="'group-' + gKey">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
              <div class="flex items-center gap-3">
                <span class="pc-icon">{{ icons[gKey] }}</span>
                <div>
                  <h3 class="pc-title">{{ g }}</h3>
                  <p class="pc-sub">{{ hints[gKey] }}</p>
                </div>
              </div>
              <div class="text-right">
                <div class="pc-sub">Fixed cost</div>
                <div class="pc-total" data-test="group-total">{{ fmt(groupTotal(gKey)) }}</div>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 mb-3">
              <select v-if="gKey === 'manpower'" v-model="pickTitle" class="fv-select rounded-lg text-xs" data-test="pick-title" @change="addTitle">
                <option value="">+ Add position from Manpower titles…</option>
                <option v-for="t in titles" :key="t.id" :value="t.id">{{ t.department ? t.department + ' · ' : '' }}{{ t.title_name }}</option>
              </select>
              <select v-if="gKey !== 'manpower' && gKey !== 'freelancer'" v-model="pickExpense[gKey]" class="fv-select rounded-lg text-xs"
                :data-test="'pick-expense-' + gKey" @change="addExpense(gKey)">
                <option value="">{{ gKey === 'other_variable' ? '+ Add an employee expense…' : '+ Add from expense list…' }}</option>
                <optgroup v-for="grp in expenseGroups(gKey)" :key="grp.label" :label="grp.label" data-test="expense-group">
                  <option v-for="e in grp.items" :key="e.id" :value="e.id">{{ e.name }}</option>
                </optgroup>
              </select>
              <button @click="addLine(gKey)" class="fv-btn-secondary px-2.5 py-1 rounded-md text-xs" :data-test="'add-' + gKey">
                + {{ gKey === 'manpower' ? 'Custom position' : 'Custom line' }}
              </button>
            </div>

            <div v-if="!linesOf(gKey).length" class="pc-empty">Nothing added yet.</div>
            <div v-else class="hidden md:grid grid-cols-12 gap-2 mb-1 pc-colhead">
              <div class="col-span-4">Name</div>
              <div class="col-span-2 text-right">{{ gKey === 'manpower' ? 'Days' : 'Qty' }}</div>
              <div class="col-span-3 text-right">{{ gKey === 'manpower' ? 'Cost / day' : 'Unit cost' }}</div>
              <div class="col-span-2 text-right">{{ gKey === 'manpower' ? '' : '% of price' }}</div>
              <div class="col-span-1"></div>
            </div>
            <div v-for="l in linesOf(gKey)" :key="l.key" class="grid grid-cols-12 gap-2 items-start mb-2" data-test="line">
              <input v-model="l.label" class="fv-input col-span-12 md:col-span-4 rounded-lg px-3 py-1.5 text-sm" placeholder="Name" />
              <div class="col-span-4 md:col-span-2">
                <input v-model.number="l.quantity" type="number" min="0" step="any" data-test="qty"
                  class="fv-input w-full rounded-lg px-2 py-1.5 text-sm text-right" style="color:var(--zv-cyan, #48C4D8); font-weight:700;"
                  :placeholder="gKey === 'manpower' ? 'Days' : 'Qty'" />
              </div>
              <div class="col-span-4 md:col-span-3">
                <input v-model.number="l.unit_cost" type="number" min="0" step="any" data-test="unit"
                  class="fv-input w-full rounded-lg px-2 py-1.5 text-sm text-right" style="color:var(--zv-cyan, #48C4D8); font-weight:700;"
                  :placeholder="gKey === 'manpower' ? 'Cost / day' : 'Unit cost'" />
                <div v-if="l.suggested_unit_cost" class="text-[10px] fv-text-label mt-0.5 text-right">
                  Plan suggests {{ fmt(l.suggested_unit_cost) }}
                  <button v-if="Number(l.unit_cost) !== Number(l.suggested_unit_cost)" @click="l.unit_cost = l.suggested_unit_cost"
                    class="underline ml-1" style="color:var(--fv-gold);">use</button>
                </div>
              </div>
              <div v-if="gKey !== 'manpower'" class="col-span-3 md:col-span-2">
                <input v-model.number="l.pct_of_price" type="number" min="0" max="100" step="any" data-test="pct"
                  class="fv-input w-full rounded-lg px-2 py-1.5 text-sm text-right" style="color:var(--zv-pct, #86efac); font-weight:700;" placeholder="% of price" />
              </div>
              <div v-else class="hidden md:block md:col-span-2"></div>
              <button @click="removeLine(l.key)" class="col-span-1 text-sm pt-1.5" style="color:var(--zv-red, #f87171);" title="Remove">✕</button>
            </div>
          </div>

          <!-- Step 3: targets -->
          <div class="pc-card pc-targets">
            <h2 class="pc-title mb-4">Targets and tax</h2>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
              <div v-for="f in pctFields" :key="f.key">
                <label class="block text-xs fv-text-label mb-1">{{ f.label }}</label>
                <input v-model.number="form[f.key]" type="number" step="any" :data-test="f.key"
                  class="fv-input w-full rounded-lg px-3 py-2 text-right" style="color:var(--zv-pct, #86efac); font-weight:700;" />
              </div>
            </div>
          </div>
        </div>

        <!-- ══ RIGHT: RESULT ═══════════════════════════════════════════ -->
        <div class="lg:col-span-1">
          <div class="pc-card pc-result sticky top-4" data-test="result">
            <h2 class="pc-title mb-3">Recommended price</h2>

            <div v-if="error && !rateError" class="text-sm px-3 py-2 rounded-lg" data-test="error"
              style="background:rgba(248,113,113,0.1); border:1px solid rgba(248,113,113,0.3); color:var(--zv-red, #f87171);">{{ error }}</div>

            <template v-else-if="results">
              <div class="rounded-lg p-4 mb-3" style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border);">
                <div class="text-xs fv-text-label">Price without VAT</div>
                <div class="text-2xl font-bold" style="color:var(--fv-gold);" data-test="price-ex">{{ fmt(results.price_ex_vat) }}</div>
                <div class="text-xs fv-text-label mt-2">Price with VAT</div>
                <div class="text-lg font-semibold" style="color:var(--fv-gold);" data-test="price-inc">{{ fmt(results.price_inc_vat) }}</div>
              </div>
              <dl class="text-sm space-y-1.5">
                <Row label="Total fixed cost" :value="fmt(results.total_fixed_cost)" />
                <Row label="Price per day (no VAT)" :value="fmt(results.price_per_day_ex_vat)" />
                <Row label="Price per day (with VAT)" :value="fmt(results.price_per_day_inc_vat)" />
                <Row label="Net profit" :value="fmt(results.net_profit)" green />
                <Row label="Net profit per day" :value="fmt(results.net_profit_per_day)" green />
              </dl>

              <div class="mt-4 pt-3" style="border-top:1px solid var(--fv-border);">
                <div class="text-xs font-bold fv-text-primary mb-1">If the price changes by {{ form.price_sensitivity_pct }}%</div>
                <dl class="text-sm space-y-1.5" data-test="sens">
                  <Row label="Price (no VAT)" :value="fmt(results.sens_price_ex_vat)" />
                  <Row label="Price (with VAT)" :value="fmt(results.sens_price_inc_vat)" />
                  <Row label="Net profit" :value="fmt(results.sens_net_profit)" green />
                  <Row label="Net profit % of price" :value="fmt(results.sens_net_profit_pct) + '%'" green />
                </dl>
              </div>
            </template>

            <div v-else-if="rateError" class="text-sm fv-text-label">The price will show once the exchange rate is typed below.</div>
            <div v-else class="text-sm fv-text-label">Fill in the days and the costs to see the price.</div>

            <!-- Currency conversion -->
            <div class="mt-4 pt-3" data-test="currency-block" style="border-top:1px solid var(--fv-border);">
              <div class="text-xs font-bold fv-text-primary mb-2">Show in another currency</div>
              <div class="grid grid-cols-2 gap-2">
                <select v-model="form.foreign_currency" class="fv-select rounded-lg text-sm" data-test="currency">
                  <option :value="null">— None —</option>
                  <option v-for="c in currencies" :key="c" :value="c">{{ c }}</option>
                </select>
                <input v-if="form.foreign_currency" v-model.number="form.exchange_rate" type="number" min="0" step="any" data-test="rate"
                  class="fv-input rounded-lg px-2 py-1.5 text-sm text-right" style="color:var(--zv-cyan, #48C4D8); font-weight:700;" placeholder="Rate" />
              </div>
              <p v-if="form.foreign_currency" class="text-[11px] fv-text-label mt-1">
                1 {{ form.foreign_currency }} = ? {{ company.currency }}
              </p>
              <p v-if="rateError" class="text-xs mt-1.5" data-test="rate-error" style="color:var(--zv-red, #f87171);">{{ rateError }}</p>
              <dl v-if="converted" class="text-sm space-y-1.5 mt-2" data-test="converted">
                <Row :label="'Price (no VAT) ' + converted.currency" :value="fmt(converted.price_ex_vat)" />
                <Row :label="'Price (with VAT) ' + converted.currency" :value="fmt(converted.price_inc_vat)" />
                <Row :label="'Per day (no VAT) ' + converted.currency" :value="fmt(converted.price_per_day_ex_vat)" />
              </dl>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { reactive, ref, computed, watch, onMounted, defineComponent, h } from 'vue'
import { router, Head, Link, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company:      { type: Object, required: true },
  plans:        { type: Array,  default: () => [] },
  serviceItems: { type: Array,  default: () => [] },
  titles:       { type: Array,  default: () => [] },
  expenseItems: { type: Array,  default: () => [] },
  suggestions:  { type: Object, default: () => ({ plan: null, titles: [] }) },
  groups:       { type: Object, default: () => ({}) },
  currencies:   { type: Array,  default: () => [] },
  defaultPlanId:{ type: Number, default: null },
  calculator:   { type: Object, default: null },
})

// Small label/value row used in the result panel
const Row = defineComponent({
  props: { label: String, value: String, green: Boolean },
  setup: (p) => () => h('div', { class: 'flex justify-between gap-2' }, [
    h('dt', { style: 'color:var(--fv-text-label);' }, p.label),
    h('dd', { class: 'font-semibold', style: p.green ? 'color:var(--zv-green, #34d399);' : 'color:var(--fv-text-primary);' }, p.value),
  ]),
})

const canSaveHere = computed(() => {
  const p = usePage().props.auth?.permissions ?? null
  if (p === null) return true
  return !!p?.price_calculator?.[props.calculator ? 'edit' : 'create']
})

const today = new Date().toISOString().slice(0, 10)
const c = props.calculator

const form = reactive({
  name: c?.name ?? '',
  calc_date: c?.calc_date ?? today,
  pricing_plan_id: c ? c.pricing_plan_id : props.defaultPlanId,
  service_item_id: c?.service_item_id ?? null,
  service_nature: c?.service_nature ?? null,
  delivery_days: c ? Number(c.delivery_days) : null,
  use_freelancer: c?.use_freelancer ?? false,
  working_days_per_month: c ? Number(c.working_days_per_month) : 22,
  corporate_tax_pct: c ? Number(c.corporate_tax_pct) : 0,
  net_profit_pct: c ? Number(c.net_profit_pct) : 0,
  vat_pct: c ? Number(c.vat_pct) : 0,
  price_sensitivity_pct: c ? Number(c.price_sensitivity_pct) : 10,
  foreign_currency: c?.foreign_currency ?? null,
  exchange_rate: c?.exchange_rate ? Number(c.exchange_rate) : null,
})

const pctFields = [
  { key: 'corporate_tax_pct',     label: 'Corporate tax %' },
  { key: 'net_profit_pct',        label: 'Net profit target %' },
  { key: 'vat_pct',               label: 'VAT %' },
  { key: 'price_sensitivity_pct', label: 'Price change to test %' },
]

let seq = 0
const mk = (l = {}) => ({
  key: ++seq, line_group: 'general', label: '', manpower_title_id: null, expense_item_id: null,
  quantity: null, unit_cost: null, pct_of_price: null, suggested_unit_cost: null, ...l,
})
const lines = ref((c?.lines ?? []).map(l => mk({
  ...l,
  quantity: l.quantity === null ? null : Number(l.quantity),
  unit_cost: l.unit_cost === null ? null : Number(l.unit_cost),
  pct_of_price: l.pct_of_price === null ? null : Number(l.pct_of_price),
  suggested_unit_cost: l.suggested_unit_cost === null ? null : Number(l.suggested_unit_cost),
})))

const visibleGroups = computed(() => {
  const out = { ...props.groups }
  if (!form.use_freelancer) delete out.freelancer
  return out
})
const linesOf = (g) => lines.value.filter(l => l.line_group === g)
const pickedItem = computed(() => props.serviceItems.find(s => s.id === form.service_item_id))

const pickTitle = ref('')
const pickExpense = reactive({})

const addLine = (g) => lines.value.push(mk({ line_group: g }))
const removeLine = (key) => { lines.value = lines.value.filter(l => l.key !== key) }

const addTitle = () => {
  const t = props.titles.find(x => x.id === Number(pickTitle.value))
  pickTitle.value = ''
  if (!t) return
  const s = props.suggestions.titles.find(x => x.manpower_title_id === t.id)
  const cost = s ? Math.round(Number(s.cost_per_day) * 100) / 100 : null
  lines.value.push(mk({
    line_group: 'manpower', label: t.title_name, manpower_title_id: t.id,
    quantity: null, unit_cost: cost, suggested_unit_cost: cost,
  }))
}

// Other Variable Manpower Costs offers the expense items marked "employee expense"
// in Settings > Costs & Expenses; the other groups offer the rest.
const expenseChoices = (g) => props.expenseItems.filter(e => g === 'other_variable' ? e.is_employee : !e.is_employee)

// Grouped like Settings > Costs & Expenses: category (with its cost centre), then its items.
// Categories whose cost centre fits the card come first.
const COST_CENTRE_NAMES = { cost_of_service: 'Cost of Service', opex: 'Operating Expenses', sales_marketing: 'Sales & Marketing', admin_general: 'Admin & General' }
const PREFERRED_CENTRES = {
  other_direct: ['cost_of_service'], sales_marketing: ['sales_marketing'], general: ['admin_general', 'opex'],
}
const expenseGroups = (g) => {
  const by = {}
  for (const e of expenseChoices(g)) {
    const key = `${e.category}|${e.cost_center ?? ''}`
    ;(by[key] ??= { category: e.category, centre: e.cost_center, items: [] }).items.push(e)
  }
  const pref = PREFERRED_CENTRES[g] ?? []
  return Object.values(by)
    .sort((a, b) => (pref.includes(b.centre) - pref.includes(a.centre)) || a.category.localeCompare(b.category))
    .map(x => ({ label: x.centre && COST_CENTRE_NAMES[x.centre] ? `${x.category} — ${COST_CENTRE_NAMES[x.centre]}` : x.category, items: x.items }))
}

const addExpense = (g) => {
  const e = props.expenseItems.find(x => x.id === Number(pickExpense[g]))
  pickExpense[g] = ''
  if (e) lines.value.push(mk({ line_group: g, label: e.name, expense_item_id: e.id }))
}

const groupTotal = (g) => linesOf(g).reduce((sum, l) => sum + (Number(l.quantity) || 0) * (Number(l.unit_cost) || 0), 0)

const icons = { manpower: '👥', other_variable: '🧾', freelancer: '🧑‍💻', other_direct: '🛠', sales_marketing: '📣', general: '🏢' }
const hints = {
  manpower: 'Days × cost per day of the people who deliver the service',
  other_variable: 'Employee-related costs that move with the job',
  freelancer: 'External people used on this service',
  other_direct: 'Other costs of delivering the service',
  sales_marketing: 'Commissions and selling costs',
  general: 'Overheads charged to the service',
}

// ── Live calculation (the SERVER does the maths) ──────────────────────
const results = ref(c?.results ?? null)
const converted = ref(c?.converted ?? null)
const error = ref('')
const rateError = computed(() => (form.foreign_currency && /exchange rate/i.test(error.value || '')) ? error.value : '')
const saving = ref(false)
const saveError = ref('')

const payload = () => ({
  ...form,
  lines: lines.value
    .filter(l => l.label && l.label.trim() !== '')
    .map(({ key, ...l }) => ({
      ...l,
      quantity: l.quantity ?? 0, unit_cost: l.unit_cost ?? 0, pct_of_price: l.pct_of_price ?? 0,
    })),
})

let timer = null
let ticket = 0
const recalc = async () => {
  if (!form.delivery_days || form.delivery_days <= 0) { results.value = null; converted.value = null; error.value = ''; return }
  const mine = ++ticket
  try {
    const { data } = await axios.post(route('company.price-calc.calculate', props.company.id), payload())
    if (mine !== ticket) return
    results.value = data.results
    converted.value = data.converted
    error.value = ''
  } catch (e) {
    if (mine !== ticket) return
    results.value = null
    converted.value = null
    const errs = e.response?.data?.errors
    error.value = e.response?.data?.message || (errs ? Object.values(errs)[0][0] : 'Could not calculate.')
  }
}
watch([form, lines], () => { clearTimeout(timer); timer = setTimeout(recalc, 350) }, { deep: true })
onMounted(() => { if (!props.calculator && form.delivery_days) recalc() })

const save = async () => {
  saveError.value = ''
  saving.value = true
  try {
    const url = props.calculator
      ? route('company.price-calc.update', [props.company.id, props.calculator.id])
      : route('company.price-calc.store', props.company.id)
    await axios({ method: props.calculator ? 'put' : 'post', url, data: payload() })
    router.visit(route('company.price-calc.index', props.company.id))
  } catch (e) {
    const errs = e.response?.data?.errors
    saveError.value = e.response?.data?.message || (errs ? Object.values(errs)[0][0] : 'Could not save.')
  } finally {
    saving.value = false
  }
}

// ── Excel: what is on the screen right now (the server builds the file) ──
const downloading = ref(false)
const downloadExcel = async () => {
  saveError.value = ''
  downloading.value = true
  try {
    const res = await axios.post(route('company.price-calc.export-draft', props.company.id), payload(), { responseType: 'blob' })
    const cd = res.headers?.['content-disposition'] ?? ''
    const m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd)
    const name = m ? decodeURIComponent(m[1]) : 'PriceCalc.xlsx'
    const url = URL.createObjectURL(res.data)
    const a = document.createElement('a')
    a.href = url; a.download = name
    document.body.appendChild(a); a.click(); a.remove()
    URL.revokeObjectURL(url)
  } catch (e) {
    let msg = 'Could not prepare the Excel file.'
    try {
      const text = await e.response?.data?.text?.()
      if (text) msg = JSON.parse(text).message || msg
    } catch (_) { /* keep the plain message */ }
    saveError.value = msg
  } finally {
    downloading.value = false
  }
}

const fmt = (n) => Number(n ?? 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
</script>

<style scoped>
/* Same look as the dashboard cards: coloured top bar, soft tint, rounded, light shadow.
   Everything reads the theme variables, so dark and light both follow the app. */
.pc-card {
  --pc: var(--fv-gold, #BA7517);
  position: relative; overflow: hidden;
  border: 1px solid var(--fv-border, #1B3558);
  border-radius: 14px; padding: 1.1rem 1.25rem 1rem;
  background: linear-gradient(180deg, color-mix(in srgb, var(--pc) 9%, transparent), var(--fv-bg-card, #112240) 55%);
  box-shadow: var(--fv-shadow, none);
}
.pc-card::before { content: ''; position: absolute; left: 0; right: 0; top: 0; height: 4px; background: var(--pc); }
.pc-service { --pc: #2563EB; }
.pc-manpower { --pc: #2563EB; }
.pc-other_variable { --pc: #7C3AED; }
.pc-freelancer { --pc: #0891B2; }
.pc-other_direct { --pc: #F59E0B; }
.pc-sales_marketing { --pc: #16A34A; }
.pc-general { --pc: #64748B; }
.pc-targets { --pc: #BA7517; }
.pc-result { --pc: #BA7517; }
.pc-card + .pc-card { margin-top: 0; }

.pc-title { font-size: 0.95rem; font-weight: 700; color: var(--fv-text-primary, #F1F5F9); }
.pc-sub { font-size: 0.72rem; color: var(--fv-text-label, #6B96B8); }
.pc-total { font-size: 1.05rem; font-weight: 700; color: var(--fv-gold, #BA7517); }
.pc-icon {
  width: 2.25rem; height: 2.25rem; border-radius: 0.6rem; display: flex; align-items: center; justify-content: center;
  background: color-mix(in srgb, var(--pc) 14%, transparent);
  border: 1px solid color-mix(in srgb, var(--pc) 32%, transparent);
}
.pc-empty { font-size: 0.78rem; color: var(--fv-text-label, #6B96B8); padding: 0.25rem 0 0.5rem; }
.pc-colhead { font-size: 0.68rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--fv-text-label, #6B96B8); }
.pc-hint {
  font-size: 0.8rem; color: var(--fv-text-label, #6B96B8);
  border: 1px dashed var(--fv-border, #1B3558); border-radius: 10px; padding: 0.6rem 0.9rem;
}
.pc-hint b { color: var(--fv-text-primary, #F1F5F9); }
</style>
