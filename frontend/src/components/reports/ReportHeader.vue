<template>
  <header class="reports-header">
    <div class="rh-copy">
      <h1>Laporan</h1>
      <p>Lihat ringkasan dan detail laporan keuanganmu dalam periode tertentu.</p>
    </div>

    <div class="rh-actions">
      <slot name="actions" />
    </div>
  </header>
</template>

<style scoped>
.reports-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 18px;
}

.rh-copy {
  min-width: 0;
}

.rh-copy h1 {
  margin: 0 0 4px;
  color: #111f24;
  font: 700 22px 'Plus Jakarta Sans', sans-serif;
  letter-spacing: -.5px;
}

.rh-copy p {
  margin: 0;
  color: #7d8991;
  font-size: 12px;
  line-height: 1.5;
}

.rh-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
}

@media (max-width: 900px) {
  .reports-header {
    align-items: flex-start;
    flex-direction: column;
  }

  .rh-actions {
    width: 100%;
    justify-content: flex-start;
  }
}

@media (max-width: 640px) {
  .rh-actions {
    flex-direction: column;
    align-items: stretch;
  }
}
</style>
