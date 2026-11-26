# Arusly Dashboard — Frontend Prototype

Dashboard pencatatan keuangan yang dibuat menggunakan Vue 3, Vite, Tailwind CSS 4, Chart.js, dan Lucide Vue.

## 1. Persyaratan

- Node.js `^22.18.0` atau `>=24.12.0` (Node.js 24.21 cocok)
- npm

## 2. Menjalankan project

Buka terminal di folder `arusly-dashboard`, lalu jalankan:

```bash
npm install
npm run dev
```

Buka alamat lokal yang ditampilkan Vite, biasanya `http://localhost:5173`.

Untuk membuat build produksi:

```bash
npm run build
```

Hasil build akan berada di folder `dist/`.

## 3. Struktur folder

```text
arusly-dashboard/
├── index.html
├── package.json
├── vite.config.js
├── README.md
└── src/
    ├── App.vue
    ├── main.js
    └── style.css
```

## 4. Fitur prototype

- Layout dashboard dengan sidebar responsif.
- Kartu ringkasan saldo, pemasukan, pengeluaran, dan tabungan.
- Grafik pemasukan/pengeluaran dengan pilihan periode 7 hari, 30 hari, dan 1 tahun.
- Diagram donat kategori pengeluaran.
- Tabel transaksi dengan pencarian.
- Kartu target tabungan dan insight harian.
- Navigasi dan notifikasi interaktif sederhana.

## 5. Catatan integrasi backend

Data pada prototype ini masih berada di `src/App.vue` sebagai data contoh. Belum ada autentikasi, penyimpanan permanen, ataupun koneksi API.

Untuk aplikasi operasional, backend Laravel perlu menyediakan endpoint terautentikasi untuk ringkasan dashboard, transaksi, kategori, anggaran, target tabungan, serta laporan. Gunakan validasi request, authorization/policy, dan transaksi database untuk operasi pencatatan keuangan. Jangan mengandalkan data dari frontend sebagai sumber kebenaran saldo.
