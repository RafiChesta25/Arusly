<script setup>
import { computed } from 'vue'
import {
  ArrowDownLeft,
  ArrowDownRight,
  ArrowUpRight,
  Minus,
  ReceiptText,
  Wallet,
} from 'lucide-vue-next'

import { formatPercentage, formatRupiah } from '../../utils/formatters'

const props = defineProps({
  summary: { type: Object, default: null },
})

const numberFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 0,
})

const cards = computed(() => {
  const data = props.summary

  return [
    {
      key: 'income',
      label: 'Total Pemasukan',
      icon: ArrowDownLeft,
      tone: 'mint',
      value: data ? formatRupiah(data.total_income?.amount) : '—',
      comparison: data?.total_income,
    },
    {
      key: 'expense',
      label: 'Total Pengeluaran',
      icon: ArrowUpRight,
      tone: 'rose',
      value: data ? formatRupiah(data.total_expense?.amount) : '—',
      comparison: data?.total_expense,
    },
    {
      key: 'balance',
      label: 'Saldo Akhir',
      icon: Wallet,
      tone: 'mint',
      value: data ? formatRupiah(data.ending_balance?.amount) : '—',
      comparison: data?.ending_balance,
    },
    {
      key: 'count',
      label: 'Jumlah Transaksi',
      icon: ReceiptText,
      tone: 'blue',
      value: data ? numberFormatter.format(Number(data.transaction_count?.count) || 0) : '—',
      comparison: data?.transaction_count,
      neutralTrend: true,
    },
  ]
})

function trendDirection(card) {
  const trend = card.comparison?.trend

  if (trend === 'increased') return 'up'
  if (trend === 'decreased') return 'down'

  return 'neutral'
}

function trendTone(card) {
  if (!card.comparison || card.comparison.change_percent == null) return 'neutral'
  if (card.neutralTrend) return 'neutral'

  const direction = trendDirection(card)

  if (direction === 'neutral') return 'neutral'

  // Pengeluaran naik bukan hal baik; arah warna dibalik.
  const isGood = card.key === 'expense'
    ? direction === 'down'
    : direction === 'up'

  return isGood ? 'up' : 'down'
}

function trendIcon(card) {
  const direction = trendDirection(card)

  if (direction === 'up') return ArrowUpRight
  if (direction === 'down') return ArrowDownRight

  return Minus
}

function comparisonText(card) {
  const comparison = card.comparison

  if (!comparison) return 'Memuat data...'
  if (comparison.change_percent == null) return 'Belum ada data pembanding'

  return `${formatPercentage(Math.abs(Number(comparison.change_percent)))}% dari periode sebelumnya`
}
</script>

<template>
  <section class="reports-summary" aria-label="Ringkasan laporan">
    <article
      v-for="card in cards"
      :key="card.key"
      class="reports-summary-card"
    >
      <div class="rsc-top">
        <span class="rsc-icon" :class="`rsc-tone-${card.tone}`">
          <component :is="card.icon" :size="17" />
        </span>
        <span class="rsc-label">{{ card.label }}</span>
      </div>

      <p class="rsc-value">{{ card.value }}</p>

      <p class="rsc-comparison" :class="`rsc-trend-${trendTone(card)}`">
        <component
          :is="trendIcon(card)"
          v-if="card.comparison?.change_percent != null"
          :size="12"
          aria-hidden="true"
        />
        <span>{{ comparisonText(card) }}</span>
      </p>
    </article>
  </section>
</template>

<style scoped>
.reports-summary {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}

.reports-summary-card {
  min-width: 0;
  padding: 14px;
  border: 1px solid #e6ecee;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 1px 2px rgba(15, 40, 40, .015);
}

.rsc-top {
  display: flex;
  align-items: center;
  gap: 9px;
  margin-bottom: 8px;
}

.rsc-icon {
  width: 30px;
  height: 30px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  border-radius: 8px;
}

.rsc-tone-mint {
  color: #009d79;
  background: #e2f5ed;
}

.rsc-tone-rose {
  color: #ff5772;
  background: #fff0f2;
}

.rsc-tone-blue {
  color: #438ee8;
  background: #edf5ff;
}

.rsc-label {
  min-width: 0;
  color: #35475c;
  font-size: 11px;
  line-height: 1.3;
}

.rsc-value {
  margin: 0;
  color: #111d2f;
  font-size: 19px;
  font-weight: 700;
  line-height: 1.3;
  letter-spacing: -.35px;
  overflow-wrap: anywhere;
}

.rsc-comparison {
  min-height: 15px;
  margin: 5px 0 0;
  display: flex;
  align-items: center;
  gap: 3px;
  color: #95a2ac;
  font-size: 10px;
  line-height: 1.35;
}

.rsc-trend-up {
  color: #009c77;
}

.rsc-trend-down {
  color: #e84e66;
}

.rsc-trend-neutral {
  color: #95a2ac;
}

@media (max-width: 1000px) {
  .reports-summary {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 520px) {
  .reports-summary {
    grid-template-columns: minmax(0, 1fr);
    gap: 9px;
  }

  .reports-summary-card {
    padding: 12px;
  }

  .rsc-value {
    font-size: 18px;
  }
}
</style>
