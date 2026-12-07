
import { ref, watch } from 'vue'

import {
  createBudget,
  updateBudget,
} from '../api/budget'

import {
  getCurrentMonthStart,
  getCurrentMonthEnd,
  safeErrorMessage,
} from '../utils/budgetFormatters'

import { triggerNotificationRefresh } from '../composables/useNotifications'

const CATEGORY_UNAVAILABLE_MESSAGE =
  'Kategori tidak tersedia atau sudah dinonaktifkan. Pilih kategori pengeluaran aktif lainnya.'

/**
 * Mengelola seluruh proses formulir anggaran.
 *
 * Tanggung jawab:
 * - Membuka dan menutup modal.
 * - Mengatur form tambah dan edit.
 * - Memvalidasi input.
 * - Memuat dan menyinkronkan kategori.
 * - Membuat dan memperbarui anggaran.
 *
 * Validasi otoritatif dan business logic tetap berada di backend.
 */
export function useBudgetForm({
  categories,
  isOnline,
  loadCategories = () => Promise.resolve(),
  onToast = () => {},
  onSaved = async () => {},
} = {}) {
  // =====================================
  // STATE
  // =====================================

  const showBudgetModal = ref(false)
  const isEditing = ref(false)
  const editingBudgetId = ref(null)
  const isSaving = ref(false)

  const formError = ref('')
  const fieldErrors = ref({})

  const form = ref({
    scope: 'category',
    category_id: '',
    name: '',
    amount_limit: '',
    period_start: '',
    period_end: '',
    notes: '',
  })

  // Status refresh kategori.
  const isCategoryRefreshPending = ref(false)
  const categoryRefreshFailed = ref(false)

  // Mencegah hasil refresh lama mengubah formulir terbaru.
  let categoryRefreshRequestId = 0

  // =====================================
  // KATEGORI
  // =====================================

  function getCategories() {
    return Array.isArray(categories?.value)
      ? categories.value
      : []
  }

  /**
   * Memastikan kategori terpilih masih tersedia.
   *
   * Mode tambah:
   * - Pertahankan kategori jika masih tersedia.
   * - Pilih kategori pertama jika pilihan lama tidak tersedia.
   *
   * Mode edit:
   * - Pertahankan kategori lama.
   * - Minta pengguna memilih kategori aktif jika kategori lama tidak tersedia.
   */
  function reconcileCategorySelection(items) {
    if (
      !showBudgetModal.value
      || form.value.scope !== 'category'
    ) {
      return
    }

    const selectedCategoryExists = items.some(
      (category) =>
        String(category.id) === String(form.value.category_id),
    )

    if (isEditing.value) {
      if (!selectedCategoryExists) {
        fieldErrors.value.category_id =
          CATEGORY_UNAVAILABLE_MESSAGE
      } else if (
        fieldErrors.value.category_id === CATEGORY_UNAVAILABLE_MESSAGE
      ) {
        delete fieldErrors.value.category_id
      }

      return
    }

    if (!selectedCategoryExists) {
      form.value.category_id = String(items[0]?.id ?? '')
    }
  }

  /**
   * Memuat kategori terbaru.
   *
   * Mendukung:
   * - Force refresh.
   * - Pencegahan request usang.
   * - Penanganan kegagalan refresh.
   * - Sinkronisasi kategori yang dipilih.
   */
  async function requestCategories({ force = false } = {}) {
    const currentRequestId = ++categoryRefreshRequestId

    isCategoryRefreshPending.value = true
    categoryRefreshFailed.value = false

    try {
      const result = await loadCategories({ force })

      // Abaikan respons dari request sebelumnya.
      if (currentRequestId !== categoryRefreshRequestId) {
        return null
      }

      // useBudgetOverview mengembalikan null ketika request gagal.
      if (result === null) {
        categoryRefreshFailed.value = true
        return null
      }

      const latestCategories = Array.isArray(result)
        ? result
        : getCategories()

      if (!Array.isArray(latestCategories)) {
        throw new Error('Format respons kategori tidak valid.')
      }

      reconcileCategorySelection(latestCategories)

      return latestCategories
    } catch {
      if (currentRequestId === categoryRefreshRequestId) {
        categoryRefreshFailed.value = true
      }

      return null
    } finally {
      if (currentRequestId === categoryRefreshRequestId) {
        isCategoryRefreshPending.value = false
      }
    }
  }

  // =====================================
  // RESET DAN MODAL
  // =====================================

  function resetForm() {
    form.value = {
      scope: 'category',
      category_id: String(getCategories()[0]?.id ?? ''),
      name: '',
      amount_limit: '',
      period_start: getCurrentMonthStart(),
      period_end: getCurrentMonthEnd(),
      notes: '',
    }

    fieldErrors.value = {}
    formError.value = ''

    categoryRefreshFailed.value = false
  }

  function openCreateModal() {
    if (isSaving.value) return

    isEditing.value = false
    editingBudgetId.value = null

    resetForm()

    showBudgetModal.value = true

    void requestCategories({ force: true })
  }

  function openEditModal(item, selectedGroup) {
    if (
      isSaving.value
      || !selectedGroup?.period
      || !item
      || item.budget_id == null
    ) {
      return
    }

    isEditing.value = true
    editingBudgetId.value = item.budget_id

    form.value = {
      scope: 'category',
      category_id: String(item.category_id ?? ''),
      name: item.budget_name ?? item.name ?? '',
      amount_limit: String(item.amount_limit ?? '').split('.')[0],
      period_start: selectedGroup.period.start_date,
      period_end: selectedGroup.period.end_date,
      notes: item.notes ?? '',
    }

    fieldErrors.value = {}
    formError.value = ''
    categoryRefreshFailed.value = false

    showBudgetModal.value = true

    void requestCategories({ force: true })
  }

  function closeBudgetModal() {
    if (isSaving.value) return

    showBudgetModal.value = false

    // Abaikan hasil refresh kategori yang belum selesai.
    categoryRefreshRequestId++
    isCategoryRefreshPending.value = false
    categoryRefreshFailed.value = false
  }

  // =====================================
  // VALIDASI FORM
  // =====================================

  function validateForm() {
    fieldErrors.value = {}
    formError.value = ''

    const name = typeof form.value.name === 'string'
      ? form.value.name.trim()
      : ''

    if (!name) {
      fieldErrors.value.name = 'Nama anggaran wajib diisi.'
    } else if (name.length > 100) {
      fieldErrors.value.name =
        'Nama anggaran maksimal 100 karakter.'
    }

    if (!['overall', 'category'].includes(form.value.scope)) {
      fieldErrors.value.scope = 'Cakupan anggaran tidak valid.'
    }

    const amount = Number(form.value.amount_limit)

    if (!Number.isSafeInteger(amount) || amount <= 0) {
      fieldErrors.value.amount_limit =
        'Nominal anggaran harus berupa angka bulat lebih dari nol.'
    } else if (amount > 1_000_000_000_000) {
      fieldErrors.value.amount_limit =
        'Nominal anggaran terlalu besar.'
    }

    if (
      form.value.scope === 'category'
      && !form.value.category_id
    ) {
      fieldErrors.value.category_id =
        'Pilih kategori pengeluaran terlebih dahulu.'
    }

    if (!form.value.period_start) {
      fieldErrors.value.period_start =
        'Tanggal mulai wajib diisi.'
    }

    if (!form.value.period_end) {
      fieldErrors.value.period_end =
        'Tanggal selesai wajib diisi.'
    }

    if (
      form.value.period_start
      && form.value.period_end
      && form.value.period_end < form.value.period_start
    ) {
      fieldErrors.value.period_end =
        'Tanggal selesai tidak boleh sebelum tanggal mulai.'
    }

    if (
      typeof form.value.notes !== 'string'
      || form.value.notes.length > 1000
    ) {
      fieldErrors.value.notes =
        'Catatan maksimal 1.000 karakter.'
    }

    return Object.keys(fieldErrors.value).length === 0
  }

  /**
   * Memastikan kategori sudah berhasil dimuat
   * dan masih tersedia sebelum disimpan.
   */
  function validateSelectedCategory() {
    if (form.value.scope !== 'category') {
      return true
    }

    if (isCategoryRefreshPending.value) {
      formError.value =
        'Tunggu sampai kategori selesai dimuat.'

      return false
    }

    if (categoryRefreshFailed.value) {
      formError.value =
        'Kategori belum berhasil dimuat. Tutup modal dan coba lagi.'

      return false
    }

    const categoryExists = getCategories().some(
      (category) =>
        String(category.id) === String(form.value.category_id),
    )

    if (!categoryExists) {
      fieldErrors.value.category_id =
        CATEGORY_UNAVAILABLE_MESSAGE

      return false
    }

    return true
  }

  // =====================================
  // SIMPAN ANGGARAN
  // =====================================

  async function saveBudget() {
    if (isOnline?.value === false) {
      formError.value =
        'Anda sedang offline. Sambungkan internet untuk menyimpan.'

      return false
    }

    if (isSaving.value || !validateForm()) {
      return false
    }

    if (!validateSelectedCategory()) {
      return false
    }

    const payload = {
      scope: form.value.scope,

      category_id: form.value.scope === 'category'
        ? Number(form.value.category_id)
        : null,

      name: form.value.name.trim(),
      amount_limit: Number(form.value.amount_limit),
      period_start: form.value.period_start,
      period_end: form.value.period_end,
      notes: form.value.notes.trim() || null,
    }

    isSaving.value = true

    let successMessage

    // Tahap pertama: simpan ke backend.
    try {
      if (isEditing.value) {
        await updateBudget(editingBudgetId.value, payload)

        successMessage = 'Anggaran berhasil diperbarui.'
      } else {
        await createBudget(payload)

        successMessage = 'Anggaran berhasil dibuat.'
      }
    } catch (error) {
      const status = error.response?.status
      const serverErrors = error.response?.data?.errors

      if (status === 422 && serverErrors) {
        for (const [field, messages] of Object.entries(serverErrors)) {
          fieldErrors.value[field] = Array.isArray(messages)
            ? messages[0]
            : String(messages)
        }

        formError.value =
          'Periksa kembali isian. Beberapa data belum dapat disimpan.'
      } else {
        formError.value = safeErrorMessage(
          error,
          'Anggaran belum berhasil disimpan.',
        )
      }

      return false
    } finally {
      isSaving.value = false
    }

    // Backend sudah mengonfirmasi penyimpanan berhasil.
    showBudgetModal.value = false
    onToast(successMessage)

    // Tahap kedua: refresh overview secara terpisah.
    // Kegagalan refresh tidak membatalkan keberhasilan penyimpanan.
    try {
      const refreshResult = await onSaved()

      if (refreshResult === null || refreshResult === false) {
        onToast(
          'Anggaran berhasil disimpan, tetapi data belum berhasil diperbarui. Muat ulang halaman.',
        )
      }
    } catch {
      onToast(
        'Anggaran berhasil disimpan, tetapi data belum berhasil diperbarui. Muat ulang halaman.',
      )
    }

    triggerNotificationRefresh()
    return true
  }

  // =====================================
  // WATCHER
  // =====================================

  // Sinkronisasi jika daftar kategori berubah dari composable overview.
  watch(categories, (items) => {
    if (!Array.isArray(items)) return

    reconcileCategorySelection(items)
  })

  // Hapus error kategori ketika pengguna memilih kategori yang valid.
  watch(
    () => form.value.category_id,
    (categoryId) => {
      if (!categoryId || !fieldErrors.value.category_id) {
        return
      }

      const categoryExists = getCategories().some(
        (category) => String(category.id) === String(categoryId),
      )

      if (categoryExists) {
        delete fieldErrors.value.category_id
      }
    },
  )

  // =====================================
  // RETURN
  // =====================================

  return {
    showBudgetModal,
    isEditing,
    editingBudgetId,
    isSaving,

    formError,
    fieldErrors,
    form,

    isCategoryRefreshPending,
    categoryRefreshFailed,

    resetForm,
    openCreateModal,
    openEditModal,
    closeBudgetModal,

    validateForm,
    saveBudget,
  }
}
