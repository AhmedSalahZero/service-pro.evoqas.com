<template>
  <Head :title="`Enter Actuals — ${plan.name}`" />
  <AuthenticatedLayout>

    <PlanNav v-bind="planNav" />

    <div style="min-height:100vh;background:var(--fv-bg);color:var(--fv-text-primary);">

      <!-- ══ HEADER ════════════════════════════════════════════════════════ -->
      <div style="background:var(--fv-bg-header);border-bottom:1px solid var(--fv-border);">
        <div class="max-w-full mx-auto px-6 py-5">

          <a :href="`/companies/${company.id}/plans/${plan.id}/opening-balance`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;
                   color:var(--fv-text-muted);text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='var(--fv-text-primary)'"
            onmouseout="this.style.color='var(--fv-text-muted)'">
            ← Opening Balances
          </a>

          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
            <div>
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <h1 style="font-size:22px;font-weight:700;color:var(--fv-text-primary);">
                  📋 Enter Actuals
                </h1>
                <span style="font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;
                             background:var(--fv-gold-dim);color:var(--fv-gold);border:1px solid var(--fv-gold-border);">
                  {{ plan.plan_basis === 'by_customer' ? 'By Customer' : 'By Service' }}
                </span>
                <span v-if="plan.has_actuals"
                  style="font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;
                         background:rgba(34,197,94,.15);color:var(--zv-green, #4ade80);border:1px solid rgba(34,197,94,.3);">
                  ✓ Actuals Saved
                </span>
              </div>
              <p style="color:var(--fv-text-muted);font-size:13px;margin-top:4px;">
                {{ company.name }} · {{ plan.name }} · {{ plan.study_currency }}
              </p>
              <p style="color:var(--fv-text-muted);font-size:12px;margin-top:2px;">
                <span style="color:var(--fv-cyan);font-weight:600;">Cyan inputs</span> = enter actual values &nbsp;·&nbsp;
                <span style="color:var(--fv-gold);font-weight:600;">Gold rows</span> = auto-calculated &nbsp;·&nbsp;
                <span style="color:var(--fv-text-muted);">··· = repeat value right</span>
              </p>
            </div>

            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <button @click="downloadTemplate" :disabled="downloadingTemplate"
                style="display:flex;align-items:center;gap:8px;padding:10px 18px;border-radius:8px;
                       border:1px solid var(--fv-border);cursor:pointer;font-size:13px;font-weight:700;
                       transition:opacity .15s;"
                :style="`background:var(--fv-bg-card);color:var(--fv-cyan);opacity:${downloadingTemplate?'.6':'1'};`">
                <span v-if="downloadingTemplate">Downloading…</span>
                <span v-else>📥 Download Template</span>
              </button>

              <input ref="fileInput" type="file" accept=".xlsx,.xls" style="display:none;" @change="onFileSelected" />
              <button @click="openFilePicker" :disabled="importingActuals"
                style="display:flex;align-items:center;gap:8px;padding:10px 18px;border-radius:8px;
                       border:1px solid var(--fv-gold-border);cursor:pointer;font-size:13px;font-weight:700;
                       transition:opacity .15s;"
                :style="`background:var(--fv-gold-dim);color:var(--fv-gold);opacity:${importingActuals?'.6':'1'};`">
                📤 Upload Actuals
              </button>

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

              <!-- Save -->
              <button @click="submitActuals" :disabled="saving"
                style="display:flex;align-items:center;gap:8px;padding:10px 24px;border-radius:8px;border:none;
                       cursor:pointer;font-size:14px;font-weight:700;transition:opacity .15s;"
                :style="`background:var(--fv-blue);color:#fff;opacity:${saving?'.6':'1'};`">
                <span v-if="saving">Saving…</span>
                <span v-else>💾 Save Actuals</span>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ FLASH ══════════════════════════════════════════════════════════ -->
      <div v-if="$page.props.flash?.success"
        style="margin:16px 24px;padding:12px 18px;border-radius:8px;font-size:13px;
               background:rgba(34,197,94,.15);color:var(--zv-green, #4ade80);border:1px solid rgba(34,197,94,.3);">
        ✓ {{ $page.props.flash.success }}
      </div>

      <div v-if="importNotice.message"
        style="margin:16px 24px;padding:12px 18px;border-radius:8px;font-size:13px;"
        :style="importNotice.type === 'error'
          ? 'background:rgba(248,113,113,.12);color:var(--zv-red, #f87171);border:1px solid rgba(248,113,113,.35);'
          : 'background:rgba(34,197,94,.15);color:var(--zv-green, #4ade80);border:1px solid rgba(34,197,94,.3);'">
        {{ importNotice.type === 'error' ? '✗' : '✓' }} {{ importNotice.message }}
      </div>

      <div class="max-w-full px-6 py-6">

        <!-- ══ MONTHS NOT ENDED ══════════════════════════════════════════════ -->
        <div v-if="notEndedLabels.length" data-test="months-not-ended"
          style="margin-bottom:16px;padding:10px 18px;border-radius:8px;font-size:13px;
                 background:rgba(186,117,23,.12);color:var(--fv-gold);border:1px solid rgba(186,117,23,.35);">
          🔒 Actuals can only be entered for months that have ended. Locked for now:
          <strong>{{ notEndedLabels.join(', ') }}</strong>
        </div>

        <!-- ══ INFO CARD ═════════════════════════════════════════════════════ -->
        <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;
                    padding:14px 20px;margin-bottom:20px;display:flex;align-items:flex-start;gap:12px;">
          <span style="font-size:20px;">ℹ️</span>
          <div>
            <p style="font-size:13px;color:var(--fv-text-primary);font-weight:600;margin:0 0 4px;">
              How Modified Plans use Actuals
            </p>
            <p style="font-size:12px;color:var(--fv-text-muted);margin:0;line-height:1.7;">
              <strong style="color:var(--fv-gold);">Modified Q1</strong> locks Jan–Mar as actuals + Apr–Dec from Master. &nbsp;·&nbsp;
              <strong style="color:var(--fv-gold);">Modified Q2</strong> locks Jan–Jun as actuals + Jul–Dec from Modified Q1. &nbsp;·&nbsp;
              <strong style="color:var(--fv-gold);">Modified Q3</strong> locks Jan–Sep as actuals + Oct–Dec from Modified Q2.
            </p>
          </div>
        </div>

        <!-- ══ EXCEL IMPORT CARD ════════════════════════════════════════════ -->
        <div style="background:var(--fv-bg-card);border:1px solid var(--fv-border);border-radius:10px;
                    padding:14px 20px;margin-bottom:20px;">
          <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;">
            <div>
              <p style="font-size:13px;color:var(--fv-text-primary);font-weight:700;margin:0 0 4px;">
                Excel Import / Export
              </p>
              <p style="font-size:12px;color:var(--fv-text-muted);margin:0;line-height:1.7;">
                Download the protected template, fill the white month cells offline, then upload it to bulk-update actual values.
              </p>
            </div>
            <button @click="startImport" :disabled="!selectedFile || importingActuals"
              style="display:flex;align-items:center;gap:8px;padding:9px 20px;border-radius:8px;border:none;
                     cursor:pointer;font-size:13px;font-weight:700;transition:opacity .15s;"
              :style="`background:var(--fv-blue);color:#fff;opacity:${(!selectedFile || importingActuals)?'.55':'1'};`">
              <span v-if="importingActuals">Importing…</span>
              <span v-else>Start Import</span>
            </button>
          </div>

          <div v-if="selectedFile"
            style="margin-top:12px;display:flex;align-items:center;justify-content:space-between;gap:12px;
                   padding:10px 12px;border-radius:8px;background:var(--fv-bg);border:1px solid var(--fv-border);">
            <div style="min-width:0;">
              <p style="font-size:13px;color:var(--fv-text-primary);font-weight:600;margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                {{ selectedFile.name }}
              </p>
              <p style="font-size:11px;color:var(--fv-text-muted);margin-top:2px;">
                {{ fileSizeLabel(selectedFile.size) }}
              </p>
            </div>
            <button @click="removeSelectedFile" :disabled="importingActuals"
              style="width:28px;height:28px;border-radius:999px;border:1px solid var(--fv-border);
                     background:transparent;color:var(--fv-text-muted);cursor:pointer;font-size:18px;line-height:1;">
              ×
            </button>
          </div>

          <div v-if="importPanelVisible"
            style="margin-top:12px;border-radius:8px;border:1px solid var(--fv-border);background:var(--fv-bg);overflow:hidden;">
            <div style="height:4px;background:rgba(72,196,216,.15);">
              <div :style="`height:4px;width:${importProgress}%;background:var(--fv-cyan);transition:width .2s;`"></div>
            </div>
            <div style="padding:12px 14px;">
              <p style="font-size:12px;font-weight:700;color:var(--fv-text-primary);margin:0 0 8px;">
                Import Queue
              </p>
              <div v-for="step in importSteps" :key="step.key"
                style="display:flex;align-items:center;gap:8px;font-size:12px;margin-top:6px;"
                :style="`color:${stepStatusColor(step.status)};`">
                <span>{{ stepStatusIcon(step.status) }}</span>
                <span>{{ step.label }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- ══ TABS ══════════════════════════════════════════════════════════ -->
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
             TAB 1 — P&L
             ════════════════════════════════════════════════════════════════ -->
        <div v-show="activeTab === 'pl'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);
                 border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);
                      display:flex;align-items:center;justify-content:space-between;">
            <div>
              <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Income Statement (P&L) — Actuals</p>
              <p style="font-size:12px;color:var(--fv-blue);margin-top:2px;">
                All figures in {{ plan.study_currency }} · {{ granularity }} view
              </p>
            </div>
            <button @click="setAllGroups(!allExpanded)"
              style="font-size:12px;color:var(--fv-text-muted);background:var(--fv-bg);
                     border:1px solid var(--fv-border);border-radius:6px;padding:5px 12px;cursor:pointer;">
              {{ allExpanded ? '▲ Collapse All' : '▼ Expand All' }}
            </button>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1700px':''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:270px;min-width:270px;text-transform:uppercase;letter-spacing:.05em;">
                    Line Item
                  </th>
                  <th v-for="col in displayCols" :key="col.key"
                    style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;
                           white-space:nowrap;min-width:115px;color:var(--fv-gold);">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in plRows" :key="ri">

                  <!-- Spacer -->
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayCols.length"></td></tr>

                  <!-- Section header -->
                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="1+displayCols.length"
                      style="padding:8px 20px;font-size:11px;font-weight:800;
                             text-transform:uppercase;letter-spacing:.1em;color:var(--fv-blue);">
                      {{ row.label }}
                    </td>
                  </tr>

                  <!-- Collapsible group header -->
                  <tr v-else-if="row.groupHeader"
                    @click="toggleGroup(row.groupKey)"
                    style="cursor:pointer;border-bottom:1px solid var(--fv-border);"
                    :style="`background:${expandedGroups[row.groupKey]?'rgba(20,144,168,.1)':'rgba(20,144,168,.06)'};`">
                    <td style="padding:9px 20px;font-size:13px;font-weight:700;
                               position:sticky;left:0;z-index:5;"
                      :style="`background:${expandedGroups[row.groupKey]?'rgba(20,144,168,.1)':'rgba(20,144,168,.06)'};
                               color:var(--fv-blue);`">
                      {{ expandedGroups[row.groupKey] ? '▾' : '▸' }} {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="padding:9px 16px;text-align:right;font-size:12px;font-weight:700;font-family:monospace;"
                      :style="`color:${numColor(getGroupTotal(row, col))};`">
                      {{ fmt(getGroupTotal(row, col)) }}
                    </td>
                  </tr>

                  <!-- Detail row (under collapsible group) — editable -->
                  <tr v-else-if="row.detail && expandedGroups[row.groupKey]"
                    style="border-bottom:1px solid rgba(255,255,255,.04);">
                    <td style="padding:6px 20px 6px 36px;font-size:12px;color:var(--fv-text-muted);
                               position:sticky;left:0;background:var(--fv-bg-card);z-index:1;">
                      {{ row.label }}
                      <span v-if="row.is_new_customer_slot && row.slot" style="margin-left:6px;">
                        <input v-model="newCustomerNames[row.slot]" :placeholder="`Assign name…`"
                          style="background:transparent;border:none;border-bottom:1px solid var(--fv-gold);
                                 color:var(--fv-gold);font-size:11px;padding:1px 3px;width:160px;outline:none;" />
                      </span>
                    </td>
                    <td v-for="col in displayCols" :key="col.key" style="padding:4px 6px;text-align:right;">
                      <template v-if="col.key === 'annual'">
                        <span style="font-size:12px;font-weight:700;font-family:monospace;color:var(--fv-gold);">
                          {{ fmt(rowAnnualRev(row)) }}
                        </span>
                      </template>
                      <template v-else>
                        <div style="display:flex;align-items:center;gap:2px;">
                          <input type="number" min="0" step="any"
                            :disabled="!isMonthOpen(col.idx)"
                            :title="isMonthOpen(col.idx) ? '' : 'This month has not ended yet — actuals can only be entered for finished months.'"
                            :class="isMonthOpen(col.idx) ? '' : 'month-not-ended'"
                            :value="getRevMonth(row, col.idx)"
                            @change="setRevMonth(row, col.idx, $event.target.value)"
                            v-bind="inputStyle" />
                          <button v-if="isMonthOpen(col.idx)"
                            @click="repeatRevRight(row, col.idx)"
                            :title="`Repeat ${monthLabels[col.idx]} value across all remaining months`"
                            style="font-size:10px;color:var(--fv-text-muted);background:none;border:none;
                                   cursor:pointer;padding:0 2px;line-height:1;white-space:nowrap;"
                            onmouseover="this.style.color='var(--fv-cyan)'"
                            onmouseout="this.style.color='var(--fv-text-muted)'">···</button>
                        </div>
                      </template>
                    </td>
                  </tr>

                  <!-- Flat service item row — editable (by_service mode + by_customer sons) -->
                  <tr v-else-if="row.editable"
                    style="border-bottom:1px solid rgba(255,255,255,.04);">
                    <td style="padding:7px 20px 7px 28px;font-size:13px;font-weight:500;
                               color:var(--fv-text-primary);position:sticky;left:0;
                               background:var(--fv-bg-card);z-index:1;border-right:1px solid var(--fv-border);">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key" style="padding:4px 6px;">
                      <template v-if="col.key === 'annual'">
                        <span style="display:block;text-align:right;font-size:12px;font-weight:700;
                                     font-family:monospace;padding-right:4px;color:var(--fv-gold);">
                          {{ fmt(rowAnnualRev(row)) }}
                        </span>
                      </template>
                      <template v-else>
                        <div style="display:flex;align-items:center;gap:2px;">
                          <input type="number" min="0" step="any"
                            :disabled="!isMonthOpen(col.idx)"
                            :title="isMonthOpen(col.idx) ? '' : 'This month has not ended yet — actuals can only be entered for finished months.'"
                            :class="isMonthOpen(col.idx) ? '' : 'month-not-ended'"
                            :value="getRevMonth(row, col.idx)"
                            @change="setRevMonth(row, col.idx, $event.target.value)"
                            v-bind="inputStyle" />
                          <button v-if="isMonthOpen(col.idx)" @click="repeatRevRight(row, col.idx)" title="Repeat right"
                            style="font-size:10px;color:var(--fv-text-muted);background:none;border:none;
                                   cursor:pointer;padding:0 2px;line-height:1;"
                            onmouseover="this.style.color='var(--fv-cyan)'"
                            onmouseout="this.style.color='var(--fv-text-muted)'">···</button>
                        </div>
                      </template>
                    </td>
                  </tr>

                  <!-- Expense / manpower editable row -->
                  <tr v-else-if="row.editableSection && (!row.expenseDetail || expandedGroups[row.groupKey])"
                    style="border-bottom:1px solid rgba(255,255,255,.04);">
                    <td style="padding:6px 20px 6px 28px;font-size:12px;color:var(--fv-text-muted);
                               position:sticky;left:0;background:var(--fv-bg-card);z-index:1;">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key" style="padding:4px 6px;">
                      <template v-if="col.key === 'annual'">
                        <span style="display:block;text-align:right;font-size:12px;font-weight:700;
                                     font-family:monospace;padding-right:4px;color:var(--fv-gold);">
                          {{ fmt(rowAnnualSection(row)) }}
                        </span>
                      </template>
                      <template v-else>
                        <div style="display:flex;align-items:center;gap:2px;">
                          <input type="number" min="0" step="any"
                            :disabled="!isMonthOpen(col.idx)"
                            :title="isMonthOpen(col.idx) ? '' : 'This month has not ended yet — actuals can only be entered for finished months.'"
                            :class="isMonthOpen(col.idx) ? '' : 'month-not-ended'"
                            :value="getSectionMonth(row, col.idx)"
                            @change="setSectionMonth(row, col.idx, $event.target.value)"
                            v-bind="inputStyle" />
                          <button v-if="isMonthOpen(col.idx)" @click="repeatSectionRight(row, col.idx)" title="Repeat right"
                            style="font-size:10px;color:var(--fv-text-muted);background:none;border:none;
                                   cursor:pointer;padding:0 2px;line-height:1;"
                            onmouseover="this.style.color='var(--fv-cyan)'"
                            onmouseout="this.style.color='var(--fv-text-muted)'">···</button>
                        </div>
                      </template>
                    </td>
                  </tr>

                  <!-- Corporate Tax — manual cyan input, red label -->
                  <tr v-else-if="row.isTax"
                    style="border-top:1px solid var(--fv-border);background:rgba(248,113,113,.05);">
                    <td style="padding:6px 20px;font-size:13px;font-weight:700;
                               position:sticky;left:0;z-index:5;background:rgba(248,113,113,.05);
                               color:var(--zv-red, #f87171);">
                      {{ row.label }}
                      <span style="font-size:10px;font-weight:400;color:var(--fv-text-muted);margin-left:6px;">
                        (estimated tax per month during the year; replace with the real tax at year end)
                      </span>
                    </td>
                    <td v-for="col in displayCols" :key="col.key" style="padding:4px 6px;">
                      <template v-if="col.key === 'annual'">
                        <span style="display:block;text-align:right;font-size:12px;font-weight:700;
                                     font-family:monospace;padding-right:4px;color:var(--zv-red, #f87171);">
                          {{ fmt(rowAnnualSection(row)) }}
                        </span>
                      </template>
                      <template v-else>
                        <div style="display:flex;align-items:center;gap:2px;">
                          <input type="number" min="0" step="any"
                            :disabled="!isMonthOpen(col.idx)"
                            :title="isMonthOpen(col.idx) ? '' : 'This month has not ended yet — actuals can only be entered for finished months.'"
                            :class="isMonthOpen(col.idx) ? '' : 'month-not-ended'"
                            :value="getSectionMonth(row, col.idx)"
                            @change="setSectionMonth(row, col.idx, $event.target.value)"
                            style="width:100%;padding:4px 6px;text-align:right;border-radius:5px;border:none;
                                   background:rgba(248,113,113,.12);color:var(--zv-red, #f87171);
                                   font-size:12px;font-weight:600;font-family:monospace;outline:none;" />
                          <button v-if="isMonthOpen(col.idx)" @click="repeatSectionRight(row, col.idx)" title="Repeat right"
                            style="font-size:10px;color:var(--fv-text-muted);background:none;border:none;
                                   cursor:pointer;padding:0 2px;line-height:1;"
                            onmouseover="this.style.color='var(--zv-red, #f87171)'"
                            onmouseout="this.style.color='var(--fv-text-muted)'">···</button>
                        </div>
                      </template>
                    </td>
                  </tr>

                  <!-- Calculated total row — gold, read-only -->
                  <tr v-else-if="row.isTotal || row.isSubtotal"
                    :style="`background:${row.isTotal?'rgba(186,117,23,.08)':'transparent'};
                             border-top:${row.isTotal?'2px solid var(--fv-gold)':'1px solid var(--fv-border)'};`">
                    <td style="padding:10px 20px;font-size:13px;font-weight:700;
                               position:sticky;left:0;z-index:5;"
                      :style="`color:var(--fv-gold);background:${row.isTotal?'rgba(186,117,23,.08)':'var(--fv-bg-card)'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="padding:10px 16px;text-align:right;font-size:12px;font-weight:700;font-family:monospace;">
                      <span :style="`color:${totalColor(getCalc(row.calcKey, col), row)};`">
                        {{ fmt(getCalc(row.calcKey, col)) }}
                      </span>
                    </td>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             TAB 2 — CASH COLLECTIONS
             ════════════════════════════════════════════════════════════════ -->
        <div v-show="activeTab === 'cash'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);
                 border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Cash Flow Statement — Actuals</p>
            <p style="font-size:12px;color:var(--fv-blue);margin-top:2px;">
              All figures in {{ plan.study_currency }} · {{ granularity }} view
            </p>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1700px':''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:270px;min-width:270px;text-transform:uppercase;letter-spacing:.05em;">
                    Cash Line Item
                  </th>
                  <th v-for="col in displayCols" :key="col.key"
                    style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;
                           white-space:nowrap;min-width:115px;color:var(--fv-gold);">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in cashRows" :key="ri">

                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayCols.length"></td></tr>

                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="1+displayCols.length"
                      style="padding:8px 20px;font-size:11px;font-weight:800;
                             text-transform:uppercase;letter-spacing:.1em;color:var(--fv-blue);">
                      {{ row.label }}
                    </td>
                  </tr>

                  <tr v-else-if="row.isTotal"
                    style="background:rgba(186,117,23,.08);border-top:2px solid var(--fv-gold);">
                    <td style="padding:10px 20px;font-size:13px;font-weight:700;color:var(--fv-gold);
                               position:sticky;left:0;background:rgba(186,117,23,.08);z-index:5;">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="padding:10px 16px;text-align:right;font-size:12px;font-weight:700;font-family:monospace;">
                      <span :style="`color:${cfTotalColor(getCashCalc(row.calcKey, col), row.sign)};`">
                        {{ fmt(getCashCalc(row.calcKey, col)) }}
                      </span>
                    </td>
                  </tr>

                  <!-- Editable cash line -->
                  <tr v-else
                    style="border-bottom:1px solid rgba(255,255,255,.04);">
                    <td style="padding:6px 20px 6px 28px;font-size:12px;color:var(--fv-text-muted);
                               position:sticky;left:0;background:var(--fv-bg-card);z-index:1;">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key" style="padding:4px 6px;">
                      <template v-if="col.key === 'annual'">
                        <span style="display:block;text-align:right;font-size:12px;font-weight:700;
                                     font-family:monospace;padding-right:4px;color:var(--fv-gold);">
                          {{ fmt(rowAnnualSection(row)) }}
                        </span>
                      </template>
                      <template v-else>
                        <div style="display:flex;align-items:center;gap:2px;">
                          <input type="number" min="0" step="any"
                            :disabled="!isMonthOpen(col.idx)"
                            :title="isMonthOpen(col.idx) ? '' : 'This month has not ended yet — actuals can only be entered for finished months.'"
                            :class="isMonthOpen(col.idx) ? '' : 'month-not-ended'"
                            :value="getSectionMonth(row, col.idx)"
                            @change="setSectionMonth(row, col.idx, $event.target.value)"
                            v-bind="inputStyle" />
                          <button v-if="isMonthOpen(col.idx)" @click="repeatSectionRight(row, col.idx)" title="Repeat right"
                            style="font-size:10px;color:var(--fv-text-muted);background:none;border:none;
                                   cursor:pointer;padding:0 2px;line-height:1;"
                            onmouseover="this.style.color='var(--fv-cyan)'"
                            onmouseout="this.style.color='var(--fv-text-muted)'">···</button>
                        </div>
                      </template>
                    </td>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             TAB 3 — BALANCE SHEET
             ════════════════════════════════════════════════════════════════ -->
        <div v-show="activeTab === 'bs'"
          style="background:var(--fv-bg-card);border:1px solid var(--fv-border);
                 border-radius:0 0 12px 12px;overflow:hidden;margin-bottom:20px;">

          <div style="padding:14px 20px;border-bottom:1px solid var(--fv-border);">
            <p style="font-size:14px;font-weight:700;color:var(--fv-text-primary);">Balance Sheet — Actuals (End of Month)</p>
            <p style="font-size:12px;color:var(--fv-blue);margin-top:2px;">
              All figures in {{ plan.study_currency }} · {{ granularity }} view
            </p>
          </div>

          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1700px':''">
              <thead>
                <tr style="background:var(--fv-bg);">
                  <th style="text-align:left;font-size:11px;color:var(--fv-text-muted);padding:10px 20px;
                             position:sticky;left:0;background:var(--fv-bg);z-index:10;
                             width:270px;min-width:270px;text-transform:uppercase;letter-spacing:.05em;">
                    Balance Sheet Item
                  </th>
                  <th v-for="col in displayCols" :key="col.key"
                    style="text-align:right;font-size:13px;font-weight:700;padding:10px 16px;
                           white-space:nowrap;min-width:115px;color:var(--fv-gold);">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in bsTableRows" :key="ri">

                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayCols.length"></td></tr>

                  <tr v-else-if="row.section" style="background:var(--fv-bg);">
                    <td :colspan="1+displayCols.length"
                      style="padding:8px 20px;font-size:11px;font-weight:800;
                             text-transform:uppercase;letter-spacing:.1em;color:var(--fv-blue);">
                      {{ row.label }}
                    </td>
                  </tr>

                  <!-- Total row -->
                  <tr v-else-if="row.isTotal"
                    style="background:rgba(186,117,23,.08);border-top:2px solid var(--fv-gold);">
                    <td style="padding:10px 20px;font-size:13px;font-weight:700;color:var(--fv-gold);
                               position:sticky;left:0;background:rgba(186,117,23,.08);z-index:5;">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="padding:10px 16px;text-align:right;font-size:12px;font-weight:700;font-family:monospace;">
                      <span :style="`color:${totalColor(getBSCalc(row.calcKey, col), {alwaysGold:true})};`">
                        {{ fmt(getBSCalc(row.calcKey, col)) }}
                      </span>
                    </td>
                  </tr>

                  <!-- Balance check row -->
                  <tr v-else-if="row.isCheck"
                    style="border-top:2px solid var(--fv-border);">
                    <td style="padding:10px 20px;font-size:12px;font-weight:700;color:var(--fv-text-muted);
                               position:sticky;left:0;background:var(--fv-bg-card);z-index:5;">
                      Balance Check
                    </td>
                    <td v-for="col in displayCols" :key="col.key"
                      style="padding:10px 16px;text-align:right;font-size:12px;font-weight:700;">
                      <span v-if="col.key === 'annual'"
                        :style="`color:${bsIsBalanced(11)?'var(--zv-green, #4ade80)':'var(--zv-red, #f87171)'};`">
                        {{ bsIsBalanced(11) ? '✓ Balanced' : '✗ Off' }}
                      </span>
                      <span v-else
                        :style="`color:${bsIsBalanced(col.idx)?'var(--zv-green, #4ade80)':'var(--zv-red, #f87171)'};font-size:16px;`">
                        {{ bsIsBalanced(col.idx) ? '✓' : '✗' }}
                      </span>
                    </td>
                  </tr>

                  <!-- Editable BS line -->
                  <tr v-else
                    style="border-bottom:1px solid rgba(255,255,255,.04);">
                    <td style="padding:6px 20px 6px 28px;font-size:12px;color:var(--fv-text-muted);
                               position:sticky;left:0;background:var(--fv-bg-card);z-index:1;">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayCols" :key="col.key" style="padding:4px 6px;">
                      <template v-if="col.key === 'annual'">
                        <span style="display:block;text-align:right;font-size:12px;font-weight:700;
                                     font-family:monospace;padding-right:4px;color:var(--fv-gold);">
                          {{ fmt(getBSMonth(row, 11)) }}
                        </span>
                      </template>
                      <template v-else>
                        <div style="display:flex;align-items:center;gap:2px;">
                          <input type="number" min="0" step="any"
                            :disabled="!isMonthOpen(col.idx)"
                            :title="isMonthOpen(col.idx) ? '' : 'This month has not ended yet — actuals can only be entered for finished months.'"
                            :class="isMonthOpen(col.idx) ? '' : 'month-not-ended'"
                            :value="getBSMonth(row, col.idx)"
                            @change="setBSMonth(row, col.idx, $event.target.value)"
                            v-bind="inputStyle" />
                          <button v-if="isMonthOpen(col.idx)" @click="repeatBSRight(row, col.idx)" title="Repeat right"
                            style="font-size:10px;color:var(--fv-text-muted);background:none;border:none;
                                   cursor:pointer;padding:0 2px;line-height:1;"
                            onmouseover="this.style.color='var(--fv-cyan)'"
                            onmouseout="this.style.color='var(--fv-text-muted)'">···</button>
                        </div>
                      </template>
                    </td>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Bottom save -->
        <div style="display:flex;justify-content:flex-end;margin-top:24px;">
          <button @click="submitActuals" :disabled="saving"
            style="display:flex;align-items:center;gap:8px;padding:12px 32px;border-radius:8px;border:none;
                   cursor:pointer;font-size:14px;font-weight:700;transition:opacity .15s;"
            :style="`background:var(--fv-blue);color:#fff;opacity:${saving?'.6':'1'};`">
            <span v-if="saving">Saving…</span>
            <span v-else>💾 Save Actuals</span>
          </button>
        </div>

      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PlanNav from '@/Components/Study/PlanNav.vue'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:      Object,
  plan:         Object,
  monthLabels:  Array,
  revenueRows:  Array,   // service_header | customer | service_item rows
  manpowerRows: Array,   // [{ entity_key, label, cost_center, planned[12], months[12] }]
  expenseRows:  Array,   // [{ entity_key, label, cost_center, tab_type, months[12] }]
  otherRevRows:     Array,   // [{ entity_key, label, months[12] }]
  otherRevCostRows: Array,   // [{ entity_key, label, cost_center, months[12] }]
  cashRows:     Array,   // [{ entity_key, label, cf_key, months[12] }]
  bsRows:       Array,   // [{ entity_key, label, bs_section, months[12] }]
  bonusRows:    Array,   // [{ entity_key, label, department_name, title_name, months[12] }]
  planNav:      Object,
  hasRouAssets: { type: Boolean, default: false },   // company has ROU assets in its Opening Balances
  hasLeases:    { type: Boolean, default: false },   // company has lease liabilities in its Opening Balances
  openMonths:   { type: Array, default: null },   // month indexes (0-11) that have ended; null = all
})

// ── UI State ──────────────────────────────────────────────────────────────────
const activeTab     = ref('pl')
const granularity   = ref('Monthly')
const saving        = ref(false)
const expandedGroups = reactive({})
const allExpanded = computed(() => {
  const v = Object.values(expandedGroups)
  return v.length > 0 && v.every(Boolean)
})
function setAllGroups(open) {
  Object.keys(expandedGroups).forEach(k => { expandedGroups[k] = open })
}
const newCustomerNames = reactive({})
const fileInput = ref(null)
const selectedFile = ref(null)
const downloadingTemplate = ref(false)
const importingActuals = ref(false)
const importPanelVisible = ref(false)
const importProgress = ref(0)
const importNotice = reactive({ type: '', message: '' })
const importSteps = reactive([
  { key: 'upload', label: 'Upload workbook', status: 'pending' },
  { key: 'process', label: 'Validate and process rows', status: 'pending' },
  { key: 'save', label: 'Save actual values', status: 'pending' },
])

const tabs = [
  { key: 'pl',   label: '📊 P&L' },
  { key: 'cash', label: '💰 Cash Flow' },
  { key: 'bs',   label: '🏦 Balance Sheet' },
]

const templateDownloadUrl = computed(() =>
  `/api/companies/${props.company.id}/plans/${props.plan.id}/actuals/template/download`
)
const templateImportUrl = computed(() =>
  `/api/companies/${props.company.id}/plans/${props.plan.id}/actuals/template/import`
)

function setImportStep(key, status) {
  const step = importSteps.find(item => item.key === key)
  if (step) step.status = status
}

function resetImportSteps() {
  importSteps.forEach(step => { step.status = 'pending' })
  importProgress.value = 0
}

function stepStatusIcon(status) {
  if (status === 'done') return '✓'
  if (status === 'active') return '…'
  if (status === 'error') return '✗'
  return '○'
}

function stepStatusColor(status) {
  if (status === 'done') return 'var(--zv-green, #4ade80)'
  if (status === 'active') return 'var(--fv-cyan)'
  if (status === 'error') return 'var(--zv-red, #f87171)'
  return 'var(--fv-text-muted)'
}

function fileSizeLabel(bytes) {
  if (!bytes) return '0 KB'
  const units = ['B', 'KB', 'MB', 'GB']
  const exponent = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1)
  return `${(bytes / Math.pow(1024, exponent)).toFixed(exponent === 0 ? 0 : 1)} ${units[exponent]}`
}

function openFilePicker() {
  fileInput.value?.click()
}

function onFileSelected(event) {
  const file = event.target.files?.[0]
  if (!file) return

  selectedFile.value = file
  importPanelVisible.value = false
  resetImportSteps()
  importNotice.message = ''
  importNotice.type = ''
}

function removeSelectedFile() {
  if (importingActuals.value) return
  selectedFile.value = null
  importPanelVisible.value = false
  resetImportSteps()
  if (fileInput.value) fileInput.value.value = ''
}

function downloadFilename(disposition) {
  const fallback = `${props.company.name}_${props.plan.name}_actuals_template`
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '') + '.xlsx'

  const match = disposition?.match(/filename="?([^"]+)"?/i)
  return match?.[1] ?? fallback
}

async function downloadTemplate() {
  if (downloadingTemplate.value) return

  downloadingTemplate.value = true
  importNotice.message = ''
  importNotice.type = ''

  try {
    const response = await axios.get(templateDownloadUrl.value, { responseType: 'blob' })
    const url = window.URL.createObjectURL(new Blob([response.data]))
    const link = document.createElement('a')
    link.href = url
    link.download = downloadFilename(response.headers['content-disposition'])
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(url)
  } catch (error) {
    importNotice.type = 'error'
    importNotice.message = error?.response?.data?.message ?? 'Could not download the actuals template.'
  } finally {
    downloadingTemplate.value = false
  }
}

async function startImport() {
  if (!selectedFile.value || importingActuals.value) return

  importingActuals.value = true
  importPanelVisible.value = true
  importNotice.message = ''
  importNotice.type = ''
  resetImportSteps()
  setImportStep('upload', 'active')

  const formData = new FormData()
  formData.append('file', selectedFile.value)

  try {
    const response = await axios.post(templateImportUrl.value, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
      onUploadProgress: event => {
        if (!event.total) return
        importProgress.value = Math.min(35, Math.round((event.loaded / event.total) * 35))
      },
    })

    setImportStep('upload', 'done')
    setImportStep('process', 'done')
    setImportStep('save', 'done')
    importProgress.value = 100
    importNotice.type = 'success'
    importNotice.message = `${response.data.message} ${response.data.imported_rows} rows updated.`
    window.dispatchEvent(new CustomEvent('actuals-imported', {
      detail: { companyId: props.company.id, planId: props.plan.id },
    }))
    selectedFile.value = null
    if (fileInput.value) fileInput.value.value = ''
    router.reload({ preserveScroll: true })
  } catch (error) {
    setImportStep('upload', importProgress.value > 0 ? 'done' : 'error')
    setImportStep('process', 'error')
    setImportStep('save', 'pending')
    importProgress.value = Math.max(importProgress.value, 35)
    importNotice.type = 'error'
    importNotice.message = error?.response?.data?.errors?.[0]
      ?? error?.response?.data?.message
      ?? 'Could not import actuals from the selected workbook.'
  } finally {
    importingActuals.value = false
  }
}

// ── Display columns ───────────────────────────────────────────────────────────
const displayCols = computed(() => {
  if (granularity.value === 'Annual') {
    return [{ key: 'annual', label: 'Annual Total', idx: null }]
  }
  return [
    ...props.monthLabels.map((label, idx) => ({ key: `m${idx}`, label, idx })),
    { key: 'annual', label: 'Annual', idx: null },
  ]
})

// ── Input style (shared) ──────────────────────────────────────────────────────
// A month can only receive actuals once it has ended (e.g. December cannot be filled during December).
function isMonthOpen(idx) {
  return props.openMonths === null || props.openMonths === undefined || props.openMonths.includes(idx)
}

const notEndedLabels = computed(() =>
  (props.monthLabels ?? []).filter((_, i) => !isMonthOpen(i))
)

const inputStyle = {
  type: 'number',
  style: `width:100%;padding:4px 6px;text-align:right;border-radius:5px;border:none;
          background:rgba(72,196,216,.1);color:var(--fv-cyan);
          font-size:12px;font-weight:600;font-family:monospace;outline:none;`,
}

// ═════════════════════════════════════════════════════════════════════════════
//  REVENUE DATA — deep clone so we can mutate
// ═════════════════════════════════════════════════════════════════════════════
const revRows = reactive(
  props.revenueRows.map(r => ({
    ...r,
    months: r.months ? r.months.map(m => ({ ...m })) : [],
  }))
)

// Pre-fill new customer names
props.revenueRows.forEach(row => {
  if (row.is_new_customer && row.new_customer_slot && row.new_customer_name) {
    newCustomerNames[row.new_customer_slot] = row.new_customer_name
  }
})

// Revenue functions all use row._row which is the direct reactive revRows reference
function getRevMonth(row, idx) {
  const r = row._row   // _row set in plRows computed — direct reference into revRows reactive
  return r?.months?.[idx]?.value ?? 0
}

function setRevMonth(row, idx, val) {
  if (!isMonthOpen(idx)) return
  const r = row._row
  if (r && r.months) r.months[idx].value = parseFloat(val) || 0
}

function repeatRevRight(row, fromIdx) {
  const r = row._row
  if (!r || !r.months) return
  const val = r.months[fromIdx]?.value ?? 0
  for (let i = fromIdx + 1; i < 12; i++) {
    if (isMonthOpen(i)) r.months[i].value = val
  }
}

function rowAnnualRev(row) {
  const r = row._row
  if (!r?.months) return 0
  return r.months.reduce((s, m) => s + (parseFloat(m.value) || 0), 0)
}

// ═════════════════════════════════════════════════════════════════════════════
//  SECTION DATA — manpower, expense, otherRev, cash, bs
//  All stored as: sectionData[entity_key][month_idx] = float
// ═════════════════════════════════════════════════════════════════════════════
const sectionData = reactive({})

function initSection(rows) {
  rows.forEach(row => {
    if (!sectionData[row.entity_key]) {
      sectionData[row.entity_key] = [...(row.months ?? Array(12).fill(0))]
    }
  })
}

initSection(props.manpowerRows)
initSection(props.expenseRows)
initSection(props.bonusRows ?? [])
initSection(props.otherRevRows)
initSection(props.otherRevCostRows)
initSection(props.cashRows)
initSection(props.bsRows)

// bs_profit is an inline row not in props.bsRows — init separately
if (!sectionData['bs_profit']) sectionData['bs_profit'] = Array(12).fill(0)

// income_tax is a manual input row — init separately (may arrive pre-filled from saved actuals)
if (!sectionData['income_tax']) {
  // Check if it was saved in expenseRows (section_id=20) and came back from controller
  const savedTax = props.expenseRows?.find(r => r.entity_key === 'income_tax')
  sectionData['income_tax'] = savedTax ? [...(savedTax.months ?? Array(12).fill(0))] : Array(12).fill(0)
}

// ROU Amortization — may arrive in expenseRows or as saved actuals
if (!sectionData['exp_rou_amortization']) {
  const saved = props.expenseRows?.find(r => r.entity_key === 'exp_rou_amortization')
  sectionData['exp_rou_amortization'] = saved ? [...(saved.months ?? Array(12).fill(0))] : Array(12).fill(0)
}

// LT Dividends — may arrive in cashRows
if (!sectionData['cash_lt_dividends']) {
  const saved = props.cashRows?.find(r => r.entity_key === 'cash_lt_dividends')
  sectionData['cash_lt_dividends'] = saved ? [...(saved.months ?? Array(12).fill(0))] : Array(12).fill(0)
}

// Lease Interest — may arrive in cashRows
if (!sectionData['cash_lease_interest']) {
  const saved = props.cashRows?.find(r => r.entity_key === 'cash_lease_interest')
  sectionData['cash_lease_interest'] = saved ? [...(saved.months ?? Array(12).fill(0))] : Array(12).fill(0)
}

// Employee Bonus Payment — cash outflow (section 30)
if (!sectionData['cash_bonus_paid']) {
  const saved = props.cashRows?.find(r => r.entity_key === 'cash_bonus_paid')
  sectionData['cash_bonus_paid'] = saved ? [...(saved.months ?? Array(12).fill(0))] : Array(12).fill(0)
}

function getSectionMonth(row, idx) {
  return sectionData[row.entity_key]?.[idx] ?? 0
}

function setSectionMonth(row, idx, val) {
  if (!isMonthOpen(idx)) return
  if (!sectionData[row.entity_key]) sectionData[row.entity_key] = Array(12).fill(0)
  sectionData[row.entity_key][idx] = parseFloat(val) || 0
}

function repeatSectionRight(row, fromIdx) {
  if (!sectionData[row.entity_key]) return
  const val = sectionData[row.entity_key][fromIdx] ?? 0
  for (let i = fromIdx + 1; i < 12; i++) {
    if (isMonthOpen(i)) sectionData[row.entity_key][i] = val
  }
}

function rowAnnualSection(row) {
  return (sectionData[row.entity_key] ?? []).reduce((s, v) => s + (v || 0), 0)
}

// BS uses same sectionData
function getBSMonth(row, idx) { return getSectionMonth(row, idx) }
function setBSMonth(row, idx, val) { setSectionMonth(row, idx, val) }
function repeatBSRight(row, fromIdx) { repeatSectionRight(row, fromIdx) }

// ═════════════════════════════════════════════════════════════════════════════
//  P&L COMPUTED TOTALS
//  All auto-calculated from the reactive sectionData + revRows
// ═════════════════════════════════════════════════════════════════════════════

// Sum revenue for a given month from all data rows in revRows
function revMonthSum(m) {
  return revRows
    .filter(r => r.type === 'customer' || r.type === 'service_item')
    .reduce((s, r) => s + (parseFloat(r.months?.[m]?.value) || 0), 0)
}

// Sum a set of rows for month m
function sectionSum(rows, m) {
  return rows.reduce((s, r) => s + (sectionData[r.entity_key]?.[m] || 0), 0)
}

// Manpower by cost center for month m
function mpByCC(costCenter, m) {
  return props.manpowerRows
    .filter(r => r.cost_center === costCenter)
    .reduce((s, r) => s + (sectionData[r.entity_key]?.[m] || 0), 0)
}

// Expense by cost center for month m
function expByCC(costCenter, m) {
  return props.expenseRows
    .filter(r => r.cost_center === costCenter)
    .reduce((s, r) => s + (sectionData[r.entity_key]?.[m] || 0), 0)
}

// Computed arrays for every P&L line [0..11]
const calc = computed(() => {
  const arr = (fn) => Array.from({ length: 12 }, (_, m) => fn(m))
  const sum  = (a)  => a.reduce((s, v) => s + v, 0)

  const netRevenue    = arr(m => revMonthSum(m))
  const otherRevNet   = arr(m => sectionSum(props.otherRevRows, m))
  const totalRevenue  = arr(m => netRevenue[m] + otherRevNet[m])

  const cosMp         = arr(m => mpByCC('cost_of_service', m))
  const cosExp        = arr(m => expByCC('cost_of_service', m))
  // Other Revenue Costs — user enters actual costs via dedicated otherRevCostRows
  const otherRevCosts = arr(m => (props.otherRevCostRows ?? []).reduce(
    (s, r) => s + (sectionData[r.entity_key]?.[m] || 0), 0
  ))
  const totalCOS      = arr(m => cosMp[m] + cosExp[m] + otherRevCosts[m])
  const grossProfit   = arr(m => totalRevenue[m] - totalCOS[m])

  const salesMp       = arr(m => mpByCC('sales_marketing', m))
  const salesExp      = arr(m => expByCC('sales_marketing', m))
  const totalSales    = arr(m => salesMp[m] + salesExp[m])

  const adminMp       = arr(m => mpByCC('admin_general', m))
  const adminExp      = arr(m => expByCC('admin_general', m))
  const totalAdmin    = arr(m => adminMp[m] + adminExp[m])

  // Employee Bonus — separate OpEx line (user enters actual bonus paid per month)
  const bonusMonthly  = arr(m => (props.bonusRows ?? []).reduce(
    (s, r) => s + (sectionData[r.entity_key]?.[m] || 0), 0
  ))

  const totalOpex     = arr(m => totalSales[m] + totalAdmin[m] + bonusMonthly[m])
  const ebitda        = arr(m => grossProfit[m] - totalOpex[m])

  // Depreciation — user enters via expense rows (cost_of_service tab_type=fixed_recurring)
  // Shown as its own P&L row read from a dedicated expense row if present
  const depreciation  = arr(m => sectionData['exp_depreciation']?.[m] || 0)
  const ebit          = arr(m => ebitda[m] - depreciation[m])

  // ROU Amortization — non-cash, below depreciation
  const rouAmort      = arr(m => sectionData['exp_rou_amortization']?.[m] || 0)
  const ebitAfterRou  = arr(m => ebit[m] - rouAmort[m])

  // LT Investment Dividends / (Loss) — Other Income, below EBIT
  const ltDividends   = arr(m => sectionData['cash_lt_dividends']?.[m] || 0)

  // Interest — from cash rows (user enters actual interest paid)
  const faLoanInt     = arr(m => sectionData['cash_fa_loan_interest']?.[m] || 0)
  const odaInt        = arr(m => sectionData['cash_oda_interest']?.[m] || 0)
  const leaseInt      = arr(m => sectionData['cash_lease_interest']?.[m] || 0)
  const totalInterest = arr(m => faLoanInt[m] + odaInt[m] + leaseInt[m])
  const ebt           = arr(m => ebitAfterRou[m] + ltDividends[m] - totalInterest[m])

  // Corporate tax — manual input per month
  const incomeTax     = arr(m => sectionData['income_tax']?.[m] || 0)
  const netIncome     = arr(m => ebt[m] - incomeTax[m])

  // Cash totals — now includes all inflow/outflow lines
  const totalInflow   = arr(m =>
    (sectionData['cash_cash_collections']?.[m]      || 0) +
    (sectionData['cash_ob_ar_collected']?.[m]       || 0) +
    (sectionData['cash_nr_collected']?.[m]          || 0) +
    (sectionData['cash_other_rev_cash']?.[m]        || 0) +
    (sectionData['cash_lt_dividends_received']?.[m] || 0) +
    (sectionData['cash_lt_settlement_received']?.[m]|| 0) +
    (sectionData['cash_fa_loan_drawn']?.[m]         || 0) +
    (sectionData['cash_oda_drawdown']?.[m]          || 0) +
    (sectionData['cash_extra_equity']?.[m]          || 0)
  )
  const totalOutflow  = arr(m =>
    (sectionData['cash_bonus_paid']?.[m]           || 0) +
    (sectionData['cash_net_salary_paid']?.[m]      || 0) +
    (sectionData['cash_expenses_paid']?.[m]        || 0) +
    (sectionData['cash_other_rev_cost_paid']?.[m]  || 0) +
    (sectionData['cash_salary_tax_paid']?.[m]      || 0) +
    (sectionData['cash_social_ins_paid']?.[m]      || 0) +
    (sectionData['cash_vat_paid']?.[m]             || 0) +
    (sectionData['cash_corp_tax_paid']?.[m]        || 0) +
    (sectionData['cash_fa_payment']?.[m]           || 0) +
    (sectionData['cash_fa_loan_principal']?.[m]    || 0) +
    (sectionData['cash_fa_loan_interest']?.[m]     || 0) +
    (sectionData['cash_oda_settlement']?.[m]       || 0) +
    (sectionData['cash_oda_interest']?.[m]         || 0) +
    (sectionData['cash_ap_paid']?.[m]              || 0) +
    (sectionData['cash_np_paid']?.[m]              || 0) +
    (sectionData['cash_lease_rent_paid']?.[m]      || 0) +
    (sectionData['cash_lease_interest']?.[m]       || 0) +
    (sectionData['cash_other_creditors_paid']?.[m] || 0) +
    (sectionData['cash_ob_loans_paid']?.[m]        || 0) +
    (sectionData['cash_ob_other_lt_paid']?.[m]     || 0)
  )
  const netCash       = arr(m => totalInflow[m] - totalOutflow[m])

  // BS totals — pure sum of what the user enters. No auto-injection from P&L.
  const totalAssets   = arr(m =>
    (sectionData['bs_lt_investments']?.[m]  || 0) +
    (sectionData['bs_rou_assets']?.[m]      || 0) +
    (sectionData['bs_other_lt_assets']?.[m] || 0) +
    (sectionData['bs_net_fa']?.[m]          || 0) +
    (sectionData['bs_ar']?.[m]              || 0) +
    (sectionData['bs_wht_rec']?.[m]         || 0) +
    (sectionData['bs_notes_receivable']?.[m]|| 0) +
    (sectionData['bs_other_debtors']?.[m]   || 0) +
    (sectionData['bs_cash']?.[m]            || 0)
  )
  const totalLiab     = arr(m =>
    (sectionData['bs_fa_loan']?.[m]          || 0) +
    (sectionData['bs_oda']?.[m]              || 0) +
    (sectionData['bs_lease_liability']?.[m]  || 0) +
    (sectionData['bs_deferred_rev']?.[m]     || 0) +
    (sectionData['bs_ap']?.[m]               || 0) +
    (sectionData['bs_notes_payable']?.[m]    || 0) +
    (sectionData['bs_vat_payable']?.[m]      || 0) +
    (sectionData['bs_salary_tax_pay']?.[m]   || 0) +
    (sectionData['bs_soc_ins_pay']?.[m]      || 0) +
    (sectionData['bs_corp_tax_pay']?.[m]     || 0) +
    (sectionData['bs_other_lt']?.[m]         || 0) +
    (sectionData['bs_other_creditors']?.[m]  || 0)
  )
  const totalEquity   = arr(m =>
    (sectionData['bs_opening_equity']?.[m] || 0) +
    (sectionData['bs_extra_equity']?.[m] || 0) +
    (sectionData['bs_retained']?.[m] || 0) +
    (sectionData['bs_profit']?.[m] || 0)
  )
  const totalLE       = arr(m => totalLiab[m] + totalEquity[m])

  return {
    net_revenue: netRevenue,    other_rev_net: otherRevNet,
    total_revenue: totalRevenue,
    cos_mp: cosMp,              cos_exp: cosExp,
    total_cos: totalCOS,        gross_profit: grossProfit,
    sales_mp: salesMp,          sales_exp: salesExp,
    total_sales: totalSales,
    admin_mp: adminMp,          admin_exp: adminExp,
    total_admin: totalAdmin,
    total_opex: totalOpex,      ebitda,
    bonus_monthly: bonusMonthly,
    depreciation,               rou_amortization: rouAmort,
    ebit,                       lt_dividends: ltDividends,
    fa_loan_interest: faLoanInt,lease_interest: leaseInt,
    total_interest: totalInterest,
    ebt,                        income_tax: incomeTax,
    net_income: netIncome,
    total_inflow: totalInflow,  total_outflow: totalOutflow,
    net_cash: netCash,
    total_assets: totalAssets,  total_liabilities: totalLiab,
    total_equity: totalEquity,  total_le: totalLE,
  }
})

function getCalc(key, col) {
  const arr = calc.value[key]
  if (!arr) return 0
  if (col.key === 'annual') return arr.reduce((s, v) => s + v, 0)
  return arr[col.idx] ?? 0
}

function getCashCalc(key, col) { return getCalc(key, col) }

function getBSCalc(key, col) { return getCalc(key, col) }

function bsIsBalanced(m) {
  const ta = calc.value.total_assets[m] ?? 0
  const le = calc.value.total_le[m]     ?? 0
  return Math.abs(ta - le) < 1.0
}

// Group header total — sum of son rows
function getGroupTotal(row, col) {
  // Revenue group header — sum customer sons by service_item_id
  if (row._revGroupKey) {
    const svcId = row._svcId
    const sons = revRows.filter(r => r.type === 'customer' && r.service_item_id === svcId)
    if (col.key === 'annual') return sons.reduce((s, r) => s + rowAnnualRev({ _row: r }), 0)
    return sons.reduce((s, r) => s + (parseFloat(r.months?.[col.idx]?.value) || 0), 0)
  }
  if (row._calcKey) return getCalc(row._calcKey, col)
  return getCalc(row.calcKey ?? '', col)
}

// ═════════════════════════════════════════════════════════════════════════════
//  P&L ROWS DEFINITION
// ═════════════════════════════════════════════════════════════════════════════
const plRows = computed(() => {
  const rows  = []
  const basis = props.plan.plan_basis

  // ── REVENUE ───────────────────────────────────────────────────────────
  rows.push({ section: true, label: 'Revenue' })

  if (basis === 'by_customer') {
    const grouped = {}
    revRows.forEach(r => {
      if (r.type === 'service_header' && !r.is_new_customer_header) {
        const gKey = 'svc_' + r.service_item_id
        expandedGroups[gKey] = expandedGroups[gKey] ?? true
        grouped[gKey] = { gKey, label: (r.category_name ? r.category_name + ' — ' : '') + r.service_item_name }
        rows.push({ groupHeader: true, groupKey: gKey, label: grouped[gKey].label, _calcKey: null, _revGroupKey: gKey, _svcId: r.service_item_id })
      } else if (r.type === 'service_header' && r.is_new_customer_header) {
        rows.push({ section: true, label: `✦ New Customer ${r.slot}` })
      } else if (r.type === 'customer') {
        const gKey = 'svc_' + r.service_item_id
        rows.push({
          detail: true, groupKey: gKey,
          label: r.customer_name ?? `New Customer ${r.new_customer_slot}`,
          is_new_customer_slot: r.is_new_customer, slot: r.new_customer_slot,
          _row: r,   // direct reactive reference — used by getRevMonth/setRevMonth/repeatRevRight
        })
      }
    })
  } else {
    revRows.filter(r => r.type === 'service_item').forEach(r => {
      rows.push({
        editable: true,
        label: (r.category_name ? r.category_name + ' — ' : '') + r.service_item_name,
        _row: r,   // direct reactive reference
      })
    })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Net Revenue', calcKey: 'net_revenue', isTotal: true, alwaysGold: true })

  // ── OTHER REVENUES ─────────────────────────────────────────────────────
  if (props.otherRevRows.length > 0) {
    rows.push({ spacer: true })
    rows.push({ section: true, label: 'Other Revenues' })
    props.otherRevRows.forEach(r => {
      rows.push({ editableSection: true, label: r.label, entity_key: r.entity_key, _row: r })
    })
    rows.push({ label: 'Total Other Revenue', calcKey: 'other_rev_net', isSubtotal: true })
  }

  rows.push({ spacer: true })
  rows.push({ label: 'Total Revenue', calcKey: 'total_revenue', isTotal: true, alwaysGold: true })
  rows.push({ spacer: true })

  // ── COST OF SERVICE ────────────────────────────────────────────────────
  const cosKey = 'sec_cos'
  expandedGroups[cosKey] = expandedGroups[cosKey] ?? true
  rows.push({ groupHeader: true, groupKey: cosKey, label: 'Cost of Service', calcKey: 'total_cos' })

  props.manpowerRows.filter(r => r.cost_center === 'cost_of_service').forEach(r => {
    rows.push({ expenseDetail: true, groupKey: cosKey, editableSection: true,
      label: '👥 ' + r.label, entity_key: r.entity_key, _row: r })
  })
  props.expenseRows.filter(r => r.cost_center === 'cost_of_service').forEach(r => {
    rows.push({ expenseDetail: true, groupKey: cosKey, editableSection: true,
      label: r.label, entity_key: r.entity_key, _row: r })
  })

  // Other Revenue Cost rows — always COS
  ;(props.otherRevCostRows ?? []).forEach(r => {
    rows.push({ expenseDetail: true, groupKey: cosKey, editableSection: true,
      label: '📦 ' + r.label, entity_key: r.entity_key, _row: r })
  })

  rows.push({ spacer: true })
  rows.push({ label: 'Total Cost of Service', calcKey: 'total_cos', isSubtotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'GROSS PROFIT', calcKey: 'gross_profit', isTotal: true })
  rows.push({ spacer: true })

  // ── SALES & MARKETING ──────────────────────────────────────────────────
  const salesKey = 'sec_sales'
  expandedGroups[salesKey] = expandedGroups[salesKey] ?? true
  rows.push({ groupHeader: true, groupKey: salesKey, label: 'Sales & Marketing Expenses', calcKey: 'total_sales' })

  props.manpowerRows.filter(r => r.cost_center === 'sales_marketing').forEach(r => {
    rows.push({ expenseDetail: true, groupKey: salesKey, editableSection: true,
      label: '👥 ' + r.label, entity_key: r.entity_key, _row: r })
  })
  props.expenseRows.filter(r => r.cost_center === 'sales_marketing').forEach(r => {
    rows.push({ expenseDetail: true, groupKey: salesKey, editableSection: true,
      label: r.label, entity_key: r.entity_key, _row: r })
  })

  rows.push({ spacer: true })
  rows.push({ label: 'Total Sales & Marketing', calcKey: 'total_sales', isSubtotal: true })
  rows.push({ spacer: true })

  // ── ADMIN & GENERAL ────────────────────────────────────────────────────
  const adminKey = 'sec_admin'
  expandedGroups[adminKey] = expandedGroups[adminKey] ?? true
  rows.push({ groupHeader: true, groupKey: adminKey, label: 'Admin & General Expenses', calcKey: 'total_admin' })

  props.manpowerRows.filter(r => r.cost_center === 'admin_general').forEach(r => {
    rows.push({ expenseDetail: true, groupKey: adminKey, editableSection: true,
      label: '👥 ' + r.label, entity_key: r.entity_key, _row: r })
  })
  props.expenseRows.filter(r => r.cost_center === 'admin_general').forEach(r => {
    rows.push({ expenseDetail: true, groupKey: adminKey, editableSection: true,
      label: r.label, entity_key: r.entity_key, _row: r })
  })

  rows.push({ spacer: true })
  rows.push({ label: 'Total Admin & General', calcKey: 'total_admin', isSubtotal: true })
  rows.push({ spacer: true })

  // ── EMPLOYEE BONUS ─────────────────────────────────────────────────────
  if ((props.bonusRows ?? []).length > 0) {
    const bonusKey = 'sec_bonus'
    expandedGroups[bonusKey] = expandedGroups[bonusKey] ?? true
    rows.push({ groupHeader: true, groupKey: bonusKey, label: '🎯 Employee Bonus', calcKey: 'bonus_monthly' })
    props.bonusRows.forEach(r => {
      rows.push({ expenseDetail: true, groupKey: bonusKey, editableSection: true,
        label: (r.department_name ?? '') + (r.title_name ? ' — ' + r.title_name : ''),
        entity_key: r.entity_key, _row: r })
    })
    rows.push({ spacer: true })
    rows.push({ label: 'Total Employee Bonus', calcKey: 'bonus_monthly', isSubtotal: true })
    rows.push({ spacer: true })
  }

  // ── BELOW THE LINE ─────────────────────────────────────────────────────
  rows.push({ label: 'EBITDA',                     calcKey: 'ebitda',        isTotal: true })
  rows.push({ spacer: true })
  // Depreciation — user enters actual depreciation via expense rows (cost_of_service)
  // Shown as a standalone editable row for clarity
  rows.push({ label: 'Depreciation',               calcKey: 'depreciation' })
  // ROU Amortization — non-cash, from Opening Balances ROU assets
  if (props.hasRouAssets) rows.push({
    label:           'ROU Assets Amortization',
    entity_key:      'exp_rou_amortization',
    editableSection:  true,
    _row:             props.expenseRows?.find(r => r.entity_key === 'exp_rou_amortization') ?? {},
  })
  rows.push({ label: 'EBIT',                        calcKey: 'ebit',          isTotal: true })
  rows.push({ spacer: true })

  // ── OTHER INCOME ────────────────────────────────────────────────────────
  rows.push({ section: true, label: 'Other Income' })
  rows.push({
    label:           'LT Investment Dividends / (Loss)',
    entity_key:      'cash_lt_dividends',
    editableSection:  true,
    _row:             props.cashRows?.find(r => r.entity_key === 'cash_lt_dividends') ?? {},
  })
  rows.push({ spacer: true })

  // ── FINANCE COSTS ────────────────────────────────────────────────────────
  rows.push({ section: true, label: 'Finance Costs' })
  // FA Loan Interest — user enters actual interest from cash rows
  rows.push({
    label:          'FA Loan Interest',
    entity_key:     'cash_fa_loan_interest',
    editableSection: true,
    _row:            props.cashRows?.find(r => r.entity_key === 'cash_fa_loan_interest') ?? {},
  })
  // ODA Interest — user enters actual ODA interest from cash rows
  rows.push({
    label:          'ODA Interest Expense',
    entity_key:     'cash_oda_interest',
    editableSection: true,
    _row:            props.cashRows?.find(r => r.entity_key === 'cash_oda_interest') ?? {},
  })
  // Lease Interest — IFRS 16 lease interest from Opening Balances
  if (props.hasLeases) rows.push({
    label:          'Lease Interest Expense (IFRS 16)',
    entity_key:     'cash_lease_interest',
    editableSection: true,
    _row:            props.cashRows?.find(r => r.entity_key === 'cash_lease_interest') ?? {},
  })
  rows.push({ spacer: true })
  rows.push({ label: 'Earnings Before Tax (EBT)',   calcKey: 'ebt',           isTotal: true })
  rows.push({ label: `Corporate Income Tax (${props.plan.corporate_tax_rate}%)`, entity_key: 'income_tax', isTax: true })
  rows.push({ label: 'Net Income (After Tax)',      calcKey: 'net_income',    isTotal: true })

  return rows
})

// ── Group toggle ──────────────────────────────────────────────────────────────
function toggleGroup(key) {
  expandedGroups[key] = !expandedGroups[key]
}

// ═════════════════════════════════════════════════════════════════════════════
//  CASH FLOW ROWS
// ═════════════════════════════════════════════════════════════════════════════
const cashRows = computed(() => {
  const cf   = props.cashRows ?? []
  const find = (key) => cf.find(r => r.entity_key === 'cash_' + key)

  const rows = []

  rows.push({ label: '▲  Cash Inflows', section: true })
  rows.push({ ...find('cash_collections'),       label: 'Cash Collected from Services' })
  rows.push({ ...find('ob_ar_collected'),        label: 'AR Collection — Opening Balance' })
  rows.push({ ...find('nr_collected'),           label: 'Notes Receivable — Opening Balance' })
  if (find('other_debtors_collected'))
    rows.push({ ...find('other_debtors_collected'), label: 'Other Debtors Collected — Opening Balance' })
  rows.push({ ...find('other_rev_cash'),         label: 'Other Revenue Cash Collected' })
  rows.push({ ...find('lt_dividends_received'),  label: 'Dividends from LT Investments' })
  rows.push({ ...find('lt_settlement_received'), label: 'LT Investment Settlement Proceeds' })
  rows.push({ ...find('fa_loan_drawn'),          label: 'Loan Withdrawal — Fixed Assets' })
  rows.push({ ...find('oda_drawdown'),           label: 'ODA / Overdraft Drawdown' })
  rows.push({ ...find('extra_equity'),           label: 'Extra Equity Injection' })
  rows.push({ spacer: true })
  rows.push({ label: 'Total Cash Inflows', calcKey: 'total_inflow', isTotal: true, sign: 'in' })
  rows.push({ spacer: true })

  rows.push({ label: '▼  Cash Outflows', section: true })
  rows.push({ ...find('net_salary_paid'),        label: 'Net Salary Payment' })
  rows.push({ ...(find('bonus_paid') ?? {}), entity_key: 'cash_bonus_paid', label: 'Employee Bonus Payment' })
  rows.push({ ...find('expenses_paid'),          label: 'Operating Expenses Paid' })
  rows.push({ ...find('other_rev_cost_paid'),    label: 'Other Revenue Cost Payments' })
  rows.push({ ...find('salary_tax_paid'),        label: 'Salary Taxes Payment' })
  rows.push({ ...find('social_ins_paid'),        label: 'Social Insurance Payment' })
  rows.push({ ...find('vat_paid'),               label: 'VAT Payment' })
  rows.push({ ...find('corp_tax_paid'),          label: 'Corporate Tax Payment' })
  rows.push({ ...find('fa_payment'),             label: 'Fixed Assets — Supplier Payment' })
  rows.push({ ...find('fa_loan_principal'),      label: 'FA Loan — Principal Installment' })
  rows.push({ ...find('fa_loan_interest'),       label: 'FA Loan — Interest Payment' })
  rows.push({ ...find('oda_settlement'),         label: 'ODA Settlement' })
  rows.push({ ...find('oda_interest'),           label: 'ODA Interest Payment' })
  rows.push({ ...find('ap_paid'),                label: 'Accounts Payable — Opening Balance' })
  rows.push({ ...find('np_paid'),                label: 'Notes Payable — Opening Balance' })
  if (props.hasLeases) {
    rows.push({ ...find('lease_rent_paid'),        label: 'Lease Rent Payments (IFRS 16)' })
    rows.push({ ...find('lease_interest'),         label: 'Lease Interest Payment (IFRS 16)' })
  }
  rows.push({ ...find('other_creditors_paid'),   label: 'Other Creditors — Opening Balance' })
  rows.push({ ...find('ob_loans_paid'),          label: 'Loan Installment — Opening Balance' })
  rows.push({ ...find('ob_other_lt_paid'),       label: 'Other LT Liabilities — Opening Balance' })
  rows.push({ spacer: true })
  rows.push({ label: 'Total Cash Outflows',  calcKey: 'total_outflow', isTotal: true, sign: 'out' })
  rows.push({ spacer: true })
  rows.push({ label: 'Net Cash Movement',    calcKey: 'net_cash',      isTotal: true, sign: 'net' })

  return rows
})

// ═════════════════════════════════════════════════════════════════════════════
//  BALANCE SHEET ROWS
// ═════════════════════════════════════════════════════════════════════════════
const bsTableRows = computed(() => {
  const find = (key) => props.bsRows.find(r => r.entity_key === key)

  return [
    { section: true, label: 'Non-Current Assets' },
    find('bs_lt_investments'),
    find('bs_rou_assets'),
    find('bs_other_lt_assets'),
    find('bs_net_fa'),
    { spacer: true },
    { section: true, label: 'Current Assets' },
    find('bs_ar'),
    find('bs_wht_rec'),
    find('bs_notes_receivable'),
    find('bs_other_debtors'),
    find('bs_cash'),
    { spacer: true },
    { label: 'Total Assets',               calcKey: 'total_assets',     isTotal: true },
    { spacer: true },
    { section: true, label: 'Non-Current Liabilities' },
    find('bs_fa_loan'),
    find('bs_oda'),
    find('bs_lease_liability'),
    find('bs_other_lt'),
    { spacer: true },
    { section: true, label: 'Current Liabilities' },
    find('bs_deferred_rev'),
    find('bs_ap'),
    find('bs_notes_payable'),
    find('bs_vat_payable'),
    find('bs_salary_tax_pay'),
    find('bs_soc_ins_pay'),
    find('bs_corp_tax_pay'),
    find('bs_other_creditors'),
    { spacer: true },
    { label: 'Total Liabilities',          calcKey: 'total_liabilities', isTotal: true },
    { spacer: true },
    { section: true, label: 'Equity' },
    find('bs_opening_equity'),
    find('bs_extra_equity'),
    find('bs_retained'),
    // Profit of Period — user enters the actual net income directly (editable cyan input)
    { entity_key: 'bs_profit', label: 'Profit of the Period (Net Income)', bs_section: 'equity', months: Array(12).fill(0) },
    { label: 'Total Equity',               calcKey: 'total_equity',     isTotal: true },
    { spacer: true },
    { label: 'Total Liabilities + Equity', calcKey: 'total_le',         isTotal: true },
    { spacer: true },
    { isCheck: true },
  ].filter(Boolean)
})

// ═════════════════════════════════════════════════════════════════════════════
//  FORMATTING
// ═════════════════════════════════════════════════════════════════════════════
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
  return n > 0 ? 'var(--fv-blue)' : 'var(--zv-red, #f87171)'
}

function totalColor(v, row) {
  if (row?.alwaysGold) return 'var(--fv-gold)'
  const n = Number(v)
  if (isNaN(n) || n === 0) return 'var(--fv-text-muted)'
  return n > 0 ? 'var(--fv-gold)' : 'var(--zv-red, #f87171)'
}

function cfTotalColor(v, sign) {
  const n = Number(v)
  if (isNaN(n) || n === 0) return 'var(--fv-text-muted)'
  if (sign === 'net') return n >= 0 ? 'var(--fv-blue)' : 'var(--zv-red, #f87171)'
  if (sign === 'out') return 'var(--zv-red, #f87171)'
  return 'var(--fv-blue)'
}

// ═════════════════════════════════════════════════════════════════════════════
//  SAVE
// ═════════════════════════════════════════════════════════════════════════════
function submitActuals() {
  if (saving.value) return
  saving.value = true

  // ── Revenue entries ──────────────────────────────────────────────────────
  const revenue = revRows
    .filter(r => r.type === 'customer' || r.type === 'service_item')
    .map(r => ({
      customer_id:       r.customer_id     ?? null,
      service_item_id:   r.service_item_id,
      is_new_customer:   r.is_new_customer  ?? false,
      new_customer_slot: r.new_customer_slot ?? 0,
      new_customer_name: r.is_new_customer
        ? (newCustomerNames[r.new_customer_slot] || r.new_customer_name || null)
        : null,
      months: r.months.map(m => ({
        quantity: parseFloat(m.quantity) || 0,
        value:    parseFloat(m.value)    || 0,
      })),
    }))

  // ── Section entries (manpower=10, expense=20, cash/otherRev=30, bs=40) ──
  const sections = []
  const seen = new Set()

  // Each (section, key) pair is sent once, even if a row appears in two lists.
  const pushSection = (sectionId, key) => {
    const id = sectionId + ':' + key
    if (seen.has(id)) return
    seen.add(id)
    sections.push({
      section_id: sectionId,
      entity_key: key,
      months:     sectionData[key] ?? Array(12).fill(0),
    })
  }

  const addSection = (rows, sectionId) => {
    rows.forEach(row => {
      if (!row.entity_key) return
      pushSection(sectionId, row.entity_key)
    })
  }

  addSection(props.manpowerRows,     10)
  addSection(props.expenseRows,      20)
  addSection(props.bonusRows ?? [],  20)  // employee bonus — P&L recognition per dept/title
  addSection(props.otherRevCostRows, 20)  // other revenue costs saved as section_id=20 (expense)
  addSection(props.otherRevRows,     30)
  addSection(props.cashRows,     30)
  addSection(props.bsRows,       40)

  // Inline / manual rows that are not part of the lists above
  pushSection(40, 'bs_profit')              // Balance Sheet — profit of the period
  pushSection(20, 'income_tax')             // P&L — manual corporate tax
  pushSection(30, 'cash_bonus_paid')        // Cash — employee bonus payment
  pushSection(20, 'exp_rou_amortization')   // P&L — ROU amortization (non-cash)
  pushSection(30, 'cash_lt_dividends')      // P&L other income / cash inflow
  pushSection(30, 'cash_lease_interest')    // P&L finance cost / cash outflow

  router.post(
    `/companies/${props.company.id}/plans/${props.plan.id}/actuals`,
    { revenue, sections },
    {
      preserveScroll: true,
      onFinish: () => { saving.value = false },
    }
  )
}
</script>

<style scoped>
.month-not-ended { opacity: .35; cursor: not-allowed; }
</style>
