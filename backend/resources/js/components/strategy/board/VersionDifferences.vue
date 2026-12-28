<script setup>
/* What one version says otherwise than another, in the words each was written in. */
import { computed } from 'vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import { amountOf, sharesOf } from '../../../lib/strategy/board.js';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ decision: { type: Number, required: true }, from: { type: Number, required: true }, to: { type: Number, required: true }, /** Those of the version that stands now, for the name of what was chosen. */ options: { type: Array, default: () => [] } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.versions.${key}`, values);
const read = useStrategyResource((ask) => ask(`/decisions/${props.decision}/differences`, { from: props.from, to: props.to }), { also: () => [props.decision, props.from, props.to] });
const differences = computed(() => read.data.value?.data.differences ?? []);
const list = (all) => formatList(all, locale.value);

/** An option in both that is not the same any more is named as such: its lines stand beside one another on the page of each version. */
const optionsOf = (now, other) => list(now.map((one) => {
    const its = other?.find(({ key }) => key === one.key);

    return its && JSON.stringify(its) !== JSON.stringify(one) ? word('optionChanged', { name: asWritten(one.name) }) : asWritten(one.name);
}));
/** What was chosen is a key: its name stands in the options, those of either version first. */
const optionOf = (key) => [...differences.value.filter(({ field }) => field === 'options').flatMap(({ before, after }) => [...before, ...after]), ...props.options].find((one) => one.key === key)?.name ?? key;
function written(field, value, other) {
    if (value === null || value === '' || (Array.isArray(value) && value.length === 0) || (typeof value === 'object' && Object.keys(value).length === 0)) return word('nothing');
    if (field === 'options') return optionsOf(value, other);
    if (field === 'chosen') return asWritten(optionOf(value));
    if (field === 'assumptions') return list(value.map((one) => `${asWritten(one.text)} (${t(`strategy.parts.project.bases.${one.basis}`)})`));
    if (field === 'weights') { const shares = sharesOf(value); return list(Object.keys(value).map((key) => `${t(`strategy.board.criteria.${key}`)} ${shareOf(shares[key], locale.value)}`)); }
    if (field === 'responsible') return asWritten(value.name);
    if (field === 'holds_until') return formatDate(value, locale.value);
    if (field === 'measure') return t(`strategy.board.version.${value.higher_is_better ? 'atLeast' : 'atMost'}`, { what: asWritten(saidIn(value.name, locale.value)), amount: amountOf(value.expected, value, locale.value), days: daysOf({ start: value.from, end: value.to }, locale.value) });

    return asWritten(String(value));
}
const rows = computed(() => differences.value.map((one) => ({ key: one.field, label: sentenceOf(one.name, locale.value), was: written(one.field, one.before, one.after), now: written(one.field, one.after, one.before) })));
</script>

<template>
  <ResourceState :resource="read" :rows="3">
    <NothingYet v-if="rows.length === 0" :text="word('noDifference')" />
    <dl v-else class="differ">
      <div v-for="row in rows" :key="row.key">
        <dt>{{ row.label }}</dt>
        <dd><span class="differ__word">{{ word('was') }}</span> {{ isolateFigures(row.was) }}</dd>
        <dd><span class="differ__word">{{ word('is') }}</span> {{ isolateFigures(row.now) }}</dd>
      </div>
    </dl>
    <p v-if="read.data.value?.data.some_are_withheld" class="note">{{ t('strategy.parts.region.withheld') }}</p>
  </ResourceState>
</template>

<style scoped>
.differ { display: grid; margin: 0; border-block-start: 1px solid var(--border); }
.differ > div { display: grid; grid-template-columns: minmax(7rem, 1fr) minmax(0, 2fr) minmax(0, 2fr); gap: var(--space-1) var(--space-4); padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.differ dt { font-size: var(--type-1); color: var(--text-muted); }
.differ dd { margin: 0; min-width: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.differ__word { display: block; font-size: var(--type-0); color: var(--text-muted); }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
@media (max-width: 640px) { .differ > div { grid-template-columns: minmax(0, 1fr); } .differ dt { font-weight: 500; } }
</style>
