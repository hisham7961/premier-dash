<script setup>
/*
 * The dark gradient hero that bleeds into the light content sheet below it. The sheet
 * overlaps by 24px, which is what gives the composition its depth without a drop shadow.
 */
</script>

<template>
    <div class="hero">
        <div class="hero__inner">
            <slot />
        </div>
    </div>
</template>

<style scoped>
.hero {
    background: var(--hero);
    color: var(--text-on-brand);
    padding: 20px 20px 48px;
}
.hero__inner {
    max-width: 1320px;
    margin: 0 auto;
}
@media (min-width: 900px) {
    .hero {
        padding: 28px 32px 52px;
        border-radius: var(--radius-xl);
    }
}
</style>
