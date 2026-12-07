
import api from './http'

/**
 * Get authenticated user's budgets.
 * Returns Laravel paginator response.
 */
export async function getBudgets(params = {}) {
    const response = await api.get('/api/budgets', {
        params,
    })

    return response.data
}

/**
 * Single overview payload shared by the Ringkasan, Tren, and Kategori tabs.
 */
export async function getBudgetOverview() {
    const response = await api.get('/api/budgets/overview')

    return response.data.data
}

/**
 * Get one budget by ID.
 */
export async function getBudget(id) {
    const response = await api.get(`/api/budgets/${id}`)

    return response.data.data
}

/**
 * Create a new budget.
 */
export async function createBudget(payload) {
    const response = await api.post('/api/budgets', payload)

    return response.data.data
}

/**
 * Update an existing budget.
 */
export async function updateBudget(id, payload) {
    const response = await api.put(`/api/budgets/${id}`, payload)

    return response.data.data
}

/**
 * Delete a budget (soft delete).
 */
export async function deleteBudget(id) {
    await api.delete(`/api/budgets/${id}`)
}
