<script setup>
import { computed, ref, watch } from 'vue'

import {
  Wallet,
  Plus,
  CheckCircle2,
} from 'lucide-vue-next'

import {
  formatRupiah,
  formatCompactAmount,
  formatPercentage,
} from '../../utils/budgetFormatters'

const props = defineProps({
  hasBudget: {
    type: Boolean,
    required: true,
  },
  categoryItems: {
    type: Array,
    default: () => [],
  },
  largestShare: {
    type: [Number, String],
    default: 0,
  },
  largestCategory: {
    type: Object,
    default: null,
  },
  warningItems: {
    type: Array,
    default: () => [],
  },
  selectedGroup: {
    type: Object,
    default: null,
  },
  categoryFilters: {
    type: Array,
    default: () => [],
  },
  categoryFilter: {
    type: String,
    default: 'Semua',
  },
  filteredCategoryItems: {
    type: Array,
    default: () => [],
  },
  allocationItems: {
    type: Array,
    default: () => [],
  },
  categoryColors: {
    type: Array,
    required: true,
  },
  reserve: {
    type: Object,
    default: null,
  },
  mostUsedCategory: {
    type: Object,
    default: null,
  },
  categoryIcon: {
    type: Function,
    required: true,
  },
  statusLabel: {
    type: Function,
    required: true,
  },
  progressWidth: {
    type: Function,
    required: true,
  },
})

const emit = defineEmits([
  'create-budget',
  'edit-budget',
  'delete-budget',
  'update-category-filter',
])

const allocationCanvas = ref(null)

// Memberikan akses canvas kepada BudgetView untuk Chart.js.
// Irisan donat yang sedang dipilih (null = tampilkan total).
const activeIndex = ref(null)
const activeSlice = computed(() => props.allocationItems[activeIndex.value] ?? null)

watch(() => props.allocationItems, () => {
  activeIndex.value = null
})

defineExpose({
  getAllocationCanvas: () => allocationCanvas.value,
  setActiveSlice: (index) => {
    activeIndex.value = index
  },
})
</script>

<template>
  <div v-if="hasBudget && categoryItems.length" class="category-tab">
    <section class="budget-summary-grid">
      <article class="budget-summary-card">
        <div class="budget-summary-top">
          <span>Alokasi Terbesar</span>
          <span class="budget-status-badge badge-safe">
            {{ formatPercentage(largestShare) }}% dari total
          </span>
        </div>

        <h2>{{ formatRupiah(largestCategory?.amount_limit) }}</h2>

        <p>
          {{ largestCategory?.name }}
          (terpakai {{ formatRupiah(largestCategory?.spent_amount) }}
          / {{ formatPercentage(largestCategory?.usage_percentage) }}%)
        </p>
      </article>

      <article class="budget-summary-card">
        <div class="budget-summary-top">
          <span>Kategori Waspada</span>
          <span
            class="budget-status-badge"
            :class="warningItems.length ? 'badge-warning' : 'badge-safe'"
          >
            {{ warningItems.length ? 'Perlu Perhatian' : 'Aman' }}
          </span>
        </div>

        <h2>{{ warningItems.length }} Kategori</h2>

        <p>
          {{ warningItems.map((item) => item.name).join(', ') || 'Semua dalam batas aman' }}
        </p>
      </article>

      <article class="budget-summary-card">
        <div class="budget-summary-top">
          <span>Total Kategori Aktif</span>
          <span class="budget-status-badge badge-neutral">
            {{ categoryItems.length }} Kategori
          </span>
        </div>

        <h2 class="accent">
          {{ formatRupiah(selectedGroup?.categories?.total_allocation ?? 0) }}
        </h2>
        <p>Total alokasi kategori periode ini</p>
      </article>
    </section>

    <section class="budget-overview-grid">
      <article class="budget-panel">
        <div class="budget-panel-heading">
          <div>
            <h2>Daftar Rincian Anggaran per Kategori</h2>
            <p>Monitor alokasi, realisasi pemakaian, dan sisa dana.</p>
          </div>

          <div class="budget-category-filters">
            <button
              v-for="filter in categoryFilters"
              :key="filter"
              type="button"
              :class="{ 'filter-active': categoryFilter === filter }"
              :aria-pressed="categoryFilter === filter"
              @click="emit('update-category-filter', filter)"
            >
              {{ filter }}
              <template v-if="filter === 'Semua'">({{ categoryItems.length }})</template>
            </button>
          </div>
        </div>

        <div class="budget-category-totals">
          <span>
            Total alokasi
            <strong>{{ formatRupiah(selectedGroup?.categories?.total_allocation ?? 0) }}</strong>
          </span>
          <span>
            Total terpakai
            <strong>{{ formatRupiah(selectedGroup?.categories?.total_spent ?? 0) }}</strong>
          </span>
        </div>

        <p
          v-if="!filteredCategoryItems.length"
          class="budget-category-filter-empty"
        >
          Tidak ada kategori pada filter ini.
        </p>

        <div class="category-budget-list">
          <article
            v-for="item in filteredCategoryItems"
            :key="item.budget_id"
            class="category-budget-item"
          >
            <div class="category-budget-info">
              <div class="category-budget-icon" :class="`icon-${item.status}`">
                <component :is="categoryIcon(item.icon)" :size="16" />
              </div>

              <div class="category-budget-name">
                <strong>{{ item.name }}</strong>
                <small>Plafon: {{ formatRupiah(item.amount_limit) }}</small>
              </div>

              <div class="category-budget-actions">
                <span class="budget-status-badge" :class="`badge-${item.status}`">
                  {{ statusLabel(item.status) }} ({{ formatPercentage(item.usage_percentage) }}%)
                </span>

                <button
                  type="button"
                  class="budget-edit-button"
                  :aria-label="`Ubah anggaran ${item.name}`"
                  @click="emit('edit-budget', item)"
                >
                  Edit
                </button>

                <button
                  type="button"
                  class="budget-delete-button"
                  :aria-label="`Hapus anggaran ${item.name}`"
                  @click="emit('delete-budget', item)"
                >
                  Hapus
                </button>
              </div>
            </div>

            <div class="category-progress-track">
              <span
                :class="`progress-${item.status}`"
                :style="{ width: progressWidth(item.usage_percentage) }"
              ></span>
            </div>

            <div class="budget-category-metrics">
              <span>
                Terpakai:
                <strong>{{ formatRupiah(item.spent_amount) }}</strong>
              </span>

              <span>
                Sisa:
                <strong
                  :class="Number(item.remaining_amount) < 0 ? 'budget-negative' : 'accent'"
                >
                  {{ formatRupiah(item.remaining_amount) }}
                </strong>
              </span>
            </div>
          </article>
        </div>

        <div
          v-if="reserve?.status === 'available'"
          class="budget-category-reserve"
        >
          <span>
            Cadangan &amp; belum dialokasikan:
            <strong>{{ formatRupiah(reserve.amount) }}</strong>
          </span>
          <span class="budget-status-badge badge-safe">Tersimpan</span>
        </div>
      </article>

      <div class="budget-side">
        <article class="budget-panel">
          <div class="budget-panel-heading">
            <h2>Distribusi Alokasi Anggaran</h2>
          </div>

          <div v-if="allocationItems.length" class="budget-allocation-content">
            <div class="budget-allocation-donut">
              <canvas
                ref="allocationCanvas"
                role="img"
                aria-label="Grafik donat distribusi alokasi anggaran"
                @mouseleave="activeIndex = null"
              ></canvas>

              <div class="budget-allocation-center">
                <strong>
                  {{
                    formatCompactAmount(activeSlice
                      ? activeSlice.amount_limit
                      : selectedGroup?.categories?.total_allocation ?? 0)
                  }}
                </strong>
                <small>{{ activeSlice?.name ?? 'Total Pos' }}</small>
              </div>
            </div>

            <ul class="budget-allocation-list">
              <li v-for="(item, index) in allocationItems" :key="item.budget_id">
                <i
                  :style="{
                    backgroundColor: categoryColors[index % categoryColors.length],
                  }"
                ></i>
                <span>
                  {{ item.name }}
                  <small>{{ formatRupiah(item.amount_limit) }}</small>
                </span>
                <strong>{{ formatPercentage(item.percentage) }}%</strong>
              </li>
            </ul>
          </div>
        </article>

        <article v-if="mostUsedCategory" class="budget-category-insight">
          <span class="budget-insight-icon">
            <CheckCircle2 :size="16" />
          </span>

          <div>
            <strong>Insight Kategori</strong>
            <p>
              {{ mostUsedCategory.name }} memiliki pemakaian tertinggi
              ({{ formatPercentage(mostUsedCategory.usage_percentage) }}%).
            </p>
          </div>
        </article>
      </div>
    </section>
  </div>

  <section v-else class="budget-panel budget-empty-panel">
    <Wallet :size="32" />
    <h2>Belum ada anggaran kategori</h2>

    <p>
      Anggaran kategori hanya menampilkan cakupan kategori pengeluaran.
      Anggaran keseluruhan tetap tersedia di tab Ringkasan.
    </p>

    <button
      type="button"
      class="budget-primary-button"
      @click="emit('create-budget')"
    >
      <Plus :size="15" />
      Buat Anggaran Kategori
    </button>
  </section>
</template>

<style scoped>
/* Mobile first: dasar untuk ponsel, melebar mengikuti ruang konten. */
.category-tab {
  container-type: inline-size;
}

h2,
p {
  margin: 0;
}

.budget-summary-grid,
.budget-overview-grid,
.budget-side {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  gap: 12px;
}

.budget-overview-grid {
  margin-top: 16px;
  align-items: start;
}

.budget-summary-card,
.budget-panel {
  min-width: 0;
  padding: 14px;
  border: 1px solid #e8efec;
  border-radius: 12px;
  background: #fff;
}

.budget-summary-top,
.budget-panel-heading,
.budget-category-totals,
.budget-category-metrics,
.budget-category-reserve {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 6px 12px;
}

.budget-summary-top {
  color: #6f807a;
  font-size: 12px;
}

.budget-summary-card h2 {
  margin: 8px 0;
  overflow-wrap: anywhere;
  color: #183c35;
  font-size: 18px;
}

.budget-summary-card p {
  color: #6f807a;
  font-size: 11px;
  line-height: 1.5;
}

.budget-summary-card h2.accent,
.accent,
.budget-category-metrics strong.accent {
  color: #067565;
}

.budget-status-badge {
  padding: 4px 8px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 600;
}

.badge-safe,
.badge-normal {
  background: #e4f8ed;
  color: #067565;
}

.badge-warning {
  background: #fff0d9;
  color: #8a560c;
}

.badge-over {
  background: #fde5e8;
  color: #b4233a;
}

.badge-neutral {
  background: #edf2f0;
  color: #52665e;
}

.budget-panel-heading h2 {
  color: #24463e;
  font-size: 13px;
}

.budget-panel-heading p {
  margin-top: 3px;
  color: #7b8a85;
  font-size: 11px;
}

.budget-category-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.budget-category-filters button,
.budget-edit-button {
  min-height: 40px;
  padding: 4px 11px;
  border: 1px solid transparent;
  border-radius: 999px;
  background: transparent;
  color: #6f807a;
  font-size: 11px;
  cursor: pointer;
}

.budget-category-filters button.filter-active {
  border-color: #ccebe0;
  background: #eaf8f1;
  color: #067565;
  font-weight: 600;
}

.budget-edit-button,
.budget-delete-button {
  min-width: 44px;
  padding: 4px 11px;
  border: 0;
  background: transparent;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
}

.budget-edit-button {
  color: #067565;
}

.budget-delete-button {
  color: #b4233a;
}

.budget-category-totals {
  justify-content: flex-start;
  margin-top: 10px;
  color: #7b8a85;
  font-size: 11px;
}

.budget-category-totals strong,
.budget-category-metrics strong,
.budget-category-reserve strong {
  color: #24463e;
}

.budget-category-filter-empty {
  padding: 24px 10px;
  color: #7b8a85;
  font-size: 11px;
  text-align: center;
}

.category-budget-list {
  display: grid;
  gap: 8px;
  margin-top: 10px;
}

.category-budget-item {
  min-width: 0;
  padding: 10px;
  border-radius: 10px;
  background: #fafcfb;
}

.category-budget-info {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.category-budget-icon {
  display: grid;
  width: 30px;
  height: 30px;
  flex: 0 0 30px;
  place-items: center;
  border-radius: 8px;
  background: #e5f8f0;
  color: #078b79;
}

.icon-warning {
  background: #fff0d9;
  color: #b87812;
}

.icon-over {
  background: #fde5e8;
  color: #b4233a;
}

.category-budget-name {
  display: grid;
  flex: 1;
  min-width: 0;
  overflow-wrap: anywhere;
  color: #2f4a42;
  font-size: 12px;
}

.category-budget-name small {
  color: #7b8a85;
  font-size: 10px;
}

/* Ponsel: badge dan tombol Edit turun ke baris sendiri. */
.category-budget-actions {
  display: flex;
  width: 100%;
  align-items: center;
  justify-content: space-between;
  gap: 4px;
}

.category-progress-track {
  height: 5px;
  margin: 8px 0;
  overflow: hidden;
  border-radius: 10px;
  background: #edf3f0;
}

.category-progress-track span {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: #079c8d;
}

.category-progress-track span.progress-warning {
  background: #f59e0b;
}

.category-progress-track span.progress-over {
  background: #e05262;
}

.budget-category-metrics {
  color: #6f807a;
  font-size: 11px;
}

.budget-category-metrics strong.budget-negative {
  color: #b4233a;
}

.budget-category-reserve {
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid #edf2ef;
  color: #6f807a;
  font-size: 11px;
}

.budget-primary-button {
  display: inline-flex;
  min-height: 44px;
  align-items: center;
  justify-content: center;
  gap: 7px;
  padding: 7px 16px;
  border: 0;
  border-radius: 999px;
  background: #078b79;
  color: #fff;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.budget-allocation-content {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 16px;
  margin-top: 14px;
}

.budget-allocation-donut {
  position: relative;
  width: 120px;
  height: 120px;
  flex: 0 0 120px;
}

.budget-allocation-donut canvas {
  position: absolute;
  inset: 0;
}

.budget-allocation-center {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  color: #315349;
  font-size: 12px;
  pointer-events: none;
}

.budget-allocation-center small {
  max-width: 70px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: #7b8a85;
  font-size: 9px;
}

.budget-allocation-list {
  display: grid;
  flex: 1 1 160px;
  min-width: 0;
  gap: 8px;
  margin: 0;
  padding: 0;
  color: #41564e;
  font-size: 11px;
  list-style: none;
}

.budget-allocation-list li {
  display: flex;
  align-items: baseline;
  gap: 6px;
}

.budget-allocation-list i {
  width: 7px;
  height: 7px;
  flex: 0 0 7px;
  border-radius: 50%;
}

.budget-allocation-list span {
  flex: 1;
  min-width: 0;
  overflow-wrap: anywhere;
}

.budget-allocation-list small {
  display: block;
  color: #7b8a85;
  font-size: 10px;
}

.budget-category-insight {
  display: flex;
  gap: 10px;
  padding: 14px;
  border: 1px solid #cdeee2;
  border-radius: 12px;
  background: #e9f8f2;
  color: #31594e;
  font-size: 12px;
  line-height: 1.6;
}

.budget-insight-icon {
  display: grid;
  width: 22px;
  height: 22px;
  flex: 0 0 22px;
  place-items: center;
  border-radius: 50%;
  background: #078b79;
  color: #fff;
}

.budget-empty-panel {
  display: flex;
  min-height: 260px;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 9px;
  color: #7b8a85;
  text-align: center;
}

.budget-empty-panel > svg {
  color: #9fc4b9;
}

.budget-empty-panel h2 {
  color: #33524a;
  font-size: 15px;
}

.budget-empty-panel p {
  max-width: 380px;
  font-size: 11px;
  line-height: 1.6;
}

@container (min-width: 480px) {
  .category-budget-actions {
    width: auto;
  }
}

@container (min-width: 620px) {
  .budget-summary-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@container (min-width: 760px) {
  .budget-overview-grid {
    grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  }
}
</style>