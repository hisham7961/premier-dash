<script setup>
/*
 * One step of a run: how it ended, what it counted, what it made or moved on, each with the record it
 * rests on, and, folded, everything it read.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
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
/** What a closed step says it left behind: how many of what, as each stands now. */
const sums = computed(() => {
    const times = new Map();
    for (const { state, about } of left.value) { const what = state ?? about[0]; times.set(what, (times.get(what) ?? 0) + 1); }

    return [...times].map(([what, n]) => words('counted', { what, n: formatNumber(n, { locale: locale.value }) }));
});
const read = computed(() => of('read'));
</script>

<template>
  <li class="step">
    <details>
      <summary class="step__head">
        <h3 class="step__name">{{ said(step.name, locale) }}</h3>
        <span class="step__sums">
          <span v-for="sum in sums" :key="sum">{{ isolateFigures(sum) }}</span>
          <StatusChip v-if="step.state.code !== 'done'" :tone="STEP_TONES[step.state.code]" :label="said(step.state, locale)" />
          <span v-else class="sr-only">{{ said(step.state, locale) }}</span>
        </span>
      </summary>
      <div class="step__within">
        <p class="step__quiet">{{ isolateFigures(words('under', { operation: said(step.operation, locale) })) }}</p>
        <ul v-if="counts.length > 0" class="step__counts">
          <li v-for="count in counts" :key="count">{{ isolateFigures(count) }}</li>
        </ul>
        <FirstFew v-if="left.length > 0" v-slot="{ rows }" :rows="left" :most="6"><RowList :rows="rows" class="step__rows" bare /></FirstFew>
        <details v-if="read.length > 0" class="step__read">
          <summary>{{ isolateFigures(tn('legal.officer.run.readTitle', read.length)) }}</summary>
          <FirstFew v-slot="{ rows }" :rows="read" :most="12"><RowList :rows="rows" bare /></FirstFew>
        </details>
        <p v-if="step.items_not_named > 0" class="step__quiet">{{ isolateFigures(tn('legal.officer.run.notNamed', step.items_not_named)) }}</p>
      </div>
    </details>
  </li>
</template>

<style scoped>
.step { min-width: 0; }
.step__head { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-3); min-height: 52px; cursor: pointer; }
.step__head:hover .step__name { text-decoration: underline; text-underline-offset: 3px; }
.step__sums { display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: center; gap: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.step__within { padding-block: var(--space-2) var(--space-6); padding-inline-start: var(--space-6); }
@media (max-width: 640px) { .step__head { grid-template-columns: auto minmax(0, 1fr); } .step__sums { grid-column: 2; justify-content: flex-start; } }
.step__name { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.step__quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.step__counts { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: var(--space-1) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); font-variant-numeric: tabular-nums; }
.step__rows { margin-block-start: var(--space-2); }
.step__read summary { display: flex; align-items: center; min-height: 44px; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); cursor: pointer; }
.step__read summary:hover { color: var(--text); }
</style>
