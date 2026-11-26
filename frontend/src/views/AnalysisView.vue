<script>
/*
 * Blok ini dieksekusi SEKALI saat modul dimuat (bukan per-instance komponen).
 * Isinya: registrasi Chart.js, formatter, konstanta, dan fungsi murni.
 */
import {
  Chart,
  ArcElement,
  BarController,
  BarElement,
  CategoryScale,
  DoughnutController,
  Filler,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
} from 'chart.js'

// Hanya modul yang dipakai (bukan `registerables`) -> bundle jauh lebih kecil.
Chart.register(
  ArcElement,
  BarController,
  BarElement,
  CategoryScale,
  DoughnutController,
  Filler,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
)

// Cache nama pengguna agar /api/auth/me tidak dipanggil ulang setiap pindah halaman.
// Wajib di-reset saat logout / sesi berakhir (401) agar nama pengguna lama
// tidak tampil untuk akun lain yang login berikutnya di tab yang sama.
let cachedUserName = null

// Pesan dari server hanya ditampilkan untuk error 4xx (pesan validasi).
// Error 5xx / jaringan memakai pesan umum agar detail internal tidak bocor ke UI.
function safeErrorMessage(error, fallback) {
  const status = error.response?.status
  const message = error.response?.data?.message

  const isClientError = status >= 400 && status < 500

  return isClientError && typeof message === 'string' && message.length <= 160
    ? message
    : fallback
}

// Formatter dibuat sekali (membuat Intl.* berulang kali itu mahal).
const nfInt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 })
const nfDec = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 })
const nfMillion = new Intl.NumberFormat('id-ID', {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
})
const dfFull = new Intl.DateTimeFormat('id-ID', {
  day: 'numeric',
  month: 'long',
  year: 'numeric',
})
const dfMonth = new Intl.DateTimeFormat('id-ID', { month: 'short' })
const dfMonthYear = new Intl.DateTimeFormat('id-ID', {
  month: 'short',
  year: '2-digit',
})
const dfDayMonth = new Intl.DateTimeFormat('id-ID', {
  day: 'numeric',
  month: 'short',
})

const tabs = ['Ringkasan', 'Tren', 'Kategori']

const categoryColors = [
  '#079c8d',
  '#45a7f4',
  '#6962e9',
  '#4cc5df',
  '#f59e0b',
  '#ec7191',
  '#8b9aab',
]

// Warna khusus tab Kategori (mengikuti desain).
const kategoriColors = ['#0ea5e9', '#8b5cf6', '#f97316', '#10b981', '#ec4899', '#f59e0b', '#64748b']

const periodOptions = [
  { value: 'week', label: 'Mingguan' },
  { value: 'month', label: 'Bulanan' },
  { value: 'year', label: 'Tahunan' },
]

const EMPTY_METRIC = {
  amount: '0',
  previous_amount: '0',
  change_amount: '0',
  change_percent: null,
  trend: null,
}

const pad = (n) => String(n).padStart(2, '0')
const toIsoDate = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const getToday = () => toIsoDate(new Date())

function getFirstDayOfMonth() {
  const d = new Date()
  d.setDate(1)
  return toIsoDate(d)
}

const formatAmount = (value) => nfInt.format(Number(value) || 0)
const formatRupiah = (value) => `Rp ${formatAmount(value)}`
const formatPercentage = (value) => nfDec.format(Number(value) || 0)

function formatSignedRupiah(value) {
  const amount = Number(value) || 0

  if (amount < 0) return `-Rp ${formatAmount(Math.abs(amount))}`
  if (amount > 0) return `+Rp ${formatAmount(amount)}`

  return `Rp ${formatAmount(amount)}`
}

// Nominal ringkas untuk sumbu grafik: 0, 500rb, 1,0 jt.
function formatCompactAmount(value) {
  const amount = Number(value) || 0

  if (amount >= 1000000) return `${nfMillion.format(amount / 1000000)} jt`
  if (amount >= 1000) return `${formatPercentage(amount / 1000)}rb`

  return formatPercentage(amount)
}

function formatPeriod(value) {
  if (!value) return '—'

  const date = new Date(`${value}T00:00:00`)

  return Number.isNaN(date.getTime()) ? value : dfFull.format(date)
}

function buildPeriodLabel(period) {
  if (!period?.start_date || !period?.end_date) return 'Periode belum tersedia'

  return `${formatPeriod(period.start_date)} – ${formatPeriod(period.end_date)}`
}

// "2026-10" -> Date(2026, 9, 1)
function monthToDate(period) {
  const [year, month] = period.split('-').map(Number)

  return new Date(year, month - 1, 1)
}
</script>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { useRouter } from 'vue-router'
import {
  Home,
  ArrowLeftRight,
  TrendingUp,
  PieChart,
  Target,
  FileText,
  User,
  LogOut,
  Search,
  Bell,
  ArrowUp,
  Menu,
  X,
  Sparkles,
  ArrowUpRight,
  RefreshCw,
  Lightbulb,
  Wallet,
  Utensils,
  Car,
  ShoppingBag,
  Clapperboard,
  Package,
  Briefcase,
  Laptop,
  CheckCircle2,
  WifiOff,
} from 'lucide-vue-next'

import api, { initializeCsrf } from '../api/http'
import { clearPreloadedDashboard } from '../api/dashboard'
import {
  getAnalysisSummary,
  getAnalysisTrends,
  getAnalysisCategories,
} from '../api/analysis'

const router = useRouter()

// Navigasi utama. `route` diisi jika halamannya sudah tersedia.
const navItems = [
  { label: 'Dashboard', icon: Home, route: 'dashboard' },
  { label: 'Transaksi', icon: ArrowLeftRight, route: 'transactions' },
  { label: 'Analisis', icon: TrendingUp, route: 'analysis' },
  { label: 'Anggaran', icon: PieChart },
  { label: 'Target Tabungan', icon: Target },
  { label: 'Laporan', icon: FileText },
  { label: 'Profile', icon: User },
]

const activeNav = 'Analisis'
const activeTab = ref('Ringkasan')

const mobileMenuOpen = ref(false)
const isLoggingOut = ref(false)
const toastMessage = ref('')
const currentUserName = ref(cachedUserName ?? 'Pengguna Arusly')
const searchQuery = ref('')

let toastTimer

// Filter tanggal (default: awal bulan ini s/d hari ini).
const startDate = ref(getFirstDayOfMonth())
const endDate = ref(getToday())

const buildFilters = () => ({
  start_date: startDate.value,
  end_date: endDate.value,
})

// shallowRef: payload API tidak perlu dibungkus reaktif secara mendalam.
const analysisData = shallowRef(null)
const isLoading = ref(false)
const hasLoadError = ref(false)

const trendsData = shallowRef(null)
const isTrendsLoading = ref(false)
const hasTrendsError = ref(false)

// Data tab Kategori.
const categoriesData = shallowRef(null)
const isCategoriesLoading = ref(false)
const hasCategoriesError = ref(false)

// Filter periode Kategori.
const categoryPeriod = ref('month')

// Grafik distribusi kategori.
const categoryCanvas = ref(null)
let categoryChart = null

let categoriesRequestId = 0

const expenseCanvas = ref(null)
const monthlyCanvas = ref(null)
const cashFlowCanvas = ref(null)

let expenseChart = null
let monthlyChart = null
let cashFlowChart = null
let requestId = 0
let trendsRequestId = 0

const userInitials = computed(() => {
  return currentUserName.value
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('') || 'A'
})

/* ---------- Data tab Ringkasan ---------- */

const totalExpense = computed(() => {
  return analysisData.value?.summary?.total_expense ?? EMPTY_METRIC
})

// Panah hanya tampil jika benar-benar naik/turun.
const expenseArrow = computed(() => {
  if (totalExpense.value.trend === 'increased') return '↑'
  if (totalExpense.value.trend === 'decreased') return '↓'

  return ''
})

const expenseCategories = computed(() => {
  return analysisData.value?.expense_breakdown?.categories ?? []
})

const monthlyComparison = computed(() => {
  return analysisData.value?.monthly_comparison?.series ?? []
})

const insightMessage = computed(() => {
  return analysisData.value?.insight?.message
    || 'Belum ada insight keuangan untuk periode ini.'
})

const periodLabel = computed(() => buildPeriodLabel(analysisData.value?.period))

/* ---------- Data tab Tren ---------- */

const trendsPeriodLabel = computed(() => buildPeriodLabel(trendsData.value?.period))

const trendMetrics = computed(() => trendsData.value?.metrics ?? {})

const averageDailyExpense = computed(() => {
  return trendMetrics.value.average_daily_expense ?? {
    amount: '0',
    total_expense: '0',
    days: 0,
  }
})

const peakExpense = computed(() => trendMetrics.value.peak_expense ?? null)

const netCashFlow = computed(() => {
  return trendMetrics.value.net_cash_flow ?? {
    amount: '0',
    income: '0',
    expense: '0',
  }
})

const savingsMetrics = computed(() => {
  return trendMetrics.value.savings ?? { balance_as_of_end_date: '0' }
})

const cashFlowSeries = computed(() => {
  return trendsData.value?.cash_flow_trend?.series ?? []
})

const cashFlowInterval = computed(() => {
  return trendsData.value?.cash_flow_trend?.interval ?? 'day'
})

const intervalLabel = computed(() => {
  return { day: 'hari', week: 'minggu', month: 'bulan' }[cashFlowInterval.value] ?? 'hari'
})

const weeklyPattern = computed(() => {
  return trendsData.value?.weekly_spending_pattern?.days ?? []
})

/* ---------- Data tab Kategori ---------- */

const categoriesPeriodLabel = computed(() => {
  return buildPeriodLabel(categoriesData.value?.period)
})

const categoryMetrics = computed(() => {
  return categoriesData.value?.metrics ?? {}
})

// Kategori pengeluaran terbesar.
const largestExpenseCategory = computed(() => {
  return categoryMetrics.value.largest_expense_category ?? null
})

// Jumlah kategori aktif.
const activeCategoryCount = computed(() => {
  return categoryMetrics.value.active_category_count ?? {
    total: 0,
    expense: 0,
    income: 0,
  }
})

// Kategori dengan penggunaan anggaran paling sesuai.
const mostSuitableBudget = computed(() => {
  return categoryMetrics.value.most_suitable_budget ?? null
})

// Kategori pemasukan terbesar.
const largestIncomeCategory = computed(() => {
  return categoryMetrics.value.largest_income_category ?? null
})

// Distribusi pengeluaran.
const categoryExpenseBreakdown = computed(() => {
  return categoriesData.value?.expense_breakdown ?? {
    total_amount: '0',
    categories: [],
  }
})

// Rincian penggunaan anggaran kategori.
const categoryBudgetBreakdown = computed(() => {
  return categoriesData.value?.budget_breakdown ?? {
    has_category_budgets: false,
    has_period_category_budgets: false,
    empty_message: 'Belum ada anggaran kategori',
    categories: [],
  }
})

// Distribusi pemasukan.
const categoryIncomeBreakdown = computed(() => {
  return categoriesData.value?.income_breakdown ?? {
    total_amount: '0',
    categories: [],
  }
})

const weeklyMaxAverage = computed(() => {
  return weeklyPattern.value.reduce(
    (max, day) => Math.max(max, Number(day.average_amount) || 0),
    0,
  )
})

const weeklyTotalAverage = computed(() => {
  return weeklyPattern.value.reduce(
    (sum, day) => sum + (Number(day.average_amount) || 0),
    0,
  )
})

function weeklyBarWidth(day) {
  const max = weeklyMaxAverage.value
  const amount = Number(day.average_amount) || 0

  if (max <= 0 || amount <= 0) return 0

  return Math.max((amount / max) * 100, 2)
}

// Kontribusi hari terhadap total rata-rata mingguan.
function weeklyShare(day) {
  const total = weeklyTotalAverage.value

  if (total <= 0) return 0

  return Math.round(((Number(day.average_amount) || 0) / total) * 100)
}

/* ---------- Turunan data untuk tampilan Kategori ---------- */

const budgetSort = ref('amount_desc')

// Warna tiap kategori disamakan antara donat, legenda, dan daftar anggaran.
const categoryColorMap = computed(() => new Map(
  categoryExpenseBreakdown.value.categories.map(
    (item, index) => [item.category_id, kategoriColors[index % kategoriColors.length]],
  ),
))

const colorOf = (id) => categoryColorMap.value.get(id) ?? '#64748b'

const iconRules = [
  [/makan|minum|kuliner/i, Utensils],
  [/transport|bensin|kendaraan/i, Car],
  [/shop|belanja/i, ShoppingBag],
  [/hibur|film|game/i, Clapperboard],
  [/gaji|upah/i, Briefcase],
  [/freelance|proyek/i, Laptop],
  [/invest|dividen|bunga/i, TrendingUp],
]

const iconOf = (name) => iconRules.find(([pattern]) => pattern.test(name ?? ''))?.[1] ?? Package

const sortedBudgetRows = computed(() => {
  const [key, direction] = budgetSort.value === 'usage_desc'
    ? ['usage_percentage', -1]
    : ['expense_amount', budgetSort.value === 'amount_asc' ? 1 : -1]

  // Disalin dulu agar data asli tidak ikut berubah.
  return [...categoryBudgetBreakdown.value.categories].sort(
    (a, b) => ((Number(a[key]) || 0) - (Number(b[key]) || 0)) * direction,
  )
})

// Porsi kategori terhadap total pengeluaran (null jika tidak tersedia).
function shareOf(id) {
  const found = categoryExpenseBreakdown.value.categories.find((item) => item.category_id === id)

  return found ? Number(found.percentage) || 0 : null
}

const budgetRowOf = (id) => categoryBudgetBreakdown.value.categories.find(
  (item) => item.category_id === id,
) ?? null

const largestExpenseDetail = computed(() => {
  const id = largestExpenseCategory.value?.category_id

  return {
    share: id === undefined ? null : shareOf(id),
    count: id === undefined ? null : budgetRowOf(id)?.transaction_count ?? null,
  }
})

const suitableDetail = computed(() => {
  const target = mostSuitableBudget.value
  if (!target) return null

  const row = budgetRowOf(target.category_id)
  const usage = Number(target.usage_percentage) || 0

  return {
    spent: row?.expense_amount ?? null,
    limit: row?.amount_limit ?? null,
    saved: usage <= 100 ? 100 - usage : null,
  }
})

function usageNote(usage) {
  if (usage > 100) return 'Melebihi'
  if (usage >= 90) return 'Nyaris Penuh'

  return 'terpakai'
}

const incomeRows = computed(() => {
  const rows = categoryIncomeBreakdown.value.categories
  if (rows.length) return rows

  return largestIncomeCategory.value ? [largestIncomeCategory.value] : []
})

const categoryNetCashFlow = computed(() => {
  return (Number(categoryIncomeBreakdown.value.total_amount) || 0)
    - (Number(categoryExpenseBreakdown.value.total_amount) || 0)
})

// Insight dihitung dari data yang sudah ada (tanpa request tambahan).
const categoryInsight = computed(() => {
  const top = largestExpenseCategory.value
  const share = largestExpenseDetail.value.share

  const fullest = categoryBudgetBreakdown.value.categories
    .filter((item) => item.usage_percentage !== null && item.usage_percentage !== undefined)
    .reduce((max, item) => (
      !max || Number(item.usage_percentage) > Number(max.usage_percentage) ? item : max
    ), null)

  return {
    message: categoriesData.value?.insight?.message ?? null,
    top: top && share !== null ? { name: top.name, share } : null,
    fullest,
    saving: top ? (Number(top.amount) || 0) * 0.1 : 0,
  }
})

/* ---------- Status jaringan (PWA) ---------- */

const isOnline = ref(navigator.onLine)

function handleOnline() {
  isOnline.value = true

  // Muat ulang data tab yang sedang dibuka.
  if (activeTab.value === 'Ringkasan') loadAnalysis()
  else if (activeTab.value === 'Tren') loadTrends()
  else loadCategories()
}

function handleOffline() {
  isOnline.value = false
}

/* ---------- Filter periode Kategori ---------- */

function getCategoryPeriodRange(period = categoryPeriod.value) {
  const todayString = getToday()
  const today = new Date(`${todayString}T00:00:00`)
  const start = new Date(today)

  if (period === 'week') {
    // Minggu dimulai pada hari Senin.
    const daysSinceMonday = (today.getDay() + 6) % 7

    start.setDate(today.getDate() - daysSinceMonday)
  } else if (period === 'month') {
    start.setDate(1)
  } else if (period === 'year') {
    start.setMonth(0, 1)
  }

  return {
    start_date: toIsoDate(start),
    end_date: todayString,
  }
}

function selectCategoryPeriod(period) {
  if (!['week', 'month', 'year'].includes(period)) {
    return
  }

  if (categoryPeriod.value === period) {
    return
  }

  categoryPeriod.value = period

  // Jangan menampilkan data periode sebelumnya selama pemuatan.
  categoriesData.value = null

  destroyCategoryChart()
  loadCategories()
}

/* ---------- Navigasi & UI ---------- */

function navigate(item) {
  mobileMenuOpen.value = false

  if (item.route) {
    router.push({ name: item.route })
    return
  }

  showToast(`Menu ${item.label} belum diintegrasikan.`)
}

function destroyOverviewCharts() {
  expenseChart?.destroy()
  monthlyChart?.destroy()
  expenseChart = null
  monthlyChart = null
}

function destroyTrendChart() {
  cashFlowChart?.destroy()
  cashFlowChart = null
}

function changeTab(tab) {
  if (!tabs.includes(tab) || tab === activeTab.value) return

  activeTab.value = tab

  if (tab === 'Ringkasan') {
    destroyTrendChart()
    destroyCategoryChart()

    nextTick(() => {
      if (!analysisData.value) return

      createExpenseChart()
      createMonthlyChart()
    })

    return
  }

  destroyOverviewCharts()

  if (tab === 'Tren') {
    destroyCategoryChart()

    const period = trendsData.value?.period

    const samePeriod = period
      && period.start_date === startDate.value
      && period.end_date === endDate.value

    if (!samePeriod && !isTrendsLoading.value) {
      loadTrends()
      return
    }

    nextTick(createCashFlowChart)
    return
  }

  if (tab === 'Kategori') {
    destroyTrendChart()

    const range = getCategoryPeriodRange()
    const period = categoriesData.value?.period

    const samePeriod = period
      && period.start_date === range.start_date
      && period.end_date === range.end_date

    if (!samePeriod && !isCategoriesLoading.value) {
      loadCategories()
      return
    }

    nextTick(createCategoryChart)
  }
}

function showToast(message) {
  toastMessage.value = message

  window.clearTimeout(toastTimer)

  toastTimer = window.setTimeout(() => {
    toastMessage.value = ''
  }, 2600)
}

function goToBudgets() {
  if (router.hasRoute('budgets')) {
    router.push({ name: 'budgets' })
    return
  }

  showToast('Halaman Anggaran sedang disiapkan.')
}

/* ---------- Logout (mengikuti mekanisme Dashboard) ---------- */

function redirectToLogin() {
  clearPreloadedDashboard()
  cachedUserName = null

  window.location.replace(router.resolve({ name: 'login' }).href)
}

async function handleLogout() {
  if (isLoggingOut.value) return

  isLoggingOut.value = true

  try {
    await api.post('/api/auth/logout')
    redirectToLogin()
  } catch (error) {
    const status = error.response?.status

    if (status === 401) {
      redirectToLogin()
      return
    }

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

async function loadCurrentUser() {
  if (cachedUserName) return

  try {
    const response = await api.get('/api/auth/me')

    const user = response.data?.data?.user
      ?? response.data?.user
      ?? response.data?.data

    if (user?.name) {
      cachedUserName = user.name
      currentUserName.value = user.name
    }
  } catch {
    // Nama default tetap dipakai jika data profil tidak tersedia.
  }
}

/* ---------- Grafik: distribusi kategori ---------- */

function createExpenseChart() {
  if (!expenseCanvas.value) return

  expenseChart?.destroy()

  const categories = expenseCategories.value

  expenseChart = new Chart(expenseCanvas.value, {
    type: 'doughnut',
    data: {
      labels: categories.map((item) => item.name),
      datasets: [{
        data: categories.map((item) => Number(item.percentage) || 0),
        backgroundColor: categories.map(
          (_, index) => categoryColors[index % categoryColors.length],
        ),
        borderWidth: 0,
        spacing: 2,
        hoverOffset: 5,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '72%',
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (context) => `${context.label}: ${formatPercentage(context.parsed)}%`,
          },
        },
      },
    },
  })
}

/* ---------- Grafik distribusi Kategori ---------- */

function createCategoryChart() {
  if (!categoryCanvas.value) return

  categoryChart?.destroy()

  const categories = categoryExpenseBreakdown.value.categories

  if (!categories.length) return

  categoryChart = new Chart(categoryCanvas.value, {
    type: 'doughnut',

    data: {
      labels: categories.map((item) => item.name),

      datasets: [{
        data: categories.map((item) => Number(item.amount) || 0),

        backgroundColor: categories.map(
          (_, index) => kategoriColors[index % kategoriColors.length]
        ),

        borderColor: '#ffffff',
        borderWidth: 3,
        spacing: 2,
        hoverOffset: 6,
      }],
    },

    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '68%',
      // Batasi resolusi canvas agar ringan di HP beresolusi tinggi.
      devicePixelRatio: Math.min(window.devicePixelRatio || 1, 2),

      plugins: {
        legend: {
          display: false,
        },

        tooltip: {
          callbacks: {
            label: (context) => {
              const category = categories[context.dataIndex]

              return `${context.label}: ${formatRupiah(context.parsed)} (${formatPercentage(category.percentage)}%)`
            },
          },
        },
      },
    },
  })
}

function destroyCategoryChart() {
  categoryChart?.destroy()
  categoryChart = null
}

/* ---------- Grafik: pemasukan vs pengeluaran bulanan ---------- */

function createMonthlyChart() {
  if (!monthlyCanvas.value) return

  monthlyChart?.destroy()

  const rows = monthlyComparison.value

  monthlyChart = new Chart(monthlyCanvas.value, {
    type: 'bar',
    data: {
      labels: rows.map((item) => (item.period ? dfMonth.format(monthToDate(item.period)) : '—')),
      datasets: [
        {
          label: 'Pemasukan',
          data: rows.map((item) => Number(item.income) || 0),
          backgroundColor: '#079c8d',
          borderRadius: 5,
          maxBarThickness: 26,
        },
        {
          label: 'Pengeluaran',
          data: rows.map((item) => Number(item.expense) || 0),
          backgroundColor: '#45a7f4',
          borderRadius: 5,
          maxBarThickness: 26,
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
          callbacks: {
            label: (context) => `${context.dataset.label}: ${formatRupiah(context.parsed.y)}`,
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          border: { display: false },
        },
        y: {
          beginAtZero: true,
          border: { display: false },
          grid: { color: '#edf2f2' },
          ticks: {
            maxTicksLimit: 6,
            callback: (value) => formatCompactAmount(value),
          },
        },
      },
    },
  })
}

/* ---------- Grafik: tren arus kas ---------- */

function formatTrendLabel(period) {
  if (!period) return '—'

  if (cashFlowInterval.value === 'month') {
    return dfMonthYear.format(monthToDate(period))
  }

  const date = new Date(`${period}T00:00:00`)

  return Number.isNaN(date.getTime()) ? period : dfDayMonth.format(date)
}

function createTrendGradient(chart, from, to) {
  const { ctx, chartArea } = chart

  // Layout belum dihitung -> pakai warna solid sementara.
  if (!chartArea) return from

  const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom)

  gradient.addColorStop(0, from)
  gradient.addColorStop(1, to)

  return gradient
}

// Tooltip permanen di titik puncak pengeluaran.
function showPeakTooltip(chart, index) {
  // `chart.ctx` bernilai null jika grafik sudah di-destroy (mis. pindah tab).
  if (!chart?.ctx || index < 0) return

  const point = chart.getDatasetMeta(1)?.data?.[index]

  if (!point) return

  const elements = [{ datasetIndex: 1, index }]

  chart.setActiveElements(elements)
  chart.tooltip?.setActiveElements(elements, { x: point.x, y: point.y })
  chart.update('none') // tanpa animasi ulang
}

// Garis bantu vertikal putus-putus + kembalikan tooltip ke puncak saat mouseout.
const trendChartDecorations = {
  id: 'aruslyTrendDecorations',

  afterDatasetsDraw(chart) {
    const activePoints = chart.tooltip?.getActiveElements?.()

    if (!activePoints?.length || !chart.chartArea) return

    const { ctx, chartArea } = chart
    const x = activePoints[0].element.x

    ctx.save()
    ctx.beginPath()
    ctx.setLineDash([4, 4])
    ctx.lineWidth = 1
    ctx.strokeStyle = 'rgba(14, 116, 200, 0.55)'
    ctx.moveTo(x, chartArea.top)
    ctx.lineTo(x, chartArea.bottom)
    ctx.stroke()
    ctx.restore()
  },

  afterEvent(chart, args) {
    if (args.event.type !== 'mouseout') return

    window.requestAnimationFrame(() => {
      showPeakTooltip(chart, chart.$peakIndex ?? -1)
    })
  },
}

function createCashFlowChart() {
  if (!cashFlowCanvas.value) return

  cashFlowChart?.destroy()

  const rows = cashFlowSeries.value

  const incomeColor = '#2bbf8a'
  const expenseColor = '#2b9af3'

  // Cari titik puncak pengeluaran + nilai maksimum sekaligus (satu loop).
  let peakIndex = -1
  let peakValue = 0
  let maxValue = 0

  rows.forEach((item, index) => {
    const expense = Number(item.expense) || 0
    const income = Number(item.income) || 0

    if (expense > peakValue) {
      peakValue = expense
      peakIndex = index
    }

    maxValue = Math.max(maxValue, expense, income)
  })

  // Titik disembunyikan jika data banyak; muncul saat hover/puncak.
  const showPoints = rows.length <= 12

  // Layar sempit -> label sumbu X lebih jarang agar tidak bertumpuk.
  const maxLabels = cashFlowCanvas.value.clientWidth < 420 ? 4 : 7
  const labelStep = Math.max(1, Math.ceil(rows.length / maxLabels))

  const yStepSize = maxValue > 0 && maxValue <= 2000000 ? 500000 : undefined

  const baseDataset = {
    fill: 'origin',
    tension: 0.4,
    cubicInterpolationMode: 'monotone',
    borderWidth: 2.5,
    pointRadius: showPoints ? 3.5 : 0,
    pointHoverRadius: 6,
    pointHitRadius: 14,
    pointBackgroundColor: '#ffffff',
    pointBorderWidth: 2,
    pointHoverBorderWidth: 2,
  }

  const makeDataset = (label, key, color, gradientFrom) => ({
    ...baseDataset,
    label,
    data: rows.map((item) => Number(item[key]) || 0),
    borderColor: color,
    pointBorderColor: color,
    pointHoverBackgroundColor: color,
    pointHoverBorderColor: color,
    backgroundColor: (context) => createTrendGradient(
      context.chart,
      gradientFrom,
      gradientFrom.replace(/[\d.]+\)$/, '0.02)'),
    ),
  })

  cashFlowChart = new Chart(cashFlowCanvas.value, {
    type: 'line',
    plugins: [trendChartDecorations],

    data: {
      labels: rows.map((item) => formatTrendLabel(item.period)),
      datasets: [
        makeDataset('Pemasukan', 'income', incomeColor, 'rgba(43, 191, 138, 0.28)'),
        makeDataset('Pengeluaran', 'expense', expenseColor, 'rgba(43, 154, 243, 0.30)'),
      ],
    },

    options: {
      responsive: true,
      maintainAspectRatio: false,

      animation: {
        duration: 450,
        easing: 'easeOutQuart',
        // Tampilkan tooltip puncak setelah animasi awal selesai.
        onComplete: (animation) => {
          if (animation.initial) showPeakTooltip(animation.chart, peakIndex)
        },
      },

      interaction: { intersect: false, mode: 'index', axis: 'x' },

      plugins: {
        legend: { display: false },

        tooltip: {
          enabled: true,
          position: 'nearest',
          yAlign: 'bottom',
          caretPadding: 14,
          backgroundColor: '#0f3d3a',
          titleColor: '#ffffff',
          bodyColor: '#ffffff',
          padding: 10,
          cornerRadius: 8,
          displayColors: false,
          titleMarginBottom: 4,
          titleFont: { size: 11, weight: '600' },
          bodyFont: { size: 12, weight: '700' },

          callbacks: {
            title: (items) => {
              const item = items[0]

              if (!item) return ''

              return item.dataIndex === peakIndex ? `Puncak: ${item.label}` : item.label
            },

            label: (context) => {
              const amount = formatRupiah(context.parsed.y)

              // Tooltip tunggal (titik puncak) hanya menampilkan nominal.
              if (context.chart.tooltip?.dataPoints?.length === 1) return amount

              return `${context.dataset.label}: ${amount}`
            },
          },
        },
      },

      scales: {
        x: {
          grid: { display: false },
          border: { display: false },

          ticks: {
            maxRotation: 0,
            // Pengurangan label manual di callback agar label puncak tidak terlewat.
            autoSkip: false,
            color: (context) => (context.index === peakIndex ? '#0f2e2a' : '#94a3b8'),
            font: (context) => ({
              size: 10,
              weight: context.index === peakIndex ? '700' : '400',
            }),
            padding: 8,

            callback(value) {
              const label = this.getLabelForValue(value)

              if (value === peakIndex) return `${label} (Puncak)`

              // Hindari label bertumpuk dengan label puncak.
              if (peakIndex >= 0 && Math.abs(value - peakIndex) < Math.ceil(labelStep / 2) + 1) {
                return ''
              }

              return value % labelStep === 0 ? label : ''
            },
          },
        },

        y: {
          beginAtZero: true,
          border: { display: false },
          grid: { color: '#eef2f6', drawTicks: false, lineWidth: 1 },

          ticks: {
            padding: 10,
            maxTicksLimit: 6,
            stepSize: yStepSize,
            color: '#94a3b8',
            font: { size: 10 },
            callback: (value) => formatCompactAmount(value),
          },
        },
      },
    },
  })

  cashFlowChart.$peakIndex = peakIndex
}

/* ---------- Pemuatan data ---------- */

async function loadTrends() {
  const currentRequestId = ++trendsRequestId

  isTrendsLoading.value = true
  hasTrendsError.value = false

  let data

  try {
    data = await getAnalysisTrends(buildFilters())
  } catch (error) {
    if (currentRequestId !== trendsRequestId) return

    hasTrendsError.value = true
    isTrendsLoading.value = false

    if (error.response?.status === 401) cachedUserName = null

    // Detail response server hanya dicetak saat development.
    if (import.meta.env.DEV) {
      console.error('[Tren] Request API gagal:', {
        status: error.response?.status,
        response: error.response?.data,
        message: error.message,
      })
    }

    showToast('Gagal mengambil data tren dari server.')
    return
  }

  if (currentRequestId !== trendsRequestId) return

  trendsData.value = data

  await nextTick()

  if (currentRequestId !== trendsRequestId) return

  try {
    // Pengguna mungkin sudah pindah tab selama request berjalan.
    if (activeTab.value === 'Tren') createCashFlowChart()
  } catch (error) {
    if (import.meta.env.DEV) console.error('[Tren] Grafik gagal dibuat:', error)

    showToast('Data tren berhasil dimuat, tetapi grafik gagal ditampilkan.')
  } finally {
    isTrendsLoading.value = false
  }
}

/* ---------- Pemuatan data Kategori ---------- */

async function loadCategories() {
  const currentRequestId = ++categoriesRequestId

  isCategoriesLoading.value = true
  hasCategoriesError.value = false

  destroyCategoryChart()

  try {
    const filters = getCategoryPeriodRange()

    const data = await getAnalysisCategories(filters)

    if (currentRequestId !== categoriesRequestId) return

    categoriesData.value = data

    await nextTick()

    if (currentRequestId !== categoriesRequestId) return

    if (activeTab.value === 'Kategori') {
      createCategoryChart()
    }
  } catch (error) {
    if (currentRequestId !== categoriesRequestId) return

    hasCategoriesError.value = true

    if (error.response?.status === 401) {
      cachedUserName = null
    }

    showToast(
      safeErrorMessage(
        error,
        'Data analisis kategori belum berhasil dimuat.'
      )
    )

    // Grafik sudah di-destroy di awal; gambar lagi dari data lama.
    await nextTick()

    if (currentRequestId === categoriesRequestId && activeTab.value === 'Kategori') {
      createCategoryChart()
    }
  } finally {
    if (currentRequestId === categoriesRequestId) {
      isCategoriesLoading.value = false
    }
  }
}

async function loadAnalysis() {
  const currentRequestId = ++requestId

  isLoading.value = true
  hasLoadError.value = false

  try {
    const data = await getAnalysisSummary(buildFilters())

    if (currentRequestId !== requestId) return

    analysisData.value = data

    await nextTick()

    if (currentRequestId !== requestId) return

    if (activeTab.value === 'Ringkasan') {
      createExpenseChart()
      createMonthlyChart()
    }
  } catch (error) {
    if (currentRequestId !== requestId) return

    hasLoadError.value = true

    if (error.response?.status === 401) {
      cachedUserName = null
    } else {
      showToast(safeErrorMessage(error, 'Data analisis belum berhasil dimuat.'))
    }
  } finally {
    if (currentRequestId === requestId) isLoading.value = false
  }
}

onMounted(() => {
  window.addEventListener('online', handleOnline)
  window.addEventListener('offline', handleOffline)

  loadCurrentUser()
  loadAnalysis()
})

onBeforeUnmount(() => {
  window.removeEventListener('online', handleOnline)
  window.removeEventListener('offline', handleOffline)

  requestId++
  trendsRequestId++
  categoriesRequestId++

  destroyOverviewCharts()
  destroyTrendChart()
  destroyCategoryChart()

  window.clearTimeout(toastTimer)
})
</script>

<template>
  <div class="app-shell">
    <div
      v-if="mobileMenuOpen"
      class="mobile-backdrop"
      @click="mobileMenuOpen = false"
    ></div>

    <aside
      class="sidebar"
      :class="{ 'sidebar-open': mobileMenuOpen }"
    >
      <div class="brand">
        <svg
          class="brand-mark"
          viewBox="0 0 42 32"
          fill="none"
          aria-hidden="true"
        >
          <path
            d="M3 12.7C9.1 12.7 12.3 4 20 4c6.1 0 8.9 7.4 18.5 7.4"
            stroke="#069c86"
            stroke-width="7"
            stroke-linecap="round"
          />
          <path
            d="M3 22.2c6.1 0 9.3-8.5 17-8.5 6.1 0 8.9 7.4 18.5 7.4"
            stroke="#1caa91"
            stroke-width="7"
            stroke-linecap="round"
          />
          <path
            d="M3 28c5.5 0 8.1-5 13.1-6.9"
            stroke="#65cbb7"
            stroke-width="5"
            stroke-linecap="round"
          />
        </svg>

        <span>Arusly</span>

        <button
          type="button"
          class="close-sidebar"
          aria-label="Tutup menu"
          @click="mobileMenuOpen = false"
        >
          <X :size="19" />
        </button>
      </div>

      <nav class="navigation" aria-label="Navigasi utama">
        <button
          v-for="item in navItems"
          :key="item.label"
          type="button"
          class="nav-link"
          :class="{ 'nav-active': activeNav === item.label }"
          :aria-current="activeNav === item.label ? 'page' : undefined"
          @click="navigate(item)"
        >
          <component
            :is="item.icon"
            :size="18"
            :stroke-width="1.8"
          />
          <span>{{ item.label }}</span>
        </button>

        <button
          type="button"
          class="nav-link nav-logout"
          :disabled="isLoggingOut"
          @click="handleLogout"
        >
          <LogOut :size="18" :stroke-width="1.8" />
          <span>{{ isLoggingOut ? 'Keluar...' : 'Keluar' }}</span>
        </button>
      </nav>

      <div class="sidebar-tip">
        <div class="tip-icon">
          <Sparkles :size="17" />
        </div>

        <p>
          Kelola keuangan hari ini, untuk masa depan yang lebih baik.
        </p>

        <button
          type="button"
          aria-label="Baca tips"
          @click="showToast('Catat transaksi secara rutin agar laporan keuangan tetap akurat.')"
        >
          <ArrowUpRight :size="15" />
        </button>
      </div>
    </aside>

    <main class="main-content analysis-main">
      <header class="topbar">
        <button
          type="button"
          class="mobile-menu-button"
          aria-label="Buka menu"
          @click="mobileMenuOpen = true"
        >
          <Menu :size="21" />
        </button>

        <label class="search-box">
          <Search :size="16" />
          <input
            v-model="searchQuery"
            type="search"
            placeholder="Cari transaksi, kategori, atau keterangan..."
          />
          <kbd>⌘ K</kbd>
        </label>

        <div class="topbar-actions">
          <button
            type="button"
            class="notification-button"
            aria-label="Notifikasi"
            @click="showToast('Belum ada notifikasi baru.')"
          >
            <Bell :size="17" />
          </button>

          <button
            type="button"
            class="profile-button"
            @click="showToast('Pengaturan profil akan tersedia di halaman Profile.')"
          >
            <span class="avatar">{{ userInitials }}</span>
            <span class="profile-name">{{ currentUserName }}</span>
          </button>
        </div>
      </header>

      <!-- Header halaman Analisis -->
      <section class="analysis-page-header">
        <h1>Analisis</h1>

        <div class="analysis-tab-row">
          <div class="analysis-tabs" role="tablist" aria-label="Jenis analisis">
            <button
              v-for="tab in tabs"
              :key="tab"
              type="button"
              role="tab"
              class="analysis-tab"
              :class="{ 'analysis-tab-active': activeTab === tab }"
              :aria-selected="activeTab === tab"
              @click="changeTab(tab)"
            >
              {{ tab }}
            </button>
          </div>

          <div class="analysis-header-tools">
            <!-- Filter periode Kategori (tetap tampil saat memuat / error) -->
            <template v-if="activeTab === 'Kategori'">
              <div class="category-period-tabs" role="group" aria-label="Periode">
                <button
                  v-for="period in periodOptions"
                  :key="period.value"
                  type="button"
                  :class="{ 'category-period-active': categoryPeriod === period.value }"
                  :aria-pressed="categoryPeriod === period.value"
                  :disabled="isCategoriesLoading"
                  @click="selectCategoryPeriod(period.value)"
                >
                  {{ period.label }}
                </button>
              </div>

              <button
                type="button"
                class="category-refresh-button"
                aria-label="Perbarui data"
                title="Perbarui"
                :disabled="isCategoriesLoading"
                @click="loadCategories"
              >
                <RefreshCw :size="14" :class="{ 'loading-icon': isCategoriesLoading }" />
              </button>
            </template>

            <span class="analysis-period-label">
              {{
                activeTab === 'Ringkasan'
                  ? periodLabel
                  : activeTab === 'Tren'
                    ? trendsPeriodLabel
                    : categoriesPeriodLabel
              }}
            </span>
          </div>
        </div>
      </section>

      <div v-if="!isOnline" class="offline-banner" role="status">
        <WifiOff :size="15" />
        <span>Kamu sedang offline. Data akan diperbarui saat koneksi kembali.</span>
      </div>

      <!-- Konten Ringkasan -->
      <template v-if="activeTab === 'Ringkasan'">
        <div v-if="isLoading && !analysisData" class="analysis-message">
          <RefreshCw :size="20" class="loading-icon" />
          <span>Memuat analisis keuangan...</span>
        </div>

        <div
          v-else-if="hasLoadError && !analysisData"
          class="analysis-message analysis-error"
        >
          <p>Data analisis belum berhasil dimuat.</p>
          <button type="button" @click="loadAnalysis">Coba lagi</button>
        </div>

        <section v-else class="analysis-dashboard-grid">
          <!-- Total Pengeluaran -->
          <article class="analysis-summary-card">
            <div class="analysis-card-top">
              <span>Total Pengeluaran</span>

              <div class="analysis-card-icon tone-rose">
                <ArrowUp :size="18" />
              </div>
            </div>

            <h3>{{ formatRupiah(totalExpense.amount) }}</h3>

            <div class="analysis-comparison">
              <template v-if="totalExpense.change_percent !== null">
                <span
                  class="comparison-value"
                  :class="{
                    'comparison-up': totalExpense.trend === 'increased',
                    'comparison-down': totalExpense.trend === 'decreased',
                  }"
                >
                  {{ expenseArrow }}
                  {{ formatPercentage(Math.abs(Number(totalExpense.change_percent))) }}%
                </span>
                <span>dari bulan sebelumnya</span>
              </template>

              <span v-else>Belum ada data pembanding</span>
            </div>
          </article>

          <!-- Distribusi Pengeluaran -->
          <article class="analysis-panel category-panel">
            <div class="analysis-panel-heading">
              <h3>Distribusi Pengeluaran</h3>
              <p>Persentase pengeluaran berdasarkan kategori</p>
            </div>

            <div
              v-if="expenseCategories.length"
              class="category-chart-layout"
            >
              <div class="category-chart-container">
                <canvas ref="expenseCanvas"></canvas>
              </div>

              <div class="category-legend">
                <div
                  v-for="(category, index) in expenseCategories"
                  :key="category.category_id ?? category.name"
                  class="category-legend-item"
                >
                  <span
                    class="legend-dot"
                    :style="{ backgroundColor: categoryColors[index % categoryColors.length] }"
                  ></span>

                  <span class="legend-name">{{ category.name }}</span>

                  <strong>{{ formatPercentage(category.percentage) }}%</strong>
                </div>
              </div>
            </div>

            <div v-else class="empty-chart">
              Belum ada pengeluaran pada periode ini.
            </div>
          </article>

          <!-- Perbandingan Bulanan -->
          <article class="analysis-panel monthly-panel">
            <div class="analysis-panel-heading">
              <h3>Perbandingan Pemasukan &amp; Pengeluaran</h3>
              <p>Perbandingan aktivitas keuangan bulanan</p>
            </div>

            <div
              v-if="monthlyComparison.length"
              class="monthly-chart-container"
            >
              <canvas ref="monthlyCanvas"></canvas>
            </div>

            <div v-else class="empty-chart">
              Belum ada data perbandingan bulanan.
            </div>

            <div class="chart-legend">
              <span><i class="legend-dot income-dot"></i>Pemasukan</span>
              <span><i class="legend-dot expense-dot"></i>Pengeluaran</span>
            </div>
          </article>

          <!-- Insight -->
          <article class="analysis-insight">
            <div class="insight-icon">
              <Lightbulb :size="21" />
            </div>

            <div>
              <h3>Insight Keuangan</h3>
              <p>{{ insightMessage }}</p>
            </div>
          </article>
        </section>
      </template>

      <!-- Konten Tren -->
      <template v-else-if="activeTab === 'Tren'">
        <div v-if="isTrendsLoading && !trendsData" class="analysis-message">
          <RefreshCw :size="20" class="loading-icon" />
          <span>Memuat tren keuangan...</span>
        </div>

        <div
          v-else-if="hasTrendsError && !trendsData"
          class="analysis-message analysis-error"
        >
          <p>Data tren belum berhasil dimuat.</p>
          <button type="button" @click="loadTrends">Coba lagi</button>
        </div>

        <template v-else>
          <section class="trend-metrics">
            <!-- Pengeluaran Rata-rata -->
            <article class="trend-metric-card">
              <div class="analysis-card-top">
                <span>Pengeluaran Rata-rata</span>
              </div>

              <h3>
                {{ formatRupiah(averageDailyExpense.amount) }}
                <small class="trend-unit">/hari</small>
              </h3>

              <p class="trend-metric-note">
                Total {{ formatRupiah(averageDailyExpense.total_expense) }}
                · {{ averageDailyExpense.days }} hari
              </p>
            </article>

            <!-- Puncak Pengeluaran -->
            <article class="trend-metric-card">
              <div class="analysis-card-top">
                <span>Puncak Pengeluaran</span>
              </div>

              <template v-if="peakExpense">
                <h3>{{ formatRupiah(peakExpense.amount) }}</h3>

                <p class="trend-metric-note">
                  {{ peakExpense.category?.name ?? 'Tanpa kategori' }}
                </p>

                <p class="trend-metric-meta">
                  {{ formatPeriod(peakExpense.date) }}
                </p>
              </template>

              <template v-else>
                <h3>Rp 0</h3>

                <p class="trend-metric-note">
                  Belum ada pengeluaran pada periode ini.
                </p>
              </template>
            </article>

            <!-- Arus Kas Bersih -->
            <article class="trend-metric-card">
              <div class="analysis-card-top">
                <span>Arus Kas Bersih (Tabungan)</span>
              </div>

              <h3
                :class="{
                  'trend-negative': Number(netCashFlow.amount) < 0,
                  'trend-positive': Number(netCashFlow.amount) > 0,
                }"
              >
                {{ formatSignedRupiah(netCashFlow.amount) }}
              </h3>

              <p class="trend-metric-note">
                Masuk {{ formatRupiah(netCashFlow.income) }}
                · Keluar {{ formatRupiah(netCashFlow.expense) }}
              </p>

              <p class="trend-metric-meta">
                Saldo tabungan
                {{ formatRupiah(savingsMetrics.balance_as_of_end_date) }}
              </p>
            </article>
          </section>

          <!-- Grafik Tren Arus Kas -->
          <article class="analysis-panel trend-chart-panel">
            <div class="analysis-panel-heading trend-chart-heading">
              <div>
                <h3>Tren Arus Kas (Pemasukan vs Pengeluaran)</h3>
                <p>Perbandingan pemasukan dan pengeluaran per {{ intervalLabel }}</p>
              </div>

              <div class="chart-legend trend-chart-legend">
                <span><i class="legend-dot trend-income-dot"></i>Pemasukan</span>
                <span><i class="legend-dot trend-expense-dot"></i>Pengeluaran</span>
              </div>
            </div>

            <div
              v-if="cashFlowSeries.length"
              class="trend-chart-container"
            >
              <canvas ref="cashFlowCanvas"></canvas>
            </div>

            <div v-else class="empty-chart">
              Belum ada data arus kas pada periode ini.
            </div>
          </article>

          <section class="trends-lower">
            <!-- Pola Pengeluaran Mingguan -->
            <article class="analysis-panel">
              <div class="analysis-panel-heading">
                <h3>Pola Pengeluaran Mingguan</h3>
                <p>Rata-rata pengeluaran per hari dalam seminggu</p>
              </div>

              <div
                v-if="weeklyMaxAverage > 0"
                class="weekly-pattern-list"
              >
                <div
                  v-for="day in weeklyPattern"
                  :key="day.weekday_number"
                  class="weekly-row"
                >
                  <div class="weekly-row-head">
                    <span class="weekly-day">
                      {{ day.weekday }}
                      <em
                        v-if="Number(day.average_amount) === weeklyMaxAverage"
                        class="weekly-badge"
                      >
                        Tertinggi
                      </em>
                    </span>

                    <strong class="weekly-amount">
                      {{ formatRupiah(day.average_amount) }}
                      <small>({{ weeklyShare(day) }}%)</small>
                    </strong>
                  </div>

                  <span class="weekly-bar-track">
                    <span
                      class="weekly-bar-fill"
                      :class="{ 'weekly-bar-peak': Number(day.average_amount) === weeklyMaxAverage }"
                      :style="{ width: `${weeklyBarWidth(day)}%` }"
                    ></span>
                  </span>
                </div>
              </div>

              <div v-else class="empty-chart">
                Belum ada pola pengeluaran pada periode ini.
              </div>
            </article>

            <!-- Insight Tren (placeholder) -->
            <article class="analysis-insight trend-insight">
              <div class="insight-icon">
                <Lightbulb :size="21" />
              </div>

              <div>
                <h3>Insight Tren Keuangan</h3>
                <p>Insight tren akan tersedia pada tahap berikutnya.</p>
              </div>
            </article>
          </section>
        </template>
      </template>


<!-- Konten Kategori -->
<template v-else-if="activeTab === 'Kategori'">

  <!-- Loading -->
  <div
    v-if="isCategoriesLoading && !categoriesData"
    class="analysis-message"
  >
    <RefreshCw :size="20" class="loading-icon" />
    <span>Memuat analisis kategori...</span>
  </div>

  <!-- Error -->
  <div
    v-else-if="hasCategoriesError && !categoriesData"
    class="analysis-message analysis-error"
  >
    <p>Data analisis kategori belum berhasil dimuat.</p>
    <button type="button" @click="loadCategories">
      Coba lagi
    </button>
  </div>

  <template v-else-if="categoriesData">

    <!-- Kartu statistik -->
    <section class="category-metrics">
      <!-- Kategori Terbesar -->
      <article class="category-metric-card">
        <div class="category-metric-heading">
          <span>Kategori Terbesar</span>
          <em v-if="largestExpenseDetail.share !== null" class="k-badge k-badge-blue">
            {{ formatPercentage(largestExpenseDetail.share) }}% dari total
          </em>
        </div>

        <template v-if="largestExpenseCategory">
          <h3>{{ formatRupiah(largestExpenseCategory.amount) }}</h3>
          <p>
            <span class="legend-dot" :style="{ backgroundColor: colorOf(largestExpenseCategory.category_id) }"></span>
            {{ largestExpenseCategory.name }}
            <template v-if="largestExpenseDetail.count !== null">
              ({{ largestExpenseDetail.count }} transaksi)
            </template>
          </p>
        </template>

        <template v-else>
          <h3>Rp 0</h3>
          <p>Belum ada pengeluaran</p>
        </template>
      </article>

      <!-- Total Kategori Aktif -->
      <article class="category-metric-card">
        <div class="category-metric-heading">
          <span>Total Kategori Aktif</span>
          <em v-if="activeCategoryCount.total > 0" class="k-badge">Aktif Berjalan</em>
        </div>

        <h3>{{ activeCategoryCount.expense }} Pengeluaran</h3>
        <p>Didukung {{ activeCategoryCount.income }} kategori pemasukan aktif</p>
      </article>

      <!-- Paling Sesuai Anggaran -->
      <article class="category-metric-card">
        <div class="category-metric-heading">
          <span>Paling Sesuai Anggaran</span>
          <em v-if="suitableDetail && suitableDetail.saved !== null" class="k-badge">
            Hemat {{ formatPercentage(suitableDetail.saved) }}%
          </em>
        </div>

        <template v-if="mostSuitableBudget">
          <h3>{{ mostSuitableBudget.name }}</h3>
          <p v-if="suitableDetail.spent !== null && suitableDetail.limit !== null">
            {{ formatRupiah(suitableDetail.spent) }} dari kuota {{ formatRupiah(suitableDetail.limit) }}
          </p>
          <p v-else>{{ formatPercentage(mostSuitableBudget.usage_percentage) }}% terpakai</p>
        </template>

        <template v-else>
          <h3 class="category-unavailable">Belum tersedia</h3>
          <p>Belum ada anggaran yang memenuhi kriteria</p>
        </template>
      </article>
    </section>

    <div class="category-columns">
      <!-- Distribusi Pengeluaran -->
      <article class="analysis-panel category-analysis-panel">
        <div class="analysis-panel-heading k-heading">
          <div>
            <h3>Distribusi Kategori</h3>
            <p>Proporsi pengeluaran periode aktif</p>
          </div>
          <em v-if="categoryExpenseBreakdown.categories.length" class="k-badge k-badge-gray">Total 100%</em>
        </div>

        <template v-if="categoryExpenseBreakdown.categories.length">
          <div class="category-analysis-chart">
            <div class="donut-center">
              <small>TOTAL PENGELUARAN</small>
              <strong>{{ formatRupiah(categoryExpenseBreakdown.total_amount) }}</strong>
              <span>{{ categoryExpenseBreakdown.categories.length }} Kategori</span>
            </div>
            <canvas
              ref="categoryCanvas"
              role="img"
              aria-label="Grafik donat distribusi pengeluaran per kategori"
            ></canvas>
          </div>

          <div class="category-analysis-legend">
            <div
              v-for="category in categoryExpenseBreakdown.categories"
              :key="category.category_id"
              class="category-analysis-legend-row"
            >
              <span class="legend-dot" :style="{ backgroundColor: colorOf(category.category_id) }"></span>
              <span class="category-analysis-name">{{ category.name }}</span>
              <strong>{{ formatPercentage(category.percentage) }}%</strong>
            </div>
          </div>
        </template>

        <div v-else class="category-empty-state">
          Belum ada pengeluaran pada periode ini.
        </div>
      </article>

      <!-- Rincian & Pemakaian Anggaran -->
      <article class="analysis-panel category-budget-panel">
        <div class="analysis-panel-heading k-heading">
          <div>
            <h3>Rincian &amp; Pemakaian Anggaran</h3>
            <p>Pantau batas anggaran per kategori</p>
          </div>
          <select
            v-if="categoryBudgetBreakdown.has_category_budgets && sortedBudgetRows.length > 1"
            v-model="budgetSort"
            class="budget-sort"
            aria-label="Urutkan daftar anggaran"
          >
            <option value="amount_desc">Urutkan Terbesar</option>
            <option value="amount_asc">Urutkan Terkecil</option>
            <option value="usage_desc">Pemakaian Tertinggi</option>
          </select>
        </div>

        <!-- Belum pernah memiliki anggaran kategori -->
        <div v-if="!categoryBudgetBreakdown.has_category_budgets" class="category-budget-empty">
          <div class="category-budget-empty-icon">
            <Wallet :size="25" />
          </div>

          <h4>Belum ada anggaran kategori</h4>

          <p>
            Buat anggaran untuk kategori pengeluaran agar kamu
            dapat memantau pemakaiannya.
          </p>

          <button type="button" class="category-create-budget-button" @click="goToBudgets">
            <span>+</span>
            Buat Anggaran
          </button>
        </div>

        <template v-else>
          <!-- Memiliki anggaran kategori, tetapi tidak pada periode ini -->
          <div v-if="!categoryBudgetBreakdown.has_period_category_budgets" class="category-period-notice">
            {{ categoryBudgetBreakdown.empty_message }}
          </div>

          <ul v-if="sortedBudgetRows.length" class="budget-list">
            <li v-for="category in sortedBudgetRows" :key="category.category_id">
              <div class="budget-row">
                <span class="k-icon" :style="{ color: colorOf(category.category_id) }">
                  <component :is="iconOf(category.name)" :size="16" />
                </span>

                <div class="budget-info">
                  <strong>{{ category.name }}</strong>
                  <small>
                    {{ category.transaction_count }} transaksi • Batas
                    {{ category.amount_limit !== null ? formatRupiah(category.amount_limit) : '—' }}
                  </small>
                </div>

                <div class="budget-figures">
                  <strong>{{ formatRupiah(category.expense_amount) }}</strong>
                  <small :style="{ color: colorOf(category.category_id) }" :class="{ 'budget-over-text': category.usage_percentage > 100 }">
                    <template v-if="shareOf(category.category_id) !== null">
                      {{ formatPercentage(shareOf(category.category_id)) }}%
                    </template>
                    <template v-if="category.usage_percentage !== null">
                      ({{ formatPercentage(category.usage_percentage) }}% {{ usageNote(category.usage_percentage) }})
                    </template>
                    <template v-else>
                      · {{ category.budget_status === 'partial_period_coverage' ? 'Periode tidak lengkap' : 'Belum dianggarkan' }}
                    </template>
                  </small>
                </div>
              </div>

              <div
                v-if="category.usage_percentage !== null"
                class="budget-usage-track"
                role="progressbar"
                :aria-label="`Pemakaian anggaran ${category.name}`"
                :aria-valuenow="Math.min(category.usage_percentage, 100)"
                aria-valuemin="0"
                aria-valuemax="100"
              >
                <span
                  :class="{ 'budget-usage-over': category.usage_percentage > 100 }"
                  :style="{
                    width: `${Math.min(category.usage_percentage, 100)}%`,
                    backgroundColor: category.usage_percentage > 100 ? undefined : colorOf(category.category_id),
                  }"
                ></span>
              </div>
            </li>
          </ul>

          <div v-else class="category-empty-state category-empty-compact">
            Belum ada transaksi pengeluaran pada periode ini.
          </div>

          <button type="button" class="category-manage-budget-link" @click="goToBudgets">
            Kelola Anggaran
            <ArrowUpRight :size="15" />
          </button>
        </template>
      </article>
    </div>

    <div class="category-columns category-columns-bottom">
      <!-- Kategori Pemasukan Terbesar -->
      <article class="analysis-panel largest-income-panel">
        <div class="analysis-panel-heading k-heading">
          <h3>Kategori Pemasukan Terbesar</h3>
          <em v-if="incomeRows.length" class="k-badge">
            Total +{{ formatRupiah(categoryIncomeBreakdown.total_amount) }}
          </em>
        </div>

        <template v-if="incomeRows.length">
          <ul class="income-list">
            <li v-for="item in incomeRows" :key="item.category_id ?? item.name">
              <span class="k-icon">
                <component :is="iconOf(item.name)" :size="16" />
              </span>

              <div class="budget-info">
                <strong>{{ item.name }}</strong>
                <small v-if="item.transaction_count !== undefined">{{ item.transaction_count }} transaksi masuk</small>
              </div>

              <div class="budget-figures">
                <strong class="income-amount">+{{ formatRupiah(item.amount) }}</strong>
                <small>{{ formatPercentage(item.percentage) }}% dari total</small>
              </div>
            </li>
          </ul>

          <div class="income-net">
            <span>Sisa Arus Kas Bersih:</span>
            <strong :class="{ 'budget-over-text': categoryNetCashFlow < 0 }">
              {{ formatSignedRupiah(categoryNetCashFlow) }}
            </strong>
          </div>
        </template>

        <div v-else class="category-empty-state category-empty-compact">
          Belum ada pemasukan pada periode ini.
        </div>
      </article>

      <!-- Insight Kategori -->
      <article class="analysis-insight category-insight">
        <CheckCircle2 :size="20" class="category-insight-icon" />

        <div>
          <h3>Insight Kategori Keuangan</h3>

          <p v-if="categoryInsight.message">{{ categoryInsight.message }}</p>

          <template v-else-if="categoryInsight.top">
            <p>
              Pengeluaran untuk kategori <strong>{{ categoryInsight.top.name }}</strong>
              merupakan porsi terbesar periode ini
              (<strong>{{ formatPercentage(categoryInsight.top.share) }}%</strong>).
              <template v-if="categoryInsight.fullest">
                Sementara itu, anggaran kategori <strong>{{ categoryInsight.fullest.name }}</strong>
                telah mencapai
                <strong>{{ formatPercentage(categoryInsight.fullest.usage_percentage) }}%</strong>
                dari batas alokasi.
              </template>
            </p>
            <p>
              Mengurangi 10% pengeluaran {{ categoryInsight.top.name }} dapat menghemat sekitar
              <strong>{{ formatRupiah(categoryInsight.saving) }}</strong> per periode.
            </p>
          </template>

          <p v-else>Belum ada cukup data untuk membuat insight.</p>
        </div>
      </article>
    </div>

  </template>
</template>

      <div v-if="toastMessage" class="analysis-toast" role="status">
        {{ toastMessage }}
      </div>
    </main>
  </div>
</template>

<style scoped>
.analysis-main {
  min-width: 0;
}

/* =========================================
   HEADER HALAMAN
========================================= */

.analysis-page-header {
  margin-bottom: 22px;
}

.analysis-page-header h1 {
  margin: 0 0 15px;
  color: #183c35;
  font-size: 20px;
  font-weight: 700;
}

.analysis-tab-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 15px;
}

.analysis-tabs {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  width: fit-content;
  padding: 4px;
  border: 1px solid #e8eef2;
  border-radius: 999px;
  background: #f1f5f9;
}

.analysis-tab {
  padding: 6px 16px;
  border: 1px solid transparent;
  border-radius: 999px;
  background: transparent;
  color: #64748b;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.2s, color 0.2s, border-color 0.2s;
}

.analysis-tab-active {
  border-color: #2bbf8a;
  background: #fff;
  color: #183c35;
  box-shadow: 0 1px 4px rgb(20 45 42 / 8%);
}

.analysis-period-label {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: #94a3b8;
  font-size: 11px;
  white-space: nowrap;
}

.analysis-period-label::before {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: #cbd5e1;
  content: '';
}

/* =========================================
   TAB RINGKASAN
========================================= */

.analysis-dashboard-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr);
  gap: 18px;
  align-items: stretch;
}

.analysis-summary-card {
  min-width: 0;
  min-height: 170px;
  padding: 20px;
  border: 1px solid #e8efec;
  border-radius: 13px;
  background: #fff;
}

.analysis-summary-card h3 {
  margin: 24px 0 12px;
  overflow-wrap: anywhere;
  color: #183c35;
  font-size: 25px;
  font-weight: 700;
}

.analysis-card-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  color: #80918a;
  font-size: 12px;
  font-weight: 600;
}

.analysis-card-icon {
  display: grid;
  width: 34px;
  height: 34px;
  flex: 0 0 34px;
  place-items: center;
  border-radius: 10px;
}

.tone-rose {
  background: #fff0f1;
  color: #ee7182;
}

.analysis-comparison {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  color: #98a49f;
  font-size: 10px;
}

.comparison-value {
  font-weight: 700;
}

.comparison-up {
  color: #e87979;
}

.comparison-down {
  color: #079c8d;
}

.analysis-panel {
  min-width: 0;
  padding: 19px;
  border: 1px solid #e8efec;
  border-radius: 13px;
  background: #fff;
}

.analysis-panel-heading h3 {
  margin: 0;
  color: #24463e;
  font-size: 14px;
  font-weight: 700;
}

.analysis-panel-heading p {
  margin: 5px 0 0;
  color: #98a49f;
  font-size: 11px;
}

.category-chart-layout {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 20px;
  padding-top: 20px;
}

.category-chart-container {
  position: relative;
  width: 170px;
  height: 170px;
  flex: 0 0 170px;
}

.category-legend {
  display: grid;
  flex: 1;
  min-width: 0;
  gap: 12px;
}

.category-legend-item {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  color: #72847c;
  font-size: 11px;
}

.legend-dot {
  display: inline-block;
  width: 9px;
  height: 9px;
  flex: 0 0 9px;
  border-radius: 50%;
}

.legend-name {
  flex: 1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.category-legend-item strong {
  color: #39594f;
  font-size: 11px;
}

.monthly-chart-container {
  position: relative;
  height: 280px;
  margin-top: 24px;
}

.chart-legend {
  display: flex;
  flex-wrap: wrap;
  gap: 18px;
  margin-top: 15px;
  color: #82928c;
  font-size: 11px;
}

.chart-legend span {
  display: inline-flex;
  align-items: center;
  gap: 7px;
}

.income-dot {
  background: #079c8d;
}

/* Disamakan dengan warna batang Pengeluaran di grafik (#45a7f4). */
.expense-dot {
  background: #45a7f4;
}

.empty-chart {
  display: grid;
  min-height: 190px;
  place-items: center;
  color: #9aa7a1;
  font-size: 12px;
  text-align: center;
}

/* =========================================
   INSIGHT
========================================= */

.analysis-insight {
  display: flex;
  align-items: flex-start;
  gap: 13px;
  min-width: 0;
  min-height: 150px;
  padding: 20px;
  border: 1px solid #dcefe9;
  border-radius: 13px;
  background: #f0faf6;
}

.insight-icon {
  display: grid;
  width: 36px;
  height: 36px;
  flex: 0 0 36px;
  place-items: center;
  border-radius: 10px;
  background: #dff4ec;
  color: #079c8d;
}

.analysis-insight h3 {
  margin: 0;
  color: #286052;
  font-size: 13px;
  font-weight: 700;
}

.analysis-insight p {
  margin: 6px 0 0;
  color: #648078;
  font-size: 12px;
  line-height: 1.7;
}

/* =========================================
   STATE: LOADING, ERROR, TOAST
========================================= */

.analysis-message {
  display: flex;
  min-height: 220px;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: #82938c;
  font-size: 13px;
}

.loading-icon {
  animation: analysis-spin 1s linear infinite;
}

.analysis-error {
  flex-direction: column;
}

.analysis-error button {
  padding: 8px 14px;
  border: 0;
  border-radius: 7px;
  background: #079c8d;
  color: #fff;
  cursor: pointer;
}

.analysis-toast {
  position: fixed;
  right: 25px;
  bottom: 25px;
  z-index: 100;
  max-width: min(360px, calc(100vw - 40px));
  padding: 12px 17px;
  border-radius: 9px;
  background: #173b35;
  color: #fff;
  font-size: 12px;
  box-shadow: 0 8px 25px rgb(20 45 42 / 15%);
}

@keyframes analysis-spin {
  to {
    transform: rotate(360deg);
  }
}

/* =========================================
   TAB TREN
========================================= */

.trend-metrics {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 15px;
}

.trend-metric-card {
  display: flex;
  flex-direction: column;
  min-width: 0;
  min-height: 112px;
  padding: 16px 18px;
  border: 1px solid #eef2f6;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 2px 10px rgb(15 61 58 / 4%);
}

.trend-metric-card .analysis-card-top {
  color: #94a3b8;
  font-size: 10px;
  letter-spacing: 0.4px;
  text-transform: uppercase;
}

.trend-metric-card h3 {
  margin: 10px 0 6px;
  overflow-wrap: anywhere;
  color: #0f2e2a;
  font-size: 22px;
  font-weight: 700;
  line-height: 1.25;
  letter-spacing: -0.4px;
}

.trend-unit {
  color: #94a3b8;
  font-size: 11px;
  font-weight: 500;
  letter-spacing: 0;
}

.trend-metric-card h3.trend-negative {
  color: #e87979;
}

.trend-metric-card h3.trend-positive {
  color: #1ba672;
}

.trend-metric-note {
  margin: 0;
  color: #94a3b8;
  font-size: 10px;
  line-height: 1.6;
}

.trend-metric-meta {
  margin: 3px 0 0;
  color: #a8b3c0;
  font-size: 10px;
  line-height: 1.5;
}

.trend-chart-panel {
  margin-bottom: 15px;
  padding: 18px 20px 14px;
  border-color: #eef2f6;
  border-radius: 14px;
  box-shadow: 0 2px 10px rgb(15 61 58 / 4%);
}

.trend-chart-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
}

.trend-chart-heading h3 {
  color: #0f2e2a;
}

.trend-chart-heading p {
  margin-top: 4px;
}

.trend-chart-legend {
  align-items: center;
  gap: 14px;
  margin: 0;
}

.trend-income-dot {
  background: #2bbf8a;
}

.trend-expense-dot {
  background: #2b9af3;
}

.trend-chart-container {
  position: relative;
  width: 100%;
  min-width: 0;
  height: 240px;
  margin-top: 14px;
}

.trends-lower {
  display: grid;
  grid-template-columns: minmax(0, 1.35fr) minmax(0, 0.95fr);
  align-items: start;
  gap: 15px;
}

.trends-lower > .analysis-panel {
  padding: 18px 20px;
  border-color: #eef2f6;
  border-radius: 14px;
  box-shadow: 0 2px 10px rgb(15 61 58 / 4%);
}

.weekly-pattern-list {
  display: flex;
  flex-direction: column;
  gap: 13px;
  margin-top: 16px;
}

.weekly-row {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.weekly-row-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.weekly-day {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: #475569;
  font-size: 10.5px;
  font-weight: 500;
}

.weekly-badge {
  padding: 1px 6px;
  border-radius: 4px;
  background: #fee2e2;
  color: #e5484d;
  font-size: 8.5px;
  font-style: normal;
  font-weight: 600;
}

.weekly-bar-track {
  display: block;
  height: 6px;
  overflow: hidden;
  border-radius: 6px;
  background: #edf3f0;
}

.weekly-bar-fill {
  display: block;
  height: 100%;
  border-radius: 6px;
  background: #2bd48f;
  transition: width 0.3s ease;
}

.weekly-bar-peak {
  background: #0f5f57;
}

.weekly-amount {
  color: #0f2e2a;
  font-size: 10px;
  font-weight: 700;
  text-align: right;
  white-space: nowrap;
}

.weekly-amount small {
  color: #94a3b8;
  font-size: 9px;
  font-weight: 500;
}

.trend-insight {
  align-self: start;
  min-height: 0;
  padding: 18px;
  border-color: #d7efe6;
  background: #eefaf4;
}

/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 1100px) {
  .trend-metrics {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .trends-lower {
    grid-template-columns: minmax(0, 1fr);
  }

  .trend-insight {
    align-self: stretch;
  }
}

@media (max-width: 1000px) {
  .analysis-dashboard-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .category-chart-layout {
    flex-direction: column;
  }

  .category-legend {
    width: 100%;
    max-width: 260px;
  }
}

@media (max-width: 700px) {
  .analysis-page-header {
    margin-bottom: 18px;
  }

  .analysis-page-header h1 {
    font-size: 19px;
  }

  .analysis-tab-row {
    align-items: flex-start;
    flex-direction: column;
    gap: 11px;
  }

  .analysis-tabs {
    width: 100%;
  }

  /* Target sentuh minimal ±40px di layar kecil. */
  .analysis-tab {
    flex: 1;
    min-height: 36px;
    padding: 6px 9px;
  }

  .analysis-period-label {
    font-size: 10px;
    white-space: normal;
  }

  .analysis-dashboard-grid {
    grid-template-columns: minmax(0, 1fr);
    gap: 14px;
  }

  .analysis-summary-card {
    min-height: 145px;
    padding: 15px;
  }

  .analysis-summary-card h3 {
    margin: 18px 0 10px;
    font-size: 22px;
  }

  .analysis-panel {
    padding: 15px;
  }

  .category-chart-container {
    width: 150px;
    height: 150px;
    flex-basis: 150px;
  }

  .monthly-chart-container {
    height: 230px;
  }

  .analysis-insight {
    min-height: 0;
    padding: 16px;
  }

  .trend-metrics {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
  }

  .trend-metric-card {
    min-height: 105px;
    padding: 15px;
  }

  .trend-metric-card h3 {
    font-size: 21px;
  }

  .trend-chart-panel {
    padding: 15px;
  }

  .trend-chart-heading {
    flex-direction: column;
  }

  .trend-chart-legend {
    flex-wrap: wrap;
  }

  .trend-chart-container {
    height: 210px;
    margin-top: 12px;
  }

  .trends-lower {
    gap: 12px;
  }

  .trends-lower > .analysis-panel {
    padding: 15px;
  }

  .trend-insight {
    padding: 15px;
  }

  .analysis-toast {
    right: 15px;
    bottom: 15px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .loading-icon {
    animation: none;
  }

  .analysis-tab,
  .weekly-bar-fill {
    transition: none;
  }
}

/* =========================================
   TAB KATEGORI
========================================= */

.analysis-tab-row {
  flex-wrap: wrap;
}

.analysis-period-label {
  padding: 7px 12px;
  border: 1px solid #e8efec;
  border-radius: 999px;
  background: #fff;
  color: #64776f;
}

.analysis-header-tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 9px;
}

.category-period-tabs {
  display: flex;
  gap: 3px;
  padding: 3px;
  border-radius: 999px;
  background: #f1f5f3;
}

.category-period-tabs button {
  min-height: 28px;
  padding: 0 12px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #6b7f76;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
}

.category-period-tabs button.category-period-active {
  background: #fff;
  color: #183c35;
  box-shadow: 0 1px 4px rgb(20 45 42 / 10%);
}

.category-period-tabs button:disabled,
.category-refresh-button:disabled {
  cursor: wait;
  opacity: 0.6;
}

.category-refresh-button {
  display: grid;
  width: 34px;
  height: 34px;
  place-items: center;
  border: 1px solid #e4ece8;
  border-radius: 50%;
  background: #fff;
  color: #61776e;
  cursor: pointer;
}

/* Statistik kategori */

.category-metrics {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 15px;
}

.category-metric-card {
  min-width: 0;
  padding: 16px 18px;
  border: 1px solid #e8efec;
  border-radius: 13px;
  background: #fff;
}

.category-metric-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px;
  color: #87958f;
  font-size: 10px;
  font-weight: 600;
  letter-spacing: 0.4px;
  text-transform: uppercase;
}

.category-metric-card h3 {
  margin: 16px 0 6px;
  overflow-wrap: anywhere;
  color: #0f2e2a;
  font-size: 20px;
  font-weight: 700;
}

.category-metric-card p {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  color: #71857c;
  font-size: 11px;
  line-height: 1.6;
}

.category-metric-card .category-unavailable {
  font-size: 17px;
  color: #87958f;
}

.k-badge {
  flex: 0 0 auto;
  padding: 3px 9px;
  border-radius: 999px;
  background: #e7f8f0;
  color: #067a55;
  font-size: 10px;
  font-style: normal;
  font-weight: 600;
  letter-spacing: 0;
  text-transform: none;
}

.k-badge-blue {
  background: #eaf5ff;
  color: #0369a1;
}

.k-badge-gray {
  background: #f1f5f9;
  color: #475569;
}

/* Tata letak dua kolom */

.category-columns {
  display: grid;
  grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.2fr);
  gap: 15px;
  margin-bottom: 15px;
}

.category-columns-bottom {
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  align-items: start;
}

.k-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
}

/* Distribusi pengeluaran */

.category-analysis-panel {
  display: flex;
  flex-direction: column;
}

.category-analysis-chart {
  position: relative;
  width: 200px;
  height: 200px;
  margin: auto;
}

.category-analysis-chart canvas {
  position: relative;
  z-index: 1;
}

.donut-center {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  text-align: center;
  pointer-events: none;
}

.donut-center small {
  max-width: 90px;
  color: #94a3b8;
  font-size: 9px;
  font-weight: 600;
}

.donut-center strong {
  color: #0f2e2a;
  font-size: 14px;
}

.donut-center span {
  color: #067a55;
  font-size: 10px;
}

.category-analysis-chart {
  margin-top: 24px;
  margin-bottom: 24px;
}

.category-analysis-legend {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px 18px;
}

.category-analysis-legend-row {
  display: flex;
  align-items: center;
  min-width: 0;
  gap: 8px;
  color: #64776f;
  font-size: 11px;
}

.category-analysis-name {
  flex: 1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.category-analysis-legend-row strong {
  color: #39594f;
}

/* Rincian anggaran */

.budget-sort {
  min-height: 30px;
  border: 0;
  background: transparent;
  color: #067a6e;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
}

.budget-list,
.income-list {
  margin: 16px 0 0;
  padding: 0;
  list-style: none;
}

.budget-list {
  display: grid;
  gap: 18px;
}

.budget-row,
.income-list li {
  display: flex;
  align-items: center;
  gap: 11px;
}

.k-icon {
  display: grid;
  width: 32px;
  height: 32px;
  flex: 0 0 32px;
  place-items: center;
  border-radius: 9px;
  background: #f1f6f5;
  color: #079c8d;
}

.budget-info,
.budget-figures {
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
  font-size: 11px;
}

.budget-info {
  flex: 1;
  overflow-wrap: anywhere;
}

.budget-figures {
  align-items: flex-end;
  text-align: right;
}

.budget-info strong,
.budget-figures strong {
  color: #24463e;
}

.budget-info small,
.budget-figures small {
  color: #7f918a;
  font-size: 10px;
}

.budget-usage-track {
  height: 6px;
  margin-top: 9px;
  overflow: hidden;
  border-radius: 10px;
  background: #edf3f0;
}

.budget-usage-track span {
  display: block;
  height: 100%;
  border-radius: inherit;
}

.budget-usage-track span.budget-usage-over,
.budget-usage-over {
  background: #e5484d;
}

.budget-figures small.budget-over-text,
.income-net strong.budget-over-text {
  color: #d92d35 !important;
}

.category-budget-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 35px 20px;
  text-align: center;
}

.category-budget-empty-icon {
  display: grid;
  width: 52px;
  height: 52px;
  place-items: center;
  border-radius: 50%;
  background: #e8f7f2;
  color: #079c8d;
}

.category-budget-empty h4 {
  margin: 15px 0 5px;
  color: #24463e;
  font-size: 14px;
}

.category-budget-empty p {
  max-width: 390px;
  margin: 0;
  color: #7f918a;
  font-size: 11px;
  line-height: 1.7;
}

.category-create-budget-button {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  margin-top: 17px;
  padding: 9px 15px;
  border: 0;
  border-radius: 8px;
  background: #079c8d;
  color: #fff;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
}

.category-create-budget-button:hover {
  background: #078778;
}

.category-create-budget-button span {
  font-size: 17px;
  line-height: 1;
}

.category-period-notice {
  margin: 15px 0 0;
  padding: 10px 12px;
  border: 1px solid #f1e6c9;
  border-radius: 8px;
  background: #fffbef;
  color: #80602a;
  font-size: 11px;
}

.category-manage-budget-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  margin-top: 12px;
  padding: 0;
  border: 0;
  background: transparent;
  color: #067a6e;
  font-size: 11px;
  font-weight: 600;
  cursor: pointer;
}

.category-empty-state {
  display: grid;
  min-height: 140px;
  place-items: center;
  color: #7f918a;
  font-size: 11px;
  text-align: center;
}

.category-empty-compact {
  min-height: 85px;
}

/* Pemasukan dan insight */

.income-list {
  display: grid;
  gap: 8px;
}

.income-list li {
  padding: 9px 10px;
  border-radius: 10px;
  background: #f8faf9;
}

.budget-figures .income-amount {
  color: #067a55;
}

.income-net {
  display: flex;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 14px;
  padding-top: 12px;
  border-top: 1px solid #eef2f0;
  color: #64776f;
  font-size: 11px;
}

.income-net strong {
  color: #0f2e2a;
  font-size: 13px;
}

.category-insight {
  min-height: 0;
}

.category-insight-icon {
  flex: 0 0 20px;
  color: #079c8d;
}

.category-insight p + p {
  margin-top: 12px;
}

/* =========================================
   PWA & MOBILE
========================================= */

.offline-banner {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 15px;
  padding: 10px 12px;
  border-radius: 8px;
  background: #fff7e6;
  color: #80602a;
  font-size: 12px;
}

/* Area aman untuk HP berponi saat dipasang sebagai PWA. */
.analysis-main {
  overscroll-behavior-y: contain;
}

.analysis-toast {
  bottom: calc(25px + env(safe-area-inset-bottom, 0px));
}

button,
select {
  touch-action: manipulation;
  -webkit-tap-highlight-color: transparent;
}

button:focus-visible,
select:focus-visible {
  outline: 2px solid #079c8d;
  outline-offset: 2px;
}

@media (max-width: 1100px) {
  .category-columns,
  .category-columns-bottom {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 1000px) {
  .category-metrics {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 700px) {
  .analysis-header-tools {
    width: 100%;
    justify-content: flex-start;
  }

  .category-period-tabs {
    flex: 1;
  }

  .category-period-tabs button {
    flex: 1;
    min-height: 40px;
    padding: 0 6px;
  }

  .category-refresh-button {
    width: 44px;
    height: 44px;
  }

  .analysis-tab,
  .budget-sort {
    min-height: 40px;
  }

  .category-metrics {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
  }

  .category-metric-card {
    padding: 15px;
  }

  .category-budget-empty {
    padding: 28px 15px;
  }

  .analysis-toast {
    right: 15px;
    bottom: calc(15px + env(safe-area-inset-bottom, 0px));
  }

  /* 16px mencegah iOS memperbesar layar saat input difokuskan. */
  .search-box input {
    font-size: 16px;
  }
}

@media (max-width: 480px) {
  .category-analysis-legend {
    grid-template-columns: minmax(0, 1fr);
  }

  /* Angka turun ke baris sendiri agar nama kategori tidak terjepit. */
  .budget-row {
    flex-wrap: wrap;
  }

  .budget-row .budget-figures {
    flex-basis: 100%;
    flex-direction: row;
    justify-content: space-between;
    gap: 8px;
  }
}
</style>