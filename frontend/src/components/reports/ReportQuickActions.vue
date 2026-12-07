<script setup>
import { ChevronRight, Download, PieChart, RefreshCw, TrendingDown, TrendingUp } from 'lucide-vue-next'
import ReportExportMenu from './ReportExportMenu.vue'

defineProps({
  canExport: Boolean,
  isExporting: Boolean,
})

const emit = defineEmits(['select-report', 'export'])

const actions = [
  {
    key: 'income',
    title: 'Laporan Pemasukan',
    hint: 'Rincian semua pemasukan.',
    icon: TrendingUp,
    tone: 'income',
    tab: 'categories',
    category: 'income',
  },
  {
    key: 'expense',
    title: 'Laporan Pengeluaran',
    hint: 'Rincian semua pengeluaran.',
    icon: TrendingDown,
    tone: 'expense',
    tab: 'categories',
    category: 'expense',
  },
  {
    key: 'categories',
    title: 'Laporan Kategori',
    hint: 'Ringkasan per kategori.',
    icon: PieChart,
    tone: 'category',
    tab: 'categories',
    category: 'all',
  },
]

function selectAction(action) {
  emit('select-report', { tab: action.tab, category: action.category })
}
</script>

<template>
  <aside class="report-panel report-quick">
    <div class="report-quick-heading">
      <h2>Laporan Cepat</h2>
      <p>Buka rincian laporan sesuai periode yang sedang aktif.</p>
    </div>

    <div class="report-quick-list">
      <button
        v-for="action in actions"
        :key="action.key"
        type="button"
        class="report-quick-button"
        @click="selectAction(action)"
      >
        <span class="report-quick-icon" :class="`report-quick-icon-${action.tone}`">
          <component :is="action.icon" :size="16" />
        </span>

        <span class="report-quick-copy">
          <strong>{{ action.title }}</strong>
          <small>{{ action.hint }}</small>
        </span>

        <ChevronRight :size="15" class="report-quick-chevron" aria-hidden="true" />
      </button>

      <ReportExportMenu
        :can-export="canExport"
        :is-exporting="isExporting"
        @export="emit('export', $event)"
      >
        <template #trigger="{ open, toggle, disabled, exporting }">
          <button
            type="button"
            class="report-quick-button"
            :disabled="disabled"
            :aria-expanded="open"
            aria-haspopup="menu"
            :title="disabled && !exporting ? 'Data laporan belum siap.' : 'Pilih format unduhan.'"
            @click="toggle"
          >
            <span class="report-quick-icon report-quick-icon-export">
              <Download :size="16" />
            </span>

            <span class="report-quick-copy">
              <strong>Laporan PDF / Excel</strong>
              <small>Unduh laporan dalam format PDF atau Excel.</small>
            </span>

            <RefreshCw
              v-if="exporting"
              :size="15"
              class="report-quick-spin report-quick-chevron"
              aria-hidden="true"
            />
            <ChevronRight v-else :size="15" class="report-quick-chevron" aria-hidden="true" />
          </button>
        </template>
      </ReportExportMenu>
    </div>
  </aside>
</template>

<style scoped>
.report-panel {
  min-width: 0;
  border: 1px solid #e6ecee;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 1px 2px rgba(15, 40, 40, .015);
}

.report-quick {
  padding: 16px;
}

.report-quick-heading h2 {
  margin: 0;
  color: #121b22;
  font: 700 14px 'Plus Jakarta Sans', sans-serif;
  letter-spacing: -.2px;
}

.report-quick-heading p {
  margin: 3px 0 0;
  color: #8a98a3;
  font-size: 11px;
  line-height: 1.5;
}

.report-quick-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: 14px;
}

.report-quick-list :deep(.export-menu) {
  width: 100%;
}

.report-quick-button {
  width: 100%;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px;
  border: 1px solid #edf2f1;
  border-radius: 10px;
  background: #fbfdfd;
  text-align: left;
  transition: border-color .15s, background .15s;
}

.report-quick-button:hover:not(:disabled) {
  border-color: #b8e2d4;
  background: #f5fbf8;
}

.report-quick-button:disabled {
  cursor: progress;
  opacity: .72;
}

.report-quick-icon {
  width: 32px;
  height: 32px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  border-radius: 8px;
}

.report-quick-icon-income {
  background: #e5f7f0;
  color: #00906f;
}

.report-quick-icon-expense {
  background: #eaf4fe;
  color: #2f8fe0;
}

.report-quick-icon-category {
  background: #eef0fd;
  color: #5b63d3;
}

.report-quick-icon-export {
  background: #e9f8f2;
  color: #0b8b70;
}

.report-quick-copy {
  min-width: 0;
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.report-quick-copy strong {
  color: #34475c;
  font-size: 11px;
  font-weight: 700;
}

.report-quick-copy small {
  color: #92a0ab;
  font-size: 9px;
  line-height: 1.4;
}

.report-quick-chevron {
  flex: 0 0 auto;
  color: #a9b7c1;
}

.report-quick-spin {
  animation: report-quick-spin .9s linear infinite;
}

@keyframes report-quick-spin {
  to { transform: rotate(360deg); }
}

@media (max-width: 640px) {
  .report-quick {
    padding: 14px;
  }

  .report-quick-button {
    min-height: 52px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .report-quick-spin {
    animation: none;
  }
}
</style>
