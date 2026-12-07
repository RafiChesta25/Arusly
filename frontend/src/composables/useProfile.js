
import { ref } from 'vue'

import {
  updateProfile,
  changePassword,
} from '../api/profile'

import { getCurrentUser } from '../api/auth'
import { getInitials } from '../utils/formatters'

export function useProfile(showToast) {
  const user = ref(null)
  const isLoading = ref(false)
  const error = ref(null)

  const isUpdatingProfile = ref(false)
  const isChangingPassword = ref(false)

  const userInitials = ref('A')
  const userDisplayName = ref('Pengguna Arusly')

  function syncUser(userData) {
    if (!userData) return

    user.value = userData
    userDisplayName.value = userData.name || 'Pengguna Arusly'
    userInitials.value = getInitials(userData.name || '')
  }

  async function loadProfile() {
    isLoading.value = true
    error.value = null

    try {
      const userData = await getCurrentUser()

      if (!userData) {
        throw new Error('Data profil tidak ditemukan.')
      }

      syncUser(userData)

      return userData
    } catch (err) {
      error.value = err

      if (err.response?.status !== 401) {
        showToast(
          'Gagal memuat profil. Periksa koneksi lalu coba lagi.'
        )
      }

      throw err
    } finally {
      isLoading.value = false
    }
  }

  async function updateUserProfile(name) {
    if (isUpdatingProfile.value) return false

    isUpdatingProfile.value = true

    try {
      const updatedUser = await updateProfile(name)

      if (updatedUser) {
        syncUser({
          ...user.value,
          ...updatedUser,
        })
      }

      showToast('Profil berhasil diperbarui.')

      return true
    } catch (err) {
      if (err.response?.status !== 401) {
        const message = err.response?.data?.message

        showToast(
          message ||
          'Gagal memperbarui profil. Periksa koneksi lalu coba lagi.'
        )
      }

      throw err
    } finally {
      isUpdatingProfile.value = false
    }
  }

  async function changeUserPassword(
    currentPassword,
    newPassword,
    confirmPassword
  ) {
    if (isChangingPassword.value) return false

    isChangingPassword.value = true

    try {
      await changePassword(
        currentPassword,
        newPassword,
        confirmPassword
      )

      showToast('Password berhasil diubah.')

      return true
    } catch (err) {
      if (err.response?.status !== 401) {
        const message = err.response?.data?.message

        showToast(
          message ||
          'Gagal mengubah password. Periksa koneksi lalu coba lagi.'
        )
      }

      throw err
    } finally {
      isChangingPassword.value = false
    }
  }

  return {
    user,
    isLoading,
    error,
    isUpdatingProfile,
    isChangingPassword,
    userInitials,
    userDisplayName,
    loadProfile,
    updateUserProfile,
    changeUserPassword,
    getInitials,
  }
}
