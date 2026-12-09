<template>
  <Head :title="`Financial Results — ${plan.name}`" />
  <AuthenticatedLayout>

    <PlanNav v-bind="planNav" />

    <div style="min-height:100vh;background:var(--fv-bg);color:var(--fv-text-primary);">

      <!-- ══ HEADER ══════════════════════════════════════════════════ -->
      <div style="background:var(--fv-bg-header);border-bottom:1px solid var(--fv-border);">
        <div class="max-w-full mx-auto px-6 py-5">

          <!-- Back link -->
          <a :href="`/companies/${company.id}/plans/${plan.id}/opening-balance`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--fv-text-muted);text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='var(--fv-text-primary)'"
            onmouseout="this.style.color='var(--fv-text-muted)'">
            ← Opening Balances
          </a>

          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
            <div>
              <div style="display:flex;align-items:center;gap:10px;">
                <h1 style="font-size:22px;font-weight:700;color:var(--fv-text-primary);">
                  📊 Financial Results
                </h1>
                <!-- Stage badge -->
                <span style="font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;
                             background:var(--fv-gold-dim);color:var(--fv-gold);border:1px solid var(--fv-gold-border);">
                  {{ results.plan.stage_label }}
                </span>
              </div>
              <p style="color:var(--fv-text-muted);font-size:13px;margin-top:4px;">
                {{ company.name }} · {{ plan.name }} · {{ plan.plan_year }} · {{ plan.study_currency }}
              </p>
            </div>

            <!-- Controls -->
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">

              <!-- Monthly / Annual toggle -->
              <div style="display:flex;background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:8px;overflow:hidden;">
                <button v-for="g in ['Monthly','Annual']" :key="g"
                  @click="granularity = g"
                  :style="`padding:7px 18px;font-size:12px;font-weight:600;border:none;cursor:pointer;transition:all .15s;
                    background:${granularity===g?'var(--fv-blue)':'transparent'};
                    color:${granularity===g?'#fff':'var(--fv-text-muted)'};`">
                  {{ g }}
                </button>
              </div>

              <!-- Variance Report button -->
              <a :href="`/companies/${company.id}/plans/${plan.id}/variance`"
                style="display:flex;align-items:center;gap:6px;
                       background:var(--fv-gold-dim);color:var(--fv-gold);
                       border:1px solid var(--fv-gold-border);
                       border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                📉 Variance Report
              </a>

              <!-- BU Variance Report button -->
              <a :href="`/companies/${company.id}/plans/${plan.id}/bu-variance`"
                style="display:flex;align-items:center;gap:6px;
                       background:var(--fv-gold-dim);color:var(--fv-gold);
                       border:1px solid var(--fv-gold-border);
                       border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                🧩 BU Variance
              </a>

              <!-- Export button -->
              <a :href="`/companies/${company.id}/plans/${plan.id}/results/export`"
                style="display:flex;align-items:center;gap:6px;background:#166534;color:#fff;
                       border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                ⬇ Export
              </a>
            </div>
          </div>
        </div>
      </div>

      <div class="max-w-full px-6 py-6">

        <!-- ══ KPI CARDS ══════════════════════════════════════════════ -->
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px;margin-bottom:28px;">
          <div v-for="kpi in results.kpis" :key="kpi.key"
            style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:12px;padding:18px;
                   border-top:3px solid transparent;"
            :style="`border-top-color:${kpiTopColor(kpi)};`">
            <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                      color:var(--fv-text-muted);margin-bottom:6px;">
              {{ kpi.label }}
            </p>
            <p style="font-size:22px;font-weight:700;font-family:monospace;margin:0;"
              :style="`color:${kpiValueColor(kpi)};`">
              {{ fmt(kpi.annual) }}
            </p>
            <!-- Sparkline bars -->
            <div style="display:flex;align-items:flex-end;gap:2px;height:28px;margin-top:10px;">
              <div v-for="(v,i) in kpi.monthly" :key="i"
                :style="`flex:1;border-radius:2px 2px 0 0;min-height:2px;
                  background:${kpiBarColor(kpi,v)};
                  height:${sparkHeight(v, kpi.monthly)}%;
                  opacity:0.7;`" />
            </div>
            <p v-if="kpi.note" style="font-size:10px;color:var(--fv-text-muted);margin-top:4px;">
              {{ kpi.note }}
            </p>
          </div>
        </div>

        <!-- ══ STATEMENT TABS ══════════════════════════════════════════ -->
        <div style="display:flex;gap:2px;margin-bottom:0;border-bottom:2px solid var(--fv-border);overflow-x:auto;">
          <button v-for="tab in visibleTabs" :key="tab.key"
            @click="activeTab = tab.key"
            :style="`padding:11px 20px;font-size:14px;font-weight:600;border:none;cursor:pointer;white-space:nowrap;
              border-bottom:3px solid ${activeTab===tab.key?'var(--fv-gold)':'transparent'};
              margin-bottom:-2px;
              background:transparent;
              color:${activeTab===tab.key?'var(--fv-gold)':'var(--fv-text-muted)'};
              transition:all .15s;`">
            {{ tab.label }}
          </button>
        </div>

        <!-- ══ P&L TAB ════════════════════════════════════════════════ -->
        <div v-show="activeTab==='pl'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);display:flex;align-items:center;justify-content:space-between;">
            <div>
              <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Income Statement (P&L)</p>
              <p style="font-size:12px;color:var(--fv-blue);margin-top:2px;">
                All figures in {{ plan.study_currency }} · {{ granularity }} view
              </p>
            </div>
            <button @click="expandAll = !expandAll"
              style="font-size:12px;color:var(--fv-text-muted);background:var(--fv-bg);border:1px solid var(--fv-border);
                     border-radius:6px;padding:5px 12px;cursor:pointer;">
              {{ expandAll ? '▲ Collapse All' : '▼ Expand All' }}
            </button>
          </div>

          <!-- ── Last 12 months vs Plan (only when the optional form was filled) ── -->
          <div v-if="priorComparison" data-testid="prior-comparison"
            style="border-bottom:1px solid var(--fv-border);">
            <div style="padding:12px 20px;display:flex;align-items:center;justify-content:space-between;background:var(--fv-bg);">
              <div>
                <p style="font-size:13px;font-weight:700;color:var(--fv-gold);">Last 12 Months vs Plan</p>
                <p style="font-size:11px;color:var(--fv-text-muted);margin-top:2px;">
                  Change = Plan − Last 12 months · {{ showPriorMonthly ? 'month by month' : 'full year' }}
                </p>
              </div>
              <button @click="showPrior = !showPrior" data-testid="prior-toggle"
                style="font-size:12px;color:var(--fv-text-muted);background:var(--fv-bg-card);border:1px solid var(--fv-border);
                       border-radius:6px;padding:5px 12px;cursor:pointer;">
                {{ showPrior ? '▲ Hide' : '▼ Show' }}
              </button>
            </div>
            <div v-show="showPrior" style="overflow-x:auto;">
              <table style="width:100%;border-collapse:collapse;" :style="showPriorMonthly ? 'min-width:1900px' : ''">
                <thead>
                  <tr style="background:var(--fv-bg);">
                    <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:8px 20px;position:sticky;left:0;
                               background:var(--fv-bg);z-index:10;min-width:260px;text-transform:uppercase;">Line Item</th>
                    <template v-if="showPriorMonthly">
                      <th v-for="(m, i) in priorMonthHeads" :key="i" colspan="2"
                        style="text-align:center;font-size:11px;color:var(--fv-gold);padding:8px 6px;white-space:nowrap;">{{ m }}</th>
                    </template>
                    <th style="text-align:right;font-size:11px;padding:8px 12px;">Last 12 Months</th>
                    <th style="text-align:right;font-size:11px;padding:8px 12px;">Plan</th>
                    <th style="text-align:right;font-size:11px;color:var(--fv-text-muted);padding:8px 12px;">Change</th>
                    <th style="text-align:right;font-size:11px;color:var(--fv-text-muted);padding:8px 12px;">Change %</th>
                  </tr>
                  <tr v-if="showPriorMonthly" data-testid="prior-subheads" style="background:var(--fv-bg);">
                    <th></th>
                    <template v-for="i in 12" :key="i">
                      <th style="text-align:right;font-size:10px;font-weight:700;color:var(--fv-prior-fig);padding:2px 6px;">Last yr</th>
                      <th style="text-align:right;font-size:10px;font-weight:700;color:var(--fv-plan-fig);padding:2px 6px;">Plan</th>
                    </template>
                    <th colspan="4"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="r in priorRows" :key="r.key" :data-prior-row="r.key"
                    :style="`border-bottom:1px solid var(--fv-border);${r.kind==='subtotal'?'background:var(--fv-bg);font-weight:700;':''}`">
                    <td :style="`padding:7px 20px;font-size:13px;position:sticky;left:0;background:${r.kind==='subtotal'?'var(--fv-bg)':'var(--fv-bg-card)'};
                                 color:${r.kind==='subtotal'?'var(--fv-gold)':'var(--fv-text-primary)'};`">{{ r.label }}</td>
                    <template v-if="showPriorMonthly">
                      <template v-for="i in 12" :key="i">
                        <td data-fig="prior" style="text-align:right;padding:7px 6px;font-family:monospace;font-size:11px;font-weight:600;color:var(--fv-prior-fig);">{{ fmtPrior(r.prior_monthly[i-1]) }}</td>
                        <td data-fig="plan" style="text-align:right;padding:7px 6px;font-family:monospace;font-size:11px;font-weight:600;color:var(--fv-plan-fig);">{{ fmtPrior(r.plan_monthly[i-1]) }}</td>
                      </template>
                    </template>
                    <td data-fig="prior" style="text-align:right;padding:7px 12px;font-family:monospace;font-size:12px;font-weight:600;color:var(--fv-prior-fig);">{{ fmtPrior(r.prior) }}</td>
                    <td data-fig="plan" style="text-align:right;padding:7px 12px;font-family:monospace;font-size:12px;font-weight:600;color:var(--fv-plan-fig);">{{ fmtPrior(r.plan) }}</td>
                    <td data-col="change" style="text-align:right;padding:7px 12px;font-family:monospace;font-size:12px;"
                      :style="`color:${priorColor(r)};`">{{ fmtPrior(r.change) }}</td>
                    <td data-col="pct" style="text-align:right;padding:7px 12px;font-family:monospace;font-size:12px;"
                      :style="`color:${priorColor(r)};`">{{ r.change_pct === null ? '—' : r.change_pct.toFixed(1) + '%' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1600px':''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:260px;min-width:260px;text-transform:uppercase;letter-spacing:.05em;">
                    Line Item
                  </th>
                  <th v-for="col in displayCols" :key="col.key"
                    style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;white-space:nowrap;min-width:110px;"
                    :style="`color:var(--fv-gold);`">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in plRows" :key="ri">

                  <!-- Spacer -->
                  <tr v-if="row.spacer" style="height:6px;">
                    <td :colspan="1 + displayCols.length"></td>
                  </tr>

                  <!-- Section header (REVENUE / EXPENSES) -->
                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="1 + displayCols.length"
                      style="padding:9px 20px;font-size:11px;font-weight:700;
                             color:var(--fv-blue);text-transform:uppercase;letter-spacing:.08em;
                             position:sticky;left:0;background:var(--fv-bg);z-index:5;">
                      {{ row.label }}
                    </td>
                  </tr>

                  <!-- Expandable group header (service item — by_customer) -->
                  <tr v-else-if="row.groupHeader"
                    style="background:var(--fv-bg-hover);cursor:pointer;border-bottom:1px solid var(--fv-border);"
                    @click="toggleGroup(row.groupKey)">
                    <td style="padding:9px 20px;font-size:13px;font-weight:600;
                               position:sticky;left:0;background:var(--fv-bg-hover);z-index:5;
                               display:flex;align-items:center;gap:8px;color:var(--fv-text-primary);">
                      <span style="font-size:10px;color:var(--fv-text-primary);">
                        {{ expandedGroups[row.groupKey] || expandAll ? '▼' : '▶' }}
                      </span>
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;font-weight:600;"
                      :style="`color:${row.isRevenue ? 'var(--fv-revenue-fig)' : 'var(--fv-text-red)'};`">
                      {{ fmt(col.key === 'annual' ? row._annual : (row._monthly?.[col.idx] ?? 0)) }}
                    </td>
                  </tr>

                  <!-- Customer detail row (son — by_customer) -->
                  <tr v-else-if="row.detail"
                    v-show="expandedGroups[row.groupKey] || expandAll"
                    style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:7px 20px 7px 40px;font-size:12px;
                               position:sticky;left:0;z-index:5;
                               background:var(--fv-bg-card);color:var(--fv-text-muted);">
                      · {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;
                             background:var(--fv-bg-card);"
                      :style="`color:${numColor(col.key === 'annual' ? row._annual : (row._monthly?.[col.idx] ?? 0))};`">
                      {{ fmt(col.key === 'annual' ? row._annual : (row._monthly?.[col.idx] ?? 0)) }}
                    </td>
                  </tr>

                  <!-- Collapsible expense / manpower detail row (child of COS / Sales / Admin section header) -->
                  <tr v-else-if="row.expenseDetail"
                    v-show="expandedGroups[row.groupKey] || expandAll"
                    style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:7px 20px 7px 40px;font-size:12px;
                               position:sticky;left:0;z-index:5;
                               background:var(--fv-bg-card);color:var(--fv-text-muted);">
                      · {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;
                             background:var(--fv-bg-card);"
                      :style="`color:${numColor(col.key === 'annual' ? row._annual : (row._monthly?.[col.idx] ?? 0))};`">
                      {{ fmt(col.key === 'annual' ? row._annual : (row._monthly?.[col.idx] ?? 0)) }}
                    </td>
                  </tr>

                  <!-- Plain detail row — by_service flat rows & Other Revenue lines -->
                  <tr v-else-if="row._monthly"
                    style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:9px 20px;font-size:12px;
                               position:sticky;left:0;z-index:5;
                               background:var(--fv-bg-card);color:var(--fv-text-muted);">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;font-size:12px;
                             background:var(--fv-bg-card);"
                      :style="`color:${numColor(col.key === 'annual' ? row._annual : (row._monthly?.[col.idx] ?? 0))};`">
                      {{ fmt(col.key === 'annual' ? row._annual : (row._monthly?.[col.idx] ?? 0)) }}
                    </td>
                  </tr>

                  <!-- Total / subtotal / tax row — dataKey rows (Net Revenue, Gross Profit, etc.) -->
                  <tr v-else
                    :style="`border-bottom:1px solid var(--fv-border);
                      ${row.isTotal ? 'background:var(--fv-bg);font-weight:700;' : ''}
                      ${row.isSubtotal ? 'background:var(--fv-bg-hover);' : ''}
                      ${row.isTax ? 'background:var(--fv-bg-hover);' : ''}`">
                    <td style="padding:10px 20px;font-size:13px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal ? 'var(--fv-bg)' : (row.isSubtotal||row.isTax ? 'var(--fv-bg-hover)' : 'var(--fv-bg-card)')};
                               color:${row.isTotal ? 'var(--fv-blue)' : 'var(--fv-text-muted)'};
                               font-size:${row.isTotal ? '13px' : '12px'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:10px 16px;font-family:monospace;white-space:nowrap;"
                      :style="`font-size:${row.isTotal ? '13px' : '12px'};
                               font-weight:${row.isTotal ? 700 : 400};
                               color:${row.isTax
                                 ? (getPL(col.key, row.dataKey) > 0 ? 'var(--zv-red, #f87171)' : 'var(--fv-text-muted)')
                                 : (row.isTotal ? totalColor(getPL(col.key, row.dataKey), row) : numColor(getPL(col.key, row.dataKey)))};
                               background:${row.isTotal ? 'var(--fv-bg)' : (row.isSubtotal||row.isTax ? 'var(--fv-bg-hover)' : 'var(--fv-bg-card)')};`">
                      {{ fmt(getPL(col.key, row.dataKey)) }}
                    </td>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ CASH FLOW TAB ══════════════════════════════════════════ -->
        <div v-show="activeTab==='cashflow'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <!-- Cash Flow header + ODA Rate + Save form -->
          <div style="padding:16px 20px;border-bottom:1px solid var(--fv-border);background:var(--fv-bg);">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
              <div>
                <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Direct Cash Flow Statement</p>
                <p style="font-size:12px;color:var(--fv-text-primary);margin-top:2px;">
                  All cash movements · {{ plan.study_currency }} · {{ granularity }} view
                </p>
              </div>

              <!-- ODA Interest Rate + Save -->
              <div style="display:flex;align-items:flex-end;gap:16px;flex-wrap:wrap;">

                <!-- ODA Interest Rate -->
                <div>
                  <p style="font-size:11px;font-weight:700;color:var(--fv-text-muted);
                             text-transform:uppercase;letter-spacing:.05em;margin-bottom:6px;">
                    ODA Interest Rate (Annual %)
                  </p>
                  <input type="number"
                    v-model.number="cashPolicy.oda_interest_rate"
                    min="0" max="100" step="0.1"
                    style="width:140px;padding:7px 12px;border-radius:8px;
                           font-size:13px;font-weight:600;font-family:monospace;
                           border:1px solid var(--fv-border);outline:none;
                           background:var(--fv-bg-card);color:var(--zv-cyan, #48C4D8);" />
                </div>

                <button type="button"
                  :disabled="saving"
                  @click="saveCashPolicy"
                  style="padding:8px 22px;background:var(--fv-gold);color:#0C1A2E;
                         font-size:13px;font-weight:700;border:none;border-radius:8px;
                         cursor:pointer;white-space:nowrap;height:36px;align-self:flex-end;"
                  :style="saving ? 'opacity:0.6;cursor:not-allowed;' : ''">
                  {{ saving ? '⏳ Saving…' : '💾 Save & Recalculate' }}
                </button>
              </div>
            </div>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1600px':''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:280px;min-width:280px;text-transform:uppercase;letter-spacing:.05em;">
                    Cash Flow Item
                  </th>
                  <th v-for="col in displayCols" :key="col.key"
                    style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;
                           white-space:nowrap;min-width:110px;color:var(--fv-gold);">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in cashFlowRows" :key="ri">

                  <!-- Spacer -->
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayCols.length"></td></tr>

                  <!-- Section header -->
                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="1+displayCols.length"
                      style="padding:10px 20px;font-size:11px;font-weight:700;
                             color:var(--fv-text-primary);text-transform:uppercase;letter-spacing:.08em;
                             position:sticky;left:0;background:var(--fv-bg);z-index:5;">
                      {{ row.label }}
                    </td>
                  </tr>

                  <!-- Anchor row (beginning / ending cash — gold) -->
                  <tr v-else-if="row.isAnchor"
                    style="border-bottom:2px solid var(--fv-gold-border);background:var(--fv-bg);">
                    <td style="padding:11px 20px;font-size:13px;font-weight:700;
                               position:sticky;left:0;background:var(--fv-bg);z-index:5;
                               color:var(--fv-gold);">
                      {{ row.label }}
                    </td>
                    <!-- Cumulative Cash — localPolicy reactive -->
                    <template v-if="row.isLocalPol">
                      <template v-if="granularity === 'Monthly'">
                        <td v-for="col in displayCols" :key="col.key"
                          style="text-align:right;padding:11px 16px;font-family:monospace;font-size:13px;
                                 font-weight:700;white-space:nowrap;background:var(--fv-bg);color:var(--fv-gold);">
                          {{ fmt(localPolicy[col.idx]?.[row.localKey] ?? 0) }}
                        </td>
                      </template>
                      <template v-else>
                        <!-- Annual view: show year-end (last month) cumulative -->
                        <td style="text-align:right;padding:11px 16px;font-family:monospace;font-size:13px;
                                   font-weight:700;white-space:nowrap;background:var(--fv-bg);color:var(--fv-gold);">
                          {{ fmt(localPolicy[11]?.[row.localKey] ?? 0) }}
                        </td>
                      </template>
                    </template>
                    <!-- Standard anchor rows — PHP data -->
                    <template v-else>
                      <td v-for="col in displayCols" :key="col.key"
                        style="text-align:right;padding:11px 16px;font-family:monospace;font-size:13px;
                               font-weight:700;white-space:nowrap;background:var(--fv-bg);
                               color:var(--fv-gold);">
                        {{ fmt(getCF(col, row)) }}
                      </td>
                    </template>
                  </tr>

                  <!-- Total row (Total Inflow / Total Outflow / Net Movement) -->
                  <tr v-else-if="row.isTotal"
                    style="border-top:1px solid var(--fv-border);border-bottom:1px solid var(--fv-border);
                           background:var(--fv-bg);">
                    <td style="padding:10px 20px;font-size:13px;font-weight:700;
                               position:sticky;left:0;background:var(--fv-bg);z-index:5;
                               color:var(--fv-text-primary);">
                      {{ row.label }}
                    </td>
                    <!-- Local-policy rows (Net Cash After Policy) — read from localPolicy reactive -->
                    <template v-if="row.isLocalPol">
                      <template v-if="granularity === 'Monthly'">
                        <td v-for="col in displayCols" :key="col.key"
                          style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;
                                 font-weight:700;white-space:nowrap;background:var(--fv-bg);"
                          :style="`color:${cfTotalColor(localPolicy[col.idx]?.[row.localKey] ?? 0, row.sign)};`">
                          {{ fmt(localPolicy[col.idx]?.[row.localKey] ?? 0) }}
                        </td>
                      </template>
                      <template v-else>
                        <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;
                                   font-weight:700;white-space:nowrap;background:var(--fv-bg);"
                          :style="`color:${cfTotalColor(localPolicy.reduce((s,m)=>s+(m[row.localKey]??0),0), row.sign)};`">
                          {{ fmt(localPolicy.reduce((s,m)=>s+(m[row.localKey]??0),0)) }}
                        </td>
                      </template>
                    </template>
                    <!-- Standard total rows — read from PHP cash_flow -->
                    <template v-else>
                      <td v-for="col in displayCols" :key="col.key"
                        style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;
                               font-weight:700;white-space:nowrap;background:var(--fv-bg);"
                        :style="`color:${cfTotalColor(getCF(col, row), row.sign)};`">
                        {{ fmt(getCF(col, row)) }}
                      </td>
                    </template>
                  </tr>

                  <!-- Named detail row with _monthly array -->
                  <tr v-else-if="row._monthly"
                    style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:8px 20px;font-size:12px;
                               position:sticky;left:0;z-index:5;
                               background:var(--fv-bg-card);color:var(--fv-text-muted);"
                      :style="`padding-left:${row.indent ? '36px' : '20px'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:8px 16px;font-family:monospace;font-size:12px;
                             white-space:nowrap;background:var(--fv-bg-card);"
                      :style="`color:${row.isOutflow
                        ? ((col.key === 'annual' ? row._annual : (row._monthly[col.idx] ?? 0)) > 0 ? 'var(--zv-red, #f87171)' : 'var(--fv-text-muted)')
                        : numColor(col.key === 'annual' ? row._annual : (row._monthly[col.idx] ?? 0))};`">
                      {{ fmt(col.key === 'annual' ? row._annual : (row._monthly[col.idx] ?? 0)) }}
                    </td>
                  </tr>

                  <!-- Policy manual-input row (Minimum Cash Balance / Extra Equity Injection) -->
                  <!-- Monthly view: cyan editable inputs + 3-dots button per cell         -->
                  <!-- Annual view: shows sum of the 12 inputs (read-only)                 -->
                  <tr v-else-if="row.isPolicyInput"
                    style="border-bottom:1px solid var(--fv-border);background:var(--fv-bg-hover);">
                    <td style="padding:8px 20px;font-size:12px;font-weight:600;
                               position:sticky;left:0;z-index:5;
                               background:var(--fv-bg-hover);color:var(--fv-gold);">
                      {{ row.label }}
                      <span style="font-size:10px;color:var(--fv-text-muted);font-weight:400;"> ✎ editable</span>
                    </td>
                    <template v-if="granularity === 'Monthly'">
                      <td v-for="(col, ci) in displayCols" :key="col.key"
                        style="padding:5px 6px;background:var(--fv-bg-hover);">
                        <div style="display:flex;align-items:center;gap:3px;justify-content:flex-end;">
                          <input
                            type="number"
                            min="0"
                            step="1000"
                            v-model.number="cashPolicy[row.inputKey][col.idx]"
                            style="width:100px;padding:4px 6px;border-radius:6px;text-align:right;
                                   font-size:12px;font-weight:600;font-family:monospace;
                                   border:1px solid var(--fv-border);outline:none;
                                   background:var(--fv-bg-card);color:var(--zv-cyan, #48C4D8);" />
                          <!-- 3-dots repeat button: repeats this value for all months from here rightward -->
                          <button
                            type="button"
                            title="Repeat this value for all remaining months"
                            @click="row.inputKey === 'min_cash_balance' ? repeatMinCash(col.idx) : repeatEquity(col.idx)"
                            style="padding:3px 6px;border-radius:4px;border:1px solid var(--fv-border);
                                   background:var(--fv-bg);color:var(--fv-text-muted);
                                   cursor:pointer;font-size:11px;line-height:1;">
                            ···
                          </button>
                        </div>
                      </td>
                    </template>
                    <template v-else>
                      <!-- Annual view: show total of the 12 inputs -->
                      <td style="text-align:right;padding:8px 16px;font-family:monospace;font-size:13px;
                                 font-weight:700;color:var(--fv-gold);background:var(--fv-bg-hover);">
                        {{ fmt(cashPolicy[row.inputKey].reduce((a, b) => a + Number(b), 0)) }}
                      </td>
                    </template>
                  </tr>

                  <!-- Policy computed row (Extra Cash Injections Required — live reactive, red when positive) -->
                  <tr v-else-if="row.isComputed"
                    style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:9px 20px;font-size:12px;
                               position:sticky;left:0;z-index:5;
                               background:var(--fv-bg-card);color:var(--fv-text-muted);">
                      {{ row.label }}
                    </td>
                    <template v-if="granularity === 'Monthly'">
                      <td v-for="col in displayCols" :key="col.key"
                        style="text-align:right;padding:9px 16px;font-family:monospace;font-size:12px;
                               white-space:nowrap;background:var(--fv-bg-card);"
                        :style="`color:${localPolicy[col.idx]?.extra_cash_required > 0 ? 'var(--zv-red, #f87171)' : 'var(--fv-text-muted)'};`">
                        {{ fmt(localPolicy[col.idx]?.extra_cash_required ?? 0) }}
                      </td>
                    </template>
                    <template v-else>
                      <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:12px;
                                 white-space:nowrap;background:var(--fv-bg-card);"
                        :style="`color:${localPolicy.reduce((s,m)=>s+(m.extra_cash_required??0),0) > 0 ? 'var(--zv-red, #f87171)' : 'var(--fv-text-muted)'};`">
                        {{ fmt(localPolicy.reduce((s,m)=>s+(m.extra_cash_required??0),0)) }}
                      </td>
                    </template>
                  </tr>

                  <!-- Standard dataKey row -->
                  <tr v-else
                    style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:9px 20px;font-size:12px;
                               position:sticky;left:0;z-index:5;
                               background:var(--fv-bg-card);color:var(--fv-text-muted);"
                      :style="`padding-left:${row.indent ? '36px' : '20px'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;font-size:12px;
                             white-space:nowrap;background:var(--fv-bg-card);"
                      :style="`color:${row.isOutflow
                        ? (getCFKey(col, row.dataKey) > 0 ? 'var(--zv-red, #f87171)' : 'var(--fv-text-muted)')
                        : numColor(getCFKey(col, row.dataKey))};`">
                      {{ fmt(getCFKey(col, row.dataKey)) }}
                    </td>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>
        </div>

                <!-- ══ BALANCE SHEET TAB ══════════════════════════════════════ -->
        <div v-show="activeTab==='balance'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Balance Sheet</p>
            <p style="font-size:12px;color:var(--fv-text-primary);margin-top:2px;">
              End-of-month positions · {{ plan.study_currency }}
            </p>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1600px':''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:260px;min-width:260px;text-transform:uppercase;letter-spacing:.05em;">
                    Line Item
                  </th>
                  <th v-for="col in displayCols" :key="col.key"
                    style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;
                           white-space:nowrap;min-width:110px;color:var(--fv-gold);">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in bsRows" :key="ri">

                  <!-- Spacer -->
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayCols.length"></td></tr>

                  <!-- Section header -->
                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="1+displayCols.length"
                      style="padding:9px 20px;font-size:11px;font-weight:700;
                             color:var(--fv-text-primary);text-transform:uppercase;letter-spacing:.08em;
                             position:sticky;left:0;background:var(--fv-bg);z-index:5;">
                      {{ row.label }}
                    </td>
                  </tr>

                  <!-- Balance Check -->
                  <tr v-else-if="row.isCheck"
                    style="border-top:2px solid var(--fv-border);background:var(--fv-bg);">
                    <td style="padding:10px 20px;font-size:12px;font-weight:700;
                               color:var(--fv-text-muted);position:sticky;left:0;
                               background:var(--fv-bg);z-index:5;">
                      Balance Check (Assets = L+E)
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:10px 16px;background:var(--fv-bg);">
                      <template v-if="col.key !== 'annual'">
                        <span :style="`font-size:14px;font-weight:700;
                          color:${getBSBalanced(col.idx) ? 'var(--zv-green, #4ade80)' : 'var(--zv-red, #f87171)'};`">
                          {{ getBSBalanced(col.idx) ? '✓' : '✗' }}
                        </span>
                      </template>
                      <template v-else>
                        <span :style="`font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;
                          background:${getBSBalanced(11) ? 'rgba(74,222,128,.15)' : 'rgba(248,113,113,.15)'};
                          color:${getBSBalanced(11) ? 'var(--zv-green, #4ade80)' : 'var(--zv-red, #f87171)'};
                          border:1px solid ${getBSBalanced(11) ? 'rgba(74,222,128,.3)' : 'rgba(248,113,113,.3)'};`">
                          {{ getBSBalanced(11) ? '✓ Balanced' : '✗ Off' }}
                        </span>
                      </template>
                    </td>
                  </tr>

                  <!-- Expandable group header (Other Debtors / Other Creditors) -->
                  <tr v-else-if="row.isExpandable"
                    style="background:var(--fv-bg-hover);cursor:pointer;border-bottom:1px solid var(--fv-border);"
                    @click="toggleGroup(row.groupKey)">
                    <td style="padding:9px 20px;font-size:12px;font-weight:600;
                               position:sticky;left:0;background:var(--fv-bg-hover);z-index:5;
                               color:var(--fv-text-muted);display:flex;align-items:center;gap:8px;">
                      <span style="font-size:10px;color:var(--fv-text-primary);">
                        {{ expandedGroups[row.groupKey] || expandAll ? '▼' : '▶' }}
                      </span>
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;font-size:12px;"
                      :style="`color:${numColor(getBS(col.key, row.dataKey))};
                               background:var(--fv-bg-hover);`">
                      {{ fmt(getBS(col.key, row.dataKey)) }}
                    </td>
                  </tr>

                  <!-- Sub-rows for Other Debtors / Other Creditors -->
                  <tr v-else-if="row.isBSSub"
                    v-show="expandedGroups[row.groupKey] || expandAll"
                    style="border-bottom:1px solid var(--fv-border);">
                    <td style="padding:7px 20px 7px 40px;font-size:12px;
                               position:sticky;left:0;z-index:5;
                               background:var(--fv-bg-card);color:var(--fv-text-muted);">
                      · {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;
                             background:var(--fv-bg-card);"
                      :style="`color:${numColor(getBSSubRow(col, row.groupKey, row.subIndex))};`">
                      {{ fmt(getBSSubRow(col, row.groupKey, row.subIndex)) }}
                    </td>
                  </tr>

                  <!-- Standard row -->
                  <tr v-else
                    :style="`border-bottom:1px solid var(--fv-border);
                      ${row.isTotal ? 'background:var(--fv-bg);font-weight:700;' : ''}`">
                    <td style="padding:9px 20px;font-size:13px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal ? 'var(--fv-bg)' : 'var(--fv-bg-card)'};
                               color:${row.isTotal ? 'var(--fv-gold)' : 'var(--fv-text-muted)'};
                               font-size:${row.isTotal ? '13px' : '12px'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;white-space:nowrap;"
                      :style="`font-size:${row.isTotal ? '13px' : '12px'};
                               font-weight:${row.isTotal ? 700 : 400};
                               color:${row.isTotal ? 'var(--fv-gold)' : numColor(getBS(col.key, row.dataKey))};
                               background:${row.isTotal ? 'var(--fv-bg)' : 'var(--fv-bg-card)'};`">
                      {{ fmt(getBS(col.key, row.dataKey)) }}
                    </td>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ ODA TAB ════════════════════════════════════════════════ -->
        <div v-show="activeTab==='oda'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <!-- Simple header — no settings panel -->
          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">🏦 ODA / Overdraft Facility Statement</p>
            <p style="font-size:12px;color:var(--fv-text-primary);margin-top:2px;">
              ODA interest rate: <strong style="color:var(--zv-cyan, #48C4D8);">{{ results.plan.oda_interest_rate ?? 0 }}%</strong> per year
              · Set the rate in the Cash Flow tab → Save &amp; Recalculate
            </p>
          </div>

          <!-- ODA Movement Table -->
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1600px':''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:260px;min-width:260px;text-transform:uppercase;letter-spacing:.05em;">
                    Item
                  </th>
                  <th v-for="col in displayCols" :key="col.key"
                    style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;
                           white-space:nowrap;min-width:110px;color:var(--fv-gold);">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in odaRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayCols.length"></td></tr>
                  <tr v-else
                    :style="`border-bottom:1px solid var(--fv-border);
                      ${row.isTotal ? 'background:var(--fv-bg);font-weight:700;' : ''}`">
                    <td style="padding:9px 20px;font-size:13px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal ? 'var(--fv-bg)' : 'var(--fv-bg-card)'};
                               color:${row.isTotal ? 'var(--fv-gold)' : 'var(--fv-text-muted)'};
                               font-size:${row.isTotal ? '13px' : '12px'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;white-space:nowrap;"
                      :style="`font-size:${row.isTotal ? '13px' : '12px'};
                               font-weight:${row.isTotal ? 700 : 400};
                               color:${row.isTotal ? 'var(--fv-gold)' : numColor(getODA(col.key, row.dataKey))};
                               background:${row.isTotal ? 'var(--fv-bg)' : 'var(--fv-bg-card)'};`">
                      {{ fmt(getODA(col.key, row.dataKey)) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>


        <!-- ══ RATIO ANALYSIS TAB ═════════════════════════════════════ -->
        <div v-show="activeTab==='ratios'" data-testid="ratios-panel"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">📐 Ratio Analysis</p>
            <p style="font-size:12px;color:var(--fv-blue);margin-top:2px;">
              Profitability · Liquidity · Activity · Leverage · {{ granularity }} view
              · hover a ratio name to see how it is worked out
            </p>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1700px':''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:260px;min-width:260px;text-transform:uppercase;letter-spacing:.05em;">
                    Ratio
                  </th>
                  <th v-for="col in ratioCols" :key="col.key"
                    style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;
                           white-space:nowrap;min-width:90px;color:var(--fv-gold);">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in ratioRows" :key="ri">
                  <tr v-if="row.group" style="background:var(--fv-bg);">
                    <td :colspan="1 + ratioCols.length"
                      style="padding:9px 20px;font-size:12px;font-weight:700;color:var(--fv-gold);
                             text-transform:uppercase;letter-spacing:.05em;">
                      {{ row.label }}
                    </td>
                  </tr>
                  <tr v-else style="border-bottom:1px solid var(--fv-border);">
                    <td :title="row.note"
                      style="padding:9px 20px;font-size:13px;position:sticky;left:0;z-index:5;
                             background:var(--fv-bg-card);color:var(--fv-text-primary);">
                      {{ row.label }}
                    </td>
                    <td v-for="col in ratioCols" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;white-space:nowrap;font-size:12px;"
                      :style="`color:${col.key==='annual' ? 'var(--fv-gold)' : 'var(--fv-text-primary)'};
                               font-weight:${col.key==='annual' ? 700 : 400};`">
                      {{ fmtRatio(ratioValue(row, col), row.unit) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

      </div><!-- /px-6 py-6 -->
    </div><!-- /min-h-screen -->
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ─────────────────────────────────────────────────────────────────
//  PROPS
// ─────────────────────────────────────────────────────────────────
const props = defineProps({
  company:  { type: Object, required: true },
  plan:     { type: Object, required: true },
  results:  { type: Object, required: true },
  planNav:  { type: Object, required: true },
  priorComparison: { type: Object, default: null },
})

// ─────────────────────────────────────────────────────────────────
//  STATE
// ─────────────────────────────────────────────────────────────────
const granularity    = ref('Monthly')
const activeTab      = ref('pl')
const expandAll      = ref(false)
const expandedGroups = ref({})
const saving         = ref(false)
const showPrior      = ref(true)

// ── Cash Policy Form ─────────────────────────────────────────────
// Initialised from results.plan which carries stored DB values
const cashPolicy = ref({
  oda_interest_rate:      props.results.plan.oda_interest_rate ?? 0,
  min_cash_balance:       [...(props.results.plan.min_cash_balance       ?? Array(12).fill(0))],
  extra_equity_injection: [...(props.results.plan.extra_equity_injection ?? Array(12).fill(0))],
})

// ── Save & Recalculate via Inertia (fixes Page Expired bug) ──────
function saveCashPolicy() {
  if (saving.value) return
  saving.value = true
  router.post(
    `/companies/${props.company.id}/plans/${props.plan.id}/results/cash-policy`,
    {
      oda_interest_rate:      cashPolicy.value.oda_interest_rate,
      min_cash_balance:       cashPolicy.value.min_cash_balance,
      extra_equity_injection: cashPolicy.value.extra_equity_injection,
    },
    {
      preserveScroll: true,
      onFinish: () => { saving.value = false },
    }
  )
}

// ── localPolicy — fully reactive 12-month policy engine ──────────
//
//  Recalculates instantly as the user types into min_cash_balance
//  or extra_equity_injection inputs. Does NOT depend on a server
//  round-trip — uses net_cash_before_policy from PHP (which never
//  changes without a full page reload) as its starting input.
//
//  Each month slot returns:
//    extra_cash_required  — MAX(0, min_required − net_before)
//    net_after            — net_before + extra_equity  (ODA fills gap)
//    cumulative           — running cash ending balance
//
const localPolicy = computed(() => {
  const cf           = props.results.cash_flow ?? {}
  const netBefore    = cf.net_cash_before_policy ?? Array(12).fill(0)
  const odaRate      = (Number(cashPolicy.value.oda_interest_rate) || 0) / 100 / 12
  const minCash      = cashPolicy.value.min_cash_balance
  const extraEquity  = cashPolicy.value.extra_equity_injection

  const result = []
  let runningCash = 0
  let runningODA  = cf.oda_opening?.[0] ?? 0   // carry opening ODA balance from PHP

  for (let m = 0; m < 12; m++) {
    const nb      = Number(netBefore[m]) || 0
    const minReq  = Number(minCash[m])   || 0
    const equity  = Number(extraEquity[m]) || 0

    // Step 2 — Extra Cash Injections Required
    // nb (net_cash_before_policy) already includes the prior month's carry from PHP.
    // In the Vue reactive engine we track runningCash separately for ODA settlement,
    // but nb is used as-is — do NOT add runningCash again.
    const extraCashRequired = Math.max(0, minReq - nb)

    // Step 3+4 — Net After Policy = nb + equity (nb already includes prior carry)
    let netAfter = nb + equity

    // Step 5 — ODA interest on opening balance
    const odaInterest = runningODA * odaRate

    // ODA funds remaining shortfall after equity injection
    if (netAfter < 0) {
      runningODA += Math.abs(netAfter)
      netAfter    = 0
    } else if (netAfter > 0 && runningODA > 0) {
      const settle = Math.min(netAfter - odaInterest, runningODA)
      if (settle > 0) {
        runningODA -= settle
        netAfter   -= settle
      }
    }

    runningCash = Math.max(netAfter, 0)
    runningODA  = Math.max(runningODA, 0)

    result.push({
      extra_cash_required: Math.round(extraCashRequired),
      net_after:           Math.round(netAfter),   // ending balance this month
      cumulative:          Math.round(runningCash),
    })
  }

  return result
})

// 3-dots repeat helpers
function repeatMinCash(idx) {
  const val = cashPolicy.value.min_cash_balance[idx]
  cashPolicy.value.min_cash_balance = cashPolicy.value.min_cash_balance.map((_, i) => i >= idx ? val : cashPolicy.value.min_cash_balance[i])
}
function repeatEquity(idx) {
  const val = cashPolicy.value.extra_equity_injection[idx]
  cashPolicy.value.extra_equity_injection = cashPolicy.value.extra_equity_injection.map((_, i) => i >= idx ? val : cashPolicy.value.extra_equity_injection[i])
}

// ─────────────────────────────────────────────────────────────────
//  TABS
// ─────────────────────────────────────────────────────────────────
const allTabs = [
  { key: 'pl',       label: '📊 P&L' },
  { key: 'cashflow', label: '💵 Cash Flow' },
  { key: 'balance',  label: '⚖️ Balance Sheet' },
  { key: 'oda',      label: '🏦 ODA Facility' },
  { key: 'ratios',   label: '📐 Ratio Analysis' },
]

const visibleTabs = computed(() => allTabs)

// ─────────────────────────────────────────────────────────────────
//  DISPLAY COLUMNS  (Monthly = 12 cols, Annual = 1 col)
// ─────────────────────────────────────────────────────────────────
const displayCols = computed(() => {
  if (granularity.value === 'Annual') {
    return [{ key: 'annual', label: 'Annual' }]
  }
  return props.results.month_labels.map((lbl, i) => ({
    key:   'm' + i,
    label: lbl,
    idx:   i,
  }))
})

// ─────────────────────────────────────────────────────────────────
//  RATIO ANALYSIS
// ─────────────────────────────────────────────────────────────────
// ── Last 12 months vs Plan ───────────────────────────────────────
const priorRows = computed(() => props.priorComparison?.rows ?? [])
const showPriorMonthly = computed(() =>
  props.priorComparison?.mode === 'monthly' && granularity.value === 'Monthly')
const priorMonthHeads = computed(() => props.results?.month_labels ?? Array.from({ length: 12 }, (_, i) => `M${i + 1}`))
const COST_KINDS = ['cost', 'below']
function fmtPrior(v) {
  if (v === null || v === undefined || Number.isNaN(Number(v))) return '—'
  const n = Number(v)
  if (n === 0) return '0'
  const s = Math.abs(n).toLocaleString('en-US', { maximumFractionDigits: 0 })
  return n < 0 ? `(${s})` : s
}
/** Green when the change helps profit (more income, less cost), red when it hurts. */
function priorColor(r) {
  if (!r.change) return 'var(--fv-text-muted)'
  const good = COST_KINDS.includes(r.kind) ? r.change < 0 : r.change > 0
  return good ? 'var(--zv-green, #4ade80)' : 'var(--zv-red, #f87171)'
}

const ratioCols = computed(() => {
  if (granularity.value === 'Annual') return [{ key: 'annual', label: 'Full Year' }]
  return [
    ...props.results.month_labels.map((lbl, i) => ({ key: 'm' + i, label: lbl, idx: i })),
    { key: 'annual', label: 'Full Year' },
  ]
})

const ratioRows = computed(() => {
  const rows = []
  for (const g of props.results.ratios?.groups ?? []) {
    rows.push({ group: true, label: g.label })
    for (const r of g.ratios) rows.push(r)
  }
  return rows
})

function ratioValue(row, col) {
  return col.key === 'annual' ? row.annual : (row.monthly ?? [])[col.idx]
}

function fmtRatio(v, unit) {
  if (v === null || v === undefined || Number.isNaN(Number(v))) return '—'
  const n = Number(v)
  if (unit === 'pct')    return n.toFixed(1) + '%'
  if (unit === 'x')      return n.toFixed(2) + 'x'
  if (unit === 'days')   return Math.round(n).toLocaleString('en-US')
  return fmt(n)
}

// ─────────────────────────────────────────────────────────────────
//  DATA ACCESSORS
// ─────────────────────────────────────────────────────────────────
function getPL(colKey, dataKey) {
  const pl = props.results.pl
  if (!dataKey || !pl) return 0
  const arr = pl[dataKey] ?? pl.annual?.[dataKey] ?? []
  return colKey === 'annual'
    ? (pl.annual?.[dataKey] ?? (Array.isArray(arr) ? arr.reduce((a, b) => a + b, 0) : arr))
    : (Array.isArray(arr) ? (arr[displayCols.value.find(c => c.key === colKey)?.idx ?? 0] ?? 0) : 0)
}

function getCash(colKey, dataKey) {
  const cc = props.results.cash_collections
  if (!dataKey || !cc) return 0
  const arr = cc[dataKey] ?? []
  return colKey === 'annual'
    ? (Array.isArray(arr) ? arr.reduce((a, b) => a + b, 0) : arr)
    : (arr[displayCols.value.find(c => c.key === colKey)?.idx ?? 0] ?? 0)
}

function getBS(colKey, dataKey) {
  const bs = props.results.balance_sheet
  if (!bs?.months) return 0
  if (colKey === 'annual') {
    // For BS — annual shows month 12 end value (balance sheet, not cumulative)
    const last = bs.months[11]
    return last?.[dataKey] ?? 0
  }
  const idx = displayCols.value.find(c => c.key === colKey)?.idx ?? 0
  return bs.months[idx]?.[dataKey] ?? 0
}

function getODA(colKey, dataKey) {
  const oda = props.results.oda
  if (!dataKey || !oda) return 0
  const arr = oda[dataKey] ?? []
  return colKey === 'annual'
    ? (Array.isArray(arr) ? arr.reduce((a, b) => a + b, 0) : arr)
    : (arr[displayCols.value.find(c => c.key === colKey)?.idx ?? 0] ?? 0)
}

function getBSBalanced(monthIdx) {
  return props.results.balance_sheet?.months?.[monthIdx]?.is_balanced ?? false
}

// getBSSubRow — reads a sub-row balance by label index from other_debtors_rows
// or other_creditors_rows inside each month's data.
// groupKey 'bs_other_debtors'  → reads month.other_debtors_rows[subIndex].balance
// groupKey 'bs_other_creditors' → reads month.other_creditors_rows[subIndex].balance
function getBSSubRow(col, groupKey, subIndex) {
  const bs = props.results.balance_sheet
  if (!bs?.months) return 0
  const rowsKey = groupKey === 'bs_other_debtors' ? 'other_debtors_rows' : 'other_creditors_rows'
  if (col.key === 'annual') {
    // Annual = December (last month) end balance
    return bs.months[11]?.[rowsKey]?.[subIndex]?.balance ?? 0
  }
  const idx = displayCols.value.find(c => c.key === col.key)?.idx ?? 0
  return bs.months[idx]?.[rowsKey]?.[subIndex]?.balance ?? 0
}

// ─────────────────────────────────────────────────────────────────
//  CASH FLOW ACCESSOR HELPERS
// ─────────────────────────────────────────────────────────────────

// getCF — handles rows with _monthly array, _dynamic function, or _anchorIdx
function getCF(col, row) {
  const cf = props.results.cash_flow
  if (!cf) return 0

  // Row with inline _monthly array (named entity rows)
  if (row._monthly) {
    return col.key === 'annual' ? (row._annual ?? 0) : (row._monthly[col.idx] ?? 0)
  }

  // Anchor rows use _anchorIdx to pick the right monthly array position
  // _anchorType: 'beginning' | 'ending' | 'net' | 'cumulative'
  if (row._anchorType) {
    const arr = cf[row.dataKey] ?? []
    if (col.key === 'annual') {
      if (row._anchorType === 'beginning')  return arr[0]  ?? 0
      if (row._anchorType === 'ending')     return arr[11] ?? 0
      if (row._anchorType === 'cumulative') return arr[11] ?? 0  // year-end cumulative
      return Array.isArray(arr) ? arr.reduce((a, b) => a + b, 0) : (arr ?? 0)
    }
    return arr[col.idx] ?? 0
  }

  return getCFKey(col, row.dataKey)
}

// getCFKey — reads a scalar key from cash_flow
function getCFKey(col, dataKey) {
  const cf = props.results.cash_flow
  if (!cf || !dataKey) return 0
  const arr = cf[dataKey]
  if (Array.isArray(arr)) {
    return col.key === 'annual'
      ? arr.reduce((a, b) => a + b, 0)
      : (arr[col.idx] ?? 0)
  }
  // annual scalar
  if (col.key === 'annual') return cf.annual?.[dataKey] ?? 0
  return 0
}

// cfTotalColor — inflows are teal, outflows are red, net is gold
function cfTotalColor(v, sign) {
  const n = Number(v)
  if (isNaN(n) || n === 0) return 'var(--fv-text-muted)'
  if (sign === 'net') return n >= 0 ? 'var(--fv-text-primary)' : 'var(--zv-red, #f87171)'
  if (sign === 'out') return 'var(--zv-red, #f87171)'
  return 'var(--fv-text-primary)'  // inflow default
}

// ─────────────────────────────────────────────────────────────────
//  P&L ROWS DEFINITION
//
//  Structure:
//    REVENUE
//      Service items (collapsible by customer, flat by service)
//      Net Revenue (total)
//    OTHER REVENUES
//      Each other revenue line
//      Total Other Revenue (Net)
//    Total Revenue
//    ────────────────────────────────────────────────────────────
//    COST OF SERVICE  ← collapsible group header
//      Manpower — each Cost of Service department  ← expenseDetail rows
//      Expenses — each cost_of_service item        ← expenseDetail rows
//      Direct Customer Expenses                    ← expenseDetail rows
//    Total Cost of Service
//    GROSS PROFIT
//    ────────────────────────────────────────────────────────────
//    SALES & MARKETING EXPENSES  ← collapsible group header
//      Manpower — each Sales & Marketing department
//      Expenses — each sales_marketing item
//    Total Sales & Marketing
//    ────────────────────────────────────────────────────────────
//    ADMIN & GENERAL EXPENSES  ← collapsible group header
//      Manpower — each Admin & General department
//      Expenses — each admin_general item
//    Total Admin & General
//    ────────────────────────────────────────────────────────────
//    EBITDA
//    Depreciation
//    EBIT
//    FA Loan Interest
//    Earnings Before Tax (EBT)
//    Corporate Income Tax (X%)
//    Net Income (After Tax)
// ─────────────────────────────────────────────────────────────────
const plRows = computed(() => {
  const rows  = []
  const basis = props.plan.plan_basis
  const pl    = props.results.pl ?? {}
  const mp    = props.results.manpower ?? {}
  const exp   = props.results.expenses ?? {}

  // ── REVENUE SECTION ────────────────────────────────────────────
  rows.push({ section: true, label: 'Revenue' })

  const tree = props.results.revenue?.revenue_tree ?? []

  if (basis === 'by_customer') {
    tree.forEach(svc => {
      const gKey = 'svc_' + svc.id
      rows.push({
        groupHeader: true,
        isRevenue:   true,          // revenue is never red: it uses --fv-revenue-fig (cyan)
        groupKey:    gKey,
        label:       svc.name,
        _monthly:    svc.monthly,
        _annual:     svc.annual,
      })
      svc.customers.forEach(cust => {
        rows.push({
          detail:   true,
          groupKey: gKey,
          label:    cust.name,
          _monthly: cust.monthly,
          _annual:  cust.annual,
        })
      })
    })
  } else {
    // By service — flat
    tree.forEach(svc => {
      rows.push({ label: svc.name, _monthly: svc.monthly, _annual: svc.annual })
    })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Net Revenue', dataKey: 'net_revenue', isTotal: true, alwaysGold: true })

  // ── OTHER REVENUES ─────────────────────────────────────────────
  const otherRevLines = props.results.other_rev?.lines ?? []
  if (otherRevLines.length > 0) {
    rows.push({ spacer: true })
    rows.push({ section: true, label: 'Other Revenues' })
    otherRevLines.forEach(line => {
      rows.push({ label: line.name, _monthly: line.monthly, _annual: line.annual })
    })
    rows.push({ label: 'Total Other Revenue (Net)', dataKey: 'other_rev_net', isSubtotal: true })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Total Revenue', dataKey: 'total_revenue', isTotal: true, alwaysGold: true })
  rows.push({ spacer: true })

  // ── COST OF SERVICE ────────────────────────────────────────────
  const cosKey = 'sec_cos'
  rows.push({
    groupHeader: true,
    groupKey:    cosKey,
    label:       'Cost of Service',
    _monthly:    pl.cost_of_service ?? Array(12).fill(0),
    _annual:     pl.annual?.cost_of_service ?? 0,
  })

  // COS Manpower — one row per department with cost_center = cost_of_service
  const cosDepts = (mp.department_lines ?? []).filter(d => d.cost_center === 'cost_of_service')
  cosDepts.forEach(dept => {
    rows.push({
      expenseDetail: true,
      groupKey:      cosKey,
      label:         '👥 ' + dept.name,
      _monthly:      dept.gross,
      _annual:       dept.annual_gross,
    })
  })

  // COS Expenses — each item whose category.cost_center = cost_of_service
  const cosExpLines = (exp.expense_lines ?? []).filter(e => e.cost_center === 'cost_of_service')
  cosExpLines.forEach(line => {
    rows.push({
      expenseDetail: true,
      groupKey:      cosKey,
      label:         line.label,
      _monthly:      line.monthly,
      _annual:       line.annual,
    })
  })

  // Direct Customer Expenses — always COS
  const directLines = (exp.direct_expenses?.lines ?? [])
  if (directLines.length > 0) {
    directLines.forEach(line => {
      rows.push({
        expenseDetail: true,
        groupKey:      cosKey,
        label:         '📋 ' + line.customer_name + ' — ' + line.expense_name,
        _monthly:      line.monthly,
        _annual:       line.annual,
      })
    })
  } else if ((exp.direct_expenses?.annual ?? 0) > 0) {
    rows.push({
      expenseDetail: true,
      groupKey:      cosKey,
      label:         'Direct Customer Expenses',
      _monthly:      exp.direct_expenses?.monthly ?? Array(12).fill(0),
      _annual:       exp.direct_expenses?.annual ?? 0,
    })
  }

  // Other Revenue Costs — always COS (cost of producing the other revenue)
  const otherRevCostLines = props.results.other_rev?.lines ?? []
  const hasOtherRevCosts  = otherRevCostLines.some(l => (l.costs ?? []).some(v => v > 0) || (l._annual_costs ?? 0) > 0)
  if (hasOtherRevCosts || (props.results.pl?.annual?.other_rev_costs ?? 0) > 0) {
    otherRevCostLines.forEach(line => {
      const costMonthly = line.costs ?? Array(12).fill(0)
      const costAnnual  = costMonthly.reduce((a, b) => a + b, 0)
      if (costAnnual > 0) {
        rows.push({
          expenseDetail: true,
          groupKey:      cosKey,
          label:         '📦 ' + line.name + ' — Costs',
          _monthly:      costMonthly,
          _annual:       costAnnual,
        })
      }
    })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Total Cost of Service', dataKey: 'cost_of_service', isSubtotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'GROSS PROFIT',          dataKey: 'gross_profit', isTotal: true })
  rows.push({ spacer: true })

  // ── SALES & MARKETING EXPENSES ─────────────────────────────────
  const salesKey = 'sec_sales'
  rows.push({
    groupHeader: true,
    groupKey:    salesKey,
    label:       'Sales & Marketing Expenses',
    _monthly:    pl.total_sales ?? Array(12).fill(0),
    _annual:     pl.annual?.sales_expenses ?? 0,
  })

  const salesDepts = (mp.department_lines ?? []).filter(d => d.cost_center === 'sales_marketing')
  salesDepts.forEach(dept => {
    rows.push({
      expenseDetail: true,
      groupKey:      salesKey,
      label:         '👥 ' + dept.name,
      _monthly:      dept.gross,
      _annual:       dept.annual_gross,
    })
  })

  const salesExpLines = (exp.expense_lines ?? []).filter(e => e.cost_center === 'sales_marketing')
  salesExpLines.forEach(line => {
    rows.push({
      expenseDetail: true,
      groupKey:      salesKey,
      label:         line.label,
      _monthly:      line.monthly,
      _annual:       line.annual,
    })
  })

  rows.push({ spacer: true })

  // ── ADMIN & GENERAL EXPENSES ───────────────────────────────────
  const adminKey = 'sec_admin'
  rows.push({
    groupHeader: true,
    groupKey:    adminKey,
    label:       'Admin & General Expenses',
    _monthly:    pl.total_admin ?? Array(12).fill(0),
    _annual:     pl.annual?.admin_expenses ?? 0,
  })

  const adminDepts = (mp.department_lines ?? []).filter(d => d.cost_center === 'admin_general')
  adminDepts.forEach(dept => {
    rows.push({
      expenseDetail: true,
      groupKey:      adminKey,
      label:         '👥 ' + dept.name,
      _monthly:      dept.gross,
      _annual:       dept.annual_gross,
    })
  })

  const adminExpLines = (exp.expense_lines ?? []).filter(e => e.cost_center === 'admin_general')
  adminExpLines.forEach(line => {
    rows.push({
      expenseDetail: true,
      groupKey:      adminKey,
      label:         line.label,
      _monthly:      line.monthly,
      _annual:       line.annual,
    })
  })

  rows.push({ spacer: true })

  // ── EMPLOYEE BONUS ─────────────────────────────────────────────
  const bonusAnnual = (pl.employee_bonus ?? Array(12).fill(0)).reduce((a, b) => a + b, 0)
  if (bonusAnnual > 0) {
    const bonusKey = 'sec_bonus'
    rows.push({
      groupHeader: true,
      groupKey:    bonusKey,
      label:       'Employee Bonus',
      _monthly:    pl.employee_bonus ?? Array(12).fill(0),
      _annual:     pl.annual?.employee_bonus ?? 0,
    })
    const bonusLines = pl.bonus_lines ?? []
    bonusLines.forEach(line => {
      rows.push({
        expenseDetail: true,
        groupKey:      bonusKey,
        label:         '🏆 ' + line.label,
        _monthly:      line.monthly,
        _annual:       line.annual,
      })
    })
    rows.push({ spacer: true })
  }

  // ── BELOW-THE-LINE ─────────────────────────────────────────────
  rows.push({ label: 'EBITDA',       dataKey: 'ebitda',       isTotal: true })
  rows.push({ spacer: true })

  // Depreciation & Amortization
  rows.push({ label: 'Depreciation (Fixed Assets)',  dataKey: 'depreciation' })

  // ROU Amortization — only show if any value exists
  const rouAmortAnnual = (pl.rou_amortization ?? Array(12).fill(0)).reduce((a, b) => a + b, 0)
  if (rouAmortAnnual > 0) {
    rows.push({ label: 'ROU Asset Amortization (IFRS 16)', dataKey: 'rou_amortization' })
  }

  rows.push({ label: 'EBIT',         dataKey: 'ebit',         isTotal: true })
  rows.push({ spacer: true })

  // Other Income section — LT Investment Dividends / (Loss)
  const ltDivAnnual = (pl.lt_dividends ?? Array(12).fill(0)).reduce((a, b) => a + b, 0)
  if (ltDivAnnual !== 0) {
    rows.push({ section: true, label: 'Other Income' })
    rows.push({
      label:    ltDivAnnual >= 0
                  ? 'Dividends from Long-Term Investments'
                  : 'Loss from Long-Term Investments',
      dataKey: 'lt_dividends',
    })
    rows.push({ spacer: true })
  }

  // Finance Costs
  rows.push({ section: true, label: 'Finance Costs' })
  rows.push({ label: 'FA Loan Interest',     dataKey: 'fa_loan_interest' })
  rows.push({
    label:    'ODA Interest Expense',
    _monthly: (props.results.oda?.oda_interest ?? Array(12).fill(0)),
    _annual:  (props.results.oda?.oda_interest ?? Array(12).fill(0)).reduce((a, b) => a + b, 0),
  })

  // Lease Interest — only show if any value exists
  const leaseIntAnnual = (pl.lease_interest ?? Array(12).fill(0)).reduce((a, b) => a + b, 0)
  if (leaseIntAnnual > 0) {
    rows.push({ label: 'Lease Interest Expense (IFRS 16)', dataKey: 'lease_interest' })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Earnings Before Tax (EBT)',                    dataKey: 'ebt',        isTotal: true })
  rows.push({ label: `Corporate Income Tax (${props.plan.corporate_tax_rate}%)`, dataKey: 'income_tax', isTax: true })
  rows.push({ label: 'Net Income (After Tax)',                        dataKey: 'net_income', isTotal: true })

  return rows
})

// ─────────────────────────────────────────────────────────────────
//  CASH FLOW ROWS
//  Builds the full Direct Cash Flow Statement dynamically.
//  Dynamic rows (collection_rows, other_debtor_rows, expense_detail_rows,
//  other_creditor_rows) are expanded inline from the cash_flow data.
// ─────────────────────────────────────────────────────────────────
const cashFlowRows = computed(() => {
  const cf = props.results.cash_flow ?? {}
  const rows = []

  // ── BEGINNING CASH ───────────────────────────────────────────
  rows.push({
    label: 'Beginning Cash & Banks',
    isAnchor: true,
    _anchorType: 'beginning',
    dataKey: 'beginning_cash',
  })

  rows.push({ spacer: true })

  // ══════════════════════════════════════════════════════════════
  //  CASH INFLOWS
  // ══════════════════════════════════════════════════════════════
  rows.push({ section: true, label: '▲  Cash Inflows' })

  // Service collections — one row per entity (customer or service item)
  const collectionRows = cf.collection_rows ?? []
  if (collectionRows.length > 0) {
    rows.push({ label: 'Collections from Services', isSubHeader: true })
    collectionRows.forEach(r => {
      rows.push({
        label:    r.label,
        _monthly: r.monthly,
        _annual:  r.annual,
        indent:   true,
      })
    })

  }

  // AR from Opening Balance
  rows.push({
    label:   'AR Collection — Opening Balance',
    dataKey: 'ob_ar_collected',
    indent:  true,
  })

  // Notes Receivable from OB
  if ((cf.annual?.nr_collected ?? 0) > 0) {
    rows.push({
      label:   'Notes Receivable — Opening Balance',
      dataKey: 'nr_collected',
      indent:  true,
    })
  }

  // Other Debtors — one row each
  const debtorRows = cf.other_debtor_rows ?? []
  debtorRows.forEach(r => {
    rows.push({
      label:    r.label + ' (Other Debtor)',
      _monthly: r.monthly,
      _annual:  r.annual,
      indent:   true,
    })
  })

  // Other Revenue Cash
  if ((cf.annual?.other_rev_cash ?? 0) > 0) {
    rows.push({
      label:   'Other Revenue Cash Collected',
      dataKey: 'other_rev_cash',
      indent:  false,
    })
  }

  // LT Investment Dividends Received — NEW
  if ((cf.annual?.lt_dividends_received ?? 0) !== 0) {
    rows.push({
      label:   'Dividends from Long-Term Investments',
      dataKey: 'lt_dividends_received',
      indent:  false,
    })
  }

  // LT Investment Settlement Proceeds — NEW
  if ((cf.annual?.lt_settlement_received ?? 0) > 0) {
    rows.push({
      label:   'Proceeds from LT Investment Settlement',
      dataKey: 'lt_settlement_received',
      indent:  false,
    })
  }

  // Other Long-Term Assets settled (opening-balance deposits etc. converted to cash)
  if ((cf.annual?.ob_other_lt_assets_collected ?? 0) > 0) {
    rows.push({
      label:   'Other Long-Term Assets Settled',
      dataKey: 'ob_other_lt_assets_collected',
      indent:  false,
    })
  }

  // Loan Withdrawal — Fixed Assets (bank draws debt portion at purchase)
  if ((cf.annual?.fa_loan_drawn ?? 0) > 0) {
    rows.push({
      label:   'Loan Withdrawal — Fixed Assets',
      dataKey: 'fa_loan_drawn',
      indent:  false,
    })
  }

  // Equity FA Injection (owner equity used to fund asset purchase)
  if ((cf.annual?.equity_fa_injection ?? 0) > 0) {
    rows.push({
      label:   'Equity Injection — Fixed Assets',
      dataKey: 'equity_fa_injection',
      indent:  false,
    })
  }

  // ODA Drawdown
  if ((cf.annual?.oda_drawdown ?? 0) > 0) {
    rows.push({
      label:   'ODA / Overdraft Drawdown',
      dataKey: 'oda_drawdown',
      indent:  false,
    })
  }

  // Extra Equity Injection
  if ((cf.annual?.extra_injection ?? 0) > 0) {
    rows.push({
      label:   'Extra Equity Injection',
      dataKey: 'extra_injection',
      indent:  false,
    })
  }

  rows.push({ spacer: true })
  rows.push({
    label:   'Total Cash Inflows',
    dataKey: 'total_inflow',
    isTotal: true,
    sign:    'in',
  })

  rows.push({ spacer: true })

  // ══════════════════════════════════════════════════════════════
  //  CASH OUTFLOWS
  // ══════════════════════════════════════════════════════════════
  rows.push({ section: true, label: '▼  Cash Outflows' })

  // Net Salary
  rows.push({
    label:     'Net Salary Payment',
    dataKey:   'net_salary_paid',
    isOutflow: true,
    indent:    false,
  })

  // Expense lines — each named row shown directly (no redundant group header)
  const expenseLines = cf.expense_detail_rows ?? []
  if (expenseLines.length > 0) {
    expenseLines.forEach(r => {
      rows.push({
        label:     r.label,
        _monthly:  r.monthly,
        _annual:   r.annual,
        isOutflow: true,
        indent:    false,
      })
    })
  } else {
    rows.push({
      label:     'Operating Expenses Paid',
      dataKey:   'expenses_total_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // Employee Bonus Payment — show only if any bonus was paid
  const bonusCashAnnual = (cf.bonus_payment_cash ?? []).reduce((a, b) => a + b, 0)
  if (bonusCashAnnual > 0) {
    rows.push({
      label:     'Employee Bonus Payment',
      _monthly:  cf.bonus_payment_cash,
      _annual:   bonusCashAnnual,
      isOutflow: true,
      indent:    false,
    })
  }

  // Other Revenue Cost Payments — one row per other revenue shown directly (no group header)
  const otherRevCostDetailRows = cf.other_rev_cost_detail_rows ?? []
  if (otherRevCostDetailRows.length > 0) {
    otherRevCostDetailRows.forEach(r => {
      rows.push({
        label:     r.label,
        _monthly:  r.monthly,
        _annual:   r.annual,
        isOutflow: true,
        indent:    false,
      })
    })
  } else if ((cf.annual?.other_rev_cost_paid ?? 0) > 0) {
    rows.push({
      label:     'Other Revenue Cost Payments',
      dataKey:   'other_rev_cost_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // Salary Taxes
  if ((cf.annual?.salary_tax_paid ?? 0) > 0) {
    rows.push({
      label:     'Salary Taxes Payment',
      dataKey:   'salary_tax_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // Social Insurance
  if ((cf.annual?.social_ins_paid ?? 0) > 0) {
    rows.push({
      label:     'Social Insurance Payment',
      dataKey:   'social_ins_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // VAT Payment
  if ((cf.annual?.vat_paid ?? 0) > 0) {
    rows.push({
      label:     'VAT Payment (Prior Month)',
      dataKey:   'vat_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // Corporate Tax
  rows.push({
    label:     'Corporate Tax Payment (April Next Year)',
    dataKey:   'corporate_tax_paid',
    isOutflow: true,
    indent:    false,
  })

  // Fixed Assets — Full Supplier Payment (equity + loan draw at purchase)
  if ((cf.annual?.fa_supplier_payment ?? 0) > 0) {
    rows.push({
      label:     'Fixed Assets — Supplier Payment',
      dataKey:   'fa_supplier_payment',
      isOutflow: true,
      indent:    false,
    })
  }

  // FA Loan Principal
  if ((cf.annual?.fa_loan_principal ?? 0) > 0) {
    rows.push({
      label:     'FA Loan — Principal Installment',
      dataKey:   'fa_loan_principal',
      isOutflow: true,
      indent:    true,
    })
  }

  // FA Loan Interest
  if ((cf.annual?.fa_loan_interest ?? 0) > 0) {
    rows.push({
      label:     'FA Loan — Interest Payment',
      dataKey:   'fa_loan_interest',
      isOutflow: true,
      indent:    true,
    })
  }

  // ODA Settlement
  if ((cf.annual?.oda_settlement ?? 0) > 0) {
    rows.push({
      label:     'ODA Settlement',
      dataKey:   'oda_settlement',
      isOutflow: true,
      indent:    false,
    })
  }

  // ODA Interest
  if ((cf.annual?.oda_interest ?? 0) > 0) {
    rows.push({
      label:     'ODA Interest Payment',
      dataKey:   'oda_interest',
      isOutflow: true,
      indent:    true,
    })
  }

  // AP from OB
  if ((cf.annual?.ap_paid ?? 0) > 0) {
    rows.push({
      label:     'Accounts Payable — Opening Balance',
      dataKey:   'ap_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // Notes Payable from OB
  if ((cf.annual?.np_paid ?? 0) > 0) {
    rows.push({
      label:     'Notes Payable — Opening Balance',
      dataKey:   'np_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // Lease Rent Payments (IFRS 16) — renamed from lease_paid to lease_rent_paid
  if ((cf.annual?.lease_rent_paid ?? cf.annual?.lease_paid ?? 0) > 0) {
    rows.push({
      label:     'Lease Rent Payments (IFRS 16)',
      dataKey:   'lease_rent_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // Other Creditors — one row each
  const creditorRows = cf.other_creditor_rows ?? []
  creditorRows.forEach(r => {
    rows.push({
      label:     r.label + ' (Creditor)',
      _monthly:  r.monthly,
      _annual:   r.annual,
      isOutflow: true,
      indent:    true,
    })
  })

  // OB Loan Installments
  if ((cf.annual?.ob_loans_paid ?? 0) > 0) {
    rows.push({
      label:     'Loan Installment — Opening Balance',
      dataKey:   'ob_loans_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  // OB Other LT Liabilities
  if ((cf.annual?.ob_other_lt_paid ?? 0) > 0) {
    rows.push({
      label:     'Other LT Liabilities — Opening Balance',
      dataKey:   'ob_other_lt_paid',
      isOutflow: true,
      indent:    false,
    })
  }

  rows.push({ spacer: true })
  rows.push({
    label:   'Total Cash Outflows',
    dataKey: 'total_outflow',
    isTotal: true,
    sign:    'out',
  })

  rows.push({ spacer: true })

  // ── NET MOVEMENT ──────────────────────────────────────────────
  rows.push({
    label:    'Net Cash Movement',
    dataKey:  'net_movement',
    isTotal:  true,
    sign:     'net',
  })

  rows.push({ spacer: true })

  // ══════════════════════════════════════════════════════════════
  //  MINIMUM CASH BALANCE POLICY SECTION
  //  Rendered as a special isPolicy block — inputs live in the
  //  Cash Flow tab header form, not in the table rows.
  //  These rows are READ-ONLY display rows fed from PHP arrays.
  // ══════════════════════════════════════════════════════════════
  rows.push({ section: true, label: 'MINIMUM CASH BALANCE POLICY' })

  rows.push({
    label:    'Net Cash Before Minimum Cash Balance Policy',
    dataKey:  'net_cash_before_policy',
    isTotal:  true,
    sign:     'net',
  })

  rows.push({
    label:          'Minimum Cash Balance Required',
    dataKey:        'min_cash_required',
    isPolicyInput:  true,
    inputKey:       'min_cash_balance',
    onRepeat:       'repeatMinCash',
    indent:         false,
  })

  rows.push({
    label:     'Extra Cash Injections Required',
    dataKey:   'extra_cash_injections_required',
    isComputed: true,
    indent:    false,
  })

  rows.push({
    label:         'Extra Equity Injection',
    dataKey:       'extra_equity_injection',
    isPolicyInput: true,
    inputKey:      'extra_equity_injection',
    onRepeat:      'repeatEquity',
    indent:        false,
  })

  rows.push({
    label:      'Net Cash After Minimum Cash Balance Policy',
    dataKey:    'net_cash_after_policy',
    isTotal:    true,
    sign:       'net',
    isLocalPol: true,   // read from localPolicy, not PHP cash_flow
    localKey:   'net_after',
  })

  // rows.push({ spacer: true })

  // rows.push({
  //   label:       'Cumulative Cash Balance (Ending)',
  //   isAnchor:    true,
  //   _anchorType: 'cumulative',
  //   dataKey:     'cumulative_cash',
  //   isLocalPol:  true,  // read from localPolicy, not PHP cash_flow
  //   localKey:    'cumulative',
  // })

  return rows
})

// ─────────────────────────────────────────────────────────────────
//  BALANCE SHEET ROWS
// ─────────────────────────────────────────────────────────────────
const bsRows = computed(() => {
  const bs = props.results.balance_sheet
  const months = bs?.months ?? []

  // ── Build dynamic sub-rows for Other Debtors ─────────────────────
  // We look at all months to collect the union of all debtor labels,
  // then show each as a collapsible sub-row under the group header.
  const debtorLabels = []
  months.forEach(m => {
    (m.other_debtors_rows ?? []).forEach(r => {
      if (!debtorLabels.includes(r.label)) debtorLabels.push(r.label)
    })
  })

  // ── Build dynamic sub-rows for Other Creditors ───────────────────
  const creditorLabels = []
  months.forEach(m => {
    (m.other_creditors_rows ?? []).forEach(r => {
      if (!creditorLabels.includes(r.label)) creditorLabels.push(r.label)
    })
  })

  const rows = []

  // ── ASSETS ───────────────────────────────────────────────────────
  rows.push({ section: true, label: 'Non-Current Assets' })
  rows.push({ label: 'Net Fixed Assets',                    dataKey: 'net_fixed_assets' })

  // LT Investments — only show if any balance exists
  if (months.some(m => (m.lt_investments ?? 0) > 0)) {
    rows.push({ label: 'Long-Term Investments',             dataKey: 'lt_investments' })
  }

  // ROU Assets — only show if any balance exists
  if (months.some(m => (m.rou_assets ?? 0) > 0)) {
    rows.push({ label: 'Right-of-Use Assets (IFRS 16)',    dataKey: 'rou_assets' })
  }

  // Other LT Assets — only show if any balance exists
  if (months.some(m => (m.other_lt_assets ?? 0) > 0) ||
      (props.results.balance_sheet?.opening_balance?.other_lt_assets ?? 0) > 0) {
    rows.push({ label: 'Other Long-Term Assets',            dataKey: 'other_lt_assets' })
  }

  rows.push({ section: true, label: 'Current Assets' })
  rows.push({ label: 'Accounts Receivable (Gross)',         dataKey: 'accounts_receivable' })

  // Notes Receivable — only show if opening balance had any
  if (months.some(m => (m.notes_receivable ?? 0) > 0) ||
      (props.results.balance_sheet?.opening_balance?.notes_receivable ?? 0) > 0) {
    rows.push({ label: 'Notes Receivable',                  dataKey: 'notes_receivable' })
  }

  rows.push({ label: 'WHT Receivable (Tax Prepaid)',        dataKey: 'wht_receivable' })

  // Other Debtors group (expandable) — only show if any balance exists
  const hasDebtors = debtorLabels.length > 0 ||
    months.some(m => (m.other_debtors_total ?? 0) > 0)
  if (hasDebtors) {
    rows.push({
      label:        'Other Debtors',
      dataKey:      'other_debtors_total',
      isExpandable: true,
      groupKey:     'bs_other_debtors',
    })
    debtorLabels.forEach((label, idx) => {
      rows.push({
        isBSSub:   true,
        groupKey:  'bs_other_debtors',
        subIndex:  idx,
        label,
        _rowsKey:  'other_debtors_rows',
      })
    })
  }

  rows.push({ label: 'Cash & Bank',                        dataKey: 'cash_bank' })
  rows.push({ label: 'Total Assets',                       dataKey: 'total_assets', isTotal: true })
  rows.push({ spacer: true })

  // ── LIABILITIES ──────────────────────────────────────────────────
  rows.push({ section: true, label: 'Non-Current Liabilities' })
  rows.push({ label: 'FA Bank Loan',                        dataKey: 'fa_loan_balance' })

  // Lease Rent Liability (IFRS 16) — only show if any balance exists
  if (months.some(m => (m.lease_liability ?? 0) > 0)) {
    rows.push({ label: 'Lease Rent Liability (IFRS 16)',    dataKey: 'lease_liability' })
  }

  rows.push({ label: 'Other LT Liabilities',               dataKey: 'other_lt_liabilities' })

  rows.push({ section: true, label: 'Current Liabilities' })
  rows.push({ label: 'ODA Balance',                        dataKey: 'oda_balance' })
  rows.push({ label: 'Deferred Revenue',                   dataKey: 'deferred_revenue' })
  rows.push({ label: 'Accounts Payable',                   dataKey: 'accounts_payable' })

  // Notes Payable — only show if opening balance had any
  if (months.some(m => (m.notes_payable ?? 0) > 0) ||
      (props.results.balance_sheet?.opening_balance?.notes_payable ?? 0) > 0) {
    rows.push({ label: 'Notes Payable',                    dataKey: 'notes_payable' })
  }

  rows.push({ label: 'VAT Payable',                        dataKey: 'vat_payable' })
  rows.push({ label: 'Salary Taxes Payable',               dataKey: 'salary_tax_payable' })
  rows.push({ label: 'Social Insurance Payable',           dataKey: 'social_ins_payable' })
  rows.push({ label: 'Corporate Tax Payable',              dataKey: 'corp_tax_payable' })

  // Other Creditors group (expandable) — only show if any balance exists
  const hasCreditors = creditorLabels.length > 0 ||
    months.some(m => (m.other_creditors_total ?? 0) > 0)
  if (hasCreditors) {
    rows.push({
      label:        'Other Creditors',
      dataKey:      'other_creditors_total',
      isExpandable: true,
      groupKey:     'bs_other_creditors',
    })
    creditorLabels.forEach((label, idx) => {
      rows.push({
        isBSSub:  true,
        groupKey: 'bs_other_creditors',
        subIndex: idx,
        label,
        _rowsKey: 'other_creditors_rows',
      })
    })
  }

  rows.push({ label: 'Total Liabilities', dataKey: 'total_liabilities', isTotal: true })
  rows.push({ spacer: true })

  // ── EQUITY ───────────────────────────────────────────────────────
  rows.push({ section: true, label: 'Equity' })
  rows.push({ label: 'Opening Equity',         dataKey: 'opening_equity' })
  rows.push({ label: 'Extra Equity Injection', dataKey: 'extra_equity_injection' })
  rows.push({ label: 'Retained Earnings',      dataKey: 'retained_earnings' })
  rows.push({ label: 'Profit of the Period',   dataKey: 'profit_of_period' })
  rows.push({ label: 'Total Equity',           dataKey: 'total_equity', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'Total Liabilities + Equity', dataKey: 'total_liabilities_equity', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'Balance Check', isCheck: true })

  return rows
})

// ─────────────────────────────────────────────────────────────────
//  ODA ROWS
// ─────────────────────────────────────────────────────────────────
const odaRows = computed(() => [
  { label: 'ODA Opening Balance',   dataKey: 'oda_opening'    },
  { label: 'ODA Drawdown',         dataKey: 'oda_drawdown'   },
  { label: 'ODA Settlement',       dataKey: 'oda_settlement' },
  { label: 'ODA Interest Expense', dataKey: 'oda_interest'   },
  { spacer: true },
  { label: 'ODA Ending Balance',   dataKey: 'oda_balance',   isTotal: true },
  { spacer: true },
  { label: 'Ending Cash Balance',  dataKey: 'ending_cash',   isTotal: true },
])

// ─────────────────────────────────────────────────────────────────
//  GROUP TOGGLE
// ─────────────────────────────────────────────────────────────────
function toggleGroup(key) {
  expandedGroups.value[key] = !expandedGroups.value[key]
}

// ─────────────────────────────────────────────────────────────────
//  FORMATTING
// ─────────────────────────────────────────────────────────────────
function fmt(v) {
  if (v === null || v === undefined || v === '') return '—'
  const n = Number(v)
  if (isNaN(n)) return '—'
  if (n === 0) return '0'
  const abs = Math.abs(n)
  const str = abs.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
  return n < 0 ? `(${str})` : str
}

function numColor(v) {
  const n = Number(v)
  if (isNaN(n) || n === 0) return 'var(--fv-text-muted)'
  return n > 0 ? 'var(--fv-text-primary)' : 'var(--zv-red, #f87171)'
}

function totalColor(v, row) {
  if (row.alwaysGold) return 'var(--fv-gold)'
  const n = Number(v)
  if (isNaN(n) || n === 0) return 'var(--fv-text-muted)'
  return n > 0 ? 'var(--fv-gold)' : 'var(--zv-red, #f87171)'
}

// ─────────────────────────────────────────────────────────────────
//  KPI CARD HELPERS
// ─────────────────────────────────────────────────────────────────
function kpiTopColor(kpi) {
  if (kpi.color === 'gold')  return 'var(--fv-gold)'
  if (kpi.color === 'teal')  return 'var(--fv-text-cyan)'
  if (kpi.color === 'red')   return 'var(--zv-red, #f87171)'
  return 'var(--fv-border)'
}

function kpiValueColor(kpi) {
  if (kpi.color === 'gold') return 'var(--fv-gold)'
  if (kpi.color === 'red')  return 'var(--zv-red, #f87171)'
  return 'var(--fv-text-cyan)'
}

function kpiBarColor(kpi, v) {
  if (kpi.color === 'gold') return 'var(--fv-gold)'
  if (kpi.color === 'red' || Number(v) < 0) return 'var(--zv-red, #f87171)'
  return 'var(--fv-text-cyan)'
}

function sparkHeight(v, arr) {
  const max = Math.max(...arr.map(Math.abs), 1)
  return Math.max(4, Math.round((Math.abs(Number(v)) / max) * 100))
}
</script>