<template>
  <Head :title="`Field Mapping — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background-color: var(--fv-bg); color: var(--fv-text-primary);">

      <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
      <div style="background-color: var(--fv-bg-header); border-bottom: 1px solid var(--fv-border);">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex items-center justify-between gap-4 flex-wrap">

            <!-- Title + Breadcrumb -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--fv-gold);">
                {{ company.name }} · Contract Analysis
              </p>
              <h1 class="text-xl font-bold" style="color: var(--fv-text-primary);">
                Field Mapping
              </h1>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">
                Select the columns that match your company's contract data structure
              </p>
            </div>

            <!-- Step Indicators -->
            <div class="hidden md:flex items-center gap-2">

              <!-- Step 1 — active -->
              <div class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-full"
                style="background: var(--fv-blue-dim); border: 1px solid var(--fv-blue-border); color: var(--zv-cyan, #48C4D8);">
                <span class="w-4 h-4 rounded-full flex items-center justify-center text-xs font-bold"
                  style="background: var(--fv-blue); color: #fff;">1</span>
                Field Mapping
              </div>

              <div class="w-6 h-px" style="background-color: var(--fv-border);"></div>

              <!-- Step 2 -->
              <div class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-full"
                style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border); color: var(--fv-text-muted);">
                <span class="w-4 h-4 rounded-full flex items-center justify-center text-xs"
                  style="background-color: var(--fv-border); color: var(--fv-text-muted);">2</span>
                Upload Data
              </div>

              <div class="w-6 h-px" style="background-color: var(--fv-border);"></div>

              <!-- Step 3 -->
              <div class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-full"
                style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border); color: var(--fv-text-muted);">
                <span class="w-4 h-4 rounded-full flex items-center justify-center text-xs"
                  style="background-color: var(--fv-border); color: var(--fv-text-muted);">3</span>
                Reports
              </div>

            </div>
          </div>
        </div>
      </div>
      <!-- ── END HEADER ─────────────────────────────────────────── -->

      <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Flash -->
        <div v-if="$page.props.flash?.success"
          class="px-4 py-3 rounded-lg text-sm"
          style="background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.25); color: var(--zv-green, #34d399);">
          {{ $page.props.flash.success }}
        </div>

        <!-- ── INFO CARD ─────────────────────────────────────────── -->
        <div class="rounded-xl p-4 flex items-start gap-3"
          style="background: var(--fv-gold-dim); border: 1px solid var(--fv-gold-border);">
          <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"
            style="color: var(--fv-gold);">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <div class="text-sm">
            <p class="font-semibold mb-1" style="color: var(--zv-amber, #FAC775);">How it works</p>
            <p style="color: var(--fv-text-label);">
              Select the fields your company uses. Then download the Excel template — it will contain only those columns.
              Fill it with your contract data and upload it back.
            </p>
          </div>
        </div>
        <!-- ── END INFO CARD ──────────────────────────────────────── -->

        <!-- ── FIELD SELECTION CARD ──────────────────────────────── -->
        <div class="rounded-xl p-6" style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border);">

          <!-- Header row -->
          <div class="flex items-center justify-between mb-6">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-muted);">
              Available Fields
              <span class="ml-2 text-xs font-bold px-2 py-0.5 rounded-full"
                style="background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8); border: 1px solid var(--fv-blue-border);">
                {{ activeCount }} selected
              </span>
            </p>
            <div class="flex items-center gap-3">
              <button type="button" @click="selectAll"
                class="text-xs font-semibold transition-colors"
                style="color: var(--zv-cyan, #48C4D8);"
                onmouseover="this.style.color='var(--zv-amber, #FAC775)'" onmouseout="this.style.color='var(--zv-cyan, #48C4D8)'">
                Select All
              </button>
              <span style="color: var(--fv-border);">|</span>
              <button type="button" @click="deselectAll"
                class="text-xs font-semibold transition-colors"
                style="color: var(--fv-text-muted);"
                onmouseover="this.style.color='var(--fv-text-primary)'" onmouseout="this.style.color='var(--fv-text-muted)'">
                Deselect All
              </button>
            </div>
          </div>

          <!-- Fields grid — flat, no groups -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
            <div
              v-for="field in localFields"
              :key="field.key"
              @click="toggleField(field.key)"
              class="flex items-center gap-3 px-4 py-3 rounded-lg cursor-pointer transition-all"
              :style="field.is_active
                ? 'border: 1px solid var(--fv-blue-border); background: var(--fv-blue-dim); color: var(--fv-text-primary);'
                : 'border: 1px solid var(--fv-border); background: transparent; color: var(--fv-text-muted);'"
            >

              <!-- Checkbox -->
              <div
                class="w-5 h-5 rounded flex items-center justify-center flex-shrink-0 transition-colors"
                :style="field.is_active
                  ? 'background: var(--fv-blue); border: 2px solid var(--fv-blue);'
                  : 'background: transparent; border: 2px solid var(--fv-border);'"
              >
                <svg v-if="field.is_active" class="w-3 h-3" fill="none" stroke="white" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                </svg>
              </div>

              <!-- Field label -->
              <span class="text-sm font-medium flex-1">{{ field.label }}</span>

              <!-- Key badge -->
              <span v-if="isKeyField(field.key)" class="fv-tag-gold ml-auto">
                Key
              </span>

            </div>
          </div>
        </div>
        <!-- ── END FIELD SELECTION CARD ──────────────────────────── -->

        <!-- ── ACTION BUTTONS ────────────────────────────────────── -->
        <div class="flex flex-col sm:flex-row items-center gap-3">

          <!-- Save Mapping -->
          <button
            @click="saveMapping"
            :disabled="saving"
            class="w-full sm:w-auto flex items-center justify-center gap-2 text-sm font-semibold px-8 py-3 rounded-lg transition-all"
            style="background: var(--fv-blue); color: #fff; border: 1px solid transparent;"
            onmouseover="this.style.background='var(--fv-blue-hover)'"
            onmouseout="this.style.background='var(--fv-blue)'"
          >
            <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            </svg>
            {{ saving ? 'Saving...' : 'Save Field Mapping' }}
          </button>

          <!-- Download Template -->
          <a
            :href="route('company.contracts.template', { company: company.id })"
            class="w-full sm:w-auto flex items-center justify-center gap-2 text-sm font-semibold px-8 py-3 rounded-lg transition-all fv-btn-gold"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
            </svg>
            Download Excel Template
          </a>

          <!-- Next: Upload Data -->
          <Link
            :href="route('company.contracts.upload-page', { company: company.id })"
            class="w-full sm:w-auto flex items-center justify-center gap-2 text-sm font-semibold px-8 py-3 rounded-lg transition-all fv-btn-secondary"
          >
            Next: Upload Data
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
            </svg>
          </Link>

        </div>
        <!-- ── END ACTION BUTTONS ─────────────────────────────────── -->

      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company: Object,
  fields:  { type: Array, default: () => [] },
})

const localFields = ref(props.fields.map(f => ({ ...f })))
const saving      = ref(false)

const activeCount = computed(() => localFields.value.filter(f => f.is_active).length)

// Key fields for Contract Analysis
const KEY_FIELDS = [
  'contract_start_date', 'value', 'value_main_currency',
  'customer_name', 'contract_status', 'service_category',
]

function isKeyField(key) { return KEY_FIELDS.includes(key) }

function toggleField(key) {
  const f = localFields.value.find(f => f.key === key)
  if (f) f.is_active = !f.is_active
}

function selectAll()   { localFields.value.forEach(f => f.is_active = true) }
function deselectAll() { localFields.value.forEach(f => f.is_active = false) }

const form = useForm({})

function saveMapping() {
  saving.value = true
  form.transform(() => ({
    fields: localFields.value.map(f => ({ key: f.key, active: f.is_active }))
  })).post(route('company.contracts.save-field-mapping', { company: props.company.id }), {
    onFinish: () => { saving.value = false },
  })
}
</script>