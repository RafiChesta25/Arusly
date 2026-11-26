import api from './http'

export async function getTransactions({
    type = 'all',
    page = 1,
    perPage = 15,
} = {}) {
    const params = {
        page,
        per_page: perPage,
    }

    if (type !== 'all') {
        params.type = type
    }

    const response = await api.get('/api/transactions', { params })

    return response.data
}

export async function getTransactionCategories(type) {
    if (!['income', 'expense'].includes(type)) {
        throw new Error('Jenis kategori tidak valid.')
    }

    const response = await api.get('/api/categories', {
        params: { type },
    })

    return response.data.data
}

export async function getSavingsGoals(forAction) {
    if (!['deposit', 'withdrawal'].includes(forAction)) {
        throw new Error('Aksi tabungan tidak valid.')
    }

    const response = await api.get('/api/savings-goals', {
        params: { for_action: forAction },
    })

    return response.data.data
}

export async function createTransaction(payload, idempotencyKey) {
    if (!idempotencyKey) {
        throw new Error('Idempotency-Key wajib tersedia.')
    }

    const response = await api.post('/api/transactions', payload, {
        headers: {
            'Idempotency-Key': idempotencyKey,
        },
    })

    return {
        data: response.data.data,
        replayed: response.headers['idempotency-replayed'] === 'true',
    }
}
    export async function createTransactionCategory(payload) {
    const response = await api.post('/api/categories', payload)

    return response.data.data
    }
