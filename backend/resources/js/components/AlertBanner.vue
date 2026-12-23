<script setup>
/* The amber "needs attention" banner from the reference material, with a circular badge. */
defineProps({
    tone: { type: String, default: 'warning' }, // info | success | warning | danger
    title: { type: String, default: null },
    body: { type: String, default: null },
    icon: { type: String, default: '!' },
});
</script>

<template>
    <div class="banner" :class="`banner--${tone}`" role="status">
        <span class="banner__badge" aria-hidden="true">{{ icon }}</span>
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
    gap: 12px;
    padding: 12px 16px;
    border-radius: var(--radius-md);
    border: 1px solid transparent;
}
.banner--info { background: var(--info-tint); border-color: color-mix(in srgb, var(--info) 24%, transparent); }
.banner--success { background: var(--positive-tint); border-color: color-mix(in srgb, var(--positive) 24%, transparent); }
.banner--warning { background: var(--warning-tint); border-color: color-mix(in srgb, var(--warning) 28%, transparent); }
.banner--danger { background: var(--danger-tint); border-color: color-mix(in srgb, var(--danger) 28%, transparent); }
.banner__badge {
    flex-shrink: 0;
    width: 28px;
    height: 28px;
    border-radius: 999px;
    display: grid;
    place-items: center;
    font-weight: 700;
    font-size: 14px;
}
/* Dark ink on the fill, not white. White measured 2.77, 2.54, 2.15 and 3.76 on these four,
   so the marker that says "these numbers are demonstration data" or "this data is stale" was
   the hardest thing to see on a banner whose whole job is to be noticed. `--ink-on-fill` is
   4.71:1 on the weakest of the four and 8.26:1 on the warning fill. */
.banner--info .banner__badge { background: var(--info); color: var(--ink-on-fill); }
.banner--success .banner__badge { background: var(--positive); color: var(--ink-on-fill); }
.banner--warning .banner__badge { background: var(--warning); color: var(--ink-on-fill); }
.banner--danger .banner__badge { background: var(--danger); color: var(--ink-on-fill); }
.banner__text {
    flex: 1;
    min-width: 0;
}
.banner__title {
    margin: 0;
    color: var(--text);
}
.banner__body {
    margin: 2px 0 0;
    color: var(--text-muted);
}
.banner__actions {
    display: flex;
    flex-wrap: wrap;
    flex-shrink: 0;
    gap: 6px 8px;
}
/* Beside two buttons a phone leaves the sentence one word a line, so there they stand under it. */
@media (max-width: 640px) {
    .banner:has(.banner__actions:not(:empty)) { flex-wrap: wrap; }
    .banner__text { flex-basis: calc(100% - 40px); }
    .banner__actions { flex-shrink: 1; margin-inline-start: 40px; }
    .banner__actions:empty { display: none; }
}
</style>
