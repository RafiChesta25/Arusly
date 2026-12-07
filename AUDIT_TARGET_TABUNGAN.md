# Audit Report: Target Tabungan (Savings Goals) â€” Arusly

**Tanggal Audit:** 2026-12-01
**Scope:** Seluruh file dan folder yang berkaitan dengan fitur Target Tabungan
**Metode:** Pemeriksaan import/export, pemanggilan fungsi, referensi template, registrasi route, endpoint API, relasi model/service, automated tests, dependensi tidak langsung

---

## A. Ringkasan Audit

| Kategori | Jumlah File |
|----------|-------------|
| **A. Wajib dipertahankan** | 21 |
| **B. Digunakan bersama (shared)** | 8 |
| **C. Tidak digunakan (dead code)** | 10 |
| **D. Duplikat (fungsi tumpang tindih)** | 7 |
| **E. Perlu investigasi** | 2 |
| **Total diperiksa** | **48** |

---

## B. Peta Dependensi

```
â”Œâ”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”
â”‚                        FRONTEND (Vue 3)                             â”‚
â”œâ”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”¤
â”‚  SavingsGoalsView.vue (ENTRY POINT)                                 â”‚
â”‚  â”œâ”€â”€ api/savingsGoals.js          â†’ GET /api/savings-goals/manage  â”‚
â”‚  â”‚                                 â†’ POST /api/savings-goals       â”‚
â”‚  â”‚                                 â†’ PUT /api/savings-goals/{id}  â”‚
â”‚  â”‚                                 â†’ DELETE /api/savings-goals/{id}â”‚
â”‚  â”œâ”€â”€ composables/useSavingsActions.js                               â”‚
â”‚  â”‚   â”œâ”€â”€ api/transactions.js        â†’ GET /api/savings-goals       â”‚
â”‚  â”‚   â”‚   (for_action=deposit|withdrawal)                            â”‚
â”‚  â”‚   â”œâ”€â”€ api/transactions.js        â†’ POST /api/transactions      â”‚
â”‚  â”‚   â”‚   (with Idempotency-Key)                                     â”‚
â”‚  â”‚   â”œâ”€â”€ api/dashboard.js           â†’ GET /api/dashboard          â”‚
â”‚  â”‚   â”‚   (for available_balance)                                    â”‚
â”‚  â”‚   â”œâ”€â”€ utils/savingsFormatters.js (idempotency, date, format)    â”‚
â”‚  â”‚   â””â”€â”€ utils/errors.js           (errorMessage)                  â”‚
â”‚  â””â”€â”€ (inline logic: form, dialog, filters, cards, summary)         â”‚
â”‚                                                                     â”‚
â”‚  TransactionsView.vue                                               â”‚
â”‚  â””â”€â”€ api/transactions.js        â†’ GET /api/savings-goals           â”‚
â”‚      (for_action=deposit|withdrawal)                                â”‚
â”‚                                                                     â”‚
â”‚  DashboardView.vue, AnalysisView.vue, BudgetView.vue                â”‚
â”‚  â””â”€â”€ Router link ke 'savings-goals'                                 â”‚
â”œâ”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”¤
â”‚                        BACKEND (Laravel 13)                         â”‚
â”œâ”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”¤
â”‚  Routes (api.php)                                                   â”‚
â”‚  â”œâ”€â”€ GET    /api/savings-goals/manage      â†’ SavingsGoalController@index   â”‚
â”‚  â”œâ”€â”€ POST   /api/savings-goals             â†’ SavingsGoalController@store   â”‚
â”‚  â”œâ”€â”€ PUT    /api/savings-goals/{id}        â†’ SavingsGoalController@update  â”‚
â”‚  â”œâ”€â”€ DELETE /api/savings-goals/{id}        â†’ SavingsGoalController@destroy â”‚
â”‚  â””â”€â”€ GET    /api/savings-goals             â†’ TransactionReferenceController@savingsGoals â”‚
â”‚                                                                     â”‚
â”‚  Controllers                                                        â”‚
â”‚  â”œâ”€â”€ SavingsGoalController      â†’ SavingsGoalService                â”‚
â”‚  â””â”€â”€ TransactionReferenceController (dropdown untuk transaksi)     â”‚
â”‚                                                                     â”‚
â”‚  Services                                                           â”‚
â”‚  â”œâ”€â”€ SavingsGoalService                                                   â”‚
â”‚  â”‚   â”œâ”€â”€ index()      â†’ goalQuery() (aggregated balance)            â”‚
â”‚  â”‚   â”œâ”€â”€ create()     â†’ validates, creates, locks user              â”‚
â”‚  â”‚   â”œâ”€â”€ update()     â†’ validates, updates, prevents archived reactivation â”‚
â”‚  â”‚   â”œâ”€â”€ delete()     â†’ prevents delete if transactions exist       â”‚
â”‚  â”‚   â”œâ”€â”€ present()     â†’ formats response (accumulated, progress)  â”‚
â”‚  â”‚   â””â”€â”€ lockUser()   â†’ per-user mutex (SELECT FOR UPDATE)         â”‚
â”‚  â””â”€â”€ TransactionService                                               â”‚
â”‚      â”œâ”€â”€ createIdempotent() â†’ handles deposit/withdrawal            â”‚
â”‚      â”œâ”€â”€ lockGoal()       â†’ validates status (active/paused/archived)â”‚
â”‚      â”œâ”€â”€ assertBalance()  â†’ validates available balance / goal balanceâ”‚
â”‚      â””â”€â”€ goalBalance()    â†’ reads goal balance                      â”‚
â”‚                                                                     â”‚
â”‚  Models                                                             â”‚
â”‚  â”œâ”€â”€ SavingsGoal (belongsTo User, hasMany Transaction)             â”‚
â”‚  â”œâ”€â”€ Transaction (belongsTo SavingsGoal, User, Category)           â”‚
â”‚  â””â”€â”€ User (hasMany SavingsGoal)                                    â”‚
â”‚                                                                     â”‚
â”‚  Migrations                                                         â”‚
â”‚  â”œâ”€â”€ 2026_11_20_000002_create_savings_goals_table                  â”‚
â”‚  â””â”€â”€ 2026_11_20_000005_add_positive_target_amount_to_savings_goals_table â”‚
â”‚                                                                     â”‚
â”‚  Tests (Feature)                                                    â”‚
â”‚  â”œâ”€â”€ SavingsGoalApiTest.php              (15 test cases)           â”‚
â”‚  â”œâ”€â”€ SavingsGoalTargetAmountTest.php     (6 test cases)            â”‚
â”‚  â”œâ”€â”€ TransactionReferenceApiTest.php     (tests /api/savings-goals)â”‚
â”‚  â”œâ”€â”€ TransactionServiceTest.php          (deposit/withdrawal logic)â”‚
â”‚  â”œâ”€â”€ TransactionConcurrencyTest.php      (concurrent deposit/withdrawal)â”‚
â”‚  â”œâ”€â”€ FinanceModelsTest.php               (relationships)           â”‚
â”‚  â”œâ”€â”€ FinanceOwnershipTest.php            (user isolation)          â”‚
â”‚  â””â”€â”€ Analysis*ApiTest.php                (dashboard savings_goal)  â”‚
â””â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”˜
```

---

## C. Daftar File yang Digunakan (Kategori A: Wajib Dipertahankan)

### Frontend â€” Views & Router
| Path | Fungsi | Referensi |
|------|--------|-----------|
| `frontend/src/views/SavingsGoalsView.vue` | Halaman utama Target Tabungan (entry point) | Router `savings-goals`, dipanggil dari Sidebar, Dashboard, Analysis, Budget, Transactions |
| `frontend/src/router/index.js` | Registrasi route `/savings-goals` | `routes` array, name: `savings-goals` |

### Frontend â€” API Layer
| Path | Fungsi | Referensi |
|------|--------|-----------|
| `frontend/src/api/savingsGoals.js` | API CRUD target tabungan (manage endpoint) | `SavingsGoalsView.vue` (import: `getManagedSavingsGoals`, `createSavingsGoal`, `updateSavingsGoal`, `deleteSavingsGoal`) |
| `frontend/src/api/transactions.js` | API transaksi + dropdown savings goals | `TransactionsView.vue` (`getSavingsGoals`), `useSavingsActions.js` (`createTransaction`, `getSavingsGoals`) |
| `frontend/src/api/http.js` | Axios instance, CSRF, unauthorized handler | Semua API files |
| `frontend/src/api/dashboard.js` | API dashboard (available_balance) | `useSavingsActions.js` (`clearPreloadedDashboard`, `preloadDashboard`) |

### Frontend â€” Composables (Logic Bisnis)
| Path | Fungsi | Referensi |
|------|--------|-----------|
| `frontend/src/composables/useSavingsActions.js` | **Logika inti** setor/tarik tabungan, validasi saldo, idempotency key, retry CSRF | `SavingsGoalsView.vue` (import utama) |
| `frontend/src/composables/useSavingsGoals.js` | State management daftar goals (load, filter, computed totals) | **Tidak dipakai** di `SavingsGoalsView.vue` (logic inline), tapi **siap pakai** untuk refactor |
| `frontend/src/composables/useToast.js` | Toast notification | `SavingsGoalsView.vue`, komponen lain |

### Frontend â€” Utils (Formatter & Helper)
| Path | Fungsi | Referensi |
|------|--------|-----------|
| `frontend/src/utils/savingsFormatters.js` | **Fungsi khusus savings**: `toBigInt`, `formatRupiah`, `formatPercentage`, `formatDeadline`, `deadlineStatus`, `progressWidth`, `hasGoalBalance`, `getJakartaDate`, `createIdempotencyKey`, `statusLabel`, `errorMessage` | `useSavingsActions.js` (import), `SavingsGoalsView.vue` (inline duplicate) |
| `frontend/src/utils/errors.js` | `errorMessage` (shared) | `useSavingsGoals.js`, `useSavingsActions.js`, `useGoalForm.js`, `useGoalActions.js` |
| `frontend/src/utils/validation.js` | `validateGoal` | `useGoalForm.js` (unused composable) |

### Backend â€” Core
| Path | Fungsi | Referensi |
|------|--------|-----------|
| `backend/app/Models/SavingsGoal.php` | Model Eloquent, relasi User & Transaction | `SavingsGoalService`, `TransactionService`, `TransactionReferenceController`, Tests |
| `backend/app/Services/SavingsGoalService.php` | Business logic CRUD goal, aggregated balance query, user mutex | `SavingsGoalController` |
| `backend/app/Http/Controllers/Api/SavingsGoalController.php` | Controller RESTful (index, store, update, destroy) | `routes/api.php` |
| `backend/app/Http/Controllers/Api/TransactionReferenceController.php` | Endpoint `/api/savings-goals` untuk dropdown transaksi (filter by action) | `routes/api.php`, `TransactionsView.vue`, `useSavingsActions.js` |
| `backend/app/Services/TransactionService.php` | **Logika inti backend** deposit/withdrawal, idempotency, balance validation, goal locking | `TransactionController` (createIdempotent), Tests |
| `backend/app/Services/DashboardService.php` | Menyediakan `available_balance` untuk frontend | `DashboardController` â†’ `useSavingsActions.js` |
| `backend/routes/api.php` | Registrasi semua endpoint savings | Semua controller |
| `backend/database/migrations/2026_11_20_000002_create_savings_goals_table.php` | Schema tabel `savings_goals` | Laravel migrate |
| `backend/database/migrations/2026_11_20_000005_add_positive_target_amount_to_savings_goals_table.php` | CHECK constraint `target_amount > 0` (MySQL) / Trigger (SQLite) | Laravel migrate |

### Backend â€” Tests (Validasi Aturan Bisnis)
| Path | Fungsi | Coverage |
|------|--------|----------|
| `backend/tests/Feature/Finance/SavingsGoalApiTest.php` | 15 test: auth, CRUD, status transitions, ownership, delete rules | **Wajib** |
| `backend/tests/Feature/Database/SavingsGoalTargetAmountTest.php` | 6 test: CHECK constraint target_amount > 0 | **Wajib** |
| `backend/tests/Feature/Finance/TransactionReferenceApiTest.php` | Test `/api/savings-goals?for_action=deposit|withdrawal` | **Wajib** |
| `backend/tests/Feature/Finance/TransactionServiceTest.php` | Test deposit/withdrawal, balance validation, concurrency | **Wajib** |
| `backend/tests/Feature/Finance/TransactionConcurrencyTest.php` | Test race condition deposit/withdrawal | **Wajib** |
| `backend/tests/Feature/Finance/FinanceModelsTest.php` | Test relasi model | **Wajib** |
| `backend/tests/Feature/Finance/FinanceOwnershipTest.php` | Test isolasi user | **Wajib** |
| `backend/tests/Feature/Analysis/AnalysisCategoryApiTest.php` | Test analisis (pakai savings goal) | **Wajib** |
| `backend/tests/Feature/Analysis/AnalysisTrendApiTest.php` | Test trend (pakai savings goal) | **Wajib** |

---

## D. Daftar File Tidak Digunakan (Kategori C: Dead Code)

### Frontend â€” Komponen Savings (Tidak Dipakai di View)
| Path | Fungsi | Bukti Tidak Digunakan |
|------|--------|----------------------|
| `frontend/src/components/savings/SavingsSummary.vue` | Komponen ringkasan total target & progress | **Tidak di-import** di `SavingsGoalsView.vue` â€” view memakai inline template (line 667-689) |
| `frontend/src/components/savings/GoalFormModal.vue` | Modal form buat/ubah target | **Tidak di-import** di `SavingsGoalsView.vue` â€” view memakai inline modal (line 830-896) |
| `frontend/src/components/savings/GoalFilters.vue` | Filter tab status (Semua/Aktif/Dijeda/Arsip) | **Tidak di-import** di `SavingsGoalsView.vue` â€” view memakai inline filter (line 691-703) |
| `frontend/src/components/savings/GoalCard.vue` | Kartu target tabungan dengan menu, progress, detail | **Tidak di-import** di `SavingsGoalsView.vue` â€” view memakai inline article (line 724-813) |
| `frontend/src/components/savings/ConfirmDialog.vue` | Dialog konfirmasi arsip/hapus | **Tidak di-import** di `SavingsGoalsView.vue` â€” view memakai inline dialog (line 963-981) |
| `frontend/src/components/savings/AddGoalCard.vue` | Kartu "Tambah Target Baru" | **Tidak di-import** di `SavingsGoalsView.vue` â€” view memakai inline article (line 816-821) |

### Frontend â€” Composables (Duplikat Logic Inline)
| Path | Fungsi | Bukti Tidak Digunakan |
|------|--------|----------------------|
| `frontend/src/composables/useGoalForm.js` | Logic form buat/ubah target (open/close/save) | **Tidak di-import** mana pun. `SavingsGoalsView.vue` punya logic inline `saveGoal`, `openCreateModal`, `openEditModal`, `closeFormModal` (line 340-440) |
| `frontend/src/composables/useGoalActions.js` | Logic archive/delete/change status | **Tidak di-import** mana pun. `SavingsGoalsView.vue` punya logic inline `askArchive`, `askDelete`, `confirmAction`, `changeStatus` (line 442-518) |

### Frontend â€” Utils (Duplikat Fungsi)
| Path | Fungsi | Bukti Tidak Digunakan / Duplikat |
|------|--------|----------------------------------|
| `frontend/src/utils/goal.js` | `statusFilters`, `statusLabel`, `goalIcon` | **Duplikat** dengan inline di `SavingsGoalsView.vue` (line 61-66, 216-222, 206-214). Tidak di-import mana pun. |

---

## E. Daftar File Duplikat (Kategori D: Fungsi Tumpang Tindih)

| Fungsi | File Utama (Implementasi Aktif) | File Duplikat (Tidak Dipakai / Inline) | Catatan |
|--------|----------------------------------|----------------------------------------|---------|
| `toBigInt` | `utils/savingsFormatters.js` (dipakai `useSavingsActions.js`) | `utils/formatters.js` (line 1-7) | `formatters.js` dipakai komponen lain (Budget, dll) â€” **BISA DIPERTAHANKAN** sebagai shared utility |
| `formatRupiah` | `utils/savingsFormatters.js` | `utils/formatters.js` (line 9-15) | Sama â€” **BISA DIPERTAHANKAN** di `formatters.js` untuk shared |
| `formatPercentage` | `utils/savingsFormatters.js` | `utils/formatters.js` (line 17-21) | Sama â€” **BISA DIPERTAHANKAN** di `formatters.js` untuk shared |
| `progressWidth` | `utils/savingsFormatters.js` | `utils/formatters.js` (line 27-29) | `savingsFormatters` pakai `clampPercentage` inline; `formatters` pakai `clampPercentage` terpisah â€” **BISA DIPERTAHANKAN** di `formatters.js` |
| `formatDeadline` | `utils/savingsFormatters.js` | `utils/deadline.js` (line 1-12) | **Duplikat exact**. `deadline.js` dipakai `GoalCard.vue` (unused component). `SavingsGoalsView.vue` pakai inline. |
| `deadlineStatus` | `utils/savingsFormatters.js` | `utils/deadline.js` (line 14-28) | **Duplikat exact**. Sama seperti atas. |
| `timeLeftLabel` | `utils/savingsFormatters.js` (inline di `SavingsGoalsView.vue` line 187-196) | `utils/deadline.js` (line 31-40) | **Duplikat exact**. `deadline.js` tidak dipakai. |
| `statusLabel` | `utils/savingsFormatters.js` | `utils/goal.js` (line 10-16) | **Duplikat exact**. `goal.js` tidak dipakai. |
| `goalIcon` | `utils/goal.js` (line 18-26) | `SavingsGoalsView.vue` inline (line 206-214) | `goal.js` tidak dipakai; view pakai inline. |
| `statusFilters` | `utils/goal.js` (line 3-8) | `SavingsGoalsView.vue` inline (line 61-66) | `goal.js` tidak dipakai; view pakai inline. |
| `errorMessage` | `utils/errors.js` (shared) | `utils/savingsFormatters.js` (line 106-124) | **Duplikat exact**. `savingsFormatters` export ulang. `useSavingsActions.js` import dari `savingsFormatters`. |

**Analisis Duplikat:**
- `utils/formatters.js` â†’ **Shared utility** untuk Budget, Dashboard, dll. **Dipertahankan**.
- `utils/deadline.js` â†’ **Dead code**. Hanya dipakai `GoalCard.vue` (unused). **Bisa dihapus**.
- `utils/goal.js` â†’ **Dead code**. Tidak dipakai mana pun. **Bisa dihapus**.
- `utils/savingsFormatters.js` â†’ **Khusus savings**, dipakai `useSavingsActions.js`. **Dipertahankan** tapi harus dedup dengan `formatters.js` & `errors.js`.
- `utils/errors.js` â†’ **Shared error handler**. Dipakai `useSavingsGoals.js`, `useGoalForm.js`, `useGoalActions.js`. **Dipertahankan**.

---

## F. Daftar File Berisiko Dihapus (Kategori E: Perlu Investigasi)

| Path | Risiko | Dependensi Tidak Jelas |
|------|--------|------------------------|
| `frontend/src/composables/useSavingsGoals.js` | **RENDAH** â€” Logic state management goals (load, filter, computed) **siap pakai** untuk refactor `SavingsGoalsView.vue`. Saat ini view pakai inline. Jika dihapus, **tidak ada yang rusak** karena tidak dipakai. Tapi **sayang dibuang** karena desain composable bersih. | Tidak ada import. Bisa jadi kandidat refactor masa depan. |
| `frontend/src/utils/validation.js` (validateGoal) | **RENDAH** â€” Dipakai `useGoalForm.js` (unused composable). Jika `useGoalForm.js` dihapus, file ini jadi unused. | Cek apakah dipakai fitur lain (Budget, Transactions). Grep: tidak ditemukan. |

---

## G. Rekomendasi Pembersihan (Teknis Bisa Dihapus, TAPI JANGAN DIHAPUS SEBELUM DISETUJUI)

### Prioritas 1: Hapus Komponen Vue yang Benar-Benar Dead (6 file)
```
frontend/src/components/savings/SavingsSummary.vue
frontend/src/components/savings/GoalFormModal.vue
frontend/src/components/savings/GoalFilters.vue
frontend/src/components/savings/GoalCard.vue
frontend/src/components/savings/ConfirmDialog.vue
frontend/src/components/savings/AddGoalCard.vue
```
**Alasan:** Tidak di-import di manapun. `SavingsGoalsView.vue` memakai inline template untuk semuanya. CSS scoped di view sudah lengkap.

### Prioritas 2: Hapus Composables Unused (2 file)
```
frontend/src/composables/useGoalForm.js
frontend/src/composables/useGoalActions.js
```
**Alasan:** Duplikat logic inline di `SavingsGoalsView.vue`. Tidak di-import mana pun.

### Prioritas 3: Hapus Utils Dead Code (2 file)
```
frontend/src/utils/goal.js
frontend/src/utils/deadline.js
```
**Alasan:** Tidak di-import. Fungsi duplikat dengan inline `SavingsGoalsView.vue` dan `savingsFormatters.js`.

### Prioritas 4: Dedup `savingsFormatters.js` dengan `formatters.js` & `errors.js`
**Tidak hapus file**, tapi refactor:
- Pindahkan `toBigInt`, `formatRupiah`, `formatPercentage`, `clampPercentage`, `progressWidth` ke `formatters.js` (shared) â†’ update import di `useSavingsActions.js`
- Hapus `errorMessage` dari `savingsFormatters.js` â†’ import dari `utils/errors.js`
- `getJakartaDate`, `createIdempotencyKey`, `hasGoalBalance` tetap di `savingsFormatters.js` (khusus savings)

### Prioritas 5: Evaluasi `useSavaysGoals.js`
**Opsi A:** Hapus (tidak dipakai)
**Opsi B:** Refactor `SavingsGoalsView.vue` untuk pakai composable ini (bersihkan view, pisahkan logic)
**Rekomendasi:** Opsi B â€” composable sudah matang, view terlalu besar (1149 baris).

---

## H. Kesimpulan

### Status Keseluruhan: **BUTUH PERAPIAN (Cleanup Needed)**

**Yang Sudah Baik:**
- âœ… Backend: Arsitektur bersih (Controller â†’ Service â†’ Model), locking benar, validasi ketat, test komprehensif
- âœ… API Contract: Dua endpoint terpisah dengan jelas (`/manage` untuk halaman, `/savings-goals` untuk dropdown transaksi)
- âœ… Business Rules: Terjaga di backend (status archived, balance validation, ownership, idempotency)
- âœ… Frontend Core Logic: `useSavingsActions.js` solid, handle idempotency, CSRF retry, balance validation

**Yang Perlu Diperbaiki:**
- âŒ **6 komponen Vue dead code** di `components/savings/` â€” duplikat inline di view
- âŒ **2 composables dead code** (`useGoalForm`, `useGoalActions`) â€” duplikat inline
- âŒ **2 utils dead code** (`goal.js`, `deadline.js`) â€” duplikat inline & savingsFormatters
- âŒ **Duplikat fungsi formatter** antar `savingsFormatters.js`, `formatters.js`, `deadline.js`, `errors.js`
- âŒ `SavingsGoalsView.vue` terlalu besar (1149 lines) â€” logic seharusnya di composables

**Rekomendasi Utama:**
1. **Hapus 10 file dead code** (Prioritas 1-3) â€” aman, tidak ada referensi
2. **Dedup formatter** (Prioritas 4) â€” kurangi maintenance burden
3. **Refactor `SavingsGoalsView.vue`** pakai `useSavingsGoals.js` + `useSavingsActions.js` (Prioritas 5) â€” pecah view jadi <300 lines

**Backend:** Sudah bersih, tidak perlu diubah. Test coverage sudah bagus untuk aturan bisnis Target Tabungan.

---

**Catatan:** Audit ini **hanya identifikasi**. Tidak ada file dihapus atau diubah. Silakan review dan setujui sebelum tindakan pembersihan.
