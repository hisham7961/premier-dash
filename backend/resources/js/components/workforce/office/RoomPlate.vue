<script setup>
/* The plate of a room or a floor: its name, and how many of those who have their desk there work now. The list of the floors
 * counts those of a floor beside the picture: its plate has the name alone, and tells the count to whoever points at it or hears it. */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    name: { type: String, default: '' },
    /** `{ at_work, of }`, or nothing where nobody has a desk. */
    count: { type: Object, default: null },
    /** How many meet there now without a desk in the house: they are not drawn. */
    others: { type: Number, default: 0 },
    chosen: { type: Boolean, default: false },
    /** The page is narrowed to others. */
    quiet: { type: Boolean, default: false },
    /** `room` or `floor`. */
    size: { type: String, default: 'room' },
});

const { t, tn, locale } = useI18n();
const isCounted = computed(() => (props.count?.of ?? 0) > 0);
const more = computed(() => (props.others > 0 ? tn('workforce.office.room.others', props.others) : null));
const told = computed(() => [isCounted.value ? t('workforce.office.atWorkOf', { n: props.count.at_work, of: props.count.of }) : t('workforce.office.noDesk'), more.value].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));
</script>

<template>
  <button type="button" :dir="locale === 'ar' ? 'rtl' : 'ltr'" class="plate" :class="[`plate--${size}`, { 'plate--chosen': chosen, 'plate--quiet': quiet }]" :title="`${name}, ${told}`" :aria-label="`${name}, ${told}`" :aria-pressed="size === 'room' ? chosen : undefined">
    <bdi class="plate__name">{{ name }}</bdi>
    <span v-if="isCounted && size !== 'floor'" class="plate__count" :class="{ 'plate__count--none': count.at_work === 0 }">{{ isolateFigures(t('workforce.office.of', { n: count.at_work, of: count.of })) }}</span>
    <span v-if="others > 0" class="plate__count">{{ isolateFigures(`+${others}`) }}</span>
  </button>
</template>

<style scoped>
.plate {
    display: inline-flex;
    align-items: baseline;
    gap: var(--space-2);
    max-width: 260px;
    padding: var(--space-1) var(--space-3);
    font: inherit;
    font-size: var(--type-0);
    line-height: var(--leading-body);
    white-space: nowrap;
    color: var(--hq-ink);
    background: var(--hq-plate);
    border: 0;
    border-radius: var(--corner-pill);
    box-shadow: inset 0 0 0 1px var(--hq-glass-rim), 0 0 0 1px rgb(6 40 52 / 0.08), 0 5px 14px -3px rgb(6 30 40 / 0.34);
    cursor: pointer;
    pointer-events: auto;
}
.plate__name { overflow: hidden; text-overflow: ellipsis; font-weight: var(--weight-lead); }
.plate__count { flex: none; font-weight: var(--weight-figure); font-variant-numeric: tabular-nums; color: var(--hq-lead); }
.plate__count--none { color: var(--hq-muted); font-weight: 500; }
.plate:hover { background: var(--hq-tint); }
.plate:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.plate--floor { min-height: 36px; align-items: center; padding: var(--space-2) var(--space-4); font-size: var(--type-2); }
.plate--chosen, .plate--chosen:hover { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.plate--chosen .plate__count { color: inherit; }
.plate--quiet { opacity: 0.55; }
@media (max-width: 699px) {
    .plate { max-width: 150px; padding: var(--space-1) var(--space-2); line-height: var(--leading-head); }
    .plate--floor { max-width: 200px; padding: var(--space-1) var(--space-3); font-size: var(--type-1); }
}
/* Over a small plan the count stands under the name, so that the name is read whole. */
@container (max-width: 760px) {
    .plate--room { flex-direction: column; align-items: center; gap: 0; padding: var(--space-1) var(--space-2); line-height: var(--leading-head); border-radius: var(--corner-small); white-space: normal; text-align: center; }
    .plate--room .plate__name { max-width: 100%; overflow: visible; }
}
/* Over a very small one the name has to do: the count is told where the room is opened, and to whoever hears the plate. */
@container (max-width: 560px) { .plate--room { justify-content: center; max-width: 104px; min-block-size: 24px; padding-block: 0; } .plate--room .plate__count { display: none; } }
</style>
