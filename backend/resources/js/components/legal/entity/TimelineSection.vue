<script setup>
/* What happened to a company, the latest first. Nothing on it is ever taken off, and what was withdrawn says so. */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import FactList from '../FactList.vue';
import PageSection from '../../PageSection.vue';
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
  <PageSection :title="t('legal.timeline.title')">
    <ResourceState :resource="timeline" :rows="5">
      <ol v-if="events.length > 0" class="timeline">
        <li v-for="event in shown" :key="event.key" class="timeline__one">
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
  </PageSection>
</template>

<style scoped>
.timeline { margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.timeline__one { display: grid; grid-template-columns: minmax(7rem, auto) minmax(0, 1fr); gap: var(--space-1) var(--space-4); padding-block: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.timeline__one + .timeline__one { border-block-start: 1px solid var(--border); }
.timeline__on { color: var(--text-muted); font-variant-numeric: tabular-nums; }
.timeline__what { color: var(--text); font-weight: 500; }
.timeline__about { display: block; font-weight: 400; color: var(--text-muted); overflow-wrap: anywhere; }
.timeline__about a { color: var(--brand-ink); text-decoration-line: underline; }
.timeline__before summary { width: fit-content; cursor: pointer; }
.timeline__before summary:hover { color: var(--text); }
.timeline__none { margin: 0; padding: var(--space-3) var(--space-4); border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.timeline__more, .timeline__cut, .timeline__left { margin-block-start: var(--space-2); }
.timeline__left { margin-block-end: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 480px) { .timeline__one { grid-template-columns: minmax(0, 1fr); gap: 0; } }
</style>
