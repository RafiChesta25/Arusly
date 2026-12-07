<script setup>
defineEmits(['close'])
defineOptions({ inheritAttrs: false })
</script>

<template>
  <div class="savings-modal-backdrop" @mousedown.self="$emit('close')">
    <section class="savings-modal" aria-modal="true" v-bind="$attrs">
      <slot />
    </section>
  </div>
</template>

<style scoped>
.savings-modal-backdrop { position: fixed; z-index: 80; inset: 0; display: flex; overflow-y: auto; padding: 16px; background: rgba(13, 34, 32, .4); }
.savings-modal { width: 100%; max-width: 450px; margin: auto; padding: 22px; border-radius: 16px; background: #fff; }
</style>
