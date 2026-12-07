import { ref } from 'vue'

const refreshListeners = new Set()

export function registerNotificationRefresh(listener) {
  refreshListeners.add(listener)
  return () => refreshListeners.delete(listener)
}

export function triggerNotificationRefresh() {
  refreshListeners.forEach(listener => listener())
}