/**
 * Formatter khusus halaman Anggaran.
 *
 * Modul ini sengaja hanya berisi fungsi murni agar dapat digunakan oleh
 * BudgetView, komponen tab, dan composable tanpa dependensi silang.
 */

const integerFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 0,
})

const percentageFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 2,
})

const compactMillionFormatter = new Intl.NumberFormat('id-ID', {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
})

const fullDateFormatter = new Intl.DateTimeFormat('id-ID', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  timeZone: 'UTC',
})

const monthYearFormatter = new Intl.DateTimeFormat('id-ID', {
  month: 'long',
  year: 'numeric',
  timeZone: 'UTC',
})

function toFiniteNumber(value) {
  if (typeof value === 'bigint') {
    const number = Number(value)
    return Number.isFinite(number) ? number : 0
  }

  const number = Number(value ?? 0)
  return Number.isFinite(number) ? number : 0
}

function parseIsoDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    return null
  }

  const date = new Date(`${value}T00:00:00.000Z`)
  return Number.isNaN(date.getTime()) ? null : date
}

function getJakartaDateParts(date = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date)

  return Object.fromEntries(
    parts.map(({ type, value }) => [type, value]),
  )
}

/** Format nominal utuh dengan gaya UI Arusly: Rp 1.500.000. */
export function formatRupiah(value) {
  return `Rp ${integerFormatter.format(toFiniteNumber(value))}`
}

/** Format perubahan nominal dengan tanda + atau - yang eksplisit. */
export function formatSignedRupiah(value) {
  const amount = toFiniteNumber(value)
  const formatted = integerFormatter.format(Math.abs(amount))

  if (amount < 0) return `-Rp ${formatted}`
  if (amount > 0) return `+Rp ${formatted}`
  return `Rp ${formatted}`
}

/** Format angka ringkas untuk label sumbu grafik. */
export function formatCompactAmount(value) {
  const amount = toFiniteNumber(value)
  const absoluteAmount = Math.abs(amount)
  const sign = amount < 0 ? '-' : ''

  if (absoluteAmount >= 1_000_000) {
    return `${sign}${compactMillionFormatter.format(absoluteAmount / 1_000_000)} jt`
  }

  if (absoluteAmount >= 1_000) {
    return `${sign}${percentageFormatter.format(absoluteAmount / 1_000)}rb`
  }

  return `${sign}${percentageFormatter.format(absoluteAmount)}`
}

/** Format persentase dengan koma desimal sesuai locale Indonesia. */
export function formatPercentage(value) {
  return percentageFormatter.format(toFiniteNumber(value))
}

/** Tanggal awal bulan berjalan berdasarkan zona waktu Asia/Jakarta. */
export function getCurrentMonthStart() {
  const { year, month } = getJakartaDateParts()
  return `${year}-${month}-01`
}

/** Tanggal akhir bulan berjalan berdasarkan zona waktu Asia/Jakarta. */
export function getCurrentMonthEnd() {
  const { year, month } = getJakartaDateParts()
  const lastDay = new Date(Date.UTC(Number(year), Number(month), 0)).getUTCDate()
  return `${year}-${month}-${String(lastDay).padStart(2, '0')}`
}

/**
 * Label periode untuk dropdown Anggaran.
 * Jika API sudah mengirim label, utamakan label tersebut. Jika tidak,
 * bentuk label dari rentang tanggal periode.
 */
export function groupLabel(group) {
  if (!group || typeof group !== 'object') return String(group ?? '')

  const explicitLabel = group.label ?? group.period_label ?? group.name
  if (typeof explicitLabel === 'string' && explicitLabel.trim()) {
    return explicitLabel.trim()
  }

  const startValue = group.period?.start_date ?? group.start_date
  const endValue = group.period?.end_date ?? group.end_date
  const startDate = parseIsoDate(startValue)
  const endDate = parseIsoDate(endValue)

  if (startDate && endDate) {
    const sameMonth = startDate.getUTCFullYear() === endDate.getUTCFullYear()
      && startDate.getUTCMonth() === endDate.getUTCMonth()

    const lastDayOfMonth = new Date(Date.UTC(
      startDate.getUTCFullYear(),
      startDate.getUTCMonth() + 1,
      0,
    )).getUTCDate()

    const isWholeMonth = sameMonth
      && startDate.getUTCDate() === 1
      && endDate.getUTCDate() === lastDayOfMonth

    if (isWholeMonth) return monthYearFormatter.format(startDate)

    if (startValue === endValue) return fullDateFormatter.format(startDate)

    return `${fullDateFormatter.format(startDate)} – ${fullDateFormatter.format(endDate)}`
  }

  // Fallback untuk period_key dengan format YYYY-MM.
  const periodKey = String(group.period_key ?? group.key ?? '')
  const monthMatch = periodKey.match(/^(\d{4})-(\d{2})$/)

  if (monthMatch) {
    const [, year, month] = monthMatch
    const date = new Date(Date.UTC(Number(year), Number(month) - 1, 1))
    if (!Number.isNaN(date.getTime())) return monthYearFormatter.format(date)
  }

  return periodKey || 'Periode tidak tersedia'
}

/** Pesan aman: tampilkan pesan server hanya untuk respons 4xx yang ringkas. */
export function safeErrorMessage(error, fallback = 'Terjadi kesalahan. Silakan coba lagi.') {
  const status = error?.response?.status
  const message = error?.response?.data?.message

  const isClientError = Number(status) >= 400 && Number(status) < 500

  return isClientError && typeof message === 'string' && message.length <= 160
    ? message
    : fallback
}
