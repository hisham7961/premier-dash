<script setup>
/*
 * Period-over-period change. Carries the arrow AND the sign AND the words, so direction is
 * never conveyed by colour alone.
 */
import { computed } from 'vue';
import EstimateMark from './EstimateMark.vue';
import { formatPercent, formatPoints, directionGlyph, decimalSign } from '../lib/money.js';
import { changeChannel, changeTone } from '../lib/metric.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    percent: { type: Object, default: null },
    /**
     * The same movement in percentage points, for a figure that is itself a percentage.
     *
     * The server fills exactly one of the two and this badge prints whichever arrived. Callers
     * that pass no `points` behave exactly as they did: the percentage is the only channel.
     */
    points: { type: Object, default: null },
    /** 'up' | 'down' | 'flat', where the payload carries it beside the percentage. */
    direction: { type: String, default: null },
    /**
     * Whether the movement is good news, as the server read it off the metric registry.
     *
     * Prefer this over `inverted`: the registry declares `higher_is_better` for every metric it
     * holds, and a client-side list of the inverted ones is a second register that drifts.
     *
     * Declared without a type deliberately. Vue casts an absent `Boolean` prop to `false`, and
     * `false` here does not mean "not stated", it means "this is bad news" — every call site that
     * passes no verdict would have had its badge turned red.
     */
    favourable: { default: null },
    /** For figures where a rise is bad, and no definition is to hand to say so. */
    inverted: { type: Boolean, default: false },
    /** Nobody said which way is better: the movement is told and not judged. */
    unjudged: { type: Boolean, default: false },
    /** The movement of `percent` in words, where it is counted in another unit: an amount, or a number of things. */
    said: { type: String, default: null },
    onDark: { type: Boolean, default: false },
    showLabel: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const channel = computed(() => changeChannel({ percent: props.percent, points: props.points }));
const available = computed(() => channel.value !== null);
const tone = computed(() => changeTone(channel.value?.metric, {
    inverted: props.inverted,
    direction: props.direction,
    favourable: props.favourable,
    unjudged: props.unjudged,
}));
/*
 * Both producers now state the direction beside the percentage, the dashboard headline
 * included — it used to hide it inside the metric's own meta, where it vanished entirely
 * whenever the percentage was withheld. The meta is still read as a fallback, and failing both
 * the sign of the figure itself decides: a badge that printed a flat dash over a −19% fall, as
 * this one once did, is worse than no badge.
 */
const glyph = computed(() => {
    const stated = props.direction ?? channel.value?.metric?.meta?.direction;
    if (stated) return directionGlyph(stated);
    const sign = decimalSign(channel.value?.metric?.value);
    return directionGlyph(sign > 0 ? 'up' : sign < 0 ? 'down' : 'flat');
});
/*
 * `pts` and `نقطة` are written the same at every magnitude on purpose. Arabic inflects a counted
 * noun by its number, and a points movement is usually fractional — "8.5 نقطة" is the correct
 * singular there, while "9 نقاط" would be correct for a whole nine. Rather than inflect a badge
 * suffix on a figure whose magnitude changes with the filter, the short form stays invariant and
 * the full phrase is written out where there is room for it: in the refusal sentence on `percent`
 * and in the insight prose about the same movement.
 */
const text = computed(() => {
    if (props.said !== null) return props.said;
    const { metric, unit } = channel.value ?? {};
    if (unit === 'points') {
        return formatPoints(metric?.value, { locale: locale.value, signed: true, unit: t('metric.pointsUnit') });
    }
    return formatPercent(metric?.value, { locale: locale.value, signed: true });
});
</script>

<template>
    <span v-if="available" class="change" :class="[`change--${tone}`, { 'change--dark': onDark }]">
        <span class="change__glyph" aria-hidden="true">{{ glyph }}</span>
        <span class="num">{{ text }}</span>
        <!-- A change worked out from an estimate is one, and says so like any other figure. -->
        <EstimateMark class="change__estimate" :metric="channel.metric" />
        <span v-if="showLabel" class="change__label">{{ t('metric.vsPrevious') }}</span>
    </span>
</template>

<style scoped>
.change {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 4px;
    font-size: 13px;
    font-weight: 600;
}
.change__glyph {
    font-size: 9px;
}
.change__label {
    color: var(--text-muted);
    font-weight: 450;
    font-size: 12.5px;
}
.change--positive { color: var(--positive-text); }
.change--danger { color: var(--danger-text); }
.change--neutral { color: var(--text-muted); }
/*
 * On the dashboard's dark hero the light theme's own text colours are the wrong way round:
 * #b91c1c on indigo measures 2.2:1. The hero is dark whichever theme is on, so it takes
 * the light-on-dark pair outright.
 */
.change--dark.change--positive { color: var(--positive-on-brand); }
.change--dark.change--danger { color: var(--danger-on-brand); }
.change--dark.change--neutral { color: var(--text-on-brand-muted); }
.change--dark .change__label,
.change--dark .change__estimate { color: var(--text-on-brand-muted); }
.change--dark .change__estimate { border-color: currentColor; }
</style>
