<script setup>
import { ref, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company:  Object,
  roles:    Array,   // [{ key, label, matrix:{feature:{view,create,edit,delete}}, custom }]
  features: Array,   // [{ key, label }]
  actions:  Array,   // ['view','create','edit','delete']
})

const activeRole = ref(props.roles[0]?.key)
const saving = ref(false)

// Editable copy of every role's matrix
const draft = ref(Object.fromEntries(props.roles.map(r => [r.key, JSON.parse(JSON.stringify(r.matrix))])))
const dirty = ref({})

const current = computed(() => draft.value[activeRole.value])
const activeInfo = computed(() => props.roles.find(r => r.key === activeRole.value))
const actionLabel = { view: 'View', create: 'Create', edit: 'Edit', delete: 'Delete' }

function toggle(feature, action) {
  const row = current.value[feature]
  row[action] = !row[action]
  // Without View nothing else makes sense; adding anything turns View on
  if (action === 'view' && !row.view) { row.create = row.edit = row.delete = false }
  if (action !== 'view' && row[action]) row.view = true
  dirty.value[activeRole.value] = true
}

function setRow(feature, on) {
  const row = current.value[feature]
  props.actions.forEach(a => { row[a] = on })
  dirty.value[activeRole.value] = true
}

function setColumn(action, on) {
  props.features.forEach(f => {
    const row = current.value[f.key]
    row[action] = on
    if (action === 'view' && !on) { row.create = row.edit = row.delete = false }
    if (action !== 'view' && on) row.view = true
  })
  dirty.value[activeRole.value] = true
}

function save() {
  saving.value = true
  router.put(route('company.permissions.update', [props.company.id, activeRole.value]),
    { matrix: current.value },
    { preserveScroll: true, onSuccess: () => { dirty.value[activeRole.value] = false }, onFinish: () => { saving.value = false } })
}

function resetDefaults() {
  if (!confirm('Put ' + activeInfo.value.label + ' back to the standard permissions?')) return
  router.delete(route('company.permissions.reset', [props.company.id, activeRole.value]), {
    preserveScroll: true,
    onSuccess: () => { window.location.reload() },
  })
}
</script>

<template>
  <Head title="Roles & Permissions" />
  <AuthenticatedLayout>
    <div class="max-w-5xl mx-auto px-4 py-8">
      <nav class="flex items-center gap-2 text-xs mb-2">
        <span class="fv-text-muted">{{ company.name }}</span>
        <span class="fv-text-muted opacity-40">/</span>
        <span style="color:var(--fv-gold); font-weight:600;">Permissions</span>
      </nav>
      <h1 class="text-2xl font-bold fv-text-primary">Roles &amp; Permissions</h1>
      <p class="fv-text-label text-sm mt-1 mb-6">
        Choose what each role may do in every feature. Company Admin always has all permissions.
        Changes apply to everyone with that role straight after saving.
      </p>

      <!-- Role tabs -->
      <div class="flex flex-wrap gap-2 mb-5">
        <button v-for="r in roles" :key="r.key" @click="activeRole = r.key"
          class="px-4 py-2 rounded-lg text-sm font-semibold transition-all"
          :style="activeRole === r.key
            ? 'background:rgba(20,144,168,0.2); color:var(--fv-teal, #1490A8); border:1px solid var(--fv-teal, #1490A8);'
            : 'background:rgba(11,34,64,0.6); color:var(--fv-text-label); border:1px solid var(--fv-border);'">
          {{ r.label }}<span v-if="dirty[r.key]" style="color:var(--fv-gold);"> •</span>
        </button>
      </div>

      <div class="fv-card">
        <table class="w-full text-sm">
          <thead>
            <tr style="border-bottom:1px solid var(--fv-border);">
              <th class="text-left py-3 px-3 fv-text-label">Feature</th>
              <th v-for="a in actions" :key="a" class="py-3 px-3 text-center fv-text-label">
                {{ actionLabel[a] }}
                <div class="text-xs font-normal">
                  <button @click="setColumn(a, true)" class="underline" style="color:var(--fv-teal, #1490A8);">all</button>
                  ·
                  <button @click="setColumn(a, false)" class="underline fv-text-muted">none</button>
                </div>
              </th>
              <th class="py-3 px-3"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="f in features" :key="f.key" style="border-bottom:1px solid var(--fv-border);">
              <td class="py-3 px-3 fv-text-primary font-medium">{{ f.label }}</td>
              <td v-for="a in actions" :key="a" class="py-3 px-3 text-center">
                <input type="checkbox" :checked="current[f.key][a]" @change="toggle(f.key, a)"
                  :aria-label="activeInfo.label + ' ' + actionLabel[a] + ' ' + f.label"
                  class="w-4 h-4 cursor-pointer" style="accent-color:#1490A8;" />
              </td>
              <td class="py-3 px-3 text-right text-xs whitespace-nowrap">
                <button @click="setRow(f.key, true)" class="underline" style="color:var(--fv-teal, #1490A8);">all</button>
                ·
                <button @click="setRow(f.key, false)" class="underline fv-text-muted">none</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex items-center gap-3 mt-5">
        <button @click="save" :disabled="saving"
          class="px-5 py-2 rounded-lg text-sm font-bold"
          style="background:var(--fv-gold, #BA7517); color:#0b1b30;">
          {{ saving ? 'Saving…' : 'Save ' + activeInfo.label + ' permissions' }}
        </button>
        <button @click="resetDefaults" class="px-4 py-2 rounded-lg text-sm fv-text-label"
          style="border:1px solid var(--fv-border);">Reset to standard</button>
        <span v-if="activeInfo.custom" class="text-xs fv-text-muted">Custom permissions saved</span>
        <span v-else class="text-xs fv-text-muted">Using the standard permissions</span>
      </div>

      <p class="text-xs fv-text-muted mt-6">
        User management and this screen stay with the Company Admin only. A person who cannot View a feature
        will not see it in the menu and cannot open it.
      </p>
    </div>
  </AuthenticatedLayout>
</template>
