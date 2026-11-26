<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import {
  Home, ArrowLeftRight, TrendingUp, PieChart, Target, FileText, User,
  LogOut, Bell, Menu, X, Sparkles, ArrowUpRight, Plus, ChevronLeft,
  ChevronRight, ChevronsUpDown, ArrowDown, ArrowUp, CalendarDays, Tag,
  ChevronDown, AlignLeft, Utensils, Heart, BookOpen, Wallet, Coffee, Ellipsis,
} from 'lucide-vue-next'

import api, { initializeCsrf } from '../api/http'
import {
  getTransactions,
  getTransactionCategories,
  createTransaction,
  createTransactionCategory,
} from '../api/transactions'
import { clearPreloadedDashboard } from '../api/dashboard'

const router = useRouter()

/* ---------- Static data ---------- */
const navItems = [
  { label: 'Dashboard', icon: Home, route: 'dashboard' },
  { label: 'Transaksi', icon: ArrowLeftRight, route: 'transactions' },
  { label: 'Analisis', icon: TrendingUp, route: 'analysis' },
  { label: 'Anggaran', icon: PieChart },
  { label: 'Target Tabungan', icon: Target },
  { label: 'Laporan', icon: FileText },
  { label: 'Profile', icon: User },
]

const filters = [
  { label: 'Semua', value: 'all' },
  { label: 'Pengeluaran', value: 'expense' },
  { label: 'Pemasukan', value: 'income' },
]

const categoryIconOptions = [
  { value: 'utensils', label: 'Alat makan', component: Utensils },
  { value: 'heart', label: 'Hati', component: Heart },
  { value: 'book-open', label: 'Buku', component: BookOpen },
  { value: 'wallet', label: 'Dompet', component: Wallet },
  { value: 'coffee', label: 'Kopi', component: Coffee },
  { value: 'ellipsis', label: 'Lainnya', component: Ellipsis },
]

const categoryIconComponents = {
  utensils: Utensils,
  heart: Heart,
  'book-open': BookOpen,
  wallet: Wallet,
  coffee: Coffee,
  ellipsis: Ellipsis,
}

// Warna badge kategori (sesuai Figma): [background, teks]
const expenseTones = [
  ['#fee9ec', '#e11d48'],
  ['#e8f0ff', '#2563eb'],
  ['#fff1d6', '#d97706'],
  ['#fde8f3', '#db2777'],
  ['#ffeedd', '#ea580c'],
]
const incomeTone = ['#e2f8ee', '#059669']
const savingTone = ['#e8f0ff', '#2563eb']

// Warna ikon kategori di dropdown & pemilih ikon (sesuai Figma)
const iconTones = {
  utensils: ['#dff5ef', '#0d9488'],
  heart: ['#fde8f3', '#ec4899'],
  'book-open': ['#e6e8fd', '#6366f1'],
  wallet: ['#e3efff', '#3b82f6'],
  coffee: ['#fff1d6', '#f59e0b'],
  ellipsis: ['#eef1f3', '#64748b'],
}

/* ---------- State ---------- */
const activeFilter = ref('all')
const transactions = ref([])
const userName = ref('Pengguna Arusly')
const mobileMenuOpen = ref(false)
const isLoading = ref(false)
const hasLoadError = ref(false)
const isLoggingOut = ref(false)

const currentPage = ref(1)
const lastPage = ref(1)
const total = ref(0)
const perPage = 10

const toastMessage = ref('')
let toastTimer
let requestVersion = 0

function getLocalDate() {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date())

  const values = Object.fromEntries(parts.map(({ type, value }) => [type, value]))
  return `${values.year}-${values.month}-${values.day}`
}

const maxDate = ref(getLocalDate())

const showTransactionModal = ref(false)
const categoryOptions = ref([])
const categoriesLoading = ref(false)
const categoryLoadError = ref('')
const categoryDropdownOpen = ref(false)

const isSavingTransaction = ref(false)
const transactionErrors = ref({})
const submissionAttempt = ref(null)
const submissionUncertain = ref(false)

const transactionForm = ref({
  type: 'expense',
  amount: '',
  category_id: '',
  transaction_date: getLocalDate(),
  description: '',
})

const showCategoryModal = ref(false)
const isSavingCategory = ref(false)
const categoryErrors = ref({})
const categoryForm = ref({ name: '', type: 'expense', icon: 'utensils' })

/* ---------- Computed ---------- */
const selectedCategory = computed(() => (
  categoryOptions.value.find(
    (item) => Number(item.id) === Number(transactionForm.value.category_id),
  ) || null
))

const userInitials = computed(() => {
  const parts = userName.value.trim().split(/\s+/).filter(Boolean)
  return parts.slice(0, 2).map((part) => part[0].toUpperCase()).join('') || 'A'
})

const firstItem = computed(() => (
  total.value === 0 ? 0 : (currentPage.value - 1) * perPage + 1
))

const lastItem = computed(() => Math.min(currentPage.value * perPage, total.value))

/* ---------- Helpers ---------- */
function showToast(message) {
  toastMessage.value = message
  window.clearTimeout(toastTimer)
  toastTimer = window.setTimeout(() => {
    toastMessage.value = ''
  }, 2800)
}

function formatRupiah(value) {
  const amount = Number(value ?? 0)
  if (!Number.isFinite(amount)) return 'Rp 0'
  return `Rp ${new Intl.NumberFormat('id-ID').format(amount)}`
}

function formatDate(value) {
  if (!value) return '—'

  const date = new Date(`${value}T00:00:00`)
  if (Number.isNaN(date.getTime())) return value

  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(date)
}

function categoryName(item) {
  if (item.category?.name) return item.category.name
  if (item.savings_goal?.name) return item.savings_goal.name
  return item.type === 'saving' ? 'Tabungan' : 'Tanpa Kategori'
}

function transactionLabel(item) {
  if (item.type === 'income') return 'Pemasukan'
  if (item.type === 'expense') return 'Pengeluaran'
  return item.saving_action === 'deposit' ? 'Setor Tabungan' : 'Tarik Tabungan'
}

function isPositive(item) {
  return item.type === 'income'
    || (item.type === 'saving' && item.saving_action === 'deposit')
}

function transactionAmount(item) {
  const prefix = isPositive(item) ? '+' : '−'
  return `${prefix} ${formatRupiah(item.amount)}`
}

function rowIcon(item) {
  if (item.type === 'saving') return Wallet
  return categoryIconComponents[item.category?.icon] || Tag
}

function rowTone(item) {
  let tone = incomeTone

  if (item.type === 'saving') tone = savingTone
  else if (item.type !== 'income') {
    tone = expenseTones[Number(item.category?.id ?? item.category_id ?? 0) % expenseTones.length]
  }

  return { '--tone-bg': tone[0], '--tone-fg': tone[1] }
}

function iconTone(icon) {
  const tone = iconTones[icon] || ['#e3efff', '#3b82f6']
  return { '--tone-bg': tone[0], '--tone-fg': tone[1] }
}

/* ---------- Data loading ---------- */
async function loadTransactions(page = 1) {
  const version = ++requestVersion

  isLoading.value = true
  hasLoadError.value = false

  try {
    const response = await getTransactions({
      type: activeFilter.value,
      page,
      perPage,
    })

    if (version !== requestVersion) return

    if (!Array.isArray(response?.data)) {
      throw new Error('Format data transaksi tidak sesuai.')
    }

    transactions.value = response.data
    currentPage.value = Number(response.current_page ?? page)
    lastPage.value = Number(response.last_page ?? 1)
    total.value = Number(response.total ?? response.data.length)
  } catch (error) {
    if (version !== requestVersion) return

    transactions.value = []
    hasLoadError.value = true

    if (error.response?.status !== 401) {
      showToast('Data transaksi belum berhasil dimuat.')
    }
  } finally {
    if (version === requestVersion) isLoading.value = false
  }
}

async function loadUser() {
  try {
    const response = await api.get('/api/auth/me')
    userName.value = response.data?.data?.name || 'Pengguna Arusly'
  } catch {
    // Session errors are handled by the shared Axios interceptor.
  }
}

let categoryRequestVersion = 0

async function loadCategoryOptions(type) {
  const version = ++categoryRequestVersion

  categoriesLoading.value = true
  categoryLoadError.value = ''
  categoryOptions.value = []

  try {
    const data = await getTransactionCategories(type)
    if (version !== categoryRequestVersion) return
    categoryOptions.value = data
  } catch {
    if (version !== categoryRequestVersion) return
    categoryLoadError.value = 'Kategori belum berhasil dimuat. Silakan coba kembali.'
  } finally {
    if (version === categoryRequestVersion) categoriesLoading.value = false
  }
}

/* ---------- Category modal ---------- */
function openCategoryModal() {
  categoryForm.value = {
    name: '',
    type: transactionForm.value.type,
    icon: 'utensils',
  }

  categoryErrors.value = {}
  categoryDropdownOpen.value = false
  showCategoryModal.value = true
}

function closeCategoryModal() {
  if (isSavingCategory.value) return

  showCategoryModal.value = false
  categoryErrors.value = {}
  categoryDropdownOpen.value = true
}

function clearCategoryError(field) {
  delete categoryErrors.value[field]
}

function validateCategoryForm() {
  const errors = {}
  const name = categoryForm.value.name.trim()

  if (!name) {
    errors.name = 'Nama kategori wajib diisi.'
  } else if (name.length > 100) {
    errors.name = 'Nama kategori maksimal 100 karakter.'
  }

  if (!['income', 'expense'].includes(categoryForm.value.type)) {
    errors.type = 'Jenis transaksi tidak valid.'
  }

  if (!categoryIconOptions.some((item) => item.value === categoryForm.value.icon)) {
    errors.icon = 'Silakan pilih ikon kategori.'
  }

  categoryErrors.value = errors
  return Object.keys(errors).length === 0
}

async function submitCategory() {
  if (isSavingCategory.value) return
  if (!validateCategoryForm()) return

  isSavingCategory.value = true

  const payload = {
    name: categoryForm.value.name.trim(),
    type: categoryForm.value.type,
    icon: categoryForm.value.icon,
  }

  try {
    const category = await createTransactionCategory(payload)
    const matchesTransactionType = category.type === transactionForm.value.type

    if (matchesTransactionType) {
      categoryOptions.value = [...categoryOptions.value, category]
        .sort((a, b) => a.name.localeCompare(b.name, 'id'))

      transactionForm.value.category_id = category.id
      categoryDropdownOpen.value = false
    } else {
      categoryDropdownOpen.value = true
    }

    showCategoryModal.value = false
    categoryErrors.value = {}

    showToast(
      matchesTransactionType
        ? 'Kategori berhasil ditambahkan dan dipilih.'
        : 'Kategori berhasil dibuat. Ubah jenis transaksi untuk menggunakannya.',
    )
  } catch (error) {
    if (error.response?.status === 422) {
      const serverErrors = error.response?.data?.errors || {}

      categoryErrors.value = Object.fromEntries(
        Object.entries(serverErrors).map(([field, messages]) => [
          field,
          Array.isArray(messages) ? messages[0] : messages,
        ]),
      )

      showToast('Periksa kembali data kategori.')
    } else {
      showToast('Kategori belum berhasil disimpan. Silakan coba kembali.')
    }
  } finally {
    isSavingCategory.value = false
  }
}

/* ---------- Transaction modal ---------- */
watch(
  [showTransactionModal, () => transactionForm.value.type],
  ([isOpen, type]) => {
    if (isOpen) {
      transactionForm.value.category_id = ''
      categoryDropdownOpen.value = false
      transactionErrors.value = {}
      loadCategoryOptions(type)
    }
  },
)

function openTransactionModal() {
  if (submissionUncertain.value) {
    showToast('Selesaikan percobaan pengiriman sebelumnya terlebih dahulu.')
    return
  }

  maxDate.value = getLocalDate()

  transactionForm.value = {
    type: 'expense',
    amount: '',
    category_id: '',
    transaction_date: maxDate.value,
    description: '',
  }

  transactionErrors.value = {}
  categoryDropdownOpen.value = false
  submissionAttempt.value = null
  showTransactionModal.value = true
}

function closeTransactionModal() {
  if (isSavingTransaction.value) return

  if (submissionUncertain.value) {
    showToast('Hasil pengiriman belum terkonfirmasi. Coba kirim ulang data yang sama terlebih dahulu.')
    return
  }

  showTransactionModal.value = false
  categoryDropdownOpen.value = false
  transactionErrors.value = {}
}

function selectTransactionCategory(category) {
  transactionForm.value.category_id = category.id
  categoryDropdownOpen.value = false
  delete transactionErrors.value.category_id
}

function clearTransactionError(field) {
  delete transactionErrors.value[field]
}

function onAmountInput(event) {
  transactionForm.value.amount = event.target.value.replace(/\D/g, '').slice(0, 13)
  clearTransactionError('amount')
}

function validateTransactionForm() {
  const form = transactionForm.value
  const errors = {}
  const amount = Number(form.amount)

  if (!form.amount) {
    errors.amount = 'Nominal wajib diisi.'
  } else if (!Number.isSafeInteger(amount) || amount < 1 || amount > 1_000_000_000_000) {
    errors.amount = 'Nominal harus berupa bilangan bulat positif maksimal Rp1 triliun.'
  }

  if (!form.category_id) errors.category_id = 'Silakan pilih kategori.'
  if (!form.transaction_date) errors.transaction_date = 'Tanggal transaksi wajib diisi.'

  if (!form.description.trim()) {
    errors.description = 'Keterangan wajib diisi.'
  } else if (form.description.trim().length > 150) {
    errors.description = 'Keterangan maksimal 150 karakter.'
  }

  transactionErrors.value = errors
  return Object.keys(errors).length === 0
}

async function submitTransaction() {
  if (isSavingTransaction.value) return

  if (!validateTransactionForm()) {
    showToast('Periksa kembali isian transaksi.')
    return
  }

  const form = transactionForm.value

  const payload = {
    type: form.type,
    category_id: Number(form.category_id),
    amount: Number(form.amount),
    transaction_date: form.transaction_date,
    description: form.description.trim(),
  }

  const fingerprint = JSON.stringify(payload)

  // Retry with the same key and payload if the previous response
  // was uncertain. A different payload must use a different key.
  if (submissionAttempt.value && submissionAttempt.value.fingerprint !== fingerprint) {
    showToast('Jangan ubah data dahulu. Ulangi pengiriman dengan data yang sama.')
    return
  }

  if (!submissionAttempt.value) {
    if (!globalThis.crypto?.randomUUID) {
      showToast('Browser tidak mendukung pembuatan kunci transaksi.')
      return
    }

    submissionAttempt.value = {
      key: globalThis.crypto.randomUUID(),
      fingerprint,
    }
  }

  isSavingTransaction.value = true

  try {
    const result = await createTransaction(payload, submissionAttempt.value.key)
    const createdType = payload.type

    submissionAttempt.value = null
    submissionUncertain.value = false
    showTransactionModal.value = false
    categoryDropdownOpen.value = false

    if (activeFilter.value !== 'all' && activeFilter.value !== createdType) {
      activeFilter.value = 'all'
    } else {
      await loadTransactions(1)
    }

    showToast(
      result.replayed
        ? 'Transaksi sebelumnya sudah berhasil disimpan.'
        : 'Transaksi berhasil disimpan.',
    )
  } catch (error) {
    const status = error.response?.status

    if (status === 422) {
      submissionAttempt.value = null
      submissionUncertain.value = false

      const serverErrors = error.response?.data?.errors || {}

      transactionErrors.value = Object.fromEntries(
        Object.entries(serverErrors).map(([field, messages]) => [
          field,
          Array.isArray(messages) ? messages[0] : messages,
        ]),
      )

      showToast('Transaksi belum tersimpan. Periksa kembali isian.')
    } else if (status === 409) {
      submissionAttempt.value = null
      submissionUncertain.value = false
      showToast('Terjadi konflik kunci transaksi. Silakan kirim ulang.')
    } else if (status !== 401) {
      submissionUncertain.value = true
      showToast('Respons belum terkonfirmasi. Tekan Simpan lagi tanpa mengubah data.')
    }
  } finally {
    isSavingTransaction.value = false
  }
}

/* ---------- Navigation & auth ---------- */
function handleNavigation(item) {
  mobileMenuOpen.value = false

  if (item.route) {
    router.push({ name: item.route })
    return
  }

  showToast(`Menu ${item.label} belum diintegrasikan.`)
}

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

    showToast('Logout belum berhasil. Periksa koneksi.')
  } finally {
    isLoggingOut.value = false
  }
}

watch(activeFilter, () => loadTransactions(1))

// Kunci scroll halaman saat modal/menu mobile terbuka.
// Wajib dilepas saat unmount agar tidak "nyangkut" ketika pindah halaman (SPA).
const isOverlayOpen = computed(() => (
  showTransactionModal.value || showCategoryModal.value || mobileMenuOpen.value
))

watch(isOverlayOpen, (open) => {
  document.body.style.overflow = open ? 'hidden' : ''
})

onMounted(() => {
  loadTransactions(1)
  loadUser()
})

onBeforeUnmount(() => {
  requestVersion++
  window.clearTimeout(toastTimer)
  document.body.style.overflow = ''
})
</script>

<template>
  <div class="app-shell">
    <div
      v-if="mobileMenuOpen"
      class="mobile-backdrop"
      @click="mobileMenuOpen = false"
    ></div>

    <aside class="sidebar" :class="{ 'sidebar-open': mobileMenuOpen }">
      <div class="brand">
        <svg class="brand-mark" viewBox="0 0 42 32" fill="none" aria-hidden="true">
          <path d="M3 12.7C9.1 12.7 12.3 4 20 4c6.1 0 8.9 7.4 18.5 7.4" stroke="#069c86" stroke-width="7" stroke-linecap="round" />
          <path d="M3 22.2c6.1 0 9.3-8.5 17-8.5 6.1 0 8.9 7.4 18.5 7.4" stroke="#1caa91" stroke-width="7" stroke-linecap="round" />
          <path d="M3 28c5.5 0 8.1-5 13.1-6.9" stroke="#65cbb7" stroke-width="5" stroke-linecap="round" />
        </svg>

        <span>Arusly</span>

        <button class="close-sidebar" aria-label="Tutup menu" @click="mobileMenuOpen = false">
          <X :size="19" />
        </button>
      </div>

      <nav class="navigation" aria-label="Navigasi utama">
        <button
          v-for="item in navItems"
          :key="item.label"
          class="nav-link"
          :class="{ 'nav-active': item.label === 'Transaksi' }"
          @click="handleNavigation(item)"
        >
          <component :is="item.icon" :size="18" :stroke-width="1.8" />
          <span>{{ item.label }}</span>
        </button>

        <button class="nav-link nav-logout" :disabled="isLoggingOut" @click="handleLogout">
          <LogOut :size="18" :stroke-width="1.8" />
          <span>{{ isLoggingOut ? 'Keluar...' : 'Keluar' }}</span>
        </button>
      </nav>

      <div class="sidebar-tip">
        <div class="tip-icon"><Sparkles :size="17" /></div>

        <p>Kelola keuangan hari ini, untuk masa depan yang lebih baik.</p>

        <button
          aria-label="Baca tips"
          @click="showToast('Catat transaksi secara rutin agar laporan akurat.')"
        >
          <ArrowUpRight :size="15" />
        </button>
      </div>
    </aside>

    <main class="main-content transactions-main">
      <header class="transactions-topbar">
        <button class="mobile-menu-button" aria-label="Buka menu" @click="mobileMenuOpen = true">
          <Menu :size="21" />
        </button>

        <h1>Transaksi</h1>

        <div class="topbar-actions">
          <button
            class="notification-button"
            aria-label="Notifikasi"
            @click="showToast('Belum ada notifikasi baru.')"
          >
            <Bell :size="17" />
          </button>

          <div class="profile-button">
            <span class="avatar">{{ userInitials }}</span>
            <span class="profile-name">{{ userName }}</span>
          </div>
        </div>
      </header>

      <section class="transactions-toolbar">
        <div class="transactions-tabs" role="group" aria-label="Filter transaksi">
          <button
            v-for="filter in filters"
            :key="filter.value"
            class="transactions-tab"
            :class="{ selected: activeFilter === filter.value }"
            :aria-pressed="activeFilter === filter.value"
            :disabled="isLoading"
            @click="activeFilter = filter.value"
          >
            {{ filter.label }}
          </button>
        </div>

        <button class="add-transaction-button" @click="openTransactionModal">
          <Plus :size="15" />
          <span>Tambah Transaksi</span>
        </button>
      </section>

      <section class="transactions-panel">
        <div class="transactions-table-scroll">
          <table class="transactions-list-table">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>Keterangan</th>
                <th>Kategori</th>
                <th class="amount-heading">Jumlah</th>
                <th class="action-heading">Aksi</th>
              </tr>
            </thead>

            <tbody>
              <tr v-for="item in transactions" :key="item.id">
                <td class="transaction-date">{{ formatDate(item.transaction_date) }}</td>

                <td class="transaction-description">
                  <div class="description-cell" :style="rowTone(item)">
                    <span class="row-icon">
                      <component :is="rowIcon(item)" :size="14" />
                    </span>

                    <div>
                      <strong>{{ item.description || '—' }}</strong>
                      <span>{{ transactionLabel(item) }}</span>
                    </div>
                  </div>
                </td>

                <td class="transaction-category">
                  <span class="category-badge" :style="rowTone(item)">
                    {{ categoryName(item) }}
                  </span>
                </td>

                <td
                  class="transaction-amount"
                  :class="isPositive(item) ? 'amount-positive' : 'amount-negative'"
                >
                  {{ transactionAmount(item) }}
                </td>

                <td class="transaction-action">
                  <button
                    type="button"
                    class="row-action"
                    aria-label="Aksi belum tersedia"
                    @click="showToast('Aksi transaksi belum tersedia.')"
                  >
                    <ChevronsUpDown :size="12" />
                    <ChevronRight :size="14" />
                  </button>
                </td>
              </tr>

              <tr v-if="isLoading">
                <td colspan="5" class="table-message">Memuat transaksi...</td>
              </tr>

              <tr v-else-if="hasLoadError">
                <td colspan="5" class="table-message error-message">
                  Transaksi belum berhasil dimuat.
                  <button @click="loadTransactions(currentPage)">Coba lagi</button>
                </td>
              </tr>

              <tr v-else-if="transactions.length === 0">
                <td colspan="5" class="table-message">
                  Belum ada transaksi untuk filter ini.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="transactions-pagination">
          <span>Menampilkan {{ firstItem }}–{{ lastItem }} dari {{ total }} transaksi</span>

          <div class="pagination-actions">
            <button
              aria-label="Halaman sebelumnya"
              :disabled="currentPage <= 1 || isLoading"
              @click="loadTransactions(currentPage - 1)"
            >
              <ChevronLeft :size="17" />
            </button>

            <span>{{ currentPage }} / {{ lastPage }}</span>

            <button
              aria-label="Halaman berikutnya"
              :disabled="currentPage >= lastPage || isLoading"
              @click="loadTransactions(currentPage + 1)"
            >
              <ChevronRight :size="17" />
            </button>
          </div>
        </div>
      </section>

      <footer class="page-footer">
        © 2026 Arusly · Kelola keuangan dengan lebih bijak.
      </footer>
    </main>

    <!-- Modal Tambah Transaksi -->
    <Transition name="modal-fade">
      <div
        v-if="showTransactionModal"
        class="transaction-modal-backdrop"
        @click.self="closeTransactionModal"
      >
        <section
          class="transaction-modal"
          role="dialog"
          aria-modal="true"
          aria-labelledby="transaction-modal-title"
          @click="categoryDropdownOpen = false"
        >
          <header class="transaction-modal-header">
            <div>
              <h2 id="transaction-modal-title">Tambah Transaksi</h2>
              <p>Catat {{ transactionForm.type === 'expense' ? 'pengeluaran' : 'pemasukan' }} keuanganmu.</p>
            </div>

            <button
              type="button"
              class="modal-close-button"
              aria-label="Tutup modal"
              :disabled="isSavingTransaction || submissionUncertain"
              @click="closeTransactionModal"
            >
              <X :size="19" />
            </button>
          </header>

          <div class="transaction-type-switch">
            <button
              type="button"
              class="transaction-type-option"
              :class="{ active: transactionForm.type === 'expense' }"
              :disabled="isSavingTransaction"
              @click="transactionForm.type = 'expense'"
            >
              <ArrowDown :size="15" />
              Pengeluaran
            </button>

            <button
              type="button"
              class="transaction-type-option"
              :class="{ active: transactionForm.type === 'income' }"
              :disabled="isSavingTransaction"
              @click="transactionForm.type = 'income'"
            >
              <ArrowUp :size="15" />
              Pemasukan
            </button>
          </div>

          <div
            class="transaction-form-fields"
            :class="transactionForm.type === 'income' ? 'income-layout' : 'expense-layout'"
          >
            <!-- Nominal -->
            <div class="modal-form-field field-amount">
              <label for="transaction-amount">Nominal</label>

              <div class="modal-input amount-input">
                <span class="amount-prefix">Rp</span>

                <input
                  id="transaction-amount"
                  type="text"
                  inputmode="numeric"
                  maxlength="13"
                  autocomplete="off"
                  placeholder="Masukkan nominal"
                  :value="transactionForm.amount"
                  :disabled="isSavingTransaction"
                  @input="onAmountInput"
                />
              </div>

              <span v-if="transactionErrors.amount" class="field-error">
                {{ transactionErrors.amount }}
              </span>
            </div>

            <!-- Tanggal -->
            <div class="modal-form-field field-date">
              <label for="transaction-date">Tanggal</label>

              <div class="modal-input date-input">
                <CalendarDays :size="15" />

                <input
                  id="transaction-date"
                  v-model="transactionForm.transaction_date"
                  type="date"
                  :max="maxDate"
                  :disabled="isSavingTransaction"
                  @change="clearTransactionError('transaction_date')"
                />
              </div>

              <span v-if="transactionErrors.transaction_date" class="field-error">
                {{ transactionErrors.transaction_date }}
              </span>
            </div>

            <!-- Kategori -->
            <div class="modal-form-field field-category">
              <label>Kategori</label>

              <div class="category-select-wrapper" @click.stop>
                <button
                  type="button"
                  class="modal-input category-select"
                  :aria-expanded="categoryDropdownOpen"
                  :disabled="categoriesLoading || isSavingTransaction"
                  @click="categoryDropdownOpen = !categoryDropdownOpen"
                >
                  <component
                    :is="categoryIconComponents[selectedCategory?.icon] || Tag"
                    :size="15"
                  />

                  <span :class="{ 'placeholder-text': !selectedCategory }">
                    {{ selectedCategory?.name || 'Pilih kategori' }}
                  </span>

                  <ChevronDown
                    class="category-chevron"
                    :class="{ rotated: categoryDropdownOpen }"
                    :size="16"
                  />
                </button>

                <div v-if="categoryDropdownOpen" class="category-dropdown-panel">
                  <div class="category-dropdown-header">
                    <strong>
                      Kategori {{ transactionForm.type === 'expense' ? 'Pengeluaran' : 'Pemasukan' }}
                    </strong>

                    <button
                      type="button"
                      :disabled="isSavingTransaction || isSavingCategory"
                      @click.stop="openCategoryModal"
                    >
                      + Tambah Kategori Baru
                    </button>
                  </div>

                  <div v-if="categoriesLoading" class="category-empty">
                    Memuat kategori...
                  </div>

                  <div v-else-if="categoryLoadError" class="category-empty error-message">
                    {{ categoryLoadError }}

                    <button type="button" @click="loadCategoryOptions(transactionForm.type)">
                      Coba lagi
                    </button>
                  </div>

                  <div v-else-if="categoryOptions.length === 0" class="category-empty">
                    Belum ada kategori aktif.
                  </div>

                  <template v-else>
                    <button
                      v-for="category in categoryOptions"
                      :key="category.id"
                      type="button"
                      class="category-option"
                      :class="{
                        'category-option-selected':
                          Number(transactionForm.category_id) === Number(category.id),
                      }"
                      @click="selectTransactionCategory(category)"
                    >
                      <span class="category-option-icon" :style="iconTone(category.icon)">
                        <component :is="categoryIconComponents[category.icon] || Tag" :size="14" />
                      </span>

                      <span>{{ category.name }}</span>

                      <span
                        v-if="Number(transactionForm.category_id) === Number(category.id)"
                        class="category-selected-check"
                      >
                        ✓
                      </span>
                    </button>
                  </template>

                  <button
                    type="button"
                    class="category-add-card"
                    :disabled="isSavingTransaction || isSavingCategory"
                    @click.stop="openCategoryModal"
                  >
                    <span class="category-add-icon"><Plus :size="12" /></span>
                    <span class="category-add-text">
                      <strong>Tambah Kategori Baru</strong>
                      <small>Buat kategori sesuai kebutuhanmu</small>
                    </span>
                    <ChevronRight :size="14" />
                  </button>
                </div>
              </div>

              <span v-if="transactionErrors.category_id" class="field-error">
                {{ transactionErrors.category_id }}
              </span>
            </div>

            <!-- Keterangan -->
            <div class="modal-form-field field-description">
              <label for="transaction-description">Keterangan</label>

              <div class="modal-input description-input">
                <AlignLeft :size="15" />

                <textarea
                  id="transaction-description"
                  v-model="transactionForm.description"
                  rows="1"
                  maxlength="150"
                  :placeholder="transactionForm.type === 'expense'
                    ? 'Contoh: Makan siang'
                    : 'Contoh: Gaji bulan November'"
                  :disabled="isSavingTransaction"
                  @input="clearTransactionError('description')"
                  @keydown.enter.prevent
                ></textarea>
              </div>

              <span v-if="transactionErrors.description" class="field-error">
                {{ transactionErrors.description }}
              </span>
            </div>
          </div>

          <p v-if="submissionUncertain" class="submission-warning">
            Pengiriman sebelumnya belum terkonfirmasi. Kirim ulang data yang sama
            agar sistem dapat memeriksa hasilnya tanpa membuat transaksi ganda.
          </p>

          <footer class="transaction-modal-actions">
            <button
              type="button"
              class="modal-cancel-button"
              :disabled="isSavingTransaction || submissionUncertain"
              @click="closeTransactionModal"
            >
              Batal
            </button>

            <button
              type="button"
              class="modal-submit-button"
              :disabled="isSavingTransaction || categoriesLoading"
              @click="submitTransaction"
            >
              <Plus v-if="!isSavingTransaction" :size="16" />
              {{ isSavingTransaction ? 'Menyimpan...' : 'Simpan Transaksi' }}
            </button>
          </footer>
        </section>
      </div>
    </Transition>

    <!-- Modal Tambah Kategori -->
    <Transition name="modal-fade">
      <div
        v-if="showCategoryModal"
        class="transaction-modal-backdrop category-create-backdrop"
        @click.self="closeCategoryModal"
      >
        <section
          class="transaction-modal category-create-modal"
          role="dialog"
          aria-modal="true"
          aria-labelledby="category-modal-title"
        >
          <header class="transaction-modal-header">
            <div>
              <h2 id="category-modal-title">Tambah Kategori Baru</h2>
              <p>Buat kategori untuk mengelompokkan transaksi.</p>
            </div>

            <button
              type="button"
              class="modal-close-button"
              aria-label="Tutup modal"
              :disabled="isSavingCategory"
              @click="closeCategoryModal"
            >
              <X :size="19" />
            </button>
          </header>

          <form class="category-create-form" @submit.prevent="submitCategory">
            <div class="modal-form-field">
              <label for="category-name">Nama kategori</label>

              <div class="modal-input">
                <input
                  id="category-name"
                  v-model="categoryForm.name"
                  type="text"
                  maxlength="100"
                  placeholder="Contoh: Perawatan Diri"
                  autocomplete="off"
                  :disabled="isSavingCategory"
                  @input="clearCategoryError('name')"
                />
              </div>

              <span v-if="categoryErrors.name" class="field-error">
                {{ categoryErrors.name }}
              </span>
            </div>

            <div class="modal-form-field">
              <label>Jenis transaksi</label>

              <div class="type-radio-group" role="radiogroup">
                <label class="type-radio">
                  <input
                    v-model="categoryForm.type"
                    type="radio"
                    value="expense"
                    :disabled="isSavingCategory"
                    @change="clearCategoryError('type')"
                  />
                  <span>Pengeluaran</span>
                </label>

                <label class="type-radio">
                  <input
                    v-model="categoryForm.type"
                    type="radio"
                    value="income"
                    :disabled="isSavingCategory"
                    @change="clearCategoryError('type')"
                  />
                  <span>Pemasukan</span>
                </label>
              </div>

              <span v-if="categoryErrors.type" class="field-error">
                {{ categoryErrors.type }}
              </span>
            </div>

            <div class="modal-form-field">
              <label>Pilih ikon</label>

              <div class="category-icon-grid">
                <button
                  v-for="option in categoryIconOptions"
                  :key="option.value"
                  type="button"
                  class="category-icon-option"
                  :class="{ active: categoryForm.icon === option.value }"
                  :aria-label="option.label"
                  :aria-pressed="categoryForm.icon === option.value"
                  :title="option.label"
                  :style="iconTone(option.value)"
                  :disabled="isSavingCategory"
                  @click="categoryForm.icon = option.value; clearCategoryError('icon')"
                >
                  <component :is="option.component" :size="14" />
                </button>
              </div>

              <span v-if="categoryErrors.icon" class="field-error">
                {{ categoryErrors.icon }}
              </span>
            </div>

            <footer class="transaction-modal-actions">
              <button
                type="button"
                class="modal-cancel-button"
                :disabled="isSavingCategory"
                @click="closeCategoryModal"
              >
                Batal
              </button>

              <button type="submit" class="modal-submit-button" :disabled="isSavingCategory">
                <Plus v-if="!isSavingCategory" :size="16" />
                {{ isSavingCategory ? 'Menyimpan...' : 'Simpan Kategori' }}
              </button>
            </footer>
          </form>
        </section>
      </div>
    </Transition>

    <Transition name="toast">
      <div v-if="toastMessage" class="toast-message">
        <span class="toast-check">✓</span>
        {{ toastMessage }}
      </div>
    </Transition>
  </div>
</template>

<style scoped>
/* ===== Topbar ===== */
.transactions-topbar {
  height: 45px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 30px;
}

.transactions-topbar h1 {
  margin: 0;
  color: #0f1f24;
  font: 700 26px 'Plus Jakarta Sans', sans-serif;
  letter-spacing: -.5px;
}

/* ===== Toolbar ===== */
.transactions-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 22px;
}

.transactions-tabs {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px;
  border-radius: 999px;
  background: #eef3f2;
}

.transactions-tab {
  min-width: 82px;
  min-height: 26px;
  padding: 4px 16px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #4b6577;
  font-size: 11px;
  font-weight: 500;
  transition: background .18s, color .18s;
}

.transactions-tab.selected {
  background: #0a7c71;
  color: #fff;
  font-weight: 600;
}

.transactions-tab:disabled {
  cursor: wait;
  opacity: .7;
}

.add-transaction-button {
  min-height: 32px;
  padding: 6px 16px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border: 0;
  border-radius: 999px;
  background: #0a7c71;
  color: #fff;
  font-size: 11px;
  font-weight: 600;
  white-space: nowrap;
}

.add-transaction-button:hover {
  background: #086a61;
}

/* ===== Table (tanpa kartu/border, sesuai Figma) ===== */
.transactions-panel {
  min-width: 0;
  background: transparent;
}

.transactions-table-scroll {
  width: 100%;
  overflow-x: auto;
}

.transactions-list-table {
  width: 100%;
  min-width: 720px;
  border-collapse: collapse;
  table-layout: fixed;
  text-align: left;
}

.transactions-list-table th {
  height: 56px;
  padding: 12px;
  color: #94a3b8;
  font-size: 14px;
  font-weight: 600;
}

.transactions-list-table td {
  height: 48px;
  padding: 8px 12px;
  border-top: 1px solid #e6ecec;
  color: #64748b;
  font-size: 12px;
  vertical-align: middle;
}

.transactions-list-table th:nth-child(1) { width: 17%; }
.transactions-list-table th:nth-child(2) { width: 27%; }
.transactions-list-table th:nth-child(3) { width: 22%; }
.transactions-list-table th:nth-child(4) { width: 20%; }
.transactions-list-table th:nth-child(5) { width: 14%; }

.transaction-date {
  white-space: nowrap;
}

.description-cell {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.row-icon {
  width: 24px;
  height: 24px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: var(--tone-bg);
  color: var(--tone-fg);
}

.description-cell strong,
.description-cell span:not(.row-icon) {
  display: block;
  overflow-wrap: anywhere;
}

.description-cell strong {
  color: #1e293b;
  font-size: 12px;
  font-weight: 500;
}

.description-cell span:not(.row-icon) {
  margin-top: 1px;
  color: #a3b0bd;
  font-size: 9px;
}

.category-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--tone-bg);
  color: var(--tone-fg);
  font-size: 8px;
  font-weight: 600;
  white-space: nowrap;
}

.category-badge::before {
  content: '';
  width: 4px;
  height: 4px;
  border-radius: 50%;
  background: currentColor;
}

.amount-heading,
.transaction-amount,
.action-heading,
.transaction-action {
  text-align: right;
}

.transaction-amount {
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.amount-positive { color: #0aa77e !important; }
.amount-negative { color: #e11d48 !important; }

.row-action {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 4px;
  border: 0;
  background: transparent;
  color: #94a3b8;
}

.row-action:hover {
  color: #0a7c71;
}

.table-message {
  height: 120px !important;
  text-align: center;
  color: #94a3b8 !important;
}

.error-message {
  color: #d94b5e !important;
}

.error-message button {
  margin-left: 8px;
  border: 0;
  background: transparent;
  color: #078b76;
  font-weight: 700;
}

/* ===== Pagination ===== */
.transactions-pagination {
  min-height: 56px;
  padding: 12px 4px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  border-top: 1px solid #e6ecec;
  color: #94a3b8;
  font-size: 11px;
}

.pagination-actions {
  display: flex;
  align-items: center;
  gap: 12px;
  color: #4b6577;
  font-weight: 600;
}

.pagination-actions button {
  width: 30px;
  height: 30px;
  padding: 0;
  display: grid;
  place-items: center;
  border: 1px solid #e5ecee;
  border-radius: 8px;
  background: #fff;
  color: #526575;
}

.pagination-actions button:disabled {
  cursor: not-allowed;
  opacity: .4;
}

/* ===== Modal ===== */
.transaction-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px;
  background: rgba(36, 50, 60, .22);
}

.transaction-modal {
  width: min(560px, 100%);
  max-height: calc(100vh - 48px);
  max-height: calc(100dvh - 48px);
  padding: 24px;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 18px 45px rgba(15, 23, 42, .16);
}

.transaction-modal-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 15px;
  margin-bottom: 14px;
}

.transaction-modal-header h2 {
  margin: 0;
  color: #0f2a2a;
  font-size: 15px;
  font-weight: 700;
}

.transaction-modal-header p {
  margin: 3px 0 0;
  color: #8ba09e;
  font-size: 10px;
}

.modal-close-button {
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border: 0;
  background: transparent;
  color: #94a3b8;
}

.transaction-type-switch {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  width: fit-content;
  padding: 3px;
  margin-bottom: 16px;
  border: 1px solid #e3e9e8;
  border-radius: 999px;
}

.transaction-type-option {
  min-width: 96px;
  min-height: 28px;
  padding: 5px 14px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #516b7b;
  font-size: 10px;
  font-weight: 500;
}

.transaction-type-option.active {
  background: #078f7b;
  color: #fff;
}

.transaction-form-fields {
  display: grid;
  align-items: start;
  gap: 12px 20px;
}

.transaction-form-fields.expense-layout {
  grid-template-columns: minmax(0, 1fr);
  grid-template-areas: "amount" "category" "date" "description";
}

.transaction-form-fields.income-layout {
  grid-template-columns: repeat(2, minmax(0, 1fr));
  grid-template-areas:
    "amount date"
    "category description";
}

.field-amount { grid-area: amount; }
.field-category { grid-area: category; }
.field-date { grid-area: date; }
.field-description { grid-area: description; }

.modal-form-field {
  position: relative;
  min-width: 0;
}

.modal-form-field > label {
  display: block;
  margin-bottom: 6px;
  color: #334155;
  font-size: 10px;
  font-weight: 600;
}

.modal-input {
  width: 100%;
  height: 38px;
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 0 11px;
  border: 1px solid #e5ebec;
  border-radius: 8px;
  background: #fff;
  color: #334155;
  font-size: 11px;
}

.modal-input:focus-within {
  border-color: #0a9480;
  outline: 2px solid rgba(10, 148, 128, .09);
}

.amount-prefix {
  min-width: 26px;
  padding: 3px 6px;
  border-radius: 5px;
  background: #eef3f7;
  color: #526575;
  font-size: 10px;
  text-align: center;
}

.modal-input input,
.modal-input textarea {
  width: 100%;
  min-width: 0;
  padding: 0;
  border: 0;
  outline: none;
  background: transparent;
  color: #334155;
  font: inherit;
}

.modal-input input { height: 100%; }

.modal-input input::placeholder,
.modal-input textarea::placeholder { color: #9aabb8; }

.date-input > svg,
.category-select > svg,
.description-input > svg {
  flex-shrink: 0;
  color: #8da0ad;
}

.date-input input { color-scheme: light; }

.description-input {
  height: auto;
  min-height: 38px;
  align-items: flex-start;
  padding-top: 10px;
  padding-bottom: 10px;
}

.description-input textarea {
  flex: 1;
  align-self: stretch;
  height: auto;
  resize: none;
  line-height: 1.4;
}

.income-layout .description-input { min-height: 96px; }
.income-layout .description-input > svg { display: none; }

.category-select {
  justify-content: flex-start;
  text-align: left;
}

.category-select > span {
  flex: 1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.category-select .placeholder-text { color: #9aabb8; }

.category-select .category-chevron {
  margin-left: auto;
  transition: transform .18s;
}

.category-chevron.rotated { transform: rotate(180deg); }

.category-select-wrapper { position: relative; }

.category-dropdown-panel {
  position: absolute;
  top: calc(100% + 6px);
  left: 0;
  z-index: 20;
  width: min(100%, 260px);
  max-height: 340px;
  overflow-y: auto;
  padding: 10px 8px 8px;
  border: 1px solid #e8eeee;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 8px 25px rgba(15, 23, 42, .12);
}

.category-dropdown-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 0 4px 8px;
}

.category-dropdown-header strong {
  color: #1e293b;
  font-size: 9px;
}

.category-dropdown-header button {
  padding: 0;
  border: 0;
  background: transparent;
  color: #078f7b;
  font-size: 8px;
  font-weight: 600;
  white-space: nowrap;
}

.category-dropdown-header button:disabled {
  color: #9aabb8;
  cursor: not-allowed;
}

.category-option {
  width: 100%;
  min-height: 34px;
  padding: 4px;
  display: flex;
  align-items: center;
  gap: 10px;
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: #334155;
  text-align: left;
  font-size: 10px;
}

.category-option:hover { background: #f4f9f8; }

.category-option-icon {
  width: 22px;
  height: 22px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  border-radius: 6px;
  background: var(--tone-bg);
  color: var(--tone-fg);
}

.category-selected-check {
  width: 14px;
  height: 14px;
  margin-left: auto;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #0a9480;
  color: #fff;
  font-size: 8px;
  font-weight: 700;
}

.category-add-card {
  width: 100%;
  margin-top: 6px;
  padding: 7px 8px;
  display: flex;
  align-items: center;
  gap: 8px;
  border: 0;
  border-radius: 8px;
  background: #e8f6f2;
  color: #0a7c71;
  text-align: left;
}

.category-add-card:disabled {
  cursor: not-allowed;
  opacity: .6;
}

.category-add-icon {
  width: 20px;
  height: 20px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  border-radius: 6px;
  background: #cdeee5;
}

.category-add-text { flex: 1; }

.category-add-text strong {
  display: block;
  color: #163b39;
  font-size: 9px;
}

.category-add-text small {
  display: block;
  color: #6b8a86;
  font-size: 7px;
}

.category-empty {
  padding: 15px 6px;
  color: #94a3b8;
  font-size: 10px;
  text-align: center;
}

.category-empty button {
  display: block;
  margin: 8px auto 0;
  border: 0;
  background: transparent;
  color: #078f7b;
  font-weight: 600;
}

.field-error {
  display: block;
  margin-top: 4px;
  color: #dc5263;
  font-size: 9px;
}

.submission-warning {
  padding: 10px 12px;
  margin: 14px 0 0;
  border-radius: 8px;
  background: #fff7e6;
  color: #95630e;
  font-size: 10px;
  line-height: 1.5;
}

.transaction-modal-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 28px;
}

.modal-cancel-button,
.modal-submit-button {
  min-height: 34px;
  padding: 0 16px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border-radius: 8px;
  font-size: 10px;
  font-weight: 600;
}

.modal-cancel-button {
  border: 1px solid #079b87;
  background: #fff;
  color: #079b87;
}

.modal-submit-button {
  border: 1px solid #078f7b;
  background: #078f7b;
  color: #fff;
}

.modal-submit-button:hover { background: #087a6b; }

.modal-cancel-button:disabled,
.modal-submit-button:disabled,
.modal-close-button:disabled {
  cursor: not-allowed;
  opacity: .55;
}

/* ===== Modal Kategori (kecil, sesuai Figma) ===== */
.category-create-backdrop { z-index: 110; }

.category-create-modal {
  width: min(100%, 320px);
  padding: 18px;
}

.category-create-modal .transaction-modal-header { margin-bottom: 12px; }
.category-create-modal .transaction-modal-header h2 { font-size: 13px; }

.category-create-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.category-create-form .modal-input { height: 34px; }

.category-create-form .transaction-modal-actions { margin-top: 4px; }

.type-radio-group {
  display: flex;
  gap: 16px;
}

.type-radio {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: #334155;
  font-size: 10px;
  cursor: pointer;
}

.type-radio input {
  margin: 0;
  accent-color: #078f7b;
}

.category-icon-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.category-icon-option {
  width: 30px;
  height: 30px;
  display: grid;
  place-items: center;
  border: 1.5px solid transparent;
  border-radius: 50%;
  background: var(--tone-bg);
  color: var(--tone-fg);
  cursor: pointer;
  transition: border-color .2s;
}

.category-icon-option.active { border-color: #078f7b; }

.category-icon-option:disabled {
  cursor: not-allowed;
  opacity: .6;
}

/* ===== Transisi ===== */
.modal-fade-enter-active,
.modal-fade-leave-active { transition: opacity .18s ease; }

.modal-fade-enter-active .transaction-modal,
.modal-fade-leave-active .transaction-modal { transition: transform .18s ease; }

.modal-fade-enter-from,
.modal-fade-leave-to { opacity: 0; }

.modal-fade-enter-from .transaction-modal,
.modal-fade-leave-to .transaction-modal { transform: translateY(8px); }

/* ===== Responsive ===== */
@media (max-width: 900px) {
  .transactions-topbar h1 { font-size: 23px; }
}

@media (max-width: 720px) {
  .transaction-modal { padding: 20px; }

  .transaction-form-fields.income-layout {
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas: "amount" "category" "date" "description";
  }

  .transaction-modal-actions { margin-top: 25px; }
}

@media (max-width: 640px) {
  .transactions-topbar {
    height: 38px;
    gap: 12px;
    margin-bottom: 26px;
  }

  .transactions-topbar h1 {
    flex: 1;
    font-size: 21px;
  }

  .transactions-toolbar {
    align-items: stretch;
    flex-direction: column-reverse;
    gap: 12px;
    margin-bottom: 18px;
  }

  .transactions-tabs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .transactions-tab {
    min-width: 0;
    padding: 5px;
    font-size: 11px;
  }

  .add-transaction-button { align-self: flex-end; }

  .transactions-pagination {
    align-items: flex-start;
    flex-direction: column;
  }

}

@media (max-width: 480px), (max-height: 640px) {
  .transaction-modal { overflow-y: auto; }
}

/* ===== Mobile (<= 640px): tabel jadi kartu, sentuhan lebih nyaman ===== */
@media (max-width: 640px) {
  .transactions-tab,
  .add-transaction-button {
    min-height: 40px;
    font-size: 12px;
  }

  /* Tabel -> kartu per transaksi */
  .transactions-table-scroll { overflow: visible; }

  .transactions-list-table,
  .transactions-list-table tbody {
    display: block;
    width: 100%;
    min-width: 0;
  }

  .transactions-list-table thead { display: none; }

  .transactions-list-table tr {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto auto;
    grid-template-areas:
      "desc amount action"
      "date category action";
    align-items: center;
    gap: 8px 12px;
    padding: 12px;
    margin-bottom: 10px;
    border: 1px solid #e6ecec;
    border-radius: 12px;
    background: #fff;
  }

  .transactions-list-table td {
    display: block;
    height: auto;
    padding: 0;
    border: 0;
  }

  .transaction-description { grid-area: desc; }
  .transaction-amount { grid-area: amount; font-size: 13px; }
  .transaction-date { grid-area: date; font-size: 11px; }
  .transaction-category { grid-area: category; text-align: right; }
  .transactions-list-table td.transaction-action {
    grid-area: action;
    align-self: center;
  }

  .row-action {
    min-width: 36px;
    min-height: 36px;
    justify-content: center;
    gap: 6px;
  }

  .transactions-list-table td.table-message {
    grid-area: auto;
    grid-column: 1 / -1;
    height: auto !important;
    padding: 28px 0;
  }

  .description-cell strong { font-size: 13px; }
  .description-cell span:not(.row-icon) { font-size: 10px; }
  .row-icon { width: 30px; height: 30px; }

  .category-badge {
    padding: 3px 9px;
    font-size: 10px;
  }

  .transactions-pagination { padding: 12px 0; }

  .pagination-actions button {
    width: 36px;
    height: 36px;
  }

  /* Form: font 16px mencegah auto-zoom di iOS */
  .modal-input {
    height: 44px;
    font-size: 16px;
  }

  .description-input { min-height: 44px; }
  .amount-prefix { font-size: 12px; }
  .modal-form-field > label { font-size: 12px; }
  .field-error { font-size: 11px; }

  .transaction-modal-header h2 { font-size: 16px; }
  .transaction-modal-header p { font-size: 11px; }

  .modal-close-button {
    width: 36px;
    height: 36px;
  }

  .transaction-type-option {
    min-height: 40px;
    font-size: 12px;
  }

  .modal-cancel-button,
  .modal-submit-button {
    min-height: 42px;
    font-size: 12px;
  }

  /* Dropdown kategori mengalir di dalam form (tidak terpotong modal) */
  .category-dropdown-panel {
    position: static;
    width: 100%;
    max-height: min(340px, 45dvh);
    margin-top: 6px;
  }

  .category-dropdown-header strong { font-size: 11px; }
  .category-dropdown-header button { font-size: 10px; }

  .category-option {
    min-height: 44px;
    font-size: 13px;
  }

  .category-option-icon {
    width: 28px;
    height: 28px;
  }

  .category-add-text strong { font-size: 12px; }
  .category-add-text small { font-size: 10px; }

  .category-create-form .modal-input { height: 44px; }
  .type-radio { min-height: 32px; font-size: 12px; }

  .category-icon-option {
    width: 40px;
    height: 40px;
  }
}

/* ===== Layar sangat kecil (<= 480px): modal jadi bottom sheet ===== */
@media (max-width: 480px) {
  .transaction-modal-backdrop {
    align-items: flex-end;
    padding: 0;
  }

  .transaction-modal,
  .category-create-modal {
    width: 100%;
    max-height: 92vh;
    max-height: 92dvh;
    padding: 20px;
    border-radius: 16px 16px 0 0;
    overflow-y: auto;
  }

  .transaction-type-switch { width: 100%; }

  .transaction-type-option {
    min-width: 0;
    flex: 1;
  }

  .transaction-modal-actions {
    position: sticky;
    bottom: -20px;
    padding: 14px 0 2px;
    background: #fff;
  }

  .modal-cancel-button,
  .modal-submit-button { flex: 1; }
}
</style>