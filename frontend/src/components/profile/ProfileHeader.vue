<script setup>
defineProps({
  user: { type: Object, default: null },
})
</script>

<template>
  <header class="profile-header">
    <h1>Profil</h1>
    <p>Kelola informasi akun dan pengaturan Anda di Arusly.</p>
  </header>
</template>

<style scoped>
.profile-header {
  margin-bottom: 8px;
}

.profile-header h1 {
  font-size: 24px;
  font-weight: 700;
  color: #0d2220;
  margin: 0 0 4px;
}

.profile-header p {
  font-size: 14px;
  color: #64748b;
  margin: 0;
}
</style>