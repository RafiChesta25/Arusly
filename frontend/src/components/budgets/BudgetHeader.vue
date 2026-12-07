<script setup>
import { Calendar, ChevronDown, Plus } from 'lucide-vue-next'

const props = defineProps({
  activeTab: { type: String, default: 'Ringkasan' },
  hasPeriodSelector: { type: Boolean, default: false },
  selectedPeriodKey: { type: [String, Number], default: '' },
  periodGroups: { type: Array, default: () => [] },
  groupLabel: { type: Function, default: (group) => String(group ?? '') },
})

const emit = defineEmits(['change-tab', 'period-change', 'create-budget'])

const tabs = ['Ringkasan', 'Tren', 'Kategori']

// Kunci periode: sesuaikan jika composable memakai nama field lain.
const keyOf = (group) => group?.key ?? group?.period_key ?? group?.id

// <select> selalu mengembalikan string -> kembalikan kunci ASLI milik grup.
function handlePeriodChange(event) {
  const group = props.periodGroups.find(
    (item) => String(keyOf(item)) === event.target.value,
  )

  if (group) emit('period-change', keyOf(group))
}
</script>

<template>
  <section class="bh">
    <h1 class="bh-title">Anggaran</h1>

    <div class="bh-row">
      <div class="bh-tabs" role="tablist" aria-label="Tampilan anggaran">
        <button
          v-for="tab in tabs"
          :key="tab"
          type="button"
          role="tab"
          class="bh-tab"
          :class="{ 'bh-tab-active': activeTab === tab }"
          :aria-selected="activeTab === tab"
          @click="emit('change-tab', tab)"
        >
          {{ tab }}
        </button>
      </div>

      <div class="bh-actions">
        <div v-if="hasPeriodSelector" class="bh-period">
          <Calendar :size="15" class="bh-period-icon" aria-hidden="true" />
          <select
            class="bh-select"
            aria-label="Pilih periode anggaran"
            :value="String(selectedPeriodKey)"
            @change="handlePeriodChange"
          >
            <option
              v-for="group in periodGroups"
              :key="keyOf(group)"
              :value="String(keyOf(group))"
            >
              {{ groupLabel(group) }}
            </option>
          </select>
          <ChevronDown :size="15" class="bh-period-chevron" aria-hidden="true" />
        </div>

        <button type="button" class="bh-create" @click="emit('create-budget')">
          <Plus :size="14" :stroke-width="2.4" aria-hidden="true" />
          Buat Anggaran Baru
        </button>
      </div>
    </div>
  </section>
</template>

<style scoped>
.bh {
  margin-bottom: 22px;
}

.bh-title {
  margin: 0 0 14px;
  color: #0f2e2a;
  font-size: 22px;
  font-weight: 700;
}

.bh-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.bh-tabs {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px;
  border: 1px solid #e8eef2;
  border-radius: 999px;
  background: #f1f5f9;
}

.bh-tab {
  min-height: 30px;
  padding: 0 16px;
  border: 1px solid transparent;
  border-radius: 999px;
  background: transparent;
  color: #64748b;
  font: inherit;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.2s, color 0.2s, border-color 0.2s;
}

.bh-tab-active {
  border-color: #2bbf8a;
  background: #fff;
  color: #183c35;
  box-shadow: 0 1px 4px rgb(20 45 42 / 8%);
}

.bh-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  margin-left: auto;
}

.bh-period {
  position: relative;
  display: flex;
  min-width: 0;
}

.bh-period > svg {
  position: absolute;
  top: 50%;
  color: #0d7a68;
  pointer-events: none;
  transform: translateY(-50%);
}

.bh-period-icon {
  left: 13px;
}

.bh-period-chevron {
  right: 12px;
}

.bh-select {
  width: 100%;
  min-height: 40px;
  padding: 0 36px;
  appearance: none;
  border: 1px solid #dbe7e2;
  border-radius: 999px;
  background: #fff;
  color: #24463e;
  font: inherit;
  font-size: 12px;
  font-weight: 600;
  text-overflow: ellipsis;
  cursor: pointer;
}

.bh-select:hover {
  border-color: #7bcab4;
  background: #f4fbf8;
}

.bh-create {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 36px;
  padding: 0 18px;
  border: 0;
  border-radius: 999px;
  background: #0d7a68;
  color: #fff;
  font: inherit;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.bh-create:hover {
  background: #0b6a5a;
}

.bh-tab:focus-visible,
.bh-select:focus-visible,
.bh-create:focus-visible {
  outline: 2px solid #079c8d;
  outline-offset: 2px;
}

@media (max-width: 640px) {
  .bh {
    margin-bottom: 18px;
  }

  .bh-title {
    font-size: 20px;
  }

  .bh-tabs {
    width: 100%;
  }

  .bh-tab {
    flex: 1;
    min-height: 36px;
    padding: 0 9px;
  }

  .bh-actions {
    width: 100%;
    margin-left: 0;
  }

  .bh-period,
  .bh-create {
    flex: 1 1 160px;
    min-height: 44px;
  }

  /* 16px mencegah iOS memperbesar layar saat disentuh. */
  .bh-select {
    font-size: 16px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .bh-tab {
    transition: none;
  }
}
</style>