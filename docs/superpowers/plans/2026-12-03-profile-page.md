# Profile Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Implement the Profile page (`/profile`) with user info display, edit profile (name only), and change password functionality.

**Architecture:** Backend adds two endpoints: PATCH /api/profile for name updates, PUT /api/auth/password for password changes. Frontend creates ProfileView with modular components using existing patterns (BaseModal, ToastMessage, formatters, AppSidebar).

**Tech Stack:** Laravel 13, Vue 3, Sanctum session auth, Argon2id hashing (via User model `password` => `hashed` cast).

**Spec:** User request for Profile page with Informasi Pribadi and Keamanan Akun (Ubah Password only).

## Global Constraints

- Password: min 12, max 128 chars, confirmed, NotCommonPassword rule.
- Email/phone: read-only (no verification mechanism yet).
- No 2FA, no device management, no push notifications.
- User model uses `password` => `hashed` cast (Laravel auto-hashes).
- Keep session alive after password change (no forced logout).
- Cache policy: no-store, private for auth endpoints.
- Use existing BaseModal, ToastMessage, formatters, AppSidebar.

## Review Focus

1. Password change without current password → should reject with 422.
2. New password < 12 chars → should reject.
3. New password != confirm → should reject.
4. Concurrent edit profile + change password requests → no race condition on user model.
5. Expired session during profile load → redirect to login.

---

### Task 1: Backend - Create UpdateProfileRequest and ChangePasswordRequest

**Files:**
- Create: `backend/app/Http/Requests/Auth/UpdateProfileRequest.php`
- Create: `backend/app/Http/Requests/Auth/ChangePasswordRequest.php`

**Interfaces:**
- Consumes: Laravel FormRequest validation patterns from RegisterRequest/LoginRequest
- Produces: Validated data for profile update (name) and password change (current_password, password, password_confirmation)

- [ ] **Step 1: Write failing test for UpdateProfileRequest**
```php
// Test name validation: required, string, max:100
// Test email/phone not in request (read-only)
```

- [ ] **Step 2: Run test to verify it fails**

- [ ] **Step 3: Implement UpdateProfileRequest** with rules for `name` only (required, string, max:100). Email/phone excluded.

- [ ] **Step 4: Implement ChangePasswordRequest** with rules: `current_password` (required, string), `password` (required, string, min:12, max:128, confirmed, NotCommonPassword), `password_confirmation` (required).

- [ ] **Step 5: Run tests to verify validation passes/fails correctly**

- [ ] **Step 6: Commit**

---

### Task 2: Backend - Add updateProfile and changePassword to AuthController

**Files:**
- Modify: `backend/app/Http/Controllers/Api/AuthController.php`

**Interfaces:**
- Consumes: UpdateProfileRequest, ChangePasswordRequest, User model (password hashed cast)
- Produces: JSON responses with updated user payload (no password/hash), proper HTTP codes

- [ ] **Step 1: Write failing tests**
```php
// test_update_profile_name_success
// test_update_profile_email_ignored
// test_change_password_success
// test_change_password_wrong_current_rejected
// test_change_password_new_too_short_rejected
// test_change_password_mismatch_rejected
// test_change_password_hash_not_in_response
// test_endpoints_require_auth
```

- [ ] **Step 2: Run tests to verify they fail**

- [ ] **Step 3: Implement updateProfile method**
- PATCH /api/profile
- Update only `name` from validated request
- Return userPayload (no password)
- Use $request->user() from Sanctum

- [ ] **Step 4: Implement changePassword method**
- PUT /api/auth/password
- Verify current password with Hash::check()
- Update password (User model cast handles hashing)
- Return success message only (no user data needed)
- Keep session alive

- [ ] **Step 5: Run tests to verify all pass**

- [ ] **Step 6: Commit**

---

### Task 3: Backend - Register routes for profile endpoints

**Files:**
- Modify: `backend/routes/api.php`

**Interfaces:**
- Consumes: AuthController methods
- Produces: Routes PATCH /api/profile, PUT /api/auth/password under auth:sanctum

- [ ] **Step 1: Add routes to api.php**
```php
Route::middleware('auth:sanctum')->group(function () {
    Route::patch('/profile', [AuthController::class, 'updateProfile']);
    Route::put('/auth/password', [AuthController::class, 'changePassword']);
});
```

- [ ] **Step 2: Verify routes with `php artisan route:list`**

- [ ] **Step 3: Commit**

---

### Task 4: Frontend - Create API module for profile

**Files:**
- Create: `frontend/src/api/profile.js`

**Interfaces:**
- Consumes: api instance from http.js
- Produces: updateProfile(name), changePassword(current, new, confirm)

- [ ] **Step 1: Create profile.js with two functions**
```js
export async function updateProfile(name) { ... }
export async function changePassword(current, newPass, confirm) { ... }
```

- [ ] **Step 2: Commit**

---

### Task 5: Frontend - Create Profile composable

**Files:**
- Create: `frontend/src/composables/useProfile.js`

**Interfaces:**
- Consumes: profile API, useAuth (for user state), useToast
- Produces: user ref, loading/error states, updateProfile, changePassword methods

- [ ] **Step 1: Create composable with reactive state and methods**
- Load user on mount
- updateProfile calls API, updates local user state, shows toast
- changePassword calls API, shows toast

- [ ] **Step 2: Commit**

---

### Task 6: Frontend - Create Profile components

**Files:**
- Create: `frontend/src/components/profile/ProfileHeader.vue`
- Create: `frontend/src/components/profile/ProfileIdentityCard.vue`
- Create: `frontend/src/components/profile/ProfileInformation.vue`
- Create: `frontend/src/components/profile/ProfileEditModal.vue`
- Create: `frontend/src/components/profile/ProfileSecurity.vue`
- Create: `frontend/src/components/profile/ChangePasswordModal.vue`

**Interfaces:**
- Consumes: useProfile, formatters (getInitials), BaseModal, ToastMessage, lucide-vue-next icons
- Produces: UI components for each section

- [ ] **Step 1: ProfileHeader** - Title "Profil", description, matches Dashboard topbar style
- [ ] **Step 2: ProfileIdentityCard** - Avatar with initials, name, email, verification status, joined date
- [ ] **Step 3: ProfileInformation** - Name, email, phone, join date; "Ubah" button opens edit modal
- [ ] **Step 4: ProfileEditModal** - Name input (editable), email/phone read-only, save/cancel, loading state
- [ ] **Step 5: ProfileSecurity** - "Ubah Password" row (active), "Verifikasi Dua Langkah" and "Kelola Perangkat" disabled with "Segera hadir"
- [ ] **Step 6: ChangePasswordModal** - 3 password fields with show/hide toggle, validation, loading, submit
- [ ] **Step 7: Commit**

---

### Task 7: Frontend - Create ProfileView.vue

**Files:**
- Create: `frontend/src/views/ProfileView.vue`

**Interfaces:**
- Consumes: All profile components, AppSidebar, useProfile, useAuth
- Produces: Complete profile page at /profile

- [ ] **Step 1: Create view with sidebar (activeNav="Profile"), topbar, sections**
- [ ] **Step 2: Wire up modals and state**
- [ ] **Step 3: Commit**

---

### Task 8: Frontend - Add route and update sidebar

**Files:**
- Modify: `frontend/src/router/index.js`
- Modify: `frontend/src/components/layout/AppSidebar.vue`

**Interfaces:**
- Consumes: ProfileView component
- Produces: Route /profile with requiresAuth, sidebar link with User icon

- [ ] **Step 1: Add route to router/index.js**
```js
{
    path: '/profile',
    name: 'profile',
    component: () => import('../views/ProfileView.vue'),
    meta: { requiresAuth: true, title: 'Profil | Arusly' }
}
```

- [ ] **Step 2: Update AppSidebar navItems** - Add route: 'profile' to Profile item
- [ ] **Step 3: Verify navigation works**
- [ ] **Step 4: Commit**

---

### Task 9: Full test run and verification

**Files:**
- Run: Backend tests, Frontend build, Browser testing

**Interfaces:**
- Consumes: All previous tasks
- Produces: Verified working feature

- [ ] **Step 1: Run backend test suite** `php artisan test`
- [ ] **Step 2: Run frontend build** `npm run build`
- [ ] **Step 3: Manual browser test** - Desktop, tablet, mobile
- [ ] **Step 4: Verify all test cases from spec pass**
- [ ] **Step 5: Commit final changes**

---

## Review Focus Tests Mapping

| Review Focus | Task | Test |
|---|---|---|
| Password change without current password | Task 2 | test_change_password_wrong_current_rejected |
| New password < 12 chars | Task 2 | test_change_password_new_too_short_rejected |
| New password != confirm | Task 2 | test_change_password_mismatch_rejected |
| Concurrent requests | Task 2 | (implicit - Laravel handles) |
| Expired session | Task 8 | Route guard redirects to login |