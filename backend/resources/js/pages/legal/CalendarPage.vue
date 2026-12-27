<script setup>
/*
 * Every date the center has on record: what passed with nothing done, what comes next, and what
 * should have a date and has none.
 *
 * An agenda on every screen. A wide one also has the months side by side above it, as a way about
 * the list.
 */
import { computed } from 'vue';
import AgendaDays from '../../components/legal/calendar/AgendaDays.vue';
import DatedItem from '../../components/legal/calendar/DatedItem.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FirstFew from '../../components/FirstFew.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MonthsAhead from '../../components/legal/calendar/MonthsAhead.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import WorkingDays from '../../components/legal/calendar/WorkingDays.vue';
import { legalCalendar as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAcrossEntities } from '../../composables/useAcrossEntities.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, toApiDate } from '../../lib/format.js';
import { byMonth, daysFrom, leftThere, SPANS, whyNotCertain } from '../../lib/legalCalendar.js';
import { counted, said } from '../../lib/legalDuty.js';

const { t, tn, locale } = useI18n();
const OWN = 'own';

/** What the filters ask of the server. A span is counted from today, which is the server's to say. */
function question({ span, from, to, entity, kind, settled, ...view }) {
    const days = span === OWN ? { from, to } : span ? { to: daysFrom(toApiDate(new Date()), Number(span)) } : {};

    return { ...view, ...days, entity, kinds: kind ? [kind] : undefined, with_settled: settled ? true : undefined };
}

const list = useAcrossEntities((params, signal) => api.dates(question(params), signal), ['entity', 'kind', 'span', 'from', 'to', 'settled'], ['place']);
const { filters, answer } = list;

const meta = computed(() => answer.value?.meta);
const dates = computed(() => answer.value?.data);
const whose = computed(() => filters.value.entity === '' && list.entities.value.length > 0);

const covers = computed(() => {
    const { counts, from, to } = meta.value;
    const between = { from: formatDate(from, locale.value), to: formatDate(to, locale.value) };

    return [
        tn('legal.calendar.ahead', counts.entries, between),
        counts.uncertain > 0 && tn('legal.calendar.notCertain', counts.uncertain),
        counts.undated > 0 && tn('legal.calendar.withoutADate', counts.undated),
    ].filter(Boolean).map(isolateFigures);
});

/** Each reason once under its list, and not on every row that shares it. */
const reasonsFor = (entries) => [
    ...whyNotCertain(entries).map(({ words, count }) => tn('legal.calendar.because', count, { why: said(words, locale.value) })),
    leftThere(entries) > 0 && tn('legal.calendar.leftThere', leftThere(entries)),
].filter(Boolean);

const cut = computed(() => meta.value.counts.entries > dates.value.entries.length);

/* ── Narrowing it ──────────────────────────────────────────────────────────────────────── */

const spans = computed(() => [...SPANS, OWN].map((value) => ({ value: value === SPANS[0] ? '' : value, label: t(`legal.calendar.span.${value}`) })));
const kinds = computed(() => [{ value: '', label: t('legal.calendar.anything') }, ...(meta.value?.kinds ?? []).map((kind) => ({ value: kind.code, label: said(kind, locale.value) }))]);

/** The server's words for days it cannot answer for, under the box they are about. */
const wrongDays = computed(() => list.resource.error.value?.fieldError?.('to') ?? null);

/** Choosing one's own days opens on the days already on screen. */
const chooseSpan = (span) => list.set(span === OWN
    ? { span, from: meta.value?.from, to: meta.value?.to }
    : { span, from: undefined, to: undefined });
</script>

<template>
  <LegalPage :title="t('legal.calendar.title')" :subtitle="t('legal.calendar.subtitle')" :follows="['place']">
    <LeadFigure v-if="answer" :label="t('legal.calendar.missed')" :metric="counted(meta.counts.missed)" kind="count">
      <ul class="covers figures"><li v-for="line in covers" :key="line">{{ line }}</li></ul>
    </LeadFigure>

    <div v-if="answer || wrongDays" class="narrow">
      <FilterBar class="menus">
        <UiField v-if="list.entities.value.length > 0" :label="t('legal.frame.entity')" for-id="calendar-entity">
          <UiSelect id="calendar-entity" :model-value="filters.entity" :options="list.entities.value" @update:model-value="list.set({ entity: $event })" />
        </UiField>
        <UiField :label="t('legal.calendar.spanLabel')" for-id="calendar-span">
          <UiSelect id="calendar-span" :model-value="filters.span" :options="spans" @update:model-value="chooseSpan" />
        </UiField>
        <UiField :label="t('legal.calendar.kind')" for-id="calendar-kind">
          <UiSelect id="calendar-kind" :model-value="filters.kind" :options="kinds" @update:model-value="list.set({ kind: $event })" />
        </UiField>
        <template v-if="filters.span === OWN">
          <UiField :label="t('legal.calendar.from')" for-id="calendar-from">
            <UiInput id="calendar-from" type="date" :model-value="filters.from" @update:model-value="list.set({ from: $event })" />
          </UiField>
          <UiField :label="t('legal.calendar.to')" for-id="calendar-to" :error="wrongDays">
            <UiInput id="calendar-to" type="date" :model-value="filters.to" @update:model-value="list.set({ to: $event })" />
          </UiField>
        </template>
      </FilterBar>
      <div class="narrow__also">
        <UiSwitch :model-value="filters.settled !== ''" :label="t('legal.calendar.withSettled')" @update:model-value="list.set({ settled: $event ? '1' : '' })" />
        <button v-if="list.narrowed.value > 0" type="button" class="clear" @click="list.clear()">{{ t('legal.frame.clearFilters') }}</button>
      </div>
    </div>

    <ResourceState v-if="wrongDays === null" :resource="list.resource" :rows="6">
      <div class="lists">
        <PageSection v-if="dates.missed.length > 0" :title="t('legal.calendar.passed')" :subtitle="t('legal.calendar.passedIntro')">
          <AgendaDays :months="byMonth(dates.missed)" :whose="whose" />
          <ListNotes :notes="reasonsFor(dates.missed)" />
        </PageSection>

        <PageSection :title="t('legal.calendar.dated')">
          <StateBlock v-if="dates.entries.length === 0" state="empty" :title="t('legal.calendar.none')" :body="t('legal.calendar.noneBody')" :retryable="false" />
          <template v-else>
            <MonthsAhead :today="meta.today" :entries="dates.entries" />
            <AgendaDays :months="byMonth(dates.entries, dates.holidays)" :today="meta.today" :whose="whose" />
          </template>
          <ListNotes :notes="[cut && t('legal.calendar.firstOnly', { shown: dates.entries.length, total: meta.counts.entries }), ...reasonsFor(dates.entries)].filter(Boolean)" />
        </PageSection>

        <PageSection v-if="dates.undated.length > 0" :title="t('legal.calendar.noDate')" :subtitle="t('legal.calendar.noDateIntro')">
          <FirstFew v-slot="{ rows: shown }" :rows="dates.undated" :most="8">
            <ul class="undated">
              <li v-for="entry in shown" :key="entry.key"><DatedItem :entry="entry" :whose="whose" /></li>
            </ul>
          </FirstFew>
        </PageSection>

        <WorkingDays :known="meta.working_days" @changed="list.resource.load()" />
      </div>
    </ResourceState>

    <ExplainNotes v-if="answer" :title="t('legal.calendar.howItWorks')" :notes="[t('legal.calendar.howRead'), t('legal.calendar.howCertain'), t('legal.calendar.howPassed')]" />
  </LegalPage>
</template>

<style scoped>
.covers { margin: 0; padding: 0; list-style: none; }
.narrow { display: grid; gap: var(--space-1); }
.menus { max-width: 62rem; }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.narrow__also { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.clear { min-height: 32px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.clear:hover { text-decoration: underline; }
.lists { display: grid; gap: var(--space-5); min-width: 0; }
.undated { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.undated > li { padding: var(--space-3) var(--space-4); }
.undated > li + li { border-block-start: 1px solid var(--border); }
@media (min-width: 720px) {
    .undated > li { padding-inline: var(--space-5); }
}
</style>
