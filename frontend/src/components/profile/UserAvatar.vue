
<script setup>
import { ref, watch, onMounted } from 'vue'
import { useProfilePhoto } from '../../composables/useProfilePhoto'

const props = defineProps({
  initials: {
    type: String,
    default: 'A',
  },
  user: {
    type: Object,
    default: null,
  },
  alt: {
    type: String,
    default: 'Foto profil pengguna',
  },
})

const {
  photoUrl,
  loadProfilePhoto,
} = useProfilePhoto()

const imageFailed = ref(false)

// Muat foto profil ketika komponen pertama kali digunakan.
onMounted(() => {
  loadProfilePhoto(props.user)
})

// Muat ulang apabila identitas akun berubah.
watch(
  () => props.user?.id,
  (newId, oldId) => {
    if (newId && newId !== oldId) {
      imageFailed.value = false
      loadProfilePhoto(props.user)
    }
  }
)

// Reset fallback apabila foto berhasil diganti.
watch(photoUrl, () => {
  imageFailed.value = false
})
</script>

<template>
  <span
    class="user-avatar"
    :class="{ 'user-avatar--photo': photoUrl && !imageFailed }"
    role="img"
    :aria-label="photoUrl && !imageFailed ? alt : `Avatar ${initials}`"
  >
    <img
      v-if="photoUrl && !imageFailed"
      :src="photoUrl"
      :alt="alt"
      draggable="false"
      @error="imageFailed = true"
    />

    <template v-else>
      {{ initials || 'A' }}
    </template>
  </span>
</template>

<style scoped>
.user-avatar {
  position: relative;
  overflow: hidden;
  flex-shrink: 0;
}

.user-avatar--photo {
  background: #e6f7f4;
}

.user-avatar img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: inherit;
}
</style>
