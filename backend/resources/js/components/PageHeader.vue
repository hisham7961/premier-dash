<script setup>
/* Title, the date pill and whatever the page wants beside it. */
import DateRangePill from './DateRangePill.vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    showRange: { type: Boolean, default: false },
});
defineEmits(['open-filters']);
</script>

<template>
    <header class="head">
        <div class="head__text">
            <h1 class="t-h1 head__title">{{ title }}</h1>
            <p v-if="subtitle" class="t-body-sm head__subtitle">{{ subtitle }}</p>
        </div>
        <div class="head__side">
            <slot name="actions" />
            <DateRangePill v-if="showRange" @open="$emit('open-filters')" />
        </div>
    </header>
</template>

<style scoped>
.head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}
.head__title { margin: 0; }
.head__subtitle { margin: 4px 0 0; color: var(--text-muted); }
.head__side {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
</style>
