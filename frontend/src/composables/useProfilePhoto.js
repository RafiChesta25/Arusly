
import { ref } from 'vue'

import { getCurrentUser } from '../api/auth'

import {
  getProfilePhoto,
  uploadProfilePhoto,
  deleteProfilePhoto,
} from '../api/profile'

// Shared state: satu sumber foto untuk seluruh halaman.
const photoUrl = ref(null)
const photoOwnerId = ref(null)
const hasProfilePhoto = ref(false)

const isLoadingPhoto = ref(false)
const isUploadingPhoto = ref(false)
const isDeletingPhoto = ref(false)

const photoError = ref(null)

// Request guard untuk mencegah hasil request lama menimpa foto baru.
let requestVersion = 0
let currentPhotoRequest = null
let currentUserRequest = null

function revokePhotoUrl(url) {
  if (url && url.startsWith('blob:')) {
    URL.revokeObjectURL(url)
  }
}

function replacePhotoUrl(newUrl) {
  const oldUrl = photoUrl.value

  photoUrl.value = newUrl

  if (oldUrl && oldUrl !== newUrl) {
    revokePhotoUrl(oldUrl)
  }
}

function clearProfilePhoto() {
  requestVersion++

  revokePhotoUrl(photoUrl.value)

  photoUrl.value = null
  photoOwnerId.value = null
  hasProfilePhoto.value = false

  isLoadingPhoto.value = false

  photoError.value = null
  currentPhotoRequest = null
}

async function resolveUser(user = null) {
  if (user?.id) {
    return user
  }

  if (!currentUserRequest) {
    currentUserRequest = getCurrentUser()
      .finally(() => {
        currentUserRequest = null
      })
  }

  return currentUserRequest
}

async function loadProfilePhoto(user = null, options = {}) {
  const { force = false } = options

  photoError.value = null

  let account

  try {
    account = await resolveUser(user)
  } catch (error) {
    photoError.value = error
    return null
  }

  if (!account?.id) {
    clearProfilePhoto()
    return null
  }

  const ownerId = String(account.id)

  // Jika akun berganti, jangan pertahankan foto pengguna sebelumnya.
  if (
    photoOwnerId.value !== null &&
    photoOwnerId.value !== ownerId
  ) {
    clearProfilePhoto()
  }

 // Backend menyatakan pengguna belum memiliki foto.
// Namun, pertahankan foto yang sudah tersimpan di state bersama
// apabila informasi akun yang diterima masih merupakan data lama.
if (account.has_profile_photo === false) {
  const cachedPhotoBelongsToAccount =
    photoOwnerId.value === ownerId && Boolean(photoUrl.value)

  if (cachedPhotoBelongsToAccount) {
    return photoUrl.value
  }

  clearProfilePhoto()
  photoOwnerId.value = ownerId

  return null
}

  hasProfilePhoto.value = true

  // Gunakan foto yang sudah dimuat jika masih milik akun yang sama.
  if (
    !force &&
    photoOwnerId.value === ownerId &&
    photoUrl.value
  ) {
    return photoUrl.value
  }

  // Hindari request foto yang sama secara bersamaan.
  if (
  !force &&
  currentPhotoRequest?.ownerId === ownerId
) {
  return currentPhotoRequest.promise
}

  const version = ++requestVersion

  isLoadingPhoto.value = true

  const task = (async () => {
    try {
      const blob = await getProfilePhoto()

      if (!(blob instanceof Blob) || blob.size === 0) {
        throw new Error('Foto profil tidak dapat dibaca.')
      }

      // Buang hasil request yang sudah tidak relevan.
      if (version !== requestVersion) {
        return null
      }

      const newUrl = URL.createObjectURL(blob)

      photoOwnerId.value = ownerId
      hasProfilePhoto.value = true

      replacePhotoUrl(newUrl)

      return newUrl
    } catch (error) {
      if (version === requestVersion) {
        photoError.value = error

        if (error.response?.status === 404) {
          hasProfilePhoto.value = false
          photoOwnerId.value = ownerId
          replacePhotoUrl(null)
        }
      }

      return null
    } finally {
      if (version === requestVersion) {
        isLoadingPhoto.value = false
      }

      if (currentPhotoRequest?.promise === task) {
        currentPhotoRequest = null
      }
    }
  })()

  currentPhotoRequest = {
    ownerId,
    promise: task,
  }

  return task
}

function validatePhoto(file) {
  const allowedTypes = [
    'image/jpeg',
    'image/png',
    'image/webp',
  ]

  if (!file) {
    throw new Error('Silakan pilih foto terlebih dahulu.')
  }

  if (!allowedTypes.includes(file.type)) {
    throw new Error('Format foto harus JPG, PNG, atau WebP.')
  }

  if (file.size > 2 * 1024 * 1024) {
    throw new Error('Ukuran foto maksimal 2 MB.')
  }
}

async function uploadPhoto(file, user = null) {
  if (isUploadingPhoto.value) return false

  validatePhoto(file)

  const account = await resolveUser(user)

  if (!account?.id) {
    throw new Error('Informasi akun tidak tersedia.')
  }

  isUploadingPhoto.value = true

  try {
    await uploadProfilePhoto(file)

    // Ambil URL hasil pemuatan foto terbaru.
    const refreshedPhotoUrl = await loadProfilePhoto(
      {
        ...account,
        has_profile_photo: true,
      },
      {
        force: true,
      }
    )

    // Jangan menganggap upload berhasil ditampilkan
    // hanya karena URL foto lama masih tersedia.
    if (!refreshedPhotoUrl) {
      throw new Error(
        'Foto berhasil dikirim, tetapi gagal memuat foto terbaru. Silakan coba lagi.'
      )
    }

    return true
  } finally {
    isUploadingPhoto.value = false
  }
}

async function deletePhoto() {
  if (isDeletingPhoto.value) return false

  isDeletingPhoto.value = true

  try {
    await deleteProfilePhoto()

    // Hapus foto dari seluruh halaman yang menggunakan composable ini.
    clearProfilePhoto()

    hasProfilePhoto.value = false

    return true
  } finally {
    isDeletingPhoto.value = false
  }
}

export function useProfilePhoto() {
  return {
    photoUrl,
    photoOwnerId,
    hasProfilePhoto,
    isLoadingPhoto,
    isUploadingPhoto,
    isDeletingPhoto,
    photoError,

    loadProfilePhoto,
    uploadPhoto,
    deletePhoto,
    clearProfilePhoto,
  }
}
