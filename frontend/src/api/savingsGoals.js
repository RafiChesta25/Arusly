import api from './http'

function normalizeGoalId(id) {
  const goalId = Number(id)

  if (!Number.isSafeInteger(goalId) || goalId < 1) {
    throw new Error('ID target tabungan tidak valid.')
  }

  return goalId
}

/**
 * Mengambil seluruh target tabungan milik pengguna yang sedang login.
 * Endpoint ini khusus halaman pengelolaan, bukan dropdown transaksi.
 */
export async function getManagedSavingsGoals() {
  const response = await api.get('/api/savings-goals/manage')
  return Array.isArray(response.data?.data) ? response.data.data : []
}

export async function createSavingsGoal(payload) {
  const response = await api.post('/api/savings-goals', payload)
  return response.data?.data
}

export async function updateSavingsGoal(id, payload) {
  const goalId = normalizeGoalId(id)
  const response = await api.put(`/api/savings-goals/${goalId}`, payload)
  return response.data?.data
}

export async function deleteSavingsGoal(id) {
  const goalId = normalizeGoalId(id)
  await api.delete(`/api/savings-goals/${goalId}`)
}
