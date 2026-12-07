<script setup>
import { computed } from 'vue'

import { formatPercentage, formatRupiah } from '../../utils/formatters'

const props = defineProps({
  activeTab: { type: String, default: 'monthly' },
  monthlyRows: { type: Array, default: () => [] },
  categoryRows: { type: Array, default: () => [] },
  categoryTotals: { type: Object, default: () => ({ income: '0', expense: '0' }) },
  yearlyRows: { type: Array, default: () => [] },
})

defineEmits(['update:activeTab'])

const tabs = [
  { value: 'monthly', label: 'Laporan Bulanan' },
  { value: 'categories', label: 'Laporan Kategori' },
  { value: 'yearly', label: 'Laporan Tahunan' },
]

const monthFormatter = new Intl.DateTimeFormat('id-ID', {
  month: 'long',
  year: 'numeric',
})

const countFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 0,
})

const incomeTotal = computed(() => formatRupiah(props.categoryTotals?.income ?? 0))
const expenseTotal = computed(() => formatRupiah(props.categoryTotals?.expense ?? 0))

function formatMonth(period) {
  if (!period) return '—'

  const [year, month] = period.split('-').map(Number)
  const date = new Date(year, month - 1, 1)

  return Number.isNaN(date.getTime()) ? period : monthFormatter.format(date)
}

function typeLabel(type) {
  return type === 'income' ? 'Pemasukan' : 'Pengeluaran'
}

function isNegative(value) {
  return Number(value) < 0
}
</script>

<template>
  <section class="report-panel report-table-panel">
    <div class="report-table-header">
      <div class="report-tabs" role="tablist" aria-label="Jenis laporan">
        <button
          v-for="tab in tabs"
          :key="tab.value"
          type="button"
          role="tab"
          :aria-selected="activeTab === tab.value"
          :class="{ 'report-tab-active': activeTab === tab.value }"
          @click="$emit('update:activeTab', tab.value)"
        >
          {{ tab.label }}
        </button>
      </div>
    </div>

    <div v-if="activeTab === 'monthly'" class="report-table-body">
      <div class="report-table-meta">
        <span>Enam bulan terakhir</span>
        <span>Saldo dihitung kumulatif oleh backend</span>
      </div>

      <table class="report-table">
        <thead>
          <tr>
            <th scope="col">Periode</th>
            <th scope="col" class="is-number">Pemasukan</th>
            <th scope="col" class="is-number">Pengeluaran</th>
            <th scope="col" class="is-number">Saldo Akhir</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in monthlyRows" :key="row.period">
            <td data-label="Periode" class="is-period">{{ formatMonth(row.period) }}</td>
            <td data-label="Pemasukan" class="is-number is-income">{{ formatRupiah(row.income) }}</td>
            <td data-label="Pengeluaran" class="is-number is-expense">{{ formatRupiah(row.expense) }}</td>
            <td
              data-label="Saldo Akhir"
              class="is-number is-balance"
              :class="{ 'is-negative': isNegative(row.balance) }"
            >
              {{ formatRupiah(row.balance) }}
            </td>
          </tr>

          <tr v-if="monthlyRows.length === 0">
            <td colspan="4" class="report-empty">Belum ada data bulanan.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-else-if="activeTab === 'categories'" class="report-table-body">
      <div class="report-table-meta report-category-totals">
        <span>Pemasukan <strong class="is-income">{{ incomeTotal }}</strong></span>
        <span>Pengeluaran <strong class="is-expense">{{ expenseTotal }}</strong></span>
      </div>

      <table class="report-table">
        <thead>
          <tr>
            <th scope="col">Kategori</th>
            <th scope="col">Jenis</th>
            <th scope="col" class="is-number">Nominal</th>
            <th scope="col" class="is-number">Jumlah Transaksi</th>
            <th scope="col" class="is-number">Persentase</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in categoryRows" :key="`${row.type}-${row.category_id ?? row.name}`">
            <td data-label="Kategori" class="report-category-cell">{{ row.name }}</td>
            <td data-label="Jenis">
              <span class="report-type-badge" :class="`report-type-${row.type}`">
                {{ typeLabel(row.type) }}
              </span>
            </td>
            <td data-label="Nominal" class="is-number" :class="row.type === 'income' ? 'is-income' : 'is-expense'">
              {{ formatRupiah(row.amount) }}
            </td>
            <td data-label="Jumlah Transaksi" class="is-number">
              {{ countFormatter.format(Number(row.transaction_count) || 0) }}
            </td>
            <td data-label="Persentase" class="is-number">
              {{ formatPercentage(row.percentage) }}%
            </td>
          </tr>

          <tr v-if="categoryRows.length === 0">
            <td colspan="5" class="report-empty">Belum ada transaksi kategori pada periode ini.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-else class="report-table-body">
      <div class="report-table-meta">
        <span>Lima tahun terakhir</span>
        <span>Saldo dihitung kumulatif oleh backend</span>
      </div>

      <table class="report-table">
        <thead>
          <tr>
            <th scope="col">Tahun</th>
            <th scope="col" class="is-number">Pemasukan</th>
            <th scope="col" class="is-number">Pengeluaran</th>
            <th scope="col" class="is-number">Saldo Akhir</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in yearlyRows" :key="row.year">
            <td data-label="Tahun" class="is-period">{{ row.year }}</td>
            <td data-label="Pemasukan" class="is-number is-income">{{ formatRupiah(row.income) }}</td>
            <td data-label="Pengeluaran" class="is-number is-expense">{{ formatRupiah(row.expense) }}</td>
            <td
              data-label="Saldo Akhir"
              class="is-number is-balance"
              :class="{ 'is-negative': isNegative(row.balance) }"
            >
              {{ formatRupiah(row.balance) }}
            </td>
          </tr>

          <tr v-if="yearlyRows.length === 0">
            <td colspan="4" class="report-empty">Belum ada data tahunan.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<style scoped>
.report-panel {
  min-width: 0;
  border: 1px solid #e6ecee;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 1px 2px rgba(15, 40, 40, .015);
}

.report-table-panel {
  overflow: hidden;
}

.report-table-header {
  padding: 14px 16px 0;
}

.report-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 3px;
  padding: 3px;
  border-radius: 11px;
  background: #f0f5f3;
}

.report-tabs button {
  min-height: 32px;
  padding: 0 11px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #647482;
  font-size: 11px;
  font-weight: 600;
  white-space: nowrap;
}

.report-tabs button.report-tab-active {
  background: #fff;
  color: #007d62;
  box-shadow: 0 1px 3px rgba(16, 58, 48, .08);
  font-weight: 700;
}

.report-table-body {
  padding: 12px 16px 8px;
}

.report-table-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  margin-bottom: 8px;
  color: #8a98a3;
  font-size: 10px;
}

.report-category-totals {
  justify-content: flex-start;
  gap: 16px;
}

.report-category-totals strong {
  font-weight: 700;
}

.report-table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
}

.report-table th {
  padding: 0 8px 9px;
  color: #91a0ae;
  font-size: 10px;
  font-weight: 500;
  white-space: nowrap;
}

.report-table td {
  padding: 10px 8px;
  border-top: 1px solid #f0f3f4;
  color: #506173;
  font-size: 11px;
  vertical-align: middle;
}

.report-table th:first-child,
.report-table td:first-child {
  padding-left: 0;
}

.report-table th:last-child,
.report-table td:last-child {
  padding-right: 0;
}

.report-table .is-number {
  text-align: right;
  white-space: nowrap;
}

.report-table .is-period {
  color: #35475c;
  font-weight: 600;
  white-space: nowrap;
}

.report-table .is-income {
  color: #009c77;
  font-weight: 600;
}

.report-table .is-expense {
  color: #e84e66;
  font-weight: 600;
}

.report-table .is-balance {
  color: #243447;
  font-weight: 700;
}

.report-table .is-balance.is-negative {
  color: #e84e66;
}

.report-category-cell {
  color: #35475c;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.report-type-badge {
  display: inline-block;
  padding: 3px 7px;
  border-radius: 8px;
  font-size: 9px;
  white-space: nowrap;
}

.report-type-income {
  color: #008a6e;
  background: #e7f8f1;
}

.report-type-expense {
  color: #df4b64;
  background: #fff0f2;
}

.report-empty {
  height: 90px;
  color: #8a99a4 !important;
  text-align: center !important;
}

@media (max-width: 640px) {
  .report-table-header {
    padding: 12px 12px 0;
  }

  .report-tabs button {
    flex: 1;
    padding: 0 7px;
    font-size: 10px;
  }

  .report-table-body {
    padding: 10px 12px 6px;
  }

  .report-table-meta {
    align-items: flex-start;
    flex-direction: column;
    gap: 3px;
    margin-bottom: 4px;
  }

  .report-category-totals {
    gap: 4px;
  }

  .report-table thead {
    display: none;
  }

  .report-table,
  .report-table tbody,
  .report-table tr,
  .report-table td {
    display: block;
    width: 100%;
  }

  .report-table tr {
    padding: 9px 0;
    border-top: 1px solid #eef3f2;
  }

  .report-table tr:first-child {
    border-top: 0;
  }

  .report-table td {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 3px 0;
    border: 0;
    text-align: right;
    font-size: 11px;
    white-space: normal;
  }

  .report-table td::before {
    content: attr(data-label);
    flex: 0 0 auto;
    color: #8a98a3;
    font-weight: 500;
    text-align: left;
  }

  .report-table td.is-number,
  .report-table td.is-period {
    text-align: right;
    white-space: normal;
  }

  .report-table td.report-category-cell {
    justify-content: flex-end;
    padding-bottom: 5px;
    font-size: 12px;
  }

  .report-table td.report-empty {
    display: block;
    height: auto;
    padding: 22px 0;
    text-align: center !important;
  }

  .report-table td.report-empty::before {
    display: none;
  }
}
</style>
