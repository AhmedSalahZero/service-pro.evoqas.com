<template>
  <Head :title="`Manpower — ${plan.name}`" />
  <AuthenticatedLayout>

    <!-- ── PLAN NAV ──────────────────────────────────────────────────── -->
    <PlanNav v-if="planNav" v-bind="planNav" />

    <!-- ── PAGE HEADER ───────────────────────────────────────────────── -->
    <div style="background:var(--fv-bg-header); border-bottom:1px solid var(--fv-border);">
      <div class="w-full px-4 sm:px-6 lg:px-8 py-5">

        <!-- Breadcrumb -->
        <div class="flex items-center gap-2 text-xs mb-3">
          <Link :href="`/companies/${company.id}/plans`"
            style="color:var(--fv-gold);"
            class="hover:opacity-80 transition-opacity">
            Plans
          </Link>
          <span style="color:var(--fv-border);">›</span>
          <Link :href="`/companies/${company.id}/plans/${plan.id}/edit`"
            style="color:var(--fv-gold);"
            class="hover:opacity-80 transition-opacity">
            {{ plan.name }}
          </Link>
          <span style="color:var(--fv-border);">›</span>
          <span style="color:var(--fv-text-primary);">Manpower Projection</span>
        </div>

        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
          <div>
            <div class="flex items-center gap-2 mb-1">
              <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-blue);">
                Manpower Plan
              </span>
              <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-semibold">
                {{ statusLabel }}
              </span>
            </div>
            <h1 class="text-xl font-bold" style="color:var(--fv-text-primary);">
              Department Manpower Projection
            </h1>
            <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">
              {{ company.name }} · {{ plan.name }}
            </p>
          </div>

          <!-- Action buttons -->
          <div class="flex items-center gap-3 flex-wrap">

            <!-- Summary pill -->
            <div v-if="rows.length > 0"
              class="hidden md:flex items-center gap-3 rounded-lg px-4 py-2 text-xs"
              style="background:var(--fv-bg-card); border:1px solid var(--fv-border);">
              <span style="color:var(--fv-text-primary);">
                Positions: <span class="font-bold" style="color:var(--zv-cyan, #48C4D8);">{{ rows.length }}</span>
              </span>
              <span style="color:var(--fv-border);">|</span>
              <span style="color:var(--fv-text-primary);">
                Monthly Cost (avg):
                <span class="font-bold" style="color:var(--zv-green, #34d399);">{{ fmt(totalMonthlyAvgCost) }}</span>
              </span>
            </div>

            <!-- Save -->
            <button @click="saveRows" :disabled="saving || calculating"
              class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50 transition-colors"
              style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-primary);"
              @mouseenter="e => e.currentTarget.style.borderColor='var(--fv-border-focus)'"
              @mouseleave="e => e.currentTarget.style.borderColor='var(--fv-border)'">
              <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ saving ? 'Saving…' : 'Save' }}
            </button>

            <!-- Calculate -->
            <button @click="calculate" :disabled="calculating || saving || rows.length === 0"
              class="flex items-center gap-2 text-sm font-bold px-5 py-2 rounded-lg disabled:opacity-50 transition-colors"
              style="background:var(--fv-blue); color:#fff;"
              @mouseenter="e => e.currentTarget.style.background='var(--fv-blue-hover)'"
              @mouseleave="e => e.currentTarget.style.background='var(--fv-blue)'">
              <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ calculating ? 'Calculating…' : 'Calculate' }}
            </button>

          </div>
        </div>
      </div>
    </div>

    <!-- ── FLASH ──────────────────────────────────────────────────────── -->
    <div v-if="flashMsg"
      class="mx-4 sm:mx-6 lg:mx-8 mt-4 px-4 py-3 rounded-lg text-sm font-medium flex items-center gap-2"
      :style="flashMsg.type === 'success'
        ? 'background:rgba(52,211,153,0.08); border:1px solid rgba(52,211,153,0.25); color:var(--zv-green, #34d399);'
        : 'background:rgba(248,113,113,0.08); border:1px solid rgba(248,113,113,0.25); color:var(--zv-red, #f87171);'">
      <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path v-if="flashMsg.type === 'success'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M5 13l4 4L19 7"/>
        <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
      </svg>
      {{ flashMsg.text }}
    </div>

    <!-- ── NO TITLES WARNING ──────────────────────────────────────────── -->
    <div v-if="allTitles.length === 0"
      class="mx-4 sm:mx-6 lg:mx-8 mt-6 p-5 rounded-xl"
      style="background:var(--fv-gold-dim); border:1px solid var(--fv-gold-border);">
      <div class="flex items-start gap-3">
        <svg class="w-5 h-5 mt-0.5 flex-shrink-0" style="color:var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
        </svg>
        <div>
          <p class="font-semibold" style="color:var(--fv-gold);">No Department Titles Configured</p>
          <p class="text-sm mt-1" style="color:var(--fv-text-muted);">
            Go to <strong style="color:var(--fv-text-primary);">Company Settings → Manpower</strong>
            and add department titles (non-branch) first.
          </p>
        </div>
      </div>
    </div>

    <!-- ── CONTENT ────────────────────────────────────────────────────── -->
    <div class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-6">

      <!-- ════════════════════════════════════════════════════════════════
           SECTION 1 — Position Configuration
      ════════════════════════════════════════════════════════════════ -->
      <div v-if="allTitles.length > 0" class="rounded-xl overflow-hidden"
        style="border:1px solid var(--fv-border);">

        <!-- Section header -->
        <div class="flex items-center justify-between px-6 py-4"
          style="background:var(--fv-bg-card); border-bottom:1px solid var(--fv-border);">
          <div>
            <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-blue);">Section 1</p>
            <p class="text-base font-bold mt-0.5" style="color:var(--fv-text-primary);">Position Configuration</p>
            <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">
              Salary Tax ({{ defaultTaxRate }}%) &amp; Social Insurance ({{ defaultSocInsRate }}%)
              pre-filled from plan rates · editable per row.
            </p>
          </div>
        </div>

        <!-- Department tabs -->
        <div class="flex items-center gap-2 px-6 py-3 overflow-x-auto"
          style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border);">
          <button v-for="dept in departmentData" :key="dept.id"
            @click="activeDept = dept.id"
            class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors flex-shrink-0"
            :style="activeDept === dept.id
              ? 'background:var(--fv-blue); color:#fff;'
              : 'background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
            {{ dept.name }}
            <span class="px-1.5 py-0.5 rounded-full text-xs font-bold"
              :style="activeDept === dept.id
                ? 'background:rgba(255,255,255,0.2); color:#fff;'
                : 'background:var(--fv-bg); color:var(--fv-text-muted);'">
              {{ rowsByDept(dept.id).length }}
            </span>
          </button>
          <!-- All departments tab -->
          <button @click="activeDept = null"
            class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors flex-shrink-0"
            :style="activeDept === null
              ? 'background:var(--fv-blue); color:#fff;'
              : 'background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
            All Departments
            <span class="px-1.5 py-0.5 rounded-full text-xs font-bold"
              :style="activeDept === null
                ? 'background:rgba(255,255,255,0.2); color:#fff;'
                : 'background:var(--fv-bg); color:var(--fv-text-muted);'">
              {{ rows.length }}
            </span>
          </button>
        </div>

        <!-- Config table -->
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead style="background:var(--fv-bg-card); border-bottom:1px solid var(--fv-border);">
              <tr>
                <th class="text-left py-3 px-4 text-xs font-bold uppercase tracking-widest"
                  style="color:var(--fv-blue); min-width:60px;">#</th>
                <th class="text-left py-3 px-4 text-xs font-bold uppercase tracking-widest"
                  style="color:var(--fv-blue); min-width:160px;">Department</th>
                <th class="text-left py-3 px-4 text-xs font-bold uppercase tracking-widest"
                  style="color:var(--fv-blue); min-width:200px;">Job Title</th>
                <th class="text-center py-3 px-3 text-xs font-bold uppercase tracking-widest"
                  style="color:var(--fv-blue); min-width:130px;">Net Salary ({{ plan.study_currency }})</th>
                <th class="text-center py-3 px-3 text-xs font-bold uppercase tracking-widest"
                  style="color:var(--fv-blue); min-width:110px;">Salary Tax %</th>
                <th class="text-center py-3 px-3 text-xs font-bold uppercase tracking-widest"
                  style="color:var(--fv-blue); min-width:110px;">Social Ins. %</th>
                <th class="text-center py-3 px-3 text-xs font-bold uppercase tracking-widest"
                  style="color:var(--zv-green, #34d399); min-width:130px;">Gross/month (auto)</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="(row, ri) in visibleRows" :key="row._id">
                <tr style="border-bottom:1px solid var(--fv-border);"
                  :style="ri % 2 === 0 ? 'background:var(--fv-bg);' : 'background:var(--fv-bg-card);'">

                  <!-- Row number -->
                  <td class="py-3 px-4">
                    <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold"
                      style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border); color:var(--zv-cyan, #48C4D8);">
                      {{ ri + 1 }}
                    </span>
                  </td>

                  <!-- Department -->
                  <td class="py-3 px-4">
                    <span class="text-xs font-medium px-2 py-1 rounded"
                      style="background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);">
                      {{ row.department_name }}
                    </span>
                  </td>

                  <!-- Title -->
                  <td class="py-3 px-4">
                    <span class="text-sm font-medium" style="color:var(--fv-text-primary);">{{ row.title_name }}</span>
                  </td>

                  <!-- Net Salary — cyan (number input) -->
                  <td class="py-3 px-3">
                    <input type="number" min="0" step="1" v-model.number="row.net_salary"
                      class="cell-input-number text-center w-full"
                      placeholder="0"/>
                  </td>

                  <!-- Salary Tax % — green (percentage input) -->
                  <td class="py-3 px-3">
                    <div class="flex items-center gap-1">
                      <input type="number" min="0" max="100" step="0.01" v-model.number="row.salary_taxes_pct"
                        class="cell-input-pct text-center w-full"/>
                      <span class="text-xs" style="color:var(--fv-text-muted);">%</span>
                    </div>
                  </td>

                  <!-- Social Insurance % — green (percentage input) -->
                  <td class="py-3 px-3">
                    <div class="flex items-center gap-1">
                      <input type="number" min="0" max="100" step="0.01" v-model.number="row.social_insurance_pct"
                        class="cell-input-pct text-center w-full"/>
                      <span class="text-xs" style="color:var(--fv-text-muted);">%</span>
                    </div>
                  </td>

                  <!-- Gross/month auto — gold read-only -->
                  <td class="py-3 px-3 text-center">
                    <span class="font-bold text-sm" style="color:var(--fv-gold);">{{ fmt(grossPerMonth(row)) }}</span>
                  </td>

                </tr>
              </template>

              <!-- Empty state -->
              <tr v-if="visibleRows.length === 0">
                <td colspan="7" class="py-10 text-center text-sm" style="color:var(--fv-text-muted);">
                  No titles in this department. Add them in Company Settings → Manpower.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- ════════════════════════════════════════════════════════════════
           SECTION 2 — Monthly Headcount Grid (12 months)
      ════════════════════════════════════════════════════════════════ -->
      <div v-if="rows.length > 0" class="rounded-xl overflow-hidden"
        style="border:1px solid var(--fv-border);">

        <div class="flex items-center justify-between px-6 py-4"
          style="background:var(--fv-bg-card); border-bottom:1px solid var(--fv-border);">
          <div>
            <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-blue);">Section 2</p>
            <p class="text-base font-bold mt-0.5" style="color:var(--fv-text-primary);">Headcount Plan</p>
            <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">
              Enter number of employees per position per month.
            </p>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead style="background:var(--fv-bg-card); border-bottom:1px solid var(--fv-border);">
              <tr>
                <!-- Sticky position column -->
                <th class="text-left py-3 px-4 text-xs font-bold uppercase tracking-widest sticky left-0 z-10"
                  style="color:var(--fv-blue); min-width:220px; background:var(--fv-bg-card);">
                  Position
                </th>
                <!-- 12 month columns -->
                <th v-for="(lbl, mi) in monthLabels" :key="'h-m-'+mi"
                  class="text-center py-3 px-2 text-xs font-medium whitespace-nowrap"
                  style="color:var(--zv-cyan, #48C4D8); min-width:68px;">
                  {{ lbl }}
                </th>
                <!-- Year total -->
                <th class="text-center py-3 px-3 text-xs font-bold whitespace-nowrap"
                  style="color:var(--fv-gold); min-width:90px; background:var(--fv-gold-dim);">
                  Year Total
                </th>
              </tr>
            </thead>
            <tbody>
              <template v-for="(row, ri) in rows" :key="row._id">
                <tr style="border-bottom:1px solid var(--fv-border);"
                  :style="ri % 2 === 0 ? 'background:var(--fv-bg);' : 'background:var(--fv-bg-card);'">

                  <!-- Position sticky -->
                  <td class="py-2 px-4 sticky left-0 z-10"
                    :style="(ri % 2 === 0 ? 'background:var(--fv-bg);' : 'background:var(--fv-bg-card);')">
                    <div class="text-sm font-medium truncate" style="color:var(--fv-text-primary); max-width:200px;">
                      {{ row.title_name }}
                    </div>
                    <div class="text-xs mt-0.5" style="color:var(--fv-text-muted);">{{ row.department_name }}</div>
                  </td>

                  <!-- 12 monthly headcount cells -->
                  <td v-for="(lbl, mi) in monthLabels" :key="'r-m-'+mi" class="py-2 px-1">
                    <input type="number" min="0" step="1" v-model.number="row.monthly_count[mi]"
                      class="cell-input-number text-center w-full" style="min-width:60px;"/>
                    <!-- Copy-to-right button -->
                    <button v-if="mi < monthLabels.length - 1"
                      type="button" @click="copyRight(row.monthly_count, mi)"
                      class="w-full flex items-center justify-center mt-0.5 transition-opacity opacity-40 hover:opacity-100"
                      style="color:var(--zv-cyan, #48C4D8);" title="Copy to all months →">
                      <span class="text-xs leading-none tracking-tighter">···</span>
                    </button>
                    <div v-else class="mt-0.5 h-4"></div>
                  </td>

                  <!-- Year total -->
                  <td class="py-2 px-3 text-center" style="background:var(--fv-gold-dim);">
                    <span class="text-xs font-bold" style="color:var(--fv-gold);">{{ rowYearTotal(row) }}</span>
                  </td>

                </tr>
              </template>

              <!-- Totals row -->
              <tr style="background:var(--fv-bg-card); border-top:2px solid var(--fv-border);">
                <td class="py-3 px-4 text-xs font-bold uppercase tracking-widest sticky left-0 z-10"
                  style="color:var(--fv-blue); background:var(--fv-bg-card);">
                  Total Headcount
                </td>
                <td v-for="(lbl, mi) in monthLabels" :key="'tot-m-'+mi"
                  class="py-3 px-1 text-center text-xs font-bold" style="color:var(--zv-cyan, #48C4D8);">
                  {{ colTotal(mi) }}
                </td>
                <td class="py-3 px-3 text-center" style="background:var(--fv-gold-dim);">
                  <span class="text-xs font-bold" style="color:var(--fv-gold);">{{ grandTotal }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- ════════════════════════════════════════════════════════════════
           SECTION 3 — Calculated Results
      ════════════════════════════════════════════════════════════════ -->
      <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
        style="border:1px solid var(--fv-border);">

        <div class="flex items-center justify-between px-6 py-4"
          style="background:var(--fv-bg-card); border-bottom:1px solid var(--fv-border);">
          <div>
            <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-blue);">Section 3</p>
            <p class="text-base font-bold mt-0.5" style="color:var(--fv-text-primary);">
              Manpower Cost Schedule — Calculated Results
            </p>
            <p class="text-xs mt-0.5" style="color:var(--fv-text-muted);">
              Salary taxes &amp; social insurance accrued in month M are
              <strong style="color:var(--fv-gold);">payable in month M+1</strong>.
            </p>
          </div>
          <button @click="resultsExpanded = !resultsExpanded"
            class="text-xs px-3 py-1.5 rounded-lg transition-colors"
            style="background:var(--fv-bg); border:1px solid var(--fv-border); color:var(--fv-text-muted);">
            {{ resultsExpanded ? 'Hide' : 'Show' }}
          </button>
        </div>

        <div v-if="resultsExpanded" class="overflow-x-auto">

          <!-- View toggle -->
          <div class="flex items-center gap-3 px-6 py-3"
            style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border);">
            <span class="text-xs font-medium" style="color:var(--fv-text-muted);">Breakdown by:</span>
            <button @click="resultView = 'total'"
              class="text-xs px-3 py-1.5 rounded-lg transition-colors"
              :style="resultView === 'total'
                ? 'background:var(--fv-blue); color:#fff;'
                : 'background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
              Total
            </button>
            <button @click="resultView = 'dept'"
              class="text-xs px-3 py-1.5 rounded-lg transition-colors"
              :style="resultView === 'dept'
                ? 'background:var(--fv-blue); color:#fff;'
                : 'background:var(--fv-bg-card); border:1px solid var(--fv-border); color:var(--fv-text-muted);'">
              By Department
            </button>
          </div>

          <!-- ── Total view ── -->
          <table v-if="resultView === 'total'" class="w-full text-sm">
            <thead style="background:var(--fv-bg-card); border-bottom:1px solid var(--fv-border);">
              <tr>
                <th class="text-left py-3 px-4 text-xs font-bold uppercase tracking-widest sticky left-0 z-10"
                  style="color:var(--fv-blue); min-width:250px; background:var(--fv-bg-card);">Row</th>
                <th v-for="r in results" :key="r.month_index"
                  class="text-center py-3 px-2 text-xs font-medium whitespace-nowrap"
                  style="color:var(--zv-cyan, #48C4D8); min-width:90px;">
                  {{ r.month }}
                </th>
                <th class="text-center py-3 px-3 text-xs font-bold whitespace-nowrap"
                  style="color:var(--fv-gold); min-width:110px; background:var(--fv-gold-dim);">Total</th>
              </tr>
            </thead>
            <tbody>

              <!-- Net Salary -->
              <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg);">
                <td class="py-3 px-4 sticky left-0 z-10" style="background:var(--fv-bg);">
                  <div class="text-sm font-medium" style="color:var(--fv-text-primary);">Net Salary Cost</div>
                  <div class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Total take-home pay</div>
                </td>
                <td v-for="r in results" :key="r.month_index"
                  class="py-3 px-2 text-center text-xs whitespace-nowrap" style="color:var(--fv-text-primary);">
                  {{ fmt(r.net_salary_cost) }}
                </td>
                <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap"
                  style="color:var(--fv-gold); background:var(--fv-gold-dim);">
                  {{ fmt(sumResults('net_salary_cost')) }}
                </td>
              </tr>

              <!-- Salary Taxes Expense (P&L) -->
              <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg-card);">
                <td class="py-3 px-4 sticky left-0 z-10" style="background:var(--fv-bg-card);">
                  <div class="text-sm font-medium" style="color:var(--fv-text-primary);">Salary Taxes (P&amp;L)</div>
                  <div class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Accrued this month → paid next month</div>
                </td>
                <td v-for="r in results" :key="r.month_index"
                  class="py-3 px-2 text-center text-xs whitespace-nowrap" style="color:var(--fv-text-primary);">
                  {{ fmt(r.salary_taxes_expense) }}
                </td>
                <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap"
                  style="color:var(--fv-gold); background:var(--fv-gold-dim);">
                  {{ fmt(sumResults('salary_taxes_expense')) }}
                </td>
              </tr>

              <!-- Salary Taxes Payable (B/S) -->
              <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg);">
                <td class="py-3 px-4 sticky left-0 z-10" style="background:var(--fv-bg);">
                  <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full flex-shrink-0" style="background:var(--fv-gold);"></span>
                    <div>
                      <div class="text-sm font-medium" style="color:var(--fv-gold);">Salary Taxes Payable (B/S)</div>
                      <div class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Liability — cleared next month</div>
                    </div>
                  </div>
                </td>
                <td v-for="r in results" :key="r.month_index"
                  class="py-3 px-2 text-center text-xs whitespace-nowrap" style="color:var(--fv-gold);">
                  {{ fmt(r.salary_taxes_payable) }}
                </td>
                <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap"
                  style="color:var(--fv-gold); background:var(--fv-gold-dim);">—</td>
              </tr>

              <!-- Social Insurance Expense (P&L) -->
              <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg-card);">
                <td class="py-3 px-4 sticky left-0 z-10" style="background:var(--fv-bg-card);">
                  <div class="text-sm font-medium" style="color:var(--fv-text-primary);">Social Insurance (P&amp;L)</div>
                  <div class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Accrued this month → paid next month</div>
                </td>
                <td v-for="r in results" :key="r.month_index"
                  class="py-3 px-2 text-center text-xs whitespace-nowrap" style="color:var(--fv-text-primary);">
                  {{ fmt(r.social_ins_expense) }}
                </td>
                <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap"
                  style="color:var(--fv-gold); background:var(--fv-gold-dim);">
                  {{ fmt(sumResults('social_ins_expense')) }}
                </td>
              </tr>

              <!-- Social Insurance Payable (B/S) -->
              <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg);">
                <td class="py-3 px-4 sticky left-0 z-10" style="background:var(--fv-bg);">
                  <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full flex-shrink-0" style="background:var(--fv-gold);"></span>
                    <div>
                      <div class="text-sm font-medium" style="color:var(--fv-gold);">Social Insurance Payable (B/S)</div>
                      <div class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Liability — cleared next month</div>
                    </div>
                  </div>
                </td>
                <td v-for="r in results" :key="r.month_index"
                  class="py-3 px-2 text-center text-xs whitespace-nowrap" style="color:var(--fv-gold);">
                  {{ fmt(r.social_ins_payable) }}
                </td>
                <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap"
                  style="color:var(--fv-gold); background:var(--fv-gold-dim);">—</td>
              </tr>

              <!-- Total Gross Cost -->
              <tr style="background:var(--fv-bg-card); border-top:2px solid var(--fv-border);">
                <td class="py-3 px-4 sticky left-0 z-10" style="background:var(--fv-bg-card);">
                  <div class="text-sm font-bold" style="color:var(--zv-green, #34d399);">Total Gross Cost</div>
                  <div class="text-xs mt-0.5" style="color:var(--fv-text-muted);">Net + Tax + Social Insurance</div>
                </td>
                <td v-for="r in results" :key="r.month_index"
                  class="py-3 px-2 text-center text-xs font-bold whitespace-nowrap" style="color:var(--zv-green, #34d399);">
                  {{ fmt(r.gross_salary_cost) }}
                </td>
                <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap"
                  style="color:var(--zv-green, #34d399); background:rgba(52,211,153,0.08);">
                  {{ fmt(sumResults('gross_salary_cost')) }}
                </td>
              </tr>

            </tbody>
          </table>

          <!-- ── Department breakdown view ── -->
          <div v-if="resultView === 'dept'">
            <template v-for="deptName in uniqueResultDepts" :key="deptName">
              <div class="px-6 py-3"
                style="background:var(--fv-bg-card); border-bottom:1px solid var(--fv-border);">
                <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-blue);">{{ deptName }}</span>
              </div>
              <table class="w-full text-sm">
                <tbody>
                  <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg);">
                    <td class="py-2 px-4 text-xs sticky left-0 z-10"
                      style="color:var(--fv-text-primary); background:var(--fv-bg); min-width:250px;">Net Salary</td>
                    <td v-for="r in results" :key="r.month_index"
                      class="py-2 px-2 text-center text-xs whitespace-nowrap" style="color:var(--fv-text-primary);">
                      {{ fmt(r.department_breakdown?.[deptName]?.net ?? 0) }}
                    </td>
                    <td class="py-2 px-3 text-center text-xs font-bold"
                      style="color:var(--fv-gold); background:var(--fv-gold-dim); min-width:110px;">
                      {{ fmt(sumDeptResults(deptName, 'net')) }}
                    </td>
                  </tr>
                  <tr style="border-bottom:1px solid var(--fv-border); background:var(--fv-bg-card);">
                    <td class="py-2 px-4 text-xs sticky left-0 z-10"
                      style="color:var(--fv-gold); background:var(--fv-bg-card);">
                      Taxes + Social Ins.
                    </td>
                    <td v-for="r in results" :key="r.month_index"
                      class="py-2 px-2 text-center text-xs whitespace-nowrap" style="color:var(--fv-gold);">
                      {{ fmt((r.department_breakdown?.[deptName]?.taxes ?? 0) + (r.department_breakdown?.[deptName]?.soc_ins ?? 0)) }}
                    </td>
                    <td class="py-2 px-3 text-center text-xs font-bold"
                      style="color:var(--fv-gold); background:var(--fv-gold-dim);">
                      {{ fmt(sumDeptResults(deptName, 'taxes') + sumDeptResults(deptName, 'soc_ins')) }}
                    </td>
                  </tr>
                  <tr style="border-bottom:2px solid var(--fv-border); background:var(--fv-bg);">
                    <td class="py-2 px-4 text-xs font-bold sticky left-0 z-10"
                      style="color:var(--zv-green, #34d399); background:var(--fv-bg);">Gross Cost</td>
                    <td v-for="r in results" :key="r.month_index"
                      class="py-2 px-2 text-center text-xs font-bold whitespace-nowrap" style="color:var(--zv-green, #34d399);">
                      {{ fmt(r.department_breakdown?.[deptName]?.gross ?? 0) }}
                    </td>
                    <td class="py-2 px-3 text-center text-xs font-bold"
                      style="color:var(--zv-green, #34d399); background:rgba(52,211,153,0.08);">
                      {{ fmt(sumDeptResults(deptName, 'gross')) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </template>
          </div>

        </div>
      </div>

      <!-- No titles empty state -->
      <div v-if="rows.length === 0 && allTitles.length === 0" class="py-20 text-center">
        <svg class="w-12 h-12 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
          style="color:var(--fv-border);">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
        <p class="text-base font-semibold mb-2" style="color:var(--fv-text-muted);">No Department Manpower Titles Found</p>
        <p class="text-sm" style="color:var(--fv-text-muted);">Add titles in Company Settings → Manpower (non-branch positions)</p>
      </div>

    </div><!-- end content -->

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ── Props ──────────────────────────────────────────────────────────────────
const props = defineProps({
  company:           { type: Object, required: true },
  plan:              { type: Object, required: true },
  departmentData:    { type: Array,  default: () => [] },
  savedRows:         { type: Array,  default: () => [] },
  savedResults:      { type: Array,  default: () => [] },
  monthLabels:       { type: Array,  default: () => [] },
  defaultTaxRate:    { type: Number, default: 0 },
  defaultSocInsRate: { type: Number, default: 0 },
  planNav:           { type: Object, default: () => ({}) },
})

// ── Status badge ───────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  if (props.plan.has_manpower) return 'fv-badge fv-badge-active'
  return 'fv-badge fv-badge-inactive'
})
const statusLabel = computed(() => {
  return props.plan.has_manpower ? 'Saved' : 'Not Started'
})

// ── All titles (flat list) ─────────────────────────────────────────────────
const allTitles = computed(() => props.departmentData.flatMap(d => d.titles))

// ── Build rows — one per title, merged with saved data ─────────────────────
let _nextId = 1
function makeRow(t, dept, saved = null) {
  return {
    _id:                  _nextId++,
    manpower_title_id:    t.title_id,
    manpower_dept_id:     t.dept_id ?? dept.id,
    title_name:           t.title_name,
    department_name:      dept.name,
    net_salary:           saved?.net_salary           ?? 0,
    salary_taxes_pct:     saved?.salary_taxes_pct     ?? props.defaultTaxRate,
    social_insurance_pct: saved?.social_insurance_pct ?? props.defaultSocInsRate,
    annual_increase_pct:  saved?.annual_increase_pct  ?? 0,
    monthly_count:        saved?.monthly_count?.length === 12
                            ? [...saved.monthly_count]
                            : Array(12).fill(0),
  }
}

const rows = reactive((() => {
  const savedMap = {}
  props.savedRows.forEach(r => { savedMap[r.manpower_title_id] = r })
  return props.departmentData.flatMap(dept =>
    dept.titles.map(t => makeRow(t, dept, savedMap[t.title_id] ?? null))
  )
})())

// ── Department tab ─────────────────────────────────────────────────────────
const activeDept = ref(props.departmentData[0]?.id ?? null)

function rowsByDept(deptId) { return rows.filter(r => r.manpower_dept_id === deptId) }

const visibleRows = computed(() => {
  if (activeDept.value === null) return rows
  return rows.filter(r => r.manpower_dept_id === activeDept.value)
})

// ── Copy-right helper ──────────────────────────────────────────────────────
function copyRight(arr, fromIdx) {
  const val = arr[fromIdx] || 0
  for (let i = fromIdx + 1; i < arr.length; i++) arr[i] = val
}

// ── Gross per month per person (single salary × burden rates) ──────────────
function grossPerMonth(row) {
  const net = Number(row.net_salary) || 0
  const tax = Number(row.salary_taxes_pct) / 100 || 0
  const si  = Number(row.social_insurance_pct) / 100 || 0
  return net / (1 - tax - si)
}

// ── Headcount totals ───────────────────────────────────────────────────────
function rowYearTotal(row) {
  return Number(row.monthly_count[row.monthly_count.length - 1]) || 0
}
function colTotal(mi) {
  return rows.reduce((s, r) => s + (Number(r.monthly_count[mi]) || 0), 0)
}
const grandTotal = computed(() =>
  colTotal(props.monthLabels.length - 1)
)

// ── Average monthly gross cost (total across all positions, Y1 avg) ────────
const totalMonthlyAvgCost = computed(() => {
  return rows.reduce((sum, row) => {
    const avgCount = rowYearTotal(row) / 12
    return sum + grossPerMonth(row) * avgCount
  }, 0)
})

// ── Results state ──────────────────────────────────────────────────────────
const results         = ref(props.savedResults ?? [])
const resultsExpanded = ref(results.value.length > 0)
const resultView     = ref('total')

const uniqueResultDepts = computed(() => {
  const depts = new Set()
  results.value.forEach(r => Object.keys(r.department_breakdown ?? {}).forEach(d => depts.add(d)))
  return Array.from(depts)
})

function sumResults(key) {
  return results.value.reduce((s, r) => s + (r[key] || 0), 0)
}
function sumDeptResults(deptName, key) {
  return results.value.reduce((s, r) => s + (r.department_breakdown?.[deptName]?.[key] ?? 0), 0)
}

// ── Flash ──────────────────────────────────────────────────────────────────
const flashMsg  = ref(null)
let   flashTimer = null
function flash(text, type = 'success') {
  clearTimeout(flashTimer)
  flashMsg.value = { text, type }
  flashTimer = setTimeout(() => { flashMsg.value = null }, 4000)
}

// ── API helper ─────────────────────────────────────────────────────────────
function apiFetch(url, body) {
  const xsrf = document.cookie.split('; ')
    .find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return fetch(url, {
    method: 'POST',
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-XSRF-TOKEN': xsrf ? decodeURIComponent(xsrf) : '',
    },
    body: JSON.stringify(body),
  })
}

// ── Build payload ──────────────────────────────────────────────────────────
function buildPayload() {
  return rows.map(({ _id, ...rest }) => rest)
}

// ── Save ───────────────────────────────────────────────────────────────────
const saving = ref(false)
async function saveRows() {
  if (saving.value) return
  saving.value = true
  try {
    const res  = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/manpower`,
      { rows: buildPayload() }
    )
    const json = await res.json()
    if (json.success) flash('Saved successfully')
    else flash(json.message || 'Save failed', 'error')
  } catch (e) {
    flash('Save failed: ' + e.message, 'error')
  } finally {
    saving.value = false
  }
}

// ── Calculate — saves first, then computes ─────────────────────────────────
const calculating = ref(false)
async function calculate() {
  if (saving.value || calculating.value) return

  // Step 1: Save
  saving.value = true
  try {
    await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/manpower`,
      { rows: buildPayload() }
    )
  } catch (e) {
    flash('Save failed before calculate: ' + e.message, 'error')
    saving.value = false
    return
  } finally {
    saving.value = false
  }

  // Step 2: Calculate
  calculating.value = true
  try {
    const res  = await apiFetch(
      `/companies/${props.company.id}/plans/${props.plan.id}/manpower/calculate`,
      {}
    )
    const json = await res.json()
    if (json.success) {
      results.value = json.results
      resultsExpanded.value = true
      flash('Calculated successfully')
    } else {
      flash(json.message || 'Calculation failed', 'error')
    }
  } catch (e) {
    flash('Calculation failed: ' + e.message, 'error')
  } finally {
    calculating.value = false
  }
}

// ── Formatters ─────────────────────────────────────────────────────────────
function fmt(n) {
  if (!n && n !== 0) return '—'
  return Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
/* ── Number inputs (qty / salary) — Cyan var(--zv-cyan, #48C4D8) ─────────────────── */
.cell-input-number {
  background: var(--fv-bg-input);
  border: 1px solid rgba(72, 196, 216, 0.35);
  border-radius: 6px;
  padding: 4px 6px;
  color: var(--zv-cyan, #48C4D8);
  font-size: 0.75rem;
  font-weight: 600;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input-number:focus {
  border-color: var(--zv-cyan, #48C4D8);
  box-shadow: 0 0 0 2px rgba(72, 196, 216, 0.15);
}
.cell-input-number::placeholder { color: #475569; }

/* ── Percentage inputs — Green var(--zv-pct, #86efac) ───────────────────────────── */
.cell-input-pct {
  background: var(--fv-bg-input);
  border: 1px solid rgba(134, 239, 172, 0.3);
  border-radius: 6px;
  padding: 4px 6px;
  color: var(--zv-pct, #86efac);
  font-size: 0.75rem;
  font-weight: 600;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input-pct:focus {
  border-color: var(--zv-pct, #86efac);
  box-shadow: 0 0 0 2px rgba(134, 239, 172, 0.12);
}
</style>