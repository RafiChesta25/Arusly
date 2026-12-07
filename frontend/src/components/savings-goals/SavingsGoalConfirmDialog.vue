<script setup>
import { RefreshCw } from 'lucide-vue-next'
import BaseModal from '../common/BaseModal.vue'

defineProps({
  dialog: { type: Object, default: null },
  isConfirming: Boolean,
})
const emit = defineEmits(['close', 'confirm'])
</script>

<template>
  <BaseModal
    v-if="dialog"
    class="savings-confirm-modal"
    style="max-width: 390px"
    role="alertdialog"
    aria-labelledby="savings-confirm-title"
    @close="emit('close')"
  >
    <h2 id="savings-confirm-title">{{ dialog.title }}</h2>
    <p>{{ dialog.message }}</p>
    <div class="savings-modal-actions">
      <button type="button" class="savings-secondary-button" :disabled="isConfirming" @click="emit('close')">Batal</button>
      <button
        type="button"
        class="savings-primary-button"
        :class="{ 'savings-danger-button': dialog.type === 'delete' }"
        :disabled="isConfirming"
        @click="emit('confirm')"
      >
        <RefreshCw v-if="isConfirming" :size="15" class="savings-spin" />
        {{ isConfirming ? 'Memproses...' : dialog.confirmLabel }}
      </button>
    </div>
  </BaseModal>
</template>

<style scoped>
.savings-confirm-modal p { margin: 10px 0 14px; color: var(--muted); font-size: 12px; line-height: 1.6; }
.savings-confirm-modal .savings-modal-actions { justify-content: center; }
</style>
