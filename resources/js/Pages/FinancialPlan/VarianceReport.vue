<template>
  <Head :title="`Variance Report — ${plan.name}`" />
  <AuthenticatedLayout>

    <PlanNav v-bind="planNav" />

    <div style="min-height:100vh;background:var(--fv-bg);color:var(--fv-text-primary);">

      <!-- ══ HEADER ══════════════════════════════════════════════════════════ -->
      <div style="background:var(--fv-bg-header);border-bottom:1px solid var(--fv-border);">
        <div class="max-w-full mx-auto px-6 py-5">

          <a :href="`/companies/${company.id}/plans/${plan.id}/results`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;
                   color:var(--fv-text-muted);text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='var(--fv-text-primary)'"
            onmouseout="this.style.color='var(--fv-text-muted)'">
            ← Financial Results
          </a>

          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
            <div>
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <h1 style="font-size:22px;font-weight:700;color:var(--fv-text-primary);">
                  📉 Variance Report
                </h1>
                <span style="font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;
                             background:var(--fv-gold-dim);color:var(--fv-gold);border:1px solid var(--fv-gold-border);">
                  Master Plan vs Actuals
                </span>
              </div>
              <p style="color:var(--fv-text-muted);font-size:13px;margin-top:4px;">
                {{ company.name }} · {{ plan.name }} · {{ plan.study_currency }}
              </p>
              <p style="font-size:12px;margin-top:2px;">
                <span style="color:var(--fv-text-cyan);font-weight:600;">Blue = actual ahead of plan</span> &nbsp;·&nbsp;
                <span style="color:var(--zv-red, #f87171);font-weight:600;">Red = below plan</span> &nbsp;·&nbsp;
                <span style="color:var(--fv-gold);font-weight:600;">Gold = totals</span> &nbsp;·&nbsp;
                <span style="color:var(--fv-text-muted);">✎ = add note & action</span>
              </p>
            </div>

            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <!-- Monthly / Accumulated / Annual toggle -->
              <div style="display:flex;background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:8px;overflow:hidden;">
                <button v-for="g in ['Monthly','Accumulated','Annual']" :key="g"
                  @click="granularity = g"
                  :style="`padding:7px 18px;font-size:12px;font-weight:600;border:none;cursor:pointer;transition:all .15s;
                    background:${granularity===g?'var(--fv-blue)':'transparent'};
                    color:${granularity===g?'#fff':'var(--fv-text-muted)'};`">
                  {{ g }}
                </button>
              </div>
              <a :href="`/companies/${company.id}/plans/${plan.master_plan_id ?? plan.id}/actuals`"
                style="display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:8px;
                       background:var(--fv-blue);color:#fff;font-size:13px;font-weight:600;text-decoration:none;">
                ✏️ Enter / Update Actuals
              </a>
            </div>
          </div>
        </div>
      </div>

      <div class="max-w-full px-6 py-6">

        <!-- ══ SUMMARY KPI CARDS ════════════════════════════════════════════ -->
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-bottom:24px;">

          <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;
                      padding:14px;border-top:3px solid var(--fv-gold);">
            <p style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                       color:var(--fv-text-muted);margin-bottom:4px;">Plan Revenue</p>
            <p style="font-size:20px;font-weight:700;font-family:monospace;color:var(--fv-gold);">
              {{ fmt(planTotal('total_revenue')) }}
            </p>
          </div>

          <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;
                      padding:14px;border-top:3px solid var(--fv-text-cyan);">
            <p style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                       color:var(--fv-text-muted);margin-bottom:4px;">Actual Revenue</p>
            <p style="font-size:20px;font-weight:700;font-family:monospace;color:var(--fv-text-cyan);">
              {{ fmt(actualTotal('total_revenue')) }}
            </p>
          </div>

          <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;padding:14px;"
            :style="`border-top:3px solid ${varSign(varTotal('total_revenue'))};`">
            <p style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                       color:var(--fv-text-muted);margin-bottom:4px;">Revenue Variance</p>
            <p style="font-size:20px;font-weight:700;font-family:monospace;"
              :style="`color:${varSign(varTotal('total_revenue'))};`">
              {{ fmt(varTotal('total_revenue')) }}
            </p>
            <p style="font-size:11px;margin-top:3px;"
              :style="`color:${varSign(varTotal('total_revenue'))};`">
              {{ pctFmt(varPctTotal('total_revenue')) }}
            </p>
          </div>

          <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;padding:14px;"
            :style="`border-top:3px solid ${varSign(varTotal('gross_profit'))};`">
            <p style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                       color:var(--fv-text-muted);margin-bottom:4px;">Gross Profit Variance</p>
            <p style="font-size:20px;font-weight:700;font-family:monospace;"
              :style="`color:${varSign(varTotal('gross_profit'))};`">
              {{ fmt(varTotal('gross_profit')) }}
            </p>
            <p style="font-size:11px;margin-top:3px;"
              :style="`color:${varSign(varTotal('gross_profit'))};`">
              {{ pctFmt(varPctTotal('gross_profit')) }}
            </p>
          </div>

          <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;padding:14px;"
            :style="`border-top:3px solid ${varSign(varTotal('net_income'))};`">
            <p style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                       color:var(--fv-text-muted);margin-bottom:4px;">Net Income Variance</p>
            <p style="font-size:20px;font-weight:700;font-family:monospace;"
              :style="`color:${varSign(varTotal('net_income'))};`">
              {{ fmt(varTotal('net_income')) }}
            </p>
          </div>

        </div>

        <!-- ══ TABS ═════════════════════════════════════════════════════════ -->
        <div style="display:flex;gap:2px;border-bottom:2px solid var(--fv-border);overflow-x:auto;margin-bottom:0;">
          <button v-for="tab in tabs" :key="tab.key" @click="activeTab = tab.key"
            :style="`padding:11px 22px;font-size:14px;font-weight:600;border:none;cursor:pointer;white-space:nowrap;
              border-bottom:3px solid ${activeTab===tab.key?'var(--fv-gold)':'transparent'};
              margin-bottom:-2px;background:transparent;
              color:${activeTab===tab.key?'var(--fv-gold)':'var(--fv-text-muted)'};transition:all .15s;`">
            {{ tab.label }}
          </button>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             TAB — P&L
             ════════════════════════════════════════════════════════════════ -->
        <div v-show="activeTab==='pl'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);
                 border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);
                      display:flex;align-items:center;justify-content:space-between;">
            <div>
              <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Income Statement — Variance</p>
              <p style="font-size:12px;color:var(--fv-text-cyan);margin-top:2px;">
                {{ plan.study_currency }} · {{ granularity === 'Accumulated' ? 'Accumulated YTD view' : granularity + ' view' }} · Variance = Actual − Plan
              </p>
            </div>
            <button @click="expandAll = !expandAll"
              style="font-size:12px;color:var(--fv-text-muted);background:var(--fv-bg);
                     border:1px solid var(--fv-border);border-radius:6px;padding:5px 12px;cursor:pointer;">
              {{ expandAll ? '▲ Collapse All' : '▼ Expand All' }}
            </button>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;"
              :style="isWide ? 'min-width:3200px' : 'min-width:700px'">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:270px;min-width:270px;text-transform:uppercase;letter-spacing:.05em;">
                    Line Item
                  </th>
                  <!-- Monthly / Accumulated: 12 groups of 4 sub-cols -->
                  <template v-if="isWide">
                    <th v-for="(lbl,mi) in monthLabels" :key="mi" colspan="4"
                      style="text-align:center;font-size:12px;font-weight:700;padding:9px 4px;
                             white-space:nowrap;color:var(--fv-gold);border-left:2px solid var(--fv-border);">
                      {{ lbl }}
                    </th>
                  </template>
                  <!-- Annual: 4 cols + note -->
                  <template v-else>
                    <th style="text-align:right;font-size:12px;font-weight:700;padding:9px 16px;
                               color:var(--fv-gold);border-left:2px solid var(--fv-border);min-width:130px;">Plan</th>
                    <th style="text-align:right;font-size:12px;font-weight:700;padding:9px 16px;
                               color:var(--fv-gold);min-width:130px;">Actual</th>
                    <th style="text-align:right;font-size:12px;font-weight:700;padding:9px 16px;
                               color:var(--fv-gold);min-width:130px;">Variance</th>
                    <th style="text-align:right;font-size:12px;font-weight:700;padding:9px 16px;
                               color:var(--fv-text-muted);min-width:80px;">Var %</th>
                    <th style="text-align:center;font-size:11px;padding:9px 12px;
                               color:var(--fv-text-muted);width:44px;">Note</th>
                  </template>
                </tr>
                <!-- Monthly / Accumulated sub-header -->
                <tr v-if="isWide" style="background:var(--fv-bg-hover);">
                  <th style="padding:5px 20px;position:sticky;left:0;background:var(--fv-bg-hover);z-index:10;"></th>
                  <template v-for="mi in 12" :key="mi">
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;border-left:2px solid var(--fv-border);">{{ granularity==='Accumulated' ? 'YTD Plan' : 'Plan' }}</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;">{{ granularity==='Accumulated' ? 'YTD Act' : 'Act' }}</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;">{{ granularity==='Accumulated' ? 'YTD Var' : 'Var' }}</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;">Note</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in plRows" :key="ri">

                  <!-- Spacer -->
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="annualCols(5)"></td></tr>

                  <!-- Section header -->
                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="annualCols(5)"
                      style="padding:8px 20px;font-size:11px;font-weight:800;
                             text-transform:uppercase;letter-spacing:.1em;color:var(--fv-text-cyan);">
                      {{ row.label }}
                    </td>
                  </tr>

                  <!-- Collapsible group header -->
                  <tr v-else-if="row.groupHeader"
                    @click="toggleGroup(row.groupKey)"
                    style="cursor:pointer;border-bottom:1px solid var(--fv-border);"
                    :style="`background:${expandedGroups[row.groupKey]||expandAll?'rgba(20,144,168,.1)':'rgba(20,144,168,.06)'};`">
                    <td style="padding:9px 20px;font-size:13px;font-weight:700;color:var(--fv-text-cyan);
                               position:sticky;left:0;z-index:5;"
                      :style="`background:${expandedGroups[row.groupKey]||expandAll?'rgba(20,144,168,.1)':'rgba(20,144,168,.06)'};`">
                      {{ expandedGroups[row.groupKey] || expandAll ? '▾' : '▸' }} {{ row.label }}
                    </td>
                    <template v-if="isWide">
                      <template v-for="mi in 12" :key="mi">
                        <td style="text-align:right;padding:8px 5px;font-family:monospace;font-size:12px;font-weight:700;
                                   color:var(--fv-text-muted);border-left:2px solid var(--fv-border);">{{ fmt(dPlan(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:8px 5px;font-family:monospace;font-size:12px;font-weight:700;color:var(--fv-blue);">{{ fmt(dActual(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:8px 5px;font-family:monospace;font-size:12px;font-weight:700;"
                          :style="`color:${vColor(dVar(row, mi-1))};`">{{ fmt(dVar(row, mi-1)) }}</td>
                        <td style="text-align:center;padding:8px 3px;">
                          <button @click.stop="openNote(row.noteKey ?? row.groupKey, mi, row.label)"
                            :style="`background:none;border:none;cursor:pointer;font-size:12px;
                                     color:${hasNote(row.noteKey ?? row.groupKey, mi)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                            {{ hasNote(row.noteKey ?? row.groupKey, mi) ? '📝' : '✎' }}
                          </button>
                        </td>
                      </template>
                    </template>
                    <template v-else>
                      <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;font-weight:700;
                                 color:var(--fv-text-muted);border-left:2px solid var(--fv-border);">{{ fmt(planAnn(row)) }}</td>
                      <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;font-weight:700;color:var(--fv-text-cyan);">{{ fmt(actualAnn(row)) }}</td>
                      <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;font-weight:700;"
                        :style="`color:${vColor(varAnn(row))};`">{{ fmt(varAnn(row)) }}</td>
                      <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(varAnn(row))};`">{{ pctFmt(pctAnn(row)) }}</td>
                      <td style="text-align:center;padding:9px 12px;">
                        <button @click.stop="openNote(row.noteKey ?? row.groupKey, null, row.label)"
                          :style="`background:none;border:none;cursor:pointer;font-size:14px;
                                   color:${hasNote(row.noteKey ?? row.groupKey, null)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                          {{ hasNote(row.noteKey ?? row.groupKey, null) ? '📝' : '✎' }}
                        </button>
                      </td>
                    </template>
                  </tr>

                  <!-- Detail / flat row -->
                  <tr v-else-if="row.dataRow"
                    v-show="!row.groupKey || expandedGroups[row.groupKey] || expandAll"
                    style="border-bottom:1px solid rgba(255,255,255,.04);">
                    <td style="position:sticky;left:0;z-index:5;background:var(--fv-bg-card);"
                      :style="`padding:7px 20px 7px ${row.indent?'36px':'20px'};font-size:12px;color:var(--fv-text-muted);`">
                      {{ row.label }}
                    </td>
                    <template v-if="isWide">
                      <template v-for="mi in 12" :key="mi">
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;
                                   color:var(--fv-text-muted);border-left:2px solid var(--fv-border);">{{ fmt(dPlan(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;color:var(--fv-text-cyan);">{{ fmt(dActual(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;"
                          :style="`color:${vColor(dVar(row, mi-1))};`">{{ fmt(dVar(row, mi-1)) }}</td>
                        <td style="text-align:center;padding:6px 3px;">
                          <button @click="openNote(row.noteKey, mi, row.label)"
                            :style="`background:none;border:none;cursor:pointer;font-size:11px;
                                     color:${hasNote(row.noteKey, mi)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                            {{ hasNote(row.noteKey, mi) ? '📝' : '✎' }}
                          </button>
                        </td>
                      </template>
                    </template>
                    <template v-else>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;
                                 color:var(--fv-text-muted);border-left:2px solid var(--fv-border);">{{ fmt(planAnn(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;color:var(--fv-text-cyan);">{{ fmt(actualAnn(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(varAnn(row))};`">{{ fmt(varAnn(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(varAnn(row))};`">{{ pctFmt(pctAnn(row)) }}</td>
                      <td style="text-align:center;padding:7px 12px;">
                        <button @click="openNote(row.noteKey, null, row.label)"
                          :style="`background:none;border:none;cursor:pointer;font-size:13px;
                                   color:${hasNote(row.noteKey, null)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                          {{ hasNote(row.noteKey, null) ? '📝' : '✎' }}
                        </button>
                      </td>
                    </template>
                  </tr>

                  <!-- Total / subtotal row -->
                  <tr v-else-if="row.isTotal || row.isSubtotal"
                    :style="`border-bottom:1px solid var(--fv-border);
                      ${row.isTotal ? 'background:rgba(186,117,23,.08);border-top:2px solid var(--fv-gold);' : 'background:var(--fv-bg-hover);'}`">
                    <td style="padding:10px 20px;font-size:13px;font-weight:700;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal?'rgba(186,117,23,.08)':'var(--fv-bg-hover)'};
                               color:${row.isTotal?'var(--fv-gold)':'var(--fv-text-primary)'};`">
                      {{ row.label }}
                    </td>
                    <template v-if="isWide">
                      <template v-for="mi in 12" :key="mi">
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;
                                   color:var(--fv-gold);border-left:2px solid var(--fv-border);">{{ fmt(dPlan(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;color:var(--fv-text-primary);">{{ fmt(dActual(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;"
                          :style="`color:${vColor(dVar(row, mi-1))};`">{{ fmt(dVar(row, mi-1)) }}</td>
                        <td style="text-align:center;padding:9px 3px;">
                          <button @click="openNote(row.noteKey, mi, row.label)"
                            :style="`background:none;border:none;cursor:pointer;font-size:12px;
                                     color:${hasNote(row.noteKey, mi)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                            {{ hasNote(row.noteKey, mi) ? '📝' : '✎' }}
                          </button>
                        </td>
                      </template>
                    </template>
                    <template v-else>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;
                                 color:var(--fv-gold);border-left:2px solid var(--fv-border);">{{ fmt(planAnn(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;color:var(--fv-text-cyan);">{{ fmt(actualAnn(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;"
                        :style="`color:${vColor(varAnn(row))};`">{{ fmt(varAnn(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(varAnn(row))};`">{{ pctFmt(pctAnn(row)) }}</td>
                      <td style="text-align:center;padding:10px 12px;">
                        <button @click="openNote(row.noteKey, null, row.label)"
                          :style="`background:none;border:none;cursor:pointer;font-size:14px;
                                   color:${hasNote(row.noteKey, null)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                          {{ hasNote(row.noteKey, null) ? '📝' : '✎' }}
                        </button>
                      </td>
                    </template>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             TAB — CASH FLOW
             ════════════════════════════════════════════════════════════════ -->
        <div v-show="activeTab==='cash'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);
                 border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Cash Flow — Variance</p>
            <p style="font-size:12px;color:var(--fv-text-cyan);margin-top:2px;">
              {{ plan.study_currency }} · {{ granularity }} view
            </p>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;"
              :style="isWide ? 'min-width:3200px' : 'min-width:700px'">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:270px;min-width:270px;text-transform:uppercase;letter-spacing:.05em;">Item</th>
                  <template v-if="isWide">
                    <th v-for="(lbl,mi) in monthLabels" :key="mi" colspan="4"
                      style="text-align:center;font-size:12px;font-weight:700;padding:9px 4px;
                             white-space:nowrap;color:var(--fv-gold);border-left:2px solid var(--fv-border);">{{ lbl }}</th>
                  </template>
                  <template v-else>
                    <th style="text-align:right;padding:9px 16px;font-size:12px;font-weight:700;color:var(--fv-gold);border-left:2px solid var(--fv-border);min-width:130px;">Plan</th>
                    <th style="text-align:right;padding:9px 16px;font-size:12px;font-weight:700;color:var(--fv-gold);min-width:130px;">Actual</th>
                    <th style="text-align:right;padding:9px 16px;font-size:12px;font-weight:700;color:var(--fv-gold);min-width:130px;">Variance</th>
                    <th style="text-align:right;padding:9px 16px;font-size:12px;font-weight:700;color:var(--fv-text-muted);min-width:80px;">Var %</th>
                    <th style="text-align:center;padding:9px 12px;font-size:11px;color:var(--fv-text-muted);width:44px;">Note</th>
                  </template>
                </tr>
                <tr v-if="isWide" style="background:var(--fv-bg-hover);">
                  <th style="padding:5px 20px;position:sticky;left:0;background:var(--fv-bg-hover);z-index:10;"></th>
                  <template v-for="mi in 12" :key="mi">
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;border-left:2px solid var(--fv-border);">{{ granularity==='Accumulated' ? 'YTD Plan' : 'Plan' }}</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;">{{ granularity==='Accumulated' ? 'YTD Act' : 'Act' }}</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;">{{ granularity==='Accumulated' ? 'YTD Var' : 'Var' }}</th>
                    <th style="text-align:center;font-size:10px;color:var(--fv-text-muted);padding:4px 3px;font-weight:600;">📝</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in cfRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="annualCols(5)"></td></tr>
                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="annualCols(5)"
                      style="padding:8px 20px;font-size:11px;font-weight:800;
                             text-transform:uppercase;letter-spacing:.1em;color:var(--fv-text-cyan);">{{ row.label }}</td>
                  </tr>
                  <tr v-else-if="row.isTotal"
                    style="background:rgba(186,117,23,.08);border-top:2px solid var(--fv-gold);border-bottom:1px solid var(--fv-border);">
                    <td style="padding:10px 20px;font-size:13px;font-weight:700;color:var(--fv-gold);
                               position:sticky;left:0;background:rgba(186,117,23,.08);z-index:5;">{{ row.label }}</td>
                    <template v-if="isWide">
                      <template v-for="mi in 12" :key="mi">
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;color:var(--fv-gold);border-left:2px solid var(--fv-border);">{{ fmt(dPlan(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;color:var(--fv-text-cyan);">{{ fmt(dActual(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;"
                          :style="`color:${vColor(dVar(row, mi-1))};`">{{ fmt(dVar(row, mi-1)) }}</td>
                        <td style="text-align:center;padding:9px 3px;">
                          <button @click="openNote(row.noteKey, mi, row.label)"
                            :style="`background:none;border:none;cursor:pointer;font-size:12px;color:${hasNote(row.noteKey,mi)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                            {{ hasNote(row.noteKey, mi) ? '📝' : '✎' }}</button>
                        </td>
                      </template>
                    </template>
                    <template v-else>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;color:var(--fv-gold);border-left:2px solid var(--fv-border);">{{ fmt(planAnn(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;color:var(--fv-text-cyan);">{{ fmt(actualAnn(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;"
                        :style="`color:${vColor(varAnn(row))};`">{{ fmt(varAnn(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(varAnn(row))};`">{{ pctFmt(pctAnn(row)) }}</td>
                      <td style="text-align:center;padding:10px 12px;">
                        <button @click="openNote(row.noteKey, null, row.label)"
                          :style="`background:none;border:none;cursor:pointer;font-size:14px;color:${hasNote(row.noteKey,null)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                          {{ hasNote(row.noteKey, null) ? '📝' : '✎' }}</button>
                      </td>
                    </template>
                  </tr>
                  <tr v-else style="border-bottom:1px solid rgba(255,255,255,.04);">
                    <td style="font-size:12px;color:var(--fv-text-muted);
                               position:sticky;left:0;background:var(--fv-bg-card);z-index:1;"
                      :style="`padding:7px 20px 7px ${row.indent ? '36px' : '20px'};`">
                      {{ row.label }}
                    </td>
                    <template v-if="isWide">
                      <template v-for="mi in 12" :key="mi">
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;color:var(--fv-text-muted);border-left:2px solid var(--fv-border);">{{ fmt(dPlan(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;color:var(--fv-text-cyan);">{{ fmt(dActual(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;"
                          :style="`color:${vColor(dVar(row, mi-1))};`">{{ fmt(dVar(row, mi-1)) }}</td>
                        <td style="text-align:center;padding:6px 3px;">
                          <button @click="openNote(row.noteKey, mi, row.label)"
                            :style="`background:none;border:none;cursor:pointer;font-size:11px;color:${hasNote(row.noteKey,mi)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                            {{ hasNote(row.noteKey, mi) ? '📝' : '✎' }}</button>
                        </td>
                      </template>
                    </template>
                    <template v-else>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;color:var(--fv-text-muted);border-left:2px solid var(--fv-border);">{{ fmt(planAnn(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;color:var(--fv-text-cyan);">{{ fmt(actualAnn(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(varAnn(row))};`">{{ fmt(varAnn(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(varAnn(row))};`">{{ pctFmt(pctAnn(row)) }}</td>
                      <td style="text-align:center;padding:7px 12px;">
                        <button @click="openNote(row.noteKey, null, row.label)"
                          :style="`background:none;border:none;cursor:pointer;font-size:13px;color:${hasNote(row.noteKey,null)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                          {{ hasNote(row.noteKey, null) ? '📝' : '✎' }}</button>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             TAB — BALANCE SHEET
             ════════════════════════════════════════════════════════════════ -->
        <div v-show="activeTab==='bs'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);
                 border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Balance Sheet — Variance</p>
            <p style="font-size:12px;color:var(--fv-text-cyan);margin-top:2px;">
              End-of-month positions · {{ plan.study_currency }} · {{ granularity }} view
            </p>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;"
              :style="granularity==='Monthly' ? 'min-width:3200px' : 'min-width:700px'">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:270px;min-width:270px;text-transform:uppercase;letter-spacing:.05em;">Line Item</th>
                  <template v-if="granularity==='Monthly'">
                    <th v-for="(lbl,mi) in monthLabels" :key="mi" colspan="4"
                      style="text-align:center;font-size:12px;font-weight:700;padding:9px 4px;
                             white-space:nowrap;color:var(--fv-gold);border-left:2px solid var(--fv-border);">{{ lbl }}</th>
                  </template>
                  <template v-else>
                    <th style="text-align:right;padding:9px 16px;font-size:12px;font-weight:700;color:var(--fv-gold);border-left:2px solid var(--fv-border);min-width:130px;">Plan</th>
                    <th style="text-align:right;padding:9px 16px;font-size:12px;font-weight:700;color:var(--fv-gold);min-width:130px;">Actual</th>
                    <th style="text-align:right;padding:9px 16px;font-size:12px;font-weight:700;color:var(--fv-gold);min-width:130px;">Variance</th>
                    <th style="text-align:right;padding:9px 16px;font-size:12px;font-weight:700;color:var(--fv-text-muted);min-width:80px;">Var %</th>
                    <th style="text-align:center;padding:9px 12px;font-size:11px;color:var(--fv-text-muted);width:44px;">Note</th>
                  </template>
                </tr>
                <tr v-if="granularity==='Monthly'" style="background:var(--fv-bg-hover);">
                  <th style="padding:5px 20px;position:sticky;left:0;background:var(--fv-bg-hover);z-index:10;"></th>
                  <template v-for="mi in 12" :key="mi">
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;border-left:2px solid var(--fv-border);">Plan</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;">Act</th>
                    <th style="text-align:right;font-size:10px;color:var(--fv-text-muted);padding:4px 4px;font-weight:600;">Var</th>
                    <th style="text-align:center;font-size:10px;color:var(--fv-text-muted);padding:4px 3px;font-weight:600;">📝</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in bsRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="annualCols(5)"></td></tr>
                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="annualCols(5)"
                      style="padding:8px 20px;font-size:11px;font-weight:800;
                             text-transform:uppercase;letter-spacing:.1em;color:var(--fv-text-cyan);">{{ row.label }}</td>
                  </tr>
                  <tr v-else-if="row.isTotal"
                    style="background:rgba(186,117,23,.08);border-top:2px solid var(--fv-gold);border-bottom:1px solid var(--fv-border);">
                    <td style="padding:10px 20px;font-size:13px;font-weight:700;color:var(--fv-gold);
                               position:sticky;left:0;background:rgba(186,117,23,.08);z-index:5;">{{ row.label }}</td>
                    <template v-if="granularity==='Monthly'">
                      <template v-for="mi in 12" :key="mi">
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;color:var(--fv-gold);border-left:2px solid var(--fv-border);">{{ fmt(planM(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;color:var(--fv-text-cyan);">{{ fmt(actualM(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:9px 5px;font-family:monospace;font-size:12px;font-weight:700;"
                          :style="`color:${vColor(varM(row, mi-1))};`">{{ fmt(varM(row, mi-1)) }}</td>
                        <td style="text-align:center;padding:9px 3px;">
                          <button @click="openNote(row.noteKey, mi, row.label)"
                            :style="`background:none;border:none;cursor:pointer;font-size:12px;color:${hasNote(row.noteKey,mi)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                            {{ hasNote(row.noteKey, mi) ? '📝' : '✎' }}</button>
                        </td>
                      </template>
                    </template>
                    <template v-else>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;color:var(--fv-gold);border-left:2px solid var(--fv-border);">{{ fmt(bsPlanEnd(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;color:var(--fv-text-cyan);">{{ fmt(bsActualEnd(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:13px;font-weight:700;"
                        :style="`color:${vColor(bsVarEnd(row))};`">{{ fmt(bsVarEnd(row)) }}</td>
                      <td style="text-align:right;padding:10px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(bsVarEnd(row))};`">{{ pctFmt(bsPctEnd(row)) }}</td>
                      <td style="text-align:center;padding:10px 12px;">
                        <button @click="openNote(row.noteKey, null, row.label)"
                          :style="`background:none;border:none;cursor:pointer;font-size:14px;color:${hasNote(row.noteKey,null)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                          {{ hasNote(row.noteKey, null) ? '📝' : '✎' }}</button>
                      </td>
                    </template>
                  </tr>
                  <tr v-else style="border-bottom:1px solid rgba(255,255,255,.04);">
                    <td style="padding:7px 20px;font-size:12px;color:var(--fv-text-muted);
                               position:sticky;left:0;background:var(--fv-bg-card);z-index:1;">{{ row.label }}</td>
                    <template v-if="granularity==='Monthly'">
                      <template v-for="mi in 12" :key="mi">
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;color:var(--fv-text-muted);border-left:2px solid var(--fv-border);">{{ fmt(planM(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;color:var(--fv-text-cyan);">{{ fmt(actualM(row, mi-1)) }}</td>
                        <td style="text-align:right;padding:6px 5px;font-family:monospace;font-size:12px;"
                          :style="`color:${vColor(varM(row, mi-1))};`">{{ fmt(varM(row, mi-1)) }}</td>
                        <td style="text-align:center;padding:6px 3px;">
                          <button @click="openNote(row.noteKey, mi, row.label)"
                            :style="`background:none;border:none;cursor:pointer;font-size:11px;color:${hasNote(row.noteKey,mi)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                            {{ hasNote(row.noteKey, mi) ? '📝' : '✎' }}</button>
                        </td>
                      </template>
                    </template>
                    <template v-else>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;color:var(--fv-text-muted);border-left:2px solid var(--fv-border);">{{ fmt(bsPlanEnd(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;color:var(--fv-text-cyan);">{{ fmt(bsActualEnd(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(bsVarEnd(row))};`">{{ fmt(bsVarEnd(row)) }}</td>
                      <td style="text-align:right;padding:7px 16px;font-family:monospace;font-size:12px;"
                        :style="`color:${vColor(bsVarEnd(row))};`">{{ pctFmt(bsPctEnd(row)) }}</td>
                      <td style="text-align:center;padding:7px 12px;">
                        <button @click="openNote(row.noteKey, null, row.label)"
                          :style="`background:none;border:none;cursor:pointer;font-size:13px;color:${hasNote(row.noteKey,null)?'var(--fv-gold)':'var(--fv-text-muted)'};`">
                          {{ hasNote(row.noteKey, null) ? '📝' : '✎' }}</button>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

      </div>
    </div>

    <!-- ══ NOTE MODAL ══════════════════════════════════════════════════════ -->
    <div v-if="modal.open"
      style="position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1000;
             display:flex;align-items:center;justify-content:center;padding:20px;">
      <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:14px;
                  width:100%;max-width:520px;padding:28px;box-shadow:0 20px 60px rgba(0,0,0,.4);">

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
          <div>
            <p style="font-size:15px;font-weight:700;color:var(--fv-text-primary);">📝 Variance Note</p>
            <p style="font-size:12px;color:var(--fv-text-cyan);margin-top:2px;">
              {{ modal.label }}
              {{ modal.month ? ' · ' + monthLabels[modal.month - 1] : ' · Annual' }}
            </p>
          </div>
          <button @click="modal.open = false"
            style="background:none;border:none;font-size:20px;color:var(--fv-text-muted);cursor:pointer;">✕</button>
        </div>

        <label style="display:block;margin-bottom:14px;">
          <span style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                       color:var(--fv-text-muted);display:block;margin-bottom:6px;">Analysis / Note</span>
          <textarea v-model="modal.note" rows="3" placeholder="What caused this variance?"
            style="width:100%;padding:9px 12px;border-radius:8px;border:1px solid var(--fv-border);
                   background:var(--fv-bg);color:var(--fv-text-primary);font-size:13px;
                   resize:vertical;outline:none;box-sizing:border-box;" />
        </label>

        <label style="display:block;margin-bottom:20px;">
          <span style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                       color:var(--fv-text-muted);display:block;margin-bottom:6px;">Corrective Action</span>
          <textarea v-model="modal.action" rows="3" placeholder="What action will be taken?"
            style="width:100%;padding:9px 12px;border-radius:8px;border:1px solid var(--fv-border);
                   background:var(--fv-bg);color:var(--fv-text-primary);font-size:13px;
                   resize:vertical;outline:none;box-sizing:border-box;" />
        </label>

        <p v-if="modal.error" style="font-size:12px;color:var(--zv-red, #f87171);margin:0 0 10px;">✗ {{ modal.error }}</p>
        <div style="display:flex;justify-content:flex-end;gap:10px;">
          <button @click="modal.open = false"
            style="padding:8px 20px;border-radius:8px;background:var(--fv-bg);border:1px solid var(--fv-border);
                   color:var(--fv-text-muted);font-size:13px;font-weight:600;cursor:pointer;">Cancel</button>
          <button @click="saveNote" :disabled="modal.saving"
            style="padding:8px 20px;border-radius:8px;background:var(--fv-gold);border:none;
                   color:#0C1A2E;font-size:13px;font-weight:700;cursor:pointer;"
            :style="modal.saving ? 'opacity:.6;cursor:not-allowed;' : ''">
            {{ modal.saving ? 'Saving…' : '💾 Save Note' }}
          </button>
        </div>
      </div>
    </div>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ─────────────────────────────────────────────────────────────────
//  PROPS
//  Each row has: { label, noteKey, plan[12], actual[12] }
//  plan[m]   = master plan value for month m
//  actual[m] = actual value entered by user (0 if not entered)
//  Calculated rows (totals) have: { calcKey } which maps to calcPlan/calcActual
// ─────────────────────────────────────────────────────────────────
const props = defineProps({
  company:      Object,
  plan:         Object,
  monthLabels:  Array,    // ['Jan','Feb',...,'Dec']
  planData:     Object,   // { key: float[12] } — all plan computed arrays
  actualData:   Object,   // { key: float[12] } — all actual computed arrays
  savedNotes:   Object,   // { 'noteKey_month': { note, action } }
  revenueRows:  Array,    // same shape as EnterActuals — for building P&L row definitions
  manpowerRows: Array,
  expenseRows:  Array,
  otherRevRows: Array,
  otherRevCostRows: Array,
  cashRows:       Array,
  bsRows:         Array,
  collectionRows: Array,   // [{label, plan_key, actual_key}] — per-entity CF collection rows
  expensePayRows: Array,   // [{label, plan_key, plan_monthly, plan_annual}] — per-expense CF payment rows
  planNav:        Object,
})

// ─────────────────────────────────────────────────────────────────
//  UI STATE
// ─────────────────────────────────────────────────────────────────
const activeTab      = ref('pl')
const granularity    = ref('Monthly')
const expandAll      = ref(false)
const expandedGroups = reactive({})

const tabs = [
  { key: 'pl',   label: '📊 P&L' },
  { key: 'cash', label: '💵 Cash Flow' },
  { key: 'bs',   label: '⚖️ Balance Sheet' },
]

// ─────────────────────────────────────────────────────────────────
//  NOTES STATE
//  localNotes merges savedNotes from PHP with any saves made this session
// ─────────────────────────────────────────────────────────────────
const localNotes = reactive({ ...(props.savedNotes ?? {}) })

const modal = reactive({
  open: false, saving: false, error: '',
  noteKey: '', month: null, label: '',
  note: '', action: '',
})

function hasNote(noteKey, month) {
  const k = `${noteKey}_${month ?? 'annual'}`
  const n = localNotes[k]
  return !!(n?.note?.trim() || n?.action?.trim())
}

function openNote(noteKey, month, label) {
  const k = `${noteKey}_${month ?? 'annual'}`
  const existing = localNotes[k] ?? {}
  Object.assign(modal, { open: true, error: '', noteKey, month, label, note: existing.note ?? '', action: existing.action ?? '' })
}

async function saveNote() {
  if (modal.saving) return
  modal.saving = true
  modal.error = ''
  try {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''
    const res = await fetch(`/companies/${props.company.id}/plans/${props.plan.id}/variance-note`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
      body: JSON.stringify({ row_key: modal.noteKey, month: modal.month, note: modal.note, action: modal.action }),
    })
    // Only show the note as saved when the server really accepted it.
    if (!res.ok) throw new Error('rejected')
    localNotes[`${modal.noteKey}_${modal.month ?? 'annual'}`] = { note: modal.note, action: modal.action }
    modal.open = false
  } catch (e) {
    modal.error = 'The note could not be saved. Please try again.'
  } finally {
    modal.saving = false
  }
}

// ─────────────────────────────────────────────────────────────────
//  DISPLAY COLUMNS
// ─────────────────────────────────────────────────────────────────
// In Monthly mode each month renders 4 cols (Plan/Act/Var/Note)
// annualCols(n) returns the right colspan for section headers
function annualCols(n) {
  return (granularity.value === 'Monthly' || granularity.value === 'Accumulated') ? 1 + 12 * 4 : n
}

// ─────────────────────────────────────────────────────────────────
//  ACCUMULATED ACCESSORS
//  planAcc / actualAcc → running sum from month 0 through month m
// ─────────────────────────────────────────────────────────────────
function planAcc(row, m)   { let s = 0; for (let i = 0; i <= m; i++) s += planM(row, i);   return s }
function actualAcc(row, m) { let s = 0; for (let i = 0; i <= m; i++) s += actualM(row, i); return s }
function varAcc(row, m)    { return actualAcc(row, m) - planAcc(row, m) }

// isWide — true when column layout is 12-month wide (Monthly or Accumulated)
const isWide = computed(() => granularity.value === 'Monthly' || granularity.value === 'Accumulated')

// Display accessor — routes to monthly or accumulated values based on granularity
function dPlan(row, m)   { return granularity.value === 'Accumulated' ? planAcc(row, m)   : planM(row, m) }
function dActual(row, m) { return granularity.value === 'Accumulated' ? actualAcc(row, m) : actualM(row, m) }
function dVar(row, m)    { return granularity.value === 'Accumulated' ? varAcc(row, m)    : varM(row, m) }

// ─────────────────────────────────────────────────────────────────
//  DATA ACCESSORS
//  planM / actualM read from props.planData / actualData arrays
//  calcKey rows look up a named key in planData/actualData
// ─────────────────────────────────────────────────────────────────
function getPlanM(row, m) {
  if (row.calcKey) return props.planData[row.calcKey]?.[m] ?? 0
  if (row.noteKey) return props.planData[row.noteKey]?.[m] ?? 0
  return 0
}
function getActualM(row, m) {
  if (row.calcKey) return props.actualData[row.calcKey]?.[m] ?? 0
  if (row.noteKey) return props.actualData[row.noteKey]?.[m] ?? 0
  return 0
}

// For group headers, sum children.
// For named CF rows (isNamedRow), read directly from _planKey or _planMonthly.
function planM(row, m) {
  // Named CF expense payment row — has plan monthly array embedded directly
  if (row.isExpensePay && row._planMonthly) return row._planMonthly[m] ?? 0
  // Named CF collection row — look up plan_key in planData
  if (row.isNamedRow && row._planKey) return props.planData[row._planKey]?.[m] ?? 0
  if (row.isNamedRow) return 0
  if (row.groupHeader && row._children) {
    return row._children.reduce((s, c) => s + getPlanM(c, m), 0)
  }
  return getPlanM(row, m)
}
function actualM(row, m) {
  // Named CF rows — no per-entity actuals stored in plan_actuals, always 0
  if (row.isNamedRow) return 0
  if (row.groupHeader && row._children) {
    return row._children.reduce((s, c) => s + getActualM(c, m), 0)
  }
  return getActualM(row, m)
}
function varM(row, m)   { return actualM(row, m) - planM(row, m) }

function planAnn(row)   { return Array.from({length:12},(_,m)=>planM(row,m)).reduce((a,b)=>a+b,0) }
function actualAnn(row) { return Array.from({length:12},(_,m)=>actualM(row,m)).reduce((a,b)=>a+b,0) }
function varAnn(row)    { return actualAnn(row) - planAnn(row) }
function pctAnn(row) {
  const p = planAnn(row)
  return p !== 0 ? (varAnn(row) / Math.abs(p)) * 100 : null
}

// Balance-sheet rows are positions at a date, so the "Annual" view is the
// year-end (December) position — never the sum of the twelve month-end balances.
function bsPlanEnd(row)   { return planM(row, 11) }
function bsActualEnd(row) { return actualM(row, 11) }
function bsVarEnd(row)    { return bsActualEnd(row) - bsPlanEnd(row) }
function bsPctEnd(row) {
  const p = bsPlanEnd(row)
  return p !== 0 ? (bsVarEnd(row) / Math.abs(p)) * 100 : null
}

// Summary card helpers
function planTotal(key)   { return (props.planData[key]   ?? []).reduce((a,b)=>a+b,0) }
function actualTotal(key) { return (props.actualData[key] ?? []).reduce((a,b)=>a+b,0) }
function varTotal(key)    { return actualTotal(key) - planTotal(key) }
function varPctTotal(key) {
  const p = planTotal(key)
  return p !== 0 ? (varTotal(key) / Math.abs(p)) * 100 : null
}

// ─────────────────────────────────────────────────────────────────
//  FORMATTING
// ─────────────────────────────────────────────────────────────────
function fmt(v) {
  if (v === null || v === undefined || v === '') return '—'
  const n = Number(v)
  if (isNaN(n)) return '—'
  if (n === 0)  return '0'
  const str = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
  return n < 0 ? `(${str})` : str
}
function pctFmt(v) {
  if (v === null || v === undefined) return '—'
  const n = Number(v)
  if (isNaN(n)) return '—'
  return (n >= 0 ? '+' : '') + n.toFixed(1) + '%'
}
function vColor(v) {
  const n = Number(v)
  if (isNaN(n) || n === 0) return 'var(--fv-text-muted)'
  return n > 0 ? 'var(--fv-text-cyan)' : 'var(--zv-red, #f87171)'
}
function varSign(v) { return vColor(v) }

function toggleGroup(key) { expandedGroups[key] = !expandedGroups[key] }

// ─────────────────────────────────────────────────────────────────
//  P&L ROWS  — mirrors EnterActuals plRows exactly,
//  but uses noteKey instead of editable / entity_key
// ─────────────────────────────────────────────────────────────────
const plRows = computed(() => {
  const rows  = []
  const basis = props.plan.plan_basis

  rows.push({ section: true, label: 'Revenue' })

  if (basis === 'by_customer') {
    const children = {}
    const newSlots = {}   // slot -> display name (new customers are grouped separately)
    props.revenueRows.forEach(r => {
      if (r.type === 'service_header' && !r.is_new_customer_header) {
        const gKey = 'rev_svc_' + r.service_item_id
        expandedGroups[gKey] = expandedGroups[gKey] ?? true
        children[gKey] = []
        rows.push({ groupHeader: true, groupKey: gKey, noteKey: gKey,
          label: (r.category_name ? r.category_name + ' — ' : '') + r.service_item_name,
          _children: children[gKey] })
      } else if (r.type === 'customer' && r.is_new_customer) {
        // Collected below: one parent row "New Customers" with one sub-row per new customer
        if (!(r.new_customer_slot in newSlots)) newSlots[r.new_customer_slot] = r.customer_name ?? `New Customer ${r.new_customer_slot}`
        else if (r.new_customer_name) newSlots[r.new_customer_slot] = r.new_customer_name
      } else if (r.type === 'customer') {
        const gKey = 'rev_svc_' + r.service_item_id
        const nk = `rev_c_${r.customer_id}_s_${r.service_item_id}`
        const child = { dataRow: true, indent: true, groupKey: gKey,
          label: r.customer_name ?? `Customer ${r.customer_id}`,
          noteKey: nk }
        ;(children[gKey] = children[gKey] ?? []).push(child)
        rows.push(child)
      }
    })
    const slotIds = Object.keys(newSlots).map(Number).sort((a, b) => a - b)
    if (slotIds.length) {
      const gKey = 'rev_new_customers'
      expandedGroups[gKey] = expandedGroups[gKey] ?? true
      const kids = []
      rows.push({ groupHeader: true, groupKey: gKey, noteKey: gKey, label: 'New Customers — Total', _children: kids })
      slotIds.forEach(slot => {
        const child = { dataRow: true, indent: true, groupKey: gKey,
          label: newSlots[slot], noteKey: `rev_newc_${slot}`, calcKey: `rev_newc_${slot}` }
        kids.push(child)
        rows.push(child)
      })
    }
  } else {
    props.revenueRows.filter(r => r.type === 'service_item').forEach(r => {
      rows.push({ dataRow: true, noteKey: `rev_si_${r.service_item_id}`,
        label: (r.category_name ? r.category_name + ' — ' : '') + r.service_item_name })
    })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Net Revenue',   calcKey: 'net_revenue',   noteKey: 'tot_net_revenue',   isTotal: true })

  if ((props.otherRevRows ?? []).length > 0) {
    rows.push({ spacer: true })
    rows.push({ section: true, label: 'Other Revenues' })
    props.otherRevRows.forEach(r => {
      rows.push({ dataRow: true, noteKey: 'orev_' + r.entity_key, label: r.label, calcKey: r.entity_key })
    })
    rows.push({ label: 'Total Other Revenue', calcKey: 'other_rev_net', noteKey: 'tot_other_rev', isSubtotal: true })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Total Revenue', calcKey: 'total_revenue', noteKey: 'tot_total_revenue', isTotal: true })
  rows.push({ spacer: true })

  // COS group
  const cosKey = 'grp_cos'
  expandedGroups[cosKey] = expandedGroups[cosKey] ?? true
  const cosChildren = []
  props.manpowerRows.filter(r => r.cost_center === 'cost_of_service').forEach(r => {
    const c = { dataRow: true, indent: true, groupKey: cosKey, noteKey: 'mp_' + r.entity_key, label: '👥 ' + r.label, calcKey: r.entity_key }
    cosChildren.push(c); rows.push(c)
  })
  props.expenseRows.filter(r => r.cost_center === 'cost_of_service').forEach(r => {
    const c = { dataRow: true, indent: true, groupKey: cosKey, noteKey: 'exp_' + r.entity_key, label: r.label, calcKey: r.entity_key }
    cosChildren.push(c); rows.push(c)
  })
  ;(props.otherRevCostRows ?? []).forEach(r => {
    const c = { dataRow: true, indent: true, groupKey: cosKey, noteKey: 'orc_' + r.entity_key, label: '📦 ' + r.label, calcKey: r.entity_key }
    cosChildren.push(c); rows.push(c)
  })
  rows.splice(rows.findIndex(r => r.groupKey === cosKey && r.dataRow), 0,
    { groupHeader: true, groupKey: cosKey, noteKey: cosKey, label: 'Cost of Service', calcKey: 'total_cos', _children: cosChildren })

  rows.push({ spacer: true })
  rows.push({ label: 'Total Cost of Service', calcKey: 'total_cos',    noteKey: 'tot_cos',    isSubtotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'GROSS PROFIT',          calcKey: 'gross_profit', noteKey: 'tot_gp',     isTotal: true })
  rows.push({ spacer: true })

  // Sales & Marketing
  const salesKey = 'grp_sales'
  expandedGroups[salesKey] = expandedGroups[salesKey] ?? true
  const salesChildren = []
  props.manpowerRows.filter(r => r.cost_center === 'sales_marketing').forEach(r => {
    const c = { dataRow: true, indent: true, groupKey: salesKey, noteKey: 'mp_' + r.entity_key, label: '👥 ' + r.label, calcKey: r.entity_key }
    salesChildren.push(c); rows.push(c)
  })
  props.expenseRows.filter(r => r.cost_center === 'sales_marketing').forEach(r => {
    const c = { dataRow: true, indent: true, groupKey: salesKey, noteKey: 'exp_' + r.entity_key, label: r.label, calcKey: r.entity_key }
    salesChildren.push(c); rows.push(c)
  })
  rows.splice(rows.findIndex(r => r.groupKey === salesKey && r.dataRow), 0,
    { groupHeader: true, groupKey: salesKey, noteKey: salesKey, label: 'Sales & Marketing', calcKey: 'total_sales', _children: salesChildren })
  rows.push({ spacer: true })
  rows.push({ label: 'Total Sales & Marketing', calcKey: 'total_sales', noteKey: 'tot_sales', isSubtotal: true })
  rows.push({ spacer: true })

  // Admin & General
  const adminKey = 'grp_admin'
  expandedGroups[adminKey] = expandedGroups[adminKey] ?? true
  const adminChildren = []
  props.manpowerRows.filter(r => r.cost_center === 'admin_general').forEach(r => {
    const c = { dataRow: true, indent: true, groupKey: adminKey, noteKey: 'mp_' + r.entity_key, label: '👥 ' + r.label, calcKey: r.entity_key }
    adminChildren.push(c); rows.push(c)
  })
  props.expenseRows.filter(r => r.cost_center === 'admin_general').forEach(r => {
    const c = { dataRow: true, indent: true, groupKey: adminKey, noteKey: 'exp_' + r.entity_key, label: r.label, calcKey: r.entity_key }
    adminChildren.push(c); rows.push(c)
  })
  rows.splice(rows.findIndex(r => r.groupKey === adminKey && r.dataRow), 0,
    { groupHeader: true, groupKey: adminKey, noteKey: adminKey, label: 'Admin & General', calcKey: 'total_admin', _children: adminChildren })
  rows.push({ spacer: true })
  rows.push({ label: 'Total Admin & General', calcKey: 'total_admin', noteKey: 'tot_admin', isSubtotal: true })
  rows.push({ spacer: true })

  // Employee Bonus — show only if plan or actuals have any value
  const bonusTotal = Math.max(
    (props.planData['employee_bonus'] ?? []).reduce((a, b) => a + b, 0),
    (props.actualData['employee_bonus'] ?? []).reduce((a, b) => a + b, 0)
  )
  if (bonusTotal > 0) {
    rows.push({ label: 'Employee Bonus', calcKey: 'employee_bonus', noteKey: 'tot_bonus', dataRow: true })
    rows.push({ spacer: true })
  }

  rows.push({ label: 'EBITDA',                     calcKey: 'ebitda',       noteKey: 'tot_ebitda', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'Depreciation (Fixed Assets)', calcKey: 'depreciation', noteKey: 'tot_dep',    dataRow: true })

  // ROU Amortization — only show if plan data has any value
  const sumOf = (src, k) => (src[k] ?? []).reduce((a, b) => a + b, 0)
  const rouAmortTotal = sumOf(props.planData, 'rou_amortization') + sumOf(props.actualData, 'rou_amortization')
  if (rouAmortTotal > 0) {
    rows.push({ label: 'ROU Asset Amortization (IFRS 16)', calcKey: 'rou_amortization', noteKey: 'tot_rou_amort', dataRow: true })
  }

  rows.push({ label: 'EBIT',                        calcKey: 'ebit',         noteKey: 'tot_ebit',   isTotal: true })
  rows.push({ spacer: true })

  // Other Income — LT Investment Dividends / (Loss)
  const ltDivTotal = sumOf(props.planData, 'lt_dividends') + sumOf(props.actualData, 'lt_dividends')
  if (ltDivTotal !== 0 || (props.actualData['lt_dividends'] ?? []).some(v => v !== 0)) {
    rows.push({ section: true, label: 'Other Income' })
    rows.push({
      label:    ltDivTotal >= 0
                  ? 'Dividends from Long-Term Investments'
                  : 'Loss from Long-Term Investments',
      calcKey:  'lt_dividends',
      noteKey:  'tot_lt_div',
      dataRow:  true,
    })
    rows.push({ spacer: true })
  }

  // Finance Costs
  rows.push({ section: true, label: 'Finance Costs' })
  rows.push({ label: 'FA Loan Interest',            calcKey: 'fa_loan_interest', noteKey: 'tot_fa_int', dataRow: true })
  rows.push({ label: 'ODA Interest Expense',        calcKey: 'total_interest',   noteKey: 'tot_oda_int', dataRow: true })

  // Lease Interest — only show if plan data has any value
  const leaseIntTotal = sumOf(props.planData, 'lease_interest') + sumOf(props.actualData, 'lease_interest')
  if (leaseIntTotal > 0) {
    rows.push({ label: 'Lease Interest Expense (IFRS 16)', calcKey: 'lease_interest', noteKey: 'tot_lease_int', dataRow: true })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Earnings Before Tax (EBT)',   calcKey: 'ebt',          noteKey: 'tot_ebt',    isTotal: true })
  rows.push({ label: `Corporate Income Tax (${props.plan.corporate_tax_rate}%)`, calcKey: 'income_tax', noteKey: 'tot_tax', dataRow: true })
  rows.push({ label: 'Net Income (After Tax)',      calcKey: 'net_income',   noteKey: 'tot_ni',     isTotal: true })

  return rows
})

// ─────────────────────────────────────────────────────────────────
//  CASH FLOW ROWS
//  Mirrors FinancialResults Vue exactly:
//    - Collections: one row per customer (by_customer) or service item (by_service)
//    - Expense payments: one row per named expense
// ─────────────────────────────────────────────────────────────────
const cfRows = computed(() => {
  const rows = []

  // Helper for standard calcKey dataRows
  const dr = (label, calcKey, noteKeySuffix) => ({
    label, calcKey, noteKey: 'cash_' + noteKeySuffix, dataRow: true,
  })

  // ── CASH INFLOWS ────────────────────────────────────────────────
  rows.push({ section: true, label: '▲  Cash Inflows' })

  // Collections from services — one row per customer / service item
  const colRows = props.collectionRows ?? []
  if (colRows.length > 0) {
    rows.push({ label: 'Collections from Services', isSubHeader: true })
    colRows.forEach((cr, idx) => {
      rows.push({
        label:        cr.label,
        noteKey:      'cf_col_' + idx,
        dataRow:      true,
        indent:       true,
        isNamedRow:   true,
        _planKey:     cr.plan_key,    // 'cf_col_{idx}' — stored in planData by controller
        _actualKey:   null,           // no per-entity actuals → 0
      })
    })
  } else {
    // Fallback: plan has no collection rows — show total
    rows.push(dr('Cash Collected from Services', 'cash_cash_collections', 'cash_collections'))
  }

  rows.push(dr('AR Collection — Opening Balance',        'cash_ob_ar_collected',        'ob_ar_collected'))
  rows.push(dr('Notes Receivable — Opening Balance',     'cash_nr_collected',            'nr_collected'))
  if ((props.planData['cash_other_debtors_collected'] ?? []).some(v => v !== 0) ||
      (props.actualData['cash_other_debtors_collected'] ?? []).some(v => v !== 0))
    rows.push(dr('Other Debtors Collected — Opening Balance', 'cash_other_debtors_collected', 'other_debtors_collected'))
  rows.push(dr('Other Revenue Cash Collected',           'cash_other_rev_cash',          'other_rev_cash'))

  if ((props.planData['cash_lt_dividends_received'] ?? []).some(v => v !== 0))
    rows.push(dr('Dividends from Long-Term Investments',   'cash_lt_dividends_received',   'lt_dividends_received'))
  if ((props.planData['cash_lt_settlement_received'] ?? []).some(v => v !== 0))
    rows.push(dr('Proceeds from LT Investment Settlement', 'cash_lt_settlement_received',  'lt_settlement_received'))
  if ((props.planData['cash_fa_loan_drawn'] ?? []).some(v => v !== 0))
    rows.push(dr('Loan Withdrawal — Fixed Assets',         'cash_fa_loan_drawn',           'fa_loan_drawn'))
  if ((props.planData['cash_oda_drawdown'] ?? []).some(v => v !== 0))
    rows.push(dr('ODA / Overdraft Drawdown',               'cash_oda_drawdown',            'oda_drawdown'))
  if ((props.planData['cash_extra_equity'] ?? []).some(v => v !== 0))
    rows.push(dr('Extra Equity Injection',                 'cash_extra_equity',            'extra_equity'))

  rows.push({ spacer: true })
  rows.push({ label: 'Total Cash Inflows', calcKey: 'total_inflow', noteKey: 'tot_inflow', isTotal: true })
  rows.push({ spacer: true })

  // ── CASH OUTFLOWS ────────────────────────────────────────────────
  rows.push({ section: true, label: '▼  Cash Outflows' })

  rows.push(dr('Net Salary Payment', 'cash_net_salary_paid', 'net_salary_paid'))

  // Expense payments — one row per named expense (same as FinancialResults)
  const expPayRows = props.expensePayRows ?? []
  if (expPayRows.length > 0) {
    rows.push({ label: 'Operating Expense Payments', isSubHeader: true })
    expPayRows.forEach((er, idx) => {
      rows.push({
        label:          er.label,
        noteKey:        'exp_pay_' + idx,
        dataRow:        true,
        indent:         true,
        isNamedRow:     true,
        isExpensePay:   true,
        _planMonthly:   er.plan_monthly,  // float[12] passed directly from controller
        _planAnnual:    er.plan_annual,
        _actualKey:     null,             // no per-expense payment actuals → 0
      })
    })
  } else {
    rows.push(dr('Operating Expenses Paid', 'cash_expenses_paid', 'expenses_paid'))
  }

  // Employee Bonus Payment — show only if plan or actuals have any value
  const bonusPlanTotal  = (props.planData['cash_bonus_paid']   ?? []).reduce((a, b) => a + b, 0)
  const bonusActualTotal= (props.actualData['cash_bonus_paid'] ?? []).reduce((a, b) => a + b, 0)
  if (bonusPlanTotal > 0 || bonusActualTotal > 0)
    rows.push(dr('Employee Bonus Payment', 'cash_bonus_paid', 'bonus_paid'))

  if ((props.planData['cash_other_rev_cost_paid'] ?? []).some(v => v !== 0) ||
      (props.actualData['cash_other_rev_cost_paid'] ?? []).some(v => v !== 0))
    rows.push(dr('Other Revenue Cost Payments', 'cash_other_rev_cost_paid', 'other_rev_cost_paid'))

  rows.push(dr('Salary Taxes Payment',                   'cash_salary_tax_paid',        'salary_tax_paid'))
  rows.push(dr('Social Insurance Payment',               'cash_social_ins_paid',        'social_ins_paid'))
  rows.push(dr('VAT Payment',                            'cash_vat_paid',               'vat_paid'))
  rows.push(dr('Corporate Tax Payment',                  'cash_corp_tax_paid',          'corp_tax_paid'))

  if ((props.planData['cash_fa_payment'] ?? []).some(v => v !== 0))
    rows.push(dr('Fixed Assets — Supplier Payment',      'cash_fa_payment',             'fa_payment'))
  if ((props.planData['cash_fa_loan_principal'] ?? []).some(v => v !== 0))
    rows.push(dr('FA Loan — Principal Installment',      'cash_fa_loan_principal',      'fa_loan_principal'))
  if ((props.planData['cash_fa_loan_interest'] ?? []).some(v => v !== 0))
    rows.push(dr('FA Loan — Interest Payment',           'cash_fa_loan_interest',       'fa_loan_interest'))
  if ((props.planData['cash_oda_settlement'] ?? []).some(v => v !== 0))
    rows.push(dr('ODA Settlement',                       'cash_oda_settlement',         'oda_settlement'))
  if ((props.planData['cash_oda_interest'] ?? []).some(v => v !== 0))
    rows.push(dr('ODA Interest Payment',                 'cash_oda_interest',           'oda_interest'))
  if ((props.planData['cash_ap_paid'] ?? []).some(v => v !== 0))
    rows.push(dr('Accounts Payable — Opening Balance',   'cash_ap_paid',                'ap_paid'))
  if ((props.planData['cash_np_paid'] ?? []).some(v => v !== 0))
    rows.push(dr('Notes Payable — Opening Balance',      'cash_np_paid',                'np_paid'))
  if ((props.planData['cash_lease_rent_paid'] ?? []).some(v => v !== 0))
    rows.push(dr('Lease Rent Payments (IFRS 16)',        'cash_lease_rent_paid',        'lease_rent_paid'))
  if ((props.planData['cash_other_creditors_paid'] ?? []).some(v => v !== 0) ||
      (props.actualData['cash_other_creditors_paid'] ?? []).some(v => v !== 0))
    rows.push(dr('Other Creditors — Opening Balance',    'cash_other_creditors_paid',   'other_creditors_paid'))
  if ((props.planData['cash_ob_loans_paid'] ?? []).some(v => v !== 0))
    rows.push(dr('Loan Installment — Opening Balance',   'cash_ob_loans_paid',          'ob_loans_paid'))
  if ((props.planData['cash_ob_other_lt_paid'] ?? []).some(v => v !== 0))
    rows.push(dr('Other LT Liabilities — Opening Balance','cash_ob_other_lt_paid',      'ob_other_lt_paid'))

  rows.push({ spacer: true })
  rows.push({ label: 'Total Cash Outflows', calcKey: 'total_outflow', noteKey: 'tot_outflow', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'Net Cash Movement',   calcKey: 'net_cash',      noteKey: 'tot_net_cash', isTotal: true })

  return rows
})

// ─────────────────────────────────────────────────────────────────
//  BALANCE SHEET ROWS
// ─────────────────────────────────────────────────────────────────
const bsRows = computed(() => {
  const r = (noteKey, label) => ({ noteKey, calcKey: noteKey, label })
  const rows = []

  // ── ASSETS ───────────────────────────────────────────────────
  rows.push({ section: true, label: 'Non-Current Assets' })
  rows.push(r('bs_net_fa',         'Net Fixed Assets'))

  // LT Investments — only show if plan data has any balance
  if ((props.planData['bs_lt_investments'] ?? []).some(v => v > 0)) {
    rows.push(r('bs_lt_investments', 'Long-Term Investments'))
  }

  // ROU Assets — only show if plan data has any balance
  if ((props.planData['bs_rou_assets'] ?? []).some(v => v > 0)) {
    rows.push(r('bs_rou_assets',     'Right-of-Use Assets (IFRS 16)'))
  }

  // Other LT Assets — only show if plan data has any balance
  if ((props.planData['bs_other_lt_assets'] ?? []).some(v => v > 0)) {
    rows.push(r('bs_other_lt_assets','Other Long-Term Assets'))
  }

  rows.push({ section: true, label: 'Current Assets' })
  rows.push(r('bs_ar',             'Accounts Receivable (Gross)'))

  // Notes Receivable — only show if plan data has any balance
  if ((props.planData['bs_notes_receivable'] ?? []).some(v => v > 0)) {
    rows.push(r('bs_notes_receivable','Notes Receivable'))
  }

  rows.push(r('bs_wht_rec',        'WHT Receivable (Tax Prepaid)'))
  rows.push(r('bs_other_debtors',  'Other Debtors'))
  rows.push(r('bs_cash',           'Cash & Bank'))
  rows.push({ label: 'Total Assets', calcKey: 'total_assets', noteKey: 'tot_assets', isTotal: true })
  rows.push({ spacer: true })

  // ── LIABILITIES ──────────────────────────────────────────────
  rows.push({ section: true, label: 'Non-Current Liabilities' })
  rows.push(r('bs_fa_loan',        'FA Bank Loan'))

  // Lease Rent Liability — only show if plan data has any balance
  if ((props.planData['bs_lease_liability'] ?? []).some(v => v > 0)) {
    rows.push(r('bs_lease_liability','Lease Rent Liability (IFRS 16)'))
  }

  rows.push(r('bs_other_lt',       'Other LT Liabilities'))

  rows.push({ section: true, label: 'Current Liabilities' })
  rows.push(r('bs_oda',            'ODA Balance'))
  rows.push(r('bs_deferred_rev',   'Deferred Revenue'))
  rows.push(r('bs_ap',             'Accounts Payable'))

  // Notes Payable — only show if plan data has any balance
  if ((props.planData['bs_notes_payable'] ?? []).some(v => v > 0)) {
    rows.push(r('bs_notes_payable', 'Notes Payable'))
  }

  rows.push(r('bs_vat_payable',    'VAT Payable'))
  rows.push(r('bs_salary_tax_pay', 'Salary Taxes Payable'))
  rows.push(r('bs_soc_ins_pay',    'Social Insurance Payable'))
  rows.push(r('bs_corp_tax_pay',   'Corporate Tax Payable'))
  rows.push(r('bs_other_creditors','Other Creditors'))
  rows.push({ label: 'Total Liabilities', calcKey: 'total_liabilities', noteKey: 'tot_liab', isTotal: true })
  rows.push({ spacer: true })

  // ── EQUITY ───────────────────────────────────────────────────
  rows.push({ section: true, label: 'Equity' })
  rows.push(r('bs_opening_equity', 'Opening Equity'))
  rows.push(r('bs_extra_equity',   'Extra Equity Injection'))
  rows.push(r('bs_retained',       'Retained Earnings'))
  rows.push(r('bs_profit',         'Profit of the Period'))
  rows.push({ label: 'Total Equity',               calcKey: 'total_equity', noteKey: 'tot_equity', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'Total Liabilities + Equity', calcKey: 'total_le',     noteKey: 'tot_le',     isTotal: true })

  return rows
})
</script>