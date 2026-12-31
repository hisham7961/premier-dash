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
import StateBlock from '../../components/StateBlock.vue';
import DotCount from '../../components/layout/DotCount.vue';
import PageComing from '../../components/layout/PageComing.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Story from '../../components/layout/Story.vue';
import StoryPart from '../../components/layout/StoryPart.vue';
import Tile from '../../components/layout/Tile.vue';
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
import { byCompany, byMonth, daysFrom, leftThere, SPANS, whyNotCertain } from '../../lib/legalCalendar.js';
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

/** What has no day, under whose it is. */
const undated = computed(() => byCompany([{ on: null, holidays: [], entries: dates.value.undated }]).map(({ key, entity, days }) => ({ key, entity, entries: days.flatMap(({ entries }) => entries) })));

/** Nothing on any day, nothing late and nothing without a day: said once, over what is still to be told of the week. */
const isNothing = computed(() => Boolean(answer.value) && wrongDays.value === null && [dates.value.entries, dates.value.missed, dates.value.undated].every((rows) => rows.length === 0) && !(dates.value.holidays?.length > 0));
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
    <!--
        The day that comes next stands on all the days that hold something; what passed grips into its shoulder, and what has no day at
        all stands under that. Then the paper: what passed, what is to come, what nobody can say.
    -->
    <StateBlock v-if="isNothing" state="empty" leads :title="t('legal.calendar.none')" :body="t('legal.calendar.noneBody')" :retryable="false" />
    <Gripping v-else-if="answer && wrongDays === null" :form="meta.counts.missed > 0 ? 'step' : 'plain'" :rows="[232, 236]" :class="{ alone: meta.counts.missed === 0 }">
      <template #lead="{ grips }">
        <DayLead :label="t('legal.calendar.next')" v-bind="lead" :grips="grips">
          <ul class="covers figures"><li v-for="line in covers" :key="line">{{ line }}</li></ul>
          <template v-if="dates.entries.length > 0" #drawing><MonthsAhead :today="meta.today" :entries="dates.entries" /></template>
        </DayLead>
      </template>
      <template v-if="meta.counts.missed > 0" #beside="{ grips }">
        <Tile class="missed" :title="t('legal.calendar.missed')" rank="signal" :wide="12" :grips="grips" :to="{ query: $route.query, hash: '#passed' }">
          <p class="missed__figure big"><FigureText :value="meta.counts.missed" kind="count" /></p>
          <DotCount :count="meta.counts.missed" large />
        </Tile>
      </template>
      <Tile v-if="meta.counts.undated > 0" class="undatedBlock" :title="t('legal.calendar.noDate')" hue="sky" :wide="12">
        <p class="missed__figure big"><FigureText :value="meta.counts.undated" kind="count" /></p>
        <DotCount :count="0" :of="meta.counts.undated" large />
        <p class="undatedBlock__says">{{ t('legal.calendar.noDateIntro') }}</p>
      </Tile>
    </Gripping>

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
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :rows="[232, 236]" @retry="again" /></template>
      <div class="lists">
        <Story v-if="!isNothing">
          <StoryPart v-if="dates.missed.length > 0" id="passed" :title="t('legal.calendar.passed')" :note="t('legal.calendar.passedIntro')" hue="coral">
            <AgendaDays :months="byMonth(dates.missed)" :whose="whose" :notes="reasonsFor(dates.missed)" />
          </StoryPart>
          <StoryPart :title="t('legal.calendar.dated')" hue="sky">
            <StateBlock v-if="dates.entries.length === 0" state="empty" :title="t('legal.calendar.none')" :body="t('legal.calendar.noneBody')" :retryable="false" />
            <AgendaDays
              v-if="dates.entries.length > 0 || dates.holidays?.length > 0"
              :months="byMonth(dates.entries, dates.entries.length > 0 ? dates.holidays : [])" :today="meta.today" :whose="whose"
              :notes="[cut && t('legal.calendar.firstOnly', { shown: dates.entries.length, total: meta.counts.entries }), ...reasonsFor(dates.entries)].filter(Boolean)"
            />
          </StoryPart>
          <StoryPart v-if="dates.undated.length > 0" :title="t('legal.calendar.noDate')" :note="t('legal.calendar.noDateIntro')" open>
            <section v-for="part in undated" :key="part.key" class="undatedPart">
              <h3 v-if="whose && part.entity" class="undatedPart__whose"><bdi>{{ asWritten(inLocale(part.entity, 'name', locale)) }}</bdi></h3>
              <FirstFew v-slot="{ rows: shown }" :rows="part.entries" :most="6">
                <ul class="undated">
                  <li v-for="entry in shown" :key="entry.key"><DatedItem :entry="entry" /></li>
                </ul>
              </FirstFew>
            </section>
          </StoryPart>
        </Story>

        <WorkingDays :known="meta.working_days" @changed="list.resource.load()" />
      </div>
    </ResourceState>

    <ExplainNotes v-if="answer" :title="t('legal.calendar.howItWorks')" :notes="[t('legal.calendar.howRead'), t('legal.calendar.howCertain'), t('legal.calendar.howPassed')]" />
  </LegalPage>
</template>

<style scoped>
.covers { margin: 0; padding: 0; list-style: none; color: var(--text-3); }
.missed__figure { margin: 0 0 var(--space-3); font-size: var(--type-6); }
.undatedBlock__says { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.narrow { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.lists { display: grid; gap: var(--space-5); min-width: 0; }
.undatedPart__whose { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); }
.undatedPart + .undatedPart { margin-block-start: var(--space-5); }
.undated { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: 0; list-style: none; }
</style>
