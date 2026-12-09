<template>
  <Head :title="isEdit ? `Edit Plan — ${plan.name}` : `New Financial Plan — ${company.name}`" />
  <AuthenticatedLayout>
    <PlanNav v-if="planNav && isEdit" v-bind="planNav" />
    <div class="min-h-screen fv-bg">

      <!-- ══ HEADER ═══════════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5">

          <Link :href="route('company.plans.index', company.id)"
            class="inline-flex items-center gap-2 text-sm fv-text-muted hover:fv-text-primary transition-colors mb-4">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Plans
          </Link>

          <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--fv-gold);">
            {{ company.name }} · {{ isEdit ? 'Edit Financial Annual Plan' : 'New Financial Annual Plan' }}
          </p>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <h1 class="text-2xl font-bold fv-text-primary">
                {{ isEdit ? 'Edit Plan' : 'New Plan — Study Info' }}
              </h1>
              <p class="text-sm fv-text-muted mt-0.5">
                {{ isEdit
                  ? 'Plan basis is locked, but you can add or remove service items / customers.'
                  : 'Set up the plan parameters and choose your planning basis.' }}
              </p>
            </div>
            <div class="flex items-center gap-3">
              <Link v-if="isEdit" :href="route('company.plans.index', company.id)"
                class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-lg transition-all fv-text-muted hover:fv-text-primary fv-card-bg border fv-border">
                Cancel
              </Link>
              <button type="button" @click="submit" :disabled="form.processing"
                class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-lg transition-all disabled:opacity-50 text-white hover:opacity-90"
                style="background:var(--fv-blue); border:1px solid var(--fv-blue-border);">
                <svg v-if="form.processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ form.processing ? (isEdit ? 'Saving…' : 'Creating…') : (isEdit ? 'Save Changes' : 'Create Plan →') }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ FORM ══════════════════════════════════════════════════════ -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Error summary -->
        <div v-if="hasErrors"
          class="flex items-start gap-3 rounded-xl px-4 py-3 text-sm"
          style="background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.25); color:var(--zv-red, #f87171);">
          <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          <div>
            <p class="font-semibold mb-1">Please fix the following errors:</p>
            <ul class="list-disc list-inside space-y-0.5">
              <li v-for="(msg, field) in form.errors" :key="field" class="text-xs">{{ msg }}</li>
            </ul>
          </div>
        </div>

        <!-- Expense stale warning (shown when an entity with expenses was deleted) -->
        <div v-if="expenseRecalcNeeded"
          class="flex items-start gap-3 rounded-xl px-4 py-3 text-sm"
          style="background:rgba(251,146,60,0.08); border:1px solid rgba(251,146,60,0.30); color:var(--zv-orange, #fb923c);">
          <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
          </svg>
          <div>
            <p class="font-semibold">Expenses Need Recalculation</p>
            <p class="text-xs mt-0.5">You removed entities that had expense projections. After saving, go to the Expenses Projection page and click Calculate to refresh the % of revenue rows.</p>
          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             SECTION 1 — PLAN INFO
        ════════════════════════════════════════════════════════ -->
        <div class="fv-card-bg border fv-border rounded-xl overflow-hidden">
          <div class="px-6 py-4 border-b fv-border">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">Plan Info</p>
          </div>
          <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">

            <div class="lg:col-span-2">
              <label class="field-label">Plan Name <span style="color:var(--zv-red, #f87171);">*</span></label>
              <input v-model="form.name" type="text" placeholder="e.g. Annual Plan 2026"
                class="fv-input w-full rounded-lg px-4 py-2.5 text-sm"
                :style="form.errors.name ? 'border-color:#ef4444;' : ''"
                style="color:var(--zv-ink, #f1f5f9);" />
              <p v-if="form.errors.name" class="mt-1 text-xs" style="color:var(--zv-red, #f87171);">{{ form.errors.name }}</p>
            </div>

            <div>
              <label class="field-label">Currency <span style="color:var(--zv-red, #f87171);">*</span></label>
              <select v-model="form.study_currency" class="fv-select w-full rounded-lg px-4 py-2.5 text-sm"
                style="color:var(--zv-ink, #f1f5f9);">
                <option v-for="(label, code) in currencies" :key="code" :value="code">{{ label }}</option>
              </select>
            </div>

            <div>
              <label class="field-label">Plan Start Month <span style="color:var(--zv-red, #f87171);">*</span></label>
              <input type="month" v-model="form.start_date"
                class="fv-input w-full rounded-lg px-4 py-2.5 text-sm" style="color:var(--zv-cyan, #48C4D8);"
                :style="form.errors.start_date ? 'border-color:#ef4444;' : ''" />
              <p v-if="form.errors.start_date" class="mt-1 text-xs" style="color:var(--zv-red, #f87171);">{{ form.errors.start_date }}</p>
            </div>

            <div>
              <label class="field-label">Duration</label>
              <div class="fv-input w-full rounded-lg px-4 py-2.5 text-sm flex items-center gap-2 cursor-not-allowed opacity-60">
                <svg class="w-4 h-4 flex-shrink-0" style="color:var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
                <span style="color:var(--zv-ink, #f1f5f9);">12 months</span>
                <span class="text-xs fv-text-muted ml-1">(fixed)</span>
              </div>
            </div>

            <div>
              <label class="field-label">Plan End Month <span class="text-xs font-normal normal-case fv-text-muted">(auto)</span></label>
              <div class="fv-input w-full rounded-lg px-4 py-2.5 text-sm cursor-not-allowed" style="color:var(--fv-gold);">
                {{ computedEndDate || '—' }}
              </div>
            </div>

          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             SECTION 2 — TAX & PAYROLL
        ════════════════════════════════════════════════════════ -->
        <div class="fv-card-bg border fv-border rounded-xl overflow-hidden">
          <div class="px-6 py-4 border-b fv-border">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">Tax &amp; Payroll Rates</p>
            <p class="text-xs fv-text-muted mt-0.5">Applied globally across all projections in this plan.</p>
          </div>
          <div class="p-6 grid grid-cols-1 sm:grid-cols-3 gap-5">

            <div>
              <label class="field-label">Corporate Tax Rate %</label>
              <div class="relative">
                <input type="number" step="0.01" min="0" max="100" v-model="form.corporate_tax_rate"
                  placeholder="22.5" class="fv-input w-full rounded-lg px-4 py-2.5 text-sm pr-8" style="color:var(--zv-pct, #86efac);" />
                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs fv-text-muted">%</span>
              </div>
              <p class="mt-1 text-xs fv-text-muted">Egypt standard: 22.5%</p>
            </div>

            <div>
              <label class="field-label">Salary Tax Rate %</label>
              <div class="relative">
                <input type="number" step="0.01" min="0" max="100" v-model="form.salary_tax_rate"
                  placeholder="20" class="fv-input w-full rounded-lg px-4 py-2.5 text-sm pr-8" style="color:var(--zv-pct, #86efac);" />
                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs fv-text-muted">%</span>
              </div>
              <p class="mt-1 text-xs fv-text-muted">Avg effective payroll tax</p>
            </div>

            <div>
              <label class="field-label">Social Insurance Rate %</label>
              <div class="relative">
                <input type="number" step="0.01" min="0" max="100" v-model="form.social_insurance_rate"
                  placeholder="12" class="fv-input w-full rounded-lg px-4 py-2.5 text-sm pr-8" style="color:var(--zv-pct, #86efac);" />
                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs fv-text-muted">%</span>
              </div>
              <p class="mt-1 text-xs fv-text-muted">Employer contribution ~26%</p>
            </div>

          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             SECTION 3 — PLAN BASIS
             • In CREATE mode: shows the basis selector + full entity picker
             • In EDIT mode: basis is locked (shown as read-only), but entity
               section IS editable — user can add or remove items/customers
        ════════════════════════════════════════════════════════ -->

        <!-- ── CREATE MODE: Plan Basis selector ── -->
        <div v-if="!isEdit" class="fv-card-bg border fv-border rounded-xl overflow-hidden">
          <div class="px-6 py-4 border-b fv-border">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">Plan Basis</p>
            <p class="text-xs fv-text-muted mt-0.5">Choose how you want to structure your revenue projections.</p>
          </div>
          <div class="p-6">

            <!-- Two option cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">

              <!-- By Service Item -->
              <button type="button" @click="form.plan_basis = 'by_service'"
                :class="['rounded-xl p-5 text-left transition-all border-2',
                  form.plan_basis === 'by_service' ? 'border-[var(--zv-teal, #1490A8)]' : 'border-transparent hover:border-[var(--zv-teal, #1490A8)]/40']"
                :style="form.plan_basis === 'by_service'
                  ? 'background:rgba(20,144,168,0.08);'
                  : 'background:var(--fv-bg); border-color:var(--fv-border);'">
                <div class="flex items-center gap-3 mb-3">
                  <div class="w-9 h-9 rounded-lg flex items-center justify-center"
                    :style="form.plan_basis === 'by_service'
                      ? 'background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border);'
                      : 'background:rgba(255,255,255,0.04); border:1px solid var(--fv-border);'">
                    <svg class="w-4 h-4" :style="form.plan_basis === 'by_service' ? 'color:var(--zv-cyan, #48C4D8);' : 'color:var(--fv-text-muted);'"
                      fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                    </svg>
                  </div>
                  <div class="font-bold text-sm fv-text-primary">By Service Item</div>
                  <div v-if="form.plan_basis === 'by_service'" class="ml-auto w-4 h-4 rounded-full flex items-center justify-center" style="background:var(--fv-blue);">
                    <svg class="w-2.5 h-2.5 text-white" fill="currentColor" viewBox="0 0 20 20">
                      <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                    </svg>
                  </div>
                </div>
                <p class="text-xs fv-text-muted leading-relaxed">
                  Plan revenues by service item. Income statement shows:
                  <span style="color:var(--zv-cyan, #48C4D8);" class="font-medium">Total → Service Item</span>.
                </p>
              </button>

              <!-- By Customer -->
              <button type="button" @click="form.plan_basis = 'by_customer'"
                :class="['rounded-xl p-5 text-left transition-all border-2',
                  form.plan_basis === 'by_customer' ? 'border-[var(--zv-gold, #BA7517)]' : 'border-transparent hover:border-[var(--zv-gold, #BA7517)]/40']"
                :style="form.plan_basis === 'by_customer'
                  ? 'background:rgba(186,117,23,0.08);'
                  : 'background:var(--fv-bg); border-color:var(--fv-border);'">
                <div class="flex items-center gap-3 mb-3">
                  <div class="w-9 h-9 rounded-lg flex items-center justify-center"
                    :style="form.plan_basis === 'by_customer'
                      ? 'background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border);'
                      : 'background:rgba(255,255,255,0.04); border:1px solid var(--fv-border);'">
                    <svg class="w-4 h-4" :style="form.plan_basis === 'by_customer' ? 'color:var(--zv-amber, #FAC775);' : 'color:var(--fv-text-muted);'"
                      fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                  </div>
                  <div class="font-bold text-sm fv-text-primary">By Customer</div>
                  <div v-if="form.plan_basis === 'by_customer'" class="ml-auto w-4 h-4 rounded-full flex items-center justify-center" style="background:var(--fv-gold);">
                    <svg class="w-2.5 h-2.5 text-white" fill="currentColor" viewBox="0 0 20 20">
                      <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                    </svg>
                  </div>
                </div>
                <p class="text-xs fv-text-muted leading-relaxed">
                  Plan revenues per customer × service item. Income statement shows:
                  <span style="color:var(--zv-amber, #FAC775);" class="font-medium">Total → Customer → Service Item</span>.
                </p>
              </button>
            </div>

            <!-- Entity selector — create mode -->
            <template v-if="form.plan_basis === 'by_service'">
              <div class="space-y-4">
                <div class="flex items-center justify-between">
                  <p class="text-xs font-semibold uppercase tracking-widest fv-text-label">Select Service Items</p>
                  <button type="button" @click="selectAllServiceItems"
                    class="text-xs font-medium fv-text-muted hover:fv-text-primary transition-colors">
                    Select All
                  </button>
                </div>
                <div v-if="serviceCategories.length === 0" class="text-sm fv-text-muted text-center py-8">
                  No service items found.
                  <Link :href="route('company.settings.index', company.id)" class="underline" style="color:var(--zv-cyan, #48C4D8);">
                    Add them in Company Settings.
                  </Link>
                </div>
                <div v-for="cat in serviceCategories" :key="cat.id" class="space-y-2">
                  <p class="text-xs font-bold fv-text-muted uppercase tracking-wider px-1">{{ cat.name }}</p>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <label v-for="item in cat.items" :key="item.id"
                      :class="['flex items-center gap-3 px-4 py-3 rounded-lg cursor-pointer transition-all border',
                        form.selected_service_items.includes(item.id) ? 'border-[var(--zv-teal, #1490A8)]' : 'fv-border hover:border-[var(--zv-teal, #1490A8)]/40']"
                      :style="form.selected_service_items.includes(item.id) ? 'background:rgba(20,144,168,0.08);' : 'background:var(--fv-bg);'">
                      <input type="checkbox" :value="item.id" v-model="form.selected_service_items" class="hidden" />
                      <div :class="['w-4 h-4 rounded flex items-center justify-center flex-shrink-0 transition-all',
                          form.selected_service_items.includes(item.id) ? '' : 'border fv-border']"
                        :style="form.selected_service_items.includes(item.id) ? 'background:var(--fv-blue);' : 'background:var(--fv-bg-input);'">
                        <svg v-if="form.selected_service_items.includes(item.id)" class="w-2.5 h-2.5 text-white" fill="currentColor" viewBox="0 0 20 20">
                          <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                      </div>
                      <div class="min-w-0">
                        <div class="text-sm font-medium fv-text-primary truncate">{{ item.name }}</div>
                        <div v-if="item.business_unit" class="text-xs fv-text-muted truncate">{{ item.business_unit }}</div>
                      </div>
                    </label>
                  </div>
                </div>
                <p v-if="form.errors.selected_service_items" class="text-xs" style="color:var(--zv-red, #f87171);">{{ form.errors.selected_service_items }}</p>
              </div>
            </template>

            <template v-if="form.plan_basis === 'by_customer'">
              <div class="space-y-4">
                <div class="flex items-center justify-between">
                  <p class="text-xs font-semibold uppercase tracking-widest fv-text-label">Customer × Service Item Pairs</p>
                  <span class="text-xs fv-text-muted">{{ form.selected_customers.length }} row(s)</span>
                </div>
                <div v-if="customers.length === 0" class="text-sm fv-text-muted text-center py-6">
                  No customers found.
                  <Link :href="route('company.settings.index', company.id)" class="underline" style="color:var(--fv-gold);">
                    Add them in Company Settings.
                  </Link>
                </div>
                <div v-for="(row, idx) in form.selected_customers" :key="idx"
                  class="rounded-xl border fv-border p-4 space-y-3"
                  style="background:var(--fv-bg);">
                  <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold fv-text-muted uppercase tracking-wider">Row {{ idx + 1 }}</span>
                    <button type="button" @click="removeRow(idx)"
                      class="fv-action-btn fv-action-btn-danger w-7 h-7 rounded-lg">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                      </svg>
                    </button>
                  </div>
                  <div class="relative">
                    <label class="field-label">Customer <span style="color:var(--zv-red, #f87171);">*</span></label>
                    <div class="relative">
                      <input
                        type="text"
                        :value="customerSearch[idx] !== undefined
                          ? customerSearch[idx]
                          : (customers.find(c => c.id === row.customer_id)?.name ?? '')"
                        @focus="customerSearch[idx] = ''; customerDropdownOpen[idx] = true"
                        @input="e => { customerSearch[idx] = e.target.value; customerDropdownOpen[idx] = true }"
                        @blur="onCustomerBlur(idx, row)"
                        placeholder="Search customer…"
                        autocomplete="off"
                        class="fv-select w-full rounded-lg px-3 py-2.5 text-sm pr-8"
                        style="color:var(--zv-ink, #f1f5f9);"
                      />
                      <svg class="absolute right-2.5 top-1/2 -translate-y-1/2 w-4 h-4 pointer-events-none" style="color:var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                      </svg>
                    </div>
                    <div v-if="customerDropdownOpen[idx]"
                      class="absolute z-50 w-full mt-1 rounded-xl border fv-border overflow-hidden shadow-xl"
                      style="background:var(--fv-bg-card); max-height:220px; overflow-y:auto;">
                      <div v-if="filteredCustomers(idx).length === 0"
                        class="px-4 py-3 text-sm fv-text-muted text-center">No customers found</div>
                      <button
                        v-for="c in filteredCustomers(idx)"
                        :key="c.id"
                        type="button"
                        @mousedown.prevent="selectCustomer(row, idx, c)"
                        class="w-full text-left px-4 py-2.5 text-sm transition-colors hover:fv-text-primary"
                        :style="row.customer_id === c.id
                          ? 'background:rgba(20,144,168,0.12); color:var(--zv-cyan, #48C4D8); font-weight:600;'
                          : 'color:var(--zv-ink, #f1f5f9);'"
                      >
                        {{ c.name }}<span v-if="c.sector" class="fv-text-muted text-xs ml-1">— {{ c.sector }}</span>
                      </button>
                    </div>
                  </div>
                  <div>
                    <label class="field-label">Service Item(s) <span style="color:var(--zv-red, #f87171);">*</span></label>
                    <div class="space-y-2">
                      <div v-for="cat in serviceCategories" :key="cat.id">
                        <p class="text-[11px] font-bold fv-text-muted uppercase tracking-wider mb-1">{{ cat.name }}</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                          <label v-for="item in cat.items" :key="item.id"
                            :class="['flex items-center gap-3 px-3 py-2 rounded-lg cursor-pointer transition-all border',
                              row.service_item_ids.includes(item.id) ? 'border-[var(--zv-teal, #1490A8)]' : 'fv-border hover:border-[var(--zv-teal, #1490A8)]/40']"
                            :style="row.service_item_ids.includes(item.id) ? 'background:rgba(20,144,168,0.08);' : 'background:var(--fv-bg-input);'">
                            <input type="checkbox" class="hidden"
                              :checked="row.service_item_ids.includes(item.id)"
                              @change="toggleService(row, item.id)" />
                            <div :class="['w-3.5 h-3.5 rounded flex items-center justify-center flex-shrink-0 border transition-all',
                                row.service_item_ids.includes(item.id) ? 'border-transparent' : 'fv-border']"
                              :style="row.service_item_ids.includes(item.id) ? 'background:var(--fv-blue);' : 'background:var(--fv-bg);'">
                              <svg v-if="row.service_item_ids.includes(item.id)" class="w-2 h-2 text-white" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                              </svg>
                            </div>
                            <span class="text-xs font-medium fv-text-primary truncate">{{ item.name }}</span>
                          </label>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
                <button type="button" @click="addRow"
                  class="w-full flex items-center justify-center gap-2 py-3 rounded-xl text-sm font-semibold transition-all border-2 border-dashed fv-text-muted hover:fv-text-primary"
                  style="border-color:var(--fv-border);">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                  </svg>
                  Add Customer × Service Item
                </button>
                <p v-if="form.errors.selected_customers" class="text-xs" style="color:var(--zv-red, #f87171);">{{ form.errors.selected_customers }}</p>

                <!-- New Customers section -->
                <div class="border-t fv-border pt-5">
                  <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color:var(--fv-gold);">
                    New Customers (Unnamed)
                  </p>
                  <div class="flex items-start gap-5 flex-wrap">
                    <div class="w-48">
                      <label class="field-label">Count of New Customers</label>
                      <input type="number" min="0" max="999" v-model="form.new_customer_count"
                        class="fv-input w-full rounded-lg px-4 py-2.5 text-sm" style="color:var(--zv-cyan, #48C4D8);" placeholder="0" />
                    </div>
                    <div v-if="form.new_customer_count > 0" class="flex-1 min-w-[280px]">
                      <label class="field-label">Their Service Item(s)</label>
                      <div class="space-y-2">
                        <div v-for="cat in serviceCategories" :key="cat.id">
                          <p class="text-[11px] font-bold fv-text-muted uppercase tracking-wider mb-1">{{ cat.name }}</p>
                          <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                            <label v-for="item in cat.items" :key="item.id"
                              :class="['flex items-center gap-3 px-3 py-2 rounded-lg cursor-pointer transition-all border',
                                form.new_customer_service_item_ids.includes(item.id) ? 'border-[var(--zv-gold, #BA7517)]' : 'fv-border hover:border-[var(--zv-gold, #BA7517)]/40']"
                              :style="form.new_customer_service_item_ids.includes(item.id) ? 'background:rgba(186,117,23,0.08);' : 'background:var(--fv-bg-input);'">
                              <input type="checkbox" class="hidden" :value="item.id" v-model="form.new_customer_service_item_ids" />
                              <div :class="['w-3.5 h-3.5 rounded flex items-center justify-center flex-shrink-0 border transition-all',
                                  form.new_customer_service_item_ids.includes(item.id) ? 'border-transparent' : 'fv-border']"
                                :style="form.new_customer_service_item_ids.includes(item.id) ? 'background:var(--fv-gold);' : 'background:var(--fv-bg);'">
                                <svg v-if="form.new_customer_service_item_ids.includes(item.id)" class="w-2 h-2 text-white" fill="currentColor" viewBox="0 0 20 20">
                                  <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                </svg>
                              </div>
                              <span class="text-xs font-medium fv-text-primary truncate">{{ item.name }}</span>
                            </label>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                  <p class="text-xs fv-text-muted mt-3">
                    These will appear as a grouped "New Customers" row in projections and actuals.
                  </p>
                </div>
              </div>
            </template>

          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════
             EDIT MODE — Plan Basis locked header + EDITABLE entity section
        ═══════════════════════════════════════════════════════════ -->
        <div v-if="isEdit" class="fv-card-bg border fv-border rounded-xl overflow-hidden">

          <!-- Header: locked basis badge -->
          <div class="px-6 py-4 border-b fv-border flex items-center gap-3 flex-wrap">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--fv-gold);">
              {{ plan.plan_basis === 'by_customer' ? 'By Customer' : 'By Service Item' }} — Plan Structure
            </p>
            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full"
              style="background:rgba(186,117,23,0.12); color:var(--zv-amber, #FAC775); border:1px solid rgba(186,117,23,0.25);">
              Basis Locked
            </span>
            <p class="text-xs fv-text-muted ml-auto">
              You can add or remove
              {{ plan.plan_basis === 'by_customer' ? 'customers and their services' : 'service items' }}.
              Removing items with existing projections will delete that data.
            </p>
          </div>

          <div class="p-6">

            <!-- ══ EDIT: BY SERVICE ══════════════════════════════════ -->
            <div v-if="plan.plan_basis === 'by_service'" class="space-y-4">
              <div class="flex items-center justify-between">
                <p class="text-xs font-semibold uppercase tracking-widest fv-text-label">Selected Service Items</p>
                <button type="button" @click="selectAllServiceItems"
                  class="text-xs font-medium fv-text-muted hover:fv-text-primary transition-colors">
                  Select All
                </button>
              </div>

              <div v-if="serviceCategories.length === 0" class="text-sm fv-text-muted text-center py-8">
                No service items found.
                <Link :href="route('company.settings.index', company.id)" class="underline" style="color:var(--zv-cyan, #48C4D8);">
                  Add them in Company Settings.
                </Link>
              </div>

              <div v-for="cat in serviceCategories" :key="cat.id" class="space-y-2">
                <p class="text-xs font-bold fv-text-muted uppercase tracking-wider px-1">{{ cat.name }}</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                  <label v-for="item in cat.items" :key="item.id"
                    :class="['flex items-center gap-3 px-4 py-3 rounded-lg cursor-pointer transition-all border relative',
                      form.selected_service_items.includes(item.id) ? 'border-[var(--zv-teal, #1490A8)]' : 'fv-border hover:border-[var(--zv-teal, #1490A8)]/40']"
                    :style="form.selected_service_items.includes(item.id) ? 'background:rgba(20,144,168,0.08);' : 'background:var(--fv-bg);'"
                    @click.prevent="handleServiceItemToggle(item)">
                    <!-- Projection-data warning dot -->
                    <span v-if="hasProjectionMap[String(item.id)]"
                      class="absolute top-2 right-2 w-2 h-2 rounded-full"
                      style="background:var(--zv-red, #f87171);"
                      :title="'Has projection data — removing will delete it'">
                    </span>
                    <input type="checkbox" class="hidden"
                      :checked="form.selected_service_items.includes(item.id)" />
                    <div :class="['w-4 h-4 rounded flex items-center justify-center flex-shrink-0 transition-all',
                        form.selected_service_items.includes(item.id) ? '' : 'border fv-border']"
                      :style="form.selected_service_items.includes(item.id) ? 'background:var(--fv-blue);' : 'background:var(--fv-bg-input);'">
                      <svg v-if="form.selected_service_items.includes(item.id)" class="w-2.5 h-2.5 text-white" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                      </svg>
                    </div>
                    <div class="min-w-0">
                      <div class="text-sm font-medium fv-text-primary truncate">{{ item.name }}</div>
                      <div v-if="item.business_unit" class="text-xs fv-text-muted truncate">{{ item.business_unit }}</div>
                      <div v-if="hasProjectionMap[String(item.id)] && form.selected_service_items.includes(item.id)"
                        class="text-[10px] font-semibold mt-0.5" style="color:var(--zv-red, #f87171);">
                        Has projection data
                      </div>
                    </div>
                  </label>
                </div>
              </div>
              <p v-if="form.errors.selected_service_items" class="text-xs" style="color:var(--zv-red, #f87171);">{{ form.errors.selected_service_items }}</p>
            </div>

            <!-- ══ EDIT: BY CUSTOMER ═════════════════════════════════ -->
            <div v-if="plan.plan_basis === 'by_customer'" class="space-y-4">
              <div class="flex items-center justify-between">
                <p class="text-xs font-semibold uppercase tracking-widest fv-text-label">Customer × Service Item Pairs</p>
                <span class="text-xs fv-text-muted">{{ form.selected_customers.length }} row(s)</span>
              </div>

              <div v-if="customers.length === 0" class="text-sm fv-text-muted text-center py-6">
                No customers found.
                <Link :href="route('company.settings.index', company.id)" class="underline" style="color:var(--fv-gold);">
                  Add them in Company Settings.
                </Link>
              </div>

              <!-- Customer rows -->
              <div v-for="(row, idx) in form.selected_customers" :key="idx"
                class="rounded-xl border fv-border p-4 space-y-3"
                style="background:var(--fv-bg);">

                <div class="flex items-center justify-between">
                  <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold fv-text-muted uppercase tracking-wider">
                      {{ getCustomerName(row.customer_id) || ('Row ' + (idx + 1)) }}
                    </span>
                    <!-- Dot if customer has any projection data -->
                    <span v-if="customerHasAnyProjection(row.customer_id)"
                      class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded"
                      style="background:rgba(248,113,113,0.12); color:var(--zv-red, #f87171); border:1px solid rgba(248,113,113,0.25);">
                      <span class="w-1.5 h-1.5 rounded-full inline-block" style="background:var(--zv-red, #f87171);"></span>
                      Has data
                    </span>
                  </div>
                  <button type="button" @click="requestRemoveCustomerRow(idx, row)"
                    class="fv-action-btn fv-action-btn-danger w-7 h-7 rounded-lg">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>

                <!-- Customer selector — read-only if customer has data (can't swap customer) -->
                <div class="relative">
                  <label class="field-label">Customer <span style="color:var(--zv-red, #f87171);">*</span></label>
                  <template v-if="customerHasAnyProjection(row.customer_id) && isOriginalCustomer(row.customer_id)">
                    <!-- Locked: show as read-only text -->
                    <div class="fv-select w-full rounded-lg px-3 py-2.5 text-sm flex items-center justify-between"
                      style="color:var(--zv-ink, #f1f5f9); opacity:0.6; cursor:not-allowed;">
                      <span>{{ customers.find(c => c.id === row.customer_id)?.name ?? 'Unknown' }}</span>
                      <svg class="w-4 h-4 flex-shrink-0" style="color:var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                      </svg>
                    </div>
                    <p class="text-[10px] fv-text-muted mt-0.5">
                      Customer cannot be swapped once it has projection data. Remove the row to delete.
                    </p>
                  </template>
                  <template v-else>
                    <div class="relative">
                      <input
                        type="text"
                        :value="customerSearch[idx] !== undefined
                          ? customerSearch[idx]
                          : (customers.find(c => c.id === row.customer_id)?.name ?? '')"
                        @focus="customerSearch[idx] = ''; customerDropdownOpen[idx] = true"
                        @input="e => { customerSearch[idx] = e.target.value; customerDropdownOpen[idx] = true }"
                        @blur="onCustomerBlur(idx, row)"
                        placeholder="Search customer…"
                        autocomplete="off"
                        class="fv-select w-full rounded-lg px-3 py-2.5 text-sm pr-8"
                        style="color:var(--zv-ink, #f1f5f9);"
                      />
                      <svg class="absolute right-2.5 top-1/2 -translate-y-1/2 w-4 h-4 pointer-events-none" style="color:var(--fv-text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                      </svg>
                    </div>
                    <div v-if="customerDropdownOpen[idx]"
                      class="absolute z-50 w-full mt-1 rounded-xl border fv-border overflow-hidden shadow-xl"
                      style="background:var(--fv-bg-card); max-height:220px; overflow-y:auto;">
                      <div v-if="filteredCustomers(idx).length === 0"
                        class="px-4 py-3 text-sm fv-text-muted text-center">No customers found</div>
                      <button
                        v-for="c in filteredCustomers(idx)"
                        :key="c.id"
                        type="button"
                        @mousedown.prevent="selectCustomer(row, idx, c)"
                        class="w-full text-left px-4 py-2.5 text-sm transition-colors hover:fv-text-primary"
                        :style="row.customer_id === c.id
                          ? 'background:rgba(20,144,168,0.12); color:var(--zv-cyan, #48C4D8); font-weight:600;'
                          : 'color:var(--zv-ink, #f1f5f9);'"
                      >
                        {{ c.name }}<span v-if="c.sector" class="fv-text-muted text-xs ml-1">— {{ c.sector }}</span>
                      </button>
                    </div>
                  </template>
                </div>

                <!-- Service items — each can be toggled with delete-protection -->
                <div>
                  <label class="field-label">Service Item(s) <span style="color:var(--zv-red, #f87171);">*</span></label>
                  <div class="space-y-2">
                    <div v-for="cat in serviceCategories" :key="cat.id">
                      <p class="text-[11px] font-bold fv-text-muted uppercase tracking-wider mb-1">{{ cat.name }}</p>
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                        <label v-for="item in cat.items" :key="item.id"
                          :class="['flex items-center gap-3 px-3 py-2 rounded-lg cursor-pointer transition-all border relative',
                            row.service_item_ids.includes(item.id) ? 'border-[var(--zv-teal, #1490A8)]' : 'fv-border hover:border-[var(--zv-teal, #1490A8)]/40']"
                          :style="row.service_item_ids.includes(item.id) ? 'background:rgba(20,144,168,0.08);' : 'background:var(--fv-bg-input);'"
                          @click.prevent="handleCustomerServiceToggle(row, item, idx)">
                          <!-- Data warning dot on checked items with data -->
                          <span v-if="row.service_item_ids.includes(item.id) && hasProjectionMap[row.customer_id + '_' + item.id]"
                            class="absolute top-1.5 right-1.5 w-1.5 h-1.5 rounded-full"
                            style="background:var(--zv-red, #f87171);" title="Has projection data">
                          </span>
                          <input type="checkbox" class="hidden"
                            :checked="row.service_item_ids.includes(item.id)" />
                          <div :class="['w-3.5 h-3.5 rounded flex items-center justify-center flex-shrink-0 border transition-all',
                              row.service_item_ids.includes(item.id) ? 'border-transparent' : 'fv-border']"
                            :style="row.service_item_ids.includes(item.id) ? 'background:var(--fv-blue);' : 'background:var(--fv-bg);'">
                            <svg v-if="row.service_item_ids.includes(item.id)" class="w-2 h-2 text-white" fill="currentColor" viewBox="0 0 20 20">
                              <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                            </svg>
                          </div>
                          <span class="text-xs font-medium fv-text-primary truncate">{{ item.name }}</span>
                        </label>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Add Customer row button -->
              <button type="button" @click="addRow"
                class="w-full flex items-center justify-center gap-2 py-3 rounded-xl text-sm font-semibold transition-all border-2 border-dashed fv-text-muted hover:fv-text-primary"
                style="border-color:var(--fv-border);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Add Customer × Service Item
              </button>
              <p v-if="form.errors.selected_customers" class="text-xs" style="color:var(--zv-red, #f87171);">{{ form.errors.selected_customers }}</p>

              <!-- New Customers section (edit mode) -->
              <div class="border-t fv-border pt-5">
                <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color:var(--fv-gold);">
                  New Customers (Unnamed)
                </p>
                <div class="flex items-start gap-5 flex-wrap">
                  <div class="w-48">
                    <label class="field-label">Count of New Customers</label>
                    <input type="number" min="0" max="999" v-model="form.new_customer_count"
                      class="fv-input w-full rounded-lg px-4 py-2.5 text-sm" style="color:var(--zv-cyan, #48C4D8);" placeholder="0" />
                  </div>
                  <div v-if="form.new_customer_count > 0" class="flex-1 min-w-[280px]">
                    <label class="field-label">Their Service Item(s)</label>
                    <div class="space-y-2">
                      <div v-for="cat in serviceCategories" :key="cat.id">
                        <p class="text-[11px] font-bold fv-text-muted uppercase tracking-wider mb-1">{{ cat.name }}</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                          <label v-for="item in cat.items" :key="item.id"
                            :class="['flex items-center gap-3 px-3 py-2 rounded-lg cursor-pointer transition-all border',
                              form.new_customer_service_item_ids.includes(item.id) ? 'border-[var(--zv-gold, #BA7517)]' : 'fv-border hover:border-[var(--zv-gold, #BA7517)]/40']"
                            :style="form.new_customer_service_item_ids.includes(item.id) ? 'background:rgba(186,117,23,0.08);' : 'background:var(--fv-bg-input);'">
                            <input type="checkbox" class="hidden" :value="item.id" v-model="form.new_customer_service_item_ids" />
                            <div :class="['w-3.5 h-3.5 rounded flex items-center justify-center flex-shrink-0 border transition-all',
                                form.new_customer_service_item_ids.includes(item.id) ? 'border-transparent' : 'fv-border']"
                              :style="form.new_customer_service_item_ids.includes(item.id) ? 'background:var(--fv-gold);' : 'background:var(--fv-bg);'">
                              <svg v-if="form.new_customer_service_item_ids.includes(item.id)" class="w-2 h-2 text-white" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                              </svg>
                            </div>
                            <span class="text-xs font-medium fv-text-primary truncate">{{ item.name }}</span>
                          </label>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
                <p class="text-xs fv-text-muted mt-3">
                  These will appear as a grouped "New Customers" row in projections and actuals.
                </p>
              </div>

            </div><!-- end by_customer edit -->
          </div>
        </div><!-- end isEdit entity section -->

        <!-- Bottom action -->
        <div class="flex justify-end gap-3 pb-8">
          <Link v-if="isEdit" :href="route('company.plans.index', company.id)"
            class="inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-lg transition-all fv-text-muted hover:fv-text-primary fv-card-bg border fv-border">
            Cancel
          </Link>
          <button type="button" @click="submit" :disabled="form.processing"
            class="inline-flex items-center gap-2 text-sm font-semibold px-6 py-3 rounded-lg transition-all disabled:opacity-50 text-white hover:opacity-90"
            style="background:var(--fv-blue); border:1px solid var(--fv-blue-border);">
            <svg v-if="form.processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            {{ form.processing ? (isEdit ? 'Saving…' : 'Creating Plan…') : (isEdit ? 'Save Changes' : 'Create Plan & Continue →') }}
          </button>
        </div>

      </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════
         DELETE CONFIRMATION MODAL
         Shown when user unchecks/removes an entity that has projection data
    ═══════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="deleteModal.show"
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(0,0,0,0.65);">
        <div class="rounded-2xl border fv-border w-full max-w-md p-6 space-y-5"
          style="background:var(--fv-card-bg);">

          <!-- Icon + Title -->
          <div class="flex items-start gap-4">
            <div class="w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0"
              style="background:rgba(239,68,68,0.10); border:1px solid rgba(239,68,68,0.25);">
              <svg class="w-5 h-5" style="color:var(--zv-red, #f87171);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
              </svg>
            </div>
            <div>
              <p class="text-base font-bold fv-text-primary">Delete Projection Data?</p>
              <p class="text-sm fv-text-muted mt-1 leading-relaxed">{{ deleteModal.message }}</p>
            </div>
          </div>

          <!-- What will be deleted list -->
          <div class="rounded-xl px-4 py-3 space-y-1.5"
            style="background:rgba(239,68,68,0.05); border:1px solid rgba(239,68,68,0.15);">
            <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--zv-red, #f87171);">Data that will be deleted:</p>
            <p class="text-xs fv-text-muted">• Revenue projections (all forecast stages)</p>
            <p class="text-xs fv-text-muted">• Collection terms</p>
            <p v-if="deleteModal.isCustomer" class="text-xs fv-text-muted">• Direct expenses for this customer</p>
            <p class="text-xs fv-text-muted">• Any entered actuals for this entity</p>
            <p v-if="plan && plan.has_expenses" class="text-xs font-semibold" style="color:var(--zv-orange, #fb923c);">
              • Expense results will be marked for recalculation (% of revenue rows)
            </p>
          </div>

          <p class="text-xs fv-text-muted">This action will take effect when you click Save Changes.</p>

          <!-- Buttons -->
          <div class="flex gap-3 justify-end pt-1">
            <button type="button" @click="cancelDelete"
              class="px-5 py-2.5 rounded-lg text-sm font-semibold fv-text-muted hover:fv-text-primary fv-card-bg border fv-border transition-all">
              Cancel
            </button>
            <button type="button" @click="confirmDelete"
              class="px-5 py-2.5 rounded-lg text-sm font-semibold text-white transition-all hover:opacity-90"
              style="background:#ef4444; border:1px solid #dc2626;">
              Yes, Remove &amp; Delete Data
            </button>
          </div>
        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

const props = defineProps({
  company:           Object,
  serviceCategories: { type: Array, default: () => [] },
  customers:         { type: Array, default: () => [] },
  plan:              { type: Object, default: null },   // null = create, object = edit
  planNav:           { type: Object, default: () => ({}) },
  // hasProjectionMap: key = service_item_id (by_service) or "customerId_serviceItemId" (by_customer)
  hasProjectionMap:  { type: Object, default: () => ({}) },
})

const isEdit = computed(() => !!props.plan)

// ── Track which customers were in DB at page load (for "original" check) ──────
const originalCustomerIds = new Set(
  (props.plan?.selected_customers ?? []).map(r => Number(r.customer_id))
)

// ── useForm — pre-populated in edit, blank in create ──────────────────────────
const form = useForm({
  name:                          props.plan?.name                  ?? '',
  study_currency:                props.plan?.study_currency        ?? props.company.currency ?? 'EGP',
  start_date:                    props.plan?.start_date            ?? '',
  plan_basis:                    props.plan?.plan_basis            ?? 'by_service',
  corporate_tax_rate:            props.plan?.corporate_tax_rate    ?? 22.5,
  salary_tax_rate:               props.plan?.salary_tax_rate       ?? 20,
  social_insurance_rate:         props.plan?.social_insurance_rate ?? 12,

  // Pre-populate entity selections from DB (passed by edit())
  selected_service_items:        props.plan?.selected_service_items        ?? [],
  selected_customers:            props.plan?.selected_customers
    // ensure each row has service_item_ids as an array of numbers
    ?.map(r => ({ customer_id: Number(r.customer_id), service_item_ids: r.service_item_ids.map(Number) }))
    ?? [],
  new_customer_count:            props.plan?.new_customer_count    ?? 0,
  new_customer_service_item_ids: props.plan?.new_customer_service_item_ids?.map(Number) ?? [],
})

// ── Track whether any entity with data was removed (show expense warning) ─────
const expenseRecalcNeeded = ref(false)

// ── Searchable customer combobox state ────────────────────────────────────────
const customerSearch       = ref({})   // idx → current search string
const customerDropdownOpen = ref({})   // idx → boolean

function filteredCustomers(idx) {
  const q = (customerSearch.value[idx] ?? '').toLowerCase().trim()
  if (!q) return props.customers
  return props.customers.filter(c =>
    c.name.toLowerCase().includes(q) ||
    (c.sector ?? '').toLowerCase().includes(q)
  )
}

function selectCustomer(row, idx, customer) {
  row.customer_id = customer.id
  customerSearch.value[idx] = customer.name
  customerDropdownOpen.value[idx] = false
}

function onCustomerBlur(idx, row) {
  // Slight delay so mousedown on option fires first
  setTimeout(() => {
    customerDropdownOpen.value[idx] = false
    // If user typed but didn't pick — restore the selected name (or clear)
    if (row.customer_id) {
      const found = props.customers.find(c => c.id === row.customer_id)
      customerSearch.value[idx] = found?.name ?? ''
    } else {
      customerSearch.value[idx] = ''
    }
  }, 150)
}

// ── Delete confirmation modal state ───────────────────────────────────────────
const deleteModal = ref({
  show: false,
  message: '',
  isCustomer: false,
  onConfirm: null,
})

function showDeleteModal(message, isCustomer, onConfirm) {
  deleteModal.value = { show: true, message, isCustomer, onConfirm }
}

function confirmDelete() {
  if (deleteModal.value.onConfirm) deleteModal.value.onConfirm()
  deleteModal.value.show = false
  // If the plan has expenses already saved, warn the user
  if (props.plan?.has_expenses) {
    expenseRecalcNeeded.value = true
  }
}

function cancelDelete() {
  deleteModal.value.show = false
}

// ── Computed end date ──────────────────────────────────────────────────────────
const computedEndDate = computed(() => {
  if (!form.start_date) return ''
  const [year, month] = form.start_date.split('-').map(Number)
  const endMonth = month === 1 ? 12 : month - 1
  const endYear  = month === 1 ? year : year + 1
  return new Date(endYear, endMonth - 1, 1).toLocaleDateString('en-US', { year: 'numeric', month: 'long' })
})

const hasErrors = computed(() => Object.keys(form.errors).length > 0)

// ── Helpers — By Service ───────────────────────────────────────────────────────
function selectAllServiceItems() {
  form.selected_service_items = props.serviceCategories.flatMap(c => c.items.map(i => i.id))
}

/**
 * In EDIT mode — toggle a service item with delete-protection.
 * If user is UNCHECKING an item that has projection data → show warning modal.
 */
function handleServiceItemToggle(item) {
  const isChecked = form.selected_service_items.includes(item.id)

  if (!isChecked) {
    // User is checking — just add it
    form.selected_service_items.push(item.id)
    return
  }

  // User is unchecking — check if it has data
  if (props.hasProjectionMap[String(item.id)]) {
    showDeleteModal(
      `Removing "${item.name}" will permanently delete all revenue projections, collection terms, and actuals for this service item.`,
      false,
      () => {
        const idx = form.selected_service_items.indexOf(item.id)
        if (idx !== -1) form.selected_service_items.splice(idx, 1)
      }
    )
  } else {
    // No data — just remove
    const idx = form.selected_service_items.indexOf(item.id)
    if (idx !== -1) form.selected_service_items.splice(idx, 1)
  }
}

// ── Helpers — By Customer (create mode) ───────────────────────────────────────
function addRow() {
  form.selected_customers.push({ customer_id: '', service_item_ids: [] })
}

/** Create mode: simple remove (no data yet) */
function removeRow(idx) {
  form.selected_customers.splice(idx, 1)
}

function toggleService(row, itemId) {
  const idx = row.service_item_ids.indexOf(itemId)
  if (idx === -1) {
    row.service_item_ids.push(itemId)
  } else {
    row.service_item_ids.splice(idx, 1)
  }
}

// ── Helpers — By Customer (edit mode) ─────────────────────────────────────────

/** Returns the display name for a customer_id */
function getCustomerName(customerId) {
  if (!customerId) return ''
  const c = props.customers.find(c => c.id === Number(customerId))
  return c ? c.name : ''
}

/** True if this customer was in DB at load time (original selection) */
function isOriginalCustomer(customerId) {
  return originalCustomerIds.has(Number(customerId))
}

/** True if any projection map key starts with this customer_id_ */
function customerHasAnyProjection(customerId) {
  if (!customerId) return false
  const prefix = String(customerId) + '_'
  return Object.keys(props.hasProjectionMap).some(k => k.startsWith(prefix))
}

/**
 * Edit mode: remove an entire customer row.
 * If it has any projection data → show warning modal first.
 */
function requestRemoveCustomerRow(idx, row) {
  const hasData = customerHasAnyProjection(row.customer_id)

  if (hasData && isOriginalCustomer(row.customer_id)) {
    const name = getCustomerName(row.customer_id) || `Row ${idx + 1}`
    showDeleteModal(
      `Removing "${name}" will permanently delete all revenue projections, collection terms, direct expenses, and actuals for this customer.`,
      true,
      () => { form.selected_customers.splice(idx, 1) }
    )
  } else {
    // New row or no data — just remove
    form.selected_customers.splice(idx, 1)
  }
}

/**
 * Edit mode: toggle a service within a customer row.
 * If unchecking a service that has projection data → show warning modal.
 */
function handleCustomerServiceToggle(row, item, rowIdx) {
  const isChecked = row.service_item_ids.includes(item.id)

  if (!isChecked) {
    // User is checking — just add
    row.service_item_ids.push(item.id)
    return
  }

  // User is unchecking
  const projKey = `${row.customer_id}_${item.id}`
  const hasData = !!props.hasProjectionMap[projKey]
  const isOriginal = isOriginalCustomer(row.customer_id)

  if (hasData && isOriginal) {
    const customerName = getCustomerName(row.customer_id) || `Row ${rowIdx + 1}`
    showDeleteModal(
      `Removing "${item.name}" from "${customerName}" will permanently delete all revenue projections, collection terms, and actuals for this customer × service combination.`,
      false,
      () => {
        const idx = row.service_item_ids.indexOf(item.id)
        if (idx !== -1) row.service_item_ids.splice(idx, 1)
      }
    )
  } else {
    const idx = row.service_item_ids.indexOf(item.id)
    if (idx !== -1) row.service_item_ids.splice(idx, 1)
  }
}

// ── Submit ─────────────────────────────────────────────────────────────────────
function submit() {
  if (form.processing) return

  if (isEdit.value) {
    form
      .transform(data => ({
        ...data,
        selected_customers: data.selected_customers.filter(
          r => r.customer_id && r.service_item_ids.length > 0
        ),
      }))
      .put(route('company.plans.update', { company: props.company.id, plan: props.plan.id }))
  } else {
    form
      .transform(data => ({
        ...data,
        selected_customers: data.selected_customers.filter(
          r => r.customer_id && r.service_item_ids.length > 0
        ),
      }))
      .post(route('company.plans.store', props.company.id))
  }
}

// ── Currencies ─────────────────────────────────────────────────────────────────
const currencies = {
  EGP: 'EGP — Egyptian Pound',
  USD: 'USD — US Dollar',
  EUR: 'EUR — Euro',
  GBP: 'GBP — British Pound',
  SAR: 'SAR — Saudi Riyal',
  AED: 'AED — UAE Dirham',
}
</script>

<style scoped>
.field-label {
  display: block;
  font-size: 0.7rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: var(--fv-text-label);
  margin-bottom: 0.5rem;
}
input[type="month"]::-webkit-calendar-picker-indicator {
  filter: invert(0.4) sepia(1) hue-rotate(170deg);
}
</style>