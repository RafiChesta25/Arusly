import {
  buildSummaryMetrics,
  formatReportDate,
  formatReportDateTime,
  formatReportMonth,
  formatTrendPeriod,
  reportIntervalLabel,
  reportTypeLabel,
  safeCellText,
  toExcelAmount,
} from './reportExportData'

const GREEN = 'FF0B8B70'
const GREEN_DARK = 'FF076B56'
const TEXT = 'FF23353C'
const MUTED = 'FF7A8991'
const RED = 'FFBE3F4E'
const BORDER = 'FFE2ECE8'
const MONEY_FORMAT = '"Rp" #,##0'

function percentValue(value) {
  if (value === null || value === undefined || !Number.isFinite(Number(value))) {
    return 'Belum ada data pembanding'
  }

  return Number(value) / 100
}

function textLength(value) {
  if (value && typeof value === 'object') return String(value.value ?? '').length
  return String(value ?? '').length
}

function addWorksheet(workbook, {
  name,
  title,
  subtitle,
  headers,
  rows,
  minimumWidths = [],
  moneyColumns = [],
  percentColumns = [],
}) {
  const sheet = workbook.addWorksheet(name, {
    views: [{ state: 'frozen', ySplit: 4 }],
  })

  sheet.mergeCells(1, 1, 1, headers.length)
  const titleCell = sheet.getCell(1, 1)
  titleCell.value = title
  titleCell.font = { bold: true, size: 14, color: { argb: GREEN_DARK } }
  sheet.getRow(1).height = 24

  sheet.mergeCells(2, 1, 2, headers.length)
  const subtitleCell = sheet.getCell(2, 1)
  subtitleCell.value = subtitle
  subtitleCell.font = { size: 9, color: { argb: MUTED } }
  subtitleCell.alignment = { wrapText: true }
  sheet.getRow(2).height = 20

  sheet.addRow([])

  const headerRow = sheet.addRow(headers)
  headerRow.height = 22
  headerRow.eachCell((cell) => {
    cell.font = { bold: true, size: 10, color: { argb: 'FFFFFFFF' } }
    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: GREEN } }
    cell.alignment = { vertical: 'middle', horizontal: 'left' }
    cell.border = {
      bottom: { style: 'thin', color: { argb: GREEN_DARK } },
    }
  })

  const dataRows = rows.map((values) => sheet.addRow(values))
  const lastRow = Math.max(headerRow.number + rows.length, headerRow.number)

  dataRows.forEach((row, rowIndex) => {
    row.eachCell((cell) => {
      cell.font = { size: 10, color: { argb: TEXT } }
      cell.alignment = { vertical: 'middle' }
      cell.border = {
        bottom: { style: 'hair', color: { argb: BORDER } },
      }
    })

    moneyColumns.forEach((column) => {
      row.getCell(column).numFmt = MONEY_FORMAT
      row.getCell(column).alignment = { vertical: 'middle', horizontal: 'right' }
    })

    percentColumns.forEach((column) => {
      const cell = row.getCell(column)

      if (typeof cell.value === 'number') {
        cell.numFmt = '0.00%'
      }

      cell.alignment = { vertical: 'middle', horizontal: 'right' }
    })

    if (rowIndex % 2 === 1) {
      row.eachCell((cell) => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF7FBFA' } }
      })
    }
  })

  if (!rows.length) {
    const emptyRow = sheet.addRow(['Tidak ada data pada periode ini.'])
    sheet.mergeCells(emptyRow.number, 1, emptyRow.number, headers.length)
    emptyRow.getCell(1).font = { size: 10, italic: true, color: { argb: MUTED } }
  }

  sheet.autoFilter = {
    from: { row: headerRow.number, column: 1 },
    to: { row: lastRow, column: headers.length },
  }

  headers.forEach((header, index) => {
    const contentWidth = Math.max(
      String(header).length,
      ...rows.map((row) => textLength(row[index])),
    )
    const minimum = minimumWidths[index] ?? 12
    sheet.getColumn(index + 1).width = Math.min(46, Math.max(minimum, contentWidth + 3))
  })

  return { sheet, firstDataRow: headerRow.number + 1 }
}

export async function createReportExcel(snapshot) {
  const module = await import('exceljs-community')
  const library = module.default ?? module
  const Workbook = library.Workbook ?? library
  const workbook = new Workbook()

  workbook.creator = 'Arusly'
  workbook.created = snapshot.generatedAt
  workbook.modified = snapshot.generatedAt
  workbook.title = 'Laporan Keuangan Arusly'
  workbook.subject = `Laporan ${formatReportDate(snapshot.period.start_date)} - ${formatReportDate(snapshot.period.end_date)}`

  const periodText = `${formatReportDate(snapshot.period.start_date)} - ${formatReportDate(snapshot.period.end_date)}`
  const generatedText = `Dibuat ${formatReportDateTime(snapshot.generatedAt)}`
  const subtitle = `Periode ${periodText} • ${generatedText} • Pengguna ${snapshot.userName}`

  const metrics = buildSummaryMetrics(snapshot.summary)
  const summaryRows = metrics.map((metric) => [
    metric.label,
    metric.isCount ? Number(metric.current) || 0 : toExcelAmount(metric.current),
    metric.isCount ? Number(metric.previous) || 0 : toExcelAmount(metric.previous),
    metric.isCount ? Number(metric.change) || 0 : toExcelAmount(metric.change),
    percentValue(metric.percent),
  ])

  const summary = addWorksheet(workbook, {
    name: 'Ringkasan',
    title: 'Ringkasan Keuangan',
    subtitle,
    headers: ['Metrik', 'Nilai Saat Ini', 'Periode Sebelumnya', 'Perubahan Nominal', 'Perubahan Persentase'],
    rows: summaryRows,
    minimumWidths: [24, 18, 20, 20, 22],
    percentColumns: [5],
  })

  metrics.forEach((metric, index) => {
    const row = summary.sheet.getRow(summary.firstDataRow + index)
    ;[2, 3, 4].forEach((column) => {
      row.getCell(column).numFmt = metric.isCount ? '0' : MONEY_FORMAT
      row.getCell(column).alignment = { vertical: 'middle', horizontal: 'right' }
    })

    if (index === 1) {
      row.getCell(1).font = { size: 10, color: { argb: RED } }
    }
  })

  addWorksheet(workbook, {
    name: 'Tren',
    title: 'Tren Pemasukan dan Pengeluaran',
    subtitle: `${subtitle} • Interval ${reportIntervalLabel(snapshot.interval)}`,
    headers: ['Periode', 'Pemasukan', 'Pengeluaran'],
    rows: snapshot.series.map((item) => [
      formatTrendPeriod(item.period, snapshot.interval),
      toExcelAmount(item.income),
      toExcelAmount(item.expense),
    ]),
    minimumWidths: [20, 18, 18],
    moneyColumns: [2, 3],
  })

  addWorksheet(workbook, {
    name: 'Kategori Pengeluaran',
    title: 'Ringkasan Kategori Pengeluaran',
    subtitle,
    headers: ['Kategori', 'Nominal', 'Jumlah Transaksi', 'Persentase'],
    rows: snapshot.expenseCategories.map((item) => [
      safeCellText(item.name),
      toExcelAmount(item.amount),
      Number(item.transaction_count) || 0,
      percentValue(item.percentage),
    ]),
    minimumWidths: [28, 18, 18, 14],
    moneyColumns: [2],
    percentColumns: [4],
  })

  addWorksheet(workbook, {
    name: 'Bulanan',
    title: 'Laporan Bulanan',
    subtitle,
    headers: ['Periode', 'Pemasukan', 'Pengeluaran', 'Saldo Akhir'],
    rows: snapshot.monthly.map((item) => [
      formatReportMonth(item.period),
      toExcelAmount(item.income),
      toExcelAmount(item.expense),
      toExcelAmount(item.balance),
    ]),
    minimumWidths: [18, 18, 18, 20],
    moneyColumns: [2, 3, 4],
  })

  addWorksheet(workbook, {
    name: 'Kategori',
    title: 'Laporan Kategori',
    subtitle,
    headers: ['Kategori', 'Jenis', 'Nominal', 'Jumlah Transaksi', 'Persentase'],
    rows: snapshot.categories.map((item) => [
      safeCellText(item.name),
      reportTypeLabel(item.type),
      toExcelAmount(item.amount),
      Number(item.transaction_count) || 0,
      percentValue(item.percentage),
    ]),
    minimumWidths: [28, 16, 18, 18, 14],
    moneyColumns: [3],
    percentColumns: [5],
  })

  addWorksheet(workbook, {
    name: 'Tahunan',
    title: 'Laporan Tahunan',
    subtitle,
    headers: ['Tahun', 'Pemasukan', 'Pengeluaran', 'Saldo Akhir'],
    rows: snapshot.yearly.map((item) => [
      Number(item.year) || 0,
      toExcelAmount(item.income),
      toExcelAmount(item.expense),
      toExcelAmount(item.balance),
    ]),
    minimumWidths: [12, 18, 18, 20],
    moneyColumns: [2, 3, 4],
  })

  const buffer = await workbook.xlsx.writeBuffer()

  return new Blob([buffer], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  })
}
