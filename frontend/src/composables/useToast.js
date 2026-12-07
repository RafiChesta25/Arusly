import { onBeforeUnmount, ref } from 'vue'

export function useToast() {
  const toastMessage = ref('')
  let toastTimer

  function showToast(message) {
    toastMessage.value = message
    window.clearTimeout(toastTimer)
    toastTimer = window.setTimeout(() => {
      toastMessage.value = ''
    }, 2800)
  }

  onBeforeUnmount(() => window.clearTimeout(toastTimer))

  return { toastMessage, showToast }
}
