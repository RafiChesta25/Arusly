<script setup>
import { computed, ref } from 'vue'
import ProfileEditModal from './ProfileEditModal.vue'

const props = defineProps({
  user: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['edit'])

// Mencegah error ketika data user belum tersedia.
const safeUser = computed(() => props.user ?? {})

const isEditing = ref(false)

function openEditModal() {
  isEditing.value = true
}

function closeEditModal() {
  isEditing.value = false
}

function handleSave(name) {
  emit('edit', name)
  closeEditModal()
}

const formattedJoinDate = computed(() => {
  const createdAt = safeUser.value.created_at

  if (!createdAt) return '—'

  const date = new Date(createdAt)

  if (Number.isNaN(date.getTime())) return '—'

  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
  }).format(date)
})
</script>

<template>
  <section class="profile-section" aria-labelledby="info-title">
    <div class="section-header">
      <div class="section-title-wrap">
        <span class="section-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
            <circle cx="12" cy="7" r="4"></circle>
          </svg>
        </span>
        <div class="section-text">
          <h2 id="info-title" class="section-title">Informasi Pribadi</h2>
          <p class="section-description">Kelola data pribadi akun Anda. Email dan nomor HP tidak dapat diubah.</p>
        </div>
      </div>
      <button class="btn-edit" @click="openEditModal">Ubah</button>
    </div>

    <div class="info-list">
      <div class="info-item">
        <div class="info-label">Nama Lengkap</div>
       <div class="info-value">
          {{ safeUser.name || '—' }}
        </div>
      </div>

      <div class="info-divider"></div>

      <div class="info-item">
        <div class="info-label">Email</div>
      <div class="info-value info-readonly">
      {{ safeUser.email || '—' }}
      <span class="readonly-hint">Tidak dapat diubah</span>
      </div>
      </div>

      <div class="info-divider"></div>

      <div class="info-item">
        <div class="info-label">Nomor HP</div>
       <div class="info-value info-readonly">
          {{ safeUser.phone || '—' }}
          <span class="readonly-hint">Tidak dapat diubah</span>
        </div>
      </div>

      <div class="info-divider"></div>

      <div class="info-item">
        <div class="info-label">Tanggal Bergabung</div>
       <div class="info-value">
        {{ formattedJoinDate }}
      </div>
      </div>
    </div>

   <ProfileEditModal
    v-if="isEditing"
    :initial-name="safeUser.name || ''"
    @save="handleSave"
    @close="closeEditModal"
  />
  </section>
</template>

<style scoped>
.profile-section {
  background: #fff;
  border-radius: 16px;
  border: 1px solid #e6eceb;
  padding: 24px;
  margin-bottom: 24px;
}

.section-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 24px;
  gap: 16px;
}

.section-title-wrap {
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.section-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: linear-gradient(135deg, #e6f7f4 0%, #dcf9e9 100%);
  color: #069c86;
  flex-shrink: 0;
  margin-top: 2px;
}

.section-text {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.section-title {
  font-size: 16px;
  font-weight: 700;
  color: #0d2220;
  margin: 0;
}

.section-description {
  font-size: 13px;
  color: #64748b;
  margin: 0;
}

.btn-edit {
  background: none;
  border: none;
  color: #069c86;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  padding: 8px 16px;
  border-radius: 8px;
  transition: background 0.15s;
  white-space: nowrap;
}

.btn-edit:hover {
  background: #e6f7f4;
}

.info-list {
  display: flex;
  flex-direction: column;
}

.info-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 16px 0;
  gap: 24px;
}

.info-label {
  font-size: 14px;
  font-weight: 500;
  color: #475569;
  flex: 0 0 180px;
  min-width: 140px;
}

.info-value {
  font-size: 14px;
  color: #0d2220;
  text-align: right;
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  word-break: break-word;
}

.info-readonly {
  color: #94a3b8;
}

.readonly-hint {
  font-size: 11px;
  color: #94a3b8;
  background: #f1f5f4;
  padding: 2px 8px;
  border-radius: 999px;
  white-space: nowrap;
}

.info-divider {
  height: 1px;
  background: #f1f5f4;
  margin: 0;
}

@media (max-width: 640px) {
  .section-header {
    flex-direction: column;
    align-items: stretch;
    gap: 12px;
  }

  .btn-edit {
    width: 100%;
    text-align: center;
  }

  .info-item {
    flex-direction: column;
    align-items: flex-start;
    gap: 4px;
    padding: 14px 0;
  }

  .info-label {
    flex: none;
    min-width: 0;
    font-size: 13px;
    color: #64748b;
  }

  .info-value {
    text-align: left;
    justify-content: flex-start;
    width: 100%;
    font-size: 14px;
    color: #0d2220;
  }

  .info-readonly {
    color: #94a3b8;
  }
}
</style>