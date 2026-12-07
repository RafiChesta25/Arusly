<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { AlertCircle, Download, Menu, RefreshCw, Search } from 'lucide-vue-next'
import UserAvatar from '../components/profile/UserAvatar.vue'

import AppSidebar from '../components/layout/AppSidebar.vue'
import ToastMessage from '../components/common/ToastMessage.vue'
import NotificationBell from '../components/common/NotificationBell.vue'
import ReportHeader from '../components/reports/ReportHeader.vue'
import ReportDateFilter from '../components/reports/ReportDateFilter.vue'
import ReportSummaryCards from '../components/reports/ReportSummaryCards.vue'
import ReportTrendChart from '../components/reports/ReportTrendChart.vue'
import ReportCategoryChart from '../components/reports/ReportCategoryChart.vue'
import ReportTableTabs from '../components/reports/ReportTableTabs.vue'
import ReportQuickActions from '../components/reports/ReportQuickActions.vue'
import ReportExportMenu from '../components/reports/ReportExportMenu.vue'
import { useAuth } from '../composables/useAuth'
import { useReports } from '../composables/useReports'
import { useReportExport } from '../composables/useReportExport'
import { useToast } from '../composables/useToast'
import { getInitials } from '../utils/formatters'

const router = useRouter()
const { toastMessage, showToast } = useToast()
const {
  currentUser,
  currentUserName,
  isLoggingOut,
  loadCurrentUser,
  handleLogout,
} = useAuth(showToast)

const {
  periodMode,
  customStart,
  customEnd,
  periodLabel,
  summary,
  summaryData,
  trends,
  expenseCategories,
  monthly,
  categories,
  yearly,
  trendSeries,
  trendInterval,
  expenseCategoryList,
  expenseTotal,
  monthlyRows,
  categoryRows,
  categoryTotals,
  yearlyRows,
  isLoading,
  hasError,
  errorText,
  loadReports,
  setPeriod,
  applyCustomRange,
} = useReports({ onError: showToast })

const mobileMenuOpen = ref(false)
const searchQuery = ref('')
const activeTab = ref('monthly')
const categoryTypeFilter = ref('all')
const tableTabs = ref(null)

const userInitials = computed(() => getInitials(currentUserName.value))

const { isExporting, canExport, exportReport } = useReportExport({
  summary,
  trends,
  expenseCategories,
  monthly,
  categories,
  yearly,
  isLoading,
  userName: currentUserName,
  onError: showToast,
  onSuccess: showToast,
})

const isInitialLoading = computed(() => isLoading.value && !summaryData.value)
const hasBlockingError = computed(() => hasError.value && !summaryData.value)

const visibleCategoryRows = computed(() => (
  categoryTypeFilter.value === 'all'
    ? categoryRows.value
    : categoryRows.value.filter((row) => row.type === categoryTypeFilter.value)
))

function navigate(item) {
  mobileMenuOpen.value = false

  if (item.route) {
    router.push({ name: item.route })
  }
}

function applyCustom(payload) {
  applyCustomRange(payload.start_date, payload.end_date)
}

function selectPeriod(mode) {
  setPeriod(mode)
}

function openTab(tab) {
  activeTab.value = tab
  categoryTypeFilter.value = 'all'
}

function openQuickReport({ tab, category }) {
  openTab(tab)
  categoryTypeFilter.value = category ?? 'all'

  nextTick(() => {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches

    tableTabs.value?.$el?.scrollIntoView({
      behavior: reduceMotion ? 'auto' : 'smooth',
      block: 'start',
    })
  })
}

onMounted(() => {
  loadCurrentUser()
  loadReports()
})
</script>

<template>
  <div class="app-shell">
    <AppSidebar
      active-nav="Laporan"
      :mobile-menu-open="mobileMenuOpen"
      :is-logging-out="isLoggingOut"
      @close="mobileMenuOpen = false"
      @navigate="navigate"
      @logout="handleLogout"
      @tip="showToast('Periksa laporan secara berkala agar arus keuangan tetap terkendali.')"
    />

    <main class="main-content reports-main">
      <header class="topbar">
        <button
          type="button"
          class="mobile-menu-button"
          aria-label="Buka menu"
          @click="mobileMenuOpen = true"
        >
          <Menu :size="21" />
        </button>

        <label class="search-box">
          <Search :size="16" />
          <input
            v-model="searchQuery"
            type="search"
            placeholder="Cari transaksi, kategori, atau keterangan..."
          />
          <kbd>⌘ K</kbd>
        </label>

        <div class="topbar-actions">
          <NotificationBell :icon-size="17" />

          <button
            type="button"
            class="profile-button"
            @click="router.push({ name: 'profile' })"
          >
            <UserAvatar
                  class="avatar"
                  :initials="userInitials"
                  :user="currentUser"
                  alt="Foto profil pengguna"
                />
            <span class="profile-name">{{ currentUserName }}</span>
          </button>
        </div>
      </header>

      <ReportHeader>
        <template #actions>
          <div class="reports-actions">
            <ReportDateFilter
              :mode="periodMode"
              :label="periodLabel"
              :start-date="customStart"
              :end-date="customEnd"
              :is-loading="isLoading"
              @change-mode="selectPeriod"
              @apply-custom="applyCustom"
            />

            <ReportExportMenu
              :can-export="canExport"
              :is-exporting="isExporting"
              @export="exportReport"
            >
              <template #trigger="{ open, toggle, disabled, exporting }">
                <button
                  type="button"
                  class="reports-download"
                  :disabled="disabled"
                  :aria-expanded="open"
                  aria-haspopup="menu"
                  :aria-label="exporting ? 'Menyiapkan laporan' : 'Unduh Laporan'"
                  :title="disabled && !exporting ? 'Data laporan belum siap.' : 'Pilih format unduhan.'"
                  @click="toggle"
                >
                  <RefreshCw v-if="exporting" :size="15" class="reports-spin" aria-hidden="true" />
                  <Download v-else :size="15" aria-hidden="true" />
                  {{ exporting ? 'Menyiapkan...' : 'Unduh Laporan' }}
                </button>
              </template>
            </ReportExportMenu>
          </div>
        </template>
      </ReportHeader>

      <div v-if="hasBlockingError" class="reports-state reports-state-error" role="alert">
        <AlertCircle :size="24" />
        <strong>Laporan belum berhasil dimuat.</strong>
        <span>{{ errorText }}</span>
        <button type="button" @click="loadReports">Coba Lagi</button>
      </div>

      <div v-else-if="isInitialLoading" class="reports-state" role="status">
        <RefreshCw :size="22" class="reports-spin" />
        <span>Memuat laporan keuangan...</span>
      </div>

      <template v-else>
        <div v-if="hasError" class="reports-error-banner" role="alert">
          <span>{{ errorText }}</span>
          <button type="button" @click="loadReports">Coba lagi</button>
        </div>

        <div
          class="reports-content"
          :class="{ 'reports-content-refreshing': isLoading }"
          :aria-busy="isLoading"
        >
          <ReportSummaryCards :summary="summaryData" />

          <section class="reports-charts" aria-label="Grafik laporan">
            <ReportTrendChart :series="trendSeries" :interval="trendInterval" />
            <ReportCategoryChart
              :categories="expenseCategoryList"
              :total-amount="expenseTotal"
            />
          </section>

          <section class="reports-lower" aria-label="Rincian laporan">
            <ReportTableTabs
              ref="tableTabs"
              :active-tab="activeTab"
              :monthly-rows="monthlyRows"
              :category-rows="visibleCategoryRows"
              :category-totals="categoryTotals"
              :yearly-rows="yearlyRows"
              @update:active-tab="openTab"
            />

            <ReportQuickActions
              :can-export="canExport"
              :is-exporting="isExporting"
              @select-report="openQuickReport"
              @export="exportReport"
            />
          </section>
        </div>
      </template>
    </main>

    <ToastMessage :message="toastMessage" />
  </div>
</template>

<style scoped>
.reports-main {
  max-width: 1320px;
}

.reports-actions {
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 8px;
}

.reports-download {
  min-height: 40px;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 0 14px;
  border: 1px solid #0b8b70;
  border-radius: 10px;
  background: #0b8b70;
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}

.reports-download:disabled {
  cursor: not-allowed;
  opacity: .62;
}

.reports-state {
  min-height: 320px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 9px;
  padding: 24px;
  border: 1px solid #e6ecee;
  border-radius: 12px;
  background: #fff;
  color: #7c8b96;
  font-size: 12px;
  text-align: center;
}

.reports-state-error {
  color: #b84655;
}

.reports-state-error strong {
  color: #8f2f3c;
  font-size: 13px;
}

.reports-state button {
  min-height: 36px;
  margin-top: 4px;
  padding: 0 14px;
  border: 0;
  border-radius: 9px;
  background: #0b8b70;
  color: #fff;
  font-size: 11px;
  font-weight: 700;
}

.reports-error-banner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 12px;
  padding: 10px 12px;
  border: 1px solid #f1cdd2;
  border-radius: 10px;
  background: #fff6f7;
  color: #a83b4a;
  font-size: 11px;
}

.reports-error-banner button {
  padding: 4px 9px;
  border: 1px solid #e7a8b1;
  border-radius: 7px;
  background: #fff;
  color: #a83b4a;
  font-size: 10px;
  font-weight: 700;
}

.reports-charts {
  display: grid;
  grid-template-columns: minmax(0, 1.55fr) minmax(280px, 1fr);
  gap: 14px;
  margin-bottom: 16px;
}

.reports-lower {
  display: grid;
  grid-template-columns: minmax(0, 1.65fr) minmax(230px, .85fr);
  align-items: start;
  gap: 14px;
}

.reports-content {
  transition: opacity .18s ease;
}

.reports-content-refreshing {
  opacity: .58;
  pointer-events: none;
}

.reports-spin {
  animation: reports-spin .9s linear infinite;
}

@keyframes reports-spin {
  to { transform: rotate(360deg); }
}

@media (max-width: 1100px) {
  .reports-charts,
  .reports-lower {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 640px) {
  .reports-main {
    padding-bottom: 34px;
  }

  .reports-actions {
    flex-direction: column;
    align-items: stretch;
  }

  .reports-actions .export-menu {
    width: 100%;
  }

  .reports-download {
    width: 100%;
    justify-content: center;
  }

  .reports-state {
    min-height: 240px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .reports-spin {
    animation: none;
  }

  .reports-content {
    transition: none;
  }
}
</style>
