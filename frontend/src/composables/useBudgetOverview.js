
import { computed, ref, shallowRef } from 'vue'

import { getBudgetOverview } from '../api/budget'
import { getTransactionCategories } from '../api/transactions'
import { safeErrorMessage } from '../utils/budgetFormatters'

/**
 * Mengelola satu sumber data overview untuk seluruh tab Anggaran.
 *
 * Tanggung jawab:
 * - Mengambil overview anggaran.
 * - Mengambil kategori pengeluaran untuk formulir.
 * - Memilih kelompok periode.
 * - Menyediakan data turunan untuk Ringkasan, Tren, dan Kategori.
 * - Mengelola loading, error, dan pembatalan respons usang.
 *
 * Business logic dan perhitungan utama tetap berasal dari backend.
 */
export function useBudgetOverview({
  onUnauthorized = () => {},
  onError = () => {},
} = {}) {
  // =====================================
  // DATA UTAMA
  // =====================================

  const overview = shallowRef(null)
  const selectedPeriodKey = ref(null)

  // Kategori untuk formulir.
  const categories = ref([])
  const categoriesLoadError = ref(false)
  const isCategoriesLoading = ref(false)

  // Status request overview.
  const isLoading = ref(true)
  const hasLoadError = ref(false)

  // Mencegah respons request lama menimpa data terbaru.
  let requestId = 0

  // Status request kategori.
  let categoriesRequestPromise = null
  let categoriesLoaded = false
  let categoriesRequestId = 0

  // =====================================
  // REQUEST OVERVIEW
  // =====================================

  /**
   * Mengambil overview anggaran.
   *
   * Kegagalan mengambil kategori tidak menggagalkan overview,
   * karena kategori hanya dibutuhkan untuk formulir.
   */
  async function loadBudgetData() {
    const currentRequestId = ++requestId

    isLoading.value = true
    hasLoadError.value = false

    // Mulai mengambil kategori tanpa menahan loading halaman.
    void loadCategories()

    try {
      const result = await getBudgetOverview()

      // Abaikan respons yang sudah tidak berlaku.
      if (currentRequestId !== requestId) {
        return null
      }

      overview.value = result

      // Pastikan pilihan periode tersedia di data terbaru.
      const groups = overview.value?.period_groups ?? []

      const currentSelectionExists =
        selectedPeriodKey.value != null
        && groups.some(
          (group) => group.period_key === selectedPeriodKey.value,
        )

      const preferredPeriodKey = currentSelectionExists
        ? selectedPeriodKey.value
        : overview.value?.selected_period_key

      const preferredPeriodExists =
        preferredPeriodKey != null
        && groups.some(
          (group) => group.period_key === preferredPeriodKey,
        )

      selectedPeriodKey.value = preferredPeriodExists
        ? preferredPeriodKey
        : groups[0]?.period_key ?? null

      return overview.value
    } catch (error) {
      if (currentRequestId !== requestId) {
        return null
      }

      hasLoadError.value = true

      if (error.response?.status === 401) {
        overview.value = null
        onUnauthorized()
      } else {
        onError(
          safeErrorMessage(
            error,
            'Data anggaran belum berhasil dimuat.',
          ),
        )
      }

      return null
    } finally {
      if (currentRequestId === requestId) {
        isLoading.value = false
      }
    }
  }

  // =====================================
  // REQUEST KATEGORI
  // =====================================

  /**
   * Mengambil kategori pengeluaran untuk formulir.
   *
   * Mendukung cache, deduplikasi request, dan force refresh.
   */
  async function loadCategories({ force = false } = {}) {
    // Gunakan cache jika tidak diminta mengambil data terbaru.
    if (!force && categoriesLoaded) {
      return categories.value
    }

    // Hindari request duplikat.
    if (!force && categoriesRequestPromise) {
      return categoriesRequestPromise
    }

    const currentRequestId = ++categoriesRequestId

    isCategoriesLoading.value = true
    categoriesLoadError.value = false

    const request = (async () => {
      try {
        const result = await getTransactionCategories('expense')

        // Abaikan respons request yang sudah tidak berlaku.
        if (currentRequestId !== categoriesRequestId) {
          return categories.value
        }

        if (!Array.isArray(result)) {
          throw new Error('Format respons kategori tidak valid.')
        }

        categories.value = result
        categoriesLoaded = true

        return categories.value
      } catch {
        if (currentRequestId === categoriesRequestId) {
          categoriesLoadError.value = true
          categoriesLoaded = false
        }

        // Pertahankan kategori lama jika refresh gagal.
        return null
      } finally {
        if (currentRequestId === categoriesRequestId) {
          isCategoriesLoading.value = false
          categoriesRequestPromise = null
        }
      }
    })()

    categoriesRequestPromise = request

    return request
  }

  // =====================================
  // PEMBATALAN REQUEST
  // =====================================

  /**
   * Membatalkan pengaruh request yang masih berjalan.
   * Respons HTTP tidak harus benar-benar dihentikan;
   * hasil request yang sudah tidak berlaku akan diabaikan.
   */
  function cancelPendingRequests() {
    // Invalidasi request overview.
    requestId++

    // Invalidasi request kategori.
    categoriesRequestId++

    // Bersihkan status request kategori.
    categoriesRequestPromise = null
    isCategoriesLoading.value = false
  }

  // =====================================
  // KELOMPOK PERIODE
  // =====================================

  const periodGroups = computed(
    () => overview.value?.period_groups ?? [],
  )

  const selectedGroup = computed(() => {
    const groups = periodGroups.value

    if (!groups.length) return null

    return groups.find(
      (group) => group.period_key === selectedPeriodKey.value,
    ) ?? groups[0]
  })

  const hasBudget = computed(
    () => Boolean(selectedGroup.value),
  )

  const hasPeriodSelector = computed(
    () => periodGroups.value.length > 1,
  )

  // =====================================
  // DATA TURUNAN
  // =====================================

  const summary = computed(
    () => selectedGroup.value?.summary ?? null,
  )

  const trend = computed(
    () => selectedGroup.value?.trend ?? null,
  )

  const reserve = computed(
    () => summary.value?.reserve ?? null,
  )

  const showReserve = computed(() => (
    Boolean(reserve.value)
    && reserve.value.status !== 'unavailable'
  ))

  // Rincian kategori dan distribusi.
  const categoryItems = computed(
    () => selectedGroup.value?.categories?.items ?? [],
  )

  const allocationItems = computed(
    () => selectedGroup.value?.distribution?.allocation?.items ?? [],
  )

  const expenseItems = computed(() => {
    if (selectedGroup.value) {
      return selectedGroup.value.distribution?.expense?.items ?? []
    }

    return overview.value?.fallback_distribution?.expense?.items ?? []
  })

  const expenseTotal = computed(() => {
    if (selectedGroup.value) {
      return selectedGroup.value.distribution?.expense?.total ?? '0'
    }

    return overview.value?.fallback_distribution?.expense?.total ?? '0'
  })

  const insights = computed(
    () => trend.value?.insights ?? [],
  )

  // Metrik ringkasan berasal dari backend.
  const totalSpent = computed(
    () => Number(summary.value?.total_spent) || 0,
  )

  const totalBudget = computed(
    () => Number(summary.value?.total_budget) || 0,
  )

  const remainingBudget = computed(
    () => Number(summary.value?.remaining) || 0,
  )

  const totalUsagePercentage = computed(
    () => Number(summary.value?.usage_percentage) || 0,
  )

  // =====================================
  // RETURN
  // =====================================

  return {
    // State
    overview,
    selectedPeriodKey,
    categories,
    categoriesLoadError,
    isCategoriesLoading,
    isLoading,
    hasLoadError,

    // Request
    loadBudgetData,
    loadCategories,
    cancelPendingRequests,

    // Data turunan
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
  }
}
