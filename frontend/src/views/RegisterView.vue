<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  UserRound,
  Mail,
  LockKeyhole,
  Eye,
  EyeOff,
  ArrowRight,
  CheckCircle2,
} from 'lucide-vue-next'
import AuthLayout from '../components/auth/AuthLayout.vue'
import { STRENGTH_LABELS, scorePassword } from '../components/auth/passwordStrength'
import api, { initializeCsrf } from '../api/http'

const fullName = ref('')
const identifier = ref('')
const password = ref('')
const passwordConfirmation = ref('')

const passwordVisible = ref(false)
const confirmationVisible = ref(false)
const isSubmitting = ref(false)
const registrationSuccess = ref(false)

const errorMessage = ref('')
const fullNameError = ref('')
const identifierError = ref('')
const passwordError = ref('')
const confirmationError = ref('')

const termsAccepted = ref(false)
const termsError = ref('')

const passwordScore = ref(null)
let scoreTimer
let scoreRun = 0

// Advisory only: the server remains the final judge of the password.
watch(password, (value) => {
  window.clearTimeout(scoreTimer)

  if (!value) {
    scoreRun += 1
    passwordScore.value = null
    return
  }

  scoreTimer = window.setTimeout(async () => {
    const run = (scoreRun += 1)
    const score = await scorePassword(value)

    if (run === scoreRun) passwordScore.value = score
  }, 150)
})

onBeforeUnmount(() => window.clearTimeout(scoreTimer))


function clearErrors() {
  errorMessage.value = ''
  fullNameError.value = ''
  identifierError.value = ''
  passwordError.value = ''
  confirmationError.value = ''
  termsError.value = ''
}

function validateForm() {
  clearErrors()

  let valid = true
  const name = fullName.value.trim()
  const value = identifier.value.trim()

  // Nama lengkap
  if (!name) {
    fullNameError.value = 'Nama lengkap wajib diisi.'
    valid = false
  } else if (name.length < 2) {
    fullNameError.value = 'Nama minimal 2 karakter.'
    valid = false
  } else if (name.length > 100) {
    fullNameError.value = 'Nama maksimal 100 karakter.'
    valid = false
  }

  // Email atau nomor HP
  if (!value) {
    identifierError.value = 'Email atau nomor HP wajib diisi.'
    valid = false
  } else if (value.length > 255) {
    identifierError.value = 'Email atau nomor HP terlalu panjang.'
    valid = false
  } else if (value.includes('@')) {
    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/

    if (!emailPattern.test(value)) {
      identifierError.value = 'Format email tidak valid.'
      valid = false
    }
  } else {
    const phonePattern = /^\+?[0-9\s().-]+$/
    const phoneDigits = value.replace(/\D/g, '')

    if (
      !phonePattern.test(value) ||
      phoneDigits.length < 8 ||
      phoneDigits.length > 15
    ) {
      identifierError.value = 'Format nomor HP tidak valid.'
      valid = false
    }
  }

  // Password
  if (!password.value.trim()) {
    passwordError.value = 'Password wajib diisi.'
    valid = false
  } else if (password.value.length < 12) {
    passwordError.value = 'Password minimal 12 karakter.'
    valid = false
  } else if (password.value.length > 128) {
    passwordError.value = 'Password maksimal 128 karakter.'
    valid = false
  }

  // Konfirmasi password
  if (!passwordConfirmation.value) {
    confirmationError.value = 'Konfirmasi password wajib diisi.'
    valid = false
  } else if (passwordConfirmation.value !== password.value) {
    confirmationError.value = 'Konfirmasi password tidak cocok.'
    valid = false
  }

  // Persetujuan syarat dan ketentuan
  if (!termsAccepted.value) {
    termsError.value =
      'Kamu harus menyetujui syarat dan ketentuan.'
    valid = false
  }

  return valid
}

async function handleRegister() {
  if (isSubmitting.value || !validateForm()) return

  isSubmitting.value = true

  try {
    await initializeCsrf()

    const value = identifier.value.trim()

    const payload = {
      name: fullName.value.trim(),
      password: password.value,
      password_confirmation: passwordConfirmation.value,
      terms: termsAccepted.value,
    }

    // Tentukan apakah pengguna mendaftar menggunakan email atau HP.
    if (value.includes('@')) {
      payload.email = value.toLowerCase()
    } else {
      payload.phone = value
    }

    await api.post('/api/auth/register', payload)

    registrationSuccess.value = true
  } catch (error) {
    const status = error.response?.status
    const responseData = error.response?.data
    const errors = responseData?.errors ?? {}

    fullNameError.value =
      errors.name?.[0] ??
      errors.full_name?.[0] ??
      ''

    identifierError.value =
      errors.email?.[0] ??
      errors.phone?.[0] ??
      errors.identifier?.[0] ??
      ''

    passwordError.value = errors.password?.[0] ?? ''

    confirmationError.value =
      errors.password_confirmation?.[0] ?? ''

    termsError.value = errors.terms?.[0] ?? ''

    if (status === 422) {
      errorMessage.value =
        responseData?.message ||
        'Data registrasi belum valid. Periksa kembali isian kamu.'
    } else if (status === 429) {
      errorMessage.value =
        responseData?.message ||
        'Terlalu banyak percobaan. Silakan coba kembali nanti.'
    } else if (status === 419) {
      errorMessage.value =
        'Sesi keamanan kedaluwarsa. Muat ulang halaman, lalu coba kembali.'
    } else if (status >= 500) {
      errorMessage.value =
        'Terjadi gangguan pada server. Silakan coba kembali.'
    } else if (!status) {
      errorMessage.value =
        'Tidak dapat terhubung ke server. Pastikan Laravel sedang berjalan.'
    } else {
      errorMessage.value =
        responseData?.message ||
        'Registrasi belum berhasil. Periksa kembali data kamu.'
    }
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <AuthLayout active-tab="register">
    <!-- REGISTRATION SUCCESS -->
    <div
      v-if="registrationSuccess"
      class="success-content"
      role="status"
    >
      <div class="success-icon">
        <CheckCircle2 :size="34" stroke-width="1.7" />
      </div>

      <h1 class="success-title">
        Akun Berhasil Dibuat!
      </h1>

      <p class="success-description">
        Selamat bergabung dengan Arusly.
        Sekarang kamu dapat login dan mulai
        mencatat keuangan pribadimu.
      </p>

      <RouterLink
        class="submit-button success-button"
        to="/login"
      >
        <span>Login Sekarang</span>
        <ArrowRight :size="14" stroke-width="2" />
      </RouterLink>
    </div>

    <!-- REGISTRATION FORM -->
    <template v-else>
      <div class="register-intro">
        <h1 class="register-title">
          Buat Akun Baru
        </h1>

        <p class="register-subtitle">
          Mulai kelola keuanganmu bersama Arusly.
        </p>
      </div>

      <form
        class="register-form"
        novalidate
        @submit.prevent="handleRegister"
      >
        <!-- NAMA LENGKAP -->
        <div class="field-group">
          <label for="register-name">
            Nama Lengkap
          </label>

          <div
            class="input-wrap"
            :class="{ 'input-invalid': fullNameError }"
          >
            <UserRound
              class="field-icon"
              :size="14"
              stroke-width="1.8"
            />

            <input
              id="register-name"
              v-model="fullName"
              type="text"
              name="name"
              autocomplete="name"
              maxlength="100"
              placeholder="Masukkan nama lengkap"
              :aria-invalid="Boolean(fullNameError)"
              :disabled="isSubmitting"
              @input="clearErrors"
            />
          </div>

          <p
            v-if="fullNameError"
            class="field-error"
            role="alert"
          >
            {{ fullNameError }}
          </p>
        </div>

        <!-- EMAIL ATAU NOMOR HP -->
        <div class="field-group">
          <label for="register-identifier">
            Email atau Nomor HP
          </label>

          <div
            class="input-wrap"
            :class="{ 'input-invalid': identifierError }"
          >
            <Mail
              class="field-icon"
              :size="14"
              stroke-width="1.8"
            />

            <input
              id="register-identifier"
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

          <p
            v-if="identifierError"
            class="field-error"
            role="alert"
          >
            {{ identifierError }}
          </p>
        </div>

        <!-- PASSWORD -->
        <div class="field-group">
          <label for="register-password">
            Password
          </label>

          <div
            class="input-wrap password-wrap"
            :class="{ 'input-invalid': passwordError }"
          >
            <LockKeyhole
              class="field-icon"
              :size="14"
              stroke-width="1.8"
            />

            <input
              id="register-password"
              v-model="password"
              :type="passwordVisible ? 'text' : 'password'"
              name="password"
              autocomplete="new-password"
              maxlength="128"
              placeholder="Minimal 12 karakter"
              :aria-invalid="Boolean(passwordError)"
              :disabled="isSubmitting"
              @input="clearErrors"
            />

            <button
              class="password-toggle"
              type="button"
              :aria-label="
                passwordVisible
                  ? 'Sembunyikan password'
                  : 'Tampilkan password'
              "
              :aria-pressed="passwordVisible"
              :disabled="isSubmitting"
              @click="passwordVisible = !passwordVisible"
            >
              <EyeOff v-if="passwordVisible" :size="13" />
              <Eye v-else :size="13" />
            </button>
          </div>

          <div v-if="passwordScore !== null" class="strength">
            <div
              class="strength-bars"
              :data-level="passwordScore"
              aria-hidden="true"
            >
              <span
                v-for="step in 5"
                :key="step"
                class="strength-bar"
                :class="{ 'is-filled': step <= passwordScore + 1 }"
              ></span>
            </div>

            <p class="strength-label" :data-level="passwordScore" role="status">
              {{ STRENGTH_LABELS[passwordScore] }}
            </p>
          </div>

          <p
            v-if="passwordError"
            class="field-error"
            role="alert"
          >
            {{ passwordError }}
          </p>
        </div>

        <!-- KONFIRMASI PASSWORD -->
        <div class="field-group">
          <label for="register-confirmation">
            Konfirmasi Password
          </label>

          <div
            class="input-wrap password-wrap"
            :class="{ 'input-invalid': confirmationError }"
          >
            <LockKeyhole
              class="field-icon"
              :size="14"
              stroke-width="1.8"
            />

            <input
              id="register-confirmation"
              v-model="passwordConfirmation"
              :type="confirmationVisible ? 'text' : 'password'"
              name="password_confirmation"
              autocomplete="new-password"
              maxlength="128"
              placeholder="Masukkan ulang password"
              :aria-invalid="Boolean(confirmationError)"
              :disabled="isSubmitting"
              @input="clearErrors"
            />

            <button
              class="password-toggle"
              type="button"
              :aria-label="
                confirmationVisible
                  ? 'Sembunyikan konfirmasi password'
                  : 'Tampilkan konfirmasi password'
              "
              :aria-pressed="confirmationVisible"
              :disabled="isSubmitting"
              @click="confirmationVisible = !confirmationVisible"
            >
              <EyeOff v-if="confirmationVisible" :size="13" />
              <Eye v-else :size="13" />
            </button>
          </div>

          <p
            v-if="confirmationError"
            class="field-error"
            role="alert"
          >
            {{ confirmationError }}
          </p>
        </div>

        <!-- PERSETUJUAN -->
        <div class="terms-group">
          <label class="terms-option">
            <input
              v-model="termsAccepted"
              type="checkbox"
              name="terms"
              :disabled="isSubmitting"
              @change="clearErrors"
            />

            <span class="custom-checkbox" aria-hidden="true"></span>

            <span>
              Saya menyetujui Syarat & Ketentuan dan Kebijakan Privasi Arusly.
            </span>
          </label>

          <p
            v-if="termsError"
            class="field-error"
            role="alert"
          >
            {{ termsError }}
          </p>
        </div>

        <!-- GENERAL ERROR -->
        <p
          v-if="errorMessage"
          class="form-alert"
          role="alert"
        >
          {{ errorMessage }}
        </p>

        <!-- SUBMIT -->
        <button
          class="submit-button"
          type="submit"
          :disabled="isSubmitting"
        >
          <span>
            {{ isSubmitting ? 'Memproses...' : 'Daftar Sekarang' }}
          </span>

          <ArrowRight :size="14" stroke-width="2" />
        </button>
      </form>

      <p class="login-prompt">
        Sudah punya akun?
        <RouterLink to="/login">
          Login
        </RouterLink>
      </p>
    </template>
  </AuthLayout>
</template>

<style scoped>
/* REGISTER HEADING */

.register-intro {
  display: grid;
  gap: 0.35rem;
  margin-top: 1.4rem;
}

.register-title {
  margin: 0;
  color: #171d1b;
  font-size: 1.15rem;
  font-weight: 700;
  line-height: 1.3;
  letter-spacing: -0.025rem;
}

.register-subtitle {
  margin: 0;
  color: #929e9a;
  font-size: 0.75rem;
  line-height: 1.45;
}

/* FORM */

.register-form {
  display: grid;
  gap: 0.9rem;
  margin-top: 1.25rem;
}

/* TERMS AND CONDITIONS */

.terms-group {
  display: grid;
  gap: 0.4rem;
  margin-top: 0.1rem;
}

.terms-option {
  display: flex;
  align-items: flex-start;
  gap: 0.55rem;
  color: #929b98;
  font-size: 0.7rem;
  line-height: 1.5;
  cursor: pointer;
}

.terms-option input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
}

.terms-option .custom-checkbox {
  display: inline-block;
  width: 1rem;
  height: 1rem;
  flex: 0 0 auto;
  margin-top: 1px;
  border: 1.3px solid #aebdba;
  border-radius: 0.225rem;
  background: #fff;
}

.terms-option input:checked + .custom-checkbox {
  border-color: #278e76;
  background: #278e76;
  box-shadow: inset 0 0 0 0.2rem #fff;
}

.terms-option input:focus-visible + .custom-checkbox {
  outline: 2px solid #278e76;
  outline-offset: 2px;
}

.terms-option input:disabled + .custom-checkbox {
  opacity: 0.5;
}

/* PASSWORD STRENGTH */

.strength {
  display: grid;
  gap: 0.3rem;
  margin-top: 0.05rem;
}

.strength-bars {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 0.25rem;
}

.strength-bar {
  height: 4px;
  border-radius: 999px;
  background: #e4ebe9;
}

.strength-bars[data-level='0'] .strength-bar.is-filled { background: #c34e58; }
.strength-bars[data-level='1'] .strength-bar.is-filled { background: #d97b52; }
.strength-bars[data-level='2'] .strength-bar.is-filled { background: #d6a53c; }
.strength-bars[data-level='3'] .strength-bar.is-filled { background: #4aa88f; }
.strength-bars[data-level='4'] .strength-bar.is-filled { background: #278e76; }

.strength-label {
  margin: 0;
  color: #929e9a;
  font-size: 0.65rem;
  line-height: 1.4;
}

.strength-label[data-level='0'] { color: #c34e58; }
.strength-label[data-level='1'] { color: #a8481f; }
.strength-label[data-level='2'] { color: #7a5a00; }
.strength-label[data-level='3'] { color: #1d6d5b; }
.strength-label[data-level='4'] { color: #175f50; }

/* ERRORS */

.field-error,
.form-alert {
  margin: 0;
  color: #c34e58;
  font-size: 0.65rem;
  line-height: 1.4;
}

.form-alert {
  padding: 0.625rem;
  border-radius: 0.375rem;
  background: #fff4f3;
}

/* LOGIN PROMPT */

.login-prompt {
  margin: 1.15rem 0 0;
  color: #929b98;
  font-size: 0.72rem;
  line-height: 1.4;
  text-align: center;
}

.login-prompt a {
  color: #26977f;
  font-weight: 600;
  text-decoration: none;
}

.login-prompt a:hover {
  text-decoration: underline;
}

/* SUCCESS STATE */

.success-content {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding-top: 2rem;
  text-align: center;
}

.success-icon {
  display: grid;
  width: 3.75rem;
  height: 3.75rem;
  place-items: center;
  border-radius: 50%;
  color: #278e76;
  background: #e6f3f0;
}

.success-title {
  margin: 1.15rem 0 0;
  color: #171d1b;
  font-size: 1.15rem;
  font-weight: 700;
}

.success-description {
  max-width: 270px;
  margin: 0.6rem 0 0;
  color: #929e9a;
  font-size: 0.78rem;
  line-height: 1.6;
}

.success-button {
  margin-top: 1.5rem;
}

/* MOBILE */

@media (max-width: 480px) {
  .register-intro {
    gap: 0.3rem;
    margin-top: 1.2rem;
  }

  .register-title {
    font-size: 1.05rem;
  }

  .register-subtitle {
    font-size: 0.72rem;
  }

  .register-form {
    gap: 1rem;
    margin-top: 1.2rem;
  }

  .field-error,
  .form-alert {
    font-size: 0.72rem;
  }

  .login-prompt {
    margin-top: 1rem;
    font-size: 0.75rem;
  }

  .terms-option {
    font-size: 0.74rem;
  }
}
</style>
