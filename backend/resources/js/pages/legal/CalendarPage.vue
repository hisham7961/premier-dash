<script setup>
/*
 * Every date the center has on record. The next one leads with the weight of a figure, beside it on the signal how many
 * passed with nothing done, and beneath them the agenda with its months in the margin as a way about it.
 */
import { computed } from 'vue';
import AgendaDays from '../../components/legal/calendar/AgendaDays.vue';
import DatedItem from '../../components/legal/calendar/DatedItem.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FirstFew from '../../components/FirstFew.vue';
import DayLead from '../../components/legal/DayLead.vue';
import FigureText from '../../components/ui/FigureText.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MonthsAhead from '../../components/legal/calendar/MonthsAhead.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import WorkingDays from '../../components/legal/calendar/WorkingDays.vue';
import { legalCalendar as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAcrossEntities } from '../../composables/useAcrossEntities.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { formatDate, toApiDate } from '../../lib/format.js';
import { byMonth, daysFrom, leftThere, SPANS, whyNotCertain } from '../../lib/legalCalendar.js';
import { inOneLine, said } from '../../lib/legalDuty.js';

const { t, tn, locale } = useI18n();
const opens = useOpenable();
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

/** The day that comes next, of those that still bind somebody. */
const next = computed(() => dates.value.entries.find((entry) => !entry.is_settled && !entry.is_handed_in) ?? null);
const lead = computed(() => (next.value === null ? { statement: t('legal.calendar.none') } : {
    on: next.value.on,
    left: next.value.days_left,
    title: next.value.is_title_withheld ? t('legal.calendar.withheld') : said(next.value.title, locale.value) ?? said(next.value.kind, locale.value),
    to: opens(next.value.link),
    lines: [inOneLine([said(next.value.moment, locale.value), asWritten(inLocale(next.value.entity, 'name', locale.value) ?? ''), asWritten(inLocale(next.value.jurisdiction, 'name', locale.value) ?? '')], locale.value)],
}));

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
    <TileGrid v-if="answer && wrongDays === null">
      <DayLead :label="t('legal.calendar.next')" v-bind="lead" :wide="meta.counts.missed > 0 ? 8 : 12">
        <ul class="covers figures"><li v-for="line in covers" :key="line">{{ line }}</li></ul>
      </DayLead>
      <Tile v-if="meta.counts.missed > 0" :title="t('legal.calendar.missed')" rank="signal" :wide="4" :to="{ query: $route.query, hash: '#passed' }">
        <p class="missed"><FigureText :value="meta.counts.missed" kind="count" /></p>
      </Tile>
    </TileGrid>

    <div v-if="answer || wrongDays" class="narrow">
      <FilterBar :clear="list.narrowed.value > 0 ? () => list.clear() : null" class="menus">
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
        <UiSwitch :model-value="filters.settled !== ''" :label="t('legal.calendar.withSettled')" @update:model-value="list.set({ settled: $event ? '1' : '' })" />
      </FilterBar>
    </div>

    <ResourceState v-if="wrongDays === null" :resource="list.resource" :rows="6">
      <div class="lists">
        <Sheet>
          <template v-if="dates.entries.length > 0" #margin><MonthsAhead :today="meta.today" :entries="dates.entries" /></template>
          <SheetPart v-if="dates.missed.length > 0" id="passed" :title="t('legal.calendar.passed')" :note="t('legal.calendar.passedIntro')" :level="2" flush>
            <AgendaDays :months="byMonth(dates.missed)" :whose="whose" :notes="reasonsFor(dates.missed)" />
          </SheetPart>
          <SheetPart :title="t('legal.calendar.dated')" :level="2" flush>
            <StateBlock v-if="dates.entries.length === 0" state="empty" :title="t('legal.calendar.none')" :body="t('legal.calendar.noneBody')" :retryable="false" />
            <AgendaDays
              v-if="dates.entries.length > 0 || dates.holidays?.length > 0"
              :months="byMonth(dates.entries, dates.entries.length > 0 ? dates.holidays : [])" :today="meta.today" :whose="whose"
              :notes="[cut && t('legal.calendar.firstOnly', { shown: dates.entries.length, total: meta.counts.entries }), ...reasonsFor(dates.entries)].filter(Boolean)"
            />
          </SheetPart>
          <SheetPart v-if="dates.undated.length > 0" :title="t('legal.calendar.noDate')" :note="t('legal.calendar.noDateIntro')" :level="2">
            <FirstFew v-slot="{ rows: shown }" :rows="dates.undated" :most="8">
              <ul class="undated">
                <li v-for="entry in shown" :key="entry.key"><DatedItem :entry="entry" :whose="whose" /></li>
              </ul>
            </FirstFew>
          </SheetPart>
        </Sheet>

        <WorkingDays :known="meta.working_days" @changed="list.resource.load()" />
      </div>
    </ResourceState>

    <ExplainNotes v-if="answer" :title="t('legal.calendar.howItWorks')" :notes="[t('legal.calendar.howRead'), t('legal.calendar.howCertain'), t('legal.calendar.howPassed')]" />
  </LegalPage>
</template>

<style scoped>
.covers { margin: 0; padding: 0; list-style: none; color: var(--text-3); }
.missed { margin: 0; font-size: var(--type-6); font-weight: 300; line-height: var(--leading-tight); font-variant-numeric: tabular-nums; }
.narrow { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.lists { display: grid; gap: var(--space-5); min-width: 0; }
.undated { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
</style>
