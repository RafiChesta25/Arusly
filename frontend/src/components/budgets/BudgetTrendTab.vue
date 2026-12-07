<script setup>
import { computed, ref } from 'vue'
import { CheckCircle2 } from 'lucide-vue-next'

import {
  formatRupiah,
  formatPercentage,
} from '../../utils/budgetFormatters'

const props = defineProps({
  hasBudget: Boolean,
  trend: { type: Object, default: null },
  selectedGroup: { type: Object, default: null },
  categoryItems: { type: Array, default: () => [] },
  insights: { type: [Array, Object, String], default: null },
  dailyUsageWithinIdeal: Boolean,
  projectedBudgetDifference: { type: Number, default: 0 },
  idealDailyBudget: { type: Number, default: 0 },
  progressWidth: { type: Function, required: true },
  statusLabel: { type: Function, required: true },
})

defineEmits(['create-budget'])

const trendCanvas = ref(null)

defineExpose({
  getTrendCanvas: () => trendCanvas.value,
})

const totalDays = computed(() => Number(props.trend?.total_days) || 0)

// Indeks hari ini = titik realisasi terakhir yang terisi (indeks 0 = hari ke-0).
const todayIndex = computed(() => {
  const actual = props.trend?.series?.actual ?? []

  for (let i = actual.length - 1; i >= 0; i -= 1) {
    if (actual[i] !== null && actual[i] !== undefined) return i
  }

  return -1
})

const elapsedDays = computed(() => {
  const days = Number(props.trend?.elapsed_days ?? Math.max(todayIndex.value, 0))

  return Math.min(days, totalDays.value)
})

const remainingDays = computed(() => Math.max(totalDays.value - elapsedDays.value, 0))

const timePercentage = computed(
  () => (totalDays.value ? (elapsedDays.value / totalDays.value) * 100 : 0),
)

const endLabel = computed(() => props.trend?.series?.labels?.at(-1) ?? '')

const projected = computed(() => Number(props.trend?.projected_expense) || 0)

// plafon = proyeksi + selisih (selisih = plafon - proyeksi di halaman induk)
const budgetCeiling = computed(() => projected.value + props.projectedBudgetDifference)

const projectedPercentage = computed(
  () => (budgetCeiling.value ? (projected.value / budgetCeiling.value) * 100 : 0),
)

const idealToday = computed(() => {
  const value = props.trend?.series?.ideal?.[todayIndex.value]

  return value === null || value === undefined ? null : Number(value)
})

const onTrack = computed(() => (
  idealToday.value !== null
  && Number(props.trend?.series?.actual?.[todayIndex.value]) <= idealToday.value
))

// Menerima teks, objek, atau array. Sesuaikan jika bentuk data API berbeda.
const insightTexts = computed(() => (
  [props.insights ?? []]
    .flat()
    .map((item) => (
      typeof item === 'string'
        ? item
        : item?.message ?? item?.text ?? item?.description
    ))
    .filter(Boolean)
))
</script>

<template>
  <section v-if="!hasBudget || !trend" class="trend-empty">
    <p>{{ hasBudget ? 'Data tren belum tersedia.' : 'Belum ada anggaran pada periode ini.' }}</p>
    <button v-if="!hasBudget" type="button" @click="$emit('create-budget')">
      Buat Anggaran Baru
    </button>
  </section>

  <section v-else class="trend">
    <div class="stats">
      <article class="card">
        <div class="row">
          <span class="label">Laju Pemakaian Harian</span>
          <span class="badge" :class="{ warn: !dailyUsageWithinIdeal }">
            {{ dailyUsageWithinIdeal ? 'Aman' : 'Waspada' }}
          </span>
        </div>
        <p class="value">
          {{ formatRupiah(trend.average_daily_expense) }} <small>/hari</small>
        </p>
        <p class="note" :class="{ 'text-warn': !dailyUsageWithinIdeal }">
          ● {{ dailyUsageWithinIdeal ? 'Dalam' : 'Melebihi' }} kuota ideal
          (maks {{ formatRupiah(idealDailyBudget) }}/hari)
        </p>
      </article>

      <article class="card">
        <div class="row">
          <span class="label">Proyeksi Akhir Periode</span>
          <span class="muted">Plafon {{ formatRupiah(budgetCeiling) }}</span>
        </div>
        <p class="value">{{ formatRupiah(projected) }}</p>
        <div class="row">
          <span class="note" :class="{ 'text-warn': projectedBudgetDifference < 0 }">
            {{ projectedBudgetDifference < 0 ? 'Lebih' : 'Hemat' }}
            {{ formatRupiah(Math.abs(projectedBudgetDifference)) }}
          </span>
          <span class="muted">({{ formatPercentage(projectedPercentage) }}% kuota)</span>
        </div>
      </article>

      <article class="card">
        <div class="row">
          <span class="label">Sisa Hari Periode</span>
          <span class="muted">Hari ke-{{ elapsedDays }} dari {{ totalDays }}</span>
        </div>
        <p class="value accent">{{ remainingDays }} Hari Lagi</p>
        <div class="bar"><i :style="{ width: progressWidth(timePercentage) }"></i></div>
        <div class="row">
          <span class="muted">{{ formatPercentage(timePercentage) }}% waktu terlewati</span>
          <span class="muted">{{ endLabel }}</span>
        </div>
      </article>
    </div>

    <div class="columns">
      <article class="card chart-card">
        <div class="row chart-head">
          <div>
            <h2>Tren Pemakaian Anggaran Kumulatif</h2>
            <p class="muted">Perbandingan realisasi pengeluaran vs batas ideal</p>
          </div>
          <div class="legend">
            <span class="legend-ideal">Batas Ideal</span>
            <span class="legend-actual">Realisasi</span>
          </div>
        </div>

        <div class="chart-box">
          <canvas
            ref="trendCanvas"
            role="img"
            aria-label="Grafik pemakaian anggaran kumulatif dibanding batas ideal"
          ></canvas>
        </div>

        <div v-if="idealToday !== null" class="row chart-foot">
          <span class="label">
            Batas kumulatif ideal hari ini: <strong>{{ formatRupiah(idealToday) }}</strong>
          </span>
          <span class="badge" :class="{ warn: !onTrack }">
            {{ onTrack ? 'Tepat Sasaran (On Track)' : 'Di Atas Batas Ideal' }}
          </span>
        </div>
      </article>

      <div class="side">
        <article class="card">
          <div class="row">
            <h2>Kecepatan Habis per Kategori</h2>
            <span class="muted">Status terkini</span>
          </div>

          <p v-if="!categoryItems.length" class="muted">Belum ada kategori.</p>

          <ul v-else class="categories">
            <li v-for="(item, index) in categoryItems" :key="item.id ?? index">
              <div class="row">
                <span class="name">
                  {{ item.name }} ({{ formatPercentage(item.usage_percentage) }}%)
                </span>
                <span class="badge" :class="item.status">{{ statusLabel(item.status) }}</span>
              </div>
              <div class="bar" :class="item.status">
                <i :style="{ width: progressWidth(item.usage_percentage) }"></i>
              </div>
            </li>
          </ul>
        </article>

        <article v-if="insightTexts.length" class="insight">
          <CheckCircle2 :size="20" />
          <div>
            <h2>Insight Tren Anggaran</h2>
            <p v-for="(text, index) in insightTexts" :key="index">{{ text }}</p>
          </div>
        </article>
      </div>
    </div>
  </section>
</template>

<style scoped>
/* Mobile first: satu kolom, melebar sesuai ruang yang tersedia. */
.trend {
  container-type: inline-size;
  color: #172d2a;
}

.stats,
.columns,
.side {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  align-content: start;
}

.columns {
  margin-top: 12px;
  align-items: start;
}

.card {
  min-width: 0;
  padding: 14px;
  border: 1px solid #e8efec;
  border-radius: 12px;
  background: #fff;
}

.row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 4px 10px;
}

h2,
p {
  margin: 0;
}

h2 {
  font-size: 13px;
}

.label {
  color: #55655f;
  font-size: 12px;
}

.muted {
  color: #7b8a85;
  font-size: 11px;
}

.value {
  margin: 8px 0;
  font-size: 22px;
  font-weight: 700;
}

.value small {
  color: #7b8a85;
  font-size: 12px;
  font-weight: 400;
}

.accent,
.note {
  color: #067565;
}

.note {
  font-size: 11px;
}

.text-warn {
  color: #a35f00;
}

.badge {
  padding: 3px 8px;
  border-radius: 99px;
  background: #e0f7ee;
  color: #067565;
  font-size: 11px;
  font-weight: 600;
}

.badge.warn,
.badge.warning {
  background: #fff0d9;
  color: #8a560c;
}

.badge.over {
  background: #fde5e8;
  color: #b4233a;
}

.bar {
  height: 5px;
  margin: 6px 0;
  overflow: hidden;
  border-radius: 99px;
  background: #edf2f0;
}

.bar i {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: #078b79;
}

.bar.warning i {
  background: #f59e0b;
}

.bar.over i {
  background: #e11d48;
}

.chart-head {
  align-items: flex-start;
}

.legend {
  display: flex;
  gap: 12px;
  color: #55655f;
  font-size: 11px;
}

.legend span::before {
  display: inline-block;
  width: 14px;
  margin-right: 5px;
  border-top: 2px dashed #94a3b8;
  content: '';
  vertical-align: middle;
}

.legend .legend-actual::before {
  border-top: 3px solid #078b79;
}

.chart-box {
  position: relative;
  height: 220px;
  margin-top: 12px;
}

.chart-foot {
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid #eef3f1;
}

.categories {
  margin: 12px 0 0;
  padding: 0;
  list-style: none;
}

.categories li + li {
  margin-top: 8px;
}

.name {
  min-width: 0;
  overflow-wrap: anywhere;
  font-size: 12px;
}

.insight {
  display: flex;
  gap: 10px;
  padding: 14px;
  border: 1px solid #cdeee2;
  border-radius: 12px;
  background: #e9f8f2;
  font-size: 12px;
  line-height: 1.6;
}

.insight svg {
  flex: 0 0 auto;
  color: #078b79;
}

.trend-empty {
  padding: 48px 16px;
  color: #6f807a;
  font-size: 13px;
  text-align: center;
}

.trend-empty button {
  min-height: 44px;
  margin-top: 12px;
  padding: 0 18px;
  border: 0;
  border-radius: 99px;
  background: #078b79;
  color: #fff;
  cursor: pointer;
}

/* Breakpoint mengikuti lebar area konten, bukan lebar layar. */
@container (min-width: 620px) {
  .stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@container (min-width: 760px) {
  .columns {
    grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  }

  .chart-box {
    height: 260px;
  }
}
</style>