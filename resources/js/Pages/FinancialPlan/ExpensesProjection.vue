<template>
  <Head :title="`Expenses — ${plan.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background:var(--fv-bg);">

      <!-- ── PLAN NAV ─────────────────────────────────────────────────── -->
      <PlanNav v-if="planNav" v-bind="planNav" />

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


      <!-- ── PAGE HEADER ──────────────────────────────────────────────── -->
      <div style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-4">

          <!-- Gold breadcrumb -->
          <div class="flex items-center gap-1.5 text-xs mb-3" style="color:var(--fv-gold);">
            <span>{{ company.name }}</span>
            <span style="color:var(--fv-border);">/</span>
            <span>{{ plan.name }}</span>
            <span style="color:var(--fv-border);">/</span>
            <span class="font-semibold">Expenses Projection</span>
          </div>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
              <h1 class="text-xl font-bold" style="color:var(--fv-text-primary);">
                Operating Expenses Projection
              </h1>
              <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">
                {{ plan.name }} · {{ plan.study_currency }}
                <span v-if="allRows.length > 0" class="ml-2 font-semibold" style="color:var(--fv-gold);">
                  {{ allRows.length }} expense items
                </span>
              </p>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
              <!-- Calculate -->
              <button @click="doCalculate" :disabled="saving || calculating"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-2 rounded-lg disabled:opacity-50 transition-colors"
                style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                <svg v-if="calculating" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Save -->
              <button @click="doSave" :disabled="saving || calculating"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-2 rounded-lg disabled:opacity-50 transition-colors"
                style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-primary);">
                <svg v-if="saving" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save Draft' }}
              </button>

              <!-- Save & Calculate -->
              <button @click="doSaveAndCalculate" :disabled="saving || calculating"
                class="flex items-center gap-1.5 text-xs font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--fv-gold); border:none; color:#000;">
                <svg v-if="saving || calculating" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>Save &amp; Calculate</template>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Flash -->
      <div v-if="flashMsg"
        class="mx-4 sm:mx-6 lg:mx-8 mt-3 px-4 py-2.5 rounded-lg text-sm font-medium flex items-center gap-2"
        :style="flashMsg.type === 'success'
          ? 'background:rgba(20,184,166,0.08); border:1px solid rgba(20,184,166,0.3); color:#5eead4;'
          : 'background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.3); color:var(--zv-red, #f87171);'">
        {{ flashMsg.text }}
      </div>

      <!-- ── CONTENT ─────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-5 space-y-5">

        <!-- ── Expense Type Tabs ──────────────────────────────────────── -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1">
          <button v-for="tab in expenseTabs" :key="tab.key"
            @click="activeTab = tab.key"
            class="flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold whitespace-nowrap transition-all flex-shrink-0"
            :style="activeTab === tab.key
              ? 'background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);'
              : 'background:var(--fv-bg-card); color:var(--fv-text-muted); border:1px solid var(--fv-border);'">
            <span>{{ tab.icon }}</span>
            {{ tab.label }}
            <span class="px-1.5 py-0.5 rounded-full text-xs font-bold"
              :style="activeTab === tab.key
                ? 'background:rgba(72,196,216,0.2); color:var(--zv-cyan, #48C4D8);'
                : 'background:var(--fv-bg); color:var(--fv-text-muted);'">
              {{ rowsByTab(tab.key).length }}
            </span>
          </button>
        </div>

        <!-- ══════════════════════════════════════════════════════════════ -->
        <!-- TAB: PERCENTAGE / COST PER CONTRACT                           -->
        <!-- ══════════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'percentage'" class="rounded-xl overflow-visible"
          style="border:1px solid var(--fv-border);">

          <div class="flex items-center justify-between px-5 py-3"
            style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
            <div>
              <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--zv-cyan, #48C4D8);">Variable Expenses</p>
              <p class="text-sm font-bold mt-0.5" style="color:var(--fv-text-primary);">% of Service Item Revenues or Collections</p>
              <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Select a service item — the % applies to that item's revenues or collections only. Service item is required.</p>
            </div>
            <button @click="addRow('percentage')" class="fv-add-btn">
              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add
            </button>
          </div>

          <div v-if="rowsByTab('percentage').length === 0"
            class="p-8 text-center text-xs" style="color:var(--fv-text-muted);">
            No variable expenses yet. Click "Add" to add one.
          </div>

          <div v-for="(row, ri) in rowsByTab('percentage')" :key="row._id"
            class="px-5 py-4"
            style="border-bottom:1px solid var(--fv-border); position:relative; overflow:visible;"
            :style="ri % 2 === 0 ? 'background:var(--fv-bg);' : 'background:var(--fv-bg-card);'">

            <div class="grid gap-2 items-end" style="grid-template-columns:1fr 1fr 1fr 1fr 0.8fr 0.7fr 32px;">
              <!-- Exp Category -->
              <div>
                <label class="fv-label">Exp. Category</label>
                <div class="fv-select-wrap">
                  <select v-model="row.expense_category_id" @change="row.expense_item_id = null" class="fv-select w-full fv-field-sm">
                    <option :value="null">— select —</option>
                    <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                  </select>
                  
                </div>
              </div>
              <!-- Exp Name -->
              <div>
                <label class="fv-label">Expense Name</label>
                <div class="fv-select-wrap">
                  <select v-model="row.expense_item_id" class="fv-select w-full fv-field-sm">
                    <option :value="null">— select —</option>
                    <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                  </select>
                  <!-- <span class="fv-sel-arrow">▾</span> -->
                </div>
              </div>
              <!-- Service Category (filter only) -->
              <div>
                <label class="fv-label">Service Category</label>
                <div class="fv-select-wrap">
                  <select v-model="row.service_category_id" @change="row.service_item_id = null" class="fv-select w-full fv-field-sm">
                    <option :value="null">— all —</option>
                    <option v-for="sc in serviceCategories" :key="sc.id" :value="sc.id">{{ sc.name }}</option>
                  </select>
                  
                </div>
              </div>
              <!-- Service Item (required) -->
              <div>
                <label class="fv-label">Service Item <span class="ml-0.5 font-normal normal-case" style="color:var(--zv-red, #f87171);">*required</span></label>
                <div class="fv-select-wrap" :style="(!row.service_item_id && row.service_item_id !== 'all_in_category') ? 'border-color:rgba(248,113,113,0.4);border-radius:6px;' : ''">
                  <select v-model="row.service_item_id" class="fv-select w-full fv-field-sm">
                    <option :value="null">— required —</option>
                    <option v-if="row.service_category_id" value="all_in_category">⊞ All items in this category</option>
                    <option v-for="si in serviceItemsByCategory(row.service_category_id)" :key="si.id" :value="si.id">{{ si.name }}</option>
                  </select>
                  
                </div>
              </div>
              <!-- Basis — only 2 options -->
              <div>
                <label class="fv-label">Basis</label>
                <div class="fv-select-wrap">
                  <select v-model="row.pct_basis" class="fv-select w-full fv-field-sm">
                    <option value="pct_revenue">% Revenue</option>
                    <option value="pct_collection">% Collection</option>
                  </select>
                 
                </div>
              </div>
              <!-- Rate -->
              <div>
                <label class="fv-label">Rate %</label>
                <input type="number" min="0" step="0.01" v-model.number="row.rate"
                  class="fv-input w-full fv-field-sm fv-input-pct"/>
              </div>
              <!-- Delete -->
              <div class="flex items-end pb-0.5">
                <button type="button" @click="removeRow(row._id)" class="fv-action-btn fv-action-btn-danger">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Date range + Payment Terms -->
            <div class="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-2 items-end">
              <div>
                <label class="fv-label">Start Month</label>
                <input type="month" v-model="row.start_month" class="fv-input w-full fv-field-sm"/>
              </div>
              <div>
                <label class="fv-label">End Month</label>
                <input type="month" v-model="row.end_month" class="fv-input w-full fv-field-sm"/>
              </div>
              <div>
                <label class="fv-label">Payment Terms</label>
                <button type="button" @click="openPolicy(row)"
                  class="w-full flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-xs transition-colors fv-field-sm"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);">
                  <span>{{ policyLabel(row) }}</span>
                  <svg class="w-3 h-3 flex-shrink-0" style="color:var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════ -->
        <!-- TAB: FIXED RECURRING                                           -->
        <!-- ══════════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'fixed_recurring'" class="rounded-xl overflow-visible"
          style="border:1px solid var(--fv-border);">

          <div class="flex items-center justify-between px-5 py-3"
            style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
            <div>
              <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--zv-cyan, #48C4D8);">Fixed Recurring</p>
              <p class="text-sm font-bold mt-0.5" style="color:var(--fv-text-primary);">Regular Monthly / Annual Costs</p>
              <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Rent, utilities, insurance, retainers — recurring at a fixed amount each period.</p>
            </div>
            <button @click="addRow('fixed_recurring')" class="fv-add-btn">
              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add
            </button>
          </div>

          <div v-if="rowsByTab('fixed_recurring').length === 0"
            class="p-8 text-center text-xs" style="color:var(--fv-text-muted);">
            No fixed recurring expenses yet.
          </div>

          <div v-for="(row, ri) in rowsByTab('fixed_recurring')" :key="row._id"
            class="px-5 py-4"
            style="border-bottom:1px solid var(--fv-border); position:relative; overflow:visible;"
            :style="ri % 2 === 0 ? 'background:var(--fv-bg);' : 'background:var(--fv-bg-card);'">

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 items-end">
              <!-- Category -->
              <div>
                <label class="fv-label">Category</label>
                <select v-model="row.expense_category_id" @change="row.expense_item_id = null" class="fv-select w-full fv-field-sm">
                  <option :value="null">— select —</option>
                  <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
              </div>
              <!-- Item -->
              <div>
                <label class="fv-label">Expense Name</label>
                <select v-model="row.expense_item_id" class="fv-select w-full fv-field-sm">
                  <option :value="null">— select —</option>
                  <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
              </div>
              <!-- Frequency -->
              <div>
                <label class="fv-label">Frequency</label>
                <select v-model="row.frequency" class="fv-select w-full fv-field-sm">
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly</option>
                  <option value="semi_annual">Semi-Annual</option>
                  <option value="annual">Annual</option>
                </select>
              </div>
              <!-- Amount -->
              <div>
                <label class="fv-label">Amount <span style="color:var(--fv-text-muted);" class="font-normal normal-case">({{ plan.study_currency }})</span></label>
                <input type="number" min="0" step="1" v-model.number="row.amount"
                  class="fv-input w-full fv-field-sm fv-input-num"/>
              </div>
              <!-- Delete -->
              <div class="flex items-end justify-end gap-1">
                <!-- Allocate button -->
                <button type="button" @click="openAllocation(row)"
                  class="fv-action-btn fv-action-btn-settings"
                  title="Allocate to Business Units">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>
                  </svg>
                </button>
                <button type="button" @click="removeRow(row._id)" class="fv-action-btn fv-action-btn-danger">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Date range + Est. Annual + Payment Policy + Allocation badge -->
            <div class="mt-2 grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-5 gap-2 items-end">
              <div>
                <label class="fv-label">Start Month</label>
                <input type="month" v-model="row.start_month" class="fv-input w-full fv-field-sm"/>
              </div>
              <div>
                <label class="fv-label">End Month</label>
                <input type="month" v-model="row.end_month" class="fv-input w-full fv-field-sm"/>
              </div>
              <div>
                <label class="fv-label">Est. Annual (Y1)</label>
                <div class="fv-readonly-cell fv-field-sm text-center" style="color:var(--zv-green, #34d399);">
                  {{ fmt(fixedAnnualCostY1(row)) }}
                </div>
              </div>
              <div>
                <label class="fv-label">Payment Policy</label>
                <button type="button" @click="openPolicy(row)"
                  class="w-full flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-xs transition-colors fv-field-sm"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);">
                  <span>{{ policyLabel(row) }}</span>
                  <svg class="w-3 h-3 flex-shrink-0" style="color:var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                  </svg>
                </button>
              </div>
              <!-- BU allocation badge -->
              <div v-if="businessUnits.length > 0">
                <label class="fv-label">BU Allocation</label>
                <div class="fv-field-sm flex items-center gap-1 px-2.5 py-1.5 rounded-lg"
                  style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border);">
                  <svg class="w-3 h-3 flex-shrink-0" style="color:var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                  </svg>
                  <span class="text-xs font-semibold truncate" style="color:var(--fv-gold);">
                    {{ allocationLabel(row) }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <!-- Tab footer -->
          <div v-if="rowsByTab('fixed_recurring').length > 0"
            class="px-5 py-2.5 flex items-center justify-between"
            style="background:var(--fv-bg-header); border-top:1px solid var(--fv-border);">
            <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-text-muted);">Year 1 Annualized Total</span>
            <span class="font-bold text-sm" style="color:var(--fv-gold);">{{ fmt(rowsByTab('fixed_recurring').reduce((s,r)=>s+fixedAnnualCostY1(r),0)) }}</span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════ -->
        <!-- TAB: ONE-TIME                                                  -->
        <!-- ══════════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'one_time'" class="rounded-xl overflow-visible"
          style="border:1px solid var(--fv-border);">

          <div class="flex items-center justify-between px-5 py-3"
            style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
            <div>
              <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--zv-cyan, #48C4D8);">One-Time</p>
              <p class="text-sm font-bold mt-0.5" style="color:var(--fv-text-primary);">Non-Recurring &amp; Amortized Costs</p>
              <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Setup costs, system implementations — paid once, amortized over months.</p>
            </div>
            <button @click="addRow('one_time')" class="fv-add-btn">
              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add
            </button>
          </div>

          <div v-if="rowsByTab('one_time').length === 0"
            class="p-8 text-center text-xs" style="color:var(--fv-text-muted);">
            No one-time expenses yet.
          </div>

          <div v-for="(row, ri) in rowsByTab('one_time')" :key="row._id"
            class="px-5 py-4"
            style="border-bottom:1px solid var(--fv-border);"
            :style="ri % 2 === 0 ? 'background:var(--fv-bg);' : 'background:var(--fv-bg-card);'">

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 items-end">
              <!-- Category -->
              <div>
                <label class="fv-label">Category</label>
                <select v-model="row.expense_category_id" @change="row.expense_item_id = null" class="fv-select w-full fv-field-sm">
                  <option :value="null">— select —</option>
                  <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
              </div>
              <!-- Item -->
              <div>
                <label class="fv-label">Expense Name</label>
                <select v-model="row.expense_item_id" class="fv-select w-full fv-field-sm">
                  <option :value="null">— select —</option>
                  <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
              </div>
              <!-- Total Amount -->
              <div>
                <label class="fv-label">Total Amount <span style="color:var(--fv-text-muted);" class="font-normal normal-case">({{ plan.study_currency }})</span></label>
                <input type="number" min="0" step="1" v-model.number="row.amount"
                  class="fv-input w-full fv-field-sm fv-input-num"/>
              </div>
              <!-- Amortize -->
              <div>
                <label class="fv-label">Amortize <span style="color:var(--fv-text-muted);" class="font-normal normal-case">(months)</span></label>
                <input type="number" min="1" step="1" v-model.number="row.amortization_months"
                  class="fv-input w-full fv-field-sm fv-input-num"/>
              </div>
              <!-- Monthly charge -->
              <div>
                <label class="fv-label">Monthly Charge</label>
                <div class="fv-readonly-cell fv-field-sm text-center" style="color:var(--fv-gold);">
                  {{ fmt(row.amortization_months > 0 ? row.amount / row.amortization_months : 0) }}
                </div>
              </div>
              <!-- Delete -->
              <div class="flex items-end justify-end gap-1">
                <button type="button" @click="openAllocation(row)"
                  class="fv-action-btn fv-action-btn-settings" title="Allocate to Business Units">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>
                  </svg>
                </button>
                <button type="button" @click="removeRow(row._id)" class="fv-action-btn fv-action-btn-danger">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Start date + Payment Policy + BU badge -->
            <div class="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-2 items-end">
              <div>
                <label class="fv-label">Start Month</label>
                <input type="month" v-model="row.start_month" class="fv-input w-full fv-field-sm"/>
              </div>
              <div>
                <label class="fv-label">Payment Policy</label>
                <button type="button" @click="openPolicy(row)"
                  class="w-full flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-xs fv-field-sm"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);">
                  <span>{{ policyLabel(row) }}</span>
                  <svg class="w-3 h-3" style="color:var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                  </svg>
                </button>
              </div>
              <div v-if="businessUnits.length > 0">
                <label class="fv-label">BU Allocation</label>
                <div class="fv-field-sm flex items-center gap-1 px-2.5 py-1.5 rounded-lg"
                  style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border);">
                  <svg class="w-3 h-3 flex-shrink-0" style="color:var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                  </svg>
                  <span class="text-xs font-semibold truncate" style="color:var(--fv-gold);">{{ allocationLabel(row) }}</span>
                </div>
              </div>
            </div>
          </div>

          <div v-if="rowsByTab('one_time').length > 0"
            class="px-5 py-2.5 flex items-center justify-between"
            style="background:var(--fv-bg-header); border-top:1px solid var(--fv-border);">
            <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-text-muted);">One-Time Total</span>
            <span class="font-bold text-sm" style="color:var(--fv-gold);">{{ fmt(rowsByTab('one_time').reduce((s,r)=>s+(Number(r.amount)||0),0)) }}</span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════ -->
        <!-- TAB: PER EMPLOYEE                                              -->
        <!-- ══════════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'per_employee'" class="rounded-xl overflow-visible"
          style="border:1px solid var(--fv-border);">

          <div class="flex items-center justify-between px-5 py-3"
            style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
            <div>
              <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--zv-cyan, #48C4D8);">Per-Employee Expenses</p>
              <p class="text-sm font-bold mt-0.5" style="color:var(--fv-text-primary);">Employee-Linked Benefits &amp; Allowances</p>
              <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Medical insurance, mobile allowances — monthly cost = amount × headcount from Manpower.</p>
            </div>
            <button @click="addRow('per_employee')" class="fv-add-btn">
              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add
            </button>
          </div>

          <div v-if="employeeExpenseItems.length === 0"
            class="mx-4 mt-3 p-3 rounded-lg text-xs"
            style="background:rgba(186,117,23,0.08); border:1px solid var(--fv-gold-border); color:var(--fv-gold);">
            ⚠ No Employee Expense items configured. Go to <strong>Company Settings → Costs &amp; Expenses</strong> and tick <em>Employee Expense</em> on relevant items.
          </div>

          <div v-if="rowsByTab('per_employee').length === 0"
            class="p-8 text-center text-xs" style="color:var(--fv-text-muted);">
            No per-employee expenses yet.
          </div>

          <div v-for="(row, ri) in rowsByTab('per_employee')" :key="row._id"
            class="px-5 py-4"
            style="border-bottom:1px solid var(--fv-border);"
            :style="ri % 2 === 0 ? 'background:var(--fv-bg);' : 'background:var(--fv-bg-card);'">

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 items-end">
              <!-- Expense Name — employee items only -->
              <div class="lg:col-span-2">
                <label class="fv-label">Expense Name</label>
                <select v-model="row.expense_item_id" class="fv-select w-full fv-field-sm">
                  <option :value="null">— select —</option>
                  <option v-for="item in employeeExpenseItems" :key="item.id" :value="item.id">
                    {{ item.category_name }} — {{ item.name }}
                  </option>
                </select>
              </div>
              <!-- Amount per employee -->
              <div>
                <label class="fv-label">Amount / Employee <span class="font-normal normal-case" style="color:var(--fv-text-muted);">/mo</span></label>
                <input type="number" min="0" step="1" v-model.number="row.amount"
                  class="fv-input w-full fv-field-sm fv-input-num"/>
              </div>
              <!-- Frequency -->
              <div>
                <label class="fv-label">Frequency</label>
                <select v-model="row.frequency" class="fv-select w-full fv-field-sm">
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly</option>
                  <option value="annual">Annual</option>
                </select>
              </div>
              <!-- Annual Inc -->
              <div>
                <label class="fv-label">Annual Inc. %</label>
                <input type="number" min="0" max="100" step="0.01" v-model.number="row.annual_increase_pct"
                  class="fv-input w-full fv-field-sm fv-input-pct"/>
              </div>
              <!-- Delete -->
              <div class="flex items-end justify-end">
                <button type="button" @click="removeRow(row._id)" class="fv-action-btn fv-action-btn-danger">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Dept + Title selectors + dates + policy -->
            <div class="mt-2 grid grid-cols-1 lg:grid-cols-2 gap-2">
              <!-- Departments -->
              <div>
                <label class="fv-label">Apply to Departments <span class="font-normal normal-case" style="color:var(--fv-text-muted);">(empty = all)</span></label>
                <div class="relative" :data-id="row._id + '-dept'">
                  <div class="min-h-[32px] rounded-lg px-2.5 py-1 flex flex-wrap gap-1 cursor-pointer fv-field-sm"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border);"
                    @click.stop="toggleDropdown(row._id + '-dept')">
                    <span v-if="!row.applied_department_ids?.length" class="text-xs leading-5" style="color:var(--fv-text-muted);">All departments</span>
                    <span v-for="dId in row.applied_department_ids" :key="dId"
                      class="fv-tag flex items-center gap-0.5">
                      {{ departments.find(d => d.id === dId)?.department_name ?? dId }}
                      <button type="button" @click.stop="row.applied_department_ids = row.applied_department_ids.filter(x => x !== dId)" style="color:var(--zv-cyan, #48C4D8);">×</button>
                    </span>
                  </div>
                 <div v-if="openDropdown === row._id + '-dept'"
                    class="absolute left-0 right-0 mt-1 rounded-lg shadow-xl z-50"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border);"
                    @click.stop>
                    <label v-for="dept in departments" :key="dept.id"
                      class="flex items-center gap-2 px-3 py-1.5 cursor-pointer text-xs hover:bg-opacity-80"
                      style="color:var(--fv-text-primary);">
                      <input type="checkbox" :value="dept.id" v-model="row.applied_department_ids" style="accent-color:var(--zv-teal, #1490A8);"/>
                      {{ dept.department_name }}
                    </label>
                  </div>
                </div>
              </div>
              <!-- Titles -->
              <div>
                <label class="fv-label">Apply to Titles <span class="font-normal normal-case" style="color:var(--fv-text-muted);">(empty = all in selected depts)</span></label>
                <div class="relative" :data-id="row._id + '-title'">
                  <div class="min-h-[32px] rounded-lg px-2.5 py-1 flex flex-wrap gap-1 cursor-pointer fv-field-sm"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border);"
                    @click.stop="toggleDropdown(row._id + '-title')">
                    <span v-if="!row.applied_title_ids?.length" class="text-xs leading-5" style="color:var(--fv-text-muted);">All titles</span>
                    <span v-for="tId in row.applied_title_ids" :key="tId"
                      class="fv-tag flex items-center gap-0.5">
                      {{ titlesForDepts(row.applied_department_ids).find(t => t.id === tId)?.title_name ?? tId }}
                      <button type="button" @click.stop="row.applied_title_ids = row.applied_title_ids.filter(x => x !== tId)" style="color:var(--zv-cyan, #48C4D8);">×</button>
                    </span>
                  </div>
                 <div v-if="openDropdown === row._id + '-title'"
                    class="absolute left-0 right-0 mt-1 rounded-lg shadow-xl z-50"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border);"
                    @click.stop>
                    <label v-for="title in titlesForDepts(row.applied_department_ids)" :key="title.id"
                      class="flex items-center gap-2 px-3 py-1.5 cursor-pointer text-xs"
                      style="color:var(--fv-text-primary);">
                      <input type="checkbox" :value="title.id" v-model="row.applied_title_ids" style="accent-color:var(--zv-teal, #1490A8);"/>
                      {{ title.title_name }}
                      <span class="ml-auto" style="color:var(--fv-text-muted);">{{ title.dept_name }}</span>
                    </label>
                  </div>
                </div>
              </div>
            </div>

            <div class="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-2 items-end">
              <div>
                <label class="fv-label">Start Month</label>
                <input type="month" v-model="row.start_month" class="fv-input w-full fv-field-sm"/>
              </div>
              <div>
                <label class="fv-label">End Month</label>
                <input type="month" v-model="row.end_month" class="fv-input w-full fv-field-sm"/>
              </div>
              <div>
                <label class="fv-label">Payment Policy</label>
                <button type="button" @click="openPolicy(row)"
                  class="w-full flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-xs fv-field-sm"
                  style="background:var(--fv-bg-input); border:1px solid var(--fv-border); color:var(--fv-text-primary);">
                  <span>{{ policyLabel(row) }}</span>
                  <svg class="w-3 h-3" style="color:var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                  </svg>
                </button>
              </div>
            </div>
            <p class="mt-1.5 text-xs" style="color:var(--fv-text-muted);">
              ⓘ Monthly cost = Amount × Headcount from Manpower Projection per month.
            </p>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════ -->
        <!-- TAB: EMPLOYEE BONUS — NEW                                      -->
        <!-- ══════════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'employee_bonus'" class="rounded-xl overflow-visible"
          style="border:1px solid var(--fv-border);">

          <div class="px-5 py-3"
            style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
            <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-gold);">Employee Bonus</p>
            <p class="text-sm font-bold mt-0.5" style="color:var(--fv-text-primary);">Fixed &amp; Variable Bonus Configuration</p>
            <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">
              Fixed bonus = multiplier of monthly salary (e.g. 1.25 = 1¼ month salary).
              Variable bonus is computed when generating the Income Statement based on your selected metric.
            </p>
          </div>

          <!-- ── Company-wide Bonus Payment Schedule ─────────────────────── -->
          <div class="px-5 py-4" style="background:var(--fv-bg-card); border-bottom:1px solid var(--fv-border);">
            <p class="text-xs font-bold uppercase tracking-widest mb-3" style="color:var(--zv-cyan, #48C4D8);">Bonus Payment Schedule — Company-Wide</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <!-- Fixed bonus payment months -->
              <div>
                <label class="fv-label mb-2 block">
                  Fixed Bonus — Paid in Month(s)
                  <span class="font-normal normal-case ml-1" style="color:var(--fv-text-muted);">multi-select</span>
                </label>
                <div class="relative">
                  <div class="min-h-[32px] rounded-lg px-2.5 py-1 flex flex-wrap gap-1 cursor-pointer fv-field-sm"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border);"
                    @click.stop="toggleDropdown('bonus-fixed-months')">
                    <span v-if="!bonusPayment.fixed_months?.length" class="text-xs leading-5" style="color:var(--fv-text-muted);">— select payment month(s) —</span>
                    <span v-for="m in bonusPayment.fixed_months" :key="m"
                      class="fv-tag fv-tag-gold flex items-center gap-0.5">
                      {{ monthLabels[m-1] }}
                      <button type="button" @click.stop="bonusPayment.fixed_months = bonusPayment.fixed_months.filter(x => x !== m)" style="color:var(--fv-gold);">×</button>
                    </span>
                  </div>
                  <div v-if="openDropdown === 'bonus-fixed-months'"
                    class="absolute left-0 right-0 mt-1 rounded-lg shadow-xl z-50"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border);"
                    @click.stop>
                    <label v-for="o in openMonthOptions" :key="o.idx+1"
                      class="flex items-center gap-2 px-3 py-1.5 cursor-pointer text-xs"
                      style="color:var(--fv-text-primary);">
                      <input type="checkbox" :value="o.idx+1" v-model="bonusPayment.fixed_months" style="accent-color:var(--fv-gold);"/>
                      {{ o.lbl }}
                    </label>
                  </div>
                </div>
              </div>
              <!-- Variable bonus payment months -->
              <div>
                <label class="fv-label mb-2 block">
                  Variable Bonus — Paid in Month(s)
                  <span class="font-normal normal-case ml-1" style="color:var(--fv-text-muted);">multi-select</span>
                </label>
                <div class="relative">
                  <div class="min-h-[32px] rounded-lg px-2.5 py-1 flex flex-wrap gap-1 cursor-pointer fv-field-sm"
                    style="background:var(--fv-bg-input); border:1px solid var(--fv-border);"
                    @click.stop="toggleDropdown('bonus-var-months')">
                    <span v-if="!bonusPayment.variable_months?.length" class="text-xs leading-5" style="color:var(--fv-text-muted);">— select payment month(s) —</span>
                    <span v-for="m in bonusPayment.variable_months" :key="m"
                      class="fv-tag fv-tag-gold flex items-center gap-0.5">
                      {{ monthLabels[m-1] }}
                      <button type="button" @click.stop="bonusPayment.variable_months = bonusPayment.variable_months.filter(x => x !== m)" style="color:var(--fv-gold);">×</button>
                    </span>
                  </div>
                  <div v-if="openDropdown === 'bonus-var-months'"
                    class="absolute left-0 right-0 mt-1 rounded-lg shadow-xl z-50"
                    style="background:var(--fv-bg-card); border:1px solid var(--fv-border);"
                    @click.stop>
                    <label v-for="o in openMonthOptions" :key="o.idx+1"
                      class="flex items-center gap-2 px-3 py-1.5 cursor-pointer text-xs"
                      style="color:var(--fv-text-primary);">
                      <input type="checkbox" :value="o.idx+1" v-model="bonusPayment.variable_months" style="accent-color:var(--fv-gold);"/>
                      {{ o.lbl }}
                    </label>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- No departments warning -->
          <div v-if="departments.length === 0"
            class="mx-4 mt-3 p-3 rounded-lg text-xs"
            style="background:rgba(186,117,23,0.08); border:1px solid var(--fv-gold-border); color:var(--fv-gold);">
            ⚠ No departments configured in Company Settings → Manpower.
          </div>

          <!-- Department accordion -->
          <div v-for="dept in departments" :key="dept.id"
            class="border-b" style="border-color:var(--fv-border);">

            <!-- Dept header -->
            <button type="button"
              class="w-full flex items-center justify-between px-5 py-3 text-left"
              style="background:var(--fv-bg-card);"
              @click="toggleBonusDept(dept.id)">
              <div class="flex items-center gap-2">
                <svg class="w-3.5 h-3.5 transition-transform"
                  :style="openBonusDepts.includes(dept.id) ? 'transform:rotate(90deg);' : ''"
                  style="color:var(--fv-blue);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
                <span class="text-sm font-semibold" style="color:var(--fv-text-primary);">{{ dept.department_name }}</span>
                <span class="fv-tag" style="background:var(--fv-blue-dim); color:var(--zv-cyan, #48C4D8); border-color:var(--fv-blue-border);">
                  {{ dept.titles?.length ?? 0 }} titles
                </span>
                <span v-if="dept.business_unit" class="fv-tag-gold">{{ dept.business_unit }}</span>
                <span class="fv-tag" style="background:rgba(100,116,139,0.1); color:#64748b;">{{ dept.cost_center?.replace(/_/g,' ') }}</span>
              </div>
              <span class="text-xs" style="color:var(--fv-text-muted);">
                {{ bonusRowsForDept(dept.id).filter(r => r.fixed_bonus_months > 0 || r.variable_bonus_config?.enabled).length }}
                / {{ dept.titles?.length ?? 0 }} configured
              </span>
            </button>

            <!-- Title rows -->
            <div v-if="openBonusDepts.includes(dept.id)">
              <div v-if="!dept.titles?.length"
                class="px-5 py-3 text-xs" style="color:var(--fv-text-muted);">
                No titles under this department.
              </div>

              <!-- Column headers -->
              <div v-if="dept.titles?.length"
                class="grid gap-2 px-5 py-2 text-xs font-bold uppercase tracking-widest"
                style="grid-template-columns:1.6fr 1fr 1fr 1.6fr; color:var(--fv-text-muted); border-bottom:1px solid var(--fv-border); background:var(--fv-bg);">
                <span>Title</span>
                <span>Fixed Bonus (months)</span>
                <span>Variable Bonus</span>
                <span>Variable Config</span>
              </div>

              <div v-for="title in dept.titles" :key="title.id"
                class="grid gap-2 px-5 py-3 items-center border-b"
                style="grid-template-columns:1.6fr 1fr 1fr 1.6fr; border-color:var(--fv-border); background:var(--fv-bg);">

                <!-- Title name -->
                <div class="text-sm font-medium" style="color:var(--fv-text-primary);">{{ title.title_name }}</div>

                <!-- Fixed bonus months -->
                <div>
                  <input type="number" min="0" step="0.25"
                    placeholder="0.00"
                    :value="getBonusRow(dept, title).fixed_bonus_months"
                    @input="setBonusField(dept, title, 'fixed_bonus_months', +$event.target.value)"
                    class="fv-input fv-field-sm fv-input-num w-full"/>
                  <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">× monthly salary</p>
                </div>

                <!-- Variable bonus toggle -->
                <div>
                  <label class="flex items-center gap-2 cursor-pointer">
                    <div class="relative">
                      <input type="checkbox"
                        :checked="getBonusRow(dept, title).variable_bonus_config?.enabled"
                        @change="setBonusField(dept, title, 'variable_bonus_config', {
                          ...getBonusRow(dept, title).variable_bonus_config,
                          enabled: $event.target.checked
                        })"
                        class="sr-only"/>
                      <div class="w-8 h-4 rounded-full transition-colors"
                        :style="getBonusRow(dept, title).variable_bonus_config?.enabled
                          ? 'background:var(--fv-blue);'
                          : 'background:var(--fv-border);'">
                        <div class="w-3 h-3 bg-white rounded-full absolute top-0.5 transition-transform"
                          :style="getBonusRow(dept, title).variable_bonus_config?.enabled
                            ? 'transform:translateX(17px);'
                            : 'transform:translateX(2px);'"></div>
                      </div>
                    </div>
                    <span class="text-xs" style="color:var(--fv-text-muted);">
                      {{ getBonusRow(dept, title).variable_bonus_config?.enabled ? 'Enabled' : 'Off' }}
                    </span>
                  </label>
                </div>

                <!-- Variable bonus config — shown when enabled -->
                <div v-if="getBonusRow(dept, title).variable_bonus_config?.enabled"
                  class="grid grid-cols-2 gap-2">
                  <!-- % input -->
                  <div>
                    <label class="fv-label">% of</label>
                    <div class="flex items-center gap-1">
                      <input type="number" min="0" max="100" step="0.01"
                        :value="getBonusRow(dept, title).variable_bonus_config?.pct ?? 0"
                        @input="setBonusVarField(dept, title, 'pct', +$event.target.value)"
                        class="fv-input fv-field-sm fv-input-pct w-full"/>
                      <span class="text-xs" style="color:var(--fv-text-muted);">%</span>
                    </div>
                  </div>
                  <!-- Basis -->
                  <div>
                    <label class="fv-label">Metric</label>
                    <select
                      :value="getBonusRow(dept, title).variable_bonus_config?.basis ?? 'revenues'"
                      @change="setBonusVarField(dept, title, 'basis', $event.target.value)"
                      class="fv-select fv-field-sm w-full">
                      <option value="revenues">Revenues</option>
                      <option value="gross_profit">Gross Profit</option>
                      <option value="ebitda">EBITDA</option>
                      <option value="ebit">EBIT</option>
                      <option value="ebt">EBT</option>
                    </select>
                  </div>
                  <!-- Scope -->
                  <div>
                    <label class="fv-label">Scope</label>
                    <select
                      :value="getBonusRow(dept, title).variable_bonus_config?.scope ?? 'total'"
                      @change="setBonusVarField(dept, title, 'scope', $event.target.value)"
                      class="fv-select fv-field-sm w-full">
                      <option value="total">Total Company</option>
                      <option value="business_unit">By Business Unit</option>
                    </select>
                  </div>
                  <!-- BU selector — shown when scope = business_unit -->
                  <div v-if="getBonusRow(dept, title).variable_bonus_config?.scope === 'business_unit'">
                    <label class="fv-label">Business Unit</label>
                    <select
                      :value="getBonusRow(dept, title).variable_bonus_config?.business_unit_name ?? null"
                      @change="setBonusVarField(dept, title, 'business_unit_name', $event.target.value || null)"
                      class="fv-select fv-field-sm w-full">
                      <option :value="null">— select BU —</option>
                      <option v-for="bu in businessUnits" :key="bu" :value="bu">{{ bu }}</option>
                    </select>
                  </div>
                </div>
                <div v-else class="text-xs" style="color:var(--fv-text-muted);">—</div>
              </div>
            </div>
          </div>

          <div v-if="departments.length > 0"
            class="px-5 py-2.5 text-xs" style="color:var(--fv-text-muted); background:var(--fv-bg-header); border-top:1px solid var(--fv-border);">
            ⓘ Fixed bonus amount is computed during Financial Results using net salary from Manpower Projection.
            Variable bonus % is applied to the chosen metric at income statement generation time.
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════ -->
        <!-- RESULTS TABLE                                                  -->
        <!-- ══════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
          style="border:1px solid var(--fv-border);">
          <div class="px-5 py-3" style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
            <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-gold);">Monthly Expense Schedule</p>
            <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Last calculated results — {{ plan.study_currency }}</p>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th class="text-left px-4 py-2 font-bold uppercase tracking-widest sticky left-0 z-10"
                    style="color:var(--fv-text-muted); background:var(--fv-bg); min-width:160px;">Expense Type</th>
                  <th v-for="r in visibleResults" :key="r.month_index"
                    class="text-right px-3 py-2 font-semibold whitespace-nowrap"
                    style="color:var(--zv-cyan, #48C4D8);">{{ r.month }}</th>
                  <th class="text-right px-4 py-2 font-bold" style="color:var(--fv-gold);">{{ lockedMonths.length ? 'Remaining' : 'Total' }}</th>
                </tr>
              </thead>
              <tbody>
                <!-- Variable -->
                <tr v-if="visibleResults.some(r=>r.total_percentage>0)"
                  style="border-top:1px solid var(--fv-border);">
                  <td class="px-4 py-2 sticky left-0 z-10" style="color:var(--fv-text-primary); background:var(--fv-bg-card);">Variable (%)</td>
                  <td v-for="r in visibleResults" :key="r.month_index" class="text-right px-3 py-2" style="color:var(--fv-text-primary);">
                    {{ fmt(r.total_percentage) }}
                  </td>
                  <td class="text-right px-4 py-2 font-semibold" style="color:var(--fv-text-primary);">
                    {{ fmt(visibleResults.reduce((s,r)=>s+r.total_percentage,0)) }}
                  </td>
                </tr>
                <!-- Fixed Recurring -->
                <tr v-if="visibleResults.some(r=>r.total_fixed_recurring>0)"
                  style="border-top:1px solid var(--fv-border);">
                  <td class="px-4 py-2 sticky left-0 z-10" style="color:var(--fv-text-primary); background:var(--fv-bg-card);">Fixed Recurring</td>
                  <td v-for="r in visibleResults" :key="r.month_index" class="text-right px-3 py-2" style="color:var(--fv-text-primary);">
                    {{ fmt(r.total_fixed_recurring) }}
                  </td>
                  <td class="text-right px-4 py-2 font-semibold" style="color:var(--fv-text-primary);">
                    {{ fmt(visibleResults.reduce((s,r)=>s+r.total_fixed_recurring,0)) }}
                  </td>
                </tr>
                <!-- One-Time -->
                <tr v-if="visibleResults.some(r=>r.total_one_time>0)"
                  style="border-top:1px solid var(--fv-border);">
                  <td class="px-4 py-2 sticky left-0 z-10" style="color:var(--fv-text-primary); background:var(--fv-bg-card);">One-Time</td>
                  <td v-for="r in visibleResults" :key="r.month_index" class="text-right px-3 py-2" style="color:var(--fv-text-primary);">
                    {{ fmt(r.total_one_time) }}
                  </td>
                  <td class="text-right px-4 py-2 font-semibold" style="color:var(--fv-text-primary);">
                    {{ fmt(visibleResults.reduce((s,r)=>s+r.total_one_time,0)) }}
                  </td>
                </tr>
                <!-- Per-Employee -->
                <tr v-if="visibleResults.some(r=>r.total_per_employee>0)"
                  style="border-top:1px solid var(--fv-border);">
                  <td class="px-4 py-2 sticky left-0 z-10" style="color:var(--fv-text-primary); background:var(--fv-bg-card);">Per-Employee</td>
                  <td v-for="r in visibleResults" :key="r.month_index" class="text-right px-3 py-2" style="color:var(--fv-text-primary);">
                    {{ fmt(r.total_per_employee) }}
                  </td>
                  <td class="text-right px-4 py-2 font-semibold" style="color:var(--fv-text-primary);">
                    {{ fmt(visibleResults.reduce((s,r)=>s+r.total_per_employee,0)) }}
                  </td>
                </tr>
                <!-- Bonus row — always shown as "computed at Income Statement" -->
                <!-- <tr style="border-top:1px solid var(--fv-border);">
                  <td class="px-4 py-2 sticky left-0 z-10" style="color:var(--fv-text-muted); background:var(--fv-bg-card);">
                    Employee Bonus
                    <span class="fv-tag ml-1" style="background:var(--fv-gold-dim); color:var(--fv-gold); border-color:var(--fv-gold-border);">at IS</span>
                  </td>
                  <td v-for="r in visibleResults" :key="r.month_index" class="text-right px-3 py-2" style="color:var(--fv-text-muted);">—</td>
                  <td class="text-right px-4 py-2" style="color:var(--fv-text-muted);">—</td>
                </tr> -->
                <!-- Grand Total -->
                <tr style="border-top:2px solid var(--fv-border); background:var(--fv-bg-header);">
                  <td class="px-4 py-2.5 font-bold sticky left-0 z-10" style="color:var(--fv-gold); background:var(--fv-bg-header);">Total OPEX</td>
                  <td v-for="r in visibleResults" :key="r.month_index" class="text-right px-3 py-2.5 font-bold" style="color:var(--fv-gold);">
                    {{ fmt(r.total_opex) }}
                  </td>
                  <td class="text-right px-4 py-2.5 font-bold text-sm" style="color:var(--fv-gold);">
                    {{ fmt(visibleResults.reduce((s,r)=>s+r.total_opex,0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ── Summary card ───────────────────────────────────────────── -->
        <div class="rounded-xl p-4" style="border:1px solid var(--fv-border); background:var(--fv-bg-card);">
          <p class="text-xs font-bold uppercase tracking-widest mb-3" style="color:var(--zv-cyan, #48C4D8);">Summary — Items by Type</p>
          <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            <div v-for="tab in expenseTabs" :key="tab.key"
              class="rounded-lg p-3" style="background:var(--fv-bg);">
              <p class="text-xs mb-0.5" style="color:var(--fv-text-muted);">{{ tab.label }}</p>
              <p class="font-bold text-sm" style="color:var(--fv-text-primary);">{{ rowsByTab(tab.key).length }} items</p>
              <p class="text-xs mt-0.5" style="color:var(--fv-gold);">{{ fmt(tabAnnualY1(tab.key)) }} / yr</p>
            </div>
          </div>
          <div class="mt-3 pt-3 flex items-center justify-between" style="border-top:1px solid var(--fv-border);">
            <span class="text-xs font-medium" style="color:var(--fv-text-muted);">Total Fixed Operating Expenses (Year 1, annualized)</span>
            <span class="font-bold text-lg" style="color:var(--fv-gold);">{{ fmt(fixedAnnualY1) }}</span>
          </div>
        </div>

      </div><!-- end content -->

    </div>
  </AuthenticatedLayout>

  <!-- ══════════════════════════════════════════════════════════════════ -->
  <!-- PAYMENT POLICY MODAL                                               -->
  <!-- ══════════════════════════════════════════════════════════════════ -->
  <Teleport to="body">
    <div v-if="policyRow"
      class="fixed inset-0 z-50 flex items-center justify-center"
      style="background:rgba(0,0,0,0.55);"
      @click.self="policyRow = null">
      <div class="w-full max-w-md rounded-xl fv-modal overflow-hidden" @click.stop>
        <div class="px-5 py-4" style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
          <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--zv-cyan, #48C4D8);">Payment Policy</p>
          <p class="text-sm font-bold mt-0.5" style="color:var(--fv-text-primary);">When is this expense paid?</p>
        </div>
        <div class="p-5 space-y-4">
          <!-- Presets -->
          <div class="grid grid-cols-2 gap-2">
            <button v-for="p in policyPresets" :key="p.value"
              type="button"
              @click="policyDraft.preset = p.value"
              class="px-3 py-2 rounded-lg text-xs font-semibold transition-all"
              :style="policyDraft.preset === p.value
                ? 'background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);'
                : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
              {{ p.label }}
            </button>
          </div>
          <!-- Note -->
          <p class="text-xs" style="color:var(--fv-text-muted);">
            <template v-if="policyDraft.preset === 'cash'">Cash — paid in the same month the expense is incurred.</template>
            <template v-else-if="policyDraft.preset === 'quarterly'">Quarterly — expenses accumulate and are paid every 3 months.</template>
            <template v-else-if="policyDraft.preset === 'semi_annually'">Semi-Annually — paid every 6 months.</template>
            <template v-else-if="policyDraft.preset === 'annually'">Annually — paid once a year.</template>
            <template v-else-if="policyDraft.preset === 'custom'">Define your own schedule — 3 tranches, must sum to 100%.</template>
          </p>
          <!-- Custom tranches -->
          <div v-if="policyDraft.preset === 'custom'" class="space-y-2 max-h-40 overflow-y-auto">
            <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--zv-cyan, #48C4D8);">Custom Tranches — 3 Tranches <span class="font-normal normal-case" style="color:var(--fv-text-muted);">— must sum to 100%</span></p>
            <div v-for="(t, ti) in policyDraft.tranches" :key="ti"
              class="grid grid-cols-2 gap-2 p-3 rounded-lg"
              style="background:var(--fv-bg); border:1px solid var(--fv-border);">
              <div>
                <label class="fv-label">Tranche {{ ti + 1 }} %</label>
                <input type="number" min="0" max="100" step="1" v-model.number="t.pct"
                  class="fv-input fv-field-sm fv-input-pct w-full"/>
              </div>
              <div>
                <label class="fv-label">Due in (days)</label>
                <input type="number" min="0" step="1" v-model.number="t.days"
                  class="fv-input fv-field-sm fv-input-num w-full"/>
              </div>
            </div>
            <div class="text-xs font-medium"
              :style="tranchesValid ? 'color:var(--zv-green, #22c55e);' : 'color:var(--zv-orange, #f97316);'">
              Tranches sum to {{ trancheSum }}% {{ tranchesValid ? '✓' : '(must equal 100%)' }}
            </div>
          </div>
        </div>
        <div class="flex items-center justify-end gap-3 px-5 py-3" style="border-top:1px solid var(--fv-border);">
          <button @click="policyRow = null" class="text-xs px-4 py-2" style="color:var(--fv-text-muted);">Cancel</button>
          <button @click="applyPolicy"
            :disabled="policyDraft.preset === 'custom' && !tranchesValid"
            class="text-xs font-bold px-5 py-2 rounded-lg disabled:opacity-40"
            style="background:var(--fv-blue); color:#fff; border:none;">
            Apply
          </button>
        </div>
      </div>
    </div>
  </Teleport>

  <!-- ══════════════════════════════════════════════════════════════════ -->
  <!-- ALLOCATION MODAL                                                   -->
  <!-- ══════════════════════════════════════════════════════════════════ -->
  <Teleport to="body">
    <div v-if="allocationRow"
      class="fixed inset-0 z-50 flex items-center justify-center"
      style="background:rgba(0,0,0,0.55);"
      @click.self="allocationRow = null">
      <div class="w-full max-w-lg rounded-xl fv-modal overflow-hidden" @click.stop>
        <div class="px-5 py-4" style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
          <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-gold);">Business Unit Allocation</p>
          <p class="text-sm font-bold mt-0.5" style="color:var(--fv-text-primary);">How should this expense be split across Business Units?</p>
          <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Applied to all plan stages (Master + Q1/Q2/Q3) simultaneously.</p>
        </div>

        <div class="p-5 space-y-4">

          <!-- No BUs -->
          <div v-if="businessUnits.length === 0"
            class="p-4 rounded-lg text-xs text-center"
            style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);">
            No Business Units found. Add Cost-of-Service departments with a Business Unit name in Company Settings → Manpower.
          </div>

          <template v-else>
            <!-- Method selector -->
            <div>
              <label class="fv-label mb-2 block">Allocation Method</label>
              <div class="grid grid-cols-2 gap-2">
                <button v-for="method in allocationMethods" :key="method.value"
                  type="button"
                  @click="allocDraft.method = method.value; autoFillAlloc()"
                  class="px-3 py-2.5 rounded-lg text-xs font-semibold text-left transition-all"
                  :style="allocDraft.method === method.value
                    ? 'background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border); color:var(--fv-gold);'
                    : 'background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
                  <p class="font-bold">{{ method.label }}</p>
                  <p class="font-normal mt-0.5" style="opacity:0.75;">{{ method.desc }}</p>
                </button>
              </div>
            </div>

            <!-- BU splits preview / editor -->
            <div>
              <div class="flex items-center justify-between mb-2">
                <p class="fv-label">Business Unit Splits</p>
                <span class="text-xs font-semibold"
                  :style="allocSplitsValid ? 'color:var(--zv-green, #22c55e);' : 'color:var(--zv-orange, #f97316);'">
                  {{ allocSplitsSum.toFixed(1) }}% {{ allocSplitsValid ? '✓' : '(must = 100%)' }}
                </span>
              </div>
              <div class="space-y-2">
                <div v-for="bu in businessUnits" :key="bu"
                  class="flex items-center gap-3 px-4 py-2.5 rounded-lg"
                  style="background:var(--fv-bg); border:1px solid var(--fv-border);">
                  <span class="text-sm font-medium flex-1" style="color:var(--fv-text-primary);">{{ bu }}</span>
                  <div class="flex items-center gap-1.5">
                    <input v-if="allocDraft.method === 'custom'"
                      type="number" min="0" max="100" step="0.1"
                      :value="allocDraft.splits[bu] ?? 0"
                      @input="allocDraft.splits[bu] = +$event.target.value"
                      class="fv-input fv-field-sm fv-input-pct text-center"
                      style="width:72px;"/>
                    <span v-else
                      class="text-sm font-bold"
                      style="color:var(--fv-gold); min-width:48px; text-align:right;">
                      {{ ((allocDraft.splits[bu] ?? 0)).toFixed(1) }}%
                    </span>
                    <span class="text-xs" style="color:var(--fv-text-muted);">%</span>
                  </div>
                </div>
              </div>
              <p v-if="allocDraft.method !== 'custom'" class="text-xs mt-1.5" style="color:var(--fv-text-muted);">
                <template v-if="allocDraft.method === 'equally'">Equal split across all {{ businessUnits.length }} business units.</template>
                <template v-else-if="allocDraft.method === 'by_revenue'">Split based on each BU's revenue share from the active forecast stage. Recomputed monthly at calculate time.</template>
                <template v-else-if="allocDraft.method === 'by_manpower'">Split based on each BU's headcount share from Manpower Projection. Recomputed monthly at calculate time.</template>
              </p>
              <p v-else class="text-xs mt-1.5" style="color:var(--fv-text-muted);">
                Enter custom percentages. Must sum to exactly 100%.
              </p>
            </div>
          </template>
        </div>

        <div class="flex items-center justify-end gap-3 px-5 py-3" style="border-top:1px solid var(--fv-border);">
          <button @click="allocationRow = null" class="text-xs px-4 py-2" style="color:var(--fv-text-muted);">Cancel</button>
          <button @click="applyAllocation"
            :disabled="businessUnits.length === 0 || (allocDraft.method === 'custom' && !allocSplitsValid)"
            class="text-xs font-bold px-5 py-2 rounded-lg disabled:opacity-40"
            style="background:var(--fv-gold); color:#000; border:none;">
            Apply to All Stages
          </button>
        </div>
      </div>
    </div>
  </Teleport>

</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { Head } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ── Props ──────────────────────────────────────────────────────────────
const props = defineProps({
  lockedMonths:      { type: Array,  default: () => [] },
  company:           { type: Object, required: true },
  plan:              { type: Object, required: true },
  expenseCategories: { type: Array,  default: () => [] },
  serviceCategories: { type: Array,  default: () => [] },  // { id, name, items:[{id,name}] }
  departments:       { type: Array,  default: () => [] },
  businessUnits:     { type: Array,  default: () => [] },
  savedRows:         { type: Array,  default: () => [] },
  savedResults:      { type: Array,  default: () => [] },
  savedBonusPayment: { type: Object, default: () => ({}) },
  monthLabels:       { type: Array,  default: () => [] },
  planNav:           { type: Object, default: () => ({}) },
})

// ── Tab definitions ────────────────────────────────────────────────────
const expenseTabs = [
  { key: 'percentage',      label: 'Variable %',       icon: '📊',
    activeStyle: 'background:rgba(72,196,216,0.1); border:1px solid rgba(72,196,216,0.3); color:#48C4D8;' },
  { key: 'fixed_recurring', label: 'Fixed Recurring',  icon: '🔁',
    activeStyle: 'background:rgba(72,196,216,0.1); border:1px solid rgba(72,196,216,0.3); color:#48C4D8;' },
  { key: 'one_time',        label: 'One-Time',         icon: '⚡',
    activeStyle: 'background:rgba(72,196,216,0.1); border:1px solid rgba(72,196,216,0.3); color:#48C4D8;' },
  { key: 'per_employee',    label: 'Per Employee',     icon: '👤',
    activeStyle: 'background:rgba(72,196,216,0.1); border:1px solid rgba(72,196,216,0.3); color:#48C4D8;' },
  { key: 'employee_bonus',  label: 'Employee Bonus',   icon: '🏆',
    activeStyle: 'background:rgba(186,117,23,0.15); border:1px solid rgba(186,117,23,0.35); color:var(--fv-gold);' },
]
const activeTab = ref('fixed_recurring')

// ── Row state ──────────────────────────────────────────────────────────
let _uid = 0
function uid() { return ++_uid }

function defaultRow(tabType) {
  const base = {
    _id:                   uid(),
    tab_type:              tabType,
    expense_category_id:   null,
    expense_item_id:       null,
    start_month:           props.plan.start_month ?? null,
    end_month:             null,
    annual_increase_pct:   0,
    payment_policy:        { preset: 'cash', tranches: [{ pct: 34, days: 30 }, { pct: 33, days: 60 }, { pct: 33, days: 90 }] },
    allocation_config:     { method: 'equally', splits: Object.fromEntries(props.businessUnits.map(bu => [bu, props.businessUnits.length > 0 ? 100 / props.businessUnits.length : 0])) },
  }
  if (tabType === 'percentage')      return { ...base, service_category_id: null, service_item_id: null, pct_basis: 'pct_revenue', rate: 0 }
  if (tabType === 'fixed_recurring') return { ...base, frequency: 'monthly', amount: 0 }
  if (tabType === 'one_time')        return { ...base, amount: 0, amortization_months: 12 }
  if (tabType === 'per_employee')    return { ...base, amount: 0, frequency: 'monthly', applied_department_ids: [], applied_title_ids: [] }
  if (tabType === 'employee_bonus')  return { ...base, manpower_department_id: null, manpower_title_id: null, department_name: '', title_name: '', fixed_bonus_months: 0, variable_bonus_config: { enabled: false, pct: 0, basis: 'revenues', scope: 'total', business_unit_name: null } }
  return base
}

// Hydrate saved rows with _id
const allRows = ref(
  props.savedRows.map(r => ({ ...r, _id: uid() }))
)

function rowsByTab(tab) {
  if (tab === 'employee_bonus') return bonusRows.value
  return allRows.value.filter(r => r.tab_type === tab)
}

function addRow(tab) {
  allRows.value.push(defaultRow(tab))
}

function removeRow(id) {
  allRows.value = allRows.value.filter(r => r._id !== id)
}

// ── Employee Bonus helpers ─────────────────────────────────────────────
const openBonusDepts = ref([])

function toggleBonusDept(deptId) {
  if (openBonusDepts.value.includes(deptId)) {
    openBonusDepts.value = openBonusDepts.value.filter(id => id !== deptId)
  } else {
    openBonusDepts.value.push(deptId)
  }
}

// Bonus rows are stored in allRows as tab_type = 'employee_bonus'
const bonusRows = computed(() => allRows.value.filter(r => r.tab_type === 'employee_bonus'))

function bonusRowsForDept(deptId) {
  return bonusRows.value.filter(r => r.manpower_department_id === deptId)
}

function getBonusRow(dept, title) {
  let row = allRows.value.find(r =>
    r.tab_type === 'employee_bonus' &&
    r.manpower_title_id === title.id &&
    r.manpower_department_id === dept.id
  )
  if (!row) {
    row = {
      _id:                    uid(),
      tab_type:               'employee_bonus',
      expense_category_id:    null,
      expense_item_id:        null,
      start_month:            props.plan.start_month ?? null,
      end_month:              null,
      annual_increase_pct:    0,
      payment_policy:         { preset: 'immediate', tranches: [] },
      allocation_config:      { method: 'equally', splits: {} },
      manpower_department_id: dept.id,
      manpower_title_id:      title.id,
      department_name:        dept.department_name,
      title_name:             title.title_name,
      fixed_bonus_months:     0,
      variable_bonus_config:  { enabled: false, pct: 0, basis: 'revenues', scope: 'total', business_unit_name: null },
    }
    allRows.value.push(row)
  }
  return row
}

function setBonusField(dept, title, field, value) {
  const row = getBonusRow(dept, title)
  row[field] = value
}

function setBonusVarField(dept, title, field, value) {
  const row = getBonusRow(dept, title)
  row.variable_bonus_config = { ...(row.variable_bonus_config ?? {}), [field]: value }
}

// ── Category / item helpers ────────────────────────────────────────────
function itemsByCategory(catId) {
  if (!catId) return []
  return props.expenseCategories.find(c => c.id === catId)?.items ?? []
}

// ── Service category / item helpers (for Variable % tab) ───────────────
function serviceItemsByCategory(catId) {
  if (!catId) return props.serviceCategories.flatMap(sc => sc.items ?? [])
  return props.serviceCategories.find(sc => sc.id === catId)?.items ?? []
}

const employeeExpenseItems = computed(() => {
  const items = []
  for (const cat of props.expenseCategories) {
    for (const item of (cat.items ?? [])) {
      if (item.is_employee_expense) {
        items.push({ ...item, category_name: cat.name })
      }
    }
  }
  return items
})

// ── Department / title helpers ─────────────────────────────────────────
function titlesForDepts(deptIds) {
  const result = []
  for (const dept of props.departments) {
    if (!deptIds?.length || deptIds.includes(dept.id)) {
      for (const title of (dept.titles ?? [])) {
        result.push({ ...title, dept_name: dept.department_name })
      }
    }
  }
  return result
}

// ── Dropdown state (multi-select chips) ───────────────────────────────
const openDropdown = ref(null)
function toggleDropdown(key) {
  openDropdown.value = openDropdown.value === key ? null : key
}
onMounted(() => {
  document.addEventListener('click', () => { openDropdown.value = null })
})

// ── Policy modal ───────────────────────────────────────────────────────
const policyRow   = ref(null)
const policyDraft = ref({ preset: 'cash', tranches: [{ pct: 34, days: 30 }, { pct: 33, days: 60 }, { pct: 33, days: 90 }] })

const policyPresets = [
  { value: 'cash',          label: 'Cash' },
  { value: 'quarterly',     label: 'Quarterly' },
  { value: 'semi_annually', label: 'Semi-Annually' },
  { value: 'annually',      label: 'Annually' },
  { value: 'custom',        label: 'Custom' },
]

function openPolicy(row) {
  policyRow.value = row
  const saved = JSON.parse(JSON.stringify(row.payment_policy ?? { preset: 'cash', tranches: [{ pct: 34, days: 30 }, { pct: 33, days: 60 }, { pct: 33, days: 90 }] }))
  // Always ensure exactly 3 tranches
  while ((saved.tranches ?? []).length < 3) saved.tranches.push({ pct: 0, days: 0 })
  saved.tranches = saved.tranches.slice(0, 3)
  policyDraft.value = saved
}

function applyPolicy() {
  if (policyRow.value) {
    policyRow.value.payment_policy = JSON.parse(JSON.stringify(policyDraft.value))
    policyRow.value = null
  }
}

const trancheSum   = computed(() => policyDraft.value.tranches?.reduce((s, t) => s + (Number(t.pct) || 0), 0) ?? 0)
const tranchesValid = computed(() => Math.abs(trancheSum.value - 100) < 0.01)

function policyLabel(row) {
  const preset = row.payment_policy?.preset ?? 'immediate'
  return { cash: 'Cash', quarterly: 'Quarterly', semi_annually: 'Semi-Annually', annually: 'Annually', custom: 'Custom' }[preset] ?? 'Cash'
}

// ── Allocation modal ───────────────────────────────────────────────────
const allocationRow = ref(null)
const allocDraft    = ref({ method: 'equally', splits: {} })

const allocationMethods = [
  { value: 'equally',     label: 'Equal Split',         desc: '1/N per Business Unit' },
  { value: 'by_revenue',  label: 'By Revenue',          desc: 'Proportional to BU revenues' },
  { value: 'by_manpower', label: 'By Manpower Count',   desc: 'Proportional to BU headcount' },
  { value: 'custom',      label: 'Custom %',            desc: 'Enter percentages manually' },
]

function openAllocation(row) {
  allocationRow.value = row
  allocDraft.value = JSON.parse(JSON.stringify(row.allocation_config ?? { method: 'equally', splits: {} }))
  autoFillAlloc()
}

function autoFillAlloc() {
  const method = allocDraft.value.method
  const n      = props.businessUnits.length
  if (n === 0) return
  if (method === 'equally') {
    const pct = 100 / n
    props.businessUnits.forEach(bu => { allocDraft.value.splits[bu] = parseFloat(pct.toFixed(4)) })
  } else if (method === 'by_revenue' || method === 'by_manpower') {
    // Preview shows placeholder equal — actual dynamic calculation happens in PHP
    const pct = 100 / n
    props.businessUnits.forEach(bu => { allocDraft.value.splits[bu] = parseFloat(pct.toFixed(4)) })
  }
  // custom — leave as-is or init to 0
  if (method === 'custom') {
    props.businessUnits.forEach(bu => {
      if (allocDraft.value.splits[bu] == null) allocDraft.value.splits[bu] = 0
    })
  }
}

function applyAllocation() {
  if (allocationRow.value) {
    allocationRow.value.allocation_config = JSON.parse(JSON.stringify(allocDraft.value))
    allocationRow.value = null
  }
}

const allocSplitsSum   = computed(() => props.businessUnits.reduce((s, bu) => s + (Number(allocDraft.value.splits[bu]) || 0), 0))
const allocSplitsValid = computed(() => allocDraft.value.method !== 'custom' || Math.abs(allocSplitsSum.value - 100) < 0.1)

function allocationLabel(row) {
  const method = row.allocation_config?.method ?? 'equally'
  return { equally: 'Equal Split', by_revenue: 'By Revenue', by_manpower: 'By Manpower', custom: 'Custom %' }[method] ?? 'Equal Split'
}

// ── Year-1 cost estimators ─────────────────────────────────────────────
function fixedAnnualCostY1(row) {
  const amount    = Number(row.amount) || 0
  const frequency = row.frequency ?? 'monthly'
  const months = { monthly: 12, quarterly: 4, semi_annual: 2, annual: 1 }
  return amount * (months[frequency] ?? 12)
}

function tabAnnualY1(tab) {
  if (tab === 'employee_bonus') return 0
  return rowsByTab(tab).reduce((sum, r) => {
    if (tab === 'fixed_recurring') return sum + fixedAnnualCostY1(r)
    if (tab === 'one_time')        return sum + (Number(r.amount) || 0)
    return sum
  }, 0)
}

const fixedAnnualY1 = computed(() =>
  ['fixed_recurring', 'one_time'].reduce((s, tab) => s + tabAnnualY1(tab), 0)
)

// ── Bonus payment months (company-wide) ────────────────────────────────
const bonusPayment = ref({
  fixed_months:    props.savedBonusPayment?.fixed_months    ?? [],
  variable_months: props.savedBonusPayment?.variable_months ?? [],
})

// ── Results ────────────────────────────────────────────────────────────
const results = ref(props.savedResults ?? [])

// Closed months of a Modified plan are not shown or offered; totals add up the open months only.
const visibleResults = computed(() => results.value.filter(r => !props.lockedMonths.includes(r.month_index - 1)))
const openMonthOptions = computed(() => props.monthLabels.map((lbl, idx) => ({ lbl, idx })).filter(o => !props.lockedMonths.includes(o.idx)))

// ── Flash ──────────────────────────────────────────────────────────────
const flashMsg = ref(null)
let   flashTimer = null
function showFlash(type, text) {
  flashMsg.value = { type, text }
  clearTimeout(flashTimer)
  flashTimer = setTimeout(() => { flashMsg.value = null }, 3500)
}

// ── CSRF ───────────────────────────────────────────────────────────────
function getCsrf() {
  const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return c ? decodeURIComponent(c) : ''
}
async function apiFetch(url, opts = {}) {
  return fetch(url, {
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': getCsrf(), ...opts.headers },
    ...opts,
  })
}

// ── Build payload ──────────────────────────────────────────────────────
function buildPayload() {
  const rows = allRows.value.filter(r => {
    if (r.tab_type !== 'employee_bonus') return true
    return (r.fixed_bonus_months > 0) || r.variable_bonus_config?.enabled
  }).map(({ _id, ...rest }) => rest)
  return { rows, bonus_payment: bonusPayment.value }
}

// ── Save / Calculate ───────────────────────────────────────────────────
const saving      = ref(false)
const calculating = ref(false)

async function doSave() {
  if (saving.value) return
  saving.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/expenses`,
      { method: 'POST', body: JSON.stringify(buildPayload()) }
    )
    const json = await res.json()
    if (json.success) showFlash('success', 'Expenses saved.')
    else              showFlash('error', json.message || 'Save failed.')
  } catch { showFlash('error', 'Network error.') }
  finally  { saving.value = false }
}

async function doCalculate() {
  if (calculating.value) return
  calculating.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/expenses/calculate`,
      { method: 'POST', body: JSON.stringify({}) }
    )
    const json = await res.json()
    if (json.success) {
      results.value = json.results
      showFlash('success', 'Calculation complete.')
    } else {
      showFlash('error', json.message || 'Calculation failed.')
    }
  } catch { showFlash('error', 'Network error.') }
  finally  { calculating.value = false }
}

async function doSaveAndCalculate() {
  await doSave()
  await doCalculate()
}

// ── Formatter ──────────────────────────────────────────────────────────
function fmt(n) {
  if (n == null || isNaN(n)) return '—'
  return Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
.fv-locked-col { opacity: 0.45; background: rgba(148,163,184,0.08); }
/* ── Compact field sizing ──────────────────────────────────────────── */
.fv-field-sm {
  padding-top:    5px;
  padding-bottom: 5px;
  font-size:      0.8rem;
  min-height:     30px;
}
.fv-input {
  background-color: var(--fv-bg-input);
  border:           1px solid var(--fv-border);
  color:            var(--fv-text-primary);
  border-radius:    6px;
  padding:          6px 10px;
  font-size:        0.875rem;
  outline:          none;
  transition:       border-color 0.15s;
  width:            100%;
}
.fv-input:focus  { border-color: var(--fv-border-focus); }
.fv-select {
  background-color: var(--fv-bg-input);
  border:           1px solid var(--fv-border);
  color:            var(--fv-text-primary);
  border-radius:    6px;
  padding:          6px 28px 6px 10px;
  font-size:        0.875rem;
  outline:          none;
  appearance:       none;
  -webkit-appearance: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2348C4D8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 8px center;
  cursor: pointer;
}
.fv-select:focus { border-color: var(--fv-border-focus); }

/* Number inputs — cyan */
.fv-input-num {
  color:        var(--zv-cyan, #48C4D8);
  font-weight:  600;
  border-color: rgba(72, 196, 216, 0.3);
}
.fv-input-num:focus { border-color: var(--zv-cyan, #48C4D8); }

/* Percentage inputs — green */
.fv-input-pct {
  color:        var(--zv-pct, #86efac);
  font-weight:  600;
  border-color: rgba(134, 239, 172, 0.3);
}
.fv-input-pct:focus { border-color: var(--zv-pct, #86efac); }

/* Read-only calculated fields — gold */
.fv-readonly-cell {
  background:   var(--fv-gold-dim);
  border:       1px solid var(--fv-gold-border);
  border-radius: 6px;
  padding:      5px 10px;
  font-size:    0.8rem;
  font-weight:  600;
  min-height:   30px;
  display:      flex;
  align-items:  center;
  justify-content: center;
}

/* Labels */
.fv-label {
  display:       block;
  font-size:     0.65rem;
  font-weight:   700;
  text-transform: uppercase;
  letter-spacing: 0.07em;
  margin-bottom: 3px;
  color:         var(--zv-cyan, #48C4D8);
}

/* Add button */
.fv-add-btn {
  display:       flex;
  align-items:   center;
  gap:           5px;
  font-size:     0.75rem;
  font-weight:   700;
  padding:       6px 12px;
  border-radius: 8px;
  background:    var(--fv-blue-dim);
  border:        1px solid var(--fv-blue-border);
  color:         var(--zv-cyan, #48C4D8);
  flex-shrink:   0;
  white-space:   nowrap;
  cursor:        pointer;
  transition:    all 0.15s;
}
.fv-add-btn:hover {
  background: var(--fv-blue);
  color:      #fff;
}

/* Action icon buttons */
.fv-action-btn {
  width:         28px;
  height:        28px;
  display:       flex;
  align-items:   center;
  justify-content: center;
  border-radius: 6px;
  border:        1px solid transparent;
  background:    transparent;
  cursor:        pointer;
  transition:    all 0.15s;
  color:         var(--fv-text-muted);
  flex-shrink:   0;
}
.fv-action-btn-danger:hover {
  color:       var(--zv-red, #f87171);
  background:  rgba(239, 68, 68, 0.08);
  border-color:rgba(239, 68, 68, 0.2);
}
.fv-action-btn-settings:hover {
  color:       var(--fv-gold);
  background:  var(--fv-gold-dim);
  border-color:var(--fv-gold-border);
}

/* Gold tag for bonus payment months */
.fv-tag-gold {
  font-size:    0.65rem;
  font-weight:  600;
  background:   var(--fv-gold-dim);
  color:        var(--fv-gold);
  border:       1px solid var(--fv-gold-border);
  padding:      0.15rem 0.5rem;
  border-radius: 0.35rem;
}
</style>
/* ── Select wrapper used by percentage tab ──────────────────────────── */
.fv-select-wrap {
  position: relative;
  display:  block;
}
.fv-select-no-arrow {
  width:              100%;
  background-color:   var(--fv-bg-input);
  border:             1px solid var(--fv-border);
  color:              var(--fv-text-primary);
  border-radius:      6px;
  padding:            5px 28px 5px 10px;
  font-size:          0.8rem;
  outline:            none;
  appearance:         none;
  -webkit-appearance: none;
  cursor:             pointer;
  transition:         border-color 0.15s;
}
.fv-select-no-arrow:focus { border-color: var(--fv-border-focus); }
.fv-sel-arrow {
  position:       absolute;
  right:          8px;
  top:            50%;
  transform:      translateY(-50%);
  pointer-events: none;
  font-size:      0.65rem;
  color:          var(--zv-cyan, #48C4D8);
  line-height:    1;
}