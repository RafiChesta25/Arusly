<script setup>
import {
  ArrowLeftRight, ArrowUpRight, FileText, Home, LogOut, PieChart, Target, TrendingUp, User, X,
} from 'lucide-vue-next'

import SavingsIcon from '@iconify-vue/iconoven/components/s/savings.vue'
defineProps({
  activeNav: { type: String, required: true },
  mobileMenuOpen: Boolean,
  isLoggingOut: Boolean,
})
const emit = defineEmits(['close', 'navigate', 'logout', 'tip'])

const navItems = [
  { label: 'Dashboard', icon: Home, route: 'dashboard' },
  { label: 'Transaksi', icon: ArrowLeftRight, route: 'transactions' },
  { label: 'Analisis', icon: TrendingUp, route: 'analysis' },
  { label: 'Anggaran', icon: PieChart, route: 'budgets' },
  { label: 'Target Tabungan', icon: Target, route: 'savings-goals' },
  { label: 'Laporan', icon: FileText, route: 'reports' },
  { label: 'Profil', icon: User, route: 'profile' },
]
</script>

<template>
  <div v-if="mobileMenuOpen" class="mobile-backdrop" @click="emit('close')"></div>

  <aside class="sidebar app-sidebar" :class="{ 'sidebar-open': mobileMenuOpen }">
    <div class="brand">
      <svg class="brand-mark" viewBox="0 0 42 32" fill="none" aria-hidden="true">
        <path d="M3 12.7C9.1 12.7 12.3 4 20 4c6.1 0 8.9 7.4 18.5 7.4" stroke="#069c86" stroke-width="7" stroke-linecap="round" />
        <path d="M3 22.2c6.1 0 9.3-8.5 17-8.5 6.1 0 8.9 7.4 18.5 7.4" stroke="#1caa91" stroke-width="7" stroke-linecap="round" />
        <path d="M3 28c5.5 0 8.1-5 13.1-6.9" stroke="#65cbb7" stroke-width="5" stroke-linecap="round" />
      </svg>
      <span>Arusly</span>
      <button class="close-sidebar" aria-label="Tutup menu" @click="emit('close')"><X :size="19" /></button>
    </div>

    <nav class="navigation" aria-label="Navigasi utama">
      <button
        v-for="item in navItems"
        :key="item.label"
        class="nav-link"
        :class="{ 'nav-active': activeNav === item.label }"
        :aria-current="activeNav === item.label ? 'page' : undefined"
        @click="emit('navigate', item)"
      >
        <component :is="item.icon" :size="18" :stroke-width="1.8" />
        <span>{{ item.label }}</span>
      </button>
      <button
        class="nav-link nav-logout"
        :disabled="isLoggingOut"
        @click="emit('logout')"
      >
        <LogOut :size="18" :stroke-width="1.8" />
        <span>{{ isLoggingOut ? 'Keluar...' : 'Keluar' }}</span>
      </button>
    </nav>

    <div class="sidebar-tip">
      <div class="tip-icon"><SavingsIcon /></div>
      <p>Kelola keuangan hari ini, untuk masa depan yang lebih baik.</p>
      <button aria-label="Baca tips" @click="emit('tip')"><ArrowUpRight :size="15" /></button>
    </div>
  </aside>
</template>

<style scoped>
/* Halaman Target Tabungan memakai font induk berbeda; samakan dengan Dashboard. */
.app-sidebar { font-family: 'DM Sans', sans-serif; }
</style>
