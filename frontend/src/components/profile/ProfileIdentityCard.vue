
<script setup>
import { computed, ref, onBeforeUnmount } from 'vue'
import UserAvatar from './UserAvatar.vue'
import { useProfilePhoto } from '../../composables/useProfilePhoto'

const props = defineProps({
  user: {
    type: Object,
    default: null,
  },
})

const safeUser = computed(() => props.user ?? {})

const initials = computed(() => {
  const name = safeUser.value.name?.trim() || ''

  if (!name) return 'U'

  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part.charAt(0))
    .join('')
    .toUpperCase()
})

const isAccountActive = computed(() => Boolean(safeUser.value.id))

const {
  photoUrl,
  hasProfilePhoto,
  isUploadingPhoto,
  isDeletingPhoto,
  uploadPhoto,
  deletePhoto,
} = useProfilePhoto()

const fileInput = ref(null)
const selectedFile = ref(null)
const previewUrl = ref(null)

const photoMessage = ref('')
const photoMessageType = ref('')

const isBusy = computed(
  () => isUploadingPhoto.value || isDeletingPhoto.value
)

const canDeletePhoto = computed(
  () => hasProfilePhoto.value && Boolean(photoUrl.value) && !previewUrl.value
)

function openFilePicker() {
  if (isBusy.value) return

  photoMessage.value = ''
  photoMessageType.value = ''

  fileInput.value?.click()
}

function clearPreview() {
  const oldUrl = previewUrl.value

  previewUrl.value = null
  selectedFile.value = null

  if (oldUrl) {
    URL.revokeObjectURL(oldUrl)
  }

  if (fileInput.value) {
    fileInput.value.value = ''
  }
}

function handleFileSelection(event) {
  const file = event.target.files?.[0]

  if (!file) return

  photoMessage.value = ''
  photoMessageType.value = ''

  const allowedTypes = [
    'image/jpeg',
    'image/png',
    'image/webp',
  ]

  if (!allowedTypes.includes(file.type)) {
    photoMessage.value = 'Format foto harus JPG, PNG, atau WebP.'
    photoMessageType.value = 'error'
    event.target.value = ''
    return
  }

  if (file.size > 2 * 1024 * 1024) {
    photoMessage.value = 'Ukuran foto maksimal 2 MB.'
    photoMessageType.value = 'error'
    event.target.value = ''
    return
  }

  clearPreview()

  selectedFile.value = file
  previewUrl.value = URL.createObjectURL(file)
}

function getErrorMessage(error) {
  const validationErrors = error.response?.data?.errors

  const firstValidationError = validationErrors
    ? Object.values(validationErrors).flat()[0]
    : null

  return (
    firstValidationError ||
    error.response?.data?.message ||
    error.message ||
    'Terjadi kesalahan. Silakan coba lagi.'
  )
}

async function savePhoto() {
  if (!selectedFile.value || isBusy.value) return

  photoMessage.value = ''
  photoMessageType.value = ''

  try {
    const success = await uploadPhoto(
      selectedFile.value,
      safeUser.value
    )

    if (!success) return

    clearPreview()

    photoMessage.value = 'Foto profil berhasil diperbarui.'
    photoMessageType.value = 'success'
  } catch (error) {
    photoMessage.value = getErrorMessage(error)
    photoMessageType.value = 'error'
  }
}

async function removePhoto() {
  if (!canDeletePhoto.value || isBusy.value) return

  const confirmed = window.confirm(
    'Apakah kamu yakin ingin menghapus foto profil?'
  )

  if (!confirmed) return

  photoMessage.value = ''
  photoMessageType.value = ''

  try {
    await deletePhoto()

    photoMessage.value = 'Foto profil berhasil dihapus.'
    photoMessageType.value = 'success'
  } catch (error) {
    photoMessage.value = getErrorMessage(error)
    photoMessageType.value = 'error'
  }
}

onBeforeUnmount(() => {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
  }
})
</script>

<template>
  <section class="identity-card" aria-labelledby="identity-title">
    <!-- Avatar dan kontrol foto -->
    <div class="identity-avatar">
      <span
        v-if="previewUrl"
        class="avatar-circle avatar-preview"
      >
        <img
          :src="previewUrl"
          alt="Pratinjau foto profil"
          draggable="false"
        />
      </span>

      <UserAvatar
        v-else
        class="avatar-circle"
        :initials="initials"
        :user="safeUser"
        alt="Foto profil pengguna"
      />

      <button
        type="button"
        class="photo-action-button photo-action-button--camera"
        aria-label="Pilih atau ganti foto profil"
        title="Pilih atau ganti foto profil"
        :disabled="isBusy"
        @click="openFilePicker"
      >
        <svg
          width="12"
          height="12"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
        >
          <path d="M14 4H10L8 7H4A2 2 0 0 0 2 9V19A2 2 0 0 0 4 21H20A2 2 0 0 0 22 19V9A2 2 0 0 0 20 7H16L14 4Z" />
          <circle cx="12" cy="13" r="3" />
        </svg>
      </button>

      <button
        v-if="canDeletePhoto"
        type="button"
        class="photo-action-button photo-action-button--delete"
        aria-label="Hapus foto profil"
        title="Hapus foto profil"
        :disabled="isBusy"
        @click="removePhoto"
      >
        <svg
          width="11"
          height="11"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
        >
          <path d="M3 6H21" />
          <path d="M8 6V4A1 1 0 0 1 9 3H15A1 1 0 0 1 16 4V6" />
          <path d="M19 6L18 20H6L5 6" />
          <path d="M10 11V16M14 11V16" />
        </svg>
      </button>

      <input
        ref="fileInput"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        hidden
        @change="handleFileSelection"
      />
    </div>

    <!-- Informasi pengguna -->
    <div class="identity-info">
      <h2 id="identity-title" class="identity-name">
        {{ safeUser.name || '—' }}
      </h2>

      <div class="identity-email">
        <svg
          width="12"
          height="12"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
        >
          <rect x="3" y="5" width="18" height="14" rx="2" />
          <path d="m3 7 9 6 9-6" />
        </svg>

        <span>{{ safeUser.email || '—' }}</span>
      </div>

      <div
        v-if="isAccountActive"
        class="account-badge"
      >
        <svg
          width="11"
          height="11"
          viewBox="0 0 24 24"
          fill="currentColor"
          aria-hidden="true"
        >
          <path d="m12 2 2.5 5.1L20 8l-4 4 1 5.5-5-2.7-5 2.7 1-5.5-4-4 5.5-.9L12 2Z" />
        </svg>

        <span>Akun Aktif</span>
      </div>

      <!-- Aksi pratinjau foto -->
      <div
        v-if="previewUrl"
        class="photo-preview-actions"
      >
        <button
          type="button"
          class="photo-save-button"
          :disabled="isBusy"
          @click="savePhoto"
        >
          {{ isUploadingPhoto ? 'Menyimpan...' : 'Simpan foto' }}
        </button>

        <button
          type="button"
          class="photo-cancel-button"
          :disabled="isBusy"
          @click="clearPreview"
        >
          Batal
        </button>
      </div>

      <!-- Status operasi foto -->
      <p
        v-if="photoMessage"
        class="photo-feedback"
        :class="`photo-feedback--${photoMessageType}`"
        role="status"
        aria-live="polite"
      >
        {{ photoMessage }}
      </p>
    </div>

    <!-- Ilustrasi toples tanaman -->
    <div class="identity-illustration" aria-hidden="true">
      <svg
        width="64"
        height="72"
        viewBox="0 0 64 72"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
      >
        <path
          d="M51 9V15M48 12H54"
          stroke="#73C9AC"
          stroke-width="1.5"
          stroke-linecap="round"
        />
        <path
          d="M12 23V27M10 25H14"
          stroke="#8AD6BB"
          stroke-width="1.3"
          stroke-linecap="round"
        />
        <path
          d="M32 34C32 27 32 22 34 16"
          stroke="#159C7B"
          stroke-width="2"
          stroke-linecap="round"
        />
        <path
          d="M33 25C24 25 20 19 21 13C28 13 33 17 33 25Z"
          fill="#36B58F"
        />
        <path
          d="M34 20C34 12 39 8 46 9C45 16 41 20 34 20Z"
          fill="#159C7B"
        />
        <path
          d="M32 30C26 30 24 26 25 22C30 23 32 26 32 30Z"
          fill="#75CDAE"
        />
        <path
          d="M23 34H41"
          stroke="#079C83"
          stroke-width="2"
          stroke-linecap="round"
        />
        <path
          d="M25 34V38H39V34"
          fill="#C1EBDD"
          stroke="#079C83"
          stroke-width="1.5"
        />
        <path
          d="M25 38H39L42 57C42.5 61 39.5 64 36 64H28C24.5 64 21.5 61 22 57L25 38Z"
          fill="#D5F1E7"
          fill-opacity="0.75"
          stroke="#72CBAA"
          stroke-width="1.8"
        />
        <path
          d="M23 55C28 52 36 52 41 55L42 58C42.5 61 39.5 63 36 63H28C24.5 63 21.5 61 22 58L23 55Z"
          fill="#A8E0C9"
          fill-opacity="0.8"
        />
        <path
          d="M26 42L24.5 54"
          stroke="#FFFFFF"
          stroke-width="2"
          stroke-linecap="round"
          opacity="0.8"
        />
      </svg>
    </div>
  </section>
</template>

<style scoped>
.identity-card {
  position: relative;
  display: flex;
  align-items: center;
  gap: 14px;
  width: 100%;
  min-height: 112px;
  padding: 18px 22px;
  margin-bottom: 22px;

  background: linear-gradient(
    105deg,
    #eaf8f3 0%,
    #e1f8ed 100%
  );

  border: 1px solid #d2eee3;
  border-radius: 14px;
  overflow: hidden;
}

/* Avatar */

.identity-avatar {
  position: relative;
  z-index: 1;
  flex: 0 0 52px;
  width: 52px;
  height: 52px;
}

.avatar-circle {
  width: 52px;
  height: 52px;
  display: flex;
  align-items: center;
  justify-content: center;

  border-radius: 50%;
  border: 2px solid #ffffff;

  background: linear-gradient(
    135deg,
    #078f78,
    #17aa8e
  );

  color: #ffffff;
  font-size: 17px;
  font-weight: 700;

  box-shadow: 0 2px 6px rgba(6, 156, 134, 0.12);
}

.avatar-preview {
  overflow: hidden;
}

.avatar-preview img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: inherit;
}

/* Photo controls */

.photo-action-button {
  position: absolute;
  z-index: 2;

  display: flex;
  align-items: center;
  justify-content: center;

  width: 23px;
  height: 23px;
  padding: 0;

  border: 2px solid #ffffff;
  border-radius: 50%;

  cursor: pointer;
  transition: transform 0.15s ease, opacity 0.15s ease;
  box-shadow: 0 2px 5px rgba(0, 0, 0, 0.12);
}

.photo-action-button:hover:not(:disabled) {
  transform: scale(1.08);
}

.photo-action-button:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.photo-action-button--camera {
  right: -5px;
  bottom: -3px;

  background: #078f78;
  color: #ffffff;
}

.photo-action-button--delete {
  left: -5px;
  bottom: -3px;

  background: #ffffff;
  color: #d45d5d;
}

/* User information */

.identity-info {
  position: relative;
  z-index: 1;
  flex: 1;
  min-width: 0;
}

.identity-name {
  margin: 0 0 4px;
  color: #142b28;
  font-size: 15px;
  line-height: 1.4;
  font-weight: 700;
}

.identity-email {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 0 0 7px;

  color: #74847f;
  font-size: 11px;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.identity-email svg {
  flex-shrink: 0;
}

/* Account status */

.account-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;

  padding: 3px 8px;
  border-radius: 999px;

  background: #d8f3e6;
  color: #078667;

  font-size: 9px;
  line-height: 1.3;
  font-weight: 600;
}

.account-badge svg {
  flex-shrink: 0;
}

/* Preview actions */

.photo-preview-actions {
  display: flex;
  align-items: center;
  gap: 7px;
  margin-top: 9px;
}

.photo-save-button,
.photo-cancel-button {
  min-height: 27px;
  padding: 5px 10px;

  border: none;
  border-radius: 6px;

  font-size: 10px;
  font-weight: 600;
  cursor: pointer;
}

.photo-save-button {
  background: #078f78;
  color: #ffffff;
}

.photo-cancel-button {
  background: #ffffff;
  color: #52655e;
  border: 1px solid #cfe5dc;
}

.photo-save-button:disabled,
.photo-cancel-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

/* Feedback */

.photo-feedback {
  margin: 7px 0 0;
  font-size: 10px;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.photo-feedback--success {
  color: #078667;
}

.photo-feedback--error {
  color: #c44747;
}

/* Illustration */

.identity-illustration {
  position: relative;
  z-index: 1;
  flex: 0 0 64px;

  display: flex;
  align-items: center;
  justify-content: center;

  margin-left: auto;
}

.identity-illustration svg {
  display: block;
}

/* Mobile */

@media (max-width: 640px) {
  .identity-card {
    min-height: 96px;
    padding: 14px 16px;
    gap: 11px;
    margin-bottom: 18px;
  }

  .identity-avatar {
    flex-basis: 46px;
    width: 46px;
    height: 46px;
  }

  .avatar-circle {
    width: 46px;
    height: 46px;
    font-size: 15px;
  }

  .photo-action-button {
    width: 21px;
    height: 21px;
  }

  .identity-name {
    font-size: 14px;
  }

  .identity-email {
    font-size: 10px;
  }

  .identity-illustration {
    flex-basis: 48px;
  }

  .identity-illustration svg {
    width: 48px;
    height: 56px;
  }
}

@media (max-width: 360px) {
  .identity-illustration {
    display: none;
  }
}
</style>
