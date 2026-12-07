import api, { initializeCsrf } from './http'

// Satu request /api/auth/me dipakai bersama oleh halaman dan avatar.
let currentUserRequest = null

export function getCurrentUser() {
  if (!currentUserRequest) {
    currentUserRequest = api.get('/api/auth/me')
      .then((response) => (
        response.data?.data?.user
          ?? response.data?.user
          ?? response.data?.data
      ))
      .finally(() => {
        currentUserRequest = null
      })
  }

  return currentUserRequest
}

export function logout() {
  return api.post('/api/auth/logout')
}

export function requestPasswordReset(email) {
  return api.post('/api/auth/forgot-password', { email })
}

export function resetPassword(email, token, password, passwordConfirmation) {
  return api.post('/api/auth/reset-password', {
    email,
    token,
    password,
    password_confirmation: passwordConfirmation,
  })
}

export { initializeCsrf }
