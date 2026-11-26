import { createRouter, createWebHistory } from 'vue-router'
import api, { setUnauthorizedHandler } from '../api/http'
import { preloadDashboard } from '../api/dashboard'

import LoginView from '../views/LoginView.vue'

const routes = [
    {
        path: '/',
        redirect: '/dashboard',
    },
    {
        path: '/login',
        name: 'login',
        component: LoginView,
    },
    {
        path: '/register',
        name: 'register',
        // Lazy: register is not needed for the first paint.
        component: () => import('../views/RegisterView.vue'),
    },
    {
        path: '/dashboard',
        name: 'dashboard',
        // Lazy: keeps Chart.js out of the auth bundle.
        component: () => import('../views/DashboardView.vue'),
        meta: { requiresAuth: true },
    },
   {
        path: '/transactions',
        name: 'transactions',
        component: () => import('../views/TransactionsView.vue'),
        meta: { requiresAuth: true },
},
{
        path: '/analysis',
        name: 'analysis',
        component: () => import('../views/AnalysisView.vue'),
        meta: { requiresAuth: true },
},
{
        path: '/budgets',
        name: 'budgets',
        component: () => import('../views/BudgetView.vue'),
        meta: { requiresAuth: true },
},
]


const router = createRouter({
    history: createWebHistory(),
    routes,
})

// A 401 from any protected API call ends the local session once.
let redirectingToLogin = false

setUnauthorizedHandler(() => {
    if (redirectingToLogin || router.currentRoute.value.name === 'login') return

    redirectingToLogin = true
    router.replace({ name: 'login' }).catch(() => {}).finally(() => {
        redirectingToLogin = false
    })
})

// Dashboard uses its own auth:sanctum-protected API as the authentication gate.
// This avoids a separate /api/auth/me round-trip on the Dashboard route.
// The request starts before the component mounts; DashboardView then consumes
// the same promise through loadDashboard(), so no duplicate request is sent.
router.beforeEach(async (to) => {
    if (!to.meta.requiresAuth) return true

    if (to.name === 'dashboard') {
        preloadDashboard('7d')
        return true
    }

    // Keep the generic session check for any future protected routes.
    try {
        await api.get('/api/auth/me')
    } catch {
        return { name: 'login' }
    }

    return true
})

export default router
