import api from './http'

function reportParams(filters = {}) {
  // Backend mewajibkan start_date dan end_date berpasangan.
  if (filters.start_date && filters.end_date) {
    return {
      start_date: filters.start_date,
      end_date: filters.end_date,
    }
  }

  return {}
}

async function getReport(path, filters) {
  const response = await api.get(`/api/reports/${path}`, {
    params: reportParams(filters),
  })

  return response.data.data
}

export function getReportSummary(filters = {}) {
  return getReport('summary', filters)
}

export function getReportTrends(filters = {}) {
  return getReport('trends', filters)
}

export function getReportExpenseCategories(filters = {}) {
  return getReport('expense-categories', filters)
}

export function getReportMonthly(filters = {}) {
  return getReport('monthly', filters)
}

export function getReportCategories(filters = {}) {
  return getReport('categories', filters)
}

export function getReportYearly(filters = {}) {
  return getReport('yearly', filters)
}
