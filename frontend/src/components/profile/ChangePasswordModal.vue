<script setup>
import { ref } from 'vue'
import BaseModal from '../../components/common/BaseModal.vue'

const props = defineProps({
  // Callback async dari ProfileView; hasil request backend bisa ditunggu.
  submit: { type: Function, required: true },
})

const emit = defineEmits(['close', 'changed'])

const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const showCurrent = ref(false)
const showNew = ref(false)
const showConfirm = ref(false)
const isChanging = ref(false)
const errors = ref({})
const generalError = ref(null)

function toggleShow(field) {
  if (field === 'current') showCurrent.value = !showCurrent.value
  if (field === 'new') showNew.value = !showNew.value
  if (field === 'confirm') showConfirm.value = !showConfirm.value
}

function validate() {
  errors.value = {}
  generalError.value = null

  if (!currentPassword.value) {
    errors.value.current = 'Password saat ini wajib diisi.'
  }

  if (!newPassword.value) {
    errors.value.new = 'Password baru wajib diisi.'
  } else {
    if (newPassword.value.length < 12) {
      errors.value.new = 'Password minimal 12 karakter.'
    }
    if (newPassword.value.length > 128) {
      errors.value.new = 'Password maksimal 128 karakter.'
    }
  }

  if (!confirmPassword.value) {
    errors.value.confirm = 'Konfirmasi password wajib diisi.'
  } else if (newPassword.value !== confirmPassword.value) {
    errors.value.confirm = 'Konfirmasi password tidak cocok.'
  }

  return Object.keys(errors.value).length === 0
}

async function handleSubmit() {
  if (!validate()) return
  if (isChanging.value) return

  isChanging.value = true
  generalError.value = null

  try {
    await props.submit(
      currentPassword.value,
      newPassword.value,
      confirmPassword.value,
    )
    emit('changed')
  } catch (err) {
    const data = err.response?.data

    if (err.response?.status === 422) {
      // Laravel mengirim detail validasi per field di data.errors.
      if (data?.errors) {
        if (data.errors.current_password) {
          errors.value.current = data.errors.current_password[0]
        }
        if (data.errors.password) {
          errors.value.new = data.errors.password[0]
        }
        if (data.errors.password_confirmation) {
          errors.value.confirm = data.errors.password_confirmation[0]
        }
      } else if (data?.message === 'Password saat ini tidak sesuai.') {
        errors.value.current = data.message
      } else {
        generalError.value = data?.message || 'Gagal mengubah password.'
      }
    } else if (err.response?.status === 401) {
      generalError.value = 'Sesi Anda telah berakhir. Silakan login kembali.'
    } else if (err.response) {
      generalError.value = data?.message || 'Gagal mengubah password. Silakan coba lagi.'
    } else if (err.request) {
      // Request terkirim tetapi tidak ada respons: jaringan benar-benar gagal.
      generalError.value = 'Gagal mengubah password. Periksa koneksi lalu coba lagi.'
    } else {
      generalError.value = 'Gagal mengubah password.'
    }
  } finally {
    isChanging.value = false
  }
}

function handleClose() {
  currentPassword.value = ''
  newPassword.value = ''
  confirmPassword.value = ''
  showCurrent.value = false
  showNew.value = false
  showConfirm.value = false
  errors.value = {}
  generalError.value = null
  emit('close')
}
</script>

<template>
  <BaseModal @close="handleClose">
    <div class="change-password-modal">
      <h3>Ubah Password</h3>

      <p v-if="generalError" class="general-error">{{ generalError }}</p>

      <div class="form-group">
        <label for="current-password">Password Saat Ini</label>
        <div class="password-input-wrapper">
          <input
            id="current-password"
            :type="showCurrent ? 'text' : 'password'"
            v-model="currentPassword"
            autocomplete="current-password"
            :disabled="isChanging"
            @keydown.enter.prevent="handleSubmit"
          />
          <button
            type="button"
            class="toggle-password"
            @click="toggleShow('current')"
            :aria-label="showCurrent ? 'Sembunyikan password' : 'Tampilkan password'"
            :disabled="isChanging"
          >
            <svg v-if="!showCurrent" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
              <circle cx="12" cy="12" r="3"/>
            </svg>
            <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
              <line x1="1" y1="1" x2="23" y2="23"/>
            </svg>
          </button>
        </div>
        <p v-if="errors.current" class="field-error">{{ errors.current }}</p>
      </div>

      <div class="form-group">
        <label for="new-password">Password Baru</label>
        <div class="password-input-wrapper">
          <input
            id="new-password"
            :type="showNew ? 'text' : 'password'"
            v-model="newPassword"
            autocomplete="new-password"
            :disabled="isChanging"
            @keydown.enter.prevent="handleSubmit"
          />
          <button
            type="button"
            class="toggle-password"
            @click="toggleShow('new')"
            :aria-label="showNew ? 'Sembunyikan password' : 'Tampilkan password'"
            :disabled="isChanging"
          >
            <svg v-if="!showNew" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
              <circle cx="12" cy="12" r="3"/>
            </svg>
            <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
              <line x1="1" y1="1" x2="23" y2="23"/>
            </svg>
          </button>
        </div>
        <p v-if="errors.new" class="field-error">{{ errors.new }}</p>
      </div>

      <div class="form-group">
        <label for="confirm-password">Konfirmasi Password Baru</label>
        <div class="password-input-wrapper">
          <input
            id="confirm-password"
            :type="showConfirm ? 'text' : 'password'"
            v-model="confirmPassword"
            autocomplete="new-password"
            :disabled="isChanging"
            @keydown.enter.prevent="handleSubmit"
          />
          <button
            type="button"
            class="toggle-password"
            @click="toggleShow('confirm')"
            :aria-label="showConfirm ? 'Sembunyikan password' : 'Tampilkan password'"
            :disabled="isChanging"
          >
            <svg v-if="!showConfirm" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
              <circle cx="12" cy="12" r="3"/>
            </svg>
            <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
              <line x1="1" y1="1" x2="23" y2="23"/>
            </svg>
          </button>
        </div>
        <p v-if="errors.confirm" class="field-error">{{ errors.confirm }}</p>
      </div>

      <div class="modal-actions">
        <button class="btn-cancel" @click="handleClose" :disabled="isChanging">Batal</button>
        <button class="btn-save" @click="handleSubmit" :disabled="isChanging">
          <span v-if="isChanging">Mengubah...</span>
          <span v-else>Ubah Password</span>
        </button>
      </div>
    </div>
  </BaseModal>
</template>

<style scoped>
.change-password-modal {
  padding: 4px 0 0;
}

.change-password-modal h3 {
  font-size: 18px;
  font-weight: 700;
  color: #0d2220;
  margin: 0 0 20px;
}

.general-error {
  background: #fef3f2;
  color: #fb7185;
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 13px;
  margin-bottom: 16px;
}

.form-group {
  margin-bottom: 16px;
}

.form-group label {
  display: block;
  font-size: 13px;
  font-weight: 600;
  color: #0d2220;
  margin-bottom: 8px;
}

.password-input-wrapper {
  position: relative;
  display: flex;
  align-items: center;
}

.password-input-wrapper input {
  width: 100%;
  padding: 12px 48px 12px 14px;
  border: 1px solid #d1d9d7;
  border-radius: 10px;
  font-size: 14px;
  color: #0d2220;
  background: #fff;
  transition: border-color 0.15s, box-shadow 0.15s;
  box-sizing: border-box;
}

.password-input-wrapper input:focus {
  outline: none;
  border-color: #069c86;
  box-shadow: 0 0 0 3px rgba(6, 156, 134, 0.15);
}

.password-input-wrapper input:disabled {
  background: #f8faf9;
  color: #94a3b8;
}

.toggle-password {
  position: absolute;
  right: 12px;
  background: none;
  border: none;
  color: #94a3b8;
  cursor: pointer;
  padding: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: color 0.15s;
}

.toggle-password:hover:not(:disabled) {
  color: #069c86;
}

.toggle-password:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.field-error {
  font-size: 12px;
  color: #fb7185;
  margin: 6px 0 0;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  margin-top: 8px;
}

.btn-cancel,
.btn-save {
  padding: 10px 20px;
  border-radius: 10px;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.15s;
  border: none;
}

.btn-cancel {
  background: #fff;
  color: #475569;
  border: 1px solid #d1d9d7;
}

.btn-cancel:hover:not(:disabled) {
  background: #f1f5f4;
}

.btn-save {
  background: #069c86;
  color: #fff;
}

.btn-save:hover:not(:disabled) {
  background: #058772;
}

.btn-cancel:disabled,
.btn-save:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
</style>