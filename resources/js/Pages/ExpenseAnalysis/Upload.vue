<template>
  <Head title="Expense Analysis — Upload" />
  <AuthenticatedLayout>
    <div class="fv-bg min-h-screen">

      <!-- ── PAGE HEADER ──────────────────────────────────────────── -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex items-center justify-between flex-wrap gap-4">

            <div>
              <p class="fv-breadcrumb text-xs font-semibold uppercase tracking-widest mb-1">
                {{ company.name }} / Expense Analysis
              </p>
              <h1 class="text-xl font-bold fv-text-primary">Expense Analysis</h1>
              <p class="fv-text-muted text-sm mt-0.5">Upload your expense data to analyse spending trends</p>
            </div>

            <!-- Nav tabs -->
            <div class="flex gap-2 flex-wrap">
              <a :href="`/companies/${company.id}/expenses/dashboard`"
                class="fv-tab-link">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                Dashboard
              </a>
              <span class="fv-tab-link fv-tab-active">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
                Upload
              </span>
              <a :href="`/companies/${company.id}/expenses/reports`"
                class="fv-tab-link">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                Reports
              </a>
              <a :href="`/companies/${company.id}/sales`"
                class="fv-tab-link fv-tab-link-gold">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Sales Dashboard
              </a>
            </div>

          </div>
        </div>
      </div>

      <!-- ── CONTENT ───────────────────────────────────────────────── -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Flash success -->
        <div v-if="$page.props.flash?.success"
          class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium"
          style="background:rgba(20,144,168,0.10); border:1px solid rgba(20,144,168,0.25); color:var(--zv-cyan, #48C4D8);">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          {{ $page.props.flash.success }}
        </div>

        <!-- Delete success -->
        <div v-if="deleteSuccess"
          class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium"
          style="background:rgba(20,144,168,0.10); border:1px solid rgba(20,144,168,0.25); color:var(--zv-cyan, #48C4D8);">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          Upload deleted successfully.
        </div>

        <!-- ── STEP 1: TEMPLATE DOWNLOAD ─────────────────────────── -->
        <div class="fv-card-bg rounded-xl p-6" style="border:1px solid var(--fv-border);">

          <div class="flex items-center gap-2 mb-1">
            <span class="fv-step-badge">01</span>
            <p class="text-xs font-bold uppercase tracking-widest fv-text-muted">Download Template</p>
          </div>
          <p class="fv-text-muted text-sm mb-4 ml-8">
            Download the Excel template, fill in your expense data, then upload below.
            The template has 5 required columns:
            <span class="fv-text-primary font-semibold">Date · Expense Category · Expense Sub Category · Expense Name · Expense Amount</span>.
          </p>

          <a :href="`/companies/${company.id}/expenses/template`"
            class="fv-btn-download inline-flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            Download Excel Template
          </a>

          <!-- Column guide -->
          <div class="mt-5 rounded-xl p-4" style="background:var(--fv-bg); border:1px solid var(--fv-border);">
            <p class="text-xs font-bold uppercase tracking-widest mb-3" style="color:var(--fv-gold);">Column Guide</p>
            <div class="grid grid-cols-2 md:grid-cols-5 gap-2 text-xs">
              <div v-for="col in columns" :key="col.name"
                class="rounded-lg p-2.5"
                style="background:var(--fv-bg-card); border:1px solid var(--fv-border);">
                <p class="font-semibold fv-text-primary">{{ col.name }}</p>
                <p class="mt-0.5" :style="{ color: col.optional ? '#48C4D8' : 'var(--fv-text-muted)' }">
                  {{ col.note }}
                </p>
              </div>
            </div>
          </div>
        </div>

        <!-- ── STEP 2: UPLOAD FORM ────────────────────────────────── -->
        <div class="fv-card-bg rounded-xl p-6" style="border:1px solid var(--fv-border);">

          <div class="flex items-center gap-2 mb-5">
            <span class="fv-step-badge">02</span>
            <p class="text-xs font-bold uppercase tracking-widest fv-text-muted">Upload Your File</p>
          </div>

      <!-- Replace warning: the new file overlaps earlier uploads -->
      <div v-if="$page.props.flash?.replace_warning && !warningDismissed"
        class="px-5 py-4 mb-5 rounded-lg text-sm space-y-3"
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

          <form @submit.prevent="submitUpload" class="space-y-6">

            <!-- Drag & Drop zone -->
            <div
              @dragover.prevent="dragging = true"
              @dragleave="dragging = false"
              @drop.prevent="handleDrop"
              @click="$refs.fileInput.click()"
              :class="['fv-dropzone', dragging ? 'fv-dropzone-active' : '']"
            >
              <input ref="fileInput" type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="handleFileSelect" />

              <!-- Empty state -->
              <div v-if="!selectedFile" class="text-center">
                <div class="fv-drop-icon mx-auto mb-4">
                  <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                      d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                  </svg>
                </div>
                <p class="fv-text-primary font-semibold">Drag & drop your Excel file here</p>
                <p class="fv-text-muted text-sm mt-1">or click to browse — .xlsx · .xls · .csv supported</p>
                <p class="text-xs mt-2" style="color:var(--fv-border);">Maximum 50,000 rows</p>
              </div>

              <!-- File selected -->
              <div v-else class="flex items-center justify-center gap-4">
                <div class="fv-file-icon flex-shrink-0">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                  </svg>
                </div>
                <div class="text-left">
                  <p class="font-semibold fv-text-primary">{{ selectedFile.name }}</p>
                  <p class="fv-text-muted text-xs mt-0.5">{{ (selectedFile.size / 1024).toFixed(1) }} KB</p>
                </div>
                <button type="button" @click.stop="clearFile" class="fv-clear-btn ml-2">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Period & Date Format -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
              <div>
                <label class="fv-field-label">Period From <span class="text-red-400">*</span></label>
                <input type="date" v-model="form.period_from" class="fv-input w-full" />
              </div>
              <div>
                <label class="fv-field-label">Period To <span class="text-red-400">*</span></label>
                <input type="date" v-model="form.period_to" class="fv-input w-full" />
              </div>
              <div>
                <label class="fv-field-label">Date Format in File <span class="text-red-400">*</span></label>
                <select v-model="form.date_format" class="fv-select w-full">
                  <option value="DD/MM/YYYY">DD/MM/YYYY (e.g. 25/01/2024)</option>
                  <option value="MM/DD/YYYY">MM/DD/YYYY (e.g. 01/25/2024)</option>
                  <option value="YYYY/MM/DD">YYYY/MM/DD (e.g. 2024/01/25)</option>
                  <option value="DD-MM-YYYY">DD-MM-YYYY (e.g. 25-01-2024)</option>
                  <option value="MM-DD-YYYY">MM-DD-YYYY (e.g. 01-25-2024)</option>
                  <option value="YYYY-MM-DD">YYYY-MM-DD (e.g. 2024-01-25)</option>
                </select>
              </div>
            </div>

            <!-- Submit -->
            <div class="flex justify-end">
              <button type="submit"
                :disabled="!selectedFile || uploading"
                class="fv-btn-submit flex items-center gap-2 disabled:opacity-40 disabled:cursor-not-allowed">
                <svg v-if="uploading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
                {{ uploading ? 'Uploading...' : 'Upload File' }}
              </button>
            </div>

          </form>
        </div>

        <!-- ── UPLOAD HISTORY ─────────────────────────────────────── -->
        <div v-if="uploadList.length > 0"
          class="fv-card-bg rounded-xl p-6"
          style="border:1px solid var(--fv-border);">

          <div class="flex items-center justify-between flex-wrap gap-3 mb-5">
            <p class="text-xs font-bold uppercase tracking-widest" style="color:var(--fv-gold);">Upload History</p>
            <Link
              :href="`/companies/${company.id}/expenses/edit-data`"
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

          <div class="rounded-xl overflow-hidden" style="border:1px solid var(--fv-border);">
            <table class="w-full text-sm">
              <thead>
                <tr style="background:var(--fv-bg); border-bottom:1px solid var(--fv-border);">
                  <th class="fv-th text-left">Uploaded</th>
                  <th class="fv-th text-left">Period</th>
                  <th class="fv-th text-right">Rows</th>
                  <th class="fv-th text-center">Status</th>
                  <th class="fv-th text-center">Action</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="u in uploadList" :key="u.id" class="fv-table-row">
                  <td class="fv-td fv-text-muted">{{ u.created_at }}</td>
                  <td class="fv-td fv-text-primary font-medium">{{ u.period_from }} → {{ u.period_to }}</td>
                  <td class="fv-td fv-text-muted text-right">{{ u.row_count.toLocaleString() }}</td>
                  <td class="fv-td text-center">
                    <span :class="{
                      'fv-status-success': u.status === 'completed',
                      'fv-status-error':   u.status === 'failed',
                      'fv-status-warning': u.status === 'processing',
                    }" class="fv-status-badge">
                      {{ u.status }}
                    </span>
                  </td>
                  <td class="fv-td text-center">
                    <button @click="confirmDelete(u)" :disabled="u.deleting"
                      class="fv-delete-btn disabled:opacity-40 disabled:cursor-not-allowed mx-auto">
                      <svg v-if="u.deleting" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                      </svg>
                      <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                      </svg>
                      {{ u.deleting ? '...' : 'Delete' }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div>
    </div>

    <!-- ── CONFIRM DELETE MODAL ────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="deleteTarget"
        class="fixed inset-0 flex items-center justify-center z-50 p-4"
        style="background:rgba(0,0,0,0.75);"
        @click.self="deleteTarget = null">
        <div class="fv-modal-bg rounded-2xl w-full max-w-md shadow-2xl p-6"
          style="border:1px solid var(--fv-border);">

          <!-- Icon + title -->
          <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0"
              style="background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.25);">
              <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
              </svg>
            </div>
            <div>
              <p class="fv-text-primary font-bold">Delete Upload?</p>
              <p class="fv-text-muted text-sm">This action cannot be undone.</p>
            </div>
          </div>

          <!-- Detail box -->
          <div class="rounded-xl p-4 mb-5" style="background:var(--fv-bg); border:1px solid var(--fv-border);">
            <p class="fv-text-primary text-sm font-semibold mb-1">
              {{ deleteTarget?.period_from }} → {{ deleteTarget?.period_to }}
            </p>
            <p class="text-xs font-semibold" style="color:var(--zv-red, #f87171);">
              ⚠️ All {{ (deleteTarget?.row_count || 0).toLocaleString() }} data rows will be permanently deleted.
            </p>
          </div>

          <!-- Actions -->
          <div class="flex gap-3">
            <button @click="deleteTarget = null"
              class="flex-1 fv-btn-secondary py-2.5 rounded-lg text-sm font-medium transition-colors">
              Cancel
            </button>
            <button @click="executeDelete"
              class="flex-1 py-2.5 rounded-lg text-sm font-medium transition-colors"
              style="background:#b91c1c; color:white;"
              onmouseover="this.style.background='#991b1b'" onmouseout="this.style.background='#b91c1c'">
              Yes, Delete Everything
            </button>
          </div>

        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company: Object,
  uploads: { type: Array, default: () => [] },
})

const uploadList    = reactive(props.uploads.map(u => ({ ...u, deleting: false })))
const deleteTarget  = ref(null)
const deleteSuccess = ref(false)
const dragging      = ref(false)
const selectedFile  = ref(null)
const uploading     = ref(false)

const columns = [
  { name: 'Date',                   note: 'Required',            optional: false },
  { name: 'Expense Category',       note: 'Required (e.g. COGS)', optional: false },
  { name: 'Expense Sub Category',   note: 'Optional',             optional: true  },
  { name: 'Expense Name',           note: 'Required (e.g. Salaries)', optional: false },
  { name: 'Expense Amount',         note: 'Required (numeric)',   optional: false },
]

const form = useForm({
  file:        null,
  period_from: '',
  period_to:   '',
  date_format: 'DD/MM/YYYY',
  confirm_replace: false,
})
const warningDismissed = ref(false)

function handleDrop(e) {
  dragging.value = false
  const file = e.dataTransfer.files[0]
  if (file) selectedFile.value = file
}

function handleFileSelect(e) {
  const file = e.target.files[0]
  if (file) selectedFile.value = file
}

function clearFile() {
  selectedFile.value = null
}

function confirmDelete(upload) { deleteTarget.value = upload }

async function executeDelete() {
  const upload = deleteTarget.value
  if (!upload) return
  deleteTarget.value = null
  upload.deleting = true
  try {
    await axios.delete(`/companies/${props.company.id}/expenses/uploads/${upload.id}`)
    const idx = uploadList.findIndex(u => u.id === upload.id)
    if (idx !== -1) uploadList.splice(idx, 1)
    deleteSuccess.value = true
    setTimeout(() => { deleteSuccess.value = false }, 4000)
  } catch (e) {
    console.error(e)
    upload.deleting = false
  }
}

function submitUpload() {
  if (!selectedFile.value) return
  warningDismissed.value = false
  uploading.value = true
  form.file = selectedFile.value
  form.post(`/companies/${props.company.id}/expenses/upload`, {
    onFinish: () => { uploading.value = false; form.confirm_replace = false },
  })
}

// The server found earlier uploads for the same period; the user agreed to replace them.
function confirmReplace() {
  form.confirm_replace = true
  submitUpload()
}
</script>

<style scoped>
/* ═══════════════════════════════════════════════════════════════════
   ZAVERO SERVICE PRO — Expense Upload Page
   All colors via --fv- CSS variables from app.css
═══════════════════════════════════════════════════════════════════ */

/* ── Breadcrumb ────────────────────────────────────────────────── */
.fv-breadcrumb { color: var(--fv-gold); }

/* ── Nav tabs ──────────────────────────────────────────────────── */
.fv-tab-link {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 7px 14px; border-radius: 0.6rem;
  font-size: 0.8125rem; font-weight: 500;
  color: var(--fv-text-muted);
  border: 1px solid var(--fv-border);
  background: var(--fv-bg-card);
  text-decoration: none;
  transition: all 0.15s ease;
}
.fv-tab-link:hover {
  color: var(--zv-cyan, #48C4D8);
  border-color: rgba(20,144,168,0.35);
}
.fv-tab-active {
  color: var(--zv-cyan, #48C4D8) !important;
  border-color: rgba(20,144,168,0.4) !important;
  background: rgba(20,144,168,0.08) !important;
}
.fv-tab-link-gold {
  color: var(--zv-amber, #FAC775) !important;
  border-color: var(--fv-gold-border) !important;
  background: var(--fv-gold-dim) !important;
}
.fv-tab-link-gold:hover {
  border-color: var(--fv-gold) !important;
}

/* ── Step badge ────────────────────────────────────────────────── */
.fv-step-badge {
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.5rem; height: 1.5rem; border-radius: 50%;
  font-size: 0.65rem; font-weight: 800; letter-spacing: 0.04em;
  color: var(--zv-amber, #FAC775);
  background: var(--fv-gold-dim);
  border: 1px solid var(--fv-gold-border);
  flex-shrink: 0;
}

/* ── Download button ───────────────────────────────────────────── */
.fv-btn-download {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 9px 20px; border-radius: 0.65rem;
  font-size: 0.875rem; font-weight: 600;
  background: rgba(20,144,168,0.12);
  border: 1px solid rgba(20,144,168,0.3);
  color: var(--zv-cyan, #48C4D8);
  text-decoration: none;
  transition: all 0.15s ease;
}
.fv-btn-download:hover {
  background: rgba(20,144,168,0.2);
  border-color: var(--zv-teal, #1490A8);
}

/* ── Dropzone ──────────────────────────────────────────────────── */
.fv-dropzone {
  border: 2px dashed var(--fv-border);
  border-radius: 1rem;
  padding: 3rem 2rem;
  text-align: center;
  cursor: pointer;
  transition: all 0.2s ease;
}
.fv-dropzone:hover {
  border-color: rgba(20,144,168,0.5);
  background: rgba(20,144,168,0.03);
}
.fv-dropzone-active {
  border-color: var(--zv-teal, #1490A8) !important;
  background: rgba(20,144,168,0.07) !important;
}
.fv-drop-icon {
  width: 3.5rem; height: 3.5rem; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  background: var(--fv-blue-dim);
  border: 1px solid var(--fv-blue-border);
  color: var(--zv-cyan, #48C4D8);
}
.fv-file-icon {
  width: 2.5rem; height: 2.5rem; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  background: rgba(20,144,168,0.12);
  border: 1px solid rgba(20,144,168,0.3);
  color: var(--zv-cyan, #48C4D8);
}
.fv-clear-btn {
  display: flex; align-items: center; justify-content: center;
  width: 1.75rem; height: 1.75rem; border-radius: 50%;
  color: var(--fv-text-muted);
  background: transparent;
  border: 1px solid transparent;
  transition: all 0.15s ease;
  cursor: pointer;
}
.fv-clear-btn:hover {
  color: var(--zv-red, #f87171);
  background: rgba(239,68,68,0.08);
  border-color: rgba(239,68,68,0.2);
}

/* ── Form fields ───────────────────────────────────────────────── */
.fv-field-label {
  display: block;
  font-size: 0.7rem; font-weight: 700;
  letter-spacing: 0.08em; text-transform: uppercase;
  color: var(--fv-text-muted);
  margin-bottom: 0.5rem;
}
.fv-input,
.fv-select {
  background-color: var(--fv-bg-input);
  border: 1px solid var(--fv-border);
  color: var(--fv-text-primary);
  border-radius: 0.6rem;
  padding: 0.65rem 1rem;
  font-size: 0.875rem;
  transition: border-color 0.15s ease;
  appearance: auto;
}
.fv-input:focus,
.fv-select:focus {
  outline: none;
  border-color: var(--fv-border-focus);
}

/* ── Submit button ─────────────────────────────────────────────── */
.fv-btn-submit {
  padding: 10px 28px;
  border-radius: 0.65rem;
  font-size: 0.875rem; font-weight: 700;
  background: var(--fv-gold);
  border: 1px solid var(--fv-gold-border);
  color: #FAEEDA;
  cursor: pointer;
  transition: all 0.15s ease;
}
.fv-btn-submit:hover:not(:disabled) {
  background: var(--fv-gold-hover);
}

/* ── Table ─────────────────────────────────────────────────────── */
.fv-th {
  padding: 10px 16px;
  font-size: 0.65rem; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.09em;
  color: var(--fv-text-muted);
}
.fv-td {
  padding: 12px 16px;
  font-size: 0.875rem;
}
.fv-table-row {
  border-bottom: 1px solid var(--fv-bg);
  background: var(--fv-bg-card);
  transition: background 0.12s ease;
}
.fv-table-row:last-child { border-bottom: none; }
.fv-table-row:hover { background: var(--fv-bg-hover); }

/* ── Status badges ─────────────────────────────────────────────── */
.fv-status-badge {
  display: inline-flex; align-items: center;
  padding: 3px 10px; border-radius: 9999px;
  font-size: 0.65rem; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.07em;
}
.fv-status-success {
  background: rgba(20,144,168,0.12);
  border: 1px solid rgba(20,144,168,0.3);
  color: var(--zv-cyan, #48C4D8);
}
.fv-status-error {
  background: rgba(239,68,68,0.10);
  border: 1px solid rgba(239,68,68,0.25);
  color: var(--zv-red, #f87171);
}
.fv-status-warning {
  background: var(--fv-gold-dim);
  border: 1px solid var(--fv-gold-border);
  color: var(--zv-amber, #FAC775);
}

/* ── Delete button ─────────────────────────────────────────────── */
.fv-delete-btn {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 5px 12px; border-radius: 0.5rem;
  font-size: 0.75rem; font-weight: 600;
  color: var(--zv-red, #f87171);
  background: rgba(239,68,68,0.07);
  border: 1px solid rgba(239,68,68,0.2);
  cursor: pointer;
  transition: all 0.15s ease;
}
.fv-delete-btn:hover:not(:disabled) {
  background: rgba(239,68,68,0.15);
  border-color: rgba(239,68,68,0.4);
}
</style>