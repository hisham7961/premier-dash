<script setup>
/*
 * One step of a run: how it ended, what it counted, what it made or moved on, each with the record it
 * rests on, and, folded, everything it read.
 */
import { computed } from 'vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { STEP_TONES } from '../../../lib/legalOfficer.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ step: { type: Object, required: true } });

const { t, tn, locale } = useI18n();

const words = (key, values) => t(`legal.officer.run.${key}`, values);
const counts = computed(() => props.step.seen
    .map((one) => words('counted', { what: said(one, locale.value), n: formatNumber(one.count, { locale: locale.value }) })));

/** A record under its own name, or under what it is where the reader may not read its name. */
const nameOf = (item) => inLocale(item, 'title', locale.value) ?? words('unnamed', { kind: said(item.kind, locale.value) });
function because(item) {
    if (item.rests_on === null) return null;
    const { title } = item.rests_on;

    return words('because', { what: title ? asWritten(inLocale(item.rests_on, 'title', locale.value)) : said(item.rests_on, locale.value) });
}

const line = (item, index) => ({
    key: `${item.part.code}:${item.kind.code}:${item.id}:${index}`,
    name: nameOf(item),
    to: item.to,
    about: [said(item.kind, locale.value), because(item)].filter((one) => one !== said(item.stands_as, locale.value)),
    state: said(item.stands_as, locale.value),
    tone: item.stands_as?.code === 'open' ? 'info' : 'neutral',
});
const of = (...parts) => props.step.items.filter((item) => parts.includes(item.part.code)).map(line);
const left = computed(() => of('made', 'moved'));
const read = computed(() => of('read'));
</script>

<template>
  <li class="step">
    <header class="step__head">
      <h3 class="step__name">{{ said(step.name, locale) }}</h3>
      <StatusChip :tone="STEP_TONES[step.state.code]" :label="said(step.state, locale)" />
    </header>
    <p class="step__quiet">{{ isolateFigures(words('under', { operation: said(step.operation, locale) })) }}</p>
    <ul v-if="counts.length > 0" class="step__counts">
      <li v-for="count in counts" :key="count">{{ isolateFigures(count) }}</li>
    </ul>
    <RowList v-if="left.length > 0" :rows="left" class="step__rows" />
    <details v-if="read.length > 0" class="step__read">
      <summary>{{ isolateFigures(tn('legal.officer.run.readTitle', read.length)) }}</summary>
      <RowList :rows="read" />
    </details>
    <p v-if="step.items_not_named > 0" class="step__quiet">{{ isolateFigures(tn('legal.officer.run.notNamed', step.items_not_named)) }}</p>
  </li>
</template>

<style scoped>
.step { padding: var(--space-4); }
.step__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.step__name { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.step__quiet { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.step__counts { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); font-variant-numeric: tabular-nums; }
.step__rows { margin-block-start: var(--space-3); }
.step__read { margin-block-start: var(--space-2); }
.step__read summary { padding-block: var(--space-1); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--brand-ink); cursor: pointer; }
</style>
