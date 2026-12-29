<script setup>
/* What happened to a company, the latest first. Nothing on it is ever taken off, and what was withdrawn says so. */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import FactList from '../FactList.vue';
import Paper from '../Paper.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { isolateFigures } from '../../figureText.js';
import { changeRow, nameOf } from '../../../lib/entityWords.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

/** How many a page opens with. The rest is asked for. */
const FIRST = 15;

const { t, tn, locale } = useI18n();
const { entityId } = useEntityRecord();
const timeline = useAbout((entity, signal) => api.timeline(entity, {}, signal));
const all = ref(false);

const line = (event) => ({
    key: event.key,
    on: event.on ? formatDate(event.on, locale.value) : t('legal.timeline.noDate'),
    what: nameOf(event, locale.value),
    about: event.masked || event.withheld ? t('legal.shared.withheld') : inLanguage(locale.value, event.title, event.title_ar),
    act: event.about.type === 'act' ? event.about.id : event.act_id ?? null,
    // Which of its particulars changed, and behind them what each said before.
    changed: event.change ? {
        fields: formatList(event.fields.map((field) => nameOf(field, locale.value)), locale.value),
        facts: changeRow(event.change, { t, tn, locale: locale.value }).facts,
    } : null,
    over: ['withdrawn', 'superseded'].includes(event.record_state) ? t(`legal.governance.state.${event.record_state}`) : null,
});
const events = computed(() => [...timeline.data.value.data.events, ...timeline.data.value.data.undated].map(line));
const shown = computed(() => (all.value ? events.value : events.value.slice(0, FIRST)));
const meta = computed(() => timeline.data.value.meta);
</script>

<template>
  <Paper :title="t('legal.timeline.title')">
    <ResourceState :resource="timeline" :rows="5">
      <ol v-if="events.length > 0" class="timeline">
        <li v-for="event in shown" :key="event.key" class="timeline__one" :class="{ 'timeline__one--over': event.over }">
          <span class="timeline__on">{{ isolateFigures(event.on) }}</span>
          <span class="timeline__what">
            {{ event.what }}
            <span v-if="event.about" class="timeline__about">
              <OpenableName v-if="event.act" :to="{ name: 'legal.decision', params: { act: event.act }, query: { entity: entityId } }"><bdi>{{ event.about }}</bdi></OpenableName>
              <bdi v-else>{{ event.about }}</bdi>
            </span>
            <span v-if="event.over" class="timeline__about">{{ event.over }}</span>
            <details v-if="event.changed" class="timeline__about timeline__before">
              <summary>{{ event.changed.fields }}</summary>
              <FactList :facts="event.changed.facts" />
            </details>
          </span>
        </li>
      </ol>
      <p v-else class="timeline__none">{{ t('legal.timeline.none') }}</p>
      <UiButton v-if="!all && events.length > FIRST" size="sm" class="timeline__more" @click="all = true">{{ tn('legal.timeline.more', events.length - FIRST) }}</UiButton>
      <p v-if="meta.taxes_withheld_because" class="timeline__left">{{ t('legal.timeline.taxesLeftOut', { why: saidIn(meta.taxes_withheld_because, locale) }) }}</p>
      <p v-if="all && meta.total > meta.shown" class="timeline__none timeline__cut">{{ t('legal.timeline.cut', { shown: formatNumber(meta.shown, { locale }), total: formatNumber(meta.total, { locale }) }) }}</p>
    </ResourceState>
  </Paper>
</template>

<style scoped>
.timeline { margin: 0; padding: 0; list-style: none; }
.timeline__one { display: grid; grid-template-columns: minmax(7rem, auto) minmax(0, 1fr); gap: var(--space-1) var(--space-4); padding-block: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
/* One line runs down the days, and every event is a bead on it. */
.timeline__one { position: relative; padding-inline-start: var(--space-6); }
.timeline__one::before { position: absolute; inset-block: 0; inset-inline-start: 6px; inline-size: 3px; background: var(--ring-rest); content: ''; }
.timeline__one:first-child::before { inset-block-start: 20px; }
.timeline__one:last-child::before { inset-block-end: calc(100% - 20px); }
.timeline__one::after { position: absolute; inset-block-start: 15px; inset-inline-start: 0; inline-size: 15px; block-size: 15px; border-radius: var(--corner-pill); background: var(--sky-hue); content: ''; }
.timeline__one--over::after { background: var(--fill-b); box-shadow: inset 0 0 0 2px var(--rest-lit); }
.timeline__on { color: var(--text-muted); font-variant-numeric: tabular-nums; }
.timeline__what { color: var(--text); font-weight: var(--weight-word); }
.timeline__about { display: block; font-weight: 400; color: var(--text-muted); overflow-wrap: anywhere; }
.timeline__about a { color: var(--brand-ink); text-decoration-line: underline; }
.timeline__before summary { width: fit-content; cursor: pointer; }
.timeline__before summary:hover { color: var(--text); }
.timeline__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.timeline__more, .timeline__cut, .timeline__left { margin-block-start: var(--space-2); }
.timeline__left { margin-block-end: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 480px) { .timeline__one { grid-template-columns: minmax(0, 1fr); gap: 0; } }
</style>
