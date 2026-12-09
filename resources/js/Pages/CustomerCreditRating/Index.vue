<template>
  <Head title="Customer Appraisal" />
  <AuthenticatedLayout>
    <div class="max-w-7xl mx-auto px-4 py-8">

      <!-- ══ PAGE HEADER ══════════════════════════════════════════════ -->
      <div class="flex items-center justify-between mb-8">
        <div>
          <nav class="flex items-center gap-2 text-xs mb-2">
            <span class="fv-text-muted">Tools</span>
            <span class="fv-text-muted opacity-40">/</span>
            <span style="color:var(--fv-gold); font-weight:600;">Customer Appraisal</span>
          </nav>
          <h1 class="text-2xl font-bold fv-text-primary">Customer Appraisal Calculator</h1>
          <p class="fv-text-label text-sm mt-1">Assess customer creditworthiness across {{ criteria.length }} active criteria</p>
        </div>
        <button @click="showHistory = !showHistory"
          class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all"
          :style="showHistory
            ? 'background:rgba(186,117,23,0.15); color:var(--fv-gold); border:1px solid rgba(186,117,23,0.35);'
            : 'background:rgba(11,34,64,0.6); color:var(--fv-text-label); border:1px solid var(--fv-border);'">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          History ({{ localSessions.length }})
        </button>
      </div>

      <!-- ══ FLASH ════════════════════════════════════════════════════ -->
      <div v-if="flashMsg" class="mb-5 px-4 py-3 rounded-lg text-sm flex items-center gap-2"
        :style="flashMsg.type === 'success'
          ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:var(--zv-green, #34d399);'
          : 'background:rgba(248,113,113,0.08); border:1px solid rgba(248,113,113,0.25); color:var(--zv-red, #f87171);'">
        {{ flashMsg.text }}
      </div>

      <div class="grid grid-cols-1 gap-6" :class="showHistory ? 'lg:grid-cols-3' : ''">

        <!-- ══ MAIN CALCULATOR ═══════════════════════════════════════ -->
        <div :class="showHistory ? 'lg:col-span-2' : ''">

          <!-- Step 1 — Session setup -->
          <div class="fv-card mb-5">
            <h2 class="text-sm font-bold fv-text-primary mb-4 flex items-center gap-2">
              <span class="w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold"
                style="background:rgba(186,117,23,0.2); color:var(--fv-gold);">1</span>
              Session Setup
            </h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs fv-text-label mb-1">Customer <span style="color:var(--zv-red, #f87171);">*</span></label>
                <select v-model="form.customer_id" class="fv-select w-full rounded-lg" style="color:var(--zv-cyan, #48C4D8); font-weight:600;">
                  <option value="">— Select Customer —</option>
                  <option v-for="c in customers" :key="c.id" :value="c.id">
                    {{ c.customer_name }}{{ c.business_sector ? ' · ' + c.business_sector : '' }}
                  </option>
                </select>
              </div>
              <div>
                <label class="block text-xs fv-text-label mb-1">Session Name <span style="color:var(--zv-red, #f87171);">*</span></label>
                <input v-model="form.session_name" class="fv-input w-full rounded-lg"
                  placeholder="e.g. Acme Corp — Q2 2026" />
              </div>
            </div>
          </div>

          <!-- No criteria warning -->
          <div v-if="criteria.length === 0" class="fv-card text-center py-12">
            <p class="fv-text-label text-sm">No active criteria found. Please go to Company Settings → Customer Appraisal Factors.</p>
          </div>

          <!-- Step 2 — Criteria -->
          <template v-else>
            <div class="flex items-center gap-2 mb-3">
              <span class="w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold"
                style="background:rgba(186,117,23,0.2); color:var(--fv-gold);">2</span>
              <h2 class="text-sm font-bold fv-text-primary">Score Each Criterion</h2>
              <span class="text-xs fv-text-label ml-auto">{{ answeredCount }} / {{ criteria.length }} answered</span>
            </div>

            <!-- Progress bar -->
            <div class="h-1.5 rounded-full mb-5 overflow-hidden" style="background:var(--fv-border);">
              <div class="h-full rounded-full transition-all duration-500"
                :style="`width:${progressPct}%; background:linear-gradient(90deg, var(--fv-blue), var(--fv-gold));`"></div>
            </div>

            <!-- Criterion cards -->
            <div class="space-y-3">
              <div v-for="(criterion, idx) in criteria" :key="criterion.criterion_key"
                class="fv-card transition-all duration-200"
                :style="answers[criterion.criterion_key] ? 'border-color:rgba(20,144,168,0.4);' : ''">

                <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                  <div class="flex items-center gap-3 flex-1">
                    <span class="w-6 h-6 rounded-full flex-shrink-0 flex items-center justify-center text-xs font-bold"
                      :style="answers[criterion.criterion_key]
                        ? 'background:rgba(20,144,168,0.2); color:var(--zv-cyan, #48C4D8);'
                        : 'background:rgba(27,53,88,0.8); color:var(--fv-text-label);'">
                      {{ idx + 1 }}
                    </span>
                    <div>
                      <div class="fv-text-primary font-semibold text-sm">{{ criterion.criterion_label }}</div>
                      <div v-if="answers[criterion.criterion_key]" class="text-xs mt-0.5" style="color:var(--zv-cyan, #48C4D8);">
                        ✓ {{ answers[criterion.criterion_key].label }}
                      </div>
                    </div>
                  </div>
                  <span class="text-xs px-2 py-0.5 rounded-full font-bold flex-shrink-0"
                    style="background:rgba(186,117,23,0.12); color:var(--fv-gold); border:1px solid rgba(186,117,23,0.3);">
                    {{ criterion.weight }}%
                  </span>
                </div>

                <!-- Qualitative options -->
                <div v-if="criterion.criterion_type === 'qualitative' && criterion.options" class="flex flex-wrap gap-2">
                  <button v-for="opt in criterion.options" :key="opt.label"
                    @click="selectOption(criterion.criterion_key, opt, criterion.weight)"
                    class="px-3 py-1.5 rounded-lg text-xs font-medium transition-all border"
                    :style="answers[criterion.criterion_key]?.label === opt.label
                      ? 'background:rgba(20,144,168,0.2); color:var(--zv-cyan, #48C4D8); border-color:rgba(20,144,168,0.5);'
                      : 'background:rgba(11,34,64,0.6); color:var(--fv-text-label); border-color:var(--fv-border);'">
                    {{ opt.label }}
                    <span class="ml-1 opacity-50">({{ opt.score }})</span>
                  </button>
                </div>

                <!-- Quantitative input -->
                <div v-else-if="criterion.criterion_type === 'quantitative'" class="flex items-center gap-3">
                  <input type="number"
                    :placeholder="`Value${criterion.unit ? ' in ' + criterion.unit : ''}`"
                    :value="answers[criterion.criterion_key]?.rawValue ?? ''"
                    @input="handleQuantitative(criterion, $event.target.value)"
                    class="fv-input rounded-lg w-44" style="color:var(--zv-cyan, #48C4D8); font-weight:600;" />
                  <span v-if="criterion.unit" class="text-xs fv-text-label">{{ criterion.unit }}</span>
                  <span v-if="criterion.threshold_operator" class="text-xs fv-text-label">
                    Threshold: {{ criterion.threshold_operator === 'gte' ? '≥' : '≤' }} {{ criterion.threshold_value }}{{ criterion.unit ? ' ' + criterion.unit : '' }}
                  </span>
                </div>

                <!-- Score bar -->
                <div v-if="answers[criterion.criterion_key]" class="mt-3">
                  <div class="h-1 rounded-full overflow-hidden" style="background:var(--fv-border);">
                    <div class="h-full rounded-full transition-all duration-500"
                      :style="`width:${answers[criterion.criterion_key].score}%; background:${scoreBarColor(answers[criterion.criterion_key].score)};`"></div>
                  </div>
                </div>

              </div>
            </div>

            <!-- ══ STICKY SCORE PANEL ══ -->
            <div class="fv-card mt-6 sticky bottom-4 z-10"
              style="border-color:rgba(20,144,168,0.35); background:rgba(8,24,48,0.97); backdrop-filter:blur(10px);">
              <div class="flex flex-wrap items-center justify-between gap-4">

                <div class="flex items-center gap-6">
                  <div class="text-center">
                    <div class="text-4xl font-bold tabular-nums" :style="`color:${ratingColor(liveRating)};`">
                      {{ liveScore.toFixed(1) }}%
                    </div>
                    <div class="text-xs fv-text-label mt-0.5">Overall Score</div>
                  </div>
                  <div class="text-center">
                    <div class="text-sm font-bold px-3 py-1 rounded-lg"
                      :style="`background:${ratingBg(liveRating)}; color:${ratingColor(liveRating)}; border:1px solid ${ratingColor(liveRating)}33;`">
                      {{ liveRating || '—' }}
                    </div>
                    <div class="text-xs fv-text-label mt-1">Rating</div>
                  </div>
                </div>

                <!-- Rating scale -->
                <div class="hidden md:flex items-center gap-4">
                  <div v-for="r in ratingScale" :key="r.label" class="text-center">
                    <div class="w-2 h-2 rounded-full mx-auto mb-1" :style="`background:${r.color};`"></div>
                    <div class="text-xs font-medium" :style="`color:${r.color};`">{{ r.label }}</div>
                    <div class="fv-text-label" style="font-size:0.6rem;">{{ r.range }}</div>
                  </div>
                </div>

                <button @click="saveSession" :disabled="saving || !canSave"
                  class="btn-sm btn-teal flex items-center gap-2 font-semibold"
                  style="min-width:130px; justify-content:center;">
                  <svg v-if="!saving" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                  </svg>
                  {{ saving ? 'Saving…' : 'Save Appraisal' }}
                </button>

              </div>

              <!-- Breakdown chips -->
              <div v-if="answeredCount > 0" class="mt-4 pt-4 flex flex-wrap gap-2" style="border-top:1px solid var(--fv-border);">
                <div v-for="item in breakdown" :key="item.key"
                  class="flex items-center gap-2 px-3 py-1 rounded-lg text-xs"
                  style="background:rgba(11,34,64,0.6); border:1px solid var(--fv-border);">
                  <span class="fv-text-label truncate" style="max-width:140px;">{{ item.label }}</span>
                  <span class="font-bold tabular-nums" :style="`color:${scoreBarColor(item.score)};`">{{ item.score }}</span>
                </div>
              </div>
            </div>
          </template>
        </div>

        <!-- ══ HISTORY PANEL ══════════════════════════════════════════ -->
        <div v-if="showHistory">
          <div class="fv-card" style="position:sticky; top:1rem;">
            <h2 class="text-sm font-bold fv-text-primary mb-4 flex items-center gap-2">
              <svg class="w-4 h-4" style="color:var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
              </svg>
              Past Appraisals
            </h2>

            <div v-if="localSessions.length === 0" class="text-center py-8">
              <p class="text-xs fv-text-label">No saved appraisals yet.</p>
            </div>

            <div v-else class="space-y-3" style="max-height:70vh; overflow-y:auto;">
              <div v-for="s in localSessions" :key="s.id"
                class="rounded-xl p-3 transition-all"
                style="background:rgba(11,34,64,0.5); border:1px solid var(--fv-border);">

                <div class="flex items-start justify-between gap-2 mb-2">
                  <div class="flex-1 min-w-0">
                    <div class="fv-text-primary text-xs font-semibold truncate">{{ s.session_name }}</div>
                    <div class="fv-text-label text-xs mt-0.5">{{ s.customer_name }}</div>
                  </div>
                  <div class="text-right flex-shrink-0">
                    <div class="text-sm font-bold tabular-nums" :style="`color:${ratingColor(s.overall_rating)};`">
                      {{ Number(s.overall_score).toFixed(1) }}%
                    </div>
                    <div class="text-xs px-2 py-0.5 rounded-full font-medium mt-0.5 inline-block"
                      :style="`background:${ratingBg(s.overall_rating)}; color:${ratingColor(s.overall_rating)};`">
                      {{ s.overall_rating }}
                    </div>
                  </div>
                </div>

                <div class="flex items-center justify-between">
                  <span class="text-xs fv-text-label">{{ s.created_at }}</span>
                  <div class="flex gap-1">
                    <button @click="loadSession(s)" class="fv-action-btn" title="Load session">↩</button>
                    <button @click="deleteSession(s.id)" class="fv-action-btn fv-action-btn-danger" title="Delete">✕</button>
                  </div>
                </div>

              </div>
            </div>
          </div>
        </div>

      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { router, Head } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company:    { type: Object, required: true },
  criteria:   { type: Array,  default: () => [] },
  customers:  { type: Array,  default: () => [] },
  sessions:   { type: Array,  default: () => [] },
  newSession: { type: Object, default: null },
})

// ── State ──────────────────────────────────────────────────────────────────
const showHistory   = ref(props.sessions.length > 0)
const saving        = ref(false)
const flashMsg      = ref(null)
// If a newSession arrived via flash (after save redirect), prepend it
const localSessions = ref(
  props.newSession
    ? [props.newSession, ...props.sessions.filter(s => s.id !== props.newSession.id)]
    : [...props.sessions]
)

const form = reactive({ customer_id: '', session_name: '' })

// answers[criterion_key] = { label, score (0-100), earned, rawValue? }
const answers = reactive({})

// ── Computed ───────────────────────────────────────────────────────────────
const answeredCount = computed(() =>
  props.criteria.filter(c => answers[c.criterion_key] !== undefined).length
)

const progressPct = computed(() =>
  props.criteria.length ? (answeredCount.value / props.criteria.length) * 100 : 0
)

const liveScore = computed(() => {
  const total = Object.values(answers).reduce((sum, a) => sum + (a?.earned ?? 0), 0)
  return Math.min(100, Math.round(total * 10) / 10)
})

const liveRating  = computed(() => resolveRating(liveScore.value))
const canSave     = computed(() => form.session_name.trim() !== '' && answeredCount.value > 0)

const breakdown = computed(() =>
  props.criteria
    .filter(c => answers[c.criterion_key])
    .map(c => ({ key: c.criterion_key, label: c.criterion_label, score: answers[c.criterion_key].score }))
)

// ── Methods ────────────────────────────────────────────────────────────────
const selectOption = (key, opt, weight) => {
  answers[key] = {
    label:  opt.label,
    score:  opt.score,
    earned: Math.round((opt.score / 100) * weight * 10000) / 10000,
  }
}

const handleQuantitative = (criterion, value) => {
  if (value === '' || isNaN(parseFloat(value))) {
    delete answers[criterion.criterion_key]
    return
  }
  const num    = parseFloat(value)
  const passes = criterion.threshold_operator === 'gte'
    ? num >= criterion.threshold_value
    : num <= criterion.threshold_value
  const score  = passes ? 100 : 0
  answers[criterion.criterion_key] = {
    label:    value + (criterion.unit ? ' ' + criterion.unit : ''),
    rawValue: value,
    score,
    earned:   Math.round((score / 100) * criterion.weight * 10000) / 10000,
  }
}

const saveSession = () => {
  if (!canSave.value || saving.value) return
  saving.value   = true
  flashMsg.value = null

  const payload = {
    session_name: form.session_name.trim(),
    customer_id:  form.customer_id || null,
    answers: props.criteria
      .filter(c => answers[c.criterion_key])
      .map(c => ({
        criterion_key:         c.criterion_key,
        selected_option_label: answers[c.criterion_key].label,
        score:                 answers[c.criterion_key].score,
        earned:                answers[c.criterion_key].earned,
      })),
  }

  router.post(route('company.customer-credit.save', props.company.id), payload, {
    preserveScroll: true,
    preserveState:  true,
    onSuccess: (page) => {
      const newSession = page.props.newSession ?? null
      if (newSession) localSessions.value.unshift(newSession)
      showHistory.value = true
      flashMsg.value = { type: 'success', text: `✓ Appraisal "${form.session_name}" saved successfully.` }
      setTimeout(() => { flashMsg.value = null }, 4000)
    },
    onError: () => {
      flashMsg.value = { type: 'error', text: 'Failed to save. Please check all fields and try again.' }
    },
    onFinish: () => { saving.value = false },
  })
}

const loadSession = (session) => {
  form.customer_id  = session.customer_id ?? ''
  form.session_name = session.session_name
  Object.keys(answers).forEach(k => delete answers[k])
  session.answers.forEach(a => {
    const c = props.criteria.find(x => x.criterion_key === a.criterion_key)
    if (!c) return
    answers[a.criterion_key] = { label: a.selected_option_label, score: a.score, earned: a.earned }
  })
  flashMsg.value = { type: 'success', text: `Session "${session.session_name}" loaded.` }
  setTimeout(() => { flashMsg.value = null }, 3000)
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

const deleteSession = (id) => {
  if (!confirm('Delete this appraisal session?')) return
  router.delete(route('company.customer-credit.destroy', [props.company.id, id]), {
    preserveScroll: true,
    preserveState:  true,
    onSuccess: () => {
      localSessions.value = localSessions.value.filter(s => s.id !== id)
    },
    onError: () => {
      flashMsg.value = { type: 'error', text: 'Failed to delete.' }
    },
  })
}

// ── Helpers ────────────────────────────────────────────────────────────────
const resolveRating = (score) => {
  if (score >= 80) return 'Excellent'
  if (score >= 65) return 'Good'
  if (score >= 50) return 'Acceptable'
  if (score >= 35) return 'Marginal'
  return 'High Risk'
}

const ratingColor = (r) => ({ Excellent:'#34d399', Good:'#48C4D8', Acceptable:'#fbbf24', Marginal:'#f97316', 'High Risk':'#f87171' }[r] ?? 'var(--fv-text-label)')
const ratingBg    = (r) => ({ Excellent:'rgba(52,211,153,0.12)', Good:'rgba(72,196,216,0.12)', Acceptable:'rgba(251,191,36,0.12)', Marginal:'rgba(249,115,22,0.12)', 'High Risk':'rgba(248,113,113,0.12)' }[r] ?? 'rgba(27,53,88,0.5)')
const scoreBarColor = (s) => s >= 80 ? '#34d399' : s >= 50 ? 'var(--fv-blue)' : s >= 25 ? '#fbbf24' : '#f87171'

const ratingScale = [
  { label: 'Excellent',  range: '80–100%', color: '#34d399' },
  { label: 'Good',       range: '65–79%',  color: '#48C4D8' },
  { label: 'Acceptable', range: '50–64%',  color: '#fbbf24' },
  { label: 'Marginal',   range: '35–49%',  color: '#f97316' },
  { label: 'High Risk',  range: '0–34%',   color: '#f87171' },
]
</script>

<style scoped>
.btn-sm   { padding: 0.375rem 0.75rem; font-size: 0.875rem; border-radius: 0.5rem; }
.btn-teal { background: var(--fv-blue); color: #fff; font-weight: 500; transition: background 0.15s; cursor: pointer; }
.btn-teal:hover    { background: var(--fv-blue-hover); }
.btn-teal:disabled { opacity: 0.45; cursor: not-allowed; }
</style>