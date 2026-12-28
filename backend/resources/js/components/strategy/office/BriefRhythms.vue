<script setup>
/* Of which briefs this reader is told, and when on their own clock. Each change is kept as it is made. */
import { computed } from 'vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import TickList from '../../legal/TickList.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import UiSwitch from '../../UiSwitch.vue';
import { formatNumber } from '../../../lib/format.js';
import { hourName, monthName, RHYTHMS, weekdayName } from '../../../lib/strategy/office.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    settings: { type: Object, required: true },
    /** `(body) => Promise`: keeps what changed. */
    keep: { type: Function, required: true },
});
const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.office.settings.${key}`, values);

const upTo = (from, to, label) => Array.from({ length: to - from + 1 }, (_, at) => ({ value: from + at, label: label(from + at) }));
const HOURS = upTo(0, 23, hourName);
const weekdays = computed(() => upTo(0, 6, (day) => weekdayName(day, locale.value)));
const days = computed(() => upTo(1, 28, (day) => formatNumber(day, { locale: locale.value })));
const months = computed(() => upTo(1, 12, (month) => monthName(month, locale.value)));

const rows = computed(() => RHYTHMS.map((kind) => ({
    kind, name: sentenceOf(props.settings.kinds.find((one) => one.kind === kind)?.name, locale.value), of: props.settings.rhythms[kind],
    // Only what the rhythm of this kind asks for.
    parts: [
        { key: 'hour', label: word('hour'), options: HOURS },
        ...(kind === 'weekly' ? [{ key: 'weekday', label: word('weekday'), options: weekdays.value }] : []),
        ...(['monthly', 'quarterly', 'annual'].includes(kind) ? [{ key: 'day', label: word(kind === 'quarterly' ? 'dayOfQuarter' : 'day'), options: days.value }] : []),
        ...(kind === 'annual' ? [{ key: 'month', label: word('month'), options: months.value }] : []),
    ],
})));

async function set(kind, change) {
    if (await run(() => props.keep({ rhythms: { [kind]: change } }))) useUiStore().toast(word('saved'), 'success');
}
/** On at least one day: without any it is turned off, and not left on with nothing. */
const setDays = (chosen) => set('daily', chosen.length > 0 ? { weekdays: chosen.map(Number).sort() } : { is_on: false });
</script>

<template>
  <div>
    <RefusalNote :reasons="refusals" />
    <ul class="rhythms">
      <li v-for="row in rows" :key="row.kind">
        <UiSwitch class="rhythms__name" :model-value="row.of.is_on" :label="row.name" :disabled="busy" @update:model-value="set(row.kind, { is_on: $event })" />
        <div v-if="row.of.is_on" class="rhythms__when">
          <UiField v-for="part in row.parts" :key="part.key" :label="part.label" :for-id="`rhythm-${row.kind}-${part.key}`">
            <UiSelect :id="`rhythm-${row.kind}-${part.key}`" :model-value="row.of[part.key]" :options="part.options" :disabled="busy" @update:model-value="set(row.kind, { [part.key]: Number($event) })" />
          </UiField>
        </div>
        <TickList v-if="row.of.is_on && row.kind === 'daily'" class="rhythms__days" :legend="word('weekdays')" :options="weekdays" :model-value="row.of.weekdays" @update:model-value="setDays" />
      </li>
    </ul>
  </div>
</template>

<style scoped>
.rhythms { display: grid; margin: 0; padding: 0; list-style: none; border-radius: var(--radius-lg); background: var(--surface); }
.rhythms li { display: grid; gap: var(--space-3); padding: var(--space-4) var(--space-4); }
.rhythms li + li { border-block-start: 1px solid var(--border); }
.rhythms__name { justify-self: start; font-weight: 500; }
.rhythms__when { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 11rem), 1fr)); gap: var(--space-3); }
</style>
