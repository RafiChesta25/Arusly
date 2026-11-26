
import api from './http'

/**
 * Mengambil data ringkasan analisis keuangan.
 *
 * @param {{ start_date?: string, end_date?: string }} filters
 */
export async function getAnalysisSummary(filters = {}) {
    const response = await api.get('/api/analysis/summary', {
        params: filters,
    })

    return response.data.data
}

/**
 * Mengambil data tren analisis keuangan.
 *
 * @param {{ start_date?: string, end_date?: string }} filters
 */
export async function getAnalysisTrends(filters = {}) {
    const response = await api.get('/api/analysis/trends', {
        params: filters,
    })

    return response.data.data
}

/**
 * Mengambil data analisis kategori keuangan.
 *
 * @param {{ start_date?: string, end_date?: string }} filters
 */
export async function getAnalysisCategories(filters = {}) {
  const response = await api.get('/api/analysis/categories', {
    params: filters,
  })

  return response.data.data
}
