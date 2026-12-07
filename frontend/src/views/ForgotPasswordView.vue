<script setup>
import { ref } from 'vue'
import { RouterLink } from 'vue-router'
import { Mail, ArrowRight } from 'lucide-vue-next'
import AuthLayout from '../components/auth/AuthLayout.vue'
import { initializeCsrf } from '../api/http'
import { requestPasswordReset } from '../api/auth'

const email = ref('')
const isSubmitting = ref(false)
const errorMessage = ref('')
const emailError = ref('')
const successMessage = ref('')

function clearErrors() {
  errorMessage.value = ''
  emailError.value = ''
  successMessage.value = ''
}

function validateForm() {
  clearErrors()

  const value = email.value.trim()

  if (!value) {
    emailError.value = 'Email wajib diisi.'
    return false
  }

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) {
    emailError.value = 'Format email tidak valid.'
    return false
  }

  return true
}

async function handleSubmit() {
  if (isSubmitting.value || !validateForm()) return

  isSubmitting.value = true

  try {
    await initializeCsrf()
    await requestPasswordReset(email.value.trim().toLowerCase())

    // Pesan sengaja generik agar tidak membocorkan status pendaftaran email.
    successMessage.value = 'Jika alamat email tersebut terdaftar, kami telah mengirimkan instruksi reset password. Periksa kotak masuk dan folder spam.'
  } catch (error) {
    const status = error.response?.status
    const responseData = error.response?.data

    emailError.value = responseData?.errors?.email?.[0] ?? ''

    if (status === 422) {
      errorMessage.value = responseData?.message
        || 'Email belum dapat diproses. Periksa kembali alamat email kamu.'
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
      errorMessage.value = responseData?.message || 'Permintaan reset belum berhasil.'
    }
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <AuthLayout active-tab="forgot">
    <form class="auth-form" novalidate @submit.prevent="handleSubmit">
      <div class="auth-form-heading">
        <h1>Lupa Password?</h1>
        <p>Masukkan email yang terdaftar. Kami akan mengirim tautan untuk membuat password baru.</p>
      </div>

      <div class="field-group">
        <label for="forgot-email">Email</label>
        <div class="input-wrap" :class="{ 'input-invalid': emailError }">
          <Mail class="field-icon" :size="14" stroke-width="1.8" />
          <input
            id="forgot-email"
            v-model="email"
            type="email"
            name="email"
            autocomplete="email"
            inputmode="email"
            autocapitalize="none"
            spellcheck="false"
            maxlength="255"
            placeholder="Masukkan email terdaftar"
            :aria-invalid="Boolean(emailError)"
            :disabled="isSubmitting"
            @input="clearErrors"
          />
        </div>
        <p v-if="emailError" class="auth-field-error" role="alert">{{ emailError }}</p>
      </div>

      <p v-if="errorMessage" class="auth-form-alert" role="alert">{{ errorMessage }}</p>
      <p v-if="successMessage" class="auth-form-info" role="status">{{ successMessage }}</p>

      <button
        class="submit-button"
        type="submit"
        :disabled="isSubmitting || !email.trim()"
      >
        <span>{{ isSubmitting ? 'Mengirim...' : 'Kirim Tautan Reset' }}</span>
        <ArrowRight :size="14" stroke-width="2" />
      </button>

      <RouterLink class="auth-back-link" to="/login">Kembali ke Login</RouterLink>
    </form>
  </AuthLayout>
</template>
