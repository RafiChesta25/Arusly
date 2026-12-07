<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import {
  ArcElement,
  Chart,
  DoughnutController,
  Tooltip,
} from 'chart.js'

import { formatPercentage, formatRupiah } from '../../utils/formatters'

Chart.register(ArcElement, DoughnutController, Tooltip)

const props = defineProps({
  categories: { type: Array, default: () => [] },
  totalAmount: { type: [String, Number], default: '0' },
})

const canvas = ref(null)
const tip = ref(null)
let chart = null

const palette = [
  '#079c8d',
  '#45a7f4',
  '#6962e9',
  '#f59e0b',
  '#ec7191',
  '#4cc5df',
  '#8b9aab',
]

const items = computed(() => props.categories.map((item, index) => ({
  ...item,
  color: palette[index % palette.length],
  amountLabel: formatRupiah(item.amount),
  percentageLabel: `${formatPercentage(item.percentage)}%`,
})))

const total = computed(() => Number(props.totalAmount) || 0)
const hasData = computed(() => items.value.length > 0 && total.value > 0)

const compactFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 1,
})

const totalLabel = computed(() => {
  const amount = total.value

  if (amount >= 1000000000) return `Rp ${compactFormatter.format(amount / 1000000000)} M`
  if (amount >= 1000000) return `Rp ${compactFormatter.format(amount / 1000000)} jt`
  if (amount >= 1000) return `Rp ${compactFormatter.format(amount / 1000)} rb`

  return formatRupiah(amount)
})

// Tooltip bawaan Chart.js digambar di dalam canvas 150px sehingga menutupi
// donat. Tooltip eksternal ini muncul di atas/bawah kursor, di luar pusat donat.
function externalTooltip({ chart: currentChart, tooltip }) {
  if (!tooltip || tooltip.opacity === 0 || !tooltip.dataPoints?.length) {
    tip.value = null
    return
  }

  const item = items.value[tooltip.dataPoints[0].dataIndex]

  if (!item) {
    tip.value = null
    return
  }

  const rect = currentChart.canvas.getBoundingClientRect()
  const x = rect.left + tooltip.caretX
  const y = rect.top + tooltip.caretY
  const centerY = rect.top + rect.height / 2

  tip.value = {
    x,
    y,
    // Jauhkan dari pusat donat: kursor di atas pusat -> tooltip di atasnya.
    above: y < centerY && y > 64,
    name: item.name,
    amount: item.amountLabel,
    percentage: item.percentageLabel,
  }
}

function chartData() {
  return {
    labels: items.value.map((item) => item.name),
    datasets: [
      {
        data: items.value.map((item) => Number(item.amount) || 0),
        backgroundColor: items.value.map((item) => item.color),
        borderWidth: 0,
        hoverOffset: 4,
      },
    ],
  }
}

function createChart() {
  if (!canvas.value || !hasData.value) return

  chart?.destroy()

  chart = new Chart(canvas.value, {
    type: 'doughnut',
    data: chartData(),
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '68%',
      animation: { duration: 350, easing: 'easeOutQuart' },
      plugins: {
        legend: { display: false },
        tooltip: {
          enabled: false,
          external: externalTooltip,
        },
      },
    },
  })
}

function updateChart() {
  tip.value = null

  if (!hasData.value) {
    chart?.destroy()
    chart = null
    return
  }

  if (!chart) {
    createChart()
    return
  }

  chart.data = chartData()
  chart.update()
}

watch(
  () => [props.categories, props.totalAmount],
  () => nextTick(updateChart),
  { deep: true },
)

onMounted(() => nextTick(createChart))

onBeforeUnmount(() => {
  tip.value = null
  chart?.destroy()
  chart = null
})
</script>

<template>
  <article class="report-panel report-category-panel">
    <div class="report-panel-heading">
      <div>
        <h2>Ringkasan Kategori</h2>
        <p>Komposisi pengeluaran pada periode ini.</p>
      </div>
      <span class="report-badge">Pengeluaran</span>
    </div>

    <div v-if="hasData" class="report-category-content">
      <div class="report-donut">
        <canvas ref="canvas" role="img" aria-label="Grafik kategori pengeluaran"></canvas>
        <div class="report-donut-center">
          <span>Total</span>
          <strong>{{ totalLabel }}</strong>
        </div>
      </div>

      <div class="report-category-legend">
        <div
          v-for="item in items"
          :key="item.category_id ?? item.name"
          class="report-category-row"
        >
          <span class="report-category-dot" :style="{ backgroundColor: item.color }"></span>
          <span class="report-category-name" :title="item.name">{{ item.name }}</span>
          <span class="report-category-amount">{{ item.amountLabel }}</span>
          <span class="report-category-percent">{{ item.percentageLabel }}</span>
        </div>
      </div>
    </div>

    <div v-else class="report-chart-empty">
      Belum ada pengeluaran pada periode ini.
    </div>

    <Teleport to="body">
      <div
        v-if="tip"
        class="report-donut-tooltip"
        :style="{
          left: `${tip.x}px`,
          top: `${tip.y + (tip.above ? -8 : 8)}px`,
          transform: `translate(-50%, ${tip.above ? '-100%' : '0'})`,
        }"
        role="status"
      >
        <strong>{{ tip.name }}</strong>
        <span>{{ tip.amount }} ({{ tip.percentage }})</span>
      </div>
    </Teleport>
  </article>
</template>

<style scoped>
.report-donut-tooltip {
  position: fixed;
  z-index: 60;
  display: flex;
  flex-direction: column;
  gap: 2px;
  max-width: 220px;
  padding: 10px;
  border-radius: 8px;
  background: #0f3d3a;
  color: #fff;
  font-size: 12px;
  line-height: 1.35;
  text-align: center;
  pointer-events: none;
}

.report-donut-tooltip strong {
  font-weight: 700;
}

.report-donut-tooltip span {
  color: #d7e6e2;
}

.report-panel {
  min-width: 0;
  padding: 16px;
  border: 1px solid #e6ecee;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 1px 2px rgba(15, 40, 40, .015);
}

.report-panel-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.report-panel-heading h2 {
  margin: 0;
  color: #121b22;
  font: 700 14px 'Plus Jakarta Sans', sans-serif;
  letter-spacing: -.2px;
}

.report-panel-heading p {
  margin: 3px 0 0;
  color: #8a98a3;
  font-size: 11px;
}

.report-badge {
  flex: 0 0 auto;
  padding: 4px 8px;
  border-radius: 8px;
  background: #fff0f2;
  color: #e25069;
  font-size: 10px;
  font-weight: 700;
}

.report-category-content {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-top: 12px;
}

.report-donut {
  width: 150px;
  height: 150px;
  position: relative;
  flex: 0 0 150px;
}

.report-donut canvas {
  position: absolute;
  inset: 0;
}

.report-donut-center {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  pointer-events: none;
}

.report-donut-center span {
  color: #9aa7b4;
  font-size: 9px;
}

.report-donut-center strong {
  margin-top: 2px;
  color: #243447;
  font-size: 12px;
  font-weight: 700;
}

.report-category-legend {
  flex: 1;
  min-width: 0;
  max-height: 218px;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 9px;
  padding-right: 3px;
}

.report-category-row {
  min-width: 0;
  display: grid;
  grid-template-columns: 7px minmax(0, 1fr) auto auto;
  align-items: center;
  gap: 6px;
  color: #617184;
  font-size: 10px;
}

.report-category-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
}

.report-category-name {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.report-category-amount {
  color: #283849;
  font-weight: 600;
  white-space: nowrap;
}

.report-category-percent {
  min-width: 37px;
  color: #97a5b1;
  text-align: right;
}

.report-chart-empty {
  min-height: 218px;
  display: grid;
  place-items: center;
  color: #8a99a4;
  font-size: 12px;
  text-align: center;
}

@media (max-width: 1120px) {
  .report-donut {
    width: 125px;
    height: 125px;
    flex-basis: 125px;
  }

  .report-category-row {
    grid-template-columns: 7px minmax(0, 1fr) auto;
  }

  .report-category-percent {
    display: none;
  }
}

@media (max-width: 900px) {
  .report-donut {
    width: 145px;
    height: 145px;
    flex-basis: 145px;
  }

  .report-category-row {
    grid-template-columns: 7px minmax(0, 1fr) auto auto;
  }

  .report-category-percent {
    display: block;
  }
}

@media (max-width: 420px) {
  .report-category-content {
    align-items: stretch;
    flex-direction: column;
  }

  .report-donut {
    width: 150px;
    height: 150px;
    flex-basis: 150px;
    align-self: center;
  }

  .report-category-legend {
    max-height: 190px;
  }
}
</style>
