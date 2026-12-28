<script setup>
/* The plate of a room or a floor: its name, and how many of those who have their desk there work now. */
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
    <span v-if="isCounted" class="plate__count" :class="{ 'plate__count--none': count.at_work === 0 }">{{ isolateFigures(t('workforce.office.of', { n: count.at_work, of: count.of })) }}</span>
    <span v-if="others > 0" class="plate__count">{{ isolateFigures(`+${others}`) }}</span>
  </button>
</template>

<style scoped>
.plate {
    display: inline-flex;
    align-items: baseline;
    gap: 8px;
    max-width: 260px;
    padding: 4px 13px 5px;
    font: inherit;
    font-size: 12.5px;
    line-height: 20px;
    white-space: nowrap;
    color: var(--hq-ink);
    background: var(--hq-plate);
    border: 0;
    border-radius: 99px;
    box-shadow: inset 0 0 0 1px var(--hq-glass-rim), 0 0 0 1px rgb(6 40 52 / 0.08), 0 5px 14px -3px rgb(6 30 40 / 0.34);
    cursor: pointer;
    pointer-events: auto;
}
.plate__name { overflow: hidden; text-overflow: ellipsis; font-weight: 700; }
.plate__count { flex: none; font-size: 12px; font-weight: 650; font-variant-numeric: tabular-nums; color: var(--hq-lead); }
.plate__count--none { color: var(--hq-muted); font-weight: 500; }
.plate:hover { background: var(--hq-tint); }
.plate:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.plate--floor { min-width: 132px; justify-content: space-between; padding: 7px 16px 8px; font-size: 14px; }
.plate--chosen, .plate--chosen:hover { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.plate--chosen .plate__count { color: inherit; }
.plate--quiet { opacity: 0.55; }
@media (max-width: 699px) {
    .plate { gap: 6px; padding: 2px 9px; font-size: 11.5px; line-height: 18px; max-width: 150px; }
    .plate__count { font-size: 11px; }
    .plate--floor { min-width: 0; max-width: 200px; padding: 5px 11px; font-size: 12.5px; }
}
/* Over a small plan the count stands under the name, so that the name is read whole. */
@container (max-width: 760px) {
    .plate--room { flex-direction: column; align-items: center; gap: 0; padding: 3px 10px 4px; font-size: 11px; line-height: 14px; border-radius: 12px; white-space: normal; text-align: center; }
    .plate--room .plate__name { max-width: 100%; overflow: visible; }
    .plate--room .plate__count { font-size: 10.5px; }
}
@container (max-width: 560px) { .plate--room { padding: 2px 6px 3px; font-size: 10px; border-radius: 9px; } }
</style>
