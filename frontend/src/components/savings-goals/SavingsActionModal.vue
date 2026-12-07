<script setup>
import { AlertCircle, CalendarDays, RefreshCw, X } from 'lucide-vue-next'
import BaseModal from '../common/BaseModal.vue'
import { formatRupiah } from '../../utils/savingsFormatters'
import { formatRupiahInput, formatRupiahInputEvent } from '../../utils/moneyInput'

defineProps({
  show: Boolean,
  type: { type: String, default: 'deposit' },
  goal: { type: Object, default: null },
  amount: { type: String, default: '' },
  amountError: { type: String, default: '' },
  actionError: { type: String, default: '' },
  availableBalance: { type: [String, Number], default: null },
  isLoadingBalance: Boolean,
  hasBalanceLoadError: Boolean,
  canDeposit: Boolean,
  isSubmitting: Boolean,
  submissionUncertain: Boolean,
})
const emit = defineEmits(['close', 'submit', 'update-amount', 'reload-balance'])

function onAmountInput(event) {
  emit('update-amount', formatRupiahInputEvent(event))
}
</script>

<template>
  <BaseModal
    v-if="show && goal"
    role="dialog"
    aria-labelledby="saving-action-title"
    @close="emit('close')"
  >
    <header class="savings-modal-header">
      <div>
        <h2 id="saving-action-title">{{ type === 'deposit' ? 'Setor Tabungan' : 'Tarik Tabungan' }}</h2>
      </div>
      <button
        type="button"
        class="savings-modal-close"
        aria-label="Tutup"
        :disabled="isSubmitting || submissionUncertain"
        @click="emit('close')"
      >
        <X :size="19" />
      </button>
    </header>

    <form class="savings-form" @submit.prevent="emit('submit')">
      <div class="sg-saving-context">
        <strong>{{ goal.name }}</strong>
        <template v-if="type === 'deposit'">
          <span>Saldo tersedia</span>
          <b>{{ isLoadingBalance ? 'Memuat saldo...' : availableBalance === null ? 'Saldo belum tersedia' : formatRupiah(availableBalance) }}</b>
          <small>Setoran mengurangi saldo tersedia dan menambah progres target.</small>
          <button v-if="hasBalanceLoadError" type="button" class="sg-balance-retry" :disabled="isLoadingBalance" @click="emit('reload-balance')">Muat ulang saldo</button>
        </template>
        <template v-else>
          <span>Saldo pada target ini</span>
          <b>{{ formatRupiah(goal.accumulated_amount) }}</b>
          <small>Penarikan mengurangi progres target dan mengembalikan dana ke saldo tersedia.</small>
        </template>
      </div>

      <div class="savings-form-field">
        <label for="saving-action-amount">Nominal {{ type === 'deposit' ? 'setoran' : 'penarikan' }} (Rp)</label>
        <input
          id="saving-action-amount"
          :value="formatRupiahInput(amount)"
          type="text"
          inputmode="numeric"
          placeholder="100.000"
          :disabled="isSubmitting || submissionUncertain"
          :aria-invalid="Boolean(amountError)"
          @input="onAmountInput"
        />
        <span v-if="amountError" class="savings-field-error">{{ amountError }}</span>
        <small>{{ type === 'deposit' ? 'Nominal tidak boleh melebihi saldo tersedia.' : 'Nominal tidak boleh melebihi saldo target.' }}</small>
      </div>

      <div class="sg-saving-date-note">
        <CalendarDays :size="14" /> Transaksi dicatat menggunakan tanggal hari ini (WIB).
      </div>

      <div v-if="actionError" class="savings-form-error" role="alert">
        <AlertCircle :size="16" />{{ actionError }}
      </div>

      <footer class="savings-modal-actions">
        <button type="button" class="savings-secondary-button" :disabled="isSubmitting || submissionUncertain" @click="emit('close')">Batal</button>
        <button type="submit" class="savings-primary-button" :disabled="isSubmitting || (type === 'deposit' && !canDeposit)">
          <RefreshCw v-if="isSubmitting" :size="15" class="savings-spin" />
          <span>{{ isSubmitting ? 'Memproses...' : submissionUncertain ? 'Kirim Ulang' : type === 'deposit' ? 'Setor Tabungan' : 'Tarik Tabungan' }}</span>
        </button>
      </footer>
    </form>
  </BaseModal>
</template>

<style scoped>
.sg-saving-context { display: flex; flex-direction: column; gap: 5px; padding: 12px; border: 1px solid #d3eee2; border-radius: 10px; background: #f2faf6; }
.sg-saving-context strong { color: #17252f; font-size: 14px; }
.sg-saving-context span, .sg-saving-context small { color: var(--muted); font-size: 11px; }
.sg-saving-context b { font-size: 15px; }
.sg-balance-retry { align-self: flex-start; padding: 0; border: 0; background: none; color: var(--green); font-size: 11px; font-weight: 700; }
.sg-saving-date-note { display: flex; align-items: center; gap: 7px; color: var(--muted); font-size: 11px; }
</style>
