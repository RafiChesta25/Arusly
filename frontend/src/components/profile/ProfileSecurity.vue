<script setup>
import { ref } from 'vue'
import ChangePasswordModal from './ChangePasswordModal.vue'

defineProps({
  user: { type: Object, default: null },
  // Callback async dari ProfileView untuk mengirim tiga nilai password.
  changePassword: { type: Function, required: true },
})

const showChangePasswordModal = ref(false)

function openChangePasswordModal() {
  showChangePasswordModal.value = true
}

function closeChangePasswordModal() {
  showChangePasswordModal.value = false
}

function handlePasswordChanged() {
  closeChangePasswordModal()
}
</script>

<template>
  <section class="profile-section" aria-labelledby="security-title">
    <div class="section-header">
      <div class="section-title-wrap">
        <span class="section-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
          </svg>
        </span>
        <div class="section-text">
          <h2 id="security-title" class="section-title">Keamanan Akun</h2>
          <p class="section-description">Ubah password untuk menjaga keamanan akun Anda.</p>
        </div>
      </div>
    </div>

    <div class="security-list">
      <div class="security-item">
        <div class="security-info">
          <h3>Ubah Password</h3>
          <p>Perbarui password untuk menjaga keamanan akun.</p>
        </div>
        <button class="btn-action" @click="openChangePasswordModal">
          <span>Ubah</span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="9 18 15 12 9 6"></polyline>
          </svg>
        </button>
      </div>
    </div>

    <ChangePasswordModal
      v-if="showChangePasswordModal"
      :submit="changePassword"
      @close="closeChangePasswordModal"
      @changed="handlePasswordChanged"
    />
  </section>
</template>

<style scoped>
.profile-section {
  background: #fff;
  border-radius: 16px;
  border: 1px solid #e6eceb;
  padding: 24px;
}

.section-header {
  margin-bottom: 20px;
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

.security-list {
  display: flex;
  flex-direction: column;
}

.security-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 16px 0;
}

.security-info h3 {
  font-size: 14px;
  font-weight: 600;
  color: #0d2220;
  margin: 0 0 4px;
}

.security-info p {
  font-size: 13px;
  color: #64748b;
  margin: 0;
}

.btn-action {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: #069c86;
  color: #fff;
  border: none;
  padding: 8px 16px;
  border-radius: 8px;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s;
  white-space: nowrap;
}

.btn-action:hover {
  background: #058772;
}

@media (max-width: 480px) {
  .security-item {
    flex-direction: column;
    align-items: flex-start;
    gap: 12px;
  }

  .btn-action {
    width: 100%;
    justify-content: center;
  }
}
</style>