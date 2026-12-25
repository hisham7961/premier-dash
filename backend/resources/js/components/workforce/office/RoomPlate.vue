<script setup>
/* The plate of a room or a floor: its name, and how many of those who have their desk there work now. */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    name: { type: String, default: '' },
    /** `{ at_work, of }`, or nothing where nobody has a desk. */
    count: { type: Object, default: null },
    chosen: { type: Boolean, default: false },
    /** The page is narrowed to others. */
    quiet: { type: Boolean, default: false },
    /** `room` or `floor`. */
    size: { type: String, default: 'room' },
});

const { t } = useI18n();
const isCounted = computed(() => (props.count?.of ?? 0) > 0);
const told = computed(() => (isCounted.value ? t('workforce.office.atWorkOf', { n: props.count.at_work, of: props.count.of }) : t('workforce.office.noDesk')));
</script>

<template>
  <button type="button" class="plate" :class="[`plate--${size}`, { 'plate--chosen': chosen, 'plate--quiet': quiet }]" :title="told" :aria-label="`${name}, ${told}`" :aria-pressed="size === 'room' ? chosen : undefined">
    <bdi class="plate__name">{{ name }}</bdi>
    <span v-if="isCounted" class="plate__count" :class="{ 'plate__count--none': count.at_work === 0 }">{{ isolateFigures(t('workforce.office.of', { n: count.at_work, of: count.of })) }}</span>
  </button>
</template>

<style scoped>
.plate {
    display: inline-flex;
    align-items: baseline;
    gap: 8px;
    max-width: 230px;
    padding: 4px 11px 5px;
    font: inherit;
    font-size: 13px;
    line-height: 20px;
    white-space: nowrap;
    color: var(--hq-ink);
    background: var(--hq-plate);
    border: 1px solid var(--hq-plate-edge);
    border-radius: 9px;
    box-shadow: var(--e2);
    cursor: pointer;
    pointer-events: auto;
}
.plate__name { overflow: hidden; text-overflow: ellipsis; font-weight: 650; }
.plate__count { flex: none; font-size: 12px; font-weight: 600; font-variant-numeric: tabular-nums; color: var(--hq-teal-ink); }
.plate__count--none { color: var(--hq-muted); font-weight: 500; }
.plate:hover { background: var(--hq-tint); }
.plate:focus-visible { outline: 2px solid var(--hq-teal-ink); outline-offset: 2px; }
.plate--floor { min-width: 132px; justify-content: space-between; padding: 8px 14px; font-size: 14px; border-color: var(--hq-brass); }
.plate--chosen, .plate--chosen:hover { color: var(--hq-on-teal); background: var(--hq-teal); border-color: var(--hq-teal); }
.plate--chosen .plate__count { color: inherit; }
.plate--quiet { opacity: 0.55; }
@media (max-width: 699px) {
    .plate { gap: 6px; padding: 2px 7px; font-size: 11.5px; line-height: 18px; max-width: 150px; }
    .plate__count { font-size: 11px; }
    .plate--floor { min-width: 0; padding: 5px 10px; font-size: 12.5px; }
}
</style>
