import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { getCurrentUser, initializeCsrf, logout } from '../api/auth'
import { clearPreloadedDashboard } from '../api/dashboard'

export function useAuth(showToast) {
  const router = useRouter()
  const currentUser = ref(null)
  const currentUserName = ref('Pengguna Arusly')
  const isLoggingOut = ref(false)

  async function loadCurrentUser() {
    try {
      const user = await getCurrentUser()

      if (user) {
        currentUser.value = user
        if (user.name) currentUserName.value = user.name
      }
    } catch {
      // Route guard mengelola sesi; gunakan nama default bila profil gagal dimuat.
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
      await logout()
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
          await logout()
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

  return { currentUser, currentUserName, isLoggingOut, loadCurrentUser, handleLogout }
}
