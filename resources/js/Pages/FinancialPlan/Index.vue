<template>
  <Head :title="`Financial Annual Plans — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen fv-bg" :class="{ 'fv-ro-create': !canDo('create'), 'fv-ro-edit': !canDo('edit'), 'fv-ro-delete': !canDo('delete') }">

      <!-- ══ PAGE HEADER ══════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

          <Link :href="route('companies.show', company.id)"
            class="inline-flex items-center gap-2 text-sm fv-text-muted hover:fv-text-primary transition-colors mb-4">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to {{ company.name }}
          </Link>

          <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--fv-gold);">
            {{ company.name }} · Financial Annual Plan
          </p>

          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
              <div class="fv-avatar">{{ company.name.charAt(0).toUpperCase() }}</div>
              <div>
                <h1 class="text-2xl font-bold fv-text-primary">Financial Annual Plans</h1>
                <p class="text-xs text-orange-400 mt-0.5">12-month projections · Master + Modified + Adjusted</p>
              </div>
            </div>

            <button class="fv-w-create" @click="openCreate" :disabled="!canCreate"
              :title="!canCreate ? 'Complete Company Settings first' : ''"
              :class="['inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-lg transition-all',
                canCreate
                  ? 'text-white hover:opacity-90'
                  : 'cursor-not-allowed opacity-40 fv-card-bg fv-text-muted border fv-border']"
              :style="canCreate ? 'background:var(--fv-blue); border:1px solid var(--fv-blue-border);' : ''">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              New Plan
            </button>
          </div>
        </div>
      </div>

      <!-- ══ MAIN CONTENT ══════════════════════════════════════════════ -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Flash -->
        <div v-if="$page.props.flash?.success"
          class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm"
          style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:var(--zv-green, #34d399);">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          {{ $page.props.flash.success }}
        </div>

        <!-- ══ READINESS BAR ══════════════════════════════════════════ -->
        <div v-if="canCreate" class="flex items-center gap-2">
          <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-full"
            style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.2); color:var(--zv-green, #34d399);">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
            </svg>
            Company settings complete — ready to create plans
          </span>
        </div>

        <div v-else class="fv-card-bg rounded-xl overflow-hidden" style="border:1px solid rgba(186,117,23,0.3);">
          <button type="button" @click="readinessExpanded = !readinessExpanded"
            class="w-full flex items-center gap-3 px-4 py-3 text-left transition-colors">
            <div class="w-6 h-6 rounded-md flex items-center justify-center flex-shrink-0"
              style="background:rgba(186,117,23,0.12); border:1px solid rgba(186,117,23,0.3);">
              <svg class="w-3.5 h-3.5" style="color:var(--fv-gold);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
              </svg>
            </div>
            <div class="flex-1 min-w-0">
              <span class="text-sm font-semibold" style="color:var(--fv-gold);">Setup incomplete</span>
              <span class="text-xs fv-text-muted ml-2">
                {{ missingItems.length }} item{{ missingItems.length !== 1 ? 's' : '' }} needed before creating a plan
              </span>
            </div>
            <Link :href="route('company.settings.index', company.id)" @click.stop
              class="hidden sm:inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg transition-colors"
              style="background:rgba(186,117,23,0.1); color:var(--fv-gold); border:1px solid rgba(186,117,23,0.2);">
              Go to Settings
            </Link>
            <svg :class="['w-4 h-4 fv-text-muted flex-shrink-0 transition-transform', readinessExpanded ? 'rotate-180' : '']"
              fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
          </button>
          <Transition enter-active-class="transition-all duration-200 ease-out" enter-from-class="opacity-0"
            enter-to-class="opacity-100" leave-active-class="transition-all duration-150" leave-to-class="opacity-0">
            <div v-if="readinessExpanded" class="border-t fv-border">
              <div v-for="(item, i) in missingItems" :key="i"
                class="flex items-center gap-3 px-4 py-2.5"
                :class="i < missingItems.length - 1 ? 'border-b fv-border' : ''">
                <div class="w-4 h-4 rounded-full flex items-center justify-center flex-shrink-0"
                  style="background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.25);">
                  <svg class="w-2.5 h-2.5" style="color:var(--zv-red, #f87171);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </div>
                <div>
                  <span class="text-sm font-semibold fv-text-primary">{{ item.label }}</span>
                  <span class="text-xs fv-text-muted ml-2">{{ item.description }}</span>
                </div>
              </div>
            </div>
          </Transition>
        </div>

        <!-- ══ PLAN GUIDE CARD ════════════════════════════════════════ -->
        <div class="fv-card-bg rounded-xl px-5 py-4 flex items-start gap-3 border fv-border">
          <div class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 mt-0.5"
            style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border);">
            <svg class="w-4 h-4" style="color:var(--zv-cyan, #48C4D8);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
          </div>
          <div>
            <p class="text-sm font-semibold fv-text-primary mb-0.5">Financial Annual Plan — 12-Month Horizon</p>
            <p class="text-xs text-cyan-400 leading-relaxed">
              Build a Master Plan, then refine with Modified Q1 / Q2 / Q3 as the year progresses.
              Enter actuals monthly to get an
              <span class="font-medium" style="color:var(--zv-cyan, #48C4D8);">Adjusted Plan</span>
              showing where you'll land if current trends continue.
            </p>
          </div>
        </div>

        <!-- ══ EMPTY STATE ════════════════════════════════════════════ -->
        <div v-if="masterPlans.length === 0"
          class="flex flex-col items-center justify-center py-24 fv-card-bg border fv-border border-dashed rounded-xl text-center">
          <div class="w-16 h-16 rounded-2xl flex items-center justify-center mb-4"
            style="background:var(--fv-blue-dim); border:1px solid var(--fv-blue-border);">
            <svg class="w-8 h-8" style="color:var(--zv-cyan, #48C4D8);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
          </div>
          <h3 class="text-lg font-semibold fv-text-primary mb-1">No Annual Plans Yet</h3>
          <p class="fv-text-muted text-sm mb-6 max-w-sm">Create your first 12-month financial plan for {{ company.name }}.</p>
          <button v-if="canCreate" @click="openCreate"
            class="fv-w-create text-sm font-semibold px-5 py-2.5 rounded-lg text-white transition-all hover:opacity-90"
            style="background:var(--fv-blue); border:1px solid var(--fv-blue-border);">
            Create First Plan
          </button>
          <p v-else class="text-xs font-medium" style="color:var(--fv-gold);">Complete setup above first.</p>
        </div>

        <!-- ══ PLANS TABLE — grouped by year ═════════════════════════ -->
        <div v-else class="space-y-4">
          <div v-for="group in groupedByYear" :key="group.year"
            class="fv-card-bg border fv-border rounded-xl overflow-hidden">

            <!-- Year header -->
            <button type="button" @click="toggleYear(group.year)"
              class="w-full flex items-center gap-3 px-5 py-3.5 text-left transition-colors hover:bg-white/[0.02]">
              <svg :class="['w-4 h-4 fv-text-muted flex-shrink-0 transition-transform duration-200',
                  isYearOpen(group.year) ? 'rotate-0' : '-rotate-90']"
                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/>
              </svg>

              <span class="text-sm font-bold px-3 py-1 rounded-md"
                style="background:var(--fv-gold-dim); color:var(--zv-amber, #FAC775); border:1px solid var(--fv-gold-border);">
                {{ group.year }}
              </span>
              <span class="text-xs fv-text-muted">
                {{ group.masters.length }} {{ group.masters.length === 1 ? 'plan' : 'plans' }}
              </span>
              <div class="ml-auto flex items-center gap-2">
                <span v-if="group.masters.filter(p => p.progress === 100).length > 0"
                  class="text-[11px] font-semibold px-2 py-0.5 rounded-full"
                  style="background:rgba(16,185,129,0.12); color:var(--zv-green, #34d399); border:1px solid rgba(16,185,129,0.25);">
                  {{ group.masters.filter(p => p.progress === 100).length }} Complete
                </span>
                <span v-if="group.masters.filter(p => p.progress < 100).length > 0"
                  class="text-[11px] font-semibold px-2 py-0.5 rounded-full"
                  style="background:rgba(245,158,11,0.12); color:var(--zv-amber, #fbbf24); border:1px solid rgba(245,158,11,0.25);">
                  {{ group.masters.filter(p => p.progress < 100).length }} In Progress
                </span>
              </div>
            </button>

            <!-- Collapsible table -->
            <Transition enter-active-class="transition-all duration-200 ease-out" enter-from-class="opacity-0"
              enter-to-class="opacity-100" leave-active-class="transition-all duration-150" leave-to-class="opacity-0">
              <div v-if="isYearOpen(group.year)">
                <table class="w-full text-sm">
                  <thead>
                    <tr class="border-t border-b fv-border" style="background:rgba(255,255,255,0.02);">
                      <th class="text-left px-5 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider">Plan Name</th>
                      <th class="text-center px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-20">Active</th>
                      <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-24">Basis</th>
                      <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-28">Period</th>
                      <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-56">Progress</th>
                      <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-36">Created</th>
                      <th class="text-right px-5 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <!-- Loop over master plans -->
                    <template v-for="plan in group.masters" :key="plan.id">

                      <!-- ── MASTER PLAN ROW ── -->
                      <tr :class="['transition-colors hover:bg-white/[0.025] border-b fv-border']">

                        <!-- Plan Name + action buttons below -->
                        <td class="px-5 py-3">
                          <div class="font-semibold fv-text-primary text-sm">{{ plan.name }}</div>
                          <div class="text-xs fv-text-muted mt-0.5">{{ plan.study_currency }} · Master Plan</div>

                          <!-- Action buttons row — shown as soon as sales projection is done -->
                          <div v-if="plan.has_sales_projection" class="flex items-center gap-2 mt-2 flex-wrap">

                            <!-- Allocation -->
                            <button @click="openAllocationOverview(plan)"
                              class="inline-flex items-center gap-1.5 text-[11px] font-semibold px-3 py-1.5 rounded-md transition-all hover:opacity-90"
                              style="background:rgba(72,196,216,0.12); color:var(--zv-cyan, #48C4D8); border:1px solid rgba(72,196,216,0.3);">
                              📊 Allocation
                            </button>

                            <!-- Enter Actuals -->
                            <Link :href="route('company.plans.actuals', { company: company.id, plan: plan.id })"
                              class="inline-flex items-center gap-1.5 text-[11px] font-semibold px-3 py-1.5 rounded-md transition-all hover:opacity-90"
                              style="background:rgba(186,117,23,0.15); color:var(--fv-gold); border:1px solid rgba(186,117,23,0.3);">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                              </svg>
                              Enter Actuals
                            </Link>

                            <!-- Create Modified Plan — show only if < 3 modified plans exist -->
                            <button
                              v-if="modifiedPlansCount(plan.id) < 3"
                              @click="openCreateModified(plan)"
                              class="fv-w-create inline-flex items-center gap-1.5 text-[11px] font-semibold px-3 py-1.5 rounded-md transition-all hover:opacity-90"
                              style="background:rgba(72,196,216,0.12); color:var(--zv-cyan, #48C4D8); border:1px solid rgba(72,196,216,0.3);">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                              </svg>
                              Create Modified Plan
                            </button>

                            <span v-else class="text-[11px] fv-text-muted px-2 py-1.5">
                              3 modified plans created
                            </span>
                          </div>
                        </td>

                        <!-- Active toggle -->
                        <td class="px-4 py-3.5 text-center">
                          <button class="fv-w-edit" @click="toggleActive(plan)"
                            :title="plan.is_active ? 'Active — click to deactivate' : 'Set as active dashboard plan'"
                            :class="['relative inline-flex h-5 w-9 items-center rounded-full transition-colors duration-200 focus:outline-none',
                              plan.is_active ? '' : 'pl-toggle-off']"
                            :style="plan.is_active ? 'background:var(--fv-gold);' : ''">
                            <span :class="['inline-block h-3.5 w-3.5 rounded-full bg-white shadow transition-transform duration-200',
                              plan.is_active ? 'translate-x-4' : 'translate-x-1']"/>
                          </button>
                          <div v-if="plan.is_active" class="text-[10px] font-semibold mt-1" style="color:var(--fv-gold);">
                            Dashboard
                          </div>
                        </td>

                        <!-- Basis -->
                        <td class="px-4 py-3.5">
                          <span class="fv-badge"
                            :style="plan.plan_basis === 'by_customer'
                              ? 'background:var(--fv-gold-dim); color:var(--zv-amber, #FAC775); border:1px solid var(--fv-gold-border);'
                              : 'background:var(--fv-blue-dim); color:var(--zv-cyan, #48C4D8); border:1px solid var(--fv-blue-border);'">
                            {{ plan.plan_basis === 'by_customer' ? 'Customer' : 'Service' }}
                          </span>
                        </td>

                        <!-- Period -->
                        <td class="px-4 py-3.5">
                          <div class="text-xs">
                            <div class="font-semibold fv-text-primary">{{ formatDate(plan.start_date) }}</div>
                            <div class="fv-text-muted mt-0.5">→ {{ formatDate(plan.end_date) }}</div>
                          </div>
                        </td>

                        <!-- Progress -->
                        <td class="px-4 py-3.5">
                          <div class="flex items-center gap-1 mb-1.5">
                            <div v-for="step in progressSteps(plan)" :key="step.label"
                              :title="step.label"
                              :class="['h-1.5 flex-1 rounded-full transition-all', step.done ? '' : 'pl-toggle-off']"
                              :style="step.done ? 'background:var(--fv-blue);' : ''"/>
                          </div>
                          <div class="flex items-center gap-2">
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full border"
                              :style="stageStyle(plan)">
                              {{ plan.stage }}
                            </span>
                          </div>
                        </td>

                        <!-- Created -->
                        <td class="px-4 py-3.5">
                          <div class="text-xs fv-text-muted">{{ formatRelative(plan.created_at) }}</div>
                          <div class="text-xs fv-text-primary font-medium mt-0.5 truncate max-w-[120px]"
                            :title="plan.created_by_name">{{ plan.created_by_name }}</div>
                        </td>

                        <!-- Actions -->
                        <td class="px-5 py-3.5">
                          <div class="flex items-center justify-end gap-1.5 flex-wrap">

                            <!-- Financial Results -->
                            <Link :href="route('company.plans.results', { company: company.id, plan: plan.id })"
                              title="Financial Results"
                              class="fv-action-btn w-8 h-8 rounded-lg"
                              style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:var(--zv-green, #34d399);">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                              </svg>
                            </Link>

                            <!-- Variance -->
                            <Link :href="route('company.plans.variance', { company: company.id, plan: plan.id })"
                              title="Variance Analysis"
                              class="fv-action-btn w-8 h-8 rounded-lg"
                              style="background:rgba(186,117,23,0.08); border:1px solid rgba(186,117,23,0.25); color:var(--zv-amber, #FAC775);">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a2 2 0 01-2 2H6a2 2 0 01-2-2V4z"/>
                              </svg>
                            </Link>

                            <!-- Continue (edit plan setup) -->
                            <Link :href="planEntryUrl(plan)"
                              title="Continue Plan"
                              class="fv-action-btn w-8 h-8 rounded-lg"
                              style="background:rgba(72,196,216,0.08); border:1px solid rgba(72,196,216,0.25); color:var(--zv-cyan, #48C4D8);">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                              </svg>
                            </Link>

                            <!-- Edit -->
                            <Link :href="route('company.plans.edit', { company: company.id, plan: plan.id })"
                              title="Edit Plan"
                              class="fv-w-edit fv-action-btn w-8 h-8 rounded-lg"
                              style="background:rgba(186,117,23,0.08); border:1px solid rgba(186,117,23,0.25); color:var(--zv-amber, #FAC775);">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M15.232 5.232l3.536 3.536M9 13l6.586-6.586a2 2 0 112.828 2.828L11.828 15H9v-2z"/>
                              </svg>
                            </Link>

                            <!-- Delete -->
                            <button @click="confirmDelete(plan)"
                              title="Delete Plan"
                              class="fv-w-delete fv-action-btn fv-action-btn-danger w-8 h-8 rounded-lg">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                              </svg>
                            </button>
                          </div>
                        </td>
                      </tr>

                      <!-- ── MODIFIED PLAN CHILD ROWS ── -->
                      <tr v-for="mod in modifiedPlansFor(plan.id)" :key="mod.id"
                        class="transition-colors hover:bg-white/[0.015] border-b fv-border"
                        style="background:rgba(255,255,255,0.01);">

                        <!-- Name — indented -->
                        <td class="px-5 py-2.5 pl-10">
                          <div class="flex items-center gap-2">
                            <!-- Tree connector -->
                            <span class="text-[11px] fv-text-muted">└</span>
                            <div>
                              <div class="font-semibold fv-text-primary text-sm">{{ mod.name }}</div>
                              <div class="flex items-center gap-2 mt-0.5">
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded"
                                  style="background:rgba(72,196,216,0.12); color:var(--zv-cyan, #48C4D8); border:1px solid rgba(72,196,216,0.2);">
                                  {{ stageLabelMap[mod.modified_stage] ?? mod.modified_stage?.toUpperCase() }}
                                </span>
                                <span class="text-xs fv-text-muted">{{ mod.study_currency }}</span>
                              </div>
                            </div>
                          </div>
                        </td>

                        <!-- Active toggle -->
                        <td class="px-4 py-2.5 text-center">
                          <button class="fv-w-edit" @click="toggleActive(mod)"
                            :class="['relative inline-flex h-5 w-9 items-center rounded-full transition-colors duration-200 focus:outline-none',
                              mod.is_active ? '' : 'pl-toggle-off']"
                            :style="mod.is_active ? 'background:var(--fv-gold);' : ''">
                            <span :class="['inline-block h-3.5 w-3.5 rounded-full bg-white shadow transition-transform duration-200',
                              mod.is_active ? 'translate-x-4' : 'translate-x-1']"/>
                          </button>
                        </td>

                        <!-- Basis (inherited, no badge needed — just dash) -->
                        <td class="px-4 py-2.5">
                          <span class="text-xs fv-text-muted">—</span>
                        </td>

                        <!-- Period (same as master) -->
                        <td class="px-4 py-2.5">
                          <div class="text-xs fv-text-muted">{{ formatDate(mod.start_date) }} →</div>
                        </td>

                        <!-- Progress (modified plans are always full — just show stage) -->
                        <td class="px-4 py-2.5">
                          <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full"
                            style="background:rgba(72,196,216,0.12); color:var(--zv-cyan, #48C4D8); border:1px solid rgba(72,196,216,0.2);">
                            {{ stageLabelMap[mod.modified_stage] ?? 'Modified' }}
                          </span>
                        </td>

                        <!-- Created -->
                        <td class="px-4 py-2.5">
                          <div class="text-xs fv-text-muted">{{ formatRelative(mod.created_at) }}</div>
                        </td>

                        <!-- Actions for modified plan -->
                        <td class="px-5 py-2.5">
                          <div class="flex items-center justify-end gap-1.5">

                            <!-- Financial Results -->
                            <Link :href="route('company.plans.results', { company: company.id, plan: mod.id })"
                              title="Financial Results"
                              class="fv-action-btn w-8 h-8 rounded-lg"
                              style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:var(--zv-green, #34d399);">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                              </svg>
                            </Link>

                            <!-- Variance -->
                            <Link :href="route('company.plans.variance', { company: company.id, plan: mod.id })"
                              title="Variance Analysis"
                              class="fv-action-btn w-8 h-8 rounded-lg"
                              style="background:rgba(186,117,23,0.08); border:1px solid rgba(186,117,23,0.25); color:var(--zv-amber, #FAC775);">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a2 2 0 01-2 2H6a2 2 0 01-2-2V4z"/>
                              </svg>
                            </Link>

                            <!-- Continue editing (open months only) -->
                            <Link :href="planEntryUrl(mod)"
                              title="Edit Forecast Months"
                              class="fv-action-btn w-8 h-8 rounded-lg"
                              style="background:rgba(72,196,216,0.08); border:1px solid rgba(72,196,216,0.25); color:var(--zv-cyan, #48C4D8);">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                              </svg>
                            </Link>

                            <!-- Delete modified plan -->
                            <button @click="confirmDelete(mod)"
                              title="Delete Modified Plan"
                              class="fv-w-delete fv-action-btn fv-action-btn-danger w-8 h-8 rounded-lg">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                              </svg>
                            </button>
                          </div>
                        </td>
                      </tr>

                    </template><!-- end master plan loop -->
                  </tbody>
                </table>
              </div>
            </Transition>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ CREATE MODIFIED PLAN MODAL ═══════════════════════════════ -->
    <Transition name="modal">
      <div v-if="createModifiedModal.show" class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(0,0,0,0.6);">
        <div class="fv-modal rounded-xl p-6 w-full max-w-md">

          <div class="flex items-center gap-3 mb-4">
            <div class="w-9 h-9 rounded-lg flex items-center justify-center flex-shrink-0"
              style="background:rgba(72,196,216,0.12); border:1px solid rgba(72,196,216,0.25);">
              <svg class="w-4.5 h-4.5" style="color:var(--zv-cyan, #48C4D8);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
            </div>
            <div>
              <h3 class="text-base font-bold fv-text-primary">Create Modified Plan</h3>
              <p class="text-xs fv-text-muted mt-0.5">
                Based on: <strong class="fv-text-primary">{{ createModifiedModal.masterName }}</strong>
                · Stage: <strong style="color:var(--zv-cyan, #48C4D8);">{{ nextModifiedStageLabel }}</strong>
              </p>
            </div>
          </div>

          <p class="text-xs fv-text-muted mb-4 leading-relaxed"
            style="background:rgba(72,196,216,0.05); border:1px solid rgba(72,196,216,0.15); border-radius:8px; padding:10px 12px;">
            The new plan will copy all forecasts from the previous stage.
            <strong style="color:var(--zv-cyan, #48C4D8);">{{ lockedMonthsLabel }}</strong> will be locked using actuals.
            You can then edit the remaining open months.
          </p>

          <label class="block text-xs font-semibold fv-text-muted uppercase tracking-wider mb-1.5">
            Modified Plan Name
          </label>
          <input
            v-model="createModifiedModal.name"
            @keyup.enter="submitCreateModified"
            type="text"
            :placeholder="`e.g. ${createModifiedModal.masterName} — Modified ${nextModifiedStageLabel}`"
            class="fv-input w-full rounded-lg px-4 py-2.5 text-sm mb-4"
            ref="modifiedNameInput"
          />

          <div class="flex justify-end gap-3">
            <button @click="createModifiedModal.show = false"
              class="fv-btn-secondary text-sm font-medium px-4 py-2 rounded-lg">
              Cancel
            </button>
            <button
              @click="submitCreateModified"
              :disabled="!createModifiedModal.name.trim() || createModifiedModal.loading"
              class="text-sm font-semibold px-5 py-2 rounded-lg text-white transition-all disabled:opacity-40"
              style="background:var(--fv-blue); border:1px solid var(--fv-blue-border);">
              {{ createModifiedModal.loading ? 'Creating…' : 'Create Modified Plan' }}
            </button>
          </div>
        </div>
      </div>
    </Transition>

    <!-- ══ ALLOCATION OVERVIEW MODAL ═══════════════════════════════ -->
    <Transition name="modal">
      <div v-if="allocationModal.show" class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(0,0,0,0.72);">
        <div class="fv-modal rounded-xl w-full max-w-6xl max-h-[88vh] overflow-hidden flex flex-col">
          <div class="px-6 py-4 border-b fv-border flex items-center justify-between gap-4">
            <div>
              <h3 class="text-base font-bold fv-text-primary">Allocation — {{ allocationModal.plan?.name }}</h3>
              <p class="text-xs fv-text-muted mt-0.5">Distribute actual expense values across business units.</p>
            </div>
            <button @click="allocationModal.show = false" class="fv-action-btn w-8 h-8 rounded-lg">×</button>
          </div>

          <div v-if="allocationStore.loading && !allocationStore.overview" class="p-8 text-center fv-text-muted text-sm">
            Loading allocations…
          </div>

          <div v-else-if="allocationStore.error" class="m-6 rounded-lg px-4 py-3 text-sm"
            style="background:rgba(248,113,113,.12);color:var(--zv-red, #f87171);border:1px solid rgba(248,113,113,.35);">
            {{ allocationStore.error }}
          </div>

          <div v-else class="overflow-auto p-6">
            <div v-if="!allocationStore.overview?.business_units?.length"
              class="rounded-lg px-4 py-3 text-sm"
              style="background:rgba(186,117,23,.12);color:var(--fv-gold);border:1px solid var(--fv-gold-border);">
              No business units found. Add business unit names in Company Settings first.
            </div>

            <table v-else class="w-full text-sm" style="min-width:1300px;border-collapse:separate;border-spacing:0;">
              <thead>
                <tr style="background:rgba(255,255,255,.03);">
                  <th class="text-left sticky left-0 z-10 px-4 py-3 text-[11px] font-semibold fv-text-muted uppercase tracking-wider"
                    style="background:var(--fv-bg-card);border-bottom:1px solid var(--fv-border);min-width:260px;">
                    Expense / Row
                  </th>
                  <th v-for="month in allocationStore.overview?.months ?? []" :key="month.date"
                    class="text-center px-3 py-3 text-[11px] font-semibold fv-text-muted uppercase tracking-wider"
                    style="border-bottom:1px solid var(--fv-border);min-width:120px;">
                    {{ month.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in allocationStore.overview?.rows ?? []" :key="row.id" class="border-b fv-border">
                  <td class="sticky left-0 z-10 px-4 py-3 text-xs font-semibold fv-text-primary"
                    style="background:var(--fv-bg-card);border-bottom:1px solid var(--fv-border);">
                    {{ row.label }}
                  </td>
                  <td v-for="cell in row.months" :key="cell.month" class="px-3 py-2 text-center"
                    style="border-bottom:1px solid var(--fv-border);">
                    <button @click="openAllocationCell(row, cell)"
                      class="w-full rounded-lg px-2 py-2 transition-all hover:opacity-90"
                      :style="allocationCellStyle(cell.status)">
                      <span class="inline-flex items-center justify-center gap-1 text-[11px] font-bold">
                        <span :style="`width:7px;height:7px;border-radius:999px;display:inline-block;background:${allocationDotColor(cell.status)};`"></span>
                        {{ allocationStatusLabel(cell.status) }}
                      </span>
                      <span class="block text-[10px] mt-1 fv-text-muted">{{ fmtMoney(cell.actual_value) }}</span>
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </Transition>

    <!-- ══ BUSINESS UNIT ALLOCATION MODAL ═══════════════════════════ -->
    <Transition name="modal">
      <div v-if="allocationCellModal.show" class="fixed inset-0 z-[60] flex items-center justify-center p-4"
        style="background:rgba(0,0,0,0.76);">
        <div class="fv-modal rounded-xl w-full max-w-3xl overflow-hidden">
          <div class="px-6 py-4 border-b fv-border flex items-start justify-between gap-4">
            <div>
              <h3 class="text-base font-bold fv-text-primary">{{ allocationCellModal.row?.label }} — {{ allocationCellModal.month?.label }}</h3>
              <p class="text-xs fv-text-muted mt-1">
                Actual Value: <strong style="color:var(--fv-cyan);">{{ fmtMoney(allocationActualValue) }} {{ allocationModal.plan?.study_currency }}</strong>
              </p>
            </div>
            <button @click="allocationCellModal.show = false" class="fv-action-btn w-8 h-8 rounded-lg">×</button>
          </div>

          <div class="p-6 space-y-4">
            <div v-if="allocationActualValue <= 0" class="rounded-lg px-4 py-3 text-xs"
              style="background:rgba(186,117,23,.12);color:var(--fv-gold);border:1px solid var(--fv-gold-border);">
              No actual value entered for this cell. Percentages will be saved but amounts will be 0.
            </div>

            <div v-if="allocationValidationError" class="rounded-lg px-4 py-3 text-xs"
              style="background:rgba(248,113,113,.12);color:var(--zv-red, #f87171);border:1px solid rgba(248,113,113,.35);">
              {{ allocationValidationError }}
            </div>

            <table class="w-full text-sm">
              <thead>
                <tr class="border-b fv-border">
                  <th class="text-left py-2 text-[11px] font-semibold fv-text-muted uppercase tracking-wider">Business Unit</th>
                  <th class="text-right py-2 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-36">Percentage (%)</th>
                  <th class="text-right py-2 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-36">Amount</th>
                  <th class="text-center py-2 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-24">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(allocation, index) in allocationDraft" :key="allocation.business_unit_id" class="border-b fv-border">
                  <td class="py-3 fv-text-primary font-semibold">
                    {{ allocation.business_unit_name }}
                    <span v-if="isLastAllocationRow(index)" class="ml-2 text-[10px] font-bold px-2 py-0.5 rounded-full"
                      style="background:rgba(255,255,255,.08);color:var(--fv-text-muted);border:1px solid var(--fv-border);">
                      Auto
                    </span>
                  </td>
                  <td class="py-3 text-right">
                    <input v-if="!isLastAllocationRow(index)" type="number" min="0" max="100" step="0.01"
                      :value="allocation.percentage"
                      @input="setAllocationPercentage(index, $event.target.value)"
                      class="fv-input rounded-lg px-3 py-2 text-right text-xs w-28"
                      :style="manualSumExceeds100 ? 'border-color:rgba(248,113,113,.7);color:var(--zv-red, #f87171);' : ''" />
                    <span v-else class="inline-flex justify-end rounded-lg px-3 py-2 text-xs w-28"
                      style="background:rgba(255,255,255,.05);color:var(--fv-text-muted);border:1px solid var(--fv-border);">
                      {{ allocation.percentage.toFixed(2) }}
                    </span>
                  </td>
                  <td class="py-3 text-right font-mono text-xs" style="color:var(--fv-cyan);">
                    {{ fmtMoney(allocation.amount) }}
                  </td>
                  <td class="py-3 text-center">
                    {{ isLastAllocationRow(index) ? '🔒' : allocation.percentage > 0 ? '✅' : '⚠️' }}
                  </td>
                </tr>
              </tbody>
            </table>

            <div>
              <div class="flex items-center justify-between text-xs mb-2">
                <span class="font-semibold fv-text-primary">Total: {{ allocationTotalPct.toFixed(2) }}% of {{ fmtMoney(allocationActualValue) }}</span>
                <span :style="`color:${allocationTotalColor};`">{{ allocationTotalStatus }}</span>
              </div>
              <div class="h-2 rounded-full overflow-hidden" style="background:rgba(255,255,255,.08);">
                <div :style="`height:100%;width:${Math.min(allocationTotalPct, 100)}%;background:${allocationTotalColor};transition:width .2s;`"></div>
              </div>
            </div>
          </div>

          <div class="px-6 py-4 border-t fv-border flex justify-between gap-3">
            <button @click="resetAllocationDraft" class="fv-btn-secondary text-sm font-medium px-4 py-2 rounded-lg">Reset</button>
            <div class="flex gap-3">
              <button @click="allocationCellModal.show = false" class="fv-btn-secondary text-sm font-medium px-4 py-2 rounded-lg">Cancel</button>
              <button @click="saveAllocationCell" :disabled="!!allocationValidationError || allocationStore.saving"
                class="text-sm font-semibold px-5 py-2 rounded-lg text-white transition-all disabled:opacity-40"
                style="background:var(--fv-blue); border:1px solid var(--fv-blue-border);">
                {{ allocationStore.saving ? 'Saving…' : 'Save Allocation' }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </Transition>

    <!-- ══ DELETE MODAL ══════════════════════════════════════════════ -->
    <Transition name="modal">
      <div v-if="deleteModal.show" class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(0,0,0,0.6);">
        <div class="fv-modal rounded-xl p-6 w-full max-w-md">
          <h3 class="text-base font-bold fv-text-primary mb-1">Delete Plan</h3>
          <p class="text-sm fv-text-muted mb-4">
            This will permanently delete <strong class="fv-text-primary">{{ deleteModal.plan?.name }}</strong>
            and all its forecasts, actuals, and collection terms. This cannot be undone.
          </p>
          <p class="text-xs fv-text-muted mb-2">Type <strong class="fv-text-primary">DELETE</strong> to confirm:</p>
          <input v-model="deleteModal.confirmation" type="text" placeholder="DELETE"
            class="fv-input w-full rounded-lg px-4 py-2.5 text-sm mb-4"
            style="font-family:monospace; color:var(--zv-red, #f87171);" />
          <div class="flex justify-end gap-3">
            <button @click="deleteModal.show = false"
              class="fv-btn-secondary text-sm font-medium px-4 py-2 rounded-lg">Cancel</button>
            <button @click="executeDelete" :disabled="deleteModal.confirmation !== 'DELETE' || deleteModal.loading"
              class="text-sm font-semibold px-4 py-2 rounded-lg transition-all disabled:opacity-40"
              style="background:rgba(239,68,68,0.15); border:1px solid rgba(239,68,68,0.35); color:var(--zv-red, #f87171);">
              {{ deleteModal.loading ? 'Deleting…' : 'Delete Plan' }}
            </button>
          </div>
        </div>
      </div>
    </Transition>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive, nextTick, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { useAllocationStore } from '@/stores/allocations'

// What this user's role may do with plans (null permissions = Company Admin: everything)
const canDo = (action) => {
  const p = usePage().props.auth?.permissions ?? null
  return p === null || !!p?.plans?.[action]
}

const props = defineProps({
  company:   Object,
  plans:     Array,
  readiness: Object,
})

const allocationStore = useAllocationStore()

// ── Stage label map ─────────────────────────────────────────────
const stageLabelMap = {
  q1: 'Modified Q1',
  q2: 'Modified Q2',
  q3: 'Modified Q3',
}

// ── Readiness ──────────────────────────────────────────────────
const readinessExpanded = ref(false)

const missingItems = computed(() => {
  const r = props.readiness
  const list = []
  if (!r.has_service_categories) list.push({ label: 'Service Categories', description: 'Add at least one service category in Company Settings.' })
  if (!r.has_service_items)       list.push({ label: 'Service Items',       description: 'Add at least one active service item in Company Settings.' })
  if (!r.has_manpower)            list.push({ label: 'Manpower Structure',  description: 'Add at least one department in Company Settings.' })
  if (!r.has_expense_categories)  list.push({ label: 'Expense Categories',  description: 'Add at least one expense category in Company Settings.' })
  return list
})

const canCreate = computed(() =>
  props.readiness.has_manpower &&
  props.readiness.has_expense_categories &&
  props.readiness.has_service_items && props.readiness.has_service_categories
)

// ── Plan separation: masters vs modified ───────────────────────
const masterPlans = computed(() =>
  props.plans.filter(p => !p.parent_plan_id)
)

const modifiedPlansFor = (masterId) =>
  props.plans.filter(p => p.parent_plan_id === masterId)

const modifiedPlansCount = (masterId) =>
  props.plans.filter(p => p.parent_plan_id === masterId).length

// ── Year grouping ──────────────────────────────────────────────
const openYears = ref(new Set())

const groupedByYear = computed(() => {
  const groups = {}
  for (const plan of masterPlans.value) {
    const year = new Date(plan.start_date).getFullYear()
    if (!groups[year]) groups[year] = { year, masters: [] }
    groups[year].masters.push(plan)
  }
  const sorted = Object.values(groups).sort((a, b) => b.year - a.year)
  if (sorted.length && !openYears.value.size) {
    openYears.value.add(sorted[0].year)
  }
  return sorted
})

function toggleYear(year) {
  if (openYears.value.has(year)) {
    openYears.value.delete(year)
  } else {
    openYears.value.add(year)
  }
}
function isYearOpen(year) { return openYears.value.has(year) }

// ── Progress steps ─────────────────────────────────────────────
function progressSteps(plan) {
  return [
    { label: 'Sales Projection', done: plan.has_sales_projection },
    { label: 'Manpower',         done: plan.has_manpower },
    { label: 'Expenses',         done: plan.has_expenses },
    { label: 'Fixed Assets',     done: plan.has_fixed_assets },
    { label: 'Opening Balance',  done: plan.has_opening_balance },
  ]
}

function stageStyle(plan) {
  if (plan.progress === 100) return 'background:rgba(16,185,129,0.12); color:#34d399; border:1px solid rgba(16,185,129,0.25);'
  if (plan.has_sales_projection) return 'background:var(--fv-blue-dim); color:#48C4D8; border:1px solid var(--fv-blue-border);'
  return 'background:rgba(255,255,255,0.05); color:var(--fv-text-muted); border:1px solid var(--fv-border);'
}

// ── Navigation ─────────────────────────────────────────────────
function planEntryUrl(plan) {
  if (plan.plan_basis === 'by_customer') {
    return route('company.plans.customers.status', { company: props.company.id, plan: plan.id })
  }
  return route('company.plans.service-items.status', { company: props.company.id, plan: plan.id })
}

function openCreate() {
  router.visit(route('company.plans.create', { company: props.company.id }))
}

// ── Active plan toggle ─────────────────────────────────────────
function toggleActive(plan) {
  router.patch(
    route('company.plans.activate', { company: props.company.id, plan: plan.id }),
    {},
    { preserveScroll: true }
  )
}

// ── Create Modified Plan modal ────────────────────────────────
const modifiedNameInput = ref(null)

const createModifiedModal = reactive({
  show:       false,
  masterPlan: null,
  masterName: '',
  name:       '',
  loading:    false,
})

const nextModifiedStageLabel = computed(() => {
  if (!createModifiedModal.masterPlan) return ''
  const count = modifiedPlansCount(createModifiedModal.masterPlan.id)
  return stageLabelMap[['q1','q2','q3'][count]] ?? ''
})

const lockedMonthsLabel = computed(() => {
  if (!createModifiedModal.masterPlan) return ''
  const count = modifiedPlansCount(createModifiedModal.masterPlan.id)
  return ['Jan–Mar', 'Jan–Jun', 'Jan–Sep'][count] ?? ''
})

function openCreateModified(masterPlan) {
  createModifiedModal.masterPlan = masterPlan
  createModifiedModal.masterName = masterPlan.name
  createModifiedModal.name       = `${masterPlan.name} — ${nextModifiedStageLabel.value}`
  createModifiedModal.loading    = false
  createModifiedModal.show       = true
  nextTick(() => modifiedNameInput.value?.focus())
}

function submitCreateModified() {
  if (!createModifiedModal.name.trim() || createModifiedModal.loading) return
  createModifiedModal.loading = true
  router.post(
    route('company.plans.create-modified', {
      company: props.company.id,
      plan:    createModifiedModal.masterPlan.id,
    }),
    { name: createModifiedModal.name.trim() },
    {
      onSuccess: () => { createModifiedModal.show = false; createModifiedModal.loading = false },
      onError:   () => { createModifiedModal.loading = false },
    }
  )
}

// ── Allocation modals ───────────────────────────────────────────
const allocationModal = reactive({ show: false, plan: null })
const allocationCellModal = reactive({ show: false, row: null, month: null })
const allocationDraft = ref([])
const allocationActualValue = ref(0)

async function openAllocationOverview(plan) {
  allocationModal.plan = plan
  allocationModal.show = true
  allocationCellModal.show = false
  try {
    await allocationStore.loadOverview(props.company.id, plan.id)
  } catch (e) { /* the store keeps the message in allocationStore.error */ }
}

async function openAllocationCell(row, month) {
  allocationCellModal.row = row
  allocationCellModal.month = month
  allocationCellModal.show = true

  let cell
  try {
    cell = await allocationStore.loadCell(props.company.id, allocationModal.plan.id, row.id, month.month)
  } catch (e) { return }
  allocationActualValue.value = Number(cell.actual_value || 0)
  allocationDraft.value = cell.allocations.map((allocation, index, arr) => ({
    ...allocation,
    percentage: Number(allocation.percentage || 0),
    amount: Number(allocation.amount || 0),
    is_auto_calculated: index === arr.length - 1,
  }))
  recalculateAllocationDraft()
}

function isLastAllocationRow(index) {
  return index === allocationDraft.value.length - 1
}

function setAllocationPercentage(index, value) {
  const pct = Math.max(0, Math.min(100, Number.parseFloat(value) || 0))
  allocationDraft.value[index].percentage = pct
  recalculateAllocationDraft()
}

function recalculateAllocationDraft() {
  if (!allocationDraft.value.length) return

  const manualSum = allocationDraft.value
    .slice(0, -1)
    .reduce((sum, allocation) => sum + (Number(allocation.percentage) || 0), 0)
  const last = allocationDraft.value[allocationDraft.value.length - 1]
  last.percentage = Math.max(0, 100 - manualSum)
  last.is_auto_calculated = true

  allocationDraft.value = allocationDraft.value.map(allocation => ({
    ...allocation,
    amount: roundMoney(allocationActualValue.value * (Number(allocation.percentage) || 0) / 100),
  }))
}

watch(allocationActualValue, recalculateAllocationDraft)

const manualSumExceeds100 = computed(() =>
  allocationDraft.value.slice(0, -1).reduce((sum, allocation) => sum + (Number(allocation.percentage) || 0), 0) > 100.01
)

const allocationTotalPct = computed(() =>
  allocationDraft.value.reduce((sum, allocation) => sum + (Number(allocation.percentage) || 0), 0)
)

const allocationValidationError = computed(() => {
  if (manualSumExceeds100.value) return 'Manual percentages cannot exceed 100%.'
  if (allocationDraft.value.some(allocation => Number(allocation.percentage) < 0)) return 'Percentages cannot be negative.'
  if (allocationDraft.value.some(allocation => Number(allocation.percentage) > 100)) return 'No individual percentage can exceed 100%.'
  if (Math.abs(allocationTotalPct.value - 100) > 0.01) return 'Allocation total must be 100%.'
  return ''
})

const allocationTotalColor = computed(() => {
  if (allocationTotalPct.value > 100.01) return 'var(--zv-red, #f87171)'
  if (Math.abs(allocationTotalPct.value - 100) <= 0.01) return 'var(--zv-green, #34d399)'
  return 'var(--zv-amber, #fbbf24)'
})

const allocationTotalStatus = computed(() => {
  if (allocationTotalPct.value > 100.01) return 'Over allocated'
  if (Math.abs(allocationTotalPct.value - 100) <= 0.01) return 'Fully allocated'
  return 'Partially allocated'
})

function resetAllocationDraft() {
  allocationDraft.value = allocationDraft.value.map((allocation, index, arr) => ({
    ...allocation,
    percentage: 0,
    amount: 0,
    is_auto_calculated: index === arr.length - 1,
  }))
}

async function saveAllocationCell() {
  if (allocationValidationError.value) return

  try {
    await allocationStore.saveCell(props.company.id, allocationModal.plan.id, allocationCellModal.row.id, {
      month: allocationCellModal.month.month,
      allocations: allocationDraft.value.map(allocation => ({
        business_unit_id: allocation.business_unit_id,
        percentage: allocation.percentage,
        is_auto_calculated: allocation.is_auto_calculated,
      })),
    })
  } catch (e) { return }                       // keep the window open; the store holds the message
  allocationCellModal.show = false
}

function allocationStatusLabel(status) {
  if (status === 'full') return '✓ Allocated'
  if (status === 'partial') return '⚠ Partial'
  if (status === 'over') return 'Over'
  return 'Allocate'
}

function allocationDotColor(status) {
  if (status === 'full') return 'var(--zv-green, #34d399)'
  if (status === 'partial') return 'var(--zv-amber, #fbbf24)'
  if (status === 'over') return 'var(--zv-red, #f87171)'
  return 'rgba(148,163,184,.8)'
}

function allocationCellStyle(status) {
  if (status === 'full') return 'background:rgba(16,185,129,.1);color:#34d399;border:1px solid rgba(16,185,129,.3);'
  if (status === 'partial') return 'background:rgba(245,158,11,.1);color:#fbbf24;border:1px solid rgba(245,158,11,.3);'
  if (status === 'over') return 'background:rgba(248,113,113,.1);color:#f87171;border:1px solid rgba(248,113,113,.3);'
  return 'background:rgba(255,255,255,.04);color:var(--fv-text-muted);border:1px solid var(--fv-border);'
}

function roundMoney(value) {
  return Math.round((Number(value) || 0) * 100) / 100
}

function fmtMoney(value) {
  const number = Number(value) || 0
  return number.toLocaleString('en-US', { maximumFractionDigits: 2 })
}

// ── Delete modal ───────────────────────────────────────────────
const deleteModal = reactive({ show: false, plan: null, confirmation: '', loading: false })

function confirmDelete(plan) {
  deleteModal.plan         = plan
  deleteModal.confirmation = ''
  deleteModal.loading      = false
  deleteModal.show         = true
}

function executeDelete() {
  if (deleteModal.confirmation !== 'DELETE' || deleteModal.loading) return
  deleteModal.loading = true
  router.delete(
    route('company.plans.destroy', { company: props.company.id, plan: deleteModal.plan.id }),
    {
      onSuccess: () => { deleteModal.show = false; deleteModal.loading = false },
      onError:   () => { deleteModal.loading = false },
    }
  )
}

// ── Formatters ─────────────────────────────────────────────────
function formatDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' })
}

function formatRelative(ts) {
  if (!ts) return '—'
  const diff  = Date.now() - new Date(ts).getTime()
  const mins  = Math.floor(diff / 60000)
  const hours = Math.floor(diff / 3600000)
  const days  = Math.floor(diff / 86400000)
  if (mins  < 1)  return 'Just now'
  if (mins  < 60) return `${mins}m ago`
  if (hours < 24) return `${hours}h ago`
  if (days  < 30) return `${days}d ago`
  return new Date(ts).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
}
</script>