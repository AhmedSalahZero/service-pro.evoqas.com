<template>
  <Head :title="`P&L Mapping — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background-color: var(--fv-bg); color: var(--fv-text-primary);">

      <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
      <div style="background-color: var(--fv-bg-header); border-bottom: 1px solid var(--fv-border);">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

          <!-- Back link -->
          <Link :href="`/companies/${company.id}`"
            class="flex items-center gap-2 text-sm font-medium transition-colors mb-4 w-fit"
            style="color: var(--fv-text-muted);">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to {{ company.name }}
          </Link>

          <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--fv-gold);">
                {{ company.name }} · Profitability
              </p>
              <h1 class="text-xl font-bold" style="color: var(--fv-text-primary);">P&amp;L Category Mapping</h1>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">
                Assign each expense category to its P&amp;L line. Done once, reused everywhere.
              </p>
            </div>

            <div class="flex items-center gap-3">
              <!-- Back to Dashboard -->
              <Link :href="`/companies/${company.id}/profitability`"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2.5 rounded-xl transition-all fv-btn-secondary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
                Back to Dashboard
              </Link>

              <!-- Save -->
              <button @click="saveAll" :disabled="saving"
                class="flex items-center gap-2 text-sm font-semibold px-6 py-2.5 rounded-xl transition-all disabled:opacity-50"
                style="background: var(--zv-green, #10b981); color: #fff;"
                onmouseover="this.style.background='#0f9c6f'"
                onmouseout="this.style.background='var(--zv-green, #10b981)'">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                {{ saving ? 'Saving...' : 'Save Mappings' }}
              </button>
            </div>
          </div>
        </div>
      </div>
      <!-- ── END HEADER ─────────────────────────────────────────── -->

      <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Success flash -->
        <div v-if="saved" class="rounded-xl px-5 py-3 flex items-center gap-3"
          style="background: var(--fv-gold-dim); border: 1px solid var(--fv-gold-border);">
          <svg class="w-5 h-5 flex-shrink-0" style="color: var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          <p class="text-sm font-medium" style="color: var(--fv-gold);">Mappings saved successfully!</p>
        </div>

        <!-- Info box -->
        <div class="fv-card p-5">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color: var(--fv-text-label);">How the P&amp;L waterfall is built</p>
          <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
            <div v-for="(label, key) in plLines" :key="key"
              class="flex items-center gap-2.5 rounded-2xl px-4 py-3"
              style="background: var(--fv-bg-hover);">
              <span class="w-3 h-3 rounded-full flex-shrink-0" :style="`background:${lineColor(key)}`"></span>
              <div>
                <p class="text-xs font-semibold" style="color: var(--fv-text-primary);">{{ lineShort(key) }}</p>
                <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">{{ label }}</p>
              </div>
            </div>
          </div>
          <div class="mt-5 text-xs leading-relaxed" style="color: var(--fv-text-muted);">
            <strong style="color: var(--fv-text-primary);">Formula:</strong>
            Revenue − COGS = <span style="color: var(--zv-green, #10b981);">Gross Profit</span> →
            − OpEx − Other = <span style="color: var(--fv-blue);">EBITDA</span> →
            − D&amp;A = <span style="color: #8b5cf6;">EBIT</span> →
            − Interest = <span style="color: #f59e0b;">EBT</span> →
            − Tax = <span style="color: #22d3ee;">Net Profit</span>
          </div>
        </div>

        <!-- Bulk actions -->
        <div class="flex items-center gap-3 flex-wrap">
          <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-label);">Bulk assign:</p>
          <button v-for="(label, key) in plLines" :key="key"
            @click="assignAll(key)"
            class="text-xs font-medium px-4 py-2 rounded-2xl border transition-all"
            :style="`border-color: ${lineColor(key)}30; color: ${lineColor(key)}; background: ${lineColor(key)}10`">
            All → {{ lineShort(key) }}
          </button>
        </div>

        <!-- Category table -->
        <div class="fv-card overflow-hidden">
          <div class="px-6 py-4 border-b flex items-center justify-between" style="border-color: var(--fv-border);">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-label);">
              {{ categories.length }} Expense Categories
            </p>
            <p class="text-xs" style="color: var(--fv-text-muted);">{{ unmappedCount }} unmapped</p>
          </div>

          <div class="divide-y" style="border-color: var(--fv-border);">
            <div v-for="cat in categories" :key="cat"
              class="flex items-center justify-between px-6 py-4 hover:bg-[var(--fv-bg-hover)] transition-colors group">

              <!-- Category name -->
              <div class="flex items-center gap-3 min-w-0 flex-1">
                <span class="w-2.5 h-2.5 rounded-full flex-shrink-0"
                  :style="`background:${localMappings[cat] ? lineColor(localMappings[cat]) : '#6b7280'}`"></span>
                <span class="font-medium text-sm truncate" style="color: var(--fv-text-primary);">{{ cat }}</span>
              </div>

              <!-- P&amp;L line selector pills -->
              <div class="flex items-center gap-1 flex-wrap justify-end ml-6">
                <button v-for="(label, key) in plLines" :key="key"
                  @click="localMappings[cat] = key"
                  class="text-xs px-4 py-1.5 rounded-3xl border font-medium whitespace-nowrap transition-all"
                  :class="localMappings[cat] === key
                    ? 'text-white border-transparent'
                    : 'hover:border-[var(--fv-border)] hover:text-[var(--fv-text-primary)]'"
                  :style="localMappings[cat] === key
                    ? `background:${lineColor(key)}; border-color:${lineColor(key)}`
                    : `border-color: var(--fv-border); color: var(--fv-text-muted);`">
                  {{ lineShort(key) }}
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Bottom save -->
        <div class="flex justify-end pt-2">
          <button @click="saveAll" :disabled="saving"
            class="flex items-center gap-2 text-sm font-semibold px-8 py-3 rounded-2xl transition-all disabled:opacity-50"
            style="background: var(--zv-green, #10b981); color: #fff;"
            onmouseover="this.style.background='#0f9c6f'"
            onmouseout="this.style.background='var(--zv-green, #10b981)'">
            <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            </svg>
            {{ saving ? 'Saving...' : 'Save All Mappings' }}
          </button>
        </div>

      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:    Object,
  categories: Array,
  mappings:   Object,
  plLines:    Object,
})

const saving = ref(false)
const saved  = ref(false)

// Local copy of mappings
const localMappings = reactive({ ...props.mappings })

const unmappedCount = computed(() =>
  props.categories.filter(c => !localMappings[c]).length
)

const LINE_COLORS = {
  cogs:     '#ef4444',
  opex:     '#f59e0b',
  da:       '#8b5cf6',
  interest: '#3b82f6',
  tax:      '#06b6d4',
  other:    '#6b7280',
}

const LINE_SHORT = {
  cogs:     'COGS',
  opex:     'OpEx',
  da:       'D&A',
  interest: 'Interest',
  tax:      'Tax',
  other:    'Other',
}

function lineColor(key) { return LINE_COLORS[key] ?? '#6b7280' }
function lineShort(key) { return LINE_SHORT[key]  ?? key }

function assignAll(plLine) {
  props.categories.forEach(cat => { localMappings[cat] = plLine })
}

async function saveAll() {
  saving.value = true
  saved.value  = false
  try {
    await axios.post(`/companies/${props.company.id}/profitability/mapping`, {
      mappings: { ...localMappings }
    })
    saved.value = true
    setTimeout(() => { saved.value = false }, 3000)
  } catch (e) {
    console.error(e)
  } finally {
    saving.value = false
  }
}
</script>
