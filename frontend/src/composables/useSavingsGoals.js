import { computed, onBeforeUnmount, ref } from 'vue'

import {
  createSavingsGoal,
  deleteSavingsGoal,
  getManagedSavingsGoals,
  updateSavingsGoal,
} from '../api/savingsGoals'
import { errorMessage, toBigInt } from '../utils/savingsFormatters'
import { triggerNotificationRefresh } from '../composables/useNotifications'

/**
 * Mengelola daftar target tabungan dan operasi CRUD-nya.
 * Validasi dan perhitungan tetap berada di backend.
 */
export function useSavingsGoals({ notify = () => {} } = {}) {
  const goals = ref([])
  const selectedFilter = ref('all')
  const isLoading = ref(true)
  const hasLoadError = ref(false)
  const mutatingGoalId = ref(null)

  // Mencegah respons lama menimpa data terbaru.
  let requestVersion = 0

  const filteredGoals = computed(() => {
    if (selectedFilter.value === 'all') return goals.value
    return goals.value.filter((goal) => goal.status === selectedFilter.value)
  })

  const activeGoalCount = computed(
    () => goals.value.filter((goal) => goal.status === 'active').length,
  )

  const totalAccumulated = computed(() => goals.value.reduce(
    (total, goal) => total + toBigInt(goal.accumulated_amount),
    0n,
  ))

  const totalTarget = computed(() => goals.value.reduce(
    (total, goal) => total + toBigInt(goal.target_amount),
    0n,
  ))

  const totalProgress = computed(() => {
    if (totalTarget.value <= 0n) return 0

    return Math.min(
      Number((totalAccumulated.value * 100n) / totalTarget.value),
      100,
    )
  })

  const showAddCard = computed(
    () => ['all', 'active'].includes(selectedFilter.value),
  )

  /**
   * `silent` dipakai setelah operasi yang sudah menampilkan notifikasi sukses:
   * kegagalan refresh tidak boleh mengganti pesan sukses tersebut.
   */
  async function loadGoals({ quiet = false, silent = false } = {}) {
    const currentRequest = ++requestVersion
    if (!quiet || goals.value.length === 0) isLoading.value = true
    hasLoadError.value = false

    try {
      const result = await getManagedSavingsGoals()
      if (currentRequest !== requestVersion) return

      goals.value = result
    } catch (error) {
      if (currentRequest !== requestVersion) return

      hasLoadError.value = true
      if (!silent && error.response?.status !== 401) {
        notify(errorMessage(error, 'Target tabungan belum berhasil dimuat.'))
      }
    } finally {
      if (currentRequest === requestVersion) isLoading.value = false
    }
  }

  // Error create/update dibiarkan naik ke form agar 422 bisa dipetakan per field.
  async function createGoal(payload) {
    const goal = await createSavingsGoal(payload)
    await loadGoals({ quiet: true, silent: true })
    triggerNotificationRefresh()
    return goal
  }

  async function updateGoal(id, payload) {
    const goal = await updateSavingsGoal(id, payload)
    await loadGoals({ quiet: true, silent: true })
    triggerNotificationRefresh()
    return goal
  }

  async function changeStatus(goal, status) {
    if (!goal || mutatingGoalId.value !== null) return false

    mutatingGoalId.value = goal.id

    try {
      await updateSavingsGoal(goal.id, { status })

      notify({
        paused: 'Target tabungan berhasil dijeda.',
        archived: 'Target tabungan berhasil diarsipkan.',
        active: 'Target tabungan berhasil diaktifkan kembali.',
      }[status] ?? 'Status target tabungan berhasil diubah.')

      await loadGoals({ quiet: true, silent: true })
      triggerNotificationRefresh()
      return true
    } catch (error) {
      notify(errorMessage(error, 'Status target tabungan belum berhasil diubah.'))
      return false
    } finally {
      mutatingGoalId.value = null
    }
  }

  async function deleteGoal(goal) {
    if (!goal || mutatingGoalId.value !== null) return false
    if (Number(goal.transaction_count) > 0) return false

    mutatingGoalId.value = goal.id

    try {
      await deleteSavingsGoal(goal.id)
      notify('Target tabungan berhasil dihapus.')
      await loadGoals({ quiet: true, silent: true })
      triggerNotificationRefresh()
      return true
    } catch (error) {
      notify(errorMessage(
        error,
        'Target tidak dapat dihapus. Periksa apakah target sudah memiliki transaksi.',
      ))
      return false
    } finally {
      mutatingGoalId.value = null
    }
  }

  // Abaikan respons yang datang setelah halaman ditutup.
  onBeforeUnmount(() => {
    requestVersion++
  })

  return {
    goals,
    selectedFilter,
    isLoading,
    hasLoadError,
    mutatingGoalId,

    filteredGoals,
    activeGoalCount,
    totalAccumulated,
    totalTarget,
    totalProgress,
    showAddCard,

    loadGoals,
    createGoal,
    updateGoal,
    changeStatus,
    deleteGoal,
  }
}
