/**
 * Mengubah nilai nominal menjadi digit murni tanpa pemisah.
 * Batas default 13 digit mengikuti batas nominal Rp1 triliun di Arusly.
 */
export function getRupiahDigits(value, maxDigits = 13) {
  return String(value ?? '')
    .replace(/\D/g, '')
    .slice(0, maxDigits)
}

/**
 * Menampilkan nominal dengan titik sebagai pemisah ribuan.
 * Nilai yang diterima dapat berupa digit murni atau teks input berformat.
 */
export function formatRupiahInput(value, maxDigits = 13) {
  const digits = getRupiahDigits(value, maxDigits)
  return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.')
}

/**
 * Memformat input saat pengguna mengetik atau melakukan paste, sekaligus
 * menjaga posisi kursor berdasarkan jumlah digit sebelum kursor.
 * Mengembalikan nilai digit murni untuk disimpan ke state.
 */
export function formatRupiahInputEvent(event, { maxDigits = 13 } = {}) {
  const input = event?.target
  if (!input) return ''

  const originalValue = String(input.value ?? '')
  const caret = Number.isInteger(input.selectionStart)
    ? input.selectionStart
    : originalValue.length
  const digitsBeforeCaret = getRupiahDigits(
    originalValue.slice(0, caret),
    Number.MAX_SAFE_INTEGER,
  ).length

  const digits = getRupiahDigits(originalValue, maxDigits)
  const formatted = formatRupiahInput(digits, maxDigits)
  input.value = formatted

  let nextCaret = 0
  let seenDigits = 0

  if (digitsBeforeCaret > 0) {
    for (let index = 0; index < formatted.length; index += 1) {
      if (/\d/.test(formatted[index])) seenDigits += 1
      nextCaret = index + 1
      if (seenDigits >= Math.min(digitsBeforeCaret, digits.length)) break
    }
  }

  try {
    input.setSelectionRange?.(nextCaret, nextCaret)
  } catch {
    // Sebagian jenis input/browser tidak mendukung pengaturan posisi kursor.
  }

  return digits
}

/**
 * Memvalidasi nominal digit murni atau format Indonesia (1.500.000),
 * kemudian mengembalikannya sebagai digit murni untuk API.
 * Mengembalikan null jika format input tidak valid atau kosong.
 */
export function parseRupiahInput(value) {
  const input = String(value ?? '').trim()

  if (!input) return null

  const isValid = /^\d+$/.test(input)
    || /^\d{1,3}(?:\.\d{3})+$/.test(input)

  if (!isValid) return null

  return input.replace(/\./g, '')
}
