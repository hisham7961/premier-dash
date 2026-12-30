<script setup>
/*
 * One subject for one entity: the last look leads with what it found, beside it who was told of that and, before it, what the look
 * could not see. Every look before it is a line to open, in one sheet.
 */
import { computed } from 'vue';
import LastLook from './LastLook.vue';
import LookResult from './LookResult.vue';
import OneLook from './OneLook.vue';
import ResourceState from '../../ResourceState.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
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
      <LastLook :look="looks[0]" />
      <Sheet v-if="earlier.length > 0">
        <SheetPart :title="t('legal.monitoring.earlier')" :note="cut && isolateFigures(cut)" flush>
          <details v-for="look in earlier" :key="look.id" class="earlier">
            <summary>
              <time :datetime="look.started_at"><bdi>{{ formatDate(look.started_at, locale) }}</bdi></time>
              <LookResult :look="look" />
            </summary>
            <OneLook :look="look" class="earlier__whole" />
          </details>
        </SheetPart>
      </Sheet>
    </template>
  </ResourceState>
</template>

<style scoped>
.all { font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text); text-underline-offset: 4px; }
.turn { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.earlier + .earlier { border-block-start: 1px solid var(--line); }
.earlier summary { display: grid; grid-template-columns: 20px minmax(0, 1fr); gap: var(--space-1) var(--space-3); padding: var(--space-3) var(--table-inset, var(--space-5)); cursor: pointer; }
.earlier summary > :not(time) { grid-column: -2 / -1; }
.earlier summary:hover { background: var(--fill-b); }
.earlier time { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); font-variant-numeric: tabular-nums; }
.earlier__whole { padding: var(--space-2) var(--table-inset, var(--space-5)) var(--space-5); }
@media (min-width: 720px) { .earlier summary { grid-template-columns: 20px 9rem minmax(0, 1fr); } }
</style>
