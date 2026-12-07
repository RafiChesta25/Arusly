<script setup>
import { clampPercentage } from '../../utils/formatters'

defineProps({
  value: { type: [Number, String], default: 0 },
  label: { type: String, required: true },
  large: Boolean,
})
</script>

<template>
  <div class="sg-ring" :class="{ large }" :style="{ '--value': clampPercentage(value) }">
    <span>{{ label }}</span>
  </div>
</template>

<style scoped>
.sg-ring { width: 36px; height: 36px; flex: 0 0 auto; display: grid; place-items: center; border-radius: 50%; background: conic-gradient(var(--green) calc(var(--value) * 1%), #dcebe6 0); }
.sg-ring span { width: 28px; height: 28px; display: grid; place-items: center; border-radius: 50%; background: #fff; font-size: 9px; font-weight: 700; }
.sg-ring.large { width: 48px; height: 48px; }
.sg-ring.large span { width: 38px; height: 38px; background: var(--soft); font-size: 11px; }
</style>
