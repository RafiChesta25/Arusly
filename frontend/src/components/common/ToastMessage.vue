<script setup>
defineProps({ message: { type: String, default: '' } })
</script>

<template>
  <Transition name="sg-toast">
    <div v-if="message" class="sg-toast" role="status">✓ {{ message }}</div>
  </Transition>
</template>

<style scoped>
.sg-toast { position: fixed; z-index: 100; right: 16px; bottom: calc(16px + env(safe-area-inset-bottom)); max-width: calc(100% - 32px); padding: 11px 16px; border-radius: 10px; background: #153b34; color: #fff; font-size: 12px; }
.sg-toast-enter-active, .sg-toast-leave-active { transition: opacity .2s; }
.sg-toast-enter-from, .sg-toast-leave-to { opacity: 0; }

@media (prefers-reduced-motion: reduce) {
  .sg-toast-enter-active, .sg-toast-leave-active { transition: none; }
}
</style>
