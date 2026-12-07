<script>
/*
 * Blok ini dieksekusi SEKALI saat modul dimuat (bukan per-instance komponen):
 * registrasi Chart.js, ikon, konstanta, dan fungsi murni.
 */
import UserAvatar from '../components/profile/UserAvatar.vue'
import {
  Chart,
  ArcElement,
  CategoryScale,
  DoughnutController,
  Filler,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
} from 'chart.js'

import {
  Home,
  ArrowLeftRight,
  TrendingUp,
  PieChart,
  Target,
  FileText,
  User,
  LogOut,
  Menu,
  X,
  Wallet,
  RefreshCw,
  Utensils,
  Heart,
  BookOpen,
  Coffee,
  Ellipsis,
  CheckCircle2,
  AlertCircle,
  ArrowUpRight,
} from 'lucide-vue-next'

Chart.register(
  ArcElement,
  CategoryScale,
  DoughnutController,
  Filler,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
)

const navItems = [
  { label: 'Dashboard', icon: Home, route: 'dashboard' },
  { label: 'Transaksi', icon: ArrowLeftRight, route: 'transactions' },
  { label: 'Analisis', icon: TrendingUp, route: 'analysis' },
  { label: 'Anggaran', icon: PieChart, route: 'budgets' },
  { label: 'Target Tabungan', icon: Target, route: 'savings-goals' },
  { label: 'Laporan', icon: FileText, route: 'reports' },
  { label: 'Profile', icon: User, route: 'profile' },
]

const tabs = ['Ringkasan', 'Tren', 'Kategori']
const categoryFilters = ['Semua', 'Waspada', 'Aman']
const activeNav = 'Anggaran'

const categoryColors = [
  '#079c8d',
  '#45a7f4',
  '#6962e9',
  '#4cc5df',
  '#f59e0b',
  '#ec7191',
  '#8b9aab',
]

const categoryIcons = {
  utensils: Utensils,
  heart: Heart,
  'book-open': BookOpen,
  coffee: Coffee,
  wallet: Wallet,
  ellipsis: Ellipsis,
}

// Field yang boleh diperbarui melalui BudgetFormModal (whitelist).
const editableBudgetFields = new Set([
  'name',
  'scope',
  'category_id',
  'amount_limit',
  'period_start',
  'period_end',
  'notes',
])

function categoryIcon(name) {
  return categoryIcons[name] ?? Ellipsis
}

function progressWidth(percentage) {
  return `${Math.max(0, Math.min(Number(percentage) || 0, 100))}%`
}

function statusLabel(status) {
  if (status === 'over') return 'Melebihi batas'
  if (status === 'warning') return 'Perlu diperhatikan'

  return 'Normal'
}

// Batasi resolusi canvas di layar retina agar grafik tidak berat di ponsel.
const chartPixelRatio = () => Math.min(window.devicePixelRatio || 1, 2)
</script>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { useBudgetOverview } from '../composables/useBudgetOverview'
import { useBudgetForm } from '../composables/useBudgetForm'
import NotificationBell from '../components/common/NotificationBell.vue'
import BudgetHeader from '../components/budgets/BudgetHeader.vue'
import BudgetFormModal from '../components/budgets/BudgetFormModal.vue'
import BudgetOverviewTab from '../components/budgets/BudgetOverviewTab.vue'
import BudgetTrendTab from '../components/budgets/BudgetTrendTab.vue'
import BudgetCategoryTab from '../components/budgets/BudgetCategoryTab.vue'
import ConfirmDialog from '../components/common/ConfirmDialog.vue'

import {
  formatRupiah,
  formatCompactAmount,
  formatPercentage,
  groupLabel,
} from '../utils/budgetFormatters'

import { getCurrentUser } from '../api/auth'
import api, { initializeCsrf } from '../api/http'
import { clearPreloadedDashboard } from '../api/dashboard'
import { deleteBudget } from '../api/budget'

const router = useRouter()

/* ---------- State halaman ---------- */

const activeTab = ref('Ringkasan')
const categoryFilter = ref('Semua')

const mobileMenuOpen = ref(false)
const searchQuery = ref('')
const toastMessage = ref('')
const isLoggingOut = ref(false)
const isOnline = ref(typeof navigator === 'undefined' ? true : navigator.onLine)
const currentUser = ref(null)
const currentUserName = ref('Pengguna Arusly')

let toastTimer
let expenseChart = null
let trendChart = null
let allocationChart = null
let chartRenderQueued = false

const overviewTabRef = ref(null)
const trendTabRef = ref(null)
const categoryTabRef = ref(null)

const userInitials = computed(() => {
  return currentUserName.value
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('') || 'A'
})

function showToast(message) {
  toastMessage.value = message

  window.clearTimeout(toastTimer)

  toastTimer = window.setTimeout(() => {
    toastMessage.value = ''
  }, 2800)
}

/* ---------- Data anggaran (composable) ---------- */

const {
  overview,
  selectedPeriodKey,

  categories,
  categoriesLoadError,
  isCategoriesLoading,

  isLoading,
  hasLoadError,

  periodGroups,
  selectedGroup,
  hasBudget,
  hasPeriodSelector,

  summary,
  trend,
  reserve,
  showReserve,

  categoryItems,
  allocationItems,
  expenseItems,
  expenseTotal,
  insights,

  totalSpent,
  totalBudget,
  remainingBudget,
  totalUsagePercentage,

  loadBudgetData: refreshBudgetData,
  loadCategories,
  cancelPendingRequests,
} = useBudgetOverview({
  onError: (message) => showToast(message),
})

const {
  showBudgetModal,
  isEditing,
  isSaving,
  formError,
  fieldErrors,
  form,
  openCreateModal,
  openEditModal: openEditBudgetModal,
  closeBudgetModal,
  saveBudget,
} = useBudgetForm({
  categories,
  isOnline,
  loadCategories,
  onToast: showToast,
  onSaved: () => loadBudgetData(),
})

function handlePeriodChange(value) {
  selectedPeriodKey.value = value
}

// Chart dirender ulang setelah data overview selesai diperbarui.
async function loadBudgetData() {
  const result = await refreshBudgetData()

  if (result) scheduleChartRender()

  return result
}

function handleBudgetFormFieldUpdate(field, value) {
  if (!editableBudgetFields.has(field)) return

  form.value[field] = value
}

// Menyertakan selectedGroup saat membuka formulir edit.
function openEditModal(item) {
  openEditBudgetModal(item, selectedGroup.value)
}

/* ---------- Hapus Anggaran (Soft Delete) ---------- */

const deleteDialog = ref(null)
const isDeleting = ref(false)

function openDeleteModal(item) {
  if (isDeleting.value || !item || item.budget_id == null) return

  deleteDialog.value = {
    id: 'delete-budget',
    title: 'Hapus Anggaran',
    message: `Yakin ingin menghapus anggaran "${item.budget_name ?? item.name}"? Anggaran akan disimpan sebagai arsip dan tidak muncul di daftar aktif.`,
    type: 'delete',
    confirmText: 'Hapus',
    cancelText: 'Batal',
    item: item,
  }
}

async function confirmDeleteBudget() {
  if (isDeleting.value || !deleteDialog.value?.item) return

  isDeleting.value = true

  try {
    const budgetId = deleteDialog.value.item.budget_id
    if (!budgetId) return

    await deleteBudget(budgetId)
    showToast('Anggaran berhasil dihapus.')
    await loadBudgetData()
  } catch (error) {
    const message = error.response?.data?.message
    showToast(message ?? 'Anggaran belum berhasil dihapus. Coba lagi.')
  } finally {
    isDeleting.value = false
    deleteDialog.value = null
  }
}

function cancelDeleteBudget() {
  if (isDeleting.value) return
  deleteDialog.value = null
}

/* ---------- Turunan data ---------- */

const visibleCategoryItems = computed(() => {
  const query = searchQuery.value.trim().toLowerCase()

  if (!query) return categoryItems.value

  return categoryItems.value.filter((item) => (
    String(item.name ?? '').toLowerCase().includes(query)
    || String(item.budget_name ?? '').toLowerCase().includes(query)
  ))
})

// Tab Tren
const idealDailyBudget = computed(() => {
  const days = Number(trend.value?.total_days) || 0

  return days > 0 ? Math.round((Number(totalBudget.value) || 0) / days) : 0
})

const dailyUsageWithinIdeal = computed(
  () => (Number(trend.value?.average_daily_expense) || 0) <= idealDailyBudget.value,
)

const projectedBudgetDifference = computed(
  () => (Number(totalBudget.value) || 0) - (Number(trend.value?.projected_expense) || 0),
)

// Tab Kategori
const warningItems = computed(
  () => categoryItems.value.filter((item) => item.status !== 'normal'),
)

const filteredCategoryItems = computed(() => {
  if (categoryFilter.value === 'Waspada') return warningItems.value

  if (categoryFilter.value === 'Aman') {
    return categoryItems.value.filter((item) => item.status === 'normal')
  }

  return categoryItems.value
})

const largestCategory = computed(() => (
  [...categoryItems.value].sort(
    (a, b) => Number(b.amount_limit) - Number(a.amount_limit),
  )[0] ?? null
))

const largestShare = computed(() => {
  const total = Number(selectedGroup.value?.categories?.total_allocation) || 0

  if (!total || !largestCategory.value) return 0

  return (Number(largestCategory.value.amount_limit) / total) * 100
})

const mostUsedCategory = computed(() => (
  [...categoryItems.value].sort(
    (a, b) => Number(b.usage_percentage) - Number(a.usage_percentage),
  )[0] ?? null
))

/* ---------- Pengguna ---------- */

async function loadCurrentUser() {
  try {
    const user = await getCurrentUser()

    if (user) {
      currentUser.value = user
      currentUserName.value = user.name || 'Pengguna Arusly'
    }
  } catch {
    // Nama default tetap digunakan.
  }
}

/* ---------- Grafik ---------- */

function destroyCharts() {
  expenseChart?.destroy()
  expenseChart = null

  trendChart?.destroy()
  trendChart = null

  allocationChart?.destroy()
  allocationChart = null
}

function renderActiveChart() {
  destroyCharts()

  if (activeTab.value === 'Ringkasan') {
    createExpenseChart()
  } else if (activeTab.value === 'Tren') {
    createTrendChart()
  } else if (activeTab.value === 'Kategori') {
    createAllocationChart()
  }
}

// Banyak pemicu (ganti tab, ganti periode, data baru) dalam satu tick
// cukup menghasilkan SATU kali render grafik.
function scheduleChartRender() {
  if (chartRenderQueued) return

  chartRenderQueued = true

  nextTick(() => {
    chartRenderQueued = false
    renderActiveChart()
  })
}

function renderExpenseTooltip({ tooltip }) {
  const element = overviewTabRef.value?.getExpenseTooltip()

  if (!element) return

  // Sembunyikan tooltip ketika pointer keluar dari grafik.
  if (!tooltip || tooltip.opacity === 0) {
    element.hidden = true
    element.replaceChildren()
    return
  }

  const titleText = tooltip.title?.filter(Boolean).join(' ') ?? ''

  const bodyText = tooltip.body
    ?.flatMap((item) => item.lines ?? [])
    .join(' ') ?? ''

  // textContent: nama kategori diperlakukan sebagai teks biasa, bukan HTML.
  const title = document.createElement('strong')
  title.textContent = titleText

  const body = document.createElement('span')
  body.textContent = bodyText

  element.replaceChildren(title, body)
  element.hidden = false
}

function createExpenseChart() {
  const canvas = overviewTabRef.value?.getExpenseCanvas()

  if (!canvas || !expenseItems.value.length) return

  expenseChart = new Chart(canvas, {
    type: 'doughnut',

    data: {
      labels: expenseItems.value.map((item) => item.name),

      datasets: [{
        data: expenseItems.value.map((item) => Number(item.amount) || 0),

        backgroundColor: expenseItems.value.map(
          (_, index) => categoryColors[index % categoryColors.length],
        ),

        borderColor: '#ffffff',
        borderWidth: 3,
        spacing: 2,
        hoverOffset: 5,
      }],
    },

    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: false,
      cutout: '70%',
      devicePixelRatio: chartPixelRatio(),

      plugins: {
        legend: { display: false },

        tooltip: {
          enabled: false,
          external: renderExpenseTooltip,

          callbacks: {
            title: (items) => items[0]?.label ?? '',

            label: (context) => {
              const item = expenseItems.value[context.dataIndex]

              return `${formatRupiah(context.parsed)} (${formatPercentage(item?.percentage)}%)`
            },
          },
        },
      },
    },
  })
}

function createAllocationChart() {
  const canvas = categoryTabRef.value?.getAllocationCanvas()

  if (!canvas || !allocationItems.value.length) return

  allocationChart = new Chart(canvas, {
    type: 'doughnut',

    data: {
      labels: allocationItems.value.map((item) => item.name),

      datasets: [{
        data: allocationItems.value.map((item) => Number(item.amount_limit) || 0),

        backgroundColor: allocationItems.value.map(
          (_, index) => categoryColors[index % categoryColors.length],
        ),

        borderColor: '#ffffff',
        borderWidth: 3,
        spacing: 2,
        hoverOffset: 4,
      }],
    },

    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: false,
      cutout: '68%',
      devicePixelRatio: chartPixelRatio(),

      // Hover/klik/sentuh irisan -> detailnya tampil di tengah donat.
      onHover: (_, elements) => {
        categoryTabRef.value?.setActiveSlice(elements[0]?.index ?? null)
      },

      plugins: {
        legend: { display: false },

        // Tooltip bawaan terpotong di canvas kecil; diganti teks di tengah donat.
        tooltip: { enabled: false },
      },
    },
  })
}

// Garis realisasi = rata-rata dari hari 0 sampai hari ini (bukan data harian).
function createTrendChart() {
  const canvas = trendTabRef.value?.getTrendCanvas()
  const series = trend.value?.series

  if (
    !canvas
    || !Array.isArray(series?.labels)
    || !Array.isArray(series?.actual)
    || !Array.isArray(series?.ideal)
    || !series.labels.length
  ) {
    return
  }

  // Panjang setiap deret harus sesuai dengan label tanggal.
  if (
    series.actual.length !== series.labels.length
    || series.ideal.length !== series.labels.length
  ) {
    return
  }

  const toNumberOrNull = (value) => (value === null ? null : Number(value))

  trendChart = new Chart(canvas, {
    type: 'line',

    data: {
      labels: series.labels,

      datasets: [
        {
          label: 'Batas Ideal',
          data: series.ideal.map(toNumberOrNull),
          borderColor: '#94a3b8',
          borderDash: [5, 5],
          borderWidth: 2,
          pointRadius: 0,
          pointHoverRadius: 4,
          tension: 0,
        },
        {
          label: 'Realisasi',
          data: series.actual.map(toNumberOrNull),
          borderColor: '#078b79',
          backgroundColor: 'rgba(7, 139, 121, 0.08)',
          borderWidth: 2,
          // Titik hanya pada data realisasi terakhir (hari ini).
          pointRadius: ({ dataIndex, dataset }) => (
            dataset.data[dataIndex] !== null && dataset.data[dataIndex + 1] == null ? 4 : 0
          ),
          pointBackgroundColor: '#078b79',
          pointHoverRadius: 4,
          fill: true,
          spanGaps: false,
          tension: 0,
        },
      ],
    },

    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: false,
      devicePixelRatio: chartPixelRatio(),

      interaction: {
        mode: 'index',
        intersect: false,
      },

      plugins: {
        legend: { display: false },

        tooltip: {
          callbacks: {
            label: (context) => `${context.dataset.label}: ${formatRupiah(context.parsed.y)}`,
          },
        },
      },

      scales: {
        x: {
          grid: { display: false },
          ticks: {
            autoSkip: true,
            maxTicksLimit: 6,
          },
        },

        y: {
          beginAtZero: true,
          ticks: {
            maxTicksLimit: 6,
            callback: (value) => formatCompactAmount(value),
          },
        },
      },
    },
  })
}

/* ---------- Navigasi ---------- */

function navigate(item) {
  mobileMenuOpen.value = false

  if (item.route) {
    router.push({ name: item.route })
  }
}

function changeTab(tab) {
  if (!tabs.includes(tab) || tab === activeTab.value) return

  activeTab.value = tab
}

/* ---------- Logout ---------- */

function redirectToLogin() {
  clearPreloadedDashboard()

  window.location.replace(router.resolve({ name: 'login' }).href)
}

async function handleLogout() {
  if (isLoggingOut.value) return

  isLoggingOut.value = true

  try {
    await api.post('/api/auth/logout')
    redirectToLogin()
  } catch (error) {
    const status = error.response?.status

    if (status === 401) {
      redirectToLogin()
      return
    }

    if (status === 419) {
      try {
        await initializeCsrf()
        await api.post('/api/auth/logout')
        redirectToLogin()
      } catch (retryError) {
        if (retryError.response?.status === 401) {
          redirectToLogin()
        } else {
          showToast('Sesi keamanan kedaluwarsa. Muat ulang halaman.')
        }
      }

      return
    }

    showToast('Logout belum berhasil. Periksa koneksi lalu coba lagi.')
  } finally {
    isLoggingOut.value = false
  }
}

/* ---------- Event global & siklus hidup ---------- */

function handleEscape(event) {
  if (event.key === 'Escape') closeBudgetModal()
}

function updateOnlineStatus() {
  isOnline.value = navigator.onLine
}

watch(showBudgetModal, (visible) => {
  if (visible) {
    window.addEventListener('keydown', handleEscape)
  } else {
    window.removeEventListener('keydown', handleEscape)
  }
})

// Ganti tab/periode atau data berubah -> render ulang grafik aktif (sekali per tick).
watch(
  [activeTab, selectedPeriodKey, expenseItems, allocationItems, trend],
  scheduleChartRender,
)

watch(selectedPeriodKey, () => {
  categoryFilter.value = 'Semua'
})

onMounted(() => {
  loadCurrentUser()
  loadBudgetData()

  window.addEventListener('online', updateOnlineStatus)
  window.addEventListener('offline', updateOnlineStatus)
})

onBeforeUnmount(() => {
  cancelPendingRequests()
  destroyCharts()

  window.clearTimeout(toastTimer)
  window.removeEventListener('keydown', handleEscape)
  window.removeEventListener('online', updateOnlineStatus)
  window.removeEventListener('offline', updateOnlineStatus)
})
</script>

<template>
  <div class="app-shell">
    <div
      v-if="mobileMenuOpen"
      class="mobile-backdrop"
      @click="mobileMenuOpen = false"
    ></div>

    <aside
      class="sidebar"
      :class="{ 'sidebar-open': mobileMenuOpen }"
    >
      <div class="brand">
        <svg
          class="brand-mark"
          viewBox="0 0 42 32"
          fill="none"
          aria-hidden="true"
        >
          <path
            d="M3 12.7C9.1 12.7 12.3 4 20 4c6.1 0 8.9 7.4 18.5 7.4"
            stroke="#069c86"
            stroke-width="7"
            stroke-linecap="round"
          />
          <path
            d="M3 22.2c6.1 0 9.3-8.5 17-8.5 6.1 0 8.9 7.4 18.5 7.4"
            stroke="#1caa91"
            stroke-width="7"
            stroke-linecap="round"
          />
          <path
            d="M3 28c5.5 0 8.1-5 13.1-6.9"
            stroke="#65cbb7"
            stroke-width="5"
            stroke-linecap="round"
          />
        </svg>

        <span>Arusly</span>

        <button
          type="button"
          class="close-sidebar"
          aria-label="Tutup menu"
          @click="mobileMenuOpen = false"
        >
          <X :size="19" />
        </button>
      </div>

      <nav class="navigation" aria-label="Navigasi utama">
        <button
          v-for="item in navItems"
          :key="item.label"
          type="button"
          class="nav-link"
          :class="{ 'nav-active': activeNav === item.label }"
          :aria-current="activeNav === item.label ? 'page' : undefined"
          @click="navigate(item)"
        >
          <component :is="item.icon" :size="18" :stroke-width="1.8" />
          <span>{{ item.label }}</span>
        </button>

        <button
          type="button"
          class="nav-link nav-logout"
          :disabled="isLoggingOut"
          @click="handleLogout"
        >
          <LogOut :size="18" :stroke-width="1.8" />
          <span>{{ isLoggingOut ? 'Keluar...' : 'Keluar' }}</span>
        </button>
      </nav>

      <div class="sidebar-tip">
        <div class="tip-icon">
          <Wallet :size="17" />
        </div>

        <p>
          Kelola anggaran hari ini untuk menjaga keuangan tetap terkendali.
        </p>

        <button
          type="button"
          aria-label="Baca tips"
          @click="showToast('Pantau pemakaian anggaran secara rutin.')"
        >
          <ArrowUpRight :size="15" />
        </button>
      </div>
    </aside>

    <main class="main-content budget-main">
      <header class="topbar">
        <div class="topbar-spacer">
          <button
            type="button"
            class="menu-button"
            aria-label="Buka menu"
            :aria-expanded="mobileMenuOpen"
            @click="mobileMenuOpen = true"
          >
            <Menu :size="20" />
          </button>
        </div>

        <div class="topbar-actions">
          <NotificationBell :icon-size="15" />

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

      <BudgetHeader
        :active-tab="activeTab"
        :has-period-selector="hasPeriodSelector"
        :selected-period-key="selectedPeriodKey"
        :period-groups="periodGroups"
        :group-label="groupLabel"
        @change-tab="changeTab"
        @period-change="handlePeriodChange"
        @create-budget="openCreateModal"
      />

      <div v-if="!isOnline" class="offline-banner" role="status">
        Anda sedang offline. Data mungkin belum terbaru.
      </div>

      <div
        v-if="hasLoadError && !overview"
        class="budget-state budget-error"
        role="alert"
      >
        <AlertCircle :size="22" />
        <p>Data anggaran belum berhasil dimuat.</p>
        <button type="button" @click="loadBudgetData">Coba lagi</button>
      </div>

      <!-- Juga menutup keadaan "belum mulai memuat" agar tidak muncul kilasan state kosong. -->
      <div
        v-else-if="!overview"
        class="budget-state"
        role="status"
      >
        <RefreshCw :size="20" class="budget-loading-icon" />
        <span>Memuat data anggaran...</span>
      </div>

      <BudgetOverviewTab
        v-else-if="activeTab === 'Ringkasan'"
        ref="overviewTabRef"
        :has-budget="hasBudget"
        :total-budget="totalBudget"
        :total-spent="totalSpent"
        :selected-group="selectedGroup"
        :summary="summary"
        :total-usage-percentage="totalUsagePercentage"
        :remaining-budget="remainingBudget"
        :show-reserve="showReserve"
        :reserve="reserve"
        :category-items="categoryItems"
        :visible-category-items="visibleCategoryItems"
        :expense-items="expenseItems"
        :expense-total="expenseTotal"
        :category-colors="categoryColors"
        :category-icon="categoryIcon"
        :progress-width="progressWidth"
        @change-tab="changeTab"
        @create-budget="openCreateModal"
        @edit-budget="openEditModal"
        @delete-budget="openDeleteModal"
      />

      <BudgetTrendTab
        v-else-if="activeTab === 'Tren'"
        ref="trendTabRef"
        :has-budget="hasBudget"
        :trend="trend"
        :selected-group="selectedGroup"
        :category-items="categoryItems"
        :insights="insights"
        :daily-usage-within-ideal="dailyUsageWithinIdeal"
        :projected-budget-difference="projectedBudgetDifference"
        :ideal-daily-budget="idealDailyBudget"
        :progress-width="progressWidth"
        :status-label="statusLabel"
        @create-budget="openCreateModal"
      />

      <BudgetCategoryTab
        v-else-if="activeTab === 'Kategori'"
        ref="categoryTabRef"
        :has-budget="hasBudget"
        :category-items="categoryItems"
        :largest-share="largestShare"
        :largest-category="largestCategory"
        :warning-items="warningItems"
        :selected-group="selectedGroup"
        :category-filters="categoryFilters"
        :category-filter="categoryFilter"
        :filtered-category-items="filteredCategoryItems"
        :allocation-items="allocationItems"
        :category-colors="categoryColors"
        :reserve="reserve"
        :most-used-category="mostUsedCategory"
        :category-icon="categoryIcon"
        :status-label="statusLabel"
        :progress-width="progressWidth"
        @create-budget="openCreateModal"
        @edit-budget="openEditModal"
        @delete-budget="openDeleteModal"
        @update-category-filter="categoryFilter = $event"
      />

      <footer class="budget-footer">
        © 2026 Arusly · Kelola keuangan dengan lebih bijak.
      </footer>
    </main>

    <!-- Modal tambah/edit anggaran -->
    <BudgetFormModal
      :show-budget-modal="showBudgetModal"
      :is-editing="isEditing"
      :is-saving="isSaving"
      :form-error="formError"
      :field-errors="fieldErrors"
      :form="form"
      :categories="categories"
      :is-categories-loading="isCategoriesLoading"
      :categories-load-error="categoriesLoadError"
      @close="closeBudgetModal"
      @submit="saveBudget"
      @update-field="handleBudgetFormFieldUpdate"
    />

    <!-- Dialog konfirmasi hapus anggaran -->
    <ConfirmDialog
      :dialog="deleteDialog"
      :is-confirming="isDeleting"
      @close="cancelDeleteBudget"
      @confirm="confirmDeleteBudget"
    />

    <Transition name="budget-toast">
      <div v-if="toastMessage" class="budget-toast" role="status">
        <CheckCircle2 :size="17" />
        {{ toastMessage }}
      </div>
    </Transition>
  </div>
</template>

<style scoped>
/* Halaman utama */
.budget-main {
  min-width: 0;
  padding-top: 24px;
}

.budget-main .topbar {
  height: 24px;
  margin-bottom: 16px;
  justify-content: flex-end;
}

.budget-main .topbar-actions {
  gap: 9px;
}

/* Tombol navigasi mobile (tampil saat sidebar menjadi off-canvas) */
.menu-button {
  display: none;
  width: 44px;
  height: 44px;
  place-items: center;
  border: 1px solid #e3ebe7;
  border-radius: 10px;
  background: #fff;
  color: #35574d;
  cursor: pointer;
}

/* Status offline */
.offline-banner {
  margin-bottom: 14px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #fff0d9;
  color: #8a560c;
  font-size: 12px;
}

/* Loading dan error state */
.budget-state {
  display: flex;
  min-height: 260px;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: #87958f;
  font-size: 12px;
}

.budget-loading-icon {
  animation: budget-spin 1s linear infinite;
}

.budget-error {
  flex-direction: column;
}

.budget-error button {
  padding: 8px 13px;
  border: 0;
  border-radius: 8px;
  background: #078b79;
  color: #fff;
  font-size: 11px;
  cursor: pointer;
}

/* Footer */
.budget-footer {
  padding: 18px 0 5px;
  color: #a1adb5;
  font-size: 10px;
  text-align: right;
}

/* Toast */
.budget-toast {
  position: fixed;
  z-index: 120;
  right: 24px;
  bottom: 22px;
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: min(390px, calc(100vw - 32px));
  padding: 12px 15px;
  border: 1px solid #dcefe8;
  border-radius: 10px;
  background: #fff;
  color: #35574d;
  box-shadow: 0 10px 30px rgb(23 45 42 / 13%);
  font-size: 11px;
}

.budget-toast svg {
  flex: 0 0 auto;
  color: #079c8d;
}

.budget-toast-enter-active,
.budget-toast-leave-active {
  transition: opacity 0.18s ease, transform 0.18s ease;
}

.budget-toast-enter-from,
.budget-toast-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

/* Tablet & ponsel: sidebar off-canvas -> tombol menu tampil.
   Samakan breakpoint ini dengan breakpoint sidebar di CSS global. */
@media (max-width: 900px) {
  .menu-button {
    display: grid;
  }

  .budget-main .topbar {
    height: auto;
    margin-bottom: 18px;
    justify-content: space-between;
  }
}

@media (max-width: 700px) {
  .budget-main {
    padding-top: max(17px, env(safe-area-inset-top));
    padding-bottom: calc(16px + env(safe-area-inset-bottom));
  }

  .budget-footer {
    text-align: center;
  }

  .budget-toast {
    right: 14px;
    bottom: calc(14px + env(safe-area-inset-bottom));
    left: 14px;
    max-width: none;
  }
}

@media (max-width: 480px) {
  .budget-main .profile-name {
    display: none;
  }
}

/* Aksesibilitas: kurangi animasi */
@media (prefers-reduced-motion: reduce) {
  .budget-loading-icon {
    animation: none;
  }

  .budget-toast-enter-active,
  .budget-toast-leave-active {
    transition: none;
  }
}

@keyframes budget-spin {
  to {
    transform: rotate(360deg);
  }
}
</style>