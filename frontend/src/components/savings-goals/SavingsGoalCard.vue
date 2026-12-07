<script setup>
import { ref } from 'vue'
import {
  Archive, ArrowLeftRight, ArrowRight, CalendarDays, MoreHorizontal, Pause,
  Pencil, Play, Plus, Trash2,
} from 'lucide-vue-next'
import ProgressRing from '../common/ProgressRing.vue'
import { resolveSavingsGoalIcon } from '../../utils/savingsIcons'
import {
  deadlineStatus,
  formatDeadline,
  formatPercentage,
  formatRupiah,
  hasGoalBalance,
  progressWidth,
  statusLabel,
  timeLeftLabel,
} from '../../utils/savingsFormatters'

defineProps({
  goal: { type: Object, required: true },
  menuOpen: Boolean,
  mutating: Boolean,
})
const emit = defineEmits([
  'toggle-menu',
  'edit',
  'change-status',
  'archive',
  'delete',
  'deposit',
  'withdraw',
])

const detailOpen = ref(false)
</script>

<template>
  <article class="sg-card">
    <div class="sg-card-top">
      <span class="sg-card-icon"><component :is="resolveSavingsGoalIcon(goal.icon, goal.name)" :size="19" /></span>
      <div class="sg-grow">
        <h3>{{ goal.name }}</h3>
        <p><b>{{ formatRupiah(goal.accumulated_amount) }}</b> / {{ formatRupiah(goal.target_amount) }}</p>
      </div>
      <button
        type="button"
        class="sg-more"
        :aria-label="`Menu ${goal.name}`"
        :aria-expanded="menuOpen"
        @click.stop="emit('toggle-menu')"
      >
        <MoreHorizontal :size="18" />
      </button>

      <div v-if="menuOpen" class="sg-menu" @click.stop>
        <button type="button" :disabled="mutating" @click="emit('edit')">
          <Pencil :size="14" /> Ubah
        </button>
        <button v-if="goal.status === 'active'" type="button" :disabled="mutating" @click="emit('change-status', 'paused')">
          <Pause :size="14" /> Jeda
        </button>
        <button v-else-if="goal.status === 'paused'" type="button" :disabled="mutating" @click="emit('change-status', 'active')">
          <Play :size="14" /> Aktifkan
        </button>
        <button v-if="goal.status !== 'archived'" type="button" :disabled="mutating" @click="emit('archive')">
          <Archive :size="14" /> Arsip
        </button>
        <button
          type="button"
          class="danger"
          :disabled="Number(goal.transaction_count) > 0 || mutating"
          :title="Number(goal.transaction_count) > 0 ? 'Target yang sudah memiliki transaksi tidak dapat dihapus.' : 'Hapus target'"
          @click="emit('delete')"
        >
          <Trash2 :size="14" /> Hapus
        </button>
      </div>
    </div>

    <span class="sg-pill" :class="`status-${goal.status}`">{{ statusLabel(goal.status) }}</span>

    <div class="sg-card-progress">
      <ProgressRing
        :value="goal.progress_percentage"
        :label="`${Math.floor(Number(goal.progress_percentage) || 0)}%`"
      />
      <div class="sg-grow">
        <div class="sg-track"><span :style="{ width: progressWidth(goal.progress_percentage) }"></span></div>
        <small :class="{ overdue: deadlineStatus(goal.deadline) === 'Tenggat terlewat' }">{{ timeLeftLabel(goal.deadline) }}</small>
      </div>
    </div>

    <div v-if="goal.status !== 'archived'" class="sg-saving-actions">
      <button
        v-if="goal.status === 'active'"
        type="button"
        class="sg-saving-button sg-saving-deposit"
        :disabled="mutating"
        @click="emit('deposit')"
      >
        <Plus :size="14" /> Setor
      </button>
      <button
        v-if="['active', 'paused'].includes(goal.status) && hasGoalBalance(goal)"
        type="button"
        class="sg-saving-button sg-saving-withdrawal"
        :disabled="mutating"
        @click="emit('withdraw')"
      >
        <ArrowLeftRight :size="14" /> Tarik
      </button>
    </div>

    <button
      type="button"
      class="sg-detail-button"
      :aria-expanded="detailOpen"
      @click="detailOpen = !detailOpen"
    >
      {{ detailOpen ? 'Tutup Detail' : 'Lihat Detail' }}
      <ArrowRight :size="14" />
    </button>

    <ul v-if="detailOpen" class="sg-detail">
      <li><CalendarDays :size="13" /> {{ formatDeadline(goal.deadline) }}</li>
      <li>Progres: {{ formatPercentage(goal.progress_percentage) }}%</li>
      <li>{{ goal.transaction_count }} transaksi</li>
    </ul>
  </article>
</template>

<style scoped>
.sg-card { min-width: 0; padding: 16px; border: 1px solid var(--line); border-radius: 12px; background: #fff; }
.sg-card-top { position: relative; display: flex; align-items: flex-start; gap: 8px; }
.sg-card-icon { width: 32px; height: 32px; flex: 0 0 auto; display: grid; place-items: center; border-radius: 50%; background: var(--soft); color: var(--green); }
.sg-card h3 { overflow: hidden; font-size: 13px; text-overflow: ellipsis; white-space: nowrap; }
.sg-card-top p { color: var(--muted); font-size: 11px; overflow-wrap: anywhere; }
.sg-card-top b { color: #17252f; }
.sg-more { flex: 0 0 auto; padding: 0 2px; border: 0; background: none; color: var(--muted); }
.sg-menu { position: absolute; z-index: 5; top: 24px; right: 0; width: 130px; padding: 5px; display: flex; flex-direction: column; border: 1px solid var(--line); border-radius: 10px; background: #fff; box-shadow: 0 8px 20px rgba(0, 0, 0, .1); }
.sg-menu button { min-height: 34px; display: flex; align-items: center; gap: 8px; padding: 0 8px; border: 0; border-radius: 6px; background: none; font-size: 12px; }
.sg-menu button:hover:not(:disabled) { background: var(--soft); }
.sg-menu button.danger { color: #d14a5b; }
.sg-pill { display: block; width: fit-content; margin: 6px 0 10px auto; padding: 3px 9px; border-radius: 12px; font-size: 10px; font-weight: 700; }
.status-active { background: var(--soft); color: var(--green); }
.status-paused { background: #fff3da; color: #946510; }
.status-archived { background: #eef0f2; color: #66737f; }
.sg-card-progress { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; }
.sg-card-progress small { display: block; margin-top: 7px; color: var(--muted); font-size: 11px; }
.sg-card-progress small.overdue { color: #d14a5b; }
.sg-track { height: 5px; overflow: hidden; border-radius: 5px; background: #d7e9e2; }
.sg-track span { display: block; height: 100%; border-radius: inherit; background: var(--green); }
.sg-detail-button { width: 100%; min-height: 34px; display: flex; align-items: center; justify-content: center; gap: 6px; border: 0; border-radius: 8px; background: #eef8f4; color: var(--green); font-size: 11px; font-weight: 700; }
.sg-detail { padding: 10px 0 0; list-style: none; color: var(--muted); font-size: 11px; line-height: 2; }
.sg-detail li { display: flex; align-items: center; gap: 6px; }

/* Aksi setor dan tarik: tambahan kecil tanpa mengubah gaya kartu asli. */
.sg-saving-actions { display: flex; gap: 8px; margin: -6px 0 12px; }
.sg-saving-button { min-height: 32px; flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 0 9px; border: 1px solid var(--line); border-radius: 8px; font-size: 11px; font-weight: 700; }
.sg-saving-deposit { border-color: #b8e2d1; background: #eaf7f1; color: var(--green); }
.sg-saving-withdrawal { background: #fff; color: #536171; }

@media (max-width: 640px) {
  .sg-more { padding: 6px; }
  .sg-detail-button { min-height: 40px; }
}
</style>
