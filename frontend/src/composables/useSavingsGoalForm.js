import { computed, ref } from 'vue'

import { parseRupiahInput } from '../utils/moneyInput'
import { errorMessage, toBigInt } from '../utils/savingsFormatters'

export const durationOptions = [
  { label: '1 bulan', value: 1 },
  { label: '3 bulan', value: 3 },
  { label: '6 bulan', value: 6 },
  { label: '12 bulan', value: 12 },
  { label: '24 bulan', value: 24 },
]

const FORM_FIELDS = [
  'name',
  'icon',
  'target_amount',
  'start_date',
  'duration_months',
  'description',
]

function emptyForm() {
  return {
    name: '',
    icon: 'wallet',
    target_amount: '',
    start_date: '',
    duration_months: '',
    description: '',
  }
}

export function isValidDateOnly(value) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false

  const [year, month, day] = value.split('-').map(Number)
  const date = new Date(Date.UTC(year, month - 1, day))

  return (
    date.getUTCFullYear() === year &&
    date.getUTCMonth() === month - 1 &&
    date.getUTCDate() === day
  )
}

/**
 * Mengelola state dan validasi form tambah/ubah target tabungan.
 * `createGoal` dan `updateGoal` berasal dari useSavingsGoals.
 */
export function useSavingsGoalForm({
  createGoal,
  updateGoal,
  notify = () => {},
} = {}) {
  const showFormModal = ref(false)
  const isEditing = ref(false)
  const editingGoalId = ref(null)
  const editingHasSchedule = ref(false)
  const isSaving = ref(false)

  const form = ref(emptyForm())
  const fieldErrors = ref({})
  const formError = ref('')

  const formTitle = computed(() => (
    isEditing.value ? 'Ubah Target' : 'Tambah Target'
  ))

  function resetForm() {
    form.value = emptyForm()
    fieldErrors.value = {}
    formError.value = ''
    editingGoalId.value = null
    isEditing.value = false
    editingHasSchedule.value = false
  }

  function openCreateModal() {
    if (isSaving.value) return
    resetForm()
    showFormModal.value = true
  }

  function openEditModal(goal) {
    if (isSaving.value || !goal) return

    resetForm()

    isEditing.value = true
    editingGoalId.value = goal.id
    // Target lama dengan deadline tetapi tanpa jadwal tetap boleh diedit.
    editingHasSchedule.value = Boolean(
      goal.start_date && goal.duration_months !== null,
    )

    form.value = {
      name: goal.name ?? '',
      icon: goal.icon ?? 'wallet',
      target_amount: String(goal.target_amount ?? '').split('.')[0],
      start_date: goal.start_date ?? '',
      duration_months: goal.duration_months != null
        ? String(goal.duration_months)
        : '',
      description: goal.description ?? '',
    }

    showFormModal.value = true
  }

  function closeFormModal() {
    if (isSaving.value) return
    showFormModal.value = false
    resetForm()
  }

  function clearFieldError(field) {
    delete fieldErrors.value[field]
    formError.value = ''
  }

  function setField(field, value) {
    form.value[field] = value
    clearFieldError(field)
  }

  function validateForm() {
    fieldErrors.value = {}
    formError.value = ''

    const name = form.value.name.trim()
    const rawAmount = String(form.value.target_amount).trim()
    const amountText = parseRupiahInput(rawAmount)
    const startDate = form.value.start_date
    const durationMonths = String(form.value.duration_months ?? '').trim()

    if (!name) {
      fieldErrors.value.name = 'Nama target wajib diisi.'
    } else if (name.length > 100) {
      fieldErrors.value.name = 'Nama target maksimal 100 karakter.'
    }

    if (!rawAmount) {
      fieldErrors.value.target_amount = 'Nominal target wajib diisi.'
    } else if (amountText === null || toBigInt(amountText) < 1n) {
      fieldErrors.value.target_amount =
        'Nominal target harus berupa bilangan bulat positif.'
    }

    const hasStartDate = Boolean(startDate)
    const hasDuration = Boolean(durationMonths)

    if (hasStartDate !== hasDuration) {
      if (!hasStartDate) {
        fieldErrors.value.start_date = 'Tanggal mulai wajib dipilih.'
      }

      if (!hasDuration) {
        fieldErrors.value.duration_months = 'Durasi target wajib dipilih.'
      }
    } else if (!isEditing.value && !hasStartDate) {
      fieldErrors.value.start_date = 'Tanggal mulai wajib dipilih.'
      fieldErrors.value.duration_months = 'Durasi target wajib dipilih.'
    } else if (
      isEditing.value
      && editingHasSchedule.value
      && !hasStartDate
    ) {
      fieldErrors.value.start_date =
        'Tanggal mulai dan durasi target yang sudah ditentukan harus tetap diisi.'
      fieldErrors.value.duration_months =
        'Tanggal mulai dan durasi target yang sudah ditentukan harus tetap diisi.'
    }

    if (hasStartDate && !isValidDateOnly(startDate)) {
      fieldErrors.value.start_date = 'Tanggal mulai tidak valid.'
    }

    if (
      hasDuration
      && ![1, 3, 6, 12, 24].includes(Number(durationMonths))
    ) {
      fieldErrors.value.duration_months = 'Pilihan durasi tidak valid.'
    }

    if (form.value.description.length > 2000) {
      fieldErrors.value.description = 'Deskripsi maksimal 2.000 karakter.'
    }

    return Object.keys(fieldErrors.value).length === 0
  }

  function buildPayload() {
    const payload = {
      name: form.value.name.trim(),
      icon: form.value.icon || 'wallet',
      target_amount: parseRupiahInput(String(form.value.target_amount).trim()),
      description: form.value.description.trim() || null,
    }

    // Jadwal selalu dikirim berpasangan; deadline dihitung backend.
    // Target lama tanpa jadwal diedit tanpa field jadwal, sehingga deadline
    // lama tetap dipertahankan oleh backend.
    if (form.value.start_date && form.value.duration_months) {
      payload.start_date = form.value.start_date
      payload.duration_months = Number(form.value.duration_months)
    }

    return payload
  }

  async function saveGoal() {
    if (isSaving.value || !validateForm()) return false

    const wasEditing = isEditing.value
    const goalId = editingGoalId.value
    const payload = buildPayload()

    isSaving.value = true

    try {
      if (wasEditing) {
        await updateGoal(goalId, payload)
      } else {
        await createGoal(payload)
      }
    } catch (error) {
      const errors = error.response?.data?.errors

      if (error.response?.status === 422 && errors && typeof errors === 'object') {
        for (const field of FORM_FIELDS) {
          if (Array.isArray(errors[field]) && errors[field][0]) {
            fieldErrors.value[field] = errors[field][0]
          }
        }
      }

      formError.value = Object.keys(fieldErrors.value).length > 0
        ? ''
        : errorMessage(error, 'Target tabungan belum berhasil disimpan.')

      return false
    } finally {
      isSaving.value = false
    }

    showFormModal.value = false
    resetForm()
    notify(wasEditing
      ? 'Target tabungan berhasil diperbarui.'
      : 'Target tabungan berhasil dibuat.')

    return true
  }

  return {
    showFormModal,
    isEditing,
    editingGoalId,
    isSaving,
    form,
    fieldErrors,
    formError,
    formTitle,
    durationOptions,

    resetForm,
    openCreateModal,
    openEditModal,
    closeFormModal,
    clearFieldError,
    setField,
    saveGoal,
  }
}
