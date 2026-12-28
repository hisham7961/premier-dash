<script setup>
/* One subject for one entity: the last look in full, and every look before it to open. */
import { computed } from 'vue';
import LookResult from './LookResult.vue';
import OneLook from './OneLook.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StateBlock from '../../StateBlock.vue';
import { legalMonitoring as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    subject: { type: String, required: true },
    /** Its row among those that are watched, or null for what comes round without being one of them. */
    watched: { type: Object, default: null },
    back: { type: [String, Object], required: true },
});

const { t, locale } = useI18n();

const list = useEntityResource((entity, signal) => api.looks({ entity, subject: props.subject }, signal), () => props.subject);
const looks = computed(() => list.data.value?.data ?? []);
const total = computed(() => list.data.value?.meta.total ?? 0);
const earlier = computed(() => looks.value.slice(1));

const turn = computed(() => props.watched && inOneLine([
    said(props.watched.cadence, locale.value),
    props.watched.next_on && t('legal.monitoring.nextIs', { date: formatDate(props.watched.next_on, locale.value) }),
], locale.value));
const cut = computed(() => (total.value > looks.value.length
    ? t('legal.monitoring.latestOnly', { shown: formatNumber(looks.value.length, { locale: locale.value }), total: formatNumber(total.value, { locale: locale.value }) })
    : null));
</script>

<template>
  <nav :aria-label="t('legal.monitoring.title')"><router-link :to="back" class="all">{{ t('legal.monitoring.back') }}</router-link></nav>
  <p v-if="turn" class="turn">{{ isolateFigures(turn) }}</p>

  <ResourceState :resource="list" :rows="5">
    <StateBlock v-if="looks.length === 0" state="empty" :title="t('legal.monitoring.none')" :body="t('legal.monitoring.noneBody')" />
    <template v-else>
      <PageSection :title="isolateFigures(t('legal.monitoring.lastLook', { date: formatDate(looks[0].started_at, locale) }))">
        <OneLook :look="looks[0]" />
      </PageSection>
      <PageSection v-if="earlier.length > 0" :title="t('legal.monitoring.earlier')">
        <div class="earlier">
          <details v-for="look in earlier" :key="look.id">
            <summary>
              <time :datetime="look.started_at"><bdi>{{ formatDate(look.started_at, locale) }}</bdi></time>
              <LookResult :look="look" />
            </summary>
            <OneLook :look="look" class="earlier__whole" />
          </details>
        </div>
        <p v-if="cut" class="turn">{{ isolateFigures(cut) }}</p>
      </PageSection>
    </template>
  </ResourceState>
</template>

<style scoped>
.all { font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--brand-ink); text-decoration-line: underline; }
.turn { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.earlier { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
.earlier details + details { border-block-start: 1px solid var(--border); }
.earlier summary > :not(time) { grid-column: -2 / -1; }
.earlier summary { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-4); cursor: pointer; }
.earlier summary:hover { background: var(--surface-sunken); }
.earlier time { font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); font-variant-numeric: tabular-nums; }
.earlier__whole { padding: var(--space-1) var(--space-4) var(--space-5); }
@media (min-width: 720px) {
    .earlier summary { grid-template-columns: auto 9rem minmax(0, 1fr); }
}
</style>
