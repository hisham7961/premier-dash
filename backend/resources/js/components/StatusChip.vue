<script setup>
/*
 * A tinted status chip. The chip always prints the status word — colour is never the only
 * channel, so a chip still reads correctly in monochrome or to a colour-blind reader.
 */
/** More characters than fit on one line of a phone. Such a label may take a second line. */
const LONG = 36;

defineProps({
    tone: { type: String, default: 'neutral' }, // positive | warning | danger | info | neutral | brand
    label: { type: String, required: true },
    dot: { type: Boolean, default: false },
});
</script>

<template>
    <span class="chip" :class="[`chip--${tone}`, { 'chip--long': label.length > LONG }]">
        <span v-if="dot" class="chip__dot" aria-hidden="true" />
        {{ label }}
    </span>
</template>

<style scoped>
.chip {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    padding: var(--space-1) var(--space-2);
    border-radius: var(--corner-pill);
    font-size: var(--type-0);
    line-height: var(--leading-head);
    font-weight: 500;
    white-space: nowrap;
}
.chip--long { white-space: normal; border-radius: var(--corner-inner); }
.chip__dot {
    width: 6px;
    height: 6px;
    border-radius: var(--corner-pill);
    background: currentColor;
}
.chip--positive { background: var(--positive-tint); color: var(--positive-text); }
.chip--warning { background: var(--warning-tint); color: var(--warning-text); }
.chip--danger { background: var(--danger-tint); color: var(--danger-text); }
.chip--info { background: var(--info-tint); color: var(--info-text); }
/* `--neutral-text`, not `--neutral`: the latter is the fill value, and printed as ink it
   measured 4.34:1 on its own tint in the light theme and 3.01:1 in the dark one, where it
   was never redefined. All five chip states now follow the one rule. */
.chip--neutral { background: var(--neutral-tint); color: var(--neutral-text); }
.chip--brand { background: var(--brand-50); color: var(--brand-ink); }
</style>
