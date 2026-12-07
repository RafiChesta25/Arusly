<script setup>
import { ref } from 'vue'
import BaseModal from '../../components/common/BaseModal.vue'

defineProps({
  initialName: { type: String, default: '' },
})

defineEmits(['save', 'close'])

const name = ref(props.initialName)
const isSaving = ref(false)
const error = ref(null)

function handleSubmit() {
  if (!name.value.trim()) {
    error.value = 'Nama tidak boleh kosong.'
    return
  }
  if (name.value.trim().length < 2) {
    error.value = 'Nama minimal 2 karakter.'
    return
  }
  if (name.value.trim().length > 100) {
    error.value = 'Nama maksimal 100 karakter.'
    return
  }

  emit('save', name.value.trim())
}

function handleClose() {
  name.value = props.initialName
  error.value = null
  emit('close')
}
</script>

<template>
  <BaseModal @close="handleClose">
    <div class="edit-modal">
      <h3>Ubah Nama</h3>
      <p class="modal-hint">Email dan nomor HP tidak dapat diubah melalui halaman ini.</p>

      <div class="form-group">
        <label for="edit-name">Nama Lengkap</label>
        <input
          id="edit-name"
          v-model="name"
          type="text"
          :disabled="isSaving"
          autocomplete="name"
          @keydown.enter.prevent="handleSubmit"
        />
        <p v-if="error" class="field-error">{{ error }}</p>
      </div>

      <div class="modal-actions">
        <button class="btn-cancel" @click="handleClose" :disabled="isSaving">Batal</button>
        <button class="btn-save" @click="handleSubmit" :disabled="isSaving">
          <span v-if="isSaving">Menyimpan...</span>
          <span v-else>Simpan</span>
        </button>
      </div>
    </div>
  </BaseModal>
</template>

<style scoped>
.edit-modal {
  padding: 4px 0 0;
}

.edit-modal h3 {
  font-size: 18px;
  font-weight: 700;
  color: #0d2220;
  margin: 0 0 4px;
}

.modal-hint {
  font-size: 13px;
  color: #64748b;
  margin: 0 0 20px;
}

.form-group {
  margin-bottom: 20px;
}

.form-group label {
  display: block;
  font-size: 13px;
  font-weight: 600;
  color: #0d2220;
  margin-bottom: 8px;
}

.form-group input {
  width: 100%;
  padding: 12px 14px;
  border: 1px solid #d1d9d7;
  border-radius: 10px;
  font-size: 14px;
  color: #0d2220;
  background: #fff;
  transition: border-color 0.15s, box-shadow 0.15s;
  box-sizing: border-box;
}

.form-group input:focus {
  outline: none;
  border-color: #069c86;
  box-shadow: 0 0 0 3px rgba(6, 156, 134, 0.15);
}

.form-group input:disabled {
  background: #f8faf9;
  color: #94a3b8;
}

.field-error {
  font-size: 12px;
  color: #fb7185;
  margin: 6px 0 0;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  margin-top: 8px;
}

.btn-cancel,
.btn-save {
  padding: 10px 20px;
  border-radius: 10px;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.15s;
  border: none;
}

.btn-cancel {
  background: #fff;
  color: #475569;
  border: 1px solid #d1d9d7;
}

.btn-cancel:hover:not(:disabled) {
  background: #f1f5f4;
}

.btn-save {
  background: #069c86;
  color: #fff;
}

.btn-save:hover:not(:disabled) {
  background: #058772;
}

.btn-cancel:disabled,
.btn-save:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
</style>