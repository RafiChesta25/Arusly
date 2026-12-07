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

export function clampPercentage(value) {
  return Math.max(0, Math.min(Number(value) || 0, 100))
}

export function progressWidth(value) {
  return `${clampPercentage(value)}%`
}

export function getInitials(name) {
  return name
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('') || 'A'
}
