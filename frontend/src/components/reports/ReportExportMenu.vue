<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { FileSpreadsheet, FileText } from 'lucide-vue-next'

const props = defineProps({
  canExport: Boolean,
  isExporting: Boolean,
})

const emit = defineEmits(['export'])

const root = ref(null)
const open = ref(false)
const placement = ref('bottom')

const disabled = computed(() => !props.canExport || props.isExporting)

function positionPanel() {
  if (!root.value) return

  const rect = root.value.getBoundingClientRect()
  const spaceBelow = window.innerHeight - rect.bottom
  const spaceAbove = rect.top

  placement.value = spaceBelow < 150 && spaceAbove > spaceBelow ? 'top' : 'bottom'
}

function toggle() {
  if (disabled.value) return

  open.value = !open.value

  if (open.value) nextTick(positionPanel)
}

function choose(format) {
  if (props.isExporting) return

  open.value = false
  emit('export', format)
}

watch(
  () => props.isExporting,
  (exporting) => {
    if (exporting) open.value = false
  },
)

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
  <div ref="root" class="export-menu">
    <slot
      name="trigger"
      :open="open"
      :toggle="toggle"
      :disabled="disabled"
      :exporting="isExporting"
    />

    <div
      v-if="open"
      class="export-panel"
      :class="{ 'export-panel-top': placement === 'top' }"
      role="menu"
      aria-label="Pilih format unduhan"
    >
      <button
        type="button"
        role="menuitem"
        class="export-option"
        :disabled="isExporting"
        @click="choose('pdf')"
      >
        <span class="export-icon export-icon-pdf">
          <FileText :size="17" aria-hidden="true" />
        </span>
        <span class="export-copy">
          <strong>Unduh PDF</strong>
          <small>Dokumen laporan siap cetak.</small>
        </span>
      </button>

      <button
        type="button"
        role="menuitem"
        class="export-option"
        :disabled="isExporting"
        @click="choose('excel')"
      >
        <span class="export-icon export-icon-excel">
          <FileSpreadsheet :size="17" aria-hidden="true" />
        </span>
        <span class="export-copy">
          <strong>Unduh Excel</strong>
          <small>Workbook untuk analisis data.</small>
        </span>
      </button>
    </div>
  </div>
</template>

<style scoped>
.export-menu {
  position: relative;
  min-width: 0;
}

.export-panel {
  position: absolute;
  z-index: 30;
  top: calc(100% + 6px);
  right: 0;
  width: min(252px, calc(100vw - 28px));
  padding: 6px;
  border: 1px solid #dfe9e6;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 14px 30px rgba(15, 40, 40, .14);
}

.export-panel-top {
  top: auto;
  bottom: calc(100% + 6px);
}

.export-option {
  width: 100%;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px;
  border: 0;
  border-radius: 9px;
  background: transparent;
  text-align: left;
}

.export-option:hover:not(:disabled) {
  background: #f4f9f7;
}

.export-option:disabled {
  cursor: progress;
  opacity: .55;
}

.export-icon {
  width: 34px;
  height: 34px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  border-radius: 8px;
}

.export-icon-pdf {
  background: #fdecef;
  color: #c4485b;
}

.export-icon-excel {
  background: #e7f7ee;
  color: #11875a;
}

.export-copy {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.export-copy strong {
  color: #34475c;
  font-size: 11px;
  font-weight: 700;
}

.export-copy small {
  color: #92a0ab;
  font-size: 9px;
  line-height: 1.4;
}
</style>
