<script setup>
import UserAvatar from '../components/profile/UserAvatar.vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import {
  Chart,
  LineController, LineElement, PointElement,
  DoughnutController, ArcElement,
  CategoryScale, LinearScale, Filler, Tooltip,
} from 'chart.js'
import api, { initializeCsrf } from '../api/http'
import { clearPreloadedDashboard, loadDashboard } from '../api/dashboard'
import AppSidebar from '../components/layout/AppSidebar.vue'
import NotificationBell from '../components/common/NotificationBell.vue'
import { resolveSavingsGoalIcon } from '../utils/savingsIcons'
import {
  Target,
  Search,
  CalendarDays,
  Wallet,
  ArrowDown,
  ArrowUp,
  CreditCard,
  Utensils,
  Heart,
  BookOpen,
  Coffee,
  Ellipsis,
  Car,
  Briefcase,
  Film,
  ShoppingBag,
  Monitor,
  ChevronRight,
  Lightbulb,
  Menu,
  ArrowUpRight,
  ArrowDownRight,
} from 'lucide-vue-next'

// Hanya daftarkan komponen yang dipakai (line + donut) agar bundle lebih kecil.
Chart.register(
  LineController, LineElement, PointElement,
  DoughnutController, ArcElement,
  CategoryScale, LinearScale, Filler, Tooltip,
)

const router = useRouter()

const activePeriod = ref('7 Hari')
const selectedCategoryPeriod = ref('Bulan Ini')
const searchQuery = ref('')
const mobileMenuOpen = ref(false)
const isLoggingOut = ref(false)
const toastMessage = ref('')
let toastTimer
let lineChart
let categoryChart
const lineCanvas = ref(null)
const categoryCanvas = ref(null)
const categoryTip = ref(null)

const currentDate = computed(() => new Intl.DateTimeFormat('id-ID', {
  weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
}).format(new Date()))

const dashboardData = ref(null)
const isLoading = ref(true)
const hasLoadError = ref(false)
let dashboardRequestId = 0

const currentUserName = computed(() => dashboardData.value?.user?.name || 'Pengguna Arusly')
const userInitials = computed(() => {
  const parts = currentUserName.value.trim().split(/\s+/).filter(Boolean)
  return parts.slice(0, 2).map((part) => part[0].toUpperCase()).join('') || 'A'
})

const summaryCards = computed(() => {
  const balances = dashboardData.value?.balances
  const monthly = dashboardData.value?.monthly_summary

  const getTrend = (comparison, reverse = false) => {
    if (!comparison) {
      return {
        trend: '—',
        trendText: isLoading.value ? 'Memuat data...' : hasLoadError.value ? 'Gagal memuat data' : 'Belum tersedia',
        direction: 'up',
      }
    }

    const trend = comparison.trend
    const direction = trend === 'unchanged'
      ? 'up'
      : ((trend === 'increased') !== reverse ? 'up' : 'down')

    return {
      trend: comparison.change_percent == null
        ? '—'
        : `${formatPercentage(Math.abs(Number(comparison.change_percent)))}%`,
      trendText: 'dari bulan lalu',
      direction,
    }
  }

  const totalBalanceTrend = getTrend(balances?.total_balance)
  const incomeTrend = getTrend(monthly?.income)
  const expenseTrend = getTrend(monthly?.expense, true)
  const savingsTrend = getTrend(balances?.savings_balance)

  return [
    { title: 'Total Saldo', amount: dashboardData.value ? formatAmount(balances?.total_balance?.amount) : '—', icon: CreditCard, ...totalBalanceTrend, tone: 'mint' },
    { title: 'Total Pemasukan', amount: dashboardData.value ? formatAmount(monthly?.income?.amount) : '—', icon: ArrowDown, ...incomeTrend, tone: 'mint' },
    { title: 'Total Pengeluaran', amount: dashboardData.value ? formatAmount(monthly?.expense?.amount) : '—', icon: ArrowUp, ...expenseTrend, tone: 'rose' },
    { title: 'Saldo Tabungan', amount: dashboardData.value ? formatAmount(balances?.savings_balance?.amount) : '—', icon: Wallet, ...savingsTrend, tone: 'mint' },
  ]
})

const categoryColors = ['#079c8d', '#45a7f4', '#6962e9', '#4cc5df', '#a4e9ed']
const categories = computed(() => (dashboardData.value?.expense_breakdown?.categories ?? []).map((item, index) => ({
  name: item.name,
  percent: `${formatPercentage(item.percentage)}%`,
  value: Number(item.percentage) || 0,
  amount: formatAmount(item.amount),
  color: categoryColors[index % categoryColors.length],
})))
const totalExpenseLabel = computed(() => {
  if (!dashboardData.value) return isLoading.value ? 'Memuat...' : hasLoadError.value ? 'Tidak tersedia' : 'Rp —'
  return formatRupiah(dashboardData.value.expense_breakdown?.total_amount ?? 0)
})

const categoryIconAppearances = {
  utensils: { icon: Utensils, tone: 'orange' },
  heart: { icon: Heart, tone: 'pink' },
  'book-open': { icon: BookOpen, tone: 'blue' },
  wallet: { icon: Wallet, tone: 'purple' },
  coffee: { icon: Coffee, tone: 'orange' },
  ellipsis: { icon: Ellipsis, tone: 'blue' },
}

function transactionAppearance(
  type,
  savingAction,
  categoryIcon,
  categoryName,
) {
  // Transaksi tabungan menggunakan ikon khusus.
  if (type === 'saving') {
    return {
      icon: Wallet,
      tone: savingAction === 'deposit' ? 'green' : 'purple',
    }
  }

  // Gunakan ikon yang benar-benar dipilih ketika kategori dibuat.
  const savedAppearance = categoryIconAppearances[categoryIcon]

  if (savedAppearance) {
    return savedAppearance
  }

  // Fallback untuk kategori lama yang masih menggunakan ikon default.
  const category = (categoryName || '').toLowerCase()

  if (/makan|minum|restoran|kuliner/.test(category)) {
    return { icon: Utensils, tone: 'orange' }
  }

  if (/transport|ojek|bensin|parkir/.test(category)) {
    return { icon: Car, tone: 'blue' }
  }

  if (/belanja|shopping/.test(category)) {
    return { icon: ShoppingBag, tone: 'purple' }
  }

  if (/hiburan|film|musik/.test(category)) {
    return { icon: Film, tone: 'pink' }
  }

  if (/gaji|pendapatan|pekerjaan/.test(category) || type === 'income') {
    return { icon: Briefcase, tone: 'green' }
  }

  return { icon: CreditCard, tone: 'blue' }
}

const transactions = computed(() => (dashboardData.value?.recent_transactions ?? []).map((item) => {
  const categoryName = item.category?.name || item.savings_goal?.name || (item.type === 'saving' ? 'Tabungan' : 'Tanpa Kategori')
  const appearance = transactionAppearance(
    item.type,
    item.saving_action,
    item.category?.icon,
    categoryName,
  )

  return {
    id: item.id,
    date: formatTransactionDate(item.transaction_date),
    category: categoryName,
    description: item.description || '—',
    amount: item.amount ?? '0',
    type: item.type === 'income'
      ? 'Pemasukan'
      : item.type === 'expense'
        ? 'Pengeluaran'
        : item.saving_action === 'deposit' ? 'Setor Tabungan' : 'Tarik Tabungan',
    isIncome: item.type === 'income',
    isSavingDeposit: item.type === 'saving' && item.saving_action === 'deposit',
    icon: appearance.icon,
    tone: appearance.tone,
  }
}))

const filteredTransactions = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return transactions.value
  return transactions.value.filter((item) => [item.date, item.category, item.description, item.type]
    .some((value) => String(value).toLowerCase().includes(q)))
})

const savingsGoal = computed(() => dashboardData.value?.savings_goal ?? null)
const savingsGoalIcon = computed(() => (
  savingsGoal.value ? resolveSavingsGoalIcon(savingsGoal.value.icon, savingsGoal.value.name) : Monitor
))
const savingsGoalName = computed(() => {
  if (!dashboardData.value) {
    if (isLoading.value) return 'Memuat target...'
    return hasLoadError.value ? 'Target belum dapat dimuat' : 'Belum ada target tabungan'
  }
  return savingsGoal.value?.name || 'Belum ada target tabungan'
})
const savingsGoalAmount = computed(() => {
  if (!dashboardData.value) return isLoading.value ? 'Memuat...' : hasLoadError.value ? 'Tidak tersedia' : '—'
  if (!savingsGoal.value) return 'Belum ada target aktif'
  return `${formatRupiah(savingsGoal.value.accumulated_amount)} / ${formatRupiah(savingsGoal.value.target_amount)}`
})
const savingsGoalProgressValue = computed(() => Number(savingsGoal.value?.progress_percentage) || 0)
const savingsGoalProgressWidth = computed(() => `${Math.min(Math.max(savingsGoalProgressValue.value, 0), 100)}%`)
const savingsGoalProgressLabel = computed(() => (dashboardData.value && savingsGoal.value)
  ? `${formatPercentage(savingsGoalProgressValue.value)}%`
  : '—')
const savingsGoalDeadlineLabel = computed(() => {
  if (!dashboardData.value) return isLoading.value ? 'Memuat tenggat...' : hasLoadError.value ? 'Tidak tersedia' : '—'
  if (!savingsGoal.value) return 'Belum ada target aktif'
  if (!savingsGoal.value.deadline) return 'Tanpa tenggat waktu'
  const deadline = new Date(`${savingsGoal.value.deadline}T00:00:00`)
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  const days = Math.ceil((deadline.getTime() - today.getTime()) / 86400000)
  if (days < 0) return 'Tenggat terlewat'
  if (days === 0) return 'Tenggat hari ini'
  if (days < 30) return `${days} hari lagi`
  return `${Math.ceil(days / 30)} bulan lagi`
})
const insightMessage = computed(() => {
  if (!dashboardData.value) {
    if (isLoading.value) return 'Memuat insight...'
    return hasLoadError.value ? 'Insight belum berhasil dimuat.' : 'Insight belum tersedia.'
  }
  return dashboardData.value.insight?.message || 'Belum ada insight keuangan untuk saat ini.'
})

const chartPeriodCodes = { '7 Hari': '7d', '30 Hari': '30d', '1 Tahun': '1y' }

function formatPercentage(value) {
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0)
}

function toIntegerAmount(value) {
  try {
    // Buang bagian desimal (mis. "28000.00") agar BigInt tidak melempar error.
    return BigInt(String(value ?? 0).split('.')[0] || 0)
  } catch {
    return 0n
  }
}

function formatAmount(value) {
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(toIntegerAmount(value))
}

function formatTransactionDate(value) {
  if (!value) return '—'
  const date = new Date(`${value}T00:00:00`)
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }).format(date)
}

function formatChartLabel(value, interval) {
  if (interval === 'month') {
    const [year, month] = value.split('-').map(Number)
    return new Intl.DateTimeFormat('id-ID', { month: 'short' }).format(new Date(year, month - 1, 1))
  }
  const date = new Date(`${value}T00:00:00`)
  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short' }).format(date)
}

function formatRupiah(value) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
  }).format(toIntegerAmount(value)).replace('IDR', 'Rp')
}

function showToast(message) {
  toastMessage.value = message
  window.clearTimeout(toastTimer)
  toastTimer = window.setTimeout(() => { toastMessage.value = '' }, 2600)
}

function navigate(label) {
  mobileMenuOpen.value = false

  if (label === 'Transaksi') {
    router.push({ name: 'transactions' })
    return
  }

  if (label === 'Dashboard') {
    router.push({ name: 'dashboard' })
    return
  }

  if (label === 'Analisis') {
    router.push({ name: 'analysis' })
    return
  }

  if (label === 'Anggaran') {
    router.push({ name: 'budgets' })
    return
}

  if (label === 'Target Tabungan') {
    router.push({ name: 'savings-goals' })
    return
}

  if (label === 'Laporan') {
    router.push({ name: 'reports' })
    return
  }

  if (label === 'Profil') {
    router.push({ name: 'profile' })
  }
}

function redirectToLogin() {
  // Prevent a previously prefetched financial response from being reused.
  clearPreloadedDashboard()

  // Use a full navigation after the server confirms logout. This avoids
  // leaving the old Dashboard view mounted if SPA navigation is interrupted.
  const loginUrl = router.resolve({ name: 'login' }).href
  window.location.replace(loginUrl)
}

async function handleLogout() {
  if (isLoggingOut.value) return
  isLoggingOut.value = true

  try {
    await api.post('/api/auth/logout')
    redirectToLogin()
    return
  } catch (error) {
    const status = error.response?.status

    // A 401 means the server already considers this session unauthenticated.
    if (status === 401) {
      redirectToLogin()
      return
    }

    // Refresh a stale CSRF token once, then retry logout.
    if (status === 419) {
      try {
        await initializeCsrf()
        await api.post('/api/auth/logout')
        redirectToLogin()
      } catch (retryError) {
        if (retryError.response?.status === 401) {
          redirectToLogin()
        } else {
          showToast('Sesi keamanan kedaluwarsa. Muat ulang halaman.')
        }
      }
      return
    }

    showToast('Logout belum berhasil. Periksa koneksi lalu coba lagi.')
  } finally {
    isLoggingOut.value = false
  }
}

function createLineChart() {
  if (!lineCanvas.value) return
  const ctx = lineCanvas.value.getContext('2d')
  const fill = ctx.createLinearGradient(0, 0, 0, 230)
  fill.addColorStop(0, 'rgba(0, 158, 119, 0.18)')
  fill.addColorStop(1, 'rgba(0, 158, 119, 0.015)')

  lineChart = new Chart(ctx, {
    type: 'line',
    data: {
      labels: [],
      datasets: [
        {
          label: 'Pemasukan', data: [],
          borderColor: '#009f78', backgroundColor: fill, fill: true,
          borderWidth: 2, tension: 0.42, pointRadius: 2.5,
          pointHoverRadius: 5, pointBackgroundColor: '#009f78',
          pointBorderWidth: 0,
        },
        {
          label: 'Pengeluaran', data: [],
          borderColor: '#fb7185', backgroundColor: 'transparent', fill: false,
          borderWidth: 2, tension: 0.42, pointRadius: 2.5,
          pointHoverRadius: 5, pointBackgroundColor: '#fb7185',
          pointBorderWidth: 0,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { intersect: false, mode: 'index' },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#142d2a',
          padding: 10,
          displayColors: true,
        callbacks: {
            label: (context) => {
              const amount = Math.round(
                (context.parsed.y || 0) * 1000000,
              )

              return `${context.dataset.label}: ${formatRupiah(amount)}`
            },
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          border: { display: false },
          ticks: { color: '#8b9aab', font: { family: 'DM Sans', size: 10 }, maxRotation: 0 },
        },
       y: {
          beginAtZero: true,
          border: { display: false, dash: [3, 4] },
          grid: { color: '#edf2f2', drawTicks: false },
          ticks: {
            color: '#9aa8b7',
            padding: 8,
            font: { family: 'DM Sans', size: 10 },
            callback: (value) => {
              if (Number(value) === 0) return '0'

              return `${new Intl.NumberFormat('id-ID', {
                maximumFractionDigits: 2,
              }).format(Number(value))} jt`
            },
          },
        },
      },
    },
  })
}

// Tooltip bawaan Chart.js digambar di dalam canvas 130px sehingga menutupi
// total di tengah donat. Tooltip eksternal ini muncul di luar pusat donat.
function externalCategoryTooltip({ chart, tooltip }) {
  if (!tooltip || tooltip.opacity === 0 || !tooltip.dataPoints?.length) {
    categoryTip.value = null
    return
  }

  const item = categories.value[tooltip.dataPoints[0].dataIndex]

  if (!item) {
    categoryTip.value = null
    return
  }

  const rect = chart.canvas.getBoundingClientRect()
  const x = rect.left + tooltip.caretX
  const y = rect.top + tooltip.caretY
  const centerY = rect.top + rect.height / 2
  // Jauhkan dari pusat donat: kursor di atas pusat -> tooltip di atasnya.
  // Balik arah bila ruang di atas/bawah viewport tidak cukup.
  let above = y <= centerY
  if (above && y < 70) above = false
  else if (!above && y > window.innerHeight - 70) above = true

  categoryTip.value = {
    // Jaga tooltip tetap di dalam layar pada viewport sempit.
    x: Math.min(Math.max(x, 110), window.innerWidth - 110),
    y: y + (above ? -8 : 8),
    above,
    name: item.name,
    amount: item.amount,
    percent: item.percent,
  }
}

function createCategoryChart() {
  if (!categoryCanvas.value) return

  categoryChart = new Chart(categoryCanvas.value.getContext('2d'), {
    type: 'doughnut',
    data: {
      labels: categories.value.map((item) => item.name),
      datasets: [{
        data: categories.value.map((item) => item.value),
        backgroundColor: categories.value.map((item) => item.color),
        borderWidth: 0,
        hoverOffset: 4,
        spacing: 1.5,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '72%',
      plugins: {
        legend: { display: false },
        tooltip: {
          enabled: false,
          external: externalCategoryTooltip,
        },
      },
    },
  })
}

function getNiceChartAxis(highestValue) {
  const highest = Number.isFinite(highestValue)
    ? Math.max(0, highestValue)
    : 0

  if (highest === 0) {
    return {
      max: 1,
      stepSize: 0.2,
    }
  }

  const targetValue = highest * 1.1
  const roughStep = highest / 5
  const magnitude = 10 ** Math.floor(Math.log10(roughStep))
  const normalized = roughStep / magnitude

  let niceFactor

  if (normalized <= 1) {
    niceFactor = 1
  } else if (normalized <= 2) {
    niceFactor = 2
  } else if (normalized <= 2.5) {
    niceFactor = 2.5
  } else if (normalized <= 5) {
    niceFactor = 5
  } else {
    niceFactor = 10
  }

  const stepSize = niceFactor * magnitude

  const max = Math.max(
    stepSize,
    Math.ceil(targetValue / stepSize) * stepSize,
  )

  return {
    max: Number(max.toPrecision(12)),
    stepSize: Number(stepSize.toPrecision(12)),
  }
}

function updateLineChart(chartData) {
  if (!lineChart) return

  const series = chartData?.series ?? []

  const income = series.map((item) => {
    const amount = Number(item.income ?? 0)
    return Number.isFinite(amount) ? amount / 1000000 : 0
  })

  const expense = series.map((item) => {
    const amount = Number(item.expense ?? 0)
    return Number.isFinite(amount) ? amount / 1000000 : 0
  })

  lineChart.data.labels = series.map(
    (item) => formatChartLabel(
      item.period,
      chartData?.interval,
    ),
  )

  lineChart.data.datasets[0].data = income
  lineChart.data.datasets[1].data = expense

  const highestValue = Math.max(0, ...income, ...expense)
  const axis = getNiceChartAxis(highestValue)

  lineChart.options.scales.y.min = 0
  lineChart.options.scales.y.max = axis.max
  lineChart.options.scales.y.ticks.stepSize = axis.stepSize

  lineChart.update()
}

function updateCategoryChart() {
  categoryTip.value = null

  if (!categoryChart) return
  categoryChart.data.labels = categories.value.map((item) => item.name)
  categoryChart.data.datasets[0].data = categories.value.map((item) => item.value)
  categoryChart.data.datasets[0].backgroundColor = categories.value.map((item) => item.color)
  categoryChart.update()
}

async function loadDashboardData(period = activePeriod.value) {
  const requestId = ++dashboardRequestId
  isLoading.value = !dashboardData.value
  hasLoadError.value = false

  try {
    const response = await loadDashboard(chartPeriodCodes[period] || '7d')
    if (requestId !== dashboardRequestId) return
    if (!response?.data || typeof response.data !== 'object') {
      throw new Error('Struktur response Dashboard tidak sesuai.')
    }

    dashboardData.value = response.data
    await nextTick()
    if (requestId !== dashboardRequestId) return

    updateLineChart(dashboardData.value.chart)
    updateCategoryChart()
  } catch (error) {
    if (requestId !== dashboardRequestId) return

    hasLoadError.value = true

    // A 401 is handled by the shared Axios interceptor and redirects to Login.
    if (error.response?.status !== 401) {
      showToast('Data Dashboard belum berhasil dimuat. Periksa koneksi lalu coba lagi.')
    }
  } finally {
    if (requestId === dashboardRequestId) isLoading.value = false
  }
}

onMounted(async () => {
  await nextTick()
  createLineChart()
  createCategoryChart()
  await loadDashboardData()
})

watch(activePeriod, (period) => {
  loadDashboardData(period)
})

onBeforeUnmount(() => {
  categoryTip.value = null
  lineChart?.destroy()
  categoryChart?.destroy()
  window.clearTimeout(toastTimer)
})
</script>

<template>
  <div class="app-shell">
    <AppSidebar
      active-nav="Dashboard"
      :mobile-menu-open="mobileMenuOpen"
      :is-logging-out="isLoggingOut"
      @close="mobileMenuOpen = false"
      @navigate="navigate($event.label)"
      @logout="handleLogout"
      @tip="showToast('Catat transaksi secara rutin agar laporan keuangan tetap akurat.')"
    />

    <main class="main-content">
      <header class="topbar">
        <button class="mobile-menu-button" aria-label="Buka menu" @click="mobileMenuOpen = true"><Menu :size="21" /></button>
        <label class="search-box">
          <Search :size="16" />
          <input v-model="searchQuery" type="search" placeholder="Cari transaksi, kategori, atau keterangan..." />
          <kbd>⌘ K</kbd>
        </label>
        <div class="topbar-actions">
          <NotificationBell :icon-size="17" />
          <button class="profile-button" @click="navigate('Profil')">
             <UserAvatar
            class="avatar"
            :initials="userInitials"
            :user="dashboardData?.user"
            alt="Foto profil pengguna"
          />
            <span class="profile-name">{{ currentUserName }}</span>
          </button>
        </div>
      </header>

      <section class="welcome-row">
        <div>
          <h1>Halo, {{ currentUserName }}</h1>
          <p>Semangat terus! Yuk, pantau keuanganmu hari ini.</p>
        </div>
        <div class="date-label"><span>{{ currentDate }}</span><CalendarDays :size="14" /></div>
      </section>

      <section class="summary-grid" aria-label="Ringkasan keuangan">
        <article v-for="card in summaryCards" :key="card.title" class="summary-card">
          <div class="summary-card-top">
            <span class="summary-icon" :class="`tone-${card.tone}`"><component :is="card.icon" :size="17" /></span>
            <span class="summary-title">{{ card.title }}</span>
          </div>
          <div class="summary-amount">Rp. {{ card.amount }}</div>
          <div class="summary-trend" :class="`trend-${card.direction}`">
            <component :is="card.direction === 'up' ? ArrowUpRight : ArrowDownRight" :size="12" />
            <strong>{{ card.trend }}</strong><span>{{ card.trendText }}</span>
          </div>
        </article>
      </section>

      <section class="analytics-grid">
        <article class="panel trend-panel">
          <div class="panel-heading">
            <h2>Ringkasan Keuangan</h2>
            <div class="period-switch" role="group" aria-label="Periode grafik">
              <button v-for="period in ['7 Hari', '30 Hari', '1 Tahun']" :key="period" :class="{ selected: activePeriod === period }" @click="activePeriod = period">{{ period }}</button>
            </div>
          </div>
          <div class="line-chart-wrap"><canvas ref="lineCanvas" aria-label="Grafik pemasukan dan pengeluaran"></canvas></div>
          <div class="chart-legend">
            <span><i class="legend-dot income-dot"></i>Pemasukan</span>
            <span><i class="legend-dot expense-dot"></i>Pengeluaran</span>
          </div>
        </article>

        <article class="panel category-panel">
          <div class="panel-heading">
            <h2>Kategori Pengeluaran</h2>
            <select v-model="selectedCategoryPeriod" aria-label="Periode kategori">
              <option>Bulan Ini</option>
              <option>Bulan Lalu</option>
              <option>Tahun Ini</option>
            </select>
          </div>
          <div class="category-content">
            <div class="donut-wrap">
              <canvas ref="categoryCanvas" aria-label="Diagram kategori pengeluaran"></canvas>
              <div class="donut-center"><strong>{{ totalExpenseLabel }}</strong><span>Total Pengeluaran</span></div>
            </div>
            <div class="category-legend">
              <div v-for="item in categories" :key="item.name" class="category-row">
                <span class="category-name"><i :style="{ background: item.color }"></i>{{ item.name }}</span>
                <span class="category-percent">{{ item.percent }}</span>
                <strong>Rp {{ item.amount }}</strong>
              </div>
            </div>
          </div>

          <Teleport to="body">
            <div
              v-if="categoryTip"
              class="category-tooltip"
              :style="{
                left: `${categoryTip.x}px`,
                top: `${categoryTip.y}px`,
                transform: `translate(-50%, ${categoryTip.above ? '-100%' : '0'})`,
              }"
              role="status"
            >
              <strong>{{ categoryTip.name }}</strong>
              <span>Rp {{ categoryTip.amount }} ({{ categoryTip.percent }})</span>
            </div>
          </Teleport>
        </article>
      </section>

      <section class="lower-grid">
        <article class="panel transactions-panel">
          <div class="panel-heading transaction-heading">
            <h2>Transaksi Terbaru</h2>
            <button class="text-action" @click="navigate('Transaksi')">Lihat Semua <ArrowUpRight :size="12" /></button>
          </div>
          <div class="table-scroll">
            <table class="transaction-table">
              <thead>
                <tr><th>Tanggal</th><th>Kategori</th><th>Keterangan</th><th>Jumlah</th><th>Tipe</th></tr>
              </thead>
              <tbody>
                <tr v-for="(item, index) in filteredTransactions" :key="item.id ?? `${item.date}-${item.description}-${index}`">
                  <td class="date-cell">{{ item.date }}</td>
                  <td><span class="category-cell"><i class="transaction-icon" :class="`icon-${item.tone}`"><component :is="item.icon" :size="13" /></i>{{ item.category }}</span></td>
                  <td class="description-cell">{{ item.description }}</td>
                  <td class="amount-cell" :class="item.isIncome || item.isSavingDeposit ? 'amount-income' : 'amount-expense'">{{ item.isIncome || item.isSavingDeposit ? '+' : '−' }} {{ formatRupiah(item.amount) }}</td>
                  <td><span class="type-pill" :class="item.isIncome || item.isSavingDeposit ? 'pill-income' : 'pill-expense'">{{ item.type }}</span></td>
                </tr>
                <tr v-if="filteredTransactions.length === 0"><td colspan="5" class="empty-state">{{ isLoading ? 'Memuat transaksi...' : hasLoadError ? 'Transaksi belum berhasil dimuat.' : searchQuery ? 'Tidak ada transaksi yang cocok dengan pencarian.' : 'Belum ada transaksi.' }}</td></tr>
              </tbody>
            </table>
          </div>
        </article>

        <div class="right-column">
          <article class="panel savings-panel">
            <div class="panel-heading savings-heading">
              <h2><Target :size="15" /> Target Tabungan</h2>
              <button class="text-action" @click="navigate('Target Tabungan')">Lihat Semua <ArrowUpRight :size="12" /></button>
            </div>
            <div class="goal-card">
              <div class="goal-icon"><component :is="savingsGoalIcon" :size="18" /></div>
              <div class="goal-info"><strong>{{ savingsGoalName }}</strong><span>{{ savingsGoalAmount }}</span></div>
              <button class="goal-arrow" aria-label="Detail target" @click="navigate('Target Tabungan')"><ChevronRight :size="17" /></button>
            </div>
            <div class="progress-track"><span :style="{ width: savingsGoalProgressWidth }"></span></div>
            <div class="progress-meta"><span>{{ savingsGoalDeadlineLabel }}</span><strong>{{ savingsGoalProgressLabel }}</strong></div>
          </article>

          <article class="insight-card">
            <div class="insight-icon"><Lightbulb :size="18" /></div>
            <div class="insight-copy">
              <strong>Insight Hari Ini</strong>
              <p>{{ insightMessage }}</p>
            </div>
            <button aria-label="Baca insight" @click="navigate('Analisis')"><ChevronRight :size="17" /></button>
          </article>
        </div>
      </section>

      <footer class="page-footer">© 2026 Arusly · Kelola keuangan dengan lebih bijak.</footer>
    </main>

    <Transition name="toast"><div v-if="toastMessage" class="toast-message"><span class="toast-check">✓</span>{{ toastMessage }}</div></Transition>
  </div>
</template>