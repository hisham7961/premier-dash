<script setup>
/*
 * A state in a word. The usual one is plain text: a colour and a shape are for what wants somebody. The word always says
 * it, so that it reads the same without colour.
 */
import UiIcon from './UiIcon.vue';

/** More characters than fit on one line of a phone. Such a label may take a second line. */
const LONG = 36;
const MARKS = { positive: 'done', warning: 'watch', danger: 'alert' };

defineProps({
    tone: { type: String, default: 'neutral' }, // positive | warning | danger | info | neutral | brand
    label: { type: String, required: true },
    /** A shape of its own, in the place of the one of its tone. */
    icon: { type: String, default: null },
    /** It stands for something going on now. */
    dot: { type: Boolean, default: false },
});
</script>

<template>
    <span class="chip" :class="[`chip--${tone}`, { 'chip--long': label.length > LONG }]">
        <span v-if="dot" class="chip__dot" aria-hidden="true" />
        <UiIcon v-else-if="icon ?? MARKS[tone]" :name="icon ?? MARKS[tone]" :size="14" class="chip__mark" />
        {{ label }}
    </span>
</template>

<style scoped>
.chip {
    inline-size: fit-content;
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    font-size: var(--type-1);
    line-height: var(--leading-head);
    white-space: nowrap;
}
.chip--long { white-space: normal; }
.chip__mark { flex: none; }
.chip__dot { flex: none; width: 7px; height: 7px; border-radius: var(--corner-pill); background: currentColor; box-shadow: 0 0 0 3px color-mix(in srgb, currentColor 24%, transparent); margin-inline: var(--space-1); }
/* What wants somebody lies on a breath of its hue; the usual state has no ground and no colour. */
.chip--warning,
.chip--danger { padding: var(--space-1) var(--space-3) var(--space-1) var(--space-2); border-radius: var(--corner-pill); font-weight: var(--weight-word); }
html[dir='rtl'] :is(.chip--warning, .chip--danger) { padding: var(--space-1) var(--space-2) var(--space-1) var(--space-3); }
.chip--positive { color: var(--good); }
/* Both a step nearer to the words of the theme than the hue itself, so that they are read on the darkest ground a chip lies on. */
.chip--warning { color: color-mix(in srgb, var(--watch) 86%, var(--text)); background: color-mix(in srgb, var(--watch) 13%, transparent); }
.chip--danger { color: color-mix(in srgb, var(--critical) 76%, var(--text)); background: color-mix(in srgb, var(--critical) 13%, transparent); }
.chip--neutral { color: var(--text-2); }
.chip--info,
.chip--brand { color: var(--text); }
/* In a list what is well is the usual state, row after row. */
td .chip--positive,
li .chip--positive { color: var(--text-2); }
td .chip--positive .chip__mark,
li .chip--positive .chip__mark { display: none; }
</style>
