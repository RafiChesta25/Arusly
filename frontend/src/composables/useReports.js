import { computed, ref } from 'vue'

import {
  getReportCategories,
  getReportExpenseCategories,
  getReportMonthly,
  getReportSummary,
  getReportTrends,
  getReportYearly,
} from '../api/reports'

const pad = (value) => String(value).padStart(2, '0')

const jakartaDateFormatter = new Intl.DateTimeFormat('en-CA', {
  timeZone: 'Asia/Jakarta',
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
})

function toIsoDate(date) {
  return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`
}

function todayIsoDate() {
  return jakartaDateFormatter.format(new Date())
}

function currentMonthStart() {
  return `${todayIsoDate().slice(0, 7)}-01`
}

function previousMonthRange() {
  const [year, month] = todayIsoDate().split('-').map(Number)
  const start = new Date(Date.UTC(year, month - 2, 1))
  const end = new Date(Date.UTC(year, month - 1, 0))

  return {
    start_date: toIsoDate(start),
    end_date: toIsoDate(end),
  }
}

const fullDateFormatter = new Intl.DateTimeFormat('id-ID', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
})

function formatDate(value) {
  if (!value) return ''

  const date = new Date(`${value}T00:00:00`)

  return Number.isNaN(date.getTime()) ? value : fullDateFormatter.format(date)
}

function safeErrorMessage(error) {
  const status = error.response?.status
  const message = error.response?.data?.message

  if (status >= 400 && status < 500 && typeof message === 'string' && message.length <= 160) {
    return message
  }

  return 'Laporan belum berhasil dimuat. Periksa koneksi lalu coba lagi.'
}

export function useReports({ onError = () => {} } = {}) {
  const periodMode = ref('current')
  const customStart = ref(currentMonthStart())
  const customEnd = ref(todayIsoDate())

  const summary = ref(null)
  const trends = ref(null)
  const expenseCategories = ref(null)
  const monthly = ref(null)
  const categories = ref(null)
  const yearly = ref(null)

  const isLoading = ref(true)
  const hasError = ref(false)
  const errorText = ref('')

  // Respons request lama tidak boleh menimpa filter yang lebih baru.
  let requestId = 0

  // Label dihitung dari filter aktif, bukan dari respons terakhir, agar header
  // tidak menampilkan periode lama saat pemuatan gagal atau masih berjalan.
  const periodLabel = computed(() => {
    if (periodMode.value === 'previous') {
      const { start_date: start, end_date: end } = previousMonthRange()

      return `${formatDate(start)} – ${formatDate(end)}`
    }

    if (periodMode.value === 'custom') {
      return `${formatDate(customStart.value)} – ${formatDate(customEnd.value)}`
    }

    return `${formatDate(currentMonthStart())} – ${formatDate(todayIsoDate())}`
  })

  const summaryData = computed(() => summary.value?.summary ?? null)
  const trendSeries = computed(() => trends.value?.series ?? [])
  const trendInterval = computed(() => trends.value?.interval ?? 'day')
  const expenseCategoryList = computed(() => expenseCategories.value?.categories ?? [])
  const expenseTotal = computed(() => expenseCategories.value?.total_amount ?? '0')
  const monthlyRows = computed(() => monthly.value?.months ?? [])
  const categoryRows = computed(() => categories.value?.categories ?? [])
  const categoryTotals = computed(() => categories.value?.totals ?? { income: '0', expense: '0' })
  const yearlyRows = computed(() => yearly.value?.years ?? [])

  function buildFilters() {
    if (periodMode.value === 'previous') {
      return previousMonthRange()
    }

    if (periodMode.value === 'custom') {
      if (!customStart.value || !customEnd.value) return null
      if (customStart.value > customEnd.value) return null

      return {
        start_date: customStart.value,
        end_date: customEnd.value,
      }
    }

    // Bulan berjalan memakai default backend agar perbandingan periode berjalan
    // tetap memakai rentang tanggal yang sama pada bulan sebelumnya.
    return {}
  }

  async function loadReports() {
    const filters = buildFilters()

    if (filters === null) {
      hasError.value = true
      errorText.value = 'Tanggal awal dan akhir wajib diisi, dan tanggal akhir tidak boleh sebelum tanggal awal.'
      return false
    }

    const currentRequestId = ++requestId

    isLoading.value = true
    hasError.value = false
    errorText.value = ''

    try {
      const [summaryData, trendsData, expenseData, monthlyData, categoryData, yearlyData] = await Promise.all([
        getReportSummary(filters),
        getReportTrends(filters),
        getReportExpenseCategories(filters),
        getReportMonthly(filters),
        getReportCategories(filters),
        getReportYearly(filters),
      ])

      if (currentRequestId !== requestId) return false

      summary.value = summaryData
      trends.value = trendsData
      expenseCategories.value = expenseData
      monthly.value = monthlyData
      categories.value = categoryData
      yearly.value = yearlyData

      return true
    } catch (error) {
      if (currentRequestId !== requestId) return false

      hasError.value = true
      errorText.value = safeErrorMessage(error)

      // 401 sudah ditangani interceptor Axios global.
      if (error.response?.status !== 401) {
        onError(errorText.value)
      }

      return false
    } finally {
      if (currentRequestId === requestId) {
        isLoading.value = false
      }
    }
  }

  function setPeriod(mode) {
    if (!['current', 'previous', 'custom'].includes(mode)) return

    if (periodMode.value === mode) {
      if (mode !== 'custom') loadReports()
      return
    }

    periodMode.value = mode

    // Rentang kustom dimuat setelah pengguna menekan Terapkan.
    if (mode !== 'custom') loadReports()
  }

  function applyCustomRange(startDate, endDate) {
    if (!startDate || !endDate || startDate > endDate) {
      hasError.value = true
      errorText.value = 'Tanggal awal dan akhir wajib diisi, dan tanggal akhir tidak boleh sebelum tanggal awal.'
      return
    }

    customStart.value = startDate
    customEnd.value = endDate
    periodMode.value = 'custom'

    loadReports()
  }

  return {
    periodMode,
    customStart,
    customEnd,
    periodLabel,
    summary,
    summaryData,
    trends,
    trendSeries,
    trendInterval,
    expenseCategories,
    expenseCategoryList,
    expenseTotal,
    monthly,
    monthlyRows,
    categories,
    categoryRows,
    categoryTotals,
    yearly,
    yearlyRows,
    isLoading,
    hasError,
    errorText,
    loadReports,
    setPeriod,
    applyCustomRange,
  }
}
