<template>
  <Head :title="`Fixed Assets (General) — ${plan.name}`" />
  <AuthenticatedLayout>

    <!-- ── PLAN NAV ─────────────────────────────────────────────── -->
    <PlanNav v-bind="planNav" />

    <!-- ── MODIFIED PLAN: closed months ─────────────────────────── -->
    <div v-if="lockedMonths.length" class="px-4 sm:px-6 lg:px-8 pt-3">
      <div class="rounded-lg px-4 py-2.5 text-xs flex items-center gap-2"
        style="background:rgba(148,163,184,0.10); border:1px solid var(--fv-border); color:var(--fv-text-muted);">
        <span>🔒</span>
        <span>
          This is a Modified plan. The first {{ lockedMonths.length }} months are closed as actuals and are not shown here.
          You work on the remaining months only, and the totals below cover those months.
        </span>
      </div>
    </div>


    <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
    <div style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
      <div class="w-full px-4 sm:px-6 lg:px-8 py-5">

        <!-- Breadcrumb -->
        <div class="flex items-center gap-2 mb-3 text-xs" style="color:var(--fv-gold);">
          <Link :href="`/companies/${company.id}/plans`">Plans</Link>
          <span style="color:var(--fv-border);">/</span>
          <span style="color:var(--fv-text-muted);">{{ plan.name }}</span>
          <span style="color:var(--fv-border);">/</span>
          <span>Fixed Assets — General</span>
        </div>

        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
          <div>
            <div class="flex items-center gap-2 mb-1">
              <span class="fv-tag">FIXED ASSETS</span>
              <span v-if="calcRows.length > 0" class="fv-tag-gold">CALCULATED</span>
            </div>
            <h1 class="text-xl font-bold" style="color:var(--fv-text-primary);">
              General Fixed Assets Projection
            </h1>
            <p class="text-sm mt-0.5" style="color:var(--fv-text-muted);">
              {{ company.name }} · {{ plan.name }} · {{ plan.plan_year }}
            </p>
          </div>

          <!-- Action buttons -->
          <div class="flex items-center gap-2 flex-wrap">
            <!-- Summary pill -->
            <div v-if="rows.length > 0"
              class="hidden md:flex items-center gap-4 rounded-lg px-4 py-2 text-xs"
              style="background:var(--fv-bg-card); border:1px solid var(--fv-border);">
              <span style="color:var(--fv-text-muted);">
                Assets: <span class="font-semibold" style="color:var(--fv-text-primary);">{{ rows.length }}</span>
              </span>
              <span style="color:var(--fv-border);">|</span>
              <span style="color:var(--fv-text-muted);">
                Total CAPEX:
                <span class="font-semibold" style="color:var(--fv-gold);">{{ fmt(totalCapex) }}</span>
              </span>
            </div>

            <!-- Save -->
            <button @click="saveRows" :disabled="saving || calculating"
              class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg fv-btn-secondary disabled:opacity-50">
              <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ saving ? 'Saving…' : 'Save' }}
            </button>

            <!-- Calculate -->
            <button @click="calculate" :disabled="calculating || saving || rows.length === 0"
              class="flex items-center gap-2 text-sm font-semibold px-5 py-2 rounded-lg text-white disabled:opacity-50"
              style="background:var(--fv-blue);">
              <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ calculating ? 'Calculating…' : 'Calculate' }}
            </button>

            <!-- Save & Next -->
            <button @click="saveAndNext" :disabled="saving || calculating"
              class="flex items-center gap-2 text-sm font-semibold px-5 py-2 rounded-lg text-white disabled:opacity-50"
              style="background:linear-gradient(135deg,#0C447C,var(--zv-teal, #1490A8));">
              <template v-if="!saving">
                Save &amp; Next
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
              </template>
              <template v-else>
                <svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                Saving…
              </template>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- ── FLASH ─────────────────────────────────────────────────── -->
    <transition name="modal">
      <div v-if="flashMsg"
        class="mx-4 sm:mx-6 lg:mx-8 mt-4 px-4 py-3 rounded-lg text-sm font-medium flex items-center gap-2"
        :style="flashMsg.type === 'success'
          ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3); color:var(--zv-green, #34d399);'
          : 'background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.3); color:var(--zv-red, #f87171);'">
        {{ flashMsg.text }}
      </div>
    </transition>

    <!-- ── NO SETTINGS WARNING ───────────────────────────────────── -->
    <div v-if="assetSettings.length === 0"
      class="mx-4 sm:mx-6 lg:mx-8 mt-6 p-5 rounded-xl"
      style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border);">
      <div class="flex items-start gap-3">
        <svg class="w-5 h-5 mt-0.5 flex-shrink-0" style="color:var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
        </svg>
        <div>
          <p class="font-semibold" style="color:var(--fv-gold);">No General Fixed Assets Configured</p>
          <p class="text-sm mt-1" style="color:var(--fv-text-muted);">
            Go to <strong>Company Settings → Fixed Assets</strong> and add general assets first
            (items not tagged as Employee assets).
          </p>
        </div>
      </div>
    </div>

    <!-- ── MAIN CONTENT ──────────────────────────────────────────── -->
    <div class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-5">

      <!-- Add Asset button -->
      <div class="flex items-center justify-between">
        <p class="text-sm" style="color:var(--fv-text-muted);">
          Add each general fixed asset — cost, depreciation life, payment terms, and funding.
        </p>
        <button @click="addRow"
          :disabled="assetSettings.length === 0"
          class="flex items-center gap-2 text-white text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-40"
          style="background:var(--fv-blue);">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
          </svg>
          Add Asset
        </button>
      </div>

      <!-- Empty state -->
      <div v-if="rows.length === 0 && assetSettings.length > 0"
        class="rounded-xl p-16 text-center fv-card">
        <div class="text-5xl mb-3">🏗️</div>
        <p class="text-sm" style="color:var(--fv-text-muted);">No assets yet. Click "Add Asset" to begin.</p>
      </div>

      <!-- ── ASSET ROWS TABLE ──────────────────────────────────── -->
      <div v-if="rows.length > 0" class="fv-card overflow-hidden p-0">
        <div style="border-bottom:1px solid var(--fv-border); padding:14px 20px;"
          class="flex items-center justify-between">
          <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-blue);">
            Asset Rows
          </span>
          <span class="text-xs" style="color:var(--fv-text-muted);">{{ rows.length }} asset(s)</span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border);">
                <th class="text-left px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:180px;">Asset</th>
                <th class="text-right px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:130px;">Total Cost</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:100px;">Dep. Years</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:110px;">Start Date</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:110px;">Equity %</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:100px;">Debt %</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:110px;">Payment</th>
                <th class="text-center px-4 py-3 text-xs font-semibold" style="color:var(--fv-text-muted); min-width:80px;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in rows" :key="row._uid"
                style="border-bottom:1px solid var(--fv-border);"
                :style="idx % 2 === 0 ? 'background:var(--fv-bg-card);' : 'background:var(--fv-bg);'">

                <!-- Asset name dropdown -->
                <td class="px-4 py-3">
                  <select v-model="row.fixed_asset_setting_id"
                    @change="onAssetSelected(row)"
                    class="fv-select w-full rounded-lg px-2 py-1.5 text-sm">
                    <option value="">— Select Asset —</option>
                    <option v-for="s in assetSettings" :key="s.id" :value="s.id">
                      {{ s.asset_name }}
                    </option>
                  </select>
                </td>

                <!-- Total Cost -->
                <td class="px-4 py-3 text-right">
                  <input v-model.number="row.total_cost"
                    type="number" min="0" step="0.01"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm text-right w-full"
                    style="color:var(--zv-cyan, #48C4D8); font-weight:600;"
                    placeholder="0.00" />
                </td>

                <!-- Depreciation Years -->
                <td class="px-4 py-3 text-center">
                  <input v-model.number="row.depreciation_years"
                    type="number" min="1" max="50" step="1"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm text-center w-20 mx-auto block"
                    style="color:var(--zv-cyan, #48C4D8); font-weight:600;"
                    placeholder="5" />
                </td>

                <!-- Start Date -->
                <td class="px-4 py-3 text-center">
                  <input v-model="row.start_date"
                    type="month"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm text-center"
                    :min="`${plan.plan_year}-01`"
                    :max="`${plan.plan_year}-12`" />
                </td>

                <!-- Equity % -->
                <td class="px-4 py-3 text-center">
                  <input v-model.number="row.equity_pct"
                    type="number" min="0" max="100" step="1"
                    @input="syncDebtPct(row)"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm text-center w-20 mx-auto block"
                    style="color:var(--zv-pct, #86efac); font-weight:600;" />
                </td>

                <!-- Debt % -->
                <td class="px-4 py-3 text-center">
                  <input v-model.number="row.debt_pct"
                    type="number" min="0" max="100" step="1"
                    @input="syncEquityPct(row)"
                    class="fv-input rounded-lg px-2 py-1.5 text-sm text-center w-20 mx-auto block"
                    style="color:var(--zv-pct, #86efac); font-weight:600;" />
                </td>

                <!-- Payment Term -->
                <td class="px-4 py-3 text-center">
                  <div class="flex items-center justify-center gap-1.5">
                    <select v-model="row.payment_term"
                      class="fv-select rounded-lg px-2 py-1.5 text-xs">
                      <option value="cash">Cash</option>
                      <option value="installment">Installment</option>
                      <option value="customize">Customize</option>
                    </select>
                    <button v-if="row.payment_term !== 'cash'"
                      @click="openPayModal(idx)"
                      class="fv-action-btn fv-action-btn-settings"
                      title="Configure payment">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                      </svg>
                    </button>
                  </div>
                </td>

                <!-- Delete -->
                <td class="px-4 py-3 text-center">
                  <button @click="removeRow(idx)"
                    class="fv-action-btn fv-action-btn-danger mx-auto">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                  </button>
                </td>
              </tr>
            </tbody>

            <!-- Totals footer -->
            <tfoot>
              <tr style="background:var(--fv-bg); border-top:2px solid var(--fv-border);">
                <td class="px-4 py-3 text-xs font-bold" style="color:var(--fv-gold);">TOTAL</td>
                <td class="px-4 py-3 text-right text-sm font-bold" style="color:var(--fv-gold);">
                  {{ fmt(totalCapex) }}
                </td>
                <td colspan="6"></td>
              </tr>
            </tfoot>
          </table>
        </div>

        <!-- Loan config (shown inline for rows with debt_pct > 0) -->
        <div v-for="(row, idx) in rows" :key="'loan-'+row._uid">
          <div v-if="row.debt_pct > 0"
            class="px-5 py-3 flex flex-wrap items-end gap-4"
            style="background:var(--fv-bg-modal); border-top:1px solid var(--fv-border);">
            <span class="text-xs font-semibold" style="color:var(--fv-blue);">
              Loan Config — {{ row.asset_name || 'Asset #'+(idx+1) }}
            </span>
            <label class="flex flex-col gap-1">
              <span class="text-xs" style="color:var(--fv-text-muted);">Interest Rate (% pa)</span>
              <input v-model.number="row.interest_pct" type="number" min="0" max="50" step="0.01"
                class="fv-input rounded px-2 py-1 text-sm w-28" style="color:var(--zv-pct, #86efac); font-weight:600;" />
            </label>
            <label class="flex flex-col gap-1">
              <span class="text-xs" style="color:var(--fv-text-muted);">Tenor (months)</span>
              <input v-model.number="row.tenor_months" type="number" min="1" max="360" step="1"
                class="fv-input rounded px-2 py-1 text-sm w-24" style="color:var(--zv-cyan, #48C4D8); font-weight:600;" />
            </label>
            <label class="flex flex-col gap-1">
              <span class="text-xs" style="color:var(--fv-text-muted);">Grace (months)</span>
              <input v-model.number="row.grace_months" type="number" min="0" max="60" step="1"
                class="fv-input rounded px-2 py-1 text-sm w-24" style="color:var(--zv-cyan, #48C4D8); font-weight:600;" />
            </label>
            <label class="flex flex-col gap-1">
              <span class="text-xs" style="color:var(--fv-text-muted);">Installment Interval</span>
              <select v-model="row.installment_interval"
                class="fv-input rounded px-2 py-1 text-sm w-60" style="color:var(--zv-ink, #f1f5f9); font-weight:600;">
                <option value="monthly">Monthly (every month)</option>
                <option value="quarterly">Quarterly (every 3 months)</option>
                <option value="semi_annual">Semi-Annual (every 6 months)</option>
              </select>
            </label>
            <span class="text-xs self-center" style="color:var(--fv-text-muted);">
              Interest paid, principal deferred during grace · paid at end of period · actual days / 360
              <template v-if="row.installment_interval !== 'monthly'">
                · tenor and grace must be multiples of {{ row.installment_interval === 'quarterly' ? 3 : 6 }} months
              </template>
            </span>
          </div>
        </div>
      </div>

      <!-- ── CALCULATIONS TABLE ────────────────────────────────── -->
      <div v-if="calcRows.length > 0" class="fv-card overflow-hidden p-0">
        <div style="border-bottom:1px solid var(--fv-border); padding:14px 20px;"
          class="flex items-center gap-3">
          <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-gold);">
            Fixed Assets Calculations — 12-Month Schedule
          </span>
          <span class="fv-tag-gold">Persisted</span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-xs">
            <thead>
              <tr style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border);">
                <th class="text-left px-4 py-2 font-semibold" style="color:var(--fv-text-muted); min-width:160px;">Asset</th>
                <th v-for="mi in openIdx" :key="mi"
                  class="text-right px-2 py-2 font-semibold" style="color:var(--fv-text-muted); min-width:72px;">
                    {{ monthLabels[mi] }}
                </th>
                <th class="text-right px-4 py-2 font-semibold" style="color:var(--fv-gold); min-width:90px;">{{ lockedMonths.length ? 'Remaining' : 'Annual' }}</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="(c, ci) in calcRows" :key="'calc-'+c.asset_row_id">
                <!-- Depreciation row -->
                <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg-card);">
                  <td class="px-4 py-2">
                    <div class="font-medium" style="color:var(--fv-text-primary);">
                      {{ assetNameById(c.asset_row_id) }}
                    </div>
                    <div class="text-xs" style="color:var(--fv-blue);">Depreciation</div>
                  </td>
                  <td v-for="mi in openIdx" :key="mi"
                    class="px-2 py-2 text-right" style="color:var(--fv-text-primary);">
                    {{ c.dep[mi] > 0 ? fmt(c.dep[mi]) : '—' }}
                  </td>
                  <td class="px-4 py-2 text-right font-semibold" style="color:var(--fv-gold);">
                    {{ fmt(sumOpen(c.dep)) }}
                  </td>
                </tr>
                <!-- Equity Payment row -->
                <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg);">
                  <td class="px-4 py-2">
                    <div class="font-medium" style="color:var(--fv-text-muted); font-size:0.7rem;">
                      {{ assetNameById(c.asset_row_id) }}
                    </div>
                    <div class="text-xs" style="color:var(--zv-pct, #86efac);">CAPEX Cash Payment</div>
                  </td>
                  <td v-for="mi in openIdx" :key="mi"
                    class="px-2 py-2 text-right" style="color:var(--zv-pct, #86efac);">
                    {{ c.pay[mi] > 0 ? fmt(c.pay[mi]) : '—' }}
                  </td>
                  <td class="px-4 py-2 text-right font-semibold" style="color:var(--zv-pct, #86efac);">
                    {{ fmt(sumOpen(c.pay)) }}
                  </td>
                </tr>
                <!-- Loan rows if any -->
                <template v-if="c.total_loan_principal > 0">
                  <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg-card);">
                    <td class="px-4 py-2">
                      <div class="font-medium" style="color:var(--fv-text-muted); font-size:0.7rem;">
                        {{ assetNameById(c.asset_row_id) }}
                      </div>
                      <div class="text-xs" style="color:var(--zv-orange, #fb923c);">Loan Principal</div>
                    </td>
                    <td v-for="mi in openIdx" :key="mi"
                      class="px-2 py-2 text-right" style="color:var(--zv-orange, #fb923c);">
                      {{ c.loan_principal[mi] > 0 ? fmt(c.loan_principal[mi]) : '—' }}
                    </td>
                    <td class="px-4 py-2 text-right font-semibold" style="color:var(--zv-orange, #fb923c);">
                      {{ fmt(sumOpen(c.loan_principal)) }}
                    </td>
                  </tr>
                  <tr style="border-bottom:2px solid var(--fv-border); background:var(--fv-bg);">
                    <td class="px-4 py-2">
                      <div class="font-medium" style="color:var(--fv-text-muted); font-size:0.7rem;">
                        {{ assetNameById(c.asset_row_id) }}
                      </div>
                      <div class="text-xs" style="color:var(--zv-red, #f87171);">Loan Interest</div>
                    </td>
                    <td v-for="mi in openIdx" :key="mi"
                      class="px-2 py-2 text-right" style="color:var(--zv-red, #f87171);">
                      {{ c.loan_interest[mi] > 0 ? fmt(c.loan_interest[mi]) : '—' }}
                    </td>
                    <td class="px-4 py-2 text-right font-semibold" style="color:var(--zv-red, #f87171);">
                      {{ fmt(sumOpen(c.loan_interest)) }}
                    </td>
                  </tr>
                </template>
              </template>

              <!-- Grand totals -->
              <tr style="background:var(--fv-bg-modal); border-top:2px solid var(--fv-gold-border);">
                <td class="px-4 py-3 text-xs font-bold" style="color:var(--fv-gold);">TOTAL DEPRECIATION</td>
                <td v-for="mi in openIdx" :key="mi"
                  class="px-2 py-3 text-right text-xs font-semibold" style="color:var(--fv-gold);">
                  {{ totalDepByMonth[mi] > 0 ? fmt(totalDepByMonth[mi]) : '—' }}
                </td>
                <td class="px-4 py-3 text-right text-xs font-bold" style="color:var(--fv-gold);">
                  {{ fmt(sumOpen(totalDepByMonth)) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

    </div>

    <!-- ── PAYMENT MODAL ─────────────────────────────────────────── -->
    <transition name="modal">
      <div v-if="payModal.open"
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(0,0,0,0.6);">
        <div class="fv-modal rounded-2xl w-full max-w-lg" style="max-height:80vh; overflow-y:auto;">
          <div class="flex items-center justify-between px-6 py-4"
            style="border-bottom:1px solid var(--fv-border);">
            <h3 class="font-bold" style="color:var(--fv-gold);">Payment Configuration</h3>
            <button @click="payModal.open = false" class="fv-action-btn fv-action-btn-danger">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="px-6 py-5 space-y-4">
            <!-- Installment -->
            <template v-if="currentRow?.payment_term === 'installment'">
              <div class="grid grid-cols-2 gap-3">
                <label class="flex flex-col gap-1">
                  <span class="text-xs" style="color:var(--fv-text-muted);">Reservation %</span>
                  <input v-model.number="payModal.form.reservation_pct" type="number" min="0" max="100"
                    class="fv-input rounded px-3 py-2 text-sm" style="color:var(--zv-pct, #86efac); font-weight:600;" />
                </label>
                <label class="flex flex-col gap-1">
                  <span class="text-xs" style="color:var(--fv-text-muted);">Contractual %</span>
                  <input v-model.number="payModal.form.contractual_pct" type="number" min="0" max="100"
                    class="fv-input rounded px-3 py-2 text-sm" style="color:var(--zv-pct, #86efac); font-weight:600;" />
                </label>
                <label class="flex flex-col gap-1">
                  <span class="text-xs" style="color:var(--fv-text-muted);">After (months)</span>
                  <input v-model.number="payModal.form.after_months" type="number" min="0"
                    class="fv-input rounded px-3 py-2 text-sm" style="color:var(--zv-cyan, #48C4D8); font-weight:600;" />
                </label>
                <label class="flex flex-col gap-1">
                  <span class="text-xs" style="color:var(--fv-text-muted);">Grace Period (months)</span>
                  <input v-model.number="payModal.form.grace_period" type="number" min="0"
                    class="fv-input rounded px-3 py-2 text-sm" style="color:var(--zv-cyan, #48C4D8); font-weight:600;" />
                </label>
                <label class="flex flex-col gap-1">
                  <span class="text-xs" style="color:var(--fv-text-muted);">Number of Instalments</span>
                  <input v-model.number="payModal.form.count" type="number" min="1"
                    class="fv-input rounded px-3 py-2 text-sm" style="color:var(--zv-cyan, #48C4D8); font-weight:600;" />
                </label>
                <label class="flex flex-col gap-1">
                  <span class="text-xs" style="color:var(--fv-text-muted);">Interval</span>
                  <select v-model="payModal.form.interval" class="fv-select rounded px-3 py-2 text-sm">
                    <option value="monthly">Monthly</option>
                    <option value="quarterly">Quarterly</option>
                    <option value="semi-annual">Semi-Annual</option>
                    <option value="annual">Annual</option>
                  </select>
                </label>
              </div>
              <div class="text-xs px-3 py-2 rounded" style="background:var(--fv-bg); color:var(--fv-text-muted);">
                Remaining balance: {{ 100 - (payModal.form.reservation_pct||0) - (payModal.form.contractual_pct||0) }}%
                distributed across {{ payModal.form.count }} instalment(s).
              </div>
            </template>

            <!-- Customize -->
            <template v-if="currentRow?.payment_term === 'customize'">
              <p class="text-xs" style="color:var(--fv-text-muted);">Define up to 5 payment tranches (% of total cost, days from start).</p>
              <div v-for="(t, ti) in payModal.tranches" :key="ti"
                class="flex items-center gap-3">
                <span class="text-xs w-16 font-semibold" style="color:var(--fv-text-muted);">Tranche {{ ti+1 }}</span>
                <input v-model.number="t.rate" type="number" min="0" max="100" step="0.01" placeholder="% Rate"
                  class="fv-input rounded px-2 py-1.5 text-sm w-24" style="color:var(--zv-pct, #86efac); font-weight:600;" />
                <input v-model.number="t.days" type="number" min="0" step="1" placeholder="Days"
                  class="fv-input rounded px-2 py-1.5 text-sm w-24" style="color:var(--zv-cyan, #48C4D8); font-weight:600;" />
              </div>
              <div class="text-xs" style="color:var(--fv-text-muted);">
                Total: <span :style="customPayTotal > 100 ? 'color:var(--zv-red, #f87171);' : 'color:var(--zv-green, #34d399);'" class="font-bold">
                  {{ customPayTotal }}%
                </span>
              </div>
            </template>
          </div>

          <div class="px-6 py-4 flex justify-end gap-3" style="border-top:1px solid var(--fv-border);">
            <button @click="payModal.open = false" class="fv-btn-secondary px-4 py-2 rounded-lg text-sm">
              Cancel
            </button>
            <button @click="savePayConfig"
              class="text-white text-sm font-semibold px-5 py-2 rounded-lg"
              style="background:var(--fv-blue);">
              Apply
            </button>
          </div>
        </div>
      </div>
    </transition>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

const props = defineProps({
  lockedMonths:  { type: Array,  default: () => [] },
  company:       { type: Object, required: true },
  plan:          { type: Object, required: true },
  assetSettings: { type: Array,  default: () => [] },
  savedRows:     { type: Array,  default: () => [] },
  calcRows:      { type: Array,  default: () => [] },
  planNav:       { type: Object, required: true },
})

// ── Month labels ─────────────────────────────────────────────
const MONTH_SHORT = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
const monthLabels = MONTH_SHORT

// ── Rows state ───────────────────────────────────────────────
let _uid = 0
const makeUid = () => ++_uid

function hydrateRow(r = {}) {
  return {
    _uid:                    makeUid(),
    id:                      r.id || null,
    fixed_asset_setting_id:  r.fixed_asset_setting_id || '',
    asset_name:              r.asset_name || '',
    total_cost:              r.total_cost || 0,
    depreciation_years:      r.depreciation_years || 0,
    start_date:              r.start_date || `${props.plan.plan_year}-01`,
    equity_pct:              r.equity_pct ?? 100,
    debt_pct:                r.debt_pct ?? 0,
    interest_pct:            r.interest_pct || 0,
    tenor_months:            r.tenor_months || 0,
    grace_months:            r.grace_months || 0,
    installment_interval:    r.installment_interval || 'monthly',
    payment_term:            r.payment_term || 'cash',
    installment_config:      r.installment_config || null,
    custom_payment:          r.custom_payment || null,
    sort_order:              r.sort_order || 0,
  }
}

const rows     = ref(props.savedRows.map(hydrateRow))
const calcRows = ref([...props.calcRows])
// After Calculate the page reloads calcRows from the server - keep the table in step with it
watch(() => props.calcRows, (v) => { calcRows.value = [...(v || [])] })

// ── Asset settings lookup ────────────────────────────────────
function onAssetSelected(row) {
  const setting = props.assetSettings.find(s => s.id === row.fixed_asset_setting_id)
  if (setting) row.asset_name = setting.asset_name
}

function assetNameById(assetRowId) {
  const found = rows.value.find(r => r.id === assetRowId)
  return found?.asset_name || `Asset #${assetRowId}`
}

// ── Add / remove rows ────────────────────────────────────────
function addRow() {
  rows.value.push(hydrateRow())
}

function removeRow(idx) {
  rows.value.splice(idx, 1)
}

// ── Equity / Debt sync ───────────────────────────────────────
function syncDebtPct(row) {
  row.debt_pct = Math.max(0, Math.min(100, 100 - (row.equity_pct || 0)))
}
function syncEquityPct(row) {
  row.equity_pct = Math.max(0, Math.min(100, 100 - (row.debt_pct || 0)))
}

// ── Computed totals ───────────────────────────────────────────
const totalCapex = computed(() => rows.value.reduce((s, r) => s + (Number(r.total_cost) || 0), 0))

const totalDepByMonth = computed(() => {
  const totals = Array(12).fill(0)
  calcRows.value.forEach(c => {
    c.dep.forEach((v, mi) => { totals[mi] += v })
  })
  return totals
})
const grandTotalDep = computed(() => totalDepByMonth.value.reduce((s, v) => s + v, 0))

// Closed months of a Modified plan are not shown: only the open months get a column,
// and the totals add up the open months only.
const openIdx = computed(() => monthLabels.map((_, i) => i).filter(i => !props.lockedMonths.includes(i)))
const sumOpen = (arr) => (arr || []).reduce((s, v, i) => (props.lockedMonths.includes(i) ? s : s + (Number(v) || 0)), 0)

// ── Payment Modal ─────────────────────────────────────────────
const payModal = reactive({
  open: false,
  rowIdx: null,
  form: { reservation_pct: 0, contractual_pct: 0, after_months: 0, grace_period: 0, count: 1, interval: 'monthly' },
  tranches: Array.from({ length: 5 }, () => ({ rate: 0, days: 0 })),
})
const currentRow = computed(() => payModal.rowIdx !== null ? rows.value[payModal.rowIdx] : null)
const customPayTotal = computed(() => payModal.tranches.reduce((s, t) => s + (t.rate || 0), 0))

function openPayModal(idx) {
  payModal.rowIdx = idx
  const row = rows.value[idx]
  if (row.payment_term === 'installment') {
    const e = row.installment_config || {}
    payModal.form = {
      reservation_pct: e.reservation_pct || 0,
      contractual_pct: e.contractual_pct || 0,
      after_months:    e.after_months || 0,
      grace_period:    e.grace_period || 0,
      count:           e.count || 1,
      interval:        e.interval || 'monthly',
    }
  } else {
    const ex = row.custom_payment?.tranches || []
    payModal.tranches = Array.from({ length: 5 }, (_, i) => ({
      rate: ex[i]?.rate || 0,
      days: ex[i]?.days || 0,
    }))
  }
  payModal.open = true
}

function savePayConfig() {
  const row = rows.value[payModal.rowIdx]
  if (row.payment_term === 'installment') {
    row.installment_config = { ...payModal.form }
  } else {
    row.custom_payment = { tranches: payModal.tranches.map(t => ({ ...t })) }
  }
  payModal.open = false
}

// ── Formatting ────────────────────────────────────────────────
function fmt(v) {
  if (!v || v === 0) return '—'
  return Number(v).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── CSRF ──────────────────────────────────────────────────────
function csrfToken() {
  const match = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))
  return match ? decodeURIComponent(match.split('=')[1]) : ''
}

async function apiFetch(url, options = {}) {
  return fetch(url, {
    credentials: 'include',
    headers: {
      'Content-Type':  'application/json',
      'Accept':        'application/json',
      'X-XSRF-TOKEN':  csrfToken(),
      ...options.headers,
    },
    ...options,
  })
}

// ── Flash ─────────────────────────────────────────────────────
const saving      = ref(false)
const calculating = ref(false)
const flashMsg    = ref(null)

function showFlash(text, type = 'success') {
  flashMsg.value = { text, type }
  setTimeout(() => { flashMsg.value = null }, 3500)
}

// ── Save ──────────────────────────────────────────────────────
async function saveRows() {
  saving.value = true
  try {
    const payload = rows.value.map(({ _uid, ...rest }) => rest)
    const res  = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/general`,
      { method: 'POST', body: JSON.stringify({ rows: payload }) }
    )
    const json = await res.json()
    if (json.success) showFlash('Assets saved successfully.')
    else showFlash(json.message || 'Save failed.', 'error')
  } catch { showFlash('Save failed.', 'error') }
  finally { saving.value = false }
}

// ── Calculate ─────────────────────────────────────────────────
async function calculate() {
  if (rows.value.length === 0) return
  // Save first, then calculate
  saving.value = true
  try {
    const payload = rows.value.map(({ _uid, ...rest }) => rest)
    await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/general`,
      { method: 'POST', body: JSON.stringify({ rows: payload }) }
    )
  } catch { showFlash('Save before calculate failed.', 'error'); saving.value = false; return }
  saving.value = false

  calculating.value = true
  try {
    const res  = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/general/calculate`,
      { method: 'POST', body: JSON.stringify({}) }
    )
    const json = await res.json()
    if (json.success) {
      showFlash(`Calculated: ${json.summary?.rows_calculated ?? 0} asset(s) — depreciation schedule persisted.`)
      // Reload page to show fresh calc rows
      router.reload({ only: ['calcRows', 'planNav'] })
    } else {
      showFlash(json.message || 'Calculation failed.', 'error')
    }
  } catch { showFlash('Calculation failed.', 'error') }
  finally { calculating.value = false }
}

// ── Save & Next ───────────────────────────────────────────────
async function saveAndNext() {
  saving.value = true
  try {
    const payload = rows.value.map(({ _uid, ...rest }) => rest)
    const res  = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/general`,
      { method: 'POST', body: JSON.stringify({ rows: payload }) }
    )
    const json = await res.json()
    if (json.success) {
      router.visit(`/companies/${props.company.id}/plans/${props.plan.id}/fixed-assets/per-employee`)
    } else showFlash(json.message || 'Save failed.', 'error')
  } catch { showFlash('Save failed.', 'error') }
  finally { saving.value = false }
}
</script>

<style scoped>
.fv-locked-col { opacity: 0.45; background: rgba(148,163,184,0.08); }
</style>
