
import axios from 'axios'

const apiBaseURL = import.meta.env.PROD
    ? ''
    : (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000')

const api = axios.create({
    baseURL: apiBaseURL,
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
})

let unauthorizedHandler = null

// Registered by the router, so this module never imports it.
export function setUnauthorizedHandler(handler) {
    unauthorizedHandler = handler
}

api.interceptors.response.use(
    (response) => response,
    (error) => {
        const url = error.config?.url ?? ''

        // /api/auth/me is handled by the route guard. Logout handles its own
        // 401 so it can navigate to Login without racing the global redirect.
        // Other protected API 401 responses use the shared unauthorized handler.
        const handledByCaller = url.includes('/api/auth/me') || url.includes('/api/auth/logout')

        if (error.response?.status === 401 && !handledByCaller) {
            unauthorizedHandler?.()
        }

        return Promise.reject(error)
    },
)

export async function initializeCsrf() {
    await api.get('/sanctum/csrf-cookie')
}

export default api
