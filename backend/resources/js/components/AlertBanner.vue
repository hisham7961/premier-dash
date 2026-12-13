<script setup>
/* The amber "needs attention" banner from the reference material, with a circular badge. */
defineProps({
    tone: { type: String, default: 'warning' }, // info | success | warning | danger
    title: { type: String, required: true },
    body: { type: String, default: null },
    icon: { type: String, default: '!' },
});
</script>

<template>
    <div class="banner" :class="`banner--${tone}`" role="status">
        <span class="banner__badge" aria-hidden="true">{{ icon }}</span>
        <div class="banner__text">
            <p class="t-label banner__title">{{ title }}</p>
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
.banner--info .banner__badge { background: var(--info); color: #fff; }
.banner--success .banner__badge { background: var(--positive); color: #fff; }
.banner--warning .banner__badge { background: var(--warning); color: #fff; }
.banner--danger .banner__badge { background: var(--danger); color: #fff; }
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
    flex-shrink: 0;
}
</style>
