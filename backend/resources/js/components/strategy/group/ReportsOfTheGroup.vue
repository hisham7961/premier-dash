<script setup>
/*
 * What companies come to together, out of finished reports of a group and out of nothing else. Whether one is a
 * consolidation by the accounting standard or books laid together for management stands beside its name.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ReportTotals from './ReportTotals.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ state, said?, needs?, reports }` */
    told: { type: Object, required: true },
    called: { type: Function, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.reports.${key}`, values);
const all = (ids) => (ids.length > 0 ? formatList(ids.map((id) => asWritten(props.called(id))), locale.value) : null);
const reports = computed(() => props.told.reports.map((one) => ({
    ...one, name: inLocale(one.group, 'name', locale.value), days: formatDateRange(one.period.from, one.period.to, locale.value), called: saidIn(one.kind, locale.value),
    holds: [['holds', one.company_ids], ['inPart', one.in_part_ids], ['notInIt', one.not_in_it_ids]].map(([key, ids]) => ({ key, label: word(key), who: all(ids) })).filter(({ who }) => who),
    notes: [one.is_complete ? null : word('incomplete'), one.is_reconciled ? null : word('unreconciled')].filter(Boolean),
    outside: Object.entries(one.owners ?? {}).map(([what, { outside }]) => ({ what, outside })),
})));
const newest = computed(() => reports.value[0] ?? null);
const older = computed(() => reports.value.slice(1));
/** Older reports of the same companies need not name them again. */
const holdsOther = (one) => JSON.stringify(one.holds) !== JSON.stringify(newest.value.holds);
</script>

<template>
  <div class="reports">
    <NothingYet v-if="told.state === 'not_permitted'" :text="saidIn(told.needs, locale)" />
    <NothingYet v-else-if="reports.length === 0" :text="sentenceOf(told.said, locale)"><OpenableLink class="reports__way" to="/finance/consolidation">{{ word('toGroups') }}</OpenableLink></NothingYet>
    <template v-else>
      <article>
        <header>
          <h3><bdi>{{ newest.name }}</bdi></h3>
          <p class="reports__about"><b>{{ newest.called }}</b> <span>{{ isolateFigures(newest.days) }}</span></p>
          <SaidLines :said="newest.said" />
          <p v-for="part in newest.holds" :key="part.key"><span>{{ part.label }}</span> {{ isolateFigures(part.who) }}</p>
          <p><span>{{ word('finished') }}</span> {{ isolateFigures(formatDate(newest.finished_at, locale)) }}</p>
          <ListNotes :notes="newest.notes" />
          <OpenableLink class="reports__way" :to="`/finance/consolidation/${newest.group.id}/reports/${newest.id}`">{{ word('open') }}</OpenableLink>
        </header>
        <ReportTotals :totals="newest.totals" :outside="newest.outside" />
      </article>
      <FoldedPart v-for="one in older" :key="one.id" :label="inOneLine([one.name, one.called, one.days], locale)">
        <div class="reports__older">
          <SaidLines :said="one.said" />
          <template v-if="holdsOther(one)"><p v-for="part in one.holds" :key="part.key"><span>{{ part.label }}</span> {{ isolateFigures(part.who) }}</p></template>
          <p><span>{{ word('finished') }}</span> {{ isolateFigures(formatDate(one.finished_at, locale)) }}</p>
          <ReportTotals :totals="one.totals" :outside="one.outside" />
          <ListNotes :notes="one.notes" />
          <OpenableLink class="reports__way" :to="`/finance/consolidation/${one.group.id}/reports/${one.id}`">{{ word('open') }}</OpenableLink>
        </div>
      </FoldedPart>
      <SaidLines :said="told.said" />
    </template>
  </div>
</template>

<style scoped>
.reports { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.reports article { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); gap: var(--space-5) var(--space-6); margin-block-end: var(--space-3); }
.reports header { display: grid; align-content: start; justify-items: start; gap: var(--space-2); min-width: 0; }
.reports p { margin: 0; color: var(--text); }
.reports p > span { color: var(--text-3); }
.reports h3 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); color: var(--text); }
.reports__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-2); }
.reports__about b { font-weight: var(--weight-name); }
.reports__older { display: grid; gap: var(--space-2); }
.reports__way { display: inline-flex; align-items: center; justify-self: start; min-height: 40px; font-weight: var(--weight-name); color: var(--text); }
@media (max-width: 1000px) { .reports article { grid-template-columns: minmax(0, 1fr); } }
</style>
