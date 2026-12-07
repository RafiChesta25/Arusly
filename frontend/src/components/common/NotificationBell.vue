<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Bell } from 'lucide-vue-next'
import { useNotifications } from '../../composables/useNotifications'

const props = defineProps({
  buttonClass: { type: String, default: 'notification-button' },
  iconSize: { type: Number, default: 17 },
  large: Boolean,
})

const router = useRouter()
const root = ref(null)
const button = ref(null)
const {
  notifications,
  unreadCount,
  loading,
  error,
  open,
  toggle,
  close,
  load,
  markRead,
  markAllRead,
} = useNotifications()

const badge = computed(() => (unreadCount.value > 99 ? '99+' : unreadCount.value))

function formatDate(value) {
  if (!value) return ''
  return new Date(value).toLocaleString('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  })
}

async function select(notification) {
  await markRead(notification)
  close()
  if (notification.route) {
    router.push({ name: notification.route })
  }
}

function onPointerDown(event) {
  if (open.value && !root.value?.contains(event.target)) close()
}

function onKeydown(event) {
  if (event.key === 'Escape' && open.value) {
    close()
    button.value?.focus()
  }
}

onMounted(() => {
  document.addEventListener('pointerdown', onPointerDown)
  document.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', onPointerDown)
  document.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <div ref="root" class="notification-bell">
    <button
      ref="button"
      type="button"
      :class="['notification-bell-button', props.buttonClass, { 'is-large': props.large }]"
      :aria-label="unreadCount > 0 ? `Notifikasi (${unreadCount} belum dibaca)` : 'Notifikasi'"
      aria-haspopup="dialog"
      :aria-expanded="open"
      @click="toggle"
    >
      <Bell :size="props.iconSize" />
      <span v-if="unreadCount > 0" class="notification-badge">{{ badge }}</span>
    </button>

    <Transition name="notification-panel">
      <section v-if="open" class="notification-panel" role="dialog" aria-label="Notifikasi">
        <header class="notification-panel-head">
          <div class="notification-panel-title">
            <strong>Notifikasi</strong>
            <span v-if="unreadCount > 0">{{ unreadCount }} belum dibaca</span>
          </div>
          <button
            type="button"
            class="notification-mark-all"
            :disabled="unreadCount === 0"
            @click="markAllRead"
          >
            Tandai semua dibaca
          </button>
        </header>

        <div v-if="loading" class="notification-state" role="status">Memuat notifikasi...</div>

        <div v-else-if="error" class="notification-state" role="alert">
          <p>{{ error }}</p>
          <button type="button" class="notification-retry" @click="load">Coba lagi</button>
        </div>

        <div v-else-if="notifications.length === 0" class="notification-state">
          Belum ada notifikasi.
        </div>

        <ul v-else class="notification-list">
          <li v-for="item in notifications" :key="item.id">
            <button
              type="button"
              class="notification-item"
              :class="{ unread: !item.is_read }"
              @click="select(item)"
            >
              <span v-if="!item.is_read" class="notification-dot" aria-hidden="true"></span>
              <span class="notification-copy">
                <strong>{{ item.title }}</strong>
                <span>{{ item.message }}</span>
                <small>{{ formatDate(item.created_at) }}</small>
              </span>
            </button>
          </li>
        </ul>
      </section>
    </Transition>
  </div>
</template>

<style scoped>
.notification-bell { position: relative; display: inline-flex; flex: 0 0 auto; }
.notification-bell-button { position: relative; display: grid; place-items: center; width: 24px; height: 28px; padding: 0; border: 0; border-radius: 50%; background: transparent; color: #526575; }
.notification-bell-button.is-large { width: 36px; height: 36px; }
.notification-bell-button:hover { background: #eaf3ef; }
.notification-badge { position: absolute; top: -1px; right: -5px; min-width: 15px; height: 15px; display: grid; place-items: center; padding: 0 4px; border-radius: 999px; background: #d94f4f; color: #fff; font-size: 9px; font-weight: 700; line-height: 1; }

.notification-panel { position: absolute; top: calc(100% + 10px); right: 0; z-index: 60; width: min(360px, calc(100vw - 24px)); max-height: min(430px, 70vh); display: flex; flex-direction: column; border: 1px solid var(--line); border-radius: 12px; background: #fff; box-shadow: 0 16px 40px rgba(9, 40, 35, .16); overflow: hidden; }
.notification-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 13px 14px; border-bottom: 1px solid var(--line); }
.notification-panel-title { display: flex; flex-direction: column; gap: 2px; }
.notification-panel-title strong { font-size: 13px; color: #12261f; }
.notification-panel-title span { font-size: 10px; color: var(--muted); }
.notification-mark-all { padding: 0; border: 0; background: none; color: var(--green); font-size: 10px; font-weight: 700; white-space: nowrap; }
.notification-mark-all:disabled { color: var(--muted); cursor: default; }

.notification-state { display: grid; gap: 8px; justify-items: center; padding: 28px 16px; color: var(--muted); font-size: 12px; text-align: center; }
.notification-state p { margin: 0; }
.notification-retry { padding: 6px 12px; border: 1px solid var(--line); border-radius: 8px; background: #fff; color: var(--green); font-size: 11px; font-weight: 700; }

.notification-list { flex: 1 1 auto; min-height: 0; margin: 0; padding: 0; list-style: none; overflow-y: auto; }
.notification-list li + li { border-top: 1px solid #f0f5f3; }
.notification-item { width: 100%; display: flex; align-items: flex-start; gap: 9px; padding: 12px 14px; border: 0; background: #fff; text-align: left; }
.notification-item:hover { background: #f6faf8; }
.notification-item.unread { background: #f2faf6; }
.notification-dot { width: 7px; height: 7px; flex: 0 0 auto; margin-top: 5px; border-radius: 50%; background: var(--green); }
.notification-copy { min-width: 0; display: flex; flex-direction: column; gap: 3px; }
.notification-copy strong { font-size: 12px; color: #16302a; }
.notification-copy span { font-size: 11px; line-height: 1.5; color: #5c6f6a; }
.notification-copy small { font-size: 9px; color: var(--muted); }

.notification-panel-enter-active, .notification-panel-leave-active { transition: opacity .16s ease, transform .16s ease; }
.notification-panel-enter-from, .notification-panel-leave-to { opacity: 0; transform: translateY(-4px); }

@media (max-width: 640px) {
  .notification-bell-button.is-large { width: 32px; height: 32px; }
}

@media (max-width: 480px) {
  .notification-panel { position: fixed; left: 12px; right: 12px; top: 62px; width: auto; max-height: calc(100vh - 76px); }
}

@media (prefers-reduced-motion: reduce) {
  .notification-panel-enter-active, .notification-panel-leave-active { transition: none; }
}
</style>
