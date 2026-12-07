
<script setup>
import { ref, computed, onMounted } from 'vue'
import UserAvatar from '../components/profile/UserAvatar.vue'
import { useRouter } from 'vue-router'
import {
  Menu,
} from 'lucide-vue-next'

import AppSidebar from '../components/layout/AppSidebar.vue'
import NotificationBell from '../components/common/NotificationBell.vue'
import ProfileHeader from '../components/profile/ProfileHeader.vue'
import ProfileIdentityCard from '../components/profile/ProfileIdentityCard.vue'
import ProfileInformation from '../components/profile/ProfileInformation.vue'
import ProfileSecurity from '../components/profile/ProfileSecurity.vue'

import { useProfile } from '../composables/useProfile'
import { useAuth } from '../composables/useAuth'
import { useToast } from '../composables/useToast'

const router = useRouter()

const mobileMenuOpen = ref(false)
const activeNav = ref('Profil')

const { toastMessage, showToast } = useToast()

const {
  currentUserName,
  isLoggingOut: authLoggingOut,
  loadCurrentUser,
  handleLogout,
} = useAuth(showToast)

const {
  user,
  loadProfile,
  updateUserProfile,
  changeUserPassword,
  getInitials,
} = useProfile(showToast)

const userInitials = computed(() => {
  return getInitials(
    user.value?.name || currentUserName.value || ''
  )
})

const displayName = computed(() => {
  return user.value?.name ||
    currentUserName.value ||
    'Pengguna Arusly'
})

onMounted(async () => {
  await Promise.allSettled([
    loadProfile(),
    loadCurrentUser(),
  ])
})

function navigate(item) {
  mobileMenuOpen.value = false

  const routes = {
    Dashboard: 'dashboard',
    Transaksi: 'transactions',
    Analisis: 'analysis',
    Anggaran: 'budgets',
    'Target Tabungan': 'savings-goals',
    Laporan: 'reports',
    Profil: 'profile',
  }

  const label = typeof item === 'string'
    ? item
    : item?.label

  const routeName = typeof item === 'string'
    ? routes[item]
    : item?.route || routes[label]

  if (routeName) {
    activeNav.value = label
    router.push({ name: routeName })
  }
}

async function handleProfileEdit(name) {
  await updateUserProfile(name)
}

async function handlePasswordChange(
  currentPassword,
  newPassword,
  confirmPassword
) {
  await changeUserPassword(
    currentPassword,
    newPassword,
    confirmPassword
  )
}
</script>

<template>
  <div class="app-shell">

    <AppSidebar
      :active-nav="activeNav"
      :mobile-menu-open="mobileMenuOpen"
      :is-logging-out="authLoggingOut"
      @close="mobileMenuOpen = false"
      @navigate="navigate"
      @logout="handleLogout"
      @tip="showToast('Catat transaksi secara rutin agar laporan keuangan tetap akurat.')"
    />

    <main class="main-content">

      <!-- Header halaman Profil -->
      <header class="profile-page-header">

        <div class="profile-heading-wrap">
          <button
            class="mobile-menu-button"
            aria-label="Buka menu"
            @click="mobileMenuOpen = true"
          >
            <Menu :size="21" />
          </button>

          <div class="profile-heading">
            <ProfileHeader />
          </div>
        </div>

        <div class="topbar-actions">

          <NotificationBell :icon-size="18" large />

        <div class="profile-button">
          <UserAvatar
            class="avatar"
            :initials="userInitials"
            :user="user"
            alt="Foto profil pengguna"
          />

          <span class="profile-name">
            {{ displayName }}
          </span>
        </div>

        </div>

      </header>

      <!-- Konten Profil -->
      <div class="profile-container">

      <ProfileIdentityCard
        :user="user"
        @notify="showToast"
      />

        <ProfileInformation
          :user="user"
          @edit="handleProfileEdit"
        />

        <ProfileSecurity
          :user="user"
          :change-password="handlePasswordChange"
        />

      </div>

    </main>

    <!-- Toast -->
    <Transition name="profile-toast">

      <div
        v-if="toastMessage"
        class="profile-toast"
        role="status"
        aria-live="polite"
      >
        <span class="toast-check">✓</span>
        <span>{{ toastMessage }}</span>
      </div>

    </Transition>

  </div>
</template>

<style scoped>
.app-shell {
  min-height: 100vh;
  background: #f8faf9;
  font-family: 'DM Sans', sans-serif;
  overflow-x: clip;
}

/* ==============================
   MAIN LAYOUT
============================== */

.main-content {
  margin-left: 208px;
  min-height: 100vh;
  min-width: 0;
  padding: 28px 16px 40px;
}

.profile-container {
  width: 100%;
  max-width: 1200px;
  margin: 0 auto;
  min-width: 0;
}

/* ==============================
   PAGE HEADER
============================== */

.profile-page-header {
  width: 100%;
  max-width: 1200px;
  margin: 0 auto 24px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
}

.profile-heading-wrap {
  display: flex;
  align-items: center;
  flex: 1;
  min-width: 0;
}

.profile-heading {
  min-width: 0;
}

.topbar-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 12px;
  flex-shrink: 0;
}

.notification-button {
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  border: none;
  border-radius: 50%;
  background: transparent;
  color: #475569;
  cursor: pointer;
  transition: background 0.15s;
}

.notification-button:hover {
  background: #eaf3ef;
}

.profile-button {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 4px 8px;
}

.avatar {
  width: 36px;
  height: 36px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: linear-gradient(
    135deg,
    #069c86,
    #1caa91
  );
  color: white;
  font-size: 13px;
  font-weight: 700;
}

.profile-name {
  max-width: 150px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: #17252f;
  font-size: 13px;
  font-weight: 600;
}

/* ==============================
   MOBILE MENU
============================== */

.mobile-menu-button {
  display: none;
  width: 36px;
  height: 36px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: #17252f;
  cursor: pointer;
}

/* ==============================
   TOAST
============================== */

.profile-toast {
  position: fixed;
  z-index: 100;
  right: 20px;
  bottom: calc(20px + env(safe-area-inset-bottom));
  max-width: min(420px, calc(100% - 40px));
  padding: 12px 16px;
  display: flex;
  align-items: center;
  gap: 10px;
  border-radius: 10px;
  background: #153b34;
  color: #fff;
  font-size: 13px;
  box-shadow: 0 8px 24px rgba(15, 50, 42, 0.15);
}

.toast-check {
  width: 20px;
  height: 20px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #d1fae5;
  color: #047857;
  font-weight: 700;
}

.profile-toast-enter-active,
.profile-toast-leave-active {
  transition: opacity 0.2s, transform 0.2s;
}

.profile-toast-enter-from,
.profile-toast-leave-to {
  opacity: 0;
  transform: translateY(8px);
}

/* ==============================
   TABLET
============================== */

@media (min-width: 641px) and (max-width: 900px) {
  .main-content {
    margin-left: 190px;
    padding: 24px 16px 32px;
  }

  .profile-container,
  .profile-page-header {
    max-width: none;
  }
}

/* ==============================
   MOBILE
============================== */

@media (max-width: 640px) {
  .main-content {
    margin-left: 0;
    padding: 18px 16px 28px;
  }

  .profile-page-header {
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 20px;
  }

  .profile-heading-wrap {
    gap: 8px;
  }

  .mobile-menu-button {
    display: flex;
  }

  .topbar-actions {
    gap: 4px;
  }

  .profile-name {
    display: none;
  }

  .avatar {
    width: 34px;
    height: 34px;
  }

  .notification-button {
    width: 32px;
    height: 32px;
  }

  .profile-container {
    max-width: none;
  }

  .profile-toast {
    right: 12px;
    bottom: calc(12px + env(safe-area-inset-bottom));
    max-width: calc(100% - 24px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .profile-toast-enter-active,
  .profile-toast-leave-active {
    transition: none;
  }
}
</style>
