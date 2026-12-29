<script setup>
/*
 * What the law of each year asked a company for, beside what is on record: year by year, and one year
 * duty by duty.
 *
 * Every year stands in one answer by its counts. One of them is asked for when it is opened, because ten
 * years of monthly returns are more than a page can show.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../DataTable.vue';
import ListNotes from '../ListNotes.vue';
import MissingPieces from '../duty/MissingPieces.vue';
import NothingFound from './NothingFound.vue';
import NoteLine from '../../ui/NoteLine.vue';
import Tile from '../../layout/Tile.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import { audit as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { followed } from '../../../composables/useLegalScope.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { daysLabel, inLanguage, periodNames, STANDS, STANDS_TONES, wantsALook } from '../../../lib/legalAudit.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';

const props = defineProps({
    run: { type: Object, required: true },
    entity: { type: Number, required: true },
});
defineEmits(['finding']);

/** The kind of finding a duty that stands like this is told in. */
const TOLD_AS = {
    nothing_on_record: 'nothing_shows_a_duty_was_met', not_met: 'nothing_shows_a_duty_was_met', after_its_day: 'duty_met_after_its_last_day',
};

const { t, locale } = useI18n();
const route = useRoute();
const opens = useOpenable();

const number = (value) => formatNumber(value, { locale: locale.value });
const name = computed(() => periodNames(props.run, { t, locale: locale.value }));

/* ── Year by year ──────────────────────────────────────────────────────────────────────── */

const years = computed(() => props.run.periods.filter(({ state }) => state === 'examined').reverse());
const holds = (count) => years.value.some((year) => count(year.compared ?? { counts: {}, gaps: 0 }) > 0);

const columns = computed(() => [
    { key: 'year', label: t('legal.audit.col.period'), primary: true },
    ...STANDS.filter((state) => holds(({ counts }) => counts[state] ?? 0))
        .map((state) => ({ key: state, label: t(`legal.audit.law.stands.${state}`), numeric: true })),
    ...(holds(({ gaps }) => gaps) ? [{ key: 'gaps', label: t('legal.audit.law.notAsked'), numeric: true }] : []),
]);
const rows = computed(() => years.value.map((year) => ({
    id: year.key,
    ...Object.fromEntries(STANDS.map((state) => [state, year.compared?.counts[state] ?? 0])),
    gaps: year.compared?.gaps ?? 0,
})));

const address = (key) => ({ query: { ...route.query, year: key }, hash: '#year' });

/* ── One year ──────────────────────────────────────────────────────────────────────────── */

/** The year the address names. Without one, the latest with something to look at, once every year is through. */
const chosen = computed(() => props.run.periods.find(({ key }) => key === route.query.year)
    ?? (props.run.state === 'open' ? null : years.value.find(wantsALook) ?? years.value[0] ?? null));

const reading = followed(
    () => chosen.value !== null,
    (signal) => api.comparison(props.entity, props.run.id, { period: chosen.value.key }, signal),
    [() => chosen.value?.key, () => chosen.value?.state],
);
const opened = computed(() => reading.data.value?.data.opened ?? { rules: [], gaps: [] });

const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);
const place = ({ jurisdiction }) => words(jurisdiction, 'name');

const duties = computed(() => opened.value.rules.flatMap((rule, at) => rule.duties.map((duty, index) => ({
    ...duty,
    id: `${at}-${index}`,
    title: words(rule, 'title'),
    about: inOneLine([place(rule), duty.followed ? null : duty.from && daysLabel(duty, { t, locale: locale.value })], locale.value),
    to: duty.link && opens(duty.link),
    finding: props.run.findings.find(({ id, finding_type: type }) => rule.finding_ids.includes(id) && type === TOLD_AS[duty.stands]) ?? null,
}))));

const dutyColumns = computed(() => [
    { key: 'title', label: t('legal.duty.duty'), primary: true, prose: true },
    { key: 'due_on', label: t('legal.duty.due'), nowrap: true },
    { key: 'shown_on', label: t('legal.audit.law.shownOn'), nowrap: true },
    { key: 'stands', label: t('legal.duty.statusLabel') },
]);

/** Why it stands so, and why it has no last day where it has none. */
const why = (duty) => [said(duty.reason, locale.value), duty.due_on === null && said(duty.no_date, locale.value)].filter(Boolean);

const nothing = computed(() => {
    if (chosen.value.state === 'not_attempted') return t('legal.audit.law.noneYet');

    return words(chosen.value, 'reason') ?? t('legal.audit.law.askedNone');
});

/** What nobody has told the platform, once, however many duties turn on it. */
const missing = computed(() => [...new Map(opened.value.rules.flatMap((rule) => rule.duties.flatMap((duty) => duty.missing))
    .map((piece) => [[piece.stops, piece.input, piece.why.code, piece.country, piece.state].join(), piece])).values()]);
</script>

<template>
  <Tile v-if="rows.length > 0" :title="t('legal.audit.years.table')">
    <DataTable :columns="columns" :rows="rows" :row-to="(row) => address(row.id)">
      <template #cell-year="{ row }"><router-link :to="address(row.id)" class="link figures" @click.stop>{{ isolateFigures(name(row.id)) }}</router-link></template>
      <template v-for="column in columns.filter((one) => one.numeric)" :key="column.key" #[`cell-${column.key}`]="{ value }">{{ number(value) }}</template>
    </DataTable>
  </Tile>

  <Tile v-if="chosen" id="year" :title="isolateFigures(t('legal.audit.law.asked', { year: name(chosen.key) }))">
    <NoteLine :notes="[t('legal.audit.law.notAMiss')]" />
    <ResourceState :resource="reading" :rows="5">
      <div>
        <NothingFound v-if="duties.length === 0" :text="isolateFigures(nothing)" />
        <DataTable v-else :columns="dutyColumns" :rows="duties">
          <template #cell-title="{ row }">
            <router-link v-if="row.to" :to="row.to" class="row__title">{{ row.title }}</router-link>
            <span v-else class="row__title">{{ row.title }}</span>
            <span class="row__under">{{ isolateFigures(row.about) }}</span>
            <span v-if="row.followed" class="row__under">{{ isolateFigures(said(row.followed, locale)) }}</span>
          </template>
          <template #cell-due_on="{ value }">
            <bdi v-if="value">{{ formatDate(value, locale) }}</bdi>
            <span v-else class="row__quiet">{{ t('legal.duty.noDate') }}</span>
          </template>
          <template #cell-shown_on="{ value }"><bdi>{{ value ? formatDate(value, locale) : '—' }}</bdi></template>
          <template #cell-stands="{ row }">
            <span class="row__cell">
              <StatusChip :tone="STANDS_TONES[row.stands] ?? 'neutral'" :label="t(`legal.audit.law.stands.${row.stands}`)" />
              <span v-for="line in why(row)" :key="line" class="row__under row__why">{{ isolateFigures(line) }}</span>
              <button v-if="row.finding" type="button" class="row__do" @click="$emit('finding', row.finding.id)">{{ t('legal.audit.finding.toDo') }}</button>
            </span>
          </template>
        </DataTable>
      </div>
      <ListNotes :notes="opened.gaps.map((gap) => said(gap, locale))" />
    </ResourceState>
  </Tile>

  <Tile v-if="missing.length > 0" :title="t('legal.duty.needed')">
    <NoteLine :notes="[t('legal.audit.law.neededNote')]" />
    <MissingPieces :pieces="missing" />
  </Tile>
</template>

<style scoped>
.link { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.row__cell { display: inline-block; }
.row__title { font-weight: 500; color: var(--text); text-decoration: none; }
a.row__title:hover { color: var(--brand-ink); text-decoration: underline; }
.row__under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.row__why { max-width: 24rem; white-space: normal; }
.row__quiet { color: var(--text-muted); }
.row__do { display: block; min-height: 28px; margin-block-start: var(--space-1); padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
@media (max-width: 640px) {
    .row__cell { text-align: end; }
    .row__do { margin-inline-start: auto; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
