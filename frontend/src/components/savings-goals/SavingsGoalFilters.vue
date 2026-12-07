<script setup>
defineProps({
  selected: { type: String, default: 'all' },
})
const emit = defineEmits(['change'])

const statusFilters = [
  { label: 'Semua', value: 'all' },
  { label: 'Aktif', value: 'active' },
  { label: 'Dijeda', value: 'paused' },
  { label: 'Diarsipkan', value: 'archived' },
]
</script>

<template>
  <div class="sg-filters" role="tablist" aria-label="Filter status target">
    <button
      v-for="filter in statusFilters"
      :key="filter.value"
      type="button"
      role="tab"
      :aria-selected="selected === filter.value"
      :class="{ selected: selected === filter.value }"
      @click="emit('change', filter.value)"
    >
      {{ filter.label }}
    </button>
  </div>
</template>

<style scoped>
.sg-filters { display: flex; gap: 10px; margin-bottom: 18px; overflow-x: auto; scrollbar-width: none; }
.sg-filters button { min-height: 32px; flex: 0 0 auto; padding: 0 18px; border: 0; border-radius: 20px; background: #fff; color: var(--muted); font-size: 12px; }
.sg-filters button.selected { background: var(--green); color: #fff; font-weight: 700; }

@media (max-width: 640px) {
  .sg-filters button { min-height: 40px; }
}
</style>
