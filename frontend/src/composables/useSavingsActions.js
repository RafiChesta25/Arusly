import { computed, ref } from 'vue'

import api, { initializeCsrf } from '../api/http'
import { clearPreloadedDashboard } from '../api/dashboard'
import { createTransaction } from '../api/transactions'
import {
  createIdempotencyKey,
  errorMessage,
  getJakartaDate,
  toBigInt,
} from '../utils/savingsFormatters'
import { parseRupiahInput } from '../utils/moneyInput'
import { triggerNotificationRefresh } from '../composables/useNotifications'

export function useSavingsActions({ notify, reloadGoals }) {
  const availableBalance = ref(null)
  const isLoadingBalance = ref(true)
  const hasBalanceLoadError = ref(false)

  const showSavingActionModal = ref(false)
  const savingActionType = ref('deposit')
  const savingActionGoal = ref(null)
  const savingAmount = ref('')
  const savingActionError = ref('')
  const savingAmountError = ref('')
  const isSubmittingSavingAction = ref(false)
  const submissionAttempt = ref(null)
  const submissionUncertain = ref(false)

  const availableBalanceValue = computed(() => toBigInt(availableBalance.value ?? 0))
  const canDeposit = computed(() => (
    availableBalance.value !== null && availableBalanceValue.value > 0n
  ))

  async function withCsrfRetry(request) {
    try {
      return await request()
    } catch (error) {
      if (error.response?.status !== 419) throw error
      await initializeCsrf()
      return request()
    }
  }

  async function loadAvailableBalance({ quiet = false } = {}) {
    if (!quiet) isLoadingBalance.value = true

    try {
      const response = await api.get('/api/dashboard', {
        params: { chart_period: '7d' },
      })
      const balance = response.data?.data?.balances?.available_balance
        ?? response.data?.balances?.available_balance

      if (balance === undefined || balance === null) {
        throw new Error('Saldo tersedia tidak ditemukan pada respons dashboard.')
      }

      availableBalance.value = String(balance)
      hasBalanceLoadError.value = false
      } catch {
      hasBalanceLoadError.value = true
    } finally {
      isLoadingBalance.value = false
    }
  }

  function openSavingAction(goal, action) {
    if (action === 'deposit' && goal.status !== 'active') return
    if (action === 'withdrawal' && !['active', 'paused'].includes(goal.status)) return
    if (action === 'withdrawal' && toBigInt(goal.accumulated_amount) <= 0n) return

    savingActionType.value = action
    savingActionGoal.value = goal
    savingAmount.value = ''
    savingAmountError.value = ''
    savingActionError.value = ''
    submissionAttempt.value = null
    submissionUncertain.value = false
    showSavingActionModal.value = true

    if (action === 'deposit' && availableBalance.value === null) {
      loadAvailableBalance()
    }
  }

  function closeSavingActionModal() {
    if (isSubmittingSavingAction.value || submissionUncertain.value) return

    showSavingActionModal.value = false
    savingActionGoal.value = null
    savingAmount.value = ''
    savingActionError.value = ''
    savingAmountError.value = ''
    submissionAttempt.value = null
  }

  function clearSavingAmountError() {
    savingAmountError.value = ''
    savingActionError.value = ''
  }

  function validateSavingAction() {
    savingAmountError.value = ''
    savingActionError.value = ''

    const amountText = parseRupiahInput(savingAmount.value)
    if (amountText === null) {
      savingAmountError.value = 'Masukkan nominal Rupiah yang valid, misalnya 1.500.000.'
      return null
    }

    let amount
    try {
      amount = BigInt(amountText)
    } catch {
      savingAmountError.value = 'Nominal tidak valid.'
      return null
    }

    if (amount < 1n || amount > 1_000_000_000_000n) {
      savingAmountError.value = 'Nominal harus lebih dari 0 dan maksimal Rp1 triliun.'
      return null
    }

    if (savingActionType.value === 'deposit') {
      if (availableBalance.value === null) {
        savingActionError.value = 'Saldo tersedia belum berhasil dimuat. Muat ulang saldo sebelum menyetor.'
        return null
      }

      if (amount > availableBalanceValue.value) {
        savingAmountError.value = 'Setoran melebihi saldo tersedia.'
        return null
      }
    } else if (amount > toBigInt(savingActionGoal.value?.accumulated_amount)) {
      savingAmountError.value = 'Penarikan melebihi saldo pada target ini.'
      return null
    }

    return Number(amount)
  }


async function submitSavingAction() {
  if (isSubmittingSavingAction.value || !savingActionGoal.value) return

  const amount = validateSavingAction()
  if (amount === null) return

  const action = savingActionType.value
  const goal = savingActionGoal.value
  const description = `${action === 'deposit' ? 'Setor' : 'Tarik'} tabungan - ${goal.name}`.slice(0, 150)

  const fingerprint = JSON.stringify({
    type: 'saving',
    savings_goal_id: Number(goal.id),
    saving_action: action,
    amount,
    description,
  })

  if (submissionAttempt.value && submissionAttempt.value.fingerprint !== fingerprint) {
    savingActionError.value = 'Data tidak boleh diubah sebelum hasil transaksi terkonfirmasi. Ulangi dengan data yang sama.'
    return
  }

  if (!submissionAttempt.value) {
    try {
      const payload = {
        type: 'saving',
        category_id: null,
        savings_goal_id: Number(goal.id),
        saving_action: action,
        amount,
        transaction_date: getJakartaDate(),
        description,
        notes: null,
      }

      submissionAttempt.value = {
        key: createIdempotencyKey(),
        fingerprint,
        payload,
      }
    } catch (error) {
      savingActionError.value = error.message || 'Kunci transaksi aman tidak dapat dibuat.'
      return
    }
  }

  isSubmittingSavingAction.value = true

  try {
    let result

    // Tahap 1: Kirim transaksi dan pastikan hasilnya terkonfirmasi.
    try {
      const attempt = submissionAttempt.value

      result = await withCsrfRetry(
        () => createTransaction(attempt.payload, attempt.key),
      )
    } catch (error) {
      const status = error.response?.status
      const errors = error.response?.data?.errors

      if (status === 422) {
        submissionAttempt.value = null
        submissionUncertain.value = false

        savingAmountError.value = Array.isArray(errors?.amount)
          ? errors.amount[0]
          : ''

        savingActionError.value = savingAmountError.value
          ? ''
          : errorMessage(error, 'Transaksi tabungan tidak dapat diproses.')

      } else if (status === 409) {
        submissionAttempt.value = null
        submissionUncertain.value = false
        savingActionError.value = 'Terjadi konflik kunci transaksi. Silakan coba kirim ulang.'

      } else if (status !== 401) {
        // Jangan membuat key baru ketika hasil request belum diketahui.
        // Pengiriman ulang harus menggunakan key dan payload yang sama.
        submissionUncertain.value = true
        savingActionError.value = 'Respons belum terkonfirmasi. Tekan tombol kirim ulang dengan nominal yang sama agar transaksi tidak tercatat dua kali.'
      }

      return
    }

    // Tahap 2: API sudah mengonfirmasi transaksi berhasil.
    // Bersihkan state transaksi sebelum menjalankan refresh.
    showSavingActionModal.value = false
    savingActionGoal.value = null
    savingAmount.value = ''
    submissionAttempt.value = null
    submissionUncertain.value = false
    savingActionError.value = ''
    savingAmountError.value = ''

    clearPreloadedDashboard()

    const actionLabel = action === 'deposit' ? 'Setoran' : 'Penarikan'

    notify(
      result.replayed
        ? `${actionLabel} sebelumnya sudah berhasil dicatat.`
        : `${actionLabel} tabungan berhasil dicatat.`
    )

    triggerNotificationRefresh()

    // Tahap 3: Refresh data secara terpisah.
    // Kegagalan refresh tidak boleh mengubah status transaksi.
    void Promise.allSettled([
      reloadGoals({ quiet: true }),
      loadAvailableBalance({ quiet: true }),
    ])

  } finally {
    isSubmittingSavingAction.value = false
  }
}


  return {
    availableBalance,
    isLoadingBalance,
    hasBalanceLoadError,
    showSavingActionModal,
    savingActionType,
    savingActionGoal,
    savingAmount,
    savingActionError,
    savingAmountError,
    isSubmittingSavingAction,
    submissionUncertain,
    canDeposit,
    loadAvailableBalance,
    openSavingAction,
    closeSavingActionModal,
    clearSavingAmountError,
    submitSavingAction,
  }
}
