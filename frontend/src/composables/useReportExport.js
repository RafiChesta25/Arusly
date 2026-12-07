import { computed, ref } from 'vue'

import { buildReportSnapshot, reportFileName } from '../utils/reportExportData'

function triggerDownload(blob, filename) {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')

  link.href = url
  link.download = filename
  link.rel = 'noopener'
  link.style.display = 'none'
  document.body.appendChild(link)
  link.click()
  link.remove()

  // Beri browser waktu memulai unduhan sebelum object URL dibersihkan.
  window.setTimeout(() => URL.revokeObjectURL(url), 1500)
}

export function useReportExport({
  summary,
  trends,
  expenseCategories,
  monthly,
  categories,
  yearly,
  isLoading,
  userName,
  onError = () => {},
  onSuccess = () => {},
}) {
  const isExporting = ref(false)
  const exportingFormat = ref(null)

  const canExport = computed(() => (
    !isLoading.value
    && Boolean(summary.value?.period?.start_date)
    && Boolean(summary.value?.period?.end_date)
    && [summary, trends, expenseCategories, monthly, categories, yearly].every((source) => Boolean(source.value))
  ))

  async function exportReport(format) {
    if (isExporting.value || !canExport.value) return false
    if (!['pdf', 'excel'].includes(format)) return false

    isExporting.value = true
    exportingFormat.value = format

    try {
      const snapshot = buildReportSnapshot({
        summary: summary.value,
        trends: trends.value,
        expenseCategories: expenseCategories.value,
        monthly: monthly.value,
        categories: categories.value,
        yearly: yearly.value,
        userName: userName.value,
      })

      let blob

      if (format === 'pdf') {
        const { createReportPdf } = await import('../utils/reportPdfExport')
        blob = await createReportPdf(snapshot)
      } else {
        const { createReportExcel } = await import('../utils/reportExcelExport')
        blob = await createReportExcel(snapshot)
      }

      triggerDownload(blob, reportFileName(snapshot, format === 'pdf' ? 'pdf' : 'xlsx'))
      onSuccess(`Laporan ${format === 'pdf' ? 'PDF' : 'Excel'} berhasil diunduh.`)

      return true
    } catch (error) {
      console.error('Report export failed', error)
      onError(`Gagal membuat file ${format === 'pdf' ? 'PDF' : 'Excel'}. Coba lagi.`)

      return false
    } finally {
      isExporting.value = false
      exportingFormat.value = null
    }
  }

  return {
    isExporting,
    exportingFormat,
    canExport,
    exportReport,
  }
}
