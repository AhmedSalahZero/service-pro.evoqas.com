<template>
  <AuthenticatedLayout :title="'Portfolio Credit Rating'">
    <div class="min-h-screen bg-[#0B1120] text-white px-6 py-8 max-w-7xl mx-auto">

      <!-- ── Page Header ─────────────────────────────────────────────────── -->
      <div class="flex items-center justify-between mb-8">
        <div>
          <h1 class="text-2xl font-bold text-white">Portfolio Credit Rating</h1>
          <p class="text-slate-400 text-sm mt-1">Assess your actual lending portfolio risk — independent of any study</p>
        </div>
        <button
          v-if="savedSessions.length"
          @click="showHistory = !showHistory"
          class="flex items-center gap-2 px-4 py-2 rounded-lg border border-slate-600 text-slate-300 hover:border-blue-500 hover:text-blue-400 transition text-sm"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          History ({{ savedSessions.length }})
        </button>
      </div>

      <!-- ── History Panel ───────────────────────────────────────────────── -->
      <div v-if="showHistory" class="mb-8 bg-[#111827] rounded-xl border border-slate-700 p-6">
        <div class="flex items-center justify-between mb-4">
          <h2 class="text-lg font-semibold text-white">Saved Sessions</h2>
          <div v-if="compareMode" class="flex items-center gap-3">
            <span class="text-xs text-slate-400">Select 2 sessions to compare</span>
            <button @click="exitCompare" class="text-xs text-red-400 hover:text-red-300">Cancel</button>
          </div>
          <button v-else @click="compareMode = true" class="text-xs text-blue-400 hover:text-blue-300">Compare two sessions</button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div
            v-for="session in savedSessions" :key="session.id"
            class="rounded-lg border p-4 cursor-pointer transition"
            :class="compareSelected.includes(session.id)
              ? 'border-blue-500 bg-blue-500/10'
              : 'border-slate-700 bg-[#0B1120] hover:border-slate-500'"
            @click="compareMode ? toggleCompare(session.id) : loadSession(session)"
          >
            <div class="flex items-start justify-between">
              <div>
                <p class="font-medium text-white text-sm">{{ session.session_name }}</p>
                <p class="text-xs text-slate-400 mt-1">{{ session.created_at }}</p>
                <p class="text-xs text-slate-500 mt-0.5">{{ session.model_type === 'ifrs9' ? 'IFRS 9 Staging' : 'NPL Scorecard' }}</p>
              </div>
              <div class="text-right">
                <span class="text-lg font-bold" :class="ratingColor(session.overall_rating)">{{ session.overall_rating }}</span>
                <p class="text-xs text-slate-400">{{ session.overall_ecl.toFixed(2) }}% ECL</p>
              </div>
            </div>
            <div class="flex gap-2 mt-3">
              <button @click.stop="loadSession(session)" class="text-xs text-blue-400 hover:text-blue-300">Load & Edit</button>
              <a :href="route('company.credit-rating.export', { company: company.id, session: session.id })" @click.stop class="text-xs text-emerald-400 hover:text-emerald-300">Export XLSX</a>
              <button @click.stop="deleteSession(session.id)" class="text-xs text-red-400 hover:text-red-300 ml-auto">Delete</button>
            </div>
          </div>
        </div>

        <!-- Compare view -->
        <div v-if="compareMode && compareSelected.length === 2" class="mt-6 border-t border-slate-700 pt-6">
          <ComparePanel :sessions="compareSessionObjects" :ratingColor="ratingColor" />
        </div>
      </div>

      <!-- ── Step 1: Model Selection ─────────────────────────────────────── -->
      <div class="bg-[#111827] rounded-xl border border-slate-700 p-6 mb-6">
        <h2 class="text-base font-semibold text-white mb-4">Step 1 — Select Rating Model</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <button
            @click="modelType = 'ifrs9'"
            class="rounded-xl border-2 p-5 text-left transition"
            :class="modelType === 'ifrs9' ? 'border-blue-500 bg-blue-500/10' : 'border-slate-700 hover:border-slate-500'"
          >
            <p class="font-semibold text-white">IFRS 9 Staging</p>
            <p class="text-slate-400 text-sm mt-1">Classify each stream's portfolio into Stage 1 / 2 / 3 buckets with individual ECL rates. Produces a precise blended ECL %.</p>
            <div class="flex gap-2 mt-3 text-xs">
              <span class="bg-green-900/50 text-green-400 px-2 py-0.5 rounded">Quantitative</span>
              <span class="bg-blue-900/50 text-blue-400 px-2 py-0.5 rounded">IFRS compliant</span>
            </div>
          </button>
          <button
            @click="modelType = 'npl'"
            class="rounded-xl border-2 p-5 text-left transition"
            :class="modelType === 'npl' ? 'border-indigo-500 bg-indigo-500/10' : 'border-slate-700 hover:border-slate-500'"
          >
            <p class="font-semibold text-white">NPL Scorecard</p>
            <p class="text-slate-400 text-sm mt-1">Score your portfolio across 6 risk indicators. Weighted score maps to a rating grade and suggested ECL range.</p>
            <div class="flex gap-2 mt-3 text-xs">
              <span class="bg-purple-900/50 text-purple-400 px-2 py-0.5 rounded">Qualitative + Quantitative</span>
              <span class="bg-yellow-900/50 text-yellow-400 px-2 py-0.5 rounded">Advisory</span>
            </div>
          </button>
        </div>
      </div>

      <!-- ── Step 2: Stream Inputs ───────────────────────────────────────── -->
      <div v-if="modelType" class="bg-[#111827] rounded-xl border border-slate-700 p-6 mb-6">
        <h2 class="text-base font-semibold text-white mb-4">
          Step 2 — Enter Portfolio Data per Stream
          <span class="text-slate-400 font-normal text-sm ml-2">({{ activeStreams.length }} active streams)</span>
        </h2>

        <div v-for="stream in activeStreams" :key="stream.key" class="mb-4">
          <!-- Accordion header -->
          <button
            @click="toggleStream(stream.key)"
            class="w-full flex items-center justify-between px-4 py-3 rounded-lg border transition"
            :class="openStreams.includes(stream.key) ? 'border-blue-500/50 bg-blue-500/5' : 'border-slate-700 hover:border-slate-500'"
          >
            <div class="flex items-center gap-3">
              <span class="text-sm font-medium text-white">{{ stream.label }}</span>
              <span v-if="streamHasData(stream.key)" class="text-xs bg-emerald-900/50 text-emerald-400 px-2 py-0.5 rounded">Data entered</span>
            </div>
            <svg class="w-4 h-4 text-slate-400 transition-transform" :class="openStreams.includes(stream.key) ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
          </button>

          <!-- IFRS 9 inputs -->
          <div v-if="openStreams.includes(stream.key) && modelType === 'ifrs9'" class="mt-2 p-5 rounded-lg border border-slate-700 bg-[#0B1120]">
            <div class="mb-4">
              <label class="text-xs text-slate-400 uppercase tracking-wide">Total Portfolio Balance (EGP)</label>
              <input type="number" v-model.number="inputs[stream.key].total_portfolio" class="input-field mt-1" placeholder="0.00" />
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div v-for="stage in ifrs9Stages" :key="stage.key" class="p-4 rounded-lg border border-slate-700">
                <p class="text-xs font-semibold mb-3" :class="stage.color">{{ stage.label }}</p>
                <label class="text-xs text-slate-400">Balance (EGP)</label>
                <input type="number" v-model.number="inputs[stream.key][stage.key + '_balance']" class="input-field mt-1 mb-3" placeholder="0.00" />
                <label class="text-xs text-slate-400">ECL Rate (%)</label>
                <input type="number" v-model.number="inputs[stream.key][stage.key + '_ecl_rate']" class="input-field mt-1" placeholder="0.00" step="0.01" />
              </div>
            </div>
            <!-- Stage distribution bar -->
            <div v-if="inputs[stream.key].total_portfolio > 0" class="mt-4">
              <p class="text-xs text-slate-400 mb-2">Stage Distribution</p>
              <div class="flex rounded-full overflow-hidden h-3">
                <div class="bg-emerald-500 transition-all" :style="{ width: stagePct(stream.key, 'stage1') + '%' }"></div>
                <div class="bg-yellow-500 transition-all" :style="{ width: stagePct(stream.key, 'stage2') + '%' }"></div>
                <div class="bg-red-500 transition-all" :style="{ width: stagePct(stream.key, 'stage3') + '%' }"></div>
              </div>
              <div class="flex gap-4 mt-1.5 text-xs text-slate-400">
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500 inline-block"></span>S1: {{ stagePct(stream.key, 'stage1').toFixed(1) }}%</span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-yellow-500 inline-block"></span>S2: {{ stagePct(stream.key, 'stage2').toFixed(1) }}%</span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-red-500 inline-block"></span>S3: {{ stagePct(stream.key, 'stage3').toFixed(1) }}%</span>
              </div>
            </div>
          </div>

          <!-- NPL Scorecard inputs -->
          <div v-if="openStreams.includes(stream.key) && modelType === 'npl'" class="mt-2 p-5 rounded-lg border border-slate-700 bg-[#0B1120]">
            <div class="mb-4">
              <label class="text-xs text-slate-400 uppercase tracking-wide">Total Portfolio Balance (EGP) — for weighting only</label>
              <input type="number" v-model.number="inputs[stream.key].total_portfolio" class="input-field mt-1" placeholder="0.00" />
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div v-for="ind in nplIndicators" :key="ind.key" class="p-4 rounded-lg border border-slate-700">
                <div class="flex items-start justify-between mb-2">
                  <div>
                    <p class="text-xs font-semibold text-white">{{ ind.label }}</p>
                    <p class="text-xs text-slate-500">Weight: {{ (ind.weight * 100).toFixed(0) }}%</p>
                  </div>
                  <span class="text-lg font-bold" :class="scoreColor(inputs[stream.key][ind.key] || 1)">
                    {{ inputs[stream.key][ind.key] || 1 }}
                  </span>
                </div>
                <input
                  type="range" min="1" max="5" step="1"
                  v-model.number="inputs[stream.key][ind.key]"
                  class="w-full accent-blue-500"
                />
                <div class="flex justify-between text-xs text-slate-500 mt-1">
                  <span>{{ ind.low }}</span>
                  <span>{{ ind.high }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ── Action Buttons ─────────────────────────────────────────────── -->
      <div v-if="modelType && activeStreams.length" class="flex flex-wrap gap-3 mb-6">
        <button
          @click="runCalculation"
          :disabled="calculating"
          class="flex items-center gap-2 px-6 py-2.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-medium text-sm transition disabled:opacity-50"
        >
          <svg v-if="!calculating" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
          </svg>
          <svg v-else class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
          </svg>
          {{ calculating ? 'Calculating...' : 'Run Calculation' }}
        </button>

        <button
          @click="showSaveModal = true"
          :disabled="!results || calculating"
          class="flex items-center gap-2 px-6 py-2.5 rounded-lg border border-indigo-500 text-[#a5b4fc] hover:bg-indigo-500/10 font-medium text-sm transition disabled:opacity-50 bg-[#1e3a5f]"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/>
          </svg>
          Save Session
        </button>
      </div>

      <!-- ── Results ────────────────────────────────────────────────────── -->
      <div v-if="results">
        <!-- Overall card -->
        <div class="bg-[#111827] rounded-xl border-2 p-6 mb-6" :class="ratingBorder(results.overall_rating)">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-slate-400 text-sm">Overall Portfolio Rating</p>
              <p class="text-5xl font-black mt-1" :class="ratingColor(results.overall_rating)">{{ results.overall_rating }}</p>
              <p class="text-slate-400 text-sm mt-2">Blended ECL: <span class="text-white font-semibold">{{ results.overall_ecl.toFixed(2) }}%</span></p>
              <p class="text-slate-400 text-sm">Total Portfolio: <span class="text-white font-semibold">{{ formatNum(results.total_portfolio) }} EGP</span></p>
            </div>
            <div class="text-right">
              <p class="text-xs text-slate-500 uppercase tracking-wide mb-2">Model Used</p>
              <span class="px-3 py-1.5 rounded-lg text-sm font-medium" :class="modelType === 'ifrs9' ? 'bg-emerald-900/50 text-emerald-400' : 'bg-purple-900/50 text-purple-400'">
                {{ modelType === 'ifrs9' ? 'IFRS 9 Staging' : 'NPL Scorecard' }}
              </span>
            </div>
          </div>
        </div>

        <!-- Per-stream result cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
          <div v-for="stream in results.streams" :key="stream.stream_key" class="bg-[#111827] rounded-xl border border-slate-700 p-5">
            <div class="flex items-start justify-between mb-3">
              <p class="text-sm font-semibold text-white">{{ stream.stream_label }}</p>
              <span class="text-2xl font-black" :class="ratingColor(stream.rating)">{{ stream.rating }}</span>
            </div>
            <div class="space-y-1.5 text-sm">
              <div class="flex justify-between">
                <span class="text-slate-400">Portfolio Balance</span>
                <span class="text-white">{{ formatNum(stream.portfolio_balance) }}</span>
              </div>
              <div class="flex justify-between">
                <span class="text-slate-400">Weighted ECL</span>
                <span class="font-semibold" :class="ratingColor(stream.rating)">{{ stream.weighted_ecl.toFixed(2) }}%</span>
              </div>
              <div class="flex justify-between">
                <span class="text-slate-400">ECL Range</span>
                <span class="text-slate-300">{{ stream.suggested_ecl_min }}% – {{ stream.suggested_ecl_max }}%</span>
              </div>
            </div>
            <!-- IFRS9 stage bar -->
            <div v-if="modelType === 'ifrs9' && stream.inputs.total_portfolio > 0" class="mt-3">
              <div class="flex rounded-full overflow-hidden h-2">
                <div class="bg-emerald-500" :style="{ width: stagePct(stream.stream_key, 'stage1') + '%' }"></div>
                <div class="bg-yellow-500" :style="{ width: stagePct(stream.stream_key, 'stage2') + '%' }"></div>
                <div class="bg-red-500"    :style="{ width: stagePct(stream.stream_key, 'stage3') + '%' }"></div>
              </div>
            </div>
            <!-- NPL score bar -->
            <div v-if="modelType === 'npl'" class="mt-3">
              <div class="flex justify-between text-xs text-slate-500 mb-1">
                <span>Risk Score</span>
                <span>{{ stream.weighted_score ? stream.weighted_score.toFixed(2) : '—' }} / 5.00</span>
              </div>
              <div class="w-full bg-slate-700 rounded-full h-2">
                <div class="h-2 rounded-full transition-all" :class="ratingBgColor(stream.rating)"
                  :style="{ width: ((stream.weighted_score || 0) / 5 * 100) + '%' }"></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Rating scale legend -->
        <div class="bg-[#111827] rounded-xl border border-slate-700 p-5">
          <p class="text-xs text-slate-400 uppercase tracking-wide mb-3">Rating Scale Reference</p>
          <div class="flex flex-wrap gap-2">
            <div v-for="band in ratingBands" :key="band.rating" class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-[#0B1120] border border-slate-700 text-xs">
              <span class="font-bold" :class="ratingColor(band.rating)">{{ band.rating }}</span>
              <span class="text-slate-400">{{ band.ecl_range }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- ── Save Modal ─────────────────────────────────────────────────── -->
      <div v-if="showSaveModal" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4">
        <div class="bg-[#111827] rounded-xl border border-slate-700 p-6 w-full max-w-md">
          <h3 class="text-lg font-semibold text-white mb-4">Save Session</h3>
          <label class="text-sm text-slate-400 block mb-1">Session Name</label>
          <input
            v-model="sessionName"
            type="text"
            placeholder="e.g. Q1 2025 Actual Review"
            class="input-field w-full mb-4"
            @keyup.enter="saveSession"
          />
          <div class="flex gap-3">
            <button @click="saveSession" :disabled="saving || !sessionName.trim()"
              class="flex-1 py-2 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-sm font-medium transition disabled:opacity-50">
              {{ saving ? 'Saving...' : 'Save' }}
            </button>
            <button @click="showSaveModal = false" class="flex-1 py-2 rounded-lg border border-slate-600 text-slate-300 hover:border-slate-400 text-sm transition">
              Cancel
            </button>
          </div>
        </div>
      </div>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

// ── Props ────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:      { type: Object, required: true },
  activeStreams: { type: Array,  default: () => [] },
  sessions:     { type: Array,  default: () => [] },
  eclToRating:  { type: Array,  default: () => [] },
  nplWeights:   { type: Object, default: () => ({}) },
})

// ── State ────────────────────────────────────────────────────────────────────
const modelType    = ref(null)
const openStreams   = ref([])
const results      = ref(null)
const calculating  = ref(false)
const saving       = ref(false)
const showSaveModal = ref(false)
const sessionName  = ref('')
const showHistory  = ref(false)
const compareMode  = ref(false)
const compareSelected = ref([])
const savedSessions = ref([...props.sessions])

// Reactive input store keyed by stream key
const inputs = reactive({})
props.activeStreams.forEach(s => {
  inputs[s.key] = { total_portfolio: null }
})

// ── Static config ─────────────────────────────────────────────────────────────
const ifrs9Stages = [
  { key: 'stage1', label: 'Stage 1 — Performing (0–29 DPD)',    color: 'text-emerald-400' },
  { key: 'stage2', label: 'Stage 2 — Watch List (30–89 DPD)',   color: 'text-yellow-400'  },
  { key: 'stage3', label: 'Stage 3 — Non-Performing (90+ DPD)', color: 'text-red-400'     },
]

const nplIndicators = [
  { key: 'npl_ratio',            label: 'NPL Ratio',              weight: 0.30, low: 'Low (<2%)',        high: 'High (>15%)'       },
  { key: 'days_past_due',        label: 'Days Past Due Dist.',    weight: 0.20, low: 'Mostly current',   high: 'Mostly 90+ DPD'    },
  { key: 'collateral_coverage',  label: 'Collateral Coverage',    weight: 0.15, low: 'Fully secured',    high: 'Unsecured'         },
  { key: 'client_concentration', label: 'Client Concentration',   weight: 0.15, low: 'Diversified',      high: 'Top 3 > 60%'       },
  { key: 'portfolio_vintage',    label: 'Portfolio Vintage',      weight: 0.10, low: '>3yr seasoned',    high: '<6mo new book'     },
  { key: 'sector_concentration', label: 'Sector Concentration',   weight: 0.10, low: 'Multi-sector',     high: 'Single sector'     },
]

const ratingBands = [
  { rating: 'AAA', ecl_range: '0–1%'   },
  { rating: 'AA',  ecl_range: '1–2%'   },
  { rating: 'A',   ecl_range: '2–4%'   },
  { rating: 'BBB', ecl_range: '4–6%'   },
  { rating: 'BB',  ecl_range: '6–10%'  },
  { rating: 'B',   ecl_range: '10–15%' },
  { rating: 'CCC', ecl_range: '15–25%' },
  { rating: 'D',   ecl_range: '25%+'   },
]

// ── Helpers ───────────────────────────────────────────────────────────────────
const toggleStream = key => {
  openStreams.value.includes(key)
    ? (openStreams.value = openStreams.value.filter(k => k !== key))
    : openStreams.value.push(key)
}

const streamHasData = key => {
  const d = inputs[key]
  if (!d) return false
  if (modelType.value === 'ifrs9') return d.total_portfolio > 0
  return Object.values(d).some(v => v && v > 0)
}

const stagePct = (key, stage) => {
  const d = inputs[key]
  if (!d || !d.total_portfolio) return 0
  return Math.min(100, ((d[stage + '_balance'] || 0) / d.total_portfolio) * 100)
}

const formatNum = n => new Intl.NumberFormat('en-EG').format(Math.round(n || 0))

const ratingColor = r => {
  const m = { AAA: 'text-emerald-400', AA: 'text-emerald-300', A: 'text-green-400',
              BBB: 'text-blue-400', BB: 'text-yellow-400', B: 'text-orange-400',
              CCC: 'text-red-400', D: 'text-red-600' }
  return m[r] || 'text-slate-400'
}

const ratingBorder = r => {
  const m = { AAA: 'border-emerald-500', AA: 'border-emerald-400', A: 'border-green-500',
              BBB: 'border-blue-500', BB: 'border-yellow-500', B: 'border-orange-500',
              CCC: 'border-red-500', D: 'border-red-700' }
  return m[r] || 'border-slate-700'
}

const ratingBgColor = r => {
  const m = { AAA: 'bg-emerald-500', AA: 'bg-emerald-400', A: 'bg-green-500',
              BBB: 'bg-blue-500', BB: 'bg-yellow-500', B: 'bg-orange-500',
              CCC: 'bg-red-500', D: 'bg-red-700' }
  return m[r] || 'bg-slate-500'
}

const scoreColor = score => {
  if (score <= 2) return 'text-emerald-400'
  if (score <= 3) return 'text-yellow-400'
  if (score <= 4) return 'text-orange-400'
  return 'text-red-400'
}

// ── Calculation ───────────────────────────────────────────────────────────────
const buildPayload = () => ({
  model_type: modelType.value,
  streams: props.activeStreams.map(s => ({
    stream_key: s.key,
    inputs: { ...inputs[s.key] },
  })),
})

const runCalculation = async () => {
  calculating.value = true
  results.value = null
  try {
    const { data } = await axios.post(
      route('company.credit-rating.calculate', { company: props.company.id }),
      buildPayload()
    )
    results.value = data
  } catch (e) {
    console.error('Calculate error:', e.response?.data ?? e)
  } finally {
    calculating.value = false
  }
}

// ── Save ──────────────────────────────────────────────────────────────────────
const saveSession = async () => {
  if (!sessionName.value.trim()) return
  saving.value = true
  try {
    const { data } = await axios.post(
      route('company.credit-rating.save', { company: props.company.id }),
      { ...buildPayload(), session_name: sessionName.value.trim() }
    )
    savedSessions.value.unshift(data.session)
    showSaveModal.value = false
    sessionName.value = ''
    showHistory.value = true
  } catch (e) {
    console.error('Save error:', e.response?.data ?? e)
  } finally {
    saving.value = false
  }
}

// ── Load session ──────────────────────────────────────────────────────────────
const loadSession = session => {
  modelType.value = session.model_type
  session.streams.forEach(s => {
    if (inputs[s.stream_key]) {
      Object.assign(inputs[s.stream_key], s.inputs)
    }
  })
  showHistory.value = false
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

// ── Delete ────────────────────────────────────────────────────────────────────
const deleteSession = async id => {
  if (!confirm('Delete this session?')) return
  try {
    await axios.delete(
      route('company.credit-rating.destroy', { company: props.company.id, session: id })
    )
    savedSessions.value = savedSessions.value.filter(s => s.id !== id)
  } catch (e) {
    console.error('Delete error:', e.response?.data ?? e)
  }
}

// ── Compare ───────────────────────────────────────────────────────────────────
const toggleCompare = id => {
  if (compareSelected.value.includes(id)) {
    compareSelected.value = compareSelected.value.filter(i => i !== id)
  } else if (compareSelected.value.length < 2) {
    compareSelected.value.push(id)
  }
}

const exitCompare = () => {
  compareMode.value = false
  compareSelected.value = []
}

const compareSessionObjects = computed(() =>
  savedSessions.value.filter(s => compareSelected.value.includes(s.id))
)
</script>

<!-- ComparePanel as inline component -->
<script>
export default {
  components: {
    ComparePanel: {
      props: ['sessions', 'ratingColor'],
      template: `
        <div>
          <h3 class="text-sm font-semibold text-white mb-4">Side-by-Side Comparison</h3>
          <div class="grid grid-cols-2 gap-6">
            <div v-for="s in sessions" :key="s.id" class="space-y-3">
              <div class="p-4 rounded-lg bg-[#0B1120] border border-slate-700">
                <p class="font-semibold text-white">{{ s.session_name }}</p>
                <p class="text-xs text-slate-400">{{ s.created_at }} · {{ s.model_type === 'ifrs9' ? 'IFRS 9' : 'NPL' }}</p>
                <div class="flex items-center gap-3 mt-2">
                  <span class="text-3xl font-black" :class="ratingColor(s.overall_rating)">{{ s.overall_rating }}</span>
                  <div>
                    <p class="text-xs text-slate-400">Blended ECL</p>
                    <p class="text-white font-semibold">{{ s.overall_ecl.toFixed(2) }}%</p>
                  </div>
                </div>
              </div>
              <div v-for="stream in s.streams" :key="stream.stream_key" class="flex items-center justify-between px-4 py-2 rounded-lg bg-[#0B1120] border border-slate-700 text-sm">
                <span class="text-slate-300">{{ stream.stream_label }}</span>
                <div class="text-right">
                  <span class="font-bold mr-2" :class="ratingColor(stream.rating)">{{ stream.rating }}</span>
                  <span class="text-slate-400 text-xs">{{ stream.weighted_ecl.toFixed(2) }}%</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      `
    }
  }
}
</script>

<style scoped>
.input-field {
  @apply w-full bg-[#0B1120] border border-slate-600 rounded-lg px-3 py-2 text-white text-sm
         focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500/30
         placeholder-slate-600 transition;
}
</style>