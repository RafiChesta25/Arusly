<script setup>
import { AlertCircle, CalendarDays, Clock, RefreshCw, Target, X } from 'lucide-vue-next'
import BaseModal from '../common/BaseModal.vue'
import { durationOptions } from '../../composables/useSavingsGoalForm'
import { savingsIconOptions } from '../../utils/savingsIcons'
import { formatRupiahInput, formatRupiahInputEvent } from '../../utils/moneyInput'

defineProps({
  show: Boolean,
  isEditing: Boolean,
  isSaving: Boolean,
  form: { type: Object, required: true },
  fieldErrors: { type: Object, default: () => ({}) },
  formError: { type: String, default: '' },
})
const emit = defineEmits(['close', 'submit', 'update-field'])

function updateField(field, event) {
  emit('update-field', field, event.target.value)
}

function updateAmountField(event) {
  emit('update-field', 'target_amount', formatRupiahInputEvent(event))
}
</script>

<template>
  <BaseModal
    v-if="show"
    role="dialog"
    aria-labelledby="savings-form-title"
    @close="emit('close')"
  >
    <header class="savings-modal-header">
      <div>
        <h2 id="savings-form-title">{{ isEditing ? 'Ubah Target' : 'Tambah Target' }}</h2>
        <p class="savings-modal-subtitle">
          Atur target tabunganmu untuk mencapai tujuan finansialmu.
        </p>
      </div>

      <button
        type="button"
        class="savings-modal-close"
        aria-label="Tutup"
        :disabled="isSaving"
        @click="emit('close')"
      >
        <X :size="19" />
      </button>
    </header>

    <form class="savings-form" @submit.prevent="emit('submit')">
      <!-- Nama Target -->
      <div class="savings-form-field">
        <label for="savings-goal-name">Nama Target</label>

        <div class="savings-input-with-icon">
          <Target :size="15" />

          <input
            id="savings-goal-name"
            :value="form.name"
            type="text"
            maxlength="100"
            placeholder="Contoh: Liburan ke Bali"
            autocomplete="off"
            :aria-invalid="Boolean(fieldErrors.name)"
            @input="updateField('name', $event)"
          />
        </div>

        <span v-if="fieldErrors.name" class="savings-field-error">
          {{ fieldErrors.name }}
        </span>
      </div>

      <!-- Ikon Target -->
      <div class="savings-form-field">
        <label>Ikon Target</label>

        <div class="savings-icon-picker" role="group" aria-label="Pilih ikon target">
          <button
            v-for="option in savingsIconOptions"
            :key="option.value"
            type="button"
            class="savings-icon-option"
            :class="{ active: form.icon === option.value }"
            :aria-label="option.label"
            :aria-pressed="form.icon === option.value"
            :title="option.label"
            :disabled="isSaving"
            @click="emit('update-field', 'icon', option.value)"
          >
            <component :is="option.component" :size="16" />
          </button>
        </div>

        <span v-if="fieldErrors.icon" class="savings-field-error">
          {{ fieldErrors.icon }}
        </span>
      </div>

      <!-- Nominal Target -->
      <div class="savings-form-field">
        <label for="savings-goal-amount">Nominal Target</label>

        <div
          class="savings-input-with-prefix"
          :class="{ invalid: Boolean(fieldErrors.target_amount) }"
        >
          <span>Rp</span>

          <input
            id="savings-goal-amount"
            :value="formatRupiahInput(form.target_amount)"
            type="text"
            inputmode="numeric"
            placeholder="Masukkan nominal"
            autocomplete="off"
            :aria-invalid="Boolean(fieldErrors.target_amount)"
            @input="updateAmountField"
          />
        </div>

        <span v-if="fieldErrors.target_amount" class="savings-field-error">
          {{ fieldErrors.target_amount }}
        </span>
      </div>

      <!-- Jadwal Target -->
      <div class="savings-form-field">
        <label>Target Tercapai dalam</label>

        <div class="savings-form-schedule">
          <div class="savings-form-field">
            <div
              class="savings-select-wrapper"
              :class="{ invalid: Boolean(fieldErrors.start_date) }"
            >
              <CalendarDays :size="14" />

              <input
                id="savings-goal-start-date"
                :value="form.start_date"
                type="date"
                aria-label="Tanggal mulai target"
                :aria-invalid="Boolean(fieldErrors.start_date)"
                @change="updateField('start_date', $event)"
              />
            </div>

            <span v-if="fieldErrors.start_date" class="savings-field-error">
              {{ fieldErrors.start_date }}
            </span>
          </div>

          <div class="savings-form-field">
            <div
              class="savings-select-wrapper"
              :class="{ invalid: Boolean(fieldErrors.duration_months) }"
            >
              <Clock :size="14" />

              <select
                id="savings-goal-duration"
                :value="form.duration_months"
                aria-label="Durasi target"
                :aria-invalid="Boolean(fieldErrors.duration_months)"
                @change="updateField('duration_months', $event)"
              >
                <option value="" disabled>Pilih durasi</option>

                <option
                  v-for="option in durationOptions"
                  :key="option.value"
                  :value="String(option.value)"
                >
                  {{ option.label }}
                </option>
              </select>
            </div>

            <span v-if="fieldErrors.duration_months" class="savings-field-error">
              {{ fieldErrors.duration_months }}
            </span>
          </div>
        </div>
      </div>

      <!-- Deskripsi -->
      <div class="savings-form-field">
        <label for="savings-goal-description">
          Deskripsi (Opsional)
        </label>

        <textarea
          id="savings-goal-description"
          :value="form.description"
          rows="3"
          maxlength="2000"
          placeholder="Tambahkan deskripsi tentang target ini..."
          :aria-invalid="Boolean(fieldErrors.description)"
          @input="updateField('description', $event)"
        ></textarea>

        <span v-if="fieldErrors.description" class="savings-field-error">
          {{ fieldErrors.description }}
        </span>
      </div>

      <div v-if="formError" class="savings-form-error" role="alert">
        <AlertCircle :size="16" />
        {{ formError }}
      </div>

      <footer class="savings-modal-actions">
        <button
          type="button"
          class="savings-secondary-button"
          :disabled="isSaving"
          @click="emit('close')"
        >
          Batal
        </button>

        <button
          type="submit"
          class="savings-primary-button"
          :disabled="isSaving"
        >
          <RefreshCw v-if="isSaving" :size="15" class="savings-spin" />
          <span>{{ isSaving ? 'Menyimpan...' : isEditing ? 'Simpan Perubahan' : 'Simpan Target' }}</span>
        </button>
      </footer>
    </form>
  </BaseModal>
</template>

<style scoped>
.savings-modal-header {
  align-items: flex-start;
}

.savings-modal-subtitle {
  margin-top: 4px !important;
  color: var(--muted);
  font-size: 11px;
  line-height: 1.5;
}

.savings-icon-picker {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.savings-icon-option {
  width: 38px;
  height: 38px;
  display: grid;
  place-items: center;
  border: 1px solid #dfe7e5;
  border-radius: 50%;
  background: #fff;
  color: #536171;
}

.savings-icon-option.active {
  border-color: var(--green);
  background: var(--soft);
  color: var(--green);
}

.savings-icon-option:focus-visible {
  outline: 2px solid #cdeedf;
  outline-offset: 1px;
}

.savings-input-with-icon,
.savings-input-with-prefix,
.savings-select-wrapper {  min-width: 0;
  height: 42px;
  display: flex;
  align-items: center;
  border: 1px solid #dfe7e5;
  border-radius: 9px;
  background: #fff;
}

.savings-input-with-icon {
  gap: 9px;
  padding: 0 11px;
  color: var(--muted);
}

.savings-input-with-icon input {
  height: 100%;
  padding: 0;
  border: 0;
  outline: 0;
}

/* Satu focus ring saja, pada wrapper. */
.savings-input-with-icon:focus-within,
.savings-input-with-prefix:focus-within,
.savings-select-wrapper:focus-within {
  outline: 2px solid #cdeedf;
}

.savings-input-with-prefix {
  overflow: hidden;
}

.savings-input-with-prefix > span {
  height: 100%;
  min-width: 43px;
  display: grid;
  place-items: center;
  border-right: 1px solid #e8eeec;
  color: #536171;
  font-size: 12px;
}

.savings-input-with-prefix input {
  height: 100%;
  border: 0;
  border-radius: 0;
  outline: 0;
}

.savings-input-with-prefix input:focus {
  border: 0;
  outline: 0;
}

.savings-input-with-prefix.invalid,
.savings-select-wrapper.invalid {
  border-color: #e8a2a8;
}

.savings-form-schedule {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.savings-select-wrapper {
  gap: 8px;
  padding: 0 10px;
  color: var(--muted);
}

.savings-select-wrapper input,
.savings-select-wrapper select {
  width: 100%;
  min-width: 0;
  height: 100%;
  padding: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: #536171;
  font-family: inherit;
  font-size: 11px;
}

.savings-select-wrapper input:focus,
.savings-select-wrapper select:focus {
  border: 0;
  outline: 0;
}

.savings-form-field textarea {
  width: 100%;
  min-height: 86px;
  resize: vertical;
  padding: 11px 12px;
  border: 1px solid #dfe7e5;
  border-radius: 9px;
  background: #fff;
  font-family: inherit;
  font-size: 12px;
  line-height: 1.5;
}

.savings-form-field textarea:focus {
  border-color: var(--green);
  outline: 2px solid #cdeedf;
}

.savings-form-field textarea[aria-invalid="true"] {
  border-color: #e8a2a8;
}

@media (max-width: 640px) {
  .savings-form-field input,
  .savings-form-field select,
  .savings-form-field textarea,
  .savings-select-wrapper input,
  .savings-select-wrapper select {
    font-size: 16px;
  }
}

@media (max-width: 420px) {
  .savings-form-schedule {
    grid-template-columns: 1fr;
  }
}
</style>
