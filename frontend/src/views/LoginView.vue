<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { Mail, LockKeyhole, Eye, EyeOff, ArrowRight } from 'lucide-vue-next'
import AuthLayout from '../components/auth/AuthLayout.vue'
import api, { initializeCsrf } from '../api/http'

const router = useRouter()

const identifier = ref('')
const password = ref('')
const remember = ref(false)
const passwordVisible = ref(false)
const isSubmitting = ref(false)
const errorMessage = ref('')
const identifierError = ref('')
const passwordError = ref('')
const forgotPasswordNotice = ref(false)

function clearErrors() {
  errorMessage.value = ''
  identifierError.value = ''
  passwordError.value = ''
  forgotPasswordNotice.value = false
}

function validateForm() {
  clearErrors()
  let valid = true

  if (!identifier.value.trim()) {
    identifierError.value = 'Email atau nomor HP wajib diisi.'
    valid = false
  } else if (identifier.value.trim().length > 255) {
    identifierError.value = 'Email atau nomor HP terlalu panjang.'
    valid = false
  }

  // Periksa apakah password hanya berisi spasi, tetapi jangan mengubah password aslinya.
  if (!password.value.trim()) {
    passwordError.value = 'Password wajib diisi.'
    valid = false
  } else if (password.value.length > 128) {
    passwordError.value = 'Password maksimal 128 karakter.'
    valid = false
  }

  return valid
}

async function handleLogin() {
  if (isSubmitting.value || !validateForm()) return

  isSubmitting.value = true

  try {
    await initializeCsrf()

    await api.post('/api/auth/login', {
      identifier: identifier.value.trim(),
      password: password.value,
      remember: remember.value,
    })

    await router.replace({ name: 'dashboard' })
  } catch (error) {
    const status = error.response?.status
    const responseData = error.response?.data
    const errors = responseData?.errors ?? {}

    identifierError.value = errors.identifier?.[0] ?? ''
    passwordError.value = errors.password?.[0] ?? ''

    if (status === 422) {
      errorMessage.value = responseData?.message
        || 'Email/nomor HP atau password tidak sesuai.'
    } else if (status === 429) {
      errorMessage.value = responseData?.message
        || 'Terlalu banyak percobaan. Silakan coba kembali nanti.'
    } else if (status === 419) {
      errorMessage.value = 'Sesi keamanan kedaluwarsa. Muat ulang halaman, lalu coba kembali.'
    } else if (status >= 500) {
      errorMessage.value = 'Terjadi gangguan pada server. Silakan coba kembali.'
    } else if (!status) {
      errorMessage.value = 'Tidak dapat terhubung ke server. Pastikan Laravel sedang berjalan.'
    } else {
      errorMessage.value = responseData?.message || 'Login belum berhasil. Periksa kembali data kamu.'
    }
  } finally {
    isSubmitting.value = false
  }
}

function showForgotPasswordNotice() {
  errorMessage.value = ''
  forgotPasswordNotice.value = true
}
</script>

<template>
  <AuthLayout active-tab="login">
    <form class="login-form" novalidate @submit.prevent="handleLogin">
      <div class="field-group">
        <label for="login-identifier">Email atau Nomor HP</label>
        <div class="input-wrap" :class="{ 'input-invalid': identifierError }">
          <Mail class="field-icon" :size="14" stroke-width="1.8" />
          <input
            id="login-identifier"
            v-model="identifier"
            type="text"
            name="identifier"
            inputmode="text"
            autocomplete="username"
            autocapitalize="none"
            spellcheck="false"
            maxlength="255"
            placeholder="Masukkan Email atau Nomor HP"
            :aria-invalid="Boolean(identifierError)"
            :disabled="isSubmitting"
            @input="clearErrors"
          />
        </div>
        <p v-if="identifierError" class="field-error" role="alert">
          {{ identifierError }}
        </p>
      </div>

      <div class="field-group">
        <label for="login-password">Password</label>
        <div class="input-wrap password-wrap" :class="{ 'input-invalid': passwordError }">
          <LockKeyhole class="field-icon" :size="14" stroke-width="1.8" />
          <input
            id="login-password"
            v-model="password"
            :type="passwordVisible ? 'text' : 'password'"
            name="password"
            autocomplete="current-password"
            maxlength="128"
            placeholder="Masukkan password"
            :aria-invalid="Boolean(passwordError)"
            :disabled="isSubmitting"
            @input="clearErrors"
          />
          <button
            class="password-toggle"
            type="button"
            :aria-label="passwordVisible ? 'Sembunyikan password' : 'Tampilkan password'"
            :aria-pressed="passwordVisible"
            @click="passwordVisible = !passwordVisible"
          >
            <EyeOff v-if="passwordVisible" :size="13" />
            <Eye v-else :size="13" />
          </button>
        </div>
        <p v-if="passwordError" class="field-error" role="alert">
          {{ passwordError }}
        </p>
      </div>

      <div class="form-options">
        <label class="remember-option">
          <input v-model="remember" type="checkbox" name="remember" :disabled="isSubmitting" />
          <span class="custom-checkbox" aria-hidden="true"></span>
          <span>Ingat saya</span>
        </label>
        <button class="forgot-button" type="button" @click="showForgotPasswordNotice">
          Lupa Password?
        </button>
      </div>

      <p v-if="errorMessage" class="form-alert" role="alert">{{ errorMessage }}</p>
      <p v-if="forgotPasswordNotice" class="form-info" role="status">
        Fitur pemulihan password sedang disiapkan.
      </p>

      <button
        class="submit-button"
        type="submit"
        :disabled="isSubmitting || !identifier.trim() || !password.trim()"
      >
        <span>{{ isSubmitting ? 'Memproses...' : 'Login' }}</span>
        <ArrowRight :size="14" stroke-width="2" />
      </button>
    </form>
  </AuthLayout>
</template>

<style scoped>
.login-form {
  display: grid;
  gap: 0.9rem;
  margin-top: 1.625rem;
}

.form-options {
  display: flex;
  min-height: 1.325rem;
  align-items: center;
  justify-content: space-between;
  margin-top: -0.25rem;
}

.remember-option {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  color: #929b98;
  font-size: 0.75rem;
  line-height: 1;
  cursor: pointer;
}

.remember-option input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
}

.custom-checkbox {
  display: inline-block;
  width: 1rem;
  height: 1rem;
  border: 1.3px solid #aebdba;
  border-radius: 0.225rem;
  background: #fff;
}

.remember-option input:checked + .custom-checkbox {
  border-color: #278e76;
  background: #278e76;
  box-shadow: inset 0 0 0 0.2rem #fff;
}

.remember-option input:focus-visible + .custom-checkbox {
  outline: 2px solid #278e76;
  outline-offset: 2px;
}

.forgot-button {
  padding: 0;
  border: 0;
  color: #26977f;
  background: transparent;
  font: inherit;
  font-size: 0.75rem;
  line-height: 1;
  cursor: pointer;
}

.forgot-button:hover {
  text-decoration: underline;
}

.field-error,
.form-alert,
.form-info {
  margin: 0;
  font-size: 0.5875rem;
  line-height: 1.35;
}

.field-error,
.form-alert {
  color: #c34e58;
}

.form-info {
  color: #267f6d;
}

.form-alert,
.form-info {
  padding: 0.625rem;
  border-radius: 0.375rem;
  background: #fff4f3;
}

.form-info {
  background: #eff8f4;
}

@media (max-width: 480px) {
  .login-form {
    gap: 1.1rem;
    margin-top: 1.35rem;
  }

  .remember-option,
  .forgot-button {
    font-size: 0.78rem;
  }

  .form-options {
    min-height: 1.5rem;
    margin-top: -0.2rem;
  }

  .custom-checkbox {
    width: 1rem;
    height: 1rem;
    border-radius: 0.2rem;
  }

  .remember-option {
    gap: 0.45rem;
  }

  .field-error,
  .form-alert,
  .form-info {
    font-size: 0.72rem;
  }
}
</style>
