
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
        meta: {
            title: 'Login | Arusly',
        },
    },
    {
        path: '/register',
        name: 'register',
        component: () => import('../views/RegisterView.vue'),
        meta: {
            title: 'Register | Arusly',
        },
    },
    {
        path: '/forgot-password',
        name: 'forgot-password',
        component: () => import('../views/ForgotPasswordView.vue'),
        meta: {
            title: 'Lupa Password | Arusly',
        },
    },
    {
        path: '/reset-password/:token',
        name: 'reset-password',
        component: () => import('../views/ResetPasswordView.vue'),
        meta: {
            title: 'Reset Password | Arusly',
        },
    },
    {
        path: '/dashboard',
        name: 'dashboard',
        component: () => import('../views/DashboardView.vue'),
        meta: {
            requiresAuth: true,
            title: 'Dashboard | Arusly',
        },
    },
    {
        path: '/transactions',
        name: 'transactions',
        component: () => import('../views/TransactionsView.vue'),
        meta: {
            requiresAuth: true,
            title: 'Transaksi | Arusly',
        },
    },
    {
        path: '/analysis',
        name: 'analysis',
        component: () => import('../views/AnalysisView.vue'),
        meta: {
            requiresAuth: true,
            title: 'Analisis | Arusly',
        },
    },
    {
        path: '/budgets',
        name: 'budgets',
        component: () => import('../views/BudgetView.vue'),
        meta: {
            requiresAuth: true,
            title: 'Anggaran | Arusly',
        },
    },
    {
        path: '/savings-goals',
        name: 'savings-goals',
        component: () => import('../views/SavingsGoalsView.vue'),
        meta: {
            requiresAuth: true,
            title: 'Target Tabungan | Arusly',
  },
    },
    {
        path: '/reports',
        name: 'reports',
        component: () => import('../views/ReportsView.vue'),
        meta: {
            requiresAuth: true,
            title: 'Laporan | Arusly',
        },
    },
    {
        path: '/profile',
        name: 'profile',
        component: () => import('../views/ProfileView.vue'),
        meta: {
            requiresAuth: true,
            title: 'Profil | Arusly',
        },
    }
]

const router = createRouter({
    history: createWebHistory(),
    routes,
})

// Memperbarui judul browser setiap navigasi berhasil.
router.afterEach((to) => {
    document.title = to.meta.title || 'Arusly'
})

// A 401 from any protected API call ends the local session once.
let redirectingToLogin = false

setUnauthorizedHandler(() => {
    if (
        redirectingToLogin
        || router.currentRoute.value.name === 'login'
    ) {
        return
    }

    redirectingToLogin = true

    router.replace({ name: 'login' })
        .catch(() => {})
        .finally(() => {
            redirectingToLogin = false
        })
})

// Dashboard uses its own auth:sanctum-protected API as the authentication gate.
// This avoids a separate /api/auth/me round-trip on the Dashboard route.
// The request starts before the component mounts; DashboardView then consumes
// the same promise through loadDashboard(), so no duplicate request is sent.
router.beforeEach(async (to) => {
    if (!to.meta.requiresAuth) {
        return true
    }

    if (to.name === 'dashboard') {
        preloadDashboard('7d')
        return true
    }

    try {
        await api.get('/api/auth/me')
    } catch {
        return { name: 'login' }
    }

    return true
})

export default router
