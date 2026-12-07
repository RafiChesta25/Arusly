
import api from './http'

// ========================================
// PROFILE INFORMATION
// ========================================

export async function updateProfile(name) {
  const response = await api.patch('/api/profile', { name })

  return (
    response.data?.data?.user ??
    response.data?.user ??
    response.data?.data
  )
}

// ========================================
// PASSWORD
// ========================================

export async function changePassword(
  currentPassword,
  newPassword,
  confirmPassword
) {
  await api.put('/api/auth/password', {
    current_password: currentPassword,
    password: newPassword,
    password_confirmation: confirmPassword,
  })
}

// ========================================
// PROFILE PHOTO
// ========================================

// Upload atau mengganti foto profil.
export async function uploadProfilePhoto(file) {
  const formData = new FormData()
  formData.append('photo', file)

  const response = await api.post(
    '/api/profile/photo',
    formData,
    {
      headers: {
        Accept: 'application/json',
      },
    }
  )

  return response.data?.data ?? response.data
}

// Mengambil foto profil dari private storage sebagai Blob.
export async function getProfilePhoto() {
  const response = await api.get('/api/profile/photo', {
    params: {
      _t: Date.now(),
    },
    responseType: 'blob',
    headers: {
      Accept: 'image/*',
      'Cache-Control': 'no-cache',
      Pragma: 'no-cache',
    },
  })

  return response.data
}

// Menghapus foto profil pengguna yang sedang login.
export async function deleteProfilePhoto() {
  const response = await api.delete('/api/profile/photo')

  return response.data?.data ?? response.data
}
