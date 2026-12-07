<script setup>
import { computed } from 'vue'
import BaseModal from './BaseModal.vue'

const props = defineProps({
  dialog: { type: Object, default: null },
  isConfirming: Boolean,
})
const emit = defineEmits(['close', 'confirm'])

const title = computed(() => props.dialog?.title ?? 'Konfirmasi')
const message = computed(() => props.dialog?.message ?? 'Apakah Anda yakin?')
const confirmText = computed(() => props.dialog?.confirmText ?? 'Ya')
const cancelText = computed(() => props.dialog?.cancelText ?? 'Batal')
const isDanger = computed(() => props.dialog?.type === 'delete')
</script>

<template>
  <BaseModal
    v-if="dialog"
    style="max-width: 390px"
    role="alertdialog"
    :aria-labelledby="`confirm-title-${dialog.id}`"
    @close="emit('close')"
  >
    <h2 :id="`confirm-title-${dialog.id}`">{{ title }}</h2>
    <p>{{ message }}</p>
    <div class="confirm-modal-actions">
      <button
        type="button"
        class="confirm-secondary-button"
        :disabled="isConfirming"
        @click="emit('close')"
      >
        {{ cancelText }}
      </button>
      <button
        type="button"
        class="confirm-primary-button"
        :class="{ 'confirm-danger-button': isDanger }"
        :disabled="isConfirming"
        @click="emit('confirm')"
      >
        <span v-if="isConfirming" class="confirm-spin">Memproses...</span>
        <span v-else>{{ confirmText }}</span>
      </button>
    </div>
  </BaseModal>
</template>

<style scoped>
.confirm-modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 16px;
}

.confirm-secondary-button {
  padding: 10px 16px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  background: #fff;
  color: #374151;
  font-size: 13px;
  cursor: pointer;
}

.confirm-secondary-button:hover:not(:disabled) {
  background: #f9fafb;
}

.confirm-secondary-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.confirm-primary-button {
  padding: 10px 16px;
  border: 0;
  border-radius: 8px;
  background: #3b82f6;
  color: #fff;
  font-size: 13px;
  cursor: pointer;
}

.confirm-primary-button:hover:not(:disabled) {
  background: #2563eb;
}

.confirm-primary-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.confirm-danger-button {
  background: #dc2626;
}

.confirm-danger-button:hover:not(:disabled) {
  background: #b91c1c;
}

.confirm-spin {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
</style>