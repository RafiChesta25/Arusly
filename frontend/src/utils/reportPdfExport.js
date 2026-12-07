import { formatRupiah } from './formatters'
import {
  buildSummaryMetrics,
  formatReportChangePercent,
  formatReportDate,
  formatReportDateTime,
  formatReportMonth,
  formatReportPercent,
  formatTrendPeriod,
  reportIntervalLabel,
  reportTypeLabel,
  safeText,
} from './reportExportData'

const MARGIN = 14
const GREEN = [11, 139, 112]
const DARK = [20, 33, 39]
const MUTED = [122, 137, 145]
const RED = [190, 63, 78]
const LINE = [228, 236, 233]

function money(value) {
  return formatRupiah(value)
}

function count(value) {
  return String(Number(value) || 0)
}

function metricValue(metric, value) {
  return metric.isCount ? count(value) : money(value)
}

function bodyOrEmpty(rows, columnCount) {
  if (rows.length) return rows

  return [[{
    content: 'Tidak ada data pada periode ini.',
    colSpan: columnCount,
    styles: { textColor: MUTED, fontStyle: 'italic' },
  }]]
}

function tableOptions(startY, head, body, extra = {}) {
  return {
    startY,
    head: [head],
    body,
    theme: 'grid',
    margin: { left: MARGIN, right: MARGIN, top: 18, bottom: 18 },
    styles: {
      font: 'helvetica',
      fontSize: 8,
      cellPadding: 2.2,
      textColor: DARK,
      lineColor: LINE,
      lineWidth: 0.1,
      overflow: 'linebreak',
    },
    headStyles: {
      fillColor: GREEN,
      textColor: [255, 255, 255],
      fontStyle: 'bold',
      fontSize: 8.2,
    },
    alternateRowStyles: { fillColor: [247, 251, 250] },
    ...extra,
  }
}

function sectionTitle(doc, y, title) {
  const pageHeight = doc.internal.pageSize.getHeight()

  if (y > pageHeight - 48) {
    doc.addPage()
    y = 20
  }

  doc.setFont('helvetica', 'bold')
  doc.setFontSize(10.5)
  doc.setTextColor(...DARK)
  doc.text(title, MARGIN, y)

  return y + 3
}

export async function createReportPdf(snapshot) {
  const { jsPDF } = await import('jspdf')
  const { default: autoTable } = await import('jspdf-autotable')

  const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' })
  const pageWidth = doc.internal.pageSize.getWidth()
  const pageHeight = doc.internal.pageSize.getHeight()

  doc.setProperties({
    title: 'Laporan Keuangan Arusly',
    subject: `Laporan ${formatReportDate(snapshot.period.start_date)} - ${formatReportDate(snapshot.period.end_date)}`,
    author: 'Arusly',
    creator: 'Arusly',
  })

  doc.setFillColor(...GREEN)
  doc.rect(0, 0, pageWidth, 30, 'F')
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(15)
  doc.setTextColor(255, 255, 255)
  doc.text('LAPORAN KEUANGAN ARUSLY', MARGIN, 14)
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(8.5)
  doc.text(
    `Periode ${formatReportDate(snapshot.period.start_date)} - ${formatReportDate(snapshot.period.end_date)}`,
    MARGIN,
    21,
  )
  doc.text(`Dibuat ${formatReportDateTime(snapshot.generatedAt)}`, pageWidth - MARGIN, 14, { align: 'right' })
  doc.text(`Pengguna: ${safeText(snapshot.userName)}`, pageWidth - MARGIN, 21, { align: 'right' })

  let y = 38
  doc.setFontSize(8)
  doc.setTextColor(...MUTED)
  doc.text(
    `Pembanding: ${formatReportDate(snapshot.comparisonPeriod.start_date)} - ${formatReportDate(snapshot.comparisonPeriod.end_date)}`,
    MARGIN,
    y,
  )

  // 1. Ringkasan keuangan
  y = sectionTitle(doc, y + 7, '1. Ringkasan Keuangan')
  const summaryRows = buildSummaryMetrics(snapshot.summary).map((metric) => [
    metric.label,
    metricValue(metric, metric.current),
    metricValue(metric, metric.previous),
    metricValue(metric, metric.change),
    formatReportChangePercent(metric.percent),
  ])

  autoTable(doc, tableOptions(y, ['Metrik', 'Periode Ini', 'Periode Sebelumnya', 'Perubahan', 'Perubahan (%)'], summaryRows, {
    columnStyles: {
      0: { fontStyle: 'bold' },
      1: { halign: 'right' },
      2: { halign: 'right' },
      3: { halign: 'right' },
      4: { halign: 'right' },
    },
    didParseCell: (data) => {
      if (data.section === 'body' && data.row.index === 1) {
        data.cell.styles.textColor = RED
      }
    },
  }))
  y = doc.lastAutoTable.finalY + 2

  // 2. Tren pemasukan dan pengeluaran
  y = sectionTitle(doc, y + 6, `2. Tren Pemasukan dan Pengeluaran (${reportIntervalLabel(snapshot.interval)})`)
  const trendRows = snapshot.series.map((item) => [
    formatTrendPeriod(item.period, snapshot.interval),
    money(item.income),
    money(item.expense),
  ])

  autoTable(doc, tableOptions(y, ['Periode', 'Pemasukan', 'Pengeluaran'], bodyOrEmpty(trendRows, 3), {
    columnStyles: {
      1: { halign: 'right', textColor: [0, 144, 111] },
      2: { halign: 'right', textColor: RED },
    },
  }))
  y = doc.lastAutoTable.finalY + 2

  // 3. Ringkasan kategori pengeluaran
  y = sectionTitle(doc, y + 6, '3. Ringkasan Kategori Pengeluaran')
  const expenseRows = snapshot.expenseCategories.map((item) => [
    safeText(item.name),
    money(item.amount),
    count(item.transaction_count),
    formatReportPercent(item.percentage),
  ])

  autoTable(doc, tableOptions(y, ['Kategori', 'Nominal', 'Transaksi', 'Persentase'], bodyOrEmpty(expenseRows, 4), {
    columnStyles: {
      1: { halign: 'right' },
      2: { halign: 'right' },
      3: { halign: 'right' },
    },
  }))
  y = doc.lastAutoTable.finalY + 2

  // 4. Laporan bulanan
  y = sectionTitle(doc, y + 6, '4. Laporan Bulanan')
  const monthlyRows = snapshot.monthly.map((item) => [
    formatReportMonth(item.period),
    money(item.income),
    money(item.expense),
    money(item.balance),
  ])

  autoTable(doc, tableOptions(y, ['Periode', 'Pemasukan', 'Pengeluaran', 'Saldo Akhir'], bodyOrEmpty(monthlyRows, 4), {
    columnStyles: {
      1: { halign: 'right' },
      2: { halign: 'right', textColor: RED },
      3: { halign: 'right' },
    },
  }))
  y = doc.lastAutoTable.finalY + 2

  // 5. Laporan kategori
  y = sectionTitle(doc, y + 6, '5. Laporan Kategori')
  const categoryRows = snapshot.categories.map((item) => [
    safeText(item.name),
    reportTypeLabel(item.type),
    money(item.amount),
    count(item.transaction_count),
    formatReportPercent(item.percentage),
  ])

  autoTable(doc, tableOptions(y, ['Kategori', 'Jenis', 'Nominal', 'Transaksi', 'Persentase'], bodyOrEmpty(categoryRows, 5), {
    columnStyles: {
      2: { halign: 'right' },
      3: { halign: 'right' },
      4: { halign: 'right' },
    },
    didParseCell: (data) => {
      if (data.section === 'body' && data.column.index === 1) {
        data.cell.styles.textColor = data.cell.raw === 'Pengeluaran' ? RED : [0, 144, 111]
      }
    },
  }))
  y = doc.lastAutoTable.finalY + 2

  // 6. Laporan tahunan
  y = sectionTitle(doc, y + 6, '6. Laporan Tahunan')
  const yearlyRows = snapshot.yearly.map((item) => [
    String(item.year),
    money(item.income),
    money(item.expense),
    money(item.balance),
  ])

  autoTable(doc, tableOptions(y, ['Tahun', 'Pemasukan', 'Pengeluaran', 'Saldo Akhir'], bodyOrEmpty(yearlyRows, 4), {
    columnStyles: {
      1: { halign: 'right' },
      2: { halign: 'right', textColor: RED },
      3: { halign: 'right' },
    },
  }))

  const totalPages = doc.getNumberOfPages()

  for (let page = 1; page <= totalPages; page += 1) {
    doc.setPage(page)
    doc.setDrawColor(...LINE)
    doc.setLineWidth(0.2)
    doc.line(MARGIN, pageHeight - 12, pageWidth - MARGIN, pageHeight - 12)
    doc.setFont('helvetica', 'normal')
    doc.setFontSize(7.5)
    doc.setTextColor(...MUTED)
    doc.text('Arusly - Laporan Keuangan', MARGIN, pageHeight - 7)
    doc.text(`Halaman ${page} dari ${totalPages}`, pageWidth - MARGIN, pageHeight - 7, { align: 'right' })
  }

  return doc.output('blob')
}
