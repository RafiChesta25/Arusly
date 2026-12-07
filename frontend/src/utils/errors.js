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
