<script setup>
import { computed } from 'vue'
import { Menu, Plus, Search } from 'lucide-vue-next'
import { getInitials } from '../../utils/formatters'
import UserAvatar from '../profile/UserAvatar.vue'
import NotificationBell from '../common/NotificationBell.vue'

const props = defineProps({
  userName: { type: String, required: true },
  user: { type: Object, default: null },
  menuOpen: Boolean,
})

const emit = defineEmits(['open-menu', 'notify', 'create', 'profile'])

const userInitials = computed(() => getInitials(props.userName || 'Pengguna Arusly'))
</script>

<template>
  <header class="sg-topbar">
    <button
      type="button"
      class="sg-menu-button"
      aria-label="Buka menu"
      :aria-expanded="menuOpen"
      @click="emit('open-menu')"
    >
      <Menu :size="20" />
    </button>

    <form
      class="sg-search"
      role="search"
      @submit.prevent="emit('notify', 'Pencarian belum diintegrasikan.')"
    >
      <Search :size="16" />
      <input
        type="search"
        placeholder="Cari Transaksi, kategori, atau fitur..."
        aria-label="Cari"
      />
    </form>

    <NotificationBell :icon-size="17" />

    <button
      type="button"
      class="sg-profile"
      @click="emit('profile')"
    >
      <UserAvatar
        class="sg-avatar"
        :initials="userInitials"
        :user="user"
        alt="Foto profil pengguna"
      />
      <span class="sg-profile-name">{{ userName }}</span>
    </button>
  </header>

  <section class="sg-heading">
    <div>
      <h1>Target Tabungan</h1>
      <p>
        Wujudkan rencana besar, mulai dari langkah kecil.<br />
        Atur target tabunganmu dan pantau perkembangannya di sini.
      </p>
    </div>

    <button
      type="button"
      class="sg-add-button"
      @click="emit('create')"
    >
      <Plus :size="15" /> Tambah Target
    </button>
  </section>
</template>

<style scoped>
.sg-topbar { display: flex; align-items: center; gap: 10px; margin-bottom: 22px; }
.sg-menu-button { display: none; width: 38px; height: 38px; flex: 0 0 auto; place-items: center; padding: 0; border: 1px solid var(--line); border-radius: 10px; background: #fff; }
.sg-search { width: min(100%, 320px); height: 36px; display: flex; align-items: center; gap: 10px; margin: 0 auto 0 0; padding: 0 16px; border: 1px solid var(--line); border-radius: 20px; background: #fff; color: var(--muted); }
.sg-search:focus-within { border-color: var(--green); }
.sg-search input { width: 100%; min-width: 0; border: 0; outline: 0; background: none; font-family: inherit; font-size: 12px; }
.sg-profile { display: flex; align-items: center; gap: 8px; padding: 0; border: 0; background: none; }
.sg-avatar { width: 32px; height: 32px; flex: 0 0 auto; display: grid; place-items: center; border-radius: 50%; background: #0d4f45; color: #fff; font-size: 11px; font-weight: 700; }
.sg-profile-name { font-size: 12px; white-space: nowrap; }

.sg-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
.sg-heading h1 { margin-bottom: 4px; font-size: 22px; font-weight: 700; }
.sg-heading p { color: var(--muted); font-size: 12px; line-height: 1.6; }
.sg-add-button { min-height: 34px; flex: 0 0 auto; display: inline-flex; align-items: center; gap: 5px; padding: 0 16px; border: 0; border-radius: 20px; background: var(--green); color: #fff; font-size: 12px; font-weight: 700; }

@media (max-width: 860px) {
  .sg-menu-button { display: grid; }
}

@media (max-width: 640px) {
  .sg-profile-name { display: none; }
  .sg-search { padding: 0 11px; }
  .sg-search input { font-size: 16px; }
  .sg-search input::placeholder { font-size: 12px; }
  .sg-heading { flex-direction: column; align-items: stretch; }
  .sg-heading br { display: none; }
  .sg-add-button { min-height: 42px; justify-content: center; }
}
</style>
