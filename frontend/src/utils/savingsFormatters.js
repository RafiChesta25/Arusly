export function toBigInt(value) {
  try {
    return BigInt(String(value ?? 0).split('.')[0] || '0')
  } catch {
    return 0n
  }
}

export function formatRupiah(value) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(toBigInt(value))
}

export function formatPercentage(value) {
  return new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 2,
  }).format(Number(value) || 0)
}

export function formatDeadline(value) {
  if (!value) return 'Tanpa tenggat waktu'

  const date = new Date(`${value}T00:00:00`)
  if (Number.isNaN(date.getTime())) return 'Tanggal tidak tersedia'

  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date)
}

export function deadlineStatus(value) {
  if (!value) return 'Tanpa tenggat'

  const deadline = new Date(`${value}T00:00:00`)
  const today = new Date()
  today.setHours(0, 0, 0, 0)

  if (Number.isNaN(deadline.getTime())) return 'Tanggal tidak valid'

  const days = Math.ceil((deadline.getTime() - today.getTime()) / 86400000)
  if (days < 0) return 'Tenggat terlewat'
  if (days === 0) return 'Tenggat hari ini'
  if (days === 1) return '1 hari lagi'
  return `${days} hari lagi`
}

export function progressWidth(value) {
  return `${Math.max(0, Math.min(Number(value) || 0, 100))}%`
}

// Format "Tersisa x bulan lagi" seperti pada desain.
export function timeLeftLabel(value) {
  const status = deadlineStatus(value)
  const match = status.match(/^(\d+) hari lagi$/)
  if (!match) return status

  const days = Number(match[1])
  return days >= 30
    ? `Tersisa ${Math.floor(days / 30)} bulan lagi`
    : `Tersisa ${days} hari lagi`
}

export function hasGoalBalance(goal) {
  return toBigInt(goal?.accumulated_amount) > 0n
}

export function getJakartaDate() {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date())

  const values = Object.fromEntries(parts.map(({ type, value }) => [type, value]))
  return `${values.year}-${values.month}-${values.day}`
}

export function createIdempotencyKey() {
  const cryptoApi = globalThis.crypto

  if (typeof cryptoApi?.randomUUID === 'function') {
    return cryptoApi.randomUUID()
  }

  if (typeof cryptoApi?.getRandomValues !== 'function') {
    throw new Error('Browser tidak menyediakan generator kunci transaksi yang aman.')
  }

  const bytes = new Uint8Array(16)
  cryptoApi.getRandomValues(bytes)
  bytes[6] = (bytes[6] & 0x0f) | 0x40
  bytes[8] = (bytes[8] & 0x3f) | 0x80

  const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0'))
  return [
    hex.slice(0, 4).join(''),
    hex.slice(4, 6).join(''),
    hex.slice(6, 8).join(''),
    hex.slice(8, 10).join(''),
    hex.slice(10, 16).join(''),
  ].join('-')
}

export function statusLabel(status) {
  return {
    active: 'Aktif',
    paused: 'Dijeda',
    archived: 'Diarsipkan',
  }[status] ?? 'Tidak diketahui'
}

export function errorMessage(error, fallback) {
  const status = error.response?.status
  const errors = error.response?.data?.errors

  if (status === 422 && errors && typeof errors === 'object') {
    const firstError = Object.values(errors).flat().find((item) => typeof item === 'string')
    if (firstError) return firstError
  }

  if (status === 404) return 'Target tabungan tidak ditemukan atau bukan milik akun ini.'
  if (!status) return 'Koneksi bermasalah. Periksa jaringan lalu coba lagi.'

  const message = error.response?.data?.message
  if (status >= 400 && status < 500 && typeof message === 'string' && message.length <= 160) {
    return message
  }

  return fallback
}
