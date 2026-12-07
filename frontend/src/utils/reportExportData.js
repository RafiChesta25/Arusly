import { formatPercentage, toBigInt } from './formatters'

const dateFormatter = new Intl.DateTimeFormat('id-ID', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  timeZone: 'Asia/Jakarta',
})

const monthFormatter = new Intl.DateTimeFormat('id-ID', {
  month: 'short',
  year: 'numeric',
  timeZone: 'Asia/Jakarta',
})

const dateTimeFormatter = new Intl.DateTimeFormat('id-ID', {
  dateStyle: 'long',
  timeStyle: 'short',
  timeZone: 'Asia/Jakarta',
})

const intervalLabels = {
  day: 'Harian',
  week: 'Mingguan',
  month: 'Bulanan',
}

const typeLabels = {
  income: 'Pemasukan',
  expense: 'Pengeluaran',
}

export function safeText(value) {
  return String(value ?? '')
    .replace(/[\u0000-\u001f\u007f]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
    .slice(0, 200)
}

// Cegah teks kategori dibaca Excel sebagai formula.
export function safeCellText(value) {
  const text = safeText(value)

  return /^[=+\-@]/.test(text) ? `'${text}` : text
}

export function formatReportDate(value) {
  if (!value) return '-'

  const date = new Date(`${value}T12:00:00+07:00`)

  return Number.isNaN(date.getTime()) ? safeText(value) : dateFormatter.format(date)
}

export function formatReportMonth(value) {
  if (!value) return '-'

  const date = new Date(`${value}-01T12:00:00+07:00`)

  return Number.isNaN(date.getTime()) ? safeText(value) : monthFormatter.format(date)
}

export function formatTrendPeriod(period, interval) {
  return interval === 'month' ? formatReportMonth(period) : formatReportDate(period)
}

export function formatReportDateTime(date = new Date()) {
  return dateTimeFormatter.format(date)
}

export function formatReportPercent(value) {
  if (value === null || value === undefined || !Number.isFinite(Number(value))) {
    return 'Belum ada data pembanding'
  }

  return `${formatPercentage(value)}%`
}

export function formatReportChangePercent(value) {
  if (value === null || value === undefined || !Number.isFinite(Number(value))) {
    return 'Belum ada data pembanding'
  }

  return `${Number(value) > 0 ? '+' : ''}${formatPercentage(value)}%`
}

export function reportIntervalLabel(interval) {
  return intervalLabels[interval] ?? 'Harian'
}

export function reportTypeLabel(type) {
  return typeLabels[type] ?? safeText(type)
}

// Excel hanya menerima number; nominal di luar batas aman tetap disimpan sebagai teks.
export function toExcelAmount(value) {
  const amount = toBigInt(value)

  if (amount > 9007199254740991n || amount < -9007199254740991n) {
    return String(amount)
  }

  return Number(amount)
}

export function buildSummaryMetrics(summary = {}) {
  const income = summary.total_income ?? {}
  const expense = summary.total_expense ?? {}
  const balance = summary.ending_balance ?? {}
  const count = summary.transaction_count ?? {}

  return [
    {
      label: 'Total Pemasukan',
      current: income.amount,
      previous: income.previous_amount,
      change: income.change_amount,
      percent: income.change_percent,
      isCount: false,
    },
    {
      label: 'Total Pengeluaran',
      current: expense.amount,
      previous: expense.previous_amount,
      change: expense.change_amount,
      percent: expense.change_percent,
      isCount: false,
    },
    {
      label: 'Saldo Akhir',
      current: balance.amount,
      previous: balance.previous_amount,
      change: balance.change_amount,
      percent: balance.change_percent,
      isCount: false,
    },
    {
      label: 'Jumlah Transaksi',
      current: count.count,
      previous: count.previous_count,
      change: count.change_count,
      percent: count.change_percent,
      isCount: true,
    },
  ]
}

export function buildReportSnapshot({
  summary,
  trends,
  expenseCategories,
  monthly,
  categories,
  yearly,
  userName,
  generatedAt = new Date(),
}) {
  const period = summary?.period ?? {}
  const snapshot = {
    userName: safeText(userName || 'Pengguna Arusly'),
    generatedAt,
    period,
    comparisonPeriod: summary?.comparison_period ?? {},
    summary: summary?.summary ?? {},
    interval: trends?.interval ?? 'day',
    series: trends?.series ?? [],
    expenseCategories: expenseCategories?.categories ?? [],
    monthly: monthly?.months ?? [],
    categories: categories?.categories ?? [],
    yearly: yearly?.years ?? [],
  }

  return snapshot
}

export function reportFileName(snapshot, extension) {
  const isoDate = /^\d{4}-\d{2}-\d{2}$/
  const start = isoDate.test(snapshot.period?.start_date) ? snapshot.period.start_date : 'periode'
  const end = isoDate.test(snapshot.period?.end_date) ? snapshot.period.end_date : 'periode'

  return `Arusly-Laporan-${start}-sd-${end}.${extension}`
}
