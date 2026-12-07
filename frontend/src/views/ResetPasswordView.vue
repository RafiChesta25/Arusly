<script setup>
import { computed, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { LockKeyhole, Eye, EyeOff, ArrowRight } from 'lucide-vue-next'
import AuthLayout from '../components/auth/AuthLayout.vue'
import { initializeCsrf } from '../api/http'
import { resetPassword } from '../api/auth'

const route = useRoute()

const email = String(route.query.email ?? '').trim().toLowerCase()
const token = String(route.params.token ?? '')

const hasResetLink = computed(() => Boolean(email && token))

const newPassword = ref('')
const confirmPassword = ref('')
const newPasswordVisible = ref(false)
const confirmPasswordVisible = ref(false)
const isSubmitting = ref(false)
const isReset = ref(false)
const errorMessage = ref('')
const newPasswordError = ref('')
const confirmPasswordError = ref('')

function clearErrors() {
  errorMessage.value = ''
  newPasswordError.value = ''
  confirmPasswordError.value = ''
}

function validateForm() {
  clearErrors()
  let valid = true

  if (!newPassword.value) {
    newPasswordError.value = 'Password baru wajib diisi.'
    valid = false
  } else if (newPassword.value.length < 12) {
    newPasswordError.value = 'Password minimal 12 karakter.'
    valid = false
  } else if (newPassword.value.length > 128) {
    newPasswordError.value = 'Password maksimal 128 karakter.'
    valid = false
  }

  if (!confirmPassword.value) {
    confirmPasswordError.value = 'Konfirmasi password wajib diisi.'
    valid = false
  } else if (newPassword.value !== confirmPassword.value) {
    confirmPasswordError.value = 'Konfirmasi password tidak cocok.'
    valid = false
  }

  return valid
}

async function handleSubmit() {
  if (isSubmitting.value || !validateForm()) return

  isSubmitting.value = true

  try {
    await initializeCsrf()
    await resetPassword(email, token, newPassword.value, confirmPassword.value)
    isReset.value = true
  } catch (error) {
    const status = error.response?.status
    const responseData = error.response?.data

    newPasswordError.value = responseData?.errors?.password?.[0] ?? ''
    confirmPasswordError.value = responseData?.errors?.password_confirmation?.[0] ?? ''

    if (status === 422) {
      errorMessage.value = responseData?.message
        || 'Tautan reset password tidak valid atau sudah kedaluwarsa.'
    } else if (status === 429) {
      errorMessage.value = responseData?.message
        || 'Terlalu banyak permintaan. Silakan coba kembali nanti.'
    } else if (status === 419) {
      errorMessage.value = 'Sesi keamanan kedaluwarsa. Muat ulang halaman, lalu coba kembali.'
    } else if (status >= 500) {
      errorMessage.value = 'Terjadi gangguan pada server. Silakan coba kembali.'
    } else if (!status) {
      errorMessage.value = 'Tidak dapat terhubung ke server. Pastikan koneksi internet kamu.'
    } else {
      errorMessage.value = responseData?.message || 'Password belum berhasil direset.'
    }
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <AuthLayout active-tab="reset">
    <div v-if="!hasResetLink" class="auth-form">
      <div class="auth-form-heading">
        <h1>Tautan Tidak Valid</h1>
        <p>Tautan reset password tidak lengkap atau sudah tidak berlaku.</p>
      </div>

      <p class="auth-form-alert" role="alert">
        Minta tautan reset password baru untuk melanjutkan.
      </p>

      <RouterLink class="submit-button" to="/forgot-password">
        Minta Tautan Baru
      </RouterLink>

      <RouterLink class="auth-back-link" to="/login">Kembali ke Login</RouterLink>
    </div>

    <div v-else-if="isReset" class="auth-form">
      <div class="auth-form-heading">
        <h1>Password Berhasil Direset</h1>
        <p>Password baru kamu sudah aktif. Silakan login menggunakan password tersebut.</p>
      </div>

      <RouterLink class="submit-button" to="/login">Kembali ke Login</RouterLink>
    </div>

    <form v-else class="auth-form" novalidate @submit.prevent="handleSubmit">
      <div class="auth-form-heading">
        <h1>Reset Password</h1>
        <p>Buat password baru untuk akun Arusly kamu.</p>
      </div>

      <div class="field-group">
        <label for="reset-password">Password Baru</label>
        <div class="input-wrap password-wrap" :class="{ 'input-invalid': newPasswordError }">
          <LockKeyhole class="field-icon" :size="14" stroke-width="1.8" />
          <input
            id="reset-password"
            v-model="newPassword"
            :type="newPasswordVisible ? 'text' : 'password'"
            name="password"
            autocomplete="new-password"
            maxlength="128"
            placeholder="Minimal 12 karakter"
            :aria-invalid="Boolean(newPasswordError)"
            :disabled="isSubmitting"
            @input="clearErrors"
          />
          <button
            class="password-toggle"
            type="button"
            :aria-label="newPasswordVisible ? 'Sembunyikan password' : 'Tampilkan password'"
            :aria-pressed="newPasswordVisible"
            @click="newPasswordVisible = !newPasswordVisible"
          >
            <EyeOff v-if="newPasswordVisible" :size="13" />
            <Eye v-else :size="13" />
          </button>
        </div>
        <p v-if="newPasswordError" class="auth-field-error" role="alert">
          {{ newPasswordError }}
        </p>
      </div>

      <div class="field-group">
        <label for="reset-password-confirmation">Konfirmasi Password Baru</label>
        <div class="input-wrap password-wrap" :class="{ 'input-invalid': confirmPasswordError }">
          <LockKeyhole class="field-icon" :size="14" stroke-width="1.8" />
          <input
            id="reset-password-confirmation"
            v-model="confirmPassword"
            :type="confirmPasswordVisible ? 'text' : 'password'"
            name="password_confirmation"
            autocomplete="new-password"
            maxlength="128"
            placeholder="Ulangi password baru"
            :aria-invalid="Boolean(confirmPasswordError)"
            :disabled="isSubmitting"
            @input="clearErrors"
          />
          <button
            class="password-toggle"
            type="button"
            :aria-label="confirmPasswordVisible ? 'Sembunyikan password' : 'Tampilkan password'"
            :aria-pressed="confirmPasswordVisible"
            @click="confirmPasswordVisible = !confirmPasswordVisible"
          >
            <EyeOff v-if="confirmPasswordVisible" :size="13" />
            <Eye v-else :size="13" />
          </button>
        </div>
        <p v-if="confirmPasswordError" class="auth-field-error" role="alert">
          {{ confirmPasswordError }}
        </p>
      </div>

      <p v-if="errorMessage" class="auth-form-alert" role="alert">{{ errorMessage }}</p>

      <button
        class="submit-button"
        type="submit"
        :disabled="isSubmitting || !newPassword || !confirmPassword"
      >
        <span>{{ isSubmitting ? 'Menyimpan...' : 'Simpan Password Baru' }}</span>
        <ArrowRight :size="14" stroke-width="2" />
      </button>

      <RouterLink class="auth-back-link" to="/forgot-password">
        Minta tautan reset baru
      </RouterLink>
    </form>
  </AuthLayout>
</template>
