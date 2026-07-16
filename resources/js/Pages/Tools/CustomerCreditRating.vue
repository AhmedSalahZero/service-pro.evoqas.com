<template>
  <AppLayout :title="'Customer Credit Rating — ' + company.name">
    <div class="min-h-screen" style="background-color: var(--fv-bg, #0B1120); color: var(--fv-text, #E2E8F0);">

      <!-- ── Page Header ─────────────────────────────────────────── -->
      <div class="px-6 py-5 flex items-center justify-between" style="border-bottom:1px solid var(--fv-border);">
        <div>
          <h1 class="text-xl font-semibold" style="color:var(--fv-text);">Customer Credit Rating</h1>
          <p class="text-sm mt-0.5" style="color:var(--fv-muted);">Assess customer creditworthiness before lending</p>
        </div>
        <div class="flex gap-2">
          <button @click="activeTab = 'assess'"
            :class="tabClass('assess')">New Assessment</button>
          <button @click="activeTab = 'history'"
            :class="tabClass('history')">
            History
            <span v-if="sessions.length" class="ml-1.5 text-xs px-1.5 py-0.5 rounded-full"
              style="background:rgba(59,130,246,0.15); color:#60a5fa;">
              {{ sessions.length }}
            </span>
          </button>
          <button @click="activeTab = 'compare'" :class="tabClass('compare')">Compare</button>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════ -->
      <!-- TAB: NEW ASSESSMENT                                        -->
      <!-- ══════════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'assess'" class="p-6 max-w-7xl mx-auto space-y-6">

        <!-- Step 1: Product Selection -->
        <div class="card">
          <div class="card-header">
            <span class="step-badge">1</span> Select Product
          </div>
          <div class="card-body">
            <div class="flex flex-wrap gap-2">
              <button
                v-for="pt in productTypes" :key="pt"
                @click="selectProduct(pt)"
                :class="['product-btn', selectedProduct === pt ? 'product-btn--active' : '']"
              >
                {{ formatProductLabel(pt) }}
              </button>
            </div>
          </div>
        </div>

        <template v-if="selectedProduct">

          <!-- Step 2: Scorecard -->
          <div class="card">
            <div class="card-header">
              <span class="step-badge">2</span> Scorecard
              <span class="ml-auto text-xs text-slate-400">Score each criterion from 1 (Very Poor) to 5 (Excellent)</span>
            </div>
            <div class="card-body space-y-4">

              <!-- Universal criteria -->
              <div>
                <div class="section-label">Universal Criteria</div>
                <div class="criteria-grid">
                  <div v-for="c in universalCriteria" :key="c.key" class="criterion-row">
                    <div class="criterion-info">
                      <div class="criterion-label">{{ c.label }}</div>
                      <div class="criterion-desc">{{ c.description }}</div>
                    </div>
                    <div class="criterion-right">
                      <div class="weight-badge">
                        {{ fmt(getWeight(c.key)) }}%
                      </div>
                      <div class="score-buttons">
                        <button v-for="s in [1,2,3,4,5]" :key="s"
                          @click="setScore(c.key, s)"
                          :class="['score-btn', scoreFor(c.key) === s ? scoreClass(s) : 'score-btn--empty']">
                          {{ s }}
                        </button>
                      </div>
                    </div>
                    <textarea
                      v-model="criterionNotes[c.key]"
                      placeholder="Optional notes…"
                      class="criterion-notes"
                      rows="1"
                    />
                  </div>
                </div>
              </div>

              <!-- Product-specific criteria -->
              <div>
                <div class="section-label">{{ formatProductLabel(selectedProduct) }} — Specific Criteria</div>
                <div class="criteria-grid">
                  <div v-for="c in currentProductCriteria" :key="c.key" class="criterion-row">
                    <div class="criterion-info">
                      <div class="criterion-label">{{ c.label }}</div>
                      <div class="criterion-desc">{{ c.description }}</div>
                    </div>
                    <div class="criterion-right">
                      <div class="weight-badge">{{ fmt(getWeight(c.key)) }}%</div>
                      <div class="score-buttons">
                        <button v-for="s in [1,2,3,4,5]" :key="s"
                          @click="setScore(c.key, s)"
                          :class="['score-btn', scoreFor(c.key) === s ? scoreClass(s) : 'score-btn--empty']">
                          {{ s }}
                        </button>
                      </div>
                    </div>
                    <textarea
                      v-model="criterionNotes[c.key]"
                      placeholder="Optional notes…"
                      class="criterion-notes"
                      rows="1"
                    />
                  </div>
                </div>
              </div>

              <!-- Weight total indicator -->
              <div class="flex items-center gap-2 text-sm" :class="weightTotalOk ? 'text-green-400' : 'text-amber-400'">
                <svg v-if="weightTotalOk" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                </svg>
                Total weight: {{ fmt(totalWeight) }}% {{ weightTotalOk ? '(balanced)' : '— weights should sum to 100%' }}
              </div>
            </div>
          </div>

          <!-- Step 3: KPI Policy Check -->
          <div class="card">
            <div class="card-header">
              <span class="step-badge">3</span> KPI Policy Check
              <span class="ml-auto text-xs text-slate-400">Enter actual values — thresholds from Company Settings (overridable)</span>
            </div>
            <div class="card-body">
              <div v-if="overriddenCount > 0" class="override-banner">
                <svg class="w-4 h-4 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                </svg>
                {{ overriddenCount }} threshold(s) overridden from company defaults in this session
              </div>

              <div class="kpi-grid">
                <div class="kpi-header-row">
                  <span>KPI</span>
                  <span>Operator</span>
                  <span>Threshold</span>
                  <span>Actual Value</span>
                  <span>Result</span>
                </div>
                <div v-for="kpi in sessionKpis" :key="kpi.kpi_key" class="kpi-row">
                  <div class="kpi-label">
                    {{ kpi.kpi_label }}
                    <span v-if="kpi.unit" class="text-slate-500 text-xs">({{ kpi.unit }})</span>
                  </div>
                  <div class="text-slate-400 text-sm">
                    {{ kpi.threshold_operator === 'gte' ? '≥' : '≤' }}
                  </div>
                  <div class="flex items-center gap-1">
                    <input
                      type="number"
                      v-model.number="kpi.threshold_value"
                      @input="markOverridden(kpi)"
                      class="kpi-input"
                      step="0.01"
                    />
                    <span v-if="kpi.threshold_overridden" class="override-dot" title="Overridden from default">*</span>
                  </div>
                  <div>
                    <input
                      type="number"
                      v-model.number="kpi.actual_value"
                      class="kpi-input"
                      step="0.01"
                      placeholder="—"
                    />
                  </div>
                  <div>
                    <span v-if="kpi.actual_value !== null && kpi.actual_value !== ''" :class="kpiPassClass(kpi)">
                      {{ kpiPassed(kpi) ? '✅ Pass' : '❌ Fail' }}
                    </span>
                    <span v-else class="text-slate-600 text-sm">—</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Step 4: Action Bar -->
          <div class="card">
            <div class="card-body flex items-center gap-4 flex-wrap">
              <button @click="runCalculation" :disabled="calculating"
                class="btn-run">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Run Assessment' }}
              </button>

              <template v-if="result">
                <div class="flex items-center gap-2">
                  <input v-model="sessionName" type="text" placeholder="Session name to save…" class="session-name-input" />
                  <button @click="saveSession" :disabled="saving || !sessionName.trim()" class="btn-save">
                    {{ saving ? 'Saving…' : 'Save' }}
                  </button>
                </div>
              </template>
            </div>
          </div>

          <!-- Error Banner -->
          <div v-if="error" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm"
            style="background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.25); color:#fca5a5;">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
            </svg>
            {{ error }}
            <button @click="error = null" class="ml-auto text-xs opacity-60 hover:opacity-100">✕</button>
          </div>

          <!-- Step 5: Results Panel -->
          <div v-if="result" class="results-panel">
            <div class="results-panel__header flex items-center justify-between">
              <span>Assessment Results</span>
              <div class="flex items-center gap-2">
                <!-- Print button -->
                <button @click="printResults"
                  class="flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-semibold transition-all"
                  style="background:rgba(99,102,241,0.12); border:1px solid rgba(99,102,241,0.3); color:#a5b4fc;">
                  <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                  </svg>
                  Print
                </button>
                <!-- Export Excel — only available after saving -->
                <span v-if="!lastSavedSession"
                  class="flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-semibold opacity-40 cursor-not-allowed"
                  style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.2); color:#6ee7b7;"
                  title="Save the session first to export Excel">
                  <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                  </svg>
                  Export Excel
                </span>
                <a v-else
                  :href="route('company.customer-credit.export', { company: company.id, sessionId: parseInt(lastSavedSession.id) })"
                  class="flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-semibold transition-all"
                  style="background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.3); color:#6ee7b7;">
                  <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                  </svg>
                  Export Excel
                </a>
              </div>
            </div>
            <div class="results-panel__body">

              <!-- KPI Card row -->
              <div class="results-kpi-row">
                <div class="results-kpi-card">
                  <div class="results-kpi-label">Credit Score</div>
                  <div class="results-kpi-value" style="font-size:2.5rem;">
                    {{ fmt(result.overall_score) }}
                    <span class="text-lg text-slate-400">/ 100</span>
                  </div>
                </div>
                <div class="results-kpi-card">
                  <div class="results-kpi-label">Grade</div>
                  <div class="results-kpi-value" :style="{ color: gradeColor(result.overall_grade), fontSize: '2.5rem' }">
                    {{ result.overall_grade }}
                  </div>
                </div>
                <div class="results-kpi-card" style="flex:2;">
                  <div class="results-kpi-label">Recommendation</div>
                  <div class="results-kpi-value text-lg leading-snug">{{ result.recommendation }}</div>
                </div>
                <div class="results-kpi-card" :style="result.red_flags_count > 0 ? 'border-color:rgba(245,158,11,0.35)' : 'border-color:rgba(16,185,129,0.35)'">
                  <div class="results-kpi-label">Policy Flags</div>
                  <div class="results-kpi-value text-2xl" :style="result.red_flags_count > 0 ? 'color:#fbbf24' : 'color:#6ee7b7'">
                    {{ result.red_flags_count }} KPI{{ result.red_flags_count !== 1 ? 's' : '' }}
                  </div>
                  <div class="text-xs mt-1" style="color:var(--fv-muted);">
                    {{ result.red_flags_count > 0 ? 'below threshold' : 'all clear' }}
                  </div>
                </div>
              </div>

              <!-- Score gauge bar -->
              <div class="mt-6">
                <div class="flex justify-between text-xs text-slate-500 mb-1">
                  <span>0</span>
                  <span>35</span>
                  <span>45</span>
                  <span>55</span>
                  <span>65</span>
                  <span>75</span>
                  <span>85</span>
                  <span>100</span>
                </div>
                <div class="grade-bar">
                  <div v-for="band in gradeScale" :key="band.grade"
                    class="grade-band"
                    :style="{ width: (band.max - band.min + 1) + '%', background: band.color + '33', borderColor: band.color + '66' }"
                  >
                    <span class="grade-band-label" :style="{ color: band.color }">{{ band.grade }}</span>
                  </div>
                  <!-- Needle -->
                  <div class="grade-needle" :style="{ left: result.overall_score + '%' }"/>
                </div>
              </div>

              <!-- KPI Policy Flags -->
              <div v-if="result.red_flags_count > 0" class="mt-6">
                <div class="flex items-center gap-2 mb-3">
                  <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="color:#f59e0b;">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                  </svg>
                  <span class="text-sm font-semibold" style="color:#fcd34d;">
                    {{ result.red_flags_count }} KPI threshold{{ result.red_flags_count > 1 ? 's' : '' }} not met
                  </span>
                  <span class="text-xs px-2 py-0.5 rounded-full" style="background:rgba(245,158,11,0.12); color:#fbbf24; border:1px solid rgba(245,158,11,0.25);">
                    Policy check — informational only
                  </span>
                </div>
                <div class="space-y-1">
                  <div v-for="kpi in failedKpis" :key="kpi.kpi_key" class="policy-flag-row">
                    <div class="flex items-center gap-2">
                      <span class="policy-flag-dot"/>
                      <span class="text-sm font-medium" style="color:var(--fv-text);">{{ kpiLabel(kpi.kpi_key) }}</span>
                    </div>
                    <div class="text-xs" style="color:var(--fv-muted);">
                      Required {{ kpi.threshold_operator === 'gte' ? '≥' : '≤' }}
                      <span class="font-semibold" style="color:#fcd34d;">{{ fmt(kpi.threshold_value) }}</span>
                      &nbsp;·&nbsp; Actual:
                      <span class="font-semibold" style="color:var(--fv-text);">{{ fmt(kpi.actual_value) }}</span>
                    </div>
                  </div>
                </div>
              </div>

            </div>
          </div>

        </template>
      </div>

      <!-- ══════════════════════════════════════════════════════════ -->
      <!-- TAB: HISTORY                                               -->
      <!-- ══════════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'history'" class="p-6 max-w-5xl mx-auto">
        <div v-if="!sessions.length" class="text-center py-20" style="color:var(--fv-muted);">
          No saved sessions yet. Run and save an assessment to see it here.
        </div>
        <div v-else class="space-y-3">
          <div v-for="s in sessions" :key="s.id" class="history-row">
            <div class="history-row__main">
              <div>
                <div class="font-medium" style="color:var(--fv-text);">{{ s.session_name }}</div>
                <div class="text-xs mt-0.5" style="color:var(--fv-muted);">
                  {{ formatProductLabel(s.product_type) }} · {{ s.created_at }}
                </div>
              </div>
              <div class="flex items-center gap-6">
                <div class="text-center">
                  <div class="text-xs" style="color:var(--fv-muted);">Score</div>
                  <div class="font-semibold" style="color:var(--fv-text);">{{ fmt(s.overall_score) }}</div>
                </div>
                <div class="text-center">
                  <div class="text-xs" style="color:var(--fv-muted);">Grade</div>
                  <div class="font-bold text-lg" :style="{ color: gradeColor(s.overall_grade) }">
                    {{ s.overall_grade }}
                  </div>
                </div>
                <div class="text-center">
                  <div class="text-xs" style="color:var(--fv-muted);">Red Flags</div>
                  <div :class="s.red_flags_count > 0 ? 'text-red-400' : 'text-green-400'">
                    {{ s.red_flags_count }}
                  </div>
                </div>
              </div>
            </div>
            <div class="history-row__actions">
              <button @click="reloadSession(s)" class="btn-ghost">
                <svg class="w-3.5 h-3.5 inline mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                Load & Edit
              </button>
              <a :href="route('company.customer-credit.export', { company: company.id, sessionId: parseInt(s.id) })"
                class="btn-ghost flex items-center gap-1.5"
                style="color:#6ee7b7; border-color:rgba(16,185,129,0.3);">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Export Excel
              </a>
              <button @click="confirmDelete(s)" class="btn-ghost" style="color:#fca5a5; border-color:rgba(239,68,68,0.3);">
                <svg class="w-3.5 h-3.5 inline mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
                Delete
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════ -->
      <!-- TAB: COMPARE                                               -->
      <!-- ══════════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'compare'" class="p-6 max-w-5xl mx-auto">
        <div class="card mb-6">
          <div class="card-header">Select Two Sessions to Compare</div>
          <div class="card-body flex gap-4 flex-wrap">
            <select v-model="compareA" class="compare-select">
              <option value="">— Session A —</option>
              <option v-for="s in sessions" :key="s.id" :value="s.id">{{ s.session_name }}</option>
            </select>
            <select v-model="compareB" class="compare-select">
              <option value="">— Session B —</option>
              <option v-for="s in sessions" :key="s.id" :value="s.id">{{ s.session_name }}</option>
            </select>
          </div>
        </div>

        <div v-if="sessionA && sessionB" class="compare-grid">
          <div/>
          <div class="compare-session-header">{{ sessionA.session_name }}</div>
          <div class="compare-session-header">{{ sessionB.session_name }}</div>

          <template v-for="field in compareFields" :key="field.key">
            <div class="compare-field-label">{{ field.label }}</div>
            <div :class="compareValueClass(field, sessionA, sessionB)">{{ field.format(sessionA) }}</div>
            <div :class="compareValueClass(field, sessionB, sessionA)">{{ field.format(sessionB) }}</div>
          </template>
        </div>
        <div v-else class="text-center py-16" style="color:var(--fv-muted);">
          Select two sessions above to compare them side by side.
        </div>
      </div>

    </div>

    <!-- Delete confirmation modal -->
    <div v-if="deleteTarget" class="modal-overlay" @click.self="deleteTarget = null">
      <div class="modal">
        <div class="font-semibold mb-2" style="color:var(--fv-text);">Delete Session?</div>
        <p class="text-sm mb-4" style="color:var(--fv-muted);">
          "{{ deleteTarget.session_name }}" will be permanently deleted.
        </p>
        <div class="flex gap-3 justify-end">
          <button @click="deleteTarget = null" class="btn-ghost">Cancel</button>
          <button @click="deleteSession" class="btn-danger">Delete</button>
        </div>
      </div>
    </div>

  </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:           { type: Object,  required: true },
  productTypes:      { type: Array,   default: () => [] },
  universalCriteria: { type: Array,   default: () => [] },
  productCriteria:   { type: Object,  default: () => ({}) },
  weightsByProduct:  { type: Object,  default: () => ({}) },
  kpiDefaults:       { type: Array,   default: () => [] },
  sessions:          { type: Array,   default: () => [] },
  gradeScale:        { type: Array,   default: () => [] },
})

// ── State ──────────────────────────────────────────────────────────
const activeTab       = ref('assess')
const selectedProduct = ref(props.productTypes[0] ?? null)
const criterionScores = ref({})   // key → 1-5
const criterionNotes  = ref({})   // key → string
const sessionKpis     = ref([])
const sessionName     = ref('')
const result          = ref(null)
const error           = ref(null)
const lastSavedSession = ref(null)
const calculating     = ref(false)
const saving          = ref(false)
const deleteTarget    = ref(null)
const compareA        = ref('')
const compareB        = ref('')
const localSessions   = ref([...props.sessions])

// ── Derived ────────────────────────────────────────────────────────
const currentProductCriteria = computed(() =>
  props.productCriteria[selectedProduct.value] ?? []
)

const allCriteria = computed(() => [
  ...props.universalCriteria.map(c => ({ ...c, layer: 'universal' })),
  ...currentProductCriteria.value.map(c => ({ ...c, layer: 'product' })),
])

const totalWeight = computed(() =>
  allCriteria.value.reduce((sum, c) => sum + getWeight(c.key), 0)
)
const weightTotalOk = computed(() => Math.abs(totalWeight.value - 100) < 0.5)

const overriddenCount = computed(() =>
  sessionKpis.value.filter(k => k.threshold_overridden).length
)

const failedKpis = computed(() =>
  result.value?.kpi_results?.filter(k => k.passed === false) ?? []
)

const sessionA = computed(() =>
  localSessions.value.find(s => s.id === compareA.value) ?? null
)
const sessionB = computed(() =>
  localSessions.value.find(s => s.id === compareB.value) ?? null
)

// ── Product selection ──────────────────────────────────────────────
function selectProduct(pt) {
  selectedProduct.value  = pt
  criterionScores.value  = {}
  criterionNotes.value   = {}
  result.value           = null
  error.value            = null
  lastSavedSession.value = null
  sessionName.value      = ''
  initKpis()
}

function initKpis() {
  sessionKpis.value = props.kpiDefaults.map(k => ({
    ...k,
    actual_value:        null,
    threshold_overridden: false,
  }))
}

// Init on load
initKpis()

watch(selectedProduct, () => initKpis())

// ── Scoring helpers ────────────────────────────────────────────────
function setScore(key, val) {
  criterionScores.value = { ...criterionScores.value, [key]: val }
}
function scoreFor(key) { return criterionScores.value[key] ?? 0 }

function getWeight(key) {
  const weights = props.weightsByProduct[selectedProduct.value] ?? {}
  const all     = allCriteria.value
  const defW    = all.length > 0 ? 100 / all.length : 10
  return weights[key] ?? defW
}

function scoreClass(s) {
  if (s >= 4) return 'score-btn--high'
  if (s === 3) return 'score-btn--mid'
  return 'score-btn--low'
}

function markOverridden(kpi) {
  const original = props.kpiDefaults.find(k => k.kpi_key === kpi.kpi_key)
  kpi.threshold_overridden = original
    ? Math.abs(kpi.threshold_value - original.threshold_value) > 0.0001
    : true
}

function kpiPassed(kpi) {
  if (kpi.actual_value === null || kpi.actual_value === '') return null
  return kpi.threshold_operator === 'gte'
    ? kpi.actual_value >= kpi.threshold_value
    : kpi.actual_value <= kpi.threshold_value
}
function kpiPassClass(kpi) {
  const p = kpiPassed(kpi)
  if (p === null) return 'text-slate-500 text-sm'
  return p ? 'text-green-400 text-sm font-medium' : 'text-red-400 text-sm font-medium'
}

function kpiLabel(key) {
  return sessionKpis.value.find(k => k.kpi_key === key)?.kpi_label
      ?? props.kpiDefaults.find(k => k.kpi_key === key)?.kpi_label
      ?? key
}

// ── Build payload ──────────────────────────────────────────────────
function buildCriteriaPayload() {
  return allCriteria.value.map(c => ({
    key:   c.key,
    layer: c.layer,
    weight: getWeight(c.key),
    score: criterionScores.value[c.key] ?? 3,
    notes: criterionNotes.value[c.key] ?? '',
  }))
}

function buildKpiPayload() {
  return sessionKpis.value.map(k => ({
    kpi_key:              k.kpi_key,
    threshold_value:      k.threshold_value,
    threshold_operator:   k.threshold_operator,
    actual_value:         k.actual_value !== '' ? k.actual_value : null,
    threshold_overridden: k.threshold_overridden,
  }))
}

// ── Run calculation ────────────────────────────────────────────────
async function runCalculation() {
  calculating.value = true
  result.value      = null
  error.value       = null
  try {
    const { data } = await axios.post(
      route('company.customer-credit.calculate', { company: props.company.id }),
      {
        product_type: selectedProduct.value,
        criteria:     buildCriteriaPayload(),
        kpi_checks:   buildKpiPayload(),
      }
    )
    result.value = data
  } catch (e) {
    error.value = e.response?.data?.message
      ?? Object.values(e.response?.data?.errors ?? {}).flat().join(' | ')
      ?? 'Calculation failed. Please check inputs.'
  } finally {
    calculating.value = false
  }
}

// ── Save session ───────────────────────────────────────────────────
async function saveSession() {
  if (!sessionName.value.trim()) return
  saving.value = true
  error.value  = null
  try {
    const { data } = await axios.post(
      route('company.customer-credit.save', { company: props.company.id }),
      {
        session_name:  sessionName.value.trim(),
        product_type:  selectedProduct.value,
        criteria:      buildCriteriaPayload(),
        kpi_checks:    buildKpiPayload(),
      }
    )
    if (data.success) {
      localSessions.value.unshift(data.session)
      lastSavedSession.value = data.session
      sessionName.value = ''
      activeTab.value   = 'history'
    }
  } catch (e) {
    error.value = e.response?.data?.message
      ?? Object.values(e.response?.data?.errors ?? {}).flat().join(' | ')
      ?? 'Save failed. Please try again.'
  } finally {
    saving.value = false
  }
}

// ── Reload session ─────────────────────────────────────────────────
function reloadSession(s) {
  selectedProduct.value = s.product_type

  // Restore scores and notes
  const scores = {}
  const notes  = {}
  for (const cs of s.criteria_scores) {
    scores[cs.criterion_key] = cs.score
    notes[cs.criterion_key]  = cs.notes ?? ''
  }
  criterionScores.value = scores
  criterionNotes.value  = notes

  // Restore KPIs
  sessionKpis.value = props.kpiDefaults.map(k => {
    const saved = s.kpi_checks.find(c => c.kpi_key === k.kpi_key)
    return saved ? {
      ...k,
      threshold_value:      saved.threshold_value,
      actual_value:         saved.actual_value,
      threshold_overridden: saved.threshold_overridden,
    } : { ...k, actual_value: null, threshold_overridden: false }
  })

  // Restore result display
  result.value = {
    overall_score:   s.overall_score,
    overall_grade:   s.overall_grade,
    recommendation:  s.recommendation,
    red_flags_count: s.red_flags_count,
    kpi_results:     s.kpi_checks,
  }

  sessionName.value = s.session_name
  activeTab.value   = 'assess'
}

// ── Delete session ─────────────────────────────────────────────────
function confirmDelete(s) { deleteTarget.value = s }

async function deleteSession() {
  const s = deleteTarget.value
  if (!s) return
  try {
    await axios.delete(
      route('company.customer-credit.destroy', {
        company: props.company.id,
        sessionId: parseInt(s.id),
      })
    )
    localSessions.value = localSessions.value.filter(x => x.id !== s.id)
    deleteTarget.value = null
  } catch (e) {
    error.value = 'Delete failed. Please try again.'
    deleteTarget.value = null
  }
}

// ── Compare helpers ────────────────────────────────────────────────
const compareFields = [
  { key: 'product_type',    label: 'Product',       format: s => formatProductLabel(s.product_type) },
  { key: 'overall_score',   label: 'Score',         format: s => fmt(s.overall_score) + ' / 100' },
  { key: 'overall_grade',   label: 'Grade',         format: s => s.overall_grade },
  { key: 'recommendation',  label: 'Recommendation',format: s => s.recommendation },
  { key: 'red_flags_count', label: 'Red Flags',     format: s => s.red_flags_count + ' KPI(s)' },
  { key: 'created_at',      label: 'Date',          format: s => s.created_at },
]

function compareValueClass(field, a, b) {
  const base = 'compare-cell'
  if (field.key === 'overall_score') {
    return a.overall_score > b.overall_score
      ? base + ' text-green-400' : base + ' text-slate-300'
  }
  if (field.key === 'red_flags_count') {
    return a.red_flags_count < b.red_flags_count
      ? base + ' text-green-400' : base + ' text-slate-300'
  }
  return base + ' text-slate-300'
}

// ── Display helpers ────────────────────────────────────────────────
function gradeColor(grade) {
  const map = {
    AAA: '#22c55e', AA: '#4ade80', A: '#a3e635',
    BBB: '#facc15', BB: '#fb923c', B: '#f87171', D: '#ef4444',
  }
  return map[grade] ?? '#94a3b8'
}

function formatProductLabel(pt) {
  const map = {
    leasing:           'Leasing',
    ijara_mortgage:    'Ijara Mortgage',
    direct_factoring:  'Direct Factoring',
    reverse_factoring: 'Reverse Factoring',
    portfolio_mortgage:'Portfolio Mortgage',
    micro_finance:     'Microfinance',
    consumer_finance:  'Consumer Finance',
    sukuk:             'Sukuk',
    securitization:    'Securitization',
  }
  return map[pt] ?? pt
}

// ── Print results ──────────────────────────────────────────────────
function printResults() {
  window.print()
}

function fmt(v) { return v !== null && v !== undefined ? Number(v).toFixed(1) : '—' }

function tabClass(t) {
  return [
    'px-4 py-1.5 rounded-md text-sm font-medium transition-colors',
    activeTab.value === t
      ? 'bg-blue-600 text-white'
      : 'hover:bg-opacity-10',
    activeTab.value !== t ? 'fv-tab-inactive' : '',
  ]
}
</script>

<style scoped>
/* ── Cards ───────────────────────────────────────────────────────── */
.card { background:var(--fv-card, #1e2d45); border:1px solid var(--fv-border, #2d4163); border-radius:0.875rem; overflow:hidden; }
.card-header { background:rgba(11,17,32,0.3); border-bottom:1px solid var(--fv-border);
  padding:0.65rem 1rem; font-size:0.75rem; font-weight:700; letter-spacing:0.04em;
  text-transform:uppercase; color:var(--fv-text); display:flex; align-items:center; gap:8px; }
.card-body { padding:1rem; }

/* ── Step badge ──────────────────────────────────────────────────── */
.step-badge { background:rgba(59,130,246,0.15); color:#60a5fa; border:1px solid #3b82f6;
  border-radius:50%; width:22px; height:22px; display:inline-flex;
  align-items:center; justify-content:center; font-size:11px; font-weight:700; flex-shrink:0; }

/* ── Product buttons ─────────────────────────────────────────────── */
.product-btn { padding:6px 16px; border-radius:6px; font-size:13px; font-weight:500;
  border:1px solid var(--fv-border); color:var(--fv-muted); background:transparent; cursor:pointer; transition:all .15s; }
.product-btn:hover { border-color:#3b82f6; color:#93c5fd; }
.product-btn--active { background:rgba(59,130,246,0.15); border-color:#3b82f6; color:#60a5fa; }

/* ── Criteria ────────────────────────────────────────────────────── */
.section-label { font-size:0.65rem; font-weight:700; text-transform:uppercase;
  letter-spacing:.08em; color:var(--fv-muted); margin-bottom:10px; }
.criteria-grid { display:flex; flex-direction:column; gap:2px; }
.criterion-row { display:grid; grid-template-columns:1fr auto; grid-template-rows:auto auto;
  gap:6px 12px; padding:10px 12px; border-radius:6px;
  background:var(--fv-input, #162032); border:1px solid var(--fv-border); }
.criterion-info { grid-column:1; }
.criterion-label { font-size:13px; font-weight:500; color:var(--fv-text); }
.criterion-desc  { font-size:11px; color:var(--fv-muted); margin-top:1px; }
.criterion-right { grid-column:2; grid-row:1; display:flex; align-items:center; gap:8px; }
.criterion-notes { grid-column:1/-1; background:var(--fv-input); border:1px solid var(--fv-border);
  border-radius:4px; color:var(--fv-muted); font-size:11px; padding:4px 8px; resize:none;
  width:100%; box-sizing:border-box; }
.criterion-notes:focus { outline:none; border-color:#3b82f6; }

/* ── Weight badge ────────────────────────────────────────────────── */
.weight-badge { background:rgba(59,130,246,0.1); color:#60a5fa; border:1px solid rgba(59,130,246,0.2);
  border-radius:4px; font-size:11px; padding:2px 6px; white-space:nowrap; }

/* ── Score buttons ───────────────────────────────────────────────── */
.score-buttons { display:flex; gap:4px; }
.score-btn { width:30px; height:30px; border-radius:5px; font-size:13px; font-weight:600;
  border:1px solid var(--fv-border); cursor:pointer; transition:all .12s; }
.score-btn--empty { background:var(--fv-input); color:var(--fv-muted); }
.score-btn--empty:hover { border-color:#3b82f6; color:#93c5fd; }
.score-btn--high  { background:rgba(16,185,129,0.15); border-color:#10b981; color:#6ee7b7; }
.score-btn--mid   { background:rgba(245,158,11,0.15); border-color:#f59e0b; color:#fcd34d; }
.score-btn--low   { background:rgba(239,68,68,0.15);  border-color:#ef4444; color:#fca5a5; }

/* ── KPI Grid ────────────────────────────────────────────────────── */
.kpi-grid { display:flex; flex-direction:column; gap:2px; }
.kpi-header-row { display:grid; grid-template-columns:2fr .5fr 1fr 1fr 1fr;
  gap:10px; padding:6px 12px; font-size:0.65rem; font-weight:700; text-transform:uppercase;
  letter-spacing:.06em; color:var(--fv-muted); }
.kpi-row { display:grid; grid-template-columns:2fr .5fr 1fr 1fr 1fr;
  gap:10px; padding:8px 12px; border-radius:6px;
  background:var(--fv-input); border:1px solid var(--fv-border); align-items:center; }
.kpi-label { font-size:13px; color:var(--fv-text); font-weight:500; }
.kpi-input { background:var(--fv-card); border:1px solid var(--fv-border); border-radius:4px;
  color:var(--fv-text); font-size:13px; padding:4px 8px; width:100%; box-sizing:border-box; }
.kpi-input:focus { outline:none; border-color:#3b82f6; }
.override-dot { color:#f59e0b; font-weight:700; font-size:14px; flex-shrink:0; }
.override-banner { background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.25);
  border-radius:6px; padding:8px 12px; display:flex; align-items:center; gap:8px;
  font-size:12px; color:#fcd34d; margin-bottom:12px; }

/* ── Action bar ──────────────────────────────────────────────────── */
.btn-run { display:flex; align-items:center; gap:6px;
  background:#1e3a5f; border:1px solid #6366f1; color:#a5b4fc;
  font-size:13px; font-weight:600; padding:8px 20px; border-radius:0.6rem;
  cursor:pointer; transition:all .15s; }
.btn-run:hover:not(:disabled) { background:#1e4080; border-color:#818cf8; color:#c7d2fe; }
.btn-run:disabled { opacity:.5; cursor:not-allowed; }
.session-name-input { background:var(--fv-input); border:1px solid var(--fv-border); border-radius:0.45rem;
  color:var(--fv-text); font-size:13px; padding:7px 12px; width:220px; }
.session-name-input:focus { outline:none; border-color:#3b82f6; }
.btn-save { background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.35); color:#6ee7b7;
  font-size:13px; font-weight:600; padding:7px 16px; border-radius:0.6rem;
  cursor:pointer; transition:all .15s; white-space:nowrap; }
.btn-save:hover:not(:disabled) { background:rgba(16,185,129,0.22); }
.btn-save:disabled { opacity:.5; cursor:not-allowed; }

/* ── Results panel ───────────────────────────────────────────────── */
.results-panel { background:var(--fv-card); border:1px solid var(--fv-border); border-radius:0.875rem; overflow:hidden; }
.results-panel__header { background:rgba(11,17,32,0.3); border-bottom:1px solid var(--fv-border);
  padding:0.65rem 1rem; font-size:0.75rem; font-weight:700; letter-spacing:0.04em;
  text-transform:uppercase; color:var(--fv-text); }
.results-panel__body { padding:1rem; }
.results-kpi-row { display:flex; gap:12px; flex-wrap:wrap; }
.results-kpi-card { flex:1; min-width:120px; background:var(--fv-input);
  border:1px solid var(--fv-border); border-radius:0.75rem; padding:14px 16px; }
.results-kpi-label { font-size:0.65rem; font-weight:700; text-transform:uppercase;
  letter-spacing:.06em; color:var(--fv-muted); margin-bottom:4px; }
.results-kpi-value { font-size:1.5rem; font-weight:700; color:var(--fv-text); }

/* ── Grade bar ───────────────────────────────────────────────────── */
.grade-bar { position:relative; display:flex; height:28px; border-radius:6px;
  overflow:visible; border:1px solid var(--fv-border); }
.grade-band { display:flex; align-items:center; justify-content:center;
  border-right:1px solid var(--fv-border); position:relative; }
.grade-band-label { font-size:10px; font-weight:700; }
.grade-needle { position:absolute; top:-4px; bottom:-4px; width:2px;
  background:var(--fv-text); border-radius:2px; transform:translateX(-50%);
  box-shadow:0 0 6px rgba(255,255,255,.3); pointer-events:none; }

/* ── Policy flag rows (KPI threshold misses — informational) ─────── */
.policy-flag-row { display:flex; align-items:center; justify-content:space-between;
  background:rgba(245,158,11,0.06); border:1px solid rgba(245,158,11,0.18);
  border-radius:6px; padding:7px 12px; gap:12px; }
.policy-flag-dot { width:6px; height:6px; border-radius:50%; flex-shrink:0;
  background:#f59e0b; }

/* ── History ─────────────────────────────────────────────────────── */
.history-row { background:var(--fv-card); border:1px solid var(--fv-border); border-radius:0.75rem; overflow:hidden; }
.history-row__main { display:flex; justify-content:space-between; align-items:center;
  padding:14px 16px; gap:16px; }
.history-row__actions { display:flex; gap:8px; padding:8px 16px;
  border-top:1px solid var(--fv-border); background:rgba(11,17,32,0.2); justify-content:flex-end; }
.btn-ghost { background:transparent; border:1px solid var(--fv-border); color:var(--fv-muted);
  font-size:12px; padding:4px 12px; border-radius:0.5rem; cursor:pointer; transition:all .12s; }
.btn-ghost:hover { border-color:#7fa8c9; color:var(--fv-text); }
.btn-danger { background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.35); color:#fca5a5;
  font-size:13px; font-weight:600; padding:6px 16px; border-radius:0.5rem; cursor:pointer; transition:all .15s; }
.btn-danger:hover { background:rgba(239,68,68,0.22); }

/* ── Compare ─────────────────────────────────────────────────────── */
.compare-select { background:var(--fv-input); border:1px solid var(--fv-border); color:var(--fv-text);
  border-radius:0.45rem; padding:8px 12px; font-size:13px; min-width:220px; }
.compare-select:focus { outline:none; border-color:#3b82f6; }
.compare-grid { display:grid; grid-template-columns:1fr 1fr 1fr;
  gap:1px; background:var(--fv-border); border-radius:0.75rem; overflow:hidden; }
.compare-session-header { background:var(--fv-card); padding:10px 14px;
  font-weight:700; font-size:0.75rem; letter-spacing:0.04em; text-transform:uppercase;
  color:#60a5fa; text-align:center; }
.compare-field-label { background:rgba(11,17,32,0.3); padding:10px 14px;
  font-size:0.65rem; font-weight:700; color:var(--fv-muted); text-transform:uppercase;
  letter-spacing:.05em; }
.compare-cell { background:var(--fv-input); padding:10px 14px;
  font-size:13px; text-align:center; color:var(--fv-text); }

/* ── Modal ───────────────────────────────────────────────────────── */
.modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,.5);
  display:flex; align-items:center; justify-content:center; z-index:9999; }
.modal { background:var(--fv-card); border:1px solid var(--fv-border); border-radius:0.875rem;
  padding:24px; max-width:400px; width:100%; color:var(--fv-text); }

/* ── Tab inactive ────────────────────────────────────────────────── */
.fv-tab-inactive { color:var(--fv-muted); }
.fv-tab-inactive:hover { color:var(--fv-text); background:rgba(59,130,246,0.06); }

/* ── Print styles ────────────────────────────────────────────────── */
@media print {
  /* Hide everything except the results panel */
  nav, aside, .page-header, [class*="card"]:not(.results-panel),
  .btn-run, .btn-save, .session-name-input, .results-panel__header button,
  .results-panel__header a { display:none !important; }
  .results-panel { border:none !important; box-shadow:none !important; }
  body { background:#fff !important; color:#000 !important; }
  .results-kpi-card { background:#f8f8f8 !important; border:1px solid #ddd !important; }
}
</style>