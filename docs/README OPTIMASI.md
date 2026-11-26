Arusly — Parallel Dashboard Prefetch
File yang diganti
1. frontend/src/router/index.js
2. frontend/src/api/dashboard.js
DashboardView.vue, template, CSS, sidebar, Chart.js configuration, backend, database, Sanctum, dan session tidak diubah.
Cara memasang
1. Backup dua file lama.
2. Salin folder frontend dari paket ini ke root proyek Arusly dan izinkan penggantian dua file yang sama.
3. Dari folder frontend, jalankan npm run build.
4. Jalankan aplikasi dan buka DevTools → Network → Fetch/XHR.
5. Refresh Dashboard. Request /api/auth/me dan /api/dashboard?chart_period=7d seharusnya mulai hampir bersamaan.
Mekanisme
- Saat route Dashboard dibuka, router memulai preloadDashboard('7d') dan GET /api/auth/me secara paralel.
- DashboardView.vue yang sudah memanggil loadDashboard('7d') mengambil promise prefetch yang sama, sehingga tidak membuat request Dashboard kedua.
- Jika pemeriksaan autentikasi gagal, entri prefetch dibersihkan.
- Endpoint /api/dashboard tetap harus melewati auth:sanctum. Tidak ada pengurangan pemeriksaan keamanan di backend.
- Saat pengguna mengganti periode grafik, loadDashboard('30d') atau loadDashboard('1y') tetap mengirim request baru seperti sebelumnya.
Paket ini hanya mengubah dua file frontend di atas. Tidak menjalankan migrasi atau mengubah data database.