<script setup>
import SavingsIcon from '@iconify-vue/hugeicons/savings'
import SavingsJar20Icon from '@iconify-vue/energy-icons/savings-jar-20'
import ProgressRing from '../common/ProgressRing.vue'
import { formatRupiah, progressWidth } from '../../utils/savingsFormatters'

defineProps({
  totalAccumulated: { type: [String, Number, BigInt], default: 0 },
  totalTarget: { type: [String, Number, BigInt], default: 0 },
  totalProgress: { type: Number, default: 0 },
  activeGoalCount: { type: Number, default: 0 },
  goalCount: { type: Number, default: 0 },
  isLoading: Boolean,
})
</script>

<template>
  <section class="sg-summary" aria-label="Ringkasan target tabungan">
    <div class="sg-summary-total">
      <span class="sg-summary-icon">
        <SavingsIcon
          class="goal-icon"
          height="1em"
          style="color: #069c86"
        />
      </span>
      <div>
        <small>Total Target Tabungan</small>
        <strong>{{ isLoading && goalCount === 0 ? '—' : formatRupiah(totalAccumulated) }}</strong>
        <small>{{ activeGoalCount }} target aktif dari {{ goalCount }} target</small>
      </div>
    </div>

    <div class="sg-summary-progress">
      <ProgressRing :value="totalProgress" :label="`${totalProgress}%`" large />
      <div class="sg-grow">
        <small>Total Progres</small>
        <p><b>{{ formatRupiah(totalAccumulated) }}</b> / {{ formatRupiah(totalTarget) }}</p>
        <div class="sg-track"><span :style="{ width: progressWidth(totalProgress) }"></span></div>
      </div>
    </div>

     <div class="sg-jar" aria-hidden="true">
        <SavingsJar20Icon
          width="46"
          height="46"
          style="color: #069c86"
        />
      </div>
  </section>
</template>

<style scoped>
.sg-summary { display: flex; align-items: center; gap: 24px; margin-bottom: 18px; padding: 18px; border: 1px solid #cfeade; border-radius: 12px; background: var(--soft); }
.sg-summary small { display: block; color: var(--muted); font-size: 11px; }
.sg-summary strong { display: block; margin: 2px 0; font-size: 19px; overflow-wrap: anywhere; }
.sg-summary-total, .sg-summary-progress { flex: 1; min-width: 0; display: flex; align-items: center; gap: 12px; }
.sg-summary-progress { padding-left: 24px; border-left: 1px solid #cfe5dc; }
.sg-summary-progress p { margin: 3px 0 8px; color: var(--muted); font-size: 12px; overflow-wrap: anywhere; }
.sg-summary-progress b { color: #17252f; }
.sg-summary-icon { width: 40px; height: 40px; flex: 0 0 auto; display: grid; place-items: center; border-radius: 12px; background: #cdeedf; color: var(--green); }
.sg-jar {
  width: 46px;
  height: 46px;
  flex: 0 0 auto;
  display: grid;
  place-items: center;
  color: var(--green);
}
.sg-track { height: 5px; overflow: hidden; border-radius: 5px; background: #d7e9e2; }
.sg-track span { display: block; height: 100%; border-radius: inherit; background: var(--green); }

@media (max-width: 640px) {
  .sg-jar { display: none; }
  .sg-summary { flex-direction: column; align-items: stretch; gap: 14px; }
  .sg-summary-progress { padding: 14px 0 0; border-left: 0; border-top: 1px solid #cfe5dc; }
}
</style>
