<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import {
  BarController,
  BarElement,
  CategoryScale,
  Chart,
  LinearScale,
  Tooltip,
} from 'chart.js'

import { formatRupiah } from '../../utils/formatters'

Chart.register(
  BarController,
  BarElement,
  CategoryScale,
  LinearScale,
  Tooltip,
)

const props = defineProps({
  series: { type: Array, default: () => [] },
  interval: { type: String, default: 'day' },
})

const canvas = ref(null)
let chart = null

// Periode yang seluruh bucket-nya nol tidak perlu digambar: sumbu Rp0–Rp1
// hanya membingungkan. Bucket nol pada periode berisi data tetap dipertahankan.
const hasData = computed(() => props.series.some(
  (item) => toChartAmount(item.income) > 0 || toChartAmount(item.expense) > 0,
))

const intervalLabels = {
  day: 'Harian',
  week: 'Mingguan',
  month: 'Bulanan',
}

const dayFormatter = new Intl.DateTimeFormat('id-ID', {
  day: 'numeric',
  month: 'short',
})

const monthFormatter = new Intl.DateTimeFormat('id-ID', {
  month: 'short',
  year: '2-digit',
})

const compactFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 1,
})

// Chart.js hanya menerima number; nilai string besar dari API tetap dibaca
// selama masih dalam rentang aman Number.
function toChartAmount(value) {
  const amount = Number(value)

  return Number.isFinite(amount) ? amount : 0
}

function compactRupiah(value) {
  const amount = toChartAmount(value)

  if (amount >= 1000000000) return `Rp${compactFormatter.format(amount / 1000000000)} M`
  if (amount >= 1000000) return `Rp${compactFormatter.format(amount / 1000000)} jt`
  if (amount >= 1000) return `Rp${compactFormatter.format(amount / 1000)} rb`

  return `Rp${compactFormatter.format(amount)}`
}

function formatLabel(period) {
  if (!period) return ''

  if (props.interval === 'month') {
    const [year, month] = period.split('-').map(Number)
    const date = new Date(year, month - 1, 1)

    return Number.isNaN(date.getTime()) ? period : monthFormatter.format(date)
  }

  const date = new Date(`${period}T00:00:00`)

  return Number.isNaN(date.getTime()) ? period : dayFormatter.format(date)
}

function chartData() {
  return {
    labels: props.series.map((item) => formatLabel(item.period)),
    datasets: [
      {
        label: 'Pemasukan',
        data: props.series.map((item) => toChartAmount(item.income)),
        backgroundColor: '#009c7b',
        hoverBackgroundColor: '#00876b',
        borderRadius: 5,
        borderSkipped: false,
        maxBarThickness: 26,
      },
      {
        label: 'Pengeluaran',
        data: props.series.map((item) => toChartAmount(item.expense)),
        backgroundColor: '#45a7f4',
        hoverBackgroundColor: '#2f93e4',
        borderRadius: 5,
        borderSkipped: false,
        maxBarThickness: 26,
      },
    ],
  }
}

function createChart() {
  if (!canvas.value || !hasData.value) return

  chart?.destroy()

  chart = new Chart(canvas.value, {
    type: 'bar',
    data: chartData(),
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { intersect: false, mode: 'index' },
      animation: { duration: 350, easing: 'easeOutQuart' },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#0f3d3a',
          titleColor: '#fff',
          bodyColor: '#fff',
          padding: 10,
          cornerRadius: 8,
          displayColors: true,
          callbacks: {
            label: (context) => `${context.dataset.label}: ${formatRupiah(context.parsed.y)}`,
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          border: { display: false },
          ticks: {
            autoSkip: true,
            maxTicksLimit: 10,
            maxRotation: 0,
            color: '#94a3b8',
            font: { size: 10 },
          },
        },
        y: {
          beginAtZero: true,
          border: { display: false },
          grid: { color: '#eef2f6', drawTicks: false },
          ticks: {
            maxTicksLimit: 6,
            color: '#94a3b8',
            font: { size: 10 },
            callback: (value) => compactRupiah(value),
          },
        },
      },
      datasets: {
        bar: {
          categoryPercentage: .68,
          barPercentage: .86,
        },
      },
    },
  })
}

function updateChart() {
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
  () => [props.series, props.interval],
  () => nextTick(updateChart),
  { deep: true },
)

onMounted(() => nextTick(createChart))

onBeforeUnmount(() => {
  chart?.destroy()
  chart = null
})
</script>

<template>
  <article class="report-panel report-trend-panel">
    <div class="report-panel-heading">
      <div>
        <h2>Pemasukan &amp; Pengeluaran</h2>
        <p>Arus kas pada periode yang dipilih.</p>
      </div>
      <span class="report-badge">{{ intervalLabels[interval] ?? 'Harian' }}</span>
    </div>

    <div v-if="hasData" class="report-chart-legend">
      <span><i class="report-dot report-dot-income"></i>Pemasukan</span>
      <span><i class="report-dot report-dot-expense"></i>Pengeluaran</span>
    </div>

    <div v-if="hasData" class="report-chart-wrap report-bar-wrap">
      <canvas ref="canvas" role="img" aria-label="Grafik batang pemasukan dan pengeluaran"></canvas>
    </div>

    <div v-else class="report-chart-empty">
      Belum ada pemasukan atau pengeluaran pada periode ini.
    </div>
  </article>
</template>

<style scoped>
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
  background: #e7f7f1;
  color: #008a6e;
  font-size: 10px;
  font-weight: 700;
}

.report-chart-legend {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-top: 12px;
  color: #57697a;
  font-size: 10px;
}

.report-chart-legend span {
  display: flex;
  align-items: center;
  gap: 5px;
}

.report-dot {
  width: 7px;
  height: 7px;
  display: inline-block;
  border-radius: 50%;
}

.report-dot-income {
  background: #009c7b;
}

.report-dot-expense {
  background: #45a7f4;
}

.report-chart-wrap {
  position: relative;
  margin-top: 10px;
}

.report-bar-wrap {
  height: 232px;
}

.report-chart-empty {
  min-height: 236px;
  display: grid;
  place-items: center;
  color: #8a99a4;
  font-size: 12px;
  text-align: center;
}

@media (max-width: 640px) {
  .report-bar-wrap {
    height: 210px;
  }

  .report-chart-empty {
    min-height: 210px;
  }
}
</style>
