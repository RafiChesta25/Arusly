<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { CalendarDays, Check, ChevronDown } from 'lucide-vue-next'

const props = defineProps({
  mode: { type: String, default: 'current' },
  label: { type: String, default: '' },
  startDate: { type: String, default: '' },
  endDate: { type: String, default: '' },
  isLoading: Boolean,
})

const emit = defineEmits(['change-mode', 'apply-custom'])

const presets = [
  { value: 'current', label: 'Bulan Ini' },
  { value: 'previous', label: 'Bulan Lalu' },
  { value: 'custom', label: 'Kustom' },
]

const root = ref(null)
const open = ref(false)
const draftStart = ref(props.startDate)
const draftEnd = ref(props.endDate)

watch(
  () => [props.startDate, props.endDate],
  ([start, end]) => {
    draftStart.value = start
    draftEnd.value = end
  },
)

const customError = computed(() => {
  if (props.mode !== 'custom') return ''
  if (!draftStart.value || !draftEnd.value) return 'Isi tanggal awal dan akhir.'
  if (draftStart.value > draftEnd.value) return 'Tanggal akhir tidak boleh sebelum tanggal awal.'

  return ''
})

function toggle() {
  open.value = !open.value
}

function selectMode(mode) {
  if (props.isLoading && mode !== 'custom') return

  emit('change-mode', mode)

  if (mode !== 'custom') open.value = false
}

function applyCustom() {
  if (customError.value || props.isLoading) return

  emit('apply-custom', {
    start_date: draftStart.value,
    end_date: draftEnd.value,
  })

  open.value = false
}

function closeOnOutside(event) {
  if (open.value && root.value && !root.value.contains(event.target)) {
    open.value = false
  }
}

function closeOnEscape(event) {
  if (event.key === 'Escape') open.value = false
}

onMounted(() => {
  document.addEventListener('pointerdown', closeOnOutside)
  document.addEventListener('keydown', closeOnEscape)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', closeOnOutside)
  document.removeEventListener('keydown', closeOnEscape)
})
</script>

<template>
  <div ref="root" class="rd">
    <button
      type="button"
      class="rd-trigger"
      :aria-expanded="open"
      aria-haspopup="true"
      @click="toggle"
    >
      <CalendarDays :size="15" aria-hidden="true" />
      <span class="rd-label">{{ label || 'Pilih periode' }}</span>
      <ChevronDown :size="14" class="rd-chevron" :class="{ 'rd-chevron-open': open }" aria-hidden="true" />
    </button>

    <div v-if="open" class="rd-panel">
      <div class="rd-options" role="group" aria-label="Pilih periode laporan">
        <button
          v-for="preset in presets"
          :key="preset.value"
          type="button"
          class="rd-option"
          :class="{ 'rd-option-active': mode === preset.value }"
          :aria-pressed="mode === preset.value"
          :disabled="isLoading && preset.value !== 'custom'"
          @click="selectMode(preset.value)"
        >
          {{ preset.label }}
          <Check v-if="mode === preset.value" :size="14" aria-hidden="true" />
        </button>
      </div>

      <div v-if="mode === 'custom'" class="rd-custom">
        <label class="rd-field">
          <span>Tanggal mulai</span>
          <input
            v-model="draftStart"
            type="date"
            aria-label="Tanggal awal"
            :max="draftEnd || undefined"
          />
        </label>

        <label class="rd-field">
          <span>Tanggal akhir</span>
          <input
            v-model="draftEnd"
            type="date"
            aria-label="Tanggal akhir"
            :min="draftStart || undefined"
          />
        </label>

        <button
          type="button"
          class="rd-apply"
          :disabled="Boolean(customError) || isLoading"
          @click="applyCustom"
        >
          Terapkan
        </button>

        <p v-if="customError" class="rd-error" role="alert">{{ customError }}</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.rd {
  position: relative;
  min-width: 0;
}

.rd-trigger {
  min-height: 40px;
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 0 12px;
  border: 1px solid #dfe9e6;
  border-radius: 10px;
  background: #fff;
  color: #35494f;
  font-size: 11px;
  font-weight: 600;
  white-space: nowrap;
}

.rd-trigger:hover {
  border-color: #b9ded3;
}

.rd-trigger svg {
  flex: 0 0 auto;
  color: #6c807f;
}

.rd-label {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
}

.rd-chevron {
  transition: transform .15s ease;
}

.rd-chevron-open {
  transform: rotate(180deg);
}

.rd-panel {
  position: absolute;
  z-index: 20;
  top: calc(100% + 6px);
  right: 0;
  width: min(300px, calc(100vw - 28px));
  padding: 6px;
  border: 1px solid #e1eae7;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 12px 28px rgba(15, 40, 40, .12);
}

.rd-options {
  display: flex;
  flex-direction: column;
}

.rd-option {
  min-height: 34px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 0 9px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #4d5f6d;
  font-size: 11px;
  font-weight: 600;
  text-align: left;
}

.rd-option:hover {
  background: #f4f9f7;
}

.rd-option-active {
  background: #e9f8f2;
  color: #007a5e;
  font-weight: 700;
}

.rd-option:disabled {
  cursor: progress;
  opacity: .55;
}

.rd-custom {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 8px;
  margin-top: 6px;
  padding: 10px 9px 4px;
  border-top: 1px solid #eef3f1;
}

.rd-field {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
  color: #8796a1;
  font-size: 9px;
  font-weight: 600;
}

.rd-field input {
  width: 100%;
  min-width: 0;
  min-height: 34px;
  padding: 0 7px;
  border: 1px solid #dfe8e5;
  border-radius: 8px;
  background: #fff;
  color: #33474d;
  font-size: 10px;
}

.rd-field input:focus {
  border-color: #79cdb7;
  outline: none;
}

.rd-apply {
  grid-column: 1 / -1;
  min-height: 34px;
  border: 1px solid #0b8b70;
  border-radius: 8px;
  background: #0b8b70;
  color: #fff;
  font-size: 11px;
  font-weight: 700;
}

.rd-apply:hover:not(:disabled) {
  background: #087a62;
}

.rd-apply:disabled {
  cursor: not-allowed;
  opacity: .5;
}

.rd-error {
  grid-column: 1 / -1;
  margin: 0;
  color: #c44455;
  font-size: 9px;
  line-height: 1.4;
}

@media (max-width: 640px) {
  .rd {
    width: 100%;
  }

  .rd-trigger {
    width: 100%;
    justify-content: flex-start;
  }

  .rd-chevron {
    margin-left: auto;
  }

  .rd-panel {
    left: 0;
    right: auto;
    width: 100%;
  }

  .rd-field input {
    font-size: 16px;
  }
}
</style>
