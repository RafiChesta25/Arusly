<script setup>
import { computed, ref } from 'vue'
import { Plus } from 'lucide-vue-next'

import { formatRupiah, formatPercentage } from '../../utils/budgetFormatters'

/*
 * Semua prop dideklarasikan (termasuk yang tidak dirender di desain ini) agar
 * kontrak dengan BudgetsView tetap sama DAN objek data tidak "bocor" ke DOM
 * sebagai atribut HTML (perilaku bawaan Vue untuk prop yang tidak dideklarasikan).
 */
const props = defineProps({
  hasBudget: { type: Boolean, default: false },
  totalBudget: { type: [Number, String], default: 0 },
  totalSpent: { type: [Number, String], default: 0 },
  selectedGroup: { type: Object, default: null },
  summary: { type: Object, default: null },
  totalUsagePercentage: { type: [Number, String], default: 0 },
  remainingBudget: { type: [Number, String], default: 0 },
  showReserve: { type: Boolean, default: false },
  reserve: { type: Object, default: null },
  categoryItems: { type: Array, default: () => [] },
  visibleCategoryItems: { type: Array, default: () => [] },
  expenseItems: { type: Array, default: () => [] },
  expenseTotal: { type: [Number, String], default: 0 },
  categoryColors: { type: Array, default: () => [] },
  categoryIcon: { type: Function, required: true },
  progressWidth: { type: Function, required: true },
})

const emit = defineEmits(['change-tab', 'create-budget', 'edit-budget', 'delete-budget'])

// Dipakai BudgetsView untuk menggambar donat & tooltip.
const expenseCanvas = ref(null)
const expenseTooltip = ref(null)

defineExpose({
  getExpenseCanvas: () => expenseCanvas.value,
  getExpenseTooltip: () => expenseTooltip.value,
})

const clamp = (value) => Math.max(0, Math.min(Number(value) || 0, 100))

const usagePercent = computed(() => clamp(props.totalUsagePercentage))
const remainingPercent = computed(() => 100 - usagePercent.value)
const isOverspent = computed(() => (Number(props.remainingBudget) || 0) < 0)

const colorAt = (index) => (
  props.categoryColors.length
    ? props.categoryColors[index % props.categoryColors.length]
    : '#079c8d'
)

const rowKey = (item, index) => item.id ?? item.category_id ?? `${item.name}-${index}`

// Nominal terpakai per kategori; jika API tidak mengirimnya, dihitung dari batas x persentase.
function spentOf(item) {
  const direct = item.spent_amount ?? item.spent ?? item.amount_spent ?? item.expense_amount

  if (direct !== undefined && direct !== null) return Number(direct) || 0

  return ((Number(item.amount_limit) || 0) * (Number(item.usage_percentage) || 0)) / 100
}

const barTone = (item) => (
  item.status === 'over' ? 'ov-tone-over' : item.status === 'warning' ? 'ov-tone-warn' : ''
)
</script>

<template>
  <!-- Belum ada anggaran -->
  <section v-if="!hasBudget" class="ov-card ov-empty">
    <h3>Belum ada anggaran</h3>
    <p>Buat anggaran pertama Anda untuk mulai memantau pengeluaran.</p>

    <button type="button" class="ov-create" @click="emit('create-budget')">
      <Plus :size="14" :stroke-width="2.4" aria-hidden="true" />
      Buat Anggaran Baru
    </button>
  </section>

  <div v-else class="ov">
    <!-- Kartu ringkasan -->
    <section class="ov-summary" aria-label="Ringkasan anggaran">
      <article class="ov-card">
        <span class="ov-label">Total Anggaran Bulan Ini</span>
        <strong class="ov-value">{{ formatRupiah(totalBudget) }}</strong>
      </article>

      <article class="ov-card">
        <span class="ov-label">Terpakai</span>
        <strong class="ov-value">{{ formatRupiah(totalSpent) }}</strong>

        <div
          class="ov-bar"
          role="progressbar"
          aria-label="Persentase anggaran terpakai"
          aria-valuemin="0"
          aria-valuemax="100"
          :aria-valuenow="usagePercent"
        >
          <span :style="{ width: progressWidth(usagePercent) }"></span>
        </div>
      </article>

      <article class="ov-card">
        <span class="ov-label">Sisa</span>

        <strong
          class="ov-value"
          :class="isOverspent ? 'ov-value-negative' : 'ov-value-positive'"
        >
          {{ formatRupiah(remainingBudget) }}
        </strong>

        <div
          class="ov-bar ov-bar-soft"
          role="progressbar"
          aria-label="Persentase anggaran tersisa"
          aria-valuemin="0"
          aria-valuemax="100"
          :aria-valuenow="remainingPercent"
        >
          <span :style="{ width: progressWidth(remainingPercent) }"></span>
        </div>
      </article>
    </section>

    <section class="ov-panels">
      <!-- Kategori Anggaran -->
      <article class="ov-card">
        <h3 class="ov-title">Kategori Anggaran</h3>

        <ul v-if="visibleCategoryItems.length" class="ov-cats">
          <li
            v-for="(item, index) in visibleCategoryItems"
            :key="rowKey(item, index)"
          >
            <div class="ov-cat">
              <span class="ov-ico" :style="{ '--c': colorAt(index) }">
                <component :is="categoryIcon(item.icon)" :size="14" aria-hidden="true" />
              </span>

              <span class="ov-cat-body">
                <span class="ov-cat-top">
                  <span class="ov-cat-name">{{ item.name }}</span>
                  <span class="ov-cat-amount">
                    {{ formatRupiah(spentOf(item)) }}
                    ({{ formatPercentage(item.usage_percentage) }}%)
                  </span>
                </span>

                <span
                  class="ov-bar ov-bar-cat"
                  :class="barTone(item)"
                  role="progressbar"
                  :aria-label="`Pemakaian ${item.name}`"
                  aria-valuemin="0"
                  aria-valuemax="100"
                  :aria-valuenow="clamp(item.usage_percentage)"
                >
                  <span :style="{ width: progressWidth(item.usage_percentage) }"></span>
                </span>
              </span>

              <div class="ov-cat-actions">
                <button
                  type="button"
                  class="ov-edit-button"
                  :aria-label="`Ubah anggaran ${item.name}`"
                  @click="emit('edit-budget', item)"
                >
                  Edit
                </button>
                <button
                  type="button"
                  class="ov-delete-button"
                  :aria-label="`Hapus anggaran ${item.name}`"
                  @click="emit('delete-budget', item)"
                >
                  Hapus
                </button>
              </div>
            </div>
          </li>
        </ul>

        <p v-else class="ov-note">Belum ada kategori anggaran.</p>
      </article>

      <!-- Kategori Pengeluaran -->
      <article class="ov-card">
        <h3 class="ov-title">Kategori Pengeluaran</h3>

        <div v-if="expenseItems.length" class="ov-donut-wrap">
          <div class="ov-donut">
            <canvas
              ref="expenseCanvas"
              role="img"
              aria-label="Diagram donat pengeluaran per kategori"
            ></canvas>

            <div ref="expenseTooltip" class="ov-tip" hidden role="status"></div>
          </div>

          <ul class="ov-legend">
            <li v-for="(item, index) in expenseItems" :key="rowKey(item, index)">
              <i :style="{ backgroundColor: colorAt(index) }"></i>
              <span class="ov-legend-name">{{ item.name }}</span>
              <b>{{ formatPercentage(item.percentage) }}%</b>
            </li>
          </ul>
        </div>

        <p v-else class="ov-note">Belum ada pengeluaran pada periode ini.</p>
      </article>
    </section>
  </div>
</template>

<style scoped>
.ov {
  display: grid;
  gap: 20px;
  min-width: 0;
}

.ov-card {
  min-width: 0;
  padding: 16px 18px;
  border: 1px solid #e8efec;
  border-radius: 13px;
  background: #fff;
}

/* Kartu ringkasan (3 kolom) */
.ov-summary {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
}

.ov-label {
  display: block;
  color: #7c8d86;
  font-size: 11px;
}

.ov-value {
  display: block;
  margin-top: 8px;
  overflow-wrap: anywhere;
  color: #173b35;
  font-size: 20px;
  font-weight: 700;
  line-height: 1.25;
}

.ov-value-positive {
  color: #078b79;
}

.ov-value-negative {
  color: #e5484d;
}

/* Progress bar */
.ov-bar {
  display: block;
  height: 5px;
  margin-top: 10px;
  overflow: hidden;
  border-radius: 6px;
  background: #edf3f0;
}

.ov-bar > span {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: #078b79;
  transition: width 0.3s ease;
}

.ov-bar-soft > span {
  background: #2bc4a0;
}

.ov-tone-warn > span {
  background: #f59e0b;
}

.ov-tone-over > span {
  background: #e5484d;
}

/* Panel */
.ov-panels {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  gap: 24px;
  align-items: start;
}

.ov-title {
  margin: 0 0 16px;
  color: #24463e;
  font-size: 13px;
  font-weight: 700;
}

.ov-note {
  margin: 0;
  padding: 24px 0;
  color: #9aa7a1;
  font-size: 12px;
  text-align: center;
}

/* Daftar kategori anggaran */
.ov-cats {
  display: grid;
  gap: 14px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ov-cat {
  display: flex;
  align-items: center;
  gap: 11px;
  width: 100%;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
}

.ov-cat-actions {
  display: flex;
  gap: 4px;
  margin-left: auto;
}

.ov-edit-button,
.ov-delete-button {
  padding: 4px 8px;
  border: 0;
  background: transparent;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
}

.ov-edit-button {
  color: #067565;
}

.ov-delete-button {
  color: #b4233a;
}

.ov-ico {
  display: grid;
  flex: 0 0 30px;
  width: 30px;
  height: 30px;
  place-items: center;
  border-radius: 50%;
  background: #eef6f3;
  background: color-mix(in srgb, var(--c, #079c8d) 16%, #fff);
  color: var(--c, #079c8d);
}

.ov-cat-body {
  flex: 1;
  min-width: 0;
}

.ov-cat-top {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
  font-size: 11px;
}

.ov-cat-name {
  min-width: 0;
  overflow: hidden;
  color: #35574d;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ov-cat-amount {
  flex: 0 0 auto;
  color: #82928c;
  white-space: nowrap;
}

.ov-bar-cat {
  margin-top: 6px;
}

/* Donat */
.ov-donut-wrap {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 22px;
}

.ov-donut {
  position: relative;
  flex: 0 0 140px;
  width: 140px;
  height: 140px;
}

.ov-tip {
  position: absolute;
  inset: 0;
  display: grid;
  place-content: center;
  gap: 2px;
  padding: 0 28px;
  color: #35574d;
  font-size: 10px;
  line-height: 1.3;
  text-align: center;
  pointer-events: none;
}

/* display:grid di atas akan mengalahkan atribut [hidden]. */
.ov-tip[hidden] {
  display: none;
}

.ov-tip strong {
  font-size: 11px;
}

.ov-legend {
  display: grid;
  flex: 1 1 130px;
  gap: 9px;
  min-width: 130px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ov-legend li {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #72847c;
  font-size: 11px;
}

.ov-legend i {
  flex: 0 0 8px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
}

.ov-legend-name {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ov-legend b {
  color: #35574d;
  font-weight: 600;
}

/* Keadaan kosong */
.ov-empty {
  display: grid;
  justify-items: center;
  gap: 6px;
  padding: 36px 20px;
  text-align: center;
}

.ov-empty h3 {
  margin: 0;
  color: #24463e;
  font-size: 14px;
}

.ov-empty p {
  margin: 0;
  color: #8a9b93;
  font-size: 12px;
}

.ov-create {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  margin-top: 12px;
  padding: 0 18px;
  border: 0;
  border-radius: 999px;
  background: #0d7a68;
  color: #fff;
  font: inherit;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

/* Responsive */
@media (max-width: 900px) {
  .ov-panels {
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
  }
}

@media (max-width: 700px) {
  .ov {
    gap: 14px;
  }

  .ov-summary {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
  }

  /* Total anggaran selebar penuh, Terpakai & Sisa berdampingan. */
  .ov-summary > .ov-card:first-child {
    grid-column: 1 / -1;
  }

  .ov-card {
    padding: 14px;
  }

  .ov-value {
    font-size: 18px;
  }
}

@media (max-width: 360px) {
  .ov-summary {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (prefers-reduced-motion: reduce) {
  .ov-bar > span {
    transition: none;
  }
}
</style>