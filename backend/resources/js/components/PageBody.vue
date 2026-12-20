<script setup>
/* The standard inner page container: max width, column, consistent gaps. */
</script>

<template>
    <div class="body"><slot /></div>
</template>

<style scoped>
.body {
    max-width: 1320px;
    margin: 0 auto;
    padding: 20px 16px 48px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}
@media (min-width: 900px) {
    .body { padding: 24px 32px 64px; }
}
</style>
