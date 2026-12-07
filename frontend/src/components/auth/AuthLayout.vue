<script setup>
import { RouterLink } from 'vue-router'

defineProps({
  // 'login' | 'register' — controls the active tab and the short-screen layout.
  activeTab: {
    type: String,
    required: true,
    validator: (value) => ['login', 'register', 'forgot', 'reset'].includes(value),
  },
})
</script>

<template>
  <main class="auth-page" :data-tab="activeTab">
    <div class="top-left-shape" aria-hidden="true"></div>

    <svg
      class="bottom-wave"
      viewBox="0 0 600 260"
      preserveAspectRatio="none"
      aria-hidden="true"
    >
      <!-- Kurva lapisan belakang -->
      <path
        d="M0 260
           C20 220 110 190 260 145
           C405 102 430 18 520 0
           L600 0
           L600 260 Z"
        fill="#E3F2EE"
      />

      <!-- Kurva lapisan depan -->
      <path
        d="M80 260
           C50 220 160 190 300 150
           C420 115 480 85 600 70
           L600 260 Z"
        fill="#DDF0EB"
      />
    </svg>

    <section
      class="auth-card"
      :aria-label="activeTab === 'login'
        ? 'Login Arusly'
        : activeTab === 'register'
          ? 'Daftar Arusly'
          : 'Pemulihan Password Arusly'"
    >
      <div class="card-scale">
        <div class="card-content">
          <div class="brand-lockup">
            <RouterLink class="brand" to="/login" aria-label="Arusly">
              <img
                src="/images/arusly-logo.svg"
                class="brand-mark-img"
                alt=""
              />
              <span class="brand-name">Arusly</span>
            </RouterLink>

            <p class="brand-tagline">Know Where It Flows.</p>
          </div>

          <nav class="auth-tabs" aria-label="Autentikasi">
            <span
              v-if="activeTab === 'login'"
              class="auth-tab auth-tab-active"
              aria-current="page"
            >
              Login
            </span>
            <RouterLink v-else class="auth-tab" to="/login">Login</RouterLink>

            <span
              v-if="activeTab === 'register'"
              class="auth-tab auth-tab-active"
              aria-current="page"
            >
              Daftar
            </span>
            <RouterLink v-else class="auth-tab" to="/register">Daftar</RouterLink>
          </nav>

          <slot />
        </div>
      </div>
    </section>
  </main>
</template>

<!--
  Unscoped on purpose: the form controls live in the slot, so their styles are
  rendered by LoginView / RegisterView. Every selector is namespaced under
  .auth-page to keep the dashboard styles untouched.
-->
<style>
.auth-page,
.auth-page * {
  box-sizing: border-box;
}

html,
body,
#app {
  min-width: 320px;
  min-height: 100%;
  margin: 0;
}

.auth-page {
  --page-bg: #f7fbfa;
  --mint: #e6f3f0;
  --green: #278e76;
  --dark: #111b19;

  position: relative;
  isolation: isolate;
  display: flex;
  min-height: 100vh;
  min-height: 100svh;
  width: 100%;
  overflow-x: hidden;
  overflow-y: auto;
  padding: 20px;
  color: var(--dark);
  background: var(--page-bg);
  font-family: 'DM Sans', Inter, Arial, Helvetica, sans-serif;
}

.auth-page .top-left-shape {
  position: absolute;
  z-index: -1;
  top: -90px;
  left: -80px;
  width: 235px;
  height: 250px;
  border-radius: 70%;
  background: #e7f3f0;
}

.auth-page .bottom-wave {
  position: absolute;
  z-index: -1;
  right: 0;
  bottom: 0;
  display: block;
  width: min(350px, 48vw);
  height: 189px;
  pointer-events: none;
}

.auth-page .auth-card {
  position: relative;
  display: block;
  width: min(100%, 420px);
  min-width: 0;
  margin: auto;
  overflow: visible;
  border: 1px solid #f0f2f1;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 8px 28px rgba(34, 62, 53, 0.07);
}

.auth-page .card-scale {
  width: 100%;
  height: auto;
  container-type: inline-size;
}

.auth-page .card-content {
  display: flex;
  width: 100%;
  height: auto;
  flex-direction: column;
  padding: 2.75rem 2.6rem 2.5rem;
}

/* Logo, nama brand, dan tagline menjadi satu kelompok. */

.auth-page .brand-lockup {
  display: flex !important;
  flex: 0 0 auto !important;
  flex-direction: column !important;
  align-items: center !important;
  justify-content: flex-start !important;
  gap: 2px !important;
  row-gap: 2px !important;
  height: auto !important;
  min-height: 0 !important;
  margin: 0 !important;
  padding: 0 !important;
}

.auth-page .brand {
  display: inline-flex !important;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  gap: 0.3rem;
  height: auto !important;
  margin: 0 !important;
  padding: 0 !important;
  color: #080d0c;
  text-decoration: none;
  line-height: 1 !important;
}

.auth-page .brand-mark-img {
  display: block;
  width: 3.6rem;
  height: 2.2rem;
  flex: 0 0 auto;
  object-fit: contain;
  transform: scale(1.6);
  transform-origin: center center;
}

.auth-page .brand-name {
  margin: 0;
  font-size: 2.425rem;
  font-weight: 700;
  letter-spacing: -0.0875rem;
  line-height: 1;
}

.auth-page .brand-tagline {
  display: block !important;
  flex: 0 0 auto;
  margin: 0 !important;
  padding: 0 !important;
  color: #929e9a;
  font-size: 0.8rem;
  line-height: 1.2 !important;
  letter-spacing: 0.0125rem;
}

.auth-page .auth-tabs {
  display: grid;
  height: 2.75rem;
  flex: 0 0 auto;
  grid-template-columns: 1fr 1fr;
  margin-top: 1.625rem;
  border-bottom: 1px solid #eef1f0;
}

.auth-page .auth-tab {
  position: relative;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding-top: 0.25rem;
  color: #b5bdcf;
  font-size: 1rem;
  font-weight: 600;
  line-height: 1;
  text-decoration: none;
}

.auth-page .auth-tab-active {
  color: #171d1b;
}

.auth-page .auth-tab-active::after {
  position: absolute;
  right: 0;
  bottom: -1px;
  left: 0;
  height: 1.5px;
  background: #258f77;
  content: '';
}

/* Shared form controls, used inside the slot. */

.auth-page .field-group {
  display: grid;
  min-width: 0;
  gap: 0.45rem;
}

.auth-page .field-group > label {
  color: #858f8c;
  font-size: 0.75rem;
  font-weight: 400;
  line-height: 1;
}

.auth-page .input-wrap {
  display: flex;
  width: 100%;
  height: 2.875rem;
  min-width: 0;
  align-items: center;
  gap: 0.5rem;
  padding: 0 0.525rem;
  border: 1.3px solid #739289;
  border-radius: 0.5rem;
  background: #fff;
  transition: border-color 0.16s ease, box-shadow 0.16s ease;
}

.auth-page .input-wrap:focus-within {
  border-color: #63b7a2;
  box-shadow: 0 0 0 2px rgba(39, 142, 118, 0.08);
}

.auth-page .input-wrap.input-invalid {
  border-color: #df7777;
}

.auth-page .field-icon {
  width: 0.85rem;
  height: 0.85rem;
  flex: 0 0 auto;
  color: #657571;
}

.auth-page .input-wrap input {
  width: 100%;
  min-width: 0;
  height: 100%;
  padding: 0;
  border: 0;
  outline: 0;
  color: #031a14;
  background: transparent;
  font: inherit;
  font-size: 0.725rem;
}

.auth-page .input-wrap input::placeholder {
  color: #b5bdb9;
  opacity: 1;
}

.auth-page .password-toggle {
  display: grid;
  width: 1.25rem;
  height: 1.5rem;
  flex: 0 0 auto;
  place-items: center;
  padding: 0;
  border: 0;
  color: #8b9692;
  background: transparent;
  cursor: pointer;
}

.auth-page .password-toggle:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}

.auth-page .submit-button {
  display: flex;
  width: 100%;
  min-height: 2.375rem;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  margin-top: 0.125rem;
  padding: 0.65rem 0.75rem;
  border: 0;
  border-radius: 0.45rem;
  color: #fff;
  background: #278e76;
  font: inherit;
  font-size: 0.75rem;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
  transition: background 0.16s ease, transform 0.16s ease;
}

.auth-page .submit-button:hover:not(:disabled) {
  background: #207e69;
}

.auth-page .submit-button:active:not(:disabled) {
  transform: translateY(1px);
}

.auth-page .submit-button:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}

/* Shared by the Forgot Password and Reset Password pages. */

.auth-page .auth-form {
  display: grid;
  gap: 0.9rem;
  margin-top: 1.625rem;
}

.auth-page .auth-form-heading {
  display: grid;
  gap: 0.4rem;
}

.auth-page .auth-form-heading h1 {
  margin: 0;
  color: #0d2220;
  font-size: 1.15rem;
  font-weight: 700;
  line-height: 1.25;
}

.auth-page .auth-form-heading p {
  margin: 0;
  color: #64748b;
  font-size: 0.72rem;
  line-height: 1.45;
}

.auth-page .auth-field-error,
.auth-page .auth-form-alert,
.auth-page .auth-form-info {
  margin: 0;
  font-size: 0.5875rem;
  line-height: 1.35;
}

.auth-page .auth-field-error,
.auth-page .auth-form-alert {
  color: #c34e58;
}

.auth-page .auth-form-info {
  color: #267f6d;
}

.auth-page .auth-form-alert,
.auth-page .auth-form-info {
  padding: 0.625rem;
  border-radius: 0.375rem;
  background: #fff4f3;
}

.auth-page .auth-form-info {
  background: #eff8f4;
}

.auth-page .auth-back-link {
  justify-self: center;
  color: #26977f;
  font-size: 0.75rem;
  line-height: 1.2;
  text-decoration: none;
}

.auth-page .auth-back-link:hover {
  text-decoration: underline;
}

@media (max-width: 480px) {
  .auth-page {
    padding: 16px;
  }

  .auth-page .auth-card {
    width: min(100%, 380px);
  }

  .auth-page .card-content {
    padding: 2.25rem 1.5rem 2rem;
  }

  .auth-page .brand-lockup {
    flex-basis: auto;
    row-gap: 2px;
  }

  .auth-page .brand {
    gap: 0.25rem;
  }

  .auth-page .brand-mark-img {
    width: 2.8rem;
    height: 2.2rem;
  }

  .auth-page .brand-name {
    font-size: 2rem;
    letter-spacing: -0.06rem;
  }

  .auth-page .brand-tagline {
    font-size: 0.72rem;
    margin: 0 !important;
  }

  .auth-page .auth-tabs {
    height: 2.75rem;
    margin-top: 1.1rem;
  }

  .auth-page .auth-tab {
    font-size: 0.9rem;
    padding-top: 0.45rem;
  }

  .auth-page .field-group {
    gap: 0.45rem;
  }

  .auth-page .field-group > label {
    font-size: 0.78rem;
  }

  .auth-page .input-wrap {
    height: 2.9rem;
    gap: 0.65rem;
    padding: 0 0.75rem;
    border-radius: 0.55rem;
  }

  .auth-page .field-icon {
    width: 1rem;
    height: 1rem;
  }

  .auth-page .input-wrap input {
    font-size: 0.85rem;
  }

  .auth-page .password-toggle {
    width: 1.6rem;
    height: 2rem;
  }

  .auth-page .submit-button {
    min-height: 2.9rem;
    gap: 0.5rem;
    margin-top: 0.15rem;
    border-radius: 0.5rem;
    font-size: 0.9rem;
  }

  .auth-page .auth-form {
    gap: 1.1rem;
    margin-top: 1.35rem;
  }

  .auth-page .auth-form-heading h1 {
    font-size: 1.25rem;
  }

  .auth-page .auth-form-heading p {
    font-size: 0.8rem;
  }

  .auth-page .auth-field-error,
  .auth-page .auth-form-alert,
  .auth-page .auth-form-info {
    font-size: 0.72rem;
  }

  .auth-page .auth-back-link {
    font-size: 0.78rem;
  }
}

/* LAYAR PENDEK */

@media (max-height: 620px) {
  /* Login keeps its approved compact look; register scrolls from the top. */
  .auth-page[data-tab='login'] .auth-card {
    transform: scale(0.9);
    transform-origin: center;
  }
}

/* REDUCED MOTION */

@media (prefers-reduced-motion: reduce) {
  .auth-page *,
  .auth-page *::before,
  .auth-page *::after {
    scroll-behavior: auto !important;
    transition-duration: 0.01ms !important;
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
  }
}
</style>
