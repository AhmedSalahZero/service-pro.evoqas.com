<template>
  <div v-if="!rows.length" class="text-sm fv-text-label py-3">No calculators here yet.</div>
  <div v-else class="overflow-x-auto">
    <table class="w-full">
      <thead>
        <tr>
          <th class="th text-left">Calculator</th>
          <th class="th text-left">Service</th>
          <th class="th text-left">Date</th>
          <th class="th text-right">Days</th>
          <th class="th text-right">Price (no VAT)</th>
          <th class="th text-right">Price (with VAT)</th>
          <th class="th text-right">Net profit</th>
          <th class="th"></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="r in rows" :key="r.id" data-test="calc-row">
          <td class="td">
            <Link :href="route('company.price-calc.edit', [company.id, r.id])" class="font-semibold"
              style="color:var(--fv-text-primary);">{{ r.name }}</Link>
          </td>
          <td class="td" style="color:var(--fv-text-label);">{{ r.service_item_name || '—' }}</td>
          <td class="td" style="color:var(--fv-text-label);">{{ r.calc_date || '—' }}</td>
          <td class="td text-right" style="color:var(--zv-cyan, #48C4D8); font-weight:600;">{{ r.delivery_days }}</td>
          <td class="td text-right" style="color:var(--fv-gold); font-weight:700;">{{ fmt(r.price_ex_vat) }}</td>
          <td class="td text-right" style="color:var(--fv-gold);">{{ fmt(r.price_inc_vat) }}</td>
          <td class="td text-right" style="color:var(--zv-green, #34d399);">
            {{ fmt(r.net_profit) }} <span class="text-xs opacity-80">({{ fmt(r.net_profit_pct) }}%)</span>
          </td>
          <td class="td">
            <div class="flex justify-end gap-2">
              <Link :href="route('company.price-calc.edit', [company.id, r.id])"
                class="fv-btn-secondary px-2.5 py-1 rounded-md text-xs">Open</Link>
              <a :href="route('company.price-calc.export', [company.id, r.id])" data-test="export-row"
                class="fv-btn-secondary px-2.5 py-1 rounded-md text-xs">Excel</a>
              <button v-if="canDelete" @click="$emit('remove', r)"
                class="fv-btn-secondary px-2.5 py-1 rounded-md text-xs"
                style="color:var(--zv-red, #f87171);">Delete</button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
  rows:      { type: Array,   default: () => [] },
  company:   { type: Object,  required: true },
  canDelete: { type: Boolean, default: false },
})
defineEmits(['remove'])

const fmt = (n) => Number(n ?? 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
</script>

<style scoped>
.th { padding: 0.5rem 0.75rem; font-size: 0.75rem; font-weight: 600; color: var(--fv-text-label); border-bottom: 1px solid var(--fv-border); }
.td { padding: 0.5rem 0.75rem; font-size: 0.875rem; border-bottom: 1px solid var(--fv-border); }
</style>
