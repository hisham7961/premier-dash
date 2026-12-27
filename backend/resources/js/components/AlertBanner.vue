<script setup>
/* A line that has to be read before the figures around it: its mark says how grave it is, and what can be done stands at its end. */
import UiIcon from './UiIcon.vue';

defineProps({
    tone: { type: String, default: 'warning' }, // info | success | warning | danger
    title: { type: String, default: null },
    body: { type: String, default: null },
});
const MARKS = { info: 'info', success: 'check', warning: 'alert', danger: 'grave' };
</script>

<template>
    <div class="banner" :class="`banner--${tone}`" role="status">
        <UiIcon class="banner__mark" :name="MARKS[tone] ?? 'info'" :size="20" />
        <div class="banner__text">
            <p v-if="title" class="t-label banner__title">{{ title }}</p>
            <p v-if="body" class="t-body-sm banner__body">{{ body }}</p>
            <slot />
        </div>
        <div class="banner__actions"><slot name="actions" /></div>
    </div>
</template>

<style scoped>
.banner {
    display: flex;
    align-items: flex-start;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
    border-radius: var(--corner-inner);
    background: var(--up);
}
.banner__mark { flex: none; color: var(--text-2); }
.banner--success .banner__mark { color: var(--good); }
.banner--warning .banner__mark { color: var(--watch); }
.banner--danger .banner__mark { color: var(--critical); }
.banner__text {
    flex: 1;
    min-width: 0;
}
.banner__title {
    margin: 0;
    color: var(--text);
}
.banner__body {
    margin: var(--space-1) 0 0;
    color: var(--text-2);
}
.banner__actions {
    display: flex;
    flex-wrap: wrap;
    flex-shrink: 0;
    gap: var(--space-2);
}
/* Beside two buttons a phone leaves the sentence one word a line, so there they stand under it. */
@media (max-width: 640px) {
    .banner:has(.banner__actions:not(:empty)) { flex-wrap: wrap; }
    .banner__text { flex-basis: calc(100% - 40px); }
    .banner__actions { flex-shrink: 1; margin-inline-start: var(--space-6); }
    .banner__actions:empty { display: none; }
}
</style>
