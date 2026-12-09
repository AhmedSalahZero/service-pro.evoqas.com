<template>
  <Head :title="`Opening Balances — ${plan.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background:var(--fv-bg); color:var(--fv-text-primary); position:relative;">

      <!-- ── PLAN NAV ── -->
      <PlanNav v-bind="planNav" />

      <!-- ── PAGE HEADER ── -->
      <div style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">

          <!-- Breadcrumb -->
          <div class="flex items-center gap-2 text-xs mb-4" style="color:var(--fv-gold);">
            <Link :href="`/companies/${company.id}/plans`">Plans</Link>
            <span style="color:var(--fv-border);">/</span>
            <span style="color:var(--fv-text-primary);">Opening Balances</span>
          </div>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-gold);">Opening Balance Sheet</span>
                <span :class="[
                  'text-xs px-2 py-0.5 rounded-full font-semibold',
                  isBalanced ? 'bg-green-900/60 text-green-300' : 'bg-amber-900/50 text-amber-300'
                ]">{{ isBalanced ? '✓ Balanced' : '⚠ Not Balanced' }}</span>
              </div>
              <h1 class="text-2xl font-bold" style="color:var(--fv-text-primary);">Opening Balances</h1>
              <p class="text-sm mt-0.5" style="color:var(--fv-text-muted);">
                {{ company.name }} · {{ plan.name }}
                <span v-if="asOfDate" class="ml-2 px-2 py-0.5 rounded text-xs font-medium"
                  style="background:var(--fv-gold-dim); color:var(--fv-gold); border:1px solid var(--fv-gold-border);">
                  As of {{ formatDisplayDate(asOfDate) }}
                </span>
              </p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <!-- Balance pill -->
              <div class="hidden md:flex items-center gap-4 rounded-lg px-4 py-2 text-xs"
                style="background:var(--fv-bg-card); border:1px solid var(--fv-border);">
                <span style="color:var(--fv-text-muted);">Assets:
                  <span class="font-bold" style="color:var(--fv-text-primary);">{{ fmt(totalAssets) }}</span>
                </span>
                <span style="color:var(--fv-text-muted);">L + E:
                  <span class="font-bold" :style="isBalanced ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-red, #f87171);'">{{ fmt(totalLiabilitiesPlusEquity) }}</span>
                </span>
              </div>

              <!-- Save -->
              <button @click="save" :disabled="saving || savingAndNext"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50 transition-colors"
                style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <!-- Save & Next -->
              <button @click="saveAndNext" :disabled="saving || savingAndNext"
                class="flex items-center gap-1.5 text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50 transition-colors"
                style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);">
                <svg v-if="savingAndNext" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save &amp; Next
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                  </svg>
                </template>
                <span class="text-xs font-normal opacity-60 ml-0.5">Financial Results</span>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ── BODY ── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Flash -->
        <div v-if="flash" class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm transition-all"
          :style="flash.type === 'success'
            ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:var(--zv-green, #34d399);'
            : 'background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.25); color:var(--zv-red, #f87171);'">
          {{ flash.message }}
        </div>

        <!-- ══════════════════════════════════════════════════════
             ASSETS CARD
        ═══════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-visible" style="background:var(--fv-bg-card); border:1px solid var(--fv-border);">

          <!-- Card header -->
          <div class="flex items-center justify-between px-6 py-3"
            style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border); border-radius:0.75rem 0.75rem 0 0;">
            <span class="text-sm font-bold" style="color:var(--fv-text-primary);">📦 ASSETS</span>
            <span class="text-sm font-bold" style="color:var(--zv-white, #ffffff);">{{ fmt(totalAssets) }}</span>
          </div>

          <!-- ─── NON-CURRENT ASSETS LABEL ─── -->
          <div class="px-6 py-2 text-xs font-bold uppercase tracking-widest"
            style="background:var(--fv-bg); color:var(--fv-gold); border-bottom:1px solid var(--fv-border);">
            Non-Current Assets
          </div>

          <!-- 1. FIXED ASSETS -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3" style="background:var(--fv-bg-card);">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-text-primary);">Fixed Assets</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">Net FA: {{ fmt(totalNetFA) }}</span>
                <button @click="addFixedAsset"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--fv-gold);">+ Add Asset</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!fixedAssets.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">
                No fixed assets — click + Add Asset
              </div>
              <div v-for="(fa, idx) in fixedAssets" :key="idx"
                class="rounded-xl p-4 mb-3 mt-2" style="background:var(--fv-bg); border:1px solid var(--fv-border);">
                <div class="flex items-center gap-3 mb-3">
                  <select v-model="fa.label"
                    class="flex-1 rounded-lg px-3 py-2 text-sm focus:outline-none transition-colors"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);">
                    <option value="">— Select Fixed Asset —</option>
                    <option v-for="opt in fixedAssetOptions" :key="opt" :value="opt">{{ opt }}</option>
                  </select>
                  <button @click="fixedAssets.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-primary);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-primary)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--fv-text-primary);">Gross Fixed Assets</label>
                    <input v-model.number="fa.gross_amount" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right focus:outline-none transition-colors"
                      style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--fv-text-primary);">Accumulated Dep.</label>
                    <input v-model.number="fa.accum_dep" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right focus:outline-none transition-colors"
                      style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--fv-text-primary);">Monthly Dep. Amount</label>
                    <input v-model.number="fa.monthly_dep" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right focus:outline-none transition-colors"
                      style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--fv-text-primary);">Remaining Dep. Months</label>
                    <input v-model.number="fa.dep_months_remaining" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right focus:outline-none transition-colors"
                      style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                  </div>
                </div>
                <div class="mt-2 flex justify-end">
                  <span class="text-xs" style="color:var(--fv-text-primary);">
                    Net FA:
                    <span class="font-bold ml-1" style="color:var(--fv-text-primary);">{{ fmt((fa.gross_amount||0) - (fa.accum_dep||0)) }}</span>
                  </span>
                </div>
              </div>
              <div v-if="fixedAssets.length" class="flex justify-end">
                <span class="text-xs" style="color:var(--fv-text-primary);">
                  Total Net FA: <span class="font-bold ml-1" style="color:var(--fv-text-primary);">{{ fmt(totalNetFA) }}</span>
                </span>
              </div>
            </div>
          </div>

          <!-- 2. LONG-TERM INVESTMENTS -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--zv-white, #ffffff);">Long-Term Investments</span>
                <span class="text-xs rounded-full px-2 py-0.5"
                  style="background:rgba(139,92,246,0.1); color:var(--zv-violet, #a78bfa); border:1px solid rgba(139,92,246,0.3);">Dividends → P&amp;L · Settlement → CF</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(sectionTotal(ltInvestments)) }}</span>
                <button @click="addLtInvestment"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:rgba(139,92,246,0.1); border:1px solid rgba(139,92,246,0.3); color:var(--zv-violet, #a78bfa);">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!ltInvestments.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">No long-term investments</div>
              <div v-for="(row, idx) in ltInvestments" :key="idx"
                class="rounded-xl p-4 mb-3 mt-2" style="background:var(--fv-bg); border:1px solid rgba(139,92,246,0.3);">
                <div class="flex items-center gap-3 mb-3">
                  <input v-model="row.label" type="text" placeholder="e.g. Equity in subsidiaries"
                    class="flex-1 rounded-lg px-3 py-2 text-sm focus:outline-none"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"/>
                  <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                    class="w-36 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                  <button @click="ltInvestments.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-muted)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                  <!-- Button 1 — Dividends (→ P&L Other Income + CF inflow) -->
                  <button @click="openModal('dividend', 'lt_investments', idx)"
                    :style="row.dividend_schedule?.length
                      ? 'background:var(--fv-gold-dim); border-color:var(--fv-gold); color:var(--fv-gold);'
                      : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                    class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                    💰 Dividends / Loss Schedule
                    <span v-if="row.dividend_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.dividend_schedule)) }})</span>
                  </button>
                  <!-- Button 2 — Settlement (→ CF inflow + reduces BS balance) -->
                  <button @click="openModal('settlement', 'lt_investments', idx)"
                    :style="row.settlement_schedule?.length
                      ? 'background:rgba(139,92,246,0.1); border-color:#7c3aed; color:var(--zv-violet, #a78bfa);'
                      : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                    class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                    📅 Settlement Schedule
                    <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
                </div>
                <p class="text-xs mt-2" style="color:var(--fv-text-muted);">
                  Dividends → P&amp;L Other Income &amp; Cash inflow · Settlement → Cash inflow &amp; reduces BS balance
                </p>
              </div>
            </div>
          </div>

          <!-- 3. OTHER LONG-TERM ASSETS -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-text-primary);">Other Long-Term Assets</span>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(sectionTotal(otherLtAssets)) }}</span>
                <button @click="addOtherLtAsset"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-muted);">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!otherLtAssets.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">No other long-term assets</div>
              <div v-for="(row, idx) in otherLtAssets" :key="idx" class="flex flex-wrap items-center gap-2 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Long-term prepayments"
                  class="flex-1 min-w-40 rounded-lg px-3 py-2 text-sm focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-36 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                <button @click="openModal('settlement', 'other_lt_assets', idx)"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : '']"
                  :style="row.settlement_schedule?.length
                    ? 'background:var(--fv-blue-dim); border-color:var(--fv-blue);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="otherLtAssets.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                  style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-muted)'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- 4. RIGHT OF USE ASSETS (IFRS 16) -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-text-primary);">Right of Use Assets (IFRS 16)</span>
                <span class="text-xs rounded-full px-2 py-0.5 font-medium"
                  style="background:var(--fv-gold-dim); color:var(--fv-gold); border:1px solid var(--fv-gold-border);">Amortization → P&amp;L &amp; B/S</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(sectionTotal(rouAssets)) }}</span>
                <button @click="addRouAsset"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!rouAssets.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">No right-of-use assets</div>
              <div v-for="(row, idx) in rouAssets" :key="idx" class="flex flex-wrap items-center gap-2 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Office Lease — Cairo HQ"
                  class="flex-1 min-w-40 rounded-lg px-3 py-2 text-sm focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-36 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                <button @click="openModal('amortization', 'rou_assets', idx)"
                  :style="row.amortization_schedule?.length
                    ? 'background:var(--fv-gold-dim); border-color:var(--fv-gold); color:var(--fv-gold);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                  📅 Amortization Schedule
                  <span v-if="row.amortization_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.amortization_schedule)) }})</span>
                </button>
                <button @click="rouAssets.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                  style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-muted)'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- ─── CURRENT ASSETS LABEL ─── -->
          <div class="px-6 py-2 text-xs font-bold uppercase tracking-widest"
            style="background:var(--fv-bg); color:var(--fv-gold); border-top:2px solid var(--fv-gold-border); border-bottom:1px solid var(--fv-border);">
            Current Assets
          </div>

          <!-- 5. CASH & BANK (first in current assets) -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="px-6 py-3">
              <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-blue);">Cash &amp; Bank</span>
              <span class="text-xs ml-2" style="color:var(--fv-text-muted);">Seeds opening cash balance in Cash Flow</span>
            </div>
            <div class="px-6 pb-4">
              <div class="flex items-center gap-3">
                <label class="text-sm flex-1" style="color:var(--fv-text-primary);">Cash &amp; Bank Balance</label>
                <input v-model.number="cashBank" type="number" min="0" placeholder="0"
                  class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border-focus); color:var(--zv-cyan, #48C4D8); font-weight:700;"/>
              </div>
            </div>
          </div>

          <!-- 6. ACCOUNTS RECEIVABLE -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--zv-white, #ffffff);">Accounts Receivable</span>
                <span class="text-xs rounded-full px-2 py-0.5"
                  style="background:var(--fv-blue-dim); color:var(--zv-amber, #e4b068); border:1px solid var(--fv-blue-border);">Affects B/S</span>
              </div>
              <span class="text-lg" style="color:var(--zv-white, #ffffff);">{{ fmt(accountsReceivable.amount || 0) }}</span>
            </div>
            <div class="px-6 pb-4">
              <div class="flex flex-wrap items-center gap-3">
                <input v-model.number="accountsReceivable.amount" type="number" min="0" placeholder="0"
                  class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border-focus); color:var(--zv-white, #ffffff); font-weight:700;"/>
                <button @click="openModal('settlement', 'accounts_receivable', 0)"
                  :style="accountsReceivable.settlement_schedule?.length
                    ? 'background:var(--fv-blue-dim); border-color:var(--fv-blue); color:var(--zv-white, #ffffff);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                  📅 Settlement Schedule
                  <span v-if="accountsReceivable.settlement_schedule?.length" class="ml-1 opacity-70">
                    ({{ fmt(scheduleTotal(accountsReceivable.settlement_schedule)) }})
                  </span>
                </button>
              </div>
            </div>
          </div>

          <!-- 7. NOTES RECEIVABLE -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--zv-white, #ffffff);">Notes Receivable</span>
                <span class="text-xs rounded-full px-2 py-0.5"
                  style="background:var(--fv-blue-dim); color:var(--zv-amber, #e4b068); border:1px solid var(--fv-blue-border);">Affects B/S</span>
              </div>
              <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(notesReceivable.amount || 0) }}</span>
            </div>
            <div class="px-6 pb-4">
              <div class="flex flex-wrap items-center gap-3">
                <input v-model.number="notesReceivable.amount" type="number" min="0" placeholder="0"
                  class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border-focus); color:var(--zv-white, #ffffff); font-weight:700;"/>
                <button @click="openModal('settlement', 'notes_receivable', 0)"
                  :style="notesReceivable.settlement_schedule?.length
                    ? 'background:var(--fv-blue-dim); border-color:var(--fv-blue); color:var(--fv-blue);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                  📅 Settlement Schedule
                  <span v-if="notesReceivable.settlement_schedule?.length" class="ml-1 opacity-70">
                    ({{ fmt(scheduleTotal(notesReceivable.settlement_schedule)) }})
                  </span>
                </button>
              </div>
            </div>
          </div>

          <!-- 8. OTHER DEBTORS -->
          <div>
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-text-muted);">Other Debtors</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(sectionTotal(otherDebtors)) }}</span>
                <button @click="addOtherDebtor"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-muted);">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!otherDebtors.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">No other debtors</div>
              <div v-for="(row, idx) in otherDebtors" :key="idx" class="flex flex-wrap items-center gap-2 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Staff loans, prepayments"
                  class="flex-1 min-w-40 rounded-lg px-3 py-2 text-sm focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-36 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                <button @click="openModal('settlement', 'other_debtors', idx)"
                  :style="row.settlement_schedule?.length
                    ? 'background:var(--fv-blue-dim); border-color:var(--fv-blue); color:var(--fv-blue);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="otherDebtors.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                  style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-muted)'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- Assets total footer -->
          <div class="flex justify-end px-6 py-3" style="border-top:1px solid var(--fv-border); background:var(--fv-bg);">
            <span class="text-xs" style="color:var(--fv-text-muted);">
              Total Assets: <span class="font-bold ml-1 text-sm" style="color:var(--zv-green, #34d399);">{{ fmt(totalAssets) }}</span>
            </span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════
             LIABILITIES CARD
        ═══════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-visible" style="background:var(--fv-bg-card); border:1px solid var(--fv-border);">
          <div class="flex items-center justify-between px-6 py-3"
            style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border); border-radius:0.75rem 0.75rem 0 0;">
            <span class="text-sm font-bold" style="color:var(--fv-text-primary);">💳 LIABILITIES</span>
            <span class="text-sm font-bold" style="color:var(--zv-red, #f87171);">{{ fmt(totalLiabilities) }}</span>
          </div>

          <!-- ─── CURRENT LIABILITIES LABEL ─── -->
          <div class="px-6 py-2 text-xs font-bold uppercase tracking-widest"
            style="background:var(--fv-bg); color:var(--fv-gold); border-bottom:1px solid var(--fv-border);">
            Current Liabilities
          </div>

          <!-- 1. ODA OUTSTANDING BALANCE -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="px-6 py-3">
              <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-text-muted);">ODA Outstanding Balance</span>
            </div>
            <div class="px-6 pb-4">
              <div class="flex items-center gap-3">
                <label class="text-sm flex-1" style="color:var(--fv-text-primary);">ODA Balance</label>
                <input v-model.number="odaAmount" type="number" min="0" placeholder="0"
                  class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:700;"/>
              </div>
            </div>
          </div>

          <!-- 2. ACCOUNTS PAYABLE -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--zv-white, #ffffff);">Accounts Payable</span>
                <span class="text-xs rounded-full px-2 py-0.5 font-medium"
                  style="background:var(--fv-gold-dim); color:var(--fv-gold); border:1px solid var(--fv-gold-border);">Affects B/S</span>
              </div>
              <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(accountsPayable.amount || 0) }}</span>
            </div>
            <div class="px-6 pb-4">
              <div class="flex flex-wrap items-center gap-3">
                <input v-model.number="accountsPayable.amount" type="number" min="0" placeholder="0"
                  class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-gold-border); color:var(--zv-white, #ffffff); font-weight:700;"/>
                <button @click="openModal('settlement', 'accounts_payable', 0)"
                  :style="accountsPayable.settlement_schedule?.length
                    ? 'background:var(--fv-gold-dim); border-color:var(--fv-gold); color:var(--fv-gold);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                  📅 Settlement Schedule
                  <span v-if="accountsPayable.settlement_schedule?.length" class="ml-1 opacity-70">
                    ({{ fmt(scheduleTotal(accountsPayable.settlement_schedule)) }})
                  </span>
                </button>
              </div>
            </div>
          </div>

          <!-- 3. NOTES PAYABLE -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--zv-white, #ffffff);">Notes Payable</span>
                <span class="text-xs rounded-full px-2 py-0.5 font-medium"
                  style="background:var(--fv-gold-dim); color:var(--fv-gold); border:1px solid var(--fv-gold-border);">Affects B/S</span>
              </div>
              <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(notesPayable.amount || 0) }}</span>
            </div>
            <div class="px-6 pb-4">
              <div class="flex flex-wrap items-center gap-3">
                <input v-model.number="notesPayable.amount" type="number" min="0" placeholder="0"
                  class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-gold-border); color:var(--zv-cyan, #48C4D8); font-weight:700;"/>
                <button @click="openModal('settlement', 'notes_payable', 0)"
                  :style="notesPayable.settlement_schedule?.length
                    ? 'background:var(--fv-gold-dim); border-color:var(--fv-gold); color:var(--fv-gold);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                  📅 Settlement Schedule
                  <span v-if="notesPayable.settlement_schedule?.length" class="ml-1 opacity-70">
                    ({{ fmt(scheduleTotal(notesPayable.settlement_schedule)) }})
                  </span>
                </button>
              </div>
            </div>
          </div>

          <!-- 4. OTHER CREDITORS -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--zv-white, #ffffff);">Other Creditors</span>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(sectionTotal(otherCreditors)) }}</span>
                <button @click="addOtherCreditor"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-muted);">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!otherCreditors.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">No other creditors</div>
              <div v-for="(row, idx) in otherCreditors" :key="idx" class="flex flex-wrap items-center gap-2 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Accrued expenses"
                  class="flex-1 min-w-40 rounded-lg px-3 py-2 text-sm focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-36 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                <button @click="openModal('settlement', 'other_creditors', idx)"
                  :style="row.settlement_schedule?.length
                    ? 'background:var(--fv-blue-dim); border-color:var(--fv-blue); color:var(--fv-blue);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="otherCreditors.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                  style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-muted)'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- ─── NON-CURRENT LIABILITIES LABEL ─── -->
          <div class="px-6 py-2 text-xs font-bold uppercase tracking-widest"
            style="background:var(--fv-bg); color:var(--fv-gold); border-top:2px solid var(--fv-gold-border); border-bottom:1px solid var(--fv-border);">
            Non-Current Liabilities
          </div>

          <!-- 5. LEASE RENT LIABILITIES (IFRS 16) -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-text-primary);">Lease Rent Liabilities (IFRS 16)</span>
                <span class="text-xs rounded-full px-2 py-0.5 font-medium"
                  style="background:var(--fv-gold-dim); color:var(--fv-gold); border:1px solid var(--fv-gold-border);">Affects B/S</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(sectionTotal(leaseRentLiabilities)) }}</span>
                <button @click="addLeaseRentLiability"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!leaseRentLiabilities.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">No lease liabilities</div>
              <div v-for="(row, idx) in leaseRentLiabilities" :key="idx"
                class="rounded-xl p-4 mb-3 mt-2" style="background:var(--fv-bg); border:1px solid var(--fv-gold-border);">
                <div class="flex items-center gap-3 mb-3">
                  <input v-model="row.label" type="text" placeholder="e.g. Office lease liability"
                    class="flex-1 rounded-lg px-3 py-2 text-sm focus:outline-none"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"/>
                  <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                    class="w-36 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                  <button @click="leaseRentLiabilities.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-muted)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                  <button @click="openModal('settlement', 'lease_rent_liabilities', idx)"
                    :style="row.rent_schedule?.length
                      ? 'background:var(--fv-gold-dim); border-color:var(--fv-gold); color:var(--fv-gold);'
                      : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                    class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                    📅 Rent Payment Schedule
                    <span v-if="row.rent_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.rent_schedule)) }})</span>
                  </button>
                  <button @click="openModal('interest', 'lease_rent_liabilities', idx)"
                    :style="row.interest_schedule?.length
                      ? 'background:rgba(139,92,246,0.1); border-color:#7c3aed; color:var(--zv-violet, #a78bfa);'
                      : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                    class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                    💰 Interest Schedule
                    <span v-if="row.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- 6. LONG-TERM BANK LOANS -->
          <div style="border-bottom:1px solid var(--fv-border);">
            <div class="flex items-center justify-between px-6 py-3">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-text-primary);">Long-Term Bank Loans</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(sectionTotal(ltBankLoans)) }}</span>
                <button @click="addLtBankLoan"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--fv-blue);">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!ltBankLoans.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">No long-term bank loans</div>
              <div v-for="(row, idx) in ltBankLoans" :key="idx"
                class="rounded-xl p-4 mb-3 mt-2" style="background:var(--fv-bg); border:1px solid var(--fv-blue-border);">
                <div class="flex items-center gap-3 mb-3">
                  <input v-model="row.label" type="text" placeholder="e.g. Bank Misr Term Loan"
                    class="flex-1 rounded-lg px-3 py-2 text-sm focus:outline-none"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"/>
                  <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                    class="w-36 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                  <button @click="ltBankLoans.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-muted)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
                <!-- Two schedule buttons — Principal Installment + Interest -->
                <div class="flex flex-wrap items-center gap-2">
                  <button @click="openModal('installment', 'lt_bank_loans', idx)"
                    :style="row.installment_schedule?.length
                      ? 'background:var(--fv-blue-dim); border-color:var(--fv-blue); color:var(--fv-blue);'
                      : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                    class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                    📅 Principal Installment Schedule
                    <span v-if="row.installment_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.installment_schedule)) }})</span>
                  </button>
                  <button @click="openModal('interest', 'lt_bank_loans', idx)"
                    :style="row.interest_schedule?.length
                      ? 'background:rgba(139,92,246,0.1); border-color:#7c3aed; color:var(--zv-violet, #a78bfa);'
                      : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                    class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                    💰 Interest Payment Schedule
                    <span v-if="row.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- 7. OTHER LONG-TERM LIABILITIES -->
          <div>
            <div class="flex items-center justify-between px-6 py-3">
              <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--fv-text-primary);">Other Long-Term Liabilities</span>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:var(--fv-text-muted);">{{ fmt(sectionTotal(otherLtLiabilities)) }}</span>
                <button @click="addOtherLtLiability"
                  class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-muted);">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!otherLtLiabilities.length" class="text-center py-3 text-sm" style="color:var(--fv-border);">No other long-term liabilities</div>
              <div v-for="(row, idx) in otherLtLiabilities" :key="idx" class="flex flex-wrap items-center gap-2 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Deferred tax liability"
                  class="flex-1 min-w-40 rounded-lg px-3 py-2 text-sm focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-36 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:600;"/>
                <button @click="openModal('settlement', 'other_lt_liabilities', idx)"
                  :style="row.settlement_schedule?.length
                    ? 'background:var(--fv-blue-dim); border-color:var(--fv-blue); color:var(--fv-blue);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="otherLtLiabilities.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                  style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='var(--fv-bg-card)'; $event.currentTarget.style.color='var(--fv-text-muted)'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- Liabilities total footer -->
          <div class="flex justify-end px-6 py-3" style="border-top:1px solid var(--fv-border); background:var(--fv-bg);">
            <span class="text-xs" style="color:var(--fv-text-muted);">
              Total Liabilities: <span class="font-bold ml-1 text-sm" style="color:var(--zv-red, #f87171);">{{ fmt(totalLiabilities) }}</span>
            </span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════
             SHAREHOLDERS' EQUITY CARD
        ═══════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-visible" style="background:var(--fv-bg-card); border:1px solid var(--fv-border);">
          <div class="flex items-center justify-between px-6 py-3"
            style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border); border-radius:0.75rem 0.75rem 0 0;">
            <span class="text-sm font-bold" style="color:var(--fv-text-primary);">🏛 SHAREHOLDERS' EQUITY</span>
            <span class="text-sm font-bold" style="color:var(--zv-violet, #818cf8);">{{ fmt(totalEquity) }}</span>
          </div>

          <div class="px-6 py-5 space-y-4">

            <!-- Paid-up Capital -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm font-medium" style="color:var(--fv-text-primary);">Paid-up Capital</span>
                <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Seeds initial equity in Balance Sheet</p>
              </div>
              <input v-model.number="equity.paid_up_capital" type="number" min="0" placeholder="0"
                class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:700;"/>
            </div>

            <div class="h-px" style="background:var(--fv-border);"></div>

            <!-- Legal Reserve -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm font-medium" style="color:var(--fv-text-primary);">Legal Reserve (Carried Forward)</span>
                <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Pre-existing balance — plan adds 5% of annual profit until 50% of paid-up capital</p>
              </div>
              <input v-model.number="equity.legal_reserve" type="number" min="0" placeholder="0"
                class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:700;"/>
            </div>

            <div class="h-px" style="background:var(--fv-border);"></div>

            <!-- General Reserve -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm font-medium" style="color:var(--fv-text-primary);">General Reserve</span>
                <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Board-approved discretionary reserve</p>
              </div>
              <input v-model.number="equity.general_reserve" type="number" min="0" placeholder="0"
                class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:700;"/>
            </div>

            <div class="h-px" style="background:var(--fv-border);"></div>

            <!-- Retained Earnings -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm font-medium" style="color:var(--fv-text-primary);">Retained Earnings (Carried Forward)</span>
                <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Cumulative profits from prior periods — can be negative</p>
              </div>
              <div class="flex items-center gap-2">
                <input v-model.number="equity.retained_earnings" type="number" placeholder="0"
                  class="w-52 rounded-lg px-3 py-2.5 text-sm text-right focus:outline-none transition-colors"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--zv-cyan, #48C4D8); font-weight:700;"/>
                <button @click="openModal('dividends', 'retained_earnings', 0)"
                  :style="equity.retained_earnings_dividend_schedule?.length
                    ? 'background:var(--fv-gold-dim); border-color:var(--fv-gold); color:var(--fv-gold);'
                    : 'background:transparent; border-color:var(--fv-border); color:var(--fv-text-muted);'"
                  class="text-xs px-3 py-1.5 rounded-lg border transition-colors whitespace-nowrap">
                  💰 Dividend Distribution
                  <span v-if="equity.retained_earnings_dividend_schedule?.length" class="ml-1 opacity-70">
                    ({{ fmt(scheduleTotal(equity.retained_earnings_dividend_schedule)) }})
                  </span>
                </button>
              </div>
            </div>

          </div>

          <!-- Equity total footer -->
          <div class="flex justify-end px-6 py-3" style="border-top:1px solid var(--fv-border); background:var(--fv-bg);">
            <span class="text-xs" style="color:var(--fv-text-muted);">
              Total Equity: <span class="font-bold ml-1 text-sm" style="color:var(--zv-violet, #818cf8);">{{ fmt(totalEquity) }}</span>
            </span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════
             BALANCE CHECK BANNER
        ═══════════════════════════════════════════════════════ -->
        <div :style="isBalanced
            ? 'background:rgba(16,185,129,0.06); border:1px solid rgba(16,185,129,0.28);'
            : 'background:rgba(239,68,68,0.06); border:1px solid rgba(239,68,68,0.28);'"
          class="rounded-xl px-6 py-4 flex items-center justify-between">
          <div class="flex items-center gap-3">
            <span class="text-2xl">{{ isBalanced ? '✅' : '⚠️' }}</span>
            <div>
              <p class="text-sm font-bold" :style="isBalanced ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-red, #f87171);'">
                {{ isBalanced ? 'Balance sheet is balanced' : 'Balance sheet does not balance' }}
              </p>
              <p class="text-xs mt-0.5" :style="isBalanced ? 'color:rgba(52,211,153,0.6);' : 'color:rgba(248,113,113,0.6);'">
                <template v-if="isBalanced">Total Assets = Total Liabilities + Total Equity</template>
                <template v-else>Difference: {{ fmt(Math.abs(balanceDiff)) }} — please review your figures</template>
              </p>
            </div>
          </div>
          <div class="text-right text-xs space-y-1">
            <div style="color:var(--fv-text-muted);">Assets: <span class="font-bold" style="color:var(--fv-text-primary);">{{ fmt(totalAssets) }}</span></div>
            <div style="color:var(--fv-text-muted);">Liabilities + Equity: <span class="font-bold" :style="isBalanced ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-red, #f87171);'">{{ fmt(totalLiabilitiesPlusEquity) }}</span></div>
          </div>
        </div>

        <!-- Save error -->
        <div v-if="saveError" class="rounded-lg px-4 py-3 text-sm"
          style="background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.28); color:var(--zv-red, #f87171);">
          ⚠ {{ saveError }}
        </div>

      </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════
         SCHEDULE MODAL
    ═══════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="modal.open"
        class="fixed inset-0 flex items-center justify-center"
        style="background:rgba(0,0,0,0.75); z-index:9999;">
        <div class="rounded-2xl shadow-2xl w-full max-w-2xl mx-4 max-h-[82vh] flex flex-col"
          style="background:#003760; border:1px solid var(--fv-border);">

          <!-- Modal header -->
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--fv-border);">
            <div>
              <p class="text-base font-bold" style="color:var(--fv-text-primary);">{{ modal.title }}</p>
              <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">
                Opening balance:
                <span class="font-semibold" style="color:var(--fv-text-primary);">{{ fmt(modal.rowAmount) }}</span>
                &nbsp;·&nbsp;
                Scheduled:
                <span class="font-semibold"
                  :style="scheduledMatchesBalance ? 'color:var(--zv-white, #ffffff);' : 'color:var(--zv-white, #ffffff);'">
                  {{ fmt(modalScheduledTotal) }}
                </span>
                <span v-if="!scheduledMatchesBalance && modal.rowAmount > 0"
                  class="ml-2 text-xs" style="color:var(--fv-gold);">
                  ({{ fmt(Math.abs(modal.rowAmount - modalScheduledTotal)) }} remaining)
                </span>
              </p>
            </div>
            <button @click="modal.open = false"
              class="w-8 h-8 flex items-center justify-center rounded-lg transition-colors"
              style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--zv-white, #ffffff);">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <!-- Month grid -->
          <div class="overflow-y-auto flex-1 px-6 py-4">
            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
              <div v-for="(slot, i) in modal.slots" :key="i">
                <label class="block text-xs mb-1" style="color:var(--zv-white, #ffffff);">{{ slot.display ?? slot.month }}</label>
                <input v-model.number="slot.amount" type="number" min="0" placeholder="0"
                  class="w-full rounded-lg px-3 py-2 text-sm text-right focus:outline-none transition-colors"
                  style="background:var(--zv-cyan, #48C4D8); border:1px solid var(--fv-border); color:#000000; font-weight:600;"/>
              </div>
            </div>
          </div>

          <!-- Modal footer -->
          <div class="flex items-center justify-between px-6 py-4" style="border-top:1px solid var(--fv-border);">
            <button @click="clearModal"
              class="text-xs px-3 py-1.5 rounded-lg transition-colors"
              style="background:transparent; border:1px solid var(--fv-border); color:var(--fv-text-muted);">
              Clear All
            </button>
            <div class="flex items-center gap-3">
              <span class="text-xs" style="color:var(--fv-text-muted);">
                Total: <span class="font-bold ml-1"
                  :style="scheduledMatchesBalance ? 'color:var(--zv-green, #34d399);' : 'color:var(--fv-gold);'">
                  {{ fmt(modalScheduledTotal) }}
                </span>
              </span>
              <button @click="saveModal"
                class="text-sm font-semibold px-5 py-2 rounded-lg transition-colors"
                style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);">
                Apply Schedule
              </button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ── Props ─────────────────────────────────────────────────────────────────
const props = defineProps({
  company:          { type: Object, required: true },
  plan:             { type: Object, required: true },
  asOfDate:         { type: String, default: null },
  planMonths:       { type: Array,  default: () => [] },
  fixedAssetOptions:{ type: Array,  default: () => [] },
  savedData:        { type: Object, default: null },
  planNav:          { type: Object, required: true },
})

// ── UI state ──────────────────────────────────────────────────────────────
const saving        = ref(false)
const savingAndNext = ref(false)
const saveError     = ref('')
const flash         = ref(null)

// ── ASSETS — Non-Current ──────────────────────────────────────────────────

const fixedAssets = ref(
  (props.savedData?.fixed_assets ?? []).map(r => ({ ...r }))
)

const ltInvestments = ref(
  (props.savedData?.lt_investments ?? []).map(r => ({ ...r }))
)

const otherLtAssets = ref(
  (props.savedData?.other_lt_assets ?? []).map(r => ({ ...r }))
)

const rouAssets = ref(
  (props.savedData?.rou_assets ?? []).map(r => ({ ...r }))
)

// ── ASSETS — Current ──────────────────────────────────────────────────────

const cashBank = ref(props.savedData?.cash_bank ?? 0)

const accountsReceivable = ref({
  amount:              props.savedData?.accounts_receivable?.amount              ?? 0,
  settlement_schedule: props.savedData?.accounts_receivable?.settlement_schedule ?? [],
})

const notesReceivable = ref({
  amount:              props.savedData?.notes_receivable?.amount              ?? 0,
  settlement_schedule: props.savedData?.notes_receivable?.settlement_schedule ?? [],
})

const otherDebtors = ref(
  (props.savedData?.other_debtors ?? []).map(r => ({ ...r }))
)

// ── LIABILITIES — Current ────────────────────────────────────────────────

const odaAmount = ref(props.savedData?.oda_amount ?? 0)

const accountsPayable = ref({
  amount:              props.savedData?.accounts_payable?.amount              ?? 0,
  settlement_schedule: props.savedData?.accounts_payable?.settlement_schedule ?? [],
})

const notesPayable = ref({
  amount:              props.savedData?.notes_payable?.amount              ?? 0,
  settlement_schedule: props.savedData?.notes_payable?.settlement_schedule ?? [],
})

const otherCreditors = ref(
  (props.savedData?.other_creditors ?? []).map(r => ({ ...r }))
)

// ── LIABILITIES — Non-Current ────────────────────────────────────────────

const leaseRentLiabilities = ref(
  (props.savedData?.lease_rent_liabilities ?? []).map(r => ({ ...r }))
)

const ltBankLoans = ref(
  (props.savedData?.lt_bank_loans ?? []).map(r => ({ ...r }))
)

const otherLtLiabilities = ref(
  (props.savedData?.other_lt_liabilities ?? []).map(r => ({ ...r }))
)

// ── EQUITY ────────────────────────────────────────────────────────────────

const equity = ref({
  paid_up_capital:                    props.savedData?.equity?.paid_up_capital    ?? 0,
  legal_reserve:                      props.savedData?.equity?.legal_reserve       ?? 0,
  general_reserve:                    props.savedData?.equity?.general_reserve     ?? 0,
  retained_earnings:                  props.savedData?.equity?.retained_earnings   ?? 0,
  retained_earnings_dividend_schedule: props.savedData?.equity?.retained_earnings_dividend_schedule ?? [],
})

// ── Add-row helpers ───────────────────────────────────────────────────────

function addFixedAsset()        { fixedAssets.value.push({ label: '', gross_amount: 0, accum_dep: 0, monthly_dep: 0, dep_months_remaining: 0 }) }
function addLtInvestment()      { ltInvestments.value.push({ label: '', amount: 0, dividend_schedule: [], settlement_schedule: [] }) }
function addOtherLtAsset()      { otherLtAssets.value.push({ label: '', amount: 0, settlement_schedule: [] }) }
function addRouAsset()          { rouAssets.value.push({ label: '', amount: 0, amortization_schedule: [] }) }
function addOtherDebtor()       { otherDebtors.value.push({ label: '', amount: 0, settlement_schedule: [] }) }
function addOtherCreditor()     { otherCreditors.value.push({ label: '', amount: 0, settlement_schedule: [] }) }
function addLeaseRentLiability(){ leaseRentLiabilities.value.push({ label: '', amount: 0, rent_schedule: [], interest_schedule: [] }) }
function addLtBankLoan()        { ltBankLoans.value.push({ label: '', amount: 0, installment_schedule: [], interest_schedule: [] }) }
function addOtherLtLiability()  { otherLtLiabilities.value.push({ label: '', amount: 0, settlement_schedule: [] }) }

// ── Helpers ───────────────────────────────────────────────────────────────

function sectionTotal(arr) {
  return (arr || []).reduce((s, r) => s + (parseFloat(r.amount) || 0), 0)
}

function scheduleTotal(schedule) {
  return (schedule || []).reduce((s, sl) => s + (parseFloat(sl.amount) || 0), 0)
}

function fmt(val) {
  if (val === null || val === undefined) return '—'
  const n = parseFloat(val)
  if (isNaN(n)) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function formatDisplayDate(dateStr) {
  if (!dateStr) return ''
  const d = new Date(dateStr + 'T00:00:00')
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
}

function buildMonthSlots() {
  return props.planMonths.map(m => {
    const [year, mon] = m.split('-')
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
    const label = (months[parseInt(mon) - 1] ?? mon) + ' ' + year
    return { month: m, display: label, amount: 0 }
  })
}

// ── Computed totals ───────────────────────────────────────────────────────

const totalNetFA = computed(() =>
  fixedAssets.value.reduce((s, fa) =>
    s + ((parseFloat(fa.gross_amount) || 0) - (parseFloat(fa.accum_dep) || 0)), 0)
)

const totalAssets = computed(() =>
  totalNetFA.value +
  sectionTotal(ltInvestments.value) +
  sectionTotal(otherLtAssets.value) +
  sectionTotal(rouAssets.value) +
  // Current assets
  (parseFloat(cashBank.value) || 0) +
  (parseFloat(accountsReceivable.value.amount) || 0) +
  (parseFloat(notesReceivable.value.amount) || 0) +
  sectionTotal(otherDebtors.value)
)

const totalLiabilities = computed(() =>
  (parseFloat(odaAmount.value) || 0) +
  (parseFloat(accountsPayable.value.amount) || 0) +
  (parseFloat(notesPayable.value.amount) || 0) +
  sectionTotal(otherCreditors.value) +
  sectionTotal(leaseRentLiabilities.value) +
  sectionTotal(ltBankLoans.value) +
  sectionTotal(otherLtLiabilities.value)
)

const totalEquity = computed(() =>
  (parseFloat(equity.value.paid_up_capital)   || 0) +
  (parseFloat(equity.value.legal_reserve)     || 0) +
  (parseFloat(equity.value.general_reserve)   || 0) +
  (parseFloat(equity.value.retained_earnings) || 0)
)

const totalLiabilitiesPlusEquity = computed(() =>
  totalLiabilities.value + totalEquity.value
)

const balanceDiff = computed(() =>
  totalAssets.value - totalLiabilitiesPlusEquity.value
)

const isBalanced = computed(() => Math.abs(balanceDiff.value) < 1)

// ── MODAL SYSTEM ──────────────────────────────────────────────────────────

const modal = ref({
  open:      false,
  title:     '',
  rowAmount: 0,
  slots:     [],
  _section:  '',
  _idx:      null,
  _schedKey: '',
})

const modalScheduledTotal = computed(() =>
  (modal.value.slots || []).reduce((s, sl) => s + (parseFloat(sl.amount) || 0), 0)
)

const scheduledMatchesBalance = computed(() =>
  Math.abs(modalScheduledTotal.value - (modal.value.rowAmount || 0)) < 1
)

function openModal(type, section, idx) {
  let row, schedKey, rowAmount, title

  if (section === 'lt_investments') {
    row       = ltInvestments.value[idx]
    schedKey  = type === 'dividend' ? 'dividend_schedule' : 'settlement_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label || 'Investment'} — ${type === 'dividend' ? 'Dividends / Loss Schedule (P&L + CF)' : 'Settlement Schedule (CF + BS)'}`

  } else if (section === 'other_lt_assets') {
    row       = otherLtAssets.value[idx]
    schedKey  = 'settlement_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label || 'Asset'} — Settlement Schedule`

  } else if (section === 'rou_assets') {
    row       = rouAssets.value[idx]
    schedKey  = 'amortization_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label || 'ROU Asset'} — Amortization Schedule (P&L + BS)`

  } else if (section === 'other_debtors') {
    row       = otherDebtors.value[idx]
    schedKey  = 'settlement_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label || 'Debtor'} — Settlement Schedule`

  } else if (section === 'accounts_receivable') {
    row       = accountsReceivable.value
    schedKey  = 'settlement_schedule'
    rowAmount = accountsReceivable.value.amount || 0
    title     = 'Accounts Receivable — Settlement Schedule'

  } else if (section === 'notes_receivable') {
    row       = notesReceivable.value
    schedKey  = 'settlement_schedule'
    rowAmount = notesReceivable.value.amount || 0
    title     = 'Notes Receivable — Settlement Schedule'

  } else if (section === 'accounts_payable') {
    row       = accountsPayable.value
    schedKey  = 'settlement_schedule'
    rowAmount = accountsPayable.value.amount || 0
    title     = 'Accounts Payable — Settlement Schedule'

  } else if (section === 'notes_payable') {
    row       = notesPayable.value
    schedKey  = 'settlement_schedule'
    rowAmount = notesPayable.value.amount || 0
    title     = 'Notes Payable — Settlement Schedule'

  } else if (section === 'other_creditors') {
    row       = otherCreditors.value[idx]
    schedKey  = 'settlement_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label || 'Creditor'} — Settlement Schedule`

  } else if (section === 'lease_rent_liabilities') {
    row       = leaseRentLiabilities.value[idx]
    schedKey  = type === 'interest' ? 'interest_schedule' : 'rent_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label || 'Lease'} — ${type === 'interest' ? 'Interest Schedule' : 'Rent Payment Schedule'}`

  } else if (section === 'lt_bank_loans') {
    row       = ltBankLoans.value[idx]
    schedKey  = type === 'interest' ? 'interest_schedule' : 'installment_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label || 'Loan'} — ${type === 'interest' ? 'Interest Payment Schedule' : 'Principal Installment Schedule'}`

  } else if (section === 'other_lt_liabilities') {
    row       = otherLtLiabilities.value[idx]
    schedKey  = 'settlement_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label || 'Liability'} — Settlement Schedule`

  } else if (section === 'retained_earnings') {
    row       = equity.value
    schedKey  = 'retained_earnings_dividend_schedule'
    rowAmount = equity.value.retained_earnings || 0
    title     = 'Retained Earnings — Dividend Distribution Schedule'

  } else {
    return
  }

  const slots = buildMonthSlots()
  const existing = row[schedKey] || []
  existing.forEach(s => {
    const slot = slots.find(sl => sl.month === s.month)
    if (slot) slot.amount = s.amount
  })

  modal.value = { open: true, title, rowAmount, slots, _section: section, _idx: idx, _schedKey: schedKey }
}

function saveModal() {
  const { _section, _idx, _schedKey, slots } = modal.value
  const nonZero = slots
    .filter(sl => (parseFloat(sl.amount) || 0) > 0)
    .map(sl => ({ month: sl.month, amount: parseFloat(sl.amount) }))

  function writeBack(row) { row[_schedKey] = nonZero }

  if      (_section === 'lt_investments')          writeBack(ltInvestments.value[_idx])
  else if (_section === 'other_lt_assets')         writeBack(otherLtAssets.value[_idx])
  else if (_section === 'rou_assets')              writeBack(rouAssets.value[_idx])
  else if (_section === 'other_debtors')           writeBack(otherDebtors.value[_idx])
  else if (_section === 'accounts_receivable')     writeBack(accountsReceivable.value)
  else if (_section === 'notes_receivable')        writeBack(notesReceivable.value)
  else if (_section === 'accounts_payable')        writeBack(accountsPayable.value)
  else if (_section === 'notes_payable')           writeBack(notesPayable.value)
  else if (_section === 'other_creditors')         writeBack(otherCreditors.value[_idx])
  else if (_section === 'lease_rent_liabilities')  writeBack(leaseRentLiabilities.value[_idx])
  else if (_section === 'lt_bank_loans')           writeBack(ltBankLoans.value[_idx])
  else if (_section === 'other_lt_liabilities')    writeBack(otherLtLiabilities.value[_idx])
  else if (_section === 'retained_earnings')       writeBack(equity.value)

  modal.value.open = false
}

function clearModal() {
  modal.value.slots.forEach(sl => { sl.amount = 0 })
}

// ── Build payload ─────────────────────────────────────────────────────────

function buildPayload() {
  return {
    notes:    null,
    // Assets — Non-Current
    fixed_assets:    fixedAssets.value.map(fa => ({
      label:               fa.label || '',
      gross_amount:        parseFloat(fa.gross_amount) || 0,
      accum_dep:           parseFloat(fa.accum_dep) || 0,
      monthly_dep:         parseFloat(fa.monthly_dep) || 0,
      dep_months_remaining: parseInt(fa.dep_months_remaining) || 0,
    })),
    lt_investments:  ltInvestments.value,
    other_lt_assets: otherLtAssets.value,
    rou_assets:      rouAssets.value,
    // Assets — Current
    cash_bank:           parseFloat(cashBank.value) || 0,
    accounts_receivable: accountsReceivable.value,
    notes_receivable:    notesReceivable.value,
    other_debtors:       otherDebtors.value,
    // Liabilities — Current
    oda_amount:      parseFloat(odaAmount.value) || 0,
    accounts_payable: accountsPayable.value,
    notes_payable:   notesPayable.value,
    other_creditors: otherCreditors.value,
    // Liabilities — Non-Current
    lease_rent_liabilities: leaseRentLiabilities.value,
    lt_bank_loans:          ltBankLoans.value,
    other_lt_liabilities:   otherLtLiabilities.value,
    // Equity
    equity: equity.value,
    // Summary totals
    totals: {
      total_assets:      totalAssets.value,
      total_liabilities: totalLiabilities.value,
      total_equity:      totalEquity.value,
      total_net_fa:      totalNetFA.value,
    },
    is_balanced: isBalanced.value,
  }
}

// ── Save ──────────────────────────────────────────────────────────────────

async function doSave() {
  const xsrfCookie = document.cookie.split(';')
    .map(c => c.trim())
    .find(c => c.startsWith('XSRF-TOKEN='))
  const xsrfToken = xsrfCookie
    ? decodeURIComponent(xsrfCookie.split('=').slice(1).join('='))
    : ''

  const res = await fetch(
    `/companies/${props.company.id}/plans/${props.plan.id}/opening-balance`,
    {
      method:  'POST',
      headers: {
        'Content-Type':     'application/json',
        'Accept':           'application/json',
        'X-XSRF-TOKEN':     xsrfToken,
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify(buildPayload()),
    }
  )

  const data = await res.json().catch(() => ({}))
  if (!res.ok || !data.success) {
    throw new Error(data.message || `Server error (${res.status})`)
  }
  return data
}

async function save() {
  saving.value    = true
  saveError.value = ''
  try {
    await doSave()
    flash.value = { type: 'success', message: 'Opening balance saved successfully.' }
    setTimeout(() => { flash.value = null }, 3500)
  } catch (e) {
    saveError.value = e.message
  } finally {
    saving.value = false
  }
}

async function saveAndNext() {
  savingAndNext.value = true
  saveError.value     = ''
  try {
    const data = await doSave()
    window.location.href = data.redirect ||
      `/companies/${props.company.id}/plans/${props.plan.id}/results`
  } catch (e) {
    saveError.value = e.message
  } finally {
    savingAndNext.value = false
  }
}
</script>