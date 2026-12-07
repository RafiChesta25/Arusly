import api from './http'

function normalizeTransactionId(id) {
  const transactionId = Number(id)

  if (!Number.isSafeInteger(transactionId) || transactionId < 1) {
    throw new Error('ID transaksi tidak valid.')
  }

  return transactionId
}

export async function getTransactions({
  type = 'all',
  page = 1,
  perPage = 15,
  search = '',
  categoryId = '',
  savingsGoalId = '',
  dateFrom = '',
  dateTo = '',
  amountMin = '',
  amountMax = '',
} = {}) {
  if (!['all', 'income', 'expense', 'saving'].includes(type)) {
    throw new Error('Jenis transaksi tidak valid.')
  }

  const params = {
    page,
    per_page: perPage,
  }

  if (type !== 'all') {
    params.type = type
  }

  const keyword = String(search ?? '').trim()
  if (keyword) params.search = keyword
  if (categoryId) params.category_id = Number(categoryId)
  if (savingsGoalId) params.savings_goal_id = Number(savingsGoalId)
  if (dateFrom) params.date_from = dateFrom
  if (dateTo) params.date_to = dateTo
  if (amountMin !== '' && amountMin != null) params.amount_min = Number(amountMin)
  if (amountMax !== '' && amountMax != null) params.amount_max = Number(amountMax)

  const response = await api.get('/api/transactions', { params })
  return response.data
}

export async function getTransaction(id) {
  const transactionId = normalizeTransactionId(id)
  const response = await api.get(`/api/transactions/${transactionId}`)
  return response.data.data
}

export async function getTransactionCategories(type) {
  if (type !== undefined && !['income', 'expense'].includes(type)) {
    throw new Error('Jenis kategori tidak valid.')
  }

  const response = await api.get('/api/categories', {
    params: type ? { type } : {},
  })
  return Array.isArray(response.data?.data) ? response.data.data : []
}

export async function getSavingsGoals(forAction) {
  if (!['deposit', 'withdrawal'].includes(forAction)) {
    throw new Error('Aksi tabungan tidak valid.')
  }

  const response = await api.get('/api/savings-goals', {
    params: { for_action: forAction },
  })

  return Array.isArray(response.data?.data) ? response.data.data : []
}

export async function createTransaction(payload, idempotencyKey) {
  if (typeof idempotencyKey !== 'string' || !idempotencyKey.trim()) {
    throw new Error('Idempotency-Key wajib tersedia.')
  }

  const response = await api.post('/api/transactions', payload, {
    headers: { 'Idempotency-Key': idempotencyKey },
  })

  return {
    data: response.data.data,
    replayed: response.headers['idempotency-replayed'] === 'true',
  }
}

export async function updateTransaction(id, payload) {
  const transactionId = normalizeTransactionId(id)
  const response = await api.put(`/api/transactions/${transactionId}`, payload)
  return response.data.data
}

export async function deleteTransaction(id) {
  const transactionId = normalizeTransactionId(id)
  await api.delete(`/api/transactions/${transactionId}`)
}

export async function createTransactionCategory(payload) {
  const response = await api.post('/api/categories', payload)
  return response.data.data
}
