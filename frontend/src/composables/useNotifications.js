import { onMounted, onBeforeUnmount, ref } from 'vue'
import api from '../api/http'
import { registerNotificationRefresh, triggerNotificationRefresh } from '../stores/notifications'

export function useNotifications() {
  const notifications = ref([])
  const unreadCount = ref(0)
  const loading = ref(false)
  const error = ref('')
  const open = ref(false)
  let saving = false
  let pollTimer = null
  const POLL_INTERVAL = 60000 // 60 detik
  const isDocumentVisible = ref(typeof document !== 'undefined' ? document.visibilityState === 'visible' : true)

  async function load() {
    if (loading.value) return

    loading.value = true
    error.value = ''

    try {
      const { data } = await api.get('/api/notifications', {
        params: { per_page: 20 },
      })
      notifications.value = data.data
      unreadCount.value = data.unread_count
    } catch {
      error.value = 'Gagal memuat notifikasi.'
    } finally {
      loading.value = false
    }
  }

  async function toggle() {
    open.value = !open.value
    if (open.value) await load()
  }

  function startPolling() {
    if (pollTimer) return
    pollTimer = setInterval(() => {
      if (isDocumentVisible.value && !loading.value) {
        load()
      }
    }, POLL_INTERVAL)
  }

  function stopPolling() {
    if (pollTimer) {
      clearInterval(pollTimer)
      pollTimer = null
    }
  }

  function onVisibilityChange() {
    isDocumentVisible.value = document.visibilityState === 'visible'
    if (isDocumentVisible.value && !loading.value) {
      load()
    }
  }

  const unregister = registerNotificationRefresh(load)

  onMounted(() => {
    load()
    startPolling()
    document.addEventListener('visibilitychange', onVisibilityChange)
  })

  onBeforeUnmount(() => {
    stopPolling()
    document.removeEventListener('visibilitychange', onVisibilityChange)
    unregister()
  })

  function close() {
    open.value = false
  }

  async function markRead(notification) {
    if (notification.is_read) return

    try {
      const { data } = await api.patch(`/api/notifications/${notification.id}/read`)
      notification.is_read = true
      notification.read_at = data.data.read_at
      unreadCount.value = data.unread_count
    } catch {
      // A failed mark must not block navigation; the item stays unread.
    }
  }

  async function markAllRead() {
    if (saving || unreadCount.value === 0) return

    saving = true
    try {
      await api.patch('/api/notifications/read-all')
      notifications.value.forEach((notification) => {
        notification.is_read = true
      })
      unreadCount.value = 0
    } catch {
      error.value = 'Gagal menandai notifikasi.'
    } finally {
      saving = false
    }
  }

  return {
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
  }
}

// Export untuk pemanggilan dari luar komponen (mis. setelah mutasi transaksi).
export { triggerNotificationRefresh }
