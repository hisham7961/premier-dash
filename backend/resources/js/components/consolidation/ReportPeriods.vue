<script setup>
/*
 * The reports of a group on one line of time: each a bar over the days it covers, so that it is seen which months were added up and which
 * were not. Time runs from left to right in both languages. A bar is whole where its report is complete, hatched where it lacks something or is still worked out, and an outline where it
 * has no figures. Beside it stand its kind, who asked for it and, only where it is not the usual one, how it stands.
 */
import { computed } from 'vue';
import StatusChip from '../StatusChip.vue';
import { asWritten } from '../../lib/bilingual.js';
import { formatBucket, formatDateRange, formatDateTime, formatFacts } from '../../lib/format.js';
import { said, standingOf } from '../../lib/consolidation.js';
import { useGroup } from '../../composables/useGroup.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ reports: { type: Array, required: true }, label: { type: String, required: true } });

const { t, locale } = useI18n();
const { id, may } = useGroup();
const narrow = useNarrow();

const day = (date) => Date.parse(`${date}T00:00:00Z`) / 86400000;
const monthAfter = (date) => { const [year, month] = date.split('-').map(Number); return month === 12 ? `${year + 1}-01-01` : `${year}-${String(month + 1).padStart(2, '0')}-01`; };

/** From the first of the first month to the end of the last. */
const span = computed(() => {
    const from = props.reports.map(({ period }) => period.from).sort()[0]?.slice(0, 7), to = props.reports.map(({ period }) => period.to).sort().at(-1);

    return from ? { from: day(`${from}-01`), to: day(monthAfter(to)), first: `${from}-01` } : null;
});
const at = (value) => ((value - span.value.from) / (span.value.to - span.value.from)) * 100;
const months = computed(() => {
    const all = [];
    for (let month = span.value?.first; month && day(month) < span.value.to; month = monthAfter(month)) all.push(month);
    const every = Math.ceil(all.length / (narrow.value ? 3 : 6));

    return all.filter((_, n) => n % every === 0).map((month) => ({ key: month, at: at(day(month)), name: formatBucket(month, 'month', locale.value) }));
});

// Every figure of a report is behind keys of its own, and a page that could only refuse is not offered.
const pageOf = (run) => (may.value.see_figures ? { name: 'consolidation.report', params: { group: id.value, report: run.id } } : null);
const rows = computed(() => props.reports.map((run) => ({
    key: run.id,
    to: pageOf(run),
    kind: said(run.kind, locale.value),
    of: formatFacts([said(run.reach, locale.value), run.currency], locale.value),
    asked: formatFacts([asWritten(run.asked_by), formatDateTime(run.asked_at, locale.value)], locale.value),
    days: formatDateRange(run.period.from, run.period.to, locale.value),
    start: at(day(run.period.from)), wide: at(day(run.period.to) + 1) - at(day(run.period.from)),
    look: run.state.code === 'completed' ? (run.is_complete && run.is_reconciled ? 'whole' : 'open') : run.is_over ? 'none' : 'open',
    hue: run.kind.code === 'formal' ? 'violet' : 'azure',
    // That a report is ready is the usual thing, and not said on every line.
    standing: standingOf(run, { t, locale: locale.value }).filter((one) => one.tone !== 'positive'),
})));
</script>

<template>
  <div class="runs" role="group" :aria-label="label">
    <div class="runs__months" aria-hidden="true"><p dir="ltr"><span v-for="month in months" :key="month.key" :style="{ insetInlineStart: `${month.at}%` }">{{ month.name }}</span></p></div>
    <ul>
      <li v-for="row in rows" :key="row.key">
        <component :is="row.to ? 'router-link' : 'div'" v-bind="row.to ? { to: row.to } : {}" class="runs__row">
          <span class="runs__name"><b>{{ row.kind }}</b><small>{{ row.of }}</small></span>
          <span class="runs__line" dir="ltr"><i v-for="month in months" :key="month.key" class="runs__tick" :style="{ insetInlineStart: `${month.at}%` }" aria-hidden="true" /><i class="runs__bar" :class="[`runs__bar--${row.look}`, `hue-${row.hue}`]" :style="{ insetInlineStart: `${row.start}%`, inlineSize: `${row.wide}%` }" aria-hidden="true" /></span>
          <span class="runs__days">{{ row.days }}</span>
          <span class="runs__stands"><StatusChip v-for="one in row.standing" :key="one.label" :tone="one.tone" :label="one.label" /><small>{{ row.asked }}</small></span>
        </component>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.runs { --name: 12rem; --days: 12.5rem; --stands: 13rem; container-type: inline-size; }
.runs ul { display: grid; margin: 0; padding: 0; list-style: none; }
.runs__months { position: relative; block-size: 24px; margin-inline: calc(var(--name) + var(--space-4)) calc(var(--days) + var(--stands) + var(--space-4) * 2); font-size: var(--type-0); color: var(--text-3); }
.runs__months p { position: relative; margin: 0; }
.runs__months span { position: absolute; white-space: nowrap; }
.runs__row { display: grid; grid-template-columns: var(--name) minmax(0, 1fr) var(--days) var(--stands); align-items: center; gap: var(--space-4); min-block-size: 68px; color: inherit; text-decoration: none; }
a.runs__row:hover b { text-decoration: underline; text-underline-offset: 4px; }
.runs small { font-size: var(--type-0); color: var(--text-3); }
.runs__name { display: grid; min-inline-size: 0; }
.runs__name b { font-size: var(--type-2); font-weight: var(--weight-name); }
.runs__line { position: relative; align-self: stretch; }
.runs__tick { position: absolute; inset-block: 0; border-inline-start: 1px dashed var(--line); }
.runs__bar { position: absolute; inset-block: 16px; min-inline-size: 10px; border-radius: var(--corner-small); background: linear-gradient(180deg, var(--hue-lit), var(--hue) 42%, var(--hue-deep)); }
.runs__bar--open { background: repeating-linear-gradient(135deg, var(--hue) 0 4px, color-mix(in srgb, var(--hue) 45%, transparent) 4px 9px); }
.runs__bar--none { background: none; box-shadow: inset 0 0 0 2px var(--text-3); }
.runs__days { font-size: var(--type-1); font-weight: var(--weight-word); }
.runs__stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
@container (max-width: 64rem) {
    .runs__months { margin-inline: 0; }
    .runs__row { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); padding-block: var(--space-3); }
    .runs__line { order: 5; grid-column: 1 / -1; block-size: 28px; }
    .runs__bar { inset-block: 4px; }
    .runs__days { text-align: end; }
    .runs__stands { grid-column: 1 / -1; }
}
</style>
