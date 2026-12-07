<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { AlertCircle, Plus, RefreshCw } from 'lucide-vue-next'

import { getCurrentUser } from '../api/auth'
import api, { initializeCsrf } from '../api/http'
import { clearPreloadedDashboard } from '../api/dashboard'
import { useSavingsActions } from '../composables/useSavingsActions'
import { useSavingsGoals } from '../composables/useSavingsGoals'
import { useSavingsGoalForm } from '../composables/useSavingsGoalForm'
import { statusLabel } from '../utils/savingsFormatters'

import SavingsGoalsHeader from '../components/savings-goals/SavingsGoalsHeader.vue'
import SavingsGoalSummary from '../components/savings-goals/SavingsGoalSummary.vue'
import SavingsGoalFilters from '../components/savings-goals/SavingsGoalFilters.vue'
import SavingsGoalCard from '../components/savings-goals/SavingsGoalCard.vue'
import SavingsGoalFormModal from '../components/savings-goals/SavingsGoalFormModal.vue'
import SavingsActionModal from '../components/savings-goals/SavingsActionModal.vue'
import SavingsGoalConfirmDialog from '../components/savings-goals/SavingsGoalConfirmDialog.vue'
import AppSidebar from '../components/layout/AppSidebar.vue'
import ToastMessage from '../components/common/ToastMessage.vue'

const router = useRouter()

/* ---------- State halaman ---------- */

const currentUserName = ref('Pengguna Arusly')
const currentUser = ref(null)
const mobileMenuOpen = ref(false)
const isLoggingOut = ref(false)
const toastMessage = ref('')

const openMenuId = ref(null)
const actionDialog = ref(null)
const isConfirmingAction = ref(false)

let toastTimer

function showToast(message) {
  toastMessage.value = message
  window.clearTimeout(toastTimer)
  toastTimer = window.setTimeout(() => {
    toastMessage.value = ''
  }, 2800)
}

/* ---------- Data target (composable) ---------- */

const {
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
} = useSavingsGoals({ notify: showToast })

/* ---------- Form target (composable) ---------- */

const {
  showFormModal,
  isEditing,
  isSaving,
  form,
  fieldErrors,
  formError,
  openCreateModal,
  openEditModal,
  closeFormModal,
  setField,
  saveGoal,
} = useSavingsGoalForm({ createGoal, updateGoal, notify: showToast })

/* ---------- Setor / tarik (composable) ---------- */

const {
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
} = useSavingsActions({
  notify: showToast,
  reloadGoals: loadGoals,
})

const isOverlayOpen = computed(() => (
  showFormModal.value
  || showSavingActionModal.value
  || Boolean(actionDialog.value)
))

/* ---------- Menu kartu & dialog konfirmasi ---------- */

function toggleMenu(id) {
  openMenuId.value = openMenuId.value === id ? null : id
}

function closeMenu() {
  openMenuId.value = null
}

function editGoal(goal) {
  closeMenu()
  openEditModal(goal)
}

function handleChangeStatus(goal, status) {
  closeMenu()
  changeStatus(goal, status)
}

function askArchive(goal) {
  closeMenu()
  actionDialog.value = {
    type: 'archive',
    goal,
    title: 'Arsipkan target tabungan?',
    message: `Target “${goal.name}” akan dipindahkan ke arsip. Target yang diarsipkan tidak dapat diaktifkan kembali, tetapi riwayat transaksinya tetap tersimpan.`,
    confirmLabel: 'Arsipkan Target',
  }
}

function askDelete(goal) {
  if (Number(goal.transaction_count) > 0) return

  closeMenu()
  actionDialog.value = {
    type: 'delete',
    goal,
    title: 'Hapus target tabungan?',
    message: `Target “${goal.name}” akan dihapus permanen. Tindakan ini tidak dapat dibatalkan.`,
    confirmLabel: 'Hapus Target',
  }
}

function closeActionDialog() {
  if (isConfirmingAction.value) return
  actionDialog.value = null
}

async function confirmAction() {
  if (!actionDialog.value || isConfirmingAction.value) return

  const { type, goal } = actionDialog.value
  isConfirmingAction.value = true

  try {
    const success = type === 'archive'
      ? await changeStatus(goal, 'archived')
      : await deleteGoal(goal)

    if (success) actionDialog.value = null
  } finally {
    isConfirmingAction.value = false
  }
}

function onSavingAmountInput(digits) {
  savingAmount.value = digits
  clearSavingAmountError()
}

/* ---------- Pengguna & navigasi ---------- */

async function loadCurrentUser() {
  try {
    const user = await getCurrentUser()

    if (user) {
      currentUser.value = user
      currentUserName.value = user.name || 'Pengguna Arusly'
    }
  } catch {
    // Route guard mengelola sesi.
  }
}

function navigate(item) {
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
        if (retryError.response?.status === 401) redirectToLogin()
        else showToast('Sesi keamanan kedaluwarsa. Muat ulang halaman.')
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
  if (event.key !== 'Escape') return
  if (showSavingActionModal.value) closeSavingActionModal()
  else if (actionDialog.value) closeActionDialog()
  else if (showFormModal.value) closeFormModal()
  else if (openMenuId.value !== null) closeMenu()
  else if (mobileMenuOpen.value) mobileMenuOpen.value = false
}

watch(isOverlayOpen, (open) => {
  document.body.style.overflow = open ? 'hidden' : ''
})

onMounted(() => {
  loadGoals()
  loadCurrentUser()
  window.addEventListener('keydown', handleEscape)
  document.addEventListener('click', closeMenu)
})

onBeforeUnmount(() => {
  window.clearTimeout(toastTimer)
  window.removeEventListener('keydown', handleEscape)
  document.removeEventListener('click', closeMenu)
  document.body.style.overflow = ''
})
</script>

<template>
  <div class="sg-shell">
    <AppSidebar
      active-nav="Target Tabungan"
      :mobile-menu-open="mobileMenuOpen"
      :is-logging-out="isLoggingOut"
      @close="mobileMenuOpen = false"
      @navigate="navigate"
      @logout="handleLogout"
      @tip="showToast('Setor tabungan secara rutin agar target lebih cepat tercapai.')"
    />

    <main class="sg-main">
      <SavingsGoalsHeader
        :user-name="currentUserName"
        :user="currentUser"
        :menu-open="mobileMenuOpen"
        @open-menu="mobileMenuOpen = true"
        @notify="showToast"
        @profile="navigate({ label: 'Profil', route: 'profile' })"
        @create="openCreateModal"
      />

      <SavingsGoalSummary
        :total-accumulated="totalAccumulated"
        :total-target="totalTarget"
        :total-progress="totalProgress"
        :active-goal-count="activeGoalCount"
        :goal-count="goals.length"
        :is-loading="isLoading"
      />

      <SavingsGoalFilters
        :selected="selectedFilter"
        @change="selectedFilter = $event"
      />

      <div v-if="isLoading && goals.length === 0" class="sg-state" role="status">
        <RefreshCw :size="22" class="savings-spin" />
        <span>Memuat target tabungan...</span>
      </div>

      <div v-else-if="hasLoadError && goals.length === 0" class="sg-state" role="alert">
        <AlertCircle :size="24" />
        <strong>Target tabungan belum berhasil dimuat.</strong>
        <span>Periksa koneksi lalu coba kembali.</span>
        <button type="button" class="savings-secondary-button" @click="loadGoals()">Coba Lagi</button>
      </div>

      <template v-else>
        <div v-if="filteredGoals.length === 0 && !showAddCard" class="sg-state">
          <strong>Belum ada target {{ statusLabel(selectedFilter).toLowerCase() }}</strong>
          <span>Target dengan status ini akan muncul di sini.</span>
        </div>

        <div v-else class="sg-grid">
          <SavingsGoalCard
            v-for="goal in filteredGoals"
            :key="goal.id"
            :goal="goal"
            :menu-open="openMenuId === goal.id"
            :mutating="mutatingGoalId === goal.id"
            @toggle-menu="toggleMenu(goal.id)"
            @edit="editGoal(goal)"
            @change-status="handleChangeStatus(goal, $event)"
            @archive="askArchive(goal)"
            @delete="askDelete(goal)"
            @deposit="openSavingAction(goal, 'deposit')"
            @withdraw="openSavingAction(goal, 'withdrawal')"
          />

          <article v-if="showAddCard" class="sg-new-card">
            <span class="sg-new-icon"><Plus :size="20" /></span>
            <h3>Tambah Target Baru</h3>
            <p>Mulai rencanakan tujuan keuangan kamu selanjutnya.</p>
            <button type="button" @click="openCreateModal"><Plus :size="14" /> Tambah Target</button>
          </article>
        </div>
      </template>
    </main>

    <ToastMessage :message="toastMessage" />

    <SavingsGoalFormModal
      :show="showFormModal"
      :is-editing="isEditing"
      :is-saving="isSaving"
      :form="form"
      :field-errors="fieldErrors"
      :form-error="formError"
      @close="closeFormModal"
      @submit="saveGoal"
      @update-field="setField"
    />

    <SavingsActionModal
      :show="showSavingActionModal"
      :type="savingActionType"
      :goal="savingActionGoal"
      :amount="savingAmount"
      :amount-error="savingAmountError"
      :action-error="savingActionError"
      :available-balance="availableBalance"
      :is-loading-balance="isLoadingBalance"
      :has-balance-load-error="hasBalanceLoadError"
      :can-deposit="canDeposit"
      :is-submitting="isSubmittingSavingAction"
      :submission-uncertain="submissionUncertain"
      @close="closeSavingActionModal"
      @submit="submitSavingAction"
      @update-amount="onSavingAmountInput"
      @reload-balance="loadAvailableBalance()"
    />

    <SavingsGoalConfirmDialog
      :dialog="actionDialog"
      :is-confirming="isConfirmingAction"
      @close="closeActionDialog"
      @confirm="confirmAction"
    />
  </div>
</template>

<!-- Style bersama untuk komponen fitur target tabungan. -->
<style>
.sg-shell, .sg-shell *, .sg-shell *::before, .sg-shell *::after { box-sizing: border-box; }
.sg-shell { --green: #0f7b68; --soft: #e6f5ef; --line: #e8eeec; --muted: #7b8794; color: #17252f; font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
.sg-shell button { font-family: inherit; cursor: pointer; }
.sg-shell button:disabled { cursor: not-allowed; opacity: .5; }
.sg-shell h1, .sg-shell h2, .sg-shell h3, .sg-shell p, .sg-shell ul { margin: 0; }
.sg-grow { flex: 1; min-width: 0; }

/* Modal & form yang dipakai bersama oleh beberapa komponen. */
.savings-confirm-modal { max-width: 390px; text-align: center; }
.savings-modal-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
.savings-modal h2 { font-size: 17px; }
.savings-modal-close { padding: 6px; border: 0; background: none; }
.savings-form { display: flex; flex-direction: column; gap: 14px; }
.savings-form-field { display: flex; flex-direction: column; gap: 6px; }
.savings-form-field label { font-size: 12px; font-weight: 700; }
.savings-form-field input { width: 100%; min-width: 0; height: 42px; padding: 0 12px; border: 1px solid #dfe7e5; border-radius: 8px; background: #fff; font-family: inherit; font-size: 14px; }
.savings-form-field > input:focus { border-color: var(--green); outline: 2px solid #cdeedf; }
.savings-form-field input[aria-invalid="true"] { border-color: #e8a2a8; }
.savings-form-field small { color: var(--muted); font-size: 11px; }
.savings-field-error, .savings-form-error { color: #c43f50; font-size: 12px; }
.savings-form-error { display: flex; gap: 7px; }
.savings-modal-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px; }
.savings-primary-button, .savings-secondary-button { min-height: 40px; display: inline-flex; align-items: center; justify-content: center; gap: 7px; padding: 0 15px; border: 1px solid transparent; border-radius: 9px; font-size: 12px; font-weight: 700; }
.savings-primary-button { background: var(--green); color: #fff; }
.savings-secondary-button { border-color: var(--line); background: #fff; }
.savings-danger-button { background: #d14a5b; }
.savings-spin { animation: savings-spin .9s linear infinite; }
@keyframes savings-spin { to { transform: rotate(360deg); } }

@media (max-width: 640px) {
  .savings-form-field input,
  .savings-form-field select,
  .savings-form-field textarea {
    font-size: 16px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .savings-spin { animation: none; }
}
</style>

<style scoped>
.sg-shell { width: 100%; min-height: 100vh; display: flex; background: #f5f9f8; }
.sg-main { flex: 1; min-width: 0; max-width: 1200px; margin: 0 auto; padding: 28px 24px; }

/* Sidebar global memakai position: fixed di ≥641px, jadi konten butuh offset yang sama. */
@media (min-width: 641px) {
  .sg-main { margin-left: 208px; }
}

@media (min-width: 641px) and (max-width: 900px) {
  .sg-main { margin-left: 190px; }
}

.sg-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 205px), 1fr)); align-items: start; gap: 16px; }
.sg-new-card { min-width: 0; border-radius: 12px; align-self: stretch; min-height: 175px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 16px; border: 1px dashed #9fd5c1; text-align: center; }
.sg-new-icon { width: 34px; height: 34px; display: grid; place-items: center; border-radius: 50%; background: var(--soft); color: var(--green); }
.sg-new-card h3 { font-size: 12px; }
.sg-new-card p { color: var(--muted); font-size: 11px; line-height: 1.5; }
.sg-new-card button { width: 100%; min-height: 32px; display: flex; align-items: center; justify-content: center; gap: 5px; margin-top: 4px; border: 1px solid var(--green); border-radius: 8px; background: none; color: var(--green); font-size: 11px; font-weight: 700; }
.sg-state { min-height: 200px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 9px; color: var(--muted); font-size: 12px; text-align: center; }

@media (max-width: 860px) {
  .sg-main { padding: 18px; }
}

@media (max-width: 640px) {
  .sg-main { padding: 14px 14px 80px; margin-left: 0; }
  .sg-grid { grid-template-columns: minmax(0, 1fr); gap: 12px; }
  .sg-new-card button { min-height: 40px; }
}
</style>
