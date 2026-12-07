<template>
  <Teleport to="body">
    <Transition name="budget-modal">
      <div
        v-if="showBudgetModal"
        class="budget-modal-backdrop"
        @click="closeCategoryOutside"
        @click.self="emit('close')"
      >
        <section
          class="budget-modal"
          role="dialog"
          aria-modal="true"
          :aria-label="isEditing ? 'Ubah Anggaran' : 'Tambah Anggaran'"
        >
          <header class="budget-modal-header">
            <div>
              <h2>{{ isEditing ? 'Ubah Anggaran' : 'Tambah Anggaran' }}</h2>
              <p>
                Atur batas pengeluaran agar keuanganmu tetap terkontrol.
              </p>
            </div>

            <button
              type="button"
              class="budget-modal-close"
              aria-label="Tutup modal"
              :disabled="isSaving"
              @click="emit('close')"
            >
              <X :size="18" />
            </button>
          </header>

          <form
            class="budget-form"
            @submit.prevent="emit('submit')"
          >
            <div
              v-if="formError"
              class="budget-form-error"
              role="alert"
            >
              <AlertCircle :size="16" />
              {{ formError }}
            </div>

            <!-- Nama anggaran -->
            <div class="budget-form-field">
              <label for="budget-name">Nama Anggaran</label>

              <div class="budget-input-wrap">
                <FileText :size="15" aria-hidden="true" />
                <input
                  id="budget-name"
                  autocomplete="off"
                  :value="form.name"
                  type="text"
                  maxlength="100"
                  placeholder="Contoh: Anggaran Bulanan"
                  :class="{ 'field-invalid': fieldErrors.name }"
                  :disabled="isSaving"
                  @input="updateField('name', $event)"
                />
              </div>

              <small v-if="fieldErrors.name" class="field-error">
                {{ fieldErrors.name }}
              </small>
            </div>

            <!-- Cakupan anggaran -->
            <div
              class="budget-form-field field-scope"
              :class="{ 'field-half': form.scope === 'category' }"
            >
              <label for="budget-scope">Cakupan Anggaran</label>

              <div class="scope-switch" role="group" aria-label="Cakupan anggaran">
                <button
                  v-for="option in scopeOptions"
                  :key="option.value"
                  type="button"
                  :aria-pressed="form.scope === option.value"
                  :disabled="isSaving"
                  @click="emit('update-field', 'scope', option.value)"
                >
                  <component :is="option.icon" :size="16" aria-hidden="true" />
                  {{ option.label }}
                </button>
              </div>

              <div class="budget-select-wrap scope-select">
                <select
                  id="budget-scope"
                  :value="form.scope"
                  :disabled="isSaving"
                  @change="updateField('scope', $event)"
                >
                  <option value="overall">Anggaran Keseluruhan</option>
                  <option value="category">Anggaran Kategori</option>
                </select>
                <ChevronDown :size="15" aria-hidden="true" />
              </div>
            </div>

            <!-- Kategori pengeluaran -->
            <div
              v-if="form.scope === 'category'"
              class="budget-form-field field-half"
            >
              <label for="budget-category">Kategori Pengeluaran</label>

              <div
                ref="categoryWrap"
                class="budget-select-wrap"
                @keydown.esc="closeCategoryWithEscape"
                @focusout="closeCategoryOnBlur"
              >
                <button
                  id="budget-category"
                  ref="categoryToggle"
                  type="button"
                  class="category-toggle"
                  :class="{ 'field-invalid': fieldErrors.category_id }"
                  :disabled="isSaving || isCategoriesLoading"
                  :aria-expanded="isCategoryOpen"
                  aria-controls="budget-category-list"
                  @click="toggleCategory"
                >
                  <component
                    :is="categoryIcons[selectedCategory?.icon] ?? Ellipsis"
                    :size="16"
                    class="category-leading"
                    aria-hidden="true"
                  />
                  <span :class="{ 'category-placeholder': !selectedCategory }">
                    {{
                      isCategoriesLoading
                        ? 'Memuat...'
                        : selectedCategory?.name ?? 'Pilih kategori'
                    }}
                  </span>
                  <ChevronDown :size="15" aria-hidden="true" />
                </button>

                <ul
                  v-if="isCategoryOpen"
                  id="budget-category-list"
                  ref="categoryList"
                  class="category-options"
                  @mousedown.prevent
                >
                  <li v-for="(category, index) in categories" :key="category.id">
                    <button
                      type="button"
                      :aria-pressed="String(category.id) === String(form.category_id)"
                      @click="selectCategory(category)"
                    >
                      <span :class="`category-dot tone-${index % 5}`">
                        <component
                          :is="categoryIcons[category.icon] ?? Ellipsis"
                          :size="13"
                          aria-hidden="true"
                        />
                      </span>
                      {{ category.name }}
                    </button>
                  </li>
                </ul>
              </div>

              <small
                v-if="!isCategoriesLoading && !categories.length && !categoriesLoadError"
                class="field-error"
              >
                Belum ada kategori pengeluaran yang tersedia.
              </small>

              <small v-if="fieldErrors.category_id" class="field-error">
                {{ fieldErrors.category_id }}
              </small>

              <small
                v-if="categoriesLoadError"
                class="field-error"
              >
                Kategori belum berhasil dimuat. Tutup modal dan coba lagi.
              </small>
            </div>

            <!-- Nominal anggaran -->
            <div class="budget-form-field">
              <label for="budget-amount">Nominal Anggaran</label>

              <div class="budget-amount-input">
                <span>Rp</span>

                <input
                  id="budget-amount"
                  autocomplete="off"
                  :value="formatRupiahInput(form.amount_limit)"
                  type="text"
                  inputmode="numeric"
                  placeholder="10.000.000"
                  :class="{ 'field-invalid': fieldErrors.amount_limit }"
                  :disabled="isSaving"
                  @input="updateAmountField"
                />
              </div>

              <small
                v-if="fieldErrors.amount_limit"
                class="field-error"
              >
                {{ fieldErrors.amount_limit }}
              </small>
            </div>

            <!-- Periode anggaran -->
            <div class="budget-period-grid">
              <div class="budget-form-field">
                <label for="budget-start">Periode Mulai</label>

                <div class="budget-input-wrap">
                  <Calendar :size="15" aria-hidden="true" />
                  <input
                    id="budget-start"
                    :value="form.period_start"
                    type="date"
                    :class="{ 'field-invalid': fieldErrors.period_start }"
                    :disabled="isSaving"
                    @change="updateField('period_start', $event)"
                  />
                </div>

                <small
                  v-if="fieldErrors.period_start"
                  class="field-error"
                >
                  {{ fieldErrors.period_start }}
                </small>
              </div>

              <div class="budget-form-field">
                <label for="budget-end">Periode Selesai</label>

                <div class="budget-input-wrap">
                  <Calendar :size="15" aria-hidden="true" />
                  <input
                    id="budget-end"
                    :value="form.period_end"
                    type="date"
                    :min="form.period_start || undefined"
                    :class="{ 'field-invalid': fieldErrors.period_end }"
                    :disabled="isSaving"
                    @change="updateField('period_end', $event)"
                  />
                </div>

                <small
                  v-if="fieldErrors.period_end"
                  class="field-error"
                >
                  {{ fieldErrors.period_end }}
                </small>
              </div>
            </div>

            <!-- Catatan -->
            <div class="budget-form-field">
              <label for="budget-notes">
                Catatan <span>(Opsional)</span>
              </label>

              <div class="budget-input-wrap">
                <AlignLeft :size="15" aria-hidden="true" />
                <textarea
                  id="budget-notes"
                  :value="form.notes"
                  rows="1"
                  maxlength="1000"
                  placeholder="Tambahkan catatan jika diperlukan..."
                  :disabled="isSaving"
                  @input="updateField('notes', $event)"
                ></textarea>
              </div>
            </div>

            <!-- Tombol formulir -->
            <footer class="budget-form-actions">
              <button
                type="button"
                class="budget-cancel-button"
                :disabled="isSaving"
                @click="emit('close')"
              >
                Batal
              </button>

              <button
                type="submit"
                class="budget-submit-button"
                :disabled="isSaving"
              >
                <Plus v-if="!isEditing && !isSaving" :size="16" aria-hidden="true" />
                {{
                  isSaving
                    ? 'Menyimpan...'
                    : isEditing
                      ? 'Simpan Perubahan'
                      : 'Simpan Anggaran'
                }}
              </button>
            </footer>
          </form>
        </section>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { formatRupiahInput, formatRupiahInputEvent } from '../../utils/moneyInput'

import {
  AlertCircle,
  AlignLeft,
  BookOpen,
  Calendar,
  ChevronDown,
  Coffee,
  Ellipsis,
  FileText,
  Heart,
  LayoutGrid,
  Plus,
  Utensils,
  Wallet,
  X,
} from 'lucide-vue-next'

const props = defineProps({
  showBudgetModal: {
    type: Boolean,
    default: false,
  },
  isEditing: {
    type: Boolean,
    default: false,
  },
  isSaving: {
    type: Boolean,
    default: false,
  },
  formError: {
    type: String,
    default: '',
  },
  fieldErrors: {
    type: Object,
    default: () => ({}),
  },
  form: {
    type: Object,
    required: true,
  },
  categories: {
    type: Array,
    default: () => [],
  },
  isCategoriesLoading: {
    type: Boolean,
    default: false,
  },
  categoriesLoadError: {
    type: [String, Boolean],
    default: false,
  },
})

const emit = defineEmits([
  'close',
  'submit',
  'update-field',
])

function updateField(field, event) {
  emit('update-field', field, event.target.value)
}

function updateAmountField(event) {
  const digits = formatRupiahInputEvent(event)
  emit('update-field', 'amount_limit', digits)
}

/* ---------- Dropdown kategori ---------- */

const scopeOptions = [
  { value: 'overall', label: 'Keseluruhan', icon: Wallet },
  { value: 'category', label: 'Kategori', icon: LayoutGrid },
]

const categoryIcons = {
  utensils: Utensils,
  heart: Heart,
  'book-open': BookOpen,
  coffee: Coffee,
  wallet: Wallet,
  ellipsis: Ellipsis,
}

const isCategoryOpen = ref(false)
const categoryWrap = ref(null)
const categoryToggle = ref(null)
const categoryList = ref(null)

const selectedCategory = computed(() => props.categories.find(
  (category) => String(category.id) === String(props.form.category_id),
))

async function toggleCategory() {
  isCategoryOpen.value = !isCategoryOpen.value

  if (!isCategoryOpen.value) return

  await nextTick()
  categoryList.value?.scrollIntoView({ block: 'nearest' })
}

function selectCategory(category) {
  emit('update-field', 'category_id', String(category.id))
  isCategoryOpen.value = false
  categoryToggle.value?.focus()
}

function closeCategoryOutside(event) {
  if (!categoryWrap.value?.contains(event.target)) isCategoryOpen.value = false
}

function closeCategoryOnBlur(event) {
  const next = event.relatedTarget

  if (next && !categoryWrap.value?.contains(next)) isCategoryOpen.value = false
}

// Escape menutup daftar dulu; modal baru tertutup pada Escape berikutnya.
function closeCategoryWithEscape(event) {
  if (!isCategoryOpen.value) return

  event.stopPropagation()
  isCategoryOpen.value = false
  categoryToggle.value?.focus()
}

watch(() => [props.showBudgetModal, props.form.scope], () => {
  isCategoryOpen.value = false
})
</script>


<style scoped>
.budget-modal-backdrop {
  position: fixed;
  z-index: 100;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  padding:
    max(12px, env(safe-area-inset-top))
    12px
    max(12px, env(safe-area-inset-bottom));
  background: rgb(23 43 48 / 21%);
  overscroll-behavior: contain;
}

/* Modal selalu muat di layar; hanya isi formulir yang digulir. */
.budget-modal {
  display: flex;
  flex-direction: column;
  box-sizing: border-box;
  width: min(100%, 510px);
  max-height: 100%;
  padding: 18px 16px 16px;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 16px 45px rgb(23 45 42 / 16%);
}

.budget-modal-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 12px;
}

.budget-modal-header h2 {
  margin: 0;
  color: #132f2a;
  font-size: 18px;
  font-weight: 700;
}

.budget-modal-header p {
  margin: 4px 0 0;
  color: #6f807a;
  font-size: 12px;
  line-height: 1.5;
}

.budget-modal-close {
  display: grid;
  width: 36px;
  height: 36px;
  flex: 0 0 36px;
  place-items: center;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #8b9aa6;
  cursor: pointer;
}

.budget-modal-close:hover {
  background: #f1f5f4;
}

.budget-form {
  display: grid;
  min-height: 0;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-items: start;
  gap: 10px;
  padding: 3px;
  overflow-y: auto;
  overscroll-behavior: contain;
}

.budget-form > * {
  grid-column: 1 / -1;
}

.budget-form > .field-half {
  grid-column: span 1;
}

.budget-form-field {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 4px;
}

.budget-form-field label {
  color: #24403a;
  font-size: 12px;
  font-weight: 600;
}

.budget-form-field label span {
  color: #7b8a85;
  font-weight: 400;
}

.budget-input-wrap,
.budget-select-wrap {
  position: relative;
  min-width: 0;
}

.budget-input-wrap > svg {
  position: absolute;
  top: 13px;
  left: 12px;
  color: #7b8a85;
  pointer-events: none;
}

.budget-select-wrap > svg {
  position: absolute;
  top: 13px;
  right: 12px;
  color: #6f807a;
  pointer-events: none;
}

/* font 16px di ponsel mencegah iOS memperbesar layar saat fokus. */
.budget-form-field input,
.budget-form-field select,
.budget-form-field textarea,
.category-toggle,
.budget-amount-input {
  box-sizing: border-box;
  width: 100%;
  min-width: 0;
  min-height: 40px;
  border: 1px solid #e1e9e6;
  border-radius: 9px;
  background: #fff;
  color: #2d463e;
  font: inherit;
  font-size: 16px;
}

.budget-form-field input,
.budget-form-field select,
.budget-form-field textarea {
  padding: 9px 12px;
}

.budget-form-field select {
  padding-right: 36px;
  appearance: none;
}

.budget-input-wrap input,
.budget-input-wrap textarea {
  display: block;
  padding-left: 36px;
}

.budget-form-field textarea {
  min-height: 56px;
  resize: vertical;
}

.budget-form-field input:focus,
.budget-form-field select:focus,
.budget-form-field textarea:focus,
.category-toggle:focus-visible,
.budget-amount-input:focus-within {
  border-color: #078b79;
  outline: 2px solid rgb(7 139 121 / 18%);
}

.budget-amount-input {
  display: flex;
  align-items: center;
  padding-left: 12px;
  color: #51665e;
}

.budget-form-field .budget-amount-input input {
  flex: 1;
  min-height: 38px;
  border: 0;
  outline: 0;
}

.category-toggle {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 9px 12px;
  text-align: left;
  cursor: pointer;
}

.category-toggle span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.category-toggle > svg {
  flex: 0 0 auto;
}

.category-toggle > span {
  flex: 1;
}

.scope-switch {
  display: none;
}

.category-placeholder {
  color: #7b8a85;
}

.category-options {
  position: absolute;
  z-index: 2;
  top: calc(100% + 4px);
  right: 0;
  width: max(100%, 200px);
  box-sizing: border-box;
  max-height: 200px;
  margin: 0;
  padding: 4px;
  overflow-y: auto;
  border: 1px solid #e1e9e6;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 10px 24px rgb(23 45 42 / 14%);
  list-style: none;
}

.category-options button {
  display: flex;
  width: 100%;
  min-height: 42px;
  align-items: center;
  gap: 10px;
  padding: 6px 8px;
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: #2d463e;
  font: inherit;
  font-size: 13px;
  text-align: left;
  cursor: pointer;
}

.category-options button:hover,
.category-options button[aria-pressed="true"] {
  background: #eaf8f1;
}

.category-dot {
  display: grid;
  width: 24px;
  height: 24px;
  flex: 0 0 24px;
  place-items: center;
  border-radius: 7px;
}

.tone-0 { background: #e0f7ee; color: #067565; }
.tone-1 { background: #fde8e8; color: #b4233a; }
.tone-2 { background: #fce7f3; color: #a3266a; }
.tone-3 { background: #fff0d9; color: #8a560c; }
.tone-4 { background: #e5efff; color: #2457b3; }

.budget-period-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-items: start;
  gap: 10px;
}

.budget-form-field .field-invalid {
  border-color: #e87979;
}

.field-error {
  color: #c4344a;
  font-size: 11px;
  line-height: 1.4;
}

.budget-form-error {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  padding: 10px;
  border: 1px solid #f3d4d6;
  border-radius: 8px;
  background: #fff5f5;
  color: #bf4553;
  font-size: 12px;
  line-height: 1.5;
}

.budget-form-error svg {
  flex: 0 0 auto;
}

.budget-form-actions {
  display: flex;
  gap: 10px;
  margin-top: 4px;
}

.budget-cancel-button,
.budget-submit-button {
  min-height: 44px;
  flex: 1;
  padding: 8px 18px;
  border: 1px solid #078b79;
  border-radius: 9px;
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}

.budget-cancel-button {
  background: #fff;
  color: #067565;
}

.budget-submit-button {
  background: #078b79;
  color: #fff;
}

.budget-submit-button:hover {
  background: #066e60;
}

.budget-cancel-button:disabled,
.budget-submit-button:disabled {
  cursor: wait;
  opacity: .6;
}

.budget-modal-enter-active,
.budget-modal-leave-active {
  transition: opacity .18s ease;
}

.budget-modal-enter-from,
.budget-modal-leave-to {
  opacity: 0;
}

@media (min-width: 501px) {
  .budget-modal {
    padding: 22px 22px 20px;
  }

  .budget-form-actions {
    justify-content: flex-end;
  }

  .budget-cancel-button,
  .budget-submit-button {
    flex: 0 0 auto;
  }
}

/* Ponsel: ikon tanggal tambahan disembunyikan agar dua kolom muat. */
@media (max-width: 500px) {
  .budget-period-grid .budget-input-wrap > svg {
    display: none;
  }

  .budget-period-grid input {
    padding-right: 6px;
    padding-left: 8px;
  }
}

/* Layar pendek: buang elemen pelengkap agar form muat tanpa digulir. */
@media (max-height: 640px) {
  .budget-modal {
    padding-top: 12px;
    padding-bottom: 12px;
  }

  .budget-modal-header {
    margin-bottom: 6px;
  }

  .budget-modal-header p {
    display: none;
  }

  .budget-form {
    gap: 7px;
  }
}

@media (min-width: 901px) {
  .budget-form-field input,
  .budget-form-field select,
  .budget-form-field textarea,
  .category-toggle,
  .budget-amount-input {
    font-size: 13px;
  }
}

/* ---------- Tampilan ponsel ---------- */
@media (max-width: 500px) {
  .budget-modal {
    padding: 16px 14px;
    border-radius: 18px;
  }

  .budget-form {
    gap: 14px;
  }

  .budget-form > .field-half {
    grid-column: 1 / -1;
  }

  .budget-form-field {
    gap: 6px;
  }

  .budget-form-field input,
  .budget-form-field select,
  .budget-form-field textarea,
  .category-toggle,
  .budget-amount-input {
    min-height: 44px;
    border-radius: 12px;
  }

  .budget-form-field textarea {
    height: 44px;
    resize: none;
  }

  .field-scope > label,
  .scope-select {
    display: none;
  }

  .scope-switch {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    padding: 4px;
    border: 1px solid #e1e9e6;
    border-radius: 999px;
  }

  .scope-switch button {
    display: flex;
    min-height: 40px;
    align-items: center;
    justify-content: center;
    gap: 6px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: #51665e;
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
  }

  .scope-switch button[aria-pressed="true"] {
    background: #078b79;
    color: #fff;
  }

  .budget-amount-input {
    padding-left: 10px;
  }

  .budget-amount-input > span {
    padding: 3px 7px;
    border-radius: 7px;
    background: #eef3f5;
    font-size: 13px;
    font-weight: 600;
  }

  .budget-submit-button,
  .budget-cancel-button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px;
    border-radius: 12px;
    white-space: nowrap;
  }

  .budget-submit-button {
    flex: 1.4;
  }

  .budget-form-field textarea::placeholder {
    font-size: 13px;
  }
}

/* Ponsel tinggi: tanggal satu per baris lengkap dengan ikon. */
@media (max-width: 500px) and (min-height: 760px) {
  .budget-period-grid {
    grid-template-columns: minmax(0, 1fr);
    gap: 14px;
  }

  .budget-period-grid .budget-input-wrap > svg {
    display: block;
  }

  .budget-period-grid input {
    padding-right: 12px;
    padding-left: 36px;
  }
}

/* Ponsel pendek: rapatkan agar tetap muat. */
@media (max-width: 500px) and (max-height: 640px) {
  .budget-modal {
    padding-top: 10px;
    padding-bottom: 10px;
  }

  .budget-form {
    gap: 6px;
  }

  .budget-form-field {
    gap: 2px;
  }

  .budget-form-field input,
  .budget-form-field textarea,
  .category-toggle,
  .budget-amount-input {
    min-height: 40px;
  }

  .budget-form-field textarea {
    height: 40px;
  }

  .budget-amount-input input {
    min-height: 38px;
  }

  .scope-switch {
    padding: 2px;
  }

  .scope-switch button {
    min-height: 34px;
  }

  .budget-form-actions {
    margin-top: 0;
  }

  .budget-cancel-button,
  .budget-submit-button {
    min-height: 40px;
  }
}

/* Ponsel: bottom sheet (menempel di bawah, naik dari bawah). */
@media (max-width: 500px) {
  .budget-modal-backdrop {
    align-items: flex-end;
    padding: max(24px, env(safe-area-inset-top)) 0 0;
  }

  .budget-modal {
    width: 100%;
    padding-bottom: max(14px, env(safe-area-inset-bottom));
    border-radius: 20px 20px 0 0;
  }

  /* Tombol tetap terlihat di dasar sheet saat isi formulir digulir. */
  .budget-form-actions {
    position: sticky;
    z-index: 1;
    bottom: -3px;
    padding: 4px 0 3px;
    background: #fff;
  }

  .budget-modal-enter-active .budget-modal,
  .budget-modal-leave-active .budget-modal {
    transition: transform .18s ease;
  }

  .budget-modal-enter-from .budget-modal,
  .budget-modal-leave-to .budget-modal {
    transform: translateY(100%);
  }
}

/* Ponsel: ukuran huruf dan kontrol lebih ringkas. */
@media (max-width: 500px) {
  .budget-modal-header h2 {
    font-size: 16px;
  }

  .budget-modal-header p,
  .budget-form-field label {
    font-size: 11px;
  }

  .budget-form {
    gap: 10px;
  }

  .budget-form-field input,
  .budget-form-field select,
  .budget-form-field textarea,
  .category-toggle,
  .budget-amount-input {
    min-height: 40px;
    border-radius: 10px;
    font-size: 13px;
  }

  .budget-form-field .budget-amount-input input {
    min-height: 38px;
  }

  .budget-form-field textarea {
    height: 40px;
  }

  .budget-form-field textarea::placeholder {
    font-size: 12px;
  }

  .budget-input-wrap > svg,
  .budget-select-wrap > svg {
    top: 12px;
  }

  .budget-amount-input > span,
  .scope-switch button,
  .budget-cancel-button,
  .budget-submit-button,
  .category-options button {
    font-size: 12px;
  }

  .scope-switch {
    padding: 3px;
  }

  .scope-switch button {
    min-height: 34px;
  }

  .budget-cancel-button,
  .budget-submit-button {
    min-height: 40px;
  }
}

/* Khusus iPhone/iPad: teks isian minimal 16px agar layar tidak membesar saat fokus. */
@supports (-webkit-touch-callout: none) {
  @media (max-width: 900px) {
    .budget-form-field input,
    .budget-form-field select,
    .budget-form-field textarea,
    .budget-form-field .budget-amount-input input {
      font-size: 16px;
    }
  }
}

@media (prefers-reduced-motion: reduce) {
  .budget-modal-enter-active,
  .budget-modal-leave-active,
  .budget-modal-enter-active .budget-modal,
  .budget-modal-leave-active .budget-modal {
    transition: none;
  }
}

/* Ukuran ringkas untuk ponsel. */
@media (max-width: 500px) {
  .budget-modal-header h2 {
    font-size: 16px;
  }

  .budget-modal-header p,
  .budget-form-field label {
    font-size: 11px;
  }

  .budget-form {
    gap: 10px;
  }

  .budget-form-field {
    gap: 4px;
  }

  .budget-form-field input,
  .budget-form-field textarea,
  .category-toggle,
  .budget-amount-input {
    min-height: 40px;
    border-radius: 10px;
    font-size: 13px;
  }

  .budget-form-field textarea {
    height: 40px;
  }

  .budget-form-field textarea::placeholder {
    font-size: 12px;
  }

  .budget-amount-input input {
    min-height: 38px;
  }

  .budget-amount-input > span,
  .scope-switch button,
  .budget-cancel-button,
  .budget-submit-button {
    font-size: 12px;
  }

  .scope-switch {
    padding: 3px;
  }

  .scope-switch button {
    min-height: 34px;
  }

  .budget-cancel-button,
  .budget-submit-button {
    min-height: 40px;
  }
}

/* Khusus iOS: input di bawah 16px membuat layar diperbesar otomatis. */
@supports (-webkit-touch-callout: none) {
  @media (max-width: 500px) {
    .budget-form-field input,
    .budget-form-field textarea {
      font-size: 16px;
    }
  }
}
</style>