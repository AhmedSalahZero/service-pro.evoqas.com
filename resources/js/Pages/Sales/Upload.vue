<template>
  <Head :title="`Upload Sales Data — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background-color: var(--fv-bg); color: var(--fv-text-primary);">

      <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
      <div style="background-color: var(--fv-bg-header); border-bottom: 1px solid var(--fv-border);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex items-center justify-between gap-4 flex-wrap">

            <!-- Title + Breadcrumb -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-1" style="color: var(--fv-gold);">
                {{ company.name }} · Sales Analysis
              </p>
              <h1 class="text-xl font-bold" style="color: var(--fv-text-primary);">Upload Sales Data</h1>
              <p class="text-xs mt-0.5" style="color: var(--fv-text-muted);">
                Upload your filled Excel template to import sales data
              </p>
            </div>

            <!-- Step Indicators -->
            <div class="hidden md:flex items-center gap-2">

              <!-- Step 1 — done -->
              <Link :href="`/companies/${company.id}/sales/field-mapping`"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-full transition-all"
                style="background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.25); color: var(--zv-green, #34d399);">
                <span class="w-4 h-4 rounded-full flex items-center justify-center text-xs font-bold"
                  style="background: rgba(16,185,129,0.2); color: var(--zv-green, #34d399);">✓</span>
                Field Mapping
              </Link>

              <div class="w-6 h-px" style="background-color: var(--fv-border);"></div>

              <!-- Step 2 — active -->
              <div class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-full"
                style="background: var(--fv-blue-dim); border: 1px solid var(--fv-blue-border); color: var(--zv-cyan, #48C4D8);">
                <span class="w-4 h-4 rounded-full flex items-center justify-center text-xs font-bold"
                  style="background: var(--fv-blue); color: #fff;">2</span>
                Upload Data
              </div>

              <div class="w-6 h-px" style="background-color: var(--fv-border);"></div>

              <!-- Step 3 -->
              <div class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-full"
                style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border); color: var(--fv-text-muted);">
                <span class="w-4 h-4 rounded-full flex items-center justify-center text-xs"
                  style="background-color: var(--fv-border); color: var(--fv-text-muted);">3</span>
                Reports
              </div>

            </div>
          </div>
        </div>
      </div>
      <!-- ── END HEADER ─────────────────────────────────────────── -->

      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Flash: success -->
        <div v-if="$page.props.flash?.success"
          class="px-4 py-3 rounded-lg text-sm flex items-center gap-2"
          style="background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.25); color: var(--zv-green, #34d399);">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
          </svg>
          {{ $page.props.flash.success }}
        </div>

        <!-- Replace warning: the new file overlaps earlier uploads -->
        <div v-if="$page.props.flash?.replace_warning && !warningDismissed"
          class="px-5 py-4 rounded-lg text-sm space-y-3"
          style="background: rgba(245,158,11,0.10); border: 1px solid rgba(245,158,11,0.35); color: var(--zv-amber, #fbbf24);">
          <p class="font-semibold">⚠ This period already has data. Importing will replace it.</p>
          <ul class="list-disc pl-5 space-y-1">
            <li v-for="w in $page.props.flash.replace_warning" :key="w.id">
              {{ w.period_from }} → {{ w.period_to }} · {{ (w.row_count || 0).toLocaleString() }} rows · uploaded {{ w.created_at }}
            </li>
          </ul>
          <p>The earlier upload(s) above and all their rows will be deleted and replaced by your new file.</p>
          <div class="flex gap-3">
            <button type="button" @click="confirmReplace"
              class="px-4 py-2 rounded-lg text-xs font-semibold"
              style="background: #f59e0b; color: #0C447C;">Replace and import</button>
            <button type="button" @click="warningDismissed = true"
              class="px-4 py-2 rounded-lg text-xs font-semibold"
              style="border: 1px solid rgba(245,158,11,0.5); color: var(--zv-amber, #fbbf24);">Cancel</button>
          </div>
        </div>

        <!-- Flash: file error -->
        <div v-if="$page.props.errors?.file"
          class="px-4 py-3 rounded-lg text-sm flex items-center gap-2"
          style="background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.25); color: var(--zv-red, #f87171);">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
          </svg>
          {{ $page.props.errors.file }}
        </div>

        <!-- Flash: delete success -->
        <div v-if="deleteSuccess"
          class="px-4 py-3 rounded-lg text-sm flex items-center gap-2"
          style="background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.25); color: var(--zv-green, #34d399);">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
          </svg>
          Upload and all its data deleted successfully.
        </div>

        <!-- ── INFO BANNER ────────────────────────────────────────── -->
        <div class="rounded-xl p-4 flex items-start gap-3"
          style="background: var(--fv-gold-dim); border: 1px solid var(--fv-gold-border);">
          <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"
            style="color: var(--fv-gold);">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <div class="text-sm">
            <p class="font-semibold mb-0.5" style="color: var(--zv-amber, #FAC775);">Upload Limits</p>
            <p class="text-xs" style="color: var(--fv-text-label);">
              Maximum <span class="font-bold" style="color: var(--fv-text-primary);">50,000 rows</span> per upload.
              For larger datasets, split by date range into multiple uploads.
              Supported formats: <span class="font-bold" style="color: var(--fv-text-primary);">.xlsx, .xls</span>
            </p>
          </div>
        </div>

        <!-- ── UPLOAD FORM CARD ───────────────────────────────────── -->
        <div class="rounded-xl p-6" style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border);">

          <p class="text-xs font-semibold uppercase tracking-widest mb-6" style="color: var(--fv-text-muted);">
            Upload New File
          </p>

          <form @submit.prevent="submit" enctype="multipart/form-data">

            <!-- ── Drop Zone ── -->
            <div
              @dragover.prevent="dragOver = true"
              @dragleave.prevent="dragOver = false"
              @drop.prevent="onDrop"
              @click="fileInput.click()"
              class="border-2 border-dashed rounded-xl p-8 text-center cursor-pointer mb-6 transition-all"
              :style="dragOver
                ? 'border-color: var(--fv-blue); background: var(--fv-blue-dim);'
                : 'border-color: var(--fv-border); background: transparent;'"
            >
              <input ref="fileInput" type="file" accept=".xlsx,.xls" class="hidden" @change="onFileSelect" />

              <!-- No file selected -->
              <div v-if="!selectedFile">
                <svg class="w-10 h-10 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                  style="color: var(--fv-border);">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <p class="text-sm font-medium mb-1" style="color: var(--fv-text-label);">
                  Drop your Excel file here or click to browse
                </p>
                <p class="text-xs" style="color: var(--fv-text-muted);">Accepts .xlsx and .xls files</p>
              </div>

              <!-- File selected -->
              <div v-else class="flex items-center justify-center gap-4">
                <div class="w-10 h-10 rounded-lg flex items-center justify-center flex-shrink-0"
                  style="background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.25);">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--zv-green, #34d399);">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                  </svg>
                </div>
                <div class="text-left">
                  <p class="text-sm font-semibold" style="color: var(--fv-text-primary);">{{ selectedFile.name }}</p>
                  <p class="text-xs" style="color: var(--fv-text-muted);">{{ formatFileSize(selectedFile.size) }}</p>
                </div>
                <button type="button" @click.stop="clearFile"
                  class="ml-auto transition-colors"
                  style="color: var(--fv-text-muted);"
                  onmouseover="this.style.color='var(--zv-red, #f87171)'" onmouseout="this.style.color='var(--fv-text-muted)'">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- ── Date Range + Format ── -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">

              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Period From</label>
                <input v-model="form.period_from" type="date"
                  class="fv-input w-full rounded-lg px-3 py-2.5 text-sm" />
              </div>

              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Period To</label>
                <input v-model="form.period_to" type="date"
                  class="fv-input w-full rounded-lg px-3 py-2.5 text-sm" />
              </div>

              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-2"
                  style="color: var(--fv-text-label);">Date Format in File</label>
                <select v-model="form.date_format"
                  class="fv-select w-full rounded-lg px-3 py-2.5 text-sm">
                  <option v-for="f in dateFormats" :key="f.value" :value="f.value">
                    {{ f.value }} — {{ f.example }}
                  </option>
                </select>
              </div>

            </div>

            <!-- ── Submit Row ── -->
            <div class="flex flex-col sm:flex-row items-center gap-3">

              <!-- Upload & Import -->
              <button type="submit"
                :disabled="form.processing || !selectedFile"
                class="w-full sm:w-auto flex items-center justify-center gap-2 text-sm font-semibold px-8 py-3 rounded-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed"
                style="background: var(--fv-blue); color: #fff;"
                onmouseover="this.style.background='var(--fv-blue-hover)'"
                onmouseout="this.style.background='var(--fv-blue)'">
                <svg v-if="form.processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                {{ form.processing ? 'Uploading & Processing...' : 'Upload & Import' }}
              </button>

              <!-- Go to Reports -->
              <Link :href="`/companies/${company.id}/sales/reports`"
                class="w-full sm:w-auto flex items-center justify-center gap-2 text-sm font-semibold px-8 py-3 rounded-lg transition-all fv-btn-secondary">
                Go to Reports
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
              </Link>

            </div>

          </form>
        </div>
        <!-- ── END UPLOAD FORM CARD ───────────────────────────────── -->

        <!-- ── UPLOAD HISTORY ─────────────────────────────────────── -->
        <div v-if="uploadList.length > 0"
          class="rounded-xl p-6"
          style="background-color: var(--fv-bg-card); border: 1px solid var(--fv-border);">

          <div class="flex items-center justify-between flex-wrap gap-3 mb-5">
            <p class="text-xs font-semibold uppercase tracking-widest" style="color: var(--fv-text-muted);">
              Upload History
            </p>
            <div class="flex items-center gap-3 flex-wrap">
              <p class="text-xs" style="color: var(--fv-text-muted);">
                Delete an upload to remove all its data rows
              </p>
              <!-- Edit Data Button -->
              <Link
                :href="`/companies/${company.id}/sales/edit-data`"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg transition-all"
                style="background: var(--fv-blue-dim); color: var(--zv-cyan, #48C4D8); border: 1px solid var(--fv-blue-border);"
                onmouseover="this.style.background='rgba(20,144,168,0.20)'"
                onmouseout="this.style.background='var(--fv-blue-dim)'">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                Edit Data
              </Link>
            </div>
          </div>

          <div class="space-y-3">
            <div v-for="upload in uploadList" :key="upload.id"
              class="flex items-center gap-4 p-3 rounded-lg"
              style="background: rgba(255,255,255,0.02); border: 1px solid var(--fv-border);">

              <!-- Status icon -->
              <div class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0"
                :style="upload.status === 'completed'
                  ? 'background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.25);'
                  : upload.status === 'failed'
                  ? 'background: rgba(239,68,68,0.10); border: 1px solid rgba(239,68,68,0.20);'
                  : 'background: rgba(234,179,8,0.10); border: 1px solid rgba(234,179,8,0.20);'">
                <svg v-if="upload.status === 'completed'" class="w-4 h-4" fill="none" stroke="currentColor"
                  viewBox="0 0 24 24" style="color: var(--zv-green, #34d399);">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                <svg v-else-if="upload.status === 'failed'" class="w-4 h-4" fill="none" stroke="currentColor"
                  viewBox="0 0 24 24" style="color: var(--zv-red, #f87171);">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
                <svg v-else class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" style="color: #facc15;">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
              </div>

              <!-- Info -->
              <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold" style="color: var(--fv-text-primary);">
                  {{ upload.period_from }} → {{ upload.period_to }}
                </p>
                <p class="text-xs" style="color: var(--fv-text-muted);">
                  {{ (upload.row_count || 0).toLocaleString() }} rows ·
                  Format: <span class="font-mono" style="color: var(--fv-text-label);">{{ upload.date_format }}</span> ·
                  {{ upload.created_at }}
                </p>
              </div>

              <!-- Status badge -->
              <span class="fv-badge flex-shrink-0 capitalize"
                :style="upload.status === 'completed'
                  ? 'background: rgba(16,185,129,0.10); color: var(--zv-green, #34d399); border: 1px solid rgba(16,185,129,0.25);'
                  : upload.status === 'failed'
                  ? 'background: rgba(239,68,68,0.10); color: var(--zv-red, #f87171); border: 1px solid rgba(239,68,68,0.20);'
                  : 'background: rgba(234,179,8,0.10); color: #facc15; border: 1px solid rgba(234,179,8,0.20);'">
                {{ upload.status }}
              </span>

              <!-- Delete button -->
              <button @click="confirmDelete(upload)" :disabled="upload.deleting"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg transition-all disabled:opacity-50 flex-shrink-0"
                style="color: var(--zv-red, #f87171); background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.20);"
                onmouseover="this.style.background='rgba(239,68,68,0.16)'"
                onmouseout="this.style.background='rgba(239,68,68,0.08)'">
                <svg v-if="upload.deleting" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
                {{ upload.deleting ? 'Deleting...' : 'Delete' }}
              </button>

            </div>
          </div>
        </div>
        <!-- ── END UPLOAD HISTORY ──────────────────────────────────── -->

      </div>
    </div>

    <!-- ── CONFIRM DELETE MODAL ───────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="deleteTarget"
        class="fixed inset-0 flex items-center justify-center z-50 p-4"
        style="background: rgba(0,0,0,0.75);"
        @click.self="deleteTarget = null">

        <div class="fv-modal rounded-2xl w-full max-w-md p-6">

          <!-- Icon + title -->
          <div class="flex items-center gap-3 mb-5">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0"
              style="background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.25);">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--zv-red, #f87171);">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
              </svg>
            </div>
            <div>
              <p class="font-bold" style="color: var(--fv-text-primary);">Delete Upload?</p>
              <p class="text-sm" style="color: var(--fv-text-muted);">This cannot be undone.</p>
            </div>
          </div>

          <!-- Detail block -->
          <div class="rounded-xl p-4 mb-5" style="background-color: var(--fv-bg); border: 1px solid var(--fv-border);">
            <p class="text-sm font-semibold mb-1" style="color: var(--fv-text-primary);">
              {{ deleteTarget?.period_from }} → {{ deleteTarget?.period_to }}
            </p>
            <p class="text-xs font-semibold" style="color: var(--zv-red, #f87171);">
              ⚠️ All {{ (deleteTarget?.row_count || 0).toLocaleString() }} data rows will be permanently deleted.
            </p>
          </div>

          <!-- Actions -->
          <div class="flex gap-3">
            <button @click="deleteTarget = null"
              class="flex-1 text-sm font-semibold py-2.5 rounded-lg transition-all fv-btn-secondary">
              Cancel
            </button>
            <button @click="executeDelete"
              class="flex-1 text-sm font-semibold py-2.5 rounded-lg transition-all"
              style="background: rgba(239,68,68,0.15); color: var(--zv-red, #f87171); border: 1px solid rgba(239,68,68,0.30);"
              onmouseover="this.style.background='rgba(239,68,68,0.25)'"
              onmouseout="this.style.background='rgba(239,68,68,0.15)'">
              Yes, Delete Everything
            </button>
          </div>

        </div>
      </div>
    </Teleport>
    <!-- ── END MODAL ──────────────────────────────────────────────── -->

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { Head, Link, useForm, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company: Object,
  uploads: { type: Array, default: () => [] },
})

const uploadList    = reactive(props.uploads.map(u => ({ ...u, deleting: false })))
const dragOver      = ref(false)
const selectedFile  = ref(null)
const fileInput     = ref(null)
const deleteTarget  = ref(null)
const deleteSuccess = ref(false)

const dateFormats = [
  { value: 'DD/MM/YYYY', label: 'Day / Month / Year',  example: '25/02/2026' },
  { value: 'MM/DD/YYYY', label: 'Month / Day / Year',  example: '02/25/2026' },
  { value: 'YYYY/MM/DD', label: 'Year / Month / Day',  example: '2026/02/25' },
  { value: 'DD-MM-YYYY', label: 'Day - Month - Year',  example: '25-02-2026' },
  { value: 'MM-DD-YYYY', label: 'Month - Day - Year',  example: '02-25-2026' },
  { value: 'YYYY-MM-DD', label: 'Year - Month - Day',  example: '2026-02-25' },
]

const form = useForm({
  file:        null,
  period_from: '',
  period_to:   '',
  date_format: 'DD/MM/YYYY',
  confirm_replace: false,
})
const warningDismissed = ref(false)

function onFileSelect(e) {
  const file = e.target.files[0]
  if (file) { selectedFile.value = file; form.file = file }
}

function onDrop(e) {
  dragOver.value = false
  const file = e.dataTransfer.files[0]
  if (file && (file.name.endsWith('.xlsx') || file.name.endsWith('.xls'))) {
    selectedFile.value = file
    form.file = file
  }
}

function clearFile() {
  selectedFile.value = null
  form.file = null
  if (fileInput.value) fileInput.value.value = ''
}

function formatFileSize(bytes) {
  if (bytes < 1024) return bytes + ' B'
  if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB'
  return (bytes / 1048576).toFixed(1) + ' MB'
}

function submit() {
  warningDismissed.value = false
  form.post(route('company.sales.upload', props.company.id), {
    forceFormData: true,
    onFinish: () => { form.confirm_replace = false },
  })
}

// The server found earlier uploads for the same period; the user agreed to replace them.
function confirmReplace() {
  form.confirm_replace = true
  submit()
}

function confirmDelete(upload) {
  deleteTarget.value = upload
}

async function executeDelete() {
  const upload = deleteTarget.value
  if (!upload) return
  deleteTarget.value = null
  upload.deleting = true
  try {
    await axios.delete(`/companies/${props.company.id}/sales/uploads/${upload.id}`)
    const idx = uploadList.findIndex(u => u.id === upload.id)
    if (idx !== -1) uploadList.splice(idx, 1)
    deleteSuccess.value = true
    setTimeout(() => { deleteSuccess.value = false }, 4000)
  } catch (e) {
    console.error(e)
    upload.deleting = false
  }
}
</script>