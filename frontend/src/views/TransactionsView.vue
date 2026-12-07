<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import {
  Target, Menu, X, Plus, ChevronLeft,
  ChevronRight, ArrowDown, ArrowUp, CalendarDays, Tag,
  ChevronDown, ChevronUp, AlignLeft, Utensils, Heart, BookOpen, Wallet, Coffee, Ellipsis,
  Eye, Pencil, Trash2, Search, SlidersHorizontal,
} from 'lucide-vue-next'
import UserAvatar from '../components/profile/UserAvatar.vue'
import NotificationBell from '../components/common/NotificationBell.vue'

import { getCurrentUser } from '../api/auth'
import api, { initializeCsrf } from '../api/http'
import AppSidebar from '../components/layout/AppSidebar.vue'
import {
  getTransactions,
  getTransaction,
  getTransactionCategories,
  getSavingsGoals,
  createTransaction,
  updateTransaction,
  deleteTransaction,
  createTransactionCategory,
} from '../api/transactions'
import { getManagedSavingsGoals } from '../api/savingsGoals'
import { clearPreloadedDashboard } from '../api/dashboard'
import { triggerNotificationRefresh } from '../composables/useNotifications'
import { formatRupiahInput, formatRupiahInputEvent } from '../utils/moneyInput'
import { resolveSavingsGoalIcon } from '../utils/savingsIcons'

const router = useRouter()

/* ---------- Static data ---------- */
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
const searchQuery = ref('')
const appliedSearch = ref('')
const isFilterPanelOpen = ref(false)
const filterError = ref('')
const filterCategories = ref([])
const filterCategoriesLoaded = ref(false)
const filterSavingsGoals = ref([])
const filterSavingsGoalsLoaded = ref(false)

const emptyFilters = () => ({
  category_id: '',
  savings_goal_id: '',
  date_from: '',
  date_to: '',
  amount_min: '',
  amount_max: '',
})

const draftFilters = ref(emptyFilters())
const appliedFilters = ref(emptyFilters())

const transactions = ref([])
const dailySummaries = ref({})
const currentUser = ref(null)
const userName = ref('Pengguna Arusly')
const mobileMenuOpen = ref(false)
const isLoading = ref(false)
const hasLoadError = ref(false)
const isLoggingOut = ref(false)

const currentPage = ref(1)
const failedPage = ref(1)
const lastPage = ref(1)
const total = ref(0)
const perPage = 10

const toastMessage = ref('')
let toastTimer
let searchTimer
let requestVersion = 0
let categoryRequestVersion = 0
let savingsGoalRequestVersion = 0

function getLocalDate(dateObj = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(dateObj)

  const values = Object.fromEntries(parts.map(({ type, value }) => [type, value]))
  return `${values.year}-${values.month}-${values.day}`
}

function getYesterdayDate() {
  const yesterday = new Date()
  yesterday.setDate(yesterday.getDate() - 1)
  return getLocalDate(yesterday)
}

const maxDate = ref(getLocalDate())

const showTransactionModal = ref(false)
const transactionModalMode = ref('create')
const editingTransactionId = ref(null)
const categoryOptions = ref([])
const categoriesLoading = ref(false)
const categoryLoadError = ref('')
const categoryDropdownOpen = ref(false)
const savingsGoalOptions = ref([])
const savingsGoalsLoading = ref(false)
const savingsGoalLoadError = ref('')

const isSavingTransaction = ref(false)
const transactionErrors = ref({})
const submissionAttempt = ref(null)
const submissionUncertain = ref(false)

const transactionForm = ref({
  type: 'expense',
  amount: '',
  category_id: '',
  savings_goal_id: '',
  saving_action: 'deposit',
  transaction_date: getLocalDate(),
  description: '',
  notes: '',
})

const showCategoryModal = ref(false)
const isSavingCategory = ref(false)
const categoryErrors = ref({})
const categoryForm = ref({ name: '', type: 'expense', icon: 'utensils' })

const isLoadingTransactionRecord = ref(false)
const showDetailModal = ref(false)
const detailTransaction = ref(null)
const showDeleteModal = ref(false)
const transactionToDelete = ref(null)
const isDeletingTransaction = ref(false)

/* ---------- Computed ---------- */
const selectedCategory = computed(() => (
  categoryOptions.value.find(
    (item) => Number(item.id) === Number(transactionForm.value.category_id),
  ) || null
))

const selectedSavingsGoal = computed(() => (
  savingsGoalOptions.value.find(
    (item) => Number(item.id) === Number(transactionForm.value.savings_goal_id),
  ) || null
))

const isArchivedSavingEdit = computed(() => (
  transactionModalMode.value === 'edit'
  && transactionForm.value.type === 'saving'
  && selectedSavingsGoal.value?.status === 'archived'
))

const isPausedDepositEdit = computed(() => (
  transactionModalMode.value === 'edit'
  && transactionForm.value.type === 'saving'
  && transactionForm.value.saving_action === 'deposit'
  && selectedSavingsGoal.value?.status === 'paused'
))

const transactionModalTitle = computed(() => (
  transactionModalMode.value === 'edit' ? 'Edit Transaksi' : 'Tambah Transaksi'
))

const transactionModalSubtitle = computed(() => {
  if (transactionForm.value.type === 'saving') return 'Catat setoran atau penarikan tabungan.'
  return `Catat ${transactionForm.value.type === 'expense' ? 'pengeluaran' : 'pemasukan'} keuanganmu.`
})

const userInitials = computed(() => {
  const parts = userName.value.trim().split(/\s+/).filter(Boolean)
  return parts.slice(0, 2).map((part) => part[0].toUpperCase()).join('') || 'A'
})

const firstItem = computed(() => (
  total.value === 0 ? 0 : (currentPage.value - 1) * perPage + 1
))

const lastItem = computed(() => Math.min(currentPage.value * perPage, total.value))

const filterCategoryOptions = computed(() => {
  if (activeFilter.value === 'saving') return []

  return filterCategories.value
    .filter((category) => (
      activeFilter.value === 'all' || category.type === activeFilter.value
    ))
    .map((category) => ({
      ...category,
      label: activeFilter.value === 'all'
        ? `${category.name} (${category.type === 'income' ? 'Pemasukan' : 'Pengeluaran'})`
        : category.name,
    }))
})

const activeFilterCount = computed(() => (
  (activeFilter.value === 'all' ? 0 : 1)
  + Object.values(appliedFilters.value).filter((value) => value !== '' && value != null).length
))

const hasSearchOrFilters = computed(() => (
  appliedSearch.value !== ''
  || activeFilterCount.value > 0
  || activeFilter.value !== 'all'
))

const groupedTransactions = computed(() => {
  const groups = []
  const map = new Map()

  for (const item of transactions.value) {
    const dateKey = item.transaction_date || 'unknown'
    if (!map.has(dateKey)) {
      const serverSummary = dailySummaries.value?.[dateKey] || null
      const group = {
        date: dateKey,
        label: formatDateGroupHeading(dateKey),
        summary: serverSummary,
        items: [],
      }
      map.set(dateKey, group)
      groups.push(group)
    }
    map.get(dateKey).items.push(item)
  }

  return groups
})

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
  return `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(amount)}`
}

// State menyimpan digit murni; titik hanya digunakan pada tampilan input.
function formatAmountInput(value) {
  return formatRupiahInput(value)
}

function formatDate(value) {
  if (!value || value === 'unknown') return '—'

  const date = new Date(`${value}T00:00:00`)
  if (Number.isNaN(date.getTime())) return value

  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(date)
}

function formatDateGroupHeading(value) {
  if (!value || value === 'unknown') return 'Tanggal Tidak Diketahui'
  if (value === getLocalDate()) return 'Hari Ini'
  if (value === getYesterdayDate()) return 'Kemarin'
  return formatDate(value)
}

function formatSignedNet(value) {
  const num = Number(value ?? 0)
  if (num > 0) return `+${formatRupiah(num)}`
  if (num < 0) return `−${formatRupiah(Math.abs(num))}`
  return formatRupiah(0)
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

function amountColorClass(item) {
  if (item.type === 'saving') return 'amount-saving'
  return isPositive(item) ? 'amount-positive' : 'amount-negative'
}

function transactionAmount(item) {
  const prefix = isPositive(item) ? '+' : '−'
  return `${prefix} ${formatRupiah(item.amount)}`
}

function rowIcon(item) {
  if (item.type === 'saving') {
    return resolveSavingsGoalIcon(item.savings_goal?.icon, item.savings_goal?.name)
  }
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

function firstValidationMessage(error, fallback) {
  const errors = error.response?.data?.errors
  if (errors && typeof errors === 'object') {
    const message = Object.values(errors).flat().find((item) => typeof item === 'string')
    if (message) return message
  }
  return error.response?.data?.message || fallback
}

// CSRF 419 ditolak sebelum controller memproses mutasi, sehingga aman untuk retry sekali.
async function withCsrfRetry(request) {
  try {
    return await request()
  } catch (error) {
    if (error.response?.status !== 419) throw error
    await initializeCsrf()
    return request()
  }
}

function mapServerErrors(serverErrors) {
  return Object.fromEntries(
    Object.entries(serverErrors || {}).map(([field, messages]) => [
      field,
      Array.isArray(messages) ? messages[0] : messages,
    ]),
  )
}

/* ---------- Data loading ---------- */
async function loadTransactions(page = 1) {
  const requestedPage = Math.max(1, Number.isInteger(Number(page)) ? Number(page) : 1)
  const version = ++requestVersion

  failedPage.value = requestedPage
  isLoading.value = true
  hasLoadError.value = false

  try {
    const response = await getTransactions({
      type: activeFilter.value,
      page: requestedPage,
      perPage,
      search: appliedSearch.value,
      categoryId: appliedFilters.value.category_id,
      savingsGoalId: appliedFilters.value.savings_goal_id,
      dateFrom: appliedFilters.value.date_from,
      dateTo: appliedFilters.value.date_to,
      amountMin: appliedFilters.value.amount_min,
      amountMax: appliedFilters.value.amount_max,
    })

    if (version !== requestVersion) return

    if (!Array.isArray(response?.data)) {
      throw new Error('Format data transaksi tidak sesuai.')
    }

    transactions.value = response.data
    dailySummaries.value = response.daily_summaries && typeof response.daily_summaries === 'object'
      ? response.daily_summaries
      : {}
    currentPage.value = Number(response.current_page ?? requestedPage)
    lastPage.value = Math.max(1, Number(response.last_page ?? 1))
    total.value = Math.max(0, Number(response.total ?? response.data.length))
  } catch (error) {
    if (version !== requestVersion) return

    hasLoadError.value = true

    if (error.response?.status !== 401) {
      showToast('Data transaksi belum berhasil dimuat.')
    }
  } finally {
    if (version === requestVersion) isLoading.value = false
  }
}

/* ---------- Search & filter ---------- */
async function loadFilterCategories() {
  if (filterCategoriesLoaded.value) return

  filterCategoriesLoaded.value = true

  try {
    filterCategories.value = await getTransactionCategories()
  } catch {
    filterCategoriesLoaded.value = false
    showToast('Kategori filter belum berhasil dimuat.')
  }
}

async function loadFilterSavingsGoals() {
  if (filterSavingsGoalsLoaded.value) return

  filterSavingsGoalsLoaded.value = true

  try {
    filterSavingsGoals.value = await getManagedSavingsGoals()
  } catch {
    filterSavingsGoalsLoaded.value = false
    showToast('Target tabungan filter belum berhasil dimuat.')
  }
}

function toggleFilterPanel() {
  isFilterPanelOpen.value = !isFilterPanelOpen.value

  if (isFilterPanelOpen.value) {
    filterError.value = ''
    loadFilterCategories()
    loadFilterSavingsGoals()
  }
}

function onFilterAmountInput(event, field) {
  draftFilters.value[field] = formatRupiahInputEvent(event)
}

function validateDraftFilters() {
  const filters = draftFilters.value

  if (filters.date_from && filters.date_to && filters.date_from > filters.date_to) {
    return 'Tanggal mulai tidak boleh melewati tanggal akhir.'
  }

  const min = filters.amount_min === '' ? null : Number(filters.amount_min)
  const max = filters.amount_max === '' ? null : Number(filters.amount_max)

  if (min !== null && max !== null && min > max) {
    return 'Nominal minimum tidak boleh melebihi nominal maksimum.'
  }

  return ''
}

function applyFilters() {
  filterError.value = validateDraftFilters()
  if (filterError.value) return

  window.clearTimeout(searchTimer)
  appliedFilters.value = { ...draftFilters.value }
  appliedSearch.value = searchQuery.value.trim()
  isFilterPanelOpen.value = false
  loadTransactions(1)
}

function resetFilters() {
  const typeChanged = activeFilter.value !== 'all'

  draftFilters.value = emptyFilters()
  appliedFilters.value = emptyFilters()
  filterError.value = ''
  activeFilter.value = 'all'

  if (!typeChanged) loadTransactions(1)
}

function clearSearch() {
  window.clearTimeout(searchTimer)
  searchQuery.value = ''
  appliedSearch.value = ''
  loadTransactions(1)
}

function applySearchNow() {
  window.clearTimeout(searchTimer)
  appliedSearch.value = searchQuery.value.trim()
  loadTransactions(1)
}

async function loadUser() {
  try {
    const user = await getCurrentUser()

    if (user) {
      currentUser.value = user
      userName.value = user.name || 'Pengguna Arusly'
    }
  } catch {
    // Session errors are handled by the shared Axios interceptor.
  }
}

async function loadCategoryOptions(type, preservedCategory = null) {
  const version = ++categoryRequestVersion
  categoriesLoading.value = true
  categoryLoadError.value = ''
  categoryOptions.value = []

  try {
    const data = await getTransactionCategories(type)
    if (version !== categoryRequestVersion) return []

    const options = Array.isArray(data) ? [...data] : []
    if (preservedCategory && !options.some((item) => Number(item.id) === Number(preservedCategory.id))) {
      options.push({ ...preservedCategory, icon: null })
    }

    categoryOptions.value = options.sort((a, b) => a.name.localeCompare(b.name, 'id'))
    return categoryOptions.value
  } catch {
    if (version !== categoryRequestVersion) return []
    if (preservedCategory) categoryOptions.value = [{ ...preservedCategory, icon: null }]
    categoryLoadError.value = 'Kategori belum berhasil dimuat. Silakan coba kembali.'
    return categoryOptions.value
  } finally {
    if (version === categoryRequestVersion) categoriesLoading.value = false
  }
}

async function loadSavingsGoalOptions(action, preservedGoal = null) {
  const version = ++savingsGoalRequestVersion
  savingsGoalsLoading.value = true
  savingsGoalLoadError.value = ''
  savingsGoalOptions.value = []

  try {
    const data = await getSavingsGoals(action)
    if (version !== savingsGoalRequestVersion) return []

    const options = Array.isArray(data) ? [...data] : []
    if (preservedGoal && !options.some((item) => Number(item.id) === Number(preservedGoal.id))) {
      options.push(preservedGoal)
    }

    savingsGoalOptions.value = options.sort((a, b) => a.name.localeCompare(b.name, 'id'))
    return savingsGoalOptions.value
  } catch {
    if (version !== savingsGoalRequestVersion) return []
    if (preservedGoal) savingsGoalOptions.value = [preservedGoal]
    savingsGoalLoadError.value = 'Target tabungan belum berhasil dimuat. Silakan coba kembali.'
    return savingsGoalOptions.value
  } finally {
    if (version === savingsGoalRequestVersion) savingsGoalsLoading.value = false
  }
}

/* ---------- Category modal ---------- */
function openCategoryModal() {
  categoryForm.value = {
    name: '',
    type: transactionForm.value.type === 'income' ? 'income' : 'expense',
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
    const category = await withCsrfRetry(() => createTransactionCategory(payload))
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
      categoryErrors.value = mapServerErrors(error.response?.data?.errors)
      showToast('Periksa kembali data kategori.')
    } else if (error.response?.status !== 401) {
      showToast('Kategori belum berhasil disimpan. Silakan coba kembali.')
    }
  } finally {
    isSavingCategory.value = false
  }
}

/* ---------- Transaction form ---------- */
function resetTransactionForm() {
  maxDate.value = getLocalDate()
  transactionForm.value = {
    type: 'expense',
    amount: '',
    category_id: '',
    savings_goal_id: '',
    saving_action: 'deposit',
    transaction_date: maxDate.value,
    description: '',
    notes: '',
  }
  transactionErrors.value = {}
  categoryOptions.value = []
  savingsGoalOptions.value = []
  categoryLoadError.value = ''
  savingsGoalLoadError.value = ''
  categoryDropdownOpen.value = false
  submissionAttempt.value = null
  submissionUncertain.value = false
  transactionModalMode.value = 'create'
  editingTransactionId.value = null
}

async function openTransactionModal() {
  if (submissionUncertain.value) {
    showToast('Selesaikan percobaan pengiriman sebelumnya terlebih dahulu.')
    return
  }

  resetTransactionForm()
  showTransactionModal.value = true
  await loadCategoryOptions('expense')
}

function closeTransactionModal() {
  if (isSavingTransaction.value) return

  if (submissionUncertain.value) {
    showToast('Hasil pengiriman belum terkonfirmasi. Coba kirim ulang data yang sama terlebih dahulu.')
    return
  }

  showTransactionModal.value = false
  categoryDropdownOpen.value = false
  categoryRequestVersion++
  savingsGoalRequestVersion++
  transactionErrors.value = {}
}

async function changeTransactionType(type) {
  if (!['expense', 'income', 'saving'].includes(type)) return
  if (isSavingTransaction.value || isArchivedSavingEdit.value) return
  if (transactionForm.value.type === type) return

  transactionForm.value.type = type
  transactionForm.value.category_id = ''
  transactionForm.value.savings_goal_id = ''
  transactionForm.value.saving_action = 'deposit'
  transactionErrors.value = {}
  categoryDropdownOpen.value = false

  if (type === 'saving') {
    await loadSavingsGoalOptions('deposit')
  } else {
    await loadCategoryOptions(type)
  }
}

async function changeSavingAction(action) {
  if (!['deposit', 'withdrawal'].includes(action)) return
  if (isSavingTransaction.value || isArchivedSavingEdit.value) return
  if (transactionForm.value.saving_action === action) return

  transactionForm.value.saving_action = action
  transactionForm.value.savings_goal_id = ''
  delete transactionErrors.value.savings_goal_id
  await loadSavingsGoalOptions(action)
}

function selectTransactionCategory(category) {
  transactionForm.value.category_id = category.id
  categoryDropdownOpen.value = false
  delete transactionErrors.value.category_id
}

function selectNoCategory() {
  if (transactionForm.value.type !== 'expense') return
  transactionForm.value.category_id = ''
  categoryDropdownOpen.value = false
  delete transactionErrors.value.category_id
}

function clearTransactionError(field) {
  delete transactionErrors.value[field]
}

function onAmountInput(event) {
  transactionForm.value.amount = formatRupiahInputEvent(event)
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

  if (form.type === 'income' && !form.category_id) {
    errors.category_id = 'Kategori wajib dipilih untuk pemasukan.'
  }

  if (form.type === 'saving') {
    if (!form.savings_goal_id) errors.savings_goal_id = 'Target tabungan wajib dipilih.'
    if (!['deposit', 'withdrawal'].includes(form.saving_action)) {
      errors.saving_action = 'Aksi tabungan tidak valid.'
    }
  }

  if (!form.transaction_date) errors.transaction_date = 'Tanggal transaksi wajib diisi.'
  if (form.transaction_date > maxDate.value) errors.transaction_date = 'Tanggal transaksi tidak boleh melebihi hari ini.'

  if (!form.description.trim()) {
    errors.description = 'Keterangan wajib diisi.'
  } else if (form.description.trim().length > 150) {
    errors.description = 'Keterangan maksimal 150 karakter.'
  }

  transactionErrors.value = errors
  return Object.keys(errors).length === 0
}

function buildTransactionPayload() {
  const form = transactionForm.value
  const isSaving = form.type === 'saving'

  return {
    type: form.type,
    category_id: isSaving || !form.category_id ? null : Number(form.category_id),
    savings_goal_id: isSaving ? Number(form.savings_goal_id) : null,
    saving_action: isSaving ? form.saving_action : null,
    amount: Number(form.amount),
    transaction_date: form.transaction_date,
    description: form.description.trim(),
    notes: form.notes.trim() || null,
  }
}

function closeTransactionAfterSave() {
  showTransactionModal.value = false
  categoryDropdownOpen.value = false
  transactionErrors.value = {}
  submissionAttempt.value = null
  submissionUncertain.value = false
  categoryRequestVersion++
  savingsGoalRequestVersion++
}

async function refreshAfterTransactionMutation(type, page = 1) {
  if (activeFilter.value !== 'all' && activeFilter.value !== type) {
    activeFilter.value = 'all'
    return
  }
  await loadTransactions(page)
}

function createTransactionIdempotencyKey() {
  const cryptoApi = globalThis.crypto

  // Gunakan UUID native jika tersedia.
  if (typeof cryptoApi?.randomUUID === 'function') {
    return cryptoApi.randomUUID()
  }

  // Fallback aman untuk HTTP melalui jaringan LAN.
  if (typeof cryptoApi?.getRandomValues !== 'function') {
    throw new Error('Secure random generator tidak tersedia.')
  }

  const bytes = new Uint8Array(16)

  cryptoApi.getRandomValues(bytes)

  // Format UUID v4.
  bytes[6] = (bytes[6] & 0x0f) | 0x40
  bytes[8] = (bytes[8] & 0x3f) | 0x80

  const hex = Array.from(bytes, (byte) =>
    byte.toString(16).padStart(2, '0')
  ).join('')

  return [
    hex.slice(0, 8),
    hex.slice(8, 12),
    hex.slice(12, 16),
    hex.slice(16, 20),
    hex.slice(20, 32),
  ].join('-')
}

async function submitTransaction() {
  if (isSavingTransaction.value) return

  if (!validateTransactionForm()) {
    showToast('Periksa kembali isian transaksi.')
    return
  }

  const payload = buildTransactionPayload()
  isSavingTransaction.value = true

  if (transactionModalMode.value === 'edit') {
    try {
      await withCsrfRetry(() => updateTransaction(editingTransactionId.value, payload))
      const updatedType = payload.type
      closeTransactionAfterSave()
      transactionModalMode.value = 'create'
      editingTransactionId.value = null
      await refreshAfterTransactionMutation(updatedType, currentPage.value)
      triggerNotificationRefresh()
      showToast('Transaksi berhasil diperbarui.')
    } catch (error) {
      if (error.response?.status === 422) {
        transactionErrors.value = mapServerErrors(error.response?.data?.errors)
        showToast('Transaksi belum diperbarui. Periksa kembali isian.')
      } else if (error.response?.status === 404) {
        showToast('Transaksi tidak ditemukan atau sudah dihapus.')
      } else if (error.response?.status !== 401) {
        showToast('Perubahan belum terkonfirmasi. Silakan coba simpan kembali.')
      }
    } finally {
      isSavingTransaction.value = false
    }
    return
  }

  const fingerprint = JSON.stringify(payload)

  // Retry create dengan key dan payload yang sama jika respons sebelumnya tidak pasti.
  if (submissionAttempt.value && submissionAttempt.value.fingerprint !== fingerprint) {
    isSavingTransaction.value = false
    showToast('Jangan ubah data dahulu. Ulangi pengiriman dengan data yang sama.')
    return
  }

  if (!submissionAttempt.value) {
    try {
      submissionAttempt.value = {
        key: createTransactionIdempotencyKey(),
        fingerprint,
      }
    } catch {
      isSavingTransaction.value = false
      showToast('Browser tidak menyediakan generator kunci acak yang aman.')
      return
    }
  }

  try {
    const result = await withCsrfRetry(
      () => createTransaction(payload, submissionAttempt.value.key),
    )
    const createdType = payload.type

    closeTransactionAfterSave()
    await refreshAfterTransactionMutation(createdType, 1)
    triggerNotificationRefresh()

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
      transactionErrors.value = mapServerErrors(error.response?.data?.errors)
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

/* ---------- Transaction detail, edit, delete ---------- */
async function openTransactionDetail(item) {
  detailTransaction.value = item
  showDetailModal.value = true
  isLoadingTransactionRecord.value = true

  try {
    detailTransaction.value = await getTransaction(item.id)
  } catch (error) {
    if (error.response?.status === 404) {
      showToast('Transaksi tidak ditemukan atau sudah dihapus.')
      showDetailModal.value = false
    } else if (error.response?.status !== 401) {
      showToast('Detail belum berhasil dimuat. Data daftar transaksi tetap ditampilkan.')
    }
  } finally {
    isLoadingTransactionRecord.value = false
  }
}

async function openEditTransaction(item) {
  if (isLoadingTransactionRecord.value || isDeletingTransaction.value) return

  isLoadingTransactionRecord.value = true

  try {
    const data = await getTransaction(item.id)
    maxDate.value = getLocalDate()
    transactionModalMode.value = 'edit'
    editingTransactionId.value = Number(data.id)
    transactionForm.value = {
      type: data.type,
      amount: String(data.amount ?? '').split('.')[0].replace(/\D/g, ''),
      category_id: data.category_id == null ? '' : String(data.category_id),
      savings_goal_id: data.savings_goal_id == null ? '' : String(data.savings_goal_id),
      saving_action: data.saving_action || 'deposit',
      transaction_date: data.transaction_date,
      description: data.description || '',
      notes: data.notes || '',
    }
    transactionErrors.value = {}
    categoryDropdownOpen.value = false
    submissionAttempt.value = null
    submissionUncertain.value = false

    if (data.type === 'saving') {
      await loadSavingsGoalOptions(data.saving_action || 'deposit', data.savings_goal)
    } else {
      await loadCategoryOptions(data.type, data.category)
    }

    showTransactionModal.value = true
  } catch (error) {
    if (error.response?.status === 404) {
      showToast('Transaksi tidak ditemukan atau sudah dihapus.')
    } else if (error.response?.status !== 401) {
      showToast('Data transaksi belum berhasil dimuat untuk diedit.')
    }
  } finally {
    isLoadingTransactionRecord.value = false
  }
}

function requestDeleteTransaction(item) {
  transactionToDelete.value = item
  showDeleteModal.value = true
}

function closeDeleteModal() {
  if (isDeletingTransaction.value) return
  showDeleteModal.value = false
  transactionToDelete.value = null
}

async function confirmDeleteTransaction() {
  if (!transactionToDelete.value || isDeletingTransaction.value) return

  const target = transactionToDelete.value
  isDeletingTransaction.value = true

  try {
    await withCsrfRetry(() => deleteTransaction(target.id))
    showDeleteModal.value = false
    transactionToDelete.value = null

    const nextPage = transactions.value.length === 1 && currentPage.value > 1
      ? currentPage.value - 1
      : currentPage.value

    await loadTransactions(nextPage)
    triggerNotificationRefresh()
    showToast('Transaksi berhasil dihapus.')
  } catch (error) {
    const status = error.response?.status
    if (status === 422 && target.type === 'saving') {
      showToast('Transaksi tabungan tidak dapat dihapus karena akan membuat saldo target menjadi negatif.')
    } else if (status === 404) {
      showToast('Transaksi tidak ditemukan atau sudah dihapus.')
    } else if (status !== 401) {
      showToast(firstValidationMessage(error, 'Transaksi belum berhasil dihapus. Silakan coba kembali.'))
    }
  } finally {
    isDeletingTransaction.value = false
  }
}

/* ---------- Navigation & auth ---------- */
function handleNavigation(item) {
  mobileMenuOpen.value = false

  if (item.route) {
    router.push({ name: item.route })
  }
}

function redirectToLogin() {
  clearPreloadedDashboard()
  window.location.replace(router.resolve({ name: 'login' }).href)
}

async function handleLogout() {
  if (isLoggingOut.value) return

  isLoggingOut.value = true

  try {
    await withCsrfRetry(() => api.post('/api/auth/logout'))
    redirectToLogin()
  } catch (error) {
    if (error.response?.status === 401) {
      redirectToLogin()
      return
    }
    showToast('Logout belum berhasil. Periksa koneksi atau muat ulang halaman.')
  } finally {
    isLoggingOut.value = false
  }
}

watch(activeFilter, () => {
  draftFilters.value.category_id = ''
  draftFilters.value.savings_goal_id = ''
  appliedFilters.value.category_id = ''
  appliedFilters.value.savings_goal_id = ''
  filterError.value = ''
  loadTransactions(1)
})

watch(searchQuery, (value) => {
  window.clearTimeout(searchTimer)

  const keyword = value.trim()
  if (keyword === appliedSearch.value) return

  searchTimer = window.setTimeout(() => {
    appliedSearch.value = keyword
    loadTransactions(1)
  }, 400)
})

// Kunci scroll halaman saat salah satu modal/menu mobile terbuka.
const isOverlayOpen = computed(() => (
  showTransactionModal.value
  || showCategoryModal.value
  || showDetailModal.value
  || showDeleteModal.value
  || mobileMenuOpen.value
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
  categoryRequestVersion++
  savingsGoalRequestVersion++
  window.clearTimeout(toastTimer)
  window.clearTimeout(searchTimer)
  document.body.style.overflow = ''
})
</script>

<template>
  <div class="app-shell">
    <AppSidebar
      active-nav="Transaksi"
      :mobile-menu-open="mobileMenuOpen"
      :is-logging-out="isLoggingOut"
      @close="mobileMenuOpen = false"
      @navigate="handleNavigation"
      @logout="handleLogout"
      @tip="showToast('Catat transaksi secara rutin agar laporan akurat.')"
    />

    <main class="main-content transactions-main">
      <header class="transactions-topbar">
        <button class="mobile-menu-button" aria-label="Buka menu" @click="mobileMenuOpen = true">
          <Menu :size="21" />
        </button>

        <h1>Transaksi</h1>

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
            <span class="profile-name">{{ userName }}</span>
          </button>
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

      <section class="transactions-search" aria-label="Pencarian dan filter transaksi">
        <div class="transactions-search-row">
          <div class="search-input">
            <Search :size="16" />
            <input
              v-model="searchQuery"
              type="search"
              placeholder="Cari keterangan, kategori, atau target..."
              aria-label="Cari transaksi"
              autocomplete="off"
              @keydown.enter.prevent="applySearchNow"
            />
            <button
              v-if="searchQuery"
              type="button"
              class="search-clear"
              aria-label="Hapus pencarian"
              @click="clearSearch"
            >
              <X :size="13" />
            </button>
          </div>

          <button
            type="button"
            class="filter-toggle"
            :class="{ active: isFilterPanelOpen || activeFilterCount > 0 }"
            :aria-expanded="isFilterPanelOpen"
            @click="toggleFilterPanel"
          >
            <SlidersHorizontal :size="16" />
            <span>{{ activeFilterCount ? `Filter (${activeFilterCount})` : 'Filter' }}</span>
            <ChevronUp v-if="isFilterPanelOpen" :size="14" />
          </button>
        </div>

        <Transition name="filter-panel">
          <div v-if="isFilterPanelOpen" class="transactions-filter-panel">
            <div class="filter-field">
              <label for="filter-type">Jenis transaksi</label>
              <select id="filter-type" v-model="activeFilter">
                <option value="all">Semua jenis</option>
                <option value="expense">Pengeluaran</option>
                <option value="income">Pemasukan</option>
                <option value="saving">Tabungan</option>
              </select>
            </div>

            <div v-if="activeFilter !== 'saving'" class="filter-field">
              <label for="filter-category">Kategori</label>
              <select id="filter-category" v-model="draftFilters.category_id">
                <option value="">Semua kategori</option>
                <option
                  v-for="category in filterCategoryOptions"
                  :key="category.id"
                  :value="String(category.id)"
                >
                  {{ category.label }}
                </option>
              </select>
            </div>

            <div v-else class="filter-field">
              <label for="filter-savings-goal">Target Tabungan</label>
              <select id="filter-savings-goal" v-model="draftFilters.savings_goal_id">
                <option value="">Semua target</option>
                <option
                  v-for="goal in filterSavingsGoals"
                  :key="goal.id"
                  :value="String(goal.id)"
                >
                  {{ goal.name }}
                </option>
              </select>
            </div>

            <div class="filter-field">
              <label for="filter-date-from">Tanggal mulai</label>
              <input
                id="filter-date-from"
                v-model="draftFilters.date_from"
                type="date"
                :max="maxDate"
              />
            </div>

            <div class="filter-field">
              <label for="filter-date-to">Tanggal akhir</label>
              <input
                id="filter-date-to"
                v-model="draftFilters.date_to"
                type="date"
                :max="maxDate"
              />
            </div>

            <div class="filter-field">
              <label for="filter-amount-min">Nominal minimum</label>
              <div class="amount-filter">
                <span>Rp</span>
                <input
                  id="filter-amount-min"
                  :value="formatAmountInput(draftFilters.amount_min)"
                  type="text"
                  inputmode="numeric"
                  placeholder="0"
                  @input="onFilterAmountInput($event, 'amount_min')"
                />
              </div>
            </div>

            <div class="filter-field">
              <label for="filter-amount-max">Nominal maksimum</label>
              <div class="amount-filter">
                <span>Rp</span>
                <input
                  id="filter-amount-max"
                  :value="formatAmountInput(draftFilters.amount_max)"
                  type="text"
                  inputmode="numeric"
                  placeholder="0"
                  @input="onFilterAmountInput($event, 'amount_max')"
                />
              </div>
            </div>

            <p v-if="filterError" class="filter-error">{{ filterError }}</p>

            <div class="filter-panel-actions">
              <button type="button" class="filter-reset" @click="resetFilters">Reset</button>
              <button type="button" class="filter-apply" @click="applyFilters">
                Terapkan Filter
              </button>
            </div>
          </div>
        </Transition>
      </section>

      <section class="transactions-panel transactions-card">
        <div class="transactions-table-scroll">
          <table class="transactions-list-table">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>Keterangan</th>
                <th>Kategori / Target</th>
                <th class="amount-heading">Jumlah</th>
                <th class="action-heading">Aksi</th>
              </tr>
            </thead>

            <tbody v-if="isLoading">
              <tr>
                <td colspan="5" class="table-message">Memuat transaksi...</td>
              </tr>
            </tbody>

            <tbody v-else-if="hasLoadError">
              <tr>
                <td colspan="5" class="table-message error-message">
                  Transaksi belum berhasil dimuat.
                  <button @click="loadTransactions(failedPage)">Coba lagi</button>
                </td>
              </tr>
            </tbody>

            <tbody v-else-if="transactions.length === 0">
              <tr>
                <td colspan="5" class="table-message">
                  {{ hasSearchOrFilters
                    ? 'Tidak ada transaksi yang cocok dengan pencarian atau filter.'
                    : 'Belum ada transaksi untuk filter ini.' }}
                </td>
              </tr>
            </tbody>

            <template v-else>
              <tbody
                v-for="group in groupedTransactions"
                :key="group.date"
                class="transaction-date-group"
              >
                <tr class="date-group-header-row">
                  <td colspan="5">
                    <div class="date-group-header">
                      <div class="date-group-title">
                        <strong>{{ group.label }}</strong>
                        <span v-if="group.label !== formatDate(group.date)" class="date-group-sub">
                          {{ formatDate(group.date) }}
                        </span>
                      </div>

                      <div v-if="group.summary" class="date-group-summary">
                        <span v-if="group.summary.income > 0" class="summary-pill income">
                          Masuk +{{ formatRupiah(group.summary.income) }}
                        </span>
                        <span v-if="group.summary.expense > 0" class="summary-pill expense">
                          Keluar −{{ formatRupiah(group.summary.expense) }}
                        </span>
                        <span
                          v-if="group.summary.saving_deposit > 0 || group.summary.saving_withdrawal > 0"
                          class="summary-pill saving"
                        >
                          Tabungan {{ formatSignedNet(group.summary.saving_net) }}
                        </span>
                      </div>
                    </div>
                  </td>
                </tr>

                <tr v-for="item in group.items" :key="item.id" class="transaction-data-row">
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
                    :class="amountColorClass(item)"
                  >
                    {{ transactionAmount(item) }}
                  </td>

                  <td class="transaction-action">
                    <div class="transaction-inline-actions" @click.stop>
                      <button
                        type="button"
                        class="icon-action-btn"
                        title="Detail transaksi"
                        :aria-label="`Detail transaksi ${item.description || item.id}`"
                        :disabled="isLoadingTransactionRecord || isDeletingTransaction"
                        @click="openTransactionDetail(item)"
                      >
                        <Eye :size="15" />
                      </button>

                      <button
                        type="button"
                        class="icon-action-btn edit"
                        title="Edit transaksi"
                        :aria-label="`Edit transaksi ${item.description || item.id}`"
                        :disabled="isLoadingTransactionRecord || isDeletingTransaction"
                        @click="openEditTransaction(item)"
                      >
                        <Pencil :size="15" />
                      </button>

                      <button
                        type="button"
                        class="icon-action-btn delete"
                        title="Hapus transaksi"
                        :aria-label="`Hapus transaksi ${item.description || item.id}`"
                        :disabled="isLoadingTransactionRecord || isDeletingTransaction"
                        @click="requestDeleteTransaction(item)"
                      >
                        <Trash2 :size="15" />
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </template>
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

    <!-- Modal Tambah / Edit Transaksi -->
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
              <h2 id="transaction-modal-title">{{ transactionModalTitle }}</h2>
              <p>{{ transactionModalSubtitle }}</p>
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
            <span
              v-if="transactionModalMode === 'edit' && transactionForm.type === 'saving'"
              class="transaction-type-option active saving-type-static"
            >
              <Wallet :size="15" />
              Tabungan
            </span>

            <template v-else>
              <button
                type="button"
                class="transaction-type-option"
                :class="{ active: transactionForm.type === 'expense' }"
                :disabled="isSavingTransaction"
                @click="changeTransactionType('expense')"
              >
                <ArrowDown :size="15" />
                Pengeluaran
              </button>

              <button
                type="button"
                class="transaction-type-option"
                :class="{ active: transactionForm.type === 'income' }"
                :disabled="isSavingTransaction"
                @click="changeTransactionType('income')"
              >
                <ArrowUp :size="15" />
                Pemasukan
              </button>
            </template>
          </div>

          <p v-if="isArchivedSavingEdit || isPausedDepositEdit" class="submission-warning">
            <template v-if="isArchivedSavingEdit">
              Target tabungan ini sudah diarsipkan. Jenis, aksi, dan target transaksi tidak dapat diubah.
            </template>
            <template v-else>
              Target tabungan sedang dijeda. Setoran tidak dapat diedit; pilih target aktif atau ubah aksi menjadi tarik.
            </template>
          </p>

          <div
            class="transaction-form-fields"
            :class="`${transactionForm.type}-layout`"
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
                  autocomplete="off"
                  placeholder="Masukkan nominal"
                  :value="formatAmountInput(transactionForm.amount)"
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
            <div v-if="transactionForm.type !== 'saving'" class="modal-form-field field-category">
              <label>Kategori {{ transactionForm.type === 'expense' ? '(Opsional)' : '' }}</label>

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
                    {{ selectedCategory?.name || (transactionForm.type === 'expense' ? 'Tanpa Kategori' : 'Pilih kategori') }}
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

                  <button
                    v-if="transactionForm.type === 'expense'"
                    type="button"
                    class="category-option no-category-option"
                    :class="{ 'category-option-selected': !transactionForm.category_id }"
                    @click="selectNoCategory"
                  >
                    <span class="category-option-icon" :style="iconTone('ellipsis')">
                      <Tag :size="14" />
                    </span>
                    <span>Tanpa Kategori</span>
                    <span v-if="!transactionForm.category_id" class="category-selected-check">✓</span>
                  </button>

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

            <!-- Aksi dan target tabungan -->
            <div v-if="transactionForm.type === 'saving'" class="modal-form-field field-saving-action">
              <label>Aksi Tabungan</label>
              <div class="saving-action-switch">
                <button
                  type="button"
                  :class="{ active: transactionForm.saving_action === 'deposit' }"
                  :disabled="isSavingTransaction || isArchivedSavingEdit"
                  @click="changeSavingAction('deposit')"
                >
                  Setor
                </button>
                <button
                  type="button"
                  :class="{ active: transactionForm.saving_action === 'withdrawal' }"
                  :disabled="isSavingTransaction || isArchivedSavingEdit"
                  @click="changeSavingAction('withdrawal')"
                >
                  Tarik
                </button>
              </div>
              <span v-if="transactionErrors.saving_action" class="field-error">
                {{ transactionErrors.saving_action }}
              </span>
            </div>

            <div v-if="transactionForm.type === 'saving'" class="modal-form-field field-saving-goal">
              <label for="transaction-savings-goal">Target Tabungan</label>
              <div class="modal-input">
                <Target :size="15" />
                <select
                  id="transaction-savings-goal"
                  v-model="transactionForm.savings_goal_id"
                  :disabled="savingsGoalsLoading || isSavingTransaction || isArchivedSavingEdit"
                  @change="clearTransactionError('savings_goal_id')"
                >
                  <option value="">Pilih target tabungan</option>
                  <option v-for="goal in savingsGoalOptions" :key="goal.id" :value="String(goal.id)">
                    {{ goal.name }}{{ goal.status === 'archived' ? ' (Diarsipkan)' : '' }}
                  </option>
                </select>
              </div>
              <span v-if="savingsGoalsLoading" class="field-hint">Memuat target tabungan...</span>
              <span v-else-if="savingsGoalLoadError" class="field-error">
                {{ savingsGoalLoadError }}
                <button type="button" class="inline-retry-button" @click="loadSavingsGoalOptions(transactionForm.saving_action)">
                  Coba lagi
                </button>
              </span>
              <span v-else-if="!savingsGoalOptions.length" class="field-hint">
                Belum ada target yang dapat digunakan untuk aksi ini.
              </span>
              <span v-if="transactionErrors.savings_goal_id" class="field-error">
                {{ transactionErrors.savings_goal_id }}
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
                    : transactionForm.type === 'saving'
                      ? 'Contoh: Menabung untuk liburan'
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
              :disabled="isSavingTransaction || categoriesLoading || savingsGoalsLoading || isPausedDepositEdit"
              @click="submitTransaction"
            >
              <Plus v-if="!isSavingTransaction && transactionModalMode === 'create'" :size="16" />
              {{ isSavingTransaction ? 'Menyimpan...' : transactionModalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Transaksi' }}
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

    <!-- Modal Detail Transaksi -->
    <Transition name="modal-fade">
      <div
        v-if="showDetailModal"
        class="transaction-modal-backdrop detail-backdrop"
        @click.self="showDetailModal = false"
      >
        <section class="transaction-modal transaction-detail-modal" role="dialog" aria-modal="true" aria-labelledby="detail-modal-title">
          <header class="transaction-modal-header">
            <div>
              <h2 id="detail-modal-title">Detail Transaksi</h2>
              <p>Informasi lengkap transaksi yang dipilih.</p>
            </div>
            <button type="button" class="modal-close-button" aria-label="Tutup detail" @click="showDetailModal = false">
              <X :size="19" />
            </button>
          </header>

          <div v-if="isLoadingTransactionRecord" class="detail-loading">Memuat detail transaksi...</div>
          <div v-else-if="detailTransaction" class="transaction-detail-content">
            <div class="detail-amount-block" :class="amountColorClass(detailTransaction)">
              <span>{{ transactionLabel(detailTransaction) }}</span>
              <strong>{{ transactionAmount(detailTransaction) }}</strong>
            </div>

            <dl class="transaction-detail-grid">
              <div>
                <dt>Tanggal</dt>
                <dd>{{ formatDate(detailTransaction.transaction_date) }}</dd>
              </div>
              <div>
                <dt>Jenis</dt>
                <dd>{{ transactionLabel(detailTransaction) }}</dd>
              </div>
              <div>
                <dt>{{ detailTransaction.type === 'saving' ? 'Target Tabungan' : 'Kategori' }}</dt>
                <dd>{{ categoryName(detailTransaction) }}</dd>
              </div>
              <div v-if="detailTransaction.type === 'saving'">
                <dt>Aksi Tabungan</dt>
                <dd>{{ detailTransaction.saving_action === 'deposit' ? 'Setor' : 'Tarik' }}</dd>
              </div>
              <div class="detail-description">
                <dt>Keterangan</dt>
                <dd>{{ detailTransaction.description || '—' }}</dd>
              </div>
              <div v-if="detailTransaction.notes" class="detail-description">
                <dt>Catatan</dt>
                <dd>{{ detailTransaction.notes }}</dd>
              </div>
            </dl>
          </div>

          <footer class="transaction-modal-actions">
            <button type="button" class="modal-cancel-button" @click="showDetailModal = false">Tutup</button>
            <button
              v-if="detailTransaction"
              type="button"
              class="modal-submit-button"
              :disabled="isLoadingTransactionRecord"
              @click="showDetailModal = false; openEditTransaction(detailTransaction)"
            >
              <Pencil :size="14" /> Edit Transaksi
            </button>
          </footer>
        </section>
      </div>
    </Transition>

    <!-- Konfirmasi Hapus Transaksi -->
    <Transition name="modal-fade">
      <div
        v-if="showDeleteModal"
        class="transaction-modal-backdrop detail-backdrop"
        @click.self="closeDeleteModal"
      >
        <section class="transaction-modal delete-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title">
          <header class="transaction-modal-header">
            <div>
              <h2 id="delete-modal-title">Hapus Transaksi?</h2>
              <p>Tindakan ini tidak dapat dibatalkan.</p>
            </div>
            <button type="button" class="modal-close-button" aria-label="Tutup konfirmasi" :disabled="isDeletingTransaction" @click="closeDeleteModal">
              <X :size="19" />
            </button>
          </header>

          <div v-if="transactionToDelete" class="delete-confirm-content">
            <strong>{{ transactionToDelete.description || 'Transaksi tanpa keterangan' }}</strong>
            <span>{{ formatRupiah(transactionToDelete.amount) }} · {{ formatDate(transactionToDelete.transaction_date) }}</span>
            <p>Data transaksi akan dihapus dari riwayat keuanganmu.</p>
          </div>

          <footer class="transaction-modal-actions">
            <button type="button" class="modal-cancel-button" :disabled="isDeletingTransaction" @click="closeDeleteModal">
              Batal
            </button>
            <button type="button" class="delete-confirm-button" :disabled="isDeletingTransaction" @click="confirmDeleteTransaction">
              <Trash2 v-if="!isDeletingTransaction" :size="14" />
              {{ isDeletingTransaction ? 'Menghapus...' : 'Ya, Hapus' }}
            </button>
          </footer>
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

/* ===== Pencarian & filter ===== */
.transactions-search {
  margin-bottom: 18px;
}

.transactions-search-row {
  display: flex;
  align-items: center;
  gap: 10px;
}

.search-input {
  flex: 1;
  min-width: 0;
  min-height: 48px;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 0 14px;
  border: 1px solid #e5ebec;
  border-radius: 10px;
  background: #fff;
  color: #8da0ad;
}

.search-input:focus-within {
  border-color: #0a9480;
  outline: 2px solid rgba(10, 148, 128, .09);
}

.search-input input {
  flex: 1;
  min-width: 0;
  height: 36px;
  padding: 0;
  border: 0;
  outline: none;
  background: transparent;
  color: #334155;
  font: inherit;
  font-size: 12px;
}

.search-input input::placeholder { color: #9aabb8; }
.search-input input::-webkit-search-cancel-button { display: none; }

.search-clear {
  width: 22px;
  height: 22px;
  display: grid;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: #eef3f2;
  color: #64748b;
}

.filter-toggle {
  min-height: 48px;
  padding: 0 18px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border: 1px solid #dbe5e4;
  border-radius: 10px;
  background: #fff;
  color: #405465;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  transition: border-color .15s ease, background .15s ease, color .15s ease;
}

.filter-toggle:hover { border-color: #b9d5d0; }

.filter-toggle.active {
  border-color: #0a7c71;
  background: #eef8f5;
  color: #0a7c71;
}

.transactions-filter-panel {
  margin-top: 12px;
  padding: 18px;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px 18px;
  border: 1px solid #e6ecec;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 6px 18px rgba(15, 23, 42, .05);
}

.filter-panel-enter-active,
.filter-panel-leave-active {
  transition: opacity .18s ease, transform .18s ease;
}

.filter-panel-enter-from,
.filter-panel-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

.filter-field {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.filter-field > label {
  color: #334155;
  font-size: 11px;
  font-weight: 600;
}

.filter-field select,
.filter-field input,
.amount-filter {
  width: 100%;
  min-height: 42px;
  border: 1px solid #e5ebec;
  border-radius: 8px;
  background: #fff;
  color: #334155;
  font: inherit;
  font-size: 12px;
}

.filter-field select,
.filter-field input { padding: 0 12px; outline: none; }

.filter-field select:focus,
.filter-field input:focus,
.amount-filter:focus-within { border-color: #0a9480; }

.amount-filter {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 0 10px;
}

.amount-filter > span {
  color: #8da0ad;
  font-size: 11px;
}

.amount-filter input {
  min-width: 0;
  min-height: 34px;
  padding: 0;
  border: 0;
  outline: none;
  background: transparent;
}

.filter-error {
  grid-column: 1 / -1;
  margin: 0;
  color: #dc5263;
  font-size: 11px;
}

.filter-panel-actions {
  grid-column: 1 / -1;
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}

.filter-reset,
.filter-apply {
  min-height: 34px;
  padding: 0 16px;
  border-radius: 8px;
  font-size: 11px;
  font-weight: 600;
}

.filter-reset {
  border: 1px solid #079b87;
  background: #fff;
  color: #079b87;
}

.filter-apply {
  border: 1px solid #078f7b;
  background: #078f7b;
  color: #fff;
}

.filter-apply:hover { background: #087a6b; }

/* ===== Card Kontainer Tabel + Pagination ===== */
.transactions-panel.transactions-card {
  min-width: 0;
  border: 1px solid #e5ecec;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 2px 10px rgba(15, 23, 42, .03);
  overflow: hidden;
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

.transactions-list-table thead th {
  height: 48px;
  padding: 12px 16px;
  border-bottom: 1px solid #e6ecec;
  background: #fafcfc;
  color: #64748b;
  font-size: 12px;
  font-weight: 600;
}

.transactions-list-table td {
  height: 54px;
  padding: 10px 16px;
  border-top: 1px solid #f0f4f4;
  color: #64748b;
  font-size: 12px;
  vertical-align: middle;
}

.transaction-data-row:hover td {
  background: #f9fcfb;
}

.transactions-list-table th:nth-child(1) { width: 16%; }
.transactions-list-table th:nth-child(2) { width: 29%; }
.transactions-list-table th:nth-child(3) { width: 21%; }
.transactions-list-table th:nth-child(4) { width: 20%; }
.transactions-list-table th:nth-child(5) { width: 14%; }

/* Header Grup Tanggal */
.date-group-header-row td {
  height: auto !important;
  padding: 10px 16px !important;
  border-top: 1px solid #e6ecec !important;
  border-bottom: 1px solid #edf2f2 !important;
  background: #f6fafa !important;
}

.transaction-date-group:first-of-type .date-group-header-row td {
  border-top: 0 !important;
}

.date-group-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 14px;
}

.date-group-title {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.date-group-title strong {
  color: #0f2a2a;
  font-size: 12px;
  font-weight: 700;
}

.date-group-sub {
  color: #8da0ad;
  font-size: 11px;
  font-weight: 500;
}

.date-group-summary {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-variant-numeric: tabular-nums;
}

.summary-pill {
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 600;
}

.summary-pill.income {
  background: #e2f8ee;
  color: #059669;
}

.summary-pill.expense {
  background: #fee9ec;
  color: #e11d48;
}

.summary-pill.saving {
  background: #e8f0ff;
  color: #2563eb;
}

.transaction-date {
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.description-cell {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.row-icon {
  width: 26px;
  height: 26px;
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
  color: #94a3b8;
  font-size: 10px;
}

.category-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 9px;
  border-radius: 999px;
  background: var(--tone-bg);
  color: var(--tone-fg);
  font-size: 10px;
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
  font-size: 12.5px;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.amount-positive { color: #0aa77e !important; }
.amount-negative { color: #e11d48 !important; }
.amount-saving { color: #2563eb !important; }

/* Tombol Aksi Langsung (Detail, Edit, Hapus) */
.transaction-inline-actions {
  display: inline-flex;
  align-items: center;
  justify-content: flex-end;
  gap: 4px;
}

.icon-action-btn {
  width: 30px;
  height: 30px;
  display: inline-grid;
  place-items: center;
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: #7c8f9d;
  transition: background .15s ease, color .15s ease;
}

.icon-action-btn:hover {
  background: #eef5f4;
  color: #0a7c71;
}

.icon-action-btn.delete:hover {
  background: #fff1f2;
  color: #e11d48;
}

.icon-action-btn:disabled {
  cursor: not-allowed;
  opacity: .45;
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
  min-height: 54px;
  padding: 12px 16px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  border-top: 1px solid #e6ecec;
  background: #fafcfc;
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

/* ===== Modal Kategori ===== */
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

.no-category-option {
  margin-bottom: 4px;
  border-bottom: 1px solid #edf1f1;
  border-radius: 5px;
}

/* ===== Form transaksi tabungan ===== */
.transaction-form-fields.saving-layout {
  grid-template-columns: repeat(2, minmax(0, 1fr));
  grid-template-areas:
    "amount date"
    "saving-action saving-goal"
    "description description";
}

.field-saving-action { grid-area: saving-action; }
.field-saving-goal { grid-area: saving-goal; }

.saving-type-static {
  cursor: default;
  min-width: 120px;
}

.saving-action-switch {
  min-height: 38px;
  padding: 3px;
  display: flex;
  gap: 4px;
  border: 1px solid #e5ebec;
  border-radius: 8px;
  background: #f8fafb;
}

.saving-action-switch button {
  flex: 1;
  min-width: 0;
  border: 0;
  border-radius: 6px;
  background: transparent;
  color: #526575;
  font-size: 10px;
  font-weight: 600;
}

.saving-action-switch button.active {
  background: #078f7b;
  color: #fff;
}

.saving-action-switch button:disabled { cursor: not-allowed; opacity: .6; }

.modal-input select {
  width: 100%;
  min-width: 0;
  height: 100%;
  padding: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: #334155;
  font: inherit;
}

.field-hint {
  display: block;
  margin-top: 5px;
  color: #8a9ba7;
  font-size: 9px;
}

.inline-retry-button {
  margin-left: 5px;
  padding: 0;
  border: 0;
  background: transparent;
  color: #078f7b;
  font-size: inherit;
  font-weight: 700;
}

/* ===== Modal detail & konfirmasi hapus ===== */
.detail-backdrop { z-index: 120; }

.transaction-detail-modal { width: min(470px, 100%); }
.delete-confirm-modal { width: min(390px, 100%); }

.detail-loading {
  padding: 30px 10px;
  color: #82949f;
  font-size: 11px;
  text-align: center;
}

.detail-amount-block {
  padding: 15px 16px;
  display: flex;
  flex-direction: column;
  gap: 5px;
  border-radius: 10px;
  background: #f5f9f8;
}

.detail-amount-block > span {
  color: #71838d;
  font-size: 10px;
}

.detail-amount-block strong {
  font-size: 21px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.transaction-detail-grid {
  margin: 16px 0 0;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px 18px;
}

.transaction-detail-grid > div { min-width: 0; }
.transaction-detail-grid .detail-description { grid-column: 1 / -1; }

.transaction-detail-grid dt {
  margin-bottom: 4px;
  color: #93a2ad;
  font-size: 9px;
  font-weight: 600;
}

.transaction-detail-grid dd {
  margin: 0;
  color: #263b46;
  font-size: 11px;
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.delete-confirm-content {
  padding: 14px;
  border-radius: 9px;
  background: #fff6f6;
}

.delete-confirm-content strong,
.delete-confirm-content span {
  display: block;
}

.delete-confirm-content strong {
  color: #273b45;
  font-size: 12px;
}

.delete-confirm-content span {
  margin-top: 4px;
  color: #788b96;
  font-size: 10px;
}

.delete-confirm-content p {
  margin: 12px 0 0;
  color: #9b7378;
  font-size: 10px;
  line-height: 1.5;
}

.delete-confirm-button {
  min-height: 34px;
  padding: 0 16px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border: 1px solid #d83d52;
  border-radius: 8px;
  background: #d83d52;
  color: #fff;
  font-size: 10px;
  font-weight: 600;
}

.delete-confirm-button:disabled { cursor: not-allowed; opacity: .55; }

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

  .transaction-form-fields.income-layout,
  .transaction-form-fields.saving-layout {
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas:
      "amount"
      "date"
      "category"
      "saving-action"
      "saving-goal"
      "description";
  }

  .transaction-modal-actions { margin-top: 25px; }
}

@media (max-width: 480px), (max-height: 640px) {
  .transaction-modal { overflow-y: auto; }
}

/* ===== Mobile (<= 640px): tabel jadi kartu dalam container putih ===== */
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

  .transactions-tab,
  .add-transaction-button {
    min-height: 40px;
    font-size: 12px;
  }

  .transactions-tab {
    min-width: 0;
    padding: 5px;
  }

  .add-transaction-button { align-self: flex-end; }

  .transactions-filter-panel {
    grid-template-columns: minmax(0, 1fr);
    padding: 14px;
  }

  .search-input input { font-size: 16px; }

  .filter-field select,
  .filter-field input,
  .amount-filter { min-height: 44px; font-size: 16px; }

  .amount-filter input { min-height: 40px; }

  .transactions-panel.transactions-card {
    border-radius: 12px;
  }

  .transactions-table-scroll { overflow: visible; }

  .transactions-list-table,
  .transactions-list-table tbody {
    display: block;
    width: 100%;
    min-width: 0;
  }

  .transactions-list-table thead { display: none; }

  .date-group-header-row {
    display: block !important;
    padding: 0 !important;
    margin: 0 !important;
    border: 0 !important;
    border-radius: 0 !important;
  }

  .date-group-header-row td {
    display: block;
    padding: 10px 12px !important;
  }

  .transactions-list-table tr.transaction-data-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas:
      "desc amount"
      "category action";
    align-items: center;
    gap: 8px 12px;
    padding: 12px;
    margin: 8px 10px;
    border: 1px solid #e6ecec;
    border-radius: 10px;
    background: #fff;
  }

  .transactions-list-table td {
    display: block;
    height: auto;
    padding: 0;
    border: 0;
  }

  .transaction-date { display: none !important; }
  .transaction-description { grid-area: desc; }
  .transaction-amount { grid-area: amount; font-size: 13px; }
  .transaction-category { grid-area: category; text-align: left; }
  .transactions-list-table td.transaction-action {
    grid-area: action;
    text-align: right;
  }

  .icon-action-btn {
    width: 34px;
    height: 34px;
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

  .transactions-pagination {
    align-items: flex-start;
    flex-direction: column;
    padding: 12px;
  }

  .pagination-actions button {
    width: 36px;
    height: 36px;
  }

  /* Form: font 16px mencegah auto-zoom di iOS */
  .modal-input {
    height: 44px;
    font-size: 13.5px;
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

  /* Dropdown kategori mengalir di dalam form */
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

  .saving-action-switch { min-height: 44px; }
  .saving-action-switch button { font-size: 12px; }

  .field-hint { font-size: 11px; }
  .inline-retry-button { font-size: 11px; }

  .detail-amount-block strong { font-size: 20px; }
  .transaction-detail-grid dt { font-size: 11px; }
  .transaction-detail-grid dd { font-size: 12px; }

  .delete-confirm-button {
    min-height: 42px;
    flex: 1;
    font-size: 12px;
  }
}

/* ===== Layar sangat kecil (<= 480px): modal jadi bottom sheet ===== */
@media (max-width: 480px) {
  .transaction-modal-backdrop {
    align-items: flex-end;
    padding: 0;
  }

  .transaction-modal,
  .category-create-modal,
  .transaction-detail-modal,
  .delete-confirm-modal {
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

  .filter-toggle { padding: 0 14px; }
}
</style>